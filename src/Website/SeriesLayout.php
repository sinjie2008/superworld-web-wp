<?php
declare(strict_types=1);

namespace Superworld\Core\Website;

use Superworld\Core\Api\AssetUrl;
use Superworld\Core\Core\Plugin;

/** Reference series layout around the live Core series table. */
final class SeriesLayout
{
    public static function render(array $node): string
    {
        $path = (string) ($node['path'] ?? '');
        $name = (string) ($node['name'] ?? '');
        $api = Plugin::api();
        $read = fn() => [$api->request('series', ['path' => $path]), $api->request('facets', ['path' => $path])];
        [$detail, $facets] = $api instanceof \Superworld\Core\Sync\ResilientApi ? $api->operation($read) : $read();
        if (is_wp_error($detail) || ($detail['resource']['path'] ?? '') !== $path) $detail = [];
        if (is_wp_error($facets) || ($facets['series']['path'] ?? '') !== $path) $facets = [];
        $breadcrumb = $detail['breadcrumb'] ?? [];
        $category = count($breadcrumb) > 1 ? (string) ($breadcrumb[count($breadcrumb) - 2]['name'] ?? '') : '';
        $group = count($breadcrumb) > 2 ? (string) ($breadcrumb[count($breadcrumb) - 3]['name'] ?? '') : '';
        $notes = ''; $image = ''; $pdf = '';
        foreach ($detail['metadata'] ?? [] as $field) {
            $key = $field['key'] ?? '';
            if ($key === 'series_notes' && is_string($field['value'] ?? null)) $notes = trim($field['value']);
            if (($field['type'] ?? '') !== 'file') continue;
            $url = AssetUrl::resolve($detail['media'][$key] ?? (AssetUrl::managedConnection() ? null : ($field['value'] ?? null)));
            if ($key === 'series_product_image' && $url !== '') $image = $url;
            if ($key === 'series_product_spec' && $url !== '' && preg_match('/\.pdf(?:[?#]|$)/i', $url)) $pdf = $url;
        }
        if ($image === '' && $path === 'general-products/emc-components/chip-array-ferrite-bead/a4k-series') $image = Website::assetUrl() . '/media/a4k-product.webp';
        if ($image === '') $image = plugin_dir_url(SUPERWORLD_CORE_FILE) . 'assets/reference/placeholder-255x195.svg';
        $intro = $notes !== '' ? $notes : 'Product introduction is unavailable.';
        $range = static function (string $key, string $unit) use ($facets): string {
            foreach ($facets['facets'] ?? [] as $facet) {
                if (($facet['key'] ?? '') !== $key) continue;
                $values = [];
                foreach ($facet['values'] ?? [] as $entry) if (isset($entry['value']) && is_numeric($entry['value'])) $values[] = (float) $entry['value'];
                if (!$values) return 'Unavailable';
                sort($values, SORT_NUMERIC); $first = (string) $values[0]; $last = (string) end($values);
                return $first . ($first === $last ? '' : '–' . $last) . ' ' . $unit;
            }
            return 'Unavailable';
        };
        $electricalLabel = 'Electrical Range';
        $electricalRange = 'Unavailable';
        foreach ([
            'acf.impedance' => ['Impedance Range', 'Ω'],
            'acf.inductance' => ['Inductance Range', 'μH'],
            'acf.power' => ['Power Range', 'W'],
            'acf.irms' => ['IRMS Range', 'mA'],
        ] as $field => [$label, $unit]) {
            $value = $range($field, $unit);
            if ($value === 'Unavailable') continue;
            $electricalLabel = $label;
            $electricalRange = $value;
            break;
        }
        $source = Website::data()['pages']['/products/general/emc/a4k'] ?? '';
        // Read the reference headings so section names remain aligned with the source template.
        $headings = []; $sourceSections = [];
        if (is_string($source) && $source !== '' && class_exists(\DOMDocument::class)) {
            $document = new \DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $document->loadHTML('<?xml encoding="UTF-8">' . $source, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors(); libxml_use_internal_errors($previous);
            $xpath = new \DOMXPath($document);
            foreach (['specifications', 'environmental', 'performance-curves', 'physical', 'tape-reel', 'soldering', 'downloads'] as $id) {
                $item = $xpath->query('//*[@id="' . $id . '"]/h2')->item(0);
                if ($item) $headings[$id] = trim($item->textContent);
            }
            $itemLabels = [
                'environmental' => ['Operating temperature', 'Storage temperature', 'Electrical reference temperature', 'Storage packaging', 'Storage temperature', 'Storage humidity'],
                'tape-reel' => ['Chip / Reel', 'Inner Box', 'Middle Box', 'Carton', 'Reel format', 'Tape dimensions', 'Tearing-off force'],
                'soldering' => ['Reflow profile', 'Reflow times', 'Profile standard', 'Hand soldering', 'Soldering conditions', 'Handling precautions'],
            ];
            foreach ($itemLabels as $id => $items) {
                foreach ($xpath->query('//*[@id="' . $id . '"]//li') as $index => $item) $item->nodeValue = ($items[$index] ?? 'Information') . ': Unavailable';
            }
            foreach ($xpath->query('//*[@id="physical"]//*[contains(concat(" ", normalize-space(@class), " "), " a4k-diagram-box ")]') as $item) $item->nodeValue = 'Drawing unavailable';
            foreach ($xpath->query('//*[@id="performance-curves"]//*[contains(concat(" ", normalize-space(@class), " "), " a4k-diagram-box ")]') as $item) $item->nodeValue = 'Performance curve unavailable';
            $downloadArticles = $xpath->query('//*[@id="downloads"]//*[contains(concat(" ", normalize-space(@class), " "), " a4k-download-grid ")]/article');
            if ($downloadArticles->length === 3) {
                $first = $downloadArticles->item(0);
                foreach ($xpath->query('.//p', $first) as $p) $p->nodeValue = $pdf ? 'Product datasheet.' : 'Datasheet unavailable.';
                foreach ($xpath->query('.//a', $first) as $link) {
                    if ($pdf) { $link->setAttribute('href', $pdf); $link->nodeValue = 'Download PDF'; }
                    else { $link->removeAttribute('href'); $link->removeAttribute('download'); $link->setAttribute('aria-disabled', 'true'); $link->nodeValue = 'Unavailable'; }
                }
                $third = $downloadArticles->item(2);
                foreach ($xpath->query('.//button', $third) as $button) {
                    $link = $document->createElement('a', 'Contact Us');
                    $link->setAttribute('class', 'button'); $link->setAttribute('href', '/support/');
                    $button->parentNode->replaceChild($link, $button);
                }
            }
            foreach (['environmental', 'performance-curves', 'physical', 'tape-reel', 'soldering', 'downloads'] as $id) {
                $element = $xpath->query('//*[@id="' . $id . '"]')->item(0);
                if ($element) $sourceSections[$id] = Website::markup($document->saveHTML($element));
            }
        }
        $labels = ['specifications'=>'Specifications', 'environmental'=>'Environmental', 'performance-curves'=>'Performance Curves', 'physical'=>'Physical Characteristics', 'tape-reel'=>'Tape & Reel', 'soldering'=>'Soldering / Washing', 'downloads'=>'Downloads & Support'];
        $heading = static fn(string $id): string => esc_html($headings[$id] ?? $labels[$id]);
        $crumb = '<a href="' . esc_url(home_url('/')) . '">HOME</a> &gt; <a href="' . esc_url(home_url('/products/')) . '">OUR PRODUCTS</a>';
        $routes = Website::catalogRoutes();
        foreach (array_slice($breadcrumb, 0, -1) as $ancestor) {
            $route = '';
            foreach ($routes as $url => $entry) if (($entry['node']['path'] ?? null) === ($ancestor['path'] ?? null)) { $route = $url; break; }
            $label = esc_html($ancestor['name'] ?? '');
            if ($label === '') continue;
            $crumb .= ' &gt; ' . ($route !== '' ? '<a href="' . esc_url(home_url($route . '/')) . '">' . $label . '</a>' : '<span>' . $label . '</span>');
        }
        $crumb .= ' &gt; <span aria-current="page">' . esc_html($name) . '</span>';
        $html = '<main id="main-content" class="page-main a4k-page sw-series-layout"><nav class="container crumb" aria-label="Breadcrumb">' . $crumb . '</nav><div class="container a4k-shell">';
        $html .= '<section class="a4k-hero" id="overview"><div class="a4k-hero-copy"><div><div class="a4k-heading-row"><h1><span>' . esc_html($name) . '</span><small>' . esc_html($category) . '</small></h1><span class="tag">' . esc_html($group) . '</span></div><div class="a4k-intro"><strong>Introduction</strong><p>' . esc_html($intro) . '</p></div></div><div class="a4k-compliance" aria-label="Product compliance status"><div><b>Compliance</b><span>Product status</span></div><div><b>R</b><span><strong>RoHS / REACH</strong>Unavailable</span></div><div><b>H</b><span><strong>Halogen</strong>Unavailable</span></div><div><b>A</b><span><strong>AEC</strong>Unavailable</span></div></div></div>';
        $html .= '<aside class="a4k-product-card" aria-label="Product summary"><div class="a4k-product-media"><div class="a4k-media-toggle" aria-label="Product media view"><button class="is-active" type="button" aria-pressed="true">Image</button><button type="button" disabled aria-label="3D view unavailable">3D View</button></div><div class="a4k-media-panel is-active"><img src="' . esc_url($image) . '" width="255" height="195" alt="' . esc_attr($name . ' product image') . '"></div></div><div class="a4k-spec-mini">';
        foreach (['Length'=>'acf.length','Width'=>'acf.width','Height'=>'acf.height'] as $label => $key) $html .= '<div><span>' . esc_html($label) . '</span><b>' . esc_html($range($key, 'mm')) . '</b></div>';
        $html .= '<div><span>SPQ</span><b>Unavailable</b></div></div>' . ($pdf ? '<a class="button" href="' . esc_url($pdf) . '">Download Datasheet</a>' : '<span class="button" aria-disabled="true">Datasheet unavailable</span>') . '</aside></section>';
        $html .= '<div class="a4k-section-nav-wrap"><strong>Product Details</strong><button class="a4k-nav-arrow" type="button" data-a4k-nav-step="-1" aria-label="Previous product detail sections">&#8249;</button><nav class="a4k-section-nav" aria-label="Product detail sections"><button class="is-active" type="button" data-a4k-section="overview">Introduction</button>';
        foreach (array_slice(array_keys($labels), 0, 6) as $id) $html .= '<button type="button" data-a4k-section="' . esc_attr($id) . '">' . $heading($id) . '</button>';
        $html .= '</nav><button class="a4k-nav-arrow" type="button" data-a4k-nav-step="1" aria-label="Next product detail sections">&#8250;</button></div><section class="a4k-section" id="specifications"><h2>' . $heading('specifications') . '</h2><div class="a4k-summary-grid"><div><span>Product Type</span><b>' . esc_html($category ?: 'Unavailable') . '</b></div><div><span>' . esc_html($electricalLabel) . '</span><b>' . esc_html($electricalRange) . '</b></div><div><span>Test Frequency</span><b>Unavailable</b></div><div><span>Operating Temp.</span><b>Unavailable</b></div></div>';
        $html .= do_shortcode('[superworld_product_series path="' . esc_attr($path) . '" key="series" section="table" allow_query="no"]') . '</section>';
        foreach (['environmental', 'performance-curves', 'physical', 'tape-reel', 'soldering', 'downloads'] as $id) {
            $html .= $sourceSections[$id] ?? '<section class="a4k-section" id="' . esc_attr($id) . '"><h2>' . $heading($id) . '</h2><p>Information unavailable.</p></section>';
        }
        $html .= '<section class="a4k-section" id="enquiry"><div class="a4k-selection-cta"><div><h2>Need help selecting components for your design?</h2><p>Share your device type, circuit area, target series, and electrical requirements so our team can help review suitable options.</p></div><div><a class="button" href="' . esc_url(home_url('/inquiry/')) . '">Send Inquiry</a><span class="button" aria-disabled="true">Brochure unavailable</span></div></div></section></div></main>';
        return $html;
    }
}
