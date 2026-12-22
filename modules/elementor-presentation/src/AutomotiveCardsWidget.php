<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** Vehicle application cards share one list of catalog references and circuit notes. */
final class AutomotiveCardsWidget extends \Elementor\Widget_Base
{
    public function get_name(): string { return 'swn-automotive-cards'; }
    public function get_title(): string { return 'Superworld Automotive Bundles'; }
    public function get_icon(): string { return 'eicon-accordion'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['superworld-native-collections']; }
    protected function is_dynamic_content(): bool { return true; }

    protected function register_controls(): void
    {
        $this->start_controls_section('applications', ['label'=>'Vehicle applications']);
        $applications = new \Elementor\Repeater();
        $applications->add_control('title', ['label'=>'Application name','type'=>Controls_Manager::TEXT,'default'=>'New application','label_block'=>true]);
        $applications->add_control('type', ['label'=>'Short label','type'=>Controls_Manager::TEXT]);
        $applications->add_control('description', ['label'=>'Summary','type'=>Controls_Manager::TEXTAREA]);
        $applications->add_control('design_need', ['label'=>'Design need','type'=>Controls_Manager::TEXTAREA]);
        $applications->add_control('image', ['label'=>'Application image (optional)','type'=>Controls_Manager::MEDIA]);
        $applications->add_control('bundle_link', ['label'=>'Bundle link','type'=>Controls_Manager::URL,'default'=>['url'=>home_url('/tools/spec-search/')]]);
        $applications->add_control('number', ['label'=>'Number (optional)','type'=>Controls_Manager::TEXT,'description'=>'Leave blank to follow the item order.']);
        $applications->add_control('key', ['label'=>'Link name (optional)','type'=>Controls_Manager::TEXT,'description'=>'Keep an existing link name so links from the diagram continue to work.']);
        $applications->add_control('start_open', ['label'=>'Start expanded','type'=>Controls_Manager::SWITCHER]);
        $this->add_control('items', ['label'=>'Applications','type'=>Controls_Manager::REPEATER,'fields'=>$applications->get_controls(),'default'=>[],'title_field'=>'{{{ title }}}','prevent_empty'=>false]);
        $this->add_control('bundle_label', ['label'=>'Bundle button label','type'=>Controls_Manager::TEXT,'default'=>'View Bundle']);
        $this->add_control('design_heading', ['label'=>'Design heading','type'=>Controls_Manager::TEXT,'default'=>'Design Need']);
        $this->end_controls_section();

        $this->start_controls_section('product_mappings', ['label'=>'Shared product mappings']);
        $this->add_control('live_catalog', ['label'=>'Resolve compatible series from the live catalog',
            'type'=>Controls_Manager::SWITCHER,'return_value'=>'yes','default'=>'']);
        $families = [];
        foreach (CatalogCardsWidget::catalog() as $path=>$record) {
            if (str_starts_with($path,'automotive-products/') && ($record['node']['type'] ?? '') === 'category') {
                $families[$path] = (string) ($record['node']['name'] ?? $path);
            }
        }
        $mappings = new \Elementor\Repeater();
        $mappings->add_control('family_path', ['label'=>'Catalog component category','type'=>Controls_Manager::SELECT2,'options'=>$families,'label_block'=>true]);
        $mappings->add_control('title', ['label'=>'Display name (optional)','type'=>Controls_Manager::TEXT,'description'=>'Leave blank to use the catalog category name.']);
        $mappings->add_control('description', ['label'=>'Circuit support','type'=>Controls_Manager::TEXTAREA]);
        $mappings->add_control('image', ['label'=>'Component image (optional)','type'=>Controls_Manager::MEDIA]);
        $mappings->add_control('series_paths', ['label'=>'Catalog series','type'=>Controls_Manager::SELECT2,'options'=>CatalogCardsWidget::choices(false),'multiple'=>true,'label_block'=>true]);
        $mappings->add_control('series_labels', ['label'=>'Reference series labels','type'=>Controls_Manager::TEXTAREA,'description'=>'Enter one label per line for a series that is missing from the catalog.']);
        $mappings->add_control('search_link', ['label'=>'Compatible product search link','type'=>Controls_Manager::URL,'default'=>['url'=>home_url('/tools/spec-search/')]]);
        $mappings->add_control('dimensions', ['label'=>'Dimensions note','type'=>Controls_Manager::TEXT,'default'=>'Unavailable']);
        $familyLabels = wp_json_encode(array_map('esc_html',$families), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $this->add_control('mappings', [
            'label'=>'Product mappings used by every application','type'=>Controls_Manager::REPEATER,
            'fields'=>$mappings->get_controls(),'default'=>[],'prevent_empty'=>false,
            'title_field'=>'{{{ title || (' . $familyLabels . ')[family_path] || "New product mapping" }}}',
        ]);
        foreach (['mapping_heading'=>['Mapping heading','Component / Series Mapping'],'dimensions_label'=>['Dimensions label','Dimensions Range : LWH(mm)'],'search_label'=>['Search link label','Search compatible products']] as $key=>[$label,$default]) {
            $this->add_control($key, ['label'=>$label,'type'=>Controls_Manager::TEXT,'default'=>$default]);
        }
        $this->end_controls_section();

        $this->start_controls_section('presentation', ['label'=>'Cards and layout','tab'=>Controls_Manager::TAB_STYLE]);
        $this->add_responsive_control('columns', ['label'=>'Columns','type'=>Controls_Manager::NUMBER,'min'=>1,'max'=>3,'selectors'=>['{{WRAPPER}} .subapp-list'=>'grid-template-columns:repeat({{VALUE}},minmax(0,1fr));','{{WRAPPER}} .subapp-card.is-open'=>'grid-column:1 / -1;']]);
        $this->add_responsive_control('gap', ['label'=>'Space between cards','type'=>Controls_Manager::SLIDER,'range'=>['px'=>['min'=>0,'max'=>80]],'selectors'=>['{{WRAPPER}} .subapp-list'=>'gap:{{SIZE}}{{UNIT}};']]);
        $this->add_responsive_control('summary_padding', ['label'=>'Summary padding','type'=>Controls_Manager::DIMENSIONS,'selectors'=>['{{WRAPPER}} .subapp-trigger'=>'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_responsive_control('detail_padding', ['label'=>'Expanded card padding','type'=>Controls_Manager::DIMENSIONS,'selectors'=>['{{WRAPPER}} .subapp-panel'=>'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};']]);
        $this->add_control('title_color', ['label'=>'Heading color','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .subapp-title h3'=>'color:{{VALUE}};']]);
        $this->add_control('text_color', ['label'=>'Text color','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} :is(.subapp-desc,.subapp-type,.panel-block p,.component-desc)'=>'color:{{VALUE}};']]);
        $this->add_control('card_background', ['label'=>'Card background','type'=>Controls_Manager::COLOR,'selectors'=>['{{WRAPPER}} .subapp-card'=>'background-color:{{VALUE}};']]);
        $this->add_group_control(\Elementor\Group_Control_Border::get_type(), ['name'=>'card_border','selector'=>'{{WRAPPER}} .subapp-card']);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name'=>'title_typography','label'=>'Heading typography','selector'=>'{{WRAPPER}} .subapp-title h3']);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name'=>'text_typography','label'=>'Summary typography','selector'=>'{{WRAPPER}} .subapp-desc']);
        $this->end_controls_section();
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $catalog = CatalogCardsWidget::catalog();
        $items = array_values(array_filter(is_array($settings['items'] ?? null) ? $settings['items'] : [], 'is_array'));
        $used = [];
        $labels = ButtonControls::labels($this->get_name(), $settings);
        $search = trim(wp_strip_all_tags((string) ($settings['search_label'] ?? '')));
        echo '<div class="subapp-list"';
        if ($search !== '' && $search !== 'Search compatible products') { echo ' data-swn-search-label="' . esc_attr($search) . '"'; }
        if (isset($labels['support'])) { echo ' data-swn-support-label="' . esc_attr($labels['support']) . '"'; }
        echo '>';
        foreach ($items as $index=>$row) {
            $key = sanitize_title(trim((string) ($row['key'] ?? '')) ?: (string) ($row['title'] ?? ''));
            $key = $key ?: 'application';
            if (isset($used[$key])) { $key .= '-' . sanitize_key((string) ($row['_id'] ?? $index)); }
            $used[$key] = true;
            $this->renderCard($row,$settings,$catalog,'automotive-'.$key,$index);
        }
        echo '</div>';
    }

    private function renderCard(array $row, array $settings, array $catalog, string $id, int $index): void
    {
        $open = ($row['start_open'] ?? '') === 'yes';
        $title = (string) ($row['title'] ?? '');
        $number = trim((string) ($row['number'] ?? '')) ?: sprintf('%02d',$index+1);
        echo '<article class="subapp-card' . ($open?' is-open':'') . ' elementor-repeater-item-' . esc_attr((string)($row['_id']??'')) . '" id="' . esc_attr($id) . '" data-subapp-card>';
        echo '<div class="subapp-summary"><button class="subapp-trigger" type="button" aria-expanded="' . ($open?'true':'false') . '" aria-controls="' . esc_attr($id.'-panel') . '">';
        echo '<span class="subapp-no">' . esc_html($number) . '</span><span class="subapp-image">';
        $this->renderImage($row['image'] ?? [],$title);
        echo '</span><span class="subapp-title"><h3>' . esc_html($title) . '</h3><small class="subapp-type">' . esc_html((string)($row['type']??'')) . '</small></span>';
        echo '<span class="subapp-desc">' . esc_html((string)($row['description']??'')) . '</span></button><div class="subapp-actions">';
        if (($settings['live_catalog'] ?? '') === 'yes') {
            echo '<a class="system-action-btn bundle-btn" aria-disabled="true">' . esc_html((string) ($settings['bundle_label'] ?? 'View Bundle')) . '</a>';
        } else {
            $this->renderLink('bundle-'.$id,$row['bundle_link']??[],'system-action-btn bundle-btn',(string)($settings['bundle_label']??'View Bundle'));
        }
        echo '<button class="accordion-icon" type="button" aria-label="' . esc_attr('Toggle '.$title) . '">' . ($open?'−':'+') . '</button></div></div>';
        echo '<div class="subapp-panel' . ($open?' is-open':'') . '" id="' . esc_attr($id.'-panel') . '"' . ($open?'':' hidden') . '><div class="subapp-panel-grid">';
        echo '<div class="design-block panel-block"><h4>' . esc_html((string)($settings['design_heading']??'Design Need')) . '</h4><p>' . esc_html((string)($row['design_need']??'')) . '</p></div>';
        echo '<div><h4 class="mapping-title">' . esc_html((string)($settings['mapping_heading']??'Component / Series Mapping')) . '</h4><div class="mapping-list">';
        foreach (is_array($settings['mappings']??null)?$settings['mappings']:[] as $mappingIndex=>$mapping) {
            if (is_array($mapping)) { $this->renderMapping($mapping,$settings,$catalog,$id.'-'.$mappingIndex); }
        }
        echo '</div></div></div></div></article>';
    }

    private function renderMapping(array $mapping, array $settings, array $catalog, string $id): void
    {
        $path = (string) ($mapping['family_path'] ?? '');
        $family = $catalog[$path]['node'] ?? [];
        $title = trim((string) ($mapping['title'] ?? '')) ?: (string) ($family['name'] ?? '');
        echo '<div class="mapping-row"';
        if ($family) { echo ' data-swn-catalog-path="' . esc_attr($path) . '"'; }
        echo '><div class="component-image-placeholder">';
        $this->renderImage($mapping['image'] ?? [],$title);
        echo '</div><div><div class="component-name">' . esc_html($title) . '</div><div class="component-desc">' . esc_html((string)($mapping['description']??'')) . '</div></div><div class="series-chips">';
        $series = [];
        foreach (is_array($mapping['series_paths']??null)?$mapping['series_paths']:[] as $seriesPath) {
            if (!is_string($seriesPath)) { continue; }
            $record = $catalog[$seriesPath] ?? [];
            if (($record['type']??'') === 'series') { $series[] = (string) ($record['node']['name']??''); }
        }
        array_push($series,...(preg_split('/\R/u',(string)($mapping['series_labels']??''))?:[]));
        foreach (array_unique(array_filter(array_map('trim',$series))) as $label) {
            echo '<button class="series-chip" type="button" aria-expanded="false" aria-label="' . esc_attr('Show dimensions for '.$label) . '">' . esc_html($label) . '</button>';
        }
        echo '</div><div class="series-detail" aria-label="Series dimensions" hidden><strong>' . esc_html((string)($settings['dimensions_label']??'Dimensions Range : LWH(mm)')) . '</strong><span>' . esc_html((string)($mapping['dimensions']??'Unavailable')) . '</span>';
        if (($settings['live_catalog'] ?? '') !== 'yes') {
            $this->renderLink('series-'.$id,$mapping['search_link']??[],'',(string)($settings['search_label']??'Search compatible products'));
        }
        echo '</div></div>';
    }

    private function renderImage(array $image, string $alt): void
    {
        if (!empty($image['url'])) { echo '<img src="' . esc_url($image['url']) . '" alt="' . esc_attr($alt) . '" loading="lazy">'; }
        else { echo 'IMAGE'; }
    }

    private function renderLink(string $key, array $link, string $class, string $label): void
    {
        if (empty($link['url'])) { return; }
        $this->add_link_attributes($key,$link);
        echo '<a' . ($class!==''?' class="'.esc_attr($class).'"':'') . ' ' . $this->get_render_attribute_string($key) . ' data-link>' . esc_html($label) . '</a>';
    }
}
