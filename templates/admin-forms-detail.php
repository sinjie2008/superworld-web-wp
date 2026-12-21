<?php
declare(strict_types=1);

use Superworld\Core\Website\AdminMenu;
use Superworld\Core\Forms\SubmissionPresenter;

defined('ABSPATH') || exit;
$base = AdminMenu::formPage($kind);
$items = is_array($submission['items'] ?? null) ? $submission['items'] : [];
$categories = is_array($submission['categories'] ?? null) ? $submission['categories'] : [];
$attachments = is_array($submission['attachments'] ?? null) ? $submission['attachments'] : [];
$history = SubmissionPresenter::history($submission);
$reference = (string) ($submission['reference'] ?? ('#' . ($submission['id'] ?? '')));
$showTable = static function (array $rows): void {
    if (!$rows) return;
    ?>
    <table class="widefat striped" style="max-width:1000px;table-layout:fixed"><tbody>
        <?php foreach ($rows as $label => $value) : ?>
            <tr>
                <th scope="row" style="width:30%;overflow-wrap:anywhere"><?php echo esc_html((string) $label); ?></th>
                <td style="white-space:pre-wrap;overflow-wrap:anywhere"><?php echo esc_html($value); ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody></table>
    <?php
};
?>
<div class="wrap">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:8px">
        <h1 style="overflow-wrap:anywhere"><?php printf(esc_html__('Submission %s', 'superworld-core'), esc_html($reference)); ?></h1>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-inline-start:auto">
            <input type="hidden" name="action" value="superworld_forms_export_submission">
            <input type="hidden" name="kind" value="<?php echo esc_attr($kind); ?>">
            <input type="hidden" name="submission_id" value="<?php echo (int) $submission['id']; ?>">
            <?php wp_nonce_field($exportNonce, '_wpnonce', false); ?>
            <button type="submit" class="button button-primary"><?php esc_html_e('Export Excel (.xlsx)', 'superworld-core'); ?></button>
        </form>
    </div>
    <?php AdminMenu::tabs(AdminMenu::FORMS, $base); ?>
    <?php if (isset($_GET['notice']) && $_GET['notice'] === 'status-updated') : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e('Submission status updated.', 'superworld-core'); ?></p></div><?php endif; ?>
    <p><a href="<?php echo esc_url(AdminMenu::url(AdminMenu::FORMS, $base, $query)); ?>">&larr; <?php esc_html_e('Back to submissions', 'superworld-core'); ?></a></p>
    <table class="widefat striped" style="max-width:1000px">
        <tbody>
        <tr><th scope="row"><?php esc_html_e('Submitted (UTC)', 'superworld-core'); ?></th><td><?php echo esc_html($submission['created_at'] ?? ''); ?></td></tr>
        <?php if ($kind === 'support') : ?><tr><th scope="row"><?php esc_html_e('Form type', 'superworld-core'); ?></th><td><?php echo esc_html(\Superworld\Core\Forms\FormConfig::types()[$submission['type'] ?? ''] ?? (string) ($submission['type'] ?? '')); ?></td></tr><?php endif; ?>
        <tr><th scope="row"><?php esc_html_e('Status', 'superworld-core'); ?></th><td><?php echo esc_html(ucwords(str_replace('-', ' ', (string) ($submission['status'] ?? 'pending')))); ?><?php if (!empty($submission['status_updated_at'])) : ?> <span class="description">(<?php echo esc_html($submission['status_updated_at']); ?>)</span><?php endif; ?></td></tr>
        <tr><th scope="row"><?php esc_html_e('Email notification', 'superworld-core'); ?></th><td><?php echo esc_html(SubmissionPresenter::label($submission['email_status'] ?? $submission['notification_status'] ?? __('Not recorded', 'superworld-core'))); ?></td></tr>
        </tbody>
    </table>
    <h2><?php esc_html_e('Update status', 'superworld-core'); ?></h2>
    <form method="post" action="<?php echo esc_url(add_query_arg($query, admin_url('admin-post.php'))); ?>">
        <input type="hidden" name="action" value="superworld_forms_status"><input type="hidden" name="kind" value="<?php echo esc_attr($kind); ?>"><input type="hidden" name="submission_id" value="<?php echo esc_attr((string) absint($submission['id'] ?? 0)); ?>">
        <?php wp_nonce_field('superworld_forms_status'); ?>
        <select name="status" aria-label="<?php esc_attr_e('Status', 'superworld-core'); ?>">
            <?php foreach ($statuses as $status) : ?><option value="<?php echo esc_attr($status); ?>" <?php selected($submission['status'] ?? 'pending', $status); ?>><?php echo esc_html(ucwords(str_replace('-', ' ', $status))); ?></option><?php endforeach; ?>
        </select>
        <?php submit_button(__('Save status', 'superworld-core'), 'secondary', '', false); ?>
    </form>
    <?php foreach (SubmissionPresenter::groups($submission) as $title => $rows) : ?>
        <h2><?php echo esc_html($title); ?></h2>
        <?php $showTable($rows); ?>
    <?php endforeach; ?>
    <?php if ($kind === 'inquiry' && $items) :
        $products = $presenter->productTable($items); ?>
        <section class="sw-requested-products" aria-labelledby="sw-products-title">
            <h2 id="sw-products-title"><?php esc_html_e('Requested Products', 'superworld-core'); ?></h2>
            <p class="sw-products-totals">
                <span><?php esc_html_e('Total product types', 'superworld-core'); ?> <strong><?php echo esc_html(number_format_i18n(count($products['rows']))); ?></strong></span>
                <span><?php esc_html_e('Total requested quantity', 'superworld-core'); ?> <strong><?php echo esc_html(number_format_i18n($products['quantity'])); ?></strong></span>
            </p>
            <details class="sw-products-columns" hidden>
                <summary class="button"><?php esc_html_e('Column visibility', 'superworld-core'); ?> <span aria-hidden="true">▾</span></summary>
                <div>
                    <?php foreach ($products['columns'] as $key => $label) : ?>
                        <label><input type="checkbox" <?php checked(!isset($products['extra'][$key])); ?>> <?php echo esc_html($label); ?></label>
                    <?php endforeach; ?>
                </div>
            </details>
            <table id="sw-requested-products" class="widefat striped" aria-labelledby="sw-products-title">
                <thead><tr>
                    <?php foreach ($products['columns'] as $key => $label) : ?>
                        <th scope="col" class="<?php echo isset($products['extra'][$key]) ? 'sw-product-extra' : ''; ?>"><?php echo esc_html($label); ?></th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($products['rows'] as $row) : ?>
                    <tr>
                        <?php foreach ($products['columns'] as $key => $label) :
                            $value = (string) ($row[$key] ?? ''); ?>
                            <td data-order="<?php echo esc_attr($value); ?>"><?php
                                if (in_array($key, ['detail:Product image', 'detail:Product PDF'], true) && esc_url($value, ['http', 'https'])) {
                                    printf('<a href="%s">%s</a>', esc_url($value, ['http', 'https']), esc_html__('View saved file', 'superworld-core'));
                                } else {
                                    echo esc_html($value === '' ? '—' : $value);
                                }
                            ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endif; ?>
    <?php if ($categories) : ?>
        <h2><?php esc_html_e('Product categories and part numbers', 'superworld-core'); ?></h2>
        <table class="widefat striped" style="max-width:1000px"><thead><tr>
            <th scope="col"><?php esc_html_e('Category', 'superworld-core'); ?></th>
            <th scope="col"><?php esc_html_e('Part number / details', 'superworld-core'); ?></th>
        </tr></thead><tbody>
            <?php foreach ($categories as $category) : ?>
                <tr><td><?php echo esc_html($category['name'] ?? $category['id'] ?? ''); ?></td>
                    <td style="overflow-wrap:anywhere"><?php echo esc_html($category['partNumber'] ?? ''); ?></td></tr>
            <?php endforeach; ?>
        </tbody></table>
    <?php endif; ?>
    <?php if ($attachments) : ?>
        <h2><?php esc_html_e('Attachments', 'superworld-core'); ?></h2><ul>
            <?php foreach (array_values($attachments) as $index => $attachment) : if (!is_array($attachment) || !isset($attachment['id'])) continue;
                $download = add_query_arg(['action' => 'superworld_forms_attachment', 'kind' => $kind, 'submission_id' => absint($submission['id'] ?? 0), 'attachment_id' => (string) $attachment['id']], admin_url('admin-post.php'));
                ?>
                <li id="sw-attachment-<?php echo $index + 1; ?>"><a href="<?php echo esc_url(wp_nonce_url($download, 'superworld_forms_attachment')); ?>"><?php echo esc_html($attachment['filename'] ?? __('Download attachment', 'superworld-core')); ?></a> <span class="description"><?php echo esc_html(size_format((int) ($attachment['size'] ?? 0))); ?> · <?php echo esc_html($attachment['mime'] ?? ''); ?></span></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($history) : ?>
        <h2><?php esc_html_e('Status history', 'superworld-core'); ?></h2>
        <table class="widefat striped" style="max-width:1000px"><thead><tr>
            <th scope="col"><?php esc_html_e('Date (UTC)', 'superworld-core'); ?></th>
            <th scope="col"><?php esc_html_e('Previous status', 'superworld-core'); ?></th>
            <th scope="col"><?php esc_html_e('Status', 'superworld-core'); ?></th>
            <th scope="col"><?php esc_html_e('Changed by', 'superworld-core'); ?></th>
        </tr></thead><tbody>
            <?php foreach ($history as $entry) : ?>
                <tr><?php foreach ($entry as $value) : ?><td><?php echo esc_html($value ?: '—'); ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
        </tbody></table>
    <?php endif; ?>
</div>
