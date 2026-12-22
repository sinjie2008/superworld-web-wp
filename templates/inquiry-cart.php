<?php defined('ABSPATH') || exit; ?>
<section class="sw-forms-island" id="<?= esc_attr($data['instance']) ?>" data-sw-form-component data-config="<?= esc_attr(wp_json_encode($data['config'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">
    <div class="inquiry-page">
        <div class="section-heading inquiry-title">
            <h1>INQUIRY CART SUMMARY</h1>
            <div class="inquiry-title-actions"><button type="button" data-form-back><?= esc_html($data['config']['buttonLabels']['back'] ?? 'Back') ?></button><button class="cart-remove" type="button" data-cart-actions data-cart-clear hidden><?= esc_html($data['config']['buttonLabels']['clear'] ?? 'Clear cart') ?></button></div>
        </div>
        <div class="inquiry-summary swn-cart-parity">
            <div class="inquiry-summary-header">
                <span aria-hidden="true"></span><h2>Product Details</h2><strong>Quantity</strong>
            </div>
            <div data-cart-container aria-live="polite"><div class="inquiry-empty" role="status">Loading selected products…</div></div>
        </div>
        <div class="sw-form-status" role="status" aria-live="polite" data-cart-status></div>
        <section class="section inquiry-details">
            <h2>INQUIRY DETAILS</h2>
            <form class="inquiry-form" data-submission-form>
                <?php require __DIR__ . '/form-fields.php'; ?>
                <h3>OVERALL REMARKS</h3>
                <div class="field">
                    <label class="sr-only" for="<?= esc_attr($data['instance']) ?>-remarks">Overall remarks</label>
                    <textarea id="<?= esc_attr($data['instance']) ?>-remarks" name="remarks" maxlength="20000"></textarea>
                </div>
                <div class="section-heading">
                    <label class="inquiry-consent" for="<?= esc_attr($data['instance']) ?>-consent"><input id="<?= esc_attr($data['instance']) ?>-consent" name="consent" type="checkbox" required> <span>I consent to the <a href="<?= esc_url(home_url('/terms-of-use/')) ?>" target="_blank" rel="noopener">terms and conditions</a>.</span></label>
                    <button class="button wide" type="submit" data-form-submit disabled><?= esc_html($data['config']['buttonLabels']['submit'] ?? 'Submit') ?></button>
                </div>
                <div class="sw-form-honeypot" aria-hidden="true"><label for="<?= esc_attr($data['instance']) ?>-website-confirm">Leave this field empty</label><input id="<?= esc_attr($data['instance']) ?>-website-confirm" name="website_confirm" type="text" tabindex="-1" autocomplete="off"></div>
                <div class="sw-form-status" role="status" aria-live="polite" tabindex="-1" data-form-status></div>
            </form>
        </section>
    </div>
    <noscript><p>Enable JavaScript to restore your inquiry cart and submit an inquiry.</p></noscript>
</section>
