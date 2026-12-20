<?php
/**
 * Plugin Name: Superworld Core
 * Description: Superworld website, Elementor presentation, product catalog, inquiry cart and support.
 * Version: 0.6.0
 * Requires at least: 6.8
 * Requires PHP: 8.3
 * License: GPL-2.0-or-later
 * Text Domain: superworld-core
 */

defined('ABSPATH') || exit;

define('SUPERWORLD_CORE_VERSION', '0.6.0');
define('SUPERWORLD_CORE_FILE', __FILE__);
define('SUPERWORLD_CORE_PATH', __DIR__ . '/');

require_once __DIR__ . '/autoload.php';

register_activation_hook(__FILE__, static function (): void {
    if (version_compare(PHP_VERSION, '8.3', '<') || version_compare(get_bloginfo('version'), '6.8', '<')) {
        wp_die(esc_html__('Superworld Core requires PHP 8.3 and WordPress 6.8 or newer.', 'superworld-core'));
    }
    $schema = \Superworld\Core\Core\Installer::install();
    if (is_wp_error($schema)) {
        wp_die(esc_html($schema->get_error_message()));
    }
    \Superworld\Core\PostTypes\EditorialRewrites::schedule();
});
register_deactivation_hook(__FILE__, static function (): void {
    wp_clear_scheduled_hook('superworld_forms_cleanup');
    \Superworld\Core\Api\CacheService::invalidate();
    // Let WordPress rebuild from the next request's active plugins, including CPT UI.
    delete_option('rewrite_rules');
});

// Preserve the native presentation's load order relative to Elementor.
add_action('plugins_loaded', static function (): void {
    if (version_compare(PHP_VERSION, '8.3', '>=') && version_compare(get_bloginfo('version'), '6.8', '>=')) {
        \Superworld\Core\Elementor\Presentation::register();
    }
}, 5);

add_action('plugins_loaded', static function (): void {
    if (version_compare(PHP_VERSION, '8.3', '<') || version_compare(get_bloginfo('version'), '6.8', '<')) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>' . esc_html__('Superworld Core needs PHP 8.3 and WordPress 6.8 or newer.', 'superworld-core') . '</p></div>';
        });
        return;
    }
    (new \Superworld\Core\Core\Plugin())->register();
});
