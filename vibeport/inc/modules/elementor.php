<?php
namespace VibePort;
defined('ABSPATH') || exit;

function elementor_specs(){
    $out=[];
    foreach([
        'elementor_widgets'=>['List installed Elementor widgets, including which are enabled for static insertion.','search?',false],
        'elementor_controls'=>['Inspect control IDs, field types and select options for an installed widget. Use the widget slug.','slug',false],
        'elementor_check'=>['Check a saved Elementor layout for missing widget types, repeated identifiers, invalid node shapes and depth.','id',false],
        'elementor_kit'=>['Read the active Elementor kit palette, typography and supported IDs.','',false],
        'elementor_colors'=>['Update existing global color IDs. Data maps IDs to hex colors, e.g. {"primary":"#126251"}.','data',true],
        'elementor_fonts'=>['Update existing global typography IDs. Data maps IDs to font family and weight, e.g. {"primary":{"family":"Georgia","weight":"700"}}.','data',true],
        'elementor_add_widget'=>['Append one static widget to an existing Elementor container or column ID. Use elementor_controls first. Data is the settings object.','id node slug data',true],
    ] as $key=>[$desc,$args,$edit])$out[$key]=['Elementor',$desc,$args,'build',$edit,$key==='elementor_add_widget'?'layout_driver':'elementor_driver'];
    return $out;
}
function supported_widgets(){
    return explode(' ','heading text-editor image button divider spacer icon icon-list image-box icon-box counter progress testimonial alert social-icons star-rating rating tabs accordion toggle image-carousel image-gallery gallery basic-gallery video google_maps price-table price-list');
}
function elementor_widget($slug){
    $item=\Elementor\Plugin::$instance->widgets_manager->get_widget_types($slug);
    ensure($item&&$item->get_name()===$slug,'Select a registered Elementor widget.');return $item;
}
function editable_control($key,$type){
    return in_array($type,['text','textarea','wysiwyg','select','choose','color','slider','number','switcher','media','gallery','url','icons','repeater'],true)
        &&preg_match('/^[a-z][a-z0-9_]{0,70}$/D',$key)&&!preg_match('/code|script|html|css|attributes|template|query|dynamic|shortcode|form_id|webhook|api_key|password|token|custom_id/i',$key);
}
function describe_controls($controls,$depth=0){
    $out=[];
    foreach($controls as $key=>$c){
        $name=$c['name']??$key;$type=$c['type']??'';
        if(!editable_control($name,$type))continue;
        $desc=['type'=>$type,'label'=>plain($c['label']??$name)];
        if(in_array($type,['select','choose'],true))$desc['choices']=array_keys($c['options']??[]);
        if($type==='repeater'&&!$depth)$desc['fields']=describe_controls($c['fields']??[],1);
        $out[$name]=$desc;
    }return $out;
}
function static_controls($data,$controls,$depth=0){
    ensure(is_array($data)&&count($data)<=60&&$depth<=1,'Use a small static widget configuration.');
    $byname=[];foreach($controls as $key=>$c)$byname[$c['name']??$key]=$c;
    $out=[];
    foreach($data as $key=>$value){
        $control=$byname[$key]??null;$type=$control['type']??'';
        ensure($control&&editable_control($key,$type),'Unsupported control. See elementor_controls.');
        switch($type){
            case 'text':case 'textarea':case 'wysiwyg':
                ensure(is_string($value)&&strlen($value)<=8000&&!preg_match('/[<>{}\[\]\\\\]/',$value),'Use static text without markup or shortcodes.');
                $value=sanitize_textarea_field($value);
                if(preg_match('/url|link|source/i',$key))ensure(preg_match('~^https://~',$value)&&esc_url_raw($value,['https'])===$value,'Use an HTTPS URL.');
                if($type==='wysiwyg')$value='<p>'.nl2br(esc_html($value),false).'</p>';
                break;
            case 'select':case 'choose':
                ensure(is_string($value)&&array_key_exists($value,$control['options']??[]),'Choose a registered control option.');break;
            case 'color':
                ensure(is_string($value)&&sanitize_hex_color($value),'Use a hex color.');break;
            case 'switcher':
                ensure(is_bool($value),'Use a boolean.');$value=$value?($control['return_value']??'yes'):'';break;
            case 'slider':case 'number':
                if($type==='slider'){
                    ensure(is_array($value)&&isset($value['size'],$value['unit'])&&in_array($value['unit'],['px','%','em','rem','vh','vw'],true),'Use size and unit.');
                    request_keys($value,'size unit');$v=$value['size'];
                }else $v=$value;
                ensure(is_numeric($v)&&abs((float)$v)<=1000000,'Choose a numeric control value.');break;
            case 'url':
                ensure(is_string($value)&&preg_match('~^(?:https://|/(?!/)|#)~',$value)&&!preg_match('/[<>{}\[\]"\\\\]/',$value),'Choose an HTTPS or site-relative link.');
                $value=['url'=>esc_url_raw($value,['https'])];break;
            case 'media':case 'gallery':
                $ids=$type==='gallery'?$value:[$value];ensure(is_array($ids)&&array_is_list($ids)&&$ids&&count($ids)<=30,'Use local attachment IDs.');
                $images=[];foreach($ids as $id){ensure(is_int($id)&&$id>0);check_image($id);$images[]=['id'=>$id,'url'=>wp_get_attachment_url($id)];}
                $value=$type==='gallery'?$images:$images[0];break;
            case 'icons':
                ensure(is_string($value)&&preg_match('/^(fas|fab|far) fa-[a-z0-9-]+$/D',$value,$m),'Choose a Font Awesome class, such as fas fa-star.');
                $value=['library'=>['fas'=>'fa-solid','far'=>'fa-regular','fab'=>'fa-brands'][$m[1]],'value'=>$value];break;
            case 'repeater':
                ensure(!$depth&&is_array($value)&&array_is_list($value)&&$value&&count($value)<=20,'Choose a list of up to 20 entries.');
                $items=[];foreach($value as $item)$items[]=['_id'=>node_id()]+static_controls($item,$control['fields']??[],1);
                $value=$items;break;
        }
        $out[$key]=$value;
    }
    return $out;
}
function insert_widget(&$nodes,$parent,$widget){
    $hits=0;
    foreach($nodes as &$node){
        if(($node['id']??'')===$parent){
            ensure(in_array($node['elType']??'',['column','container'],true),'Select a container or column.');$node['elements'][]=$widget;++$hits;
        }elseif(!empty($node['elements']))$hits+=insert_widget($node['elements'],$parent,$widget);
    }
    return $hits;
}
function elementor_driver($name,$phase,$a){
    $plugin=\Elementor\Plugin::$instance;
    if($name==='elementor_widgets'){
        $list=[];$search=str($a,'search',80,false);
        foreach($plugin->widgets_manager->get_widget_types() as $slug=>$widget){
            $title=plain($widget->get_title());
            if($search===''||stripos($slug.' '.$title,$search)!==false)$list[]=['slug'=>$slug,'title'=>$title,'insert'=>in_array($slug,supported_widgets(),true)];
        }return $list;
    }
    if($name==='elementor_controls'){
        $slug=clean_slug($a);return ['widget'=>$slug,'insert'=>in_array($slug,supported_widgets(),true),'fields'=>describe_controls(elementor_widget($slug)->get_controls())];
    }
    if($name==='elementor_check'){
        $id=num($a);content_post($id);ensure(builder($id)==='elementor','Select an Elementor page.');
        [, $data]=builder_source($id);$issues=[];$seen=[];$count=0;
        $inspect=function($nodes,$depth)use(&$inspect,&$issues,&$seen,&$count,$plugin){
            ensure(is_array($nodes)&&$depth<65,'Invalid nesting.');
            foreach($nodes as $node){
                $id=$node['id']??'';$type=$node['elType']??'';++$count;
                if(!$id||isset($seen[$id]))$issues[]='Missing or duplicate ID at node '.$count;
                $seen[$id]=true;
                if(!in_array($type,['widget','container','section','column'],true))$issues[]='Unknown node type at '.$count;
                if($type==='widget'&&!$plugin->widgets_manager->get_widget_types($node['widgetType']??'missing'))$issues[]='Unavailable widget at '.$count;
                if(!empty($node['elements']))$inspect($node['elements'],$depth+1);
            }
        };$inspect($data,0);return compact('count','issues');
    }
    allow('edit_theme_options');
    $id=(int)$plugin->kits_manager->get_active_id();
    ensure($id>0,'Open Elementor Site Settings and save the kit first.');allow('edit_post',$id);
    $kit=$plugin->documents->get($id,false);ensure($kit&&$kit->is_editable_by_current_user(),'This kit is unavailable.');
    $fields=['system_colors','custom_colors','system_typography','custom_typography'];
    $current=[];foreach($fields as $f)$current[$f]=$kit->get_settings($f)?:[];
    if($name==='elementor_kit')return ['kit'=>$id]+$current;
    $color=$name==='elementor_colors';$keys=$color?array_slice($fields,0,2):array_slice($fields,2,2);
    $old=array_intersect_key($current,array_flip($keys));$new=$old;$input=data_object($a['data']);$reverse=[];
    foreach($input as $slug=>$changes){
        $hits=0;
        foreach($keys as $key){
            foreach($new[$key] as &$item){
                if(($item['_id']??null)!==(string)$slug)continue;
                ++$hits;
                if($color){
                    ensure(is_string($changes)&&sanitize_hex_color($changes)&&isset($item['color'])&&sanitize_hex_color($item['color']),'Select a kit color with a hex value.');
                    $reverse[$slug]=$item['color'];$item['color']=$changes;
                }else{
                    ensure(is_array($changes)&&$changes,'Choose family and/or weight.');request_keys($changes,'family weight');
                    foreach($changes as $k=>$v){
                        $field='typography_font_'.$k;
                        foreach([$v,$item[$field]??null] as $x)ensure(is_string($x)&&preg_match($k==='family'?'/^[a-zA-Z0-9 -]{1,80}$/D':'/^(?:[1-9]00|normal|bold)$/D',$x),'Choose a standard font family and weight, already defined on the selected kit ID.');
                        $reverse[$slug][$k]=$item[$field];$item[$field]=$v;
                    }
                }
            }unset($item);
        }
        ensure($hits===1,'Select a unique ID from elementor_kit.');
    }
    if($phase==='plan')return work_plan('Update Elementor site settings #'.$id,['kit'=>$id]+$old,['kit'=>$id]+$new);
    $kit->update_settings($new);
    $plugin->files_manager->clear_cache();
    $fresh=$plugin->documents->get($id,false);
    foreach($keys as $key)ensure(($fresh->get_settings($key)?:[])==$new[$key],'The kit changed during save. Inspect the Elementor global settings.');
    return work_done('Saved and reloaded kit #'.$id,[$name,['data'=>json($reverse)]],$id);
}
