import {readFileSync,readdirSync} from 'node:fs';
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
php.mkdirTree('/project/runtime');
php.mkdirTree('/project/vibeport/inc/modules/sentinel');
php.writeFile('/project/runtime/sentinel-unit.php',readFileSync('sentinel-unit.php'));
for(const name of ['Scanner.php','Impact.php','AcfAudit.php'])php.writeFile('/project/vibeport/inc/modules/sentinel/'+name,readFileSync('../vibeport/inc/modules/sentinel/'+name));
const check=async (code,marker)=>{
  const r=await php.run({code});console.log(r.text);
  if(r.exitCode||r.errors||/Fatal error|Warning:|Notice:|Deprecated:/.test(r.text.replace(/<[^>]+>/g,''))||!r.text.includes(marker))throw new Error(r.errors||'Check failed: '+marker);
};
await check("<?php require '/project/runtime/sentinel-unit.php';","TOTAL 20 tests passed");
php.writeFile('/wordpress/sentinel-integration.php',readFileSync('sentinel-integration.php'));
await check("<?php define('VPS_DISPOSABLE_TEST',true);require '/wordpress/sentinel-integration.php';","INTEGRATION PASSED");
const {login}=await import('@wp-playground/blueprints');await login(php,{username:'admin'});
let page=await req.request({url:'/wp-admin/admin.php?page=vibeport&tab=sentinel'});
if(page.httpStatusCode===302)page=await req.request({url:'/wp-admin/admin.php?page=vibeport&tab=sentinel'});
if(page.httpStatusCode!==200||!page.text.includes('id="vps-app"')||!page.text.includes('assets/sentinel/admin.js')||!page.text.includes('VPS_CONFIG'))throw new Error('Sentinel admin tab/assets did not render');
console.log('PASS integrated VibePort admin tab and assets on a real WordPress request');
await php.exit();
