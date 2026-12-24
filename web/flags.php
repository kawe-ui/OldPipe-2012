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
    // Safe timing tick - prevents errors if yt.timing.tick is not yet available
    function oldpipe_timing_tick(label) {
        if (window.yt && window.yt.timing && typeof window.yt.timing.tick === 'function') {
            window.yt.timing.tick(label);
        }
    }
    
    if (window.yt.timing) { oldpipe_timing_tick("js_head"); }
  </script>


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
    if (window.yt.timing) { yt.timing.tick("js_page"); }
  </script>


  <script>

  </script>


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
  </script>


  <script>
    yt.setConfig({
      'DRAGDROP_BINARY_URL': "\/yts\/jsbin\/www-dragdrop-vflVtCQG3.js",
      'PLAYLIST_BAR_PLAYING_INDEX': -1
    });

    yt.setAjaxToken('addto_ajax_logged_out', "2980s-6wm9fmz4X3IdrxF3DzaBF8MTM1MjI0Nzg3OEAxMzUyMTYxNDc4");

    yt.pubsub.subscribe('init', yt.www.lists.init);
  </script>


 



  <script>
    yt.setMsg({
      'ADDTO_WATCH_LATER_ADDED': "Added",
      'ADDTO_WATCH_LATER_ERROR': "Error"
    });
  </script>


 

  <script>
    if (window.yt.timing) { oldpipe_timing_tick("js_foot"); }
  </script>


 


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