<?php
declare(strict_types=1);

namespace Superworld\Core\Website;

use Superworld\Core\Core\Plugin;

/** Site integration around the existing, independently usable Core components. */
final class Website
{
    private static ?array $source = null;
    private static ?array $catalog = null;

    public static function register(): void
    {
        add_action('init', static function (): void {
            add_rewrite_rule('^events/calendar/?$', 'index.php?pagename=events/calendar', 'top');
            add_rewrite_rule('^products/(general|automotive)/(.+?)/?$', 'index.php?sw_product_path=$matches[1]/$matches[2]', 'top');
        }, 20);
        add_filter('query_vars', static function (array $vars): array { $vars[] = 'sw_product_path'; return $vars; });
        add_filter('request', static function (array $vars): array {
            // A flat Elementor page can still own the public /tools/ route. Resolve it
            // before WordPress guesses a permalink and flattens repeated, dotted keys.
            if (self::enabled() && self::path() === '/tools/spec-search') {
                $page = (int) (get_option('superworld_website_documents')['pages']['/tools/spec-search'] ?? 0);
                if ($page && get_post_status($page) === 'publish') {
                    unset($vars['error'], $vars['pagename'], $vars['name'], $vars['attachment']);
                    $vars['page_id'] = $page;
                    add_filter('redirect_canonical', '__return_false');
                    add_filter('get_canonical_url', static fn(string $url, \WP_Post $post): string =>
                        $post->ID === $page ? home_url('/tools/spec-search/') : $url, 20, 2);
                }
            }
            if (self::enabled() && in_array(self::path(), ['/news', '/events', '/events/calendar'], true)) {
                // The editorial filter reads GET year; WordPress must not treat it as a blog archive.
                unset($vars['year']);
            }
            return $vars;
        });
        add_action('template_redirect', [self::class, 'redirects'], 1);
        add_filter('template_include', [self::class, 'template'], 99);
        add_action('wp_enqueue_scripts', [self::class, 'assets'], 100);
        add_action('wp_body_open', static function (): void { if (self::enabled()) echo '<div id="app">'; }, 0);
        add_action('wp_footer', static function (): void { if (self::enabled()) echo '</div>'; }, 0);
        add_filter('elementor/frontend/print_google_fonts', '__return_false');
        add_filter('hello_elementor_skip_link_url', static fn(): string => '#main-content');
        add_filter('body_class', static function (array $classes): array { if (self::enabled()) $classes[] = 'sw-website'; return $classes; });
        add_filter('superworld_core/catalog_route_urls', [self::class, 'catalogUrls']);
        add_filter('superworld_core/spec_root_order', static function (array $ids): array {
            if (!self::enabled()) return $ids;
            $routes = self::catalogRoutes();
            return array_values(array_filter([
                $routes['/products/general']['node']['id'] ?? null,
                $routes['/products/automotive']['node']['id'] ?? null,
            ]));
        });
        add_filter('superworld_core/catalog_category_introductions', [self::class, 'catalogCategoryIntroductions'], 10, 2);
        add_filter('pre_get_document_title', [self::class, 'title']);
        add_filter('get_canonical_url', static function (string $url): string { return get_query_var('sw_product_path') ? home_url(self::path() . '/') : $url; });
        add_action('wp_head', static function (): void {
            if (get_query_var('sw_product_path') || is_post_type_archive(['sw_news', 'sw_event'])) {
                echo '<link rel="canonical" href="' . esc_url(home_url(self::path() . '/')) . '">' . "\n";
            }
        });
        add_filter('elementor/widget/render_content', static function (string $content, object $widget): string {
            if (!self::enabled()) return $content;
            if (str_starts_with($widget->get_name(), 'swc-ew-')) {
                $content = preg_replace('~\bhref=("|\')http://(?:127\.0\.0\.1|localhost):4173/~i', 'href=$1/', $content) ?? $content;
                return preg_replace_callback('/\bhref=("|\')(\/(?!\/)[^"\']*)\1/i', static function (array $m): string {
                    $base = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
                    if ($base !== '' && ($m[2] === $base || str_starts_with($m[2], $base . '/'))) return $m[0];
                    return 'href=' . $m[1] . esc_url(home_url($m[2])) . $m[1];
                }, $content) ?? $content;
            }
            return $content;
        }, 20, 2);
        Editorial::register();
        add_filter('elementor/widget/render_content', static function (string $content, object $widget): string {
            if (self::enabled() && $widget->get_name() === 'html' && str_contains($content, '[superworld_')) return do_shortcode($content);
            return $content;
        }, 10, 2);
        add_shortcode('superworld_dynamic_product', [self::class, 'product']);
        add_shortcode('superworld_product_releases', [self::class, 'productReleases']);
    }

    public static function enabled(): bool
    {
        return is_array(get_option('superworld_website_documents'));
    }

    public static function data(): array
    {
        if (self::$source === null) {
            self::$source = json_decode((string) file_get_contents(SUPERWORLD_CORE_PATH . 'assets/website/pages.json'), true) ?: [];
            $legalPath = SUPERWORLD_CORE_PATH . 'assets/website/legal.json';
            if (is_readable($legalPath)) foreach (json_decode((string) file_get_contents($legalPath), true) ?: [] as $route => $legal) {
                if (is_string($legal['html'] ?? null)) self::$source['pages'][$route] = $legal['html'];
            }
        }
        return self::$source;
    }

    public static function assetUrl(): string
    {
        return rtrim(plugins_url('assets/website', SUPERWORLD_CORE_FILE), '/');
    }

    /** Translate only the reference's own URLs; external destinations are retained. */
    public static function markup(string $html): string
    {
        $html = str_replace('__SW_ASSET_URL__', self::assetUrl(), $html);
        $html = preg_replace('~(/assets/website/media/placeholder-\d+x\d+)\.png~', '$1.svg', $html) ?? $html;
        $html = preg_replace_callback('/\b(href|action)=("|\')(\/(?!\/)[^"\']*)\2/i', static function (array $match): string {
            $path = html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $path = preg_replace('~^/news/event-calendar(?=[/?#]|$)~', '/events/calendar', $path);
            $parts = wp_parse_url($path);
            $route = $parts['path'] ?? '/';
            if ($route !== '/' && !str_contains(basename($route), '.')) $route = trailingslashit($route);
            $url = home_url($route) . (isset($parts['query']) ? '?' . $parts['query'] : '') . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
            return $match[1] . '=' . $match[2] . esc_url($url) . $match[2];
        }, $html) ?? $html;
        return $html;
    }

    public static function path(): string
    {
        $path = (string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) $path = substr($path, strlen($base));
        return rtrim($path, '/') ?: '/';
    }

    public static function redirects(): void
    {
        if (!self::enabled()) return;
        $aliases = ['/news/event-calendar' => '/events/calendar/', '/terms-and-conditions' => '/terms-of-use/'];
        if (isset($aliases[self::path()])) {
            wp_safe_redirect(home_url($aliases[self::path()]) . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . wp_unslash($_SERVER['QUERY_STRING'])), 301);
            exit;
        }
    }

    public static function template(string $template): string
    {
        if (!self::enabled() || !get_query_var('sw_product_path')) return $template;
        $route = self::catalogRoutes()[self::path()] ?? null;
        if (!$route) {
            global $wp_query;
            $wp_query->set_404();
            status_header(404);
            nocache_headers();
        } else {
            global $wp_query;
            $wp_query->is_404 = false;
            status_header(200);
        }
        return SUPERWORLD_CORE_PATH . 'templates/website-route.php';
    }

    public static function title(string $title): string
    {
        if (get_query_var('sw_product_path')) {
            $route = self::catalogRoutes()[self::path()] ?? null;
            return $route ? $route['node']['name'] . ' | Superworld Electronics' : 'Page not found | Superworld Electronics';
        }
        return $title;
    }

    public static function assets(): void
    {
        if (!self::enabled()) return;
        foreach (['hello-elementor', 'hello-elementor-theme-style', 'hello-elementor-header-footer'] as $style) wp_dequeue_style($style);
        $base = self::assetUrl();
        $version = (string) filemtime(SUPERWORLD_CORE_PATH . 'assets/website/website-live.css');
        wp_enqueue_style('superworld-website', $base . '/website-live.css', ['elementor-frontend'], $version);
        wp_enqueue_style('superworld-website-integration', $base . '/integration.css', ['superworld-website'], (string) filemtime(SUPERWORLD_CORE_PATH . 'assets/website/integration.css'));
        wp_enqueue_style('superworld-editorial', $base . '/editorial.css', ['superworld-website-integration'], (string) filemtime(SUPERWORLD_CORE_PATH . 'assets/website/editorial.css'));
        // Only product URLs can need series assets. The navigation and cards
        // share the request's tree when they render, after the head is sent.
        $path = self::path();
        $seriesRoute = str_starts_with($path, '/products/')
            && (self::catalogRoutes()[$path]['type'] ?? '') === 'series';
        // The series template editor has a library permalink, not a public
        // catalog URL. Give its authorized preview the same existing assets.
        $previewId = absint($_GET['elementor-preview'] ?? 0);
        if (!$seriesRoute && $previewId && $previewId === get_queried_object_id()
            && class_exists(\Superworld\ElementorNative\DocumentView::class)
            && \Superworld\ElementorNative\DocumentView::editorEnabled($previewId)) {
            $seriesRoute = (\Superworld\ElementorNative\Context::product()['type'] ?? '') === 'series';
        }
        if ($seriesRoute) {
            wp_enqueue_style('superworld-series-layout', $base . '/series-layout.css', ['superworld-website-integration'], (string) filemtime(SUPERWORLD_CORE_PATH . 'assets/website/series-layout.css'));
            wp_enqueue_script('superworld-series-layout', plugins_url('assets/js/series-layout.js', SUPERWORLD_CORE_FILE), ['superworld-website'], (string) filemtime(SUPERWORLD_CORE_PATH . 'assets/js/series-layout.js'), true);
        }
        wp_enqueue_script('superworld-website', $base . '/website.js', ['elementor-frontend'], (string) filemtime(SUPERWORLD_CORE_PATH . 'assets/website/website.js'), true);
        wp_add_inline_script('superworld-website', 'window.SuperworldWebsite=' . wp_json_encode([
            'path' => self::path(), 'baseUrl' => rtrim(home_url('/'), '/'), 'assetUrl' => $base,
        ]) . ';if(!window.elementorFrontend?.isEditMode()){document.querySelectorAll(".sw-reference-document .elementor-widget-html").forEach(function(widget){var content=widget.querySelector(":scope > .elementor-widget-container")||widget;var fragment=document.createDocumentFragment();while(content.firstChild)fragment.appendChild(content.firstChild);widget.replaceWith(fragment);});}', 'before');
        wp_enqueue_script('superworld-editorial', plugins_url('assets/js/website-editorial.js', SUPERWORLD_CORE_FILE), ['superworld-website'], (string) filemtime(SUPERWORLD_CORE_PATH . 'assets/js/website-editorial.js'), true);
    }

    public static function materializeAssets(): void
    {
        $path = SUPERWORLD_CORE_PATH . 'assets/website/';
        $source = file_get_contents($path . 'website.css');
        if ($source === false) {
            throw new \RuntimeException('Unable to read the website stylesheet.');
        }
        $css = str_replace('__SW_ASSET_URL__/media/', './media/', $source);
        if (file_put_contents($path . 'website-live.css', $css) === false) throw new \RuntimeException('Unable to write the website stylesheet.');
    }

    /** Same public aliases and collision handling as the reference route registry. */
    public static function catalogRoutes(): array
    {
        if (self::$catalog !== null) return self::$catalog;
        $tree = Plugin::api()->request('tree');
        if (is_wp_error($tree)) return self::$catalog = [];
        $definitions = [
            'general' => ['root' => 'general-products', 'families' => ['emc' => 'emc-components', 'magnetic' => 'magnetic-components', 'transformer' => 'transformer', 'wireless-power-transfer' => 'wireless-power-transfer']],
            'automotive' => ['root' => 'automotive-products', 'families' => ['emc' => 'automotive-emc-components', 'magnetic' => 'automotive-magnetic-components', 'wireless-power-transfer' => 'automotive-wireless-power-transfer']],
        ];
        $routes = [];
        $descendants = static function (array $node) use (&$descendants): array {
            if (($node['type'] ?? '') === 'series') return [$node];
            $items = [];
            foreach ($node['children'] ?? [] as $child) $items = array_merge($items, $descendants($child));
            return $items;
        };
        foreach ($definitions as $alias => $definition) {
            foreach ($tree as $root) {
                if (($root['slug'] ?? '') !== $definition['root']) continue;
                $rootUrl = '/products/' . $alias;
                $routes[$rootUrl] = ['type' => 'group', 'node' => $root];
                foreach ($root['children'] ?? [] as $family) {
                    if (($family['type'] ?? '') !== 'category') continue;
                    $familyAlias = array_search($family['slug'], $definition['families'], true);
                    $familyUrl = $rootUrl . '/' . ($familyAlias === false ? $family['slug'] : $familyAlias);
                    $routes[$familyUrl] = ['type' => 'family', 'node' => $family];
                    $series = $descendants($family);
                    $counts = [];
                    foreach ($series as $node) { $base = preg_replace('/-series$/', '', $node['slug']); $counts[$base] = ($counts[$base] ?? 0) + 1; }
                    $occupied = array_fill_keys(array_keys($counts), true);
                    foreach ($series as $node) {
                        $base = preg_replace('/-series$/', '', $node['slug']);
                        $slug = $base;
                        if ($counts[$base] > 1) {
                            $slug = $base . '--id-' . $node['id'];
                            while (isset($occupied[$slug])) $slug .= '-' . $node['id'];
                            $occupied[$slug] = true;
                        }
                        $routes[$familyUrl . '/' . rawurlencode($slug)] = ['type' => 'series', 'node' => $node];
                    }
                }
            }
        }
        return self::$catalog = $routes;
    }

    public static function catalogUrls(array $existing): array
    {
        if (!self::enabled()) return $existing;
        foreach (self::catalogRoutes() as $url => $route) $existing[$route['node']['path']] = home_url($url . '/');
        return $existing;
    }

    /** Public catalog series in stable API order; no release dates are inferred. */
    public static function productReleases(array $attributes = []): string
    {
        $attributes = shortcode_atts(['variant' => 'home', 'use_catalog_images' => ''], $attributes, 'superworld_product_releases');
        $publishedReleases = $attributes['variant'] === 'index-releases';
        $variant = $attributes['variant'] === 'index' || $publishedReleases ? 'index' : 'home';
        $routes = self::catalogRoutes();
        $nodes = [];
        $collect = static function (array $node) use (&$collect, &$nodes): void {
            $id = $node['id'] ?? null;
            if (!is_int($id) || $id < 1 || isset($nodes[$id])) return;
            $nodes[$id] = $node;
            foreach ($node['children'] ?? [] as $child) if (is_array($child)) $collect($child);
        };
        $series = [];
        foreach ($routes as $url => $route) {
            $node = $route['node'] ?? null;
            if (!is_array($node)) continue;
            $collect($node);
            if (($route['type'] ?? '') !== 'series' || ($node['type'] ?? '') !== 'series'
                || !is_int($node['id'] ?? null) || $node['id'] < 1
                || !is_string($url) || !str_starts_with($url, '/products/')
                || !is_string($node['name'] ?? null) || !is_string($node['path'] ?? null)) continue;
            $series[$node['id']] ??= ['url' => $url, 'node' => $node];
        }
        if ($publishedReleases) {
            $series = self::publishedReleaseCards($series);
        } else {
            $preferred = 'general-products/emc-components/chip-array-ferrite-bead/a4k-series';
            foreach ($series as $id => $entry) {
                if ($entry['node']['path'] !== $preferred) continue;
                unset($series[$id]);
                $series = [$id => $entry] + $series;
                break;
            }
        }
        if ($series === []) return '<p>' . esc_html__('Product releases are currently unavailable.', 'superworld-core') . '</p>';

        $html = '';
        $image = self::assetUrl() . '/media/placeholder-' . ($variant === 'index' ? '320x220' : '250x194') . '.svg';
        foreach (array_slice($series, 0, 6) as $entry) {
            $node = $entry['node'];
            $parent = $nodes[$node['parentId'] ?? 0] ?? null;
            $category = is_array($parent) && ($parent['type'] ?? '') === 'category'
                && is_string($parent['name'] ?? null) ? $parent['name'] : __('Category information unavailable.', 'superworld-core');
            $url = home_url($entry['url'] . '/');
            if ($variant === 'index') {
                $name = $publishedReleases ? preg_replace('/\s+series$/i', ' Series', $node['name']) : $node['name'];
                $date = isset($entry['article'])
                    ? '<span><time datetime="' . esc_attr(get_the_date('Y-m-d', $entry['article'])) . '">'
                        . esc_html(get_the_date('j F Y', $entry['article'])) . '</time></span>'
                    : '';
                $visual = $attributes['use_catalog_images'] === 'yes'
                    ? '<div class="ph soft image-cover" data-swc-release-image></div>'
                    : '<div class="ph soft image-cover"><img src="' . esc_url($image) . '" alt="'
                        . esc_attr($node['name'] . ' product') . '" width="320" height="220"></div>';
                $html .= '<article class="media-card slide" data-series-id="' . esc_attr((string) $node['id'])
                    . '" data-catalog-api-path="' . esc_attr($node['path']) . '">' . $visual
                    . '<div class="media-card-body"><h3>' . esc_html($name) . '</h3><p>' . esc_html($category)
                    . '</p><div class="media-card-footer"><a data-link class="link-arrow" href="' . esc_url($url)
                    . '">View More<span class="sr-only">: ' . esc_html($name) . '</span></a>' . $date . '</div></div></article>';
                continue;
            }
            $html .= '<a class="release-product-card slide" href="' . esc_url($url)
                . '" data-series-id="' . esc_attr((string) $node['id']) . '" data-catalog-api-path="' . esc_attr($node['path'])
                . '" aria-label="' . esc_attr(sprintf(__('View %s: %s', 'superworld-core'), $node['name'], $category))
                . '"><div class="ph image-cover" aria-hidden="true"><img src="' . esc_url($image) . '" alt="'
                . esc_attr($node['name'] . ' product') . '" width="250" height="194"></div><div class="release-product-copy"><div><h3>'
                . esc_html($node['name']) . '</h3><p>' . esc_html($category)
                . '</p></div><span class="release-product-arrow" aria-hidden="true"></span></div></a>';
        }
        return $html;
    }

    private static function publishedReleaseCards(array $series): array
    {
        $normalize = static fn(string $name): string => strtolower(trim(preg_replace('/\s+series$/i', '', trim($name))));
        $idsByPath = [];
        $idsByName = [];
        foreach ($series as $id => $entry) {
            $idsByPath[$entry['node']['path']] = $id;
            $idsByName[$normalize($entry['node']['name'])][] = $id;
        }
        $articles = get_posts([
            'post_type' => 'sw_news', 'post_status' => 'publish', 'numberposts' => 30,
            'orderby' => ['date' => 'DESC', 'ID' => 'DESC'],
            'tax_query' => [['taxonomy' => 'sw_news_category', 'field' => 'slug', 'terms' => ['product', 'latest']]],
        ]);
        $cards = [];
        foreach ($articles as $article) {
            $isNamedRelease = preg_match('/^New\s+(.+?)\s+Release$/i', trim($article->post_title), $title);
            if (!$isNamedRelease && !has_term('product', 'sw_news_category', $article)) continue;

            $path = get_post_meta($article->ID, 'api_path', true)
                ?: get_post_meta($article->ID, 'related_product_api_path', true);
            $source = get_post_meta($article->ID, '_sw_reference_article', true);
            $name = is_array($source) && is_string($source['sku'] ?? null) ? $source['sku'] : ($title[1] ?? '');
            $matches = is_string($path) && $path !== ''
                ? [$idsByPath[trim($path)] ?? null]
                : ($idsByName[$normalize($name)] ?? []);
            $id = count($matches) === 1 ? $matches[0] : null;
            if ($id && !isset($cards[$id])) $cards[$id] = $series[$id] + ['article' => $article];
        }
        return $cards;
    }

    public static function catalogCategoryIntroductions(array $existing, string $path): array
    {
        if (!self::enabled() || $path !== 'general-products/emc-components') return $existing;
        $family = self::catalogRoutes()['/products/general/emc']['node'] ?? null;
        if (!is_array($family) || ($family['path'] ?? '') !== $path) return $existing;

        $categories = [];
        $collect = static function (array $node) use (&$collect, &$categories): void {
            if (($node['type'] ?? '') === 'category' && is_string($node['name'] ?? null) && is_string($node['path'] ?? null)) {
                $name = mb_strtolower(trim(preg_replace('/\s+/', ' ', $node['name']) ?? $node['name']));
                if (!isset($categories[$name])) $categories[$name] = $node['path'];
                else $categories[$name] = '';
            }
            foreach ($node['children'] ?? [] as $child) if (is_array($child)) $collect($child);
        };
        $collect($family);

        $source = self::data()['pages']['/products/general/emc'] ?? '';
        if (!is_string($source) || $source === '') return $existing;
        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="UTF-8">' . $source, LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//section[starts-with(@id, "superworld_electronics_products_general_emc_")]') as $section) {
            $heading = $xpath->query('.//h2[1]', $section)->item(0);
            if (!$heading) continue;
            $paragraph = $xpath->query('following-sibling::*[1][self::p]', $heading)->item(0);
            if (!$paragraph) continue;
            $name = mb_strtolower(trim(preg_replace('/\s+/', ' ', $heading->textContent) ?? $heading->textContent));
            $categoryPath = $categories[$name] ?? '';
            $description = trim(preg_replace('/\s+/', ' ', $paragraph->textContent) ?? $paragraph->textContent);
            if ($categoryPath !== '' && $description !== '') $existing[$categoryPath] = $description;
        }
        return $existing;
    }

    public static function product(): string
    {
        $route = self::catalogRoutes()[self::path()] ?? null;
        if (!$route) return '<main class="page-main"><section class="section"><div class="container"><h1>Page not found</h1><a class="button" href="' . esc_url(home_url('/products/')) . '">Browse Products</a></div></section></main>';
        $node = $route['node'];
        if ($route['type'] === 'series') return SeriesLayout::render($node);
        $title = esc_html($node['name']);
        $segments = explode('/', trim(self::path(), '/'));
        $groupPath = '/products/' . ($segments[1] ?? 'general');
        $group = self::catalogRoutes()[$groupPath]['node'] ?? null;
        $description = (string) ($node['description'] ?? '');
        if ($description === '' && self::path() === '/products/general/emc') {
            $source = self::data()['pages']['/products/general/emc'] ?? '';
            if (preg_match('~<div class="hero-panel compact">.*?<h1>.*?</h1>\s*<p>(.*?)</p>~s', $source, $match)) {
                $description = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($match[1])) ?? '');
            }
        }
        $html = '<main id="main-content" class="page-main product-family-page product-dynamic-page"><nav class="container crumb" aria-label="Breadcrumb"><a href="' . esc_url(home_url('/')) . '">HOME</a> &gt; <a href="' . esc_url(home_url('/products/')) . '">OUR PRODUCTS</a> &gt; ';
        if ($group) $html .= '<a href="' . esc_url(home_url($groupPath . '/')) . '">' . esc_html(strtoupper($group['name'])) . '</a> &gt; ';
        $html .= '<span aria-current="page">' . $title . '</span></nav><div class="container"><div class="hero-panel compact"><div><h1>' . $title . '</h1><p>' . esc_html($description) . '</p></div><div class="hero-brand"><picture><source media="(max-width: 1024px)" srcset="' . esc_url(self::assetUrl() . '/media/brand-responsive.png') . '"><img src="' . esc_url(self::assetUrl() . '/media/placeholder-560x320.svg') . '" width="560" height="320" alt="' . esc_attr($node['name']) . ' hero image"></picture></div></div></div>';
        $html .= do_shortcode('[superworld_product_family path="' . esc_attr($node['path']) . '" key="products" allow_query="no"]');
        return $html . '</main>';
    }
}
