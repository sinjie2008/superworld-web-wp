<?php
declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1><?php esc_html_e('Form Settings', 'superworld-core'); ?></h1>
    <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Superworld Core administration', 'superworld-core'); ?>">
        <a class="nav-tab" href="<?php echo esc_url(admin_url('admin.php?page=superworld-core')); ?>"><?php esc_html_e('Core Diagnostics', 'superworld-core'); ?></a>
        <a class="nav-tab" href="<?php echo esc_url(admin_url('admin.php?page=superworld-inquiries')); ?>"><?php esc_html_e('Inquiry Cart Submissions', 'superworld-core'); ?></a>
        <a class="nav-tab" href="<?php echo esc_url(admin_url('admin.php?page=superworld-support')); ?>"><?php esc_html_e('Support Form Submissions', 'superworld-core'); ?></a>
        <a class="nav-tab nav-tab-active" href="<?php echo esc_url(admin_url('admin.php?page=superworld-form-settings')); ?>"><?php esc_html_e('Form Settings', 'superworld-core'); ?></a>
    </nav>
    <?php settings_errors('superworld_forms_settings'); ?>
    <form method="post" action="options.php" style="max-width:760px;margin-top:20px">
        <?php settings_fields('superworld_forms_settings_group'); ?>
        <table class="form-table" role="presentation"><tbody>
            <tr><th scope="row"><?php esc_html_e('Notifications', 'superworld-core'); ?></th><td><label><input type="checkbox" name="superworld_forms_settings[enabled]" value="1" <?php checked($settings['enabled']); ?>> <?php esc_html_e('Send email notifications for new form submissions', 'superworld-core'); ?></label><p class="description"><?php esc_html_e('Email delivery is independent of submission storage; a mail failure does not undo a saved submission.', 'superworld-core'); ?></p></td></tr>
            <tr><th scope="row"><label for="sw-form-recipients"><?php esc_html_e('Recipients', 'superworld-core'); ?></label></th><td><input id="sw-form-recipients" class="regular-text" type="text" name="superworld_forms_settings[recipients]" value="<?php echo esc_attr($settings['recipients']); ?>" autocomplete="off"><p class="description"><?php esc_html_e('Enter one or more email addresses separated by commas or spaces.', 'superworld-core'); ?></p></td></tr>
            <tr><th scope="row"><?php esc_html_e('Submission notifications', 'superworld-core'); ?></th><td>
                <fieldset><label><input type="checkbox" name="superworld_forms_settings[inquiry]" value="1" <?php checked($settings['inquiry']); ?>> <?php esc_html_e('Inquiry cart submissions', 'superworld-core'); ?></label><br>
                <label><input type="checkbox" name="superworld_forms_settings[support]" value="1" <?php checked($settings['support']); ?>> <?php esc_html_e('Support form submissions', 'superworld-core'); ?></label></fieldset>
            </td></tr>
        </tbody></table>
        <h2>Cloudflare Turnstile</h2>
        <p><strong>Configuration status</strong> &nbsp; <?php
            echo esc_html($configured
                ? ($turnstile['enabled'] ? 'Verified and enabled' : 'Keys saved. Verification required to enable.')
                : ($turnstile['enabled'] ? 'Configuration error. Protected submissions are blocked.' : 'Disabled. Both keys are required.'));
        ?></p>
        <table class="form-table" role="presentation"><tbody>
            <tr><th scope="row">Master Switch</th><td>
                <label><input type="checkbox" name="superworld_forms_settings[turnstile][enabled]" value="1" <?php checked($turnstile['enabled']); ?>> Enable Turnstile</label>
                <p class="description">Save keys with Turnstile off. Then complete the security check, enable Turnstile and save again.</p>
            </td></tr>
            <tr><th scope="row"><label for="sw-turnstile-site">Site Key</label></th><td>
                <input class="regular-text" id="sw-turnstile-site" name="superworld_forms_settings[turnstile][site]" value="<?php echo esc_attr($turnstile['site']); ?>" autocomplete="off">
            </td></tr>
            <tr><th scope="row"><label for="sw-turnstile-secret">Secret Key</label></th><td>
                <input class="regular-text" id="sw-turnstile-secret" type="password" name="superworld_forms_settings[turnstile][secret]" autocomplete="new-password" placeholder="<?php echo $turnstile['secret'] ? '••••••••••••' : ''; ?>">
                <?php if ($turnstile['secret']): ?>
                    <p class="description">Leave blank to keep the saved secret.</p>
                    <label><input type="checkbox" name="superworld_forms_settings[turnstile][clear]" value="1"> Remove saved secret</label>
                <?php endif; ?>
            </td></tr>
            <tr><th scope="row">Protected forms</th><td>
                <fieldset>
                    <label><input type="checkbox" name="superworld_forms_settings[turnstile][inquiry]" value="1" <?php checked($turnstile['inquiry']); ?>> Inquiry Cart</label><br>
                    <label><input type="checkbox" name="superworld_forms_settings[turnstile][support]" value="1" <?php checked($turnstile['support']); ?>> Support Form</label>
                </fieldset>
                <?php if ($configured && !$turnstile['enabled']): ?>
                    <div class="cf-turnstile" data-sitekey="<?php echo esc_attr($turnstile['site']); ?>" data-action="superworld_settings"></div>
                <?php endif; ?>
            </td></tr>
        </tbody></table>
        <?php submit_button(__('Save form settings', 'superworld-core')); ?>
    </form>
</div>
