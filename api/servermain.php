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
    if (defined('PROXY_HOST') && PROXY_HOST !== '' && PROXY_PORT > 0) {
        curl_setopt($ch, CURLOPT_PROXY,     PROXY_HOST);
        curl_setopt($ch, CURLOPT_PROXYPORT, PROXY_PORT);
        curl_setopt($ch, CURLOPT_PROXYTYPE, PROXY_TYPE);
        if (PROXY_USER !== '') {
            curl_setopt($ch, CURLOPT_PROXYUSERPWD, PROXY_USER . ':' . PROXY_PASS);
        }
    }
}

function _itube_ssl_opts(CurlHandle $ch): void
{
    yt_curl_ssl_opts($ch);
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
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($code !== 200 || $res === false) {
        return null;
    }
    $decoded = json_decode($res, true);
    return is_array($decoded) ? $decoded : null;
}

function ytdlp_get_streams(string $videoId): ?array
{
    if (!defined('YTDLP_BIN') || YTDLP_BIN === '') {
        return null;
    }

    $args = [
        YTDLP_BIN, '-J', '--no-warnings', '--no-playlist', '--skip-download',
        '--socket-timeout', '15',
        'https://www.youtube.com/watch?v=' . $videoId,
    ];
    if (defined('PROXY_HOST') && PROXY_HOST !== '' && PROXY_PORT > 0) {
        $args[] = '--proxy';
        $args[] = (PROXY_TYPE === CURLPROXY_SOCKS5 ? 'socks5://' : 'http://') . PROXY_HOST . ':' . PROXY_PORT;
    }

    $proc = @proc_open($args, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc)) {
        return null;
    }

    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $out = '';
    $deadline = time() + (defined('YTDLP_TIMEOUT') ? YTDLP_TIMEOUT : 30);
    do {
        $out .= (string)stream_get_contents($pipes[1]);
        $st = proc_get_status($proc);
        if (!$st['running']) {
            break;
        }
        if (time() > $deadline) {
            proc_terminate($proc);
            break;
        }
        usleep(50000);
    } while (true);
    $out .= (string)stream_get_contents($pipes[1]);

    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);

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

    if (empty($j['formats'])) {
        return null;
    }

    $formats   = [];
    $videoOnly = [];
    $audioOnly = null;
    $ua        = 'Mozilla/5.0';

    foreach ($j['formats'] as $f) {
        if (empty($f['url'])) {
            continue;
        }
        $vc   = $f['vcodec'] ?? 'none';
        $ac   = $f['acodec'] ?? 'none';
        $itag = (int)($f['format_id'] ?? 0);
        $len  = (int)($f['filesize'] ?? ($f['filesize_approx'] ?? 0));
        if (!empty($f['http_headers']['User-Agent'])) {
            $ua = $f['http_headers']['User-Agent'];
        }

        if ($itag === 18 && $vc !== 'none' && $ac !== 'none') {
            $formats[18] = [
                'itag'          => 18,
                'url'           => $f['url'],
                'mimeType'      => 'video/mp4; codecs="avc1.42001E, mp4a.40.2"',
                'width'         => (int)($f['width'] ?? 640),
                'height'        => (int)($f['height'] ?? 360),
                'contentLength' => $len,
                'qualityLabel'  => ($f['height'] ?? 360) . 'p',
            ];
            continue;
        }

        if ($ac === 'none' && str_starts_with($vc, 'avc1')) {
            $h = (int)($f['height'] ?? 0);
            if ($h <= 0) {
                continue;
            }
            $cand = [
                'itag'          => $itag,
                'url'           => $f['url'],
                'height'        => $h,
                'width'         => (int)($f['width'] ?? 0),
                'fps'           => (int)($f['fps'] ?? 30),
                'qualityLabel'  => $h . 'p' . (((int)($f['fps'] ?? 30)) >= 50 ? (int)$f['fps'] : ''),
                'contentLength' => $len,
                'bitrate'       => (int)(($f['tbr'] ?? 0) * 1000),
            ];
            $cur = $videoOnly[$h] ?? null;
            if ($cur === null
                || $cand['fps'] > $cur['fps']
                || ($cand['fps'] === $cur['fps'] && $cand['bitrate'] > $cur['bitrate'])) {
                $videoOnly[$h] = $cand;
            }
            continue;
        }

        if ($vc === 'none' && str_starts_with($ac, 'mp4a')) {
            if ((int)($f['audio_channels'] ?? 2) > 2) {
                continue;
            }
            $br   = (int)(($f['tbr'] ?? 0) * 1000);
            $isLC = str_starts_with($ac, 'mp4a.40.2');
            $cand = [
                'itag'          => $itag,
                'url'           => $f['url'],
                'bitrate'       => $br,
                'contentLength' => $len,
                'lc'            => $isLC,
            ];
            $cur = $audioOnly;
            if ($cur === null
                || ($isLC && !$cur['lc'])
                || ($isLC === $cur['lc'] && $br > $cur['bitrate'])) {
                $audioOnly = $cand;
            }
        }
    }

    if (empty($formats) && empty($videoOnly)) {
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

function _igs_cache_read(string $videoId, bool $ignoreTtl = false): ?array
{
    $f = _igs_cache_file($videoId);
    if (!is_file($f)) {
        return null;
    }
    // ссылки googlevideo живут ~6 часов и привязаны к IP; держим заведомо меньше
    $ttl = defined('CACHE_TTL_STREAMS') ? (int)CACHE_TTL_STREAMS : 3 * 3600;
    $ttl = max(300, min($ttl, 2 * 3600));
    if ($ignoreTtl) {
        $ttl = 24 * 3600; // для списка качеств на странице устаревший кэш подходит
    }
    if ((time() - (int)@filemtime($f)) > $ttl) {
        return null;
    }
    $c = json_decode((string)@file_get_contents($f), true);
    if (!is_array($c) || (empty($c['formats']) && empty($c['videoOnly']) && empty($c['hlsUrl']))) {
        return null;
    }
    // JSON превращает числовые ключи в строки - приводим обратно к int, как ждёт остальной код
    foreach (['formats'] as $k) {
        if (!empty($c[$k]) && is_array($c[$k])) {
            $fixed = [];
            foreach ($c[$k] as $kk => $vv) {
                $fixed[(int)$kk] = $vv;
            }
            $c[$k] = $fixed;
        }
    }
    if (!empty($c['videoOnly']) && is_array($c['videoOnly'])) {
        $fixed = [];
        foreach ($c['videoOnly'] as $kk => $vv) {
            $fixed[(int)$kk] = $vv;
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

/** Потоки только из кэша (даже устаревшего, до 24 ч), без сети. Для быстрой отрисовки страницы. */
function innertube_peek_streams(string $videoId): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
        return null;
    }
    return _igs_cache_read($videoId, true);
}

/** Есть ли свежий (в пределах TTL) кэш потоков. */
function innertube_streams_fresh(string $videoId): bool
{
    return preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId) === 1 && _igs_cache_read($videoId) !== null;
}

/**
 * Потоки видео (muxed / video-only / audio-only) с файловым кэшем.
 * $force = true пропускает кэш (нужно, когда ссылка протухла и googlevideo отдал 403).
 */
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

    // пока ждали замок, соседний запрос мог уже всё получить
    $out = null;
    if (!$force) {
        $out = _igs_cache_read($videoId);
    }
    if ($out === null) {
        $out = _igs_fetch($videoId);
        if ($out !== null) {
            _igs_cache_write($videoId, $out);
        }
    }

    if ($lock !== false) {
        flock($lock, LOCK_UN);
        fclose($lock);
        @unlink($lockFile);
    }
    return $out;
}

function _igs_fetch(string $videoId): ?array
{
    $viaYtdlp = ytdlp_get_streams($videoId);
    if ($viaYtdlp !== null && !empty($viaYtdlp['formats'])) {
        return $viaYtdlp;
    }

    $clients = [
        [
            'client'  => [
                'clientName'        => 'ANDROID',
                'clientVersion'     => '20.10.38',
                'androidSdkVersion' => 30,
                'osName'            => 'Android',
                'osVersion'         => '11',
            ],
            'ua'      => 'com.google.android.youtube/20.10.38 (Linux; U; Android 11) gzip',
            'headers' => ['X-YouTube-Client-Name: 3', 'X-YouTube-Client-Version: 20.10.38'],
        ],
        [
            'client'  => [
                'clientName'  => 'IOS',
                'clientVersion' => '20.10.4',
                'deviceMake'  => 'Apple',
                'deviceModel' => 'iPhone16,2',
                'osName'      => 'iPhone',
                'osVersion'   => '18.3.2.22D82',
            ],
            'ua'      => 'com.google.ios.youtube/20.10.4 (iPhone16,2; U; CPU iOS 18_3_2 like Mac OS X;)',
            'headers' => ['X-YouTube-Client-Name: 5', 'X-YouTube-Client-Version: 20.10.4'],
        ],
        [
            'client'  => [
                'clientName'    => 'TVHTML5',
                'clientVersion' => '7.20250312.15.00',
                'platform'      => 'TV',
            ],
            'ua'      => 'Mozilla/5.0 (ChromiumStylePlatform) Cobalt/Version',
            'headers' => ['X-YouTube-Client-Name: 7', 'X-YouTube-Client-Version: 7.20250312.15.00'],
        ],
    ];

    foreach ($clients as $cl) {
        $d = innertube_post_as('player', [
            'videoId'        => $videoId,
            'racyCheckOk'    => true,
            'contentCheckOk' => true,
        ], $cl['client'], array_merge(['User-Agent: ' . $cl['ua']], $cl['headers']));

        if ($d === null) {
            continue;
        }
        if (($d['playabilityStatus']['status'] ?? '') !== 'OK') {
            continue;
        }

        $vd = $d['videoDetails'] ?? [];

        if (!empty($vd['isLive']) && !empty($d['streamingData']['hlsManifestUrl'])) {
            return [
                'title'              => $vd['title'] ?? '',
                'author'             => $vd['author'] ?? '',
                'lengthSeconds'      => 0,
                'keywords'           => $vd['keywords'] ?? [],
                'ua'                 => $cl['ua'],
                'isLive'             => true,
                'hlsUrl'             => $d['streamingData']['hlsManifestUrl'],
                'formats'            => [],
                'videoOnly'          => [],
                'audioOnly'          => null,
                'adaptiveFullAccess' => false,
            ];
        }

        $formats = [];
        foreach ($d['streamingData']['formats'] ?? [] as $f) {
            if (empty($f['url']) || empty($f['itag'])) {
                continue;
            }
            $formats[(int)$f['itag']] = [
                'itag'          => (int)$f['itag'],
                'url'           => $f['url'],
                'mimeType'      => $f['mimeType'] ?? 'video/mp4',
                'width'         => (int)($f['width'] ?? 0),
                'height'        => (int)($f['height'] ?? 0),
                'contentLength' => (int)($f['contentLength'] ?? 0),
                'qualityLabel'  => $f['qualityLabel'] ?? '',
            ];
        }

        $videoOnly = [];
        $audioOnly = null;
        foreach ($d['streamingData']['adaptiveFormats'] ?? [] as $f) {
            if (empty($f['url']) || empty($f['mimeType'])) {
                continue;
            }
            $mime = $f['mimeType'];

            if (str_starts_with($mime, 'video/mp4') && str_contains($mime, 'avc1')) {
                $h   = (int)($f['height'] ?? 0);
                $fps = (int)($f['fps'] ?? 30);
                if ($h <= 0) {
                    continue;
                }
                $cand = [
                    'itag'          => (int)$f['itag'],
                    'url'           => $f['url'],
                    'height'        => $h,
                    'width'         => (int)($f['width'] ?? 0),
                    'fps'           => $fps,
                    'qualityLabel'  => $f['qualityLabel'] ?? ($h . 'p'),
                    'contentLength' => (int)($f['contentLength'] ?? 0),
                    'bitrate'       => (int)($f['bitrate'] ?? 0),
                ];
                $cur = $videoOnly[$h] ?? null;
                if ($cur === null
                    || $cand['fps'] > $cur['fps']
                    || ($cand['fps'] === $cur['fps'] && $cand['bitrate'] > $cur['bitrate'])) {
                    $videoOnly[$h] = $cand;
                }
            } elseif (str_starts_with($mime, 'audio/mp4') && str_contains($mime, 'mp4a')) {
                $br = (int)($f['bitrate'] ?? 0);
                if ($audioOnly === null || $br > $audioOnly['bitrate']) {
                    $audioOnly = [
                        'itag'          => (int)$f['itag'],
                        'url'           => $f['url'],
                        'bitrate'       => $br,
                        'contentLength' => (int)($f['contentLength'] ?? 0),
                    ];
                }
            }
        }
        krsort($videoOnly);

        if (empty($formats) && (empty($videoOnly) || $audioOnly === null)) {
            continue;
        }

        // Раньше здесь был сетевой запрос на ~20 с ради adaptiveFullAccess; поле нигде не читается.
        $adaptiveFullAccess = $audioOnly !== null && !empty($videoOnly);

        return [
            'title'              => $vd['title'] ?? '',
            'author'             => $vd['author'] ?? '',
            'lengthSeconds'      => (int)($vd['lengthSeconds'] ?? 0),
            'keywords'           => $vd['keywords'] ?? [],
            'ua'                 => $cl['ua'],
            'formats'            => $formats,
            'videoOnly'          => $videoOnly,
            'audioOnly'          => $audioOnly,
            'adaptiveFullAccess' => $adaptiveFullAccess,
        ];
    }

    return $viaYtdlp;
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
        if (preg_match('/[\d][\d,\.\s]*/', $cText, $m)) {
            $count = trim($m[0]);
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
        // Публичное число = «если я не лайкнул». likeCountIfLiked даёт +1 от моего лайка.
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
            if ($h <= 0) {
                continue;
            }
            $map[(int)$itag] = [
                'itag'    => (int)$itag,
                'native'  => true,   // готовый muxed-поток: проксируется напрямую, без ffmpeg
                'height'  => $h,
                'width'   => (int)($f['width'] ?? 0),
                'mime'    => $f['mimeType'] ?? 'video/mp4',
                'quality' => $f['qualityLabel'] ?? ($h . 'p'),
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
            $itag = $itagByHeight[(int)$h] ?? (int)($f['itag'] ?? 0);
            if ($itag <= 0) {
                continue;
            }
            if (isset($map[$itag])) {
                continue;
            }
            $map[$itag] = [
                'itag'    => $itag,
                'native'  => false,  // video-only: нужна склейка с аудио через ffmpeg
                'height'  => (int)$h,
                'width'   => (int)($f['width'] ?? 0),
                'mime'    => 'video/mp4',
                'quality' => $f['qualityLabel'] ?? ($h . 'p'),
            ];
        }

        return $map;
    }
}

$__cookieAuth = '';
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

// Если в браузере сменили аккаунт (изменились куки входа), сохранённые в сессии данные старого
// аккаунта (user/account/yt_cookie_user/authuser) больше не верны - сбрасываем их.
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
    // Аккаунт, под которым вы сейчас сидите в браузере (по кукам), важнее старого $GLOBALS['yt_user'] из сессии.
    try {
        $__acct = yt_account_info();
        if (is_array($__acct) and (!is_array($ytUser) or (function_exists('yt_should_auth') and yt_should_auth()))) {
            $ytUser = $__acct;
        }
    } catch (Throwable $__e) {
        error_log('[servermain] yt_account_info failed: ' . $__e->getMessage());
    }
}

// Диагностика только с localhost: ?whoami=1 покажет, откуда взят аккаунт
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
        // InnerTube browse для плейлистов требует префикс "VL" (VLWL, VLLL). С голым "WL"/"LL"
        // ответ пустой - поэтому в блоках Favorites / Watch later / Likes было "No videos".
        $browseId = (strpos($playlistId, 'VL') === 0) ? $playlistId : 'VL' . $playlistId;

        $raw = null;
        // основной путь: куки браузера (тот же, что у подписок/лайков), с учётом выбранного аккаунта
        if (function_exists('yt_should_auth') and yt_should_auth() and function_exists('yt_innertube_authed')) {
            $raw = yt_innertube_authed('browse', array('browseId' => $browseId));
        }
        // запасной путь: старая cookie-сессия в $_SESSION['yt_cookie_jar']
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
                // новая разметка списков YouTube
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

            // кладём детей в обратном порядке, чтобы обход шёл сверху вниз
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
// ?authdebug=1 удалён: он выводил содержимое сессии (данные аккаунта) в открытом виде

$ytGuideWatchLater = array();
$ytGuideLikes = array();
$ytGuideFavorites = array();

if (!empty($ytLoggedIn)) {
    $ytGuideWatchLater = yt_auth_playlist_items('WL', 8);
    $ytGuideLikes = yt_auth_playlist_items('LL', 8);
}