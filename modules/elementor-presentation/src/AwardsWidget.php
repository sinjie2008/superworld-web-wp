<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

final class AwardsWidget extends \Elementor\Widget_Base
{
    use CollectionPresentation;
    private string $name;
    public function __construct($data = [], $args = null, string $name = '') { $this->name = $name ?: (string) ($data['widgetType'] ?? 'swn-award-cards'); parent::__construct($data, $args); }
    public function get_name(): string { return $this->name; }
    public function get_title(): string { return $this->name === 'swn-award-list' ? 'Superworld Award List' : 'Superworld Award Cards'; }
    public function get_icon(): string { return 'eicon-posts-grid'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['superworld-native-collections']; }
    protected function is_dynamic_content(): bool { return true; }
    protected function preservesCollectionGrid(): bool { return $this->name !== 'swn-award-list'; }

    protected function register_controls(): void
    {
        $list = $this->name === 'swn-award-list';
        $this->start_controls_section('content', ['label'=>'Awards']);
        $this->add_control('heading', ['label'=>'Optional list heading','type'=>Controls_Manager::TEXT,'default'=>'']);
        $rows = new \Elementor\Repeater();
        if (!$list) { $rows->add_control('kind', ['label'=>'Card type','type'=>Controls_Manager::SELECT,'default'=>'rank','options'=>['rank'=>'Year and rank','featured'=>'Featured award','text'=>'Text card']]); }
        $rows->add_control('title', ['label'=>'Award name or caption','type'=>Controls_Manager::TEXTAREA,'default'=>'New award']);
        $rows->add_control('year', ['label'=>'Year','type'=>Controls_Manager::TEXT]);
        $rows->add_control('description', ['label'=>'Supporting text','type'=>Controls_Manager::WYSIWYG]);
        if (!$list) {
            $rows->add_control('rank', ['label'=>'Rank','type'=>Controls_Manager::TEXT,'condition'=>['kind'=>'rank']]);
            $rows->add_control('image', ['label'=>'Image','type'=>Controls_Manager::MEDIA,'condition'=>['kind'=>'featured']]);
            $rows->add_control('alt', ['label'=>'Image description','type'=>Controls_Manager::TEXT,'condition'=>['kind'=>'featured']]);
            $rows->add_control('placeholder_label', ['label'=>'Empty-image label','type'=>Controls_Manager::TEXT,'default'=>'Image Placeholder','condition'=>['kind'=>'featured']]);
            $rows->add_control('placeholder_size', ['label'=>'Empty-image dimensions','type'=>Controls_Manager::TEXT,'default'=>'320 × 400 px','condition'=>['kind'=>'featured']]);
        }
        $this->add_control('items', ['label'=>'Awards','type'=>Controls_Manager::REPEATER,'fields'=>$rows->get_controls(),'default'=>[],'title_field'=>'{{{ year }}} — {{{ title }}}','prevent_empty'=>false]);
        $this->end_controls_section();
        $this->collectionPresentation(4, false, !$list, true, true, !$list);
        if (!$list) {
            $this->start_controls_section('rank_style', ['label'=>'Rank numbers','tab'=>Controls_Manager::TAB_STYLE]);
            $this->add_responsive_control('rank_size', ['label'=>'Rank size','type'=>Controls_Manager::SLIDER,'range'=>['px'=>['min'=>20,'max'=>140]],'selectors'=>['{{WRAPPER}} .swn-award-rank'=>'font-size:{{SIZE}}{{UNIT}};']]);
            $this->add_control('rank_color', ['label'=>'Rank color','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .swn-award-rank'=>'color:{{VALUE}};']]);
            $this->end_controls_section();
        }
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $list = $this->name === 'swn-award-list';
        echo '<div class="swn-collection ' . ($list?'swn-awards-list achievement-list':'swn-awards-collection award-grid enterprise-awards-grid') . '">';
        if (!empty($s['heading'])) { echo '<h2>' . esc_html($s['heading']) . '</h2>'; }
        foreach (is_array($s['items']??null)?$s['items']:[] as $row) {
            if (!is_array($row)) { continue; }
            $kind = $list?'list':(string)($row['kind']??'rank');
            echo '<article class="swn-item swn-item-copy ' . ($list?'achievement-list-item':'award-card'.($kind==='featured'?' featured':'')) . ' elementor-repeater-item-' . esc_attr((string)($row['_id']??'')) . '">';
            if ($kind==='featured') {
                echo '<div class="award-featured-image swn-card-image"' . (empty($row['image']['url'])?' role="img" aria-label="'.esc_attr((string)($row['alt']??'Award image placeholder')).'"':'') . '>';
                if (!empty($row['image']['url'])) { echo '<img src="' . esc_url($row['image']['url']) . '" alt="' . esc_attr((string)($row['alt']??'')) . '" loading="lazy">'; }
                else { echo '<span>' . esc_html((string)($row['placeholder_label']??'Image Placeholder')) . '</span><strong>' . esc_html((string)($row['placeholder_size']??'320 × 400 px')) . '</strong>'; }
                echo '</div><div class="award-featured-copy">';
            }
            if (!empty($row['year'])) { echo '<span>' . esc_html($row['year']) . '</span>'; }
            if ($kind==='rank') { echo '<div class="display swn-award-rank">' . esc_html((string)($row['rank']??'')) . '</div><p class="swn-item-title">' . esc_html((string)($row['title']??'')) . '</p>'; }
            else { $lines=preg_split('/\R/u',(string)($row['title']??''))?:[]; echo '<h3 class="swn-item-title">' . implode('<br>',array_map(static fn($line)=>'<span>'.esc_html($line).'</span>',$lines)) . '</h3>'; }
            if (!empty($row['description'])) {
                $html = new \WP_HTML_Tag_Processor(wp_kses_post(wpautop($row['description'])));
                while ($html->next_tag()) { if ($html->get_tag()==='P') { $html->add_class('swn-item-description'); } }
                echo $html->get_updated_html();
            }
            if ($kind==='featured') { echo '</div>'; }
            echo '</article>';
        }
        echo '</div>';
    }
}
