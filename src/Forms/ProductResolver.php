<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

use Superworld\Core\Api\AssetUrl;
use Superworld\Core\Api\ProductApiInterface;
use Superworld\Core\Api\RequestValidator;
use Superworld\Core\Sync\ResilientApi;

/** Resolves visitor identities exclusively through the configured read-only catalog. */
final class ProductResolver
{
    private array $responses = [];
    private int $requestBudget = 250;

    public function __construct(private ProductApiInterface $api) {}

    public function categories(): array|\WP_Error
    {
        $read = function () {
            $this->responses = [];
            $this->requestBudget = 250;
            return $this->readCategories();
        };
        return $this->api instanceof ResilientApi ? $this->api->operation($read) : $read();
    }

    private function readCategories(): array|\WP_Error
    {
        $roots = $this->request('spec_roots');
        if (is_wp_error($roots)) {
            return $roots;
        }
        $categories = [];
        foreach ($roots['categories'] as $root) {
            $groups = $this->request('spec_groups', ['root_id' => $root['id']]);
            if (is_wp_error($groups)) {
                return $groups;
            }
            $children = [];
            foreach ($groups['groups'] as $group) {
                $leaves = [];
                foreach ($group['categories'] as $category) {
                    $leaves[] = ['id' => (string) $category['id'], 'name' => $category['name'], 'children' => []];
                }
                if ($leaves !== []) {
                    // Group headings are presentation-only; selectable IDs always come from the backend.
                    $children[] = ['id' => 'group-' . $root['id'] . '-' . count($children), 'name' => $group['group'], 'selectable' => false, 'children' => $leaves];
                }
            }
            $categories[] = ['id' => 'root-' . $root['id'], 'name' => $root['name'], 'selectable' => false, 'children' => $children];
        }
        $categories[] = ['id' => 'other', 'name' => 'Other', 'children' => []];
        return ['categories' => $categories];
    }

    public function validateCategories(array $selections): array|\WP_Error
    {
        if ($selections === []) {
            return [];
        }
        $hierarchy = $this->categories();
        if (is_wp_error($hierarchy)) {
            return $hierarchy;
        }
        $allowed = [];
        $walk = static function (array $nodes) use (&$walk, &$allowed): void {
            foreach ($nodes as $node) {
                if (($node['selectable'] ?? true) === true) {
                    $allowed[$node['id']] = $node['name'];
                }
                $walk($node['children']);
            }
        };
        $walk($hierarchy['categories']);
        $result = [];
        foreach ($selections as $selection) {
            $id = (string) ($selection['id'] ?? '');
            if (!isset($allowed[$id]) || isset($result[$id])) {
                return self::invalid('Select valid, distinct product categories.', 'categories');
            }
            $result[$id] = ['id' => $id, 'name' => $allowed[$id], 'partNumber' => $selection['partNumber'] ?? ''];
        }
        return array_values($result);
    }

    public function resolve(array $identities): array|\WP_Error
    {
        $read = function () use ($identities) {
            $this->responses = [];
            $this->requestBudget = 250;
            return $this->readResolve($identities);
        };
        return $this->api instanceof ResilientApi ? $this->api->operation($read) : $read();
    }

    private function readResolve(array $identities): array|\WP_Error
    {
        if (!array_is_list($identities) || count($identities) > 100) {
            return self::invalid('Select no more than 100 products.', 'items');
        }
        $items = [];
        $snapshotBytes = 0;
        $requested = [];
        foreach ($identities as $identity) {
            if (!is_array($identity) || !isset($identity['id']) || self::positiveInteger($identity['id']) === null) {
                return self::invalid('A valid product ID is required.', 'items');
            }
            $id = self::positiveInteger($identity['id']);
            $quantity = self::positiveInteger($identity['quantity'] ?? 1, 999999);
            $sku = $identity['sku'] ?? '';
            $path = $identity['path'] ?? '';
            $category = $identity['categoryId'] ?? null;
            $categoryIds = $identity['categoryIds'] ?? [];
            if ($quantity === null || !is_string($sku) || strlen($sku) > 4096 || !is_string($path)
                || ($path !== '' && !RequestValidator::isPath($path))
                || ($category !== null && self::positiveInteger($category) === null)
                || !is_array($categoryIds) || !array_is_list($categoryIds) || count($categoryIds) > 100) {
                return self::invalid('The product identity or quantity is invalid.', 'items');
            }
            foreach ($categoryIds as $candidate) {
                if (self::positiveInteger($candidate) === null) {
                    return self::invalid('The product categories are invalid.', 'items');
                }
            }
            $requested[] = ['id' => $id, 'quantity' => $quantity, 'sku' => $sku, 'path' => $path,
                'category' => $category === null ? null : (int) $category, 'categoryIds' => array_map('intval', $categoryIds)];
        }
        if ($requested === []) {
            return [];
        }
        $search = $this->request('search', ['part_ids' => array_values(array_unique(array_column($requested, 'id')))]);
        if (is_wp_error($search)) {
            $data = $search->get_error_data();
            $needsExact = array_filter($requested, static fn (array $item): bool => $item['path'] === '' || $item['sku'] === '');
            if (!is_array($data) || ($data['status'] ?? 0) < 500 || !($this->api instanceof ResilientApi) || $needsExact !== []) {
                return $search;
            }
        }
        $snapshot = is_wp_error($search);
        $partsById = $snapshot ? [] : array_column($search['parts'], null, 'id');
        foreach ($requested as $identity) {
            $id = $identity['id'];
            if ($snapshot) {
                $item = $this->fromPath($id, $identity['sku'], $identity['path']);
            } else {
                $part = $partsById[$id] ?? null;
                $series = $part['series'] ?? null;
                if ($series === null || ($identity['sku'] !== '' && $identity['sku'] !== $part['sku'])
                    || ($identity['path'] !== '' && $identity['path'] !== $series['path'])
                    || ($identity['path'] === '' && !$this->matchesCategory($identity, $series['parentId'] ?? null))) {
                    return self::invalid('This product selection has changed or is unavailable. Select it again from the catalog.', 'items');
                }
                $item = $this->fromPath($id, $part['sku'], $series['path']);
            }
            if (is_wp_error($item)) {
                return $item;
            }
            $item['quantity'] = $identity['quantity'];
            if ($snapshot || ($this->api instanceof ResilientApi && $this->api->usingSnapshot())) {
                $item['catalogSource'] = 'snapshot';
            }
            $size = strlen(Repository::encode($item));
            $snapshotBytes += $size;
            if ($size > 262144 || $snapshotBytes > 2097152) {
                return self::invalid('The selected product information is too large. Please select fewer products.', 'items');
            }
            // IDs are authoritative and globally unique in the Product API.
            if (isset($items[$id]) && $items[$id]['sku'] !== $item['sku']) {
                return self::invalid('The selected product identities conflict.', 'items');
            }
            $items[$id] ??= $item;
        }
        return array_values($items);
    }

    private function matchesCategory(array $identity, ?int $category): bool
    {
        return ($identity['category'] === null || $identity['category'] === $category)
            && ($identity['categoryIds'] === [] || in_array($category, $identity['categoryIds'], true));
    }

    private function fromPath(int $id, string $sku, string $path): array|\WP_Error
    {
        $series = $this->request('series', ['path' => $path]);
        if (is_wp_error($series)) {
            return $series;
        }
        // SKU limits paging for large series; IDs are always verified after retrieval.
        $arguments = ['path' => $path, 'page' => 1, 'per_page' => 100];
        if ($sku !== '' && strlen($sku) <= 200) {
            $arguments['search'] = $sku;
        }
        $pageBudget = 20;
        do {
            $data = $this->request('parts', $arguments);
            if (is_wp_error($data)) {
                return $data;
            }
            foreach ($data['parts'] as $part) {
                if ($part['id'] !== $id || ($sku !== '' && $part['sku'] !== $sku)) {
                    continue;
                }
                $specifications = [];
                $dimensions = [];
                foreach ($data['fields'] as $field) {
                    $value = $part['values'][$field['key']] ?? null;
                    $specifications[$field['label']] = $value;
                    if (preg_match('/dimension|length|width|height|diameter|thickness|weight|\b[DLWH]\b/i', $field['label']) === 1) {
                        $dimensions[$field['label']] = $value;
                    }
                }
                $metadata = array_column($series['metadata'], 'value', 'key');
                $spq = $part['values']['spq'] ?? $part['values']['acf.spq'] ?? null;
                if ($spq === '' || $spq === null) {
                    $spq = ($metadata['series_spq_per_reel'] ?? '') ?: ($metadata['tape_chip_per_reel'] ?? null);
                }
                if ($spq !== '' && $spq !== null) {
                    $specifications = array_filter($specifications, static fn ($key): bool => strcasecmp(trim((string) $key), 'SPQ') !== 0, ARRAY_FILTER_USE_KEY);
                    $specifications['SPQ'] = $spq;
                }
                $image = self::productMedia($part, $series, ['product_image', 'part_product_image', 'series_product_image']);
                $pdf = self::productMedia($part, $series, ['product_spec', 'part_product_spec', 'series_product_spec']);
                $breadcrumb = $series['breadcrumb'];
                $category = count($breadcrumb) >= 2 ? $breadcrumb[count($breadcrumb) - 2] : null;
                return [
                    'id' => $part['id'], 'sku' => $part['sku'], 'name' => $part['name'],
                    'description' => $part['description'] ?? '', 'path' => $path,
                    'seriesId' => $series['resource']['id'], 'series' => $series['resource']['name'],
                    'categoryId' => $category['id'] ?? $series['resource']['parentId'], 'category' => $category['name'] ?? '',
                    'categoryPath' => array_values(array_filter(array_column(array_slice($breadcrumb, 0, -1), 'name'))),
                    'specifications' => $specifications, 'dimensions' => $dimensions, 'values' => $part['values'],
                    'fields' => $data['fields'], 'metadata' => $series['metadata'], 'image' => $image, 'pdf' => $pdf,
                    'spq' => $spq === '' ? null : $spq,
                ];
            }
            $arguments['page']++;
        } while ($arguments['page'] <= $data['pagination']['last_page'] && --$pageBudget > 0);
        return self::invalid('This product could not be resolved. Select it again from the catalog with its part number.', 'items');
    }

    private static function productMedia(array $part, array $series, array $keys): string
    {
        foreach ([$part['media'] ?? [], $series['media'] ?? []] as $media) {
            foreach ($keys as $key) {
                $url = AssetUrl::managed($media[$key] ?? '');
                if ($url !== '') {
                    return $url;
                }
            }
        }
        return '';
    }

    private function request(string $operation, array $arguments = []): array|\WP_Error
    {
        $key = $operation . ':' . Repository::encode($arguments);
        if (!isset($this->responses[$key]) && --$this->requestBudget < 0) {
            return new \WP_Error('superworld_form_catalog_budget', 'Too many product lookups. Please select fewer products and try again.', ['status' => 429]);
        }
        return $this->responses[$key] ??= $this->api->request($operation, $arguments);
    }

    public static function positiveInteger(mixed $value, int $maximum = PHP_INT_MAX): ?int
    {
        if (is_string($value) && preg_match('/\A[1-9][0-9]*\z/D', $value) === 1) {
            $value = filter_var($value, FILTER_VALIDATE_INT);
        }
        return is_int($value) && $value > 0 && $value <= $maximum ? $value : null;
    }

    public static function invalid(string $message, string $field): \WP_Error
    {
        return new \WP_Error('superworld_form_validation', $message, ['status' => 422, 'fields' => [$field => $message]]);
    }
}
