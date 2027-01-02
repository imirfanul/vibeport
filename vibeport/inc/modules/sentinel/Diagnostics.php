<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Correlate a completed run with its own index. Only the allowlisted summary can leave the site. */
final class Diagnostics {
    private const GUIDANCE=[
        'journey_cart'=>'Check the product, classic cart and checkout templates on the disposable store.',
        'journey_blocks'=>'Check the product, block pages and Store API responses.',
        'journey_variable'=>'Check variation availability and block cart selections.',
        'journey_wpforms'=>'Check required fields, confirmation message and script errors.',
        'journey_navigation'=>'Check internal navigation links, search indexing and page scripts.',
        'journey_form'=>'Check required field validation and the Contact Form 7 response on the disposable site.',
        'woo_price'=>'Check the product or variation ID, active price, sale dates and store currency.',
        'woo_stock'=>'Check the product stock status, inventory settings and backorders.',
        'visual_compare'=>'Review the three local diff images, overflow, fonts and baseline selection.',
        'http_status'=>'Check the public route, redirects and publication status. Repeat the request without authentication.',
        'http_contains'=>'Check template selection, content visibility and cached output. Verify the expected text in the public response.',
        'http_absent'=>'Check stale templates, reused blocks and page caches for the obsolete text.',
        'post_status'=>'Review the post lifecycle, scheduled publication and recent imports for this post.',
        'option_equals'=>'Reproduce a settings save on staging. Check sanitization and later callbacks that write or delete this option.',
        'post_meta_equals'=>'Check the post ID, field mapping and save callbacks. Verify the value after a second request.',
    ];

    /** Bounded source lookup. An emitter and registered callback suggest a possible execution path. */
    private static function sources(array $snap,array $test): array {
        global $wpdb;
        $table=Store::table();
        $kind=$test['type']==='option_equals'?'option':'post-meta';
        $key=$test['key'];
        $where='(kind=%s AND symbol_hash=%s)';
        $args=[$snap['id'],$kind,hash('sha256',$key)];
        if ($kind==='post-meta') {
            $aliases=[$key];
            foreach ($snap['acf']['fields']??[] as $field) {
                if ($field['name']===$key && count($aliases)<12) $aliases[]=$field['key'];
            }
            $where.=" OR (kind='acf' AND symbol_hash IN (".implode(',',array_fill(0,count($aliases),'%s')).'))';
            foreach ($aliases as $alias) $args[]=hash('sha256',$alias);
        }
        $sql="SELECT file,line,api,operation,callback_name,kind FROM $table
              WHERE scan_id=%s AND ($where) AND operation IN ('write','delete') ORDER BY id LIMIT 9";
        $rows=$wpdb->get_results($wpdb->prepare($sql,$args),ARRAY_A);
        if ($wpdb->last_error) throw new \RuntimeException('Index unavailable');
        $paths=[]; $limited=count($rows)>8;
        foreach (array_slice($rows,0,8) as $row) {
            $callback=$row['callback_name'];
            unset($row['callback_name']);
            $row['hooks']=[];
            if ($callback!=='') {
                $sql="SELECT h.symbol AS hook,h.file,h.line,e.file AS emitter,e.line AS emitter_line
                      FROM $table h LEFT JOIN $table e ON e.scan_id=h.scan_id AND e.kind='hook'
                      AND e.symbol_hash=h.symbol_hash AND e.operation='emit'
                      WHERE h.scan_id=%s AND h.kind='hook' AND h.operation='subscribe'
                      AND h.symbol<>'' AND h.callback_name=%s ORDER BY h.id,e.id LIMIT 4";
                $hooks=$wpdb->get_results($wpdb->prepare($sql,$snap['id'],$callback),ARRAY_A);
                if ($wpdb->last_error) throw new \RuntimeException('Index unavailable');
                $limited=$limited||count($hooks)>3;
                $row['hooks']=array_slice($hooks,0,3);
            }
            $paths[]=$row;
        }
        return [$paths,$limited];
    }

    private static function traces(int $from,int $to): array {
        $writes=[];
        foreach (Telemetry::status()['sessions'] as $session) {
            if ($session['created']>$to || $session['expires']<$from) continue;
            $hist=Telemetry::history($session['id']);
            if (is_wp_error($hist)) continue;
            foreach ($hist['requests'] as $request) {
                if ($request['created']<$from || $request['created']>$to) continue;
                foreach ($request['events'] as $event) {
                    if (!in_array($event['kind'],['option','post_meta'],true)) continue;
                    $writes[$event['kind']][$event['selector']][]=[
                        'operation'=>$event['operation'],'file'=>$event['file'],'line'=>$event['line']
                    ];
                }
            }
        }
        return $writes;
    }

    public static function report(): array {
        $gate=Regression::gate();
        $history=(array)get_option(Regression::HISTORY,[]);
        $tests=(array)get_option(Regression::TESTS,[]);
        $snap=get_option(Jobs::SNAP,[]);
        $last=$history[0]??[];
        $state=match(true) {
            !$last=>'no_run',
            !$snap || ($snap['parser']??'')!==Scanner::INDEX_VERSION=>'rescan',
            $last['id']!==$gate['run_id'] || $last['scan_id']!==$snap['id'] ||
                $last['suite_version']!==Regression::version($tests)=>'changed',
            (get_option(Jobs::JOB,[])['status']??'')==='running' ||
                (get_option(Regression::JOB,[])['status']??'')==='running'=>'running',
            time()-$last['finished']>3600 || time()-strtotime($snap['finished'])>3600=>'stale',
            default=>'current'
        };
        $previous=[];
        foreach (array_slice($history,1) as $older) {
            if ($older['suite_version']===$last['suite_version']) {
                $previous=array_column($older['results'],'status','id');
                break;
            }
        }
        $results=$last['results']??[];
        $totals=['pass'=>0,'fail'=>0,'inconclusive'=>0];
        $findings=[]; $safe=[]; $writes=null; $lookups=0;
        foreach ($results as $index=>$result) {
            $status=$result['status'];
            $type=$result['type'];
            if (!isset($totals[$status],self::GUIDANCE[$type])) continue;
            $totals[$status]++;
            if ($status==='pass') continue;
            $test=$tests[$result['id']]??null;
            $refs=[]; $observed=[]; $limited=false;
            $lookup='not_applicable';
            if (in_array($type,['option_equals','post_meta_equals'],true)) {
                $lookup='unavailable';
                if ($state==='current' && $test && Telemetry::selector($test['key']??null)) {
                    if (++$lookups<=8) {
                        try {
                            [$refs,$limited]=self::sources($snap,$test);
                            $lookup=$limited?'partial':'searched';
                            $writes??=self::traces(strtotime($snap['finished']),$last['finished']);
                            $kind=$type==='option_equals'?'option':'post_meta';
                            $observed=$writes[$kind][$test['key']]??[];
                        } catch (\Throwable $e) { $lookup='unavailable'; }
                    } else $lookup='budget';
                }
            }
            $before=$previous[$result['id']]??null;
            $trend=match(true) {
                $before==='pass'=>'previously_passed',
                $before===$status=>'repeated',
                default=>'no_comparable_result'
            };
            $guidance=$status==='inconclusive'?
                'Resolve the test limitation before changing site content. Check connectivity, response limits or the expected data type.':
                self::GUIDANCE[$type];
            if (count($refs)>1) $guidance.=' Compare the execution order of the possible writers.';
            $item=['position'=>$index+1,'type'=>$type,'outcome'=>$status,'trend'=>$trend,
                'lookup'=>$lookup,'possible_writers'=>count($refs),'observed_key_events'=>count($observed),
                'hook_links'=>array_sum(array_map(static fn($r)=>count($r['hooks']),$refs)),
                'next_check'=>$guidance];
            $safe[]=$item;
            $findings[]=$item+['name'=>$result['name'],'detail'=>$result['message'],
                'sources'=>$refs,'events'=>array_slice($observed,0,5)];
        }
        // Keep arbitrary test names, messages, raw gate reasons, paths and identifiers local.
        $summary=['gate'=>$gate['status'],'evidence'=>$state,'results'=>$totals,
            'blocker_count'=>count($gate['reasons']),'warning_count'=>count($gate['warnings']),
            'git_review_required'=>!empty($last['git_blockers']),'scan_limited'=>!empty($snap['limited'])||!empty($snap['skips']),
            'findings'=>$safe,'limits'=>'Static references and same-key events are leads only. Events do not identify a post or prove causation. A passing suite covers configured tests only.'];
        return ['summary'=>$summary,'findings'=>$findings,'reasons'=>$gate['reasons'],'warnings'=>$gate['warnings'],
            'ready'=>self::providerReady(),'revision'=>hash('sha256',\VibePort\json([$gate['run_id'],$gate['scan_id'],$summary]))];
    }

    private static function providerReady(): bool {
        return Telemetry::environment() && \VibePort\ai_ready() && \VibePort\secure_request() &&
            !\VibePort\config()['paused'] && \VibePort\license_permits('sentinel_diagnostics');
    }

    public static function explain(array $request) {
        if (!Admin::allowed() || ($request['confirm']??false)!==true || !self::providerReady())
            return new \WP_Error('vps_consent','Confirm a configured, non-production AI review first.',['status'=>403]);
        $report=self::report();
        if (($request['revision']??null)!==$report['revision'] || $report['summary']['evidence']!=='current')
            return new \WP_Error('vps_changed','Refresh diagnostics and review the current evidence first.',['status'=>409]);
        try { \VibePort\limit('sentinel_explain'.\VibePort\uid(),3); }
        catch (\RuntimeException $e) { return new \WP_Error('vps_limit','Wait one minute before another review.',['status'=>429]); }
        $prompt='Review this WordPress staging report. Cite test positions. Separate observed results, hypotheses, and the next verification steps. Never invent names, source details or causes. Do not recommend deployment or automatic changes. Use concise plain text. ' . \VibePort\json($report['summary']);
        $response=wp_safe_remote_post('https://api.openai.com/v1/responses',[
            'timeout'=>45,'redirection'=>0,'limit_response_size'=>150000,
            'headers'=>['Content-Type'=>'application/json','Authorization'=>'Bearer '.VIBEPORT_OPENAI_KEY],
            'body'=>\VibePort\json(['model'=>VIBEPORT_OPENAI_MODEL,'input'=>$prompt,'store'=>false,'max_output_tokens'=>1800])
        ]);
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response)===200) {
            $body=json_decode(wp_remote_retrieve_body($response),true);
            if (($body['status']??null)==='completed' && is_array($body['output']??null)) {
                foreach ($body['output'] as $output) foreach ((array)($output['content']??[]) as $part) {
                    if (($part['type']??'')==='output_text' && is_string($part['text']??null) && trim($part['text'])!=='')
                        return ['text'=>\VibePort\cut(trim($part['text']),6000),'revision'=>$report['revision']];
                }
            }
        }
        return new \WP_Error('vps_ai','No completed explanation received. Check the provider settings or use the local findings.',['status'=>502]);
    }
}
