<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;

/** Shared native controls. Existing Elementor/UE widgets never inherit this class. */
abstract class BaseWidget extends \Elementor\Widget_Base
{
    private static array $queryOwners = [];
    private array $queryKeys = [];

    public function get_name(): string { return static::ID; }
    public function get_title(): string { return __(static::TITLE, 'superworld-core'); }
    public function get_icon(): string { return 'eicon-apps'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_keywords(): array { return ['superworld', 'native', static::ASSET]; }
    public function get_custom_help_url(): string { return admin_url('admin.php?page=superworld-native-widgets#usage'); }
    public function get_style_depends(): array { return ['swc-ew-common', 'swc-ew-' . static::ASSET]; }
    public function get_script_depends(): array { return ['swc-ew-runtime', 'swc-ew-' . static::ASSET]; }
    protected function is_dynamic_content(): bool { return true; }

    protected function register_controls(): void
    {
        $this->register_content_controls();
        if ($this->supports_dynamic_source()) { $this->add_source_controls(); }
        $this->register_style_controls();
    }

    abstract protected function register_content_controls(): void;
    protected function supports_dynamic_source(): bool { return true; }
    protected function primary_rows_key(): string { return 'items'; }

    protected function add_heading_controls(string $title, string $description = ''): void
    {
        $this->add_control('title', ['label' => __('Heading', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => $title, 'label_block' => true]);
        $this->add_control('description', ['label' => __('Introduction', 'superworld-core'), 'type' => Controls_Manager::TEXTAREA, 'default' => $description]);
    }

    protected function add_source_controls(bool $catalog = true): void
    {
        $this->start_controls_section('swc_data', ['label' => __('Content source', 'superworld-core')]);
        $sources = ['manual' => __('Manual widget entries', 'superworld-core'), 'posts' => __('Published WordPress content', 'superworld-core'), 'terms' => __('Public taxonomy terms', 'superworld-core')];
        if ($catalog) { $sources['catalog'] = __('Superworld Catalog children', 'superworld-core'); }
        $this->add_control('data_source', ['label' => __('Source', 'superworld-core'), 'type' => Controls_Manager::SELECT, 'default' => 'manual', 'options' => $sources, 'description' => __('Dynamic sources replace the primary item list. They never change or delete your manual entries.', 'superworld-core')]);
        $types = [];
        foreach (get_post_types(['public' => true], 'objects') as $type) {
            if ($type->name !== 'attachment') { $types[$type->name] = $type->label; }
        }
        $this->add_control('source_post_type', ['label' => __('Post type', 'superworld-core'), 'type' => Controls_Manager::SELECT, 'default' => 'post', 'options' => $types, 'condition' => ['data_source' => 'posts']]);
        $taxonomies = [];
        foreach (get_taxonomies(['public' => true], 'objects') as $tax) { $taxonomies[$tax->name] = $tax->label; }
        $this->add_control('source_taxonomy', ['label' => __('Taxonomy', 'superworld-core'), 'type' => Controls_Manager::SELECT, 'default' => 'category', 'options' => $taxonomies, 'condition' => ['data_source' => 'terms']]);
        $this->add_control('source_ids', ['label' => __('Selected record IDs (optional)', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'description' => __('Comma separated IDs; only public published records are rendered.', 'superworld-core'), 'condition' => ['data_source' => ['posts', 'terms']]]);
        $this->add_control('source_limit', ['label' => __('Maximum items', 'superworld-core'), 'type' => Controls_Manager::NUMBER, 'default' => 12, 'min' => 1, 'max' => 50, 'condition' => ['data_source!' => 'manual']]);
        $this->add_control('source_order', ['label' => __('Order', 'superworld-core'), 'type' => Controls_Manager::SELECT, 'default' => 'DESC', 'options' => ['DESC' => __('Newest first', 'superworld-core'), 'ASC' => __('Oldest first', 'superworld-core')], 'condition' => ['data_source' => 'posts']]);
        $this->add_control('catalog_path', ['label' => __('Catalog category path', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => '', 'description' => __('Use an existing category path from your configured Catalog API.', 'superworld-core'), 'condition' => ['data_source' => 'catalog']]);
        $this->add_control('catalog_url', ['label' => __('Catalog page', 'superworld-core'), 'type' => Controls_Manager::URL, 'default' => ['url' => ''], 'description' => __('Select the WordPress page containing your existing Catalog component.', 'superworld-core'), 'condition' => ['data_source' => 'catalog']]);
        $this->add_control('catalog_query_key', ['label' => __('Catalog path query key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'sw_path', 'description' => __('Use sw_path for the legacy Catalog shortcode or swc_KEY_path for a Product component with that key.', 'superworld-core'), 'condition' => ['data_source' => 'catalog']]);
        $map = new Repeater();
        $map->add_control('target', ['label' => __('Item field', 'superworld-core'), 'type' => Controls_Manager::SELECT, 'default' => 'description', 'options' => array_combine(DataProvider::MAPPABLE_FIELDS, DataProvider::MAPPABLE_FIELDS)]);
        $map->add_control('meta_key', ['label' => __('Registered public custom field', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'description' => __('Use a registered public REST view field. Protected, private, edit-only and custom-prepared fields are excluded.', 'superworld-core')]);
        $this->add_control('source_fields', ['label' => __('Custom field mappings', 'superworld-core'), 'type' => Controls_Manager::REPEATER, 'fields' => $map->get_controls(), 'default' => [], 'title_field' => '{{{ target }}}', 'condition' => ['data_source' => 'posts']]);
        $this->end_controls_section();
    }

    private function register_style_controls(): void
    {
        $root = '{{WRAPPER}} .swc-ew';
        $gapSelectors = implode(', ', array_map(static fn (string $selector): string => $root . ' ' . $selector, [
            '.swc-ew-industries__list', '.swc-ew-home-regional__regions', '.swc-ew-global-presence__container',
            '.swc-ew-milestones__track', '.swc-ew-validation__panel', '.swc-ew-locations__regions',
            '.market-grid', '.subapp-list',
        ]));
        $bodySelectors = $root . ', ' . $root . ' p, ' . $root . ' .swc-ew-industries__copy > span';
        $this->start_controls_section('swc_style', ['label' => __('Section styles', 'superworld-core'), 'tab' => Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('swc_padding', ['label' => __('Section padding', 'superworld-core'), 'type' => Controls_Manager::DIMENSIONS, 'size_units' => ['px', '%', 'em'], 'selectors' => [$root => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_responsive_control('swc_content_width', ['label' => __('Content width', 'superworld-core'), 'type' => Controls_Manager::SLIDER, 'size_units' => ['px', '%'], 'range' => ['px' => ['min' => 240, 'max' => 2000], '%' => ['min' => 20, 'max' => 100]], 'selectors' => [$root . ' > .container' => 'max-width:{{SIZE}}{{UNIT}};']]);
        $this->add_responsive_control('swc_gap', ['label' => __('Item gap', 'superworld-core'), 'type' => Controls_Manager::SLIDER, 'range' => ['px' => ['min' => 0, 'max' => 100]], 'selectors' => [$gapSelectors => 'gap:{{SIZE}}{{UNIT}};']]);
        $this->add_responsive_control('swc_alignment', ['label' => __('Heading alignment', 'superworld-core'), 'type' => Controls_Manager::CHOOSE, 'options' => ['left' => ['title' => 'Left', 'icon' => 'eicon-text-align-left'], 'center' => ['title' => 'Center', 'icon' => 'eicon-text-align-center'], 'right' => ['title' => 'Right', 'icon' => 'eicon-text-align-right']], 'selectors' => [$root . ' .section-heading, ' . $root . ' h2' => 'text-align:{{VALUE}};']]);
        $this->add_control('swc_color', ['label' => __('Text color', 'superworld-core'), 'type' => Controls_Manager::COLOR, 'selectors' => [$bodySelectors => '--ink:{{VALUE}};color:{{VALUE}};']]);
        $this->add_control('swc_accent', ['label' => __('Accent color', 'superworld-core'), 'type' => Controls_Manager::COLOR, 'selectors' => [
            $root . ' .swc-ew-industries__item.is-active, ' . $root . ' [data-region-card].is-active' => 'border-color:{{VALUE}};box-shadow:inset 4px 0 0 {{VALUE}};',
            $root . ' [data-region-pin].is-active::before, ' . $root . ' [data-company-region-pin].is-active::before' => 'background:{{VALUE}};border-color:{{VALUE}};',
            $root . ' .swc-ew-milestones__item.is-active .swc-ew-milestones__image::before' => 'background:{{VALUE}};',
            $root . ' [role="tab"][aria-selected="true"], ' . $root . ' [data-dot][aria-current="true"], ' . $root . ' [data-series-chip].is-active' => 'background:{{VALUE}};border-color:{{VALUE}};',
            $root . ' [data-market-card].is-open' => 'border-color:{{VALUE}};',
        ]]);
        $this->add_group_control(Group_Control_Typography::get_type(), ['name' => 'swc_heading', 'label' => __('Heading typography', 'superworld-core'), 'selector' => $root . ' h2']);
        $this->add_group_control(Group_Control_Typography::get_type(), ['name' => 'swc_body', 'label' => __('Body typography', 'superworld-core'), 'selector' => $bodySelectors]);
        $this->add_group_control(Group_Control_Background::get_type(), ['name' => 'swc_background', 'types' => ['classic', 'gradient'], 'selector' => $root]);
        $this->add_group_control(Group_Control_Border::get_type(), ['name' => 'swc_border', 'selector' => $root]);
        $this->end_controls_section();
    }

    protected function rows(string $key = 'items'): array
    {
        $settings = $this->get_settings_for_display();
        $manual = DataProvider::manual($settings[$key] ?? []);
        if (!$this->supports_dynamic_source() || $key !== $this->primary_rows_key()) { return $manual; }
        return DataProvider::items($settings, $manual);
    }

    protected function media_url(mixed $value): string
    {
        if (is_array($value)) {
            $rawId = $value['id'] ?? 0;
            $id = is_int($rawId) || (is_string($rawId) && ctype_digit($rawId)) ? absint($rawId) : 0;
            if ($id && ($url = wp_get_attachment_image_url($id, 'full'))) { return $url; }
            $value = $value['url'] ?? '';
        }
        return is_string($value) ? esc_url_raw($value, ['http', 'https']) : '';
    }

    protected static function asset(string $file): string { return plugins_url('assets/native/media/' . rawurlencode(basename($file)), SUPERWORLD_CORE_FILE); }

    protected function link_attributes(mixed $link): string
    {
        $link = is_array($link) ? $link : ['url' => is_string($link) ? $link : ''];
        $url = esc_url(is_string($link['url'] ?? null) ? $link['url'] : '');
        $rel = [];
        if (!empty($link['is_external'])) { $rel[] = 'noopener'; $rel[] = 'noreferrer'; }
        if (!empty($link['nofollow'])) { $rel[] = 'nofollow'; }
        return 'href="' . $url . '"' . (!empty($link['is_external']) ? ' target="_blank"' : '') . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '');
    }

    protected function query_key(string $default = 'system'): string
    {
        if (isset($this->queryKeys[$default])) { return $this->queryKeys[$default]; }
        $settings = $this->get_settings_for_display();
        $requested = sanitize_key(is_string($settings['query_key'] ?? null) ? $settings['query_key'] : $default) ?: $default;
        $owner = static::ID . ':' . $this->get_id();
        $key = !isset(self::$queryOwners[$requested]) || self::$queryOwners[$requested] === $owner ? $requested : $requested . '_' . sanitize_key($this->get_id());
        self::$queryOwners[$key] = $owner;
        return $this->queryKeys[$default] = $key;
    }

    protected function open_root(string $extraClasses = ''): void
    {
        $queryAttribute = static::ASSET === 'communication' ? ' data-query-key="' . esc_attr($this->query_key('system')) . '"' : '';
        echo '<section id="swc-ew-' . esc_attr($this->get_id()) . '" class="swc-ew swc-ew-' . esc_attr(static::ASSET) . ($extraClasses !== '' ? ' ' . esc_attr($extraClasses) : '') . '" data-swc-ew="' . esc_attr(static::ID) . '"' . $queryAttribute . '>';
    }
    protected function close_root(): void { echo '</section>'; }
    protected function action_label(array $settings, string $key, string $fallback = ''): string
    {
        $raw = $settings['swn_label_' . $key] ?? '';
        $label = is_string($raw) ? trim(wp_strip_all_tags($raw)) : '';
        return $label !== '' ? $label : $fallback;
    }

    protected function render_heading(array $settings, bool $center = false): void
    {
        echo '<div class="section-heading' . ($center ? ' center' : '') . '"><h2>' . esc_html(is_scalar($settings['title'] ?? null) ? (string) $settings['title'] : '') . '</h2>';
        if (!empty($settings['description']) && is_string($settings['description'])) { echo '<p>' . nl2br(esc_html($settings['description'])) . '</p>'; }
        echo '</div>';
    }
}
