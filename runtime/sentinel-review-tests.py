from playwright.sync_api import sync_playwright
from pathlib import Path
import os
# Disposable loopback installations only. See DEVELOPMENT.md for fixture layout.
if os.getenv('VPS_DISPOSABLE_TEST')!='1':
    raise SystemExit('This test requires disposable WordPress fixtures.')
qa=Path(os.environ['VPS_QA_ROOT']).resolve()
if not (qa/'prod/wp-config.php').is_file() or not (qa/'site/wp-config.php').is_file():
    raise SystemExit('Missing disposable fixtures.')
with sync_playwright() as pw:
    b=pw.chromium.launch(executable_path=os.environ.get('VPS_CHROMIUM'),args=['--disable-dev-shm-usage','--single-process'])
    ctx=b.new_context()
    errors=[]
    def page(port):
        p=ctx.new_page()
        p.on('pageerror',lambda err:errors.append(str(err)))
        p.on('dialog',lambda dialog:dialog.accept())
        p.set_default_timeout(30000)
        root=f'http://127.0.0.1:{port}'
        p.goto(root+'/wp-login.php',wait_until='domcontentloaded')
        p.fill('#user_login','admin')
        p.fill('#user_pass',(qa/'admin').read_text().strip())
        p.click('#wp-submit')
        p.goto(root+'/wp-admin/admin.php?page=vibeport&tab=sentinel',wait_until='domcontentloaded')
        click(p,'Release Gate')
        return p
    def click(p,label):p.get_by_role('button',name=label,exact=True).click()
    def field(p,label): return p.get_by_label(label,exact=True)
    def size(p):
        for w in [1280,390]:
            p.set_viewport_size({'width':w,'height':840})
            assert p.evaluate('document.documentElement.scrollWidth')<=w
    def api(p,action,**kwargs):
        return p.evaluate("""async ([a,v])=>{
            const root=new URL(VPS_CONFIG.root);
            if(root.searchParams.has('rest_route'))root.searchParams.set('rest_route',root.searchParams.get('rest_route')+a);
            else root.pathname+=a;
            const resp=await fetch(root,{method:a==='review'?'POST':'GET',headers:{'Content-Type':'application/json','X-WP-Nonce':VPS_CONFIG.nonce},body:a==='review'?JSON.stringify(v):undefined});
            return [resp.status,await resp.json()];}""",['review' if action else 'release',{'action':action,'confirm':True,**kwargs}])
    def view(p):return api(p,'')[1]['review']
    s=page(18775)
    t=page(18776)
    try:
        assert view(s)['mode']=='staging' and not view(s).get('key')
        assert view(t)['mode']=='production' and not view(t).get('key')
        click(s,'Create signing key')
        key=field(s,'Staging public key').input_value()
        assert len(key)==64 and 'seed' not in str(view(s))
        assert api(s,'pair',revision='',key=key)[0]==403
        assert api(t,'generate',key='')[0]>=400
        assert api(t,'pair',key=key,revision='',confirm=False)[0]==400
        assert api(t,'pair',key='a'*5000,revision='')[0]==413
        print('PASS environment boundaries, public key, confirmation and upload cap')
        field(t,'Trusted staging public key').fill(key)
        click(t,'Pair staging')
        click(t,'Request review')
        code=field(t,'One-time review code').input_value()
        assert len(code)==64
        assert api(s,'sign',key=key,challenge=code,run='stale')[0]==409
        field(s,'Production review code').fill(code)
        click(s,'Sign passing report')
        report=field(s,'Signed report').input_value()
        size(s)
        status=view(t)
        assert status['status']=='waiting'
        assert api(t,'approve',revision=status['revision'])[0]==409
        header,sig=report.rsplit('.',1)
        altered=header+'.'+('A' if sig[0]!='A' else 'B')+sig[1:]
        assert api(t,'import',report=altered,revision=status['revision'])[0]==400
        print('PASS stale run, approval before import and altered report rejected')
        field(t,'Signed staging report').fill(report)
        click(t,'Verify report')
        t.get_by_text('Review status · pending').wait_for()
        size(t)
        pending=view(t)
        assert pending['evidence']['tests']==1 and 'challenge' not in pending
        assert api(t,'approve',revision=status['revision'])[0]==409
        assert api(t,'import',report=report,revision=pending['revision'])[0]==409
        click(t,'Approve evidence')
        t.get_by_text('Review status · approved').wait_for()
        assert view(t)['history'][0]['actor']==1
        click(t,'Revoke approval')
        t.get_by_text('Review status · revoked').wait_for()
        click(t,'Request review')
        t.get_by_text('Review status · waiting').wait_for()
        assert api(t,'import',report=report,revision=view(t)['revision'])[0]==400
        click(t,'Reject review')
        t.get_by_text('Review status · rejected').wait_for()
        print('PASS manual approval, stale revision, replays, revocation, rejection and actor log')
        click(t,'Request review')
        t.get_by_text('Review status · waiting').wait_for()
        field(s,'Production review code').fill(field(t,'One-time review code').input_value())
        click(s,'Sign passing report')
        latest=field(s,'Signed report').input_value()
        assert report!=latest
        field(t,'Signed staging report').fill(latest)
        click(t,'Verify report')
        t.get_by_text('Review status · pending').wait_for()
        from subprocess import run
        run([os.environ['VPS_PHP'],os.environ['VPS_WP_CLI'],'--path='+str(qa/'prod'),'eval',"""$s=get_option('vbp1_sentinel_review');$s['expires']=time()-1;update_option('vbp1_sentinel_review',$s);"""],check=True)
        assert view(t)['status']=='expired' and api(t,'approve',revision=view(t)['revision'])[0]==409
        click(t,'Unpair staging')
        field(t,'Trusted staging public key').wait_for()
        assert 'key' not in view(t)
        click(s,'Rotate signing key')
        s.get_by_text('Review updated.',exact=False).wait_for()
        assert field(s,'Staging public key').input_value()!=key
        assert not errors,errors
        print('PASS expiry, unpair, key rotation, Chromium 1280 and 390')
    finally:
        b.close()
