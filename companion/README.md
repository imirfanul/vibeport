# Desktop MCP bridge

This optional adapter is for clients that launch a command and communicate over standard input and output. Clients that accept a remote Streamable HTTP endpoint with a bearer secret can connect directly without Node.

1. Install a supported Node.js release with built-in fetch. The bridge was tested using Node 24. It has no npm dependencies.
2. In WordPress, open VibePort → Connections. Copy the full endpoint and issue a short-lived read-only token first.
3. Store the token as VIBEPORT_TOKEN in your client’s secret environment or a secret manager available to the spawned process. Never put it in a prompt. Keep VIBEPORT_URL set to the exact site endpoint.
4. Adapt example.json to your client. Set the absolute script path. Some clients clear inherited variables, in which case configure the token in that client’s private secret settings. On Windows, use forward slashes or double backslashes in JSON paths.
5. Restart the client and ask it to call site_context. Check VibePort → Activity. To test proposals issue a separate token with the proposal permission. Use a distinct server entry and secret per WordPress site.
6. Revoke unused tokens. The bridge forwards one JSON-RPC message per line, rejects redirected requests and does not log the token. Test loopback HTTP is supported only for local development.

## Manual smoke test

After configuring the local environment as described above, run this in a terminal in the companion folder.

    printf '%s\n' '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"local-check","version":"1"}}}' '{"jsonrpc":"2.0","method":"notifications/initialized"}' '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"site_context","arguments":{}}}' | node vibeport.mjs

The two returned messages should identify VibePort and the expected site. Keep the output private because it may include workspace instructions or software versions.
