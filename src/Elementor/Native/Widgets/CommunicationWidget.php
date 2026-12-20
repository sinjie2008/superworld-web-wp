<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Widgets;

use Elementor\Controls_Manager;
use Elementor\Repeater;
use Superworld\Core\Elementor\Native\BaseWidget;
use Superworld\Core\Elementor\Native\Defaults\CommunicationDefaults;

final class CommunicationWidget extends BaseWidget
{
    public const ID = 'swc-ew-communication';
    public const TITLE = 'Communication System Explorer';
    public const DESCRIPTION = 'System tabs, component hotspots, application accordions, and component-to-series mappings.';
    public const ASSET = 'communication';

    protected function supports_dynamic_source(): bool
    {
        return false;
    }

    protected function register_content_controls(): void
    {
        $this->start_controls_section('section_heading', ['label' => __('Heading', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $this->add_heading_controls('FIND THE RIGHT SERIES BY COMMUNICATION SYSTEM', 'Use the system map to jump to a system. Expand a card only when needed.');
        $this->end_controls_section();

        $system = new Repeater();
        $system->add_control('key', ['label' => __('System key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'server', 'description' => __('Stable key used by the tab query parameter.', 'superworld-core')]);
        $system->add_control('title', ['label' => __('Tab label', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => __('System', 'superworld-core')]);
        $system->add_control('image', ['label' => __('System diagram', 'superworld-core'), 'type' => Controls_Manager::MEDIA, 'default' => []]);
        $system->add_control('image_alt', ['label' => __('Diagram description', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'Application system diagram']);
        $this->start_controls_section('section_systems', ['label' => __('Communication systems', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $systemDefaults = CommunicationDefaults::systems();
        foreach ($systemDefaults as &$systemDefault) {
            if (($systemDefault['key'] ?? '') === 'server') { $systemDefault['image'] = ['url' => $this->asset('server-map.webp')]; }
        }
        unset($systemDefault);
        $this->add_control('systems', ['label' => __('System tabs', 'superworld-core'), 'type' => Controls_Manager::REPEATER, 'fields' => $system->get_controls(), 'title_field' => '{{{ title }}}', 'default' => $systemDefaults]);
        $this->end_controls_section();

        $application = new Repeater();
        $application->add_control('key', ['label' => __('Application key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'application']);
        $application->add_control('system_key', ['label' => __('System key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'server']);
        $application->add_control('title', ['label' => __('Application area', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => __('Application Area', 'superworld-core')]);
        $application->add_control('type', ['label' => __('Application type', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => '']);
        $application->add_control('description', ['label' => __('Description', 'superworld-core'), 'type' => Controls_Manager::TEXTAREA, 'default' => '']);
        $application->add_control('design_need', ['label' => __('Design need', 'superworld-core'), 'type' => Controls_Manager::TEXTAREA, 'default' => '']);
        $application->add_control('image', ['label' => __('Application image', 'superworld-core'), 'type' => Controls_Manager::MEDIA, 'default' => []]);
        $application->add_control('link', ['label' => __('Related products URL', 'superworld-core'), 'type' => Controls_Manager::URL, 'default' => ['url' => '']]);
        $this->start_controls_section('section_applications', ['label' => __('Application areas', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $this->add_control('applications', ['label' => __('Application cards', 'superworld-core'), 'type' => Controls_Manager::REPEATER, 'fields' => $application->get_controls(), 'title_field' => '{{{ title }}}', 'default' => CommunicationDefaults::applications()]);
        $this->end_controls_section();

        $mapping = new Repeater();
        $mapping->add_control('key', ['label' => __('Mapping key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'mapping']);
        $mapping->add_control('system_key', ['label' => __('System key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'server']);
        $mapping->add_control('app_key', ['label' => __('Application key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'application']);
        $mapping->add_control('component', ['label' => __('Component family', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => __('Component', 'superworld-core')]);
        $mapping->add_control('description', ['label' => __('Circuit need', 'superworld-core'), 'type' => Controls_Manager::TEXTAREA, 'default' => '']);
        $mapping->add_control('image', ['label' => __('Component image', 'superworld-core'), 'type' => Controls_Manager::MEDIA, 'default' => []]);
        $this->start_controls_section('section_mappings', ['label' => __('Component mappings', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $this->add_control('mappings', ['label' => __('Component rows', 'superworld-core'), 'type' => Controls_Manager::REPEATER, 'fields' => $mapping->get_controls(), 'title_field' => '{{{ component }}}', 'default' => CommunicationDefaults::mappings()]);
        $this->end_controls_section();

        $series = new Repeater();
        $series->add_control('mapping_key', ['label' => __('Mapping key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'mapping']);
        $series->add_control('title', ['label' => __('Series label', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => __('Series', 'superworld-core')]);
        $series->add_control('dimensions', ['label' => __('Dimension range detail', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => '']);
        $series->add_control('search_url', ['label' => __('Product search URL', 'superworld-core'), 'type' => Controls_Manager::URL, 'default' => ['url' => '']]);
        $this->start_controls_section('section_series', ['label' => __('Series chips', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $this->add_control('series', ['label' => __('Series choices', 'superworld-core'), 'type' => Controls_Manager::REPEATER, 'fields' => $series->get_controls(), 'title_field' => '{{{ title }}}', 'default' => CommunicationDefaults::series()]);
        $this->end_controls_section();

        $family = new Repeater();
        $family->add_control('label', ['label' => __('Family label', 'superworld-core'), 'type' => Controls_Manager::TEXT]);
        $family->add_control('category', ['label' => __('Canonical catalog category', 'superworld-core'), 'type' => Controls_Manager::TEXT]);
        $family->add_control('mode', ['label' => __('Match', 'superworld-core'), 'type' => Controls_Manager::SELECT, 'default' => 'prefix',
            'options' => ['prefix' => 'Series prefix', 'numbered' => 'Prefix followed by a number',
                'exact' => 'Exact series paths', 'support' => 'Technical Support link']]);
        $family->add_control('term', ['label' => __('Prefix or exact names', 'superworld-core'), 'type' => Controls_Manager::TEXTAREA,
            'description' => __('For exact matches, enter one canonical series path per line.', 'superworld-core')]);
        $this->start_controls_section('section_family_rules', ['label' => __('Live catalog families', 'superworld-core')]);
        $this->add_control('catalog_family_rules', ['label' => __('Family rules', 'superworld-core'), 'type' => Controls_Manager::REPEATER,
            'fields' => $family->get_controls(), 'title_field' => '{{{ label }}}', 'default' => []]);
        $this->end_controls_section();

        $hotspot = new Repeater();
        $hotspot->add_control('system_key', ['label' => __('System key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'server']);
        $hotspot->add_control('app_key', ['label' => __('Application key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'server-cpu']);
        $hotspot->add_control('label', ['label' => __('Hotspot label', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => __('Application Area', 'superworld-core')]);
        $hotspot->add_control('x', ['label' => __('Horizontal position (%)', 'superworld-core'), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'max' => 100, 'step' => 0.1, 'default' => 50]);
        $hotspot->add_control('y', ['label' => __('Vertical position (%)', 'superworld-core'), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'max' => 100, 'step' => 0.1, 'default' => 50]);
        $hotspot->add_control('side', ['label' => __('Horizontal anchor', 'superworld-core'), 'type' => Controls_Manager::SELECT, 'options' => ['left' => __('From left', 'superworld-core'), 'right' => __('From right', 'superworld-core')], 'default' => 'left']);

        $hotspot->add_control('short_label', ['label' => __('Diagram callout label', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => '']);
        $hotspot->add_control('callout', ['label' => __('Diagram callout route', 'superworld-core'), 'type' => Controls_Manager::TEXT,
            'description' => __('Enter label X, label Y, elbow X, elbow Y and the label edge. Coordinates are frame percentages and the edge is left, right, top or bottom.', 'superworld-core'),
            'default' => '']);
        $this->start_controls_section('section_hotspots', ['label' => __('Diagram hotspots', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $this->add_control('diagram_callouts', ['label' => __('Diagram callouts and component key', 'superworld-core'),
            'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => '']);

        $this->add_control('hotspots', ['label' => __('Hotspot links', 'superworld-core'), 'type' => Controls_Manager::REPEATER, 'fields' => $hotspot->get_controls(), 'title_field' => '{{{ label }}}', 'default' => CommunicationDefaults::hotspots()]);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        foreach (['systems', 'applications', 'mappings', 'series', 'hotspots'] as $key) {
            $settings[$key] = \Superworld\Core\Elementor\Native\DataProvider::manual($settings[$key] ?? []);
        }
        $settings['series'] = array_map(static function (array $choice): array {
            $dimensions = is_string($choice['dimensions'] ?? null) ? trim($choice['dimensions']) : '';
            if ($dimensions === '' || preg_match('/(?:xxx|tbd)/i', $dimensions) === 1) {
                $choice['dimensions'] = __('Unavailable', 'superworld-core');
            }
            return $choice;
        }, $settings['series']);
        require SUPERWORLD_CORE_PATH . 'templates/native/communication.php';
    }
}
