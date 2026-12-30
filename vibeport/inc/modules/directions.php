<?php
namespace VibePort;
defined('ABSPATH') || exit;

function direction_specs(){
    $out=[];
    foreach([
      'list_directions'=>['List saved design directions and the active set.','',false],
      'get_direction'=>['Read a saved palette, type and spacing scale, guidance and CSS names.','slug',false],
      'save_direction'=>['Save an inactive design direction. Data accepts colors, sizes, spacing as named maps and notes as a string. Use hex and px, rem or em.','slug title data',true],
      'import_direction'=>['Import a Tokens Studio or DTCG object, or a Figma palette from figma_outline. Use color and dimension tokens.','slug title data',true],
      'export_direction'=>['Export a named set as DTCG-style JSON.','slug',false],
      'activate_direction'=>['Add the selected presets to WordPress global styles and supply the active design to Studio.','slug',true],
      'deactivate_direction'=>['Remove active presets and guidance without removing the saved direction.','',true],
      'delete_direction'=>['Delete an inactive design direction.','slug',true],
      'check_direction'=>['Find literal hex colors and font sizes outside a design direction in saved post markup.','slug id',false],
    ] as $name=>[$desc,$args,$edit])$out[$name]=['Design direction',$desc,$args,'records',$edit,'direction_driver'];
    return $out;
}
function active_direction(){
    $key=opt('active_direction','');return $key?(opt('directions')[$key]??null):null;
}
function direction_parse($input){
    request_keys($input,'colors sizes spacing notes');
    $out=['notes'=>sanitize_textarea_field(str($input,'notes',3000,false))];$count=0;
    foreach(['colors','sizes','spacing'] as $key){
        $map=$input[$key]??[];
        ensure(is_array($map)&&count($map)<=60,'Supply up to 60 named tokens per group.');
        $out[$key]=[];
        foreach($map as $slug=>$value){
            ensure(preg_match('/^[a-z0-9][a-z0-9-]{0,44}$/D',(string)$slug),'Use short, lower-case hyphenated token names.');
            if($key==='colors')ensure(is_string($value)&&sanitize_hex_color($value),'Use three or six digit hex colors.');
            else ensure(is_string($value)&&preg_match('/^\d{1,4}(\.\d{1,4})?(px|rem|em)$/D',$value),'Use px, rem or em dimensions.');
            $out[$key][$slug]=$value;++$count;
        }
        ksort($out[$key]);
    }
    ensure($count,'Supply at least one token.');return $out;
}
function direction_import($data){
    if(isset($data['palette'])&&is_array($data['palette'])&&array_is_list($data['palette'])){
        $colors=[];foreach($data['palette'] as $i=>$value)$colors['swatch-'.($i+1)]=$value;
        return direction_parse(compact('colors'));
    }
    $byPath=[];$visited=0;
    $walk=function($node,$keys=[],$inherited='')use(&$walk,&$byPath,&$visited){
        ensure(++$visited<=900&&count($keys)<14&&is_array($node),'Unsupported token tree.');
        $type=$node['$type']??$node['type']??$inherited;
        if($keys&&(isset($node['$value'])||isset($node['value']))){
            $byPath[implode('.',$keys)]=[$type,$node['$value']??$node['value']];return;
        }
        foreach($node as $k=>$child)if(is_array($child)&&!str_starts_with((string)$k,'$'))$walk($child,array_merge($keys,[$k]),$type);
    };
    $walk($data);$out=[];
    foreach($byPath as $path=>[$type,$value]){
        $seen=[];
        while(is_string($value)&&preg_match('/^\{([^{}]+)\}$/D',$value,$ref)){
            $key=$ref[1];ensure(isset($byPath[$key])&&!isset($seen[$key]),'A token reference is missing or circular.');
            $seen[$key]=true;[$alias,$value]=$byPath[$key];$type=$type?:$alias;
        }
        if($type==='color'){
            $bucket='colors';
            if(is_array($value)){
                ensure(($value['colorSpace']??'')==='srgb'&&count($value['components']??[])===3&&($value['alpha']??1)==1,'Use opaque sRGB colors.');
                $rgb='#';foreach($value['components'] as $part){ensure(is_numeric($part)&&$part>=0&&$part<=1,'Invalid sRGB value.');$rgb.=sprintf('%02x',round($part*255));}$value=$rgb;
            }
        }else{
            ensure(in_array($type,['fontSizes','fontSize','spacing','dimension'],true),'Use color, font size and spacing tokens only.');
            $bucket=preg_match('/font|size|typography/i',$type.'.'.$path)?'sizes':'spacing';
            if(is_array($value))$value=($value['value']??'').($value['unit']??'');
        }
        $key=sanitize_title(str_replace('.','-',preg_replace('/^(colors|sizes|spacing)\./','',$path)));
        ensure(!isset($out[$bucket][$key]),'Duplicate token name.');$out[$bucket][$key]=$value;
    }
    return direction_parse($out);
}
function direction_driver($name,$phase,$args){
    allow('edit_theme_options');
    $active=opt('active_direction','');$items=opt('directions');
    if($name==='list_directions')return ['active'=>$active,'directions'=>array_map(static fn($d)=>$d['title'],$items)];
    $slug=$name==='deactivate_direction'?$active:clean_slug($args);
    $old=$items[$slug]??null;
    if(!in_array($name,['save_direction','import_direction'],true))ensure($old,'Select an existing direction.');
    if($name==='get_direction')return $old;
    if($name==='export_direction'){
        $result=[];
        foreach(['colors','sizes','spacing'] as $bucket)foreach($old[$bucket] as $key=>$value){
            if($bucket==='colors'){
                $hex=substr($value,1);if(strlen($hex)===3)$hex=preg_replace('/(.)/','$1$1',$hex);
                $value=['colorSpace'=>'srgb','components'=>array_map(static fn($pair)=>hexdec($pair)/255,str_split($hex,2))];
            }else{
                preg_match('/^([0-9.]+)(px|em|rem)$/',$value,$parts);$value=['value'=>(float)$parts[1],'unit'=>$parts[2]];
            }
            $result[$bucket][$key]=['$type'=>$bucket==='colors'?'color':'dimension','$value'=>$value];
        }return $result;
    }
    if($name==='check_direction'){
        $doc=content_post(num($args))->post_content;
        preg_match_all('/#(?:[0-9a-f]{6}|[0-9a-f]{3})\b/i',$doc,$colors);
        preg_match_all('/font-size\s*:\s*([0-9.]+(?:px|rem|em))/i',$doc,$sizes);
        return ['other_colors'=>array_values(array_unique(array_udiff($colors[0],$old['colors'],'strcasecmp'))),'other_sizes'=>array_values(array_unique(array_diff($sizes[1],$old['sizes'])))];
    }
    if(in_array($name,['activate_direction','deactivate_direction'],true)){
        $next=$name==='activate_direction'?$slug:'';
        if($phase==='plan')return work_plan('Change WordPress design presets',['active'=>$active,'data'=>active_direction()],['active'=>$next,'data'=>$next?$old:null]);
        ensure(put('active_direction',$next),'Could not update the active direction.');
        if(function_exists('wp_clean_theme_json_cache'))wp_clean_theme_json_cache();
        \WP_Theme_JSON_Resolver::clean_cached_data();
        $undo=$active?['activate_direction',['slug'=>$active]]:['deactivate_direction',[]];
        return work_done('Updated editor presets. Reload open editors.',$undo);
    }
    ensure($slug!==$active,'Deactivate this set before changing it.');
    $next=null;
    if($name!=='delete_direction'){
        $input=data_object($args['data']);$map=$name==='import_direction'?direction_import($input):direction_parse($input);
        $next=['title'=>sanitize_text_field(str($args,'title',120))]+$map;
        ensure($old||count($items)<30,'Remove an unused set first.');
    }
    if($phase==='plan')return work_plan('Design direction · '.$slug,$old,$next??['delete'=>true]);
    if($next===null)unset($items[$slug]);else $items[$slug]=$next;
    ensure(put('directions',$items),'Change was not saved.');
    $undo=$old?['save_direction',['slug'=>$slug,'title'=>$old['title'],'data'=>json(array_diff_key($old,['title'=>true]))]]:['delete_direction',compact('slug')];
    return work_done('Saved the design library.',$undo);
}
add_filter('wp_theme_json_data_theme',static function($theme){
    $active=active_direction();if(!$active)return $theme;
    $data=$theme->get_data();$settings=[];
    foreach(['colors'=>['color','palette','color'],'sizes'=>['typography','fontSizes','size'],'spacing'=>['spacing','spacingSizes','size']] as $name=>[$group,$key,$value]){
        if(!$active[$name])continue;
        $existing=$data['settings'][$group][$key]??[];
        $presets=$existing['theme']??(array_is_list($existing)?$existing:[]);
        $used=array_column($presets,'slug');
        foreach($active[$name] as $slug=>$v){
            if(in_array('vp-'.$slug,$used,true))continue;
            $presets[]=['slug'=>'vp-'.$slug,'name'=>$active['title'].' · '.ucwords(str_replace('-',' ',(string)$slug)),$value=>$v];
        }
        $settings[$group][$key]=$presets;
    }
    return $theme->update_with(['version'=>2,'settings'=>$settings]);
},40);
