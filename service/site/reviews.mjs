import {printable} from './print.mjs';
import {esc} from './pages.mjs';
import {address,check,form,hidden,input} from './accounts.mjs';

const digestField=input('digest','ZIP SHA-256','text','pattern="[A-Fa-f0-9]{64}" maxlength="64"');
const notes=label=>'<label>'+label+'<textarea name="message" required maxlength="2000"></textarea></label>';
const actions=['/reviews/request','/reviews/revoke','/reviews/comment','/reviews/decide'];
const time=value=>new Date(value).toISOString().slice(0,16).replace('T',' ')+' UTC';
const text=(data,key)=>{
  const value=(data.get(key)||'').trim();
  check(value.length>0&&value.length<=2000);
  return value;
};
function digest(data){
  const value=text(data,'digest').toLowerCase();
  check(/^[a-f0-9]{64}$/.test(value));
  return value;
}
export function reviews({db,auth,origin}){
  db.exec(`
    CREATE TABLE IF NOT EXISTS reviews(
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      project INTEGER NOT NULL REFERENCES projects ON DELETE CASCADE,
      author INTEGER REFERENCES users ON DELETE SET NULL,
      reviewer INTEGER REFERENCES users ON DELETE SET NULL,
      digest TEXT NOT NULL, summary TEXT NOT NULL, created INTEGER NOT NULL, expires INTEGER NOT NULL,
      revoked INTEGER, decision TEXT, reason TEXT, decided INTEGER
    );
    CREATE INDEX IF NOT EXISTS reviewer_index ON reviews(reviewer,id);
    CREATE INDEX IF NOT EXISTS project_index ON reviews(project,id);
    CREATE TABLE IF NOT EXISTS review_notes(
      id INTEGER PRIMARY KEY,
      review INTEGER NOT NULL REFERENCES reviews ON DELETE CASCADE,
      uid INTEGER REFERENCES users ON DELETE SET NULL,
      client INTEGER NOT NULL, body TEXT NOT NULL, created INTEGER NOT NULL
    );
  `);
  const print=printable(db);
  const all=(q,...args)=>db.prepare(q).all(...args);
  const get=(q,...args)=>db.prepare(q).get(...args);
  const run=(q,...args)=>db.prepare(q).run(...args);
  const visible=r=>!r.revoked&&r.expires>Date.now()&&r.reviewer;
  const status=r=>r.decision||(visible(r)?'Awaiting review':'Closed');
  const link=r=>'<p><a href="/review?id='+r.id+'">Review #'+r.id+' · '+esc(status(r))+'</a> · '+esc(r.digest.slice(0,12))+'</p>';
  const inbox=uid=>{
    const list=all('SELECT * FROM reviews WHERE reviewer=? AND revoked IS NULL AND expires>? ORDER BY id DESC',uid,Date.now());
    return list.length?'<section class="panel"><h2>Requests for your review</h2>'+list.map(link).join('')+'</section>':'';
  };
  function controls(project,manage){
    const history=all('SELECT * FROM reviews WHERE project=? ORDER BY id DESC',project).map(link).join('');
    if(!manage)return history;
    return history+'<details><summary>Request client review</summary><p>Share the project URL, checksum, summary and discussion with one verified account for seven days. Send the ZIP separately through a trusted channel.</p>'+
      form('/reviews/request',hidden('project',project)+input('email','Reviewer account','email')+digestField+notes('Release summary for the client'),'Request review')+'</details>';
  }
  const projectFor=(project,uid)=>get(`SELECT p.id,p.url,p.team,
    CASE WHEN t.owner=? THEN 'owner' ELSE m.role END AS role
    FROM projects p JOIN teams t ON t.id=p.team LEFT JOIN members m ON m.team=t.id AND m.uid=? WHERE p.id=?`,uid,uid,project);
  async function handle(ctx){
    const {page,user,req,redirect,url,data}=ctx;
    const path=url.pathname;
    const read=path==='/review'||path==='/review/print';
    if(!read&&!actions.includes(path))return false;
    check((req.method==='GET')===read,405);
    if(!user)return redirect('/login');
    const uid=user.id;
    if(path==='/reviews/request'){
      const p=projectFor(Number(data.get('project')),uid);
      check(['owner','manager'].includes(p?.role),403);
      const reviewer=get('SELECT id FROM users WHERE email=?',address(data.get('email')));
      check(reviewer&&reviewer.id!==uid,409);
      const sha=digest(data),summary=text(data,'message');
      auth.limit('review:'+uid,20);
      const now=Date.now();
      const id=run('INSERT INTO reviews(project,author,reviewer,digest,summary,created,expires) VALUES(?,?,?,?,?,?,?)',
        p.id,uid,reviewer.id,sha,summary,now,now+604800000).lastInsertRowid;
      const route='/review?id='+id;
      try{
        await auth.notify(address(data.get('email')),'Review requested in VibePort','Sign in and open your review request within seven days.\n'+origin.origin+route);
      }catch(error){
        run('UPDATE reviews SET revoked=? WHERE id=?',Date.now(),id);
        throw error;
      }
      return redirect(route);
    }
    const id=Number((req.method==='GET'?url.searchParams:data).get('id'));
    check(Number.isSafeInteger(id)&&id>0);
    const r=get('SELECT * FROM reviews WHERE id=?',id);
    const p=r&&projectFor(r.project,uid);
    const client=r?.reviewer===uid&&visible(r);
    check(p&&(p.role||client),403);
    if(path==='/review/print')return print.render(ctx.res,r,p.url,status(r));
    const manage=['owner','manager'].includes(p.role);
    const reply=client||manage||p.role==='editor';
    const route='/review?id='+id;
    if(path==='/reviews/revoke'){
      check(manage,403);
      check(run('UPDATE reviews SET revoked=? WHERE id=? AND revoked IS NULL',Date.now(),id).changes,409);
      return redirect(route);
    }
    if(path==='/reviews/comment'){
      check(reply,403);
      check(visible(r)&&!r.decision,409);
      auth.limit('discussion:'+uid,60);
      run('INSERT INTO review_notes(review,uid,client,body,created) VALUES(?,?,?,?,?)',id,uid,Number(client),text(data,'message'),Date.now());
      return redirect(route);
    }
    if(path==='/reviews/decide'){
      check(client&&r.author!==uid,403);
      const decision=data.get('decision');
      check(['Approved','Changes requested'].includes(decision));
      const now=Date.now();
      check(run(`UPDATE reviews SET decision=?,reason=?,decided=?
        WHERE id=? AND digest=? AND reviewer=? AND revoked IS NULL AND expires>? AND decision IS NULL`,
        decision,text(data,'message'),now,id,digest(data),uid,now).changes,409);
      return redirect(route);
    }
    const tag=hidden('id',id);
    const history=all('SELECT * FROM review_notes WHERE review=? ORDER BY id',id).map(n=>
      '<p class="wrap"><b>'+(n.client?'Client':'Project team')+'</b> · '+time(n.created)+'<br>'+esc(n.body)+'</p>').join('');
    const who=manage?get('SELECT email FROM users WHERE id=?',r.reviewer)?.email:null;
    const open=visible(r)&&!r.decision;
    return page('Review #'+id,'<a href="/workspace">Workspace</a> · <a href="/review/print?id='+id+'">Print report</a><h1>Review #'+id+'</h1><section class="panel"><h2>'+esc(status(r))+'</h2>'+
      '<p class="wrap">'+esc(p.url)+'</p><p class="wrap">'+esc(r.summary)+'</p><b>ZIP SHA-256</b><br><code>'+esc(r.digest)+'</code>'+
      '<p>Requested '+time(r.created)+' · '+(r.revoked?'Access revoked '+time(r.revoked):'Access ends '+time(r.expires))+'</p>'+
      (who?'<p>Reviewer · '+esc(who)+'</p>':'')+(r.decision?'<p class="wrap">'+time(r.decided)+' · '+esc(r.reason)+'</p>':'')+
      '<p>This record covers only this checksum. It cannot deploy a release or change a WordPress approval.</p>'+
      (manage&&visible(r)?form('/reviews/revoke',tag,'Revoke reviewer access','danger'):'')+'</section>'+
      '<section class="panel"><h2>Discussion</h2>'+history+(reply&&open?form('/reviews/comment',tag+notes('Comment visible to the reviewer and project team'),'Post comment'):'')+'</section>'+
      (client&&open?'<section class="panel"><h2>Record your decision</h2><p>Calculate the SHA-256 of the ZIP you received and enter it below. Decisions are final. Request a new review for a revision.</p>'+
        form('/reviews/decide',tag+digestField+'<label>Decision<select name="decision" required><option value="">Choose…</option><option>Changes requested</option><option>Approved</option></select></label>'+notes('Reason'),'Submit decision')+'</section>':''));
  }
  return {controls,inbox,handle,print};
}
