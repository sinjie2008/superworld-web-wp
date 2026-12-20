<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Widgets;

use Elementor\Controls_Manager;
use Elementor\Repeater;
use Superworld\Core\Elementor\Native\BaseWidget;
use Superworld\Core\Elementor\Native\DataProvider;
use Superworld\Core\Elementor\Native\Defaults\GlobalPresenceDefaults;

final class GlobalPresenceWidget extends BaseWidget
{
    protected const ID = 'swc-ew-global-presence';
    protected const TITLE = 'Company Global Presence';
    protected const DESCRIPTION = 'Company footprint copy with an interactive global presence map.';
    protected const ASSET = 'global-presence';

    protected function primary_rows_key(): string { return 'regions'; }
    protected function supports_dynamic_source(): bool { return false; }

    protected function register_content_controls(): void
    {
        $this->start_controls_section('section_content', ['label' => __('Company global presence', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $this->add_heading_controls('GLOBAL PRESENCE', 'Headquartered in Singapore with regional manufacturing and operations across Asia.');
        $this->add_control('map_image', ['label' => __('World map', 'superworld-core'), 'type' => Controls_Manager::MEDIA, 'default' => ['url' => $this->asset('world-map.webp')]]);
        $this->add_control('map_alt', ['label' => __('Map image description', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'World map showing Superworld Electronics global presence']);
        $details = new Repeater();
        $details->add_control('title', ['label' => __('Detail heading', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => '', 'label_block' => true]);
        $details->add_control('description', ['label' => __('Detail text', 'superworld-core'), 'type' => Controls_Manager::TEXTAREA, 'default' => '', 'rows' => 3]);
        $this->add_control('details', ['label' => __('Footprint details', 'superworld-core'), 'type' => Controls_Manager::REPEATER, 'fields' => $details->get_controls(), 'default' => GlobalPresenceDefaults::details(), 'title_field' => '{{{ title }}}', 'prevent_empty' => false]);
        $regions = new Repeater();
        $regions->add_control('title', ['label' => __('Region', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => '', 'label_block' => true]);
        $regions->add_control('longitude', ['label' => __('Map position X (%)', 'superworld-core'), 'type' => Controls_Manager::NUMBER, 'default' => 50, 'min' => 0, 'max' => 100, 'step' => 0.1]);
        $regions->add_control('latitude', ['label' => __('Map position Y (%)', 'superworld-core'), 'type' => Controls_Manager::NUMBER, 'default' => 50, 'min' => 0, 'max' => 100, 'step' => 0.1]);
        $this->add_control('regions', ['label' => __('Map regions', 'superworld-core'), 'type' => Controls_Manager::REPEATER, 'fields' => $regions->get_controls(), 'default' => GlobalPresenceDefaults::regions(), 'title_field' => '{{{ title }}}', 'prevent_empty' => false]);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $items = $this->rows('regions');
        $details = DataProvider::manual($settings['details'] ?? []);
        $this->open_root('section-rule');
        require SUPERWORLD_CORE_PATH . 'templates/native/global-presence.php';
        $this->close_root();
    }
}

