<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

final class ContextTextTag extends \Elementor\Core\DynamicTags\Tag
{
    public const FIELDS=['post-title','post-excerpt','post-news-preview','post-date','post-date-numeric','post-category','post-sku','post-dimensions','post-product-category','hero-title','hero-intro','catalog-introduction','event-venue','event-booth','event-address','event-location','event-status','event-start','event-start-month','event-start-day','event-end','event-date-range','product-name','product-description','product-path','product-group','product-category','product-family','product-type','product-test-frequency','product-spq','product-operating-temperature','product-electrical-label','product-electrical-range','product-current-range','product-resistance-range','product-length-range','product-width-range','product-height-range','product-pdf-label','news-empty-state'];
    public function get_name() { return 'swn-context-text'; }
    public function get_title() { return 'Superworld context field'; }
    public function get_group() { return 'superworld-native'; }
    public function get_categories() { return ['text']; }
    public function get_editor_config()
    {
        $config=parent::get_editor_config();
        // The installed V4 adapter requires defaults on every converted control;
        // the inherited Tag advanced controls omit them. Supply only our tag's
        // missing metadata through its public config extension point.
        foreach($config['controls']??[] as$key=>$control) {
            $config['controls'][$key]['label']=$control['label']??ucfirst($key);
            if(($control['type']??'')!=='section') {
                $config['controls'][$key]['default']=$control['default']??'';
            }
        }
        $config['controls']['field']['options']=array_combine(self::FIELDS,self::FIELDS);
        return $config;
    }
    protected function register_controls(): void
    {
        $fields=self::FIELDS;
        $this->add_control('field',['label'=>'Field','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'post-title','options'=>array_combine($fields,$fields)]);
        $this->add_control('prefix',['label'=>'Prefix','type'=>\Elementor\Controls_Manager::TEXT,'default'=>'']);
        $this->add_control('suffix',['label'=>'Suffix','type'=>\Elementor\Controls_Manager::TEXT,'default'=>'']);
        $this->add_control('article_slug', ['label'=>'Override article slug','type'=>\Elementor\Controls_Manager::TEXT,
            'default'=>'','condition'=>['field'=>['hero-title','hero-intro']]]);
        $this->add_control('article_copy', ['label'=>'Article hero text','type'=>\Elementor\Controls_Manager::TEXT,
            'default'=>'','condition'=>['field'=>['hero-title','hero-intro']]]);
    }
    public function render(): void
    {
        $field = (string) $this->get_settings('field');
        $text = Context::text($field);
        if ($field === 'event-booth' && trim((string) $text) === '') {
            // The upcoming calendar cards explicitly request a label; unlabeled detail fields stay empty.
            if (trim((string) $this->get_settings('prefix')) !== 'Booth no :') return;
            $text = __('To be confirmed', 'superworld-elementor-native');
        }
        if (in_array($field, ['hero-title', 'hero-intro'], true)) {
            $article = Context::post();
            $slug = (string) $this->get_settings('article_slug');
            $copy = trim((string) $this->get_settings('article_copy'));
            if ($article?->post_type === 'sw_news' && $slug !== '' && $article->post_name === $slug && $copy !== '') {
                $text = $copy;
            }
        }
        $value = esc_html((string) $this->get_settings('prefix') . $text . (string) $this->get_settings('suffix'));
        echo $field==='event-address'?nl2br($value):$value;
    }
}
