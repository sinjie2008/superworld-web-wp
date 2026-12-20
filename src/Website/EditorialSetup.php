<?php
declare(strict_types=1);

namespace Superworld\Core\Website;

/** Explicit, idempotent setup for editorial CPT UI ownership and source terms. */
final class EditorialSetup
{
    private const NEWS_GROUPS = [
        'latest' => 'Latest News',
        'product' => 'Product News',
        'events' => 'Events & Activities',
        'business' => 'Company News',
        'brochures' => 'Resources',
    ];

    private const NEWS_CATEGORIES = [
        'latest' => ['Latest Product News', 'product'],
        'product' => ['Product Releases', 'product'],
        'eol' => ['End-of-Life Notices', 'product'],
        'events' => ['Exhibitions & Trade Shows', 'events'],
        'business' => ['Business Updates', 'business'],
        'csr' => ['Corporate Social Responsibility', 'business'],
        'announcements' => ['Announcements', 'business'],
        'brochures' => ['Brochures', 'brochures'],
    ];

    private const EVENT_TYPES = [
        'exhibitions-trade-shows' => 'Exhibitions & Trade Shows',
        'corporate-events' => 'Corporate Events',
    ];

    /**
     * Configure CPT UI's native options and add any missing source terms.
     * Call explicitly after a database backup, once CPT UI is loaded.
     *
     * @return array<string, int|bool|\WP_Error> Setup results by stable source ID.
     */
    public static function run(): array
    {
        $configured = self::configureCptUi();
        if (is_wp_error($configured)) {
            return ['cptui' => $configured];
        }

        $result = ['cptui' => true];
        foreach (self::NEWS_GROUPS as $slug => $label) {
            $result['news-group:' . $slug] = self::ensureTerm($label, $slug, 'sw_news_group');
        }
        foreach (self::NEWS_CATEGORIES as $slug => [$label, $group]) {
            $termId = self::ensureTerm($label, $slug, 'sw_news_category');
            $result['news-category:' . $slug] = $termId;
            if (!is_wp_error($termId)) {
                update_term_meta($termId, 'sw_news_group', $group);
            }
        }
        foreach (self::EVENT_TYPES as $slug => $label) {
            $result['event-type:' . $slug] = self::ensureTerm($label, $slug, 'sw_event_type');
        }

        return $result;
    }

    /** CPT UI registers configured types at init priority 10; fallback runs at 11. */
    public static function cptUiOwnsPostType(string $slug): bool
    {
        if (!function_exists('cptui_get_post_type_data')) {
            return false;
        }
        $types = cptui_get_post_type_data();

        return is_array($types) && isset($types[$slug]) && is_array($types[$slug]);
    }

    /** CPT UI registers configured taxonomies at init priority 9. */
    public static function cptUiOwnsTaxonomy(string $slug): bool
    {
        if (!function_exists('cptui_get_taxonomy_data')) {
            return false;
        }
        $taxonomies = cptui_get_taxonomy_data();

        return is_array($taxonomies) && isset($taxonomies[$slug]) && is_array($taxonomies[$slug]);
    }

    private static function configureCptUi(): true|\WP_Error
    {
        if (!function_exists('cptui_get_post_type_data') || !function_exists('cptui_get_taxonomy_data')) {
            return new \WP_Error('superworld_cptui_unavailable', __('Custom Post Type UI must be active to configure editorial ownership.', 'superworld-core'));
        }

        $postTypes = get_option('cptui_post_types', []);
        $taxonomies = get_option('cptui_taxonomies', []);
        if (!is_array($postTypes) || !is_array($taxonomies)) {
            return new \WP_Error('superworld_cptui_invalid_options', __('Custom Post Type UI settings are not in the expected format; no settings were changed.', 'superworld-core'));
        }

        $expectedPostTypes = [
            'sw_news' => self::postTypeDefinition('sw_news', 'News', 'News item', 'news'),
            'sw_event' => self::postTypeDefinition('sw_event', 'Events', 'Event', 'events'),
            'sw_announcement' => self::postTypeDefinition('sw_announcement', 'Announcements', 'Announcement', 'announcements'),
        ];
        $expectedTaxonomies = [
            'sw_news_category' => self::taxonomyDefinition('sw_news_category', 'News Categories', 'News Category', 'news-category', ['sw_news'], true),
            'sw_news_group' => self::taxonomyDefinition('sw_news_group', 'News Groups', 'News Group', 'news-group', ['sw_news'], true),
            'sw_event_type' => self::taxonomyDefinition('sw_event_type', 'Event Types', 'Event Type', 'event-type', ['sw_event'], true),
        ];
        $postTypes = array_replace($postTypes, $expectedPostTypes);
        $taxonomies = array_replace($taxonomies, $expectedTaxonomies);

        update_option('cptui_post_types', $postTypes);
        update_option('cptui_taxonomies', $taxonomies);
        set_transient('cptui_flush_rewrite_rules', 'true', 5 * MINUTE_IN_SECONDS);

        $savedPostTypes = get_option('cptui_post_types', []);
        $savedTaxonomies = get_option('cptui_taxonomies', []);
        if (!is_array($savedPostTypes) || !is_array($savedTaxonomies)) {
            return new \WP_Error('superworld_cptui_save_failed', __('Custom Post Type UI settings could not be verified after saving.', 'superworld-core'));
        }
        foreach ($expectedPostTypes as $slug => $expected) {
            $actual = $savedPostTypes[$slug] ?? null;
            if (!is_array($actual)
                || ($actual['name'] ?? '') !== $slug
                || ($actual['has_archive_string'] ?? '') !== $expected['has_archive_string']
                || ($actual['rewrite_slug'] ?? '') !== $expected['rewrite_slug']
                || ($actual['show_in_rest'] ?? '') !== 'true') {
                return new \WP_Error('superworld_cptui_post_type_verify_failed', sprintf(__('CPT UI configuration for %s could not be verified.', 'superworld-core'), $slug));
            }
        }
        foreach ($expectedTaxonomies as $slug => $expected) {
            $actual = $savedTaxonomies[$slug] ?? null;
            if (!is_array($actual)
                || ($actual['name'] ?? '') !== $slug
                || ($actual['rewrite_slug'] ?? '') !== $expected['rewrite_slug']
                || ($actual['object_types'] ?? []) !== $expected['object_types']
                || ($actual['show_in_rest'] ?? '') !== 'true') {
                return new \WP_Error('superworld_cptui_taxonomy_verify_failed', sprintf(__('CPT UI configuration for %s could not be verified.', 'superworld-core'), $slug));
            }
        }

        return true;
    }

    private static function postTypeDefinition(string $name, string $label, string $singular, string $archive): array
    {
        return [
            'name' => $name,
            'label' => $label,
            'singular_label' => $singular,
            'description' => '',
            'public' => 'true',
            'publicly_queryable' => 'true',
            'show_ui' => 'true',
            'show_in_nav_menus' => 'true',
            'delete_with_user' => 'false',
            'show_in_rest' => 'true',
            'rest_base' => '',
            'rest_controller_class' => '',
            'rest_namespace' => '',
            'has_archive' => 'true',
            'has_archive_string' => $archive,
            'exclude_from_search' => 'false',
            'capability_type' => 'post',
            'hierarchical' => 'false',
            'can_export' => 'true',
            'rewrite' => 'true',
            'rewrite_slug' => $archive,
            'rewrite_withfront' => 'false',
            'query_var' => 'true',
            'query_var_slug' => '',
            'menu_position' => '21',
            'show_in_menu' => 'true',
            'show_in_menu_string' => '',
            'menu_icon' => 'dashicons-megaphone',
            'register_meta_box_cb' => null,
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'author', 'revisions'],
            'taxonomies' => [],
            'labels' => self::postTypeLabels($label, $singular),
            'custom_supports' => '',
            'enter_title_here' => '',
        ];
    }

    private static function taxonomyDefinition(string $name, string $label, string $singular, string $rewrite, array $objectTypes, bool $hierarchical): array
    {
        return [
            'name' => $name,
            'label' => $label,
            'singular_label' => $singular,
            'description' => '',
            'public' => 'true',
            'publicly_queryable' => 'true',
            'hierarchical' => $hierarchical ? 'true' : 'false',
            'show_ui' => 'true',
            'show_in_menu' => 'true',
            'show_in_nav_menus' => 'true',
            'query_var' => 'true',
            'query_var_slug' => '',
            'rewrite' => 'true',
            'rewrite_slug' => $rewrite,
            'rewrite_withfront' => 'false',
            'rewrite_hierarchical' => $hierarchical ? 'true' : 'false',
            'show_admin_column' => 'true',
            'show_in_rest' => 'true',
            'show_tagcloud' => 'false',
            'sort' => 'false',
            'show_in_quick_edit' => 'true',
            'rest_base' => '',
            'rest_controller_class' => '',
            'rest_namespace' => '',
            'labels' => self::taxonomyLabels($label, $singular),
            'meta_box_cb' => '',
            'default_term' => '',
            'object_types' => $objectTypes,
        ];
    }

    private static function postTypeLabels(string $plural, string $singular): array
    {
        return [
            'name' => $plural,
            'singular_name' => $singular,
            'menu_name' => $plural,
            'add_new' => 'Add New',
            'add_new_item' => 'Add New ' . $singular,
            'edit_item' => 'Edit ' . $singular,
            'new_item' => 'New ' . $singular,
            'view_item' => 'View ' . $singular,
            'view_items' => 'View ' . $plural,
            'search_items' => 'Search ' . $plural,
            'not_found' => 'No ' . strtolower($plural) . ' found.',
            'not_found_in_trash' => 'No ' . strtolower($plural) . ' found in Trash.',
            'all_items' => 'All ' . $plural,
            'archives' => $singular . ' Archives',
            'attributes' => $singular . ' Attributes',
            'insert_into_item' => 'Insert into ' . strtolower($singular),
            'uploaded_to_this_item' => 'Uploaded to this ' . strtolower($singular),
            'filter_items_list' => 'Filter ' . strtolower($plural) . ' list',
            'items_list_navigation' => $plural . ' list navigation',
            'items_list' => $plural . ' list',
        ];
    }

    private static function taxonomyLabels(string $plural, string $singular): array
    {
        return [
            'search_items' => 'Search ' . $plural,
            'popular_items' => 'Popular ' . $plural,
            'all_items' => 'All ' . $plural,
            'parent_item' => 'Parent ' . $singular,
            'parent_item_colon' => 'Parent ' . $singular . ':',
            'edit_item' => 'Edit ' . $singular,
            'view_item' => 'View ' . $singular,
            'update_item' => 'Update ' . $singular,
            'add_new_item' => 'Add New ' . $singular,
            'new_item_name' => 'New ' . $singular . ' Name',
            'separate_items_with_commas' => 'Separate ' . strtolower($plural) . ' with commas',
            'add_or_remove_items' => 'Add or remove ' . strtolower($plural),
            'choose_from_most_used' => 'Choose from the most used ' . strtolower($plural),
            'not_found' => 'No ' . strtolower($plural) . ' found.',
            'no_terms' => 'No ' . strtolower($plural),
            'items_list_navigation' => $plural . ' list navigation',
            'items_list' => $plural . ' list',
        ];
    }

    private static function ensureTerm(string $label, string $slug, string $taxonomy): int|\WP_Error
    {
        $existing = term_exists($slug, $taxonomy);
        if (is_array($existing) && isset($existing['term_id'])) {
            return (int) $existing['term_id'];
        }
        if (is_numeric($existing)) {
            return (int) $existing;
        }
        $created = wp_insert_term($label, $taxonomy, ['slug' => $slug]);
        if (is_wp_error($created)) {
            if ($created->get_error_code() === 'term_exists') {
                return (int) $created->get_error_data('term_exists');
            }
            return $created;
        }

        return (int) $created['term_id'];
    }
}
