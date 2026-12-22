<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

trait CollectionPresentation
{
    protected function usesComponentCards(): bool { return false; }
    protected function collectionSizingDefaults(): array { return []; }
    protected function preservesCollectionGrid(): bool { return false; }

    protected function collectionPresentation(int $columns, bool $carousel, bool $hasImages = true, bool $hasText = true, bool $hasBodyText = true, bool $hasColumns = true): void
    {
        $name = $this->get_name();
        $facts = $name === 'swn-company-facts';
        $textCards = $name === 'swn-text-cards';
        $originalGrid = $textCards || $this->preservesCollectionGrid();
        $componentCards = $this->usesComponentCards();
        $sizing = $this->collectionSizingDefaults();
        $cards = $componentCards || in_array($name, ['swn-product-releases', 'swn-product-families', 'swn-certificates'], true);
        $itemSelector = $componentCards ? '{{WRAPPER}} .swn-component-item > *' : '{{WRAPPER}} .swn-item';
        $titleSelector = $componentCards ? '{{WRAPPER}} .swn-component-item :is(h2,h3,h4)' : '{{WRAPPER}} .swn-item-title';
        $bodySelector = $componentCards ? '{{WRAPPER}} .swn-component-item p, {{WRAPPER}} .swn-component-item small' : '{{WRAPPER}} .swn-item-description, {{WRAPPER}} .swn-item-detail';
        if ($carousel) {
            $this->start_controls_section('navigation', ['label' => 'Slider']);
            $this->add_control('slider_label', ['label' => 'Accessible name', 'type' => Controls_Manager::TEXT, 'default' => $this->get_title()]);
            $this->add_control('arrows', ['label' => 'Show arrows', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes']);
            foreach (['prev'=>'Previous slide','next'=>'Next slide'] as $key => $label) {
                $this->add_control('swn_slide_' . $key, ['type'=>Controls_Manager::TEXT, 'label'=>$label, 'condition'=>['arrows'=>'yes']]);
            }
            $this->add_control('dots', ['label' => 'Show dots', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes']);
            $this->add_control('advance_by', ['label' => 'Advance by', 'type' => Controls_Manager::SELECT, 'default' => 'item', 'options' => ['item' => 'One item', 'page' => 'One visible page']]);
            $this->add_control('autoplay', ['label' => 'Autoplay', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes']);
            $this->add_control('delay', ['label' => 'Seconds between slides', 'type' => Controls_Manager::NUMBER, 'min' => 3, 'max' => 30, 'step' => 0.5, 'default' => 4.5, 'condition' => ['autoplay' => 'yes']]);
            $this->add_control('pause_button', ['label' => 'Show pause button', 'type' => Controls_Manager::SWITCHER, 'default' => '', 'condition' => ['autoplay' => 'yes']]);
            $this->end_controls_section();
            ButtonControls::slider($this);
        }
        $this->start_controls_section('presentation', ['label' => 'Cards and layout', 'tab' => Controls_Manager::TAB_STYLE]);
        if ($originalGrid) {
            $this->add_responsive_control('column_layout', ['label' => 'Column layout', 'type' => Controls_Manager::SELECT, 'default' => 'original', 'options' => ['original' => 'Original layout', 'equal' => 'Equal columns'], 'selectors_dictionary' => ['original' => 'revert-layer', 'equal' => 'repeat(var(--swn-columns),minmax(0,1fr))'], 'selectors' => [($textCards ? '{{WRAPPER}} .swn-text-collection' : '{{WRAPPER}} .swn-collection') => 'grid-template-columns:{{VALUE}};']]);
        }
        if ($hasColumns) {
            $columnControl = ['label' => $carousel ? 'Visible items' : 'Columns', 'type' => Controls_Manager::NUMBER, 'min' => 1, 'max' => 6, 'default' => $columns, 'tablet_default' => $facts ? 3 : min(2, $columns), 'mobile_default' => $facts || $name === 'swn-capability-cards' ? 2 : 1, 'description' => $cards ? 'Used by the Equal columns layout.' : '', 'selectors' => ['{{WRAPPER}} .swn-collection' => '--swn-columns:{{VALUE}};']];
            if ($name === 'swn-media-cards') { $columnControl['laptop_default'] = 2; }
            $this->add_responsive_control('columns', $columnControl);
        }
        $directGap = $originalGrid || in_array($name, ['swn-system-flow', 'swn-media-cards'], true);
        $this->add_responsive_control('gap', ['label' => 'Space between items', 'type' => Controls_Manager::SLIDER, 'range' => ['px' => ['min' => 0, 'max' => 100]], 'selectors' => ['{{WRAPPER}} .swn-collection' => $directGap ? 'gap:{{SIZE}}{{UNIT}};' : '--swn-gap:{{SIZE}}{{UNIT}};--swn-row-gap:{{SIZE}}{{UNIT}};']]);
        if ($cards) {
            $certificate = $name === 'swn-certificates';
            $layoutOptions = ['columns' => 'Equal columns', 'fixed' => 'Fixed card width (peek)'];
            $layoutWidths = [
                'columns' => 'calc((100% - (var(--swn-columns) - 1) * var(--swn-gap)) / var(--swn-columns))',
                'fixed' => 'var(--swn-fixed-width,300px)',
            ];
            if ($name === 'swn-product-families') {
                $layoutOptions = ['original' => 'Original design'] + $layoutOptions;
                $layoutWidths['original'] = 'var(--swn-reference-card-width,' . $layoutWidths['columns'] . ')';
            }
            $this->add_responsive_control('card_sizing', ['label' => 'Card layout', 'type' => Controls_Manager::SELECT, 'options' => $layoutOptions, 'default' => $sizing['desktop'] ?? 'columns', 'laptop_default' => $sizing['laptop'] ?? ($certificate ? 'fixed' : 'columns'), 'tablet_default' => $sizing['tablet'] ?? 'fixed', 'mobile_default' => $sizing['mobile'] ?? 'fixed', 'selectors_dictionary' => $layoutWidths, 'selectors' => ['{{WRAPPER}} .swn-collection' => '--swn-card-width:{{VALUE}};']]);
            $this->add_responsive_control('card_width', ['label' => 'Card width', 'type' => Controls_Manager::SLIDER, 'size_units' => ['px'], 'range' => ['px' => ['min' => 120, 'max' => 800]], 'default' => ['unit' => 'px', 'size' => 300], 'description' => 'Used by the Fixed card width layout. Cards shrink to fit narrow screens.', 'selectors' => ['{{WRAPPER}} .swn-collection' => '--swn-fixed-width:{{SIZE}}{{UNIT}};']]);
            $this->add_responsive_control('peek_space', ['label' => 'Minimum next-card space', 'type' => Controls_Manager::SLIDER, 'size_units' => ['px'], 'range' => ['px' => ['min' => 0, 'max' => 150]], 'default' => ['unit' => 'px', 'size' => 0], 'laptop_default' => ['unit' => 'px', 'size' => $certificate ? 48 : 0], 'tablet_default' => ['unit' => 'px', 'size' => $certificate ? 48 : 0], 'mobile_default' => ['unit' => 'px', 'size' => $certificate ? 48 : 0], 'description' => 'Reserves space beside a card on narrow screens. Set to zero for a full-width card.', 'selectors' => ['{{WRAPPER}} .swn-collection' => '--swn-peek:{{SIZE}}{{UNIT}};']]);
        }
        if ($hasText) {
            $captionPadding = $componentCards && !$hasBodyText;
            $this->add_responsive_control('item_padding', ['label' => $captionPadding ? 'Caption padding' : 'Card padding', 'type' => Controls_Manager::DIMENSIONS, 'size_units' => ['px', 'em', '%'], 'selectors' => [($captionPadding ? $titleSelector : ($componentCards ? $itemSelector : ($originalGrid ? '{{WRAPPER}} .swn-item' : '{{WRAPPER}} .swn-item-copy, {{WRAPPER}} .swn-fact, {{WRAPPER}} .swn-capability'))) => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
            $this->add_control('title_color', ['label' => 'Heading color', 'type' => Controls_Manager::COLOR, 'selectors' => [$titleSelector => 'color:{{VALUE}};']]);
            if ($hasBodyText) { $this->add_control('text_color', ['label' => 'Text color', 'type' => Controls_Manager::COLOR, 'selectors' => [$bodySelector => 'color:{{VALUE}};']]); }
        }
        if ($carousel) {
            $this->add_control('accent', ['label' => 'Navigation accent', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .swn-collection' => '--blue:{{VALUE}};--swn-accent:{{VALUE}};', '{{WRAPPER}} .swn-collection-controls > [data-swn-prev], {{WRAPPER}} .swn-collection-controls > [data-swn-next]' => 'background-color:{{VALUE}};border-color:{{VALUE}};']]);
        }
        $this->add_control('card_background', ['label' => 'Card background', 'type' => Controls_Manager::COLOR, 'selectors' => [$itemSelector => 'background-color:{{VALUE}};']]);
        $this->add_group_control(\Elementor\Group_Control_Border::get_type(), ['name' => 'card_border', 'selector' => $itemSelector]);
        if ($hasText) {
            $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name' => 'title_typography', 'label' => 'Heading typography', 'selector' => $titleSelector]);
            if ($hasBodyText) { $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name' => 'text_typography', 'label' => 'Text typography', 'selector' => $bodySelector]); }
        }
        if ($hasImages) {
            $this->add_responsive_control('image_height', ['label' => 'Image height', 'type' => Controls_Manager::SLIDER, 'size_units' => ['px', 'vh'], 'range' => ['px' => ['min' => 50, 'max' => 1000]], 'selectors' => ['{{WRAPPER}} .swn-collection' => '--swn-image-height:{{SIZE}}{{UNIT}};']]);
            $this->add_control('image_fit', ['label' => 'Image fit', 'type' => Controls_Manager::SELECT, 'default' => 'cover', 'options' => ['cover' => 'Cover', 'contain' => 'Contain'], 'selectors' => ['{{WRAPPER}} .swn-collection img' => 'object-fit:{{VALUE}};']]);
        }
        $this->end_controls_section();
    }

    private function collectionOpen(array $settings, string $variant, bool $carousel): void
    {
        echo '<div class="swn-collection swn-collection--' . esc_attr($variant) . ($variant === 'facts' ? ' achievement-strip' : '') . '"';
        if ($variant === 'components' && array_key_exists('show_images', $settings)) { echo ' data-swn-show-images="' . ($settings['show_images'] === 'yes' ? '1' : '0') . '"'; }
        if ($carousel) {
            echo ' data-swn-collection-carousel="1" data-swn-advance="' . (($settings['advance_by'] ?? 'item') === 'page' ? 'page' : 'item') . '" data-swn-autoplay="' . (($settings['autoplay'] ?? 'yes') === 'yes' ? '1' : '0') . '" data-swn-delay="' . esc_attr((string) max(3, min(30, (float) ($settings['delay'] ?? 4.5)))) . '" role="region" aria-roledescription="carousel" aria-label="' . esc_attr((string) ($settings['slider_label'] ?? $this->get_title())) . '"';
        }
        echo '><div class="swn-collection-window"' . ($carousel ? ' tabindex="0"' : '') . '><div class="swn-collection-track' . ($variant === 'capabilities' ? ' company-values' : '') . '">';
    }

    private function collectionClose(array $settings, bool $carousel): void
    {
        echo '</div></div>';
        if ($carousel) {
            $prev = trim(wp_strip_all_tags((string) ($settings['swn_slide_prev'] ?? '')));
            $next = trim(wp_strip_all_tags((string) ($settings['swn_slide_next'] ?? '')));
            echo '<div class="carousel-controls swn-collection-controls">';
            if (($settings['arrows'] ?? 'yes') === 'yes') { echo '<button type="button" data-swn-prev aria-label="' . esc_attr($prev !== '' ? $prev : 'Previous slide') . '">' . esc_html($prev !== '' ? $prev : 'Prev') . '</button>'; }
            if (($settings['dots'] ?? 'yes') === 'yes') { echo '<div class="swn-carousel-dots" data-swn-dots></div>'; }
            if (($settings['arrows'] ?? 'yes') === 'yes') { echo '<button type="button" data-swn-next aria-label="' . esc_attr($next !== '' ? $next : 'Next slide') . '">' . esc_html($next !== '' ? $next : 'Next') . '</button>'; }
            if (($settings['autoplay'] ?? 'yes') === 'yes' && ($settings['pause_button'] ?? '') === 'yes') { echo '<button type="button" data-swn-pause aria-pressed="false">Pause slideshow</button>'; }
            echo '<span class="sr-only" data-swn-status aria-live="polite"></span></div>';
        }
        echo '</div>';
    }
}
