import {readFileSync,readdirSync} from 'node:fs';
import {boot} from './boot.mjs';
const {php}=await boot();
const root='/wordpress/wp-content/plugins/vibeport';
function copy(rel=''){php.mkdirTree(root+rel);for(const e of readdirSync('../vibeport'+rel,{withFileTypes:true})){const p=rel+'/'+e.name;if(e.isDirectory())copy(p);else php.writeFile(root+p,readFileSync('../vibeport'+p));}}
async function run(code,marker){const r=await php.run({code});console.log(r.text);if(r.exitCode||r.errors||!r.text.includes(marker)||/Fatal error|Warning:|Notice:|Deprecated:|FAILED/.test(r.text.replace(/<[^>]+>/g,'')))throw new Error(r.errors||'Failed '+marker);}
if(process.env.VP_ENVIRONMENT==='production'){
 copy();
 await run(`<?php require '/wordpress/wp-load.php';require_once ABSPATH.'wp-admin/includes/plugin.php';wp_set_current_user(1);
 activate_plugin('vibeport/vibeport.php');if(!is_wp_error(VibePort\\Sentinel\\Validation::start())||VibePort\\Sentinel\\Telemetry::environment()||!is_wp_error(VibePort\\Sentinel\\Telemetry::start(['hooks'=>['save_post']]))||!is_wp_error(VibePort\\Sentinel\\Regression::start())||get_option('vbp1_sentinel_trace_schema',0))throw new RuntimeException('Production guard failure');
 echo 'PASS production tracing and test execution blocked without telemetry schema.';`,'PASS production');
}else{
 php.writeFile('/tmp/vibeport-old.zip',readFileSync('../dist/VibePort-0.12.0.zip'));
 await run(`<?php require '/wordpress/wp-load.php';require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/plugin.php';wp_set_current_user(1);WP_Filesystem();
 if(unzip_file('/tmp/vibeport-old.zip',WP_PLUGIN_DIR)!==true)throw new RuntimeException('Old ZIP extract failed');
 $p=activate_plugin('vibeport/vibeport.php');if(is_wp_error($p)||VibePort\\VERSION!=='0.12.0')throw new RuntimeException('Old activation failed');
 $j=VibePort\\Sentinel\\Jobs::start();for($i=0;$i<200&&$j['status']==='running';$i++){$j=VibePort\\Sentinel\\Jobs::step($j['id']);if(is_wp_error($j))throw new RuntimeException($j->get_error_message());}
 if($j['status']!=='complete')throw new RuntimeException('Old scan failed');
 $job=VibePort\\demo_draft();update_option('sentinel_upgrade_fixture',['scan'=>$j['id'],'refs'=>$j['references'],'review'=>$job['id']],false);
 echo 'PASS 0.12.0 installed and scan and review saved.';`,'PASS 0.12.0');
 copy();
 await run(`<?php require '/wordpress/wp-load.php';wp_set_current_user(1);$old=get_option('sentinel_upgrade_fixture');
 $s=VibePort\\Sentinel\\Jobs::status()['snapshot'];if(VibePort\\VERSION!=='0.12.1'||$s['id']!==$old['scan']||$s['references']!==$old['refs']||!isset(VibePort\\change_list()[$old['review']]))throw new RuntimeException('Upgrade lost existing data');
 $m=VibePort\\Sentinel\\Manifest::export();if(is_wp_error($m)||$m['scan_id']!==$old['scan'])throw new RuntimeException('Manifest cannot read previous index');
 if(get_option('vbp1_sentinel_trace_schema',0))throw new RuntimeException('Trace schema eagerly installed');
 $j=VibePort\\Sentinel\\Jobs::start();while(!is_wp_error($j)&&$j['status']==='running')$j=VibePort\\Sentinel\\Jobs::step($j['id']);
 if(is_wp_error($j)||$j['status']!=='complete'||!$j['reused']||$j['parser']!=='tokens-5')throw new RuntimeException('Compatible index was not reused');
 echo 'PASS upgrade preserves VibePort review and Sentinel index; diagnostic schema stays lazy.';`,'PASS upgrade');
}
await php.exit();
