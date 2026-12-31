<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Match committed PHP blobs to the completed index. No Git process runs inside WordPress. */
final class Changes {
    const MAX_BYTES=262144, MAX_REFS=4000;
    private static function error(string $message,int $status=400): \WP_Error {
        return new \WP_Error('vps_changes',$message,['status'=>$status]);
    }

    private static function valid(array $input): bool {
        if (($input['schema']??null)!=='vibeport-git-1') return false;
        foreach (['base','head'] as $key) {
            if (!is_string($input[$key]??null)||!preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/',$input[$key])) return false;
        }
        $files=$input['files']??null;
        if ($input['base']===$input['head'] || !is_array($files) || !array_is_list($files) || !$files || count($files)>200) return false;
        $seen=[];
        foreach ($files as $f) {
            $p=$f['path']??null;
            if (!is_string($p)||strlen($p)>512||preg_match('/[\x00-\x1f\x7f]/',$p)||str_contains($p,'\\')||
                array_intersect(explode('/',$p),['','.','..'])||isset($seen[$p])) return false;
            if (!in_array($f['change']??null,['A','M','D','T'],true)||!array_key_exists('hash',$f)) return false;
            if ($f['hash']!==null && ($f['change']==='D'||!is_string($f['hash'])||!preg_match('/\A[a-f0-9]{64}\z/',$f['hash']))) return false;
            $seen[$p]=true;
        }
        return true;
    }

    public static function plan(array $input) {
        if (!self::valid($input)) return self::error('Invalid Git report. Generate it with the VibePort changes.py companion.');
        $snap=get_option(Jobs::SNAP,[]);
        if (!$snap||($snap['status']??'')!=='complete'||(get_option(Jobs::JOB,[])['status']??'')==='running')
            return self::error('Complete a source scan before analyzing a change set.',409);
        $manifest=Manifest::export();
        if (is_wp_error($manifest)) return $manifest;
        if ($manifest['scan_id']!==$snap['id']) return self::error('Source scan changed. Retry analysis.',409);
        $indexed=array_column($manifest['files'],null,'path');
        $files=[]; $hashes=[]; $expected=0;
        foreach ($input['files'] as $f) {
            $p=$f['path'];
            $entry=$indexed[$p]??null;
            $status=match(true) {
                $f['change']==='D'=>'deleted',
                !$f['hash']=>'unsupported',
                !$entry=>'unindexed',
                $entry['hash']!==$f['hash']=>'different_content',
                $entry['truncated']=>'truncated',
                default=>'matched'
            };
            $files[$p]=['path'=>$p,'change'=>$f['change'],'status'=>$status,'references'=>0,'unresolved'=>0,'tests'=>[]];
            if ($status==='matched') {
                $hashes[]=hash('sha256',$p);
                $expected+=$entry['references'];
            }
        }
        $tests=(array)get_option(Regression::TESTS,[]);
        $byKey=[]; $priority=[]; $dynamic=0;
        foreach ($tests as $t) {
            if ($t['type']==='option_equals') $byKey['option'][$t['key']][]=$t;
            if ($t['type']==='post_meta_equals') $byKey['post-meta'][$t['key']][]=$t;
        }
        $acf=[];
        foreach ($snap['acf']['fields']??[] as $field) $acf[$field['key']]=$field['name'];
        if ($hashes) {
            global $wpdb;
            $in=implode(',',array_fill(0,count($hashes),'%s'));
            $sql='SELECT file,kind,symbol,line,confidence FROM '.Store::table().
                 " WHERE scan_id=%s AND file_hash IN ($in) ORDER BY id LIMIT %d";
            $rows=$wpdb->get_results($wpdb->prepare($sql,array_merge([$snap['id']],$hashes,[self::MAX_REFS])),ARRAY_A);
            if ($wpdb->last_error||count($rows??[])!==min($expected,self::MAX_REFS))
                return self::error('Index changed or is incomplete. Rescan and try again.',409);
            foreach ($rows as $row) {
                $p=$row['file']; $kind=$row['kind']; $symbol=$row['symbol'];
                $files[$p]['references']++;
                if ($symbol==='') { $files[$p]['unresolved']++; $dynamic++; continue; }
                // ACF can use alternate storage. Only suggest candidates, never certify coverage.
                if ($kind==='acf') { $symbol=$acf[$symbol]??$symbol; $kind='post-meta'; }
                foreach ($byKey[$kind][$symbol]??[] as $t) {
                    $files[$p]['tests'][$t['id']]=$t['name'];
                    $priority[$t['id']]??=['id'=>$t['id'],'name'=>$t['name'],'path'=>$p,'line'=>(int)$row['line'],
                        'match'=>$row['kind']==='acf'?'acf_candidate':$row['confidence']];
                }
            }
        }
        // Trace back from each assertion to registrations and emitters in verified files.
        // Keep direct evidence first and bound work by the suite limit, never by file count.
        $incomplete=false;
        if ($hashes && ($expected>self::MAX_REFS || in_array('hook',array_column($rows,'kind'),true))) {
            $graphs=[];
            foreach ($tests as $test) {
                $id=$test['id'];
                if (!in_array($test['type'],['option_equals','post_meta_equals'],true)) continue;
                $kind=$test['type']==='option_equals'?'option':'post-meta';
                $key=$test['key'];
                $targets=[$kind=>[$key]];
                if ($kind==='post-meta' && ($snap['acf']['available']??false)) {
                    $targets['acf']=array_merge([$key],array_keys($acf,$key,true));
                }
                foreach ($targets as $type=>$symbols) {
                    $graph=$graphs[$type][$key]??=Graph::upstream($snap,$type,$symbols);
                    if ($graph['limited'] || $graph['status']!=='ready') $incomplete=true;
                    foreach ($graph['edges'] as $edge) {
                        foreach (['emitter'=>'emitted_at','registration'=>'registered_at'] as $source=>$line) {
                            $path=$edge[$source];
                            if (($files[$path]['status']??'')!=='matched') continue;
                            $files[$path]['tests'][$id]=$test['name'];
                            $priority[$id]??=['id'=>$id,'name'=>$test['name'],'path'=>$path,'line'=>(int)$edge[$line],
                                'match'=>'hook_candidate','depth'=>$edge['depth'],'hook'=>$edge['hook']];
                        }
                    }
                }
            }
        }
        $recent=get_option(Regression::HISTORY,[])[0]['results']??[];
        $previous=array_column($recent,'status','id');
        foreach ($priority as $id=>&$candidate) $candidate['previous']=$previous[$id]??null;
        unset($candidate);
        // Stable order within each tier. An unmatched test is never presented as a Git match.
        $rank=static fn($row)=>($row['match']==='hook_candidate'?2:0)+(in_array($row['previous'],['fail','inconclusive'],true)?0:1);
        uasort($priority,static fn($a,$b)=>$rank($a)<=>$rank($b));
        if ((get_option(Jobs::SNAP,[])['id']??null)!==$snap['id']) return self::error('Scan changed during planning.',409);
        $without=0;
        foreach ($files as &$file) {
            $file['tests']=array_values($file['tests']);
            if (!$file['tests']) $without++;
        }
        unset($file);
        $blockers=[];
        if (!$hashes) $blockers[]='No committed PHP content could be verified.';
        foreach ($files as $item) {
            if (str_ends_with(strtolower($item['path']),'.php') && $item['status']!=='matched') {
                $blockers[]='At least one changed PHP file requires manual review.';
                break;
            }
        }
        $warnings=[];
        if (count($hashes)!==count($files)) $warnings[]='Some files could not be matched to the scanned PHP source.';
        if ($expected>self::MAX_REFS) $warnings[]='Reference review was capped at 4,000 rows.';
        if ($dynamic) $warnings[]='Some identifiers are dynamic and cannot be matched.';
        if ($without) $warnings[]='Some files have no related test candidate.';
        if ($incomplete) $warnings[]='Hook evidence is incomplete. Check the scan and review indirect changes manually.';
        if ($manifest['limited']) $warnings[]='The scan has exclusions or coverage limits.';
        if (time()-strtotime($snap['finished'])>3600) $warnings[]='Scan is older than one hour.';
        return ['executable'=>Telemetry::environment()&&!\VibePort\config()['paused'],'base'=>$input['base'],'head'=>$input['head'],'scan_id'=>$snap['id'],
            'files'=>array_values($files),'priority'=>array_values($priority),'warnings'=>$warnings,'blockers'=>$blockers,
            'summary'=>['changed'=>count($files),'matched'=>count($hashes),'without_candidates'=>$without,
                'unresolved'=>$dynamic,'prioritized'=>count($priority),'total'=>count($tests)]];
    }
}
