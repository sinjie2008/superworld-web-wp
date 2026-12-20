<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** Focused item collections; surrounding page content stays in native elements. */
final class HomeCollectionWidget extends \Elementor\Widget_Base
{
    use CollectionPresentation;
    private string $collectionName;

    public function __construct($data = [], $args = null, string $name = '')
    {
        $this->collectionName = $name ?: (string) ($data['widgetType'] ?? 'swn-capability-cards');
        parent::__construct($data, $args);
    }
    public static function definitions(): array
    {
        return ['swn-home-slides' => 'Superworld Hero Slides', 'swn-company-facts' => 'Superworld Company Facts', 'swn-capability-cards' => 'Superworld Capability Cards', 'swn-certificates' => 'Superworld Certificate Cards'];
    }
    public function get_name(): string { return $this->collectionName; }
    public function get_title(): string { return self::definitions()[$this->collectionName]; }
    public function get_icon(): string { return 'eicon-posts-grid'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['superworld-native-collections']; }
    public function get_script_depends(): array { return ['superworld-elementor-native']; }
    protected function is_dynamic_content(): bool { return true; }

    protected function register_controls(): void
    {
        $slides = $this->collectionName === 'swn-home-slides';
        $certificates = $this->collectionName === 'swn-certificates';
        $facts = $this->collectionName === 'swn-company-facts';
        $this->start_controls_section('content', ['label' => $slides ? 'Slides' : 'Items']);
        $items = new \Elementor\Repeater();
        $items->add_control('title', ['label' => $slides ? 'Slide name' : ($facts ? 'Main value' : 'Title'), 'type' => Controls_Manager::TEXT, 'default' => $slides ? 'New slide' : 'New item', 'label_block' => true]);
        if (!$slides) { $items->add_control('description', ['label' => 'Description', 'type' => Controls_Manager::TEXTAREA]); }
        if ($facts) { $items->add_control('detail', ['label' => 'Supporting detail', 'type' => Controls_Manager::TEXT]); }
        if ($slides || $certificates) {
            $items->add_control('image', ['label' => 'Image', 'type' => Controls_Manager::MEDIA]);
            $items->add_control('alt', ['label' => 'Image description', 'type' => Controls_Manager::TEXT]);
        }
        if ($slides) {
            $items->add_control('image_tablet', ['label' => 'Tablet image (optional)', 'type' => Controls_Manager::MEDIA]);
            $items->add_control('image_mobile', ['label' => 'Mobile image (optional)', 'type' => Controls_Manager::MEDIA]);
        }
        if ($certificates) {
            $items->add_control('badge', ['label' => 'Badge', 'type' => Controls_Manager::TEXT, 'default' => 'Certification']);
            $items->add_control('date_label', ['label' => 'Date shown', 'type' => Controls_Manager::TEXT]);
            $items->add_control('link_label', ['label' => 'Link label', 'type' => Controls_Manager::TEXT, 'default' => 'View More']);
        }
        if (!$facts) { $items->add_control('link', ['label' => $certificates ? 'Details or certificate file' : 'Link (optional)', 'type' => Controls_Manager::URL]); }
        if (!$facts && !$slides && !$certificates) { $items->add_control('link_label', ['label' => 'Link label', 'type' => Controls_Manager::TEXT, 'default' => 'View More']); }
        $this->add_control('items', ['label' => $slides ? 'Slides' : 'Items', 'type' => Controls_Manager::REPEATER, 'fields' => $items->get_controls(), 'default' => [], 'title_field' => '{{{ title }}}', 'prevent_empty' => false]);
        $this->end_controls_section();
        $this->collectionPresentation($slides ? 1 : ($facts ? 5 : ($certificates ? 4 : 2)), $slides || $certificates, $slides || $certificates, !$slides);
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $variant = match ($this->collectionName) { 'swn-home-slides' => 'hero', 'swn-company-facts' => 'facts', 'swn-certificates' => 'certificates', default => 'capabilities' };
        $carousel = in_array($variant, ['hero', 'certificates'], true);
        $this->collectionOpen($s, $variant, $carousel);
        foreach (is_array($s['items'] ?? null) ? $s['items'] : [] as $row) {
            if (!is_array($row)) { continue; }
            $title = (string) ($row['title'] ?? '');
            $itemClass = match ($variant) { 'facts' => 'achievement swn-fact', 'capabilities' => 'company-value swn-capability', 'certificates' => 'certification-card', default => 'swn-hero-slide' };
            echo '<article class="swn-item elementor-repeater-item-' . esc_attr((string) ($row['_id'] ?? '')) . ' ' . esc_attr($itemClass) . '" data-swn-item-label="' . esc_attr($title) . '">';
            $url = (string) ($row['link']['url'] ?? '');
            if ($variant === 'hero' && $url !== '') { $this->add_link_attributes('item-' . ($row['_id'] ?? ''), $row['link']); echo '<a ' . $this->get_render_attribute_string('item-' . ($row['_id'] ?? '')) . ' aria-label="' . esc_attr($title) . '">'; }
            if (in_array($variant, ['hero', 'certificates'], true)) {
                $image = (string) ($row['image']['url'] ?? '');
                echo '<div class="' . ($variant === 'certificates' ? 'certification-visual' : 'swn-slide-visual') . '">';
                if ($image !== '') {
                    echo '<picture>';
                    foreach (['image_mobile' => 560, 'image_tablet' => 820] as $key => $width) {
                        if ($variant === 'hero' && !empty($row[$key]['url'])) { echo '<source media="(max-width:' . $width . 'px)" srcset="' . esc_url($row[$key]['url']) . '">'; }
                    }
                    echo '<img src="' . esc_url($image) . '" alt="' . esc_attr((string) ($row['alt'] ?? '')) . '"' . ($variant === 'hero' ? '' : ' loading="lazy"') . '></picture>';
                }
                if ($variant === 'certificates' && !empty($row['badge'])) { echo '<span class="certification-tag">' . esc_html($row['badge']) . '</span>'; }
                echo '</div>';
            }
            if ($variant === 'hero' && $url !== '') { echo '</a>'; }
            if ($variant !== 'hero') {
                if ($variant === 'certificates') { echo '<div class="certification-content swn-item-copy">'; }
                $tag = $variant === 'facts' ? 'strong' : 'h3';
                echo '<' . $tag . ' class="swn-item-title">' . esc_html($title) . '</' . $tag . '><p class="swn-item-description">' . nl2br(esc_html((string) ($row['description'] ?? '')));
                if ($variant === 'facts' && !empty($row['detail'])) { echo '<br><small class="swn-item-detail">' . esc_html($row['detail']) . '</small>'; }
                echo '</p>';
                if ($variant === 'capabilities' && $url !== '') { $this->add_link_attributes('capability-' . ($row['_id'] ?? ''), $row['link']); echo '<a class="link-arrow" ' . $this->get_render_attribute_string('capability-' . ($row['_id'] ?? '')) . '>' . esc_html((string) ($row['link_label'] ?? 'View More')) . '<span class="sr-only">: ' . esc_html($title) . '</span></a>'; }
                if ($variant === 'certificates') {
                    echo '<div class="certification-footer">';
                    if ($url !== '') { $this->add_link_attributes('certificate-' . ($row['_id'] ?? ''), $row['link']); echo '<a class="certification-download" ' . $this->get_render_attribute_string('certificate-' . ($row['_id'] ?? '')) . '>' . esc_html((string) ($row['link_label'] ?? 'View More')) . '<span class="sr-only">: ' . esc_html($title) . '</span></a>'; }
                    echo '<span class="swn-item-detail">' . esc_html((string) ($row['date_label'] ?? '')) . '</span></div></div>';
                }
            }
            echo '</article>';
        }
        $this->collectionClose($s, $carousel);
    }
}
