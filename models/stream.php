<?php
declare(strict_types=1);

$videoId = (string)($_GET['video_id'] ?? $_GET['v'] ?? '');
if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Invalid video_id'], JSON_UNESCAPED_SLASHES);
    exit;
}

$qs = $_GET;
$qs['video_id'] = $videoId;
unset($qs['v']);
$target = '/get_video.php?' . http_build_query($qs, '', '&', PHP_QUERY_RFC3986);
header('Location: ' . $target, true, 302);
exit;
