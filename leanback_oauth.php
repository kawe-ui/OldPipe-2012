<?php
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
$allow = htmlspecialchars((string)($_GET['allowFrom'] ?? ''), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>YouTube</title>
  <style>
    html, body { margin: 0; background: transparent; color: #888; font: 12px sans-serif; }
  </style>
</head>
<body>
  <script>
  // no-op bridge so parent leanback does not throw on missing yt.www.leanbackoauth
  var yt = window.yt || (window.yt = {});
  yt.www = yt.www || {};
  yt.www.leanbackoauth = yt.www.leanbackoauth || {
    init: function () {}
  };
  yt.pubsub = yt.pubsub || { subscribe: function () {} };
  yt.setAjaxToken = yt.setAjaxToken || function () {};
  if (yt.pubsub && yt.pubsub.subscribe) {
    yt.pubsub.subscribe('init', function () {
      try { yt.www.leanbackoauth.init(); } catch (e) {}
    });
  }
  </script>
</body>
</html>