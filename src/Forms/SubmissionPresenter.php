<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

use Superworld\Core\Api\ProductApiInterface;

/** Read-only projection of the saved form and product snapshots for administrators. */
final class SubmissionPresenter
{
    private array $definitions = [];

    public function __construct(private ProductApiInterface $catalogue) {}

    public static function label(string $key): string
    {
        $key = preg_replace('/^acf[. _]+/i', '', $key);
        return ucwords(str_replace(['_', '.', '-'], ' ', preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $key)));
    }

    public static function text(mixed $value): string
    {
        if (is_bool($value)) return $value ? __('Yes', 'superworld-core') : __('No', 'superworld-core');
        if (!is_array($value)) return is_scalar($value) ? (string) $value : '';
        $lines = [];
        foreach ($value as $key => $part) {
            $text = self::text($part);
            if ($text !== '') $lines[] = (is_int($key) ? '' : self::label($key) . ': ') . $text;
        }
        return implode("\n", $lines);
    }

    public static function fields(array $row): array
    {
        $fields = (array) ($row['fields'] ?? []);
        if (($row['type'] ?? $row['form_type'] ?? '') === 'anonymous') {
            return array_intersect_key($fields, array_flip(['remarks', 'consent', 'consent_at']));
        }
        foreach (['full_name' => 'fullname', 'name' => 'fullname', 'business_email' => 'email', 'company_name' => 'company'] as $old => $key) {
            if (isset($fields[$old]) && !isset($fields[$key])) {
                $fields[$key] = $fields[$old];
                unset($fields[$old]);
            }
        }
        return $fields;
    }

    public static function groups(array $row): array
    {
        $fields = self::fields($row);
        $groups = [];
        $definitions = FormConfig::fields() + [
            'consent_at' => ['label' => __('Consent recorded (UTC)', 'superworld-core')],
            'event_id' => ['label' => __('Event ID', 'superworld-core')],
            'event_slug' => ['label' => __('Event slug', 'superworld-core')],
            'event_title' => ['label' => __('Event title', 'superworld-core')],
            'event_booth' => ['label' => __('Booth', 'superworld-core')],
            'event_start' => ['label' => __('Event start', 'superworld-core')],
            'event_end' => ['label' => __('Event end', 'superworld-core')],
        ];
        foreach ($definitions + $fields as $key => $_) {
            $text = self::text($fields[$key] ?? null);
            if ($text === '') continue;
            $group = match ($key) {
                'fullname', 'job', 'phone', 'email', 'company', 'industry', 'country', 'website' => __('Customer information', 'superworld-core'),
                'appointment_location', 'preferred_date_1', 'preferred_date_2', 'preferred_time_1', 'preferred_time_2',
                'event_id', 'event_slug', 'event_title', 'event_booth', 'event_start', 'event_end' => __('Appointment preferences', 'superworld-core'),
                'consent', 'consent_at' => __('Consent', 'superworld-core'),
                default => __('Submission details', 'superworld-core'),
            };
            $groups[$group][$definitions[$key]['label'] ?? self::label((string) $key)] = $text;
        }
        return $groups;
    }

    public static function history(array $row): array
    {
        $changes = [];
        foreach ($row['history'] ?? [] as $event) {
            if (!is_array($event)) continue;
            $user = (int) ($event['user_id'] ?? 0);
            $changes[] = [
                $event['at'] ?? $event['changed_at'] ?? $event['created_at'] ?? '',
                self::label($event['from'] ?? ''),
                self::label($event['status'] ?? ''),
                $event['user_name'] ?? ($user ? sprintf(__('User #%d', 'superworld-core'), $user) : __('System', 'superworld-core')),
            ];
        }
        return $changes;
    }

    /** The catalogue supplies headings only. Never copy its ranges or current part values. */
    private function definitions(array $item): array
    {
        $path = $item['path'] ?? '';
        if (!is_string($path) || $path === '') return [];
        if (!isset($this->definitions[$path])) {
            $summary = $this->catalogue->request('summary', ['path' => $path]);
            $this->definitions[$path] = [];
            if (is_array($summary) && ($summary['series']['path'] ?? $path) === $path) {
                $this->definitions[$path] = [
                    'id' => $summary['series']['id'] ?? null,
                    'name' => $summary['series']['name'] ?? '',
                    'fields' => ($summary['specifications'] ?? []) + array_column($summary['specificationSummary'] ?? [], null, 'key'),
                ];
            }
        }
        $series = $this->definitions[$path];
        // Older imports can have a different numeric ID for the same path and series.
        if (isset($series['id'], $item['seriesId']) && (string) $series['id'] !== (string) $item['seriesId']
            && ($series['name'] === '' || $series['name'] !== ($item['series'] ?? ''))) return [];
        return $series['fields'] ?? [];
    }

    private static function heading(string $key, array $field, array $definition): string
    {
        $saved = trim((string) ($field['label'] ?? ''));
        $label = $saved !== '' && !preg_match('/^acf[. _]/i', $saved)
            ? $saved : ($definition['label'] ?? self::label($saved ?: $key));
        $unit = trim((string) ($field['unit'] ?? $definition['unit'] ?? ''));
        // The series summary normalizes DCR ranges to ohms. Part table values are in milliohms.
        if ($key === 'acf.dcr' && !isset($field['unit']) && $unit === 'Ω') $unit = 'mΩ';
        if ($unit !== '' && !str_contains($label, '(' . $unit . ')')) $label .= ' (' . $unit . ')';
        return $label;
    }

    private function specifications(array $item, bool $includeEmpty): array
    {
        $catalogue = $this->definitions($item);
        $values = (array) ($item['values'] ?? []);
        $saved = (array) ($item['specifications'] ?? []) + (array) ($item['dimensions'] ?? []);
        $fields = array_column((array) ($item['fields'] ?? []), null, 'key');
        $specs = [];
        foreach ($fields + $values as $key => $_) {
            $field = $fields[$key] ?? [];
            $alias = $field['label'] ?? $key;
            $value = self::text($values[$key] ?? $saved[$alias] ?? $saved[$key] ?? null);
            unset($saved[$alias], $saved[$key]);
            if ($value === '' && !$includeEmpty) continue;
            $heading = self::heading((string) $key, $field, $catalogue[$key] ?? []);
            if (isset($specs[$heading])) $heading .= ' · ' . self::label((string) $key);
            $specs[$heading] = $value;
        }
        foreach ($saved as $key => $value) {
            if (is_array($value) && isset($value['label'])) {
                $key = $value['key'] ?? $value['label'];
                $heading = self::heading((string) $key, $value, $catalogue[$key] ?? []);
                $value = $value['value'] ?? '';
            } else {
                $heading = self::heading((string) $key, [], $catalogue[$key] ?? []);
            }
            $text = self::text($value);
            if ($text !== '' || $includeEmpty) $specs[$heading] ??= $text;
        }
        if (self::text($item['spq'] ?? '') !== '') $specs['SPQ'] = self::text($item['spq']);
        return $specs;
    }

    /** Shared, unfiltered inquiry rows. Keep specification and snapshot keys distinct from fixed columns. */
    public function productTable(array $items): array
    {
        $columns = [
            'number' => __('Part Number', 'superworld-core'), 'quantity' => __('Quantity', 'superworld-core'),
            'series' => __('Series', 'superworld-core'), 'category' => __('Category', 'superworld-core'),
        ];
        $extra = [];
        $rows = [];
        foreach ($items as $item) {
            $product = $this->product($item, true);
            $row = [
                'number' => $product['number'], 'quantity' => (int) $product['quantity'],
                'series' => $product['series'], 'category' => $product['category'],
            ];
            foreach ($product['specs'] as $label => $value) {
                $columns['spec:' . $label] = (string) $label;
                $row['spec:' . $label] = $value;
            }
            if ($product['name'] !== '') {
                $extra['name'] = __('Product name', 'superworld-core');
                $row['name'] = $product['name'];
            }
            foreach ($product['details'] as $label => $value) {
                $extra['detail:' . $label] = $label;
                $row['detail:' . $label] = $value;
            }
            foreach ($product['metadata'] as $label => $value) {
                $extra['series:' . $label] = sprintf(__('Series · %s', 'superworld-core'), $label);
                $row['series:' . $label] = $value;
            }
            $rows[] = $row;
        }
        return ['columns' => $columns + $extra, 'extra' => $extra, 'rows' => $rows,
            'quantity' => array_sum(array_column($rows, 'quantity'))];
    }

    public function product(array $item, bool $includeEmpty = false): array
    {
        if (is_array($item['snapshot'] ?? null)) $item += $item['snapshot'];
        $category = implode(' › ', array_map(self::text(...), (array) ($item['categoryPath'] ?? [])));
        $metadata = [];
        foreach ($item['metadata'] ?? [] as $key => $field) {
            if (is_array($field)) {
                $key = $field['label'] ?? self::label((string) ($field['key'] ?? $key));
                $field = ($field['type'] ?? '') === 'file'
                    ? wp_basename(self::text($field['value'] ?? ''))
                    : ($field['value'] ?? '');
            }
            $text = self::text($field);
            if ($text === '') continue;
            if (isset($metadata[$key])) {
                if ($metadata[$key] === $text) continue;
                $key .= ' (' . (count($metadata) + 1) . ')';
            }
            $metadata[$key] = $text;
        }
        return [
            'number' => self::text($item['sku'] ?? $item['partNumber'] ?? $item['part_id'] ?? ''),
            'name' => self::text($item['name'] ?? $item['title'] ?? ''),
            'series' => self::text($item['series'] ?? ''),
            'category' => $category ?: self::text($item['category'] ?? $item['categories'] ?? ''),
            'quantity' => self::text($item['quantity'] ?? 1),
            'specs' => $this->specifications($item, $includeEmpty),
            'details' => array_filter([
                'Part ID' => self::text($item['id'] ?? $item['product_id'] ?? $item['part_id'] ?? ''),
                'Description' => self::text($item['description'] ?? ''),
                'Series ID' => self::text($item['seriesId'] ?? ''),
                'Category ID' => self::text($item['categoryId'] ?? ''),
                'Series path' => self::text($item['path'] ?? ''),
                'Catalogue source' => self::label($item['catalogSource'] ?? ''),
                'Product image' => self::text($item['image'] ?? ''),
                'Product PDF' => self::text($item['pdf'] ?? ''),
            ], 'strlen'),
            'metadata' => $metadata,
        ];
    }
}
