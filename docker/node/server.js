const http = require('http');
const https = require('https');
const url = require('url');

const PORT = process.env.PORT || 3000;
const UPSTREAM_URL = process.env.UPSTREAM_URL || 'https://www.youtube.com';

const server = http.createServer((req, res) => {
  const parsed = url.parse(req.url, true);

  // Route only requests starting with /web/api
  if (!parsed.pathname.startsWith('/web/api')) {
    res.statusCode = 404;
    res.setHeader('Content-Type', 'application/json');
    res.end(JSON.stringify({ error: 'Not found' }));
    return;
  }

  // Build upstream URL
  const upstream = new URL(UPSTREAM_URL);
  upstream.pathname = parsed.pathname;
  upstream.search = parsed.search;

  // Sanitize headers
  const upstreamHeaders = {};
  for (const [key, value] of Object.entries(req.headers)) {
    if (key.toLowerCase() === 'content-length' || key.toLowerCase() === 'connection') {
      continue; // drop content-length and hop-by-hop headers
    }
    if (key.toLowerCase() === 'transfer-encoding') {
      continue; // drop transfer-encoding
    }
    if (key.toLowerCase() === 'host') {
      upstreamHeaders['Host'] = upstream.hostname;
      continue;
    }
    upstreamHeaders[key] = value;
  }
  upstreamHeaders['Host'] = upstream.hostname;

  // Forward upstream request over HTTPS
  const proxyReq = https.request({
    hostname: upstream.hostname,
    port: 443,
    path: upstream.pathname + upstream.search,
    method: req.method,
    headers: upstreamHeaders,
    agent: false
  }, (proxyRes) => {
    // Forward status code
    res.statusCode = proxyRes.statusCode;

    // Forward headers minus transfer-encoding
    for (const [key, value] of Object.entries(proxyRes.headers)) {
      if (key.toLowerCase() !== 'transfer-encoding') {
        res.setHeader(key, value);
      }
    }

    // Pipe response body (no buffering, Range 206 works)
    proxyRes.pipe(res);

    proxyRes.on('error', (e) => {
      if (!res.headersSent) {
        res.statusCode = 502;
        res.setHeader('Content-Type', 'application/json');
        res.end(JSON.stringify({ error: 'Upstream error', details: e.message }));
      }
    });
  });

  proxyReq.on('error', (e) => {
    if (!res.headersSent) {
      res.statusCode = 502;
      res.setHeader('Content-Type', 'application/json');
      res.end(JSON.stringify({ error: 'Upstream request failed', details: e.message }));
    }
  });

  // Pipe request body upstream (no buffering)
  req.pipe(proxyReq);
});

server.listen(PORT, () => {
  console.log(`Proxy listening on http://localhost:${PORT}`);
  console.upstream = UPSTREAM_URL;
});