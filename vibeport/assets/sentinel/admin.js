(() => {
  'use strict';
  const root = document.getElementById('vps-app');
  if (!root) return;
  const kinds = {'acf':'ACF field','option':'Option','site-option':'Network option','post-meta':'Post metadata','term-meta':'Term metadata','hook':'Hook','shortcode':'Shortcode','post-type':'Post type','taxonomy':'Taxonomy','block':'Block'};
  const state={tab:'overview',status:{job:null,snapshot:null},busy:false,stop:false,error:'',notice:'',kind:'',q:'',page:1,refs:null,fields:null,impact:null,impactKind:'acf',symbol:'',request:0};
  const make=(tag,cls,txt)=>{const el=document.createElement(tag); if(cls)el.className=cls;if(txt!==undefined)el.textContent=String(txt);return el;};
  const add=(parent,...items)=>{items.filter(Boolean).forEach(item=>parent.append(item));return parent;};
  const button=(text,fn,cls='vps-btn')=>{const b=make('button',cls,text);b.type='button';b.addEventListener('click',fn);return b;};
  const chip=(text,cls='')=>make('span','vps-chip '+cls,text);
  const card=(head,desc)=>add(make('section','vps-card'),make('h2','',head),desc?make('p','vps-muted',desc):null);
  const wait=ms=>new Promise(r=>setTimeout(r,ms));
  function url(path,params={}) {
    const base=new URL(VPS_CONFIG.root,location.origin);
    if(base.searchParams.has('rest_route')) {
      base.searchParams.set('rest_route',base.searchParams.get('rest_route').replace(/\/$/,'')+'/'+path.replace(/^\//,''));
    } else base.pathname=base.pathname.replace(/\/$/,'')+'/'+path.replace(/^\//,'');
    for(const [k,v] of Object.entries(params)) if(v!==''&&v!=null)base.searchParams.set(k,String(v));
    return base.toString();
  }
  async function api(path,method='GET',data,params) {
    const r=await fetch(url(path,params),{method,credentials:'same-origin',headers:{'X-WP-Nonce':VPS_CONFIG.nonce,'Content-Type':'application/json'},...(data!==undefined?{body:JSON.stringify(data)}:{})});
    let value; try {value=await r.json();} catch {throw Error('Unexpected server response. Check the WordPress REST API.');}
    if(!r.ok){const e=Error(value.message||'Request failed');e.status=r.status;throw e;}return value;
  }
  async function refresh(){state.status=await api('status');}
  async function runScan(start,full=false) {
    if(state.busy)return;
    state.busy=true;state.stop=false;state.error='';state.notice='';render();
    try {
      if(start)state.status.job=await api('scan','POST',{full});
      else await refresh();
      render();
      while(state.status.job?.status==='running'&&!state.stop) {
        try {state.status.job=await api('scan/'+state.status.job.id+'/step','POST');render();}
        catch(e){if(e.status===409){await wait(800);await refresh();continue;}throw e;}
        await wait(100);
      }
      await refresh();state.refs=null;state.fields=null;state.audit=null;state.impact=null;
      if(state.status.job?.status==='complete')state.notice='Scan complete. Evidence is available in References and Impact Lab.';
      else if(state.stop)state.notice='Scan paused. Resume whenever you are ready.';
    } catch(e){state.error=e.message;}
    finally{state.busy=false;render();if(state.tab==='references')loadRefs();if(state.tab==='acf')loadFields();}
  }
  async function cancelScan() {
    if(state.busy||!state.status.job)return;
    state.busy=true;state.notice='';state.error='';render();
    try{await api('scan/'+state.status.job.id+'/cancel','POST');await refresh();state.notice='Scan cancelled. Your previous completed index was retained.';}
    catch(e){state.error=e.message;}finally{state.busy=false;render();}
  }
  async function loadRefs() {
    const serial=++state.request;
    state.error='';state.refs=null;render();
    try {const r=await api('references','GET',undefined,{kind:state.kind,q:state.q,page:state.page});if(serial===state.request)state.refs=r;}
    catch(e){if(serial===state.request)state.error=e.message;}if(serial===state.request)render();
  }
  async function loadFields(){const serial=++state.request;state.fields=null;state.audit=null;render();try{const [f,a]=await Promise.all([api('fields'),state.status.snapshot?api('acf-audit'):Promise.resolve(null)]);if(serial===state.request){state.fields=f;state.audit=a;}}catch(e){if(serial===state.request)state.error=e.message;}if(serial===state.request)render();}
  async function analyze() {
    if(state.busy)return;
    if(!/^[A-Za-z0-9_][A-Za-z0-9_.:/-]{0,159}$/.test(state.symbol)){state.error='Enter a valid literal identifier.';render();return;}
    state.error='';state.impact=null;state.busy=true;render();
    try{const target=state.symbol,kind=state.impactKind;state.impact={...await api('impact','POST',{kind,symbol:target}),target,kind};}
    catch(e){state.error=e.message;}finally{state.busy=false;render();}
  }
  function go(tab){state.request++;state.tab=tab;state.error='';render();if(tab==='references')loadRefs();if(tab==='acf')loadFields();}
  function openImpact(kind,symbol){state.impactKind=kind;state.symbol=symbol;state.impact=null;go('impact');analyze();}
  function metric(label,value){return add(make('div','vps-metric'),make('span','vps-muted',label),make('strong','',value));}
  function select(selected,items,change,all=false) {
    const e=make('select','vps-input');
    if(all){const o=make('option','','All reference types');o.value='';e.append(o);}
    for(const [key,label] of Object.entries(items)){const o=make('option','',label);o.value=key;e.append(o);}
    e.value=selected;e.addEventListener('change',()=>change(e.value));return e;
  }
  function textInput(value,placeholder,onChange){const e=make('input','vps-input');e.type='text';e.placeholder=placeholder;e.value=value;e.maxLength=160;e.addEventListener('input',()=>onChange(e.value));return e;}
  function table(headers,rows) {
    const wrapper=make('div','vps-table-wrap');const t=make('table','vps-table');const head=make('thead');const tr=make('tr');
    headers.forEach(h=>tr.append(make('th','',h)));head.append(tr);t.append(head);
    const body=make('tbody');rows.forEach(row=>{const tr=make('tr');row.forEach(cell=>{const td=make('td');td.append(cell instanceof Node?cell:make('span','',cell??'—'));tr.append(td);});body.append(tr);});t.append(body);wrapper.append(t);return wrapper;
  }
  function evidenceTable(rows){return table(['Selector','Reference','Source evidence','Confidence',''],rows.map(r=>[
    add(make('div'),make('code','',r.symbol||'(dynamic / unresolved)'),make('div','vps-small',kinds[r.kind]||r.kind)),
    add(make('div'),make('strong','',r.api+'()'),make('div','vps-small',r.operation)),
    add(make('div'),make('code','vps-path',r.file),make('div','vps-small','Line '+r.line)),
    chip(r.confidence,r.confidence==='unresolved'?'warn':''),
    r.symbol?button('Analyze',()=>openImpact(r.kind,r.symbol),'vps-btn vps-small-btn'):make('span','vps-muted','—')
  ]));}
  function overview(main) {
    const s=state.status.snapshot,j=state.status.job;
    const top=card('Source intelligence','Index source references in active themes, active plugins and must-use plugins. Sentinel does not execute or modify scanned files.');
    const controls=make('div','vps-actions');
    if(j?.status==='running'){
      const progress=make('progress','vps-progress');progress.max=Math.max(j.total,1);progress.value=j.processed;progress.setAttribute('aria-label','Scan progress');
      add(top,add(make('div','vps-progress-line'),make('strong','',j.processed+' / '+j.total+' files'),make('span','vps-muted',j.references+' references')),progress);
      if(state.busy)controls.append(button('Pause after current batch',()=>{state.stop=true;},'vps-btn'));
      else {const resume=button('Resume scan',()=>runScan(false),'vps-btn primary');resume.disabled=VPS_CONFIG.paused;add(controls,resume,button('Cancel scan',cancelScan,'vps-btn'));}
    }else{const b=button(s?'Run incremental scan':'Start first scan',()=>runScan(true),'vps-btn primary');b.disabled=state.busy||VPS_CONFIG.paused;controls.append(b);if(s){const full=button('Full rescan',()=>runScan(true,true));full.disabled=state.busy||VPS_CONFIG.paused;controls.append(full);}}
    if(VPS_CONFIG.paused)top.append(make('p','vps-warning','VibePort is paused. Resume it in Settings before starting or continuing a scan.'));add(top,controls);main.append(top);
    if(!s){main.append(add(make('section','vps-empty'),make('h2','','No completed index yet'),make('p','vps-muted','Start a scan to unlock the reference inventory and impact reports.')));return;}
    main.append(add(make('div','vps-metrics'),metric('Files processed',s.processed+' / '+s.total),metric('References indexed',s.references),metric('ACF definitions',s.field_count),metric('Snapshot',new Date(s.finished).toLocaleDateString())));
    const perf=card('Incremental indexing','Every selected PHP file is re-read and hashed. Only changed, new or previously truncated files are parsed again.');add(perf,add(make('div','vps-metrics'),metric('Parsed',s.parsed??0),metric('Reused',s.reused??0),metric('Changed / new',(s.changed??0)+' / '+(s.new??0)),metric('No longer indexed',s.not_in_current_index??0)));if(s.mode==='full')perf.append(make('p','vps-muted','Full scan baseline; change counts apply to subsequent incremental scans.'));main.append(perf);
    const coverage=card('Scan coverage','The snapshot is limited to recognized literal calls and unresolved call sites, not a complete dependency graph.');
    add(coverage,chip(s.limited||Object.keys(s.skips||{}).length?'Coverage limited':'Selected scope scanned','warn'),make('h3','','Indexed components'));
    const list=make('ul','vps-scope');(s.scope||[]).forEach(x=>list.append(make('li','',x)));coverage.append(list);
    const reasons=Object.entries(s.skips||{});if(reasons.length)add(coverage,make('h3','','Skipped entries'),table(['Reason','Count'],reasons.map(([k,v])=>[k.replaceAll('_',' '),v])));
    main.append(coverage);
  }
  function references(main) {
    const section=card('Source references','Search recorded API calls and inspect file-and-line evidence. Dynamic calls remain unresolved.');
    const form=make('form','vps-filter');const q=textInput(state.q,'Find selector, file or API…',v=>state.q=v);const label=make('label','vps-sr','Search references');q.setAttribute('aria-label','Search references');
    const type=select(state.kind,kinds,v=>{state.kind=v;state.page=1;loadRefs();},true);type.setAttribute('aria-label','Reference type');
    const submit=make('button','vps-btn primary','Search');submit.type='submit';form.addEventListener('submit',e=>{e.preventDefault();state.page=1;loadRefs();});
    add(form,label,q,type,submit);section.append(form);
    if(!state.refs)section.append(make('p','vps-muted','Loading references…'));
    else {
      const r=state.refs;section.append(make('p','vps-muted',r.total+' matching references'));
      if(r.rows.length)section.append(evidenceTable(r.rows));else section.append(make('p','vps-muted','No references match this filter.'));
      const p=make('div','vps-actions');const prev=button('Previous',()=>{state.page--;loadRefs();});prev.disabled=state.page<=1;const next=button('Next',()=>{state.page++;loadRefs();});next.disabled=state.page>=Math.ceil(r.total/r.per_page);add(p,prev,make('span','vps-muted','Page '+r.page),next);section.append(p);
    }main.append(section);
  }
  function acf(main) {
    const section=card('ACF field inventory','Field definitions exposed by active ACF at scan time. Select a key to trace both key and name references.');
    const f=state.fields;if(!f)section.append(make('p','vps-muted','Loading field definitions…'));
    else if(!f.available)section.append(make('p','vps-muted','ACF definitions were unavailable during the scan. PHP ACF calls can still be searched in References.'));
    else {
      add(section,make('p','vps-muted',f.fields.length+' definitions'+(f.limited?' · inventory capped':'')));
      if(f.fields.length)section.append(table(['Field','Key','Type','Group',''],f.fields.map(x=>[x.name||'(unnamed)',make('code','',x.key),x.type,x.group,button('Analyze',()=>openImpact('acf',x.key),'vps-btn vps-small-btn')])));
      else section.append(make('p','vps-muted','No field definitions discovered.'));
    }main.append(section);
    const a=state.audit;if(!a)return;
    const checks=card('ACF definition audit','Compare recognized selectors with active field definitions and JSON in the active themes’ standard acf-json folders. Findings are review candidates, not proof that a field is broken.');
    checks.append(add(make('div','vps-metrics'),metric('Active definitions',a.active_fields),metric('JSON definitions',a.json_fields),metric('JSON files read',a.json_files-a.json_skipped),metric('Review candidates',a.findings.length)));
    if(!a.available||a.limited||a.json_skipped)checks.append(make('p','vps-warning','Some definition sources were unavailable, excluded or capped. Verify against the live ACF configuration.'));
    if(a.findings.length)checks.append(table(['Finding','Selector','Evidence',''],a.findings.map(f=>[add(make('div'),chip(f.type.replaceAll('_',' '),'warn'),make('p','vps-muted',f.message)),make('code','',f.selector),f.evidence.join(' · '),button('Analyze',()=>openImpact('acf',f.selector),'vps-btn vps-small-btn')])));else checks.append(make('p','vps-muted','No review candidates found in the current coverage.'));main.append(checks);
  }
  function impact(main) {
    const section=card('Impact Lab','Explore a hypothetical change to a selector. This report never performs the change.');
    const form=make('form','vps-filter');const input=textInput(state.symbol,'e.g. office_hours',v=>state.symbol=v);input.setAttribute('aria-label','Target identifier');
    const kind=select(state.impactKind,kinds,v=>state.impactKind=v);kind.setAttribute('aria-label','Target type');
    const b=make('button','vps-btn primary',state.busy?'Analyzing…':'Analyze change');b.type='submit';b.disabled=state.busy||!state.status.snapshot;form.addEventListener('submit',e=>{e.preventDefault();analyze();});
    add(form,kind,input,b);section.append(form);if(!state.status.snapshot)section.append(make('p','vps-muted','Complete a scan to use Impact Lab.'));
    main.append(section);
    const r=state.impact;if(!r)return;
    const summary=card('Potential change impact','Report for '+r.target+' · '+(kinds[r.kind]||r.kind));
    add(summary,add(make('div','vps-metrics'),metric('Risk',r.risk),metric('Matching references',r.total),metric('Files shown',r.files_shown),metric('Unresolved calls',r.unknown)));
    for(const note of r.notes)summary.append(make('p','vps-warning',note));
    if(r.fields.length)summary.append(table(['ACF field','Key','Group'],r.fields.map(f=>[f.name,f.key,f.group])));
    summary.append(make('h3','','Recommended next steps'));const ul=make('ol','vps-steps');r.actions.forEach(a=>ul.append(make('li','',a)));summary.append(ul);
    const download=button('Export report (JSON)',()=>{const data=new Blob([JSON.stringify({target:r.target,kind:r.kind,snapshot:state.status.snapshot?.id,...r},null,2)],{type:'application/json'});const href=URL.createObjectURL(data);const a=make('a');a.href=href;a.download='sentinel-impact.json';a.click();setTimeout(()=>URL.revokeObjectURL(href),1000);});summary.append(download);main.append(summary);
    if(r.references.length){
      const graph=card('Direct reference map','One node per source file, grouped from the displayed evidence. This is not a runtime call graph.');
      const grouped=new Map();for(const ref of r.references){const item=grouped.get(ref.file)||{count:0,ops:new Set()};item.count++;item.ops.add(ref.operation);grouped.set(ref.file,item);}
      const tree=make('div','vps-tree');const target=add(make('div','vps-target'),make('span','vps-small',kinds[r.kind]||r.kind),make('strong','',r.target));
      const branches=make('div','vps-branches');
      for(const [file,details] of [...grouped].slice(0,12))branches.append(add(make('div','vps-branch'),make('code','vps-path',file),make('div','vps-small',details.count+' reference'+(details.count===1?'':'s')+' · '+[...details.ops].join(', '))));
      add(tree,target,branches);graph.append(tree);if(grouped.size>12)graph.append(make('p','vps-muted','Showing 12 of '+grouped.size+' files in this map; see evidence below.'));main.append(graph);
      const evidence=card('Dependency evidence','Showing '+r.displayed+' of '+r.total+' matching references');evidence.append(evidenceTable(r.references));main.append(evidence);}
  }
  function render() {
    root.replaceChildren();
    const layout=make('div','vps-layout');const sidebar=make('aside','vps-sidebar');
    add(sidebar,add(make('div','vps-brand'),make('div','vps-mark','S'),add(make('div'),make('strong','','Sentinel'),make('div','vps-brand-sub','VibePort module'))));
    const nav=make('nav','vps-nav');nav.setAttribute('aria-label','Sentinel navigation');
    for(const [id,label] of Object.entries({overview:'Overview',references:'References',acf:'ACF Intelligence',impact:'Impact Lab'})){const b=button(label,()=>go(id),'vps-nav-btn'+(state.tab===id?' active':''));if(state.tab===id)b.setAttribute('aria-current','page');nav.append(b);}
    add(sidebar,nav,make('div','vps-version','Module preview · v0.2.0'));
    const main=make('main','vps-main');const heading={overview:'Overview',references:'Reference inventory',acf:'ACF intelligence',impact:'Impact Lab'}[state.tab];
    add(main,add(make('header','vps-header'),add(make('div'),make('div','vps-kicker','Change intelligence'),make('h1','',heading)),chip('Local analysis')));
    if(state.error){const e=make('div','vps-alert error',state.error);e.setAttribute('role','alert');main.append(e);}
    if(state.notice){const e=make('div','vps-alert',state.notice);e.setAttribute('role','status');main.append(e);}
    ({overview,references,acf,impact}[state.tab])(main);add(layout,sidebar,main);root.append(layout);
  }
  render();refresh().then(render).catch(e=>{state.error=e.message;render();});
})();
