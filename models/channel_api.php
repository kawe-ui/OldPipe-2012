<?php

require_once($_SERVER['DOCUMENT_ROOT'] . '/models/servermain.php');

$helpers = $_SERVER['DOCUMENT_ROOT'] . '/models/innertube_helpers.php';
if (is_file($helpers)) {
    require_once $helpers;
}

$channelExists       = false;
$channelError        = '';
$channelErrorText    = '';
$channelId           = '';
$channelTitle        = '';
$channelDescription  = '';
$channelAvatar       = defined('DEFAULT_CHANNEL_AVATAR') ? DEFAULT_CHANNEL_AVATAR : '/dynamic/pfp/default.png';
$channelBanner       = '';
$channelSubscribers  = '';
$channelVideoCountCh = '';
$channelTotalViews   = '';
$channelJoined       = '';
$channelCountry      = '';
$channelVanityUrl    = '';
$channelKeywords     = '';
$channelLinks        = [];
$channelVideos       = [];
$channelShorts       = [];
$channelPlaylists    = [];
$channelFeatured     = null;
$channelIsSubscribed = false;

if (!function_exists('is_bad_avatar')) {
    function is_bad_avatar(string $url): bool
    {
        if ($url === '') {
            return true;
        }
        $url = strtolower($url);
        $bad = [
            'placeholder',
            'pixel-vfl',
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
}

if (!function_exists('yt_direct_avatar')) {
    // Возвращает прямую ссылку на аватар, без прокси pfp.php (в том числе из старого кэша)
    function yt_direct_avatar(?string $url): string
    {
        $url = trim((string)$url);
        if (str_contains($url, '/dynamic/pfp/pfp.php?')) {
            parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
            $url = is_string($q['u'] ?? null) ? $q['u'] : '';
        }
        if (str_starts_with($url, '//')) $url = 'https:' . $url;
        return $url !== '' ? $url : '/dynamic/pfp/default.png';
    }
}

if (empty($channel_id)) {
    $channel_id = $_GET['id'] ?? '';
}
$channel_id = trim((string) $channel_id);

function _ch_alert_error(array $raw): ?string
{
    foreach ($raw['alerts'] ?? [] as $a) {
        if (!is_array($a)) {
            continue;
        }
        $r = $a['alertRenderer'] ?? ($a['alertWithButtonRenderer'] ?? null);
        if (!is_array($r) || ($r['type'] ?? '') !== 'ERROR') {
            continue;
        }
        $t = $r['text']['simpleText'] ?? (function_exists('runs_to_text') ? runs_to_text($r['text']['runs'] ?? []) : '');
        $t = trim((string) $t);
        if ($t !== '') {
            return $t;
        }
    }
    return null;
}

function _ch_classify_error(string $text): string
{
    $t = mb_strtolower($text);
    if (str_contains($t, 'terminated') || str_contains($t, 'violation') || str_contains($t, 'community guidelines')) {
        return 'terminated';
    }
    if (str_contains($t, 'does not exist') || str_contains($t, 'not found')
        || str_contains($t, 'no longer available') || str_contains($t, 'removed')) {
        return 'not_found';
    }
    return 'unavailable';
}

function _ch_resolve(string $raw): ?string
{
    if ($raw === '') {
        return null;
    }
    if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $raw)) {
        return $raw;
    }

    $url = 'https://www.youtube.com/';
    if ($raw[0] === '@') {
        $url .= $raw;
    } elseif (str_starts_with($raw, 'user/') || str_starts_with($raw, 'channel/') || str_starts_with($raw, 'c/')) {
        $url .= $raw;
    } else {
        $url .= 'user/' . $raw;
    }

    $try = static function (string $u): ?string {
        if (!defined('INNERTUBE_BASE_URL') || !defined('INNERTUBE_API_KEY')) {
            return null;
        }
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => INNERTUBE_BASE_URL . 'navigation/resolve_url?key=' . INNERTUBE_API_KEY . '&prettyPrint=false',
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode([
                'url'     => $u,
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
        $d  = json_decode((string) $res, true);
        $id = is_array($d) ? ($d['endpoint']['browseEndpoint']['browseId'] ?? null) : null;
        return (is_string($id) && preg_match('/^UC[A-Za-z0-9_-]{22}$/', $id)) ? $id : null;
    };

    $id = $try($url);
    if ($id !== null) {
        return $id;
    }
    if ($raw[0] !== '@' && !str_contains($raw, '/')) {
        return $try('https://www.youtube.com/@' . $raw);
    }
    return null;
}

if (!function_exists('_sm_find_renderer')) {
    function _sm_find_renderer(array $data, string $key, int $depth = 0): ?array
    {
        if ($depth > 25) {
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
}

function _ch_about(array $raw): ?array
{
    $ph = _sm_find_renderer($raw, 'pageHeaderViewModel');
    $token = null;
    if ($ph !== null && isset($ph['description'])) {
        $ep = _sm_find_renderer($ph['description'], 'showEngagementPanelEndpoint');
        if ($ep !== null) {
            $t = _sm_find_renderer($ep, 'continuationCommand')['token'] ?? null;
            if (is_string($t) && $t !== '') {
                $token = $t;
            }
        }
    }
    if ($token === null) {
        return null;
    }
    $page = function_exists('innertube_request')
        ? (innertube_request('browse', ['continuation' => $token])['data'] ?? null)
        : (function_exists('innertube_post') ? innertube_post('browse', ['continuation' => $token]) : null);
    if (!is_array($page)) {
        return null;
    }
    return _sm_find_renderer($page, 'aboutChannelViewModel');
}

function _ch_header_counts(array $raw): array
{
    $out = ['subscribers' => '', 'videoCount' => '', 'handle' => ''];
    $ph  = _sm_find_renderer($raw, 'pageHeaderViewModel');
    if ($ph === null) {
        return $out;
    }
    foreach ($ph['metadata']['contentMetadataViewModel']['metadataRows'] ?? [] as $row) {
        if (!is_array($row)) {
            continue;
        }
        foreach ($row['metadataParts'] ?? [] as $part) {
            $t = trim((string) ($part['text']['content'] ?? ''));
            if ($t === '') {
                continue;
            }
            if ($out['handle'] === '' && isset($t[0]) && $t[0] === '@') {
                $out['handle'] = $t;
            } elseif ($out['subscribers'] === '' && preg_match('/^([\d][\d.,]*\s*[KMB]?)\s+subscribers?$/i', $t, $m)) {
                $out['subscribers'] = trim($m[1]);
            } elseif ($out['videoCount'] === '' && preg_match('/^([\d][\d.,]*\s*[KMB]?)\s+videos?$/i', $t, $m)) {
                $out['videoCount'] = trim($m[1]);
            }
        }
    }
    return $out;
}

function _ch_unwrap_link(string $url): string
{
    if ($url === '') {
        return '';
    }
    if (str_contains($url, '/redirect?')) {
        $qs = parse_url($url, PHP_URL_QUERY) ?? '';
        parse_str($qs, $p);
        if (!empty($p['q'])) {
            return $p['q'];
        }
    }
    return $url;
}

function _ch_extract_subscribed(array $raw): bool
{
    $sb = _sm_find_renderer($raw, 'subscribeButtonViewModel');
    if (is_array($sb)) {
        if (isset($sb['subscribeButtonContent']['subscribeState']['subscribed'])) {
            return (bool) $sb['subscribeButtonContent']['subscribeState']['subscribed'];
        }
        if (isset($sb['subscribeState']['subscribed'])) {
            return (bool) $sb['subscribeState']['subscribed'];
        }
    }
    $old = _sm_find_renderer($raw, 'subscribeButtonRenderer');
    if (is_array($old) && array_key_exists('subscribed', $old)) {
        return (bool) $old['subscribed'];
    }
    $hdr = _sm_find_renderer($raw, 'c4TabbedHeaderRenderer');
    if (is_array($hdr)) {
        $btn = $hdr['subscribeButton']['subscribeButtonRenderer'] ?? null;
        if (is_array($btn) && array_key_exists('subscribed', $btn)) {
            return (bool) $btn['subscribed'];
        }
    }
    return false;
}

function _ch_collect_playlists(array $node, array &$out, int $depth = 0): void
{
    if ($depth > 30 || count($out) >= 12) {
        return;
    }
    foreach ($node as $k => $v) {
        if (!is_array($v)) {
            continue;
        }
        if ($k === 'lockupViewModel' && str_contains((string) ($v['contentType'] ?? ''), 'PLAYLIST')) {
            $id = (string) ($v['contentId'] ?? '');
            if ($id === '') {
                continue;
            }
            $md    = $v['metadata']['lockupMetadataViewModel'] ?? [];
            $title = trim((string) ($md['title']['content'] ?? ''));
            if ($title === '') {
                continue;
            }
            $tvm   = $v['contentImage']['collectionThumbnailViewModel']['primaryThumbnail']['thumbnailViewModel'] ?? [];
            $thumb = function_exists('best_thumb')
                ? best_thumb($tvm['image']['sources'] ?? [])
                : (function_exists('itube_best_thumb') ? itube_best_thumb($tvm['image']['sources'] ?? []) : '');
            $count = '';
            foreach ($tvm['overlays'] ?? [] as $ov) {
                $b = $ov['thumbnailOverlayBadgeViewModel']['thumbnailBadges'][0]['thumbnailBadgeViewModel']['text'] ?? '';
                if ($b !== '') {
                    $count = $b;
                    break;
                }
            }
            $out[] = ['id' => $id, 'title' => $title, 'thumbnail' => $thumb, 'count' => $count];
        } else {
            _ch_collect_playlists($v, $out, $depth + 1);
        }
    }
}

function _ch_collect_videos(array $node, array &$out, string $chTitle, string $chId, int $depth = 0): void
{
    if ($depth > 30 || count($out) >= 40) {
        return;
    }

    if (function_exists('itube_collect_feed_items')) {
        $batch = [];
        itube_collect_feed_items($node, $batch, 0, 40);
        foreach ($batch as $p) {
            if (empty($p['id'])) {
                continue;
            }
            if (($p['author'] ?? '') === '') {
                $p['author'] = $chTitle;
            }
            if (($p['authorId'] ?? '') === '') {
                $p['authorId'] = $chId;
            }
            $isShort = !empty($p['isShort']) || (isset($p['isSidecar']) && !$p['isSidecar']);
            $out[] = [
                'id'        => $p['id'],
                'title'     => $p['title'],
                'views'     => $p['views'] ?? '',
                'ago'       => $p['publishedAgo'] ?? '',
                'thumbnail' => $p['thumbnail'] ?? '',
                'duration'  => $p['duration'] ?? '',
                'author'    => $p['author'],
                'authorId'  => $p['authorId'],
                'type'      => $p['type'] ?? 'video',
                'isLive'    => !empty($p['isLive']),
                'isShort'   => $isShort,
            ];
            if (count($out) >= 40) {
                return;
            }
        }
        return;
    }

    foreach ($node as $k => $v) {
        if (!is_array($v)) {
            continue;
        }
        // Handle Shorts renderer
        if ($k === 'shortsVideoRenderer') {
            $id = $v['videoId'] ?? '';
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $id)) {
                continue;
            }
            $title = $v['title']['simpleText'] ?? (function_exists('runs_to_text') ? runs_to_text($v['title']['runs'] ?? []) : '');
            if (trim((string) $title) === '') {
                continue;
            }
            $thumb = (function_exists('best_thumb') ? best_thumb($v['thumbnail']['thumbnails'] ?? []) : '')
                ?: "https://i.ytimg.com/vi/{$id}/mqdefault.jpg";
            $out[] = [
                'id' => $id, 'title' => $title,
                'views'     => function_exists('expand_count') ? expand_count($v['viewCountText']['simpleText'] ?? '') : ($v['viewCountText']['simpleText'] ?? ''),
                'ago'       => $v['publishedTimeText']['simpleText'] ?? '',
                'thumbnail' => $thumb,
                'duration'  => $v['lengthText']['simpleText'] ?? '',
                'author'    => $chTitle, 'authorId' => $chId,
                'type' => 'video', 'isLive' => false, 'isShort' => true,
            ];
            if (count($out) >= 40) {
                return;
            }
            continue;
        }
        if ($k === 'lockupViewModel' && ($v['contentType'] ?? '') === 'LOCKUP_CONTENT_TYPE_VIDEO') {
            $id = $v['contentId'] ?? '';
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $id)) {
                continue;
            }
            $md    = $v['metadata']['lockupMetadataViewModel'] ?? [];
            $title = trim((string) ($md['title']['content'] ?? ''));
            if ($title === '') {
                continue;
            }
            $views = '';
            $ago   = '';
            foreach (($md['metadata']['contentMetadataViewModel']['metadataRows'] ?? []) as $row) {
                foreach ($row['metadataParts'] ?? [] as $part) {
                    $txt = trim((string) ($part['text']['content'] ?? ''));
                    if ($txt === '') {
                        continue;
                    }
                    if (stripos($txt, 'view') !== false && $views === '') {
                        $views = function_exists('expand_count') ? expand_count($txt) : $txt;
                    } elseif (preg_match('/\bago$/i', $txt) && $ago === '') {
                        $ago = $txt;
                    }
                }
            }
            $thumb = "https://i.ytimg.com/vi/{$id}/mqdefault.jpg";
            $tvm   = $v['contentImage']['thumbnailViewModel'] ?? [];
            $best  = function_exists('best_thumb') ? best_thumb($tvm['image']['sources'] ?? []) : '';
            if ($best !== '') {
                $thumb = $best;
            }
            $dur = '';
            foreach ($tvm['overlays'] ?? [] as $ov) {
                foreach ($ov['thumbnailBottomOverlayViewModel']['badges'] ?? [] as $b) {
                    $t = $b['thumbnailBadgeViewModel']['text'] ?? '';
                    if (preg_match('/^\d+:\d{2}(:\d{2})?$/', (string) $t)) {
                        $dur = $t;
                        break 2;
                    }
                }
            }
            $out[] = [
                'id' => $id, 'title' => $title, 'views' => $views,
                'ago' => $ago, 'thumbnail' => $thumb, 'duration' => $dur,
                'author' => $chTitle, 'authorId' => $chId,
                'type' => 'video', 'isLive' => false, 'isShort' => false,
            ];
        } elseif ($k === 'videoRenderer' || $k === 'gridVideoRenderer') {
            $id = $v['videoId'] ?? '';
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $id)) {
                continue;
            }
            $title = $v['title']['simpleText'] ?? (function_exists('runs_to_text') ? runs_to_text($v['title']['runs'] ?? []) : '');
            if (trim((string) $title) === '') {
                continue;
            }
            $thumb = (function_exists('best_thumb') ? best_thumb($v['thumbnail']['thumbnails'] ?? []) : '')
                ?: "https://i.ytimg.com/vi/{$id}/mqdefault.jpg";
            $out[] = [
                'id' => $id, 'title' => $title,
                'views'     => function_exists('expand_count') ? expand_count($v['viewCountText']['simpleText'] ?? '') : ($v['viewCountText']['simpleText'] ?? ''),
                'ago'       => $v['publishedTimeText']['simpleText'] ?? '',
                'thumbnail' => $thumb,
                'duration'  => $v['lengthText']['simpleText'] ?? '',
                'author'    => $chTitle, 'authorId' => $chId,
                'type' => 'video', 'isLive' => false, 'isShort' => false,
            ];
        } else {
            _ch_collect_videos($v, $out, $chTitle, $chId, $depth + 1);
        }
    }
}

function ch_fetch(string $rawId): array
{
    $fail = static fn(string $err, string $text) => [
        'exists' => false, 'error' => $err, 'errorText' => $text,
    ];

    $id = _ch_resolve($rawId);
    if ($id === null) {
        return $fail('not_found', 'This channel does not exist.');
    }

    $raw = function_exists('innertube_request')
        ? (innertube_request('browse', ['browseId' => $id], ['WEB', 'ANDROID'])['data'] ?? null)
        : (function_exists('innertube_post') ? innertube_post('browse', ['browseId' => $id]) : null);

    if (!is_array($raw)) {
        return $fail('unavailable', 'This channel is currently unavailable.');
    }

    $alert = _ch_alert_error($raw);
    if ($alert !== null) {
        return $fail(_ch_classify_error($alert), $alert);
    }

    $meta = $raw['metadata']['channelMetadataRenderer'] ?? null;
    if ($meta === null || empty($meta['title'])) {
        return $fail('not_found', 'This channel does not exist.');
    }
    $avatar = '';
    $cands = [];
    $cands[] = $meta['avatar']['thumbnails'] ?? null;
    $cands[] = $meta['avatar']['decoratedAvatarViewModel']['avatarViewModel']['image']['sources'] ?? null;
    $cands[] = $meta['avatar']['image']['sources'] ?? null;
    $cands[] = $raw['header']['c4TabbedHeaderRenderer']['avatar']['thumbnails'] ?? null;
    $cands[] = $raw['header']['pageHeaderRenderer']['content']['pageHeaderViewModel']['image']['sources'] ?? null;
    $cands[] = $raw['header']['pageHeaderRenderer']['content']['pageHeaderViewModel']['image']
    ['decoratedAvatarViewModel']['avatar']['avatarViewModel']['image']['sources'] ?? null;
    $cands[] = $raw['header']['interactiveTabbedHeaderRenderer']['avatar']['thumbnails'] ?? null;

    foreach ($cands as $thumbs) {
        if (!is_array($thumbs) || $thumbs == []) continue;
        $u = function_exists('best_thumb') ? (string)best_thumb($thumbs) : '';
        if ($u !== '' && !is_bad_avatar($u)) {
            $avatar = $u;
            break;
        }
    }
    $avatar = yt_direct_avatar($avatar);
    $out = [
        'exists'        => true,
        'error'         => '',
        'errorText'     => '',
        'id'            => $id,
        'title'         => $meta['title'],
        'description'   => $meta['description'] ?? '',
        'keywords'      => $meta['keywords'] ?? '',
        'vanityUrl'     => $meta['vanityChannelUrl'] ?? '',
        'avatar'        => $avatar,
        'banner'        => '',
        'subscribers'   => '',
        'videoCount'    => '',
        'totalViews'    => '',
        'joined'        => '',
        'country'       => '',
        'links'         => [],
        'videos'        => [],
        'shorts'        => [],
        'playlists'     => [],
        'is_subscribed' => _ch_extract_subscribed($raw),
    ];

    $ph = _sm_find_renderer($raw, 'pageHeaderViewModel');
    if ($ph !== null) {
        $out['banner'] = function_exists('best_thumb')
            ? best_thumb($ph['banner']['imageBannerViewModel']['image']['sources'] ?? [])
            : '';
    }

    $about = _ch_about($raw);
    if (is_array($about)) {
        if (!empty($about['description'])) {
            $out['description'] = $about['description'];
        }
        $out['country'] = $about['country'] ?? '';
        if (preg_match('/^([\d][\d.,]*\s*[KMB]?)/u', trim((string) ($about['subscriberCountText'] ?? '')), $m)) {
            $out['subscribers'] = trim($m[1]);
        }
        if (preg_match('/^([\d][\d.,]*\s*[KMB]?)/u', trim((string) ($about['videoCountText'] ?? '')), $m)) {
            $out['videoCount'] = trim($m[1]);
        }
        if (preg_match('/^([\d][\d.,]*\s*[KMB]?)/u', trim((string) ($about['viewCountText'] ?? '')), $m)) {
            $out['totalViews'] = trim($m[1]);
        }
        $joined = $about['joinedDateText']['content'] ?? '';
        if (preg_match('/Joined\s+(.+)$/i', trim((string) $joined), $m)) {
            $out['joined'] = trim($m[1]);
        }
        if (!empty($about['canonicalChannelUrl'])) {
            $out['vanityUrl'] = $about['canonicalChannelUrl'];
        }
        foreach ($about['links'] ?? [] as $lnk) {
            if (!is_array($lnk)) {
                continue;
            }
            $lv = $lnk['channelExternalLinkViewModel'] ?? null;
            if ($lv === null) {
                // Try alternative link structure
                $lv = $lnk['link'] ?? null;
            }
            if ($lv === null || !is_array($lv)) {
                continue;
            }
            $text = $lv['content'] ?? ($lv['label'] ?? '');
            $url  = $lv['url'] ?? ($lv['command'] ?? '');
            if ($url === '' && $text !== '') {
                $url = 'http://' . ltrim($text, '/');
            }
            if ($url === '') {
                continue;
            }
            // Unwrap redirect links
            $url = _ch_unwrap_link($url);
            if ($url === '') {
                continue;
            }
            $out['links'][] = [
                'title'  => $lv['title'] ?? ($lv['name'] ?? $text),
                'text'   => $text !== '' ? $text : $url,
                'url'    => $url,
                'domain' => parse_url($url, PHP_URL_HOST) ?: '',
            ];
        }
    }

    $hdr = _ch_header_counts($raw);
    if ($out['subscribers'] === '') {
        $out['subscribers'] = $hdr['subscribers'];
    }
    if ($out['videoCount'] === '') {
        $out['videoCount'] = $hdr['videoCount'];
    }
    if ($out['vanityUrl'] === '' && $hdr['handle'] !== '') {
        $out['vanityUrl'] = 'http://www.youtube.com/' . $hdr['handle'];
    }

    $vt = function_exists('innertube_request')
        ? (innertube_request('browse', ['browseId' => $id, 'params' => 'EgZ2aWRlb3PyBgQKAjoA'], ['WEB', 'ANDROID'])['data'] ?? null)
        : (function_exists('innertube_post') ? innertube_post('browse', ['browseId' => $id, 'params' => 'EgZ2aWRlb3PyBgQKAjoA']) : null);
    if (is_array($vt)) {
        _ch_collect_videos($vt, $out['videos'], $out['title'], $id);
    }

    $st = function_exists('innertube_request')
        ? (innertube_request('browse', ['browseId' => $id, 'params' => 'EgZzZG9ydHPyBgQKAjoA'], ['WEB', 'ANDROID'])['data'] ?? null)
        : null;
    if (is_array($st)) {
        _ch_collect_videos($st, $out['shorts'], $out['title'], $id);
    }

    $pt = function_exists('innertube_request')
        ? (innertube_request('browse', ['browseId' => $id, 'params' => 'EglwbGF5bGlzdHPyBgQKAkIA'], ['WEB', 'ANDROID'])['data'] ?? null)
        : (function_exists('innertube_post') ? innertube_post('browse', ['browseId' => $id, 'params' => 'EglwbGF5bGlzdHPyBgQKAkIA']) : null);
    if (is_array($pt)) {
        _ch_collect_playlists($pt, $out['playlists']);
    }

    return $out;
}

if (!defined('CH_CACHE_VER')) {
    define('CH_CACHE_VER', 3);
}

function ch_fetch_cached(string $rawId): array
{
    $cacheDir = defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir();
    $key      = $cacheDir . '/channel_v' . CH_CACHE_VER . '_' . sha1(mb_strtolower($rawId)) . '.json';
    $ttl      = defined('CACHE_TTL_CHANNEL') ? CACHE_TTL_CHANNEL : 86400;

    if (is_file($key) && (time() - filemtime($key)) < $ttl) {
        $c = json_decode((string) file_get_contents($key), true);
        if (is_array($c) && isset($c['exists'])) {
            unset($c['is_subscribed']);
            return $c;
        }
    }

    $data = ch_fetch($rawId);

    $toCache = $data;
    unset($toCache['is_subscribed']);
    @file_put_contents($key, json_encode($toCache, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    if (empty($data['exists'])) {
        $metaTtl = defined('CACHE_TTL_METADATA') ? CACHE_TTL_METADATA : 300;
        @touch($key, time() - $ttl + $metaTtl);
    }
    return $data;
}

if ($channel_id === '') {
    $channelError     = 'not_found';
    $channelErrorText = 'This channel does not exist.';
} else {
    $d = ch_fetch_cached($channel_id);

    if (empty($d['exists'])) {
        $channelError     = $d['error'] ?? 'unavailable';
        $channelErrorText = $d['errorText'] ?? '';
    } else {
        $channelExists       = true;
        $channelId           = $d['id'];
        $channelTitle        = $d['title'];
        $channelDescription  = $d['description'];
        $channelKeywords     = $d['keywords'];
        $channelVanityUrl    = $d['vanityUrl'];
        $channelAvatar       = yt_direct_avatar($d['avatar']);
        $channelBanner       = preg_replace('#^((?:https:)?//[^?]*(?:ggpht|googleusercontent)\.com/[^?]*?)=[^/]*$#', '$1=w2560', (string)$d['banner']);
        $channelSubscribers  = $d['subscribers'];
        $channelVideoCountCh = $d['videoCount'];
        $channelTotalViews   = $d['totalViews'];
        $channelJoined       = $d['joined'];
        $channelCountry      = $d['country'];
        $channelLinks        = $d['links'];
        $channelVideos       = $d['videos'];
        $channelShorts       = $d['shorts'] ?? [];
        $channelPlaylists    = $d['playlists'] ?? [];
        $channelFeatured     = $channelVideos[0] ?? null;
        if (array_key_exists('is_subscribed', $d)) {
            $channelIsSubscribed = (bool) $d['is_subscribed'];
        }
    }
}

$title = $channelExists ? $channelTitle : 'YouTube';