<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** Serializes short module admin mutations; no arbitrary lock names supplied by clients. */
final class StateLock {
    public static function run(string $name,callable $fn) {
        $key='vbp1_sentinel_lock_'.$name;$value=time().':'.wp_generate_uuid4();
        if (!add_option($key,$value,'','no')) {
            $old=(string)get_option($key,'');
            if ((int)explode(':',$old)[0]<time()-180) {
                global $wpdb;
                $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",$key,$old));
                wp_cache_delete($key,'options');
            }
            if (!add_option($key,$value,'','no'))return new \WP_Error('vps_busy','Another request is processing. Retry shortly.',['status'=>409]);
        }
        try{return $fn();}
        catch(\Throwable $e){return new \WP_Error('vps_admin_error','Sentinel operation failed. The previous completed data was retained.',['status'=>500]);}
        finally{if(get_option($key)===$value)delete_option($key);}
    }
    public static function put(string $key,array $data): void {
        if (!update_option($key,$data,false)&&get_option($key)!==$data)throw new \RuntimeException('State update failed.');
    }
}
