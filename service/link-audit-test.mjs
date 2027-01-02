import {once} from 'node:events';
import {createServer} from 'node:http';
import assert from 'node:assert/strict';
import {mkdtemp,readFile,readdir,rm} from 'node:fs/promises';
import {join} from 'node:path';
import {tmpdir} from 'node:os';
import {audit,writeReport} from './link-audit.mjs';

const seen=[];
const app=createServer((req,res)=>{
  seen.push(req.url);
  res.setHeader('Content-Type','text/html');
  if(req.url!=='/unmarked/')res.setHeader('X-VibePort-Fixture','journeys-v1');
  if(req.url==='/missing/')res.statusCode=404;
  if(req.url==='/go/'){res.statusCode=301;res.setHeader('Location','/redirected/');}
  const header='<title>Internal fixture</title><meta name="description" content="private fixture"><h1>Start</h1>';
  if(req.url==='/docs.html')return res.end(header+'<a href="/guide.v2.html#ok">Guide</a><a href="/document.pdf">PDF</a><a href="/big/">Large</a>');
  if(req.url==='/guide.v2.html')return res.end(header+'<span id="ok"></span>');
  if(req.url==='/document.pdf'){
    res.removeHeader('X-VibePort-Fixture');
    res.setHeader('Content-Type','application/pdf');
    return res.end('fixture');
  }
  if(req.url==='/big/')return res.end('x'.repeat(2097153));
  if(req.url==='/slow/')return res.end(header+'<a href="/wait/">Wait</a><a href="/after/">Never visited</a>');
  if(req.url==='/wait/')return setTimeout(()=>res.end(header),1500);
  if(req.url==='/')res.end(header+`
    <a href="/two/#first">Valid</a><a href="/two/#second">Invalid</a><a href="/two/#second">Repeated</a>
    <a href="/wp-admin/">Admin</a><a href="/?query=secret">Skip</a><a href="https://example.org/">External</a>
    <a href="/go/">Redirect</a><a href="/unmarked/">Unmarked</a>
    <script>fetch('/must-not-run/')</script><img src="/asset">
  `);
  else if(req.url==='/two/')res.end(header+'<h2 id="first">Hello</h2><a href="/">Home</a><a href="../missing/">Broken nested link</a>');
  else if(req.url==='/clean/')res.end(header+'<a href="#top">Top</a>');
  else res.end('<a href="/untrusted/">No</a>');
});
try{
  app.listen(0,'127.0.0.1');await once(app,'listening');
  const url='http://127.0.0.1:'+app.address().port;
  await assert.rejects(audit('https://example.org/'),/loopback/);
  const r=await audit(url);
  assert.deepEqual(seen,['/','/two/','/go/','/unmarked/','/missing/']);
  assert.equal(r.checked,5);
  assert.equal(r.skipped,3);
  assert.equal(r.limited,false);
  assert.deepEqual(r.issues.map(i=>i.kind).sort(),['duplicate_description','duplicate_title','fixture_marker_missing','http_error','missing_alt','missing_anchor','redirect']);
  assert.ok(r.issues.some(i=>i.status===404&&i.path==='/two/'&&i.dest==='/missing/'));
  assert.doesNotMatch(JSON.stringify(r),/secret|private fixture|Internal fixture|example.org/);
  assert.equal((await audit(url,1)).limited,true);
  assert.deepEqual((await audit(url+'/clean/')).issues,[]);
  await assert.rejects(audit(url+'/unmarked/'),/opted-in/);
  const files=await audit(url+'/docs.html');
  assert.equal(files.limited,true);
  assert.equal(files.checked,4);
  assert.equal(files.pages.find(x=>x.path==='/big/').skipped,'body_limit');
  assert.equal(files.pages.find(x=>x.path==='/document.pdf').skipped,'non_html');
  assert.deepEqual(files.issues.map(x=>x.kind).sort(),['duplicate_description','duplicate_title']);
  const slow=await audit(url+'/slow/',10,500);
  assert.ok(slow.limited&&!seen.includes('/after/'));
  assert.deepEqual(slow.issues,[]);
  const dir=await mkdtemp(join(tmpdir(),'vp-link-'));
  try{
    const dest=join(dir,'report.json');
    await assert.rejects(writeReport(dest,{invalid:1n}));
    assert.deepEqual(await readdir(dir),[]);
    await writeReport(dest,{ok:true});
    await assert.rejects(writeReport(dest,{ok:false}),{code:'EEXIST'});
    assert.deepEqual(JSON.parse(await readFile(dest)),{ok:true});
    assert.deepEqual(await readdir(dir),['report.json']);
  }finally{await rm(dir,{recursive:true,force:true});}
  console.log('PASS HTML filenames, non-HTML downloads, body limits, scan deadline and atomic report publication');
  console.log('PASS nested links, cycles, fragments, metadata, redirects, opt-in, privacy and bounds');
}finally{app.close();}
