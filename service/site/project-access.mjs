import {address,check,form,hash,hidden,input} from './accounts.mjs';
import {esc} from './pages.mjs';

const roleSelect=role=>'<label>Project permission<select name="role">'+['viewer','editor'].map(r=>
  '<option '+(role===r?'selected':'')+'>'+r+'</option>').join('')+'</select></label>';
const instructions=value=>hidden('revision',hash(value))+
  '<label>Shared instructions<textarea name="notes" maxlength="3000" required>'+esc(value)+'</textarea></label>';

export function projectAccess(db){
  db.exec(`CREATE TABLE IF NOT EXISTS project_access(
    project INTEGER NOT NULL REFERENCES projects ON DELETE CASCADE,
    uid INTEGER NOT NULL REFERENCES users ON DELETE CASCADE,
    role TEXT NOT NULL CHECK(role IN ('viewer','editor')),
    PRIMARY KEY(project,uid)
  );
  CREATE INDEX IF NOT EXISTS shared_projects ON project_access(uid,project);
  CREATE TRIGGER IF NOT EXISTS replace_project_access AFTER INSERT ON members
  BEGIN
    DELETE FROM project_access WHERE uid=NEW.uid AND project IN (SELECT id FROM projects WHERE team=NEW.team);
  END;`);
  const all=(sql,...values)=>db.prepare(sql).all(...values);
  const get=(sql,...values)=>db.prepare(sql).get(...values);
  const run=(sql,...values)=>db.prepare(sql).run(...values);
  function controls(p){
    const tag=hidden('team',p.team)+hidden('project',p.id);
    const grants=all('SELECT a.uid,a.role,u.email FROM project_access a JOIN users u ON a.uid=u.id WHERE a.project=? ORDER BY u.email',p.id);
    const list=grants.map(g=>{
      const target=tag+hidden('uid',g.uid);
      return '<div><p class="wrap">'+esc(g.email)+' · '+g.role+'</p>'+
        form('/project-role',target+roleSelect(g.role),'Change permission','secondary')+
        form('/project-revoke',target,'Revoke project access','danger')+'</div>';
    }).join('');
    return '<details><summary>Project access ('+grants.length+')</summary><p>Share this site address and its instructions with a verified account. Editors can also change the instructions. Access starts immediately.</p>'+
      list+form('/project-grant',tag+input('email','Verified email','email')+roleSelect('viewer'),'Share project')+'</details>';
  }
  function shared(uid){
    const projects=all('SELECT p.id,p.url,p.notes,a.role FROM project_access a JOIN projects p ON p.id=a.project WHERE a.uid=? ORDER BY p.url',uid);
    if(!projects.length)return '';
    return '<section class="panel"><h2>Projects shared with you</h2>'+projects.map(p=>{
      const tag=hidden('project',p.id);
      return '<details><summary>'+esc(p.url)+' · '+p.role+'</summary><p class="wrap">'+esc(p.notes)+'</p>'+
        (p.role==='editor'?form('/shared-edit',tag+instructions(p.notes),'Save instructions'):'')+
        form('/shared-leave',tag,'Leave project','secondary')+'</details>';
    }).join('')+'</section>';
  }
  function manage(path,project,data){
    const role=data.get('role');
    const target=path==='/project-grant'?get('SELECT id FROM users WHERE email=?',address(data.get('email')))?.id:Number(data.get('uid'));
    check(Number.isSafeInteger(target)&&target>0,409);
    if(path==='/project-revoke'){
      check(run('DELETE FROM project_access WHERE project=? AND uid=?',project,target).changes,404);
      return;
    }
    check(['viewer','editor'].includes(role));
    if(path==='/project-role'){
      check(run('UPDATE project_access SET role=? WHERE project=? AND uid=?',role,project,target).changes,404);
      return;
    }
    const added=run(`INSERT OR IGNORE INTO project_access(project,uid,role)
      SELECT p.id,?,? FROM projects p JOIN teams t ON t.id=p.team
      WHERE p.id=? AND t.owner<>? AND NOT EXISTS (SELECT 1 FROM members m WHERE m.uid=? AND m.team=t.id)`,
      target,role,project,target,target);
    check(added.changes,409);
  }
  function useShared(path,uid,project,data){
    const grant=get('SELECT p.team,p.notes,a.role FROM project_access a JOIN projects p ON p.id=a.project WHERE a.project=? AND a.uid=?',project,uid);
    check(grant,403);
    if(path==='/shared-leave'){
      run('DELETE FROM project_access WHERE project=? AND uid=?',project,uid);
    }else{
      check(grant.role==='editor',403);
      const value=(data.get('notes')||'').trim();
      check(value&&value.length<=3000);
      check(hash(grant.notes)===data.get('revision'),409);
      check(run(`UPDATE projects SET notes=? WHERE id=? AND notes=? AND EXISTS
        (SELECT 1 FROM project_access WHERE uid=? AND project=? AND role='editor')`,
        value,project,grant.notes,uid,project).changes,409);
    }
    run('INSERT INTO activity(team,actor,event,at) VALUES(?,?,?,?)',grant.team,uid,path.slice(1),Date.now());
  }
  return {controls,shared,manage,useShared};
}
