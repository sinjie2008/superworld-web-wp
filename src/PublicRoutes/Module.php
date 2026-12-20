<?php
declare(strict_types=1);

namespace Superworld\Core\PublicRoutes;

use Superworld\Core\Website\Website;

final class Module
{
    public static function register(): void
    {
        Discussion::register();
        add_action('wp_sitemaps_init', [Sitemap::class, 'register'], 50);
        add_action('admin_menu', [Admin::class, 'menu']);
        add_action('admin_post_superworld_public_routes', [Admin::class, 'save']);
        add_action('template_redirect', [self::class, 'dispatch'], -100);
        add_filter('wp_robots', [self::class, 'robots'], 99);
    }

    private static function decision(): array
    {
        $path = Policy::path(preg_replace('~/+~', '/', Website::path()));
        return Policy::decide($path, Policy::settings());
    }

    public static function robots(array $robots): array
    {
        if (self::decision()['noindex']) {
            unset($robots['index']);
            $robots['noindex'] = true;
        }
        return $robots;
    }

    public static function dispatch(): void
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || is_customize_preview()
            || (defined('REST_REQUEST') && REST_REQUEST) || is_robots() || is_favicon()
            || (Website::path() === '/' && (get_query_var('sitemap') || get_query_var('sitemap-stylesheet')))) return;
        if (is_user_logged_in() && (is_preview() || isset($_GET['elementor-preview']) || isset($_GET['swn_native_review']))
            && (current_user_can('edit_posts') || current_user_can('edit_pages'))) return;

        $result = self::decision();
        // Allow delegates to WordPress. It never forces a successful query or status.
        if ($result['action'] === '301' && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
            $target = Policy::url($result['destination']);
            if (!empty($_SERVER['QUERY_STRING'])) $target .= '?' . wp_unslash($_SERVER['QUERY_STRING']);
            if (wp_safe_redirect($target, 301, 'Superworld Core')) exit;
        }
        if ($result['action'] !== '404') return;

        global $wp_query;
        $wp_query->set_404();
        $wp_query->posts = [];
        $wp_query->post_count = 0;
        $wp_query->post = $GLOBALS['post'] = null;
        $wp_query->queried_object = null;
        $wp_query->queried_object_id = 0;
        // Query arguments must not turn a restricted path into a sitemap or catalogue response.
        set_query_var('sitemap', '');
        set_query_var('sitemap-stylesheet', '');
        set_query_var('sw_product_path', '');
        status_header(404);
        nocache_headers();
        add_filter('redirect_canonical', '__return_false', PHP_INT_MAX);
        remove_action('template_redirect', 'wp_old_slug_redirect');
        remove_action('template_redirect', [Website::class, 'redirects'], 1);
        remove_action('template_redirect', [\Superworld\ElementorNative\NewsNavigation::class, 'redirectLegacy'], 0);
        add_filter('template_include', static fn($template) => get_404_template() ?: $template, PHP_INT_MAX);
    }
}
