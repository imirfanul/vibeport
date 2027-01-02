import {randomUUID} from 'node:crypto';
import {invoices} from './invoice-query.mjs';
import {projectAccess} from './project-access.mjs';
import {reports} from './reports.mjs';
import {reviews} from './reviews.mjs';
import {esc} from './pages.mjs';
import {address,check,form,hidden,input,hash} from './accounts.mjs';
const row=(a,b)=>'<div class="row"><div>'+a+'</div><div>'+b+'</div></div>';
const panel=(title,contents)=>'<section class="panel"><h2>'+esc(title)+'</h2>'+contents+'</section>';
const para=text=>'<p class="wrap">'+esc(text)+'</p>';
const field=(name,label,limit=2000,value='')=>'<label>'+label+'<textarea name="'+name+'" required maxlength="'+limit+'">'+esc(value)+'</textarea></label>';
const item=(name,id)=>hidden(name,id);
const roles=['viewer','editor','manager'];
const selector=(role,own=true)=>'<label>Role<select name="role">'+roles.filter(r=>own||r!=='manager').map(r=>'<option '+(role===r?'selected':'')+'>'+r+'</option>').join('')+'</select></label>';
const date=at=>new Date(at).toISOString().slice(0,10);
const routes=['/branding','/project-grant','/project-revoke','/project-role','/shared-edit','/shared-leave','/workspace','/manage','/team','/rename','/invite','/retry-invite','/accept','/withdraw','/role','/remove','/project','/instructions','/archive','/ticket','/reply','/close'];
export function workspace({db,auth,origin,health}){
  db.exec(`
    CREATE TABLE IF NOT EXISTS payments(invoice TEXT PRIMARY KEY,amount INTEGER NOT NULL,currency TEXT NOT NULL,received INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS subscription_health(sub TEXT PRIMARY KEY,status TEXT NOT NULL,at INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS teams(id INTEGER PRIMARY KEY,owner INTEGER NOT NULL REFERENCES users ON DELETE CASCADE,name TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS members(team INTEGER REFERENCES teams ON DELETE CASCADE,uid INTEGER REFERENCES users ON DELETE CASCADE,role TEXT NOT NULL,PRIMARY KEY(team,uid));
    CREATE TABLE IF NOT EXISTS invites(team INTEGER REFERENCES teams ON DELETE CASCADE,email TEXT NOT NULL,role TEXT NOT NULL,expires INTEGER NOT NULL,PRIMARY KEY(team,email));
    CREATE TABLE IF NOT EXISTS invite_delivery(
      team INTEGER NOT NULL,email TEXT NOT NULL,attempt TEXT NOT NULL,started INTEGER NOT NULL,
      state TEXT NOT NULL CHECK(state IN ('sending','submitted','failed')),
      PRIMARY KEY(team,email),FOREIGN KEY(team,email) REFERENCES invites(team,email) ON DELETE CASCADE
    );
    CREATE TABLE IF NOT EXISTS projects(id INTEGER PRIMARY KEY,team INTEGER REFERENCES teams ON DELETE CASCADE,url TEXT NOT NULL,notes TEXT NOT NULL,UNIQUE(team,url));
    CREATE TABLE IF NOT EXISTS tickets(id INTEGER PRIMARY KEY,uid INTEGER REFERENCES users ON DELETE CASCADE,title TEXT NOT NULL,closed INTEGER DEFAULT 0,created INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS messages(id INTEGER PRIMARY KEY,ticket INTEGER REFERENCES tickets ON DELETE CASCADE,staff INTEGER NOT NULL,body TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS activity(id INTEGER PRIMARY KEY,team INTEGER REFERENCES teams ON DELETE CASCADE,actor INTEGER REFERENCES users ON DELETE SET NULL,event TEXT NOT NULL,at INTEGER NOT NULL);
  `);
  const get=(sql,...args)=>db.prepare(sql).get(...args);
  const all=(sql,...args)=>db.prepare(sql).all(...args);
  const run=(sql,...args)=>db.prepare(sql).run(...args);
  function write(fn){
    db.exec('BEGIN IMMEDIATE');
    try{const result=fn();db.exec('COMMIT');return result;}
    catch(error){db.exec('ROLLBACK');throw error;}
  }
  const lease=60000;
  const submissions=new Map();
  function delivery(team,email){
    // A late response must never overwrite a new attempt or a replacement invitation.
    const attempt=randomUUID();
    run(`INSERT INTO invite_delivery(team,email,attempt,started,state) VALUES(?,?,?,?,'sending')
      ON CONFLICT(team,email) DO UPDATE SET attempt=excluded.attempt,started=excluded.started,state='sending'`,
      team.id,email,attempt,Date.now());
    return async ()=>{
      const submission=new AbortController();
      submissions.set(attempt,submission);
      let state='submitted';
      try{
        await auth.notify(email,'VibePort workspace invitation','Sign in or create an account with this email, then accept the invitation to '+team.name+' in your workspace.\n'+origin.origin+'/workspace',submission.signal);
      }catch{state='failed';}finally{submissions.delete(attempt);}
      try{
        run('UPDATE invite_delivery SET state=? WHERE team=? AND email=? AND attempt=?',state,team.id,email,attempt);
      }catch{
        // The invitation already exists. Its lease makes an uncertain attempt recoverable.
        console.error(JSON.stringify({event:'invite_status_unavailable',at:new Date().toISOString()}));
      }
    };
  }
  const access=projectAccess(db);
  const report=reports(db);
  const review=reviews({db,auth,origin});
  function tickets(user,owner){
    const list=owner?all('SELECT * FROM tickets ORDER BY closed,id DESC LIMIT 100'):all('SELECT * FROM tickets WHERE uid=? ORDER BY id DESC LIMIT 50',user.id);
    const thread=t=>'<details><summary>#'+t.id+' · '+esc(t.title)+' · '+(t.closed?'Closed':'Open')+'</summary>'+
      all('SELECT * FROM messages WHERE ticket=? ORDER BY id',t.id).map(m=>'<p class="wrap"><b>'+(m.staff?'Support':'Customer')+'</b> · '+esc(m.body)+'</p>').join('')+
      (t.closed?'':form('/reply',item('ticket',t.id)+field('body','Reply'),'Send reply')+form('/close',item('ticket',t.id),'Close ticket','secondary'))+'</details>';
    return panel('Support tickets',list.map(thread).join('')+(!owner?'<details><summary>Open a private ticket</summary>'+
      form('/ticket',input('title','Subject','text','maxlength="100"')+field('body','Describe the issue without credentials or customer data'),'Open ticket')+'</details>':(!list.length?'<p>All caught up.</p>':'')));
  }
  return async ctx=>{
    const {url,page,user,owner,redirect,data,req}=ctx;
    const path=url.pathname;
    if(path==='/health/start'||path==='/health/revoke')return health.manage(ctx,origin);
    if(path==='/manage/reports')return report(ctx);
    if(!routes.includes(path))return review.handle(ctx);
    if(!user)return redirect('/login');
    const staff=path==='/manage';
    check((staff||path==='/workspace')===(req.method==='GET'),405);
    const uid=user.id;
    const str=(key,max)=>{const v=(data.get(key)||'').trim();check(v&&v.length<=max);return v;};
    const id=key=>{const v=Number(data.get(key));check(Number.isSafeInteger(v)&&v>0);return v;};
    if(staff){
      check(owner,403);
      const metrics=['users','subscriptions','devices','projects','tickets'].map(t=>panel(t[0].toUpperCase()+t.slice(1),'<div class="price">'+get('SELECT COUNT(*) AS n FROM '+t).n+'</div>')).join('');
      const clients=all('SELECT u.email,u.created,count(s.sub) n FROM users u LEFT JOIN subscriptions s ON s.uid=u.id GROUP BY u.id ORDER BY u.id DESC LIMIT 100');
      const totals=await invoices(db,'all');
      const revenue=totals.map(x=>row(esc(x.currency.toUpperCase())+' · '+x.n+' paid invoices',esc(x.total)+' minor units')).join('');
      const failures=all('SELECT l.sub,u.email FROM subscription_health h JOIN licenses l ON h.sub=l.sub JOIN subscriptions s ON s.sub=l.sub JOIN users u ON s.uid=u.id WHERE h.status=?','payment_failed');
      const billing=panel('Recorded payments',revenue||'<p>No paid invoices recorded yet.</p>')+panel('Payment follow-up',failures.map(f=>row(esc(f.email),'Payment failed')).join('')||'<p>No outstanding payment alerts.</p>');
      return page('Operations','<h1>Operations</h1><a href="/manage/reports">Invoice and license reports</a><div class="grid">'+metrics+'</div>'+billing+panel('Recent accounts',clients.map(u=>row(esc(u.email),date(u.created)+' · '+u.n+' subscriptions')).join(''))+tickets(user,true));
    }
    if(req.method==='POST'){
      if(path==='/shared-edit'||path==='/shared-leave'){
        write(()=>access.useShared(path,uid,id('project'),data));
        return redirect('/workspace');
      }
      if(path==='/ticket'){
        const body=str('body',2000);
        const ticket=run('INSERT INTO tickets(uid,title,created) VALUES(?,?,?)',uid,str('title',100),Date.now()).lastInsertRowid;
        run('INSERT INTO messages(ticket,staff,body) VALUES(?,0,?)',ticket,body);
        return redirect('/workspace');
      }
      if(path==='/reply'||path==='/close'){
        const t=get('SELECT * FROM tickets WHERE id=?',id('ticket'));
        check(t&&!t.closed&&(t.uid===uid||owner),403);
        if(path==='/close')run('UPDATE tickets SET closed=1 WHERE id=?',t.id);
        else run('INSERT INTO messages(ticket,staff,body) VALUES(?,?,?)',t.id,Number(owner&&t.uid!==uid),str('body',2000));
        return redirect(owner&&t.uid!==uid?'/manage':'/workspace');
      }
      if(path==='/team'){
        const team=write(()=>{
          const created=run('INSERT INTO teams(owner,name) VALUES(?,?)',uid,str('name',70)).lastInsertRowid;
          run('INSERT INTO activity(team,actor,event,at) VALUES(?,?,?,?)',created,uid,'Created workspace',Date.now());
          return created;
        });
        return redirect('/workspace?team='+team);
      }
      if(path==='/accept'){
        const team=id('team');
        write(()=>{
          const r=run('INSERT OR IGNORE INTO members(team,uid,role) SELECT team,?,role FROM invites WHERE team=? AND email=? AND expires>?',uid,team,user.email,Date.now());
          check(r.changes,409);
          run('DELETE FROM invites WHERE team=? AND email=?',team,user.email);
          run('INSERT INTO activity(team,actor,event,at) VALUES(?,?,?,?)',team,uid,'Joined workspace',Date.now());
        });
        return redirect('/workspace?team='+team);
      }
    }
    const memberships=()=>all("SELECT t.*,CASE WHEN t.owner=? THEN 'owner' ELSE m.role END AS access FROM teams t LEFT JOIN members m ON m.team=t.id AND m.uid=? WHERE t.owner=? OR m.uid=? ORDER BY t.id",uid,uid,uid,uid);
    const invitations=req.method==='GET'?all('SELECT i.*,t.name FROM invites i JOIN teams t ON i.team=t.id WHERE email=? AND expires>?',user.email,Date.now()):[];
    const invites=invitations.map(i=>row('Join '+esc(i.name)+' · '+i.role,form('/accept',item('team',i.team),'Accept invitation'))).join('');
    const teams=memberships();
    const teamId=req.method==='POST'?id('team'):Number(url.searchParams.get('team')||teams[0]?.id);
    const team=teams.find(t=>t.id===teamId);
    if(!team&&req.method==='GET'&&!teams.length&&!url.searchParams.has('team')){
      return page('Workspace','<h1>Workspace</h1>'+invites+review.inbox(uid)+access.shared(uid)+
        form('/team',input('name','New workspace'),'Create workspace')+tickets(user,false));
    }
    check(team,403);
    function rights(t){
      const own=t.owner===uid,manage=own||t.access==='manager';
      return {own,manage,edit:manage||t.access==='editor'};
    }
    const tag=item('team',teamId);
    if(req.method==='POST'){
      let notify,cancel;
      write(()=>{
        const team=memberships().find(t=>t.id===teamId);
        check(team,403);
        const {own,manage,edit}=rights(team);
        const role=data.get('role');
        const project=()=>{const p=get('SELECT id FROM projects WHERE team=? AND id=?',teamId,id('project'));check(p,403);return p.id;};
        switch(path){
          case '/branding':
            check(own,403);review.print.save(teamId,data);break;
          case '/rename':
            check(own,403);run('UPDATE teams SET name=? WHERE id=?',str('name',70),teamId);break;
          case '/invite':{
            check(manage&&roles.includes(role)&&(own||role!=='manager'),403);
            const email=address(data.get('email'));
            check(!get('SELECT 1 FROM users WHERE email=? AND (id=? OR id IN (SELECT uid FROM members WHERE team=?))',email,team.owner,teamId),409);
            run('DELETE FROM invites WHERE team=? AND email=? AND expires<=?',teamId,email,Date.now());
            const saved=run('INSERT INTO invites(team,email,role,expires) VALUES(?,?,?,?) ON CONFLICT(team,email) DO NOTHING',teamId,email,role,Date.now()+604800000);
            if(!saved.changes){
              check(get('SELECT role FROM invites WHERE team=? AND email=?',teamId,email).role===role,409);
              return;
            }
            auth.limit('invite:'+uid,15);
            notify=delivery(team,email);
            break;
          }
          case '/retry-invite':{
            check(manage,403);
            const email=address(data.get('email'));
            const current=get(`SELECT i.role,d.state,d.started FROM invites i LEFT JOIN invite_delivery d USING(team,email)
              WHERE i.team=? AND i.email=? AND i.expires>?`,teamId,email,Date.now());
            check(current,409);
            check(own||current.role!=='manager',403);
            check(!current.state||current.state==='failed'||(current.state==='sending'&&current.started<=Date.now()-lease),409);
            auth.limit('invite:'+uid,15);
            notify=delivery(team,email);
            break;
          }
          case '/withdraw':{
            check(manage,403);
            const email=address(data.get('email'));
            cancel=get('SELECT attempt FROM invite_delivery WHERE team=? AND email=?',teamId,email)?.attempt;
            run('DELETE FROM invites WHERE team=? AND email=?',teamId,email);
            break;
          }
          case '/role':
            check(own&&roles.includes(role),403);check(run('UPDATE members SET role=? WHERE uid=? AND team=?',role,id('uid'),teamId).changes,404);break;
          case '/remove':
            check(own,403);check(run('DELETE FROM members WHERE uid=? AND team=?',id('uid'),teamId).changes,404);break;
          case '/project':{
            check(edit,403);
            let site;
            try{site=new URL(str('url',256));}catch{check(false);}
            check(site.protocol==='https:'&&!site.username&&!site.password&&!site.hash&&!site.search);
            const saved=run('INSERT OR IGNORE INTO projects(team,url,notes) VALUES(?,?,?)',teamId,site.href.replace(/\/$/,''),str('notes',3000));
            check(saved.changes,409);break;
          }
          case '/project-grant':
          case '/project-role':
          case '/project-revoke':
            check(manage,403);access.manage(path,project(),data);break;
          case '/instructions':{
            check(edit,403);
            const pid=project();
            check(hash(get('SELECT notes FROM projects WHERE id=?',pid).notes)===data.get('revision'),409);
            run('UPDATE projects SET notes=? WHERE id=? AND team=?',str('notes',3000),pid,teamId);break;
          }
          case '/archive':
            check(manage,403);run('DELETE FROM projects WHERE id=? AND team=?',project(),teamId);break;
          default:check(false,404);
        }
        run('INSERT INTO activity(team,actor,event,at) VALUES(?,?,?,?)',teamId,uid,path.slice(1),Date.now());
      });
      if(cancel)submissions.get(cancel)?.abort();
      if(notify)await notify();
      return redirect('/workspace?team='+teamId);
    }
    const {own,manage,edit}=rights(team);
    check(path==='/workspace',404);
    const projects=all('SELECT * FROM projects WHERE team=? ORDER BY id DESC',teamId);
    const sites=projects.map(p=>'<details><summary>'+esc(p.url)+'</summary>'+para(p.notes)+
      (edit?form('/instructions',tag+item('project',p.id)+hidden('revision',hash(p.notes))+field('notes','Shared instructions',3000,p.notes),'Save instructions'):'')+
      health.panel(p.id,own)+(manage?access.controls(p):'')+review.controls(p.id,manage)+(manage?form('/archive',tag+item('project',p.id),'Remove project','danger'):'')+'</details>').join('');
    const members=all('SELECT m.*,u.email FROM members m JOIN users u ON m.uid=u.id WHERE m.team=?',teamId);
    const people=members.map(m=>'<details><summary>'+esc(m.email)+' · '+m.role+'</summary>'+(own?form('/role',tag+item('uid',m.uid)+selector(m.role),'Change role')+form('/remove',tag+item('uid',m.uid),'Remove','danger'):'')+'</details>').join('');
    const pending=manage?all(`SELECT i.email,i.role,d.started,d.state FROM invites i LEFT JOIN invite_delivery d USING(team,email)
      WHERE i.team=? AND i.expires>?`,teamId,Date.now()).map(i=>{
      const sending=i.state==='sending'&&i.started>Date.now()-lease;
      const status=sending?'Sending email':i.state==='submitted'?'Email submitted':
        i.state==='failed'?'Email submission failed. The invitation is active.':'Email status unknown. Retrying may send another copy.';
      const fields=tag+item('email',i.email);
      const retry=!sending&&i.state!=='submitted'&&(own||i.role!=='manager');
      return row(esc(i.email)+' · Invited · '+status,(retry?form('/retry-invite',fields,'Retry email'):'')+
        form('/withdraw',fields,'Withdraw','secondary'));
    }).join(''):'';
    const history=all('SELECT a.*,u.email FROM activity a LEFT JOIN users u ON u.id=a.actor WHERE a.team=? ORDER BY a.id DESC LIMIT 20',teamId);
    return page('Workspace','<span class="eyebrow">'+esc(user.email)+' · '+team.access+'</span><h1>'+esc(team.name)+'</h1>'+invites+review.inbox(uid)+access.shared(uid)+
      '<div class="actions">'+teams.map(t=>'<a href="/workspace?team='+t.id+'">'+esc(t.name)+'</a>').join('')+'<a class="btn" href="/download">Download ZIP</a><a href="/billing">Licenses &amp; billing</a></div><div class="grid">'+
      panel('Site projects','<p>Shared instructions for your team. Adding a URL grants no remote access.</p>'+sites+
        (edit?'<details><summary>Add project</summary>'+form('/project',tag+input('url','HTTPS site address','url')+field('notes','Instructions',3000),'Save project')+'</details>':''))+
      panel('Team',para('Owner · '+get('SELECT email FROM users WHERE id=?',team.owner).email)+people+pending+
        (manage?'<details><summary>Invite a teammate</summary>'+form('/invite',tag+input('email','Work email','email')+selector('viewer',own),'Send invitation')+'</details>':''))+'</div>'+
      panel('Recent activity',history.map(a=>row(esc(a.email||'Former user')+' · '+esc(a.event),date(a.at))).join('')||'<p>No changes yet.</p>')+
      (own?review.print.settings(teamId):'')+tickets(user,false)+'<details><summary>Workspace and account settings</summary>'+form('/team',input('name','New workspace'),'Create workspace')+
      (own?form('/rename',tag+input('name','Rename workspace'),'Rename'):'')+'<hr><p>Account deletion permanently removes your owned workspaces, projects and tickets.</p>'+form('/delete-account',auth.pw('current'),'Permanently delete account','danger')+'</details>');
  };
}
