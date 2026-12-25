<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.inc.php';
require_once __DIR__ . '/../includes/auth_bridge.inc.php';
require_once __DIR__ . '/../includes/cookie_auth.inc.php';

$continue = (string)($_POST['continue'] ?? $_GET['continue'] ?? '/');
if ($continue === '' || $continue[0] !== '/' || str_starts_with($continue, '//')) {
    $continue = '/';
}

$host = (string)($_SERVER['HTTP_HOST'] ?? 'www.youtube.com');
$hostName = (string)(parse_url('http://' . $host, PHP_URL_HOST) ?? $host);
if ($hostName === '' || !in_array(strtolower($hostName), ['www.youtube.com', 'youtube.com'], true)) {
    $hostName = 'www.youtube.com';
}

$scheme = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
$continueUrl = $scheme . '://' . $hostName . $continue;

$loginUrl = 'https://accounts.google.com/ServiceLogin?' . http_build_query([
    'service'  => 'youtube',
    'continue' => $continueUrl,
], '', '&', PHP_QUERY_RFC3986);

header('Cache-Control: no-store');
header('Location: ' . $loginUrl, true, 302);
exit;