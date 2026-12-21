<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** Collect the union of headings without holding every hydrated submission in memory. */
final class SubmissionExport
{
    private const REMARKS = [
        'general-inquiry' => 'General inquiry',
        'request-for-quotation' => 'Quotation request',
        'technical-support' => 'Technical support request',
        'quality-complaint' => 'Quality / complaint details',
        'book-appointment' => 'Appointment remarks',
        'anonymous' => 'Anonymous remarks',
    ];

    private array $columns = [];
    private array $streams = [];

    public function __construct(private object $repository, private SubmissionPresenter $presenter) {}

    /** Export only the authorized, fully hydrated record, independent of list or table state. */
    public function buildIndividual(array $row, string $detailUrl): mixed
    {
        $sheet = 'Submission Details';
        $this->columns = [$sheet => array_fill_keys($this->submissionColumns($row['kind'], $row['type']), '')];
        try {
            $this->streams[$sheet] = self::stream();
            // A legacy record may have contact information only in its searchable columns.
            $row['fields'] = SubmissionPresenter::fields($row);
            if ($row['type'] !== 'anonymous') {
                $row['fields'] += array_intersect_key($row, array_flip(['fullname', 'company', 'email']));
            }
            $summary = $this->submission($row, $detailUrl);
            if (!empty($row['updated_at'])) $summary['Updated (UTC)'] = $row['updated_at'];
            if ($row['kind'] === 'inquiry') {
                $table = $this->presenter->productTable($row['items']);
                $summary['Total quantity'] = $table['quantity'];
                $headers = $table['columns'];
                foreach ($headers as $key => $label) {
                    if (str_starts_with($key, 'spec:')) $headers[$key] = 'Spec · ' . $label;
                }
                $this->columns['Product Details'] = ['Reference' => ''] + array_fill_keys($headers, '');
                $this->streams['Product Details'] = self::stream();
                foreach ($table['rows'] as $product) {
                    $line = ['Reference' => $row['reference']];
                    foreach ($headers as $key => $label) {
                        $value = $product[$key] ?? '';
                        $line[$label] = $value === '' && str_starts_with($key, 'spec:') ? '—' : $value;
                    }
                    $this->append('Product Details', $line);
                }
            }
            $this->append($sheet, $summary);
            return $this->workbook();
        } finally {
            $this->closeStreams();
        }
    }

    /** Returns a rewound download stream. No response headers are committed on a read failure. */
    public function build(string $kind, array $filters, string $format): mixed
    {
        $inquiry = $kind === 'inquiry';
        $split = $inquiry && $format === 'xlsx';
        $columns = $this->submissionColumns($kind, $filters['type'] ?? '');
        $product = ['Reference', 'Product number', 'Product name', 'Quantity', 'Series', 'Category', 'Part ID'];
        $this->columns = ['Submissions' => array_fill_keys($columns, '')];
        if ($inquiry) {
            $sheet = $split ? 'Product Details' : 'Submissions';
            $this->columns[$sheet] = ($this->columns[$sheet] ?? []) + array_fill_keys($product, '');
        }
        try {
            foreach ($this->columns as $sheet => $_) $this->streams[$sheet] = self::stream();
            $offset = 0;
            $batch = 10;
            do {
                $rows = $this->repository->export($kind, $filters, $batch, $offset);
                if (is_wp_error($rows)) return $rows;
                foreach ($rows as $row) {
                    $summary = $this->submission($row);
                    if (!$inquiry || $split || !$row['items']) $this->append('Submissions', $summary);
                    if (!$inquiry) continue;
                    foreach ($row['items'] as $item) {
                        $line = $this->product($item);
                        if ($split) {
                            $this->append('Product Details', ['Reference' => $summary['Reference']] + $line);
                        } else {
                            $this->append('Submissions', $summary + $line);
                        }
                    }
                }
                $offset += count($rows);
            } while (count($rows) === $batch);

            return $format === 'xlsx' ? $this->workbook() : $this->csv();
        } finally {
            $this->closeStreams();
        }
    }

    private function workbook(): mixed
    {
        $sheets = [];
        foreach ($this->columns as $sheet => $headers) {
            $sheets[$sheet] = [array_keys($headers), $this->read($sheet)];
        }
        return (new Workbook())->write($sheets);
    }

    private function closeStreams(): void
    {
        foreach ($this->streams as $stream) fclose($stream);
        $this->streams = [];
    }

    private function submissionColumns(string $kind, string $type): array
    {
        $columns = ['ID', 'Reference', 'Submitted (UTC)', 'Form type', 'Status', 'Email notification'];
        foreach (FormConfig::fields() as $key => $field) {
            if ($type === 'anonymous' && !in_array($key, ['remarks', 'consent'], true)) continue;
            if (($key === 'appointment_location' || str_starts_with($key, 'preferred_'))
                && ($kind !== 'support' || ($type !== '' && $type !== 'book-appointment'))) continue;
            $columns[] = $key === 'remarks' ? (self::REMARKS[$type] ?? $field['label']) : $field['label'];
        }
        $columns[] = 'Consent recorded (UTC)';
        if ($kind === 'inquiry') {
            $columns[] = 'Product count';
            $columns[] = 'Total quantity';
        } else {
            $columns[] = 'Product category';
            $columns[] = 'Part number / details';
        }
        return [...$columns, 'Attachments', 'Status history (UTC)'];
    }

    private function submission(array $row, ?string $detailUrl = null): array
    {
        $inquiry = $row['kind'] === 'inquiry';
        $type = $row['type'];
        $data = [
            'ID' => (int) $row['id'], 'Reference' => $row['reference'], 'Submitted (UTC)' => $row['created_at'],
            'Form type' => $inquiry ? 'Inquiry Cart' : (FormConfig::types()[$type] ?? SubmissionPresenter::label($type)),
            'Status' => SubmissionPresenter::label($row['status']),
            'Email notification' => SubmissionPresenter::label($row['notification_status'] ?? 'Not recorded'),
        ];
        $remarks = FormConfig::fields()['remarks']['label'];
        foreach (SubmissionPresenter::groups($row) as $fields) {
            foreach ($fields as $label => $value) {
                if ($label === $remarks && ($detailUrl !== null || !isset($this->columns['Submissions'][$label]))) {
                    $label = self::REMARKS[$type] ?? $label;
                }
                $data[$label] = $value;
            }
        }
        if ($inquiry) {
            $data['Product count'] = count($row['items']);
            $data['Total quantity'] = array_sum(array_map(static fn($item) => (int) ($item['quantity'] ?? 1), $row['items']));
        } else {
            foreach (array_values($row['categories'] ?? []) as $i => $category) {
                $suffix = $i ? ' ' . ($i + 1) : '';
                $data['Product category' . $suffix] = $category['name'] ?? $category['id'] ?? '';
                $data['Part number / details' . $suffix] = (string) ($category['partNumber'] ?? '');
            }
        }
        $files = [];
        foreach (array_values($row['attachments'] ?? []) as $index => $file) {
            $name = $file['filename'] ?? 'Attachment';
            if ($detailUrl !== null && $type === 'anonymous') $name = 'Attachment ' . ($index + 1);
            $reference = $name . ' (' . size_format((int) ($file['size'] ?? 0)) . ')';
            // The admin page issues a fresh protected download. Never export a nonce or a storage path.
            if ($detailUrl !== null) $reference .= "\n" . $detailUrl . '#sw-attachment-' . ($index + 1);
            $files[] = $reference;
        }
        $data['Attachments'] = implode("\n", $files);
        $changes = [];
        foreach (SubmissionPresenter::history($row) as [$at, $from, $to, $actor]) {
            $changes[] = $at . ' · ' . ($from !== '' ? $from . ' → ' : '') . $to . ' · ' . $actor;
        }
        $data['Status history (UTC)'] = implode("\n", $changes);
        return $data;
    }

    private function product(array $item): array
    {
        $product = $this->presenter->product($item);
        $line = [
            'Product number' => $product['number'], 'Product name' => $product['name'],
            'Quantity' => (int) $product['quantity'], 'Series' => $product['series'], 'Category' => $product['category'],
        ] + $product['details'];
        $line['Series information'] = SubmissionPresenter::text($product['metadata']);
        foreach ($product['specs'] as $key => $value) {
            $line['Spec · ' . $key] = $value;
        }
        return $line;
    }

    private static function stream(): mixed
    {
        $stream = fopen('php://temp/maxmemory:2097152', 'w+b');
        if (!$stream) throw new \RuntimeException('Export stream unavailable.');
        return $stream;
    }

    private function append(string $sheet, array $row): void
    {
        foreach ($row as $label => $value) {
            // Keep long saved content in adjacent cells within Excel's UTF-16 cell limit.
            if (is_string($value) && strlen($value) > 32767 && mb_strlen($value) > 16383) {
                foreach (mb_str_split($value, 16383) as $i => $chunk) {
                    $row[$label . ($i ? ' (continued ' . ($i + 1) . ')' : '')] = $chunk;
                }
            }
        }
        $this->columns[$sheet] += array_fill_keys(array_keys($row), '');
        $line = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n";
        if (fwrite($this->streams[$sheet], $line) !== strlen($line)) throw new \RuntimeException('Export write failed.');
    }

    private function read(string $sheet): \Generator
    {
        $stream = $this->streams[$sheet];
        rewind($stream);
        while (($line = fgets($stream)) !== false) {
            yield array_replace($this->columns[$sheet], json_decode($line, true, 8, JSON_THROW_ON_ERROR));
        }
        if (!feof($stream)) throw new \RuntimeException('Export read failed.');
    }

    private static function csvCell(string $text, string $column = ''): string
    {
        // CSV has no cell types. Guard formula prefixes and Excel's numeric/date coercion.
        $number = $column === 'Product number' || str_starts_with($column, 'Part number / details');
        if (preg_match('/^[\p{Z}\p{C}\s]*[=+@\-＝＋＠－]/u', $text)
            || ($number && preg_match('/^\s*(?:[0-9.]|[a-z]{3,9}[- \/]\d)/i', $text))) return "'" . $text;
        return $text;
    }

    private function csv(): mixed
    {
        $out = self::stream();
        $headings = array_keys($this->columns['Submissions']);
        if (fwrite($out, "\xEF\xBB\xBF") !== 3 || fputcsv($out, array_map(self::csvCell(...), $headings), ',', '"', '', "\r\n") === false) {
            throw new \RuntimeException('CSV header write failed.');
        }
        foreach ($this->read('Submissions') as $row) {
            $cells = [];
            foreach ($row as $key => $value) $cells[] = self::csvCell((string) $value, $key);
            if (fputcsv($out, $cells, ',', '"', '', "\r\n") === false) throw new \RuntimeException('CSV write failed.');
        }
        rewind($out);
        return $out;
    }
}
