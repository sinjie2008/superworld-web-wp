<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native;

/** Additive module: never unregisters or changes a foreign widget or handle. */
final class Module
{
    public const VERSION = '1.0.0';
    public const MIN_ELEMENTOR = '3.20.0';
    public const OPTION = 'swc_ew_settings';
    private static bool $registered = false;

    public static function definitions(): array
    {
        return [
            'swc-ew-industries' => ['class' => Widgets\IndustriesWidget::class, 'title' => 'Industries We Serve', 'asset' => 'industries', 'description' => 'Editable industry image selector and descriptions.'],
            'swc-ew-home-regional' => ['class' => Widgets\HomeRegionalWidget::class, 'title' => 'Home Regional Support', 'asset' => 'home-regional', 'description' => 'Home world map and regional support cards.'],
            'swc-ew-global-presence' => ['class' => Widgets\GlobalPresenceWidget::class, 'title' => 'Company Global Presence', 'asset' => 'global-presence', 'description' => 'Company copy and interactive global presence map.'],
            'swc-ew-milestones' => ['class' => Widgets\MilestonesWidget::class, 'title' => 'Company Milestones', 'asset' => 'milestones', 'description' => 'Interactive timeline, images, previous/next and milestone navigation.'],
            'swc-ew-validation' => ['class' => Widgets\ValidationWidget::class, 'title' => 'In-House Validation Capabilities', 'asset' => 'validation', 'description' => 'Tabbed validation capabilities and independently editable slides.'],
            'swc-ew-locations' => ['class' => Widgets\LocationsWidget::class, 'title' => 'Locations Regional Support', 'asset' => 'locations', 'description' => 'Regional map, locations and contact information.'],
            'swc-ew-markets' => ['class' => Widgets\MarketsWidget::class, 'title' => 'Application Markets', 'asset' => 'markets', 'description' => 'Expandable application markets and searchable application links.'],
            'swc-ew-communication' => ['class' => Widgets\CommunicationWidget::class, 'title' => 'Communication System Explorer', 'asset' => 'communication', 'description' => 'System tabs, hotspots and component-to-series mappings with deep links.'],
        ];
    }

    public static function register(): void
    {
        if (self::$registered) { return; }
        self::$registered = true;
        (new Admin())->register();
        add_action('update_option_' . self::OPTION, [self::class, 'invalidateDocumentCaches'], 10, 2);
        add_action('add_option_' . self::OPTION, static function (string $option, mixed $value): void {
            self::invalidateDocumentCaches(null, $value);
        }, 10, 2);
        add_action('elementor/elements/categories_registered', [self::class, 'category']);
        add_action('elementor/widgets/register', [self::class, 'widgets']);
        add_action('wp_enqueue_scripts', [self::class, 'assets'], 5);
        add_action('elementor/frontend/after_register_scripts', [self::class, 'assets']);
        add_action('elementor/frontend/after_register_styles', [self::class, 'assets']);
    }

    public static function settings(): array
    {
        $settings = get_option(self::OPTION, []);
        return is_array($settings) ? $settings : [];
    }

    /** Clear only derived HTML for documents containing this module's widgets. */
    public static function invalidateDocumentCaches(mixed $old, mixed $value): void
    {
        if ($old === $value || !defined('Elementor\\Core\\Base\\Document::CACHE_META_KEY')) { return; }
        global $wpdb;
        $cacheKey = constant('Elementor\\Core\\Base\\Document::CACHE_META_KEY');
        if (!is_string($cacheKey) || $cacheKey === '') { return; }
        $containsNative = static function (array $nodes) use (&$containsNative): bool {
            foreach ($nodes as $node) {
                if (!is_array($node)) { continue; }
                if (is_string($node['widgetType'] ?? null) && isset(self::definitions()[$node['widgetType']])) { return true; }
                if (is_array($node['elements'] ?? null) && $containsNative($node['elements'])) { return true; }
            }
            return false;
        };
        $cursor = 0;
        do {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id > %d AND meta_value LIKE %s ORDER BY post_id LIMIT 100",
                '_elementor_data', $cursor, '%' . $wpdb->esc_like('swc-ew-') . '%'
            ), ARRAY_A);
            foreach ($rows as $row) {
                $cursor = max($cursor, (int) $row['post_id']);
                $nodes = json_decode($row['meta_value'], true);
                if (is_array($nodes) && $containsNative($nodes)) { delete_post_meta((int) $row['post_id'], $cacheKey); }
            }
        } while (count($rows) === 100);
    }

    public static function enabled(string $id): bool
    {
        $settings = self::settings();
        return ($settings['enabled'] ?? true) !== false && !in_array($id, (array) ($settings['disabled'] ?? []), true);
    }

    public static function compatible(): bool
    {
        return defined('ELEMENTOR_VERSION') && version_compare(ELEMENTOR_VERSION, self::MIN_ELEMENTOR, '>=') && class_exists('\Elementor\Widget_Base');
    }

    public static function category(object $manager): void
    {
        if (self::compatible() && method_exists($manager, 'add_category')) { $manager->add_category('superworld-native', ['title' => __('Superworld Native Widgets', 'superworld-core'), 'icon' => 'fa fa-cubes']); }
    }

    public static function widgets(object $manager): void
    {
        if (!self::compatible() || !method_exists($manager, 'register')) { return; }
        self::assets();
        foreach (self::definitions() as $id => $definition) {
            if (!self::enabled($id) || !class_exists($definition['class'])) { continue; }
            // Collisions are skipped rather than replacing any registered widget.
            if (method_exists($manager, 'get_widget_types') && $manager->get_widget_types($id)) { continue; }
            $class = $definition['class'];
            $manager->register(new $class());
        }
    }

    public static function assets(): void
    {
        $base = plugins_url('assets/native/', SUPERWORLD_CORE_FILE);
        wp_register_style('swc-ew-common', $base . 'css/common.css', [], self::VERSION);
        wp_register_script('swc-ew-runtime', $base . 'js/runtime.js', ['jquery', 'elementor-frontend'], self::VERSION, true);
        foreach (self::definitions() as $definition) {
            $name = $definition['asset'];
            $styleVersion = $name === 'home-regional'
                ? self::VERSION . '.' . filemtime(SUPERWORLD_CORE_PATH . 'assets/native/css/home-regional.css')
                : self::VERSION;
            wp_register_style('swc-ew-' . $name, $base . 'css/' . $name . '.css', ['swc-ew-common'], $styleVersion);
            $scriptVersion = in_array($name, ['communication', 'home-regional', 'milestones'], true)
                ? self::VERSION . '.' . filemtime(SUPERWORLD_CORE_PATH . 'assets/native/js/' . $name . '.js')
                : self::VERSION;
            wp_register_script('swc-ew-' . $name, $base . 'js/' . $name . '.js', ['swc-ew-runtime'], $scriptVersion, true);
        }
    }
}
