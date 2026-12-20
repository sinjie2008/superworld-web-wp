<?php
declare(strict_types=1);

namespace Superworld\Core\Sync;

use Superworld\Core\Core\Installer;

final class Admin
{
    private const PAGE = 'superworld-database';
    private const ACTION = 'superworld_catalog_management';
    private const TABS = ['api'=>'API & Sync','database'=>'Database','logs'=>'Logs'];

    public function register(): void
    {
        add_action('admin_menu',function () {
            $title='API & Database Management';
            add_submenu_page('superworld',$title,$title,'manage_options',self::PAGE,[$this,'render']);
        },11);
        add_action('admin_menu',static function () {
            global $submenu;
            $order=array_flip(['superworld-native-widgets','superworld-core',self::PAGE,
                'superworld-inquiries','superworld-support','superworld-form-settings']);
            if (isset($submenu['superworld'])) usort($submenu['superworld'],static fn($a,$b)=>($order[$a[2]] ?? 99)<=>($order[$b[2]] ?? 99));
        },100);
        add_action('wp_ajax_'.self::ACTION,[$this,'handle']);
    }

    private static function input(string $key): string
    {
        return is_string($_POST[$key] ?? null) ? trim(wp_unslash($_POST[$key])) : '';
    }

    public function handle(): void
    {
        if (!current_user_can('manage_options')) wp_send_json_error(['message'=>'Permission denied.'],403);
        check_ajax_referer(self::ACTION,'nonce');
        $action=self::input('command');
        $connection=Connection::active();
        $store=$connection->store();
        try {
            $run=$store->run();
            if (in_array($action,['repair','restore'],true) && self::input('confirm')!=='yes') {
                throw new \RuntimeException('Explicit confirmation is required.');
            }
            if (in_array($action,['step','cancel','sync'],true)) {
                if (!Installer::ready()) throw new \RuntimeException('Check and repair the database first.');
                $source=$run ? Connection::saved($run['environment']) : Connection::candidate(self::input('environment'),self::input('url'));
                $store=$source->store();
                $service=new SyncService($source);
                if ($action==='sync') {
                    if ($run && self::input('run_id') !== $run['id']) throw new \RuntimeException('Another sync is in progress. Reload to resume it.',409);
                    $result=$service->start();
                } else {
                    $result=$service->step((int)self::input('run_id'),$action==='cancel');
                }
            } else {
                $result=$store->locked(function () use ($action,&$store) {
                    $active=Connection::active();
                    if ($store->run()) throw new \RuntimeException('Finish or cancel the running sync first.',409);
                    if ($action==='check') {
                        $report=Installer::check();
                        return ['message'=>$report['ok'] ? 'Database check passed.' : 'Missing structures or storage problems detected.'];
                    }
                    if ($action==='repair') {
                        $result=Installer::install();
                        if (is_wp_error($result)) throw new \RuntimeException($result->get_error_message());
                        return ['message'=>'Structures verified. Repair cannot recover lost records.'];
                    }
                    if (!Installer::ready()) throw new \RuntimeException('Check database health before making changes.');
                    if ($action==='restore') return ['message'=>'Restored database and media snapshot #'.$active->store()->restore().'.'];
                    if ($action==='connect') {
                        $candidate=Connection::candidate(self::input('environment'),self::input('url'));
                        $store=$candidate->store();
                        $candidate->validate();
                        $mode=$active->mode==='legacy' ? ($active->store()->active() ? 'auto' : 'live') : $active->mode;
                        $candidate->activate($mode,$active->timeout,$active->cooldown);
                        return ['message'=>'Validated and connected to '.ucfirst($candidate->environment).'.'];
                    }
                    if ($action==='apply' && $active->mode!=='legacy') {
                        $active->activate(self::input('mode'),(int)self::input('timeout'),(int)self::input('cooldown'));
                        return ['message'=>'Website data source applied.'];
                    }
                    throw new \RuntimeException('Validate and connect the API first.');
                });
            }
            wp_send_json_success($result);
        } catch (\Throwable $e) {
            $message=$e instanceof \RuntimeException ? $e->getMessage() : 'Management operation failed. Check database and storage health.';
            if ($e->getCode()!==409 && $action!=='step') {
                try { $store->log('error',sanitize_key(substr($action,0,30)).'_failed',$message); } catch (\Throwable) {}
            }
            wp_send_json_error(['message'=>$message],$e->getCode()===409 ? 409 : 400);
        }
    }

    private static function link(string $tab, array $args=[]): string
    {
        return add_query_arg(['page'=>self::PAGE,'tab'=>$tab]+$args,admin_url('admin.php'));
    }

    private static function stamp(mixed $time): string
    {
        return $time ? wp_date('M j, Y g:i:s a',(int)$time) : 'Unavailable';
    }

    private static function value(mixed $value): string
    {
        return esc_html($value===null || $value==='' ? 'Unavailable' : (is_int($value) ? number_format_i18n($value) : (string)$value));
    }

    private static function facts(array $fields): void
    {
        echo '<dl class="sw-facts">';
        foreach ($fields as $key=>$value) echo '<div><dt>'.esc_html($key).'</dt><dd>'.self::value($value).'</dd></div>';
        echo '</dl>';
    }

    private static function button(string $key,string $text,bool $disabled=false,bool $primary=false): void
    {
        echo '<button type="button" class="button '.($primary?'button-primary':'').'" data-command="'.esc_attr($key).'" '
            .disabled($disabled,true,false).'>'.esc_html($text).'</button> ';
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) return;
        $tab=is_string($_GET['tab'] ?? null) && isset(self::TABS[$_GET['tab']]) ? $_GET['tab'] : 'api';
        $active=Connection::active();
        $settings=Connection::settings();
        $urls=$settings['urls']+['production'=>$active->environment==='production' ? $active->url : '', 'staging'=>''];
        $progress=(new SyncService($active))->progress();
        wp_enqueue_script('superworld-product-sync',plugins_url('src/Sync/admin-sync.js',SUPERWORLD_CORE_FILE),[],SUPERWORLD_CORE_VERSION,true);
        echo '<div class="wrap" id="sw-database" data-nonce="'.esc_attr(wp_create_nonce(self::ACTION)).'" data-urls="'.esc_attr(wp_json_encode($urls))
            .'" data-run="'.(int)$progress['run_id'].'"><h1>API &amp; Database Management</h1>';
        echo '<style>#sw-database section{background:#fff;border:1px solid #c3c4c7;margin-top:16px;padding:0 18px 16px;overflow:auto}
        #sw-database .sw-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(210px,100%),1fr));gap:14px;margin:16px 0}
        #sw-database dd{margin:4px 0 0;color:#1d2327;font-weight:600;overflow-wrap:anywhere}
        #sw-database .sw-line{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
        #sw-database input[type=url]{min-width:0;flex:1 1 270px}#sw-database progress{width:100%;height:16px}
        #sw-database summary{cursor:pointer}#sw-database td{overflow-wrap:anywhere}#sw-database .sw-table{overflow:auto}
        #sw-database .sw-table table{min-width:550px}#sw-database details{margin:10px 0}#sw-database .button{margin:2px 0}</style>';
        echo '<nav class="nav-tab-wrapper">';
        foreach (self::TABS as $slug=>$title) echo '<a class="nav-tab '.($slug===$tab?'nav-tab-active':'').'" href="'.esc_url(self::link($slug)).'">'.esc_html($title).'</a>';
        echo '</nav><p role="status" aria-live="polite" data-message></p>';
        if ($tab==='api') $this->api($active,$settings,$progress,$urls);
        elseif ($tab==='database') $this->database($progress['state']==='running');
        else $this->logs();
        echo '</div>';
    }

    private function api(Connection $active,array $settings,array $progress,array $urls): void
    {
        $store=$active->store();
        $snapshot=$store->snapshot();
        $previous=$store->snapshot('previous');
        $runtime=ResilientApi::status($store);
        $running=$progress['state']==='running';
        $ready=Installer::ready();
        $env=$progress['environment'] ?? (in_array($_GET['candidate'] ?? '',['production','staging'],true) ? $_GET['candidate'] : $active->environment);
        $report=$settings['reports'][$env] ?? [];
        $candidate=Connection::saved($env);
        $target=$candidate->store()->snapshot();
        $counts=$target['counts'] ?? [];
        $health=get_option('superworld_core_health',[]);
        $blocked=$running || !$ready;
        $mode=Connection::MODES[$active->mode] ?? 'Legacy configuration';
        echo '<section><h2>01 &nbsp; API Connection</h2><div class="sw-line"><label for="sw-env">Environment</label><select id="sw-env" name="environment" '.disabled($running,true,false).'>';
        foreach (['production','staging'] as $key) echo '<option value="'.$key.'" '.selected($env,$key,false).'>'.ucfirst($key).'</option>';
        echo '</select><label for="sw-url">API Base URL</label><input id="sw-url" type="url" name="url" placeholder="https://example.com/api" value="'.esc_attr($urls[$env]).'" '.disabled($running,true,false).'>';
        self::button('connect','Validate & Connect',$blocked,true);
        echo '</div><p>Validation checks the selected URL. Sync Now can prepare a candidate without changing the active connection.</p>';
        $validated=$report ? 'Passed' : null;
        self::facts(['Active Environment'=>ucfirst($active->environment),'Active API'=>$active->url,
            'Connection Status'=>$report?'Validated '.self::stamp($report['checked']):null,
            'JSON Schema Status'=>$validated,'API Contract Status'=>$validated,'API Version'=>$report['version'] ?? null,
            'Response Time'=>$report ? $report['ms'].' ms (validation)' : null]);
        echo '</section><section><h2>02 &nbsp; Local Database &amp; Media</h2><p>Selected environment · '.esc_html(ucfirst($env)).
            '. Remote counts reflect the last validation or completed sync. The API does not publish a separate application mapping feed.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Catalogue</th><th>Remote</th><th>Local</th></tr></thead><tbody>';
        foreach (['categories'=>'Categories','series'=>'Series','products'=>'Products','specifications'=>'Specifications','mappings'=>'Application Mappings','images'=>'Images','pdf'=>'PDF Files'] as $key=>$label) {
            echo '<tr><td>'.$label.'</td><td>'.self::value($report['counts'][$key] ?? null).'</td><td>'.self::value($counts[$key] ?? null).'</td></tr>';
        }
        echo '</tbody></table>';
        self::facts(['Database Status'=>$ready?'Ready':'Check required','Sync Source'=>$candidate->url,
            'Remote Data Version'=>$report['version'] ?? null,
            'Remote Tree Checksum'=>isset($report['tree'])?substr($report['tree'],0,12):null,
            'Local Data Version'=>$target?'#'.$target['id'].' · '.substr($target['revision'],0,12):null,
            'Database Size (estimated)'=>isset($health['bytes']) ? size_format($health['bytes'],2).' (all catalogue tables)' : null,
            'Image Storage Size'=>$counts?size_format($counts['image_bytes'],2):null,'PDF Storage Size'=>$counts?size_format($counts['pdf_bytes'],2):null,
            'Total Media Storage Size'=>$counts?size_format($counts['image_bytes']+$counts['pdf_bytes'],2):null,
            'Last Successful Sync'=>self::stamp(max($target['finished'] ?? 0,$candidate->store()->snapshot('previous')['finished'] ?? 0)),
            'Independent Media Storage'=>Installer::directory().'/'.$env,'Storage Status'=>Installer::storage()?'Writable':'Check required']);
        echo '<p data-stage>'.esc_html($progress['stage'].($running?' · '.$progress['completed'].' / '.$progress['total']:'')).'</p><progress aria-label="Sync progress" value="'.(int)$progress['completed'].'" max="'.max(1,$progress['total']).'"></progress><p>';
        self::button('sync',$running?'Resume Sync':'Sync Now',!$ready,true);
        self::button('cancel','Cancel Sync',!$running);
        self::button('restore','Restore Previous',$blocked || !$previous || $env!==$active->environment);
        echo '<a class="button" href="'.esc_url(self::link('logs')).'">View Sync History</a></p></section>';
        echo '<section><h2>03 &nbsp; Website Data Source</h2><fieldset class="sw-line"><legend class="screen-reader-text">Website data source</legend>';
        foreach (Connection::MODES as $key=>$label) {
            echo '<label><input type="radio" name="mode" value="'.$key.'" '.checked($active->mode,$key,false).' '
                .disabled($blocked || ($key!=='live' && !$snapshot),true,false).'>'.esc_html($label).'</label>';
        }
        echo '</fieldset>';
        self::facts(['Selected Mode'=>$mode,'Active Mode'=>$mode,'Actual Runtime Data Source'=>$runtime['actual'] ?? null,
            'API Health'=>$runtime['health'] ?? ($active->url===$candidate->url && $report ? 'Last validation passed' : null),
            'Local Database Status'=>$snapshot?'Snapshot available':'No compatible snapshot',
            'Local Snapshot Version and Age'=>$snapshot?'#'.$snapshot['id'].' · '.human_time_diff((int)$snapshot['finished']).' ago':null,
            'Fallback Status'=>$active->mode!=='auto'?'Off':(!empty($runtime['retry'])?'Active':'Standby'),
            'Fallback Reason'=>$active->mode==='auto' ? ($runtime['reason'] ?? null) : null,'Last Fallback Time'=>self::stamp($runtime['fallback'] ?? null),
            'Recovery Status'=>$runtime['recovery'] ?? null,'Last Recovery Time'=>self::stamp($runtime['recovered'] ?? null)]);
        echo '<details><summary>Timeout and recovery settings</summary><p class="sw-line"><label>API timeout (seconds) <input type="number" class="small-text" name="timeout" min="1" max="15" value="'.$active->timeout.'"></label>
            <label>Recovery interval (seconds) <input type="number" class="small-text" name="cooldown" min="15" max="3600" value="'.$active->cooldown.'"></label></p></details>';
        if ($active->mode==='legacy') echo '<p>The previous configuration remains in use. Validate and connect to enable these controls.</p>';
        self::button('apply','Apply Data Source',$blocked || $active->mode==='legacy',true);
        echo '</section>';
    }

    private function database(bool $running): void
    {
        $h=get_option('superworld_core_health',[]);
        $tables=$h['tables'] ?? [];
        $missing=array_keys(array_filter($tables,static fn($row)=>$row['engine']==='Missing'));
        $columns=array_sum(array_map('count',array_column($tables,'columns')));
        $indexes=array_sum(array_map('count',array_column($tables,'indexes')));
        $storage=Installer::storage();
        echo '<section><h2>Installation &amp; Health Check</h2>';
        self::facts(['Plugin Version'=>SUPERWORLD_CORE_VERSION,'Database Schema Version'=>get_option(Installer::OPTION,''),
            'Database Engine Status'=>$tables && array_unique(array_column($tables,'engine'))===['InnoDB']?'InnoDB':'Check required',
            'Missing Tables'=>$h ? count($missing):null,'Missing Columns'=>$h?$columns:null,'Missing Indexes'=>$h?$indexes:null,
            'Last Health Check'=>self::stamp($h['time'] ?? null),'Storage Directory Status'=>$storage?'Ready':'Check required']);
        $labels=['Forms & Submissions','Submission Items','Inquiry Cart Drafts','Form Rate Limits','Snapshot Management',
            'Catalogue Database','Category hierarchy','Product search','Specification Indexes','Media Registry','Sync queue','Sync History, Fallback & Error Logs'];
        echo '<div class="sw-table"><table class="widefat striped"><thead><tr><th>Component</th><th>Table or directory</th><th>Engine</th><th>Required Columns and Indexes</th></tr></thead><tbody>';
        foreach ($tables as $name=>$row) {
            $label=array_shift($labels);
            $issues=[];
            if ($row['columns']) $issues[]='Missing columns — '.implode(', ',$row['columns']);
            if ($row['indexes']) $issues[]='Missing or incorrect indexes — '.implode(', ',$row['indexes']);
            echo '<tr><td>'.esc_html($label).'</td><td><code>'.esc_html($name).'</code></td><td>'.esc_html($row['engine']).'</td><td>'.esc_html($issues?implode(' · ',$issues):'Present').'</td></tr>';
        }
        echo '<tr><td>Storage Directories</td><td colspan="2">'.esc_html(Installer::directory()).'</td><td>'.($storage?'Ready':'Check required').'</td></tr></tbody></table></div>';
        echo '<p>Repair adds missing structures and preserves existing records. It cannot restore previously lost data.</p>';
        self::button('check','Check Database',$running,true);
        self::button('repair','Repair Database',$running);
        echo '</section>';
    }

    private function logs(): void
    {
        global $wpdb;
        if (!Installer::ready()) { echo '<p>Check the database to restore log access.</p>'; return; }
        $env=in_array($_GET['environment'] ?? '',['production','staging'],true) ? $_GET['environment'] : '';
        echo '<p>Filter by environment &nbsp; ';
        foreach ([''=>'All','production'=>'Production','staging'=>'Staging'] as $key=>$label) {
            echo '<a class="button '.($key===$env?'button-primary':'').'" href="'.esc_url(self::link('logs',['environment'=>$key])).'">'.$label.'</a> ';
        }
        echo '</p>';
        foreach (['sync'=>'Synchronization History','fallback'=>'Fallback & Recovery History','error'=>'Error Logs'] as $channel=>$label) {
            $page=max(1,min(50,(int)($_GET[$channel] ?? 1)));
            $t=Installer::table('logs');
            $where=$wpdb->prepare('channel=%s',$channel).($env ? $wpdb->prepare(' AND environment=%s',$env) : '');
            $total=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE $where");
            $rows=$wpdb->get_results("SELECT * FROM $t WHERE $where ORDER BY id DESC LIMIT 10 OFFSET ".(($page-1)*10));
            echo '<section><h2>'.esc_html($label).'</h2><div class="sw-table"><table class="widefat striped"><thead><tr><th>Time</th><th>Environment</th><th>Status / code</th><th>Snapshot</th><th>Duration</th><th>Details</th></tr></thead><tbody>';
            if (!$rows) echo '<tr><td colspan="6">No matching events.</td></tr>';
            foreach ($rows as $row) {
                echo '<tr><td>'.esc_html(self::stamp($row->created)).'</td><td>'.esc_html(ucfirst($row->environment)).'</td><td>'.esc_html($row->event).'</td><td>'.($row->snapshot?'#'.(int)$row->snapshot:'—').'</td><td>'.($row->duration?(int)$row->duration.' s':'—').'</td><td>'.esc_html($row->details).'</td></tr>';
            }
            echo '</tbody></table></div>';
            if ($total>10) echo '<p>'.wp_kses_post(paginate_links(['base'=>self::link('logs',['environment'=>$env]).'&'.$channel.'=%#%','format'=>'','total'=>(int)ceil($total/10),'current'=>$page])).'</p>';
            echo '</section>';
        }
    }
}
