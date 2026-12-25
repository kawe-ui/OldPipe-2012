<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.inc.php';

if (!yt_session_start()) {
    http_response_code(500);
    exit('The login session could not be opened.');
}

$continue = (string)($_GET['continue'] ?? $_GET['next'] ?? $_POST['continue'] ?? $_POST['next'] ?? '/');
if (
    $continue === ''
    || $continue[0] !== '/'
    || str_starts_with($continue, '//')
    || str_contains($continue, '\\')
    || preg_match('/[\r\n]/', $continue)
) {
    $continue = '/';
}

function yt_logout_domains(): array
{
    $hosts = ['www.youtube.com'];
    foreach (['HTTP_X_FORWARDED_HOST', 'HTTP_HOST'] as $key) {
        $h = strtolower(trim(explode(',', (string)($_SERVER[$key] ?? ''))[0]));
        $h = (string)preg_replace('/:\d+$/', '', $h);
        if ($h !== '') {
            $hosts[] = $h;
        }
    }

    $domains = ['']; // host-only кука
    foreach (array_unique($hosts) as $host) {
        if (filter_var($host, FILTER_VALIDATE_IP) || !str_contains($host, '.')) {
            continue; 
        }
        $labels = explode('.', $host);
        while (count($labels) >= 2) {
            $domains[] = implode('.', $labels);   
            array_shift($labels);
        }
    }
    return array_values(array_unique($domains));
}

function yt_logout_secure(): bool
{
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $host = strtolower((string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? ''));
    return $https || str_contains($host, 'youtube.com');
}
function yt_expire_cookie(string $name, array $domains, bool $secure): void
{
    if (!isset($_COOKIE[$name]) || !preg_match('/^[A-Za-z0-9_\-]+$/', $name)) {
        return;
    }
    $needSecure = $secure || str_starts_with($name, '__Secure-') || str_starts_with($name, '__Host-');

    foreach ($domains as $domain) {
        if (str_starts_with($name, '__Host-') && $domain !== '') {
            continue;
        }
        $h = 'Set-Cookie: ' . $name . '=; Max-Age=0; Path=/';
        if ($domain !== '') {
            $h .= '; Domain=' . $domain;
        }
        if ($needSecure) {
            $h .= '; Secure';
        }
        header($h, false);
    }
    unset($_COOKIE[$name]);
}

$domains = yt_logout_domains();
$secure  = yt_logout_secure();

$sessionName = session_name();
$_SESSION = [];
session_unset();
session_destroy();

yt_expire_cookie($sessionName, $domains, $secure);

$authCookies = ['yt_auth'];
if (function_exists('yt_cookie_names')) {
    $authCookies = array_merge(
        $authCookies,
        array_diff(yt_cookie_names(), ['PREF', 'VISITOR_INFO1_LIVE', 'YSC'])
    );
}
$authCookies = array_unique(array_merge($authCookies, [
    'SID', 'HSID', 'SSID', 'APISID', 'SAPISID',
    '__Secure-1PSID', '__Secure-3PSID',
    '__Secure-1PSIDTS', '__Secure-3PSIDTS',
    '__Secure-1PSIDCC', '__Secure-3PSIDCC',
    '__Secure-1PAPISID', '__Secure-3PAPISID',
    'SIDCC', 'LOGIN_INFO',
]));
foreach ($authCookies as $cookieName) {
    yt_expire_cookie((string)$cookieName, $domains, $secure);
}

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Location: ' . $continue, true, 303);
exit;
