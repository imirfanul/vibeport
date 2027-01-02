<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

// Local module of the VibePort workspace. No separate plugin, activation or connection.
foreach (['Scanner','Impact','Store','Discovery','AcfAudit','Jobs','StateLock','Telemetry','Visual','Regression','Schedule','Manifest','Changes','Diagnostics','Graph','Validation','Review','Reviewer','Journey','Integrity','Report','Admin'] as $file) require_once __DIR__.'/'.$file.'.php';
Telemetry::init();
Admin::init();
Reviewer::init();
Journey::init();
Schedule::init();
if (defined('WP_CLI') && WP_CLI) require_once __DIR__.'/CLI.php';
