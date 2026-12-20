<?php
declare(strict_types=1);

namespace Superworld\Core\Api;

/** Resolve backend media links without fetching them or exposing credentials. */
final class AssetUrl
{
    /** Resolve an image only if this exact public reference has a current managed attachment. */
    public static function attachment(mixed $value): int
    {
        if (self::managedConnection()) return 0;
        $resolved = self::resolve($value);
        $map = get_option('superworld_fecs_image_map', []);
        return (int) ($map['byUrl'][$resolved] ?? 0);
    }

    public static function managedConnection(): bool
    {
        return isset(\Superworld\Core\Sync\Connection::settings()['active']);
    }

    public static function managed(mixed $value): string
    {
        $attachment = self::attachment($value);
        $url = $attachment ? wp_get_attachment_image_url($attachment, 'full') : false;
        return $url ?: self::resolve($value);
    }

    public static function resolve(mixed $value): string
    {
        if (!is_string($value) || $value === '' || strlen($value) > 16384 || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) {
            return '';
        }
        $parts = wp_parse_url($value);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }
        if (!isset($parts['scheme'])) {
            $base = \Superworld\Core\Sync\Connection::active()->url;
            $baseParts = is_string($base) ? wp_parse_url($base) : false;
            if (!is_array($baseParts) || isset($baseParts['user']) || isset($baseParts['pass']) || !isset($baseParts['host'])) {
                return '';
            }
            $reference = str_starts_with($value, '../') ? rtrim($base, '/') . '/' : dirname(rtrim($base, '/')) . '/';
            $apiBase = rtrim($base, '/');
            // FECS returns public /api paths relative to its own installation root.
            $value = str_starts_with($value, '/api/') && str_ends_with($apiBase, '/api')
                ? substr($apiBase, 0, -4) . $value
                : \WP_Http::make_absolute_url($value, $reference);
            $parts = wp_parse_url($value);
        }
        return is_array($parts) && isset($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) ? esc_url_raw($value, ['http', 'https']) : '';
    }
}
