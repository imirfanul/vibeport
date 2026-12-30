<?php
namespace VibePort;
defined('ABSPATH') || exit;
function content_specs(){
    $out=[];
    foreach([
        'front_page'=>['Read the current homepage and posts page configuration.','',false],
        'set_front_page'=>['Choose a published homepage with an optional different posts page ID in blog. Omit id to display latest posts.','id? blog?',true],
        'type_schema'=>['Read features, supported fields and taxonomies on an editable public post type.','type',false],
        'registered_types'=>['List site-specific custom post types managed by this plugin.','',false],
        'register_type'=>['Define a public post type. Data takes singular, plural and optional archive and hierarchical booleans. WordPress prefixes the type key with vp_.','slug data',true],
        'remove_type'=>['Remove an empty VibePort post type. This operation refuses to remove a type with any records.','slug',true],
        'trash_custom'=>['Move a supported custom post to Trash. Requires WordPress trash and delete permission.','id',true],
        'restore_custom'=>['Recover a trashed custom post as a draft.','id',true],
    ] as $key=>[$desc,$args,$edit])$out[$key]=['Site structure',$desc,$args,'records'.(str_ends_with($key,'_custom')?' private':''),$edit,'structure_driver'];
    return $out;
}
function draft_type_allowed($type){
    if(in_array($type,['post','page'],true))return true;
    if(empty(config()['records'])||!isset(types()[$type]))return false;
    $obj=get_post_type_object($type);
    return $obj&&!$obj->_builtin&&$obj->publicly_queryable&&post_type_supports($type,'editor')&&current_user_can($obj->cap->create_posts);
}
function create_type($slug,$data){
    $key='vp_'.$slug;
    if(post_type_exists($key))return false;
    $labels=['name'=>$data['plural'],'singular_name'=>$data['singular']];
    $type=register_post_type($key,[
        'labels'=>$labels,'public'=>true,'show_ui'=>true,'show_in_rest'=>true,'rewrite'=>['slug'=>$slug,'with_front'=>false],
        'hierarchical'=>$data['hierarchical'],'has_archive'=>$data['archive'],'taxonomies'=>['category','post_tag'],
        'supports'=>['title','editor','thumbnail','revisions','excerpt','custom-fields','page-attributes'],
    ]);
    return !is_wp_error($type);
}
add_action('init',static function(){
    foreach(opt('content_types') as $slug=>$def)create_type($slug,$def);
},25);
function homepage_settings(){
    return ['show_on_front'=>get_option('show_on_front'),'page_on_front'=>(int)get_option('page_on_front'),'page_for_posts'=>(int)get_option('page_for_posts')];
}
function structure_driver($name,$phase,$args){
    if($name==='type_schema'){
        $type=str($args,'type',20);ensure(isset(types()[$type]),'Use a type listed by content_types.');
        $object=get_post_type_object($type);
        return ['name'=>$object->label,'type'=>$type,'features'=>array_keys(get_all_post_type_supports($type)),'taxonomy'=>get_object_taxonomies($type),'drafts'=>draft_type_allowed($type)];
    }
    if($name==='front_page')return homepage_settings();
    if($name==='set_front_page'){
        allow('manage_options');$old=homepage_settings();$id=$args['id']??0;
        $new=$args['_restore']??['show_on_front'=>$id?'page':'posts','page_on_front'=>$id,'page_for_posts'=>isset($args['blog'])?(int)$args['blog']:0];
        if(isset($args['blog']))ensure($id&&ctype_digit($args['blog'])&&$new['page_for_posts']>0&&$id!==$new['page_for_posts'],'Select two distinct published pages.');
        $pages=[];
        foreach([$new['page_on_front'],$new['page_for_posts']] as $target){
            if(!$target)continue;$p=content_post($target);
            ensure($p->post_status==='publish'&&$p->post_type==='page','Use a published page.');
            $pages[]=['title'=>$p->post_title,'url'=>get_permalink($p),'state'=>digest(draft_state($p))];
        }
        if($phase==='plan'){
            ensure($old!==$new,'The homepage is already set.');
            return work_plan('Change the public homepage',$old,$new+['pages'=>$pages]);
        }
        foreach($new as $key=>$value)update_option($key,$value);
        if(homepage_settings()!==$new){
            foreach($old as $key=>$value)update_option($key,$value);
            throw new \RuntimeException('WordPress did not confirm the homepage. Check Reading settings.');
        }
        return work_done('Saved Reading settings.',[$name,['_restore'=>$old]]);
    }
    if(in_array($name,['trash_custom','restore_custom'],true)){
        $id=num($args);$p=get_post($id);
        ensure($p&&!$p->post_password&&draft_type_allowed($p->post_type)&&!in_array($p->post_type,['post','page'],true)&&EMPTY_TRASH_DAYS>0,'Select a supported custom post with Trash enabled.');
        allow('delete_post',$id);allow('edit_post',$id);
        if(!function_exists('wp_check_post_lock'))require_once ABSPATH.'wp-admin/includes/post.php';
        ensure(!wp_check_post_lock($id),'An editor has this post open.');
        $trash=$name==='trash_custom';$status=$trash?'trash':'draft';
        ensure($trash?in_array($p->post_status,['draft','publish','pending'],true):$p->post_status==='trash','The post status has changed.');
        if($phase==='plan')return work_plan('Move #'.$id.' to '.$status,draft_state($p),['status'=>$status],!$trash||$p->post_status==='draft');
        if($trash)ensure(wp_trash_post($id),'Trash failed.');
        else{
            $make_draft=static fn()=>'draft';add_filter('wp_untrash_post_status',$make_draft,PHP_INT_MAX);
            try{ensure(wp_untrash_post($id),'Restore failed.');}finally{remove_filter('wp_untrash_post_status',$make_draft,PHP_INT_MAX);}
        }
        ensure(get_post_status($id)===$status,'Check the post status.');
        $undo=$trash&&$p->post_status!=='draft'?null:[$trash?'restore_custom':'trash_custom',compact('id')];
        return work_done('Post #'.$id.' is now '.$status,$undo,$id);
    }
    allow('manage_options');$items=opt('content_types');
    if($name==='registered_types')return $items;
    $slug=clean_slug($args);$key='vp_'.$slug;
    ensure(preg_match('/^[a-z][a-z0-9-]{1,16}$/D',$slug),'Choose a lowercase type slug of 2 to 17 characters.');
    if($name==='register_type'){
        ensure(!isset($items[$slug])&&!post_type_exists($key)&&!get_page_by_path($slug)&&count($items)<24,'This slug is in use or the type limit is reached.');
        foreach(get_post_types([], 'objects') as $obj)ensure(($obj->rewrite['slug']??null)!==$slug,'A registered content type uses this URL prefix.');
        $data=data_object($args['data']);request_keys($data,'singular plural archive hierarchical');
        foreach(['singular','plural'] as $k){$data[$k]=sanitize_text_field(str($data,$k,60));ensure($data[$k]!=='','Enter a label.');}
        foreach(['archive','hierarchical'] as $k){$data[$k]??=false;ensure(is_bool($data[$k]),'Use boolean flags.');}
        if($phase==='plan')return work_plan('Register public type '.$key,null,['type'=>$key,'slug'=>$slug,'options'=>$data]);
        ensure(create_type($slug,$data),'Type registration failed.');$items[$slug]=$data;
        $undo=['remove_type',compact('slug')];
    }else{
        global $wpdb;
        ensure(isset($items[$slug])&&post_type_exists($key),'Choose a VibePort type.');
        ensure(!(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s",$key)),'This type contains content. Keep its definition.');
        if($phase==='plan')return work_plan('Remove empty type '.$key,$items[$slug],['remove'=>$key]);
        $undo=['register_type',compact('slug')+['data'=>json($items[$slug])]];
        checked(unregister_post_type($key));unset($items[$slug]);
    }
    ensure(put('content_types',$items),'Failed to store type definitions.');
    flush_rewrite_rules(false);
    return work_done('Updated type registry for '.$key,$undo);
}
