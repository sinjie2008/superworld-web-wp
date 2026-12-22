<?php
declare(strict_types=1);

/** @var array $settings */
/** @var array $items */
/** @var \Superworld\Core\Elementor\Native\Widgets\MarketsWidget $this */
$this->open_root();
$expand = $this->action_label($settings, 'expand');
$collapse = $this->action_label($settings, 'collapse');
$applications = \Superworld\Core\Elementor\Native\DataProvider::manual($settings['applications'] ?? []);
$keyValue = static fn ($value, string $fallback = ''): string => sanitize_key(is_scalar($value) ? (string) $value : $fallback);
?>
<div class="container">
    <div class="section-heading market-section-heading">
        <div><h2><?php echo esc_html(is_scalar($settings['title'] ?? null) ? (string) $settings['title'] : ''); ?></h2>
        <?php if (!empty($settings['description']) && is_string($settings['description'])) : ?><p><?php echo nl2br(esc_html($settings['description'])); ?></p><?php endif; ?></div>
        <button type="button" data-market-all aria-expanded="false"<?php
            if ($expand !== '') { echo ' data-expand-label="' . esc_attr($expand) . '"'; }
            if ($collapse !== '') { echo ' data-collapse-label="' . esc_attr($collapse) . '"'; }
        ?>><?php echo esc_html($expand !== '' ? $expand : 'View All'); ?></button>
    </div>
    <div class="market-grid">
        <?php foreach ($items as $index => $market) :
            if (!is_array($market)) { continue; }
            $key = $keyValue($market['key'] ?? null, 'market-' . $index);
            $title = is_scalar($market['title'] ?? null) ? (string) $market['title'] : '';
            $description = is_scalar($market['description'] ?? null) ? (string) $market['description'] : '';
            $image = $this->media_url($market['image'] ?? '');
            $apps = array_values(array_filter($applications, static fn ($app) => $keyValue($app['market_key'] ?? null) === $key));
            $searchId = 'swc-market-search-' . sanitize_html_class($this->get_id()) . '-' . $index;
            ?>
            <article class="market-card" data-market-card>
                <div class="ph image-cover market-image">
                    <?php if ($image !== '') : ?>
                        <img src="<?php echo esc_url($image); ?>" alt="<?php echo esc_attr($title); ?>" loading="lazy" />
                    <?php else : ?>
                        <div class="market-image-placeholder" role="img" aria-label="<?php echo esc_attr($title . ' application'); ?>"></div>
                    <?php endif; ?>
                </div>
                <div class="market-summary">
                    <div class="market-summary-copy"><h3><?php echo esc_html($title); ?></h3><p><?php echo esc_html($description); ?></p></div>
                    <button class="market-state-toggle" type="button" aria-expanded="false" aria-label="Open <?php echo esc_attr($title); ?> details"><span class="market-state-icon" aria-hidden="true"></span></button>
                </div>
                <div class="market-details" hidden>
                    <div class="market-search">
                        <input id="<?php echo esc_attr($searchId); ?>" type="search" data-market-search aria-label="Search within <?php echo esc_attr($title); ?>" placeholder="Search ..." autocomplete="off" />
                        <button type="button" data-market-search-action aria-label="Focus <?php echo esc_attr($title); ?> search"><span class="market-search-icon" aria-hidden="true"></span></button>
                    </div>
                    <div class="market-detail-list">
                        <?php foreach ($apps as $app) :
                            $appTitle = is_scalar($app['title'] ?? null) ? (string) $app['title'] : '';
                            $components = is_scalar($app['components'] ?? null) ? (string) $app['components'] : '';
                            $applicationImage = $this->media_url($app['image'] ?? '');
                            $link = $app['link'] ?? '';
                            $linkUrl = is_array($link) ? (string) ($link['url'] ?? '') : (is_string($link) ? $link : '');
                            $linkLabel = is_scalar($app['link_label'] ?? null) ? (string) $app['link_label'] : 'Explore ' . $appTitle;
                            ?>
                            <article class="market-detail-item" data-market-item>
                                <div class="market-detail-copy">
                                    <h4><?php echo esc_html($appTitle); ?></h4>
                                    <?php if ($components !== '') : ?>
                                        <ul><?php foreach (array_filter(array_map('trim', explode(',', $components))) as $component) : ?><li><?php echo esc_html($component); ?></li><?php endforeach; ?></ul>
                                    <?php endif; ?>
                                </div>
                                <div class="market-detail-image">
                                    <?php if ($applicationImage !== '') : ?><img src="<?php echo esc_url($applicationImage); ?>" alt="" loading="lazy" /><?php else : ?><div class="market-detail-image-placeholder" aria-hidden="true"></div><?php endif; ?>
                                    <?php if ($linkUrl !== '') : ?><a class="link-arrow" <?php echo $this->link_attributes($link); ?>><?php echo esc_html($linkLabel); ?></a><?php else : ?><span class="link-arrow" aria-disabled="true"><?php echo esc_html($linkLabel); ?></span><?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <p class="market-no-results" data-market-no-results hidden>No matching application.</p>
                </div>
                <div class="market-actions">
                    <button class="market-toggle" type="button" aria-expanded="false"><?php echo esc_html($this->action_label($settings, 'details', 'View Details')); ?></button>
                    <?php if ($linkUrl = (is_array($market['link'] ?? null) ? (string) ($market['link']['url'] ?? '') : (is_string($market['link'] ?? null) ? $market['link'] : ''))) : ?>
                        <a class="button market-more-link" <?php echo $this->link_attributes($market['link']); ?>><?php echo esc_html($this->action_label($settings, 'explore', 'Explore') . ' ' . $title); ?></a>
                    <?php else : ?><span class="button market-more-link" aria-disabled="true">More details unavailable</span><?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</div>
<?php $this->close_root(); ?>
