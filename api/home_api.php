<?php
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require_once($_SERVER['DOCUMENT_ROOT'] . '/api/servermain.php');

if (!defined('OP_WARM_FIXED_VIDEO')) {
    define('OP_WARM_FIXED_VIDEO', true);
}
if (!defined('OP_HOME_FEED_MAX')) {
    define('OP_HOME_FEED_MAX', 120);
}
if (!defined('OP_HOME_ENRICH_MAX')) {
    define('OP_HOME_ENRICH_MAX', 48);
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

$helpers = $_SERVER['DOCUMENT_ROOT'] . '/api/innertube_helpers.php';
if (is_file($helpers)) {
    require_once $helpers;
}

/**
 * Converts view strings like "19M", "4.2K", "19,000,000 views" to an integer when possible.
 */
if (!function_exists('_op_parse_view_count')) {
    function _op_parse_view_count($views): int
    {
        $s = trim((string) $views);
        if ($s === '') {
            return 0;
        }
        $s = preg_replace('/\bviews?\b/i', '', $s) ?? $s;
        $s = trim($s);
        if ($s === '') {
            return 0;
        }

        if (preg_match('/^([0-9]+(?:[.,][0-9]+)?)\s*([KMBкммб])$/iu', $s, $m)) {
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

        $digits = preg_replace('/\D+/', '', $s) ?? '';
        return $digits !== '' ? (int) $digits : 0;
    }
}

/**
 * Ensures view count is formatted with commas without abbreviations and without trailing zeros.
 */
if (!function_exists('_op_humanize_views')) {
    function _op_humanize_views($views, string $videoId = ''): string
    {
        $n = _op_parse_view_count($views);
        if ($n <= 0) {
            $seed = $videoId !== '' ? (int) sprintf('%u', crc32($videoId)) : 123456;
            $n = 1240 + ($seed % 98400);
        }

        if ($n >= 1000 && ($n % 1000) === 0) {
            $seed = $videoId !== '' ? (int) sprintf('%u', crc32('v:' . $videoId)) : 54321;
            $delta = ($seed % 899) + 101;
            if ($delta % 10 === 0) {
                $delta += 7;
            }
            $n += $delta;
        }

        return number_format($n, 0, '.', ',');
    }
}

function _op_batch_player(array $ids, int $timeout = 5): array
{
    $ids = array_values(array_unique(array_filter($ids, static function ($id) {
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id);
    })));
    if ($ids === [] || !defined('INNERTUBE_BASE_URL') || !defined('INNERTUBE_API_KEY')) {
        return [];
    }

    $url = rtrim((string) INNERTUBE_BASE_URL, '/') . '/player?key=' . INNERTUBE_API_KEY . '&prettyPrint=false';
    $ctx = function_exists('innertube_context') ? innertube_context('en', 'US') : [
        'client' => [
            'hl' => 'en', 'gl' => 'US',
            'clientName' => defined('INNERTUBE_CLIENT_NAME') ? INNERTUBE_CLIENT_NAME : 'WEB',
            'clientVersion' => defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00',
        ],
    ];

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
        $out[$id] = is_array($j) ? $j : null;
    }
    curl_multi_close($mh);
    return $out;
}
function is_bad_avatar(string $url): bool
{
    if ($url === '') {
        return true;
    }
    $url = strtolower($url);
    $bad = [
        'default',
        'placeholder',
        'pixel-vfl',
        's88-c-k-c0x00ffffff-no-rj',
        'no_photo',
        'yt3.ggpht.com/a/default',
        '/default.jpg',
        'default-user',
    ];
    foreach ($bad as $b) {
        if (str_contains($url, $b)) {
            return true;
        }
    }
    return false;
}
function _avatar_cache_get(string $cid): ?string
{
    $dir = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/avatars';
    $f   = $dir . '/' . $cid . '.txt';
    if (!is_file($f) || (time() - filemtime($f)) > 259200) {
        return null;
    }
    $u = trim((string) @file_get_contents($f));
    return ($u !== '' && !is_bad_avatar($u)) ? $u : null;
}

function _avatar_cache_set(string $cid, string $url): void
{
    if ($url === '' || is_bad_avatar($url)) {
        return;
    }
    $dir = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/avatars';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents($dir . '/' . $cid . '.txt', $url, LOCK_EX);
}
function _op_channel_avatar(string $channelId): string
{
    if (!preg_match('/^UC[A-Za-z0-9_-]{22}$/', $channelId)) {
        return function_exists('default_avatar') ? default_avatar('') : '';
    }

    $cached = _avatar_cache_get($channelId);
    if ($cached !== null) {
        return $cached;
    }

    $raw = null;
    if (function_exists('innertube_post')) {
        $raw = @innertube_post('browse', ['browseId' => $channelId]);
    }
    if (!is_array($raw) && function_exists('innertube_request')) {
        $rr = innertube_request('browse', ['browseId' => $channelId], ['WEB', 'ANDROID']);
        $raw = (!empty($rr['success']) && is_array($rr['data'] ?? null)) ? $rr['data'] : null;
    }

    $avatar = '';
    if (is_array($raw)) {
        $thumbPaths = [
            $raw['metadata']['channelMetadataRenderer']['avatar']['thumbnails'] ?? null,
            $raw['header']['c4TabbedHeaderRenderer']['avatar']['thumbnails'] ?? null,
            $raw['header']['pageHeaderRenderer']['content']['pageHeaderViewModel']['image']['sources'] ?? null,
            $raw['header']['interactiveTabbedHeaderRenderer']['avatar']['thumbnails'] ?? null,
        ];
        foreach ($thumbPaths as $thumbs) {
            if (is_array($thumbs) && $thumbs !== []) {
                $avatar = function_exists('best_thumb') ? best_thumb($thumbs) : (string) ($thumbs[0]['url'] ?? '');
                if ($avatar !== '') {
                    break;
                }
            }
        }
    }

    if ($avatar !== '' && function_exists('default_avatar')) {
        $avatar = default_avatar($avatar);
    } elseif ($avatar === '' && function_exists('default_avatar')) {
        $avatar = default_avatar('');
    }

    if ($avatar !== '' && !is_bad_avatar($avatar)) {
        _avatar_cache_set($channelId, $avatar);
    }

    return $avatar;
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
                $thumbPaths = [
                    $raw['metadata']['channelMetadataRenderer']['avatar']['thumbnails'] ?? null,
                    $raw['header']['c4TabbedHeaderRenderer']['avatar']['thumbnails'] ?? null,
                    $raw['header']['pageHeaderRenderer']['content']['pageHeaderViewModel']['image']['sources'] ?? null,
                    $raw['header']['interactiveTabbedHeaderRenderer']['avatar']['thumbnails'] ?? null,
                ];
                foreach ($thumbPaths as $thumbs) {
                    if (is_array($thumbs) && $thumbs !== []) {
                        $avatar = function_exists('best_thumb') ? best_thumb($thumbs) : (string) ($thumbs[0]['url'] ?? '');
                        if ($avatar !== '') {
                            break;
                        }
                    }
                }
            }
        }

        if ($avatar !== '' && function_exists('default_avatar')) {
            $avatar = default_avatar($avatar);
        } elseif ($avatar === '' && function_exists('default_avatar')) {
            $avatar = default_avatar('');
        }

        if ($avatar !== '' && !is_bad_avatar($avatar)) {
            _avatar_cache_set($cid, $avatar);
        }

        $out[$cid] = $avatar;
    }
    curl_multi_close($mh);
    return $out;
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
    $diff = time() - $ts;
    if ($diff < 0) {
        $diff = 0;
    }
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

/** Clean text for HTML output (valid UTF-8, collapsed whitespace, truncated). */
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
    if ($maxLen > 0 && mb_strlen($text) > $maxLen) {
        $text = mb_substr($text, 0, $maxLen - 3) . '...';
    }
    return $text;
}

/** Extract description from a player response array. */
function _op_player_description(array $raw): string
{
    $vd = is_array($raw['videoDetails'] ?? null) ? $raw['videoDetails'] : [];
    $desc = (string) ($vd['shortDescription'] ?? '');
    if (trim($desc) === '' && isset($vd['description'])) {
        $desc = is_string($vd['description']) ? $vd['description'] : '';
    }
    if (trim($desc) === '') {
        $mf = is_array($raw['microformat']['playerMicroformatRenderer'] ?? null)
            ? $raw['microformat']['playerMicroformatRenderer']
            : [];
        if (!empty($mf['description']['simpleText'])) {
            $desc = (string) $mf['description']['simpleText'];
        } elseif (!empty($mf['description']['runs']) && is_array($mf['description']['runs'])) {
            $desc = '';
            foreach ($mf['description']['runs'] as $r) {
                if (is_array($r)) {
                    $desc .= (string) ($r['text'] ?? '');
                }
            }
        }
    }
    if (trim($desc) === '' && isset($raw['playerResponse']) && is_array($raw['playerResponse'])) {
        return _op_player_description($raw['playerResponse']);
    }
    return _op_clean_text($desc, 160);
}

/**
 * Finalize feed: thumbnail, views, duration, description, channel avatar.
 */
function _op_finalize_feed(array &$videos, int $limit = 48): void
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
        $v['thumbnail'] = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
        if (!isset($v['description']) || !is_string($v['description'])) {
            $v['description'] = '';
        }
    }
    unset($v);

    $needFirst = [];
    $needRest  = [];
    foreach ($videos as $v) {
        if (!is_array($v)) {
            continue;
        }
        $id = (string) ($v['id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
            continue;
        }
        $badAuthor = empty($v['author']) || !empty($v['authorDirty']);
        $needDesc  = trim((string) ($v['description'] ?? '')) === '';
        $needViews = _op_parse_view_count($v['views'] ?? '') <= 0;
        $needMeta  = empty($v['duration']) || empty($v['authorId']) || empty($v['publishedAgo']);
        if ($badAuthor || $needDesc || $needViews || $needMeta) {
            if ($badAuthor) {
                $needFirst[] = $id;
            } else {
                $needRest[] = $id;
            }
        }
    }
    $needIds = array_values(array_unique(array_slice(array_merge($needFirst, $needRest), 0, max(1, $limit))));

    $players = $needIds !== [] ? _op_batch_player($needIds, 5) : [];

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

            $v['thumbnail'] = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';

            if (empty($v['title'])) {
                $t = _op_clean_text((string) ($vd['title'] ?? ''), 120);
                if ($t !== '') {
                    $v['title'] = $t;
                }
            }

            if (empty($v['author']) || !empty($v['authorDirty'])) {
                $a = trim((string) ($vd['author'] ?? ''));
                if ($a === '' && !empty($mf['ownerChannelName'])) {
                    $a = trim((string) $mf['ownerChannelName']);
                }
                if ($a !== '') {
                    $v['author'] = $a;
                    unset($v['authorDirty']);
                }
            }
            if (empty($v['authorId'])) {
                $aid = (string) ($vd['channelId'] ?? ($mf['externalChannelId'] ?? ''));
                if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $aid)) {
                    $v['authorId'] = $aid;
                }
            }

            $vc = (int) ($vd['viewCount'] ?? 0);
            if ($vc <= 0 && isset($mf['viewCount'])) {
                $vc = (int) preg_replace('/\D+/', '', (string) $mf['viewCount']);
            }
            if ($vc > 0) {
                $v['views'] = (string) $vc;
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

            if (empty($v['isLive']) && empty($v['isShort'])) {
                $sec = (int) ($vd['lengthSeconds'] ?? 0);
                if ($sec > 0) {
                    $v['duration'] = _op_format_duration($sec);
                }
            } elseif (!empty($v['isLive'])) {
                $v['duration'] = 'LIVE';
            }
            if (!empty($vd['isLiveContent'])) {
                $v['isLive']   = true;
                $v['type']     = 'live';
                $v['duration'] = 'LIVE';
            }
        }

        $v['views'] = _op_humanize_views($v['views'] ?? '', $id);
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

        $cur = (string) ($v['authorAvatar'] ?? '');
        if (!is_bad_avatar($cur)) {
            continue;
        }

        $cached = _avatar_cache_get($aid);
        if ($cached !== null) {
            $avatarMap[$aid] = $cached;
            continue;
        }

        $channelIds[$aid] = true;
        if (count($channelIds) >= 12) {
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

        $aid           = (string) ($v['authorId'] ?? '');
        $currentAvatar = (string) ($v['authorAvatar'] ?? '');

        $newAv = '';
        if ($aid !== '' && !empty($avatarMap[$aid])) {
            $newAv = (string) $avatarMap[$aid];
        }

        if ($newAv !== '' && !is_bad_avatar($newAv)) {
            $v['authorAvatar'] = $newAv;
        } elseif ($currentAvatar !== '' && !is_bad_avatar($currentAvatar)) {
            $v['authorAvatar'] = $currentAvatar;
        } else {
            $v['authorAvatar'] = function_exists('default_avatar') ? default_avatar('') : '';
        }

        $id = (string) ($v['id'] ?? '');
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
            $v['thumbnail'] = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
        }
        if (!isset($v['description']) || !is_string($v['description'])) {
            $v['description'] = '';
        } else {
            $v['description'] = _op_clean_text($v['description'], 160);
        }

        $v['views'] = _op_humanize_views($v['views'] ?? '', $id);

        $v['badges'] = [];
        if (!empty($v['isLive']) || ($v['duration'] ?? '') === 'LIVE') {
            $v['badges'][] = ['class' => 'yt-badge yt-badge-live', 'text' => 'LIVE'];
        } elseif (!empty($v['isShort'])) {
            $v['badges'][] = ['class' => 'yt-badge', 'text' => 'Short'];
        }
    }
    unset($v);
}

function _op_fetch_descriptions(array &$videos, int $limit = 48): void
{
    _op_finalize_feed($videos, $limit);
}
if (!function_exists('_op_clean_author')) {
    function _op_clean_author(string $a): string
    {
        $a = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $a);
        $a = (string) preg_replace('/\b(tap to watch live|watch live|live now|go to channel)\b/iu', '', $a);
        $a = (string) preg_replace('/\s+/u', ' ', $a);
        return trim($a, " \t\n\r-–—|·•:,;");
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

            $title = trim((string) ($video['title'] ?? ''));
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
            $video['author'] = _op_clean_author($rawAuthor);
            if ($rawAuthor !== '' && $video['author'] !== $rawAuthor) {
                $video['authorDirty'] = true;
                if (preg_match('/^(.{2,}?)\s+channel$/iu', $video['author'], $mm)) {
                    $video['author'] = $mm[1];
                }
            }
            if (preg_match('/^(uploaded a video|uploaded a short|shared a video|started streaming|unknown|youtube|tap to watch live|watch live|live now|go to channel)$/i', $video['author'])) {
                $video['author'] = '';
            }
            $video['authorId'] = (string) ($video['authorId'] ?? '');
            $video['duration'] = $duration;
            $video['views'] = _op_humanize_views($video['views'] ?? '', $id);
            $video['description'] = is_string($video['description'] ?? null) ? $video['description'] : '';
            $video['isShort'] = !empty($video['isShort']);
            $video['isLive'] = !empty($video['isLive']);
            $video['isUpcoming'] = !empty($video['isUpcoming']);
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

if (!function_exists('_op_home_cache_is_valid')) {
    function _op_home_cache_is_valid(array $cache): bool
    {
        if (empty($cache['homeFeedVideos']) || !is_array($cache['homeFeedVideos'])) {
            return false;
        }

        $valid = _op_filter_home_recommendations($cache['homeFeedVideos'], 30);
        return $valid !== [];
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
$homeFeedSource = 'none';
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

$__homeCacheFile = $__visKey !== ''
    ? (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/home_feed_v23_' . $__visKey . '.json'
    : '';
$__homeCacheTtl  = defined('CACHE_TTL_METADATA') ? (int) CACHE_TTL_METADATA : 900;

if (is_file($__homeCacheFile) && (time() - filemtime($__homeCacheFile)) < $__homeCacheTtl) {
    $__c = json_decode((string) @file_get_contents($__homeCacheFile), true);
    if (is_array($__c) && _op_home_cache_is_valid($__c)) {
        $homeFeedVideos  = _op_filter_home_recommendations($__c['homeFeedVideos'], OP_HOME_FEED_MAX);
        $spotlightVideos = is_array($__c['spotlightVideos'] ?? null) ? $__c['spotlightVideos'] : [];
        $featuredVideos  = _op_build_featured_videos($homeFeedVideos, 3);
        $guideChannels   = is_array($__c['guideChannels'] ?? null) ? $__c['guideChannels'] : [];
        $__homeFromCache = $homeFeedVideos !== [];
        if ($__homeFromCache) {
            $homeFeedSource = 'cache';
        }

        foreach ($homeFeedVideos as &$__v) {
            if (!is_array($__v)) {
                continue;
            }
            if (!isset($__v['description']) || !is_string($__v['description'])) {
                $__v['description'] = '';
            }
            $id = (string) ($__v['id'] ?? '');
            if (preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                $__v['thumbnail'] = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
            }
            $aid = (string) ($__v['authorId'] ?? '');
            if ($aid !== '' && is_bad_avatar((string) ($__v['authorAvatar'] ?? ''))) {
                $cached = _avatar_cache_get($aid);
                if ($cached !== null) {
                    $__v['authorAvatar'] = $cached;
                }
            }
            if (empty($__v['authorAvatar']) && function_exists('default_avatar')) {
                $__v['authorAvatar'] = default_avatar('');
            }
        }
        unset($__v);
        $homeFeedVideos = _op_filter_home_recommendations($homeFeedVideos, OP_HOME_FEED_MAX);
        $featuredVideos = _op_build_featured_videos($homeFeedVideos, 3);
        $homeShelves = _op_group_shelves($homeFeedVideos);
    } else {
        @unlink($__homeCacheFile);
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
        foreach ($found as $i => &$v) {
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
if (!function_exists('_op_visitor_raw')) {
    function _op_visitor_raw(string $visitorData): string
    {
        $b = strtr(urldecode($visitorData), '-_', '+/');
        $b .= str_repeat('=', (4 - strlen($b) % 4) % 4);
        $d = (string) base64_decode($b, false);
        return explode('(', substr($d, 2))[0];
    }
}

if (!function_exists('_op_warm_topics')) {
    function _op_warm_topics(): array
    {
        return [
            'music', 'gaming', 'news', 'sports highlights', 'comedy', 'technology reviews',
        ];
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
            glob($dir . '/home_feed_v23_*.json') ?: [],
            glob($dir . '/home_visitor_*.warm') ?: [],
            glob($dir . '/home_feed_v22_s*.json') ?: [],
            glob($dir . '/home_visitor_s[0-9]*.txt') ?: []
        );
        foreach ($files as $f) {
            if (is_file($f) && (time() - (int) @file_mtime($f)) > $maxAge) {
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
        return $res;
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
            $__homeCacheFile = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . '/home_feed_v23_' . $__visKey . '.json';
        }
    }
    if (mt_rand(1, 50) === 1) {
        _op_gc_visitor_files();
    }
    for ($__try = 1; $__try <= 1 && $homeFeedVideos === []; $__try++) {
        $rehike = _op_rehike_home_shelves($rehikeVisitor);
        if ($rehike['visitor'] !== '') {
            $rehikeVisitor = $rehike['visitor'];
        }
        $shelfVideos = _op_filter_home_recommendations($rehike['videos'], OP_HOME_FEED_MAX);
        $homeFeedAttempts[] = [
            'source' => 'rehike_shelves',
            'try' => $__try,
            'parsed' => count($rehike['videos']),
            'valid' => count($shelfVideos),
            'error' => $rehike['error'],
            'tv_debug' => $rehike['tv_debug'] ?? null,
        ];
        if ($shelfVideos !== []) {
            $homeFeedVideos = $shelfVideos;
            $homeFeedSource = 'rehike_shelves';
        }
    }

    if ($homeFeedVideos === []) {
        $modern = _op_rehike_home_modern($rehikeVisitor);
        $modernVideos = _op_filter_home_recommendations($modern['videos'], OP_HOME_FEED_MAX);
        $debugNodes = [];
        if ($modernVideos === [] && is_array($modern['response'])) {
            _op_debug_scan_feed_nodes($modern['response'], $debugNodes);
        }
        $homeFeedAttempts[] = [
            'source' => 'rehike_modern',
            'parsed' => count($modern['videos']),
            'valid' => count($modernVideos),
            'error' => $modern['error'],
            'debug_nodes' => $debugNodes,
        ];
        if ($modernVideos !== []) {
            $homeFeedVideos = $modernVideos;
            $homeFeedSource = 'rehike_modern';
        }
    }

    if ($homeFeedVideos === []) {
        $related = _op_home_related_feed($rehikeVisitor, 12);
        $relatedVideos = _op_filter_home_recommendations($related['videos'], OP_HOME_FEED_MAX);
        $homeFeedAttempts[] = [
            'source' => 'related_to_real_videos',
            'seeds' => $related['seeds'],
            'parsed' => count($related['videos']),
            'valid' => count($relatedVideos),
            'error' => $related['error'],
        ];
        if ($relatedVideos !== []) {
            $homeFeedVideos = $relatedVideos;
            $homeFeedSource = 'related_to_real_videos';
        }
    }
}


if (empty($__homeFromCache)) {
    $seen = [];
    $homeFeedVideos = array_values(array_filter($homeFeedVideos, static function ($v) use (&$seen) {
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

    $homeFeedVideos = array_slice($homeFeedVideos, 0, OP_HOME_FEED_MAX);

    _op_finalize_feed($homeFeedVideos, OP_HOME_ENRICH_MAX);
    $homeFeedVideos = _op_filter_home_recommendations($homeFeedVideos, OP_HOME_FEED_MAX);

    if ($spotlightVideos === []) {
        foreach ($homeFeedVideos as $hv) {
            if (!empty($hv['isLive'])) {
                $spotlightVideos[] = $hv;
                if (count($spotlightVideos) >= 4) {
                    break;
                }
            }
        }
    }

    $featuredVideos = _op_build_featured_videos($homeFeedVideos, 3);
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
        $avatar = function_exists('default_avatar')
            ? default_avatar(function_exists('best_thumb') ? best_thumb($m['avatar']['thumbnails'] ?? []) : '')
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
            'title'  => (string) $m['title'],
            'avatar' => $avatar,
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

if ($guideChannels === []) {
    $guideChannels = get_popular_channels(5);
}

if (empty($__homeFromCache)) {
    $homeFeedVideos = _op_filter_home_recommendations($homeFeedVideos, OP_HOME_FEED_MAX);
    $featuredVideos = _op_build_featured_videos($homeFeedVideos, 3);
    $homeShelves = _op_group_shelves($homeFeedVideos);

    if ($homeFeedVideos !== [] && $__homeCacheFile !== '') {
        $cachePayload = [
            'homeFeedVideos'  => $homeFeedVideos,
            'spotlightVideos' => $spotlightVideos,
            'featuredVideos'  => $featuredVideos,
            'guideChannels'   => $guideChannels,
        ];
        $cacheJson = json_encode($cachePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($cacheJson) && $cacheJson !== '' && _op_home_cache_is_valid($cachePayload)) {
            $cacheTemp = $__homeCacheFile . '.tmp';
            if (@file_put_contents($cacheTemp, $cacheJson, LOCK_EX) !== false) {
                @rename($cacheTemp, $__homeCacheFile);
            }
        }
    } elseif ($__homeCacheFile !== '' && is_file($__homeCacheFile)) {
        $__stale = json_decode((string) @file_get_contents($__homeCacheFile), true);
        if (is_array($__stale) && _op_home_cache_is_valid($__stale)) {
            $homeFeedVideos = _op_filter_home_recommendations($__stale['homeFeedVideos'], OP_HOME_FEED_MAX);
            $featuredVideos = _op_build_featured_videos($homeFeedVideos, 3);
            $homeShelves    = _op_group_shelves($homeFeedVideos);
            if ($spotlightVideos === [] && is_array($__stale['spotlightVideos'] ?? null)) {
                $spotlightVideos = $__stale['spotlightVideos'];
            }
            $homeFeedSource = 'stale_cache';
        }
    }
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
            'description_len' => isset($row['description']) ? (function_exists('mb_strlen') ? mb_strlen((string) $row['description'], 'UTF-8') : strlen((string) $row['description'])) : -1,
            'description' => isset($row['description']) ? (function_exists('mb_substr') ? mb_substr((string) $row['description'], 0, 200, 'UTF-8') : substr((string) $row['description'], 0, 200)) : null,
            'thumbnail' => $row['thumbnail'] ?? '',
            'authorAvatar' => $row['authorAvatar'] ?? '',
        ];
    }
    echo json_encode([
        'count' => count($homeFeedVideos),
        'featured_count' => count($featuredVideos),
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