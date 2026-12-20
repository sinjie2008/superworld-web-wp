<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

abstract class ContextImageTag extends \Elementor\Core\DynamicTags\Data_Tag
{
    public function get_name() { return static::NAME; }
    public function get_title() { return static::TITLE; }
    public function get_group() { return 'superworld-native'; }
    public function get_categories() { return ['image']; }
    protected function register_controls():void
    {
        $this->add_control('fallback',['label'=>'Fallback image URL','type'=>\Elementor\Controls_Manager::TEXT,'default'=>'']);
    }
    public function get_editor_config()
    {
        $config=parent::get_editor_config();
        foreach($config['controls']??[]as$key=>$control) {
            $config['controls'][$key]['label']=$control['label']??ucfirst($key);
            if(($control['type']??'')!=='section') { $config['controls'][$key]['default']=$control['default']??''; }
        }
        return $config;
    }
    public function get_value(array $options=[])
    {
        return Context::image(static::FIELD,(string)$this->get_settings('fallback'));
    }
}
final class PostImageTag extends ContextImageTag
{
    public const NAME='swn-post-image'; public const TITLE='Superworld featured image'; public const FIELD='post-image';
}
final class NewsCoverImageTag extends ContextImageTag
{
    public const NAME='swn-news-cover-image'; public const TITLE='Superworld News banner artwork'; public const FIELD='news-cover-image';
}
final class ProductImageTag extends ContextImageTag
{
    public const NAME='swn-product-image'; public const TITLE='Superworld product image'; public const FIELD='product-image';

    protected function register_controls(): void
    {
        parent::register_controls();
        $this->add_control('field', ['label' => 'Catalog image', 'type' => \Elementor\Controls_Manager::SELECT,
            'options' => self::fields(), 'default' => self::FIELD]);
        $this->add_control('prefer_fallback_for_category', ['label' => 'Use fallback artwork for category path',
            'type' => \Elementor\Controls_Manager::TEXT, 'default' => '',
            'condition' => ['field' => ['catalog-hero-desktop', 'catalog-hero-mobile']]]);
        foreach (['emc' => 'EMC', 'magnetic' => 'Magnetic', 'transformer' => 'Transformer', 'wireless' => 'Wireless power'] as $key => $label) {
            $this->add_control('fallback_' . $key, ['label' => $label . ' fallback image URL',
                'type' => \Elementor\Controls_Manager::TEXT, 'default' => '']);
        }
    }

    public function get_editor_config()
    {
        $config = parent::get_editor_config();
        // The atomic adapter omits options for legacy dynamic-tag select controls.
        $config['controls']['field']['options'] = self::fields();
        return $config;
    }

    private static function fields(): array
    {
        $options = ['product-image' => 'Series product image', 'catalog-hero-desktop' => 'Catalog hero (desktop)',
            'catalog-hero-mobile' => 'Catalog hero (mobile)'];
        foreach (Context::ENGINEERING_IMAGE_FIELDS as $field) {
            $options[$field] = ucfirst(str_replace('_', ' ', $field));
        }
        return $options;
    }

    public function get_value(array $options = [])
    {
        $field = (string) ($this->get_settings('field') ?: self::FIELD);
        $fallback = (string) $this->get_settings('fallback');
        if (!in_array($field, ['catalog-hero-desktop', 'catalog-hero-mobile'], true)) {
            return Context::image($field, $fallback);
        }
        $family = Context::catalogFamily();
        if ($family !== '') {
            $fallback = (string) ($this->get_settings('fallback_' . $family) ?: $fallback);
        }
        $value = Context::image($field, $fallback);
        $preferred = trim((string) $this->get_settings('prefer_fallback_for_category'));
        if ($preferred === '' || $fallback === '') {
            return $value;
        }
        $category = Context::product()['node'] ?? [];
        if (($category['type'] ?? '') !== 'category' || ($category['path'] ?? '') !== $preferred) {
            return $value;
        }
        $uploads = trailingslashit(wp_get_upload_dir()['baseurl']);
        $uploadPath = (string) wp_parse_url($uploads, PHP_URL_PATH);
        $fallbackPath = (string) wp_parse_url($fallback, PHP_URL_PATH);
        if ($uploadPath === '' || !str_starts_with($fallbackPath, $uploadPath)) {
            return $value;
        }
        $id = attachment_url_to_postid($uploads . substr($fallbackPath, strlen($uploadPath)));
        $url = $id ? wp_get_attachment_image_url($id, 'full') : false;
        if ($url) {
            $value['id'] = $id;
            $value['url'] = $url;
        }
        return $value;
    }
}
final class HeroImageTag extends ContextImageTag
{
    public const NAME='swn-hero-image'; public const TITLE='Superworld hero image'; public const FIELD='hero-image';
}
