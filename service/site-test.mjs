import assert from 'node:assert/strict';
import {createServer} from 'node:http';
import {once} from 'node:events';
import {readFileSync} from 'node:fs';
import {chromium} from 'playwright';
import {licensing} from './server.mjs';

const sent=[];
const env={PUBLIC_URL:'http://127.0.0.1:8788',LICENSE_DATABASE:':memory:',OWNER_EMAIL:'owner@example.org'};
const app=createServer();
app.listen(0,'127.0.0.1');await once(app,'listening');
const root='http://127.0.0.1:'+app.address().port;
env.PUBLIC_URL=root;
const service=licensing(env,undefined,async message=>sent.push(message));
app.on('request',(req,res)=>service.emit('request',req,res));
app.on('close',()=>service.close());
const submit=(path,params={},cookie='',origin=env.PUBLIC_URL)=>fetch(root+path,{method:'POST',headers:{origin,cookie},body:new URLSearchParams(params),redirect:'manual'});
const get=(path,cookie='')=>fetch(root+path,{headers:{cookie},redirect:'manual'});
const password='local dummy passphrase';
const cookie=response=>response.headers.get('set-cookie').split(';')[0];
const latest=()=>new URL(sent.at(-1).text.split('\n').pop()).searchParams.get('token');
async function create(email){
  assert.equal((await submit('/register',{email})).status,200);
  const token=latest();
  const response=await submit('/verify',{token,password});
  assert.equal(response.status,303);
  assert.equal((await submit('/verify',{token,password})).status,400);
  return cookie(response);
}
let browser;
try{
  assert.equal((await submit('/checkout',{plan:'solo'})).status,404);
  assert.equal((await submit('/register',{email:'user@example.org'},'','https://other.invalid')).status,403);
  const owner=await create(env.OWNER_EMAIL),user=await create('user@example.org'),guest=await create('guest@example.org');
  assert.equal((await get('/manage',guest)).status,403);
  assert.equal((await get('/manage',owner)).status,200);
  assert.equal((await get('/workspace?team=1',user)).status,403);
  const project={team:1,url:'https://client.example.org',notes:'<b>review</b>'};
  assert.equal((await submit('/project',project,owner)).status,303);
  assert.equal((await submit('/invite',{team:1,email:'user@example.org',role:'viewer'},owner)).status,303);
  assert.equal((await submit('/accept',{team:1},guest)).status,409);
  assert.equal((await submit('/accept',{team:1},user)).status,303);
  assert.match(await (await get('/workspace?team=1',user)).text(),/&lt;b&gt;review&lt;\/b&gt;/);
  const edit={team:1,project:1,notes:'New instructions'};
  assert.equal((await submit('/instructions',edit,user)).status,403);
  assert.equal((await submit('/role',{team:1,uid:2,role:'editor'},owner)).status,303);
  assert.equal((await submit('/instructions',edit,user)).status,303);
  assert.equal((await submit('/instructions',{...edit,team:3},guest)).status,403);
  assert.equal((await submit('/remove',{team:1,uid:2},owner)).status,303);
  assert.equal((await get('/workspace?team=1',user)).status,403);
  const digest='a'.repeat(64);
  const request={project:1,email:'guest@example.org',digest,message:'Staging <checkout> revision'};
  assert.equal((await submit('/reviews/request',request,user)).status,403);
  assert.equal((await submit('/reviews/request',{...request,email:env.OWNER_EMAIL},owner)).status,409);
  assert.equal((await submit('/reviews/request',request,owner)).status,303);
  assert.equal(sent.at(-1).to,'guest@example.org');
  assert.match(await (await get('/workspace',guest)).text(),/Review #1/);
  const review=await (await get('/review?id=1',guest)).text();
  assert.match(review,/Staging &lt;checkout&gt; revision/);
  assert.doesNotMatch(review,/New instructions|owner@example.org/);
  assert.equal((await get('/workspace?team=1',guest)).status,403);
  assert.equal((await get('/review?id=1',user)).status,403);
  const decision={id:1,digest,decision:'Approved',message:'Matches my copy'};
  assert.equal((await submit('/reviews/comment',{id:1,message:'Mobile <issue>'},guest)).status,303);
  assert.match(await (await get('/review?id=1',owner)).text(),/Mobile &lt;issue&gt;/);
  assert.equal((await submit('/reviews/decide',decision,owner)).status,403);
  assert.equal((await submit('/reviews/decide',{...decision,digest:'b'.repeat(64)},guest)).status,409);
  assert.equal((await submit('/reviews/decide',decision,guest)).status,303);
  assert.equal((await submit('/reviews/decide',{...decision,decision:'Changes requested'},guest)).status,409);
  assert.equal((await submit('/reviews/comment',{id:1,message:'Late note'},guest)).status,409);
  assert.equal((await submit('/reviews/revoke',{id:1},guest)).status,403);
  assert.equal((await submit('/reviews/revoke',{id:1},owner)).status,303);
  assert.equal((await get('/review?id=1',guest)).status,403);
  assert.match(await (await get('/review?id=1',owner)).text(),/Matches my copy/);
  assert.equal((await submit('/reviews/request',{...request,digest:'c'.repeat(64)},owner)).status,303);
  assert.equal((await submit('/reviews/decide',{...decision,id:2,digest:'c'.repeat(64),decision:'Changes requested',message:'Fix layout'},guest)).status,303);
  assert.match(await (await get('/review?id=2',owner)).text(),/Changes requested/);
  assert.equal((await submit('/reviews/request',request,owner)).status,303);
  assert.equal((await submit('/reviews/revoke',{id:3},owner)).status,303);
  assert.equal((await submit('/reviews/decide',{...decision,id:3},guest)).status,403);
  console.log('PASS isolated client access, comments, checksum binding, decisions, repeat submission and revocation');
  assert.equal((await submit('/ticket',{title:'Install issue',body:'Private details'},user)).status,303);
  assert.doesNotMatch(await (await get('/workspace',guest)).text(),/Private details/);
  assert.equal((await submit('/reply',{ticket:1,body:'Wrong user'},guest)).status,403);
  assert.equal((await submit('/reply',{ticket:1,body:'Support response'},owner)).status,303);
  assert.match(await (await get('/workspace',user)).text(),/Support response/);
  assert.equal((await submit('/close',{ticket:1},user)).status,303);
  assert.equal((await submit('/recover',{email:'user@example.org'})).status,200);
  const early=latest();
  assert.equal((await submit('/recover',{email:'user@example.org'})).status,200);
  const later=latest();
  const reset=await submit('/reset',{token:early,password:password+'2'});
  assert.equal((await submit('/reset',{token:later,password})).status,400);
  assert.equal(reset.status,303);
  assert.equal((await get('/workspace',user)).status,303);
  assert.equal((await submit('/login',{email:'user@example.org',password})).status,401);
  const logged=await submit('/login',{email:'user@example.org',password:password+'2'});
  assert.equal(logged.status,303);
  await submit('/logout',{},cookie(logged));
  assert.equal((await get('/workspace',cookie(logged))).status,303);
  assert.equal((await submit('/delete-account',{password},guest)).status,303);
  assert.equal((await get('/workspace',guest)).status,303);
  const file=await get('/download');
  assert.deepEqual(Buffer.from(await file.arrayBuffer()),readFileSync(new URL('../dist/VibePort-0.11.0.zip',import.meta.url)));
  console.log('PASS verification, password reset, sessions, team isolation, roles, support, account deletion, ZIP parity');
  browser=await chromium.launch({executablePath:process.env.VP_CHROMIUM||undefined});
  const page=await browser.newPage({});
  const errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  await page.context().addCookies([{name:'vp_session',value:owner.split('=')[1],url:root}]);
  for(const width of [390,1280]){
    await page.setViewportSize({width,height:880});
    for(const path of ['/','/register','/login','/features','/pricing','/integrations','/docs','/support','/journal','/changelog','/privacy','/terms','/refunds','/workspace','/manage','/billing','/review?id=1']){
      const r=await page.goto(root+path);assert.equal(r.status(),200,path);
      if(path==='/'){await page.locator('summary').first().click();assert.equal(await page.locator('#demo details[open]').count(),1);}
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),width+path);
      if(width===1280){
        await page.evaluate(readFileSync(new URL('./node_modules/axe-core/axe.min.js',import.meta.url),'utf8'));
        const findings=await page.evaluate(async()=>(await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}})).violations.map(v=>[v.id,v.nodes[0].target]));
        assert.deepEqual(findings,[],path);
      }
      if(process.env.VP_SCREEN_DIR&&['/','/workspace'].includes(path))await page.screenshot({path:process.env.VP_SCREEN_DIR+'/site'+width+(path==='/'?'home':'hub')+'.png'});
    }
  }
  const client=await browser.newPage({viewport:{width:390,height:880}});
  client.setDefaultTimeout(6500);
  client.on('pageerror',e=>errors.push(e.message));
  const fill=(p,path,name,value)=>p.locator('form[action="'+path+'"] [name="'+name+'"]').fill(value);
  const send=async(p,path)=>{
    const [response]=await Promise.all([
      p.waitForResponse(r=>r.url()===root+path&&r.request().method()==='POST'),
      p.locator('form[action="'+path+'"] button').click()
    ]);
    assert.ok([200,303].includes(response.status()),path+' '+response.status());
  };
  const email='mobile@example.org';
  await client.goto(root+'/register');
  await fill(client,'/register','email',email);
  await send(client,'/register');
  await client.goto(root+'/verify?token='+latest());
  await fill(client,'/verify','password',password);
  await send(client,'/verify');
  await client.waitForURL(root+'/workspace');
  await page.goto(root+'/workspace');
  await page.getByText(project.url,{exact:true}).click();
  await page.getByText('Request client review',{exact:true}).click();
  const sum=file.headers.get('x-checksum-sha256');
  await fill(page,'/reviews/request','email',email);
  await fill(page,'/reviews/request','digest',sum);
  await fill(page,'/reviews/request','message','Check the package');
  await send(page,'/reviews/request');
  await client.reload();
  await client.getByRole('link',{name:/Awaiting review/}).click();
  assert.ok(await client.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  await fill(client,'/reviews/comment','message','Checked the package on mobile');
  await send(client,'/reviews/comment');
  await fill(client,'/reviews/decide','digest',sum);
  await client.locator('select[name=decision]').selectOption('Approved');
  await fill(client,'/reviews/decide','message','Matching archive');
  await send(client,'/reviews/decide');
  await page.reload();
  await page.getByRole('heading',{name:'Approved',exact:true}).waitFor();
  await send(page,'/reviews/revoke');
  assert.equal((await client.reload()).status(),403);
  console.log('PASS mobile signup, client discussion, approval and desktop revocation through real forms');
  assert.deepEqual(errors,[]);
  console.log('PASS 17 routes at 390 and 1280 px, interactive report example and browser errors');
}finally{await browser?.close();app.close();}
