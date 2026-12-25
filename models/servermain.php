<?php
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require_once __DIR__ . '/../init.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/Nameserver.php';

$PHP_Self            = $_SERVER['PHP_SELF'];
$PHP_Self_PathInfo   = pathinfo($PHP_Self);
$ServerAddress       = $_SERVER['SERVER_ADDR']     ?? '';
$ServerName          = $_SERVER['SERVER_NAME']     ?? '';
$ServerSoftware      = $_SERVER['SERVER_SOFTWARE'] ?? '';
$ServerProtocol      = $_SERVER['SERVER_PROTOCOL'] ?? '';
$ServerRequestMethod = $_SERVER['REQUEST_METHOD']  ?? 'GET';
$ServerRequestTime   = $_SERVER['REQUEST_TIME']    ?? time();
$ServerRequestTimeDT = new DateTime("@$ServerRequestTime");
$ServerRequestTimeConverted = $ServerRequestTimeDT->format('F j, Y, g:i a');
$ServerRoot          = $_SERVER['DOCUMENT_ROOT']   ?? '';

if (
    (isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on' || $_SERVER['HTTPS'] == 1)) ||
    (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
) {
    $ServerHTTP = 'https';
} else {
    $ServerHTTP = 'http';
}

$FileName        = $_SERVER['SCRIPT_FILENAME'] ?? '';
$ServerPort      = $_SERVER['SERVER_PORT']     ?? '';
$ServerSignature = $_SERVER['SERVER_SIGNATURE'] ?? '';
$ScriptName      = $_SERVER['SCRIPT_NAME']     ?? '';
$RequestURI      = $_SERVER['REQUEST_URI']     ?? '';
$HTTP_Host       = $_SERVER['HTTP_HOST']       ?? 'localhost';
$HTTP_Host_Full  = $ServerHTTP . '://' . $HTTP_Host;

define('INNERTUBE_API_KEY',     'AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8');
define('INNERTUBE_CLIENT_NAME', 'WEB');
define('INNERTUBE_CLIENT_VER',  '2.20260709.01.00');
define('INNERTUBE_BASE_URL',    'https://www.youtube.com/youtubei/v1/');
define('INNERTUBE_ORIGIN',      'https://www.youtube.com');

$ApiKey      = INNERTUBE_API_KEY;
$ApiUrl      = 'www.youtube.com';
$ApiUrl_Full = 'https://www.youtube.com';
$Api_Version = 'v1';
$ApiBase     = INNERTUBE_BASE_URL;

$__cfg = ($_SERVER['DOCUMENT_ROOT'] ?? '') . '/includes/config.inc.php';
if (!is_file($__cfg)) {
    $__cfg = __DIR__ . '/../includes/config.inc.php';
}
require_once($__cfg);

if (!defined('CACHE_TTL_STREAMS')) {
    define('CACHE_TTL_STREAMS', 3 * 3600);
}
if (!defined('CACHE_TTL_TIMEDTEXT')) {
    define('CACHE_TTL_TIMEDTEXT', 6 * 3600);
}

function _itube_proxy_opts(?CurlHandle $ch = null): void
{
    if ($ch === null) {
        return;
    }
    $proxyPort = defined('PROXY_PORT') ? (int)PROXY_PORT : 0;
    if (!defined('PROXY_HOST') || PROXY_HOST === '' || $proxyPort <= 0) {
        return;
    }
    if (function_exists('yt_stream_proxy_url')) {
        $proxyUrl = yt_stream_proxy_url();
        if ($proxyUrl !== '') {
            curl_setopt($ch, CURLOPT_PROXY, $proxyUrl);
            if (str_starts_with($proxyUrl, 'socks5h://') && defined('CURLPROXY_SOCKS5_HOSTNAME')) {
                curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5_HOSTNAME);
            } elseif (defined('PROXY_TYPE')) {
                curl_setopt($ch, CURLOPT_PROXYTYPE, PROXY_TYPE);
            }
            return;
        }
    }
    curl_setopt($ch, CURLOPT_PROXY,     PROXY_HOST);
    curl_setopt($ch, CURLOPT_PROXYPORT, $proxyPort);
    if (defined('PROXY_TYPE')) {
        curl_setopt($ch, CURLOPT_PROXYTYPE, PROXY_TYPE);
    }
    $proxyUser = defined('PROXY_USER') ? (string)PROXY_USER : '';
    $proxyPass = defined('PROXY_PASS') ? (string)PROXY_PASS : '';
    if ($proxyUser !== '') {
        curl_setopt($ch, CURLOPT_PROXYUSERPWD, $proxyUser . ':' . $proxyPass);
    }
}

function _itube_ssl_opts(CurlHandle $ch): void
{
    yt_curl_ssl_opts($ch);
}

function ytdlp_ca_bundle(): string
{
    static $resolved = null;
    if ($resolved !== null) {
        return $resolved;
    }

    $candidates = [];
    if (defined('YTDLP_CA_BUNDLE') && is_string(YTDLP_CA_BUNDLE) && YTDLP_CA_BUNDLE !== '') {
        $candidates[] = YTDLP_CA_BUNDLE;
    }
    if (function_exists('yt_ca_bundle')) {
        $cfgBundle = yt_ca_bundle();
        if (is_string($cfgBundle) && $cfgBundle !== '') {
            $candidates[] = $cfgBundle;
        }
    }
    foreach (['SSL_CERT_FILE', 'REQUESTS_CA_BUNDLE', 'CURL_CA_BUNDLE'] as $envKey) {
        $envVal = getenv($envKey);
        if (is_string($envVal) && $envVal !== '') {
            $candidates[] = $envVal;
        }
    }
    foreach (['curl.cainfo', 'openssl.cafile'] as $iniKey) {
        $iniVal = (string)ini_get($iniKey);
        if ($iniVal !== '') {
            $candidates[] = $iniVal;
        }
    }

    $candidates[] = __DIR__ . '/cacert.pem';
    $candidates[] = dirname(__DIR__) . '/cacert.pem';
    if (defined('CACHE_DIR') && is_string(CACHE_DIR) && CACHE_DIR !== '') {
        $candidates[] = rtrim(CACHE_DIR, '/\\') . '/gv_cache/cacert.pem';
    }

    foreach ($candidates as $path) {
        $norm = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, trim($path));
        if ($norm !== '' && @is_file($norm) && @is_readable($norm) && (int)@filesize($norm) > 10240) {
            return $resolved = realpath($norm) ?: $norm;
        }
    }

    return $resolved = '';
}

function innertube_context(string $hl = 'en', string $gl = 'US'): array
{
    return [
        'client' => [
            'hl'               => $hl,
            'gl'               => $gl,
            'clientName'       => INNERTUBE_CLIENT_NAME,
            'clientVersion'    => INNERTUBE_CLIENT_VER,
            'originalUrl'      => INNERTUBE_ORIGIN,
            'platform'         => 'DESKTOP',
            'utcOffsetMinutes' => 0,
        ],
    ];
}

function innertube_post(string $endpoint, array $payload, string $hl = 'en', string $gl = 'US'): ?array
{
    $payload['context'] = innertube_context($hl, $gl);
    $url  = INNERTUBE_BASE_URL . $endpoint . '?key=' . INNERTUBE_API_KEY . '&prettyPrint=false';
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL,            $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT,        25);
    curl_setopt($ch, CURLOPT_POST,           true);
    curl_setopt($ch, CURLOPT_POSTFIELDS,     $json);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($json),
        'Origin: '  . INNERTUBE_ORIGIN,
        'Referer: ' . INNERTUBE_ORIGIN . '/',
        'X-YouTube-Client-Name: 1',
        'X-YouTube-Client-Version: ' . INNERTUBE_CLIENT_VER,
        'X-Origin: ' . INNERTUBE_ORIGIN,
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
        'Accept-Language: en-US,en;q=0.9',
        'Accept: application/json',
    ]);
    _itube_ssl_opts($ch);
    _itube_proxy_opts($ch);
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);

    if ($code !== 200 || $res === false || $err !== '') {
        return null;
    }
    $decoded = json_decode($res, true);
    return is_array($decoded) ? $decoded : null;
}

function innertube_post_as(string $endpoint, array $payload, array $client, array $headers): ?array
{
    $payload['context'] = [
        'client' => array_merge([
            'hl' => 'en',
            'gl' => 'US',
        ], $client),
    ];

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $url  = INNERTUBE_BASE_URL . $endpoint . '?key=' . INNERTUBE_API_KEY . '&prettyPrint=false';

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL,            $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT,        25);
    curl_setopt($ch, CURLOPT_POST,           true);
    curl_setopt($ch, CURLOPT_POSTFIELDS,     $json);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge([
        'Content-Type: application/json',
        'Content-Length: ' . strlen($json),
        'Accept: application/json',
    ], $headers));
    _itube_ssl_opts($ch);
    _itube_proxy_opts($ch);
    $res       = curl_exec($ch);
    $code      = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_errno($ch);
    $errorText = curl_error($ch);

    if ($code !== 200 || $res === false || $curlError !== 0) {
        $videoId = (string)($payload['videoId'] ?? '');
        error_log(
            '[innertube] endpoint=' . $endpoint
            . ($videoId !== '' ? ' v=' . $videoId : '')
            . ' http=' . $code
            . ' curl=' . $curlError
            . ($errorText !== '' ? ' ' . $errorText : '')
        );
        return null;
    }

    $decoded = json_decode($res, true);
    return is_array($decoded) ? $decoded : null;
}

function _ytdlp_exec_once(array $args, array $env, int $timeout, string $videoId): array
{
    $proc = @proc_open($args, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($proc)) {
        $procErr = error_get_last();
        error_log('[ytdlp] proc_open failed v=' . $videoId . ' bin=' . YTDLP_BIN
            . ($procErr !== null ? ' ' . $procErr['message'] : ''));
        return [-1, '', '', false, false];
    }

    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $out      = '';
    $err      = '';
    $exitCode = null;
    $timedOut = false;
    $deadline = time() + $timeout;
    do {
        $out .= (string)stream_get_contents($pipes[1]);
        $err .= (string)stream_get_contents($pipes[2]);
        $st = proc_get_status($proc);
        if (!$st['running']) {
            $exitCode = (int)$st['exitcode'];
            break;
        }
        if (time() > $deadline) {
            $timedOut = true;
            proc_terminate($proc);
            break;
        }
        usleep(50000);
    } while (true);
    $out .= (string)stream_get_contents($pipes[1]);
    $err .= (string)stream_get_contents($pipes[2]);

    fclose($pipes[1]);
    fclose($pipes[2]);
    $closeCode = proc_close($proc);
    if ($exitCode === null || $exitCode < 0) {
        $exitCode = $closeCode;
    }

    return [$exitCode, $out, trim($err), $timedOut, true];
}

function ytdlp_get_streams(string $videoId): ?array
{
    if (!defined('YTDLP_BIN') || YTDLP_BIN === '') {
        return null;
    }

    if (!function_exists('proc_open')) {
        error_log('[ytdlp] proc_open is disabled in php.ini v=' . $videoId);
        return null;
    }

    $env = getenv();
    if (!is_array($env)) {
        $env = [];
    }

    $caBundle = ytdlp_ca_bundle();
    if ($caBundle !== '') {
        foreach (['SSL_CERT_FILE', 'REQUESTS_CA_BUNDLE', 'CURL_CA_BUNDLE'] as $caVar) {
            $env[$caVar] = $caBundle;
        }
    }

    $args = [
        YTDLP_BIN, '-J', '--no-warnings', '--no-playlist', '--skip-download',
        '--socket-timeout', '15',
    ];
    // yt-dlp needs a JS runtime for YouTube signature/challenge solving.
    // Without it, muxed/progressive formats may be missing (video-only DASH only).
    $jsRuntime = '';
    $nodeExe = 'C:\\Program Files\\nodejs\\node.exe';
    if (is_file($nodeExe)) {
        $jsRuntime = 'node:' . $nodeExe;
    } elseif (trim((string)@shell_exec('where node 2>NUL')) !== '') {
        $jsRuntime = 'node';
    }
    if ($jsRuntime !== '') {
        $args[] = '--js-runtimes';
        $args[] = $jsRuntime;
    }
    $proxyUrl = function_exists('yt_stream_proxy_url') ? yt_stream_proxy_url() : '';
    if ($proxyUrl === '' && defined('PROXY_HOST') && PROXY_HOST !== '' && defined('PROXY_PORT') && (int)PROXY_PORT > 0) {
        $scheme = (defined('PROXY_TYPE') && PROXY_TYPE === CURLPROXY_SOCKS5) ? 'socks5h://' : 'http://';
        $auth = (defined('PROXY_USER') && PROXY_USER !== '')
            ? rawurlencode((string)PROXY_USER) . ':' . rawurlencode(defined('PROXY_PASS') ? (string)PROXY_PASS : '') . '@'
            : '';
        $proxyUrl = $scheme . $auth . PROXY_HOST . ':' . (int)PROXY_PORT;
    }
    // Always pass --proxy: an empty value disables the system proxy inherited
    // by Python under Apache (WinINET/Fiddler 127.0.0.1:8888), which otherwise
    // breaks TLS verification and returns 404 on the YouTube API page.
    $args[] = '--proxy';
    $args[] = $proxyUrl;

    $url = 'https://www.youtube.com/watch?v=' . $videoId;
    $baseArgs = $args;
    $args = [...$baseArgs, $url];

    $timeout = defined('YTDLP_TIMEOUT') ? (int)YTDLP_TIMEOUT : 30;
    [$exitCode, $out, $err, $timedOut, $started] = _ytdlp_exec_once($args, $env, $timeout, $videoId);
    if (!$started) {
        return null;
    }

    if ($exitCode !== 0 && !$timedOut && stripos($err, 'CERTIFICATE_VERIFY_FAILED') !== false) {
        [$exitCode, $out, $err, $timedOut] = _ytdlp_exec_once(
            [...$baseArgs, '--no-check-certificates', $url], $env, $timeout, $videoId
        );
    }

    if ($err !== '' || $timedOut || $exitCode !== 0) {
        error_log('[ytdlp] v=' . $videoId . ' exit=' . $exitCode . ($timedOut ? ' timeout' : '')
            . ($err !== '' ? ' stderr: ' . substr($err, 0, 2000) : ''));
    }

    $j = json_decode($out, true);
    if (!is_array($j)) {
        return null;
    }

    if (!empty($j['is_live']) && !empty($j['manifest_url'])) {
        return [
            'title'              => $j['title'] ?? '',
            'author'             => $j['uploader'] ?? '',
            'lengthSeconds'      => 0,
            'keywords'           => $j['tags'] ?? [],
            'ua'                 => 'Mozilla/5.0',
            'isLive'             => true,
            'hlsUrl'             => $j['manifest_url'],
            'formats'            => [],
            'videoOnly'          => [],
            'audioOnly'          => null,
            'adaptiveFullAccess' => false,
        ];
    }

    $sourceFormats = is_array($j['formats'] ?? null) ? $j['formats'] : [];
    if ($sourceFormats === []) {
        error_log('[ytdlp] no formats returned v=' . $videoId);
        return null;
    }

    $formats   = [];
    $videoOnly = [];
    $audioOnly = null;
    $ua        = 'Mozilla/5.0';

    $heightByItag = [
        5 => 240, 17 => 144, 18 => 360, 22 => 720, 34 => 360,
        35 => 480, 36 => 240, 37 => 1080, 43 => 360, 44 => 480,
        45 => 720, 46 => 1080, 133 => 240, 134 => 360, 135 => 480,
        136 => 720, 137 => 1080, 160 => 144, 242 => 240, 243 => 360,
        244 => 480, 247 => 720, 248 => 1080,
    ];

    foreach ($sourceFormats as $f) {
        if (!is_array($f) || empty($f['url']) || !is_string($f['url'])) {
            continue;
        }

        $vc   = (string)($f['vcodec'] ?? 'none');
        $ac   = (string)($f['acodec'] ?? 'none');
        $itag = (int)($f['format_id'] ?? 0);
        $len  = (int)($f['filesize'] ?? ($f['filesize_approx'] ?? 0));
        $ext  = strtolower((string)($f['ext'] ?? 'mp4'));

        if (!empty($f['http_headers']['User-Agent'])) {
            $ua = (string)$f['http_headers']['User-Agent'];
        }

        if ($itag <= 0 || !preg_match('#^https?://#i', $f['url'])) {
            continue;
        }

        if ($vc !== 'none' && $ac !== 'none' && in_array($ext, ['mp4', 'webm'], true)) {
            $height = (int)($f['height'] ?? ($heightByItag[$itag] ?? 0));
            if ($height <= 0) {
                continue;
            }

            $mime = $ext === 'webm' ? 'video/webm' : 'video/mp4';
            $codecs = trim($vc . ', ' . $ac, ', ');
            if ($codecs !== '') {
                $mime .= '; codecs="' . $codecs . '"';
            }

            $formats[$itag] = [
                'itag'          => $itag,
                'url'           => $f['url'],
                'mimeType'      => $mime,
                'width'         => (int)($f['width'] ?? 0),
                'height'        => $height,
                'contentLength' => $len,
                'qualityLabel'  => (string)($f['format_note'] ?? ($height . 'p')),
            ];
            continue;
        }

        if ($ac === 'none' && str_starts_with($vc, 'avc1') && $ext === 'mp4') {
            $height = (int)($f['height'] ?? 0);
            if ($height <= 0) {
                $height = $heightByItag[$itag] ?? 0;
            }
            if ($height <= 0) {
                continue;
            }

            $fps = (int)($f['fps'] ?? 30);
            $candidate = [
                'itag'          => $itag,
                'url'           => $f['url'],
                'mimeType'      => 'video/mp4',
                'height'        => $height,
                'width'         => (int)($f['width'] ?? 0),
                'fps'           => $fps,
                'qualityLabel'  => $height . 'p' . ($fps >= 50 ? $fps : ''),
                'contentLength' => $len,
                'bitrate'       => (int)(($f['tbr'] ?? 0) * 1000),
            ];

            $current = $videoOnly[$height] ?? null;
            if ($current === null
                || $candidate['fps'] > $current['fps']
                || ($candidate['fps'] === $current['fps'] && $candidate['bitrate'] > $current['bitrate'])) {
                $videoOnly[$height] = $candidate;
            }
            continue;
        }

        if ($vc === 'none' && str_starts_with($ac, 'mp4a') && in_array($ext, ['m4a', 'mp4'], true)) {
            if ((int)($f['audio_channels'] ?? 2) > 2) {
                continue;
            }

            $bitrate = (int)(($f['tbr'] ?? 0) * 1000);
            $isLc = str_starts_with($ac, 'mp4a.40.2');
            $candidate = [
                'itag'          => $itag,
                'url'           => $f['url'],
                'mimeType'      => 'audio/mp4',
                'bitrate'       => $bitrate,
                'contentLength' => $len,
                'lc'            => $isLc,
            ];

            if ($audioOnly === null
                || ($isLc && empty($audioOnly['lc']))
                || ($isLc === !empty($audioOnly['lc']) && $bitrate > (int)$audioOnly['bitrate'])) {
                $audioOnly = $candidate;
            }
        }
    }

    if ($formats === [] && $videoOnly === []) {
        error_log(
            '[ytdlp] no supported muxed/video formats v=' . $videoId
            . ' raw_formats=' . count($sourceFormats)
        );
        return null;
    }

    krsort($videoOnly);

    return [
        'title'              => $j['title'] ?? '',
        'author'             => $j['uploader'] ?? '',
        'lengthSeconds'      => (int)($j['duration'] ?? 0),
        'keywords'           => $j['tags'] ?? [],
        'ua'                 => $ua,
        'formats'            => $formats,
        'videoOnly'          => $videoOnly,
        'audioOnly'          => $audioOnly,
        'adaptiveFullAccess' => $audioOnly !== null && !empty($videoOnly),
    ];
}

function _igs_cache_file(string $videoId): string
{
    $dir = defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir();
    return $dir . '/streams_' . preg_replace('/[^A-Za-z0-9_-]/', '', $videoId) . '.json';
}

function _igs_stream_min_expire(array $streams): ?int
{
    $minimum = null;

    $scan = static function (mixed $node) use (&$scan, &$minimum): void {
        if (is_array($node)) {
            foreach ($node as $value) {
                $scan($value);
            }
            return;
        }

        if (!is_string($node) || !str_starts_with($node, 'http')) {
            return;
        }

        $query = parse_url($node, PHP_URL_QUERY);
        if (!is_string($query) || $query === '') {
            return;
        }

        parse_str($query, $params);
        $expire = $params['expire'] ?? null;
        if (is_scalar($expire) && ctype_digit((string)$expire)) {
            $timestamp = (int)$expire;
            if ($timestamp > 0 && ($minimum === null || $timestamp < $minimum)) {
                $minimum = $timestamp;
            }
        }
    };

    $scan($streams);
    return $minimum;
}

function _igs_cache_read(string $videoId, bool $ignoreTtl = false): ?array
{
    $f = _igs_cache_file($videoId);
    if (!is_file($f)) {
        return null;
    }

    $ttl = defined('CACHE_TTL_STREAMS') ? (int)CACHE_TTL_STREAMS : 3 * 3600;
    $ttl = max(300, min($ttl, 2 * 3600));
    if ($ignoreTtl) {
        $ttl = 24 * 3600;
    }

    if ((time() - (int)@filemtime($f)) > $ttl) {
        return null;
    }

    $c = json_decode((string)@file_get_contents($f), true);
    if (!is_array($c) || (empty($c['formats']) && empty($c['videoOnly']) && empty($c['hlsUrl']))) {
        return null;
    }

    if (!empty($c['partial']) || (isset($c['probeOk']) && $c['probeOk'] === false) || !empty($c['_partial_expires'])) {
        @unlink($f);
        return null;
    }

    $expiresAt = _igs_stream_min_expire($c);
    if ($expiresAt !== null && $expiresAt <= time() + 300) {
        error_log('[streams] cache expired or expiring soon v=' . $videoId . ' expire=' . $expiresAt);
        return null;
    }

    if (!empty($c['formats']) && is_array($c['formats'])) {
        $fixed = [];
        foreach ($c['formats'] as $key => $value) {
            $fixed[(int)$key] = $value;
        }
        $c['formats'] = $fixed;
    }

    if (!empty($c['videoOnly']) && is_array($c['videoOnly'])) {
        $fixed = [];
        foreach ($c['videoOnly'] as $key => $value) {
            $fixed[(int)$key] = $value;
        }
        krsort($fixed);
        $c['videoOnly'] = $fixed;
    }

    return $c;
}

function _igs_cache_write(string $videoId, array $data): void
{
    $f   = _igs_cache_file($videoId);
    $tmp = $f . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) !== false) {
        @rename($tmp, $f);
    } else {
        @unlink($tmp);
    }
}

function innertube_peek_streams(string $videoId): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
        return null;
    }
    return _igs_cache_read($videoId, true);
}

function innertube_streams_fresh(string $videoId): bool
{
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
        return false;
    }
    return _igs_cache_read($videoId) !== null;
}

function innertube_get_streams(string $videoId, bool $force = false): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
        return null;
    }

    if (!$force) {
        $cached = _igs_cache_read($videoId);
        if ($cached !== null) {
            return $cached;
        }
    }

    $lockFile = sys_get_temp_dir() . '/itube_streams_' . preg_replace('/[^A-Za-z0-9_-]/', '', $videoId) . '.lock';
    $lock = @fopen($lockFile, 'c');
    if ($lock !== false) {
        flock($lock, LOCK_EX);
    }

    try {
        if (!$force) {
            $cached = _igs_cache_read($videoId);
            if ($cached !== null) {
                return $cached;
            }
        }
        $out = _igs_fetch($videoId);
        if (is_array($out) && (!empty($out['formats']) || !empty($out['videoOnly']) || !empty($out['hlsUrl']))) {
            if (!empty($out['probeOk']) && empty($out['partial'])) {
                _igs_cache_write($videoId, $out);
            } else {
                $dead = _igs_cache_file($videoId);
                if (is_file($dead)) {
                    @unlink($dead);
                }
                error_log('[streams] skip cache for partial/probe-failed pack v=' . $videoId);
            }
        }
    } finally {
        if ($lock !== false) {
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($lockFile);
        }
    }

    return $out ?? null;
}

function _igs_resolve_format_url(array $format): ?string
{
    if (!empty($format['url']) && is_string($format['url']) && preg_match('#^https?://#i', $format['url'])) {
        return $format['url'];
    }

    $cipher = '';
    if (!empty($format['signatureCipher']) && is_string($format['signatureCipher'])) {
        $cipher = $format['signatureCipher'];
    } elseif (!empty($format['cipher']) && is_string($format['cipher'])) {
        $cipher = $format['cipher'];
    }

    if ($cipher === '') {
        return null;
    }

    parse_str($cipher, $parts);
    $url = (string)($parts['url'] ?? '');
    if ($url === '' || !preg_match('#^https?://#i', $url)) {
        return null;
    }

    $sig = (string)($parts['s'] ?? '');
    if ($sig !== '') {
        return null;
    }

    return $url;
}

function _igs_probe_url(string $url, string $userAgent, bool $bypassProxy = false, array $extraHeaders = []): array
{
    if (!function_exists('curl_init') || $url === '') {
        return [false, 0, 'cURL unavailable or empty URL'];
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return [false, 0, 'curl_init failed'];
    }

    $hdrs = ['Accept: */*', 'Accept-Encoding: identity'];
    foreach ($extraHeaders as $h) {
        if (!is_string($h) || $h === '') {
            continue;
        }
        if (preg_match('/^(Range|Content-Length|Accept-Encoding)\s*:/i', $h)) {
            continue;
        }
        if (preg_match('/^User-Agent\s*:/i', $h)) {
            continue;
        }
        $hdrs[] = $h;
    }

    $received = 0;
    $responseStatus = 0;
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_RANGE          => '0-0',
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_NOSIGNAL       => true,
        CURLOPT_USERAGENT      => $userAgent !== '' ? $userAgent : 'Mozilla/5.0',
        CURLOPT_HTTPHEADER     => $hdrs,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseStatus, &$received): int {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#i', trim($line), $match)) {
                $responseStatus = (int)$match[1];
                $received = 0;
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION  => static function ($handle, string $data) use (&$received, &$responseStatus): int {
            if ($responseStatus >= 300 && $responseStatus < 400) {
                return strlen($data);
            }
            $take = min(strlen($data), max(0, 1 - $received));
            $received += $take;
            return $take;
        },
    ]);

    _itube_ssl_opts($ch);
    if (!$bypassProxy) {
        _itube_proxy_opts($ch);
    } else {
        curl_setopt($ch, CURLOPT_PROXY, '');
        curl_setopt($ch, CURLOPT_NOPROXY, '*');
    }

    $result = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    unset($ch);

    $deliberateStop = $errno === 23 && $received === 1;
    if ((!$result && !$deliberateStop) || ($errno !== 0 && !$deliberateStop)
        || !in_array($code, [200, 206], true) || $received !== 1) {
        $reason = 'http=' . $code . ' curl=' . $errno . ' received=' . $received;
        if ($error !== '') {
            $reason .= ' ' . $error;
        }
        return [false, $code, $reason];
    }

    return [true, $code, ''];
}

function _igs_probe_soft(string $url, string $userAgent, array $extraHeaders = []): bool
{
    [$ok, $status, $reason] = _igs_probe_url($url, $userAgent, false, $extraHeaders);
    if ($ok) {
        return true;
    }

    $proxyActive = defined('PROXY_HOST') && PROXY_HOST !== '' && PROXY_PORT > 0;
    $looksLocalProxy = $proxyActive && (
        PROXY_HOST === '127.0.0.1'
        || PROXY_HOST === 'localhost'
        || PROXY_HOST === '::1'
        || str_starts_with((string)PROXY_HOST, '192.168.')
    );

    $tlsOrProxyFail = $status === 0
        || str_contains(strtolower($reason), 'ssl')
        || str_contains(strtolower($reason), 'certificate')
        || str_contains(strtolower($reason), 'proxy');

    if ($looksLocalProxy && $tlsOrProxyFail && !in_array($status, [403, 404, 410], true)) {
        [$ok2, $status2, $reason2] = _igs_probe_url($url, $userAgent, true, $extraHeaders);
        if ($ok2) {
            return true;
        }
        error_log('[streams] soft probe bypass-proxy also failed http=' . $status2 . ' ' . $reason2);
    }

    return false;
}

function _igs_probe_ok(array $st): bool
{
    $userAgent = (string)($st['ua'] ?? 'Mozilla/5.0');
    $headers = [];
    if (!empty($st['headers']) && is_array($st['headers'])) {
        foreach ($st['headers'] as $h) {
            if (is_string($h) && $h !== '' && !preg_match('/^(Range|Content-Length)\s*:/i', $h)) {
                $headers[] = $h;
            }
        }
    }

    foreach (($st['formats'] ?? []) as $format) {
        if (!is_array($format) || empty($format['url'])) {
            continue;
        }
        if (_igs_probe_soft((string)$format['url'], $userAgent, $headers)) {
            return true;
        }
        error_log('[streams] muxed probe failed itag=' . (int)($format['itag'] ?? 0));
    }

    $videoCandidates = [];
    foreach (($st['videoOnly'] ?? []) as $format) {
        if (is_array($format) && !empty($format['url'])) {
            $videoCandidates[] = $format;
        }
    }

    $audio = is_array($st['audioOnly'] ?? null) ? $st['audioOnly'] : null;
    if ($videoCandidates !== [] && $audio !== null && !empty($audio['url'])) {
        $videoOk = false;
        foreach ($videoCandidates as $format) {
            if (_igs_probe_soft((string)$format['url'], $userAgent, $headers)) {
                $videoOk = true;
                break;
            }
            error_log('[streams] video-only probe failed itag=' . (int)($format['itag'] ?? 0));
        }
        if ($videoOk && _igs_probe_soft((string)$audio['url'], $userAgent, $headers)) {
            return true;
        }
        if ($videoOk) {
            error_log('[streams] audio-only probe failed itag=' . (int)($audio['itag'] ?? 0));
        }
        return false;
    }

    if (!empty($st['hlsUrl']) && is_string($st['hlsUrl'])) {
        if (_igs_probe_soft((string)$st['hlsUrl'], $userAgent, $headers)) {
            return true;
        }
        error_log('[streams] HLS probe failed');
        return false;
    }

    return false;
}

function _igs_parse_player_streams(array $data, string $ua, array $clientHeaders = []): ?array
{
    $details = is_array($data['videoDetails'] ?? null) ? $data['videoDetails'] : [];
    $streaming = is_array($data['streamingData'] ?? null) ? $data['streamingData'] : [];

    if (!empty($details['isLive']) && !empty($streaming['hlsManifestUrl'])) {
        return [
            'title'              => $details['title'] ?? '',
            'author'             => $details['author'] ?? '',
            'lengthSeconds'      => 0,
            'keywords'           => $details['keywords'] ?? [],
            'ua'                 => $ua,
            'isLive'             => true,
            'hlsUrl'             => (string)$streaming['hlsManifestUrl'],
            'formats'            => [],
            'videoOnly'          => [],
            'audioOnly'          => null,
            'adaptiveFullAccess' => false,
            'headers'            => $clientHeaders,
            'probeOk'            => false,
        ];
    }

    $formats = [];
    foreach ($streaming['formats'] ?? [] as $format) {
        if (!is_array($format) || empty($format['itag'])) {
            continue;
        }
        $url = _igs_resolve_format_url($format);
        if ($url === null) {
            continue;
        }
        $height = (int)($format['height'] ?? 0);
        if ($height <= 0 && !empty($format['qualityLabel'])) {
            $height = (int)preg_replace('/\D/', '', (string)$format['qualityLabel']);
        }
        $formats[(int)$format['itag']] = [
            'itag'          => (int)$format['itag'],
            'url'           => $url,
            'mimeType'      => (string)($format['mimeType'] ?? 'video/mp4'),
            'width'         => (int)($format['width'] ?? 0),
            'height'        => $height,
            'contentLength' => (int)($format['contentLength'] ?? 0),
            'qualityLabel'  => (string)($format['qualityLabel'] ?? ($height > 0 ? $height . 'p' : '')),
        ];
    }

    $videoOnly = [];
    $audioOnly = null;
    $heightByItag = [
        133 => 240, 134 => 360, 135 => 480, 136 => 720, 137 => 1080,
        160 => 144, 242 => 240, 243 => 360, 244 => 480, 247 => 720, 248 => 1080,
        278 => 144, 298 => 720, 299 => 1080, 302 => 720, 303 => 1080,
    ];

    foreach ($streaming['adaptiveFormats'] ?? [] as $format) {
        if (!is_array($format) || empty($format['itag']) || empty($format['mimeType'])) {
            continue;
        }
        $url = _igs_resolve_format_url($format);
        if ($url === null) {
            continue;
        }

        $mime = (string)$format['mimeType'];
        $itag = (int)$format['itag'];

        if (str_starts_with($mime, 'video/') && (str_contains($mime, 'avc1') || str_contains($mime, 'av01') || str_contains($mime, 'vp9') || str_contains($mime, 'vp09'))) {
            $height = (int)($format['height'] ?? 0);
            if ($height <= 0) {
                $height = $heightByItag[$itag] ?? 0;
            }
            if ($height <= 0) {
                continue;
            }
            $isAvc = str_contains($mime, 'avc1');
            $fps = (int)($format['fps'] ?? 30);
            $candidate = [
                'itag'          => $itag,
                'url'           => $url,
                'mimeType'      => $mime,
                'height'        => $height,
                'width'         => (int)($format['width'] ?? 0),
                'fps'           => $fps,
                'qualityLabel'  => (string)($format['qualityLabel'] ?? ($height . 'p' . ($fps >= 50 ? $fps : ''))),
                'contentLength' => (int)($format['contentLength'] ?? 0),
                'bitrate'       => (int)($format['bitrate'] ?? 0),
                'avc'           => $isAvc,
            ];
            $current = $videoOnly[$height] ?? null;
            if ($current === null) {
                $videoOnly[$height] = $candidate;
            } elseif ($isAvc && empty($current['avc'])) {
                $videoOnly[$height] = $candidate;
            } elseif ($isAvc === !empty($current['avc'])) {
                if ($candidate['fps'] > $current['fps']
                    || ($candidate['fps'] === $current['fps'] && $candidate['bitrate'] > $current['bitrate'])) {
                    $videoOnly[$height] = $candidate;
                }
            }
            continue;
        }

        if (str_starts_with($mime, 'audio/') && (str_contains($mime, 'mp4a') || str_contains($mime, 'opus') || str_contains($mime, 'mp4'))) {
            if ((int)($format['audioChannels'] ?? $format['audio_channels'] ?? 2) > 2) {
                continue;
            }
            $bitrate = (int)($format['bitrate'] ?? 0);
            $isMp4a = str_contains($mime, 'mp4a');
            $candidate = [
                'itag'          => $itag,
                'url'           => $url,
                'mimeType'      => $mime,
                'bitrate'       => $bitrate,
                'contentLength' => (int)($format['contentLength'] ?? 0),
                'lc'            => $isMp4a && str_contains($mime, 'mp4a.40.2'),
            ];
            if ($audioOnly === null) {
                $audioOnly = $candidate;
            } elseif ($isMp4a && !str_contains((string)($audioOnly['mimeType'] ?? ''), 'mp4a')) {
                $audioOnly = $candidate;
            } elseif ($isMp4a === str_contains((string)($audioOnly['mimeType'] ?? ''), 'mp4a')
                && $bitrate > (int)$audioOnly['bitrate']) {
                $audioOnly = $candidate;
            }
        }
    }

    foreach ($videoOnly as $h => $v) {
        unset($videoOnly[$h]['avc']);
    }

    if ($formats === [] && $videoOnly === [] && empty($streaming['hlsManifestUrl'])) {
        return null;
    }

    if ($formats === [] && ($videoOnly === [] || $audioOnly === null) && empty($streaming['hlsManifestUrl'])) {
        return null;
    }

    krsort($videoOnly);

    $out = [
        'title'              => $details['title'] ?? '',
        'author'             => $details['author'] ?? '',
        'lengthSeconds'      => (int)($details['lengthSeconds'] ?? 0),
        'keywords'           => $details['keywords'] ?? [],
        'ua'                 => $ua,
        'formats'            => $formats,
        'videoOnly'          => $videoOnly,
        'audioOnly'          => $audioOnly,
        'adaptiveFullAccess' => $audioOnly !== null && $videoOnly !== [],
        'headers'            => $clientHeaders,
        'probeOk'            => false,
    ];

    if (!empty($streaming['hlsManifestUrl'])) {
        $out['hlsUrl'] = (string)$streaming['hlsManifestUrl'];
    }

    return $out;
}

function _igs_fetch(string $videoId): ?array
{
    $clients = [
        [
            'client'  => [
                'clientName'    => 'TVHTML5',
                'clientVersion' => '7.20250312.15.00',
                'platform'      => 'TV',
            ],
            'ua'      => 'Mozilla/5.0 (ChromiumStylePlatform) Cobalt/Version',
            'headers' => [
                'X-YouTube-Client-Name: 7',
                'X-YouTube-Client-Version: 7.20250312.15.00',
            ],
        ],
        [
            'client'  => [
                'clientName'    => 'TVHTML5_SIMPLY_EMBEDDED_PLAYER',
                'clientVersion' => '2.0',
                'platform'      => 'TV',
            ],
            'ua'      => 'Mozilla/5.0 (ChromiumStylePlatform) Cobalt/Version',
            'headers' => [
                'X-YouTube-Client-Name: 85',
                'X-YouTube-Client-Version: 2.0',
            ],
        ],
        [
            'client'  => [
                'clientName'    => 'MWEB',
                'clientVersion' => '2.20250311.01.00',
                'platform'      => 'MOBILE',
            ],
            'ua'      => 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Mobile Safari/537.36',
            'headers' => [
                'X-YouTube-Client-Name: 2',
                'X-YouTube-Client-Version: 2.20250311.01.00',
            ],
        ],
        [
            'client'  => [
                'clientName'    => 'WEB',
                'clientVersion' => defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00',
                'platform'      => 'DESKTOP',
            ],
            'ua'      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
            'headers' => [
                'X-YouTube-Client-Name: 1',
                'X-YouTube-Client-Version: ' . (defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00'),
            ],
        ],
        [
            'client'  => [
                'clientName'    => 'IOS',
                'clientVersion' => '20.10.4',
                'deviceMake'    => 'Apple',
                'deviceModel'   => 'iPhone16,2',
                'osName'        => 'iPhone',
                'osVersion'     => '18.3.2.22D82',
            ],
            'ua'      => 'com.google.ios.youtube/20.10.4 (iPhone16,2; U; CPU iOS 18_3_2 like Mac OS X;)',
            'headers' => [
                'X-YouTube-Client-Name: 5',
                'X-YouTube-Client-Version: 20.10.4',
            ],
        ],
    ];

    $lastPartial = null;

    foreach ($clients as $clientConfig) {
        $clientName = (string)($clientConfig['client']['clientName'] ?? 'unknown');
        $data = innertube_post_as('player', [
            'videoId'        => $videoId,
            'racyCheckOk'    => true,
            'contentCheckOk' => true,
        ], $clientConfig['client'], array_merge(
            ['User-Agent: ' . $clientConfig['ua']],
            $clientConfig['headers']
        ));

        if ($data === null) {
            error_log('[streams] client=' . $clientName . ' player request failed v=' . $videoId);
            continue;
        }

        $playability = is_array($data['playabilityStatus'] ?? null)
            ? $data['playabilityStatus']
            : [];
        $status = (string)($playability['status'] ?? 'UNKNOWN');
        if ($status !== 'OK') {
            $reason = (string)($playability['reason'] ?? '');
            foreach ([
                $playability['errorScreen']['playerErrorMessageRenderer']['reason'] ?? null,
                $playability['errorScreen']['playerErrorMessageRenderer']['subreason'] ?? null,
            ] as $reasonNode) {
                if ($reason !== '' || $reasonNode === null) {
                    continue;
                }
                if (is_array($reasonNode)) {
                    $reason = (string)($reasonNode['simpleText'] ?? '');
                    if ($reason === '' && is_array($reasonNode['runs'] ?? null)) {
                        foreach ($reasonNode['runs'] as $reasonRun) {
                            $reason .= (string)($reasonRun['text'] ?? '');
                        }
                    }
                } elseif (is_scalar($reasonNode)) {
                    $reason = (string)$reasonNode;
                }
            }

            error_log(
                '[streams] client=' . $clientName
                . ' playabilityStatus=' . $status
                . ($reason !== '' ? ' reason=' . $reason : '')
                . ' v=' . $videoId
            );
            continue;
        }

        $isBrowserLike = in_array($clientName, ['WEB', 'MWEB', 'TVHTML5', 'TVHTML5_SIMPLY_EMBEDDED_PLAYER'], true);
        $clientHeaders = array_values(array_filter(array_merge(
            ['User-Agent: ' . $clientConfig['ua']],
            $clientConfig['headers'] ?? [],
            $isBrowserLike ? [
                'Origin: https://www.youtube.com',
                'Referer: https://www.youtube.com/',
            ] : []
        ), static fn($h) => is_string($h) && $h !== ''));

        $streamHeaders = array_values(array_filter(array_merge(
            [
                'User-Agent: ' . $clientConfig['ua'],
                'Accept: */*',
                'Accept-Encoding: identity',
            ],
            $isBrowserLike ? [
                'Origin: https://www.youtube.com',
                'Referer: https://www.youtube.com/',
            ] : []
        ), static fn($h) => is_string($h) && $h !== ''));

        $parsed = _igs_parse_player_streams($data, $clientConfig['ua'], $streamHeaders);
        if ($parsed === null) {
            $adaptiveCount = count($data['streamingData']['adaptiveFormats'] ?? []);
            $muxedCount = count($data['streamingData']['formats'] ?? []);
            error_log(
                '[streams] client=' . $clientName
                . ' playabilityStatus=OK but no usable direct streams'
                . ' formats=' . $muxedCount
                . ' adaptive=' . $adaptiveCount
                . ' v=' . $videoId
            );
            continue;
        }

        $parsed['clientName'] = $clientName;
        $parsed['headers'] = $streamHeaders;
        $parsed['innertubeHeaders'] = $clientHeaders;

        if (_igs_probe_ok($parsed)) {
            $parsed['probeOk'] = true;
            return $parsed;
        }

        $score = count($parsed['formats'] ?? [])
            + count($parsed['videoOnly'] ?? [])
            + (!empty($parsed['audioOnly']) ? 2 : 0)
            + (!empty($parsed['hlsUrl']) ? 1 : 0);
        if ($lastPartial === null || $score > ($lastPartial['_score'] ?? 0)) {
            $parsed['_score'] = $score;
            $parsed['probeOk'] = false;
            $lastPartial = $parsed;
        }

        error_log('[streams] client=' . $clientName . ' streams present but probe failed v=' . $videoId);
    }

    if ($lastPartial !== null) {
        unset($lastPartial['_score']);
        $lastPartial['probeOk'] = false;
        $lastPartial['partial'] = true;
        error_log('[streams] returning best partial (probeOk=false, short-cache) v=' . $videoId);
        return $lastPartial;
    }

    error_log('[streams] no working client/fallback for video v=' . $videoId);
    return null;
}

function apiGet(string $url): ?array
{
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL,            $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT,        15);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
    ]);
    _itube_ssl_opts($ch);
    _itube_proxy_opts($ch);
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($code !== 200 || $res === false) {
        return null;
    }
    $decoded = json_decode($res, true);
    return is_array($decoded) ? $decoded : null;
}

function SecondsFormater(int $s): string
{
    $d = (int)floor($s / 86400);
    $s -= $d * 86400;
    $h = (int)floor($s / 3600);
    $s -= $h * 3600;
    $m = (int)floor($s / 60);
    $s -= $m * 60;
    if ($d > 0) {
        return sprintf('%d:%02d:%02d:%02d', $d, $h, $m, $s);
    }
    if ($h > 0) {
        return sprintf('%d:%02d:%02d', $h, $m, $s);
    }
    return sprintf('%d:%02d', $m, $s);
}

function iso8601ToSeconds(string $iso): int
{
    preg_match('/PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?/', $iso, $m);
    return ((int)($m[1] ?? 0)) * 3600
         + ((int)($m[2] ?? 0)) * 60
         + ((int)($m[3] ?? 0));
}

function runs_to_text(array $runs): string
{
    $out = '';
    foreach ($runs as $r) {
        $out .= $r['text'] ?? '';
    }
    return $out;
}

function best_thumb(array $thumbs, int $minWidth = 0): string
{
    if (empty($thumbs)) {
        return '';
    }
    usort($thumbs, fn($a, $b) => (int)($b['width'] ?? 0) - (int)($a['width'] ?? 0));
    foreach ($thumbs as $t) {
        if ((int)($t['width'] ?? 0) >= $minWidth && !empty($t['url'])) {
            return $t['url'];
        }
    }
    return $thumbs[0]['url'] ?? '';
}

if (!function_exists('default_avatar')) {
    function default_avatar(?string $url): string
    {
        $url = trim((string)$url);
        if ($url === '') {
            return '/dynamic/pfp/default.png';
        }

        if (strpos($url, '/dynamic/pfp/') === 0) {
            return $url;
        }
        if (strpos($url, '/dynamic/pfp/pfp.php') !== false) {
            return $url;
        }

        $lower = strtolower($url);
        if (
            strpos($lower, '/defaults/') !== false
            || strpos($lower, 'default_avatar') !== false
            || strpos($lower, 'silhouette') !== false
            || preg_match('#yt3\.ggpht\.com/.*=s\d+-c-k-c0x00ffffff-no-rj#', $lower)
        ) {
            if (strpos($lower, '/defaults/') !== false || strpos($lower, 'default_avatar') !== false) {
                return '/dynamic/pfp/default.png';
            }
        }

        if (preg_match('#^https?://#i', $url)) {
            return '/dynamic/pfp/pfp.php?u=' . rawurlencode($url);
        }

        if (strpos($url, '//') === 0) {
            return '/dynamic/pfp/pfp.php?u=' . rawurlencode('https:' . $url);
        }

        return $url;
    }
}

function parse_short_count(string $raw): string
{
    if (preg_match('/([\d][\d\s,\.]*[\d]|\d)/', $raw, $m)) {
        return trim($m[1]);
    }
    return $raw;
}

function _sm_find_renderer(array $data, string $key, int $depth = 0): ?array
{
    if ($depth > 30) {
        return null;
    }
    foreach ($data as $k => $v) {
        if ($k === $key && is_array($v)) {
            return $v;
        }
        if (is_array($v)) {
            $r = _sm_find_renderer($v, $key, $depth + 1);
            if ($r !== null) {
                return $r;
            }
        }
    }
    return null;
}

function yt_parse_comment_count(string $text): int
{
    $text = trim($text);
    if ($text === '' || !preg_match('/^([\d.,\s]+)\s*([KMB]?)$/i', $text, $m)) {
        return 0;
    }
    $num = trim($m[1]);
    $suffix = strtoupper($m[2]);
    // Localized abbreviated counts can use a comma as decimal mark ("2,4M").
    if ($suffix !== '' && str_contains($num, ',')) {
        // Localized decimal comma with abbreviation ("2,4M").
        $num = str_replace([' ', '.'], '', $num);
        $num = str_replace(',', '.', $num);
    } elseif ($suffix === '' && preg_match('/^\d{1,3}(\.\d{3})+$/', $num)) {
        // Dot as thousands separator ("1.234").
        $num = str_replace('.', '', $num);
    } else {
        $num = str_replace([',', ' '], '', $num);
    }
    if (!is_numeric($num)) {
        return 0;
    }
    $mult = ['' => 1, 'K' => 1000, 'M' => 1000000, 'B' => 1000000000][$suffix] ?? 1;
    return (int) round((float)$num * $mult);
}

function yt_format_comment_count(int $count): string
{
    return number_format(max(0, $count));
}

function yt_comments_token(array $nextRaw): ?string
{
    $find = function (array $data, int $depth = 0) use (&$find): ?string {
        if ($depth > 30) {
            return null;
        }
        foreach ($data as $k => $v) {
            if (!is_array($v)) {
                continue;
            }
            if ($k === 'itemSectionRenderer' && str_contains($v['sectionIdentifier'] ?? '', 'comment')) {
                foreach ($v['contents'] ?? [] as $c) {
                    $t = $c['continuationItemRenderer']['continuationEndpoint']['continuationCommand']['token'] ?? null;
                    if (is_string($t) && $t !== '') {
                        return $t;
                    }
                }
            }
            $r = $find($v, $depth + 1);
            if ($r !== null) {
                return $r;
            }
        }
        return null;
    };
    return $find($nextRaw);
}

function yt_fetch_comments(string $videoId, ?string $token = null): array
{
    if ($token === null) {
        $next = innertube_post('next', ['videoId' => $videoId]);
        if ($next === null) {
            return ['comments' => [], 'nextToken' => null, 'count' => null];
        }
        $token = yt_comments_token($next);
        if ($token === null) {
            return ['comments' => [], 'nextToken' => null, 'count' => null];
        }
    }

    $page = innertube_post('next', ['continuation' => $token]);
    if ($page === null) {
        return ['comments' => [], 'nextToken' => null, 'count' => null];
    }

    $count = null;
    $chr = _sm_find_renderer($page, 'commentsHeaderRenderer');
    if ($chr !== null) {
        $cText = runs_to_text($chr['countText']['runs'] ?? []);
        if ($cText === '') {
            $cText = $chr['countText']['simpleText'] ?? '';
        }
        if (preg_match('/(\d[\d,\.\s]*[KMB]?)/i', $cText, $m)) {
            $count = trim($m[1]);
        }
    }

    $payloadById = [];
    foreach ($page['frameworkUpdates']['entityBatchUpdate']['mutations'] ?? [] as $mut) {
        $pl = $mut['payload']['commentEntityPayload'] ?? null;
        if ($pl === null) {
            continue;
        }
        $cid = $pl['properties']['commentId'] ?? '';
        if ($cid !== '') {
            $payloadById[$cid] = $pl;
        }
    }

    $orderedIds = [];
    $walk = function (array $data, int $depth = 0) use (&$walk, &$orderedIds) {
        if ($depth > 30 || count($orderedIds) >= 40) {
            return;
        }
        foreach ($data as $k => $v) {
            if (!is_array($v)) {
                continue;
            }
            if ($k === 'commentViewModel' && !empty($v['commentId'])) {
                $orderedIds[$v['commentId']] = true;
            } else {
                $walk($v, $depth + 1);
            }
        }
    };
    $walk($page);
    $ids = array_keys($orderedIds);
    if (empty($ids)) {
        $ids = array_keys($payloadById);
    }

    $comments = [];
    foreach ($ids as $cid) {
        $pl = $payloadById[$cid] ?? null;
        if ($pl === null) {
            continue;
        }
        if ((int)($pl['properties']['replyLevel'] ?? 0) > 0) {
            continue;
        }
        $authorId = $pl['author']['channelId'] ?? '';
        $comments[] = [
            'id'        => $cid,
            'author'    => $pl['author']['displayName'] ?? '',
            'authorId'  => $authorId,
            'authorUrl' => $authorId ? '/channel/' . $authorId : '',
            'avatar'    => $pl['author']['avatarThumbnailUrl'] ?? '',
            'text'      => $pl['properties']['content']['content'] ?? '',
            'likes'     => $pl['toolbar']['likeCountNotliked'] ?? '0',
            'date'      => $pl['properties']['publishedTime'] ?? '',
        ];
    }

    $nextToken = null;
    $findNext = function (array $data, int $depth = 0) use (&$findNext, &$nextToken) {
        if ($nextToken !== null || $depth > 30) {
            return;
        }
        foreach ($data as $k => $v) {
            if (!is_array($v)) {
                continue;
            }
            if ($k === 'continuationItemRenderer') {
                $t = $v['continuationEndpoint']['continuationCommand']['token']
                    ?? ($v['button']['buttonRenderer']['command']['continuationCommand']['token'] ?? null);
                if (is_string($t) && $t !== '') {
                    $nextToken = $t;
                    return;
                }
            }
            $findNext($v, $depth + 1);
        }
    };
    $findNext($page);

    return ['comments' => $comments, 'nextToken' => $nextToken, 'count' => $count];
}

function yt_likes_from_next(array $next): ?int
{
    $lbvm = _sm_find_renderer($next, 'likeButtonViewModel');
    $label = '';
    if ($lbvm !== null) {
        $ent = $lbvm['likeCountEntity'] ?? [];
        $label = (string)($ent['expandedLikeCountIfIndifferent']['content']
            ?? $ent['likeCountIfIndifferent']['content']
            ?? '');
        if ($label === '') {
            $label = (string)($ent['likeCountIfLiked']['content'] ?? '');
        }
    }
    if ($label === '') {
        $tb = _sm_find_renderer($next, 'toggleButtonRenderer');
        if ($tb !== null) {
            $label = $tb['defaultText']['simpleText']
                ?? ($tb['defaultText']['accessibility']['accessibilityData']['label'] ?? '');
        }
    }
    if ($label === '' || !preg_match('/\d/', $label)) {
        return null;
    }
    $n = expand_count($label);
    return ($n !== '' && ctype_digit($n)) ? (int)$n : null;
}

function yt_video_ratings(string $videoId, ?int $likesHint = null): array
{
    $cacheFile = CACHE_DIR . '/rating_' . preg_replace('/[^A-Za-z0-9_-]/', '', $videoId) . '.json';

    $likes    = null;
    $dislikes = null;
    $views    = null;

    $ryd = apiGet('https://returnyoutubedislikeapi.com/votes?videoId=' . urlencode($videoId));
    if ($ryd !== null) {
        if (isset($ryd['likes'])) {
            $likes = (int)$ryd['likes'];
        }
        if (isset($ryd['dislikes'])) {
            $dislikes = (int)$ryd['dislikes'];
        }
        if (isset($ryd['viewCount'])) {
            $views = (int)$ryd['viewCount'];
        }
    }

    if ($likes === null && $likesHint !== null) {
        $likes = $likesHint;
    }

    if (($likes === null || $dislikes === null) && is_file($cacheFile)) {
        $c = json_decode((string)file_get_contents($cacheFile), true);
        if (is_array($c)) {
            if ($likes === null && isset($c['likes'])) {
                $likes = (int)$c['likes'];
            }
            if ($dislikes === null && isset($c['dislikes'])) {
                $dislikes = (int)$c['dislikes'];
            }
        }
    }

    if ($ryd !== null && isset($ryd['likes'], $ryd['dislikes'])) {
        @file_put_contents($cacheFile, json_encode([
            'likes'    => (int)$ryd['likes'],
            'dislikes' => (int)$ryd['dislikes'],
            'ts'       => time(),
        ]));
    }

    return ['likes' => $likes, 'dislikes' => $dislikes, 'viewCount' => $views];
}

function yt_video_metadata(string $videoId, bool $useCache = true): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
        return null;
    }

    $cacheFile = CACHE_DIR . '/meta_' . $videoId . '.json';
    if ($useCache && is_file($cacheFile) && (time() - filemtime($cacheFile)) < (defined('CACHE_TTL_METADATA') ? CACHE_TTL_METADATA : 21600)) {
        $c = json_decode((string)file_get_contents($cacheFile), true);
        if (is_array($c) && isset($c['status'])) {
            return $c;
        }
    }

    $player = innertube_post('player', [
        'videoId'        => $videoId,
        'racyCheckOk'    => true,
        'contentCheckOk' => true,
    ]);
    if ($player === null) {
        return null;
    }

    $ps     = $player['playabilityStatus'] ?? [];
    $status = $ps['status'] ?? 'ERROR';
    $vd     = $player['videoDetails'] ?? [];
    $mf     = $player['microformat']['playerMicroformatRenderer'] ?? [];

    if (empty($vd['videoId']) && $status !== 'OK') {
        $reason = $ps['reason']
            ?? ($ps['errorScreen']['playerErrorMessageRenderer']['reason']['simpleText'] ?? '');
        return [
            'videoId' => $videoId,
            'status'  => $status,
            'reason'  => $reason !== '' ? $reason : 'This video is unavailable.',
        ];
    }

    $authorAvatar   = '';
    $subscriberText = '';
    $likesHint      = null;
    $next = innertube_post('next', ['videoId' => $videoId]);
    if ($next !== null) {
        $vor = _sm_find_renderer($next, 'videoOwnerRenderer');
        if ($vor !== null) {
            $authorAvatar = best_thumb($vor['thumbnail']['thumbnails'] ?? []);
            $scStr = $vor['subscriberCountText']['simpleText']
                ?? runs_to_text($vor['subscriberCountText']['runs'] ?? []);
            if (preg_match('/^([\d][\d.,]*\s*[KMB]?)/u', trim($scStr), $m)) {
                $subscriberText = trim($m[1]);
            }
        }
        $likesHint = yt_likes_from_next($next);
    }

    $rawViews = (int)($vd['viewCount'] ?? 0);
    $ratings  = yt_video_ratings($videoId, $likesHint);
    if ($rawViews === 0 && !empty($ratings['viewCount'])) {
        $rawViews = (int)$ratings['viewCount'];
    }

    $out = [
        'videoId'         => $videoId,
        'status'          => 'OK',
        'reason'          => '',
        'title'           => $vd['title']            ?? '',
        'description'     => $vd['shortDescription'] ?? '',
        'lengthSeconds'   => (int)($vd['lengthSeconds'] ?? 0),
        'author'          => $vd['author']    ?? '',
        'authorId'        => $vd['channelId'] ?? '',
        'authorAvatar'    => default_avatar($authorAvatar),
        'subscriberCount' => $subscriberText,
        'viewCount'       => $rawViews,
        'likes'           => $ratings['likes'],
        'dislikes'        => $ratings['dislikes'],
        'keywords'        => $vd['keywords'] ?? [],
        'thumbnail'       => best_thumb($vd['thumbnail']['thumbnails'] ?? [])
                             ?: "https://i.ytimg.com/vi/{$videoId}/hqdefault.jpg",
        'publishDate'     => $mf['publishDate'] ?? ($mf['uploadDate'] ?? ''),
        'category'        => $mf['category'] ?? '',
    ];

    if ($useCache) {
        @file_put_contents($cacheFile, json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
    return $out;
}

if (!function_exists('expand_count')) {
    function expand_count($raw): string
    {
        if ($raw === null) {
            return '';
        }

        if (is_numeric($raw)) {
            $count = (int)$raw;
        } else {
            $raw = trim(str_replace(["\xc2\xa0", "\u{00a0}"], ' ', (string)$raw));
            if ($raw === '' || stripos($raw, 'no view') !== false) {
                return '';
            }
            if (preg_match('/([\d.,]+)\s*([KMB])/iu', $raw, $m)) {
                $mult  = ['K' => 1000, 'M' => 1000000, 'B' => 1000000000][strtoupper($m[2])];
                $count = (int)round((float)str_replace(',', '', $m[1]) * $mult);
            } else {
                $digits = preg_replace('/[^\d]/', '', $raw);
                if ($digits === '' || $digits === null) {
                    return '';
                }
                $count = (int)$digits;
            }
        }

        if ($count <= 0) {
            return '';
        }
        return (string)$count;
    }
}

if (!function_exists('format_view_count')) {
    function format_view_count($raw): string
    {
        $n = expand_count($raw);
        if ($n === '' || $n === '0') {
            return '';
        }
        $count = (int)$n;
        if ($count === 1) {
            return '1 view';
        }
        return number_format($count, 0, '.', ',') . ' views';
    }
}

if (!function_exists('yt_batch_exact_views')) {
    function yt_batch_exact_views(array $videoIds, int $limit = 20): array
    {
        $ids = [];
        foreach ($videoIds as $id) {
            $id = (string)$id;
            if (preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                $ids[$id] = true;
            }
            if (count($ids) >= $limit) {
                break;
            }
        }
        $ids = array_keys($ids);
        if ($ids === []) {
            return [];
        }

        $out  = [];
        $need = [];
        $ttl  = defined('CACHE_TTL_METADATA') ? CACHE_TTL_METADATA : (6 * 3600);

        foreach ($ids as $id) {
            $vf = CACHE_DIR . '/vviews_' . $id . '.json';
            if (is_file($vf) && (time() - filemtime($vf)) < $ttl) {
                $c = json_decode((string)file_get_contents($vf), true);
                if (is_array($c) && !empty($c['views'])) {
                    $out[$id] = (int)$c['views'];
                    continue;
                }
            }
            $mf = CACHE_DIR . '/meta_' . $id . '.json';
            if (is_file($mf) && (time() - filemtime($mf)) < $ttl) {
                $c = json_decode((string)file_get_contents($mf), true);
                if (is_array($c) && !empty($c['viewCount'])) {
                    $out[$id] = (int)$c['viewCount'];
                    @file_put_contents($vf, json_encode(['views' => $out[$id], 'ts' => time()]));
                    continue;
                }
            }
            $need[] = $id;
        }

        if ($need === []) {
            return $out;
        }

        $url     = INNERTUBE_BASE_URL . 'player?key=' . INNERTUBE_API_KEY . '&prettyPrint=false';
        $mh      = curl_multi_init();
        $handles = [];

        foreach ($need as $id) {
            $payload = json_encode([
                'context'        => innertube_context('en', 'US'),
                'videoId'        => $id,
                'racyCheckOk'    => true,
                'contentCheckOk' => true,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Content-Length: ' . strlen($payload),
                    'Origin: '  . INNERTUBE_ORIGIN,
                    'Referer: ' . INNERTUBE_ORIGIN . '/',
                    'X-YouTube-Client-Name: 1',
                    'X-YouTube-Client-Version: ' . INNERTUBE_CLIENT_VER,
                    'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
                    'Accept: application/json',
                ],
            ]);
            _itube_ssl_opts($ch);
            _itube_proxy_opts($ch);
            curl_multi_add_handle($mh, $ch);
            $handles[] = [$ch, $id];
        }

        $running = null;
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running && $st === CURLM_OK);

        foreach ($handles as [$ch, $id]) {
            $body = curl_multi_getcontent($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);
            if ($code !== 200 || !is_string($body) || $body === '') {
                continue;
            }
            $j = json_decode($body, true);
            if (!is_array($j)) {
                continue;
            }
            $v = (int)($j['videoDetails']['viewCount'] ?? 0);
            if ($v <= 0) {
                continue;
            }
            $out[$id] = $v;
            $vf = CACHE_DIR . '/vviews_' . $id . '.json';
            @file_put_contents($vf, json_encode(['views' => $v, 'ts' => time()]));
        }
        curl_multi_close($mh);

        return $out;
    }
}

if (!function_exists('yt_quality_map')) {
    function yt_quality_map(?array $streams): array
    {
        if ($streams === null) {
            return [];
        }

        $map = [];

        foreach ($streams['formats'] ?? [] as $itag => $f) {
            $h = (int)($f['height'] ?? 0);
            if ($h <= 0 || empty($f['url'])) {
                continue;
            }
            $map[(int)$itag] = [
                'itag'    => (int)$itag,
                'native'  => true,
                'height'  => $h,
                'width'   => (int)($f['width'] ?? 0),
                'mime'    => $f['mimeType'] ?? 'video/mp4',
                'quality' => $f['qualityLabel'] ?? ($h . 'p'),
                'url'     => (string)$f['url'],
            ];
        }

        $itagByHeight = [
            144  => 160,
            240  => 133,
            360  => 134,
            480  => 135,
            720  => 136,
            1080 => 137,
        ];

        foreach ($streams['videoOnly'] ?? [] as $h => $f) {
            if (!is_array($f) || empty($f['url'])) {
                continue;
            }
            $itag = $itagByHeight[(int)$h] ?? (int)($f['itag'] ?? 0);
            if ($itag <= 0) {
                continue;
            }
            if (isset($map[$itag])) {
                continue;
            }
            $map[$itag] = [
                'itag'    => $itag,
                'native'  => false,
                'height'  => (int)$h,
                'width'   => (int)($f['width'] ?? 0),
                'mime'    => 'video/mp4',
                'quality' => $f['qualityLabel'] ?? ($h . 'p'),
                'url'     => (string)$f['url'],
            ];
        }

        return $map;
    }
}

$__cookieAuth = '';
if (defined('OLDPIPE_STREAM_ONLY')) {
    return;
}
if (!empty($_SERVER['DOCUMENT_ROOT'])) {
    $__cookieAuth = $_SERVER['DOCUMENT_ROOT'] . '/includes/cookie_auth.inc.php';
}
if ($__cookieAuth === '' or !is_file($__cookieAuth)) {
    $__cookieAuth = __DIR__ . '/../includes/cookie_auth.inc.php';
}
if (!is_file($__cookieAuth)) {
    $__cookieAuth = __DIR__ . '/cookie_auth.inc.php';
}
if (is_file($__cookieAuth)) {
    require_once $__cookieAuth;
}

if (function_exists('yt_session_start') and function_exists('yt_authuser_owner') and yt_session_start()) {
    $__li = (string)($_COOKIE['LOGIN_INFO'] ?? '');
    $__owner = yt_authuser_owner();
    $__fp = ($__owner !== '' or $__li !== '') ? sha1($__owner . '|' . $__li) : '';
    if (($_SESSION['yt_cookie_owner'] ?? null) !== $__fp) {
        if (isset($_SESSION['yt_cookie_owner'])) {
            unset($_SESSION['user'], $_SESSION['account'], $_SESSION['yt_cookie_user'], $_SESSION['yt_cookie_jar'],
                  $_SESSION['yt_authuser'], $_SESSION['yt_authuser_for'], $_SESSION['yt_authuser_explicit']);
        }
        $_SESSION['yt_cookie_owner'] = $__fp;
    }
}

if (!empty($_GET['reauth'])) {
    unset($_SESSION['user'], $_SESSION['account'], $_SESSION['yt_cookie_user'], $_SESSION['yt_cookie_jar'], $_SESSION['yt_authuser'], $_SESSION['yt_authuser_for'], $_SESSION['yt_authuser_explicit']);
}

$__bootstrap = '';
if (!empty($_SERVER['DOCUMENT_ROOT'])) {
    $__bootstrap = $_SERVER['DOCUMENT_ROOT'] . '/includes/bootstrap.php';
}
if ($__bootstrap === '' or !is_file($__bootstrap)) {
    $__bootstrap = __DIR__ . '/../includes/bootstrap.php';
}
if (!is_file($__bootstrap)) {
    $__bootstrap = __DIR__ . '/bootstrap.php';
}
if (is_file($__bootstrap)) {
    require_once $__bootstrap;
}

if (!function_exists('yt_auth_jar')) {
    function yt_auth_jar(): array
    {
        if (!empty($_SESSION['yt_cookie_jar']) and is_array($_SESSION['yt_cookie_jar'])) {
            return $_SESSION['yt_cookie_jar'];
        }
        return array();
    }
}

if (!function_exists('yt_auth_post')) {
    function yt_auth_post(string $endpoint, array $payload): ?array
    {
        $jar = yt_auth_jar();
        if ($jar === array() or !function_exists('yt_innertube_cookie_post')) {
            return null;
        }
        return yt_innertube_cookie_post($endpoint, $payload, $jar);
    }
}

$ytLoggedIn    = false;
$ytUserName    = '';
$ytUserAvatar  = '/dynamic/pfp/default.png';
$ytUserChannel = '/';
$ytUser        = $GLOBALS['yt_user'] ?? null;
if (function_exists('yt_account_info')) {
    try {
        $__acct = yt_account_info();
        if (is_array($__acct) and (!is_array($ytUser) or (function_exists('yt_should_auth') and yt_should_auth()))) {
            $ytUser = $__acct;
        }
    } catch (Throwable $__e) {
        error_log('[servermain] yt_account_info failed: ' . $__e->getMessage());
    }
}

if (!empty($_GET['whoami']) and in_array($_SERVER['REMOTE_ADDR'] ?? '', array('127.0.0.1', '::1'), true)) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'cookies_present: ' . (function_exists('yt_should_auth') && yt_should_auth() ? 'yes' : 'no') . "\n";
    echo 'authuser: ' . (function_exists('yt_goog_authuser') ? yt_goog_authuser() : '?') . "\n";
    $__w = function_exists('yt_account_info') ? yt_account_info() : null;
    echo 'source: ' . (is_array($__w) ? ($__w['auth'] ?? 'cookie') : 'none') . "\n";
    echo 'name: ' . ($__w['name'] ?? '') . "\nemail: " . ($__w['email'] ?? '') . "\nhandle: " . ($__w['handle'] ?? '') . "\nchannelId: " . ($__w['channelId'] ?? '') . "\n";
    echo 'accounts: ' . implode(' | ', array_map(static fn($a) => ($a['name'] ?? '') . ' ' . ($a['handle'] ?? '') . (!empty($a['selected']) ? ' [selected]' : ''), $__w['accounts'] ?? array())) . "\n";
    exit;
}

if (is_array($ytUser)) {
    $ytLoggedIn = true;
    $ytUserName = 'YouTube User';
    if (!empty($ytUser['name'])) {
        $ytUserName = (string)$ytUser['name'];
    }
    if (!empty($ytUser['avatar'])) {
        $ytUserAvatar = (string)$ytUser['avatar'];
    }
    if (!empty($ytUser['channelId'])) {
        $ytUserChannel = '/channel/' . $ytUser['channelId'];
    }
}

if (!function_exists('yt_auth_playlist_items')) {
    function yt_auth_playlist_items(string $playlistId, int $limit = 8): array
    {
        $browseId = (strpos($playlistId, 'VL') === 0) ? $playlistId : 'VL' . $playlistId;

        $raw = null;
        if (function_exists('yt_should_auth') and yt_should_auth() and function_exists('yt_innertube_authed')) {
            $raw = yt_innertube_authed('browse', array('browseId' => $browseId));
        }
        if (!is_array($raw)) {
            $jar = function_exists('yt_auth_jar') ? yt_auth_jar() : array();
            if ($jar !== array() and function_exists('yt_innertube_cookie_post')) {
                $raw = yt_innertube_cookie_post('browse', array('browseId' => $browseId), $jar);
            }
        }
        if (!is_array($raw)) {
            return array();
        }

        $items = array();
        $seenIds = array();
        $stack = array($raw);
        $depth = 0;
        while ($stack and count($items) < $limit and $depth < 8000) {
            $node = array_pop($stack);
            $depth++;
            if (!is_array($node)) {
                continue;
            }

            $vid = '';
            $title = '';
            $r = null;
            if (isset($node['playlistVideoRenderer'])) {
                $r = $node['playlistVideoRenderer'];
            } elseif (isset($node['gridVideoRenderer'])) {
                $r = $node['gridVideoRenderer'];
            } elseif (isset($node['videoRenderer'])) {
                $r = $node['videoRenderer'];
            }

            if (is_array($r) and !empty($r['videoId'])) {
                $vid = (string)$r['videoId'];
                if (!empty($r['title']['simpleText'])) {
                    $title = (string)$r['title']['simpleText'];
                } elseif (!empty($r['title']['runs'][0]['text'])) {
                    $title = (string)$r['title']['runs'][0]['text'];
                }
            } elseif (isset($node['lockupViewModel']) and is_array($node['lockupViewModel'])) {
                $lv = $node['lockupViewModel'];
                if (($lv['contentType'] ?? '') === 'LOCKUP_CONTENT_TYPE_VIDEO' and !empty($lv['contentId'])) {
                    $vid = (string)$lv['contentId'];
                    $title = (string)($lv['metadata']['lockupMetadataViewModel']['title']['content'] ?? '');
                }
            }

            if ($vid !== '' and preg_match('/^[A-Za-z0-9_-]{11}$/', $vid) and !isset($seenIds[$vid])) {
                $seenIds[$vid] = true;
                $items[] = array(
                    'id'    => $vid,
                    'title' => $title,
                    'thumb' => 'https://i.ytimg.com/vi/' . $vid . '/hqdefault.jpg',
                );
            }

            $children = array();
            foreach ($node as $v) {
                if (is_array($v)) {
                    $children[] = $v;
                }
            }
            for ($i = count($children) - 1; $i >= 0; $i--) {
                $stack[] = $children[$i];
            }
        }
        return $items;
    }
}

$ytGuideWatchLater = array();
$ytGuideLikes = array();
$ytGuideFavorites = array();

if (!empty($ytLoggedIn)) {
    $ytGuideWatchLater = yt_auth_playlist_items('WL', 8);
    $ytGuideLikes = yt_auth_playlist_items('LL', 8);
}