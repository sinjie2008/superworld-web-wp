<?php
declare(strict_types=1);
/** @var array $settings */
/** @var array $items */
$heading = is_scalar( $settings['title'] ?? null ) ? (string) $settings['title'] : '';
$autoplay = is_scalar( $settings['autoplay'] ?? null ) ? (string) $settings['autoplay'] : '';
$interval = is_numeric( $settings['interval'] ?? null ) ? (string) $settings['interval'] : '4500';
$valid_items = array_values( array_filter( $items, static fn ( $item ): bool => is_array( $item ) && ! empty( $item['title'] ) ) );
?>

<div class="container swc-ew-industries__inner">
    <h2 class="swc-ew-industries__heading"><?php echo esc_html( $heading ); ?></h2>
    <?php if ( ! empty( $settings['description'] ) && is_string( $settings['description'] ) ) : ?><p class="swc-ew-industries__intro"><?php echo nl2br( esc_html( $settings['description'] ) ); ?></p><?php endif; ?>
    <?php if ( $valid_items ) : ?>
        <div class="swc-ew-industries__layout" data-autoplay="<?php echo esc_attr( $autoplay ); ?>" data-interval="<?php echo esc_attr( $interval ); ?>">
            <div class="swc-ew-industries__viewer" aria-live="polite">
                <div class="swc-ew-industries__track">
                    <?php foreach ( $valid_items as $index => $item ) : $src = $this->media_url( $item['image'] ?? '' ); $link = $item['link'] ?? []; $has_link = is_array( $link ) && is_string( $link['url'] ?? null ) && $link['url'] !== ''; ?>
                        <div class="swc-ew-industries__slide" data-slide="<?php echo esc_attr( (string) $index ); ?>">
                            <?php if ( $src ) : ?><?php if ( $has_link ) : ?><a <?php echo $this->link_attributes( $link ); ?>><?php endif; ?><img src="<?php echo esc_url( $src ); ?>" alt="<?php echo esc_attr( (string) $item['title'] ); ?>" width="560" height="292" loading="lazy" /><?php if ( $has_link ) : ?></a><?php endif; ?><?php else : ?><div class="swc-ew-industries__placeholder" aria-hidden="true"><span>560 × 292</span></div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="swc-ew-industries__list" role="list">
                <?php foreach ( $valid_items as $index => $item ) : ?>
                    <button class="swc-ew-industries__item<?php echo 0 === $index ? ' is-active' : ''; ?>" type="button" data-index="<?php echo esc_attr( (string) $index ); ?>" aria-pressed="<?php echo 0 === $index ? 'true' : 'false'; ?>">
                        <span class="swc-ew-industries__copy"><strong><?php echo esc_html( (string) $item['title'] ); ?></strong><span><?php echo esc_html( (string) ( $item['description'] ?? '' ) ); ?></span></span><span class="swc-ew-industries__arrow" aria-hidden="true"></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
