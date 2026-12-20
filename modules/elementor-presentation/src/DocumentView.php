<?php
declare(strict_types=1);

namespace Superworld\ElementorNative;

/** Editor extensions and shared theme context for the native documents. */
final class DocumentView
{
    public static function isLive(int $id): bool
    {
        return $id > 0 && get_post_meta($id, '_swn_native_live', true) === '1';
    }

    public static function editorEnabled(int $id): bool
    {
        if ($id <= 0 || !current_user_can('edit_post', $id)) {
            return false;
        }
        if (self::isLive($id) && get_post_status($id) === 'publish') {
            return true;
        }
        $source = (int) get_post_meta($id, '_swn_source_document', true);
        $component = (int) get_post_meta($id, '_swn_collection_owner', true) > 0 && (bool) get_post_meta($id, '_swn_collection_widget', true);
        return (($source > 0 && $source !== $id) || $component || Preview::newRoute($id) !== '') && get_post_status($id) === 'draft'
            && (get_post_meta($id, '_swn_shared_canvas', true) === '1' || get_post_meta($id, '_swn_editor_parity', true) === '1');
    }


    /**
     * Shared native chrome also appears in ordinary Elementor documents,
     * including imported News articles without the native-document marker.
     * Enable only the canvas styling compatibility, not native data routing.
     */
    public static function editorContextEnabled(int $id): bool
    {
        if (self::editorEnabled($id)) { return true; }
        if ($id <= 0 || !current_user_can('edit_post', $id)
            || !get_option('swn_native_active', false)
            || get_post_meta($id, '_elementor_edit_mode', true) !== 'builder') {
            return false;
        }
        $templates = get_option('superworld_website_documents', [])['templates'] ?? [];
        foreach (['header', 'footer'] as $role) {
            $template = absint($templates[$role] ?? 0);
            if ($template && self::isLive($template) && get_post_status($template) === 'publish') {
                return true;
            }
        }
        return false;
    }

    /** Resolve the selected News record only for an authorized editor preview. */
    public static function editorNewsPreviewId(int $documentId): int
    {
        if (!self::editorEnabled($documentId)) { return 0; }
        if (get_post_type($documentId) === 'sw_news') { return $documentId; }
        if (get_post_type($documentId) !== 'elementor_library') { return 0; }
        $settings = get_post_meta($documentId, '_elementor_page_settings', true);
        if (!is_array($settings) || ($settings['preview_type'] ?? '') !== 'single/sw_news') { return 0; }
        $id = absint($settings['preview_id'] ?? 0);
        return $id && get_post_type($id) === 'sw_news' && current_user_can('read_post', $id) ? $id : 0;
    }

    public static function documentId(): int
    {
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return 0;
        }
        $id = get_queried_object_id();
        if (!$id || get_post_type($id) !== 'page' || get_post_status($id) !== 'draft' || !self::editorEnabled($id)
            || get_post_meta($id, '_swn_shared_canvas', true) !== '1'
            || (!(int) get_post_meta($id, '_swn_source_document', true) && Preview::newRoute($id) === '')
            || !is_user_logged_in() || !current_user_can('edit_post', $id)) {
            return 0;
        }
        return $id;
    }

    public static function path(): string
    {
        $id = self::documentId();
        if (!$id) { return ''; }
        $newRoute = Preview::newRoute($id);
        if ($newRoute !== '') { return $newRoute; }
        $source = (int) get_post_meta($id, '_swn_source_document', true);
        $documents = get_option('superworld_website_documents', []);
        foreach ($documents['pages'] ?? [] as $path => $original) {
            if ((int) $original === $source) { return (string) $path; }
        }
        return '';
    }

    public static function register(): void
    {
        add_filter('template_include', static function (string $template): string {
            if (!is_singular(['sw_news', 'sw_event'])) {
                return $template;
            }
            $id = get_queried_object_id();
            $editorId = absint($_GET['elementor-preview'] ?? 0);
            $draftPreview = !$editorId && is_preview() && get_post_status($id) === 'draft';
            if (($editorId !== $id && !$draftPreview) || !self::editorEnabled($id)) {
                return $template;
            }
            // A News single template with a native Post Content widget already
            // supplies Elementor's editable preview wrapper in the correct
            // public layout. Keep that template instead of stripping its shell.
            // Preserve the standalone editor fallback for other templates.
            if (is_singular('sw_news') && class_exists(\ElementorPro\Modules\ThemeBuilder\Module::class)) {
                $documents = get_option('superworld_website_documents', []);
                $single = absint($documents['templates']['news-single'] ?? 0);
                if ($single && self::isLive($single) && get_post_status($single) === 'publish') {
                    $conditions = \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager();
                    $assigned = $conditions->get_documents_for_location('single');
                    if (count($assigned) === 1 && isset($assigned[$single])) {
                        $nodes = json_decode((string) get_post_meta($single, '_elementor_data', true), true);
                        $contentWidgets = 0;
                        $queue = is_array($nodes) ? $nodes : [];
                        while ($queue) {
                            $node = array_pop($queue);
                            if (!is_array($node)) { continue; }
                            if (($node['widgetType'] ?? '') === 'theme-post-content') { $contentWidgets++; }
                            foreach ($node['elements'] ?? [] as $child) { $queue[] = $child; }
                        }
                        if ($contentWidgets === 1) { return $template; }
                    }
                }
            }
            // Give the body editor a content area when the assigned template
            // renders its own body without a native Post Content widget.
            $module = \Elementor\Plugin::$instance->modules_manager->get_modules('page-templates');
            return $module->get_template_path('elementor_header_footer') ?: $template;
        }, 150);
        add_action('template_redirect', static function (): void {
            if (!self::documentId()) { return; }
            show_admin_bar(false);
            remove_action('wp_head', '_admin_bar_bump_cb');
            remove_action('wp_head', 'wp_admin_bar_header');
            if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
            nocache_headers();
        }, 20);
        add_filter('wp_robots', static function (array $robots): array {
            if (self::documentId()) { $robots['noindex'] = true; $robots['nofollow'] = true; }
            return $robots;
        });
        add_filter('body_class', static function (array $classes): array {
            if (self::documentId()) { $classes[] = 'swn-native-document-view'; }
            if (isset($_GET['elementor-preview']) && self::editorContextEnabled(absint($_GET['elementor-preview']))) { $classes[] = 'swn-native-editor-context'; }
            return $classes;
        });
        add_action('wp_enqueue_scripts', static function (): void {
            $id = self::documentId();
            if (!$id) { return; }
            wp_dequeue_style('admin-bar');
            wp_dequeue_script('admin-bar');
            $documents = get_option('superworld_website_documents', []);
            $header = (int) ($documents['templates']['header'] ?? 0);
            $footer = (int) ($documents['templates']['footer'] ?? 0);
            Styles::enqueueDocuments([$id, Preview::draft($header), Preview::draft($footer)]);
            $path = self::path();
            if ($path !== '') {
                wp_add_inline_script('superworld-website', 'window.SuperworldWebsite=Object.assign({},window.SuperworldWebsite,{path:' . wp_json_encode($path) . '});', 'before');
            }
        }, 120);
        foreach (['header', 'footer'] as $location) {
            add_action('elementor/theme/before_do_' . $location, static function ($manager) use ($location): void {
                if (!self::documentId()) { return; }
                $documents = get_option('superworld_website_documents', []);
                $source = (int) ($documents['templates'][$location] ?? 0);
                $queue = $manager->get_documents_for_location($location);
                if (!$source || !isset($queue[$source]) || $manager->is_printed($location, $source) || !Preview::draft($source)) { return; }
                // The public location lifecycle still owns inclusion and records
                // the original location as handled, preventing theme duplicates.
                $markup = Preview::render($source);
                if ($markup === '') { return; }
                $manager->set_is_printed($location, $source);
                echo $markup;
            });
        }
    }
}
