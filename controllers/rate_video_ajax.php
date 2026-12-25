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

function _rate_out(array $data, int $status = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        _rate_out(['ok' => false, 'error' => 'Method not allowed'], 405);
    }

    $token   = (string)($_POST['session_token'] ?? '');
    $videoId = trim((string)($_POST['v'] ?? ''));
    $rating  = (string)($_POST['rating'] ?? 'none');

    if (function_exists('yt_session_token_valid') && !yt_session_token_valid($token)) {
        _rate_out(['ok' => false, 'error' => 'Invalid session token'], 403);
    }

    if (!yt_valid_video_id($videoId) || !in_array($rating, ['like', 'dislike', 'none'], true)) {
        _rate_out(['ok' => false, 'error' => 'Invalid input'], 400);
    }

    if (!function_exists('yt_should_auth') || !yt_should_auth()) {
        _rate_out(['ok' => false, 'error' => 'Sign in required'], 401);
    }

    if (function_exists('yt_session_start')) {
        yt_session_start();
    } elseif (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }

    $ok = yt_action_rate($videoId, $rating);
    if (!$ok) {
        $err = yt_innertube_last_error();
        error_log('[rate_video_ajax] yt_action_rate failed: ' . json_encode($err));
        _rate_out(['ok' => false, 'error' => 'Failed to update rating'], 502);
    }

    $sessKey = 'video_rating_' . $videoId;
    if ($rating === 'none') {
        unset($_SESSION[$sessKey]);
    } else {
        $_SESSION[$sessKey] = $rating;
    }

    _rate_out([
        'ok'     => true,
        'rating' => $rating,
    ]);
} catch (Throwable $e) {
    error_log('[rate_video_ajax] ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    _rate_out(['ok' => false, 'error' => 'Server error'], 500);
}