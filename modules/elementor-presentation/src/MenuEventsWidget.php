<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** The menu carousel uses the existing Events records and shared card markup. */
final class MenuEventsWidget extends \Elementor\Widget_Base
{
    public function get_name(): string { return 'swn-menu-events'; }
    public function get_title(): string { return 'Superworld Menu Events'; }
    public function get_icon(): string { return 'eicon-posts-carousel'; }
    public function get_categories(): array { return ['superworld-native']; }
    protected function is_dynamic_content(): bool { return true; }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label'=>'Featured events']);
        $events = get_posts(['post_type'=>'sw_event','post_status'=>'publish','posts_per_page'=>-1,'orderby'=>'title','order'=>'ASC']);
        $options = [];
        foreach ($events as $event) { $options[$event->ID] = get_the_title($event); }
        $eventEditor = esc_url(admin_url('edit.php?post_type=sw_event'));
        $this->add_control('edit_events', ['type'=>Controls_Manager::RAW_HTML,'raw'=>'<a href="'.$eventEditor.'" target="_blank" rel="noopener">Manage event content</a>']);
        $rows = new \Elementor\Repeater();
        $rows->add_control('event_id', ['label'=>'Event','type'=>Controls_Manager::SELECT2,'options'=>$options,'label_block'=>true]);
        $rows->add_control('title', ['label'=>'Menu title (optional)','type'=>Controls_Manager::TEXT,'description'=>'Leave blank to use the event title.']);
        $rows->add_control('short_venue', ['label'=>'Show venue name only','type'=>Controls_Manager::SWITCHER,'description'=>'Hide the location after the first comma.']);
        $titles = wp_json_encode(array_map('esc_html', $options), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $rowTitle = '{{{ title || (' . $titles . ')[event_id] || "Choose an event" }}}';
        $this->add_control('items', ['label'=>'Featured events','type'=>Controls_Manager::REPEATER,'fields'=>$rows->get_controls(),'default'=>[],'title_field'=>$rowTitle,'prevent_empty'=>false]);
        $this->add_control('repeat', ['label'=>'Repeat the event list','type'=>Controls_Manager::NUMBER,'min'=>1,'max'=>4,'default'=>1,'description'=>'Repeats the selected cards to extend the carousel.']);
        $this->add_control('fallback_image', ['label'=>'Fallback image','type'=>Controls_Manager::MEDIA,'default'=>['url'=>\Superworld\Core\Website\Website::assetUrl().'/media/placeholder-320x130.svg']]);
        $this->add_control('calendar_url', ['label'=>'Calendar link','type'=>Controls_Manager::URL,'default'=>['url'=>NewsNavigation::calendarUrl()]]);
        $this->add_control('link_label', ['label'=>'Link label','type'=>Controls_Manager::TEXT,'default'=>'Learn More']);
        $this->end_controls_section();

        // The shared header controller sets the carousel widths and navigation offsets.
        $this->start_controls_section('presentation', ['label'=>'Card appearance','tab'=>Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('image_height', ['label'=>'Image height','type'=>Controls_Manager::SLIDER,'range'=>['px'=>['min'=>50,'max'=>400]],'selectors'=>['{{WRAPPER}} .mega-news-card .ph'=>'height:{{SIZE}}{{UNIT}};']]);
        $this->add_responsive_control('padding', ['label'=>'Card padding','type'=>Controls_Manager::DIMENSIONS,'selectors'=>['{{WRAPPER}} .mega-news-card'=>'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_control('title_color', ['label'=>'Title color','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .mega-news-card strong'=>'color:{{VALUE}};']]);
        $this->add_control('venue_color', ['label'=>'Venue color','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .mega-news-card small'=>'color:{{VALUE}};']]);
        $this->add_control('link_color', ['label'=>'Link color','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .mega-news-link'=>'color:{{VALUE}};']]);
        $this->add_control('background', ['label'=>'Card background','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .mega-news-card'=>'background-color:{{VALUE}};']]);
        $this->add_group_control(\Elementor\Group_Control_Border::get_type(), ['name'=>'card_border','selector'=>'{{WRAPPER}} .mega-news-card']);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name'=>'title_typography','label'=>'Title typography','selector'=>'{{WRAPPER}} .mega-news-card strong']);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name'=>'venue_typography','label'=>'Venue typography','selector'=>'{{WRAPPER}} .mega-news-card small']);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $items = is_array($settings['items'] ?? null) ? $settings['items'] : [];
        $overrides = [];
        foreach ($items as $row) { $overrides[absint($row['event_id'] ?? 0)] = $row; }
        echo '<div class="mega-news-track">';
        foreach (EditorialFeeds::upcomingIds() as $index=>$id) {
            $this->renderEvent($id, $overrides[$id] ?? [], $settings, (string) $index);
        }
        echo '</div>';
    }

    private function renderEvent(int $id, array $row, array $settings, string $key): void
    {
        $eventTitle = html_entity_decode(get_the_title($id), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $title = trim((string) ($row['title'] ?? '')) ?: $eventTitle;
        $venue = (string) get_post_meta($id, 'event_venue', true);
        if (($row['short_venue'] ?? '') === 'yes') { $venue = trim(explode(',', $venue, 2)[0]); }
        $image = get_the_post_thumbnail_url($id,'medium') ?: (string) ($settings['fallback_image']['url'] ?? '');
        echo '<article class="mega-news-card elementor-repeater-item-' . esc_attr((string) ($row['_id'] ?? '')) . '" data-swn-event-id="' . esc_attr((string) $id) . '">';
        if ($image !== '') {
            echo '<div class="ph image-cover"><img src="'.esc_url($image).'" alt="'.esc_attr($eventTitle . "\nEvent").'" width="320" height="130" loading="lazy"></div>';
        }
        echo '<strong>'.esc_html($title).'</strong><small>'.esc_html($venue).'</small>';
        if (!empty($settings['calendar_url']['url'])) {
            $attribute = 'calendar-' . $key;
            $this->add_link_attributes($attribute,$settings['calendar_url']);
            echo '<a class="mega-news-link" ' . $this->get_render_attribute_string($attribute) . '>';
            echo esc_html((string) ($settings['link_label'] ?? 'Learn More')) . '<span class="sr-only"> about ' . esc_html($eventTitle) . '</span></a>';
        }
        echo '</article>';
    }
}
