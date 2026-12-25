<?php
declare(strict_types=1);

ini_set('display_errors', '0');
if (ob_get_level() === 0) {
    ob_start();
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once $_SERVER['DOCUMENT_ROOT'] . '/models/api.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php';

function _get_rate_out(array $data, int $status = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$videoId = trim((string)($_GET['v'] ?? ''));
if (!yt_valid_video_id($videoId)) {
    _get_rate_out(['ok' => false, 'rating' => null], 400);
}

if (!function_exists('yt_should_auth') || !yt_should_auth()) {
    _get_rate_out(['ok' => true, 'rating' => null]);
}

$rating = null;
if (!empty($_GET['live']) && function_exists('yt_get_video_rating_live')) {
    $live = yt_get_video_rating_live($videoId);
    if ($live === 'like' || $live === 'dislike' || $live === 'none') {
        if (function_exists('yt_rating_cache_set')) {
            yt_rating_cache_set($videoId, $live);
        }
        $rating = ($live === 'like' || $live === 'dislike') ? $live : 'none';
    }
}

if ($rating === null && function_exists('yt_get_video_rating')) {
    $cached = function_exists('yt_rating_cache_get') ? yt_rating_cache_get($videoId) : null;
    if (is_array($cached) && in_array($cached['r'] ?? '', ['like', 'dislike', 'none'], true)) {
        $rating = (string)$cached['r'];
    } else {
        $r = yt_get_video_rating($videoId);
        $rating = ($r === 'like' || $r === 'dislike') ? $r : 'none';
    }
}

_get_rate_out([
    'ok'     => true,
    'rating' => $rating,
]);