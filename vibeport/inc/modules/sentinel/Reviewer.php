<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

/** A separate decision screen. Never grant access to workspace routes or signing keys. */
final class Reviewer {
    const CAP='vbp1_review_releases';
    public static function install(): void {
        if (!is_multisite() && !get_role('vbp1_reviewer'))
            add_role('vbp1_reviewer','VibePort Release Reviewer',['read'=>true,self::CAP=>true]);
    }
    public static function allowed(): bool {
        return !is_multisite() && wp_get_environment_type()==='production' && current_user_can(self::CAP);
    }
    public static function status(): array {
        $view=Review::status();
        $view=array_intersect_key($view,array_flip(['mode','available','paused','status','revision','expires','independent',
            'requester','importer','approver','can_approve','evidence']));
        $view['status']??='unpaired';
        return $view;
    }
    public static function init(): void {
        register_activation_hook(\VibePort\FILE,[self::class,'install']);
        add_action('admin_init',static function(){
            if (Admin::allowed()) self::install();
        });
        add_action('admin_menu',static function(){
            if (!self::allowed() || Admin::allowed()) return;
            $hook=add_menu_page('Release review','Release review',self::CAP,'vibeport-review',static function(){
                if (!self::allowed()) return;
                echo '<section class="vps-wrap"><div id="vps-app" role="region" aria-label="Release review"></div></section>';
            },'dashicons-clipboard');
            add_action('admin_enqueue_scripts',static function($page)use($hook){
                if ($page===$hook) Admin::enqueue();
            });
        });
        add_action('rest_api_init',static function(){
            $permission=static fn($r)=>self::allowed() && wp_verify_nonce((string)$r->get_header('X-WP-Nonce'),'wp_rest')!==false;
            register_rest_route('vibeport/v1','/sentinel/decision',[
                ['methods'=>'GET','permission_callback'=>$permission,'callback'=>static fn()=>self::status()],
                ['methods'=>'POST','permission_callback'=>$permission,'callback'=>static function($r){
                    if (strlen($r->get_body())>1024) return new \WP_Error('vps_size','Request too large.',['status'=>413]);
                    $p=(array)$r->get_json_params();
                    if (!in_array($p['action']??null,['approve','reject'],true))
                        return new \WP_Error('vps_denied','Only pending decisions are allowed.',['status'=>403]);
                    $result=Review::change($p);
                    return is_wp_error($result)?$result:self::status();
                }]
            ]);
        });
    }
}
