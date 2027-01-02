import assert from 'node:assert/strict';
import {once} from 'node:events';
import {readFileSync} from 'node:fs';
import {chromium} from 'playwright';
import {licensing} from './server.mjs';

const sent=[];
const env={PUBLIC_URL:'http://127.0.0.1:8788',LICENSE_DATABASE:':memory:',OWNER_EMAIL:'owner@example.org'};
const app=licensing(env,undefined,async message=>sent.push(message));
app.listen(0,'127.0.0.1');await once(app,'listening');
const root='http://127.0.0.1:'+app.address().port;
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
  assert.equal((await submit('/ticket',{title:'Install issue',body:'Private details'},user)).status,303);
  assert.doesNotMatch(await (await get('/workspace',guest)).text(),/Private details/);
  assert.equal((await submit('/reply',{ticket:1,body:'Wrong user'},guest)).status,403);
  assert.equal((await submit('/reply',{ticket:1,body:'Support response'},owner)).status,303);
  assert.match(await (await get('/workspace',user)).text(),/Support response/);
  assert.equal((await submit('/close',{ticket:1},user)).status,303);
  assert.equal((await submit('/recover',{email:'user@example.org'})).status,200);
  const reset=await submit('/reset',{token:latest(),password:password+'2'});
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
  const page=await browser.newPage();
  const errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  await page.context().addCookies([{name:'vp_session',value:owner.split('=')[1],url:root}]);
  for(const width of [390,1280]){
    await page.setViewportSize({width,height:880});
    for(const path of ['/','/register','/login','/features','/pricing','/integrations','/docs','/support','/journal','/changelog','/privacy','/terms','/refunds','/workspace','/manage','/billing']){
      const r=await page.goto(root+path);assert.equal(r.status(),200,path);
      if(path==='/'){await page.locator('summary').first().click();assert.equal(await page.locator('#demo details[open]').count(),1);}
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),width+path);
      if(process.env.VP_SCREEN_DIR&&['/','/workspace'].includes(path))await page.screenshot({path:process.env.VP_SCREEN_DIR+'/site'+width+(path==='/'?'home':'hub')+'.png'});
    }
  }
  assert.deepEqual(errors,[]);
  console.log('PASS 16 routes at 390 and 1280 px, interactive report example and browser errors');
}finally{await browser?.close();app.close();}
