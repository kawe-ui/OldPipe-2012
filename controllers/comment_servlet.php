<?php
declare(strict_types=1);

while (ob_get_level() > 0) {
    ob_end_clean();
}
ob_start();

require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php';

function cs_xml(int $code, string $strCode, string $html = '', string $errorMessage = ''): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: text/xml; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-OldPipe-Comment: 1');
    }
    echo '<?xml version="1.0" encoding="UTF-8"?><root>'
       . '<return_code>' . $code . '</return_code>'
       . '<str_code>' . htmlspecialchars($strCode, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</str_code>'
       . ($errorMessage !== '' ? '<error_message>' . htmlspecialchars($errorMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</error_message>' : '')
       . ($html !== '' ? '<html_content><![CDATA[' . $html . ']]></html_content>' : '')
       . '</root>';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    cs_xml(1, 'FAILED', '', 'Invalid request method');
}
if (!isset($_GET['add_comment']) && !isset($_POST['add_comment'])) {
    cs_xml(1, 'FAILED', '', 'Missing add_comment flag');
}

$token = $_POST['session_token'] ?? '';
if ($token === '' || $token === null) {
    $token = $_SERVER['HTTP_X_YOUTUBE_SESSION_TOKEN'] ?? '';
}
$token = is_string($token) ? trim($token) : '';
if ($token === '' || !function_exists('yt_session_token_valid') || !yt_session_token_valid($token)) {
    error_log('[comment_servlet] invalid session_token');
    cs_xml(1, 'FAILED', '', 'Session token invalid');
}

$videoId     = trim((string)($_POST['video_id'] ?? $_POST['v'] ?? ''));
$text        = trim((string)($_POST['comment'] ?? ''));
$parentId    = trim((string)($_POST['reply_parent_id'] ?? $_POST['parent_id'] ?? $_POST['id'] ?? ''));
$replyParams = trim((string)($_POST['reply_params'] ?? ''));

if ($videoId === '' || $text === '') {
    cs_xml(1, 'FAILED', '', 'Empty video_id or comment');
}
if ((function_exists('mb_strlen') ? mb_strlen($text) : strlen($text)) > 500) {
    cs_xml(1, 'FAILED', '', 'Comment exceeds 500 characters');
}
if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
    cs_xml(1, 'FAILED', '', 'Invalid video_id');
}

$createdId = null;
$err = function_exists('yt_action_comment')
    ? yt_action_comment($videoId, $text, $parentId !== '' ? $parentId : '', $replyParams, $createdId)
    : 'no_yt_action_comment';

if ($err !== null) {
    error_log('[comment_servlet] yt_action_comment failed: ' . $err);
    cs_xml(1, 'FAILED', '', $err);
}

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$acct      = function_exists('yt_account_info') ? yt_account_info() : [];
$author    = is_array($acct) ? (string)($acct['name'] ?? 'You') : 'You';
$channelId = is_array($acct) ? (string)($acct['channelId'] ?? '') : '';
$authorUrl = $channelId !== '' ? '/channel/' . $channelId : '/';
$localId   = ($createdId !== null && $createdId !== '') ? $createdId : ('local-' . bin2hex(random_bytes(6)));

$h = static function (string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$html =
  '<li class="comment yt-tile-default" data-author-id="' . $h($channelId) . '" data-id="' . $h($localId) . '" data-author="' . $h($author) . '" data-score="0">'
. '<div class="comment-body"><div class="content-container"><div class="content">'
. '<div class="comment-text" dir="ltr"><p>' . $h($text) . '</p></div>'
. '<p class="metadata"><span class="author ">'
. '<a href="' . $h($authorUrl) . '" class="yt-uix-sessionlink yt-user-name " dir="ltr">' . $h($author) . '</a>'
. '</span><span class="time" dir="ltr">just now</span></p>'
. '</div></div></div></li>';

cs_xml(0, 'OK', $html);