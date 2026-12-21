<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

use Superworld\Core\Website\AdminMenu;

/** WordPress administration for private inquiry and support submissions. */
final class Admin
{
    private const CAPABILITY = 'manage_options';
    private const STATUSES = ['pending', 'in-progress', 'completed'];
    private const DEFAULTS = ['enabled' => false, 'recipients' => '', 'cc' => '', 'inquiry' => true, 'support' => true];

    private ?array $submission = null;

    public function __construct(private object $repository, private ?object $attachmentStore = null) {}

    public function register(): void
    {
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_init', [$this, 'loadDetail']);
        add_action('admin_post_superworld_forms_status', [$this, 'changeStatus']);
        add_action('admin_post_superworld_forms_export', [$this, 'exportSubmissions']);
        add_action('admin_post_superworld_forms_export_submission', [$this, 'exportSubmission']);
        add_action('admin_post_superworld_forms_attachment', [$this, 'downloadAttachment']);
        add_action('wp_ajax_superworld_forms_list', [$this, 'listRows']);
        add_action('wp_ajax_superworld_forms_delete', [$this, 'deleteRows']);
    }

    public function registerSettings(): void
    {
        register_setting('superworld_forms_settings_group', 'superworld_forms_settings', [
            'type' => 'array', 'sanitize_callback' => [$this, 'sanitizeSettings'], 'default' => self::DEFAULTS,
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
                $valid[strtolower($email)] ??= $email;
            } else {
                $invalid[] = $email;
            }
        }
        if ($invalid) {
            add_settings_error('superworld_forms_settings', 'invalid_recipients', __('Some invalid recipient addresses were removed.', 'superworld-core'), 'error');
        }
        $previous = get_option('superworld_forms_settings', [])['cc'] ?? '';
        $copies = Notifications::copies(array_key_exists('cc', $value) ? $value['cc'] : $previous, $valid);
        if ($copies === null) {
            add_settings_error('superworld_forms_settings', 'invalid_cc',
                __('CC was not updated. Enter valid email addresses separated by commas.', 'superworld-core'), 'error');
            $copies = Notifications::copies($previous, $valid) ?? [];
        }
        return [
            'turnstile' => Turnstile::sanitize($value['turnstile'] ?? null),
            'enabled' => !empty($value['enabled']),
            'recipients' => implode(', ', $valid),
            'cc' => implode(', ', $copies),
            'inquiry' => !empty($value['inquiry']),
            'support' => !empty($value['support']),
        ];
    }

    public function renderSettings(): void
    {
        $this->guardPage();
        $settings = wp_parse_args((array) get_option('superworld_forms_settings', []), self::DEFAULTS);
        if (!is_string($settings['cc'])) $settings['cc'] = '';
        if (is_array($settings['recipients'])) $settings['recipients'] = implode(', ', array_filter($settings['recipients'], 'is_string'));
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
        $filters = $this->filters($kind);
        $page = max(1, absint($_GET['paged'] ?? 1));
        if ($this->submission !== null) {
            $this->template('admin-forms-detail.php', [
                'presenter' => new SubmissionPresenter(\Superworld\Core\Core\Plugin::api()),
                'exportNonce' => self::exportNonce($kind, (int) $this->submission['id']),
                'kind' => $kind, 'submission' => $this->submission, 'statuses' => self::STATUSES,
                'query' => self::listQuery($filters, $page),
            ]);
            return;
        }
        $this->template('admin-forms-list.php', [
            'kind' => $kind, 'columns' => self::columns($kind),
            'page' => $page, 'filters' => $filters, 'query' => self::listQuery($filters), 'statuses' => self::STATUSES, 'formTypes' => FormConfig::types(),
        ]);
    }

    /** Resolve private deep links before the admin header commits the HTTP status. */
    public function loadDetail(): void
    {
        global $plugin_page;
        if (!in_array($plugin_page ?? '', [AdminMenu::FORMS, AdminMenu::SUPPORT], true)) return;
        $id = absint($_GET['submission'] ?? 0);
        if (!$id) {
            add_action('admin_enqueue_scripts', [$this, 'enqueueTable']);
            return;
        }

        $this->guardPage();
        $kind = $plugin_page === AdminMenu::FORMS ? 'inquiry' : 'support';
        $submission = $this->repository->find($id);
        if (is_wp_error($submission)) {
            wp_die(esc_html($submission->get_error_message()), '', ['response' => 500]);
        }
        if (!is_array($submission) || ($submission['kind'] ?? $kind) !== $kind) {
            wp_die(esc_html__('Submission not found.', 'superworld-core'), '', ['response' => 404]);
        }
        $this->submission = $submission;
        if ($kind === 'inquiry' && !empty($submission['items'])) {
            add_action('admin_enqueue_scripts', [$this, 'enqueueTable']);
        }
    }

    public function enqueueTable(): void
    {
        $url = plugins_url('src/Forms/', SUPERWORLD_CORE_FILE);
        wp_enqueue_script('superworld-datatables', plugins_url('assets/datatables/dataTables.min.js', SUPERWORLD_CORE_FILE),
            ['jquery'], '2.3.4', true);
        $script = $this->submission ? 'admin-products' : 'admin-submissions';
        wp_enqueue_script($this->submission ? 'superworld-requested-products' : 'superworld-submissions',
            $url . $script . '.js', $this->submission ? ['superworld-datatables'] : ['superworld-datatables', 'wp-i18n'],
            (string) filemtime(__DIR__ . "/$script.js"), true);
        wp_enqueue_style('superworld-requested-products', $url . 'admin-products.css', [],
            (string) filemtime(__DIR__ . '/admin-products.css'));
    }

    private static function columns(string $kind): array
    {
        $columns = ['reference' => __('Reference', 'superworld-core'), 'created_at' => __('Date', 'superworld-core')];
        if ($kind === 'support') $columns['form_type'] = __('Form type', 'superworld-core');
        $columns += ['fullname' => __('Customer', 'superworld-core'), 'company' => __('Company', 'superworld-core'),
            'email' => __('Email', 'superworld-core')];
        if ($kind === 'inquiry') $columns['item_count'] = __('Products', 'superworld-core');
        $columns['status'] = __('Status', 'superworld-core');
        return $columns;
    }

    private function guardList(string $operation): string
    {
        $kind = $this->requestKind($_POST['kind'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$kind || !current_user_can(self::CAPABILITY)
            || !is_string($_POST['nonce'] ?? null) || !wp_verify_nonce($_POST['nonce'], "superworld_forms_{$operation}_$kind")) {
            wp_send_json_error(__('Permission denied or session expired. Reload the page.', 'superworld-core'), 403);
        }
        return $kind;
    }

    private static function rowNonce(string $kind, int $id, string $reference): string
    {
        return "superworld_forms_delete_{$kind}_{$id}_$reference";
    }

    public function listRows(): void
    {
        $kind = $this->guardList('list');
        $filters = $this->filters($kind);
        $identities = ($_POST['selection'] ?? '') === 'all';
        $result = $this->repository->listSubmissions($kind, $filters, max(1, absint($_GET['paged'] ?? 1)), $filters['length'], $identities);
        if (is_wp_error($result)) wp_send_json_error($result->get_error_message(), 503);
        $rows = [];
        $types = FormConfig::types();
        $query = self::listQuery($filters, $result['page']);
        foreach ($result['items'] as $row) {
            $id = (int) $row['id'];
            $entry = ['id' => $id, 'reference' => $row['reference'],
                'token' => wp_create_nonce(self::rowNonce($kind, $id, $row['reference']))];
            if (!$identities) {
                $fields = SubmissionPresenter::fields($row);
                foreach (['fullname', 'company', 'email'] as $key) {
                    $entry[$key] = $row['form_type'] === 'anonymous' ? '' : SubmissionPresenter::text($fields[$key] ?? $row[$key]);
                }
                $entry['created_at'] = $row['created_at'];
                $entry['status'] = SubmissionPresenter::label($row['status']);
                $entry['form_type'] = $types[$row['form_type']] ?? $row['form_type'];
                $entry['item_count'] = (int) $row['item_count'];
                $entry['url'] = AdminMenu::url(AdminMenu::FORMS, AdminMenu::formPage($kind), ['submission' => $id] + $query);
            }
            $rows[] = $entry;
        }
        wp_send_json_success(['rows' => $rows, 'total' => $result['total'], 'page' => $result['page']]);
    }

    public function deleteRows(): void
    {
        $kind = $this->guardList('delete');
        $json = $_POST['selection'] ?? null;
        $rows = is_string($json) ? json_decode(wp_unslash($json), true, 4) : null;
        $invalid = __('Invalid selection. Refresh and select the submissions again.', 'superworld-core');
        if (!is_array($rows) || !array_is_list($rows) || !$rows || count($rows) > 20
            || ($_POST['confirmed'] ?? '') !== (string) count($rows)) {
            wp_send_json_error($invalid, 400);
        }
        // Validate the complete batch before deleting anything. A filter is never a delete target.
        $verified = [];
        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $reference = $row['reference'] ?? null;
            if (!is_int($id) || $id < 1 || isset($verified[$id]) || !is_string($reference) || $reference === ''
                || !is_string($row['token'] ?? null) || !wp_verify_nonce($row['token'], self::rowNonce($kind, $id, $reference))) {
                wp_send_json_error($invalid, 403);
            }
            $verified[$id] = $reference;
        }
        if (!$this->attachmentStore instanceof Attachments) {
            wp_send_json_error(__('Private storage unavailable. No submissions deleted.', 'superworld-core'), 503);
        }
        $deleted = $failed = [];
        foreach ($verified as $id => $reference) {
            $result = $this->repository->deleteSubmission($id, $kind, $reference, $this->attachmentStore);
            if ($result === true) {
                $deleted[] = $id;
            } else {
                $failed[] = ['id' => $id, 'reference' => $reference, 'message' => $result->get_error_message()];
            }
        }
        wp_send_json_success(compact('deleted', 'failed'));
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
        $query = self::listQuery($this->filters($kind), absint($_GET['paged'] ?? 1));
        wp_safe_redirect(AdminMenu::url(AdminMenu::FORMS, AdminMenu::formPage($kind),
            ['submission' => $id, 'notice' => 'status-updated'] + $query));
        exit;
    }

    private static function exportNonce(string $kind, int $id): string
    {
        return 'superworld_forms_export_submission_' . $kind . '_' . $id;
    }

    public function exportSubmission(): void
    {
        $kind = $this->requestKind($_POST['kind'] ?? '');
        $id = filter_var($_POST['submission_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$kind || !$id) {
            wp_die(esc_html__('Invalid submission.', 'superworld-core'), '', ['response' => 400]);
        }
        $this->guardAction(self::exportNonce($kind, $id));
        $row = $this->repository->find($id);
        if (is_wp_error($row)) {
            wp_die(esc_html($row->get_error_message()), '', ['response' => 503]);
        }
        if (!$row || $row['kind'] !== $kind || $row['id'] !== $id) {
            wp_die(esc_html__('Submission not found.', 'superworld-core'), '', ['response' => 404]);
        }
        if (!class_exists(\ZipArchive::class)) {
            wp_die(esc_html__('Excel export requires PHP ZIP support.', 'superworld-core'), '', ['response' => 503]);
        }
        try {
            $export = new SubmissionExport($this->repository, new SubmissionPresenter(\Superworld\Core\Core\Plugin::api()));
            $detailUrl = AdminMenu::url(AdminMenu::FORMS, AdminMenu::formPage($kind), ['submission' => $id]);
            $out = $export->buildIndividual($row, $detailUrl);
        } catch (\Throwable) {
            wp_die(esc_html__('Unable to prepare the submission workbook.', 'superworld-core'), '', ['response' => 500]);
        }
        $this->sendExport($out, "superworld-$kind-submission-$id.xlsx", 'xlsx');
    }

    public function exportSubmissions(): void
    {
        $this->guardAction('superworld_forms_export');
        $kind = $this->requestKind($_GET['kind'] ?? '');
        $format = $_GET['format'] ?? 'csv';
        if (!$kind || !in_array($format, ['csv', 'xlsx'], true)) {
            wp_die(esc_html__('Invalid export type.', 'superworld-core'), '', ['response' => 400]);
        }
        if ($format === 'xlsx' && !class_exists(\ZipArchive::class)) {
            wp_die(esc_html__('Excel export requires PHP ZIP support. CSV is still available.', 'superworld-core'), '', ['response' => 503]);
        }
        try {
            $export = new SubmissionExport($this->repository, new SubmissionPresenter(\Superworld\Core\Core\Plugin::api()));
            $out = $export->build($kind, $this->filters($kind), $format);
        } catch (\Throwable) {
            wp_die(esc_html__('Unable to prepare the export. Try a smaller date range.', 'superworld-core'), '', ['response' => 500]);
        }
        if (is_wp_error($out)) wp_die(esc_html($out->get_error_message()), '', ['response' => 503]);
        $this->sendExport($out, 'superworld-' . $kind . '-submissions-' . gmdate('Ymd-His') . '.' . $format, $format);
    }

    private function sendExport(mixed $out, string $filename, string $format): never
    {
        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . ($format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
        header('Content-Disposition: attachment; filename="' . $filename . '"');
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
        $search = sanitize_text_field(wp_unslash((string) ($_GET['s'] ?? '')));
        $type = sanitize_key((string) ($_GET['type'] ?? ''));
        $status = sanitize_key((string) ($_GET['status'] ?? ''));
        $from = sanitize_text_field((string) ($_GET['date_from'] ?? ''));
        $to = sanitize_text_field((string) ($_GET['date_to'] ?? ''));
        $sort = sanitize_key((string) ($_GET['sort'] ?? 'desc'));
        $orderby = sanitize_key((string) ($_GET['orderby'] ?? ''));
        $length = absint($_GET['length'] ?? 10);
        return [
            'search' => mb_substr($search, 0, 120),
            'type' => $kind === 'support' && in_array($type, array_keys(FormConfig::types()), true) ? $type : '',
            'status' => in_array($status, self::STATUSES, true) ? $status : '',
            'date_from' => $this->validDate($from), 'date_to' => $this->validDate($to),
            'orderby' => isset(self::columns($kind)[$orderby]) ? $orderby : 'created_at',
            'order' => $sort === 'asc' ? 'ASC' : 'DESC',
            'length' => in_array($length, [10, 25, 50, 100], true) ? $length : 10,
        ];
    }

    private function validDate(string $date): string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date ? $date : '';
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

    /** Only carry validated list parameters between admin screens and actions. */
    private static function listQuery(array $filters, int $page = 1): array
    {
        $args = [
            's' => $filters['search'], 'type' => $filters['type'], 'status' => $filters['status'],
            'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'],
            'sort' => $filters['order'] === 'ASC' ? 'asc' : '',
            'orderby' => $filters['orderby'] === 'created_at' ? '' : $filters['orderby'],
            'length' => $filters['length'] === 10 ? '' : (string) $filters['length'],
        ];
        $args = array_map('rawurlencode', array_filter($args, static fn($value): bool => $value !== ''));
        if ($page > 1) $args['paged'] = $page;
        return $args;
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
