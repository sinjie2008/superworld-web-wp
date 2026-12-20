<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** Add optional card sizing to the existing native, data-driven Loop Carousel. */
final class LoopPresentation
{
    public static function register(): void
    {
        add_action('elementor/element/loop-carousel/section_layout/after_section_end', static function ($widget): void {
            $widget->start_controls_section('swn_card_sizing', ['label' => 'Superworld card sizing', 'tab' => Controls_Manager::TAB_STYLE]);
            $widget->add_control('swn_peek_layout', ['label' => 'Use responsive card widths', 'type' => Controls_Manager::SWITCHER, 'default' => '', 'prefix_class' => 'swn-peek-layout-', 'frontend_available' => true, 'render_type' => 'template']);
            $widget->add_responsive_control('swn_item_sizing', ['label' => 'Card layout', 'type' => Controls_Manager::SELECT, 'options' => ['columns' => 'Equal columns', 'fixed' => 'Fixed card width (peek)'], 'default' => 'columns', 'laptop_default' => 'fixed', 'tablet_default' => 'fixed', 'mobile_default' => 'fixed', 'condition' => ['swn_peek_layout' => 'yes'], 'selectors_dictionary' => ['columns' => 'calc((100% - (var(--swiper-slides-to-display,4) - 1) * var(--swiper-slides-gap,22px)) / var(--swiper-slides-to-display,4))', 'fixed' => 'var(--swn-loop-fixed-width,300px)'], 'selectors' => ['{{WRAPPER}}' => '--swn-loop-card-width:{{VALUE}};']]);
            $widget->add_responsive_control('swn_card_width', ['label' => 'Card width', 'type' => Controls_Manager::SLIDER, 'size_units' => ['px'], 'range' => ['px' => ['min' => 120, 'max' => 800]], 'default' => ['unit' => 'px', 'size' => 300], 'description' => 'Used by the Fixed card width layout. Equal columns uses the native Slides on display control.', 'condition' => ['swn_peek_layout' => 'yes'], 'selectors' => ['{{WRAPPER}}' => '--swn-loop-fixed-width:{{SIZE}}{{UNIT}};']]);
            $widget->add_responsive_control('swn_peek_space', ['label' => 'Minimum next-card space', 'type' => Controls_Manager::SLIDER, 'size_units' => ['px'], 'range' => ['px' => ['min' => 0, 'max' => 150]], 'condition' => ['swn_peek_layout' => 'yes'], 'selectors' => ['{{WRAPPER}}' => '--swn-loop-peek:{{SIZE}}{{UNIT}};']]);
            $widget->end_controls_section();
        });
    }
}
