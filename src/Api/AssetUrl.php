<?php
declare(strict_types=1);

namespace Superworld\Core\Api;

/** Resolve backend media links without fetching them or exposing credentials. */
final class AssetUrl
{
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
            $base = defined('SUPERWORLD_PRODUCT_API_BASE_URL') ? SUPERWORLD_PRODUCT_API_BASE_URL : '';
            $baseParts = is_string($base) ? wp_parse_url($base) : false;
            if (!is_array($baseParts) || isset($baseParts['user']) || isset($baseParts['pass']) || !isset($baseParts['host'])) {
                return '';
            }
            $reference = str_starts_with($value, '../') ? rtrim($base, '/') . '/' : dirname(rtrim($base, '/')) . '/';
            $value = \WP_Http::make_absolute_url($value, $reference);
            $parts = wp_parse_url($value);
        }
        return is_array($parts) && isset($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) ? esc_url_raw($value, ['http', 'https']) : '';
    }
}
