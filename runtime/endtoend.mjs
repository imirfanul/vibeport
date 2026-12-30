import assert from 'node:assert/strict';
export async function checkHttp(req,php){
  const token=php.readFileAsText('/tmp/test-client');
  const request=(url,opts={})=>req.request({url,...opts});
  const mcp=async(method,params={},notify=false)=>{
    const body=JSON.stringify({jsonrpc:"2.0",id:notify?undefined:47,method,params});
    return await request('/wp-json/vibeport/v1/mcp',{method:'POST',headers:{'content-type':'application/json','authorization':'Bearer '+token,'accept':'application/json, text/event-stream'},body:Buffer.from(body)});
  };
  const r=await request('/');
  assert.equal(r.httpStatusCode,200);
  if(!r.text.includes('First text'))throw Error('Exported theme did not render sample content '+r.text.slice(0,300));
  console.log('PASS front page content under generated theme');
  const test=await php.run({code:"<?php require '/wordpress/wp-load.php'; echo do_shortcode('[vp_blue_ridge]');"});
  assert.equal(test.text,"<p>It's a sample shortcode.</p>");
  console.log('PASS exported shortcode output');
  const a=await mcp('initialize',{protocolVersion:'2025-06-18'});
  if(a.httpStatusCode!==200)throw Error('HTTP init '+a.httpStatusCode+' '+a.text.slice(0,260));
  assert.equal(a.json.result.serverInfo.name,'vibeport');
  const notification=await mcp('notifications/initialized',{},true);
  assert.equal(notification.httpStatusCode,202);
  assert.equal(notification.text,'');
  const rr=await mcp('tools/call',{name:'site_context',arguments:{}});
  assert.equal(rr.json.result.isError,false);
  assert.equal(JSON.parse(rr.json.result.content[0].text).theme,'Blue Ridge');
  const noauth=await request('/wp-json/vibeport/v1/mcp');
  assert.equal(noauth.httpStatusCode,401);
  assert.match(String(noauth.headers['www-authenticate']),/resource_metadata/);
  const oauth=await request('/.well-known/oauth-authorization-server');
  assert.equal(oauth.json.issuer,'https://vibeport.test');
  console.log('PASS HTTP initialize, notifications, site context, auth challenge, OAuth discovery');
}
