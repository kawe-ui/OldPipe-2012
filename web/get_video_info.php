<?php
declare(strict_types=1);

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/x-www-form-urlencoded; charset=utf-8');
header('Cache-Control: private, max-age=300');

$root = $_SERVER['DOCUMENT_ROOT'] ?? __DIR__;
$sm = $root . '/api/servermain.php';
if (is_file($sm)) {
    require_once $sm;
}

$videoId = (string)($_GET['video_id'] ?? $_GET['v'] ?? '');
if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
    echo 'status=fail&errorcode=2&reason=' . rawurlencode('Invalid video_id');
    exit;
}

$meta = function_exists('yt_video_metadata') ? yt_video_metadata($videoId) : null;
$streams = function_exists('ytdlp_get_streams') ? ytdlp_get_streams($videoId) : null;

$title = is_array($meta) ? (string)($meta['title'] ?? '') : (is_array($streams) ? (string)($streams['title'] ?? '') : '');
$author = is_array($meta) ? (string)($meta['author'] ?? '') : (is_array($streams) ? (string)($streams['author'] ?? '') : '');
$length = is_array($meta) ? (int)($meta['lengthSeconds'] ?? 0) : (is_array($streams) ? (int)($streams['lengthSeconds'] ?? 0) : 0);
$keywords = is_array($meta) && is_array($meta['keywords'] ?? null) ? implode(',', $meta['keywords']) : '';

$host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$base = $scheme . '://' . $host;

$fmtList = [];
$fmtMap = [];
$adaptive = [];

if (is_array($streams)) {
    $all = [];
    foreach (($streams['formats'] ?? []) as $f) {
        if (is_array($f)) {
            $all[] = $f;
        }
    }
    foreach ($all as $f) {
        $itag = (int)($f['itag'] ?? 0);
        if ($itag <= 0) {
            continue;
        }
        $localUrl = $base . '/get_video.php?video_id=' . rawurlencode($videoId) . '&itag=' . $itag;
        $type = (string)($f['mime'] ?? 'video/mp4');
        $quality = (string)($f['quality'] ?? '');
        $entry = http_build_query([
            'itag' => $itag,
            'url' => $localUrl,
            'type' => $type,
            'quality' => $quality,
            'fallback_host' => $host,
        ], '', '&', PHP_QUERY_RFC3986);
        $fmtMap[] = $entry;
        $fmtList[] = $itag . '/' . $type;
    }
    foreach (($streams['videoOnly'] ?? []) as $f) {
        if (!is_array($f)) {
            continue;
        }
        $itag = (int)($f['itag'] ?? 0);
        if ($itag <= 0) {
            continue;
        }
        $localUrl = $base . '/get_video.php?video_id=' . rawurlencode($videoId) . '&itag=' . $itag;
        $adaptive[] = http_build_query([
            'itag' => $itag,
            'url' => $localUrl,
            'type' => (string)($f['mime'] ?? 'video/mp4'),
            'quality_label' => (string)($f['quality'] ?? ''),
        ], '', '&', PHP_QUERY_RFC3986);
    }
    $audio = $streams['audioOnly'] ?? null;
    if (is_array($audio) && !empty($audio['itag'])) {
        $itag = (int)$audio['itag'];
        $localUrl = $base . '/get_video.php?video_id=' . rawurlencode($videoId) . '&itag=' . $itag;
        $adaptive[] = http_build_query([
            'itag' => $itag,
            'url' => $localUrl,
            'type' => (string)($audio['mime'] ?? 'audio/mp4'),
        ], '', '&', PHP_QUERY_RFC3986);
    }
}

if ($fmtMap === []) {
    $localUrl = $base . '/get_video.php?video_id=' . rawurlencode($videoId);
    $fmtMap[] = http_build_query([
        'itag' => 18,
        'url' => $localUrl,
        'type' => 'video/mp4; codecs="avc1.42001E, mp4a.40.2"',
        'quality' => 'medium',
    ], '', '&', PHP_QUERY_RFC3986);
    $fmtList[] = '18/video/mp4';
}

$thumb = 'https://i.ytimg.com/vi/' . rawurlencode($videoId) . '/hqdefault.jpg';
$params = [
    'status' => 'ok',
    'video_id' => $videoId,
    'title' => $title !== '' ? $title : $videoId,
    'author' => $author,
    'length_seconds' => (string)max(0, $length),
    'keywords' => $keywords,
    'thumbnail_url' => $thumb,
    'view_count' => is_array($meta) ? (string)($meta['viewCount'] ?? '0') : '0',
    'url_encoded_fmt_stream_map' => implode(',', $fmtMap),
    'fmt_list' => implode(',', $fmtList),
    'adaptive_fmts' => implode(',', $adaptive),
    'allow_embed' => '1',
    'allow_ratings' => '1',
];

echo http_build_query($params, '', '&', PHP_QUERY_RFC3986);
