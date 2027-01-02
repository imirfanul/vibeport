<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
global $wpdb;
if (get_option('vbp1_workspace_health')) {
    require_once __DIR__.'/vibeport.php';
    if (!\VibePort\WorkspaceHealth::disconnect()) {
        error_log('VibePort could not reach the workspace on uninstall. Revoke site health in the owner workspace.');
    }
}
if (!is_multisite()) remove_role('vbp1_reviewer');
wp_clear_scheduled_hook('vbp1_cleanup');
wp_clear_scheduled_hook('vbp1_workspace_health');
wp_clear_scheduled_hook('vbp1_sentinel_schedule');
wp_clear_scheduled_hook('vbp1_sentinel_resume');
foreach(['vbp1_','_transient_vbp1_','_transient_timeout_vbp1_'] as $prefix){
    $names=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",$wpdb->esc_like($prefix).'%'));
    foreach($names as $name)if(str_starts_with($name,$prefix))delete_option($name);
}

// Sentinel-owned tables only; existing VibePort option cleanup covers module options.
foreach(['vbp1_sentinel_refs','vbp1_sentinel_files','vbp1_sentinel_trace_sessions','vbp1_sentinel_trace_requests'] as $suffix){
    $table=$wpdb->prefix.$suffix;
    $wpdb->query("DROP TABLE IF EXISTS `".str_replace('`','``',$table)."`");
}
