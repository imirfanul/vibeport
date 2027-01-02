<?php
namespace VibePort;
defined('ABSPATH') || exit;

function admin_view(){
    require_admin();$c=config();$tab=current_tab();$result=$GLOBALS['vp_result']??[];
    $jobs=change_list();$pending=array_filter($jobs,static fn($j)=>$j['state']==='pending');
    $flash=get_transient('vbp1_flash_'.uid());if($flash)delete_transient('vbp1_flash_'.uid());
    ?>
    <div class="wrap vp">
      <header class="vp-head">
        <div class="vp-brand"><?php if(!empty($c['brand'])&&!empty($c['logo']))echo wp_get_attachment_image((int)$c['logo'],[36,36]);else{?><svg width="34" height="34" viewBox="0 0 36 36" aria-hidden="true"><rect width="36" height="36" rx="10" fill="#0c423b"/><path d="M7 11 15 26 23 11M25 22l4-7" stroke="#c4f8b1" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg><?php }?>
        <h1><?=h($c['label'])?></h1><span class="vp-version"><?=h(VERSION)?> beta</span></div>
        <span class="vp-state <?=$c['paused']?'off':''?>"><?=h($c['paused']?'Paused':'Review required')?></span>
      </header>
      <button hidden type="button" id="vp-menu-toggle" aria-controls="vp-navigation" aria-expanded="false">
        <span><?=h(tabs()[$tab]??'Workspace')?></span>
        <span class="vp-menu-label">Menu</span>
      </button>
      <nav id="vp-navigation" class="vp-tabs" aria-label="Workspace">
      <?php foreach(tabs() as $key=>$label){?>
        <a href="<?=esc_url(admin_url_vp($key))?>" <?=$tab===$key?'aria-current="page"':''?>><?=h($label)?><?php if($key==='reviews'&&$pending)echo ' <b>'.count($pending).'</b>';?></a>
      <?php } ?>
      </nav>
      <?php if(!empty($result['error']))echo '<div role="alert" class="vp-note warn">'.h($result['error']).'</div>';
      elseif($flash||isset($result['success']))echo '<div role="status" class="vp-note">'.h($result['success']??$flash).'</div>';
      if($c['paused'])echo '<div class="vp-note warn">External access and new changes are paused. You can still undo a change or resume in Settings.</div>';
      try{
        switch($tab){
            case 'visual':visual_view();break;
            case 'sentinel':\VibePort\Sentinel\Admin::render();break;
            case 'feedback':feedback_view();break;
            case 'command':command_view($result);break;
            case 'home':overview_view($jobs,$pending);break;
            case 'studio':studio_view($result);break;
            case 'reviews':reviews_view($jobs);break;
            case 'connections':connections_view($result);break;
            case 'tools':tools_view();break;
            case 'settings':settings_view($c);break;
            case 'authorize':consent_view();break;
            case 'activity':activity_view();break;
        }
      }catch(\Throwable $e){echo '<div class="vp-note warn">'.h($e instanceof \RuntimeException?$e->getMessage():'Unable to display this section. Please check the workspace settings.').'</div>';}
      ?>
      <footer class="vp-foot"><?=h(wp_parse_url(home_url(),PHP_URL_HOST))?> &nbsp; / &nbsp; <?=h(wp_get_theme()->get('Name'))?> &nbsp; / &nbsp; WordPress <?=h(get_bloginfo('version'))?></footer>
    </div>
    <?php
}
function overview_view($jobs,$pending){
    $keys=array_filter(opt('connections'),static fn($k)=>$k['expires']>time());
    ?>
    <section class="vp-hero">
        <div><span class="vp-eyebrow">WordPress workspace</span>
        <h2>What would you like to build?</h2>
        <p>Turn a brief into a page, refine a section or review a design change. You decide what goes live.</p>
        <div class="vp-actions"><?php link_tab('studio','Open Studio →','lime');form_start('sample');btn('Try a sample draft','glass');echo '</form>';?></div>
        </div>
        <svg class="vp-art" viewBox="0 0 275 175" role="presentation" aria-hidden="true">
        <g transform="translate(50 14) rotate(-8 84 70)" stroke="#a6e2c2" stroke-width="1.4">
        <rect x="0" y="0" width="168" height="125" rx="11" fill="#235b51"/><path d="M0 21h168" fill="none"/>
        <path stroke-width="4" stroke-linecap="round" d="M12 11h1m8 0h1m8 0h1"/>
        <rect x="14" y="34" width="51" height="76" rx="6" fill="#84cfa8"/><path stroke-width="6" stroke-linecap="round" d="M80 39h68m-68 16h44m-44 16h62"/>
        <rect x="77" y="87" width="42" height="15" rx="7.5" fill="#c4f8b1"/></g>
        <g transform="translate(147 88) rotate(7)"><rect width="95" height="68" rx="10" fill="#c4f8b1"/><path d="M33 23 20 34l13 11m29-22 13 11-13 11M53 17 42 51" fill="none" stroke="#16443b" stroke-linecap="round" stroke-linejoin="round" stroke-width="5"/></g></svg>
    </section>
    <div class="vp-stats">
        <?php foreach([['reviews',count($pending),'Pending reviews'],['connections',count($keys),'Active connections'],['tools',count(tools()),'Available tools'],['activity',(int)opt('calls',0),'Completed MCP calls']] as [$tab,$n,$title]){?>
        <a href="<?=esc_url(admin_url_vp($tab))?>"><span><?=h($title)?></span><strong><?=h(number_format_i18n($n))?></strong></a>
        <?php }?>
    </div>
    <div class="vp-grid"><section class="vp-card"><div class="vp-bar"><h2>Recent reviews</h2><?php link_tab('reviews','View all','link');?></div>
    <?php review_rows(array_slice($jobs,0,5));?>
    </section><section class="vp-card"><h2>Connect an assistant</h2>
    <p>Use an MCP client to inspect the site, draft edits and send them here for approval.</p>
    <ol class="vp-steps"><li>Choose a client and access level.</li><li>Give it the site’s MCP endpoint.</li><li>Ask it to inspect the site and propose a change.</li></ol>
    <?php link_tab('connections','Manage connections →');?></section></div>
    <section class="vp-card"><div class="vp-bar"><h2>Prompts to try</h2><span>Copy into your connected assistant</span></div>
        <?php foreach(recipes() as $k=>[$title,$text]){?>
            <details><summary><?=h($title)?></summary><?php copy_field('recipe-'.$k,$text,3);?></details>
        <?php }?>
    </section>
    <?php
}
function mode_fields($mode,$id){
    echo '<div class="vp-fields"><label>Change type<select name="mode" data-mode>';
    foreach(studio_modes() as $key=>$title)echo '<option value="'.esc_attr($key).'" '.selected($mode,$key,false).'>'.h($title).'</option>';
    echo '</select></label><label data-target>Page or post ID<input type="number" min="1" name="target" value="'.esc_attr($id?:'').'" placeholder="For existing pages"></label></div>';
}
function studio_view($r){
    $mode=$r['mode']??sanitize_key(wp_unslash($_GET['mode']??'new_draft'));$id=$r['id']??0;
    if(!isset(studio_modes()[$mode]))$mode='new_draft';
    ?>
    <div class="vp-title"><h2>Studio</h2><p>Use your own assistant in two steps, or generate a proposal with a configured OpenAI API account.</p></div>
    <div class="vp-grid">
        <section class="vp-card"><span class="vp-eyebrow">01 &nbsp; Describe</span><h2>Write your brief</h2>
        <?php form_start('compose');mode_fields($mode,$id);?>
        <label>What should change?<textarea name="prompt" maxlength="5000" rows="6" required placeholder="Create a landing page for a Dhaka design studio. Include three services, a short FAQ and a booking link."><?=esc_textarea($r['prompt']??'')?></textarea></label>
        <p class="vp-sub">Preparing a brief stays on this server. Read it before sharing it with your assistant.</p>
        <button type="submit" name="method" value="manual" class="vp-btn solid">Prepare brief →</button>
        <?php if(ai_ready()){?>
            <hr><?php flag('send','Send to OpenAI','Includes the prompt, site title, design notes and any selected content or CSS. API charges may apply.',false);?>
            <button type="submit" name="method" value="api" class="vp-btn soft">Generate with <?=h(VIBEPORT_OPENAI_MODEL)?></button>
        <?php }else{?>
            <details><summary>Optional direct generation</summary><p>Configure VIBEPORT_OPENAI_KEY and VIBEPORT_OPENAI_MODEL on the server in wp-config.php. Use a Responses API model with JSON mode. Keep the key out of prompts. The manual flow works without an API key.</p></details>
        <?php } ?>
        </form>
        <?php if(isset($r['brief'])){echo '<h3>Copy into your assistant</h3>';copy_field('brief',$r['brief'],8);}?>
        </section>
        <section class="vp-card"><span class="vp-eyebrow">02 &nbsp; Import</span><h2>Review the reply</h2>
        <?php form_start('import');mode_fields($mode,$id);?>
        <label>Assistant’s JSON reply<textarea spellcheck="false" class="vp-mono" rows="9" name="response" required placeholder='{"title":"Studio services","type":"page","content":"<p>We design ...</p>"}'></textarea></label>
        <p class="vp-sub">Use the same change type and ID as your brief. Paste only the JSON object. You’ll see the proposal before you approve anything.</p>
        <?php btn('Create proposal →');?></form>
        </section>
    </div>
    <?php if(isset(tools()['app_deploy'])){?>
    <section class="vp-card"><div class="vp-bar"><div><h2>Try an interactive calculator</h2><p>Preview local sample pricing in Bangladeshi taka. You can change the rates in your own version.</p></div><?php form_start('example_app');btn('Build calculator','soft');echo '</form>';?></div></section>
    <?php }?>
    <section class="vp-card"><div class="vp-bar"><div><h2>Prefer a guided test?</h2><p>Try the review flow with a sample Gutenberg page. No connection is needed.</p></div><?php form_start('sample');btn('Try sample','soft');echo '</form>';?></div></section>
    <?php
}
function review_rows($jobs){
    if(!$jobs){echo '<div class="vp-empty"><h3>No proposals yet</h3><p>Start with a brief or try a sample to see how review and undo work.</p>';link_tab('studio','Open Studio');echo '</div>';return;}
    foreach($jobs as $j){
        echo '<a class="vp-row" href="'.esc_url(admin_url_vp('reviews',['job'=>$j['id']])).'"><span><strong>'.h($j['label']).'</strong><small>'.h($j['source']).' · '.h(local_time($j['updated'])).'</small></span><span class="vp-tag '.esc_attr($j['state']).'">'.h(str_replace('_',' ',$j['state'])).'</span></a>';
    }
}
function decision_button($id,$action,$label,$prompt='',$class='soft'){
    form_start('decide','',$prompt);hidden('job',$id);hidden('decision',$action);btn($label,$class);echo '</form>';
}
function preview_document($s){
    $safe=wp_kses($s,array_fill_keys(explode(' ','h1 h2 h3 h4 h5 h6 p a div ul li ol strong em blockquote code pre br hr details summary span section table thead tbody tr th td'),[]));
    $html='<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &#39;none&#39;; style-src &#39;unsafe-inline&#39;"><style>body{max-width:680px;padding:20px 6%;margin:auto;color:#173c36;font:16px/1.65 system-ui}h1,h2,h3{line-height:1.2}a{color:#027663;text-decoration:underline}pre{white-space:pre-wrap}</style>'.$safe;
    echo '<iframe title="Text layout preview" sandbox="" referrerpolicy="no-referrer" srcdoc="'.esc_attr($html).'"></iframe>';
}
function snapshot_text($v){if($v===null)return 'No previous value';$s='';foreach($v as $k=>$field)$s.=ucfirst((string)$k)."\n".(is_string($field)?$field:pretty($field))."\n\n";return trim($s);}
function reviews_view($jobs){
    $id=sanitize_key(wp_unslash($_GET['job']??''));
    if(!$id){
        echo '<div class="vp-title"><h2>Reviews</h2><p>Each proposal is separate. Most records and their undo data expire 30 days after the last decision, subject to WordPress cron.</p></div><section class="vp-card">';
        review_rows($jobs);echo '</section>';return;
    }
    $j=read_change($id);$new=$j['kind']==='new'||($j['kind']==='operation'&&in_array($j['key'],['design_page','figma_page','html_page','app_page'],true));$note=$j['kind']==='snippet';$package=$j['kind']==='package';
    link_tab('reviews','← All reviews','link');
    ?>
    <section class="vp-card">
        <div class="vp-bar"><h2><?=h($j['label'])?></h2><span class="vp-tag <?=esc_attr($j['state'])?>"><?=h(str_replace('_',' ',$j['state']))?></span></div>
        <p><?=h($j['source'])?> · <?=h(local_time($j['updated']))?> · <?=h($j['id'])?></p>
        <?php if(!empty($j['reason']))echo '<p class="vp-quote">'.nl2br(h($j['reason'])).'</p>';
        if(!empty($j['normalized']))echo '<div class="vp-note warn">WordPress or another plugin adjusted the supplied value. Inspect the saved item.</div>';
        if(in_array($j['state'],['writing','failed'],true))echo '<div class="vp-note warn">Inspect the item in WordPress and compare with the recovery snapshot before making further edits. '.h($j['failure']??'Update in progress or interrupted.').'</div>';
        if($j['kind']==='operation'&&in_array($j['key'],['app_deploy','app_rollback'],true)&&isset($j['after']['source'])&&current_user_can('unfiltered_html')){
            echo '<div class="vp-note warn">Read the source before running this preview. Approved versions replace this app on all pages that use its shortcode. Undo of the first release suspends the app.</div>';
            echo '<button type="button" class="vp-btn soft" id="vp-launch" disabled data-app="'.esc_attr(base64_encode(app_frame($j['after']['source']))).'">Run isolated preview</button><div id="vp-app-preview"></div>';
            if($j['state']==='applied'){copy_field('vp-shortcode',$j['after']['shortcode']);link_tab('command','Create a draft page','soft',['command'=>'app_page','app_slug'=>$j['after']['slug']]);}
        }
        if($package){
            echo '<div class="vp-note">Export only. Inspect each file and test the ZIP on a staging site. Nothing is installed or activated here.</div>';
            foreach($j['after']['files'] as $file=>$text)echo '<details><summary>'.h($file).'</summary><pre>'.h($text).'</pre></details>';
            if(in_array($j['state'],['pending','archived'],true)){
                form_start('export');hidden('job',$id);btn('Download project ZIP');echo '</form>';
            }
        }
        if($note)echo '<div class="vp-note">Code note only. Inspect and test separately. This workspace will never execute the code.</div>';
        if(is_string($j['after']['content']??null)){
            echo '<details open><summary>Text preview</summary><p>Static text only. Your theme, images, embeds and scripts are omitted.</p>';
            preview_document($j['after']['content']);echo '</details>';
        }
        ?>
        <?php if($j['before']!==null && function_exists('wp_text_diff')){
            $left=snapshot_text($j['before']);$right=snapshot_text($j['after']);
            if(strlen($left)+strlen($right)<40000&&substr_count($left.$right,"\n")<600){
                $diff=wp_text_diff($left,$right,['show_split_view'=>false]);
                if($diff)echo '<details open><summary>Changed lines</summary><div class="vp-diff">'.wp_kses($diff,array_fill_keys(['table','thead','tbody','tr','td','th','del','ins','div','span','colgroup','col','br'],['class'=>true,'scope'=>true])).'</div></details>';
            }
        }
        if(!$package){?><div class="vp-grid <?=$j['before']===null?'one':''?>">
          <?php if($j['before']!==null){?><div><h3>Before</h3><pre><?=h(snapshot_text($j['before']))?></pre></div><?php }?>
          <div><h3><?=$note?'Suggested code':'Proposed values'?></h3><pre id="vp-proposal"><?=h($note?$j['after']['code']:snapshot_text($j['after']))?></pre></div>
        </div>
        <?php } if($note)echo '<button type="button" class="vp-btn soft" data-copy="vp-proposal">Copy code</button>';
        if(!empty($j['new_id'])&&$j['state']==='applied')echo '<a class="vp-btn soft" href="'.esc_url(get_edit_post_link($j['new_id'],'raw')).'">Open draft in WordPress →</a>';
        if($new&&$j['kind']==='operation'&&$j['state']==='applied'&&!empty($j['ref'])){
            $post_id=(int)$j['ref'];$link=get_edit_post_link($post_id,'raw');
            if($link)echo '<div class="vp-actions"><a class="vp-btn soft" href="'.esc_url($link).'">Edit draft</a><a class="vp-btn soft" target="_blank" rel="noopener noreferrer" href="'.esc_url(get_preview_post_link($post_id)).'">Preview page ↗</a></div>';
        }
        if($j['state']==='applied'&&isset(feedback_specs()[$j['key']]))link_tab('feedback','Open feedback');
        if(isset($j['receipt']))echo '<div class="vp-note">'.h($j['receipt']).'</div>';
        if($j['kind']==='operation'&&$j['state']==='pending'&&!$j['undoable'])echo '<div class="vp-note warn">There is no automatic undo for this action. Inspect the request and take a backup before proceeding.</div>';
        if($j['kind']==='publication')echo '<div class="vp-note warn">Approving publishes this draft publicly. Undo restores draft status. Emails, notifications and search indexing may persist. Check the full layout in the editor first.</div>';
        if($j['state']==='pending'&&!$note&&!$package)echo '<div class="vp-note '.($new?'':'warn').'">'.($new?'Approval creates an unpublished draft.':'Approval writes to WordPress immediately. Published pages and site settings may change for visitors.').'</div>';
        echo '<div class="vp-actions">';
        if($j['state']==='pending'){
            if($note||$package)decision_button($id,'archive',$package?'Archive project':'Archive note','','solid');
            else decision_button($id,'apply',$new?'Create draft':'Approve and apply',$new?'Create this unpublished draft?':'Apply this change to WordPress now?','solid');
            decision_button($id,'discard','Discard','Discard this proposal?','danger');
        }elseif($j['state']==='applied'&&$j['kind']==='operation'&&empty($j['inverse']))decision_button($id,'remove','Clear record','Delete this review and its original values?','danger');
        elseif($j['state']==='applied')decision_button($id,'rollback',$new?'Move draft to Trash':'Undo change','Restore the saved version? A changed target will be blocked.','danger');
        elseif(in_array($j['state'],['discarded','rolled_back','archived'],true))decision_button($id,'remove','Clear record','Permanently clear this review?','danger');
        echo '</div></section>';
}
function connections_view($r){
    if(isset($r['token'])){
        echo '<section class="vp-card"><h2>One-time token</h2><p>Store it in your client’s secret manager. Keep it out of prompts, URLs and version control. Revoke it below if exposed.</p>';
        copy_field('key',$r['token']);echo '</section>';
    }
    ?>
    <div class="vp-title"><h2>Connections</h2><p>Only connect assistants you trust. Each connection is linked to the administrator who created it.</p></div>
    <?php WorkspaceHealth::view();?>
    <section class="vp-card"><h2>MCP endpoint</h2>
    <?php copy_field('endpoint',endpoint());?>
    <p>For clients that support Streamable HTTP, use this URL and a private Authorization header with the word Bearer, a space, then the token. The server accepts JSON POST requests. Use one connection per client.</p>
    <?php if(!secure_request())echo '<div class="vp-note warn">A secure HTTPS connection is required.</div>';?>
    </section>
    <div class="vp-grid">
        <section class="vp-card"><h2>New connection</h2>
        <?php form_start('connect');?>
        <label>Client name<input required maxlength="60" name="label" type="text" placeholder="Design laptop"></label>
        <label>Expiry<select name="days"><option value="1">1 day</option><option value="7">7 days</option><option value="30" selected>30 days</option><option value="90">90 days</option></select></label>
        <?php flag('write','Allow proposals','Otherwise this client can only read the enabled site data. No client can apply changes.',false);btn('Create token');?></form>
        </section>
        <section class="vp-card"><h2>ChatGPT via OAuth <span class="vp-tag">Experimental</span></h2>
        <p>For a client with custom MCP access, use the endpoint above with OAuth. Approve the request on this site. Access expires after one day. Reconnect to renew it.</p>
        <?php if(oauth_on()){
            echo '<p>OAuth discovery is enabled. The public client ID for manual registration is below.</p>';copy_field('oauth-client',oauth_client());
            echo '<p>Check the callback URL in Settings before connecting.</p>';
        }else echo '<p>Direct authorization is off. You can still use the copy and paste workflow in Studio.</p>';
        link_tab('settings','Connection settings');?>
        </section>
    </div>
    <section class="vp-card"><h2>Registered clients</h2>
    <p>Sentinel access shares release status, test categories, result counts and suggested checks. Source paths, names, values and traces stay local. Refresh the client tool list after changing access.</p>
        <?php $keys=opt('connections');if(!$keys)echo '<p>No connections have been created yet.</p>';
        foreach($keys as $key=>$k){
            echo '<div class="vp-row"><span><strong>'.h($k['label']).'</strong> · '.($k['write']?'Proposals':'Read only').'<small>'.($k['expires']<=time()?'Expired':'Expires').' '.h(local_time($k['expires'])).' · User #'.(int)$k['user'].'</small></span>';
            if ((int)$k['user']===uid() && $k['expires']>time()) {
                $granted=(bool)opt('sentinel_grant_'.$key,false);
                form_start('sentinel_access','',$granted?'':'Share redacted Sentinel diagnostics with this client?');
                hidden('key',$key);hidden('grant',$granted?'0':'1');
                btn($granted?'Disable Sentinel access':'Allow Sentinel access','soft');echo '</form>';
            }
            form_start('revoke','','Revoke this client’s token now?');hidden('key',$key);btn('Revoke','danger');echo '</form></div>';
        }?>
    </section>
    <?php
}
function consent_view(){
    $grant=validate_grant(wp_unslash($_GET));$handle=bin2hex(random_bytes(20));
    ensure(set_transient('vbp1_consent_'.digest($handle),$grant,300),'Unable to start approval.');
    ?>
    <section class="vp-card"><h2>Connect ChatGPT to <?=h(get_bloginfo('name'))?>?</h2>
    <p>You’re signed in as <?=h(wp_get_current_user()->display_name)?>. Continue only if you initiated this connection in ChatGPT. The connection can inspect content, installed software, media, site settings and any optional data you enabled. The token will expire in 24 hours.</p>
    <p>Callback <code><?=h($grant['redirect'])?></code></p>
    <form method="post" action="<?=esc_url(admin_url_vp('authorize'))?>">
    <?php hidden('op','consent');hidden('handle',$handle);wp_nonce_field('vbp_consent_'.$handle,'_wpnonce',false);
    if($grant['can_write'])flag('propose','Allow ChatGPT to propose changes','Each proposal still requires administrator review here.',false);?>
    <div class="vp-actions"><button class="vp-btn solid" name="choice" value="allow">Allow access</button><button class="vp-btn soft" name="choice" value="deny">Deny</button></div>
    </form></section>
    <?php
}
function tools_view(){
    $enabled=tools();$total=count(specs());?>
    <div class="vp-title"><h2>Tool catalog</h2><p><?=count($enabled)?> of <?=$total?> available with proposal access. Read-only connections can use <?=count(tools(false))?> tools. Optional tools require the matching site setup.</p></div>
    <?php if(!empty(config()['webmcp'])&&!config()['paused'])echo '<div class="vp-note" id="vp-browser">Checking browser tool support…</div>';?>
    <section class="vp-card">
        <div class="vp-fields"><label>Find a tool<input type="search" id="vp-search" placeholder="Search names, groups and descriptions"></label>
        <label>Show<select id="vp-filter"><option value="">All tools</option><option>Read</option><option>Propose</option><option>Unavailable</option></select></label></div>
        <div id="vp-empty" hidden>No matching tools.</div>
        <?php foreach(specs() as $name=>[$group,$desc,$args]){
            $state=!isset($enabled[$name])?'Unavailable':(is_write_tool($name)?'Propose':'Read');
            ?>
            <details data-state="<?=h($state)?>"><summary><span class="vp-tag"><?=h($state)?></span> <code><?=h($name)?></code> <span class="vp-sub"><?=h($group)?></span></summary>
            <p><?=h($desc)?></p>
            <?php if($state==='Unavailable')echo '<p>Check unpublished content access, site integrations and WordPress version.</p>';?>
            <p>Arguments &nbsp; <code><?=h(trim($args.(is_write_tool($name)?' reason?':''))?:'None')?></code></p>
            <?php if(isset($enabled[$name])){link_tab('command','Open tool','soft',['command'=>$name]);if(is_write_tool($name))link_tab('studio','Write a brief','link',['mode'=>$name]);echo '<pre>'.h(pretty($enabled[$name]['inputSchema'])).'</pre>';}?>
            </details>
        <?php }?>
    </section>
    <?php
}
function settings_view($c){
    ?>
    <div class="vp-title"><h2>Settings</h2><p>Site-wide permissions affect all active clients, including existing ones. Leave optional data off unless you need it.</p></div>
    <?php commercial_status();form_start('settings');commercial_form($c);?>
    <div class="vp-grid">
      <section class="vp-card"><h2>Access</h2>
        <?php
        flag('paused','Pause workspace','Block new requests, proposals and approvals. Existing tokens will work again when resumed.',$c['paused']);
        flag('private','Include unpublished content','Allows drafts, scheduled posts, private content and pending posts. Password-protected posts are excluded.',$c['private']);
        flag('woo','Enable WooCommerce products','Allows product details and proposals for simple products, including price and stock. Orders and customer accounts also require Store administration and Personal data.',$c['woo']);
        flag('files','Allow theme inspection','Read selected CSS, JS, JSON and HTML in the active theme. Check these files for confidential data first.',$c['files']);
        flag('webmcp','Browser tools · experimental','Register the available tools with a compatible browser while the Tools tab is open. This includes proposal tools.',$c['webmcp']??false);
        ?>
        <label>Additional public field names<input type="text" name="meta_keys" value="<?=esc_attr($c['meta_keys'])?>" maxlength="750" placeholder="hero_title, intro_text"></label>
        <p>Allow only non-sensitive scalar fields. For ACF, use existing text, textarea, URL, email or number fields. SEO fields and image alt text are available by default.</p>
      </section>
      <section class="vp-card"><h2>Workspace identity</h2>
        <label>Menu name<input type="text" required name="label" maxlength="60" value="<?=esc_attr($c['label'])?>"></label>
        <label>Design notes<textarea name="style" rows="4" maxlength="4000" placeholder="Brand colors, spacing and type choices"><?=esc_textarea($c['style'])?></textarea></label>
        <label>Editorial instructions<textarea name="instructions" rows="5" maxlength="4000" placeholder="Voice, audience, important constraints"><?=esc_textarea($c['instructions'])?></textarea></label>
        <p>Clients can read these notes. Keep credentials and personal data out of them.</p>
      </section>
    </div>
    <section class="vp-card"><h2>Optional tool groups</h2><p>All connected clients with the appropriate access will gain these tools. Use a separate staging site to test them.</p>
    <?php foreach(scope_labels() as $key=>[$title,$desc])flag($key,$title,$desc,!empty($c[$key]));?>
    </section>
    <section class="vp-card"><h2>ChatGPT connection</h2>
    <?php flag('oauth','Enable OAuth discovery · experimental','Requires root-domain HTTPS, pretty permalinks and no other authorization server using this domain’s well-known OAuth endpoints.',$c['oauth']);?>
    <label>Allowed ChatGPT callback URL<input type="url" name="callback" maxlength="230" value="<?=esc_attr(callback_url())?>"></label>
    <p>Use the exact ChatGPT redirect URI from your client. Turning this off or changing the URL revokes ChatGPT tokens issued through OAuth.</p>
    </section>
    <?php btn('Save settings');echo '</form>';
}
function activity_view(){
    echo '<div class="vp-title"><h2>Activity</h2><p>Last 150 local events. Times use the WordPress site timezone. Tool arguments and access tokens are excluded.</p></div><section class="vp-card">';
    $events=opt('events');if(!$events)echo '<p>No events yet.</p>';
    foreach($events as $row)echo '<div class="vp-row"><span><strong>'.h($row['event']).'</strong><small>'.h($row['detail']).'</small></span><span>'.h(local_time($row['time'])).'<small>User #'.(int)$row['user'].'</small></span></div>';
    echo '</section>';
}
