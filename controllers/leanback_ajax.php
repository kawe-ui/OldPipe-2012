<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-cache');

$action = strtolower(trim((string)($_GET['action'] ?? $_POST['action'] ?? '')));
if ($action === '' || $action === '1') {
    foreach ($_GET as $k => $v) {
        $key = strtolower((string)$k);
        if (strpos($key, 'action_') === 0) {
            $action = substr($key, strlen('action_'));
            break;
        }
        if ($key === 'action' && is_string($v) && $v !== '' && $v !== '1') {
            $action = strtolower($v);
            break;
        }
    }
}

switch ($action) {
    case 'user_info':
        $usersRaw = (string)($_GET['users'] ?? '');
        $users = array_values(array_filter(array_map('trim', explode(',', $usersRaw)), static fn($u) => $u !== ''));
        $out = [];
        foreach ($users as $u) {
            $safe = preg_replace('/[^A-Za-z0-9_\-\.]/', '', $u);
            if ($safe === '') {
                continue;
            }
            $out[] = [
                'username' => $safe,
                'display_username' => $safe,
                'title' => $safe,
                'profile_image_url' => '',
                'thumbnail' => '',
            ];
        }
        echo json_encode(['users' => $out], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;

    case 'user_playlists':
        echo json_encode(['playlists' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;

    default:
        echo json_encode(['ok' => true, 'action' => $action, 'error' => null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
}
