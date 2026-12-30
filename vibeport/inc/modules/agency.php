<?php
namespace VibePort;
defined('ABSPATH') || exit;
function agency_specs(){
    $specs=[];
    $rows=[
      'safety_report'=>['Read selected configuration, backup planning and access control indicators.','',false,''],
      'review_compare'=>['Read review status and a count of changed keys, without exposing private snapshots.','job',false,''],
      'activity_summary'=>['Summarize workspace activity by event and user.','',false,'agency'],
      'list_playbooks'=>['List the locally saved instructions and team workflows.','',false,'agency'],
      'save_playbook'=>['Store a named instruction set for reuse. No automatic execution.','slug title instructions',true,'agency'],
      'delete_playbook'=>['Remove a saved instruction set.','slug',true,'agency'],
      'team_sites'=>['List site aliases configured by an administrator.','',false,'agency'],
      'fleet_status'=>['Read the site name, WordPress version and available update counts for connected sites.','',false,'agency'],
      'fleet_read'=>['Read an allowed remote report. Use site alias, tool name and an optional arguments object.','slug tool data?',false,'agency'],
      'fleet_propose'=>['Request changes on selected sites. Data specifies a sites array, tool name and arguments. Remote administrators approve locally.','data',true,'agency'],
      'fleet_update'=>['Prepare a software update request on selected sites. Data contains sites, tool and arguments. Each affected site needs separate approval.','data',true,'agency software'],
      'allowed_commands'=>['Inspect available fixed command aliases. No shell access.','',false,''],
      'inspect_command'=>['Read a site report using an approved command alias. Supply data as an arguments object.','command data?',false,''],
      'ability_read'=>['Invoke an explicitly configured read-only Abilities API action with a JSON input object.','ability data?',false,'agency'],
      'ability_request'=>['Request a configured write ability after local review.','ability data',true,'agency'],
      'pagespeed'=>['Run a PageSpeed Insights analysis for a published page with mobile or desktop strategy.','id strategy?',false,'external'],
      'stock_photos'=>['Search Pexels with an administrator-configured API key. Check image licensing before use.','search page?',false,'external'],
      'figma_frame'=>['Read a selected frame from an authorized Figma file. Enter file key and node ID.','key node',false,'external'],
      'design_tokens'=>['Inspect native theme settings and custom VibePort design tokens.','',false,'records'],
      'save_design_token'=>['Create or update a VibePort CSS variable using a hex color, size, spacing or number.','slug value',true,'records'],
      'remove_design_token'=>['Remove a custom CSS design variable.','slug',true,'records']
    ];
    foreach($rows as $key=>[$text,$args,$edit,$scope])$specs[$key]=['Workspace',$text,$args,$scope,$edit,'agency_driver'];
    return $specs;
}
function sites_config(){
    return defined('VIBEPORT_SITES')&&is_array(VIBEPORT_SITES)?array_slice(VIBEPORT_SITES,0,20,true):[];
}
function remote_tool($site,$tool,$args){
    $c=sites_config()[$site]??null;ensure($c&&isset($c['url'],$c['token']),'Unknown site alias.');
    $url=$c['url'];$parts=wp_parse_url($url);
    $local=wp_get_environment_type()==='local'&&in_array($parts['host']??'',['127.0.0.1','localhost'],true);
    ensure(($local||str_starts_with($url,'https://'))&&empty($parts['user'])&&empty($parts['pass'])&&!isset($parts['fragment'])&&$url!==endpoint(),'Configure a different HTTPS site.');
    $request=['timeout'=>10,'redirection'=>0,'limit_response_size'=>820000,'headers'=>['Content-Type'=>'application/json','Accept'=>'application/json, text/event-stream','Authorization'=>'Bearer '.$c['token']],
        'body'=>json(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>['name'=>$tool,'arguments'=>(object)$args]])];
    $r=$local?wp_remote_post($url,$request):wp_safe_remote_post($url,$request);
    ensure(!is_wp_error($r)&&wp_remote_retrieve_response_code($r)===200,'Remote site unavailable. Check HTTPS, token and endpoint.');
    $data=json_decode(wp_remote_retrieve_body($r),true);
    ensure(($data['result']['isError']??true)===false,'Remote site declined the request. Verify permissions.');
    $out=json_decode($data['result']['content'][0]['text'],true);
    ensure(is_array($out),'Invalid remote result.');return $out;
}
function fleet_submit($name,$phase,$a){
    $sites=sites_config();
    if($name==='team_sites')return ['aliases'=>array_keys($sites)];
    $read=['site_context','health_summary','usage','plugin_inventory','theme_inventory','site_options','upcoming_updates','review_status','list_content','content_audit','content_summary','list_reviews','safety_report'];
    if($name==='fleet_read'){
        ensure(in_array($a['tool'],$read,true),'That remote read is unavailable.');
        return remote_tool(clean_slug($a),$a['tool'],isset($a['data'])?data_object($a['data']):[]);
    }
    if($name==='fleet_status'){
        $out=[];foreach($sites as $key=>$c){
            try{
                $info=remote_tool($key,'site_context',[]);$health=remote_tool($key,'health_summary',[]);
                $out[$key]=array_intersect_key($info,array_flip(['name','url','wordpress','php','theme']))+array_intersect_key($health,array_flip(['known_plugin_updates','known_theme_updates','https']));
            }catch(\Throwable $e){$out[$key]=['error'=>'Check site connection.'];}
        }return $out;
    }
    $data=data_object($a['data']);$targets=$data['sites']??[];$tool=$data['tool']??'';$args=$data['arguments']??[];
    $allowed=$name==='fleet_update'?['check_updates','update_plugin','update_theme','update_wordpress']:['new_draft','site_setting','site_css','save_playbook','save_design_token','save_redirect'];
    ensure(in_array($tool,$allowed,true)&&is_array($args),'Allowed actions include '.implode(', ',$allowed));
    ensure(is_array($targets)&&array_is_list($targets)&&$targets&&count($targets)<=8,'Supply 1 to 8 site aliases.');
    $selected=[];foreach($targets as $target){ensure(is_string($target)&&isset($sites[$target]),'Unknown site.');$selected[$target]=origin_of($sites[$target]['url']);}
    if($phase==='plan')return work_plan('Fleet request · '.$tool,null,['sites'=>$selected,'tool'=>$tool,'arguments'=>$args],false);
    $out=[];$ok=0;
    foreach($selected as $target=>$origin){
        try{$response=remote_tool($target,$tool,$args);$out[]=$target.' · '.($response['id']??'requested');$ok++;}
        catch(\Throwable $e){$out[]=$target.' · not confirmed. Check remote review queue before retrying.';}
    }
    ensure($ok>0,'No remote request confirmed. Inspect each remote queue before retrying.');
    return work_done('Confirmed '.$ok.' of '.count($selected).' remote proposals. '.implode(' / ',$out));
}
function agency_driver($name,$phase,$a){
    if($name==='team_sites'||str_starts_with($name,'fleet_'))return fleet_submit($name,$phase,$a);
    if($name==='safety_report'){
        return ['https'=>is_ssl(),'debug_display'=>WP_DEBUG&&WP_DEBUG_DISPLAY,'file_editor_disabled'=>defined('DISALLOW_FILE_EDIT')&&DISALLOW_FILE_EDIT,
            'wordpress_auto_updates_disabled'=>defined('AUTOMATIC_UPDATER_DISABLED')&&AUTOMATIC_UPDATER_DISABLED,
            'administrators'=>count_users()['avail_roles']['administrator']??0,'cron_disabled'=>defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON,
            'paused'=>config()['paused'],'active_connections'=>count(array_filter(opt('connections'),static fn($c)=>$c['expires']>time())),
            'unpublished_access'=>config()['private'],'plugins_with_known_updates'=>count((array)(get_site_transient('update_plugins')->response??[])),
            'notice'=>'Configuration observations only. Keep offsite backups and test restoration.'];
    }
    if($name==='review_compare'){
        $job=read_change($a['job']);$keys=[];
        foreach(array_unique(array_merge(array_keys((array)$job['before']),array_keys((array)$job['after']))) as $key)
            if(digest($job['before'][$key]??null)!==digest($job['after'][$key]??null))$keys[]=$key;
        return public_job($job)+['changed_fields'=>count($keys)];
    }
    if($name==='activity_summary'){
        $e=opt('events');return ['by_event'=>array_count_values(array_column($e,'event')),'by_user_id'=>array_count_values(array_column($e,'user')),'events'=>count($e)];
    }
    if(in_array($name,['inspect_command','allowed_commands'],true)){
        $aliases=['plugin list'=>'plugin_inventory','theme list'=>'theme_inventory','post list'=>'list_content','post get'=>'get_content','term list'=>'list_terms','option list'=>'site_options','cron event list'=>'scheduled_events','db size'=>'table_summary','search-replace dry-run'=>'replace_preview','core version'=>'site_context','media list'=>'media_search','menu list'=>'list_menus'];
        if($name==='allowed_commands')return $aliases;
        $key=$aliases[$a['command']]??null;ensure($key,'See allowed_commands.');
        return run_tool($key,isset($a['data'])?data_object($a['data']):[],false,'Site reports');
    }
    if(str_starts_with($name,'ability_')){
        $key=$a['ability'];$list=defined('VIBEPORT_ABILITIES')?VIBEPORT_ABILITIES:[];
        ensure(function_exists('wp_get_ability')&&isset($list[$key]),'Allowlist this ability on the server first.');
        $ability=wp_get_ability($key);ensure($ability&&$ability->get_meta_item('show_in_rest'),'Public ability required.');
        $input=isset($a['data'])?data_object($a['data']):null;$read=$phase==='read';
        ensure($list[$key]===($read?'read':'propose'),'Invalid ability access mode.');
        if($read)ensure(!empty($ability->get_meta_item('annotations')['readonly']),'Only an explicitly read-only ability is supported.');
        if($phase==='plan')return work_plan('Run ability '.$key,null,['input'=>$input,'ability'=>$key],false);
        $result=checked($ability->execute($input));return $read?$result:work_done('Ability completed. Verify the result in its owning plugin.');
    }
    if(in_array($name,['pagespeed','stock_photos','figma_frame'],true)){
        $headers=[];
        if($name==='pagespeed'){
            $p=content_post($a['id']);ensure($p->post_status==='publish','Use a published page.');
            $mode=$a['strategy']??'mobile';ensure(in_array($mode,['desktop','mobile'],true),'Invalid device.');
            $url='https://www.googleapis.com/pagespeedonline/v5/runPagespeed?'.http_build_query(['url'=>get_permalink($p),'strategy'=>$mode,'key'=>defined('VIBEPORT_PSI_KEY')?VIBEPORT_PSI_KEY:'']);
        }elseif($name==='stock_photos'){
            ensure(defined('VIBEPORT_PEXELS_KEY'),'Configure VIBEPORT_PEXELS_KEY first.');
            $headers['Authorization']=VIBEPORT_PEXELS_KEY;
            $url='https://api.pexels.com/v1/search?'.http_build_query(['query'=>str($a,'search',100),'page'=>$a['page']??1,'per_page'=>15]);
        }else{
            ensure(defined('VIBEPORT_FIGMA_TOKEN')&&preg_match('/^[A-Za-z0-9_-]+$/D',$a['key']),'Configure VIBEPORT_FIGMA_TOKEN and pick a valid file key.');
            $headers['X-Figma-Token']=VIBEPORT_FIGMA_TOKEN;
            $url='https://api.figma.com/v1/files/'.$a['key'].'/nodes?ids='.rawurlencode(str($a,'node',100));
        }
        $r=wp_safe_remote_get($url,['timeout'=>45,'redirection'=>0,'headers'=>$headers,'limit_response_size'=>6500000]);
        ensure(!is_wp_error($r)&&wp_remote_retrieve_response_code($r)===200,'Provider unavailable. Check permissions, quota and API setup.');
        $body=json_decode(wp_remote_retrieve_body($r),true);
        ensure(is_array($body),'Response too large or invalid.');
        if($name==='pagespeed')return ['field'=>$body['loadingExperience']['metrics']??[],'performance'=>$body['lighthouseResult']['categories']['performance']['score']??null,'lab_metrics'=>$body['lighthouseResult']['audits']['metrics']['details']['items'][0]??[]];
        if($name==='figma_frame')return figma_import($body['nodes'][$a['node']]??[]);
        return array_map(static fn($pic)=>['page'=>$pic['url'],'photographer'=>$pic['photographer'],'attribution'=>$pic['photographer_url'],'image'=>$pic['src']['large'],'alt'=>$pic['alt']],$body['photos']??[]);
    }
    $token=str_contains($name,'token');$key=$token?'tokens':'playbooks';
    $items=opt($key);
    if($phase==='read')return $token?['custom'=>$items,'theme'=>read_query('theme_tokens',[])]:$items;
    $slug=clean_slug($a);$old=$items[$slug]??null;$next=null;
    if($name==='save_playbook')$next=['title'=>sanitize_text_field(str($a,'title',150)),'instructions'=>sanitize_textarea_field(str($a,'instructions',8000))];
    if($name==='save_design_token'){
        $value=str($a,'value',40);
        ensure(preg_match('/^(?:#[0-9a-f]{3,8}|-?[0-9]{1,5}(\.[0-9]{1,4})?(?:px|%|em|rem|vw|vh)?)$/iD',$value),'Use a hex color or a numeric CSS size.');
        $next=['value'=>$value];
    }
    if($phase==='plan')return work_plan(str_replace('_',' ',$name).' · '.$slug,['value'=>$old],['value'=>$next]);
    if($next===null)unset($items[$slug]);else $items[$slug]=$next;
    ensure(put($key,$items),'Could not save workspace data.');
    $inverse=$token?($old?'save_design_token':'remove_design_token'):($old?'save_playbook':'delete_playbook');
    return work_done('Saved '.$slug,[$inverse,['slug'=>$slug]+(array)$old]);
}
add_action('wp_head',function(){
    $css='';
    foreach(opt('tokens') as $name=>$data)if(preg_match('/^[a-z0-9_-]+$/D',$name)&&preg_match('/^[0-9a-zA-Z#%.:-]+$/D',$data['value']))$css.='--vp-'.$name.':'.$data['value'].';';
    if($css!=='')echo '<style id="vp-tokens">:root{'.$css.'}</style>';
},40);
