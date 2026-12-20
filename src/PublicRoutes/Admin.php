<?php
declare(strict_types=1);

namespace Superworld\Core\PublicRoutes;

use Superworld\Core\Website\Website;

final class Admin
{
    private const PAGE = 'superworld-public-routes';
    private const TABS = ['routes'=>'Routes', 'redirects'=>'Redirects', 'settings'=>'Settings'];

    public static function menu(): void
    {
        add_submenu_page('superworld', 'Public Route Management', 'Public Route Management',
            'manage_options', self::PAGE, [self::class, 'render']);
    }

    private static function url(string $tab, array $args = []): string
    {
        return add_query_arg(['page'=>self::PAGE, 'tab'=>$tab] + $args, admin_url('admin.php'));
    }

    private static function field(array $input, string $name): string
    {
        return is_string($input[$name] ?? null) ? trim(wp_unslash($input[$name])) : '';
    }

    public static function save(): void
    {
        if (!current_user_can('manage_options')) wp_die('Access denied.', '', ['response'=>403]);
        check_admin_referer('superworld_public_routes');
        $tab = self::field($_POST, 'tab');
        $config = Policy::settings();
        try {
            if (!isset(self::TABS[$tab]) || self::field($_POST, 'revision') !== self::revision($config)) {
                throw new \InvalidArgumentException('Settings changed. Reload before saving.');
            }
            $next = self::change($config, $tab, $_POST);
            if ($next !== $config && !update_option(Policy::OPTION, $next, false)) {
                throw new \InvalidArgumentException('Could not save route settings.');
            }
        } catch (\InvalidArgumentException $error) {
            wp_die(esc_html($error->getMessage()), 'Public Route Management', ['response'=>400, 'back_link'=>true]);
        }
        wp_safe_redirect(self::url($tab, ['updated'=>'1']));
        exit;
    }

    private static function revision(array $config): string
    {
        return wp_hash(serialize($config));
    }

    public static function change(array $config, string $tab, array $input): array
    {
        $op = self::field($input, 'operation');
        if ($op === 'master') {
            $config['enabled'] = isset($input['enabled']);
        } elseif ($op === 'settings' && $tab === 'settings') {
            $config['comments'] = isset($input['comments']);
            $config['pings'] = isset($input['pings']);
        } elseif (in_array($tab, ['routes', 'redirects'], true)) {
            $old = self::field($input, 'old');
            $redirect = $tab === 'redirects';
            $key = $old;
            if ($old !== '' && !isset($config[$tab][$old])) throw new \InvalidArgumentException('Rule not found.');
            if ($op === 'remove' && $old) {
                unset($config[$tab][$old]);
            } elseif ($op === 'toggle' && $old) {
                $config[$tab][$old]['enabled'] = !$config[$tab][$old]['enabled'];
            } elseif ($op === 'save') {
                $key = Policy::path(self::field($input, 'source'), !$redirect);
                if (Policy::protected($key) || ($key !== $old && isset($config[$tab][$key]))) {
                    throw new \InvalidArgumentException('Enter a unique, unprotected site path starting with /.');
                }
                $rule = ['enabled'=>isset($input['enabled'])];
                if ($redirect) {
                    $rule['destination'] = Policy::path(self::field($input, 'destination'));
                } else {
                    $rule['action'] = self::field($input, 'decision');
                    if (!in_array($rule['action'], ['allow','404'], true)) throw new \InvalidArgumentException('Invalid rule action.');
                    $rule['noindex'] = isset($input['noindex']);
                }
                unset($config[$tab][$old]);
                $config[$tab][$key] = $rule;
            } else {
                throw new \InvalidArgumentException('Invalid rule change.');
            }
            Policy::validate($config);
            if ($redirect && !empty($config[$tab][$key]['enabled'])) {
                $target = $config[$tab][$key]['destination'];
                if (self::probe($target)['status'] !== 200) {
                    throw new \InvalidArgumentException('Use the final public destination. The requested URL did not return HTTP 200.');
                }
            }
        } else {
            throw new \InvalidArgumentException('Invalid operation.');
        }
        return $config;
    }

    /** Public, cookie-free HTTP request. No redirects or user-controlled host. */
    private static function probe(string $path): array
    {
        $response = wp_remote_get(Policy::url($path), [
            'redirection'=>0, 'timeout'=>10, 'limit_response_size'=>131072, 'cookies'=>[],
        ]);
        return [
            'status'=>(int) wp_remote_retrieve_response_code($response),
            'destination'=>(string) wp_remote_retrieve_header($response, 'location'),
            'noindex'=>(bool) preg_match('~<meta\b[^>]*name=["\']robots["\'][^>]*\bnoindex\b~i', wp_remote_retrieve_body($response)),
        ];
    }

    public static function test(string $input, array $config): array
    {
        $path = Policy::path($input);
        if (!$path) return ['Error'=>'Enter a site path starting with / without a query or fragment.'];
        $result = Policy::decide($path, $config);
        $action = $result['action'];
        if ($action === 'protected') {
            return [
                'Expected HTTP status'=>'Controlled by WordPress and the visitor’s permissions',
                'Matching rule'=>'Protected system route',
                'Redirect destination'=>'WordPress controls redirects',
                'Noindex'=>'Controlled by WordPress',
            ];
        }
        $catalog = str_starts_with($path, '/products/') && Website::enabled() ? Website::catalogRoutes()[$path] ?? null : null;
        $status = (int) $action;
        $destination = $result['destination'] ? Policy::url($result['destination']) : '';
        if (!$status) {
            $check = self::probe($path);
            $status = $check['status'];
            $destination = $check['destination'];
            $result['noindex'] = $result['noindex'] || $check['noindex'];
        }
        return [
            'Expected HTTP status'=>$status ?: 'Unavailable',
            'Matching rule'=>$result['rule'] ? $result['rule'] . ' (' . ucfirst($action) . ')' : 'Native routing',
            'Catalogue'=>$catalog ? ucfirst($catalog['type']) : '—',
            'Redirect destination'=>$destination ?: '—',
            'Noindex'=>$result['noindex'] || !get_option('blog_public') ? 'Yes' : 'No',
        ];
    }

    private static function form(string $tab, array $config, string $op = '', string $old = ''): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        $fields = [
            'action'=>'superworld_public_routes', '_wpnonce'=>wp_create_nonce('superworld_public_routes'),
            'tab'=>$tab, 'revision'=>self::revision($config), 'old'=>$old,
        ];
        if ($op) $fields['operation'] = $op;
        foreach ($fields as $key => $value) {
            echo '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr($value) . '">';
        }
    }

    public static function render(): void
    {
        if (!current_user_can('manage_options')) wp_die('Access denied.');
        $tab = self::field($_GET, 'tab');
        if (!isset(self::TABS[$tab])) $tab = 'routes';
        $config = Policy::settings();
        $test = self::field($_GET, 'test');
        $search = self::field($_GET, 's');
        $edit = self::field($_GET, 'edit');
        if ($tab !== 'settings' && !isset($config[$tab][$edit])) $edit = '';
        require SUPERWORLD_CORE_PATH . 'templates/admin-public-routes.php';
    }
}
