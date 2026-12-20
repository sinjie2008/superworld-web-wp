<?php
declare(strict_types=1);

defined('ABSPATH') || exit;
$base = $kind === 'inquiry' ? 'superworld-inquiries' : 'superworld-support';
$fields = is_array($submission['fields'] ?? null) ? $submission['fields'] : [];
$items = is_array($submission['items'] ?? null) ? $submission['items'] : [];
$categories = is_array($submission['categories'] ?? null) ? $submission['categories'] : [];
$attachments = is_array($submission['attachments'] ?? null) ? $submission['attachments'] : [];
$history = is_array($submission['history'] ?? null) ? $submission['history'] : [];
$reference = (string) ($submission['reference'] ?? ('#' . ($submission['id'] ?? '')));
$flatten = static function (array $values, string $prefix = '') use (&$flatten): array {
    $result = [];
    foreach ($values as $key => $value) {
        $label = $prefix === '' ? (string) $key : $prefix . ' / ' . (string) $key;
        if (is_array($value)) {
            $result += $flatten($value, $label);
        } elseif (is_scalar($value) || $value === null) {
            $result[$label] = is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value;
        } else {
            $result[$label] = wp_json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    }
    return $result;
};
?>
<div class="wrap">
    <h1><?php printf(esc_html__('Submission %s', 'superworld-core'), esc_html($reference)); ?></h1>
    <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Superworld Core administration', 'superworld-core'); ?>">
        <a class="nav-tab" href="<?php echo esc_url(admin_url('admin.php?page=superworld-core')); ?>"><?php esc_html_e('Core Diagnostics', 'superworld-core'); ?></a>
        <a class="nav-tab <?php echo $kind === 'inquiry' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=superworld-inquiries')); ?>"><?php esc_html_e('Inquiry Cart Submissions', 'superworld-core'); ?></a>
        <a class="nav-tab <?php echo $kind === 'support' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=superworld-support')); ?>"><?php esc_html_e('Support Form Submissions', 'superworld-core'); ?></a>
        <a class="nav-tab" href="<?php echo esc_url(admin_url('admin.php?page=superworld-form-settings')); ?>"><?php esc_html_e('Form Settings', 'superworld-core'); ?></a>
    </nav>
    <?php if (isset($_GET['notice']) && $_GET['notice'] === 'status-updated') : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e('Submission status updated.', 'superworld-core'); ?></p></div><?php endif; ?>
    <p><a href="<?php echo esc_url(admin_url('admin.php?page=' . $base)); ?>">&larr; <?php esc_html_e('Back to submissions', 'superworld-core'); ?></a></p>
    <table class="widefat striped" style="max-width:1000px">
        <tbody>
        <tr><th scope="row"><?php esc_html_e('Submitted', 'superworld-core'); ?></th><td><?php echo esc_html($submission['created_at'] ?? ''); ?></td></tr>
        <?php if ($kind === 'support') : ?><tr><th scope="row"><?php esc_html_e('Form type', 'superworld-core'); ?></th><td><?php echo esc_html(\Superworld\Core\Forms\FormConfig::types()[$submission['type'] ?? ''] ?? (string) ($submission['type'] ?? '')); ?></td></tr><?php endif; ?>
        <tr><th scope="row"><?php esc_html_e('Status', 'superworld-core'); ?></th><td><?php echo esc_html(ucwords(str_replace('-', ' ', (string) ($submission['status'] ?? 'pending')))); ?><?php if (!empty($submission['status_updated_at'])) : ?> <span class="description">(<?php echo esc_html($submission['status_updated_at']); ?>)</span><?php endif; ?></td></tr>
        <tr><th scope="row"><?php esc_html_e('Email notification', 'superworld-core'); ?></th><td><?php echo esc_html((string) ($submission['email_status'] ?? $submission['notification_status'] ?? __('Not recorded', 'superworld-core'))); ?></td></tr>
        </tbody>
    </table>
    <h2><?php esc_html_e('Update status', 'superworld-core'); ?></h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="superworld_forms_status"><input type="hidden" name="kind" value="<?php echo esc_attr($kind); ?>"><input type="hidden" name="submission_id" value="<?php echo esc_attr((string) absint($submission['id'] ?? 0)); ?>">
        <?php wp_nonce_field('superworld_forms_status'); ?>
        <select name="status" aria-label="<?php esc_attr_e('Status', 'superworld-core'); ?>">
            <?php foreach ($statuses as $status) : ?><option value="<?php echo esc_attr($status); ?>" <?php selected($submission['status'] ?? 'pending', $status); ?>><?php echo esc_html(ucwords(str_replace('-', ' ', $status))); ?></option><?php endforeach; ?>
        </select>
        <?php submit_button(__('Save status', 'superworld-core'), 'secondary', '', false); ?>
    </form>
    <h2><?php esc_html_e('Submitted fields', 'superworld-core'); ?></h2>
    <?php if ($fields) : ?><table class="widefat striped" style="max-width:1000px"><tbody>
        <?php foreach ($flatten($fields) as $label => $value) : ?><tr><th scope="row" style="width:28%"><?php echo esc_html(ucwords(str_replace(['_', '-'], ' ', $label))); ?></th><td style="white-space:pre-wrap"><?php echo esc_html($value); ?></td></tr><?php endforeach; ?>
    </tbody></table><?php else : ?><p><?php esc_html_e('No additional fields were saved.', 'superworld-core'); ?></p><?php endif; ?>
    <?php if ($items) : ?>
        <h2><?php esc_html_e('Product line items', 'superworld-core'); ?></h2>
        <table class="widefat striped"><thead><tr><th><?php esc_html_e('SKU / Part ID', 'superworld-core'); ?></th><th><?php esc_html_e('Product', 'superworld-core'); ?></th><th><?php esc_html_e('Category', 'superworld-core'); ?></th><th><?php esc_html_e('Quantity', 'superworld-core'); ?></th><th><?php esc_html_e('Saved specifications', 'superworld-core'); ?></th></tr></thead><tbody>
        <?php foreach ($items as $item) : if (!is_array($item)) continue; ?>
            <tr>
                <td><?php echo esc_html((string) ($item['sku'] ?? $item['part_id'] ?? '')); ?><br><span><?php echo esc_html__('Part ID', 'superworld-core'); ?>: <?php echo esc_html((string) ($item['id'] ?? $item['product_id'] ?? $item['part_id'] ?? '')); ?></span></td>
                <td><?php echo esc_html((string) ($item['name'] ?? $item['title'] ?? '')); ?><?php if (!empty($item['series']) && is_string($item['series'])) : ?><br><span><?php echo esc_html__('Series', 'superworld-core'); ?>: <?php echo esc_html($item['series']); ?></span><?php endif; ?></td>
                <td><?php echo esc_html(wp_json_encode($item['categories'] ?? ($item['category'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></td>
                <td><?php echo esc_html((string) ($item['quantity'] ?? 1)); ?></td>
                <td>
                    <pre style="white-space:pre-wrap;max-width:700px"><?php echo esc_html(wp_json_encode($item['specifications'] ?? ($item['snapshot'] ?? []), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></pre>
                    <details><summary><?php esc_html_e('Saved product snapshot', 'superworld-core'); ?></summary><pre style="white-space:pre-wrap;max-width:700px"><?php echo esc_html(wp_json_encode($item, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></pre></details>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody></table>
    <?php endif; ?>
    <?php if ($categories) : ?>
        <h2><?php esc_html_e('Product categories and part numbers', 'superworld-core'); ?></h2>
        <table class="widefat striped"><thead><tr><th><?php esc_html_e('Category ID', 'superworld-core'); ?></th><th><?php esc_html_e('Part number / details', 'superworld-core'); ?></th></tr></thead><tbody>
            <?php foreach ($categories as $category) : if (!is_array($category)) continue; ?><tr><td><?php echo esc_html((string) ($category['id'] ?? '')); ?></td><td><?php echo esc_html((string) ($category['partNumber'] ?? '')); ?></td></tr><?php endforeach; ?>
        </tbody></table>
    <?php endif; ?>
    <?php if ($attachments) : ?>
        <h2><?php esc_html_e('Attachments', 'superworld-core'); ?></h2><ul>
            <?php foreach ($attachments as $attachment) : if (!is_array($attachment) || !isset($attachment['id'])) continue;
                $download = add_query_arg(['action' => 'superworld_forms_attachment', 'kind' => $kind, 'submission_id' => absint($submission['id'] ?? 0), 'attachment_id' => (string) $attachment['id']], admin_url('admin-post.php'));
                ?>
                <li><a href="<?php echo esc_url(wp_nonce_url($download, 'superworld_forms_attachment')); ?>"><?php echo esc_html($attachment['filename'] ?? __('Download attachment', 'superworld-core')); ?></a> <span class="description"><?php echo esc_html(size_format((int) ($attachment['size'] ?? 0))); ?> · <?php echo esc_html($attachment['mime'] ?? ''); ?></span></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($history) : ?>
        <h2><?php esc_html_e('Status history', 'superworld-core'); ?></h2><table class="widefat striped"><thead><tr><th><?php esc_html_e('Date', 'superworld-core'); ?></th><th><?php esc_html_e('Status', 'superworld-core'); ?></th><th><?php esc_html_e('Changed by', 'superworld-core'); ?></th></tr></thead><tbody>
            <?php foreach ($history as $entry) : if (!is_array($entry)) continue; ?><tr><td><?php echo esc_html($entry['created_at'] ?? $entry['changed_at'] ?? $entry['at'] ?? ''); ?></td><td><?php echo esc_html(ucwords(str_replace('-', ' ', (string) ($entry['status'] ?? '')))); ?></td><td><?php echo esc_html((string) ($entry['user_name'] ?? $entry['user_id'] ?? '')); ?></td></tr><?php endforeach; ?>
        </tbody></table>
    <?php endif; ?>
</div>
