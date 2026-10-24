<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

use Superworld\Core\Api\AssetUrl;
use Superworld\Core\Api\ProductApiInterface;
use Superworld\Core\Api\RequestValidator;

/** Resolves visitor identities exclusively through the configured read-only catalog. */
final class ProductResolver
{
    private array $responses = [];
    private int $requestBudget = 250;

    public function __construct(private ProductApiInterface $api) {}

    public function categories(): array|\WP_Error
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
        if (!array_is_list($identities) || count($identities) > 100) {
            return self::invalid('Select no more than 100 products.', 'items');
        }
        $items = [];
        $snapshotBytes = 0;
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
            if ($path !== '') {
                $item = $this->fromPath($id, $sku, $path);
            } elseif ($category !== null) {
                $item = $this->fromCategory($id, $sku, (int) $category);
            } elseif ($categoryIds !== []) {
                $data = $this->request('spec_products', ['category_ids' => array_values(array_unique(array_map('intval', $categoryIds))), 'filters' => []]);
                if (is_wp_error($data)) {
                    return $data;
                }
                $matches = array_values(array_filter($data['items'], static fn(array $product): bool => $product['id'] === $id && ($sku === '' || $product['sku'] === $sku)));
                if (count($matches) !== 1) {
                    return self::invalid('This product is unavailable in the selected categories.', 'items');
                }
                $item = $this->fromCategory($id, $sku, (int) $matches[0]['categoryId']);
            } elseif ($sku !== '') {
                $search = $this->request('search', ['q' => $sku]);
                if (is_wp_error($search)) {
                    return $search;
                }
                $matches = array_values(array_filter($search['parts'], static fn(array $part): bool => $part['id'] === $id && $part['sku'] === $sku));
                if (count($matches) !== 1) {
                    return self::invalid('This product is unavailable. Select it again from the catalog.', 'items');
                }
                $item = $this->fromPath($id, $sku, $matches[0]['series']['path']);
            } else {
                return self::invalid('Select this product again from its catalog category.', 'items');
            }
            if (is_wp_error($item)) {
                return $item;
            }
            $item['quantity'] = $quantity;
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

    private function fromCategory(int $id, string $sku, int $categoryId): array|\WP_Error
    {
        $data = $this->request('spec_products', ['category_ids' => [$categoryId], 'filters' => []]);
        if (is_wp_error($data)) {
            return $data;
        }
        foreach ($data['items'] as $product) {
            if ($product['id'] === $id && ($sku === '' || $sku === $product['sku'])) {
                $snapshot = $this->specSnapshot($product);
                // The tree supplies the canonical path and lets us retain complete field labels/metadata.
                $tree = $this->request('tree');
                if (is_wp_error($tree)) {
                    return $tree;
                }
                $series = self::findNode($tree, (int) $product['seriesId']);
                if ($series !== null && $series['type'] === 'series') {
                    $full = $this->fromPath($id, $product['sku'], $series['path']);
                    if (is_wp_error($full)) {
                        return $full;
                    }
                    $snapshot = array_replace($snapshot, $full);
                    $snapshot['categoryId'] = $product['categoryId'];
                    $snapshot['category'] = $product['category'];
                    $snapshot['image'] = AssetUrl::resolve($product['seriesImage']);
                    $snapshot['pdf'] = AssetUrl::resolve($product['pdfDownload']);
                }
                return $snapshot;
            }
        }
        return self::invalid('This product is unavailable in the selected category.', 'items');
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
                $image = '';
                $pdf = '';
                foreach ($series['metadata'] as $metadata) {
                    if ($metadata['type'] === 'file') {
                        if (preg_match('/image|photo|picture/i', $metadata['key'] . ' ' . $metadata['label']) === 1) {
                            $image = AssetUrl::resolve($metadata['value']);
                        } elseif (preg_match('/pdf|data.?sheet|download/i', $metadata['key'] . ' ' . $metadata['label']) === 1) {
                            $pdf = AssetUrl::resolve($metadata['value']);
                        }
                    }
                }
                $breadcrumb = $series['breadcrumb'];
                $category = count($breadcrumb) >= 2 ? $breadcrumb[count($breadcrumb) - 2] : null;
                return [
                    'id' => $part['id'], 'sku' => $part['sku'], 'name' => $part['name'],
                    'description' => $part['description'] ?? '', 'path' => $path,
                    'seriesId' => $series['resource']['id'], 'series' => $series['resource']['name'],
                    'categoryId' => $category['id'] ?? $series['resource']['parentId'], 'category' => $category['name'] ?? '',
                    'specifications' => $specifications, 'dimensions' => $dimensions, 'values' => $part['values'],
                    'fields' => $data['fields'], 'metadata' => $series['metadata'], 'image' => $image, 'pdf' => $pdf,
                ];
            }
            $arguments['page']++;
        } while ($arguments['page'] <= $data['pagination']['last_page'] && --$pageBudget > 0);
        return self::invalid('This product could not be resolved. Select it again from the catalog with its part number.', 'items');
    }

    private function specSnapshot(array $product): array
    {
        $specifications = $product;
        foreach (['id', 'sku', 'name', 'series', 'seriesId', 'category', 'categoryId', 'seriesImage', 'pdfDownload'] as $key) {
            unset($specifications[$key]);
        }
        return [
            'id' => $product['id'], 'sku' => $product['sku'], 'name' => $product['name'], 'description' => $product['description'] ?? '',
            'path' => '', 'categoryId' => $product['categoryId'], 'category' => $product['category'],
            'seriesId' => $product['seriesId'], 'series' => $product['series'], 'specifications' => $specifications,
            'dimensions' => [], 'image' => AssetUrl::resolve($product['seriesImage']), 'pdf' => AssetUrl::resolve($product['pdfDownload']),
        ];
    }

    private static function findNode(array $nodes, int $id): ?array
    {
        foreach ($nodes as $node) {
            if ($node['id'] === $id) {
                return $node;
            }
            $found = self::findNode($node['children'] ?? [], $id);
            if ($found !== null) {
                return $found;
            }
        }
        return null;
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
