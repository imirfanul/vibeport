<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

final class Discovery {
    public const FILE_LIMIT=3000;
    public const MAX_FILE_BYTES=524288;
    private const DIR_LIMIT=6000;
    private const SKIP=['vendor','node_modules','.git','tests','test','cache','uploads','dist','build','languages'];
    public static function collect(): array {
        $roots=[]; $files=[]; $skips=[]; $seen=[]; $visited=0; $entries=0; $limited=false;
        $addRoot=static function(string $path,string $label) use (&$roots) {
            if (is_link($path)) return;
            $real=realpath($path);
            if (!$real) return;
            $roots[]=['path'=>$real,'label'=>$label];
        };
        foreach (array_unique([get_stylesheet_directory(),get_template_directory()]) as $dir) {
            $addRoot($dir,'themes/'.basename($dir));
        }
        $plugins=(array)get_option('active_plugins',[]);
        if (is_multisite()) $plugins=array_merge($plugins,array_keys((array)get_site_option('active_sitewide_plugins',[])));
        foreach (array_unique($plugins) as $plugin) {
            if (strpos($plugin,'..')!==false || strpos($plugin,'\\')!==false || str_starts_with($plugin,'/')) continue;
            $dir=dirname($plugin);
            $path=WP_PLUGIN_DIR.'/'.($dir==='.'?$plugin:$dir);
            $real=realpath($path);
            if (!$real || $real===realpath(\VibePort\BASE) || !str_starts_with($real,realpath(WP_PLUGIN_DIR).DIRECTORY_SEPARATOR)) continue;
            $addRoot($path,'plugins/'.($dir==='.'?$plugin:$dir));
        }
        if (defined('WPMU_PLUGIN_DIR') && is_dir(WPMU_PLUGIN_DIR)) $addRoot(WPMU_PLUGIN_DIR,'mu-plugins');
        $bump=static function(string $key) use (&$skips) { $skips[$key]=($skips[$key]??0)+1; };
        foreach ($roots as $root) {
            $stack=[[$root['path'],$root['label']]];
            while ($stack) {
                if (count($files)>=self::FILE_LIMIT || $visited>=self::DIR_LIMIT) { $limited=true; break 2; }
                [$path,$label]=array_pop($stack); $visited++;
                if (is_link($path)) { $bump('symlink'); continue; }
                $real=realpath($path);
                if (!$real || ($real!==$root['path'] && !str_starts_with($real,$root['path'].DIRECTORY_SEPARATOR))) { $bump('unavailable'); continue; }
                if (isset($seen[$real])) continue;
                $seen[$real]=true;
                if (is_dir($real)) {
                    if (in_array(strtolower(basename($real)),self::SKIP,true)) { $bump('excluded_directory'); continue; }
                    if (!is_readable($real)) { $bump('unreadable'); continue; }
                    $dir=@opendir($real);
                    if (!$dir) { $bump('unreadable'); continue; }
                    while (($entry=readdir($dir))!==false) {
                        if ($entry==='.' || $entry==='..') continue;
                        if (++$entries>30000) { $limited=true; closedir($dir); break 3; }
                        if (count($stack)+$visited>=self::DIR_LIMIT) { $limited=true; break; }
                        // Only recurse directories and index PHP files.
                        $child=$real.DIRECTORY_SEPARATOR.$entry;
                        if (is_link($child)) { $bump('symlink'); continue; }
                        if (is_dir($child) || strtolower(pathinfo($entry,PATHINFO_EXTENSION))==='php') $stack[]=[$child,$label.'/'.$entry];
                    }
                    closedir($dir);
                    continue;
                }
                if (strtolower(pathinfo($real,PATHINFO_EXTENSION))!=='php') continue;
                $size=@filesize($real);
                if (!is_readable($real) || $size===false || !is_file($real)) { $bump('unreadable'); continue; }
                if ($size>self::MAX_FILE_BYTES || strlen($label)>512) { $bump('file_budget'); continue; }
                $files[]=['path'=>$real,'root'=>$root['path'],'label'=>$label];
            }
        }
        usort($files,static fn($a,$b)=>strcmp($a['label'],$b['label']));
        return ['files'=>$files,'scope'=>array_column($roots,'label'),'skips'=>$skips,'limited'=>$limited];
    }

    public static function read(array $entry): ?string {
        $real=realpath($entry['path']); $root=realpath($entry['root']);
        if (!$real || !$root || $real!==$entry['path'] || $root!==$entry['root'] || ($real!==$root && !str_starts_with($real,$root.DIRECTORY_SEPARATOR)) || !is_file($real) || is_link($entry['path']) || !is_readable($real)) return null;
        $contents=@file_get_contents($real,false,null,0,self::MAX_FILE_BYTES+1);
        return is_string($contents) && strlen($contents)<=self::MAX_FILE_BYTES ? $contents : null;
    }

    public static function fields(): array {
        if (!function_exists('acf_get_field_groups') || !function_exists('acf_get_fields')) return ['available'=>false,'fields'=>[],'limited'=>false];
        $result=[]; $limited=false;
        $walk=static function($fields,$group,$parent='',$depth=0) use (&$walk,&$result,&$limited) {
            if ($depth>15) { $limited=true; return; }
            foreach ((array)$fields as $field) {
                if (count($result)>=1500) { $limited=true; return; }
                if (!is_array($field)) continue;
                $name=(string)($field['name']??''); $key=(string)($field['key']??'');
                if ($key!=='' && strlen($key)<=160 && strlen($name)<=160) {
                    $result[]=['key'=>$key,'name'=>$name,'type'=>substr((string)($field['type']??''),0,80),'group'=>substr($group,0,160),'parent'=>substr($parent,0,160)];
                }
                if (!empty($field['sub_fields'])) $walk($field['sub_fields'],$group,$key,$depth+1);
                foreach ((array)($field['layouts']??[]) as $layout) if (!empty($layout['sub_fields'])) $walk($layout['sub_fields'],$group,$key,$depth+1);
            }
        };
        foreach ((array)acf_get_field_groups() as $group) {
            if (count($result)>=1500) { $limited=true; break; }
            $walk(acf_get_fields($group),(string)($group['title']??$group['key']??''));
        }
        return ['available'=>true,'fields'=>$result,'limited'=>$limited];
    }
}
