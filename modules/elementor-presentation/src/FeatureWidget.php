<?php
declare(strict_types=1);

namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** Dedicated editable controls for the existing Core data/form islands. */
final class FeatureWidget extends \Elementor\Widget_Base
{
    private string $nativeName;
    private array $definition;

    public function __construct($data = [], $args = null, string $name = '', array $definition = [])
    {
        $this->nativeName = $name !== '' ? $name : (string) ($data['widgetType'] ?? '');
        $this->definition = $definition ?: (self::definitions()[$this->nativeName] ?? ['title'=>'Superworld component','tag'=>'']);
        parent::__construct($data, $args);
    }

    public static function definitions(): array
    {
        return [
            'swc-v4-catalog' => ['title' => 'Superworld Product Catalog', 'tag' => 'superworld_products'],
            'swc-v4-product-category' => ['title' => 'Superworld Product Category', 'tag' => 'superworld_product_category'],
            'swc-v4-product-family' => ['title' => 'Superworld Product Family', 'tag' => 'superworld_product_family'],
            'swc-v4-product-series' => ['title' => 'Superworld Product Parts', 'tag' => 'superworld_product_series'],
            'swc-v4-spec-search' => ['title' => 'Superworld Specification Search', 'tag' => 'superworld_spec_search'],
            'swc-v4-inquiry-cart' => ['title' => 'Superworld Inquiry Cart', 'tag' => 'superworld_inquiry_cart'],
            'swc-v4-support-form' => ['title' => 'Superworld Support Form', 'tag' => 'superworld_support_form'],
            'swc-v4-product-releases' => ['title' => 'Superworld Product Releases', 'tag' => 'superworld_product_releases'],
            'swc-v4-news-items' => ['title' => 'Superworld News Items', 'tag' => 'superworld_home_news'],
            'swc-v4-context-image' => ['title' => 'Superworld Dynamic Image', 'tag' => 'context-image'],
        ];
    }

    public function get_name(): string { return $this->nativeName; }
    public function get_title(): string { return $this->definition['title']; }
    public function get_icon(): string { return 'eicon-database'; }
    public function get_categories(): array { return ['superworld-native']; }
    protected function is_dynamic_content(): bool { return true; }
    public function get_style_depends():array
    {
        return in_array($this->nativeName,['swc-v4-inquiry-cart','swc-v4-support-form'],true)?['superworld-forms']:(in_array($this->nativeName,['swc-v4-catalog','swc-v4-product-category','swc-v4-product-family','swc-v4-product-series','swc-v4-spec-search'],true)?['superworld-components']:[]);
    }
    public function get_script_depends():array { return $this->get_style_depends(); }

    protected function register_controls(): void
    {
        $isImage = $this->nativeName === 'swc-v4-context-image';
        $isCatalog = in_array($this->nativeName, ['swc-v4-catalog', 'swc-v4-product-category', 'swc-v4-product-family', 'swc-v4-product-series'], true);
        $isSearch = $this->nativeName === 'swc-v4-spec-search';
        $isCart = $this->nativeName === 'swc-v4-inquiry-cart';
        $isSupport = $this->nativeName === 'swc-v4-support-form';
        $this->start_controls_section('content', ['label' => 'Content and data']);
        if (!$isImage) {
            $this->add_control('title', ['label' => 'Optional heading', 'type' => Controls_Manager::TEXT, 'dynamic' => ['active' => true]]);
        }
        if ($isCatalog) {
            $this->add_control('path', ['label' => 'Catalog path', 'type' => Controls_Manager::TEXT, 'dynamic' => ['active' => true]]);
            $this->add_control('use_current_route', ['label'=>'Use current catalog route', 'type'=>Controls_Manager::SWITCHER, 'default'=>'']);
        }
        if ($this->nativeName === 'swc-v4-catalog') {
            $this->add_control('general_heading', ['label'=>'General group heading','type'=>Controls_Manager::TEXT,'default'=>'GENERAL PRODUCTS','dynamic'=>['active'=>true]]);
            $this->add_control('automotive_heading', ['label'=>'Automotive group heading','type'=>Controls_Manager::TEXT,'default'=>'AUTOMOTIVE PRODUCTS','dynamic'=>['active'=>true]]);
        }
        if ($this->nativeName === 'swc-v4-product-family') {
            $introduction = new \Elementor\Repeater();
            $introduction->add_control('category_path', ['label'=>'Category catalog path','type'=>Controls_Manager::TEXT]);
            $introduction->add_control('description', ['label'=>'Introduction','type'=>Controls_Manager::TEXTAREA]);
            $this->add_control('category_introductions', ['label'=>'Category introductions','type'=>Controls_Manager::REPEATER,'fields'=>$introduction->get_controls(),'default'=>[],'title_field'=>'{{{ category_path }}}']);
        }
        if ($isImage) {
            $this->add_control('image_field', ['label'=>'Image source', 'type'=>Controls_Manager::SELECT, 'default'=>'post-image', 'options'=>['post-image'=>'Featured image','hero-image'=>'Hero image','product-image'=>'Catalog product image']]);
            $this->add_control('fallback', ['label'=>'Fallback image', 'type'=>Controls_Manager::MEDIA]);
        }
        $defaultKey=match($this->nativeName){'swc-v4-inquiry-cart'=>'inquiry','swc-v4-support-form'=>'support','swc-v4-spec-search'=>'spec','swc-v4-product-series'=>'series',default=>'products'};
        if ($isCatalog || $isSearch || $isCart || $isSupport) {
            $this->add_control('key', ['label' => 'Query namespace', 'type' => Controls_Manager::TEXT, 'default' => $defaultKey]);
        }
        if ($isSupport) {
            $this->add_control('type', ['label'=>'Initial inquiry type','type'=>Controls_Manager::TEXT,'default'=>'general-inquiry']);
        }
        if ($this->nativeName === 'swc-v4-product-series') {
            $this->add_control('section', ['label' => 'Series section', 'type' => Controls_Manager::SELECT, 'default' => 'all', 'options' => ['all'=>'All', 'overview'=>'Overview','dimensions'=>'Dimensions','summary'=>'Summary','table'=>'Parts table']]);
            $this->add_control('show_dimensions', ['label'=>'Show per-part dimensions','type'=>Controls_Manager::SWITCHER,'default'=>'','return_value'=>'yes','description'=>'Adds available Length, Width, and Height columns to the parts table.']);
        }
        if ($this->nativeName === 'swc-v4-product-releases') {
            $this->add_control('variant', ['label' => 'Release layout', 'type' => Controls_Manager::SELECT, 'default' => '',
                'options' => [''=>'Home', 'index'=>'Products', 'index-releases'=>'Products – Published releases']]);
            $this->add_control('use_catalog_images', [
                'label' => 'Use live series images',
                'type' => Controls_Manager::SWITCHER,
                'return_value' => 'yes',
                'condition' => ['variant' => ['index', 'index-releases']],
            ]);
        }
        $urlFields = [];
        if ($isCatalog || $isSearch) { $urlFields += ['inquiry_url'=>'Inquiry page', 'catalog_url'=>'Catalog page']; }
        if ($this->nativeName === 'swc-v4-product-family') { $urlFields['family_visual'] = 'Family visual'; }
        if ($isCart) { $urlFields += ['search_url'=>'Product search page','image_placeholder'=>'Cart image','mobile_placeholder'=>'Mobile cart image']; }
        foreach ($urlFields as $key => $label) {
            $this->add_control($key, ['label'=>$label, 'type'=>Controls_Manager::URL, 'dynamic'=>['active'=>true]]);
        }
        $this->end_controls_section();
        $this->start_controls_section('style', ['label'=>'Presentation', 'tab'=>Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('padding', ['label'=>'Padding', 'type'=>Controls_Manager::DIMENSIONS, 'size_units'=>['px','em','%'], 'selectors'=>['{{WRAPPER}}'=>'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_control('color', ['label'=>'Text', 'type'=>Controls_Manager::COLOR, 'selectors'=>['{{WRAPPER}}'=>'color:{{VALUE}};']]);
        $this->add_control('accent', ['label'=>'Accent', 'type'=>Controls_Manager::COLOR, 'selectors'=>['{{WRAPPER}}'=>'--blue:{{VALUE}};--swc-accent:{{VALUE}};']]);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name'=>'typography','selector'=>'{{WRAPPER}}']);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        if ($this->definition['tag'] === 'context-image') {
            $image=Context::image((string)($settings['image_field']??'post-image'),(string)($settings['fallback']['url']??''));
            echo '<img src="'.esc_url($image['url']).'" alt="'.esc_attr($image['alt']).'" loading="lazy">';
            return;
        }
        if ($this->nativeName !== 'swc-v4-spec-search' && is_string($settings['title'] ?? null) && trim($settings['title']) !== '') {
            echo '<h2 class="swn-feature-heading">' . esc_html($settings['title']) . '</h2>';
        }
        if ($this->nativeName === 'swc-v4-catalog') {
            $labels = [];
            foreach (['general-products'=>'general_heading','automotive-products'=>'automotive_heading'] as $path => $key) {
                if (is_string($settings[$key] ?? null) && trim($settings[$key]) !== '') { $labels[$path] = $settings[$key]; }
            }
            echo '<span hidden data-swn-catalog-labels="' . esc_attr(wp_json_encode($labels)) . '"></span>';
        }
        $attributes = ['allow_query'=>'no'];
        $actions = ButtonControls::labels($this->nativeName, $settings);
        if ($actions) { $attributes['button_labels'] = $actions; }
        // Search already owns a page-header slot with an h1. Retain that
        // structure while binding its text to the editable heading control.
        if ($this->nativeName === 'swc-v4-spec-search' && is_string($settings['title'] ?? null)) { $attributes['title'] = $settings['title']; }
        $attributeKeys = ['path','key','section','variant','type','inquiry_url','catalog_url','family_visual','search_url','image_placeholder','mobile_placeholder'];
        if ($this->nativeName === 'swc-v4-product-releases') { $attributeKeys[] = 'use_catalog_images'; }
        if ($this->nativeName === 'swc-v4-product-series') { $attributeKeys[] = 'show_dimensions'; }
        foreach ($attributeKeys as $key) {
            $value = $settings[$key] ?? '';
            if (is_array($value)) { $value = $value['url'] ?? ''; }
            if (is_string($value) && $value !== '') { $attributes[$key] = $value; }
        }
        if (Preview::enabled()) {
            foreach (['inquiry_url'=>'/inquiry/','catalog_url'=>'/products/'] as $key=>$fallback) {
                $url = $attributes[$key] ?? home_url($fallback);
                if (wp_parse_url($url, PHP_URL_HOST) === wp_parse_url(home_url('/'), PHP_URL_HOST)) {
                    $attributes[$key] = add_query_arg('swn_native_review', '1', $url);
                }
            }
        }
        if (($settings['use_current_route']??'')==='yes') { $attributes['path']=Context::text('product-path'); }
        $assets=new \Superworld\Core\Core\Assets();
        $tag=$this->definition['tag'];
        // Call the preserved data services directly, with structured controls.
        // No shortcode string, page markup, or reference-app embed is stored.
        $introductions = static function(array $existing,string $path)use($settings):array {
            $rows=$settings['category_introductions']??[];
            foreach(is_array($rows)?$rows:[]as$row){
                if(!is_array($row)){continue;}
                $category=$row['category_path']??null;
                $description=$row['description']??null;
                if(is_string($category)&&is_string($description)
                    &&\Superworld\Core\Api\RequestValidator::isPath($category)
                    &&str_starts_with($category,$path.'/')){
                    $existing[$category]=$description;
                }
            }
            return $existing;
        };
        $hasIntroductions=$this->nativeName==='swc-v4-product-family'&&!empty($settings['category_introductions']);
        if($hasIntroductions){add_filter('superworld_core/catalog_category_introductions',$introductions,100,2);}
        try {
            echo match($tag) {
            'superworld_products','superworld_product_category','superworld_product_family','superworld_product_series'=>(new \Superworld\Core\Shortcodes\ProductComponents($assets))->render($attributes,null,$tag),
            'superworld_spec_search'=>(new \Superworld\Core\Shortcodes\SpecificationShortcode($assets))->render($attributes),
            'superworld_inquiry_cart'=>(new \Superworld\Core\Shortcodes\FormShortcodes($assets))->inquiry($attributes),
            'superworld_support_form'=>(new \Superworld\Core\Shortcodes\FormShortcodes($assets))->support($attributes),
            'superworld_product_releases'=>\Superworld\Core\Website\Website::productReleases($attributes),
            'superworld_home_news'=>\Superworld\Core\Website\Editorial::homeNews(),
            default=>'',
            };
        } finally {
            if($hasIntroductions){remove_filter('superworld_core/catalog_category_introductions',$introductions,100);}
        }
    }
}
