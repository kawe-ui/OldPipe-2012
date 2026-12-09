<?php
// ═══════════════════════════════════════════════════════════════════════════════
//  get_video.php — отдача видеопотока плееру 2012 (Flash / HTML5)
//  /get_video?video_id=XXXXXXXXXXX&itag=18
//
//  Стабильность:
//   • сессия закрывается сразу - параллельные Range-запросы (перемотка) не блокируют друг друга;
//   • потоки берутся из кэша (innertube_get_streams), yt-dlp не запускается на каждую перемотку;
//   • при 403 (протухшая ссылка) поток перезапрашивается без кэша и запрос повторяется;
//   • редиректы googlevideo (3xx) не пробрасываются браузеру;
//   • ошибки не кэшируются браузером (Cache-Control: no-store), успешные ответы - кэшируются;
//   • если запрошенное качество недоступно (нет ffmpeg / склейка упала) - отдаётся
//     лучший готовый muxed-поток вместо ошибки;
//   • поддержка HEAD и Range.
// ═══════════════════════════════════════════════════════════════════════════════

require_once($_SERVER['DOCUMENT_ROOT'] . '/api/servermain.php');

// Не держим блокировку сессии на время стрима.
if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

ignore_user_abort(true);
set_time_limit(0);

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
header('Access-Control-Allow-Headers: Range');
header('Access-Control-Expose-Headers: Content-Length, Content-Range, Accept-Ranges');
header('X-Content-Type-Options: nosniff');
// По умолчанию ничего не кэшируем; для успешных ответов заголовок заменяется ниже.
header('Cache-Control: no-store');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    http_response_code(200);
    exit;
}
$isHead = ($method === 'HEAD');

$video_id = $_GET['video_id'] ?? ($_GET['v'] ?? '');
$itag     = (int)($_GET['itag'] ?? ($_GET['fmt'] ?? 0));

// Запрошенная высота: нужна, чтобы при смене набора itag выбрать БЛИЖАЙШЕЕ качество, а не случайное.
function _gv_itag_height(int $itag): int
{
    static $t = [
        18 => 360, 34 => 360, 43 => 360, 35 => 480, 44 => 480, 22 => 720, 45 => 720,
        37 => 1080, 46 => 1080, 160 => 144, 133 => 240, 134 => 360, 135 => 480,
        136 => 720, 137 => 1080,
    ];
    return $t[$itag] ?? 0;
}
$reqH = (int)($_GET['h'] ?? 0);
if ($reqH <= 0 && $itag > 0) {
    $reqH = _gv_itag_height($itag);
}
$GLOBALS['gv_req_h'] = $reqH;

if (!preg_match('/^[A-Za-z0-9_-]{11}$/', (string)$video_id)) {
    http_response_code(400);
    exit('bad video_id');
}

// ─── Вспомогательные функции ────────────────────────────────────────────────

function _gv_fail(int $code, string $msg): void
{
    if (!headers_sent()) {
        http_response_code($code);
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo $msg;
    exit;
}

/**
 * Ближайший itag к запрошенной высоте. $heights: itag => height.
 * Без запрошенной высоты - лучший не выше 720p. Иначе - наибольший не выше запрошенной,
 * а если таких нет - наименьший из выше. Результат детерминирован.
 */
function _gv_closest_itag(array $heights, int $reqH): ?int
{
    if (!$heights) {
        return null;
    }
    if ($reqH <= 0) {
        $pool = array_filter($heights, static fn($h) => $h <= 720) ?: $heights;
        arsort($pool);
        return (int)array_key_first($pool);
    }
    $below = array_filter($heights, static fn($h) => $h <= $reqH);
    if ($below) {
        arsort($below);
        return (int)array_key_first($below);
    }
    asort($heights);
    return (int)array_key_first($heights);
}

function _gv_pick(?array $streams, int $itag): ?array
{
    $map = yt_quality_map($streams);
    if (empty($map)) {
        return null;
    }
    if ($itag && isset($map[$itag])) {
        return $map[$itag];
    }
    // Без ffmpeg склейка недоступна - выбираем только среди готовых muxed.
    $adaptive = defined('FFMPEG_BIN') && FFMPEG_BIN !== ''
        && defined('PLAYER_ENABLE_ADAPTIVE') && PLAYER_ENABLE_ADAPTIVE;
    $pool = $map;
    if (!$adaptive) {
        $native = array_filter($map, static fn($q) => !empty($q['native']));
        if ($native) {
            $pool = $native;
        }
    }
    $heights = [];
    foreach ($pool as $it => $q) {
        $heights[(int)$it] = (int)($q['height'] ?? 0);
    }
    $best = _gv_closest_itag($heights, (int)($GLOBALS['gv_req_h'] ?? 0));
    return $best !== null ? ($pool[$best] ?? null) : null;
}

// Лучший готовый muxed-формат (видео+аудио в одном файле).
function _gv_best_native_itag(?array $streams): ?int
{
    $best = null;
    $bestH = -1;
    foreach (($streams['formats'] ?? []) as $it => $f) {
        if (empty($f['url'])) {
            continue;
        }
        $h = (int)($f['height'] ?? 0);
        if ($h > $bestH) {
            $bestH = $h;
            $best  = (int)$it;
        }
    }
    return $best;
}

/**
 * Проксирует один upstream-URL клиенту. Возвращает [код upstream, отправлено байт].
 */
function _gv_proxy(array $fmt, string $ua, bool $isHead): array
{
    $range        = $_SERVER['HTTP_RANGE'] ?? '';
    $headersSent  = false;
    $upstreamCode = 0;
    $sent         = 0;

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $fmt['url'],
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => 0,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_BUFFERSIZE     => 256 * 1024,
        CURLOPT_USERAGENT      => $ua,
        CURLOPT_NOBODY         => $isHead,
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headersSent, &$upstreamCode, $fmt) {
            $trim = trim($line);
            if ($trim === '') {
                return strlen($line);
            }
            if (preg_match('#^HTTP/[\d.]+\s+(\d+)#', $trim, $m)) {
                $upstreamCode = (int)$m[1];
                return strlen($line);
            }
            // Промежуточные редиректы и ошибки браузеру не показываем.
            if ($upstreamCode >= 300) {
                return strlen($line);
            }
            if (!$headersSent && $upstreamCode > 0) {
                http_response_code($upstreamCode);
                header('Content-Type: ' . (preg_replace('/;.*$/', '', (string)($fmt['mimeType'] ?? '')) ?: 'video/mp4'));
                header('Accept-Ranges: bytes');
                header('Cache-Control: private, max-age=3600');
                $headersSent = true;
            }
            foreach (['content-length', 'content-range'] as $h) {
                if (stripos($trim, $h . ':') === 0) {
                    header($trim, true);
                }
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => function ($ch, $data) use (&$headersSent, &$upstreamCode, &$sent) {
            if ($upstreamCode >= 300) {
                return strlen($data);
            }
            $headersSent = true;
            echo $data;
            $sent += strlen($data);
            flush();
            return connection_aborted() ? 0 : strlen($data);
        },
    ]);
    // Отвечаем порциями (по умолчанию до 4 МБ): <video> сам докачивает следующие куски.
    // Так PHP-воркер не висит на весь файл, а при перемотке старый запрос быстро освобождается
    // и новый Range-запрос не стоит в очереди за ним (раньше это давало спиннер и «unavailable»).
    if ($range !== '' && preg_match('/bytes=(\d*)-(\d*)/', $range, $m)) {
        $chunk = defined('GV_PROXY_CHUNK') ? (int)GV_PROXY_CHUNK : 4 * 1024 * 1024;
        if ($m[1] === '') {
            $rangeOpt = '-' . $m[2];                       // suffix-range: последние N байт
        } else {
            $rs = (int)$m[1];
            $re = ($m[2] !== '') ? (int)$m[2] : PHP_INT_MAX;
            $re = min($re, $rs + $chunk - 1);
            $rangeOpt = $rs . '-' . $re;
        }
        curl_setopt($ch, CURLOPT_RANGE, $rangeOpt);
    }
    _itube_ssl_opts($ch);
    _itube_proxy_opts($ch);
    curl_exec($ch);
    return [$upstreamCode, $sent];
}

/**
 * Отдаёт готовый muxed-поток. При ошибке/протухшей ссылке перезапрашивает потоки без кэша
 * и повторяет один раз. Завершает скрипт.
 */
function _gv_serve_native(?array $streams, string $video_id, int $itag, string $ua, bool $isHead): void
{
    $pickFmt = static function (?array $st) use ($itag) {
        if ($st === null) {
            return null;
        }
        $f = $st['formats'][$itag] ?? null;
        if ($f === null || empty($f['url'])) {
            $heights = [];
            foreach (($st['formats'] ?? []) as $it => $ff) {
                if (!empty($ff['url'])) {
                    $heights[(int)$it] = (int)($ff['height'] ?? 0);
                }
            }
            $bi = _gv_closest_itag($heights, (int)($GLOBALS['gv_req_h'] ?? 0));
            $f  = $bi !== null ? ($st['formats'][$bi] ?? null) : null;
        }
        return ($f !== null && !empty($f['url'])) ? $f : null;
    };

    $fmt = $pickFmt($streams);
    if ($fmt === null) {
        $streams = innertube_get_streams($video_id, true);
        $fmt     = $pickFmt($streams);
        if ($fmt === null) {
            _gv_fail(404, 'no native muxed url');
        }
    }

    [$code, $sent] = _gv_proxy($fmt, $streams['ua'] ?? $ua, $isHead);

    // Ссылка протухла / отклонена - пробуем ещё раз со свежими потоками (пока ничего не отправили).
    if ($sent === 0 && ($code === 0 || $code >= 400)) {
        $fresh = innertube_get_streams($video_id, true);
        $fmt2  = $pickFmt($fresh);
        if ($fmt2 !== null) {
            [$code, $sent] = _gv_proxy($fmt2, $fresh['ua'] ?? $ua, $isHead);
        }
    }

    if ($sent === 0 && !$isHead && ($code === 0 || $code >= 400)) {
        _gv_fail(502, 'upstream error ' . $code);
    }
    exit;
}

// ─── Выбор формата ──────────────────────────────────────────────────────────

$streams = innertube_get_streams($video_id);
$q       = _gv_pick($streams, $itag);
if ($q === null) {
    $streams = innertube_get_streams($video_id, true);
    $q       = _gv_pick($streams, $itag);
}
if ($q === null) {
    _gv_fail(404, 'no stream');
}

$ua = $streams['ua'] ?? 'Mozilla/5.0';

$q['itag'] = (int)($q['itag'] ?? $itag);
$hasFfmpeg = defined('FFMPEG_BIN') && FFMPEG_BIN !== '';
$adaptiveOk = $hasFfmpeg && defined('PLAYER_ENABLE_ADAPTIVE') && PLAYER_ENABLE_ADAPTIVE;

// Готовый muxed-формат?
$isNative = !empty($q['native']) || isset($streams['formats'][$q['itag']]);

while (ob_get_level() > 0) {
    ob_end_clean();
}

// Adaptive недоступен (нет ffmpeg или выключен) - отдаём лучший muxed.
if (!$isNative && !$adaptiveOk) {
    _gv_serve_native($streams, $video_id, $itag, $ua, $isHead);
}

// ─── 1. Нативный muxed (обычно itag 18) ─────────────────────────────────────
if ($isNative) {
    _gv_serve_native($streams, $video_id, $q['itag'], $ua, $isHead);
}

// ─── 2. Склейка ffmpeg (только если явно включено PLAYER_ENABLE_ADAPTIVE) ───
$vUrl = $streams['videoOnly'][$q['height']]['url'] ?? '';
$aUrl = $streams['audioOnly']['url'] ?? '';
if ($vUrl === '' || $aUrl === '') {
    _gv_serve_native($streams, $video_id, $itag, $ua, $isHead);
}

define('GV_CHUNK', 1048576);

function _gv_download_chunked(string $url, string $ua, string $dest, int $clen): bool
{
    $fp = @fopen($dest, 'wb');
    if ($fp === false) {
        return false;
    }

    $pos = 0;
    while ($clen === 0 || $pos < $clen) {
        $end = $pos + GV_CHUNK - 1;
        if ($clen > 0 && $end > $clen - 1) {
            $end = $clen - 1;
        }

        $ok = false;
        for ($try = 0; $try < 3 && !$ok; $try++) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RANGE          => $pos . '-' . $end,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT        => 60,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_USERAGENT      => $ua,
            ]);
            _itube_ssl_opts($ch);
            _itube_proxy_opts($ch);
            $body = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if (($code === 206 || $code === 200) && is_string($body) && $body !== '') {
                fwrite($fp, $body);
                $pos += strlen($body);
                $ok   = true;
            } elseif ($try < 2) {
                usleep(300000);
            }
        }
        if (!$ok) {
            fclose($fp);
            @unlink($dest);
            return false;
        }
        if ($clen === 0) {
            break;
        }
    }
    fclose($fp);
    return filesize($dest) > 0;
}

function _gv_prune_cache(): void
{
    $files = glob(CACHE_DIR . '/mux_*.mp4') ?: [];
    if (empty($files)) {
        return;
    }

    $total = 0;
    $list  = [];
    foreach ($files as $f) {
        $sz = @filesize($f);
        if ($sz === false) {
            continue;
        }
        $list[] = ['f' => $f, 'sz' => $sz, 't' => @filemtime($f) ?: 0];
        $total += $sz;
    }

    $maxMb = defined('FFMPEG_CACHE_MAX_MB') ? (int)FFMPEG_CACHE_MAX_MB : 2048;
    $limit = $maxMb * 1024 * 1024;
    if ($total <= $limit) {
        return;
    }

    usort($list, fn($a, $b) => $a['t'] <=> $b['t']);
    foreach ($list as $e) {
        if ($total <= $limit) {
            break;
        }
        if (@unlink($e['f'])) {
            $total -= $e['sz'];
        }
    }
}

$cacheName = CACHE_DIR . '/mux_' . $video_id . '_' . $q['itag'] . '.mp4';
$lockName  = $cacheName . '.lock';

if (!is_file($cacheName)) {
    $lock = @fopen($lockName, 'c');
    if ($lock === false) {
        _gv_serve_native($streams, $video_id, $itag, $ua, $isHead);
    }
    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        _gv_serve_native($streams, $video_id, $itag, $ua, $isHead);
    }

    if (!is_file($cacheName)) {
        $vTmp = $cacheName . '.v';
        $aTmp = $cacheName . '.a';
        $tmp  = $cacheName . '.part';

        $vLen = (int)($streams['videoOnly'][$q['height']]['contentLength'] ?? 0);
        $aLen = (int)($streams['audioOnly']['contentLength'] ?? 0);

        $okV = _gv_download_chunked($vUrl, $ua, $vTmp, $vLen);
        $okA = $okV && _gv_download_chunked($aUrl, $ua, $aTmp, $aLen);

        if (!$okV || !$okA) {
            @unlink($vTmp);
            @unlink($aTmp);
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($lockName);
            _gv_serve_native($streams, $video_id, $itag, $ua, $isHead);
        }

        $args = [
            FFMPEG_BIN, '-loglevel', 'error', '-y',
            '-i', $vTmp, '-i', $aTmp,
            '-map', '0:v:0', '-map', '1:a:0',
            '-c', 'copy', '-movflags', '+faststart',
            '-f', 'mp4', $tmp,
        ];
        $proc = proc_open($args, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        $err = '';
        $rc  = -1;
        if (is_resource($proc)) {
            fclose($pipes[1]);
            $err = (string)stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            $rc  = proc_close($proc);
        }
        @unlink($vTmp);
        @unlink($aTmp);

        if ($rc !== 0 || !is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($lockName);
            _gv_serve_native($streams, $video_id, $itag, $ua, $isHead);
        }
        @rename($tmp, $cacheName);
        _gv_prune_cache();
    }
    flock($lock, LOCK_UN);
    fclose($lock);
    @unlink($lockName);
}

@touch($cacheName);

$size  = filesize($cacheName);
$start = 0;
$end   = $size - 1;
$range = $_SERVER['HTTP_RANGE'] ?? '';

header('Content-Type: video/mp4');
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=3600');

if ($range !== '' && preg_match('/bytes=(\d*)-(\d*)/', $range, $m)) {
    if ($m[1] === '' && $m[2] !== '') {
        // suffix-range: последние N байт
        $start = max(0, $size - (int)$m[2]);
    } else {
        if ($m[1] !== '') {
            $start = (int)$m[1];
        }
        if ($m[2] !== '') {
            $end = (int)$m[2];
        }
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header("Content-Range: bytes */{$size}");
        header('Cache-Control: no-store');
        exit;
    }
    $end = min($end, $size - 1);
    http_response_code(206);
    header("Content-Range: bytes {$start}-{$end}/{$size}");
}
header('Content-Length: ' . ($end - $start + 1));

if ($isHead) {
    exit;
}

$fp = fopen($cacheName, 'rb');
fseek($fp, $start);
$left = $end - $start + 1;
while ($left > 0 && !feof($fp)) {
    $chunk = fread($fp, min(65536, $left));
    if ($chunk === false) {
        break;
    }
    echo $chunk;
    flush();
    $left -= strlen($chunk);
    if (connection_aborted()) {
        break;
    }
}
fclose($fp);