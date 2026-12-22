<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;
use Superworld\Core\Forms\EventAppointment;

/** A native query-backed event table with editable columns and action labels. */
final class EventTableWidget extends \Elementor\Widget_Base
{
    public function get_name():string { return 'swc-v4-event-table'; }
    public function get_title():string { return 'Superworld Event Calendar Table'; }
    public function get_icon():string { return 'eicon-table'; }
    public function get_categories():array { return ['superworld-native']; }
    public function get_style_depends():array { return ['swn-editorial-restructure']; }
    protected function is_dynamic_content():bool { return true; }
    protected function register_controls():void
    {
        $this->start_controls_section('content',['label'=>'Table content']);
        foreach(['date_label'=>'Date','name_label'=>'Event','venue_label'=>'Location, Booth No','website_label'=>'Exhibition website','action_label'=>'Our Expo Page','website_button_label'=>'Exhibition Details','details_button_label'=>'Expo Details','button_label'=>'Book an Appointment','empty_label'=>'No events match your filters.','website_unavailable_label'=>'The exhibition website is currently unavailable.','date_format'=>'d M Y (D)']as$key=>$default) {
            $this->add_control($key,['label'=>ucwords(str_replace('_',' ',$key)),'type'=>Controls_Manager::TEXT,'default'=>$default]);
        }
        $assets=\Superworld\Core\Website\Website::assetUrl().'/media/';
        $this->add_control('fallback_image',['label'=>'Fallback event image','type'=>Controls_Manager::MEDIA,'default'=>['url'=>$assets.'placeholder-86x64.svg']]);
        $this->add_control('responsive_fallback_image',['label'=>'Tablet and mobile fallback image','type'=>Controls_Manager::MEDIA,'default'=>['url'=>$assets.'placeholder-310x168.svg']]);
        $this->add_control('per_page',['label'=>'Events per page','type'=>Controls_Manager::NUMBER,'default'=>8,'min'=>1,'max'=>50]);
        $this->add_control('appointment_url',['label'=>'Appointment page','type'=>Controls_Manager::URL,'default'=>['url'=>home_url('/support/?type=book-appointment')]]);
        $this->end_controls_section();
        $this->start_controls_section('style',['label'=>'Table style','tab'=>Controls_Manager::TAB_STYLE]);
        $this->add_control('heading_color',['label'=>'Heading color','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} th'=>'color:{{VALUE}};']]);
        $this->add_control('line_color',['label'=>'Row borders','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} td'=>'border-color:{{VALUE}};']]);
        $this->add_control('frame_color',['label'=>'Table frame color','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .news-event-table'=>'--swn-calendar-frame-color:{{VALUE}};']]);
        $this->add_responsive_control('cell_padding',['label'=>'Cell padding','type'=>Controls_Manager::DIMENSIONS,'selectors'=>['{{WRAPPER}} td,{{WRAPPER}} th'=>'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(),['name'=>'typography','selector'=>'{{WRAPPER}} table']);
        $this->end_controls_section();
    }
    protected function render():void
    {
        $s=$this->get_settings_for_display(); $ids=EditorialFiltersWidget::matchingIds('sw_event');
        $limit=max(1,min(50,(int)$s['per_page']));$pages=max(1,(int)ceil(count($ids)/$limit));
        $page=min($pages,max(1,(int)EditorialFiltersWidget::parameter('sw_page','1')));
        $yearSections=[];
        foreach(array_slice($ids,($page-1)*$limit,$limit) as $id) {
            $start=self::eventDate($id,'event_start_datetime');
            $yearSections[$start?$start->format('Y'):'undated'][]=$id;
        }
        foreach($yearSections as $year=>$yearIds) {
            $yearLabel=$year==='undated'?'Date to be confirmed':(string)$year;
            $headingId='swn-calendar-'.$this->get_id().'-year-'.sanitize_html_class((string)$year);
            echo '<section class="swn-calendar-year" aria-labelledby="'.esc_attr($headingId).'">';
            echo '<h2 class="swn-calendar-year-title" id="'.esc_attr($headingId).'">'.esc_html($yearLabel).'</h2>';
            echo '<div class="news-event-table-wrap"><table class="news-event-table" aria-labelledby="'.esc_attr($headingId).'"><thead><tr>';
        foreach(['name_label','date_label','venue_label','website_label','action_label']as$key) { echo '<th scope="col">'.esc_html($s[$key]).'</th>'; }
        echo '</tr></thead><tbody>';
        foreach($yearIds as $id) {
            $start=self::eventDate($id,'event_start_datetime');
            $end=self::eventDate($id,'event_end_datetime');
            $eventName=get_the_title($id);
            if($start) {
                $yearText=$start->format('Y');
                $withoutYear=preg_replace('/\s*\b'.preg_quote($yearText,'/').'\b\s*/u',' ',$eventName);
                $withoutYear=trim((string)preg_replace('/\s+([:;,])/u','$1',(string)$withoutYear)," \t-–");
                if($withoutYear!=='')$eventName=$withoutYear;
            }
            $format=(string)($s['date_format']?:'d M Y (D)');
            $venue=trim((string)get_post_meta($id,'event_venue',true));
            $location=trim((string)get_post_meta($id,'event_address',true));
            $booth=trim((string)get_post_meta($id,'event_booth',true));
            if($booth==='') $booth=NewsNavigation::eventStatus($id)==='upcoming'?'To be confirmed':'Not recorded';
            $dates=[];
            foreach([$start,$end] as $endpoint) {
                if(!$endpoint||($dates&&$endpoint->format('Y-m-d')===$start->format('Y-m-d')))continue;
                $dates[]='<time datetime="'.esc_attr($endpoint->format('Y-m-d')).'">'.esc_html(wp_date($format,$endpoint->getTimestamp())).'</time>';
            }
            $date=implode('<span class="swn-event-date-separator" aria-hidden="true"> – </span>',$dates);
            $thumbnail=get_post_thumbnail_id($id);
            $image=$thumbnail?wp_get_attachment_image_url($thumbnail,'medium'):'';
            $desktop=$image?:($s['fallback_image']['url']??'');
            $responsive=$image?:($s['responsive_fallback_image']['url']??$desktop);
            $registration=get_post_meta($id,'event_registration_url',true);
            if(is_numeric($registration)){$registration=wp_get_attachment_url((int)$registration);}
            $registration=is_string($registration)?esc_url_raw($registration,['http','https']):'';
            echo '<tr data-event-search-item data-event-year="'.esc_attr($start?$start->format('Y'):'').'"><td data-label="'.esc_attr($s['name_label']).'">';
            if($desktop!=='' && get_post_meta($id,'_swn_logo_only_image',true)!=='none'){
                echo '<div class="ph image-cover"><picture><source media="(max-width: 1024px)" srcset="'.esc_url($responsive).'" width="310" height="168"><img src="'.esc_url($desktop).'" alt="'.esc_attr(get_the_title($id).' Event').'" width="86" height="64" loading="lazy"></picture></div>';
            }
            echo '<h3 class="news-event-name">'.esc_html($eventName).'</h3></td><td data-label="'.esc_attr($s['date_label']).'">'.$date.'</td><td data-label="'.esc_attr($s['venue_label']).'"><strong>'.esc_html($venue).'</strong>'.($location!==''&&stripos($venue,$location)===false&&stripos($location,$venue)===false?'<span class="swn-event-location">'.esc_html($location).'</span>':'').'<span class="swn-event-booth-number">'.esc_html('Booth no : '.$booth).'</span>'.'</td><td data-label="'.esc_attr($s['website_label']).'">';
            if($registration!==''){
                echo '<a class="button" href="'.esc_url($registration).'" target="_blank" rel="noopener">'.esc_html($s['website_button_label']).'</a>';
            }else{
                echo '<span class="button" aria-disabled="true" title="'.esc_attr($s['website_unavailable_label']).'">'.esc_html($s['website_button_label']).'</span>';
            }
            $appointment = EventAppointment::url($id, $s['appointment_url']['url'] ?? '');
            $expoUrl = \Superworld\Core\Website\Editorial::expoPageUrl($id);
            echo '</td><td data-label="'.esc_attr($s['action_label']).'">'.($expoUrl!==''?'<a class="button" href="'.esc_url($expoUrl).'" target="_blank" rel="noopener noreferrer">'.esc_html($s['details_button_label']).'</a>':'<span class="button" aria-disabled="true" title="'.esc_attr__('Our Expo Page URL has not been provided.','superworld-core').'">'.esc_html($s['details_button_label']).'</span>').'<a class="news-event-appointment" href="'.esc_url($appointment).'">'.esc_html($s['button_label']).'</a></td></tr>';
        }
        echo '</tbody></table></div></section>';
        }
        if(!$ids) { echo '<p class="news-empty" role="status">'.esc_html($s['empty_label']).'</p>'; }
        if($pages>1) {
            // Use an absolute request URL so the site link adapter does not prepend the installation path twice.
            $site=wp_parse_url(home_url('/'));
            $origin=$site['scheme'].'://'.$site['host'].(isset($site['port'])?':'.$site['port']:'');
            $uri=(string)($_SERVER['REQUEST_URI']??'');
            $base=str_starts_with($uri,'/')&&!str_starts_with($uri,'//')?$origin.$uri:home_url('/calendar/');
            echo '<nav class="pagination swn-calendar-pager" aria-label="Pagination">';
            $arrow=static function(string $side,string $label,int $target,bool $enabled)use($base):void {
                $attributes=' class="swn-calendar-page-arrow swn-calendar-page-arrow--'.esc_attr($side).'" aria-label="'.esc_attr($label).'"';
                if($enabled)echo '<a'.$attributes.' href="'.esc_url(add_query_arg('sw_page',$target,$base)).'"></a>';
                else echo '<button'.$attributes.' type="button" disabled></button>';
            };
            $arrow('previous','Previous page',$page-1,$page>1);
            for($number=1;$number<=$pages;$number++) { echo '<a href="'.esc_url(add_query_arg('sw_page',$number,$base)).'"'.($number===$page?' class="is-active" aria-current="page"':'').'>'.esc_html((string)$number).'</a>'; }
            $arrow('next','Next page',$page+1,$page<$pages);
            echo '</nav>';
        }
    }

    private static function eventDate(int $id,string $field):?\DateTimeImmutable
    {
        $value=get_post_meta($id,$field,true);
        if(!is_string($value)||trim($value)===''){return null;}
        try{return new \DateTimeImmutable($value,wp_timezone());}
        catch(\Exception){return null;}
    }
}
