<?php
declare(strict_types=1);

require_once __DIR__ . '/config.inc.php';

$__cookieAuth = __DIR__ . '/cookie_auth.inc.php';
if (is_file($__cookieAuth)) {
    require_once $__cookieAuth;
}

$__bootstrap = __DIR__ . '/bootstrap.php';
if (!is_file($__bootstrap) && !empty($_SERVER['DOCUMENT_ROOT'])) {
    $__bootstrap = $_SERVER['DOCUMENT_ROOT'] . '/includes/bootstrap.php';
}
if (is_file($__bootstrap)) {
    require_once $__bootstrap;
}

require_once __DIR__ . '/auth_bridge.inc.php';

function yt_primary_sapisid(): string {
    if (function_exists('yt_bridge_jar')) {
        $jar = yt_bridge_jar();
        if (function_exists('yt_jar_sapisid')) {
            $val = yt_jar_sapisid($jar);
            if ($val !== '') return $val;
        }
        $val = (string)($jar['SAPISID'] ?? ($jar['__Secure-3PAPISID'] ?? ($jar['__Secure-1PAPISID'] ?? '')));
        if ($val !== '') return $val;
    }
    return (string)($_COOKIE['SAPISID'] ?? ($_COOKIE['__Secure-3PAPISID'] ?? ($_COOKIE['__Secure-1PAPISID'] ?? '')));
}

function yt_session_token(): string {
    $token = $_SESSION['csrf_token'] ?? null;
    if (is_string($token) && $token !== '') return $token;

    if (!yt_session_start()) return '';
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
    return $_SESSION['csrf_token'];
}

function yt_request_has_same_origin(): bool {
    $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin === '' || strtolower($origin) === 'null') return true;

    $originParts = parse_url($origin);
    if (!is_array($originParts) || empty($originParts['host'])) {
        return false;
    }

    $originHost = strtolower((string)$originParts['host']);
    if ($originHost === 'www.youtube.com' || $originHost === 'youtube.com') {
        return true;
    }

    $requestHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($requestHost === '') return false;

    $requestHostName = strtolower((string)(parse_url('http://' . $requestHost, PHP_URL_HOST) ?? $requestHost));
    $localHosts = ['127.0.0.1', 'localhost', '::1'];

    if (in_array($originHost, $localHosts, true) && in_array($requestHostName, $localHosts, true)) {
        return true;
    }

    $originPort  = (int)($originParts['port'] ?? ((strtolower((string)($originParts['scheme'] ?? 'http')) === 'https') ? 443 : 80));
    $requestPort = (int)(parse_url('http://' . $requestHost, PHP_URL_PORT) ?? 80);

    return $originHost === $requestHostName && $originPort === $requestPort;
}

function yt_session_token_valid(mixed $token): bool {
    $started  = yt_session_start();
    $expected = $started ? ($_SESSION['csrf_token'] ?? null) : null;
    $match    = is_string($expected) && is_string($token) && hash_equals($expected, $token);

    if ($match) {
        if (!yt_request_has_same_origin()) {
            error_log('[csrf] rejected request with a mismatched Origin header.');
            return false;
        }
        return true;
    }

    error_log(sprintf(
        '[csrf] reject: started=%s recvLen=%s expLen=%s origin=%s host=%s',
        $started ? '1' : '0',
        is_string($token) ? (string)strlen($token) : 'null',
        is_string($expected) ? (string)strlen($expected) : 'null',
        $_SERVER['HTTP_ORIGIN'] ?? '-',
        $_SERVER['HTTP_HOST'] ?? '-'
    ));
    return false;
}

function yt_valid_video_id(string $videoId): bool {
    return (bool)preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId);
}

function yt_valid_channel_id(string $channelId): bool {
    return (bool)preg_match('/^UC[A-Za-z0-9_-]{22}$/', $channelId);
}

/** Последняя ошибка InnerTube (для диагностики): ['endpoint'=>, 'http'=>, 'body'=>] */
function yt_innertube_last_error(): array {
    return $GLOBALS['__yt_innertube_last_error'] ?? [];
}

function yt_innertube_authed(string $endpoint, array $payload): ?array {
    $GLOBALS['__yt_innertube_last_error'] = [];
    $authHeaders = function_exists('yt_auth_headers') ? yt_auth_headers() : [];
    if ($authHeaders === []) {
        $GLOBALS['__yt_innertube_last_error'] = [
            'endpoint' => $endpoint,
            'http' => 0,
            'body' => 'No usable YouTube cookie credentials in this request',
        ];
        return null;
    }

    $base = _yt_innertube_const('INNERTUBE_BASE_URL', 'https://www.youtube.com/youtubei/v1/');
    $key  = _yt_innertube_const('INNERTUBE_API_KEY', 'AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8');
    $ver  = _yt_innertube_const('INNERTUBE_CLIENT_VER', '2.20260709.01.00');

    $authUser = function_exists('yt_goog_authuser') ? yt_goog_authuser() : '0';

    if (!isset($payload['context'])) {
        $payload['context'] = [
            'client' => ['clientName' => 'WEB', 'clientVersion' => $ver, 'hl' => 'en', 'gl' => 'US'],
        ];
    } elseif (!isset($payload['context']['client'])) {
        $payload['context']['client'] = ['clientName' => 'WEB', 'clientVersion' => $ver, 'hl' => 'en', 'gl' => 'US'];
    }

    $url = $base . ltrim($endpoint, '/') . '?key=' . rawurlencode($key) . '&prettyPrint=false';
    try {
        $ch = yt_curl_init_secure($url, 'www.youtube.com');
    } catch (Throwable $e) {
        $GLOBALS['__yt_innertube_last_error'] = [
            'endpoint' => $endpoint,
            'http' => 0,
            'body' => 'Upstream transport initialization failed: ' . $e->getMessage(),
        ];
        return null;
    }

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT        => 4,
        CURLOPT_HTTPHEADER     => array_merge($authHeaders, [
            'Content-Type: application/json',
            'X-YouTube-Client-Name: 1',
            'X-YouTube-Client-Version: ' . $ver,
            'Referer: ' . YT_AUTH_ORIGIN . '/',
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
        ]),
    ]);

    if (function_exists('yt_curl_ssl_opts')) yt_curl_ssl_opts($ch);
    if (function_exists('yt_curl_proxy_opts')) yt_curl_proxy_opts($ch);

    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlErr = $res === false ? curl_error($ch) : '';

    if ($res === false || $code < 200 || $code >= 300) {
        $snippet = $res === false ? ('curl: ' . $curlErr) : 'YouTube returned an error response; response body omitted.';
        $GLOBALS['__yt_innertube_last_error'] = ['endpoint' => $endpoint, 'http' => $code, 'body' => $snippet];
        error_log('[yt-actions] InnerTube ' . $endpoint . ' failed: HTTP ' . $code . ' authuser=' . $authUser . ' ' . $snippet);
        return null;
    }

    $decoded = json_decode((string)$res, true);
    if (!is_array($decoded)) return [];

    if (isset($decoded['status']) && is_string($decoded['status']) && stripos($decoded['status'], 'FAIL') !== false) {
        $snippet = 'YouTube returned a failure status; response body omitted.';
        $GLOBALS['__yt_innertube_last_error'] = ['endpoint' => $endpoint, 'http' => $code, 'body' => $snippet];
        error_log('[yt-actions] InnerTube ' . $endpoint . ' status=' . $decoded['status'] . ' body=' . $snippet);
        return null;
    }

    return $decoded;
}

function yt_action_rate(string $videoId, string $rating): bool {
    if (!yt_valid_video_id($videoId) || !in_array($rating, ['like', 'dislike', 'none'], true)) {
        return false;
    }
    if (!yt_should_auth()) {
        return false;
    }

    $endpoint = [
        'like'    => 'like/like',
        'dislike' => 'like/dislike',
        'none'    => 'like/removelike',
    ][$rating];

    $result = yt_innertube_authed($endpoint, [
        'target' => ['videoId' => $videoId],
    ]);

    if ($result === null) {
        error_log('[yt-actions] Video rating request failed for ' . $videoId . ' (' . $rating . ').');
        return false;
    }

    if (!yt_rating_cache_set($videoId, $rating)) {
        error_log('[yt-actions] Rating succeeded upstream, but local cache write failed for ' . $videoId . '.');
    }

    return true;
}

function yt_rating_identity_key(): string {
    $sap = yt_primary_sapisid();
    if ($sap !== '') {
        return 'sap:' . $sap;
    }

    $authUser = function_exists('yt_goog_authuser') ? (string)yt_goog_authuser() : '0';
    $accId = '';
    if (!empty($_SESSION['yt_channel_id']) && is_string($_SESSION['yt_channel_id'])) {
        $accId = $_SESSION['yt_channel_id'];
    } elseif (!empty($_SESSION['user_id'])) {
        $accId = (string)$_SESSION['user_id'];
    } elseif (function_exists('yt_account_info')) {
        try {
            $acc = yt_account_info();
            if (is_array($acc)) {
                $accId = (string)($acc['channelId'] ?? $acc['channel_id'] ?? $acc['id'] ?? '');
            }
        } catch (Throwable $e) {}
    }

    if ($accId !== '') {
        return 'u:' . $authUser . '|acc:' . $accId;
    }

    if (session_status() === PHP_SESSION_NONE && function_exists('yt_session_start')) {
        @yt_session_start();
    }
    $sid = session_id();
    if ($sid === '' && !empty($_COOKIE[session_name()])) {
        $sid = (string)$_COOKIE[session_name()];
    }
    return 'u:' . $authUser . '|s:' . $sid;
}

function yt_rating_cache_dir(): string {
    static $dir = null;
    if ($dir !== null && is_dir($dir) && is_writable($dir)) {
        return $dir;
    }

    $candidates = [];
    if (defined('CACHE_DIR') && (string)CACHE_DIR !== '') {
        $candidates[] = rtrim((string)CACHE_DIR, '/\\');
    }
    $candidates[] = rtrim(sys_get_temp_dir(), '/\\');

    foreach ($candidates as $c) {
        if (!is_dir($c)) {
            @mkdir($c, 0775, true);
        }
        if (is_dir($c) && is_writable($c)) {
            return $dir = $c;
        }
    }

    error_log('[yt-actions] no writable cache dir for ratings; tried: ' . implode(', ', $candidates));
    return $dir = rtrim(sys_get_temp_dir(), '/\\');
}

function yt_rating_cache_file(string $videoId): string {
    $authUser = function_exists('yt_goog_authuser') ? yt_goog_authuser() : '0';
    $key = substr(hash('sha256', yt_rating_identity_key() . '|' . $authUser), 0, 20);
    return yt_rating_cache_dir() . '/rating_' . $key . '_' . $videoId . '.json';
}

const YT_RATING_COOKIE_MAX = 40;
const YT_RATING_COOKIE_TTL = 30 * 86400;

function yt_rating_cookie_name(): string {
    return 'yt_rt_' . substr(hash('sha256', yt_rating_identity_key()), 0, 10);
}

/** @return array<string,array{r:string,t:int}> */
function yt_rating_cookie_read(): array {
    $raw = $_COOKIE[yt_rating_cookie_name()] ?? '';
    if (!is_string($raw) || $raw === '') return [];
    $map = ['l' => 'like', 'd' => 'dislike', 'n' => 'none'];
    $out = [];
    foreach (explode('|', $raw) as $item) {
        $p = explode(':', $item);
        if (count($p) !== 3) continue;
        [$id, $c, $ts] = $p;
        if (!yt_valid_video_id($id) || !isset($map[$c]) || !ctype_digit($ts)) continue;
        if (!isset($out[$id])) $out[$id] = ['r' => $map[$c], 't' => (int)$ts];
    }
    return $out;
}

function yt_rating_cookie_set(string $videoId, string $rating): bool {
    if (!yt_valid_video_id($videoId)) return false;
    $code = ['like' => 'l', 'dislike' => 'd', 'none' => 'n'][$rating] ?? null;
    if ($code === null) return false;

    $map = yt_rating_cookie_read();
    unset($map[$videoId]);
    $map = [$videoId => ['r' => $rating, 't' => time()]] + $map;
    $map = array_slice($map, 0, YT_RATING_COOKIE_MAX, true);

    $inv = ['like' => 'l', 'dislike' => 'd', 'none' => 'n'];
    $parts = [];
    foreach ($map as $id => $e) {
        $parts[] = $id . ':' . $inv[$e['r']] . ':' . $e['t'];
    }
    $value = implode('|', $parts);

    $name = yt_rating_cookie_name();
    $_COOKIE[$name] = $value;
    if (headers_sent()) return true;

    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || str_contains(strtolower((string)($_SERVER['HTTP_HOST'] ?? '')), 'youtube.com');

    return setcookie($name, $value, [
        'expires'  => time() + YT_RATING_COOKIE_TTL,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** @return array{r:string,t:int}|null */
function yt_rating_cache_get(string $videoId): ?array {
    if (!yt_valid_video_id($videoId) || !yt_should_auth()) return null;

    $best = null;

    $f = yt_rating_cache_file($videoId);
    if (is_file($f)) {
        $d = json_decode((string)@file_get_contents($f), true);
        if (is_array($d) && in_array($d['r'] ?? '', ['like', 'dislike', 'none'], true)) {
            $best = ['r' => (string)$d['r'], 't' => (int)($d['t'] ?? 0)];
        }
    }

    $ck = yt_rating_cookie_read()[$videoId] ?? null;
    if ($ck !== null && ($best === null || $ck['t'] >= $best['t'])) {
        $best = $ck;
    }

    if ($best === null || $best['t'] <= 0 || (time() - $best['t']) > 30 * 86400) return null;
    return $best;
}

function yt_rating_cache_set(string $videoId, ?string $rating): bool {
    if (!yt_valid_video_id($videoId) || !yt_should_auth()) return false;
    $normalized = ($rating === null || $rating === '') ? 'none' : $rating;
    if (!in_array($normalized, ['like', 'dislike', 'none'], true)) return false;

    $payload = json_encode(['r' => $normalized, 't' => time()], JSON_UNESCAPED_SLASHES);
    $written = false;
    if ($payload !== false) {
        $file = yt_rating_cache_file($videoId);
        $res = @file_put_contents($file, $payload, LOCK_EX);
        $written = ($res !== false);
        if (!$written) {
            error_log('[yt-actions] rating cache write FAILED: ' . $file);
        }
    }
    $cookieOk = yt_rating_cookie_set($videoId, $normalized);

    return $written || $cookieOk;
}

function yt_normalize_like_status(string $st): string {
    $st = strtoupper(trim($st));
    if ($st === 'LIKE' || $st === 'LIKED')       return 'like';
    if ($st === 'DISLIKE' || $st === 'DISLIKED') return 'dislike';
    return 'none';
}

function yt_find_key_value(array $node, string $key, int $depth = 0): mixed {
    if ($depth > 30) return null;
    if (isset($node[$key]) && is_string($node[$key])) return $node[$key];
    foreach ($node as $v) {
        if (is_array($v)) {
            $r = yt_find_key_value($v, $key, $depth + 1);
            if ($r !== null) return $r;
        }
    }
    return null;
}

function yt_find_bool_value(array $node, string $key, int $depth = 0): ?bool {
    if ($depth > 30) return null;
    if (array_key_exists($key, $node) && is_bool($node[$key])) return $node[$key];
    foreach ($node as $v) {
        if (is_array($v)) {
            $r = yt_find_bool_value($v, $key, $depth + 1);
            if ($r !== null) return $r;
        }
    }
    return null;
}

function yt_entity_key_has_video(string $key, string $videoId): bool {
    if ($key === '' || $videoId === '') return false;
    if (str_contains($key, $videoId)) return true;
    $variants = [$key, rawurldecode($key)];
    foreach ($variants as $k) {
        $b = strtr($k, '-_', '+/');
        $b .= str_repeat('=', (4 - strlen($b) % 4) % 4);
        $raw = base64_decode($b, true);
        if (is_string($raw) && str_contains($raw, $videoId)) return true;
    }
    return false;
}

function yt_get_video_rating_live(string $videoId): ?string {
    if (!yt_should_auth()) return null;

    $data = yt_innertube_authed('next', ['videoId' => $videoId]);
    if (!is_array($data)) return null;

    $entities = [];
    foreach (($data['frameworkUpdates']['entityBatchUpdate']['mutations'] ?? []) as $m) {
        $le = $m['payload']['likeStatusEntity'] ?? null;
        if (is_array($le) && isset($le['likeStatus'])) {
            $statusVal = (string)$le['likeStatus'];
            if (isset($le['key']))      $entities[(string)$le['key']] = $statusVal;
            if (isset($m['entityKey'])) $entities[(string)$m['entityKey']] = $statusVal;
        }
    }

    foreach ($entities as $ek => $ev) {
        if (yt_entity_key_has_video((string)$ek, $videoId)) {
            return yt_normalize_like_status((string)$ev);
        }
    }

    $queue = [$data];
    $head = 0;
    $n = 0;
    while ($head < count($queue) && $n < 35000) {
        $node = $queue[$head++];
        $n++;
        if (!is_array($node)) continue;

        if (isset($node['likeButtonViewModel']) && is_array($node['likeButtonViewModel'])) {
            $lb = $node['likeButtonViewModel'];
            $st = $lb['likeStatusEntity']['likeStatus'] ?? ($lb['likeStatus'] ?? null);
            if (!is_string($st) && isset($lb['likeStatusEntityKey'], $entities[(string)$lb['likeStatusEntityKey']])) {
                $st = $entities[(string)$lb['likeStatusEntityKey']];
            }
            if (is_string($st)) return yt_normalize_like_status($st);
        }

        if (isset($node['segmentedLikeDislikeButtonViewModel']) && is_array($node['segmentedLikeDislikeButtonViewModel'])) {
            $sgVm = $node['segmentedLikeDislikeButtonViewModel'];
            $likeKey = $sgVm['likeButtonViewModel']['likeButtonViewModel']['likeStatusEntityKey'] ?? null;
            if (is_string($likeKey) && isset($entities[$likeKey])) {
                return yt_normalize_like_status($entities[$likeKey]);
            }
            $lTog = yt_find_bool_value($sgVm['likeButtonViewModel'] ?? [], 'isToggled');
            $dTog = yt_find_bool_value($sgVm['dislikeButtonViewModel'] ?? [], 'isToggled');
            if ($lTog === true) return 'like';
            if ($dTog === true) return 'dislike';
            if ($lTog === false && $dTog === false) return 'none';
        }

        if (isset($node['segmentedLikeDislikeButtonRenderer']) && is_array($node['segmentedLikeDislikeButtonRenderer'])) {
            $sg = $node['segmentedLikeDislikeButtonRenderer'];
            $lt = $sg['likeButton']['toggleButtonRenderer'] ?? null;
            $dt = $sg['dislikeButton']['toggleButtonRenderer'] ?? null;
            if (is_array($lt) || is_array($dt)) {
                if (!empty($lt['isToggled'])) return 'like';
                if (!empty($dt['isToggled'])) return 'dislike';
                return 'none';
            }
        }

        if (isset($node['videoPrimaryInfoRenderer']) && is_array($node['videoPrimaryInfoRenderer'])) {
            $st = yt_find_key_value($node['videoPrimaryInfoRenderer'], 'likeStatus');
            if (is_string($st)) return yt_normalize_like_status($st);
        }

        foreach ($node as $v) {
            if (is_array($v)) $queue[] = $v;
        }
    }

    error_log('[yt-rating] live parse failed v=' . $videoId . ' entities=' . count($entities));
    return null;
}

function yt_get_video_rating_counts(string $videoId): ?array {
    if (!yt_valid_video_id($videoId)) return null;

    $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'yt_likecnt_' . $videoId . '.json';
    if (is_file($cacheFile) && (time() - (int)@filemtime($cacheFile)) < 60) {
        $c = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($c) && array_key_exists('likes_if_none', $c)) return $c;
    }

    $data = yt_innertube_authed('next', ['videoId' => $videoId]);
    if (!is_array($data)) return null;

    $toInt = static function ($v): ?int {
        if (is_int($v)) return $v >= 0 ? $v : null;
        if (is_string($v) && preg_match('/^\d{1,12}$/', $v)) return (int)$v;
        return null;
    };

    $candidates = [];
    foreach (($data['frameworkUpdates']['entityBatchUpdate']['mutations'] ?? []) as $m) {
        $e = $m['payload']['likeCountEntity'] ?? null;
        if (!is_array($e)) continue;
        $key = (string)($e['key'] ?? ($m['entityKey'] ?? ''));
        $candidates[] = [$key, $e];
    }

    $entity = null;
    foreach ($candidates as [$key, $e]) {
        if ($key !== '' && yt_entity_key_has_video($key, $videoId)) { $entity = $e; break; }
    }
    if ($entity === null && count($candidates) === 1) $entity = $candidates[0][1];

    $ifLike = $ifNone = $ifDis = null;
    if (is_array($entity)) {
        $ifLike = $toInt($entity['likeCountIfLikedNumber'] ?? null);
        $ifNone = $toInt($entity['likeCountIfIndifferentNumber'] ?? null);
        $ifDis  = $toInt($entity['likeCountIfDislikedNumber'] ?? null);
    }

    if ($ifNone === null && $ifLike === null) {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        if (preg_match('/like this video along with ([\d,\.\s]+) other people/i', $json, $mm)) {
            $n = (int)preg_replace('/\D/', '', $mm[1]);
            $ifNone = $n;
        } elseif (preg_match('/You and ([\d,\.\s]+) other people like this video/i', $json, $mm)) {
            $n = (int)preg_replace('/\D/', '', $mm[1]);
            $ifLike = $n + 1;
        }
    }

    if ($ifNone === null && $ifLike !== null) $ifNone = max(0, $ifLike - 1);
    if ($ifLike === null && $ifNone !== null) $ifLike = $ifNone + 1;
    if ($ifDis  === null && $ifNone !== null) $ifDis  = $ifNone;
    if ($ifNone === null) {
        error_log('[yt-rating] likeCountEntity not found v=' . $videoId . ' candidates=' . count($candidates));
        return null;
    }

    $out = ['likes_if_like' => $ifLike, 'likes_if_none' => $ifNone, 'likes_if_dislike' => $ifDis];
    @file_put_contents($cacheFile, json_encode($out), LOCK_EX);
    return $out;
}

function yt_get_video_rating(string $videoId): ?string {
    if (!yt_valid_video_id($videoId) || !yt_should_auth()) {
        return null;
    }

    $cached = yt_rating_cache_get($videoId);
    $toVal = static function (?string $r): ?string {
        return ($r === 'like' || $r === 'dislike') ? $r : null;
    };

    if ($cached !== null && (time() - (int)$cached['t']) < 600) {
        return $toVal($cached['r']);
    }

    $live = yt_get_video_rating_live($videoId);
    if ($live === 'like' || $live === 'dislike' || $live === 'none') {
        yt_rating_cache_set($videoId, $live);
        return $toVal($live);
    }

    return $cached !== null ? $toVal($cached['r']) : null;
}

function yt_action_subscribe(string $channelId): bool {
    if (!yt_valid_channel_id($channelId) || !yt_should_auth()) return false;

    $result = yt_innertube_authed('subscription/subscribe', [
        'channelIds' => [$channelId],
        'params' => 'EgIIAhgA',
    ]);
    $ok = ($result !== null);

    if ($ok && function_exists('yt_sub_cache_update')) yt_sub_cache_update($channelId, true);
    return $ok;
}

function yt_action_unsubscribe(string $channelId): bool {
    if (!yt_valid_channel_id($channelId) || !yt_should_auth()) return false;

    $result = yt_innertube_authed('subscription/unsubscribe', [
        'channelIds' => [$channelId],
        'params' => 'CgIIAhgA',
    ]);
    $ok = ($result !== null);

    if ($ok && function_exists('yt_sub_cache_update')) yt_sub_cache_update($channelId, false);
    return $ok;
}

function yt_action_is_subscribed(string $channelId): bool {
    if (!yt_valid_channel_id($channelId)) return false;
    return function_exists('yt_is_subscribed') && yt_is_subscribed('', $channelId);
}

function yt_get_addto_playlists(string $videoId = '', bool $excludeWatchLater = true): array {
    if (!yt_should_auth()) return [];
    if ($videoId === '' || !yt_valid_video_id($videoId)) return [];

    $playlists = [];

    $ttl = 300;
    $cacheKey = 'yt_addto_' . substr(hash('sha256', $videoId . '|' . var_export($excludeWatchLater, true)), 0, 20);
    $cacheDir = defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir();
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0777, true);
    $cacheFile = $cacheDir . '/' . $cacheKey . '.json';
    if (is_file($cacheFile) && (time() - @filemtime($cacheFile)) < $ttl) {
        $cached = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($cached)) return $cached;
    }

    $res = yt_innertube_authed('playlist/get_add_to_playlist', [
        'videoIds'          => [$videoId],
        'excludeWatchLater' => $excludeWatchLater,
    ]);
    if (is_array($res)) {
        $walk = function ($node) use (&$walk, &$playlists, $excludeWatchLater): void {
            if (!is_array($node)) return;

            if (isset($node['playlistAddToOptionRenderer']) && is_array($node['playlistAddToOptionRenderer'])) {
                $r  = $node['playlistAddToOptionRenderer'];
                $id = (string)($r['playlistId'] ?? '');
                if ($id === '') return;
                if ($excludeWatchLater && $id === 'WL') return;

                $title = '';
                if (isset($r['title']['simpleText'])) {
                    $title = (string)$r['title']['simpleText'];
                } elseif (isset($r['title']['runs']) && is_array($r['title']['runs'])) {
                    foreach ($r['title']['runs'] as $run) {
                        $title .= $run['text'] ?? '';
                    }
                }
                if ($title === '' && isset($r['accessibility']['accessibilityData']['label'])) {
                    $title = (string)$r['accessibility']['accessibilityData']['label'];
                }

                $privacy = strtoupper((string)($r['privacy'] ?? $r['privacyStatus'] ?? 'PRIVATE'));
                if (!in_array($privacy, ['PUBLIC', 'UNLISTED', 'PRIVATE'], true)) {
                    $privacy = 'PRIVATE';
                }

                $raw = (string)($r['containsSelectedVideos'] ?? '');
                $contains = ($raw === 'ALL');

                $count = null;
                if (isset($r['videosCount'])) {
                    $count = (int)$r['videosCount'];
                } elseif (isset($r['videoCount'])) {
                    $count = (int)$r['videoCount'];
                }

                $playlists[] = [
                    'id'       => $id,
                    'title'    => $title !== '' ? $title : $id,
                    'privacy'  => $privacy,
                    'count'    => $count,
                    'contains' => $contains,
                ];
                return;
            }

            if (isset($node['addToPlaylistRenderer'])) {
                $walk($node['addToPlaylistRenderer']);
                return;
            }
            if (isset($node['playlistAddToOption']) && is_array($node['playlistAddToOption'])) {
                $walk(['playlistAddToOptionRenderer' => $node['playlistAddToOption']]);
                return;
            }

            foreach ($node as $v) {
                $walk($v);
            }
        };
        $walk($res);
    }

    $seen = [];
    $out  = [];
    foreach ($playlists as $pl) {
        if (isset($seen[$pl['id']])) continue;
        $seen[$pl['id']] = true;
        $out[] = $pl;
    }
    if ($out !== []) {
        @file_put_contents($cacheFile, json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
    return $out;
}

function yt_addto_cache_clear(string $videoId): void {
    if ($videoId === '' || !yt_valid_video_id($videoId)) return;
    $cacheDir = defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir();
    foreach ([true, false] as $excl) {
        $key = 'yt_addto_' . substr(hash('sha256', $videoId . '|' . var_export($excl, true)), 0, 20);
        $file = $cacheDir . '/' . $key . '.json';
        if (is_file($file)) @unlink($file);
    }
}

function yt_video_in_watch_later(string $videoId): bool {
    if (!yt_should_auth() || !yt_valid_video_id($videoId)) return false;
    $list = yt_get_addto_playlists($videoId, false);
    foreach ($list as $pl) {
        if (($pl['id'] ?? '') === 'WL') {
            return !empty($pl['contains']);
        }
    }
    return false;
}

function yt_get_subscriptions(int $limit = 25): array {
    $limit = max(1, min(50, $limit));
    if (!yt_should_auth()) {
        return [];
    }

    $uid = '';
    if (function_exists('yt_account_info')) {
        try {
            $acc = yt_account_info();
            if (is_array($acc)) {
                $uid = (string)($acc['channelId'] ?? $acc['channel_id'] ?? '');
            }
        } catch (Throwable $e) {}
    }
    $sap = yt_primary_sapisid();
    $authUser = function_exists('yt_goog_authuser') ? yt_goog_authuser() : '0';
    $cacheKey = 'guide_subs_v3_' . substr(hash('sha256', $uid . '|' . $sap . '|' . $authUser), 0, 20);
    $cacheFile = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/' . $cacheKey . '.json';
    if (is_file($cacheFile)) {
        $c = json_decode((string)@file_get_contents($cacheFile), true);
        $ttl = (is_array($c) && $c !== []) ? 600 : 60;
        if (is_array($c) && (time() - filemtime($cacheFile)) < $ttl) {
            return array_slice($c, 0, $limit);
        }
    }

    $out = [];
    $seen = [];
    $requestOk = false;

    $bestThumb = static function ($thumbs): string {
        if (!is_array($thumbs) || !$thumbs) return '';
        usort($thumbs, static fn($a, $b) => (int)($b['width'] ?? 0) - (int)($a['width'] ?? 0));
        return (string)($thumbs[0]['url'] ?? '');
    };
    $textOf = static function ($t): string {
        if (!is_array($t)) return '';
        if (isset($t['simpleText'])) return trim((string)$t['simpleText']);
        $s = '';
        foreach ($t['runs'] ?? [] as $r) $s .= (string)($r['text'] ?? '');
        return trim($s);
    };

    $push = function (string $bid, string $title, string $avatar) use (&$out, &$seen, $limit): void {
        if (count($out) >= $limit) return;
        if (!preg_match('/^UC[A-Za-z0-9_-]{22}$/', $bid)) return;
        if (isset($seen[$bid])) return;
        $title = trim($title);
        if ($title === '' || $title === $bid) return;
        $seen[$bid] = true;
        if ($avatar !== '' && function_exists('default_avatar')) {
            $avatar = default_avatar($avatar);
        } elseif ($avatar === '') {
            $avatar = '/dynamic/pfp/default.png';
        }
        $out[] = [
            'id'     => $bid,
            'feed'   => substr($bid, 2),
            'title'  => $title,
            'avatar' => $avatar,
        ];
    };

    $guide = yt_innertube_authed('guide', []);
    if (is_array($guide)) {
        $requestOk = true;
        $subSections = [];
        $stack = [$guide];
        $d = 0;
        while ($stack && $d < 6000) {
            $node = array_pop($stack);
            $d++;
            if (!is_array($node)) continue;
            if (isset($node['guideSubscriptionsSectionRenderer']) && is_array($node['guideSubscriptionsSectionRenderer'])) {
                $subSections[] = $node['guideSubscriptionsSectionRenderer'];
            }
            if (isset($node['guideSectionRenderer']) && is_array($node['guideSectionRenderer'])) {
                $sec = $node['guideSectionRenderer'];
                $st = $textOf($sec['formattedTitle'] ?? ($sec['header']['guideSectionHeaderRenderer']['title'] ?? []));
                if (stripos($st, 'subscription') !== false) {
                    $subSections[] = $sec;
                }
            }
            foreach ($node as $v) {
                if (is_array($v)) $stack[] = $v;
            }
        }

        foreach ($subSections as $sec) {
            $entries = [];
            $collect = function ($n, int $depth = 0) use (&$collect, &$entries): void {
                if (!is_array($n) || $depth > 12) return;
                if (isset($n['guideEntryRenderer']) && is_array($n['guideEntryRenderer'])) {
                    $entries[] = $n['guideEntryRenderer'];
                }
                foreach ($n as $v) {
                    if (is_array($v)) $collect($v, $depth + 1);
                }
            };
            $collect($sec);

            foreach ($entries as $ge) {
                $bid = (string)($ge['navigationEndpoint']['browseEndpoint']['browseId'] ?? '');
                if (!preg_match('/^UC[A-Za-z0-9_-]{22}$/', $bid)) continue;
                $title = $textOf($ge['formattedTitle'] ?? ($ge['title'] ?? []));
                $avatar = $bestThumb($ge['thumbnail']['thumbnails'] ?? ($ge['thumbnails'][0]['thumbnails'] ?? []));
                $push($bid, $title, $avatar);
            }
        }
    }

    if (!$out) {
        $raw = yt_innertube_authed('browse', ['browseId' => 'FEchannels']);
        if (is_array($raw)) {
            $requestOk = true;
            $stack = [$raw];
            $d = 0;
            while ($stack && count($out) < $limit && $d < 8000) {
                $node = array_pop($stack);
                $d++;
                if (!is_array($node)) continue;

                foreach (['channelRenderer', 'gridChannelRenderer'] as $rk) {
                    if (!isset($node[$rk]) || !is_array($node[$rk])) continue;
                    $v = $node[$rk];
                    $bid = (string)($v['channelId'] ?? $v['navigationEndpoint']['browseEndpoint']['browseId'] ?? '');
                    $push($bid, $textOf($v['title'] ?? []), $bestThumb($v['thumbnail']['thumbnails'] ?? []));
                }
                foreach ($node as $v) {
                    if (is_array($v)) $stack[] = $v;
                }
            }
        }
    }

    $avatarFetches = 0;
    foreach ($out as $i => $row) {
        if (!empty($row['avatar']) && $row['avatar'] !== '/dynamic/pfp/default.png') {
            continue;
        }
        if ($avatarFetches >= 8) break;
        $avatarFetches++;
        $meta = yt_innertube_authed('browse', ['browseId' => $row['id']]);
        if (!is_array($meta)) continue;
        $url = $bestThumb($meta['metadata']['channelMetadataRenderer']['avatar']['thumbnails'] ?? []);
        if ($url === '') continue;
        if (function_exists('default_avatar')) $url = default_avatar($url);
        $out[$i]['avatar'] = $url;
    }

    if ($requestOk) {
        @file_put_contents(
            $cacheFile,
            json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }
    return array_slice($out, 0, $limit);
}

function yt_action_comment_create(string $videoId, string $text, string $parentId = '', string $replyParams = ''): ?string {
    if (!yt_valid_video_id($videoId) || !yt_should_auth()) {
        return null;
    }

    $text = trim($text);
    if ($text === '' || mb_strlen($text) > 10000) {
        return null;
    }

    $parentId = trim($parentId);
    $replyParams = trim($replyParams);

    $findKey = static function (array $root, string $targetKey): string {
        $queue = [$root];
        for ($i = 0; $i < count($queue); $i++) {
            $node = $queue[$i];
            if (!is_array($node)) {
                continue;
            }
            if (!empty($node[$targetKey]) && is_string($node[$targetKey])) {
                return $node[$targetKey];
            }
            foreach ($node as $v) {
                if (is_array($v)) {
                    $queue[] = $v;
                }
            }
        }
        return '';
    };

    if ($parentId !== '') {
        $payload = $replyParams !== ''
            ? ['createReplyParams' => $replyParams, 'commentText' => $text]
            : ['commentText' => $text, 'parentId' => $parentId, 'videoId' => $videoId];

        $res = yt_innertube_authed('comment/create_comment_reply', $payload);
    } else {
        $next = yt_innertube_authed('next', ['videoId' => $videoId]);
        if (!is_array($next)) {
            return null;
        }

        $params = $findKey($next, 'createCommentParams');

        if ($params === '') {
            $contToken = '';
            $queue = [$next];
            for ($i = 0; $i < count($queue); $i++) {
                $node = $queue[$i];
                if (!is_array($node)) {
                    continue;
                }
                if (($node['sectionIdentifier'] ?? '') === 'comment-item-section') {
                    $contToken = $findKey($node, 'token');
                    if ($contToken !== '') {
                        break;
                    }
                }
                foreach ($node as $v) {
                    if (is_array($v)) {
                        $queue[] = $v;
                    }
                }
            }

            if ($contToken !== '') {
                $contData = yt_innertube_authed('next', ['continuation' => $contToken]);
                if (is_array($contData)) {
                    $params = $findKey($contData, 'createCommentParams');
                }
            }
        }

        if ($params === '') {
            return null;
        }

        $res = yt_innertube_authed('comment/create_comment', [
            'createCommentParams' => $params,
            'commentText' => $text,
        ]);
    }

    if (!is_array($res)) {
        return null;
    }

    $cid = $findKey($res, 'commentId');
    if ($cid !== '') {
        return $cid;
    }

    if (!empty($res['actions']) || !empty($res['frameworkUpdates'])) {
        return 'yt-' . bin2hex(random_bytes(4));
    }

    return null;
}

function yt_action_comment(string $videoId, string $text, string $parentId = '', string $replyParams = '', ?string &$createdId = null): ?string {
    $cid = yt_action_comment_create($videoId, $text, $parentId, $replyParams);
    if ($cid === null || $cid === '') {
        $err = yt_innertube_last_error();
        if (!empty($err['body'])) {
            return (string)$err['body'];
        }
        return 'comment_create_failed';
    }

    $createdId = $cid;
    return null;
}

function yt_action_comment_rate(string $commentId, string $action): bool {
    $commentId = trim($commentId);
    if ($commentId === '' || !yt_should_auth()) return false;

    $map = [
        'like'    => 'like/like',
        'dislike' => 'like/dislike',
        'remove'  => 'like/removelike',
    ];
    $endpoint = $map[$action] ?? null;
    if ($endpoint === null) return false;

    $res = yt_innertube_authed($endpoint, [
        'target' => ['commentId' => $commentId],
    ]);
    return $res !== null;
}