<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

final class BrochureCardWidget extends \Elementor\Widget_Base
{
    public function get_name(): string { return 'swn-brochure-card'; }
    public function get_title(): string { return 'Superworld Brochure Card'; }
    public function get_icon(): string { return 'eicon-document-file'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['swn-brochures']; }
    public function get_script_depends(): array { return ['swn-brochures']; }
    protected function is_dynamic_content(): bool { return true; }
    protected function register_controls(): void
    {
        $this->start_controls_section('brochure', ['label'=>'Brochure']);
        $this->add_control('title',['label'=>'Title','type'=>Controls_Manager::TEXT,'label_block'=>true]);
        $this->add_control('cover',['label'=>'Front cover','type'=>Controls_Manager::MEDIA,'media_types'=>['image']]);
        $this->add_control('pdf',['label'=>'PDF document','type'=>Controls_Manager::MEDIA,'media_types'=>['application/pdf']]);
        $this->add_control('language',['label'=>'Language','type'=>Controls_Manager::TEXT,'default'=>'English']);
        $this->add_control('view_label',['label'=>'Preview button','type'=>Controls_Manager::TEXT,'default'=>'View Brochure']);
        $this->add_control('download_label',['label'=>'Download button','type'=>Controls_Manager::TEXT,'default'=>'Download PDF']);
        $this->end_controls_section();
    }
    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $title = trim((string)($s['title']??''));
        $pdf = absint($s['pdf']['id']??0);
        $cover = absint($s['cover']['id']??0);
        $url = $pdf && get_post_mime_type($pdf) === 'application/pdf' ? wp_get_attachment_url($pdf) : '';
        if (!Brochures::matches($title, $pdf)) return;
        if (!$title || !$url) {
            if (current_user_can('edit_posts')) echo '<p class="swn-brochure-empty">Choose a PDF and enter a brochure title.</p>';
            return;
        }
        $path = get_attached_file($pdf);
        $n = $path && is_file($path) ? (int)wp_filesize($path) : (int)(wp_get_attachment_metadata($pdf)['filesize']??0);
        $size = $n > 0 ? number_format_i18n($n / 1000000, 2) . ' MB' : '';
        $filename = wp_basename($path ?: (string)wp_parse_url($url,PHP_URL_PATH));
        $view = $s['view_label'] ?: 'View Brochure';
        $download = $s['download_label'] ?: 'Download PDF';
        $heading = 'swn-brochure-title-' . $this->get_id();
        $image = $cover ? wp_get_attachment_image($cover,'large',false,['loading'=>'lazy','decoding'=>'async']) : '';
        $attrs = ' href="' . esc_url($url) . '" data-brochure-view data-pdf-name="' . esc_attr($filename) . '"';
        echo '<article class="swn-brochure-card" aria-labelledby="'.esc_attr($heading).'">';
        if ($image) echo '<a class="swn-brochure-cover"'.$attrs.' aria-label="'.esc_attr($view . ': ' . $title).'">'.$image.'</a>';
        echo '<div class="swn-brochure-info"><div class="swn-brochure-meta"><span>PDF</span><span>'.esc_html((string)($s['language']?:'English')).'</span>';
        if ($size !== '') echo '<span>'.esc_html($size).'</span>';
        echo '</div><h2 id="'.esc_attr($heading).'">'.esc_html($title).'</h2><div class="swn-brochure-actions">';
        echo '<a class="swn-brochure-primary"'.$attrs.'>'.esc_html($view).'</a>';
        echo '<a class="swn-brochure-secondary" href="'.esc_url($url).'" download="'.esc_attr($filename).'">'.esc_html($download).'</a></div></div></article>';
    }
}
