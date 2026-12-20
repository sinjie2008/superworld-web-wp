<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Widgets;

use Elementor\Controls_Manager;
use Elementor\Repeater;
use Superworld\Core\Elementor\Native\BaseWidget;
use Superworld\Core\Elementor\Native\Defaults\HomeRegionalDefaults;

final class HomeRegionalWidget extends BaseWidget
{
    protected const ID = 'swc-ew-home-regional';
    protected const TITLE = 'Home Regional Support';
    protected const DESCRIPTION = 'Interactive world map and selectable regional support cards.';
    protected const ASSET = 'home-regional';

    protected function primary_rows_key(): string { return 'regions'; }
    protected function supports_dynamic_source(): bool { return false; }

    protected function register_content_controls(): void
    {
        $this->start_controls_section('section_content', ['label' => __('Home regional support', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $this->add_heading_controls('REGIONAL SUPPORT FOR GLOBAL CUSTOMERS', 'Manufacturing, engineering, sales, and logistics support across key markets.');
        $this->add_control('map_image', ['label' => __('World map', 'superworld-core'), 'type' => Controls_Manager::MEDIA, 'default' => ['url' => $this->asset('world-map.webp')]]);
        $this->add_control('map_alt', ['label' => __('Map image description', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'World map showing Superworld Electronics regional support locations']);
        $this->add_control('country_overlay', ['label' => __('Interactive country overlay', 'superworld-core'), 'type' => Controls_Manager::SWITCHER, 'label_on' => __('Enabled', 'superworld-core'), 'label_off' => __('Disabled', 'superworld-core'), 'return_value' => 'yes', 'default' => '']);
        $repeater = new Repeater();
        $repeater->add_control('title', ['label' => __('Region', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => '', 'label_block' => true]);
        $repeater->add_control('description', ['label' => __('Support services (one per line)', 'superworld-core'), 'type' => Controls_Manager::TEXTAREA, 'default' => '', 'rows' => 4]);
        $repeater->add_control('longitude', ['label' => __('Map position X (%)', 'superworld-core'), 'type' => Controls_Manager::NUMBER, 'default' => 50, 'min' => 0, 'max' => 100, 'step' => 0.1]);
        $repeater->add_control('latitude', ['label' => __('Map position Y (%)', 'superworld-core'), 'type' => Controls_Manager::NUMBER, 'default' => 50, 'min' => 0, 'max' => 100, 'step' => 0.1]);
        $repeater->add_control('country_code', ['label' => __('Country to highlight', 'superworld-core'), 'type' => Controls_Manager::SELECT, 'default' => '', 'options' => ['' => __('No country', 'superworld-core'), 'CHN' => __('China', 'superworld-core'), 'FRA' => __('France', 'superworld-core'), 'GBR' => __('United Kingdom', 'superworld-core'), 'ISR' => __('Israel', 'superworld-core'), 'ITA' => __('Italy', 'superworld-core'), 'MYS' => __('Malaysia', 'superworld-core'), 'SGP' => __('Singapore', 'superworld-core'), 'TWN' => __('Taiwan', 'superworld-core'), 'USA' => __('United States', 'superworld-core')]]);
        $repeater->add_control('pin_image', ['label' => __('Map pin emblem', 'superworld-core'), 'type' => Controls_Manager::MEDIA, 'default' => [], 'description' => __('Optional emblem for the interactive map.', 'superworld-core')]);
        $repeater->add_control('link_label', ['label' => __('Link label', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'Learn more']);
        $repeater->add_control('link', ['label' => __('Link', 'superworld-core'), 'type' => Controls_Manager::URL, 'options' => ['url', 'is_external', 'nofollow']]);
        $this->add_control('regions', ['label' => __('Regions', 'superworld-core'), 'type' => Controls_Manager::REPEATER, 'fields' => $repeater->get_controls(), 'default' => HomeRegionalDefaults::regions(), 'title_field' => '{{{ title }}}', 'prevent_empty' => false]);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $items = $this->rows('regions');
        $this->open_root();
        require SUPERWORLD_CORE_PATH . 'templates/native/home-regional.php';
        $this->close_root();
    }
}
