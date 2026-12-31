<?php
// Run ONLY on a fresh disposable WordPress test installation.
// Expects this script to be copied to the disposable WordPress document root.
if (!defined('VPS_DISPOSABLE_TEST') || VPS_DISPOSABLE_TEST!==true) exit('Disposable test environment required.');
require __DIR__.'/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
function verify($c,$name) { if (!$c) throw new RuntimeException($name); echo "PASS $name\n"; }
$plugin='vibeport/vibeport.php';
$activation=activate_plugin($plugin);
verify(!is_wp_error($activation),'plugin activation');
require_once WP_PLUGIN_DIR.'/'.$plugin;
global $wpdb;
$fixture=WP_CONTENT_DIR.'/mu-plugins';
if (!is_dir($fixture)) mkdir($fixture);
file_put_contents($fixture.'/sentinel-fixture.php', <<<'FIXTURE'
<?php
// Source only; never execute these calls.
function sentinel_fixture() {
  get_field('office_hours');
  update_field('field_sentinel_hours', []);
  get_field($unknown);
  get_field('OFFICE_HOURS');
  get_option('site_color');
  add_action('acf/save_post','callback');
}
FIXTURE);
if (!function_exists('acf_get_field_groups')) {
    function acf_get_field_groups() {return [['title'=>'Location','key'=>'group_location']];}
    function acf_get_fields($group) {return [['key'=>'field_sentinel_hours','name'=>'office_hours','type'=>'text']];}
}
file_put_contents($fixture.'/sentinel-removed.php',"<?php function sentinel_removed(){get_option('removed_option');}");
$jsonDir=get_stylesheet_directory().'/acf-json';
if (!is_dir($jsonDir)) mkdir($jsonDir);
file_put_contents($jsonDir.'/group-sentinel-test.json',json_encode(['title'=>'Location JSON','fields'=>[['key'=>'field_sentinel_hours','name'=>'office_hours','type'=>'number']]]));
use VibePort\Sentinel\Jobs;
use VibePort\Sentinel\Store;
$job=Jobs::start();
verify(!is_wp_error($job)&&$job['status']==='running','scan starts');
for ($i=0;$i<200 && $job['status']==='running';$i++) {
    $job=Jobs::step($job['id']);
    if (is_wp_error($job)) throw new RuntimeException($job->get_error_message().' / DB: '.$wpdb->last_error);
}
verify($job['status']==='complete','batched scan completion');
$s=Jobs::status();
verify($s['snapshot']['id']===$job['id'] && $s['snapshot']['field_count']===1,'snapshot publication and ACF stub field inventory');
$report=Jobs::impact('acf','field_sentinel_hours');
verify(!is_wp_error($report),'ACF impact report');
verify($report['total']===2 && $report['risk']==='High','case-sensitive field key/name read and write dependencies');
verify($report['unknown']>=1,'unresolved calls counted');
verify($report['fields'][0]['name']==='office_hours','field definition matched');
$list=Store::list($job['id'],'acf','sentinel-fixture.php',1);
verify($list['total']===4,'search and paginated evidence');
$new=Jobs::start();verify(!is_wp_error($new),'second scan starts');
Jobs::cancel($new['id']);
verify(Jobs::status()['snapshot']['id']===$job['id'],'cancel preserves published snapshot');
$audit=Jobs::acfAudit();
verify(!is_wp_error($audit)&&$audit['json_fields']===1,'standard theme ACF JSON parsed');
verify(in_array('definition_difference',array_column($audit['findings'],'type'),true),'active versus JSON field type mismatch');
verify(in_array('unmapped_selector',array_column($audit['findings'],'type'),true),'unknown literal selector flagged for review');
function finish_scan($job) {
    global $wpdb;
    if (is_wp_error($job)) throw new RuntimeException($job->get_error_message());
    for ($i=0;$i<200&&$job['status']==='running';$i++){
        $job=Jobs::step($job['id']);
        if(is_wp_error($job))throw new RuntimeException($job->get_error_message().' DB: '.$wpdb->last_error);
    }
    return $job;
}
$inc=finish_scan(Jobs::start());
verify($inc['status']==='complete'&&$inc['mode']==='incremental'&&$inc['reused']>0&&$inc['parsed']===0,'unchanged hashes reuse all parsed files');
verify(Jobs::impact('acf','field_sentinel_hours')['total']===2,'reused evidence stays correct');
file_put_contents($fixture.'/sentinel-fixture.php',"<?php function sentinel_fixture(){get_field('office_hours');get_field('new_field');}");
unlink($fixture.'/sentinel-removed.php');
file_put_contents($fixture.'/sentinel-new.php',"<?php function sentinel_new(){get_option('new_option');}");
$changed=finish_scan(Jobs::start());
verify($changed['changed']>=1&&$changed['new']>=1&&$changed['not_in_current_index']>=1&&$changed['reused']>0,'changed/new/removed index accounting');
verify(Jobs::impact('acf','field_sentinel_hours')['total']===1,'changed file invalidates old write reference');
verify(Jobs::impact('option','removed_option')['total']===0,'removed file no longer contributes references');
verify(Jobs::impact('option','new_option')['total']===1,'new file indexed');
$full=finish_scan(Jobs::start(true));
verify($full['mode']==='full'&&$full['reused']===0&&$full['parsed']>0,'force full scan');
$cfg=VibePort\config();$cfg['paused']=true;VibePort\put('config',$cfg);
verify(is_wp_error(Jobs::start()),'VibePort pause stops new scans');
$cfg['paused']=false;VibePort\put('config',$cfg);
do_action('rest_api_init');
wp_set_current_user(0);
$request=new WP_REST_Request('GET','/vibeport/v1/sentinel/status');
$response=rest_do_request($request);
verify($response->get_status()===401||$response->get_status()===403,'anonymous REST request denied');
$admins=get_users(['role'=>'administrator','number'=>1]);
wp_set_current_user($admins[0]->ID);
$response=rest_do_request($request);
verify($response->get_status()===403,'administrator without session nonce denied');
$request->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
$response=rest_do_request($request);
verify($response->get_status()===200,'administrator REST request accepted');
echo "INTEGRATION PASSED\n";
