import {login} from '@wp-playground/blueprints';
import assert from 'node:assert/strict';
export async function adminHttp(req,php) {
  await login(php,{username:'admin'});
  const page=(tab,data=false)=>req.request({url:'/wp-admin/admin.php?page=vibeport&tab='+tab,method:data?'POST':'GET',headers:{...(data?{'content-type':'application/x-www-form-urlencoded'}:{})},...(data?{body:Buffer.from(new URLSearchParams(data).toString())}:{})});
  let wp=await page('home'); if(wp.httpStatusCode===302) wp=await page('home');
  if(wp.httpStatusCode!==200||!wp.text.includes('vp-hero'))throw Error('WordPress admin failed to render '+wp.httpStatusCode+' '+String(wp.headers.location||'').split('?')[0]+' '+wp.text.slice(0,150));
  assert.ok(wp.text.includes('vibeport/assets/workspace.css')&&wp.text.includes('vibeport/assets/workspace.js'));
  const nonce=(html,action)=>{
    const form=html.split('<form ').find(t=>t.split('</form>')[0].includes('name="op" value="'+action+'"'));
    const str=form?.match(/name="vbp_nonce" value="(\w+)"/);
    if(!str)throw Error('Missing nonce '+action);
    return str[1];
  };
  const sample=await page('home',{op:'sample',vbp_nonce:nonce(wp.text,'sample')});
  if(sample.httpStatusCode!==303)throw Error('Sample submission failed '+sample.httpStatusCode+' '+(sample.text.match(/vp-note warn.{1,200}/)?.[0]||''));
  const review=new URL(sample.headers.location[0]);
  const job=review.searchParams.get('job');
  if(!/^[a-f0-9]{20}$/.test(job))throw Error('Missing review ID');
  const detail=await page('reviews&job='+job);
  if(!detail.text.includes('Create draft'))throw Error('No draft action present');
  const approve=await page('reviews',{op:'decide',job,decision:'apply',vbp_nonce:nonce(detail.text,'decide')});
  assert.equal(approve.httpStatusCode,303);
  const applied=await page('reviews&job='+job);
  if(!applied.text.includes('Move draft to Trash'))throw Error('Apply failed');
  const undo=await page('reviews',{op:'decide',job,decision:'rollback',vbp_nonce:nonce(applied.text,'decide')});
  assert.equal(undo.httpStatusCode,303);
  const history=await page('reviews&job='+job);
  if(!history.text.includes('rolled back'))throw Error('Rollback failed');
  console.log('PASS real admin page load, CSS, JS, nonce, sample, approval and undo forms');
}
