<?php
// Run only against a fresh, disposable WordPress install using sentinel-runtime-tests.mjs.
if(!defined('VPS_DISPOSABLE_TEST')||VPS_DISPOSABLE_TEST!==true)exit('Disposable test runner required.');
require '/wordpress/wp-load.php';
wp_set_current_user(1);
use VibePort\Sentinel\Telemetry;
use VibePort\Sentinel\Regression;
use VibePort\Sentinel\Jobs;
use VibePort\Sentinel\Manifest;
function verify4($ok,$message){if(!$ok)throw new RuntimeException('FAILED '.$message);echo "PASS $message\n";}
function checked4($r){if(is_wp_error($r))throw new RuntimeException($r->get_error_message());return $r;}
$session=Telemetry::status()['sessions'][0];
$history=checked4(Telemetry::history($session['id']));
verify4(count($history['requests'])===1,'Only initiating administrator request recorded');
$row=$history['requests'][0];$events=$row['events'];
verify4($row['count']===80&&$row['dropped']>0,'Trace event budget and dropped counter');
verify4(in_array('sentinel_test_hook',array_column($events,'selector'),true),'Selected hook entry recorded');
verify4(in_array('sentinel_test_filter',array_column($events,'selector'),true),'Selected filter entry recorded');
verify4(count(array_filter($events,static fn($e)=>$e['kind']==='option'&&$e['selector']==='sentinel_test_option'))>=1,'Successful selected option write recorded');
verify4(count(array_filter($events,static fn($e)=>$e['kind']==='post_meta'&&$e['selector']==='sentinel_test_meta'))>=1,'Successful selected post meta write recorded');
verify4(!str_contains(wp_json_encode($history),'private-marker')&&!str_contains(wp_json_encode($history),'unselected_option'),'No values or unselected keys in trace history');
verify4(count(array_filter($events,static fn($e)=>str_contains($e['file'],'mu-plugins/sentinel-runtime-probe.php')))>=1,'Best-effort source origin from MU fixture');
$stopped=checked4(Telemetry::stop());
verify4($stopped['active']===null&&$stopped['sessions'][0]['state']==='stopped','Trace can be stopped');
verify4(is_wp_error(Telemetry::start(['hooks'=>['password_reset_token']])),'Sensitive selector blocked');
$cfg=VibePort\config();$cfg['paused']=true;VibePort\put('config',$cfg);
verify4(is_wp_error(Telemetry::start(['hooks'=>['save_post']])),'Pause blocks new trace');
verify4(is_wp_error(Regression::start()),'Pause blocks regression runs');
$cfg['paused']=false;VibePort\put('config',$cfg);
verify4(Regression::gate()['status']==='blocked','Gate blocks without scan and tests');
foreach(['//outside.example/path','/wp-admin/','/a%2fb/','/a?test=1','/a/../x','https://outside.example/','/wp-json/']as $path)
    verify4(is_wp_error(Regression::create(['name'=>'Unsafe','type'=>'http_status','path'=>$path,'status'=>200])),'Reject unsafe HTTP test path '.$path);
verify4(is_wp_error(Regression::create(['name'=>'Sensitive','type'=>'option_equals','key'=>'api_key','expected'=>'x'])),'Reject sensitive value assertion');
update_option('sentinel_release_option','qa-scalar-X71');
update_post_meta(1,'sentinel_release_meta','qa-meta-P82');
$tests=[
 ['name'=>'Deleted URL should be missing','type'=>'http_status','path'=>'/doctor-removed/','status'=>404],
 ['name'=>'Office hours visible','type'=>'http_contains','path'=>'/location/','expected'=>'Mon 9–5'],
 ['name'=>'Old doctor absent','type'=>'http_absent','path'=>'/location/','expected'=>'Old doctor'],
 ['name'=>'Option persisted','type'=>'option_equals','key'=>'sentinel_release_option','expected'=>'qa-scalar-X71'],
 ['name'=>'Post metadata persisted','type'=>'post_meta_equals','post_id'=>1,'key'=>'sentinel_release_meta','expected'=>'qa-meta-P82'],
 ['name'=>'Post remains published','type'=>'post_status','post_id'=>1,'status'=>'publish']
];
foreach($tests as $test)checked4(Regression::create($test));
$state=Regression::status();
verify4(count($state['tests'])===6&&!str_contains(wp_json_encode($state),'expected_hash')&&!str_contains(wp_json_encode($state),'"needle"'),'Stored expectations not disclosed through status');
$scan=checked4(Jobs::start(true));
for($n=0;$n<250&&$scan['status']==='running';$n++)$scan=checked4(Jobs::step($scan['id']));
verify4($scan['status']==='complete','Baseline source scan complete');
$manifest=checked4(Manifest::export());
verify4(count($manifest['files'])>2&&isset($manifest['files'][0]['hash']),'Portable file manifest exported');
$same=checked4(Manifest::compare($manifest));
verify4($same['status']==='no_indexed_differences','Identical snapshot manifests compare cleanly');
$baseline=$manifest;
array_shift($baseline['files']);
$baseline['files'][0]['hash']=str_repeat('0',64);
$baseline['files'][]=['path'=>'plugins/missing/legacy.php','hash'=>str_repeat('1',64),'references'=>1,'truncated'=>false];
$diff=checked4(Manifest::compare($baseline));
verify4($diff['summary']['files_added']===1&&$diff['summary']['files_changed']===1&&$diff['summary']['files_missing']===1,'Manifest identifies added changed and missing files');
$bad=$manifest;$bad['files'][]=$bad['files'][0];
verify4(is_wp_error(Manifest::compare($bad)),'Duplicate manifest path rejected');
$bad=$manifest;$bad['files'][0]['path']='plugins/../wp-config.php';
verify4(is_wp_error(Manifest::compare($bad)),'Traversal manifest path rejected');
$saved=get_option(Jobs::SNAP);$withAcf=$saved;
$withAcf['acf']['available']=true;$withAcf['acf']['fields']=[['key'=>'field_hours','name'=>'hours','type'=>'text','parent'=>'','group'=>'Fixture']];
update_option(Jobs::SNAP,$withAcf,false);
$acfBase=checked4(Manifest::export());$acfBase['fields'][0]['type']='number';
$acfDiff=checked4(Manifest::compare($acfBase));
verify4($acfDiff['summary']['fields_changed']===1,'Manifest compares captured ACF field definitions');
update_option(Jobs::SNAP,$saved,false);

$mocked=0;$big=false;
add_filter('pre_http_request',static function($pre,$args,$url)use(&$mocked,&$big){
    if(!str_starts_with($url,home_url()))return $pre;
    if(!in_array($url,[home_url('/doctor-removed/'),home_url('/location/')],true))return $pre;
    if($args['redirection']!==0||$args['timeout']!==5||$args['limit_response_size']!==65536||!$args['reject_unsafe_urls'])throw new RuntimeException('Unsafe HTTP arguments');
    $mocked++;$status=str_contains($url,'doctor-removed')?404:200;
    return ['headers'=>[],'response'=>['code'=>$status,'message'=>'Mock response'],'body'=>$big?str_repeat('A',65536):'<h1>Mon 9–5</h1>','cookies'=>[],'filename'=>null];
},10,3);
function run4(){
    $r=checked4(Regression::start());
    for($i=0;$i<35&&$r['status']==='running';$i++)$r=checked4(Regression::step($r['id']));
    return $r;
}
$r=run4();
verify4($r['status']==='complete'&&count($r['results'])===6&&count(array_filter($r['results'],static fn($x)=>$x['status']==='pass'))===6,'Six reusable assertions pass in batched suite');
verify4($mocked===3,'Safe HTTP checks exercised without external network');
verify4(Regression::gate()['status']==='evidence_passed','Release evidence passes only with fresh baseline and passing suite');
update_option('sentinel_release_option','qa-regressed-Q35');
$r=run4();
verify4(count(array_filter($r['results'],static fn($x)=>$x['status']==='fail'))===1,'Option regression detects change');
verify4(Regression::gate()['status']==='blocked','Failed business rule blocks release evidence');
verify4(!str_contains(wp_json_encode($r),'qa-regressed-Q35')&&!str_contains(wp_json_encode($r),'qa-meta-P82')&&!str_contains(wp_json_encode($r),'qa-scalar-X71'),'No actual scalar values stored in results');
$big=true;
$r=run4();
verify4(count(array_filter($r['results'],static fn($x)=>$x['status']==='inconclusive'))===2,'Capped body is inconclusive for missing text');
$active=checked4(Regression::start());
verify4(in_array('A regression suite is currently running.',Regression::gate()['reasons'],true),'Running regression suite blocks gate');
$previous=count(Regression::status()['history']);checked4(Regression::cancel($active['id']));
verify4(count(Regression::status()['history'])===$previous,'Cancelled suite retains completed history');
checked4(Regression::create(['name'=>'New test','type'=>'post_status','post_id'=>1,'status'=>'publish']));
verify4(in_array('Test definitions changed after the last run.',Regression::gate()['reasons'],true),'Edited suite invalidates release evidence');
$gate=Regression::gate();verify4($gate['status']==='blocked','Release gate remains conservative');
$req=new WP_REST_Request('GET','/vibeport/v1/sentinel/runtime');
wp_set_current_user(0);verify4(rest_do_request($req)->get_status()>=400,'Runtime REST data denied anonymously');
wp_set_current_user(1);verify4(rest_do_request($req)->get_status()>=400,'Runtime REST requires admin nonce');
$req->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));verify4(rest_do_request($req)->get_status()===200,'Runtime REST accepts administrator session nonce');
$testReq=new WP_REST_Request('GET','/vibeport/v1/sentinel/regression');$testReq->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));verify4(rest_do_request($testReq)->get_status()===200,'Regression REST route works');
$manifestReq=new WP_REST_Request('GET','/vibeport/v1/sentinel/manifest');$manifestReq->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));verify4(rest_do_request($manifestReq)->get_status()===200,'Manifest REST route works');
$clear=checked4(Telemetry::clear());verify4(!$clear['sessions']&&!$clear['active'],'Clear deletes local trace history');
echo "RUNTIME REGRESSION INTEGRATION PASSED\n";
