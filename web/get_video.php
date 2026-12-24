<?php
declare(strict_types=1);

const DEFAULT_MAX_HEIGHT   = 1080;
const UPGRADE_LEGACY_ITAGS = true;
const CACHE_TTL_SEC        = 3600;
const FAIL_TTL_SEC         = 30;
const YTDLP_FAIL_TTL_SEC   = 180;
const CHUNK_SIZE           = 8388608;
const YTDLP_TIMEOUT_SEC    = 90;
const ALLOWED_ORIGINS      = [
    'https://www.youtube.com',
    'https://youtube.com',
    'http://127.0.0.1',
    'http://localhost',
];
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/get_video_debug.log');
ini_set('display_errors', '0');
ini_set('zlib.output_compression', '0');
set_time_limit(0);

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, ALLOWED_ORIGINS, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
header('Access-Control-Allow-Headers: Range, Content-Type, Accept');
header('Access-Control-Expose-Headers: Content-Length, Content-Range, Accept-Ranges, X-GV-Audio, X-GV-Source');
header('Access-Control-Max-Age: 86400');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($method !== 'GET' && $method !== 'HEAD') {
    jsonError(405, 'Method not allowed');
}
if (!function_exists('curl_init')) {
    jsonError(500, 'PHP needs the curl extension');
}

$ctxFile = is_file(__DIR__ . '/stream_context.inc.php')
    ? __DIR__ . '/stream_context.inc.php'
    : dirname(__DIR__) . '/api/stream_context.inc.php';
if (is_file($ctxFile)) {
    require_once $ctxFile;
}

$videoId = is_string($_GET['video_id'] ?? null) ? $_GET['video_id'] : '';
if (!preg_match('/^[A-Za-z0-9_-]{11}$/D', $videoId)) {
    jsonError(400, 'Bad or missing video_id');
}

$itag      = (int) ($_GET['itag'] ?? 0);
$quality   = max(144, min(4320, (int) ($_GET['quality'] ?? ($_GET['h'] ?? DEFAULT_MAX_HEIGHT))));
$wantAudio = ($_GET['kind'] ?? '') === 'audio';
if (UPGRADE_LEGACY_ITAGS && ($itag === 18 || $itag === 22)) {
    $itag = 0;
}

$forceRefresh = (($_GET['refresh'] ?? '') === '1');
if ($forceRefresh) {
    @unlink(cachePath($videoId));
    @unlink(ytdlpFailMarkerPath($videoId));
    clearServermainStreamCache($videoId);
}

$info = getStreams($videoId, $forceRefresh);

if (($_GET['debug'] ?? '') === '1') {
    if (!isLocalRequest()) {
        jsonError(403, 'Debug is available from localhost only');
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'video_id'       => $videoId,
        'source'         => $info['source'] ?? null,
        'probeOk'        => $info['probeOk'] ?? null,
        'partial'        => $info['partial'] ?? null,
        'client'         => $info['clientName'] ?? null,
        'ytdlp_cooldown' => isYtDlpInCooldown($videoId),
        'error'          => $info['error'] ?? null,
        'warnings'       => $info['warnings'] ?? null,
        'selected'       => isset($info['streams'])
            ? (pickStream($info['streams'], $itag, $quality, $wantAudio, [])['itag'] ?? null)
            : null,
        'streams'        => array_map(static function (array $s): array {
            unset($s['url'], $s['headers']);
            return $s;
        }, $info['streams'] ?? []),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (isset($info['error'])) {
    @unlink(cachePath($videoId));
    clearServermainStreamCache($videoId);
    $info = getStreams($videoId, true);
    if (isset($info['error'])) {
        jsonError(502, 'Could not extract streams', ['video_id' => $videoId], (string)$info['error']);
    }
}

$streams = is_array($info['streams'] ?? null) ? $info['streams'] : [];
if ($streams === []) {
    $info = fallbackYtDlpWithCache($videoId);
    $streams = is_array($info['streams'] ?? null) ? $info['streams'] : [];
}
if ($streams === []) {
    jsonError(404, 'No suitable stream', ['video_id' => $videoId]);
}

$triedItags = [];
$lastStatus = 502;
$lastSource = (string)($info['source'] ?? 'innertube');
$maxPicks = ($lastSource === 'innertube')
    ? min(2, max(1, count($streams)))
    : min(4, max(1, count($streams)));

for ($pick = 0; $pick < $maxPicks; $pick++) {
    $preferItag = ($pick === 0) ? $itag : 0;
    $stream = pickStream($streams, $preferItag, $quality, $wantAudio, $triedItags);
    if ($stream === null) {
        break;
    }

    $useItag = (int)$stream['itag'];
    $triedItags[$useItag] = $useItag;
    $stream = attachMuxedAudio($stream, $streams, $videoId);

    $host = (string)(parse_url((string)$stream['url'], PHP_URL_HOST) ?? '');
    $status = sendStream($stream, $method);
    if ($status === 0) {
        exit;
    }
    $lastStatus = $status;

    if (in_array($status, [403, 404, 410], true)) {
        error_log(
            '[get_video] upstream ' . $status
            . ' source=' . $lastSource
            . ' client=' . (string)($info['clientName'] ?? '')
            . ' itag=' . $useItag
            . ' host=' . $host
            . ' v=' . $videoId
            . ' pick=' . $pick
        );
        continue;
    }

    jsonError(502, 'Upstream error', [
        'video_id'        => $videoId,
        'upstream_status' => $status,
        'upstream_source' => $lastSource,
    ]);
}

$ytError = '';
if (in_array($lastStatus, [403, 404, 410], true) && $lastSource !== 'ytdlp') {
    error_log('[get_video] innertube 403/404/410 v=' . $videoId . ' -> smart yt-dlp fallback');
    @unlink(cachePath($videoId));
    clearServermainStreamCache($videoId);

    $ytInfo = fallbackYtDlpWithCache($videoId);
    $ytStreams = is_array($ytInfo['streams'] ?? null) ? $ytInfo['streams'] : [];
    $ytError = isset($ytInfo['error']) ? (string)$ytInfo['error'] : '';
    if ($ytStreams !== []) {
        $info = $ytInfo;
        $lastSource = 'ytdlp';
        $triedYt = [];
        for ($pick = 0; $pick < min(3, count($ytStreams)); $pick++) {
            $preferItag = ($pick === 0) ? $itag : 0;
            $stream = pickStream($ytStreams, $preferItag, $quality, $wantAudio, $triedYt);
            if ($stream === null) {
                break;
            }
            $triedYt[(int)$stream['itag']] = (int)$stream['itag'];
            $stream = attachMuxedAudio($stream, $ytStreams, $videoId);
            $status = sendStream($stream, $method);
            if ($status === 0) {
                exit;
            }
            $lastStatus = $status;
            $host = (string)(parse_url((string)$stream['url'], PHP_URL_HOST) ?? '');
            error_log(
                '[get_video] yt-dlp upstream ' . $status
                . ' itag=' . (int)$stream['itag']
                . ' host=' . $host
                . ' v=' . $videoId
                . ' pick=' . $pick
            );
            if (!in_array($status, [403, 404, 410], true)) {
                break;
            }
        }
    } else {
        $lastSource = 'ytdlp';
        if ($ytError !== '') {
            error_log('[get_video] yt-dlp fallback unavailable v=' . $videoId . ' ' . $ytError);
        }
    }
}

$payload = [
    'video_id'        => $videoId,
    'upstream_status' => $lastStatus,
    'upstream_source' => $lastSource,
];
if ($ytError !== '' && isLocalRequest()) {
    $payload['ytdlp_error'] = substr($ytError, 0, 500);
}
jsonError(502, 'Upstream error', $payload);

function isLocalRequest(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && empty($_SERVER['HTTP_X_FORWARDED_FOR']);
}

function jsonError(int $status, string $message, array $extra = [], string $detail = ''): void
{
    if ($detail !== '') {
        error_log('[get_video] ' . $message . ': ' . $detail);
        if (isLocalRequest()) {
            $extra['reason'] = $detail;
        }
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(
        ['error' => $message] + $extra,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function findBinary(string $envName, string $name): string
{
    $env = getenv($envName);
    if (is_string($env) && $env !== '' && is_file($env)) {
        return $env;
    }

    $candidates = [];
    if (DIRECTORY_SEPARATOR === '\\') {
        $candidates[] = __DIR__ . '\\' . $name . '.exe';
        $candidates[] = (getenv('SystemRoot') ?: 'C:\\Windows') . '\\System32\\' . $name . '.exe';
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            if ($dir !== '') {
                $candidates[] = rtrim($dir, '\\/"') . '\\' . $name . '.exe';
            }
        }
    } else {
        $candidates = [
            __DIR__ . '/' . $name,
            '/usr/local/bin/' . $name,
            '/usr/bin/' . $name,
        ];
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            if ($dir !== '') {
                $candidates[] = rtrim($dir, '/') . '/' . $name;
            }
        }
    }

    foreach ($candidates as $path) {
        if ($path !== '' && is_file($path)) {
            return $path;
        }
    }
    return '';
}

function findCaBundle(string $bin = ''): string
{
    if (function_exists('ytdlp_ca_bundle')) {
        $bundle = ytdlp_ca_bundle();
        if (is_string($bundle) && $bundle !== '') {
            return $bundle;
        }
    }

    $candidates = [
        workDir() . DIRECTORY_SEPARATOR . 'cacert.pem',
        __DIR__ . DIRECTORY_SEPARATOR . 'cacert.pem',
    ];
    if ($bin !== '') {
        $candidates[] = dirname($bin) . DIRECTORY_SEPARATOR . 'cacert.pem';
    }
    if (defined('YTDLP_CA_BUNDLE') && is_string(YTDLP_CA_BUNDLE) && YTDLP_CA_BUNDLE !== '') {
        $candidates[] = YTDLP_CA_BUNDLE;
    }
    foreach (['SSL_CERT_FILE', 'CURL_CA_BUNDLE', 'REQUESTS_CA_BUNDLE'] as $envKey) {
        $val = getenv($envKey);
        if (is_string($val) && $val !== '') {
            $candidates[] = $val;
        }
    }
    foreach (['curl.cainfo', 'openssl.cafile'] as $iniKey) {
        $val = (string) ini_get($iniKey);
        if ($val !== '') {
            $candidates[] = $val;
        }
    }
    foreach ($candidates as $path) {
        if ($path !== '' && is_file($path)) {
            return $path;
        }
    }
    return '';
}

function workDir(): string
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gv_cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir;
}

function cachePath(string $videoId): string
{
    return workDir() . DIRECTORY_SEPARATOR . sha1($videoId) . '.json';
}

function ytdlpFailMarkerPath(string $videoId): string
{
    return workDir() . DIRECTORY_SEPARATOR . sha1($videoId) . '.ytdlp_fail';
}

function isYtDlpInCooldown(string $videoId): bool
{
    $marker = ytdlpFailMarkerPath($videoId);
    if (!is_file($marker)) {
        return false;
    }
    $exp = (int) @file_get_contents($marker);
    if ($exp > time()) {
        return true;
    }
    @unlink($marker);
    return false;
}

function markYtDlpCooldown(string $videoId): void
{
    @file_put_contents(
        ytdlpFailMarkerPath($videoId),
        (string)(time() + YTDLP_FAIL_TTL_SEC),
        LOCK_EX
    );
}

function readCache(string $file): ?array
{
    $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
    if (!is_array($data) || ($data['expires'] ?? 0) <= time()) {
        return null;
    }
    if (!empty($data['partial']) || (isset($data['probeOk']) && $data['probeOk'] === false)) {
        @unlink($file);
        return null;
    }
    if (($data['source'] ?? '') === 'innertube' && empty($data['streams'])) {
        return null;
    }
    return $data;
}

function failure(string $message): array
{
    return ['error' => $message, 'expires' => time() + FAIL_TTL_SEC];
}

function clearServermainStreamCache(string $videoId): void
{
    $id = preg_replace('/[^A-Za-z0-9_-]/', '', $videoId);
    if ($id === '') {
        return;
    }
    $dirs = [];
    if (defined('CACHE_DIR') && is_string(CACHE_DIR) && CACHE_DIR !== '') {
        $dirs[] = rtrim(CACHE_DIR, '/\\');
    }
    if (function_exists('_igs_cache_file')) {
        $mapped = _igs_cache_file($videoId);
        if (is_string($mapped) && $mapped !== '') {
            @unlink($mapped);
            $dirs[] = dirname($mapped);
        }
    }
    $doc = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if (is_string($doc) && $doc !== '') {
        $dirs[] = rtrim($doc, '/\\') . '/cache';
        $dirs[] = rtrim($doc, '/\\') . '/tmp';
        $dirs[] = rtrim($doc, '/\\') . '/api/cache';
    }
    $dirs[] = sys_get_temp_dir();
    $dirs[] = workDir();
    foreach (array_unique($dirs) as $dir) {
        if ($dir === '' || !is_dir($dir)) {
            continue;
        }
        $f = $dir . DIRECTORY_SEPARATOR . 'streams_' . $id . '.json';
        if (is_file($f)) {
            @unlink($f);
        }
    }
}

function loadServermain(): bool
{
    static $loaded = null;
    if ($loaded !== null) {
        return $loaded;
    }

    $candidates = [];
    $doc = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if (is_string($doc) && $doc !== '') {
        $candidates[] = $doc . '/api/servermain.php';
        $candidates[] = $doc . '/includes/servermain.php';
    }
    $candidates[] = __DIR__ . '/servermain.php';
    $candidates[] = dirname(__DIR__) . '/api/servermain.php';
    $candidates[] = dirname(__DIR__) . '/includes/servermain.php';

    foreach ($candidates as $path) {
        if (is_file($path)) {
            if (!defined('OLDPIPE_STREAM_ONLY')) {
                define('OLDPIPE_STREAM_ONLY', true);
            }
            try {
                require_once $path;
            } catch (Throwable $e) {
                error_log('[get_video] servermain load failed: ' . $e->getMessage());
                return $loaded = false;
            }
            return $loaded = function_exists('innertube_get_streams') || function_exists('_igs_fetch');
        }
    }
    return $loaded = false;
}

function mergeStreamHeaders(array $base, array $extra): array
{
    $out = [];
    foreach ($base as $h) {
        if (!is_string($h) || $h === '') {
            continue;
        }
        if (preg_match('/^(Range|Content-Length)\s*:/i', $h)) {
            continue;
        }
        $name = strtolower((string)strtok($h, ':'));
        if ($name !== '') {
            $out[$name] = $h;
        }
    }
    // $extra carries the freshly computed Range header: it must be preserved
    // (and override any header of the same name from the stream metadata).
    foreach ($extra as $h) {
        if (!is_string($h) || $h === '') {
            continue;
        }
        $name = strtolower((string)strtok($h, ':'));
        if ($name !== '') {
            $out[$name] = $h;
        }
    }
    return array_values($out);
}

function detectCodecTag(string $mime, string $fallback): string
{
    $lower = strtolower($mime);
    if (str_contains($lower, 'vp09') || str_contains($lower, 'vp9')) {
        return 'vp9';
    }
    if (str_contains($lower, 'av01')) {
        return 'av01';
    }
    if (str_contains($lower, 'avc1')) {
        return 'avc1';
    }
    if (str_contains($lower, 'opus')) {
        return 'opus';
    }
    if (str_contains($lower, 'mp4a')) {
        return 'mp4a';
    }
    return $fallback;
}

function streamsFromInnertube(array $pack): array
{
    $streams = [];
    $expires = time() + CACHE_TTL_SEC;
    $ua = (string)($pack['ua'] ?? 'Mozilla/5.0');
    $clientName = (string)($pack['clientName'] ?? '');
    $isBrowserLike = in_array($clientName, ['WEB', 'MWEB', 'TVHTML5', 'TVHTML5_SIMPLY_EMBEDDED_PLAYER'], true)
        || $clientName === '';

    $packHeaders = [];
    if (!empty($pack['headers']) && is_array($pack['headers'])) {
        foreach ($pack['headers'] as $h) {
            if (!is_string($h) || $h === '') {
                continue;
            }
            if (!$isBrowserLike && preg_match('/^(Origin|Referer)\s*:/i', $h)) {
                continue;
            }
            $packHeaders[] = $h;
        }
    }

    $base = [
        'User-Agent: ' . $ua,
        'Accept: */*',
        'Accept-Encoding: identity',
    ];
    if ($isBrowserLike) {
        $base[] = 'Origin: https://www.youtube.com';
        $base[] = 'Referer: https://www.youtube.com/';
    }
    $defaultHeaders = mergeStreamHeaders($base, $packHeaders);

    $push = static function (array $f, string $defaultVcodec, string $defaultAcodec) use (&$streams, &$expires, $defaultHeaders): void {
        $url = (string)($f['url'] ?? '');
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return;
        }
        $itag = (int)($f['itag'] ?? 0);
        if ($itag <= 0) {
            return;
        }
        $mime = (string)($f['mimeType'] ?? $f['mime'] ?? '');
        if ($mime === '') {
            $mime = ($defaultVcodec === 'none' ? 'audio/mp4' : 'video/mp4');
        }
        $vcodec = $defaultVcodec === 'none' ? 'none' : detectCodecTag($mime, $defaultVcodec);
        $acodec = $defaultAcodec === 'none' ? 'none' : detectCodecTag($mime, $defaultAcodec);
        $streams[] = [
            'itag'    => $itag,
            'url'     => $url,
            'headers' => $defaultHeaders,
            'mime'    => $mime,
            'vcodec'  => $vcodec,
            'acodec'  => $acodec,
            'height'  => (int)($f['height'] ?? 0),
            'bitrate' => (float)(($f['bitrate'] ?? 0) > 0 ? ($f['bitrate'] / 1000) : 0),
            'size'    => (int)($f['contentLength'] ?? $f['size'] ?? 0),
            'lang'    => 0,
        ];
        if (preg_match('~[?&/]expire[=/](\d{10})~', $url, $m)) {
            $expires = min($expires, (int)$m[1] - 300);
        }
    };

    foreach ($pack['formats'] ?? [] as $f) {
        if (is_array($f)) {
            $push($f, 'avc1', 'mp4a');
        }
    }
    foreach ($pack['videoOnly'] ?? [] as $f) {
        if (is_array($f)) {
            $push($f, 'avc1', 'none');
        }
    }
    if (is_array($pack['audioOnly'] ?? null)) {
        $push($pack['audioOnly'], 'none', 'mp4a');
    }

    if ($streams === []) {
        return [];
    }

    $probeOk = !empty($pack['probeOk']);
    $partial = !empty($pack['partial']) || !$probeOk;

    return [
        'streams'    => $streams,
        'expires'    => $partial ? (time() + 30) : max($expires, time() + 120),
        'source'     => 'innertube',
        'probeOk'    => $probeOk,
        'partial'    => $partial,
        'clientName' => $clientName,
        'warnings'   => '',
    ];
}

function fetchInnertubeStreams(string $videoId, bool $force = false): ?array
{
    if (!loadServermain()) {
        return null;
    }

    try {
        if (function_exists('innertube_get_streams')) {
            $pack = innertube_get_streams($videoId, $force);
        } elseif (function_exists('_igs_fetch')) {
            $pack = _igs_fetch($videoId);
        } else {
            return null;
        }
    } catch (Throwable $e) {
        error_log('[get_video] innertube fetch failed v=' . $videoId . ' ' . $e->getMessage());
        return null;
    }

    if (!is_array($pack)) {
        return null;
    }

    $converted = streamsFromInnertube($pack);
    return $converted === [] ? null : $converted;
}

function fallbackYtDlpWithCache(string $videoId): array
{
    $file = cachePath($videoId);
    $cached = readCache($file);
    if ($cached !== null && ($cached['source'] ?? '') === 'ytdlp') {
        return $cached;
    }

    if (isYtDlpInCooldown($videoId)) {
        error_log('[get_video] yt-dlp cooldown active v=' . $videoId);
        return failure('yt-dlp fallback in cooldown');
    }

    $result = runYtDlp($videoId);
    if (!isset($result['error']) && !empty($result['streams'])) {
        $result['source'] = 'ytdlp';
        $result['probeOk'] = true;
        $result['partial'] = false;
        $result['expires'] = min(
            (int)($result['expires'] ?? (time() + CACHE_TTL_SEC)),
            time() + CACHE_TTL_SEC
        );
        @file_put_contents($file, json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX);
        @unlink(ytdlpFailMarkerPath($videoId));
        return $result;
    }

    markYtDlpCooldown($videoId);
    if (!isset($result['source'])) {
        $result['source'] = 'error';
    }
    return $result;
}

function getStreams(string $videoId, bool $force = false): array
{
    $file = cachePath($videoId);
    if ($force) {
        @unlink($file);
    } elseif (($cached = readCache($file)) !== null) {
        return $cached;
    }

    $lock = @fopen($file . '.lock', 'c');
    if ($lock) {
        flock($lock, LOCK_EX);
    }

    $result = $force ? null : readCache($file);
    if ($result === null) {
        $result = fetchInnertubeStreams($videoId, $force);

        if ($result === null || empty($result['streams'])) {
            error_log('[get_video] innertube empty v=' . $videoId . ' -> smart yt-dlp fallback');
            $result = fallbackYtDlpWithCache($videoId);
        }

        if (is_array($result) && empty($result['partial']) && !empty($result['probeOk']) && !empty($result['streams'])) {
            $result['expires'] = (int)($result['expires'] ?? (time() + CACHE_TTL_SEC));
            @file_put_contents($file, json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX);
        } elseif (is_file($file)) {
            @unlink($file);
        }
    }

    if ($lock) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    return is_array($result) ? $result : failure('No streams');
}

function executeYtDlp(array $cmd, string $caBundle): array
{
    if (!function_exists('proc_open')) {
        return ['ok' => false, 'error' => 'proc_open disabled'];
    }

    $env = getenv();
    if (!is_array($env)) {
        $env = [];
    }
    $env['DENO_DIR'] = workDir() . DIRECTORY_SEPARATOR . 'deno';
    if ($caBundle !== '') {
        $env['SSL_CERT_FILE'] = $caBundle;
        $env['REQUESTS_CA_BUNDLE'] = $caBundle;
        $env['CURL_CA_BUNDLE'] = $caBundle;
    }

    $outFile = (string) tempnam(workDir(), 'out');
    $errFile = (string) tempnam(workDir(), 'err');
    $process = proc_open(
        $cmd,
        [0 => ['pipe', 'r'], 1 => ['file', $outFile, 'w'], 2 => ['file', $errFile, 'w']],
        $pipes,
        null,
        $env
    );
    if (!is_resource($process)) {
        @unlink($outFile);
        @unlink($errFile);
        return ['ok' => false, 'error' => 'Could not start yt-dlp'];
    }
    fclose($pipes[0]);

    $deadline = time() + YTDLP_TIMEOUT_SEC;
    $timedOut = false;
    while (proc_get_status($process)['running']) {
        if (time() > $deadline) {
            $timedOut = true;
            proc_terminate($process);
            break;
        }
        usleep(100000);
    }
    proc_close($process);

    $out = (string) @file_get_contents($outFile);
    $err = trim((string) @file_get_contents($errFile));
    @unlink($outFile);
    @unlink($errFile);

    if ($timedOut) {
        return ['ok' => false, 'error' => 'yt-dlp timed out. ' . substr($err, -800)];
    }
    $json = json_decode($out, true);
    if (!is_array($json) || !is_array($json['formats'] ?? null)) {
        return ['ok' => false, 'error' => $err !== '' ? substr($err, -1500) : 'yt-dlp returned no data'];
    }
    return ['ok' => true, 'json' => $json, 'err' => $err];
}

function runYtDlp(string $videoId): array
{
    $bin = findBinary('YTDLP_BIN', 'yt-dlp');
    if ($bin === '') {
        return failure('No InnerTube streams and yt-dlp not found');
    }

    $caBundle = findCaBundle($bin);
    $baseCmd = [
        $bin,
        '--ignore-config',
        '-J',
        '--no-playlist',
        '--no-progress',
        '--force-ipv4',
        '--socket-timeout',
        '15',
        '--cache-dir',
        workDir() . DIRECTORY_SEPARATOR . 'yt-dlp',
    ];

    $deno = findBinary('DENO_BIN', 'deno');
    if ($deno !== '') {
        array_push($baseCmd, '--js-runtimes', 'deno:' . $deno);
    } else {
        $node = findBinary('NODE_BIN', 'node');
        if ($node === '') {
            $nodeExe = 'C:\\Program Files\\nodejs\\node.exe';
            if (is_file($nodeExe)) $node = $nodeExe;
        }
        if ($node !== '') {
            array_push($baseCmd, '--js-runtimes', 'node:' . $node);
        }
    }

    $extractorArgs = getenv('YTDLP_EXTRACTOR_ARGS');
    if (is_string($extractorArgs) && $extractorArgs !== '') {
        array_push($baseCmd, '--extractor-args', $extractorArgs);
    }

    $cookieFile = function_exists('yt_stream_cookies_file') ? yt_stream_cookies_file() : '';
    if ($cookieFile === '') {
        $cookies = getenv('YTDLP_COOKIES');
        if (is_string($cookies) && $cookies !== '' && is_file($cookies)) {
            $cookieFile = $cookies;
        }
    }
    if ($cookieFile !== '') {
        array_push($baseCmd, '--cookies', $cookieFile);
    }

    $proxyUrl = function_exists('yt_stream_proxy_url') ? yt_stream_proxy_url() : '';
    // Empty --proxy forces a direct connection: under Apache, Python otherwise
    // inherits the WinINET/Fiddler system proxy (127.0.0.1:8888), whose MITM
    // certificate breaks TLS and whose upstream returns 404 for YouTube API.
    array_push($baseCmd, '--proxy', $proxyUrl);

    $url = 'https://www.youtube.com/watch?v=' . $videoId;

    $run = executeYtDlp([...$baseCmd, '--', $url], $caBundle);
    if (!$run['ok'] && str_contains($run['error'], 'CERTIFICATE_VERIFY_FAILED')) {
        $run = executeYtDlp([...$baseCmd, '--no-check-certificates', '--', $url], $caBundle);
    }
    if (!$run['ok']) {
        error_log('[get_video] yt-dlp failed v=' . $videoId . ' ' . $run['error']);
        return failure($run['error']);
    }

    $json = $run['json'];
    $err = $run['err'];
    $streams = [];
    $expires = time() + CACHE_TTL_SEC;

    foreach ($json['formats'] as $f) {
        $urlStream = (string) ($f['url'] ?? '');
        if ($urlStream === '' || !in_array($f['protocol'] ?? '', ['https', 'http'], true)) {
            continue;
        }
        $vcodec = (string) ($f['vcodec'] ?? 'none');
        $acodec = (string) ($f['acodec'] ?? 'none');
        if ($vcodec === 'none' && $acodec === 'none') {
            continue;
        }
        $headers = [];
        foreach (($f['http_headers'] ?? []) as $name => $value) {
            if (strcasecmp((string) $name, 'Accept-Encoding') !== 0) {
                $headers[] = $name . ': ' . $value;
            }
        }
        $ext = (string) ($f['ext'] ?? '');
        $container = $ext === 'webm' ? 'webm' : 'mp4';
        $streams[] = [
            'itag'    => (int) ($f['format_id'] ?? 0),
            'url'     => $urlStream,
            'headers' => $headers,
            'mime'    => ($vcodec === 'none' ? 'audio/' : 'video/') . $container,
            'vcodec'  => $vcodec,
            'acodec'  => $acodec,
            'height'  => (int) ($f['height'] ?? 0),
            'bitrate' => (float) ($f['tbr'] ?? 0),
            'size'    => (int) ($f['filesize'] ?? 0),
            'lang'    => (int) ($f['language_preference'] ?? 0),
        ];
        if (preg_match('~[?&/]expire[=/](\d{10})~', $urlStream, $m)) {
            $expires = min($expires, (int) $m[1] - 300);
        }
    }

    if ($streams === []) {
        return failure('No direct streams. ' . substr($err, -1500));
    }
    return [
        'streams'  => $streams,
        'warnings' => substr($err, -1500),
        'expires'  => $expires,
        'source'   => 'ytdlp',
        'probeOk'  => true,
        'partial'  => false,
    ];
}

function pickStream(array $streams, int $itag, int $maxHeight, bool $wantAudio, array $excludeItags = []): ?array
{
    $streams = array_values(array_filter(
        $streams,
        static function (array $s) use ($excludeItags): bool {
            $id = (int)($s['itag'] ?? 0);
            return $id > 0 && !isset($excludeItags[$id]) && !empty($s['url']);
        }
    ));
    if ($streams === []) {
        return null;
    }

    if ($itag > 0 && !$wantAudio) {
        foreach ($streams as $s) {
            if ((int)$s['itag'] === $itag) {
                return $s;
            }
        }
    }

    $best = static function (array $list): ?array {
        if ($list === []) {
            return null;
        }
        usort($list, static function (array $a, array $b): int {
            $rank = static fn(array $s): array => [
                (int)($s['lang'] ?? 0),
                (int) (str_starts_with((string)$s['vcodec'], 'avc1') || str_starts_with((string)$s['acodec'], 'mp4a')),
                (int)$s['height'],
                (float)$s['bitrate'],
            ];
            return $rank($b) <=> $rank($a);
        });
        return $list[0];
    };

    if ($wantAudio) {
        return $best(array_values(array_filter($streams, static fn($s) => $s['vcodec'] === 'none')));
    }

    $video = array_values(array_filter($streams, static fn($s) => $s['vcodec'] !== 'none'));
    $fit = array_values(array_filter($video, static fn($s) => $s['height'] <= $maxHeight || $maxHeight <= 0));
    if ($fit === []) {
        $fit = $video;
    }
    $muxed = $best(array_values(array_filter($fit, static fn($s) => $s['acodec'] !== 'none')));
    $silent = $best(array_values(array_filter($fit, static fn($s) => $s['acodec'] === 'none')));
    $hasAudio = (bool) array_filter($streams, static fn($s) => $s['vcodec'] === 'none');

    if ($silent !== null && $hasAudio && ($muxed === null || $silent['height'] > $muxed['height'])) {
        return $silent;
    }
    return $muxed ?? $best(array_values(array_filter($video, static fn($s) => $s['acodec'] !== 'none')));
}

function applyCurlProxy(\CurlHandle $ch): void
{
    if (function_exists('_itube_proxy_opts')) {
        _itube_proxy_opts($ch);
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

    if (defined('PROXY_HOST') && PROXY_HOST !== '' && defined('PROXY_PORT') && PROXY_PORT > 0) {
        curl_setopt($ch, CURLOPT_PROXY, PROXY_HOST);
        curl_setopt($ch, CURLOPT_PROXYPORT, PROXY_PORT);
        if (defined('PROXY_TYPE')) {
            curl_setopt($ch, CURLOPT_PROXYTYPE, PROXY_TYPE);
        }
        if (defined('PROXY_USER') && PROXY_USER !== '') {
            curl_setopt($ch, CURLOPT_PROXYUSERPWD, PROXY_USER . ':' . (defined('PROXY_PASS') ? PROXY_PASS : ''));
        }
    }
}

function muxTargetPath(string $videoId, int $vItag, int $aItag): string
{
    return workDir() . DIRECTORY_SEPARATOR . 'mux_' . sha1($videoId . '|' . $vItag . '|' . $aItag) . '.mp4';
}

/** Лучший audio-only поток для склейки с выбранным видео (по возможности совпадающий контейнер). */
function findMuxAudio(array $streams, array $video): ?array
{
    $wantWebm = stripos((string)($video['mime'] ?? ''), 'webm') !== false;
    $best = null;
    $bestScore = -1.0;
    foreach ($streams as $s) {
        if (!is_array($s) || empty($s['url'])) {
            continue;
        }
        if ((string)($s['vcodec'] ?? 'none') !== 'none') {
            continue; // нужен только audio-only
        }
        if ((string)($s['acodec'] ?? 'none') === 'none') {
            continue;
        }
        $mime = strtolower((string)($s['mime'] ?? ''));
        $isWebm = strpos($mime, 'webm') !== false;
        $score = ($isWebm === $wantWebm ? 1000.0 : 0.0)
            + (float)max(0, (float)($s['bitrate'] ?? 0));
        if ($score > $bestScore) {
            $bestScore = $score;
            $best = $s;
        }
    }
    return $best;
}

function muxCacheCleanup(): void
{
    $maxMb = defined('FFMPEG_CACHE_MAX_MB') ? (int)FFMPEG_CACHE_MAX_MB : 4096;
    if ($maxMb <= 0) {
        return;
    }
    $files = glob(workDir() . DIRECTORY_SEPARATOR . 'mux_*.mp4');
    if (!is_array($files) || $files === []) {
        return;
    }
    $total = 0;
    $meta = [];
    foreach ($files as $f) {
        clearstatcache(true, $f);
        $size = @filesize($f);
        if ($size === false || $size <= 0) {
            @unlink($f);
            continue;
        }
        $total += $size;
        $meta[$f] = ['size' => $size, 'time' => (int)@filemtime($f)];
    }
    $limit = $maxMb * 1024 * 1024;
    if ($total <= $limit) {
        return;
    }
    uasort($meta, static fn(array $a, array $b): int => $a['time'] <=> $b['time']);
    foreach ($meta as $f => $info) {
        if ($total <= $limit) {
            break;
        }
        if (@unlink($f)) {
            $total -= $info['size'];
        }
    }
}

/** Путь к ffmpeg: из config (если подключён) либо поиск по стандартным местам. */
function ffmpegBin(): string
{
    static $bin = null;
    if ($bin !== null) {
        return $bin;
    }
    $bin = '';
    if (defined('FFMPEG_BIN') && is_string(FFMPEG_BIN) && FFMPEG_BIN !== '' && is_file(FFMPEG_BIN)) {
        return $bin = FFMPEG_BIN;
    }
    foreach ([
        'C:/ffmpeg/bin/ffmpeg.exe',
        'C:/Program Files/ffmpeg/bin/ffmpeg.exe',
        'C:/Program Files/Ampps/ffmpeg/bin/ffmpeg.exe',
        '/usr/bin/ffmpeg',
        '/usr/local/bin/ffmpeg',
    ] as $c) {
        if (is_file($c)) {
            return $bin = $c;
        }
    }
    $which = trim((string)@shell_exec('where ffmpeg 2>nul'));
    if ($which !== '') {
        $first = strtok($which, "\r\n");
        if (is_string($first) && $first !== '' && is_file($first)) {
            return $bin = $first;
        }
    }
    return $bin;
}

/** Запускает ffmpeg для склейки video+audio в один mp4. true — файл готов. */
function runFfmpegMux(array $video, array $audio, string $outFile, int $timeout): bool
{
    $ffmpeg = ffmpegBin();
    if ($ffmpeg === '') {
        error_log('[get_video] ffmpeg not found, mux skipped');
        return false;
    }

    $headersFor = static function (array $s): array {
        $ua = '';
        $extra = [];
        foreach ((array)($s['headers'] ?? []) as $h) {
            if (!is_string($h) || $h === '') {
                continue;
            }
            if (preg_match('/^User-Agent:\s*(.+)$/i', $h, $m)) {
                $ua = trim($m[1]);
            } elseif (!preg_match('/^(Range|Host|Content-Length|Accept-Encoding)\s*:/i', $h)) {
                $extra[] = $h;
            }
        }
        return [$ua, $extra];
    };

    [$videoUa, $videoExtra] = $headersFor($video);
    [$audioUa, $audioExtra] = $headersFor($audio);

    $cmd = [$ffmpeg, '-y', '-loglevel', 'error', '-nostdin'];
    if ($videoUa !== '') {
        $cmd = array_merge($cmd, ['-user_agent', $videoUa]);
    }
    if ($videoExtra !== []) {
        $cmd = array_merge($cmd, ['-headers', implode("\r\n", $videoExtra) . "\r\n"]);
    }
    $cmd = array_merge($cmd, ['-i', (string)$video['url']]);
    if ($audioUa !== '') {
        $cmd = array_merge($cmd, ['-user_agent', $audioUa]);
    }
    if ($audioExtra !== []) {
        $cmd = array_merge($cmd, ['-headers', implode("\r\n", $audioExtra) . "\r\n"]);
    }
    $cmd = array_merge($cmd, [
        '-i', (string)$audio['url'],
        '-map', '0:v:0', '-map', '1:a:0',
        '-c', 'copy', '-movflags', '+faststart',
        '-f', 'mp4',
        $outFile,
    ]);

    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($proc)) {
        return false;
    }
    @stream_set_blocking($pipes[2], false);
    @stream_set_blocking($pipes[1], false);

    $stderr = '';
    $deadline = microtime(true) + max(15, $timeout);
    $timedOut = false;
    while (true) {
        $chunk = fread($pipes[2], 8192);
        if (is_string($chunk) && $chunk !== '') {
            $stderr .= $chunk;
            if (strlen($stderr) > 4000) {
                $stderr = substr($stderr, -4000);
            }
        }
        $status = proc_get_status($proc);
        if (!$status['running']) {
            break;
        }
        if (microtime(true) > $deadline) {
            $timedOut = true;
            @proc_terminate($proc);
            usleep(200000);
            $status = proc_get_status($proc);
            if (!empty($status['running'])) {
                @proc_terminate($proc, 9);
            }
            break;
        }
        usleep(100000);
    }

    $remaining = '';
    while (!feof($pipes[2]) && strlen($remaining) < 4000) {
        $chunk = fread($pipes[2], 8192);
        if (!is_string($chunk) || $chunk === '') {
            break;
        }
        $remaining .= $chunk;
    }
    $stderr .= $remaining;
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);

    $ok = !$timedOut && $exit === 0 && is_file($outFile) && (int)@filesize($outFile) > 1024;
    if (!$ok) {
        error_log(
            '[get_video] ffmpeg mux failed exit=' . $exit
            . ($timedOut ? ' timeout' : '')
            . ' err=' . trim(substr($stderr, -500))
        );
    }
    return $ok;
}

/**
 * Склеивает видео+audio в один локальный mp4 (YouTube отдаёт только DASH без
 * muxed-форматов, из-за чего старый 2012-плеер воспроизводит видео без звука).
 * Возвращает путь к локальному файлу или null (тогда остаётся прежний поток).
 */
function muxStreamsToFile(array $video, array $audio, string $videoId): ?string
{
    $vItag = (int)($video['itag'] ?? 0);
    $aItag = (int)($audio['itag'] ?? 0);
    if ($vItag <= 0 || $aItag <= 0) {
        return null;
    }

    $target = muxTargetPath($videoId, $vItag, $aItag);
    clearstatcache(true, $target);
    if (is_file($target) && (int)@filesize($target) > 1024) {
        @touch($target);
        muxCacheCleanup();
        return $target;
    }

    $lock = $target . '.lock';
    if (is_file($lock) && (time() - (int)@filemtime($lock)) < 300) {
        // другой запрос уже склеивает — ждём готовый файл до 60 секунд
        $waitUntil = microtime(true) + 60;
        while (microtime(true) < $waitUntil) {
            clearstatcache(true, $target);
            if (is_file($target) && (int)@filesize($target) > 1024) {
                return $target;
            }
            usleep(400000);
        }
        clearstatcache(true, $lock);
        if (is_file($lock) && (time() - (int)@filemtime($lock)) < 300) {
            return null; // всё ещё идёт — отдаём как есть
        }
    }
    @touch($lock);

    $tmp = $target . '.' . getmypid() . '.part';
    $length = (int)($video['length'] ?? 0);
    $timeout = $length > 0 ? max(120, min(900, (int)($length * 1.5))) : 300;

    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }
    @ignore_user_abort(true);

    $ok = runFfmpegMux($video, $audio, $tmp, $timeout);
    @unlink($lock);

    if ($ok) {
        @unlink($target);
        if (@rename($tmp, $target)) {
            muxCacheCleanup();
            clearstatcache(true, $target);
            if (is_file($target)) {
                error_log('[get_video] ffmpeg mux ok v=' . $videoId . ' itag=' . $vItag . '+' . $aItag
                    . ' size=' . (int)@filesize($target));
                return $target;
            }
        }
    }
    @unlink($tmp);
    return null;
}

/** Если выбранный поток без звука — приклеиваем audio (локальный mp4). */
function attachMuxedAudio(array $stream, array $streams, string $videoId): array
{
    static $muxFailed = false;
    if ($muxFailed) {
        return $stream; // в этом запросе склейка уже не удалась — не повторяем
    }
    if ((string)($stream['vcodec'] ?? 'none') === 'none') {
        return $stream; // audio-only
    }
    if ((string)($stream['acodec'] ?? 'none') !== 'none') {
        return $stream; // уже есть звук
    }
    $audio = findMuxAudio($streams, $stream);
    if ($audio === null) {
        return $stream;
    }
    $file = muxStreamsToFile($stream, $audio, $videoId);
    if ($file === null) {
        $muxFailed = true;
        return $stream;
    }
    $stream['local_file'] = $file;
    $stream['acodec'] = (string)($audio['acodec'] ?? 'mp4a');
    $stream['mime'] = 'video/mp4';
    $stream['size'] = (int)@filesize($file);
    return $stream;
}

/** Отдаёт локальный файл (после склейки) с поддержкой Range, как обычный поток. */
function sendLocalFile(array $stream, string $method): int
{
    $path = (string)($stream['local_file'] ?? '');
    clearstatcache(true, $path);
    $size = (int)@filesize($path);
    if ($path === '' || !is_file($path) || $size <= 0) {
        return 502;
    }

    $start = 0;
    $end = null;
    $suffix = null;
    $partial = false;
    if (preg_match('/^bytes=(\d*)-(\d*)$/D', trim($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
        $partial = true;
        if ($m[1] === '') {
            $suffix = (int)$m[2];
        } else {
            $start = (int)$m[1];
            $end = $m[2] !== '' ? (int)$m[2] : null;
            if ($end !== null && $end < $start) {
                $partial = false;
                $start = 0;
                $end = null;
            }
        }
    }
    if ($suffix !== null) {
        $start = max(0, $size - $suffix);
        $end = $size - 1;
    }
    if ($end === null) {
        $end = $size - 1;
    } else {
        $end = min($end, $size - 1);
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if ($method === 'HEAD') {
        http_response_code($partial ? 206 : 200);
        header('Content-Type: ' . (string)($stream['mime'] ?? 'video/mp4'));
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($end - $start + 1));
        header('Cache-Control: private, max-age=600');
        header('X-GV-Audio: 1');
        if ($partial) {
            header("Content-Range: bytes $start-$end/$size");
        }
        return 0;
    }

    if ($start >= $size) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        return 0;
    }

    http_response_code($partial ? 206 : 200);
    header('Content-Type: ' . (string)($stream['mime'] ?? 'video/mp4'));
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . ($end - $start + 1));
    header('Cache-Control: private, max-age=600');
    header('X-GV-Audio: 1');
    if ($partial) {
        header("Content-Range: bytes $start-$end/$size");
    }

    $fh = @fopen($path, 'rb');
    if (!$fh) {
        return 502;
    }
    fseek($fh, $start);
    $remaining = $end - $start + 1;
    while ($remaining > 0 && !connection_aborted()) {
        $chunk = fread($fh, min(262144, $remaining));
        if (!is_string($chunk) || $chunk === '') {
            break;
        }
        echo $chunk;
        flush();
        $remaining -= strlen($chunk);
    }
    fclose($fh);
    return 0;
}

function fetchRange(array $stream, int $from, int $to, callable $onData): array
{
    $status = 0;
    $total = 0;
    $received = 0;
    $caBundle = findCaBundle();

    $headers = is_array($stream['headers'] ?? null) ? $stream['headers'] : [];
    $headers = mergeStreamHeaders($headers, ["Range: bytes=$from-$to"]);

    $ch = curl_init($stream['url']);
    $opts = [
        CURLOPT_HTTPHEADER      => $headers,
        CURLOPT_FOLLOWLOCATION  => true,
        CURLOPT_MAXREDIRS       => 5,
        CURLOPT_IPRESOLVE       => CURL_IPRESOLVE_V4,
        CURLOPT_CONNECTTIMEOUT  => 10,
        CURLOPT_LOW_SPEED_LIMIT => 1,
        CURLOPT_LOW_SPEED_TIME  => 60,
        CURLOPT_HEADERFUNCTION  => static function ($ch, string $line) use (&$status, &$total): int {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $line, $m)) {
                $status = (int) $m[1];
                $total = 0;
            } elseif (preg_match('~^Content-Range:\s*bytes\s+(?:\d+-\d+|\*)/(\d+)~i', $line, $m)) {
                $total = (int) $m[1];
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION   => static function ($ch, string $data) use (&$status, &$total, &$received, $onData): int {
            if ($status !== 206 || $total <= 0 || !$onData($data, $total)) {
                return 0;
            }
            $received += strlen($data);
            return strlen($data);
        },
    ];
    curl_setopt_array($ch, $opts);
    if (function_exists('_itube_ssl_opts')) {
        _itube_ssl_opts($ch);
    }
    if ($caBundle !== '') {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
    }

    if (function_exists('yt_stream_apply_curl')) {
        yt_stream_apply_curl($ch, $headers, '', true);
        $proxyUrl = function_exists('yt_stream_proxy_url') ? yt_stream_proxy_url() : '';
        if (str_starts_with($proxyUrl, 'socks5h://') && defined('CURLPROXY_SOCKS5_HOSTNAME')) {
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5_HOSTNAME);
        }
    } else {
        applyCurlProxy($ch);
    }

    curl_exec($ch);
    $error = curl_error($ch);
    $errno = curl_errno($ch);
    $effectiveUrl = (string)(curl_getinfo($ch, CURLINFO_EFFECTIVE_URL) ?: ($stream['url'] ?? ''));
    if (PHP_VERSION_ID < 80500) {
        curl_close($ch);
    }

    if ($status === 403) {
        $host = (string)(parse_url($effectiveUrl, PHP_URL_HOST) ?? '');
        $proxy = 'none';
        $proxyUrl = function_exists('yt_stream_proxy_url') ? yt_stream_proxy_url() : '';
        if ($proxyUrl !== '') {
            $parts = parse_url($proxyUrl);
            $proxy = (string)($parts['scheme'] ?? 'http') . '://'
                . (string)($parts['host'] ?? (defined('PROXY_HOST') ? PROXY_HOST : ''))
                . ':' . (int)($parts['port'] ?? (defined('PROXY_PORT') ? PROXY_PORT : 0))
                . (empty($parts['user']) ? '' : ' (auth)');
        } elseif (defined('PROXY_HOST') && PROXY_HOST !== '' && defined('PROXY_PORT') && (int)PROXY_PORT > 0) {
            $proxy = PROXY_HOST . ':' . PROXY_PORT;
        }
        $safeHeaders = array_map(static function (string $h): string {
            return preg_match('/^(Cookie|Authorization|Proxy-Authorization)\s*:/i', $h)
                ? strtok($h, ':') . ': <redacted>'
                : $h;
        }, $headers);
        error_log(
            '[get_video] fetchRange 403'
            . ' host=' . $host
            . ' proxy=' . $proxy
            . ' range=' . $from . '-' . $to
            . ' hdrs=' . json_encode($safeHeaders, JSON_UNESCAPED_SLASHES)
        );
    }

    if ($status === 0 || $errno !== 0) {
        error_log('[get_video] fetchRange curl=' . $errno . ' http=' . $status . ' ' . $error);
    }

    return ['status' => $status, 'total' => $total, 'received' => $received, 'error' => $error];
}

function sendStream(array $stream, string $method): int
{
    if (!empty($stream['local_file'])) {
        return sendLocalFile($stream, $method);
    }
    $start = 0;
    $end = null;
    $suffix = null;
    $partial = false;
    if (preg_match('/^bytes=(\d*)-(\d*)$/D', trim($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
        $partial = true;
        if ($m[1] === '') {
            $suffix = (int) $m[2];
        } else {
            $start = (int) $m[1];
            $end = $m[2] !== '' ? (int) $m[2] : null;
            if ($end !== null && $end < $start) {
                $partial = false;
                $start = 0;
                $end = null;
            }
        }
    }
    $size = (int)$stream['size'];
    if ($suffix !== null || $method === 'HEAD') {
        $probe = fetchRange($stream, 0, 0, static fn() => true);
        if ($probe['status'] !== 206 || $probe['total'] <= 0) {
            return $probe['status'] ?: 502;
        }
        $size = $probe['total'];
    }
    if ($suffix !== null) {
        $start = max(0, $size - $suffix);
        $end = $size - 1;
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $sent = false;
    $sendHeaders = static function (int $total) use (&$sent, &$end, $start, $partial, $stream): void {
        $sent = true;
        $end = $end === null ? $total - 1 : min($end, $total - 1);
        http_response_code($partial ? 206 : 200);
        header('Content-Type: ' . $stream['mime']);
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($end - $start + 1));
        header('Cache-Control: private, max-age=600');
        header('X-GV-Audio: ' . ($stream['acodec'] === 'none' ? '0' : '1'));
        if ($partial) {
            header("Content-Range: bytes $start-$end/$total");
        }
    };

    if ($method === 'HEAD') {
        if ($size > 0 && $start >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            return 0;
        }
        $sendHeaders($size > 0 ? $size : 1);
        return 0;
    }

    $pos = $start;
    $retries = 0;
    do {
        $to = $pos + CHUNK_SIZE - 1;
        if ($end !== null) {
            $to = min($to, $end);
        }
        $result = fetchRange($stream, $pos, $to, static function (string $data, int $total) use (&$sent, $sendHeaders): bool {
            if (!$sent) {
                $sendHeaders($total);
            }
            echo $data;
            flush();
            return !connection_aborted();
        });
        if (connection_aborted()) {
            return 0;
        }
        if ($result['status'] === 416 && !$sent) {
            http_response_code(416);
            header('Content-Range: bytes */' . ($result['total'] ?: ($stream['size'] ?: '*')));
            return 0;
        }
        $pos += $result['received'];
        if ($result['received'] > 0) {
            $retries = 0;
        } elseif (!$sent) {
            return $result['status'] === 206 || $result['status'] === 0 ? 502 : $result['status'];
        } elseif (++$retries > 2) {
            error_log('[get_video] stream interrupted: ' . $result['status'] . ' ' . $result['error']);
            return 0;
        }
    } while ($end !== null && $pos <= $end);

    return 0;
}