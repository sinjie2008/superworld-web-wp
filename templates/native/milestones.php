<?php
declare(strict_types=1);
$autoplay = is_scalar( $settings['autoplay'] ?? null ) ? (string) $settings['autoplay'] : '';
$interval = is_numeric( $settings['interval'] ?? null ) ? (string) $settings['interval'] : '4500';
$items = array_values( array_filter( $items, static fn ( $item ): bool => is_array( $item ) && ! empty( $item['years'] ) ) );
$initial_index = min( 2, count( $items ) - 1 );
?>
<div class="container swc-ew-milestones__inner">
    <?php $this->render_heading( $settings, true ); ?>
    <?php if ( $items ) : ?>
        <div class="swc-ew-milestones__timeline" data-autoplay="<?php echo esc_attr( $autoplay ); ?>" data-interval="<?php echo esc_attr( $interval ); ?>">
            <div class="swc-ew-milestones__track">
                <?php foreach ( $items as $index => $item ) : $src = $this->media_url( $item['image'] ?? '' ); $link = $item['link'] ?? []; $has_link = is_array( $link ) && is_string( $link['url'] ?? null ) && $link['url'] !== ''; ?>
                    <article class="swc-ew-milestones__item<?php echo $initial_index === $index ? ' is-active' : ''; ?>" data-index="<?php echo esc_attr( (string) $index ); ?>" data-title="<?php echo esc_attr( (string) ( $item['title'] ?? '' ) ); ?>" data-description="<?php echo esc_attr( (string) ( $item['description'] ?? '' ) ); ?>" aria-current="<?php echo $initial_index === $index ? 'true' : 'false'; ?>">
                        <h3><?php echo esc_html( (string) $item['years'] ); ?></h3>
                        <div class="swc-ew-milestones__image">
                            <?php if ( $has_link ) : ?><a class="swc-ew-milestones__image-link" <?php echo $this->link_attributes( $link ); ?>><?php endif; ?>
                            <?php if ( $src ) : ?><img src="<?php echo esc_url( $src ); ?>" alt="" loading="lazy" /><?php else : ?><span class="swc-ew-milestones__placeholder-label">Image Placeholder</span><strong class="swc-ew-milestones__size-default">170 × 170 px</strong><strong class="swc-ew-milestones__size-active">230 × 230 px</strong><?php endif; ?>
                            <?php if ( $has_link ) : ?></a><?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="swc-ew-milestones__detail" aria-live="polite"><h3><?php echo esc_html( (string) ( $items[$initial_index]['title'] ?? '' ) ); ?></h3><p><?php echo esc_html( (string) ( $items[$initial_index]['description'] ?? '' ) ); ?></p></div>
        </div>
        <div class="swc-ew-milestones__controls"><button type="button" data-prev aria-label="Previous milestone">Prev</button><button type="button" data-next aria-label="Next milestone">Next</button></div>
    <?php endif; ?>
</div>
