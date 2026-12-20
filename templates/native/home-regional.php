<?php
declare(strict_types=1);
/** @var array $settings */
/** @var array $items */
/** @var \Superworld\Core\Elementor\Native\Widgets\HomeRegionalWidget $this */

?>
<?php
$interactiveMap = ($settings['country_overlay'] ?? '') === 'yes';
$mapGeometry = [];
$initialCountry = '';
if ($interactiveMap) {
    $geometryFile = SUPERWORLD_CORE_PATH . 'assets/native/data/regional-map-geography.json';
    $geometryData = is_readable($geometryFile) ? json_decode((string) file_get_contents($geometryFile), true) : null;
    $mapGeometry = is_array($geometryData['countries'] ?? null) ? $geometryData['countries'] : [];
    $firstItem = reset($items);
    $initialCountry = is_string($firstItem['country_code'] ?? null) ? $firstItem['country_code'] : '';
}
?>
<div class="container swc-ew-home-regional__container">
    <?php $this->render_heading($settings, true); ?>
    <?php if ($items !== []) : ?>
        <div class="swc-ew-home-regional__map<?php echo $interactiveMap ? ' swc-ew-home-regional__map--country-overlay' : ''; ?>" role="group" aria-label="Interactive regional support world map"<?php echo $interactiveMap ? ' data-country-overlay="enabled"' : ''; ?>>
            <div class="swc-ew-home-regional__map-stage">
                <?php $mapAlt = is_scalar($settings['map_alt'] ?? null) ? (string) $settings['map_alt'] : 'World map showing Superworld Electronics regional support locations'; ?>
                <img src="<?php echo esc_url($this->media_url($settings['map_image'] ?? '')); ?>" alt="<?php echo esc_attr($mapAlt); ?>" width="800" height="400" loading="lazy">
                <?php if ($interactiveMap && $mapGeometry !== []) : ?>
                    <svg class="swc-ew-home-regional__country-layer" viewBox="0 27.8 1240 530" aria-hidden="true" focusable="false">
                        <?php foreach ($mapGeometry as $code => $path) : ?>
                            <?php if (preg_match('/^[A-Z]{3}$/', (string) $code) === 1 && is_string($path)) : ?>
                                <path data-map-country="<?php echo esc_attr((string) $code); ?>"<?php echo $code === $initialCountry ? ' class="is-active"' : ''; ?> fill-rule="evenodd" d="<?php echo esc_attr($path); ?>"></path>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </svg>
                    <p class="swc-ew-home-regional__map-attribution">Map boundaries: <a href="https://www.naturalearthdata.com/downloads/110m-cultural-vectors/110m-admin-0-countries/" target="_blank" rel="noopener">Natural Earth public-domain data</a>; Equal Earth projection.</p>
                <?php endif; ?>
                <?php foreach ($items as $index => $item) : ?>
                    <?php
                    $title = is_scalar($item['title'] ?? null) ? (string) $item['title'] : 'region';
                    $x = is_numeric($item['longitude'] ?? null) ? max(0, min(100, (float) $item['longitude'])) : 50;
                    $y = is_numeric($item['latitude'] ?? null) ? max(0, min(100, (float) $item['latitude'])) : 50;
                    $countryCode = is_string($item['country_code'] ?? null) && isset($mapGeometry[$item['country_code']]) ? $item['country_code'] : '';
                    $pinMark = $interactiveMap ? $this->media_url($item['pin_image'] ?? []) : '';
                    ?>
                    <button class="swc-ew-home-regional__pin<?php echo $pinMark !== '' ? ' swc-ew-home-regional__pin--marked' : ''; ?><?php echo $index === 0 ? ' is-active' : ''; ?>" type="button" style="--x:<?php echo esc_attr((string) $x); ?>%;--y:<?php echo esc_attr((string) $y); ?>%" data-region-pin="<?php echo esc_attr((string) $index); ?>"<?php echo $countryCode !== '' ? ' data-country-code="' . esc_attr($countryCode) . '"' : ''; ?> aria-label="<?php echo esc_attr(sprintf('Highlight %s regional support', $title)); ?>" aria-pressed="<?php echo $index === 0 ? 'true' : 'false'; ?>">
                        <?php if ($interactiveMap) : ?>
                            <svg class="swc-ew-home-regional__pin-shape" viewBox="0 0 28 37" aria-hidden="true" focusable="false">
                                <path d="M14 35C10 30 2 21 2 14a12 12 0 0 1 24 0c0 7-8 16-12 21Z"></path>
                                <circle cx="14" cy="14" r="<?php echo $pinMark !== '' ? '8.7' : '4.5'; ?>"></circle>
                            </svg>
                            <?php if ($pinMark !== '') : ?>
                                <img class="swc-ew-home-regional__pin-logo" src="<?php echo esc_url($pinMark); ?>" alt="" decoding="async">
                            <?php endif; ?>
                        <?php endif; ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="regions swc-ew-home-regional__regions" data-active-region="0"<?php echo $interactiveMap ? ' data-country-overlay="enabled"' : ''; ?>>
            <?php foreach ($items as $index => $item) : ?>
                <?php $title = is_scalar($item['title'] ?? null) ? (string) $item['title'] : ''; $description = is_scalar($item['description'] ?? null) ? (string) $item['description'] : ''; $link = is_array($item['link'] ?? null) ? $item['link'] : []; ?>
                <?php $countryCode = is_string($item['country_code'] ?? null) && isset($mapGeometry[$item['country_code']]) ? $item['country_code'] : ''; ?>
                <div class="swc-ew-home-regional__entry">
                    <article class="swc-ew-home-regional__region<?php echo $index === 0 ? ' is-active' : ''; ?>" tabindex="0" role="button" data-region-card="<?php echo esc_attr((string) $index); ?>"<?php echo $countryCode !== '' ? ' data-country-code="' . esc_attr($countryCode) . '"' : ''; ?> aria-label="<?php echo esc_attr(sprintf('Highlight %s on the map', $title)); ?>" aria-pressed="<?php echo $index === 0 ? 'true' : 'false'; ?>">
                        <h3><?php echo esc_html($title); ?></h3>
                        <p><?php echo wp_kses_post(nl2br(esc_html($description))); ?></p>
                    </article>
                    <?php if (!empty($link['url'])) : ?>
                        <a <?php echo $this->link_attributes($link); ?>><?php echo esc_html(is_scalar($item['link_label'] ?? null) ? (string) $item['link_label'] : 'Learn more'); ?></a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
