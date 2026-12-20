<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Superworld\Core\Website\Website;

final class Brochures
{
    public static function isResources(): bool
    {
        return !is_admin() && Website::path() === '/news'
            && NewsNavigation::state()['group'] === 'resources';
    }
    public static function parameter(string $key): string
    {
        return is_string($_GET[$key] ?? null) ? sanitize_text_field(wp_unslash($_GET[$key])) : '';
    }
    private static function libraryId(): int
    {
        $id = (int)(get_page_by_path('brochures')->ID ?? 0);
        return $id && get_post_status($id) === 'publish' && get_post_meta($id, '_swn_brochure_library', true) === '1' ? $id : 0;
    }
    public static function renderLibrary(): void
    {
        $id = self::libraryId();
        if (!$id) return;
        if (!self::isResources()) {
            if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
                echo '<p>Brochures are managed on the Brochures page and appear under Resources.</p>';
            }
            return;
        }
        $html = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display($id, true);
        if (!str_contains($html, '<article class="swn-brochure-card"')) {
            echo '<p class="swn-brochure-no-results" role="status">No brochures match your filters.</p>';
            return;
        }
        echo $html;
    }
    public static function matches(string $title, int $pdf): bool
    {
        if (!self::isResources()) return true;
        $search = trim(self::parameter('q'));
        $year = self::parameter('year');
        return ($search === '' || mb_stripos($title, $search) !== false)
            && ($year === '' || get_the_date('Y', $pdf) === $year);
    }
    public static function renderFilters(array $settings): void
    {
        $id = self::libraryId();
        $tree = $id ? json_decode((string)get_post_meta($id,'_elementor_data',true),true) : [];
        $years = [];
        $walk = static function(array $elements) use (&$walk,&$years): void {
            foreach ($elements as $element) {
                if (($element['widgetType'] ?? '') === 'swn-brochure-card') {
                    $year = get_the_date('Y', (int)($element['settings']['pdf']['id']??0));
                    if ($year) $years[$year] = $year;
                }
                $walk($element['elements']??[]);
            }
        };
        $walk($tree?:[]); rsort($years);
        echo '<form method="get" action="'.esc_url(home_url('/news/')).'" class="news-filters" data-swn-news-group="resources" data-swn-brochure-filters>';
        echo '<input type="hidden" name="category" value="resources"><select name="subcategory" aria-label="Category"><option value="">'.esc_html(NewsNavigation::defaultLabel('resources')).'</option>';
        foreach(NewsNavigation::subcategories('resources') as $slug=>$label) echo '<option value="'.esc_attr($slug).'"'.selected(self::parameter('subcategory'),$slug,false).'>'.esc_html($label).'</option>';
        echo '</select>';
        echo '<select name="year" aria-label="Year added"><option value="">'.esc_html($settings['year_label']).'</option>';
        foreach ($years as $year) echo '<option value="'.esc_attr($year).'"'.selected(self::parameter('year'),$year,false).'>'.esc_html($year).'</option>';
        echo '</select><div class="news-search"><input type="search" name="q" placeholder="Search" aria-label="Search brochures" value="'.esc_attr(self::parameter('q')).'"><button type="submit" aria-label="Search brochures"><span class="news-search-icon" aria-hidden="true"></span></button></div></form>';
    }
    public static function register(string $pluginFile): void
    {
        add_action('wp_enqueue_scripts', static function () use ($pluginFile): void {
            $base = dirname($pluginFile).'/assets/';
            wp_register_style('swn-brochures',plugins_url('assets/brochures.css',$pluginFile),[],(string)filemtime($base.'brochures.css'));
            wp_register_script('swn-brochures',plugins_url('assets/brochures.js',$pluginFile),[],(string)filemtime($base.'brochures.js'),true);
            if (is_page('brochures') || self::isResources()) {
                wp_enqueue_style('swn-brochures'); wp_enqueue_script('swn-brochures');
            }
        },110);
        add_action('elementor/widgets/register',static function($manager): void {
            $manager->register(new BrochureCardWidget());
            $manager->register(new BrochureLibraryWidget());
        },31);
        add_filter('body_class',static function(array $classes): array {
            if (self::isResources() && self::libraryId()) $classes[]='swn-news-resources';
            return $classes;
        });
        add_filter('elementor/frontend/widget/should_render', static function(bool $show, \Elementor\Widget_Base $widget): bool {
            if ($widget->get_name() === 'swn-brochure-library' && !self::isResources()
                && !\Elementor\Plugin::$instance->editor->is_edit_mode()) return false;
            if ($widget->get_name() === 'swn-brochure-card' && self::isResources()) {
                $s = $widget->get_settings_for_display();
                return $show && self::matches((string)($s['title']??''),absint($s['pdf']['id']??0));
            }
            return $show;
        },30,2);
        foreach (['e-div-block','e-paragraph'] as $kind) {
            add_filter('elementor/frontend/'.$kind.'/should_render', static function(bool $show, \Elementor\Element_Base $element): bool {
                if (self::isResources() && self::libraryId() && in_array($element->get_id(),['a28831dc','bb1aeadc'],true)) return false;
                return $show;
            },30,2);
        }
        add_action('template_redirect',static function(): void {
            if (!is_page(self::libraryId()) || !self::libraryId() || is_preview() || isset($_GET['elementor-preview']) || !in_array(($_SERVER['REQUEST_METHOD']??'GET'),['GET','HEAD'],true)) return;
            wp_safe_redirect(NewsNavigation::url('resources','brochures'),302,'Superworld Resources');
            exit;
        },5);
    }
}
