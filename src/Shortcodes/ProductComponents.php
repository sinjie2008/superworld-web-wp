<?php
declare(strict_types=1);

namespace Superworld\Core\Shortcodes;

use Superworld\Core\Api\RequestValidator;
use Superworld\Core\Core\Assets;
use Superworld\Core\Core\ComponentKeys;
use Superworld\Core\Core\Template;

/** Small API islands; the host/Elementor retains ownership of the page. */
final class ProductComponents
{
    private const SHORTCODES = [
        'superworld_products' => '',
        'superworld_product_category' => 'general',
        'superworld_product_family' => 'general/emc',
        'superworld_product_series' => 'general/emc/a4k',
    ];
    public function __construct(private Assets $assets) {}

    public function register(): void
    {
        foreach (self::SHORTCODES as $tag => $path) {
            add_shortcode($tag, [$this, 'render']);
        }
    }

    public function render(array|string $attributes = [], ?string $content = null, string $tag = 'superworld_products'): string
    {
        $atts = shortcode_atts(['path' => self::SHORTCODES[$tag] ?? '', 'key' => '', 'inquiry_url' => '', 'catalog_url' => '', 'catalog_key' => 'products', 'section' => 'all'], $attributes, $tag);
        if (!is_string($atts['path']) || ($atts['path'] !== '' && !RequestValidator::isPath($atts['path']))) {
            return Template::render('error', ['message' => __('A valid product path is required.', 'superworld-core'), 'correlationId' => '']);
        }
        $baseKey = is_string($atts['key']) && preg_match('/\A[a-z0-9_-]{1,40}\z/D', $atts['key'])
            ? $atts['key'] : str_replace('superworld_', '', $tag);
        return $this->renderInstance($atts, ComponentKeys::allocate($baseKey));
    }

    /** Render an already reserved key when Specification Search opens a series. */
    public function renderInstance(array $atts, string $key): string
    {
        $queryKey = 'swc_' . $key . '_path';
        $path = $atts['path'];
        if (isset($_GET[$queryKey])) {
            $requested = $_GET[$queryKey];
            if (is_string($requested)) {
                $requested = wp_unslash($requested);
                if ($requested === '' || RequestValidator::isPath($requested)) {
                    $path = $requested;
                }
            }
        }
        $urls = [];
        foreach (['tree', 'resolve', 'categories', 'series', 'fields', 'parts', 'facets', 'search'] as $operation) {
            $urls[$operation] = rest_url('superworld/v1/' . $operation);
        }
        $this->assets->components();
        $catalogKey = ($atts['catalog_url'] ?? '') === '' ? $key
            : (is_string($atts['catalog_key'] ?? null) && preg_match('/\A[a-z0-9_-]{1,40}\z/D', $atts['catalog_key']) ? $atts['catalog_key'] : 'products');
        return Template::render('component', [
            'instance' => 'swc-' . wp_generate_uuid4(),
            'config' => ['kind' => 'catalog', 'path' => $path, 'key' => $key, 'queryKey' => $queryKey, 'urls' => $urls,
                'catalogKey' => $catalogKey, 'catalogQueryKey' => 'swc_' . $catalogKey . '_path',
                'section' => in_array($atts['section'] ?? 'all', ['all', 'overview', 'dimensions', 'summary', 'table'], true) ? ($atts['section'] ?? 'all') : 'all',
                'assets' => plugin_dir_url(SUPERWORLD_CORE_FILE) . 'assets/reference/',
                'catalogUrl' => self::localUrl($atts['catalog_url'] ?? '', get_permalink() ?: home_url('/')),
                'inquiryUrl' => self::localUrl($atts['inquiry_url'] ?? '', home_url('/inquiry/'))],
        ]);
    }

    public static function localUrl(mixed $url, string $fallback): string
    {
        if (!is_string($url) || $url === '') {
            return $fallback;
        }
        $url = wp_validate_redirect($url, $fallback);
        $url = \WP_Http::make_absolute_url($url, home_url('/'));
        $home = wp_parse_url(home_url('/'));
        $parts = wp_parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])
            || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || strtolower($parts['host'] ?? '') !== strtolower($home['host'] ?? '')
            || strtolower($parts['scheme'] ?? '') !== strtolower($home['scheme'] ?? '')
            || ($parts['port'] ?? (($parts['scheme'] ?? '') === 'https' ? 443 : 80))
                !== ($home['port'] ?? (($home['scheme'] ?? '') === 'https' ? 443 : 80))) {
            return $fallback;
        }
        return $url;
    }
}
