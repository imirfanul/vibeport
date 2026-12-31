<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || defined('VPS_TESTING') || exit;

/** Read-only definition comparison; never treats absence as permission to delete. */
final class AcfAudit {
    private const MAX_JSON=100;
    private const MAX_FIELDS=1500;
    public static function themeJson(): array {
        $records=[]; $skipped=0; $files=0; $limited=false;
        foreach (array_unique([get_stylesheet_directory(),get_template_directory()]) as $theme) {
            if (is_link($theme)) continue;
            $base=realpath($theme); $dir=$theme.'/acf-json'; $real=realpath($dir);
            if (!$base||!$real||is_link($dir)||!str_starts_with($real,$base.DIRECTORY_SEPARATOR)||!is_dir($real)) continue;
            $handle=@opendir($real);if (!$handle){$skipped++;continue;}
            while (($name=readdir($handle))!==false) {
                if (strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='json') continue;
                if ($files>=self::MAX_JSON || count($records)>=self::MAX_FIELDS) {$limited=true;break;}
                $files++;$path=$real.'/'.$name;$resolved=realpath($path);
                if (!$resolved||dirname($resolved)!==$real||is_link($path)||!is_file($resolved)||!is_readable($resolved)) {$skipped++;continue;}
                $raw=@file_get_contents($resolved,false,null,0,524289);
                if (!is_string($raw)||strlen($raw)>524288) {$skipped++;continue;}
                $json=json_decode($raw,true,64);
                if (!is_array($json)||!is_array($json['fields']??null)) {$skipped++;continue;}
                $file='themes/'.basename($theme).'/acf-json/'.$name;
                self::flatten($json['fields'],$file,(is_string($json['title']??null)?$json['title']:''),'',$records,$limited);
            }
            closedir($handle);if ($limited)break;
        }
        return ['fields'=>$records,'files'=>$files,'skipped'=>$skipped,'limited'=>$limited];
    }
    private static function flatten(array $fields,string $file,string $group,string $parent,array &$out,bool &$limited,int $depth=0): void {
        if ($depth>15) {$limited=true;return;}
        foreach ($fields as $f) {
            if (count($out)>=self::MAX_FIELDS) {$limited=true;return;}
            if (!is_array($f))continue;
            $key=$f['key']??'';$name=$f['name']??'';$type=$f['type']??'';
            if (is_string($key)&&preg_match('/\Afield_[A-Za-z0-9_-]{1,150}\z/D',$key)&&is_string($name)&&strlen($name)<=160&&is_string($type)&&strlen($type)<=80) {
                $out[]=['key'=>$key,'name'=>$name,'type'=>$type,'group'=>substr($group,0,160),'parent'=>substr($parent,0,160),'file'=>$file];
            } else $key=$parent;
            if (is_array($f['sub_fields']??null))self::flatten($f['sub_fields'],$file,$group,$key,$out,$limited,$depth+1);
            if (is_array($f['layouts']??null))foreach($f['layouts'] as $layout)if(is_array($layout)&&is_array($layout['sub_fields']??null))self::flatten($layout['sub_fields'],$file,$group,$key,$out,$limited,$depth+1);
        }
    }
    public static function evaluate(array $acf,array $selectors): array {
        $live=$acf['fields']??[];$json=$acf['local_json']??['fields'=>[],'files'=>0,'skipped'=>0,'limited'=>false];
        $keys=[];$names=[];$jsonKeys=[];$known=[];$findings=[];
        $add=static function($type,$selector,$message,$evidence)use(&$findings){if(count($findings)<300)$findings[]=['type'=>$type,'selector'=>$selector,'message'=>$message,'evidence'=>$evidence];};
        foreach($live as $f){$keys[$f['key']][]=$f;if($f['name']!=='')$names[$f['name']][]=$f;$known[$f['key']]=true;if($f['name']!=='')$known[$f['name']]=true;}
        foreach($json['fields'] as $f){$jsonKeys[$f['key']][]=$f;$known[$f['key']]=true;if($f['name']!=='')$known[$f['name']]=true;}
        foreach($keys as $k=>$rows)if(count($rows)>1)$add('duplicate_key',$k,'The active ACF inventory has multiple definitions with this key. Verify group and nesting context.',array_map(static fn($f)=>$f['group'],$rows));
        foreach($names as $n=>$rows)if(count(array_unique(array_column($rows,'key')))>1)$add('ambiguous_name',$n,'This name resolves to multiple field keys; a name-only reference may be ambiguous.',array_map(static fn($f)=>$f['key'].' · '.$f['group'],$rows));
        foreach($jsonKeys as $k=>$rows) {
            if(count($rows)>1)$add('duplicate_json_key',$k,'Multiple theme JSON definitions share this key. Check load order and intended source.',array_column($rows,'file'));
            foreach($rows as $f) {
                if(empty($keys[$k])){$add('json_not_loaded',$k,'Theme JSON key was not found in the captured active ACF inventory. It may not be loaded or may be outside the inventory budget.',[$f['file']]);continue;}
                foreach($keys[$k] as $active)if($active['name']!==$f['name']||$active['type']!==$f['type'])$add('definition_difference',$k,'Active field name or type differs from theme JSON; verify synchronization and source precedence.',[$f['file'],'Active: '.$active['name'].' / '.$active['type'],'JSON: '.$f['name'].' / '.$f['type']]);
            }
        }
        foreach(array_slice($selectors,0,1500)as $s)if(!isset($known[$s['symbol']]))$add('unmapped_selector',$s['symbol'],'Indexed selector has no matching captured definition. A dynamic, external, inactive or context-specific definition may exist.',[$s['uses'].' indexed calls']);
        return ['available'=>(bool)($acf['available']??false),'active_fields'=>count($live),'json_fields'=>count($json['fields']),'json_files'=>$json['files'],'json_skipped'=>$json['skipped'],'limited'=>!empty($acf['limited'])||$json['limited']||count($selectors)>1500||count($findings)>=300,'findings'=>$findings];
    }
}
