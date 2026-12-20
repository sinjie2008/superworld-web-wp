<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Widgets;

use Elementor\Controls_Manager;
use Elementor\Repeater;
use Superworld\Core\Elementor\Native\BaseWidget;

final class MilestonesWidget extends BaseWidget
{
    protected const ID = 'swc-ew-milestones';
    protected const TITLE = 'Milestones';
    protected const DESCRIPTION = 'Cyclic company timeline with editable milestone details and imagery.';
    protected const ASSET = 'milestones';

    protected function primary_rows_key(): string
    {
        return 'milestones';
    }

    protected function register_content_controls(): void
    {
        $this->start_controls_section( 'section_content', [ 'label' => 'Milestones', 'tab' => Controls_Manager::TAB_CONTENT ] );
        $this->add_heading_controls( 'MILESTONES', "A timeline of important milestones that have shaped Superworld Electronics' journey and success." );
        $this->add_control( 'autoplay', [ 'label' => 'Autoplay', 'type' => Controls_Manager::SWITCHER, 'default' => 'yes', 'return_value' => 'yes' ] );
        $this->add_control( 'interval', [ 'label' => 'Autoplay interval (ms)', 'type' => Controls_Manager::NUMBER, 'default' => 4500, 'min' => 1500, 'max' => 30000, 'step' => 500, 'condition' => [ 'autoplay' => 'yes' ] ] );
        $repeater = new Repeater();
        $repeater->add_control( 'years', [ 'label' => 'Years', 'type' => Controls_Manager::TEXT, 'default' => 'Year', 'label_block' => true ] );
        $repeater->add_control( 'title', [ 'label' => 'Milestone title', 'type' => Controls_Manager::TEXT, 'default' => '', 'label_block' => true ] );
        $repeater->add_control( 'description', [ 'label' => 'Description', 'type' => Controls_Manager::TEXTAREA, 'default' => '', 'rows' => 4 ] );
        $repeater->add_control( 'image', [ 'label' => 'Image', 'type' => Controls_Manager::MEDIA, 'default' => [] ] );
        $repeater->add_control( 'link', [ 'label' => 'Link', 'type' => Controls_Manager::URL, 'options' => [ 'url', 'is_external', 'nofollow' ] ] );
        $this->add_control( 'milestones', [ 'label' => 'Timeline items', 'type' => Controls_Manager::REPEATER, 'fields' => $repeater->get_controls(), 'default' => $this->default_rows(), 'title_field' => '{{{ years }}} — {{{ title }}}', 'prevent_empty' => false ] );
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $items = $this->rows( 'milestones' );
        if ( ( $settings['data_source'] ?? 'manual' ) !== 'manual' ) {
            $items = array_map( static function ( array $item ): array
            {
                $item['years'] = (string) ( $item['year'] ?? $item['date'] ?? '' );
                $item['title'] = (string) ( $item['title'] ?? $item['label'] ?? '' );
                $item['description'] = (string) ( $item['description'] ?? '' );
                return $item;
            }, $items );
        }
        $items = array_values( array_filter( $items, static fn ( $item ): bool => is_array( $item ) && is_string( $item['years'] ?? null ) && trim( $item['years'] ) !== '' ) );
        $items = array_map( static function ( array $item ): array
            {
            $item['title'] = is_string( $item['title'] ?? null ) ? $item['title'] : '';
            $item['description'] = is_string( $item['description'] ?? null ) ? $item['description'] : '';
            return $item;
        }, $items );
        $this->open_root();
        require SUPERWORLD_CORE_PATH . 'templates/native/milestones.php';
        $this->close_root();
    }

    private function default_rows(): array
    {
        $data = [
            [ '2011 – 2014', 'Recognition', 'Expanded customer and enterprise recognition.' ],
            [ '2007 – 2010', 'Growth', 'Strengthened manufacturing and global customer support.' ],
            [ '2000 – 2006', 'Foundation', "Established Singapore Headquarters Office\nResearch and Development Center and Ferrite Bead Plant in Taiwan\nTransformer and Inductor factory in South China" ],
            [ '1993 – 1999', 'Expansion', 'Built regional operations and customer reach.' ],
            [ '1975', 'Origins', 'The beginning of the company journey.' ],
        ];
        return array_map( static fn ( array $item ): array => [ 'years' => $item[0], 'title' => $item[1], 'description' => $item[2], 'image' => [], 'link' => [] ], $data );
    }
}
