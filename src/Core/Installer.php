<?php
declare(strict_types=1);

namespace Superworld\Core\Core;

use Superworld\Core\Forms\Schema;

final class Installer
{
    public const VERSION = '2.0.0';
    public const OPTION = 'superworld_core_schema';
    public const ERROR = 'superworld_core_install_error';

    public static function table(string $key): string
    {
        global $wpdb;
        return $wpdb->prefix . 'superworld_catalog_' . $key;
    }

    private static function definitions(): array
    {
        global $wpdb;
        $sql = Schema::definitions();
        $tables = [
            'snapshots' => "id bigint unsigned NOT NULL AUTO_INCREMENT,
                source char(64) NOT NULL,
                environment varchar(12) NOT NULL,
                state varchar(16) NOT NULL,
                format_version smallint unsigned NOT NULL,
                started bigint unsigned NOT NULL,
                finished bigint unsigned NOT NULL DEFAULT 0,
                counts text NOT NULL,
                revision char(64) NOT NULL DEFAULT '',
                PRIMARY KEY  (id),
                KEY current_source (source,state),
                KEY job_state (state,id)",
            'records' => "snapshot bigint unsigned NOT NULL,
                record_key varchar(100) NOT NULL,
                operation varchar(32) NOT NULL,
                node_id bigint unsigned NOT NULL DEFAULT 0,
                payload longtext NOT NULL,
                PRIMARY KEY  (snapshot,record_key),
                KEY by_operation (snapshot,operation,node_id)",
            'nodes' => "snapshot bigint unsigned NOT NULL,
                node_id bigint unsigned NOT NULL,
                parent_id bigint unsigned NOT NULL,
                root_id bigint unsigned NOT NULL,
                kind varchar(12) NOT NULL,
                name text NOT NULL,
                path_hash char(64) NOT NULL,
                position int unsigned NOT NULL,
                expected int unsigned NOT NULL,
                payload text NOT NULL,
                PRIMARY KEY  (snapshot,node_id),
                UNIQUE KEY route (snapshot,path_hash),
                KEY hierarchy (snapshot,parent_id,position),
                KEY family (snapshot,root_id,kind),
                KEY by_name (snapshot,name(128))",
            'products' => "snapshot bigint unsigned NOT NULL,
                part_id bigint unsigned NOT NULL,
                series_id bigint unsigned NOT NULL,
                category_id bigint unsigned NOT NULL,
                sku text NOT NULL,
                name text NOT NULL,
                description longtext NOT NULL,
                position int unsigned NOT NULL,
                payload longtext NOT NULL,
                spec longtext,
                searchable longtext,
                PRIMARY KEY  (snapshot,part_id),
                KEY by_series (snapshot,series_id,position),
                KEY by_category (snapshot,category_id,part_id),
                KEY by_sku (snapshot,sku(128)),
                KEY by_name (snapshot,name(128))",
            'attributes' => "snapshot bigint unsigned NOT NULL,
                part_id bigint unsigned NOT NULL,
                field_key varchar(256) NOT NULL,
                field_value longtext,
                ordinal int unsigned NOT NULL,
                PRIMARY KEY  (snapshot,part_id,field_key),
                KEY filters (snapshot,field_key(128),field_value(128),part_id)",
            'media' => "snapshot bigint unsigned NOT NULL,
                alias_hash char(64) NOT NULL,
                alias_path text NOT NULL,
                collection varchar(20) NOT NULL,
                mime varchar(64) NOT NULL DEFAULT '',
                relative_path varchar(255) NOT NULL DEFAULT '',
                checksum char(64) NOT NULL DEFAULT '',
                bytes bigint unsigned NOT NULL DEFAULT 0,
                verified tinyint unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY  (snapshot,alias_hash),
                KEY downloads (snapshot,verified,alias_hash),
                KEY content_hash (checksum),
                KEY file_refs (relative_path)",
            'queue' => "id bigint unsigned NOT NULL AUTO_INCREMENT,
                snapshot bigint unsigned NOT NULL,
                phase tinyint unsigned NOT NULL,
                operation varchar(32) NOT NULL,
                args text NOT NULL,
                done tinyint unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY  (id),
                KEY pending (snapshot,done,phase,id)",
            'logs' => "id bigint unsigned NOT NULL AUTO_INCREMENT,
                created bigint unsigned NOT NULL,
                source char(64) NOT NULL,
                environment varchar(12) NOT NULL,
                channel varchar(12) NOT NULL,
                event varchar(48) NOT NULL,
                snapshot bigint unsigned NOT NULL DEFAULT 0,
                duration int unsigned NOT NULL DEFAULT 0,
                details text NOT NULL,
                PRIMARY KEY  (id),
                KEY history (channel,environment,id),
                KEY retained (channel,id)",
        ];
        foreach ($tables as $key => $definition) {
            $sql[] = 'CREATE TABLE ' . self::table($key) . " (\n$definition\n) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';';
        }
        return $sql;
    }

    public static function directory(): string
    {
        return wp_get_upload_dir()['basedir'] . '/superworld-catalog';
    }

    public static function storage(bool $create = false): bool
    {
        $base = self::directory();
        $dirs = [$base];
        foreach (['production','staging'] as $env) {
            foreach (['','/images','/pdf'] as $suffix) $dirs[] = "$base/$env$suffix";
        }
        foreach ($dirs as $dir) {
            if (is_link($dir) || (!is_dir($dir) && (!$create || !wp_mkdir_p($dir))) || !is_writable($dir)) return false;
            if (!self::protect($dir, $create)) return false;
        }
        return true;
    }

    public static function protect(string $dir, bool $create = true): bool
    {
        foreach (['index.html' => '', '.htaccess' => "Options -Indexes\n<FilesMatch \"(?i)\\.(php[0-9]*|phtml|phar|cgi|tmp)$\">\nRequire all denied\n</FilesMatch>\n"] as $name => $body) {
            $path = "$dir/$name";
            if (is_link($path)) return false;
            if (!is_file($path) && (!$create || @file_put_contents($path, $body, LOCK_EX) === false)) return false;
        }
        return true;
    }

    public static function check(): array
    {
        global $wpdb;
        $report = ['time'=>time(), 'storage'=>self::storage(), 'tables'=>[], 'bytes'=>0];
        $report['ok'] = $report['storage'];
        // MySQL 8 caches information_schema sizes for up to a day. Scope the override to this check.
        $expiry = $wpdb->get_row("SHOW SESSION VARIABLES LIKE 'information_schema_stats_expiry'");
        if ($expiry) $wpdb->query('SET SESSION information_schema_stats_expiry=0');
        foreach (self::definitions() as $sql) {
            preg_match('/CREATE TABLE (\w+)/', $sql, $m);
            $name = $m[1];
            $info = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s', $name), ARRAY_A);
            $columns = $info ? $wpdb->get_col("SHOW COLUMNS FROM $name") : [];
            $indexes = [];
            foreach ($info ? $wpdb->get_results("SHOW INDEX FROM $name") : [] as $index) {
                $indexes[$index->Key_name]['columns'][] = $index->Column_name . ($index->Sub_part ? "($index->Sub_part)" : '');
                $indexes[$index->Key_name]['unique'] = !$index->Non_unique;
            }
            $row = ['engine'=>$info['Engine'] ?? 'Missing', 'columns'=>[], 'indexes'=>[]];
            foreach (explode("\n", $sql) as $line) {
                $line = trim($line, " \r,");
                if (preg_match('/^(PRIMARY KEY|UNIQUE KEY|KEY)\s+(\w*)\s*\((.+)\)$/', $line, $parts)) {
                    $index = $parts[2] ?: 'PRIMARY';
                    if (implode(',', $indexes[$index]['columns'] ?? []) !== $parts[3]
                        || ($parts[1] !== 'KEY' && !$indexes[$index]['unique'])) $row['indexes'][] = $index;
                } elseif (preg_match('/^(\w+) /', $line, $parts) && $parts[1] !== 'CREATE' && !in_array($parts[1], $columns, true)) {
                    $row['columns'][] = $parts[1];
                }
            }
            $row['ok'] = $row['engine'] === 'InnoDB' && !$row['columns'] && !$row['indexes'];
            $report['tables'][$name] = $row;
            if (!$row['ok']) $report['ok'] = false;
            if (str_starts_with($name, self::table(''))) $report['bytes'] += ($info['Data_length'] ?? 0) + ($info['Index_length'] ?? 0);
        }
        if ($expiry) $wpdb->query('SET SESSION information_schema_stats_expiry=' . (int)$expiry->Value);
        update_option('superworld_core_health', $report, false);
        if (!$report['ok']) {
            update_option(self::ERROR, 'Storage or table verification failed. Check API & Database Management.', false);
        }
        return $report;
    }

    public static function formsReady(): bool
    {
        $report = get_option('superworld_core_health', []);
        foreach (Schema::tables() as $name) {
            if (empty($report['tables'][$name]['ok'])) return false;
        }
        return true;
    }

    public static function ready(): bool
    {
        return get_option(self::OPTION) === self::VERSION && !get_option(self::ERROR);
    }

    public static function maybeUpgrade(): void
    {
        if ((get_option(self::OPTION) !== self::VERSION || get_option(Schema::OPTION) !== Schema::VERSION)
            && !get_transient('superworld_install_retry')) self::install();
        if (get_option(self::ERROR)) {
            add_action('admin_notices', static function (): void {
                if (current_user_can('manage_options')) echo '<div class="notice notice-error"><p>Superworld Core — ' . esc_html(get_option(self::ERROR)) . '</p></div>';
            });
        }
    }

    public static function install(): bool|\WP_Error
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $lock = 'sw_install_' . md5(DB_NAME . $wpdb->prefix);
        if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock))) {
            return new \WP_Error('superworld_install_busy', 'Installation already running.');
        }
        try {
            $before = self::check();
            foreach (self::definitions() as $sql) {
                preg_match('/CREATE TABLE (\w+)/', $sql, $m);
                $table = $m[1];
                $info = $before['tables'][$table];
                if ($info['engine'] !== 'Missing' && $info['engine'] !== 'InnoDB') {
                    $wpdb->query("ALTER TABLE $table ENGINE=InnoDB");
                }
                dbDelta($sql);
            }
            self::storage(true);
            $after = self::check();
            if (!$after['ok']) throw new \RuntimeException();
            // Recreating lost storage cannot reconstruct a verified catalogue.
            foreach (['records','nodes','products','attributes','media','queue'] as $suffix) {
                if ($before['tables'][self::table($suffix)]['columns']) {
                    if ($wpdb->query("UPDATE " . self::table('snapshots') . " SET state='invalid' WHERE state IN ('active','previous','running')") === false) throw new \RuntimeException();
                    break;
                }
            }
            add_option('superworld_catalog_settings', ['timeout'=>8,'cooldown'=>60,'urls'=>[]], '', false);
            Schema::installed();
            update_option(self::OPTION, self::VERSION, false);
            delete_option(self::ERROR);
            delete_transient('superworld_install_retry');
            return true;
        } catch (\Throwable $e) {
            $message = 'Installation incomplete. Inspect Database for missing structures or unwritable storage.';
            update_option(self::ERROR, $message, false);
            set_transient('superworld_install_retry', 1, 300);
            return new \WP_Error('superworld_install', $message, ['status'=>503]);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }
}
