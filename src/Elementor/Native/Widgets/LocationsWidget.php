<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Widgets;

use Elementor\Controls_Manager;
use Elementor\Repeater;
use Superworld\Core\Elementor\Native\BaseWidget;
use Superworld\Core\Elementor\Native\Defaults\LocationsDefaults;

final class LocationsWidget extends BaseWidget
{
    protected const ID = 'swc-ew-locations';
    protected const TITLE = 'Locations Regional Support';
    protected const DESCRIPTION = 'Locations page regional map with editable office contact cards.';
    protected const ASSET = 'locations';

    protected function primary_rows_key(): string { return 'regions'; }
    protected function supports_dynamic_source(): bool { return false; }

    protected function register_content_controls(): void
    {
        $this->start_controls_section('section_content', ['label' => __('Locations regional support', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $this->add_heading_controls('REGIONAL SUPPORT FOR GLOBAL CUSTOMERS', 'Manufacturing, engineering, sales, and logistics support across key markets.');
        $this->add_control('map_image', ['label' => __('World map', 'superworld-core'), 'type' => Controls_Manager::MEDIA, 'default' => ['url' => $this->asset('world-map.webp')]]);
        $this->add_control('map_alt', ['label' => __('Map image description', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'World map showing Superworld Electronics regional support locations']);
        $repeater = new Repeater();
        $repeater->add_control('title', ['label' => __('Location or region', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => '', 'label_block' => true]);
        $repeater->add_control('description', ['label' => __('Support description (one per line)', 'superworld-core'), 'type' => Controls_Manager::TEXTAREA, 'default' => '', 'rows' => 4]);
        $repeater->add_control('longitude', ['label' => __('Map position X (%)', 'superworld-core'), 'type' => Controls_Manager::NUMBER, 'default' => 50, 'min' => 0, 'max' => 100, 'step' => 0.1]);
        $repeater->add_control('latitude', ['label' => __('Map position Y (%)', 'superworld-core'), 'type' => Controls_Manager::NUMBER, 'default' => 50, 'min' => 0, 'max' => 100, 'step' => 0.1]);
        $repeater->add_control('address', ['label' => __('Address', 'superworld-core'), 'type' => Controls_Manager::TEXTAREA, 'default' => '', 'rows' => 2]);
        $repeater->add_control('contact', ['label' => __('Telephone', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => '']);
        $repeater->add_control('link_label', ['label' => __('Link label', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'Learn more']);
        $repeater->add_control('link', ['label' => __('Link', 'superworld-core'), 'type' => Controls_Manager::URL, 'options' => ['url', 'is_external', 'nofollow']]);
        $this->add_control('regions', ['label' => __('Locations', 'superworld-core'), 'type' => Controls_Manager::REPEATER, 'fields' => $repeater->get_controls(), 'default' => LocationsDefaults::locations(), 'title_field' => '{{{ title }}}', 'prevent_empty' => false]);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $items = $this->rows('regions');
        $this->open_root();
        require SUPERWORLD_CORE_PATH . 'templates/native/locations.php';
        $this->close_root();
    }
}
