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
    db.exec('CREATE INDEX IF NOT EXISTS payment_time ON payments(received,invoice); COMMIT;');
  }finally{db.close();}
}
if(process.argv[1]&&import.meta.url===pathToFileURL(process.argv[1]).href){
  prepareReports(process.env.LICENSE_DATABASE);
  console.log('Invoice reporting index is ready.');
}
