<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
$video_id = isset($_GET['v']) ? trim((string)$_GET['v']) : '';
global $video_id;
$videoUnavailable = false;
require_once ($_SERVER['DOCUMENT_ROOT'] . '/api/api.php');

// 404 только: пустой/невалидный id ИЛИ api явно пометил «нет такого видео»
// Существующие ролики (даже без стримов / с age-gate) сюда НЕ попадают.
if ($video_id === '' || !preg_match('/^[A-Za-z0-9_-]{11}$/', $video_id) || !empty($videoUnavailable)) {
    header('HTTP/1.0 404 Not Found');
    require $_SERVER['DOCUMENT_ROOT'] . '/watch_404.php';
    exit;
}
require_once ($_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php');
$videoCategory = $videoCategory ?? '';
function timeAgo(?string $dateStr): string {
    $dateStr = trim((string)$dateStr);
    if ($dateStr === '') return '';

    // InnerTube отдаёт готовые относительные строки: «6 years ago»,
    // «2 days ago (edited)», «Streamed 3 months ago». Возвращаем как есть —
    // повторно парсить их через strtotime нельзя (даёт битые «56 years ago»).
    if (preg_match('/\bago\b/i', $dateStr)) {
        return preg_replace('/^Streamed\s+/i', '', $dateStr);
    }

    // Абсолютная дата («Apr 23, 2005») — считаем относительное время.
    $ts = strtotime($dateStr);
    if ($ts === false || $ts <= 0) return '';   // защита от «56 years ago»

    $diff = time() - $ts;
    if ($diff < 0)          return 'just now';
    if ($diff < 60)         return $diff . ' seconds ago';
    if ($diff < 3600)       return (int)($diff / 60) . ' minutes ago';
    if ($diff < 86400)      return (int)($diff / 3600) . ' hours ago';
    if ($diff < 604800)     return (int)($diff / 86400) . ' days ago';
    if ($diff < 2592000)    return (int)($diff / 604800) . ' weeks ago';
    if ($diff < 31536000)   return (int)($diff / 2592000) . ' months ago';
    return (int)($diff / 31536000) . ' years ago';
}

// «N videos» с правильным плюралом; сохраняет дробный формат («7.5K videos»)
function videoCountLabel(?string $count): string {
    $count = trim((string)$count);
    if ($count === '') return '';
    // единственное число только для ровно «1»
    $plural = ($count === '1') ? 'video' : 'videos';
    return $count . ' ' . $plural;
}
?>
<!DOCTYPE html>
  <html lang="en" dir="ltr" >

<head>
      <script>
var yt = yt || {};yt.timing = yt.timing || {};yt.timing.data_ = yt.timing.data_ || {};yt.timing.tick = function(label, opt_time) {var timer = yt.timing.data_['timer'] || {};if(opt_time) {timer[label] = opt_time;}else {timer[label] = new Date().getTime();}yt.timing.data_['timer'] = timer;};yt.timing.info = function(label, value) {var info_args = yt.timing.data_['info_args'] || {};info_args[label] = value;yt.timing.data_['info_args'] = info_args;};yt.timing.info('e', "922401,920704,912806,925703,925706,928001,922403,913605,913546,913556,908493,920201,911116,901451");yt.timing.data_['wff'] = true;yt.timing.info('an', "");if (document.webkitVisibilityState == 'prerender') {document.addEventListener('webkitvisibilitychange', function() {yt.timing.tick('start');}, false);}yt.timing.tick('start');yt.timing.info('li','0');try {yt.timing.data_['srt'] = window.gtbExternal && window.gtbExternal.pageT() ||window.external && window.external.pageT;} catch(e) {}if (window.chrome && window.chrome.csi) {yt.timing.data_['srt'] = Math.floor(window.chrome.csi().pageT);}if (window.msPerformance && window.msPerformance.timing) {yt.timing.data_['srt'] = window.msPerformance.timing.responseStart - window.msPerformance.timing.navigationStart;}    </script>

<script>var yt = yt || {};yt.preload = {};yt.preload.counter_ = 0;yt.preload.start = function(src) {var img = new Image();var counter = ++yt.preload.counter_;yt.preload[counter] = img;img.onload = img.onerror = function () {delete yt.preload[counter];};img.src = src;img = null;};</script><title><?php echo $videoTitle ?> - YouTube</title><link rel="search" type="application/opensearchdescription+xml" href="http://www.youtube.com/opensearch?locale=en_US" title="YouTube Video Search"><link rel="icon" href="/yts/img/favicon-vfldLzJxy.ico" type="image/x-icon"><link rel="shortcut icon" href="/yts/img/favicon-vfldLzJxy.ico" type="image/x-icon">   <link rel="icon" href="/yts/img/favicon_32-vflWoMFGx.png" sizes="32x32"><link rel="canonical" href="/watch?v=<?php echo $video_id ?>"><link rel="alternate" media="handheld" href="http://m.youtube.com/watch?v=<?php echo $video_id ?>"><link rel="alternate" media="only screen and (max-width: 640px)" href="http://m.youtube.com/watch?v=<?php echo $video_id ?>"><link rel="shortlink" href="http://youtu.be/<?php echo $video_id ?>">    <meta name="title" content="<?php echo $videoTitle ?>">

    <meta name="description" content="<?php echo $videoDescription ?>">

    <meta name="keywords" content="<?php echo $videoTags ?>">

    <link rel="alternate" type="application/json+oembed" href="http://www.youtube.com/oembed?url=http%3A%2F%2Fwww.youtube.com%2Fwatch%3Fv%3D<?php echo $video_id ?>&amp;format=json" title="<?php echo $videoTitle ?>">
  <link rel="alternate" type="text/xml+oembed" href="http://www.youtube.com/oembed?url=http%3A%2F%2Fwww.youtube.com%2Fwatch%3Fv%3D<?php echo $video_id ?>&amp;format=xml" title="<?php echo $videoTitle ?>">

      <meta property="og:url" content="http://www.youtube.com/watch?v=<?php echo $video_id ?>">
    <meta property="og:title" content="<?php echo $videoTitle ?>">
    <meta property="og:description" content="<?php echo $videoDescription ?>">
    <meta property="og:type" content="video">
    <meta property="og:image" content="http://i3.ytimg.com/vi/<?php echo $video_id ?>/mqdefault.jpg">
      <meta property="og:video" content="http://www.youtube.com/v/<?php echo $video_id ?>?version=3&amp;autohide=1">
      <meta property="og:video:type" content="application/x-shockwave-flash">
      <meta property="og:video:width" content="480">
      <meta property="og:video:height" content="360">
    <meta property="og:site_name" content="YouTube">
    <meta property="fb:app_id" content="87741124305">
    <meta name="twitter:card" value="player">
    <meta name="twitter:site" value="@youtube">
      <meta name="twitter:player" value="https://www.youtube.com/embed/<?php echo $video_id ?>">
      <meta property="twitter:player:width" content="480">
      <meta property="twitter:player:height" content="360">

  
  <link id="css-617957165" rel="stylesheet" href="/yts/cssbin/www-core-vflJ0FjpG.css">


      <link id="css-1181818654" rel="stylesheet" href="/yts/cssbin/www-watch-transcript-vfl-zKZyz.css">






  <script>
    var gYouTubePlayerReady = false;
    if (!window['onYouTubePlayerReady']) {
      window['onYouTubePlayerReady'] = function() {
        gYouTubePlayerReady = true;
      };
    }
  </script>
      <script>
if (window.yt.timing) {yt.timing.tick("ct");}    </script>

</head>
<!-- machid: pOVVWMjY1Mlk2ZGhvb0ZQdTNXODVoX1dFcmMyVnhnelVtQXU4bm9fOEtXSUJ3WDFNQlNoek9B -->




  <body id="" class="date-20121205 en_US ltr   ytg-old-clearfix guide-feed-v2 " dir="ltr">

  <div id="body-container">
    <form name="logoutForm" method="POST" action="/logout">
      <input type="hidden" name="action_logout" value="1">
    </form>



    

    <!-- begin page -->
      <div id="page" class="  watch  ">
          
    
    
  <div id="masthead-container">
 <?php require_once ($_SERVER['DOCUMENT_ROOT'] . '/includes/header.php'); ?>
  <div id="content-container">
    <!-- begin content -->
    <div id="content">
      
<div id="watch-container" itemscope itemid="" itemtype="http://schema.org/VideoObject">
      <link itemprop="url" href="http://www.youtube.com/watch?v=<?php echo $video_id ?>">
    <meta itemprop="name" content="<?php echo $videoTitle ?>">
    <meta itemprop="description" content="The first video on YouTube, uploaded at 8:27PM on Saturday April 23rd, 2005. The video was shot by Yakov Lapitsky at the San Diego Zoo.">
    <meta itemprop="duration" content="PT0M18S">
    <meta itemprop="unlisted" content="<?php echo !empty($videoIsUnlisted) ? 'True' : 'False' ?>">
    <meta itemprop="paid" content="False">
      <span itemprop="author" itemscope itemtype="http://schema.org/Person">
        <link itemprop="url" href="http://www.youtube.com/user/<?php echo $videoAuthor ?>">
      </span>
    <link itemprop="thumbnailUrl" href="http://i3.ytimg.com/vi/<?php echo $video_id ?>/hqdefault.jpg">
    <span itemprop="thumbnail" itemscope itemtype="http://schema.org/ImageObject">
      <link itemprop="url" href="http://i3.ytimg.com/vi/<?php echo $video_id ?>/mqdefault.jpg">
      <meta itemprop="width" content="320">
      <meta itemprop="height" content="180">
    </span>
      <link itemprop="embedURL" href="http://www.youtube.com/v/<?php echo $video_id ?>?version=3&amp;autohide=1">
      <meta itemprop="playerType" content="Flash">
      <meta itemprop="width" content="480">
      <meta itemprop="height" content="360">
      <meta itemprop="isFamilyFriendly" content="True">
      <meta itemprop="regionsAllowed" content="AD,AE,AF,AG,AI,AL,AM,AN,AO,AQ,AR,AS,AT,AU,AW,AX,AZ,BA,BB,BD,BE,BF,BG,BH,BI,BJ,BL,BM,BN,BO,BR,BS,BT,BV,BW,BY,BZ,CA,CC,CD,CF,CG,CH,CI,CK,CL,CM,CN,CO,CR,CU,CV,CX,CY,CZ,DE,DJ,DK,DM,DO,DZ,EC,EE,EG,EH,ER,ES,ET,FI,FJ,FK,FM,FO,FR,GA,GB,GD,GE,GF,GG,GH,GI,GL,GM,GN,GP,GQ,GR,GS,GT,GU,GW,GY,HK,HM,HN,HR,HT,HU,ID,IE,IL,IM,IN,IO,IQ,IR,IS,IT,JE,JM,JO,JP,KE,KG,KH,KI,KM,KN,KP,KR,KW,KY,KZ,LA,LB,LC,LI,LK,LR,LS,LT,LU,LV,LY,MA,MC,MD,ME,MF,MG,MH,MK,ML,MM,MN,MO,MP,MQ,MR,MS,MT,MU,MV,MW,MX,MY,MZ,NA,NC,NE,NF,NG,NI,NL,NO,NP,NR,NU,NZ,OM,PA,PE,PF,PG,PH,PK,PL,PM,PN,PR,PS,PT,PW,PY,QA,RE,RO,RS,RU,RW,SA,SB,SC,SD,SE,SG,SH,SI,SJ,SK,SL,SM,SN,SO,SR,SS,ST,SV,SY,SZ,TC,TD,TF,TG,TH,TJ,TK,TL,TM,TN,TO,TR,TT,TV,TW,TZ,UA,UG,UM,US,UY,UZ,VA,VC,VE,VG,VI,VN,VU,WF,WS,YE,YT,ZA,ZM,ZW">


<?php
  // Владелец ли залогиненный пользователь этого видео: его канал == каналу видео
  $ytIsVideoOwner = !empty($ytLoggedIn) && !empty($videoAuthorId)
      && ($ytUserChannelId ?? '') === $videoAuthorId;
?>

  <!-- begin watch-headline-container -->
  <div id="watch-headline-container">
<?php if ($ytIsVideoOwner): ?>
  <div id="watch-owner-container">
            <div id="masthead-subnav" class="yt-nav yt-nav-dark">
    <ul class="yt-nav-aside">
          <li>
    <a href="/analytics#fi=v-<?php echo htmlspecialchars($video_id) ?>" class="yt-uix-button  yt-uix-button-subnav  yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Analytics
</span></a>
  </li>

    <li>
    <a href="/my_videos" class="yt-uix-button  yt-uix-button-subnav  yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Video Manager</span></a>
  </li>


    </ul>

    <ul>
      <li>

        <a href="/my_videos_edit?ns=1&amp;video_id=<?php echo htmlspecialchars($video_id) ?>" class="yt-uix-button  yt-uix-button-subnav yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Edit</span></a>
      </li>

            <li>
    <a href="/enhance?feature=wenh&amp;v=<?php echo htmlspecialchars($video_id) ?>" class="yt-uix-button  yt-uix-button-subnav  yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Enhancements</span></a>
  </li>

            <li>
    <a href="/audio?feature=wenh&amp;v=<?php echo htmlspecialchars($video_id) ?>" class="yt-uix-button  yt-uix-button-subnav  yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Audio</span></a>
  </li>


          <li>
    <a href="/my_videos_annotate?v=<?php echo htmlspecialchars($video_id) ?>" class="yt-uix-button  yt-uix-button-subnav  yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Annotations</span></a>
  </li>





    <li>
      <button type="button" class=" yt-uix-button yt-uix-button-dark yt-uix-button-empty" onclick=";return false;" role="button" aria-pressed="false" aria-expanded="false" aria-haspopup="true" aria-activedescendant=""><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><ul class=" yt-uix-button-menu yt-uix-button-menu-dark" role="menu" aria-haspopup="true" style="display: none;"><li role="menuitem" id="aria-id-82239352096"><span href="/my_videos_timedtext?video_id=<?php echo htmlspecialchars($video_id) ?>" class=" yt-uix-button-menu-item" onclick=";window.location.href=this.getAttribute('href');return false;">Captions</span></li><li role="menuitem" id="aria-id-93589831653"><span href="/my_video_ad?v=<?php echo htmlspecialchars($video_id) ?>&amp;utm_source=youtube&amp;utm_campaign=yt_watch&amp;utm_medium=permanent&amp;utm_content=header_menu&amp;utm_term=dropdown" class=" yt-uix-button-menu-item" onclick=";window.location.href=this.getAttribute('href');return false;">Promote</span></li></ul></button>
    </li>

    </ul>
  </div>


      </div>
<?php endif; ?>

      <div id="watch-headline" class="watch-headline">
<?php if (!empty($ytIsVideoOwner)): ?>
        <form id="watch-headline-title-form" action="/watch_inlineedit_ajax?action_save_video=1" method="POST" class="hid">
    <input type="hidden" name="session_token" value="<?php echo htmlspecialchars(yt_session_token()); ?>">
    <input name="video_id" value="<?php echo htmlspecialchars($video_id); ?>" type="hidden">
    <span class=" yt-uix-form-input-container "><input class="yt-uix-form-input-text " name="field_myvideo_title" value="<?php echo htmlspecialchars($videoTitle); ?>"></span>
    <span class="form-buttons">
      <button type="submit" class=" yt-uix-button yt-uix-button-primary" onclick=";return true;" role="button"><span class="yt-uix-button-content">Save </span></button>
      <button type="button" id="watch-headline-title-reset" onclick=";return false;" class=" yt-uix-button yt-uix-button-default" role="button"><span class="yt-uix-button-content">Cancel </span></button>
    </span>
  </form>
<?php endif; ?>
      <h1 id="watch-headline-title">
  <span id="eow-title" class=" " dir="ltr" title="<?php echo htmlspecialchars($videoTitle); ?>">
    <?php echo htmlspecialchars($videoTitle); ?>
  </span>
  </h1>


    <div id="watch-headline-user-info">
      <?php
      // Состояние «подписан?» — только для залогиненных, один запрос на страницу
      $ytIsSubscribed = !empty($ytLoggedIn) && !empty($videoAuthorId)
          ? yt_action_is_subscribed($videoAuthorId)
          : false;
      ?>
      <span class="yt-uix-button-group"><button href="/user/<?php echo $videoAuthor ?>?feature=watch" type="button" class="start yt-uix-button yt-uix-button-default" onclick=";window.location.href=this.getAttribute(&#39;href&#39;);return false;"  role="button"><span class="yt-uix-button-content"><?php echo $videoAuthor ?> </span></button><div class="yt-subscription-button-hovercard yt-uix-hovercard" data-card-class="watch-subscription-card"><span class="yt-uix-button-context-light yt-uix-button-subscription-container"><?php if (!empty($ytIsVideoOwner)): ?>
  <button disabled="True" onclick=";return false;" title="No need to subscribe to yourself!" type="button" class="yt-subscription-button end yt-uix-button yt-uix-button-default yt-uix-tooltip" role="button"><span class="yt-uix-button-content">Subscribe </span></button>
<span class="yt-subscription-button-disabled-mask"></span>
<?php elseif (!empty($ytLoggedIn) && !empty($videoAuthorId)): ?><button onclick=";subscribe();return false;" id="subscribe-button" type="button" class="yt-subscription-button end yt-uix-button yt-uix-button-subscription<?php echo $ytIsSubscribed ? ' subscribed' : '' ?>" data-subscription-value="<?php echo htmlspecialchars($videoAuthorId) ?>" data-subscription-feature="watch" role="button"><?php else: ?><button href="/ServiceLogin.php?continue=<?php echo rawurlencode('/watch?v=' . $video_id); ?>" onclick=";window.location.href=this.getAttribute(&#39;href&#39;);return false;" type="button" class="yt-subscription-button yt-subscription-button-js-default end  yt-uix-button yt-uix-button-subscription" data-enable-hovercard="true" data-subscription-value="<?php echo htmlspecialchars($videoAuthorId ?? '') ?>" data-force-position="true" data-position="topright" data-subscription-feature="watch" data-subscription-type="" role="button"><?php endif; ?><?php if (empty($ytIsVideoOwner)): ?><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-subscribe" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="yt-uix-button-valign"></span></span><span class="yt-uix-button-content">  <span class="subscribe-label">Subscribe</span>
  <span class="subscribed-label">Subscribed</span>
  <span class="unsubscribe-label">Unsubscribe</span>
 </span></button><span class="yt-subscription-button-disabled-mask"></span><?php endif; ?></span><div class="yt-uix-hovercard-content hid">  <p class="yt-spinner">
      <img src="/yts/img/pixel-vfl3z5WfW.gif" class="yt-spinner-img" alt="Loading icon">

Loading...
  </p>
</div></div></span>

        <button onclick="_toggleclass(this,&#39;yt-uix-expander-collapsed&#39;);return false;" type="button" id="watch-mfu-button" class="yt-uix-expander-collapsed yt-uix-button yt-uix-button-default" data-button-toggle="true" data-video-user-id="<?php echo htmlspecialchars($videoAuthorId ?? '') ?>" data-button-menu-id="some-nonexistent-menu" data-video-id="<?php echo $video_id ?>" data-button-action="yt.www.watch.watch5.handleToggleMoreFromUser" role="button"><span class="yt-uix-button-content"><?php echo htmlspecialchars(videoCountLabel($channelVideoCount)) ?> </span><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""></button>
        <button onclick="window.location.href='/testtube/changeplayer';" type="button" class="yt-uix-expander-collapsed yt-uix-button yt-uix-button-default" data-button-toggle="true" data-button-menu-id="some-nonexistent-menu" role="button"><span class="yt-uix-button-content"><?php echo $togglePText; ?></span></button>
    </div>

    <div id="watch-more-from-user" class="collapsed">
      <div id="watch-channel-discoverbox" class="yt-rounded">
        <span id="watch-channel-loading">Loading...</span>
      </div>
    </div>

  </div>

  </div>
  <!-- end watch-headline-container -->
<div id="watch-video-container">
    <div id="watch-video" >
          <script>
if (window.yt.timing) {yt.timing.tick("bf");}    </script>

          <div id="watch-player" class="<?php echo !empty($useFlashPlayer) ? 'flash-player' : 'html5-player' ?>"></div>
<?php if (!empty($useFlashPlayer)): ?>
    <script>
      (function() {
        var swf = <?php echo json_encode($swfEmbedHtml, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
        document.getElementById('watch-player').innerHTML = swf;
      })()
    </script>
<?php endif; ?>

      <!-- begin watch-video-extra -->
      <div id="watch-video-extra">
        
        
      </div>
      <!-- end watch-video-extra -->
    </div>
  </div>
  <!-- begin watch-main-container -->
  <div id="watch-main-container">
    <div id="watch-main">
      <div id="watch-panel">
            <div class="yt-alert yt-alert-default yt-alert-warn hid " id="flash10-promo-div">  <div class="yt-alert-icon">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon">
  </div>
<div class="yt-alert-buttons"><button type="button" class="close yt-uix-close yt-uix-button yt-uix-button-close" onclick="yt.flash.dismissFlashUpgradePromo();return false;" data-close-parent-class="yt-alert" role="button"><span class="yt-uix-button-content">Close </span></button></div><div class="yt-alert-content" role="alert">    <span class="yt-alert-vertical-trick"></span>
    <div class="yt-alert-message">
            Upgrade to the latest Flash Player for improved playback performance. <a href="http://www.adobe.com/go/getflashplayer/" onmousedown="urchinTracker(&#39;/Events/VideoWatch/GetFlashUpgrade&#39;);">Upgrade now</a> or <a href="//support.google.com/youtube/bin/answer.py?answer=95402">more info</a>.
    </div>
</div></div>



  <?php if (!empty($ytIsVideoOwner)): ?>
  <div id="watch-privacy-contain">
      <div id="eow-privacy">
        <div class="yt-alert yt-alert-default yt-alert-warn  " id="watch-video-notification-alert"><div class="yt-alert-buttons"></div><div class="yt-alert-content" role="alert">    <span class="yt-alert-vertical-trick"></span>
    <div class="yt-alert-message">
            This video is public.
    </div>
</div></div>
      </div>
    </div>
<?php endif; ?>
  
<div id="watch-actions">
  <?php if (!$videoisLive): ?> 
          <div id="watch-actions-right">
    <span class="watch-view-count">
      <strong><?php echo $viewCount ?></strong>
    </span>
    <button onclick=";return false;" title="Show video statistics" type="button" id="watch-insight-button" class="yt-uix-tooltip yt-uix-tooltip-reverse yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" data-button-action="yt.www.watch.actions.stats" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-insight" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Show video statistics"><span class="yt-uix-button-valign"></span></span></button>
  </div>
  <?PHP else: ?>
    <div class="concurrent-viewers hid" id="watch-actions-right">
    <span class="watch-view-count">
      <strong>
        <span class="concurrent-viewers-number" data-video-id="<?php echo $video_id; ?>"></span>
      </strong>
watching now
    </span>
  </div>
  <?php endif; ?>

        <?php
  $__ur = $userVideoRating ?? null;
  $__likeCls = 'start yt-uix-tooltip-reverse yt-uix-button yt-uix-button-default yt-uix-tooltip';
  $__disCls  = 'end yt-uix-tooltip-reverse yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty';
  if ($__ur === 'like')    $__likeCls .= ' yt-uix-button-toggled';
  if ($__ur === 'dislike') $__disCls  .= ' yt-uix-button-toggled';
?>
<span id="watch-like-unlike" class="yt-uix-button-group " data-button-toggle-group="optional"><button onclick=";return false;" title="I like this" type="button" class="<?php echo $__likeCls ?>" id="watch-like" data-button-toggle="true" data-button-action="yt.www.watch.actions.like" data-user-rating="<?php echo htmlspecialchars((string)($__ur ?? ''), ENT_QUOTES) ?>" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-like" src="/yts/img/pixel-vfl3z5WfW.gif" alt="I like this"><span class="yt-uix-button-valign"></span></span><span class="yt-uix-button-content">Like </span></button><button onclick=";return false;" title="I dislike this" type="button" class="<?php echo $__disCls ?>" id="watch-unlike" data-button-toggle="true" data-button-action="yt.www.watch.actions.unlike" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-unlike" src="/yts/img/pixel-vfl3z5WfW.gif" alt="I dislike this"><span class="yt-uix-button-valign"></span></span></button></span>

  
  <button type="button" class="yt-uix-tooltip-reverse  yt-uix-button yt-uix-button-default yt-uix-tooltip" onclick=";return false;" title="Add to favorites or playlist" data-upsell="playlist" data-button-action="yt.www.watch.actions.addto" role="button"><span class="yt-uix-button-content"><span class="addto-label">Add to</span> </span></button>


    <button onclick=";return false;" title="Share or embed this video" type="button" class="yt-uix-tooltip-reverse yt-uix-button yt-uix-button-default yt-uix-tooltip" id="watch-share" data-button-action="yt.www.watch.actions.share" role="button"><span class="yt-uix-button-content">Share </span></button>

    <button onclick=";return false;" title="Flag as inappropriate" type="button" class="yt-uix-tooltip-reverse  yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" id="watch-flag" data-button-action="yt.www.watch.actions.flag" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-flag" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Flag as inappropriate"><span class="yt-uix-button-valign"></span></span></button>


      <button onclick=";return false;" title="Interactive Transcript" type="button" class="yt-uix-tooltip-reverse yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" id="watch-transcript" data-button-action="yt.www.watch.actions.transcript" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-transcript" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Interactive Transcript"><span class="yt-uix-button-valign"></span></span></button>



  </div>

  <div id="watch-actions-area-container" class="hid">
    <div id="watch-actions-area" class="yt-rounded">
        <div id="watch-actions-loading" class="watch-actions-panel hid">
Loading...
  </div>
      <div id="watch-actions-logged-out" class="watch-actions-panel hid">
      <div class="yt-alert yt-alert-naked yt-alert-warn  ">  <div class="yt-alert-icon">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon">
  </div>
<div class="yt-alert-content" role="alert">    <span class="yt-alert-vertical-trick"></span>
    <div class="yt-alert-message">
              <strong><a href="/ServiceLogin.php?continue=<?php echo rawurlencode('/watch?v=' . $video_id); ?>">Sign in</a> or <a href="/signup?next=%2Fwatch%3Fv%3D<?php echo $video_id ?>">sign up</a> now!
</strong>

    </div>
</div></div>
  </div>


    <div id="watch-actions-error" class="watch-actions-panel hid">
    <div class="yt-alert yt-alert-naked yt-alert-error  ">  <div class="yt-alert-icon">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon">
  </div>
<div class="yt-alert-content" role="alert" id="watch-error-string"></div></div>
  </div>


  <div id="watch-actions-addto" class="watch-actions-panel hid"></div>

    <div id="watch-actions-share" class="watch-actions-panel hid">
    <div id="watch-actions-share-loading">
Loading...
    </div>
    <div id="watch-actions-share-panel" class="hid"></div>
  </div>

<?php if (!$videoisLive): ?> 
      <div id="watch-actions-transcript" class="watch-actions-panel hid">
      <div id="caption-line-template" class="hid">
    <!--
    <div class="caption-line-time">
      <div class="caption-line-start">__start__</div>
    </div>
    <div class="editable-line-text">
      <span class="editable-line-text-original">__original__</span>
      <label class="editable-line-text-current hid">__current__</label>
      <textarea class="editable-line-text-input hid">__input__</textarea>
    </div>
    -->
  </div>




    <div id="watch-transcript-container" >
      <div id="watch-transcript-not-found" class="hid">
The interactive transcript could not be loaded.
      </div>


      
    </div>
  </div>
<?php endif; ?>




  <div id="watch-actions-ajax" class="watch-actions-panel hid"></div>

  <div class="close">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="close-button" onclick="yt.www.watch.actions.hide();">
  </div>

    </div>
  </div>

  <div id="watch-info">
      <div id="watch-description" class="yt-uix-expander  yt-uix-expander-collapsed" data-expander-action="yt.www.watch.watch5.handleToggleDescription">
    <div id="watch-description-clip">
      <p id="watch-uploader-info">
        <?php if(!$videoisLive): ?>
<?php if (!empty($isPremiered) && $isPremiered): ?>
Premiered by <a href="<?php echo htmlspecialchars($videoAuthorUrl) ?>" class="yt-uix-sessionlink yt-user-name author" rel="author" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" dir="ltr"><?php echo $videoAuthor ?></a> on <span id="eow-date" class="watch-video-date" ><?php echo $premieredDate ?></span>
<?php else: ?>
Uploaded by <a href="<?php echo htmlspecialchars($videoAuthorUrl) ?>" class="yt-uix-sessionlink yt-user-name author" rel="author" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" dir="ltr"><?php echo $videoAuthor ?></a> on <span id="eow-date" class="watch-video-date" ><?php echo $videoDate ?></span>
<?php endif; ?>
<?php else: ?>
  Streamed live on <span id="eow-date" class="watch-video-date" ><?php echo $videoDate ?></span> by <a href="<?php echo htmlspecialchars($videoAuthorUrl) ?>" class="yt-uix-sessionlink yt-user-name author" rel="author" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" dir="ltr"><?php echo $videoAuthor ?></a>
<?php endif; ?>      </p>
      <div id="watch-description-text">
        <p id="eow-description" ><?php echo $videoDescriptionHTML ?></p>
      </div>
        <div id="watch-description-extras">
    <h4>
Category:
    </h4>
        <p id="eow-category"><a href="/<?php echo $videoCategory ?>"><?php echo $videoCategory ?></a></p>
<?php if (!empty($videoTags)): ?>
      <h4>
Tags:
      </h4>
        <ul id="eow-tags" class="watch-info-tag-list">
    <li><a href="/results?search_query=<?php echo $videoTags ?>&amp;search=tag"><?php echo $videoTags ?></a></li>
  </ul>
<?php endif; ?>
      <h4>License:</h4>
        <p id="eow-reuse">
<a href="/t/creative_commons" target="_blank">Creative Commons Attribution license</a> (reuse allowed)</a>
  </p>


  </div>

    </div>

      <ul id="watch-description-extra-info">
      <li>
            <div class="video-extras-sparkbars">
    <div class="video-extras-sparkbar-likes" style="width: <?php echo $likePercent ?>%"></div>
    <div class="video-extras-sparkbar-dislikes" style="width: <?php echo $dislikePercent ?>%"></div>
  </div>
  <span class="video-extras-likes-dislikes">
    <span class="likes"><?php echo $likeCount ?></span> likes, <span class="dislikes"><?php echo $dislikeCount ?></span> dislikes
  </span>


      </li>
















      <li class="watch-extra-info-long">
          <img class="metadata-icon source-videos" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Source videos:">
  <span class="metadata-info link-list">
Source videos:
    <span id="watch-source-videos-list">Loading...</span>
  </span>
  <a class="attribution-link" href="/attribution?v=<?php echo $video_id ?>">View attributions &#187;</a>

      </li>
  </ul>


        <div class="yt-horizontal-rule "><span class="first"></span><span class="second"></span><span class="third"></span></div>

  <div id="watch-description-toggle" class="yt-uix-expander-head">
    <div id="watch-description-expand" class="expand">
      <button type="button" class="metadata-inline yt-uix-button yt-uix-button-text" onclick=";return false;"  role="button"><span class="yt-uix-button-content">Show more <img src="/yts/img/pixel-vfl3z5WfW.gif" alt="Show more">
 </span></button>
    </div>
    <div id="watch-description-collapse" class="collapse">
      <button type="button" class="metadata-inline yt-uix-button yt-uix-button-text" onclick=";return false;"  role="button"><span class="yt-uix-button-content">Show less <img src="/yts/img/pixel-vfl3z5WfW.gif" alt="Show less">
 </span></button>
    </div>
  </div>



  </div> 


  </div>

  <?php if (!empty($ytIsVideoOwner)): ?>
      <form action="/watch_inlineedit_ajax?action_save_video=1" method="POST" id="watch-video-info-form" class="hid">
    <input type="hidden" name="session_token" value="<?php echo htmlspecialchars(yt_session_token()); ?>">
    <input name="video_id" value="<?php echo htmlspecialchars($video_id); ?>" type="hidden">
    <input name="ignore_broadcast_settings" value="0" type="hidden">

    <p class="yt">
      <label class="yt-uix-form-label">
Description:
        <span class="yt-uix-form-input-container "><textarea class="yt-uix-form-textarea " name="field_myvideo_descr" rows="6"><?php echo htmlspecialchars($videoDescription ?? ''); ?></textarea></span>
      </label>
    </p>
    <p class="yt">
      <label class="yt-uix-form-label">
Category:<br>
        <span class="yt-uix-form-input-select "><span class="yt-uix-form-input-select-content"><img src="/yts/img/pixel-vfl3z5WfW.gif" class="yt-uix-form-input-select-arrow"><span class="yt-uix-form-input-select-value"><?php echo htmlspecialchars($videoCategory ?? 'People & Blogs'); ?></span></span><select class="yt-uix-form-input-select-element " name="field_myvideo_categories">
    <option value="2"<?php echo (($videoCategoryId ?? '')==='2')?' selected':''; ?>>Autos &amp; Vehicles</option>
    <option value="23"<?php echo (($videoCategoryId ?? '')==='23')?' selected':''; ?>>Comedy</option>
    <option value="27"<?php echo (($videoCategoryId ?? '')==='27')?' selected':''; ?>>Education</option>
    <option value="24"<?php echo (($videoCategoryId ?? '')==='24')?' selected':''; ?>>Entertainment</option>
    <option value="1"<?php echo (($videoCategoryId ?? '')==='1')?' selected':''; ?>>Film &amp; Animation</option>
    <option value="20"<?php echo (($videoCategoryId ?? '')==='20')?' selected':''; ?>>Gaming</option>
    <option value="26"<?php echo (($videoCategoryId ?? '')==='26')?' selected':''; ?>>Howto &amp; Style</option>
    <option value="10"<?php echo (($videoCategoryId ?? '')==='10')?' selected':''; ?>>Music</option>
    <option value="25"<?php echo (($videoCategoryId ?? '')==='25')?' selected':''; ?>>News &amp; Politics</option>
    <option value="29"<?php echo (($videoCategoryId ?? '')==='29')?' selected':''; ?>>Nonprofits &amp; Activism</option>
    <option value="22"<?php echo (($videoCategoryId ?? '')==='22' || ($videoCategoryId ?? '')==='')?' selected':''; ?>>People &amp; Blogs</option>
    <option value="15"<?php echo (($videoCategoryId ?? '')==='15')?' selected':''; ?>>Pets &amp; Animals</option>
    <option value="28"<?php echo (($videoCategoryId ?? '')==='28')?' selected':''; ?>>Science &amp; Technology</option>
    <option value="17"<?php echo (($videoCategoryId ?? '')==='17')?' selected':''; ?>>Sports</option>
    <option value="19"<?php echo (($videoCategoryId ?? '')==='19')?' selected':''; ?>>Travel &amp; Events</option>
</select></span>
      </label>
    </p>
      <p class="yt">
        <label class="yt-uix-form-label">
License:<br>
          <span class="yt-uix-form-input-select "><span class="yt-uix-form-input-select-content"><img src="/yts/img/pixel-vfl3z5WfW.gif" class="yt-uix-form-input-select-arrow"><span class="yt-uix-form-input-select-value">Standard YouTube License</span></span><select class="yt-uix-form-input-select-element " name="reuse">
  <option value="all_rights_reserved" selected>Standard YouTube License</option>
  <option value="creative_commons">Creative Commons Attribution license (reuse allowed)</option>
</select></span>
        </label>
      </p>
    <p class="yt">
      <label class="yt-uix-form-label">
Privacy:<br>
        <span class="yt-uix-form-input-select "><span class="yt-uix-form-input-select-content"><img src="/yts/img/pixel-vfl3z5WfW.gif" class="yt-uix-form-input-select-arrow"><span class="yt-uix-form-input-select-value">Public</span></span><select class="yt-uix-form-input-select-element " name="privacy">
  <option value="public" selected>Public</option>
  <option value="private">Private</option>
  <option value="unlisted">Unlisted</option>
</select></span>
      </label>
    </p>
   <p class="yt">
      <button type="submit" class=" yt-uix-button yt-uix-button-primary" onclick=";return true;" role="button"><span class="yt-uix-button-content">Save </span></button>
      <button type="button" id="watch-video-info-reset" onclick=";return false;" class=" yt-uix-button yt-uix-button-default" role="button"><span class="yt-uix-button-content">Cancel </span></button>
    </p>
  </form>
<?php endif; ?>

<div id="watch-discussion">
  <?php if (!$comments_enabled): ?>
          <div id="comments-view" class="comments-disabled">
    <div class="comments-section">
      <h4>All Comments</h4>
      <div class="comments-disabled-message">
        <img src="/yts/img/icon_comments_disabled-vflxokpZC.png">
          <span>Comments are disabled for this video.</span>
      </div>
    </div>
  </div>
      <?php endif; ?>

      <?php if ($comments_enabled): ?>
        <div id="comments-view" data-type="highlights" class="">

                <div class="comments-section">
      <h4>
          <strong>Top Comments</strong>

  </h4>

      <ul class="comment-list" >
      <?php foreach ($videoComments as $comment): ?>

  <li class="comment yt-tile-default"
      data-tag="top"
    data-author-id="<?php echo htmlspecialchars($comment['authorId'] ?? '') ?>"
    data-id="<?php echo htmlspecialchars($comment['id'] ?? '') ?>"
      data-score="<?php echo htmlspecialchars($comment['likes'] ?? '0') ?>"
    >

    <div class="comment-body">
      

  <div class="content-container">
    <div class="content">

          <div class="comment-text" dir="ltr">
            <p><?php echo htmlspecialchars($comment['text'] ?? '') ?></p>

          </div>

        <p class="metadata">
          <span class="author ">
            <a href="<?php echo htmlspecialchars($comment['authorUrl'] ?? '') ?>" class="yt-uix-sessionlink yt-user-name " data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" dir="ltr"><?php echo htmlspecialchars($comment['author'] ?? '') ?></a>
          </span>
            <span class="time" dir="ltr">
              <a dir="ltr" href="/comment?lc=<?php echo htmlspecialchars($comment['id'] ?? '') ?>">
                <?php echo !empty($comment['date']) ? timeAgo($comment['date']) : '' ?>
              </a>
            </span>
              <span dir="ltr" class="comments-rating-positive" title="<?php echo htmlspecialchars($comment['likes'] ?? '0') ?> up, 0 down">
                <?php echo htmlspecialchars($comment['likes'] ?? '0') ?>
                <img class="comments-rating-thumbs-up" src="/yts/img/pixel-vfl3z5WfW.gif">
              </span>
        </p>

    </div>


      
  <div class="comment-actions">
<span class="yt-uix-button-group"><span ><button type="button" class="start comment-action-vote-up comment-action yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" onclick=";return false;" title="Vote Up" data-action="vote-up" data-tooltip-show-delay="300" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-comment-vote-up" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Vote Up"><span class="yt-uix-button-valign"></span></span></button></span><span ><button type="button" class="end comment-action-vote-down comment-action yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" onclick=";return false;" title="Vote Down" data-action="vote-down" data-tooltip-show-delay="300" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-comment-vote-down" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Vote Down"><span class="yt-uix-button-valign"></span></span></button></span></span><span class="yt-uix-button-group"><button type="button" class="start comment-action yt-uix-button yt-uix-button-default" onclick=";return false;" data-action="reply" role="button"><span class="yt-uix-button-content">Reply </span></button><button type="button" class="flip end yt-uix-button yt-uix-button-default yt-uix-button-empty" onclick=";return false;" data-button-has-sibling-menu="true" role="button" aria-pressed="false" aria-expanded="false" aria-haspopup="true" aria-activedescendant=""><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><div class=" yt-uix-button-menu yt-uix-button-menu-default" style="display: none;"><ul><li class="comment-action-remove comment-action" data-action="remove"><span class="yt-uix-button-menu-item">Remove</span></li><li class="comment-action" data-action="flag"><span class="yt-uix-button-menu-item">Flag for spam</span></li><li class="comment-action-block comment-action" data-action="block"><span class="yt-uix-button-menu-item">Block User</span></li><li class="comment-action-unblock comment-action" data-action="unblock"><span class="yt-uix-button-menu-item">Unblock User</span></li></ul></div></button></span>  </div>

  </div>

    </div>
  </li>
<?php endforeach; ?>
  </ul>

  </div>

          <div class="comments-section" >
      <h4>
          <strong>All Comments</strong> (<?php echo $commentsCount ?>)

        <a class="comments-section-see-all" href="/all_comments?v=<?php echo $video_id ?>">
see all
        </a>
  </h4>


          <?php if (!empty($ytLoggedIn)): ?>
        <div class="comments-post-container clearfix">
          <form class="comments-post" method="post" action="/comment_servlet?add_comment=1">
    <div class="yt-alert yt-alert-default yt-alert-error hid comments-post-message">  <div class="yt-alert-icon">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon">
  </div>
<div class="yt-alert-buttons"></div><div class="yt-alert-content" role="alert"></div></div>

    <input type="hidden" name="session_token" value="<?php echo yt_session_token() ?>">
    <input type="hidden" name="video_id" value="<?php echo htmlspecialchars($video_id) ?>">


    <input type="hidden" name="form_id" value="">
    <input type="hidden" name="source" value="w">
    <input type="hidden" value="" name="reply_parent_id">

<a href="<?php echo htmlspecialchars($ytUserChannel ?? '/') ?>" class="yt-user-photo comments-post-profile"><span class="video-thumb ux-thumb yt-thumb-square-46 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="<?php echo htmlspecialchars($ytUserAvatar ?? '/dynamic/pfp/default.png') ?>" alt="<?php echo htmlspecialchars($ytUserName ?? '') ?>" width="46" onerror="this.onerror=null;this.src='/dynamic/pfp/default.png'"><span class="vertical-align"></span></span></span></span></a><div class="comments-textarea-container" onclick="yt.www.comments.initForm(this, true, false);"><img src="/yts/img/pixel-vfl3z5WfW.gif" alt="" class="comments-textarea-tip"><label class="comments-textarea-label" data-upsell="comment">Respond to this video...</label>  <div class="yt-uix-form-input-fluid yt-grid-fluid ">
      <textarea id="" class="yt-uix-form-textarea comments-textarea" onfocus="yt.www.comments.initForm(this, false, false);" data-upsell="comment" name="comment"></textarea>

  </div>
</div>
    <p class="comments-remaining" data-max-count="500">
<span class="comments-remaining-count" data-max-count="500"></span> characters remaining
    </p>
    <p class="comments-threshold-countdown hid">
<span class="comments-threshold-count"></span> seconds remaining before you can post
    </p>
    <p class="comments-post-buttons">
<button type="submit" class="comments-post yt-uix-button yt-uix-button-default" onclick=";return true;" role="button"><span class="yt-uix-button-content">Post </span></button>    </p>
  </form>

    </div>
      <?php else: ?>
          <div class="comments-post-container clearfix">
        <div class="comments-post-alert">
          <a href="/ServiceLogin.php?continue=<?php echo rawurlencode('/watch?v=' . $video_id); ?>">Sign In</a> or <a href="/signup?next=%2Fwatch%3Fv%3D<?php echo $video_id ?>">Sign Up</a><span class="comments-post-form-rollover-text"> now to post a comment!</span>

        </div>
    </div>
      <?php endif; ?>


        <ul class="comment-list" >
      
<?php foreach ($videoComments as $comment): ?>

  <li class="comment yt-tile-default"
    data-author-id="<?php echo htmlspecialchars($comment['authorId'] ?? '') ?>"
    data-id="<?php echo htmlspecialchars($comment['id'] ?? '') ?>"
    >

    <div class="comment-body">
      

  <div class="content-container">
    <div class="content">

          <div class="comment-text" dir="ltr">
            <p><?php echo htmlspecialchars($comment['text'] ?? '') ?></p>

          </div>

        <p class="metadata">
          <span class="author ">
            <a href="<?php echo htmlspecialchars($comment['authorUrl'] ?? '') ?>" class="yt-uix-sessionlink yt-user-name " data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" dir="ltr"><?php echo htmlspecialchars($comment['author'] ?? '') ?></a>
          </span>
            <span class="time" dir="ltr">
<?php if (!empty($comment['replyTo'])): ?>
in reply to <a href="<?php echo htmlspecialchars($comment['replyToUrl'] ?? '') ?>" class="yt-uix-sessionlink yt-user-name " data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" dir="ltr"><?php echo htmlspecialchars($comment['replyTo']) ?></a>
                <a href="#" class="comment-action comment-action-showparent" onclick="return false;" data-action="show-parent">(Show the comment)</a>
<?php endif; ?>
              <a dir="ltr" href="/comment?lc=<?php echo htmlspecialchars($comment['id'] ?? '') ?>">
                <?php echo !empty($comment['date']) ? timeAgo($comment['date']) : '' ?>
              </a>
            </span>
        </p>

    </div>


      
  <div class="comment-actions">
<span class="yt-uix-button-group"><span ><button type="button" class="start comment-action-vote-up comment-action yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" onclick=";return false;" title="Vote Up" data-action="vote-up" data-tooltip-show-delay="300" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-comment-vote-up" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Vote Up"><span class="yt-uix-button-valign"></span></span></button></span><span ><button type="button" class="end comment-action-vote-down comment-action yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" onclick=";return false;" title="Vote Down" data-action="vote-down" data-tooltip-show-delay="300" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-comment-vote-down" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Vote Down"><span class="yt-uix-button-valign"></span></span></button></span></span><span class="yt-uix-button-group"><button type="button" class="start comment-action yt-uix-button yt-uix-button-default" onclick=";return false;" data-action="reply" role="button"><span class="yt-uix-button-content">Reply </span></button><button type="button" class="flip end yt-uix-button yt-uix-button-default yt-uix-button-empty" onclick=";return false;" data-button-has-sibling-menu="true" role="button" aria-pressed="false" aria-expanded="false" aria-haspopup="true" aria-activedescendant=""><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><div class=" yt-uix-button-menu yt-uix-button-menu-default" style="display: none;"><ul><li class="comment-action-remove comment-action" data-action="remove"><span class="yt-uix-button-menu-item">Remove</span></li><li class="comment-action" data-action="flag"><span class="yt-uix-button-menu-item">Flag for spam</span></li><li class="comment-action-block comment-action" data-action="block"><span class="yt-uix-button-menu-item">Block User</span></li><li class="comment-action-unblock comment-action" data-action="unblock"><span class="yt-uix-button-menu-item">Unblock User</span></li></ul></div></button></span>  </div>

  </div>

    </div>
  </li>
<?php endforeach; ?>

  </ul>

  </div>




          <div class="comments-section">
      <div class="comments-pagination" data-ajax-enabled="true">
          

    <div class="yt-uix-pager" role="navigation">

          
<a href="/all_comments?v=<?php echo $video_id ?>&amp;page=1" class="yt-uix-button  yt-uix-pager-button yt-uix-button-toggled yt-uix-sessionlink yt-uix-button-default" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" data-page="1" aria-label="Go to page 1"><span class="yt-uix-button-content">1</span></a>
          
<a href="/all_comments?v=<?php echo $video_id ?>&amp;page=2" class="yt-uix-button  yt-uix-pager-button yt-uix-sessionlink yt-uix-button-default" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" data-page="2" aria-label="Go to page 2"><span class="yt-uix-button-content">2</span></a>
          
<a href="/all_comments?v=<?php echo $video_id ?>&amp;page=3" class="yt-uix-button  yt-uix-pager-button yt-uix-sessionlink yt-uix-button-default" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" data-page="3" aria-label="Go to page 3"><span class="yt-uix-button-content">3</span></a>
          
<a href="/all_comments?v=<?php echo $video_id ?>&amp;page=4" class="yt-uix-button  yt-uix-pager-button yt-uix-sessionlink yt-uix-button-default" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" data-page="4" aria-label="Go to page 4"><span class="yt-uix-button-content">4</span></a>
          
<a href="/all_comments?v=<?php echo $video_id ?>&amp;page=5" class="yt-uix-button  yt-uix-pager-button yt-uix-sessionlink yt-uix-button-default" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" data-page="5" aria-label="Go to page 5"><span class="yt-uix-button-content">5</span></a>
          
<a href="/all_comments?v=<?php echo $video_id ?>&amp;page=6" class="yt-uix-button  yt-uix-pager-button yt-uix-sessionlink yt-uix-button-default" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" data-page="6" aria-label="Go to page 6"><span class="yt-uix-button-content">6</span></a>
          
<a href="/all_comments?v=<?php echo $video_id ?>&amp;page=7" class="yt-uix-button  yt-uix-pager-button yt-uix-sessionlink yt-uix-button-default" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" data-page="7" aria-label="Go to page 7"><span class="yt-uix-button-content">7</span></a>

        
<a href="/all_comments?v=<?php echo $video_id ?>&amp;page=2" class="yt-uix-button  yt-uix-pager-button yt-uix-sessionlink yt-uix-button-default" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" data-page="2"><span class="yt-uix-button-content">Next »</span></a>
    </div>

      </div>
  </div>



      <ul>
    <li class="hid" id="parent-comment-loading"> Loading comment...</li>
  </ul>

    <div id="comments-loading" class="hid">Loading...</div>
  </div>
      <?php endif; ?>



  </div>

      </div>
 <div id="watch-sidebar">
        

      <div class="watch-sidebar-section">
        <ul id="watch-related" class="video-list watch-sidebar-body">
<?php foreach ($relatedVideos as $rel): ?>
            <li class="video-list-item">
              <a href="/watch?v=<?php echo htmlspecialchars($rel['id']) ?>" class="related-video yt-uix-contextlink yt-uix-sessionlink" data-sessionlink="feature=related"><span class="ux-thumb-wrap contains-addto "><span class="video-thumb ux-thumb yt-thumb-default-120 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="/yts/img/pixel-vfl3z5WfW.gif" alt="<?php echo htmlspecialchars($rel['title']) ?>" data-thumb="<?php echo htmlspecialchars($rel['thumbnail']) ?>" width="120" ><span class="vertical-align"></span></span></span></span><?php if (trim((string)($rel['duration'] ?? '')) !== ''): ?><span class="video-time"><?php echo htmlspecialchars($rel['duration']) ?></span><?php endif; ?>
  <button onclick=";return false;" title="Watch Later" type="button" class="addto-button video-actions spf-nolink addto-watch-later-button-sign-in yt-uix-button yt-uix-button-default yt-uix-button-short yt-uix-tooltip" data-button-menu-id="shared-addto-watch-later-login" data-video-ids="<?php echo htmlspecialchars($rel['id']) ?>" role="button"><span class="yt-uix-button-content">  <img src="/yts/img/pixel-vfl3z5WfW.gif" alt="Watch Later">
 </span><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""></button>
</span><span dir="ltr" class="title" title="<?php echo htmlspecialchars($rel['title']) ?>"><?php echo htmlspecialchars($rel['title']) ?></span><span class="stat attribution">by <span class="yt-user-name " dir="ltr"><?php echo htmlspecialchars($rel['author']) ?></span></span><span class="stat view-count"><?php
    if (function_exists('format_view_count')) {
        echo htmlspecialchars(format_view_count($rel['views'] ?? ''));
    } else {
        $n = (int)preg_replace('/\D/', '', (string)($rel['views'] ?? ''));
        if ($n <= 0)      echo 'No views';
        elseif ($n === 1) echo '1 view';
        else              echo number_format($n, 0, '.', ',') . ' views';
    }
?></span>
              </a>
            </li>
<?php endforeach; ?>
        </ul>
          <ul id="watch-more-related" class="video-list hid">
            <li id="watch-more-related-loading">
Loading more suggestions...
            </li>
          </ul>
          <div class="watch-sidebar-foot">
            <p class="content">
              <button type="button" id="watch-more-related-button" onclick=";return false;" class=" yt-uix-button yt-uix-button-default" data-button-action="yt.www.watch.watch5.handleLoadMoreRelated" role="button"><span class="yt-uix-button-content">Load more suggestions </span></button>
            </p>
          </div>
      </div>

            <span class="yt-vertical-rule-main"></span>
    <span class="yt-vertical-rule-corner-top"></span>
    <span class="yt-vertical-rule-corner-bottom"></span>

      </div>
      <div class="clear"></div>
    </div>
      <div style="visibility: hidden; height: 0px; padding: 0px; overflow: hidden;">

  </div>

  </div>
  <!-- end watch-main-container -->
</div>

    </div>
    <!-- end content -->
  </div>

<?php require_once ($_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php'); ?>
    



  <div id="playlist-bar" class="<?php echo !empty($watchPlaylist) ? '' : 'hid passive editable' ?>" data-video-url="/watch?v=&amp;playnext=1&amp;list=<?php echo !empty($watchPlaylist) ? htmlspecialchars($watchPlaylist['id']) : 'QL' ?>" data-list-id="<?php echo !empty($watchPlaylist) ? htmlspecialchars($watchPlaylist['id']) : '' ?>" data-list-type="<?php echo !empty($watchPlaylist) ? 'PL' : 'QL' ?>">
    <div id="playlist-bar-bar-container">
      <div id="playlist-bar-bar">
        <div class="yt-alert yt-alert-naked yt-alert-success hid " id="playlist-bar-notifications">  <div class="yt-alert-icon">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon">
  </div>
<div class="yt-alert-content" role="alert"></div></div>
<span id="playlist-bar-info"><span class="playlist-bar-active playlist-bar-group"><button onclick=";return false;" title="Previous video" type="button" id="playlist-bar-prev-button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty"  role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-prev" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Previous video"><span class="yt-uix-button-valign"></span></span></button><span class="playlist-bar-count"><span class="playing-index"><?php echo (int)($watchPlaylist['index'] ?? 0) ?></span> / <span class="item-count"><?php echo (int)($watchPlaylist['count'] ?? 0) ?></span></span><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-button-empty" onclick=";return false;" id="playlist-bar-next-button"  role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-next" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="yt-uix-button-valign"></span></span></button></span><span class="playlist-bar-active playlist-bar-group"><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-button-empty" onclick=";return false;" id="playlist-bar-autoplay-button" data-button-toggle="true" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-autoplay" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="yt-uix-button-valign"></span></span></button><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-button-empty" onclick=";return false;" id="playlist-bar-shuffle-button" data-button-toggle="true" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-shuffle" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="yt-uix-button-valign"></span></span></button></span><span class="playlist-bar-passive playlist-bar-group"><button onclick=";return false;" title="Play videos" type="button" id="playlist-bar-play-button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty"  role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-play" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Play videos"><span class="yt-uix-button-valign"></span></span></button><span class="playlist-bar-count"><span class="item-count"><?php echo (int)($watchPlaylist['count'] ?? 0) ?></span></span></span><span id="playlist-bar-title" class="yt-uix-button-group"><span class="playlist-title"><?php echo !empty($watchPlaylist) ? htmlspecialchars($watchPlaylist['title']) : 'Unsaved Playlist' ?></span></span></span>
        <a id="playlist-bar-lists-back" href="#">
Return to active list
        </a>

<span id="playlist-bar-controls"><span class="playlist-bar-group"><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-text yt-uix-button-empty" onclick=";return false;" id="playlist-bar-toggle-button"  role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-toggle" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="yt-uix-button-valign"></span></span></button></span><span class="playlist-bar-group"><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked yt-uix-button-reverse flip yt-uix-button yt-uix-button-text" onclick=";return false;" data-button-menu-id="playlist-bar-options-menu" data-button-has-sibling-menu="true" role="button"><span class="yt-uix-button-content">Options </span><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""></button></span></span>      </div>
    </div>

<div id="playlist-bar-tray-container"><div id="playlist-bar-tray" class="yt-uix-slider yt-uix-slider-fluid"><button class="yt-uix-button playlist-bar-tray-button yt-uix-button-default yt-uix-slider-prev" onclick="return false;"><img class="yt-uix-slider-prev-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Previous video"></button><button class="yt-uix-button playlist-bar-tray-button yt-uix-button-default yt-uix-slider-next" onclick="return false;"><img class="yt-uix-slider-next-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Next video"></button><div class="yt-uix-slider-body"><div id="playlist-bar-tray-content" class="yt-uix-slider-slide"><ol class="video-list"><?php if (!empty($watchPlaylist)): foreach ($watchPlaylist['items'] as $plIt): ?><li class="playlist-bar-item yt-uix-slider-slide-unit<?php echo $plIt['selected'] ? ' playlist-bar-item-playing' : '' ?>" data-video-id="<?php echo htmlspecialchars($plIt['id']) ?>"><a href="/watch?v=<?php echo htmlspecialchars($plIt['id']) ?>&amp;list=<?php echo htmlspecialchars($watchPlaylist['id']) ?>&amp;index=<?php echo (int)$plIt['position'] ?>" title="<?php echo htmlspecialchars($plIt['title']) ?>" class="yt-uix-sessionlink"><span class="video-thumb ux-thumb yt-thumb-default-106 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="//i.ytimg.com/vi/<?php echo htmlspecialchars($plIt['id']) ?>/default.jpg" alt="<?php echo htmlspecialchars($plIt['title']) ?>" width="106"><span class="vertical-align"></span></span></span></span><span class="screen"></span><span class="count"><strong><?php echo (int)$plIt['position'] ?></strong></span><span class="play"><img src="/yts/img/pixel-vfl3z5WfW.gif"></span><span class="now-playing">Now playing</span><span dir="ltr" class="title"><span><?php echo htmlspecialchars($plIt['title']) ?>  <span class="uploader">by <?php echo htmlspecialchars($plIt['author']) ?></span>
</span></span></a></li><?php endforeach; endif; ?></ol><ol id="playlist-bar-help"<?php echo !empty($watchPlaylist) ? ' class="hid"' : '' ?>><li class="empty playlist-bar-help-message">Your queue is empty. Add videos to your queue using this button: <img src="/yts/img/pixel-vfl3z5WfW.gif" class="addto-button-help"><br> or <a href="https://accounts.google.com/ServiceLogin?passive=true&amp;continue=http%3A%2F%2Fwww.youtube.com%2Fsignin%3Faction_handle_signin%3Dtrue%26feature%3Dplaylist%26hl%3Den_US%26next%3D%252Fwatch%253Fv%253D<?php echo $video_id ?>%26nomobiletemp%3D1&amp;uilel=3&amp;hl=en_US&amp;service=youtube">sign in</a> to load a different list.</li></ol></div><div class="yt-uix-slider-shade-left"></div><div class="yt-uix-slider-shade-right"></div></div></div><div id="playlist-bar-save"></div><div id="playlist-bar-lists" class="dark-lolz"></div><div id="playlist-bar-loading"><img src="/yts/img/pixel-vfl3z5WfW.gif" alt="Loading..."><span id="playlist-bar-loading-message">Loading...</span><span id="playlist-bar-saving-message" class="hid">Saving...</span></div><div id="playlist-bar-template" style="display: none;" data-video-thumb-url="//i4.ytimg.com/vi/__video_encrypted_id__/default.jpg"><!--<li class="playlist-bar-item yt-uix-slider-slide-unit __classes__" data-video-id="__video_encrypted_id__"><a href="__video_url__" title="__video_title__" class="yt-uix-sessionlink" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D&amp;feature=BFa"><span class="video-thumb ux-thumb yt-thumb-default-106 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="/yts/img/pixel-vfl3z5WfW.gif" alt="__video_title__" data-thumb-manual="true" data-thumb="__video_thumb_url__" width="106" ><span class="vertical-align"></span></span></span></span><span class="screen"></span><span class="count"><strong>__list_position__</strong></span><span class="play"><img src="/yts/img/pixel-vfl3z5WfW.gif"></span><span class="yt-uix-button yt-uix-button-default delete"><img class="yt-uix-button-icon-playlist-bar-delete" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Delete"></span><span class="now-playing">Now playing</span><span dir="ltr" class="title"><span>__video_title__  <span class="uploader">by __video_display_name__</span>
</span></span><span class="dragger"></span></a></li>--></div><div id="playlist-bar-next-up-template" style="display: none;"><!--<div class="playlist-bar-next-thumb"><span class="video-thumb ux-thumb yt-thumb-default-74 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="//i4.ytimg.com/vi/__video_encrypted_id__/default.jpg" alt="Thumbnail" width="74" ><span class="vertical-align"></span></span></span></span></div>--></div></div>      <div id="playlist-bar-options-menu" class="hid">

    <div id="playlist-bar-extras-menu">
        <ul>
      <li><span class="yt-uix-button-menu-item" data-action="clear">
Clear all videos from this list
      </span></li>
  </ul>

    </div>

    <ul>
      <li><span class="yt-uix-button-menu-item" onclick="window.location.href=&#39;//support.google.com/youtube/bin/answer.py?answer=146749&amp;hl=en-US&#39;">Learn more</span></li>
    </ul>
  </div>

  </div>


  
    <div id="shared-addto-watch-later-login" class="hid">
      <a href="https://accounts.google.com/ServiceLogin?passive=true&continue=http%3A%2F%2Fwww.youtube.com%2Fsignin%3Faction_handle_signin%3Dtrue%26feature%3Dplaylist%26hl%3Den_US%26next%3D%252Fwatch%253Fv%253D<?php echo $video_id ?>%26nomobiletemp%3D1&uilel=3&hl=en_US&service=youtube" class="sign-in-link">Sign in</a> to add this to a playlist

    </div>

  <div id="shared-addto-menu" style="display: none;" class="hid<?php echo empty($ytLoggedIn) ? ' sign-in' : ''; ?>">
      <div class="addto-menu">
        <div id="addto-list-panel" class="menu-panel active-panel">
<?php if (empty($ytLoggedIn)): ?>
        <span class="yt-uix-button-menu-item yt-uix-tooltip sign-in" data-possible-tooltip="" data-tooltip-show-delay="750"><a href="https://accounts.google.com/ServiceLogin?passive=true&amp;continue=http%3A%2F%2Fwww.youtube.com%2Fsignin%3Faction_handle_signin%3Dtrue%26feature%3Dplaylist%26hl%3Den_US%26next%3D%252Fwatch%253Fv%253D<?php echo htmlspecialchars($video_id) ?>%26nomobiletemp%3D1&amp;uilel=3&amp;hl=en_US&amp;service=youtube" class="sign-in-link">Sign in</a> to add this to a playlist
</span>
<?php else:
  // Cosmic Panda 2012 Add to menu — точная разметка
  $pixel = '/yts/img/pixel-vfl3z5WfW.gif';
?>
<style type="text/css">
/* ── Add to (Cosmic Panda, 2012) ───────────────────────────────────────────── */
#shared-addto-menu {
  background: #fff !important;
  border: 1px solid #bcbcbc !important;
  border-bottom-color: #9a9a9a !important;
  -webkit-box-shadow: 0 2px 4px rgba(0,0,0,.2);
  box-shadow: 0 2px 4px rgba(0,0,0,.2);
  width: 210px;
  height: auto !important;
  min-height: 0 !important;
  max-height: none !important;
  padding: 0 !important;
  margin: 0 !important;
  font: 12px Arial, Helvetica, sans-serif;
  color: #333 !important;
  line-height: normal;
  overflow: visible !important;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
#shared-addto-menu .addto-menu {
  height: auto !important;
  min-height: 0 !important;
  padding: 0 !important;
  margin: 0 !important;
  background: #fff;
}
/* показываем только активную панель */
#shared-addto-menu .menu-panel {
  display: none !important;
  height: auto !important;
  min-height: 0 !important;
  padding: 0;
  margin: 0;
}
#shared-addto-menu .menu-panel.active-panel { display: block !important; }
#shared-addto-menu ul { list-style: none; margin: 0; padding: 0; }
#shared-addto-menu li { margin: 0; padding: 0; }

/* строки */
#shared-addto-menu .yt-uix-button-menu-item {
  display: block;
  padding: 5px 10px;
  margin: 0;
  cursor: pointer;
  color: #333 !important;
  font: 12px Arial, Helvetica, sans-serif;
  text-decoration: none !important;
  white-space: nowrap;
  background: transparent;
  border: 0;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
#shared-addto-menu .yt-uix-button-menu-item:hover,
#shared-addto-menu .yt-uix-button-menu-item.addto-hover {
  background: #555;
  color: #fff !important;
}

/* Watch Later */
#shared-addto-menu .addto-watch-later-row {
  padding: 8px 10px;
  font-weight: bold;
  color: #555 !important;
  border-bottom: 1px solid #e5e5e5;
}
#shared-addto-menu .addto-watch-later-row:hover,
#shared-addto-menu .addto-watch-later-row.addto-hover { color: #fff !important; }

/* «Add to:» */
#shared-addto-menu .addto-section-title {
  margin: 0;
  padding: 7px 10px 3px;
  font: 11px Arial, Helvetica, sans-serif;
  font-weight: normal;
  color: #999 !important;
  background: #fff;
  border: 0;
}

/* список плейлистов: ~4 строки, дальше скролл со стрелками */
#shared-addto-menu ul.playlist-list {
  max-height: 92px;
  overflow-x: hidden;
  overflow-y: auto;
  margin: 0 0 4px;
  scrollbar-width: thin;
}
#shared-addto-menu ul.playlist-list::-webkit-scrollbar { width: 15px; }
#shared-addto-menu ul.playlist-list::-webkit-scrollbar-track {
  background: #f4f4f4;
  border-left: 1px solid #e3e3e3;
}
#shared-addto-menu ul.playlist-list::-webkit-scrollbar-thumb {
  background: #d4d4d4;
  border: 1px solid #b9b9b9;
  border-radius: 2px;
}
#shared-addto-menu ul.playlist-list::-webkit-scrollbar-thumb:hover { background: #c4c4c4; }
#shared-addto-menu ul.playlist-list::-webkit-scrollbar-button:single-button {
  display: block;
  height: 14px;
  background-color: #f4f4f4;
  background-repeat: no-repeat;
  background-position: center;
}
#shared-addto-menu ul.playlist-list::-webkit-scrollbar-button:single-button:vertical:decrement {
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='7' height='4'%3E%3Cpath fill='%23777' d='M0 4l3.5-4L7 4z'/%3E%3C/svg%3E");
}
#shared-addto-menu ul.playlist-list::-webkit-scrollbar-button:single-button:vertical:increment {
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='7' height='4'%3E%3Cpath fill='%23777' d='M0 0l3.5 4L7 0z'/%3E%3C/svg%3E");
}

#shared-addto-menu .playlist-item .yt-uix-button-menu-item {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  padding: 3px 8px 3px 10px;
  line-height: 18px;
}
#shared-addto-menu .playlist-name {
  -webkit-box-flex: 0;
  -ms-flex: 0 1 auto;
  flex: 0 1 auto;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: inherit;
}
#shared-addto-menu .playlist-count {
  -webkit-box-flex: 0;
  -ms-flex: 0 0 auto;
  flex: 0 0 auto;
  padding-left: 4px;
  color: #999;
}
#shared-addto-menu .yt-uix-button-menu-item:hover .playlist-count,
#shared-addto-menu .yt-uix-button-menu-item.addto-hover .playlist-count { color: #ccc; }
#shared-addto-menu .playlist-spacer { -webkit-box-flex: 1; -ms-flex: 1 1 auto; flex: 1 1 auto; min-width: 6px; }

/* замок у приватных */
#shared-addto-menu .privacy-icon {
  -webkit-box-flex: 0;
  -ms-flex: 0 0 auto;
  flex: 0 0 auto;
  width: 11px;
  height: 13px;
  margin-left: 6px;
  background: transparent url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='11' height='13' viewBox='0 0 11 13'%3E%3Cpath fill='%23999' d='M2.5 5.5V4a3 3 0 0 1 6 0v1.5h1V4a4 4 0 0 0-8 0v1.5h1zm-1 0h8v7H1.5v-7zm1.5 2v3h5v-3h-5z'/%3E%3C/svg%3E") no-repeat center;
  background-size: 11px 13px;
  display: inline-block;
  text-indent: -9999px;
  overflow: hidden;
}
/* галочка «видео уже в плейлисте» */
#shared-addto-menu .addto-check {
  -webkit-box-flex: 0;
  -ms-flex: 0 0 auto;
  flex: 0 0 auto;
  display: none;
  width: 4px;
  height: 8px;
  margin: 0 3px 2px 8px;
  border: solid #3e9a2c;
  border-width: 0 2px 2px 0;
  -webkit-transform: rotate(45deg);
  transform: rotate(45deg);
}
#shared-addto-menu .yt-uix-button-menu-item[data-in-playlist="1"] .addto-check { display: inline-block; }
#shared-addto-menu .yt-uix-button-menu-item:hover .addto-check,
#shared-addto-menu .yt-uix-button-menu-item.addto-hover .addto-check { border-color: #9be28c; }
#shared-addto-menu .yt-uix-button-menu-item.addto-busy { opacity: .55; cursor: default; }

/* Add to new playlist */
#shared-addto-menu .create-playlist-item {
  border-top: 1px solid #e5e5e5;
  padding: 8px 10px;
  color: #333 !important;
  background: #fff;
}
#shared-addto-menu .create-playlist-item:hover,
#shared-addto-menu .create-playlist-item.addto-hover { background: #555; color: #fff !important; }
#shared-addto-menu .playlist-loading .yt-uix-button-menu-item,
#shared-addto-menu .playlist-message .yt-uix-button-menu-item { color: #999 !important; cursor: default; }
#shared-addto-menu .playlist-loading .yt-uix-button-menu-item:hover,
#shared-addto-menu .playlist-message .yt-uix-button-menu-item:hover { background: transparent; color: #999 !important; }

/* панель результата: «Added to playlist: X» + заметка */
#shared-addto-menu #addto-result-panel,
#shared-addto-menu #addto-create-panel,
#shared-addto-menu #addto-error-panel { position: relative; padding: 14px 14px 14px 12px; }
#shared-addto-menu .addto-close {
  position: absolute;
  top: 5px;
  right: 8px;
  width: 14px;
  height: 14px;
  line-height: 14px;
  text-align: center;
  font: bold 15px Arial, Helvetica, sans-serif;
  color: #999;
  cursor: pointer;
}
#shared-addto-menu .addto-close:hover { color: #333; }
#shared-addto-menu .addto-result-head { padding-right: 14px; min-height: 20px; }
#shared-addto-menu .addto-ok-icon {
  display: inline-block;
  vertical-align: middle;
  width: 18px;
  height: 18px;
  border-radius: 2px;
  background: #4aa53a;
  position: relative;
}
#shared-addto-menu .addto-ok-icon::after {
  content: "";
  position: absolute;
  left: 6px;
  top: 2px;
  width: 4px;
  height: 9px;
  border: solid #fff;
  border-width: 0 2px 2px 0;
  -webkit-transform: rotate(45deg);
  transform: rotate(45deg);
}
#shared-addto-menu .addto-result-text { display: inline-block; vertical-align: middle; margin-left: 8px; max-width: 150px; color: #999; line-height: 15px; }
#shared-addto-menu .addto-title { font-weight: bold; color: #333; }
#shared-addto-menu .addto-note-wrap { margin-top: 10px; }
#shared-addto-menu .addto-note-box {
  position: relative;
  height: 52px;
  background: #fff;
  border: 1px solid #ccc;
  border-top-color: #b5b5b5;
  -webkit-box-shadow: inset 0 1px 2px rgba(0,0,0,.1);
  box-shadow: inset 0 1px 2px rgba(0,0,0,.1);
}
#shared-addto-menu .addto-note-box textarea {
  position: relative;
  z-index: 2;
  display: block;
  width: 100%;
  height: 100%;
  margin: 0;
  padding: 5px 6px;
  border: 0;
  outline: 0;
  resize: none;
  background: transparent;
  color: #333;
  font: 12px Arial, Helvetica, sans-serif;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
#shared-addto-menu .addto-note-label {
  position: absolute;
  z-index: 1;
  left: 7px;
  top: 5px;
  color: #999;
  pointer-events: none;
}
#shared-addto-menu .addto-note-label.hid-label { display: none; }
#shared-addto-menu .addto-note-counter { display: inline-block; margin-top: 4px; color: #666; font-size: 11px; }
#shared-addto-menu .addto-btn {
  height: 24px;
  padding: 0 12px;
  margin: 0;
  border: 1px solid #c6c6c6;
  border-radius: 2px;
  background: -webkit-linear-gradient(top, #fdfdfd, #ececec);
  background: linear-gradient(to bottom, #fdfdfd, #ececec);
  color: #333;
  font: bold 11px Arial, Helvetica, sans-serif;
  cursor: pointer;
}
#shared-addto-menu .addto-btn:hover:not([disabled]) { border-color: #a9a9a9; }
#shared-addto-menu .addto-btn[disabled] { opacity: .55; color: #999; cursor: default; }
#shared-addto-menu .addto-btn-primary:not([disabled]) { background: -webkit-linear-gradient(top, #6a9bf0, #4a7fe0); background: linear-gradient(to bottom, #6a9bf0, #4a7fe0); border-color: #3a67bf; color: #fff; }
#shared-addto-menu .addto-note-save { float: right; margin-top: 8px; }
#shared-addto-menu .addto-note-status { clear: both; padding-top: 4px; color: #999; font-size: 11px; min-height: 0; }
#shared-addto-menu .addto-note-status.error { color: #c00; }
#shared-addto-menu .addto-note-wrap:after { content: ""; display: block; clear: both; }

/* создание плейлиста */
#shared-addto-menu .addto-create-title { margin: 0 0 8px; font: bold 12px Arial, Helvetica, sans-serif; color: #333; }
#shared-addto-menu .addto-create-input,
#shared-addto-menu .addto-create-privacy {
  display: block;
  width: 100%;
  margin: 0 0 8px;
  padding: 4px 5px;
  border: 1px solid #ccc;
  border-top-color: #b5b5b5;
  background: #fff;
  color: #333;
  font: 12px Arial, Helvetica, sans-serif;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
#shared-addto-menu .addto-create-buttons { text-align: right; }
#shared-addto-menu .addto-create-buttons .addto-btn { margin-left: 4px; }
#shared-addto-menu .addto-create-error { color: #c00; font-size: 11px; margin: -2px 0 6px; }

/* ошибка */
#shared-addto-menu #addto-error-panel .error-details { display: block; color: #c00; padding-right: 14px; }
#shared-addto-menu #addto-error-panel .show-menu-link { display: inline-block; margin-top: 8px; color: #167ac6; cursor: pointer; }
#shared-addto-menu #addto-error-panel .show-menu-link:hover { text-decoration: underline; }
</style>
  <div class="playlists">
    <ul class="addto-wl-list">
      <li><span class="yt-uix-button-menu-item addto-watch-later-row" onclick=";return false;" data-list-id="WL" data-list-name="Watch Later">Watch Later</span></li>
    </ul>
    <h3 class="addto-section-title">Add to:</h3>
    <ul class="playlist-list" id="addto-playlist-list">
      <li class="playlist-item playlist-loading" id="addto-playlists-loading">
        <span class="yt-uix-button-menu-item">Loading...</span>
      </li>
    </ul>
    <span class="yt-uix-button-menu-item create-playlist-item" onclick=";return false;" data-action="create-playlist">Add to new playlist</span>
  </div>
<?php endif; ?>

  </div>
  <div id="addto-result-panel" class="menu-panel">
    <span class="addto-close" role="button" title="Close">&times;</span>
    <div class="addto-result-head">
      <span class="addto-ok-icon"></span><span class="addto-result-text"><span class="addto-result-label">Added to playlist:</span> <span class="addto-title"></span></span>
    </div>
    <div class="addto-note-wrap" id="addto-note-wrap">
      <div class="addto-note-box">
        <textarea id="addto-note" maxlength="150"></textarea>
        <label for="addto-note" class="addto-note-label">Add an optional note</label>
      </div>
      <span class="addto-note-counter" id="addto-note-counter">150</span>
      <button type="button" class="addto-btn addto-note-save" id="addto-note-save" disabled="disabled">Add note</button>
      <div class="addto-note-status" id="addto-note-status"></div>
    </div>
  </div>
  <div id="addto-create-panel" class="menu-panel">
    <span class="addto-close" role="button" title="Close">&times;</span>
    <h4 class="addto-create-title">Add to new playlist</h4>
    <input type="text" id="addto-create-name" class="addto-create-input" maxlength="150" placeholder="Playlist name" autocomplete="off">
    <select id="addto-create-privacy" class="addto-create-privacy">
      <option value="PRIVATE">Private</option>
      <option value="UNLISTED">Unlisted</option>
      <option value="PUBLIC">Public</option>
    </select>
    <div class="addto-create-error" id="addto-create-error" style="display:none"></div>
    <div class="addto-create-buttons">
      <button type="button" class="addto-btn" id="addto-create-cancel">Cancel</button>
      <button type="button" class="addto-btn addto-btn-primary" id="addto-create-submit" disabled="disabled">Create playlist</button>
    </div>
  </div>
  <div id="addto-error-panel" class="menu-panel">
    <span class="addto-close" role="button" title="Close">&times;</span>
    <span class="error-details"></span>
    <a class="show-menu-link">Back to list</a>
  </div>
  </div>

  </div>


          <div class="yt-dialog hid" id="feed-privacy-lb">
    <div class="yt-dialog-base">
      <span class="yt-dialog-align"></span>
      <div class="yt-dialog-fg">
        <div class="yt-dialog-fg-content">
          <div class="yt-dialog-loading">
              <div class="yt-dialog-waiting-content">
    <div class="yt-spinner-img"></div><div class="yt-dialog-waiting-text">Loading...</div>
  </div>

          </div>
          <div class="yt-dialog-content">
              <div id="feed-privacy-dialog">
  </div>

          </div>
          <div class="yt-dialog-working">
              <div id="yt-dialog-working-overlay">
  </div>
  <div id="yt-dialog-working-bubble">
    <div class="yt-dialog-waiting-content">
      <div class="yt-spinner-img"></div><div class="yt-dialog-waiting-text">Working...</div>
    </div>
  </div>

          </div>
        </div>
      </div>
    </div>
  </div>




      </div>
    <!-- end page -->
  </div>


    
  
    <script id="js-4108856425" src="/yts/jsbin/www-core-vflegKBuo.js" data-loaded="true"></script>


  <script>
        yt.setConfig({
      'XSRF_TOKEN': '<?php echo yt_session_token() ?>',
      'XSRF_FIELD_NAME': 'session_token'
    });

    yt.setConfig('XSRF_REDIRECT_TOKEN', 'NZmAXQA4KvUInd9_8z1c3cjkjNp8MTM1NDg0NzI0OUAxMzU0NzYwODQ5');

    yt.setConfig({
      'EVENT_ID': "CJ6l17ndhLQCFeOCRAodBDLN_A==",
      'CURRENT_URL': "http:\/\/www.youtube.com\/watch?v=<?php echo $video_id ?>",
      'LOGGED_IN': <?php echo !empty($ytLoggedIn) ? 'true' : 'false' ?>,
      'SESSION_INDEX': <?php echo !empty($ytLoggedIn) ? '0' : 'null' ?>,

      'WATCH_CONTEXT_CLIENTSIDE': false,

      'FEEDBACK_LOCALE_LANGUAGE': "en",
      'FEEDBACK_LOCALE_EXTRAS': {"logged_in": false, "experiments": "922401,920704,912806,925703,925706,928001,922403,913605,913546,913556,908493,920201,911116,901451", "guide_subs": "NA", "accept_language": null}    });
  </script>


      <script>
if (window.yt.timing) {yt.timing.tick("js_head");}    </script>

      <script>
      yt.setAjaxToken('subscription_ajax', "<?php echo yt_session_token() ?>");
      yt.setAjaxToken('watch_actions_ajax', "<?php echo yt_session_token() ?>");
      yt.setAjaxToken('comment_servlet', "<?php echo yt_session_token() ?>");
      yt.setAjaxToken('playlist_bar_ajax', "<?php echo yt_session_token() ?>");
    yt.pubsub.subscribe('init', yt.www.subscriptions.SubscriptionButton.init);

    function subscribe() {
      var btn = document.getElementById('subscribe-button');
      if (!btn || btn.getAttribute('data-busy')) return;
      var channelId  = btn.getAttribute('data-subscription-value') || '';
      if (!channelId) return;
      var subscribed = /(^|\s)subscribed(\s|$)/.test(' ' + btn.className + ' ');
      var act = subscribed ? 'action_unsubscribe' : 'action_subscribe';
      var body = 'session_token=' + encodeURIComponent('<?php echo yt_session_token() ?>')
               + '&channel_id=' + encodeURIComponent(channelId)
               + '&subscription_value=' + encodeURIComponent(channelId);
      btn.setAttribute('data-busy', '1');
      var x = new XMLHttpRequest();
      x.open('POST', '/watch_actions_ajax?' + act + '=1', true);
      x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
      x.timeout = 10000;
      x.onreadystatechange = function () {
        if (x.readyState !== 4) return;
        btn.removeAttribute('data-busy');
        var ok = false;
        try {
          var xml = x.responseXML || new DOMParser().parseFromString(x.responseText || '', 'text/xml');
          var rc = xml.querySelector('return_code');
          ok = rc && parseInt(rc.textContent, 10) === 0;
        } catch (e) { ok = x.status === 200; }
        if (ok) {
          btn.className = subscribed
            ? btn.className.replace(/(^|\s)subscribed(?=\s|$)/g, ' ').replace(/\s+/g, ' ').trim()
            : (btn.className + ' subscribed').replace(/\s+/g, ' ').trim();
        }
      };
      x.send(body);
    }
  </script>
  <script>
    yt.setConfig({
        'CONVERSION_CONFIG_DICT': {"uid": "4QobU6STFB0P71PMvOGN5A", "rmktPingThreshold": 0, "rmktEnabled": false, "vid": "<?php echo $video_id ?>", "baseUrl": ""},
      'VIDEO_ID': "<?php echo $video_id ?>"    });
    yt.setAjaxToken('watch_actions_ajax', "<?php echo yt_session_token() ?>");

    if (window['gYouTubePlayerReady']) {
      yt.registerGlobal('gYouTubePlayerReady');
    }
  </script>

    <?php if($videoisLive): ?>
  <script  src="//s.ytimg.com/yt/jsbin/www-watch-livestreaming-vfltcl4g5.js" data-loaded="true"></script>

    <script>
        yt.pubsub.subscribe('init', function() {
          new yt.www.livestreaming.ConcurrentViewers(30000)
          });
    </script>
    <?php endif; ?>

  <script>
    yt = yt || {};
      yt.playerConfig = <?php echo json_encode($ytPlayerConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
      yt.setConfig({
    'EMBED_HTML_TEMPLATE': "\u003ciframe width=\"__width__\" height=\"__height__\" src=\"__url__\" frameborder=\"0\" allowfullscreen\u003e\u003c\/iframe\u003e",
    'EMBED_HTML_URL': "http:\/\/www.youtube.com\/embed\/__videoid__"
  });
    yt.setMsg('FLASH_UPGRADE', "\u003cdiv class=\"yt-alert yt-alert-default yt-alert-error  yt-alert-player\"\u003e  \u003cdiv class=\"yt-alert-icon\"\u003e\n    \u003cimg s\u0072c=\"\/yts\/img\/pixel-vfl3z5WfW.gif\" class=\"icon master-sprite\" alt=\"Alert icon\"\u003e\n  \u003c\/div\u003e\n\u003cdiv class=\"yt-alert-buttons\"\u003e\u003c\/div\u003e\u003cdiv class=\"yt-alert-content\" role=\"alert\"\u003e    \u003cspan class=\"yt-alert-vertical-trick\"\u003e\u003c\/span\u003e\n    \u003cdiv class=\"yt-alert-message\"\u003e\n            You need to upgrade your Adobe Flash Player to watch this video. \u003cbr\u003e \u003ca href=\"http:\/\/get.adobe.com\/flashplayer\/\"\u003eDownload it from Adobe.\u003c\/a\u003e\n    \u003c\/div\u003e\n\u003c\/div\u003e\u003c\/div\u003e");
  yt.setMsg('PLAYER_FALLBACK', "\u003cdiv class=\"yt-alert yt-alert-default yt-alert-error  yt-alert-player\"\u003e  \u003cdiv class=\"yt-alert-icon\"\u003e\n    \u003cimg s\u0072c=\"\/yts\/img\/pixel-vfl3z5WfW.gif\" class=\"icon master-sprite\" alt=\"Alert icon\"\u003e\n  \u003c\/div\u003e\n\u003cdiv class=\"yt-alert-buttons\"\u003e\u003c\/div\u003e\u003cdiv class=\"yt-alert-content\" role=\"alert\"\u003e    \u003cspan class=\"yt-alert-vertical-trick\"\u003e\u003c\/span\u003e\n    \u003cdiv class=\"yt-alert-message\"\u003e\n            The Adobe Flash Player or an HTML5 supported browser is required for video playback. \u003cbr\u003e \u003ca href=\"http:\/\/get.adobe.com\/flashplayer\/\"\u003eGet the latest Flash Player\u003c\/a\u003e \u003cbr\u003e \u003ca href=\"\/html5\"\u003eLearn more about upgrading to an HTML5 browser\u003c\/a\u003e\n    \u003c\/div\u003e\n\u003c\/div\u003e\u003c\/div\u003e");
  yt.setMsg('QUICKTIME_FALLBACK', "\u003cdiv class=\"yt-alert yt-alert-default yt-alert-error  yt-alert-player\"\u003e  \u003cdiv class=\"yt-alert-icon\"\u003e\n    \u003cimg s\u0072c=\"\/yts\/img\/pixel-vfl3z5WfW.gif\" class=\"icon master-sprite\" alt=\"Alert icon\"\u003e\n  \u003c\/div\u003e\n\u003cdiv class=\"yt-alert-buttons\"\u003e\u003c\/div\u003e\u003cdiv class=\"yt-alert-content\" role=\"alert\"\u003e    \u003cspan class=\"yt-alert-vertical-trick\"\u003e\u003c\/span\u003e\n    \u003cdiv class=\"yt-alert-message\"\u003e\n            The Adobe Flash Player or QuickTime is required for video playback. \u003cbr\u003e \u003ca href=\"http:\/\/get.adobe.com\/flashplayer\/\"\u003eGet the latest Flash Player\u003c\/a\u003e \u003cbr\u003e \u003ca href=\"http:\/\/www.apple.com\/quicktime\/download\/\"\u003eGet the latest version of QuickTime\u003c\/a\u003e\n    \u003c\/div\u003e\n\u003c\/div\u003e\u003c\/div\u003e");


    (function() {
      var forceUpdate = yt.www.watch.player.updateConfig(yt.playerConfig);
      var youTubePlayer = yt.player.update('watch-player', yt.playerConfig,
          forceUpdate, gYouTubePlayerReady);
      yt.setConfig({'PLAYER_REFERENCE': youTubePlayer});
    })();
  </script>


<?php if (!$videoisLive): ?> 
      <script>
    yt.pubsub.subscribe("init", function() {
      yt.net.scriptloader.load("\/yts\/jsbin\/www-watch-transcript-vflGexCWv.js", function() {
        yt.www.watch.transcript.init();
      });
    });
  </script>
<?php endif; ?> 

  <script>
    yt.setConfig({
      'SUBSCRIBE_AXC': "",

      'IS_OWNER_VIEWING': <?php echo !empty($ytIsVideoOwner) ? 'true' : 'null' ?>,
      'IS_WIDESCREEN': false,
      'PREFER_LOW_QUALITY': false,
      'ALLOW_EMBED': true,
      'ALLOW_RATINGS': true,

      'LIST_AUTO_PLAY_ON': false,
      'LIST_AUTO_PLAY_VALUE': 1,
      'SHUFFLE_VALUE': 0,
      'SHUFFLE_ENABLED': false,
      'YPC_CAN_RATE_VIDEO': true,
      'YPC_SHOW_VPPA_CONFIRM_RATING': false,

        'TTS_URL': "\/api\/timedtext?sparams=caps%2Cv%2Cexpire\u0026hl=en_US\u0026v=<?php echo $video_id ?>\u0026caps=\u0026expire=1354786049\u0026key=yttt1\u0026signature=083CBA5C29117FFD6F087D63B86A897A5726A0F1.5559FC19BA63F32148836CCF07B8B4346C709966",





      'PLAYBACK_ID': "AATQJdc1-gxnOCVY",
      'PLAY_ALL_MAX': 480    });

    yt.setMsg({
        'HTML5_SUBS_ASR': "automatic captions",
      'LOADING': "Loading...",
      'WATCH_ERROR_MESSAGE': "This feature is not available right now. Please try again later."    });


      yt.setMsg({
    'UNBLOCK_USER': "Are you sure you want to unblock this user?",
    'BLOCK_USER': "Are you sure you want to block this user?"
  });
  yt.setConfig('BLOCK_USER_AJAX_XSRF', '');


    
  yt.setConfig({
    'COMMENTS_SIGNIN_URL': "/ServiceLogin.php?continue=<?php echo rawurlencode('/watch?v=' . $video_id); ?>",
    'COMMENTS_THRESHHOLD': -5,
    'COMMENTS_PAGE_SIZE': 10,
    'COMMENTS_COUNT': <?php echo $commentsCountInt ?>,
    'COMMENTS_YPC_CAN_POST_OR_REACT_TO_COMMENT': true,
    'COMMENT_SOURCE': "w",
    'COMMENT_OPEN_REPLY_BOX' : false  });

  yt.setAjaxToken('link_ajax', "");
  yt.setAjaxToken('comment_servlet', "<?php echo yt_session_token() ?>");
  yt.setAjaxToken('comment_voting', "");

  yt.setMsg({
    'CHARACTERS_REMAINING': {"case1": "1 character remaining", "case0": "No characters remaining", "other": "# characters remaining"},
    'COMMENT_OK': "OK",
    'COMMENT_BLOCKED': "You have been blocked by the owner of this video.",
    'COMMENT_CAPTCHAFAIL': "The response to the letters on the image was not correct, please try again.",
    'COMMENT_PENDING': "Comment Pending Approval!",
    'COMMENT_ERROR_EMAIL': "Error, account unverified (see email)",
    'COMMENT_ERROR': "Error, try again",
    'COMMENT_FAILED_MAINTENANCE': "We're currently performing site maintenace, please try later.",
    'COMMENT_OWNER_LINKING': "Comments can't contain links, please put the link in your video description and refer to it in the comment.",
    'SECONDS_REMAINING': {"case1": "1 second remaining before you can post", "case0": "You can post again", "other": "# seconds remaining before you can post"}
  });

    yt.pubsub.subscribe('init', yt.www.comments.init);




      yt.setConfig('ENABLE_AUTO_LARGE', true);
      yt.www.watch.watch5.updatePlayerSize();
      yt.pubsub.subscribe('init', function() {
        yt.events.listen(window, 'resize',
            yt.www.watch.watch5.handleResize);
      });

    yt.pubsub.subscribe('init', yt.www.watch.activity.init);
    yt.pubsub.subscribe('init', yt.www.watch.player.init);
    yt.pubsub.subscribe('init', yt.www.watch.actions.init);
    yt.pubsub.subscribe('init', yt.www.watch.shortcuts.init);


    yt.pubsub.subscribe('init', function() {
      var description = _gel('watch-description');
      if (!_hasclass(description, 'yt-uix-expander-collapsed')) {
        yt.www.watch.watch5.handleToggleDescription(description);
      }
    });

      yt.pubsub.subscribe('init', yt.tracking.resolution);
  </script>

  <script>
    yt.setConfig('PYV_REQUEST', false);
  </script>
    <script>
        yt.www.ads.pyv.showPpvOnWatch();
    </script>

      <script>
if (window.yt.timing) {yt.timing.tick("js_page");}    </script>

        <script>
yt.setConfig('TIMING_ACTION', "watch5");    </script>

  <script>yt.setConfig('THUMB_DELAY_LOAD_BUFFER', 0);</script>

  <script>
  yt.setMsg({
    'LIST_CLEARED': "List cleared"
  });
  </script>

  <script>
  // Add to (плейлисты): меню как в 2012 — Watch Later, список со скроллом, «Add to new playlist»,
  // панель «Added to playlist: X» с необязательной заметкой.
  (function () {
    if (!window.yt || !yt.getConfig || !yt.getConfig('LOGGED_IN')) return;

    var VIDEO_ID = yt.getConfig('VIDEO_ID') || '';
    var TOKEN = (yt.getConfig && yt.getConfig('XSRF_TOKEN')) || '';
    if (!TOKEN && window.yt && yt.config_) TOKEN = yt.config_.XSRF_TOKEN || '';
    if (!TOKEN) {
      var inp = document.querySelector('input[name="session_token"]');
      if (inp) TOKEN = inp.value || '';
    }

    var menu = document.getElementById('shared-addto-menu');
    if (!menu) return;

    var ADDTO_ACTION = 'yt.www.watch.actions.addto';
    var anchorBtn = null;            // кнопка «Add to», к которой привязано меню
    var playlistsLoaded = false;
    var playlistsLoading = false;
    var current = null;              // {id, name} - плейлист, показанный в панели результата

    // ── утилиты ──────────────────────────────────────────────────────────────
    function byId(id) { return document.getElementById(id); }
    function hasClass(el, c) { return !!el && (' ' + el.className + ' ').indexOf(' ' + c + ' ') !== -1; }
    function addClass(el, c) { if (el && !hasClass(el, c)) el.className = (el.className + ' ' + c).replace(/^\s+|\s+$/g, ''); }
    function removeClass(el, c) {
      if (!el) return;
      el.className = (' ' + el.className + ' ').replace(' ' + c + ' ', ' ').replace(/\s+/g, ' ').replace(/^\s+|\s+$/g, '');
    }
    function isOpen() { return menu.style.display === 'block' && !hasClass(menu, 'hid'); }
    function esc(s) {
      return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function hideWatchActionsLoading() {
      var box = byId('watch-actions-area-container');
      if (box) { addClass(box, 'hid'); box.style.height = ''; box.style.display = 'none'; }
      addClass(byId('watch-actions-loading'), 'hid');
    }

    // ── панели ───────────────────────────────────────────────────────────────
    function showPanel(panelId) {
      var panels = menu.querySelectorAll('.menu-panel');
      for (var i = 0; i < panels.length; i++) removeClass(panels[i], 'active-panel');
      addClass(byId(panelId), 'active-panel');
      clearHover();
      positionMenu();
    }

    // ── позиционирование / открытие / закрытие ────────────────────────────────
    function positionMenu() {
      if (!anchorBtn || !anchorBtn.getBoundingClientRect) return;
      var r = anchorBtn.getBoundingClientRect();
      var sx = window.pageXOffset || document.documentElement.scrollLeft || 0;
      var sy = window.pageYOffset || document.documentElement.scrollTop || 0;
      menu.style.position = 'absolute';
      menu.style.zIndex = '10000';
      menu.style.top = (sy + r.bottom - 1) + 'px';
      var left = sx + r.left;
      var maxLeft = sx + (document.documentElement.clientWidth || window.innerWidth) - menu.offsetWidth - 6;
      if (left > maxLeft) left = Math.max(sx + 4, maxLeft);
      menu.style.left = left + 'px';
    }

    function openMenu(btn) {
      anchorBtn = btn || anchorBtn;
      removeClass(menu, 'hid');
      menu.style.display = 'block';
      addClass(anchorBtn, 'yt-uix-button-active');
      showPanel('addto-list-panel');
      positionMenu();
      loadPlaylists(false);
    }

    function closeMenu() {
      menu.style.display = 'none';
      addClass(menu, 'hid');
      removeClass(anchorBtn, 'yt-uix-button-active');
      clearHover();
    }

    // ── сеть ─────────────────────────────────────────────────────────────────
    // Основной эндпоинт - /playlist_ajax, запасной - /addto_ajax (если первый вернул 404/5xx).
    function post(action, params, cb) {
      var endpoints = ['/playlist_ajax', '/addto_ajax'];
      var body = 'session_token=' + encodeURIComponent(TOKEN) +
                 '&video_ids=' + encodeURIComponent(VIDEO_ID) +
                 '&video_id=' + encodeURIComponent(VIDEO_ID) + (params || '');

      function tryOne(i) {
        if (i >= endpoints.length) { cb(false, 'Network error', '', null); return; }
        var x = new XMLHttpRequest();
        x.open('POST', endpoints[i] + '?' + action + '=1', true);
        x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        x.timeout = 20000;
        var done = false;
        function finish() {
          if (done) return;
          done = true;
          if (x.status === 404 || x.status >= 500 || x.status === 0) {
            if (i + 1 < endpoints.length) { tryOne(i + 1); return; }
          }
          var code = 1, err = '', pid = '', xml = null;
          try {
            xml = x.responseXML || new DOMParser().parseFromString(x.responseText || '', 'text/xml');
            var rc = xml.querySelector('return_code');
            code = rc ? parseInt(rc.textContent, 10) : (x.status === 200 ? 0 : 1);
            var em = xml.querySelector('error_message');
            err = em ? em.textContent : '';
            var pi = xml.querySelector('playlist_id');
            pid = pi ? pi.textContent : '';
          } catch (e) { err = 'Network error'; }
          cb(code === 0, err, pid, xml);
        }
        x.onreadystatechange = function () { if (x.readyState === 4) finish(); };
        x.ontimeout = finish;
        x.send(body);
      }
      tryOne(0);
    }

    // ── список плейлистов ────────────────────────────────────────────────────
    function favoritesRow() {
      return '<li class="playlist-item" data-playlist-id="FL"><span class="yt-uix-button-menu-item" ' +
        'data-list-id="FL" data-list-name="Favorites" data-in-playlist="0"><span class="playlist-name">Favorites</span>' +
        '<span class="playlist-spacer"></span><span class="privacy-icon private" title="Private"></span>' +
        '<span class="addto-check"></span></span></li>';
    }

    function loadPlaylists(force) {
      if (playlistsLoading) return;
      if (playlistsLoaded && !force) return;
      var ul = byId('addto-playlist-list');
      if (!ul) return;
      playlistsLoading = true;
      ul.innerHTML = '<li class="playlist-item playlist-loading"><span class="yt-uix-button-menu-item">Loading...</span></li>';

      post('action_get_playlists', '', function (ok, err, pid, xml) {
        playlistsLoading = false;
        var html = '';
        try {
          var hc = xml && xml.querySelector('html_content');
          html = hc ? hc.textContent : '';
        } catch (e) {}
        if (ok && html) {
          ul.innerHTML = html;
          playlistsLoaded = true;
        } else {
          // не получилось - показываем Favorites и даём повторить при следующем открытии
          ul.innerHTML = '<li class="playlist-item playlist-message"><span class="yt-uix-button-menu-item">Could not load your playlists</span></li>' + favoritesRow();
          playlistsLoaded = false;
        }
        positionMenu();
      });
    }

    function appendPlaylistRow(id, name, isPrivate, inPlaylist) {
      var ul = byId('addto-playlist-list');
      if (!ul) return;
      var old = ul.querySelectorAll('.playlist-loading, .playlist-message');
      for (var i = 0; i < old.length; i++) old[i].parentNode.removeChild(old[i]);
      var li = document.createElement('li');
      li.className = 'playlist-item';
      li.setAttribute('data-playlist-id', id);
      var row = document.createElement('span');
      row.className = 'yt-uix-button-menu-item';
      row.setAttribute('data-list-id', id);
      row.setAttribute('data-list-name', name);
      row.setAttribute('data-in-playlist', inPlaylist ? '1' : '0');
      var n = document.createElement('span');
      n.className = 'playlist-name';
      n.textContent = name;
      var sp = document.createElement('span');
      sp.className = 'playlist-spacer';
      var lock = document.createElement('span');
      lock.className = 'privacy-icon private';
      lock.style.visibility = isPrivate ? 'visible' : 'hidden';
      var chk = document.createElement('span');
      chk.className = 'addto-check';
      row.appendChild(n); row.appendChild(sp); row.appendChild(lock); row.appendChild(chk);
      li.appendChild(row);
      ul.appendChild(li);
      ul.scrollTop = ul.scrollHeight;
    }

    // ── панель результата ────────────────────────────────────────────────────
    function resetNote() {
      var ta = byId('addto-note');
      if (ta) ta.value = '';
      updateNoteState();
      var st = byId('addto-note-status');
      if (st) { st.className = 'addto-note-status'; st.textContent = ''; }
    }

    function updateNoteState() {
      var ta = byId('addto-note'), btn = byId('addto-note-save');
      var cnt = byId('addto-note-counter'), lab = menu.querySelector('.addto-note-label');
      if (!ta) return;
      var len = ta.value.length;
      if (cnt) cnt.textContent = String(Math.max(0, 150 - len));
      if (btn) btn.disabled = ta.value.replace(/\s+/g, '') === '';
      if (lab) { if (len > 0) addClass(lab, 'hid-label'); else removeClass(lab, 'hid-label'); }
    }

    // kind: 'added' | 'removed' | 'noted'; withNote: показывать поле заметки
    function showResult(kind, name, id, withNote) {
      current = { id: id, name: name };
      var label = menu.querySelector('#addto-result-panel .addto-result-label');
      var title = menu.querySelector('#addto-result-panel .addto-title');
      if (label) label.textContent = kind === 'removed' ? 'Removed from playlist:' :
                                      kind === 'noted'   ? 'Note added to:' : 'Added to playlist:';
      if (title) title.textContent = name;
      var wrap = byId('addto-note-wrap');
      if (wrap) wrap.style.display = (kind === 'added' && withNote) ? 'block' : 'none';
      resetNote();
      showPanel('addto-result-panel');
      if (kind === 'added' && withNote) {
        var ta = byId('addto-note');
        if (ta) { try { ta.focus(); } catch (e) {} }
      }
    }

    function showError(msg) {
      var el = menu.querySelector('#addto-error-panel .error-details');
      if (el) el.textContent = msg || 'Error';
      showPanel('addto-error-panel');
    }

    // ── действия ─────────────────────────────────────────────────────────────
    function toggleRow(row) {
      if (hasClass(row, 'addto-busy')) return;
      var id = row.getAttribute('data-list-id');
      var name = row.getAttribute('data-list-name') || id;

      if (id === 'WL') {
        addClass(row, 'addto-busy');
        post('action_add_to_watch_later_list', '', function (ok, err) {
          removeClass(row, 'addto-busy');
          if (!ok) { showError(err || 'Could not add to Watch Later.'); return; }
          showResult('added', 'Watch Later', 'WL', false);
        });
        return;
      }

      var inPl = row.getAttribute('data-in-playlist') === '1';
      addClass(row, 'addto-busy');
      post(inPl ? 'action_remove_video' : 'action_add_video', '&playlist_id=' + encodeURIComponent(id),
        function (ok, err) {
          removeClass(row, 'addto-busy');
          if (!ok) { showError(err || 'Could not update the playlist.'); return; }
          row.setAttribute('data-in-playlist', inPl ? '0' : '1');
          showResult(inPl ? 'removed' : 'added', name, id, !inPl);
        });
    }

    function saveNote() {
      var ta = byId('addto-note'), btn = byId('addto-note-save'), st = byId('addto-note-status');
      if (!ta || !current || ta.value.replace(/\s+/g, '') === '') return;
      btn.disabled = true;
      st.className = 'addto-note-status';
      st.textContent = 'Saving note...';
      post('action_add_note', '&playlist_id=' + encodeURIComponent(current.id) +
           '&note=' + encodeURIComponent(ta.value.substring(0, 150)),
        function (ok, err) {
          if (!ok) {
            st.className = 'addto-note-status error';
            st.textContent = err || 'Could not save the note.';
            updateNoteState();
            return;
          }
          showResult('noted', current.name, current.id, false);
        });
    }

    // ── создание плейлиста ───────────────────────────────────────────────────
    function openCreate() {
      var inpt = byId('addto-create-name'), er = byId('addto-create-error');
      inpt.value = '';
      byId('addto-create-privacy').value = 'PRIVATE';
      byId('addto-create-submit').disabled = true;
      er.style.display = 'none';
      showPanel('addto-create-panel');
      try { inpt.focus(); } catch (e) {}
    }

    function submitCreate() {
      var name = byId('addto-create-name').value.replace(/^\s+|\s+$/g, '');
      var priv = byId('addto-create-privacy').value;
      var er = byId('addto-create-error'), btn = byId('addto-create-submit');
      if (!name) return;
      btn.disabled = true;
      post('action_create_playlist',
        '&new_playlist_name=' + encodeURIComponent(name) + '&new_playlist_privacy=' + encodeURIComponent(priv),
        function (ok, err, newId) {
          if (!ok || !newId) {
            er.textContent = err || 'Could not create the playlist.';
            er.style.display = 'block';
            btn.disabled = false;
            return;
          }
          appendPlaylistRow(newId, name, priv !== 'PUBLIC', true);
          showResult('added', name, newId, true);
        });
    }

    // ── подсветка клавиатурой ────────────────────────────────────────────────
    function visibleRows() {
      var all = menu.querySelectorAll('#addto-list-panel .yt-uix-button-menu-item');
      var out = [];
      for (var i = 0; i < all.length; i++) {
        if (all[i].getAttribute('data-list-id') || all[i].getAttribute('data-action')) out.push(all[i]);
      }
      return out;
    }
    function clearHover() {
      var h = menu.querySelectorAll('.addto-hover');
      for (var i = 0; i < h.length; i++) removeClass(h[i], 'addto-hover');
    }
    function moveHover(dir) {
      var rows = visibleRows(), idx = -1;
      for (var i = 0; i < rows.length; i++) if (hasClass(rows[i], 'addto-hover')) idx = i;
      clearHover();
      if (!rows.length) return;
      idx = idx + dir;
      if (idx < 0) idx = rows.length - 1;
      if (idx >= rows.length) idx = 0;
      addClass(rows[idx], 'addto-hover');
      var ul = byId('addto-playlist-list');
      if (ul && ul.contains(rows[idx])) {
        var t = rows[idx].offsetTop, b = t + rows[idx].offsetHeight;
        if (t < ul.scrollTop) ul.scrollTop = t;
        else if (b > ul.scrollTop + ul.clientHeight) ul.scrollTop = b - ul.clientHeight;
      }
    }

    // ── события ──────────────────────────────────────────────────────────────
    function findAddtoButton(t) {
      while (t && t !== document) {
        if (t.getAttribute && t.getAttribute('data-button-action') === ADDTO_ACTION) return t;
        t = t.parentNode;
      }
      return null;
    }

    // Кнопка «Add to»: перехватываем (чтобы www-core не завис на Loading...), повторный клик закрывает меню.
    document.addEventListener('click', function (e) {
      var btn = findAddtoButton(e.target);
      if (!btn) return;
      e.preventDefault();
      e.stopPropagation();
      if (e.stopImmediatePropagation) e.stopImmediatePropagation();
      hideWatchActionsLoading();
      setTimeout(hideWatchActionsLoading, 50);
      setTimeout(hideWatchActionsLoading, 300);
      if (isOpen() && anchorBtn === btn) closeMenu(); else openMenu(btn);
    }, true);

    // Клики внутри меню.
    document.addEventListener('click', function (e) {
      if (!isOpen()) return;
      var t = e.target;

      // снаружи - закрыть
      if (!menu.contains(t)) {
        if (findAddtoButton(t)) return;
        closeMenu();
        return;
      }

      while (t && t !== menu) {
        if (hasClass(t, 'addto-close')) { e.preventDefault(); closeMenu(); return; }
        if (hasClass(t, 'show-menu-link')) { e.preventDefault(); showPanel('addto-list-panel'); return; }
        if (t.id === 'addto-note-save') { e.preventDefault(); saveNote(); return; }
        if (t.id === 'addto-create-cancel') { e.preventDefault(); showPanel('addto-list-panel'); return; }
        if (t.id === 'addto-create-submit') { e.preventDefault(); submitCreate(); return; }
        if (t.getAttribute && t.getAttribute('data-action') === 'create-playlist') {
          e.preventDefault(); e.stopPropagation(); openCreate(); return;
        }
        if (t.getAttribute && t.getAttribute('data-list-id')) {
          e.preventDefault(); e.stopPropagation(); toggleRow(t); return;
        }
        t = t.parentNode;
      }
    }, true);

    // Заметка / название нового плейлиста.
    menu.addEventListener('input', function (e) {
      if (e.target && e.target.id === 'addto-note') updateNoteState();
      if (e.target && e.target.id === 'addto-create-name') {
        byId('addto-create-submit').disabled = e.target.value.replace(/\s+/g, '') === '';
        byId('addto-create-error').style.display = 'none';
      }
    }, false);

    // Клавиатура.
    document.addEventListener('keydown', function (e) {
      if (!isOpen()) return;
      var k = e.keyCode, tag = (e.target && e.target.tagName || '').toLowerCase();

      if (k === 27) { closeMenu(); return; }                         // Esc

      if (tag === 'input' && e.target.id === 'addto-create-name' && k === 13) {   // Enter в названии
        e.preventDefault(); submitCreate(); return;
      }
      if (tag === 'textarea' || tag === 'input' || tag === 'select') return;

      if (hasClass(byId('addto-list-panel'), 'active-panel')) {
        if (k === 40) { e.preventDefault(); moveHover(1); }          // вниз
        else if (k === 38) { e.preventDefault(); moveHover(-1); }    // вверх
        else if (k === 13) {                                          // Enter
          var h = menu.querySelector('.addto-hover');
          if (h) { e.preventDefault(); h.click ? h.click() : null; }
        }
      }
    }, true);

    window.addEventListener('resize', function () { if (isOpen()) positionMenu(); }, false);
  })();
  </script>

  <script>
  // Лайк/дизлайк: только UI-состояние кнопок, БЕЗ накрутки счётчиков.
  // Числа лайков/дизов остаются как с сервера (RYD / InnerTube).
  // Уже поставленная оценка подсвечивается с сервера ($userVideoRating).
  (function () {
    if (!window.yt || !yt.getConfig || !yt.getConfig('LOGGED_IN')) return;

    var likeBtn = document.getElementById('watch-like');
    var unlikeBtn = document.getElementById('watch-unlike');
    if (!likeBtn || !unlikeBtn) return;

    // null | 'like' | 'dislike' — из PHP или из class
    var userRating = null;
    if (/\byt-uix-button-toggled\b/.test(likeBtn.className)) userRating = 'like';
    else if (/\byt-uix-button-toggled\b/.test(unlikeBtn.className)) userRating = 'dislike';
    var fromAttr = likeBtn.getAttribute('data-user-rating') || '';
    if (fromAttr === 'like' || fromAttr === 'dislike') userRating = fromAttr;

    function setToggled(rating) {
      // rating: null | 'like' | 'dislike'
      likeBtn.className = likeBtn.className
        .replace(/\byt-uix-button-toggled\b/g, '')
        .replace(/\bactive\b/g, '')
        .replace(/\s+/g, ' ').trim();
      unlikeBtn.className = unlikeBtn.className
        .replace(/\byt-uix-button-toggled\b/g, '')
        .replace(/\bactive\b/g, '')
        .replace(/\s+/g, ' ').trim();
      if (rating === 'like') {
        likeBtn.className = (likeBtn.className + ' yt-uix-button-toggled').replace(/\s+/g, ' ').trim();
      } else if (rating === 'dislike') {
        unlikeBtn.className = (unlikeBtn.className + ' yt-uix-button-toggled').replace(/\s+/g, ' ').trim();
      }
      userRating = rating;
      try {
        likeBtn.setAttribute('data-user-rating', rating || '');
      } catch (e) {}
    }

    // Применить начальное состояние (уже из PHP, но синхронизируем)
    setToggled(userRating);

    // Клики: только переключаем кнопки, счётчики НЕ трогаем
    likeBtn.addEventListener('click', function () {
      // повторный клик по like → снять; иначе like
      var next = (userRating === 'like') ? null : 'like';
      setToggled(next);
    }, true);

    unlikeBtn.addEventListener('click', function () {
      var next = (userRating === 'dislike') ? null : 'dislike';
      setToggled(next);
    }, true);

    // Ответ сервера: если пришли like_count/dislike_count — ИГНОРИРУЕМ их
    // (чтобы не выглядело как накрутка). Состояние кнопок уже выставлено выше.
    // Ничего не делаем с .likes / .dislikes / sparkbar.
  })();
</script>

  <script>
  // Load more suggestions — watch_ajax; без "No more suggestions", кнопка скрывается при загрузке/конце
  (function () {
    var btn = document.getElementById('watch-more-related-button');
    var list = document.getElementById('watch-more-related');
    var foot = btn && btn.parentNode ? btn.parentNode : null;
    if (!btn || !list) return;

    // Сколько уже показано в основном списке #watch-related
    var mainList = document.getElementById('watch-related');
    var offset = mainList ? mainList.querySelectorAll('li.video-list-item').length : 0;
    var loading = false;
    var done = false;
    var limit = 12;
    var videoId = (window.yt && yt.getConfig && yt.getConfig('VIDEO_ID')) || '';
    if (!videoId) {
      var m = location.search.match(/[?&]v=([A-Za-z0-9_-]{11})/);
      if (m) videoId = m[1];
    }

    function hideButton() {
      btn.style.display = 'none';
      if (foot) foot.style.display = 'none';
      done = true;
    }

    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      if (loading || done) return;
      loading = true;
      // Во время загрузки кнопку убираем (не «Loading more…» + кнопку вместе)
      btn.style.visibility = 'hidden';
      list.className = list.className.replace(/\bhid\b/g, '').replace(/\s+/g, ' ').trim();
      var loadLi = document.getElementById('watch-more-related-loading');
      if (loadLi) {
        loadLi.style.display = '';
        loadLi.textContent = 'Loading more suggestions...';
      }

      var url = '/watch_ajax?action_get_more_related=1&v=' + encodeURIComponent(videoId)
              + '&offset=' + offset + '&limit=' + limit;
      var x = new XMLHttpRequest();
      x.open('GET', url, true);
      x.timeout = 10000;
      x.onreadystatechange = function () {
        if (x.readyState !== 4) return;
        loading = false;
        if (loadLi) {
          if (loadLi.parentNode) loadLi.parentNode.removeChild(loadLi);
        }
        var html = '';
        try {
          var xml = x.responseXML || new DOMParser().parseFromString(x.responseText || '', 'text/xml');
          var hc = xml.querySelector('html_content');
          html = hc ? (hc.textContent || '') : '';
        } catch (err) {}
        html = (html || '').trim();
        if (!html) {
          hideButton();
          return;
        }
        var tmp = document.createElement('ul');
        tmp.innerHTML = html;
        var added = 0;
        while (tmp.firstChild) {
          if (tmp.firstChild.nodeType === 1) added++;
          list.appendChild(tmp.firstChild);
        }
        offset += added;
        if (added < limit) {
          hideButton();
        } else {
          btn.style.visibility = '';
        }
      };
      x.ontimeout = function () {
        loading = false;
        btn.style.visibility = '';
      };
      x.onerror = function () {
        loading = false;
        btn.style.visibility = '';
      };
      x.send();
    }, true);
  })();
  </script>


  <script>
  // Комментарии для авторизованных: пост + vote-up / vote-down
  (function () {
    if (!window.yt || !yt.getConfig || !yt.getConfig('LOGGED_IN')) return;

    function token() {
      var t = (yt.getConfig && yt.getConfig('XSRF_TOKEN')) || '';
      if (t) return t;
      var inp = document.querySelector('input[name="session_token"]');
      return inp ? (inp.value || '') : '';
    }
    function videoId() {
      if (yt.getConfig && yt.getConfig('VIDEO_ID')) return yt.getConfig('VIDEO_ID');
      var m = location.search.match(/[?&]v=([A-Za-z0-9_-]{11})/);
      return m ? m[1] : '';
    }
    function post(action, extra, cb) {
      var body = 'session_token=' + encodeURIComponent(token())
               + '&video_id=' + encodeURIComponent(videoId())
               + (extra || '');
      var x = new XMLHttpRequest();
      x.open('POST', '/watch_actions_ajax?' + action + '=1', true);
      x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
      x.timeout = 15000;
      x.onreadystatechange = function () {
        if (x.readyState !== 4) return;
        var ok = false, html = '', err = '';
        try {
          var xml = x.responseXML || new DOMParser().parseFromString(x.responseText || '', 'text/xml');
          var rc = xml.querySelector('return_code');
          ok = rc && parseInt(rc.textContent, 10) === 0;
          var hc = xml.querySelector('html_content');
          html = hc ? hc.textContent : '';
          var em = xml.querySelector('error_message');
          err = em ? em.textContent : '';
        } catch (e) { err = 'Network error'; }
        cb(ok, html, err);
      };
      x.ontimeout = function () { cb(false, '', 'Timed out'); };
      x.send(body);
    }

    // ── Post comment (форма .comments-post) ────────────────────────────────
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || form.tagName !== 'FORM') return;
      var isCommentForm = (form.className && /\bcomments-post\b/.test(form.className))
        || form.id === 'comment-form'
        || (form.action && form.action.indexOf('comment') !== -1);
      if (!isCommentForm) return;

      var ta = form.querySelector('textarea[name="comment"], textarea.comments-textarea, textarea');
      if (!ta) return;
      var text = (ta.value || '').trim();
      if (!text) {
        e.preventDefault();
        return;
      }
      e.preventDefault();
      e.stopPropagation();

      var btn = form.querySelector('button[type="submit"], .comments-post');
      if (btn) btn.disabled = true;

      post('action_add_comment', '&comment=' + encodeURIComponent(text), function (ok, html, err) {
        if (btn) btn.disabled = false;
        if (!ok) {
          alert(err || 'Could not post comment. Make sure you are signed in.');
          return;
        }
        ta.value = '';
        // вставить сверху в All Comments / Top Comments
        var list = document.querySelector('#comments-view ul.comment-list');
        if (list && html) {
          var tmp = document.createElement('div');
          tmp.innerHTML = html;
          var li = tmp.querySelector('li') || tmp.firstChild;
          if (li) list.insertBefore(li, list.firstChild);
        } else {
          // фоллбэк: обновить страницу
          location.reload();
        }
      });
    }, true);

    // ── Vote up / Vote down на комментарии ──────────────────────────────────
    document.addEventListener('click', function (e) {
      var t = e.target;
      while (t && t !== document) {
        if (t.getAttribute && (t.getAttribute('data-action') === 'vote-up' || t.getAttribute('data-action') === 'vote-down')) break;
        if (t.className && /\bcomment-action-vote-up\b/.test(t.className)) {
          t.setAttribute('data-action', 'vote-up');
          break;
        }
        if (t.className && /\bcomment-action-vote-down\b/.test(t.className)) {
          t.setAttribute('data-action', 'vote-down');
          break;
        }
        t = t.parentNode;
      }
      if (!t || t === document) return;

      var action = t.getAttribute('data-action');
      if (action !== 'vote-up' && action !== 'vote-down') return;

      // найти li.comment → data-id
      var li = t;
      while (li && li !== document) {
        if (li.className && /\bcomment\b/.test(li.className) && li.getAttribute('data-id')) break;
        li = li.parentNode;
      }
      if (!li || li === document) return;
      var cid = li.getAttribute('data-id') || '';
      if (!cid) return;

      e.preventDefault();
      e.stopPropagation();
      if (e.stopImmediatePropagation) e.stopImmediatePropagation();

      var api = action === 'vote-down' ? 'action_dislike_comment' : 'action_like_comment';
      // повторный клик по уже активной = снять
      if (/\byt-uix-button-toggled\b|\bactive\b/.test(t.className)) {
        api = 'action_remove_comment_rating';
      }

      post(api, '&comment_id=' + encodeURIComponent(cid), function (ok) {
        if (!ok) return;
        // сбросить обе кнопки в группе
        var group = t.parentNode && t.parentNode.parentNode;
        if (group) {
          var btns = group.querySelectorAll('.comment-action-vote-up, .comment-action-vote-down, [data-action="vote-up"], [data-action="vote-down"]');
          for (var i = 0; i < btns.length; i++) {
            btns[i].className = btns[i].className
              .replace(/\byt-uix-button-toggled\b/g, '')
              .replace(/\bactive\b/g, '')
              .replace(/\s+/g, ' ').trim();
          }
        }
        if (api !== 'action_remove_comment_rating') {
          t.className = (t.className + ' yt-uix-button-toggled active').replace(/\s+/g, ' ').trim();
        }
        // Число лайков комментария НЕ трогаем — иначе выглядит как накрутка.
      });
    }, true);
  })();
  </script>

</body>
</html>