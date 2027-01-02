import {siteHealth} from './health.mjs';
import {readFileSync} from 'node:fs';
import {randomBytes} from 'node:crypto';
import {layout,publicPages,esc} from './pages.mjs';
import {accounts,form,hidden,input,hash,check} from './accounts.mjs';
import {workspace} from './workspace.mjs';
const css=readFileSync(new URL('./style.css',import.meta.url));
const dist=new URL('../../dist/',import.meta.url);
const version='0.12.1';
const filename='VibePort-'+version+'.zip';
const archive=readFileSync(new URL(filename,dist));
const digest=hash(archive);
check(readFileSync(new URL('SHA256SUMS',dist),'utf8').split('\n').includes(digest+'  '+filename),503);

export function website(config){
  const {db,env,origin,stripe,tier,paid}=config;
  const auth=accounts(config);
  const health=siteHealth(db);
  const teams=workspace({...config,auth,health});
  const pages=publicPages(version,paid);
  const get=(q,...args)=>db.prepare(q).get(...args);
  const run=(q,...args)=>db.prepare(q).run(...args);
  const all=(q,...args)=>db.prepare(q).all(...args);
  const ownerMail=env.OWNER_EMAIL?.trim().toLowerCase();
  const billing=['/billing','/key','/link','/devices/remove','/billing/open','/invoices','/billing/abandon'];
  function attach(sub,uid){
    run('INSERT OR IGNORE INTO subscriptions(sub,uid) VALUES(?,?)',sub,uid);
    check(get('SELECT uid FROM subscriptions WHERE sub=?',sub)?.uid===uid,409);
  }
  function remove(sub){run('DELETE FROM subscriptions WHERE sub=?',sub);}
  async function manage(ctx){
    const {user,data,redirect,url,page}=ctx;
    if(!user)return redirect('/login');
    const path=url.pathname;
    if(!paid)return page('Licensing','<h1>Independent preview</h1><p>Billing is disabled. You can install the independent preview without a license.</p><div class="actions"><a class="btn" href="/download">Download ZIP</a><a href="/workspace">Workspace</a></div>');
    if(path==='/link'){
      const key=data.get('key')||'';
      const record=get('SELECT * FROM licenses WHERE license_digest=?',hash(key));
      check(record,403);
      const customer=await stripe.customers.retrieve(record.customer);
      check(customer?.email?.toLowerCase()===user.email,403);
      check(get('SELECT sub FROM licenses WHERE sub=? AND license_digest=?',record.sub,hash(key)),409);
      attach(record.sub,user.id);
      return redirect('/billing');
    }
    const list=all('SELECT l.sub,l.customer FROM licenses l JOIN subscriptions s ON s.sub=l.sub WHERE s.uid=?',user.id);
    const pending=get('SELECT * FROM checkouts WHERE uid=?',user.id);
    if(path==='/billing/abandon'){
      check(pending?.sid,409);
      let state=await stripe.checkout.sessions.retrieve(pending.sid);
      if(state.status==='open')state=await stripe.checkout.sessions.expire(pending.sid);
      check(state.status==='expired'&&state.id===pending.sid,409);
      run('DELETE FROM checkouts WHERE uid=? AND sid=?',user.id,pending.sid);
      return redirect('/billing');
    }
    if(path==='/billing'){
      let html='<h1>Subscriptions</h1><p>Open the billing portal for plan changes, payment details or cancellation.</p>';
      if(pending)html+='<section class="panel"><h2>Pending checkout · '+esc(pending.plan)+'</h2><p>If payment was submitted, wait for confirmation. You can replace your key once the subscription is active.</p>'+
        form('/checkout',hidden('plan',pending.plan),'Resume checkout')+
        (pending.sid?form('/billing/abandon','','Close unpaid checkout','secondary'):'')+'</section>';
      for(const {sub,customer} of list){
        const current=await stripe.subscriptions.retrieve(sub);
        check(current.customer===customer,403);
        const info=tier(current);
        const tag=hidden('sub',sub);
        const devices=all('SELECT site,created FROM devices WHERE sub=? ORDER BY created',sub);
        html+='<section class="panel section"><h2>'+esc(info?.plan||'Inactive')+' · '+esc(current.status)+'</h2><p>'+devices.length+' of '+(info?.limit||0)+' site slots</p>'+
          devices.map(d=>'<div class="row">Site '+esc(d.site.slice(0,12))+' · '+new Date(d.created).toISOString().slice(0,10)+form('/devices/remove',tag+hidden('site',d.site),'Release site','secondary')+'</div>').join('')+
          '<div class="actions">'+form('/billing/open',tag,'Manage billing')+form('/invoices',tag,'Invoices','secondary')+'</div>'+
          '<details><summary>Replace a lost key</summary><p>All installations using this key must be updated. Site assignments are retained. The old key will stop working.</p>'+form('/key',tag+input('confirm','Type REPLACE to confirm'),'Replace key','danger')+'</details></section>';
      }
      return page('Billing',html+'<details><summary>Link an existing license</summary>'+form('/link',input('key','License key for this email','password'),'Link license')+'</details>');
    }
    const record=list.find(x=>x.sub===data.get('sub'));
    check(record,403);
    const {sub,customer}=record;
    if(path==='/devices/remove'){
      check(run('DELETE FROM devices WHERE sub=? AND site=?',sub,data.get('site')||'').changes,404);
      return redirect('/billing');
    }
    if(path==='/key'){
      check(data.get('confirm')==='REPLACE');
      const key='vpl_'+randomBytes(32).toString('hex');
      check(run('UPDATE licenses SET license_digest=?,claim_digest=? WHERE sub=?',hash(key),hash(key+'-reissued'),sub).changes,409);
      return page('New key','<h1>Save your new key</h1><p>This key is shown only once.</p><code>'+key+'</code>');
    }
    if(path==='/billing/open'){
      const portal=await stripe.billingPortal.sessions.create({customer,return_url:origin.origin+'/billing'});
      return redirect(portal.url);
    }
    check(path==='/invoices',404);
    const invoices=await stripe.invoices.list({customer,subscription:sub,limit:50});
    return page('Invoices','<h1>Recent invoices</h1>'+invoices.data.map(i=>{
      const link=i.invoice_pdf&&new URL(i.invoice_pdf);
      return '<div class="row">'+esc(i.number||i.id)+' · '+esc(i.status)+(link?.protocol==='https:'?'<a href="'+esc(link.href)+'">Invoice PDF</a>':'')+'</div>';
    }).join('')+'<a href="/billing">Back to billing</a>');
  }
  async function handle({req,res,url,html,redirect,raw}){
    const path=url.pathname;
    const user=auth.identify(req);
    const owner=!!user&&user.email===ownerMail;
    const page=(title,body,code=200)=>html(code,layout(title,body,user,owner));
    if(req.method==='GET'){
      if(path==='/style.css'){res.writeHead(200,{'Content-Type':'text/css'});return res.end(css);}
      if(path==='/download'){
        res.writeHead(200,{'Content-Disposition':'attachment; filename="'+filename+'"','Content-Type':'application/zip','Content-Length':archive.length,'X-Checksum-Sha256':digest});
        return res.end(archive);
      }
      if(Object.hasOwn(pages,path))return page(...pages[path]);
    }else{
      check(req.method==='POST',405);
      check(req.headers.origin===origin.origin,403);
      check(raw?.length<=16000,413);
    }
    const ctx={req,res,url,page,user,owner,redirect,data:new URLSearchParams(raw?.toString()||'')};
    if(billing.includes(path)){
      check((path==='/billing')===(req.method==='GET'),405);
      return manage(ctx);
    }
    if(await auth.handle(ctx)!==false)return;
    if(await teams(ctx)!==false)return;
    return page('Page not found','<h1>Page not found</h1><a href="/">Home</a>',404);
  }
  return {handle,identify:auth.identify,attach,remove,health};
}
