<?php defined('ABSPATH') || exit; ?>
<section class="sw-forms-island" id="<?= esc_attr($data['instance']) ?>" data-sw-form-component data-config="<?= esc_attr(wp_json_encode($data['config'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">
    <div class="support-page">
        <form class="support-form" data-submission-form>
            <section class="support-form-section">
                <h2>Inquiry Details</h2>
                <div class="support-inquiry-panel">
                    <div class="support-field">
                        <label for="<?= esc_attr($data['instance']) ?>-request-type">How can we help you?</label>
                        <select id="<?= esc_attr($data['instance']) ?>-request-type" name="type" data-support-request-type>
                            <?php foreach ($data['types'] as $slug => $label): ?>
                                <option value="<?= esc_attr($slug) ?>"<?= $data['type'] === $slug ? ' selected' : '' ?>><?= esc_html($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="support-field support-product-category-field" data-support-category>
                        <span class="support-field-label" id="<?= esc_attr($data['instance']) ?>-category-label">Product Category</span>
                        <button class="support-category-trigger" type="button" data-support-category-trigger aria-labelledby="<?= esc_attr($data['instance']) ?>-category-label <?= esc_attr($data['instance']) ?>-category-summary" aria-haspopup="true" aria-expanded="false" aria-controls="<?= esc_attr($data['instance']) ?>-category-panel"><span id="<?= esc_attr($data['instance']) ?>-category-summary" data-support-category-summary><?= esc_html($data['config']['buttonLabels']['categories'] ?? 'Select product categories') ?></span></button>
                        <div class="support-category-panel" id="<?= esc_attr($data['instance']) ?>-category-panel" data-support-category-panel hidden>
                            <label for="<?= esc_attr($data['instance']) ?>-category-search">Search product categories</label>
                            <input id="<?= esc_attr($data['instance']) ?>-category-search" type="search" autocomplete="off" placeholder="Search category or subcategory" data-support-category-search>
                            <div class="support-category-options" data-support-category-options><p role="status">Loading product categories…</p></div>
                        </div>
                        <div class="support-category-other-field" data-support-category-other-field hidden>
                            <label for="<?= esc_attr($data['instance']) ?>-category-other-text">Other product category</label>
                            <input id="<?= esc_attr($data['instance']) ?>-category-other-text" name="category_other" type="text" maxlength="255" placeholder="Please specify" data-support-category-other-input disabled>
                        </div>
                    </div>
                </div>
            </section>
            <?php require __DIR__ . '/form-fields.php'; ?>
            <section class="support-form-section">
                <h2>Attachment</h2>
                <label class="support-file-control" for="<?= esc_attr($data['instance']) ?>-attachment"><span data-support-file-name>No file selected</span><strong><?= esc_html($data['config']['buttonLabels']['choose'] ?? 'Choose file') ?></strong></label>
                <input class="sr-only" id="<?= esc_attr($data['instance']) ?>-attachment" name="attachment" type="file" data-support-file accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg" aria-describedby="<?= esc_attr($data['instance']) ?>-file-status">
                <small class="support-help" id="<?= esc_attr($data['instance']) ?>-file-status" data-support-file-status>Maximum allowed file size is 6 MB</small>
            </section>
            <div data-appointment-fields<?= $data['type'] !== 'book-appointment' ? ' hidden' : '' ?>>
                <section class="support-form-section">
                    <h2>Appointment Location</h2>
                    <div class="support-field support-wide-select"><label class="sr-only" for="<?= esc_attr($data['instance']) ?>-appointment-location">Appointment Location</label><select id="<?= esc_attr($data['instance']) ?>-appointment-location" name="appointment_location"<?= $data['type'] !== 'book-appointment' ? ' disabled' : '' ?>><?php foreach ($data['config']['formConfig']['locations'] as $location): ?><option><?= esc_html($location) ?></option><?php endforeach; ?></select></div>
                    <p id="<?= esc_attr($data['instance']) ?>-event-details" class="support-help" data-appointment-event role="status" hidden></p>
                </section>
                <section class="support-form-section">
                    <h2>Book An Appointment Date</h2>
                    <div class="support-appointment-grid">
                        <?php foreach ([1, 2] as $preference): ?>
                            <fieldset class="support-appointment-card"><legend>Preferred date <?= $preference ?></legend><div class="support-two-fields">
                                <div class="support-field"><label for="<?= esc_attr($data['instance']) ?>-date-<?= $preference ?>">Date</label><input id="<?= esc_attr($data['instance']) ?>-date-<?= $preference ?>" name="preferred_date_<?= $preference ?>" type="date"<?= $preference === 1 ? ' data-required="true"' : '' ?><?= $preference === 1 && $data['type'] === 'book-appointment' ? ' required' : '' ?><?= $data['type'] !== 'book-appointment' ? ' disabled' : '' ?>></div>
                                <div class="support-field"><label for="<?= esc_attr($data['instance']) ?>-time-<?= $preference ?>">Time</label><select id="<?= esc_attr($data['instance']) ?>-time-<?= $preference ?>" name="preferred_time_<?= $preference ?>"<?= $data['type'] !== 'book-appointment' ? ' disabled' : '' ?>><option value="">Select time</option><?php foreach ($data['config']['formConfig']['times'] as $time): ?><?php if ($time !== ''): ?><option><?= esc_html($time) ?></option><?php endif; ?><?php endforeach; ?></select></div>
                            </div></fieldset>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>
            <section class="support-form-section">
                <h2>Overall remarks</h2>
                <div class="support-field"><label class="sr-only" for="<?= esc_attr($data['instance']) ?>-remarks">Overall remarks</label><textarea id="<?= esc_attr($data['instance']) ?>-remarks" name="remarks" maxlength="20000" required></textarea></div>
            </section>
            <div class="support-form-actions">
                <label class="support-consent" for="<?= esc_attr($data['instance']) ?>-consent"><input id="<?= esc_attr($data['instance']) ?>-consent" name="consent" type="checkbox" required><span>Kindly consent to the <a href="<?= esc_url(home_url('/terms-of-use/')) ?>" target="_blank" rel="noopener">terms and conditions</a>.</span></label>
                <button type="submit" data-form-submit><?= esc_html($data['config']['buttonLabels']['submit'] ?? 'Submit') ?></button>
            </div>
            <div class="sw-form-honeypot" aria-hidden="true"><label for="<?= esc_attr($data['instance']) ?>-website-confirm">Leave this field empty</label><input id="<?= esc_attr($data['instance']) ?>-website-confirm" name="website_confirm" type="text" tabindex="-1" autocomplete="off"></div>
            <div class="sw-form-status" role="status" aria-live="polite" tabindex="-1" data-form-status></div>
        </form>
    </div>
    <noscript><p>Enable JavaScript to use this support form.</p></noscript>
</section>
