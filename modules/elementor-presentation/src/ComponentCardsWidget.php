<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;

use Elementor\Controls_Manager;

/** Repeater content with one native Elementor component owning the card design. */
final class ComponentCardsWidget extends \Elementor\Widget_Base
{
    use CollectionPresentation;
    private string $collectionName;
    private array $definition;

    public function __construct($data = [], $args = null, string $name = '', array $definition = [])
    {
        $this->collectionName = $name ?: (string) ($data['widgetType'] ?? '');
        $this->definition = $definition ?: (self::definitions()[$this->collectionName] ?? []);
        parent::__construct($data, $args);
    }

    public static function definitions(): array
    {
        $definitions = [];
        foreach (get_posts(['post_type' => 'elementor_component', 'post_status' => ['draft', 'publish'], 'posts_per_page' => -1, 'meta_key' => '_swn_collection_widget', 'meta_compare' => 'EXISTS']) as $post) {
            $name = (string) get_post_meta($post->ID, '_swn_collection_widget', true);
            $fields = get_post_meta($post->ID, '_swn_collection_fields', true);
            if (!preg_match('/^swn-[a-z0-9-]+$/', $name) || !is_array($fields)) { continue; }
            $definitions[$name] = ['component_id' => $post->ID, 'title' => (string) get_post_meta($post->ID, '_swn_collection_title', true) ?: $post->post_title, 'fields' => $fields, 'presentation' => get_post_meta($post->ID, '_swn_collection_presentation', true) ?: []];
        }
        return $definitions;
    }

    public function get_name(): string { return $this->collectionName; }
    public function get_title(): string { return $this->definition['title'] ?? 'Superworld Card Collection'; }
    public function get_icon(): string { return 'eicon-posts-carousel'; }
    public function get_categories(): array { return ['superworld-native']; }
    public function get_style_depends(): array { return ['superworld-native-collections']; }
    public function get_script_depends(): array { return ['superworld-elementor-native']; }
    public function componentId(): int { return (int) ($this->definition['component_id'] ?? 0); }
    protected function is_dynamic_content(): bool { return true; }
    protected function usesComponentCards(): bool { return true; }
    protected function collectionSizingDefaults(): array { return $this->definition['presentation']['sizing'] ?? []; }

    protected function register_controls(): void
    {
        $this->start_controls_section('content', ['label' => 'Cards']);
        $this->add_control('design_id', ['type' => Controls_Manager::HIDDEN, 'default' => $this->componentId()]);
        $url = admin_url('post.php?post=' . $this->componentId() . '&action=elementor');
        $this->add_control('edit_design', ['type' => Controls_Manager::RAW_HTML, 'raw' => '<a href="' . esc_url($url) . '" target="_blank" rel="noopener">Edit shared card design</a>']);
        $fields = $this->definition['fields'] ?? [];
        if (isset($fields['image'])) { $this->add_control('show_images', ['label' => 'Show card images', 'type' => Controls_Manager::SWITCHER, 'default' => !empty($this->definition['presentation']['show_images']) ? 'yes' : '']); }
        $rows = new \Elementor\Repeater();
        foreach ($fields as $key => $field) {
            $type = $field['type'] ?? 'text';
            if (!in_array($type, ['text', 'image', 'url', 'textarea'], true)) { continue; }
            $control = ['label' => (string) ($field['label'] ?? ucfirst($key)), 'type' => match ($type) { 'image' => Controls_Manager::MEDIA, 'url' => Controls_Manager::URL, 'textarea' => Controls_Manager::TEXTAREA, default => Controls_Manager::TEXT }];
            if ($key === 'title') { $control['default'] = 'New card'; $control['label_block'] = true; }
            $rows->add_control($key, $control);
            if ($type === 'image') { $rows->add_control($key . '_alt', ['label' => 'Image description', 'type' => Controls_Manager::TEXT]); }
        }
        $this->add_control('items', ['label' => 'Cards', 'type' => Controls_Manager::REPEATER, 'fields' => $rows->get_controls(), 'default' => [], 'title_field' => '{{{ title }}}', 'prevent_empty' => false]);
        $this->end_controls_section();
        $body = isset($fields['description']) || isset($fields['label']) || isset($fields['date']);
        $this->collectionPresentation((int) ($this->definition['presentation']['columns'] ?? 4), true, false, true, $body);
    }

    private function typedValue(string $key, array $field, array $row): ?array
    {
        $value = $row[$key] ?? null;
        if (($field['type'] ?? '') === 'image') {
            $url = is_array($value) ? (string) ($value['url'] ?? '') : '';
            if ($url === '') { return null; }
            $alt = (string) ($row[$key . '_alt'] ?? $row['title'] ?? '');
            return ['$$type' => 'image', 'value' => ['src' => ['$$type' => 'image-src', 'value' => ['url' => ['$$type' => 'url', 'value' => $url], 'alt' => ['$$type' => 'string', 'value' => $alt]]], 'size' => ['$$type' => 'string', 'value' => 'full']]];
        }
        if (($field['type'] ?? '') === 'url') {
            $url = is_array($value) ? (string) ($value['url'] ?? '') : '';
            if ($url === '') { return null; }
            return ['$$type' => 'link', 'value' => ['destination' => ['$$type' => 'url', 'value' => $url], 'tag' => ['$$type' => 'string', 'value' => 'a'], 'isTargetBlank' => ['$$type' => 'boolean', 'value' => !empty($value['is_external'])]]];
        }
        return is_scalar($value) ? ['$$type' => 'escaped-html', 'value' => (string) $value] : null;
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $componentId = $this->componentId();
        if (!$componentId) { return; }
        $this->collectionOpen($s, 'components', true);
        foreach (is_array($s['items'] ?? null) ? $s['items'] : [] as $index => $row) {
            if (!is_array($row)) { continue; }
            $overrides = [];
            foreach ($this->definition['fields'] ?? [] as $key => $field) {
                $value = $this->typedValue((string) $key, $field, $row);
                if ($value === null) { continue; }
                $overrides[] = ['$$type' => 'override', 'value' => ['override_key' => (string) ($field['prop'] ?? $key), 'override_value' => $value, 'schema_source' => ['type' => 'component', 'id' => $componentId]]];
            }
            $instance = ['id' => substr(hash('sha256', $this->get_id() . '-' . ($row['_id'] ?? $index)), 0, 7), 'elType' => 'widget', 'widgetType' => 'e-component', 'settings' => ['component_instance' => ['$$type' => 'component-instance', 'value' => ['component_id' => ['$$type' => 'number', 'value' => $componentId], 'overrides' => ['$$type' => 'overrides', 'value' => $overrides]]]], 'elements' => [], 'version' => '0.0'];
            $element = \Elementor\Plugin::$instance->elements_manager->create_element_instance($instance);
            if (!$element) { continue; }
            echo '<div class="swn-item swn-component-item elementor-repeater-item-' . esc_attr((string) ($row['_id'] ?? '')) . '" role="group" aria-roledescription="slide" aria-label="' . esc_attr((string) ($row['title'] ?? '')) . '">';
            $element->print_element();
            echo '</div>';
        }
        $this->collectionClose($s, true);
    }
}
