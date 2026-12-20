<?php
declare(strict_types=1);

namespace Superworld\Core\Sync;

use Superworld\Core\Core\Installer;
use Superworld\Core\Api\ApiError;

/** Indexed reads for SnapshotApi. Older option snapshots retain their original evaluator. */
trait LocalQueries
{
    private int $id;
    private string $prefix;

    private function local(string $op, array $args): array|\WP_Error
    {
        global $wpdb;
        $id = $this->id;
        $t = $this->prefix;
        $path = $args['path'] ?? '';
        $record = SnapshotStore::read($id,$op,$args);
        if ($record !== null) return $record;
        if ($op === 'health') {
            return $wpdb->get_var("SELECT id FROM {$t}snapshots WHERE id=$id AND state IN ('active','previous')")
                ? ['status'=>'ok','database'=>'connected','writeOperations'=>false] : $this->incomplete();
        }
        if ($op === 'search') return $this->lookup($args);
        if ($op === 'spec_products') return $this->specPage($args);
        if ($op === 'spec_facets') {
            foreach ($args['category_ids'] as $cat) {
                $key = ['category_ids'=>[$cat]];
                $this->data[SnapshotStore::key($op,$key)] = SnapshotStore::read($id,$op,$key) ?? ['facets'=>[]];
            }
            return $this->specFacets($args['category_ids']);
        }
        if ($op === 'spec_groups') return ['groups'=>[]];
        $kind = $wpdb->get_var($wpdb->prepare("SELECT kind FROM {$t}nodes WHERE snapshot=%d AND path_hash=%s",$id,hash('sha256',$path)));
        if (!$kind || ($kind !== 'series' && in_array($op,['fields','series','facets','parts','summary'],true))
            || ($kind !== 'category' && in_array($op,['category','category_summaries'],true))) return $this->notFound();
        if ($op === 'category_summaries') return $this->summaries($args);
        $key = ['path'=>$path];
        $detail = SnapshotStore::read($id,$kind,$key);
        if (!$detail) return $this->incomplete();
        if ($op === 'resolve') return array_intersect_key($detail,array_flip(['resource','breadcrumb']));
        if ($op === 'fields') return $detail['fields'];
        if ($op !== 'parts') return $this->incomplete();
        $sid = (int)$detail['resource']['id'];
        $sql = "SELECT payload FROM {$t}products WHERE snapshot=$id AND series_id=$sid ORDER BY position";
        if (empty($args['filter']) && ($args['search'] ?? '') === '' && ($args['sort'] ?? 'sku') === 'sku' && ($args['direction'] ?? 'asc') === 'asc') {
            $per = $args['per_page'] ?? 25;
            $total = $detail['partCount'];
            $last = max(1,(int)ceil($total/$per));
            $page = min($last,$args['page'] ?? 1);
            $rows = $wpdb->get_col($sql . ' LIMIT ' . $per . ' OFFSET ' . (($page-1)*$per));
            return ['series'=>$detail['resource'],'fields'=>$detail['fields'],'parts'=>self::decodeRows($rows),
                'pagination'=>['page'=>$page,'per_page'=>$per,'total'=>$total,'last_page'=>$last]];
        }
        // The API's strnatcasecmp sort and JSON substring search operate on one series.
        $this->data = [SnapshotStore::key('series',$key)=>$detail,'all_parts:'.$path=>self::decodeRows($wpdb->get_col($sql))];
        if (count($this->data['all_parts:'.$path]) !== $detail['partCount']) return $this->incomplete();
        return $this->parts($args);
    }

    private function incomplete(): \WP_Error
    {
        return ApiError::make('unavailable','The local catalogue snapshot is incomplete.',503);
    }

    private static function decodeRows(array $rows): array
    {
        return array_map(static fn($row)=>json_decode($row,true,64,JSON_THROW_ON_ERROR),$rows);
    }

    private function summaries(array $args): array|\WP_Error
    {
        $read = fn($page)=>SnapshotStore::read($this->id,'category_summaries',['path'=>$args['path'],'page'=>$page,'per_page'=>300]);
        $first = $read(1);
        if (!$first) return $this->incomplete();
        $total = $first['pagination']['total'];
        $per = min(300,$args['per_page'] ?? 300);
        $last = max(1,(int)ceil($total/$per));
        $page = min($args['page'] ?? 1,$last);
        $start = ($page-1)*$per;
        $end = min($total,$start+$per);
        $out = [];
        for ($p=intdiv($start,300)+1; ($p-1)*300<$end; ++$p) {
            $data = $p === 1 ? $first : $read($p);
            if (!$data) return $this->incomplete();
            $index = ($p-1)*300;
            foreach ($data['groups'] as $group) {
                $cat = $group['category']['id'];
                foreach ($group['series'] as $series) {
                    if ($index >= $start && $index < $end) {
                        $out[$cat] ??= ['category'=>$group['category'],'columns'=>$group['columns'],'series'=>[]];
                        $out[$cat]['series'][] = $series;
                    }
                    ++$index;
                }
            }
        }
        return ['category'=>$first['category'],'groups'=>array_values($out),
            'pagination'=>['page'=>$page,'per_page'=>$per,'total'=>$total,'last_page'=>$last]];
    }

    private function lookup(array $args): array
    {
        global $wpdb;
        $q = $args['q'] ?? '';
        $id = $this->id;
        $t = $this->prefix;
        $output = ['query'=>$q,'nodes'=>[],'parts'=>[]];
        if (isset($args['part_ids'])) {
            $ids = implode(',',array_map('intval',$args['part_ids']));
            $where = "p.part_id IN ($ids) ORDER BY FIELD(p.part_id,$ids)";
        } elseif ($q !== '') {
            $nodes = $wpdb->get_col($wpdb->prepare("SELECT payload FROM {$t}nodes WHERE snapshot=%d AND LOCATE(%s,name)>0 ORDER BY position",$id,$q));
            $output['nodes'] = array_map(self::publicNode(...),self::decodeRows($nodes));
            usort($output['nodes'],static fn($a,$b)=>($a['displayOrder']<=>$b['displayOrder']) ?: strcasecmp($a['name'],$b['name']) ?: ($a['id']<=>$b['id']));
            $like = "%$q%";
            $where = $wpdb->prepare('(p.sku LIKE %s OR p.name LIKE %s OR p.description LIKE %s) ORDER BY p.name,p.part_id LIMIT 100',$like,$like,$like);
        } else return $output;
        $rows = $wpdb->get_results("SELECT p.payload part,n.payload series FROM {$t}products p JOIN {$t}nodes n
            ON n.snapshot=p.snapshot AND n.node_id=p.series_id WHERE p.snapshot=$id AND $where");
        foreach ($rows as $row) {
            $part = json_decode($row->part,true,64,JSON_THROW_ON_ERROR);
            $output['parts'][] = array_intersect_key($part,array_flip(['id','name','sku','description']))
                + ['series'=>self::publicNode(json_decode($row->series,true,64,JSON_THROW_ON_ERROR))];
        }
        return $output;
    }

    private function specPage(array $args): array
    {
        global $wpdb;
        $id=$this->id;
        $t=$this->prefix;
        $paged=isset($args['pagination']);
        $scope=$args['category_ids'];
        if ($paged) {
            $eligible=[];
            $roots=SnapshotStore::read($id,'spec_roots');
            foreach ($roots['categories'] as $root) {
                if (isset($args['root_id']) && $root['id'] !== $args['root_id']) continue;
                $groups=SnapshotStore::read($id,'spec_groups',['root_id'=>$root['id']]);
                foreach ($groups['groups'] as $group) array_push($eligible,...array_column($group['categories'],'id'));
            }
            $scope=$scope ? array_intersect($scope,$eligible) : $eligible;
        }
        $ids=implode(',',array_map('intval',$scope)) ?: '0';
        $where="p.snapshot=$id AND p.category_id IN ($ids)";
        $from=" FROM {$t}products p JOIN {$t}nodes n ON n.snapshot=p.snapshot AND n.node_id=p.series_id";
        foreach ($args['filters'] as $key=>$values) {
            if (!$values) continue;
            $marks=implode(',',array_fill(0,count($values),'%s'));
            $where .= $key==='series' ? $wpdb->prepare(" AND n.name IN ($marks)",...$values)
                : $wpdb->prepare(" AND EXISTS (SELECT 1 FROM {$t}attributes a WHERE a.snapshot=p.snapshot
                    AND a.part_id=p.part_id AND a.field_key=%s AND a.field_value IN ($marks))",$key,...$values);
        }
        if (!$paged) {
            $items=self::decodeRows($wpdb->get_col("SELECT p.spec $from WHERE $where ORDER BY p.part_id LIMIT 500"));
            return ['items'=>$items,'total'=>count($items)];
        }
        $columns=$wpdb->get_col("SELECT a.field_key $from JOIN {$t}attributes a ON a.snapshot=p.snapshot AND a.part_id=p.part_id
            WHERE $where GROUP BY a.field_key ORDER BY MIN(p.part_id),MIN(a.ordinal),a.field_key");
        $inquiry=[];
        if (!empty($args['inquiry_ids'])) {
            $list=implode(',',array_map('intval',$args['inquiry_ids']));
            foreach ($wpdb->get_results("SELECT p.part_id,p.sku $from WHERE $where AND p.part_id IN ($list) ORDER BY FIELD(p.part_id,$list)") as $row) {
                $inquiry[]=['id'=>(int)$row->part_id,'sku'=>$row->sku];
            }
        }
        if (($args['search'] ?? '') !== '') $where .= $wpdb->prepare(' AND LOCATE(BINARY LOWER(%s),BINARY LOWER(p.searchable))>0',$args['search']);
        $per=$args['pagination']['per_page'];
        $sort=$args['sort_key'] ?? null;
        $select="SELECT p.spec $from WHERE $where ORDER BY p.part_id";
        if ($sort !== null) {
            $value=match ($sort) {
                'sku'=>'p.sku','name'=>'p.name','series'=>'n.name','category','spq'=>"JSON_UNQUOTE(JSON_EXTRACT(p.spec,'$.$sort'))",
                default=>$wpdb->prepare("(SELECT a.field_value FROM {$t}attributes a WHERE a.snapshot=p.snapshot AND a.part_id=p.part_id AND a.field_key=%s)",$sort),
            };
            // Sort only ID/value pairs. Full JSON rows are fetched for one page.
            $matches=$wpdb->get_results("SELECT p.part_id,$value sort_value $from WHERE $where");
            $collator=class_exists(\Collator::class) ? new \Collator('en') : null;
            $collator?->setStrength(\Collator::PRIMARY);
            $collator?->setAttribute(\Collator::NUMERIC_COLLATION,\Collator::ON);
            $sign=($args['sort_direction'] ?? 'asc')==='asc' ? 1 : -1;
            usort($matches,static function ($a,$b) use ($collator,$sign) {
                $x=(string)$a->sort_value;
                $y=(string)$b->sort_value;
                $cmp=$collator?->compare($x,$y) ?? strnatcasecmp($x,$y);
                return $sign*$cmp ?: $a->part_id<=>$b->part_id;
            });
            $total=count($matches);
        } else $total=(int)$wpdb->get_var("SELECT COUNT(*) $from WHERE $where");
        $page=min($args['pagination']['page'],max(1,(int)ceil($total/$per)));
        $offset=($page-1)*$per;
        if ($sort!==null) {
            $list=implode(',',array_column(array_slice($matches,$offset,$per),'part_id')) ?: '0';
            $select="SELECT spec FROM {$t}products WHERE snapshot=$id AND part_id IN ($list) ORDER BY FIELD(part_id,$list)";
        } else $select.=" LIMIT $per OFFSET $offset";
        $items=self::decodeRows($wpdb->get_col($select));
        return ['items'=>$items,'total'=>$total,'pagination'=>['page'=>$page,'per_page'=>$per],
            'column_keys'=>$columns,'inquiry_items'=>$inquiry];
    }
}
