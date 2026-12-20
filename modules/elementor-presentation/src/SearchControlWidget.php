<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

/** A single search input/form; surrounding content remains native elements. */
final class SearchControlWidget extends \Elementor\Widget_Base
{
    public function get_name(): string { return 'swc-v4-search-control'; }
    public function get_title(): string { return 'Superworld Search Control'; }
    public function get_icon(): string { return 'eicon-search'; }
    public function get_categories(): array { return ['superworld-native']; }
    protected function register_controls(): void
    {
        $this->start_controls_section('content',['label'=>'Search']);
        foreach (['label'=>'Search','placeholder'=>'Search','input_id'=>'','query_key'=>'q'] as $key=>$default) {
            $this->add_control($key,['label'=>ucwords(str_replace('_',' ',$key)),'type'=>\Elementor\Controls_Manager::TEXT,'default'=>$default]);
        }
        $this->add_control('mode',['label'=>'Search target','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'locations','options'=>['locations'=>'Locations','certificates'=>'Certificates']]);
        $this->end_controls_section();
        $this->start_controls_section('style',['label'=>'Input style','tab'=>\Elementor\Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('padding',['label'=>'Padding','type'=>\Elementor\Controls_Manager::DIMENSIONS,'selectors'=>['{{WRAPPER}} input'=>'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_control('color',['label'=>'Text color','type'=>\Elementor\Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} input'=>'color:{{VALUE}};']]);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(),['name'=>'typography','selector'=>'{{WRAPPER}} input']);
        $this->end_controls_section();
    }
    protected function render(): void
    {
        $s=$this->get_settings_for_display();
        $certificate=($s['mode']??'')==='certificates';
        if($certificate) { echo '<form class="quality-certificate-search" role="search">'; }
        echo '<input type="search" id="'.esc_attr($s['input_id']?:'swn-search-'.$this->get_id()).'" name="'.esc_attr($s['query_key']).'" placeholder="'.esc_attr($s['placeholder']).'" aria-label="'.esc_attr($s['label']).'" '.($certificate?'data-certificate-search':'data-location-search').'>';
        if($certificate) { echo '<button type="submit" aria-label="'.esc_attr($s['label']).'"><span class="quality-certificate-search-icon" aria-hidden="true"></span></button></form>'; }
    }
}
