<?php
if (!defined('VPS_DISPOSABLE_TEST')||VPS_DISPOSABLE_TEST!==true) exit;
use VibePort\Sentinel\{Jobs,Regression,Diagnostics,Telemetry};
function check6($v,$label) {
    if (!$v) throw new RuntimeException('FAILED '.$label);
    echo "PASS $label\n";
}
function route6($body=null,$nonce=true) {
    $r=new WP_REST_Request($body===null?'GET':'POST','/vibeport/v1/sentinel/diagnostics'.($body===null?'':'/explain'));
    if ($nonce) $r->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
    if ($body!==null) {
        $r->set_header('content-type','application/json');
        $r->set_body(wp_json_encode($body));
    }
    return rest_do_request($r);
}
Telemetry::stop();
$j=Regression::start();$j=Regression::step($j['id']);
check6($j['results'][0]['status']==='fail','Staging write triggered an assertion failure');
wp_set_current_user(0);
check6(route6()->get_status()>=400,'Anonymous diagnostics denied');
wp_set_current_user(1);
check6(route6(null,false)->get_status()>=400,'Admin REST requires a nonce');
$d=route6()->get_data();$f=$d['findings'][0];
check6($d['summary']['evidence']==='current'&&$f['trend']==='previously_passed','Previous pass detected with same suite');
check6($f['possible_writers']===2&&$f['hook_links']===1,'Two possible writes and one named callback, excluding nested closure');
$hook=$f['sources'][0]['hooks'][0];
check6($hook['hook']==='clinic_saved'&&$hook['file']==='mu-plugins/clinic-register.php'&&$hook['emitter']==='mu-plugins/clinic-writer.php','Cross-file hook evidence');
check6($f['observed_key_events']===1&&$f['events'][0]['file']==='mu-plugins/clinic-writer.php','Observed same-key writes separate from static candidates');
check6(!preg_match('/clinic|marker|Private test|\.php|mu-plugins/',wp_json_encode($d['summary'])),'Redacted output omits private identifiers and values');
check6(!$d['ready'],'AI unavailable without provider configuration');
$_SERVER['HTTPS']='on';
define('VIBEPORT_OPENAI_KEY','fixture-credential-only');
define('VIBEPORT_OPENAI_MODEL','fixture-model');
$sent=0;$bad=false;
add_filter('pre_http_request',static function($pre,$args,$url)use(&$sent,&$bad) {
    if ($url!=='https://api.openai.com/v1/responses') return $pre;
    $sent++;
    $body=json_decode($args['body'],true);
    check6($body['store']===false&&$args['redirection']===0&&!preg_match('/clinic|marker|Private test|\.php|mu-plugins|injected-text/',$args['body']),'Provider receives only server-generated redacted evidence');
    if ($bad) return new WP_Error('mock','private-provider-error');
    return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>'Review test 1.']]]]])];
},10,3);
$body=['revision'=>$d['revision'],'confirm'=>true,'prompt'=>'injected-text'];
check6(route6(['revision'=>$d['revision']])->get_status()===403 && !$sent,'No provider call without explicit consent');
check6(route6(['revision'=>'outdated','confirm'=>true])->get_status()===409 && !$sent,'Changed evidence requires a new preview');
check6(route6($body)->get_data()['text']==='Review test 1.'&&$sent===1,'Explicit mocked explanation succeeds');
$bad=true;
$e=route6($body);
check6($e->get_status()===502&&!str_contains(wp_json_encode($e->get_data()),'private-provider-error'),'Provider errors stay private');
$snap=get_option(Jobs::SNAP);
$older=$snap;$older['finished']=gmdate('c',time()-7200);update_option(Jobs::SNAP,$older,false);
$report=Diagnostics::report();
check6($report['summary']['evidence']==='stale'&&!$report['findings'][0]['sources']&&route6($body)->get_status()===409,'Stale scans suppress source links and AI');
$older['id']=wp_generate_uuid4();update_option(Jobs::SNAP,$older,false);
check6(Diagnostics::report()['summary']['evidence']==='changed','Mismatched run and scan rejected');
update_option(Jobs::SNAP,$snap,false);
[$id,$token]=VibePort\new_key('Test client');
[$second,$other]=VibePort\new_key('Another client',true);
file_put_contents('/tmp/vp-diagnostics-clients',wp_json_encode([$token,$other]));
echo "DIAGNOSTICS PASSED\n";
