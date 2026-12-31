import {readFileSync} from 'node:fs';
import {loadNodeRuntime} from '@php-wasm/node';
import {bootWordPressAndRequestHandler} from '@wp-playground/wordpress';
const file=name=>new File([readFileSync(name)],'wp.zip')
let pid=40;
export async function boot(){
 const version=process.env.VP_PHP||'8.3';
 const req=await bootWordPressAndRequestHandler({
   createPhpRuntime:()=>loadNodeRuntime(version,{emscriptenOptions:{processId:++pid}}),
   siteUrl:'https://vibeport.test',phpVersion:version,maxPhpInstances:1,
   constants:{WP_DEBUG:true,WP_DEBUG_DISPLAY:true,DISABLE_WP_CRON:true,WP_HTTP_BLOCK_EXTERNAL:true,WP_ENVIRONMENT_TYPE:process.env.VP_ENVIRONMENT||'local'},
   wordPressZip:file('node_modules/@wp-playground/wordpress-builds/src/wordpress/wp-6.5.zip'),
   sqliteIntegrationPluginZip:file('node_modules/@wp-playground/cli/sqlite-database-integration.zip')
 })
 const php=await req.getPrimaryPhp()
 return {req,php}
}
