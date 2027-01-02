import {createServer} from 'node:http';
import {execFile} from 'node:child_process';
import {promisify} from 'node:util';
import {mkdtemp,readFile,writeFile,rm} from 'node:fs/promises';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {fileURLToPath} from 'node:url';
import assert from 'node:assert/strict';

const folder=await mkdtemp(join(tmpdir(),'vps-form-'));
const map=join(folder,'fields.json');
const requests=[];
const feedback='/wp-json/contact-form-7/v1/contact-forms/7/feedback';
const server=createServer(async(req,res)=>{
  if(req.method==='POST'){
    let body='';
    for await(const part of req)body+=part;
    const values=Object.fromEntries(new URLSearchParams(body));
    requests.push(values);
    res.writeHead(req.url===feedback?200:404,{'Content-Type':'application/json'});
    return res.end(JSON.stringify({status:values.customer?'mail_sent':'validation_failed'}));
  }
  if(req.url!=='/disabled/')res.setHeader('X-VibePort-Fixture','journeys-v1');
  res.setHeader('Content-Type','text/html');
  res.end(`<div class="wpcf7"><form>
    <input type="hidden" name="_wpcf7" value="7">
    <input type="text" name="customer"><input type="email" name="reply">
    <textarea name="request"></textarea><button type="submit">Send</button>
    </form></div><script>
    window.wpcf7={submit(e){
      e.preventDefault();
      fetch('${feedback}',{method:'POST',body:new URLSearchParams(new FormData(e.target))});
    }};
    document.querySelector('form').onsubmit=wpcf7.submit;
    document.querySelector('textarea').onblur=()=>{
      document.querySelector('button').style.marginTop='120px';
    };
    </script>`);
});
await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
const run=(file,path='/')=>promisify(execFile)(process.execPath,[
  fileURLToPath(new URL('./journey.mjs',import.meta.url)),'form',
  'http://127.0.0.1:'+server.address().port+path,join(folder,file),map
]);
try{
  for(const bad of [{customer:'raw text'},{'input[name]':'email'},{},[]]){
    await writeFile(map,JSON.stringify(bad));
    await assert.rejects(run('invalid.json'),/Map 1–20/);
  }
  await writeFile(map,JSON.stringify({missing:'name'}));
  await assert.rejects(run('missing.json'),/Each mapping must match/);
  assert.deepEqual(JSON.parse(await readFile(join(folder,'missing.json'))).steps,{required:false,accepted:false});
  await writeFile(map,JSON.stringify({customer:'name',reply:'email',request:'message'}));
  await assert.rejects(run('disabled.json','/disabled/'),/dedicated VibePort/);
  assert.equal(requests.length,0);
  await run('sample.json');
  await assert.rejects(run('sample.json'),/EEXIST/);
  assert.equal(requests.length,2);
  assert.equal(requests[0].customer,'');
  assert.equal(requests[1].customer,'Test Visitor');
  assert.equal(requests[1].reply,'visitor@example.com');
  assert.equal(requests[1].request,'Disposable form test');
  const result=await readFile(join(folder,'sample.json'),'utf8');
  assert.deepEqual(JSON.parse(result).steps,{required:true,accepted:true});
  assert.doesNotMatch(result,/customer|visitor@example/);
  console.log('PASS synthetic field mapping, rejection before submission, fixture opt-in and output isolation');
}finally{
  server.close();
  await rm(folder,{recursive:true,force:true});
}
