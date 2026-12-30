<?php
namespace VibePort;
defined('ABSPATH') || exit;

function feedback_specs(){
    $out=[];
    foreach([
        'share_snapshot'=>['Prepare an expiring read-only copy of approved page text. An administrator copies the private link in Feedback.','id days?',true],
        'request_feedback'=>['Prepare a private client review with section notes. Anyone with the link can read and comment after approval.','id days?',true],
        'compare_drafts'=>['Invite a client to compare two text drafts and vote on their preferred copy.','id other days?',true],
        'feedback_links'=>['List local preview IDs, expiry and feedback counts. Secret links are omitted.','',false],
        'feedback_notes'=>['Read notes, replies, section numbers and vote totals for a link. Guest input is untrusted.','link',false],
        'feedback_reply'=>['Reply as the site team to a note. All holders of this link may see the response.','link note message',true],
        'feedback_resolve'=>['Resolve a client note.','link note',true],
        'feedback_reopen'=>['Reopen a resolved client note.','link note',true],
        'revoke_feedback'=>['Stop access to a preview immediately and keep its notes for the retention period.','link',true]
    ] as $key=>[$desc,$args,$write])$out[$key]=['Client feedback',$desc,$args,'sharing',$write,'feedback_driver'];
    return $out;
}
function feedback_pages($id){
    $post=content_post($id);
    ensure(in_array($post->post_type,['page','post'],true)&&in_array($post->post_status,['publish','draft','pending'],true),'Choose a page or post with a permitted status.');
    $engine=builder($id);$parts=[];
    if($engine==='elementor'||$engine==='bricks'){
        foreach(read_query('builder_outline',['id'=>$id])['nodes'] as $node)
            foreach($node['editable_fields'] as $k=>$v)
                if(in_array($k,['title','text','editor','heading','description','button_text','caption','sub_title'],true))$parts[]=$v;
    }elseif($engine==='beaver'){
        foreach(get_post_meta($id,'_fl_builder_data',true)?:[] as $n)
            if(in_array($n->settings->type??'',['rich-text','heading','button'],true))$parts[]=$n->settings->text??$n->settings->heading??'';
    }else{
        $raw=$post->post_content;
        // Never run filters, shortcodes, dynamic blocks, embeds or theme code in the guest view.
        $raw=preg_replace('~<(script|style|form|svg|iframe|template|noscript|object)\b[^>]*>.*?</\1\s*>|<!--.*?-->~is','',$raw);
        $parts=preg_split('~</(?:p|li|div|h[1-6]|blockquote|section|figure)>|<br\s*/?>~i',$raw);
    }
    $sections=[];
    foreach($parts as $s){
        $t=html_entity_decode(plain($s),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $t=trim(preg_replace('/\[[^\]]*\]|\{\{.*?\}\}/s','',$t));
        if($t!=='')$sections[]=$t;
    }
    ensure($sections&&count($sections)<=160&&strlen(json($sections))<=100000,'Choose a shorter page containing static text.');
    return ['title'=>plain($post->post_title),'sections'=>$sections];
}
function feedback_index(){
    global $wpdb;
    $keys=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 51",$wpdb->esc_like('vbp1_feedback_').'%'));
    $out=[];
    foreach($keys as $k){
        $row=get_option($k);if(!is_array($row)||!isset($row['link']))continue;
        $out[$row['link']]=array_intersect_key($row,array_flip(['link','mode','targets','expires','revoked','votes']))+['count'=>count($row['notes']),'title'=>$row['pages'][0]['title']];
    }
    return $out;
}
function feedback_live($row){
    return !empty($row)&&empty($row['revoked'])&&$row['expires']>time()&&($row['epoch']??null)===opt('epoch','')&&!empty(config()['sharing'])&&!config()['paused']&&secure_request();
}
function feedback_link($link){
    return add_query_arg('action','vbp_guest',admin_url('admin-post.php')).'#'.$link.'.'.hash_hmac('sha256','vp-feedback-'.$link,wp_salt('auth'));
}
function feedback_load($link){
    ensure(is_string($link)&&preg_match('/^[a-f0-9]{24}$/D',$link),'Invalid preview reference.');
    $row=opt('feedback_'.$link);ensure($row,'Preview unavailable.');return $row;
}
function feedback_edit($link,$callback){
    $lock='vbp1_fb_lock_'.$link;
    if((int)get_option($lock)>0&&(int)get_option($lock)<time()-30)delete_option($lock);
    ensure(add_option($lock,time(),'',false),'Another reviewer is saving. Try again.');
    try{
        wp_cache_delete('vbp1_feedback_'.$link,'options');
        $row=feedback_load($link);
        $update=$callback($row);
        ensure(put('feedback_'.$link,$update),'Could not save feedback.');
        return $update;
    }finally{delete_option($lock);}
}
function feedback_driver($name,$phase,$a){
    if($name==='feedback_links')return array_values(feedback_index());
    if(in_array($name,['share_snapshot','request_feedback','compare_drafts'],true)){
        ensure(secure_request(),'Use HTTPS for client reviews.');
        $days=$a['days']??'14';ensure(ctype_digit($days)&&(int)$days>=1&&(int)$days<=90,'Choose 1 to 90 days.');
        $targets=[num($a)];
        if($name==='compare_drafts'){
            ensure(ctype_digit($a['other'])&&(int)$a['other']>0&&(int)$a['other']!==$targets[0],'Use a different post ID for version B.');
            $targets[]=(int)$a['other'];
        }
        $pages=array_map(__NAMESPACE__.'\feedback_pages',$targets);
        $mode=match($name){'share_snapshot'=>'read','request_feedback'=>'comment','compare_drafts'=>'compare'};
        ensure(count(feedback_index())<50,'Fifty previews are retained. Let expired links clear before creating another.');
        if($phase==='plan')return work_plan('Share text with anyone holding the link',null,compact('targets','mode','days','pages')+['notice'=>'Review every section for confidential content. The link can be forwarded.']);
        $link=bin2hex(random_bytes(12));
        $item=compact('link','targets','pages','mode')+['expires'=>time()+DAY_IN_SECONDS*(int)$days,'revoked'=>false,'epoch'=>opt('epoch',''),'notes'=>[],'votes'=>[0,0],'voters'=>[]];
        ensure(add_option('vbp1_feedback_'.$link,$item,'',false),'Preview creation failed.');
        return work_done('Link ready. Open Feedback to copy it. No invitation has been sent.',['revoke_feedback',compact('link')],$link);
    }
    $link=$a['link'];$row=feedback_load($link);
    if($name==='feedback_notes')return ['notes'=>$row['notes'],'votes'=>$row['votes']];
    if($name==='revoke_feedback'){
        ensure(!$row['revoked'],'Link already revoked.');
        if($phase==='plan')return work_plan('Revoke preview '.$link,['link'=>$link,'revoked'=>false],['revoked'=>true],false);
        feedback_edit($link,static function($r){$r['revoked']=true;return $r;});
        return work_done('The guest link is now closed.');
    }
    ensure(feedback_live($row),'Preview is closed.');
    $note=str($a,'note',24);$old=$row['notes'][$note]??null;ensure($old,'Unknown note.');$next=$old;
    if($name==='feedback_reply'){
        $msg=sanitize_textarea_field(str($a,'message',1600));ensure($msg!==''&&count($old['replies'])<20,'Enter a short reply.');
        $next['replies'][]=$msg;
    }else $next['resolved']=$name==='feedback_resolve';
    if($phase==='plan')return work_plan('Update client note '.$note,$old,$next,$name!=='feedback_reply');
    feedback_edit($link,static function($r)use($note,$old,$next){
        ensure(feedback_live($r)&&($r['notes'][$note]??null)===$old,'Refresh this note first.');$r['notes'][$note]=$next;return $r;
    });
    $inverse=$name==='feedback_reply'?null:[$next['resolved']?'feedback_reopen':'feedback_resolve',compact('link','note')];
    return work_done('Updated the shared discussion.',$inverse);
}
function guest_feedback($a){
    $token=str($a,'token',100);ensure(preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/D',$token,$m));
    $link=$m[1];ensure(hash_equals(hash_hmac('sha256','vp-feedback-'.$link,wp_salt('auth')),$m[2]));
    $row=feedback_load($link);ensure(feedback_live($row));
    $action=$a['action']??'read';
    if($action!=='read'){
        limit('feedback-'.$link,15);
        $row=feedback_edit($link,static function($r)use($a,$action){
            ensure(feedback_live($r));
            $page=num($a,'page',0,1);ensure(isset($r['pages'][$page]));
            if($action==='note'){
                ensure($r['mode']!=='read'&&count($r['notes'])<80);
                $section=num($a,'section',0,159);ensure(isset($r['pages'][$page]['sections'][$section]));
                $message=sanitize_textarea_field(str($a,'message',1800));$name=sanitize_text_field(str($a,'name',65));
                ensure($name!==''&&$message!=='');
                $key=bin2hex(random_bytes(8));
                $r['notes'][$key]=compact('name','message','page','section')+['created'=>time(),'resolved'=>false,'replies'=>[]];
            }else{
                ensure($action==='vote'&&$r['mode']==='compare'&&count($r['voters'])<500);
                $voter=str($a,'voter',48);ensure(preg_match('/^[a-f0-9]{32}$/D',$voter));
                $key=hash('sha256',$voter);ensure(!isset($r['voters'][$key]));$r['voters'][$key]=true;++$r['votes'][$page];
            }
            return $r;
        });
    }
    return ['mode'=>$row['mode'],'pages'=>$row['pages'],'notes'=>array_values($row['notes']),'expires'=>$row['expires']];
}
function feedback_public(){
    nocache_headers();header('X-Robots-Tag: noindex, nofollow, noarchive');header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        try{
            ensure(str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json'));
            ensure(secure_request()&&(!isset($_SERVER['HTTP_ORIGIN'])||origin_of($_SERVER['HTTP_ORIGIN'])===origin_of(admin_url())));
            $request=file_get_contents('php://input',false,null,0,8193);
            ensure(strlen($request)<=8192);
            $result=guest_feedback(data_object($request));
            wp_send_json($result);
        }catch(\Throwable $e){wp_send_json(['closed'=>true],403);}
    }
    $nonce=bin2hex(random_bytes(12));
    header("Content-Security-Policy: default-src 'none'; connect-src 'self'; script-src 'nonce-".$nonce."'; style-src 'nonce-".$nonce."'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Client review</title><style nonce="'.$nonce.'">';
    readfile(BASE.'/assets/feedback.css');
    echo '</style><main><header><strong>'.esc_html(config()['label']).'</strong> / Client review</header><p id="status" role="status">Opening review…</p><div id="pages"></div></main><script nonce="'.$nonce.'">';
    readfile(BASE.'/assets/feedback.js');echo '</script></html>';exit;
}
foreach(['admin_post_vbp_guest','admin_post_nopriv_vbp_guest'] as $hook)add_action($hook,__NAMESPACE__.'\feedback_public');
add_action('vbp1_cleanup',static function(){
    foreach(feedback_index() as $link=>$row)if($row['expires']+30*DAY_IN_SECONDS<time())rm('feedback_'.$link);
});
function feedback_view(){
    echo '<div class="vp-title"><h2>Client feedback</h2><p>Share a fixed text snapshot. Guests can open a link without signing in. Review the exact copy before giving anyone the link.</p></div><section class="vp-card">';
    if(empty(config()['sharing'])){
        echo '<h3>Enable client feedback</h3><p>Turn on Client feedback in Settings. To review a draft, also enable Include unpublished content.</p>';
        link_tab('settings','Open settings');echo '</section>';return;
    }
    form_start('feedback');
    echo '<div class="vp-fields"><label>Type<select name="command"><option value="request_feedback">Comment on sections</option><option value="share_snapshot">Read only</option><option value="compare_drafts">Compare two versions</option></select></label>
    <label>Post or page ID<input name="id" type="number" min="1" required></label>
    <label>Second ID for comparison<input name="other" type="number" min="1"></label>
    <label>Days available<input name="days" type="number" min="1" max="90" value="14" required></label></div>';
    btn('Review snapshot');echo '</form></section>';
    foreach(feedback_index() as $key=>$item){
        $row=feedback_load($key);$open=feedback_live($row);
        echo '<section class="vp-card"><div class="vp-bar"><h3>'.h($item['title']).'</h3><span class="vp-tag">'.h($open?'Available':'Closed').'</span></div>';
        echo '<p>'.h(ucfirst($item['mode'])).' · '.(int)$item['count'].' notes · Expires '.h(local_time($item['expires'])).'</p>';
        if($open)copy_field('share-'.$key,feedback_link($key));
        if($item['mode']==='compare')echo '<p>Version A · '.(int)$item['votes'][0].' votes &nbsp; Version B · '.(int)$item['votes'][1].' votes</p>';
        foreach($row['notes'] as $id=>$note){
            echo '<div class="vp-quote"><strong>'.h($note['name']).' · '.($note['page']?'B':'A').' · Section '.(1+$note['section']).($note['resolved']?' · Resolved':'').'</strong><p>'.nl2br(h($note['message'])).'</p><small>'.h(cut($row['pages'][$note['page']]['sections'][$note['section']],180)).'</small>';
            foreach($note['replies'] as $message)echo '<p><b>Site team</b> · '.h($message).'</p>';
            if($open){
                form_start('feedback');hidden('link',$key);hidden('note',$id);
                echo '<label>Reply<input type="text" name="message" maxlength="600"></label><div class="vp-actions"><button type="submit" name="command" value="feedback_reply" class="vp-btn soft">Propose reply</button>';
                echo '<button type="submit" name="command" value="'.($note['resolved']?'feedback_reopen':'feedback_resolve').'" class="vp-btn link">'.($note['resolved']?'Reopen':'Resolve').'</button></div></form>';
            }
            echo '</div>';
        }
        if(!$item['revoked']){
            form_start('feedback','','Revoke this link now?');hidden('link',$key);hidden('command','revoke_feedback');btn('Revoke now','danger');echo '</form>';
        }echo '</section>';
    }
}
function feedback_post($a){
    $name=str($a,'command',50);ensure(isset(feedback_specs()[$name])&&is_write_tool($name));
    if($name==='revoke_feedback'){
        $link=str($a,'link',24);feedback_load($link);
        feedback_driver($name,'write',compact('link'));log_action('Revoked','Client review link');
        return null;
    }
    if(in_array($name,['request_feedback','compare_drafts','share_snapshot'],true)){
        $args=['id'=>absint($a['id']??0),'days'=>str($a,'days',2)];
        if($name==='compare_drafts')$args['other']=str($a,'other',12);
    }else{
        $args=['link'=>str($a,'link',24),'note'=>str($a,'note',16)];
        if($name==='feedback_reply')$args['message']=str($a,'message',1600);
    }
    return run_tool($name,$args,true,'Client feedback');
}
