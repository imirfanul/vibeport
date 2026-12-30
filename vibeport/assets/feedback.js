(() => {
  'use strict';
  const token = location.hash.slice(1);
  const status = document.querySelector('#status');
  const root = document.querySelector('#pages');
  const make = (parent, tag, value) => {
    const el = document.createElement(tag);
    if (value !== undefined) el.textContent = value;
    parent.append(el);
    return el;
  };
  async function send(fields) {
    const response = await fetch(location.pathname+location.search, {
      method:'POST',credentials:'omit',cache:'no-store',redirect:'error',
      headers:{'Content-Type':'application/json'},body:JSON.stringify({...fields,token})
    });
    if (!response.ok) throw new Error('Unavailable');
    return response.json();
  }
  function render(data){
    root.replaceChildren();
    status.textContent = 'Text snapshot · Expires '+new Date(data.expires*1000).toLocaleDateString()+
      (data.mode==='read'?'':' · Anyone with this link can read all notes. Use a display name and keep sensitive information out of comments.');
    data.pages.forEach((entry,page)=>{
      const article=make(root,'article');
      if (data.mode==='compare') make(article,'small',page===0?'VERSION A':'VERSION B');
      make(article,'h1',entry.title);
      entry.sections.forEach((body,section)=>{
        const item=make(article,'section');
        make(item,'p',body);
        if(data.mode==='read')return;
        for (const note of data.notes.filter(n=>n.page===page&&n.section===section)){
          const thread=make(item,'aside');
          make(thread,'strong',note.name+(note.resolved?' · Resolved':''));
          make(thread,'p',note.message);
          note.replies.forEach(reply=>make(thread,'p','Site team · '+reply));
        }
        const box=make(item,'details');
        make(box,'summary','Comment on section '+(section+1));
        const form=make(box,'form');
        const name=make(make(form,'label','Display name'),'input');
        name.required=true;name.maxLength=60;
        const message=make(make(form,'label','Comment'),'textarea');
        message.required=true;message.maxLength=600;message.rows=3;
        const button=make(form,'button','Post comment');
        form.onsubmit=async event=>{
          event.preventDefault();button.disabled=true;
          try{render(await send({action:'note',name:name.value,message:message.value,page,section}));}
          catch{button.disabled=false;button.textContent='Could not save. Check the length and link, then retry.';}
        };
      });
      if(data.mode==='compare'){
        const id='vp-preference-'+token.slice(0,24);
        const vote=make(article,'button','I prefer version '+(page===0?'A':'B'));
        try{if(localStorage.getItem(id))vote.disabled=true;}catch{}
        vote.onclick=async()=>{
          vote.disabled=true;
          try{
            const voter=Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');
            await send({action:'vote',voter,page});
            try{localStorage.setItem(id,'voted');}catch{}
            root.querySelectorAll('article > button').forEach(b=>{b.disabled=true;b.textContent='Preference recorded';});
          }catch{vote.disabled=false;vote.textContent='Could not save preference. Retry';}
        };
      }
    });
  }
  send({action:'read'}).then(render).catch(()=>{status.textContent='This review is unavailable. Ask the site owner for a current link.';});
})();
