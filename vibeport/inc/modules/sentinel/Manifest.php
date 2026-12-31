<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Portable, metadata-only snapshot comparison. Never imports or writes site data. */
final class Manifest {
    const FORMAT=1,MAX_BYTES=2500000,MAX_FILES=3000,MAX_FIELDS=1500,DISPLAY=300;
    private static function err(string $message,int $status=400): \WP_Error {return new \WP_Error('vps_manifest',$message,['status'=>$status]);}
    public static function export() {
        $s=get_option(Jobs::SNAP,[]);if(!$s)return self::err('Complete a source scan before exporting a manifest.',409);
        global $wpdb;$table=Store::fileTable();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT file,content_hash,ref_count,truncated FROM $table WHERE scan_id=%s ORDER BY file LIMIT %d",$s['id'],self::MAX_FILES),ARRAY_A);
        if($wpdb->last_error)return self::err('Snapshot file index could not be read.',500);
        $files=array_map(static fn($f)=>['path'=>$f['file'],'hash'=>$f['content_hash'],'references'=>(int)$f['ref_count'],'truncated'=>(bool)$f['truncated']],$rows?:[]);
        $fields=[];
        foreach(array_slice($s['acf']['fields']??[],0,self::MAX_FIELDS)as $f)$fields[]=['key'=>$f['key'],'name'=>$f['name'],'type'=>$f['type'],'parent'=>$f['parent']??''];
        return ['schema'=>self::FORMAT,'scan_id'=>$s['id'],'created'=>$s['finished'],'parser'=>$s['parser'],'limited'=>(bool)($s['limited']||!empty($s['skips'])),'scope'=>array_values($s['scope']??[]),'files'=>$files,'acf_available'=>(bool)($s['acf']['available']??false),'fields'=>$fields];
    }
    private static function validText($x,int $max): bool {return is_string($x)&&strlen($x)<=$max&&!preg_match('/[\x00-\x1f\x7f]/',$x);}
    private static function validPath($p): bool {
        return self::validText($p,512)&&preg_match('~\A(?:plugins|themes|mu-plugins)/.+\.php\z~iD',$p)&&!str_contains($p,'\\')&&!preg_match('~(?:^|/)\.{1,2}(?:/|$)~',$p);
    }
    private static function normalize(array $m): array {
        if(($m['schema']??null)!==self::FORMAT||!self::validText($m['parser']??null,64)||!is_bool($m['limited']??null)||!is_bool($m['acf_available']??null)||!is_array($m['scope']??null)||count($m['scope'])>1000||!is_array($m['files']??null)||count($m['files'])>self::MAX_FILES||!is_array($m['fields']??null)||count($m['fields'])>self::MAX_FIELDS)
            throw new \InvalidArgumentException('Unsupported or oversized VibePort snapshot manifest.');
        $scope=[];
        foreach($m['scope']as $s){if(!self::validText($s,512))throw new \InvalidArgumentException('Invalid scope entry.');$scope[]=$s;}
        $scope=array_values(array_unique($scope));sort($scope,SORT_STRING);
        $files=[];
        foreach($m['files']as $f){
            if(!is_array($f)||!self::validPath($f['path']??null)||!is_string($f['hash']??null)||!preg_match('/\A[a-f0-9]{64}\z/D',$f['hash'])||!is_int($f['references']??null)||$f['references']<0||$f['references']>2000||!is_bool($f['truncated']??null)||isset($files[$f['path']]))throw new \InvalidArgumentException('Invalid or duplicate source file entry.');
            $files[$f['path']]=['hash'=>$f['hash'],'references'=>$f['references'],'truncated'=>$f['truncated']];
        }
        $fields=[];
        foreach($m['fields']as $f){
            if(!is_array($f)||!self::validText($f['key']??null,160)||$f['key']===''||!self::validText($f['name']??null,160)||!self::validText($f['type']??null,80)||!self::validText($f['parent']??null,160))throw new \InvalidArgumentException('Invalid ACF definition.');
            $fields[$f['key']][]=[$f['name'],$f['type'],$f['parent']];
        }
        foreach($fields as &$values){sort($values,SORT_REGULAR);}unset($values);
        return ['parser'=>$m['parser'],'limited'=>$m['limited'],'scope'=>$scope,'files'=>$files,'acf_available'=>$m['acf_available'],'fields'=>$fields];
    }
    public static function compare(array $baseline) {
        if(strlen(wp_json_encode($baseline))>self::MAX_BYTES)return self::err('Manifest exceeds the 2.5 MB upload limit.');
        $current=self::export();if(is_wp_error($current))return $current;
        try{$a=self::normalize($baseline);$b=self::normalize($current);}catch(\InvalidArgumentException $e){return self::err($e->getMessage());}
        $summary=['files_added'=>0,'files_missing'=>0,'files_changed'=>0,'fields_added'=>0,'fields_missing'=>0,'fields_changed'=>0];
        $fileRows=[];$fieldRows=[];$warnings=['A missing entry may be excluded or unavailable rather than deleted. File hashes are observations, not a deployment or data-merge plan.'];
        if($a['limited']||$b['limited'])$warnings[]='At least one source manifest reports excluded or capped coverage.';
        if($a['parser']!==$b['parser'])$warnings[]='Parser versions differ; reference counts are not directly comparable.';
        if($a['scope']!==$b['scope'])$warnings[]='Indexed component scopes differ. Confirm environment parity.';
        foreach(array_unique(array_merge(array_keys($a['files']),array_keys($b['files'])))as $path){
            $old=$a['files'][$path]??null;$new=$b['files'][$path]??null;
            $status=$old===null?'added':($new===null?'missing':($old['hash']!==$new['hash']?'changed':null));
            if(!$status)continue;$summary['files_'.$status]++;
            if(count($fileRows)<self::DISPLAY)$fileRows[]=['status'=>$status,'path'=>$path,'baseline_refs'=>$old['references']??null,'current_refs'=>$new['references']??null];
        }
        if(!$a['acf_available']||!$b['acf_available'])$warnings[]='ACF definitions were unavailable in at least one snapshot; field comparison is inconclusive.';
        else foreach(array_unique(array_merge(array_keys($a['fields']),array_keys($b['fields'])))as $key){
            $old=$a['fields'][$key]??null;$new=$b['fields'][$key]??null;
            $status=$old===null?'added':($new===null?'missing':($old!==$new?'changed':null));
            if(!$status)continue;$summary['fields_'.$status]++;
            if(count($fieldRows)<self::DISPLAY)$fieldRows[]=['status'=>$status,'key'=>$key,'baseline_definitions'=>$old??[],'current_definitions'=>$new??[]];
        }
        return ['status'=>array_sum($summary)?'differences_found':'no_indexed_differences','summary'=>$summary,'files'=>$fileRows,'fields'=>$fieldRows,'warnings'=>$warnings,'display_limit'=>self::DISPLAY];
    }
}
