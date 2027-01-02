// Optional offline index build. Drain all instances using this SQLite file first.
import {DatabaseSync} from 'node:sqlite';
import {statSync} from 'node:fs';
import {isAbsolute} from 'node:path';
import {pathToFileURL} from 'node:url';

export function prepareReports(path){
  if(!path||!isAbsolute(path)||!statSync(path).isFile())throw new Error('Select an existing absolute service database path.');
  const db=new DatabaseSync(path);
  try{
    db.exec('PRAGMA busy_timeout=0; BEGIN IMMEDIATE;');
    if(!db.prepare("SELECT 1 FROM sqlite_schema WHERE type='table' AND name='licenses'").get())
      throw new Error('Expected a VibePort service database.');
    db.exec('CREATE INDEX IF NOT EXISTS payment_time ON payments(received,invoice);');
    const index=db.prepare("PRAGMA index_list('payments')").all().find(row=>row.name==='payment_time');
    const fields=db.prepare("PRAGMA index_xinfo('payment_time')").all().filter(row=>row.key);
    if(!index||index.partial||index.unique||fields.length!==2||fields[0].name!=='received'||fields[1].name!=='invoice'||
      fields.some(row=>row.desc||row.coll!=='BINARY'))throw new Error('Conflicting payment_time index. Review the schema before retrying.');
    db.exec('COMMIT');
  }finally{db.close();}
}
if(process.argv[1]&&import.meta.url===pathToFileURL(process.argv[1]).href){
  prepareReports(process.env.LICENSE_DATABASE);
  console.log('Invoice reporting index is ready.');
}
