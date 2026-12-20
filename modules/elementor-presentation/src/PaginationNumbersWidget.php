<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;
use Elementor\Modules\AtomicWidgets\Elements\Base\Render_Context;

/** Numbered controls for the installed native loop's public pagination context. */
final class PaginationNumbersWidget extends \Elementor\Widget_Base
{
    public function get_name(): string { return 'swc-v4-pagination-numbers'; }
    public function get_title(): string { return 'Superworld Pagination Numbers'; }
    public function get_icon(): string { return 'eicon-post-navigation'; }
    public function get_categories(): array { return ['superworld-native']; }
    protected function is_dynamic_content(): bool { return true; }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label'=>'Pagination']);
        $this->add_control('page_label', ['label'=>'Page label','type'=>Controls_Manager::TEXT,'default'=>'Page']);
        $this->add_control('window', ['label'=>'Maximum page buttons','type'=>Controls_Manager::NUMBER,'default'=>5,'min'=>1,'max'=>9]);
        $this->end_controls_section();
        $this->start_controls_section('style', ['label'=>'Buttons','tab'=>Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('gap', ['label'=>'Gap','type'=>Controls_Manager::SLIDER,'selectors'=>['{{WRAPPER}} .swn-page-numbers'=>'gap:{{SIZE}}{{UNIT}};']]);
        foreach(['color'=>'Text','border_color'=>'Border']as$key=>$label){
            $property=$key==='color'?'color':'border-color';
            $this->add_control($key,['label'=>$label,'type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .swn-page-numbers a'=>$property.':{{VALUE}};']]);
        }
        $this->add_control('active_background',['label'=>'Current page background','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .swn-page-numbers a[aria-current="page"]'=>'--swn-pagination-active-background:{{VALUE}};background:{{VALUE}};']]);
        $this->add_responsive_control('padding',['label'=>'Button padding','type'=>Controls_Manager::DIMENSIONS,'selectors'=>['{{WRAPPER}} .swn-page-numbers a'=>'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(),['name'=>'typography','selector'=>'{{WRAPPER}} .swn-page-numbers a']);
        $this->end_controls_section();
    }

    /**
     * The legacy widget is rendered separately in the Atomic editor, so the
     * parent collection's render context is absent during the authorized AJAX
     * preview. Reuse the saved native loop query; never invent a page count.
     */
    private function editorPaginationContext(): array
    {
        $elementor = \Elementor\Plugin::$instance;
        if (!$elementor->editor->is_edit_mode()) { return []; }
        $document = $elementor->documents->get_current();
        if (!$document || !DocumentView::editorEnabled((int)$document->get_main_id())
            || !class_exists(\ElementorPro\Modules\CollectionLoop\Query\Loop_Query_Args_Builder::class)) { return []; }

        $target = $this->get_id();
        $findLoop = static function (array $elements, ?array $loop = null) use (&$findLoop, $target): ?array {
            foreach ($elements as $element) {
                $current = ($element['elType'] ?? '') === 'e-collection-loop' ? $element : $loop;
                if (($element['id'] ?? '') === $target) { return $current; }
                if (!empty($element['elements'])) {
                    $found = $findLoop($element['elements'], $current);
                    if ($found) { return $found; }
                }
            }
            return null;
        };
        $loop = $findLoop($document->get_elements_data());
        if (!$loop || empty($loop['elements'][0]['id'])) { return []; }
        try {
            $element = $elementor->elements_manager->create_element_instance($loop);
            if (!$element || !$element->get_atomic_setting('pagination')) { return []; }
            $query = $element->get_atomic_setting('query');
            if (!is_array($query)) { return []; }
            $provider = \ElementorPro\Modules\CollectionLoop\Query\Loop_Query_Args_Builder::item_provider_from_resolved($query, $element);
            return [
                'loop_id' => (string)$loop['id'],
                'layout_content_id' => 'e-collection-loop-layout-' . $loop['elements'][0]['id'],
                'current_page' => 1,
                'max_pages' => $provider->max_num_pages(),
                'editor_preview' => true,
            ];
        } catch (\Throwable $error) {
            return [];
        }
    }


    protected function render(): void
    {
        $context=Render_Context::get('collection-loop');
        if (empty($context['loop_id'])) { $context = $this->editorPaginationContext(); }
        $preview = !empty($context['editor_preview']);
        $pages=(int)($context['max_pages']??0);
        $loop=(string)($context['loop_id']??'');
        if($pages<2||$loop===''){return;}
        $current=min($pages,max(1,(int)($context['current_page']??1)));
        $settings=$this->get_settings_for_display();
        $window=min(9,max(1,(int)($settings['window']??5)));
        $first=max(1,min($current-(int)floor($window/2),$pages-$window+1));
        $last=min($pages,$first+$window-1);
        $site=wp_parse_url(home_url('/'));
        $origin=$site['scheme'].'://'.$site['host'].(isset($site['port'])?':'.$site['port']:'');
        $request=$_SERVER['REQUEST_URI']??'/';
        $base=str_starts_with($request,'/')?$origin.$request:home_url('/news/');
        echo '<div class="swn-page-numbers"' . ($preview ? ' data-swn-pagination-preview="1" data-swn-pagination-layout="' . esc_attr($context['layout_content_id']) . '"' : '') . '>';
        for($page=$first;$page<=$last;$page++){
            $url=add_query_arg(['page'=>$page,'e-page-'.$loop=>$page],$base);
            echo '<a' . ($preview ? '' : ' href="'.esc_url($url).'"') . ' aria-label="'.esc_attr(trim((string)($settings['page_label']??'Page')).' '.$page).'"';
            if($page===$current){echo ' class="is-active" aria-current="page"';}
            if(!empty($context['layout_content_id'])){echo ' aria-controls="'.esc_attr((string)$context['layout_content_id']).'"';}
            echo '>'.$page.'</a>';
        }
        echo '</div>';
    }
}
