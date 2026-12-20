<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** Focused image-card lists; the shared renderer owns one card design. */
final class MediaCardsWidget extends \Elementor\Widget_Base
{
    use CollectionPresentation;
    private string $kind;

    public function __construct($data = [], $args = null, string $kind = '')
    {
        $this->kind = $kind ?: (($data['widgetType'] ?? '') === 'swn-system-flow' ? 'flow' : 'media');
        parent::__construct($data, $args);
    }

    public function get_name(): string { return $this->kind === 'flow' ? 'swn-system-flow' : 'swn-media-cards'; }
    public function get_title(): string { return $this->kind === 'flow' ? 'Superworld System Flow' : 'Superworld Image Cards'; }
    public function get_icon(): string { return 'eicon-posts-grid'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['superworld-native-collections']; }
    protected function is_dynamic_content(): bool { return true; }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label' => $this->kind === 'flow' ? 'System stages' : 'Cards']);
        $rows = new \Elementor\Repeater();
        $rows->add_control('title', ['label' => 'Heading', 'type' => Controls_Manager::TEXT, 'default' => 'New item', 'label_block' => true]);
        $rows->add_control('image', ['label' => 'Image', 'type' => Controls_Manager::MEDIA]);
        $rows->add_control('alt', ['label' => 'Image description', 'type' => Controls_Manager::TEXT]);
        $rows->add_control('description', ['label' => 'Text', 'type' => Controls_Manager::WYSIWYG, 'default' => '']);
        $rows->add_control('link', ['label' => 'Link (optional)', 'type' => Controls_Manager::URL]);
        $rows->add_control('link_label', ['label' => 'Link label', 'type' => Controls_Manager::TEXT, 'default' => 'View More']);
        $this->add_control('items', ['label' => $this->kind === 'flow' ? 'Stages' : 'Cards', 'type' => Controls_Manager::REPEATER, 'fields' => $rows->get_controls(), 'default' => [], 'title_field' => '{{{ title }}}', 'prevent_empty' => false]);
        $this->end_controls_section();
        $this->collectionPresentation(4, false, true, true, true, $this->kind !== 'flow');
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $flow = $this->kind === 'flow';
        $items = array_values(array_filter(is_array($s['items'] ?? null) ? $s['items'] : [], 'is_array'));
        echo '<div class="swn-collection ' . ($flow ? 'swn-flow-collection flow' : 'swn-media-grid grid grid-4') . '">';
        foreach ($items as $index => $row) {
            echo '<article class="swn-item ' . ($flow ? 'flow-card' : 'media-card') . ' elementor-repeater-item-' . esc_attr((string) ($row['_id'] ?? '')) . '">';
            $url = (string) ($row['image']['url'] ?? '');
            if ($url !== '') { echo '<div class="ph image-cover swn-card-image"><img src="' . esc_url($url) . '" alt="' . esc_attr((string) ($row['alt'] ?? $row['title'] ?? '')) . '" loading="lazy"></div>'; }
            echo '<div class="' . ($flow ? 'flow-card-copy' : 'media-card-body') . ' swn-item-copy"><h3 class="swn-item-title">' . esc_html((string) ($row['title'] ?? '')) . '</h3>';
            if (trim((string) ($row['description'] ?? '')) !== '') { echo '<div class="swn-item-description">' . wp_kses_post(wpautop((string) $row['description'])) . '</div>'; }
            if (!empty($row['link']['url'])) {
                $key = 'item-' . $index;
                $this->add_link_attributes($key, $row['link']);
                echo '<div class="media-card-footer"><a class="link-arrow" ' . $this->get_render_attribute_string($key) . '>' . esc_html((string) ($row['link_label'] ?? 'View More')) . '</a></div>';
            }
            echo '</div></article>';
            if ($flow && $index < count($items) - 1) { echo '<span class="flow-arrow" aria-hidden="true"></span>'; }
        }
        echo '</div>';
    }
}
