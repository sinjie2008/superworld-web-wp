<?php
declare(strict_types=1);

namespace Superworld\ElementorNative;

use Superworld\Core\Api\AssetUrl;
use Superworld\Core\Website\Website;
use Superworld\Core\Core\Plugin;

/** Read-only bindings to existing WordPress content and the Core catalog adapter. */
final class Context
{
    public const ENGINEERING_IMAGE_FIELDS = [
        'performance_curve_1_image', 'performance_curve_2_image', 'performance_curve_3_image',
        'performance_curve_4_image', 'performance_curve_5_image', 'performance_curve_6_image',
        'physical_configuration_drawing', 'physical_dimension_drawing', 'physical_pcb_layout',
        'tape_drawing', 'solder_reflow_profile',
    ];
    private static array $details = [];
    private static array $summaries = [];
    private static array $categories = [];
    private static ?array $landing = null;

    public static function post():?\WP_Post
    {
        $post=get_post();$queried=get_queried_object();
        if($queried instanceof \WP_Post&&$post&&($post->post_type==='elementor_library'||get_post_meta($post->ID,'_swn_source_document',true))) {return $queried;}
        return $post;
    }

    public static function product(): array
    {
        $routes=Website::catalogRoutes();$path=Website::path();
        if(isset($routes[$path])) { return $routes[$path]; }
        $documentId=get_queried_object_id();
        // Elementor builds legacy widget markup in the editor parent and
        // resolves Atomic dynamic tags over authenticated AJAX. Neither request
        // has the public catalog URL. Reuse the authorized document's saved
        // preview route instead of allowing the catalog widget to fall back.
        $editorRequest = false;
        if (is_admin() && (!wp_doing_ajax() || doing_action('wp_ajax_elementor_ajax'))) {
            $renderingTags = wp_doing_ajax() && did_action('elementor/dynamic_tags/before_render') > did_action('elementor/dynamic_tags/after_render');
            $elementor = class_exists(\Elementor\Plugin::class) ? \Elementor\Plugin::$instance : null;
            $renderingEditor = (bool) $elementor?->editor?->is_edit_mode();
            $editorDocument = $renderingTags ? (int) get_the_ID() : (int) ($elementor?->documents?->get_current()?->get_main_id() ?? $documentId);
            if (($renderingTags || $renderingEditor) && DocumentView::editorEnabled($editorDocument)) {
                $documentId = $editorDocument;
                $editorRequest = true;
            }
        }
        if($documentId&&current_user_can('edit_post',$documentId)
            &&($editorRequest||get_post_status($documentId)==='draft'||(isset($_GET['elementor-preview'])&&DocumentView::isLive($documentId)))) {
            $preview=get_post_meta($documentId,'_swn_preview_route',true);
            if(is_string($preview)&&isset($routes[$preview])) {
                $requested = $_GET['swn_catalog_preview'] ?? null;
                if (get_post_status($documentId) === 'draft' && DocumentView::editorEnabled($documentId)
                    && is_string($requested) && strlen($requested) <= 1024) {
                    $requested = wp_unslash($requested);
                    if (($routes[$requested]['type'] ?? null) === $routes[$preview]['type']) {
                        $preview = $requested;
                    }
                }
                return $routes[$preview];
            }
        }
        return [];
    }

    public static function detail(): array
    {
        $node = self::product()['node'] ?? [];
        $path = $node['path'] ?? '';
        if ($path === '' || ($node['type'] ?? '') !== 'series') { return []; }
        if (!isset(self::$details[$path])) {
            $result = Plugin::api()->request('series', ['path'=>$path]);
            self::$details[$path] = !is_wp_error($result) && ($result['resource']['path']??'')===$path ? $result : [];
        }
        return self::$details[$path];
    }

    public static function text(string $field): string
    {
        $post = self::post();
        $article = $post ? get_post_meta($post->ID,'_sw_reference_article',true) : [];
        $article = is_array($article) ? $article : [];
        $node = str_starts_with($field,'product-') ? (self::product()['node'] ?? []) : [];
        $value = match ($field) {
            'post-title'=>get_the_title($post),
            // Core editorial cards bind the saved summary, including an empty
            // summary. WordPress' generated body excerpt changes that contract.
            'post-excerpt'=>$post?->post_excerpt ?? '',
            'post-news-preview'=>wp_trim_words(wp_strip_all_tags($post?->post_excerpt ?? '',true),20,'…'),
            'post-date'=>$post ? get_the_date('j F Y',$post) : '',
            'post-date-numeric'=>$post ? get_the_date('d/m/Y',$post) : '',
            'post-category'=>self::termLabel($post?->ID ?? 0),
            'post-sku'=>(string)($article['sku']??''),
            'post-dimensions'=>(string)($article['dimensions']??''),
            'post-product-category'=>(string)($article['productCategory']??self::termLabel($post?->ID??0)),
            'hero-title'=>$post ? (get_post_meta($post->ID,'hero_title',true) ?: get_the_title($post)) : '',
            'hero-intro'=>self::introduction($post),
            'catalog-introduction'=>self::catalogIntroduction(),
            'event-venue'=>$post ? get_post_meta($post->ID,'event_venue',true) : '',
            'event-booth'=>$post ? get_post_meta($post->ID,'event_booth',true) : '',
            'event-address'=>$post ? get_post_meta($post->ID,'event_address',true) : '',
            'event-location'=>$post ? get_post_meta($post->ID,'event_location',true) : '',
            'event-status'=>self::eventStatus($post?->ID??0),
            'event-start'=>self::eventDate($post?->ID??0,'event_start_datetime'),
            'event-start-month'=>mb_strtoupper(self::eventDate($post?->ID??0,'event_start_datetime','M')),
            'event-start-day'=>self::eventDate($post?->ID??0,'event_start_datetime','j'),
            'event-end'=>self::eventDate($post?->ID??0,'event_end_datetime'),
            'event-date-range'=>self::eventDateRange($post?->ID??0),
            'product-name'=>(string)($node['name']??''),
            'product-description'=>self::productDescription($node),
            'product-path'=>(string)($node['path']??''),
            'product-group'=>self::productGroup(),
            'product-category'=>self::productCategory(),
            'product-family'=>self::productFamily(),
            'product-type'=>self::summaryText('series_product_type'),
            'product-test-frequency'=>self::summaryText('series_test_frequency'),
            'product-spq'=>self::productMetadata('series_spq_per_reel'),
            'product-operating-temperature'=>self::productMetadata('environment_operating_temperature') ?: self::productMetadata('series_operating_temperature'),
            'product-electrical-label'=>self::electrical()['label'],
            'product-electrical-range'=>self::electrical()['value'],
            'product-current-range'=>self::range('acf.irms'),
            'product-resistance-range'=>self::range('acf.dcr'),
            'product-length-range'=>self::range('acf.length'),
            'product-width-range'=>self::range('acf.width'),
            'product-height-range'=>self::range('acf.height'),
            'product-pdf-label'=>self::url('product-pdf')!==''?'Download Datasheet':'Unavailable',
            'news-empty-state'=>EditorialFiltersWidget::matchingIds('sw_news')?'':'No news matches your filters.',
            default=>'',
        };
        return is_scalar($value) ? (string)$value : '';
    }

    private static function introduction(?\WP_Post $post):string
    {
        if(!$post){return '';}
        $source = (int) get_post_meta($post->ID, '_swn_source_document', true);
        if ($post->post_type === 'page' && ($post->post_name === 'products'
            || ($source > 0 && get_post_field('post_name', $source) === 'products'))) {
            return (string) (self::landing()['content']['products_landing_introduction'] ?? '');
        }
        $intro=trim((string)get_post_meta($post->ID,'hero_intro',true));
        return $intro!==''?$intro:trim($post->post_excerpt);
    }

    public static function url(string $field):string
    {
        $postId=self::post()?->ID??0;
        if($field==='news-link') {return has_term('brochures','sw_news_category',$postId)?self::url('resource-file'):(get_permalink($postId)?:'');}
        if($field==='product-pdf') {
            return AssetUrl::resolve(self::detail()['media']['series_product_spec'] ?? '');
        }
        $value=get_post_meta($postId,$field==='resource-file'?'news_file':'event_registration_url',true);
        if(is_numeric($value)) { $value=wp_get_attachment_url((int)$value); }
        $url=is_string($value)?esc_url_raw($value,['http','https']):'';
        return $url!==''?$url:($field==='resource-file'?(get_permalink($postId)?:''):'');
    }

    private static function productCategory():string
    {
        $breadcrumb=self::detail()['breadcrumb']??[];
        return count($breadcrumb)>1?(string)$breadcrumb[count($breadcrumb)-2]['name']:'';
    }

    private static function productFamily(): string
    {
        return (string) (self::detail()['breadcrumb'][1]['name'] ?? '');
    }

    private static function catalogIntroduction(): string
    {
        $node = self::product()['node'] ?? [];
        if (($node['type'] ?? '') === 'category') {
            $content = self::category($node['path'])['content'] ?? [];
            if ($node['path'] === 'general-products/magnetic-components') {
                return (string) (($content['category_banner_description'] ?? '') ?: ($content['category_introduction'] ?? ''));
            }
            return (string) ($content['category_introduction'] ?? '');
        }
        return self::introduction(self::post());
    }

    private static function landing(): array
    {
        if (self::$landing === null) {
            $result = Plugin::api()->request('landing');
            self::$landing = is_wp_error($result) ? [] : $result;
        }
        return self::$landing;
    }

    private static function category(string $path): array
    {
        if ($path === '') {
            return [];
        }
        if (!isset(self::$categories[$path])) {
            $result = Plugin::api()->request('category', ['path' => $path]);
            self::$categories[$path] = !is_wp_error($result) && ($result['resource']['path'] ?? '') === $path ? $result : [];
        }
        return self::$categories[$path];
    }

    public static function range(string $key): string
    {
        $summary = self::summary();
        $dimension = match ($key) {
            'acf.length' => 'length',
            'acf.width' => 'width',
            'acf.height' => 'height',
            default => '',
        };
        $field = $dimension !== '' ? ($summary['dimensions'][$dimension] ?? []) : ($summary['specifications'][$key] ?? []);
        return ($field['status'] ?? '') === 'available' && !empty($field['display']) ? $field['display'] : 'Unavailable';
    }

    private static function summary(): array
    {
        $path = self::product()['node']['path'] ?? '';
        if ($path === '') {
            return [];
        }
        if (!isset(self::$summaries[$path])) {
            $result = Plugin::api()->request('summary', ['path' => $path]);
            self::$summaries[$path] = !is_wp_error($result) && ($result['series']['path'] ?? '') === $path ? $result : [];
        }
        return self::$summaries[$path];
    }

    private static function summaryText(string $key): string
    {
        foreach (self::summary()['specificationSummary'] ?? [] as $item) {
            if (($item['key'] ?? '') === $key && ($item['status'] ?? '') === 'available') {
                return (string) ($item['display'] ?? '');
            }
        }
        return '';
    }

    private static function productMetadata(string $key): string
    {
        foreach (self::detail()['metadata'] ?? [] as $entry) {
            if (($entry['key'] ?? '') === $key && is_scalar($entry['value'] ?? null)) {
                return trim((string) $entry['value']);
            }
        }
        return '';
    }

    public static function seriesMetadataValue(string $key): ?string
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $key)) { return null; }
        foreach (self::detail()['metadata'] ?? [] as $entry) {
            if (($entry['key'] ?? '') !== $key || !is_scalar($entry['value'] ?? null)) { continue; }
            $value = trim((string) $entry['value']);
            return $value !== '' ? $value : null;
        }
        return null;
    }

    private static function electrical():array
    {
        foreach (['acf.impedance' => 'Impedance Range', 'acf.inductance' => 'Inductance Range', 'acf.power' => 'Power Range', 'acf.irms' => 'IRMS Range'] as $key => $label) {
            $value = self::range($key);
            if($value!=='Unavailable') { return ['label'=>$label,'value'=>$value]; }
        }
        return ['label'=>'Electrical Range','value'=>'Unavailable'];
    }

    public static function termLabel(int $id): string
    {
        $taxonomy = get_post_type($id)==='sw_event' ? 'sw_event_type' : 'sw_news_category';
        $terms = wp_get_post_terms($id,$taxonomy);
        if($taxonomy==='sw_news_category' && class_exists(NewsNavigation::class) &&
           NewsNavigation::path()==='/news' && NewsNavigation::state()['subcategory']===NewsNavigation::TRADE_SHOW_NEWS_FILTER && !is_wp_error($terms)) {
            foreach($terms as $term) if($term->slug===NewsNavigation::TRADE_SHOW_NEWS_TERM)return $term->name;
        }
        if ($taxonomy === NewsNavigation::CATEGORY_TAXONOMY && !is_wp_error($terms)
            && has_term('product', NewsNavigation::GROUP_TAXONOMY, $id)) {
            foreach ($terms as $term) {
                if ($term->slug === NewsNavigation::LATEST_PRODUCT_NEWS_TERM) return $term->name;
            }
        }
        // Broad Product News entries have no release/enhancement/EOL category.
        // Use their real group as the display badge without changing the filters.
        if (!$terms && $taxonomy === 'sw_news_category'
            && has_term('product', 'sw_news_group', $id)) {
            $group = get_term_by('slug', 'product', 'sw_news_group');
            return $group instanceof \WP_Term ? $group->name : __('Product News', 'superworld-core');
        }
        return !is_wp_error($terms) && $terms ? $terms[0]->name : '';
    }

    private static function newsArchiveDocumentId(): int
    {
        if (Website::path() !== '/news') { return 0; }
        $source = Preview::templateSource('news-archive');
        if ($source && Preview::enabled() && Preview::source() === $source) {
            $draft = Preview::draft($source);
            return $draft > 0 && DocumentView::editorEnabled($draft)
                && (int) get_post_meta($draft, '_swn_source_document', true) === $source ? $draft : 0;
        }
        $editorId = absint($_GET['elementor-preview'] ?? 0);
        if ($source && $editorId > 0 && $editorId === Preview::draft($source)
            && (int) get_post_meta($editorId, '_swn_source_document', true) === $source
            && DocumentView::editorEnabled($editorId)) {
            return $editorId;
        }
        $documents = get_option('superworld_website_documents', []);
        $archiveId = is_array($documents) ? absint($documents['templates']['news-archive'] ?? 0) : 0;
        if (DocumentView::isLive($archiveId) && get_post_type($archiveId) === 'elementor_library'
            && get_post_status($archiveId) === 'publish'
            && get_post_meta($archiveId, '_elementor_template_type', true) === 'archive') {
            return $archiveId;
        }
        if (!$source) { return 0; }
        $live = get_posts([
            'post_type' => 'elementor_library', 'post_status' => 'publish', 'numberposts' => 2,
            'fields' => 'ids', 'meta_query' => [
                ['key' => '_swn_source_document', 'value' => $source],
                ['key' => '_swn_native_live', 'value' => '1'],
            ],
        ]);
        $live = array_values(array_filter(array_map('absint', $live), static fn(int $id): bool => DocumentView::isLive($id)));
        return count($live) === 1 ? $live[0] : 0;
    }

    private static function editorialArtwork(int $postId): array
    {
        if (!$postId || get_post_type($postId) !== 'sw_news') { return []; }
        $documentId = self::newsArchiveDocumentId();
        if (!$documentId) { return []; }
        $raw = get_post_meta($documentId, '_elementor_data', true);
        $tree = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($tree)) { return []; }
        $find = static function (array $nodes) use (&$find, $postId): array {
            foreach ($nodes as $node) {
                if (($node['widgetType'] ?? '') === 'swc-v4-editorial-filters'
                    && ($node['settings']['kind'] ?? 'news') === 'news') {
                    foreach (is_array($node['settings']['article_artwork'] ?? null) ? $node['settings']['article_artwork'] : [] as $row) {
                        if (!is_array($row) || absint($row['article_id'] ?? 0) !== $postId) { continue; }
                        $image = is_array($row['image'] ?? null) ? $row['image'] : [];
                        $attachmentId = absint($image['id'] ?? 0);
                        $url = $attachmentId ? wp_get_attachment_image_url($attachmentId, 'full') : false;
                        if (!$url || !wp_attachment_is_image($attachmentId)) { return []; }
                        $alt = sanitize_text_field((string) ($row['alt'] ?? ''));
                        if ($alt === '') { $alt = (string) get_post_meta($attachmentId, '_wp_attachment_image_alt', true); }
                        // Atomic image props use attachment metadata whenever an ID is present.
                        // Keep the editable media ID in the repeater, but pass this resolved
                        // archive fallback as a URL so its per-article alt remains authoritative.
                        return ['url' => $url, 'alt' => $alt];
                    }
                }
                $found = $find($node['elements'] ?? []);
                if ($found) { return $found; }
            }
            return [];
        };
        return $find($tree);
    }

    public static function newsCoverId(int $postId): int
    {
        if (get_post_type($postId) !== 'sw_news' || !has_term('product','sw_news_group',$postId)) return 0;
        $id = (int) get_post_meta($postId,'_swn_news_cover_attachment',true);
        return $id > 0 && wp_attachment_is_image($id) ? $id : 0;
    }

    public static function image(string $field, string $fallback = ''): array
    {
        if ($field === 'product-image') {
            $detail = self::detail();
            $source = $detail['media']['series_product_image'] ?? '';
            return ['id' => AssetUrl::attachment($source), 'url' => AssetUrl::managed($source),
                'alt' => $detail['mediaDetails']['series_product_image']['alt'] ?? self::text('product-name')];
        }
        if (in_array($field, ['catalog-hero-desktop', 'catalog-hero-mobile'], true)) {
            $node = self::product()['node'] ?? [];
            $category = ($node['type'] ?? '') === 'category';
            $owner = $category ? self::category($node['path']) : self::landing();
            $prefix = $category ? 'category_hero_' : 'products_landing_hero_';
            $slot = $prefix . ($field === 'catalog-hero-mobile' ? 'mobile_' : '') . 'image_media_id';
            $source = $owner['media'][$slot] ?? '';
            $url = AssetUrl::managed($source);
            if ($field === 'catalog-hero-mobile' && $url === '' && ($node['path'] ?? '') === 'general-products/magnetic-components') {
                $source = $owner['media']['category_hero_image_media_id'] ?? '';
                $url = AssetUrl::managed($source);
            }
            return ['id' => AssetUrl::attachment($source), 'url' => $url ?: esc_url_raw($fallback, ['http', 'https']),
                'alt' => (string) ($owner['content'][$prefix . 'image_alt'] ?? $node['name'] ?? '')];
        }
        if (in_array($field, self::ENGINEERING_IMAGE_FIELDS, true)) {
            $detail = self::detail();
            $media = $detail['mediaDetails'][$field] ?? [];
            $source = $detail['media'][$field] ?? '';
            if (!self::validEngineeringImage($detail, $field)
                || ($field === 'physical_pcb_layout' && self::engineeringImagesShare('physical_pcb_layout', 'physical_dimension_drawing', $detail))) {
                return ['id' => 0, 'url' => '', 'alt' => ''];
            }
            return ['id' => AssetUrl::attachment($source), 'url' => AssetUrl::managed($source),
                'alt' => (string) ($media['alt'] ?? $media['filename'] ?? '')];
        }
        $postId=self::post()?->ID??0;
        if ($field === 'news-cover-image') {
            $cover = self::newsCoverId($postId);
            if ($cover && ($url=wp_get_attachment_image_url($cover,'full'))) {
                return ['id'=>$cover,'url'=>$url,'alt'=>(string)get_post_meta($cover,'_wp_attachment_image_alt',true)];
            }
            $field = 'post-image';
        }
        $requestPath = rtrim((string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
        if ($field === 'post-image' && $requestPath === rtrim((string) wp_parse_url(home_url('/news/'), PHP_URL_PATH), '/')
            && get_post_type($postId) === 'sw_news' && EditorialFiltersWidget::newsState()['group'] === 'events') {
            $event = (int) get_post_meta($postId, '_swn_tradeshow_logo_event', true);
            $logo = $event && get_post_meta($event, '_swn_logo_only_image', true) === 'logo' ? get_post_thumbnail_id($event) : 0;
            if ($logo && ($url = wp_get_attachment_image_url($logo, 'full'))) {
                return ['url'=>$url,'alt'=>(string) get_post_meta($logo,'_wp_attachment_image_alt',true)];
            }
            return ['url'=>'','alt'=>''];
        }
        $id = $field==='hero-image' ? get_post_meta($postId,'hero_image',true) : get_post_thumbnail_id($postId);
        if (is_numeric($id) && $id && ($url=wp_get_attachment_image_url((int)$id,'full'))) {
            return ['url'=>$url,'alt'=>(string)get_post_meta((int)$id,'_wp_attachment_image_alt',true)];
        }
        if ($field === 'post-image') {
            $artwork = self::editorialArtwork($postId);
            if ($artwork) { return $artwork; }
        }
        return ['url'=>$fallback ?: Website::assetUrl().'/media/placeholder-300x220.svg','alt'=>get_the_title($postId)];
    }

    /** True only when both current-series image fields resolve to the same validated image. */
    public static function engineeringImagesShare(string $field, string $otherField, ?array $detail = null): bool
    {
        if (!in_array($field, self::ENGINEERING_IMAGE_FIELDS, true)
            || !in_array($otherField, self::ENGINEERING_IMAGE_FIELDS, true)) {
            return false;
        }
        $detail ??= self::detail();
        if (!self::validEngineeringImage($detail, $field) || !self::validEngineeringImage($detail, $otherField)) {
            return false;
        }
        $first = AssetUrl::resolve($detail['media'][$field] ?? null);
        $second = AssetUrl::resolve($detail['media'][$otherField] ?? null);
        if ($first === '' || $second === '') {
            return false;
        }
        if ($first === $second) {
            return true;
        }
        $firstAttachment = AssetUrl::attachment($detail['media'][$field] ?? null);
        $secondAttachment = AssetUrl::attachment($detail['media'][$otherField] ?? null);
        return $firstAttachment > 0 && $firstAttachment === $secondAttachment;
    }

    private static function validEngineeringImage(array $detail, string $field): bool
    {
        $mimeType = strtolower((string) ($detail['mediaDetails'][$field]['mimeType'] ?? ''));
        return in_array($mimeType, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'image/bmp'], true)
            && AssetUrl::resolve($detail['media'][$field] ?? null) !== '';
    }

    public static function catalogFamily(): string
    {
        $parts = explode('/', (string) (self::product()['node']['path'] ?? ''));
        return match ($parts[1] ?? '') {
            'emc-components', 'automotive-emc-components' => 'emc',
            'magnetic-components', 'automotive-magnetic-components' => 'magnetic',
            'transformer' => 'transformer',
            'wireless-power-transfer', 'automotive-wireless-power-transfer' => 'wireless',
            default => '',
        };
    }

    private static function eventDateRange(int $id):string
    {
        $start=self::eventDate($id,'event_start_datetime');$end=self::eventDate($id,'event_end_datetime');
        return $start!==''&&$end!==''?$start.' – '.$end:$start;
    }

    private static function eventStatus(int $id):string
    {
        $override=(string)get_post_meta($id,'event_status',true);
        if(in_array($override,['cancelled','postponed'],true)){return ucfirst($override);}
        if(in_array($override,['upcoming','ongoing'],true)){return 'Upcoming';}
        if(in_array($override,['past','completed'],true)){return 'Past';}
        $end=(string)get_post_meta($id,'event_end_datetime',true);
        if($end===''){$end=(string)get_post_meta($id,'event_start_datetime',true);}
        return $end===''?'':($end<current_time('mysql')?'Past':'Upcoming');
    }

    private static function eventDate(int $id, string $key, string $format = 'j F Y'): string
    {
        $value = get_post_meta($id,$key,true);
        $date = is_string($value) && $value!=='' ? date_create_immutable($value,wp_timezone()) : false;
        return $date ? wp_date($format,$date->getTimestamp()) : '';
    }

    private static function productGroup(): string
    {
        $root = explode('/', self::product()['node']['path'] ?? '', 2)[0];
        $group = $root === 'automotive-products' ? 'automotive' : 'general';
        return (string) (Website::catalogRoutes()['/products/' . $group]['node']['name'] ?? '');
    }

    private static function productDescription(array $node): string
    {
        foreach (self::detail()['metadata']??[] as $entry) {
            if (($entry['key']??'')==='series_notes' && is_string($entry['value']??null) && trim($entry['value'])!=='') { return $entry['value']; }
        }
        if (($node['type'] ?? '') === 'category') {
            $content = self::category((string) ($node['path'] ?? ''))['content'] ?? [];
            return (string) (($content['category_banner_description'] ?? '') ?: ($content['category_introduction'] ?? ''));
        }
        return '';
    }
}
