<?php
declare(strict_types=1);

namespace Superworld\Core\PostTypes;

/** Refresh only after CPT UI, the editorial fallback and the site's custom routes have run. */
final class EditorialRewrites
{
    private const OPTION = 'superworld_website_rewrite_version';
    private const VERSION = '2';
    private const TYPES = ['sw_news', 'sw_event', 'sw_announcement'];
    private const TAXONOMIES = ['sw_news_category', 'sw_news_group', 'sw_event_type'];

    public static function schedule(): void
    {
        delete_option(self::OPTION);
    }

    public static function maybeRefresh(): void
    {
        global $wpdb, $wp_rewrite;

        if (!$wp_rewrite->using_permalinks()) {
            return;
        }
        // Saved CPT UI definitions do not guarantee registration in this request.
        foreach (self::TYPES as $type) {
            if (!post_type_exists($type)) {
                return;
            }
        }
        foreach (self::TAXONOMIES as $taxonomy) {
            if (!taxonomy_exists($taxonomy)) {
                return;
            }
        }
        if (self::current()) {
            return;
        }

        $lock = 'sw_rewrite_' . md5(DB_NAME . $wpdb->prefix);
        if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock))) {
            return;
        }
        try {
            // A concurrent first request may have repaired the database while we waited.
            // Discard both cached values and cached misses before WordPress parses this URL.
            foreach (['alloptions', 'notoptions', self::OPTION, 'rewrite_rules'] as $key) {
                wp_cache_delete($key, 'options');
            }
            if (self::current()) {
                return;
            }

            flush_rewrite_rules(false);
            $saved = get_option('rewrite_rules');
            if ($saved === $wp_rewrite->rules && self::hasArchives($saved)) {
                update_option(self::OPTION, self::VERSION, true);
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function current(): bool
    {
        // A restored backup can have the current version but an incomplete rules option.
        return get_option(self::OPTION) === self::VERSION && self::hasArchives(get_option('rewrite_rules'));
    }

    private static function hasArchives(mixed $rules): bool
    {
        if (!is_array($rules) || !$rules) {
            return false;
        }
        foreach (self::TYPES as $name) {
            $type = get_post_type_object($name);
            if ($type->rewrite && $type->has_archive && !in_array('index.php?post_type=' . $name, $rules, true)) {
                return false;
            }
        }
        return true;
    }
}
