<?php
namespace VibePort;
defined('ABSPATH') || exit;
// The standalone plugin always works without a license server. The operator can opt into a metered installation.
function licensing_enabled(){return defined('VIBEPORT_LICENSE_REQUIRED')&&VIBEPORT_LICENSE_REQUIRED===true;}
function subscription_url(){
    if(!defined('VIBEPORT_LICENSE_URL'))return '';
    $url=untrailingslashit(VIBEPORT_LICENSE_URL);
    if(!str_starts_with($url,'https://')||wp_parse_url($url,PHP_URL_USER)||wp_parse_url($url,PHP_URL_QUERY)||wp_parse_url($url,PHP_URL_FRAGMENT))return '';
    return $url;
}
function subscription_status($mode='verify'){
    if(!licensing_enabled())return ['plan'=>'independent','valid'=>true];
    $host=subscription_url();
    if(!$host||!defined('VIBEPORT_LICENSE_KEY')||!preg_match('/^vpl_[0-9a-f]{64}$/D',VIBEPORT_LICENSE_KEY))return ['valid'=>false,'plan'=>'unconfigured'];
    $site=hash('sha256',untrailingslashit(home_url()));
    $cache='vbp1_sub_'.substr(digest([$host,$site,VIBEPORT_LICENSE_KEY]),0,24);
    if($mode==='verify'&&($saved=get_transient($cache)))return $saved;
    if($mode==='verify'&&opt('deactivated',false))return ['valid'=>false,'plan'=>'released'];
    $release=$mode==='release';
    $response=wp_safe_remote_post($host.'/api/'.($release?'release':'verify'),[
        'timeout'=>6,'redirection'=>0,'limit_response_size'=>5000,'headers'=>['Content-Type'=>'application/json','Authorization'=>'Bearer '.VIBEPORT_LICENSE_KEY],
        'body'=>json(compact('site'))]);
    $remote=is_wp_error($response)?null:json_decode(wp_remote_retrieve_body($response),true);
    if($release){
        ensure(!empty($remote['released']),'Release failed. Check the licensing server.');
        delete_transient($cache);put('deactivated',true);return ['plan'=>'released','valid'=>false];
    }
    $valid=is_array($remote)&&!empty($remote['valid'])&&in_array($remote['plan']??'',['solo','studio','agency'],true);
    $status=['plan'=>$valid?$remote['plan']:'unavailable','valid'=>$valid,'limit'=>$valid?(int)$remote['limit']:0];
    if($valid)rm('deactivated');set_transient($cache,$status,$valid?900:60);
    return $status;
}
function license_permits($name,$s=null){
    if(!licensing_enabled())return true;
    $s??=subscription_status();
    if(!$s['valid'])return false;
    if(str_starts_with($name,'fleet_')||$name==='team_sites')return $s['plan']==='agency';
    if(in_array($name,['product_batch','replace_many'],true))return $s['plan']!=='solo';
    return true;
}
function commercial_form($c){
    echo '<section class="vp-card"><h2>Client branding</h2>';
    flag('brand','Use your agency identity','Use the workspace name on the Plugins screen and inside this dashboard. The plugin stays visible to site owners.',!empty($c['brand']));
    echo '<div class="vp-fields"><label>Agency name<input type="text" maxlength="60" name="agency_name" value="'.esc_attr($c['agency_name']??'').'"></label>';
    echo '<label>Accent color<input type="color" name="accent" value="'.esc_attr($c['accent']??'#08614f').'"></label>';
    echo '<label>Logo attachment ID<input type="number" name="logo" min="0" value="'.(int)($c['logo']??0).'"></label></div></section>';
}
function commercial_status(){
    if(!licensing_enabled())return;
    $s=subscription_status();
    echo '<section class="vp-card"><h2>Subscription</h2><p>Current status · '.h(ucfirst($s['plan'])).'</p><div class="vp-actions">';
    if(subscription_url())echo '<a class="vp-btn soft" href="'.esc_url(subscription_url()).'" target="_blank" rel="noreferrer">Plans and billing</a>';
    form_start('subscription');hidden('mode','refresh');btn('Verify license');echo '</form>';
    if($s['valid']){form_start('subscription','','Release this site from the subscription?');hidden('mode','release');btn('Release site','danger');echo '</form>';}
    echo '</div></section>';
}
add_filter('all_plugins',function($list){
    $file=plugin_basename(FILE);$cfg=config();
    if(!empty($cfg['brand'])&&isset($list[$file])){
        $list[$file]['Name']=esc_html($cfg['label']);
        $list[$file]['Title']=esc_html($cfg['label']);
        $list[$file]['Author']=esc_html($cfg['agency_name']??'');
        $list[$file]['AuthorName']=$list[$file]['Author'];
    }return $list;
});
