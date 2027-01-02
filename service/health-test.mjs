import {hash} from './site/accounts.mjs';
import assert from 'node:assert/strict';
import {once} from 'node:events';
import {execFile} from 'node:child_process';
import {promisify} from 'node:util';
import {createServer} from 'node:http';
import {licensing} from './server.mjs';

const front=createServer();
front.listen(0,'127.0.0.1');await once(front,'listening');
const origin='http://127.0.0.1:'+front.address().port;
const mail=[];
const app=licensing({PUBLIC_URL:origin,LICENSE_DATABASE:':memory:'},undefined,async m=>mail.push(m));
front.on('request',(req,res)=>app.emit('request',req,res));
const post=(path,params,cookie='')=>fetch(origin+path,{method:'POST',headers:{cookie,origin},body:new URLSearchParams(params),redirect:'manual'});
const get=async cookie=>await (await fetch(origin+'/workspace',{headers:{cookie}})).text();
async function signup(email){
  await post('/register',{email});
  const token=new URL(mail.at(-1).text.split('\n').pop()).searchParams.get('token');
  const r=await post('/verify',{token,password:'fixture password test'});
  return r.headers.get('set-cookie').split(';')[0];
}
const request=(path,key,body)=>fetch(origin+'/api/health/'+path,{method:'POST',headers:{'Content-Type':'application/json',authorization:'Bearer '+key},body:JSON.stringify(body)});
const success=async reply=>assert.equal((await reply).status,200);
try{
  const owner=await signup('owner@example.org'),other=await signup('other@example.org');
  const site=process.env.VPS_WP_ROOT?'https://127.0.0.1:18781':'https://store.example.org';
  const project={project:1};
  const health={wordpress:'7.2',php:'8.4.29',plugin:'0.12.1',environment:'staging',tests:2,suite:'passed'};
  assert.equal((await post('/project',{team:1,url:site,notes:'private'},owner)).status,303);
  assert.equal((await post('/project',{team:2,url:site,notes:'other'},other)).status,303);
  const start=async()=>{
    const r=await post('/health/start',project,owner);
    assert.equal(r.status,200);
    assert.equal(r.headers.get('cache-control'),'no-store');
    return (await r.text()).match(/vpc_[a-f0-9]{64}/)[0];
  };
  const revoke=async()=>{
    const generation=(await get(owner)).match(/name="generation" value="([a-f0-9]{64})"/)[1];
    assert.equal((await post('/health/revoke',{...project,generation},other)).status,403);
    assert.equal((await post('/health/revoke',{...project,generation},owner)).status,303);
  };
  assert.equal((await post('/health/start',project,other)).status,403);
  const initial=Date.now;
  let code=await start();
  try{
    Date.now=()=>initial()+601000;
    assert.equal((await request('pair',code,{site,health})).status,401);
  }finally{Date.now=initial;}
  await revoke();
  code=await start();
  assert.equal((await request('pair',code,{site:'https://other.example.org',health})).status,401);
  assert.equal((await request('pair',code,{site,health:{...health,notes:'unexpected'}})).status,400);
  const pair=await request('pair',code,{site,health});
  assert.equal(pair.status,200);
  const {token}=await pair.json();
  assert.ok(/^vph_[a-f0-9]{64}$/.test(token));
  assert.equal((await request('pair',code,{site,health})).status,401);
  assert.equal((await request('publish',token,{site,health:{...health,tests:55}})).status,400);
  await success(request('publish',token,{site,health:{...health,suite:'failed'}}));
  assert.match(await get(owner),/Last completed suite · failed/);
  assert.doesNotMatch(await get(other),/Last completed suite/);
  assert.doesNotMatch(await get(owner),/vph_|vpc_/);
  try{
    Date.now=()=>initial()+7210000;
    assert.match(await get(owner),/Stale report/);
    Date.now=()=>initial()+91*86400000;
    assert.equal((await request('publish',token,{site,health})).status,401);
  }finally{Date.now=initial;}
  await revoke();
  assert.equal((await request('publish',token,{site,health})).status,401);
  const second=await request('pair',await start(),{site,health});
  const next=(await second.json()).token;
  await success(request('disconnect',next,{site}));
  assert.equal((await request('publish',next,{site,health})).status,401);
  console.log('PASS one-time codes, expiry, project isolation, payload limits, stale status, local and remote revocation');
  const credential='vph_'+'c'.repeat(64);
  const captured=Date.now()*1000;
  const confirmed=await request('pair',await start(),{site,health,captured,credential:hash(credential)});
  assert.equal(confirmed.status,200);
  assert.equal((await confirmed.json()).token,undefined);
  await success(request('publish',credential,{site,health:{...health,tests:12},captured:captured+2}));
  for(const ts of [captured+1,captured+2,undefined])
    assert.equal((await request('publish',credential,{site,health,captured:ts})).status,409);
  assert.match(await get(owner),/12 saved tests/);
  await revoke();
  assert.equal((await (await request('publish',credential,{site,health})).json()).error,'health_grant_inactive');
  console.log('PASS pre-saved credentials, structured revocation and out-of-order delivery');
  if(process.env.VPS_WP_ROOT){
    assert.equal(process.env.VPS_DISPOSABLE_TEST,'1');
    const wp=async (cmd,pairing='')=>{
      const init=`if(!defined('VIBEPORT_DISPOSABLE_JOURNEYS')||!VIBEPORT_DISPOSABLE_JOURNEYS||wp_get_environment_type()!=='local'||home_url()!=='http://127.0.0.1:18781'||!defined('DISABLE_WP_CRON')||!DISABLE_WP_CRON||defined('VIBEPORT_WORKSPACE_URL'))WP_CLI::error('Requires isolated local fixture.');
        define('VIBEPORT_WORKSPACE_URL',getenv('VPS_TEST_ORIGIN'));
        $op=static function($mode){$_REQUEST['vbp_nonce']=wp_create_nonce('vbp_site_health');return VibePort\\post_action(['op'=>'site_health','mode'=>$mode,'agree'=>1,'code'=>getenv('VPS_TEST_CODE')]);};
      `;
      const r=await promisify(execFile)('wp',['--path='+process.env.VPS_WP_ROOT,'--user=admin','eval',init+cmd],{env:{...process.env,VPS_TEST_ORIGIN:origin,VPS_TEST_CODE:pairing}});
      assert.equal(r.stdout.trim(),'OK');
    };
    await wp("if(VibePort\\opt('workspace_health'))WP_CLI::error('Requires unused fixture.');echo 'OK';");
    const checkStorage=String.raw`
      $g=VibePort\opt('workspace_health');
      $box=base64_decode($g['secret'],true); $nonce=base64_decode($g['nonce'],true);
      $key=sodium_crypto_secretbox_open($box,$nonce,hash('sha256',wp_salt('auth'),true));
      if(!wp_next_scheduled('vbp1_workspace_health')||!is_string($key)||!preg_match('/^vph_[a-f0-9]{64}$/D',$key)||
         str_contains(serialize($g),$key)||sodium_crypto_secretbox_open($box,$nonce,random_bytes(32))!==false)
        WP_CLI::error('Credential or schedule failed.');`;
    const pairWP=async()=>wp("$op('pair');"+checkStorage+"echo 'OK';",await start());
    await wp(String.raw`
      add_filter('http_response',function(){return new WP_Error('fixture','Lost response');});
      try{$op('pair');}catch(Throwable $e){}
      if(VibePort\opt('health_receipt')) WP_CLI::error('Unexpected receipt.');
      `+checkStorage+"wp_clear_scheduled_hook('vbp1_workspace_health');echo 'OK';",await start());
    assert.match(await get(owner),/VibePort 0\.12\.1/);
    await wp(String.raw`
      if(!wp_next_scheduled('vbp1_workspace_health')) WP_CLI::error('Schedule missing.');
      $op('send');
      add_filter('pre_http_request',function(){return ['response'=>['code'=>401],'body'=>'Proxy error'];});
      do_action('vbp1_workspace_health');
      if(!VibePort\opt('workspace_health')||!VibePort\opt('health_failure'))WP_CLI::error('Temporary failure lost grant.');
      echo 'OK';`);
    await wp(String.raw`
      add_filter('pre_option_'.VibePort\Sentinel\Regression::TESTS,fn()=>[[],[],[],[]]);
      do_action('vbp1_workspace_health');
      if(!VibePort\opt('health_receipt')||VibePort\opt('health_failure'))WP_CLI::error('Missing receipt.');
      echo 'OK';`);
    assert.match(await get(owner),/4 saved tests/);
    await revoke();
    await wp("do_action('vbp1_workspace_health');if(VibePort\\opt('workspace_health')||wp_next_scheduled('vbp1_workspace_health')) WP_CLI::error('Revocation failed.');echo 'OK';");
    await pairWP();
    await wp("$op('disconnect');echo 'OK';");
    assert.doesNotMatch(await get(owner),/Last completed suite/);
    await pairWP();
    await wp(String.raw`
      add_filter('pre_http_request',fn()=>new WP_Error('offline','Offline'));
      VibePort\suspend();
      if(!VibePort\opt('workspace_health')||wp_next_scheduled('vbp1_workspace_health')) WP_CLI::error('Lost disconnect retry.');
      echo 'OK';`);
    assert.match(await get(owner),/Last completed suite/);
    await wp(String.raw`do_action('vbp1_workspace_health');if(VibePort\opt('workspace_health'))WP_CLI::error('Retry failed.');echo 'OK';`);
    assert.doesNotMatch(await get(owner),/Last completed suite/);
    await pairWP();
    await wp(String.raw`
      $original=VibePort\opt('workspace_health');
      add_filter('pre_http_request',function()use($original){
        $replacement=$original;$replacement['id']='fixture-replacement';VibePort\put('workspace_health',$replacement);
        return ['response'=>['code'=>401],'body'=>'{"error":"health_grant_inactive"}'];
      });
      do_action('vbp1_workspace_health');
      if((VibePort\opt('workspace_health')['id']??'')!=='fixture-replacement')WP_CLI::error('Replaced grant removed.');
      VibePort\put('workspace_health',$original);echo 'OK';`);
    await wp(String.raw`
      define('WP_UNINSTALL_PLUGIN','vibeport/vibeport.php');
      require VibePort\BASE.'/uninstall.php';
      if(VibePort\opt('workspace_health'))WP_CLI::error('Grant retained on uninstall.');
      echo 'OK';`);
    assert.doesNotMatch(await get(owner),/Last completed suite/);
    console.log('PASS lost response recovery, clock ordering, temporary denial, event repair, stale request, deactivation retry and uninstall');
    console.log('PASS WordPress admin pairing, encrypted credential storage, WP-Cron publication, owner revocation, re-pair and plugin disconnect');
  }
}finally{
  await new Promise(resolve=>front.close(resolve));
  app.close();
}
