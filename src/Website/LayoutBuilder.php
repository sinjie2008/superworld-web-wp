<?php
declare(strict_types=1);

namespace Superworld\Core\Website;

/** Converts the captured reference into independently editable Elementor sections. */
final class LayoutBuilder
{
    public static function elements(string $path, string $html): array
    {
        $html = Website::markup($html);
        if (in_array($path, ['@header', '@footer'], true)) {
            if ($path === '@footer') $html = str_replace('Terms of Use | Privacy Policy', '<a href="' . esc_url(home_url('/terms-of-use/')) . '">Terms of Use</a> | <a href="' . esc_url(home_url('/privacy-policy/')) . '">Privacy Policy</a>', $html);
            return [self::container([self::html($html)], ['_css_classes' => 'sw-reference-chrome'])];
        }
        if ($path === '/events/calendar') return [self::container([self::shortcode('[superworld_events]')], ['_css_classes' => 'sw-reference-document'])];
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $main = $dom->getElementsByTagName('main')->item(0);
        if (!$main) {
            $node = str_starts_with(trim($html), '[superworld_') ? self::shortcode($html) : self::html($html);
            return [self::container([$node], ['_css_classes' => 'sw-reference-document'])];
        }
        $children = [];
        $catalogAdded = false;
        if ($path === '/applications/automotive') {
            $ranges = (new \DOMXPath($dom))->query('.//*[contains(concat(" ",@class," ")," series-detail ")]/span', $main);
            foreach ($ranges as $range) {
                $value = trim($range->textContent);
                if ($value === '' || preg_match('/x{2,}|\btbd\b/i', $value)) $range->textContent = 'Unavailable';
            }
        }
        if (in_array($path, ['/products/general', '/products/automotive'], true)) {
            $route = Website::catalogRoutes()[$path] ?? null;
            if ($route && ($heading = $main->getElementsByTagName('h1')->item(0))) $heading->textContent = strtoupper($route['node']['name']);
            $breadcrumb = (new \DOMXPath($dom))->query('.//nav[contains(concat(" ",@class," ")," crumb ")]//*[@aria-current="page"]', $main)->item(0);
            if ($route && $breadcrumb) $breadcrumb->textContent = strtoupper($route['node']['name']);
        }
        foreach (iterator_to_array($main->childNodes) as $node) {
            if (!$node instanceof \DOMElement) continue;
            $markup = $dom->saveHTML($node);
            $class = $node->getAttribute('class');
            $id = $node->getAttribute('id');
            $native = match (true) {
                $path === '/' && str_contains($markup, 'industries-layout') => 'swc-ew-industries',
                $path === '/' && str_contains($markup, 'REGIONAL SUPPORT FOR GLOBAL CUSTOMERS') => 'swc-ew-home-regional',
                $path === '/company' && $id === 'global-presence' => 'swc-ew-global-presence',
                $path === '/company' && $id === 'milestones' => 'swc-ew-milestones',
                $path === '/company/quality' && str_contains($markup, 'lab-tabs') => 'swc-ew-validation',
                $path === '/applications' && $id === 'markets' => 'swc-ew-markets',
                $path === '/applications/communication' && $id === 'fit' => 'swc-ew-communication',
                $path === '/locations' && $id === 'regional' => 'swc-ew-locations',
                default => '',
            };
            if ($native !== '') {
                $settings = ['_element_id' => $id, '_css_classes' => 'sw-reference-native' . (str_contains($class, 'section-rule') ? ' section-rule' : '')];
                if ($heading = $node->getElementsByTagName('h2')->item(0)) $settings['title'] = trim($heading->textContent);
                $children[] = self::widget($native, $settings);
                continue;
            }
            if ($path === '/tools/spec-search' && $node->tagName !== 'nav') {
                $children[] = self::shortcode('[superworld_spec_search key="spec" title="SPECIFICATION SEARCH" catalog_url="' . esc_url(home_url('/products/')) . '"]');
                continue;
            }
            if ($path === '/inquiry' && $node->tagName !== 'nav') {
                $children[] = self::html('<section class="section-sm"><div class="container">[superworld_inquiry_cart image_placeholder="' . esc_url(Website::assetUrl() . '/media/placeholder-154x86.svg') . '" mobile_placeholder="' . esc_url(Website::assetUrl() . '/media/placeholder-72x72.svg') . '"]</div></section>');
                continue;
            }
            if ($path === '/support' && $node->getElementsByTagName('form')->length > 0) {
                $forms = iterator_to_array($node->getElementsByTagName('form'));
                foreach ($forms as $form) {
                    $form->parentNode->replaceChild($dom->createTextNode('[superworld_support_form]'), $form);
                }
                $markup = $dom->saveHTML($node);
            }
            if ($path === '/products' && $node->tagName === 'section' && str_starts_with($id, 'superworld_electronics_products_')) {
                if (!$catalogAdded) { $children[] = self::shortcode('[superworld_products key="products" allow_query="no"]'); $catalogAdded = true; }
                continue;
            }
            if ($path === '/products' && str_contains($markup, 'data-carousel="product-releases"')) {
                $xpath = new \DOMXPath($dom);
                $track = $xpath->query('.//*[@data-carousel="product-releases"]//*[contains(concat(" ",@class," ")," carousel-track ")]', $node)->item(0);
                if ($track) {
                    while ($track->firstChild) $track->removeChild($track->firstChild);
                    $track->appendChild($dom->createTextNode('[superworld_product_releases variant="index"]'));
                    $markup = $dom->saveHTML($node);
                }
            }
            if (in_array($path, ['/products/general', '/products/automotive'], true) && ($node->tagName === 'nav' && str_contains($class, 'anchor-nav') || str_contains($class, 'product-family'))) {
                if (!$catalogAdded) {
                    $group = basename($path);
                    $children[] = self::shortcode('[superworld_product_category path="' . $group . '" key="products" allow_query="no" family_visual="' . esc_url(Website::assetUrl() . '/media/placeholder-1320x420.svg') . '"]');
                    $catalogAdded = true;
                }
                continue;
            }
            if ($path === '/thank-you' && str_contains($class, 'thanks')) {
                $markup = preg_replace('~</section>\s*$~', '<p class="sw-confirmation-reference" data-sw-confirmation-reference></p></section>', $markup) ?? $markup;
            }
            if ($path === '/' && str_contains($markup, '<h2>LATEST NEWS</h2>')) {
                $xpath = new \DOMXPath($dom);
                $track = $xpath->query('.//*[contains(concat(" ",@class," ")," carousel-track ")]', $node)->item(0);
                if ($track) { while ($track->firstChild) $track->removeChild($track->firstChild); $track->appendChild($dom->createTextNode('[superworld_home_news]')); }
                $markup = $dom->saveHTML($node);
            }
            if ($path === '/' && str_contains($markup, 'data-carousel="home-releases"')) {
                $xpath = new \DOMXPath($dom);
                $track = $xpath->query('.//*[contains(concat(" ",@class," ")," carousel-track ")]', $node)->item(0);
                if ($track) {
                    while ($track->firstChild) $track->removeChild($track->firstChild);
                    $track->appendChild($dom->createTextNode('[superworld_product_releases]'));
                }
                $markup = $dom->saveHTML($node);
            }
            $children[] = self::html($markup);
        }
        return [self::container($children, [
            'html_tag' => 'main', 'css_id' => 'main-content',
            '_css_classes' => trim($main->getAttribute('class') . ' sw-reference-document'),
        ])];
    }

    public static function widget(string $type, array $settings = []): array
    {
        return ['id' => substr(bin2hex(random_bytes(8)), 0, 8), 'elType' => 'widget', 'widgetType' => $type,
            'settings' => $settings, 'elements' => []];
    }

    public static function html(string $html): array
    {
        return self::widget('html', ['html' => $html]);
    }

    public static function shortcode(string $shortcode): array
    {
        return self::widget('shortcode', ['shortcode' => $shortcode]);
    }

    public static function container(array $elements, array $settings = []): array
    {
        if (isset($settings['_css_classes'])) { $settings['css_classes'] = $settings['_css_classes']; unset($settings['_css_classes']); }
        if (isset($settings['css_id'])) { $settings['_element_id'] = $settings['css_id']; unset($settings['css_id']); }
        return ['id' => substr(bin2hex(random_bytes(8)), 0, 8), 'elType' => 'container', 'settings' => array_merge([
            'content_width' => 'full', 'flex_direction' => 'column',
            'flex_gap' => ['column' => '0', 'row' => '0', 'unit' => 'px', 'isLinked' => true],
            'padding' => ['unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => true],
            'margin' => ['unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => false],
        ], $settings), 'elements' => $elements];
    }
}
