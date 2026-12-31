<?php
if (!defined('VPS_DISPOSABLE_TEST')||VPS_DISPOSABLE_TEST!==true) exit;
require '/wordpress/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
use VibePort\Sentinel\{Changes,Regression,Jobs};
function check5($ok,$label) {
    if (!$ok) throw new RuntimeException('FAILED '.$label);
    echo "PASS $label\n";
}
function ok5($v) {
    if (is_wp_error($v)) throw new RuntimeException($v->get_error_message());
    return $v;
}
wp_set_current_user(1);
ok5(activate_plugin('vibeport/vibeport.php'));
$input=json_decode(file_get_contents('/tmp/changes.json'),true);
check5(is_wp_error(Changes::plan($input)),'No source snapshot blocks planning');
$scan=ok5(Jobs::start());
check5(is_wp_error(Changes::plan($input)),'In-progress scan blocks planning');
while ($scan['status']==='running') $scan=ok5(Jobs::step($scan['id']));
$snap=get_option(Jobs::SNAP);
$snap['acf']['fields'][]=['name'=>'city','key'=>'field_city'];
update_option(Jobs::SNAP,$snap,false);
update_option('clinic_hours','fixture-private');
update_post_meta(1,'city','Dhaka');
ok5(Regression::create(['name'=>'Post','type'=>'post_status','post_id'=>1,'status'=>'publish']));
ok5(Regression::create(['name'=>'Clinic hours','type'=>'option_equals','key'=>'clinic_hours','expected'=>'fixture-private']));
ok5(Regression::create(['name'=>'City','type'=>'post_meta_equals','key'=>'city','post_id'=>1,'expected'=>'Dhaka']));
$plan=ok5(Changes::plan($input));
check5($plan['summary']['matched']===1,'Committed SHA-256 matches scanned file despite uncommitted change');
check5(array_column($plan['priority'],'match')===['literal','acf_candidate'],'Literal option and ACF key candidates');
check5(!str_contains(json_encode($plan),'fixture-private'),'Plan omits expected values');
foreach (['../test.php','/root.php','a//b.php','a/./b.php',"a\nb.php",'x\\y'] as $path) {
    $bad=$input;$bad['files'][0]['path']=$path;
    check5(is_wp_error(Changes::plan($bad)),'Reject malformed report path');
}
$bad=$input;$bad['files'][]=$input['files'][0];
check5(is_wp_error(Changes::plan($bad)),'Duplicate paths rejected');
$bad=$input;$bad['files']=array_fill(0,201,$input['files'][0]);
check5(is_wp_error(Changes::plan($bad)),'Change budget enforced');
$other=$input;$other['files'][0]['hash']=str_repeat('0',64);
$other['files'][]=['change'=>'D','hash'=>null,'path'=>'plugins/old.php'];
$other['files'][]=['change'=>'A','hash'=>null,'path'=>'theme.css'];
$other['files'][]=['change'=>'M','hash'=>str_repeat('1',64),'path'=>'plugins/unknown.php'];
$diff=ok5(Changes::plan($other));
check5(!$diff['priority']&&array_column($diff['files'],'status')===['different_content','deleted','unsupported','unindexed'],'Unverified files never suggest tests');
function route5($input,$action,$nonce=true) {
    $req=new WP_REST_Request('POST','/vibeport/v1/sentinel/changes/'.$action);
    if ($nonce) $req->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
    $req->set_header('Content-Type','application/json');
    $req->set_body(wp_json_encode($input));
    return rest_do_request($req);
}
wp_set_current_user(0);
check5(route5($input,'plan')->get_status()>=400,'Anonymous access denied');
wp_set_current_user(1);
check5(route5($input,'run',false)->get_status()>=400,'Run requires nonce');
check5(route5($input,'plan')->get_data()['summary']['prioritized']===2,'Admin REST plan');
$job=route5($input,'run')->get_data();
check5($job['total']===3&&$job['prioritized']===2&&$job['git_head']===$input['head'],'Run retains every test and records Git identity');
check5(is_wp_error(Regression::start($input)),'Concurrent run rejected');
while ($job['status']==='running') $job=ok5(Regression::step($job['id']));
check5(array_column($job['results'],'name')===['Clinic hours','City','Post'],'Candidates run first, remaining tests run once');
check5(Regression::gate()['status']==='evidence_passed','Full suite evidence remains valid after reordering');

// Capture the registered WP-CLI callbacks in the disposable PHP runtime.
class WP_CLI {
    static $commands=[],$json='';
    static function add_command($name,$fn) {self::$commands[$name]=$fn;}
    static function line($text) {self::$json=$text;}
    static function halt($code) {throw new RuntimeException('halt',$code);}
    static function error($text) {throw new RuntimeException($text,2);}
}
require WP_PLUGIN_DIR.'/vibeport/inc/modules/sentinel/CLI.php';
function cli5($opts=[]) {
    WP_CLI::$json='';
    try { WP_CLI::$commands['vibeport sentinel changes check']([],$opts+['file'=>'/tmp/changes.json']);return 0; }
    catch (RuntimeException $e) { return $e->getCode(); }
}
check5(cli5()===0,'Standard policy passes with correct source and fresh results');
check5(!str_contains(WP_CLI::$json,'Clinic')&&!str_contains(WP_CLI::$json,'hours')&&!str_contains(WP_CLI::$json,'Dhaka'),'CI output omits paths, names and values');
file_put_contents('/tmp/summary.json',WP_CLI::$json);
check5(cli5(['min-tests'=>'4'])===1,'Minimum test count enforced');
check5(cli5(['policy'=>'unknown'])===2,'Invalid policy rejected');
$more=$input;$more['files'][]=$other['files'][2];
file_put_contents('/tmp/changes.json',json_encode($more));
check5(cli5(['policy'=>'strict'])===1,'Strict policy rejects unsupported files');
file_put_contents('/tmp/changes.json',json_encode($other));
check5(cli5()===1,'Mismatched source blocks standard policy');
check5(Regression::gate()['status']==='blocked','Admin release gate keeps Git review blockers');
file_put_contents('/tmp/changes.json',json_encode($input));
wp_update_post(['ID'=>1,'post_status'=>'draft']);
check5(cli5()===1,'Non-priority regression still blocks release');
$brief=Regression::gate()['brief'];
check5(str_contains($brief,'Failed: 1')&&str_contains($brief,'Blocker:')&&!preg_match('/clinic|Dhaka|fixture-private|post_meta|mu-plugins|'.preg_quote($input['head'],'/').'/i',$brief),'Local release brief includes blockers and omits identifiers and values');
echo "GIT CHECKS PASSED\n";
