<?php
declare(strict_types=1);

defined('ABSPATH') || exit;
$base = $kind === 'inquiry' ? 'superworld-inquiries' : 'superworld-support';
$exportFilters = [
    's' => $filters['search'], 'type' => $filters['type'], 'status' => $filters['status'],
    'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'],
    'sort' => strtolower($filters['order']),
];
$exportUrl = add_query_arg(['action' => 'superworld_forms_export', 'kind' => $kind] + array_filter($exportFilters, static fn($value): bool => $value !== ''), admin_url('admin-post.php'));
?>
<div class="wrap">
    <h1><?php echo esc_html($kind === 'inquiry' ? __('Inquiry Cart Submissions', 'superworld-core') : __('Support Form Submissions', 'superworld-core')); ?></h1>
    <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Superworld Core administration', 'superworld-core'); ?>">
        <a class="nav-tab" href="<?php echo esc_url(admin_url('tools.php?page=superworld-core')); ?>"><?php esc_html_e('Core Diagnostics', 'superworld-core'); ?></a>
        <a class="nav-tab <?php echo $kind === 'inquiry' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(admin_url('tools.php?page=superworld-inquiries')); ?>"><?php esc_html_e('Inquiry Cart Submissions', 'superworld-core'); ?></a>
        <a class="nav-tab <?php echo $kind === 'support' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(admin_url('tools.php?page=superworld-support')); ?>"><?php esc_html_e('Support Form Submissions', 'superworld-core'); ?></a>
        <a class="nav-tab" href="<?php echo esc_url(admin_url('tools.php?page=superworld-form-settings')); ?>"><?php esc_html_e('Form Settings', 'superworld-core'); ?></a>
    </nav>
    <form method="get" action="<?php echo esc_url(admin_url('tools.php')); ?>" style="margin-top:16px">
        <input type="hidden" name="page" value="<?php echo esc_attr($base); ?>">
        <label class="screen-reader-text" for="sw-forms-search"><?php esc_html_e('Search submissions', 'superworld-core'); ?></label>
        <input id="sw-forms-search" type="search" name="s" value="<?php echo esc_attr($filters['search']); ?>" placeholder="<?php esc_attr_e('Reference, name, company, email', 'superworld-core'); ?>">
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
        <a class="button" href="<?php echo esc_url(wp_nonce_url($exportUrl, 'superworld_forms_export')); ?>"><?php esc_html_e('Export filtered CSV', 'superworld-core'); ?></a>
    </form>
    <p><?php printf(esc_html(_n('%s submission', '%s submissions', $total, 'superworld-core')), esc_html(number_format_i18n($total))); ?></p>
    <table class="widefat fixed striped">
        <thead><tr>
            <th><?php esc_html_e('Reference', 'superworld-core'); ?></th><th><?php esc_html_e('Date', 'superworld-core'); ?></th>
            <?php if ($kind === 'support') : ?><th><?php esc_html_e('Form type', 'superworld-core'); ?></th><?php endif; ?>
            <th><?php esc_html_e('Customer', 'superworld-core'); ?></th><th><?php esc_html_e('Company', 'superworld-core'); ?></th><th><?php esc_html_e('Email', 'superworld-core'); ?></th>
            <?php if ($kind === 'inquiry') : ?><th><?php esc_html_e('Products', 'superworld-core'); ?></th><?php endif; ?><th><?php esc_html_e('Status', 'superworld-core'); ?></th><th><?php esc_html_e('Details', 'superworld-core'); ?></th>
        </tr></thead>
        <tbody>
        <?php if (!$items) : ?><tr><td colspan="<?php echo $kind === 'inquiry' ? '9' : '8'; ?>"><?php esc_html_e('No submissions found.', 'superworld-core'); ?></td></tr><?php endif; ?>
        <?php foreach ($items as $item) :
            $fields = is_array($item['fields'] ?? null) ? $item['fields'] : [];
            $lines = is_array($item['items'] ?? null) ? $item['items'] : [];
            $name = $fields['fullname'] ?? $fields['full_name'] ?? $fields['name'] ?? '';
            $company = $fields['company'] ?? $fields['company_name'] ?? '';
            $email = $fields['email'] ?? $fields['business_email'] ?? '';
            $type = $item['type'] ?? '';
            $url = add_query_arg(['page' => $base, 'submission' => absint($item['id'] ?? 0)], admin_url('tools.php'));
            ?>
            <tr>
                <td><strong><?php echo esc_html($item['reference'] ?? ('#' . ($item['id'] ?? ''))); ?></strong></td>
                <td><?php echo esc_html($item['created_at'] ?? ''); ?></td>
                <?php if ($kind === 'support') : ?><td><?php echo esc_html($formTypes[$type] ?? $type); ?></td><?php endif; ?>
                <td><?php echo esc_html($name); ?></td><td><?php echo esc_html($company); ?></td><td><?php echo esc_html($email); ?></td>
                <?php if ($kind === 'inquiry') : ?><td><?php echo esc_html((string) count($lines)); ?></td><?php endif; ?>
                <td><?php echo esc_html(ucwords(str_replace('-', ' ', (string) ($item['status'] ?? 'pending')))); ?></td>
                <td><a href="<?php echo esc_url($url); ?>"><?php esc_html_e('View details', 'superworld-core'); ?></a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php $pages = (int) ceil($total / 20); if ($pages > 1) : ?>
        <div class="tablenav"><div class="tablenav-pages">
            <?php echo wp_kses_post(paginate_links(['base' => add_query_arg(array_merge(['page' => $base], array_filter($filters), ['paged' => '%#%']), admin_url('tools.php')), 'format' => '', 'current' => $page, 'total' => $pages, 'type' => 'plain'])); ?>
        </div></div>
    <?php endif; ?>
</div>
