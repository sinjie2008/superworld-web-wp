<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

final class ContextUrlTag extends \Elementor\Core\DynamicTags\Data_Tag
{
    private const FIELDS=['product-pdf','resource-file','event-registration','news-link'];
    public function get_name() { return 'swn-context-url'; }
    public function get_title() { return 'Superworld resource URL'; }
    public function get_group() { return 'superworld-native'; }
    public function get_categories() { return ['url']; }
    protected function register_controls():void
    {
        $this->add_control('field',['label'=>'Resource','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'product-pdf','options'=>array_combine(self::FIELDS,self::FIELDS)]);
    }
    public function get_editor_config()
    {
        $config=parent::get_editor_config();
        foreach($config['controls']??[]as$key=>$control) {
            $config['controls'][$key]['label']=$control['label']??ucfirst($key);
            if(($control['type']??'')!=='section') { $config['controls'][$key]['default']=$control['default']??''; }
        }
        $config['controls']['field']['options']=array_combine(self::FIELDS,self::FIELDS);
        return $config;
    }
    public function get_value(array $options=[]) { return Context::url((string)$this->get_settings('field')); }
}
