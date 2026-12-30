<?php
namespace VibePort;
$_SERVER["HTTPS"]="on";$_SERVER["HTTP_HOST"]="vibeport.test";
require '/wordpress/wp-load.php';
require_once ABSPATH.'wp-admin/includes/post.php';
wp_set_current_user(1);
$count=0;
function ok($condition,$message){
    global $count;
    if(!$condition)throw new \Exception('FAILED '.$message);
    echo ++$count.' '.$message."\n";
}
function reject($fn,$message){
    try{$fn();}catch(\RuntimeException $e){ok(true,$message);return;}
    ok(false,$message);
}
ok(count(specs())>=50,'Catalog available');
echo 'Catalog '.count(specs()).' • Enabled '.count(tools()).' • Read '.count(tools(false))."\n";
$draft=demo_draft();$id=$draft['id'];
ok(count(change_list())===1,'Review registered');
admin_decide($id,'apply');
$target=read_change($id)['new_id'];
ok(get_post_status($target)==='draft','Sample creates only a draft');
admin_decide($id,'rollback');
ok(get_post_status($target)==='trash','Undo trashes sample');
function rpc($token,$method='initialize',$params=[],$origin=null,$notify=false){
    $r=new \WP_REST_Request('POST','/'.NS.'/mcp');
    if($token)$r->set_header('Authorization','Bearer '.$token);
    if($origin)$r->set_header('Origin',$origin);
    $r->set_header('Content-Type','application/json');
    $msg=['jsonrpc'=>'2.0','method'=>$method,'params'=>$params];
    if(!$notify)$msg['id']=34;
    $r->set_body(json($msg));
    return rest_do_request($r);
}
function call_tool($key,$name,$args=[]){
    return rpc($key,'tools/call',['name'=>$name,'arguments'=>$args])->get_data();
}
function apply_undo($job,$check,$reverted,$desc){
    $id=$job['id'];
    admin_decide($id,'apply');ok($check(),$desc.' applied');
    admin_decide($id,'rollback');ok($reverted(),$desc.' restored');
}
ok(rpc(null)->get_status()===401,'No cookie-only access');
[$r_id,$reader]=new_key('Read',false);
[$w_id,$writer]=new_key('Propose',true);
ok(!str_contains(json(opt('connections')),$writer)&&!str_contains(json(opt('key_'.$w_id)),$writer),'Secret not saved as plaintext');
wp_set_current_user(0);
ok(rpc('fake')->get_status()===401,'Wrong token rejected');
ok(rpc($reader,'initialize',[],'https://other.example')->get_status()===403,'Wrong origin rejected');
$hello=rpc($reader,'initialize',['protocolVersion'=>'2025-06-18'])->get_data();
ok(($hello['result']['protocolVersion']??null)==='2025-06-18','Protocol negotiation');
ok(rpc($reader,'notifications/initialized',[],null,true)->get_status()===202,'Notification accepted');
ok(uid()===0,'Restored ambient user');
ok(count(rpc($reader,'tools/list')->get_data()['result']['tools'])===count(tools(false)),'Read-only catalog');
ok(count(rpc($writer,'prompts/list')->get_data()['result']['prompts'])>=4,'MCP prompts');
$test=['type'=>'page','title'=>'Test','content'=>'<p>Ready!</p>'];
ok(isset(call_tool($reader,'new_draft',$test)['error']),'Read-only token cannot propose');
ok(isset(call_tool($writer,'admin_decide',[])['error']),'No remote approval tool');
ok(call_tool($writer,'get_content',['id'=>'2'])['result']['isError'],'Reject bad input types');
$resp=call_tool($writer,'new_draft',$test);
ok($resp['result']['isError']===false,'MCP created proposal');
$remote=json_decode($resp['result']['content'][0]['text'],true);
ok($remote['state']==='pending'&&empty($remote['before'])&&empty($remote['new_id']),'No remote write and no raw snapshot exposure');
reject(fn()=>admin_decide($remote['id'],'apply'),'Local admin required');
wp_set_current_user(1);
admin_decide($remote['id'],'discard');
reject(fn()=>admin_decide($remote['id'],'apply'),'Discarded proposal cannot be applied');
admin_decide($remote['id'],'remove');
revoke_key($r_id);ok(rpc($reader)->get_status()===401,'Revocation works');
$block='<!-- wp:paragraph --><p>First text</p><!-- /wp:paragraph -->';
$pid=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Hello','post_content'=>$block]);
ok(builder($pid)==='gutenberg'&&read_query('block_outline',['id'=>$pid])[0]['path']==='0','Gutenberg outline');
$j=stage('replace_text',['id'=>$pid,'find'=>'First text','replace'=>'Revised text'],'test');
apply_undo($j,fn()=>str_contains(get_post($pid)->post_content,'Revised text'),fn()=>get_post($pid)->post_content===$block,'Text replacement');
$second=str_replace('First text','New copy',$block);
$j=stage('edit_block',['id'=>$pid,'path'=>'0','content'=>$second],'test');
apply_undo($j,fn()=>get_post($pid)->post_content===$second,fn()=>get_post($pid)->post_content===$block,'Block edit');
$j=stage('edit_content',['id'=>$pid,'title'=>'Draft proposal'],'test');
wp_update_post(['ID'=>$pid,'post_title'=>'Changed elsewhere']);
reject(fn()=>admin_decide($j['id'],'apply'),'Stale proposal blocked');
ok(get_post($pid)->post_title==='Changed elsewhere','Latest edit preserved');
$j=stage('edit_content',['id'=>$pid,'title'=>'Next version'],'test');
admin_decide($j['id'],'apply');wp_update_post(['ID'=>$pid,'post_title'=>'Later external edit']);
reject(fn()=>admin_decide($j['id'],'rollback'),'Stale undo blocked');
$private=wp_insert_post(['post_type'=>'post','post_title'=>'Private','post_status'=>'draft']);
reject(fn()=>content_post($private),'No drafts by default');
reject(fn()=>markup('<script>alert(1)</script>'),'Script blocked');
reject(fn()=>markup('[sample]'),'Shortcode blocked');
reject(fn()=>markup('<!-- wp:latest-posts /-->'),'Dynamic block blocked');
reject(fn()=>guard_css('@import "x";'),'CSS import blocked');
reject(fn()=>guard_css('body{background:url(https://example.org);}'),'External CSS URL blocked');
reject(fn()=>stage('edit_field',['id'=>$pid,'key'=>'_sensitive','value'=>'one'],'test'),'Unknown private meta blocked');
$j=stage('edit_field',['id'=>$pid,'key'=>'_yoast_wpseo_title','value'=>'SEO test'],'test');
apply_undo($j,fn()=>get_post_meta($pid,'_yoast_wpseo_title',true)==='SEO test',fn()=>!metadata_exists('post',$pid,'_yoast_wpseo_title'),'SEO field');
$j=stage('site_css',['css'=>'.hero {color:#334422;}'],'test');
apply_undo($j,fn()=>str_contains(style_text(),'#334422'),fn()=>style_text()==='','Stylesheet');
$prev=get_option('blogdescription');
$j=stage('site_setting',['key'=>'blogdescription','value'=>'Design studio'],'test');
apply_undo($j,fn()=>get_option('blogdescription')==='Design studio',fn()=>get_option('blogdescription')===$prev,'Tagline');
$j=stage('code_review',['title'=>'Test','language'=>'php','code'=>'<?php echo "safe";'],'test');
reject(fn()=>admin_decide($j['id'],'apply'),'Code suggestion cannot be run');
admin_decide($j['id'],'archive');
foreach(['_elementor_data','_bricks_page_content_2'] as $key){
    $e=$key==='_elementor_data';
    $bid=wp_insert_post(['post_title'=>'Builder','post_type'=>'page','post_status'=>'publish']);
    $inner=['id'=>'abc123','settings'=>['title'=>'Original','title_color'=>'#ffffff','mystery'=>'leave']];
    $data=$e?[['id'=>'wrap','elType'=>'container','elements'=>[$inner+['widgetType'=>'heading']]]]:[$inner+['name'=>'heading']];
    update_post_meta($bid,$key,wp_slash($e?json($data):$data));
    $f=read_query('builder_outline',['id'=>$bid]);
    ok($f['nodes'][$e?1:0]['editable_fields']['title']==='Original','Node lookup '.$key);
    $j=stage('edit_builder',['id'=>$bid,'node'=>'abc123','field'=>'title','value'=>'Edited'],'test');
    apply_undo($j,fn()=>str_contains(json(builder_source($bid)[1]),'Edited'),fn()=>builder_source($bid)[1]===$data,'Structured fixture '.$key);
}
$cfg=config();$cfg['files']=true;$cfg['oauth']=true;put('config',$cfg);
$asset=theme_files()[0]['path']??'';
ok($asset&&strlen(theme_files(['path'=>$asset])['text'])>0,'Read a listed theme asset');
reject(fn()=>theme_files(['path'=>'../wp-config.php']),'Unlisted file blocked');
foreach(['site_context','health_summary','plugin_inventory','theme_inventory','theme_tokens','content_types','list_content','list_taxonomies','list_menus','media_search','scheduled_events','route_index','usage','site_options','list_reviews','audit_collection'] as $tool){
    $result=call_tool($writer,$tool);ok(isset($result['result']['isError'])&&!$result['result']['isError'],'Remote '.$tool);
}
ok(str_contains(compose_brief('edit_content','Polish this page',$pid),'Later external edit'),'Studio includes selected content');
reject(fn()=>proposal_from_json('edit_content',$pid,json(['id'=>$bid,'title'=>'Other site'])),'Studio target binding');
$cfg['paused']=true;put('config',$cfg);
ok(rpc($writer)->get_status()===503,'Pause blocks client');
$cfg['paused']=false;put('config',$cfg);
update_option('permalink_structure','/%postname%/');global $wp_rewrite;$wp_rewrite->init();
ok(oauth_on(),'OAuth with root HTTPS permalinks');
$verifier=wp_generate_password(60,false,false);
$q=['client_id'=>oauth_client(),'response_type'=>'code','state'=>'abc','resource'=>endpoint(),'redirect_uri'=>callback_url(),'scope'=>'site:read site:propose','code_challenge_method'=>'S256','code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=')];
reject(fn()=>validate_grant(['redirect_uri'=>'https://example.org/']+$q),'OAuth incorrect redirect rejected');
$grant=validate_grant($q);$code=make_code($grant,false);
$exchange=['code'=>$code,'client_id'=>oauth_client(),'resource'=>endpoint(),'redirect_uri'=>callback_url(),'grant_type'=>'authorization_code','code_verifier'=>$verifier];
reject(fn()=>token_exchange(['code_verifier'=>str_repeat('a',60)]+$exchange),'Incorrect PKCE verifier rejected');
$tok=token_exchange($exchange);
ok(rpc($tok['access_token'])->get_status()===200,'Authorization exchange succeeds');
ok(isset(call_tool($tok['access_token'],'new_draft',$test)['error']),'Consent can narrow scope');
reject(fn()=>token_exchange($exchange),'Reused code rejected');
foreach(['upcoming_updates','content_summary','media_audit','form_inventory'] as $tool){
    $response=call_tool($writer,$tool);
    ok(($response['result']['isError']??true)===false,'Remote '.$tool);
}
ok(isset(call_tool($writer,'get_revision',['id'=>$pid,'revision'=>10])['error']),'Revision access requires unpublished permission');
ok(isset(call_tool($writer,'publish_draft',['id'=>$private])['error']),'Publishing tools hidden by default');
$j=stage('copy_draft',['id'=>$pid],'test');admin_decide($j['id'],'apply');
$copy=read_change($j['id'])['new_id'];
ok(get_post_status($copy)==='draft'&&get_post($copy)->post_content===$block,'Static page copied into a new draft');
admin_decide($j['id'],'rollback');
$cfg['private']=true;put('config',$cfg);
$j=stage('publish_draft',['id'=>$private],'test');
apply_undo($j,fn()=>get_post_status($private)==='publish',fn()=>get_post_status($private)==='draft','Publish with explicit approval');
reject(fn()=>stage("new_draft",$test,"test"),"Burst limit enforced before resetting test clock");
delete_transient("vbp1_rate_".substr(hash("sha256","changes".uid()),0,18));
$tag1=wp_insert_term('One','post_tag')['term_id'];
$tag2=wp_insert_term('Two','post_tag')['term_id'];
wp_set_object_terms($private,[$tag1],'post_tag');
$j=stage('set_post_terms',['id'=>$private,'taxonomy'=>'post_tag','ids'=>(string)$tag2],'test');
apply_undo($j,fn()=>editor_read('post_terms',['id'=>$private])['post_tag']===[$tag2],fn()=>editor_read('post_terms',['id'=>$private])['post_tag']===[$tag1],'Tag assignment');
$j=stage('edit_term',['id'=>$tag1,'taxonomy'=>'post_tag','name'=>'Renamed'],'test');
apply_undo($j,fn()=>get_term($tag1)->name==='Renamed',fn()=>get_term($tag1)->name==='One','Term edit');
$img=wp_insert_attachment(['post_title'=>'Photo','post_status'=>'inherit','post_mime_type'=>'image/png'],'photo.png');
$j=stage('edit_media',['id'=>$img,'title'=>'New photo','caption'=>'Sample caption'],'test');
apply_undo($j,fn()=>get_post($img)->post_excerpt==='Sample caption',fn()=>get_post($img)->post_title==='Photo','Media caption');
$j=stage('edit_field',['id'=>$img,'key'=>'_wp_attachment_image_alt','value'=>'A sample'],'test');
apply_undo($j,fn()=>get_post_meta($img,'_wp_attachment_image_alt',true)==='A sample',fn()=>!metadata_exists('post',$img,'_wp_attachment_image_alt'),'Image alt text');
$menu=wp_create_nav_menu('Primary navigation');
$item=wp_update_nav_menu_item($menu,0,['menu-item-title'=>'Sample','menu-item-type'=>'custom','menu-item-url'=>'https://example.com','menu-item-status'=>'publish']);
$j=stage('edit_menu_item',['id'=>$item,'label'=>'Get started'],'test');
apply_undo($j,fn()=>get_post($item)->post_title==='Get started',fn()=>get_post($item)->post_title==='Sample','Menu label');
$comment=wp_insert_comment(['comment_post_ID'=>$pid,'comment_content'=>'Hello','comment_approved'=>1]);
$j=stage('moderate_comment',['id'=>$comment,'moderation'=>'hold'],'test');
apply_undo($j,fn()=>get_comment($comment)->comment_approved==='0',fn()=>get_comment($comment)->comment_approved==='1','Comment moderation');
$shape=json_decode('[{"a":[],"b":{},"c":{"1":3}}]');
ok(json(restore_json_shape(json_decode(json($shape),true),$shape))===json($shape),'Empty builder objects preserved');
$cfg['private']=false;put('config',$cfg);
$partial=wp_insert_post(['post_type'=>'page','post_title'=>'Audit','post_status'=>'publish','post_content'=>'<h2>One</h2><h4>Two</h4><img src="a.jpg"><a href="https://vibeport.test/?page_id='.$pid.'">Link</a>']);
$scan=checks(get_post($partial));
ok(in_array('Skipped heading level',$scan['issues'],true)&&$scan['images_without_alt']===1,'Static markup audit flags missing alt and heading jump');
ok(editor_read('inspect_links',['id'=>$partial])[0]['status']==='published','Internal link checked against WordPress');
$cfg['meta_keys']='hero_copy';put('config',$cfg);
$j=stage('edit_field',['id'=>$pid,'key'=>'hero_copy','value'=>'Local field'],'test');
apply_undo($j,fn()=>get_post_meta($pid,'hero_copy',true)==='Local field',fn()=>!metadata_exists('post',$pid,'hero_copy'),'Allowlisted field');
define('VIBEPORT_OPENAI_KEY','placeholder-for-local-test');
define('VIBEPORT_OPENAI_MODEL','test-model');
$mock=static function($pre,$args,$url)use($test){
    if($url!=='https://api.openai.com/v1/responses')return $pre;
    $body=json_decode($args['body'],true);
    ensure($body['store']===false&&$body['text']['format']['type']==='json_object'&&$args['redirection']===0);
    return ['response'=>['code'=>200],'body'=>json(['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>json($test)]]]]])];
};
add_filter('pre_http_request',$mock,10,3);
$generated=direct_generation('new_draft',0,compose_brief('new_draft','Make a landing page',0));
ok(read_change($generated['id'])['state']==='pending','Mocked API response becomes a pending proposal');
remove_filter('pre_http_request',$mock,10);

$_GET=['page'=>'vibeport'];
foreach(tabs() as $tab=>$title){
    $_GET['tab']=$tab;ob_start();admin_view();$html=ob_get_clean();
    ok(str_contains($html,'vp-card')&&!str_contains($html,'Unable to display'),'Admin renders '.$tab);
    file_put_contents('/tmp/vbp-'.$tab.'.html',$html);
}
$_GET=['page'=>'vibeport','tab'=>'reviews','job'=>$id];ob_start();admin_view();$html=ob_get_clean();
file_put_contents('/tmp/vbp-preview.html',$html);
ok(str_contains($html,'sandbox=""')&&str_contains($html,'srcdoc='),'Isolated preview rendered');

foreach(['shortcode_plugin','block_theme'] as $kind){
    $project=stage($kind,['title'=>'Blue Ridge','slug'=>'blue-ridge','content'=>$kind==='block_theme'?$block:"<p>It's a sample shortcode.</p>"],'test');
    $pid2=$project['id'];$p=read_change($pid2);
    $binary=build_zip($p['after']);
    ok(strlen($binary)>200,'ZIP '.$kind);
    file_put_contents('/tmp/'.$kind.'.zip',$binary);
    reject(fn()=>admin_decide($pid2,'apply'),'Package cannot be applied directly');
    admin_decide($pid2,'archive');
}

require_once ABSPATH.'wp-admin/includes/plugin.php';
require_once ABSPATH.'wp-admin/includes/file.php';
WP_Filesystem();
ok(true===unzip_file('/tmp/block_theme.zip',get_theme_root()),'WordPress extracted block theme ZIP');
ok(true===unzip_file('/tmp/shortcode_plugin.zip',WP_PLUGIN_DIR),'WordPress extracted shortcode ZIP');
wp_clean_themes_cache();wp_clean_plugins_cache();
$t=wp_get_theme('vp-blue-ridge');
ok($t->exists()&&$t->is_block_theme()&&!$t->errors()&&$t->get('Name')==='Blue Ridge','Recognized as block theme');
ok(!is_wp_error(activate_plugin('vp-blue-ridge/vp-blue-ridge.php')),'Generated plugin activated');
switch_theme('vp-blue-ridge');
ok(get_stylesheet()==='vp-blue-ridge','Theme active');
file_put_contents('/tmp/test-client',$writer);



delete_transient("vbp1_rate_".substr(hash("sha256","changes".uid()),0,18));
$testdraft=demo_draft();admin_decide($testdraft['id'],'apply');
$draftID=read_change($testdraft['id'])['new_id'];
update_post_meta($draftID,'staging_edit','changed outside VibePort');
reject(fn()=>admin_decide($testdraft['id'],'rollback'),'Undo blocked after draft metadata change');
ok(get_post_status($draftID)==='draft','Modified draft kept');
delete_transient("vbp1_rate_".substr(hash("sha256","changes".uid()),0,18));
$cfg=config();$cfg['build']=true;$cfg['private']=true;$cfg['records']=true;put('config',$cfg);
ok(str_contains(compose_brief('design_page','Design our homepage',0),'layout_guide'),'Installed editor guidance in Studio');
ok(str_contains(compose_brief('native_create_tag','Create a tag for news',0),'native_create_tag'),'Studio exposes enabled editing tool');
$designData=['title'=>'A studio page','engine'=>'gutenberg','data'=>json(['sections'=>[['type'=>'heading','text'=>'A fresh beginning'],['type'=>'text','text'=>'Edited once.']]])];
$proposal=proposal_from_json('design_page',0,json($designData));
ok($proposal['state']==='pending','Studio creates pending layout');
admin_decide($proposal['id'],'apply');
$newPage=read_change($proposal['id'])['ref'];
ok(get_post_status($newPage)==='draft'&&str_contains(get_post($newPage)->post_content,'A fresh beginning'),'Applied layout creates a Gutenberg draft');
$visual=['target'=>$newPage,'mode'=>'text','find'=>'Edited once.','replace'=>'Written twice.'];
$j=visual_proposal($visual);
apply_undo($j,fn()=>str_contains(get_post($newPage)->post_content,'Written twice.'),fn()=>str_contains(get_post($newPage)->post_content,'Edited once.'),'Visual text selection');
$style=['target'=>$newPage,'mode'=>'style','selector'=>'body.page-id-'.$newPage.' > main > p:nth-of-type(1)','range'=>'mobile','color'=>'#345678','padding'=>'5','version'=>digest(style_text())];
$originalCSS=style_text();
$j=visual_proposal($style);
apply_undo($j,fn()=>str_contains(style_text(),'max-width:600px')&&str_contains(style_text(),'color:#345678'),fn()=>style_text()===$originalCSS,'Visual CSS proposal');
reject(fn()=>visual_proposal(['selector'=>'body.page-id-8 > p']+$style),'Visual style refuses a mismatched page');
reject(fn()=>visual_proposal(['version'=>digest('old version')]+$style),'Visual style checks for concurrent changes');
reject(fn()=>run_tool('design_page',['_restore'=>[]]+$designData,true,'local'),'Tool prohibits private operation fields');
reject(fn()=>run_tool('design_page',$designData,false,'read-only'),'Read-only access excludes layout writes');
if(class_exists('DOMDocument')){
    $html=run_tool('html_outline',['content'=>'<section><style>p {color:red}</style><h1>Studio</h1><script>void 0</script><a href="/hello">Contact</a></section>'],false,'local');
    ok(count($html['sections'])===2&&$html['sections'][1]['type']==='button','HTML import ignores scripts and styles');
}

$cfg=config();$cfg['sharing']=true;put('config',$cfg);
delete_transient("vbp1_rate_".substr(hash("sha256","changes".uid()),0,18));
$fixture=wp_insert_post(['post_type'=>'post','post_status'=>'draft','post_title'=>'Version B','post_content'=>'<p>New voice</p>']);
$record=run_tool('compare_drafts',['id'=>$newPage,'other'=>(string)$fixture,'days'=>'1'],true,'local');
ok(!feedback_index(),'Guest link requires explicit approval');
admin_decide($record['id'],'apply');
$link=read_change($record['id'])['ref'];$secret=explode('#',feedback_link($link))[1];
ok(!str_contains(json(run_tool('feedback_links',[],false,'read-only')),$secret),'Client URL omitted from tool output');
$v=guest_feedback(['token'=>$secret]);ok(count($v['pages'])===2&&$v['pages'][1]['sections'][0]==='New voice','Two draft previews');
$vote=['token'=>$secret,'action'=>'vote','page'=>1,'voter'=>bin2hex(random_bytes(16))];guest_feedback($vote);
reject(fn()=>guest_feedback($vote),'Duplicate vote rejected for same identifier');
ok(guest_feedback(['token'=>$secret,'action'=>'note','page'=>1,'section'=>0,'name'=>'Guest','message'=>'Good copy'])['notes'][0]['message']==='Good copy','Guest note stored');
$notes=run_tool('feedback_notes',compact('link'),false,'read-only');ok($notes['votes']===[0,1],'Comparison preference recorded');
$note=array_key_first($notes['notes']);
$resolve=run_tool('feedback_resolve',compact('link','note'),true,'local');
apply_undo($resolve,fn()=>guest_feedback(['token'=>$secret])['notes'][0]['resolved'],fn()=>!guest_feedback(['token'=>$secret])['notes'][0]['resolved'],'Client note resolution');
admin_decide($record['id'],'rollback');reject(fn()=>guest_feedback(['token'=>$secret]),'Link closed after rollback');
$record=run_tool('share_snapshot',['id'=>$newPage],true,'local');admin_decide($record['id'],'apply');
$link=read_change($record['id'])['ref'];$token=explode('#',feedback_link($link))[1];
ok(guest_feedback(['token'=>$token])['mode']==='read','Read-only snapshot accessible before expiry');
reject(fn()=>guest_feedback(['token'=>$token]+['action'=>'note','name'=>'Someone','message'=>'Test','section'=>0,'page'=>0]),'View-only guest cannot add notes');
$entry=feedback_load($link);$entry['expires']=time()-10;put('feedback_'.$link,$entry);
reject(fn()=>guest_feedback(['token'=>$token]),'Expired guest link refused');
$import=direction_import(['colors'=>['ink'=>['$type'=>'color','$value'=>'#123456'],'text'=>['$type'=>'color','$value'=>'{colors.ink}']]]);
ok($import['colors']['text']==='#123456','Token reference resolved');
reject(fn()=>direction_import(['a'=>['$type'=>'color','$value'=>'{b}'],'b'=>['$type'=>'color','$value'=>'{a}']]),'Circular style references blocked');
reject(fn()=>direction_parse(['colors'=>['fake'=>'url(x)']]),'Invalid palette value blocked');
$cfg['sharing']=false;put('config',$cfg);
ok(!isset(tools()['feedback_notes']),'Client discussions hidden after disabling sharing');

delete_transient('vbp1_rate_'.substr(hash('sha256','changes'.uid()),0,18));
$slug='project-estimate';$embed='[vibeport_app slug="project-estimate"]';
ok(!isset(tools()['app_deploy'])&&do_shortcode($embed)==='','Mini apps start disabled');
$cfg['applications']=true;put('config',$cfg);
$demo=app_example();
ok($demo['state']==='pending'&&do_shortcode($embed)==='','Unapproved app stays hidden');
admin_decide($demo['id'],'apply');
$rendered=do_shortcode($embed);
ok(str_contains($rendered,'sandbox="allow-scripts"')&&str_contains($rendered,'Content-Security-Policy')&&str_contains($rendered,'Estimate your website'),'Isolated calculator shortcode');
ok(run_tool('app_list',[],false,'read-only')[0]['slug']===$slug,'Saved app in local catalog');
$original=run_tool('app_source',compact('slug'),false,'read-only');
$edit=['html'=>'<p>New calculator</p>']+$original+compact('slug');
reject(fn()=>run_tool('app_deploy',$edit,false,'read-only'),'App update needs a proposal connection');
reject(fn()=>app_source_fields(['html'=>'<form>Contact us</form>']+$original),'App template disallows embedded forms');
reject(fn()=>app_source_fields(['css'=>'@import "example.css";']+$original),'App template disallows CSS imports');
$r=run_tool('app_deploy',$edit,true,'local');
admin_decide($r['id'],'apply');
ok(str_contains(do_shortcode($embed),'New calculator'),'App update reflected in shortcode');
admin_decide($r['id'],'rollback');
ok($rendered===do_shortcode($embed)&&count(run_tool('app_history',compact('slug'),false,'read-only'))===3,'App rollback restores code as a new version');
$pub=run_tool('app_page',compact('slug')+['title'=>'Estimate a project'],true,'local');
admin_decide($pub['id'],'apply');
$appPage=read_change($pub['id'])['ref'];
ok(get_post_status($appPage)==='draft'&&str_contains(do_shortcode(get_post($appPage)->post_content),'Estimate your website'),'App embedded in draft only');
admin_decide($pub['id'],'rollback');
ok(get_post_status($appPage)==='trash','App page moved to Trash on undo');
$cfg['applications']=false;put('config',$cfg);
ok(do_shortcode($embed)===''&&!isset(tools()['app_source']),'Disabling apps hides embedded frames and hides app tools');

echo "PASS · ".$count." checks\n";
