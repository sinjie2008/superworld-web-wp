<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

/** Keep reference defaults below Elementor's user-editable local styles. */
final class Styles
{
    public static function enqueueDocuments(array $ids): void
    {
        $queue = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        $visited = [];
        for ($index = 0; $index < count($queue); $index++) {
            $id = $queue[$index];
            if (isset($visited[$id])) { continue; }
            $visited[$id] = true;
            $data = json_decode((string) get_post_meta($id, '_elementor_data', true), true) ?: [];
            foreach (self::collectionDesigns(is_array($data) ? $data : []) as $design) { if (!isset($visited[$design])) { $queue[] = $design; } }
            \Elementor\Core\Files\CSS\Post::create($id)->enqueue();
            do_action('elementor/post/render', $id);
        }
        do_action('elementor/frontend/after_enqueue_post_styles');
    }

    private static function collectionDesigns(array $nodes): array
    {
        $ids = [];
        foreach ($nodes as $node) {
            if (!is_array($node)) { continue; }
            $type = $node['widgetType'] ?? '';
            if (is_string($type) && str_starts_with($type, 'swn-')) {
                $widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types($type);
                // The editor omits settings equal to their defaults on save.
                // Use the same registered design as the collection renderer.
                if ($widget instanceof ComponentCardsWidget && $widget->componentId() > 0) {
                    $ids[] = $widget->componentId();
                }
            }
            array_push($ids, ...self::collectionDesigns(is_array($node['elements'] ?? null) ? $node['elements'] : []));
        }
        return array_values(array_unique($ids));
    }

    public static function enabled(): bool
    {
        return !is_admin() && (Preview::enabled()
            || (bool) get_option('swn_native_active', false)
            || (bool) get_post_meta(get_queried_object_id(), '_swn_source_document', true)
            || (bool) get_post_meta(get_queried_object_id(), '_swn_collection_widget', true));
    }

    /** Resolve public template styles from the same assignment used by the live route. */
    private static function assignedRouteTemplate(array $templates): int
    {
        $path = \Superworld\Core\Website\Website::path();
        $role = '';
        // The catalog route renders after wp_head, so its Atomic template
        // stylesheet must also be enqueued before the head is printed.
        // Resolve the same role as templates/website-route.php.
        if (get_query_var('sw_product_path')) {
            $route = \Superworld\Core\Website\Website::catalogRoutes()[$path] ?? null;
            if (!$route) { return 0; }
            $role = ($route['type'] ?? '') === 'series' ? 'product-series' : 'product-family';
        } elseif ($path === '/news') {
            $role = 'news-archive';
        } elseif ($path === '/events') {
            $role = 'events-archive';
        } elseif (is_singular('sw_news')) {
            $role = 'news-single';
        } elseif (is_singular('sw_event')) {
            $role = 'event-single';
        }
        $id = $role === '' ? 0 : absint($templates[$role] ?? 0);
        return $id > 0 && get_post_type($id) === 'elementor_library'
            && get_post_status($id) === 'publish' && DocumentView::isLive($id) ? $id : 0;
    }

    /** Match the registered plugin asset base, not a hardcoded wp-content path. */
    private static function isCoreAsset(string $href): bool
    {
        if (!defined('SUPERWORLD_CORE_FILE')) { return false; }
        $base = wp_parse_url(plugins_url('', SUPERWORLD_CORE_FILE));
        $asset = wp_parse_url($href);
        if (!is_array($base) || !is_array($asset) || empty($base['path']) || empty($asset['path'])) {
            return false;
        }
        if (isset($asset['host']) && strcasecmp($asset['host'], $base['host'] ?? '') !== 0) {
            return false;
        }
        if (isset($asset['host']) && ($asset['port'] ?? null) !== ($base['port'] ?? null)) {
            return false;
        }
        return str_starts_with($asset['path'], rtrim($base['path'], '/') . '/assets/');
    }

    public static function register(): void
    {
        add_action('wp_enqueue_scripts', static function (): void {
            if (!get_option('swn_native_active', false)) {
                return;
            }
            $templates = get_option('superworld_website_documents', [])['templates'] ?? [];
            $routeDocument = Preview::enabled() ? Preview::source() : self::assignedRouteTemplate($templates);
            $ids = [get_queried_object_id(), $routeDocument, (int) ($templates['header'] ?? 0), (int) ($templates['footer'] ?? 0)];
            $ids = array_filter($ids, [DocumentView::class, 'isLive']);
            // A single template's selected record is rendered by a separate
            // editor AJAX request. Load its saved CSS in the preview document.
            $preview = absint($_GET['elementor-preview'] ?? 0);
            $news = $preview ? DocumentView::editorNewsPreviewId($preview) : 0;
            if ($news && $news !== $preview) { $ids[] = $news; }
            self::enqueueDocuments($ids);
        }, 120);
        add_action('elementor/document/after_save', static function ($document): void {
            $postId = (int) $document->get_main_post()->ID;
            if (DocumentView::isLive($postId) || get_post_meta($postId, '_swn_source_document', true) || get_post_meta($postId, '_swn_collection_widget', true)) {
                do_action('elementor/atomic-widgets/styles/clear', ['local', $postId, 'frontend']);
            }
        }, 40);
        add_action('wp_head', static function (): void {
            if (self::enabled()) {
                echo '<style id="swn-cascade-order">@layer swn-elementor-base,swn-native-base,swn-reference;</style>' . "\n";
            }
        }, 1);
        add_filter('style_loader_tag', static function (string $html, string $handle, string $href, string $media): string {
            if (!self::enabled()) { return $html; }
            // The Atomic style provider removes every pregenerated local link
            // because it rebuilds the active document's styles. Server-rendered
            // shared cards and the embedded News record are not part of that
            // editor model. Retain their own saved local styles, but never the
            // current editable document's generated stylesheet.
            $preview = absint($_GET['elementor-preview'] ?? 0);
            if ($preview && preg_match('/^local-(\d+)-(?:preview|frontend)-[a-zA-Z_-]+$/D', $handle, $match)
                && (int) $match[1] !== $preview && DocumentView::editorContextEnabled($preview)
                && class_exists(\WP_HTML_Tag_Processor::class)) {
                $embedded = (int) $match[1];
                $component = get_post_type($embedded) === 'elementor_component'
                    && (bool) get_post_meta($embedded, '_swn_collection_widget', true);
                $newsRecord = DocumentView::editorNewsPreviewId($preview) === $embedded;
                $templates = get_option('superworld_website_documents', [])['templates'] ?? [];
                $fixedTemplate = DocumentView::isLive($embedded)
                    && in_array($embedded, array_map('intval', array_values($templates)), true);
                if ($component || $newsRecord || $fixedTemplate) {
                    $tag = new \WP_HTML_Tag_Processor($html);
                    if ($tag->next_tag('LINK')) {
                        $tag->set_attribute('id', 'swn-embedded-' . $handle . '-css');
                        $html = $tag->get_updated_html();
                    }
                }
            }

            $nativeAssets = ['superworld-website'=>'semantic.css','superworld-website-integration'=>'integration-native.css','superworld-editorial'=>'editorial-native.css','superworld-series-layout'=>'series-layout-native.css'];
            if (isset($nativeAssets[$handle])) {
                $asset = $nativeAssets[$handle];
                $href = plugins_url('assets/' . $asset, dirname(__DIR__) . '/integration.php') . '?ver=' . filemtime(dirname(__DIR__) . '/assets/' . $asset);
            }
            $layer = null;
            if (in_array($handle, ['elementor-frontend', 'base-desktop', 'base-laptop', 'base-tablet', 'base-mobile', 'base-mobile_extra', 'base-tablet_extra', 'base-widescreen'], true)) {
                $layer = 'swn-elementor-base';
            } elseif (self::isCoreAsset($href) || isset($nativeAssets[$handle])) {
                $layer = 'swn-reference';
            }
            if ($layer === null) { return $html; }
            // Import the existing, unmodified asset into the declared cascade
            // layer. Local Elementor style files remain unlayered and editable.
            $condition = $media && $media !== 'all' ? ' ' . $media : '';
            // Core feature assets can print before wp_head. The first import
            // must establish the same layer order even in that early path.
            return '<style id="' . esc_attr($handle . '-css') . '">@layer swn-elementor-base,swn-native-base,swn-reference;@import url("' . esc_url($href) . '") layer(' . $layer . ')' . esc_html($condition) . ';</style>' . "\n";
        }, 20, 4);
    }
}
