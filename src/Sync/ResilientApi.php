<?php
declare(strict_types=1);

namespace Superworld\Core\Sync;

use Superworld\Core\Api\{ApiError,Contract,ProductApiClient,ProductApiInterface,RequestValidator,ResponseValidator};

final class ResilientApi implements ProductApiInterface
{
    private bool $usingSnapshot = false;
    private ?SnapshotApi $local = null;
    private bool $attempted = false;
    private int $snapshotId = 0;

    public function revision(): string
    {
        return substr($this->store->source(), 0, 24) . '-' . ($this->usingSnapshot ? 'local-' . $this->snapshotId : 'live');
    }
    private string $key;

    public function __construct(private ProductApiInterface $upstream, private SnapshotStore $store,
        private ?Connection $connection = null)
    {
        $this->key = 'superworld_runtime_' . $store->source();
    }

    public static function status(SnapshotStore $store): array
    {
        return (array)get_option('superworld_runtime_' . $store->source(), []);
    }

    public function usingSnapshot(): bool
    {
        return $this->usingSnapshot;
    }

    /** Replay read-only multi-request work if a later call opened the circuit. */
    public function operation(callable $read): mixed
    {
        $before = $this->usingSnapshot;
        $result = $read();
        return !$before && $this->usingSnapshot ? $read() : $result;
    }

    private function record(array $changes): void
    {
        $state = self::status($this->store);
        $next = array_merge($state,$changes);
        if ($next !== $state) update_option($this->key,$next,false);
    }

    private function event(string $code, string $reason, string $channel='fallback'): void
    {
        try {
            $this->store->log($channel,$code,$reason);
        } catch (\Throwable) {
            // A logging outage must not disable product reads.
        }
    }

    private function snapshot(string $operation, array $args): array|\WP_Error
    {
        $this->usingSnapshot = true;
        if (!$this->local) {
            $snapshot = $this->store->snapshot();
            if ($snapshot) {
                $this->snapshotId = (int)$snapshot['id'];
                $this->local = new SnapshotApi($snapshot,$this->store);
            }
        }
        $result = $this->local?->request($operation,$args)
            ?? ApiError::make('unavailable','No compatible local snapshot for this API source.',503);
        $failed = is_wp_error($result) && ($result->get_error_data()['status'] ?? 500) >= 500;
        $this->record(['actual'=>$failed ? 'Unavailable' : 'Local Database']);
        return $result;
    }

    /** A single caller may probe after cooldown. Concurrent requests continue locally. */
    private function recover(array $state): bool
    {
        global $wpdb;
        if (time() < $state['retry']) return false;
        $lock = 'sw_probe_' . substr($this->store->source(),0,40);
        if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock))) return false;
        try {
            wp_cache_delete($this->key,'options');
            $state = self::status($this->store);
            if (empty($state['retry'])) return true;
            if (time() < $state['retry']) return false;
            $this->record(['retry'=>time()+$this->connection->cooldown,'recovery'=>'Probing']);
            try {
                Contract::validate($this->connection);
            } catch (\Throwable) {
                $this->record(['retry'=>time()+$this->connection->cooldown,'recovery'=>'Probe failed','health'=>'Unavailable']);
                return false;
            }
            $this->record(['retry'=>0,'reason'=>'','recovery'=>'Recovered','recovered'=>time(),'health'=>'Healthy']);
            $this->event('recovered','Public API, catalogue, specifications and media validated.');
            return true;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    public function request(string $operation, array $arguments = []): array|\WP_Error
    {
        $args = RequestValidator::validate($operation,$arguments);
        if (is_wp_error($args)) return $args;
        $mode = $this->connection?->mode ?? 'legacy';
        if ($mode === 'legacy') return $this->legacy($operation,$args);
        if ($this->preferSnapshot($mode)) return $this->snapshot($operation,$args);
        $this->attempted = true;
        return $this->upstreamResult($mode, $operation, $args, $this->upstream->request($operation,$args));
    }

    /** Bound live category reads and replay the entire set locally if any batch opens the circuit. */
    public function categoryDetails(array $paths): array
    {
        return $this->operation(function () use ($paths): array {
            $mode = $this->connection?->mode ?? 'legacy';
            $details = [];
            if ($mode === 'legacy' || !$this->upstream instanceof ProductApiClient || $this->preferSnapshot($mode)) {
                foreach ($paths as $path) {
                    $details[$path] = $this->request('category', ['path' => $path]);
                }
                return $details;
            }

            $this->attempted = true;
            foreach (array_chunk($paths, 8) as $chunk) {
                $requests = [];
                foreach ($chunk as $path) {
                    $requests[$path] = ['category', ['path' => $path]];
                }
                foreach ($this->upstream->requestBatch($requests) as $path => $result) {
                    $details[$path] = $this->upstreamResult($mode, 'category', ['path' => $path], $result);
                    if ($this->usingSnapshot) return [];
                }
            }
            return $details;
        });
    }

    private function preferSnapshot(string $mode): bool
    {
        if ($mode === 'local' || $this->usingSnapshot) return true;
        if ($mode !== 'auto') return false;
        $state = self::status($this->store);
        return !empty($state['retry']) && ($this->attempted || !$this->recover($state));
    }

    private function upstreamResult(string $mode, string $operation, array $args, array|\WP_Error $result): array|\WP_Error
    {
        if (!is_wp_error($result) && !ResponseValidator::isValid($operation,$result)) {
            $result = ApiError::make('invalid_response','Invalid service response.',502);
        }
        if (!is_wp_error($result) || (in_array($result->get_error_data()['status'] ?? 0,[400,404,422],true)
            && in_array($result->get_error_code(),['superworld_api_not_found','superworld_api_invalid_request'],true))) {
            $this->record(['actual'=>'Live API','health'=>'Healthy']);
            return $result;
        }
        $reason = $operation . ' — ' . $result->get_error_code();
        if ($mode === 'live') {
            if ((self::status($this->store)['health'] ?? null) !== 'Unavailable') $this->event('live_failed',$reason,'error');
            $this->record(['actual'=>'Unavailable','health'=>'Unavailable']);
            return $result;
        }
        $this->record(['retry'=>time()+$this->connection->cooldown,'reason'=>$reason,'fallback'=>time(),
            'health'=>'Unavailable','recovery'=>'Waiting for probe']);
        $this->event('fallback',$reason);
        return $this->snapshot($operation,$args);
    }

    private function legacy(string $operation,array $args): array|\WP_Error
    {
        $key='sw_product_outage_'.substr($this->store->source(),0,32);
        $this->usingSnapshot=false;
        $open=$operation !== 'health' && get_transient($key);
        if (!$open) {
            $result=$this->upstream->request($operation,$args);
            if (!is_wp_error($result) || $operation==='health' || ($result->get_error_data()['status'] ?? 0)<500) return $result;
        }
        if ($snapshot=$this->store->active()) {
            $local=(new SnapshotApi($snapshot))->request($operation,$args);
            if (!is_wp_error($local)) {
                if (!$open) set_transient($key,time(),20);
                $this->usingSnapshot=true;
                return $local;
            }
        }
        return $result ?? $this->upstream->request($operation,$args);
    }
}
