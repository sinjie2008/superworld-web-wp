<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native;

/** Registers the native widget settings within the Superworld administration area. */
final class Admin
{
    public function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('superworld', __('Superworld Native Widgets', 'superworld-core'), __('Native Widgets', 'superworld-core'), 'manage_options', 'superworld-native-widgets', [self::class, 'page']);
        });
        add_action('admin_init', static function (): void {
            register_setting('swc_ew_group', Module::OPTION, ['type' => 'array', 'sanitize_callback' => [self::class, 'sanitize'], 'default' => []]);
        });
        add_action('admin_notices', static function (): void {
            if (!current_user_can('manage_options') || Module::compatible()) { return; }
            echo '<div class="notice notice-warning"><p>' . esc_html__('Superworld native widgets need Elementor 3.20 or newer. Other Superworld features remain available.', 'superworld-core') . '</p></div>';
        });
    }

    public static function sanitize(mixed $value): array
    {
        if (!current_user_can('manage_options')) { return Module::settings(); }
        $value = is_array($value) ? $value : [];
        return ['enabled' => !empty($value['enabled']), 'disabled' => array_values(array_intersect(array_keys(Module::definitions()), is_array($value['disabled'] ?? null) ? $value['disabled'] : []))];
    }

    public static function page(): void
    {
        if (!current_user_can('manage_options')) { return; }
        $settings = Module::settings();
        $enabled = ($settings['enabled'] ?? true) !== false;
        $disabled = (array) ($settings['disabled'] ?? []);
        echo '<div class="wrap"><h1>' . esc_html__('Superworld Native Widgets', 'superworld-core') . '</h1><p>' . esc_html('Module ' . Module::VERSION . ' · PHP 8.3+ · WordPress 6.8+ · Elementor ' . Module::MIN_ELEMENTOR . '+; tested with installed Elementor ' . (defined('ELEMENTOR_VERSION') ? ELEMENTOR_VERSION : 'unavailable')) . '</p>';
        echo '<p>' . esc_html__('These controls affect only the eight new native widgets. Disabling keeps their saved content, including repeater identities, so it can be used again when re-enabled.', 'superworld-core') . '</p>';
        echo '<p><a href="#usage">' . esc_html__('Native widget usage guidance', 'superworld-core') . '</a></p>';
        $references = self::references();
        foreach ($references as $id => $pages) {
            if ($enabled && !in_array($id, $disabled, true)) { continue; }
            echo '<div class="notice notice-warning inline"><p>' . esc_html(sprintf(__('%s is disabled but used by: %s. Re-enable it to render this saved content.', 'superworld-core'), $id, implode(', ', $pages))) . '</p></div>';
        }
        echo '<form action="options.php" method="post">';
        settings_fields('swc_ew_group');
        echo '<input type="hidden" name="swc_ew_settings[enabled]" value="0"><label><input type="checkbox" name="swc_ew_settings[enabled]" value="1" ' . checked($enabled, true, false) . '> ' . esc_html__('Enable native widget module', 'superworld-core') . '</label><table class="widefat striped"><thead><tr><th>' . esc_html__('Disable', 'superworld-core') . '</th><th>' . esc_html__('Widget / stable ID', 'superworld-core') . '</th><th>' . esc_html__('Description and data', 'superworld-core') . '</th><th>' . esc_html__('Availability', 'superworld-core') . '</th></tr></thead><tbody>';
        foreach (Module::definitions() as $id => $definition) {
            $registered = Module::compatible() && \Elementor\Plugin::instance()->widgets_manager->get_widget_types($id);
            $capabilities = in_array($id, ['swc-ew-industries', 'swc-ew-milestones', 'swc-ew-markets'], true) ? 'Manual repeaters; published posts, public fields, taxonomy terms, Catalog children.' : 'Manual repeaters; media, coordinates and linked content relationships.';
            echo '<tr><td><label><input type="checkbox" name="swc_ew_settings[disabled][]" value="' . esc_attr($id) . '" ' . checked(in_array($id, $disabled, true), true, false) . '><span class="screen-reader-text">' . esc_html('Disable ' . $definition['title']) . '</span></label></td><td><strong>' . esc_html($definition['title']) . '</strong><br><code>' . esc_html($id) . '</code></td><td>' . esc_html($definition['description']) . '<br>' . esc_html($capabilities) . '</td><td>' . esc_html($registered ? __('Registered', 'superworld-core') : (Module::enabled($id) ? __('Waiting for compatible Elementor', 'superworld-core') : __('Disabled', 'superworld-core'))) . '</td></tr>';
        }
        echo '</tbody></table>';
        submit_button();
        echo '</form><h2 id="usage">' . esc_html__('Using native widgets', 'superworld-core') . '</h2><ol><li>' . esc_html__('Open an Elementor page and search for Superworld or open the Superworld Native Widgets category.', 'superworld-core') . '</li><li>' . esc_html__('Drag a widget into a full-width container. Edit its Content repeaters and Style controls. Use the primary manual list or explicitly select a public dynamic source where supported.', 'superworld-core') . '</li><li>' . esc_html__('Save, reload and preview at desktop, tablet and mobile widths. Existing Unlimited Elements widgets remain separate.', 'superworld-core') . '</li></ol><p>' . esc_html__('Developer and usage documentation: docs/native-widgets/README.md in the Superworld Core plugin.', 'superworld-core') . '</p></div>';
    }

    private static function references(): array
    {
        global $wpdb;
        // This read occurs only on the management page, never on the frontend.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT p.ID,p.post_title,m.meta_value FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON p.ID=m.post_id WHERE m.meta_key=%s AND m.meta_value LIKE %s AND p.post_type <> 'revision' AND p.post_status NOT IN ('trash','auto-draft') ORDER BY p.ID DESC LIMIT 500", '_elementor_data', '%' . $wpdb->esc_like('swc-ew-') . '%'), ARRAY_A);
        $references = [];
        $visit = static function (array $nodes, string $page) use (&$visit, &$references): void {
            foreach ($nodes as $node) {
                if (!is_array($node)) { continue; }
                $id = $node['widgetType'] ?? '';
                if (is_string($id) && isset(Module::definitions()[$id])) { $references[$id][$page] = $page; }
                $visit(is_array($node['elements'] ?? null) ? $node['elements'] : [], $page);
            }
        };
        foreach ($rows as $row) { $visit((array) json_decode($row['meta_value'], true), $row['post_title'] . ' (#' . $row['ID'] . ')'); }
        return $references;
    }
}
