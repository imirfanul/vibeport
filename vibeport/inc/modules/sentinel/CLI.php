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

\WP_CLI::add_command('vibeport sentinel test run',static function() {
    $j=Regression::status()['job'];
    if(!$j||($j['status']??'')!=='running')$j=Regression::start();
    if(is_wp_error($j))\WP_CLI::error($j->get_error_message());
    while(($j['status']??'')==='running'){
        $j=Regression::step($j['id']);
        if(is_wp_error($j))\WP_CLI::error($j->get_error_message());
        \WP_CLI::log($j['processed'].'/'.$j['total'].' evaluated');
    }
    \WP_CLI::line(wp_json_encode($j,JSON_PRETTY_PRINT));
    if(($j['status']??'')!=='complete'||array_filter($j['results'],static fn($r)=>$r['status']!=='pass'))\WP_CLI::halt(1);
});
\WP_CLI::add_command('vibeport sentinel release validate',static function(){
    $gate=Regression::gate();
    \WP_CLI::line(wp_json_encode($gate,JSON_PRETTY_PRINT));
    if($gate['status']!=='evidence_passed')\WP_CLI::halt(1);
});
\WP_CLI::add_command('vibeport sentinel snapshot export',static function(){
    $m=Manifest::export();
    if(is_wp_error($m))\WP_CLI::error($m->get_error_message());
    \WP_CLI::line(wp_json_encode($m,JSON_PRETTY_PRINT));
});
\WP_CLI::add_command('vibeport sentinel snapshot compare',static function($args,$assoc){
    $path=$assoc['file']??'';
    if(!is_string($path)||!is_file($path)||!is_readable($path))\WP_CLI::error('Provide a readable local manifest with --file=/path/to/manifest.json.');
    $raw=file_get_contents($path,false,null,0,Manifest::MAX_BYTES+1);
    if(!is_string($raw)||strlen($raw)>Manifest::MAX_BYTES)\WP_CLI::error('Manifest exceeds upload limit.');
    $m=json_decode($raw,true,64);
    if(!is_array($m))\WP_CLI::error('Invalid manifest JSON.');
    $r=Manifest::compare($m);
    if(is_wp_error($r))\WP_CLI::error($r->get_error_message());
    \WP_CLI::line(wp_json_encode($r,JSON_PRETTY_PRINT));
});
