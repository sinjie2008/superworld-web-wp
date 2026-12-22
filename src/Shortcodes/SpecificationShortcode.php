<?php
declare(strict_types=1);

namespace Superworld\Core\Shortcodes;

use Superworld\Core\Api\RequestValidator;
use Superworld\Core\Core\Assets;
use Superworld\Core\Core\ComponentKeys;
use Superworld\Core\Core\Template;

final class SpecificationShortcode
{
    private int $count = 0;

    public function __construct(private Assets $assets) {}

    public function register(): void
    {
        add_shortcode('superworld_spec_search', [$this, 'render']);
    }

    public function render(array|string $attributes = []): string
    {
        $atts = shortcode_atts(['key' => 'spec', 'inquiry_url' => '', 'catalog_url' => '', 'catalog_key' => 'products', 'title' => ''], $attributes, 'superworld_spec_search');
        $labels = is_array($attributes) && is_array($attributes['button_labels'] ?? null) ? $attributes['button_labels'] : [];
        $baseKey = is_string($atts['key']) && preg_match('/\A[a-z0-9_-]{1,40}\z/D', $atts['key']) ? $atts['key'] : 'spec';
        $key = ComponentKeys::allocate($baseKey);
        $this->count++;
        $pathKey = 'swc_' . $key . '_path';
        if (isset($_GET[$pathKey]) && is_string($_GET[$pathKey])) {
            $path = wp_unslash($_GET[$pathKey]);
            if ($path !== '' && RequestValidator::isPath($path)) {
                return (new ProductComponents($this->assets))->renderInstance(['path' => $path, 'inquiry_url' => $atts['inquiry_url'], 'button_labels' => $labels], $key);
            }
        }
        $urls = [];
        foreach (['tree', 'resolve', 'categories', 'series', 'fields', 'parts', 'facets', 'search'] as $operation) {
            $urls[$operation] = rest_url('superworld/v1/' . $operation);
        }
        $endpoints = [];
        foreach (['rootCategories' => 'root-categories', 'productCategories' => 'product-categories', 'facets' => 'facets', 'products' => 'products'] as $name => $route) {
            $endpoints[$name] = rest_url('superworld/v1/spec-search/' . $route);
        }
        $this->assets->components();
        $catalogKey = $atts['catalog_url'] === '' ? $key : (is_string($atts['catalog_key']) && preg_match('/\A[a-z0-9_-]{1,40}\z/D', $atts['catalog_key']) ? $atts['catalog_key'] : 'products');
        return Template::render('spec-search', ['instance' => 'swc-' . wp_generate_uuid4(), 'config' => [
            'kind' => 'spec', 'key' => $key, 'queryPrefix' => 'swc_' . $key . '_', 'allowLegacyQuery' => $this->count === 1,
            'urls' => $urls, 'endpoints' => $endpoints, 'assets' => plugin_dir_url(SUPERWORLD_CORE_FILE) . 'assets/reference/',
            'inquiryUrl' => ProductComponents::localUrl($atts['inquiry_url'], home_url('/inquiry/')),
            'catalogUrl' => ProductComponents::localUrl($atts['catalog_url'], get_permalink() ?: home_url('/')),
            'catalogQueryKey' => 'swc_' . $catalogKey . '_path',
            'routeUrls' => apply_filters('superworld_core/catalog_route_urls', []),
            'rootOrder' => apply_filters('superworld_core/spec_root_order', []),
            ...($labels ? ['buttonLabels'=>$labels] : []),
            'title' => is_string($atts['title']) ? wp_strip_all_tags($atts['title']) : '',
        ]]);
    }
}
