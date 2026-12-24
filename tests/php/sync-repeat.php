<?php
declare(strict_types=1);

namespace Superworld\Core\Api {
    // Return the counts and deferred media sample supplied by upstream validation.
    final class Contract
    {
        public const COUNTS = ['categories' => 1, 'series' => 1, 'products' => 1];
        public const SAMPLE = '/api/media/public.php?path=__library__/00000000-0000-4000-8000-000000000000/series.gif';

        public static function validate(\Superworld\Core\Sync\Connection $connection, bool $forSync): array
        {
            $report = ['tree' => hash('sha256', wp_json_encode(ProductApiClient::$tree)), 'counts' => self::COUNTS];
            return $forSync ? $report + ['samples' => [self::SAMPLE]] : $report;
        }
    }

    final class ProductApiClient
    {
        public static array $tree;

        public function request(string $operation): array
        {
            if ($operation !== 'tree') throw new \LogicException('Unexpected API request ' . $operation);
            return self::$tree;
        }
    }
}

namespace Superworld\Core\Core {
    final class Installer
    {
        public static string $directory;

        public static function table(string $suffix): string { return $suffix; }
        public static function directory(): string { return self::$directory; }
        public static function check(): array { return ['ok' => true]; }
        public static function ready(): bool { return true; }
    }
}

namespace {
    use Superworld\Core\Api\{Contract, ProductApiClient};
    use Superworld\Core\Core\Installer;
    use Superworld\Core\Sync\{Connection, SyncService};

    // Run with php tests/php/sync-repeat.php. Requires cURL and PDO SQLite.
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
        exit;
    }

    define('ARRAY_A', PDO::FETCH_ASSOC);
    define('DB_NAME', 'sync_repeat_in_memory');

    function get_option(string $key, mixed $default = false): mixed { return $GLOBALS['options'][$key] ?? $default; }
    function update_option(string $key, mixed $value, bool $autoload): bool
    {
        $changed = get_option($key) !== $value;
        $GLOBALS['options'][$key] = $value;
        return $changed;
    }
    function wp_parse_url(string $url, int $component): mixed { return parse_url($url, $component); }
    function wp_json_encode(mixed $value): string { return json_encode($value, JSON_THROW_ON_ERROR); }
    function is_wp_error(mixed $value): bool { return false; }
    function wp_cache_delete(string $key, string $group): void {}
    function wp_generate_uuid4(): string { return '00000000-0000-4000-8000-000000000000'; }

    // Adapt the queries exercised by start, verification and publication to a private in-memory database.
    final class SyncTestDatabase
    {
        private PDO $pdo;
        public string $prefix = 'test_';
        public string $last_error = '';
        public int $insert_id = 0;

        public function __construct()
        {
            $this->pdo = new PDO('sqlite::memory:');
            $this->pdo->exec(<<<'SQL'
                CREATE TABLE snapshots (id INTEGER PRIMARY KEY, source TEXT, environment TEXT, state TEXT,
                    format_version INTEGER, started INTEGER, finished INTEGER, counts TEXT, revision TEXT);
                CREATE TABLE nodes (snapshot INTEGER, node_id INTEGER, parent_id INTEGER, root_id INTEGER, kind TEXT,
                    name TEXT, path_hash TEXT, position INTEGER, expected INTEGER, payload TEXT);
                CREATE TABLE queue (id INTEGER PRIMARY KEY, snapshot INTEGER, phase INTEGER, operation TEXT,
                    args TEXT, done INTEGER DEFAULT 0);
                CREATE TABLE records (snapshot INTEGER, record_key TEXT, operation TEXT, node_id INTEGER, payload TEXT);
                CREATE TABLE products (snapshot INTEGER, part_id INTEGER, series_id INTEGER, spec TEXT);
                CREATE TABLE attributes (snapshot INTEGER);
                CREATE TABLE media (snapshot INTEGER, alias_hash TEXT, mime TEXT, relative_path TEXT, checksum TEXT,
                    bytes INTEGER, verified INTEGER);
                CREATE TABLE logs (id INTEGER PRIMARY KEY, created INTEGER, environment TEXT, source TEXT,
                    channel TEXT, event TEXT, snapshot INTEGER, duration INTEGER, details TEXT);
                SQL);
        }

        public function prepare(string $sql, mixed ...$values): string
        {
            return preg_replace_callback('/%[ds]/', function (array $match) use (&$values): string {
                $value = array_shift($values);
                return $match[0] === '%d' ? (string) (int) $value : $this->pdo->quote((string) $value);
            }, $sql);
        }

        public function query(string $sql): int
        {
            return $this->pdo->exec($sql === 'START TRANSACTION' ? 'BEGIN TRANSACTION' : $sql);
        }

        public function insert(string $table, array $fields): bool
        {
            $columns = implode(',', array_keys($fields));
            $placeholders = implode(',', array_fill(0, count($fields), '?'));
            $statement = $this->pdo->prepare("INSERT INTO $table ($columns) VALUES ($placeholders)");
            $inserted = $statement->execute(array_values($fields));
            $this->insert_id = (int) $this->pdo->lastInsertId();
            return $inserted;
        }

        public function get_var(string $sql): mixed
        {
            if (str_starts_with($sql, 'SELECT GET_LOCK(') || str_starts_with($sql, 'SELECT RELEASE_LOCK(')) return 1;
            $value = $this->pdo->query($sql)->fetchColumn();
            return $value === false ? null : $value;
        }

        public function get_row(string $sql, int $mode = PDO::FETCH_OBJ): object|array|null
        {
            $sql = str_replace('IF(done=0,phase,NULL)', 'CASE WHEN done=0 THEN phase END', $sql);
            return $this->pdo->query($sql)->fetch($mode) ?: null;
        }

        public function get_results(string $sql, int $mode = PDO::FETCH_OBJ): array
        {
            return $this->pdo->query($sql)->fetchAll($mode);
        }
    }

    foreach (['Api/CacheService', 'Sync/Connection', 'Sync/SnapshotStore', 'Sync/Media', 'Sync/SyncService'] as $class) {
        require dirname(__DIR__, 2) . "/src/$class.php";
    }

    $check = static function (bool $condition, string $label): void {
        if (!$condition) throw new RuntimeException('FAIL ' . $label);
    };

    $url = 'https://catalog.example.test/api';
    $settings = [Connection::OPTION => ['urls' => ['production' => $url]]];
    $options = $settings;
    $connection = Connection::saved('production');
    $store = $connection->store();
    $service = new SyncService($connection);
    $tree = [['id' => 1, 'parentId' => null, 'type' => 'category', 'name' => 'Category', 'path' => 'category',
        'children' => [['id' => 2, 'parentId' => 1, 'type' => 'series', 'name' => 'Series', 'path' => 'category/series',
            'partCount' => 1, 'children' => []]]]];

    $original = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true);
    $replacement = substr($original, 0, -1) . "\x21\xfe\x04test\x00\x3b";
    $extra = substr($original, 0, -1) . "\x21\xfe\x05extra\x00\x3b";
    $images = [Contract::SAMPLE => $replacement, str_replace('series.gif', 'extra.gif', Contract::SAMPLE) => $extra];

    $base = sys_get_temp_dir() . '/superworld-sync-repeat-' . bin2hex(random_bytes(8));
    $relativeDir = 'production/images/series/' . substr($store->source(), 0, 24);
    $mediaDir = "$base/$relativeDir";
    $replacementFile = $mediaDir . '/' . hash('sha256', $replacement) . '.gif';
    Installer::$directory = $base;
    $files = [];

    // Stage the state after ingest and transfer so the real publication gate can run without HTTP.
    $stageCandidate = static function (array $media) use ($service, $base, $relativeDir, &$files): int {
        global $wpdb;
        $id = $service->start()['run_id'];
        $wpdb->query("UPDATE queue SET done=1 WHERE snapshot=$id AND phase<5");
        $wpdb->insert('products', ['snapshot' => $id, 'part_id' => 3, 'series_id' => 2, 'spec' => '{}']);
        foreach (['series', 'facets', 'summary'] as $operation) {
            $wpdb->insert('records', ['snapshot' => $id, 'operation' => $operation, 'node_id' => 2]);
        }
        foreach ($media as $alias => $bytes) {
            $checksum = hash('sha256', $bytes);
            $relativePath = "$relativeDir/$checksum.gif";
            $file = "$base/$relativePath";
            $files[$file] = true;
            if (file_put_contents($file, $bytes) !== strlen($bytes)) throw new RuntimeException('Could not write test media.');
            $wpdb->insert('media', ['snapshot' => $id, 'alias_hash' => hash('sha256', $alias), 'mime' => 'image/gif',
                'relative_path' => $relativePath, 'checksum' => $checksum, 'bytes' => strlen($bytes), 'verified' => 1]);
        }
        return $id;
    };

    $publishOriginal = static function () use ($settings, $tree, $original, $stageCandidate, $service, $check): int {
        $GLOBALS['options'] = $settings;
        $GLOBALS['wpdb'] = new SyncTestDatabase();
        ProductApiClient::$tree = $tree;
        $id = $stageCandidate([Contract::SAMPLE => $original]);
        $check($service->step($id)['state'] === 'complete', 'original snapshot publishes');
        return $id;
    };

    try {
        if (!mkdir($mediaDir, 0700, true)) throw new RuntimeException('Could not create temporary media directory.');

        $oldId = $publishOriginal();
        $oldCounts = $store->snapshot()['counts'];
        $check($oldCounts['images'] === 1 && $oldCounts['image_bytes'] === strlen($original), 'original media totals');
        $check($connection->validate()['counts'] === $oldCounts, 'standalone validation retains displayed media totals');
        echo "PASS standalone validation retains displayed counts\n";

        $id = $stageCandidate($images);
        $expected = json_decode($store->run()['counts'], true, 64, JSON_THROW_ON_ERROR);
        $check($expected === Contract::COUNTS, 'repeat sync persists only freshly validated expectations');
        $result = $service->step($id);
        $check($result['state'] === 'complete' && (int) $store->snapshot('active', true)['id'] === $id,
            'repeat sync publishes with an unchanged tree');
        $check($result['counts']['images'] === 2 && $result['counts']['image_bytes'] === strlen($replacement) + strlen($extra),
            'published counts include the updated alias count and bytes');
        $check($store->restore() === $oldId && (int) $store->snapshot('active', true)['id'] === $oldId,
            'same-source rollback restores the original snapshot');
        echo "PASS repeat sync publishes changed media totals and rolls back\n";

        $id = $stageCandidate([Contract::SAMPLE => $original]);
        $check($service->step($id)['counts'] === $oldCounts, 'repeat sync with unchanged media');
        echo "PASS repeat sync with unchanged media\n";

        $reject = static function (string $label, Closure $damage,
            string $message = 'Snapshot verification failed. Check counts, source stability, database and files.'
        ) use ($publishOriginal, $stageCandidate, $images, $service, $store, $check): void {
            $oldId = $publishOriginal();
            $id = $stageCandidate($images);
            $db = $GLOBALS['wpdb'];
            $damage($id, $db);
            try {
                $service->step($id);
                throw new LogicException('Expected rejection for ' . $label);
            } catch (RuntimeException $error) {
                $check($error->getMessage() === $message, $label . ' raised ' . $error->getMessage());
            }
            $check((int) $store->snapshot('active', true)['id'] === $oldId
                && $db->get_var("SELECT state FROM snapshots WHERE id=$id") === 'failed',
                'original snapshot remains active after ' . $label);
            echo "PASS $label rejected and original snapshot retained\n";
        };

        $reject('authoritative product count mismatch', static fn(int $id, SyncTestDatabase $db) =>
            $db->query("UPDATE products SET spec=NULL WHERE snapshot=$id"));
        $reject('changed source tree', static function (): void { ProductApiClient::$tree[0]['name'] = 'Changed'; });
        $reject('missing validation sample', static fn(int $id, SyncTestDatabase $db) =>
            $db->query($db->prepare('DELETE FROM media WHERE snapshot=%d AND alias_hash=%s', $id, hash('sha256', Contract::SAMPLE))),
            'Missing validation sample in media registry.');
        $reject('media size mismatch', static fn(int $id, SyncTestDatabase $db) =>
            $db->query("UPDATE media SET bytes=bytes+1 WHERE snapshot=$id"));
        $reject('same-size checksum mismatch', static fn() => file_put_contents($replacementFile, 'X' . substr($replacement, 1)));
        $reject('missing media file', static fn() => unlink($replacementFile));
    } finally {
        foreach (array_keys($files) as $file) {
            if (is_file($file)) unlink($file);
        }
        foreach ([$mediaDir, "$base/production/images/series", "$base/production/images", "$base/production", $base] as $dir) {
            if (is_dir($dir)) rmdir($dir);
        }
    }
}
