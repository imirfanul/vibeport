<?php
namespace VibePort;
defined('ABSPATH') || exit;
function project_specs(){
    $s=[];
    foreach([
        'theme_drafts'=>['List independent draft themes and preview links.','',false],
        'clone_theme'=>['Create an inactive copy of the current theme under a new lowercase slug.','slug',true],
        'classic_theme'=>['Create an inactive classic theme starter.','slug title',true],
        'draft_files'=>['List editable sources in one draft.','slug',false],
        'draft_read'=>['Read a draft file or inspect a file before editing.','slug path',false],
        'draft_find'=>['Find literal text in draft source files.','slug search',false],
        'draft_outline'=>['List declarations, selectors and block structure in a draft file.','slug path',false],
        'draft_write'=>['Set a draft file. PHP editing requires Software maintenance and the native file editor.','slug path content',true],
        'draft_append'=>['Append to a draft file.','slug path content',true],
        'draft_replace'=>['Replace exactly one source fragment in a theme draft.','slug path find replace',true],
        'draft_remove'=>['Remove a nonessential draft asset.','slug path',true],
        'activate_draft'=>['Publish a whole draft using the WordPress theme switcher. Keep the previous theme installed for undo.','slug',true],
        'restore_theme'=>['Switch back to the theme that was active before a draft.','slug',true],
        'delete_draft'=>['Permanently delete an inactive workspace theme.','slug',true],
    ] as $name=>[$label,$args,$write])$s[$name]=['Theme projects',$label,$args,'projects',$write,'theme_driver'];
    foreach([
        'directory_plugin'=>['Look up a plugin in the WordPress.org directory.','slug',false],
        'directory_theme'=>['Look up a theme in the WordPress.org directory.','slug',false],
        'install_plugin'=>['Install a WordPress.org plugin without activating it.','slug',true],
        'activate_plugin'=>['Activate an installed plugin by slug.','slug',true],
        'deactivate_plugin'=>['Deactivate a single-site plugin.','slug',true],
        'update_plugin'=>['Update an installed plugin to the offered release.','slug',true],
        'install_theme'=>['Install a WordPress.org theme without switching themes.','slug',true],
        'update_theme'=>['Upgrade an installed theme to the offered release.','slug',true],
        'check_updates'=>['Manually refresh WordPress core, theme and plugin update information.','',true],
        'update_wordpress'=>['Apply an offered minor WordPress core update. Back up first.','',true],
        'flush_cache'=>['Purge the current WordPress object cache.','',true],
    ] as $name=>[$label,$args,$write])$s[$name]=['Software',$label,$args,'software',$write,'software_driver'];
    return $s;
}
function clean_slug($args){
    $slug=str($args,'slug',70);
    ensure(preg_match('/^[a-z0-9][a-z0-9_-]*$/D',$slug),'Use a lowercase slug without paths.');return $slug;
}
function project_root($slug){
    $allowed=opt('drafts');ensure(isset($allowed[$slug]),'Choose a VibePort theme draft.');
    $root=realpath(get_theme_root());$dir=$root.'/'.$slug;
    ensure($root&&is_dir($dir)&&!is_link($dir)&&realpath($dir)===$dir,'Theme directory unavailable.');return $dir;
}
function project_index($root,$all=false){
    $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST);
    $out=[];$bytes=0;
    foreach($it as $f){
        ensure(!$f->isLink()&&$it->getDepth()<18,'Linked or deeply nested themes are unsupported.');
        if(!$f->isFile())continue;
        $rel=str_replace('\\','/',substr($f->getPathname(),strlen($root)+1));
        if(!$all&&!project_path_ok($rel))continue;
        if(!$all&&str_ends_with($rel,'.php')&&empty(config()['software']))continue;
        $bytes+=$f->getSize();ensure(count($out)<6500&&$bytes<150000000,'Theme too large for direct editing.');
        $out[$rel]=['size'=>$f->getSize(),'version'=>hash_file('sha256',$f->getPathname())];
    }
    ksort($out);return $out;
}
function project_path_ok($rel){
    return preg_match('~^(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+(?:[.][a-zA-Z0-9_-]+)*[.](?:css|html|js|json|php)$~D',$rel)
        &&!preg_match('~(?:^|/)(?:vendor|node_modules|cache|backups?)/|secret|token|credential|config\.php|password|composer|package(-lock)?\.json~i',$rel);
}
function draft_content($root,$path){
    ensure(project_path_ok($path),'Unsupported source path.');
    $file=$root.'/'.$path;
    ensure(!is_link($file)&&realpath(dirname($file))===dirname($file),'Choose an existing subdirectory without symbolic links.');
    if(str_ends_with($file,'.php'))ensure(!empty(config()['software']),'PHP files require Software maintenance.');
    if(!file_exists($file))return null;
    ensure(is_file($file)&&realpath($file)===$file&&filesize($file)<=175000,'File too large or unavailable.');
    $value=file_get_contents($file);ensure(is_string($value)&&!str_contains($value,"\0"),'Use a text source file.');
    return $value;
}
function theme_driver($name,$phase,$a){
    allow('edit_themes');allow('switch_themes');
    $drafts=opt('drafts');
    if($name==='theme_drafts'){
        foreach($drafts as $key=>&$row){
            $row['preview']=add_query_arg('wp_theme_preview',$key,home_url('/'));
            $row['active']=get_stylesheet()===$key;
        }return $drafts;
    }
    $slug=clean_slug($a);$active=get_stylesheet();
    require_once ABSPATH.'wp-admin/includes/file.php';
    require_once ABSPATH.'wp-admin/includes/theme.php';
    if(in_array($name,['clone_theme','classic_theme'],true)){
        allow('install_themes');
        $base=realpath(get_theme_root());$dest=$base.'/'.$slug;
        ensure($base&&!file_exists($dest)&&!is_link($dest)&&is_writable($base)&&!isset($drafts[$slug]),'Choose an unused theme slug and a writable theme directory.');
        $from=realpath(get_stylesheet_directory());$classic=$name==='classic_theme';
        $title=$classic?sanitize_text_field(str($a,'title',90)):'Draft · '.$slug;
        ensure($title!==''&&!str_contains($title,'*/'),'Invalid theme name.');
        $info=['name'=>$title,'parent'=>$classic?null:$active,'source_version'=>$classic?'starter':digest(project_index($from,true))];
        if($phase==='plan')return work_plan('Create inactive theme '.$slug,null,$info,false);
        ensure(mkdir($dest,0755),'Unable to create theme directory.');
        try{
            if($classic){
                $files=['style.css'=>"/*\nTheme Name: ".$title."\nVersion: 1.0.0\n*/\nbody{max-width:72rem;margin:4rem auto;padding:0 6vw;font:1rem/1.65 system-ui;color:#183b32}a{color:#056252}img{max-width:100%;height:auto}",
                    'functions.php'=>"<?php\ndefined('ABSPATH') || exit;\nadd_action('after_setup_theme',static function(){add_theme_support('title-tag');add_theme_support('post-thumbnails');});\nadd_action('wp_enqueue_scripts',static function(){wp_enqueue_style('vp-classic',get_stylesheet_uri());});",
                    'index.php'=>'<?php defined("ABSPATH") || exit; ?><!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo("charset"); ?>"><meta name="viewport" content="width=device-width,initial-scale=1"><?php wp_head(); ?></head><body <?php body_class(); ?>><?php wp_body_open(); ?><header><a href="<?php echo esc_url(home_url("/")); ?>"><?php bloginfo("name"); ?></a></header><main><?php while(have_posts()){the_post(); ?><article><h1><?php the_title(); ?></h1><?php the_content(); ?></article><?php } the_posts_navigation(); ?></main><?php wp_footer(); ?></body></html>'];
                foreach($files as $path=>$file)ensure(file_put_contents($dest.'/'.$path,$file)===strlen($file),'Could not create starter file.');
            }else{
                ensure(get_filesystem_method([], $base)==='direct'&&WP_Filesystem(),'Direct filesystem access required.');
                checked(copy_dir($from,$dest,['.git','.svn','.env']));
                $s=file_get_contents($dest.'/style.css');$s=preg_replace('/^([ \t*]*Theme Name:[ \t]*).*$/mi','$1'.$title,$s,1);
                ensure(file_put_contents($dest.'/style.css',$s)!==false,'Could not label draft.');
            }
            wp_clean_themes_cache();$theme=wp_get_theme($slug);
            ensure($theme->exists()&&!$theme->errors(),'WordPress did not recognize the new theme.');
            $drafts[$slug]=$info+['created'=>time()];ensure(put('drafts',$drafts),'Could not register draft.');
        }catch(\Throwable $e){
            require_once ABSPATH.'wp-admin/includes/class-wp-filesystem-base.php';
            require_once ABSPATH.'wp-admin/includes/class-wp-filesystem-direct.php';
            (new \WP_Filesystem_Direct(null))->delete($dest,true);throw $e;
        }
        return work_done('Created '.$slug.'. Preview while signed into WordPress at '.add_query_arg('wp_theme_preview',$slug,home_url('/')),null,$slug);
    }
    if(in_array($name,['activate_draft','restore_theme'],true)){
        $restore=$name==='restore_theme';$root=project_root($slug);
        $target=$restore?($drafts[$slug]['previous']??''):$slug;
        ensure($target&&$active!==$target&&(!$restore||$active===$slug),'Invalid switch or restore target.');
        $theme=wp_get_theme($target);ensure($theme->exists()&&!$theme->errors()&&$theme->is_allowed(),'This theme cannot be activated.');
        if($phase==='plan')return work_plan('Switch site theme',['theme'=>$active,'version'=>digest(project_index(get_stylesheet_directory(),true))],['theme'=>$target,'version'=>digest(project_index($theme->get_stylesheet_directory(),true))]);
        if(!$restore){$drafts[$slug]['previous']=$active;put('drafts',$drafts);}
        switch_theme($target);ensure(get_stylesheet()===$target,'Theme switch failed.');
        return work_done('Active theme is '.$target,[$restore?'activate_draft':'restore_theme',['slug'=>$slug]],$target);
    }
    $root=project_root($slug);
    if($name==='draft_files')return project_index($root);
    if($name==='draft_find'){
        $needle=str($a,'search',140);$results=[];$budget=3000000;
        foreach(project_index($root) as $path=>$info){
            if($info['size']>175000||($budget-=$info['size'])<0)continue;
            foreach(explode("\n",draft_content($root,$path)) as $n=>$line)if(stripos($line,$needle)!==false){
                $results[]=['file'=>$path,'line'=>$n+1,'text'=>cut($line,240)];if(count($results)>=70)break 2;
            }
        }return $results;
    }
    ensure(!in_array($slug,[$active,get_template()],true),'Edit or remove only inactive drafts.');
    if($name==='delete_draft'){
        allow('delete_themes');$stamp=digest(project_index($root,true));
        foreach(wp_get_themes() as $theme)ensure($theme->get_stylesheet()===$slug||$theme->get_template()!==$slug,'An installed child theme depends on this theme.');
        if($phase==='plan')return work_plan('Permanently delete draft '.$slug,['theme'=>$slug,'version'=>$stamp],['delete'=>true],false);
        ensure(get_filesystem_method([],dirname($root))==='direct'&&WP_Filesystem(),'Direct access required.');
        ensure(checked(delete_theme($slug))&&!file_exists($root),'Deletion failed.');unset($drafts[$slug]);put('drafts',$drafts);
        return work_done('Removed inactive theme '.$slug);
    }
    $path=str($a,'path',200);$old=draft_content($root,$path);$ext=pathinfo($path,PATHINFO_EXTENSION);
    if($name==='draft_read'){ensure($old!==null,'File missing.');return ['path'=>$path,'text'=>$old];}
    if($name==='draft_outline'){
        ensure($old!==null,'File missing.');$out=[];
        foreach(explode("\n",$old) as $i=>$line)if(preg_match('/\b(class|function|const|interface|trait|namespace|import|export)\s+|<!-- wp:|^[.#!@a-zA-Z].*\{/',trim($line)))$out[]=['line'=>$i+1,'text'=>cut(trim($line),150)];
        return array_slice($out,0,200);
    }
    $remove=$name==='draft_remove';
    if($remove)ensure($old!==null&&!in_array($path,['style.css','index.php','theme.json','templates/index.html'],true)&&$ext!=='php','Cannot remove this source.');
    if(in_array($name,['draft_replace','draft_append'],true))ensure($old!==null,'Choose an existing file.');
    $next=$remove?null:($name==='draft_replace'?replace_once($old,str($a,'find',32000),str($a,'replace',72000,false)):($name==='draft_append'?$old:'').str($a,'content',150000,false));
    ensure($old!==$next&&strlen((string)$next)<175000,'No change or oversized file.');
    if($ext==='php'){
        ensure($old!==null&&str_starts_with($next,'<?php')&&function_exists('token_get_all'),'Use an existing PHP source with a PHP opening tag.');
        try{token_get_all($next,TOKEN_PARSE);}catch(\ParseError $e){throw new \RuntimeException('Invalid PHP syntax on line '.$e->getLine());}
    }else ensure(!str_contains((string)$next,'<?'),'No embedded server code.');
    if($next!==null&&$ext==='json'){json_decode($next);ensure(json_last_error()===JSON_ERROR_NONE,'Invalid JSON.');}
    if($path==='style.css')ensure(preg_match('/Theme Name:\s*\S/i',$next),'The theme name header is required.');
    if($phase==='plan')return work_plan('Draft '.$slug.' · '.$path,['source'=>$old],['source'=>$next]);
    $file=$root.'/'.$path;
    if($ext==='php'){
        checked(wp_edit_theme_plugin_file(['theme'=>$slug,'file'=>$path,'newcontent'=>$next,'nonce'=>wp_create_nonce('edit-theme_'.$slug.'_'.$path)]));
    }elseif($remove)ensure(unlink($file),'Cannot remove file.');
    else{
        $tmp=tempnam(dirname($file),'.vpd');
        ensure($tmp&&dirname($tmp)===dirname($file),'Cannot create local temporary file.');
        try{ensure(file_put_contents($tmp,$next,LOCK_EX)===strlen($next)&&chmod($tmp,0644)&&rename($tmp,$file),'Could not write theme asset.');}
        finally{if(file_exists($tmp))unlink($tmp);}
    }
    clearstatcache();wp_clean_themes_cache();ensure(draft_content($root,$path)===$next,'Theme source read-back failed.');
    $undo=['slug'=>$slug,'path'=>$path];if($old!==null)$undo['content']=$old;
    return work_done('Draft updated. Preview at '.add_query_arg('wp_theme_preview',$slug,home_url('/')),[$old===null?'draft_remove':'draft_write',$undo]);
}
function software_driver($name,$phase,$args){
    ensure(!is_multisite(),'Use individual WordPress installs for software changes.');
    foreach(['file','update','plugin','theme','class-wp-upgrader'] as $lib)require_once ABSPATH.'wp-admin/includes/'.$lib.'.php';
    $slug=isset($args['slug'])?clean_slug($args):'';
    $plugin=str_ends_with($name,'plugin');
    $kind=$plugin?'plugin':'theme';
    ensure($slug!=='vibeport','Manage VibePort through the WordPress dashboard.');
    if($name==='flush_cache'){
        allow('manage_options');if($phase==='plan')return work_plan('Flush WordPress cache',null,['flush'=>true],false);
        ensure(wp_cache_flush(),'Cache could not be flushed.');return work_done('Flushed object cache.');
    }
    if($name==='check_updates'){
        allow('update_core');if($phase==='plan')return work_plan('Refresh update checks',null,['update_checks'=>true],false);
        wp_version_check([],true);wp_update_plugins();wp_update_themes();return work_done('Ran native update checks. See Updates in WordPress.');
    }
    if(str_starts_with($name,'directory_')||str_starts_with($name,'install_')){
        allow('install_'.$kind.'s');$api=$plugin?'plugins_api':'themes_api';
        $info=checked($api($kind.'_information',['slug'=>$slug,'fields'=>['sections'=>false,'short_description'=>true]]));
        ensure(is_object($info)&&$info->slug===$slug&&wp_parse_url($info->download_link,PHP_URL_HOST)==='downloads.wordpress.org'&&str_starts_with($info->download_link,'https://'),'Use the official directory.');
        $out=['slug'=>$slug,'name'=>plain($info->name),'version'=>$info->version,'requires_php'=>$info->requires_php??'','requires'=>$info->requires??''];
        if($phase==='read')return $out;
        if($phase==='plan')return work_plan('Install '.$kind.' '.$slug,null,$out,false);
    }
    if($plugin&&!str_starts_with($name,'install_')){
        $files=array_values(array_filter(array_keys(get_plugins()),static fn($f)=>dirname($f)===$slug||$f===$slug.'.php'));
        ensure(count($files)===1,'No unique installed plugin matches that slug.');
        $file=$files[0];$active=is_plugin_active($file);$version=get_plugins()[$file]['Version'];
        if(in_array($name,['activate_plugin','deactivate_plugin'],true)){
            allow('activate_plugin',$file);$enable=$name==='activate_plugin';
            ensure($active!==$enable,'Plugin is already in that state.');
            if($phase==='plan')return work_plan('Plugin '.$file,['enabled'=>$active,'version'=>$version],['enabled'=>$enable]);
            if($enable)checked(activate_plugin($file));else deactivate_plugins($file);
            ensure(is_plugin_active($file)===$enable,'Activation state did not change.');
            return work_done('Verified plugin state for '.$slug,[$enable?'deactivate_plugin':'activate_plugin',['slug'=>$slug]]);
        }
    }
    if($name==='update_wordpress'){
        allow('update_core');global $wp_version;
        $offer=find_core_update((string)($args['version']??''),get_locale());
        foreach(get_core_updates()?:[] as $u)if($u->response==='upgrade'&&version_compare($u->current,$wp_version,'>')&&implode('.',array_slice(explode('.',$u->current),0,2))===implode('.',array_slice(explode('.',$wp_version),0,2))){$offer=$u;break;}
        ensure(!empty($offer)&&$offer->response==='upgrade','No eligible minor update is available.');
        if($phase==='plan')return work_plan('Update WordPress',['version'=>$wp_version],['version'=>$offer->current],false);
    }elseif(str_starts_with($name,'update_')){
        allow('update_'.$kind.'s');$item=$plugin?$file:$slug;
        $offer=(array)(get_site_transient('update_'.$kind.'s')->response[$item]??[]);
        ensure(!empty($offer['new_version'])&&!empty($offer['package'])&&wp_parse_url($offer['package'],PHP_URL_HOST)==='downloads.wordpress.org'&&str_starts_with($offer['package'],'https://'),'Check for an official directory update first.');
        if($phase==='plan')return work_plan('Update '.$slug,['version'=>$plugin?$version:wp_get_theme($slug)->get('Version')],['version'=>$offer['new_version']],false);
    }
    ensure(wp_is_file_mod_allowed('vibeport')&&get_filesystem_method()==='direct'&&WP_Filesystem(),'Direct filesystem access is required.');
    $skin=new \Automatic_Upgrader_Skin();
    if($name==='update_wordpress')$result=(new \Core_Upgrader($skin))->upgrade($offer);
    else{
        $up=$plugin?new \Plugin_Upgrader($skin):new \Theme_Upgrader($skin);
        $result=str_starts_with($name,'install_')?$up->install($info->download_link):$up->upgrade($item);
    }
    ensure(checked($result),'Upgrader did not confirm completion. Check the native dashboard.');
    if($name==='update_wordpress')return work_done('WordPress updater finished. Verify Site Health.');
    wp_clean_themes_cache();wp_clean_plugins_cache();
    if($plugin){$matches=array_filter(get_plugins(),static fn($p)=>dirname($p)===$slug||$p===$slug.'.php',ARRAY_FILTER_USE_KEY);$actual=array_values($matches)[0]['Version']??'';}
    else $actual=wp_get_theme($slug)->get('Version');
    ensure($actual===($info->version??$offer['new_version']),'Installed version differs from the offer.');
    return work_done('Verified '.$slug.' '.$actual);
}
