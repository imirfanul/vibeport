<?php
namespace VibePort\Sentinel;
defined('ABSPATH') || exit;

// Local module of the VibePort workspace. No separate plugin, activation or connection.
foreach (['Scanner','Impact','Store','Discovery','AcfAudit','Jobs','Admin'] as $file) require_once __DIR__.'/'.$file.'.php';
Admin::init();
if (defined('WP_CLI') && WP_CLI) require_once __DIR__.'/CLI.php';
