<?php
namespace VibePort;
defined('ABSPATH') || exit;

// Conservative text synchronization for editors that store both source and compiled content.
function document_specs(){
    return [
        'builder_text_outline'=>['Layouts','List supported text fields from an existing Brizy, Visual Composer or SeedProd document. Compiled pages and private form settings are omitted.','id','build',false,'document_driver'],
        'builder_text_replace'=>['Layouts','Replace one unambiguous static phrase in editor data and its saved HTML for a supported document. Use builder_text_outline first.','id find replace','build',true,'document_driver'],
    ];
}
function document_snapshot($post,$engine){
    $id=$post->ID;$compiled=null;$encoded=false;
    if($engine==='brizy'){
        ensure(class_exists('\Brizy_Editor_Post')&&\Brizy_Editor_Post::isBrizyEnabled($id),'Activate Brizy on this page.');
        $obj=\Brizy_Editor_Post::get($id);
        $source=$obj->getEditorData(true);$compiled=$obj->getCompiledSections();
    }elseif($engine==='visualcomposer'){
        ensure(defined('VCV_PREFIX'),'Activate Visual Composer.');
        $source=get_post_meta($id,VCV_PREFIX.'pageContent',true);
        ensure(is_string($source),'Unsupported editor data.');
        $encoded=str_starts_with(strtolower($source),'%7b')||str_starts_with(strtolower($source),'%5b');
        if($encoded)$source=rawurldecode($source);
    }elseif($engine==='seedprod'){
        ensure(defined('SEEDPROD_PLUGIN_PATH'),'Activate SeedProd.');
        $source=$post->post_content_filtered;
    }else throw new \RuntimeException('Choose an existing Visual Composer, SeedProd or Brizy page.');
    ensure(is_string($source)&&is_array(json_decode($source,true,65))&&strlen($source)<800000,'Choose a smaller page using an editable JSON source.');
    return ['engine'=>$engine,'source'=>$source,'encoded'=>$encoded,'compiled'=>$compiled,'html'=>$post->post_content,'status'=>$post->post_status];
}
function document_texts($data,&$items){
    if(!is_array($data))return;
    foreach($data as $key=>$v){
        if(preg_match('/script|style|code|css|tracking|form|analytics|notification|password|api.?key|secret|token|url|link/i',(string)$key))continue;
        if(is_array($v)){document_texts($v,$items);continue;}
        if(is_string($v)&&preg_match('/^(?:text|content|title|heading|subtitle|headline|buttonText|label|description|textContent)$/iD',(string)$key)&&!preg_match('~<(?:script|style|iframe|object|form|embed)\b~i',$v)){
            $s=plain($v);
            if($s!=='')$items[]=['field'=>$key,'text'=>cut($s,400)];
        }
    }
}
function document_visible($html,$find,$replace){
    ensure(is_string($html)&&substr_count($html,$find)===1,'A unique copy of the text must exist in the rendered page.');
    $masked=preg_replace('~<(script|style|textarea|template|noscript)\b[^>]*>.*?</\1\s*>~is','',$html);
    ensure(is_string($masked),'Choose a smaller page.');$n=0;
    foreach(wp_html_split($masked) as $idx=>$part)if($idx%2===0)$n+=substr_count($part,$find);
    ensure($n===1,'The phrase must be visible text outside markup and scripts.');
    return replace_once($html,$find,$replace);
}
function write_document($id,$d){
    $post=['ID'=>$id,'post_content'=>$d['html']];
    if($d['engine']==='seedprod')$post['post_content_filtered']=$d['source'];
    checked(wp_update_post(wp_slash($post),true));
    if($d['engine']==='visualcomposer'){
        $source=$d['encoded']?rawurlencode($d['source']):$d['source'];
        update_post_meta($id,VCV_PREFIX.'pageContent',wp_slash($source));
    }
    if($d['engine']==='brizy'){
        $obj=\Brizy_Editor_Post::get($id);
        $obj->setCompiledSections($d['compiled']);
        $obj->setEditorData($d['source']);
        $obj->setDataVersion($obj->getCurrentDataVersion()+1);
        ensure($obj->save(),'Brizy rejected the save.');
        \Brizy_Editor_Post::cleanClassCache();
    }
    clean_post_cache($id);
    ensure(document_snapshot(get_post($id),$d['engine'])===$d,'Read-back differed from the proposal.');
}
function document_driver($name,$phase,$a){
    $id=num($a);$p=content_post($id);$engine=builder($id);
    $old=document_snapshot($p,$engine);$data=json_decode($old['source'],true,65);$items=[];
    document_texts($data,$items);
    if($phase==='read')return ['engine'=>$engine,'items'=>array_slice($items,0,150),'total'=>count($items)];
    if(!function_exists('wp_check_post_lock'))require_once ABSPATH.'wp-admin/includes/post.php';
    ensure(!wp_check_post_lock($id),'An editor has this page open.');
    $find=str($a,'find',350);$replace=str($a,'replace',350);
    foreach([$find,$replace] as $phrase)ensure(preg_match('/^[\p{L}\p{M}\p{N} .,!?:_\x{2013}\x{2014}-]+$/uD',$phrase),'Use plain words and simple punctuation.');
    $next=$old;
    if(isset($a['_restore']))$next=$a['_restore'];
    else{
        ensure($find!==$replace&&substr_count(implode("\n",array_column($items,'text')),$find)===1,'Choose an exact phrase from one supported text field.');
        $next['source']=replace_once($old['source'],$find,$replace);
        $fresh=[];document_texts(json_decode($next['source'],true,65),$fresh);
        ensure($fresh!==$items&&count($fresh)===count($items)&&str_contains(implode("\n",array_column($fresh,'text')),trim($replace)),'Select a visible, unambiguous phrase.');
        $next['html']=document_visible($old['html'],$find,$replace);
        if($engine==='brizy'){
            $s=json_decode($old['compiled'],true,65);
            ensure(is_array($s)&&!empty($s['blocks']),'Save this page in Brizy first.');
            $matches=0;
            foreach($s['blocks'] as $row)if(str_contains($row['html']??'',$find)){
                document_visible($row['html'],$find,$replace);++$matches;
            }
            ensure($matches===1,'No unique compiled block.');$next['compiled']=replace_once($old['compiled'],$find,$replace);
        }
    }
    if($phase==='plan')return work_plan('Update '.$engine.' text #'.$id,['phrase'=>$find,'version'=>digest($old),'status'=>$old['status']],['phrase'=>$replace,'version'=>digest($next)]);
    try{write_document($id,$next);}
    catch(\Throwable $e){
        try{write_document($id,$old);}catch(\Throwable $failed){throw new \RuntimeException('Automatic recovery failed. Inspect the original revision and restore a backup.');}
        throw new \RuntimeException('The builder changed this content during save. The original was restored.');
    }
    return work_done('Saved document #'.$id,[$name,['id'=>$id,'find'=>$replace,'replace'=>$find,'_restore'=>$old]],$id);
}
