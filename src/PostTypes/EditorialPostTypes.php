<?php
declare(strict_types=1);

namespace Superworld\Core\PostTypes;

use Superworld\Core\Website\EditorialSetup;

/** Registers editorial content with a legacy fallback when CPT UI is unavailable. */
final class EditorialPostTypes
{
    /** Register the fallback after CPT UI's init callbacks. */
    public static function register(): void
    {
        add_action('init', [self::class, 'register_types'], 11);
        add_action('wp_loaded', [EditorialRewrites::class, 'maybeRefresh'], 20);
    }

    /** Register announcements and any editorial types not owned by CPT UI. */
    public static function register_types(): void
    {
        $types = [
            'sw_news' => [
                'singular' => __('News item', 'superworld-core'),
                'plural' => __('News', 'superworld-core'),
                'archive' => 'news',
            ],
            'sw_event' => [
                'singular' => __('Event', 'superworld-core'),
                'plural' => __('Events', 'superworld-core'),
                'archive' => 'events',
            ],
            'sw_announcement' => [
                'singular' => __('Announcement', 'superworld-core'),
                'plural' => __('Announcements', 'superworld-core'),
                'archive' => 'announcements',
            ],
        ];

        foreach ($types as $postType => $type) {
            if (EditorialSetup::cptUiOwnsPostType($postType)) {
                continue;
            }

            $labels = [
                'name' => $type['plural'],
                'singular_name' => $type['singular'],
                'add_new_item' => sprintf(__('Add %s', 'superworld-core'), $type['singular']),
                'edit_item' => sprintf(__('Edit %s', 'superworld-core'), $type['singular']),
                'new_item' => sprintf(__('New %s', 'superworld-core'), $type['singular']),
                'view_item' => sprintf(__('View %s', 'superworld-core'), $type['singular']),
                'search_items' => sprintf(__('Search %s', 'superworld-core'), $type['plural']),
                'not_found' => sprintf(__('No %s found.', 'superworld-core'), strtolower($type['plural'])),
                'not_found_in_trash' => sprintf(__('No %s found in Trash.', 'superworld-core'), strtolower($type['plural'])),
                'all_items' => sprintf(__('All %s', 'superworld-core'), $type['plural']),
                'menu_name' => $type['plural'],
            ];

            register_post_type($postType, [
                'labels' => $labels,
                'public' => true,
                'publicly_queryable' => true,
                'show_in_rest' => true,
                'has_archive' => $type['archive'],
                'rewrite' => ['slug' => $type['archive'], 'with_front' => false],
                'menu_position' => 21,
                'menu_icon' => 'dashicons-megaphone',
                'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'author', 'revisions'],
                'capability_type' => 'post',
                'map_meta_cap' => true,
            ]);
        }

        self::registerFallbackTaxonomy('sw_news_category', 'News Categories', 'News Category', 'news-category', ['sw_news']);
        self::registerFallbackTaxonomy('sw_news_group', 'News Groups', 'News Group', 'news-group', ['sw_news']);
        self::registerFallbackTaxonomy('sw_event_type', 'Event Types', 'Event Type', 'event-type', ['sw_event']);
    }

    private static function registerFallbackTaxonomy(string $slug, string $plural, string $singular, string $rewrite, array $postTypes): void
    {
        if (EditorialSetup::cptUiOwnsTaxonomy($slug)) {
            return;
        }

        register_taxonomy($slug, $postTypes, [
            'labels' => ['name' => __($plural, 'superworld-core'), 'singular_name' => __($singular, 'superworld-core')],
            'public' => true,
            'hierarchical' => true,
            'show_in_rest' => true,
            'show_admin_column' => true,
            'rewrite' => ['slug' => $rewrite, 'with_front' => false],
        ]);
    }
}
