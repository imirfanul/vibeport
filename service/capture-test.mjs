import {createServer} from 'node:http';
import {execFile} from 'node:child_process';
import {promisify} from 'node:util';
import {mkdtemp,readFile,rm,access} from 'node:fs/promises';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {fileURLToPath} from 'node:url';
import assert from 'node:assert/strict';

let color='white';
const server=createServer((req,res)=>{
  res.setHeader('Content-Type','text/html');
  res.end('<!doctype html><html lang="en"><title>Fixture</title><body style="background:'+color+'"><main><h1>Product</h1></main></body></html>');
});
await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
const url='http://127.0.0.1:'+server.address().port+'/';
const root=await mkdtemp(join(tmpdir(),'vps-visual-'));
const summary=join(root,'sentinel.json');
const capture=(action,page=url)=>promisify(execFile)(process.execPath,[fileURLToPath(new URL('./capture.mjs',import.meta.url)),page,root,action],{env:{...process.env,VP_MAX_CHANGE:'0.02'}});
try{
  await capture('baseline');
  await capture('check');
  const clean=JSON.parse(await readFile(summary));
  assert.deepEqual(clean.devices.map(r=>r.width),[390,820,1440]);
  assert.ok(clean.devices.every(r=>r.changed===0));
  color='navy';
  await assert.rejects(capture('check'),e=>e.code===2);
  const changed=JSON.parse(await readFile(summary));
  assert.equal(clean.baseline,changed.baseline);
  assert.ok(changed.devices.every(r=>r.changed>0));
  await assert.rejects(capture('check',url+'other'),/Baseline URL differs/);
  await assert.rejects(access(summary));
  console.log('PASS three viewport comparisons, intentional change, baseline identity and stale summary removal');
}finally{
  server.close();
  await rm(root,{recursive:true,force:true});
}
