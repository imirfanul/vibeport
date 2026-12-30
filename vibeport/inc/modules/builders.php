<?php
namespace VibePort;
defined('ABSPATH') || exit;
require_once __DIR__.'/composer.php';
function layout_specs(){
    $s=[];
    foreach([
        'layout_guide'=>['Inspect the supported page layout format, available native writers and registered block libraries.','',false],
        'library_block_text'=>['Change one unique visible phrase in a native library block from block_outline. Supports Kadence, GenerateBlocks, Greenshift and Spectra.','id path find replace',true],
        'html_outline'=>['Extract editable sections and unmapped image sources from HTML. Scripts, CSS and forms are discarded.','content images?',false],
        'html_page'=>['Turn semantic HTML into a draft using an installed layout engine. Map image source URLs to local media IDs using images JSON.','engine title content images?',true],
        'design_page'=>['Compose a new draft with Gutenberg, Elementor, Beaver Builder or an enabled shortcode builder. Use layout_guide first.','engine title data',true],
        'figma_outline'=>['Inspect pasted Figma REST document JSON, extracting text, colors, component hierarchy and image references.','data',false],
        'figma_page'=>['Turn a supplied Figma frame or document JSON into an editable page draft. Optional images maps Figma node IDs to WordPress image IDs.','engine title data images?',true],
        'layout_inspect'=>['Inspect the native hierarchy of an existing document and discover node identifiers.','id',false],
        'layout_add'=>['Append a new section. Use data with one sections array, as in layout_guide.','id data',true],
        'layout_field'=>['Set text, link, image or heading attributes of a supported node.','id node field value',true],
        'layout_duplicate'=>['Duplicate a top-level section with new element identifiers.','id node',true],
        'layout_remove'=>['Remove a top-level section.','id node',true],
        'layout_move'=>['Move a top-level section to a zero-based position.','id node position',true],
        'layout_style'=>['Apply a supported responsive style to an Elementor node. Use style fields from layout_guide.','id node data',true],
        'block_insert'=>['Insert serialized static block markup at a top-level zero-based position.','id position content',true],
        'block_inventory'=>['Find registered blocks by library or name, including schema, attributes and supports.','search? page?',false],
    ] as $name=>[$desc,$args,$edit])$s[$name]=['Layouts',$desc,$args,'build',$edit,'layout_driver'];
    return $s;
}
function layout_engines(){
    $out=['gutenberg'];
    if(defined('ELEMENTOR_VERSION')&&class_exists('\Elementor\Plugin'))$out[]='elementor';
    if(class_exists('\FLBuilderModel'))$out[]='beaver';
    foreach(['divi'=>'et_pb_section','wpbakery'=>'vc_row','avada'=>'fusion_builder_container','flatsome'=>'ux_banner'] as $engine=>$tag)
        if(shortcode_exists($tag))$out[]=$engine;
    return array_merge($out,array_keys(block_libraries()));
}
function figma_import($data,$images=[]){
    $root=$data['document']??$data;$count=0;$found=[];$sections=[];$colors=[];
    $visit=function($node,$level)use(&$visit,&$count,&$found,&$sections,&$colors,$images){
        ensure(is_array($node)&&$level<=30&&++$count<1500,'Select a smaller Figma frame.');
        if(($node['visible']??true)===false)return;
        $kind=$node['type']??'';$id=$node['id']??'';$name=sanitize_text_field($node['name']??'');
        $found[]=['id'=>$id,'type'=>$kind,'layer'=>$name,'level'=>$level];
        foreach($node['fills']??[] as $fill){
            if(($fill['type']??'')==='SOLID'&&isset($fill['color'])){
                $c=$fill['color'];$hex=sprintf('#%02x%02x%02x',round($c['r']*255),round($c['g']*255),round($c['b']*255));$colors[$hex]=true;
            }
        }
        if(isset($images[$id]))$sections[]=['type'=>'image','image'=>(int)$images[$id]];
        if($kind==='TEXT'&&trim($node['characters']??'')!==''){
            $text=$node['characters'];$size=$node['style']['fontSize']??16;
            $row=['type'=>$size>=24?'heading':'text','text'=>$text];
            if(!empty($node['style']['hyperlink']['url']))$row=['type'=>'button','text'=>$text,'url'=>$node['style']['hyperlink']['url']];
            $sections[]=$row;
        }
        foreach($node['children']??[] as $child)$visit($child,$level+1);
    };
    $visit($root,0);
    return ['sections'=>$sections,'palette'=>array_keys($colors),'layers'=>$found];
}
function design_sections($data){
    $sections=$data['sections']??null;ensure(is_array($sections)&&array_is_list($sections)&&count($sections)>0&&count($sections)<=100,'Supply 1 to 100 sections.');
    $out=[];
    foreach($sections as $s){
        $type=$s['type']??'';ensure(in_array($type,['heading','text','button','image','divider'],true),'Unsupported section type.');
        $row=['type'=>$type];
        if($type==='image'){
            check_image(num($s,'image'));$row['image']=$s['image'];$row['url']=wp_get_attachment_url($s['image']);
        }
        if(in_array($type,['heading','text','button'],true)){
            $text=sanitize_textarea_field(str($s,'text',10000));
            ensure(!preg_match('/[\[\]{}]|<\?/',$text),'Only plain text is permitted in a section.');$row['text']=$text;
        }
        if($type==='button'){
            $url=esc_url_raw(str($s,'url',1500),['http','https']);
            ensure($url&&preg_match('~^(?:https?://|/(?!/)|#)~',$url)&&!preg_match('/[\[\]{}"]/', $url),'Use a relative URL, an anchor or HTTPS link.');
            $row['url']=$url;
        }
        $out[]=$row;
    }
    return $out;
}
function section_markup($rows,$engine){
    if(isset(block_libraries()[$engine]))return library_markup($engine,$rows);
    $html='';
    foreach($rows as $s){
        $type=$s['type'];$text=esc_html($s['text']??'');$url=esc_url($s['url']??'');
        $id=(int)($s['image']??0);$alt=$id?esc_attr(get_post_meta($id,'_wp_attachment_image_alt',true)):'';
        $block=match($type){
            'heading'=>'<!-- wp:heading --><h2 class="wp-block-heading">'.$text.'</h2><!-- /wp:heading -->',
            'text'=>'<!-- wp:paragraph --><p>'.nl2br($text,false).'</p><!-- /wp:paragraph -->',
            'image'=>'<!-- wp:image {"id":'.$id.'} --><figure class="wp-block-image"><img src="'.$url.'" alt="'.$alt.'" class="wp-image-'.$id.'"/></figure><!-- /wp:image -->',
            'button'=>'<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="'.$url.'">'.$text.'</a></div><!-- /wp:button --></div><!-- /wp:buttons -->',
            'divider'=>'<!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity"/><!-- /wp:separator -->'
        };
        $html.=$engine==='gutenberg'?$block."\n\n":preg_replace('/<!--.*?-->/s','',$block);
    }
    return match($engine){
        'divi'=>'[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]'.$html.'[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]',
        'wpbakery'=>'[vc_row][vc_column][vc_column_text]'.$html.'[/vc_column_text][/vc_column][/vc_row]',
        'avada'=>'[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_text]'.$html.'[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]',
        'flatsome'=>'[row][col span="12"][ux_text]'.$html.'[/ux_text][/col][/row]',
        default=>trim($html)
    };
}
function node_id(){
    $sequence=++$GLOBALS['vbp_node_sequence'];
    return substr(hash('sha256',$GLOBALS['vbp_node_seed'].'-'.$sequence),0,8);
}
function elementor_section($rows){
    $items=[];
    foreach($rows as $s){
        $t=$s['type'];$v=$s['text']??'';
        [$widget,$settings]=match($t){
          'heading'=>['heading',['title'=>$v,'header_size'=>'h2']],
          'text'=>['text-editor',['editor'=>'<p>'.nl2br(esc_html($v),false).'</p>']],
          'button'=>['button',['text'=>$v,'link'=>['url'=>$s['url']]]],
          'image'=>['image',['image'=>['id'=>$s['image'],'url'=>$s['url']]]],
          'divider'=>['divider',['style'=>'solid']]
        };
        $items[]=['id'=>node_id(),'elType'=>'widget','widgetType'=>$widget,'settings'=>$settings,'elements'=>[]];
    }
    return ['id'=>node_id(),'elType'=>'container','settings'=>['content_width'=>'boxed'],'elements'=>$items];
}
function write_elementor($id,$data){
    ensure(defined('ELEMENTOR_VERSION')&&class_exists('\Elementor\Plugin'),'Elementor is not active.');
    $doc=\Elementor\Plugin::$instance->documents->get($id,false);
    ensure($doc&&$doc->is_editable_by_current_user(),'Unavailable Elementor document.');
    $doc->set_is_built_with_elementor(true);
    ensure($doc->save(['elements'=>$data])!==false,'Elementor rejected these changes.');
    delete_post_meta($id,'_elementor_css');clean_post_cache($id);
    $saved=json_decode(get_post_meta($id,'_elementor_data',true),true);
    ensure(is_array($saved)&&array_column($saved,'id')===array_column($data,'id'),'Elementor read-back differed. Check the saved layout.');
    return $saved;
}
function beaver_section($rows,$order){
    $nodes=[];$parent=null;
    foreach(['row','column-group','column'] as $t){
        $key=node_id();
        $nodes[$key]=['node'=>$key,'type'=>$t,'parent'=>$parent,'position'=>$t==='row'?$order:0,'settings'=>$t==='column'?['size'=>100]:[]];
        $parent=$key;
    }
    foreach($rows as $idx=>$r){
        $key=node_id();
        $nodes[$key]=['node'=>$key,'type'=>'module','parent'=>$parent,'position'=>$idx,
            'settings'=>['type'=>'rich-text','text'=>section_markup([$r],'plain')]];
    }return $nodes;
}
function write_beaver($id,$data){
    ensure(class_exists('\FLBuilderModel'),'Beaver Builder is not active.');
    $nodes=[];foreach($data as $key=>$n){$n['settings']=(object)($n['settings']??[]);$nodes[$key]=(object)$n;}
    update_post_meta($id,'_fl_builder_enabled','1');
    \FLBuilderModel::update_layout_data($nodes,'published',$id);
    \FLBuilderModel::update_layout_data($nodes,'draft',$id);
    \FLBuilderModel::delete_all_asset_cache($id);
    $saved=get_post_meta($id,'_fl_builder_data',true);ensure(is_array($saved)&&count($saved)===count($data),'Beaver Builder read-back failed.');
}
function draft_from_design($engine,$title,$rows){
    allow('edit_pages');$args=['post_type'=>'page','post_status'=>'draft','post_title'=>$title];
    if(!in_array($engine,['elementor','beaver'],true))$args['post_content']=section_markup($rows,$engine);
    $id=checked(wp_insert_post(wp_slash($args),true));ensure($id,'Could not create a page.');
    try{
        if($engine==='elementor'){
            write_elementor($id,[elementor_section($rows)]);
            // Initialize the new document before taking its undo fingerprint. Elementor lazily sets migration flags on first render.
            \Elementor\Plugin::$instance->frontend->get_builder_content_for_display($id);
        }
        if($engine==='beaver')write_beaver($id,beaver_section($rows,0));
        if($engine==='divi')update_post_meta($id,'_et_pb_use_builder','on');
        if($engine==='wpbakery')update_post_meta($id,'_wpb_vc_js_status','true');
        if($engine==='avada')update_post_meta($id,'_fusion_builder_status','active');
        ensure(get_post_status($id)==='draft','Unexpected page status.');
    }catch(\Throwable $e){if(get_post_status($id)==='draft'&&EMPTY_TRASH_DAYS>0)wp_trash_post($id);throw $e;}
    return $id;
}
function elementor_patch(&$nodes,$id,$settings){
    $count=0;
    foreach($nodes as &$node){
        if(($node['id']??'')===$id){
            ensure(!preg_match('/html|shortcode|script|code|form|login/i',$node['widgetType']??''),'Choose a static widget.');
            $node['settings']=array_replace($node['settings']??[],$settings);++$count;
        }
        if(!empty($node['elements']))$count+=elementor_patch($node['elements'],$id,$settings);
    }unset($node);
    return $count;
}
function elementor_style($settings){
    ensure($settings,'Choose style properties.');
    foreach($settings as $key=>$value){
        ensure(preg_match('/^(align|flex_direction|flex_justify_content|text_color|title_color|background_color|typography_font_size|width|padding|margin)(_mobile|_tablet)?$/D',$key,$match),'Unsupported responsive setting.');
        $base=$match[1];
        if(str_ends_with($base,'color'))ensure(is_string($value)&&sanitize_hex_color($value),'Use hex colors.');
        elseif(in_array($base,['align','flex_direction','flex_justify_content'],true))ensure(in_array($value,['left','right','center','justify','start','end','row','column','space-between','flex-start','flex-end'],true),'Unsupported alignment.');
        else{
            ensure(is_array($value)&&in_array($value['unit']??'', ['px','%','em','rem','vw'],true),'Use an Elementor size object.');
            request_keys($value,'unit top right bottom left isLinked size');
            foreach($value as $k=>$v)if(!in_array($k,['unit','isLinked'],true))ensure(is_numeric($v)&&abs((float)$v)<=4000,'Size out of range.');
            if(isset($value['isLinked']))ensure(is_bool($value['isLinked']),'Use a boolean.');
        }
    }return $settings;
}
function renew_element_ids(&$item){
    $item['id']=node_id();
    if(isset($item['elements']))foreach($item['elements'] as &$child)renew_element_ids($child);
}
function layout_driver($name,$phase,$a){
    $GLOBALS['vbp_node_sequence']=0;$GLOBALS['vbp_node_seed']=$a['_seed']??'preview';
    if($name==='layout_guide'){
        return ['engines'=>layout_engines(),'library_blocks'=>block_libraries(),'example'=>['sections'=>[['type'=>'heading','text'=>'Our studio'],['type'=>'text','text'=>'Meet our team.'],['type'=>'button','text'=>'Contact','url'=>'/contact/'],['type'=>'divider'],['type'=>'image','image'=>12]]],
           'elementor_styles'=>['align_mobile'=>'center','title_color'=>'#253f32','typography_font_size_tablet'=>['unit'=>'px','size'=>22]],'positions'=>'Top-level node IDs for Elementor, zero-based block positions for Gutenberg.'];
    }
    if($name==='block_inventory'){
        $all=[];$filter=str($a,'search',100,false);
        foreach(\WP_Block_Type_Registry::get_instance()->get_all_registered() as $key=>$b)
            if($filter===''||stripos($key,$filter)!==false)$all[]=['name'=>$key,'title'=>$b->title,'attributes'=>array_keys($b->get_attributes()),'dynamic'=>$b->is_dynamic(),'supports'=>array_keys((array)$b->supports)];
        return ['total'=>count($all),'items'=>array_slice($all,($a['page']??1)*35-35,35)];
    }
    if(isset($a['_trash'])){
        $id=$a['_trash'];allow('delete_post',$id);$p=get_post($id);
        ensure($p&&$p->post_status==='draft'&&EMPTY_TRASH_DAYS>0,'Only drafts can be trashed.');
        if($phase==='plan')return work_plan('Undo design draft',draft_state($p),['trash'=>$id],false);
        ensure(wp_trash_post($id),'Unable to trash the draft.');return work_done('Draft moved to Trash.');
    }
    if(in_array($name,['design_page','figma_page','figma_outline','html_page','html_outline'],true)){
        $images=isset($a['images'])?data_object($a['images']):[];
        if(str_starts_with($name,'html_'))$data=html_import(str($a,'content',170000),$images);
        else{
            $data=data_object($a['data']);
            if($name!=='design_page')$data=figma_import($data,$images);
        }
        if(str_ends_with($name,'_outline'))return $data;
        ensure(empty($data['unmapped_images']),'Use html_outline and map each image to a local Media Library ID.');
        $engine=$a['engine'];ensure(in_array($engine,layout_engines(),true),'Choose an installed engine from layout_guide.');
        $title=sanitize_text_field(str($a,'title',220));$rows=design_sections($data);
        if($phase==='plan')return work_plan('Compose '.$engine.' page',null,['title'=>$title,'sections'=>$rows,'engine'=>$engine,'content'=>section_markup($rows,isset(block_libraries()[$engine])?$engine:'gutenberg')]);
        $id=draft_from_design($engine,$title,$rows);return work_done('Created draft #'.$id.' for '.$engine,[$name,['_trash'=>$id]],$id);
    }
    $id=num($a);$post=content_post($id);$engine=builder($id);$node=$a['node']??'';
    if($engine==='elementor'){[, $original]=builder_source($id);}
    elseif($engine==='beaver')$original=json_decode(json(get_post_meta($id,'_fl_builder_data',true)),true);
    elseif(in_array($engine,['classic','gutenberg'],true))$original=$post->post_content;
    else{ensure($name==='layout_inspect','Use the native builder for this document.');return ['editor'=>$engine,'source'=>$post->post_content];}
    if($name==='layout_inspect'){
        if($engine==='elementor')return read_query('builder_outline',['id'=>$id]);
        if($engine==='beaver'){
            $items=[];foreach($original as $item)$items[]=array_intersect_key($item,array_flip(['node','parent','type','position']))+['module'=>$item['settings']['type']??null,'fields'=>array_keys($item['settings']??[])];
            return ['editor'=>$engine,'nodes'=>$items];
        }
        return ['editor'=>$engine,'blocks'=>blocks_flat(parse_blocks($original))];
    }
    if(!function_exists('wp_check_post_lock'))require_once ABSPATH.'wp-admin/includes/post.php';
    ensure(!wp_check_post_lock($id),'An editor has this page open.');
    $new=$original;
    if(isset($a['_restore']))$new=$a['_restore'];
    elseif($name==='elementor_add_widget'){
        $slug=clean_slug($a);
        ensure($engine==='elementor'&&in_array($slug,supported_widgets(),true),'Choose a supported widget on an Elementor page.');
        $settings=static_controls(data_object($a['data']),elementor_widget($slug)->get_controls());
        $widget=['id'=>node_id(),'elType'=>'widget','widgetType'=>$slug,'settings'=>$settings,'elements'=>[]];
        ensure(insert_widget($new,$node,$widget)===1,'Choose one container or column.');
    }elseif($name==='library_block_text'){
        ensure($engine==='gutenberg','Select a Gutenberg page.');
        $new=library_replace($original,$a);
    }elseif($name==='layout_add'){
        $rows=design_sections(data_object($a['data']));
        if($engine==='elementor')$new[]=elementor_section($rows);
        elseif($engine==='beaver')$new+=beaver_section($rows,count(array_filter($new,static fn($n)=>$n['type']==='row')));
        else $new.="\n\n".section_markup($rows,'gutenberg');
    }elseif($name==='layout_field'){
        $field=str($a,'field',60);$value=str($a,'value',4000,false);
        ensure(!preg_match('/[\[\]{}<>]/',$value),'Use plain text.');
        if($engine==='beaver'){
            ensure(isset($new[$node]['settings'][$field])&&in_array($field,['text','heading','link','label','button_text'],true)&&in_array($new[$node]['settings']['type']??'',['rich-text','heading','button','callout','cta'],true),'Unsupported Beaver Builder field.');
            if($field==='link')ensure(preg_match('~^https?://~',$value),'Choose an absolute URL.');
            $new[$node]['settings'][$field]=sanitize_textarea_field($value);
        }elseif($engine==='elementor'){
            $list=[];$hits=0;nodes($new,$list,['node'=>$node,'field'=>$field,'value'=>$value],$hits);ensure($hits===1,'No unique matching field.');
        }else throw new \RuntimeException('Use edit_block for this editor.');
    }elseif($name==='layout_style'){
        ensure($engine==='elementor'&&elementor_patch($new,$node,elementor_style(data_object($a['data'])))===1,'Select a unique Elementor node.');
    }else{
        ensure(in_array($engine,['elementor','gutenberg'],true),'Choose a Gutenberg or Elementor page.');
        $elements=$engine==='elementor'?$original:array_values(array_filter(parse_blocks($original),static fn($b)=>$b['blockName']||trim($b['innerHTML'])!==''));
        $position=$a['position']??'0';
        ensure(ctype_digit($position)&&(int)$position<=count($elements),'Position outside the document.');
        if($name==='block_insert'){
            ensure($engine==='gutenberg','Select a block page.');
            $insert=markup(str($a,'content',90000));ensure(has_blocks($insert),'Serialized blocks required.');array_splice($elements,(int)$position,0,parse_blocks($insert));
        }else{
            $idx=$engine==='elementor'?array_search($node,array_column($elements,'id'),true):(ctype_digit($node)?(int)$node:false);
            ensure($idx!==false&&isset($elements[$idx]),'Select a valid top-level section.');
            $unit=$elements[$idx];
            if($name==='layout_duplicate'){
                if($engine==='elementor')renew_element_ids($unit);
                else foreach(blocks_flat([$unit]) as $b)ensure(str_starts_with($b['type'],'core/'),'Duplicating library blocks could reuse a style ID. Add a fresh block instead.');
                array_splice($elements,$idx+1,0,[$unit]);
            }else{
                array_splice($elements,$idx,1);
                if($name==='layout_move')array_splice($elements,(int)$position,0,[$unit]);
            }
        }
        ensure(count($elements)>0,'Keep one section.');$new=$engine==='elementor'?$elements:implode("\n\n",array_map('serialize_block',$elements));
    }
    if($phase==='plan')return work_plan('Update '.$engine.' layout #'.$id,['status'=>$post->post_status,'layout'=>$original],['status'=>$post->post_status,'layout'=>$new]);
    if($engine==='elementor')write_elementor($id,$new);
    elseif($engine==='beaver')write_beaver($id,$new);
    else checked(wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$new]),true));
    return work_done('Saved layout #'.$id,[$name,['id'=>$id,'_restore'=>$original]],$id);
}
