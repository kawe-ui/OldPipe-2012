<?php require_once ($_SERVER['DOCUMENT_ROOT'] . '/includes/flags.php'); ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Flags - OldPipe</title>
  <link id="css-617957165" rel="stylesheet" href="/yts/cssbin/www-core-vflJ0FjpG.css">
</head>
<body class="ltr site-center-aligned">

  <?php require_once ($_SERVER['DOCUMENT_ROOT'] . '/includes/header.php'); ?>

  <div id="page">
    <div id="content">

      <div class="yt-default">
        <h1 class="yt">Flags</h1>
        <p class="yt grayText">Experimental features and toggles for OldPipe. Changes are saved in this browser and take effect the next time a page loads.</p>
      </div>

      <div id="flags-alert" class="yt-alert yt-alert-default yt-alert-success hid" role="status">
        <div class="yt-alert-content" id="flags-alert-text"></div>
      </div>

      <hr class="yt-horizontal-rule">

      <div class="yt-grid-container">
        <div class="yt-grid-box">

          <!-- Sidebar -->
          <div class="yt-grid-5">
            <div class="yt-tile-static" id="flags-categories"></div>
            <div style="margin-top:10px">
              <button type="button" class="yt-uix-button yt-uix-button-default" id="flags-export"><span class="yt-uix-button-content">Export</span></button>
              <button type="button" class="yt-uix-button yt-uix-button-default" id="flags-import"><span class="yt-uix-button-content">Import</span></button>
              <button type="button" class="yt-uix-button yt-uix-button-destructive" id="flags-reset"><span class="yt-uix-button-content">Reset all</span></button>
              <input type="file" id="flags-file" accept="application/json" class="hid">
            </div>
          </div>

          <!-- Main -->
          <div class="yt-grid-19">
            <div class="yt-tile-static" id="flags-toolbar">
              <input type="text" id="flags-search" class="yt-uix-form-input-text" placeholder="Search flags" autocomplete="off">
              <label>
                <span class="yt-uix-form-input-checkbox-container"><input type="checkbox" id="flags-only-changed"><span class="yt-uix-form-input-checkbox-element"></span></span>
                Show only changed
              </label>
              <span id="flags-count" class="floatR grayText smallText"></span>
            </div>

            <div class="yt-tile-static" id="flags-list" style="margin-top:10px"></div>
            <p id="flags-empty" class="yt alignC grayText hid">No flags match your search.</p>
          </div>

        </div>
      </div>

    </div>
  </div>

  <?php require_once ($_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php'); ?>

  <script>window.OLDPIPE_FLAGS = <?php echo json_encode(flags_defs(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;</script>
  <script src="/yts/jsbin/www-flags.w809378.js?v=<?php echo @filemtime($_SERVER['DOCUMENT_ROOT'] . '/yts/jsbin/www-flags.w809378.js') ?: time(); ?>"></script>

  <script id="js-618049471" src="/yts/jsbin/www-core-vfl63tHg3.js" data-loaded="true"></script>


  <script>
    yt.setConfig({
      'XSRF_TOKEN': 'MB0aEytuxeqBoS2KFscpI2snohB8MTM1MjI0Nzg3OEAxMzUyMTYxNDc4',
      'XSRF_FIELD_NAME': 'session_token'
    });

    yt.setConfig('XSRF_REDIRECT_TOKEN', 'sV8OkkIdiWqnXopCKkJVMpjJlrh8MTM1MjI0Nzg3OEAxMzUyMTYxNDc4');

    yt.setConfig({
      'EVENT_ID': "CJnt54SKubMCFYwTIQodgnQ9eQ==",
      'CURRENT_URL': "http:\/\/www.youtube.com\/",
      'LOGGED_IN': false,
      'SESSION_INDEX': null,

      'WATCH_CONTEXT_CLIENTSIDE': false,

      'FEEDBACK_LOCALE_LANGUAGE': "en",
      'FEEDBACK_LOCALE_EXTRAS': { "logged_in": false, "experiments": "927103,911614,907519,922401,920704,912806,927201,925003,913546,913556,920201,900816,911112,901451", "guide_subs": "NA", "accept_language": null }
    });
  </script>


  <script>
    if (window.yt.timing) { yt.timing.tick("js_head"); }    </script>

  <script>
    _gel('masthead-search-term').focus();
    yt.setConfig('GUIDE_VERSION', 1);
  </script>

  <script>
    yt.setMsg('FLASH_UPGRADE', "\u003cdiv class=\"yt-alert yt-alert-default yt-alert-error  yt-alert-player\"\u003e  \u003cdiv class=\"yt-alert-icon\"\u003e\n    \u003cimg s\u0072c=\"\/yts\/img\/pixel-vfl3z5WfW.gif\" class=\"icon master-sprite\" alt=\"Alert icon\"\u003e\n  \u003c\/div\u003e\n\u003cdiv class=\"yt-alert-buttons\"\u003e\u003c\/div\u003e\u003cdiv class=\"yt-alert-content\" role=\"alert\"\u003e    \u003cspan class=\"yt-alert-vertical-trick\"\u003e\u003c\/span\u003e\n    \u003cdiv class=\"yt-alert-message\"\u003e\n            You need to upgrade your Adobe Flash Player to watch this video. \u003cbr\u003e \u003ca href=\"http:\/\/get.adobe.com\/flashplayer\/\"\u003eDownload it from Adobe.\u003c\/a\u003e\n    \u003c\/div\u003e\n\u003c\/div\u003e\u003c\/div\u003e");
    yt.setConfig({
      'PLAYER_CONFIG': { "url": "\/yts\/swf\/masthead_child-vflRMMO6_.swf", "min_version": "8.0.0", "args": { "enablejsapi": 1 }, "url_v9as2": "", "params": { "bgcolor": "#FFFFFF", "allowfullscreen": "false", "allowscriptaccess": "always" }, "attrs": { "width": "1", "id": "masthead_child", "height": "1" }, "url_v8": "", "html5": false }
    });

    yt.flash.embed("masthead_child_div", yt.getConfig('PLAYER_CONFIG'));
  </script>



  <script id="js-2464382393" src="/yts/jsbin/www-guide-vflYBwsId.js" data-loaded="true"></script>



  <script>
    window.masthead = new yt.www.ads.MastheadAd(
      "ktzusH81JSs",
      true);

    yt.www.guide.init();


  </script>

  <script>
    if (window.yt.timing) { yt.timing.tick("js_page"); }    </script>

  <script>
    yt.setConfig('TIMING_ACTION', "glo");    </script>





  <script>yt.setConfig('THUMB_DELAY_LOAD_BUFFER', 300);</script>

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
      'UNDO_LINK': "Undo"
    });


    yt.setConfig({
      'DRAGDROP_BINARY_URL': "\/yts\/jsbin\/www-dragdrop-vflVtCQG3.js",
      'PLAYLIST_BAR_PLAYING_INDEX': -1
    });

    yt.setAjaxToken('addto_ajax_logged_out', "2980s-6wm9fmz4X3IdrxF3DzaBF8MTM1MjI0Nzg3OEAxMzUyMTYxNDc4");

    yt.pubsub.subscribe('init', yt.www.lists.init);






    yt.events.listen(_gel('masthead-search-term'), 'focus', yt.www.home.ads.workaroundReset);



    yt.setConfig({ 'SBOX_JS_URL': "\/yts\/jsbin\/www-searchbox-vflWtMugU.js", 'SBOX_SETTINGS': { "CLOSE_ICON_URL": "\/yts\/img\/icons\/close-vflrEJzIW.png", "SHOW_CHIP": false, "PSUGGEST_TOKEN": null, "REQUEST_DOMAIN": "us", "EXPERIMENT_ID": -1, "SESSION_INDEX": null, "HAS_ON_SCREEN_KEYBOARD": false, "CHIP_PARAMETERS": {}, "REQUEST_LANGUAGE": "en" }, 'SBOX_LABELS': { "SUGGESTION_DISMISS_LABEL": "Dismiss", "SUGGESTION_DISMISSED_LABEL": "Suggestion dismissed" } });





  </script>

  <script>
    yt.setMsg({
      'ADDTO_WATCH_LATER_ADDED': "Added",
      'ADDTO_WATCH_LATER_ERROR': "Error"
    });
  </script>



  <script>
    if (window.yt.timing) { yt.timing.tick("js_foot"); }    </script>







  <iframe class="gstl_0 gssb_k" style="display: none; top: 45px; left: 0px; height: 0px;"
    allow="autoplay 'self'; fullscreen 'self'"></iframe>
  <table cellspacing="0" cellpadding="0" class="gstl_0 gssb_c"
    style="width: 462px; display: none; top: 45px; position: absolute; left: 164px;">
    <tbody>
      <tr>
        <td class="gssb_f"></td>
        <td class="gssb_e" style="width: 100%;"></td>
      </tr>
    </tbody>
  </table>
</body>

</html>