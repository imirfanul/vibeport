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
  function go(tab){state.request++;state.tab=tab;state.error='';render();if(tab==='references')loadRefs();if(tab==='acf')loadFields();if(tab==='runtime'&&!state.runtimeBusy)loadRuntime();if(tab==='regression'&&!state.testBusy)loadTests();if(tab==='release')loadGate();if(tab==='diagnostics')loadDiagnostics();}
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
  function upstream(main,graph){
    if(!graph)return;
    const section=card('Upstream hooks','Start at a write or hook call and follow its registered triggers. These paths show possible execution, including shared callbacks.');
    if(graph.status!=='ready'){
      section.append(make('p','vps-warning','Run a fresh source scan to rebuild hook links.'));
    }else if(!graph.roots.length){
      section.append(make('p','vps-muted','No named function or class method could be linked to a write, deletion or hook call for this identifier.'));
    }else{
      for(const root of graph.roots){
        section.append(add(make('div','vps-run-block'),make('strong','',root.owner+'() → '+root.api+'()'),make('code','vps-path',root.file+':'+root.line)));
      }
      for(const depth of new Set(graph.edges.map(edge=>edge.depth))){
        const layer=graph.edges.filter(e=>e.depth===depth);
        section.append(make('h3','',depth===1?'Direct triggers':'Upstream level '+depth));
        section.append(table(['Trigger','Hook registration','Callback'],layer.map(e=>[
          add(make('div'),make('strong','',e.caller?e.caller+'()':e.emitter?'Unresolved owner':'No indexed trigger'),
            e.emitter?make('code','vps-path',e.emitter+':'+e.emitted_at):null,
            e.revisited?chip('Already traced','warn'):null),
          add(make('div'),button(e.hook,()=>openImpact('hook',e.hook),'vps-btn vps-small-btn'),make('code','vps-path',e.registration+':'+e.registered_at)),
          e.target+'()'
        ])));
      }
      if(!graph.edges.length)section.append(make('p','vps-muted','No matching hook registration in the current index.'));
      if(graph.limited)section.append(make('p','vps-warning','Traversal reached a limit. Other paths may exist.'));
    }
    main.append(section);
  }

  async function compareRuns(){
    const serial=++state.request;
    state.comparison=null;state.error='';render();
    try{
      const r=await api('regression/compare','GET',undefined,{before:state.before,after:state.after});
      if(serial===state.request)state.comparison=r;
    }catch(e){if(serial===state.request)setErr(e);}
    if(serial===state.request)render();
  }
  function runComparison(main,history){
    if(history.length<2)return;
    const section=card('Compare completed runs','Tests are matched by identity across the ten most recent completed runs. A removed and recreated test appears separately.');
    const labels=runs=>Object.fromEntries(runs.map(r=>[r.id,when(r.finished)+' · '+r.id.slice(0,8)]));
    if(!history.slice(0,-1).some(r=>r.id===state.after))state.after=history[0].id;
    const older=history.slice(history.findIndex(r=>r.id===state.after)+1);
    if(!older.some(r=>r.id===state.before))state.before=older[0].id;
    const change=(key,id)=>{state.request++;state[key]=id;state.comparison=null;render();};
    const before=select(state.before,labels(older),id=>change('before',id));
    const after=select(state.after,labels(history.slice(0,-1)),id=>change('after',id));
    add(section,add(make('div','vps-form-grid'),labeled('Baseline',before),labeled('Later run',after)),button('Compare runs',compareRuns));
    const r=state.comparison;
    if(r&&r.before===state.before&&r.after===state.after){
      const n=r.counts;
      add(section,add(make('div','vps-metrics'),metric('Regressed',n.regressed),metric('Recovered',n.recovered),metric('Added',n.added),metric('Removed',n.removed)));
      if(!r.same_suite)section.append(make('p','vps-warning','Test definitions changed between runs.'));
      if(!r.same_scan)section.append(make('p','vps-muted','These runs do not share a source snapshot. A new scan alone does not prove the code changed.'));
      section.append(table(['Test','Before','After','Change','Duration Δ'],r.rows.map(x=>[
        x.name,x.before||'—',x.after||'—',chip(x.change,x.change==='regressed'||x.change==='inconclusive'?'warn':''),x.ms_delta===null?'—':(x.ms_delta>0?'+':'')+x.ms_delta+' ms'
      ])));
    }
    main.append(section);
  }

  async function validateStaging(){
    if(state.validating||state.busy||state.testBusy)return;
    state.validating=true;state.validation=null;state.stopValidation=false;
    state.request++;state.error='';state.notice='';state.gate=null;state.testData=null;state.impact=null;render();
    try{
      let p=await api('validation','POST');
      while(p.phase!=='complete'){
        state.validation=p;render();
        if(state.stopValidation){
          await api(p.phase==='scan'?'scan/'+p.scan+'/cancel':'regression/run/'+p.run+'/cancel','POST');
          state.notice='Validation cancelled. No new release decision was made.';return;
        }
        p=await api('validation/step','POST',{scan:p.scan,run:p.run});
      }
      state.report='';
      state.gate=await api('release');
      state.notice=p.gate.status==='evidence_passed'?'Fresh scan and full suite passed.':'Validation finished with blockers. Review the evidence below.';
    }catch(e){setErr(e);}
    finally{
      state.validating=false;state.validation=null;state.after=null;state.comparison=null;
      try{await refresh();if(!state.gate)state.gate=await api('release');}catch(e){setErr(e);}
      render();
    }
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
    const download=button('Export report (JSON)',()=>{const data=new Blob([JSON.stringify({target:r.target,kind:r.kind,snapshot:r.scan_id,...r},null,2)],{type:'application/json'});const href=URL.createObjectURL(data);const a=make('a');a.href=href;a.download='sentinel-impact.json';a.click();setTimeout(()=>URL.revokeObjectURL(href),1000);});summary.append(download);main.append(summary);
    upstream(main,r.graph);
    if(r.references.length){
      const graph=card('Direct reference map','One node per source file, grouped from the displayed evidence. This is not a runtime call graph.');
      const grouped=new Map();for(const ref of r.references){const item=grouped.get(ref.file)||{count:0,ops:new Set()};item.count++;item.ops.add(ref.operation);grouped.set(ref.file,item);}
      const tree=make('div','vps-tree');const target=add(make('div','vps-target'),make('span','vps-small',kinds[r.kind]||r.kind),make('strong','',r.target));
      const branches=make('div','vps-branches');
      for(const [file,details] of [...grouped].slice(0,12))branches.append(add(make('div','vps-branch'),make('code','vps-path',file),make('div','vps-small',details.count+' reference'+(details.count===1?'':'s')+' · '+[...details.ops].join(', '))));
      add(tree,target,branches);graph.append(tree);if(grouped.size>12)graph.append(make('p','vps-muted','Showing 12 of '+grouped.size+' files in this map; see evidence below.'));main.append(graph);
      const evidence=card('Dependency evidence','Showing '+r.displayed+' of '+r.total+' matching references');evidence.append(evidenceTable(r.references));main.append(evidence);}
  }
  const journey=t=>t.startsWith('journey_');
  const testTypes={journey_blocks:'WooCommerce Cart and Checkout blocks',journey_variable:'WooCommerce variable product',journey_wpforms:'WPForms submission',journey_navigation:'Navigation and search',journey_cart:'WooCommerce cart and checkout',journey_form:'Contact Form 7 submission',woo_price:'WooCommerce price',woo_stock:'WooCommerce stock status',visual_compare:'Visual comparison',http_status:'HTTP status',http_contains:'Public text contains',http_absent:'Public text absent',post_status:'Post status',option_equals:'Option equals',post_meta_equals:'Post metadata equals'};
  state.runtimeData=null;state.runtimeHistory=null;state.runtimeId='';state.traceDraft={hooks:'acf/save_post, save_post',options:'',post_meta:''};state.traceFilter='all';state.runtimeBusy=false;
  state.testData=null;state.testBusy=false;state.testStop=false;state.testDraft={name:'',type:'http_status',path:'/',status:'200',post_id:'',key:'',expected:''};state.gate=null;state.manifestResult=null;state.manifestBusy=false;
  const when=t=>new Date(Number(t)*1000).toLocaleString();
  function labeled(label,el){return add(make('label','vps-field'),make('span','',label),el);}
  function longInput(value,placeholder,fn){const e=textInput(value,placeholder,fn);e.maxLength=1200;return e;}
  function setErr(e){state.error=e?.message||'Operation failed.';}
  async function loadRuntime(){
    const serial=++state.request;state.runtimeData=null;render();
    try{const d=await api('runtime');if(serial!==state.request)return;state.runtimeData=d;
      const id=d.sessions.some(s=>s.id===state.runtimeId)?state.runtimeId:(d.active?.id||d.sessions[0]?.id||'');state.runtimeId=id;state.runtimeHistory=id?await api('runtime/'+id):null;
    }catch(e){if(serial===state.request)setErr(e);}if(serial===state.request)render();
  }
  async function viewTrace(id){state.runtimeId=id;state.runtimeHistory=null;render();try{const d=await api('runtime/'+id);if(state.runtimeId===id)state.runtimeHistory=d;}catch(e){setErr(e);}render();}
  async function traceAction(action,data){
    if(state.runtimeBusy)return;state.runtimeBusy=true;state.error='';state.notice='';render();
    try{state.runtimeData=await api('runtime/'+action,'POST',data);state.runtimeId=state.runtimeData.active?.id||state.runtimeData.sessions[0]?.id||'';state.runtimeHistory=state.runtimeId?await api('runtime/'+state.runtimeId):null;state.notice=action==='start'?'Trace enabled. Reproduce the problem in another WordPress tab, then refresh this view.':action==='stop'?'Trace stopped.':'Trace history cleared.';}
    catch(e){setErr(e);}finally{state.runtimeBusy=false;render();}
  }
  function runtime(main){
    const section=card('Runtime monitor','Capture selected hooks and supported option/meta write events from your own WordPress requests. Nothing is enabled automatically.');
    const d=state.runtimeData;if(!d){section.append(make('p','vps-muted','Loading trace sessions…'));main.append(section);return;}
    if(!d.available)section.append(make('p','vps-warning','Tracing requires WP_ENVIRONMENT_TYPE=local, development or staging. It is blocked on production.'));
    if(d.paused)section.append(make('p','vps-warning','VibePort is paused. Resume in Settings before tracing.'));
    const a=d.active;
    if(a){
      add(section,add(make('div','vps-metrics'),metric('Session','Active'),metric('Requests used',a.reserved+' / '+d.limits.requests),metric('Expires',new Date(a.expires*1000).toLocaleTimeString()),metric('Events / request',d.limits.events_per_request)));
      section.append(make('p','vps-muted','Reproduce the issue in another WordPress tab while logged in as the same administrator. Sentinel and VibePort requests are excluded.'));
      const stop=button('Stop trace',()=>traceAction('stop'),'vps-btn');stop.disabled=state.runtimeBusy;section.append(stop);
    }else{
      const form=make('form','vps-form-grid');
      for(const [key,label,placeholder] of [['hooks','Hooks (comma-separated)','acf/save_post, save_post'],['options','Option keys','office_hours'],['post_meta','Post meta keys','office_hours, _office_hours']])
        form.append(labeled(label,longInput(state.traceDraft[key],placeholder,v=>state.traceDraft[key]=v)));
      const start=make('button','vps-btn primary','Start 10-minute trace');start.type='submit';start.disabled=!d.available||d.paused||state.runtimeBusy;
      form.addEventListener('submit',e=>{e.preventDefault();const data={};for(const [k,v] of Object.entries(state.traceDraft))data[k]=v.split(',').map(s=>s.trim()).filter(Boolean);traceAction('start',data);});form.append(start);section.append(form);
    }
    section.append(make('p','vps-muted','Only explicitly selected identifiers are observed. No option values, metadata values, request URL, body, user data or hook arguments are stored.'));
    const controls=make('div','vps-actions');add(controls,button('Refresh trace history',loadRuntime),button('Clear all trace history',()=>{if(window.confirm('Stop any active session and permanently remove Sentinel trace history?'))traceAction('clear');}));section.append(controls);main.append(section);
    const hist=card('Recorded requests & change history','Observe hook entry order and writes. Origin paths are best-effort evidence, not proof of a specific callback or complete database audit.');
    if(!d.sessions.length){hist.append(make('p','vps-muted','No trace sessions recorded.'));main.append(hist);return;}
    const items=Object.fromEntries(d.sessions.map(s=>[s.id,when(s.created)+' · '+s.state]));const choice=select(state.runtimeId,items,viewTrace);choice.setAttribute('aria-label','Diagnostic session');const filter=select(state.traceFilter,{all:'All events',writes:'Option and metadata changes',hooks:'Hook entries'},v=>{state.traceFilter=v;render();});filter.setAttribute('aria-label','Event filter');add(hist,add(make('div','vps-filter'),choice,filter));
    const h=state.runtimeHistory;if(!h){hist.append(make('p','vps-muted','Loading request history…'));main.append(hist);return;}
    if(!h.requests.length)hist.append(make('p','vps-muted','No matching events captured. Confirm the selected hook or key, then trigger it in an eligible request.'));
    for(const req of h.requests){
      const events=req.events.filter(e=>state.traceFilter==='all'||(state.traceFilter==='writes'?e.kind!=='hook':e.kind==='hook'));
      if(!events.length)continue;
      const box=add(make('div','vps-run-block'),add(make('div','vps-run-head'),make('strong','',req.type+' · '+when(req.created)),chip(req.count+' events'+(req.dropped?' · '+req.dropped+' capped':''),req.dropped?'warn':'')));
      box.append(table(['Offset','Event','Selector','Source origin'],events.map(e=>[e.ms+' ms',e.kind.replace('_',' ')+' · '+e.operation,make('code','',e.selector),e.file?add(make('div'),make('code','vps-path',e.file),make('div','vps-small','Line '+e.line)):'Not captured'])));hist.append(box);
    }
    main.append(hist);
  }
  async function loadTests(){
    const serial=++state.request;state.testData=null;render();try{const d=await api('regression');if(serial===state.request)state.testData=d;}catch(e){if(serial===state.request)setErr(e);}if(serial===state.request)render();
  }
  async function createTest(){
    if(state.testBusy)return;state.testBusy=true;state.error='';state.notice='';render();
    try{
      const a={...state.testDraft};if(a.type==='http_status')a.status=Number(a.status);if(a.type==='post_status'||a.type==='post_meta_equals'||a.type.startsWith('woo_'))a.post_id=Number(a.post_id);
      if(a.type==='visual_compare')a.basis_points=Math.round(Number(a.percent??2)*100);
      state.testData=await api('regression/tests','POST',a);state.testDraft={name:'',type:'http_status',path:'/',status:'200',post_id:'',key:'',expected:''};state.notice='Regression assertion saved.';
    }catch(e){setErr(e);}finally{state.testBusy=false;render();}
  }
  async function removeTest(id){
    if(state.testBusy||!window.confirm('Remove this assertion from the suite? Historical reports are retained.'))return;
    state.testBusy=true;state.error='';render();try{state.testData=await api('regression/tests/'+id,'DELETE');state.notice='Assertion removed.';}catch(e){setErr(e);}finally{state.testBusy=false;render();}
  }
  async function runTests(start){
    if(state.testBusy||state.busy)return;state.after=null;state.comparison=null;state.testBusy=true;state.testStop=false;state.error='';state.notice='';render();
    try{
      if(start)state.testData.job=await api('regression/run','POST');
      while(state.testData.job?.status==='running'&&!state.testStop){state.testData.job=await api('regression/run/'+state.testData.job.id+'/step','POST');render();await wait(120);}
      state.testData=await api('regression');state.notice=state.testData.job?.status==='complete'?'Regression suite completed. Review all results.':'Test run paused or expired.';
    }catch(e){setErr(e);}finally{state.testBusy=false;render();}
  }
  async function cancelTests(){
    if(state.testBusy||!state.testData?.job)return;state.testBusy=true;render();
    try{await api('regression/run/'+state.testData.job.id+'/cancel','POST');state.testData=await api('regression');state.notice='Test run cancelled.';}catch(e){setErr(e);}finally{state.testBusy=false;render();}
  }
  function regression(main){
    const d=state.testData;
    const section=card('Regression test studio','Create repeatable, read-only business-rule assertions. HTTP tests use safe same-site GET requests without redirects. Test runs execute only on non-production environments.');
    if(!d){section.append(make('p','vps-muted','Loading assertions…'));main.append(section);return;}
    const t=state.testDraft,form=make('form','vps-form-grid');
    const name=textInput(t.name,'Deleted doctor stays absent',v=>t.name=v);name.required=true;name.maxLength=100;
    const typ=select(t.type,testTypes,v=>{t.type=v;t.status=v==='post_status'?'publish':v==='woo_stock'?'instock':'200';t.expected='';render();});
    add(form,labeled('Test name',name),labeled('Assertion',typ));
    if(t.type.startsWith('http_')||t.type==='visual_compare'||journey(t.type))add(form,labeled('Public path',textInput(t.path,'/meet-doctor/',v=>t.path=v)));
    if(t.type==='http_status'){const n=textInput(t.status,'404',v=>t.status=v);n.type='number';n.min='200';n.max='599';form.append(labeled('Expected HTTP status',n));}
    if(t.type==='post_status'||t.type==='post_meta_equals'){const n=textInput(t.post_id,'123',v=>t.post_id=v);n.type='number';n.min='1';form.append(labeled('Post ID',n));}
    if(t.type.startsWith('woo_')){
      const id=textInput(t.post_id,'123',v=>t.post_id=v);id.type='number';id.min='1';id.required=true;
      form.append(labeled('Product or variation ID',id));
      if(t.type==='woo_stock')form.append(labeled('Stock status',select(t.status,{instock:'In stock',outofstock:'Out of stock',onbackorder:'On backorder'},v=>t.status=v)));
      else form.append(labeled('Stored active price (e.g. 19.95)',textInput(t.expected,'19.95',v=>t.expected=v)));
    }
    if(journey(t.type))form.append(make('p','vps-muted','Enter the public page path. Import a journey.json result from the disposable browser runner after saving.'));
    if(t.type==='visual_compare'){
      const percent=textInput(t.percent??'2','2',v=>t.percent=v);
      Object.assign(percent,{type:'number',min:'0',max:'100',step:'0.01',required:true});
      add(form,labeled('Maximum changed pixels (%)',percent),make('p','vps-muted','Upload sentinel.json after saving. Horizontal overflow always fails.'));
    }
    if(t.type==='post_status')form.append(labeled('Expected status',select(t.status,{publish:'Published',draft:'Draft',private:'Private',pending:'Pending',trash:'Trash',missing:'Missing'},v=>t.status=v)));
    if(t.type==='option_equals'||t.type==='post_meta_equals')form.append(labeled('Non-sensitive key',textInput(t.key,'office_hours',v=>t.key=v)));
    if(!journey(t.type)&&!['http_status','post_status','woo_stock','woo_price','visual_compare'].includes(t.type)){
      const e=textInput(t.expected,'Expected public text or scalar',v=>t.expected=v);e.maxLength=400;
      if(t.type.endsWith('_equals'))e.type='password';
      form.append(labeled(t.type.startsWith('http_')?'Expected public text':'Expected scalar value (hashed)',e));
    }
    const submit=make('button','vps-btn primary','Save assertion');submit.type='submit';submit.disabled=state.testBusy||d.tests.length>=d.limit;
    form.addEventListener('submit',e=>{e.preventDefault();createTest();});form.append(submit);section.append(form);main.append(section);
    const schedule=card('Automatic checks','WP-Cron runs the saved suite on this site. Browser measurements still need a fresh import. A scheduled pass never deploys a release.');
    const info=d.schedule,interval=select(info.interval,{off:'Off',hourly:'Hourly',twicedaily:'Every 12 hours',daily:'Daily'},()=>{});
    const apply=button('Save schedule',async()=>{
      state.testBusy=true;state.error='';render();
      try{
        await api('regression/schedule','POST',{interval:interval.value});
        state.testData=await api('regression');state.notice='Schedule updated.';
      }catch(e){setErr(e);}finally{state.testBusy=false;render();}
    },'vps-btn');
    apply.disabled=state.testBusy;
    add(schedule,add(make('div','vps-actions'),labeled('Run frequency',interval),apply),
      make('p','vps-muted','Last result · '+info.outcome+(info.last?' · '+when(info.last):'')+(info.next?' · Next due '+when(info.next):'')));
    main.append(schedule);
    const suite=card('Configured suite',d.tests.length+' / '+d.limit+' assertions. Expected scalar values are hashed and never included in reports.');
    const target=x=>{
      if(x.type!=='visual_compare'&&!journey(x.type))return (x.path||x.key||((x.type.startsWith('woo_')?'Product ':'Post ')+x.post_id))+(x.expected_status?' · '+x.expected_status:'');
      const file=make('input','vps-input');file.type='file';file.accept='.json';
      file.disabled=!d.available||d.paused||state.testBusy||d.job?.status==='running';
      file.addEventListener('change',async()=>{
        const selected=file.files[0];if(!selected)return;
        state.testBusy=true;state.error='';state.notice='';render();
        try{
          if(selected.size>4096)throw Error('Choose a browser result JSON file, up to 4 KiB.');
          state.testData=await api('regression/tests/'+x.id+'/visual','POST',JSON.parse(await selected.text()));
          state.notice='Comparison saved. Run the suite to evaluate it.';
        }catch(e){setErr(e);}finally{state.testBusy=false;render();}
      });
      return add(make('div','vps-visual'),make('strong','',journey(x.type)?x.path:x.path+' · '+x.basis_points/100+'%'),
        make('p','vps-muted',x.visual?'Captured '+when(x.visual.captured)+(journey(x.type)?'':' · baseline '+x.visual.baseline.slice(0,12)):journey(x.type)?'Waiting for a browser run.':'First import pins the baseline.'),
        labeled(journey(x.type)?'Import journey.json':'Import sentinel.json',file),make('code','vps-path',x.id));
    };
    if(d.tests.length)suite.append(table(['Test','Assertion','Target',''],d.tests.map(x=>[x.name,testTypes[x.type]||x.type,target(x),button('Remove',()=>removeTest(x.id),'vps-btn vps-small-btn')])));
    else suite.append(make('p','vps-muted','Add an assertion to start a suite.'));
    if(d.tests.some(x=>x.type==='visual_compare'))suite.append(make('p','vps-muted','The companion compares mobile, tablet and desktop screenshots. Each result expires one hour after capture. Review the local images before signing.'));
    if(!d.available||d.paused)suite.append(make('p','vps-warning','Execution is unavailable: configure a non-production environment and resume VibePort.'));
    const j=d.job,ct=make('div','vps-actions');
    if(j?.status==='running'){
      const pr=make('progress','vps-progress');pr.max=j.total||1;pr.value=j.processed;pr.setAttribute('aria-label','Regression progress');add(suite,make('p','vps-muted',j.processed+' / '+j.total+' evaluated'),pr);
      if(state.testBusy)ct.append(button('Pause after current test',()=>state.testStop=true));else{const resume=button('Resume suite',()=>runTests(false),'vps-btn primary');resume.disabled=!d.available||d.paused;add(ct,resume,button('Cancel run',cancelTests));}
    }else{const run=button('Run suite',()=>runTests(true),'vps-btn primary');run.disabled=!d.available||d.paused||!d.tests.length||state.testBusy||state.busy;ct.append(run);}
    suite.append(ct);main.append(suite);
    const results=card('Run results','Failed and inconclusive assertions block the release evidence gate. Actual option values and HTTP response bodies are not stored.');
    const runs=(j?.status==='running'?[j,...d.history]:d.history);
    if(!runs.length)results.append(make('p','vps-muted','No completed runs yet.'));
    for(const run of runs.slice(0,5)){
      const b=make('div','vps-run-block');const statuses=run.results.reduce((m,x)=>(m[x.status]=(m[x.status]||0)+1,m),{});add(b,add(make('div','vps-run-head'),make('strong','',when(run.finished||run.created)+' · '+run.status),chip((statuses.pass||0)+' passed · '+(statuses.fail||0)+' failed · '+(statuses.inconclusive||0)+' inconclusive',(statuses.fail||statuses.inconclusive)?'warn':'')));
      if(run.git_head)b.append(make('p','vps-muted','Git '+run.git_head.slice(0,10)+' · '+run.prioritized+' prioritized · full suite'));
      if(run.results.length)b.append(table(['Test','Result','Evidence','Duration'],run.results.map(r=>[r.name,chip(r.status,r.status==='pass'?'':'warn'),r.message,r.ms+' ms'])));results.append(b);
    }
    main.append(results);runComparison(main,d.history);
  }
  async function loadGate(){state.report='';const serial=++state.request;state.gate=null;render();try{await refresh();const g=await api('release');if(serial===state.request)state.gate=g;}catch(e){if(serial===state.request)setErr(e);}if(serial===state.request)render();}
  async function downloadManifest(){
    if(state.manifestBusy)return;state.manifestBusy=true;state.error='';render();
    try{const m=await api('manifest');const blob=new Blob([JSON.stringify(m,null,2)],{type:'application/json'});const href=URL.createObjectURL(blob);const a=make('a');a.href=href;a.download='vibeport-sentinel-manifest.json';a.click();setTimeout(()=>URL.revokeObjectURL(href),1000);}
    catch(e){setErr(e);}finally{state.manifestBusy=false;render();}
  }
  async function compareManifest(file){
    if(state.manifestBusy||!file)return;state.manifestBusy=true;state.manifestResult=null;state.error='';render();
    try{if(file.size>2500000)throw Error('Manifest exceeds 2.5 MB.');const m=JSON.parse(await file.text());state.manifestResult=await api('manifest/compare','POST',m);}
    catch(e){setErr(e);}finally{state.manifestBusy=false;render();}
  }
  function snapshotCompare(main){
    const c=card('Compare environment snapshots','Export a metadata-only source manifest from another authorized environment, then compare it here. Contains file hashes, relative paths and ACF keys, never full source or field values. Keep the export private.');
    const exportButton=button('Export current manifest',downloadManifest);exportButton.disabled=state.manifestBusy||!state.status.snapshot;
    const file=make('input','vps-input');file.type='file';file.accept='.json,application/json';file.disabled=state.manifestBusy||!state.status.snapshot;file.setAttribute('aria-label','Baseline manifest JSON');file.addEventListener('change',()=>compareManifest(file.files[0]));
    add(c,add(make('div','vps-filter'),exportButton,labeled('Compare baseline JSON',file)));
    const r=state.manifestResult;if(r){
      const m=r.summary;add(c,add(make('div','vps-metrics'),metric('Files changed',m.files_changed),metric('Files added',m.files_added),metric('Files missing',m.files_missing),metric('ACF changes',m.fields_changed+m.fields_added+m.fields_missing)));
      for(const w of r.warnings)c.append(make('p','vps-warning',w));
      if(r.files.length)c.append(table(['Change','Source file','Baseline refs','Current refs'],r.files.map(x=>[chip(x.status,'warn'),make('code','vps-path',x.path),x.baseline_refs??'—',x.current_refs??'—'])));
      if(r.fields.length)c.append(table(['Change','ACF key','Baseline definitions','Current definitions'],r.fields.map(x=>[chip(x.status,'warn'),make('code','',x.key),x.baseline_definitions.map(y=>y.join(' / ')).join(' · ')||'—',x.current_definitions.map(y=>y.join(' / ')).join(' · ')||'—'])));
      if(!r.files.length&&!r.fields.length)c.append(make('p','vps-muted','No differences in the indexed metadata. This is not proof that sites are identical.'));
    }main.append(c);
  }
  async function reviewChanges(file){
    if(!file||state.changeBusy)return;
    state.changeBusy=true;state.changeReport=null;state.plan=null;state.error='';state.notice='';render();
    try{
      if(file.size>262144)throw Error('Git report exceeds 256 KiB.');
      const report=JSON.parse(await file.text());
      state.plan=await api('changes/plan','POST',report);
      state.changeReport=report;
    }catch(e){setErr(e);}finally{state.changeBusy=false;render();}
  }
  async function runChanges(){
    if(state.testBusy||state.busy||!state.changeReport)return;
    state.changeBusy=true;state.error='';render();
    try{
      state.testData=await api('regression');
      const job=await api('changes/run','POST',state.changeReport);
      state.testData.job=job;
      state.request++;state.tab='regression';
      await runTests(false);
    }catch(e){setErr(e);}finally{state.changeBusy=false;render();}
  }
  function gitReview(main){
    const c=card('Git change review','Choose the JSON report from companion/sentinel/changes.py. Only committed PHP files with matching scan hashes can suggest tests.');
    const file=make('input','vps-input');file.type='file';file.accept='.json,application/json';
    file.setAttribute('aria-label','Git change report');file.disabled=state.changeBusy||!state.status.snapshot;
    file.addEventListener('change',()=>reviewChanges(file.files[0]));c.append(file);
    if(!state.status.snapshot)c.append(make('p','vps-muted','Complete a source scan first.'));
    if(state.changeBusy)c.append(make('p','vps-muted','Reading change report…'));
    const plan=state.plan;
    if(plan&&plan.scan_id!==state.gate.scan_id)c.append(make('p','vps-warning','The source scan changed. Choose the report again.'));
    else if(plan){
      const s=plan.summary;
      add(c,make('h3','',plan.base.slice(0,10)+' → '+plan.head.slice(0,10)),
        add(make('div','vps-metrics'),metric('Changed files',s.changed),metric('Verified files',s.matched),
          metric('Tests first',s.prioritized+' / '+s.total),metric('Dynamic references',s.unresolved)));
      for(const warning of [...plan.blockers,...plan.warnings])c.append(make('p','vps-warning',warning));
      c.append(table(['File','Scan result','Related tests'],plan.files.map(f=>[
        make('code','vps-path',f.path),chip(f.status.replaceAll('_',' '),f.status==='matched'?'':'warn'),f.tests.join(', ')||'—'])));
      if(plan.priority.length)c.append(table(['Test to run first','First matching reference','Match'],plan.priority.map(t=>[
        t.name,make('code','vps-path',t.path+':'+t.line),add(make('div'),make('span','',t.match.replaceAll('_',' ')),t.hook?make('code','vps-path',t.hook+' · level '+t.depth):null,
          t.previous?make('p','vps-muted','Last result · '+t.previous):null)])));
      const run=button('Run full suite with matches first',runChanges,'vps-btn primary');
      run.disabled=!s.total||!plan.executable||state.changeBusy||state.testBusy||state.busy;
      add(c,make('p','vps-muted',plan.executable?'The suite runs every assertion. Review unmatched files separately before release.':'Test execution requires an unpaused local, development or staging site.'),run);
    }
    main.append(c);
  }
  async function reviewAction(action,payload,question){
    if(state.reviewBusy || !window.confirm(question))return;
    state.reviewBusy=true;state.notice='';state.error='';state.report='';render();
    try{
      const data=await api(VPS_CONFIG.reviewOnly?'decision':'review','POST',{action,confirm:true,...await payload()});
      if(data.report)state.report=data.report;
      else if(state.gate)state.gate.review=data;
      state.notice=data.report?'Signed report ready. Transfer it privately to production.':'Review updated. No deployment was performed.';
    }catch(e){setErr(e);}
    finally{state.reviewBusy=false;render();}
  }
  function releaseReview(main,g){
    const r=g.review;
    if(!r || !['staging','production'].includes(r.mode))return;
    const staging=r.mode==='staging';
    const panel=card(staging?'Sign staging evidence':'Staging release review',
      'Manual transfer only. Approval records a decision about a saved test run. It cannot deploy or verify the current production code.');
    main.append(panel);
    const date=t=>new Date(t*1000).toLocaleString();
    const field=(label,value='',max=64)=>{
      const control=make('textarea','vps-input');
      control.rows=max>64?4:2;control.maxLength=max;control.readOnly=!!value;
      control.spellcheck=false;control.value=value;
      control.addEventListener('focus',()=>{if(control.readOnly)control.select();});
      panel.append(labeled(label,control));
      return control;
    };
    const zipInput=()=>{
      const file=make('input','vps-input');file.type='file';file.accept='.zip';
      panel.append(labeled('Release ZIP',file),make('p','vps-muted','SHA-256 is calculated in this browser. Only the digest is sent. Choose the exact package reviewed on staging (up to 64 MiB).'));
      return async()=>{
        const zip=file.files[0];
        if(!zip||!zip.name.toLowerCase().endsWith('.zip')||zip.size>64*1024*1024||zip.size<22)
          throw Error('Select a release ZIP up to 64 MiB.');
        if(!window.crypto?.subtle)throw Error('ZIP verification requires HTTPS or loopback.');
        const bytes=await zip.arrayBuffer();
        if(new DataView(bytes).getUint32(0)!==0x504b0304)throw Error('Missing ZIP file header.');
        const hash=await window.crypto.subtle.digest('SHA-256',bytes);
        return Array.from(new Uint8Array(hash),b=>b.toString(16).padStart(2,'0')).join('');
      };
    };
    const action=(label,op,question,extra=()=>({}),disabled=false)=>{
      const btn=button(label,()=>reviewAction(op,async()=>({revision:r.revision,...await extra()}),question));
      btn.disabled=!!(state.reviewBusy||disabled||((!r.available||r.paused)&&!['unpair','reject','revoke'].includes(op)));
      panel.append(add(make('div','vps-actions'),btn));
    };
    if(!r.available)panel.append(make('p','vps-warning','Enable native PHP sodium on both sites for signed evidence.'));
    if(r.paused)panel.append(make('p','vps-warning','Resume VibePort to continue a review.'));
    if(staging){
      if(!r.available)return;
      if(r.key){
        field('Staging public key',r.key);
        panel.append(make('p','vps-muted','Pair this key on production and request a review. Paste its one-time code here after validation passes.'));
        const code=field('Production review code');
        const digest=zipInput();
        action('Sign passing report','sign','Bind this run to the selected ZIP? Confirm you tested that package on staging.',async()=>({key:r.key,challenge:code.value.trim(),run:g.run_id,artifact:await digest()}),g.status!=='evidence_passed');
        if(state.report)field('Signed report',state.report,2048);
      }
      action(r.key?'Rotate signing key':'Create signing key','generate',
        r.key?'Replace the signing key? Unpair the previous key on production and pair the new one.':'Create a signing identity for this staging site?',()=>({key:r.key}));
      return;
    }
    if(VPS_CONFIG.reviewOnly&&r.status!=='pending'){
      panel.append(make('p','vps-muted','No pending decision. Current state · '+r.status));
      return;
    }
    if(!r.key&&!VPS_CONFIG.reviewOnly){
      const key=field('Trusted staging public key');
      panel.append(make('p','vps-muted','Copy the entire public key directly from the trusted staging dashboard. Verify it independently before pairing.'));
      action('Pair staging','pair','Trust the verified public key for this staging site?',()=>({key:key.value.trim()}));
    }else{
      if(!VPS_CONFIG.reviewOnly)field('Paired public key',r.key);
      const expired=r.expires && r.expires*1000<=Date.now() && ['pending','waiting','approved'].includes(r.status);
      const status=expired?'expired':r.status;
      const statusLine=make('p','vps-warning','Review status · '+status);
      panel.append(statusLine);
      if(['pending','waiting','approved'].includes(status)){
        panel.append(make('p','vps-muted','Valid until '+date(r.expires)+'. Refresh to check expiry.'));
        clearTimeout(state.reviewTimer);
        state.reviewTimer=setTimeout(()=>{if(state.tab==='release'&&state.gate===g)(VPS_CONFIG.reviewOnly?loadDecision():loadGate());},Math.max(1000,r.expires*1000-Date.now()+500));
      }
      if(r.evidence){
        const e=r.evidence;
        panel.append(make('p','vps-diagnostic-text',e.tests+' tests passed on staging · Signed '+date(e.issued)+'\nRun '+e.run+'\nScan '+e.scan+'\n'+(e.git?'Reported Git head '+e.git:'No Git commit attached.')));
        panel.append(make('p','vps-diagnostic-text','ZIP SHA-256 · '+e.artifact+'\nVisual tests · '+e.visual_tests+' · Imported by admin '+r.importer+(r.approver?' · Approved by user '+r.approver:'')));
        if(e.limited||e.git_warnings)panel.append(make('p','vps-warning','Review scan exclusions and '+e.git_warnings+' Git warnings on staging before deciding.'));
      }
      if(['waiting','pending'].includes(status))panel.append(make('p','vps-muted',
        (r.independent?'Independent approval required.':'Single-admin approval allowed.')+' Requested by admin '+r.requester+'.'));
      if(status==='waiting'){
        field('One-time review code',r.challenge);
        const report=field('Signed staging report','',2048);
        const digest=zipInput();
        action('Verify report','import','Compare the selected ZIP to the signed report?',async()=>({report:report.value.trim(),artifact:await digest()}));
      }
      if(status==='pending'){
        if(r.can_approve){
          const digest=zipInput();
          action('Approve evidence','approve','Approve this exact ZIP and staging run after reviewing results and warnings?',async()=>({artifact:await digest()}));
        }else panel.append(make('p','vps-warning','Ask an authorized reviewer who neither requested nor imported this report to verify the ZIP and approve.'));
      }
      if(['waiting','pending'].includes(status))action('Reject review','reject','Close this review without approval?');
      if(status==='approved')action('Revoke approval','revoke','Withdraw this approval?');
      if(['paired','expired','revoked','rejected'].includes(status)){
        if(!r.team_required)action('Request review','request','Allow a single administrator to review and approve this ZIP?');
        action('Request team review','request','Require approval by someone other than the requester and importer?',()=>({team:true}));
      }
      if(!VPS_CONFIG.reviewOnly)action('Unpair staging','unpair','Remove this trusted key and invalidate the active review?');
    }
    if(r.history?.length){
      panel.append(add(make('details'),make('summary','','Recent review activity'),
        table(['When','Admin ID','Action','Run','ZIP SHA-256'],r.history.map(h=>[date(h.at),String(h.actor),h.action,h.run?.slice(0,8)||'—',h.artifact?.slice(0,12)||'—']))));
    }
  }
  function release(main){
    const prod=state.gate?.review?.mode==='production';
    const section=card(prod?'Local production checks':'Release evidence gate',prod?
      'Test execution is disabled on production. Review signed staging results in the separate panel below.':
      'Review the latest completed source scan and regression suite. This local gate is advisory and never deploys code.');
    if(state.validating){
      const p=state.validation;
      const progress=make('progress','vps-progress');
      progress.setAttribute('aria-label','Validation progress');
      if(p){progress.max=Math.max(1,p.total);progress.value=p.processed;}
      const stop=button(state.stopValidation?'Stopping…':'Cancel validation',()=>{state.stopValidation=true;render();});
      stop.disabled=state.stopValidation;
      add(section,make('p','',p?(p.phase==='scan'?'Scanning files':'Running tests')+' · '+p.processed+' / '+p.total:'Starting validation…'),progress,stop);
      main.append(section);return;
    }
    const g=state.gate;if(!g){section.append(make('p','vps-muted','Evaluating evidence…'));main.append(section);return;}
    add(section,add(make('div','vps-metrics'),metric('Gate status',prod?'Diagnostic only':g.status==='evidence_passed'?'Evidence passed':'Blocked'),metric('Configured tests',g.tests),metric('Evaluated',g.evaluated),metric('Source index',g.scan_id?'Present':'Missing')));
    if(!prod&&g.reasons.length){section.append(make('h3','','Blocking checks'));for(const reason of g.reasons)section.append(make('p','vps-warning',reason));}
    for(const w of g.warnings)section.append(make('p','vps-muted',w));
    const validate=button('Validate staging',validateStaging,'vps-btn primary');
    validate.disabled=!g.can_validate||state.busy||state.testBusy||state.changeBusy;
    if(!prod)section.append(make('p','vps-muted','Validation starts a fresh scan and runs every saved assertion. Keep this tab open until it finishes.'));
    if(g.visual_tests)section.append(make('p','vps-warning','Visual tests use imported measurements. Capture again after any page changes.'));
    add(section,add(make('div','vps-actions'),prod?null:validate,button('Refresh evidence',loadGate),prod?null:button('Download QA report',downloadReport),button('Explain results',()=>go('diagnostics')),button('Open Test Studio',()=>go('regression')),button('Open source scans',()=>go('overview'))));main.append(section);
    const details=make('details','vps-card');
    const brief=make('textarea','vps-input');brief.readOnly=true;brief.rows=8;brief.value=g.brief;
    brief.setAttribute('aria-label','Release summary');
    const feedback=make('span','vps-muted');feedback.setAttribute('role','status');
    const copy=button('Copy summary',async()=>{
      try{await navigator.clipboard.writeText(g.brief);feedback.textContent='Copied.';}
      catch{brief.focus();brief.select();feedback.textContent='Text selected. Use your keyboard to copy.';}
    });
    add(details,make('summary','','Release summary for AI review'),make('p','vps-muted','Review before sharing. Nothing is sent automatically.'),brief,add(make('div','vps-actions'),copy,feedback));
    releaseReview(main,g);main.append(details);gitReview(main);snapshotCompare(main);
  }

  async function downloadReport(){
    try{
      const {html}=await api('report');
      const link=make('a');link.download='VibePort-QA.html';
      link.href=URL.createObjectURL(new Blob([html],{type:'text/html;charset=utf-8'}));
      link.click();setTimeout(()=>URL.revokeObjectURL(link.href),2000);
    }catch(e){setErr(e);render();}
  }
  async function loadDiagnostics(){
    const serial=++state.request;
    state.diagnostics=null;state.explanation='';state.error='';state.notice='';render();
    try{
      const d=await api('diagnostics');
      if(serial===state.request)state.diagnostics=d;
    }catch(e){if(serial===state.request)setErr(e);}
    if(serial===state.request)render();
  }
  async function explain(d){
    if(state.explaining||!window.confirm('Send the displayed redacted summary to OpenAI for one review? API charges may apply.'))return;
    state.explaining=true;state.error='';state.explanation='';render();
    try{
      const result=await api('diagnostics/explain','POST',{confirm:true,revision:d.revision});
      if(state.diagnostics===d&&result.revision===d.revision)state.explanation=result.text;
    }catch(e){if(state.diagnostics===d)setErr(e);}
    finally{state.explaining=false;render();}
  }
  function diagnostics(main){
    const d=state.diagnostics;
    if(!d){
      main.append(state.error?button('Retry diagnostics',loadDiagnostics):make('p','vps-muted','Checking the latest completed suite…'));
      return;
    }
    const s=d.summary;
    const status={current:'Current',changed:'Evidence changed',stale:'Older than one hour',no_run:'No completed suite',running:'Run in progress',rescan:'Rescan required'};
    const overview=card('Latest completed suite',s.limits);
    add(overview,add(make('div','vps-metrics'),metric('Evidence',status[s.evidence]),metric('Failed',s.results.fail),metric('Inconclusive',s.results.inconclusive),metric('Passed',s.results.pass)));
    if(s.evidence!=='current')overview.append(make('p','vps-warning','Source links are unavailable. Complete a fresh scan and run the full test suite.'));
    for(const reason of d.reasons)overview.append(make('p','vps-warning',reason));
    if(s.scan_limited)overview.append(make('p','vps-muted','The source scan has exclusions or coverage limits.'));
    add(overview,add(make('div','vps-actions'),button('Refresh diagnostics',loadDiagnostics),button('Open Test Studio',()=>go('regression'),'vps-btn primary'),button('Source scans',()=>go('overview'))));
    main.append(overview);
    for(const f of d.findings){
      const c=card('Test '+f.position+' · '+f.name,f.detail);
      add(c,add(make('div','vps-actions'),chip(f.outcome,'warn'),chip(f.trend.replaceAll('_',' '))),make('h3','','What to check'),make('p','',f.next_check));
      if(f.lookup==='searched'&&!f.sources.length)c.append(make('p','vps-muted','No literal writer found in the selected scope. Dynamic calls may still affect this key.'));
      if(['unavailable','partial','budget'].includes(f.lookup))c.append(make('p','vps-warning','Source lookup is limited or unavailable for this test.'));
      if(f.sources.length){
        c.append(make('h3','','Possible write paths'));
        for(const r of f.sources){
          const b=make('div','vps-run-block');
          add(b,make('strong','',r.api+'()'+(r.kind==='acf'?' · possible ACF mapping':'')),make('code','vps-path',r.file+':'+r.line));
          for(const h of r.hooks){
            add(b,make('p','vps-muted','Registered on '+h.hook+' at '+h.file+':'+h.line),
              h.emitter?make('p','vps-muted','Possible trigger at '+h.emitter+':'+h.emitter_line):null);
          }
          c.append(b);
        }
      }
      if(f.events.length)add(c,make('h3','','Observed writes to this key'),make('p','vps-muted','Up to five selected events between scan completion and the end of the test run. Post identity is unavailable.'),
        table(['Event','Recorded origin'],f.events.map(e=>[e.operation,e.file?e.file+':'+e.line:'Unknown'])));
      main.append(c);
    }
    const review=card('AI review','Only the redacted summary below can be shared through the Sentinel tool. Grant access per client in VibePort → Connections.');
    const preview=make('details','');
    add(preview,make('summary','','Inspect redacted summary'),make('pre','vps-diagnostic-text',JSON.stringify(s,null,2)));
    review.append(preview);
    if(d.ready&&s.evidence==='current'){
      const send=button(state.explaining?'Waiting for OpenAI…':'Ask OpenAI to explain',()=>explain(d),'vps-btn primary');
      send.disabled=!!state.explaining;
      add(review,make('p','vps-muted','Sends this summary with a fixed review prompt. Your API provider may charge for the request.'),send);
    }else review.append(make('p','vps-muted','Direct review requires current evidence, a configured Studio model and an eligible non-production site.'));
    if(state.explanation)add(review,make('h3','','AI explanation · verify before acting'),make('p','vps-diagnostic-text',state.explanation));
    main.append(review);
  }
  function render() {
    root.replaceChildren();
    if(VPS_CONFIG.reviewOnly){
      const main=make('main','vps-layout');main.style.display='block';
      add(main,make('h1','','VibePort release review'),button('Refresh review',loadDecision));
      if(state.error)main.append(make('p','vps-alert error',state.error));
      if(state.notice)main.append(make('p','vps-alert',state.notice));
      if(state.gate)releaseReview(main,state.gate);
      root.append(main);return;
    }
    const layout=make('div','vps-layout');const sidebar=make('aside','vps-sidebar');
    add(sidebar,add(make('div','vps-brand'),make('div','vps-mark','S'),add(make('div'),make('strong','','Sentinel'),make('div','vps-brand-sub','VibePort module'))));
    const nav=make('nav','vps-nav');nav.setAttribute('aria-label','Sentinel navigation');
    for(const [id,label] of Object.entries({overview:'Overview',references:'References',acf:'ACF Intelligence',impact:'Impact Lab',runtime:'Runtime Monitor',regression:'Test Studio',release:'Release Gate',diagnostics:'Diagnostics'})){const b=button(label,()=>go(id),'vps-nav-btn'+(state.tab===id?' active':''));if(state.tab===id)b.setAttribute('aria-current','page');b.disabled=!!state.validating;nav.append(b);}
    add(sidebar,nav,make('div','vps-version','Module preview · v'+VPS_CONFIG.version));
    const main=make('main','vps-main');const heading={overview:'Overview',references:'Reference inventory',acf:'ACF intelligence',impact:'Impact Lab',runtime:'Runtime Monitor',regression:'Test Studio',release:'Release Gate',diagnostics:'Diagnostics'}[state.tab];
    add(main,add(make('header','vps-header'),add(make('div'),make('div','vps-kicker','Change intelligence'),make('h1','',heading)),chip('Local analysis')));
    if(state.error){const e=make('div','vps-alert error',state.error);e.setAttribute('role','alert');main.append(e);}
    if(state.notice){const e=make('div','vps-alert',state.notice);e.setAttribute('role','status');main.append(e);}
    ({overview,references,acf,impact,runtime,regression,release,diagnostics}[state.tab])(main);add(layout,sidebar,main);root.append(layout);
  }
  async function loadDecision(){
    state.error='';state.notice='';state.gate=null;
    try{state.gate={review:await api('decision')};}catch(e){setErr(e);}
    render();
  }
  if(VPS_CONFIG.reviewOnly){state.tab='release';loadDecision();return;}
  render();refresh().then(render).catch(e=>{state.error=e.message;render();});
})();
