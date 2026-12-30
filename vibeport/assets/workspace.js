(() => {
  'use strict';
  const root = document.querySelector('.vp');
  if (!root) return;
  const toggle = root.querySelector('#vp-menu-toggle');
  const nav = root.querySelector('#vp-navigation');
  if (toggle && nav) {
    const setOpen = (open) => {
      toggle.setAttribute('aria-expanded',String(open));
      toggle.querySelector('.vp-menu-label').textContent = open ? 'Close' : 'Menu';
    };
    toggle.hidden = false;
    toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
    nav.addEventListener('keydown',event => {
      if (event.key === 'Escape' && toggle.offsetWidth) {
        setOpen(false);
        toggle.focus();
      }
    });
  }
  root.querySelectorAll('[data-copy]').forEach(button => {
    button.addEventListener('click', async () => {
      const field = document.getElementById(button.dataset.copy);
      const text = field.value ?? field.textContent;
      try {
        await navigator.clipboard.writeText(text);
        button.textContent = 'Copied';
      } catch {
        if (field.select) field.select();
        else {
          const range = document.createRange();
          range.selectNodeContents(field);
          window.getSelection().removeAllRanges();
          window.getSelection().addRange(range);
        }
        button.textContent = 'Select & copy';
      }
      window.setTimeout(() => { button.textContent = 'Copy'; }, 2400);
    });
  });
  root.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });
  root.querySelectorAll('[data-mode]').forEach(select => {
    const target = select.form.querySelector('[data-target]');
    const update = () => {
      const active = ['edit_builder', 'edit_content'].includes(select.value);
      target.hidden = !active;
      target.querySelector('input').disabled = !active;
      target.querySelector('input').required = active;
    };
    select.addEventListener('change', update);
    update();
  });
  const search = root.querySelector('#vp-search');
  const filter = root.querySelector('#vp-filter');
  if (search && filter) {
    function narrow() {
      let n = 0;
      root.querySelectorAll('[data-state]').forEach(row => {
        row.hidden = !row.textContent.toLowerCase().includes(search.value.toLowerCase().trim())
          || (filter.value !== '' && row.dataset.state !== filter.value);
        if (!row.hidden) n++;
      });
      root.querySelector('#vp-empty').hidden = n > 0;
    }
    filter.addEventListener('change', narrow);
    search.addEventListener('input', narrow);
  }
  const cfg = window.VibePortBrowser;
  const box = root.querySelector('#vp-browser');
  if (!cfg || !box) return;
  if (!navigator.modelContext?.registerTool) {
    box.textContent = 'WebMCP is unavailable in this browser. You can still use Studio or a remote MCP connection.';
    return;
  }
  let count = 0;
  for (const tool of cfg.tools) {
    try {
      navigator.modelContext.registerTool({
        name: 'vibeport_' + tool.name,
        description: tool.description,
        inputSchema: tool.inputSchema,
        annotations: { readOnlyHint: tool.annotations.readOnlyHint },
        async execute(args) {
          const data = new URLSearchParams({ action: 'vbp_browser', nonce: cfg.nonce, tool: tool.name, args: JSON.stringify(args || {}) });
          const response = await fetch(cfg.url, { method: 'POST', credentials: 'same-origin', redirect: 'error', body: data });
          const result = await response.json();
          return { content: [{ type: 'text', text: JSON.stringify(result.data ?? 'Reload the Tools tab to reconnect.') }], isError: !result.success };
        }
      });
      count++;
    } catch { /* Optional API. Support varies by browser. */ }
  }
  box.textContent = count + ' WebMCP tools registered for this tab. Close the tab to stop browser access.';
})();
(() => {
  const select = document.getElementById('vp-command');
  if (!select) return;
  const fields = document.getElementById('vp-inputs');
  const raw = document.getElementById('vp-json');
  const schema = JSON.parse(document.getElementById('vp-schemas').value);
  const submit = select.form.querySelector('[type=submit]');
  const manual = document.getElementById('vp-manual');
  const quick = document.getElementById('vp-quick-search');
  const choices = Array.from(select.options);
  quick.addEventListener('input', () => {
    const query = quick.value.trim().toLowerCase().replaceAll('_',' ');
    for (const option of choices) {
      const text = (option.textContent + ' ' + schema[option.value][0]).replaceAll('_',' ').toLowerCase();
      option.hidden = Boolean(query) && !text.includes(query);
    }
    const matches = choices.filter(opt => !opt.hidden);
    quick.setCustomValidity(matches.length ? '' : 'No tools match this search.');
    if (matches.length && select.selectedOptions[0]?.hidden) {
      select.value = matches[0].value;
      select.dispatchEvent(new Event('change'));
    }
  });
  manual.open = false;
  function build() {
    const [help, shape, propose] = schema[select.value];
    document.getElementById('vp-help').textContent = help;
    submit.textContent = propose ? 'Propose change' : 'Inspect';
    fields.replaceChildren();
    let saved;
    try { saved = JSON.parse(raw.value); } catch { manual.open = true; return; }
    for (const [key,p] of Object.entries(shape.properties)) {
      const large = /data|content|html|javascript|json|code|css|payload|image_base64|instructions|body/.test(key);
      const label = document.createElement('label');
      label.textContent = key.replaceAll('_',' ') + (shape.required.includes(key) ? ' *' : '');
      const el = document.createElement(large?'textarea':'input');
      if (large) { el.rows = 6; label.style.flexBasis = '100%'; }
      else el.type = p.type === 'integer' ? 'number' : 'text';
      if (p.type === 'integer') el.min = p.minimum;
      el.value = saved[key] ?? '';
      el.autocomplete='off';
      el.addEventListener('input', () => {
        if (!el.value && !shape.required.includes(key)) delete saved[key];
        else saved[key] = p.type === 'integer' ? Number(el.value) : el.value;
        raw.value = JSON.stringify(saved,null,2);
      });
      if (key === 'image_base64') {
        const pick = document.createElement('input');
        pick.type = 'file';
        pick.accept = 'image/png,image/jpeg,image/webp';
        pick.setAttribute('aria-label','Choose a PNG, JPEG or WebP up to 170 KB');
        pick.addEventListener('change', () => {
          const file = pick.files[0];
          pick.setCustomValidity('');
          el.value = '';
          el.dispatchEvent(new Event('input'));
          if (!file) return;
          if (file.size > 170 * 1024 || !['image/png','image/jpeg','image/webp'].includes(file.type)) {
            pick.setCustomValidity('Choose a PNG, JPEG or WebP up to 170 KB.');
            pick.reportValidity(); return;
          }
          const reader = new FileReader();
          reader.onload = () => {
            if (!el.isConnected || pick.files[0] !== file) return;
            el.value = reader.result.split(',')[1];
            el.dispatchEvent(new Event('input'));
          };
          reader.onerror = () => { pick.setCustomValidity('Could not read this file.'); pick.reportValidity(); };
          reader.readAsDataURL(file);
        });
        label.append(pick);
      }
      label.append(el); fields.append(label);
    }
  }
  select.addEventListener('change', () => { raw.value = '{}'; build(); });
  raw.addEventListener('change',build);
  build();
})();
(() => {
  const root = document.getElementById('vp-workbench');
  if (!root) return;
  const frame = root.querySelector('#vp-site');
  const controls = root.querySelector('#vp-controls');
  const status = root.querySelector('#vp-selected');
  const [styleForm, textForm] = controls.querySelectorAll('form');
  const field = key => styleForm.elements.namedItem(key);
  const device = root.querySelector('#vp-device');
  device.addEventListener('change', () => { frame.style.width = device.value === '0' ? '100%' : device.value + 'px'; });
  frame.addEventListener('load', () => {
    const doc = frame.contentDocument;
    controls.hidden = true;
    if (!doc?.body) { status.textContent = 'This page could not be opened here. Check the domain and frame settings.'; return; }
    const key = ['page-id-', 'postid-'].map(p=>p+root.dataset.post).find(cls=>doc.body.classList.contains(cls));
    if (!key) { status.textContent = 'Page ID missing from the preview. Check that your theme supports body_class().'; return; }
    status.textContent = 'Click an element to adjust it.';
    const guide = doc.createElement('style');
    guide.textContent = '#wpadminbar{display:none!important}html{margin-top:0!important}body *{cursor:crosshair!important}body *:hover:not(:has(:hover)){outline:2px dashed #06795d!important}[data-vp-picked]{outline:3px solid #0a8d67!important;outline-offset:2px}';
    doc.head.append(guide);
    const preview = doc.createElement('style');
    doc.head.append(preview);
    const ranges = { all: '', mobile: '(max-width:600px)', tablet: '(min-width:601px) and (max-width:1024px)', desktop: '(min-width:1025px)' };
    styleForm.oninput = () => {
      const rules = [];
      for (const [name,prop] of [['color','color'],['background','background-color'],['size','font-size'],['padding','padding'],['align','text-align']]) {
        const i = field(name);
        if (i.value && i.checkValidity()) rules.push(prop+':'+i.value+(i.type==='number'?'px':''));
      }
      const media = ranges[field('range').value];
      const css = field('selector').value+'{'+rules.join(';')+'}';
      preview.textContent = media ? '@media '+media+'{'+css+'}' : css;
    };
    doc.addEventListener('click', event => {
      event.preventDefault();
      event.stopPropagation();
      const node = event.target;
      if (node === doc.body || !doc.body.contains(node) || node.closest('form,script,style,iframe,#wpadminbar,svg')) return;
      const parts = [];
      for (let el=node; el && el!==doc.body; el=el.parentElement) {
        const peers = Array.from(el.parentElement.children).filter(p=>p.tagName===el.tagName);
        const id = /^[a-zA-Z][a-zA-Z0-9_-]*$/.test(el.id) ? '#'+el.id : '';
        parts.unshift(el.localName+id+(!id && peers.length>1?':nth-of-type('+(peers.indexOf(el)+1)+')':''));
      }
      const selector='body.'+key+' > '+parts.join(' > ');
      if (parts.length>22 || selector.length>780 || doc.querySelectorAll(selector).length!==1) {
        status.textContent = 'This element is too deeply nested or ambiguous. Select its parent.';
        controls.hidden = true; return;
      }
      doc.querySelector('[data-vp-picked]')?.removeAttribute('data-vp-picked');
      node.setAttribute('data-vp-picked','');
      preview.textContent = '';
      styleForm.reset();
      field('selector').value = selector;
      const sample = node.textContent.trim().replace(/\s+/g,' ');
      const valid = sample.length>0 && sample.length<=350;
      textForm.elements.namedItem('find').value = valid?sample:'';
      textForm.elements.namedItem('replace').value = valid?sample:'';
      textForm.querySelector('button').disabled = !valid;
      root.querySelector('#vp-original').textContent = valid?sample:'Select a shorter text element.';
      status.textContent = selector;
      controls.hidden = false;
    },true);
  });
  frame.src = frame.dataset.src;
})();

(() => {
  const run = document.querySelector('#vp-launch');
  if (!run) return;
  run.onclick = () => {
    const bytes = Uint8Array.from(atob(run.dataset.app),v=>v.charCodeAt(0));
    const parsed = new DOMParser().parseFromString(new TextDecoder().decode(bytes),'text/html');
    const frame = parsed.querySelector('iframe');
    const view = document.createElement('iframe');
    view.setAttribute('sandbox','allow-scripts');
    view.referrerPolicy='no-referrer';
    view.title='App preview';
    view.style.height=frame.height+'px';
    view.srcdoc=frame.srcdoc;
    document.querySelector('#vp-app-preview').replaceChildren(view);
    run.textContent='Restart preview';
  };
  run.disabled=false;
})();
