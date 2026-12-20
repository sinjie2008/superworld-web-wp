<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;
use Superworld\Core\Website\Website;

/** Editable filter controls and a read-only query binding, never a page layout. */
final class EditorialFiltersWidget extends \Elementor\Widget_Base
{
    private static bool $filteringQuery=false;
    public function get_name(): string { return 'swc-v4-editorial-filters'; }
    public function get_title(): string { return 'Superworld Editorial Filters'; }
    public function get_icon(): string { return 'eicon-filter'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['swn-editorial-restructure']; }
    protected function is_dynamic_content(): bool { return true; }
    public static function parameter(string $key, string $default=''): string
    {
        return isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : $default;
    }
    public static function newsState(): array
    {
        $state=NewsNavigation::state();
        $state['categories']=[];
        foreach(NewsNavigation::subcategories($state['group']) as $id=>$label){
            $state['categories'][]=['id'=>$id,'label'=>$label,'groupId'=>$state['group']];
        }
        return $state;
    }
    public static function matchingIds(string $type): array
    {
        $posts=get_posts(['post_type'=>$type,'post_status'=>'publish','numberposts'=>-1,'orderby'=>'date','order'=>'DESC']);
        $news=$type==='sw_news'; $state=self::newsState();
        $year=self::parameter('year'); $search=mb_strtolower(self::parameter('q')); $eventType=self::parameter('type'); $status=self::parameter('status');
        $posts=array_filter($posts,static function(\WP_Post $post)use($news,$state,$year,$search,$eventType,$status):bool{
            $article=get_post_meta($post->ID,'_sw_reference_article',true);
            $article=is_array($article)?$article:[];
            if($news) {
                if(in_array($state['group'],['resources','calendar'],true)||has_term('brochures',NewsNavigation::CATEGORY_TAXONOMY,$post)) { return false; }
                if($state['group']!=='latest'&&!has_term($state['group'],NewsNavigation::GROUP_TAXONOMY,$post)) { return false; }
                $term=NewsNavigation::categoryTerm($state['category']);
                if($term!==''&&!has_term($term,NewsNavigation::CATEGORY_TAXONOMY,$post)) { return false; }
                if($year!==''&&$year!==get_the_date('Y',$post)) { return false; }
            } else {
                if(!has_term(NewsNavigation::TRADE_SHOW_TERM,'sw_event_type',$post)) { return false; }
                $start=(string)get_post_meta($post->ID,'event_start_datetime',true);
                if($year!==''&&!str_starts_with($start,$year)) { return false; }
                if($eventType!==''&&!has_term($eventType,'sw_event_type',$post)) { return false; }
                $actual=NewsNavigation::eventStatus((int)$post->ID);
                if($status!==''&&$status!==$actual) { return false; }
            }
            $terms=wp_get_post_terms($post->ID,$news?'sw_news_category':'sw_event_type',['fields'=>'names']);
            $content=implode(' ',[get_the_title($post),$post->post_excerpt,$news?wp_strip_all_tags(strip_shortcodes($post->post_content)):'',$article['sku']??'',$article['productCategory']??'',get_post_meta($post->ID,'event_venue',true),get_post_meta($post->ID,'event_booth',true),get_post_meta($post->ID,'event_address',true),is_wp_error($terms)?'':implode(' ',$terms)]);
            return $search===''||str_contains(mb_strtolower($content),$search);
        });
        usort($posts,static function($left,$right)use($news,$status):int{
            if(!$news) {
                $a=(string)get_post_meta($left->ID,'event_start_datetime',true);
                $b=(string)get_post_meta($right->ID,'event_start_datetime',true);
                if($a===''||$b==='') { return (($a==='')<=>($b==='')) ?: ($right->ID<=>$left->ID); }
                $direction=$status;
                if($status===''){
                    $rank=['upcoming'=>0,'past'=>1,'postponed'=>2,'cancelled'=>3];
                    $leftStatus=NewsNavigation::eventStatus((int)$left->ID);
                    $rightStatus=NewsNavigation::eventStatus((int)$right->ID);
                    $group=($rank[$leftStatus]??4)<=>($rank[$rightStatus]??4);
                    if($group!==0)return $group;
                    $direction=$leftStatus;
                }
                return ($direction==='upcoming'?strcmp($a,$b):strcmp($b,$a)) ?: ($right->ID<=>$left->ID);
            }
            return strcmp($right->post_date,$left->post_date) ?: ((int)get_post_meta($left->ID,'_sw_reference_order',true)<=>(int)get_post_meta($right->ID,'_sw_reference_order',true));
        });
        return array_map(static fn($post)=>(int)$post->ID,$posts);
    }
    public static function filterQuery(\WP_Query $query,string $type,string $variant='all',?\Elementor\Element_Base $element=null):void
    {
        // Elementor dispatches the query-ID action from pre_get_posts. The
        // read-only source lookup below must not recursively filter itself.
        if(self::$filteringQuery) { return; }
        if($type==='sw_news'&&$variant!=='all') {
            $product=self::newsState()['group']==='product';
            if(($variant==='product')!==$product){$query->set('post_type',$type);$query->set('post_status','publish');$query->set('post__in',[0]);return;}
        }
        self::$filteringQuery=true;
        try { $ids=self::matchingIds($type); }
        finally { self::$filteringQuery=false; }
        $query->set('post_type',$type); $query->set('post_status','publish');
        $query->set('post__in',$ids?:[0]); $query->set('orderby','post__in');
        $limit=max(1,(int)($query->get('posts_per_page')?:8));
        $pageKey=$element?'e-page-'.$element->get_id():'';
        $requested=$pageKey!==''?self::parameter($pageKey,self::parameter('page','1')):self::parameter('page','1');
        $page=min(max(1,(int)$requested),max(1,(int)ceil(count($ids)/$limit)));
        $query->set('paged',$page);
        if($pageKey!=='') {
            // Keep Elementor's pagination context consistent with the legacy
            // public page parameter and the clamped query result.
            $_GET[$pageKey]=(string)$page;
        }
    }
    protected function register_controls():void
    {
        $this->start_controls_section('content',['label'=>'Filter controls']);
        $this->add_control('kind',['label'=>'Content','type'=>Controls_Manager::SELECT,'default'=>'news','options'=>['news'=>'News','events'=>'Events']]);
        foreach(['search_label'=>'Search news','category_label'=>'All Categories','year_label'=>'Year','reset_label'=>'Reset']as$key=>$default) {
            $this->add_control($key,['label'=>ucwords(str_replace('_',' ',$key)),'type'=>Controls_Manager::TEXT,'default'=>$default]);
        }
        $artwork = new \Elementor\Repeater();
        $artwork->add_control('article_id', ['label'=>'News article ID','type'=>Controls_Manager::NUMBER,'min'=>1,'step'=>1]);
        $artwork->add_control('image', ['label'=>'Article image','type'=>Controls_Manager::MEDIA,'media_types'=>['image']]);
        $artwork->add_control('alt', ['label'=>'Alternative text (optional)','type'=>Controls_Manager::TEXT]);
        $this->add_control('article_artwork', ['label'=>'Missing news article images','type'=>Controls_Manager::REPEATER,'fields'=>$artwork->get_controls(),'default'=>[],'title_field'=>'Article {{{ article_id }}}','prevent_empty'=>false,'condition'=>['kind'=>'news']]);
        $this->end_controls_section();
        $this->start_controls_section('style',['label'=>'Presentation','tab'=>Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('gap',['label'=>'Gap','type'=>Controls_Manager::SLIDER,'selectors'=>['{{WRAPPER}} .news-filters'=>'--swn-filter-gap:{{SIZE}}{{UNIT}};gap:{{SIZE}}{{UNIT}};']]);
        $this->add_control('color',['label'=>'Text color','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} input,{{WRAPPER}} select'=>'color:{{VALUE}};']]);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(),['name'=>'typography','selector'=>'{{WRAPPER}} input,{{WRAPPER}} select']);
        $this->end_controls_section();
    }
    protected function render():void
    {
        $s=$this->get_settings_for_display(); $events=$s['kind']==='events'; $state=self::newsState();
        if (!$events && Brochures::isResources()) { Brochures::renderFilters($s); return; }
        $group=$events?'calendar':$state['group'];
        $action=$events?NewsNavigation::calendarUrl():NewsNavigation::url();
        echo '<form method="get" action="'.esc_url($action).'" class="news-filters'.($events?' event-filters':'').'" data-sw-editorial-filters data-swn-news-group="'.esc_attr($group).'">';
        if($events) {
            echo '<select name="status" aria-label="Event status">';
            foreach(NewsNavigation::calendarFilters() as $value=>$label) {
                echo '<option value="'.esc_attr($value).'"'.selected(NewsNavigation::state()['status'],$value,false).'>'.esc_html($label).'</option>';
            }
            echo '</select>';
        } else {
            if($group!=='latest')echo '<input type="hidden" name="category" value="'.esc_attr($group).'">';
            echo '<select name="subcategory" aria-label="Category"><option value="">'.esc_html(NewsNavigation::defaultLabel($group)).'</option>';
            foreach(NewsNavigation::subcategories($group) as $id=>$label) {
                echo '<option value="'.esc_attr($id).'"'.selected($state['category'],$id,false).'>'.esc_html($label).'</option>';
            }
            echo '</select>';
        }
        $args=['post_type'=>$events?'sw_event':'sw_news','post_status'=>'publish','numberposts'=>-1];
        if($events)$args['tax_query']=[['taxonomy'=>'sw_event_type','field'=>'slug','terms'=>[NewsNavigation::TRADE_SHOW_TERM]]];
        $years=[];
        foreach(get_posts($args) as $post) {
            $year=$events?substr((string)get_post_meta($post->ID,'event_start_datetime',true),0,4):get_the_date('Y',$post);
            if($year!=='')$years[$year]=$year;
        }
        rsort($years);
        echo '<select name="year" aria-label="Year"><option value="">'.esc_html($s['year_label']).'</option>';
        foreach($years as $year) echo '<option value="'.esc_attr($year).'"'.selected(self::parameter('year'),$year,false).'>'.esc_html($year).'</option>';
        echo '</select><div class="news-search"><input type="search" name="q" placeholder="Search" aria-label="'.esc_attr($s['search_label']).'" value="'.esc_attr($state['q']).'"><button type="submit" aria-label="'.esc_attr($s['search_label']).'"><span class="news-search-icon" aria-hidden="true"></span></button></div></form>';
    }
}
