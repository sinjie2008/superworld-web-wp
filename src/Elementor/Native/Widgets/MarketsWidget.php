<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Widgets;

use Elementor\Controls_Manager;
use Elementor\Repeater;
use Superworld\Core\Elementor\Native\BaseWidget;
use Superworld\Core\Elementor\Native\Defaults\MarketsDefaults;

final class MarketsWidget extends BaseWidget
{
    public const ID = 'swc-ew-markets';
    public const TITLE = 'Application Markets Explorer';
    public const DESCRIPTION = 'Expandable application market cards with searchable application lists.';
    public const ASSET = 'markets';

    protected function register_content_controls(): void
    {
        $this->start_controls_section('section_heading', ['label' => __('Heading', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $this->add_heading_controls('APPLICATION MARKETS', 'Explore the key markets we support and the system needs behind each application.');
        $this->end_controls_section();

        $marketFields = new Repeater();
        $marketFields->add_control('key', ['label' => __('Stable market key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => 'market']);
        $marketFields->add_control('title', ['label' => __('Market name', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => __('New Market', 'superworld-core')]);
        $marketFields->add_control('description', ['label' => __('Description', 'superworld-core'), 'type' => Controls_Manager::TEXTAREA, 'default' => '']);
        $marketFields->add_control('image', ['label' => __('Market image', 'superworld-core'), 'type' => Controls_Manager::MEDIA, 'default' => []]);
        $marketFields->add_control('link', ['label' => __('More details URL', 'superworld-core'), 'type' => Controls_Manager::URL, 'default' => ['url' => ''], 'placeholder' => 'https://']);

        $this->start_controls_section('section_markets', ['label' => __('Markets', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $marketDefaults = MarketsDefaults::markets();
        foreach ($marketDefaults as &$marketDefault) { $marketDefault['image'] = ['url' => $this->asset('placeholder-360x250.svg')]; }
        unset($marketDefault);
        $this->add_control('markets', [
            'label' => __('Market cards', 'superworld-core'),
            'type' => Controls_Manager::REPEATER,
            'fields' => $marketFields->get_controls(),
            'title_field' => '{{{ title }}}',
            'default' => $marketDefaults,
        ]);
        $this->end_controls_section();

        $applicationFields = new Repeater();
        $applicationFields->add_control('market_key', ['label' => __('Market key', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'description' => __('Must match a market card stable key.', 'superworld-core'), 'default' => 'ai-hpc']);
        $applicationFields->add_control('title', ['label' => __('Application name', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => __('Application', 'superworld-core')]);
        $applicationFields->add_control('components', ['label' => __('Related circuits / components', 'superworld-core'), 'type' => Controls_Manager::TEXTAREA, 'description' => __('Separate entries with commas.', 'superworld-core'), 'default' => '']);
        $applicationFields->add_control('image', ['label' => __('Application image', 'superworld-core'), 'type' => Controls_Manager::MEDIA, 'default' => []]);
        $applicationFields->add_control('link_label', ['label' => __('Link label', 'superworld-core'), 'type' => Controls_Manager::TEXT, 'default' => __('Explore application', 'superworld-core')]);
        $applicationFields->add_control('link', ['label' => __('Application URL', 'superworld-core'), 'type' => Controls_Manager::URL, 'default' => ['url' => ''], 'placeholder' => 'https://']);

        $this->start_controls_section('section_applications', ['label' => __('Applications', 'superworld-core'), 'tab' => Controls_Manager::TAB_CONTENT]);
        $this->add_control('applications', [
            'label' => __('Application items', 'superworld-core'),
            'type' => Controls_Manager::REPEATER,
            'fields' => $applicationFields->get_controls(),
            'title_field' => '{{{ title }}}',
            'default' => MarketsDefaults::applications(),
        ]);
        $this->end_controls_section();
    }

    protected function primary_rows_key(): string
    {
        return 'markets';
    }

    protected function render(): void
    {
        $settings = $this->get_settings_for_display();
        $items = $this->rows('markets');
        require SUPERWORLD_CORE_PATH . 'templates/native/markets.php';
    }
}
