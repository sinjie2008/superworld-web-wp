<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

/** Authenticated, capability-checked draft assembly for complete-site review. */
final class Preview
{
    private static array $drafts=[];
    private static bool $renderingBody=false;

    public static function enabled():bool
    {
        return !is_admin() && !wp_doing_ajax() && !(defined('REST_REQUEST') && REST_REQUEST)
            && ($_GET['swn_native_review'] ?? null) === '1'
            && is_user_logged_in() && current_user_can('edit_pages')
            && self::source() > 0 && self::draft(self::source()) > 0;
    }

    public static function register():void
    {
        add_filter('superworld_core/catalog_route_urls',static function(array $urls):array{
            if(!self::enabled()){return $urls;}
            foreach($urls as$key=>$url){
                if(is_string($url)&&wp_parse_url($url,PHP_URL_HOST)===wp_parse_url(home_url('/'),PHP_URL_HOST)){
                    $urls[$key]=add_query_arg('swn_native_review','1',$url);
                }
            }
            return $urls;
        },100);
        add_filter('template_include',static function(string $template):string{
            if(!self::enabled()||!self::draft(self::source())){return $template;}
            return dirname(__DIR__).'/templates/review.php';
        },999);
        add_action('template_redirect',static function():void{
            if(!self::enabled()){return;}
            show_admin_bar(false);
            remove_action('wp_head', '_admin_bar_bump_cb');
            remove_action('wp_head', 'wp_admin_bar_header');
            if(!defined('DONOTCACHEPAGE')){define('DONOTCACHEPAGE',true);}
            if (self::newRoute(self::source()) !== '') { status_header(200); }
            nocache_headers();header('X-Superworld-Native-Review: 1');
        },20);
        add_filter('redirect_canonical', static function ($redirect) {
            return self::enabled() && self::newRoute(self::source()) !== '' ? false : $redirect;
        });
        add_filter('wp_robots',static function(array $robots):array{
            if(self::enabled()){$robots['noindex']=true;$robots['nofollow']=true;}return $robots;
        });
        add_filter('the_content',[self::class,'body'],100);
        add_action('wp_enqueue_scripts',static function():void{
            if(!self::enabled()){return;}
            wp_dequeue_style('admin-bar');
            wp_dequeue_script('admin-bar');
            Styles::enqueueDocuments([self::draft(self::templateSource('header')),self::draft(self::templateSource('footer')),self::draft(self::source()),self::draft(get_queried_object_id())]);
        },120);
    }

    /**
     * Resolve review lineage from the configured template, not installation IDs.
     * Prefer a draft of the current assignment; otherwise keep its recorded
     * historical source available for authenticated review.
     */
    public static function templateSource(string $role): int
    {
        $documents = get_option('superworld_website_documents', []);
        $id = is_array($documents) ? absint($documents['templates'][$role] ?? 0) : 0;
        if (!$id || get_post_type($id) !== 'elementor_library' || get_post_status($id) !== 'publish') {
            return 0;
        }
        if (is_user_logged_in() && current_user_can('edit_pages') && self::draft($id)) {
            return $id;
        }
        $source = absint(get_post_meta($id, '_swn_source_document', true));
        return $source && get_post_type($source) === 'elementor_library' ? $source : $id;
    }

    public static function source():int
    {
        $path=\Superworld\Core\Website\Website::path();
        if($path==='/news'){return self::templateSource('news-archive');}if($path==='/events'){return self::templateSource('events-archive');}
        if(is_singular('sw_news')){return self::templateSource('news-single');}if(is_singular('sw_event')){return self::templateSource('event-single');}
        if(is_page()){return get_queried_object_id();}
        if (is_404() && str_starts_with($path, '/applications/') && is_user_logged_in()) {
            $candidate = get_page_by_path(ltrim($path, '/'), OBJECT, 'page');
            if ($candidate && self::newRoute($candidate->ID) === $path) { return $candidate->ID; }
        }
        $route=\Superworld\Core\Website\Website::catalogRoutes()[$path]??null;
        return $route ? self::templateSource(($route['type'] ?? '') === 'series' ? 'product-series' : 'product-family') : 0;
    }

    public static function newRoute(int $id): string
    {
        if ($id <= 0 || get_post_type($id) !== 'page' || get_post_status($id) !== 'draft'
            || !current_user_can('edit_post', $id)) {
            return '';
        }
        $path = get_post_meta($id, '_swn_review_new_route', true);
        return is_string($path) && str_starts_with($path, '/applications/')
            && $path === '/' . get_page_uri($id) ? $path : '';
    }

    public static function draft(int $source):int
    {
        if(!$source){return 0;}
        if (self::newRoute($source) !== '') { return $source; }
        if(isset(self::$drafts[$source])){return self::$drafts[$source];}
        $posts=get_posts(['post_type'=>['page','elementor_library','sw_news','sw_event'],'post_status'=>'draft','numberposts'=>1,'fields'=>'ids','meta_query'=>[['key'=>'_swn_source_document','value'=>$source],['relation'=>'OR',['key'=>'_swn_verification_only','compare'=>'NOT EXISTS'],['key'=>'_swn_verification_only','value'=>'1','compare'=>'!=']]]]);
        $draft=$posts?(int)$posts[0]:0;
        self::$drafts[$source]=$draft&&current_user_can('edit_post',$draft)?$draft:0;
        return self::$drafts[$source];
    }

    public static function render(int $source):string
    {
        $draft=self::draft($source);
        if(!$draft){return '';}
        $frontend = \Elementor\Plugin::$instance->frontend;
        $markup = (string) (get_the_ID() === $draft && self::newRoute($draft) !== ''
            ? $frontend->get_builder_content($draft, true)
            : $frontend->get_builder_content_for_display($draft, true));
        return self::enabled()?self::reviewLinks($markup):$markup;
    }

    /** Keep public links inside this authenticated draft review. */
    private static function reviewLinks(string $markup):string
    {
        $site=rtrim(home_url('/'),'/');
        $processor=new \WP_HTML_Tag_Processor($markup);
        while($processor->next_tag(['tag_name'=>'A'])){
            $url=$processor->get_attribute('href');
            if(!is_string($url)||!($url===$site||str_starts_with($url,$site.'/')||str_starts_with($url,$site.'?')||str_starts_with($url,$site.'#'))){continue;}
            $path=substr((string)wp_parse_url($url,PHP_URL_PATH),strlen((string)wp_parse_url($site,PHP_URL_PATH)));
            if(preg_match('~(?:^/wp-(?:admin|content|includes|json|login)(?:/|\\.|$)|\\.[a-z0-9]{1,8}(?:/|$))~i',$path)) {continue;}
            $processor->set_attribute('href',add_query_arg('swn_native_review','1',$url));
        }
        return $processor->get_updated_html();
    }

    public static function body(string $content):string
    {
        if(!self::enabled()||self::$renderingBody){return $content;}
        $post=Context::post();
        if(!$post||!in_array($post->post_type,['sw_news','sw_event'],true)||!self::draft($post->ID)){return $content;}
        self::$renderingBody=true;
        try{return self::render($post->ID);}finally{self::$renderingBody=false;}
    }
}
