<?php
/**
 * oEmbed endpoint for OldPipe / YouTube-compatible embeds.
 *
 * GET /oembed?url=<watch-or-embed-url>[&format=json|xml][&maxwidth=N][&maxheight=N]
 *
 * Discovery is already advertised from share_meta.php on /watch pages.
 */
declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require_once $_SERVER['DOCUMENT_ROOT'] . '/models/servermain.php';
$helpers = $_SERVER['DOCUMENT_ROOT'] . '/models/innertube_helpers.php';
if (is_file($helpers)) {
    require_once $helpers;
}

/**
 * Build absolute site origin (respects reverse proxy).
 */
function oembed_origin(): string
{
    $proto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    $https = str_starts_with($proto, 'https')
        || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '' || !preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
        $host = 'localhost';
    }
    return ($https ? 'https' : 'http') . '://' . $host;
}

/**
 * Extract 11-char video id from common YouTube / local URL shapes.
 */
function oembed_extract_id(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return null;
    }

    if (preg_match('/^[A-Za-z0-9_-]{11}$/', $url)) {
        return $url;
    }

    if (preg_match('~(?:youtu\.be/|/embed/|/v/|/shorts/)([A-Za-z0-9_-]{11})~i', $url, $m)) {
        return $m[1];
    }

    if (preg_match('/[?&]v=([A-Za-z0-9_-]{11})/', $url, $m)) {
        return $m[1];
    }

    if (preg_match('~/watch/([A-Za-z0-9_-]{11})(?:[/?#]|$)~', $url, $m)) {
        return $m[1];
    }

    return null;
}

/**
 * Fetch lightweight title + author via Innertube player (cached briefly).
 *
 * @return array{title:string,author:string,author_url:string,length:int}
 */
function oembed_video_meta(string $videoId): array
{
    $out = [
        'title'      => '',
        'author'     => '',
        'author_url' => '',
        'length'     => 0,
    ];

    $cacheDir = defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir();
    $cacheFile = rtrim($cacheDir, '/') . '/oembed_meta_' . $videoId . '.json';
    if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < 3600) {
        $c = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($c) && !empty($c['title'])) {
            return array_merge($out, $c);
        }
    }

    $raw = null;
    if (function_exists('itube_fetch_player')) {
        $pr = @itube_fetch_player($videoId, true);
        if (!empty($pr['success']) && is_array($pr['data'] ?? null)) {
            $raw = $pr['data'];
        }
    }
    if ($raw === null && function_exists('innertube_post')) {
        $raw = @innertube_post('player', [
            'videoId'        => $videoId,
            'racyCheckOk'    => true,
            'contentCheckOk' => true,
        ]);
    }
    if ($raw === null && function_exists('innertube_post_as')) {
        $raw = @innertube_post_as(
            'player',
            ['videoId' => $videoId, 'racyCheckOk' => true, 'contentCheckOk' => true],
            [
                'clientName'    => 'WEB',
                'clientVersion' => defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00',
            ],
            [
                'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
                'X-YouTube-Client-Name: 1',
                'X-YouTube-Client-Version: ' . (defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00'),
            ]
        );
    }

    if (is_array($raw)) {
        $vd = is_array($raw['videoDetails'] ?? null) ? $raw['videoDetails'] : [];
        $out['title']  = trim((string)($vd['title'] ?? ''));
        $out['author'] = trim((string)($vd['author'] ?? ''));
        $cid = (string)($vd['channelId'] ?? '');
        if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $cid)) {
            $out['author_url'] = oembed_origin() . '/channel/' . $cid;
        } elseif ($out['author'] !== '') {
            $out['author_url'] = oembed_origin() . '/user/' . rawurlencode($out['author']);
        }
        $out['length'] = (int)($vd['lengthSeconds'] ?? 0);
    }

    if ($out['title'] === '') {
        $out['title'] = 'YouTube Video';
    }

    @file_put_contents($cacheFile, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return $out;
}

/**
 * Fit 16:9 inside maxwidth/maxheight bounds.
 *
 * @return array{0:int,1:int} [width, height]
 */
function oembed_fit_size(int $maxW, int $maxH): array
{
    $maxW = max(200, min(1280, $maxW > 0 ? $maxW : 480));
    $maxH = max(113, min(720, $maxH > 0 ? $maxH : 270));

    $w = $maxW;
    $h = (int)round($w * 9 / 16);
    if ($h > $maxH) {
        $h = $maxH;
        $w = (int)round($h * 16 / 9);
    }
    return [max(200, $w), max(113, $h)];
}

$urlParam = trim((string)($_GET['url'] ?? ''));
$format   = strtolower(trim((string)($_GET['format'] ?? 'json')));
if ($format !== 'xml' && $format !== 'json') {
    $format = 'json';
}

$maxwidth  = isset($_GET['maxwidth'])  ? (int)$_GET['maxwidth']  : 0;
$maxheight = isset($_GET['maxheight']) ? (int)$_GET['maxheight'] : 0;

$videoId = oembed_extract_id($urlParam);
if ($videoId === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    exit;
}

$origin = oembed_origin();
$meta   = oembed_video_meta($videoId);
[$width, $height] = oembed_fit_size($maxwidth, $maxheight);

$embedSrc = $origin . '/embed/' . rawurlencode($videoId) . '?feature=oembed';
$html = sprintf(
    '<iframe width="%d" height="%d" src="%s" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen title="%s"></iframe>',
    $width,
    $height,
    htmlspecialchars($embedSrc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
    htmlspecialchars($meta['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
);

$thumb = 'https://i.ytimg.com/vi/' . $videoId . '/hqdefault.jpg';

$response = [
    'version'          => '1.0',
    'type'             => 'video',
    'provider_name'    => 'YouTube',
    'provider_url'     => $origin . '/',
    'title'            => $meta['title'],
    'author_name'      => $meta['author'],
    'author_url'       => $meta['author_url'] !== '' ? $meta['author_url'] : $origin . '/',
    'width'            => $width,
    'height'           => $height,
    'html'             => $html,
    'thumbnail_url'    => $thumb,
    'thumbnail_width'  => 480,
    'thumbnail_height' => 360,
];

if ($meta['length'] > 0) {
    $response['duration'] = $meta['length'];
}

header('Access-Control-Allow-Origin: *');
header('Cache-Control: public, max-age=600');

if ($format === 'xml') {
    header('Content-Type: text/xml; charset=utf-8');
    $esc = static function ($s): string {
        return htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    };
    echo '<?xml version="1.0" encoding="utf-8"?>' . "\n";
    echo "<oembed>\n";
    foreach ($response as $k => $v) {
        if ($k === 'html') {
            echo '  <html><![CDATA[' . $v . "]]></html>\n";
        } else {
            echo '  <' . $k . '>' . $esc($v) . '</' . $k . ">\n";
        }
    }
    echo "</oembed>\n";
    exit;
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
