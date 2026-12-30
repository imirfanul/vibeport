<?php
namespace VibePort;
defined('ABSPATH') || exit;

// Review entries are private non-autoloaded options. Never expose raw snapshots to an MCP client.
function change_list(){
    global $wpdb;
    $keys=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 120", $wpdb->esc_like('vbp1_job_').'%'));
    $out=[];
    foreach($keys as $key){
        $j=get_option($key); if(!is_array($j))continue;
        unset($j['before'],$j['after'],$j['saved'],$j['args'],$j['inverse']); $out[$j['id']]=$j;
    }return $out;
}
function read_change($id){
    ensure(is_string($id)&&preg_match('/^[a-f0-9]{20}$/D',$id),'Bad change reference.');
    $j=opt('job_'.$id);ensure(!empty($j),'Change no longer available.');return $j;
}
function public_job($j){
    return array_intersect_key($j,array_flip(['id','kind','target','label','updated','state','new_id','created','source','ref']));
}
function guard_css($s){
    ensure(strlen($s)<=48000&&!preg_match('~[<\\\\]|@import|url\s*\(|expression\s*\(|behavior\s*:|javascript:|/\\*|image-set\s*\(~i',$s),'Use plain CSS without imports, URLs, escapes, comments or HTML.');
    ensure(substr_count($s,'{')===substr_count($s,'}'),'Close every CSS rule.');return trim($s);
}
function markup($value){
    ensure(!preg_match('/<\?|<\s*\/?\s*(script|iframe|object|embed|form|style|svg|base|meta)\b|\[[a-zA-Z_][\w-]*(?:\s|\]|\/)|\son\w+\s*=/i',$value),'Executable markup, embedded forms and shortcodes are excluded.');
    $safe=wp_kses_post($value);
    ensure(!preg_match('/"bindings"\s*:|\bdata-wp-(?:interactive|on|bind|context)\b/i',$safe),'Block bindings and interactive directives require manual editing.');
    if(has_blocks($safe)){
        foreach(blocks_flat(parse_blocks($safe)) as $item){
            ensure(in_array($item['type'],array_map(static fn($b)=>'core/'.$b,explode(' ','paragraph heading group buttons button image columns column spacer separator list list-item quote pullquote preformatted code table gallery cover media-text details verse navigation-link navigation-submenu social-links social-link row stack')),true),'Only supported static core blocks are allowed.');
        }
    }
    return $safe;
}
function replace_once($text,$old,$new){
    ensure($old!==''&&substr_count($text,$old)===1,'The original text must occur exactly once. Include more surrounding text.');
    return str_replace($old,$new,$text);
}
function patch_block(&$blocks,$path,$replacement){
    $index=(int)array_shift($path);ensure(isset($blocks[$index]['blockName']),'Block path changed or is invalid.');
    if(count($path))patch_block($blocks[$index]['innerBlocks'],$path,$replacement);
    else{
        $parsed=array_values(array_filter(parse_blocks($replacement),static fn($b)=>!empty($b['blockName'])||trim($b['innerHTML'])!==''));
        ensure(count($parsed)===1&&$parsed[0]['blockName'],'Supply one serialized core block.');
        $blocks[$index]=$parsed[0];
    }
}
// A draft can change outside VibePort through the editor, post metadata or a term assignment.
function draft_state($p){
    global $wpdb;
    $meta=$wpdb->get_results($wpdb->prepare("SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key NOT IN ('_edit_lock','_edit_last','_elementor_css','_elementor_element_cache') ORDER BY meta_id",$p->ID),ARRAY_A);
    $terms=$wpdb->get_col($wpdb->prepare("SELECT term_taxonomy_id FROM {$wpdb->term_relationships} WHERE object_id = %d ORDER BY term_taxonomy_id",$p->ID));
    return ['post'=>$p->to_array(),'meta'=>digest($meta),'terms'=>$terms];
}
function review_target($j){
    $id=$j['target'];$sub=$j['key'];
    switch($j['kind']){
        case 'new':ensure(draft_type_allowed($sub),'This content type is disabled.');allow(get_post_type_object($sub)->cap->create_posts);return null;
        case 'content': $doc=content_post($id,true);return post_data($doc)+['status'=>$doc->post_status,'editor'=>builder($id)];
        case 'builder':
            $doc=content_post($id,true);[$k,$data,$is_string]=builder_source($id);ensure($doc->post_status===$j['builder_status']&&$j['encoded']===$is_string&&$k===$sub,'Page builder changed.');
            return $data;
        case 'meta':
            if(get_post_type($id)==='attachment')check_image($id);else content_post($id,true);
            ensure(meta_allowed($id,$sub),'This field is not enabled.');
            $many=get_post_meta($id,$sub,false);
            ensure(count($many)<=1&&(!count($many)||is_string($many[0])),'Only simple scalar fields can be edited.');
            return ['value'=>$many[0]??null];
        case 'publication':return publication_state($id);
        case 'assignment':return term_ids_for_post($id,$sub);
        case 'image_info':
            check_image($id);$p=get_post($id);
            return ['title'=>$p->post_title,'caption'=>$p->post_excerpt];
        case 'product': return product_state(product($id));
        case 'css': allow('edit_theme_options');return ['css'=>style_text()];
        case 'option':
            ensure(in_array($sub,['blogname','blogdescription','posts_per_page'],true));
            return ['value'=>(string)get_option($sub)];
        case 'term':
            $t=checked(get_term($id,$sub));ensure($t&&in_array($sub,public_taxonomies(),true)&&in_array($sub,['category','post_tag','product_cat','product_tag'],true));allow('edit_term',$id);
            return ['name'=>$t->name,'description'=>$t->description];
        case 'menu':
            allow('edit_theme_options');$p=get_post($id);
            ensure($p&&$p->post_type==='nav_menu_item'&&$p->post_status==='publish','Invalid menu item.');
            return ['label'=>$p->post_title,'description'=>$p->post_content];
        case 'comment':
            allow('moderate_comments');allow('edit_comment',$id);$comment=get_comment($id);
            ensure($comment&&in_array($comment->comment_approved,['0','1'],true),'Only existing approved or pending comments are supported.');
            return ['moderation'=>$comment->comment_approved==='1'?'approve':'hold'];
        case 'attachment':
            allow('upload_files');check_image($sub);content_post($id,true);
            return ['featured_image'=>(int)get_post_thumbnail_id($id)];
        case 'snippet':return null;
        default:throw new \RuntimeException('Unknown target.');
    }
}
function stage($name,$a,$source){
    require_admin();ensure(!config()['paused'],'Assistant access is paused.');
    limit('changes'.uid(),15);
    $jobs=change_list();ensure(count($jobs)<100,'Clear old reviews before proposing more edits.');
    $id=bin2hex(random_bytes(10));
    $j=['id'=>$id,'state'=>'pending','kind'=>'','target'=>0,'key'=>'','user'=>uid(),'created'=>time(),'updated'=>time(),'source'=>sanitize_text_field($source),'label'=>'','reason'=>sanitize_textarea_field(str($a,'reason',500,false))];
    if(!in_array($name,['block_theme','shortcode_plugin','new_draft','site_css','site_setting','code_review'],true))$j['target']=num($a);
    $p=$j['target'];
    switch($name){
        case 'copy_draft':
            $original=content_post($p);
            ensure(draft_type_allowed($original->post_type)&&in_array(builder($p),['gutenberg','classic'],true),'Only static pages and posts can be copied.');
            $j['kind']='new';$j['key']=$original->post_type;$j['label']='Copy #'.$p.' as a draft';$before=null;
            $after=post_data($original);$after['content']=markup($after['content']);
            $after['title']=sanitize_text_field(str($a,'title',250,false)?:$original->post_title.' (copy)');
            $after['excerpt']=sanitize_textarea_field($after['excerpt']);
            ensure(trim($after['content'])!==''&&$after['title']!=='','Copy needs a title and content.');break;
        case 'publish_draft':
            $j['kind']='publication';$before=$after=review_target($j);
            ensure($before['status']==='draft','Choose a draft.');$after['status']='publish';
            $j['label']='Publish draft #'.$p.' publicly';break;
        case 'edit_media':
            $j['kind']='image_info';$before=$after=review_target($j);$j['label']='Update image #'.$p;
            if(isset($a['title']))$after['title']=sanitize_text_field(str($a,'title',250));
            if(isset($a['caption']))$after['caption']=sanitize_textarea_field(str($a,'caption',1500,false));break;
        case 'set_post_terms':
            $j['kind']='assignment';$j['key']=str($a,'taxonomy',32);$j['label']='Assign '.$j['key'].' to #'.$p;
            $before=review_target($j);$after=['terms'=>split_ids(str($a,'ids',350))];
            foreach($after['terms'] as $term)ensure(term_exists($term,$j['key']),'Unknown term ID.');break;
        case 'block_theme':case 'shortcode_plugin':
            $j['kind']='package';$j['key']=$name;$before=null;$after=package_files($name,$a);
            $j['label']=($name==='block_theme'?'Block theme':'Shortcode plugin').' · '.$after['name'];break;
        case 'new_draft':
            $j['kind']='new';$j['key']=str($a,'type',20,false)?:'page';
            ensure(draft_type_allowed($j['key']),'Use post, page or an editable public type from type_schema.');allow(get_post_type_object($j['key'])->cap->create_posts);
            $j['label']='Create '.$j['key'].' draft';$before=null;
            $after=['title'=>sanitize_text_field(str($a,'title',250)),'content'=>markup(str($a,'content',110000)),'excerpt'=>sanitize_textarea_field(str($a,'excerpt',1000,false))];
            ensure($after['title']&&trim($after['content'])!=='','A title and content are required.');break;
        case 'edit_content':case 'replace_text':case 'edit_block':case 'restore_revision':
            $j['kind']='content';$j['label']='Edit content #'.$p;$before=$after=review_target($j);
            $layout=builder($p);
            if($name==='edit_content'){
                if(array_key_exists('title',$a))$after['title']=sanitize_text_field(str($a,'title',250));
                if(array_key_exists('excerpt',$a))$after['excerpt']=sanitize_textarea_field(str($a,'excerpt',1500,false));
                if(array_key_exists('content',$a))$after['content']=markup(str($a,'content',110000));
            }elseif($name==='edit_block'){
                $path=str($a,'path',60);ensure(preg_match('/^\d+(?:\.\d+)*$/D',$path),'Supply a path from block_outline.');
                $blocks=parse_blocks($before['content']);patch_block($blocks,explode('.',$path),markup(str($a,'content',50000)));
                $after['content']=serialize_blocks($blocks);
            }elseif($name==='restore_revision'){
                $r=wp_get_post_revision(num($a,'revision'));ensure($r&&(int)$r->post_parent===$p,'Revision does not belong to this item.');
                $after=post_data($r)+$before;$j['label']='Restore a revision of #'.$p;
            }else{
                ensure(!preg_match('/<\s*(script|style|textarea|pre|code)\b/i',$before['content']),'Use the editor for content containing code, scripts or styles.');
                $find=str($a,'find',3000);$new=str($a,'replace',4000,false);
                ensure(!preg_match('/[<>\[\]{}"\\\\]/',$find.$new),'Use a unique visible text fragment, without tags or markup.');
                $h=$before['content'];$pos=strpos($h,$find);ensure($pos!==false,'Text not found.');
                $lead=substr($h,0,$pos);ensure(substr_count($lead,'<')===substr_count($lead,'>'),'Select visible text outside tags.');
                $after['content']=replace_once($h,$find,esc_html($new));
                ensure(substr_count($lead,'[')===substr_count($lead,']'),'Select visible text outside shortcodes.');
            }
            if($before['content']!==$after['content'])ensure(in_array($layout,['classic','gutenberg'],true),'This page uses '.$layout.'. Use its structured editing tools instead.');
            break;
        case 'edit_builder':
            $j['kind']='builder';$j['builder_status']=content_post($p)->post_status;[$j['key'],$before,$j['encoded']]=builder_source($p);
            $after=$before;$list=[];$hits=0;
            $patch=['node'=>str($a,'node',100),'field'=>str($a,'field',80),'value'=>str($a,'value',5000,false)];
            nodes($after,$list,$patch,$hits);ensure($hits===1,'Node or field not available. Use builder_outline to select an existing field.');
            $j['label']='Edit '.builder($p).' #'.$p.' · '.$patch['node'].' / '.$patch['field'];break;
        case 'edit_field':
            $j['kind']='meta';$j['key']=str($a,'key',100);
            $j['label']='Edit '.$j['key'].' on #'.$p;
            $before=review_target($j);
            $v=str($a,'value',8000,false);
            ensure(!is_serialized($v)&&!str_contains($v,'[')&&!str_contains($v,'{{'),'Use a plain text field value.');
            $v=sanitize_textarea_field($v);
            if(meta_allowed($p,$j['key'])==='acf'){
                $f=get_field_object($j['key'],$p,false,false);
                ensure(metadata_exists('post',$p,$j['key']),'Initialize this ACF field in WordPress first.');
                if($f['type']==='url')ensure(wp_http_validate_url($v),'Enter a valid URL.');
                if($f['type']==='number')ensure(is_numeric($v),'Enter a number.');
                if($f['type']==='email')ensure(is_email($v),'Enter a valid email.');
            }
            $after=['value'=>$v];break;
        case 'edit_product':
            $j['kind']='product';$j['label']='Update product #'.$p;$before=$after=review_target($j);$prod=product($p);
            ensure($prod->is_type('simple'),'Price and stock changes require a simple product.');
            foreach(['name','description','short_description','regular_price','sale_price','stock_status','stock_quantity'] as $k){
                if(!array_key_exists($k,$a))continue;
                if($k==='stock_quantity'){
                    ensure($prod->managing_stock(),'Enable stock management first.');$after[$k]=num($a,$k,0,9999999);continue;
                }
                $v=str($a,$k,20000,$k!=='sale_price');
                if($k==='stock_status')ensure(!$prod->managing_stock()&&in_array($v,['instock','outofstock','onbackorder'],true),'Set quantity for managed stock or use a valid status.');
                if(str_contains($k,'price')){ensure(($k==='sale_price'&&$v==='')||preg_match('/^\d{1,9}(\.\d{1,4})?$/D',$v),'Supply a decimal price.');ensure(!$prod->get_date_on_sale_from()&&!$prod->get_date_on_sale_to(),'Edit scheduled prices in WooCommerce.');}
                $after[$k]=str_contains($k,'description')?markup($v):sanitize_text_field($v);
            }
            ensure($after['sale_price']===''||floatval($after['sale_price'])<floatval($after['regular_price']),'Sale price must be below the regular price.');break;
        case 'site_css':
            $j['kind']='css';$j['label']='Change site-wide CSS';$before=review_target($j);$after=['css'=>guard_css(str($a,'css',48000,false))];break;
        case 'site_setting':
            $j['kind']='option';$j['key']=str($a,'key',60);$j['label']='Change '.$j['key'];$before=review_target($j);
            $v=sanitize_text_field(str($a,'value',240));if($j['key']==='posts_per_page')ensure(ctype_digit($v)&&(int)$v>=1&&(int)$v<=100,'Use 1 to 100 posts.');
            $after=['value'=>$v];break;
        case 'edit_term':
            $j['kind']='term';$j['key']=str($a,'taxonomy',40);$j['label']='Edit '.$j['key'].' #'.$p;$before=$after=review_target($j);
            if(isset($a['name']))$after['name']=sanitize_text_field(str($a,'name',150));
            if(isset($a['description']))$after['description']=sanitize_textarea_field(str($a,'description',3000,false));break;
        case 'edit_menu_item':
            $j['kind']='menu';$j['label']='Edit menu item #'.$p;$before=$after=review_target($j);
            $after['label']=sanitize_text_field(str($a,'label',160));if(isset($a['description']))$after['description']=sanitize_textarea_field(str($a,'description',600,false));break;
        case 'moderate_comment':
            $j['kind']='comment';$j['label']='Moderate comment #'.$p;$before=review_target($j);
            ensure(in_array($a['moderation']??'',['approve','hold'],true),'Choose approve or hold.');$after=['moderation'=>$a['moderation']];break;
        case 'featured_image':
            $j['kind']='attachment';$j['key']=num($a,'image');$j['label']='Set featured image on #'.$p;$before=review_target($j);$after=['featured_image'=>$j['key']];break;
        case 'code_review':
            $j['kind']='snippet';$j['label']='Code review · '.sanitize_text_field(str($a,'title',120));$before=null;
            $after=['language'=>sanitize_key(str($a,'language',25)),'code'=>str($a,'code',60000)];break;
        default:throw new \RuntimeException('Unsupported change.');
    }
    ensure(digest($before)!==digest($after),'This proposal would make no change.');
    ensure(strlen(json($before))+strlen(json($after))<=1450000,'Changeset too large. Use a smaller document.');
    $j['before']=$before;$j['after']=$after;
    ensure(add_option('vbp1_job_'.$id,$j,'',false),'Could not save the review.');
    log_action('Proposed',$j['label']);
    return public_job($j)+['review'=>admin_url_vp('reviews',['job'=>$id]),'message'=>'Waiting for administrator review. No site changes have been applied.'];
}

function set_value($j,$v){
    $p=$j['target'];$k=$j['key'];
    switch($j['kind']){
        case 'content':
            $r=checked(wp_update_post(wp_slash(['ID'=>$p,'post_content'=>$v['content'],'post_title'=>$v['title'],'post_excerpt'=>$v['excerpt']]),true));
            ensure($r,'Cannot update content.');break;
        case 'builder':
            if($k==='_elementor_data'&&defined('ELEMENTOR_VERSION')&&class_exists('\\Elementor\\Plugin')){
                write_elementor($p,$v);break;
            }
            $data=$v;
            if($j['encoded']){
                $pattern=json_decode(get_post_meta($p,$k,true));
                ensure($pattern!==null,'Stored builder data changed format.');
                $data=json(restore_json_shape($v,$pattern));
            }
            ensure(update_post_meta($p,$k,wp_slash($data)),'Builder update failed.');
            if($k==='_elementor_data'){
                delete_post_meta($p,'_elementor_css');delete_post_meta($p,'_elementor_page_assets');
                if(class_exists('\Elementor\Core\Files\CSS\Post')){
                    try{\Elementor\Core\Files\CSS\Post::create($p)->update();}catch(\Throwable $ignore){log_action('Regenerate Elementor CSS manually','#'.$p);}
                }
            }
            clean_post_cache($p);break;
        case 'meta':
            if($v['value']===null)delete_post_meta($p,$k);
            elseif(meta_allowed($p,$k)==='acf')update_field($k,$v['value'],$p);
            else update_post_meta($p,$k,wp_slash($v['value']));break;
        case 'publication':
            if($v['status']==='publish')checked(wp_update_post(['ID'=>$p,'post_status'=>'publish','post_date'=>current_time('mysql'),'post_date_gmt'=>current_time('mysql',true),'edit_date'=>true],true));
            else checked(wp_update_post(['ID'=>$p,'post_status'=>'draft'],true));
            break;
        case 'assignment':
            foreach($v['terms'] as $term)ensure(term_exists($term,$k),'A term no longer exists.');
            checked(wp_set_object_terms($p,$v['terms'],$k,false));break;
        case 'image_info':
            checked(wp_update_post(wp_slash(['ID'=>$p,'post_title'=>$v['title'],'post_excerpt'=>$v['caption']]),true));break;
        case 'product':
            $prod=product($p);$live=product_state($prod);
            foreach($v as $prop=>$value){
                if($value===$live[$prop]||($prop==='stock_status'&&$prod->managing_stock()))continue;
                $prod->{'set_'.$prop}($value);
            }ensure($prod->save(),'Product save failed.');break;
        case 'css':put('styles',guard_css($v['css']));break;
        case 'option':update_option($k,$v['value']);break;
        case 'term':checked(wp_update_term($p,$k,wp_slash($v)));break;
        case 'menu':checked(wp_update_post(wp_slash(['ID'=>$p,'post_title'=>$v['label'],'post_content'=>$v['description']]),true));break;
        case 'comment':ensure(checked(wp_set_comment_status($p,$v['moderation'],true)),'Comment status was not saved.');break;
        case 'attachment':
            if($v['featured_image']){check_image($v['featured_image']);set_post_thumbnail($p,$v['featured_image']);}
            else delete_post_thumbnail($p);
            break;
    }
}
function admin_decide($id,$action){
    require_admin();$j=read_change($id);
    ensure(in_array($action,['apply','discard','rollback','remove','archive'],true),'Invalid action.');
    $name='vbp1_lock_'.digest([$j['kind'],$j['target'],$j['key']]);
    $lock=get_option($name);if($lock&&time()-(int)$lock>180)delete_option($name);
    ensure(add_option($name,time(),'',false),'An update is already running. Try again shortly.');
    try{
        $j=read_change($id);
        if($action==='remove'){
            ensure(($j['state']==='applied'&&$j['kind']==='operation'&&empty($j['inverse']))||in_array($j['state'],['discarded','rolled_back','archived'],true),'Only closed reviews can be cleared.');rm('job_'.$id);return;
        }
        $undo=$action==='rollback';
        ensure($j['state']===($undo?'applied':'pending'),'This review has already changed. Reload the page.');
        if($action==='discard')$j['state']='discarded';
        elseif($action==='archive' && in_array($j['kind'],['snippet','package'],true))$j['state']='archived';
        else{
            ensure(in_array($action,['apply','rollback'],true)&&!in_array($j['kind'],['snippet','package'],true),'Code notes cannot run on this site.');
            ensure(!config()['paused']||$undo,'Access is paused.');
            if($j['kind']==='operation'){operation_decide($j,$undo);return;}
            $current=review_target($j);
            if($undo&&$j['kind']==='new'){
                $p=get_post($j['new_id']);allow('delete_post',$j['new_id']);
                ensure($p&&$p->post_status==='draft'&&$p->post_type===$j['key']&&EMPTY_TRASH_DAYS>0,'Only an unchanged draft can move to Trash.');$current=draft_state($p);
            }
            $expected=$undo?$j['saved']:digest($j['before']);
            ensure(hash_equals($expected,digest($current)),'Conflict. The original has changed. Refresh the source and create a new proposal.');
            if(in_array($j['kind'],['content','publication','builder'],true))ensure(!wp_check_post_lock($j['target']),'Another editor has this document open.');
            if($j['kind']==='new'&&$undo)ensure(!wp_check_post_lock($j['new_id']),'Another editor has this draft open.');
            $j['state']='writing';$j['updated']=time();
            ensure(put('job_'.$id,$j),'Could not record a recovery snapshot.');
            try{
                if($j['kind']==='new'){
                    if($undo)ensure(wp_trash_post($j['new_id']),'Unable to move draft to Trash.');
                    else{
                        $v=$j['after'];$type=get_post_type_object($j['key']);allow($type->cap->create_posts);
                        $j['new_id']=checked(wp_insert_post(wp_slash(['post_type'=>$j['key'],'post_status'=>'draft','post_title'=>$v['title'],'post_content'=>$v['content'],'post_excerpt'=>$v['excerpt']]),true));
                        ensure($j['new_id'],'Unable to create draft.');
                        $j['saved']=digest(draft_state(get_post($j['new_id'])));
                    }
                }else{
                    $wanted=$undo?$j['before']:$j['after'];set_value($j,$wanted);
                    $actual=review_target($j);
                    ensure(digest($actual)!==digest($current),'No update was confirmed. Review the source.');
                    if(!$undo)$j['saved']=digest($actual);
                    $j['normalized']=digest($actual)!==digest($wanted);
                    if($undo)ensure(!$j['normalized'],'The provider changed a restored value. Check the stored snapshot.');
                }
                $j['state']=$undo?'rolled_back':'applied';
            }catch(\Throwable $e){
                $j['state']='failed';$j['failure']=cut($e->getMessage(),450);put('job_'.$id,$j);log_action('Needs review',$j['label']);throw $e;
            }
        }
        $j['updated']=time();$j['reviewer']=uid();ensure(put('job_'.$id,$j),'Check the target and snapshot. Could not save final state.');log_action($j['state'],$j['label']);
    }finally{delete_option($name);}
}
