<?php
declare(strict_types=1);

namespace Superworld\Core\Api;

use Superworld\Core\Sync\{Connection,Media,SyncService};

final class Contract
{
    public static function matches(string $op, array $args, array $data): bool
    {
        if (isset($args['path']) && $op !== 'fields') {
            $node = $data['resource'] ?? $data['series'] ?? $data['category'] ?? [];
            if (($node['path'] ?? null) !== $args['path']) return false;
        }
        if ($op === 'category' && (!is_array($data['content'] ?? null) || !is_array($data['media'] ?? null))) return false;
        if ($op === 'series' && (!is_array($data['media'] ?? null) || !is_array($data['mediaDetails'] ?? null))) return false;
        if ($op === 'spec_products' && isset($args['pagination']) !== isset($data['pagination'])) return false;
        if (isset($data['pagination'])) {
            $limit = $op === 'category_summaries' ? 300 : 100;
            $paging = $args['pagination'] ?? $args;
            $per = min($limit, $paging['per_page'] ?? ($op === 'category_summaries' ? 300 : 25));
            $total = $data['total'] ?? $data['pagination']['total'];
            if ($data['pagination']['per_page'] !== $per
                || $data['pagination']['page'] !== min($paging['page'] ?? 1, max(1, (int)ceil($total / $per)))) return false;
        }
        if ($op === 'search') {
            if ($data['query'] !== ($args['q'] ?? '')) return false;
            if (isset($args['part_ids']) && array_diff(array_column($data['parts'], 'id'), $args['part_ids'])) return false;
        }
        try {
            Media::references($data);
        } catch (\RuntimeException) {
            return false;
        }
        return true;
    }

    private static function batch(ProductApiClient $client, array $requests): array
    {
        $rows = [];
        foreach ($client->requestBatch($requests) as $key => $value) {
            $op = $requests[$key][0];
            if (is_wp_error($value)) throw new \RuntimeException("$op — " . $value->get_error_message());
            $rows[$op] = $value;
        }
        return $rows;
    }

    public static function validate(Connection $connection, bool $forSync = false): array
    {
        $start = microtime(true);
        $client = $connection->client();
        $r = self::batch($client, [['health',[]],['index',[]],['tree',[]],['landing',[]],['spec_roots',[]]]);
        $required = ['/api/','/api/health','/api/tree','/api/resolve/{path}','/api/categories/{path}',
            '/api/series/{path}','/api/series/{path}/fields','/api/series/{path}/parts','/api/series/{path}/facets',
            '/api/search?q={keyword}','/api/series/{path}/summary','/api/categories/{path}/summaries','/api/catalog/landing'];
        if ($r['index']['tree'] !== $r['tree'] || array_diff($required,$r['index']['endpoints'])) {
            throw new \RuntimeException('index — incompatible API inventory or tree.');
        }
        $nodes = SyncService::flatten($r['tree']);
        $series = array_filter($nodes, static fn($n) => $n['type'] === 'series');
        $sample = array_values(array_filter($series, static fn($n) => $n['partCount'] > 0))[0] ?? null;
        if (!$sample || !isset($nodes[$sample['parentId']])) throw new \RuntimeException('tree — missing representative products.');
        $cat = $nodes[$sample['parentId']];
        $root = $cat;
        while ($root['parentId'] !== null) $root = $nodes[$root['parentId']];
        $path = ['path'=>$sample['path']];
        $category = ['path'=>$cat['path']];
        $r += self::batch($client, [['series',$path],['resolve',$path],['fields',$path],['summary',$path],
            ['parts',$path+['per_page'=>2]],['facets',$path],['category',$category],['category_summaries',$category+['per_page'=>2]]]);
        $part = $r['parts']['parts'][0] ?? null;
        if (!$part || $r['parts']['pagination']['total'] !== $sample['partCount'] || $r['series']['fields'] !== $r['fields']
            || $r['series']['resource'] !== $r['resolve']['resource'] || $r['series']['partCount'] !== $sample['partCount']
            || $r['parts']['series']['id'] !== $sample['id'] || $r['facets']['totalParts'] !== $sample['partCount']
            || $r['summary']['series']['id'] !== $sample['id'] || !in_array($sample['id'],array_column($r['category']['children'],'id'),true)) {
            throw new \RuntimeException('series/parts — inconsistent counts, fields or product relationship.');
        }
        $scope = ['category_ids'=>[$cat['id']]];
        $r += self::batch($client, [['search',['part_ids'=>[$part['id']]]],['spec_groups',['root_id'=>$root['id']]],
            ['spec_facets',$scope],['spec_products',$scope+['filters'=>['series'=>[$sample['name']]],'pagination'=>['page'=>1,'per_page'=>2]]]]);
        if (($r['search']['parts'][0]['sku'] ?? null) !== $part['sku'] || ($r['search']['parts'][0]['series']['id'] ?? null) !== $sample['id']
            || !in_array($root['id'], array_column($r['spec_roots']['categories'],'id'), true)
            || !in_array($cat['id'],array_column(array_merge(...array_column($r['spec_groups']['groups'],'categories')),'id'),true)
            || ($r['spec_products']['items'][0]['categoryId'] ?? null) !== $cat['id']) {
            throw new \RuntimeException('search/spec_products — inconsistent category or product relationship.');
        }
        $references = Media::references($r);
        $samples = [];
        foreach ($references as $alias => $mime) $samples[$mime === 'application/pdf' ? 'pdf' : 'image'] ??= $alias;
        if (!$samples) throw new \RuntimeException('media — no representative public file to validate.');
        // A full sync verifies these same aliases in its durable media phase. A standalone
        // connection check or recovery probe must still validate the files immediately.
        if (!$forSync) Media::download($connection, array_intersect_key($references,array_flip($samples)));
        $report = ['checked'=>time(),'ms'=>(int)round((microtime(true)-$start)*1000),
            'version'=>is_string($r['index']['version'] ?? null) ? $r['index']['version'] : null,
            'tree'=>hash('sha256',wp_json_encode($r['tree'])),
            'counts'=>['categories'=>count($nodes)-count($series),'series'=>count($series),'products'=>array_sum(array_column($series,'partCount'))]];
        if ($forSync) $report['samples'] = array_values($samples);
        return $report;
    }
}
