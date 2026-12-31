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

// Only a local JSON report crosses the boundary between the Git checkout and WordPress.
$readChanges=static function(array $assoc): array {
    $path=$assoc['file']??'';
    if (!is_string($path)||!stream_is_local($path)||!is_file($path)||!is_readable($path))
        \WP_CLI::error('Provide a readable local Git report with --file=/path/to/changes.json.');
    $raw=file_get_contents($path,false,null,0,Changes::MAX_BYTES+1);
    if (!is_string($raw)||strlen($raw)>Changes::MAX_BYTES) \WP_CLI::error('Cannot read Git report within 256 KiB.');
    $input=json_decode($raw,true,8);
    if (!is_array($input)) \WP_CLI::error('Invalid Git report JSON.');
    return $input;
};
\WP_CLI::add_command('vibeport sentinel changes plan',static function($args,$assoc)use($readChanges) {
    $plan=Changes::plan($readChanges($assoc));
    if (is_wp_error($plan)) \WP_CLI::error($plan->get_error_message());
    \WP_CLI::line(wp_json_encode($plan,JSON_PRETTY_PRINT));
});
\WP_CLI::add_command('vibeport sentinel changes check',static function($args,$assoc)use($readChanges) {
    $policy=$assoc['policy']??'standard';
    $min=filter_var($assoc['min-tests']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>Regression::MAX_TESTS]]);
    if (!in_array($policy,['standard','strict'],true)||$min===false)
        \WP_CLI::error('Use --policy=standard or --policy=strict and --min-tests=1..30.');
    $input=$readChanges($assoc);
    $job=Regression::start($input);
    if (is_wp_error($job)) \WP_CLI::error($job->get_error_message());
    while ($job['status']==='running') {
        $job=Regression::step($job['id']);
        if (is_wp_error($job)) \WP_CLI::error($job->get_error_message());
    }
    $plan=Changes::plan($input);
    if (is_wp_error($plan)) \WP_CLI::error($plan->get_error_message());
    $gate=Regression::gate();
    $reasons=$gate['reasons'];
    if ($job['status']!=='complete'||$job['id']!==$gate['run_id']||$job['scan_id']!==$plan['scan_id'])
        $reasons[]='Evidence changed or the run did not complete.';
    if ($gate['evaluated']<$min) $reasons[]='Minimum test count was not reached.';
    if ($policy==='strict' && $plan['warnings']) $reasons[]='Strict policy requires resolution of every change warning.';
    $out=['status'=>$reasons?'blocked':'evidence_passed','policy'=>$policy,'min_tests'=>$min,
        'base'=>$plan['base'],'head'=>$plan['head'],'summary'=>$plan['summary'],
        'results'=>array_count_values(array_column($job['results'],'status')),
        'reasons'=>$reasons,'warnings'=>array_values(array_unique(array_merge($plan['warnings'],$gate['warnings'])))];
    \WP_CLI::line(wp_json_encode($out,JSON_PRETTY_PRINT));
    if ($reasons) \WP_CLI::halt(1);
});
unset($readChanges);

\WP_CLI::add_command('vibeport sentinel staging validate',static function() {
    $step=Validation::start();
    while (!is_wp_error($step) && $step['phase']!=='complete') {
        $step=Validation::step($step['scan'],$step['run']);
    }
    if (is_wp_error($step)) \WP_CLI::error($step->get_error_message());
    $gate=$step['gate'];
    \WP_CLI::line(wp_json_encode(['status'=>$gate['status'],'outcomes'=>$step['outcomes'],
        'reasons'=>$gate['reasons'],'warnings'=>$gate['warnings']],JSON_PRETTY_PRINT));
    if ($gate['status']!=='evidence_passed') \WP_CLI::halt(1);
});

$importBrowser=static function($args,$assoc) {
    $path=$assoc['file']??'';
    $id=$assoc['test']??'';
    if (!is_string($id) || !wp_is_uuid($id,4) || !is_string($path) || !stream_is_local($path) || !is_file($path) || !is_readable($path))
        \WP_CLI::error('Provide --test=UUID and --file=/path/to/sentinel.json.');
    $raw=file_get_contents($path,false,null,0,4097);
    if (!is_string($raw) || strlen($raw)>4096 || !is_array($input=json_decode($raw,true,8)))
        \WP_CLI::error('Expected a browser result JSON file up to 4 KiB.');
    $result=Regression::importVisual($id,$input);
    if (is_wp_error($result)) \WP_CLI::error($result->get_error_message());
    \WP_CLI::success('Browser result saved. Run the suite to evaluate it.');
};
\WP_CLI::add_command('vibeport sentinel visual import',$importBrowser);
\WP_CLI::add_command('vibeport sentinel browser import',$importBrowser);
unset($importBrowser);

\WP_CLI::add_command('vibeport sentinel integrity check',static function($args,$assoc) {
    try {
        $result=Integrity::compare($assoc['file']??'',$assoc['plugin']??'',isset($assoc['approved']));
    } catch (\Throwable $e) { \WP_CLI::error($e->getMessage()); return; }
    \WP_CLI::line(wp_json_encode($result,JSON_PRETTY_PRINT));
    if ($result['status']!=='match') \WP_CLI::halt(1);
});
