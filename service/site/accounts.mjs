import {scrypt,randomBytes,timingSafeEqual,createHash} from 'node:crypto';
import {promisify} from 'node:util';
import {writeFile} from 'node:fs/promises';
import {join} from 'node:path';
import {esc} from './pages.mjs';

export const hash=s=>createHash('sha256').update(s).digest('hex');
const token=()=>randomBytes(32).toString('hex');
const derive=(pw,salt)=>promisify(scrypt)(pw,salt,64,{N:32768,r:8,p:1,maxmem:64*1024*1024});
export const check=(ok,status=400)=>{if(!ok)throw Object.assign(new Error('Invalid request'),{statusCode:status});};
const emailPattern=/^[^\s<>@]+@[^\s<>@]+\.[^\s<>@]+$/;
export function address(value){
  const s=(value||'').trim().toLowerCase();
  check(emailPattern.test(s)&&s.length<=254);
  return s;
}
export const input=(name,label,type='text',more='')=>'<label>'+label+'<input name="'+name+'" type="'+type+'" required '+more+'></label>';
export const form=(path,contents,label,cls='')=>'<form method="post" action="'+path+'">'+contents+'<button class="'+cls+'">'+label+'</button></form>';
export const hidden=(name,value)=>'<input type="hidden" name="'+name+'" value="'+esc(value)+'">';
const pw=type=>input('password','Password · 12–128 characters','password','autocomplete="'+type+'-password" minlength="12" maxlength="128"');
const mail=input('email','Email address','email','autocomplete="email" maxlength="254"');
const box=(heading,content)=>'<section class="panel narrow"><h1>'+heading+'</h1>'+content+'</section>';
const actions=['/register','/login','/recover','/reset','/verify','/logout','/delete-account'];
export function accounts({db,env,origin,local,sendMail}){
  const secure=local?'':'; Secure';
  const cookieName=local?'vp_session':'__Host-vp_session';
  db.exec(`
    PRAGMA foreign_keys=ON;
    CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY AUTOINCREMENT,email TEXT UNIQUE NOT NULL,secret TEXT NOT NULL,created INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS sessions(digest TEXT PRIMARY KEY,uid INTEGER REFERENCES users ON DELETE CASCADE,expires INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS confirmations(digest TEXT PRIMARY KEY,email TEXT NOT NULL,action TEXT NOT NULL,expires INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS throttle(bucket TEXT PRIMARY KEY,until INTEGER NOT NULL,count INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS checkouts(uid INTEGER PRIMARY KEY REFERENCES users ON DELETE RESTRICT,plan TEXT NOT NULL,claim TEXT UNIQUE NOT NULL,created INTEGER NOT NULL,sid TEXT UNIQUE);
    CREATE TABLE IF NOT EXISTS ended(sub TEXT PRIMARY KEY);
    CREATE TABLE IF NOT EXISTS subscriptions(sub TEXT PRIMARY KEY,uid INTEGER REFERENCES users ON DELETE CASCADE);
  `);
  // Migrate the preview schema without invalidating outstanding links.
  if(db.prepare("PRAGMA index_list(confirmations)").all().some(i=>i.origin==='u')){
    db.exec(`BEGIN IMMEDIATE;
      ALTER TABLE confirmations RENAME TO previous_confirmations;
      CREATE TABLE confirmations(digest TEXT PRIMARY KEY,email TEXT NOT NULL,action TEXT NOT NULL,expires INTEGER NOT NULL);
      INSERT INTO confirmations SELECT * FROM previous_confirmations;
      DROP TABLE previous_confirmations;
      COMMIT;`);
  }
  const get=(s,...args)=>db.prepare(s).get(...args);
  const run=(s,...args)=>db.prepare(s).run(...args);
  function identify(req){
    const key=(req.headers.cookie||'').split(/;\s*/).find(x=>x.startsWith(cookieName+'='))?.slice(cookieName.length+1);
    if(!key||!/^[0-9a-f]{64}$/.test(key))return null;
    return get('SELECT users.id,email FROM users JOIN sessions ON sessions.uid=users.id WHERE digest=? AND expires>?',hash(key),Date.now());
  }
  async function notify(to,subject,text,cancel){
    if(sendMail)return sendMail({to,subject,text},cancel);
    // Only allow local development mail files on a loopback deployment.
    if(local&&env.PREVIEW_MAIL_DIR)return writeFile(join(env.PREVIEW_MAIL_DIR,token()+'.json'),JSON.stringify({to,subject,text}),{mode:0o600,flag:'wx'});
    check(env.MAIL_ENDPOINT&&env.MAIL_TOKEN&&new URL(env.MAIL_ENDPOINT).protocol==='https:',503);
    const response=await fetch(env.MAIL_ENDPOINT,{method:'POST',headers:{Authorization:'Bearer '+env.MAIL_TOKEN,'Content-Type':'application/json'},
      body:JSON.stringify({to,subject,text}),redirect:'error',signal:AbortSignal.any([AbortSignal.timeout(8000),...(cancel?[cancel]:[])])});
    check(response.ok,503);
  }
  function limit(key,max=6){
    const now=Date.now();
    run('DELETE FROM throttle WHERE until<=?',now);
    const count=get('INSERT INTO throttle VALUES(?,?,1) ON CONFLICT(bucket) DO UPDATE SET count=count+1 RETURNING count',hash(key),now+900000);
    check(count.count<=max,429);
  }
  function session(res,id){
    const key=token();
    run('DELETE FROM sessions WHERE expires<=?',Date.now());
    run('INSERT INTO sessions VALUES(?,?,?)',hash(key),id,Date.now()+43200000);
    res.setHeader('Set-Cookie',cookieName+'='+key+'; Max-Age=43200; Path=/; HttpOnly; SameSite=Lax'+secure);
  }
  async function handle(ctx){
    const {req,res,url,page,redirect,data,user}=ctx;
    const path=url.pathname;
    if(!actions.includes(path))return false;
    const out=(title,html,code=200)=>page(title,box(title,html),code);
    if(req.method==='GET'){
      if(path==='/login')return out('Sign in',form(path,hidden('next',url.searchParams.get('next')==='pricing'?'pricing':'workspace')+mail+pw('current'),'Sign in')+'<p><a href="/recover">Forgot password?</a> · <a href="/register">Create account</a></p>');
      if(path==='/register'||path==='/recover')return out(path==='/register'?'Create account':'Recover account','<p>We’ll send a single-use link to your email. It expires in 30 minutes.</p>'+form(path,mail,'Send link'));
      if(path==='/reset'||path==='/verify'){
        const value=url.searchParams.get('token')||'';
        check(/^[0-9a-f]{64}$/.test(value));
        return out('Choose a password',form(path,hidden('token',value)+pw('new'),'Save password'));
      }
      check(false,405);
    }
    if(path==='/logout'){
      const key=(req.headers.cookie||'').split(/;\s*/).find(x=>x.startsWith(cookieName+'='))?.slice(cookieName.length+1);
      if(key)run('DELETE FROM sessions WHERE digest=?',hash(key));
      res.setHeader('Set-Cookie',cookieName+'=; Max-Age=0; Path=/; HttpOnly; SameSite=Lax'+secure);
      return redirect('/');
    }
    if(path==='/register'||path==='/recover'){
      const email=address(data.get('email'));
      limit('mail:'+email,4);
      const exists=get('SELECT id FROM users WHERE email=?',email);
      if(Boolean(exists)===(path==='/recover')){
        const key=token(),action=exists?'/reset':'/verify';
        run('DELETE FROM confirmations WHERE expires<=?',Date.now());
        run('INSERT INTO confirmations VALUES(?,?,?,?)',hash(key),email,action,Date.now()+1800000);
        try{await notify(email,exists?'Reset your VibePort password':'Verify your VibePort email',
          'Open this link within 30 minutes. If you did not request this, ignore this message.\n'+origin.origin+action+'?token='+key);}
        catch(error){run('DELETE FROM confirmations WHERE digest=?',hash(key));throw error;}
      }
      return out('Check your email','<p>If the address is eligible, a link will arrive shortly.</p><a href="/login">Back to sign in</a>');
    }
    const password=data.get('password')||'';
    check(password.length>=12&&password.length<=128);
    if(path==='/login'||path==='/delete-account'){
      const email=path==='/login'?address(data.get('email')):user?.email;
      check(email,401);
      const bucket='login:'+req.clientAddress+':'+email;
      limit(bucket,12);
      const u=get('SELECT * FROM users WHERE email=?',email);
      const [salt,digest]=(u?.secret||token()+':'+token()+token()).split(':');
      const key=await derive(password,salt);
      if(!timingSafeEqual(key,Buffer.from(digest,'hex'))||!u||!get('SELECT id FROM users WHERE id=? AND secret=?',u.id,u.secret))
        return out('Sign in failed','<p>Check your email and password.</p><a href="/login">Try again</a>',401);
      if(path==='/delete-account'){
        if(get('SELECT 1 FROM checkouts WHERE uid=?',u.id))return out('Checkout pending','Finish your checkout or close it on the billing page before deleting the account.',409);
        if(get('SELECT sub FROM subscriptions WHERE uid=?',u.id))return out('Subscription linked','Cancel your subscription and wait for it to end before deleting the account.',409);
        run('DELETE FROM confirmations WHERE email=?',email);
        run('DELETE FROM invites WHERE email=?',email);
        run('DELETE FROM users WHERE id=?',u.id);
        return redirect('/');
      }
      run('DELETE FROM throttle WHERE bucket=?',hash(bucket));
      session(res,u.id);
      return redirect(data.get('next')==='pricing'?'/pricing':'/workspace');
    }
    const digest=hash(data.get('token')||'');
    const record=get('SELECT email FROM confirmations WHERE digest=? AND action=? AND expires>?',digest,path,Date.now());
    if(!record)return out('Link expired','Request a fresh link to continue.',400);
    const salt=token(),secret=salt+':'+(await derive(password,salt)).toString('hex');
    db.exec('BEGIN IMMEDIATE');
    let id;
    try{
      check(run('DELETE FROM confirmations WHERE digest=? AND expires>?',digest,Date.now()).changes===1,409);
      run('DELETE FROM confirmations WHERE email=?',record.email);
      if(path==='/verify'){
        id=run('INSERT INTO users(email,secret,created) VALUES(?,?,?)',record.email,secret,Date.now()).lastInsertRowid;
        const team=run('INSERT INTO teams(owner,name) VALUES(?,?)',id,'My workspace').lastInsertRowid;
        run('INSERT INTO activity(team,actor,event,at) VALUES(?,?,?,?)',team,id,'Created workspace',Date.now());
      }else{
        id=get('SELECT id FROM users WHERE email=?',record.email)?.id;check(id,409);
        run('UPDATE users SET secret=? WHERE id=?',secret,id);
        run('DELETE FROM sessions WHERE uid=?',id);
      }
      session(res,id);
      db.exec('COMMIT');
    }catch(e){db.exec('ROLLBACK');throw e;}
    return redirect('/workspace');
  }
  return {handle,identify,notify,limit,pw};
}
