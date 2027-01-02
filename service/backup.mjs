// Local operator command. Work on a private filesystem with enough free space
// for a SQLite snapshot and its encrypted archive. Never replace a live file.
import {DatabaseSync,backup} from 'node:sqlite';
import {chmodSync,closeSync,constants,existsSync,fsyncSync,fstatSync,linkSync,mkdtempSync,openSync,readSync,rmSync,statSync} from 'node:fs';
import {dirname,join,resolve} from 'node:path';
import {createCipheriv,createDecipheriv,randomBytes} from 'node:crypto';
import {createReadStream,createWriteStream,appendFileSync} from 'node:fs';
import {pipeline} from 'node:stream/promises';
import {pathToFileURL} from 'node:url';

function requireState(ok,message){
  if(!ok)throw new Error(message);
}
function inspect(file,reset=false){
  const db=new DatabaseSync(file,{readOnly:!reset});
  try{
    db.exec('PRAGMA trusted_schema=OFF');
    const result=db.prepare('PRAGMA integrity_check').all();
    requireState(result.length===1&&result[0].integrity_check==='ok','SQLite integrity check failed.');
    requireState(!db.prepare('PRAGMA foreign_key_check').get(),'Invalid references in backup.');
    for(const name of ['users','sessions','confirmations','teams','reviews','subscriptions','licenses','devices','tickets']){
      requireState(db.prepare("SELECT 1 FROM sqlite_schema WHERE type='table' AND name=?").get(name),'Unexpected database schema.');
    }
    if(reset){
      db.exec('PRAGMA journal_mode=DELETE; BEGIN IMMEDIATE; DELETE FROM sessions; DELETE FROM confirmations; DELETE FROM invites;');
      if(db.prepare("SELECT 1 FROM sqlite_schema WHERE type='table' AND name='health_grants'").get())db.exec('DELETE FROM health_grants');
      db.exec('COMMIT');
    }
  }finally{db.close();}
}
// VBP1 | 12-byte random IV | AES-256-GCM ciphertext | 16-byte tag.
// Decrypt into a private quarantine file. Only publish after full verification.
const magic=Buffer.from('VBP1');
async function encrypt(src,dst,key){
  const iv=randomBytes(12);
  const header=Buffer.concat([magic,iv]);
  const enc=createCipheriv('aes-256-gcm',key,iv);
  enc.setAAD(header);
  appendFileSync(dst,header,{flag:'wx',mode:0o600});
  await pipeline(createReadStream(src),enc,createWriteStream(dst,{flags:'a'}));
  appendFileSync(dst,enc.getAuthTag());
}
async function decrypt(src,dst,key){
  const input=openSync(src,'r');
  try{
    const header=Buffer.alloc(16),tag=Buffer.alloc(16),size=fstatSync(input).size;
    requireState(size>32&&readSync(input,header,0,16,0)===16&&header.subarray(0,4).equals(magic)&&
      readSync(input,tag,0,16,size-16)===16,'Invalid snapshot file.');
    const dec=createDecipheriv('aes-256-gcm',key,header.subarray(4),{authTagLength:16});
    dec.setAAD(header);
    dec.setAuthTag(tag);
    await pipeline(createReadStream(src,{fd:input,autoClose:false,start:16,end:size-17}),dec,
      createWriteStream(dst,{flags:'wx',mode:0o600}));
  }finally{closeSync(input);}
}
export async function transfer(mode,source,destination,key){
  requireState(['backup','restore'].includes(mode)&&source&&destination&&key,
    'Usage: VIBEPORT_BACKUP_SECRET_FILE=/private/key node backup.mjs backup|restore SOURCE NEW_DESTINATION');
  const src=resolve(source),dst=resolve(destination);
  requireState(statSync(src).isFile()&&!existsSync(dst),'Choose a regular input and a new output path.');
  requireState((statSync(dirname(dst)).mode&0o077)===0,'Use a private output directory (0700).');
  if(mode==='restore'){
    requireState(!['-wal','-shm','-journal'].some(ext=>existsSync(dst+ext)),'Choose a new database path without existing journals.');
  }
  const directory=mkdtempSync(join(dirname(dst),'.vibeport-backup-'));
  const sqlite=join(directory,'snapshot.sqlite'),archive=join(directory,'snapshot.vpb');
  const save=mode==='backup';
  const result=save?archive:sqlite;
  let fd;
  const buf=Buffer.alloc(32);
  try{
    fd=openSync(key,constants.O_RDONLY|constants.O_NOFOLLOW);
    const secret=fstatSync(fd);
    requireState(secret.isFile()&&(secret.mode&0o077)===0&&secret.size===32&&readSync(fd,buf,0,32,0)===32,
      'Use a private file containing a 32-byte random binary key.');
    if(save){
      const primary=new DatabaseSync(src,{readOnly:true});
      try{await backup(primary,sqlite);}finally{primary.close();}
      inspect(sqlite);
    }
    if(save)await encrypt(sqlite,archive,buf);
    else{
      await decrypt(src,sqlite,buf);
      inspect(sqlite,true);
    }
    chmodSync(result,0o600);
    const output=openSync(result,'r');
    try{fsyncSync(output);}finally{closeSync(output);}
    linkSync(result,dst);
    const directoryFd=openSync(dirname(dst),'r');
    try{fsyncSync(directoryFd);}finally{closeSync(directoryFd);}
  }finally{
    buf.fill(0);
    if(fd!==undefined)closeSync(fd);
    rmSync(directory,{force:true,recursive:true});
  }
}
if(process.argv[1]&&import.meta.url===pathToFileURL(process.argv[1]).href){
  process.umask(0o077);
  const [mode,source,destination]=process.argv.slice(2);
  await transfer(mode,source,destination,process.env.VIBEPORT_BACKUP_SECRET_FILE);
  console.log(mode==='backup'?'Encrypted snapshot created. Test a restore before relying on it.':
    'Recovered a separate database. Sessions, account links awaiting verification and pending invitations were cleared. Reconcile changes before switching over.');
}
