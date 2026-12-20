<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** One editable list for a focused group of text cards or statistics. */
final class TextCardsWidget extends \Elementor\Widget_Base
{
    use CollectionPresentation;

    public function get_name(): string { return 'swn-text-cards'; }
    public function get_title(): string { return 'Superworld Text Cards and Statistics'; }
    public function get_icon(): string { return 'eicon-posts-grid'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['superworld-native-collections']; }
    protected function is_dynamic_content(): bool { return true; }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label' => 'Cards']);
        $this->add_control('card_type', ['label' => 'Card type', 'type' => Controls_Manager::SELECT, 'default' => 'cards', 'options' => ['cards' => 'Text cards', 'stats' => 'Statistics', 'design' => 'Numbered cards']]);
        $this->add_control('layout_classes', ['type' => Controls_Manager::HIDDEN, 'default' => '']);
        $this->add_control('label_tag', ['type' => Controls_Manager::HIDDEN, 'default' => 'span']);
        $this->add_control('detail_tag', ['type' => Controls_Manager::HIDDEN, 'default' => 'small']);
        $rows = new \Elementor\Repeater();
        $rows->add_control('title', ['label' => 'Heading or value', 'type' => Controls_Manager::TEXT, 'default' => 'New card', 'label_block' => true]);
        $rows->add_control('number', ['label' => 'Number (numbered cards)', 'type' => Controls_Manager::TEXT, 'description' => 'Leave blank to follow the item order.']);
        $rows->add_control('label', ['label' => 'Label (optional)', 'type' => Controls_Manager::TEXT]);
        $rows->add_control('description', ['label' => 'Text or supporting detail', 'type' => Controls_Manager::WYSIWYG, 'default' => '']);
        $rows->add_control('link', ['label' => 'Link (optional)', 'type' => Controls_Manager::URL]);
        $rows->add_control('link_label', ['label' => 'Link label', 'type' => Controls_Manager::TEXT, 'default' => 'View More']);
        $this->add_control('items', ['label' => 'Cards', 'type' => Controls_Manager::REPEATER, 'fields' => $rows->get_controls(), 'default' => [], 'title_field' => '{{{ title }}}', 'prevent_empty' => false]);
        $this->end_controls_section();
        $this->collectionPresentation(3, false, false, true);
        $this->start_controls_section('number_style', ['label' => 'Numbers', 'tab' => Controls_Manager::TAB_STYLE, 'condition' => ['card_type' => 'design']]);
        $this->add_control('number_color', ['label' => 'Number color', 'type' => Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .design-card-number' => 'color:{{VALUE}};']]);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name' => 'number_typography', 'label' => 'Number typography', 'selector' => '{{WRAPPER}} .design-card-number']);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $stats = ($s['card_type'] ?? 'cards') === 'stats';
        $design = ($s['card_type'] ?? 'cards') === 'design';
        $layout = trim((string) ($s['layout_classes'] ?? '')) ?: ($stats ? 'stat-grid' : 'grid grid-3');
        $classes = implode(' ', array_filter(array_map('sanitize_html_class', preg_split('/\s+/', $layout) ?: [])));
        echo '<div class="swn-collection swn-text-collection swn-text-collection--' . ($stats ? 'stats' : ($design ? 'design' : 'cards')) . ' ' . esc_attr($classes) . '">';
        foreach (is_array($s['items'] ?? null) ? $s['items'] : [] as $index => $row) {
            if (!is_array($row)) { continue; }
            echo '<article class="swn-item ' . ($stats ? 'stat' : ($design ? 'design-card' : 'card')) . ' elementor-repeater-item-' . esc_attr((string) ($row['_id'] ?? '')) . '">';
            if ($design) { echo '<p class="design-card-number">' . esc_html(trim((string) ($row['number'] ?? '')) ?: sprintf('%02d', $index + 1)) . '</p>'; }
            $tag = $stats ? 'strong' : 'h3';
            echo '<' . $tag . ' class="swn-item-title">' . esc_html((string) ($row['title'] ?? '')) . '</' . $tag . '>';
            if (trim((string) ($row['label'] ?? '')) !== '') { $labelTag = $stats && ($s['label_tag'] ?? '') === 'b' ? 'b' : 'span'; echo '<' . $labelTag . ' class="swn-item-label swn-item-description">' . esc_html($row['label']) . '</' . $labelTag . '>'; }
            $description = (string) ($row['description'] ?? '');
            if ($description !== '') {
                if ($stats) {
                    $detailTag = ($s['detail_tag'] ?? '') === 'span' ? 'span' : 'small';
                    echo '<' . $detailTag . ' class="swn-item-detail">' . nl2br(esc_html(wp_strip_all_tags($description))) . '</' . $detailTag . '>';
                }
                else {
                    $html = new \WP_HTML_Tag_Processor(wp_kses_post(wpautop($description)));
                    while ($html->next_tag()) { if (in_array($html->get_tag(), ['P', 'UL', 'OL', 'BLOCKQUOTE'], true)) { $html->add_class('swn-item-description'); } }
                    echo $html->get_updated_html();
                }
            }
            if (!empty($row['link']['url'])) {
                $key = 'card-' . ($row['_id'] ?? '');
                $this->add_link_attributes($key, $row['link']);
                echo '<a class="link-arrow" ' . $this->get_render_attribute_string($key) . '>' . esc_html((string) ($row['link_label'] ?? 'View More')) . '</a>';
            }
            echo '</article>';
        }
        echo '</div>';
    }
}
