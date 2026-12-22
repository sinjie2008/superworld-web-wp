<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** Editable quality collections sharing their established card renderers. */
final class QualityCardsWidget extends \Elementor\Widget_Base
{
    use CollectionPresentation;
    private string $name;

    public static function definitions(): array
    {
        return [
            'swn-quality-steps' => ['Superworld Quality Steps', 'quality-qms-grid', 'quality-step-card', 5],
            'swn-reliability-standards' => ['Superworld Reliability Standards', 'grid grid-2 reliability-standard-grid', 'card reliability-standard-card', 2],
            'swn-compliance-cards' => ['Superworld Compliance Cards', 'quality-compliance-grid', 'quality-compliance-card', 3],
            'swn-certificate-vault' => ['Superworld Certificate Vault', 'quality-certificate-grid', 'quality-certificate-card', 3],
        ];
    }

    public function __construct($data = [], $args = null, string $name = '')
    {
        $this->name = $name ?: (string) ($data['widgetType'] ?? 'swn-quality-steps');
        parent::__construct($data, $args);
    }
    public function get_name(): string { return $this->name; }
    public function get_title(): string { return self::definitions()[$this->name][0]; }
    public function get_icon(): string { return 'eicon-posts-grid'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['superworld-native-collections']; }
    public function get_script_depends(): array { return $this->name === 'swn-certificate-vault' ? ['superworld-certificate-preview'] : []; }
    protected function is_dynamic_content(): bool { return true; }
    protected function preservesCollectionGrid(): bool { return true; }

    protected function register_controls(): void
    {
        $vault = $this->name === 'swn-certificate-vault';
        $step = $this->name === 'swn-quality-steps';
        $this->start_controls_section('content', ['label' => $vault ? 'Certificates' : 'Cards']);
        $rows = new \Elementor\Repeater();
        $rows->add_control('title', ['label' => 'Heading', 'type' => Controls_Manager::TEXT, 'default' => 'New item', 'label_block' => true]);
        if ($step) { $rows->add_control('number', ['label' => 'Number', 'type' => Controls_Manager::TEXT, 'description' => 'Leave blank to follow the item order.']); }
        if ($vault) {
            $rows->add_control('image', ['label' => 'Certificate cover', 'type' => Controls_Manager::MEDIA]);
            $rows->add_control('certificate_preview', ['label' => 'Certificate preview image', 'type' => Controls_Manager::MEDIA, 'description' => 'Use the approved certificate preview image. This opens in a popup; do not link the original PDF.']);
            $rows->add_control('alt', ['label' => 'Image description', 'type' => Controls_Manager::TEXT]);
            $rows->add_control('tag', ['label' => 'Category label', 'type' => Controls_Manager::TEXT, 'default' => 'Certification']);
            $rows->add_control('date', ['label' => 'Display date', 'type' => Controls_Manager::TEXT]);
        }
        $rows->add_control('description', ['label' => 'Description', 'type' => Controls_Manager::TEXTAREA]);
        if (!$step) {
            $rows->add_control('link', ['label' => 'Download link', 'type' => Controls_Manager::URL]);
            $rows->add_control('link_label', ['label' => 'Link label', 'type' => Controls_Manager::TEXT, 'default' => 'Download']);
            $rows->add_control('filename', ['label' => 'Download filename (optional)', 'type' => Controls_Manager::TEXT]);
        }
        $this->add_control('items', ['label' => $vault ? 'Certificates' : 'Cards', 'type' => Controls_Manager::REPEATER, 'fields' => $rows->get_controls(), 'default' => [], 'title_field' => '{{{ title }}}', 'prevent_empty' => false]);
        $this->end_controls_section();
        $this->collectionPresentation(self::definitions()[$this->name][3], false, $vault, true);
        if ($step) {
            $this->start_controls_section('number_style', ['label' => 'Numbers', 'tab' => Controls_Manager::TAB_STYLE]);
            $this->add_control('number_color', ['label' => 'Number color', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .quality-step-number' => 'color:{{VALUE}};']]);
            $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name' => 'number_typography', 'selector' => '{{WRAPPER}} .quality-step-number']);
            $this->end_controls_section();
        }
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $actions = ButtonControls::labels($this->get_name(), $s);
        $previewLabel = $actions['preview'] ?? 'View certificate';
        [, $grid, $card] = self::definitions()[$this->name];
        $vault = $this->name === 'swn-certificate-vault';
        $step = $this->name === 'swn-quality-steps';
        echo '<div class="swn-collection swn-quality-collection ' . esc_attr($grid) . '"' . ($vault ? ' data-certificate-grid="true"' : '') . '>';
        foreach (is_array($s['items'] ?? null) ? $s['items'] : [] as $index => $row) {
            if (!is_array($row)) { continue; }
            echo '<article class="swn-item ' . esc_attr($card) . ' elementor-repeater-item-' . esc_attr((string) ($row['_id'] ?? '')) . '"' . ($vault ? ' data-certificate-card="true"' : '') . '>';
            if ($step) { echo '<span class="quality-step-number">' . esc_html(trim((string) ($row['number'] ?? '')) ?: sprintf('%02d', $index + 1)) . '</span>'; }
            if ($vault) {
                echo '<div class="quality-certificate-visual swn-card-image">';
                if (!empty($row['image']['url'])) { echo '<img src="' . esc_url($row['image']['url']) . '" alt="' . esc_attr((string) ($row['alt'] ?? $row['title'] ?? '')) . '" loading="lazy">'; }
                echo '<span class="certification-tag">' . esc_html((string) ($row['tag'] ?? '')) . '</span></div><div class="quality-certificate-copy">';
            }
            echo '<h3 class="swn-item-title">' . esc_html((string) ($row['title'] ?? '')) . '</h3><p class="swn-item-description">' . wp_kses_post((string) ($row['description'] ?? '')) . '</p>';
            if ($vault) { echo '</div><div class="quality-certificate-footer">'; }
            $previewId = $vault ? absint($row['certificate_preview']['id'] ?? 0) : 0;
            $preview = $previewId && wp_attachment_is_image($previewId) ? wp_get_attachment_image_src($previewId, 'full') : false;
            if ($preview) {
                $title = trim((string) ($row['title'] ?? '')) ?: 'Certificate';
                $dialogTitle = wp_unique_id('swn-cert-title-');
                echo '<button type="button" class="swn-certificate-view" data-swn-cert-open aria-haspopup="dialog" aria-label="' . esc_attr($previewLabel . ': ' . $title) . '">' . esc_html($previewLabel) . ' <span aria-hidden="true">&#8250;</span></button>';
                echo '<dialog class="swn-cert-preview" aria-labelledby="' . esc_attr($dialogTitle) . '">';
                echo '<div class="swn-cert-preview__bar"><strong id="' . esc_attr($dialogTitle) . '">' . esc_html($title) . '</strong><form method="dialog"><button type="submit" aria-label="' . esc_attr($actions['close'] ?? 'Close certificate preview') . '" autofocus>&times;</button></form></div>';
                echo '<img class="swn-cert-preview__document" data-src="' . esc_url($preview[0]) . '" width="' . esc_attr((string) $preview[1]) . '" height="' . esc_attr((string) $preview[2]) . '" alt="' . esc_attr($title . ' certificate document preview') . '"></dialog>';
            } elseif (!$vault && !empty($row['link']['url'])) {
                $key = 'quality-link-' . $index;
                $this->add_link_attributes($key, $row['link']);
                if (!empty($row['filename'])) { $this->add_render_attribute($key, 'download', (string) $row['filename']); }
                echo '<a class="' . ($this->name === 'swn-reliability-standards' ? 'reliability-download link-arrow' : 'quality-download-link') . '" ' . $this->get_render_attribute_string($key) . '>' . esc_html((string) ($row['link_label'] ?? 'Download')) . '</a>';
            }
            if ($vault) { echo '<span>' . esc_html((string) ($row['date'] ?? '')) . '</span></div>'; }
            echo '</article>';
        }
        echo '</div>';
    }
}
