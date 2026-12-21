<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** Persistence, atomic cart mutations, immutable request identities and bounded admin reads. */
final class Repository
{
    private \wpdb $database;
    private array $tables;

    public function __construct(?\wpdb $database = null)
    {
        global $wpdb;
        $this->database = $database ?? $wpdb;
        $this->tables = Schema::tables($this->database);
    }

    public function tables(): array
    {
        return $this->tables;
    }

    public function createDraft(string $sessionHash): bool|\WP_Error
    {
        $now = gmdate('Y-m-d H:i:s');
        $result = $this->database->query($this->database->prepare(
            "INSERT IGNORE INTO {$this->tables['drafts']} (session_hash,items,created_at,updated_at,expires_at) VALUES (%s,%s,%s,%s,%s)",
            $sessionHash, '[]', $now, $now, gmdate('Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS)
        ));
        return $result === false ? self::storageError() : true;
    }

    public function draft(string $sessionHash, bool $lock = false): array|\WP_Error|null
    {
        $row = $this->database->get_row($this->database->prepare(
            "SELECT * FROM {$this->tables['drafts']} WHERE session_hash = %s AND expires_at > %s" . ($lock ? ' FOR UPDATE' : ''),
            $sessionHash, gmdate('Y-m-d H:i:s')
        ), ARRAY_A);
        if ($this->database->last_error !== '') {
            return self::readError();
        }
        if (!is_array($row)) {
            return null;
        }
        $row['items'] = self::decode($row['items']);
        return $row;
    }

    /** The callback runs while the visitor's row is locked, preventing lost cart updates. */
    public function mutateDraft(string $sessionHash, callable $mutator): array|\WP_Error
    {
        if ($this->database->query('START TRANSACTION') === false) {
            return self::storageError();
        }
        try {
            $draft = $this->draft($sessionHash, true);
            if (is_wp_error($draft)) {
                $this->database->query('ROLLBACK');
                return $draft;
            }
            if ($draft === null) {
                $this->database->query('ROLLBACK');
                return new \WP_Error('superworld_form_session', 'Your session expired. Please refresh the form.', ['status' => 403]);
            }
            $items = $mutator($draft['items']);
            if (is_wp_error($items)) {
                $this->database->query('ROLLBACK');
                return $items;
            }
            if ($this->writeDraft($sessionHash, $items) === false || $this->database->query('COMMIT') === false) {
                $this->database->query('ROLLBACK');
                return self::storageError();
            }
            return $items;
        } catch (\Throwable $exception) {
            $this->database->query('ROLLBACK');
            return self::storageError();
        }
    }

    private function writeDraft(string $sessionHash, array $items): int|false
    {
        return $this->database->update($this->tables['drafts'], [
            'items' => self::encode(array_values($items)), 'updated_at' => gmdate('Y-m-d H:i:s'),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS),
        ], ['session_hash' => $sessionHash], ['%s', '%s', '%s'], ['%s']);
    }

    public function byIdempotency(string $sessionHash, string $key): array|\WP_Error|null
    {
        $row = $this->database->get_row($this->database->prepare(
            "SELECT * FROM {$this->tables['submissions']} WHERE session_hash = %s AND idempotency_key = %s",
            $sessionHash, $key
        ), ARRAY_A);
        if ($this->database->last_error !== '') {
            return self::readError();
        }
        return is_array($row) ? $this->hydrate($row) : null;
    }

    /** Submission/items and clearing the exact submitted cart commit together. */
    public function save(array $submission, array $items, ?array $expectedDraft = null): array|\WP_Error
    {
        if ($this->database->query('START TRANSACTION') === false) {
            return self::storageError();
        }
        try {
            $draft = $this->draft($submission['session_hash'], true);
            if (is_wp_error($draft)) {
                $this->database->query('ROLLBACK');
                return $draft;
            }
            if ($draft === null) {
                $this->database->query('ROLLBACK');
                return new \WP_Error('superworld_form_session', 'Your session expired. Please refresh the form.', ['status' => 403]);
            }
            $existing = $this->byIdempotency($submission['session_hash'], $submission['idempotency_key']);
            if (is_wp_error($existing)) {
                $this->database->query('ROLLBACK');
                return $existing;
            }
            if ($existing !== null) {
                $this->database->query('ROLLBACK');
                return hash_equals($existing['request_hash'], $submission['request_hash'])
                    ? ['submission' => $existing, 'duplicate' => true]
                    : new \WP_Error('superworld_form_idempotency', 'This request key was already used with different details. Please refresh the form.', ['status' => 409]);
            }
            if ($expectedDraft !== null && self::encode($draft['items']) !== self::encode($expectedDraft)) {
                $this->database->query('ROLLBACK');
                return new \WP_Error('superworld_cart_changed', 'Your product cart changed. Please review it and submit again.', ['status' => 409]);
            }
            $now = gmdate('Y-m-d H:i:s');
            $savedFields = $submission['fields'];
            if (!empty($savedFields['consent'])) {
                $savedFields['consent_at'] = $now;
            }
            $row = [
                'reference' => 'SW-' . ($submission['kind'] === 'inquiry' ? 'I' : 'S') . '-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5))),
                'kind' => $submission['kind'], 'form_type' => $submission['type'], 'status' => 'pending',
                'session_hash' => $submission['session_hash'], 'idempotency_key' => $submission['idempotency_key'],
                'request_hash' => $submission['request_hash'], 'fullname' => $submission['fields']['fullname'] ?? '',
                'company' => $submission['fields']['company'] ?? '', 'email' => $submission['fields']['email'] ?? '',
                'fields' => self::encode($savedFields), 'categories' => self::encode($submission['categories']),
                'attachments' => self::encode($submission['attachments']),
                'history' => self::encode([['status' => 'pending', 'at' => $now, 'user_id' => 0]]),
                'item_count' => count($items), 'notification_status' => 'queued', 'created_at' => $now, 'updated_at' => $now,
            ];
            if ($this->database->insert($this->tables['submissions'], $row) === false) {
                throw new \RuntimeException('submission');
            }
            $id = (int) $this->database->insert_id;
            foreach ($items as $item) {
                if ($this->database->insert($this->tables['items'], [
                    'submission_id' => $id, 'product_id' => $item['id'], 'sku' => $item['sku'],
                    'quantity' => $item['quantity'], 'snapshot' => self::encode($item),
                ], ['%d', '%d', '%s', '%d', '%s']) === false) {
                    throw new \RuntimeException('item');
                }
            }
            if ($expectedDraft !== null && $this->writeDraft($submission['session_hash'], []) === false) {
                throw new \RuntimeException('draft');
            }
            $row['id'] = $id;
            // Prepare the response from the exact inserted data before committing.
            // No fallible read after COMMIT may turn a saved request into a retry error.
            $saved = $this->hydrate($row, $items);
            if (is_wp_error($saved) || $this->database->query('COMMIT') === false) {
                throw new \RuntimeException('commit');
            }
            return ['submission' => $saved, 'duplicate' => false];
        } catch (\Throwable $exception) {
            $this->database->query('ROLLBACK');
            return self::storageError();
        }
    }

    public function find(int $id): array|\WP_Error|null
    {
        $row = $this->database->get_row($this->database->prepare("SELECT * FROM {$this->tables['submissions']} WHERE id = %d", $id), ARRAY_A);
        if ($this->database->last_error !== '') {
            return self::readError();
        }
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findByEmail(string $email, int $offset = 0, int $limit = 100): array|\WP_Error
    {
        $rows = $this->database->get_results($this->database->prepare(
            "SELECT * FROM {$this->tables['submissions']} WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d",
            $email, max(1, min(500, $limit)), max(0, $offset)
        ), ARRAY_A);
        if ($this->database->last_error !== '' || !is_array($rows)) {
            return self::readError();
        }
        return $this->hydrateRows($rows);
    }

    /** Privacy tools verify the email association again while locking the row. */
    public function delete(int $id, string $email): bool|\WP_Error
    {
        return $this->deleteOwned($id, ['email' => $email]);
    }

    /** Admin actions require the exact immutable identity issued on the originating list. */
    public function deleteSubmission(int $id, string $kind, string $reference, Attachments $store): bool|\WP_Error
    {
        if ($id < 1 || !in_array($kind, ['inquiry', 'support'], true) || $reference === '') {
            return new \WP_Error('superworld_form_not_found', 'Invalid submission.');
        }
        return $this->deleteOwned($id, compact('kind', 'reference'), new SubmissionDeletion($store));
    }

    private function deleteOwned(int $id, array $owner, ?SubmissionDeletion $files = null): bool|\WP_Error
    {
        $failure = new \WP_Error('superworld_form_delete', __('Could not delete the submission. Try again.', 'superworld-core'));
        if ($this->database->query('START TRANSACTION') === false) {
            return $failure;
        }
        try {
            $condition = $files ? 'kind = %s AND reference = %s' : 'email = %s';
            $row = $this->database->get_row($this->database->prepare(
                "SELECT kind,reference,item_count,attachments FROM {$this->tables['submissions']} WHERE id = %d AND $condition FOR UPDATE",
                $id, ...array_values($owner)
            ), ARRAY_A);
            if ($this->database->last_error !== '') {
                throw new \RuntimeException();
            }
            if (!$row || ($files && ($row['kind'] !== $owner['kind'] || $row['reference'] !== $owner['reference']))) {
                $this->database->query('ROLLBACK');
                return new \WP_Error('superworld_form_not_found', __('Submission no longer matches this list. Refresh and check the selection.', 'superworld-core'));
            }
            if ($files && $row['attachments'] !== '[]') {
                // Associations are JSON on the parent. Lock other owners across both kinds until commit.
                $others = $this->database->get_col($this->database->prepare(
                    "SELECT attachments FROM {$this->tables['submissions']} WHERE id <> %d AND attachments <> '[]' FOR UPDATE", $id
                ));
                if ($this->database->last_error !== '' || !is_array($others)) {
                    throw new \RuntimeException();
                }
                $ready = $files->prepare($row['attachments'], $others);
                if (is_wp_error($ready)) {
                    $this->database->query('ROLLBACK');
                    return $ready;
                }
            }
            $removed = $this->database->delete($this->tables['items'], ['submission_id' => $id], ['%d']);
            if ($removed === false || ($files && $removed !== (int) $row['item_count'])
                || $this->database->delete($this->tables['submissions'], ['id' => $id] + $owner) !== 1) {
                throw new \RuntimeException();
            }
            if ($files && !$files->remove()) {
                $failure = SubmissionDeletion::error();
                throw new \RuntimeException();
            }
            if ($this->database->query('COMMIT') === false) {
                throw new \RuntimeException();
            }
            return true;
        } catch (\Throwable) {
            $restored = !$files || $files->restore();
            $this->database->query('ROLLBACK');
            return $restored ? $failure : new \WP_Error('superworld_form_restore',
                __('Deletion failed and a private file could not be restored. Administrator review required.', 'superworld-core'));
        }
    }

    /** Fetch one summary page, or just the identities for an explicit cross-page selection. */
    public function listSubmissions(string $kind, array $filters, int $page, int $length, bool $identities): array|\WP_Error
    {
        [$where, $values] = $this->where($kind, $filters);
        $sql = "SELECT id,reference FROM {$this->tables['submissions']} WHERE $where";
        if (!$identities) {
            $total = $this->database->get_var($this->database->prepare(
                "SELECT COUNT(*) FROM {$this->tables['submissions']} WHERE $where", ...$values
            ));
            if ($this->database->last_error !== '' || $total === null) return self::readError();
            $length = max(1, min(100, $length));
            $page = min(max(1, $page), max(1, (int) ceil($total / $length)));
            $sql = "SELECT id,reference,created_at,form_type,status,fullname,company,email,fields,item_count
                    FROM {$this->tables['submissions']} WHERE $where ORDER BY " . self::orderBy($filters) . ' LIMIT %d OFFSET %d';
            array_push($values, $length, ($page - 1) * $length);
        }
        $rows = $this->database->get_results($this->database->prepare($sql, ...$values), ARRAY_A);
        if ($this->database->last_error !== '' || !is_array($rows)) return self::readError();
        if (!$identities) {
            foreach ($rows as &$row) $row['fields'] = self::decode($row['fields']);
            unset($row);
        }
        return ['items' => $rows, 'total' => (int) ($total ?? count($rows)), 'page' => $page];
    }

    private static function orderBy(array $filters): string
    {
        $column = $filters['orderby'] ?? '';
        if (!in_array($column, ['reference', 'created_at', 'form_type', 'fullname', 'company', 'email', 'item_count', 'status'], true)) {
            $column = 'created_at';
        }
        $direction = strtolower((string) ($filters['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        return "$column $direction, id $direction";
    }

    public function paginate(string $kind, array $filters = [], int $page = 1, int $perPage = 20): array|\WP_Error
    {
        $perPage = max(1, min(100, $perPage));
        [$where, $values] = $this->where($kind, $filters);
        $total = $this->database->get_var($this->database->prepare("SELECT COUNT(*) FROM {$this->tables['submissions']} WHERE $where", ...$values));
        if ($this->database->last_error !== '' || $total === null) {
            return self::readError();
        }
        $items = $this->export($kind, $filters, $perPage, (max(1, $page) - 1) * $perPage);
        return is_wp_error($items) ? $items : ['items' => $items, 'total' => (int) $total];
    }

    public function export(string $kind, array $filters = [], int $batch = 200, int $offset = 0): array|\WP_Error
    {
        [$where, $values] = $this->where($kind, $filters);
        $order = self::orderBy($filters);
        $values[] = max(1, min(500, $batch));
        $values[] = max(0, $offset);
        $rows = $this->database->get_results($this->database->prepare(
            "SELECT * FROM {$this->tables['submissions']} WHERE $where ORDER BY $order LIMIT %d OFFSET %d", ...$values
        ), ARRAY_A);
        if ($this->database->last_error !== '' || !is_array($rows)) {
            return self::readError();
        }
        return $this->hydrateRows($rows);
    }

    private function where(string $kind, array $filters): array
    {
        $clauses = ['kind = %s'];
        $values = [in_array($kind, ['inquiry', 'support'], true) ? $kind : 'inquiry'];
        foreach (['status' => 'status', 'type' => 'form_type'] as $key => $column) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $clauses[] = "$column = %s";
                $values[] = $filters[$key];
            }
        }
        $search = $filters['search'] ?? $filters['s'] ?? '';
        if (is_string($search) && $search !== '') {
            $clauses[] = '(reference LIKE %s OR fullname LIKE %s OR company LIKE %s OR email LIKE %s)';
            $like = '%' . $this->database->esc_like(substr($search, 0, 200)) . '%';
            array_push($values, $like, $like, $like, $like);
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            if (is_string($filters[$key] ?? null) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $filters[$key]) === 1) {
                $clauses[] = "created_at $operator %s";
                $values[] = $filters[$key] . ($key === 'date_to' ? ' 23:59:59' : ' 00:00:00');
            }
        }
        return [implode(' AND ', $clauses), $values];
    }

    public function updateStatus(int $id, string $status, int $userId): bool|\WP_Error
    {
        if (!in_array($status, ['pending', 'in-progress', 'completed'], true)) {
            return new \WP_Error('superworld_form_status', 'Select a valid submission status.');
        }
        if ($this->database->query('START TRANSACTION') === false) {
            return self::storageError();
        }
        $row = $this->database->get_row($this->database->prepare("SELECT status,history FROM {$this->tables['submissions']} WHERE id = %d FOR UPDATE", $id), ARRAY_A);
        if ($this->database->last_error !== '') {
            $this->database->query('ROLLBACK');
            return self::readError();
        }
        if (!is_array($row)) {
            $this->database->query('ROLLBACK');
            return new \WP_Error('superworld_form_not_found', 'Submission not found.');
        }
        if ($row['status'] === $status) {
            $this->database->query('ROLLBACK');
            return true;
        }
        $now = gmdate('Y-m-d H:i:s');
        $history = self::decode($row['history']);
        $history[] = ['from' => $row['status'], 'status' => $status, 'at' => $now, 'user_id' => $userId];
        $updated = $this->database->update($this->tables['submissions'], ['status' => $status, 'history' => self::encode($history), 'updated_at' => $now], ['id' => $id]);
        if ($updated === false || $this->database->query('COMMIT') === false) {
            $this->database->query('ROLLBACK');
            return self::storageError();
        }
        return true;
    }

    public function claimNotification(int $id): bool
    {
        return $this->database->query($this->database->prepare(
            "UPDATE {$this->tables['submissions']} SET notification_status = 'sending' WHERE id = %d AND notification_status = 'queued'", $id
        )) === 1;
    }

    public function finishNotification(int $id, string $status): void
    {
        if (in_array($status, ['sent', 'failed', 'disabled'], true)) {
            $this->database->update($this->tables['submissions'], ['notification_status' => $status], ['id' => $id], ['%s'], ['%d']);
        }
    }

    /** Atomic fixed-window counter. Only salted hashes survive until cleanup. */
    public function allowRate(string $identity, string $operation, int $maximum, int $seconds): bool|\WP_Error
    {
        $window = (int) floor(time() / $seconds);
        $key = hash_hmac('sha256', $identity . '|' . $operation . '|' . $window, wp_salt('nonce'));
        $query = $this->database->query($this->database->prepare(
            "INSERT INTO {$this->tables['rates']} (bucket_hash,hits,expires_at) VALUES (%s,1,%s) ON DUPLICATE KEY UPDATE hits = hits + 1",
            $key, gmdate('Y-m-d H:i:s', ($window + 1) * $seconds)
        ));
        if ($query === false) {
            return self::storageError();
        }
        $hits = $this->database->get_var($this->database->prepare("SELECT hits FROM {$this->tables['rates']} WHERE bucket_hash = %s", $key));
        if ($this->database->last_error !== '' || $hits === null) {
            return self::readError();
        }
        return (int) $hits <= $maximum;
    }

    public function cleanup(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        foreach (['drafts', 'rates'] as $table) {
            $this->database->query($this->database->prepare("DELETE FROM {$this->tables[$table]} WHERE expires_at < %s LIMIT 1000", $now));
        }
    }

    private function hydrateRows(array $rows): array|\WP_Error
    {
        $result = [];
        foreach ($rows as $row) {
            $submission = $this->hydrate($row);
            if (is_wp_error($submission)) {
                return $submission;
            }
            $result[] = $submission;
        }
        return $result;
    }

    private function hydrate(array $row, ?array $knownItems = null): array|\WP_Error
    {
        foreach (['id', 'item_count'] as $column) {
            $row[$column] = (int) ($row[$column] ?? 0);
        }
        foreach (['fields', 'categories', 'attachments', 'history'] as $column) {
            $row[$column] = self::decode($row[$column] ?? '[]');
        }
        $row['type'] = $row['form_type'];
        if ($knownItems !== null) {
            $row['items'] = $knownItems;
            return $row;
        }
        $records = $this->database->get_results($this->database->prepare("SELECT snapshot FROM {$this->tables['items']} WHERE submission_id = %d ORDER BY id ASC", $row['id']), ARRAY_A);
        if ($this->database->last_error !== '' || !is_array($records) || count($records) !== $row['item_count']) {
            return self::readError();
        }
        $row['items'] = array_map(static fn(array $item): array => self::decode($item['snapshot']), $records);
        return $row;
    }

    public static function encode(array $value): string
    {
        $encoded = wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded)) {
            throw new \RuntimeException('Invalid form serialization.');
        }
        return $encoded;
    }

    private static function decode(string $value): array
    {
        $decoded = json_decode($value, true, 64);
        return is_array($decoded) ? $decoded : [];
    }

    public static function storageError(): \WP_Error
    {
        return new \WP_Error('superworld_form_storage', 'Your request could not be saved. Your selected products are retained. Please try again.', ['status' => 503]);
    }

    public static function readError(): \WP_Error
    {
        return new \WP_Error('superworld_form_storage_read', 'Form records could not be read. Please try again.', ['status' => 503]);
    }
}
