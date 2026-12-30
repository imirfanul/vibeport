<?php
namespace VibePort;
defined('ABSPATH') || exit;
function public_taxonomies(){
    $out=array_values(get_taxonomies(['public'=>true]));
    if(!config()['woo']||!function_exists('wc_get_product'))$out=array_values(array_filter($out,static fn($key)=>!str_starts_with($key,'product_')&&!str_starts_with($key,'pa_')));
    return $out;
}
function term_ids_for_post($id,$key){
    $p=content_post($id);
    ensure(in_array($key,['category','post_tag'],true)&&is_object_in_taxonomy($p->post_type,$key),'Use a post with category or post_tag support.');
    allow(get_taxonomy($key)->cap->assign_terms);
    $ids=array_map('intval',checked(wp_get_object_terms($id,$key,['fields'=>'ids'])));
    sort($ids,SORT_NUMERIC);return ['terms'=>$ids];
}
function split_ids($input){
    $s=str_replace(' ','',$input);
    ensure(preg_match('/^[1-9][0-9]{0,8}(,[1-9][0-9]{0,8}){0,29}$/D',$s),'Use up to 30 comma-separated IDs.');
    $ids=array_values(array_unique(array_map('intval',explode(',',$s))));sort($ids,SORT_NUMERIC);
    return $ids;
}
function editor_tools(){
    return [
        'content_summary'=>['Content','Count accessible content by post type and status.',''],
        'post_terms'=>['Content','Read current category and tag IDs for a post.','id'],
        'media_audit'=>['Media','Find images with missing alt text in one Media Library batch. Decorative images may intentionally have empty alt text.','page? search?'],
        'inspect_links'=>['Checks','Check saved internal page links against WordPress records without sending HTTP requests. Unresolved links require manual checking.','id'],
        'form_inventory'=>['Site','List published form titles and identifiers for supported form plugins. Excludes form entries and field data.',''],
        'upcoming_updates'=>['Site','Inspect available plugin and theme versions in the last WordPress update check.',''],
        'copy_draft'=>['Content','Propose a separate draft from the title, excerpt and static markup of an existing post or page. No custom fields are copied.','id title?'],
        'publish_draft'=>['Content','Request explicit approval to publish an existing unpublished post or page. Requires draft access. Undo returns the post to draft status only.','id'],
        'set_post_terms'=>['Content','Propose the complete category or post_tag assignment. Give all desired term IDs as a comma-separated string.','id taxonomy ids'],
        'edit_media'=>['Media','Propose a new title and/or caption for an existing image without changing the binary file.','id title? caption?']
    ];
}
function editor_read($name,$a){
    $id=$a['id']??0;$result=[];
    switch($name){
        case 'content_summary':
            foreach(types() as $type=>$label){
                $counts=(array)wp_count_posts($type,'readable');
                $result[$type]=array_intersect_key($counts,array_flip(config()['private']?['publish','draft','future','private','pending']:['publish']));
            }return $result;
        case 'post_terms':
            $p=content_post($id);
            foreach(['category','post_tag'] as $tax)if(is_object_in_taxonomy($p->post_type,$tax))$result[$tax]=term_ids_for_post($id,$tax)['terms'];
            return $result;
        case 'media_audit':
            $images=media($a);
            return ['examined'=>count($images),'empty_alt'=>array_values(array_filter($images,static fn($img)=>trim((string)$img['alt'])===''))];
        case 'inspect_links':
            $urls=array_unique(checks(content_post($id))['links']);$base=origin_of(home_url('/'));
            foreach(array_slice($urls,0,36) as $href){
                if(str_starts_with($href,'/')&&!str_starts_with($href,'//'))$href=$base.$href;
                $row=['url'=>$href,'status'=>'not_checked'];
                if(origin_of($href)===$base){
                    $to=url_to_postid($href);
                    if($to>0&&get_post_status($to)==='publish')$row=['url'=>$href,'status'=>'published','id'=>$to];
                    else $row['status']='verify_manually';
                }
                $result[]=$row;
            }return $result;
        case 'form_inventory':
            foreach(['wpforms'=>'WPForms','wpcf7_contact_form'=>'Contact Form 7','forminator_forms'=>'Forminator','everest_form'=>'Everest Forms'] as $type=>$plugin){
                if(!post_type_exists($type))continue;
                foreach(get_posts(['post_type'=>$type,'post_status'=>'publish','posts_per_page'=>50]) as $form)
                    if(current_user_can('edit_post',$form->ID))$result[]=['plugin'=>$plugin,'id'=>$form->ID,'title'=>$form->post_title];
            }return $result;
        case 'upcoming_updates':
            foreach(['plugins','themes'] as $type)foreach((array)(get_site_transient('update_'.$type)->response??[]) as $key=>$update){
                $u=(array)$update;$result[]=['kind'=>$type,'item'=>$key,'version'=>$u['new_version']??'','requires_php'=>$u['requires_php']??null];
            }
            return $result;
    }
    throw new \RuntimeException('Unavailable tool.');
}
function publication_state($id){
    ensure(config()['private'],'Enable access to unpublished content to review publication.');
    $p=content_post($id);
    ensure(draft_type_allowed($p->post_type)&&in_array($p->post_status,['draft','publish'],true),'Choose a supported draft.');
    allow(get_post_type_object($p->post_type)->cap->publish_posts);
    return ['status'=>$p->post_status,'title'=>$p->post_title,'content'=>$p->post_content,'excerpt'=>$p->post_excerpt,'layout'=>digest([get_post_meta($id,'_elementor_data',true),get_post_meta($id,'_bricks_page_content_2',true),get_post_meta($id,'_fl_builder_data',true),$p->post_content_filtered])];
}
function restore_json_shape($value,$pattern){
    if(!is_array($value))return $value;
    $old=(array)$pattern;
    foreach($value as $key=>$item)$value[$key]=restore_json_shape($item,$old[$key]??null);
    return is_object($pattern)?(object)$value:$value;
}
