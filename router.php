<?php
declare(strict_types=1);

$uriPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$docRoot = __DIR__;

if ($uriPath !== '/') {
    $candidate = realpath($docRoot . $uriPath);
    $rootReal = realpath($docRoot);
    if ($candidate !== false && $rootReal !== false && str_starts_with($candidate, $rootReal) && is_file($candidate)) {
        return false;
    }
}

if ($uriPath === '/ServiceLogin') {
    require $docRoot . '/ServiceLogin.php';
    return true;
}

if ($uriPath === '/ServiceLoginAuth') {
    require $docRoot . '/ServiceLoginAuth.php';
    return true;
}

if (in_array(strtolower($uriPath), ['/logout', '/logout/'], true)) {
    require $docRoot . '/logout.php';
    return true;
}

require $docRoot . '/index.php';
return true;