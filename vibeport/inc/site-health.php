<?php
namespace VibePort;
defined('ABSPATH') || exit;

/** Optional outbound-only service. Never reuse MCP credentials for health reports. */
final class WorkspaceHealth {
    const HOOK='vbp1_workspace_health', KEY='workspace_health';
    private static function origin(): string {
        $url=defined('VIBEPORT_WORKSPACE_URL')?rtrim((string)VIBEPORT_WORKSPACE_URL,'/'):'';
        $local=wp_get_environment_type()==='local' && preg_match('~^http://127\.0\.0\.1:[1-9][0-9]{0,4}$~D',$url);
        ensure($local || (preg_match('~^https://[a-z0-9.-]+(?::443)?$~iD',$url) && wp_http_validate_url($url)),
            'Configure VIBEPORT_WORKSPACE_URL with a trusted HTTPS origin.');
        return $url;
    }
    private static function site(): string {
        $site=untrailingslashit(home_url('/','https'));
        ensure(str_starts_with($site,'https://'),'A canonical site address is required.');
        return $site;
    }
    private static function summary(): array {
        $history=get_option(Sentinel\Regression::HISTORY,[]);
        $results=$history[0]['results']??[];
        $states=array_column($results,'status');
        $suite=!$results?'never':(in_array('fail',$states,true)?'failed':(array_diff($states,['pass'])?'inconclusive':'passed'));
        return ['wordpress'=>get_bloginfo('version'),'php'=>PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION,
            'plugin'=>VERSION,'environment'=>wp_get_environment_type(),'suite'=>$suite,'tests'=>count(get_option(Sentinel\Regression::TESTS,[]))];
    }
    private static function send(string $action,string $key,array $grant): array {
        $origin=self::origin();
        ensure($origin===$grant['origin'] && self::site()===$grant['site'],'Site or workspace changed. Disconnect and pair again.');
        $body=['site'=>$grant['site']];
        if ($action!=='disconnect') {
            $body['captured']=(int)floor(microtime(true)*1000000);
            $body['health']=self::summary();
        }
        if ($action==='pair') $body['credential']=hash('sha256',self::key($grant));
        $args=['timeout'=>8,'redirection'=>0,'limit_response_size'=>2048,'cookies'=>[],
            'user-agent'=>'VibePort site health','headers'=>['Authorization'=>'Bearer '.$key,'Content-Type'=>'application/json'],
            'body'=>json($body)];
        $url=$origin.'/api/health/'.$action;
        $response=str_starts_with($origin,'https://')?wp_safe_remote_post($url,$args):wp_remote_post($url,$args);
        $status=wp_remote_retrieve_response_code($response);
        $data=json_decode(wp_remote_retrieve_body($response),true);
        if ($status===401 && $action!=='pair' && ($data['error']??null)==='health_grant_inactive') return ['revoked'=>true];
        ensure($status===200,'Could not send site health. Check the workspace, project address and pairing status.');
        ensure(($data['accepted']??false)===true,'The workspace did not confirm this request.');
        return $data;
    }
    private static function key(array $grant): string {
        ensure(function_exists('sodium_crypto_secretbox_open'),'PHP sodium is required.');
        $key=sodium_crypto_secretbox_open(base64_decode($grant['secret']),base64_decode($grant['nonce']),hash('sha256',wp_salt('auth'),true));
        ensure(is_string($key) && preg_match('/^vph_[a-f0-9]{64}$/D',$key),'Site secret has changed. Disconnect and re-pair.');
        return $key;
    }
    private static function pending(array $grant): string {
        return 'health_stop_'.$grant['id'];
    }
    private static function forget(array $grant): void {
        global $wpdb;
        // Compare and delete in one statement. Never remove a concurrent replacement.
        $name='vbp1_'.self::KEY;
        $deleted=$wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name=%s AND BINARY option_value=%s",
            $name,maybe_serialize($grant)
        ));
        wp_cache_delete($name,'options');
        if ($deleted===false) throw new \RuntimeException('Could not remove the saved credential.');
        rm(self::pending($grant));
        if (!opt(self::KEY)) wp_clear_scheduled_hook(self::HOOK);
    }
    public static function disconnect(?array $grant=null): bool {
        $grant=$grant??opt(self::KEY);
        if (!$grant) return true;
        try {
            $stop=self::pending($grant);
            ensure(put($stop,true)||opt($stop,false),'Could not pause reporting.');
            if ($grant['expires']>time()) self::send('disconnect',self::key($grant),$grant);
            self::forget($grant);
            return true;
        } catch (\Throwable $e) {return false;}
    }
    public static function reconcile(): bool {
        if (!opt(self::KEY)||wp_next_scheduled(self::HOOK)) return true;
        $event=wp_schedule_event(time()+HOUR_IN_SECONDS,'hourly',self::HOOK,[],true);
        return !is_wp_error($event)&&$event;
    }
    private static function publish(): string {
        $grant=opt(self::KEY);
        ensure($grant,'Pair a project first.');
        ensure(!opt(self::pending($grant),false),'Waiting to disconnect. Retry disconnection first.');
        if ($grant['expires']<=time()) {self::forget($grant);return 'Grant expired. Pair the site again.';}
        ensure(!config()['paused'] && role_ok(get_user_by('id',$grant['user'])),'Reporting paused. An active authorizing administrator is required.');
        $reply=self::send('publish',self::key($grant),$grant);
        if (!empty($reply['revoked'])) {self::forget($grant);return 'The workspace no longer accepts this grant.';}
        put('health_receipt',['id'=>$grant['id'],'time'=>time()]);
        rm('health_failure');
        return 'Health report accepted.';
    }
    public static function tick(): void {
        $grant=opt(self::KEY);
        if (!$grant) {wp_clear_scheduled_hook(self::HOOK);return;}
        if (opt(self::pending($grant),false)) {self::disconnect($grant);return;}
        try {self::publish();}
        catch (\Throwable $e) {put('health_failure',['id'=>$grant['id'],'time'=>time()]);}
    }
    public static function admin(array $input): array {
        require_admin();
        $mode=str($input,'mode',12);
        if ($mode==='forget') {
            $grant=opt(self::KEY);
            ensure($grant && opt(self::pending($grant),false) && !empty($input['agree']) && ($input['grant']??null)===$grant['id'],'Confirm revocation on the website first.');
            self::forget($grant);
            return ['success'=>'Local credential removed.'];
        }
        if ($mode==='disconnect') {
            $ok=self::disconnect();
            return ['success'=>$ok?'Health reporting disconnected.':'Disconnect pending. Retry here or revoke the grant in the workspace.'];
        }
        ensure(secure_request() && !config()['paused'],'Use HTTPS and resume VibePort first.');
        if ($mode==='send') return ['success'=>self::publish()];
        ensure($mode==='pair' && !opt(self::KEY) && !empty($input['agree']),'Confirm sharing and disconnect any previous project first.');
        ensure(function_exists('sodium_crypto_secretbox'),'PHP sodium is required to protect the reporting credential.');
        $code=trim(str($input,'code',80));
        ensure(preg_match('/^vpc_[a-f0-9]{64}$/D',$code),'Enter a valid pairing code.');
        $grant=['site'=>self::site(),'origin'=>self::origin(),'user'=>uid(),'id'=>wp_generate_uuid4(),'created'=>time()];
        $key='vph_'.bin2hex(random_bytes(32));
        $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $grant['expires']=time()+90*DAY_IN_SECONDS;
        $grant['nonce']=base64_encode($nonce);
        $grant['secret']=base64_encode(sodium_crypto_secretbox($key,$nonce,hash('sha256',wp_salt('auth'),true)));
        ensure(add_option('vbp1_'.self::KEY,$grant,'',false),'Could not persist the protected credential.');
        if (!self::reconcile()) {
            self::forget($grant);
            throw new \RuntimeException('Unable to schedule health reports. Check WP-Cron.');
        }
        try {
            self::send('pair',$code,$grant);
            put('health_receipt',['id'=>$grant['id'],'time'=>time()]);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Pairing unconfirmed. Use Send now to check the saved credential. If inactive, pair again.');
        }
        return ['success'=>'Site paired. Hourly health reporting enabled.'];
    }
    public static function view(): void {
        echo '<section class="vp-card"><h2>Site health</h2>';
        $grant=opt(self::KEY);
        if ($grant) {
            $receipt=opt('health_receipt');
            $last=($receipt['id']??null)===$grant['id']?'Last accepted '.local_time($receipt['time']):'Pairing unconfirmed. Use Send now.';
            echo '<p>'.h($grant['origin']).' · '.h($last).' · Expires '.h(local_time($grant['expires'])).'</p>';
            $failure=opt('health_failure');
            $pending=opt(self::pending($grant),false);
            if (!wp_next_scheduled(self::HOOK)) echo '<p role="alert">The hourly event is missing. Check WP-Cron.</p>';
            if ($pending) echo '<p role="alert">Reporting stopped. Disconnect pending. Retry here or revoke access in the workspace.</p>';
            elseif (($failure['id']??null)===$grant['id']) echo '<p role="alert">Hourly report failed at '.h(local_time($failure['time'])).'. Check configuration, administrator access and service availability.</p>';
            $actions=$pending?['disconnect'=>'Retry disconnect']:['send'=>'Send now','disconnect'=>'Disconnect'];
            foreach ($actions as $mode=>$label) {
                form_start('site_health');hidden('mode',$mode);btn($label,'soft');echo '</form>';
            }
            if ($pending) {
                form_start('site_health');hidden('mode','forget');hidden('grant',$grant['id']);
                echo '<label><input type="checkbox" required name="agree" value="1"> I have revoked this grant on the website.</label>';
                btn('Remove local credential','soft');echo '</form>';
            }
        } elseif (defined('VIBEPORT_WORKSPACE_URL')) {
            echo '<p>Project address · '.h(self::site()).'</p>';
            form_start('site_health');hidden('mode','pair');
            echo '<label>One-time pairing code<input type="password" autocomplete="off" required name="code"></label>';
            echo '<p><label><input type="checkbox" required name="agree" value="1"> Send this address, WordPress, PHP and plugin versions, environment, saved test count and last suite status hourly for 90 days to '.h(VIBEPORT_WORKSPACE_URL).'.</label></p>';
            btn('Pair project');echo '</form>';
        } else echo '<p>Optional. Set VIBEPORT_WORKSPACE_URL in wp-config.php to your trusted account service origin to enable pairing.</p>';
        echo '</section>';
    }
}
add_action(WorkspaceHealth::HOOK,[WorkspaceHealth::class,'tick']);
add_action('init',[WorkspaceHealth::class,'reconcile']);
