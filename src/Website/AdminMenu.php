<?php
declare(strict_types=1);

namespace Superworld\Core\Website;

use Superworld\Core\Elementor\Native\Admin as Widgets;
use Superworld\Core\Forms\Admin as Forms;
use Superworld\Core\PublicRoutes\Admin as Routes;
use Superworld\Core\Sync\Admin as Database;

final class AdminMenu
{
    private const PARENT = 'superworld';
    private const LEGACY = 'superworld-core';
    public const DATABASE = 'superworld-database';
    public const FORMS = 'superworld-inquiries';
    public const SUPPORT = 'superworld-support';
    public const FORM_SETTINGS = 'superworld-form-settings';
    public const ROUTES = 'superworld-public-routes';
    private const WIDGETS = 'superworld-native-widgets';

    // Forms retain their original page slugs, including links in notification emails.
    private const TABS = [
        self::DATABASE => ['api' => 'API & Sync', 'database' => 'Database', 'logs' => 'Logs'],
        self::FORMS => [
            self::FORMS => 'Inquiry Cart Submissions',
            self::SUPPORT => 'Support Form Submissions',
            self::FORM_SETTINGS => 'Form Settings',
        ],
        self::ROUTES => ['routes' => 'Routes', 'redirects' => 'Redirects', 'settings' => 'Settings'],
    ];

    public static function register(Database $database, ?Forms $forms): void
    {
        add_action('admin_menu', static function () use ($database, $forms): void {
            // Older Tools bookmarks must reach admin.php before WordPress resolves the page hook.
            global $pagenow;
            if ($pagenow === 'tools.php' && self::currentGroup() && current_user_can('manage_options')
                && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
                wp_safe_redirect(admin_url('admin.php?' . wp_unslash($_SERVER['QUERY_STRING'] ?? '')));
                exit;
            }
            $title = __('Superworld Core', 'superworld-core');
            $api = [$database, 'render'];
            add_menu_page($title, $title, 'manage_options', self::PARENT, $api, 'dashicons-admin-site-alt3', 58);

            $unavailable = static function (): void {
                wp_die(esc_html__('Check database health before accessing submissions.', 'superworld-core'), '', ['response' => 503]);
            };
            $pages = [
                self::DATABASE => [__('API & Database Management', 'superworld-core'), $api],
                self::FORMS => [__('Forms Management', 'superworld-core'), $forms ? fn() => $forms->renderList('inquiry') : $unavailable],
                self::ROUTES => [__('Public Route Management', 'superworld-core'), [Routes::class, 'render']],
                self::WIDGETS => [__('Native Widgets', 'superworld-core'), [Widgets::class, 'page']],
            ];
            foreach ($pages as $slug => [$label, $callback]) {
                add_submenu_page(self::PARENT, $label, $label, 'manage_options', $slug, $callback);
            }
            // WordPress links the parent to the first remaining submenu.
            remove_submenu_page(self::PARENT, self::PARENT);

            self::hidden(self::LEGACY, $pages[self::DATABASE][0], $api);
            if ($forms) {
                self::hidden(self::SUPPORT, $pages[self::FORMS][0], fn() => $forms->renderList('support'));
                self::hidden(self::FORM_SETTINGS, $pages[self::FORMS][0], [$forms, 'renderSettings']);
            }
        }, 5);

        add_filter('parent_file', static fn($parent) => self::currentGroup() ? self::PARENT : $parent);
        add_filter('submenu_file', static fn($submenu) => self::currentGroup() ?? $submenu);
    }

    private static function hidden(string $slug, string $title, callable $callback): void
    {
        // Register an admin.php screen without a visible sidebar entry.
        $hook = add_submenu_page('', $title, $title, 'manage_options', $slug, $callback);
        if ($hook) {
            remove_submenu_page('', $slug);
            add_action('load-' . $hook, static function () use ($title): void {
                $GLOBALS['title'] = $title;
            });
        }
    }

    public static function currentGroup(): ?string
    {
        global $plugin_page;
        return match ($plugin_page ?? '') {
            self::PARENT, self::LEGACY, self::DATABASE => self::DATABASE,
            self::FORMS, self::SUPPORT, self::FORM_SETTINGS => self::FORMS,
            self::ROUTES => self::ROUTES,
            self::WIDGETS => self::WIDGETS,
            default => null,
        };
    }

    public static function formPage(string $kind): string
    {
        return $kind === 'inquiry' ? self::FORMS : self::SUPPORT;
    }

    public static function hasTab(string $group, string $tab): bool
    {
        return isset(self::TABS[$group][$tab]);
    }

    public static function tab(string $group): string
    {
        $tab = $_GET['tab'] ?? '';
        return is_string($tab) && self::hasTab($group, $tab) ? $tab : array_key_first(self::TABS[$group]);
    }

    public static function url(string $group, string $tab, array $args = []): string
    {
        $query = $group === self::FORMS ? ['page' => $tab] : ['page' => $group, 'tab' => $tab];
        return add_query_arg($query + $args, admin_url('admin.php'));
    }

    public static function tabs(string $group, string $active): void
    {
        echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__('Superworld Core administration', 'superworld-core') . '">';
        foreach (self::TABS[$group] as $tab => $label) {
            $current = $tab === $active;
            echo '<a class="' . ($current ? 'nav-tab nav-tab-active' : 'nav-tab') . '"'
                . ($current ? ' aria-current="page"' : '') . ' href="' . esc_url(self::url($group, $tab)) . '">'
                . esc_html__($label, 'superworld-core') . '</a>';
        }
        echo '</nav>';
    }
}
