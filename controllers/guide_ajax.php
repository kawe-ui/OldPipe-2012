<?php
/**
 * guide_ajax.php — ленты гайда 2012 (исправленная версия)
 * Защита от HTML-мусора в JSON-ответе.
 */

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

if (ob_get_level() === 0) {
    ob_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');

$ytAccount     = null;
$ytAccessToken = '';
$ytLoggedIn    = false;
$oldera        = true;
$__ga_done     = false;

function _ga_dbg(string $m): string {
    $local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    return $local && $m !== '' ? ' [' . htmlspecialchars($m, ENT_QUOTES, 'UTF-8') . ']' : '';
}

register_shutdown_function(static function () {
    $out = '';
    while (ob_get_level() > 0) {
        $out = ob_get_clean() . $out;
    }

    if (!empty($GLOBALS['__ga_done'])) {
        if ($out !== '' && $out !== false) {
            echo $out;
        }
        return;
    }

    $err = error_get_last();
    $isFatal = $err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true);

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(200);
    }

    $trimmed = is_string($out) ? ltrim($out) : '';
    if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
        echo $out;
        return;
    }

    echo json_encode([
        'feed_html' => '<div class="feed-header no-metadata"><div class="feed-header-details"><h2>From YouTube</h2></div></div>'
            . '<div class="feed-container"><div class="feed-page"><p class="feed-message">'
            . 'We were unable to complete the request, please try again later.'
            . _ga_dbg($isFatal ? ($err['message'] ?? 'fatal') . ' @ ' . basename((string)($err['file'] ?? '')) . ':' . ($err['line'] ?? 0) : 'non-json output: ' . mb_substr(strip_tags((string)$out), 0, 200))
            . '</p></div></div>',
        'error'       => $isFatal ? ($err['message'] ?? 'fatal') : 'non-json output intercepted',
        'file'        => $isFatal && isset($err['file']) ? basename((string)$err['file']) : '',
        'line'        => $isFatal ? ($err['line'] ?? 0) : 0,
        'raw_preview' => is_string($out) ? mb_substr($out, 0, 300) : '',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
});

try {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/models/servermain.php';
    if (is_file($_SERVER['DOCUMENT_ROOT'] . '/includes/config.inc.php')) {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.inc.php';
    }
    if (is_file($_SERVER['DOCUMENT_ROOT'] . '/includes/auth.inc.php')) {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/auth.inc.php';
    }
    if (is_file($_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php')) {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php';
    }

    if (function_exists('yt_account_info')) {
        try { $ytAccount = yt_account_info(); } catch (Throwable $e) { $ytAccount = null; }
    }
    if (function_exists('yt_google_access_token')) {
        try { $ytAccessToken = (string)yt_google_access_token(); } catch (Throwable $e) { $ytAccessToken = ''; }
    }
    $ytLoggedIn = ($ytAccount !== null)
        || (function_exists('yt_should_auth') && yt_should_auth());

} catch (Throwable $e) {
    error_log('guide_ajax bootstrap: ' . $e->getMessage());
}

if (!function_exists('is_bad_avatar')) {
    function is_bad_avatar(string $url): bool
    {
        if ($url === '') return true;
        $url = strtolower($url);
        // YouTube's normal avatar resize pattern - appears on real avatars too,
        // so we do NOT filter it out to avoid blocking valid channel avatars.
        $bad = [
            'placeholder',
            'pixel-vfl',
            'no_photo',
            'yt3.ggpht.com/a/default',
            '/default.jpg',
            'default-user',
        ];
        foreach ($bad as $b) {
            if (str_contains($url, $b)) return true;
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

if (!function_exists('default_avatar')) {
    function default_avatar(?string $url): string
    {
        $url = trim((string)$url);
        // Only return default if URL is completely empty
        // For any non-empty URL, try to use it as-is (the caller will handle validation)
        // This ensures real avatars are shown instead of being replaced with default
        if ($url === '') return '/dynamic/pfp/default.png';
        // If it's already a dynamic/pfp path, return as-is
        if (strpos($url, '/dynamic/pfp/') === 0) return $url;
        // If it looks like a YouTube avatar URL (starts with http or //), proxy it through pfp.php
        // Otherwise return the URL unchanged - the HTML will handle display
        if (preg_match('#^https?://#i', $url)) {
            return '/dynamic/pfp/pfp.php?u=' . rawurlencode($url);
        }
        if (strpos($url, '//') === 0) {
            return '/dynamic/pfp/pfp.php?u=' . rawurlencode('https:' . $url);
        }
        // Return the original URL unchanged - don't assume it's "bad"
        return $url;
    }
}

function _ga_clean_text(string $text, int $maxLen = 160): string {
    if ($text === '') return '';
    if (function_exists('iconv')) {
        $c = @iconv('UTF-8', 'UTF-8//IGNORE', $text);
        if (is_string($c)) $text = $c;
    }
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    $text = trim($text);
    if ($text === '') return '';
    if ($maxLen > 0 && mb_strlen($text, 'UTF-8') > $maxLen) {
        $text = mb_substr($text, 0, $maxLen - 3, 'UTF-8') . '...';
    }
    return $text;
}

function _ga_text_node($n): string {
    if (is_string($n)) return trim($n);
    if (!is_array($n)) return '';
    if (isset($n['simpleText'])) return trim((string)$n['simpleText']);
    if (isset($n['content']) && is_string($n['content'])) return trim($n['content']);
    if (!empty($n['runs']) && is_array($n['runs'])) {
        $t = '';
        foreach ($n['runs'] as $r) {
            if (is_array($r)) $t .= (string)($r['text'] ?? '');
        }
        return trim($t);
    }
    $lbl = $n['accessibility']['accessibilityData']['label'] ?? ($n['label'] ?? '');
    return is_string($lbl) ? trim($lbl) : '';
}

function _ga_parse_views_int($raw): int {
    if ($raw === null || $raw === '') return 0;
    if (is_int($raw) || is_float($raw)) return max(0, (int)$raw);
    $s = trim((string)$raw);
    if ($s === '') return 0;
    if (preg_match('/\bno\s+views\b/i', $s)) return 0;

    $sNorm = preg_replace('/\b(?:views?|watching(?:\s+now)?)\b/i', '', $s) ?? $s;
    $sNorm = trim($sNorm);

    // Handle K/M/B suffixes
    if (preg_match('/^([0-9]+(?:[.,][0-9]+)?)\s*([KMB])$/i', $sNorm, $m)) {
        $num = (float)str_replace(',', '.', $m[1]);
        $mult = match (strtoupper($m[2])) {
            'K' => 1000,
            'M' => 1000000,
            'B' => 1000000000,
            default => 1,
        };
        return max(0, (int)round($num * $mult));
    }

    // Handle formatted numbers like "1,234" or "1 234"
    if (preg_match('/\b\d{1,3}(?:[\s,\x{00A0}]\d{3})+\b/u', $sNorm, $mExact)) {
        $digits = preg_replace('/\D+/', '', $mExact[0]) ?? '';
        return $digits !== '' && (int)$digits > 0 ? (int)$digits : 0;
    }

    // Extract just digits - but be careful not to strip leading zeros from meaningful numbers
    $digits = preg_replace('/\D+/', '', $sNorm);
    // If the original string was just digits or had simple format, use it
    if ($digits !== '' && $digits !== '') {
        $val = (int)$digits;
        return $val > 0 ? $val : 0;
    }
    return 0;
}

if (!function_exists('expand_count')) {
    function expand_count($raw): string {
        $n = _ga_parse_views_int($raw);
        return $n > 0 ? (string)$n : '';
    }
}

if (!function_exists('format_view_count')) {
    function format_view_count($raw): string {
        $n = _ga_parse_views_int($raw);
        if ($n <= 0) return '';
        return number_format($n, 0, '.', ',') . ($n === 1 ? ' view' : ' views');
    }
}

if (!function_exists('runs_to_text')) {
    function runs_to_text(array $runs): string {
        $t = '';
        foreach ($runs as $r) $t .= $r['text'] ?? '';
        return $t;
    }
}

if (!function_exists('best_thumb')) {
    function best_thumb(array $thumbs, int $minWidth = 0): string {
        if ($thumbs === []) return '';
        usort($thumbs, function ($a, $b) {
            return (int)($b['width'] ?? 0) - (int)($a['width'] ?? 0);
        });
        foreach ($thumbs as $t) {
            if ((int)($t['width'] ?? 0) >= $minWidth && !empty($t['url'])) return $t['url'];
        }
        return $thumbs[0]['url'] ?? '';
    }
}

try {

$req = array_merge($_GET, $_POST);

foreach (['action_dismiss_video', 'action_dismiss_channel', 'action_dismiss_item'] as $a) {
    if (isset($req[$a])) {
        $__ga_done = true;
        $GLOBALS['__ga_done'] = true;
        while (ob_get_level() > 0) { ob_end_clean(); }
        echo json_encode(['success' => 1]);
        exit;
    }
}

function _ga_parse_video(array $vr): ?array {
    $id = $vr['videoId'] ?? '';
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) return null;

    foreach ($vr['thumbnailOverlays'] ?? [] as $ov) {
        $style = $ov['thumbnailOverlayTimeStatusRenderer']['style'] ?? '';
        if (in_array($style, ['LIVE', 'SHORTS'], true)) return null;
    }

    $title = _ga_text_node($vr['title'] ?? null);
    if (trim($title) === '') return null;

    $author = ''; $authorId = '';
    foreach (['ownerText', 'shortBylineText', 'longBylineText'] as $f) {
        if (!empty($vr[$f]['runs'][0])) {
            $author   = _ga_clean_text((string)($vr[$f]['runs'][0]['text'] ?? ''), 100);
            $authorId = (string)($vr[$f]['runs'][0]['navigationEndpoint']['browseEndpoint']['browseId'] ?? '');
            if ($author !== '') break;
        }
    }

    $avatar = '';
// Try multiple avatar paths from YouTube API response
$avatarCandidates = [];
// Path 1: channelThumbnailSupportedRenderers -> channelThumbnailWithLinkRenderer -> thumbnail -> thumbnails
$p1 = $vr['channelThumbnailSupportedRenderers']['channelThumbnailWithLinkRenderer']['thumbnail']['thumbnails'] ?? null;
if (is_array($p1)) $avatarCandidates[] = $p1;
// Path 2: channelThumbnail -> thumbnails
$p2 = $vr['channelThumbnail']['thumbnails'] ?? null;
if (is_array($p2)) $avatarCandidates[] = $p2;
// Path 3: direct channelThumbnail thumbnails
$p3 = $vr['channelThumbnail'] ?? null;
if (is_array($p3)) $avatarCandidates[] = $p3['thumbnails'] ?? null;
// Path 4: contentImage -> thumbnailViewModel -> image -> sources
// Path 5: channelMetadataRenderer -> avatar -> thumbnails (from lockup)
$p5 = $vr['metadata']['channelMetadataRenderer']['avatar']['thumbnails'] ?? null;
if (is_array($p5)) $avatarCandidates[] = $p5;

foreach ($avatarCandidates as $candidates) {
    if (is_array($candidates) && $candidates !== []) {
        $avatar = best_thumb($candidates);
        if ($avatar !== '') break;
    }
}

    $thumb = best_thumb($vr['thumbnail']['thumbnails'] ?? []);
    if ($thumb === '') $thumb = "https://i.ytimg.com/vi/{$id}/mqdefault.jpg";

    $duration = _ga_text_node($vr['lengthText'] ?? null);
    if ($duration === '') {
        foreach ($vr['thumbnailOverlays'] ?? [] as $ov) {
            $duration = _ga_text_node($ov['thumbnailOverlayTimeStatusRenderer']['text'] ?? null);
            if ($duration !== '') break;
        }
    }

    $viewsRaw = $vr['viewCountText']['accessibility']['accessibilityData']['label']
        ?? _ga_text_node($vr['viewCountText'] ?? null);
    if ($viewsRaw === '') {
        $viewsRaw = $vr['shortViewCountText']['accessibility']['accessibilityData']['label']
            ?? _ga_text_node($vr['shortViewCountText'] ?? null);
    }
    // Try detailedMetadata viewCount as additional fallback
    if ($viewsRaw === '') {
        $dm = $vr['detailedMetadataSnippets'] ?? null;
        if (is_array($dm) && isset($dm[0]['viewCount'])) {
            $viewsRaw = $dm[0]['viewCount'];
        }
    }
    // Try viewCountLong as additional fallback
    if ($viewsRaw === '') {
        $vl = $vr['viewCountLong'] ?? null;
        if ($vl !== '' && $vl !== null) {
            $viewsRaw = (string)$vl;
        }
    }
    // Parse the view count - ensure we get a valid number
    $viewsInt = _ga_parse_views_int($viewsRaw);
    $views = $viewsInt > 0 ? (string)$viewsInt : '';
    // If still empty but raw data existed, try one more pass with the raw text
    if ($views === '' && $viewsRaw !== '') {
        // Try extracting just the number portion
        $digits = preg_replace('/\D+/', '', $viewsRaw);
        if ($digits !== '' && $digits !== '0') {
            $views = $digits;
        }
    }

    $desc = '';
    // Try descriptionSnippet first
    if (!empty($vr['descriptionSnippet'])) {
        $node = $vr['descriptionSnippet'];
        $desc = _ga_clean_text(_ga_text_node($node), 160);
    }
    // Try attributedDescription
    if ($desc === '' && !empty($vr['attributedDescription'])) {
        $node = $vr['attributedDescription'];
        $desc = _ga_clean_text(_ga_text_node($node), 160);
    }
    // Try detailedMetadataSnippets
    if ($desc === '' && !empty($vr['detailedMetadataSnippets'])) {
        $node = $vr['detailedMetadataSnippets'][0]['snippetText'] ?? null;
        $desc = _ga_clean_text(_ga_text_node($node), 160);
    }
    // Try secondaryText as last resort
    if ($desc === '' && !empty($vr['secondaryText'])) {
        $node = $vr['secondaryText'];
        $desc = _ga_clean_text(_ga_text_node($node), 160);
    }

    return [
        'id' => $id, 'title' => $title, 'author' => $author, 'authorId' => $authorId,
        'authorAvatar' => $avatar, 'thumbnail' => $thumb, 'duration' => $duration,
        'views' => $views, 'publishedAgo' => _ga_text_node($vr['publishedTimeText'] ?? null),
        'description' => $desc,
    ];
}

function _ga_parse_lockup(array $lv): ?array {
    if (($lv['contentType'] ?? '') !== 'LOCKUP_CONTENT_TYPE_VIDEO') return null;
    $id = $lv['contentId'] ?? '';
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) return null;

    $md    = $lv['metadata']['lockupMetadataViewModel'] ?? [];
    $title = _ga_clean_text(_ga_text_node($md['title'] ?? null), 140);
    if ($title === '') return null;

    $author = ''; $authorId = ''; $views = ''; $ago = ''; $desc = '';
    $rows = $md['metadata']['contentMetadataViewModel']['metadataRows'] ?? [];
    foreach ($rows as $row) {
        foreach ($row['metadataParts'] ?? [] as $part) {
            $txt = _ga_text_node($part['text'] ?? $part);
            if ($txt === '') continue;
            if (preg_match('/\b(?:views?|watching(?:\s+now)?)\b/i', $txt)) {
                if ($views === '') $views = expand_count($txt);
            } elseif (preg_match('/\bago$|^Streamed|^Scheduled|^Premiere/i', $txt)) {
                if ($ago === '') $ago = preg_replace('/^Streamed\s+/i', '', $txt);
            } elseif ($author === '') {
                $author   = _ga_clean_text($txt, 100);
                $authorId = (string)($part['text']['commandRuns'][0]['onTap']['innertubeCommand']['browseEndpoint']['browseId'] ?? '');
            }
        }
    }

    if ($views === '') {
        $lbl = (string)($md['metadata']['contentMetadataViewModel']['accessibilityText'] ?? '');
        if ($lbl !== '' && preg_match('/\b(?:views?|watching)\b/i', $lbl)) {
            $views = expand_count($lbl);
        }
    }

    $avatar = '';
// Try multiple avatar paths from lockup metadata
$avatarCandidates = [];
// Path 1: decoratedAvatarViewModel -> avatar -> avatarViewModel -> image -> sources
$p1 = $md['image']['decoratedAvatarViewModel']['avatar']['avatarViewModel']['image']['sources'] ?? null;
if (is_array($p1)) $avatarCandidates[] = $p1;
// Path 2: avatarViewModel -> image -> sources
$p2 = $md['image']['avatarViewModel']['image']['sources'] ?? null;
if (is_array($p2)) $avatarCandidates[] = $p2;
// Path 3: direct image -> sources
$p3 = $md['image']['sources'] ?? null;
if (is_array($p3)) $avatarCandidates[] = $p3;
// Path 4: lockup metadata image -> decoratedAvatarViewModel -> avatar -> avatarViewModel -> image -> sources
$p4 = $lv['metadata']['image']['decoratedAvatarViewModel']['avatar']['avatarViewModel']['image']['sources'] ?? null;
if (is_array($p4)) $avatarCandidates[] = $p4;
// Path 5: lockup metadata image -> avatarViewModel -> image -> sources
$p5 = $lv['metadata']['image']['avatarViewModel']['image']['sources'] ?? null;
if (is_array($p5)) $avatarCandidates[] = $p5;

foreach ($avatarCandidates as $candidates) {
    if (is_array($candidates) && $candidates !== []) {
        $avatar = best_thumb($candidates);
        if ($avatar !== '') break;
    }
}

    $thumb = "https://i.ytimg.com/vi/{$id}/mqdefault.jpg";
    $tvm   = $lv['contentImage']['thumbnailViewModel'] ?? [];
    $best  = best_thumb($tvm['image']['sources'] ?? []);
    if ($best !== '') $thumb = $best;

    $duration = '';
    foreach ($tvm['overlays'] ?? [] as $ov) {
        foreach ($ov['thumbnailBottomOverlayViewModel']['badges'] ?? [] as $b) {
            $t = (string)($b['thumbnailBadgeViewModel']['text'] ?? '');
            if (preg_match('/^\d+:\d{2}(:\d{2})?$/', $t)) { $duration = $t; break 2; }
        }
    }

    return [
        'id' => $id, 'title' => $title, 'author' => $author, 'authorId' => $authorId,
        'authorAvatar' => $avatar, 'thumbnail' => $thumb, 'duration' => $duration,
        'views' => $views, 'publishedAgo' => $ago, 'description' => $desc,
    ];
}

function _ga_collect(array $node, array &$out, int $depth = 0): void {
    if ($depth > 30 || count($out) >= 40) return;
    foreach ($node as $key => $value) {
        if (!is_array($value)) continue;
        switch ($key) {
            case 'videoRenderer':
            case 'gridVideoRenderer':
            case 'playlistVideoRenderer':
                $p = _ga_parse_video($value);
                if ($p !== null) $out[] = $p;
                break;
            case 'richItemRenderer':
                $inner = $value['content'] ?? [];
                if (!empty($inner['videoRenderer'])) {
                    $p = _ga_parse_video($inner['videoRenderer']);
                    if ($p !== null) $out[] = $p;
                } else {
                    _ga_collect($inner, $out, $depth + 1);
                }
                break;
            case 'lockupViewModel':
                $p = _ga_parse_lockup($value);
                if ($p !== null) $out[] = $p;
                break;
            default:
                _ga_collect($value, $out, $depth + 1);
        }
    }
}

function _ga_can_auth(): bool {
    if (function_exists('yt_should_auth') && yt_should_auth()) return true;
    return !empty($_COOKIE['SAPISID']) || !empty($_COOKIE['__Secure-3PAPISID']);
}

function _ga_next_cache_get(string $id): ?array {
    $dir = (defined('CACHE_DIR') ? CACHE_DIR : (sys_get_temp_dir() . '/yt_cache')) . '/ga_next';
    $f = $dir . '/' . $id . '.json';
    if (!is_file($f) || (time() - (int)@filemtime($f)) > 3600) return null;
    $d = json_decode((string)@file_get_contents($f), true);
    return is_array($d) ? $d : null;
}

function _ga_next_cache_set(string $id, array $meta): void {
    $dir = (defined('CACHE_DIR') ? CACHE_DIR : (sys_get_temp_dir() . '/yt_cache')) . '/ga_next';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    @file_put_contents($dir . '/' . $id . '.json', json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function _ga_extract_next_meta(array $data): array {
    $out = [
        'views' => '',
        'description' => '',
        'author' => '',
        'authorId' => '',
        'authorAvatar' => '',
        'publishedAgo' => '',
    ];

    $contents = $data['contents']['twoColumnWatchNextResults']['results']['results']['contents'] ?? [];
    if (is_array($contents)) {
        foreach ($contents as $item) {
            if (!is_array($item)) continue;
            if (isset($item['videoPrimaryInfoRenderer'])) {
                $pi = $item['videoPrimaryInfoRenderer'];
                $vRaw = _ga_text_node($pi['viewCount']['videoViewCountRenderer']['viewCount'] ?? null);
                if ($vRaw === '') {
                    $vRaw = _ga_text_node($pi['viewCount']['videoViewCountRenderer']['shortViewCount'] ?? null);
                }
                $vInt = _ga_parse_views_int($vRaw);
                if ($vInt > 0) $out['views'] = (string)$vInt;
                if ($out['publishedAgo'] === '') {
                    $dt = _ga_text_node($pi['dateText'] ?? null);
                    if ($dt !== '' && !preg_match('/live|watching/i', $dt)) $out['publishedAgo'] = $dt;
                }
            }
            if (isset($item['videoSecondaryInfoRenderer'])) {
                $si = $item['videoSecondaryInfoRenderer'];
                $desc = '';
                if (isset($si['attributedDescription']['content']) && is_string($si['attributedDescription']['content'])) {
                    $desc = $si['attributedDescription']['content'];
                } elseif (isset($si['description'])) {
                    $desc = _ga_text_node($si['description']);
                }
                if (trim($desc) !== '') $out['description'] = _ga_clean_text($desc, 160);

                $owner = $si['owner']['videoOwnerRenderer'] ?? [];
                $author = _ga_clean_text(_ga_text_node($owner['title'] ?? null), 100);
                if ($author !== '') $out['author'] = $author;
                $aid = (string)($owner['navigationEndpoint']['browseEndpoint']['browseId'] ?? '');
                if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $aid)) $out['authorId'] = $aid;
                $av = best_thumb($owner['thumbnail']['thumbnails'] ?? []);
                if ($av !== '') $out['authorAvatar'] = $av;
            }
        }
    }
    return $out;
}

function _ga_fetch_next_batch(array $ids, int $timeout = 6): array {
    $ids = array_values(array_unique(array_filter($ids, static fn($id) => is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id))));
    if ($ids === []) return [];

    $out = [];
    $need = [];
    foreach ($ids as $id) {
        $c = _ga_next_cache_get($id);
        if ($c !== null && ($c['authorAvatar'] ?? '') !== '') {
            $out[$id] = $c;
        } else {
            $need[] = $id;
        }
    }
    if ($need === [] || !defined('INNERTUBE_BASE_URL') || !defined('INNERTUBE_API_KEY')) {
        return $out;
    }

    $url = rtrim((string)INNERTUBE_BASE_URL, '/') . '/next?key=' . rawurlencode((string)INNERTUBE_API_KEY) . '&prettyPrint=false';
    $ver = defined('INNERTUBE_CLIENT_VER') ? (string)INNERTUBE_CLIENT_VER : '2.20260709.01.00';
    $ctx = function_exists('innertube_context') ? innertube_context('en', 'US') : [
        'client' => ['hl' => 'en', 'gl' => 'US', 'clientName' => 'WEB', 'clientVersion' => $ver],
    ];

    foreach (array_chunk($need, 10) as $chunk) {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($chunk as $id) {
            $payload = json_encode(['context' => $ctx, 'videoId' => $id], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payload === false) continue;

            $ch = curl_init($url);
            if ($ch === false) continue;
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_ENCODING       => '',
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Origin: https://www.youtube.com',
                    'Referer: https://www.youtube.com/',
                    'X-YouTube-Client-Name: 1',
                    'X-YouTube-Client-Version: ' . $ver,
                    'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
                    'Accept: application/json',
                ],
            ]);
            if (function_exists('_itube_ssl_opts')) _itube_ssl_opts($ch);
            if (function_exists('_itube_proxy_opts')) _itube_proxy_opts($ch);
            curl_multi_add_handle($mh, $ch);
            $handles[] = [$ch, $id];
        }

        $running = null;
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) curl_multi_select($mh, 0.25);
        } while ($running && $st === CURLM_OK);

        foreach ($handles as [$ch, $id]) {
            $body = curl_multi_getcontent($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);

            if ($code === 200 && is_string($body) && $body !== '') {
                $j = json_decode($body, true);
                if (is_array($j)) {
                    $meta = _ga_extract_next_meta($j);
                    if ($meta['description'] !== '' || $meta['views'] !== '' || $meta['author'] !== '') {
                        _ga_next_cache_set($id, $meta);
                        $out[$id] = $meta;
                    }
                }
            }
        }
        unset($handles, $mh);
    }

    return $out;
}

function _ga_enrich_via_next(array &$videos, int $maxItems = 20): void {
    if ($videos === []) return;
    $ids = [];
    foreach ($videos as $v) {
        if (!is_array($v)) continue;
        $id = (string)($v['id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) continue;
        $needDesc  = trim((string)($v['description'] ?? '')) === '';
        $needViews = _ga_parse_views_int($v['views'] ?? '') <= 0;
        $needAvatar = trim((string)($v['authorAvatar'] ?? '')) === '';
        if ($needDesc || $needViews || $needAvatar) {
            $ids[] = $id;
            if (count($ids) >= $maxItems) break;
        }
    }
    if ($ids === []) return;

    $map = _ga_fetch_next_batch($ids, 6);
    foreach ($videos as &$v) {
        $id = (string)($v['id'] ?? '');
        if ($id === '' || empty($map[$id])) continue;
        $m = $map[$id];
        if (trim((string)($v['description'] ?? '')) === '' && $m['description'] !== '') {
            $v['description'] = $m['description'];
        }
        if (_ga_parse_views_int($v['views'] ?? '') <= 0 && $m['views'] !== '') {
            $v['views'] = $m['views'];
        }
        if (trim((string)($v['author'] ?? '')) === '' && $m['author'] !== '') {
            $v['author'] = $m['author'];
        }
        if (trim((string)($v['authorId'] ?? '')) === '' && $m['authorId'] !== '') {
            $v['authorId'] = $m['authorId'];
        }
        if (trim((string)($v['authorAvatar'] ?? '')) === '' && $m['authorAvatar'] !== '') {
            $v['authorAvatar'] = $m['authorAvatar'];
        }
        if (trim((string)($v['publishedAgo'] ?? '')) === '' && $m['publishedAgo'] !== '') {
            $v['publishedAgo'] = $m['publishedAgo'];
        }
    }
    unset($v);
}

function _ga_videos_from_browse(string $browseId, string $params = ''): array {
    $out = [];
    try {
        if (!function_exists('innertube_post')) return $out;
        $payload = ['browseId' => $browseId];
        if ($params !== '') $payload['params'] = $params;
        $raw = innertube_post('browse', $payload);
        if ($raw !== null) _ga_collect($raw, $out);
    } catch (Throwable $e) {
        error_log('guide_ajax browse: ' . $e->getMessage());
    }
    return $out;
}

function _ga_videos_from_browse_auth(string $browseId, string $params = ''): array {
    $out = [];
    $payload = ['browseId' => $browseId];
    if ($params !== '') $payload['params'] = $params;
    try {
        $raw = null;
        if (function_exists('yt_innertube_authed') && _ga_can_auth()) {
            $raw = yt_innertube_authed('browse', $payload);
        }
        if ($raw === null && function_exists('innertube_post')) {
            $raw = innertube_post('browse', $payload);
        }
        if ($raw !== null) _ga_collect($raw, $out);
    } catch (Throwable $e) {
        error_log('guide_ajax browse_auth ' . $browseId . ': ' . $e->getMessage());
    }
    return $out;
}

function _ga_avatar_cache_get(string $channelId): string {
    static $mem = [];
    if (isset($mem[$channelId])) return $mem[$channelId];
    $dir = defined('CACHE_DIR') ? CACHE_DIR : (sys_get_temp_dir() . '/yt_cache');
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $f = $dir . '/ch_avatar_' . sha1($channelId) . '.txt';
    if (is_file($f) && (time() - filemtime($f)) < 86400) {
        $u = trim((string)@file_get_contents($f));
        if ($u !== '') return $mem[$channelId] = $u;
    }
    return '';
}

function _ga_avatar_cache_set(string $channelId, string $url): void {
    if ($channelId === '' || $url === '') return;
    $dir = defined('CACHE_DIR') ? CACHE_DIR : (sys_get_temp_dir() . '/yt_cache');
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    @file_put_contents($dir . '/ch_avatar_' . sha1($channelId) . '.txt', $url);
}

// Channel display-name cache: modern lockupViewModel feed items carry no author
// name, so we resolve it once per channel and remember it (30 days).
function _ga_author_cache_get(string $channelId): string {
    static $mem = [];
    if (isset($mem[$channelId])) return $mem[$channelId];
    $dir = defined('CACHE_DIR') ? CACHE_DIR : (sys_get_temp_dir() . '/yt_cache');
    $f = $dir . '/ch_name_' . sha1($channelId) . '.txt';
    if (is_file($f) && (time() - filemtime($f)) < 2592000) {
        $n = trim((string)@file_get_contents($f));
        if ($n !== '') return $mem[$channelId] = $n;
    }
    return '';
}

function _ga_author_cache_set(string $channelId, string $name): void {
    $name = trim($name);
    if ($channelId === '' || $name === '') return;
    $dir = defined('CACHE_DIR') ? CACHE_DIR : (sys_get_temp_dir() . '/yt_cache');
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    @file_put_contents($dir . '/ch_name_' . sha1($channelId) . '.txt', $name);
}

// Resolve a channel's display name: cache first, then a channelMetadataRenderer
// browse (authed when possible), then empty string. Never throws.
function _ga_resolve_author_name(string $channelId): string {
    if (!preg_match('/^UC[A-Za-z0-9_-]{22}$/', $channelId)) return '';
    $cached = _ga_author_cache_get($channelId);
    if ($cached !== '') return $cached;
    if (!function_exists('innertube_post')) return '';
    try {
        $raw = null;
        if (function_exists('yt_innertube_authed') && _ga_can_auth()) {
            $raw = @yt_innertube_authed('browse', ['browseId' => $channelId]);
        }
        if (!is_array($raw)) {
            $raw = @innertube_post('browse', ['browseId' => $channelId]);
        }
        if (!is_array($raw)) return '';
        $title = trim((string)($raw['metadata']['channelMetadataRenderer']['title'] ?? ''));
        if ($title === '') {
            // fall back to pageHeaderViewModel title
            $stack = [$raw]; $d = 0;
            while ($stack && $d < 40) {
                $n = array_pop($stack); $d++;
                if (!is_array($n)) continue;
                if (isset($n['pageHeaderViewModel'])) {
                    $t = $n['pageHeaderViewModel']['title'] ?? null;
                    if (is_array($t)) $title = trim((string)($t['content'] ?? ''));
                    elseif (is_string($t)) $title = trim($t);
                    if ($title !== '') break;
                }
                foreach ($n as $v) if (is_array($v)) $stack[] = $v;
            }
        }
        if ($title !== '') {
            _ga_author_cache_set($channelId, $title);
            return $title;
        }
    } catch (Throwable $e) {
        error_log('guide_ajax author resolve: ' . $e->getMessage());
    }
    return '';
}

// Fill empty authors in a video list from the cache / channel lookup.
function _ga_fill_authors(array &$videos, int $limit = 30): void {
    $done = 0;
    $need = [];
    foreach ($videos as $i => $v) {
        if (!is_array($v)) continue;
        $author = trim((string)($v['author'] ?? ''));
        $cid    = (string)($v['authorId'] ?? '');
        if ($author !== '' || $cid === '') continue;
        $cached = _ga_author_cache_get($cid);
        if ($cached !== '') { $videos[$i]['author'] = $cached; continue; }
        if ($done < $limit) { $need[$cid][] = $i; $done++; }
    }
    foreach ($need as $cid => $indexes) {
        $name = _ga_resolve_author_name($cid);
        if ($name === '') continue;
        foreach ($indexes as $i) $videos[$i]['author'] = $name;
        foreach ($videos as $j => $v) {
            if (is_array($v) && ($v['authorId'] ?? '') === $cid && trim((string)($v['author'] ?? '')) === '') {
                $videos[$j]['author'] = $name;
            }
        }
    }
}

function _ga_fetch_channel_avatar(string $channelId): string {
    $cached = _ga_avatar_cache_get($channelId);
    if ($cached !== '') return $cached;
    if (!function_exists('innertube_post')) return '';
    try {
        $raw = null;
        if (function_exists('yt_innertube_authed') && _ga_can_auth()) {
            $raw = yt_innertube_authed('browse', ['browseId' => $channelId]);
        }
        if ($raw === null) {
            $raw = innertube_post('browse', ['browseId' => $channelId]);
        }
        if (!is_array($raw)) return '';
        // Try multiple avatar paths from channel metadata
        $avatarCandidates = [];
        // Path 1: channelMetadataRenderer -> avatar -> thumbnails
        $p1 = $raw['metadata']['channelMetadataRenderer']['avatar']['thumbnails'] ?? null;
        if (is_array($p1)) $avatarCandidates[] = $p1;
        // Path 2: channelMetadataRenderer -> pageHeaderViewModel -> avatar -> thumbnails
        $p2 = $raw['metadata']['channelMetadataRenderer']['pageHeaderViewModel']['avatar']['thumbnails'] ?? null;
        if (is_array($p2)) $avatarCandidates[] = $p2;
        // Path 3: channelMetadataRenderer -> avatar -> decoratedAvatarViewModel -> avatarViewModel -> image -> sources
        $p3 = $raw['metadata']['channelMetadataRenderer']['avatar']['decoratedAvatarViewModel']['avatarViewModel']['image']['sources'] ?? null;
        if (is_array($p3)) $avatarCandidates[] = $p3;
        // Path 4: channelMetadataRenderer -> avatar -> image -> sources
        $p4 = $raw['metadata']['channelMetadataRenderer']['avatar']['image']['sources'] ?? null;
        if (is_array($p4)) $avatarCandidates[] = $p4;

        // Path 5: current channel header layout
        $p5 = $raw['header']['pageHeaderRenderer']['content']['pageHeaderViewModel']['image']['decoratedAvatarViewModel']['avatar']['avatarViewModel']['image']['sources'] ?? null;
        if (is_array($p5)) $avatarCandidates[] = $p5;

        foreach ($avatarCandidates as $candidates) {
            $url = best_thumb($candidates);
            if ($url !== '') {
                _ga_avatar_cache_set($channelId, $url);
                return $url;
            }
        }

        // Fallback: walk the raw data structure looking for avatar thumbnails
        $ph = null;
        $stack = [$raw];
        $d = 0;
        while ($stack && $d < 50) {
            $n = array_pop($stack); $d++;
            if (!is_array($n)) continue;
            if (isset($n['pageHeaderViewModel'])) { $ph = $n['pageHeaderViewModel']; break; }
            foreach ($n as $v) if (is_array($v)) $stack[] = $v;
        }
        if (is_array($ph)) {
            $url = best_thumb($ph['image']['sources'] ?? ($ph['avatar']['thumbnails'] ?? []));
            if ($url !== '') {
                _ga_avatar_cache_set($channelId, $url);
                return $url;
            }
        }
    } catch (Throwable $e) {
        error_log('guide_ajax avatar: ' . $e->getMessage());
    }
    return '';
}

function _ga_fill_avatars(array &$videos, int $limit = 25): void {
    $need = [];
    foreach ($videos as $i => $v) {
        $av = trim((string)($v['authorAvatar'] ?? ''));
        $cid = (string)($v['authorId'] ?? '');
        if ($av !== '' || $cid === '' || !preg_match('/^UC[A-Za-z0-9_-]{22}$/', $cid)) continue;
        if (!isset($need[$cid])) $need[$cid] = [];
        $need[$cid][] = $i;
        if (count($need) >= $limit) break;
    }
    if ($need === []) return;

    foreach ($need as $cid => $indexes) {
        $url = _ga_fetch_channel_avatar($cid);
        if ($url === '') continue;
        foreach ($indexes as $i) {
            $videos[$i]['authorAvatar'] = $url;
        }
        foreach ($videos as $j => $v) {
            if (($v['authorId'] ?? '') === $cid && trim((string)($v['authorAvatar'] ?? '')) === '') {
                $videos[$j]['authorAvatar'] = $url;
            }
        }
    }
}

function _ga_videos_from_search(string $query): array {
    $out = [];
    try {
        if (!function_exists('innertube_post')) return $out;
        $raw = innertube_post('search', ['query' => $query, 'params' => 'EgIQAQ%3D%3D']);
        if ($raw !== null) _ga_collect($raw, $out);
        if (empty($out)) {
            $raw = innertube_post('search', ['query' => $query]);
            if ($raw !== null) _ga_collect($raw, $out);
        }
    } catch (Throwable $e) {
        error_log('guide_ajax search: ' . $e->getMessage());
    }
    return $out;
}

$feedTitle = 'From YouTube';
$feedKey   = 'youtube';
$videos    = [];

function _ga_channel_feed(string $uid): array {
    $uid = trim($uid);
    $browseId = (strpos($uid, 'UC') === 0) ? $uid : 'UC' . $uid;
    if (!preg_match('/^UC[A-Za-z0-9_-]{22}$/', $browseId)) return [[], 'Channel'];

    $videos = _ga_videos_from_browse_auth($browseId, 'EgZ2aWRlb3PyBgQKAjoA');
    if (empty($videos)) $videos = _ga_videos_from_browse_auth($browseId, 'EgZ2aWRlb3M%3D');
    if (empty($videos)) $videos = _ga_videos_from_browse_auth($browseId);

    $title = !empty($videos[0]['author']) ? $videos[0]['author'] : 'Channel';
    $meta = null;
    try {
        if (function_exists('yt_innertube_authed') && _ga_can_auth()) $meta = yt_innertube_authed('browse', ['browseId' => $browseId]);
        if (!is_array($meta) && function_exists('innertube_post')) $meta = innertube_post('browse', ['browseId' => $browseId]);
    } catch (Throwable $e) {
        error_log('guide_ajax channel meta: ' . $e->getMessage());
    }
    if (is_array($meta)) {
        $t = $meta['metadata']['channelMetadataRenderer']['title'] ?? '';
        if ($t !== '') $title = $t;
        $av = '';
$avCandidates = [];
// Path 1: channelMetadataRenderer -> avatar -> thumbnails
$p1 = $meta['metadata']['channelMetadataRenderer']['avatar']['thumbnails'] ?? null;
if (is_array($p1)) $avCandidates[] = $p1;
// Path 2: channelMetadataRenderer -> pageHeaderViewModel -> avatar -> thumbnails
$p2 = $meta['pageHeaderViewModel']['avatar']['thumbnails'] ?? null;
if (is_array($p2)) $avCandidates[] = $p2;
// Path 3: channelMetadataRenderer -> avatar -> decoratedAvatarViewModel -> avatarViewModel -> image -> sources
$p3 = $meta['metadata']['channelMetadataRenderer']['avatar']['decoratedAvatarViewModel']['avatarViewModel']['image']['sources'] ?? null;
if (is_array($p3)) $avCandidates[] = $p3;
// Path 4: channelMetadataRenderer -> avatar -> image -> sources
$p4 = $meta['metadata']['channelMetadataRenderer']['avatar']['image']['sources'] ?? null;
if (is_array($p4)) $avCandidates[] = $p4;

foreach ($avCandidates as $candidates) {
    if (is_array($candidates) && $candidates !== []) {
        $av = best_thumb($candidates);
        if ($av !== '') break;
    }
}
        foreach ($videos as &$v) {
            if (($v['author'] ?? '') === '') { $v['author'] = $title; }
            if (($v['authorId'] ?? '') === '') { $v['authorId'] = $browseId; }
            if (($v['authorAvatar'] ?? '') === '' && $av !== '') $v['authorAvatar'] = $av;
        }
        unset($v);
    }
    return [$videos, $title];
}

if (isset($req['action_load_main_feed'])) {
    $videos = _ga_videos_from_browse('FEwhat_to_watch');
    if (empty($videos)) $videos = _ga_videos_from_search('popular videos');
    $feedTitle = 'From YouTube';

} elseif (isset($req['action_load_system_feed']) || isset($req['action_load_personal_feed']) || isset($req['action_load_social_feed'])) {
    $feedRaw = trim((string)($req['feed_name'] ?? 'youtube'));
    $feedKey = strtolower($feedRaw);

    switch ($feedKey) {
        case 'trending':
            $videos = _ga_videos_from_search('trending videos today' . ($oldera ? ' before:2012' : ''));
            if (empty($videos)) $videos = _ga_videos_from_search('trending videos today');
            $feedTitle = 'Trending';
            break;

        case 'subscriptions':
        case 'all':
            $videos = _ga_videos_from_browse_auth('FEsubscriptions');
            $feedTitle = 'Subscriptions';
            break;

        case 'social_all':
        case 'social':
            $videos = _ga_videos_from_browse_auth('FEsubscriptions');
            $feedTitle = 'Social';
            break;

        case 'music':
            $videos = _ga_videos_from_search('popular music videos' . ($oldera ? ' before:2012' : ''));
            if (empty($videos)) $videos = _ga_videos_from_search('popular music videos');
            $feedTitle = 'Music';
            break;

        case 'popular':
            $videos = _ga_videos_from_search('popular videos this week' . ($oldera ? ' before:2012' : ''));
            if (empty($videos)) $videos = _ga_videos_from_search('popular videos this week');
            $feedTitle = 'Popular';
            break;

        case 'uploads':
            $feedTitle = 'Videos';
            $cid = '';
            $accName = '';
            $accAvatar = '';
            if (is_array($ytAccount)) {
                $cid = (string)($ytAccount['channelId'] ?? ($ytAccount['channel_id'] ?? ''));
                $accName = (string)($ytAccount['name'] ?? ($ytAccount['channel_title'] ?? ''));
                $accAvatar = (string)($ytAccount['avatar'] ?? ($ytAccount['channel_avatar'] ?? ($ytAccount['photo'] ?? '')));
            }
            if ($cid !== '' && preg_match('/^UC[A-Za-z0-9_-]{22}$/', $cid)) {
                $videos = _ga_videos_from_browse_auth($cid, 'EgZ2aWRlb3PyBgQKAjoA');
                if (empty($videos)) $videos = _ga_videos_from_browse_auth($cid, 'EgZ2aWRlb3M%3D');
                if (empty($videos)) $videos = _ga_videos_from_browse_auth($cid);
                if (!empty($videos)) {
                    if ($accName === '' && function_exists('innertube_post')) {
                        $meta = innertube_post('browse', ['browseId' => $cid]);
                        if (is_array($meta)) {
                            $t = $meta['metadata']['channelMetadataRenderer']['title'] ?? '';
                            if ($t !== '') $accName = $t;
                            if ($accAvatar === '') {
                                // Try multiple avatar paths from channel metadata
                                $accAvatarCandidates = [];
                                $p1 = $meta['metadata']['channelMetadataRenderer']['avatar']['thumbnails'] ?? null;
                                if (is_array($p1)) $accAvatarCandidates[] = $p1;
                                $p2 = $meta['metadata']['channelMetadataRenderer']['avatar']['decoratedAvatarViewModel']['avatarViewModel']['image']['sources'] ?? null;
                                if (is_array($p2)) $accAvatarCandidates[] = $p2;
                                $p3 = $meta['metadata']['channelMetadataRenderer']['avatar']['image']['sources'] ?? null;
                                if (is_array($p3)) $accAvatarCandidates[] = $p3;

                                foreach ($accAvatarCandidates as $candidates) {
                                    $t = best_thumb($candidates);
                                    if ($t !== '') { $accAvatar = $t; break; }
                                }
                            }
                        }
                    }
                    foreach ($videos as &$v) {
                        if ($v['author'] === '' && $accName !== '') $v['author'] = $accName;
                        if ($v['authorId'] === '') $v['authorId'] = $cid;
                        if ($v['authorAvatar'] === '' && $accAvatar !== '') $v['authorAvatar'] = $accAvatar;
                    }
                    unset($v);
                }
            }
            break;

        case 'likes':
            $feedTitle = 'Likes';
            $videos = _ga_videos_from_browse_auth('VLLL');
            break;

        case 'history':
            $feedTitle = 'History';
            $videos = _ga_videos_from_browse_auth('FEhistory');
            break;

        case 'watch_later':
            $feedTitle = 'Watch Later';
            $videos = _ga_videos_from_browse_auth('VLWL');
            break;

        case 'youtube':
        default:
            if (preg_match('/^(UC)?[A-Za-z0-9_-]{22}$/', $feedRaw) && !in_array($feedKey, ['youtube'], true)) {
                [$videos, $feedTitle] = _ga_channel_feed($feedRaw);
                $feedKey = 'user';
                break;
            }
            $videos = _ga_videos_from_search('popular videos' . ($oldera ? ' before:2012' : ''));
            if (empty($videos)) $videos = _ga_videos_from_search('popular videos');
            $feedTitle = ($feedKey === 'youtube') ? 'From YouTube' : ucfirst($feedKey);
    }

} elseif (isset($req['action_load_chart_feed'])) {
    $feedKey = strtolower(trim($req['chart_name'] ?? ($req['feed_name'] ?? 'entertainment')));
    $chartQueries = [
        'entertainment' => 'entertainment videos',
        'sports'        => 'sports highlights',
        'comedy'        => 'comedy videos',
        'film'          => 'film and animation',
        'gadgets'       => 'tech gadgets review',
        'music'         => 'popular music videos',
        'gaming'        => 'gaming videos',
        'news'          => 'news today',
    ];
    $feedTitle = ucfirst($feedKey);
    $q = $chartQueries[$feedKey] ?? ($feedKey . ' videos');
    $videos = _ga_videos_from_search($q . ($oldera ? ' before:2012' : ''));
    if (empty($videos)) $videos = _ga_videos_from_search($q);

} elseif (isset($req['action_load_user_feed']) || isset($req['action_load_browse_feed'])) {
    $uid = trim((string)($req['user_id'] ?? ($req['browse_channel_id'] ?? '')));
    $feedKey = 'user';
    [$videos, $feedTitle] = _ga_channel_feed($uid);
} else {
    $videos = _ga_videos_from_search('popular videos');
}

function _ga_render_feed(string $feedTitle, string $feedKey, array $videos): string {
    $pixel = '/yts/img/pixel-vfl3z5WfW.gif';
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

    $items = '';
    // Сначала собираем ID видео для пакетного запроса точных просмотров
    $feedVidIds = [];
    foreach ($videos as $fi) {
        if (is_array($fi) && ($vid = $fi['id'] ?? '') !== '') {
            $feedVidIds[$vid] = true;
            if (count($feedVidIds) >= 20) break; // лимит на пакет
        }
    }
    $exactViews = [];
    if ($feedVidIds) {
        $exactViews = yt_batch_exact_views(array_keys($feedVidIds), count($feedVidIds));
    }

    foreach ($videos as $fi) {
        $vid    = $e($fi['id']);
        $title  = $e($fi['title']);
        $author = $e($fi['author']);
        $chan   = $e($fi['authorId']);
        $thumb  = $e($fi['thumbnail']);
        // Extract avatar author image - show real avatar, skip default
$rawAvatar = (string)($fi['authorAvatar'] ?? '');
$avatar = $e(yt_direct_avatar($rawAvatar));
// Only force default if avatar is completely empty (no data at all)
// If we have some avatar data (even if it might not display well), preserve it
// so the real avatar can be seen instead of being replaced with default
if ($avatar === '' || $avatar === $e('')) {
    // Completely empty - no avatar data found
    $avatar = '';
} else {
    // We have avatar data - keep it as-is, don't force default
    // The HTML will show it, and if it's invalid, the browser will show nothing
}
// Remove the forced default assignment - let real avatars be shown accurately
        $dur    = $e($fi['duration']);
        // Точные просмотры из player API (если есть), иначе формат из cached data
        $eid = $fi['id'] ?? '';
        $rawViews = $fi['views'] ?? '';
        $exact = $exactViews[$eid] ?? 0;
        if ($exact > 0) {
            $viewsFmt = number_format($exact, 0, '.', ',') . ' views';
        } elseif (function_exists('format_view_count') && $rawViews !== '') {
            $viewsFmt = format_view_count($rawViews);
        } else {
            $viewsFmt = '';
        }
        $views  = $e($viewsFmt);
        $ago    = $e($fi['publishedAgo']);
        $desc   = $e($fi['description']);

        $viewsHtml = $viewsFmt !== ''
            ? '<span class="bull">•</span><span class="view-count">' . $views . '</span>'
            : '';
        $descHtml = ($fi['description'] ?? '') !== ''
            ? '<div class="description"><p>' . $desc . '</p></div>'
            : '';

        $items .= <<<HTML
      <li>
          <div class="feed-item-container first">
          <div class="feed-author-bubble-container">
<a href="/channel/{$chan}?feature=g-logo-xit" class="feed-author-bubble">  <span class="feed-item-author">
      <span class="video-thumb ux-thumb yt-thumb-square-28"><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner">
        <img referrerpolicy="no-referrer" src="{$avatar}" alt="{$author}" data-thumb="{$avatar}" width="28" onerror="this.onerror=null;this.src='/dynamic/pfp/default.png'"><span class="vertical-align"></span></span></span></span>
<!-- Avatar fallback: if onerror doesn't fire, the src attribute already contains the correct image -->
  </span>
</a>  </div>
    <div class="feed-item-main">
      <div class="feed-item-header">
        <span class="feed-item-actions-line">
          <span class="feed-item-owner"><a href="/channel/{$chan}?feature=g-logo-xit" class="yt-uix-sessionlink yt-user-name" dir="ltr">{$author}</a></span>
 uploaded a video
                <span class="feed-item-time">{$ago}</span>
        </span>
      </div>
            <div class="feed-item-content-wrapper clearfix context-data-item"
                data-context-item-actionverb="uploaded"
                data-context-item-title="{$title}"
                data-context-item-type="video"
                data-context-item-time="{$dur}"
                data-context-item-user="{$author}"
                data-context-item-id="{$vid}"
                data-context-item-views="{$views}">
    <div class="feed-item-thumb">
          <a class="ux-thumb-wrap contains-addto yt-uix-contextlink yt-uix-sessionlink" href="/watch?v={$vid}&feature=g-logo-xit">
      <span class="video-thumb ux-thumb yt-thumb-default-185"><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="{$thumb}" alt="Thumbnail" data-thumb="{$thumb}" width="185"><span class="vertical-align"></span></span></span></span>
    <span class="video-time">{$dur}</span>
  </a>
    </div>
    <div class="feed-item-content">
      <h4>
        <a class="feed-video-title title yt-uix-contextlink yt-uix-sessionlink secondary" href="/watch?v={$vid}&feature=g-logo-xit">{$title}</a>
      </h4>
        <div class="metadata">
      <a href="/channel/{$chan}?feature=g-logo-xit" class="yt-uix-sessionlink yt-user-name" dir="ltr">{$author}</a>
        {$viewsHtml}
      {$descHtml}
  </div>
    </div>
  </div>
    </div>
  </div>
  <div class="feed-item-dismissal-notices"></div>
      </li>
HTML;
    }

    $feedTitleE = $e($feedTitle);
    $feedKeyE = $e($feedKey);
    return <<<HTML
        <div class="feed-header no-metadata">
      <div class="feed-header-thumb">
          <img class="feed-header-icon {$feedKeyE}" src="{$pixel}" alt="">
      </div>
      <div class="feed-header-details context-source-container" data-context-source="{$feedTitleE}">
        <h2>    {$feedTitleE}
</h2>
      </div>
  </div>
      <div class="feed-container" data-filter-type="" data-view-type="">
    <div class="feed-page">
          <ul class="context-data-container">
{$items}
      </ul>
    </div>
  </div>
HTML;
}

if (!empty($videos)) {
    _ga_enrich_via_next($videos, 40);
}

if (!empty($videos)) {
    _ga_fill_authors($videos, 30);
}

if (!empty($videos)) {
    _ga_fill_authors($videos, 30);
    _ga_fill_avatars($videos, 30);
}

$GLOBALS['__ga_done'] = true;
$__ga_done = true;

while (ob_get_level() > 0) {
    ob_end_clean();
}

if (empty($videos)) {
    $msg = 'No videos found.';
    if (in_array($feedKey, ['subscriptions', 'all', 'social', 'social_all', 'likes', 'history', 'watch_later', 'uploads'], true)
        && !_ga_can_auth()) {
    }
    echo json_encode([
        'feed_html' => '<div class="feed-header no-metadata"><div class="feed-header-details"><h2>' .
            htmlspecialchars($feedTitle) . '</h2></div></div>' .
            '<div class="feed-container"><div class="feed-page"><p class="feed-message">' .
            htmlspecialchars($msg) . '</p></div></div>',
        'authed' => _ga_can_auth(),
        'feed'   => $feedKey,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'feed_html' => _ga_render_feed($feedTitle, $feedKey, $videos),
    'authed'    => _ga_can_auth(),
    'feed'      => $feedKey,
    'count'     => count($videos),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log('guide_ajax error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(200);
    $GLOBALS['__ga_done'] = true;

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    echo json_encode([
        'feed_html' => '<div class="feed-header no-metadata"><div class="feed-header-details"><h2>From YouTube</h2></div></div>'
            . '<div class="feed-container"><div class="feed-page"><p class="feed-message">'
            . 'We were unable to complete the request, please try again later.'
            . _ga_dbg($e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine())
            . '</p></div></div>',
        'error' => $e->getMessage(),
        'file'  => basename($e->getFile()),
        'line'  => $e->getLine(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}