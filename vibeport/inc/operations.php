<?php
namespace VibePort;
defined('ABSPATH') || exit;

foreach(['records','projects','builders','lab','agency','forms','documents','feedback','elementor','directions','content','apps'] as $part)require_once __DIR__.'/modules/'.$part.'.php';

function scope_labels(){
    return [
        'records'=>['WordPress administration','Edit menus, content, redirects, terms, comments and Site Editor records. Some deletes are permanent.'],
        'people'=>['Personal data','Access author records and customer contact information. Enable only for trusted, authorized clients.'],
        'business'=>['Store administration','Requires WooCommerce access. Allows proposals affecting orders, inventory, coupons, taxes and shipping. Use a test store first.'],
        'acf'=>['Advanced Custom Fields','Manage field groups and field definitions. Values are limited to your allowed field names.'],
        'media'=>['Media imports','Accept uploaded images, transformations and image imports. Review before adding a public attachment.'],
        'build'=>['Builder layouts','Design new sections, change nodes and reorder layouts for supported builders.'],
        'projects'=>['Draft theme workspace','Copy your theme, inspect source files and propose edits. Theme source can include confidential information.'],
        'software'=>['Software maintenance','Propose directory installs, activation changes, software updates and reviewed code changes. Back up first.'],
        'applications'=>['Interactive mini apps','Allow reviewed HTML, CSS and JavaScript in sandboxed shortcode frames. Review the full source before preview or deployment. Turning this off hides embedded apps.'],
        'sharing'=>['Client feedback','Allow expiring text previews, guest comments and two-version votes. Connected clients can read display names and comments.'],
        'agency'=>['Agency workspace','Save team instructions, access configured sites and request changes across sites.'],
        'external'=>['External design and audit services','Permit requests to configured stock image, design and performance APIs. These providers can log queries or charge fees.']
    ];
}
function extensions(){
    static $all;
    if(!isset($all))$all=record_specs()+project_specs()+layout_specs()+lab_specs()+agency_specs()+form_specs()+document_specs()+feedback_specs()+elementor_specs()+direction_specs()+content_specs()+app_specs();
    return $all;
}
function extension_allowed($name,$cfg=null){
    $e=extensions()[$name]??null;if(!$e)return false; if(str_starts_with($name,'cf7_')&&!class_exists('\WPCF7_ContactForm'))return false;
    $cfg??=config();
    if(str_starts_with($name,'app_')&&(!current_user_can('unfiltered_html')||!current_user_can('edit_theme_options')))return false;
    if(str_starts_with($name,'elementor_')&&(!defined('ELEMENTOR_VERSION')||!class_exists('\\Elementor\\Plugin')))return false;
    if(str_starts_with($name,'builder_text_')&&!defined('VCV_PREFIX')&&!defined('SEEDPROD_PLUGIN_PATH')&&!defined('BRIZY_VERSION')&&!class_exists('\\Brizy_Editor_Post'))return false;
    if(str_starts_with($name,'wpforms_')&&(!function_exists('wpforms')||!function_exists('wpforms_current_user_can')))return false;
    if(in_array($name,['acf_add_row','acf_update_row','acf_remove_row'],true)&&(!function_exists('acf_get_field_type')||!acf_get_field_type('repeater')))return false;
    if(str_starts_with($name,'fleet_')&&!sites_config())return false;
    if(str_starts_with($name,'ability_')&&(!function_exists('wp_get_ability')||!defined('VIBEPORT_ABILITIES')||!is_array(VIBEPORT_ABILITIES)||!VIBEPORT_ABILITIES))return false;
    if($name==='stock_photos'&&(!defined('VIBEPORT_PEXELS_KEY')||!VIBEPORT_PEXELS_KEY))return false;
    if($name==='figma_frame'&&(!defined('VIBEPORT_FIGMA_TOKEN')||!VIBEPORT_FIGMA_TOKEN))return false;
    if(str_starts_with($name,'html_')&&!class_exists('DOMDocument'))return false;
    foreach(explode(' ',$e[3]) as $scope){
        if($scope==='')continue;
        if(empty($cfg[$scope]))return false;
        if($scope==='woo'&&!class_exists('WooCommerce'))return false;
        if($scope==='acf'&&!function_exists('acf_get_field_groups'))return false;
    }
    return true;
}
function data_object($s){
    ensure(is_string($s)&&strlen($s)<260000&&str_starts_with(ltrim($s),'{'),'Supply a JSON object.');
    $v=json_decode($s,true,40);
    ensure(is_array($v)&&json_last_error()===JSON_ERROR_NONE,'Invalid JSON object.');
    return $v;
}
function request_keys($input,$list){
    $bad=array_diff(array_keys($input),explode(' ',$list));
    ensure(!$bad,'Unsupported field. Allowed fields include '.$list.'.');
}
function work_plan($label,$before,$after,$undoable=true){
    ensure(digest($before)!==digest($after),'This operation has no effect.');
    return ['label'=>$label,'before'=>$before,'after'=>$after,'undoable'=>$undoable];
}
function work_done($note,$inverse=null,$ref=null){
    return ['receipt'=>sanitize_text_field($note),'inverse'=>$inverse,'ref'=>$ref];
}
function extension_dispatch($name,$phase,$a){
    require_admin();$def=extensions()[$name]??null;
    ensure($def&&extension_allowed($name),'This integration is disabled or unavailable.');
    ensure($phase==='read'?!$def[4]:$def[4],'Invalid access mode.');
    $driver=__NAMESPACE__.'\\'.$def[5];
    return $driver($name,$phase,$a);
}
function extension_call($name,$a,$source){
    ensure(!config()['paused'],'Workspace is paused.');
    if(!is_write_tool($name))return extension_dispatch($name,'read',$a);
    limit('changes'.uid(),15);
    ensure(count(change_list())<100,'Clear old review items first.');
    $reason=sanitize_textarea_field(str($a,'reason',500,false));unset($a['reason']);
    if(extensions()[$name][5]==='layout_driver')$a['_seed']=bin2hex(random_bytes(16));
    $plan=extension_dispatch($name,'plan',$a);
    $id=bin2hex(random_bytes(10));
    $job=['kind'=>'operation','key'=>$name,'id'=>$id,'state'=>'pending','created'=>time(),'updated'=>time(),
          'source'=>sanitize_text_field($source),'user'=>uid(),'target'=>(int)($a['id']??0),'args'=>$a,'reason'=>$reason]+$plan;
    ensure(strlen(json($job))<2300000,'Operation too large. Select a smaller change.');
    ensure(add_option('vbp1_job_'.$id,$job,'',false),'Could not save review.');
    log_action('Proposed',$job['label']);
    return public_job($job)+['review'=>admin_url_vp('reviews',['job'=>$id]),'message'=>'Awaiting administrator approval.'];
}
function operation_decide($j,$undo){
    $id=$j['id'];
    if($undo){
        ensure(!empty($j['inverse']),'No automatic undo is available. Check the saved review and restore your backup if needed.');
        [$name,$args]=$j['inverse'];
    }else{
        $name=$j['key'];$args=$j['args'];
    }
    $plan=extension_dispatch($name,'plan',$args);
    $expected=$undo?$j['saved']:digest([$j['before'],$j['after']]);
    ensure(hash_equals($expected,digest([$plan['before'],$plan['after']])),'Conflict. The target or proposed change has changed. Refresh its data first.');
    $j['state']='writing';$j['reviewer']=uid();$j['updated']=time();
    ensure(put('job_'.$id,$j),'Could not store the recovery snapshot.');
    try{
        $done=extension_dispatch($name,'write',$args);
        $j['receipt']=$done['receipt'];$j['ref']=$done['ref'];
        $j['inverse']=null;
        if(!$undo&&isset($done['inverse'])){
            try{
                [$rev,$revArgs]=$done['inverse'];$next=extension_dispatch($rev,'plan',$revArgs);
                $j['saved']=digest([$next['before'],$next['after']]);$j['inverse']=$done['inverse'];
            }catch(\Throwable $e){$j['receipt'].=' Automatic undo was not available after saving.';}
        }
        $j['state']=$undo?'rolled_back':'applied';$j['updated']=time();
    }catch(\Throwable $e){
        $j['state']='failed';$j['failure']=$e instanceof \RuntimeException?cut($e->getMessage(),400):'An integration reported an error. Verify the target manually.';
        put('job_'.$id,$j);log_action('Check target',$j['label']);throw $e;
    }
    ensure(put('job_'.$id,$j),'Could not save outcome. Check the target before retrying.');log_action($j['state'],$j['label']);
}
function command_view($result){
    $tools=tools();$choice=$result['command']??sanitize_key($_GET['command']??'site_context');
    if(!isset($tools[$choice]))$choice='site_context';
    if($choice==='app_page'&&isset($_GET['app_slug']))$result['arguments']=json(['slug'=>sanitize_key(wp_unslash($_GET['app_slug']))]);
    echo '<div class="vp-title"><h2>Run a tool</h2><p>Inspect results here or send one change for review. You can use these tools without an AI account.</p></div><section class="vp-card">';
    form_start('run');echo '<label>Find a tool<input type="search" placeholder="Search by name, group or description" id="vp-quick-search" autocomplete="off"></label><label>Tool<select name="command" id="vp-command">';
    $labels=[];$catalog=specs();
    foreach($tools as $key=>$tool){
        $labels[$key]=[$tool['description'],$tool['inputSchema'],is_write_tool($key)];
        echo '<option value="'.esc_attr($key).'" '.selected($key,$choice,false).'>'.h($catalog[$key][0].' · '.$key).'</option>';
    }
    echo '</select></label><p id="vp-help"></p><div class="vp-fields" id="vp-inputs"></div>';
    echo '<input type="hidden" id="vp-schemas" value="'.esc_attr(json($labels)).'">';
    echo '<details id="vp-manual" open><summary>Arguments as JSON</summary><textarea name="arguments" class="vp-mono" rows="6" id="vp-json" aria-label="Arguments">'.esc_textarea($result['arguments']??'{}').'</textarea></details>';
    echo '<div class="vp-actions">';btn('Run tool');echo '</div></form></section>';
    if(array_key_exists('output',$result)){
        echo '<section class="vp-card"><h2>Result</h2><pre id="vp-output">'.h(pretty($result['output'])).'</pre><button type="button" class="vp-btn soft" data-copy="vp-output">Copy result</button></section>';
    }
}
