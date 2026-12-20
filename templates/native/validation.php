<?php
declare(strict_types=1);
$autoplay = is_scalar( $settings['autoplay'] ?? null ) ? (string) $settings['autoplay'] : '';
$interval = is_numeric( $settings['interval'] ?? null ) ? (string) $settings['interval'] : '4500';
$tabs = [];
foreach ( $items as $item ) {
    if ( ! is_array( $item ) || ! is_string( $item['tab_key'] ?? null ) || $item['tab_key'] === '' ) {
        continue;
    }

    $key = sanitize_key( $item['tab_key'] );
    $tabs[ $key ] = [
        'key' => $key,
        'number' => $item['tab_number'],
        'title' => $item['tab_title'],
    ];
}
$tab_id_prefix = 'swc-validation-' . sanitize_html_class( $this->get_id() );
?>
<div class="container swc-ew-validation__inner" data-autoplay="<?php echo esc_attr( $autoplay ); ?>" data-interval="<?php echo esc_attr( $interval ); ?>">
    <?php $this->render_heading( $settings, true ); ?>
    <?php if ( $tabs ) : ?>
        <div class="swc-ew-validation__tabs" role="tablist" aria-label="Validation capabilities">
            <?php $tab_index = 0; foreach ( $tabs as $tab ) : ?><button type="button" class="swc-ew-validation__tab<?php echo 0 === $tab_index ? ' is-active' : ''; ?>" role="tab" id="<?php echo esc_attr( $tab_id_prefix . '-tab-' . $tab['key'] ); ?>" aria-controls="<?php echo esc_attr( $tab_id_prefix . '-panel-' . $tab['key'] ); ?>" aria-selected="<?php echo 0 === $tab_index ? 'true' : 'false'; ?>" tabindex="<?php echo 0 === $tab_index ? '0' : '-1'; ?>" data-tab="<?php echo esc_attr( $tab['key'] ); ?>"><span><?php echo esc_html( $tab['number'] ); ?></span><strong><?php echo esc_html( $tab['title'] ); ?></strong></button><?php ++$tab_index; endforeach; ?>
        </div>
        <div class="swc-ew-validation__panels">
            <?php $tab_index = 0; foreach ( $tabs as $tab ) : $slides = array_values( array_filter( $items, static fn ( $item ): bool => is_array( $item ) && sanitize_key( (string) ( $item['tab_key'] ?? '' ) ) === $tab['key'] ) ); ?>
                <section class="swc-ew-validation__panel<?php echo 0 === $tab_index ? ' is-active' : ''; ?>" id="<?php echo esc_attr( $tab_id_prefix . '-panel-' . $tab['key'] ); ?>" role="tabpanel" aria-labelledby="<?php echo esc_attr( $tab_id_prefix . '-tab-' . $tab['key'] ); ?>" data-panel="<?php echo esc_attr( $tab['key'] ); ?>" <?php echo 0 === $tab_index ? '' : 'hidden'; ?>>
                    <div class="swc-ew-validation__visual"><div class="swc-ew-validation__track">
                        <?php foreach ( $slides as $index => $slide ) : $src = $this->media_url( $slide['image'] ?? '' ); ?>
                            <div class="swc-ew-validation__visual-slide" data-slide="<?php echo esc_attr( (string) $index ); ?>"><?php if ( $src ) : ?><img src="<?php echo esc_url( $src ); ?>" alt="<?php echo esc_attr( (string) $slide['title'] ); ?>" loading="lazy" /><?php else : ?><div class="swc-ew-validation__placeholder"><span>Image Placeholder</span><strong><?php echo esc_html( (string) $slide['title'] ); ?></strong><small>740 × 640 px</small></div><?php endif; ?></div>
                        <?php endforeach; ?>
                    </div></div>
                    <div class="swc-ew-validation__content" aria-live="polite">
                        <div class="swc-ew-validation__wrap">
                        <?php foreach ( $slides as $index => $slide ) : $entries = preg_split( '/\r\n|\r|\n/', (string) ( $slide['items'] ?? '' ) ); ?>
                            <article class="swc-ew-validation__slide<?php echo 0 === $index ? ' is-active' : ''; ?>" data-slide="<?php echo esc_attr( (string) $index ); ?>" <?php echo 0 === $index ? '' : 'hidden'; ?>><span class="swc-ew-validation__small-label"><?php echo esc_html( $tab['title'] . ' / ' . str_pad( (string) ( $index + 1 ), 2, '0', STR_PAD_LEFT ) ); ?></span><h3><?php echo esc_html( (string) ( $slide['title'] ?? '' ) ); ?></h3><p><?php echo esc_html( (string) ( $slide['description'] ?? '' ) ); ?></p><?php if ( ! empty( $slide['group_title'] ) ) : ?><div class="swc-ew-validation__group"><h4><?php echo esc_html( (string) $slide['group_title'] ); ?></h4><ul><?php foreach ( $entries as $item_index => $entry ) : if ( trim( $entry ) !== '' ) : $routes = 'emc' === $tab['key'] ? [ 1, 1, 2, 3 ] : []; $route_index = 0 === $index ? ( $routes[ $item_index ] ?? min( $item_index + 1, count( $slides ) - 1 ) ) : $index; ?><li role="button" tabindex="0" data-go="<?php echo esc_attr( (string) $route_index ); ?>"><?php echo esc_html( trim( $entry ) ); ?></li><?php endif; endforeach; ?></ul></div><?php endif; ?></article>
                        <?php endforeach; ?>
                        </div>
                        <div class="swc-ew-validation__controls"><div class="swc-ew-validation__dots" role="group" aria-label="Choose slide"><?php foreach ( $slides as $index => $slide ) : ?><button type="button" data-dot="<?php echo esc_attr( (string) $index ); ?>" aria-label="Show <?php echo esc_attr( (string) $slide['title'] ); ?>" aria-current="<?php echo 0 === $index ? 'true' : 'false'; ?>"><?php echo 0 === $index ? 'Overview' : esc_html( str_pad( (string) ( $index + 1 ), 2, '0', STR_PAD_LEFT ) ); ?></button><?php endforeach; ?></div><div class="swc-ew-validation__arrows"><button type="button" data-prev aria-label="Previous slide">←</button><button type="button" class="swc-ew-validation__pause" data-pause aria-label="Pause autoplay">Pause</button><button type="button" data-next aria-label="Next slide">→</button></div></div>
                    </div>
                </section>
            <?php ++$tab_index; endforeach; ?>
        </div>
    <?php endif; ?>
</div>
