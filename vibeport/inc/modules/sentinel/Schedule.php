<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Administrator opt-in. A cron tick only resumes a job that the scheduler started. */
final class Schedule {
    const HOOK='vbp1_sentinel_schedule', CONTINUE='vbp1_sentinel_resume', KEY='vbp1_sentinel_schedule_state';
    private const STOP='vbp1_sentinel_stop_schedule', CANCEL='vbp1_sentinel_cancel_job';
    public static function init(): void {
        add_action('init',[self::class,'recover']);
        add_action(self::HOOK,[self::class,'run']);
        add_action(self::CONTINUE,[self::class,'resume']);
    }
    public static function status(): array {
        $s=get_option(self::KEY,[]);
        return ['interval'=>$s['interval']??'off','last'=>$s['last']??null,'outcome'=>$s['outcome']??'never',
            'next'=>wp_next_scheduled(self::HOOK)?:null];
    }
    // Persist the exact job ID until the regression lock permits cancellation.
    // An unrelated manual run must never be cancelled during recovery.
    private static function cancelOwned(?string $id): void {
        if (!$id) return;
        update_option(self::CANCEL,$id,false);
        $job=get_option(Regression::JOB,[]);
        if (($job['id']??null)===$id && ($job['status']??null)==='running'
            && is_wp_error(Regression::cancel($id))) return;
        delete_option(self::CANCEL);
    }
    private static function stopLocked(): void {
        $main=wp_clear_scheduled_hook(self::HOOK,[],true);
        $resume=wp_clear_scheduled_hook(self::CONTINUE,[],true);
        self::cancelOwned(get_option(self::KEY,[])['job']??null);
        delete_option(self::KEY);
        if (!is_wp_error($main) && !is_wp_error($resume) && $main!==false && $resume!==false)
            delete_option(self::STOP);
    }
    public static function recover(): void {
        if (!get_option(self::STOP) && !get_option(self::CANCEL)) return;
        StateLock::run('schedule',static function(){
            if (get_option(self::STOP)) self::stopLocked();
            self::cancelOwned(get_option(self::CANCEL)?:null);
        });
    }
    public static function clear(): void {
        update_option(self::STOP,1,false);
        self::recover();
    }
    public static function configure($interval) {
        if (!in_array($interval,['off','hourly','twicedaily','daily'],true))
            return new \WP_Error('vps_schedule','Choose a supported interval.',['status'=>400]);
        return StateLock::run('schedule',static function()use($interval){
            if ($interval!=='off' && (!Telemetry::environment() || \VibePort\config()['paused'] || !get_option(Regression::TESTS,[])))
                return new \WP_Error('vps_schedule','Use an active non-production site with saved tests.',['status'=>409]);
            update_option(self::STOP,1,false);
            self::stopLocked();
            if (get_option(self::STOP)) return new \WP_Error('vps_schedule','Unable to remove previous events. Retry shortly.',['status'=>500]);
            if ($interval!=='off') {
                $added=wp_schedule_event(time()+60,$interval,self::HOOK,[],true);
                if (is_wp_error($added) || !$added) return new \WP_Error('vps_schedule','Could not schedule this suite.',['status'=>500]);
                StateLock::put(self::KEY,['interval'=>$interval]);
            }
            return self::status();
        });
    }
    public static function run(): void { self::tick(false); }
    public static function resume(): void { self::tick(true); }
    private static function tick(bool $resume): void {
        StateLock::run('schedule',static function()use($resume){
            if (get_option(self::STOP)) return self::stopLocked();
            self::cancelOwned(get_option(self::CANCEL)?:null);
            if (get_option(self::CANCEL)) return;
            $s=get_option(self::KEY,[]);
            if (!$s || ($resume && empty($s['job']))) return;
            $finish=static function($result)use(&$s){
                self::cancelOwned($s['job']??null);
                unset($s['job']);
                $s['last']=time(); $s['outcome']=$result;
                wp_clear_scheduled_hook(self::CONTINUE);
                StateLock::put(self::KEY,$s);
            };
            if (!Telemetry::environment() || \VibePort\config()['paused']) return $finish('paused');
            if (empty($s['job'])) {
                $job=Regression::start();
                if (is_wp_error($job)) return $finish('skipped');
                $s['job']=$job['id'];$s['outcome']='running';
                StateLock::put(self::KEY,$s);
            }
            $start=microtime(true);
            do {
                if (get_option(self::STOP)) return self::stopLocked();
                $job=Regression::step($s['job']);
                if (get_option(self::STOP)) return self::stopLocked();
                if (is_wp_error($job) || !in_array($job['status'],['running','complete'],true)) return $finish('interrupted');
                if ($job['status']==='complete') {
                    unset($s['job']);
                    return $finish(array_diff(array_column($job['results'],'status'),['pass'])?'failed':'passed');
                }
            } while (microtime(true)-$start<4);
            if (!wp_next_scheduled(self::CONTINUE)) {
                $queued=wp_schedule_single_event(time()+10,self::CONTINUE,[],true);
                if (is_wp_error($queued) || !$queued) return $finish('interrupted');
            }
        });
    }
}
