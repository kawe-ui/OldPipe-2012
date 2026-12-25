<?php
/**
 * Lightweight player bootstrap for /embed/{id}.
 * Sets: $videoTitle, $ytPlayerConfig, $swfEmbedHtml, stream maps.
 * Deploy as: DOCUMENT_ROOT/api/embed.php
 */
declare(strict_types=1);

require_once $_SERVER['DOCUMENT_ROOT'] . '/models/servermain.php';
$flags = $_SERVER['DOCUMENT_ROOT'] . '/includes/flags.php';
if (is_file($flags)) {
    require_once $flags;
}
$helpers = $_SERVER['DOCUMENT_ROOT'] . '/models/innertube_helpers.php';
if (is_file($helpers)) {
    require_once $helpers;
}

if (!function_exists('flag')) {
    function flag(string $name, $default = false)
    {
        return $default;
    }
}
if (!function_exists('flag_player_vq')) {
    function flag_player_vq(): string
    {
        return 'auto';
    }
}

$video_id = isset($video_id) ? trim((string)$video_id) : '';
if ($video_id === '' && isset($_GET['v'])) {
    $video_id = trim((string)$_GET['v']);
}
if ($video_id === '' && isset($_GET['id'])) {
    $video_id = trim((string)$_GET['id']);
}
$video_id = trim((string)$video_id);

$videoTitle       = '';
$videoAuthor      = '';
$videoLength      = 0;
$videoTags        = '';
$videoisLive      = false;
$videoMetadataUrl = '';
$html5            = $_GET['html5'] ?? null;
$toggled          = false;

$ytPlayerConfig = null;
$swfEmbedHtml   = '';
$playerQualityMap = [];

if ($video_id === '' || !preg_match('/^[A-Za-z0-9_-]{11}$/', $video_id)) {
    return;
}

$CLIENT_TVHTML5 = [
    'clientName'    => 'TVHTML5',
    'clientVersion' => '7.20250312.15.00',
    'platform'      => 'TV',
];
$CLIENT_WEB = [
    'clientName'    => 'WEB',
    'clientVersion' => defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00',
];

if (!function_exists('innertube_post_client')) {
    function innertube_post_client(string $endpoint, array $payload, array $client): ?array
    {
        $clientName = (string)($client['clientName'] ?? 'WEB');
        $clientVer  = (string)($client['clientVersion'] ?? (defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00'));
        $nameMap = ['WEB' => '1', 'TVHTML5' => '7', 'ANDROID' => '3', 'IOS' => '5'];
        $clientId = $nameMap[$clientName] ?? '1';
        $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';
        if ($clientName === 'TVHTML5') {
            $ua = 'Mozilla/5.0 (ChromiumStylePlatform) Cobalt/Version';
        } elseif ($clientName === 'ANDROID') {
            $ua = 'com.google.android.youtube/' . $clientVer . ' (Linux; U; Android 11) gzip';
        }
        $headers = [
            'Origin: https://www.youtube.com',
            'Referer: https://www.youtube.com/',
            'X-YouTube-Client-Name: ' . $clientId,
            'X-YouTube-Client-Version: ' . $clientVer,
            'User-Agent: ' . $ua,
            'Accept-Language: en-US,en;q=0.9',
        ];
        if (function_exists('innertube_post_as')) {
            $r = @innertube_post_as($endpoint, $payload, $client, $headers);
            if (is_array($r)) {
                return $r;
            }
        }
        if (function_exists('innertube_post')) {
            return @innertube_post($endpoint, $payload);
        }
        return null;
    }
}

$playerRaw = null;
if (function_exists('itube_fetch_player')) {
    $__pr = @itube_fetch_player($video_id, true);
    if (!empty($__pr['success']) && is_array($__pr['data'] ?? null)) {
        $playerRaw = $__pr['data'];
    }
}
if ($playerRaw === null) {
    $playerRaw = innertube_post_client('player', [
        'videoId' => $video_id, 'racyCheckOk' => true, 'contentCheckOk' => true,
    ], $CLIENT_TVHTML5);
}
if ($playerRaw === null) {
    $playerRaw = innertube_post_client('player', [
        'videoId' => $video_id, 'racyCheckOk' => true, 'contentCheckOk' => true,
    ], $CLIENT_WEB);
}

$streamFormats = [];
if (is_array($playerRaw)) {
    $vd = is_array($playerRaw['videoDetails'] ?? null) ? $playerRaw['videoDetails'] : [];
    $videoTitle  = trim((string)($vd['title'] ?? ''));
    $videoAuthor = trim((string)($vd['author'] ?? ''));
    $videoLength = (int)($vd['lengthSeconds'] ?? 0);
    $videoisLive = !empty($vd['isLiveContent']);
    if (!empty($vd['keywords']) && is_array($vd['keywords'])) {
        $videoTags = implode(',', array_map('strval', $vd['keywords']));
    }

    $sd = is_array($playerRaw['streamingData'] ?? null) ? $playerRaw['streamingData'] : [];
    foreach (array_merge($sd['formats'] ?? [], $sd['adaptiveFormats'] ?? []) as $fmt) {
        if (!is_array($fmt) || empty($fmt['url'])) {
            continue;
        }
        $itag = (int)($fmt['itag'] ?? 0);
        $mime = (string)($fmt['mimeType'] ?? '');
        $height = (int)($fmt['height'] ?? 0);
        if ($height <= 0 && preg_match('/height=(\d+)/', $mime, $hm)) {
            $height = (int)$hm[1];
        }
        $isVideo = stripos($mime, 'video') !== false || isset($fmt['height']);
        if (!$isVideo && $itag === 0) {
            continue;
        }
        $type = (!empty($fmt['audioQuality']) && empty($fmt['height']) && stripos($mime, 'video') === false)
            ? 'audio'
            : ((stripos($mime, 'video') !== false && empty($fmt['audioQuality']) && empty($fmt['audioSampleRate']))
                ? 'adaptive'
                : 'simple');
        if ($type === 'audio') {
            continue;
        }
        $quality = $height > 0 ? ($height . 'p') : '';
        if ($quality === '' && function_exists('getQualityFromItag')) {
            $quality = (string)(getQualityFromItag($itag) ?? '');
        }
        if ($quality === '' && $itag > 0) {
            $itagMap = [18 => '360p', 22 => '720p', 37 => '1080p', 34 => '360p', 35 => '480p', 43 => '360p', 44 => '480p', 45 => '720p', 46 => '1080p'];
            $quality = $itagMap[$itag] ?? '';
        }
        if ($quality === '') {
            continue;
        }
        $streamFormats[] = [
            'quality'  => $quality,
            'mimeType' => $mime !== '' ? $mime : 'video/mp4',
            'url'      => (string)$fmt['url'],
            'type'     => $type,
            'itag'     => $itag,
            'height'   => $height > 0 ? $height : (int)str_replace('p', '', $quality),
        ];
    }
}

if ($videoTitle === '') {
    $videoTitle = 'YouTube Video';
}

$localStreams = null;
if (function_exists('innertube_peek_streams')) {
    $localStreams = innertube_peek_streams($video_id);
    if (function_exists('innertube_streams_fresh') && !innertube_streams_fresh($video_id)
        && function_exists('fastcgi_finish_request')) {
        register_shutdown_function(static function () use ($video_id): void {
            if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
                @session_write_close();
            }
            @fastcgi_finish_request();
            ignore_user_abort(true);
            @set_time_limit(60);
            try {
                if (function_exists('innertube_get_streams')) {
                    innertube_get_streams($video_id);
                }
            } catch (Throwable $e) {
            }
        });
    }
} elseif (function_exists('innertube_get_streams')) {
    $localStreams = innertube_get_streams($video_id);
}

$playerQualityMap = function_exists('yt_quality_map') ? yt_quality_map($localStreams) : [];

// Old 2012 embed/HTML5 player needs muxed (audio+video) progressive streams only.
// Filter out DASH/video-only itags (e.g. 136/137/135...) which break old players.
$progressiveItags = [18 => [640,360,'medium'], 22 => [1280,720,'hd720'], 37 => [1920,1080,'hd1080'], 59 => [854,480,'large'], 43 => [640,360,'medium'], 44 => [854,480,'large'], 45 => [1280,720,'hd720'], 46 => [1920,1080,'hd1080'], 34 => [640,360,'medium'], 35 => [854,480,'large']];

$filteredMap = [];
if (is_array($playerQualityMap)) {
    foreach ($playerQualityMap as $itag => $q) {
        $it = (int)($q['itag'] ?? $itag);
        if (isset($progressiveItags[$it]) && (!array_key_exists('native', $q) || !empty($q['native']))) {
            $filteredMap[$it] = $q;
            $filteredMap[$it]['itag'] = $it;
        }
    }
}

// If yt_quality_map gave no progressive formats, try to pick progressive itags from raw streams.
if (empty($filteredMap) && is_array($localStreams) && !empty($localStreams['formats']) && is_array($localStreams['formats'])) {
    foreach ($localStreams['formats'] as $f) {
        if (!is_array($f)) continue;
        $itag = (int)($f['itag'] ?? 0);
        if ($itag <= 0 || !isset($progressiveItags[$itag])) continue;
        $h = (int)($f['height'] ?? $progressiveItags[$itag][1]);
        $filteredMap[$itag] = [
            'itag'    => $itag,
            'native'  => true,
            'height'  => $h > 0 ? $h : $progressiveItags[$itag][1],
            'width'   => (int)($f['width'] ?? $progressiveItags[$itag][0]),
            'mime'    => (string)($f['mime'] ?? ($f['mimeType'] ?? 'video/mp4; codecs="avc1.42001E, mp4a.40.2"')),
            'quality' => (string)($f['quality'] ?? ($h > 0 ? ($h . 'p') : '360p')),
            'url'     => (string)($f['url'] ?? ''),
        ];
    }
}

// Fallback to local progressive proxy endpoint (get_video.php resolves a usable stream).
if (empty($filteredMap)) {
    $filteredMap[18] = [
        'itag'    => 18,
        'native'  => true,
        'height'  => 360,
        'width'   => 640,
        'mime'    => 'video/mp4; codecs="avc1.42001E, mp4a.40.2"',
        'quality' => '360p',
        'url'     => '',
    ];
}
$playerQualityMap = $filteredMap;

if (!empty($playerQualityMap)) {
    uasort($playerQualityMap, static function (array $x, array $y): int {
        $nx = !empty($x['native']) ? 1 : 0;
        $ny = !empty($y['native']) ? 1 : 0;
        if ($nx !== $ny) {
            return $ny <=> $nx;
        }
        $px = (int)($x['height'] ?? 0) <= 720 ? 1 : 0;
        $py = (int)($y['height'] ?? 0) <= 720 ? 1 : 0;
        if ($px !== $py) {
            return $py <=> $px;
        }
        return (int)($y['height'] ?? 0) <=> (int)($x['height'] ?? 0);
    });
}

$ytQualityName = static function (int $h): string {
    if ($h >= 2160) return 'hd2160';
    if ($h >= 1440) return 'hd1440';
    if ($h >= 1080) return 'hd1080';
    if ($h >= 720)  return 'hd720';
    if ($h >= 480)  return 'large';
    if ($h >= 360)  return 'medium';
    if ($h >= 240)  return 'small';
    return 'tiny';
};

$HTTP_Host_Full = $HTTP_Host_Full ?? (
    (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
);
$fwd = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
if (str_starts_with($fwd, 'https')) {
    $HTTP_Host_Full = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}
$HTTP_Host = $HTTP_Host ?? ($_SERVER['HTTP_HOST'] ?? 'localhost');

$playerFmtListParts   = [];
$playerStreamMapParts = [];
$seenQualityNames     = [];

foreach ($playerQualityMap as $itag => $q) {
    $w  = $q['width'] ?: 640;
    $h  = $q['height'] ?: 360;
    $qn = $ytQualityName((int)$h);
    if (isset($seenQualityNames[$qn])) {
        continue;
    }
    $seenQualityNames[$qn] = true;
    $playerFmtListParts[] = "{$itag}/{$w}x{$h}/9/0/115";

    $mime = (string)($q['mime'] ?? 'video/mp4');
    if (stripos($mime, 'codecs') === false) {
        $mime = 'video/mp4; codecs="avc1.64001F, mp4a.40.2"';
    }

    $localUrl = $HTTP_Host_Full . '/get_video.php?video_id=' . urlencode($video_id)
        . '&itag=' . $itag . '&h=' . (int)$h;
    // If we don't know this itag exists, still provide a no-itag fallback param via quality.
    if (empty($q['url']) && (int)$itag === 18) {
        $localUrl = $HTTP_Host_Full . '/get_video.php?video_id=' . urlencode($video_id) . '&h=' . (int)$h;
    }
    $playerStreamMapParts[] = 'itag=' . $itag
        . '&url=' . urlencode($localUrl)
        . '&type=' . urlencode($mime)
        . '&quality=' . $qn
        . '&fallback_host=' . urlencode($HTTP_Host);
}

$playerFmtList   = implode(',', $playerFmtListParts);
$playerStreamMap = implode(',', $playerStreamMapParts);

$videoMetadataUrl = '/get_video_metadata?video_id=' . rawurlencode($video_id);

$playerFlashVars = [
    'status'                     => 'ok',
    'video_id'                   => $video_id,
    'vid'                        => $video_id,
    'title'                      => $videoTitle,
    'length_seconds'             => $videoLength,
    'keywords'                   => $videoTags,
    'fmt_list'                   => $playerFmtList,
    'url_encoded_fmt_stream_map' => $playerStreamMap,
    'fmt_url_map'                => '',
    'fmt_stream_map'             => $playerStreamMap,
    'rvs'                        => '',
    'ttsurl'                     => '/timedtext',
    'allow_embed'                => 1,
    'allow_ratings'              => 1,
    'live_playback'              => $videoisLive ? 1 : 0,
    'vq'                         => function_exists('flag_player_vq') ? flag_player_vq() : 'auto',
    'autohide'                   => '2',
    'autoplay'                   => (function_exists('flag') && flag('autoplay')) ? '1' : '0',
    'cr'                         => 'US',
    'hl'                         => 'en_US',
    'csi_page_type'              => 'embed',
    'enablejsapi'                => 1,
    'enablecsi'                  => '0',
    'no_get_video_log'           => '1',
    'iv_load_policy'             => 3,
    'metadata_url'               => $videoMetadataUrl,
    'showpopout'                 => 1,
    'pltype'                     => 'contentugc',
    'timestamp'                  => time(),
    'referrer'                   => $HTTP_Host_Full . '/embed/' . $video_id,
    'sdetail'                    => 'p:/embed/' . $video_id,
    'sourceid'                   => 'y',
    'watermark'                  => '',
    't'                          => 'vjVQa1PpcFPTXpgY6mYDGHvfyt_a_bp1XtYr2eqEPNU=',
    'eurl'                       => $HTTP_Host_Full . '/embed/' . $video_id,
];

$playerSwfUrl      = '/yts/swfbin/2012lplayer_localhost_patched.swf';
$playerFlashVarsQS = http_build_query($playerFlashVars, '', '&');

$useFlashPlayer = !($html5 !== null && $html5 !== '' && $html5 !== '0');
if (isset($_GET['flash']) && $_GET['flash'] !== '0') {
    $useFlashPlayer = true;
}
if (!isset($_GET['flash']) && !isset($_GET['html5'])) {
    // Default: enable both (HTML5 + SWF) like the old embed player.
    $useFlashPlayer = false;
}

$ytPlayerConfig = [
    'assets' => [
        'css_actions' => '/yts/cssbin/www-player-actions-vflB-Vjb3.css',
        'html'        => '/html5_player_template',
        'css'         => '/yts/cssbin/www-player-vflF70GRK.css',
        'js'          => '/yts/jsbin/html5player-vflfWlguy.js',
    ],
    'url'         => $playerSwfUrl,
    'min_version' => '8.0.0',
    'args'        => $playerFlashVars,
    'params'      => [
        'allowscriptaccess' => 'always',
        'allowfullscreen'   => 'true',
        'bgcolor'           => '#000000',
        'wmode'             => 'opaque',
    ],
    'attrs'   => ['id' => 'movie_player', 'width' => '100%', 'height' => '100%'],
    // Enable both modes for the original 2012 embed player.
    'html5'   => true,
    'disable' => [],
];

$swfEmbedHtml = '<embed type="application/x-shockwave-flash" src="' . htmlspecialchars($playerSwfUrl, ENT_QUOTES, 'UTF-8') . '"'
    . ' id="movie_player" width="100%" height="100%"'
    . ' flashvars="' . htmlspecialchars($playerFlashVarsQS, ENT_QUOTES, 'UTF-8') . '"'
    . ' allowscriptaccess="always" allowfullscreen="true" bgcolor="#000000" wmode="opaque">'
    . '<noembed><div style="color:#fff;padding:16px;font:14px Arial">You need Adobe Flash Player or an HTML5 browser to watch this video.</div></noembed>';
