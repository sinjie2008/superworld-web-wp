<?php
defined('ABSPATH') || exit;
$instance = $data['instance'];
$support = $data['config']['kind'] === 'support';
$inactive = $support && $data['type'] === 'anonymous';
$fieldClass = $support ? 'support-field' : 'field';
$pairClass = $support ? 'support-two-fields' : 'form-grid-2';
$field = static function (string $key, string $label, string $type = 'text', string $autocomplete = '', bool $required = false) use ($instance, $fieldClass, $inactive): void {
    $id = $instance . '-' . $key;
    ?>
    <div class="<?= esc_attr($fieldClass) ?>">
        <label for="<?= esc_attr($id) ?>"><?= esc_html($label) ?></label>
        <input id="<?= esc_attr($id) ?>" name="<?= esc_attr($key) ?>" type="<?= esc_attr($type) ?>" maxlength="<?= $key === 'website' ? '2048' : ($key === 'email' ? '254' : '255') ?>"<?= $autocomplete !== '' ? ' autocomplete="' . esc_attr($autocomplete) . '"' : '' ?><?= $required ? ' data-required="true"' : '' ?><?= $required && !$inactive ? ' required' : '' ?><?= $inactive ? ' disabled' : '' ?>>
    </div>
    <?php
};
?>
<div class="<?= $support ? 'support-details-columns' : 'form-columns' ?>" data-contact-business<?= $inactive ? ' hidden' : '' ?>>
    <<?= $support ? 'section' : 'div' ?><?= $support ? ' class="support-detail-column"' : '' ?> aria-labelledby="<?= esc_attr($instance) ?>-contact-heading">
        <h<?= $support ? '2' : '3' ?> id="<?= esc_attr($instance) ?>-contact-heading"><?= $support ? 'Contact details' : 'CONTACT DETAILS' ?></h<?= $support ? '2' : '3' ?>>
        <div<?= $support ? ' class="support-field-panel"' : '' ?>>
            <?php $field('fullname', 'Full Name', 'text', 'name', true); ?>
            <div class="<?= esc_attr($pairClass) ?>">
                <?php $field('job', 'Job Title / Department', 'text', 'organization-title'); ?>
                <?php $field('phone', 'Phone Number', 'tel', 'tel'); ?>
            </div>
            <?php $field('email', 'Business Email', 'email', 'email', true); ?>
        </div>
    </<?= $support ? 'section' : 'div' ?>>
    <<?= $support ? 'section' : 'div' ?><?= $support ? ' class="support-detail-column"' : '' ?> aria-labelledby="<?= esc_attr($instance) ?>-business-heading">
        <h<?= $support ? '2' : '3' ?> id="<?= esc_attr($instance) ?>-business-heading"><?= $support ? 'Business / project info' : 'BUSINESS / PROJECT INFO' ?></h<?= $support ? '2' : '3' ?>>
        <div<?= $support ? ' class="support-field-panel"' : '' ?>>
            <div class="<?= esc_attr($pairClass) ?>">
                <?php $field('company', 'Company Name', 'text', 'organization', true); ?>
                <?php $field('industry', 'Industry'); ?>
                <?php $field('country', 'Country / Region', 'text', 'country-name'); ?>
                <div class="<?= esc_attr($fieldClass) ?>">
                    <label for="<?= esc_attr($instance) ?>-timeline">Project Timeline</label>
                    <select id="<?= esc_attr($instance) ?>-timeline" name="timeline"<?= $inactive ? ' disabled' : '' ?>>
                        <?php foreach (($data['config']['formConfig']['timelines'][$support ? 'support' : 'inquiry'] ?? ['1–3 months', '3–6 months', '6–12 months']) as $timeline): ?>
                            <option><?= esc_html($timeline) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <?php $field('website', 'Company Website', 'url', 'url'); ?>
        </div>
    </<?= $support ? 'section' : 'div' ?>>
</div>
