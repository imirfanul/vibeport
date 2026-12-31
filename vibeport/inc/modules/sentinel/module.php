<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

// Local module of the VibePort workspace. No separate plugin, activation or connection.
foreach (['Scanner','Impact','Store','Discovery','AcfAudit','Jobs','StateLock','Telemetry','Visual','Regression','Manifest','Changes','Diagnostics','Graph','Validation','Review','Admin'] as $file) require_once __DIR__.'/'.$file.'.php';
Telemetry::init();
Admin::init();
if (defined('WP_CLI') && WP_CLI) require_once __DIR__.'/CLI.php';
