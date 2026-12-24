<?php


function oldpipe_origin(): string
{
    $proto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    $https = str_starts_with($proto, 'https')
        || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((string)($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on');

    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '' || !preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
        $host = 'localhost';
    }
    return ($https ? 'https' : 'http') . '://' . $host;
}

function oldpipe_pick_share_stream($qualityMap): ?array
{
    if (!is_array($qualityMap)) {
        return null;
    }
    $prefer = [18, 22, 37, 59, 78, 34, 35];
    foreach ($prefer as $want) {
        if (empty($qualityMap[$want]) || !is_array($qualityMap[$want])) {
            continue;
        }
        $q = $qualityMap[$want];
        if (array_key_exists('native', $q) && empty($q['native'])) {
            continue;
        }
        return [
            'itag'   => (int)$want,
            'width'  => (int)($q['width'] ?? 0) ?: 640,
            'height' => (int)($q['height'] ?? 0) ?: 360,
        ];
    }
    foreach ($qualityMap as $itag => $q) {
        if (!is_array($q)) {
            continue;
        }
        if (array_key_exists('native', $q) && empty($q['native'])) {
            continue;
        }
        if (stripos((string)($q['mime'] ?? 'video/mp4'), 'mp4') === false) {
            continue;
        }
        return [
            'itag'   => (int)$itag,
            'width'  => (int)($q['width'] ?? 0) ?: 640,
            'height' => (int)($q['height'] ?? 0) ?: 360,
        ];
    }
    return null;
}

function oldpipe_share_meta(array $o): string
{
    $e = static fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $id     = (string)($o['video_id'] ?? '');
    $site   = (string)($o['site_name'] ?? 'YouTube');
    $title  = (string)($o['title'] ?? '');
    $author = (string)($o['author'] ?? '');
    $origin = oldpipe_origin();

    $desc = trim((string)preg_replace('/\s+/u', ' ', (string)($o['description'] ?? '')));
    if ($desc === '' && $author !== '') {
        $desc = $author;
    }
    if (preg_match('/^.{0,300}/us', $desc, $cut) && $cut[0] !== $desc) {
        $desc = $cut[0] . '…';
    }
    $thumbIn = trim((string)($o['thumbnail'] ?? ''));
    if ($thumbIn !== '' && preg_match('#^https?://#i', $thumbIn)) {
        $thumb = preg_replace('#^http://#i', 'https://', $thumbIn);
    } else {
        $thumb = 'https://i.ytimg.com/vi/' . rawurlencode($id) . '/hqdefault.jpg';
    }

    $watchUrl = $origin . '/watch?v=' . rawurlencode($id);
    $embedUrl = $origin . '/embed/' . rawurlencode($id);
    $swfVideo = $origin . '/v/' . rawurlencode($id) . '?version=3&autohide=1';
    $oembedUrl = $origin . '/oembed?url=' . rawurlencode($watchUrl);

    $stream = oldpipe_pick_share_stream($o['quality_map'] ?? null);
    $vw = 480;
    $vh = 360;
    if ($stream !== null) {
        $vw = (int)$stream['width'] ?: 480;
        $vh = (int)$stream['height'] ?: 360;
    }

    $mp4 = '';
    if ($stream !== null) {
        $mp4 = $origin . '/get_video.php?video_id=' . rawurlencode($id)
             . '&itag=' . (int)$stream['itag']
             . '&h=' . $vh;
    }

    $lines = [];

    $lines[] = '<link rel="alternate" type="application/json+oembed" href="' . $e($oembedUrl . '&format=json') . '" title="' . $e($title) . '">';
    $lines[] = '<link rel="alternate" type="text/xml+oembed" href="' . $e($oembedUrl . '&format=xml') . '" title="' . $e($title) . '">';


    $lines[] = '<meta property="og:url" content="' . $e($watchUrl) . '">';
    $lines[] = '<meta property="og:title" content="' . $e($title) . '">';
    $lines[] = '<meta property="og:description" content="' . $e($desc) . '">';
    $lines[] = '<meta property="og:type" content="video">';
    $lines[] = '<meta property="og:image" content="' . $e($thumb) . '">';
    $lines[] = '<meta property="og:video" content="' . $e($swfVideo) . '">';
    $lines[] = '<meta property="og:video:type" content="application/x-shockwave-flash">';
    $lines[] = '<meta property="og:video:width" content="398">';
    $lines[] = '<meta property="og:video:height" content="224">';
    $lines[] = '<meta property="og:site_name" content="' . $e($site) . '">';

    $lines[] = '<meta property="og:image:width" content="480">';
    $lines[] = '<meta property="og:image:height" content="360">';

    if ($mp4 !== '' && str_starts_with($origin, 'https://')) {
        $lines[] = '<meta property="og:video" content="' . $e($mp4) . '">';
        $lines[] = '<meta property="og:video:secure_url" content="' . $e($mp4) . '">';
        $lines[] = '<meta property="og:video:type" content="video/mp4">';
        $lines[] = '<meta property="og:video:width" content="' . $vw . '">';
        $lines[] = '<meta property="og:video:height" content="' . $vh . '">';
        $lines[] = '<meta name="twitter:player:stream" content="' . $e($mp4) . '">';
        $lines[] = '<meta name="twitter:player:stream:content_type" content="video/mp4">';
    }

    $lines[] = '<meta name="twitter:card" content="player">';
    $lines[] = '<meta name="twitter:title" content="' . $e($title) . '">';
    $lines[] = '<meta name="twitter:description" content="' . $e($desc) . '">';
    $lines[] = '<meta name="twitter:image" content="' . $e($thumb) . '">';
    $lines[] = '<meta name="twitter:player" content="' . $e($embedUrl) . '">';
    $lines[] = '<meta name="twitter:player:width" content="' . $vw . '">';
    $lines[] = '<meta name="twitter:player:height" content="' . $vh . '">';
    $lines[] = '<meta name="theme-color" content="#cc181e">';

    if ($author !== '') {
        $lines[] = '<meta name="author" content="' . $e($author) . '">';
    }

    return '    ' . implode("\n    ", $lines) . "\n";
}