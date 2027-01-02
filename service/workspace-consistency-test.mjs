import {once} from 'node:events';
import {mkdtempSync,rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {DatabaseSync} from 'node:sqlite';
import assert from 'node:assert/strict';
import {licensing} from './server.mjs';
import {hash} from './site/accounts.mjs';

const dir=mkdtempSync(join(tmpdir(),'project-check-'));
const origin='http://127.0.0.1:8761',file=join(dir,'test.sqlite');
const mail=[];
let failMail=false,start;
const app=licensing({PUBLIC_URL:origin,LICENSE_DATABASE:file},undefined,async (msg,signal)=>{
  if(msg.to==='cancel@example.org'){
    start();
    await once(signal,'abort',{signal:AbortSignal.timeout(3000)});
    signal.throwIfAborted();
  }
  if(failMail)throw new Error('Unavailable');
  mail.push(msg);
});
const db=new DatabaseSync(file);
try{
  app.listen(0,'127.0.0.1');await once(app,'listening');
  const base='http://127.0.0.1:'+app.address().port;
  const post=(path,data,cookie='')=>fetch(base+path,{method:'POST',redirect:'manual',headers:{origin,cookie},body:new URLSearchParams(data)});
  const get=(cookie)=>fetch(base+'/workspace',{headers:{cookie}});
  async function create(email){
    await post('/register',{email});
    const token=new URL(mail.at(-1).text.split('\n').pop()).searchParams.get('token');
    const r=await post('/verify',{token,password:'fixture passphrase'});
    return r.headers.get('set-cookie').split(';')[0];
  }
  const owner=await create('owner@example.org'),guest=await create('guest@example.org');
  const count=table=>db.prepare('SELECT COUNT(*) AS n FROM '+table).get().n;
  const fail=()=>db.exec("CREATE TRIGGER reject_event BEFORE INSERT ON activity BEGIN SELECT RAISE(ABORT,'fixture unavailable'); END");
  const resume=()=>db.exec('DROP TRIGGER reject_event');
  const grant={team:1,project:1,email:'guest@example.org',role:'editor'};
  assert.equal((await post('/project',{team:1,url:'https://isolated.example.org',notes:'before'},owner)).status,303);
  db.exec('DELETE FROM teams WHERE owner=2');
  fail();
  assert.equal((await post('/team',{name:'New workspace'},guest)).status,503);
  assert.equal(count('teams'),1);
  assert.equal((await post('/project-grant',grant,owner)).status,503);
  assert.equal(count('project_access'),0);
  assert.equal((await post('/branding',{team:1,name:'Test',color:'pine',branding_revision:hash('null')},owner)).status,503);
  assert.equal(count('report_brand'),0);
  resume();
  assert.equal((await post('/project-grant',grant,owner)).status,303);
  assert.match(await (await get(guest)).text(),/isolated.example.org/);
  fail();
  assert.equal((await post('/shared-edit',{project:1,notes:'after',revision:hash('before')},guest)).status,503);
  assert.equal(db.prepare('SELECT notes FROM projects').get().notes,'before');
  resume();
  const invite={team:1,email:grant.email,role:'manager'};
  const before=mail.length;
  fail();
  assert.equal((await post('/invite',invite,owner)).status,503);
  assert.deepEqual([count('invites'),count('invite_delivery'),mail.length],[0,0,before]);
  resume();
  failMail=true;
  assert.equal((await post('/invite',invite,owner)).status,303);
  assert.match(await (await get(owner)).text(),/Email submission failed.*Retry email/);
  failMail=false;
  const events=count('activity');
  assert.equal((await post('/invite',invite,owner)).status,303);
  assert.deepEqual([count('activity'),mail.length],[events,before]);
  assert.equal((await post('/retry-invite',invite,guest)).status,403);
  assert.equal((await post('/retry-invite',invite,owner)).status,303);
  assert.equal((await post('/retry-invite',invite,owner)).status,409);
  assert.equal(mail.length,before+1);
  assert.match(await (await get(owner)).text(),/Email submitted/);
  db.exec("UPDATE invite_delivery SET state='sending'");
  assert.equal((await post('/retry-invite',invite,owner)).status,409);
  db.exec("UPDATE invite_delivery SET started=0");
  assert.match(await (await get(owner)).text(),/Email status unknown.*Retry email/);
  assert.equal((await post('/retry-invite',invite,owner)).status,303);
  assert.equal(mail.length,before+2);
  console.log('PASS invitation failure, explicit retry, duplicate suppression and stale attempt recovery');
  fail();
  assert.match(await (await get(guest)).text(),/Accept invitation/);
  assert.equal((await post('/accept',{team:1},guest)).status,503);
  assert.deepEqual([count('members'),count('invites'),count('project_access')],[0,1,1]);
  resume();
  assert.equal((await post('/accept',{team:1},guest)).status,303);
  assert.deepEqual([count('members'),count('invites'),count('project_access')],[1,0,0]);
  assert.equal(count('invite_delivery'),0);
  assert.equal((await post('/remove',{team:1,uid:2},owner)).status,303);
  assert.equal((await post('/project-grant',grant,guest)).status,403);
  assert.match(await (await get(guest)).text(),/New workspace/);
  for(const cookie of [guest,owner]){
    const response=await post('/team',{name:'New workspace'},cookie);
    assert.equal(response.status,303);
    assert.match(response.headers.get('location'),/workspace[?]team=[0-9]+/);
  }
  assert.equal(count('teams'),3);
  assert.equal(db.prepare("SELECT count(*) AS n FROM activity a JOIN teams t ON t.id=a.team WHERE a.event='Created workspace' AND a.actor=t.owner").get().n,3);
  const pending={team:1,email:'cancel@example.org',role:'viewer'};
  const started=new Promise(resolve=>{start=resolve;});
  const sending=post('/invite',pending,owner);
  await started;
  assert.equal((await post('/withdraw',pending,owner)).status,303);
  assert.equal((await sending).status,303);
  assert.equal(count('invites'),0);
  assert.equal(count('invite_delivery'),0);
  assert.equal(mail.some(m=>m.to===pending.email),false);
  console.log('PASS cancellation of pending invitation mail on withdrawal');
  console.log('PASS guest and owner workspace creation without a team field and atomic activity');
  console.log('PASS rollback of grants, branding, edits and invitation transitions, guest-only access and removed manager');
}finally{
  db.close();
  await new Promise(resolve=>app.close(resolve));
  rmSync(dir,{recursive:true,force:true});
}
