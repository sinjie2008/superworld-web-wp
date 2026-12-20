<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

/** Native reusable editor block. Labels and routes always come from NewsNavigation. */
final class EditorialNavigationWidget extends Widget_Base
{
    public function get_name():string { return 'swn-editorial-navigation'; }
    public function get_title():string { return 'Superworld News Navigation'; }
    public function get_icon():string { return 'eicon-navigation-horizontal'; }
    public function get_categories():array { return ['superworld-native']; }
    public function get_style_depends():array { return ['swn-editorial-restructure']; }
    protected function is_dynamic_content():bool { return true; }
    protected function register_controls():void {
        $this->start_controls_section('content',['label'=>'Presentation']);
        $this->add_control('mode',['label'=>'Display','type'=>Controls_Manager::SELECT,
            'options'=>['navigation'=>'Parent navigation','heading'=>'Current section heading'],'default'=>'navigation']);
        $this->add_control('context',['label'=>'Page context','type'=>Controls_Manager::SELECT,
            'options'=>['automatic'=>'Automatic','calendar'=>'Event Calendar'],'default'=>'automatic']);
        $this->end_controls_section();
        $this->start_controls_section('navigation_style',['label'=>'Navigation style','tab'=>Controls_Manager::TAB_STYLE,'condition'=>['mode'=>'navigation']]);
        $this->add_responsive_control('vertical_padding',['label'=>'Vertical padding','type'=>Controls_Manager::SLIDER,'size_units'=>['px','em','rem'],'range'=>['px'=>['min'=>0,'max'=>80],'em'=>['min'=>0,'max'=>5,'step'=>0.1],'rem'=>['min'=>0,'max'=>5,'step'=>0.1]],'selectors'=>['{{WRAPPER}} .swn-editorial-parent-nav'=>'--swn-editorial-nav-padding:{{SIZE}}{{UNIT}};padding-block:{{SIZE}}{{UNIT}};']]);
        $this->end_controls_section();
        $this->start_controls_section('heading_style',['label'=>'Heading style','tab'=>Controls_Manager::TAB_STYLE,'condition'=>['mode'=>'heading']]);
        $this->add_control('heading_color',['label'=>'Text color','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .swn-editorial-section-title'=>'color:{{VALUE}};']]);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(),['name'=>'heading_typography','selector'=>'{{WRAPPER}} .swn-editorial-section-title']);
        $this->end_controls_section();
    }
    protected function render():void {
        $config=$this->get_settings_for_display();
        $groups=NewsNavigation::groups();
        $active=($config['context']??'')==='calendar'?'calendar':(NewsNavigation::state()['group']??'latest');
        if(!isset($groups[$active])) $active='latest';
        if(($config['mode']??'')==='heading') {
            echo '<h2 class="swn-editorial-section-title">'.esc_html($groups[$active]).'</h2>';
            return;
        }
        $trackId = wp_unique_id('swn-section-navigation-' . $this->get_id() . '-');
        echo '<nav class="anchor-nav swn-editorial-parent-nav" aria-label="News sections" data-sw-native="1">';
        echo '<button class="anchor-nav-control" type="button" data-anchor-prev aria-controls="'.esc_attr($trackId).'" aria-label="Previous sections"><span aria-hidden="true">‹</span></button>';
        echo '<div class="anchor-nav-track" id="'.esc_attr($trackId).'" data-sw-native="1">';
        foreach($groups as $key=>$label) {
            $url=NewsNavigation::url($key);
            echo '<a href="'.esc_url($url).'" data-link="true"'.($key===$active?' class="is-active" aria-current="page"':'').'>'.esc_html($label).'</a>';
        }
        echo '</div><button class="anchor-nav-control" type="button" data-anchor-next aria-controls="'.esc_attr($trackId).'" aria-label="Next sections"><span aria-hidden="true">›</span></button></nav>';
    }
}
