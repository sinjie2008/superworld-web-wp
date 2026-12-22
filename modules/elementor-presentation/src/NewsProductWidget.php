<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;
use Superworld\Core\Website\Website;

/** The article's existing explicit or uniquely inferred product relationship. */
final class NewsProductWidget extends \Elementor\Widget_Base
{
    public function get_name():string { return 'swc-v4-news-product'; }
    public function get_title():string { return 'Superworld Related Product Data'; }
    public function get_icon():string { return 'eicon-product-info'; }
    public function get_categories():array { return ['superworld-native']; }
    public function get_style_depends():array { return ['superworld-components']; }
    public function get_script_depends():array { return ['superworld-components']; }
    protected function is_dynamic_content():bool { return true; }
    public static function resource(int $postId,string $manualPath=''):?array
    {
        $resources=[];
        $visit=static function(array $node)use(&$visit,&$resources):void{
            if(is_string($node['path']??null)){$resources[$node['path']]=$node;}
            foreach($node['children']??[]as$child){if(is_array($child)){$visit($child);}}
        };
        foreach(Website::catalogRoutes()as$route){if(($route['type']??'')==='group'){$visit($route['node']);}}
        $path=$manualPath?:trim((string)get_post_meta($postId,'api_path',true));
        if($path===''){$path=trim((string)get_post_meta($postId,'related_product_api_path',true));}
        if($path!==''){return $resources[$path]??null;}
        $source=get_post_meta($postId,'_sw_reference_article',true);
        if(!get_post_meta($postId,'_sw_reference_id',true)||!is_array($source)){return null;}
        $normalize=static fn(string $value):string=>mb_strtolower(trim(preg_replace('/\s+/',' ',$value)??''));
        $sku=$normalize(preg_replace('/\s+series\s*$/i','',(string)($source['sku']??''))??'');
        if($sku!==''){
            $matches=array_values(array_filter($resources,static fn($resource)=>($resource['type']??'')==='series'&&$normalize(preg_replace('/\s+series\s*$/i','',(string)($resource['name']??''))??'')===$sku));
            if(count($matches)===1){return $matches[0];}if(count($matches)>1){return null;}
        }
        $title=$normalize((string)($source['title']??''));
        if($title===''){return null;}
        $matches=array_values(array_filter($resources,static fn($resource)=>($resource['type']??'')==='category'&&$normalize((string)($resource['name']??''))===$title));
        return count($matches)===1?$matches[0]:null;
    }
    protected function register_controls():void
    {
        $this->start_controls_section('content',['label'=>'Product relationship']);
        $this->add_control('path',['label'=>'Override catalog path','type'=>Controls_Manager::TEXT,'dynamic'=>['active'=>true],'description'=>'Leave empty to use the article’s saved product relationship.']);
        $items = new \Elementor\Repeater();
        $items->add_control('series_path', [
            'label' => 'Catalog series',
            'type' => Controls_Manager::SELECT2,
            'options' => CatalogCardsWidget::choices(false),
            'label_block' => true,
        ]);
        $this->add_control('additional_series', [
            'label' => 'Additional series',
            'type' => Controls_Manager::REPEATER,
            'fields' => $items->get_controls(),
            'default' => [],
            'button_text' => 'Add Series',
            'prevent_empty' => false,
            'description' => 'Add live catalog series to the same product table. All selected series share one search.',
        ]);
        $this->add_control('body_fallback',['label'=>'Show only when the article body has no product block','type'=>Controls_Manager::SWITCHER,'default'=>'']);
        $this->add_control('show_dimensions',['label'=>'Show dimensions on series table','type'=>Controls_Manager::SWITCHER,'default'=>'','description'=>'Opt in to Length, Width, and Height columns for this series table.']);
        $this->add_control('empty_label',['label'=>'Unavailable message','type'=>Controls_Manager::TEXT,'default'=>'Product details are currently unavailable.']);
        $this->add_control('inquiry_url', ['label'=>'Inquiry page','type'=>Controls_Manager::URL,'dynamic'=>['active'=>true]]);
        $this->end_controls_section();
        $this->start_controls_section('style',['label'=>'Presentation','tab'=>Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('padding',['label'=>'Padding','type'=>Controls_Manager::DIMENSIONS,'selectors'=>['{{WRAPPER}}'=>'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_control('color',['label'=>'Text color','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}}'=>'color:{{VALUE}};']]);
        $this->end_controls_section();
    }
    protected function render():void
    {
        $postId=Context::post()?->ID??0;
        $s=$this->get_settings_for_display();
        if(($s['body_fallback']??'')==='yes'&&self::bodyHasProduct($postId)){return;}
        $primary = self::resource($postId, (string) ($s['path'] ?? ''));
        $resources = $primary ? [$primary['path'] => $primary] : [];
        $selection = is_array($s['additional_series'] ?? null) ? $s['additional_series'] : [];
        $manual = trim((string) ($s['path'] ?? '')) !== '' || !empty($selection);
        $savedRelationships = has_term('product', NewsNavigation::GROUP_TAXONOMY, $postId)
            || (get_post_meta($postId, '_swn_tradeshow_product_relationship', true) === '1'
                && has_term(NewsNavigation::TRADE_SHOW_NEWS_TERM, NewsNavigation::CATEGORY_TAXONOMY, $postId));
        // If there is no Elementor override, inherit this article's saved selections.
        if (!$manual && $savedRelationships) {
            $saved = get_post_meta($postId, 'related_product_additional_series', true);
            if (is_array($saved)) {
                $selection = array_map(static fn ($path) => ['series_path' => $path], $saved);
            }
        }
        $catalog = $selection ? CatalogCardsWidget::catalog() : [];
        $hasSelection = false;
        foreach ($selection as $row) {
            $path = is_array($row) && is_string($row['series_path'] ?? null) ? trim($row['series_path']) : '';
            if ($path === '') {
                continue;
            }
            $hasSelection = true;
            $entry = $catalog[$path] ?? null;
            if (($entry['type'] ?? '') === 'series' && is_array($entry['node'] ?? null)) {
                $resources[$path] ??= $entry['node'];
            }
        }

        if (!$resources) {
            $explicit = $hasSelection || ($s['path'] ?? '') !== '' || get_post_meta($postId, 'api_path', true)
                || get_post_meta($postId, 'related_product_api_path', true);
            if ($explicit || ($s['body_fallback'] ?? '') !== 'yes') {
                echo '<p class="editorial-product-unavailable" role="status">'.esc_html($s['empty_label']).'</p>';
            }
            return;
        }

        // A category relationship is kept for existing articles, but when explicit
        // series are chosen, do not pull an entire category into the article table.
        $seriesRows = array_filter($resources, static fn (array $row): bool => ($row['type'] ?? '') === 'series');
        if ($hasSelection && $seriesRows) {
            $resources = $seriesRows;
        }
        $resource = reset($resources);
        $series = ($resource['type'] ?? '') === 'series';
        if (!$manual && $series && $savedRelationships) {
            $note = (string) get_post_meta($postId, '_swn_related_product_note', true);
            if ($note !== '') {
                echo '<p class="editorial-product-relationship-note">'.esc_html($note).'</p>';
            }
        }
        echo (new \Superworld\Core\Shortcodes\ProductComponents(new \Superworld\Core\Core\Assets()))->render([
            'path' => $resource['path'],
            'key' => 'article-product',
            'inquiry_url' => $s['inquiry_url']['url'] ?? '',
            'button_labels' => ButtonControls::labels($this->get_name(), $s),
            'section' => $series ? 'table' : 'all',
            'allow_query' => 'no',
            'series_paths' => count($resources) > 1 ? array_keys($resources) : [],
            'show_dimensions' => $series && ($s['show_dimensions'] ?? '') === 'yes' ? 'yes' : 'no',
        ], null, $series ? 'superworld_product_series' : 'superworld_product_family');
    }


    private static function bodyHasProduct(int $postId):bool
    {
        $bodyId=Preview::enabled()?(Preview::draft($postId)?:$postId):$postId;
        $nodes=json_decode((string)get_post_meta($bodyId,'_elementor_data',true),true)?:[];
        $contains=static function(array $nodes)use(&$contains):bool{
            foreach($nodes as$node){
                if(in_array($node['widgetType']??'',['swc-v4-news-product','swc-v4-product-series','swc-v4-product-family','swc-v4-product-category'],true)
                    &&($node['settings']['body_fallback']??'')!=='yes'){return true;}
                if($contains($node['elements']??[])){return true;}
            }
            return false;
        };
        return $nodes?$contains($nodes):str_contains((string)get_post_field('post_content',$postId),'data-a4k-product-table');
    }
}
