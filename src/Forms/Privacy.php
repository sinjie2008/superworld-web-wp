<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** WordPress personal data export and erasure integration for form submissions. */
final class Privacy
{
    private const EXPORT_BATCH = 50;
    private const ERASE_BATCH = 25;

    public function __construct(private object $repository, private ?object $attachments = null) {}

    public function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [$this, 'registerExporter']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'registerEraser']);
        add_action('admin_init', [$this, 'registerPolicyContent']);
    }

    public function registerExporter(array $exporters): array
    {
        $exporters['superworld-core-forms'] = [
            'exporter_friendly_name' => __('Superworld form submissions', 'superworld-core'),
            'callback' => [$this, 'export'],
        ];
        return $exporters;
    }

    public function registerEraser(array $erasers): array
    {
        $erasers['superworld-core-forms'] = [
            'eraser_friendly_name' => __('Superworld form submissions', 'superworld-core'),
            'callback' => [$this, 'erase'],
        ];
        return $erasers;
    }

    /** WordPress privacy exporter callback. Each call returns one bounded page. */
    public function export(string|array $emailAddress, int $page = 1): array|\WP_Error
    {
        $email = $this->requestedEmail($emailAddress);
        if ($email === '') {
            return ['data' => [], 'done' => true];
        }
        $page = max(1, $page);
        $rows = $this->repository->findByEmail($email, ($page - 1) * self::EXPORT_BATCH, self::EXPORT_BATCH);
        if (is_wp_error($rows)) {
            return $rows;
        }
        $data = [];
        foreach ((array) $rows as $submission) {
            if (!is_array($submission)) {
                continue;
            }
            $reference = (string) ($submission['reference'] ?? ('#' . ($submission['id'] ?? '')));
            $fields = is_array($submission['fields'] ?? null) ? $submission['fields'] : [];
            $items = is_array($submission['items'] ?? null) ? $submission['items'] : [];
            $categories = is_array($submission['categories'] ?? null) ? $submission['categories'] : [];
            $files = is_array($submission['attachments'] ?? null) ? $submission['attachments'] : [];
            $values = [
                __('Submission reference', 'superworld-core') => $reference,
                __('Submission type', 'superworld-core') => (string) ($submission['type'] ?? $submission['form_type'] ?? ''),
                __('Submission category', 'superworld-core') => (string) ($submission['kind'] ?? ''),
                __('Submission date', 'superworld-core') => (string) ($submission['created_at'] ?? ''),
                __('Status', 'superworld-core') => (string) ($submission['status'] ?? ''),
            ];
            foreach ($this->flatten($fields) as $label => $value) {
                $values[__('Form field', 'superworld-core') . ': ' . $label] = $value;
            }
            if ($categories) {
                $values[__('Product categories', 'superworld-core')] = $this->json($categories);
            }
            foreach ($items as $index => $item) {
                if (is_array($item)) {
                    $values[sprintf(__('Product item %d', 'superworld-core'), $index + 1)] = $this->json($item);
                }
            }
            foreach ($files as $index => $file) {
                if (!is_array($file)) {
                    continue;
                }
                $values[sprintf(__('Attachment %d', 'superworld-core'), $index + 1)] = implode('; ', array_filter([
                    (string) ($file['filename'] ?? ''), (string) ($file['mime'] ?? ''),
                    isset($file['size']) ? size_format((int) $file['size']) : '',
                ]));
            }
            $groupId = 'superworld-form-' . sanitize_key((string) ($submission['kind'] ?? 'submission'));
            $data[] = [
                'group_id' => $groupId,
                'group_label' => __('Superworld form submissions', 'superworld-core'),
                'item_id' => $groupId . '-' . sanitize_key($reference),
                'data' => $this->exportData($values),
            ];
        }
        return ['data' => $data, 'done' => count((array) $rows) < self::EXPORT_BATCH];
    }

    /** WordPress eraser callback. Always deletes from offset zero so removal cannot skip shifted rows. */
    public function erase(string|array $emailAddress, int $page = 1): array
    {
        $email = $this->requestedEmail($emailAddress);
        if ($email === '') {
            return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        }
        // WP increments $page between calls. Since each successful call removes rows,
        // always begin at zero; otherwise later pages would skip the rows shifted forward.
        $rows = $this->repository->findByEmail($email, 0, self::ERASE_BATCH);
        if (is_wp_error($rows)) {
            return ['items_removed' => false, 'items_retained' => true, 'messages' => [__('Could not read Superworld submissions for erasure. Some data may remain; an administrator should review the request.', 'superworld-core')], 'done' => true];
        }
        $removed = false;
        $retained = false;
        $eraseFailure = false;
        $messages = [];
        foreach ((array) $rows as $submission) {
            if (!is_array($submission) || empty($submission['id'])) {
                continue;
            }
            $attachmentFailure = false;
            foreach ((array) ($submission['attachments'] ?? []) as $file) {
                if (!is_array($file)) {
                    $retained = true;
                    $attachmentFailure = true;
                    $messages[] = __('An attachment record is invalid. Its submission was retained so the request can be reviewed.', 'superworld-core');
                    break;
                }
                if (!$this->attachments || !method_exists($this->attachments, 'delete')) {
                    $retained = true;
                    $attachmentFailure = true;
                    $messages[] = __('A submitted attachment could not be removed from private storage. Its submission was retained so the request can be retried.', 'superworld-core');
                    break;
                }
                try {
                    $deleteResult = $this->attachments->delete($file);
                    if (is_wp_error($deleteResult) || $deleteResult !== true) {
                        $retained = true;
                        $attachmentFailure = true;
                        $messages[] = __('A submitted attachment could not be removed from private storage. Its submission was retained so the request can be retried.', 'superworld-core');
                        break;
                    }
                } catch (\Throwable) {
                    $retained = true;
                    $attachmentFailure = true;
                    $messages[] = __('A submitted attachment could not be removed from private storage. Its submission was retained so the request can be retried.', 'superworld-core');
                    break;
                }
            }
            if ($attachmentFailure) {
                $eraseFailure = true;
                break;
            }
            $result = $this->repository->delete((int) $submission['id'], $email);
            if (is_wp_error($result) || $result !== true) {
                $retained = true;
                $eraseFailure = true;
                $messages[] = __('A Superworld submission could not be removed from storage. Its attachment information remains available so the request can be retried.', 'superworld-core');
                break;
            }
            $removed = true;
        }
        $count = count((array) $rows);
        return [
            'items_removed' => $removed,
            'items_retained' => $retained,
            'messages' => array_values(array_unique($messages)),
            'done' => $count < self::ERASE_BATCH || $eraseFailure,
        ];
    }

    public function registerPolicyContent(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        $content = '<p>' . esc_html__('Superworld Core stores inquiry cart and support form submissions in this WordPress site, including contact details, submitted form fields, product selections, status history, and any uploaded attachment metadata. Administrators can export or erase submissions associated with a verified email address using the WordPress privacy tools. Anonymous submissions without an email address cannot be located by those tools.', 'superworld-core') . '</p>';
        $content .= '<p>' . esc_html__('Private form attachments are kept in the plugin’s protected storage. Submission records and attachments are retained until an administrator processes an applicable privacy erasure request. Temporary inquiry cart drafts expire after 30 days. Deactivating or uninstalling the plugin does not delete business submissions; these records remain in the database until explicitly erased.', 'superworld-core') . '</p>';
        wp_add_privacy_policy_content(__('Superworld Core forms', 'superworld-core'), wp_kses_post($content));
    }

    private function requestedEmail(string|array $emailAddress): string
    {
        $rawEmail = is_array($emailAddress) ? ($emailAddress['email'] ?? '') : $emailAddress;
        $email = sanitize_email((string) $rawEmail);
        return is_email($email) ? strtolower($email) : '';
    }

    private function flatten(array $values, string $prefix = ''): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            $label = $prefix === '' ? (string) $key : $prefix . ' / ' . (string) $key;
            if (is_array($value)) {
                $result += $this->flatten($value, $label);
            } elseif (is_scalar($value) || $value === null) {
                $result[$label] = is_bool($value) ? ($value ? __('Yes', 'superworld-core') : __('No', 'superworld-core')) : (string) $value;
            } else {
                $result[$label] = $this->json($value);
            }
        }
        return $result;
    }

    private function json(mixed $value): string
    {
        return (string) wp_json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function exportData(array $values): array
    {
        $data = [];
        foreach ($values as $name => $value) {
            $data[] = ['name' => (string) $name, 'value' => (string) $value];
        }
        return $data;
    }
}
