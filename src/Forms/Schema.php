<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** Only the form system owns these tables; no catalog data is changed. */
final class Schema
{
    public const VERSION = '1.0.0';
    public const OPTION = 'superworld_forms_schema_version';

    public static function tables(?\wpdb $database = null): array
    {
        global $wpdb;
        $database ??= $wpdb;
        return [
            'submissions' => $database->prefix . 'superworld_submissions',
            'items' => $database->prefix . 'superworld_submission_items',
            'drafts' => $database->prefix . 'superworld_cart_drafts',
            'rates' => $database->prefix . 'superworld_form_rates',
        ];
    }

    public static function maybeUpgrade(): void
    {
        if (get_option(self::OPTION) !== self::VERSION) {
            self::install();
        }
    }

    public static function install(): bool|\WP_Error
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $tables = self::tables($wpdb);
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$tables['submissions']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            reference varchar(40) NOT NULL,
            kind varchar(16) NOT NULL,
            form_type varchar(64) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            session_hash char(64) NOT NULL,
            idempotency_key char(36) NOT NULL,
            request_hash char(64) NOT NULL,
            fullname varchar(500) NOT NULL DEFAULT '',
            company varchar(500) NOT NULL DEFAULT '',
            email varchar(254) NOT NULL DEFAULT '',
            fields longtext NOT NULL,
            categories longtext NOT NULL,
            attachments longtext NOT NULL,
            history longtext NOT NULL,
            item_count int(10) unsigned NOT NULL DEFAULT 0,
            notification_status varchar(20) NOT NULL DEFAULT 'queued',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY reference (reference),
            UNIQUE KEY session_idempotency (session_hash,idempotency_key),
            KEY kind_created (kind,created_at),
            KEY kind_status (kind,status),
            KEY form_type (form_type),
            KEY email (email(191))
        ) ENGINE=InnoDB $charset;");
        dbDelta("CREATE TABLE {$tables['items']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            submission_id bigint(20) unsigned NOT NULL,
            product_id bigint(20) unsigned NOT NULL,
            sku text NOT NULL,
            quantity int(10) unsigned NOT NULL,
            snapshot longtext NOT NULL,
            PRIMARY KEY  (id),
            KEY submission_id (submission_id)
        ) ENGINE=InnoDB $charset;");
        dbDelta("CREATE TABLE {$tables['drafts']} (
            session_hash char(64) NOT NULL,
            items longtext NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            expires_at datetime NOT NULL,
            PRIMARY KEY  (session_hash),
            KEY expires_at (expires_at)
        ) ENGINE=InnoDB $charset;");
        dbDelta("CREATE TABLE {$tables['rates']} (
            bucket_hash char(64) NOT NULL,
            hits int(10) unsigned NOT NULL DEFAULT 0,
            expires_at datetime NOT NULL,
            PRIMARY KEY  (bucket_hash),
            KEY expires_at (expires_at)
        ) ENGINE=InnoDB $charset;");
        // Transactions are required: never report a usable migration on MyISAM.
        foreach ($tables as $table) {
            $row = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $table), ARRAY_A);
            if (!is_array($row) || strcasecmp((string) ($row['Engine'] ?? ''), 'InnoDB') !== 0) {
                return new \WP_Error('superworld_forms_schema', 'Form storage requires available InnoDB tables.', ['status' => 503]);
            }
        }
        if (!wp_next_scheduled('superworld_forms_cleanup')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'superworld_forms_cleanup');
        }
        update_option(self::OPTION, self::VERSION, false);
        return true;
    }
}
