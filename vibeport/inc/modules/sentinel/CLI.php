<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

\WP_CLI::add_command('vibeport sentinel scan',static function($args,$assoc) {
    $status=Jobs::status();
    $job=$status['job'];
    if (!$job || $job['status']!=='running') $job=Jobs::start(isset($assoc['full']));
    if (is_wp_error($job)) \WP_CLI::error($job->get_error_message());
    while ($job['status']==='running') {
        $job=Jobs::step($job['id']);
        if (is_wp_error($job)) \WP_CLI::error($job->get_error_message());
        \WP_CLI::log($job['processed'].'/'.$job['total'].' files; '.$job['references'].' references');
    }
    \WP_CLI::success('Scan completed. Check coverage limits and exclusions.');
});
\WP_CLI::add_command('vibeport sentinel status',static function() { \WP_CLI::line(wp_json_encode(Jobs::status(),JSON_PRETTY_PRINT)); });
\WP_CLI::add_command('vibeport sentinel impact',static function($args,$assoc) {
    $kind=$assoc['kind']??'acf'; $target=$assoc['target']??'';
    if (!in_array($kind,['acf','option','site-option','post-meta','term-meta','hook','shortcode','post-type','taxonomy','block'],true)||!preg_match('/\A[A-Za-z0-9_][A-Za-z0-9_.:\/-]{0,159}\z/D',$target)) \WP_CLI::error('Provide --kind and --target with a supported literal identifier.');
    $report=Jobs::impact($kind,$target);
    if (is_wp_error($report)) \WP_CLI::error($report->get_error_message());
    \WP_CLI::line(wp_json_encode($report,JSON_PRETTY_PRINT));
});
