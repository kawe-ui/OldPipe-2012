<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/models/channel_api.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/auth.inc.php';

$currentUser = function_exists('yt_account_info') ? yt_account_info() : null;
$myChannelId = '';

if (is_array($currentUser)) {
    $myChannelId = $currentUser['channel_id'] ?? $currentUser['channelId'] ?? $currentUser['id'] ?? '';
} elseif (is_string($currentUser)) {
    $myChannelId = $currentUser;
}

if ($myChannelId === '' && !empty($_SESSION['channel_id'])) {
    $myChannelId = $_SESSION['channel_id'];
}

if ($myChannelId === '' && function_exists('yt_cookie_account')) {
    $cookieAcc = yt_cookie_account();
    $myChannelId = $cookieAcc['channelId'] ?? $cookieAcc['channel_id'] ?? '';
}

if (empty($channelExists)) {
    header('Location: /oops.php', true, 302);
    exit;
}

$isOwner = (!empty($myChannelId) && !empty($channelId) && $myChannelId === $channelId);

$Subscribed = '';
if (!$isOwner && $channelId !== '') {
    $isSub = false;
    if (function_exists('yt_should_auth') && yt_should_auth() && function_exists('yt_is_subscribed')) {
        $isSub = (bool) yt_is_subscribed($myChannelId, $channelId);
    } elseif (!empty($channelIsSubscribed)) {
        $isSub = true;
    }
    if ($isSub) {
        $Subscribed = 'subscribed';
    }
}

function chv_views_label($raw): string
{
    $raw = trim((string)$raw);
    if ($raw === '' || $raw === '0') {
        return '';
    }
    $raw = preg_replace('/\s*views?\s*$/iu', '', $raw);
    if (preg_match('/^\d+$/', $raw)) {
        return number_format((int)$raw, 0, '.', ',') . ' views';
    }
    if (preg_match('/^([\d.,]+)\s*([KMB])$/iu', $raw, $m)) {
        return $m[1] . strtoupper($m[2]) . ' views';
    }
    if (preg_match('/\bviews?\b/i', $raw)) {
        return $raw;
    }
    return $raw . ' views';
}

function chv_thumb(array $cv): string
{
    $id = $cv['id'] ?? '';
    if ($id !== '') {
        return 'https://i.ytimg.com/vi/' . rawurlencode($id) . '/mqdefault.jpg';
    }
    return $cv['thumbnail'] ?? (defined('DEFAULT_VIDEO_THUMB') ? DEFAULT_VIDEO_THUMB : '');
}

function chv_views_num($raw): int
{
    $raw = trim((string)$raw);
    if ($raw === '') {
        return 0;
    }
    if (preg_match('/([\d.,]+)\s*([KMB])?/i', $raw, $m)) {
        $n = (float)str_replace(',', '', $m[1]);
        $s = strtoupper($m[2] ?? '');
        if ($s === 'K') {
            $n *= 1000;
        } elseif ($s === 'M') {
            $n *= 1000000;
        } elseif ($s === 'B') {
            $n *= 1000000000;
        }
        return (int)$n;
    }
    return (int)preg_replace('/\D/', '', $raw);
}

$uploadsList = (is_string($channelId) && str_starts_with($channelId, 'UC'))
    ? ('UU' . substr($channelId, 2))
    : '';

$viewMode = (int)($_GET['view'] ?? 0);
$sort = strtolower(trim((string)($_GET['sort'] ?? 'dd')));
if (!in_array($sort, ['dd', 'da', 'p'], true)) {
    $sort = 'dd';
}
$searchQuery = trim((string)($_GET['query'] ?? ''));
$gridVideos = is_array($channelVideos ?? null) ? $channelVideos : [];

if ($sort === 'p') {
    usort($gridVideos, static function ($a, $b) {
        return chv_views_num($b['views'] ?? 0) <=> chv_views_num($a['views'] ?? 0);
    });
} elseif ($sort === 'da') {
    $gridVideos = array_reverse($gridVideos);
}

$sortLabels = [
    'dd' => 'Date added (newest - oldest)',
    'da' => 'Date added (oldest - newest)',
    'p'  => 'Most popular',
];
$sortLabel = $sortLabels[$sort];

$baseVideosUrl = '/channel/' . rawurlencode((string)$channelId) . '/videos';
$itemCount = ($viewMode === 1 && $searchQuery === '')
    ? (is_array($channelPlaylists ?? null) ? count($channelPlaylists) : 0)
    : count($gridVideos);
$pageTitle = !empty($channelTitle) ? $channelTitle : ($title ?? 'YouTube');
$pixel = '/yts/img/pixel-vfl3z5WfW.gif';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <script>
var yt = yt || {};yt.timing = yt.timing || {};yt.timing.tick = function(label, opt_time) {var timer = yt.timing['timer'] || {};if(opt_time) {timer[label] = opt_time;}else {timer[label] = new Date().getTime();}yt.timing['timer'] = timer;};yt.timing.info = function(label, value) {var info_args = yt.timing['info_args'] || {};info_args[label] = value;yt.timing['info_args'] = info_args;};yt.timing.info('e', "903903,906043,906505,915507,907217,919804,920704,912806,906055,924500,924700,913547,904721,920706,907344,912706,900816,902518,909414");if (document.webkitVisibilityState == 'prerender') {document.addEventListener('webkitvisibilitychange', function() {yt.timing.tick('start');}, false);}yt.timing.tick('start');yt.timing.info('li','0');try {yt.timing['srt'] = window.gtbExternal && window.gtbExternal.pageT() ||window.external && window.external.pageT;} catch(e) {}if (window.chrome && window.chrome.csi) {yt.timing['srt'] = Math.floor(window.chrome.csi().pageT);}if (window.msPerformance && window.msPerformance.timing) {yt.timing['srt'] = window.msPerformance.timing.responseStart - window.msPerformance.timing.navigationStart;}
  </script>
  <title><?php echo htmlspecialchars($pageTitle); ?> - YouTube</title>
  <link rel="search" type="application/opensearchdescription+xml" href="/opensearch?locale=en_US" title="YouTube Video Search">
  <link rel="icon" href="/yts/favicon-vfldLzJxy.ico" type="image/x-icon">
  <link rel="shortcut icon" href="/yts/favicon-vfldLzJxy.ico" type="image/x-icon">
  <link rel="icon" href="/yts/favicon_32-vflWoMFGx.png" sizes="32x32">
  <link rel="canonical" href="/channel/<?php echo htmlspecialchars($channelId); ?>/videos">
  <meta name="title" content="<?php echo htmlspecialchars($channelTitle ?? ''); ?>">
  <meta name="description" content="<?php echo htmlspecialchars(mb_substr((string)($channelDescription ?? ''), 0, 300)); ?>">
  <meta name="keywords" content="<?php echo htmlspecialchars((string)($channelKeywords ?? '')); ?>">
  <link rel="image_src" href="<?php echo htmlspecialchars((string)($channelAvatar ?? '')); ?>">
  <meta property="og:image" content="<?php echo htmlspecialchars((string)($channelAvatar ?? '')); ?>">
  <link rel="alternate" type="application/rss+xml" title="RSS" href="https://www.youtube.com/feeds/videos.xml?channel_id=<?php echo htmlspecialchars($channelId); ?>">
  <link id="css-617957165" rel="stylesheet" href="/yts/cssbin/www-core-vflJ0FjpG.css">
  <link rel="stylesheet" href="/yts/cssbin/www-the-rest-vflNb6rAI.css">
  <link rel="stylesheet" href="/yts/cssbin/www-channels3-vflHgudtI.css">
  <style>
    #branded-page-body-container {
      background-color: #000000;
<?php if (!empty($channelBanner)): ?>
      background-image: url(<?php echo htmlspecialchars($channelBanner); ?>);
<?php endif; ?>
      background-repeat: no-repeat;
      background-position: center top;
    }
  </style>
  <script>if (window.yt.timing) {yt.timing.tick("ct");}</script>
</head>
<body id="" class="date-20120802 en_US ltr   ytg-old-clearfix guide-feed-v2 " dir="ltr">

<form name="logoutForm" method="POST" action="/logout">
  <input type="hidden" name="action_logout" value="1">
</form>

<div id="page" class="  branded-page channel ">
  <div id="masthead-container">
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/views/header.php'; ?>
  <div id="content-container">
    <div id="content">

  <div class="subscription-menu-expandable subscription-menu-expandable-channels3 yt-rounded ytg-wide hid">
    <div class="content" id="recommended-channels-list"></div>
    <button class="close" type="button">close</button>
  </div>

  <div id="branded-page-default-bg" class="ytg-base">
    <div id="branded-page-body-container" class="ytg-base clearfix enable-fancy-subscribe-button">
      <map name="branded_page_banner_image_map"></map>
      <?php if (!empty($channelBanner)): ?>
      <img usemap="#branded_page_banner_image_map" height="150" class="ytg-wide branded-banner-image" src="<?php echo htmlspecialchars($channelBanner); ?>">
      <?php else: ?>
      <img usemap="#branded_page_banner_image_map" height="150" class="ytg-wide branded-banner-image" src="<?php echo $pixel; ?>">
      <?php endif; ?>

      <div id="branded-page-header-container" class="ytg-wide banner-displayed-mode">
        <div id="branded-page-header" class="ytg-wide">
          <div id="channel-header-main">
            <div class="upper-section clearfix">
              <a href="/channel/<?php echo htmlspecialchars($channelId); ?>">
                <span class="channel-thumb">
                  <span class="video-thumb ux-thumb yt-thumb-square-60 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="<?php echo htmlspecialchars((string)($channelAvatar ?? '')); ?>" alt="<?php echo htmlspecialchars((string)($channelTitle ?? '')); ?>" width="60"><span class="vertical-align"></span></span></span></span>
                </span>
              </a>
              <div class="upper-left-section ">
                <h1><?php echo htmlspecialchars((string)($channelTitle ?? '')); ?></h1>
              </div>

<?php if (!$isOwner): ?>
              <div class="upper-left-section enable-fancy-subscribe-button">
                <div class="yt-subscription-button-hovercard yt-uix-hovercard">
                  <button href="#" onclick=";subscribe();return false;" title="" id="subscribe-button" type="button" class="yt-subscription-button yt-uix-button yt-uix-button-subscription yt-uix-tooltip <?php echo htmlspecialchars($Subscribed); ?>" role="button">
                    <span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-subscribe" src="<?php echo $pixel; ?>" alt=""></span>
                    <span class="yt-uix-button-content">
                      <span class="subscribe-label">Subscribe</span>
                      <span class="subscribed-label">Subscribed</span>
                      <span class="unsubscribe-label">Unsubscribe</span>
                    </span>
                  </button>
                  <div class="yt-uix-hovercard-content hid">
                    <p class="loading-spinner">
                      <img src="<?php echo $pixel; ?>" alt="">
                      Loading...
                    </p>
                  </div>
                </div>
              </div>
<?php endif; ?>

              <div class="upper-right-section">
                <div class="header-stats">
<?php if (!empty($channelSubscribers)): ?>
                  <div class="stat-entry">
                    <span class="stat-value"><?php echo htmlspecialchars((string)$channelSubscribers); ?></span>
                    <span class="stat-name">subscribers</span>
                  </div>
<?php endif; ?>
<?php if (!empty($channelVideoCountCh)): ?>
                  <div class="stat-entry">
                    <span class="stat-value"><?php echo htmlspecialchars((string)$channelVideoCountCh); ?></span>
                    <span class="stat-name"><?php echo ((string)$channelVideoCountCh === '1') ? 'video' : 'videos'; ?></span>
                  </div>
<?php endif; ?>
<?php if (!empty($isOwner)): ?>
                  <a href="/channel_editor">
                    <button class="yt-uix-button yt-uix-button-default">Edit Channel</button>
                  </a>
                  <span class="valign-shim"></span>
<?php endif; ?>
                </div>
                <span class="valign-shim"></span>
              </div>
            </div>

            <div class="channel-horizontal-menu clearfix">
              <ul>
                <li>
                  <a href="/channel/<?php echo htmlspecialchars($channelId); ?>/featured" class="gh-tab-100">Featured</a>
                </li>
                <li class="selected">
                  <a href="<?php echo htmlspecialchars($baseVideosUrl); ?>?view=0" class="gh-tab-101">Browse videos</a>
                </li>
              </ul>

              <form id="channel-search" class="" action="<?php echo htmlspecialchars($baseVideosUrl); ?>">
                <input name="query" type="text" autocomplete="off" class="search-field label-input-label" maxlength="100" placeholder="Search Channel" value="<?php echo htmlspecialchars($searchQuery); ?>">
                <button class="search-btn" type="submit">
                  <span class="search-btn-content">Search</span>
                </button>
                <a class="search-dismiss-btn" href="<?php echo htmlspecialchars($baseVideosUrl); ?>?view=0">
                  <span class="search-btn-content">Clear</span>
                </a>
              </form>
            </div>
          </div>
        </div>
      </div>

      <div id="branded-page-body">
        <div class="channel-tab-content channel-layout-full-width selected ">
          <div class="tab-content-body">
            <div class="channel-filtered-page">
              <div class="channel-filtered-page-head">
                <h1 class="channel-section-heading">
<?php if ($searchQuery !== ''): ?>
                  Search results
<?php elseif ($viewMode === 1): ?>
                  Playlists
<?php else: ?>
                  Uploads
<?php endif; ?>
                  <span class="item-count">(<?php echo (int)$itemCount; ?>)</span>
                </h1>

                <button type="button" class="video-sort-btn yt-uix-button yt-uix-button-default" onclick=";return false;" role="button" aria-pressed="false" aria-expanded="false" aria-haspopup="true">
                  <span class="yt-uix-button-content"><?php echo htmlspecialchars($sortLabel); ?> </span>
                  <img class="yt-uix-button-arrow" src="<?php echo $pixel; ?>" alt="">
                  <ul class=" yt-uix-button-menu yt-uix-button-menu-default" role="menu" aria-haspopup="true" style="display: none;">
                    <li role="menuitem">
                      <span href="<?php echo htmlspecialchars($baseVideosUrl); ?>?sort=p&amp;view=0" class=" yt-uix-button-menu-item" onclick=";window.location.href=this.getAttribute('href');return false;">Most popular</span>
                    </li>
                    <li role="menuitem">
                      <span href="<?php echo htmlspecialchars($baseVideosUrl); ?>?sort=da&amp;view=0" class=" yt-uix-button-menu-item" onclick=";window.location.href=this.getAttribute('href');return false;">Date added (oldest - newest)</span>
                    </li>
                    <li role="menuitem">
                      <span href="<?php echo htmlspecialchars($baseVideosUrl); ?>?sort=dd&amp;view=0" class=" yt-uix-button-menu-item" onclick=";window.location.href=this.getAttribute('href');return false;">Date added (newest - oldest)</span>
                    </li>
                  </ul>
                </button>

                <div class="yt-horizontal-rule "><span class="first"></span><span class="second"></span><span class="third"></span></div>
              </div>

              <div class="left-pane">
                <ul class="primary-filter-menu">
                  <li>
                    <a class="filter-option<?php echo $viewMode === 0 ? ' selected-filter' : ''; ?>" href="<?php echo htmlspecialchars($baseVideosUrl); ?>?view=0">Uploads</a>
                  </li>
                  <li>
                    <a class="filter-option<?php echo $viewMode === 1 ? ' selected-filter' : ''; ?>" href="<?php echo htmlspecialchars($baseVideosUrl); ?>?view=1">Playlists</a>
                  </li>
                </ul>
              </div>

              <div class="channel-filtered-content">
<?php if ($viewMode === 1): ?>
<?php if (empty($channelPlaylists)): ?>
                <p class="channel-empty">This channel has no playlists.</p>
<?php else: ?>
                <ol class="playlists-wide">
<?php foreach ($channelPlaylists as $pl):
    $plId = (string)($pl['id'] ?? '');
    if ($plId === '') {
        continue;
    }
    $plTitle = htmlspecialchars((string)($pl['title'] ?? ''), ENT_QUOTES);
    $plDesc  = htmlspecialchars(trim((string)($pl['description'] ?? '')), ENT_QUOTES);

    // ids of the videos shown in the thumbnail strip (max 5)
    $plVideoIds = [];
    foreach ((array)($pl['videos'] ?? $pl['video_ids'] ?? []) as $pv) {
        $pvId = is_array($pv) ? (string)($pv['id'] ?? '') : (string)$pv;
        if ($pvId !== '') {
            $plVideoIds[] = $pvId;
        }
    }
    $plVideoIds = array_slice($plVideoIds, 0, 5);

    $plCount = (int)preg_replace('/\D/', '', (string)($pl['count'] ?? '0'));
    if ($plCount === 0) {
        $plCount = count($plVideoIds);
    }
    $plCountLabel = $plCount . ' ' . ($plCount === 1 ? 'video' : 'videos');

    $plThumbs = [];
    if (count($plVideoIds) === 1) {
        $plThumbs[] = 'https://i.ytimg.com/vi/' . rawurlencode($plVideoIds[0]) . '/hqdefault.jpg';
    } elseif ($plVideoIds) {
        foreach ($plVideoIds as $pvId) {
            $plThumbs[] = 'https://i.ytimg.com/vi/' . rawurlencode($pvId) . '/default.jpg';
        }
    } elseif (!empty($pl['thumbnail'])) {
        $plThumbs[] = (string)$pl['thumbnail'];
    }

    $plFirst = (string)($pl['first_video_id'] ?? ($plVideoIds[0] ?? ''));
    $plHref  = '/playlist?list=' . rawurlencode($plId) . '&feature=plcp';
    $plPlay  = $plFirst !== ''
        ? '/watch?v=' . rawurlencode($plFirst) . '&list=' . rawurlencode($plId) . '&feature=plcp'
        : $plHref;
    $ePlHref = htmlspecialchars($plHref, ENT_QUOTES);
    $ePlPlay = htmlspecialchars($plPlay, ENT_QUOTES);
?>
                  <div class="playlist yt-tile-visible yt-uix-tile">
                    <div class="playlist-metadata">
                      <h3 dir="ltr">
                        <a class="yt-uix-tile-link" href="<?php echo $ePlHref; ?>">
                          <?php echo $plTitle; ?>

                        </a>
                      </h3>
<?php if ($plDesc !== ''): ?>
                      <p class="description" dir="ltr">
                        <?php echo $plDesc; ?>

                      </p>
<?php else: ?>
                      <p class="description"></p>
<?php endif; ?>
                    </div>
                    <a class="play-all yt-uix-sessionlink" href="<?php echo $ePlPlay; ?>" data-sessionlink="feature=plcp">
                      <span class="playlist-thumb-strip playlist-thumb-strip-350"><span class="videos videos-<?php echo max(1, count($plThumbs)); ?> vertical-cutoff"><?php foreach ($plThumbs as $plT): ?><span class="clip"><span class="centering-offset"><span class="centering"><span class="ie7-vertical-align-hack">&nbsp;</span><img src="<?php echo htmlspecialchars($plT, ENT_QUOTES); ?>" alt="" class="thumb"></span></span></span><?php endforeach; ?></span><span class="resting-overlay"><img src="/yts/img/channels/play-icon-resting-vflXxuFB8.png" class="play-button" alt="Play all">  <span class="video-count-box">
                        <?php echo $plCountLabel; ?>

                      </span>
                      </span><span class="hover-overlay"><span class="play-all-container"><strong><img src="/yts/img/channels/mini-play-all-vflZu1SBs.png" alt="">Play all</strong></span></span></span>
                    </a>
                  </div>
<?php endforeach; ?>
                </ol>
<?php endif; ?>
<?php else: ?>
<?php if (empty($gridVideos)): ?>
                <p class="channel-empty">This channel has no videos.</p>
<?php else: ?>
                <ol class="channel-videos-list">
<?php foreach ($gridVideos as $i => $cv):
    $vid = (string)($cv['id'] ?? '');
    if ($vid === '') {
        continue;
    }
    $vtitle = (string)($cv['title'] ?? '');
    $vviews = chv_views_label($cv['views'] ?? '');
    $vago = (string)($cv['ago'] ?? '');
    $vdur = (string)($cv['duration'] ?? '');
    $href = '/watch?v=' . rawurlencode($vid) . '&feature=plcp';
    if ($uploadsList !== '') {
        $href = '/watch?v=' . rawurlencode($vid) . '&list=' . rawurlencode($uploadsList) . '&index=' . ($i + 1) . '&feature=plcp';
    }
    $eVid = htmlspecialchars($vid, ENT_QUOTES);
    $eTitle = htmlspecialchars($vtitle, ENT_QUOTES);
    $eHref = htmlspecialchars($href, ENT_QUOTES);
    $eThumb = htmlspecialchars(chv_thumb($cv), ENT_QUOTES);
    $eDur = htmlspecialchars($vdur, ENT_QUOTES);
    $eViews = htmlspecialchars($vviews, ENT_QUOTES);
    $eAgo = htmlspecialchars($vago, ENT_QUOTES);
?>
                  <li class="yt-c3-grid-item">
                    <a href="<?php echo $eHref; ?>" class="ux-thumb-wrap yt-uix-sessionlink yt-uix-contextlink contains-addto " data-sessionlink="feature=plcp">
                      <span class="video-thumb ux-thumb yt-thumb-default-234 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner">
                        <img src="<?php echo $eThumb; ?>" alt="Thumbnail" width="234">
                        <span class="vertical-align"></span>
                      </span></span></span>
<?php if ($vdur !== ''): ?>
                      <span class="video-time"><?php echo $eDur; ?></span>
<?php endif; ?>
                      <button onclick=";return false;" title="Watch Later" type="button" class="addto-button video-actions addto-watch-later-button-sign-in yt-uix-button yt-uix-button-default yt-uix-button-short yt-uix-tooltip" data-button-menu-id="shared-addto-watch-later-login" data-video-ids="<?php echo $eVid; ?>" role="button">
                        <span class="yt-uix-button-content">
                          <img src="<?php echo $pixel; ?>" alt="Watch Later">
                        </span>
                        <img class="yt-uix-button-arrow" src="<?php echo $pixel; ?>" alt="">
                      </button>
                    </a>
                    <h3 class="yt-c3-grid-item-title">
                      <a href="<?php echo $eHref; ?>" class="yt-uix-sessionlink yt-uix-contextlink" title="<?php echo $eTitle; ?>" dir="ltr"><?php echo $eTitle; ?></a>
                    </h3>
<?php if ($vviews !== ''): ?>
                    <span class="yt-c3-grid-item-viewcount"><?php echo $eViews; ?></span>
<?php endif; ?>
<?php if ($vago !== ''): ?>
                    <span class="yt-c3-grid-item-created"><?php echo $eAgo; ?></span>
<?php endif; ?>
                  </li>
<?php endforeach; ?>
                </ol>
<?php endif; ?>
<?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </div>

    </div>
  </div>

    </div>
  </div>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/views/footer.php'; ?>

  <script id="www-core-js" src="/yts/jsbin/www-core-vflcQDadT.js" data-loaded="true"></script>
  <script src="/yts/jsbin/www-channels3-vflyMXwg-.js" data-loaded="true"></script>
  <script>
    yt.setConfig('CHANNEL_ID', <?php echo json_encode(preg_replace('/^UC/', '', (string)$channelId)); ?>);
    yt.setMsg({
      'GENERIC_EDITOR_ERROR': "An error occurred. Please try again later."
    });
    if (yt.pubsub) {
      yt.pubsub.subscribe('init', function () {
        if (yt.www && yt.www.channels && yt.www.channels.c3 && yt.www.channels.c3.channel) {
          if (yt.www.channels.c3.channel.init) yt.www.channels.c3.channel.init();
          if (yt.www.channels.c3.channel.initVideosTab) yt.www.channels.c3.channel.initVideosTab();
        }
      });
    }
  </script>
</body>
</html>