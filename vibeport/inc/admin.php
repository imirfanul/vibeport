<?php
namespace VibePort;
defined('ABSPATH') || exit;
require_once __DIR__.'/studio.php';
require_once __DIR__.'/visual.php';
require_once __DIR__.'/views.php';

function tabs(){return ['home'=>'Overview','studio'=>'Studio','visual'=>'Visual editor','sentinel'=>'Sentinel','command'=>'Run tool','reviews'=>'Reviews','feedback'=>'Feedback','connections'=>'Connections','tools'=>'Tools','activity'=>'Activity','settings'=>'Settings'];}
function current_tab(){
    $tab=sanitize_key(wp_unslash($_GET['tab']??'home'));return isset(tabs()[$tab])||$tab==='authorize'?$tab:'home';
}
function h($v){return esc_html((string)$v);}
function local_time($time){return wp_date('M j, Y · H:i',$time);}
function form_start($op,$class='',$confirm=''){
    echo '<form method="post" action="'.esc_url(admin_url_vp(current_tab())).'" class="'.esc_attr($class).'"'.($confirm?' data-confirm="'.esc_attr($confirm).'"':'').'>';
    wp_nonce_field('vbp_'.$op,'vbp_nonce',false);hidden('op',$op);
}
function hidden($key,$v){echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($v).'">';}
function btn($label,$class='solid'){echo '<button type="submit" class="vp-btn '.esc_attr($class).'">'.h($label).'</button>';}
function link_tab($tab,$label,$class='soft',$params=[]){echo '<a class="vp-btn '.esc_attr($class).'" href="'.esc_url(admin_url_vp($tab,$params)).'">'.h($label).'</a>';}
function copy_field($id,$text,$rows=0){
    echo '<div class="vp-copy'.($rows?' stacked':'').'">';
    if($rows)echo '<textarea rows="'.(int)$rows.'" readonly id="'.esc_attr($id).'" aria-label="Copyable text">'.esc_textarea($text).'</textarea>';
    else echo '<input type="text" id="'.esc_attr($id).'" value="'.esc_attr($text).'" aria-label="Copyable text" readonly>';
    echo '<button type="button" class="vp-btn soft" data-copy="'.esc_attr($id).'">Copy</button></div>';
}
function flag($key,$label,$desc,$active){
    echo '<label class="vp-flag"><input type="checkbox" name="'.esc_attr($key).'" value="1" '.checked($active,true,false).'><span><strong>'.h($label).'</strong><small>'.h($desc).'</small></span></label>';
}
function save_config($a){
    $c=config();
    foreach(['paused','private','files','woo','oauth','webmcp'] as $key)$c[$key]=isset($a[$key]);
    foreach(scope_labels() as $key=>$_)$c[$key]=isset($a[$key]);
    $c['brand']=isset($a['brand']);$c['agency_name']=sanitize_text_field(str($a,'agency_name',60,false));
    $c['accent']=sanitize_hex_color($a['accent']??'')?:'#08614f';$c['logo']=absint($a['logo']??0);
    if($c['logo'])check_image($c['logo']);
    $c['label']=sanitize_text_field(str($a,'label',60))?:'VibePort';
    $c['callback']=trim(str($a,'callback',230,false))?:'https://chatgpt.com/connector_platform_oauth_redirect';
    ensure(callback_valid($c['callback']),'Enter the exact https://chatgpt.com callback shown by your client.');
    ensure(!$c['oauth']||oauth_ok(),'OAuth requires HTTPS, pretty permalinks and WordPress at the root of the domain.');
    foreach(['style','instructions'] as $key)$c[$key]=sanitize_textarea_field(str($a,$key,4000,false));
    $keys=array_filter(array_map('trim',explode(',',str($a,'meta_keys',750,false))));
    foreach($keys as $k)ensure(preg_match('/^[a-zA-Z][A-Za-z0-9_-]{0,79}$/D',$k)&&!preg_match('/passw|token|secret|credential|auth|api.?key/i',$k),'Only simple public field names are allowed.');
    $c['meta_keys']=implode(', ',array_unique($keys));
    if(config()['oauth']&&(!$c['oauth']||$c['callback']!==callback_url())){
        foreach(opt('connections') as $id=>$info)if($info['channel']==='oauth')revoke_key($id);
        put('oauth_epoch',wp_generate_uuid4());
    }
    put('config',$c);log_action('Settings saved');
}
function post_action($a){
    require_admin();$op=sanitize_key($a['op']??'');
    if($op==='consent'){consent_post();return [];}
    check_admin_referer('vbp_'.$op,'vbp_nonce');
    $result=[];
    switch($op){
        case 'site_health':return WorkspaceHealth::admin($a);
        case 'subscription':
            $mode=str($a,'mode',10);ensure(in_array($mode,['refresh','release'],true));
            $plan=subscription_status($mode);return ['success'=>'Subscription status · '.$plan['plan']];
        case 'feedback':
            $new=feedback_post($a);
            if(!$new)return ['success'=>'Client link revoked.'];
            break;
        case 'visual':$new=visual_proposal($a);break;
        case 'run':
            ensure(!config()['paused'],'Workspace paused.');
            $command=str($a,'command',100);$arguments=str($a,'arguments',299000);
            $output=run_tool($command,data_object($arguments),true,'Admin workspace');
            if(!is_write_tool($command))return compact('command','arguments','output');
            $new=$output;break;
        case 'export':export_project(str($a,'job',20));break;
        case 'connect':
            [$id,$key]=new_key(str($a,'label',60),isset($a['write']),(int)($a['days']??30));
            return ['token'=>$key,'success'=>'Connection created. Copy the token now. It will not be displayed again.'];
        case 'sentinel_access':
            sentinel_grant(str($a,'key',16),($a['grant']??'')==='1');
            return ['success'=>'Sentinel permission updated. Refresh the client tool list.'];
        case 'revoke':revoke_key(str($a,'key',16));$result=['success'=>'Connection revoked.'];break;
        case 'decide':
            $action=str($a,'decision',15);$id=str($a,'job',20);admin_decide($id,$action);
            $result=['success'=>'Review updated.','job'=>$action==='remove'?'':$id];break;
        case 'example_app':$new=app_example();break;
        case 'sample':$new=demo_draft();break;
        case 'settings':save_config($a);$result=['success'=>'Settings saved.'];break;
        case 'compose':case 'import':
            $mode=str($a,'mode',100);$id=absint($a['target']??0);
            if($op==='import')$new=proposal_from_json($mode,$id,str($a,'response',180000));
            else{
                $prompt=sanitize_textarea_field(str($a,'prompt',5000));
                $brief=compose_brief($mode,$prompt,$id);
                if(($a['method']??'')==='api'){
                    ensure(isset($a['send']),'Confirm that you want to send the prompt and relevant site data to OpenAI.');
                    $new=direct_generation($mode,$id,$brief);
                }else return compact('brief','prompt','mode','id');
            }break;
        default:throw new \RuntimeException('Unknown action.');
    }
    if(isset($new))return ['job'=>$new['id'],'success'=>'Proposal created. Review it before making any changes.','tab'=>'reviews'];
    return $result;
}
add_action('admin_menu',function(){
    if(!role_ok(wp_get_current_user()))return;
    $hook=add_menu_page(config()['label'],config()['label'],'manage_options','vibeport',__NAMESPACE__.'\admin_view','dashicons-editor-code',59);
    add_action('load-'.$hook,function(){
        require_admin();nocache_headers();
        if(current_tab()==='authorize')header('Referrer-Policy: no-referrer');
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            try{
                $r=post_action(wp_unslash($_POST));
                // No secrets, user prompts or source content ever go into the URL.
                if(!isset($r['token'])&&!isset($r['brief'])&&!array_key_exists('output',$r)){
                    set_transient('vbp1_flash_'.uid(),$r['success']??'Saved.',45);
                    wp_safe_redirect(admin_url_vp($r['tab']??current_tab(),empty($r['job'])?[]:['job'=>$r['job']]),303);exit;
                }
                $GLOBALS['vp_result']=$r;
            }catch(\Throwable $e){$GLOBALS['vp_result']=['error'=>$e instanceof \RuntimeException?$e->getMessage():'Action failed. Inspect the affected item before retrying.'];}
        }
    });
    add_action('admin_enqueue_scripts',function($screen)use($hook){
        if($screen!==$hook)return;
        wp_enqueue_style('vibeport',plugins_url('assets/workspace.css',FILE),[],VERSION);
        $cfg=config();
        if(!empty($cfg['brand'])&&!empty($cfg['accent']))wp_add_inline_style('vibeport','.vp{--teal:'.sanitize_hex_color($cfg['accent']).'}');
        wp_enqueue_script('vibeport',plugins_url('assets/workspace.js',FILE),[],VERSION,true);
        if(current_tab()==='sentinel') \VibePort\Sentinel\Admin::enqueue();
        if(!empty(config()['webmcp'])&&!config()['paused']&&current_tab()==='tools'){
            wp_localize_script('vibeport','VibePortBrowser',['nonce'=>wp_create_nonce('vbp_browser'),'url'=>admin_url('admin-ajax.php'),'tools'=>array_values(tools(true))]);
        }
    });
});
add_action('wp_ajax_vbp_browser',function(){
    check_ajax_referer('vbp_browser','nonce');
    try{
        require_admin();ensure(!empty(config()['webmcp'])&&!config()['paused']);
        limit('browser'.uid(),60);
        $a=wp_unslash($_POST);$name=str($a,'tool',45);
        $data=run_tool($name,json_decode(str($a,'args',200000),true,48),true,'WebMCP');
        log_action('Browser · '.$name);wp_send_json_success($data);
    }catch(\Throwable $e){wp_send_json_error(['error'=>$e instanceof \RuntimeException?$e->getMessage():'Tool unavailable.'],400);}
});
