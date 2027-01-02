import {once} from 'node:events';
import {randomBytes} from 'node:crypto';
import {existsSync,writeFileSync,mkdtempSync,rmSync,readFileSync,readdirSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import assert from 'node:assert/strict';
import {transfer} from './backup.mjs';
import {licensing} from './server.mjs';

const dir=mkdtempSync(join(tmpdir(),'vp-drill-'));
const path=name=>join(dir,name);
const secret=path('secret'),source=path('live.sqlite'),target=path('restore.sqlite'),archive=path('backup.vpb');
const mail=[],origin='http://127.0.0.1:8760';
const apps=[];
async function start(database){
  const app=licensing({PUBLIC_URL:origin,LICENSE_DATABASE:database},undefined,async msg=>mail.push(msg));
  apps.push(app);
  app.listen(0,'127.0.0.1');await once(app,'listening');
  const base='http://127.0.0.1:'+app.address().port;
  assert.deepEqual(await (await fetch(base+'/healthz')).json(),{ready:true});
  return (route,data,cookie='')=>fetch(base+route,{method:data?'POST':'GET',redirect:'manual',
    body:data?new URLSearchParams(data):undefined,headers:{origin,cookie}});
}
try{
  const live=await start(source);
  const email='restore@example.org',password=randomBytes(18).toString('hex');
  const token=()=>new URL(mail.at(-1).text.split('\n').pop()).searchParams.get('token');
  const cookie=r=>r.headers.get('set-cookie').split(';')[0];
  await live('/register',{email});
  const session=cookie(await live('/verify',{token:token(),password}));
  assert.equal((await live('/project',{team:1,url:'https://example.org',notes:'Fixture from WAL'},session)).status,303);
  await live('/recover',{email});
  const reset=token();
  const makeSecret=file=>writeFileSync(file,randomBytes(32),{mode:0o600});
  makeSecret(secret);makeSecret(path('other'));
  assert.ok(existsSync(source+'-wal'));
  await transfer('backup',source,archive,secret);
  assert.ok(!readFileSync(archive).includes('Fixture from WAL'));
  await assert.rejects(transfer('restore',archive,target,path('other')),/authenticate/);
  const broken=readFileSync(archive);
  broken[100]^=1;
  writeFileSync(path('damaged.vpb'),broken);
  await assert.rejects(transfer('restore',path('damaged.vpb'),target,secret),/authenticate/);
  assert.ok(!existsSync(target));
  await assert.rejects(transfer('restore',archive,source,secret),/new output/);
  await transfer('restore',archive,target,secret);
  const recovered=await start(target);
  assert.equal((await recovered('/workspace',null,session)).status,303);
  assert.equal((await recovered('/reset',{token:reset,password})).status,400);
  const fresh=cookie(await recovered('/login',{email,password}));
  assert.match(await (await recovered('/workspace',null,fresh)).text(),/Fixture from WAL/);
  assert.equal((await live('/workspace',null,session)).status,200);
  assert.ok(!readdirSync(dir).some(name=>name.startsWith('.vibeport-backup-')));
  console.log('PASS encrypted online SQLite snapshot, wrong secret rejection, no overwrite, separate recovery, stale access invalidation, sign-in and project data');
}finally{
  for(const app of apps)await new Promise(resolve=>app.close(resolve));
  rmSync(dir,{recursive:true,force:true});
}
