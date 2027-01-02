<?php
if (!defined('VPS_DISPOSABLE_TEST')||VPS_DISPOSABLE_TEST!==true) exit;
require '/wordpress/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
use VibePort\Sentinel\{Jobs,Validation,Regression};
function verify7($ok,$name) {
    if (!$ok) throw new RuntimeException('FAILED '.$name);
    echo "PASS $name\n";
}
function ok7($v) {
    if (is_wp_error($v)) throw new RuntimeException($v->get_error_message());
    return $v;
}
function rest7($path,$args=[],$nonce=true) {
    $read=$path==='regression/compare';
    $r=new WP_REST_Request($read?'GET':'POST','/vibeport/v1/sentinel/'.$path);
    if ($nonce) $r->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
    if ($read) $r->set_query_params($args);
    else {
        $r->set_header('Content-Type','application/json');
        $r->set_body(wp_json_encode($args));
    }
    return rest_do_request($r);
}
function finish7($job) {
    for ($i=0;$i<300 && $job['phase']!=='complete';$i++) {
        $job=ok7(Validation::step($job['scan'],$job['run']));
    }
    if ($job['phase']!=='complete') throw new RuntimeException('Validation never finished');
    return $job;
}
wp_set_current_user(1);
ok7(activate_plugin('vibeport/vibeport.php'));
$dir=WP_CONTENT_DIR.'/mu-plugins';
if(!is_dir($dir)) mkdir($dir);
file_put_contents($dir.'/writer.php',<<<'SRC'
<?php
function save_hours(){update_option('studio_hours','secret-fixture');do_action('cycle_start');}
add_action('commit_hours','save_hours');
function prepare_hours(){do_action('commit_hours');}
add_action('prepare_hours','prepare_hours');
SRC);
file_put_contents($dir.'/dispatch.php',<<<'SRC'
<?php
function refresh_hours(){do_action('prepare_hours');}
add_action('cycle_start','refresh_hours');
do_action('prepare_hours');
function ghost(){ $deferred=function(){do_action('commit_hours');}; }
add_action('ignored','ghost');
SRC);
$deep="<?php function deep0(){delete_option('deep_target');}\n";
for($i=1;$i<=6;$i++){
    $prev=$i-1;
    $deep.="add_action('deep$i','deep$prev');function deep$i(){do_action('deep$i');}\n";
}
file_put_contents($dir.'/deep.php',$deep);
verify7(is_wp_error(Validation::start())&&!get_option(Jobs::JOB),'No tests means no scan');
wp_set_current_user(0);
verify7(rest7('validation')->get_status()>=400,'Anonymous validation denied');
wp_set_current_user(1);
verify7(rest7('validation',[],false)->get_status()>=400,'Nonce required');
verify7(rest7('validation/step',['scan'=>[]])->get_status()===400,'Malformed step rejected');
update_option('studio_hours','open');
$option=['name'=>'Hours','type'=>'option_equals','key'=>'studio_hours','expected'=>'open'];
ok7(Regression::create($option));
ok7(Regression::create(['name'=>'Post','type'=>'post_status','post_id'=>1,'status'=>'publish']));
$cfg=VibePort\config();$cfg['paused']=true;VibePort\put('config',$cfg);
verify7(is_wp_error(Validation::start()),'Pause prevents validation');
$cfg['paused']=false;VibePort\put('config',$cfg);
$job=rest7('validation')->get_data();
verify7($job['phase']==='scan'&&is_wp_error(Validation::start()),'Cannot replace a running scan');
$scan=$job['scan'];
while ($job['phase']==='scan') $job=rest7('validation/step',$job)->get_data();
verify7($job['phase']==='tests'&&$job['total']===2,'Fresh scan advances to full suite');
verify7(is_wp_error(Validation::step($scan,wp_generate_uuid4()))&&is_wp_error(Validation::start()),'Wrong run ID and concurrent validation rejected');
$first=finish7($job);
verify7($first['gate']['status']==='evidence_passed'&&$first['gate']['scan_id']===$scan&&$first['outcomes']['pass']===2,'Fresh complete passing evidence');
verify7(is_wp_error(Validation::step($scan,$job['run'])),'Completed job cannot be replayed');
$graph=ok7(Jobs::impact('option','studio_hours'))['graph'];
verify7($graph['status']==='ready'&&count($graph['roots'])===1,'Named writer root');
verify7(max(array_column($graph['edges'],'depth'))===3&&count(array_filter(array_column($graph['edges'],'revisited')))===1,'Cycle stops after three levels');
verify7(!in_array('ignored',array_column($graph['edges'],'hook'),true),'Nested closure excluded from owner traversal');
verify7(in_array('mu-plugins/dispatch.php',array_column($graph['edges'],'emitter'),true),'Cross-file emitter location');
$deep=ok7(Jobs::impact('option','deep_target'))['graph'];
verify7($deep['limited']&&count($deep['edges'])===4,'Deep chain reports bounded coverage');
verify7(!ok7(Jobs::impact('option','no_match'))['graph']['roots'],'No synthetic root on missing key');
$snap=get_option(Jobs::SNAP);$old=$snap;$old['parser']='tokens-3';update_option(Jobs::SNAP,$old,false);
verify7(Jobs::impact('option','studio_hours')['graph']['status']==='rescan'&&Regression::gate()['status']==='blocked','Parser upgrade requires a new scan');
update_option(Jobs::SNAP,$snap,false);
update_option('studio_hours','closed');
$second=finish7(ok7(Validation::start()));
verify7($second['gate']['status']==='blocked'&&$second['outcomes']['fail']===1,'Regression blocks fresh validation');
verify7(Jobs::status()['snapshot']['reused']>0 && Jobs::impact('option','studio_hours')['graph']===$graph,'Incremental scan preserves hook graph');
$a=$first['gate']['run_id'];$b=$second['gate']['run_id'];
$pair=['before'=>$a,'after'=>$b];
$diff=rest7('regression/compare',$pair)->get_data();
verify7($diff['same_suite']&&!$diff['same_scan']&&$diff['counts']['regressed']===1&&$diff['counts']['unchanged']===1,'Compare regression across scans');
verify7(!str_contains(wp_json_encode($diff),'studio_hours')&&!str_contains(wp_json_encode($diff),'closed'),'Comparison omits selectors and actual values');
verify7(rest7('regression/compare',$pair,false)->get_status()>=400,'Comparison nonce required');
verify7(is_wp_error(Validation::compare($b,$a))&&is_wp_error(Validation::compare($a,$a))&&is_wp_error(Validation::compare('missing',$b)),'Invalid chronology and evicted runs rejected');
update_option('studio_hours','open');
$third=finish7(ok7(Validation::start()));
$c=$third['gate']['run_id'];
verify7(Validation::compare($b,$c)['counts']['recovered']===1,'Recovery after a fix');
$history=get_option(Regression::HISTORY);
$history[0]['results']=array_reverse($history[0]['results']);
update_option(Regression::HISTORY,$history,false);
verify7(Validation::compare($b,$c)['counts']['recovered']===1,'Changed execution order preserves test identity');
ok7(Regression::remove(Regression::status()['tests'][0]['id']));
ok7(Regression::create($option));
$fourth=finish7(ok7(Validation::start()));
$diff=Validation::compare($c,$fourth['gate']['run_id']);
verify7(!$diff['same_suite']&&$diff['counts']['added']===1&&$diff['counts']['removed']===1,'Recreated test with same name remains distinct');
$cancel=ok7(Validation::start());ok7(Jobs::cancel($cancel['scan']));
verify7(is_wp_error(Validation::step($cancel['scan'],null)),'Cancelled scan does not launch tests');
file_put_contents($dir.'/class.php',<<<'SRC'
<?php
class Clinic {
    public static function save(){update_option('vps_hours','x');}
    public static function connect(){add_action('saved',[self::class,'save']);}
    public static function relay(){do_action('saved');}
    public static function later(){ $f=function(){delete_option('vps_later');}; }
}
add_action('relay',array(Clinic::class,'relay'));
add_action('other','Clinic::save');
add_action('unknown',[$dynamic,'save']);
add_action('later',['Clinic','later']);
SRC);
file_put_contents($dir.'/trigger.php',<<<'SRC'
<?php
do_action('relay');
get_option('vps_direct');
get_option('vps_fail');
SRC);
update_option('vps_hours','open');
update_option('vps_direct','open');
foreach (['vps_hours','vps_direct','vps_fail'] as $key) {
    ok7(Regression::create(['type'=>'option_equals','key'=>$key,'name'=>$key,'expected'=>'open']));
}
$run=finish7(ok7(Validation::start()));
$graph=ok7(Jobs::impact('option','vps_hours'))['graph'];
verify7($graph['roots'][0]['owner']==='clinic::save','Static writer retains class identity');
$hooks=array_column($graph['edges'],'depth','hook');
verify7(($hooks['saved']??0)===1 && ($hooks['relay']??0)===2 && ($hooks['other']??0)===1,'Self, class constant and string callbacks span two levels');
verify7(!isset($hooks['unknown'])&&!Jobs::impact('option','vps_later')['graph']['roots'],'Unknown objects and nested closures excluded');
$report=['schema'=>'vibeport-git-1','base'=>str_repeat('a',40),'head'=>str_repeat('b',40),
    'files'=>[['change'=>'M','path'=>'mu-plugins/trigger.php','hash'=>hash_file('sha256',$dir.'/trigger.php')]]];
$plan=ok7(VibePort\Sentinel\Changes::plan($report));
verify7(array_column($plan['priority'],'name')===['vps_fail','vps_direct','vps_hours'],'Prior failure first in direct tier followed by indirect match');
verify7($plan['priority'][2]['depth']===2&&$plan['priority'][2]['hook']==='relay','Indirect match reports registration chain depth and trigger');
$job=ok7(Regression::start($report));
while($job['status']==='running') $job=ok7(Regression::step($job['id']));
verify7(array_slice(array_column($job['results'],'name'),0,3)===array_column($plan['priority'],'name')&&count(array_unique(array_column($job['results'],'id')))===5,'Plan order preserved with all tests exactly once');
$report['files'][0]['hash']=str_repeat('0',64);
verify7(!ok7(VibePort\Sentinel\Changes::plan($report))['priority'],'No inferred tests for mismatched content');
foreach (Regression::status()['tests'] as $test) ok7(Regression::remove($test['id']));
$visual=['type'=>'visual_compare','name'=>'Home','path'=>'/','basis_points'=>200];
verify7(is_wp_error(Regression::create(['path'=>'/wp-admin/']+$visual)) && is_wp_error(Regression::create(['basis_points'=>-1]+$visual)),'Visual path and threshold validated');
$vid=ok7(Regression::create($visual))['tests'][0]['id'];
$path='regression/tests/'.$vid.'/visual';
$input=['schema'=>'vibeport-visual-1','page'=>home_url('/'),'captured'=>time()-100,
    'baseline'=>str_repeat('c',64),'devices'=>array_map(static fn($width)=>['width'=>$width,'pixels'=>10000,'changed'=>200,'overflow'=>0],[390,820,1440])];
function run9() {
    $j=ok7(Regression::start());
    while($j['status']==='running')$j=ok7(Regression::step($j['id']));
    return array_column($j['results'],'status');
}
verify7(run9()===['inconclusive'],'Missing comparison cannot pass');
verify7(rest7($path,$input,false)->get_status()>=400,'Visual import requires nonce');
verify7(rest7($path,['page'=>'https://other.invalid/']+$input)->get_status()===400,'Wrong site rejected');
verify7(rest7($path,['captured'=>time()-3601]+$input)->get_status()===400,'Stale comparison rejected');
verify7(rest7($path,['devices'=>array_slice($input['devices'],1)]+$input)->get_status()===400,'Incomplete widths rejected');
verify7(rest7($path,['extra'=>str_repeat('a',4097)]+$input)->get_status()===413,'Large comparison rejected');
verify7(rest7($path,$input)->get_status()===200 && run9()===['pass'] && Regression::gate()['status']==='evidence_passed','Threshold inclusive and fresh visual pass');
verify7(rest7($path,$input)->get_status()===400,'Duplicate measurement rejected');
$input['captured']++;
verify7(rest7($path,['baseline'=>str_repeat('d',64)]+$input)->get_status()===400,'Pinned baseline cannot be replaced');
$input['devices'][1]['overflow']=1;
ok7(Regression::importVisual($vid,$input));
verify7(Regression::gate()['status']==='blocked' && run9()===['fail'],'Replacement invalidates old evidence and overflow fails');
$input['captured']++;$input['devices'][1]['overflow']=0;$input['devices'][2]['changed']=201;
ok7(Regression::importVisual($vid,$input));
verify7(run9()===['fail'],'One viewport over budget fails suite');
$input['captured']++;$input['devices'][2]['changed']=0;
ok7(Regression::importVisual($vid,$input));
verify7(run9()===['pass'],'Fresh matching comparison recovers');
$tests=get_option(Regression::TESTS);$tests[$vid]['visual']['captured']=time()-3601;
update_option(Regression::TESTS,$tests,false);
verify7(Regression::gate()['status']==='blocked'&&run9()===['inconclusive'],'Expired measurement invalidates a passing run');
ok7(Regression::remove($vid));
$woo=['type'=>'woo_price','name'=>'Product','post_id'=>1,'expected'=>'12.900'];
verify7(is_wp_error(Regression::create(['expected'=>'1e3']+$woo))&&is_wp_error(Regression::create(['type'=>'woo_stock','status'=>'invalid']+$woo)),'Invalid price and stock status rejected');
ok7(Regression::create($woo));
ok7(Regression::create(['type'=>'woo_stock','status'=>'instock']+$woo));
verify7(run9()===['inconclusive','inconclusive']&&!str_contains(wp_json_encode(Regression::status()),'12.900'),'Missing WooCommerce is inconclusive and price is private');
foreach (Regression::status()['tests'] as $test) ok7(Regression::remove($test['id']));
$cart=ok7(Regression::create(['name'=>'Private store client','type'=>'journey_cart','path'=>'/store/']))['tests'][0]['id'];
$form=ok7(Regression::create(['name'=>'Private mail client','type'=>'journey_form','path'=>'/form/']))['tests'][1]['id'];
$e=['page'=>home_url('/store/'),'captured'=>time()-30,'schema'=>'vibeport-journey-1','type'=>'journey_cart',
    'steps'=>['product'=>true,'cart'=>true,'checkout'=>true]];
verify7(run9()===['inconclusive','inconclusive'],'Missing browser evidence cannot pass');
verify7(is_wp_error(Regression::importVisual($form,$e)),'Reject mismatched journey');
verify7(is_wp_error(Regression::importVisual($cart,['page'=>home_url('/other/')]+$e)),'Reject mismatched page');
verify7(is_wp_error(Regression::importVisual($cart,['steps'=>['product'=>true,'cart'=>true]]+$e)),'Reject incomplete browser results');
ok7(Regression::importVisual($cart,$e));
$e['page']=home_url('/form/'); $e['type']='journey_form'; $e['steps']=['required'=>true,'accepted'=>false];
ok7(Regression::importVisual($form,$e));
verify7(run9()===['pass','fail']&&Regression::gate()['status']==='blocked','Failed submission blocks release');
$html=ok7(VibePort\Sentinel\Report::export())['html'];
verify7(str_contains($html,'Release blocked')&&!str_contains($html,'Private')&&!str_contains($html,'/store/')&&!str_contains($html,$cart),'Report redacts client identifiers');
$e['captured']++;$e['steps']['accepted']=true;
ok7(Regression::importVisual($form,$e));
verify7(run9()===['pass','pass'] && str_contains(ok7(VibePort\Sentinel\Report::export())['html'],'Evidence passed'),'Both browser tests recover');
verify7(Regression::gate()['visual_expires']<time()+3600,'Browser evidence bounds signing expiry');
verify7(is_wp_error(Regression::importVisual($form,$e)),'Reject replayed browser result');
$e['captured']++;$e['steps']['accepted']=false;
ok7(Regression::importVisual($form,$e));
$gate=Regression::gate();
verify7($gate['status']==='blocked' && in_array('Test definitions changed after the last run.',$gate['reasons'],true),'New failed browser evidence blocks an earlier pass before rerunning');
$html=ok7(VibePort\Sentinel\Report::export())['html'];
verify7(str_contains($html,'Release blocked')&&!str_contains($html,'Evidence passed'),'Export cannot reuse a pass after a new failed measurement');
verify7(run9()===['pass','fail']&&Regression::gate()['status']==='blocked','Rerun evaluates the replacement evidence');
foreach (['blocks','variable','wpforms','navigation'] as $slug) {
    $type='journey_'.$slug;
    $saved=ok7(Regression::create(['name'=>'New check','type'=>$type,'path'=>'/fixture/']));
    $id=end($saved['tests'])['id'];
    $input=['schema'=>'vibeport-journey-1','type'=>$type,'captured'=>time()-25,'page'=>home_url('/fixture/'),
        'steps'=>array_fill_keys(VibePort\Sentinel\Journey::STEPS[$type],true)];
    verify7(is_wp_error(Regression::importVisual($id,['steps'=>['javascript'=>true]]+$input)),'Reject incomplete '.$type);
    ok7(Regression::importVisual($id,$input));
    verify7(run9()[2]==='pass','Evaluate '.$type);
    $input['steps']['javascript']=false; $input['captured']++;
    ok7(Regression::importVisual($id,$input));
    verify7(run9()[2]==='fail','Script failure blocks '.$type);
    ok7(Regression::remove($id));
}
use VibePort\Sentinel\Schedule;
verify7(rest7('regression/schedule',['interval'=>'hourly'],false)->get_status()>=400,'Scheduling requires a nonce');
verify7(is_wp_error(Schedule::configure('minute')),'Disallow nonstandard schedule');
verify7(rest7('regression/schedule',['interval'=>'hourly'])->get_status()===200 && Schedule::status()['next']>time(),'Enable scheduled suite');
do_action(Schedule::HOOK);
verify7(Schedule::status()['outcome']==='failed','Scheduled suite detects failing result');
$active=ok7(Regression::start());
do_action(Schedule::HOOK);
verify7(Schedule::status()['outcome']==='skipped' && Regression::status()['job']['id']===$active['id'],'Do not take over manual run');
ok7(Regression::cancel($active['id']));
$e['captured']++;$e['steps']['accepted']=true;
ok7(Regression::importVisual($form,$e));
do_action(Schedule::HOOK);
verify7(Schedule::status()['outcome']==='passed','Scheduled suite detects recovery');
ok7(Schedule::configure('off'));
verify7(!wp_next_scheduled(Schedule::HOOK)&&!wp_next_scheduled(Schedule::CONTINUE),'Disable recurring and continuation jobs');
$startScheduled=static function(){
    ok7(Schedule::configure('hourly'));
    $job=ok7(Regression::start());
    update_option(Schedule::KEY,['interval'=>'hourly','job'=>$job['id'],'outcome'=>'running']);
};
$startScheduled();
$cfg=VibePort\config();$cfg['paused']=true;VibePort\put('config',$cfg);
Schedule::resume();
verify7(Schedule::status()['outcome']==='paused' && Regression::status()['job']['status']==='cancelled','Pause between ticks releases the scheduled run');
$cfg['paused']=false;VibePort\put('config',$cfg);
$startScheduled();
VibePort\Sentinel\StateLock::run('regression',static function(){ Schedule::clear(); });
Schedule::recover();
verify7(Regression::status()['job']['status']==='cancelled' && Schedule::status()['interval']==='off','Recover cancellation after busy regression lock on deactivation');
$startScheduled();
VibePort\Sentinel\StateLock::run('schedule',static function(){ Schedule::clear(); });
Schedule::recover();
verify7(Regression::status()['job']['status']==='cancelled' && !wp_next_scheduled(Schedule::HOOK),'Recover deactivation after busy scheduler');
$startScheduled();
$blockCron=static fn($pre,$event)=>$event->hook===Schedule::CONTINUE?new WP_Error('test','Disabled'):$pre;
add_filter('pre_schedule_event',$blockCron,10,2);
$slow=static function($value){static $once=true;if ($once){$once=false;sleep(5);}return $value;};
$job=get_option(Regression::JOB);
$job['tests'][]=$job['tests'][0];$job['total']++;
update_option(Regression::JOB,$job);
add_filter('option_'.Regression::JOB,$slow);
Schedule::resume();
remove_filter('option_'.Regression::JOB,$slow);
remove_filter('pre_schedule_event',$blockCron,10);
verify7(Schedule::status()['outcome']==='interrupted' && Regression::status()['job']['status']==='cancelled','Failed WP-Cron continuation frees run');
ok7(Schedule::configure('off'));
echo "STAGING VALIDATION PASSED\n";
