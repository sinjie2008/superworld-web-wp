<?php
declare(strict_types=1);

namespace Superworld\Core\PublicRoutes;

/** Filter IDs before WordPress counts pages, so empty maps disappear from the index. */
final class NativeSitemaps
{
    private static array $canonical = [];

    public static function register(): void
    {
        add_filter('wp_sitemaps_posts_query_args', [self::class, 'posts'], 20, 2);
        add_filter('wp_sitemaps_posts_entry', [self::class, 'entry'], 20, 2);
        add_filter('wp_sitemaps_taxonomies_query_args', [self::class, 'terms'], 20, 2);
        add_filter('wp_sitemaps_users_query_args', [self::class, 'users'], 20);
    }

    private static function path(string $url): string
    {
        $base = rtrim(home_url('/'), '/');
        if (!str_starts_with($url, $base . '/')) return '';
        return Policy::path((string) wp_parse_url(substr($url, strlen($base)), PHP_URL_PATH));
    }

    public static function posts(array $args, string $type): array
    {
        $config = Policy::settings();
        $documents = get_option('superworld_website_documents', [])['pages'] ?? [];
        $posts = get_posts([
            'post_type'=>$type, 'post_status'=>'publish', 'numberposts'=>-1,
            'update_post_meta_cache'=>$type === 'page', 'update_post_term_cache'=>false,
        ]);
        foreach ($posts as $post) {
            $path = self::path((string) get_permalink($post));
            $decision = Policy::decide($path, $config);
            // A flat Page may back a virtual canonical URL. Only substitute
            // a redirect target if the same document owns that destination.
            $target = $decision['destination'];
            if ($type === 'page' && $target && (int) ($documents[$target] ?? 0) === $post->ID) {
                self::$canonical[$post->ID] = Policy::url($target);
                $path = $target;
            }
            if (!Sitemap::includePath($path, $config)
                || ($type === 'page' && get_post_meta($post->ID, '_swn_brochure_library', true) === '1')) {
                $args['post__not_in'][] = $post->ID;
            }
        }
        return $args;
    }

    public static function entry(array $entry, \WP_Post $post): array
    {
        if (isset(self::$canonical[$post->ID])) $entry['loc'] = self::$canonical[$post->ID];
        return $entry;
    }

    public static function terms(array $args, string $taxonomy): array
    {
        $config = Policy::settings();
        $terms = get_terms(['taxonomy'=>$taxonomy, 'hide_empty'=>true, 'update_term_meta_cache'=>false]);
        if (is_wp_error($terms)) return $args;
        foreach ($terms as $term) {
            $url = get_term_link($term);
            if (is_wp_error($url) || !Sitemap::includePath(self::path($url), $config)) {
                $args['exclude'][] = $term->term_id;
            }
        }
        return $args;
    }

    public static function users(array $args): array
    {
        $config = Policy::settings();
        $authors = get_users(['has_published_posts'=>$args['has_published_posts'] ?? true, 'fields'=>['ID','user_nicename']]);
        foreach ($authors as $author) {
            $url = get_author_posts_url((int) $author->ID, $author->user_nicename);
            if (!Sitemap::includePath(self::path($url), $config)) $args['exclude'][] = (int) $author->ID;
        }
        return $args;
    }
}
