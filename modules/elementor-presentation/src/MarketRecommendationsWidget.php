<?php
declare(strict_types=1);

namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use Superworld\Core\Api\RequestValidator;

/** Uses canonical catalog paths saved by editors and resolves live series details on demand. */
final class MarketRecommendationsWidget extends Widget_Base
{
    public function get_name(): string { return 'swn-market-recommendations'; }
    public function get_title(): string { return 'Superworld Market Recommendations'; }
    public function get_icon(): string { return 'eicon-product-categories'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_script_depends(): array { return ['superworld-market-systems']; }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label' => 'Recommendation']);
        $this->add_control('role', ['label' => 'Circuit role', 'type' => Controls_Manager::TEXT, 'dynamic' => ['active' => true]]);
        $this->add_control('reason', ['label' => 'Purpose', 'type' => Controls_Manager::TEXTAREA, 'dynamic' => ['active' => true]]);
        $this->add_control('condition', ['label' => 'Selection notes', 'type' => Controls_Manager::TEXTAREA]);
        $this->add_control('presentation', [
            'label' => 'Series presentation', 'type' => Controls_Manager::SELECT, 'default' => 'list',
            'options' => ['list' => 'Expandable list', 'chips' => 'Series chips'],
        ]);
        $this->add_control('catalog_paths', [
            'label' => 'Canonical FECS series paths', 'type' => Controls_Manager::TEXTAREA,
            'description' => 'Enter one canonical series path per line. Current names and specifications are retrieved from the catalog.',
        ]);
        $this->end_controls_section();
        $this->start_controls_section('appearance', ['label' => 'Recommendation', 'tab' => Controls_Manager::TAB_STYLE]);
        $this->add_control('text_color', ['label' => 'Text color', 'type' => Controls_Manager::COLOR,
            'selectors' => ['{{WRAPPER}} .sw-market-recommendation' => 'color: {{VALUE}};']]);
        $this->add_group_control(Group_Control_Typography::get_type(), ['name' => 'label_type', 'selector' => '{{WRAPPER}} .sw-market-recommendation h4']);
        $this->add_responsive_control('spacing', ['label' => 'Spacing', 'type' => Controls_Manager::SLIDER,
            'selectors' => ['{{WRAPPER}} .sw-market-recommendation' => 'gap: {{SIZE}}{{UNIT}};']]);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $actions = ButtonControls::labels($this->get_name(), $settings);
        $paths = preg_split('/\R/u', (string) ($settings['catalog_paths'] ?? '')) ?: [];
        $paths = array_values(array_unique(array_filter(array_map('trim', $paths), RequestValidator::isPath(...))));
        $paths = array_slice($paths, 0, 12);
        $chips = ($settings['presentation'] ?? '') === 'chips';
        echo '<div class="sw-market-recommendation' . ($chips ? ' sw-market-recommendation--chips' : '') . '" data-paths="' . esc_attr(wp_json_encode($paths)) . '"';
        if ($chips) {
            echo ' data-upload-base="' . esc_url(wp_get_upload_dir()['baseurl']) . '" data-detail-id="sw-market-series-' . esc_attr($this->get_id()) . '"';
        }
        foreach (['datasheet','spec'] as $key) {
            if (isset($actions[$key])) { echo ' data-label-' . $key . '="' . esc_attr($actions[$key]) . '"'; }
        }
        echo ' data-tree="' . esc_url(rest_url('superworld/v1/tree')) . '" data-summary="' . esc_url(rest_url('superworld/v1/summary')) . '"';
        echo ' data-search-url="' . esc_url(home_url('/tools/spec-search/')) . '">';
        if ($chips) {
            echo '<div class="sw-market-series-image">Product image unavailable</div><div class="sw-market-recommendation-copy">';
        }
        if (!empty($settings['role'])) {
            echo '<h4>' . esc_html((string) $settings['role']) . '</h4>';
        }
        if ($chips) {
            echo '<p class="sw-market-series-category" hidden></p>';
        }
        if (!empty($settings['reason'])) {
            echo '<p>' . esc_html((string) $settings['reason']) . '</p>';
        }
        if (!empty($settings['condition'])) {
            echo '<details><summary>' . esc_html($actions['notes'] ?? 'Selection notes') . '</summary><p>' . esc_html((string) $settings['condition']) . '</p></details>';
        }
        if ($chips) {
            echo '</div>';
        }
        if ($paths !== []) {
            echo '<div class="sw-market-series"' . ($chips ? ' role="group" aria-label="Series"' : ' aria-live="polite"') . '></div>';
        }
        echo '</div>';
    }
}
