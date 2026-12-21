<?php
declare(strict_types=1);

use Superworld\Core\Website\AdminMenu;

defined('ABSPATH') || exit;
$base = AdminMenu::formPage($kind);
?>
<div class="wrap" id="sw-submissions" data-kind="<?php echo esc_attr($kind); ?>"
     data-list-nonce="<?php echo esc_attr(wp_create_nonce("superworld_forms_list_$kind")); ?>"
     data-delete-nonce="<?php echo esc_attr(wp_create_nonce("superworld_forms_delete_$kind")); ?>"
     data-page="<?php echo (int) $page; ?>" data-length="<?php echo (int) $filters['length']; ?>"
     data-orderby="<?php echo esc_attr($filters['orderby']); ?>">
    <h1 id="sw-submissions-title"><?php echo esc_html($kind === 'inquiry' ? __('Inquiry Cart Submissions', 'superworld-core') : __('Support Form Submissions', 'superworld-core')); ?></h1>
    <?php AdminMenu::tabs(AdminMenu::FORMS, $base); ?>
    <div id="sw-submissions-notice" class="notice inline" role="status" aria-live="polite" hidden><p></p></div>
    <form method="get" id="sw-submissions-filter" class="sw-list-controls" action="<?php echo esc_url(admin_url('admin.php')); ?>">
        <input type="hidden" name="page" value="<?php echo esc_attr($base); ?>">
        <label class="screen-reader-text" for="sw-forms-search"><?php esc_html_e('Search submissions', 'superworld-core'); ?></label>
        <input id="sw-forms-search" type="search" name="s" maxlength="120" value="<?php echo esc_attr($filters['search']); ?>" placeholder="<?php esc_attr_e('Reference, name, company, email', 'superworld-core'); ?>">
        <?php if ($kind === 'support') : ?>
            <select name="type" aria-label="<?php esc_attr_e('Form type', 'superworld-core'); ?>">
                <option value=""><?php esc_html_e('All form types', 'superworld-core'); ?></option>
                <?php foreach ($formTypes as $slug => $label) : ?><option value="<?php echo esc_attr($slug); ?>" <?php selected($filters['type'], $slug); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
            </select>
        <?php endif; ?>
        <select name="status" aria-label="<?php esc_attr_e('Status', 'superworld-core'); ?>">
            <option value=""><?php esc_html_e('All statuses', 'superworld-core'); ?></option>
            <?php foreach ($statuses as $status) : ?><option value="<?php echo esc_attr($status); ?>" <?php selected($filters['status'], $status); ?>><?php echo esc_html(ucwords(str_replace('-', ' ', $status))); ?></option><?php endforeach; ?>
        </select>
        <label><?php esc_html_e('From', 'superworld-core'); ?> <input type="date" name="date_from" value="<?php echo esc_attr($filters['date_from']); ?>"></label>
        <label><?php esc_html_e('To', 'superworld-core'); ?> <input type="date" name="date_to" value="<?php echo esc_attr($filters['date_to']); ?>"></label>
        <select name="sort" aria-label="<?php esc_attr_e('Date order', 'superworld-core'); ?>">
            <option value="desc" <?php selected($filters['order'], 'DESC'); ?>><?php esc_html_e('Newest first', 'superworld-core'); ?></option>
            <option value="asc" <?php selected($filters['order'], 'ASC'); ?>><?php esc_html_e('Oldest first', 'superworld-core'); ?></option>
        </select>
        <?php submit_button(__('Filter', 'superworld-core'), 'secondary', '', false); ?>
    </form>
    <div class="sw-list-controls">
        <div class="sw-list-actions" hidden>
            <select id="sw-bulk-action" aria-label="<?php esc_attr_e('Bulk Actions', 'superworld-core'); ?>">
                <option value=""><?php esc_html_e('Bulk Actions', 'superworld-core'); ?></option>
                <option value="delete"><?php esc_html_e('Delete', 'superworld-core'); ?></option>
            </select>
            <button type="button" id="sw-bulk-apply" class="button" disabled><?php esc_html_e('Apply', 'superworld-core'); ?></button>
            <button type="button" id="sw-select-filtered" class="button-link"><?php esc_html_e('Select All Filtered Results', 'superworld-core'); ?></button>
            <span aria-live="polite"><strong id="sw-selected-count">0</strong> <?php esc_html_e('selected', 'superworld-core'); ?></span>
            <button type="button" id="sw-clear-selection" class="button-link" disabled><?php esc_html_e('Clear selection', 'superworld-core'); ?></button>
        </div>
        <form id="sw-submissions-export" method="get" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="superworld_forms_export">
            <input type="hidden" name="kind" value="<?php echo esc_attr($kind); ?>">
            <?php wp_nonce_field('superworld_forms_export', '_wpnonce', false); ?>
            <?php foreach (['s', 'type', 'status', 'date_from', 'date_to', 'sort', 'orderby'] as $key) : ?>
                <input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr(rawurldecode((string) ($query[$key] ?? ''))); ?>">
            <?php endforeach; ?>
            <label class="screen-reader-text" for="sw-export-format"><?php esc_html_e('Export format', 'superworld-core'); ?></label>
            <select id="sw-export-format" name="format">
                <option value="xlsx"><?php esc_html_e('Excel (.xlsx)', 'superworld-core'); ?></option>
                <option value="csv"><?php esc_html_e('CSV (.csv)', 'superworld-core'); ?></option>
            </select>
            <?php submit_button(__('Export', 'superworld-core'), 'secondary', '', false); ?>
        </form>
    </div>
    <section class="sw-submission-list" aria-labelledby="sw-submissions-title">
        <details class="sw-products-columns" hidden>
            <summary class="button"><?php esc_html_e('Column visibility', 'superworld-core'); ?></summary>
            <div>
                <?php foreach ($columns as $key => $label) : ?>
                    <label><input type="checkbox" checked value="<?php echo esc_attr($key); ?>"> <?php echo esc_html($label); ?></label>
                <?php endforeach; ?>
            </div>
        </details>
        <noscript><?php esc_html_e('Enable JavaScript to manage submissions.', 'superworld-core'); ?></noscript>
        <table id="sw-submission-table" class="widefat striped" aria-labelledby="sw-submissions-title">
            <thead><tr>
                <th scope="col"><input type="checkbox" id="sw-select-page" disabled aria-label="<?php esc_attr_e('Select All on the current page', 'superworld-core'); ?>"></th>
                <?php foreach ($columns as $key => $label) : ?>
                    <th scope="col" data-field="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></th>
                <?php endforeach; ?>
                <th scope="col"><?php esc_html_e('Actions', 'superworld-core'); ?></th>
            </tr></thead>
            <tbody></tbody>
        </table>
    </section>
</div>
