<?php
/**
 * Plugin Name: VibePort — AI Workspace
 * Description: Connect MCP assistants to a WordPress site. Review proposed content, design, SEO and store changes before applying them, with conflict checks and rollback.
 * Version: 0.12.1
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 * Text Domain: vibeport
 */
namespace VibePort;
defined('ABSPATH') || exit;
const VERSION = '0.12.1';
const NS = 'vibeport/v1';
const BASE = __DIR__;
const FILE = __FILE__;

function opt($name, $fallback = []) { return get_option('vbp1_'.$name, $fallback); }
function put($name,$value){ return update_option('vbp1_'.$name,$value,false); }
function rm($name){return delete_option('vbp1_'.$name);}
function uid(){return (int)get_current_user_id();}
function admin_url_vp($tab='home', $args=[]){return add_query_arg(array_merge(['page'=>'vibeport','tab'=>$tab],$args),admin_url('admin.php'));}
function config(){return array_merge(['label'=>'VibePort','oauth'=>false,'paused'=>false,'instructions'=>'','style'=>'','css'=>'','private'=>false,'woo'=>false,'webmcp'=>false,'files'=>false,'meta_keys'=>''],opt('config'));}
function ensure($ok,$error='Not available to this connection.'){if(!$ok)throw new \RuntimeException($error);}
function allow($cap,...$args){ensure(current_user_can($cap,...$args),'Your WordPress account lacks the required permission.');}
function str($a,$k,$len=200,$required=true){
    $s=$a[$k]??'';
    ensure(is_string($s)&&strlen($s)<=$len&&(! $required || trim($s)!==''),'Check the value of '.$k.' (maximum '.$len.' bytes).');
    return $s;
}
function num($a,$k='id',$min=1,$max=2147483647){
    $n=$a[$k]??null;
    ensure(is_int($n)&&$n>=$min&&$n<=$max,'Check '.$k.'. Expected an integer between '.$min.' and '.$max.'.'); return $n;
}
function json($v){return wp_json_encode($v,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
function pretty($v){return wp_json_encode($v,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
function cut($v,$size=200){$v=(string)$v;return function_exists('mb_substr')?mb_substr($v,0,$size):wp_check_invalid_utf8(substr($v,0,$size),true);}
function plain($text){return trim(preg_replace('/\s+/u',' ',wp_strip_all_tags((string)$text))??'');}
function digest($data){return hash('sha256',json($data));}
function checked($result){if(is_wp_error($result))throw new \RuntimeException(wp_strip_all_tags($result->get_error_message()));return $result;}
function log_action($what,$detail=''){
    $events=opt('events');array_unshift($events,['time'=>time(),'user'=>uid(),'event'=>$what,'detail'=>cut($detail,100)]);
    put('events',array_slice($events,0,150));
}
function limit($id,$max){
    $k='vbp1_rate_'.substr(hash('sha256',$id),0,18);
    $r=get_transient($k);if(!$r||$r[0]+60<=time())$r=[time(),0];
    ensure(++$r[1]<=$max,'Too many requests. Wait one minute.');set_transient($k,$r,70);
}
function role_ok($user){
    return $user && user_can($user,'manage_options') && (!is_multisite() || is_super_admin($user->ID));
}
function require_admin(){ensure(role_ok(wp_get_current_user()),'Administrator access required.');}
function style_text(){return (string)opt('styles','');}
add_action('wp_head',function(){
    $css=style_text(); if($css==='')return;
    echo '<style id="vibeport-reviewed-css">'.str_replace('<','',$css).'</style>';
},100);
require_once BASE.'/inc/modules/sentinel/module.php';
foreach(['inspect','editor','packages','changes','operations','commercial','catalog','connect','site-health','admin'] as $file)require_once BASE.'/inc/'.$file.'.php';

function suspend(){
    if (!WorkspaceHealth::disconnect()) {
        error_log('VibePort health disconnect pending. Revoke site health in the workspace or retry after reactivation.');
    }
    wp_clear_scheduled_hook(WorkspaceHealth::HOOK);
    \VibePort\Sentinel\Schedule::clear();
    \VibePort\Sentinel\Telemetry::stop();
    foreach(opt('connections') as $id=>$a) revoke_key($id);
    put('connections',[]);put('epoch',wp_generate_uuid4());
    wp_clear_scheduled_hook('vbp1_cleanup');
}
register_deactivation_hook(FILE,__NAMESPACE__.'\suspend');
register_activation_hook(FILE,function($network){
    if($network)wp_die('Activate VibePort on individual sites to isolate connections.');
    if(!opt('epoch',''))put('epoch',wp_generate_uuid4());
    if(!wp_next_scheduled('vbp1_cleanup'))wp_schedule_event(time()+7200,'daily','vbp1_cleanup');
});
add_action('vbp1_cleanup',function(){
    \VibePort\Sentinel\Telemetry::cleanup();
    foreach(opt('connections') as $id=>$row)if($row['expires']<time())revoke_key($id);
    foreach(change_list() as $id=>$row){
        if(($row['updated']??0)+30*DAY_IN_SECONDS<time()&&!in_array($row['state'],['writing','failed'],true))rm('job_'.$id);
    }
});
