<?php
declare(strict_types=1);

namespace Superworld\Core\Website;

use Elementor\Plugin as ElementorPlugin;

/** Explicit installer for source-backed pages and Elementor Theme Builder documents. */
final class Installer
{
    private const OPTION = 'superworld_website_documents';
    private const MANAGED_META = '_superworld_website_managed';
    private const SOURCE_HASH_META = '_superworld_website_source_hash';
    private const LAYOUT_VERSION = '2026-10-27.13';

    private const PAGE_TITLES = [
        '/' => 'Home',
        '/company' => 'Our Company',
        '/company/achievements' => 'Key Achievements',
        '/company/quality' => 'Quality Standards',
        '/company/sustainability' => 'Sustainability',
        '/applications' => 'Applications',
        '/applications/automotive' => 'Automotive',
        '/applications/communication' => 'Communication',
        '/products' => 'Products',
        '/products/general' => 'General Products',
        '/products/automotive' => 'Automotive Products',
        '/tools/spec-search' => 'Specification Search',
        '/locations' => 'Global Presence',
        '/support' => 'Support',
        '/inquiry' => 'Inquiry',
        '/thank-you' => 'Thank You',
        '/events/calendar' => 'Event Calendar',
        '/privacy-policy' => 'Privacy Policy',
        '/terms-of-use' => 'Terms of Use',
    ];

    /**
     * Build and save all managed pages and Elementor documents.
     * This method deliberately performs writes only when explicitly invoked.
     *
     * @return array{pages: array<string, int>, templates: array<string, int>, errors: array<string, string>, warnings: array<string, string>}
     */
    public static function run(): array
    {
        $result = ['pages' => [], 'templates' => [], 'errors' => [], 'warnings' => []];
        if (!class_exists(ElementorPlugin::class) || !isset(ElementorPlugin::$instance->documents)) {
            $result['errors']['elementor'] = 'Elementor is not fully loaded.';
            return $result;
        }
        if (!current_user_can('edit_pages') || !current_user_can('edit_theme_options')) {
            $result['errors']['permissions'] = 'The current user cannot install pages and Theme Builder templates.';
            return $result;
        }

        $saved = get_option(self::OPTION, []);
        if (!is_array($saved)) {
            $result['errors']['option'] = 'The existing website document index is invalid; no content was changed.';
            return $result;
        }
        $saved['pages'] = is_array($saved['pages'] ?? null) ? $saved['pages'] : [];
        $saved['templates'] = is_array($saved['templates'] ?? null) ? $saved['templates'] : [];

        $source = Website::data();
        $pageMarkup = is_array($source['pages'] ?? null) ? $source['pages'] : [];
        $legal = self::legalPages($result);
        foreach (self::pageOrder($pageMarkup) as $path) {
            $html = $pageMarkup[$path] ?? null;
            if ($path === '/events/calendar' && !is_string($html)) {
                $html = $pageMarkup['/news/event-calendar'] ?? null;
            }
            $legalPage = $legal[$path] ?? null;
            if (is_array($legalPage) && is_string($legalPage['html'] ?? null)) {
                $html = $legalPage['html'];
            }
            if (in_array($path, ['/privacy-policy', '/terms-of-use'], true) && !is_string($html)) {
                $title = self::PAGE_TITLES[$path];
                $html = '<main class="page-main"><section class="section"><div class="container"><h1>' . esc_html($title) . '</h1><p>Draft content requires review before publication.</p></div></section></main>';
            }
            if (!is_string($html)) {
                $result['errors']['page:' . $path] = 'The source page markup is missing.';
                continue;
            }
            $parentId = self::ensureParents($path, $saved, $result);
            if ($parentId === false) {
                continue;
            }
            $status = in_array($path, ['/privacy-policy', '/terms-of-use'], true) && !is_array($legalPage) ? 'draft' : 'publish';
            $title = is_array($legalPage) && is_string($legalPage['title'] ?? null)
                ? $legalPage['title']
                : (self::PAGE_TITLES[$path] ?? self::titleFromPath($path));
            $page = self::savePage($path, $title, Website::markup($html), $parentId, $status, $legalPage, $saved, $result);
            if ($page > 0) {
                $result['pages'][$path] = $page;
                $saved['pages'][$path] = $page;
                if (is_array($legalPage)) {
                    update_post_meta($page, '_superworld_website_legal_source_url', esc_url_raw((string) ($legalPage['source_url'] ?? '')));
                    update_post_meta($page, '_superworld_website_legal_updated', sanitize_text_field((string) ($legalPage['updated'] ?? '')));
                }
            }
        }

        self::saveTemplates($source, $saved, $result);
        self::configureKit($result);

        $homeId = $result['pages']['/'] ?? (int) ($saved['pages']['/'] ?? 0);
        if ($homeId > 0 && self::isManaged($homeId, 'page:/')) {
            update_option('show_on_front', 'page');
            update_option('page_on_front', $homeId);
        }
        // EditorialRewrites owns the versioned refresh. Keep the site's permalink structure.
        update_option(self::OPTION, $saved, false);

        $verified = get_option(self::OPTION, []);
        if (!is_array($verified) || !isset($verified['pages'], $verified['templates'])) {
            $result['errors']['index'] = 'The website document index could not be verified after saving.';
        }

        return $result;
    }

    private static function saveTemplates(array $source, array &$saved, array &$result): void
    {
        $templates = [
            'header' => ['type' => 'header', 'title' => 'Superworld Header', 'path' => '@header', 'html' => (string) ($source['header'] ?? ''), 'conditions' => [['include', 'general']]],
            'footer' => ['type' => 'footer', 'title' => 'Superworld Footer', 'path' => '@footer', 'html' => (string) ($source['footer'] ?? ''), 'conditions' => [['include', 'general']]],
            'news-archive' => ['type' => 'archive', 'title' => 'Superworld News Archive', 'path' => '/news', 'html' => '[superworld_news_archive]', 'conditions' => [['include', 'archive', 'sw_news_archive']]],
            'news-single' => ['type' => 'single', 'title' => 'Superworld News Article', 'path' => '/news/article', 'html' => '[superworld_news_single]', 'conditions' => [['include', 'singular', 'sw_news']]],
            'events-archive' => ['type' => 'archive', 'title' => 'Superworld Events Archive', 'path' => '/events', 'html' => '[superworld_events]', 'conditions' => [['include', 'archive', 'sw_event_archive']]],
            'event-single' => ['type' => 'single', 'title' => 'Superworld Event', 'path' => '/events/event', 'html' => '[superworld_event_single]', 'conditions' => [['include', 'singular', 'sw_event']]],
            'product-category' => ['type' => 'section', 'title' => 'Superworld Product Category', 'path' => 'product-category', 'html' => '[superworld_dynamic_product]'],
            'product-family' => ['type' => 'section', 'title' => 'Superworld Product Family', 'path' => 'product-family', 'html' => '[superworld_dynamic_product]'],
            'product-series' => ['type' => 'section', 'title' => 'Superworld Product Series', 'path' => 'product-series', 'html' => '[superworld_dynamic_product]'],
            'loop-standard' => ['type' => 'loop-item', 'title' => 'Superworld Standard Article Card', 'path' => 'loop-standard', 'html' => '[superworld_article_card variant="standard"]'],
            'loop-featured' => ['type' => 'loop-item', 'title' => 'Superworld Featured Article Card', 'path' => 'loop-featured', 'html' => '[superworld_article_card variant="featured"]'],
            'loop-product' => ['type' => 'loop-item', 'title' => 'Superworld Product Article Card', 'path' => 'loop-product', 'html' => '[superworld_article_card variant="product"]'],
            'loop-event' => ['type' => 'loop-item', 'title' => 'Superworld Event Card', 'path' => 'loop-event', 'html' => '[superworld_article_card variant="event"]'],
            'loop-calendar' => ['type' => 'loop-item', 'title' => 'Superworld Calendar Card', 'path' => 'loop-calendar', 'html' => '[superworld_article_card variant="calendar"]'],
            'loop-resource' => ['type' => 'loop-item', 'title' => 'Superworld Resource Card', 'path' => 'loop-resource', 'html' => '[superworld_article_card variant="resource"]'],
        ];

        foreach ($templates as $key => $template) {
            if ($template['html'] === '') {
                $result['errors']['template:' . $key] = 'The source template markup is empty.';
                continue;
            }
            $html = Website::markup($template['html']);
            $elements = LayoutBuilder::elements($template['path'], $html);
            if (!is_array($elements)) {
                $result['errors']['template:' . $key] = 'LayoutBuilder did not return Elementor elements.';
                continue;
            }
            $sourceHash = hash('sha256', self::LAYOUT_VERSION . "\0" . $template['path'] . "\0" . $html);
            $id = self::saveElementorDocument($key, $template['type'], $template['title'], $elements, $sourceHash, $saved, $result);
            if ($id < 1) {
                continue;
            }
            if (isset($template['conditions'])) {
                $conditionsSaved = self::saveConditions($id, $template['conditions']);
                if (!$conditionsSaved) {
                    $result['errors']['conditions:' . $key] = 'Elementor Theme Builder did not save the requested display conditions.';
                    continue;
                }
            }
            $result['templates'][$key] = $id;
            $saved['templates'][$key] = $id;
        }
    }

    private static function saveElementorDocument(string $key, string $type, string $title, array $elements, string $sourceHash, array &$saved, array &$result): int
    {
        $managedKey = 'template:' . $key;
        $id = (int) ($saved['templates'][$key] ?? 0);
        if ($id > 0 && !self::isManaged($id, $managedKey)) {
            $result['errors'][$managedKey] = 'The saved template ID is not marked as Superworld-managed; it was left unchanged.';
            return 0;
        }
        if ($id === 0) {
            $matches = get_posts([
                'post_type' => 'elementor_library',
                'post_status' => ['publish', 'draft', 'private'],
                'posts_per_page' => 2,
                'fields' => 'ids',
                'meta_key' => self::MANAGED_META,
                'meta_value' => $managedKey,
            ]);
            if (count($matches) > 1) {
                $result['errors'][$managedKey] = 'Multiple managed templates have this key; none was overwritten.';
                return 0;
            }
            $id = (int) ($matches[0] ?? 0);
        }

        $documents = ElementorPlugin::$instance->documents;
        if ($id === 0) {
            $document = $documents->create($type, [
                'post_title' => $title,
                'post_status' => 'publish',
            ], [self::MANAGED_META => $managedKey]);
            if (is_wp_error($document)) {
                $result['errors'][$managedKey] = $document->get_error_message();
                return 0;
            }
            $id = (int) $document->get_main_id();
            if ($id < 1) {
                $result['errors'][$managedKey] = 'Elementor did not create a template document.';
                return 0;
            }
            update_post_meta($id, self::MANAGED_META, $managedKey);
        } else {
            $document = $documents->get($id);
            if (!$document || $document->get_name() !== $type) {
                $result['errors'][$managedKey] = 'The managed post is not an Elementor document of the required type.';
                return 0;
            }
            $updated = wp_update_post(['ID' => $id, 'post_title' => $title, 'post_status' => 'publish'], true);
            if (is_wp_error($updated)) {
                $result['errors'][$managedKey] = $updated->get_error_message();
                return 0;
            }
            if (get_post_meta($id, self::SOURCE_HASH_META, true) === $sourceHash) {
                return $id;
            }
        }

        $document = $documents->get($id);
        if (!$document) {
            $result['errors'][$managedKey] = 'Elementor could not save the document elements.';
            return 0;
        }
        $document->save(['elements' => $elements]);
        $persistedDocument = $documents->get($id, false);
        if (!self::elementsPersisted($persistedDocument, $elements)) {
            $result['errors'][$managedKey] = 'Elementor did not persist the document elements.';
            return 0;
        }
        update_post_meta($id, self::SOURCE_HASH_META, $sourceHash);

        return $id;
    }

    private static function saveConditions(int $id, array $conditions): bool
    {
        if (!class_exists('ElementorPro\\Modules\\ThemeBuilder\\Module')) {
            return false;
        }
        $module = \ElementorPro\Modules\ThemeBuilder\Module::instance();
        $manager = $module->get_conditions_manager();
        $expected = array_map(static fn(array $condition): string => implode('/', $condition), $conditions);
        $actual = get_post_meta($id, '_elementor_conditions', true);
        if (is_array($actual) && $actual === $expected) {
            return true;
        }
        if (!$manager || !$manager->save_conditions($id, $conditions)) {
            return false;
        }
        $actual = get_post_meta($id, '_elementor_conditions', true);

        return is_array($actual) && $actual === $expected;
    }

    private static function savePage(string $path, string $title, string $html, int $parentId, string $status, ?array $legalPage, array &$saved, array &$result): int
    {
        $managedKey = 'page:' . $path;
        $id = (int) ($saved['pages'][$path] ?? 0);
        if ($id > 0 && !self::isManaged($id, $managedKey)) {
            $preserved = get_post($id);
            if ($path === '/privacy-policy' && $preserved instanceof \WP_Post && $preserved->post_status === 'draft' && !is_array($legalPage)) {
                $result['warnings'][$managedKey] = 'The existing Privacy Policy draft was preserved without changing its content or metadata.';
                return $id;
            }
            if (!($path === '/privacy-policy' && $preserved instanceof \WP_Post && $preserved->post_status === 'draft' && is_array($legalPage))) {
                $result['errors'][$managedKey] = 'The saved page ID is not marked as Superworld-managed; it was left unchanged.';
                return 0;
            }
        }

        $page = $id > 0 ? get_post($id) : get_page_by_path(trim($path, '/'), OBJECT, 'page');
        if ($id === 0 && $page instanceof \WP_Post) {
            if ($path === '/privacy-policy' && $page->post_status === 'draft' && !is_array($legalPage)) {
                $result['warnings'][$managedKey] = 'The existing Privacy Policy draft was preserved without changing its content or metadata.';
                $saved['pages'][$path] = (int) $page->ID;
                return (int) $page->ID;
            }
            if (self::isManaged((int) $page->ID, $managedKey)) {
                $id = (int) $page->ID;
            } elseif ($path === '/privacy-policy' && $page->post_status === 'draft' && is_array($legalPage)) {
                $id = (int) $page->ID;
            } else {
                $result['errors'][$managedKey] = 'A page already occupies this route and is not Superworld-managed; it was left unchanged.';
                return 0;
            }
        }

        if ($id === 0) {
            $id = wp_insert_post([
                'post_type' => 'page',
                'post_status' => $status,
                'post_title' => $title,
                'post_name' => basename($path),
                'post_parent' => $parentId,
                'comment_status' => 'closed',
                'ping_status' => 'closed',
            ], true);
            if (is_wp_error($id)) {
                $result['errors'][$managedKey] = $id->get_error_message();
                return 0;
            }
            $id = (int) $id;
            update_post_meta($id, self::MANAGED_META, $managedKey);
        } else {
            $sourceHash = hash('sha256', self::LAYOUT_VERSION . "\0" . $path . "\0" . $html);
            if (get_post_meta($id, self::SOURCE_HASH_META, true) !== $sourceHash) {
                self::saveRevisionSnapshot($id, $result, $managedKey);
            }
            $updated = wp_update_post([
                'ID' => $id,
                'post_status' => $status,
                'post_title' => $title,
                'post_name' => basename($path),
                'post_parent' => $parentId,
            ], true);
            if (is_wp_error($updated)) {
                $result['errors'][$managedKey] = $updated->get_error_message();
                return 0;
            }
        }

        $documents = ElementorPlugin::$instance->documents;
        $document = $documents->get($id);
        if (!$document) {
            $result['errors'][$managedKey] = 'Elementor could not load the page document.';
            return 0;
        }
        $document->set_is_built_with_elementor(true);
        $document->update_meta('_wp_page_template', 'elementor_header_footer');
        $document->update_settings(['hide_title' => 'yes']);
        $rawPageSettings = get_post_meta($id, '_elementor_page_settings', true);
        if (get_post_meta($id, '_elementor_edit_mode', true) !== 'builder'
            || get_post_meta($id, '_wp_page_template', true) !== 'elementor_header_footer'
            || !is_array($rawPageSettings)
            || ($rawPageSettings['hide_title'] ?? '') !== 'yes') {
            $result['errors'][$managedKey] = 'Elementor page rendering flags could not be verified.';
            return 0;
        }

        $sourceHash = hash('sha256', self::LAYOUT_VERSION . "\0" . $path . "\0" . $html);
        if (get_post_meta($id, self::SOURCE_HASH_META, true) === $sourceHash) {
            return $id;
        }

        $elements = LayoutBuilder::elements($path, $html);
        if (!$document || !is_array($elements)) {
            $result['errors'][$managedKey] = 'Elementor could not save the page layout.';
            return 0;
        }
        $document->save(['elements' => $elements]);
        $persistedDocument = $documents->get($id, false);
        if (!self::elementsPersisted($persistedDocument, $elements)) {
            $result['errors'][$managedKey] = 'Elementor did not persist the page layout.';
            return 0;
        }
        update_post_meta($id, self::SOURCE_HASH_META, $sourceHash);
        update_post_meta($id, self::MANAGED_META, $managedKey);

        return $id;
    }

    private static function ensureParents(string $path, array &$saved, array &$result): int|false
    {
        $parts = array_values(array_filter(explode('/', trim($path, '/')), 'strlen'));
        array_pop($parts);
        $parentId = 0;
        $prefix = [];
        foreach ($parts as $part) {
            $prefix[] = $part;
            $parentPath = '/' . implode('/', $prefix);
            $existing = get_page_by_path(trim($parentPath, '/'), OBJECT, 'page');
            if ($existing instanceof \WP_Post) {
                $parentId = (int) $existing->ID;
                if (!isset($saved['pages'][$parentPath])) {
                    $saved['pages'][$parentPath] = $parentId;
                }
                continue;
            }
            $managedKey = 'page:' . $parentPath;
            $knownId = (int) ($saved['pages'][$parentPath] ?? 0);
            if ($knownId > 0) {
                if (!self::isManaged($knownId, $managedKey)) {
                    $result['errors']['parent:' . $parentPath] = 'The saved parent page ID is not marked as Superworld-managed.';
                    return false;
                }
                $parentId = $knownId;
                continue;
            }
            $placeholderId = wp_insert_post([
                'post_type' => 'page',
                'post_status' => 'draft',
                'post_title' => self::titleFromPath($parentPath),
                'post_name' => $part,
                'post_parent' => $parentId,
                'comment_status' => 'closed',
                'ping_status' => 'closed',
            ], true);
            if (is_wp_error($placeholderId)) {
                $result['errors']['parent:' . $parentPath] = $placeholderId->get_error_message();
                return false;
            }
            $parentId = (int) $placeholderId;
            update_post_meta($parentId, self::MANAGED_META, $managedKey);
            $saved['pages'][$parentPath] = $parentId;
        }

        return $parentId;
    }

    private static function pageOrder(array $pages): array
    {
        $paths = array_keys(self::PAGE_TITLES);
        usort($paths, static fn(string $left, string $right): int => substr_count($left, '/') <=> substr_count($right, '/') ?: strcmp($left, $right));

        return $paths;
    }

    private static function isManaged(int $id, string $key): bool
    {
        return $id > 0 && get_post_meta($id, self::MANAGED_META, true) === $key;
    }

    private static function elementsPersisted(mixed $document, array $expected): bool
    {
        if (!$document || !method_exists($document, 'get_elements_data')) {
            return false;
        }
        $actual = $document->get_elements_data();
        if (!is_array($actual) || count($actual) !== count($expected)) {
            return false;
        }

        foreach ($expected as $index => $element) {
            if (!is_array($actual[$index] ?? null)
                || ($actual[$index]['id'] ?? null) !== ($element['id'] ?? null)
                || ($actual[$index]['elType'] ?? null) !== ($element['elType'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private static function titleFromPath(string $path): string
    {
        $segment = basename($path);

        return ucwords(str_replace(['-', '_'], ' ', $segment));
    }

    private static function legalPages(array &$result): array
    {
        $file = (defined('SUPERWORLD_CORE_PATH') ? SUPERWORLD_CORE_PATH : dirname(__DIR__, 2) . '/') . 'assets/website/legal.json';
        if (!is_readable($file)) {
            $result['warnings']['legal'] = 'The approved legal content file is unavailable; legal routes remain drafts and can be updated by rerunning setup.';
            return [];
        }
        $decoded = json_decode((string) file_get_contents($file), true);
        if (!is_array($decoded)) {
            $result['warnings']['legal'] = 'The approved legal content file is invalid; legal routes remain drafts.';
            return [];
        }

        $legal = [];
        foreach (['/privacy-policy', '/terms-of-use'] as $path) {
            $page = $decoded[$path] ?? null;
            if (!is_array($page) || !is_string($page['html'] ?? null) || trim($page['html']) === '') {
                $result['warnings']['legal:' . $path] = 'Approved legal content for this route is missing; the route remains a draft.';
                continue;
            }
            $legal[$path] = [
                'title' => sanitize_text_field((string) ($page['title'] ?? self::PAGE_TITLES[$path])),
                'source_url' => esc_url_raw((string) ($page['source_url'] ?? '')),
                'updated' => sanitize_text_field((string) ($page['updated'] ?? '')),
                'html' => $page['html'],
            ];
        }

        return $legal;
    }

    private static function saveRevisionSnapshot(int $postId, array &$result, string $managedKey): void
    {
        if (!function_exists('wp_save_post_revision')) {
            $result['warnings'][$managedKey . ':revision'] = 'WordPress revision support is unavailable; the existing revision history was retained.';
            return;
        }
        $revisionManager = '\\Elementor\\Modules\\History\\Revisions_Manager';
        if (class_exists($revisionManager) && is_callable([$revisionManager, 'handle_revision'])) {
            $revisionManager::handle_revision();
        }
        try {
            $revisionId = wp_save_post_revision($postId);
        } finally {
            if (class_exists($revisionManager)) {
                remove_filter('wp_save_post_revision_check_for_changes', '__return_false');
            }
        }
        if (!$revisionId) {
            $result['warnings'][$managedKey . ':revision'] = 'WordPress did not create a new revision snapshot before the managed update.';
        }
    }

    private static function configureKit(array &$result): void
    {
        $kitManager = ElementorPlugin::$instance->kits_manager ?? null;
        $kit = $kitManager ? $kitManager->get_active_kit() : null;
        if (!$kit || $kit->get_main_id() < 1) {
            $result['errors']['kit'] = 'No active Elementor kit is available.';
            return;
        }

        $colors = [
            ['_id' => 'primary', 'title' => 'Brand Blue', 'color' => '#4077be'],
            ['_id' => 'secondary', 'title' => 'Brand Navy', 'color' => '#203362'],
            ['_id' => 'text', 'title' => 'Ink', 'color' => '#111111'],
            ['_id' => 'accent', 'title' => 'Brand Blue', 'color' => '#4077be'],
        ];
        $customColors = [
            ['_id' => 'paper', 'title' => 'Paper', 'color' => '#ffffff'],
            ['_id' => 'soft', 'title' => 'Soft', 'color' => '#f6f6f6'],
            ['_id' => 'soft2', 'title' => 'Soft 2', 'color' => '#ececec'],
            ['_id' => 'muted', 'title' => 'Muted', 'color' => '#666666'],
            ['_id' => 'line', 'title' => 'Line', 'color' => '#1d1d1d'],
            ['_id' => 'brand_navy', 'title' => 'Brand Navy', 'color' => '#203362'],
        ];
        $typography = self::typographyRoles();
        $activeBreakpoints = $kit->get_settings('active_breakpoints');
        $activeBreakpoints = is_array($activeBreakpoints) ? $activeBreakpoints : [];
        $activeBreakpoints = array_values(array_unique(array_merge(
            $activeBreakpoints,
            ['viewport_mobile', 'viewport_tablet', 'viewport_laptop']
        )));
        $settings = [
            'system_colors' => self::mergeRepeater($kit->get_settings('system_colors'), $colors),
            'custom_colors' => self::mergeRepeater($kit->get_settings('custom_colors'), $customColors),
            'custom_typography' => self::mergeRepeater($kit->get_settings('custom_typography'), $typography),
            'system_typography' => self::mergeRepeater($kit->get_settings('system_typography'), [
                ['_id' => 'primary', 'title' => 'Heading', 'typography_typography' => 'custom', 'typography_font_family' => 'Poppins', 'typography_font_weight' => '600'],
                ['_id' => 'secondary', 'title' => 'Subheading', 'typography_typography' => 'custom', 'typography_font_family' => 'Poppins', 'typography_font_weight' => '600'],
                ['_id' => 'text', 'title' => 'Body', 'typography_typography' => 'custom', 'typography_font_family' => 'Inter', 'typography_font_weight' => '400'],
                ['_id' => 'accent', 'title' => 'Action', 'typography_typography' => 'custom', 'typography_font_family' => 'Inter', 'typography_font_weight' => '600'],
            ]),
            'viewport_mobile' => 560,
            'viewport_tablet' => 820,
            'viewport_laptop' => 1024,
            'active_breakpoints' => $activeBreakpoints,
        ];
        $kit->update_settings($settings);
        $stored = get_post_meta($kit->get_main_id(), '_elementor_page_settings', true);
        if (!is_array($stored)
            || (int) ($stored['viewport_mobile'] ?? 0) !== 560
            || (int) ($stored['viewport_tablet'] ?? 0) !== 820
            || (int) ($stored['viewport_laptop'] ?? 0) !== 1024
            || !is_array($stored['active_breakpoints'] ?? null)
            || !in_array('viewport_mobile', $stored['active_breakpoints'], true)
            || !in_array('viewport_tablet', $stored['active_breakpoints'], true)
            || !in_array('viewport_laptop', $stored['active_breakpoints'], true)) {
            $result['errors']['kit'] = 'Elementor did not persist the requested active kit breakpoints.';
            return;
        }

        if (isset(ElementorPlugin::$instance->experiments)
            && !ElementorPlugin::$instance->experiments->is_feature_active('additional_custom_breakpoints')) {
            update_option('elementor_experiment-additional_custom_breakpoints', 'active');
        }
    }

    private static function typographyRoles(): array
    {
        $roles = [
            ['page_title', 'Page Title', 'Poppins', '600', 42, 1.12],
            ['section_title', 'Section Title', 'Poppins', '600', 29, 1.25],
            ['subheading', 'Subheading', 'Poppins', '600', 20, 1.25],
            ['card_title', 'Card Title', 'Poppins', '600', 16, 1.25],
            ['body', 'Body', 'Inter', '400', 14, 1.55],
            ['body_large', 'Body Large', 'Inter', '400', 15, 1.55],
            ['label', 'Label', 'Inter', '500', 13, 1.4],
            ['caption', 'Caption', 'Inter', '400', 12, 1.4],
            ['action', 'Action', 'Inter', '600', 13, 1.4],
            ['table', 'Table', 'Inter', '400', 14, 1.4],
        ];
        $result = [];
        foreach ($roles as [$id, $title, $family, $weight, $size, $lineHeight]) {
            $result[] = [
                '_id' => $id,
                'title' => $title,
                'typography_typography' => 'custom',
                'typography_font_family' => $family,
                'typography_font_size' => ['unit' => 'px', 'size' => $size],
                'typography_font_weight' => $weight,
                'typography_line_height' => ['unit' => 'em', 'size' => $lineHeight],
            ];
        }

        return $result;
    }

    private static function mergeRepeater(mixed $current, array $managed): array
    {
        $current = is_array($current) ? $current : [];
        $byId = [];
        foreach ($current as $item) {
            if (is_array($item) && is_string($item['_id'] ?? null)) {
                $byId[$item['_id']] = $item;
            }
        }
        foreach ($managed as $item) {
            $id = (string) $item['_id'];
            $byId[$id] = array_replace($byId[$id] ?? [], $item);
        }

        return array_values($byId);
    }
}
