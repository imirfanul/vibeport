import {adminHttp} from "./admin-test.mjs";
import {stdioTest} from "./stdio.mjs";
import {checkHttp} from "./endtoend.mjs";
import {readFileSync, readdirSync, writeFileSync} from 'node:fs';
import {boot} from './boot.mjs';
const root='/wordpress/wp-content/plugins/vibeport';
try {
 const {php,req}=await boot();
 function copy(where=''){
   php.mkdirTree(root+where);
   for(const entry of readdirSync('../vibeport'+where,{withFileTypes:true})){
     const next=where+'/'+entry.name;
     if(entry.isDirectory())copy(next);
     else php.writeFile(root+next,readFileSync('../vibeport'+next));
   }
 }
 if(!process.env.VP_ZIP)copy();
 else {
   php.writeFile('/tmp/vibeport-release.zip',readFileSync(process.env.VP_ZIP));
   const installed=await php.run({code:"<?php require '/wordpress/wp-load.php'; require_once ABSPATH.'wp-admin/includes/file.php'; wp_set_current_user(1); WP_Filesystem(); $unzipped=unzip_file('/tmp/vibeport-release.zip',WP_PLUGIN_DIR); if(true!==$unzipped)throw new Exception('Cannot unpack plugin'); echo 'WordPress extracted plugin ZIP';"});
   if(installed.errors)throw Error(installed.errors);
   console.log(installed.text);
 }
 const run=async(code)=>{
   const r=await php.run({code});
   console.log(r.text);if(r.errors || r.exitCode){console.error(r.errors);throw Error('PHP errors');}
   if(/Fatal error|Warning:|Notice:|Deprecated:|FAILED/.test(r.text.replace(/<[^>]+>/g,'')))throw Error('Failed checks');
 }
 await run("<?php require '/wordpress/wp-load.php'; require_once ABSPATH.'wp-admin/includes/plugin.php'; wp_set_current_user(1); $ok=activate_plugin('vibeport/vibeport.php'); if(is_wp_error($ok)) wp_die($ok); echo 'Activation OK • PHP '.PHP_VERSION.' + WP '.$GLOBALS['wp_version'];");
 await run(readFileSync('suite.php','utf8'));
 for (const page of ["home","command","visual","sentinel","feedback","connections","studio","reviews","tools","activity","settings","preview"]) writeFileSync("render-"+page+".html",php.readFileAsText("/tmp/vbp-"+page+".html"));
 for(const k of ["shortcode_plugin","block_theme"])writeFileSync(k+".zip",php.readFileAsBuffer("/tmp/"+k+".zip"));
 await checkHttp(req,php);
 await stdioTest(req,php);
 await adminHttp(req,php);
 process.exit(0);
}catch(e){console.error(String(e).slice(-1400));process.exit(1);}
