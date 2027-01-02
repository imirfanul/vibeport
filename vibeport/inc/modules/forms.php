<?php
namespace VibePort;
defined('ABSPATH') || exit;

function form_specs(){
    $out=[];
    foreach([
        'wpforms_read'=>['Read the field labels, types, placeholders and required flags of a WPForms form. Excludes notifications and entries.','id',false],
        'wpforms_create'=>['Create a published WPForms definition without embedding it. Data takes a fields list of type, label, required and placeholder. Supports email, text and textarea.','title data',true],
        'wpforms_edit_field'=>['Propose changes to one existing field by field ID. Data takes label, required and placeholder.','id field data',true],
        'wpforms_add_field'=>['Append a text, email or textarea field to an existing form. Supply type, label, required and placeholder in data.','id data',true],
    ] as $key=>[$desc,$args,$write])$out[$key]=['Forms',$desc,$args,'records',$write,'wpforms_driver'];
    return $out;
}
function wpforms_field($d,$field=null){
    ensure(is_array($d)&&$d,'Supply field settings.');
    $creating=$field===null;
    request_keys($d,$creating?'type label required placeholder':'label required placeholder');
    if($creating)$field=['type'=>str($d,'type',15),'required'=>'0','placeholder'=>''];
    ensure(in_array($field['type'],['text','email','textarea'],true),'Only text, email and textarea fields are supported.');
    foreach(['label','placeholder'] as $key)if(isset($d[$key])||($key==='label'&&$creating)){
        $text=sanitize_text_field(str($d,$key,240,$key==='label'));
        ensure(!preg_match('/[\[\]{}\\\\]/',$text),'Use plain text for form fields.');
        $field[$key]=$text;
    }
    if(array_key_exists('required',$d)){
        ensure(is_bool($d['required']),'The required property must be a boolean.');
        $field['required']=$d['required']?'1':'0';
    }
    return $field;
}
function wpforms_projection($data){
    $list=[];
    foreach($data['fields']??[] as $field){
        $list[]=array_intersect_key($field,array_flip(['id','type','label','required','placeholder']));
    }
    return ['title'=>$data['settings']['form_title']??'','fields'=>$list];
}
function wpforms_driver($name,$phase,$a){
    $handler=wpforms()->obj('form');ensure($handler,'Activate WPForms.');
    if($name==='wpforms_create'){
        ensure(wpforms_current_user_can('create_forms'),'Form creation is disabled.');
        $title=sanitize_text_field(str($a,'title',180));$input=data_object($a['data']);
        request_keys($input,'fields');$fields=$input['fields']??null;
        ensure(is_array($fields)&&array_is_list($fields)&&$fields&&count($fields)<=30,'Use 1 to 30 fields.');
        $next=['settings'=>['form_title'=>$title,'submit_text'=>'Send'],'fields'=>[],'field_id'=>(string)count($fields)];
        foreach($fields as $i=>$f)$next['fields'][$i]=['id'=>(string)$i]+wpforms_field($f);
        if($phase==='plan')return work_plan('Create WPForms form',null,wpforms_projection($next),false);
        $id=checked($handler->add($title,['post_content'=>wpforms_encode($next)],['builder'=>false]));
        ensure($id,'Form creation failed.');
    }else{
        $id=num($a);ensure(wpforms_current_user_can('edit_form_single',$id),'Form editing is disabled.');
        $post=$handler->get($id);ensure($post&&$post->post_type==='wpforms'&&$post->post_status==='publish','Form unavailable.');
        $old=json_decode($post->post_content,true);ensure(is_array($old)&&isset($old['settings']),'Form contains invalid data.');
        if($name==='wpforms_read')return wpforms_projection($old);
        $next=$old;
        if(isset($a['_undo'])){
            $next['fields']=$a['_undo']['fields'];$next['field_id']=$a['_undo']['field_id'];
        }elseif($name==='wpforms_edit_field'){
            $idx=str($a,'field',8);ensure(ctype_digit($idx)&&isset($old['fields'][$idx]),'Select a field from wpforms_read.');
            $next['fields'][$idx]=wpforms_field(data_object($a['data']),$old['fields'][$idx]);
        }else{
            $idx=max((int)($old['field_id']??0),1+max(array_map('intval',array_keys($old['fields']??[]))?:[-1]));
            $next['fields'][$idx]=['id'=>(string)$idx]+wpforms_field(data_object($a['data']));
            $next['field_id']=(string)($idx+1);
        }
        $before=wpforms_projection($old);$after=wpforms_projection($next);
        ensure($before!==$after,'No visible form change.');
        if($phase==='plan')return work_plan('Update WPForms form #'.$id,$before+['version'=>digest($old)],$after);
        $inverse=[$name,['id'=>$id,'_undo'=>['fields'=>$old['fields']??[],'field_id'=>$old['field_id']??'0']]];
        ensure(checked($handler->update($id,$next)),'WPForms rejected the edit.');
    }
    $saved=json_decode(get_post_field('post_content',$id,'raw'),true);
    ensure(is_array($saved)&&wpforms_projection($saved)==wpforms_projection($next),'Check the WPForms result. Native read-back differed.');
    return work_done('Saved WPForms form #'.$id,$inverse??null,$id);
}
