import {isIP} from 'node:net';
import {createServer} from 'node:http';
import {DatabaseSync} from 'node:sqlite';
import {randomBytes,createHash} from 'node:crypto';
import {pathToFileURL} from 'node:url';
import Stripe from 'stripe';
import {website} from './site/index.mjs';

const sha = value => createHash('sha256').update(value).digest('hex');
const random = () => randomBytes(32).toString('hex');
const guard = (ok, status=400) => { if(!ok) throw Object.assign(new Error('Request declined'),{statusCode:status}); };
const shape = value => /^[a-zA-Z0-9_-]{1,200}$/.test(value||'');
const screen = (heading,content) => '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'+heading+'</title><style>body{background:#eaf2ee;color:#173c34;font:17px/1.6 system-ui;max-width:720px;margin:10vh auto;padding:1em}main{background:white;border-radius:20px;padding:2em}button{background:#09594b;border:0;color:white;border-radius:9px;font:inherit;padding:.6em 1em;margin:.4em 0;cursor:pointer}code{overflow-wrap:anywhere}h1{line-height:1.22}</style><main><strong>VibePort</strong><h1>'+heading+'</h1>'+content+'</main></html>';
export function licensing(env=process.env,stripe,sendMail){
  const paid=env.BILLING_ENABLED==='true';
  if(paid&&!stripe)stripe=new Stripe(env.STRIPE_SECRET_KEY);
  const origin=new URL(env.PUBLIC_URL);
  const local=origin.hostname==='127.0.0.1'||origin.hostname==='localhost';
  guard(origin.protocol==='https:'||local);guard(!origin.username&&!origin.password);
  guard(Boolean(env.LICENSE_DATABASE)&&origin.pathname==='/'&&!origin.search&&!origin.hash);
  if(paid)guard(Boolean(env.STRIPE_WEBHOOK_SECRET));
  const cfg={solo:[env.PRICE_SOLO,1],studio:[env.PRICE_STUDIO,5],agency:[env.PRICE_AGENCY,25]};
  const values=Object.values(cfg).map(v=>v[0]);
  if(paid)guard(values.every(p=>shape(p)&&p.startsWith('price_'))&&new Set(values).size===3);
  const db=new DatabaseSync(env.LICENSE_DATABASE);
  db.exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=3000; CREATE TABLE IF NOT EXISTS licenses(sub TEXT PRIMARY KEY, customer TEXT NOT NULL, license_digest TEXT UNIQUE NOT NULL, claim_digest TEXT NOT NULL); CREATE TABLE IF NOT EXISTS devices(sub TEXT NOT NULL, site TEXT NOT NULL, created INTEGER NOT NULL, PRIMARY KEY(sub,site)); CREATE TABLE IF NOT EXISTS events(id TEXT PRIMARY KEY, received INTEGER NOT NULL);');
  const get=(sql,...p)=>db.prepare(sql).get(...p);
  const run=(sql,...p)=>db.prepare(sql).run(...p);
  function tier(sub){
    const id=sub.items?.data?.[0]?.price?.id;
    const plan=Object.keys(cfg).find(k=>cfg[k][0]===id);
    if(!plan||!['active','trialing'].includes(sub.status))return null;
    return {plan,limit:cfg[plan][1]};
  }
  const siteApp=website({db,env,origin,local,sendMail,tier,stripe,paid});
  const requests=new Map();
  function transaction(fn){
    db.exec('BEGIN IMMEDIATE');
    try{const value=fn();db.exec('COMMIT');return value;}
    catch(error){db.exec('ROLLBACK');throw error;}
  }
  const ended=id=>get('SELECT 1 FROM ended WHERE sub=?',id);
  function customerFor(session){
    const uid=Number(session.metadata?.account);
    guard(Number.isSafeInteger(uid)&&uid>0,403);
    const account=get('SELECT id,email FROM users WHERE id=?',uid);
    guard(account&&sha(account.email)===session.metadata.identity,403);
    return account;
  }
  function releaseCheckout(session){
    run('DELETE FROM checkouts WHERE claim=? AND (sid IS NULL OR sid=?)',session.metadata.claim,session.id);
  }
  function reserve(user,plan,nonce){
    return transaction(()=>{
      guard(!get('SELECT 1 FROM subscriptions WHERE uid=?',user.id),409);
      run('INSERT OR IGNORE INTO checkouts(uid,plan,claim,created) VALUES(?,?,?,?)',user.id,plan,sha(nonce),Date.now());
      const row=get('SELECT * FROM checkouts WHERE uid=?',user.id);
      guard(row.plan===plan,409);
      return row;
    });
  }
  const app=createServer(async(req,res)=>{
    const html=(code,body)=>{res.writeHead(code,{'Content-Type':'text/html; charset=utf-8'});res.end(body);};
    const json=(code,body)=>{res.writeHead(code,{'Content-Type':'application/json'});res.end(JSON.stringify(body));};
    const redirect=url=>{res.writeHead(303,{Location:url});res.end();};
    res.setHeader('Cache-Control','no-store');res.setHeader('Referrer-Policy','strict-origin');
    res.setHeader('X-Content-Type-Options','nosniff');
    res.setHeader('Content-Security-Policy',"default-src 'none'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self' https://checkout.stripe.com https://billing.stripe.com");
    try{
      const url=new URL(req.url,origin);const route=req.method+' '+url.pathname;
      guard(url.origin===origin.origin,400);
      if(route==='GET /healthz'){
        guard(get('SELECT count(*) AS n FROM sqlite_schema WHERE type=? AND name IN (?,?,?,?)','table','users','projects','reviews','licenses').n===4,503);
        return json(200,{ready:true});
      }
      if(req.method==='GET'&&route!=='GET /claim')return await siteApp.handle({req,res,url,html,redirect});
      if(route==='GET /claim')guard(paid,404);
      if(route==='GET /claim'){
        const session=url.searchParams.get('session_id');guard(shape(session));
        const cookie=req.headers.cookie?.match(/(?:^|; )vpc=([0-9a-f]{64})(?:;|$)/)?.[1];guard(cookie,403);
        const check=await stripe.checkout.sessions.retrieve(session);
        guard(check.mode==='subscription'&&check.status==='complete'&&check.metadata?.claim===sha(cookie)&&shape(check.subscription),403);
        const sub=await stripe.subscriptions.retrieve(check.subscription);
        guard(tier(sub)&&sub.customer===check.customer,403);
        const user=siteApp.identify(req);
        if(check.metadata.account)guard(user&&String(user.id)===check.metadata.account&&sha(user.email)===check.metadata.identity,403);
        const key='vpl_'+random();
        transaction(()=>{
          guard(!ended(sub.id),409);
          if(check.metadata.account)customerFor(check);
          const saved=run(`INSERT INTO licenses VALUES (?,?,?,?) ON CONFLICT(sub) DO UPDATE SET
            license_digest=excluded.license_digest,claim_digest=excluded.claim_digest
            WHERE licenses.customer=excluded.customer AND licenses.claim_digest='pending:'||excluded.claim_digest`,
            sub.id,sub.customer,sha(key),sha(cookie));
          guard(saved.changes===1,409);
          if(check.metadata.account){siteApp.attach(sub.id,user.id);releaseCheckout(check);}
        });
        res.setHeader('Set-Cookie','vpc=; Max-Age=0; Path=/; HttpOnly; SameSite=Lax'+(local?'':'; Secure'));
        return html(200,screen('Save this license key','<p>You can view this key once. Store it in a password manager. Configure it on your WordPress server.</p><code>'+key+'</code><p><a href="/billing">Manage billing</a></p>'));
      }
      guard(req.method==='POST',404);
      let length=0;const chunks=[];
      for await(const chunk of req){length+=chunk.length;guard(length<=512000,413);chunks.push(chunk);}
      const raw=Buffer.concat(chunks);
      if(route==='POST /webhook'){
        guard(paid,404);
        let event;
        try{event=stripe.webhooks.constructEvent(raw,req.headers['stripe-signature'],env.STRIPE_WEBHOOK_SECRET);}catch{guard(false);}
        if(get('SELECT id FROM events WHERE id=?',event.id))return json(200,{received:true});
        if(event.type==='invoice.paid'||event.type==='invoice.payment_failed'){
          const invoice=event.data.object;
          const id=invoice.parent?.subscription_details?.subscription||invoice.subscription;
          const paidEvent=event.type==='invoice.paid';
          // Ignore invoices for other businesses sharing the same Stripe account.
          const ours=id&&get('SELECT customer FROM licenses WHERE sub=?',id);
          if(ours&&ours.customer===invoice.customer){
            const at=Number(event.created)*1000;
            guard(Number.isSafeInteger(at)&&at>0&&at<8640000000000000);
            if(paidEvent){
              guard(Number.isSafeInteger(invoice.amount_paid)&&/^[a-z]{3}$/.test(invoice.currency));
              run('INSERT OR IGNORE INTO payments VALUES(?,?,?,?)',invoice.id,invoice.amount_paid,invoice.currency,at);
            }
            run(`INSERT INTO subscription_health VALUES(?,?,?) ON CONFLICT(sub) DO UPDATE SET
              status=excluded.status,at=excluded.at WHERE subscription_health.at<excluded.at OR (subscription_health.at=excluded.at AND excluded.status='paid')`,
              id,paidEvent?'paid':'payment_failed',at);
          }else if(id&&!ended(id)&&invoice.lines?.data?.some(line=>values.includes(line.price?.id||line.pricing?.price_details?.price))){
            // Let the provider retry when the first invoice precedes the checkout event.
            guard(false,503);
          }
        }
        const done=event.data.object;
        if(event.type==='checkout.session.expired'&&done.metadata?.claim)releaseCheckout(done);
        if(['checkout.session.completed','checkout.session.async_payment_succeeded','checkout.session.async_payment_failed'].includes(event.type)
          &&done.mode==='subscription'&&done.status==='complete'&&done.metadata?.account){
          guard(shape(done.subscription)&&shape(done.id));
          const sub=ended(done.subscription)?null:await stripe.subscriptions.retrieve(done.subscription);
          transaction(()=>{
            if(!ended(done.subscription)){
              guard(sub.id===done.subscription&&sub.customer===done.customer,403);
              if(!['canceled','incomplete_expired'].includes(sub.status)){
                const u=customerFor(done);
                // Keep an inactive subscription linked during asynchronous settlement.
                // Verification still rechecks the live plan and active status.
                run('INSERT OR IGNORE INTO licenses VALUES (?,?,?,?)',sub.id,sub.customer,sha(random()),'pending:'+done.metadata.claim);
                guard(get('SELECT 1 FROM licenses WHERE sub=? AND customer=?',sub.id,sub.customer),409);
                siteApp.attach(sub.id,u.id);
              }
            }
            releaseCheckout(done);
          });
        }
        if(event.type==='customer.subscription.deleted'){
          const id=done.id;
          transaction(()=>{
            run('INSERT OR IGNORE INTO ended VALUES(?)',id);
            siteApp.remove(id);
            run('DELETE FROM subscription_health WHERE sub=?',id);
            run('DELETE FROM devices WHERE sub=?',id);
            run('DELETE FROM licenses WHERE sub=?',id);
          });
        }
        run('INSERT OR IGNORE INTO events VALUES (?,?)',event.id,Date.now());
        return json(200,{received:true});
      }
      const peer=req.socket.remoteAddress;
      const proxied=env.TRUST_LOCAL_PROXY==='true'&&['127.0.0.1','::1','::ffff:127.0.0.1'].includes(peer);
      const address=proxied?req.headers['x-real-ip']:peer;
      guard(typeof address==='string'&&isIP(address));
      req.clientAddress=address;
      const now=Math.floor(Date.now()/60000);
      if(requests.size>4096)for(const [ip,v] of requests)if(v.minute!==now)requests.delete(ip);
      const rate=requests.get(address);
      if(!rate||rate.minute!==now)requests.set(address,{minute:now,count:0});
      guard(++requests.get(address).count<180,429);
      const health=route.match(/^POST \/api\/health\/(pair|disconnect|publish)$/);
      if(health)return json(200,siteApp.health.api(health[1],req,raw));
      if(!['POST /api/verify','POST /api/release','POST /portal','POST /checkout'].includes(route))
        return await siteApp.handle({req,res,url,html,redirect,raw});
      guard(paid,404);
      const form=new URLSearchParams(raw.toString());
      if(route==='POST /checkout'||route==='POST /portal')guard(req.headers.origin===origin.origin,403);
      if(route==='POST /checkout'){
        const plan=form.get('plan');guard(Object.hasOwn(cfg,plan));
        const user=siteApp.identify(req);
        if(!user)return redirect('/login?next=pricing');
        const nonce=random();
        const pending=reserve(user,plan,nonce);
        guard(pending.sid||Date.now()-pending.created<23*3600000,409);
        const session=pending.sid?await stripe.checkout.sessions.retrieve(pending.sid):
          await stripe.checkout.sessions.create({mode:'subscription',line_items:[{price:cfg[plan][0],quantity:1}],
            allow_promotion_codes:true,customer_email:user.email,
            metadata:{claim:pending.claim,account:String(user.id),identity:sha(user.email)},
            success_url:origin.origin+'/claim?session_id={CHECKOUT_SESSION_ID}',cancel_url:origin.origin+'/billing'},
            {idempotencyKey:'vibeport-'+pending.claim});
        guard(shape(session.id)&&session.metadata?.claim===pending.claim,409);
        if(session.status==='expired'){releaseCheckout(session);return redirect('/pricing');}
        if(session.status==='complete')return redirect('/billing');
        guard(session.status==='open'&&session.url,409);
        guard(run('UPDATE checkouts SET sid=? WHERE uid=? AND claim=?',session.id,user.id,pending.claim).changes,409);
        if(pending.claim===sha(nonce))
          res.setHeader('Set-Cookie','vpc='+nonce+'; Max-Age=7200; Path=/; HttpOnly; SameSite=Lax'+(local?'':'; Secure'));
        return redirect(session.url);
      }
      const key=route==='POST /portal'?form.get('key'):req.headers.authorization?.replace(/^Bearer /,'');
      guard(/^vpl_[a-f0-9]{64}$/.test(key||''),401);
      const rec=get('SELECT * FROM licenses WHERE license_digest=?',sha(key));guard(rec,401);
      if(route==='POST /portal'){
        const account=siteApp.identify(req);
        guard(account&&get('SELECT 1 FROM subscriptions WHERE sub=? AND uid=?',rec.sub,account.id),403);
        const session=await stripe.billingPortal.sessions.create({customer:rec.customer,return_url:origin.origin+'/'});
        return redirect(session.url);
      }
      guard(['POST /api/verify','POST /api/release'].includes(route),404);
      let site;try{site=JSON.parse(raw.toString()).site;}catch{guard(false);}
      guard(typeof site==='string'&&/^[0-9a-f]{64}$/.test(site));
      if(route==='POST /api/release'){
        run('DELETE FROM devices WHERE sub=? AND site=?',rec.sub,site);return json(200,{released:true});
      }
      // Always re-read subscription state when a WordPress verification reaches the server.
      const sub=await stripe.subscriptions.retrieve(rec.sub);
      const plan=tier(sub);guard(plan&&sub.customer===rec.customer,403);
      transaction(()=>{
        guard(get('SELECT sub FROM licenses WHERE sub=? AND license_digest=?',rec.sub,sha(key)),401);
        const devices=db.prepare('SELECT site FROM devices WHERE sub=? ORDER BY created,rowid').all(rec.sub).map(r=>r.site);
        const index=devices.indexOf(site);
        guard((index<0?devices.length:index)<plan.limit,403);
        if(index<0)run('INSERT INTO devices VALUES (?,?,?)',rec.sub,site,Date.now());
        run(`INSERT INTO daily_usage VALUES(?,?,1,?) ON CONFLICT(day,plan)
          DO UPDATE SET checks=checks+1,activations=activations+excluded.activations`,
          new Date().toISOString().slice(0,10),plan.plan,Number(index<0));
      });
      return json(200,{...plan,valid:true});
    }catch(e){
      const status=[400,401,403,404,405,409,413,429].includes(e.statusCode)?e.statusCode:503;
      if(res.headersSent)return res.end();
      if(status===401&&e.healthInactive)return json(401,{error:'health_grant_inactive'});
      if(req.headers.accept?.includes('text/html')&&!req.url.startsWith('/api/')&&!req.url.startsWith('/webhook')){
        const reason={400:'Check the fields and try again.',403:'Sign in with the account that has access to this item.',409:'Check the latest status, account address and any pending checkout before retrying.',429:'Too many attempts. Wait a few minutes before retrying.'};
        return html(status,screen('Unable to complete your request','<p>'+(reason[status]||'Please try again later.')+'</p><a href="/workspace">Workspace</a> · <a href="/billing">Billing</a> · <a href="/support">Support</a>'));
      }
      json(status,{error:'Request could not be authorized or completed.'});
    }
  });
  app.on('close',()=>db.close());
  return app;
}
if(process.argv[1]&&import.meta.url===pathToFileURL(process.argv[1]).href){
  process.umask(0o077);
  licensing().listen(Number(process.env.PORT||8787),'127.0.0.1',()=>console.log('VibePort website is listening on loopback.'));
}
