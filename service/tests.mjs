import assert from 'node:assert/strict';
import {once} from 'node:events';
import Stripe from 'stripe';
import {licensing} from './server.mjs';
const env={PUBLIC_URL:'http://127.0.0.1:8787',LICENSE_DATABASE:':memory:',STRIPE_WEBHOOK_SECRET:'fixture-secret',PRICE_SOLO:'price_solo',PRICE_STUDIO:'price_studio',PRICE_AGENCY:'price_agency'};
const stripe=new Stripe('sk_test_local_fixture');
const checkout={id:'cs_fixture',status:'complete',url:'https://checkout.stripe.com/fixture',mode:'subscription',subscription:'sub_fixture',customer:'cus_fixture'};
const sub={id:'sub_fixture',customer:'cus_fixture',status:'active',items:{data:[{price:{id:env.PRICE_SOLO}}]}};
stripe.checkout.sessions.create=async args=>{checkout.metadata=args.metadata;return checkout};
stripe.checkout.sessions.retrieve=async()=>checkout;
stripe.subscriptions.retrieve=async()=>sub;
stripe.billingPortal.sessions.create=async()=>({url:'https://billing.stripe.com/fixture'});
const app=licensing(env,stripe);app.listen(0,'127.0.0.1');await once(app,'listening');
try{
 const base='http://127.0.0.1:'+app.address().port;
 const post=(path,body,headers={})=>fetch(base+path,{method:'POST',redirect:'manual',body,headers:{origin:env.PUBLIC_URL,...headers}});
 const res=await post('/checkout','plan=solo');assert.equal(res.status,303);
 const cookie=res.headers.get('set-cookie').split(';')[0];
 const claim=()=>fetch(base+'/claim?session_id=cs_fixture',{headers:{cookie}});
 const html=await (await claim()).text();const key=html.match(/vpl_[0-9a-f]{64}/)[0];assert.equal((await claim()).status,409);
 const verify=(id,path='/api/verify')=>post(path,JSON.stringify({site:id.repeat(64)}),{authorization:'Bearer '+key});
 assert.equal((await verify('a')).status,200);assert.equal((await verify('b')).status,403);
 assert.equal((await verify('a','/api/release')).status,200);assert.equal((await verify('b')).status,200);
 for(const plan of ['studio','agency']){
   sub.items.data[0].price.id='price_'+plan;
   assert.equal((await (await verify('b')).json()).plan,plan);
 }
 sub.status='canceled';assert.equal((await verify('b')).status,403);
 sub.status='active';assert.equal((await post('/portal','key='+key)).status,303);
 const payload=JSON.stringify({id:'evt_fixture',type:'customer.subscription.deleted',data:{object:sub}});
 assert.equal((await post('/webhook',payload)).status,400);
 const signature=stripe.webhooks.generateTestHeaderString({payload,secret:env.STRIPE_WEBHOOK_SECRET});
 assert.equal((await post('/webhook',payload,{'stripe-signature':signature})).status,200);
 assert.equal((await verify('b')).status,401);
 console.log('PASS simulated checkout, one-time claim, three plans, capacity, release, portal, cancellation and signed webhook');
}finally{app.close();}
