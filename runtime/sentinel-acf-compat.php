<?php
// Run with wp eval-file only on a disposable, local WordPress installation.
if (!defined('WP_CLI') || !WP_CLI || getenv('VPS_DISPOSABLE_TEST')!=='1'
    || !in_array(wp_get_environment_type(),['local','development'],true)) exit(1);
if (!function_exists('vps7_fixture_entry') || !function_exists('acf_get_field')) {
    WP_CLI::error('Install the test MU fixture and activate ACF first.');
}
$scan=VibePort\Sentinel\Jobs::start(true);
while (!is_wp_error($scan) && $scan['status']==='running') $scan=VibePort\Sentinel\Jobs::step($scan['id']);
if (is_wp_error($scan) || $scan['status']!=='complete') WP_CLI::error('Scan failed.');
$report=VibePort\Sentinel\Jobs::impact('acf','vps7_hours');
if (is_wp_error($report) || !in_array('field_vps7_hours',array_column($report['fields'],'key'),true)) {
    WP_CLI::error('Field name did not resolve to the fixture key.');
}
$hooks=array_column($report['graph']['edges'],'hook');
if (!in_array('vps7_fixture_saved',$hooks,true) || !in_array('vps7_fixture_request',$hooks,true)) {
    WP_CLI::error('The fixture callback chain was absent.');
}
$post=wp_insert_post(['post_title'=>'Temporary Sentinel fixture','post_status'=>'draft'],true);
if (is_wp_error($post)) WP_CLI::error('Fixture creation failed.');
try {
    vps7_fixture_entry($post);
    $ok=get_field('vps7_hours',$post)==='Weekdays' && get_post_meta($post,'vps7_hours',true)==='Weekdays';
} finally {
    wp_delete_post($post,true);
}
if (!$ok) WP_CLI::error('Stored value mismatch.');
WP_CLI::success('ACF field alias, two-level graph and callback save verified.');
