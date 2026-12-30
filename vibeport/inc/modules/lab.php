<?php
namespace VibePort;
defined('ABSPATH') || exit;
function lab_specs(){
    $groups=[
      'media'=>['Media','media_driver',[
        'upload_image'=>['Import an inline base64 PNG, JPEG or WebP image up to 170 KB.','title image_base64 alt?',true],
        'import_image'=>['Import one public HTTPS image, up to 6 MB, after administrator approval.','url title alt?',true],
        'resize_image'=>['Create a scaled copy in the media library. Original remains untouched.','id width height',true],
        'crop_image'=>['Crop an image from the center to a new Media Library file.','id width height',true],
        'rotate_image'=>['Create a rotated copy at 90, 180 or 270 degrees counterclockwise.','id degrees',true],
        'flip_image'=>['Make a flipped copy using horizontal or vertical direction.','id direction',true],
        'image_usage'=>['Check featured image and markup references, limited to accessible content.','id',false],
      ]],
      'acf'=>['ACF','acf_driver',[
        'acf_groups'=>['List Advanced Custom Fields groups.','',false],
        'acf_group'=>['Read a group and its fields.','id',false],
        'acf_field'=>['Inspect one field by field key.','key',false],
        'acf_create_group'=>['Create a native field group for a chosen content type.','title type',true],
        'acf_edit_group'=>['Change a group title, description or active state.','id data',true],
        'acf_copy_group'=>['Clone a field group and its definitions.','id',true],
        'acf_delete_group'=>['Permanently remove a group definition and its field definitions.','id',true],
        'acf_create_field'=>['Add a field to a group ID. Data accepts name, type, label, instructions, required, choices and menu_order.','id data',true],
        'acf_edit_field'=>['Change field label, instructions, required flag, choices or ordering.','key data',true],
        'acf_duplicate_field'=>['Duplicate a field definition in the same group.','key',true],
        'acf_delete_field'=>['Permanently delete a field definition.','key',true],
        'acf_values'=>['Read allowed fields on a post by public field names.','id',false],
        'acf_set'=>['Update an allowed field by field key. Supply a JSON object with a value property.','id key data',true],
        'acf_add_row'=>['Append a repeater row using the value property. Requires ACF Pro.','id key data',true],
        'acf_update_row'=>['Replace one 1-based repeater row using the value property.','id key position data',true],
        'acf_remove_row'=>['Remove one 1-based repeater row.','id key position',true],
        'acf_clear'=>['Clear an allowed field on a post.','id key',true],
      ]],
      'records'=>['Editorial','editorial_driver',[
        'seo_details'=>['Read search titles, social metadata, canonical links and focus terms.','id',false],
        'seo_changes'=>['Set supported Yoast or Rank Math fields. Use seo_details for keys.','id data',true],
        'content_metrics'=>['Measure approximate reading time, sentence length, images, links and header structure.','id',false],
        'site_schema'=>['Check canonical URL, permalink rules, indexing flag and registered sitemap providers.','',false],
        'list_redirects'=>['Read the site’s VibePort redirect rules.','',false],
        'save_redirect'=>['Save a local path redirect. Supply a JSON object with to and status, 301, 302, 307 or 308.','path data',true],
        'remove_redirect'=>['Remove a VibePort redirect by path.','path',true],
        'cf7_read'=>['Read a Contact Form 7 title and field template. Excludes mail configuration.','id',false],
        'cf7_form'=>['Create or revise a Contact Form 7 field template. Leave ID empty for a new form.','title content id?',true],
        'table_summary'=>['Count records in selected core tables. Does not expose row data.','',false],
        'replace_preview'=>['Dry-run a literal text change across a comma-separated list of post IDs.','ids find replace',false],
        'replace_many'=>['Propose changing literal text on up to 30 pages or posts. Review the entire batch.','ids find replace',true],
        'orphan_media'=>['Find images without a parent in a page of the Media Library. References may exist elsewhere.','page?',false],
      ]],
      'woo business'=>['Commerce','editorial_driver',[
        'product_batch_preview'=>['Dry-run price and inventory changes. Data contains an items list of id and product fields.','data',false],
        'product_batch'=>['Apply an approved batch of up to 20 simple products with before and after snapshots.','data',true],
        'store_stock'=>['Get out-of-stock or low stock simple products from a page of inventory.','page?',false],
      ]]
    ];
    $specs=[];foreach($groups as $scope=>[$label,$driver,$items])foreach($items as $name=>[$desc,$args,$write])$specs[$name]=[$label,$desc,$args,$scope,$write,$driver];
    return $specs;
}
function image_info($bytes){
    ensure(is_string($bytes)&&strlen($bytes)<=6291456,'Image exceeds 6 MB.');
    $meta=@getimagesizefromstring($bytes);
    $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    ensure($meta&&isset($ext[$meta['mime']])&&$meta[0]*$meta[1]<=18000000,'Supply a JPEG, PNG or WebP file up to 18 megapixels.');
    return ['format'=>$ext[$meta['mime']],'mime'=>$meta['mime'],'width'=>$meta[0],'height'=>$meta[1],'bytes'=>strlen($bytes),'fingerprint'=>hash('sha256',$bytes)];
}
function media_driver($name,$phase,$a){
    allow('upload_files');$id=$a['id']??0;
    require_once ABSPATH.'wp-admin/includes/image.php';
    require_once ABSPATH.'wp-admin/includes/file.php';
    if($name==='image_usage'){
        check_image($id);global $wpdb;$url=wp_get_attachment_url($id);
        $found=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON p.ID=m.post_id AND m.meta_key='_thumbnail_id' WHERE p.post_content LIKE %s OR m.meta_value=%s LIMIT 300",'%'.$wpdb->esc_like($url).'%',(string)$id));
        $out=[];foreach($found as $i)try{$p=content_post((int)$i);$out[]=['id'=>$i,'title'=>$p->post_title];}catch(\RuntimeException $e){}return $out;
    }
    $title=sanitize_text_field($a['title']??'');$alt=sanitize_text_field($a['alt']??'');$payload=[];$bytes=null;
    if($name==='upload_image'){
        $bytes=base64_decode(str($a,'image_base64',235000),true);
        $payload=image_info($bytes);
    }elseif($name==='import_image'){
        $url=str($a,'url',1800);
        ensure(str_starts_with($url,'https://')&&wp_http_validate_url($url)&&!wp_parse_url($url,PHP_URL_USER),'Use a public HTTPS image URL.');
        $payload=['source'=>$url];
        if($phase==='write'){
            $r=checked(wp_safe_remote_get($url,['timeout'=>18,'redirection'=>1,'limit_response_size'=>6291457]));
            ensure(wp_remote_retrieve_response_code($r)===200,'Image download failed.');$bytes=wp_remote_retrieve_body($r);
            $payload=image_info($bytes);
        }
    }else{
        check_image($id);$src=get_attached_file($id);$dir=realpath(wp_get_upload_dir()['basedir']);
        ensure($src&&$dir&&is_file($src)&&!is_link($src)&&str_starts_with(realpath($src),$dir.DIRECTORY_SEPARATOR),'Local Media Library file required.');
        $title=get_the_title($id).' · '.str_replace('_',' ',$name);$alt=get_post_meta($id,'_wp_attachment_image_alt',true);
        $payload=['source'=>$id,'version'=>hash_file('sha256',$src)]+$a;
        if(isset($a['width']))ensure(max($a['width'],$a['height'])<=5000&&$a['width']*$a['height']<=14000000,'Image dimensions too large.');
        if(isset($a['degrees']))ensure(in_array($a['degrees'],[90,180,270],true),'Use 90, 180 or 270 degrees.');
        if(isset($a['direction']))ensure(in_array($a['direction'],['horizontal','vertical'],true),'Use horizontal or vertical.');
        if($phase==='write'){
            $editor=checked(wp_get_image_editor($src));
            $result=match($name){
                'resize_image','crop_image'=>$editor->resize($a['width'],$a['height'],$name==='crop_image'),
                'rotate_image'=>$editor->rotate($a['degrees']),
                'flip_image'=>$editor->flip($a['direction']==='horizontal',$a['direction']==='vertical')
            };
            checked($result);$tmp=wp_tempnam('vp-image');
            try{
                $out=checked($editor->save($tmp.'.png','image/png'));$bytes=file_get_contents($out['path']);$payload=image_info($bytes);
            }finally{foreach(array_unique([$tmp,$tmp.'.png',$out['path']??$tmp]) as $f)if(is_file($f))wp_delete_file($f);}
        }
    }
    ensure($title!=='','Supply a descriptive title.');
    if($phase==='plan')return work_plan('Add image · '.$title,null,['title'=>$title,'alt'=>$alt]+$payload,false);
    $temp=wp_tempnam('vp-source');$clean=$temp.'.'.$payload['format'];
    try{
        ensure(file_put_contents($temp,$bytes)!==false,'Temporary storage failed.');
        $editor=checked(wp_get_image_editor($temp,['mime_type'=>$payload['mime']]));
        $result=checked($editor->save($clean,$payload['mime']));
        $bytes=file_get_contents($result['path']);$payload=image_info($bytes);
    }finally{foreach(array_unique([$temp,$clean,$result['path']??$temp]) as $f)if(is_file($f))wp_delete_file($f);}
    $file=wp_upload_bits((sanitize_title($title)?:'image').'.'.$payload['format'],null,$bytes);
    ensure(empty($file['error']),'Cannot save to uploads directory.');
    $ref=checked(wp_insert_attachment(['post_title'=>$title,'post_status'=>'inherit','post_mime_type'=>$payload['mime']],$file['file'],0,true));
    wp_update_attachment_metadata($ref,wp_generate_attachment_metadata($ref,$file['file']));
    update_post_meta($ref,'_wp_attachment_image_alt',wp_slash($alt));check_image($ref);
    return work_done('Added image #'.$ref.' to the Media Library.',null,$ref);
}
function field_summary($field){
    return array_intersect_key((array)$field,array_flip(['ID','name','key','type','label','title','parent','menu_order','required','instructions','active','location','choices','description','multiple']));
}
function acf_input($value,$depth=0){
    ensure($depth<9,'Field too deeply nested.');
    if(is_array($value)){
        $out=[];foreach($value as $key=>$v){
            ensure(!preg_match('/passw|secret|credential|token|api.?key/i',(string)$key),'Sensitive fields are not supported.');
            $out[$key]=acf_input($v,$depth+1);
        }return $out;
    }
    if(!is_string($value))return $value;
    ensure(!str_contains($value,'[')&&!str_contains($value,'{{')&&!is_serialized($value),'Use plain field values.');
    return sanitize_textarea_field($value);
}
function acf_driver($name,$phase,$a){
    allow('manage_options');$id=$a['id']??0;
    if($name==='acf_groups')return array_map(__NAMESPACE__.'\field_summary',acf_get_field_groups());
    if($name==='acf_values'){
        content_post($id);$values=[];
        foreach(array_filter(array_map('trim',explode(',',config()['meta_keys']))) as $field){
            $f=get_field_object($field,$id,false,false);
            if($f&&!in_array($f['type'],['password','user','file'],true))$values[$field]=['field'=>field_summary($f),'value'=>get_field($f['key'],$id,false)];
        }return $values;
    }
    $field=isset($a['key'])?acf_get_field(str($a,'key',90)):null;
    if(isset($a['key']))ensure(is_array($field)&&$field['key']===$a['key'],'Choose an existing ACF field key.');
    if($name==='acf_field')return field_summary($field);
    $data=isset($a['data'])?data_object($a['data']):[];$inverse=null;
    if(in_array($name,['acf_set','acf_clear','acf_add_row','acf_update_row','acf_remove_row'],true)){
        content_post($id);$key=$field['key'];$fn=$field['name'];
        ensure(in_array($fn,array_map('trim',explode(',',config()['meta_keys'])),true)&&!in_array($field['type'],['password','file','user','wysiwyg'],true),'Enable this public field in Settings.');
        $current=get_field($key,$id,false);$delete=$name==='acf_clear';$exists=metadata_exists('post',$id,$fn);
        if(!$delete&&$name!=='acf_remove_row')ensure(array_key_exists('value',$data),'Supply a value.');
        $next=$delete?null:acf_input($data['value']??null);
        if(str_ends_with($name,'_row')){
            ensure($field['type']==='repeater','Choose a repeater field.');
            $rows=$current?:[];
            if($name==='acf_add_row')$rows[]=$next;
            else{
                $idx=(int)$a['position']-1;ensure(isset($rows[$idx]),'Unknown row.');
                if($name==='acf_remove_row')array_splice($rows,$idx,1);else $rows[$idx]=$next;
            }
            $next=$rows;
        }
        if(!$delete){
            if($field['type']==='url')ensure(is_string($next)&&wp_http_validate_url($next),'Expected a URL.');
            if($field['type']==='number')ensure(is_numeric($next),'Expected a number.');
            if($field['type']==='email')ensure(is_string($next)&&is_email($next),'Expected an email.');
            if($field['type']==='image')check_image((int)$next);
            if(function_exists('acf_validate_value'))ensure(acf_validate_value($next,$field,'acf['.$key.']')===true,'Value does not match the ACF definition.');
        }
        if($phase==='plan')return work_plan('ACF '.$fn.' on #'.$id,['value'=>$current,'exists'=>$exists],['value'=>$next,'exists'=>!$delete]);
        if($delete)delete_field($key,$id);else update_field($key,$next,$id);
        acf_flush_value_cache($id,$fn);
        ensure($delete?!metadata_exists('post',$id,$fn):metadata_exists('post',$id,$fn),'ACF save not confirmed.');
        $inverse=[$exists?'acf_set':'acf_clear',compact('id','key')+($exists?['data'=>json(['value'=>$current])]:[])];
        return work_done('Updated '.$fn,$inverse,$id);
    }
    $group=$id?acf_get_field_group($id):null;
    if($id)ensure($group&&empty($group['local']),'Choose a database-managed ACF group.');
    if($name==='acf_group')return field_summary($group)+['fields'=>array_map(__NAMESPACE__.'\field_summary',acf_get_fields($group)?:[])];
    if($name==='acf_create_group'){
        ensure(isset(types()[$a['type']]),'Choose an available public post type.');
        $data=['title'=>sanitize_text_field(str($a,'title',150)),'location'=>[[['param'=>'post_type','operator'=>'==','value'=>$a['type']]]]];
    }
    if($name==='acf_edit_group')request_keys($data,'title description active');
    if($name==='acf_create_field'){
        request_keys($data,'name type label instructions required choices menu_order');
        ensure(preg_match('/^[a-z][a-z0-9_]{0,59}$/D',$data['name']??'')&&!preg_match('/pass|token|secret|auth|credential|api.?key/i',$data['name']),'Choose a public field name.');
        ensure(in_array($data['type']??'',['text','textarea','url','email','number','date_picker','color_picker','true_false','select','radio','checkbox','image','relationship','gallery','repeater','group','link','range','post_object'],true)&&acf_get_field_type($data['type']),'Field type unavailable.');
        $data['parent']=$id;
    }
    if($name==='acf_edit_field')request_keys($data,'label instructions required choices menu_order');
    if($field)ensure(empty($field['local'])&&!empty($field['ID']),'This field definition is managed in code.');
    $data=acf_input($data);
    $before=$field?field_summary($field):($group?field_summary($group):null);
    if($phase==='plan')return work_plan(str_replace('_',' ',$name).' '.($field['name']??$group['title']??$data['title']??''),$before,$data?:['action'=>$name],false);
    $result=match($name){
        'acf_create_group'=>acf_update_field_group(['key'=>'group_'.bin2hex(random_bytes(7))]+$data),
        'acf_edit_group'=>acf_update_field_group(array_replace($group,$data)),
        'acf_copy_group'=>acf_duplicate_field_group($id),
        'acf_delete_group'=>acf_delete_field_group($id),
        'acf_create_field'=>acf_update_field(['key'=>'field_'.bin2hex(random_bytes(7))]+$data),
        'acf_edit_field'=>acf_update_field(array_replace($field,$data)),
        'acf_duplicate_field'=>acf_duplicate_field($field['ID']),
        'acf_delete_field'=>acf_delete_field($field['ID'])
    };
    ensure((bool)$result,'ACF did not confirm the definition change.');
    $ref=is_array($result)?($result['ID']??$result['key']??''):$id;
    return work_done('ACF definition change saved. Reference '.$ref,null,$ref);
}
function redirect_path($path){
    ensure(is_string($path)&&preg_match('~^/[a-zA-Z0-9/_-]+/?$~D',$path)&&!str_contains($path,'//')&&!preg_match('~^/(wp-|index\.php|xmlrpc|\.well-known|feed|robots)~i',$path),'Use a local public path such as /our-studio/.');
    return rtrim($path,'/');
}
add_action('template_redirect',function(){
    if(is_admin()||wp_doing_ajax()||!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true))return;
    $path=rtrim((string)wp_parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH),'/');
    $r=opt('redirects')[$path]??null;
    if($r&&wp_safe_redirect(origin_of(home_url('/')).$r['to'],$r['status'],'VibePort'))exit;
},1);
function seo_keys(){
    return ['_yoast_wpseo_title','_yoast_wpseo_metadesc','_yoast_wpseo_focuskw','_yoast_wpseo_canonical','_yoast_wpseo_opengraph-title','_yoast_wpseo_opengraph-description','_yoast_wpseo_twitter-title','_yoast_wpseo_twitter-description','rank_math_title','rank_math_description','rank_math_focus_keyword','rank_math_canonical_url','rank_math_facebook_title','rank_math_facebook_description'];
}
function editorial_driver($name,$phase,$a){
    $id=$a['id']??0;
    if($name==='table_summary'){
        $out=[];global $wpdb;foreach(['posts','postmeta','terms','comments','users','options','term_relationships'] as $tbl)$out[$tbl]=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->$tbl}");return $out;
    }
    if($name==='orphan_media')return array_values(array_filter(media($a),static fn($m)=>!wp_get_post_parent_id($m['id'])));
    if($name==='store_stock'){
        $out=[];foreach(product_list($a) as $p)if($p['stock']!==null&&(int)$p['stock']<=(int)get_option('woocommerce_notify_low_stock_amount',2))$out[]=$p;
        return $out;
    }
    if($name==='content_metrics'){
        $p=content_post($id);$s=plain($p->post_content);
        $words=preg_split('/\s+/u',$s,-1,PREG_SPLIT_NO_EMPTY);$sent=preg_split('/[.!?।]+/u',$s,-1,PREG_SPLIT_NO_EMPTY);
        return checks($p)+['estimated_words'=>count($words),'estimated_minutes'=>ceil(count($words)/200),'words_per_sentence'=>round(count($words)/max(1,count($sent)),1)];
    }
    if($name==='site_schema')return ['home'=>home_url('/'),'indexing_allowed'=>(bool)get_option('blog_public'),'permalinks'=>get_option('permalink_structure'),'sitemaps'=>array_keys(wp_get_sitemaps()->registry->get_providers()),'front_page'=>(int)get_option('page_on_front')];
    if(in_array($name,['seo_details','seo_changes'],true)){
        content_post($id);$curr=[];
        foreach(seo_keys() as $key)$curr[$key]=metadata_exists('post',$id,$key)?get_post_meta($id,$key,true):null;
        if($phase==='read')return $curr;
        $d=data_object($a['data']);request_keys($d,implode(' ',seo_keys()));$new=$curr;
        foreach($d as $key=>$value){
            ensure(is_string($value)||$value===null,'Supply text or null.');
            if($value!==null&&str_contains($key,'canonical'))ensure(preg_match('~^https?://~i',$value)&&esc_url_raw($value)===$value,'Invalid canonical URL.');
            $new[$key]=$value===null?null:sanitize_text_field($value);
        }
        if($phase==='plan')return work_plan('SEO metadata #'.$id,$curr,$new);
        foreach($d as $key=>$_){
            if($new[$key]===null)delete_post_meta($id,$key);
            else update_post_meta($id,$key,wp_slash($new[$key]));
        }
        clean_post_cache($id);
        ensure(editorial_driver('seo_details','read',compact('id'))===$new,'Saved SEO values differ. Check metadata.');
        return work_done('Updated SEO values. Verify any external search index.',[$name,['id'=>$id,'data'=>json(array_intersect_key($curr,$d))]],$id);
    }
    if(str_contains($name,'redirect')){
        $rules=opt('redirects');if($phase==='read')return $rules;
        $path=redirect_path($a['path']);$old=$rules[$path]??null;$new=null;
        if($name==='save_redirect'){
            $d=data_object($a['data']);$dest=redirect_path($d['to']??'');$status=$d['status']??301;
            ensure(in_array($status,[301,302,307,308],true),'Choose 301, 302, 307 or 308.');
            $new=['to'=>$dest,'status'=>$status];$rules[$path]=$new;$seen=[];$h=$path;
            while(isset($rules[$h])){ensure(!isset($seen[$h]),'Redirect loop.');$seen[$h]=true;$h=$rules[$h]['to'];}
        }else unset($rules[$path]);
        if($phase==='plan')return work_plan('Redirect '.$path,['rule'=>$old],['rule'=>$new]);
        ensure(put('redirects',$rules),'Redirect not saved.');
        return work_done('Updated redirect for '.$path,[$old?'save_redirect':'remove_redirect',['path'=>$path,'data'=>json($old)]]);
    }
    if(str_starts_with($name,'cf7_')){
        ensure(class_exists('\WPCF7_ContactForm'),'Activate Contact Form 7.');
        $form=$id?\WPCF7_ContactForm::get_instance($id):\WPCF7_ContactForm::get_template();
        ensure($form,'Contact form missing.');
        if($id)allow('wpcf7_edit_contact_form',$id);else allow('wpcf7_edit_contact_forms');
        $before=$id?['title'=>$form->title(),'content'=>$form->prop('form')]:null;
        if($phase==='read')return $before;
        $content=str($a,'content',40000);
        ensure(!preg_match('/<\s*(script|form|object|iframe)|\[\s*(file|hidden|acceptance\s+.*default:on)|\son\w+\s*=/i',$content),'Use standard contact field tags without attachments.');
        $after=['title'=>sanitize_text_field(str($a,'title',200)),'content'=>wp_kses_post($content)];
        if($phase==='plan')return work_plan('Contact form · '.$after['title'],$before,$after,$before!==null);
        $props=$form->get_properties();$props['form']=$after['content'];$form->set_properties($props);$form->set_title($after['title']);
        $form->save();$ref=$form->id();ensure($ref,'Contact form could not be saved.');
        return work_done('Saved contact form #'.$ref.'. Check mail fields before publishing.',$before?[$name,['id'=>$id]+$before]:null,$ref);
    }
    $commerce=str_starts_with($name,'product_batch');$old=[];$new=[];
    if($commerce){
        $items=data_object($a['data'])['items']??[];
        ensure(is_array($items)&&count($items)>0&&count($items)<=20,'Select 1 to 20 products.');
        foreach($items as $item){
            request_keys($item,'id regular_price sale_price stock_quantity');
            $pid=num($item);$p=product($pid);ensure($p->is_type('simple')&&!isset($old[$pid]),'Use distinct simple products.');
            ensure(!$p->get_date_on_sale_from()&&!$p->get_date_on_sale_to(),'Handle scheduled discounts in WooCommerce.');
            unset($item['id']);ensure($item,'Provide a price or quantity.');
            $old[$pid]=array_intersect_key(product_state($p),$item);
            foreach($item as $key=>$value){
                if($key==='stock_quantity'){ensure($p->managing_stock(),'Stock management must be enabled.');num($item,$key,0,9999999);}
                else ensure(is_string($value)&&(($value===''&&$key==='sale_price')||preg_match('/^\d{1,9}(\.\d{1,4})?$/D',$value)),'Provide a decimal price string.');
            }
            $new[$pid]=$item;$v=$item+product_state($p);
            ensure($v['sale_price']===''||(float)$v['sale_price']<(float)$v['regular_price'],'Sale price must be lower than regular price.');
        }
    }else{
        if(!isset($a['_restore'])){
            $find=str($a,'find',900);$replacement=str($a,'replace',1000,false);
            ensure(!preg_match('/[<>\[\]{}"\\\\]/',$find.$replacement),'Choose ordinary visible text.');
        }
        foreach(split_ids($a['ids']) as $pid){
            $p=content_post($pid);ensure(in_array(builder($pid),['classic','gutenberg'],true)&&in_array($p->post_type,['post','page'],true),'Select non-builder posts or pages.');
            ensure(!preg_match('~<(script|style|pre|code)\b|\[[a-zA-Z_]~i',$p->post_content),'Found code or a shortcode. Edit separately.');
            if(isset($a['_restore']))$text=$a['_restore'][$pid];
            else{
                $parts=wp_html_split($p->post_content);
                foreach($parts as $i=>$part)if($i%2===0)$parts[$i]=str_replace($find,esc_html($replacement),$part);
                $text=implode('',$parts);
            }
            if($text===$p->post_content)continue;
            $old[$pid]=$p->post_content;$new[$pid]=$text;
        }
    }
    if($phase==='read')return ['before'=>$old,'after'=>$new,'count'=>count($new)];
    if($phase==='plan')return work_plan(($commerce?'Update products':'Replace visible text').' · '.count($new),$old,$new);
    $update=function($pid,$value)use($commerce){
        if($commerce){
            $p=product($pid);foreach($value as $prop=>$v)$p->{'set_'.$prop}($v);ensure($p->save(),'Product update failed.');
            $actual=product_state(product($pid));
            foreach($value as $prop=>$v)ensure($actual[$prop]==$v,'Check normalized product data.');
        }else{
            checked(wp_update_post(wp_slash(['ID'=>$pid,'post_content'=>$value]),true));
            ensure(get_post($pid)->post_content===$value,'Text update failed.');
        }
    };
    $changed=[];
    try{foreach($new as $pid=>$value){$changed[]=$pid;$update($pid,$value);}}
    catch(\Throwable $e){foreach(array_reverse($changed) as $pid)try{$update($pid,$old[$pid]);}catch(\Throwable $err){log_action('Batch restore needs attention','#'.$pid);}throw $e;}
    if($commerce){$items=[];foreach($old as $pid=>$value)$items[]=['id'=>$pid]+$value;$undo=['data'=>json(['items'=>$items])];}
    else $undo=['ids'=>implode(',',array_keys($old)),'_restore'=>$old];
    return work_done('Saved and reloaded '.count($new).' records.',[$name,$undo]);
}
