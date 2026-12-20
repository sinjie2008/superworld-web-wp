<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Widgets;

use Elementor\Controls_Manager;
use Elementor\Repeater;
use Superworld\Core\Elementor\Native\BaseWidget;

final class IndustriesWidget extends BaseWidget
{
    protected const ID = 'swc-ew-industries';
    protected const TITLE = 'Industries';
    protected const DESCRIPTION = 'Industry selector with linked imagery and automatic slide rotation.';
    protected const ASSET = 'industries';

    protected function primary_rows_key(): string
    {
        return 'industries';
    }

    protected function register_content_controls(): void
    {
        $this->start_controls_section( 'section_content', [ 'label' => 'Industries', 'tab' => Controls_Manager::TAB_CONTENT ] );
        $this->add_heading_controls( 'INDUSTRIES WE SERVE', '' );
        $this->add_control( 'autoplay', [ 'label' => 'Autoplay', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes', 'return_value' => 'yes' ] );
        $this->add_control( 'interval', [ 'label' => 'Autoplay interval (ms)', 'type' => Controls_Manager::NUMBER, 'default' => 4500, 'min' => 1500, 'max' => 30000, 'step' => 500, 'condition' => [ 'autoplay' => 'yes' ] ] );
        $repeater = new Repeater();
        $repeater->add_control( 'title', [ 'label' => 'Industry', 'type' => Controls_Manager::TEXT, 'default' => 'Industry', 'label_block' => true ] );
        $repeater->add_control( 'description', [ 'label' => 'Description', 'type' => Controls_Manager::TEXTAREA, 'default' => '', 'rows' => 3 ] );
        $repeater->add_control( 'image', [ 'label' => 'Image', 'type' => Controls_Manager::MEDIA, 'default' => [] ] );
        $repeater->add_control( 'link', [ 'label' => 'Link', 'type' => Controls_Manager::URL, 'placeholder' => 'https://example.com', 'options' => [ 'url', 'is_external', 'nofollow' ] ] );
        $this->add_control( 'industries', [ 'label' => 'Industries', 'type' => Controls_Manager::REPEATER, 'fields' => $repeater->get_controls(), 'default' => $this->default_rows(), 'title_field' => '{{{ title }}}', 'prevent_empty' => false ] );
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $items = $this->rows( 'industries' );
        $items = array_values( array_filter( $items, static fn ( $item ): bool => is_array( $item ) && is_string( $item['title'] ?? null ) && trim( $item['title'] ) !== '' ) );
        $items = array_map( static function ( array $item ): array
            {
            $item['description'] = is_string( $item['description'] ?? null ) ? $item['description'] : '';
            $item['link'] = is_array( $item['link'] ?? null ) ? $item['link'] : [];
            return $item;
        }, $items );
        $this->open_root();
        require SUPERWORLD_CORE_PATH . 'templates/native/industries.php';
        $this->close_root();
    }

    private function default_rows(): array
    {
        $items = [
            [ 'Automotive', 'ADAS, TCU, lighting, wireless charging.' ],
            [ 'Communication', 'Server, router, interface, LAN, RF.' ],
            [ 'Consumer', 'Compact connected electronics.' ],
            [ 'Healthcare', 'Portable and monitoring devices.' ],
            [ 'Industrial & Energy', 'Automation and power systems.' ],
            [ 'Smart Home', 'IoT, sensors, and control devices.' ],
        ];
        return array_map( static fn ( array $item ): array => [ 'title' => $item[0], 'description' => $item[1], 'image' => [ 'url' => self::asset( 'placeholder-560x292.svg' ) ], 'link' => [] ], $items );
    }
}
