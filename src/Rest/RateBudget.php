<?php
declare(strict_types=1);

namespace Superworld\Core\Rest;

final class RateBudget
{
    public static function allow(): bool
    {
        $window = intdiv(time(), 60);
        $limit = max(1, min(600, (int) apply_filters('superworld_core/rest_budget', 90)));
        if (wp_using_ext_object_cache()) {
            $key = 'rest:' . $window;
            wp_cache_add($key, 0, 'superworld-core', 65);
            $count = wp_cache_incr($key, 1, 'superworld-core');
            return $count !== false && $count <= $limit;
        }
        return self::allowDatabase($window, $limit);
    }

    /**
     * One non-autoloaded, private counter row per site. Each admitted request
     * increments it atomically; denied requests do not increase the counter.
     * Do not use the options/transient cache for this row.
     */
    private static function allowDatabase(int $window, int $limit): bool
    {
        global $wpdb;

        $name = 'superworld_core_rest_budget_counter';
        $windowSql = "CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED)";
        $countSql = "CAST(SUBSTRING_INDEX(option_value, ':', -1) AS UNSIGNED)";
        $first = $window . ':1';

        // A delayed request from the previous window cannot reset a newer one.
        $increment = $wpdb->prepare(
            "UPDATE {$wpdb->options}
             SET option_value = CASE WHEN {$windowSql} < %d THEN %s
                 ELSE CONCAT(%d, ':', {$countSql} + 1) END
             WHERE option_name = %s
                 AND ({$windowSql} < %d OR ({$windowSql} = %d AND {$countSql} < %d))",
            $window, $first, $window, $name, $window, $window, $limit
        );

        $changed = $wpdb->query($increment);
        if ($changed === 1) {
            return true;
        }
        if ($changed === false) {
            return false;
        }

        // Initialize once. If another request creates the row first, retry the
        // conditional increment. A full or newer window remains denied.
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
             VALUES (%s, %s, 'no')",
            $name, $first
        ));
        if ($inserted === 1) {
            return true;
        }
        return $inserted === 0 && $wpdb->query($increment) === 1;
    }
}
