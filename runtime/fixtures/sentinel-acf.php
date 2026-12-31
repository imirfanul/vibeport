<?php
// Test-only MU plugin. Copy to a disposable site with ACF installed for the compatibility check.
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || getenv('VPS_DISPOSABLE_TEST')!=='1'
    || !in_array(wp_get_environment_type(),['local','development'],true)) return;
add_action('acf/init',static function() {
    acf_add_local_field_group([
        'key'=>'group_vps7_fixture','title'=>'Sentinel compatibility fixture',
        'fields'=>[['key'=>'field_vps7_hours','label'=>'Office hours','name'=>'vps7_hours','type'=>'text']],
        'location'=>[[['param'=>'post_type','operator'=>'==','value'=>'post']]],
    ]);
});
function vps7_fixture_save($post) {
    update_field('field_vps7_hours','Weekdays',$post);
}
function vps7_fixture_dispatch($post) {
    do_action('vps7_fixture_saved',$post);
}
function vps7_fixture_entry($post) {
    do_action('vps7_fixture_request',$post);
}
add_action('vps7_fixture_saved','vps7_fixture_save');
add_action('vps7_fixture_request','vps7_fixture_dispatch');
