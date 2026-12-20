<?php
declare(strict_types=1);
/** @var array $settings */
/** @var array $items */
/** @var array $details */
/** @var \Superworld\Core\Elementor\Native\Widgets\GlobalPresenceWidget $this */

?>
<div class="container swc-ew-global-presence__container">
    <div class="swc-ew-global-presence__copy">
        <div class="swc-ew-global-presence__intro">
            <?php $this->render_heading($settings); ?>
        </div>
        <div class="swc-ew-global-presence__details">
            <?php foreach ($details as $detail) : ?>
                <?php if (!is_array($detail)) { continue; } ?>
                <div class="swc-ew-global-presence__detail">
                    <h3><?php echo esc_html(is_scalar($detail['title'] ?? null) ? (string) $detail['title'] : ''); ?></h3>
                    <p><?php echo esc_html(is_scalar($detail['description'] ?? null) ? (string) $detail['description'] : ''); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="swc-ew-global-presence__map" role="group" aria-label="Interactive global presence world map">
        <div class="swc-ew-global-presence__map-stage">
            <?php $mapAlt = is_scalar($settings['map_alt'] ?? null) ? (string) $settings['map_alt'] : 'World map showing Superworld Electronics global presence'; ?>
            <img src="<?php echo esc_url($this->media_url($settings['map_image'] ?? '')); ?>" alt="<?php echo esc_attr($mapAlt); ?>" width="800" height="400" loading="lazy">
            <?php foreach ($items as $index => $item) : ?>
                <?php $title = is_scalar($item['title'] ?? null) ? (string) $item['title'] : 'region'; $x = is_numeric($item['longitude'] ?? null) ? max(0, min(100, (float) $item['longitude'])) : 50; $y = is_numeric($item['latitude'] ?? null) ? max(0, min(100, (float) $item['latitude'])) : 50; ?>
                <button class="swc-ew-global-presence__pin<?php echo $index === 0 ? ' is-active' : ''; ?>" type="button" style="--x:<?php echo esc_attr((string) $x); ?>%;--y:<?php echo esc_attr((string) $y); ?>%" data-company-region-pin="<?php echo esc_attr((string) $index); ?>" aria-label="<?php echo esc_attr(sprintf('Highlight %s global presence', $title)); ?>" aria-pressed="<?php echo $index === 0 ? 'true' : 'false'; ?>"></button>
            <?php endforeach; ?>
        </div>
    </div>
</div>

