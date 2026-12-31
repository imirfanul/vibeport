import {readFileSync,readdirSync} from 'node:fs';
import assert from 'node:assert/strict';
import {login} from '@wp-playground/blueprints';
import {boot} from './boot.mjs';
const {php,req}=await boot();
const root='/wordpress/wp-content/plugins/vibeport';
function copy(rel=''){
  php.mkdirTree(root+rel);
  for(const e of readdirSync('../vibeport'+rel,{withFileTypes:true})){
    const p=rel+'/'+e.name;
    if(e.isDirectory())copy(p);else php.writeFile(root+p,readFileSync('../vibeport'+p));
  }
}
copy();
const run=async code=>{
  const r=await php.run({code:"<?php require '/wordpress/wp-load.php';wp_set_current_user(1);"+code});
  if(r.exitCode||r.errors||/Fatal error|Warning:|Notice:|Deprecated:|FAILED/.test(r.text))throw Error(r.errors||r.text);
  return r.text;
};
php.mkdirTree('/wordpress/wp-content/mu-plugins');
php.writeFile('/wordpress/wp-content/mu-plugins/clinic-writer.php',`<?php
function clinic_write(){ update_option('clinic_hours','internal-marker'); }
function other_writer(){ $unused=function(){ update_option('clinic_hours','not-run'); }; }
function clinic_save(){do_action('clinic_saved');}
`);
php.writeFile('/wordpress/wp-content/mu-plugins/clinic-register.php',`<?php
add_action('clinic_saved','clinic_write');
add_action('unrelated_hook','other_writer');
`);
php.writeFile('/wordpress/probe.php',`<?php require '/wordpress/wp-load.php';clinic_save();echo 'SAVED';`);
await run(String.raw`
require_once ABSPATH.'wp-admin/includes/plugin.php';
$r=activate_plugin('vibeport/vibeport.php');if(is_wp_error($r))throw new RuntimeException($r->get_error_message());
update_option('clinic_hours','original-marker');
VibePort\Sentinel\Regression::create(['name'=>'Private test name','type'=>'option_equals','key'=>'clinic_hours','expected'=>'original-marker']);
$j=VibePort\Sentinel\Jobs::start();while($j['status']==='running')$j=VibePort\Sentinel\Jobs::step($j['id']);
$j=VibePort\Sentinel\Regression::start();VibePort\Sentinel\Regression::step($j['id']);
VibePort\Sentinel\Telemetry::start(['options'=>['clinic_hours']]);
`);
await login(php,{username:'admin'});
let res=await req.request({url:'/probe.php'});
if(res.httpStatusCode===302)res=await req.request({url:'/probe.php'});
assert.equal(res.text,'SAVED');
php.writeFile('/tmp/diagnostics.php',readFileSync('sentinel-diagnostics-test.php'));
const result=await run("define('VPS_DISPOSABLE_TEST',true);require '/tmp/diagnostics.php';");
console.log(result);assert.ok(result.includes('DIAGNOSTICS PASSED'));
const [client,second]=JSON.parse(php.readFileAsText('/tmp/vp-diagnostics-clients'));
const rpc=async(token,method,args={})=>{
 const body=JSON.stringify({jsonrpc:'2.0',id:1,method,params:method==='tools/list'?{}:{name:'sentinel_diagnostics',arguments:args}});
 const r=await req.request({url:'/wp-json/vibeport/v1/mcp',method:'POST',headers:{'content-type':'application/json',authorization:'Bearer '+token},body:Buffer.from(body)});
 assert.equal(r.httpStatusCode,200);return r.json;
};
const listed=async token=>(await rpc(token,'tools/list')).result.tools.find(t=>t.name==='sentinel_diagnostics');
assert.equal(await listed(client),undefined);
assert.equal((await rpc(client,'tools/call')).error.code,-32602);
console.log('PASS MCP denies ungranted discovery and calls');
const toggle=async grant=>{
 const path='/wp-admin/admin.php?page=vibeport&tab=connections';
 const page=await req.request({url:path});
 const form=page.text.split('<form ').map(t=>t.split('</form>')[0]).find(t=>t.includes('name="op" value="sentinel_access"')&&t.includes(client.split('_')[1]));
 assert.ok(form,'Missing grant form');
 const nonce=form.match(/name="vbp_nonce" value="(\w+)"/)[1];
 const body=new URLSearchParams({op:'sentinel_access',key:client.split('_')[1],vbp_nonce:nonce,grant});
 const response=await req.request({url:path,method:'POST',headers:{'content-type':'application/x-www-form-urlencoded'},body:Buffer.from(body.toString())});
 assert.equal(response.httpStatusCode,303);
};
await toggle('1');
assert.equal((await listed(client)).annotations.readOnlyHint,true);
assert.equal(await listed(second),undefined);
assert.equal((await rpc(second,'tools/call')).error.code,-32602);
console.log('PASS per-client grant isolates a second proposal-capable client');
const ret=(await rpc(client,'tools/call')).result;
assert.equal(ret.isError,false);
const summary=JSON.parse(ret.content[0].text);
assert.equal(summary.findings[0].observed_key_events,1);
assert.equal(summary.findings[0].hook_links,1);
assert.doesNotMatch(ret.content[0].text,/clinic|marker|Private test|\.php|mu-plugins/);
assert.equal((await rpc(client,'tools/call',{path:'sample'})).result.isError,true);
console.log('PASS MCP summary is redacted and accepts no fields');
await toggle('0');
assert.equal((await rpc(client,'tools/call')).error.code,-32602);
console.log('PASS disabling the grant takes immediate effect');
await php.exit();
