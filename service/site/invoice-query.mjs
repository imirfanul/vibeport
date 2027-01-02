import {Worker,isMainThread,parentPort,workerData} from 'node:worker_threads';
import {fork} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import {DatabaseSync} from 'node:sqlite';

function read(db,scope,start,end){
  if(scope==='export')return db.prepare(`SELECT invoice,received,currency,amount FROM payments
    WHERE received>=? AND received<? ORDER BY received,invoice LIMIT 10001`).all(start,end);
  const base='SELECT currency,count(*) AS n,sum(amount) AS total FROM payments';
  if(scope==='all')return db.prepare(base+' GROUP BY currency').all();
  return db.prepare(base+' WHERE received>=? AND received<? GROUP BY currency ORDER BY currency').all(start,end);
}

// SQLite calls are synchronous. A separate process can be stopped even during a native scan.
const deadline=5000;
if(!isMainThread&&workerData?.task==='invoice-query'){
  const db=new DatabaseSync(workerData.path,{readOnly:true});
  try{
    db.exec('PRAGMA busy_timeout=2000; PRAGMA trusted_schema=OFF;');
    parentPort.postMessage(read(db,...workerData.args));
  }finally{db.close();}
}else if(isMainThread&&process.send&&process.argv[1]===fileURLToPath(import.meta.url)){
  // Keep this process responsive to a lost parent while SQLite runs on its own thread.
  const stop=()=>process.kill(process.pid,'SIGKILL');
  process.once('disconnect',stop);
  setTimeout(stop,deadline+1000).unref();
  process.once('message',({path,args})=>{
    const worker=new Worker(new URL(import.meta.url),{workerData:{task:'invoice-query',path,args}});
    worker.once('error',stop);
    worker.once('message',rows=>{
      process.send(rows,()=>{
        process.removeListener('disconnect',stop);
        if(process.connected)process.disconnect();
      });
    });
  });
}

function isolatedRead(path,args){
  return new Promise((resolve,reject)=>{
    const child=fork(new URL(import.meta.url),[],{
      execArgv:[],stdio:['ignore','ignore','ignore','ipc'],env:{}
    });
    let result,failure;
    const cancel=error=>{
      failure??=error;
      if(child.pid&&!child.killed)child.kill('SIGKILL');
    };
    const timer=setTimeout(()=>cancel(new Error('Report deadline exceeded')),deadline);
    child.once('message',rows=>{result=rows;});
    child.once('error',cancel);
    child.once('close',code=>{
      clearTimeout(timer);
      if(failure||code!==0||!Array.isArray(result))reject(failure||new Error('Report interrupted'));
      else resolve(result);
    });
    child.send({path,args},error=>{if(error)cancel(error);});
  });
}

let running=0;
export async function invoices(db,...args){
  const path=db.prepare('PRAGMA database_list').get().file;
  // A private in-memory fixture cannot be opened by another thread.
  if(!path)throw new Error('Invoice reporting requires a file-backed database');
  if(running>=2)throw Object.assign(new Error('Reports busy'),{statusCode:429});
  running++;
  try{
    return await isolatedRead(path,args);
  }catch(error){
    console.error(JSON.stringify({event:'report_query_failed',at:new Date().toISOString()}));
    throw error;
  }finally{running--;}
}
