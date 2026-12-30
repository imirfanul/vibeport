<?php
namespace VibePort;
defined('ABSPATH') || exit;

function app_specs(){
    $out=[];
    foreach([
      'app_list'=>['List saved mini apps and their current release number.','',false],
      'app_source'=>['Read HTML, CSS and JavaScript for an app or one of its retained versions. Never include credentials.','slug version?',false],
      'app_history'=>['Read version numbers, dates and authors for one app.','slug',false],
      'app_deploy'=>['Create or update an interactive sandboxed mini app. Supply HTML body markup, CSS and plain JavaScript in separate arguments. No remote resources, libraries, forms or server code.','slug title html css? javascript? height?',true],
      'app_rollback'=>['Restore a retained version of a mini app as a new release.','slug version',true],
      'app_suspend'=>['Turn off this app on pages that embed its shortcode.','slug',true],
      'app_resume'=>['Turn a suspended app back on.','slug',true],
      'app_page'=>['Create a draft page embedding the approved mini app.','slug title',true],
    ] as $key=>[$desc,$args,$write])$out[$key]=['Mini apps',$desc,$args,'applications',$write,'app_driver'];
    return $out;
}
function app_source_fields($args){
    $title=sanitize_text_field(str($args,'title',100));
    ensure($title!=='','Enter an app title.');
    $html=str($args,'html',44000);$css=str($args,'css',26000,false);$javascript=str($args,'javascript',56000,false);
    $height=$args['height']??460;ensure(is_int($height)&&$height>=120&&$height<=1400,'Choose a height between 120 and 1400 pixels.');
    ensure(!preg_match('~<\?|<\s*/?\s*(?:script|style|iframe|object|embed|form|link|meta|base|svg|a|img|video|audio|canvas|template)\b|\son\w+\s*=~i',$html),'Use static elements, inputs and buttons. Keep scripts in the JavaScript field.');
    ensure(!preg_match('/<\?|<\s*\/\s*script/i',$javascript),'Omit script tags and PHP.');
    ensure(!preg_match('/[<]|@import|url\s*\(/i',$css),'Use local CSS without imports or external resources.');
    $tags=array_fill_keys(explode(' ','section article header footer div main aside label fieldset legend span output strong code em b i p br hr ul ol li table thead tbody th td tr h1 h2 h3 h4 h5 h6 button input textarea select option progress meter details summary small pre'),array_fill_keys(explode(' ','id class type for name value title role aria-label aria-live aria-describedby placeholder min max step checked selected disabled required readonly hidden rows cols tabindex data-*'),true));
    $html=wp_kses($html,$tags);
    ensure(trim($html)!==''&&!preg_match('/type\s*=\s*["\']?(?:file|password)/i',$html),'Use ordinary app controls. Do not request passwords or files.');
    return compact('title','html','css','javascript','height');
}
function app_document($app){
    return '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &#39;none&#39;; script-src &#39;unsafe-inline&#39;; style-src &#39;unsafe-inline&#39;; connect-src &#39;none&#39;; form-action &#39;none&#39;; base-uri &#39;none&#39;; object-src &#39;none&#39;"><meta name="viewport" content="width=device-width,initial-scale=1"><style>*{box-sizing:border-box}body{margin:0;font:16px/1.5 system-ui;color:#142e29}button,input,select{font:inherit}'.$app['css'].'</style></head><body>'.$app['html'].'<script>"use strict";'."\n".$app['javascript']."\n".'</script></body></html>';
}
function app_frame($app){
    return '<iframe title="'.esc_attr($app['title']).'" sandbox="allow-scripts" referrerpolicy="no-referrer" loading="lazy" width="100%" height="'.(int)$app['height'].'" style="border:0;display:block;width:100%;height:'.(int)$app['height'].'px" srcdoc="'.htmlspecialchars(app_document($app),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"></iframe>';
}
add_shortcode('vibeport_app',static function($attrs){
    $slug=$attrs['slug']??'';
    if(empty(config()['applications'])||!preg_match('/^[a-z0-9_-]{1,70}$/D',$slug))return '';
    $row=opt('app_'.$slug);
    return !empty($row['enabled'])?app_frame($row['versions'][$row['current']]['source']):'';
});
function app_summary($slug,$app){
    if(!$app)return null;
    return ['slug'=>$slug,'title'=>$app['versions'][$app['current']]['source']['title'],'enabled'=>$app['enabled'],'version'=>$app['current'],'shortcode'=>'[vibeport_app slug="'.$slug.'"]'];
}
function app_driver($name,$phase,$a){
    allow('edit_theme_options');allow('unfiltered_html');
    if($name==='app_list'){
        global $wpdb;$list=[];
        $keys=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 80",$wpdb->esc_like('vbp1_app_').'%'));
        foreach($keys as $key)if($item=get_option($key))$list[]=app_summary(substr($key,strlen('vbp1_app_')),$item);
        return $list;
    }
    $slug=clean_slug($a);$old=opt('app_'.$slug);
    ensure($name==='app_deploy'||$old,'Choose a saved app from app_list.');
    if($name==='app_history'){
        $entries=[];foreach($old['versions'] as $n=>$row)$entries[]=['version'=>$n,'timestamp'=>$row['created'],'author'=>$row['author']];
        return $entries;
    }
    if($name==='app_source'||$name==='app_rollback'){
        $version=$a['version']??(string)$old['current'];ensure(ctype_digit($version)&&isset($old['versions'][$version]),'Select a retained version.');
        $source=$old['versions'][$version]['source'];if($name==='app_source')return $source;
    }
    if($name==='app_page'){
        if(isset($a['_trash'])){
            $id=$a['_trash'];allow('delete_post',$id);$p=get_post($id);
            ensure($p&&$p->post_type==='page'&&$p->post_status==='draft'&&EMPTY_TRASH_DAYS>0,'Only an unmodified draft can move to Trash.');
            if($phase==='plan')return work_plan('Undo app page',draft_state($p),['trash'=>$id],false);
            ensure(wp_trash_post($id),'Trash unavailable.');return work_done('Moved the app page to Trash.');
        }
        allow('edit_pages');ensure($old['enabled'],'Resume this app before embedding it.');
        $title=sanitize_text_field(str($a,'title',220));$summary=app_summary($slug,$old);
        $content="<!-- wp:shortcode -->\n".$summary['shortcode']."\n<!-- /wp:shortcode -->";
        if($phase==='plan')return work_plan('Create app draft page',null,compact('title','content','summary'));
        $id=checked(wp_insert_post(wp_slash(['post_type'=>'page','post_title'=>$title,'post_content'=>$content,'post_status'=>'draft']),true));
        ensure($id&&get_post_status($id)==='draft','Draft not created.');
        return work_done('Created app page #'.$id,[$name,compact('slug')+['_trash'=>$id]],$id);
    }
    $before=app_summary($slug,$old);
    if($old)$before['fingerprint']=digest($old);
    if($name==='app_suspend'||$name==='app_resume'){
        $enabled=$name==='app_resume';ensure($old['enabled']!==$enabled,'This app is already in that state.');
        if($phase==='plan')return work_plan(($enabled?'Resume ':'Suspend ').$slug,$before,compact('enabled'));
        $old['enabled']=$enabled;ensure(put('app_'.$slug,$old));
        return work_done('Changed app availability.',[$enabled?'app_suspend':'app_resume',compact('slug')]);
    }
    if($name==='app_deploy')$source=app_source_fields($a);
    $version=($old['current']??0)+1;
    if($old){
        $before['source']=$old['versions'][$old['current']]['source'];
        ensure($before['source']!==$source,'The app already matches this version.');
    }else ensure(count(app_driver('app_list','read',[]))<80,'App limit reached.');
    if($phase==='plan')return work_plan('Deploy app '.$slug.' · version '.$version,$before,['slug'=>$slug,'version'=>$version,'source'=>$source,'enabled'=>$old['enabled']??true,'shortcode'=>'[vibeport_app slug="'.$slug.'"]']);
    $versions=$old['versions']??[];$versions[$version]=['source'=>$source,'created'=>time(),'author'=>uid()];
    $versions=array_slice($versions,-6,null,true);
    $state=['versions'=>$versions,'enabled'=>$old['enabled']??true,'current'=>$version];
    ensure(put('app_'.$slug,$state)&&opt('app_'.$slug)===$state,'Could not confirm this app release.');
    $undo=$old?['app_rollback',['slug'=>$slug,'version'=>(string)$old['current']]]:['app_suspend',compact('slug')];
    return work_done('Saved version '.$version.'. Use [vibeport_app slug="'.$slug.'"] or create a draft with app_page.',$undo,$slug);
}
function app_example(){
    return run_tool('app_deploy',[
        'slug'=>'project-estimate','title'=>'Project estimate','height'=>385,
        'html'=>'<main><small>STUDIO / PROJECT PLANNER</small><h2>Estimate your website</h2><label for="pages">Pages</label><input id="pages" type="range" min="1" max="12" value="4"><output id="quantity"></output><p><label><input id="shop" type="checkbox"> Include a small shop</label></p><strong id="total" aria-live="polite"></strong><p>Sample pricing for demonstration.</p></main>',
        'css'=>'main{border-radius:22px;background:#eff6ef;padding:24px 7%;max-width:720px;margin:auto}small{font-weight:700;letter-spacing:1.5px}h2{font-size:clamp(20px,4vw,28px);margin:12px 0}input{accent-color:#0a6554}input[type=range]{width:60%;margin:0 12px;vertical-align:middle}strong{color:#075345;font-size:30px}p{margin:10px 0}',
        'javascript'=>'const get=id=>document.getElementById(id);function update(){const n=Number(get("pages").value);get("quantity").textContent=n;get("total").textContent="৳"+(n*2500+(get("shop").checked?12500:0)).toLocaleString("en-US")}document.addEventListener("input",update);update();'
    ],true,'Local example');
}
