import {createServer} from 'node:http';
import {spawn} from 'node:child_process';
import assert from 'node:assert/strict';
import {once} from 'node:events';
export async function stdioTest(req,php) {
  const server = createServer(async(request,response)=>{
    const chunks=[]; for await(const chunk of request) chunks.push(chunk);
    const reply=await req.request({url:request.url,method:'POST',headers:{authorization:request.headers.authorization,'content-type':'application/json',accept:request.headers.accept},body:Buffer.concat(chunks)});
    response.writeHead(reply.httpStatusCode,{'Content-Type':'application/json'});response.end(reply.text);
  });
  server.listen(0,'127.0.0.1');await once(server,'listening');
  try {
    const proc=spawn(process.execPath,['../companion/vibeport.mjs'],{env:{VIBEPORT_TOKEN:php.readFileAsText('/tmp/test-client'),VIBEPORT_URL:'http://127.0.0.1:'+server.address().port+'/wp-json/vibeport/v1/mcp'}});
    let out='',err='';proc.stdout.on('data',c=>out+=c);proc.stderr.on('data',c=>err+=c);
    proc.stdin.end([['initialize',{}],['notifications/initialized',{}],['tools/list',{}],['tools/call',{name:'site_context',arguments:{}}]].map(([method,params],i)=>JSON.stringify({jsonrpc:'2.0',id:i===1?undefined:i,method,params})).join('\n')+'\n');
    const [ret]=await once(proc,'exit');assert.equal(ret,0);assert.equal(err,'');
    const res=out.trim().split('\n').map(s=>JSON.parse(s));assert.equal(res.length,3);
    assert.equal(res[0].result.serverInfo.name,'vibeport');assert.ok(res[1].result.tools.length>=45);assert.equal(res[2].result.isError,false);
    console.log('PASS stdio bridge against WordPress');
  }finally{server.close();}
}
