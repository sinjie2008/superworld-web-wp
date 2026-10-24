<?php defined('ABSPATH') || exit; ?>
<section class="sw-api-island" id="<?= esc_attr($data['instance']) ?>" data-sw-component
    data-config="<?= esc_attr(wp_json_encode($data['config'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">
    <div class="sw-component-status" data-sw-status role="status" aria-live="polite">Loading product data…</div>
    <div class="sw-api-view" data-sw-view></div>
    <noscript><p>Enable JavaScript to browse the live product catalog.</p></noscript>
</section>
