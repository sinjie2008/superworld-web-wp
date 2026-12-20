<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

final class SustainabilityCardsWidget extends \Elementor\Widget_Base
{
    use CollectionPresentation;

    private string $name;

    public function __construct($data = [], $args = null, string $name = '')
    {
        $this->name = $name ?: (string) ($data['widgetType'] ?? 'swn-esg-pillars');
        parent::__construct($data, $args);
    }

    public function get_name(): string { return $this->name; }
    public function get_title(): string { return $this->name === 'swn-esg-pillars' ? 'Superworld ESG Pillars' : 'Superworld Integrity Principles'; }
    public function get_icon(): string { return 'eicon-posts-grid'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['superworld-native-collections']; }
    protected function is_dynamic_content(): bool { return true; }
    protected function preservesCollectionGrid(): bool { return true; }

    protected function register_controls(): void
    {
        $pillars = $this->name === 'swn-esg-pillars';
        $label = $pillars ? 'Pillars' : 'Principles';
        $this->start_controls_section('content', ['label'=>$label]);
        $rows = new \Elementor\Repeater();
        $rows->add_control('title', [
            'label'=>$pillars ? 'Heading' : 'Principle',
            'type'=>$pillars ? Controls_Manager::TEXT : Controls_Manager::TEXTAREA,
            'default'=>$pillars ? 'New pillar' : 'New principle', 'label_block'=>true,
        ]);
        if ($pillars) {
            $rows->add_control('lead', ['label'=>'Short introduction','type'=>Controls_Manager::TEXT]);
            $rows->add_control('description', ['label'=>'Details','type'=>Controls_Manager::WYSIWYG]);
            $rows->add_control('tags', ['label'=>'Labels','type'=>Controls_Manager::TEXTAREA,'description'=>'Enter one label per line.']);
        } else {
            $rows->add_control('number', ['label'=>'Number','type'=>Controls_Manager::TEXT,'description'=>'Leave blank to follow the item order.']);
        }
        $this->add_control('items', ['label'=>$label,'type'=>Controls_Manager::REPEATER,'fields'=>$rows->get_controls(),'default'=>[],'title_field'=>'{{{ title }}}','prevent_empty'=>false]);
        $this->end_controls_section();
        $this->collectionPresentation($pillars ? 3 : 5, false, false, true);
        if (!$pillars) { $this->update_control('title_color', ['label'=>'Number color']); }
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $pillars = $this->name === 'swn-esg-pillars';
        $grid = $pillars ? 'esg-pillars-grid' : 'integrity-principles-grid';
        $card = $pillars ? 'esg-pillar-card' : 'integrity-principle-card';
        echo '<div class="swn-collection ' . $grid . '">';
        foreach (is_array($settings['items'] ?? null) ? $settings['items'] : [] as $index=>$row) {
            if (!is_array($row)) { continue; }
            echo '<article class="swn-item ' . $card . ' elementor-repeater-item-' . esc_attr((string) ($row['_id'] ?? '')) . '">';
            if ($pillars) { $this->renderPillar($row); }
            else {
                $number = trim((string) ($row['number'] ?? '')) ?: sprintf('%02d', $index + 1);
                echo '<strong class="swn-item-title">' . esc_html($number) . '</strong>';
                echo '<p class="swn-item-description">' . nl2br(esc_html((string) ($row['title'] ?? ''))) . '</p>';
            }
            echo '</article>';
        }
        echo '</div>';
    }

    private function renderPillar(array $row): void
    {
        echo '<h3 class="swn-item-title">' . esc_html((string) ($row['title'] ?? '')) . '</h3>';
        if (!empty($row['lead'])) { echo '<p class="esg-pillar-lead swn-item-description">' . esc_html($row['lead']) . '</p>'; }
        if (!empty($row['description'])) {
            $details = new \WP_HTML_Tag_Processor(wp_kses_post(wpautop($row['description'])));
            while ($details->next_tag('P')) { $details->add_class('swn-item-description'); }
            echo '<div class="esg-pillar-copy">' . $details->get_updated_html() . '</div>';
        }
        $labels = array_filter(array_map('trim', preg_split('/\R/u', (string) ($row['tags'] ?? '')) ?: []));
        if ($labels) {
            echo '<div class="esg-pillar-tags">';
            foreach ($labels as $label) { echo '<span>' . esc_html($label) . '</span>'; }
            echo '</div>';
        }
    }
}
