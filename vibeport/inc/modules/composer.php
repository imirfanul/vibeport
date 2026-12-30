<?php
namespace VibePort;
defined('ABSPATH') || exit;

// Generate only the static shapes that the corresponding block editor can deserialize.
function block_libraries(){
    $mapping=['kadence'=>['heading'=>'kadence/advancedheading'],
              'generateblocks'=>['heading'=>'generateblocks/headline','text'=>'generateblocks/text'],
              'greenshift'=>['heading'=>'greenshift-blocks/heading','text'=>'greenshift-blocks/text'],
              'spectra'=>['heading'=>'uagb/advanced-heading']];
    $registry=\WP_Block_Type_Registry::get_instance();
    foreach($mapping as $key=>$types){
        foreach($types as $kind=>$type){
            if(!$registry->is_registered($type)&&!($key==='spectra'&&defined('UAGB_FILE')))unset($mapping[$key][$kind]);
        }
    }
    return array_filter($mapping);
}
function library_markup($engine,$rows){
    $map=block_libraries()[$engine]??[];ensure($map,'Activate the requested block library first.');
    $out=[];
    foreach($rows as $row){
        $name=$map[$row['type']]??null;
        if(!$name){$out[]=section_markup([$row],'gutenberg');continue;}
        $id=node_id();$t=esc_html($row['text']);
        [$attrs,$html]=match($name){
            'generateblocks/text'=>[['uniqueId'=>$id,'tagName'=>'p'],'<p class="gb-text">'.$t.'</p>'],
            'generateblocks/headline'=>[['uniqueId'=>$id],'<h2 class="gb-headline gb-headline-'.$id.' gb-headline-text">'.$t.'</h2>'],
            'kadence/advancedheading'=>[['uniqueID'=>$id],'<h2 class="kt-adv-heading'.$id.' wp-block-kadence-advancedheading" data-kb-block="kb-adv-heading'.$id.'">'.$t.'</h2>'],
            'greenshift-blocks/heading'=>[['id'=>$id,'text'=>$t,'headingContent'=>$t],'<h2 id="gspb_heading-id-'.$id.'" class="gspb_heading gspb_heading-id-'.$id.' ">'.$t.'</h2>'],
            'greenshift-blocks/text'=>[['id'=>$id,'text'=>$t,'textContent'=>$t],'<div id="gspb_text-id-'.$id.'" class="gspb_text gspb_text-id-'.$id.' ">'.$t.'</div>'],
            'uagb/advanced-heading'=>[['block_id'=>$id],'<div class="wp-block-uagb-advanced-heading uagb-block-'.$id.'"><h2 class="uagb-heading-text">'.$t.'</h2></div>']
        };
        $out[]=get_comment_delimited_block_content($name,$attrs,"\n".$html."\n");
    }
    return implode("\n\n",$out);
}
function library_replace($original,$a){
    $path=str($a,'path',90);
    ensure(preg_match('/^\d{1,5}(\.\d{1,5}){0,20}$/D',$path),'Choose a dot-separated path from block_outline.');
    $find=str($a,'find',1000);$replace=str($a,'replace',5000);
    ensure(!preg_match('/[<>\[\]{}]|[\x00-\x1f]/',$replace.$find),'Use a single line of plain text.');
    $want=esc_html($find);$replacement=esc_html($replace);
    $tree=parse_blocks($original);$list=&$tree;
    foreach(explode('.',$path) as $segment){
        $idx=(int)$segment;
        ensure(isset($list[$idx]['blockName']),'This block path has changed.');
        $node=&$list[$idx];$list=&$node['innerBlocks'];
    }
    $supported=array_merge([], ...array_values(array_map('array_values',block_libraries())));
    ensure(in_array($node['blockName'],$supported,true)&&!$node['innerBlocks']&&empty($node['attrs']['metadata']['bindings']),'Select a supported static library heading or text block.');
    $hits=0;
    $patch=static function($s,&$matches)use($want,$replacement){
        $parts=wp_html_split($s);
        foreach($parts as $i=>$part)if($i%2===0){
            $parts[$i]=str_replace($want,$replacement,$part,$n);
            $matches+=$n;
        }
        return implode('',$parts);
    };
    foreach($node['innerContent'] as &$fragment)$fragment=$patch($fragment,$hits);
    unset($fragment);ensure($hits===1,'Choose a unique visible phrase within a single text node.');
    $node['innerHTML']=implode('',$node['innerContent']);
    foreach(['text','textContent','headingContent','content','headingTitle','headingDesc'] as $key){
        if(!isset($node['attrs'][$key])||!is_string($node['attrs'][$key]))continue;
        $cnt=0;$node['attrs'][$key]=$patch($node['attrs'][$key],$cnt);ensure($cnt<=1,'Ambiguous block attribute.');
    }
    return serialize_blocks($tree);
}

// Extract semantic content without fetching URLs, rendering templates or carrying scripts into WordPress.
function html_import($html,$images=[]){
    ensure(class_exists('DOMDocument'),'Enable PHP DOM to import HTML.');
    ensure(!preg_match('/<!ENTITY|<\?/i',$html),'Unsupported document type.');
    $doc=new \DOMDocument();
    $ok=$doc->loadHTML('<html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    ensure($ok,'HTML could not be read.');
    $sections=[];$missing=[];$count=0;
    $walker=function($n,$depth)use(&$walker,&$sections,&$missing,&$count,$images){
        ensure($depth<60&&++$count<6000,'Choose a smaller HTML fragment.');
        if($n->nodeType===XML_TEXT_NODE){
            $v=trim(preg_replace('/\s+/u',' ',$n->textContent));
            if($v!=='')$sections[]=['type'=>'text','text'=>$v];return;
        }
        if($n->nodeType!==XML_ELEMENT_NODE)return;
        $tag=strtolower($n->tagName);
        if(in_array($tag,['script','style','svg','noscript','object','iframe','embed','form','template','head','canvas','title','meta','link'],true)||$n->hasAttribute('hidden'))return;
        if($tag==='img'){
            $src=$n->getAttribute('src');
            if(isset($images[$src]))$sections[]=['type'=>'image','image'=>$images[$src]];
            elseif($src!=='')$missing[]=cut($src,500);
            return;
        }
        if($tag==='hr'){$sections[]=['type'=>'divider'];return;}
        if($tag==='a'&&preg_match('~^(?:https?://|/(?!/)|#)~iD',$n->getAttribute('href'))&&trim($n->textContent)!==''){
            $sections[]=['type'=>'button','text'=>trim($n->textContent),'url'=>$n->getAttribute('href')];return;
        }
        if(in_array($tag,['p','li','h1','h2','h3','h4','h5','h6','blockquote','figcaption','pre'],true)
            &&!$n->getElementsByTagName('a')->length&&!$n->getElementsByTagName('img')->length
            &&!$n->getElementsByTagName('script')->length&&!$n->getElementsByTagName('style')->length){
            if(trim($n->textContent)!=='')$sections[]=['type'=>$tag[0]==='h'?'heading':'text','text'=>trim($n->textContent)];return;
        }
        foreach($n->childNodes as $child)$walker($child,$depth+1);
    };
    $walker($doc->documentElement,0);
    return ['sections'=>$sections,'unmapped_images'=>array_values(array_unique($missing))];
}
