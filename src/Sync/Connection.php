<?php
declare(strict_types=1);

namespace Superworld\Core\Sync;

use Superworld\Core\Api\{CacheService,Contract,ProductApiClient};
use Superworld\Core\Core\Installer;

final class Connection
{
    public const OPTION = 'superworld_catalog_settings';
    public const MODES = ['live'=>'Live API','local'=>'Local Database','auto'=>'Automatic Fallback'];

    private function __construct(
        public readonly string $environment, public readonly string $url,
        public readonly string $style, public readonly string $mode,
        public readonly int $timeout, public readonly int $cooldown
    ) {}

    public static function settings(): array
    {
        return get_option(self::OPTION, []) + ['urls'=>[], 'timeout'=>8, 'cooldown'=>60];
    }

    public static function legacyUrl(): string
    {
        return defined('SUPERWORLD_PRODUCT_API_BASE_URL') ? rtrim((string) SUPERWORLD_PRODUCT_API_BASE_URL, '/') : '';
    }

    public static function active(): self
    {
        $s = self::settings();
        return new self($s['environment'] ?? 'production', $s['active'] ?? self::legacyUrl(),
            $s['style'] ?? self::style(), $s['mode'] ?? 'legacy', $s['timeout'], $s['cooldown']);
    }

    private static function style(): string
    {
        return defined('SUPERWORLD_SPEC_SEARCH_ROUTE_STYLE') && SUPERWORLD_SPEC_SEARCH_ROUTE_STYLE === 'php' ? 'php' : 'directory';
    }

    public static function development(): bool
    {
        return defined('SUPERWORLD_ALLOW_PRIVATE_API') && SUPERWORLD_ALLOW_PRIVATE_API === true
            && wp_get_environment_type() !== 'production';
    }

    /** Resolve once per transfer and pin that approved IPv4 address in cURL. */
    public static function pin(string $url): ?string
    {
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $scheme = wp_parse_url($url, PHP_URL_SCHEME);
        $port = wp_parse_url($url, PHP_URL_PORT) ?: ($scheme === 'https' ? 443 : 80);
        $local = self::development() && (in_array($host, ['localhost','127.0.0.1'], true) || str_ends_with($host, '.test'));
        if (!$local && ($scheme !== 'https' || $port !== 443)) return null;
        if (preg_match('/^(?:0x[0-9a-f]+|[0-9]+)(?:\.(?:0x[0-9a-f]+|[0-9]+))*$/iD', $host)
            && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return null;
        $ips = gethostbynamel($host);
        if (!$ips) return null;
        foreach ($ips as $ip) {
            if ($local ? $ip !== '127.0.0.1' : !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) return null;
        }
        return "$host:$port:" . $ips[0];
    }

    public static function candidate(string $env, string $url): self
    {
        $base = ProductApiClient::normalizeBaseUrl(trim($url), self::development());
        if (!in_array($env, ['production','staging'], true) || !$base || !self::pin($base)) {
            throw new \RuntimeException('Use an authorized HTTPS API base ending in /api or an explicitly enabled local development host.');
        }
        $s = self::settings();
        return new self($env, $base, self::style(), 'live', $s['timeout'], $s['cooldown']);
    }

    public static function saved(string $env): self
    {
        $s = self::settings();
        return new self($env,$s['urls'][$env] ?? '',self::style(),'live',$s['timeout'],$s['cooldown']);
    }

    public function store(): SnapshotStore
    {
        return new SnapshotStore($this->url . '|spec:' . $this->style, $this->environment);
    }

    public function client(bool $legacy = false): ProductApiClient
    {
        $host = wp_parse_url($this->url, PHP_URL_HOST);
        $local = self::development() && ($legacy || in_array($host, ['localhost','127.0.0.1'], true) || str_ends_with((string)$host, '.test'));
        return new ProductApiClient($this->url, $legacy ? new CacheService() : null,
            $this->timeout, $local, $this->style, !$legacy);
    }

    public function validate(bool $forSync = false): array
    {
        if (!function_exists('curl_multi_init') || (class_exists('WP_HTTP_Proxy') && (new \WP_HTTP_Proxy())->is_enabled())) {
            throw new \RuntimeException('Validation requires direct cURL access with DNS pinning.');
        }
        $report = Contract::validate($this,$forSync);
        $settings = self::settings();
        $previous = $settings['reports'][$this->environment] ?? [];
        // Prior sync totals are display-only. Sync expectations come from the fresh validation.
        if (!$forSync && ($settings['urls'][$this->environment] ?? '') === $this->url
            && ($previous['tree'] ?? '') === $report['tree']) {
            $report['counts'] += $previous['counts'];
        }
        // Save the candidate for resume, but never present deferred probes as passed.
        if (($settings['urls'][$this->environment] ?? '') !== $this->url) unset($settings['reports'][$this->environment]);
        $settings['urls'][$this->environment] = $this->url;
        if (!$forSync) $settings['reports'][$this->environment] = $report;
        self::save($settings);
        return $report;
    }

    /** Call within the same MySQL lock used by manual sync. */
    public function activate(string $mode, int $timeout, int $cooldown): void
    {
        if ($this->store()->run()) throw new \RuntimeException('Finish or cancel the running sync before switching sources.');
        if (!isset(self::MODES[$mode]) || $timeout < 1 || $timeout > 15 || $cooldown < 15 || $cooldown > 3600) {
            throw new \RuntimeException('Invalid mode, timeout or recovery interval.');
        }
        $settings = self::settings();
        $alreadyActive = ($settings['active'] ?? null) === $this->url && ($settings['environment'] ?? null) === $this->environment;
        if (!$alreadyActive && ($settings['urls'][$this->environment] ?? '') !== $this->url) throw new \RuntimeException('Validate this source before applying it.');
        if ($mode !== 'live' && (!$this->store()->snapshot('active', true))) {
            throw new \RuntimeException('Validated candidate saved. Sync this source first, then reconnect. The website is unchanged.');
        }
        self::save(array_merge($settings, ['environment'=>$this->environment,'active'=>$this->url,
            'style'=>$this->style, 'mode'=>$mode, 'timeout'=>$timeout,'cooldown'=>$cooldown]));
        if (!$alreadyActive || ($settings['mode'] ?? null) !== $mode) {
            $store = $this->store();
            $status = ResilientApi::status($store);
            unset($status['actual'], $status['retry'], $status['reason'], $status['recovery']);
            if (!$alreadyActive) $status['health'] = 'Validated';
            update_option('superworld_runtime_' . $store->source(), $status, false);
        }
        CacheService::invalidate();
    }

    private static function save(array $settings): void
    {
        if (!update_option(self::OPTION, $settings, false) && self::settings() !== $settings) {
            throw new \RuntimeException('Could not persist catalogue settings.');
        }
    }
}
