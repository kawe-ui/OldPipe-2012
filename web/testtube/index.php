<?php 
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
require_once ($_SERVER['DOCUMENT_ROOT'] . '/includes/config.inc.php');
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php';
?>
<!DOCTYPE html>
<html lang="en"><head>  <title>YouTube</title>
  <link rel="search" type="application/opensearchdescription+xml" href="http://www.youtube.com/opensearch?locale=en_US"
    title="YouTube Video Search">
  <link rel="icon" href="/yts/img/favicon-vfldLzJxy.ico" type="image/x-icon">
  <link rel="shortcut icon" href="/yts/img/favicon-vfldLzJxy.ico" type="image/x-icon">
  <link rel="icon" href="/yts/img/favicon_32-vflWoMFGx.png" sizes="32x32">
  <link rel="canonical" href="http://www.youtube.com/">
  <link rel="alternate" media="handheld" href="http://m.youtube.com/index?&amp;desktop_uri=%2F">
  <link rel="alternate" media="only screen and (max-width: 640px)"
    href="http://m.youtube.com/index?&amp;desktop_uri=%2F">
  <meta name="description" content="Share your videos with friends, family, and the world">
  <meta name="keywords" content="video, sharing, camera phone, video phone, free, upload">
  <meta property="og:image" content="/yts/img/youtube_logo_stacked-vfl225ZTx.png">
  <meta property="fb:app_id" content="87741124305">
  <link rel="publisher" href="https://plus.google.com/115229808208707341778">
  <link id="css-617957165" rel="stylesheet" href="/yts/cssbin/www-core-vflJ0FjpG.css">
  <link id="css-1807079883" rel="stylesheet" href="/yts/cssbin/www-guide-vflAio4Bl.css">
        <link rel="stylesheet" href="http://s.ytimg.com/yt/cssbin/www-the-rest-vflNb6rAI.css">
        <link rel="stylesheet" href="http://s.ytimg.com/yt/cssbin/www-static-vfl5mtBQc.css">


    

<style type="text/css">.gssb_c{border:0;position:absolute;z-index:989}.gssb_e{border:1px solid #ccc;border-top-color:#d9d9d9;box-shadow:0 2px 4px rgba(0,0,0,0.2);-webkit-box-shadow:0 2px 4px rgba(0,0,0,0.2);cursor:default}.gssb_f{visibility:hidden;white-space:nowrap}.gssb_k{border:0;display:block;position:absolute;top:0;z-index:988}.gsdd_a{border:none!important}.gsib_a{width:100%;padding:4px 6px 0}.gsib_a,.gsib_b{vertical-align:top}.gssb_a{padding:0 7px}.gssb_a,.gssb_a td{white-space:nowrap;overflow:hidden;line-height:22px}#gssb_b{font-size:11px;color:#36c;text-decoration:none}#gssb_b:hover{font-size:11px;color:#36c;text-decoration:underline}.gssb_m{color:#000;background:#fff}.gssb_g{text-align:center;padding:8px 0 7px;position:relative}.gssb_h{font-size:15px;height:28px;margin:0.2em;-webkit-appearance:button}.gssb_i{background:#eee}.gss_ifl{visibility:hidden;padding-left:5px}.gssb_i .gss_ifl{visibility:visible}a.gssb_j{font-size:13px;color:#36c;text-decoration:none;line-height:100%}a.gssb_j:hover{text-decoration:underline}.gssb_l{height:1px;background-color:#e5e5e5}.gscp_a{background:#d9e7fe;border:1px solid #9cb0d8;cursor:default;display:inline-block;height:23px;line-height:22px;margin:1px 2px 1px 1px;outline:none;text-decoration:none!important;user-select:none;vertical-align:bottom;-khtml-user-select:none;-moz-user-select:none;-webkit-user-select:none}.gscp_a:hover{border-color:#869ec9;cursor:default}a.gscp_b{background:#4787ec;border-color:#3967bf!important}.gscp_c{color:#444;font-size:13px;font-weight:bold}.gscp_c:hover{color:#222}a.gscp_b .gscp_c{color:#fff}.gscp_d{color:#aeb8cb;cursor:pointer;display:inline-block;font:23px arial,sans-serif;padding: 0 7px 2px 7px;vertical-align:middle}.gscp_a:hover .gscp_d{color:#575b66}a.gscp_b .gscp_d{color:#edf3fb!important}.gscp_e{padding:0 4px}.gscp_f{display:inline-block;vertical-align:top}a.gspqs_a{padding:0 3px 0 8px}.gspqs_b{color:#666;line-height:22px}.gsq_a{padding:0}.gspr_a{padding-right:1px}.gsfe_a{border:1px solid #b9b9b9;border-top-color:#a0a0a0;box-shadow:inset 0px 1px 2px rgba(0,0,0,0.1);-moz-box-shadow:inset 0px 1px 2px rgba(0,0,0,0.1);-webkit-box-shadow:inset 0px 1px 2px rgba(0,0,0,0.1);}.gsfe_b{border:1px solid #4d90fe;outline:none;box-shadow:inset 0px 1px 2px rgba(0,0,0,0.3);-moz-box-shadow:inset 0px 1px 2px rgba(0,0,0,0.3);-webkit-box-shadow:inset 0px 1px 2px rgba(0,0,0,0.3);}.gsok_a{background:url(data:image/gif;base64,R0lGODlhEwALAKECAAAAABISEv///////yH5BAEKAAIALAAAAAATAAsAAAIdDI6pZ+suQJyy0ocV3bbm33EcCArmiUYk1qxAUAAAOw==) no-repeat center;display:inline-block;height:11px;line-height:0;width:19px}.gsok_a img{border:none;visibility:hidden}.gsst_a,.gsst_d{display:inline-block}.gsst_a{cursor:pointer;padding:0 3px}.gsst_a:hover{text-decoration:none!important}.gsst_b{font-size:16px;padding:0 3px;user-select:none;-webkit-user-select:none;white-space:nowrap}.gsst_d{width:4px}.gsst_e{opacity:0.55;}.gsst_a:hover .gsst_e,.gsst_a:focus .gsst_e{opacity:0.72;}.gsst_a:active .gsst_e{opacity:1;}.gsfi{font-size:13px}.gsfs{font-size:13px}a.gssb_j{font-size:12px;color:#03c}.gssb_a,.gssb_a td{line-height:17px}.gssb_a{padding:0 5px}.gssb_c{z-index:3000001}.gssb_i td{background:#eee}.gssb_k{z-index:3000000}.gssb_l{margin:2px 0}.gsib_a{padding:0 4px}.gsok_a{padding:0}.gsok_a img{display:block}.gsfe_b{border:1px solid #1c62b9;box-shadow:inset 0px 1px 2px rgba(0,0,0,0.3);-webkit-box-shadow:inset 0px 1px 2px rgba(0,0,0,0.3);outline:none;}</style></head>
  <body id="" class="date-20120712 en_US ltr  exp-edit-on-watch exp-channel-promo-on-watch ytg-old-clearfix " dir="ltr">




 

  <form name="logoutForm" method="POST" action="/web/20120713022922/http://www.youtube.com/logout">
    <input type="hidden" name="action_logout" value="1">
  <input name="session_token" type="hidden" value="X4rMO-yymz81AuRiV8o4_ZD9IzR8MTM0MjIzMjk2MkAxMzQyMTQ2NTYy"></form>
  <!-- begin page -->
  <div id="page" class="about-pages">
      
  <div id="masthead-container">
    <!-- begin masthead -->
<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/header.php'; ?>
  
      <div id="masthead-subnav" class="yt-nav yt-nav-dark">
    <ul>
      
  <li>
    <a class="yt-nav-item" href="/web/20120713022922/http://www.youtube.com/t/about_youtube">
        About
    </a>
  </li>

      
  <li>
    <a class="yt-nav-item" href="/web/20120713022922/http://www.youtube.com/t/press">
        Press &amp; Blogs
    </a>
  </li>

      
  <li>
    <a class="yt-nav-item" href="/web/20120713022922/http://www.youtube.com/t/copyright_center">
        Copyright
    </a>
  </li>

      
  <li>
    <a class="yt-nav-item" href="/web/20120713022922/http://www.youtube.com/creators">
        Creators &amp; Partners
    </a>
  </li>

      
  <li>
    <a class="yt-nav-item" href="/web/20120713022922/http://www.youtube.com/t/advertising_overview">
        Advertising
    </a>
  </li>

      
  <li>
    <a class="yt-nav-item" href="/web/20120713022922/http://www.youtube.com/dev">
        Developers
    </a>
  </li>

      
  <li>
    <a class="yt-nav-item" href="//web.archive.org/web/20120713022922/http://support.google.com/youtube/?hl=en-US">
        Help
    </a>
  </li>

    </ul>
  </div>



    <div id="alerts"></div>
    <!-- end masthead -->
  </div>
  <div id="content-container">
    <!-- begin content -->
    <div id="content">
      <div class="ytg-base">
  <div class="ytg-wide">
    <div id="yts-nav" class="ytg-1col">
      <ol>
  <li class="top-level">
    <a href="/web/20120713022922/http://www.youtube.com/dev">
Developer Tools
    </a>
  </li>
  <li class="top-level">
    <a href="/web/20120713022922/http://www.youtube.com/testtube" class="item-highlight">
TestTube
    </a>
  </li>
</ol>

    </div>

    <div id="yts-article" class="testtube">
      <div id="header">
TestTube
      </div>
      <div id="article-container" class="ytg-box">
        <p>
Welcome to TestTube, our ideas incubator. This is where YouTube engineers and developers test out recipes and concoctions that aren't quite fully baked and invite you to tell us how they're coming along.
        </p>
        <p>
Your comments will help us improve and perfect the mixtures we're working on. So jump in, play around, and send your feedback directly to the brains behind the scenes.
        </p>

        <div>
          <a class="icon" href="/leanback" onclick="window.open(this.href,'Leanback', 'scrollbar=no, menubar=no, status=no, toolbar=no'); return false">
            <img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/testtube-leanback-vflDc51mE.png" width="103" height="74" border="0" alt="Leanback">
          </a>
          <h3>YouTube Leanback + YouTube Remote Android App (upcoming)</h3>
          <p>
Leanback makes watching videos on YouTube as effortless as watching TV. You can even use your Android phone to control the Leanback experience!<br>
            <strong>
              <a href="leanback" onclick="window.open(this.href,'Leanback', 'scrollbar=no, menubar=no, status=no, toolbar=no'); return false">Try out Leanback</a> &nbsp;|&nbsp;
              <a href="/http://www.android.com/market/#app=com.google.android.ytremote">Download the app</a> &nbsp;|&nbsp;
              <a href="//web.archive.org/web/20120713022922/http://support.google.com/youtube/bin/answer.py?answer=1299013&amp;hl=en-US">Learn more</a>
            </strong>

              &nbsp;|&nbsp; <a href="http://www.google.com/support/forum/p/youtube/label?lid=31a878cd44b81c60&amp;hl=en">Feedback?</a>

          </p>
        </div>

       
      </div>
    </div>
  </div>
</div>

    </div>
    <!-- end content -->
  </div>
  <div id="footer-container">
    <!-- begin footer -->
      <div id="footer">
      <div class="yt-horizontal-rule "><span class="first"></span><span class="second"></span><span class="third"></span></div>

    <div id="footer-logo">
      <a href="/web/20120713022922/http://www.youtube.com/" title="YouTube home">
        <img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt="YouTube home">
      </a>
      
      <span id="footer-divider"></span>
    </div>
    <div id="footer-main">
      <ul id="footer-links-primary">
          <li><a href="//web.archive.org/web/20120713022922/http://support.google.com/youtube/?hl=en-US&amp;p=">Help</a></li>
        <li><a href="/web/20120713022922/http://www.youtube.com/t/about_youtube">About</a></li>
        <li><a href="/web/20120713022922/http://www.youtube.com/t/press">Press &amp; Blogs</a></li>
        <li><a href="/web/20120713022922/http://www.youtube.com/t/copyright_center">Copyright</a></li>
        <li><a href="/web/20120713022922/http://www.youtube.com/creators">Creators &amp; Partners</a></li>
        <li><a href="/web/20120713022922/http://www.youtube.com/t/advertising_overview">Advertising</a></li>
        <li><a href="/web/20120713022922/http://www.youtube.com/dev">Developers</a></li>
      </ul>


      <ul id="footer-links-secondary">
        <li><a href="/web/20120713022922/http://www.youtube.com/t/terms">Terms</a></li>
        <li><a href="https://web.archive.org/web/20120713022922/http://www.google.com/intl/en/policies/privacy/">Privacy</a></li>
        <li><a href="//web.archive.org/web/20120713022922/http://support.google.com/youtube/bin/request.py?contact_type=abuse&amp;hl=en-US">Safety</a></li>
        <li><a href="//web.archive.org/web/20120713022922/http://www.google.com/tools/feedback/intl/en/error.html" onclick="return yt.www.feedback.start(yt.getConfig('FEEDBACK_LOCALE_LANGUAGE'), yt.getConfig('FEEDBACK_LOCALE_EXTRAS'));" id="reportbug">Report a bug</a></li>
        <li><a href="/web/20120713022922/http://www.youtube.com/testtube">Try something new!</a></li>
      </ul>
        <ul class="pickers yt-uix-button-group" data-button-toggle-group="optional">
      <li>
Language:
          <button type="button" class=" yt-uix-button yt-uix-button-text" onclick="yt.www.picker.load(&quot;language&quot;, &quot;footer&quot;);return false;" data-button-toggle="true" data-button-menu-id="arrow-display" role="button"><span class="yt-uix-button-content">English </span><img class="yt-uix-button-arrow" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt=""></button>

      </li>
      <li>
Location:
          <button type="button" class=" yt-uix-button yt-uix-button-text" onclick="yt.www.picker.load(&quot;country&quot;, &quot;footer&quot;);return false;" data-button-toggle="true" data-button-menu-id="arrow-display" role="button"><span class="yt-uix-button-content">Worldwide </span><img class="yt-uix-button-arrow" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt=""></button>

      </li>
      <li>
Safety:
          <button type="button" class=" yt-uix-button yt-uix-button-text" onclick="yt.www.picker.load(&quot;safetymode&quot;, &quot;footer&quot;);return false;" data-button-toggle="true" data-button-menu-id="arrow" role="button"><span class="yt-uix-button-content">Off
 </span><img class="yt-uix-button-arrow" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt=""></button>

      </li>
  </ul>
        <div id="yt-picker-language-footer" class="yt-picker hid">
      <p class="yt-spinner">
    <img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" class="yt-spinner-img" alt="">
Loading...
  </p>

  </div>

      <div id="yt-picker-country-footer" class="yt-picker hid">
      <p class="yt-spinner">
    <img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" class="yt-spinner-img" alt="">
Loading...
  </p>

  </div>

      <div id="yt-picker-safetymode-footer" class="yt-picker hid">
      <p class="yt-spinner">
    <img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" class="yt-spinner-img" alt="">
Loading...
  </p>

  </div>



    </div>
  </div>

    <!-- end footer -->
  </div>
    



  <div id="playlist-bar" class="hid passive editable" data-video-url="/watch?v=&amp;feature=BFql&amp;playnext=1&amp;list=QL" data-list-id="" data-list-type="QL">
    <div id="playlist-bar-bar-container">
      <div id="playlist-bar-bar">
        <div class="yt-alert yt-alert-naked yt-alert-success hid " id="playlist-bar-notifications"><div class="yt-alert-icon"><img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon"></div><div class="yt-alert-content" role="alert"></div></div>
<span id="playlist-bar-info"><span class="playlist-bar-active playlist-bar-group"><button onclick=";return false;" title="Previous video" type="button" id="playlist-bar-prev-button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-prev" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt="Previous video"></span></button><span class="playlist-bar-count"><span class="playing-index">0</span> / <span class="item-count">0</span></span><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-button-empty" onclick=";return false;" id="playlist-bar-next-button" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-next" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt=""></span></button></span><span class="playlist-bar-active playlist-bar-group"><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-button-empty" onclick=";return false;" id="playlist-bar-autoplay-button" data-button-toggle="true" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-autoplay" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt=""></span></button><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-button-empty" onclick=";return false;" id="playlist-bar-shuffle-button" data-button-toggle="true" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-shuffle" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt=""></span></button></span><span class="playlist-bar-passive playlist-bar-group"><button onclick=";return false;" title="Play videos" type="button" id="playlist-bar-play-button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-play" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt="Play videos"></span></button><span class="playlist-bar-count"><span class="item-count">0</span></span></span><span id="playlist-bar-title" class="yt-uix-button-group"><span class="playlist-title">Unsaved Playlist</span></span></span>
        <a id="playlist-bar-lists-back" href="#">
Return to active list
        </a>

<span id="playlist-bar-controls"><span class="playlist-bar-group"><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-text yt-uix-button-empty" onclick=";return false;" id="playlist-bar-toggle-button" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-toggle" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt=""></span></button></span><span class="playlist-bar-group"><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked yt-uix-button-reverse flip yt-uix-button yt-uix-button-text" onclick=";return false;" data-button-menu-id="playlist-bar-options-menu" data-button-has-sibling-menu="true" role="button"><span class="yt-uix-button-content">Options </span><img class="yt-uix-button-arrow" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt=""></button></span></span>      </div>
    </div>

<div id="playlist-bar-tray-container"><div id="playlist-bar-tray" class="yt-uix-slider yt-uix-slider-fluid"><button class="yt-uix-button playlist-bar-tray-button yt-uix-button-default yt-uix-slider-prev" onclick="return false;"><img class="yt-uix-slider-prev-arrow" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt="Previous video"></button><button class="yt-uix-button playlist-bar-tray-button yt-uix-button-default yt-uix-slider-next" onclick="return false;"><img class="yt-uix-slider-next-arrow" src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt="Next video"></button><div class="yt-uix-slider-body"><div id="playlist-bar-tray-content" class="yt-uix-slider-slide"><ol class="video-list"></ol><ol id="playlist-bar-help"><li class="empty playlist-bar-help-message">Your queue is empty. Add videos to your queue using this button: <img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" class="addto-button-help"><br> or <a href="https://web.archive.org/web/20120713022922/https://accounts.google.com/ServiceLogin?uilel=3&amp;service=youtube&amp;passive=true&amp;continue=http%3A%2F%2Fwww.youtube.com%2Fsignin%3Faction_handle_signin%3Dtrue%26feature%3Dplaylist%26nomobiletemp%3D1%26hl%3Den_US%26next%3D%252Ftesttube&amp;hl=en_US&amp;ltmpl=sso">sign in</a> to load a different list.</li></ol></div><div class="yt-uix-slider-shade-left"></div><div class="yt-uix-slider-shade-right"></div></div></div><div id="playlist-bar-save"></div><div id="playlist-bar-lists" class="dark-lolz"></div><div id="playlist-bar-loading"><img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt="Loading..."><span id="playlist-bar-loading-message">Loading...</span><span id="playlist-bar-saving-message" class="hid">Saving...</span></div><div id="playlist-bar-template" style="display: none;" data-video-thumb-url="//i4.ytimg.com/vi/__video_encrypted_id__/default.jpg"><!--<li class="playlist-bar-item yt-uix-slider-slide-unit __classes__" data-video-id="__video_encrypted_id__"><a href="__video_url__" title="__video_title__" class="yt-uix-sessionlink" data-sessionlink="feature=BFa"><span class="video-thumb ux-thumb yt-thumb-default-106 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt="__video_title__" data-thumb-manual="true" data-thumb="__video_thumb_url__" width="106" ><span class="vertical-align"></span></span></span></span><span class="screen"></span><span class="count"><strong>__list_position__</strong></span><span class="play"><img src="//s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif"></span><span class="yt-uix-button yt-uix-button-default delete"><img class="yt-uix-button-icon-playlist-bar-delete" src="//s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" alt="Delete"></span><span class="now-playing">Now playing</span><span dir="ltr" class="title"><span>__video_title__  <span class="uploader">by __video_display_name__</span>
</span></span><span class="dragger"></span></a></li>--></div><div id="playlist-bar-next-up-template" style="display: none;"><!--<div class="playlist-bar-next-thumb"><span class="video-thumb ux-thumb yt-thumb-default-74 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="//i4.ytimg.com/vi/__video_encrypted_id__/default.jpg" alt="Thumbnail" width="74" ><span class="vertical-align"></span></span></span></span></div>--></div></div>      <div id="playlist-bar-options-menu" class="hid">

    <div id="playlist-bar-extras-menu">
        <ul>
      <li><span class="yt-uix-button-menu-item" data-action="clear">
Clear all videos from this list
      </span></li>
  </ul>

    </div>

    <ul>
      <li><span class="yt-uix-button-menu-item" onclick="window.location.href='//web.archive.org/web/20120713022922/http://support.google.com/youtube/bin/answer.py?answer=146749&amp;hl=en-US'">Learn more</span></li>
    </ul>
  </div>

  </div>


  
    <div id="shared-addto-watch-later-login" class="hid">
      <a href="https://web.archive.org/web/20120713022922/https://accounts.google.com/ServiceLogin?uilel=3&amp;service=youtube&amp;passive=true&amp;continue=http%3A%2F%2Fwww.youtube.com%2Fsignin%3Faction_handle_signin%3Dtrue%26feature%3Dplaylist%26nomobiletemp%3D1%26hl%3Den_US%26next%3D%252Ftesttube&amp;hl=en_US&amp;ltmpl=sso" class="sign-in-link">Sign in</a> to add this to a playlist

    </div>

  <div id="shared-addto-menu" style="display: none;" class="hid sign-in">
      <div class="addto-menu">
        <div id="addto-list-panel" class="menu-panel active-panel">
        <span class="yt-uix-button-menu-item yt-uix-tooltip sign-in" data-possible-tooltip="" data-tooltip-show-delay="750"><a href="https://web.archive.org/web/20120713022922/https://accounts.google.com/ServiceLogin?uilel=3&amp;service=youtube&amp;passive=true&amp;continue=http%3A%2F%2Fwww.youtube.com%2Fsignin%3Faction_handle_signin%3Dtrue%26feature%3Dplaylist%26nomobiletemp%3D1%26hl%3Den_US%26next%3D%252Ftesttube&amp;hl=en_US&amp;ltmpl=sso" class="sign-in-link">Sign in</a> to add this to a playlist
</span>

  </div>
  <div id="addto-list-saved-panel" class="menu-panel">
    <div class="panel-content">
      <div class="yt-alert yt-alert-naked yt-alert-success  "><div class="yt-alert-icon"><img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon"></div><div class="yt-alert-content" role="alert">    <span class="yt-alert-vertical-trick"></span>
    <div class="yt-alert-message">
            
  <span class="message">Added to <span class="addto-title yt-uix-tooltip yt-uix-tooltip-reverse" title="More information about this playlist" data-tooltip-show-delay="750"></span></span>

    </div>
</div></div>
    </div>
  </div>
  <div id="addto-list-error-panel" class="menu-panel">
    <div class="panel-content">
      <img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif">
      <span class="error-details"></span>
      <a class="show-menu-link">Back to list</a>
    </div>
  </div>

        <div id="addto-note-input-panel" class="menu-panel">
    <div class="panel-content">
      <div class="yt-alert yt-alert-naked yt-alert-success  "><div class="yt-alert-icon"><img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon"></div><div class="yt-alert-content" role="alert">    <span class="yt-alert-vertical-trick"></span>
    <div class="yt-alert-message">
              <span class="message">Added to playlist:</span>
  <span class="addto-title yt-uix-tooltip" title="More information about this playlist" data-tooltip-show-delay="750"></span>

    </div>
</div></div>
    </div>
<div class="yt-uix-char-counter" data-char-limit="150"><div class="addto-note-box addto-text-box"><textarea id="addto-note" class="addto-note yt-uix-char-counter-input" maxlength="150"></textarea><label for="addto-note" class="addto-note-label">Add an optional note</label></div><span class="yt-uix-char-counter-remaining">150</span></div>    <button disabled="disabled" type="button" class="playlist-save-note yt-uix-button yt-uix-button-default" onclick=";return false;" role="button"><span class="yt-uix-button-content">Add note </span></button>
  </div>
  <div id="addto-note-saving-panel" class="menu-panel">
    <div class="panel-content loading-content">
      <img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif">
      <span>Saving note...</span>
    </div>
  </div>
  <div id="addto-note-saved-panel" class="menu-panel">
    <div class="panel-content">
      <img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif">
      <span class="message">Note added to:</span>
    </div>
  </div>
  <div id="addto-note-error-panel" class="menu-panel">
    <div class="panel-content">
      <img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif">
      <span class="message">Error adding note:</span>
      <ul class="error-details"></ul>
      <a class="add-note-link">Click to add a new note</a>
    </div>
  </div>
  <div class="close-note hid">
    <img src="//web.archive.org/web/20120713022922im_/http://s.ytimg.com/yt/img/pixel-vfl3z5WfW.gif" class="close-button">
  </div>

  </div>

  </div>


  

  </div>
  <!-- end page -->
    
    
     <script id="js-618049471" src="/yts/jsbin/www-core-vfl63tHg3.js" data-loaded="true"></script>


  <script>
        yt.setConfig({
      'XSRF_TOKEN': 'X4rMO-yymz81AuRiV8o4_ZD9IzR8MTM0MjIzMjk2MkAxMzQyMTQ2NTYy',
      'XSRF_FIELD_NAME': 'session_token'
    });
    yt.pubsub.subscribe('init', yt.www.xsrf.populateSessionToken);

    yt.setConfig('XSRF_REDIRECT_TOKEN', 'VhGFWV5gyWx5UBS5sEdQgY9Bijx8MTM0MjIzMjk2MkAxMzQyMTQ2NTYy');

    yt.setConfig({
      'LOGGED_IN': false,
      'SESSION_INDEX': null,


      'FEEDBACK_LOCALE_LANGUAGE': "en",
      'FEEDBACK_LOCALE_EXTRAS': {"experiments": "904510,914061,900203,907217,907335,921602,919306,922600,919316,919804,924500,906831,924700,913542,919324,920706,924402,907344,912706,902518", "accept_language": null}    });
  </script>

  
  
  
    




  <script>yt.www.thumbnaildelayload.init(0);</script>

  <script>
    


  yt.setMsg({
    'LIST_CLEARED': "List cleared",
    'PLAYLIST_VIDEO_DELETED': "Video deleted.",
    'ERROR_OCCURRED': "Sorry, an error occurred.",
    'NEXT_VIDEO_TOOLTIP': "Next video:\u003cbr\u003e \u0026#8220;${next_video_title}\u0026#8221;",
    'NEXT_VIDEO_NOTHUMB_TOOLTIP': "Next video",
    'SHOW_PLAYLIST_TOOLTIP': "Show playlist",
    'HIDE_PLAYLIST_TOOLTIP': "Hide playlist",
    'AUTOPLAY_ON_TOOLTIP': "Turn autoplay off",
    'AUTOPLAY_OFF_TOOLTIP': "Turn autoplay on",
    'SHUFFLE_ON_TOOLTIP': "Turn shuffle off",
    'SHUFFLE_OFF_TOOLTIP': "Turn shuffle on",
    'PLAYLIST_BAR_PLAYLIST_SAVED': "Playlist saved!",
    'PLAYLIST_BAR_ADDED_TO_FAVORITES': "Added to favorites",
    'PLAYLIST_BAR_ADDED_TO_PLAYLIST': "Added to playlist",
    'PLAYLIST_BAR_ADDED_TO_QUEUE': "Added to queue",
    'AUTOPLAY_WARNING1': "Next video starts in 1 second...",
    'AUTOPLAY_WARNING2': "Next video starts in 2 seconds...",
    'AUTOPLAY_WARNING3': "Next video starts in 3 seconds...",
    'AUTOPLAY_WARNING4': "Next video starts in 4 seconds...",
    'AUTOPLAY_WARNING5': "Next video starts in 5 seconds...",
    'UNDO_LINK': "Undo"  });


  yt.setConfig({
    'DRAGDROP_BINARY_URL': "\/\/web.archive.org\/web\/20120713022922\/http:\/\/s.ytimg.com\/yt\/jsbin\/www-dragdrop-vflNekzd4.js",
    'PLAYLIST_BAR_PLAYING_INDEX': -1,
    'LIST_COPY_ON_EDIT_ENABLED': false  });

    yt.setAjaxToken('addto_ajax_logged_out', "BD4p470kYRbtei3_0v1kOwW4H1l8MEAxMzQyMTQ2NTYy");

    yt.pubsub.subscribe('init', yt.www.lists.init);








      yt.pubsub.subscribe('init', function() {
        yt.net.scriptloader.load("\/\/web.archive.org\/web\/20120713022922\/http:\/\/s.ytimg.com\/yt\/jsbin\/www-searchbox-vflbvaV-1.js", function() {
          
      if (_gel('masthead-search')) {
        yt.setTimeout(function() {
          searchbox.yt.install(_gel('masthead-search'),
              _gel('masthead-search')["search_query"],
              "en",
              "us",
              false,
              '',
              '',
              null,
              null,
              "Suggestion dismissed",
              "Dismiss",
              -1,
              {});
        }, 100);
      }

        });
      });





  </script>

  <script>

    yt.setMsg({
      'ADDTO_WATCH_LATER_ADDED': "Added",
      'ADDTO_WATCH_LATER_ERROR': "Error"
    });

    yt.pubsub.subscribe('init', yt.www.lists.addtowatchlater.init);
  </script>

  

  

  



<iframe class="gssb_k" style="display: none;" allow="autoplay 'self'; fullscreen 'self'"></iframe><table cellspacing="0" cellpadding="0" class="gstl_0 gssb_c" style="width: 379px; display: none; top: 46px; left: 182px; position: absolute;"><tbody><tr><td class="gssb_f"></td><td class="gssb_e" style="width: 100%;"></td></tr></tbody></table></body></html>