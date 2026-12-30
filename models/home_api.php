<?php
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require_once($_SERVER['DOCUMENT_ROOT'] . '/models/servermain.php');

if (!defined('OP_WARM_FIXED_VIDEO')) {
    define('OP_WARM_FIXED_VIDEO', true);
}
if (!defined('OP_HOME_FEED_MAX')) {
    define('OP_HOME_FEED_MAX', 120);
}
if (!defined('OP_HOME_ENRICH_MAX')) {
    // Only the first screenful of cards is enriched synchronously; the rest keep
    // their renderer-provided data so a cold home never waits on 100+ lookups.
    define('OP_HOME_ENRICH_MAX', 18);
}
if (!defined('OP_HOME_NEXT_MAX')) {
    define('OP_HOME_NEXT_MAX', 40);
}
if (!function_exists('_op_cfg')) {
    function _op_cfg(string $name): string
    {
        if (defined($name)) {
            $v = constant($name);
            return is_bool($v) ? ($v ? '1' : '') : (string) $v;
        }
        $e = getenv($name);
        return $e === false ? '' : (string) $e;
    }
}
if (!function_exists('_op_cookie_get')) {
    function _op_cookie_get(string $cookie, string $name): string
    {
        return preg_match('/(?:^|;\s*)' . preg_quote($name, '/') . '=([^;]*)/', $cookie, $m) ? trim($m[1]) : '';
    }
}
if (!function_exists('_op_auth_state')) {
    /** @return array{enabled:bool,reason:string,mode:string,cookie:string,sapisid:string} */
    function _op_auth_state(): array
    {
        static $st = null;
        if ($st !== null) {
            return $st;
        }
        $st = ['enabled' => false, 'reason' => 'off', 'mode' => '', 'cookie' => '', 'sapisid' => ''];

        $cookie = _op_cfg('OP_YT_COOKIE');
        if ($cookie === '') {
            $file = _op_cfg('OP_YT_COOKIE_FILE');
            if ($file !== '' && is_file($file)) {
                $cookie = (string) @file_get_contents($file);
            }
        }
        $cookie = trim((string) preg_replace('/\s+/', ' ', $cookie));
        if ($cookie === '') {
            $st['reason'] = 'no_cookie_configured';
            return $st;
        }
        $sapisid = _op_cookie_get($cookie, 'SAPISID');
        if ($sapisid === '') {
            $sapisid = _op_cookie_get($cookie, '__Secure-3PAPISID');
        }
        if ($sapisid === '') {
            $st['reason'] = 'no_sapisid_in_cookie';
            return $st;
        }

        $key = _op_cfg('OP_YT_OWNER_KEY');
        if (_op_cfg('OP_YT_AUTH_FOR_ALL') !== '') {
            $st['mode'] = 'all';
        } elseif ($key === '') {
            $st['reason'] = 'set_OP_YT_OWNER_KEY_or_OP_YT_AUTH_FOR_ALL';
            return $st;
        } else {
            $sig = substr(hash_hmac('sha256', 'op_owner', $key), 0, 40);
            $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            if (isset($_GET['owner']) && hash_equals($key, (string) $_GET['owner']) && !headers_sent()) {
                setcookie('op_owner', $sig, ['expires' => time() + 86400 * 180, 'path' => '/',
                    'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
                $_COOKIE['op_owner'] = $sig;
            }
            if (isset($_GET['owner_off']) && !headers_sent()) {
                setcookie('op_owner', '', ['expires' => time() - 3600, 'path' => '/']);
                unset($_COOKIE['op_owner']);
            }
            if (!hash_equals($sig, (string) ($_COOKIE['op_owner'] ?? ''))) {
                $st['reason'] = 'not_owner';
                return $st;
            }
            $st['mode'] = 'owner';
        }
        $st['enabled'] = true;
        $st['reason'] = 'ok';
        $st['cookie'] = $cookie;
        $st['sapisid'] = $sapisid;
        return $st;
    }
}
if (!function_exists('_op_auth_headers')) {
    function _op_auth_headers(): array
    {
        $st = _op_auth_state();
        if (!$st['enabled']) {
            return [];
        }
        $t = time();
        $h = [
            'Authorization: SAPISIDHASH ' . $t . '_' . sha1($t . ' ' . $st['sapisid'] . ' https://www.youtube.com'),
            'Cookie: ' . $st['cookie'],
            'X-Goog-AuthUser: ' . (preg_replace('/[^0-9]/', '', _op_cfg('OP_YT_AUTHUSER')) ?: '0'),
        ];
        $page = preg_replace('/[^0-9]/', '', _op_cfg('OP_YT_PAGE_ID'));
        if ($page !== '') {
            $h[] = 'X-Goog-PageId: ' . $page;
        }
        return $h;
    }
}
if (!function_exists('_op_visitor_key')) {
    function _op_visitor_key(string $raw): string
    {
        $a = _op_auth_state();
        return $a['enabled'] ? 'a' . substr(sha1($a['cookie'] . '|' . $raw), 0, 15) : substr(sha1($raw), 0, 16);
    }
}

$helpers = $_SERVER['DOCUMENT_ROOT'] . '/models/innertube_helpers.php';
if (is_file($helpers)) {
    require_once $helpers;
}

if (!function_exists('_op_is_approx_views')) {
    function _op_is_approx_views($views): bool
    {
        $s = trim((string) $views);
        if ($s === '') {
            return true;
        }
        $s = preg_replace('/\b(?:views?|watching(?:\s+now)?|просмотров?|смотрят)\b/iu', '', $s) ?? $s;
        $s = trim($s);
        if ($s === '') {
            return true;
        }
        if (preg_match('/[KMBкммб]/iu', $s)) {
            return true;
        }
        $digits = preg_replace('/\D+/', '', $s) ?? '';
        if ($digits === '') {
            return true;
        }
        $n = (int) $digits;
        if ($n <= 0) {
            return true;
        }
        return $n >= 1000 && ($n % 1000) === 0;
    }
}

if (!function_exists('_op_parse_view_count')) {
    function _op_parse_view_count($views): int
    {
        $s = trim((string) $views);
        if ($s === '') {
            return 0;
        }
        // Remove view count suffixes but keep the number
        $s = preg_replace('/\b(?:views?|watching(?:\s+now)?|просмотров?|смотрят)\b/iu', '', $s) ?? $s;
        $s = trim($s);
        if ($s === '') {
            return 0;
        }
        // If already in proper format with commas (e.g., "1,200,000"), just extract digits
        if (preg_match('/^[0-9][0-9,.]+$/', $s)) {
            $digits = preg_replace('/[,.]/', '', $s) ?? '';
            return $digits !== '' ? (int) $digits : 0;
        }
        // If has K/M/B suffix, convert to full number
        if (preg_match('/^([0-9]+(?:[.,][0-9]+)?)\s*([KMBkmb])$/u', $s, $m)) {
            $num = (float) str_replace(',', '.', $m[1]);
            $suffix = mb_strtoupper($m[2], 'UTF-8');
            $mult = match ($suffix) {
                'K', 'К' => 1000,
                'M', 'М' => 1000000,
                'B', 'Б' => 1000000000,
                default  => 1,
            };
            return max(0, (int) round($num * $mult));
        }
        // Just digits - return as-is
        $digits = preg_replace('/\D+/', '', $s) ?? '';
        return $digits !== '' ? (int) $digits : 0;
    }
}

if (!function_exists('_op_format_exact_views')) {
    function _op_format_exact_views($views): string
    {
        $n = _op_parse_view_count($views);
        return $n > 0 ? number_format($n, 0, '.', ',') : '';
    }
}

if (!function_exists('_op_format_views_label')) {
    function _op_format_views_label($views, bool $isLive = false): string
    {
        $n = _op_parse_view_count($views);
        if ($isLive) {
            return $n > 0 ? (number_format($n, 0, '.', ',') . ' watching now') : 'watching now';
        }
        if ($n <= 0) {
            return '';
        }
        $formatted = number_format($n, 0, '.', ',');
        return $formatted . ($n === 1 ? ' view' : ' views');
    }
}

if (!function_exists('_op_clean_author')) {
    function _op_clean_author(string $a): string
    {
        if ($a === '') {
            return '';
        }
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $a);
            if (is_string($converted)) {
                $a = $converted;
            }
        }
        $a = html_entity_decode($a, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $a = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $a);
        $a = (string) preg_replace('/\b(tap to watch live|watch live|live now|go to channel|subscribed|subscribe)\b/iu', '', $a);
        $a = (string) preg_replace('/^(?:by|от)\s+/iu', '', $a);
        if (preg_match('/^(.+?)\s+(?:·|•|\|)\s+.+$/u', $a, $mCut)) {
            $a = $mCut[1];
        }
        $a = (string) preg_replace('/\s+/u', ' ', $a);
        $a = trim($a, " \t\n\r-–—|·•:,;");

        if (
            $a === ''
            || preg_match('/^(uploaded a video|uploaded a short|shared a video|started streaming|unknown|youtube|tap to watch live|watch live|live now|go to channel|mix|playlist)$/iu', $a)
            || preg_match('/^\d[\d,\.\s]*\s*(?:views?|watching(?:\s+now)?|subscribers?|просмотров?|смотрят)$/iu', $a)
        ) {
            return '';
        }
        return $a;
    }
}

function is_bad_avatar(string $url): bool
{
    if ($url === '') {
        return true;
    }
    $url = strtolower($url);
    $bad = [
        'pfp/default.png',
        'placeholder',
        'pixel-vfl',
        'no_photo',
        'yt3.ggpht.com/a/default',
        '/default.jpg',
        'default-user',
        'maxresdefault',
    ];
    foreach ($bad as $b) {
        if (str_contains($url, $b)) {
            return true;
        }
    }
    return false;
}

function _op_normalize_avatar_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (str_starts_with($url, '//')) {
        return 'https:' . $url;
    }
    return $url;
}

function _op_pick_thumb_url(array $thumbs): string
{
    if ($thumbs === []) {
        return '';
    }
    if (function_exists('best_thumb')) {
        $u = _op_normalize_avatar_url((string) best_thumb($thumbs));
        if ($u !== '' && !is_bad_avatar($u)) {
            return $u;
        }
    }
    $best = '';
    $bestArea = -1;
    foreach ($thumbs as $t) {
        if (!is_array($t) || empty($t['url'])) {
            continue;
        }
        $u = _op_normalize_avatar_url((string) $t['url']);
        if ($u === '' || is_bad_avatar($u)) {
            continue;
        }
        $area = (int) ($t['width'] ?? 0) * (int) ($t['height'] ?? 0);
        if ($area >= $bestArea) {
            $bestArea = $area;
            $best = $u;
        }
    }
    return $best;
}

function _avatar_cache_get(string $cid): ?string
{
    $dir = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/avatars';
    $f   = $dir . '/' . $cid . '.txt';
    if (!is_file($f) || (time() - filemtime($f)) > 259200) {
        return null;
    }
    $u = _op_normalize_avatar_url((string) @file_get_contents($f));
    return ($u !== '' && !is_bad_avatar($u)) ? $u : null;
}

function _avatar_cache_set(string $cid, string $url): void
{
    $url = _op_normalize_avatar_url($url);
    if ($url === '' || is_bad_avatar($url)) {
        return;
    }
    $dir = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/avatars';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents($dir . '/' . $cid . '.txt', $url, LOCK_EX);
}

function _op_extract_avatar_from_browse(array $raw): string
{
    $candidates = [
        $raw['metadata']['channelMetadataRenderer']['avatar']['thumbnails'] ?? null,
        $raw['header']['c4TabbedHeaderRenderer']['avatar']['thumbnails'] ?? null,
        $raw['header']['pageHeaderRenderer']['content']['pageHeaderViewModel']['image']['sources'] ?? null,
        $raw['header']['pageHeaderRenderer']['content']['pageHeaderViewModel']['image']['decoratedAvatarViewModel']['avatar']['avatarViewModel']['image']['sources'] ?? null,
        $raw['header']['interactiveTabbedHeaderRenderer']['avatar']['thumbnails'] ?? null,
    ];
    foreach ($candidates as $thumbs) {
        if (is_array($thumbs) && $thumbs !== []) {
            $av = _op_pick_thumb_url($thumbs);
            if ($av !== '') {
                return $av;
            }
        }
    }
    return '';
}

function _op_batch_channel_avatars(array $channelIds, int $timeout = 4): array
{
    $channelIds = array_values(array_unique(array_filter($channelIds, static function ($id) {
        return is_string($id) && preg_match('/^UC[A-Za-z0-9_-]{22}$/', $id);
    })));
    if ($channelIds === []) {
        return [];
    }

    $out = [];
    $needFetch = [];

    foreach ($channelIds as $cid) {
        $cached = _avatar_cache_get($cid);
        if ($cached !== null) {
            $out[$cid] = $cached;
        } else {
            $needFetch[] = $cid;
        }
    }

    if ($needFetch === [] || !defined('INNERTUBE_BASE_URL') || !defined('INNERTUBE_API_KEY')) {
        foreach ($needFetch as $cid) {
            $out[$cid] = function_exists('default_avatar') ? default_avatar('') : '';
        }
        return $out;
    }

    $url = rtrim((string) INNERTUBE_BASE_URL, '/') . '/browse?key=' . INNERTUBE_API_KEY . '&prettyPrint=false';
    $ctx = function_exists('innertube_context') ? innertube_context('en', 'US') : [
        'client' => [
            'hl' => 'en', 'gl' => 'US',
            'clientName' => defined('INNERTUBE_CLIENT_NAME') ? INNERTUBE_CLIENT_NAME : 'WEB',
            'clientVersion' => defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00',
        ],
    ];

    $mh = curl_multi_init();
    $handles = [];
    foreach ($needFetch as $cid) {
        $payload = json_encode([
            'context'  => $ctx,
            'browseId' => $cid,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($payload),
                'Origin: https://www.youtube.com',
                'Referer: https://www.youtube.com/',
                'X-YouTube-Client-Name: 1',
                'X-YouTube-Client-Version: ' . (defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00'),
                'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
                'Accept: application/json',
            ],
        ]);
        if (function_exists('_itube_ssl_opts')) {
            _itube_ssl_opts($ch);
        }
        if (function_exists('_itube_proxy_opts')) {
            _itube_proxy_opts($ch);
        }
        curl_multi_add_handle($mh, $ch);
        $handles[] = [$ch, $cid];
    }

    $running = null;
    do {
        $st = curl_multi_exec($mh, $running);
        if ($running) {
            curl_multi_select($mh, 0.25);
        }
    } while ($running && $st === CURLM_OK);

    foreach ($handles as [$ch, $cid]) {
        $body = curl_multi_getcontent($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_multi_remove_handle($mh, $ch);

        $avatar = '';
        if ($code === 200 && is_string($body) && $body !== '') {
            $raw = json_decode($body, true);
            if (is_array($raw)) {
                $avatar = _op_extract_avatar_from_browse($raw);
            }
        }
        $avatar = _op_normalize_avatar_url($avatar);
        if ($avatar !== '' && !is_bad_avatar($avatar)) {
            _avatar_cache_set($cid, $avatar);
        }
        $out[$cid] = $avatar;
    }
    unset($handles, $mh);
    return $out;
}

function _op_batch_player_once(array $ids, int $timeout, string $profile): array
{
    if ($ids === [] || !defined('INNERTUBE_BASE_URL') || !defined('INNERTUBE_API_KEY')) {
        return [];
    }

    $url = rtrim((string) INNERTUBE_BASE_URL, '/') . '/player?key=' . INNERTUBE_API_KEY . '&prettyPrint=false';
    $webVer = defined('INNERTUBE_CLIENT_VER') ? (string) INNERTUBE_CLIENT_VER : '2.20260709.01.00';

    if ($profile === 'android') {
        $ctx = ['client' => [
            'hl' => 'en', 'gl' => 'US',
            'clientName' => 'ANDROID', 'clientVersion' => '20.10.38',
            'androidSdkVersion' => 34, 'osName' => 'Android', 'osVersion' => '14',
        ]];
        $ua = 'com.google.android.youtube/20.10.38 (Linux; U; Android 14) gzip';
        $clientNameHeader = '3';
        $clientVerHeader = '20.10.38';
    } else {
        $ctx = function_exists('innertube_context') ? innertube_context('en', 'US') : [
            'client' => [
                'hl' => 'en', 'gl' => 'US',
                'clientName' => defined('INNERTUBE_CLIENT_NAME') ? INNERTUBE_CLIENT_NAME : 'WEB',
                'clientVersion' => $webVer,
            ],
        ];
        $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';
        $clientNameHeader = '1';
        $clientVerHeader = $webVer;
    }

    $mh = curl_multi_init();
    $handles = [];
    foreach ($ids as $id) {
        $payload = json_encode([
            'context'        => $ctx,
            'videoId'        => $id,
            'racyCheckOk'    => true,
            'contentCheckOk' => true,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_ENCODING       => '',
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($payload),
                'Origin: https://www.youtube.com',
                'Referer: https://www.youtube.com/',
                'X-YouTube-Client-Name: ' . $clientNameHeader,
                'X-YouTube-Client-Version: ' . $clientVerHeader,
                'User-Agent: ' . $ua,
                'Accept: application/json',
            ],
        ]);
        if (function_exists('_itube_ssl_opts')) {
            _itube_ssl_opts($ch);
        }
        if (function_exists('_itube_proxy_opts')) {
            _itube_proxy_opts($ch);
        }
        curl_multi_add_handle($mh, $ch);
        $handles[] = [$ch, $id];
    }

    $running = null;
    do {
        $st = curl_multi_exec($mh, $running);
        if ($running) {
            curl_multi_select($mh, 0.25);
        }
    } while ($running && $st === CURLM_OK);

    $out = [];
    foreach ($handles as [$ch, $id]) {
        $body = curl_multi_getcontent($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_multi_remove_handle($mh, $ch);
        if ($code !== 200 || !is_string($body) || $body === '') {
            $out[$id] = null;
            continue;
        }
        $j = json_decode($body, true);
        if (!is_array($j) || !is_array($j['videoDetails'] ?? null)) {
            $out[$id] = null;
            continue;
        }
        $out[$id] = $j;
    }
    unset($handles, $mh);
    return $out;
}

function _op_batch_player(array $ids, int $timeout = 5): array
{
    $ids = array_values(array_unique(array_filter($ids, static function ($id) {
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id);
    })));
    if ($ids === []) {
        return [];
    }

    $result = [];
    foreach (array_chunk($ids, 12) as $chunk) {
        foreach (_op_batch_player_once($chunk, $timeout, 'web') as $id => $raw) {
            $result[$id] = $raw;
        }
    }

    $failed = [];
    foreach ($ids as $id) {
        if (empty($result[$id])) {
            $failed[] = $id;
        }
    }
    if ($failed !== []) {
        foreach (array_chunk($failed, 12) as $chunk) {
            foreach (_op_batch_player_once($chunk, $timeout + 2, 'android') as $id => $raw) {
                if (!empty($raw)) {
                    $result[$id] = $raw;
                }
            }
        }
    }

    foreach ($ids as $id) {
        if (!isset($result[$id])) {
            $result[$id] = null;
        }
    }
    return $result;
}

function _op_publish_label(string $iso): string
{
    $iso = trim($iso);
    if ($iso === '') {
        return '';
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return $iso;
    }
    $diff = max(0, time() - $ts);
    $days = (int) floor($diff / 86400);
    if ($days < 1) {
        $hours = max(1, (int) floor($diff / 3600));
        return $hours === 1 ? '1 hour ago' : ($hours . ' hours ago');
    }
    if ($days < 7) {
        return $days === 1 ? '1 day ago' : ($days . ' days ago');
    }
    if ($days < 30) {
        $w = (int) floor($days / 7);
        return $w === 1 ? '1 week ago' : ($w . ' weeks ago');
    }
    if ($days < 365) {
        $m = max(1, (int) floor($days / 30));
        return $m === 1 ? '1 month ago' : ($m . ' months ago');
    }
    $y = max(1, (int) floor($days / 365));
    return $y === 1 ? '1 year ago' : ($y . ' years ago');
}

function _op_format_duration(int $sec): string
{
    if ($sec <= 0) {
        return '';
    }
    $h = intdiv($sec, 3600);
    $m = intdiv($sec % 3600, 60);
    $s = $sec % 60;
    return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
}

function _op_clean_text(string $text, int $maxLen = 160): string
{
    if ($text === '') {
        return '';
    }
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $text);
        if (is_string($converted)) {
            $text = $converted;
        }
    }
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    $text = trim($text);
    if ($text === '') {
        return '';
    }
    if ($maxLen > 0 && mb_strlen($text, 'UTF-8') > $maxLen) {
        $text = mb_substr($text, 0, $maxLen - 3, 'UTF-8') . '...';
    }
    return $text;
}

function _op_feed_text($n): string
{
    if (is_string($n)) {
        return trim($n);
    }
    if (!is_array($n)) {
        return '';
    }
    if (isset($n['simpleText'])) {
        return trim((string) $n['simpleText']);
    }
    if (isset($n['content']) && is_string($n['content'])) {
        return trim($n['content']);
    }
    if (!empty($n['runs']) && is_array($n['runs'])) {
        $t = '';
        foreach ($n['runs'] as $r) {
            if (is_array($r)) {
                $t .= (string) ($r['text'] ?? '');
            }
        }
        return trim($t);
    }
    return '';
}

function _op_feed_find(array $node, array $keys, int $depth = 0)
{
    if ($depth > 14) {
        return null;
    }
    foreach ($node as $k => $v) {
        if (in_array($k, $keys, true) && $v !== null && $v !== '' && $v !== []) {
            return $v;
        }
    }
    foreach ($node as $v) {
        if (is_array($v)) {
            $f = _op_feed_find($v, $keys, $depth + 1);
            if ($f !== null) {
                return $f;
            }
        }
    }
    return null;
}

function _op_extract_lockup_author(array $node): string
{
    $rows = _op_feed_find($node, ['metadataRows']);
    if (is_array($rows)) {
        foreach ($rows as $row) {
            $parts = $row['metadataParts'] ?? null;
            if (!is_array($parts)) {
                continue;
            }
            foreach ($parts as $part) {
                $txt = _op_feed_text($part['text'] ?? $part);
                $clean = _op_clean_author($txt);
                if ($clean !== '') {
                    return $clean;
                }
            }
        }
    }

    foreach (['overlayMetadata', 'reelPlayerOverlayRenderer', 'reelPlayerHeaderRenderer'] as $k) {
        $sub = _op_feed_find($node, [$k]);
        if (is_array($sub)) {
            foreach (['primaryText', 'reelTitleText', 'channelTitleText'] as $tk) {
                $txt = _op_feed_text($sub[$tk] ?? null);
                $clean = _op_clean_author($txt);
                if ($clean !== '') {
                    return $clean;
                }
            }
        }
    }

    $av = _op_feed_find($node, ['decoratedAvatarViewModel', 'avatarViewModel']);
    if (is_array($av)) {
        $a11y = (string) ($av['a11yLabel'] ?? ($av['accessibilityText'] ?? ''));
        if ($a11y !== '') {
            $clean = _op_clean_author($a11y);
            if ($clean !== '') {
                return $clean;
            }
        }
    }

    return '';
}

function _op_feed_extra(array $node): array
{
    $extra = [
        'duration'     => '',
        'description'  => '',
        'publishedAgo' => '',
        'author'       => '',
        'authorId'     => '',
        'views'        => '',
        'isLive'       => false,
        'isShort'      => false,
        'isUpcoming'   => false,
        'badges'       => [],
    ];

    $lt = _op_feed_find($node, ['lengthText']);
    if ($lt !== null) {
        $extra['duration'] = _op_feed_text($lt);
    }
    if ($extra['duration'] === '') {
        $ov = _op_feed_find($node, ['thumbnailOverlayTimeStatusRenderer']);
        if (is_array($ov)) {
            $extra['duration'] = _op_feed_text($ov['text'] ?? null);
            if (strtoupper((string) ($ov['style'] ?? '')) === 'LIVE') {
                $extra['isLive'] = true;
            }
        }
    }
    if ($extra['duration'] === '') {
        $b = _op_feed_find($node, ['thumbnailBadgeViewModel']);
        if (is_array($b)) {
            $extra['duration'] = _op_feed_text($b['text'] ?? null);
        }
    }
    if ($extra['duration'] === '') {
        $b = _op_feed_find($node, ['thumbnailOverlayBadgeViewModel']);
        if (is_array($b)) {
            $bd = _op_feed_find($b, ['thumbnailBadgeViewModel']);
            if (is_array($bd)) {
                $extra['duration'] = _op_feed_text($bd['text'] ?? null);
            }
        }
    }
    if (strtoupper($extra['duration']) === 'LIVE') {
        $extra['isLive'] = true;
        $extra['duration'] = 'LIVE';
    } elseif (!preg_match('/^\d{1,2}(:\d{2}){1,2}$/', $extra['duration'])) {
        $extra['duration'] = '';
    }

    // Exact badges from search/feed renderer (metadataBadgeRenderer).
    $badgeNodes = $node['badges'] ?? [];
    if (is_array($badgeNodes)) {
        foreach ($badgeNodes as $bn) {
            if (!is_array($bn)) continue;
            $label = '';
            if (isset($bn['metadataBadgeRenderer']) && is_array($bn['metadataBadgeRenderer'])) {
                $mbr = $bn['metadataBadgeRenderer'];
                $label = trim((string)($mbr['label'] ?? ''));
                if ($label === '') $label = trim(_op_feed_text($mbr['label'] ?? null));
                $style = strtoupper((string)($mbr['style'] ?? ''));
                if ($style === 'BADGE_STYLE_TYPE_LIVE_NOW' || strtoupper($label) === 'LIVE') {
                    $extra['isLive'] = true;
                }
            }
            if ($label === '') continue;
            $u = strtoupper($label);
            if ($u === 'LIVE' || $u === 'LIVE NOW') {
                $extra['isLive'] = true;
                $extra['badges'][] = ['class' => 'yt-badge-std', 'text' => 'LIVE'];
            } elseif ($u === 'HD') {
                $extra['badges'][] = ['class' => 'yt-badge-std', 'text' => 'HD'];
            } elseif (in_array($u, ['PREMIERE', 'PREMIERED', 'UPCOMING'], true) || strpos($u, 'PREMIERE') !== false) {
                $extra['isUpcoming'] = true;
                $extra['badges'][] = ['class' => 'yt-badge-std', 'text' => 'PREMIERED'];
            } elseif (in_array($u, ['4K', '8K', 'NEW', 'CC', 'VR180', '360°', '360'], true)) {
                $extra['badges'][] = ['class' => 'yt-badge-std', 'text' => $label];
            }
        }
    }
    // Upcoming/premiere from event data.
    if (!_op_feed_find($node, ['upcomingEventData']) ? false : true) {
        $extra['isUpcoming'] = true;
        if (!array_filter($extra['badges'], fn($b) => strtoupper((string)($b['text'] ?? '')) === 'PREMIERED')) {
            $extra['badges'][] = ['class' => 'yt-badge-std', 'text' => 'PREMIERED'];
        }
    }
    // Deduplicate badges.
    $seenBadges = [];
    $dedup = [];
    foreach ($extra['badges'] as $b) {
        $k = strtoupper((string)($b['text'] ?? ''));
        if ($k === '' || isset($seenBadges[$k])) continue;
        $seenBadges[$k] = true;
        $dedup[] = $b;
    }
    $extra['badges'] = $dedup;

    if (_op_feed_find($node, ['reelWatchEndpoint', 'shortsLockupViewModel', 'reelItemRenderer']) !== null) {
        $extra['isShort'] = true;
    }

    foreach (['viewCountText', 'shortViewCountText'] as $viewKey) {
        $vt = _op_feed_find($node, [$viewKey]);
        if ($vt !== null) {
            $vtxt = _op_feed_text($vt);
            if ($vtxt !== '') {
                $extra['views'] = $vtxt;
                break;
            }
        }
    }

    foreach (['descriptionSnippet', 'attributedDescription', 'attributedDescriptionBodyText', 'secondaryText'] as $descKey) {
        if ($extra['description'] !== '') {
            break;
        }
        $ds = _op_feed_find($node, [$descKey]);
        if ($ds !== null) {
            $extra['description'] = _op_clean_text(_op_feed_text($ds), 160);
        }
    }
    if ($extra['description'] === '') {
        $dm = _op_feed_find($node, ['detailedMetadataSnippets']);
        if (is_array($dm) && isset($dm[0]['snippetText'])) {
            $extra['description'] = _op_clean_text(_op_feed_text($dm[0]['snippetText']), 160);
        }
    }

    $pt = _op_feed_find($node, ['publishedTimeText']);
    if ($pt !== null) {
        $extra['publishedAgo'] = _op_feed_text($pt);
    }

    foreach (['ownerText', 'shortBylineText', 'longBylineText', 'byText'] as $authKey) {
        if ($extra['author'] !== '') {
            break;
        }
        $an = _op_feed_find($node, [$authKey]);
        if ($an !== null) {
            $cleaned = _op_clean_author(_op_feed_text($an));
            if ($cleaned !== '') {
                $extra['author'] = $cleaned;
            }
            if ($extra['authorId'] === '' && is_array($an)) {
                $cid = _op_feed_find($an, ['browseId', 'externalChannelId']);
                if (is_string($cid) && preg_match('/^UC[A-Za-z0-9_-]{22}$/', $cid)) {
                    $extra['authorId'] = $cid;
                }
            }
        }
    }

    if ($extra['author'] === '') {
        $extra['author'] = _op_extract_lockup_author($node);
    }

    if ($extra['authorId'] === '') {
        $cid = _op_feed_find($node, ['browseId', 'externalChannelId']);
        if (is_string($cid) && preg_match('/^UC[A-Za-z0-9_-]{22}$/', $cid)) {
            $extra['authorId'] = $cid;
        }
    }

    return $extra;
}

function _op_player_description(array $raw): string
{
    $vd = is_array($raw['videoDetails'] ?? null) ? $raw['videoDetails'] : [];
    $desc = '';
    if (isset($vd['shortDescription']) && is_string($vd['shortDescription'])) {
        $desc = $vd['shortDescription'];
    }
    if (trim($desc) === '' && isset($vd['description'])) {
        $desc = is_string($vd['description']) ? $vd['description'] : _op_feed_text($vd['description']);
    }
    if (trim($desc) === '') {
        $mf = is_array($raw['microformat']['playerMicroformatRenderer'] ?? null)
            ? $raw['microformat']['playerMicroformatRenderer']
            : [];
        if (!empty($mf['description'])) {
            $desc = _op_feed_text($mf['description']);
        }
    }
    if (trim($desc) === '' && isset($raw['playerResponse']) && is_array($raw['playerResponse'])) {
        return _op_player_description($raw['playerResponse']);
    }
    return _op_clean_text($desc, 160);
}

function _op_meta_cache_get(string $id): ?array
{
    $dir = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/video_meta';
    $f   = $dir . '/' . $id . '.json';
    if (!is_file($f) || (time() - (int) @filemtime($f)) > 3600) {
        return null;
    }
    $d = json_decode((string) @file_get_contents($f), true);
    return is_array($d) ? $d : null;
}

function _op_meta_cache_set(string $id, array $meta): void
{
    $dir = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/video_meta';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents($dir . '/' . $id . '.json', json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function _op_extract_next_meta(array $data): array
{
    $out = [
        'views'        => 0,
        'description'  => '',
        'author'       => '',
        'authorId'     => '',
        'authorAvatar' => '',
        'isLive'       => false,
        'duration'     => '',
    ];

    $contents = $data['contents']['twoColumnWatchNextResults']['results']['results']['contents'] ?? [];
    if (is_array($contents)) {
        foreach ($contents as $item) {
            if (!is_array($item)) {
                continue;
            }
            // Primary info renderer (views, isLive)
            if (isset($item['videoPrimaryInfoRenderer'])) {
                $pi = $item['videoPrimaryInfoRenderer'];
                // Extract views from viewCountText or shortViewCountText
                foreach (['viewCount', 'shortViewCount'] as $vcKey) {
                    $vtxt = _op_feed_text($pi['viewCount']['videoViewCountRenderer'][$vcKey] ?? null);
                    $n = _op_parse_view_count($vtxt);
                    if ($n > 0) {
                        $out['views'] = $n;
                        break;
                    }
                }
                // Check for live status
                if (!empty($pi['dateText'])) {
                    $dt = strtolower(_op_feed_text($pi['dateText']));
                    if (str_contains($dt, 'live') || str_contains($dt, 'watching')) {
                        $out['isLive'] = true;
                        $out['duration'] = 'LIVE';
                    }
                }
            }
            // Secondary info renderer (description, author, authorId, authorAvatar)
            if (isset($item['videoSecondaryInfoRenderer'])) {
                $si = $item['videoSecondaryInfoRenderer'];
                // Try attributedDescription first, then description
                $desc = _op_feed_text($si['attributedDescription'] ?? null);
                if ($desc === '') {
                    $desc = _op_feed_text($si['description'] ?? null);
                }
                if (trim($desc) !== '') {
                    $out['description'] = _op_clean_text($desc, 160);
                }

                // Extract author from owner
                $owner = $si['owner']['videoOwnerRenderer'] ?? [];
                $author = _op_clean_author(_op_feed_text($owner['title'] ?? null));
                if ($author !== '') {
                    $out['author'] = $author;
                }
                // Extract authorId from navigationEndpoint browseId
                $aid = (string) ($owner['navigationEndpoint']['browseEndpoint']['browseId'] ?? '');
                if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $aid)) {
                    $out['authorId'] = $aid;
                }
                // Extract authorAvatar from owner thumbnail
                $thumbs = $owner['thumbnail']['thumbnails'] ?? [];
                if (is_array($thumbs) && $thumbs !== []) {
                    $av = _op_pick_thumb_url($thumbs);
                    if ($av !== '') {
                        $out['authorAvatar'] = $av;
                    }
                }
                // Совместные видео ("X and 2 more"): берём первый канал из списка участников
                if ($out['authorId'] === '') {
                    $first = _op_feed_find($owner, ['listItemViewModel']);
                    if (is_array($first)) {
                        $cid = _op_feed_find($first, ['browseId']);
                        if (is_string($cid) && preg_match('/^UC[A-Za-z0-9_-]{22}$/', $cid)) {
                            $out['authorId'] = $cid;
                            $src = _op_feed_find($first, ['avatarViewModel']);
                            $av = _op_pick_thumb_url($src['image']['sources'] ?? []);
                            if ($av !== '') {
                                $out['authorAvatar'] = $av;
                            }
                        }
                    }
                }
                // Additional fallback: check for avatar in metadata
                if ($out['authorAvatar'] === '') {
                    $av2 = $si['owner']['avatar']['thumbnails'] ?? null;
                    if (is_array($av2) && $av2 !== []) {
                        $av2 = _op_pick_thumb_url($av2);
                        if ($av2 !== '') {
                            $out['authorAvatar'] = $av2;
                        }
                    }
                }
            }
        }
    }

    if ($out['authorId'] !== '' && $out['authorAvatar'] !== '' && !is_bad_avatar($out['authorAvatar'])) {
        _avatar_cache_set($out['authorId'], $out['authorAvatar']);
    }

    return $out;
}

function _op_fetch_next_meta(string $id, int $timeout = 6): array
{
    $empty = [
        'views' => 0, 'description' => '', 'author' => '',
        'authorId' => '', 'authorAvatar' => '', 'isLive' => false, 'duration' => '',
    ];
    $cached = _op_meta_cache_get($id);
    if ($cached !== null && (
        ($cached['author'] ?? '') !== ''
        || ($cached['description'] ?? '') !== ''
        || ($cached['views'] ?? 0) > 0
    )) {
        return array_merge($empty, $cached);
    }

    $webVer = defined('INNERTUBE_CLIENT_VER') ? (string) INNERTUBE_CLIENT_VER : '2.20260709.01.00';
    $webUa  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';

    $data = _op_rehike_post('next', ['videoId' => $id], 'WEB', $webVer, $webUa, '', 'DESKTOP');
    $meta = is_array($data) ? _op_extract_next_meta($data) : $empty;

    if ($meta['views'] > 0 || $meta['description'] !== '' || $meta['author'] !== '' || $meta['authorAvatar'] !== '') {
        _op_meta_cache_set($id, $meta);
    }
    return $meta;
}

function _op_batch_next_meta(array $ids, int $timeout = 6): array
{
    $ids = array_values(array_unique(array_filter($ids, static function ($id) {
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id);
    })));
    if ($ids === []) {
        return [];
    }

    $empty = [
        'views' => 0, 'description' => '', 'author' => '',
        'authorId' => '', 'authorAvatar' => '', 'isLive' => false, 'duration' => '',
    ];

    $out       = [];
    $needFetch = [];
    foreach ($ids as $id) {
        $cached = _op_meta_cache_get($id);
        if ($cached !== null && (
            ($cached['author'] ?? '') !== ''
            || ($cached['description'] ?? '') !== ''
            || ($cached['views'] ?? 0) > 0
        )) {
            $out[$id] = array_merge($empty, $cached);
        } else {
            $needFetch[] = $id;
        }
    }

    if ($needFetch === [] || !defined('INNERTUBE_BASE_URL') || !defined('INNERTUBE_API_KEY')) {
        return $out;
    }

    $url    = rtrim((string) INNERTUBE_BASE_URL, '/') . '/next?key=' . rawurlencode((string) INNERTUBE_API_KEY) . '&prettyPrint=false';
    $webVer = defined('INNERTUBE_CLIENT_VER') ? (string) INNERTUBE_CLIENT_VER : '2.20260709.01.00';
    $webUa  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';
    $ctx    = function_exists('innertube_context') ? innertube_context('en', 'US') : [
        'client' => [
            'hl' => 'en', 'gl' => 'US',
            'clientName' => defined('INNERTUBE_CLIENT_NAME') ? INNERTUBE_CLIENT_NAME : 'WEB',
            'clientVersion' => $webVer,
        ],
    ];

    // Fan the lookups out through curl_multi: a batch of cards costs a single
    // round-trip instead of one request per video.
    foreach (array_chunk($needFetch, 12) as $chunk) {
        $mh      = curl_multi_init();
        $handles = [];
        foreach ($chunk as $id) {
            $payload = json_encode([
                'context' => $ctx,
                'videoId' => $id,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_ENCODING       => '',
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Content-Length: ' . strlen($payload),
                    'Origin: https://www.youtube.com',
                    'Referer: https://www.youtube.com/',
                    'X-YouTube-Client-Name: 1',
                    'X-YouTube-Client-Version: ' . $webVer,
                    'User-Agent: ' . $webUa,
                    'Accept: application/json',
                ],
            ]);
            if (function_exists('_itube_ssl_opts')) {
                _itube_ssl_opts($ch);
            }
            if (function_exists('_itube_proxy_opts')) {
                _itube_proxy_opts($ch);
            }
            curl_multi_add_handle($mh, $ch);
            $handles[] = [$ch, $id];
        }

        $running = null;
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 0.25);
            }
        } while ($running && $st === CURLM_OK);

        foreach ($handles as [$ch, $id]) {
            $body = curl_multi_getcontent($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);
            if ($code !== 200 || !is_string($body) || $body === '') {
                continue;
            }
            $data = json_decode($body, true);
            if (!is_array($data)) {
                continue;
            }
            $meta = _op_extract_next_meta($data);
            if ($meta['views'] > 0 || $meta['description'] !== '' || $meta['author'] !== '' || $meta['authorAvatar'] !== '') {
                _op_meta_cache_set($id, $meta);
                $out[$id] = $meta;
            }
        }
        unset($handles, $mh);
    }

    return $out;
}

function _op_fetch_watch_html_meta(string $id, int $timeout = 8): array
{
    $empty = [
        'views' => 0, 'description' => '', 'author' => '',
        'authorId' => '', 'authorAvatar' => '', 'isLive' => false, 'duration' => '',
    ];
    $cached = _op_meta_cache_get($id);
    if ($cached !== null && (($cached['views'] ?? 0) > 0 && ($cached['description'] ?? '') !== '')) {
        return array_merge($empty, $cached);
    }

    $ch = curl_init('https://www.youtube.com/watch?v=' . rawurlencode($id) . '&hl=en&gl=US');
    if ($ch === false) {
        return $empty;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_ENCODING       => '',
        CURLOPT_HTTPHEADER     => [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
            'Accept-Language: en-US,en;q=0.9',
        ],
    ]);
    if (function_exists('_itube_ssl_opts')) {
        _itube_ssl_opts($ch);
    }
    if (function_exists('_itube_proxy_opts')) {
        _itube_proxy_opts($ch);
    }
    $html = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    unset($ch);

    if ($code !== 200 || !is_string($html) || $html === '') {
        return $empty;
    }

    $meta = $empty;

    if (preg_match('/var\s+ytInitialPlayerResponse\s*=\s*(\{.*?\});/s', $html, $m)) {
        $pr = json_decode($m[1], true);
        if (is_array($pr)) {
            $vd = $pr['videoDetails'] ?? [];
            $vc = preg_replace('/\D+/', '', (string) ($vd['viewCount'] ?? '')) ?? '';
            if ($vc !== '' && $vc !== '0') {
                $meta['views'] = (int) $vc;
            }
            if (isset($vd['shortDescription']) && is_string($vd['shortDescription']) && trim($vd['shortDescription']) !== '') {
                $meta['description'] = _op_clean_text($vd['shortDescription'], 160);
            }
            $auth = _op_clean_author((string) ($vd['author'] ?? ''));
            if ($auth !== '') {
                $meta['author'] = $auth;
            }
            $cid = (string) ($vd['channelId'] ?? '');
            if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $cid)) {
                $meta['authorId'] = $cid;
            }
            if (!empty($vd['isLive']) || !empty($vd['isLiveContent'])) {
                $meta['isLive'] = true;
                $meta['duration'] = 'LIVE';
            } elseif (!empty($vd['lengthSeconds'])) {
                $meta['duration'] = _op_format_duration((int) $vd['lengthSeconds']);
            }
        }
    }

    if (($meta['views'] <= 0 || $meta['description'] === '' || $meta['authorAvatar'] === '') && preg_match('/var\s+ytInitialData\s*=\s*(\{.*?\});/s', $html, $m2)) {
        $idData = json_decode($m2[1], true);
        if (is_array($idData)) {
            $nm = _op_extract_next_meta($idData);
            foreach (['author', 'authorId', 'authorAvatar', 'description', 'duration'] as $k) {
                if ($meta[$k] === '' && $nm[$k] !== '') {
                    $meta[$k] = $nm[$k];
                }
            }
            if ($meta['views'] <= 0 && $nm['views'] > 0) {
                $meta['views'] = $nm['views'];
            }
            if (!empty($nm['isLive'])) {
                $meta['isLive'] = true;
                $meta['duration'] = 'LIVE';
            }
        }
    }

    if ($meta['views'] > 0 || $meta['description'] !== '' || $meta['author'] !== '' || $meta['authorAvatar'] !== '') {
        _op_meta_cache_set($id, $meta);
    }
    return $meta;
}

function _op_finalize_feed(array &$videos, int $limit = 120): void
{
    if (!is_array($videos) || $videos === []) {
        return;
    }

    foreach ($videos as &$v) {
        if (!is_array($v)) {
            continue;
        }
        $id = (string) ($v['id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
            continue;
        }
        if (empty($v['thumbnail']) || (empty($v['isShort']) && empty($v['isLive']))) {
            $v['thumbnail'] = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
        }
        if (!isset($v['description']) || !is_string($v['description'])) {
            $v['description'] = '';
        } else {
            $v['description'] = _op_clean_text($v['description'], 160);
        }
        $rawAuthor = trim((string) ($v['author'] ?? ''));
        $cleaned = _op_clean_author($rawAuthor);
        $v['author'] = $cleaned !== '' ? $cleaned : $rawAuthor;
        $v['authorAvatar'] = _op_normalize_avatar_url((string) ($v['authorAvatar'] ?? ''));
    }
    unset($v);

    $needNextPriority = [];
    $needNextNormal   = [];
    foreach ($videos as $v) {
        if (!is_array($v)) {
            continue;
        }
        $id = (string) ($v['id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
            continue;
        }
        $cleanAuthor = _op_clean_author((string) ($v['author'] ?? ''));
        $badAuthor   = $cleanAuthor === '' || !empty($v['authorDirty']);
        $needAvatar  = is_bad_avatar((string) ($v['authorAvatar'] ?? ''));
        $needDesc    = trim((string) ($v['description'] ?? '')) === '';
        $needViews   = _op_is_approx_views($v['views'] ?? '') || _op_parse_view_count($v['views'] ?? '') <= 0;

        if ($badAuthor || $needAvatar || $needDesc || $needViews) {
            if (!empty($v['isShort']) || !empty($v['isLive'])) {
                $needNextPriority[] = $id;
            } else {
                $needNextNormal[] = $id;
            }
        }
    }

    $nextIds = array_values(array_unique(array_slice(
        array_merge($needNextPriority, $needNextNormal),
        0,
        min($limit, OP_HOME_NEXT_MAX)
    )));

    $nextMap = $nextIds !== [] ? _op_batch_next_meta($nextIds, 6) : [];

    foreach ($videos as &$v) {
        if (!is_array($v)) {
            continue;
        }
        $id = (string) ($v['id'] ?? '');
        if ($id === '' || empty($nextMap[$id])) {
            continue;
        }
        $nm = $nextMap[$id];

        if ($nm['author'] !== '' && (_op_clean_author((string) ($v['author'] ?? '')) === '' || !empty($v['authorDirty']))) {
            $v['author'] = $nm['author'];
            unset($v['authorDirty']);
        }
        if ($nm['authorId'] !== '' && empty($v['authorId'])) {
            $v['authorId'] = $nm['authorId'];
        }
        if ($nm['authorAvatar'] !== '' && is_bad_avatar((string) ($v['authorAvatar'] ?? ''))) {
            $v['authorAvatar'] = $nm['authorAvatar'];
        }
        if ($nm['description'] !== '' && trim((string) ($v['description'] ?? '')) === '') {
            $v['description'] = $nm['description'];
        }
        if ($nm['views'] > 0 && (_op_is_approx_views($v['views'] ?? '') || _op_parse_view_count($v['views'] ?? '') <= 0)) {
            $v['views'] = (string) $nm['views'];
        }
        if (!empty($nm['isLive'])) {
            $v['isLive'] = true;
            $v['type'] = 'live';
            $v['duration'] = 'LIVE';
        }
    }
    unset($v);

    $needPlayer = [];
    foreach ($videos as $v) {
        if (!is_array($v)) {
            continue;
        }
        $id = (string) ($v['id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
            continue;
        }
        $isLiveItem = !empty($v['isLive']) || strtoupper((string) ($v['duration'] ?? '')) === 'LIVE';
        $needDur    = !$isLiveItem && trim((string) ($v['duration'] ?? '')) === '';
        $badAuthor  = _op_clean_author((string) ($v['author'] ?? '')) === '';
        $needDesc   = trim((string) ($v['description'] ?? '')) === '';
        $needViews  = _op_is_approx_views($v['views'] ?? '') || _op_parse_view_count($v['views'] ?? '') <= 0;

        if ($needDur || $badAuthor || $needDesc || $needViews) {
            $needPlayer[] = $id;
        }
    }
    $needPlayer = array_values(array_unique(array_slice($needPlayer, 0, max(1, $limit))));
    $players = $needPlayer !== [] ? _op_batch_player($needPlayer, 7) : [];

    foreach ($videos as &$v) {
        if (!is_array($v)) {
            continue;
        }
        $id = (string) ($v['id'] ?? '');
        if ($id === '') {
            continue;
        }

        if (!empty($players[$id]) && is_array($players[$id])) {
            $raw = $players[$id];
            $vd  = is_array($raw['videoDetails'] ?? null) ? $raw['videoDetails'] : [];
            $mf  = is_array($raw['microformat']['playerMicroformatRenderer'] ?? null)
                ? $raw['microformat']['playerMicroformatRenderer']
                : [];

            if (empty($v['title'])) {
                $t = _op_clean_text((string) ($vd['title'] ?? ''), 120);
                if ($t !== '') {
                    $v['title'] = $t;
                }
            }

            $playerAuthor = _op_clean_author((string) ($vd['author'] ?? ''));
            if ($playerAuthor === '' && !empty($mf['ownerChannelName'])) {
                $playerAuthor = _op_clean_author((string) $mf['ownerChannelName']);
            }
            if ($playerAuthor !== '' && _op_clean_author((string) ($v['author'] ?? '')) === '') {
                $v['author'] = $playerAuthor;
            }

            if (empty($v['authorId'])) {
                $aid = (string) ($vd['channelId'] ?? ($mf['externalChannelId'] ?? ''));
                if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $aid)) {
                    $v['authorId'] = $aid;
                }
            }

            $vcRaw = (string) ($vd['viewCount'] ?? ($mf['viewCount'] ?? ''));
            $vcDigits = preg_replace('/\D+/', '', $vcRaw) ?? '';
            if ($vcDigits !== '' && $vcDigits !== '0' && (_op_is_approx_views($v['views'] ?? '') || _op_parse_view_count($v['views'] ?? '') <= 0)) {
                $v['views'] = $vcDigits;
            }

            if (trim((string) ($v['description'] ?? '')) === '') {
                $desc = _op_player_description($raw);
                if ($desc !== '') {
                    $v['description'] = $desc;
                }
            }

            if (empty($v['publishedAgo'])) {
                $pub = (string) ($mf['publishDate'] ?? ($mf['uploadDate'] ?? ''));
                if ($pub !== '') {
                    $v['publishedAgo'] = _op_publish_label($pub);
                }
            }

            if (!empty($vd['isLiveContent']) || !empty($vd['isLive'])) {
                $v['isLive']   = true;
                $v['type']     = 'live';
                $v['duration'] = 'LIVE';
            } elseif (empty($v['isLive'])) {
                $sec = (int) ($vd['lengthSeconds'] ?? ($mf['lengthSeconds'] ?? 0));
                if ($sec > 0 && trim((string) ($v['duration'] ?? '')) === '') {
                    $v['duration'] = _op_format_duration($sec);
                }
            }
        }

        // The synchronous watch-page HTML fallback used to run here on the hot
        // path (up to 12 blocking GETs). Enrichment now stops at the batched
        // next/player lookups above so the home never waits on it.

        $v['author'] = _op_clean_author((string) ($v['author'] ?? ''));
        $isLiveItem = !empty($v['isLive']) || strtoupper((string) ($v['duration'] ?? '')) === 'LIVE';
        if ($isLiveItem) {
            $v['isLive']   = true;
            $v['type']     = 'live';
            $v['duration'] = 'LIVE';
        }
        $v['views'] = _op_format_exact_views($v['views'] ?? '');
        $v['viewsLabel'] = _op_format_views_label($v['views'], $isLiveItem);
    }
    unset($v);

    $channelIds = [];
    $avatarMap  = [];
    foreach ($videos as $v) {
        if (!is_array($v)) {
            continue;
        }
        $aid = (string) ($v['authorId'] ?? '');
        if (!preg_match('/^UC[A-Za-z0-9_-]{22}$/', $aid)) {
            continue;
        }
        $cur = _op_normalize_avatar_url((string) ($v['authorAvatar'] ?? ''));
        if (!is_bad_avatar($cur)) {
            continue;
        }
        $cached = _avatar_cache_get($aid);
        if ($cached !== null) {
            $avatarMap[$aid] = $cached;
            continue;
        }
        $channelIds[$aid] = true;
        if (count($channelIds) >= 60) {
            break;
        }
    }

    if ($channelIds !== []) {
        $fetched = _op_batch_channel_avatars(array_keys($channelIds), 4);
        foreach ($fetched as $cid => $url) {
            if (!is_bad_avatar($url)) {
                $avatarMap[$cid] = $url;
            }
        }
    }

    foreach ($videos as &$v) {
        if (!is_array($v)) {
            continue;
        }
        $aid = (string) ($v['authorId'] ?? '');
        $cur = _op_normalize_avatar_url((string) ($v['authorAvatar'] ?? ''));
        if ($aid !== '' && !empty($avatarMap[$aid])) {
            $v['authorAvatar'] = (string) $avatarMap[$aid];
        } elseif (!is_bad_avatar($cur)) {
            $v['authorAvatar'] = $cur;
        } else {
            $v['authorAvatar'] = _op_normalize_avatar_url(function_exists('default_avatar') ? default_avatar('') : '');
        }

        $id = (string) ($v['id'] ?? '');
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $id) && (empty($v['thumbnail']) || (empty($v['isShort']) && empty($v['isLive'])))) {
            $v['thumbnail'] = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
        }
        $v['description'] = _op_clean_text((string) ($v['description'] ?? ''), 160);
        $v['author'] = _op_clean_author((string) ($v['author'] ?? ''));
        $isLiveItem = !empty($v['isLive']) || strtoupper((string) ($v['duration'] ?? '')) === 'LIVE';
        $isUpcoming = !empty($v['isUpcoming']) || !empty($v['isPremiere']) || !empty($v['upcoming']);
        $isHd = !empty($v['isHd']) || !empty($v['hd']) || !empty($v['isHD']);
        $v['views'] = _op_format_exact_views($v['views'] ?? '');
        $v['viewsLabel'] = _op_format_views_label($v['views'], $isLiveItem);

        // Prefer exact badges extracted from search/feed renderer.
        $existingBadges = is_array($v['badges'] ?? null) ? $v['badges'] : [];
        $normalizedBadges = [];
        $seenBadges = [];
        foreach ($existingBadges as $b) {
            if (!is_array($b)) continue;
            $text = trim((string)($b['text'] ?? ''));
            if ($text === '') continue;
            $k = strtoupper($text);
            if (isset($seenBadges[$k])) continue;
            $seenBadges[$k] = true;
            $class = trim((string)($b['class'] ?? ''));
            if ($class === '' || strpos($class, 'yt-badge-std') === false) {
                $class = ($k === 'LIVE') ? 'yt-badge-std' : 'yt-badge-std';
            }
            $normalizedBadges[] = ['class' => $class, 'text' => $text];
        }

        if (empty($normalizedBadges)) {
            if ($isLiveItem) {
                $normalizedBadges[] = ['class' => 'yt-badge-std', 'text' => 'LIVE'];
            } elseif ($isUpcoming) {
                $normalizedBadges[] = ['class' => 'yt-badge-std', 'text' => 'PREMIERED'];
            }
            if ($isHd) {
                $normalizedBadges[] = ['class' => 'yt-badge-std', 'text' => 'HD'];
            }
            if (empty($normalizedBadges) && !empty($v['isShort'])) {
                $normalizedBadges[] = ['class' => 'yt-badge-std', 'text' => 'Short'];
            }
        } else {
            // Ensure LIVE styling is correct if present.
            foreach ($normalizedBadges as &$nb) {
                if (strtoupper((string)$nb['text']) === 'LIVE') {
                    $nb['class'] = 'yt-badge-std';
                }
            }
            unset($nb);
        }
        $v['badges'] = $normalizedBadges;
    }
    unset($v);
}

function _op_fetch_descriptions(array &$videos, int $limit = 120): void
{
    _op_finalize_feed($videos, $limit);
}

if (!function_exists('_op_build_mixed_spotlight')) {
    function _op_build_mixed_spotlight(array $videos, int $limit = 4): array
    {
        if ($limit <= 0 || $videos === []) {
            return [];
        }
        $lives = [];
        $normals = [];
        foreach ($videos as $v) {
            if (!is_array($v) || empty($v['id'])) {
                continue;
            }
            if (!empty($v['isLive'])) {
                $lives[] = $v;
            } else {
                $normals[] = $v;
            }
        }
        $spotlight = array_slice($lives, 0, min(2, $limit));
        foreach ($normals as $nv) {
            if (count($spotlight) >= $limit) {
                break;
            }
            $spotlight[] = $nv;
        }
        return $spotlight;
    }
}

if (!function_exists('_op_filter_home_recommendations')) {
    function _op_filter_home_recommendations(array $videos, int $limit = 30): array
    {
        $result = [];
        $seen = [];

        foreach ($videos as $video) {
            if (!is_array($video)) {
                continue;
            }

            $id = trim((string) ($video['id'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id) || isset($seen[$id])) {
                continue;
            }

            $title = _op_clean_text((string) ($video['title'] ?? ''), 140);
            $titleLength = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);
            if ($title === '' || $titleLength < 2) {
                continue;
            }

            if (preg_match('/\b(view full playlist|full playlist|playlist videos)\b/i', $title)) {
                continue;
            }

            $duration = trim((string) ($video['duration'] ?? ''));

            $video['id'] = $id;
            $video['title'] = $title;
            $rawAuthor = trim((string) ($video['author'] ?? ''));
            $cleanedAuthor = _op_clean_author($rawAuthor);
            $video['author'] = $cleanedAuthor;
            if ($rawAuthor !== '' && $cleanedAuthor !== $rawAuthor) {
                $video['authorDirty'] = true;
            }
            $video['authorId'] = (string) ($video['authorId'] ?? '');
            $video['authorAvatar'] = _op_normalize_avatar_url((string) ($video['authorAvatar'] ?? ''));
            $video['duration'] = $duration;
            $video['isShort'] = !empty($video['isShort']);
            $video['isLive'] = !empty($video['isLive']) || strtoupper($duration) === 'LIVE';
            $video['isUpcoming'] = !empty($video['isUpcoming']);
            $video['views'] = _op_format_exact_views($video['views'] ?? '');
            $video['viewsLabel'] = _op_format_views_label($video['views'], $video['isLive']);
            $video['description'] = is_string($video['description'] ?? null) ? _op_clean_text($video['description'], 160) : '';
            $video['type'] = $video['isShort'] ? 'short'
                : ($video['isLive'] ? 'live'
                : ($video['isUpcoming'] ? 'upcoming' : 'video'));
            if (empty($video['thumbnail']) || (!$video['isShort'] && !$video['isLive'])) {
                $video['thumbnail'] = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
            }

            $seen[$id] = true;
            $result[] = $video;

            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }
}

if (!function_exists('_op_build_featured_videos')) {
    function _op_build_featured_videos(array $videos, int $limit = 3): array
    {
        $count = count($videos);
        if ($count === 0 || $limit <= 0) {
            return [];
        }
        $start = $count >= $limit + 4 ? 4 : 0;
        return array_slice($videos, $start, $limit);
    }
}

if (!function_exists('_op_group_shelves')) {
    function _op_group_shelves(array $videos): array
    {
        $shelves = [];
        foreach ($videos as $v) {
            if (!is_array($v) || !isset($v['shelfIndex'])) {
                continue;
            }
            $i = (int) $v['shelfIndex'];
            if (!isset($shelves[$i])) {
                $shelves[$i] = [
                    'title'     => (string) ($v['shelf'] ?? ''),
                    'subtitle'  => (string) ($v['shelfSubtitle'] ?? ''),
                    'url'       => (string) ($v['shelfUrl'] ?? ''),
                    'thumbnail' => (string) ($v['shelfThumb'] ?? ''),
                    'videos'    => [],
                ];
            }
            $shelves[$i]['videos'][] = $v;
        }
        ksort($shelves);
        return array_values($shelves);
    }
}

$homeFeedVideos  = [];
$spotlightVideos = [];
$featuredVideos  = [];
$guideChannels   = [];
$homeShelves     = [];
$__homeFromCache = false;
$homeFeedSource  = 'none';
$homeFeedAttempts = [];

$__visRaw = '';
if (!isset($_GET['reroll']) && isset($_COOKIE['op_visitor'])
    && preg_match('/^[A-Za-z0-9_-]{6,40}$/', (string) $_COOKIE['op_visitor'])) {
    $__visRaw = (string) $_COOKIE['op_visitor'];
}
$__auth = _op_auth_state();
if ($__auth['enabled']) {
    $__vi = _op_cookie_get($__auth['cookie'], 'VISITOR_INFO1_LIVE');
    if (preg_match('/^[A-Za-z0-9_-]{6,40}$/', $__vi)) {
        $__visRaw = $__vi;
    }
}
$__visKey = $__visRaw !== '' ? _op_visitor_key($__visRaw) : '';
$__slot   = $__visKey !== '' ? (int) (crc32($__visKey) % 24) : 0;
$GLOBALS['_op_visitor_raw'] = $__visRaw;
$GLOBALS['_op_home_slot']   = $__slot;

// Function: check if request comes from a bot/crawler based on User-Agent string.
// Returns true if the request is from a bot, false otherwise.
// Used to determine whether to use shared visitor cache for non-browser clients.
if (!function_exists('_op_is_bot')) {
    function _op_is_bot(): bool
    {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|curl|wget|python|httpclient|monitor|headless/i', $ua);
    }
}

// Cache key: keep the request's own visitor when present, otherwise fall back to
// the shared on-disk visitor id that _op_acquire_visitor() uses when cookies
// cannot be set (bots, crawlers, plain curl). Without this fallback the read key
// would always be empty for such clients, so the cache would be written but never
// hit. $__visRaw is intentionally left untouched so first-visit browsers still
// receive their own op_visitor cookie via _op_acquire_visitor() below.
$__cacheVisRaw = $__visRaw;
if ($__cacheVisRaw === '' && !isset($_GET['reroll']) && _op_is_bot()) {
    $__sharedFile = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/home_visitor_shared.txt';
    if (is_file($__sharedFile)) {
        $__sharedRaw = trim((string) @file_get_contents($__sharedFile));
        if (preg_match('/^[A-Za-z0-9_-]{6,40}$/', $__sharedRaw)) {
            $__cacheVisRaw = $__sharedRaw;
        }
    }
}
$__cacheVisKey = $__cacheVisRaw !== '' ? _op_visitor_key($__cacheVisRaw) : '';

$__homeCacheFile = $__cacheVisKey !== ''
    ? (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/home_feed_v28_' . $__cacheVisKey . '.json'
    : '';
$__homeCacheTtl  = defined('CACHE_TTL_METADATA') ? (int) CACHE_TTL_METADATA : 900;

// Serve the feed straight from the on-disk cache. Fresh cache => instant page.
// Stale cache => served as-is now, rebuilt in the background (stale-while-revalidate).
// ?reroll bypasses the cache entirely.
$__homeCacheStale = false;
if ($__homeCacheFile !== '' && !isset($_GET['reroll']) && is_file($__homeCacheFile)) {
    $__cacheRaw  = @file_get_contents($__homeCacheFile);
    $__cacheData = is_string($__cacheRaw) ? json_decode($__cacheRaw, true) : null;
    if (is_array($__cacheData) && !empty($__cacheData['videos']) && is_array($__cacheData['videos'])) {
        $homeFeedVideos  = $__cacheData['videos'];
        $spotlightVideos = is_array($__cacheData['spotlight'] ?? null) ? $__cacheData['spotlight'] : [];
        $featuredVideos  = is_array($__cacheData['featured'] ?? null) ? $__cacheData['featured'] : [];
        $homeShelves     = is_array($__cacheData['shelves'] ?? null) ? $__cacheData['shelves'] : [];
        if (is_array($__cacheData['channels'] ?? null) && $__cacheData['channels'] !== []) {
            $guideChannels = $__cacheData['channels'];
        }
        $homeFeedSource   = (string) ($__cacheData['source'] ?? 'cache');
        $__homeFromCache  = true;
        $__cacheTs        = (int) @filemtime($__homeCacheFile);
        $__homeCacheStale = ($__cacheTs <= 0 || (time() - $__cacheTs) > $__homeCacheTtl);
    }
}

if (!function_exists('_op_debug_scan_feed_nodes')) {
    function _op_debug_scan_feed_nodes(array $node, array &$found, string $path = '$', int $depth = 0): void
    {
        if ($depth > 35 || count($found) >= 30) {
            return;
        }
        foreach ($node as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            $keyString = (string) $key;
            if (preg_match('/(?:Renderer|ViewModel)$/', $keyString) || $keyString === 'lockupViewModel') {
                $entry = [
                    'path' => $path . '.' . $keyString,
                    'keys' => array_slice(array_keys($value), 0, 30),
                ];
                foreach (['videoId', 'contentId', 'entityId', 'contentType'] as $idKey) {
                    if (isset($value[$idKey]) && is_scalar($value[$idKey])) {
                        $entry[$idKey] = (string) $value[$idKey];
                    }
                }
                $found[] = $entry;
                if (count($found) >= 30) {
                    return;
                }
            }
            _op_debug_scan_feed_nodes($value, $found, $path . '.' . $keyString, $depth + 1);
            if (count($found) >= 30) {
                return;
            }
        }
    }
}

if (!function_exists('_op_collect_home_feed_items')) {
    function _op_collect_home_feed_items(array $node, array &$out, int $depth = 0, int $limit = 100): void
    {
        if ($depth > 40 || count($out) >= $limit) {
            return;
        }
        foreach ($node as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            if ($key === 'richItemRenderer') {
                $content = $value['content'] ?? $value;
                if (is_array($content)) {
                    _op_collect_home_feed_items($content, $out, $depth + 1, $limit);
                }
                continue;
            }
            if (in_array($key, [
                'videoRenderer',
                'gridVideoRenderer',
                'compactVideoRenderer',
                'reelItemRenderer',
                'shortsLockupViewModel',
                'lockupViewModel',
            ], true)) {
                if (function_exists('itube_parse_content_item')) {
                    $parsed = itube_parse_content_item([$key => $value]);
                    if (is_array($parsed) && !empty($parsed['id'])) {
                        $ex = _op_feed_extra($value);
                        foreach (['duration', 'description', 'publishedAgo', 'author', 'authorId', 'views'] as $__f) {
                            if (trim((string) ($parsed[$__f] ?? '')) === '' && $ex[$__f] !== '') {
                                $parsed[$__f] = $ex[$__f];
                            }
                        }
                        if (!empty($ex['isLive'])) {
                            $parsed['isLive'] = true;
                        }
                        if (!empty($ex['isUpcoming'])) {
                            $parsed['isUpcoming'] = true;
                        }
                        if (!empty($ex['isShort'])) {
                            $parsed['isShort'] = true;
                        }
                        if (!empty($ex['badges']) && empty($parsed['badges'])) {
                            $parsed['badges'] = $ex['badges'];
                        }
                        $out[] = $parsed;
                    }
                }
                if (count($out) >= $limit) {
                    return;
                }
                if ($key === 'lockupViewModel' && function_exists('itube_parse_content_item')) {
                    continue;
                }
                continue;
            }
            _op_collect_home_feed_items($value, $out, $depth + 1, $limit);
            if (count($out) >= $limit) {
                return;
            }
        }
    }
}

if (!function_exists('_op_b64url_decode')) {
    function _op_b64url_decode(string $s): string
    {
        $s = urldecode($s);
        $d = base64_decode(strtr($s, '-_', '+/'), false);
        return is_string($d) ? $d : '';
    }
}
if (!function_exists('_op_b64url_encode')) {
    function _op_b64url_encode(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }
}
if (!function_exists('_op_pb_varint')) {
    function _op_pb_varint(int $n): string
    {
        $out = '';
        do {
            $byte = $n & 0x7F;
            $n = ($n >> 7) & 0x01FFFFFFFFFFFFFF;
            if ($n !== 0) {
                $byte |= 0x80;
            }
            $out .= chr($byte);
        } while ($n !== 0);
        return $out;
    }
}
if (!function_exists('_op_pb_read_varint')) {
    function _op_pb_read_varint(string $b, int &$i): ?int
    {
        $len = strlen($b);
        $shift = 0;
        $val = 0;
        while ($i < $len) {
            $c = ord($b[$i++]);
            if ($shift < 64) {
                $val |= ($c & 0x7F) << $shift;
            }
            if (($c & 0x80) === 0) {
                return $val;
            }
            $shift += 7;
            if ($shift > 70) {
                return null;
            }
        }
        return null;
    }
}
if (!function_exists('_op_pb_parse')) {
    function _op_pb_parse(string $b): ?array
    {
        $i = 0;
        $len = strlen($b);
        $out = [];
        while ($i < $len) {
            $start = $i;
            $key = _op_pb_read_varint($b, $i);
            if ($key === null) {
                return null;
            }
            $field = $key >> 3;
            $wire = $key & 7;
            if ($wire === 0) {
                $v = _op_pb_read_varint($b, $i);
                if ($v === null) {
                    return null;
                }
            } elseif ($wire === 1) {
                if ($i + 8 > $len) {
                    return null;
                }
                $v = substr($b, $i, 8);
                $i += 8;
            } elseif ($wire === 2) {
                $l = _op_pb_read_varint($b, $i);
                if ($l === null || $l < 0 || $i + $l > $len) {
                    return null;
                }
                $v = substr($b, $i, $l);
                $i += $l;
            } elseif ($wire === 5) {
                if ($i + 4 > $len) {
                    return null;
                }
                $v = substr($b, $i, 4);
                $i += 4;
            } else {
                return null;
            }
            $out[] = [$field, $wire, $v, substr($b, $start, $i - $start)];
        }
        return $out;
    }
}
if (!function_exists('_op_pb_ld')) {
    function _op_pb_ld(int $field, string $data): string
    {
        return _op_pb_varint(($field << 3) | 2) . _op_pb_varint(strlen($data)) . $data;
    }
}
if (!function_exists('_op_pb_first')) {
    function _op_pb_first(string $bytes, int $field): ?string
    {
        $f = _op_pb_parse($bytes);
        if ($f === null) {
            return null;
        }
        foreach ($f as $e) {
            if ($e[0] === $field && $e[1] === 2) {
                return (string) $e[2];
            }
        }
        return null;
    }
}
if (!function_exists('_op_pb_filter')) {
    function _op_pb_filter(string $bytes, array $schema): string
    {
        $f = _op_pb_parse($bytes);
        if ($f === null) {
            return '';
        }
        $out = '';
        foreach ($f as [$field, $wire, $val, $raw]) {
            if (!array_key_exists($field, $schema)) {
                continue;
            }
            $child = $schema[$field];
            if (is_array($child) && $wire === 2) {
                $out .= _op_pb_ld($field, _op_pb_filter((string) $val, $child));
            } else {
                $out .= $raw;
            }
        }
        return $out;
    }
}
if (!function_exists('_op_continuation_to_web')) {
    function _op_continuation_to_web(string $continuation): ?string
    {
        $F_WRAP = 80226972;
        $F_APPEND_CONT = 15;
        $F_APPEND_ACTION = 318126543;

        $outer = _op_b64url_decode($continuation);
        if ($outer === '') {
            return null;
        }
        $bcw = _op_pb_first($outer, $F_WRAP);
        if ($bcw === null) {
            return null;
        }
        $encAction = _op_pb_first($bcw, 3);
        if ($encAction === null) {
            return null;
        }
        $typeWrapper = _op_b64url_decode($encAction);
        $appendCont = _op_pb_first($typeWrapper, $F_APPEND_CONT);
        if ($appendCont === null) {
            return null;
        }
        $browseCont = _op_b64url_decode($appendCont);
        if (_op_pb_parse($browseCont) === null) {
            return null;
        }

        $timing = [1 => null, 2 => null, 3 => null];
        $schema = [
            3  => null,
            11 => [1 => [1 => null, 2 => null, 3 => null]],
            12 => [1 => null, 2 => null, 3 => $timing, 4 => $timing],
        ];
        $clean = _op_pb_filter($browseCont, $schema);
        if ($clean === '') {
            return null;
        }
        $clean .= _op_pb_ld($F_APPEND_ACTION, "\x08\x00");

        $newType = _op_pb_ld($F_APPEND_CONT, _op_b64url_encode($clean));
        $newBcw = _op_pb_ld(2, 'FEwhat_to_watch')
            . _op_pb_ld(3, _op_b64url_encode($newType))
            . _op_pb_ld(35, 'browse-feedFEwhat_to_watch');

        return _op_b64url_encode(_op_pb_ld($F_WRAP, $newBcw));
    }
}
if (!function_exists('_op_uleb128')) {
    function _op_uleb128(int $n): string
    {
        $o = '';
        do {
            $b = $n & 0x7F;
            $n >>= 7;
            if ($n !== 0) {
                $b |= 0x80;
            }
            $o .= chr($b);
        } while ($n !== 0);
        return $o;
    }
}
if (!function_exists('_op_b64url_nopad')) {
    function _op_b64url_nopad(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
}
if (!function_exists('_op_gen_visitor')) {
    function _op_gen_visitor(string $raw): string
    {
        return _op_b64url_nopad(
            chr(1 << 3 | 2) . _op_uleb128(strlen($raw)) . $raw .
            chr(5 << 3 | 0) . _op_uleb128(time())
        );
    }
}
if (!function_exists('_op_gen_visitor2')) {
    function _op_gen_visitor2(string $raw, string $gl = 'US'): string
    {
        $localeInner = chr(3 << 3 | 2) . chr(0) . chr(4 << 3 | 0) . _op_uleb128(17);
        $locale = chr(1 << 3 | 2) . _op_uleb128(strlen($gl)) . $gl .
                  chr(2 << 3 | 2) . _op_uleb128(strlen($localeInner)) . $localeInner;
        return _op_b64url_nopad(
            chr(1 << 3 | 2) . _op_uleb128(strlen($raw)) . $raw .
            chr(5 << 3 | 0) . _op_uleb128(time()) .
            chr(6 << 3 | 2) . _op_uleb128(strlen($locale)) . $locale
        );
    }
}
if (!function_exists('_op_visitor_raw')) {
    function _op_visitor_raw(string $visitorData): string
    {
        $b = strtr(urldecode($visitorData), '-_', '+/');
        $b .= str_repeat('=', (4 - strlen($b) % 4) % 4);
        $d = (string) base64_decode($b, false);
        return explode('(', substr($d, 2))[0];
    }
}
if (!function_exists('_op_rehike_post')) {
    function _op_rehike_post(string $action, array $payload, string $clientName, string $clientVersion, string $ua, string $visitorData = '', string $platform = 'DESKTOP'): ?array
    {
        $base = defined('INNERTUBE_BASE_URL')
            ? rtrim((string) INNERTUBE_BASE_URL, '/') . '/'
            : 'https://www.youtube.com/youtubei/v1/';
        $key = defined('INNERTUBE_API_KEY') ? (string) INNERTUBE_API_KEY : 'AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8';

        $client = [
            'hl' => 'en',
            'gl' => 'US',
            'clientName' => $clientName,
            'clientVersion' => $clientVersion,
            'userAgent' => $ua,
            'platform' => $platform,
        ];
        $rawVis = '';
        if ($visitorData !== '') {
            $rawVis = strlen($visitorData) <= 40 ? $visitorData : _op_visitor_raw($visitorData);
        }
        if ($rawVis !== '') {
            $client['visitorData'] = _op_gen_visitor2($rawVis, 'US');
        }
        $body = $payload + [
            'context' => [
                'client' => $client,
                'user' => ['lockedSafetyMode' => false],
                'request' => ['useSsl' => true, 'internalExperimentFlags' => [], 'consistencyTokenJars' => []],
            ],
        ];
        $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return null;
        }

        $clientIds = ['WEB' => '1', 'TVHTML5' => '7'];
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'Origin: https://www.youtube.com',
            'Referer: https://www.youtube.com/',
            'X-YouTube-Client-Name: ' . ($clientIds[$clientName] ?? '1'),
            'X-YouTube-Client-Version: ' . $clientVersion,
            'User-Agent: ' . $ua,
        ];
        if ($rawVis !== '') {
            $headers[] = 'X-Goog-Visitor-Id: ' . _op_gen_visitor($rawVis);
        }
        $authHeaders = ($action === 'browse' && empty($GLOBALS['_op_auth_off'])) ? _op_auth_headers() : [];
        $authApplied = $authHeaders !== [];
        if ($authApplied) {
            $headers = array_merge($headers, $authHeaders);
        }

        $ch = curl_init($base . $action . '?key=' . rawurlencode($key) . '&prettyPrint=false');
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if (function_exists('_itube_ssl_opts')) {
            _itube_ssl_opts($ch);
        }
        if (function_exists('_itube_proxy_opts')) {
            _itube_proxy_opts($ch);
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        unset($ch);

        $data = ($code === 200 && is_string($raw) && $raw !== '') ? json_decode($raw, true) : null;
        $GLOBALS['_op_net_log'][] = [
            'via' => 'direct', 'action' => $action, 'client' => $clientName, 'auth' => $authApplied,
            'http' => $code, 'curl_error' => $cerr, 'bytes' => is_string($raw) ? strlen($raw) : 0,
            'ok' => is_array($data),
        ];
        return is_array($data) ? $data : null;
    }
}
if (!function_exists('_op_node_text')) {
    function _op_node_text($n): string
    {
        if (!is_array($n)) {
            return is_string($n) ? $n : '';
        }
        if (isset($n['simpleText'])) {
            return (string) $n['simpleText'];
        }
        if (isset($n['content']) && is_string($n['content'])) {
            return $n['content'];
        }
        $t = '';
        foreach (($n['runs'] ?? []) as $r) {
            if (is_array($r)) {
                $t .= (string) ($r['text'] ?? '');
            }
        }
        return $t;
    }
}
if (!function_exists('_op_rehike_home_shelves')) {
    function _op_rehike_home_shelves(string $visitor = ''): array
    {
        $res = ['videos' => [], 'shelves' => [], 'visitor' => '', 'error' => '', 'tv_debug' => null];
        $tvVer  = '7.20250309.10.00';
        $tvUa   = 'Mozilla/5.0 (ChromiumStylePlatform) Cobalt/Version';
        $webVer = defined('INNERTUBE_CLIENT_VER') ? (string) INNERTUBE_CLIENT_VER : '2.20250928.01.00';
        $webUa  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';
        $res['visitor'] = $visitor;

        $tv = _op_rehike_post('browse', ['browseId' => 'FEwhat_to_watch'], 'TVHTML5', $tvVer, $tvUa, $visitor, 'TV');
        if (!is_array($tv)) {
            $res['error'] = 'tv_request_failed';
            return $res;
        }
        $res['tv_debug'] = [
            'top_keys' => array_slice(array_keys($tv), 0, 12),
            'snippet' => mb_substr((string) json_encode($tv, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 700),
        ];

        $cont = null;
        $conts = $tv['contents']['tvBrowseRenderer']['content']['tvSurfaceContentRenderer']['content']['sectionListRenderer']['continuations'] ?? [];
        if (is_array($conts)) {
            foreach ($conts as $c) {
                if (is_array($c) && isset($c['nextContinuationData']['continuation'])) {
                    $cont = (string) $c['nextContinuationData']['continuation'];
                }
            }
        }
        if ($cont === null || $cont === '') {
            $res['error'] = 'no_tv_continuation';
            return $res;
        }
        $webCont = _op_continuation_to_web($cont);
        if ($webCont === null) {
            $res['error'] = 'continuation_convert_failed';
            return $res;
        }
        $web = _op_rehike_post('browse', ['continuation' => $webCont], 'WEB', $webVer, $webUa, $visitor, 'DESKTOP');
        if (!is_array($web)) {
            $res['error'] = 'web_continuation_failed';
            return $res;
        }
        $items = [];
        foreach (($web['onResponseReceivedActions'] ?? []) as $act) {
            foreach (($act['appendContinuationItemsAction']['continuationItems'] ?? []) as $it) {
                if (is_array($it)) {
                    $items[] = $it;
                }
            }
        }
        if ($items === []) {
            $res['error'] = 'no_continuation_items';
            return $res;
        }

        $shelfIndex = 0;
        foreach ($items as $it) {
            $rich = $it['richSectionRenderer']['content']['richShelfRenderer'] ?? null;
            $title = '';
            $subtitle = '';
            $shelfUrl = '';
            $shelfThumb = '';
            $node = [$it];
            if (is_array($rich)) {
                $title    = trim(_op_node_text($rich['title'] ?? null));
                $subtitle = trim(_op_node_text($rich['subtitle'] ?? null));
                $ep = is_array($rich['endpoint'] ?? null) ? $rich['endpoint'] : [];
                $shelfUrl = (string) ($ep['commandMetadata']['webCommandMetadata']['url']
                    ?? ($ep['browseEndpoint']['canonicalBaseUrl'] ?? ''));
                $th = $rich['thumbnail']['thumbnails'] ?? ($rich['thumbnail']['sources'] ?? null);
                if (is_array($th) && $th !== []) {
                    $last = end($th);
                    $shelfThumb = is_array($last) ? (string) ($last['url'] ?? '') : '';
                }
                $node = is_array($rich['contents'] ?? null) ? $rich['contents'] : [];
            }
            $found = [];
            _op_collect_home_feed_items($node, $found, 0, 40);
            if ($found === []) {
                continue;
            }
            foreach ($found as &$v) {
                $v['shelf'] = $title;
                $v['shelfSubtitle'] = $subtitle;
                $v['shelfUrl'] = $shelfUrl;
                $v['shelfThumb'] = $shelfThumb;
                $v['shelfIndex'] = $shelfIndex;
            }
            unset($v);
            $res['videos'] = array_merge($res['videos'], $found);
            $shelfIndex++;
        }
        return $res;
    }
}
if (!function_exists('_op_rehike_home_modern')) {
    function _op_rehike_home_modern(string $visitor = ''): array
    {
        $webVer = defined('INNERTUBE_CLIENT_VER') ? (string) INNERTUBE_CLIENT_VER : '2.20250928.01.00';
        $webUa  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';
        $data = _op_rehike_post('browse', ['browseId' => 'FEwhat_to_watch'], 'WEB', $webVer, $webUa, $visitor, 'DESKTOP');
        if (!is_array($data)) {
            return ['videos' => [], 'response' => null, 'error' => 'web_request_failed'];
        }
        $grid = $data['contents']['twoColumnBrowseResultsRenderer']['tabs'][0]['tabRenderer']['content']['richGridRenderer'] ?? null;
        $found = [];
        _op_collect_home_feed_items(is_array($grid) ? $grid : $data, $found, 0, OP_HOME_FEED_MAX);
        foreach ($found as &$v) {
            $v['shelf'] = '';
            $v['shelfIndex'] = 0;
        }
        unset($v);
        return ['videos' => $found, 'response' => $data, 'error' => $found === [] ? 'no_cards' : ''];
    }
}
if (!function_exists('_op_home_seed_videos')) {
    function _op_home_seed_videos(string $visitor, int $want = 2): array
    {
        $webVer = defined('INNERTUBE_CLIENT_VER') ? (string) INNERTUBE_CLIENT_VER : '2.20250928.01.00';
        $webUa  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';
        $topics = ['music', 'gaming', 'news', 'sports', 'comedy', 'technology'];
        $bucket = intdiv(time(), 600);
        $seeds = [];
        $used = [];
        for ($k = 0; $k < count($topics) && count($seeds) < $want; $k++) {
            $topic = $topics[($bucket + $k + (int) ($GLOBALS['_op_home_slot'] ?? 0)) % count($topics)];
            if (isset($used[$topic])) {
                continue;
            }
            $used[$topic] = true;
            $data = _op_rehike_post('search', ['query' => $topic], 'WEB', $webVer, $webUa, $visitor, 'DESKTOP');
            if (!is_array($data)) {
                continue;
            }
            $found = [];
            _op_collect_home_feed_items($data, $found, 0, 20);
            $found = _op_filter_home_recommendations($found, 6);
            $taken = 0;
            foreach ($found as $v) {
                if ($taken >= 2 || count($seeds) >= $want) {
                    break;
                }
                $seeds[$v['id']] = ['id' => $v['id'], 'title' => (string) ($v['title'] ?? '')];
                $taken++;
            }
        }
        return array_values($seeds);
    }
}
if (!function_exists('_op_home_related_feed')) {
    /** @return array{videos:array,seeds:array,error:string} */
    function _op_home_related_feed(string $visitor = '', int $perSeed = 12): array
    {
        $webVer = defined('INNERTUBE_CLIENT_VER') ? (string) INNERTUBE_CLIENT_VER : '2.20250928.01.00';
        $webUa  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';
        $seeds = _op_home_seed_videos($visitor, 2);
        if ($seeds === []) {
            return ['videos' => [], 'seeds' => [], 'error' => 'no_seed_videos'];
        }
        $seedIds = [];
        foreach ($seeds as $sd) {
            $seedIds[$sd['id']] = true;
        }
        $groups = [];
        $seen = [];
        foreach ($seeds as $idx => $sd) {
            $data = _op_rehike_post('next', ['videoId' => $sd['id']], 'WEB', $webVer, $webUa, $visitor, 'DESKTOP');
            if (!is_array($data)) {
                continue;
            }
            $node = $data['contents']['twoColumnWatchNextResults']['secondaryResults'] ?? $data;
            $found = [];
            _op_collect_home_feed_items(is_array($node) ? $node : $data, $found, 0, 30);
            $found = _op_filter_home_recommendations($found, 24);
            $list = [];
            foreach ($found as $v) {
                $id = (string) $v['id'];
                if (isset($seedIds[$id]) || isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $v['shelf'] = $sd['title'] !== '' ? $sd['title'] : '';
                $v['shelfIndex'] = $idx;
                $list[] = $v;
                if (count($list) >= $perSeed) {
                    break;
                }
            }
            if ($list !== []) {
                $groups[] = $list;
            }
        }
        $videos = [];
        for ($i = 0; $i < $perSeed; $i++) {
            foreach ($groups as $g) {
                if (isset($g[$i])) {
                    $videos[] = $g[$i];
                }
            }
        }
        return ['videos' => $videos, 'seeds' => array_column($seeds, 'id'), 'error' => $videos === [] ? 'no_related' : ''];
    }
}
if (!function_exists('_op_is_bot')) {
    function _op_is_bot(): bool
    {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|curl|wget|python|httpclient|monitor|headless/i', $ua);
    }
}
if (!function_exists('_op_warm_rate_ok')) {
    function _op_warm_rate_ok(int $max = 20): bool
    {
        $f = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/home_warm_rate.json';
        $bucket = intdiv(time(), 60);
        $d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
        if (!is_array($d) || (int) ($d['b'] ?? 0) !== $bucket) {
            $d = ['b' => $bucket, 'n' => 0];
        }
        if ((int) $d['n'] >= $max) {
            return false;
        }
        $d['n'] = (int) $d['n'] + 1;
        @file_put_contents($f, json_encode($d), LOCK_EX);
        return true;
    }
}
if (!function_exists('_op_new_visitor_raw')) {
    function _op_new_visitor_raw(): string
    {
        $webVer = defined('INNERTUBE_CLIENT_VER') ? (string) INNERTUBE_CLIENT_VER : '2.20250928.01.00';
        $webUa  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/116.0.0.0 Safari/537.36';
        $GLOBALS['_op_auth_off'] = true;
        $r  = _op_rehike_post('browse', ['browseId' => 'FEwhat_to_watch'], 'WEB', $webVer, $webUa, '', 'DESKTOP');
        unset($GLOBALS['_op_auth_off']);
        $vd = is_array($r) ? (string) ($r['responseContext']['visitorData'] ?? '') : '';
        $raw = $vd !== '' ? _op_visitor_raw($vd) : '';
        return preg_match('/^[A-Za-z0-9_-]{6,40}$/', $raw) ? $raw : '';
    }
}
if (!function_exists('_op_acquire_visitor')) {
    function _op_acquire_visitor(): string
    {
        $dir = defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir();
        $canCookie = !headers_sent() && !_op_is_bot();
        $shared = $dir . '/home_visitor_shared.txt';
        if (!$canCookie && is_file($shared)) {
            $raw = trim((string) @file_get_contents($shared));
            if (preg_match('/^[A-Za-z0-9_-]{6,40}$/', $raw)) {
                return $raw;
            }
        }
        $raw = _op_new_visitor_raw();
        if ($raw === '') {
            return '';
        }
        if ($canCookie) {
            setcookie('op_visitor', $raw, [
                'expires'  => time() + 86400 * 180,
                'path'     => '/',
                'samesite' => 'Lax',
            ]);
        } else {
            @file_put_contents($shared, $raw, LOCK_EX);
        }
        return $raw;
    }
}
if (!function_exists('_op_player_sts')) {
    function _op_player_sts(): int
    {
        $f = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/player_sts.json';
        if (is_file($f) && (time() - filemtime($f)) < 18000) {
            $c = json_decode((string) @file_get_contents($f), true);
            if (is_array($c) && !empty($c['sts'])) {
                return (int) $c['sts'];
            }
        }
        $get = static function (string $url): string {
            $ch = curl_init($url);
            if ($ch === false) {
                return '';
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_ENCODING => '',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
            ]);
            if (function_exists('_itube_ssl_opts')) {
                _itube_ssl_opts($ch);
            }
            if (function_exists('_itube_proxy_opts')) {
                _itube_proxy_opts($ch);
            }
            $r = curl_exec($ch);
            unset($ch);
            return is_string($r) ? $r : '';
        };
        $html = $get('https://www.youtube.com/embed/jNQXAC9IVRw?hl=en&gl=US');
        if (!preg_match('#/s/player/[a-zA-Z0-9/\-_.]*base.js#', $html, $m)) {
            return 0;
        }
        $js = $get('https://www.youtube.com' . str_replace('player_embed', 'player', $m[0]));
        if (!preg_match('/signatureTimestamp:?\s*([0-9]+)/', $js, $mm)) {
            return 0;
        }
        @file_put_contents($f, json_encode(['sts' => (int) $mm[1]]), LOCK_EX);
        return (int) $mm[1];
    }
}
if (!function_exists('_op_gc_visitor_files')) {
    function _op_gc_visitor_files(int $maxAge = 1209600): void
    {
        $dir = defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir();
        $files = array_merge(
            glob($dir . '/home_feed_v28_*.json') ?: [],
            glob($dir . '/home_feed_v27_*.json') ?: [],
            glob($dir . '/home_feed_v26_*.json') ?: [],
            glob($dir . '/home_feed_v25_*.json') ?: [],
            glob($dir . '/home_feed_v24_*.json') ?: [],
            glob($dir . '/home_visitor_*.warm') ?: [],
            glob($dir . '/home_feed_v22_s*.json') ?: [],
            glob($dir . '/home_visitor_s[0-9]*.txt') ?: []
        );
        foreach ($files as $f) {
            if (is_file($f) && (time() - (int) @filemtime($f)) > $maxAge) {
                @unlink($f);
            }
        }
    }
}
if (!function_exists('_op_warm_visitor')) {
    function _op_warm_visitor(int $slot, string $visitor): array
    {
        $res = ['ok' => false, 'seed' => '', 'topic' => '', 'http' => 0, 'error' => ''];
        $webVer = defined('INNERTUBE_CLIENT_VER') ? (string) INNERTUBE_CLIENT_VER : '2.20250928.01.00';
        $webUa  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';
        $seed = 'jNQXAC9IVRw';
        $res['seed'] = $seed;

        $player = _op_rehike_post('player', [
            'videoId' => $seed,
            'racyCheckOk' => true,
            'contentCheckOk' => true,
            'playbackContext' => ['contentPlaybackContext' => array_filter([
                'autoCaptionsDefaultOn' => false,
                'autonavState' => 'STATE_OFF',
                'html5Preference' => 'HTML5_PREF_WANTS',
                'lactMilliseconds' => '13407',
                'playerHeightPixels' => 1080,
                'playerWidthPixels' => 1920,
                'signatureTimestamp' => _op_player_sts() ?: null,
            ], static fn($x) => $x !== null)],
        ], 'WEB', $webVer, $webUa, $visitor, 'DESKTOP');
        $base = is_array($player) ? (string) ($player['playbackTracking']['videostatsPlaybackUrl']['baseUrl'] ?? '') : '';
        if ($base === '') {
            $res['error'] = 'no_videostats_url';
            return $res;
        }
        $q = [];
        parse_str((string) parse_url($base, PHP_URL_QUERY), $q);
        $cpn = (string) ($q['cpn'] ?? '');
        if ($cpn === '') {
            $cpn = substr(strtr(base64_encode(random_bytes(12)), '+/', '-_'), 0, 16);
        }
        $params = [
            'ns' => $q['ns'] ?? 'yt', 'el' => $q['el'] ?? 'detailpage', 'cpn' => $cpn,
            'docid' => $q['docid'] ?? $seed, 'ver' => '2', 'referrer' => 'https://www.youtube.com/',
            'ei' => $q['ei'] ?? '', 'of' => $q['of'] ?? '', 'euri' => '', 'lact' => '622', 'mos' => '0',
            'vm' => $q['vm'] ?? '', 'len' => $q['len'] ?? '', 'fexp' => $q['fexp'] ?? '',
            'feature' => 'g-high-crv',
        ];
        $url = 'https://www.youtube.com/api/stats/playback?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        $ch = curl_init($url);
        if ($ch === false) {
            $res['error'] = 'curl_init';
            return $res;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => [
                'X-Goog-Visitor-Id: ' . _op_gen_visitor($visitor),
                'Cookie: VISITOR_INFO1_LIVE=' . $visitor . '; ',
                'User-Agent: ' . $webUa,
                'Referer: https://www.youtube.com/',
            ],
        ]);
        if (function_exists('_itube_ssl_opts')) {
            _itube_ssl_opts($ch);
        }
        if (function_exists('_itube_proxy_opts')) {
            _itube_proxy_opts($ch);
        }
        curl_exec($ch);
        $res['http'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $res['error'] = curl_error($ch);
        $res['ok'] = $res['http'] >= 200 && $res['http'] < 400;
        unset($ch);
        return $res;
    }
}

if (!function_exists('_op_home_build_feed')) {
    /**
     * Build and fully normalize the home feed for a visitor.
     *
     * Extracted from the request path so the stale-while-revalidate handler can
     * rebuild the exact same feed in the background without duplicating logic.
     *
     * @return array{videos:array,source:string,attempts:array}
     */
    function _op_home_build_feed(string $rehikeVisitor): array
    {
        $videos   = [];
        $source   = 'none';
        $attempts = [];

        for ($__try = 1; $__try <= 1 && $videos === []; $__try++) {
            $rehike = _op_rehike_home_shelves($rehikeVisitor);
            if ($rehike['visitor'] !== '') {
                $rehikeVisitor = $rehike['visitor'];
            }
            $shelfVideos = _op_filter_home_recommendations($rehike['videos'], OP_HOME_FEED_MAX);
            $attempts[] = [
                'source' => 'rehike_shelves',
                'try' => $__try,
                'parsed' => count($rehike['videos']),
                'valid' => count($shelfVideos),
                'error' => $rehike['error'],
                'tv_debug' => $rehike['tv_debug'] ?? null,
            ];
            if ($shelfVideos !== []) {
                $videos = $shelfVideos;
                $source = 'rehike_shelves';
            }
        }

        if ($videos === []) {
            $modern = _op_rehike_home_modern($rehikeVisitor);
            $modernVideos = _op_filter_home_recommendations($modern['videos'], OP_HOME_FEED_MAX);
            $debugNodes = [];
            if ($modernVideos === [] && is_array($modern['response'])) {
                _op_debug_scan_feed_nodes($modern['response'], $debugNodes);
            }
            $attempts[] = [
                'source' => 'rehike_modern',
                'parsed' => count($modern['videos']),
                'valid' => count($modernVideos),
                'error' => $modern['error'],
                'debug_nodes' => $debugNodes,
            ];
            if ($modernVideos !== []) {
                $videos = $modernVideos;
                $source = 'rehike_modern';
            }
        }

        if ($videos === []) {
            $related = _op_home_related_feed($rehikeVisitor, 12);
            $relatedVideos = _op_filter_home_recommendations($related['videos'], OP_HOME_FEED_MAX);
            $attempts[] = [
                'source' => 'related_to_real_videos',
                'seeds' => $related['seeds'],
                'parsed' => count($related['videos']),
                'valid' => count($relatedVideos),
                'error' => $related['error'],
            ];
            if ($relatedVideos !== []) {
                $videos = $relatedVideos;
                $source = 'related_to_real_videos';
            }
        }

        if ($videos === []) {
            return ['videos' => [], 'source' => $source, 'attempts' => $attempts];
        }

        $seen = [];
        $videos = array_values(array_filter($videos, static function ($v) use (&$seen) {
            if (!is_array($v) || empty($v['id']) || isset($seen[$v['id']])) {
                return false;
            }
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $v['id'])) {
                return false;
            }
            $title = (string) ($v['title'] ?? '');
            if ($title === '' || preg_match('/\bview full playlist\b/i', $title)) {
                return false;
            }
            if (preg_match('/\bview full playlist\b/i', (string) ($v['views'] ?? ''))) {
                return false;
            }
            $seen[$v['id']] = true;
            return true;
        }));

        $videos = array_slice($videos, 0, OP_HOME_FEED_MAX);
        _op_finalize_feed($videos, OP_HOME_ENRICH_MAX);
        $videos = _op_filter_home_recommendations($videos, OP_HOME_FEED_MAX);

        return ['videos' => $videos, 'source' => $source, 'attempts' => $attempts];
    }
}

if (empty($__homeFromCache)) {
    $rehikeVisitor = $__visRaw;
    if ($rehikeVisitor === '') {
        $rehikeVisitor = _op_acquire_visitor();
        if ($rehikeVisitor !== '') {
            $__visRaw = $rehikeVisitor;
            $__visKey = _op_visitor_key($__visRaw);
            $__slot   = (int) (crc32($__visKey) % 24);
            $GLOBALS['_op_visitor_raw'] = $__visRaw;
            $GLOBALS['_op_home_slot']   = $__slot;
            $__homeCacheFile = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/home_feed_v28_' . $__visKey . '.json';
        }
    }
    if (mt_rand(1, 50) === 1) {
        _op_gc_visitor_files();
    }

    $__built = _op_home_build_feed($rehikeVisitor);
    $homeFeedVideos   = $__built['videos'];
    $homeFeedSource   = $__built['source'];
    $homeFeedAttempts = $__built['attempts'];
}

if (!function_exists('_resolve_channel_handle')) {
    function _resolve_channel_handle(string $handle): ?string
    {
        if (!defined('INNERTUBE_BASE_URL') || !defined('INNERTUBE_API_KEY')) {
            return null;
        }
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => INNERTUBE_BASE_URL . 'navigation/resolve_url?key=' . INNERTUBE_API_KEY . '&prettyPrint=false',
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 4,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode([
                'url'     => 'https://www.youtube.com/' . ltrim($handle, '/'),
                'context' => function_exists('innertube_context') ? innertube_context() : new stdClass(),
            ], JSON_UNESCAPED_SLASHES),
        ]);
        if (function_exists('_itube_ssl_opts')) {
            _itube_ssl_opts($ch);
        }
        if (function_exists('_itube_proxy_opts')) {
            _itube_proxy_opts($ch);
        }
        $res = curl_exec($ch);
        unset($ch);
        $d = json_decode((string) $res, true);
        $id = is_array($d) ? ($d['endpoint']['browseEndpoint']['browseId'] ?? null) : null;
        return (is_string($id) && preg_match('/^UC[A-Za-z0-9_-]{22}$/', $id)) ? $id : null;
    }
}

if (!function_exists('_channel_meta')) {
    function _channel_meta(string $browseId): ?array
    {
        $raw = null;
        if (function_exists('innertube_request')) {
            $raw = innertube_request('browse', ['browseId' => $browseId])['data'] ?? null;
        }
        if (!is_array($raw) && function_exists('innertube_post')) {
            $raw = innertube_post('browse', ['browseId' => $browseId]);
        }
        if (!is_array($raw)) {
            return null;
        }
        $m = $raw['metadata']['channelMetadataRenderer'] ?? null;
        if (!is_array($m) || empty($m['title'])) {
            return null;
        }
        $cleanTitle = _op_clean_author((string) $m['title']);
        if ($cleanTitle === '') {
            return null;
        }
        $avatar = function_exists('default_avatar')
            ? default_avatar(_op_pick_thumb_url($m['avatar']['thumbnails'] ?? []))
            : '';
        $subs = '';
        array_walk_recursive($raw, static function ($val, $key) use (&$subs) {
            if ($subs !== '' || $key !== 'subscriberCountText') {
                return;
            }
            $subs = is_array($val) ? (string) ($val['simpleText'] ?? '') : (string) $val;
        });
        return [
            'id'     => $browseId,
            'title'  => $cleanTitle,
            'avatar' => _op_normalize_avatar_url($avatar),
            'subs'   => $subs,
        ];
    }
}

if (!function_exists('get_popular_channels')) {
    function get_popular_channels(int $limit = 5): array
    {
        $cacheDir  = defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir();
        $cacheFile = $cacheDir . '/guide_channels.json';
        $ttl       = defined('CACHE_TTL_CHANNEL') ? CACHE_TTL_CHANNEL : 86400;
        if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
            $c = json_decode((string) file_get_contents($cacheFile), true);
            if (is_array($c) && $c !== []) {
                return array_slice($c, 0, $limit);
            }
        }
        $handles = [
            '@MrBeast', '@markiplier', '@PewDiePie', '@LinusTechTips', '@vanoss',
            '@JackSepticEye', '@Vsauce', '@smosh',
        ];
        $channels = [];
        foreach ($handles as $h) {
            $id = _resolve_channel_handle($h);
            if ($id === null) {
                continue;
            }
            $meta = _channel_meta($id);
            if ($meta === null) {
                continue;
            }
            $channels[] = $meta;
            if (count($channels) >= $limit) {
                break;
            }
        }
        if ($channels !== []) {
            @file_put_contents($cacheFile, json_encode($channels, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        return array_slice($channels, 0, $limit);
    }
}

// Cold start only: never block a cache-served (or about-to-warm) response on
// the 8 sequential browse lookups get_popular_channels() performs.
if ($guideChannels === [] && empty($__homeFromCache)) {
    $guideChannels = get_popular_channels(5);
}

if (empty($__homeFromCache)) {
    $spotlightVideos = _op_build_mixed_spotlight(
        $spotlightVideos !== [] ? array_merge($spotlightVideos, $homeFeedVideos) : $homeFeedVideos,
        4
    );
    $featuredVideos = _op_build_featured_videos($homeFeedVideos, 3);
    $homeShelves = _op_group_shelves($homeFeedVideos);
}

// Persist the freshly built feed so the next request is served straight from
// disk. Best-effort: a failed write must never affect the response.
if (empty($__homeFromCache) && $__homeCacheFile !== '' && $homeFeedVideos !== []) {
    $__cachePayload = json_encode([
        'ts'        => time(),
        'source'    => $homeFeedSource,
        'videos'    => $homeFeedVideos,
        'spotlight' => $spotlightVideos,
        'featured'  => $featuredVideos,
        'shelves'   => $homeShelves,
        'channels'  => $guideChannels,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (is_string($__cachePayload)) {
        @file_put_contents($__homeCacheFile, $__cachePayload, LOCK_EX);
    }
}

// Stale-while-revalidate: the stale feed was already rendered above, so rebuild
// it after the response is flushed instead of making the visitor wait for it.
if ($__homeCacheStale && $__homeCacheFile !== '') {
    $__swrFile = $__homeCacheFile;
    $__swrVis  = $__visRaw;
    register_shutdown_function(static function () use ($__swrFile, $__swrVis) {
        @ignore_user_abort(true);
        @set_time_limit(120);
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        try {
            $cut = _op_home_build_feed($__swrVis);
            if (empty($cut['videos']) || !is_array($cut['videos'])) {
                return;
            }
            $vids    = $cut['videos'];
            $payload = json_encode([
                'ts'        => time(),
                'source'    => $cut['source'],
                'videos'    => $vids,
                'spotlight' => _op_build_mixed_spotlight($vids, 4),
                'featured'  => _op_build_featured_videos($vids, 3),
                'shelves'   => _op_group_shelves($vids),
                'channels'  => get_popular_channels(5),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($payload)) {
                @file_put_contents($__swrFile, $payload, LOCK_EX);
            }
        } catch (\Throwable $e) {
            // Silent: a background refresh must never surface an error.
        }
    });
}

$__warmFile  = $__visKey !== '' ? (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/home_visitor_' . $__visKey . '.warm' : '';
$__warmState = ($__warmFile !== '' && is_file($__warmFile)) ? json_decode((string) @file_get_contents($__warmFile), true) : null;
$__needWarm  = $__visRaw !== '' && $__warmFile !== '' && (
    !is_array($__warmState)
    || (($__warmState['state'] ?? '') !== 'ok' && (time() - (int) ($__warmState['ts'] ?? 0)) > 600)
) && empty($__auth['enabled']) && !_op_is_bot() && _op_warm_rate_ok();
if ($__needWarm) {
    @file_put_contents($__warmFile, json_encode(['state' => 'pending', 'ts' => time()]), LOCK_EX);
    $__slotW  = $__slot;
    $__visW   = $__visRaw;
    $__cacheW = $__homeCacheFile;
    $__ttlW   = $__homeCacheTtl;
    register_shutdown_function(static function () use ($__slotW, $__visW, $__warmFile, $__cacheW, $__ttlW) {
        @ignore_user_abort(true);
        @set_time_limit(90);
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        try {
            $r = _op_warm_visitor($__slotW, $__visW);
        } catch (\Throwable $e) {
            $r = ['ok' => false, 'error' => $e->getMessage()];
        }
        $r['state'] = !empty($r['ok']) ? 'ok' : 'failed';
        $r['ts'] = time();
        @file_put_contents($__warmFile, json_encode($r), LOCK_EX);
        if (!empty($r['ok']) && $__cacheW !== '' && is_file($__cacheW)) {
            @touch($__cacheW, time() - $__ttlW + 30);
        }
    });
}

if (isset($_GET['feeddebug']) && !headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    $sample = [];
    foreach (array_slice($homeFeedVideos, 0, 5) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $sample[] = [
            'id' => $row['id'] ?? '',
            'title' => $row['title'] ?? '',
            'author' => $row['author'] ?? '',
            'authorId' => $row['authorId'] ?? '',
            'duration' => $row['duration'] ?? '',
            'views' => $row['views'] ?? '',
            'viewsLabel' => $row['viewsLabel'] ?? '',
            'description_len' => isset($row['description']) ? (function_exists('mb_strlen') ? mb_strlen((string) $row['description'], 'UTF-8') : strlen((string) $row['description'])) : -1,
            'description' => isset($row['description']) ? (function_exists('mb_substr') ? mb_substr((string) $row['description'], 0, 200, 'UTF-8') : substr((string) $row['description'], 0, 200)) : null,
            'thumbnail' => $row['thumbnail'] ?? '',
            'authorAvatar' => $row['authorAvatar'] ?? '',
        ];
    }
    echo json_encode([
        'count' => count($homeFeedVideos),
        'featured_count' => count($featuredVideos),
        'spotlight_count' => count($spotlightVideos),
        'shelves' => array_map(static fn($sh) => ['title' => $sh['title'], 'count' => count($sh['videos'])], $homeShelves),
        'source' => $homeFeedSource,
        'from_cache' => $__homeFromCache,
        'auth' => ['enabled' => $__auth['enabled'], 'mode' => $__auth['mode'], 'reason' => $__auth['reason']],
        'visitor_key' => $__visKey,
        'topic_slot' => $__slot,
        'warm' => $__warmState,
        'attempts' => $homeFeedAttempts,
        'net' => $GLOBALS['_op_net_log'] ?? [],
        'sample' => $sample,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}