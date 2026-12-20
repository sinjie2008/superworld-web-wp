<?php
declare(strict_types=1);

namespace Superworld\ElementorNative;

use Elementor\Modules\AtomicWidgets\PropsResolver\Props_Resolver_Context;
use Elementor\Modules\AtomicWidgets\PropsResolver\Transformer_Base;

/** Render the typed native attribute property without accepting executable HTML. */
final class NativeAttributes extends Transformer_Base
{
    public function __construct(private ?Transformer_Base $original) {}


    /** The same trusted cover data is used by PHP and the Atomic editor. */
    public static function newsPresentation(int $id): array
    {
        $generated = Context::newsCoverId($id);
        $result = ['generated' => (bool) $generated, 'background' => '', 'style' => ''];
        if (get_post_type($id) !== 'sw_news' || !has_term('product', NewsNavigation::GROUP_TAXONOMY, $id)) {
            return $result;
        }
        $radial = (int) get_post_meta($id, '_swn_news_banner_reference_wide', true);
        $art = $radial ?: $generated ?: get_post_thumbnail_id($id);
        $safeUrl = static function (int $attachment): string {
            $url = $attachment ? wp_get_attachment_image_url($attachment, 'full') : false;
            return $url ? str_replace(['"', "'", '\\', '(', ')'], ['%22','%27','%5C','%28','%29'], esc_url_raw($url, ['http','https'])) : '';
        };
        if ($src = $safeUrl($art)) {
            $result['background'] = $radial ? 'radial' : ($generated ? 'generated' : 'photo');
            $result['style'] = '--swn-news-bg:url("' . $src . '");';
            if ($radial && ($mobile = $safeUrl((int) get_post_meta($id, '_swn_news_banner_reference_mobile', true)))) {
                $result['style'] .= '--swn-news-bg-mobile:url("' . $mobile . '");';
            }
        }
        return $result;
    }

    public function transform($value, Props_Resolver_Context $context)
    {
        $attributes = [];
        foreach (is_array($value) ? $value : [] as $entry) {
            if(!is_array($entry)){continue;}
            // The render resolver has already resolved each key/value entry.
            // Accept typed input as well for direct schema-based callers.
            $pair = is_array($entry['value']??null) ? $entry['value'] : $entry;
            $name = $pair['key'] ?? '';
            $content = $pair['value'] ?? '';
            $name = is_array($name) ? ($name['value']??'') : $name;
            $content = is_array($content) ? ($content['value']??'') : $content;
            if (is_string($name) && is_string($content)) {
                $attributes[$name] = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        if (($attributes['data-sw-native'] ?? '') !== '1') {
            return $this->original?->transform($value, $context);
        }
        if(($attributes['data-swn-news-record']??'')==='1') {
            $newsId=get_the_ID();
            $terms=wp_get_post_terms($newsId,NewsNavigation::CATEGORY_TAXONOMY);
            if(has_term('product',NewsNavigation::GROUP_TAXONOMY,$newsId)) {
                $attributes['data-swn-product-news']='1';
            }
            if(!is_wp_error($terms)&&$terms) {$attributes['data-news-category']=$terms[0]->slug;}
        }
        $condition=$attributes['data-swn-show-if-field']??'';
        if(in_array($condition,['post-sku','news-empty-state','event-status','event-location','event-address'],true)&&Context::text($condition)==='') {$attributes['hidden']='hidden';}
        $urlCondition=$attributes['data-swn-show-if-url']??'';
        if($urlCondition==='event-registration'&&Context::url($urlCondition)==='') {$attributes['hidden']='hidden';}
        $newsBackground = '';
        if (isset($attributes['data-swn-news-cover'])) {
            $news = self::newsPresentation((int) (Context::post()?->ID ?? 0));
            if ($attributes['data-swn-news-cover'] === 'auto' && $news['generated']) {
                $attributes['data-swn-news-cover'] = 'generated';
            }
            if ($news['background'] !== '') {
                $attributes['data-swn-news-background'] = $news['background'];
                $newsBackground = $news['style'];
            }
        }

        $output = $newsBackground!=='' ? ['style="'.esc_attr($newsBackground).'"'] : [];
        foreach ($attributes as $name => $content) {
            if (!preg_match('/\A(?:data-[a-z][a-z0-9_-]*|aria-[a-z][a-z0-9_-]*|role|title|tabindex|hidden|download|type|name|value|disabled|width|height)\z/D', $name)) {
                continue;
            }
            if (in_array($name, ['width','height'], true) && !preg_match('/\A[1-9][0-9]{0,5}\z/D', $content)) { continue; }
            $output[] = esc_attr($name) . '="' . esc_attr($content) . '"';
        }
        return implode(' ', $output);
    }
}
