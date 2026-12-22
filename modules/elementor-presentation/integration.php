<?php
/** Register the native presentation integration after its dependencies load. */
declare(strict_types=1);

namespace Superworld\ElementorNative;

use Superworld\Core\Forms\EventAppointment;

defined('ABSPATH') || exit;
Preview::register();
Styles::register();
DocumentView::register();
LoopPresentation::register();
SiteNavigation::register(__FILE__);
ButtonControls::register();
add_action('template_redirect',[NewsNavigation::class,'redirectLegacy'],0);
add_filter('request',static function(array $vars):array {
    if (NewsNavigation::path()==='/calendar') unset($vars['year']);
    return $vars;
},99);
Brochures::register(__FILE__);

add_action('wp_enqueue_scripts', static function (): void {
    wp_register_script('superworld-certificate-preview', plugins_url('assets/certificate-preview.js', __FILE__), [], (string) filemtime(__DIR__ . '/assets/certificate-preview.js'), true);
    wp_register_style('superworld-native-collections', plugins_url('assets/collections.css', __FILE__), ['superworld-elementor-native'], (string) filemtime(__DIR__ . '/assets/collections.css'));
    wp_register_script('superworld-catalog-selection', plugins_url('assets/catalog-selection.js', __FILE__),
        [], (string) filemtime(__DIR__ . '/assets/catalog-selection.js'), true);
    wp_register_script('superworld-market-systems', plugins_url('assets/market-systems.js', __FILE__),
        ['elementor-frontend', 'superworld-catalog-selection'], (string) filemtime(__DIR__ . '/assets/market-systems.js'), true);
    wp_enqueue_style('superworld-elementor-native', plugins_url('assets/native.css', __FILE__), ['superworld-website-integration'], (string) filemtime(__DIR__ . '/assets/native.css'));
    if (Styles::enabled()) { wp_enqueue_style('superworld-native-collections'); }
    wp_enqueue_script('superworld-carousel-trackpad', plugins_url('assets/carousel-trackpad.js', __FILE__), ['superworld-elementor-native'], (string) filemtime(__DIR__ . '/assets/carousel-trackpad.js'), true);
    wp_enqueue_script('superworld-elementor-native',plugins_url('assets/native.js',__FILE__),['superworld-website'],(string)filemtime(__DIR__.'/assets/native.js'),true);
    $path = DocumentView::path() ?: \Superworld\Core\Website\Website::path();
    if (in_array($path, ['/applications/automotive', '/applications/communication'], true)) {
        $script = 'superworld-application-catalog';
        wp_enqueue_script($script, plugins_url('assets/application-catalog.js', __FILE__),
            ['superworld-elementor-native', 'superworld-catalog-selection'], (string) filemtime(__DIR__ . '/assets/application-catalog.js'), true);
        wp_add_inline_script($script, 'window.SuperworldApplicationCatalog=' . wp_json_encode([
            'tree' => rest_url('superworld/v1/tree'),
            'summaries' => rest_url('superworld/v1/category-summaries'),
            'search' => home_url('/tools/spec-search/'),
            'support' => add_query_arg('type', 'technical-support', home_url('/support/')),
            'uploads' => trailingslashit(wp_get_upload_dir()['baseurl']),
        ]) . ';', 'before');
    }
    $previewId = absint($_GET['elementor-preview'] ?? 0);
    if (DocumentView::editorContextEnabled($previewId)) {
        wp_enqueue_script('superworld-native-editor-cascade', plugins_url('assets/editor-cascade.js', __FILE__),
            ['superworld-elementor-native'], (string) filemtime(__DIR__ . '/assets/editor-cascade.js'), true);
    }
}, 110);

// Atomic canvas templates resolve settings in the editor parent, separately
// from PHP frontend rendering. Use Elementor's exported extension registry.
add_action('elementor/editor/after_enqueue_scripts', static function (): void {
    $postId = absint($_GET['post'] ?? 0);
    if (!DocumentView::editorEnabled($postId)) {
        return;
    }
    wp_enqueue_script(
        'superworld-elementor-native-editor',
        plugins_url('assets/editor-attributes.js', __FILE__),
        ['elementor-v2-editor-canvas'],
        (string) filemtime(__DIR__ . '/assets/editor-attributes.js'),
        true
    );

    $newsId = DocumentView::editorNewsPreviewId($postId);
    if ($newsId) {
        wp_add_inline_script('superworld-elementor-native-editor',
            'window.SuperworldEditorNews=' . wp_json_encode(NativeAttributes::newsPresentation($newsId), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
    }

});

// Elementor exposes this registry for extensions. Limit attribute rendering to
// explicitly marked migration elements; leave every other element untouched.
add_action('elementor/atomic-widgets/settings/transformers/register', static function ($registry): void {
    $original = $registry->get('attributes');
    $registry->register('attributes', new NativeAttributes($original));
}, 100);

add_action('elementor/widgets/register', static function ($manager): void {
    if (!$manager->get_widget_types('swn-market-recommendations')) {
        $manager->register(new MarketRecommendationsWidget());
    }
    foreach (HomeCollectionWidget::definitions() as $name => $title) {
        if (!$manager->get_widget_types($name)) { $manager->register(new HomeCollectionWidget([], null, $name)); }
    }
    foreach (['swn-product-families', 'swn-product-releases'] as $name) {
        if (!$manager->get_widget_types($name)) { $manager->register(new CatalogCardsWidget([], null, $name)); }
    }
    if (!$manager->get_widget_types('swn-text-cards')) { $manager->register(new TextCardsWidget()); }
    if (!$manager->get_widget_types('swn-image-slides')) { $manager->register(new ImageSlidesWidget()); }
    if (!$manager->get_widget_types('swn-location-cards')) { $manager->register(new LocationCardsWidget()); }
    if (!$manager->get_widget_types('swn-menu-events')) { $manager->register(new MenuEventsWidget()); }
    if (!$manager->get_widget_types('swn-series-panels')) { $manager->register(new SeriesPanelsWidget()); }
    if (!$manager->get_widget_types('swn-automotive-cards')) { $manager->register(new AutomotiveCardsWidget()); }
    foreach (['swn-award-cards','swn-award-list'] as $name) {
        if (!$manager->get_widget_types($name)) { $manager->register(new AwardsWidget([], null, $name)); }
    }
    foreach (['swn-esg-pillars','swn-integrity-principles'] as $name) {
        if (!$manager->get_widget_types($name)) { $manager->register(new SustainabilityCardsWidget([], null, $name)); }
    }
    foreach (['media', 'flow'] as $kind) {
        $widget = new MediaCardsWidget([], null, $kind);
        if (!$manager->get_widget_types($widget->get_name())) { $manager->register($widget); }
    }
    foreach (QualityCardsWidget::definitions() as $name => $definition) {
        if (!$manager->get_widget_types($name)) { $manager->register(new QualityCardsWidget([], null, $name)); }
    }
    foreach (ComponentCardsWidget::definitions() as $name => $definition) {
        if (!$manager->get_widget_types($name)) { $manager->register(new ComponentCardsWidget([], null, $name, $definition)); }
    }
    foreach (FeatureWidget::definitions() as $name => $definition) {
        if (!$manager->get_widget_types($name)) {
            $manager->register(new FeatureWidget([], null, $name, $definition));
        }
    }
    foreach ([new SearchControlWidget(), new EditorialFiltersWidget(), new EventTableWidget(), new BreadcrumbWidget(), new NewsProductWidget(), new EventGalleryWidget(), new PaginationNumbersWidget()] as $widget) {
        if (!$manager->get_widget_types($widget->get_name())) { $manager->register($widget); }
    }
}, 30);

add_action('elementor/dynamic_tags/register', static function ($manager): void {
    require_once __DIR__ . '/src/ContextImageTag.php';
    $manager->register_group('superworld-native', ['title'=>'Superworld native context']);
    $manager->register(new ContextTextTag());
    $manager->register(new PostImageTag());
    $manager->register(new ProductImageTag());
    $manager->register(new HeroImageTag());
    $manager->register(new NewsCoverImageTag());
    $manager->register(new ContextUrlTag());
});

add_action('elementor/query/swn-news', static function (\WP_Query $query): void {
    EditorialFiltersWidget::filterQuery($query, 'sw_news');
});
foreach(['standard','product']as$variant) {
    add_action('elementor/query/swn-news-'.$variant,static function(\WP_Query $query,?\Elementor\Element_Base $element=null)use($variant):void {
        EditorialFiltersWidget::filterQuery($query,'sw_news',$variant,$element);
    },10,2);
}
add_action('elementor/query/swn-events', static function (\WP_Query $query): void {
    EditorialFiltersWidget::filterQuery($query, 'sw_event');
});
add_action('elementor/query/swn-featured-news',static function(\WP_Query $query):void {
    $query->set('post_type','sw_news');$query->set('post_status','publish');
    $query->set('meta_query',[['key'=>'featured','value'=>'1']]);$query->set('meta_key','priority');$query->set('orderby',['meta_value_num'=>'ASC','date'=>'DESC','ID'=>'ASC']);
});
add_action('elementor/query/swn-related-news',static function(\WP_Query $query):void {
    $query->set('post_type','sw_news');$query->set('post_status','publish');$query->set('post__not_in',[get_queried_object_id()]);
});
add_action('elementor/query/swn-news-unified', static function(\WP_Query $query,$element=null):void {
    EditorialFiltersWidget::filterQuery($query,'sw_news','all',$element instanceof \Elementor\Element_Base?$element:null);
},10,2);
add_action('elementor/query/swn-sidebar-events', static function(\WP_Query $query): void {
    EditorialFeeds::upcoming($query);
});
add_action('elementor/query/swn-archive-latest-five', static function(\WP_Query $query): void {
    EditorialFeeds::news($query, EditorialFiltersWidget::newsState()['group']==='events');
});
add_action('elementor/query/swn-global-latest-five', static function(\WP_Query $query): void {
    EditorialFeeds::news($query);
});

add_filter('elementor/frontend/the_content', static function(string $html): string {
    $path = (string) wp_parse_url(home_url('/news/'), PHP_URL_PATH);
    $encoded = str_replace('/', '&#x2F;', $path).'&#x3F;';
    $match = '~(<a\b(?=[^>]*aria-controls="e-collection-loop-layout-(?:2a75c49b|4cad63c5)")[^>]*?href=")'.preg_quote($encoded,'~').'([^"]*)"~i';
    return preg_replace_callback($match, static function(array $m): string {
        return $m[1].esc_url(home_url('/news/').'?'.html_entity_decode($m[2],ENT_QUOTES,'UTF-8')).'"';
    },$html) ?? $html;
}, 99);

add_action('wp_head', static function(): void {
    $path = rtrim((string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
    if ($path !== rtrim((string) wp_parse_url(home_url('/news/'), PHP_URL_PATH), '/') || EditorialFiltersWidget::parameter('category') !== 'events') return;
    echo '<style id="swn-event-news-logo-contain">.news-page .news-feature-carousel img[src*="-event-logo."], .news-page .news-results img[src*="-event-logo."] { object-fit: contain !important; background: #fff; }</style>';
}, 99);


add_action('wp_enqueue_scripts', static function(): void {
    wp_register_style('swn-editorial-restructure', plugins_url('assets/editorial-navigation.css',__FILE__),
        ['superworld-elementor-native'], (string)filemtime(__DIR__.'/assets/editorial-navigation.css'));
}, 112);
add_action('elementor/widgets/register', static function($manager): void {
    $manager->register(new EditorialNavigationWidget());
});

// The single-event CTA is an Elementor atomic link, outside the calendar widget.
add_filter('elementor/frontend/the_content', static function (string $html): string {
    if (!is_singular('sw_event') || !str_contains($html, 'event-detail-page')) return $html;
    $tags = new \WP_HTML_Tag_Processor($html);
    if (!$tags->next_tag(['tag_name' => 'MAIN', 'class_name' => 'event-detail-page'])) return $html;
    while ($tags->next_tag(['tag_closers' => 'visit'])) {
        if ($tags->is_tag_closer() && $tags->get_tag() === 'MAIN') break;
        if ($tags->is_tag_closer() || $tags->get_tag() !== 'A') continue;
        $href = $tags->get_attribute('href');
        if (!is_string($href) || !str_contains($href, '?')) continue;
        $url = EventAppointment::url(get_queried_object_id(), $href, detailLink: true);
        if ($url !== $href) $tags->set_attribute('href', $url);
    }
    return $tags->get_updated_html();
}, 99);

/* Unified News adjacent article pages use the same canonical URLs as the numbered links. */
add_filter('elementor/frontend/the_content', static function(string $html): string {
    if (!str_contains($html,'e-collection-loop-layout-4cad63c5')) return $html;
    if (!preg_match('~<div class="swn-page-numbers">([^<]*(?:<a\b[^>]*>[0-9]+</a>[^<]*)+)</div>~i',$html,$list)) return $html;
    preg_match_all('~<a\b([^>]*)>([0-9]+)</a>~i',$list[1],$numbered,PREG_SET_ORDER);
    $current=0;$urls=[];
    foreach ($numbered as $a) {
        if (!str_contains($a[1],'aria-controls="e-collection-loop-layout-4cad63c5"')) continue;
        if (str_contains($a[1],'aria-current="page"')) $current=(int)$a[2];
        if (preg_match('~\bhref="([^"]+)"~i',$a[1],$href)) $urls[(int)$a[2]]=$href[1];
    }
    if (!$current) return $html;
    return preg_replace_callback('~<a\b(?=[^>]*aria-controls="e-collection-loop-layout-4cad63c5")(?=[^>]*data-e-pagination="(prev|next)")([^>]*)>~i',static function(array $m)use($current,$urls):string {
        $target=$urls[$current+($m[1]==='next'?1:-1)]??'';
        if ($target==='') return $m[0];
        $attrs=preg_replace('~\s+(?:aria-disabled|tabindex)="[^"]*"~i','',$m[2]);
        if (preg_match('~\bhref="[^"]*"~i',$attrs)) $attrs=preg_replace_callback('~\bhref="[^"]*"~i',static fn()=> 'href="'.$target.'"',$attrs,1);
        else $attrs.=' href="'.$target.'"';
        return '<a'.$attrs.'>';
    },$html)??$html;
},100);

// Render only the official LinkedIn posts explicitly saved in News article content.
add_shortcode('superworld_linkedin_post', static function ($atts): string {
    $atts = shortcode_atts(['post' => '', 'collapsed' => '0', 'height' => '1100'], $atts, 'superworld_linkedin_post');
    if (!is_string($atts['post']) || !preg_match('/\A(?:activity|ugcPost):[0-9]{14,22}\z/D', $atts['post'])) {
        return '';
    }
    $urn = 'urn:li:' . $atts['post'];
    $base = 'https://www.linkedin.com';
    $src = $base . '/embed/feed/update/' . $urn . ($atts['collapsed'] === '1' ? '?collapsed=1' : '');
    $height = min(1500, max(350, absint($atts['height'])));
    return '<figure class="swn-news-linkedin-embed"><iframe src="' . esc_url($src) . '" width="960" height="' . $height . '" title="' . esc_attr__('LinkedIn post from Superworld Electronics', 'superworld-core') . '" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>'
        . '<figcaption><a href="' . esc_url($base . '/feed/update/' . $urn . '/') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View original post on LinkedIn', 'superworld-core') . '</a></figcaption></figure>';
});

// Use the shared Product News cover treatment without changing media or article content.
add_filter('body_class', static function (array $classes): array {
    $id = (int) get_queried_object_id();
    $preview = absint($_GET['elementor-preview'] ?? 0);
    $newsId = $preview ? DocumentView::editorNewsPreviewId($preview) : 0;
    if ($newsId) {
        $id = $newsId;
        if (!in_array('single-sw_news', $classes, true)) $classes[] = 'single-sw_news';
        $classes[] = 'postid-' . $newsId;
    }
    if (($newsId || is_singular('sw_news')) && $id && get_post_field('post_name', $id) !== 'radial-leaded-inductor'
        && has_term('product', NewsNavigation::GROUP_TAXONOMY, $id)) {
        $classes[] = 'swn-product-news-banner';
    }
    return $classes;
});


// Use the original, uncropped artwork for the opening and closing body images.
add_filter('elementor/widget/render_content', static function (string $html, $widget): string {
    if ($widget->get_name() !== 'theme-post-content' || !class_exists(\WP_HTML_Tag_Processor::class)) return $html;
    $post = Context::post();
    if (!$post || $post->post_type !== 'sw_news') return $html;
    $tags = new \WP_HTML_Tag_Processor($html);
    $positions = [];
    $seq = 0;
    while ($tags->next_tag('IMG')) {
        $seq++;
        $src = (string) $tags->get_attribute('src');
        $class = (string) $tags->get_attribute('class');
        if ($src === '' || str_contains($src,'placeholder') || str_contains($src,'data:')) continue;
        $attachment = preg_match('/\bwp-image-(\d+)\b/',$class,$match) ? (int)$match[1] : 0;
        if ((!$attachment || !wp_attachment_is_image($attachment)) && !str_contains($src,'/wp-content/uploads/')) continue;
        $positions[$seq] = $attachment;
    }
    if (!$positions) return $html;
    $first = array_key_first($positions);
    $last = array_key_last($positions);
    $tags = new \WP_HTML_Tag_Processor($html);
    $seq = 0;
    while ($tags->next_tag('IMG')) {
        $seq++;
        if ($seq !== $first && $seq !== $last) continue;
        if ($seq === $first) $tags->add_class('swn-news-first-body-photo');
        if ($seq === $last) $tags->add_class('swn-news-last-body-photo');
        $attachment = $positions[$seq];
        if ($attachment && wp_attachment_is_image($attachment) && ($original = wp_get_attachment_image_src($attachment,'full'))) {
            $tags->set_attribute('src',$original[0]);
            $tags->set_attribute('width',(string)$original[1]);
            $tags->set_attribute('height',(string)$original[2]);
            if ($srcset = wp_get_attachment_image_srcset($attachment,'full')) {
                $tags->set_attribute('srcset',$srcset);
                $tags->set_attribute('sizes','(max-width: 1000px) calc(100vw - 40px), 960px');
            }
        }
        if ($seq === $last) break;
    }
    return $tags->get_updated_html();
}, 30, 2);
