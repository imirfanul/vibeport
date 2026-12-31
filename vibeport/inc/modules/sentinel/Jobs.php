<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

final class Jobs {
    const JOB='vbp1_sentinel_job', SNAP='vbp1_sentinel_snapshot', LOCK='vbp1_sentinel_lock', MANIFEST='vbp1_sentinel_manifest', ACF='vbp1_sentinel_acf', MAX_REFS=40000;
    private static function locked(callable $fn) {
        // Serialized per-site; stale locks can be recovered after a long request failure.
        $token=wp_generate_uuid4(); $value=time().':'.$token;
        if (!add_option(self::LOCK,$value,'','no')) {
            $old=(string)get_option(self::LOCK,'');
            if ((int)explode(':',$old)[0] < time()-300) {
                global $wpdb;
                $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",self::LOCK,$old));
                wp_cache_delete(self::LOCK,'options');
            }
            if (!add_option(self::LOCK,$value,'','no')) return new \WP_Error('vps_busy','A scan request is already processing. Retry shortly.',['status'=>409]);
        }
        try { return $fn(); }
        catch (\Throwable $e) { return new \WP_Error('vps_scan_error','Scanning failed. The previous completed index is preserved. Cancel the interrupted scan and retry.',['status'=>500]); }
        finally { if (get_option(self::LOCK)===$value) delete_option(self::LOCK); }
    }
    private static function persist(string $key,array $value): void {
        if (!update_option($key,$value,false) && get_option($key)!==$value) throw new \RuntimeException('Unable to persist scan data.');
    }
    private static function save(array $job): void { self::persist(self::JOB,$job); }
    private static function publicJob(array $job): array {
        unset($job['files'],$job['acf']);
        return $job;
    }
    public static function status(): array {
        $job=get_option(self::JOB,[]); $snap=get_option(self::SNAP,[]);
        if ($snap) { $snap['field_count']=count($snap['acf']['fields']); unset($snap['acf']); }
        return ['job'=>$job?self::publicJob($job):null,'snapshot'=>$snap?:null];
    }
    public static function start(bool $full=false) {
        if (\VibePort\config()['paused']) return new \WP_Error('vps_paused','Resume VibePort before starting a scan.',['status'=>409]);
        return self::locked(static function() use ($full) {
            Store::ensureSchema();
            $old=get_option(self::JOB,[]);
            if (($old['status']??'')==='running') return new \WP_Error('vps_running','Resume or cancel the active scan first.',['status'=>409]);
            $d=Discovery::collect(); $acf=Discovery::fields();
            $acf['local_json']=AcfAudit::themeJson();
            $previous=get_option(self::SNAP,[]);
            $reuse=!$full && ($previous['parser']??'')===Scanner::INDEX_VERSION ? $previous['id'] : '';
            $job=['id'=>wp_generate_uuid4(),'status'=>'running','created'=>gmdate('c'),'processed'=>0,'total'=>count($d['files']),'references'=>0,'parsed'=>0,'reused'=>0,'changed'=>0,'new'=>0,'previous'=>$reuse,'mode'=>$reuse?'incremental':'full','parser'=>Scanner::INDEX_VERSION,'scope'=>$d['scope'],'skips'=>$d['skips'],'limited'=>$d['limited']||$acf['limited']];
            self::persist(self::MANIFEST,['id'=>$job['id'],'files'=>$d['files']]);
            self::persist(self::ACF,['id'=>$job['id'],'data'=>$acf]);
            self::save($job);
            return self::publicJob($job);
        });
    }
    public static function step(string $id) {
        if (\VibePort\config()['paused']) return new \WP_Error('vps_paused','Resume VibePort to continue the scan.',['status'=>423]);
        return self::locked(static function() use ($id) {
            $job=get_option(self::JOB,[]);
            if (($job['id']??'')!==$id || ($job['status']??'')!=='running') return new \WP_Error('vps_no_job','No matching active scan. Refresh status.',['status'=>409]);
            global $wpdb;
            $manifest=get_option(self::MANIFEST,[]); $acf=get_option(self::ACF,[]);
            if (($manifest['id']??'')!==$id || ($acf['id']??'')!==$id) throw new \RuntimeException('Missing scan manifest.');
            $start=microtime(true); $done=0;
            // Batches are deliberately small and resumable from the admin or WP-CLI.
            while ($job['processed']<$job['total'] && $done<20 && microtime(true)-$start<3) {
                $entry=$manifest['files'][$job['processed']];
                $data=Discovery::read($entry);
                if ($data===null) { $job['skips']['changed_or_unreadable']=($job['skips']['changed_or_unreadable']??0)+1; }
                else {
                    $remaining=self::MAX_REFS-(int)$job['references'];
                    if ($remaining<=0) { $job['limited']=true; $job['skips']['reference_budget']=$job['total']-$job['processed']; break; }
                    // A stale batch can be retried without reusing partial writes.
                    $label=$entry['label']; $hash=hash('sha256',$data);
                    Store::resetFile($id,$label);
                    $old=$job['previous']!=='' ? Store::previousFile($job['previous'],$label) : null;
                    if ($old && $old['content_hash']===$hash && !(int)$old['truncated'] && (int)$old['ref_count']<=$remaining) {
                        $count=(int)$old['ref_count']; $truncated=false;
                        Store::reuse($job['previous'],$id,$label,$count);
                        $job['reused']++;
                    } else {
                        $parsed=Scanner::extract($data,$label,min(2000,$remaining));
                        Store::insert($id,$parsed['references']);
                        $count=count($parsed['references']); $truncated=$parsed['truncated'];
                        $job['parsed']++;
                        if ($job['previous']!=='') {
                            if (!$old) $job['new']++;
                            elseif ($old['content_hash']!==$hash) $job['changed']++;
                        }
                    }
                    Store::recordFile($id,$label,$hash,$count,$truncated);
                    $job['references']+=$count;
                    if ($truncated) { $job['limited']=true; $job['skips']['reference_budget_files']=($job['skips']['reference_budget_files']??0)+1; }
                }
                $job['processed']++; $done++; self::save($job);
            }
            if ($job['processed']>=$job['total'] || $job['references']>=self::MAX_REFS) {
                if ($job['processed']<$job['total']) $job['limited']=true;
                $job['status']='complete'; $job['finished']=gmdate('c');
                $job['not_in_current_index']=$job['previous']!==''?Store::missingFiles($job['previous'],$id):0;
                $snap=self::publicJob($job); $snap['acf']=$acf['data'];
                // Only promote a completed index. Keep it when a future scan is interrupted.
                self::persist(self::SNAP,$snap);
                self::save($job);
                delete_option(self::MANIFEST); delete_option(self::ACF);
                Store::purgeOthers($id);
            } else self::save($job);
            return self::publicJob($job);
        });
    }
    public static function cancel(string $id) {
        return self::locked(static function() use ($id) {
            $job=get_option(self::JOB,[]);
            if (($job['id']??'')!==$id || ($job['status']??'')!=='running') return new \WP_Error('vps_no_job','No matching active scan.',['status'=>409]);
            // Never delete the published index even if a crash happened during promotion.
            $snap=get_option(self::SNAP,[]);
            if (($snap['id']??'')!==$id) Store::remove($id);
            $job['status']='cancelled'; self::save($job);
            delete_option(self::MANIFEST); delete_option(self::ACF);
            return self::publicJob($job);
        });
    }
    public static function acfAudit() {
        $snap=get_option(self::SNAP,[]);
        if (!$snap) return new \WP_Error('vps_no_snapshot','Complete a scan first.',['status'=>409]);
        return AcfAudit::evaluate($snap['acf'],Store::acfSelectors($snap['id']));
    }
    public static function impact(string $kind,string $symbol) {
        $snap=get_option(self::SNAP,[]);
        if (!$snap) return new \WP_Error('vps_no_snapshot','Complete a scan first.',['status'=>409]);
        $fields=[]; $symbols=[$symbol];
        if ($kind==='acf') {
            $all=$snap['acf']['fields']??[];
            foreach ($all as $f) if ($f['key']===$symbol || $f['name']===$symbol) {
                $fields[]=$f; if ($f['name']!=='') $symbols[]=$f['name']; $symbols[]=$f['key'];
            }
            // A field name referenced in code may resolve to more than one field key.
            foreach ($all as $f) if (in_array($f['name'],$symbols,true) && !in_array($f,$fields,true)) $fields[]=$f;
        }
        $match=Store::matching($snap['id'],$kind,array_values(array_unique($symbols)));
        $report=Impact::evaluate($match['refs'],$match['total'],$match['unknown'],$fields,!$snap['limited']&&!array_sum($snap['skips']));
        $report['scan_id']=$snap['id'];
        $report['graph']=Graph::upstream($snap,$kind,$symbols);
        return $report;
    }
}
