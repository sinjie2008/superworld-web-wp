<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** One location directory can also supply the Support contact carousel. */
final class LocationCardsWidget extends \Elementor\Widget_Base
{
    public function get_name(): string { return 'swn-location-cards'; }
    public function get_title(): string { return 'Superworld Location Cards'; }
    public function get_icon(): string { return 'eicon-map-pin'; }
    public function get_categories(): array { return ['superworld-native']; }
    protected function is_dynamic_content(): bool { return true; }

    public static function sharedLists(): array
    {
        $lists = [];
        $scan = static function (array $nodes, int $postId, string $title) use (&$scan, &$lists): void {
            foreach ($nodes as $node) {
                if (($node['widgetType'] ?? '') === 'swn-location-cards' && ($node['settings']['source_mode'] ?? 'manual') === 'manual') {
                    $lists[$postId . ':' . $node['id']] = $title . ' — ' . ($node['editor_settings']['title'] ?? 'Locations');
                }
                $scan($node['elements'] ?? [], $postId, $title);
            }
        };
        $ownerKey = get_option('swn_native_active', false) ? '_swn_native_live' : '_swn_source_document';
        foreach (get_posts(['post_type'=>'page','post_status'=>['draft','publish'],'posts_per_page'=>-1,'meta_key'=>$ownerKey,'meta_compare'=>'EXISTS']) as $post) {
            $scan(json_decode((string) get_post_meta($post->ID, '_elementor_data', true), true) ?: [], $post->ID, $post->post_title);
        }
        return $lists;
    }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label'=>'Locations']);
        $this->add_control('source_mode', ['label'=>'Content source','type'=>Controls_Manager::SELECT,'default'=>'manual','options'=>['manual'=>'Edit this list','shared'=>'Use a shared location list']]);
        $lists = self::sharedLists();
        $this->add_control('source_list', ['label'=>'Shared list','type'=>Controls_Manager::SELECT,'options'=>$lists,'condition'=>['source_mode'=>'shared']]);
        $links = [];
        foreach ($lists as $key=>$title) { [$postId] = explode(':', $key); $links[(int) $postId] = '<a href="' . esc_url(admin_url('post.php?post=' . (int) $postId . '&action=elementor')) . '" target="_blank" rel="noopener">' . esc_html(get_the_title((int) $postId)) . '</a>'; }
        $this->add_control('edit_source', ['type'=>Controls_Manager::RAW_HTML,'raw'=>'Edit shared location details in ' . implode(', ', $links) . '.','condition'=>['source_mode'=>'shared']]);
        $rows = new \Elementor\Repeater();
        $rows->add_control('title', ['label'=>'Location name','type'=>Controls_Manager::TEXT,'default'=>'New location','label_block'=>true]);
        $rows->add_control('address', ['label'=>'Company and address','type'=>Controls_Manager::WYSIWYG]);
        foreach (['email'=>'Email','phone'=>'Telephone','fax'=>'Fax'] as $key=>$label) { $rows->add_control($key, ['label'=>$label,'type'=>Controls_Manager::TEXT]); }
        $rows->add_control('website', ['label'=>'Website (optional)','type'=>Controls_Manager::URL]);
        $rows->add_control('website_label', ['label'=>'Website label','type'=>Controls_Manager::TEXT]);
        $rows->add_control('directions', ['label'=>'Directions link (optional)','type'=>Controls_Manager::URL]);
        $rows->add_control('appointment', ['label'=>'Appointment link (optional)','type'=>Controls_Manager::URL]);
        $this->add_control('items', ['label'=>'Locations','type'=>Controls_Manager::REPEATER,'fields'=>$rows->get_controls(),'default'=>[],'title_field'=>'{{{ title }}}','prevent_empty'=>false,'condition'=>['source_mode'=>'manual']]);
        $this->add_control('category', ['label'=>'Directory category','type'=>Controls_Manager::SELECT,'options'=>['office'=>'Office','agent'=>'Agent','distributor'=>'Distributor'],'default'=>'office']);
        $this->add_control('presentation', ['label'=>'Presentation','type'=>Controls_Manager::SELECT,'default'=>'directory','options'=>['directory'=>'Directory grid','support'=>'Scrolling contact cards']]);
        $this->add_control('show_fax_label', ['label'=>'Show Fax label','type'=>Controls_Manager::SWITCHER,'default'=>'yes']);
        $this->add_control('show_actions', ['label'=>'Show directions and appointment links','type'=>Controls_Manager::SWITCHER,'default'=>'']);
        $this->add_control('list_id', ['type'=>Controls_Manager::HIDDEN,'default'=>'']);
        $this->end_controls_section();
        $this->start_controls_section('presentation_style', ['label'=>'Cards and layout','tab'=>Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('columns', ['label'=>'Directory columns','type'=>Controls_Manager::NUMBER,'min'=>1,'max'=>6,'selectors'=>['{{WRAPPER}} .location-grid'=>'grid-template-columns:repeat({{VALUE}},minmax(0,1fr));'],'condition'=>['presentation'=>'directory']]);
        $this->add_responsive_control('card_width', ['label'=>'Scrolling card width','type'=>Controls_Manager::SLIDER,'range'=>['px'=>['min'=>150,'max'=>800]],'selectors'=>['{{WRAPPER}} .support-location-card'=>'flex-basis:min({{SIZE}}{{UNIT}},100%);'],'condition'=>['presentation'=>'support']]);
        $this->add_responsive_control('gap', ['label'=>'Space between cards','type'=>Controls_Manager::SLIDER,'range'=>['px'=>['min'=>0,'max'=>100]],'selectors'=>['{{WRAPPER}} .swn-location-list'=>'gap:{{SIZE}}{{UNIT}};--support-location-gap:{{SIZE}}{{UNIT}};']]);
        $this->add_responsive_control('padding', ['label'=>'Card padding','type'=>Controls_Manager::DIMENSIONS,'selectors'=>['{{WRAPPER}} .swn-location-card'=>'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        foreach (['title_color'=>['Heading color','h3'],'text_color'=>['Contact text color','p'],'link_color'=>['Link color','a'],'background'=>['Card background','']] as $key=>[$label,$selector]) { $this->add_control($key,['label'=>$label,'type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .swn-location-card'.($selector?' '.$selector:'')=>($key==='background'?'background-color':'color').':{{VALUE}};']]); }
        $this->add_group_control(\Elementor\Group_Control_Border::get_type(), ['name'=>'border','selector'=>'{{WRAPPER}} .swn-location-card']);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name'=>'heading_typography','label'=>'Heading typography','selector'=>'{{WRAPPER}} .swn-location-card h3']);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name'=>'text_typography','label'=>'Contact typography','selector'=>'{{WRAPPER}} .swn-location-card p']);
        $this->end_controls_section();
    }

    private function items(array $settings): array
    {
        if (($settings['source_mode'] ?? 'manual') === 'manual') { return is_array($settings['items'] ?? null) ? $settings['items'] : []; }
        if (!preg_match('/^(\d+):([a-zA-Z0-9]+)$/', (string) ($settings['source_list'] ?? ''), $match)) { return []; }
        $id = (int) $match[1];
        if ((!DocumentView::isLive($id) && !get_post_meta($id, '_swn_source_document', true))
            || !in_array(get_post_status($id), ['draft','publish'], true)) { return []; }
        $find = static function (array $nodes) use (&$find, $match): array {
            foreach ($nodes as $node) {
                if ($node['id'] === $match[2] && ($node['widgetType'] ?? '') === 'swn-location-cards' && ($node['settings']['source_mode'] ?? 'manual') === 'manual') { return $node['settings']['items'] ?? []; }
                $found = $find($node['elements'] ?? []); if ($found) { return $found; }
            }
            return [];
        };
        return $find(json_decode((string) get_post_meta($id, '_elementor_data', true), true) ?: []);
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $actionLabels = ButtonControls::labels($this->get_name(), $s);
        $support = ($s['presentation'] ?? 'directory') === 'support';
        echo '<div class="swn-location-list ' . ($support?'support-location-grid':'location-grid') . '"';
        if (!empty($s['list_id'])) { echo ' id="' . esc_attr($s['list_id']) . '"'; }
        if ($support) { echo ' data-support-location-grid="true" tabindex="0" aria-label="Superworld Electronics locations slider"'; }
        echo '>';
        foreach ($this->items($s) as $index=>$row) {
            if (!is_array($row)) { continue; }
            echo '<article class="swn-location-card ' . ($support?'support-location-card':'location-card') . ' elementor-repeater-item-' . esc_attr((string)($row['_id']??'')) . '" data-location-type="' . esc_attr((string)($s['category']??'office')) . '"' . ($support?' data-support-location-card="true"':'') . '><h3>' . esc_html((string)($row['title']??'')) . '</h3>';
            echo wp_kses_post(wpautop((string)($row['address']??'')));
            if (!empty($row['email'])) { echo '<p><a href="' . esc_url('mailto:' . $row['email']) . '">' . esc_html($row['email']) . '</a></p>'; }
            if (!empty($row['phone'])) { echo '<p>' . esc_html($row['phone']) . '</p>'; }
            if (!empty($row['fax'])) { echo '<p>' . (($s['show_fax_label']??'yes')==='yes'?'Fax: ':'') . esc_html($row['fax']) . '</p>'; }
            if (!empty($row['website']['url'])) {
                $key = 'website-' . $index;
                $this->add_link_attributes($key, $row['website']);
                echo '<p><a ' . $this->get_render_attribute_string($key) . '>' . esc_html((string) ($row['website_label'] ?? $row['website']['url'])) . '</a></p>';
            }
            if (($s['show_actions']??'')==='yes') {
                foreach (['directions'=>'Get Directions','appointment'=>'Book an Appointment'] as $key=>$label) {
                    if (empty($row[$key]['url'])) { continue; }
                    $attribute = $key . '-' . $index;
                    $this->add_link_attributes($attribute, $row[$key]);
                    echo '<p><a ' . $this->get_render_attribute_string($attribute) . '>' . esc_html($actionLabels[$key] ?? $label) . '</a></p>';
                }
            }
            echo '</article>';
        }
        echo '</div>';
    }
}
