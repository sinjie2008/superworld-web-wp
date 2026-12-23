<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Widgets;

use Elementor\Controls_Manager;
use Elementor\Repeater;
use Superworld\Core\Elementor\Native\BaseWidget;

final class ValidationWidget extends BaseWidget
{
    protected const ID = 'swc-ew-validation';
    protected const TITLE = 'Quality Validation';
    protected const DESCRIPTION = 'Tabbed validation capabilities with slides, lists, and autoplay controls.';
    protected const ASSET = 'validation';

    protected function primary_rows_key(): string
    {
        return 'slides';
    }

    protected function supports_dynamic_source(): bool
    {
        return false;
    }

    protected function register_content_controls(): void
    {
        $this->start_controls_section( 'section_content', [ 'label' => 'Validation', 'tab' => Controls_Manager::TAB_CONTENT ] );
        $this->add_heading_controls( 'IN-HOUSE VALIDATION CAPABILITIES', 'Verifies component quality through reliability testing, magnetic analysis, and EMI / EMC validation.' );
        $this->add_control( 'autoplay', [ 'label' => 'Autoplay', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes', 'return_value' => 'yes' ] );
        $this->add_control( 'interval', [ 'label' => 'Autoplay interval (ms)', 'type' => Controls_Manager::NUMBER, 'default' => 4500, 'min' => 1500, 'max' => 30000, 'step' => 500, 'condition' => [ 'autoplay' => 'yes' ] ] );
        $repeater = new Repeater();
        foreach ( [ 'tab_title' => 'Tab title', 'tab_number' => 'Tab number', 'tab_key' => 'Tab key', 'title' => 'Slide title', 'description' => 'Slide description', 'group_title' => 'List heading' ] as $key => $label ) {
            $repeater->add_control( $key, [ 'label' => $label, 'type' => $key === 'description' ? Controls_Manager::TEXTAREA : Controls_Manager::TEXT, 'default' => '', 'label_block' => true ] );
        }
        $repeater->add_control( 'items', [ 'label' => 'List items (one per line)', 'type' => Controls_Manager::TEXTAREA, 'default' => '', 'rows' => 5 ] );
        $repeater->add_control( 'image', [ 'label' => 'Slide image', 'type' => Controls_Manager::MEDIA, 'default' => [] ] );
        $this->add_control( 'slides', [ 'label' => 'Validation slides (group rows by Tab key)', 'type' => Controls_Manager::REPEATER, 'fields' => $repeater->get_controls(), 'default' => $this->default_rows(), 'title_field' => '{{{ tab_number }}} · {{{ title }}}', 'prevent_empty' => false ] );
        $this->end_controls_section();

        $this->start_controls_section('validation_tab_styles', [
            'label' => __('Validation tabs', 'superworld-core'),
            'tab' => Controls_Manager::TAB_STYLE,
        ]);
        $tab = '{{WRAPPER}} .swc-ew-validation .swc-ew-validation__tab';
        $this->add_control('tab_inactive_color', [
            'label' => __('Tab background', 'superworld-core'),
            'type' => Controls_Manager::COLOR,
            'selectors' => [$tab => 'background-color: {{VALUE}};'],
        ]);
        $this->add_control('tab_active_color', [
            'label' => __('Selected background', 'superworld-core'),
            'type' => Controls_Manager::COLOR,
            'selectors' => [$tab . ':is([aria-selected="true"],:hover):not(:disabled)' => 'background-color: {{VALUE}};'],
        ]);
        $this->add_control('tab_text_color', [
            'label' => __('Text color', 'superworld-core'),
            'type' => Controls_Manager::COLOR,
            'selectors' => [$tab => 'color: {{VALUE}};'],
        ]);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $items = $this->rows( 'slides' );
        $items = array_values( array_filter( $items, static fn ( $item ): bool => is_array( $item ) && is_string( $item['tab_key'] ?? null ) && is_string( $item['tab_title'] ?? null ) && is_string( $item['title'] ?? null ) ) );
        $items = array_map( static function ( array $item ): array
            {
            foreach ( [ 'tab_key', 'tab_number', 'tab_title', 'title', 'description', 'group_title', 'items' ] as $field ) {
                $item[$field] = is_string( $item[$field] ?? null ) ? $item[$field] : '';
            }
            return $item;
        }, $items );
        $this->open_root();
        require SUPERWORLD_CORE_PATH . 'templates/native/validation.php';
        $this->close_root();
    }

    private function default_rows(): array
    {
        $groups = [
            'reliability' => [ '01', 'Reliability System', [
                [ 'Comprehensive Reliability Verification System', 'Ensuring reliable, long-term performance of magnetic components in real-world operation.', 'System Sections', "Application Environment Simulation\nElectrical & Functional Analysis\nComposition Analysis\nFailure Analysis\nEnvironmental Endurance\nMechanical Analysis" ],
                [ 'Application Environment Simulation', 'Simulates application-related stress and damage conditions before product use.', 'Actual Items', "Impulse / Surge simulation Board Flex\nSurge Current Damage Simulation\nHeat Conduction Simulation\nStress Analysis / Simulation" ],
                [ 'Electrical & Functional Analysis', 'Checks electrical behavior and functional performance of the component.', 'Actual Items', "Inner Circuit Isolation Simulation\nS-Parameter Analysis\nPower Loss" ],
                [ 'Composition Analysis', 'Supports material and composition verification.', 'Actual Item', 'XRF' ],
                [ 'Failure Analysis', 'Supports defect investigation and internal structure review.', 'Actual Items', "3D / 2D X-ray (CT)\nThickness Analyzer\nGrinder\nHigh Power Stereo Microscope" ],
                [ 'Environmental Endurance', 'Tests endurance under temperature, humidity, thermal shock, moisture, and salt atmosphere conditions.', 'Actual Items', "High Temperature Storage\nLow Temperature Storage\nHigh Temperature & Humidity Storage\nThermal Shock (180°C↔-60°C)\nTemperature Cycling\nMoisture Resistance\nSalt Atmosphere" ],
                [ 'Mechanical Analysis', 'Validates mechanical strength and durability under physical stress.', 'Actual Items', "Vibration\nTerminal Strength\nDestructive Endurance\nShock Test" ],
            ] ],
            'magnetic' => [ '02', 'Magnetic Analysis', [
                [ 'Advanced Magnetic Testing Capability', 'Supports material properties verification, inductor specification testing, and system-level efficiency validation.', 'Actual Sections', "Material Properties Verification\nInductor Spec Testing\nEfficiency Verification Tester" ],
                [ 'Material Properties Verification', 'Verifies magnetic material characteristics and frequency response behavior.', 'Actual Items', "Magnetic material properties\nFrequency response analysis\nIWATSU SY-8218\nAgilent 4991A" ],
                [ 'High Current Testing', 'Checks inductor performance under high-current conditions using DC bias testing.', 'Actual Items', "DC bias testing up to 200A\nSaturation behavior measurement\n200A DC Bias" ],
                [ 'System-Level Validation', 'Supports efficiency verification and thermal testing at system or application level.', 'Actual Items', "EVB compatibility\nEfficiency and thermal testing\nEfficiency Verification System\nCompatible with Customer-Provided EVB" ],
            ] ],
            'emc' => [ '03', 'EMI / EMC Center', [
                [ 'In-House EMI / EMC Validation', 'In-house EMI / EMC validation for high-reliability electronics.', 'Actual Sections', "1 Anechoic Chamber\n4 EMI Shielding Room\nEMI / EMC Test Capability\nStandards Supported" ],
                [ 'Anechoic Chamber & EMI Shielding Room', 'Facility support for EMI / EMC validation and testing work.', 'Actual Facilities', "1 Anechoic Chamber\n4 EMI Shielding Room" ],
                [ 'EMI / EMC Test Capability', 'Supports key EMI / EMC test requirements for electronic components and applications.', 'Actual Test Items', "Conducted emission testing\nRadiated emission testing\nImmunity testing\nESD testing\nTransient simulation testing" ],
                [ 'Standards Supported', 'Supports EMI / EMC validation based on recognized international and automotive standards.', 'Actual Standard Scope', "ISO standards\nIEC standards\nAutomotive EMC standards" ],
            ] ],
        ];
        $rows = [];
        foreach ( $groups as $key => [ $number, $tab, $slides ] ) {
            foreach ( $slides as [ $title, $description, $group, $list ] ) {
                $rows[] = [ 'tab_key' => $key, 'tab_number' => $number, 'tab_title' => $tab, 'title' => $title, 'description' => $description, 'group_title' => $group, 'items' => $list, 'image' => [] ];
            }
        }
        return $rows;
    }
}
