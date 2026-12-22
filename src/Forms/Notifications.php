<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** A claimed delivery is never repeated by idempotent browser retries. */
final class Notifications
{
    public function __construct(private Repository $repository) {}

    /** Keep the first spelling and exclude all primary recipients, ignoring case. */
    public static function copies(mixed $input, array $recipients): ?array
    {
        if (!is_string($input) || preg_match('/[\x00-\x1f\x7f]|%0[ad]/i', $input)) return null;
        if (trim($input) === '') return [];
        $seen = array_fill_keys(array_map('strtolower', $recipients), true);
        $copies = [];
        foreach (explode(',', $input) as $address) {
            $address = trim($address);
            if (!is_email($address) || sanitize_email($address) !== $address || !filter_var($address, FILTER_VALIDATE_EMAIL)) {
                return null;
            }
            $key = strtolower($address);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $copies[] = $address;
        }
        return $copies;
    }

    public function send(array $submission): void
    {
        $id = (int) $submission['id'];
        if (!$this->repository->claimNotification($id)) {
            return;
        }
        $settings = get_option('superworld_forms_settings', []);
        $settings = is_array($settings) ? $settings : [];
        if (empty($settings['enabled']) || empty($settings[$submission['kind']])) {
            $this->repository->finishNotification($id, 'disabled');
            return;
        }
        $saved = $settings['recipients'] ?? '';
        $addresses = is_array($saved) ? $saved : preg_split('/[\s,;]+/', (string) $saved);
        $recipients = [];
        foreach ($addresses ?: [] as $address) {
            if (!is_string($address)) continue;
            $email = sanitize_email($address);
            if (is_email($email)) $recipients[strtolower($email)] ??= $email;
        }
        $recipients = array_values($recipients);
        if ($recipients === []) {
            $this->repository->finishNotification($id, 'failed');
            return;
        }
        $type = $submission['kind'] === 'inquiry' ? 'Product Inquiry' : (FormConfig::types()[$submission['type']] ?? $submission['type']);
        $message = [
            'Reference: ' . $submission['reference'], 'Type: ' . $type,
            'Submitted (UTC): ' . $submission['created_at'],
        ];
        $fields = SubmissionPresenter::fields($submission);
        foreach (['fullname' => 'Name', 'company' => 'Company', 'email' => 'Email'] as $key => $label) {
            if (!empty($fields[$key])) {
                $message[] = $label . ': ' . $fields[$key];
            }
        }
        if ($submission['kind'] === 'support' && $submission['type'] === 'book-appointment' && !empty($fields['event_id'])) {
            $groups = SubmissionPresenter::groups($submission);
            foreach ($groups[__('Appointment preferences', 'superworld-core')] ?? [] as $label => $value) {
                $message[] = $label . ': ' . $value;
            }
        }
        $message[] = 'Products: ' . $submission['item_count'];
        $page = $submission['kind'] === 'inquiry' ? 'superworld-inquiries' : 'superworld-support';
        $message[] = 'View the protected submission: ' . add_query_arg(['page' => $page, 'submission' => $id], admin_url('admin.php'));
        $headers = ['Content-Type: text/plain; charset=UTF-8'];
        // Recheck stored options here too. Invalid optional copies must not block primary mail.
        $copies = self::copies($settings['cc'] ?? '', $recipients);
        if ($copies) $headers[] = 'Cc: ' . implode(', ', $copies);
        try {
            $sent = wp_mail($recipients, '[Superworld] ' . $type . ' ' . $submission['reference'], implode("\n", $message), $headers);
            $this->repository->finishNotification($id, $sent ? 'sent' : 'failed');
        } catch (\Throwable $exception) {
            $this->repository->finishNotification($id, 'failed');
        }
    }
}
