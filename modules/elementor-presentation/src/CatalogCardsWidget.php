<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;
use Superworld\Core\Website\Website;

/** Cards select existing catalog records; no product records are copied. */
final class CatalogCardsWidget extends \Elementor\Widget_Base
{
    use CollectionPresentation;
    private string $catalogName;

    public function __construct($data = [], $args = null, string $name = '')
    {
        $this->catalogName = $name ?: (string) ($data['widgetType'] ?? 'swn-product-families');
        parent::__construct($data, $args);
    }
    public function get_name(): string { return $this->catalogName; }
    public function get_title(): string { return $this->catalogName === 'swn-product-families' ? 'Superworld Product Family Cards' : 'Superworld Release Selection'; }
    public function get_icon(): string { return 'eicon-products'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['superworld-native-collections']; }
    public function get_script_depends(): array { return ['superworld-elementor-native']; }
    protected function is_dynamic_content(): bool { return true; }

    public static function catalog(): array
    {
        static $catalog;
        if (isset($catalog)) { return $catalog; }
        $catalog = [];
        foreach (Website::catalogRoutes() as $url => $route) {
            $node = $route['node'] ?? null;
            if (!is_array($node) || !is_string($node['path'] ?? null) || !is_string($url)
                || !str_starts_with($url, '/products/')) { continue; }
            $catalog[$node['path']] = ['node' => $node, 'url' => $url, 'type' => $route['type'] ?? '', 'group' => str_starts_with($node['path'], 'automotive-products/') ? 'automotive' : 'general'];
        }
        $visit = static function (array $node, string $group) use (&$visit, &$catalog): void {
            if (is_string($node['path'] ?? null)) { $catalog[$node['path']] ??= ['node' => $node, 'url' => '', 'type' => $node['type'] ?? '', 'group' => $group]; }
            foreach ($node['children'] ?? [] as $child) { if (is_array($child)) { $visit($child, $group); } }
        };
        foreach ($catalog as $entry) { if ($entry['type'] === 'group') { $visit($entry['node'], $entry['group']); } }
        return $catalog;
    }

    public static function choices(bool $families, bool $includeGroups = false): array
    {
        $options = [];
        foreach (self::catalog() as $path => $entry) {
            if (($families && ((substr_count($path, '/') === 1 && ($entry['node']['type'] ?? '') === 'category') || ($includeGroups && $entry['type'] === 'group')))
                || (!$families && $entry['type'] === 'series' && $entry['url'] !== '')) {
                $options[$path] = ($entry['group'] === 'automotive' ? 'Automotive — ' : 'General — ') . $entry['node']['name'];
            }
        }
        return $options;
    }

    protected function register_controls(): void
    {
        $families = $this->catalogName === 'swn-product-families';
        $this->start_controls_section('content', ['label' => 'Catalog selection']);
        $this->add_control('source', ['label' => 'Show', 'type' => Controls_Manager::SELECT, 'default' => 'automatic', 'options' => ['automatic' => $families ? 'All existing product families' : 'First catalog series', 'selected' => 'My ordered selection']]);
        $this->add_control('limit', ['label' => 'Number of cards', 'type' => Controls_Manager::NUMBER, 'min' => 1, 'max' => 30, 'default' => $families ? 7 : 6, 'condition' => ['source' => 'automatic']]);
        $items = new \Elementor\Repeater();
        $items->add_control('label', ['label' => 'List label', 'type' => Controls_Manager::TEXT, 'default' => 'Product card', 'description' => 'A name for this row in the editor. The card uses the catalog’s current product name.']);
        $items->add_control('path', ['label' => $families ? 'Existing family or group' : 'Existing series', 'type' => Controls_Manager::SELECT2, 'label_block' => true, 'options' => self::choices($families, $families)]);
        if ($families) { $items->add_control('title', ['label' => 'Card heading (optional)', 'type' => Controls_Manager::TEXT, 'description' => 'Leave empty to use the catalog name. A heading can describe a particular application of this family.']); }
        $items->add_control('description', ['label' => 'Card introduction (optional)', 'type' => Controls_Manager::TEXTAREA]);
        $items->add_control('image', ['label' => 'Card image (optional)', 'type' => Controls_Manager::MEDIA]);
        $items->add_control('image_alt', ['label' => 'Image description (optional)', 'type' => Controls_Manager::TEXT]);
        if (!$families) { $items->add_control('link', ['label' => 'Card link (optional)', 'type' => Controls_Manager::URL]); }
        $this->add_control('items', ['label' => 'Ordered cards', 'type' => Controls_Manager::REPEATER, 'fields' => $items->get_controls(), 'default' => [], 'title_field' => '{{{ label }}}', 'prevent_empty' => false, 'condition' => ['source' => 'selected']]);
        if ($families) {
            $this->add_control('show_groups', ['label' => 'Show group tabs', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes']);
            $this->add_control('general_label', ['label' => 'General tab', 'type' => Controls_Manager::TEXT, 'default' => 'General', 'condition' => ['show_groups' => 'yes']]);
            $this->add_control('automotive_label', ['label' => 'Automotive tab', 'type' => Controls_Manager::TEXT, 'default' => 'Automotive', 'condition' => ['show_groups' => 'yes']]);
        }
        $this->add_control('link_label', ['label' => 'Link label', 'type' => Controls_Manager::TEXT, 'default' => 'View More']);
        $this->end_controls_section();
        $this->collectionPresentation($families ? 4 : 5, true);
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $families = $this->catalogName === 'swn-product-families';
        $catalog = self::catalog();
        $choices = self::choices($families);
        $selectionChoices = $families ? self::choices(true, true) : $choices;
        $rows = [];
        if (($s['source'] ?? 'automatic') === 'selected') {
            foreach (is_array($s['items'] ?? null) ? $s['items'] : [] as $row) {
                if (is_array($row) && isset($selectionChoices[$row['path'] ?? ''])) { $rows[] = $row; }
            }
        } else {
            $paths = array_keys($choices);
            $preferred = 'general-products/emc-components/chip-array-ferrite-bead/a4k-series';
            if (!$families && in_array($preferred, $paths, true)) { $paths = array_merge([$preferred], array_values(array_diff($paths, [$preferred]))); }
            foreach (array_slice($paths, 0, max(1, min(30, (int) ($s['limit'] ?? ($families ? 7 : 6))))) as $path) { $rows[] = ['path' => $path]; }
        }
        if ($families && ($s['show_groups'] ?? 'yes') === 'yes') {
            echo '<div class="button-group swn-product-groups">';
            foreach (['general' => 'general_label', 'automotive' => 'automotive_label'] as $group => $key) { echo '<button type="button" class="button small" data-swn-product-tab="' . $group . '" aria-pressed="' . ($group === 'general' ? 'true' : 'false') . '">' . esc_html((string) ($s[$key] ?? ucfirst($group))) . '</button>'; }
            echo '</div>';
        }
        $this->collectionOpen($s, $families ? 'families' : 'releases', true);
        $managedMedia = \Superworld\Core\Api\AssetUrl::managedConnection() ? [] : get_option('superworld_fecs_image_map', []);
        foreach ($rows as $row) {
            $entry = $catalog[$row['path']];
            $node = $entry['node'];
            $title = $families && trim((string) ($row['title'] ?? '')) !== '' ? trim((string) $row['title']) : (string) $node['name'];
            $parentPath = str_contains($row['path'], '/') ? substr($row['path'], 0, (int) strrpos($row['path'], '/')) : '';
            $description = (string) ($row['description'] ?? ($families ? ($node['description'] ?? '') : ($catalog[$parentPath]['node']['name'] ?? '')));
            $image = (string) ($row['image']['url'] ?? '');
            if ($image === '' && \Superworld\Core\Api\AssetUrl::managedConnection()) {
                $card = \Superworld\Core\Core\Plugin::api()->request($families ? 'category' : 'summary', ['path'=>$row['path']]);
                if (!is_wp_error($card)) {
                    $image = \Superworld\Core\Api\AssetUrl::resolve($card['media'][$families ? 'category_icon_image_media_id' : 'series_product_image'] ?? '');
                }
            }
            if ($image === '' && !$families && isset($managedMedia['bySeries'][$row['path']])) {
                $image = wp_get_attachment_image_url((int) $managedMedia['bySeries'][$row['path']], 'full') ?: '';
            }
            if ($image === '') { $image = Website::assetUrl() . '/media/placeholder-' . ($families ? '320x220' : '250x194') . '.svg'; }
            $url = home_url(rtrim($entry['url'], '/') . '/');
            if (!$families && !empty($row['link']['url'])) { $url = $row['link']['url']; }
            $tag = $families ? 'article' : 'a';
            echo '<' . $tag . ' class="swn-item ' . ($families ? 'media-card' : 'release-product-card') . ' elementor-repeater-item-' . esc_attr((string) ($row['_id'] ?? '')) . '" data-swn-catalog-group="' . esc_attr($entry['group']) . '" data-catalog-api-path="' . esc_attr($row['path']) . '" data-swn-item-label="' . esc_attr($title) . '"' . ($families ? '' : ' href="' . esc_url($url) . '"') . '>';
            echo '<div class="ph image-cover swn-card-image"><img src="' . esc_url($image) . '" alt="' . esc_attr((string) ($row['image_alt'] ?? $title)) . '" loading="lazy"></div><div class="swn-item-copy ' . ($families ? 'media-card-body' : 'release-product-copy') . '"><div><h3 class="swn-item-title">' . esc_html($title) . '</h3><p class="swn-item-description">' . esc_html($description) . '</p></div>';
            if ($families) { echo '<div class="media-card-footer"><a class="link-arrow" href="' . esc_url($url) . '">' . esc_html((string) ($s['link_label'] ?? 'View More')) . '<span class="sr-only">: ' . esc_html($title) . '</span></a></div>'; }
            else { echo '<span class="release-product-arrow" aria-hidden="true"></span>'; }
            echo '</div></' . $tag . '>';
        }
        $this->collectionClose($s, true);
    }
}
