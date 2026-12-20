<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native;

use Superworld\Core\Api\RequestValidator;
use Superworld\Core\Core\Plugin;

/** Bounded, public-only sources; no writes, arbitrary URLs or dependency on ACF. */
final class DataProvider
{
    public const MAPPABLE_FIELDS = ['title', 'description', 'year', 'date', 'label', 'address', 'office', 'email', 'phone', 'contact', 'fax', 'website', 'type', 'x', 'y', 'slug'];

    public static function manual(mixed $rows): array
    {
        if (!is_array($rows)) { return []; }
        $items = [];
        foreach (array_slice($rows, 0, 200) as $index => $row) {
            if (!is_array($row)) { continue; }
            // Reject malformed leaf values without reinterpreting editable rich text.
            $item = [];
            foreach ($row as $key => $value) {
                if (!is_string($key) || strlen($key) > 100) { continue; }
                if (is_scalar($value) || $value === null) { $item[$key] = is_string($value) ? mb_substr($value, 0, 30000) : $value; }
                elseif (is_array($value) && preg_match('/(?:image|media|thumbnail|photo|icon|link|url|gallery|images)$/', $key)) {
                    $item[$key] = array_filter(array_slice($value, 0, 100, true), static fn($entry) => is_scalar($entry) || $entry === null);
                }
            }
            $item['_id'] = sanitize_key(is_string($item['_id'] ?? null) ? $item['_id'] : '') ?: substr(hash('sha256', wp_json_encode([$index, $item])), 0, 8);
            $items[] = $item;
        }
        return $items;
    }

    public static function items(array $settings, array $manual): array
    {
        $mode = is_string($settings['data_source'] ?? null) ? $settings['data_source'] : 'manual';
        $limit = max(1, min(50, absint($settings['source_limit'] ?? 12)));
        $ids = self::ids($settings['source_ids'] ?? '');
        return match ($mode) {
            'manual' => $manual,
            'posts' => self::posts($settings, $limit, $ids),
            'terms' => self::terms($settings, $limit, $ids),
            'catalog' => self::catalog($settings, $limit),
            default => [],
        };
    }

    private static function ids(mixed $input): array
    {
        if (!is_string($input)) { return []; }
        return array_slice(array_values(array_unique(array_filter(array_map('absint', explode(',', substr($input, 0, 1000)))))), 0, 50);
    }

    private static function posts(array $settings, int $limit, array $ids): array
    {
        $type = is_string($settings['source_post_type'] ?? null) ? sanitize_key($settings['source_post_type']) : 'post';
        $object = get_post_type_object($type);
        if (!$object || !$object->public || $type === 'attachment') { return []; }
        $args = ['post_type' => $type, 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => $limit, 'no_found_rows' => true, 'ignore_sticky_posts' => true, 'orderby' => 'date', 'order' => ($settings['source_order'] ?? '') === 'ASC' ? 'ASC' : 'DESC', 'suppress_filters' => false];
        if ($ids) { $args['post__in'] = $ids; $args['orderby'] = 'post__in'; }
        $registered = array_merge(get_registered_meta_keys('post'), get_registered_meta_keys('post', $type));
        $mappings = self::manual($settings['source_fields'] ?? []);
        $items = [];
        foreach (get_posts($args) as $post) {
            if (!$post instanceof \WP_Post || $post->post_status !== 'publish' || $post->post_password !== '' || !is_post_publicly_viewable($post)) { continue; }
            $description = wp_strip_all_tags($post->post_excerpt !== '' ? $post->post_excerpt : strip_shortcodes($post->post_content));
            $item = ['_id' => 'post-' . $post->ID, 'title' => get_the_title($post), 'label' => get_the_title($post), 'description' => $description, 'year' => get_the_date('Y', $post), 'date' => get_the_date('Y-m-d', $post), 'slug' => $post->post_name, 'image' => ['id' => get_post_thumbnail_id($post), 'url' => get_the_post_thumbnail_url($post, 'full') ?: ''], 'link' => ['url' => get_permalink($post)]];
            foreach ($mappings as $mapping) {
                $target = $mapping['target'] ?? '';
                $key = $mapping['meta_key'] ?? '';
                if (!is_string($target) || !in_array($target, self::MAPPABLE_FIELDS, true) || !is_string($key) || is_protected_meta($key, 'post') || empty($registered[$key]['show_in_rest'])) { continue; }
                $exposure = $registered[$key]['show_in_rest'];
                if (is_array($exposure) && isset($exposure['schema']['context'])
                    && (!is_array($exposure['schema']['context']) || !in_array('view', $exposure['schema']['context'], true))) { continue; }
                // A REST preparation callback can redact or replace a raw value.
                // Do not bypass that public representation with direct metadata.
                if (is_array($exposure) && !empty($exposure['prepare_callback'])) { continue; }
                $meta = get_post_meta($post->ID, $key, true);
                if (is_scalar($meta)) { $item[$target] = sanitize_textarea_field((string) $meta); }
            }
            $items[] = $item;
        }
        return $items;
    }

    private static function terms(array $settings, int $limit, array $ids): array
    {
        $name = is_string($settings['source_taxonomy'] ?? null) ? sanitize_key($settings['source_taxonomy']) : 'category';
        $taxonomy = get_taxonomy($name);
        if (!$taxonomy || !$taxonomy->public) { return []; }
        $args = ['taxonomy' => $name, 'hide_empty' => false, 'number' => $limit, 'orderby' => 'name', 'order' => 'ASC'];
        if ($ids) { $args['include'] = $ids; $args['orderby'] = 'include'; }
        $terms = get_terms($args);
        if (is_wp_error($terms)) { return []; }
        $items = [];
        foreach ($terms as $term) {
            $url = get_term_link($term);
            $items[] = ['_id' => 'term-' . $term->term_id, 'title' => $term->name, 'label' => $term->name, 'description' => wp_strip_all_tags($term->description), 'slug' => $term->slug, 'image' => ['url' => ''], 'link' => ['url' => is_wp_error($url) ? '' : $url]];
        }
        return $items;
    }

    private static function catalog(array $settings, int $limit): array
    {
        $path = $settings['catalog_path'] ?? '';
        if (!is_string($path) || !RequestValidator::isPath($path)) { return []; }
        $response = Plugin::api()->request('category', ['path' => $path]);
        if (is_wp_error($response)) { return []; }
        $children = $response['children'] ?? null;
        if (!is_array($children)) { return []; }
        $url = $settings['catalog_url']['url'] ?? '';
        $url = is_string($url) ? esc_url_raw($url, ['http', 'https']) : '';
        $items = [];
        foreach (array_slice($children, 0, $limit) as $child) {
            if (!is_array($child) || !is_string($child['name'] ?? null) || !is_string($child['path'] ?? null) || !RequestValidator::isPath($child['path'])) { continue; }
            $queryKey = is_string($settings['catalog_query_key'] ?? null) ? sanitize_key($settings['catalog_query_key']) : 'sw_path';
            $items[] = ['_id' => 'catalog-' . absint($child['id'] ?? 0), 'title' => $child['name'], 'label' => $child['name'], 'description' => '', 'slug' => $child['slug'] ?? '', 'image' => ['url' => ''], 'link' => ['url' => $url !== '' ? add_query_arg($queryKey ?: 'sw_path', $child['path'], $url) : '']];
        }
        return $items;
    }
}
