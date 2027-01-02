import {once} from 'node:events';
import {createServer} from 'node:http';
import assert from 'node:assert/strict';
import {audit} from './link-audit.mjs';

const seen=[];
const app=createServer((req,res)=>{
  seen.push(req.url);
  res.setHeader('Content-Type','text/html');
  if(req.url!=='/unmarked/')res.setHeader('X-VibePort-Fixture','journeys-v1');
  if(req.url==='/missing/')res.statusCode=404;
  if(req.url==='/go/'){res.statusCode=301;res.setHeader('Location','/redirected/');}
  const header='<title>Internal fixture</title><meta name="description" content="private fixture"><h1>Start</h1>';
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
  console.log('PASS nested links, cycles, fragments, metadata, redirects, opt-in, privacy and bounds');
}finally{app.close();}
