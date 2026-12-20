<?php
declare(strict_types=1);

namespace Superworld\Core\Sync;

use Superworld\Core\Api\CacheService;
use Superworld\Core\Core\Installer;
use Superworld\Core\Sync\SnapshotStore as DB;

/** Each administrator call advances one durable transaction. No scheduler or front-end writes. */
final class SyncService
{
    private SnapshotStore $store;
    private string $t;

    public function __construct(private Connection $connection)
    {
        $this->store = $connection->store();
        $this->t = Installer::table('');
    }

    public static function flatten(array $tree): array
    {
        $nodes = [];
        $walk = static function (array $rows) use (&$walk,&$nodes): void {
            foreach ($rows as $node) {
                if (isset($nodes[$node['id']]) || ($node['type'] === 'series' && $node['children'])) {
                    throw new \RuntimeException('tree — duplicate IDs or children below a series.');
                }
                $children = $node['children'];
                unset($node['children']);
                $nodes[$node['id']] = $node;
                $walk($children);
            }
        };
        $walk($tree);
        return $nodes;
    }

    private function tasks(int $id, array $tasks): void
    {
        global $wpdb;
        foreach (array_chunk($tasks,150) as $chunk) {
            $rows = [];
            foreach ($chunk as [$phase,$op,$args]) {
                $rows[] = $wpdb->prepare('(%d,%d,%s,%s)', $id,$phase,$op,DB::json($args));
            }
            DB::execute("INSERT INTO {$this->t}queue (snapshot,phase,operation,args) VALUES ".implode(',',$rows));
        }
    }

    private static function record(int $id, string $op, array $args, array $data, int $node = 0): void
    {
        DB::insert('records',['snapshot'=>$id,'record_key'=>DB::key($op,$args),'operation'=>$op,
            'node_id'=>$node,'payload'=>DB::json($data)]);
    }

    public function start(): array
    {
        return $this->store->locked(function () {
            if ($running = $this->store->run()) {
                if ($running['source'] !== $this->store->source()) throw new \RuntimeException('Resume or cancel the current sync first.');
                DB::execute("UPDATE {$this->t}queue SET done=0 WHERE snapshot=%d AND phase=5 AND operation='media' AND done=1",$running['id']);
                return $this->progress();
            }
            if (!Installer::check()['ok'] || !Installer::ready()) throw new \RuntimeException('Repair storage before synchronization.');
            $report = $this->connection->validate(true);
            $tree = $this->connection->client()->request('tree');
            if (is_wp_error($tree) || hash('sha256',wp_json_encode($tree)) !== $report['tree']) {
                throw new \RuntimeException('tree — source changed after validation.');
            }
            DB::transaction(function () use ($tree,$report) {
                global $wpdb;
                $id = DB::insert('snapshots',['source'=>$this->store->source(),'environment'=>$this->store->environment,
                    'state'=>'running','format_version'=>DB::FORMAT,'started'=>time(),'counts'=>DB::json($report['counts'])]);
                self::record($id,'tree',[],$tree);
                $tasks = [[1,'index',[]],[1,'landing',[]],[1,'spec_roots',[]]];
                $nodes = self::flatten($tree);
                $values = [];
                $position = 0;
                foreach ($nodes as $node) {
                    $root = $node;
                    while ($root['parentId'] !== null) $root = $nodes[$root['parentId']];
                    $values[] = $wpdb->prepare('(%d,%d,%d,%d,%s,%s,%s,%d,%d,%s)', $id, $node['id'], $node['parentId'] ?? 0,
                        $root['id'],$node['type'],$node['name'],hash('sha256',$node['path']),++$position,
                        $node['partCount'] ?? 0,DB::json($node));
                    $args = ['path'=>$node['path']];
                    if ($node['type'] === 'series') {
                        foreach (['series','summary','facets'] as $op) $tasks[] = [2,$op,$args];
                        $tasks[] = [3,'parts',$args+['page'=>1,'per_page'=>100]];
                    } else {
                        $tasks[] = [1,'category',$args];
                        $tasks[] = [1,'category_summaries',$args+['page'=>1,'per_page'=>300]];
                        $tasks[] = [1,'spec_facets',['category_ids'=>[$node['id']]]];
                        if (!$node['parentId']) $tasks[] = [1,'spec_groups',['root_id'=>$node['id']]];
                    }
                }
                foreach (array_chunk($values,150) as $rows) {
                    DB::execute("INSERT INTO {$this->t}nodes (snapshot,node_id,parent_id,root_id,kind,name,path_hash,position,expected,payload) VALUES ".implode(',',$rows));
                }
                $tasks[] = [4,'spec_products',['category_ids'=>[],'filters'=>[],'pagination'=>['page'=>1,'per_page'=>100]]];
                $tasks[] = [5,'media',['report'=>$report]];
                $this->tasks($id,$tasks);
                $this->store->log('sync','started','Full data sync with content-addressed media.', $id);
            });
            return $this->progress();
        });
    }

    public function progress(): array
    {
        global $wpdb;
        $run = $this->store->run();
        if (!$run) return ['state'=>'idle','run_id'=>0,'completed'=>0,'total'=>0,'stage'=>'Idle'];
        $id = (int)$run['id'];
        $q = $wpdb->get_row("SELECT SUM(phase<5) total,SUM(phase<5 AND done=1) completed,
            MIN(IF(done=0,phase,NULL)) phase,MAX(phase=5 AND done=1) paused FROM {$this->t}queue WHERE snapshot=$id");
        $m = $wpdb->get_row("SELECT COUNT(*) total,SUM(verified) completed FROM {$this->t}media WHERE snapshot=$id");
        $retired = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$this->t}snapshots WHERE source=%s AND state IN ('retired','cancelled','failed') LIMIT 1",$run['source']));
        $stage = [1=>'Categories',2=>'Series',3=>'Products',4=>'Specifications'][(int)$q->phase]
            ?? ($m->completed < $m->total ? 'Images and PDFs' : 'Verifying snapshot');
        if ($q->paused) $stage = 'Media pending. Resume Sync to retry failed files';
        if ($retired) $stage = 'Cleaning up snapshot #' . (int)$retired;
        return ['state'=>'running','run_id'=>$id,'environment'=>$run['environment'],'stage'=>$stage,
            'completed'=>(int)$q->completed+(int)$m->completed,'total'=>(int)$q->total+(int)$m->total+1];
    }

    public function step(int $id, bool $cancel = false): array
    {
        return $this->store->locked(function () use ($id,$cancel) {
            global $wpdb;
            $run = $this->store->run();
            if (!$run || (int)$run['id'] !== $id || $run['source'] !== $this->store->source()) {
                throw new \RuntimeException('This sync is no longer current. Reload the page.',409);
            }
            if ($cancel) return $this->stop($run,'cancelled','Cancelled by administrator.');
            try {
                if ($this->cleanup()) return $this->progress();
                $q = $this->t.'queue';
                $phase = $wpdb->get_var("SELECT MIN(phase) FROM $q WHERE snapshot=$id AND done=0");
                if ($wpdb->last_error) throw new \RuntimeException('Sync queue read failed.');
                if (!$phase || (int)$phase === 5) return $this->media($run);
                $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $q WHERE snapshot=%d AND done=0 AND phase=%d ORDER BY id LIMIT 8",$id,$phase));
                $requests = array_map(static fn($row)=>[$row->operation,json_decode($row->args,true,64,JSON_THROW_ON_ERROR)],$rows);
                $results = $this->connection->client()->requestBatch($requests);
                DB::transaction(function () use ($rows,$requests,$results,$id,$q) {
                    $nodes = self::flatten(DB::read($id,'tree'));
                    foreach ($rows as $key=>$row) {
                        [$op,$args] = $requests[$key];
                        $data = $results[$key] ?? null;
                        if (!is_array($data)) {
                            $message = is_wp_error($data) ? $data->get_error_message() : 'No response.';
                            throw new \RuntimeException($op . ' ' . ($args['path'] ?? '') . ' — ' . $message);
                        }
                        $this->ingest($id,$op,$args,$data,$nodes);
                        if (DB::execute("UPDATE $q SET done=1 WHERE id=%d AND done=0",$row->id) !== 1) throw new \RuntimeException('Queue conflict.');
                    }
                });
                return $this->progress();
            } catch (\Throwable $e) {
                $this->stop($run,'failed',$e instanceof \RuntimeException ? $e->getMessage() : 'Unexpected batch failure.');
                throw $e;
            }
        });
    }

    /** A pass skips exhausted aliases without verifying them. Only Resume starts a new pass. */
    private function media(array $run): array
    {
        global $wpdb;
        $id = (int)$run['id'];
        $q = $this->t.'queue';
        $row = $wpdb->get_row("SELECT id,args,done FROM $q WHERE snapshot=$id AND phase=5 AND operation='media'");
        if ($wpdb->last_error) throw new \RuntimeException('Media checkpoint read failed.');
        if (!$row) {
            // Jobs started on 0.5.0 already passed the standalone media probes.
            $this->tasks($id,[[5,'media',[]]]);
            return $this->progress();
        }
        $state = json_decode($row->args,true,64,JSON_THROW_ON_ERROR);
        $paused = (bool)$row->done;
        if (!$paused) {
            $after = $state['after'] ?? '';
            if (!isset($state['total'])) {
                $total = $wpdb->get_var("SELECT COUNT(*) FROM {$this->t}media WHERE snapshot=$id");
                if (!$total) throw new \RuntimeException('Missing media registry.');
                $state['total'] = (int)$total;
            }
            if (!Media::step($this->connection,$id,$after)) {
                $counts = $wpdb->get_row("SELECT COUNT(*) total,SUM(verified=1) verified FROM {$this->t}media WHERE snapshot=$id");
                if (!$counts || (int)$counts->total !== $state['total']) throw new \RuntimeException('Media registry changed.');
                if ((int)$counts->verified === $state['total']) {
                    return $this->finish($run,$state['report'] ?? null);
                }
                $paused = true;
                $after = '';
            }
            $state['after'] = $after;
            $args = DB::json($state);
            if ($paused || $args !== $row->args) {
                DB::execute("UPDATE $q SET args=%s,done=%d WHERE id=%d AND snapshot=%d",$args,(int)$paused,$row->id,$id);
            }
        }
        $progress = $this->progress();
        if ($paused) {
            $progress['state'] = 'paused';
            $progress['message'] = 'Media pending. Check Error Logs, then use Resume Sync to retry only the failed files.';
        }
        return $progress;
    }

    private function ingest(int $id,string $op,array $args,array $data,array $nodes): void
    {
        global $wpdb;
        $resource = $data['resource'] ?? $data['series'] ?? $data['category'] ?? null;
        $nodeId = (int)($resource['id'] ?? 0);
        $node = $nodes[$nodeId] ?? null;
        if ($resource) {
            $public = $node ?? [];
            unset($public['partCount']);
            if (array_intersect_key($resource,$public) != $public || !$node
                || ($node['type']==='series' && ($data['partCount'] ?? $data['totalParts'] ?? $data['pagination']['total'] ?? -1) !== $node['partCount'])) {
                throw new \RuntimeException("$op — inconsistent resource or product count at node $nodeId.");
            }
        }
        if ($op==='index' && $data['tree'] !== DB::read($id,'tree')) throw new \RuntimeException('index — inconsistent tree.');
        if ($op==='category') {
            $expected = array_filter($nodes,static fn($n)=>$n['parentId']===$nodeId);
            if (array_values($expected) != $data['children']) throw new \RuntimeException("category — inconsistent children at $nodeId.");
        }
        if ($op==='spec_roots') {
            $roots = array_filter($nodes,static fn($n)=>!$n['parentId']);
            if (array_column($data['categories'],'name','id') != array_column($roots,'name','id')) throw new \RuntimeException('spec_roots — incomplete roots.');
        }
        if ($op==='spec_groups') {
            foreach ($data['groups'] as $group) foreach ($group['categories'] as $child) {
                $n = $nodes[$child['id']] ?? null;
                if (!$n || $n['name'] !== $child['name'] || $n['type'] !== 'category') throw new \RuntimeException('spec_groups — category mismatch.');
                while ($n['parentId']) $n=$nodes[$n['parentId']];
                if ($n['id'] !== $args['root_id']) throw new \RuntimeException('spec_groups — unexpected root.');
            }
        }
        if ($op==='category_summaries') {
            $prefix = $args['path'].'/';
            $expected = array_filter($nodes,static fn($n)=>$n['type']==='series' && str_starts_with($n['path'],$prefix));
            $pager = $data['pagination'];
            $ids = [];
            foreach ($data['groups'] as $group) foreach ($group['series'] as $row) {
                $sid=$row['series']['id'];
                if (!isset($expected[$sid]) || $expected[$sid]['parentId'] !== $group['category']['id']
                    || $expected[$sid]['partCount'] !== $row['partCount'] || $expected[$sid]['path'] !== $row['series']['path']) {
                    throw new \RuntimeException("category_summaries — invalid relationship at $sid.");
                }
                $ids[]=$sid;
            }
            if ($pager['total'] !== count($expected) || array_slice(array_keys($expected),($pager['page']-1)*300,300) !== $ids) {
                throw new \RuntimeException("category_summaries — incomplete series at $nodeId.");
            }
        }
        if ($op==='facets') {
            $series = DB::read($id,'series',['path'=>$args['path']]);
            if (array_column($data['facets'],'key') !== array_column($series['fields'] ?? [],'key')) {
                throw new \RuntimeException("facets � field mismatch at $nodeId.");
            }
        }
        if ($op==='parts') {
            $series=DB::read($id,'series',['path'=>$args['path']]);
            if ($series['fields'] !== $data['fields']) throw new \RuntimeException("parts — inconsistent fields at $nodeId.");
            foreach ($data['parts'] as $i=>$part) {
                DB::insert('products',['snapshot'=>$id,'part_id'=>$part['id'],'series_id'=>$nodeId,'category_id'=>$node['parentId'],
                    'sku'=>$part['sku'],'name'=>$part['name'],'description'=>$part['description'] ?? '',
                    'position'=>($args['page']-1)*100+$i,'payload'=>DB::json($part)]);
            }
        }
        if ($op==='spec_products') {
            if ($data['total'] !== array_sum(array_column($nodes,'partCount'))) throw new \RuntimeException('spec_products — incomplete scope.');
            $attributes=[];
            $ids = implode(',', array_map('intval', array_column($data['items'], 'id'))) ?: '0';
            $products = $wpdb->get_results("SELECT part_id,payload FROM {$this->t}products WHERE snapshot=$id AND part_id IN ($ids)", OBJECT_K);
            foreach ($data['items'] as $item) {
                $product = $products[$item['id']] ?? null;
                if (!$product) throw new \RuntimeException('spec_products � missing product.');
                $values = json_decode($product->payload,true,64,JSON_THROW_ON_ERROR)['values'];
                foreach ($values as $key=>$value) {
                    if ((string)$value !== (string)($item[$key] ?? '')) {
                        throw new \RuntimeException('spec_products � attribute mismatch for part ' . $item['id']);
                    }
                }
                $series=$nodes[$item['seriesId']] ?? null;
                if (!$series || $series['parentId'] !== $item['categoryId'] || $series['name'] !== $item['series']
                    || $nodes[$item['categoryId']]['name'] !== $item['category']) throw new \RuntimeException('spec_products — invalid hierarchy.');
                $search = array_diff_key($item,array_flip(['id','categoryId','seriesId','seriesImage','seriesUrl','pdfDownload','acf.spq']));
                $n = DB::execute("UPDATE {$this->t}products SET spec=%s,searchable=%s WHERE snapshot=%d AND part_id=%d AND series_id=%d
                    AND BINARY sku=BINARY %s AND BINARY name=BINARY %s AND spec IS NULL",
                    DB::json($item),implode("\n",$search),$id,$item['id'],$item['seriesId'],$item['sku'],$item['name']);
                if ($n !== 1) throw new \RuntimeException('spec_products — duplicate or unmatched part ' . $item['id']);
                foreach ($data['column_keys'] as $ordinal=>$key) {
                    if (!array_key_exists($key,$item)) continue;
                    $attributes[]=$wpdb->prepare('(%d,%d,%s,%s,%d)',$id,$item['id'],$key,$item[$key],$ordinal);
                }
            }
            foreach (array_chunk($attributes,250) as $values) {
                DB::execute("INSERT INTO {$this->t}attributes (snapshot,part_id,field_key,field_value,ordinal) VALUES ".implode(',',$values));
            }
        }
        if (isset($data['pagination'])) {
            $p=$data['pagination'];
            $last=$p['last_page'] ?? (int)ceil($data['total']/100);
            if ($p['page'] < $last) {
                $next=$args;
                if ($op==='spec_products') ++$next['pagination']['page'];
                else ++$next['page'];
                $this->tasks($id,[[['category_summaries'=>1,'parts'=>3,'spec_products'=>4][$op],$op,$next]]);
            }
        }
        Media::register($id,$data,match($op) {
            'landing'=>'banners','category'=>'categories','parts'=>'products',default=>'series'
        });
        if (!in_array($op,['parts','spec_products'],true)) self::record($id,$op,$args,$data,$nodeId);
    }

    private function finish(array $run, ?array $report): array
    {
        global $wpdb;
        $id=(int)$run['id'];
        $t=$this->t;
        $counts=DB::counts($id);
        $tree=$this->connection->client()->request('tree');
        $expected=json_decode($run['counts'],true);
        foreach ($report['samples'] ?? [] as $alias) {
            if (!$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t}media WHERE snapshot=%d AND alias_hash=%s AND verified=1",
                $id,hash('sha256',$alias)))) throw new \RuntimeException('Missing validation sample in media registry.');
        }
        $invalid=$wpdb->get_var("SELECT COUNT(*) FROM {$t}nodes n WHERE snapshot=$id AND kind='series' AND
            (expected<>(SELECT COUNT(*) FROM {$t}products p WHERE p.snapshot=n.snapshot AND p.series_id=n.node_id)
            OR 3<>(SELECT COUNT(*) FROM {$t}records r WHERE r.snapshot=n.snapshot AND r.node_id=n.node_id AND operation IN ('series','facets','summary')))");
        if ($invalid === null || (int)$invalid || array_intersect_key($counts,$expected) !== $expected
            || is_wp_error($tree) || $tree !== DB::read($id,'tree') || !Installer::check()['ok'] || !Media::verify($id,$this->store)) {
            throw new \RuntimeException('Snapshot verification failed. Check counts, source stability, database and files.');
        }
        $active=$this->store->snapshot();
        $deleted=$active ? (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t}products old LEFT JOIN {$t}products fresh
            ON fresh.part_id=old.part_id AND fresh.snapshot=%d WHERE old.snapshot=%d AND fresh.part_id IS NULL",$id,$active['id'])) : 0;
        $revision=hash('sha256', DB::json($tree).DB::json($counts).$id);
        $progress=$this->progress();
        DB::transaction(function () use ($id,$t,$run,$counts,$revision,$deleted) {
            DB::execute("UPDATE {$t}snapshots SET state='retired' WHERE source=%s AND state='previous'", $run['source']);
            DB::execute("UPDATE {$t}snapshots SET state='previous' WHERE source=%s AND state='active'", $run['source']);
            if (DB::execute("UPDATE {$t}snapshots SET state='active',finished=%d,revision=%s,counts=%s WHERE id=%d AND state='running'",
                time(),$revision,DB::json($counts),$id) !== 1) throw new \RuntimeException('Snapshot publication conflict.');
            DB::execute("DELETE FROM {$t}queue WHERE snapshot=$id");
            $this->store->log('sync','complete',DB::json($counts+['deleted_products'=>$deleted]),$id,time()-(int)$run['started']);
        });
        $settings = Connection::settings();
        if ($report !== null) {
            unset($report['samples']);
            $settings['reports'][$this->store->environment] = $report;
        }
        $settings['reports'][$this->store->environment]['counts'] = $counts;
        update_option(Connection::OPTION,$settings,false);
        CacheService::invalidate();
        return ['state'=>'complete','stage'=>'Complete','run_id'=>$id,'counts'=>$counts,
            'completed'=>$progress['total'],'total'=>$progress['total']];
    }

    private function stop(array $run, string $state,string $message): array
    {
        $id=(int)$run['id'];
        DB::transaction(function () use ($id,$run,$state,$message) {
            DB::execute("UPDATE {$this->t}snapshots SET state=%s,finished=%d WHERE id=%d AND state='running'",$state,time(),$id);
            $this->store->log('sync',$state,$message,$id,time()-(int)$run['started']);
            if ($state==='failed') $this->store->log('error','sync_failed',$message,$id);
        });
        return ['state'=>$state,'stage'=>ucfirst($state),'run_id'=>$id,'completed'=>0,'total'=>0];
    }

    /** Bounded reclamation is driven only by a subsequent explicit sync. */
    private function cleanup(): bool
    {
        global $wpdb;
        $id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$this->t}snapshots
            WHERE source=%s AND state IN ('retired','cancelled','failed') LIMIT 1",$this->store->source()));
        if (!$id) return false;
        if (Media::collect($id,$this->store)) {
            foreach (['attributes','products','nodes','records','queue'] as $suffix) {
                if (DB::execute("DELETE FROM {$this->t}$suffix WHERE snapshot=$id LIMIT 5000")===5000) return true;
            }
            DB::execute("DELETE FROM {$this->t}snapshots WHERE id=$id");
        }
        return true;
    }
}
