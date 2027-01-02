import {fork} from 'node:child_process';
import {DatabaseSync} from 'node:sqlite';
import {mkdtempSync,rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import assert from 'node:assert/strict';
import {once} from 'node:events';
import {invoices} from './site/invoice-query.mjs';
import {licensing} from './server.mjs';
import {prepareReports} from './prepare-reports.mjs';

const temp=mkdtempSync(join(tmpdir(),'vbp-reports-'));
const env={PUBLIC_URL:'http://127.0.0.1:8787',LICENSE_DATABASE:join(temp,'test.sqlite'),OWNER_EMAIL:'owner@example.org'};
const mail=[];
const app=licensing(env,undefined,async m=>mail.push(m));
const db=new DatabaseSync(env.LICENSE_DATABASE);
const original=console.error;
try{
  const indexed=()=>db.prepare("SELECT 1 FROM sqlite_schema WHERE type='index' AND name='payment_time'").get();
  assert.ok(!indexed());
  db.exec('BEGIN IMMEDIATE');
  assert.throws(()=>prepareReports(env.LICENSE_DATABASE),/locked/);
  db.exec('ROLLBACK');
  for(const target of ['licenses(customer)','payments(invoice,received)','payments(received,invoice) WHERE amount>0']){
    db.exec('CREATE INDEX payment_time ON '+target);
    assert.throws(()=>prepareReports(env.LICENSE_DATABASE),/Conflicting payment_time/);
    db.exec('DROP INDEX payment_time');
  }
  prepareReports(env.LICENSE_DATABASE);
  prepareReports(env.LICENSE_DATABASE);
  assert.ok(indexed());
  app.listen(0,'127.0.0.1');await once(app,'listening');
  const base='http://127.0.0.1:'+app.address().port;
  const post=(path,data)=>fetch(base+path,{method:'POST',redirect:'manual',headers:{origin:env.PUBLIC_URL},body:new URLSearchParams(data)});
  await post('/register',{email:env.OWNER_EMAIL});
  const token=new URL(mail[0].text.split('\n').pop()).searchParams.get('token');
  const response=await post('/verify',{token,password:'fixture password example'});
  const cookie=response.headers.get('set-cookie').split(';')[0];
  const report=()=>fetch(base+'/manage/reports',{headers:{cookie}});
  db.exec("INSERT INTO daily_usage VALUES('2027-01-02','solo',1,1)");
  assert.match(await (await report()).text(),/First recorded check on 2027-01-02 UTC/);
  db.exec('DROP INDEX payment_time');
  db.exec("WITH RECURSIVE s(n) AS (VALUES(1) UNION ALL SELECT n+1 FROM s WHERE n<10020) INSERT INTO payments SELECT 'in_'||n,100,'usd',1704067200000 FROM s");
  const url=base+'/manage/reports?from=2024-01-01&to=2024-01-01';
  const read=url=>fetch(url,{headers:{cookie}});
  assert.match(await (await read(url)).text(),/10020 invoices/);
  assert.equal((await read(url+'&csv=invoices')).status,413);
  assert.equal((await read(url+'&csv=usage')).status,200);
  assert.match(await (await read(base+'/manage')).text(),/1002000 minor units/);
  console.log('PASS index definition checks and worker reports with 10,020 unindexed rows');
  db.exec('ALTER TABLE daily_usage RENAME TO offline_fixture');
  const logs=[];
  console.error=entry=>logs.push(JSON.parse(entry));
  // Block two native scans without storing a large data set. A third request must be bounded.
  db.exec(`ALTER TABLE payments RENAME TO saved_payments;
    CREATE VIEW payments AS WITH RECURSIVE slow(n) AS (
      SELECT 1 UNION ALL SELECT n+1 FROM slow WHERE n<100000000
    ) SELECT 'usd' AS currency,1 AS amount FROM slow`);
  const memory=new DatabaseSync(':memory:');
  try{await assert.rejects(invoices(memory,'all'),/file-backed/);}finally{memory.close();}
  const scan=fork(new URL('./site/invoice-query.mjs',import.meta.url),[],{
    execArgv:[],stdio:['ignore','ignore','ignore','ipc'],env:{}
  });
  const stopped=once(scan,'exit',{signal:AbortSignal.timeout(4000)});
  scan.send({path:env.LICENSE_DATABASE,args:['all']});
  await new Promise(resolve=>setTimeout(resolve,350));
  scan.disconnect();
  const [code,signal]=await stopped;
  assert.ok(signal==='SIGKILL'||code===1);
  console.log('PASS lost parent cancellation and file-backed database requirement');
  const started=Date.now();
  const held=[invoices(db,'all'),invoices(db,'all')];
  await assert.rejects(invoices(db,'all'),{statusCode:429});
  for(const result of await Promise.allSettled(held)){
    assert.equal(result.status,'rejected');
    assert.match(result.reason.message,/deadline/);
  }
  assert.ok(Date.now()-started<10000);
  assert.equal(logs.length,2);
  db.exec('DROP VIEW payments; ALTER TABLE saved_payments RENAME TO payments');
  assert.equal((await invoices(db,'all'))[0].n,10020);
  logs.length=0;
  console.log('PASS native query cancellation, bounded concurrency and slot recovery');
  const failure=await report();
  assert.equal(failure.status,503);
  assert.doesNotMatch(await failure.text(),/daily_usage|owner@example.org/);
  assert.equal(logs.length,1);
  assert.deepEqual(Object.keys(logs[0]).sort(),['at','event']);
  assert.equal(logs[0].event,'report_query_failed');
  console.log('PASS startup, busy writer, repeat migration, reporting coverage and redacted failure diagnostics');
}finally{
  console.error=original;
  db.close();
  await new Promise(resolve=>app.close(resolve));
  rmSync(temp,{recursive:true,force:true});
}
