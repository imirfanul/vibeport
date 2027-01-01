<?php
namespace VibePort\Sentinel;

// Standalone native CLI test. Simulate a writer just after the first file is read.
if (PHP_SAPI!=='cli' || defined('ABSPATH')) exit(1);
define('ABSPATH',__DIR__.'/');
define('WP_PLUGIN_DIR',sys_get_temp_dir().'/vps-'.bin2hex(random_bytes(12)));
require __DIR__.'/../vibeport/inc/modules/sentinel/Integrity.php';
function hash_file($algorithm,$file) {
    global $mutate;
    $digest=\hash_file($algorithm,$file);
    if ($mutate && $file===WP_PLUGIN_DIR.'/sample/a.txt') {
        $mutate=false;
        file_put_contents($file,'new');
    }
    return $digest;
}
$root=WP_PLUGIN_DIR.'/sample';
$path=WP_PLUGIN_DIR.'/sample.zip';
if (!mkdir($root,0700,true)) exit(1);
try {
    $zip=new \ZipArchive();
    if ($zip->open($path,\ZipArchive::CREATE)!==true) throw new \RuntimeException('Cannot create ZIP.');
    $zip->addFromString('sample/a.txt','old');
    $zip->addFromString('sample/b.txt','two');
    $zip->close();
    file_put_contents($root.'/a.txt','old');
    file_put_contents($root.'/b.txt','two');
    $mutate=false;
    if (Integrity::compare($path,'sample')['status']!=='match') throw new \RuntimeException('Stable match failed.');
    $mutate=true;
    try {
        Integrity::compare($path,'sample');
        throw new \RuntimeException('A concurrent edit went undetected.');
    } catch (\RuntimeException $e) {
        if (!str_contains($e->getMessage(),'Files changed during verification')) throw $e;
    }
    unlink($root.'/b.txt');
    file_put_contents($root.'/c.txt','extra');
    $result=Integrity::compare($path,'sample');
    if ($result['status']!=='different' || $result['changed']!==['a.txt'] ||
        $result['missing']!==['b.txt'] || $result['extra']!==['c.txt'])
        throw new \RuntimeException('Incorrect differences.');
    echo "PASS stable match, concurrent edit, changed, missing and extra files\n";
} finally {
    foreach ([$root.'/a.txt',$root.'/b.txt',$root.'/c.txt',$path] as $file) if (is_file($file)) unlink($file);
    rmdir($root);
    rmdir(WP_PLUGIN_DIR);
}
