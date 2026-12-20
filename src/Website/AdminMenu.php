<?php
declare(strict_types=1);

namespace Superworld\Core\Website;

/** Adds the shared parent menu for the plugin's existing administration screens. */
final class AdminMenu
{
    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_menu_page(
                __('Superworld Core', 'superworld-core'),
                __('Superworld Core', 'superworld-core'),
                'manage_options',
                'superworld',
                static function (): void {
                    (new \Superworld\Core\Controllers\DiagnosticsController(\Superworld\Core\Core\Plugin::api()))->page();
                },
                'dashicons-admin-site-alt3',
                58
            );
        }, 5);
        add_action('admin_menu', static function (): void {
            remove_submenu_page('superworld', 'superworld');
        }, 99);
    }
}
