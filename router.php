<?php
declare(strict_types=1);

$uriPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$docRoot = __DIR__;

$protectedDirs = '#^/(?:includes|models|controllers|views|router|vendor|cache|scripts|node_modules)(?:/|$)#i';
$dotfiles = '#(?:^|/)\.#';
$cookieFiles  = '#cookies[^/]*\.txt$#i';

if (preg_match($protectedDirs, $uriPath) === 1 || preg_match($dotfiles, $uriPath) === 1 || preg_match($cookieFiles, $uriPath) === 1) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not Found';
    return true;
}

if ($uriPath !== '/') {
    $candidate = realpath($docRoot . $uriPath);
    $rootReal = realpath($docRoot);
    if (
        $candidate !== false
        && $rootReal !== false
        && str_starts_with($candidate, $rootReal)
        && is_file($candidate)
    ) {
        return false;
    }
}

require $docRoot . '/index.php';
return true;
