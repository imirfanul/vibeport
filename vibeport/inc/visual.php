<?php
namespace VibePort;
defined('ABSPATH') || exit;

function visual_view(){
    $target=absint($_GET['target']??0);$type=($_GET['type']??'')==='post'?'post':'page';
    $search=sanitize_text_field(wp_unslash($_GET['search']??''));
    $list=list_content(['type'=>$type,'search'=>$search,'limit'=>40]);
    ?>
    <div class="vp-title"><h2>Visual editor</h2><p>Pick a page, click an element and try changes in the preview. Your site stays unchanged until you approve the proposal.</p></div>
    <section class="vp-card"><form method="get" action="<?=esc_url(admin_url('admin.php'))?>">
    <?php hidden('page','vibeport');hidden('tab','visual');?>
    <div class="vp-fields"><label>Content<select name="type"><option value="page">Pages</option><option value="post" <?=selected($type,'post',false)?>>Posts</option></select></label>
    <label>Search<input type="search" name="search" value="<?=esc_attr($search)?>"></label>
    <label>Preview<select name="target"><option value="0">Choose a result</option>
    <?php foreach($list['items'] as $r)echo '<option '.selected($r['id'],$target,false).' value="'.(int)$r['id'].'">'.h('#'.$r['id'].' · '.$r['title'].' · '.$r['status']).'</option>';?>
    </select></label></div>
    <div class="vp-actions"><?php btn('Open selection');?><button type="submit" name="refresh" value="1" class="vp-btn soft">Find pages</button></div>
    </form></section>
    <?php
    if(!$target||isset($_GET['refresh']))return;
    $post=content_post($target);ensure(in_array($post->post_type,['page','post'],true),'Choose a page or post.');
    $url=$post->post_status==='publish'?get_permalink($post):get_preview_post_link($post);
    ensure($url&&wp_parse_url($url,PHP_URL_HOST)===wp_parse_url(admin_url(),PHP_URL_HOST),'Use a site with the same admin and front-end origin.');
    ?>
    <section class="vp-card" id="vp-workbench" data-post="<?=(int)$target?>">
      <div class="vp-bar"><h2><?=h($post->post_title)?></h2><label>Viewport<select id="vp-device"><option value="0">Fit window</option><option value="390">Mobile · 390</option><option value="820">Tablet · 820</option><option value="1440">Desktop · 1440</option></select></label></div>
      <p>Scripts are disabled in the preview. Check dynamic content in the original editor. Use a theme that includes WordPress body classes.</p>
      <div class="vp-canvas"><iframe id="vp-site" sandbox="allow-same-origin" title="Choose an element on this page" referrerpolicy="no-referrer" data-src="<?=esc_url($url)?>"></iframe></div>
      <p id="vp-selected" role="status">Loading the preview…</p>
      <div id="vp-controls" hidden>
      <div class="vp-grid">
        <div><h3>Style this element</h3>
        <?php form_start('visual');hidden('target',$target);hidden('mode','style');hidden('selector','');hidden('version',digest(style_text()));?>
        <div class="vp-fields">
          <label>Text color<input name="color" type="text" pattern="#[a-fA-F0-9]{6}" placeholder="#103f35"></label>
          <label>Background<input name="background" type="text" pattern="#[a-fA-F0-9]{6}" placeholder="#eef6f0"></label>
          <label>Text size in px<input name="size" type="number" min="8" max="180"></label>
          <label>Padding in px<input name="padding" type="number" min="0" max="300"></label>
          <label>Alignment<select name="align"><option value="">Keep current</option><option>left</option><option>center</option><option>right</option></select></label>
          <label>Screen range<select name="range"><option value="all">All screens</option><option value="mobile">Up to 600 px</option><option value="tablet">601 to 1024 px</option><option value="desktop">Over 1024 px</option></select></label>
        </div>
        <?php btn('Propose style');echo '</form>';?>
        </div>
        <div><h3>Edit visible text</h3>
        <?php form_start('visual');hidden('target',$target);hidden('mode','text');hidden('find','');?>
        <p id="vp-original"></p><label>New text<textarea rows="4" required name="replace" maxlength="350"></textarea></label>
        <?php btn('Propose text','soft');echo '</form>';?>
        <p>Choose a short phrase that occurs once in the saved page. Menu items, template labels and dynamic fields may need their own tool.</p></div>
      </div>
      </div>
    </section>
    <?php
}
function visual_proposal($a){
    $id=absint($a['target']??0);$p=content_post($id);
    ensure(in_array($p->post_type,['post','page'],true),'Select a page or post.');$engine=builder($id);
    $reason='Selected in Visual editor · #'.$id;
    if($a['mode']==='style'){
        $prior=style_text();ensure(hash_equals(digest($prior),str($a,'version',64)),'Styles changed. Reload the visual editor.');
        $selector=str($a,'selector',780);
        ensure(preg_match('/^body\.(?:page-id-|postid-)'.$id.'(?: > [a-z][a-z0-9-]*(?:[.#][a-zA-Z][a-zA-Z0-9_-]*)?(?::nth-of-type\([1-9][0-9]*\))?){1,22}$/D',$selector),'Choose a stable page element.');
        $rules=[];
        foreach(['color'=>'color','background'=>'background-color'] as $key=>$prop)if(($a[$key]??'')!==''){
            ensure(preg_match('/^#[0-9a-fA-F]{6}$/D',$a[$key]),'Enter a six digit hex color.');$rules[]=$prop.':'.$a[$key];
        }
        foreach(['padding'=>[0,300,'padding'],'size'=>[8,180,'font-size']] as $key=>[$lo,$hi,$prop])if(($a[$key]??'')!==''){
            $v=$a[$key];ensure(ctype_digit($v)&&(int)$v>=$lo&&(int)$v<=$hi,'Size outside permitted range.');$rules[]=$prop.':'.(int)$v.'px';
        }
        if(in_array($a['align']??'',['left','center','right'],true))$rules[]='text-align:'.$a['align'];
        ensure($rules,'Make a style change first.');
        $range=['all'=>'','mobile'=>'(max-width:600px)','tablet'=>'(min-width:601px) and (max-width:1024px)','desktop'=>'(min-width:1025px)'];
        ensure(isset($range[$a['range']]),'Choose a screen range.');
        $rule=$selector.' {'.implode(';',$rules).'}';$scope=$range[$a['range']];
        $css=trim($prior."\n".($scope?'@media '.$scope.' {'.$rule.'}':$rule));
        return run_tool('site_css',compact('css','reason'),true,'Visual editor');
    }
    ensure($a['mode']==='text','Unknown visual action.');
    $find=str($a,'find',350);$replace=str($a,'replace',350);$args=compact('id','find','replace','reason');
    if(in_array($engine,['brizy','seedprod','visualcomposer'],true))$tool='builder_text_replace';
    elseif(in_array($engine,['classic','gutenberg'],true)){
        $tool='replace_text';
        if($p->post_title===$find&&strpos($p->post_content,$find)===false){
            $tool='edit_content';$args=compact('id','reason')+['title'=>$replace];
        }elseif($engine==='gutenberg'){
            $paths=[];
            foreach(blocks_flat(parse_blocks($p->post_content)) as $block)
                if(!str_starts_with($block['type'],'core/')&&str_contains($block['text'],$find))$paths[]=$block['path'];
            if($paths){ensure(count($paths)===1,'Ambiguous text.');$tool='library_block_text';$args['path']=(string)$paths[0];}
        }
    }elseif(in_array($engine,['elementor','bricks'],true)){
        $matches=[];$tool='edit_builder';
        foreach(read_query('builder_outline',compact('id'))['nodes'] as $n)
            foreach($n['editable_fields'] as $field=>$value)if(in_array($field,['title','text','heading','description','button_text','caption','label'],true)&&$value===$find)$matches[]=compact('id','field','reason')+['value'=>$replace,'node'=>$n['id']];
        ensure(count($matches)===1,'Choose one plain text field or edit the node in Run tool.');$args=$matches[0];
    }else throw new \RuntimeException('Use the native builder for this text. The visual style controls still work on standard themes.');
    return run_tool($tool,$args,true,'Visual editor');
}
