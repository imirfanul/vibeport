#!/usr/bin/env node
// VibePort stdio-to-HTTP bridge. No package install, no telemetry.
// Run one process per site. Use the client environment or a secret manager for the token.
import { createInterface } from 'node:readline';
const fail = (text) => { process.stderr.write(text + '\n'); process.exit(2); };
const token = process.env.VIBEPORT_TOKEN || '';
let url;
try { url = new URL(process.env.VIBEPORT_URL); } catch { fail('Set VIBEPORT_URL to the full MCP endpoint from Connections.'); }
const local = ['localhost','127.0.0.1','[::1]'].includes(url.hostname);
if (!(url.protocol === 'https:' || (local && url.protocol === 'http:')) || url.username || url.password || url.hash) fail('Expected a secure endpoint without credentials or fragments.');
if (!/^vp_[a-f0-9]{16}_[a-f0-9]{64}$/.test(token)) fail('Provide a VibePort token through VIBEPORT_TOKEN.');
if (!url.pathname.endsWith('/vibeport/v1/mcp') && url.searchParams.get('rest_route') !== '/vibeport/v1/mcp') fail('Copy the full MCP endpoint, including the /mcp route.');
const write = (msg) => process.stdout.write(JSON.stringify(msg) + '\n');
let version;
const input = createInterface({ input: process.stdin, crlfDelay: Infinity });
for await (const line of input) {
  if (!line.trim()) continue;
  let rpc;
  try {
    if (Buffer.byteLength(line) > 300000) throw new Error();
    rpc = JSON.parse(line);
    if (!rpc || rpc.jsonrpc !== '2.0' || typeof rpc.method !== 'string' || Array.isArray(rpc)) throw new Error();
  } catch {
    write({jsonrpc:'2.0',id:null,error:{code:-32600,message:'Expected one JSON-RPC request of at most 300 kB.'}});
    continue;
  }
  let status = 0;
  try {
    const response = await fetch(url, {
      method:'POST',redirect:'error',signal:AbortSignal.timeout(65000),
      headers:{'Content-Type':'application/json',Accept:'application/json, text/event-stream',
        Authorization:'Bearer '+token,...(version ? {'MCP-Protocol-Version':version} : {})},
      body:JSON.stringify(rpc)
    });
    status = response.status;
    if (!response.ok) throw new Error();
    if (rpc.id === undefined) { await response.arrayBuffer(); continue; }
    const result = await response.json();
    if (result.jsonrpc !== '2.0' || result.id !== rpc.id) throw new Error();
    if (rpc.method === 'initialize' && /^\d{4}-\d{2}-\d{2}$/.test(result.result?.protocolVersion)) version = result.result.protocolVersion;
    write(result);
  } catch {
    if (rpc.id !== undefined) write({jsonrpc:'2.0',id:rpc.id,error:{code:-32000,message: status === 401 ? 'Access rejected. Check the token, site URL, expiration and Authorization header forwarding.' : 'VibePort connection failed. Check the site and the review queue before retrying.'+(status ? ' HTTP '+status : '')}});
  }
}
