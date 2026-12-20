<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

/** Canonical News and Event Calendar routing, labels and contextual state. */
final class NewsNavigation
{
    public const CATEGORY_TAXONOMY='sw_news_category';
    public const GROUP_TAXONOMY='sw_news_group';
    public const TRADE_SHOW_TERM='exhibitions-trade-shows';
    public const TRADE_SHOW_NEWS_FILTER='trade-shows';
    public const TRADE_SHOW_NEWS_TERM='events';

    public const LATEST_PRODUCT_NEWS_FILTER='latest-product-news';
    public const LATEST_PRODUCT_NEWS_TERM='latest';

    private const TREE=[
        'latest'=>['Latest News',[]],
        'product'=>['Product News',[self::LATEST_PRODUCT_NEWS_FILTER=>'Latest Product News','releases'=>'New Product Releases','enhancements'=>'Product Enhancements','eol'=>'End-of-Life Notices']],
        'company'=>['Company News',['announcements'=>'Announcements','business'=>'Business Updates','csr'=>'Corporate Social Responsibility','corporate-events'=>'Corporate Events']],
        'calendar'=>['Event Calendar',[]],
        'resources'=>['Resources',['brochures'=>'Brochures']],
    ];
    public static function groups(): array
    {
        $out=[];
        foreach(self::TREE as $id=>[$label,$children]) {
            $term=$children ? get_term_by('slug',$id,self::CATEGORY_TAXONOMY) : false;
            $out[$id]=$term instanceof \WP_Term ? $term->name : $label;
        }
        return $out;
    }
    public static function definitions(): array { return self::TREE; }
    public static function subcategories(string $group): array
    {
        if($group==='latest'){
            $options=array_intersect_key(self::groups(),array_flip(['product','company']));
            $term=get_term_by('slug',self::TRADE_SHOW_NEWS_TERM,self::CATEGORY_TAXONOMY);
            if($term instanceof \WP_Term)$options[self::TRADE_SHOW_NEWS_FILTER]=$term->name;
            return $options;
        }
        $out=[];
        foreach(self::TREE[$group][1]??[] as $id=>$label) {
            $term=get_term_by('slug',self::categoryTerm($id),self::CATEGORY_TAXONOMY);
            $out[$id]=$term instanceof \WP_Term ? $term->name : $label;
        }
        if($group==='company'){
            $trade=self::subcategories('latest')[self::TRADE_SHOW_NEWS_FILTER]??'';
            if($trade!=='')$out[self::TRADE_SHOW_NEWS_FILTER]=$trade;
        }
        return $out;
    }
    public static function categoryTerm(string $filter): string
    {
        return match($filter){self::TRADE_SHOW_NEWS_FILTER=>self::TRADE_SHOW_NEWS_TERM,self::LATEST_PRODUCT_NEWS_FILTER=>self::LATEST_PRODUCT_NEWS_TERM,default=>$filter};
    }
    public static function defaultLabel(string $group): string
    {
        return match($group){'product'=>'All Product News','company'=>'All Company News','resources'=>'All Resources','calendar'=>'All Events',default=>'All Categories'};
    }
    public static function calendarFilters(): array { return [''=>'All Events','upcoming'=>'Upcoming Events','past'=>'Past Events']; }
    public static function param(string $name):string
    {
        return is_string($_GET[$name]??null) ? sanitize_text_field(wp_unslash($_GET[$name])) : '';
    }
    public static function normalized(string $category,string $sub):array
    {
        if($category==='events')return ['calendar',''];
        if($category===''||$category==='latest'){
            if(in_array($sub,['product','company'],true))return [$sub,''];
            if($sub===self::TRADE_SHOW_NEWS_FILTER)return ['latest',$sub];
            return ['latest',''];
        }
        if($category==='business')return ['company',isset(self::TREE['company'][1][$sub])?$sub:''];
        if(in_array($category,['announcements','csr','corporate-events'],true))return ['company',$category];
        if($category==='brochures')return ['resources','brochures'];
        if(in_array($category,['releases','enhancements','eol'],true))return ['product',$category];
        if($category==='product')$sub=match($sub){'latest'=>'enhancements','product'=>'releases',default=>$sub};
        if($category==='company'&&$sub===self::TRADE_SHOW_NEWS_FILTER)return ['company',$sub];
        if(!isset(self::TREE[$category])||$category==='calendar')return ['latest',''];
        return [$category,isset(self::TREE[$category][1][$sub])?$sub:''];
    }
    public static function state():array
    {
        [$group,$sub]=self::normalized(self::param('category'),self::param('subcategory'));
        $status=self::param('status');
        if(in_array(self::path(),['/calendar','/events/calendar','/news/event-calendar'],true)){
            $group='calendar';$sub='';
        }
        return ['group'=>$group,'subcategory'=>$sub,'category'=>$sub,'q'=>self::param('q'),'year'=>self::param('year'),'status'=>in_array($status,['upcoming','past'],true)?$status:''];
    }
    public static function url(string $group='latest',string $sub=''):string
    {
        if($group==='calendar')return self::calendarUrl($sub);
        [$group,$sub]=self::normalized($group,$sub);
        if($group==='calendar')return self::calendarUrl();
        $args=$group==='latest'?[]:['category'=>$group];
        if($sub!=='')$args['subcategory']=$sub;
        return $args?add_query_arg($args,home_url('/news/')):home_url('/news/');
    }
    public static function calendarUrl(string $status=''):string
    {
        $url=home_url('/calendar/');
        return in_array($status,['upcoming','past'],true)?add_query_arg('status',$status,$url):$url;
    }
    public static function path():string
    {
        $path=(string)wp_parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH);
        $base=rtrim((string)wp_parse_url(home_url('/'),PHP_URL_PATH),'/');
        if($base!==''&&str_starts_with($path,$base.'/'))$path=substr($path,strlen($base));
        return rtrim($path,'/');
    }
    public static function eventStatus(int $id):string
    {
        $status=(string)get_post_meta($id,'event_status',true);
        if(in_array($status,['cancelled','postponed'],true))return $status;
        $end=(string)get_post_meta($id,'event_end_datetime',true);
        if($end==='')$end=(string)get_post_meta($id,'event_start_datetime',true);
        return $end===''||$end<current_time('mysql')?'past':'upcoming';
    }
    public static function redirectLegacy():void
    {
        if(is_admin()||is_preview()||isset($_GET['elementor-preview'])||!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true))return;
        $path=self::path();$raw=self::param('category');$rawSub=self::param('subcategory');$status=self::param('status');$destination='';
        if(in_array($path,['/events/calendar','/news/event-calendar'],true)||($path==='/news'&&$raw==='events')) {
            $destination=self::calendarUrl($status);
        }elseif($path==='/news'){
            [$group,$sub]=self::normalized($raw,$rawSub);
            $canonical=$group==='latest'?'':$group;
            if($raw!==$canonical||$rawSub!==$sub||($raw===''&&array_key_exists('category',$_GET))||($rawSub===''&&array_key_exists('subcategory',$_GET))){
                $destination=self::url($group,$sub);
            }
        }
        if(!$destination)return;
        $kept=[];
        foreach(['q','year','page','sw_page'] as $key){
            $value=self::param($key);
            if($value!==''&&($key==='q'||ctype_digit($value)))$kept[$key]=$value;
        }
        if($kept)$destination=add_query_arg($kept,$destination);
        wp_safe_redirect($destination,301,'Superworld News navigation');exit;
    }
}
