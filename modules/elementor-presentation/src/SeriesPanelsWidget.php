<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** Editable shared guidance around the existing catalog-backed specifications. */
final class SeriesPanelsWidget extends \Elementor\Widget_Base
{
    use CollectionPresentation;

    public function get_name(): string { return 'swn-series-panels'; }
    public function get_title(): string { return 'Superworld Series Information Panels'; }
    public function get_icon(): string { return 'eicon-posts-grid'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['superworld-native-collections']; }
    protected function is_dynamic_content(): bool { return true; }
    protected function preservesCollectionGrid(): bool { return true; }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label'=>'Series panels']);
        $this->add_control('panel_type', [
            'label'=>'Panel type','type'=>Controls_Manager::SELECT,'default'=>'information',
            'options'=>['information'=>'Information','diagram'=>'Drawing notice'],
        ]);
        $rows = new \Elementor\Repeater();
        $rows->add_control('title', ['label'=>'Heading','type'=>Controls_Manager::TEXT,'default'=>'New panel','label_block'=>true]);
        $rows->add_control('description', ['label'=>'Details','type'=>Controls_Manager::WYSIWYG]);
        $rows->add_control('notice', ['label'=>'Drawing notice','type'=>Controls_Manager::TEXT,'description'=>'Used in the Drawing notice panel type.']);
        $rows->add_control('shared_notice', ['label'=>'Shared drawing notice','type'=>Controls_Manager::TEXT,'description'=>'Shown only when this series uses the same validated image for this drawing and the related dimension drawing.']);
        $rows->add_control('metadata_bindings', [
            'label'=>'Series metadata bindings','type'=>Controls_Manager::TEXTAREA,'default'=>'',
            'description'=>'Optional JSON map from detail tokens such as {{meta:operating_temp}} to metadata keys.',
        ]);
        $imageFields = [''=>'No drawing'];
        foreach (Context::ENGINEERING_IMAGE_FIELDS as $field) {
            $imageFields[$field] = ucwords(str_replace('_', ' ', $field));
        }
        $rows->add_control('image_field', [
            'label'=>'Series drawing','type'=>Controls_Manager::SELECT,'options'=>$imageFields,'default'=>'',
            'description'=>'Optional validated image field from the current series.',
        ]);
        $this->add_control('items', ['label'=>'Panels','type'=>Controls_Manager::REPEATER,'fields'=>$rows->get_controls(),'default'=>[],'title_field'=>'{{{ title }}}','prevent_empty'=>false]);
        $this->end_controls_section();
        $this->collectionPresentation(2, false, false, true);
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $diagram = ($settings['panel_type'] ?? '') === 'diagram';
        echo '<div class="swn-collection a4k-two-col">';
        foreach (is_array($settings['items'] ?? null) ? $settings['items'] : [] as $row) {
            if (!is_array($row)) { continue; }
            $sourceDescription = (string) ($row['description'] ?? '');
            $hasMetadataBindings = preg_match('/\{\{meta:[a-z][a-z0-9_]*\}\}/i', $sourceDescription) === 1;
            $description = self::resolveMetadataBindings(
                $sourceDescription,
                $row['metadata_bindings'] ?? ''
            );
            $field = sanitize_key((string) ($row['image_field'] ?? ''));
            $rowDiagram = $diagram || $field !== '';
            $rowClass = $rowDiagram ? 'a4k-diagram-card' : 'a4k-info-card';
            $image = in_array($field, Context::ENGINEERING_IMAGE_FIELDS, true) ? Context::image($field) : [];
            $shared = $field === 'physical_pcb_layout'
                && Context::engineeringImagesShare('physical_pcb_layout', 'physical_dimension_drawing');
            $bindings = $row['metadata_bindings'] ?? [];
            if (is_string($bindings)) { $bindings = json_decode($bindings, true); }
            $keys = is_array($bindings) ? array_values(array_filter($bindings, 'is_string')) : [];
            $bound = $hasMetadataBindings && $keys
                ? ' data-swn-series-keys="' . esc_attr(implode(' ', $keys)) . '"' : '';
            if (!$bound && !$diagram && $hasMetadataBindings && !self::hasMeaningfulText($description)
                && !self::hasMeaningfulStaticContent($sourceDescription)) {
                continue;
            }
            echo '<article class="swn-item ' . $rowClass . ' elementor-repeater-item-' . esc_attr((string) ($row['_id'] ?? '')) . '"' . $bound . '>';
            echo '<h3 class="swn-item-title">' . esc_html((string) ($row['title'] ?? '')) . '</h3>';
            $details = new \WP_HTML_Tag_Processor(wp_kses_post(wpautop($description)));
            while ($details->next_tag()) {
                if (in_array($details->get_tag(), ['P','UL','OL'], true)) { $details->add_class('swn-item-description'); }
            }
            echo $details->get_updated_html();
            if ($rowDiagram) {
                echo '<div class="a4k-diagram-box">';
                if ($shared && trim((string) ($row['shared_notice'] ?? '')) !== '') {
                    echo '<span>' . esc_html((string) $row['shared_notice']) . '</span>';
                } elseif (!empty($image['url'])) {
                    echo '<img class="a4k-diagram-image" src="' . esc_url($image['url']) . '" alt="' . esc_attr((string) ($image['alt'] ?? '')) . '" loading="lazy">';
                } else {
                    $notice = (string) ($row['notice'] ?? '');
                    if ($notice !== '') { echo '<span>' . esc_html($notice) . '</span>'; }
                }
                echo '</div>';
            }
            echo '</article>';
        }
        echo '</div>';
    }

    private static function resolveMetadataBindings(string $description, $rawBindings): string
    {
        $tokenPattern = '/\{\{meta:([a-z][a-z0-9_]*)\}\}/i';
        if (!preg_match($tokenPattern, $description)) { return $description; }
        $bindings = is_array($rawBindings) ? $rawBindings : (is_string($rawBindings) ? json_decode($rawBindings, true) : null);
        $values = [];
        foreach (is_array($bindings) ? $bindings : [] as $token => $key) {
            if (is_string($token) && preg_match('/^[a-z][a-z0-9_]*$/iD', $token) && is_string($key)) {
                $value = Context::seriesMetadataValue($key);
                $values[$token] = self::hasMeaningfulText($value) ? $value : null;
            }
        }
        $description = preg_replace_callback('~<li\b[^>]*>.*?</li>~is', static function (array $match) use ($values, $tokenPattern): string {
            preg_match_all($tokenPattern, $match[0], $tokens);
            foreach ($tokens[1] as $token) {
                if (!isset($values[$token]) || $values[$token] === null) { return ''; }
            }
            return preg_replace_callback($tokenPattern, static fn(array $token): string => esc_html((string) $values[$token[1]]), $match[0]) ?? $match[0];
        }, $description) ?? $description;
        $description = preg_replace_callback($tokenPattern, static function (array $token) use ($values): string {
            return isset($values[$token[1]]) ? esc_html($values[$token[1]]) : '';
        }, $description) ?? $description;
        return preg_replace('~<(ul|ol)\b[^>]*>\s*</\1>~i', '', $description) ?? $description;
    }

    private static function hasMeaningfulStaticContent(string $description): bool
    {
        $tokenPattern = '\{\{meta:[a-z][a-z0-9_]*\}\}';
        $static = preg_replace('~<(p|li)\b[^>]*>.*?' . $tokenPattern . '.*?</\1>~is', '', $description) ?? $description;
        $static = preg_replace('~' . $tokenPattern . '~i', '', $static) ?? $static;
        return self::hasMeaningfulText($static);
    }

    private static function hasMeaningfulText(?string $value): bool
    {
        $text = html_entity_decode(wp_strip_all_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/[\s\x{00a0}]+/u', ' ', $text) ?? $text);
        return $text !== '' && preg_match('/^(?:[-–—−?\/\s]+|n\s*\/\s*a|none|null|undefined|unknown|tbd|not\s+(?:applicable|available|provided|specified|supported|tested))\.?$/iuD', $text) !== 1;
    }
}
