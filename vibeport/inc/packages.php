<?php
namespace VibePort;
defined('ABSPATH') || exit;

// Export only. All paths and executable scaffolding are controlled here, never by the client.
function package_files($kind,$a){
    $title=sanitize_text_field(str($a,'title',90));
    $slug=str($a,'slug',45);
    ensure(preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D',$slug)&&$title!==''&&!str_contains($title,'*/'),'Use a name and a lowercase slug with optional hyphens.');
    $prefix='vp-'.$slug;
    $content=markup(str($a,'content',70000));ensure(trim($content)!=='','Add visible content.');
    if($kind==='shortcode_plugin'){
        ensure(!has_blocks($content)&&!str_contains($content,'<?'),'Supply static HTML only, without Gutenberg comments.');
        $tag=str_replace('-','_',$prefix);
        $code="<?php\n/**\n * Plugin Name: ".$title."\n * Description: Displays the [".$tag."] shortcode.\n * Version: 1.0.0\n * License: GPL-2.0-or-later\n */\ndefined('ABSPATH') || exit;\n\n";
        $code.="add_action('init', static function () {\n    if (!shortcode_exists('".$tag."')) {\n        add_shortcode('".$tag."', static function () {\n            return wp_kses_post(".var_export($content,true).");\n        });\n    }\n});\n";
        return ['slug'=>$prefix,'name'=>$title,'content'=>$content,'files'=>[$prefix.'.php'=>$code,'README.txt'=>"Install on staging first. Insert [".$tag."] in a Shortcode block. The block returns static HTML only.\n"]];
    }
    ensure($kind==='block_theme','Unknown project format.');
    $accent=sanitize_hex_color(str($a,'accent',7,false)?:'#165b49');ensure($accent,'Choose a hex accent color.');
    ensure(has_blocks($content),'Supply serialized Gutenberg blocks for the homepage.');
    $css=guard_css(str($a,'css',30000,false));
    $config=['version'=>2,'settings'=>['appearanceTools'=>true,'layout'=>['contentSize'=>'720px','wideSize'=>'1160px'],
        'color'=>['palette'=>[['slug'=>'ink','name'=>'Ink','color'=>'#142521'],['slug'=>'paper','name'=>'Paper','color'=>'#fcfcfa'],['slug'=>'accent','name'=>'Accent','color'=>$accent]]]],
        'styles'=>['color'=>['text'=>'#142521','background'=>'#fcfcfa'],'typography'=>['fontFamily'=>'system-ui, sans-serif','lineHeight'=>'1.6'],
            'spacing'=>['padding'=>['left'=>'5vw','right'=>'5vw'],'blockGap'=>'1.5rem'],'elements'=>['link'=>['color'=>['text'=>$accent]],'button'=>['color'=>['background'=>$accent,'text'=>'#ffffff']]],'css'=>$css],
        'templateParts'=>[['name'=>'header','area'=>'header','title'=>'Header'],['name'=>'footer','area'=>'footer','title'=>'Footer']]];
    $start="<!-- wp:template-part {\"slug\":\"header\",\"tagName\":\"header\"} /-->\n<!-- wp:group {\"tagName\":\"main\",\"layout\":{\"type\":\"constrained\"}} -->\n<main class=\"wp-block-group\">";
    $end="</main>\n<!-- /wp:group -->\n<!-- wp:template-part {\"slug\":\"footer\",\"tagName\":\"footer\"} /-->\n";
    $single=$start.'<!-- wp:post-title {"level":1} /--><!-- wp:post-content {"layout":{"type":"constrained"}} /-->'.$end;
    $archive=$start.'<!-- wp:query {"query":{"inherit":true}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- wp:post-excerpt /--><!-- /wp:post-template --><!-- wp:query-pagination --><!-- wp:query-pagination-previous /--><!-- wp:query-pagination-next /--><!-- /wp:query-pagination --></div><!-- /wp:query -->'.$end;
    return ['slug'=>$prefix,'name'=>$title,'content'=>$content,'files'=>[
        'style.css'=>"/*\nTheme Name: ".$title."\nVersion: 1.0.0\nRequires at least: 6.5\nLicense: GPL-2.0-or-later\n*/\n",
        'theme.json'=>pretty($config),'templates/index.html'=>$archive,'templates/front-page.html'=>$start.$content.$end,
        'templates/page.html'=>$single,'templates/single.html'=>$single,
        'parts/header.html'=>'<!-- wp:group {"layout":{"type":"flex","justifyContent":"space-between"}} --><div class="wp-block-group"><!-- wp:site-title {"level":0} /--><!-- wp:navigation {"overlayMenu":"mobile"} /--></div><!-- /wp:group -->',
        'parts/footer.html'=>'<!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity"/><!-- /wp:separator --><!-- wp:site-title {"level":0} /--><!-- wp:site-tagline /-->']];
}
function build_zip($package){
    require_once ABSPATH.'wp-admin/includes/file.php';
    $tmp=wp_tempnam('vibeport-project.zip');
    ensure($tmp,'Temporary storage unavailable.');
    try{
        $entries=[];
        require_once ABSPATH.'wp-admin/includes/class-pclzip.php';
        foreach($package['files'] as $path=>$content){
            ensure(preg_match('~^[a-z0-9-]+(?:/[a-z0-9-]+)?\.(php|css|html|json|txt)$~iD',$path)&&!str_contains($path,'..'),'Invalid package member.');
            $entries[]=[PCLZIP_ATT_FILE_NAME=>$package['slug'].'/'.$path,PCLZIP_ATT_FILE_CONTENT=>$content];
        }
        $archive=new \PclZip($tmp);ensure($archive->create($entries)!==0,'Unable to create ZIP.');
        $data=file_get_contents($tmp);ensure($data&&str_starts_with($data,'PK'),'Could not read ZIP.');return $data;
    }finally{if(file_exists($tmp))wp_delete_file($tmp);}
}
function export_project($id){
    require_admin();$job=read_change($id);
    ensure($job['kind']==='package'&&in_array($job['state'],['pending','archived'],true),'Only open or archived packages are available.');
    $p=$job['after'];$data=build_zip($p);
    log_action('Exported ZIP',$job['label']);nocache_headers();
    header('Content-Type: application/zip');header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="'.sanitize_file_name($p['slug']).'.zip"');
    echo $data;exit;
}
