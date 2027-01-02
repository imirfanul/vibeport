<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Administrator opt-in. A cron tick only resumes a job that the scheduler started. */
final class Schedule {
    const HOOK='vbp1_sentinel_schedule', CONTINUE='vbp1_sentinel_resume', KEY='vbp1_sentinel_schedule_state';
    public static function init(): void {
        add_action(self::HOOK,[self::class,'run']);
        add_action(self::CONTINUE,[self::class,'resume']);
    }
    public static function status(): array {
        $s=get_option(self::KEY,[]);
        return ['interval'=>$s['interval']??'off','last'=>$s['last']??null,'outcome'=>$s['outcome']??'never',
            'next'=>wp_next_scheduled(self::HOOK)?:null];
    }
    public static function clear(): void {
        wp_clear_scheduled_hook(self::HOOK);
        wp_clear_scheduled_hook(self::CONTINUE);
        $id=get_option(self::KEY,[])['job']??null;
        if ($id) Regression::cancel($id);
        delete_option(self::KEY);
    }
    public static function configure($interval) {
        if (!in_array($interval,['off','hourly','twicedaily','daily'],true))
            return new \WP_Error('vps_schedule','Choose a supported interval.',['status'=>400]);
        return StateLock::run('schedule',static function()use($interval){
            if ($interval!=='off' && (!Telemetry::environment() || \VibePort\config()['paused'] || !get_option(Regression::TESTS,[])))
                return new \WP_Error('vps_schedule','Use an active non-production site with saved tests.',['status'=>409]);
            self::clear();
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
            $s=get_option(self::KEY,[]);
            if (!$s || ($resume && empty($s['job']))) return;
            $finish=static function($result)use(&$s){
                if (!empty($s['job'])) Regression::cancel($s['job']);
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
                $job=Regression::step($s['job']);
                if (is_wp_error($job) || !in_array($job['status'],['running','complete'],true)) return $finish('interrupted');
                if ($job['status']==='complete') {
                    unset($s['job']);
                    return $finish(array_diff(array_column($job['results'],'status'),['pass'])?'failed':'passed');
                }
            } while (microtime(true)-$start<4);
            if (!wp_next_scheduled(self::CONTINUE) && !wp_schedule_single_event(time()+10,self::CONTINUE))
                return $finish('interrupted');
        });
    }
}
