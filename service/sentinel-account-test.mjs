// Disposable WordPress registration, private inbox, password recovery and login.
// The fixture stores only the synthetic account's reset URLs outside the web root.
import {chromium} from 'playwright';
import {execFile} from 'node:child_process';
import {promisify} from 'node:util';
import {readFile,writeFile,mkdtemp,rm,realpath} from 'node:fs/promises';
import {join,relative,isAbsolute} from 'node:path';
import {tmpdir} from 'node:os';
import {randomBytes} from 'node:crypto';
import assert from 'node:assert/strict';
const {VPS_DISPOSABLE_TEST,VPS_WP_ROOT,VP_CHROMIUM}=process.env;
assert.equal(VPS_DISPOSABLE_TEST,'1');
assert.ok(VPS_WP_ROOT&&isAbsolute(VPS_WP_ROOT));
const root=await realpath(VPS_WP_ROOT);
const cli=async code=>(await promisify(execFile)('wp',['--path='+root,'--no-color','eval',code])).stdout.trim();
const url=new URL(await cli(`if(!defined('VIBEPORT_DISPOSABLE_JOURNEYS') || VIBEPORT_DISPOSABLE_JOURNEYS!==true ||
    wp_get_environment_type()!=='local'||is_multisite()||!defined('WP_HTTP_BLOCK_EXTERNAL')||!WP_HTTP_BLOCK_EXTERNAL||
    !defined('DISABLE_WP_CRON')||!DISABLE_WP_CRON||get_option('users_can_register')||get_option('default_role')!=='subscriber'||
    !has_filter('pre_wp_mail','__return_true')||realpath(ABSPATH)!==realpath(getenv('VPS_WP_ROOT'))||
    !is_dir(WPMU_PLUGIN_DIR)||realpath(WPMU_PLUGIN_DIR)!==realpath(ABSPATH.'wp-content/mu-plugins')||is_link(WPMU_PLUGIN_DIR)||
    array_diff(get_option('active_plugins',[]),['woocommerce/woocommerce.php','vibeport/vibeport.php']))
    WP_CLI::error('Use a fresh disposable local fixture with registration off.');
    echo home_url();`));
assert.equal(url.hostname,'127.0.0.1');
assert.equal(url.pathname,'/');
assert.equal(url.protocol,'http:');
assert.ok(url.port);
const uid='vpfixture'+randomBytes(8).toString('hex'),email=uid+'@example.org';
const guard=join(root,'wp-content/mu-plugins',uid+'.php');
const outside=await realpath(tmpdir());
assert.ok(relative(root,outside).startsWith('..'));
const folder=await mkdtemp(join(outside,'vps-inbox-'));
const inbox=join(folder,'mail');
let browser,created=false;
const login=url.origin+'/wp-login.php';

try{
  await writeFile(guard,`<?php
defined('ABSPATH')||exit;
if(wp_get_environment_type()!=='local'||!defined('VIBEPORT_DISPOSABLE_JOURNEYS')||VIBEPORT_DISPOSABLE_JOURNEYS!==true)return;
add_action('wp_ajax_${uid}',static function(){
    wp_send_json_success(wp_get_current_user()->user_login==='${uid}');
});
add_filter('pre_option_users_can_register',static fn()=>isset($_COOKIE['vps_registration'])&&$_COOKIE['vps_registration']==='${uid}'?'1':false);
add_filter('pre_wp_mail',static function($result,$message){
    if(in_array('${email}',(array)$message['to'],true)){
        foreach(explode("\\n",$message['message']) as $line){
            $link=trim($line," <>\\t\\r");
            if(str_starts_with($link,'${login}?')&&str_contains($link,'action=rp')){
                file_put_contents(base64_decode('${Buffer.from(inbox).toString('base64')}'),$link,LOCK_EX);
            }
        }
    }
    return true;
},PHP_INT_MAX,2);
`,{flag:'wx',mode:0o600});
  created=true;
  browser=await chromium.launch({executablePath:VP_CHROMIUM||undefined});
  const page=await browser.newPage({serviceWorkers:'block'});
  page.setDefaultTimeout(30000);
  await page.route('**/*',r=>new URL(r.request().url()).origin===url.origin?r.continue():r.abort());
  await page.context().addCookies([{url:url.href,name:'vps_registration',value:uid}]);
  const submit=()=>page.locator('#wp-submit').click();
  const reset=async ()=>{
    const target=new URL(await readFile(inbox,'utf8'));
    assert.ok(target.origin===url.origin&&target.pathname==='/wp-login.php'&&target.searchParams.get('action')==='rp'
      &&target.searchParams.get('login')===uid&&target.searchParams.has('key'),'Invalid inbox delivery');
    await rm(inbox);
    await page.goto(target.href);
    await page.waitForFunction(()=>document.getElementById('pass1')?.value.length>=14 && !document.getElementById('wp-submit').disabled);
    const value=await page.inputValue('#pass1');
    await submit();
    await page.locator('.reset-pass').waitFor();
    return value;
  };
  const signIn=async value=>{
    await page.goto(login);
    await page.locator('#loginform').waitFor();
    // WordPress schedules login form focus and value changes 200 ms after load.
    await page.waitForTimeout(350);
    await page.fill('#user_login',uid);
    await page.fill('#user_pass',value);
    assert.ok(await page.inputValue('#user_pass')===value);
    assert.ok(await page.inputValue('#user_login')===uid);
    const loginResponse=page.waitForResponse(r=>r.request().method()==='POST' && r.url().startsWith(login));
    await submit();
    assert.equal((await loginResponse).status(),302);
    const me=await page.request.get(url.origin+'/wp-admin/admin-ajax.php?action='+uid,{maxRedirects:0});
    assert.equal(me.status(),200);
    assert.deepEqual(await me.json(),{success:true,data:true});
    assert.ok((await page.context().cookies()).some(c=>c.name.startsWith('wordpress_logged_in_')));
    await page.context().clearCookies();
  };
  await page.goto(login+'?action=register');
  await page.fill('#user_login',uid);
  await page.fill('#user_email',email);
  await submit();
  assert.equal(await cli(`$u=get_user_by('login','${uid}');echo $u->roles[0];`),'subscriber');
  const first=await reset();
  await signIn(first);
  console.log('PASS WordPress subscriber registration, captured welcome email, initial password and sign-in');
  await page.goto(login+'?action=lostpassword');
  await page.fill('#user_login',email);
  await submit();
  const second=await reset();
  assert.ok(first!==second);
  await signIn(second);
  console.log('PASS WordPress recovery message, password reset and sign-in with the replacement');
}finally{
  try{await browser?.close();}finally{
    if(created)await rm(guard,{force:true});
    await rm(folder,{recursive:true,force:true});
    if(created)await cli(`$u=get_user_by('login','${uid}');if($u&&$u->user_email==='${email}'&&$u->roles===['subscriber']){
        require_once ABSPATH.'wp-admin/includes/user.php';if(!wp_delete_user($u->ID))WP_CLI::error('Discard the fixture.');}`);
  }
}
