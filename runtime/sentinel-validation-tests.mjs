import {readFileSync,readdirSync} from 'node:fs';
import {boot} from './boot.mjs';
const {php}=await boot();
const root='/wordpress/wp-content/plugins/vibeport';
function copy(rel=''){
  php.mkdirTree(root+rel);
  for(const e of readdirSync('../vibeport'+rel,{withFileTypes:true})){
    const p=rel+'/'+e.name;
    if(e.isDirectory())copy(p);else php.writeFile(root+p,readFileSync('../vibeport'+p));
  }
}
copy();
php.writeFile('/tmp/validation.php',readFileSync('sentinel-validation-test.php'));
const r=await php.run({code:"<?php define('VPS_DISPOSABLE_TEST',true);require '/tmp/validation.php';"});
console.log(r.text);
if(r.exitCode||r.errors||/Fatal error|Warning:|Notice:|Deprecated:|FAILED/.test(r.text)||!r.text.includes('STAGING VALIDATION PASSED'))
  throw new Error(r.errors||'Validation suite failed');
await php.exit();
