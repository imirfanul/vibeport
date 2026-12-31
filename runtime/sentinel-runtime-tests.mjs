import {readFileSync,readdirSync} from 'node:fs';
import {boot} from './boot.mjs';
const {php,req}=await boot();
const root='/wordpress/wp-content/plugins/vibeport';
function copy(rel=''){php.mkdirTree(root+rel);for(const e of readdirSync('../vibeport'+rel,{withFileTypes:true})){const p=rel+'/'+e.name;if(e.isDirectory())copy(p);else php.writeFile(root+p,readFileSync('../vibeport'+p));}}
copy();
const execute=async(code,marker)=>{
 const r=await php.run({code});console.log(r.text);
 if(r.exitCode||r.errors||/Fatal error|Warning:|Notice:|Deprecated:|FAILED/.test(r.text.replace(/<[^>]+>/g,''))||!r.text.includes(marker))throw new Error(r.errors||'Failed: '+marker);
};
await execute(`<?php require '/wordpress/wp-load.php';require_once ABSPATH.'wp-admin/includes/plugin.php';wp_set_current_user(1);
$r=activate_plugin('vibeport/vibeport.php');if(is_wp_error($r))throw new RuntimeException($r->get_error_message());
$r=VibePort\\Sentinel\\Telemetry::start(['hooks'=>['sentinel_test_hook','sentinel_test_filter'],'options'=>['sentinel_test_option'],'post_meta'=>['sentinel_test_meta']]);
if(is_wp_error($r))throw new RuntimeException($r->get_error_message());echo 'TRACE STARTED';`,'TRACE STARTED');
php.mkdirTree('/wordpress/wp-content/mu-plugins');
php.writeFile('/wordpress/wp-content/mu-plugins/sentinel-runtime-probe.php',`<?php function sentinel_runtime_probe(){
 update_option('sentinel_test_option','private-marker-'.wp_generate_uuid4());
 update_post_meta(1,'sentinel_test_meta','private-marker-'.wp_generate_uuid4());
 update_option('unselected_option','private-marker');
 $value=apply_filters('sentinel_test_filter','unchanged');
 if($value!=='unchanged')throw new RuntimeException('Filter return value changed');
 for($i=0;$i<85;$i++)do_action('sentinel_test_hook');
 }`);
php.writeFile('/wordpress/sentinel-runtime-probe.php',`<?php require '/wordpress/wp-load.php';sentinel_runtime_probe();echo 'PROBE OK';`);
let r=await req.request({url:'/sentinel-runtime-probe.php'});
if(r.httpStatusCode!==200||!r.text.includes('PROBE OK'))throw new Error('Anonymous fixture failed');
await execute(`<?php require '/wordpress/wp-load.php';$s=VibePort\\Sentinel\\Telemetry::status();if($s['active']['reserved']!==0)throw new RuntimeException('Anonymous request traced');echo 'ANONYMOUS NOT TRACED';`,'ANONYMOUS NOT TRACED');
const {login}=await import('@wp-playground/blueprints');await login(php,{username:'admin'});
r=await req.request({url:'/sentinel-runtime-probe.php'});
if(r.httpStatusCode===302)r=await req.request({url:'/sentinel-runtime-probe.php'});
if(r.httpStatusCode!==200||!r.text.includes('PROBE OK'))throw new Error('Administrator fixture failed: '+r.httpStatusCode+' '+r.text.slice(0,300));
console.log('PASS live WordPress diagnostic request and filter value preserved');
php.writeFile('/wordpress/sentinel-runtime-test.php',readFileSync('sentinel-runtime-test.php'));
await execute("<?php define('VPS_DISPOSABLE_TEST',true);require '/wordpress/sentinel-runtime-test.php';",'RUNTIME REGRESSION INTEGRATION PASSED');
await php.exit();
