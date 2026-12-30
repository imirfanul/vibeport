#!/usr/bin/env node
import { chromium } from 'playwright';
import { PNG } from 'pngjs';
import pixelmatch from 'pixelmatch';
import { createRequire } from 'node:module';
import { readFile, writeFile, mkdir, stat } from 'node:fs/promises';
import { join, resolve } from 'node:path';
const require = createRequire(import.meta.url);
const [pageUrl, directory, operation='check'] = process.argv.slice(2);
if (!pageUrl || !directory || !['baseline','check'].includes(operation)) throw Error('Pass a URL, an output directory, and baseline or check.');
const url = new URL(pageUrl);
const root = resolve(directory);
if (!['https:', 'http:'].includes(url.protocol)||url.password||url.username) throw Error('Supply a public page without credentials.');
if (url.protocol !== 'https:' && !['127.0.0.1','localhost'].includes(url.hostname)) throw Error('Use HTTPS except on loopback.');
const maxChange=Number(process.env.VP_MAX_CHANGE??0.02);
if (!Number.isFinite(maxChange)||maxChange<0||maxChange>1)throw Error('VP_MAX_CHANGE must be a fraction between 0 and 1.');
await mkdir(root,{recursive:true});
const browser=await chromium.launch({executablePath:process.env.VP_CHROMIUM||undefined,headless:true});
const report = {page:url.origin+url.pathname,operation,maxChange,devices:[]};
try {
  for(const [name,width,height] of [['mobile',390,844],['tablet',820,1180],['desktop',1440,1000]]) {
    const page=await browser.newPage({viewport:{width,height},deviceScaleFactor:1,reducedMotion:'reduce',serviceWorkers:'block'});
    if(process.env.VP_SAME_ORIGIN==='1')await page.route('**/*',r=>new URL(r.request().url()).origin===url.origin?r.continue():r.abort());
    const jsErrors=[];page.on('pageerror',e=>jsErrors.push(e.name));
    const r=await page.goto(url.href,{waitUntil:'load',timeout:45000});
    if(!r||!r.ok())throw Error('Page did not load. HTTP '+r?.status());
    await page.evaluate(async()=>{await document.fonts.ready;await Promise.allSettled(Array.from(document.images).filter(i=>i.complete).map(i=>i.decode()));});
    await page.addStyleTag({content:'*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important}'});
    const details=await page.evaluate(()=>({
      title:document.title,
      overflow:Math.max(0,document.documentElement.scrollWidth-innerWidth),
      h1:document.querySelectorAll('h1').length,
      missingAlt:document.querySelectorAll('img:not([alt])').length,
      failedImages:Array.from(document.images).filter(i=>i.complete&&!i.naturalWidth).length,
      layoutHeight:document.documentElement.scrollHeight,
      navigationMs:Math.round(performance.getEntriesByType('navigation')[0].duration),
      targets:Array.from(document.querySelectorAll('a,button,input,select')).filter(e=>{const b=e.getBoundingClientRect();return b.width>0&&b.height>0&&(b.width<24||b.height<24);}).length
    }));
    const image=await page.screenshot({animations:'disabled',fullPage:details.layoutHeight<=10000});
    const baseline=join(root,name+'-baseline.png');
    await writeFile(join(root,name+'-'+operation+'.png'),image);
    const row={name,width,height,...details,jsErrors};
    if(operation==='check'){
      try{await stat(baseline);}catch{throw Error('Capture a baseline first.');}
      const one=PNG.sync.read(await readFile(baseline));const two=PNG.sync.read(image);
      const w=Math.max(one.width,two.width),h=Math.max(one.height,two.height);
      const pad=src=>{const dst=new PNG({width:w,height:h});dst.data.fill(255);PNG.bitblt(src,dst,0,0,src.width,src.height,0,0);return dst;};
      const diff=new PNG({width:w,height:h});
      row.changedPixels=pixelmatch(pad(one).data,pad(two).data,diff.data,w,h,{threshold:0.1});
      row.changeRatio=row.changedPixels/(w*h);row.heightDelta=two.height-one.height;
      await writeFile(join(root,name+'-diff.png'),PNG.sync.write(diff));
      if(row.changeRatio>maxChange||row.overflow>0)process.exitCode=2;
    }
    await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
    row.accessibility=await page.evaluate(async()=>{
      const result=await window.axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21aa','wcag22aa']}});
      return result.violations.map(item=>({id:item.id,impact:item.impact,help:item.help,learnMore:item.helpUrl,count:item.nodes.length,selectors:item.nodes.slice(0,10).map(x=>x.target)}));
    });
    report.devices.push(row);await page.close();
  }
  await writeFile(join(root,operation+'.json'),JSON.stringify(report,null,2));
  console.log(report.devices.map(d=>[d.name,'overflow='+d.overflow,'accessibility='+d.accessibility.length,'changed='+(d.changeRatio??'-')].join(' ')).join('\n'));
}finally {await browser.close();}
