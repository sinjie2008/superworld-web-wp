<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;
use Superworld\Core\Website\Website;

final class BreadcrumbWidget extends \Elementor\Widget_Base
{
    public function get_name():string { return 'swc-v4-product-breadcrumb'; }
    public function get_title():string { return 'Superworld Catalog Breadcrumb'; }
    public function get_icon():string { return 'eicon-navigation-horizontal'; }
    public function get_categories():array { return ['superworld-native']; }
    protected function is_dynamic_content():bool { return true; }
    protected function register_controls():void
    {
        $this->start_controls_section('content',['label'=>'Breadcrumb']);
        $this->add_control('home_label',['label'=>'Home label','type'=>Controls_Manager::TEXT,'default'=>'HOME']);
        $this->add_control('products_label',['label'=>'Catalog label','type'=>Controls_Manager::TEXT,'default'=>'OUR PRODUCTS']);
        $this->add_control('separator',['label'=>'Separator','type'=>Controls_Manager::TEXT,'default'=>'>']);
        $this->end_controls_section();
        $this->start_controls_section('style',['label'=>'Presentation','tab'=>Controls_Manager::TAB_STYLE]);
        $this->add_control('color',['label'=>'Text','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} nav'=>'color:{{VALUE}};']]);
        $this->add_responsive_control('padding',['label'=>'Padding','type'=>Controls_Manager::DIMENSIONS,'selectors'=>['{{WRAPPER}} nav'=>'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(),['name'=>'typography','selector'=>'{{WRAPPER}} nav']);
        $this->end_controls_section();
    }
    protected function render():void
    {
        $s=$this->get_settings_for_display();$current=Context::product()['node']??[];
        $crumb=Context::detail()['breadcrumb']??[];$routes=Website::catalogRoutes();
        if(!$crumb&&$current) {
            foreach($routes as$route) { $candidate=$route['node']??[];if(($candidate['path']??'')!==''&&str_starts_with(($current['path']??'').'/',($candidate['path']??'').'/')){$crumb[$candidate['id']]=$candidate;} }
            usort($crumb,static fn($left,$right)=>substr_count($left['path'],'/')<=>substr_count($right['path'],'/'));
        }
        $separator=' <span aria-hidden="true">'.esc_html($s['separator']).'</span> ';
        echo '<nav class="container crumb" aria-label="Breadcrumb"><a href="'.esc_url(home_url('/')).'">'.esc_html($s['home_label']).'</a>'.$separator.'<a href="'.esc_url(home_url('/products/')).'">'.esc_html($s['products_label']).'</a>';
        $familyUrl = '';
        foreach($crumb as$ancestor) {
            if(($ancestor['path']??'')===($current['path']??'')) {continue;}
            $url = '';
            foreach ($routes as $path => $route) {
                if (($route['node']['path'] ?? '') !== ($ancestor['path'] ?? '')) continue;
                $url = home_url($path . '/');
                if (($route['type'] ?? '') === 'family') $familyUrl = $url;
                break;
            }
            if (!$url && $familyUrl && ($ancestor['type'] ?? '') === 'category' && (int) ($ancestor['id'] ?? 0) > 0) {
                $url = $familyUrl . '#swc-products-category-' . (int) $ancestor['id'];
            }
            $name = esc_html(mb_strtoupper($ancestor['name']));
            echo $separator . ($url ? '<a href="' . esc_url($url) . '">' . $name . '</a>' : '<span>' . $name . '</span>');
        }
        echo $separator.'<span aria-current="page">'.esc_html($current['name']??'').'</span></nav>';
    }
}
