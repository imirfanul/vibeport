#!/usr/bin/env node
// Render-free link audit for an opted-in, disposable VibePort fixture only.
import {chromium} from 'playwright';
import {open} from 'node:fs/promises';
import {pathToFileURL} from 'node:url';
import {createHash} from 'node:crypto';

const marker='journeys-v1';
const fingerprint=s=>createHash('sha256').update(s.trim().toLowerCase().replace(/\s+/g,' ')).digest('hex');
function permitted(u,origin){
  return u.origin===origin&&!u.username&&!u.password&&!u.search&&u.pathname.length<=260&&
    /^\/(?:[A-Za-z0-9_-]+\/)*[A-Za-z0-9_-]*$/.test(u.pathname)&&
    !/(?:^|\/)(?:wp-[^/]*|logout|signout|customer-logout|add-to-cart|remove-item|feed|trackback)(?:\/|$)/i.test(u.pathname);
}
async function html(response){
  if(!/^text\/html\b/i.test(response.headers.get('content-type')||'')){
    await response.body?.cancel();return null;
  }
  const chunks=[];
  let size=0;
  for await(const chunk of response.body){
    size+=chunk.length;
    if(size>2097152)throw Error('HTML limit exceeded');
    chunks.push(chunk);
  }
  return Buffer.concat(chunks).toString('utf8');
}
export async function audit(start,limit=250){
  const root=new URL(start);
  if(root.hostname!=='127.0.0.1'||!root.port||!['http:','https:'].includes(root.protocol)||
    root.hash||!permitted(root,root.origin)||!Number.isInteger(limit)||limit<1||limit>1000)
    throw Error('Use a clean loopback fixture URL with a port and a limit from 1 to 1000.');
  const paths=[root.pathname],seen=new Set(paths),pages=new Map(),links=[],issues=[];
  const labels={title:new Map(),description:new Map()};
  let skipped=0,limited=false,anchorBudget=50000;
  const browser=await chromium.launch({executablePath:process.env.VP_CHROMIUM||undefined});
  try{
    const parser=await browser.newPage({serviceWorkers:'block'});
    await parser.route('**/*',route=>route.abort());
    // The parser has no ambient site credentials. Do not navigate to site pages or execute page scripts.
    for(const path of paths){
      const url=root.origin+path;
      const result={path};
      pages.set(path,result);
      let body;
      try{
        const r=await fetch(url,{redirect:'manual',signal:AbortSignal.timeout(10000),headers:{Accept:'text/html'}});
        result.status=r.status;
        if(!r.ok||r.headers.get('x-vibeport-fixture')!==marker){
          await r.body?.cancel();
          result.error=r.ok?'fixture_marker_missing':r.status>=300&&r.status<400?'redirect':'http_error';
          continue;
        }
        body=await html(r);
        if(body===null){result.error='not_html';continue;}
      }catch{result.error='unreadable';continue;}
      const data=await parser.evaluate(text=>{
        const dom=new DOMParser().parseFromString(text,'text/html');
        const take=(selector,attr)=>Array.from(dom.querySelectorAll(selector),n=>n.getAttribute(attr)||'');
        const refs=take('a[href],area[href]','href');
        const anchors=[...take('[id]','id'),...take('a[name]','name')];
        return {title:dom.title,description:dom.querySelector('meta[name="description" i]')?.content||'',
          base:dom.querySelector('base[href]')?.getAttribute('href')||'',h1:dom.querySelectorAll('h1').length,
          missingAlt:dom.querySelectorAll('img:not([alt])').length,anchors:anchors.slice(0,4000),
          refs:[...new Set(refs)].slice(0,1000),truncated:refs.length>1000,anchorLimit:anchors.length>4000};
      },body);
      result.anchors=new Set();
      for(const value of data.anchors){
        if(!anchorBudget||value.length>500){result.partial=true;continue;}
        result.anchors.add(value);
        anchorBudget--;
      }
      if(data.anchorLimit)result.partial=true;
      if(data.truncated||result.partial)limited=true;
      for(const key of Object.keys(labels)){
        if(!data[key].trim())issues.push({path,kind:'missing_'+key});
        else{
          const digest=fingerprint(data[key]),other=labels[key].get(digest);
          if(other)issues.push({path,kind:'duplicate_'+key,other});
          else labels[key].set(digest,path);
        }
      }
      if(data.h1!==1)issues.push({path,kind:'heading_count',count:data.h1});
      if(data.missingAlt)issues.push({path,kind:'missing_alt',count:data.missingAlt});
      let base;
      try{base=new URL(data.base,url);}catch{issues.push({path,kind:'invalid_base'});base=new URL(url);}
      for(const ref of data.refs){
        if(links.length>=25000){limited=true;break;}
        if(ref.length>1024){limited=true;continue;}
        let target;
        try{target=new URL(ref,base);}catch{issues.push({path,kind:'invalid_link'});continue;}
        if(!permitted(target,root.origin)){skipped++;continue;}
        const dest=target.pathname;
        if(!seen.has(dest)){
          if(paths.length>=limit){limited=true;continue;}
          paths.push(dest);seen.add(dest);
        }
        let fragment;
        try{fragment=decodeURIComponent(target.hash.slice(1));}catch{issues.push({path,kind:'invalid_fragment',dest});continue;}
        links.push({path,dest,fragment});
      }
    }
    if(pages.get(root.pathname).error)throw Error('Start with an accessible HTML page on an opted-in loopback fixture.');
    for(const {path,dest,fragment} of links){
      const target=pages.get(dest);
      if(target.error)issues.push({path,dest,kind:target.error,status:target.status});
      else if(fragment&&!target.anchors.has(fragment)&&fragment.toLowerCase()!=='top')
        issues.push({path,dest,kind:target.partial?'anchor_unchecked':'missing_anchor',anchor:/^[\w-]{1,80}$/.test(fragment)?fragment:'[redacted]'});
    }
    return {schema:'vibeport-link-audit-1',startedAtPath:root.pathname,checked:pages.size,links:links.length,skipped,limited,
      pages:[...pages.values()].map(({path,status,error})=>({path,status,error})),issues};
  }finally{await browser.close();}
}

if(process.argv[1]&&import.meta.url===pathToFileURL(process.argv[1]).href){
  const [url,output,limit='250',...rest]=process.argv.slice(2);
  if(!output?.endsWith('.json')||rest.length)throw Error('Usage: node link-audit.mjs URL NEW_REPORT.json [PAGE_LIMIT]');
  const report=await audit(url,Number(limit));
  const file=await open(output,'wx',0o600);
  try{await file.writeFile(JSON.stringify(report,null,2)+'\n');}finally{await file.close();}
  console.log(report.checked+' destinations, '+report.links+' links, '+report.issues.length+' findings, '+report.skipped+' skipped.');
  if(report.limited)process.exitCode=3;
  else if(report.issues.length)process.exitCode=2;
}
