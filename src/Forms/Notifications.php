<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** A claimed delivery is never repeated by idempotent browser retries. */
final class Notifications
{
    public function __construct(private Repository $repository) {}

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
        $recipients = $settings['recipients'] ?? '';
        $recipients = is_array($recipients) ? $recipients : preg_split('/[\s,;]+/', (string) $recipients);
        $recipients = array_values(array_unique(array_filter(array_map('sanitize_email', $recipients ?: []), 'is_email')));
        if ($recipients === []) {
            $this->repository->finishNotification($id, 'failed');
            return;
        }
        $type = $submission['kind'] === 'inquiry' ? 'Product Inquiry' : (FormConfig::types()[$submission['type']] ?? $submission['type']);
        $message = [
            'Reference: ' . $submission['reference'], 'Type: ' . $type,
            'Submitted (UTC): ' . $submission['created_at'],
        ];
        foreach (['fullname' => 'Name', 'company' => 'Company', 'email' => 'Email'] as $key => $label) {
            if (!empty($submission['fields'][$key])) {
                $message[] = $label . ': ' . $submission['fields'][$key];
            }
        }
        $message[] = 'Products: ' . $submission['item_count'];
        $page = $submission['kind'] === 'inquiry' ? 'superworld-inquiries' : 'superworld-support';
        $message[] = 'View the protected submission: ' . add_query_arg(['page' => $page, 'submission' => $id], admin_url('admin.php'));
        try {
            $sent = wp_mail($recipients, '[Superworld] ' . $type . ' ' . $submission['reference'], implode("\n", $message), ['Content-Type: text/plain; charset=UTF-8']);
            $this->repository->finishNotification($id, $sent ? 'sent' : 'failed');
        } catch (\Throwable $exception) {
            $this->repository->finishNotification($id, 'failed');
        }
    }
}
