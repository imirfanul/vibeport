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
if(process.send&&process.argv[1]===fileURLToPath(import.meta.url)){
  process.once('message',({path,args})=>{
    try{
      const db=new DatabaseSync(path,{readOnly:true});
      let rows;
      try{
        db.exec('PRAGMA busy_timeout=2000; PRAGMA trusted_schema=OFF;');
        rows=read(db,...args);
      }finally{db.close();}
      process.send(rows,()=>process.disconnect());
    }catch{process.exitCode=1;process.disconnect();}
  });
}

function isolatedRead(path,args){
  return new Promise((resolve,reject)=>{
    const child=fork(new URL(import.meta.url),[],{
      execArgv:[],stdio:['ignore','ignore','ignore','ipc'],env:{}
    });
    const timer=setTimeout(()=>{
      child.kill('SIGKILL');
      reject(new Error('Report deadline exceeded'));
    },5000);
    const finish=(fn,value)=>{clearTimeout(timer);fn(value);};
    child.once('message',rows=>finish(resolve,rows));
    child.once('error',error=>finish(reject,error));
    child.once('exit',()=>finish(reject,new Error('Report interrupted')));
    child.send({path,args});
  });
}

let running=0;
export async function invoices(db,...args){
  const path=db.prepare('PRAGMA database_list').get().file;
  // A private in-memory fixture cannot be opened by another thread.
  if(!path)return read(db,...args);
  if(running>=2)throw Object.assign(new Error('Reports busy'),{statusCode:429});
  running++;
  try{
    return await isolatedRead(path,args);
  }catch(error){
    console.error(JSON.stringify({event:'report_query_failed',at:new Date().toISOString()}));
    throw error;
  }finally{running--;}
}
