<?php
declare(strict_types=1);

namespace Superworld\Core\Core;

final class Assets
{
    public function registerHooks(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'register']);
        add_action('wp_enqueue_scripts', [$this, 'discover'], 20);
        // Editor AJAX fragments may arrive after the initial document head/footer.
        add_action('elementor/preview/enqueue_scripts', [$this, 'parts']);
        add_action('elementor/preview/enqueue_scripts', [$this, 'components']);
        add_action('elementor/preview/enqueue_scripts', [$this, 'forms']);
        add_action('elementor/frontend/after_enqueue_scripts', [$this, 'discover']);
    }

    public function register(): void
    {
        $url = plugin_dir_url(SUPERWORLD_CORE_FILE);
        wp_register_style('superworld-catalog', $url . 'assets/dist/catalog.css', [], SUPERWORLD_CORE_VERSION);
        wp_register_script('superworld-parts', $url . 'assets/dist/parts.js', [], SUPERWORLD_CORE_VERSION, ['in_footer' => true]);
        wp_register_style('superworld-components', $url . 'assets/dist/components.css', [],
            (string) filemtime(SUPERWORLD_CORE_PATH . 'assets/dist/components.css'));
        wp_register_script('superworld-components', $url . 'assets/dist/components.js', [],
            (string) filemtime(SUPERWORLD_CORE_PATH . 'assets/dist/components.js'), ['in_footer' => true]);
        wp_register_style('superworld-forms', $url . 'assets/dist/forms.css', [], SUPERWORLD_CORE_VERSION);
        wp_register_script('superworld-forms', $url . 'assets/dist/forms.js', [],
            (string) filemtime(SUPERWORLD_CORE_PATH . 'assets/dist/forms.js'), ['in_footer' => true]);
    }

    public function catalog(): void
    {
        $this->register();
        wp_enqueue_style('superworld-catalog');
        // Shortcodes rendered after wp_head still need their component stylesheet.
        if (did_action('wp_head') && !wp_style_is('superworld-catalog', 'done')) {
            wp_print_styles('superworld-catalog');
        }
    }

    public function parts(): void
    {
        $this->catalog();
        $this->formsBridge();
        wp_enqueue_script('superworld-parts');
    }

    public function components(): void
    {
        $this->register();
        wp_enqueue_style('superworld-components');
        wp_enqueue_script('superworld-components');
        $this->formsBridge();
        if (did_action('wp_head') && !wp_style_is('superworld-components', 'done')) {
            wp_print_styles('superworld-components');
        }
    }

    /** Selection persistence also runs on catalog pages without a form widget. */
    public function formsBridge(): void
    {
        $this->register();
        if (!wp_scripts()->get_data('superworld-forms', 'data')) {
            $urls = [];
            foreach (['session', 'cart', 'categories', 'submit'] as $route) {
                $urls[$route] = rest_url('superworld/v1/forms/' . $route);
            }
            wp_localize_script('superworld-forms', 'SuperworldForms', [
                'urls' => $urls, 'config' => \Superworld\Core\Forms\FormConfig::clientConfig(),
            ]);
        }
        wp_enqueue_script('superworld-forms');
    }

    public function forms(): void
    {
        $this->formsBridge();
        wp_enqueue_style('superworld-forms');
        if (did_action('wp_head') && !wp_style_is('superworld-forms', 'done')) {
            wp_print_styles('superworld-forms');
        }
    }

    public function discover(): void
    {
        $post = get_post();
        if (!$post) {
            return;
        }
        $content = $post->post_content;
        foreach (['superworld_inquiry_cart', 'superworld_support_form'] as $tag) {
            if (has_shortcode($content, $tag)) {
                $this->forms();
                break;
            }
        }
        foreach (['superworld_products', 'superworld_product_category', 'superworld_product_family', 'superworld_product_series', 'superworld_spec_search'] as $tag) {
            if (has_shortcode($content, $tag)) {
                $this->components();
                break;
            }
        }
        // Detection is an optimization. Render callbacks also enqueue, including templates.
        if (has_shortcode($content, 'superworld_parts')) {
            $this->parts();
        } elseif (has_shortcode($content, 'superworld_catalog')) {
            $this->catalog();
        }
    }
}
