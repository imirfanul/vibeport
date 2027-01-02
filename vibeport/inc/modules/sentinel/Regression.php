<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Local, non-destructive assertions. A saved suite is evaluated one test per request. */
final class Regression {
    const TESTS='vbp1_sentinel_test_definitions',JOB='vbp1_sentinel_test_job',HISTORY='vbp1_sentinel_test_history';
    const MAX_TESTS=30,MAX_HISTORY=10,MAX_BODY=65536,RUN_TTL=900;
    private const TYPES=['http_status','http_contains','http_absent','option_equals','post_meta_equals','post_status','woo_price','woo_stock','visual_compare'];
    private static function error(string $msg,int $status=400): \WP_Error {return new \WP_Error('vps_regression',$msg,['status'=>$status]);}
    private static function executable() {
        if (!Telemetry::environment())return self::error('Regression execution is restricted to local, development and staging sites.',403);
        if (\VibePort\config()['paused'])return self::error('Resume VibePort before running tests.',423);
        return true;
    }
    private static function digest(string $s): string {return hash_hmac('sha256',$s,wp_salt('auth'));}
    // Include imported measurements so any replacement invalidates the previous suite.
    public static function version(array $tests): string { return hash_hmac('sha256',wp_json_encode($tests),wp_salt('auth')); }
    private static function publicTest(array $t): array {unset($t['expected_hash'],$t['needle']);return $t;}
    private static function publicJob(array $j): array {unset($j['tests']);return $j;}
    public static function status(): array {
        $tests=(array)get_option(self::TESTS,[]);$job=(array)get_option(self::JOB,[]);$hist=(array)get_option(self::HISTORY,[]);
        return ['schedule'=>Schedule::status(),'available'=>Telemetry::environment(),'paused'=>(bool)\VibePort\config()['paused'],'tests'=>array_values(array_map([self::class,'publicTest'],$tests)),'job'=>$job?self::publicJob($job):null,'history'=>array_map([self::class,'publicJob'],$hist),'limit'=>self::MAX_TESTS];
    }
    private static function path($p): bool {
        // Relative public path only. No redirects, ports, userinfo, query, fragments, encoding, or traversal.
        if (!is_string($p)||strlen($p)>240||!preg_match('/\A\/(?:[A-Za-z0-9_~.-]+\/?)*\z/D',$p)||str_contains($p,'..')||str_contains($p,'//'))return false;
        return !preg_match('~(?:^|/)(?:wp-admin|wp-login\.php|wp-json|xmlrpc\.php|wp-cron\.php|wp-config\.php|wp-content|wp-includes)(?:/|$)~i',$p);
    }
    private static function price($value): ?string {
        if (!is_string($value) || !preg_match('/\A[0-9]{1,18}(?:\.[0-9]{1,10})?\z/',$value)) return null;
        [$whole,$fraction]=array_pad(explode('.',$value),2,'');
        $fraction=rtrim($fraction,'0');
        return (ltrim($whole,'0')?:'0').($fraction===''?'':'.'.$fraction);
    }
    private static function testFrom(array $a): array {
        $name=$a['name']??null;$type=$a['type']??null;
        if(!is_string($name)||trim($name)===''||strlen($name)>100||!is_string($type)||(!in_array($type,self::TYPES,true)&&!isset(Journey::STEPS[$type])))throw new \InvalidArgumentException('Provide a test name and a supported assertion.');
        $clean=sanitize_text_field($name);if(trim($clean)==='')throw new \InvalidArgumentException('Provide a visible test name.');
        $t=['id'=>wp_generate_uuid4(),'name'=>$clean,'type'=>$type];
        if ($type==='woo_price' || $type==='woo_stock') {
            $id=$a['post_id']??null;
            if (!is_int($id) || $id<1) throw new \InvalidArgumentException('Enter a positive product or variation ID.');
            $t['post_id']=$id;
            if ($type==='woo_stock') {
                if (!in_array($a['status']??null,['instock','outofstock','onbackorder'],true))
                    throw new \InvalidArgumentException('Choose a WooCommerce stock status.');
                $t['expected_status']=$a['status'];
            } else {
                $price=self::price($a['expected']??null);
                if ($price===null) throw new \InvalidArgumentException('Use a nonnegative decimal price without currency or commas.');
                $t['expected_hash']=self::digest($price);
            }
        }elseif(isset(Journey::STEPS[$type])){
            if (!self::path($a['path']??null)) throw new \InvalidArgumentException('Enter a public test path.');
            $t['path']=$a['path'];
        }elseif($type==='visual_compare'){
            $limit=$a['basis_points']??null;
            if (!self::path($a['path']??null) || !is_int($limit) || $limit<0 || $limit>10000)
                throw new \InvalidArgumentException('Enter a public path and a percentage between 0 and 100.');
            $t['path']=$a['path'];
            $t['basis_points']=$limit;
        }elseif(str_starts_with($type,'http_')){
            $path=$a['path']??null;
            if(!self::path($path))throw new \InvalidArgumentException('Enter a same-site public path such as /locations/ (no query, encoded characters or admin endpoints).');
            $t['path']=$path;
            if($type==='http_status'){
                $status=$a['status']??null;
                if(!is_int($status)||$status<200||$status>599)throw new \InvalidArgumentException('Enter an expected HTTP code from 200 to 599.');
                $t['expected_status']=$status;
            }else{
                $needle=$a['expected']??null;
                if(!is_string($needle)||$needle===''||strlen($needle)>400)throw new \InvalidArgumentException('Enter a non-empty public text fragment, up to 400 bytes.');
                $t['needle']=$needle;
            }
        }elseif($type==='post_status'){
            $id=$a['post_id']??0;$status=$a['status']??null;
            if(!is_int($id)||$id<=0||!is_string($status)||!in_array($status,['publish','draft','private','pending','trash','missing'],true))throw new \InvalidArgumentException('Select a post ID and expected status.');
            $t['post_id']=$id;$t['expected_status']=$status;
        }else{
            $key=$a['key']??null;$expected=$a['expected']??null;
            if(!Telemetry::selector($key)||!is_string($expected)||strlen($expected)>400)throw new \InvalidArgumentException('Use a non-sensitive literal key and expected scalar text, up to 400 bytes.');
            $t['key']=$key;$t['expected_hash']=self::digest($expected);
            if($type==='post_meta_equals'){
                $id=$a['post_id']??0;
                if(!is_int($id)||$id<=0)throw new \InvalidArgumentException('Enter a positive post ID.');
                $t['post_id']=$id;
            }
        }
        return $t;
    }
    public static function create(array $a) {
        try{$t=self::testFrom($a);}catch(\InvalidArgumentException $e){return self::error($e->getMessage());}
        return StateLock::run('regression',static function()use($t){
            $tests=(array)get_option(self::TESTS,[]);
            if(count($tests)>=self::MAX_TESTS)return self::error('Test limit reached. Remove an existing test.',409);
            $tests[$t['id']]=$t;StateLock::put(self::TESTS,$tests);
            return self::status();
        });
    }
    public static function importVisual(string $id,array $input) {
        $allowed=self::executable();
        if (is_wp_error($allowed)) return $allowed;
        return StateLock::run('regression',static function()use($id,$input){
            $tests=get_option(self::TESTS,[]);
            $type=$tests[$id]['type']??'';
            if ($type!=='visual_compare' && !isset(Journey::STEPS[$type])) return self::error('Select a browser test.',404);
            if ((get_option(self::JOB,[])['status']??'')==='running') return self::error('Finish or cancel the active suite first.',409);
            try { $tests[$id]['visual']=$type==='visual_compare'?Visual::measurement($tests[$id],$input):Journey::measurement($tests[$id],$input); }
            catch (\InvalidArgumentException $e) { return self::error($e->getMessage()); }
            StateLock::put(self::TESTS,$tests);
            return self::status();
        });
    }
    public static function remove(string $id) {
        return StateLock::run('regression',static function()use($id){
            $tests=(array)get_option(self::TESTS,[]);
            if(!isset($tests[$id]))return self::error('Unknown test.',404);
            unset($tests[$id]);StateLock::put(self::TESTS,$tests);return self::status();
        });
    }
    public static function start(?array $changes=null) {
        $allowed=self::executable();if(is_wp_error($allowed))return $allowed;
        return StateLock::run('regression',static function()use($changes){
            $old=(array)get_option(self::JOB,[]);
            if(($old['status']??'')==='running'&&(int)$old['expires']>time())return self::error('Resume or cancel the active test run first.',409);
            $tests=(array)get_option(self::TESTS,[]);
            if(!$tests)return self::error('Create at least one assertion first.');
            $snap=get_option(Jobs::SNAP,[]);
            $ordered=$tests;
            $context=[];
            if ($changes!==null) {
                $plan=Changes::plan($changes);
                if (is_wp_error($plan)) return $plan;
                if ($plan['scan_id']!==($snap['id']??null)) return self::error('Scan changed. Retry analysis.',409);
                $first=array_fill_keys(array_column($plan['priority'],'id'),true);
                $ordered=[];
                foreach ($first as $id=>$_) if (isset($tests[$id])) $ordered[$id]=$tests[$id];
                $ordered+=$tests;
                $context=['git_head'=>$plan['head'],'git_base'=>$plan['base'],'prioritized'=>count($first),
                    'git_blockers'=>$plan['blockers'],'git_warnings'=>$plan['warnings']];
            }
            $job=$context+['id'=>wp_generate_uuid4(),'status'=>'running','created'=>time(),'expires'=>time()+self::RUN_TTL,'processed'=>0,'total'=>count($tests),'tests'=>array_values($ordered),'suite_version'=>self::version($tests),'scan_id'=>$snap['id']??null,'results'=>[]];
            StateLock::put(self::JOB,$job);return self::publicJob($job);
        });
    }
    public static function step(string $id) {
        $allowed=self::executable();if(is_wp_error($allowed))return $allowed;
        return StateLock::run('regression',static function()use($id){
            $j=(array)get_option(self::JOB,[]);
            if(($j['id']??'')!==$id||($j['status']??'')!=='running')return self::error('Unknown or completed test run.',409);
            if((int)$j['expires']<=time()){
                $j['status']='expired';unset($j['tests']);StateLock::put(self::JOB,$j);return $j;
            }
            if($j['processed']<$j['total']){
                $test=$j['tests'][$j['processed']];$start=microtime(true);
                try{$res=self::execute($test);}catch(\Throwable $e){$res=['status'=>'inconclusive','message'=>'Assertion could not be evaluated.'];}
                $j['results'][]=['id'=>$test['id'],'name'=>$test['name'],'type'=>$test['type'],'ms'=>(int)round((microtime(true)-$start)*1000)]+$res;
                $j['processed']++;
            }
            if($j['processed']===$j['total']){
                $j['status']='complete';$j['finished']=time();unset($j['tests']);
                $hist=(array)get_option(self::HISTORY,[]);$hist=array_values(array_filter($hist,static fn($old)=>$old['id']!==$j['id']));
                array_unshift($hist,$j);StateLock::put(self::HISTORY,array_slice($hist,0,self::MAX_HISTORY));
            }
            StateLock::put(self::JOB,$j);return self::publicJob($j);
        });
    }
    public static function cancel(string $id) {
        return StateLock::run('regression',static function()use($id){
            $j=(array)get_option(self::JOB,[]);
            if(($j['id']??'')!==$id||($j['status']??'')!=='running')return self::error('No active matching run.',409);
            $j['status']='cancelled';unset($j['tests']);StateLock::put(self::JOB,$j);return $j;
        });
    }
    private static function execute(array $t): array {
        $type=$t['type'];
        if (isset(Journey::STEPS[$type])) return Journey::evaluate($t);
        if ($type==='visual_compare') return Visual::evaluate($t);
        if ($type==='woo_stock' || $type==='woo_price') {
            if (!function_exists('wc_get_product')) return ['status'=>'inconclusive','message'=>'WooCommerce is unavailable.'];
            $product=wc_get_product($t['post_id']);
            if (!$product) return ['status'=>'fail','message'=>'Product or variation was not found.'];
            if ($type==='woo_stock') {
                $ok=$product->get_stock_status('edit')===$t['expected_status'];
            } else {
                if (!$product->is_type(['simple','variation']))
                    return ['status'=>'inconclusive','message'=>'Check the price of a simple product or individual variation.'];
                $price=self::price($product->get_price('edit'));
                if ($price===null) return ['status'=>'fail','message'=>'Product has no supported price.'];
                $ok=hash_equals($t['expected_hash'],self::digest($price));
            }
            return ['status'=>$ok?'pass':'fail','message'=>$ok?'Product matches the expectation.':'Product differs from the expectation.'];
        }
        if(str_starts_with($type,'http_')){
            if(!self::path($t['path']))return ['status'=>'inconclusive','message'=>'Path is no longer allowed.'];
            $url=home_url($t['path']);
            $home=wp_parse_url(home_url());$dest=wp_parse_url($url);
            if(!is_array($home)||!is_array($dest)||($dest['host']??'')!==($home['host']??'')||($dest['scheme']??'')!==($home['scheme']??'')||($dest['port']??null)!==($home['port']??null)||!in_array($dest['scheme']??'',['https','http'],true)||isset($dest['user'])||isset($dest['pass'])||isset($dest['query'])||isset($dest['fragment']))return ['status'=>'inconclusive','message'=>'Request destination did not pass same-site validation.'];
            $r=wp_safe_remote_get($url,['timeout'=>5,'redirection'=>0,'limit_response_size'=>self::MAX_BODY,'reject_unsafe_urls'=>true,'headers'=>['Accept'=>'text/html, application/xhtml+xml']]);
            if(is_wp_error($r))return ['status'=>'inconclusive','message'=>'Safe HTTP request failed. Private hosts, TLS errors and loopback restrictions are not bypassed.'];
            $status=(int)wp_remote_retrieve_response_code($r);
            if($type==='http_status')return ['status'=>$status===$t['expected_status']?'pass':'fail','message'=>"Expected HTTP {$t['expected_status']}; received $status."];
            if($status<200||$status>=300)return ['status'=>'inconclusive','message'=>"Received HTTP $status rather than a successful page."];
            $body=substr(wp_remote_retrieve_body($r),0,self::MAX_BODY);$found=str_contains($body,$t['needle']);
            if(!$found&&strlen($body)>=self::MAX_BODY)return ['status'=>'inconclusive','message'=>'Response reached the body limit; absence cannot be established.'];
            $ok=$type==='http_contains'?$found:!$found;
            return ['status'=>$ok?'pass':'fail','message'=>$found?'Configured public text was found.':'Configured public text was not found in the received body.'];
        }
        if($type==='post_status'){
            $post=get_post($t['post_id']);$actual=$post?$post->post_status:'missing';
            return ['status'=>$actual===$t['expected_status']?'pass':'fail','message'=>'Expected '.$t['expected_status'].'; found '.$actual.'.'];
        }
        if(!Telemetry::selector($t['key']))return ['status'=>'inconclusive','message'=>'Identifier is no longer allowed.'];
        if($type==='option_equals'){
            $missing=new \stdClass();$value=get_option($t['key'],$missing);
            if($value===$missing)return ['status'=>'fail','message'=>'Option does not exist.'];
        }else{
            if(!get_post($t['post_id'])||!metadata_exists('post',$t['post_id'],$t['key']))return ['status'=>'fail','message'=>'Post or metadata does not exist.'];
            $value=get_post_meta($t['post_id'],$t['key'],true);
        }
        if(!is_scalar($value))return ['status'=>'inconclusive','message'=>'Value is not scalar; structured values are not supported.'];
        $ok=hash_equals($t['expected_hash'],self::digest((string)$value));
        return ['status'=>$ok?'pass':'fail','message'=>$ok?'Scalar value matches the configured expectation.':'Scalar value differs from the configured expectation. No values were recorded.'];
    }

    /** Local AI handoff. Only fixed labels, counts and gate-generated diagnostics. */
    private static function brief(array $gate,array $results): string {
        $counts=array_count_values(array_column($results,'status'));
        $lines=[
            'Review this WordPress staging evidence. Suggest follow-up checks. Do not deploy.',
            'VibePort release gate: '.$gate['status'],
            'Configured: '.$gate['tests'].'. Evaluated: '.$gate['evaluated'].'.',
            'Passed: '.($counts['pass']??0).'. Failed: '.($counts['fail']??0).'. Inconclusive: '.($counts['inconclusive']??0).'.',
        ];
        foreach ($gate['reasons'] as $reason) $lines[]='Blocker: '.$reason;
        foreach ($gate['warnings'] as $warning) $lines[]='Limit: '.$warning;
        return implode("\n",$lines);
    }

    /** Initial release gate: evidence only; no automatic deployment or false safety guarantee. */
    public static function gate(): array { return self::gateWithRun()['gate']; }

    /** Keep the export rows bound to the exact history entry evaluated here. */
    public static function gateWithRun(): array {
        $tests=(array)get_option(self::TESTS,[]);$hist=(array)get_option(self::HISTORY,[]);$last=$hist[0]??null;
        $snap=get_option(Jobs::SNAP,[]);$reasons=[];
        if(!Telemetry::environment())$reasons[]='Gate evaluation is diagnostic only; execute tests on an eligible non-production site.';
        if(\VibePort\config()['paused'])$reasons[]='VibePort is paused.';
        if((get_option(Jobs::JOB,[])['status']??'')==='running')$reasons[]='A source scan is currently running.';
        if((get_option(self::JOB,[])['status']??'')==='running')$reasons[]='A regression suite is currently running.';
        if(!$snap)$reasons[]='No completed source snapshot.';
        elseif(($snap['parser']??'')!==Scanner::INDEX_VERSION)$reasons[]='Rebuild the source index after the parser upgrade.';
        elseif(time()-strtotime($snap['finished'])>3600)$reasons[]='Source snapshot is older than one hour.';
        if(!$tests)$reasons[]='No regression tests configured.';
        $visualExpiry=null; $visualCount=0;
        foreach ($tests as $test) {
            if ($test['type']==='visual_compare') $visualCount++;
            elseif (!isset(Journey::STEPS[$test['type']])) continue;
            $visualExpiry=min($visualExpiry??PHP_INT_MAX,Visual::expires($test));
            if (!Visual::current($test)) $reasons['visual']='A browser test needs fresh results for this site.';
        }
        $reasons=array_values($reasons);
        if(!$last)$reasons[]='No completed regression suite.';
        else{
            $reasons=array_merge($reasons,$last['git_blockers']??[]);
            if(time()-(int)$last['finished']>3600)$reasons[]='Last regression run is older than one hour.';
            if(($last['suite_version']??'')!==self::version($tests))$reasons[]='Test definitions changed after the last run.';
            if(($last['scan_id']??null)!==($snap['id']??null))$reasons[]='Source snapshot changed after the suite started.';
            if(count($last['results'])!==count($tests))$reasons[]='Suite did not evaluate every current test.';
            foreach($last['results'] as $r)if($r['status']!=='pass'){$reasons[]='One or more assertions failed or were inconclusive.';break;}
        }
        $warnings=['This gate evaluates captured evidence, not all possible regressions. Code and data may have changed since scanning/testing.'];
        $warnings=array_merge($warnings,$last['git_warnings']??[]);
        if($snap&&(!empty($snap['limited'])||!empty($snap['skips'])))$warnings[]='The source snapshot has excluded or capped coverage.';
        $gate=['status'=>$reasons?'blocked':'evidence_passed','reasons'=>$reasons,'warnings'=>$warnings,'scan_id'=>$snap['id']??null,'run_id'=>$last['id']??null,'tests'=>count($tests),'evaluated'=>count($last['results']??[])];
        $gate['can_validate']=Telemetry::environment() && !\VibePort\config()['paused'] && (bool)$tests &&
            (get_option(Jobs::JOB,[])['status']??'')!=='running' && (get_option(self::JOB,[])['status']??'')!=='running';
        $gate['visual_tests']=$visualCount;
        $gate['visual_expires']=$visualExpiry;
        $gate['brief']=self::brief($gate,$last['results']??[]);
        return ['gate'=>$gate,'run'=>$last];
    }
}
