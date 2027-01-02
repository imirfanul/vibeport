import {randomBytes} from 'node:crypto';
import {hash,check,hidden,form} from './accounts.mjs';
import {esc} from './pages.mjs';

const duration=90*86400000;
const issue=prefix=>prefix+randomBytes(32).toString('hex');
const timestamp=at=>new Date(at).toISOString().slice(0,16).replace('T',' ')+' UTC';
const version=v=>typeof v==='string'&&/^\d{1,3}\.\d{1,3}(?:\.\d{1,5})?$/.test(v);
function summary(body){
  check(body&&typeof body==='object'&&!Array.isArray(body));
  const {wordpress,php,plugin,environment,suite,tests}=body;
  check(Object.keys(body).length===6&&version(wordpress)&&version(php)&&version(plugin));
  check(['local','development','staging','production'].includes(environment));
  check(['passed','failed','inconclusive','never'].includes(suite));
  check(Number.isSafeInteger(tests)&&tests>=0&&tests<=30);
  return JSON.stringify({wordpress,php,plugin,environment,suite,tests});
}

export function siteHealth(db){
  db.exec(`
    CREATE TABLE IF NOT EXISTS health_grants(
      project INTEGER PRIMARY KEY REFERENCES projects ON DELETE CASCADE,
      digest TEXT UNIQUE NOT NULL,expires INTEGER NOT NULL,
      paired INTEGER,last_seen INTEGER,summary TEXT,captured INTEGER
    );
  `);
  if(!db.prepare('PRAGMA table_info(health_grants)').all().some(c=>c.name==='captured')){
    db.exec('BEGIN IMMEDIATE');
    try{
      if(!db.prepare('PRAGMA table_info(health_grants)').all().some(c=>c.name==='captured'))
        db.exec('ALTER TABLE health_grants ADD COLUMN captured INTEGER');
      db.exec('COMMIT');
    }catch(e){db.exec('ROLLBACK');throw e;}
  }
  const get=(sql,...args)=>db.prepare(sql).get(...args);
  const run=(sql,...args)=>db.prepare(sql).run(...args);
  function manage({user,data,url,page,redirect,req},origin){
    if(!user)return redirect('/login');
    check(req.method==='POST',405);
    const project=Number(data.get('project'));
    check(Number.isSafeInteger(project)&&project>0);
    const code=issue('vpc_');
    const now=Date.now();
    const pair=url.pathname==='/health/start';
    db.exec('BEGIN IMMEDIATE');
    let p;
    try{
      p=get('SELECT p.* FROM projects p JOIN teams t ON p.team=t.id WHERE p.id=? AND t.owner=?',project,user.id);
      check(p,403);
      if(pair){
        run('DELETE FROM health_grants WHERE project=? AND expires<=?',project,now);
        check(run('INSERT OR IGNORE INTO health_grants(project,digest,expires) VALUES(?,?,?)',project,hash(code),now+600000).changes,409);
      }else{
        const grant=get('SELECT digest FROM health_grants WHERE project=?',project);
        check(grant&&hash(grant.digest)===data.get('generation'),409);
        run('DELETE FROM health_grants WHERE project=?',project);
      }
      run('INSERT INTO activity(team,actor,event,at) VALUES(?,?,?,?)',p.team,user.id,pair?'Health pairing requested':'Health access revoked',now);
      db.exec('COMMIT');
    }catch(error){db.exec('ROLLBACK');throw error;}
    const back='/workspace?team='+p.team;
    if(!pair)return redirect(back);
    return page('Pair WordPress','<h1>Pair WordPress</h1><section class="panel"><h2>'+esc(p.url)+'</h2>'+
      '<p>Set VIBEPORT_WORKSPACE_URL to the trusted origin <code>'+esc(origin.origin)+'</code> in wp-config.php.</p>'+
      '<p>In VibePort → Connections, enter this code under Site health within ten minutes. Copy it now and keep it private.</p>'+
      '<p><code id="pair-code">'+code+'</code></p><a href="'+back+'">Back to workspace</a></section>');
  }
  function api(action,req,raw){
    check(raw.length<=2048,413);
    check(req.headers['content-type']?.split(';')[0]==='application/json',400);
    const key=req.headers.authorization?.match(/^Bearer (vp[ch]_[a-f0-9]{64})$/)?.[1];
    check(key,401);
    const now=Date.now(),digest=hash(key);
    let body;
    try{body=JSON.parse(raw.toString());}catch{check(false);}
    const allowed=action==='pair'?['site','health','credential','captured']:['site','health','captured'];
    check(body&&typeof body.site==='string'&&Object.keys(body).every(k=>allowed.includes(k)));
    const captured=body.captured??null;
    if(captured!==null)check(Number.isSafeInteger(captured)&&captured>=(now-600000)*1000&&captured<=(now+300000)*1000);
    const p=get(`SELECT p.id,g.paired FROM projects p JOIN health_grants g ON p.id=g.project
      WHERE g.digest=? AND g.expires>? AND p.url=?`,digest,now,body.site);
    if(!p&&key.startsWith('vph_')&&!get('SELECT 1 FROM health_grants WHERE digest=? AND expires>?',digest,now))
      throw Object.assign(new Error('Inactive grant'),{statusCode:401,healthInactive:true});
    check(p,401);
    const args=[p.id,digest,now];
    const where=' WHERE project=? AND digest=? AND expires>?';
    if(action==='pair'){
      check(!p.paired&&key.startsWith('vpc_'),401);
      // Legacy clients expect a server-issued token. New clients persist a random key first.
      const legacy=body.credential===undefined;
      check(legacy?(captured===null):(captured!==null&&typeof body.credential==='string'&&/^[a-f0-9]{64}$/.test(body.credential)));
      const token=legacy?issue('vph_'):undefined;
      check(run('UPDATE health_grants SET digest=?,expires=?,paired=?,last_seen=?,summary=?,captured=?'+where,
        legacy?hash(token):body.credential,now+duration,now,now,summary(body.health),captured,...args).changes,401);
      return {accepted:true,token,expires:now+duration};
    }
    check(p.paired&&key.startsWith('vph_'),401);
    if(action==='disconnect')check(run('DELETE FROM health_grants'+where,...args).changes,401);
    else{
      check(action==='publish',404);
      check(run('UPDATE health_grants SET summary=?,last_seen=?,captured=?'+where+
        ' AND (captured IS NULL OR captured<?)',summary(body.health),now,captured,...args,captured).changes,409);
    }
    return {accepted:true};
  }
  function panel(project,own){
    const grant=get('SELECT * FROM health_grants WHERE project=?',project);
    const tag=hidden('project',project);
    const now=Date.now();
    let content='<p>Site health · '+(grant?'Expired':'Disconnected')+'</p>';
    if(!grant||grant.expires<=now){
      if(own)content+=form('/health/start',tag,'Create pairing code','secondary');
    }else{
      if(!grant.paired)content='<p>Awaiting WordPress · code expires '+timestamp(grant.expires)+'</p>';
      else{
        const s=JSON.parse(grant.summary);
        content='<p><strong>'+(now-grant.last_seen>7200000?'Stale report':'Reporting')+'</strong> · '+timestamp(grant.last_seen)+'</p>'+
          '<p>'+esc(s.environment)+' · WordPress '+esc(s.wordpress)+' · PHP '+esc(s.php)+' · VibePort '+esc(s.plugin)+'</p>'+
          '<p>Last completed suite · '+esc(s.suite)+' · '+s.tests+' saved tests</p><p>Grant expires '+timestamp(grant.expires)+'</p>';
      }
      if(own)content+=form('/health/revoke',tag+hidden('generation',hash(grant.digest)),grant.paired?'Revoke site health':'Cancel pairing','danger');
    }
    return '<details><summary>Site health</summary>'+content+'</details>';
  }
  return {manage,api,panel};
}
