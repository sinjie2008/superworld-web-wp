<?php
declare(strict_types=1);

namespace Superworld\ElementorNative;

use Elementor\Controls_Manager as Control;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;

/** Opt-in presentation for Core actions. Data, destinations and handlers stay with their owners. */
final class ButtonControls
{
    private const TABLE = '[data-a4k-product-table] :is(button,.button)';
    private const SERIES_LABELS = [
        'search'=>'Search', 'inquire'=>'Inquire Selected', 'losses'=>'Analyze Losses',
        'send'=>'Send Selected Parts to Inquiry', 'inquiry'=>'Go to Inquiry',
        'previous'=>'Previous', 'next'=>'Next', 'pdf'=>'PDF', 'series_pdf'=>'Series PDF',
    ];
    private const FORM_LABELS = ['submit'=>'Submit', 'submitting'=>'Submitting…', 'restart'=>'Start a new request'];

    /** Each selector is relative to the actual widget wrapper, including controls inserted after load. */
    private const TARGETS = [
        'swc-v4-catalog'=>'[data-sw-component] :is(.link-arrow,.anchor-nav-control,.anchor-nav-track a,.button,button)',
        'swc-v4-product-category'=>'[data-sw-component] :is(.anchor-nav-track a,.family-icon,.button,button)',
        'swc-v4-product-family'=>'[data-sw-component] :is(.anchor-nav-track a,.button,button)',
        'swc-v4-product-series'=>self::TABLE . ',[data-sw-status] button',
        'swc-v4-news-product'=>self::TABLE . ',.anchor-nav-track a,.anchor-nav-control,.table-wrap .button,[data-sw-status] button',
        'swc-v4-spec-search'=>'[data-sw-component] :is(button,a.btn,a.button)',
        'swc-v4-inquiry-cart'=>'.sw-forms-island :is(button,.cart-download,.inquiry-empty .button)',
        'swc-v4-support-form'=>'.sw-forms-island :is(button,.support-file-control strong)',
        'swc-v4-event-table'=>'.news-event-table :is(.button,.news-event-appointment)',
        'swc-v4-pagination-numbers'=>'.swn-page-numbers a',
        'swc-v4-editorial-filters'=>'.news-search button',
        'swc-v4-search-control'=>'button[type="submit"]',
        'swn-editorial-navigation'=>'.swn-editorial-parent-nav :is(.anchor-nav-control,.anchor-nav-track a)',
        'swn-brochure-card'=>'.swn-brochure-primary,.swn-brochure-secondary',
        'swn-automotive-cards'=>'.bundle-btn,.series-chip,.accordion-icon,.subapp-trigger,.subapp-card a[data-link]',
        'swn-market-recommendations'=>'.sw-market-recommendation :is(summary,.sw-market-series-chip,a)',
        'swc-ew-communication'=>'.swc-ew-communication :is(.system-action-btn,.system-tab-btn,.accordion-icon,.series-chip,.subapp-trigger,.hotspot-link,.subapp-card a)',
        'swc-ew-markets'=>'.swc-ew-markets :is(button,.market-more-link,.link-arrow)',
        'swc-ew-locations'=>'.swc-ew-locations__pin,[data-region-card],.swc-ew-locations__entry > a',
        'swc-ew-home-regional'=>'.swc-ew-home-regional__pin,[data-region-card],.swc-ew-home-regional__entry > a',
        'swc-ew-global-presence'=>'.swc-ew-global-presence__pin',
        'swc-ew-industries'=>'.swc-ew-industries__item',
        'swc-ew-validation'=>'.swc-ew-validation button',
        'swc-ew-milestones'=>'.swc-ew-milestones :is([data-prev],[data-next])',
        'swn-location-cards'=>'.swn-location-card p a',
        'swn-menu-events'=>'.mega-news-link',
        'swn-certificate-vault'=>'.swn-certificate-view,.swn-cert-preview__bar button',
        'swn-reliability-standards'=>'.reliability-download',
        'swn-compliance-cards'=>'.quality-download-link',
        'swn-product-families'=>'.link-arrow,[data-swn-product-tab]',
        'swn-product-releases'=>'.release-product-card,[data-swn-product-tab]',
        'swn-capability-cards'=>'.link-arrow',
        'swn-certificates'=>'.certification-download',
        'swn-text-cards'=>'.link-arrow',
        'swn-media-cards'=>'.link-arrow',
        'swn-system-flow'=>'.link-arrow',
        'swc-v4-news-items'=>'.link-arrow,.home-news-more',
        'swc-v4-product-releases'=>'.link-arrow,.release-product-card',
    ];

    public static function register(): void
    {
        foreach (array_keys(self::TARGETS) as $name) {
            $section = match ($name) {
                'swn-automotive-cards' => 'product_mappings',
                'swn-brochure-card' => 'brochure',
                default => str_starts_with($name, 'swc-ew-') ? 'swc_style' : 'content',
            };
            add_action("elementor/element/{$name}/{$section}/after_section_end", [self::class, 'add']);
        }
    }

    private static function fields(string $name): array
    {
        return match ($name) {
            'swc-v4-catalog' => ['more'=>'View More', 'retry'=>'Retry'],
            'swc-v4-product-category', 'swc-v4-product-family' => ['download'=>'Download', 'retry'=>'Retry'],
            'swc-v4-product-series' => [
                'enquiry'=>'Enquiry','downloads'=>'Downloads','datasheet'=>'Download Datasheet',
                'spec'=>'Download Spec','document'=>'Download PDF','retry'=>'Retry',
            ] + self::SERIES_LABELS,
            'swc-v4-news-product' => ['download'=>'Download', 'retry'=>'Retry'] + self::SERIES_LABELS,
            'swc-v4-spec-search' => ['clear'=>'Clear','search'=>'Search','inquiry'=>'Inquiry','download'=>'Download','previous'=>'Previous','next'=>'Next'],
            'swc-v4-inquiry-cart' => ['back'=>'Back','clear'=>'Clear cart','products'=>'Search Products','remove'=>'Remove','download'=>'Download','retry'=>'Retry cart'] + self::FORM_LABELS,
            'swc-v4-support-form' => ['choose'=>'Choose file','categories'=>'Select product categories'] + self::FORM_LABELS,
            'swc-ew-markets' => ['expand'=>'View All','collapse'=>'Collapse All','details'=>'View Details','explore'=>'Explore'],
            'swc-ew-communication' => ['expand'=>'Show All','collapse'=>'Collapse All','bundle'=>'View Bundle','search'=>'Search compatible products','support'=>'Technical Support'],
            'swn-automotive-cards' => ['support'=>'Technical Support'],
            'swn-market-recommendations' => ['notes'=>'Selection notes','datasheet'=>'Download datasheet','spec'=>'View series in Specification Search'],
            'swn-certificate-vault' => ['preview'=>'View certificate','close'=>'Close certificate preview'],
            'swn-location-cards' => ['directions'=>'Get Directions','appointment'=>'Book an Appointment'],
            default => [],
        };
    }

    /** Only non-empty plain text crosses into the component configuration. */
    public static function labels(string $name, array $settings): array
    {
        $labels = [];
        foreach (self::fields($name) as $key => $_) {
            $raw = $settings['swn_label_' . $key] ?? null;
            if (is_string($raw) && ($value = trim(wp_strip_all_tags($raw))) !== '') {
                $labels[$key] = $value;
            }
        }
        return $labels;
    }

    public static function add(Widget_Base $widget): void
    {
        $name = $widget->get_name();
        $fields = self::fields($name);
        if ($fields) {
            $widget->start_controls_section('swn_action_labels', ['label'=>'Action labels']);
            foreach ($fields as $key => $text) {
                $widget->add_control('swn_label_' . $key, [
                    'label'=>$key === 'enquiry' ? 'Enquiry navigation tab' : $text,
                    'type'=>Control::TEXT, 'placeholder'=>$text, 'dynamic'=>['active'=>true],
                ]);
            }
            $widget->end_controls_section();
        }
        self::styles($widget, 'swn_action', 'Buttons and action links', '{{WRAPPER}} :is(' . self::TARGETS[$name] . ')');
        if ($name === 'swc-v4-product-series') {
            // These generated controls live outside the table widget, inside the same series layout.
            $layout = '.sw-series-layout.swn-catalog-presentation:has(.elementor-widget-swc-v4-product-series.elementor-element-{{ID}})';
            self::styles($widget, 'swn_enquiry', 'Enquiry navigation tab', $layout . ' .a4k-section-nav [data-a4k-section="enquiry"]');
            self::styles($widget, 'swn_downloads', 'Generated download links', $layout . ' :is([data-series-spec],.a4k-download-grid a.button)');
        } elseif ($name === 'swc-v4-event-table') {
            self::styles($widget, 'swn_pager', 'Calendar pagination', '{{WRAPPER}} :is(#main-content .swn-calendar-pager,.swn-calendar-pager) :is(a,button)');
        }
    }

    public static function slider(Widget_Base $widget): void
    {
        self::styles($widget, 'swn_slider', 'Slider buttons', '{{WRAPPER}} .swn-collection-controls :is([data-swn-prev],[data-swn-next],[data-swn-pause])');
    }

    private static function styles(Widget_Base $widget, string $id, string $label, string $target): void
    {
        $name = $widget->get_name();
        $pager = $name === 'swc-v4-pagination-numbers';
        $section = ['label'=>$label, 'tab'=>Control::TAB_STYLE];
        if ($name === 'swn-editorial-navigation') { $section['condition'] = ['mode'=>'navigation']; }
        if ($name === 'swc-v4-search-control') { $section['condition'] = ['mode'=>'certificates']; }
        $widget->start_controls_section($id . '_section', $section);
        if (!$pager) {
            $widget->add_group_control(Group_Control_Typography::get_type(), ['name'=>$id . '_type','selector'=>$target]);
            $widget->add_control($id . '_line', [
                'label'=>'Border style', 'type'=>Control::SELECT,
                'options'=>[''=>'Inherit','none'=>'None','solid'=>'Solid','dashed'=>'Dashed','dotted'=>'Dotted','double'=>'Double'],
                'selectors'=>[$target=>'border-style:{{VALUE}};'],
            ]);
            foreach (['padding'=>'Padding','border-width'=>'Border width','border-radius'=>'Corner radius'] as $property => $title) {
                $widget->add_responsive_control($id . '_' . str_replace('-', '_', $property), [
                    'label'=>$title, 'type'=>Control::DIMENSIONS, 'size_units'=>['px','em','%'],
                    'selectors'=>[$target=>$property . ':{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};'],
                ]);
            }
            self::icons($widget, $id);
        }
        $disabled = ':is(:disabled,[aria-disabled="true"])';
        $states = [
            'normal'=>'',
            'hover'=>':hover:where(:not(' . $disabled . '))',
            'active'=>':is(:active,.active,.is-active,[aria-pressed="true"],[aria-selected="true"],[aria-expanded="true"],[aria-current]:where(:not([aria-current="false"])))',
            'focus'=>':focus-visible',
            'disabled'=>$disabled,
        ];
        $widget->start_controls_tabs($id . '_states');
        foreach ($states as $state => $suffix) {
            $key = $id . '_' . $state;
            $widget->start_controls_tab($key . '_tab', ['label'=>ucfirst($state)]);
            foreach (['color'=>'Text','background-color'=>'Background','border-color'=>'Border'] as $property => $title) {
                // Defer to the existing native fields in widgets with their own color controls.
                if ($pager && (($state === 'normal' && $property !== 'background-color') || ($state === 'active' && $property === 'background-color'))) { continue; }
                if ($state === 'normal' && $property === 'color' && in_array($name, ['swn-menu-events','swn-location-cards'], true)) { continue; }
                $selector = $target . $suffix;
                if ($pager && $state === 'normal') { $selector .= ':where(:not([aria-current="page"]))'; }
                if ($name === 'swc-ew-validation' && ($state === 'normal' && $property === 'color' || in_array($state, ['normal','active'], true) && $property === 'background-color')) {
                    $selector .= ':not(.swc-ew-validation__tab)';
                }
                $token = str_replace('-', '_', $property);
                $widget->add_control($key . '_' . $token, [
                    'label'=>$title, 'type'=>Control::COLOR,
                    'selectors'=>[$selector=>"--swn-action-{$property}:{{VALUE}};{$property}:{{VALUE}};"],
                ]);
            }
            if ($state === 'focus') {
                $widget->add_control($key . '_outline', ['label'=>'Focus ring','type'=>Control::COLOR,
                    'selectors'=>[$target . $suffix=>'outline:2px solid {{VALUE}};outline-offset:2px;']]);
            }
            $widget->end_controls_tab();
        }
        $widget->end_controls_tabs();
        $widget->end_controls_section();
    }

    private static function icons(Widget_Base $widget, string $id): void
    {
        $name = $widget->get_name();
        if ($id === 'swn_slider' || $name === 'swc-ew-milestones') {
            $rail = $id === 'swn_slider' ? '.swn-collection-controls' : '.swc-ew-milestones__controls';
            $prefix = $id === 'swn_slider' ? 'swn-' : '';
            $prev = "{{WRAPPER}} {$rail} button[data-{$prefix}prev]";
            $next = "{{WRAPPER}} {$rail} button[data-{$prefix}next]";
            $widget->add_responsive_control($id . '_icon_size', [
                'label'=>'Arrow size','type'=>Control::SLIDER,'size_units'=>['px','em'],
                'selectors'=>[$prev . '::before,' . $next . '::after'=>'width:{{SIZE}}{{UNIT}};height:{{SIZE}}{{UNIT}};flex-basis:{{SIZE}}{{UNIT}};'],
            ]);
            $widget->add_responsive_control($id . '_icon_gap', [
                'label'=>'Arrow gap','type'=>Control::SLIDER,'size_units'=>['px','em'],
                'selectors'=>[$prev . ',' . $next=>'gap:{{SIZE}}{{UNIT}};'],
            ]);
            return;
        }
        $host = match ($name) {
            'swc-v4-catalog','swn-product-families','swn-capability-cards','swn-media-cards','swn-text-cards','swn-system-flow',
            'swn-reliability-standards','swc-v4-product-releases','swc-ew-markets' => '.link-arrow',
            'swc-v4-news-items' => ':is(.link-arrow,.home-news-more)',
            'swn-certificates' => '.certification-download',
            'swn-certificate-vault' => '.swn-certificate-view',
            'swc-v4-spec-search' => '.sort-button',
            'swc-ew-industries' => '.swc-ew-industries__item',
            'swc-v4-search-control','swc-v4-editorial-filters' => 'button[type="submit"]',
            'swc-v4-event-table' => $id === 'swn_pager' ? ':is(#main-content .swn-calendar-pager,.swn-calendar-pager) .swn-calendar-page-arrow' : '',
            default => '',
        };
        if ($host === '') { return; }
        $icon = match ($name) {
            'swn-certificate-vault' => ' > span[aria-hidden="true"]',
            'swc-v4-spec-search' => ' .sort-icon',
            'swc-ew-industries' => ' .swc-ew-industries__arrow',
            'swc-v4-search-control' => ' .quality-certificate-search-icon',
            'swc-v4-editorial-filters' => ' .news-search-icon',
            'swc-v4-event-table' => '::before',
            default => '::after',
        };
        $selector = '{{WRAPPER}} ' . $host;
        $widget->add_responsive_control($id . '_icon_size', [
            'label'=>'Icon size','type'=>Control::SLIDER,'size_units'=>['px','em'],
            'selectors'=>[$selector . $icon=>in_array($name, ['swn-certificate-vault','swc-v4-spec-search'], true) ? 'font-size:{{SIZE}}{{UNIT}};' : 'width:{{SIZE}}{{UNIT}};height:{{SIZE}}{{UNIT}};'],
        ]);
        if ($icon === '::after' || in_array($name, ['swn-certificate-vault','swc-v4-spec-search'], true)) {
            $widget->add_responsive_control($id . '_icon_gap', [
                'label'=>'Icon gap','type'=>Control::SLIDER,'size_units'=>['px','em'],
                'selectors'=>[$selector=>'gap:{{SIZE}}{{UNIT}};'],
            ]);
        }
    }
}
