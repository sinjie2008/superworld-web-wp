<?php
declare(strict_types=1);
defined('ABSPATH') || exit;
get_header();
$documents = get_option('superworld_website_documents', []);
$route = \Superworld\Core\Website\Website::catalogRoutes()[\Superworld\Core\Website\Website::path()] ?? null;
$key = $route && $route['type'] === 'series' ? 'product-series' : 'product-family';
$templateId = (int) ($documents['templates'][$key] ?? 0);
if ($templateId && class_exists('\Elementor\Plugin')) {
    echo \Elementor\Plugin::$instance->frontend->get_builder_content_for_display($templateId);
} else {
    echo \Superworld\Core\Website\Website::product();
}
get_footer();
