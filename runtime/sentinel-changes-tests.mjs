import {execFileSync} from 'node:child_process';
import {mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync, renameSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join,resolve} from 'node:path';
import assert from 'node:assert/strict';
import {boot} from './boot.mjs';

const tmp=mkdtempSync(join(tmpdir(),'vibeport-git-'));
const git=(...args)=>execFileSync('git',['-c','user.name=Fixture','-c','user.email=qa@example.invalid',...args],{cwd:tmp});
const report=(...args)=>JSON.parse(execFileSync('python3',[resolve('../companion/sentinel/changes.py'),...args],{cwd:tmp}));
const code="<?php function sentinel_fixture(){ get_option('clinic_hours'); get_field('field_city'); }\n";
let changes;
try {
  git('init','-q');
  writeFileSync(join(tmp,'clinic hours.php'),'<?php // previous');
  git('add','.');git('commit','-qm','base');
  writeFileSync(join(tmp,'clinic hours.php'),code);
  git('commit','-qam','edit');
  writeFileSync(join(tmp,'clinic hours.php'),'uncommitted');
  changes=report('HEAD~1','--prefix','mu-plugins');
  assert.equal(changes.files[0].path,'mu-plugins/clinic hours.php');
  assert.equal(changes.files[0].change,'M');
  renameSync(join(tmp,'clinic hours.php'),join(tmp,'new.php'));
  git('add','.');git('commit','-qm','move');
  assert.deepEqual(report('HEAD~1').files.map(f=>f.change).sort(),['A','D']);
  console.log('PASS Git diff preserves spaces and reports both sides of a rename');
} finally {rmSync(tmp,{recursive:true,force:true});}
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
php.mkdirTree('/wordpress/wp-content/mu-plugins');
php.writeFile('/wordpress/wp-content/mu-plugins/clinic hours.php',code);
php.writeFile('/tmp/changes.json',JSON.stringify(changes));
php.writeFile('/tmp/check.php',readFileSync('sentinel-changes-test.php'));
const r=await php.run({code:"<?php define('VPS_DISPOSABLE_TEST',true);require '/tmp/check.php';"});
console.log(r.text);
if(r.exitCode||r.errors||/Fatal error|Warning:|Notice:|Deprecated:|FAILED/.test(r.text)||!r.text.includes('GIT CHECKS PASSED'))
  throw new Error(r.errors||'Change suite failed');
const summary=JSON.parse(php.readFileAsText('/tmp/summary.json'));
if(process.env.VP_SUMMARY)writeFileSync(process.env.VP_SUMMARY,JSON.stringify(summary,null,2));
await php.exit();
