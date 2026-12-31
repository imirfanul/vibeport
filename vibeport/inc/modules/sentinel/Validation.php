<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Uses the existing scan and suite jobs, with no background worker or deployment step. */
final class Validation {
    private static function error(string $message,int $code=409): \WP_Error {
        return new \WP_Error('vps_validation',$message,['status'=>$code]);
    }

    public static function compare(string $before,string $after) {
        $history=array_column((array)get_option(Regression::HISTORY,[]),null,'id');
        if (!isset($history[$before],$history[$after])) return self::error('Select two retained runs.',404);
        $ids=array_keys($history);
        if (array_search($before,$ids,true)<=array_search($after,$ids,true))
            return self::error('The baseline must precede the comparison run.',400);
        $a=$history[$before]; $b=$history[$after];
        $left=array_column($a['results'],null,'id');
        $right=array_column($b['results'],null,'id');
        $counts=array_fill_keys(['regressed','recovered','inconclusive','changed','unchanged','added','removed'],0);
        $rows=[];
        foreach ($right+$left as $id=>$test) {
            $old=$left[$id]['status']??null; $new=$right[$id]['status']??null;
            $change=match(true) {
                $old===null=>'added',
                $new===null=>'removed',
                $old===$new=>'unchanged',
                $new==='inconclusive'=>'inconclusive',
                $old==='pass' && $new==='fail'=>'regressed',
                $old==='fail' && $new==='pass'=>'recovered',
                default=>'changed'
            };
            $counts[$change]++;
            $rows[]=['name'=>$test['name'],'type'=>$test['type'],'before'=>$old,'after'=>$new,'change'=>$change,
                'ms_delta'=>$old && $new ? $right[$id]['ms']-$left[$id]['ms'] : null];
        }
        return ['before'=>$before,'after'=>$after,'same_suite'=>$a['suite_version']===$b['suite_version'],
            'same_scan'=>!empty($a['scan_id']) && $a['scan_id']===$b['scan_id'],'counts'=>$counts,'rows'=>$rows];
    }

    private static function allowed() {
        if (!Telemetry::environment()) return self::error('Validation requires a local, development or staging site.',403);
        if (\VibePort\config()['paused']) return self::error('Resume VibePort first.',423);
        if (!get_option(Regression::TESTS,[])) return self::error('Add an assertion in Test Studio first.');
        return true;
    }

    public static function start() {
        $allowed=self::allowed();
        if (is_wp_error($allowed)) return $allowed;
        if ((get_option(Regression::JOB,[])['status']??'')==='running') return self::error('Finish or cancel the current test run first.');
        $scan=Jobs::start();
        if (is_wp_error($scan)) return $scan;
        return self::progress($scan['id'],null,$scan);
    }

    private static function progress(string $scan,?string $run,array $job): array {
        return ['phase'=>$run?'tests':'scan','scan'=>$scan,'run'=>$run,'processed'=>$job['processed'],'total'=>$job['total']];
    }

    public static function step(string $scan,?string $run) {
        $allowed=self::allowed();
        if (is_wp_error($allowed)) return $allowed;
        $job=get_option(Jobs::JOB,[]);
        if (($job['id']??'')!==$scan) return self::error('The active scan changed. Refresh the gate.');
        if ($run===null) {
            if ($job['status']!=='running') return self::error('This scan is no longer active.');
            $job=Jobs::step($scan);
            if (is_wp_error($job)) return $job;
            if ($job['status']==='running') return self::progress($scan,null,$job);
            if ($job['status']!=='complete') return self::error('The scan did not finish.');
            $job=Regression::start();
            if (is_wp_error($job)) return $job;
            if ($job['scan_id']!==$scan) return self::error('Snapshot changed before test execution.');
            return self::progress($scan,$job['id'],$job);
        }
        $active=get_option(Regression::JOB,[]);
        if (($active['id']??'')!==$run || ($active['scan_id']??'')!==$scan ||
            (get_option(Jobs::SNAP,[])['id']??'')!==$scan) return self::error('The scan or test run changed.');
        $job=Regression::step($run);
        if (is_wp_error($job)) return $job;
        if ($job['status']==='running') return self::progress($scan,$run,$job);
        if ($job['status']!=='complete') return self::error('The suite did not finish. Check Test Studio.');
        $gate=Regression::gate();
        if ($gate['scan_id']!==$scan || $gate['run_id']!==$run) return self::error('The gate now refers to different evidence.');
        return ['phase'=>'complete','gate'=>$gate,'outcomes'=>array_count_values(array_column($job['results'],'status'))];
    }
}
