<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

final class EventGalleryWidget extends \Elementor\Widget_Base
{
    public function get_name():string { return 'swc-v4-event-gallery'; }
    public function get_title():string { return 'Superworld Event Gallery'; }
    public function get_icon():string { return 'eicon-gallery-grid'; }
    public function get_categories():array { return ['superworld-native']; }
    protected function is_dynamic_content():bool { return true; }
    protected function register_controls():void
    {
        $this->start_controls_section('content',['label'=>'Gallery']);
        $this->add_control('label',['label'=>'Accessible label','type'=>Controls_Manager::TEXT,'default'=>'Event gallery']);
        $this->add_control('field',['label'=>'ACF gallery field','type'=>Controls_Manager::TEXT,'default'=>'event_gallery']);
        $this->add_control('fallback',['label'=>'Fallback images','type'=>Controls_Manager::GALLERY,'default'=>[]]);
        $this->end_controls_section();
        $this->start_controls_section('style',['label'=>'Presentation','tab'=>Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('columns',['label'=>'Columns','type'=>Controls_Manager::NUMBER,'min'=>1,'max'=>6,'default'=>3,'tablet_default'=>2,'mobile_default'=>1,'selectors'=>['{{WRAPPER}} .event-gallery'=>'grid-template-columns:repeat({{VALUE}},minmax(0,1fr));']]);
        $this->add_responsive_control('gap',['label'=>'Gap','type'=>Controls_Manager::SLIDER,'default'=>['size'=>24,'unit'=>'px'],'selectors'=>['{{WRAPPER}} .event-gallery'=>'gap:{{SIZE}}{{UNIT}};']]);
        $this->end_controls_section();
    }
    protected function render():void
    {
        $s=$this->get_settings_for_display();$field=sanitize_key((string)$s['field']);
        $ids=get_post_meta(Context::post()?->ID??0,$field,true);$ids=is_array($ids)?$ids:(is_numeric($ids)?[$ids]:[]);
        if(!$ids){$ids=array_column(is_array($s['fallback'])?$s['fallback']:[],'id');}
        $images='';foreach($ids as$id){if(is_numeric($id)&&wp_attachment_is_image((int)$id)){$images.='<figure>'.wp_get_attachment_image((int)$id,'large',false,['loading'=>'lazy']).'</figure>';}}
        if($images!==''){echo '<div class="event-gallery" aria-label="'.esc_attr($s['label']).'">'.$images.'</div>';}
    }
}
