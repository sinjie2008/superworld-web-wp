<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** Responsive images in a focused, editable slideshow or carousel. */
final class ImageSlidesWidget extends \Elementor\Widget_Base
{
    public function get_name(): string { return 'swn-image-slides'; }
    public function get_title(): string { return 'Superworld Image Slides'; }
    public function get_icon(): string { return 'eicon-slider-push'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['superworld-native-collections']; }
    public function get_script_depends(): array { return ['superworld-elementor-native']; }
    protected function is_dynamic_content(): bool { return true; }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label' => 'Slides']);
        $this->add_control('transition', [
            'label' => 'Slide transition', 'type' => Controls_Manager::SELECT,
            'options' => ['fade'=>'Fade','slide'=>'Slide'], 'default' => 'fade',
        ]);
        $this->add_control('carousel_design', [
            'label' => 'Carousel design', 'type' => Controls_Manager::SELECT,
            'options' => ['plain'=>'Standard','esg'=>'ESG panels','environment'=>'Environmental images'],
            'default' => 'plain', 'condition' => ['transition'=>'slide'],
        ]);
        $rows = new \Elementor\Repeater();
        $rows->add_control('title', ['label' => 'Slide name', 'type' => Controls_Manager::TEXT, 'default' => 'New slide', 'label_block' => true]);
        $rows->add_control('image', ['label' => 'Image', 'type' => Controls_Manager::MEDIA]);
        $rows->add_control('image_tablet', ['label' => 'Tablet image (optional)', 'type' => Controls_Manager::MEDIA]);
        $rows->add_control('image_mobile', ['label' => 'Mobile image (optional)', 'type' => Controls_Manager::MEDIA]);
        $rows->add_control('alt', ['label' => 'Image description', 'type' => Controls_Manager::TEXT]);
        $rows->add_control('link', ['label' => 'Link (optional)', 'type' => Controls_Manager::URL]);
        $this->add_control('items', ['label' => 'Slides', 'type' => Controls_Manager::REPEATER, 'fields' => $rows->get_controls(), 'default' => [], 'title_field' => '{{{ title }}}', 'prevent_empty' => false]);
        $this->add_control('autoplay', ['label' => 'Autoplay', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes']);
        $this->add_control('delay', ['label' => 'Seconds between slides', 'type' => Controls_Manager::NUMBER, 'min' => 3, 'max' => 30, 'step' => 0.5, 'default' => 4.5, 'condition' => ['autoplay' => 'yes']]);
        $this->add_control('dots', ['label' => 'Show dots', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes', 'condition'=>['transition'=>'fade']]);
        $this->add_control('carousel_dots', [
            'label' => 'Navigation dots', 'type' => Controls_Manager::SELECT,
            'options' => ['original'=>'Original design','show'=>'Always show','hide'=>'Hide'],
            'default' => 'original', 'condition' => ['transition'=>'slide'],
        ]);
        $this->end_controls_section();
        $this->start_controls_section('presentation', ['label' => 'Image and navigation', 'tab' => Controls_Manager::TAB_STYLE]);
        $slideshow = '{{WRAPPER}} :is(.swn-brand-slides,.swn-image-carousel)';
        $this->add_responsive_control('ratio', ['label' => 'Image ratio', 'type' => Controls_Manager::SELECT, 'options' => ['original'=>'Original design','7 / 4'=>'Wide','4 / 3'=>'Landscape','1 / 1'=>'Square'], 'default' => '7 / 4', 'selectors_dictionary'=>['original'=>'revert-layer'], 'selectors' => [$slideshow => '--swn-brand-ratio:{{VALUE}};']]);
        $this->add_responsive_control('image_height', ['label' => 'Image height (optional)', 'type' => Controls_Manager::SLIDER, 'size_units' => ['px', 'vh'], 'range' => ['px' => ['min' => 80, 'max' => 900]], 'selectors' => [$slideshow => '--swn-brand-height:{{SIZE}}{{UNIT}};']]);
        $this->add_control('image_fit', ['label' => 'Image fit', 'type' => Controls_Manager::SELECT, 'options' => ['cover' => 'Cover', 'contain' => 'Contain'], 'default' => 'cover', 'selectors' => [$slideshow . ' img' => 'object-fit:{{VALUE}};']]);
        $this->add_group_control(\Elementor\Group_Control_Border::get_type(), ['name' => 'image_border', 'selector' => '{{WRAPPER}} :is(.swn-brand-slides .hero-brand-slide,.swn-image-carousel .swn-slide-visual)']);
        $this->add_control('accent', ['label' => 'Active dot color', 'type' => Controls_Manager::COLOR, 'selectors' => [$slideshow => '--swn-brand-accent:{{VALUE}};']]);
        $this->add_responsive_control('dot_gap', ['label' => 'Space between dots', 'type' => Controls_Manager::SLIDER, 'range' => ['px' => ['min' => 0, 'max' => 40]], 'selectors' => ['{{WRAPPER}} :is(.swn-brand-slides .hero-brand-dots,.swn-image-slide-dots)' => 'gap:{{SIZE}}{{UNIT}};']]);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $items = array_values(array_filter(is_array($s['items'] ?? null) ? $s['items'] : [], 'is_array'));
        if (($s['transition'] ?? 'fade') === 'slide') {
            $this->renderCarousel($s, $items);
            return;
        }
        echo '<div class="hero-brand swn-brand-slides" data-hero-slider-enhanced="true" data-swn-brand-slider="1" data-swn-brand-autoplay="' . (($s['autoplay'] ?? 'yes') === 'yes' ? '1' : '0') . '" data-swn-brand-delay="' . esc_attr((string) max(3, min(30, (float) ($s['delay'] ?? 4.5)))) . '" role="region" aria-roledescription="carousel" aria-label="Image slideshow">';
        echo '<div class="hero-brand-slides">';
        foreach ($items as $index => $row) {
            echo '<div class="hero-brand-slide' . ($index === 0 ? ' is-active' : '') . ' elementor-repeater-item-' . esc_attr((string) ($row['_id'] ?? '')) . '" aria-hidden="' . ($index === 0 ? 'false' : 'true') . '">';
            $this->renderPicture($row, $index);
            echo '</div>';
        }
        echo '</div>';
        if (($s['dots'] ?? 'yes') === 'yes' && count($items) > 1) {
            echo '<div class="hero-brand-dots">';
            foreach ($items as $index => $row) { echo '<button type="button" class="hero-brand-dot' . ($index === 0 ? ' is-active' : '') . '" data-swn-brand-dot="' . $index . '" aria-label="Show ' . esc_attr((string) ($row['title'] ?? ('slide ' . ($index + 1)))) . '" aria-pressed="' . ($index === 0 ? 'true' : 'false') . '"></button>'; }
            echo '</div>';
        }
        echo '</div>';
    }

    private function renderCarousel(array $settings, array $items): void
    {
        $design = $settings['carousel_design'] ?? 'plain';
        $classes = match ($design) {
            'esg' => 'esg-pillars-carousel',
            'environment' => 'swn-environment-slides',
            default => 'swn-plain-slides',
        };
        $dots = $settings['carousel_dots'] ?? 'original';
        $autoplay = ($settings['autoplay'] ?? 'yes') === 'yes' ? '1' : '0';
        $delay = max(3, min(30, (float) ($settings['delay'] ?? 4.5)));
        echo '<div class="swn-collection swn-image-carousel ' . esc_attr($classes) . '"';
        echo ' data-swn-collection-carousel="1" data-swn-image-dots="' . esc_attr($dots) . '"';
        echo ' data-swn-autoplay="' . $autoplay . '" data-swn-delay="' . esc_attr((string) $delay) . '"';
        echo ' role="region" aria-roledescription="carousel" aria-label="Image slides">';
        echo '<div class="swn-collection-window carousel-window" tabindex="0"><div class="swn-collection-track carousel-track">';
        foreach ($items as $index => $row) {
            $label = (string) ($row['alt'] ?? $row['title'] ?? 'Image slide');
            $visual = match ($design) {
                'esg' => 'esg-pillar-image',
                'environment' => 'ph map image-cover',
                default => 'image-cover',
            };
            echo '<div class="swn-item slide elementor-repeater-item-' . esc_attr((string) ($row['_id'] ?? '')) . '" role="group" aria-roledescription="slide" aria-label="' . esc_attr((string) ($row['title'] ?? '')) . '">';
            echo '<div class="swn-slide-visual ' . esc_attr($visual) . '"';
            if (empty($row['image']['url'])) { echo ' role="img" aria-label="' . esc_attr($label) . '"'; }
            echo '>';
            if (!empty($row['image']['url'])) { $this->renderPicture($row, $index); }
            echo '</div></div>';
        }
        echo '</div></div>';
        if ($dots !== 'hide' && count($items) > 1) { echo '<div class="swn-carousel-dots swn-image-slide-dots" data-swn-dots></div>'; }
        echo '<span class="sr-only" data-swn-status aria-live="polite"></span></div>';
    }

    private function renderPicture(array $row, int $index): void
    {
        $key = 'slide-' . $index;
        $linked = !empty($row['link']['url']);
        if ($linked) {
            $this->add_link_attributes($key, $row['link']);
            echo '<a ' . $this->get_render_attribute_string($key) . '>';
        }
        echo '<picture>';
        foreach (['image_mobile'=>560, 'image_tablet'=>1024] as $field => $width) {
            if (!empty($row[$field]['url'])) {
                echo '<source media="(max-width:' . $width . 'px)" srcset="' . esc_url($row[$field]['url']) . '">';
            }
        }
        if (!empty($row['image']['url'])) {
            echo '<img src="' . esc_url($row['image']['url']) . '" alt="' . esc_attr((string) ($row['alt'] ?? '')) . '">';
        }
        echo '</picture>';
        if ($linked) { echo '</a>'; }
    }
}
