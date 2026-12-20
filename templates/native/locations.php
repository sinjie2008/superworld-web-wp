<?php
declare(strict_types=1);
/** @var array $settings */
/** @var array $items */
/** @var \Superworld\Core\Elementor\Native\Widgets\LocationsWidget $this */

?>
<div class="container swc-ew-locations__container">
    <?php $this->render_heading($settings, true); ?>
    <?php if ($items !== []) : ?>
        <div class="swc-ew-locations__map" role="group" aria-label="Interactive regional support world map">
            <div class="swc-ew-locations__map-stage">
                <?php $mapAlt = is_scalar($settings['map_alt'] ?? null) ? (string) $settings['map_alt'] : 'World map showing Superworld Electronics regional support locations'; ?>
                <img src="<?php echo esc_url($this->media_url($settings['map_image'] ?? '')); ?>" alt="<?php echo esc_attr($mapAlt); ?>" width="800" height="400" loading="lazy">
                <?php foreach ($items as $index => $item) : ?>
                    <?php $title = is_scalar($item['title'] ?? null) ? (string) $item['title'] : 'region'; $x = is_numeric($item['longitude'] ?? null) ? max(0, min(100, (float) $item['longitude'])) : 50; $y = is_numeric($item['latitude'] ?? null) ? max(0, min(100, (float) $item['latitude'])) : 50; ?>
                    <button class="swc-ew-locations__pin<?php echo $index === 0 ? ' is-active' : ''; ?>" type="button" style="--x:<?php echo esc_attr((string) $x); ?>%;--y:<?php echo esc_attr((string) $y); ?>%" data-region-pin="<?php echo esc_attr((string) $index); ?>" aria-label="<?php echo esc_attr(sprintf('Highlight %s regional support', $title)); ?>" aria-pressed="<?php echo $index === 0 ? 'true' : 'false'; ?>"></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="regions swc-ew-locations__regions" data-active-region="0">
            <?php foreach ($items as $index => $item) : ?>
                <?php $title = is_scalar($item['title'] ?? null) ? (string) $item['title'] : ''; $description = is_scalar($item['description'] ?? null) ? (string) $item['description'] : ''; $address = is_scalar($item['address'] ?? null) ? (string) $item['address'] : ''; $contact = is_scalar($item['contact'] ?? null) ? (string) $item['contact'] : ''; $link = is_array($item['link'] ?? null) ? $item['link'] : []; ?>
                <div class="swc-ew-locations__entry">
                    <article class="swc-ew-locations__region<?php echo $index === 0 ? ' is-active' : ''; ?>" tabindex="0" role="button" data-region-card="<?php echo esc_attr((string) $index); ?>" aria-label="<?php echo esc_attr(sprintf('Highlight %s on the map', $title)); ?>" aria-pressed="<?php echo $index === 0 ? 'true' : 'false'; ?>">
                        <h3><?php echo esc_html($title); ?></h3>
                        <p><?php echo wp_kses_post(nl2br(esc_html($description))); ?></p>
                        <?php if ($address !== '') : ?><p><?php echo esc_html($address); ?></p><?php endif; ?>
                        <?php if ($contact !== '') : ?><p><?php echo esc_html($contact); ?></p><?php endif; ?>
                    </article>
                    <?php if (!empty($link['url'])) : ?>
                        <a <?php echo $this->link_attributes($link); ?>><?php echo esc_html(is_scalar($item['link_label'] ?? null) ? (string) $item['link_label'] : 'Learn more'); ?></a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
