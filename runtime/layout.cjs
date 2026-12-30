const {chromium}=require('playwright');
const {readFileSync}=require('fs');
(async()=>{
 const browser=await chromium.launch({executablePath:await (await import('@sparticuz/chromium')).default.executablePath(),args:['--no-sandbox','--disable-dev-shm-usage']});
 try{
 const page=await browser.newPage();
 const issues=[];
 page.on('pageerror',e=>issues.push(String(e)));
 for(const screen of [1150,390]){
   await page.setViewportSize({width:screen,height:920});
   for(const name of ['home','command','visual','feedback','studio','connections','reviews','tools','activity','settings','preview']){
     await page.goto('about:blank');
     await page.setContent('<!doctype html><html><meta charset="utf-8"><style>body{font:13px -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;background:#f5f7f5}</style><body class="toplevel_page_vibeport">'+readFileSync('render-'+name+'.html','utf8')+'</body></html>');
     await page.addStyleTag({path:'../vibeport/assets/workspace.css'});
     await page.addScriptTag({path:'../vibeport/assets/workspace.js'});
     const extra=await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth);
     if(extra>0)issues.push(name+' overflow by '+extra+' at '+screen);
     if(name!=='preview' && screen===390){
       const toggle=page.locator('#vp-menu-toggle');
       if(!await toggle.isVisible())throw Error('No mobile menu on '+name);
       await toggle.click();
       const entries=page.locator('#vp-navigation a:visible');
       if(await entries.count()!==10||await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))issues.push('mobile navigation '+name);
       await entries.last().press('Escape');
       if(await entries.count() || !await toggle.evaluate(n=>n===document.activeElement))issues.push('menu close '+name);
     }
     if(name==='tools'){
       await page.fill('#vp-search','new_draft');
       if(await page.locator('details:visible').count()!==1)issues.push('catalog search');
     }
     if(name==='studio'){
       await page.locator('select').first().selectOption('edit_content');
       if(!await page.locator('input[name=target]').first().isVisible())issues.push('mode binding');
     }
     if(name==='preview'){
       const frame=page.frames()[1];
       if(!frame||!(await frame.locator('body').textContent()).includes('Make your first visit count'))issues.push('preview');
     }
     if(name==='home'||name==='studio')await page.screenshot({path:'preview-'+name+'-'+screen+'.png',fullPage:true});
   }
 }
 console.log('UI findings',issues);if(issues.length)process.exitCode=1;
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
