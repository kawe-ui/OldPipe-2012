<?php
/**
 * watch_actions_ajax.php — лайк / дизлайк / снять оценку (контракт 2012)
 *
 * query:  action_like_video=1 | action_dislike_video=1 | action_indifferent_video=1
 *         + video_id, plid
 * body:   session_token, screen
 * ответ:  XML <root><return_code>0</return_code>...</root>
 */

// буфер ДО require: warning/notice из include не должны ломать XML
ob_start();

require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php';
if (is_file($_SERVER['DOCUMENT_ROOT'] . '/includes/auth.inc.php')) {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/auth.inc.php';
}

function wa_xml(int $code, string $msg = '', string $html = '', ?int $likes = null, ?int $dislikes = null, int $http = 0): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($http > 0 ? $http : ($code === 0 ? 200 : 400));
    header('Content-Type: text/xml; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');

    $safeMsg  = $msg  !== '' ? '<error_message><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $msg) . ']]></error_message>' : '';
    $safeHtml = $html !== '' ? '<html_content><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $html) . ']]></html_content>' : '';
    $likesXml = $likes !== null ? '<like_count>' . (int)$likes . '</like_count>' : '';
    $dislikesXml = $dislikes !== null ? '<dislike_count>' . (int)$dislikes . '</dislike_count>' : '';

    echo '<?xml version="1.0" encoding="UTF-8"?>'
       . '<root><return_code>' . (int)$code . '</return_code>'
       . $safeMsg
       . $safeHtml
       . $likesXml
       . $dislikesXml
       . '</root>';
    exit;
}

function wa_confirm_html(string $message): string {
    $safe = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<div class="yt-alert yt-alert-naked yt-alert-success  ">'
         . '<div class="yt-alert-icon"><img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon"></div>'
         . '<div class="yt-alert-content" role="alert"><span class="yt-alert-vertical-trick"></span>'
         . '<div class="yt-alert-message">' . $safe . '</div>'
         . '</div></div>';
}

function wa_token_ok(?string $token): bool {
    $token = trim((string)$token);
    if ($token === '') {
        return false;
    }
    // hash_equals + проверка Origin — внутри yt_session_token_valid()
    return yt_session_token_valid($token);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    wa_xml(1, 'POST only', '', null, null, 405);
}

$token = $_POST['session_token'] ?? '';
if (!wa_token_ok(is_string($token) ? $token : null)) {
    wa_xml(1, 'Bad token', '', null, null, 403);
}

// ── Subscribe / Unsubscribe ──────────────────────────────────────────────────
$doSub = isset($_GET['action_subscribe']) || isset($_POST['action_subscribe']);
$doUnsub = isset($_GET['action_unsubscribe']) || isset($_POST['action_unsubscribe']);
if ($doSub || $doUnsub) {
    $channelId = trim((string)($_POST['channel_id'] ?? $_GET['channel_id'] ?? $_POST['subscription_value'] ?? $_GET['subscription_value'] ?? ''));
    if (!preg_match('/^UC[A-Za-z0-9_-]{22}$/', $channelId)) {
        wa_xml(1, 'Invalid channel.');
    }
    if (!function_exists('yt_should_auth') || !yt_should_auth()) {
        wa_xml(1, 'Sign in to subscribe.', '', null, null, 401);
    }
    $ok = $doSub
        ? (function_exists('yt_action_subscribe') && yt_action_subscribe($channelId))
        : (function_exists('yt_action_unsubscribe') && yt_action_unsubscribe($channelId));
    if (!$ok) {
        wa_xml(1, $doSub ? 'Could not subscribe.' : 'Could not unsubscribe.');
    }
    $msg = $doSub ? 'Subscribed!' : 'Unsubscribed.';
    wa_xml(0, '', wa_confirm_html($msg));
}

// ── Post comment ─────────────────────────────────────────────────────────────
if (isset($_GET['action_add_comment']) || isset($_POST['action_add_comment'])) {
    $videoId = trim((string)($_POST['video_id'] ?? $_GET['video_id'] ?? $_POST['v'] ?? $_GET['v'] ?? ''));
    $text = trim((string)($_POST['comment'] ?? $_POST['comment_text'] ?? $_POST['text'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
        wa_xml(1, 'Invalid video.');
    }
    if ($text === '') {
        wa_xml(1, 'Comment cannot be empty.');
    }
    if (!function_exists('yt_should_auth') || !yt_should_auth()) {
        wa_xml(1, 'Sign in to post a comment.', '', null, null, 401);
    }
    $cid = function_exists('yt_action_comment_create') ? yt_action_comment_create($videoId, $text) : null;
    if ($cid === null) {
        wa_xml(1, 'Could not post comment. Try again later.');
    }
    $safeText = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $html = '<li class="comment yt-tile-default" data-id="' . htmlspecialchars($cid, ENT_QUOTES) . '">'
          . '<div class="comment-body"><div class="comment-text" dir="ltr"><p>' . $safeText . '</p></div></div></li>';
    wa_xml(0, '', $html);
}

// ── Comment like / dislike ───────────────────────────────────────────────────
$cLike = isset($_GET['action_like_comment']) || isset($_POST['action_like_comment']);
$cDis  = isset($_GET['action_dislike_comment']) || isset($_POST['action_dislike_comment']);
$cRem  = isset($_GET['action_remove_comment_rating']) || isset($_POST['action_remove_comment_rating']);
if ($cLike || $cDis || $cRem) {
    $commentId = trim((string)($_POST['comment_id'] ?? $_GET['comment_id'] ?? $_POST['lc'] ?? ''));
    if ($commentId === '') {
        wa_xml(1, 'Missing comment id.');
    }
    if (!function_exists('yt_should_auth') || !yt_should_auth()) {
        wa_xml(1, 'Sign in to rate comments.', '', null, null, 401);
    }
    $act = $cLike ? 'like' : ($cDis ? 'dislike' : 'remove');
    $ok = function_exists('yt_action_comment_rate') && yt_action_comment_rate($commentId, $act);
    if (!$ok) {
        wa_xml(1, 'Could not rate comment.');
    }
    wa_xml(0, '', wa_confirm_html('Thanks for the feedback!'));
}

// ── video_id обязателен только для счётчиков и оценки видео ──────────────────
$videoId = trim((string)($_GET['video_id'] ?? $_POST['video_id'] ?? ''));
if ($videoId === '' || !preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
    wa_xml(1, 'Bad request');
}

// ── Real like counts from InnerTube (action_video_counts) ───────────────────
if (isset($_GET['action_video_counts']) || isset($_POST['action_video_counts'])) {
    if (function_exists('yt_session_start')) {
        yt_session_start();
    } elseif (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    $c = function_exists('yt_get_video_rating_counts') ? yt_get_video_rating_counts($videoId) : null;
    if (!is_array($c)) {
        wa_xml(1, 'Counts unavailable');
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/xml; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<?xml version="1.0" encoding="UTF-8"?><root><return_code>0</return_code>'
       . '<like_count_like>'    . (int)($c['likes_if_like'] ?? 0)    . '</like_count_like>'
       . '<like_count_none>'    . (int)($c['likes_if_none'] ?? 0)    . '</like_count_none>'
       . '<like_count_dislike>' . (int)($c['likes_if_dislike'] ?? 0) . '</like_count_dislike>'
       . '</root>';
    exit;
}

// ── Video like / dislike / remove ────────────────────────────────────────────
$rating = isset($_GET['action_like_video']) || isset($_POST['action_like_video'])
    ? 'like'
    : (isset($_GET['action_dislike_video']) || isset($_POST['action_dislike_video'])
        ? 'dislike'
        : (isset($_GET['action_indifferent_video']) || isset($_POST['action_indifferent_video'])
            ? 'none'
            : ''));

if ($rating === '') {
    wa_xml(1, 'Bad request');
}

// Before any rating logic, explicitly start the session
if (function_exists('yt_session_start')) {
    yt_session_start();
} elseif (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

if (!function_exists('yt_action_rate') || !yt_action_rate($videoId, $rating)) {
    wa_xml(1, 'Could not save your rating. Sign in and try again.');
}

$sessKey = 'video_rating_' . $videoId;
if ($rating === 'none') {
    unset($_SESSION[$sessKey]);
} else {
    $_SESSION[$sessKey] = $rating;
}

$confirm = [
    'like'    => 'You like this video. Added to your Liked videos.',
    'dislike' => 'You dislike this video.',
    'none'    => '',
][$rating];

$newLikes = null;
$newDislikes = null;
if (function_exists('yt_get_video_rating_counts')) {
    $counts = yt_get_video_rating_counts($videoId);
    if (is_array($counts)) {
        $k = ['like' => 'likes_if_like', 'dislike' => 'likes_if_dislike', 'none' => 'likes_if_none'][$rating];
        $newLikes = isset($counts[$k]) ? (int)$counts[$k] : null;
    }
}

wa_xml(0, '', $confirm !== '' ? wa_confirm_html($confirm) : '', $newLikes, $newDislikes);