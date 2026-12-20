<?php
declare(strict_types=1);

namespace Superworld\Core\PublicRoutes;

/** Pure path decisions shared by the front end, tester and sitemap. */
final class Policy
{
    public const OPTION = 'superworld_public_routes';

    public static function settings(): array
    {
        return (array) get_option(self::OPTION, []) + [
            'enabled' => true, 'routes' => [], 'redirects' => [],
            'comments' => true, 'pings' => true,
        ];
    }

    /** Keys are site-relative. A final /* matches descendants only. */
    public static function path(string $input, bool $pattern = false): string
    {
        if (strlen($input) > 1024 || !str_starts_with($input, '/') || str_contains($input, '//')
            || preg_match('/%(?![a-f0-9]{2})|%2f/i', $input)) return '';
        $path = strtolower(rawurldecode($input));
        $wild = $pattern && str_ends_with($path, '/*');
        if ($wild) $path = substr($path, 0, -1);
        if (!preg_match('~^/[\pL\pN/._\x2d\pM\x7e]*$~uD', $path)
            || preg_match('~/(?:\.{1,2})(?:/|$)~', $path)) return '';
        return $wild ? $path . '*' : (rtrim($path, '/') ?: '/');
    }

    public static function protected(string $path): bool
    {
        return !$path || preg_match('~^/(?:wp-(?:admin|includes|content|json)(?:/|$)|(?:wp-[a-z0-9-]+|xmlrpc)\.php(?:/|$)|(?:wp-)?sitemap[^/]*\.(?:xml|xsl)|robots\.txt|favicon\.ico|\.well-known(?:/|$))~i', $path)
            || str_starts_with($path . '/', '/' . strtolower(rest_get_url_prefix()) . '/');
    }

    public static function url(string $path): string
    {
        return home_url(user_trailingslashit($path));
    }

    public static function decide(string $path, array $config): array
    {
        $native = ['action'=>'native', 'rule'=>'', 'destination'=>'', 'noindex'=>false];
        if (self::protected($path)) return ['action'=>'protected'] + $native;

        $exact = $config['routes'][$path] ?? [];
        if (empty($exact['enabled'])) $exact = [];
        $wildcard = [];
        $match = '';
        foreach ($config['routes'] as $key => $row) {
            if ($row['enabled'] && str_ends_with($key, '/*') && strlen($key) > strlen($match)
                && str_starts_with($path, substr($key, 0, -1))) {
                $wildcard = $row;
                $match = $key;
            }
        }
        $rule = $exact ?: $wildcard;
        $native['noindex'] = !empty($rule['noindex']);
        if (!$config['enabled']) return $native;
        $redirect = $config['redirects'][$path] ?? [];
        if (!$exact && !empty($redirect['enabled'])) {
            return ['action'=>'301', 'rule'=>$path, 'destination'=>$redirect['destination']] + $native;
        }
        return $rule ? ['action'=>$rule['action'], 'rule'=>$exact ? $path : $match] + $native : $native;
    }

    /** Validate both ends on every change, including re-enabling an old rule. */
    public static function validate(array $config): void
    {
        $config['enabled'] = true;
        foreach ($config['redirects'] as $from => $row) {
            $to = $row['destination'];
            if ($from === $to || self::protected($to) || isset($config['redirects'][$to])) {
                throw new \InvalidArgumentException('Redirect loops, chains and protected destinations are not allowed.');
            }
            if ($row['enabled'] && self::decide($to, $config)['action'] === '404') {
                throw new \InvalidArgumentException('The destination is blocked by a route rule.');
            }
        }
    }
}
