const express = require('express');
const http = require('http');
const { URL } = require('url');

const app = express();
const PORT = process.env.PORT || 3000;

app.use('/web/api/youtube/proxy', (req, res) => {
  const target = new URL('https://www.youtube.com');
  target.pathname = req.originalUrl.replace('/web/api/youtube/proxy', '');

  const proxyReq = http.request({
    hostname: target.hostname,
    port: 443,
    path: target.pathname + req.query.string,
    method: req.method,
    headers: {
      'Host': target.hostname,
      'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
      'Accept': '*/*',
      'Accept-Language': 'en-US,en;q=0.5',
      'Referer': 'https://www.youtube.com/',
      'Origin': 'https://www.youtube.com',
    },
    agent: false
  }, (proxyRes) => {
    let data = '';

    proxyRes.on('data', chunk => data += chunk);

    proxyRes.on('end', () => {
      res.set('Content-Type', proxyRes.headers['content-type'] || 'application/json');
      res.set('Access-Control-Allow-Origin', '*');
      res.set('Access-Control-Expose-Headers', 'Content-Range, Accept-Ranges');

      if (req.headers.range) {
        res.set('Accept-Ranges', 'bytes');
      }

      res.status(proxyRes.statusCode).send(data);
    });
  });

  proxyReq.on('error', (e) => {
    res.status(500).send({ error: 'Upstream request failed', details: e.message });
  });

  const headers = { ...req.headers };
  delete headers['transfer-encoding'];
  delete headers['content-length'];
  proxyReq.setHeader('Host', target.hostname);
  proxyReq.setHeader('Connection', 'keep-alive');
  proxyReq.end();
});

app.get('/health', (req, res) => {
  res.json({ status: 'ok', uptime: process.uptime() });
});

app.use((req, res) => {
  res.status(404).json({ error: 'Not found' });
});

app.listen(PORT, () => {
  console.log(`Proxy listening on http://localhost:${PORT}`);
  console.log('Route: /web/api/youtube/proxy -> https://www.youtube.com');
});