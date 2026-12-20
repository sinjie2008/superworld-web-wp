<?php
declare(strict_types=1);

namespace Superworld\Core\Sync;

use Superworld\Core\Api\ApiError;
use Superworld\Core\Api\ProductApiInterface;
use Superworld\Core\Api\RequestValidator;
use Superworld\Core\Api\ResponseValidator;

/** Read-only evaluation of a complete real-source snapshot, preserving source IDs. */
final class SnapshotApi implements ProductApiInterface
{
    use LocalQueries;

    private array $data;

    public function __construct(array $snapshot, private ?SnapshotStore $store = null)
    {
        $this->data = $snapshot['data'] ?? [];
        $this->id = (int)($snapshot['id'] ?? 0);
        $this->prefix = $store ? \Superworld\Core\Core\Installer::table('') : '';
    }

    public function request(string $operation, array $arguments = []): array|\WP_Error
    {
        $args = RequestValidator::validate($operation, $arguments);
        if (is_wp_error($args)) {
            return $args;
        }
        if ($this->store) {
            try {
                $result = $this->local($operation, $args);
                if (is_wp_error($result)) return $result;
                if (!ResponseValidator::isValid($operation, $result)) return $this->incomplete();
                return Media::localize($this->id, $this->store, $result);
            } catch (\Throwable) {
                return $this->incomplete();
            }
        }
        $data = $this->data[SnapshotStore::key($operation, $args)] ?? null;
        if ($data === null) {
            $data = match ($operation) {
                'resolve', 'category', 'fields' => $this->resource($operation, $args['path']),
                'parts' => $this->parts($args),
                'search' => isset($args['part_ids']) ? null : $this->search($args['q']),
                'spec_products' => isset($args['pagination']) ? null : $this->specProducts($args),
                'spec_facets' => $this->specFacets($args['category_ids']),
                default => null,
            };
        }
        if (is_wp_error($data)) {
            return $data;
        }
        return is_array($data) && ResponseValidator::isValid($operation, $data)
            ? $data : ApiError::make('unavailable', 'This resource is not available in the synchronized product snapshot.', 503);
    }

    private function resource(string $operation, string $path): array|\WP_Error|null
    {
        $node = $this->find($path);
        if ($node === null || ($operation === 'category' && $node['type'] !== 'category')
            || ($operation === 'fields' && $node['type'] !== 'series')) {
            return $this->notFound();
        }
        if ($operation === 'fields') {
            return $this->data[SnapshotStore::key('series', ['path' => $path])]['fields'] ?? null;
        }
        $breadcrumb = [];
        $current = $node;
        do {
            array_unshift($breadcrumb, self::publicNode($current));
            $current = $current['parentId'] === null ? null : ($this->data['nodes'][$current['parentId']] ?? null);
        } while ($current !== null);
        $data = ['resource' => self::publicNode($node), 'breadcrumb' => $breadcrumb];
        if ($operation === 'category') {
            $data['children'] = [];
            foreach ($this->data['nodes'] as $child) {
                if ($child['parentId'] === $node['id']) {
                    $item = self::publicNode($child);
                    if ($child['type'] === 'series') {
                        $item['partCount'] = $child['partCount'];
                    }
                    $data['children'][] = $item;
                }
            }
        }
        return $data;
    }

    private function parts(array $args): array|\WP_Error
    {
        $path = $args['path'];
        $series = $this->data[SnapshotStore::key('series', ['path' => $path])] ?? null;
        if ($series === null) {
            return $this->notFound();
        }
        $fields = array_column($series['fields'], null, 'key');
        foreach (array_keys($args['filter'] ?? []) as $key) {
            if (!isset($fields[$key])) {
                return ApiError::make('invalid_request', 'The product service rejected the catalog request.', 422);
            }
        }
        $sort = $args['sort'] ?? 'sku';
        if (!in_array($sort, ['id', 'sku', 'name'], true) && !isset($fields[$sort])) {
            return ApiError::make('invalid_request', 'The product service rejected the catalog request.', 422);
        }
        $rows = array_values(array_filter($this->data['all_parts:' . $path], static function (array $row) use ($args): bool {
            $search = $args['search'] ?? '';
            if ($search !== '' && stripos((string) json_encode($row, JSON_UNESCAPED_UNICODE), $search) === false) {
                return false;
            }
            foreach ($args['filter'] ?? [] as $key => $wanted) {
                $matched = false;
                foreach (is_array($wanted) ? $wanted : [$wanted] as $value) {
                    if (strcasecmp((string) ($row['values'][$key] ?? null), (string) $value) === 0) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    return false;
                }
            }
            return true;
        }));
        usort($rows, static function (array $a, array $b) use ($args, $sort): int {
            $comparison = strnatcasecmp((string) ($a[$sort] ?? $a['values'][$sort] ?? ''),
                (string) ($b[$sort] ?? $b['values'][$sort] ?? '')) ?: $a['id'] <=> $b['id'];
            return ($args['direction'] ?? 'asc') === 'desc' ? -$comparison : $comparison;
        });
        $total = count($rows);
        $per = $args['per_page'] ?? 25;
        $last = max(1, (int) ceil($total / $per));
        $page = min($args['page'] ?? 1, $last);
        return ['series' => $series['resource'], 'fields' => $series['fields'],
            'parts' => array_slice($rows, ($page - 1) * $per, $per),
            'pagination' => ['page' => $page, 'per_page' => $per, 'total' => $total, 'last_page' => $last]];
    }

    private function search(string $query): array
    {
        $out = ['query' => $query, 'nodes' => [], 'parts' => []];
        if ($query === '') {
            return $out;
        }
        $nodes = array_values($this->data['nodes']);
        usort($nodes, static fn (array $a, array $b): int => ($a['displayOrder'] <=> $b['displayOrder'])
            ?: (strcasecmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']));
        foreach ($nodes as $node) {
            if (stripos($node['name'], $query) !== false) {
                $out['nodes'][] = self::publicNode($node);
            }
            foreach ($this->data['all_parts:' . $node['path']] ?? [] as $part) {
                $pattern = '~' . str_replace(['%', '_'], ['.*', '.'], preg_quote($query, '~')) . '~iu';
                if (preg_match($pattern, $part['sku']) === 1 || preg_match($pattern, $part['name']) === 1
                    || preg_match($pattern, $part['description'] ?? '') === 1) {
                    unset($part['values']);
                    $part['series'] = self::publicNode($node);
                    $out['parts'][] = $part;
                }
            }
        }
        usort($out['parts'], static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']);
        $out['parts'] = array_slice($out['parts'], 0, 100);
        return $out;
    }

    private function specProducts(array $args): array
    {
        $allowed = [];
        foreach ($args['category_ids'] as $id) {
            foreach (($this->data[SnapshotStore::key('spec_facets', ['category_ids' => [$id]])]['facets'] ?? []) as $facet) {
                $allowed[$facet['key']] = true;
            }
        }
        foreach ($args['filters'] as $key => $values) {
            if ($values !== [] && !isset($allowed[$key])) {
                return ['items' => [], 'total' => 0];
            }
        }
        $items = [];
        foreach ($this->data['spec_products'] as $part) {
            if (!in_array($part['categoryId'], $args['category_ids'], true)) {
                continue;
            }
            foreach ($args['filters'] as $key => $values) {
                if ($values === []) {
                    continue;
                }
                $matched = false;
                foreach ($values as $value) {
                    if (array_key_exists($key, $part) && $part[$key] !== null
                        && strcasecmp((string) $part[$key], (string) $value) === 0) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    continue 2;
                }
            }
            $items[] = $part;
            if (count($items) === 500) {
                break;
            }
        }
        return ['items' => $items, 'total' => count($items)];
    }

    private function specFacets(array $ids): array
    {
        $facets = [];
        foreach ($ids as $id) {
            $record = $this->data[SnapshotStore::key('spec_facets', ['category_ids' => [$id]])] ?? ['facets' => []];
            foreach ($record['facets'] as $facet) {
                $facets[$facet['key']] ??= ['key' => $facet['key'], 'label' => $facet['label'], 'values' => []];
                foreach ($facet['values'] as $value) {
                    if ($facet['key'] === 'series' || !in_array($value, $facets[$facet['key']]['values'], true)) {
                        $facets[$facet['key']]['values'][] = $value;
                    }
                }
            }
        }
        foreach ($facets as &$facet) {
            usort($facet['values'], static fn ($a, $b): int => strcasecmp((string) $a, (string) $b));
        }
        unset($facet);
        return ['facets' => array_values($facets)];
    }

    private function find(string $path): ?array
    {
        foreach ($this->data['nodes'] as $node) {
            if ($node['path'] === $path) {
                return $node;
            }
        }
        return null;
    }

    private static function publicNode(array $node): array
    {
        unset($node['partCount'], $node['children']);
        return $node;
    }

    private function notFound(): \WP_Error
    {
        return ApiError::make('not_found', 'The requested catalog resource was not found.', 404);
    }
}
