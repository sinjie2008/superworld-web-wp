<?php
declare(strict_types=1);

namespace Superworld\Core\Sync;

use Superworld\Core\Core\Installer;
use Superworld\Core\Api\CacheService;

/** Only the legacy reader ever opens the original v1 option. */
final class SnapshotStore
{
    public const FORMAT = 2;

    public function __construct(private string $identity, public readonly string $environment = 'production') {}

    public function source(): string
    {
        return hash('sha256', $this->environment . '|' . $this->identity);
    }

    public function active(): ?array
    {
        $snapshot = get_option('superworld_product_snapshot', null);
        return $this->environment === 'production' && ($snapshot['version'] ?? null) === 1
            && ($snapshot['source'] ?? null) === hash('sha256', $this->identity) && isset($snapshot['data'])
            ? $snapshot : null;
    }

    public static function key(string $operation, array $arguments = []): string
    {
        return $operation . ':' . hash('sha256', (string)wp_json_encode($arguments));
    }

    public static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public static function execute(string $sql, mixed ...$args): int
    {
        global $wpdb;
        $n = $wpdb->query($args ? $wpdb->prepare($sql, ...$args) : $sql);
        if ($n === false) throw new \RuntimeException('Catalogue database write failed. Check database health.');
        return (int)$n;
    }

    public static function insert(string $table, array $fields): int
    {
        global $wpdb;
        if (!$wpdb->insert(Installer::table($table), $fields)) throw new \RuntimeException("Duplicate or invalid $table record, or storage failure.");
        return (int)$wpdb->insert_id;
    }

    public static function transaction(callable $work): mixed
    {
        self::execute('START TRANSACTION');
        try {
            $result = $work();
            self::execute('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            self::execute('ROLLBACK');
            throw $e;
        }
    }

    public function snapshot(string $state = 'active', bool $verify = false): ?array
    {
        global $wpdb;
        if (!Installer::ready()) return null;
        $table = Installer::table('snapshots');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE source=%s AND environment=%s AND state=%s AND format_version=%d",
            $this->source(), $this->environment, $state, self::FORMAT), ARRAY_A);
        if (!$row || !$row['revision'] || !$row['finished']) return null;
        $row['counts'] = json_decode($row['counts'], true);
        if (!is_array($row['counts']) || empty($row['counts']['series']) || empty($row['counts']['products'])) return null;
        if ($verify && (!Installer::check()['ok'] || self::counts((int)$row['id']) !== $row['counts']
            || !Media::verify((int)$row['id'], $this))) return null;
        return $row;
    }

    public static function counts(int $id): array
    {
        global $wpdb;
        $t = Installer::table('');
        $counts = [];
        foreach (['categories'=>"nodes WHERE kind='category'",'series'=>"nodes WHERE kind='series'",
            'products'=>'products WHERE spec IS NOT NULL','specifications'=>'attributes WHERE 1',
            'records'=>'records WHERE 1', 'images'=>"media WHERE mime LIKE 'image/%'",'pdf'=>"media WHERE mime='application/pdf'"] as $key=>$from) {
            $count = $wpdb->get_var("SELECT COUNT(*) FROM $t$from AND snapshot=$id");
            if ($count === null) throw new \RuntimeException('Snapshot count check failed.');
            $counts[$key] = (int)$count;
        }
        foreach (['image_bytes'=>'image/%','pdf_bytes'=>'application/pdf'] as $key=>$type) {
            $counts[$key] = (int)$wpdb->get_var("SELECT SUM(size) FROM (SELECT MAX(bytes) size FROM {$t}media
                WHERE snapshot=$id AND mime LIKE '$type' GROUP BY relative_path) files");
        }
        return $counts;
    }

    public static function read(int $id, string $op, array $args = []): ?array
    {
        global $wpdb;
        $value = $wpdb->get_var($wpdb->prepare('SELECT payload FROM ' . Installer::table('records') .
            ' WHERE snapshot=%d AND record_key=%s', $id, self::key($op, $args)));
        return $value === null ? null : json_decode($value, true, 64, JSON_THROW_ON_ERROR);
    }

    public function run(): ?array
    {
        global $wpdb;
        if (!Installer::ready()) return null;
        return $wpdb->get_row('SELECT * FROM ' . Installer::table('snapshots') . " WHERE state='running' LIMIT 1", ARRAY_A);
    }

    /** All publishers and configuration changes hold the same connection-scoped lock. */
    public function locked(callable $work): mixed
    {
        global $wpdb;
        $name = 'sw_sync_' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 40);
        if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $name))) {
            throw new \RuntimeException('Another sync batch or settings change is running. Retry shortly.', 409);
        }
        try {
            // Another admin request may have committed while WordPress was bootstrapping.
            wp_cache_delete(Connection::OPTION, 'options');
            return $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
    }

    public function log(string $channel, string $event, string $details, int $id = 0, int $duration = 0): void
    {
        global $wpdb;
        if (!Installer::ready()) return;
        $table = Installer::table('logs');
        self::insert('logs', ['created'=>time(),'environment'=>$this->environment,'source'=>$this->source(),
            'channel'=>$channel,'event'=>$event,'snapshot'=>$id,'duration'=>$duration,'details'=>substr($details,0,2000)]);
        $cut = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE channel=%s ORDER BY id DESC LIMIT 500,1",$channel));
        if ($cut) self::execute("DELETE FROM $table WHERE channel=%s AND id<=%d", $channel, $cut);
    }

    public function restore(): int
    {
        $previous = $this->snapshot('previous', true);
        if (!$previous) throw new \RuntimeException('Previous snapshot is missing, incomplete or incompatible.');
        $id = (int)$previous['id'];
        $table = Installer::table('snapshots');
        self::transaction(function () use ($id,$table) {
            self::execute("UPDATE $table SET state='previous' WHERE source=%s AND state='active'", $this->source());
            if (!self::execute("UPDATE $table SET state='active' WHERE id=%d AND state='previous'", $id)) throw new \RuntimeException('Rollback failed.');
            $this->log('sync','restored',self::json(self::counts($id)), $id);
        });
        CacheService::invalidate();
        return $id;
    }
}
