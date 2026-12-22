<?php
declare(strict_types=1);

namespace Superworld\Core\Shortcodes;

use Superworld\Core\Api\AssetUrl;
use Superworld\Core\Api\RequestValidator;
use Superworld\Core\Core\Assets;
use Superworld\Core\Core\ComponentKeys;
use Superworld\Core\Core\Plugin;
use Superworld\Core\Core\Template;
use Superworld\Core\Sync\ResilientApi;
use Superworld\Core\Website\Website;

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
        $atts = shortcode_atts(['path' => self::SHORTCODES[$tag] ?? '', 'key' => '', 'inquiry_url' => '', 'catalog_url' => '', 'catalog_key' => 'products', 'section' => 'all', 'show_dimensions' => 'no', 'family_visual' => '', 'allow_query' => 'yes', 'series_paths' => []], $attributes, $tag);
        if (!is_string($atts['path']) || ($atts['path'] !== '' && !RequestValidator::isPath($atts['path']))) {
            return Template::render('error', ['message' => __('A valid product path is required.', 'superworld-core'), 'correlationId' => '']);
        }
        $baseKey = is_string($atts['key']) && preg_match('/\A[a-z0-9_-]{1,40}\z/D', $atts['key'])
            ? $atts['key'] : str_replace('superworld_', '', $tag);
        $atts['show_dimensions'] = $tag === 'superworld_product_series' && ($atts['show_dimensions'] ?? 'no') === 'yes' ? 'yes' : 'no';
        // Structured input from the widget only. Preserve the public shortcode attributes.
        if (is_array($attributes) && is_array($attributes['button_labels'] ?? null) && $attributes['button_labels']) {
            $atts['button_labels'] = $attributes['button_labels'];
        }
        return $this->renderInstance($atts, ComponentKeys::allocate($baseKey));
    }

    /** Render an already reserved key when Specification Search opens a series. */
    public function renderInstance(array $atts, string $key): string
    {
        $queryKey = 'swc_' . $key . '_path';
        $path = $atts['path'];
        $allowQuery = !is_string($atts['allow_query'] ?? null) || strtolower(trim($atts['allow_query'])) !== 'no';
        if ($allowQuery && isset($_GET[$queryKey])) {
            $requested = $_GET[$queryKey];
            if (is_string($requested)) {
                $requested = wp_unslash($requested);
                if ($requested === '' || RequestValidator::isPath($requested)) {
                    $path = $requested;
                }
            }
        }
        $urls = [];
        foreach (['tree', 'resolve', 'categories', 'series', 'fields', 'parts', 'facets', 'search', 'summary', 'category-summaries'] as $operation) {
            $urls[$operation] = rest_url('superworld/v1/' . $operation);
        }
        $seriesPaths = [];
        if (!$allowQuery && ($atts['section'] ?? '') === 'table' && is_array($atts['series_paths'] ?? null)) {
            foreach ($atts['series_paths'] as $candidate) {
                if (is_string($candidate) && RequestValidator::isPath($candidate)) {
                    $seriesPaths[$candidate] = $candidate;
                }
            }
        }
        $this->assets->components();
        $catalogKey = ($atts['catalog_url'] ?? '') === '' ? $key
            : (is_string($atts['catalog_key'] ?? null) && preg_match('/\A[a-z0-9_-]{1,40}\z/D', $atts['catalog_key']) ? $atts['catalog_key'] : 'products');
        return Template::render('component', [
            'instance' => 'swc-' . wp_generate_uuid4(),
            'config' => ['kind' => 'catalog', 'path' => $path, 'allowQuery' => $allowQuery, 'key' => $key, 'queryKey' => $queryKey, 'urls' => $urls,
                'catalogKey' => $catalogKey, 'catalogQueryKey' => 'swc_' . $catalogKey . '_path',
                'categoryMedia' => self::categoryMedia($path), 'managedCategoryMedia' => AssetUrl::managedConnection(),
                'seriesPaths' => array_values($seriesPaths),
                ...(!empty($atts['button_labels']) ? ['buttonLabels'=>$atts['button_labels']] : []),
                'section' => in_array($atts['section'] ?? 'all', ['all', 'overview', 'dimensions', 'summary', 'table'], true) ? ($atts['section'] ?? 'all') : 'all',
                'showDimensions' => ($atts['show_dimensions'] ?? 'no') === 'yes',
                'assets' => plugin_dir_url(SUPERWORLD_CORE_FILE) . 'assets/reference/',
                'routeUrls' => apply_filters('superworld_core/catalog_route_urls', []),
                'familyVisual' => self::localUrl($atts['family_visual'] ?? '', ''),
                'catalogUrl' => self::localUrl($atts['catalog_url'] ?? '', get_permalink() ?: home_url('/')),
                'inquiryUrl' => self::localUrl($atts['inquiry_url'] ?? '', home_url('/inquiry/'))],
        ]);
    }

    private static function categoryMedia(string $path): array
    {
        $images = [];
        if (!AssetUrl::managedConnection()) {
            $legacy = get_option('superworld_fecs_image_map', []);
            foreach ($legacy['byCategory'] ?? [] as $category => $attachment) {
                if ($path === '' || str_starts_with($category, $path . '/')) {
                    $images[$category] = wp_get_attachment_image_url((int) $attachment, 'full') ?: '';
                }
            }
            return $images;
        }

        // Only the index and group views render icons for the categories below each family.
        if (str_contains($path, '/')) return [];
        $paths = [];
        foreach (Website::catalogRoutes() as $url => $route) {
            if ($route['type'] !== 'group') continue;
            $group = $route['node'];
            if ($path !== '' && $path !== $group['path'] && $path !== basename($url)) continue;
            foreach ($group['children'] as $family) {
                if ($family['type'] !== 'category') continue;
                foreach ($family['children'] as $category) {
                    if ($category['type'] === 'category') {
                        $paths[] = $category['path'];
                    }
                }
            }
        }
        if (!$paths) return [];

        $api = Plugin::api();
        $details = $api instanceof ResilientApi ? $api->categoryDetails($paths) : [];
        foreach ($paths as $category) {
            $detail = $details[$category] ?? $api->request('category', ['path' => $category]);
            if (is_wp_error($detail) || ($detail['resource']['path'] ?? null) !== $category) continue;
            $icon = AssetUrl::resolve($detail['media']['category_icon_image_media_id'] ?? null);
            if ($icon !== '') $images[$category] = $icon;
        }
        return $images;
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
