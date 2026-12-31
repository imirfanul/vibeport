<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Bounded, opt-in, local telemetry. No values, URLs, cookies, arguments or bodies. */
final class Telemetry {
    public const ACTIVE='vbp1_sentinel_trace_active';
    private const SCHEMA='vbp1_sentinel_trace_schema';
    private const SESSION_LIMIT=5;
    private const REQUEST_LIMIT=20;
    private const EVENT_LIMIT=80;
    private const TTL=600;
    private static array $session=[];
    private static array $events=[];
    private static int $dropped=0;
    private static float $started=0;
    private static string $requestId='';
    private static bool $registered=false;

    public static function environment(): bool {
        return in_array(wp_get_environment_type(),['local','development','staging'],true);
    }
    public static function selector($value): bool {
        return is_string($value) && preg_match('/\A[A-Za-z0-9_][A-Za-z0-9_.:\/-]{0,159}\z/D',$value)===1
            && !preg_match('/password|passwd|token|secret|credential|auth|cookie|session|nonce|api.?key|private.?key|salt|payment|card_number/i',$value)
            && !str_starts_with($value,'vbp1_') && !str_starts_with($value,'_transient_');
    }
    private static function sessions(): string { global $wpdb; return $wpdb->prefix.'vbp1_sentinel_trace_sessions'; }
    private static function requests(): string { global $wpdb; return $wpdb->prefix.'vbp1_sentinel_trace_requests'; }
    public static function init(): void { add_action('init',[self::class,'attach'],PHP_INT_MIN); }
    private static function install(): void {
        if (get_option(self::SCHEMA,0)==1) return;
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $s=self::sessions();$r=self::requests();$charset=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $s (
            id varchar(36) NOT NULL,
            owner bigint unsigned NOT NULL,
            created bigint unsigned NOT NULL,
            expires bigint unsigned NOT NULL,
            stopped tinyint unsigned NOT NULL DEFAULT 0,
            reserved int unsigned NOT NULL DEFAULT 0,
            spec longtext NOT NULL,
            PRIMARY KEY  (id),
            KEY created (created)
        ) $charset;");
        dbDelta("CREATE TABLE $r (
            request_id varchar(36) NOT NULL,
            session_id varchar(36) NOT NULL,
            created bigint unsigned NOT NULL,
            request_type varchar(24) NOT NULL,
            event_count int unsigned NOT NULL,
            dropped int unsigned NOT NULL,
            payload longtext NOT NULL,
            PRIMARY KEY  (request_id),
            KEY session_created (session_id,created)
        ) $charset;");
        foreach ([$s,$r]as $table) {$wpdb->get_var("SELECT 1 FROM $table LIMIT 1");if($wpdb->last_error)throw new \RuntimeException('Trace tables could not be initialized.');}
        update_option(self::SCHEMA,1,false);
    }
    private static function error(string $msg,int $status=400): \WP_Error { return new \WP_Error('vps_runtime',$msg,['status'=>$status]); }
    private static function targets($input): array {
        if (!is_array($input)||count($input)>12) throw new \InvalidArgumentException('Use at most 12 literal selectors per category.');
        $out=[];
        foreach ($input as $key) {
            if (!self::selector($key)) throw new \InvalidArgumentException('Use literal, non-sensitive identifiers only.');
            $out[]=$key;
        }
        return array_values(array_unique($out));
    }
    public static function start(array $input) {
        if (!self::environment()) return self::error('Runtime tracing is restricted to local, development or staging installations.',403);
        if (\VibePort\config()['paused']) return self::error('Resume VibePort before tracing.',423);
        if (!\VibePort\role_ok(wp_get_current_user())) return self::error('Administrator required.',403);
        try {
            $spec=[];
            foreach (['hooks','options','post_meta'] as $kind) $spec[$kind]=self::targets($input[$kind]??[]);
        } catch (\InvalidArgumentException $e) {return self::error($e->getMessage());}
        if (!array_sum(array_map('count',$spec))) return self::error('Choose at least one hook, option or metadata key.');
        return StateLock::run('trace_admin',static function() use($spec) {
            self::install();
            global $wpdb;
            $old=get_option(self::ACTIVE,[]);
            if (!empty($old['id']) && (int)$old['expires']>time()) {
                $row=self::row($old['id']);
                if ($row && !(int)$row['stopped'] && (int)$row['reserved']<self::REQUEST_LIMIT)
                    return self::error('Stop the active diagnostic session first.',409);
            }
            $id=wp_generate_uuid4();$now=time();$owner=(int)get_current_user_id();
            $record=['id'=>$id,'owner'=>$owner,'created'=>$now,'expires'=>$now+self::TTL,'stopped'=>0,'reserved'=>0,'spec'=>wp_json_encode($spec)];
            if ($wpdb->insert(self::sessions(),$record)===false) return self::error('Could not create trace session.',500);
            // Small, non-sensitive configuration only. The active marker is removed on stop.
            $marker=['id'=>$id,'owner'=>$owner,'expires'=>$record['expires'],'spec'=>$spec];
            if (!update_option(self::ACTIVE,$marker,true) && get_option(self::ACTIVE)!==$marker) return self::error('Could not enable trace session.',500);
            self::prune();
            return self::status();
        });
    }
    private static function row(string $id): ?array {
        global $wpdb;
        $r=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::sessions().' WHERE id=%s',$id),ARRAY_A);
        return $r?:null;
    }
    private static function prune(): void {
        global $wpdb;
        $s=self::sessions();$r=self::requests();
        $ids=$wpdb->get_col("SELECT id FROM $s ORDER BY created DESC,id DESC")?:[];
        $active=get_option(self::ACTIVE,[]);
        if (!empty($active['id'])) $ids=array_merge([$active['id']],array_values(array_diff($ids,[$active['id']])));
        foreach (array_slice($ids,self::SESSION_LIMIT) as $id) { $wpdb->delete($r,['session_id'=>$id],['%s']);$wpdb->delete($s,['id'=>$id],['%s']); }
    }
    public static function cleanup(): void {
        if(get_option(self::SCHEMA,0)!=1)return;
        StateLock::run('trace_admin',static function(){
            global $wpdb;
            $active=get_option(self::ACTIVE,[]);
            if(!empty($active['id'])&&(int)($active['expires']??0)<=time())delete_option(self::ACTIVE);
            $s=self::sessions();$r=self::requests();
            $ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM $s WHERE created<%d",time()-7*DAY_IN_SECONDS));
            foreach($ids as $id){$wpdb->delete($r,['session_id'=>$id],['%s']);$wpdb->delete($s,['id'=>$id],['%s']);}
            self::prune();
            return true;
        });
    }
    public static function stop() {
        return StateLock::run('trace_admin',static function(){
            $active=get_option(self::ACTIVE,[]);
            if (!empty($active['id']) && get_option(self::SCHEMA,0)==1) {
                global $wpdb;$wpdb->update(self::sessions(),['stopped'=>1],['id'=>$active['id']],['%d'],['%s']);
            }
            delete_option(self::ACTIVE);
            return self::status();
        });
    }
    public static function clear() {
        return StateLock::run('trace_admin',static function(){
            $active=get_option(self::ACTIVE,[]);
            if (!empty($active['id']) && get_option(self::SCHEMA,0)==1) {
                global $wpdb;$wpdb->update(self::sessions(),['stopped'=>1],['id'=>$active['id']],['%d'],['%s']);
            }
            delete_option(self::ACTIVE);
            if (get_option(self::SCHEMA,0)==1) {global $wpdb;if($wpdb->query('DELETE FROM '.self::requests())===false||$wpdb->query('DELETE FROM '.self::sessions())===false)return self::error('Trace history could not be fully removed. Retry after checking the database.',500);}
            return self::status();
        });
    }
    public static function status(): array {
        $out=['available'=>self::environment(),'paused'=>(bool)\VibePort\config()['paused'],'active'=>null,'sessions'=>[],'limits'=>['minutes'=>10,'requests'=>self::REQUEST_LIMIT,'events_per_request'=>self::EVENT_LIMIT]];
        if (get_option(self::SCHEMA,0)!=1) return $out;
        global $wpdb;$active=get_option(self::ACTIVE,[]);
        $rows=$wpdb->get_results('SELECT * FROM '.self::sessions().' ORDER BY created DESC,id DESC LIMIT '.self::SESSION_LIMIT,ARRAY_A)?:[];
        foreach ($rows as $row) {
            $item=['id'=>$row['id'],'created'=>(int)$row['created'],'expires'=>(int)$row['expires'],'reserved'=>(int)$row['reserved'],'spec'=>json_decode($row['spec'],true)?:[],'state'=>(int)$row['stopped']?'stopped':((int)$row['expires']<=time()?'expired':((int)$row['reserved']>=self::REQUEST_LIMIT?'budget reached':'active'))];
            if ($item['state']==='active'&&($active['id']??'')!==$row['id'])$item['state']='inactive';
            if (($active['id']??'')===$row['id'] && $item['state']==='active')$out['active']=$item;
            $out['sessions'][]=$item;
        }
        return $out;
    }
    public static function history(string $id) {
        if (!preg_match('/\A[a-f0-9-]{36}\z/D',$id)||get_option(self::SCHEMA,0)!=1||!self::row($id))return self::error('Unknown trace session.',404);
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare('SELECT request_id,created,request_type,event_count,dropped,payload FROM '.self::requests().' WHERE session_id=%s ORDER BY created DESC,request_id DESC LIMIT '.self::REQUEST_LIMIT,$id),ARRAY_A)?:[];
        $out=[];
        foreach($rows as $row)$out[]=['id'=>$row['request_id'],'created'=>(int)$row['created'],'type'=>$row['request_type'],'count'=>(int)$row['event_count'],'dropped'=>(int)$row['dropped'],'events'=>json_decode($row['payload'],true)?:[]];
        return ['session'=>$id,'requests'=>$out];
    }

    /** Hook observers only attach to the initiating admin's subsequent eligible requests. */
    public static function attach(): void {
        if (self::$registered) return;
        $a=get_option(self::ACTIVE,[]);
        if (empty($a['id'])||(int)($a['expires']??0)<=time()||!self::environment()||\VibePort\config()['paused'])return;
        // Exclude all VibePort workspace, REST, CLI, cron, login and XMLRPC requests.
        if (defined('WP_CLI')&&WP_CLI || defined('XMLRPC_REQUEST')&&XMLRPC_REQUEST || wp_doing_cron())return;
        $uri=(string)($_SERVER['REQUEST_URI']??'');
        if (str_contains($uri,'/wp-json')||isset($_GET['rest_route'])||str_contains($uri,'wp-login.php')||($_GET['page']??null)==='vibeport'||(is_string($_REQUEST['action']??null)&&str_starts_with($_REQUEST['action'],'vbp_')))return;
        if (!\VibePort\role_ok(wp_get_current_user())||(int)get_current_user_id()!==(int)$a['owner'])return;
        global $wpdb;
        $table=self::sessions();
        $n=$wpdb->query($wpdb->prepare("UPDATE $table SET reserved=reserved+1 WHERE id=%s AND owner=%d AND stopped=0 AND expires>%d AND reserved<%d",$a['id'],$a['owner'],time(),self::REQUEST_LIMIT));
        if ($n!==1)return;
        self::$registered=true;self::$events=[];self::$dropped=0;self::$session=$a;self::$started=microtime(true);self::$requestId=wp_generate_uuid4();
        // 'all' observes action/filter entry without modifying filter return values.
        if ($a['spec']['hooks'])add_action('all',[self::class,'hook'],PHP_INT_MIN,1);
        if ($a['spec']['options']) {
            add_action('added_option',static fn($key)=>self::write('option','added',$key),10,1);
            add_action('updated_option',static fn($key)=>self::write('option','updated',$key),10,1);
            add_action('deleted_option',static fn($key)=>self::write('option','deleted',$key),10,1);
        }
        if ($a['spec']['post_meta']) {
            add_action('added_post_meta',static fn($mid,$id,$key)=>self::write('post_meta','added',$key),10,3);
            add_action('updated_post_meta',static fn($mid,$id,$key)=>self::write('post_meta','updated',$key),10,3);
            add_action('deleted_post_meta',static fn($mid,$id,$key)=>self::write('post_meta','deleted',$key),10,3);
        }
        add_action('shutdown',[self::class,'flush'],PHP_INT_MAX);
    }
    public static function hook($hook): void {
        if (in_array($hook,self::$session['spec']['hooks']??[],true))self::event('hook','entered',$hook,false);
    }
    private static function write(string $kind,string $op,$key): void {
        if (is_string($key)&&in_array($key,self::$session['spec'][$kind==='option'?'options':'post_meta']??[],true))self::event($kind,$op,$key,true);
    }
    private static function origin(): array {
        $roots=[WP_PLUGIN_DIR=>'plugins',get_theme_root()=>'themes'];
        if (defined('WPMU_PLUGIN_DIR'))$roots[WPMU_PLUGIN_DIR]='mu-plugins';
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,24) as $frame) {
            $file=$frame['file']??'';
            if (!is_string($file)||str_starts_with($file,\VibePort\BASE.DIRECTORY_SEPARATOR))continue;
            foreach ($roots as $base=>$label) if (is_string($base)&&str_starts_with($file,$base.DIRECTORY_SEPARATOR))return ['file'=>substr($label.'/'.substr($file,strlen($base)+1),0,400),'line'=>(int)($frame['line']??0)];
        }
        return ['file'=>'','line'=>0];
    }
    private static function event(string $kind,string $op,string $selector,bool $trace): void {
        if (!self::$registered||time()>=(int)self::$session['expires'])return;
        if (count(self::$events)>=self::EVENT_LIMIT){self::$dropped=min(1000000,self::$dropped+1);return;}
        self::$events[]=['kind'=>$kind,'operation'=>$op,'selector'=>$selector,'ms'=>(int)round(1000*(microtime(true)-self::$started))]+($trace?self::origin():['file'=>'','line'=>0]);
    }
    public static function flush(): void {
        if (!self::$registered)return;
        self::$registered=false;
        if (!self::$events&&!self::$dropped)return;
        global $wpdb;$row=self::row(self::$session['id']);
        if (!$row||(int)$row['stopped']||time()>=(int)$row['expires'])return;
        $kind=wp_doing_ajax()?'admin-ajax':(is_admin()?'admin':'frontend');
        $state=get_option(self::ACTIVE,[]);
        if (($state['id']??'')!==self::$session['id']||\VibePort\config()['paused'])return;
        // Single bounded JSON payload; no per-hook DB writes.
        $wpdb->insert(self::requests(),['request_id'=>self::$requestId,'session_id'=>self::$session['id'],'created'=>time(),'request_type'=>$kind,'event_count'=>count(self::$events),'dropped'=>self::$dropped,'payload'=>wp_json_encode(self::$events)]);
    }
}
