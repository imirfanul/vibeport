from playwright.sync_api import sync_playwright
from pathlib import Path
import os
from hashlib import sha256
from subprocess import run
artifact=Path(__file__).resolve().parents[1]/'dist/VibePort-0.12.1.zip'
digest=sha256(artifact.read_bytes()).hexdigest()
# Disposable loopback installations only. See DEVELOPMENT.md for fixture layout.
if os.getenv('VPS_DISPOSABLE_TEST')!='1':
    raise SystemExit('This test requires disposable WordPress fixtures.')
qa=Path(os.environ['VPS_QA_ROOT']).resolve()
if not (qa/'prod/wp-config.php').is_file() or not (qa/'site/wp-config.php').is_file():
    raise SystemExit('Missing disposable fixtures.')
def wp(site,*args):
    run(['wp','--path='+str(qa/site),*args],check=True,shell=False)

# Seed the exact identifiers tested in the downloaded HTML on the empty fixture.
wp('site','eval',r'''
if (wp_get_environment_type()!=='staging' || home_url()!=='http://127.0.0.1:18775' ||
    VibePort\Sentinel\Regression::status()['tests']) WP_CLI::error('Need a fresh staging fixture.');
update_option('qa_hours_7431','sample_value_9285');
$result=VibePort\Sentinel\Regression::create(['type'=>'option_equals','name'=>'Fixture label 6254',
    'key'=>'qa_hours_7431','expected'=>'sample_value_9285']);
if (is_wp_error($result)) WP_CLI::error($result->get_error_message());
''')
wp('site','vibeport','sentinel','staging','validate')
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
        with s.expect_download() as download:
            click(s,'Download QA report')
        html=download.value.path().read_text()
        assert 'Evidence passed' in html and 'Site setting' in html
        assert all(marker not in html for marker in ('qa_hours_7431','Fixture label 6254','sample_value_9285'))
        print('PASS client report download and redaction')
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
        field(s,'Release ZIP').set_input_files(artifact)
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
        assert api(t,'import',report=report,revision=status['revision'],artifact='0'*64)[0]==409
        field(t,'Signed staging report').fill(report)
        field(t,'Release ZIP').set_input_files(artifact)
        click(t,'Verify report')
        t.get_by_text('Review status · pending').wait_for()
        size(t)
        pending=view(t)
        assert pending['evidence']['tests']==1 and 'challenge' not in pending
        assert api(t,'approve',revision=status['revision'])[0]==409
        assert api(t,'import',report=report,revision=pending['revision'])[0]==409
        assert pending['evidence']['artifact']==digest
        assert api(t,'approve',revision=pending['revision'],artifact='0'*64)[0]==409
        field(t,'Release ZIP').set_input_files(artifact)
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
        click(t,'Request team review')
        t.get_by_text('Review status · waiting').wait_for()
        field(s,'Production review code').fill(field(t,'One-time review code').input_value())
        field(s,'Release ZIP').set_input_files(artifact)
        click(s,'Sign passing report')
        latest=field(s,'Signed report').input_value()
        assert report!=latest
        field(t,'Signed staging report').fill(latest)
        field(t,'Release ZIP').set_input_files(artifact)
        click(t,'Verify report')
        t.get_by_text('Review status · pending').wait_for()
        state=view(t)
        assert state['team'] and not state['can_approve']
        assert api(t,'approve',revision=state['revision'],artifact=digest,team=False)[0]==403
        assert not t.get_by_role('button',name='Approve evidence').count()
        rb=pw.chromium.launch(executable_path=os.environ.get('VPS_CHROMIUM'),args=['--disable-dev-shm-usage','--single-process'])
        try:
            rp=rb.new_page()
            rp.on('dialog',lambda dialog:dialog.accept())
            rp.on('pageerror',lambda err:errors.append(str(err)))
            rp.goto('http://127.0.0.1:18776/wp-login.php',wait_until='domcontentloaded')
            rp.fill('#user_login','reviewer')
            rp.fill('#user_pass',(qa/'reviewer').read_text().strip())
            rp.click('#wp-submit')
            rp.goto('http://127.0.0.1:18776/wp-admin/admin.php?page=vibeport-review',wait_until='domcontentloaded')
            field(rp,'Release ZIP').wait_for()
            assert api(rp,'')[0]==403
            assert api(rp,'unpair',revision=state['revision'])[0]==403
            assert not rp.get_by_role('button',name='Unpair staging').count()
            checks=rp.evaluate("""async ()=>{
                const values=[];
                for(const [path,op] of [['regression',null],['status',null],['report',null],['decision','pair'],['decision',null]]){
                    const u=new URL(VPS_CONFIG.root);
                    if(u.searchParams.has('rest_route'))u.searchParams.set('rest_route',u.searchParams.get('rest_route')+path);
                    else u.pathname+=path;
                    const r=await fetch(u,{method:op?'POST':'GET',headers:{'Content-Type':'application/json','X-WP-Nonce':VPS_CONFIG.nonce},body:op?JSON.stringify({action:op,confirm:true}):undefined});
                    values.push(op||path!=='decision'?r.status:await r.json());
                }return values;
            }""")
            assert checks[:4]==[403]*4 and 'key' not in checks[4] and 'history' not in checks[4]
            field(rp,'Release ZIP').set_input_files(artifact)
            size(rp)
            click(rp,'Approve evidence')
            rp.get_by_text('Current state · approved',exact=False).wait_for()
            print('PASS dedicated reviewer screen, least privilege and independent ZIP approval')
        finally:
            rb.close()
        wp('prod','vibeport','sentinel','integrity','check','--plugin=vibeport','--approved','--file='+str(artifact))
        approved=view(t)
        assert approved['status']=='approved' and approved['approver']!=state['importer']
        assert approved['history'][0]['artifact']==digest
        print('PASS ZIP digest, differing ZIP rejected, self-approval denied and independent approval recorded')
        wp('prod','eval',"""$s=get_option('vbp1_sentinel_review');$s['expires']=time()-1;update_option('vbp1_sentinel_review',$s);""")
        assert view(t)['status']=='expired' and api(t,'approve',revision=view(t)['revision'])[0]==409
        click(t,'Refresh evidence')
        t.get_by_text('Review status · expired').wait_for()
        click(t,'Unpair staging')
        field(t,'Trusted staging public key').wait_for()
        assert 'key' not in view(t)
        click(s,'Rotate signing key')
        s.get_by_text('Review updated.',exact=False).wait_for()
        assert field(s,'Staging public key').input_value()!=key
        click(s,'Test Studio')
        s.locator('#vps-app .vps-form-grid select').first.select_option('woo_price')
        field(s,'Product or variation ID').fill('12')
        field(s,'Stored active price (e.g. 19.95)').fill('14.95')
        size(s)
        s.locator('#vps-app .vps-form-grid select').first.select_option('visual_compare')
        field(s,'Test name').fill('Visual QA')
        click(s,'Save assertion')
        import json, time
        comparison={'schema':'vibeport-visual-1','page':'http://127.0.0.1:18775/','captured':int(time.time()),
            'baseline':'c'*64,'devices':[{'width':w,'changed':2,'pixels':10000,'overflow':0} for w in (390,820,1440)]}
        field(s,'Import sentinel.json').set_input_files({'name':'sentinel.json','mimeType':'application/json','buffer':json.dumps(comparison).encode()})
        s.get_by_text('Comparison saved.',exact=False).wait_for()
        size(s)
        assert not errors,errors
        print('PASS expiry, unpair, key rotation, Chromium 1280 and 390')
    except Exception:
        print('Test page errors',errors)
        print('Staging page loaded',s.locator('#vps-app').count())
        raise
    finally:
        b.close()
