<?php
declare(strict_types=1);
/**
 * /embed/{id} and /embed?v=ID - full-frame player for oEmbed / iframes.
 */

$video_id = trim((string)($_GET['id'] ?? $_GET['v'] ?? ''));

if ($video_id === '' && !empty($_SERVER['PATH_INFO'])) {
    if (preg_match('~/([A-Za-z0-9_-]{11})/?$~', (string)$_SERVER['PATH_INFO'], $m)) {
        $video_id = $m[1];
    }
}
if ($video_id === '' && !empty($_SERVER['REQUEST_URI'])) {
    if (preg_match('~/embed/([A-Za-z0-9_-]{11})(?:[/?#]|$)~', (string)$_SERVER['REQUEST_URI'], $m)) {
        $video_id = $m[1];
    }
}

if ($video_id === '' || !preg_match('/^[A-Za-z0-9_-]{11}$/', $video_id)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Video not found';
    exit;
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/models/embed.php';

if (empty($videoTitle) || empty($ytPlayerConfig)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Video unavailable';
    exit;
}

$jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$pageTitle = htmlspecialchars((string)$videoTitle, ENT_QUOTES, 'UTF-8');
$fallbackHtml = !empty($swfEmbedHtml)
    ? $swfEmbedHtml
    : '<div style="color:#fff;padding:20px;font:14px Arial">Player failed to load.</div>';

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$fwd = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
if (strpos($fwd, 'https') === 0) $scheme = 'https';
$host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$baseUrl = $scheme . '://' . $host;

header_remove('X-Frame-Options');
header('Content-Security-Policy: base-uri \'self\'; object-src \'self\'; frame-ancestors *; form-action \'self\'');
header('Access-Control-Allow-Origin: *');
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo $pageTitle ?> - YouTube</title>
  <link rel="stylesheet" href="/yts/cssbin/www-embed-vflqnQAF6.css">
  <link rel="canonical" href="/watch?v=<?php echo htmlspecialchars($video_id, ENT_QUOTES, 'UTF-8') ?>">
  <style>
    html, body { margin: 0; padding: 0; width: 100%; height: 100%; background: #000; overflow: hidden; }
    #player, #player.full-frame { position: absolute; inset: 0; width: 100%; height: 100%; }
    #movie_player, #player video, #player object, #player embed {
      position: absolute !important; inset: 0 !important; width: 100% !important; height: 100% !important;
    }
  </style>
</head>
<body id="" class="date-20120508 en_US ltr ytg-old-clearfix" dir="ltr">

<div id="watch-longform-ad" class="hid">
  <div id="watch-longform-text">Advertisement</div>
  <div id="watch-longform-ad-placeholder"><img src="/yts/img/pixel-vfl3z5WfW.gif" height="60" width="300" alt=""></div>
</div>

<div id="player" class="full-frame"></div>

<script src="/yts/jsbin/www-embed_core_module-vflPraSPj.js?v=4"></script>
<script>
yt.setConfig({
  'EMBED_BINARY_URL': <?php echo json_encode($baseUrl . '/yts/jsbin/www-embed_core_module-vflPraSPj.js', $jsonFlags) ?>,
  'ORIGIN': '*',
  'IS_OPERA_MINI': false
});
yt.setConfig({
  'PLAYER_CONFIG': <?php echo json_encode($ytPlayerConfig, $jsonFlags) ?>,
  'EMBED_HTML_TEMPLATE': "\u003ciframe width=\"__width__\" height=\"__height__\" src=\"__url__\" frameborder=\"0\" allowfullscreen\u003e\u003c\/iframe\u003e",
  'EMBED_HTML_URL': <?php echo json_encode($baseUrl . '/embed/__videoid__', $jsonFlags) ?>
});
yt.setMsg('HTML5_DEFAULT_FALLBACK', "This video is currently unavailable.");
yt.setMsg('FLASH_UPGRADE', "\u003cdiv class=\"yt-alert yt-alert-default yt-alert-error yt-alert-player\"\u003e\u003cdiv class=\"yt-alert-icon\"\u003e\u003cimg src=\"/yts/img/pixel-vfl3z5WfW.gif\" class=\"icon master-sprite\" alt=\"Alert icon\"\u003e\u003c\/div\u003e\u003cdiv class=\"yt-alert-content\"\u003e\u003cdiv class=\"yt-alert-message\"\u003eYou need to upgrade your Adobe Flash Player to watch this video.\u003c\/div\u003e\u003c\/div\u003e\u003c\/div\u003e");
yt.setMsg('PLAYER_FALLBACK', "\u003cdiv class=\"yt-alert yt-alert-default yt-alert-error yt-alert-player\"\u003e\u003cdiv class=\"yt-alert-message\"\u003eThe Adobe Flash Player or an HTML5 supported browser is required for video playback.\u003c\/div\u003e\u003c\/div\u003e");
yt.setMsg('HTML5_NO_AVAILABLE_FORMATS_FALLBACK', "Your browser does not currently recognize any of the video formats available.");
yt.setMsg('HTML5_SPEED_NORMAL', "Normal");
yt.setMsg('HTML5_QUALITY_SETTING', "quality");
yt.setMsg('HTML5_SPEED_SETTING', "speed");
yt.setMsg('HTML5_VOLUME_SETTING', "volume");
yt.setMsg('HTML5_VOLUME_MUTED', "muted");
yt.setMsg('HTML5_VOLUME_MUTE', "mute");
yt.setMsg('HTML5_VOLUME_UNMUTE', "unmute");
yt.setMsg('HTML5_CONTROL_TOGGLE', "toggle");
yt.setMsg('HTML5_SUBS_TRANSCRIBED', "transcribed");
yt.setMsg('FRESCA_COMPLETE_MESSAGE', "Thanks for watching!");
yt.setMsg('FRESCA_STAND_BY_MESSAGE', "Please stand by.");

try {
  yt.embed.writeEmbed();
} catch (e) {
  document.getElementById('player').innerHTML = <?php echo json_encode($fallbackHtml, $jsonFlags) ?>;
}
// If the 2012 JS embed didn't render (common on proxy/modern browsers), fall back to the classic SWF/HTML5 embed markup.
setTimeout(function () {
  try {
    var p = document.getElementById('player');
    if (!p) return;
    var has = p.querySelector('video, embed, object, iframe, #movie_player, #movie_player-html5, .html5-video-player');
    if (!has) {
      p.innerHTML = <?php echo json_encode($fallbackHtml, $jsonFlags) ?>;
    }
  } catch (e) {}
}, 1500);
</script>
</body>
</html>
