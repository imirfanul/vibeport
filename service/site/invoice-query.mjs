import {Worker,isMainThread,workerData,parentPort} from 'node:worker_threads';
import {DatabaseSync} from 'node:sqlite';

function read(db,scope,start,end){
  if(scope==='export')return db.prepare(`SELECT invoice,received,currency,amount FROM payments
    WHERE received>=? AND received<? ORDER BY received,invoice LIMIT 10001`).all(start,end);
  const base='SELECT currency,count(*) AS n,sum(amount) AS total FROM payments';
  if(scope==='all')return db.prepare(base+' GROUP BY currency').all();
  return db.prepare(base+' WHERE received>=? AND received<? GROUP BY currency ORDER BY currency').all(start,end);
}

if(!isMainThread&&workerData?.task==='invoice-report'){
  const db=new DatabaseSync(workerData.path,{readOnly:true});
  try{
    db.exec('PRAGMA busy_timeout=2000; PRAGMA trusted_schema=OFF;');
    parentPort.postMessage(read(db,...workerData.args));
  }finally{db.close();}
}

let running=0;
export async function invoices(db,...args){
  const path=db.prepare('PRAGMA database_list').get().file;
  // A private in-memory fixture cannot be opened by another thread.
  if(!path)return read(db,...args);
  if(running>=2)throw Object.assign(new Error('Reports busy'),{statusCode:429});
  running++;
  try{
    return await new Promise((resolve,reject)=>{
      const worker=new Worker(new URL(import.meta.url),{workerData:{path,args,task:'invoice-report'}});
      let sent=false;
      worker.once('message',rows=>{sent=true;resolve(rows);});
      worker.once('error',reject);
      worker.once('exit',()=>{if(!sent)reject(new Error('Report interrupted'));});
    });
  }catch(error){
    console.error(JSON.stringify({event:'report_query_failed',at:new Date().toISOString()}));
    throw error;
  }finally{running--;}
}
