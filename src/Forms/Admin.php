<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** WordPress administration for private inquiry and support submissions. */
final class Admin
{
    private const CAPABILITY = 'manage_options';
    private const STATUSES = ['pending', 'in-progress', 'completed'];

    public function __construct(private object $repository, private ?object $attachmentStore = null) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_post_superworld_forms_status', [$this, 'changeStatus']);
        add_action('admin_post_superworld_forms_export', [$this, 'exportCsv']);
        add_action('admin_post_superworld_forms_attachment', [$this, 'downloadAttachment']);
    }

    public function menu(): void
    {
        add_submenu_page('superworld', __('Inquiry Cart Submissions', 'superworld-core'), __('Inquiry Cart Submissions', 'superworld-core'), self::CAPABILITY, 'superworld-inquiries', fn() => $this->renderList('inquiry'));
        add_submenu_page('superworld', __('Support Form Submissions', 'superworld-core'), __('Support Form Submissions', 'superworld-core'), self::CAPABILITY, 'superworld-support', fn() => $this->renderList('support'));
        add_submenu_page('superworld', __('Form Settings', 'superworld-core'), __('Form Settings', 'superworld-core'), self::CAPABILITY, 'superworld-form-settings', [$this, 'renderSettings']);
    }

    public function registerSettings(): void
    {
        register_setting('superworld_forms_settings_group', 'superworld_forms_settings', [
            'type' => 'array', 'sanitize_callback' => [$this, 'sanitizeSettings'], 'default' => ['enabled' => false, 'recipients' => '', 'inquiry' => true, 'support' => true],
        ]);
    }

    public function sanitizeSettings(mixed $value): array
    {
        if (!current_user_can(self::CAPABILITY)) {
            return (array) get_option('superworld_forms_settings', []);
        }
        $value = is_array($value) ? $value : [];
        $emails = preg_split('/[,;\s]+/', sanitize_text_field((string) ($value['recipients'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $valid = [];
        $invalid = [];
        foreach ($emails as $email) {
            $email = sanitize_email($email);
            if (is_email($email)) {
                $valid[] = $email;
            } else {
                $invalid[] = $email;
            }
        }
        if ($invalid) {
            add_settings_error('superworld_forms_settings', 'invalid_recipients', __('Some invalid recipient addresses were removed.', 'superworld-core'), 'error');
        }
        return [
            'turnstile' => Turnstile::sanitize($value['turnstile'] ?? null),
            'enabled' => !empty($value['enabled']),
            'recipients' => implode(', ', array_values(array_unique($valid))),
            'inquiry' => !empty($value['inquiry']),
            'support' => !empty($value['support']),
        ];
    }

    public function renderSettings(): void
    {
        $this->guardPage();
        $settings = wp_parse_args((array) get_option('superworld_forms_settings', []), ['enabled' => false, 'recipients' => '', 'inquiry' => true, 'support' => true]);
        $turnstile = Turnstile::settings();
        $configured = Turnstile::configured($turnstile);
        if ($configured && !$turnstile['enabled']) {
            wp_enqueue_script('superworld-turnstile', Turnstile::SCRIPT, [], null, true);
        }
        $this->template('admin-forms-settings.php', compact('settings', 'turnstile', 'configured'));
    }

    public function renderList(string $kind): void
    {
        $this->guardPage();
        $id = absint($_GET['submission'] ?? 0);
        if ($id > 0) {
            $this->renderDetail($kind, $id);
            return;
        }
        $filters = $this->filters($kind);
        $page = max(1, absint($_GET['paged'] ?? 1));
        $result = $this->repository->paginate($kind, $filters, $page, 20);
        if (is_wp_error($result)) {
            wp_die(esc_html($result->get_error_message()), '', ['response' => 500]);
        }
        $this->template('admin-forms-list.php', [
            'kind' => $kind, 'items' => (array) ($result['items'] ?? []), 'total' => max(0, (int) ($result['total'] ?? 0)),
            'page' => $page, 'filters' => $filters, 'statuses' => self::STATUSES, 'formTypes' => FormConfig::types(),
        ]);
    }

    private function renderDetail(string $kind, int $id): void
    {
        $submission = $this->repository->find($id);
        if (is_wp_error($submission)) {
            wp_die(esc_html($submission->get_error_message()), '', ['response' => 500]);
        }
        if (!is_array($submission) || ($submission['kind'] ?? $kind) !== $kind) {
            wp_die(esc_html__('Submission not found.', 'superworld-core'), '', ['response' => 404]);
        }
        $this->template('admin-forms-detail.php', ['kind' => $kind, 'submission' => $submission, 'statuses' => self::STATUSES]);
    }

    public function changeStatus(): void
    {
        $this->guardAction('superworld_forms_status');
        $kind = $this->requestKind($_POST['kind'] ?? '');
        $id = absint($_POST['submission_id'] ?? 0);
        $status = sanitize_key((string) ($_POST['status'] ?? ''));
        if (!$kind || !$id || !in_array($status, self::STATUSES, true)) {
            wp_die(esc_html__('Invalid status request.', 'superworld-core'), '', ['response' => 400]);
        }
        $existing = $this->repository->find($id);
        if (is_wp_error($existing)) {
            wp_die(esc_html($existing->get_error_message()), '', ['response' => 503]);
        }
        if (!is_array($existing) || ($existing['kind'] ?? $kind) !== $kind) {
            wp_die(esc_html__('Submission not found.', 'superworld-core'), '', ['response' => 404]);
        }
        $result = $this->repository->updateStatus($id, $status, get_current_user_id());
        if (is_wp_error($result)) {
            wp_die(esc_html($result->get_error_message()), '', ['response' => 400]);
        }
        wp_safe_redirect($this->detailUrl($kind, $id, 'status-updated'));
        exit;
    }

    public function exportCsv(): void
    {
        $this->guardAction('superworld_forms_export');
        $kind = $this->requestKind($_GET['kind'] ?? '');
        if (!$kind) {
            wp_die(esc_html__('Invalid export type.', 'superworld-core'), '', ['response' => 400]);
        }
        $filters = $this->filters($kind);
        // Finish the bounded database reads before sending a downloadable response.
        // Larger exports spill to a temporary file rather than filling PHP memory.
        $out = fopen('php://temp/maxmemory:2097152', 'w+b');
        if ($out === false) {
            wp_die(esc_html__('Could not open export stream.', 'superworld-core'), '', ['response' => 500]);
        }
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['ID', 'Reference', 'Submitted', 'Type', 'Name', 'Company', 'Email', 'Status', 'Fields', 'Categories', 'Items', 'Attachments'], ',', '"', '');
        $offset = 0;
        $batch = 200;
        do {
            $rows = $this->repository->export($kind, $filters, $batch, $offset);
            if (is_wp_error($rows)) {
                fclose($out);
                wp_die(esc_html($rows->get_error_message()), '', ['response' => 503]);
            }
            foreach ((array) $rows as $row) {
                $fields = $this->decode($row['fields'] ?? []);
                $items = $this->decode($row['items'] ?? []);
                $categories = $this->decode($row['categories'] ?? []);
                $attachments = $this->decode($row['attachments'] ?? []);
                fputcsv($out, array_map([$this, 'csvCell'], [
                    $row['id'] ?? '', $row['reference'] ?? '', $row['created_at'] ?? '', $row['type'] ?? '',
                    $fields['fullname'] ?? $fields['full_name'] ?? $fields['name'] ?? '', $fields['company'] ?? $fields['company_name'] ?? '',
                    $fields['email'] ?? $fields['business_email'] ?? '', $row['status'] ?? '',
                    wp_json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    wp_json_encode($categories, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    wp_json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    wp_json_encode($attachments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]), ',', '"', '');
            }
            $count = count((array) $rows);
            $offset += $count;
        } while ($count === $batch);
        rewind($out);
        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="superworld-' . $kind . '-submissions-' . gmdate('Ymd-His') . '.csv"');
        fpassthru($out);
        fclose($out);
        exit;
    }

    public function downloadAttachment(): void
    {
        $this->guardAction('superworld_forms_attachment');
        $id = absint($_GET['submission_id'] ?? 0);
        $attachmentId = sanitize_text_field((string) ($_GET['attachment_id'] ?? ''));
        $kind = $this->requestKind($_GET['kind'] ?? '');
        if (!$id || $attachmentId === '' || !$kind || !$this->attachmentStore || !method_exists($this->attachmentStore, 'path')) {
            wp_die(esc_html__('Attachment not found.', 'superworld-core'), '', ['response' => 404]);
        }
        $submission = $this->repository->find($id);
        if (is_wp_error($submission)) {
            wp_die(esc_html($submission->get_error_message()), '', ['response' => 503]);
        }
        if (!is_array($submission) || ($submission['kind'] ?? $kind) !== $kind) {
            wp_die(esc_html__('Attachment not found.', 'superworld-core'), '', ['response' => 404]);
        }
        $file = null;
        foreach ((array) ($submission['attachments'] ?? []) as $candidate) {
            if (is_array($candidate) && (string) ($candidate['id'] ?? '') === $attachmentId) {
                $file = $candidate;
                break;
            }
        }
        if (!$file) {
            wp_die(esc_html__('Attachment not found.', 'superworld-core'), '', ['response' => 404]);
        }
        $path = $this->attachmentStore->path($file);
        if (is_wp_error($path) || !is_string($path) || !is_file($path) || !is_readable($path)) {
            wp_die(esc_html__('Attachment not found.', 'superworld-core'), '', ['response' => 404]);
        }
        $name = sanitize_file_name((string) ($file['filename'] ?? basename($path)));
        $mime = sanitize_mime_type((string) ($file['mime'] ?? 'application/octet-stream')) ?: 'application/octet-stream';
        nocache_headers();
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name));
        header('Content-Length: ' . (string) filesize($path));
        readfile($path);
        exit;
    }

    private function filters(string $kind): array
    {
        $search = sanitize_text_field((string) ($_GET['s'] ?? ''));
        $type = sanitize_key((string) ($_GET['type'] ?? ''));
        $status = sanitize_key((string) ($_GET['status'] ?? ''));
        $from = sanitize_text_field((string) ($_GET['date_from'] ?? ''));
        $to = sanitize_text_field((string) ($_GET['date_to'] ?? ''));
        $sort = sanitize_key((string) ($_GET['sort'] ?? 'desc'));
        return [
            'search' => mb_substr($search, 0, 120),
            'type' => $kind === 'support' && in_array($type, array_keys(FormConfig::types()), true) ? $type : '',
            'status' => in_array($status, self::STATUSES, true) ? $status : '',
            'date_from' => $this->validDate($from), 'date_to' => $this->validDate($to),
            'orderby' => 'created_at', 'order' => $sort === 'asc' ? 'ASC' : 'DESC',
        ];
    }

    private function validDate(string $date): string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date ? $date : '';
    }

    private function csvCell(mixed $value): string
    {
        $value = (string) $value;
        return preg_match('/^[\s\x00-\x1F]*[=+\-@]/u', $value) === 1 ? "'" . $value : $value;
    }

    private function decode(mixed $value): array
    {
        if (is_array($value)) return $value;
        if (!is_string($value) || $value === '') return [];
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function guardPage(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('Permission denied.', 'superworld-core'), '', ['response' => 403]);
        }
    }

    private function guardAction(string $nonceAction): void
    {
        $this->guardPage();
        check_admin_referer($nonceAction);
    }

    private function requestKind(mixed $kind): ?string
    {
        return in_array($kind, ['inquiry', 'support'], true) ? $kind : null;
    }

    private function detailUrl(string $kind, int $id, string $notice = ''): string
    {
        $url = add_query_arg(['page' => $kind === 'inquiry' ? 'superworld-inquiries' : 'superworld-support', 'submission' => $id], admin_url('admin.php'));
        return $notice ? add_query_arg('notice', $notice, $url) : $url;
    }

    private function template(string $name, array $data): void
    {
        $path = (defined('SUPERWORLD_CORE_PATH') ? SUPERWORLD_CORE_PATH : dirname(__DIR__, 2) . '/') . 'templates/' . $name;
        if (!is_file($path)) {
            wp_die(esc_html__('Administration template is unavailable.', 'superworld-core'), '', ['response' => 500]);
        }
        extract($data, EXTR_SKIP);
        require $path;
    }
}
