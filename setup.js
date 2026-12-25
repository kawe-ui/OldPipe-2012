#!/usr/bin/env node
'use strict';
const fs = require('fs');
const path = require('path');
const os = require('os');
const https = require('https');
const http = require('http');
const crypto = require('crypto');
const { spawnSync } = require('child_process');

const ROOT = __dirname;
const BIN_DIR = path.join(ROOT, 'bin');
const MARKERS = { begin: '# >>> OLDPIPE-SETUP >>>', end: '# <<< OLDPIPE-SETUP <<<' };

// Safe local entries by default.
const DEFAULT_HOST_ENTRIES = [
  { ip: '127.0.0.1', names: ['localhost'] },
  { ip: '::1', names: ['localhost'] },
];

const EXE = process.platform === 'win32' ? '.exe' : '';
const YTDLP_OUT = 'yt-dlp' + EXE;
const FFMPEG_OUT = 'ffmpeg' + EXE;
const FFPROBE_OUT = 'ffprobe' + EXE;

const YTDLP_SUMS_URL = 'https://github.com/yt-dlp/yt-dlp/releases/latest/download/SHA2-256SUMS';
const YTDLP_SOURCES = {
  win32: {
    x64: { url: 'https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp.exe', asset: 'yt-dlp.exe', magic: ['pe'] },
    arm64: { url: 'https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp.exe', asset: 'yt-dlp.exe', magic: ['pe'] },
  },
  linux: {
    x64: { url: 'https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp', asset: 'yt-dlp', magic: ['elf'] },
    arm64: { url: 'https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp_linux_aarch64', asset: 'yt-dlp_linux_aarch64', magic: ['elf'] },
  },
  darwin: {
    x64: { url: 'https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp_macos', asset: 'yt-dlp_macos', magic: ['macho'] },
    arm64: { url: 'https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp_macos', asset: 'yt-dlp_macos', magic: ['macho'] },
  },
};

const COLOR = process.stdout.isTTY && !process.env.NO_COLOR;
const C = COLOR
  ? { r: '\x1b[31m', g: '\x1b[32m', y: '\x1b[33m', c: '\x1b[36m', x: '\x1b[0m' }
  : { r: '', g: '', y: '', c: '', x: '' };

const logOk = (m) => console.log(`${C.g}[OK]${C.x} ${m}`);
const logWarn = (m) => console.log(`${C.y}[WARN]${C.x} ${m}`);
const logFail = (m) => console.log(`${C.r}[FAIL]${C.x} ${m}`);
const logInfo = (m) => console.log(`${C.c}[INFO]${C.x} ${m}`);
const logStep = (m) => console.log(`\n${C.c}==> ${m}${C.x}`);

function parseArgs(argv) {
  const opts = { check: false, dryRun: false, hostsOnly: false, binsOnly: false, force: false, help: false, hosts: [], badArgs: [] };
  for (const arg of argv) {
    if (arg === '--check') opts.check = true;
    else if (arg === '--dry-run') opts.dryRun = true;
    else if (arg === '--hosts-only') opts.hostsOnly = true;
    else if (arg === '--bins-only') opts.binsOnly = true;
    else if (arg === '--force') opts.force = true;
    else if (arg === '-h' || arg === '--help') opts.help = true;
    else if (arg.startsWith('--hosts=')) {
      for (const pair of arg.slice('--hosts='.length).split(',')) {
        const value = pair.trim();
        if (!value) continue;
        const idx = value.indexOf(':');
        if (idx <= 0 || idx === value.length - 1) { opts.badArgs.push(arg); continue; }
        opts.hosts.push({ ip: value.slice(idx + 1).trim(), names: [value.slice(0, idx).trim()] });
      }
    } else opts.badArgs.push(arg);
  }
  return opts;
}

function printUsage() {
  console.log([
    'OldPipe setup — prepares hosts entries and local yt-dlp / ffmpeg builds.',
    '',
    'Usage: node setup.js [flags]',
    '',
    '  --check        diagnostics only, no changes',
    '  --dry-run      print the action plan',
    '  --hosts-only   run the hosts step only',
    '  --bins-only    run the binaries step only',
    '  --force        re-download / update binaries',
    '  --hosts=host:ip[,host:ip]  custom hosts entries (default 127.0.0.1 localhost)',
    '  -h, --help     show this help',
  ].join('\n'));
}

function ensureDir(dir) {
  fs.mkdirSync(dir, { recursive: true });
}

function safeUnlink(file) {
  try { fs.unlinkSync(file); } catch { /* file is absent — that is fine */ }
}

function rmrf(dir) {
  try { fs.rmSync(dir, { recursive: true, force: true }); } catch { /* already removed */ }
}

function commandExists(cmd) {
  const probe = process.platform === 'win32'
    ? spawnSync('where', [cmd], { stdio: 'ignore' })
    : spawnSync('sh', ['-c', `command -v ${cmd}`], { stdio: 'ignore' });
  return probe.status === 0;
}

function detectMagic(buf) {
  const hex = buf.toString('hex');
  if (hex.startsWith('4d5a')) return 'pe';
  if (hex.startsWith('7f454c46')) return 'elf';
  if (hex.startsWith('504b0304')) return 'zip';
  if (hex.startsWith('1f8b')) return 'gzip';
  if (hex.startsWith('fd377a585a00')) return 'xz';
  if ([0xfeedface, 0xfeedfacf, 0xcafebabe].includes(buf.readUInt32BE(0))) return 'macho';
  if ([0xfeedface, 0xfeedfacf, 0xcefaedfe, 0xcffaedfe].includes(buf.readUInt32LE(0))) return 'macho';
  return 'unknown';
}

function sha256File(file) {
  const hash = crypto.createHash('sha256');
  const fd = fs.openSync(file, 'r');
  const buf = Buffer.alloc(1 << 20);
  try {
    let read;
    while ((read = fs.readSync(fd, buf, 0, buf.length, null)) > 0) hash.update(buf.subarray(0, read));
  } finally {
    fs.closeSync(fd);
  }
  return hash.digest('hex');
}

function downloadToFile(url, dest, maxRedirects = 5) {
  return new Promise((resolve, reject) => {
    const go = (target, left) => {
      const mod = target.startsWith('http://') ? http : https;
      const req = mod.get(target, { headers: { 'User-Agent': 'OldPipe-setup', Accept: '*/*' } }, (res) => {
        const { statusCode, headers } = res;
        if ([301, 302, 303, 307, 308].includes(statusCode) && headers.location) {
          res.resume();
          if (left <= 0) return reject(new Error('too many redirects'));
          return go(new URL(headers.location, target).toString(), left - 1);
        }
        if (statusCode !== 200) {
          res.resume();
          return reject(new Error(`HTTP ${statusCode}`));
        }
        const out = fs.createWriteStream(dest);
        res.pipe(out);
        out.on('finish', () => out.close(() => resolve()));
        out.on('error', reject);
        res.on('error', reject);
      });
      req.on('error', reject);
      req.setTimeout(120000, () => req.destroy(new Error('download timeout')));
    };
    go(url, maxRedirects);
  });
}

function fetchText(url, maxRedirects = 5) {
  return new Promise((resolve, reject) => {
    const go = (target, left) => {
      const mod = target.startsWith('http://') ? http : https;
      const req = mod.get(target, { headers: { 'User-Agent': 'OldPipe-setup' } }, (res) => {
        if ([301, 302, 303, 307, 308].includes(res.statusCode) && res.headers.location) {
          res.resume();
          if (left <= 0) return reject(new Error('too many redirects'));
          return go(new URL(res.headers.location, target).toString(), left - 1);
        }
        if (res.statusCode !== 200) {
          res.resume();
          return reject(new Error(`HTTP ${res.statusCode}`));
        }
        let body = '';
        res.setEncoding('utf8');
        res.on('data', (chunk) => { body += chunk; });
        res.on('end', () => resolve(body));
        res.on('error', reject);
      });
      req.on('error', reject);
      req.setTimeout(60000, () => req.destroy(new Error('request timeout')));
    };
    go(url, maxRedirects);
  });
}

async function lookupSha(sumsUrl, asset) {
  try {
    const text = await fetchText(sumsUrl);
    for (const line of text.split('\n')) {
      const parts = line.trim().split(/\s+/);
      if (parts.length >= 2 && parts[1].replace(/^\*/, '') === asset) return parts[0];
    }
  } catch (err) {
    logWarn(`Could not fetch checksums: ${err.message}`);
  }
  return null;
}

function verifyDownload(file, { magic, sha256, minBytes = 1024, label = 'file' } = {}) {
  const size = fs.statSync(file).size;
  if (size < minBytes) throw new Error(`${label}: file is too small (${size} bytes)`);

  const fd = fs.openSync(file, 'r');
  const head = Buffer.alloc(8);
  try {
    fs.readSync(fd, head, 0, 8, 0);
  } finally {
    fs.closeSync(fd);
  }
  const kind = detectMagic(head);
  if (magic && !magic.includes(kind)) {
    throw new Error(`${label}: unexpected signature "${kind}" (expected ${magic.join(' / ')})`);
  }
  if (sha256) {
    const actual = sha256File(file);
    if (actual.toLowerCase() !== String(sha256).toLowerCase()) {
      throw new Error(`${label}: SHA256 mismatch (expected ${sha256})`);
    }
  }
}

function smokeTest(bin, args) {
  try {
    const res = spawnSync(bin, args, { encoding: 'utf8', timeout: 30000 });
    if (res.error) return { ok: false, error: res.error.code || res.error.message, version: '' };
    const out = ((res.stdout || '') + '\n' + (res.stderr || '')).trim();
    const version = out.split('\n').map((s) => s.trim()).find(Boolean) || '';
    return { ok: out.length > 0, version, error: out ? '' : `exit code ${res.status}` };
  } catch (err) {
    return { ok: false, error: err.message, version: '' };
  }
}

function findFiles(dir, names) {
  const wanted = new Set(names.map((n) => n.toLowerCase()));
  const found = {};
  const stack = [dir];
  while (stack.length) {
    const current = stack.pop();
    let entries;
    try {
      entries = fs.readdirSync(current, { withFileTypes: true });
    } catch {
      continue;
    }
    for (const entry of entries) {
      const full = path.join(current, entry.name);
      if (entry.isDirectory()) stack.push(full);
      else if (wanted.has(entry.name.toLowerCase()) && !found[entry.name.toLowerCase()]) {
        found[entry.name.toLowerCase()] = full;
      }
    }
  }
  return found;
}

function extractArchive(archive, destDir, kind) {
  const attempts = [];
  if (kind === 'zip') {
    if (process.platform === 'win32') {
      attempts.push(['tar', ['-xf', archive, '-C', destDir]]);
      const q = (p) => `'${p.replace(/'/g, "''")}'`;
      attempts.push(['powershell', ['-NoProfile', '-NonInteractive', '-Command',
        `Expand-Archive -LiteralPath ${q(archive)} -DestinationPath ${q(destDir)} -Force`]]);
    } else {
      attempts.push(['unzip', ['-oq', archive, '-d', destDir]]);
      attempts.push(['tar', ['-xf', archive, '-C', destDir]]);
    }
  } else {
    attempts.push(['tar', ['-xf', archive, '-C', destDir]]);
  }

  const errors = [];
  for (const [cmd, args] of attempts) {
    const res = spawnSync(cmd, args, { stdio: 'ignore' });
    if (res.status === 0 && fs.readdirSync(destDir).length > 0) return { ok: true };
    errors.push(`${cmd}: ${res.error ? res.error.code : 'code ' + res.status}`);
  }
  return { ok: false, error: errors.join('; ') };
}

function ffmpegSources() {
  const platform = process.platform;
  const arch = process.arch;
  if (platform === 'win32') {
    const url = arch === 'arm64'
      ? 'https://github.com/BtbN/FFmpeg-Builds/releases/download/latest/ffmpeg-master-latest-winarm64-gpl.zip'
      : 'https://github.com/BtbN/FFmpeg-Builds/releases/download/latest/ffmpeg-master-latest-win64-gpl.zip';
    return [{ url, kind: 'zip', want: [{ name: FFMPEG_OUT, out: FFMPEG_OUT }, { name: FFPROBE_OUT, out: FFPROBE_OUT }] }];
  }
  if (platform === 'linux') {
    const url = arch === 'arm64'
      ? 'https://johnvansickle.com/ffmpeg/releases/ffmpeg-release-arm64-static.tar.xz'
      : 'https://johnvansickle.com/ffmpeg/releases/ffmpeg-release-amd64-static.tar.xz';
    return [{ url, kind: 'tar', want: [{ name: FFMPEG_OUT, out: FFMPEG_OUT }, { name: FFPROBE_OUT, out: FFPROBE_OUT }] }];
  }
  if (platform === 'darwin') {
    return [
      { url: 'https://evermeet.cx/ffmpeg/getrelease/zip', kind: 'zip', want: [{ name: 'ffmpeg', out: FFMPEG_OUT }] },
      { url: 'https://evermeet.cx/ffprobe/getrelease/zip', kind: 'zip', want: [{ name: 'ffprobe', out: FFPROBE_OUT }] },
    ];
  }
  return [];
}

function pickYtdlpSource() {
  const byPlatform = YTDLP_SOURCES[process.platform];
  if (!byPlatform) return null;
  const spec = byPlatform[process.arch];
  if (!spec) return null;
  return { label: 'yt-dlp', out: YTDLP_OUT, url: spec.url, asset: spec.asset, magic: spec.magic, sumsUrl: YTDLP_SUMS_URL, smokeArgs: ['--version'] };
}

async function installExecutable(opts, report, spec) {
  const finalPath = path.join(BIN_DIR, spec.out);

  if (fs.existsSync(finalPath) && !opts.force) {
    const smoke = smokeTest(finalPath, spec.smokeArgs);
    if (smoke.ok) {
      logOk(`${spec.label}: already installed (${smoke.version}) — ${finalPath}`);
      report.ready.push(`${spec.label} -> ${finalPath}`);
      return;
    }
    logWarn(`${spec.label}: file exists but does not run — reinstalling.`);
  }

  if (opts.check) {
    logWarn(`${spec.label}: not installed (${finalPath}).`);
    report.manual.push(`${spec.label}: installation required`);
    return;
  }
  if (opts.dryRun) {
    logInfo(`Plan: download ${spec.label} <- ${spec.url}`);
    report.manual.push(`${spec.label}: will be downloaded`);
    return;
  }

  const tmp = path.join(BIN_DIR, `.${spec.out}.part`);
  try {
    logInfo(`Downloading ${spec.label}...`);
    await downloadToFile(spec.url, tmp);
    const expected = spec.sha256 || (spec.sumsUrl ? await lookupSha(spec.sumsUrl, spec.asset) : null);
    if (!expected) logWarn(`${spec.label}: checksum unavailable, verifying signature/size only.`);
    verifyDownload(tmp, { magic: spec.magic, sha256: expected, minBytes: 100 * 1024, label: spec.label });
    if (process.platform !== 'win32') fs.chmodSync(tmp, 0o755);
    fs.renameSync(tmp, finalPath);

    const smoke = smokeTest(finalPath, spec.smokeArgs);
    if (!smoke.ok) throw new Error(`smoke test failed (${smoke.error || 'no output'})`);
    logOk(`${spec.label} installed: ${finalPath} (${smoke.version})`);
    report.changed.push(`${spec.label} -> ${finalPath}`);
  } catch (err) {
    safeUnlink(tmp);
    logFail(`${spec.label}: ${err.message}`);
    report.failed.push(`${spec.label}: ${err.message}`);
  }
}

async function installFfmpeg(opts, report, parts) {
  const targets = [
    { out: FFMPEG_OUT, args: ['-version'] },
    { out: FFPROBE_OUT, args: ['-version'] },
  ];

  const statuses = targets.map((t) => {
    const p = path.join(BIN_DIR, t.out);
    const smoke = fs.existsSync(p) ? smokeTest(p, t.args) : { ok: false, version: '' };
    return { ...t, path: p, smoke };
  });

  if (statuses.every((s) => s.smoke.ok) && !opts.force) {
    for (const s of statuses) {
      logOk(`ffmpeg/${s.out}: already installed (${s.smoke.version}) — ${s.path}`);
      report.ready.push(`ffmpeg/${s.out} -> ${s.path}`);
    }
    return;
  }

  if (opts.check) {
    for (const s of statuses) {
      if (s.smoke.ok) logOk(`ffmpeg/${s.out}: found (${s.path}).`);
      else logWarn(`ffmpeg/${s.out}: not installed (${s.path}).`);
    }
    report.manual.push('ffmpeg/ffprobe: installation required');
    return;
  }
  if (opts.dryRun) {
    for (const part of parts) logInfo(`Plan: download ffmpeg <- ${part.url}`);
    report.manual.push('ffmpeg: will be downloaded');
    return;
  }

  const workDir = fs.mkdtempSync(path.join(os.tmpdir(), 'oldpipe-ffmpeg-'));
  try {
    for (const part of parts) {
      const archive = path.join(workDir, 'download.part');
      const extractDir = fs.mkdtempSync(path.join(workDir, 'extract-'));
      logInfo('Downloading ffmpeg build...');
      try {
        await downloadToFile(part.url, archive);
        verifyDownload(archive, {
          magic: part.kind === 'zip' ? ['zip'] : ['gzip', 'xz'],
          minBytes: 1024 * 1024,
          label: 'ffmpeg archive',
        });
        logInfo('Extracting archive...');
        const extracted = extractArchive(archive, extractDir, part.kind);
        if (!extracted.ok) throw new Error(`extraction failed (${extracted.error})`);
      } catch (err) {
        logWarn(`Build skipped: ${err.message}`);
        continue;
      } finally {
        safeUnlink(archive);
      }

      const found = findFiles(extractDir, part.want.map((w) => w.name));
      for (const w of part.want) {
        const src = found[w.name.toLowerCase()];
        if (!src) {
          logWarn(`"${w.name}" not found in the archive.`);
          continue;
        }
        const dest = path.join(BIN_DIR, w.out);
        try {
          fs.copyFileSync(src, dest);
          if (process.platform !== 'win32') fs.chmodSync(dest, 0o755);
        } catch (err) {
          logFail(`Could not install ${w.out}: ${err.code || err.message}`);
          report.failed.push(`ffmpeg/${w.out}: ${err.code || err.message}`);
        }
      }
    }

    for (const target of targets) {
      const dest = path.join(BIN_DIR, target.out);
      if (!fs.existsSync(dest)) continue;
      const smoke = smokeTest(dest, target.args);
      if (smoke.ok) {
        logOk(`${target.out} installed: ${dest} (${smoke.version})`);
        report.ready.push(`ffmpeg/${target.out} -> ${dest}`);
      } else {
        logFail(`${target.out}: smoke test failed (${smoke.error || 'no output'})`);
        report.failed.push(`ffmpeg/${target.out}: smoke test`);
      }
    }
  } finally {
    rmrf(workDir);
  }
}

function hostsPathFor(platform) {
  if (platform === 'win32') {
    const root = process.env.SystemRoot || 'C:\\Windows';
    return path.join(root, 'System32', 'drivers', 'etc', 'hosts');
  }
  if (platform === 'linux' || platform === 'darwin') return '/etc/hosts';
  throw new Error(`unsupported platform: ${platform}`);
}

function canWriteHosts(file) {
  try {
    const fd = fs.openSync(file, 'r+');
    fs.closeSync(fd);
    return true;
  } catch {
    return false;
  }
}

function hostsPermissionHint() {
  return process.platform === 'win32'
    ? 'Run the terminal as Administrator and retry: node setup.js --hosts-only'
    : 'Run with root privileges: sudo node setup.js --hosts-only';
}

function validateEntries(entries) {
  const hostRe = /^(?=.{1,253}$)([A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/;
  const ipv4Re = /^(\d{1,3}\.){3}\d{1,3}$/;
  const out = [];
  const errors = [];
  const seen = new Set();

  for (const entry of entries) {
    const ip = String(entry.ip || '').trim();
    const isV4 = ipv4Re.test(ip) && ip.split('.').every((n) => Number(n) >= 0 && Number(n) <= 255);
    const isV6 = ip.includes(':') && /^[0-9A-Fa-f:]+$/.test(ip);
    if (!isV4 && !isV6) {
      errors.push(`invalid IP "${ip}"`);
      continue;
    }

    const names = (entry.names || []).map((n) => String(n).trim()).filter(Boolean);
    if (!names.length) {
      errors.push(`no name given for ${ip}`);
      continue;
    }

    const goodNames = [];
    for (const name of names) {
      if (!hostRe.test(name)) {
        errors.push(`invalid name "${name}"`);
        continue;
      }
      goodNames.push(name);
    }
    if (!goodNames.length) continue;

    const key = `${ip} ${goodNames.join(' ')}`;
    if (seen.has(key)) continue;
    seen.add(key);
    out.push({ ip, names: goodNames });
  }

  return { entries: out, errors };
}

function planHosts(text, blockLines) {
  const eol = text.includes('\r\n') ? '\r\n' : '\n';
  const lines = text.length ? text.split(/\r?\n/) : [];
  const out = [];
  let blocks = 0;
  let i = 0;

  while (i < lines.length) {
    const trimmed = lines[i].trim();
    if (trimmed === MARKERS.begin) {
      let j = i + 1;
      while (j < lines.length && lines[j].trim() !== MARKERS.end) j++;
      if (j >= lines.length) return { error: 'unclosed OLDPIPE block found in hosts — edit cancelled.' };
      blocks++;
      i = j + 1;
      continue;
    }
    if (trimmed === MARKERS.end) {
      return { error: 'stray closing OLDPIPE marker found in hosts — edit cancelled.' };
    }
    out.push(lines[i]);
    i++;
  }

  while (out.length && out[out.length - 1].trim() === '') out.pop();

  const block = [MARKERS.begin, ...blockLines, MARKERS.end];
  const nextText = out.concat(block).join(eol) + eol;
  const normalizedCurrent = text.replace(/\r\n/g, '\n');
  const normalizedNext = nextText.replace(/\r\n/g, '\n');

  return { changed: normalizedCurrent !== normalizedNext, text: nextText, block: block.join('\n'), blocks };
}

function writeHostsAtomic(file, newText) {
  const backup = file + '.oldpipe-setup.bak';
  const tmp = path.join(path.dirname(file), '.hosts.oldpipe.tmp');

  if (fs.existsSync(file)) fs.copyFileSync(file, backup);
  fs.writeFileSync(tmp, newText);

  try {
    fs.renameSync(tmp, file);
  } catch (err) {
    safeUnlink(tmp);
    if (fs.existsSync(backup) && fs.existsSync(file)) {
      try { fs.copyFileSync(backup, file); } catch { /* the backup remains on disk */ }
    }
    throw err;
  }
}

function flushDns() {
  try {
    if (process.platform === 'win32') {
      spawnSync('ipconfig', ['/flushdns'], { stdio: 'ignore' });
    } else if (process.platform === 'linux') {
      if (commandExists('resolvectl')) spawnSync('resolvectl', ['flush-caches'], { stdio: 'ignore' });
      else if (commandExists('nscd')) spawnSync('nscd', ['-i', 'hosts'], { stdio: 'ignore' });
    } else if (process.platform === 'darwin') {
      spawnSync('dscacheutil', ['-flushcache'], { stdio: 'ignore' });
      spawnSync('killall', ['-HUP', 'mDNSResponder'], { stdio: 'ignore' });
    }
  } catch { /* flushing the cache is not critical */ }
}

function runHosts(opts, report) {
  logStep('Configuring hosts');

  let hostsFile;
  try {
    hostsFile = hostsPathFor(process.platform);
  } catch (err) {
    logFail(err.message);
    report.failed.push('hosts: unsupported platform');
    return;
  }
  logInfo(`hosts file: ${hostsFile}`);

  const validated = validateEntries(opts.hosts.length ? opts.hosts : DEFAULT_HOST_ENTRIES);
  for (const error of validated.errors) logFail(`hosts: ${error}`);
  if (!validated.entries.length) {
    report.failed.push('hosts: no valid entries');
    return;
  }
  const blockLines = validated.entries.map((e) => `${e.ip}\t${e.names.join(' ')}`);

  let current = '';
  try {
    current = fs.readFileSync(hostsFile, 'utf8');
  } catch (err) {
    logWarn(`Could not read hosts (${err.code || err.message}) — the file will be created.`);
  }

  const plan = planHosts(current, blockLines);
  if (plan.error) {
    logFail(plan.error);
    report.failed.push('hosts: broken markup');
    return;
  }

  if (opts.check) {
    if (plan.changed) logWarn('OLDPIPE entries are missing or outdated.');
    else logOk('OLDPIPE entries are already up to date.');
    if (canWriteHosts(hostsFile)) logOk('hosts file is writable.');
    else {
      logWarn('No permission to write to hosts.');
      report.manual.push(hostsPermissionHint());
    }
    return;
  }

  if (!plan.changed) {
    logOk('OLDPIPE entries are already up to date — no changes needed.');
    report.ready.push(`hosts: ${hostsFile}`);
    return;
  }

  if (opts.dryRun) {
    logInfo('Plan: update the OLDPIPE block in hosts:');
    plan.block.split('\n').forEach((line) => console.log('   ' + line));
    report.manual.push(`hosts: apply manually (${hostsFile})`);
    return;
  }

  if (!canWriteHosts(hostsFile)) {
    logFail('No permission to write to the hosts file.');
    report.manual.push(hostsPermissionHint());
    report.failed.push('hosts: no write permission');
    return;
  }

  try {
    writeHostsAtomic(hostsFile, plan.text);
    logOk(`hosts updated (backup: ${path.basename(hostsFile)}.oldpipe-setup.bak)${plan.blocks ? '' : ''}.`);
    report.changed.push(`hosts: ${hostsFile}`);
    flushDns();
  } catch (err) {
    logFail(`Could not write hosts: ${err.code || err.message}`);
    report.failed.push('hosts: write error');
    report.manual.push('hosts: restore from *.oldpipe-setup.bak if needed');
  }
}

async function runBins(opts, report) {
  logStep('Installing yt-dlp and ffmpeg');
  if (!opts.check && !opts.dryRun) ensureDir(BIN_DIR);
  logInfo(`Binaries directory: ${BIN_DIR}`);

  const ytdlp = pickYtdlpSource();
  if (!ytdlp) {
    logFail(`No yt-dlp build for ${process.platform}/${process.arch}.`);
    report.failed.push('yt-dlp: no build for this platform');
  } else {
    await installExecutable(opts, report, ytdlp);
  }

  const parts = ffmpegSources();
  if (!parts.length) {
    logFail(`No ffmpeg build for ${process.platform}/${process.arch}.`);
    report.failed.push('ffmpeg: no build for this platform');
  } else {
    await installFfmpeg(opts, report, parts);
  }
}

function printIntegrationHints() {
  logStep('Paths summary');
  console.log(`  yt-dlp : ${path.join(BIN_DIR, YTDLP_OUT)}`);
  console.log(`  ffmpeg : ${path.join(BIN_DIR, FFMPEG_OUT)}`);
  console.log(`  ffprobe: ${path.join(BIN_DIR, FFPROBE_OUT)}`);
  console.log('');
  console.log('  Local run (php -S / PHP CLI):');
  console.log(`    add ${BIN_DIR} to PATH or point PHP to these paths via the environment.`);
  console.log('    includes/config.inc.php looks for FFMPEG_BIN/YTDLP_BIN in system directories');
  console.log('    (/usr/local/bin, C:/ffmpeg/bin, C:/yt-dlp/yt-dlp.exe, etc.).');
  console.log('  Docker:');
  console.log('    the php-fpm image does not include yt-dlp/ffmpeg; the mounted ./bin is visible');
  console.log('    inside the container as /var/www/html/bin.');
}

function printReport(opts, report) {
  logStep('Summary report');
  if (opts.check) logInfo('--check mode: no files were modified.');
  if (opts.dryRun) logInfo('--dry-run mode: no files were modified.');

  const section = (title, items, bullet) => {
    console.log(`\n${title} (${items.length}):`);
    if (!items.length) console.log('  — none');
    else items.forEach((item) => console.log(`  ${bullet} ${item}`));
  };

  section('Changed', report.changed, '•');
  section('Ready to use', report.ready, '•');
  section('Manual steps required', report.manual, '•');

  if (report.failed.length) section('Errors', report.failed, '!');

  console.log('');
  if (report.failed.length) logFail(`Finished with errors (${report.failed.length}).`);
  else logOk('Finished successfully.');
}

async function main() {
  const opts = parseArgs(process.argv.slice(2));
  if (opts.help) {
    printUsage();
    return 0;
  }

  console.log(`${C.c}OldPipe setup${C.x} — ${process.platform}/${process.arch}, Node ${process.version}`);
  if (opts.badArgs.length) logWarn(`Unknown arguments ignored: ${opts.badArgs.join(', ')}`);
  logInfo(`Mode: ${opts.check ? '--check' : opts.dryRun ? '--dry-run' : 'install'}`);

  const report = { changed: [], ready: [], manual: [], failed: [] };

  let doHosts = true;
  let doBins = true;
  if (opts.hostsOnly && opts.binsOnly) {
    logWarn('--hosts-only and --bins-only given together — running both steps.');
  } else if (opts.hostsOnly) {
    doBins = false;
  } else if (opts.binsOnly) {
    doHosts = false;
  }

  if (doHosts) runHosts(opts, report);
  if (doBins) await runBins(opts, report);

  printReport(opts, report);
  printIntegrationHints();

  return report.failed.length ? 1 : 0;
}

main().then((code) => process.exit(code)).catch((err) => {
  logFail(err && err.stack ? err.stack : String(err));
  process.exit(1);
});
