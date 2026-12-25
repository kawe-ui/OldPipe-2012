<?php
declare(strict_types=1);

function yt_stream_proxy_url(): string
{
    if (!defined('PROXY_HOST') || PROXY_HOST === '' || !defined('PROXY_PORT') || (int)PROXY_PORT <= 0) {
        return '';
    }
    $scheme = (defined('PROXY_TYPE') && PROXY_TYPE === CURLPROXY_SOCKS5) ? 'socks5h://' : 'http://';
    $auth = '';
    if (defined('PROXY_USER') && PROXY_USER !== '') {
        $pass = defined('PROXY_PASS') ? (string)PROXY_PASS : '';
        $auth = rawurlencode((string)PROXY_USER) . ':' . rawurlencode($pass) . '@';
    }
    return $scheme . $auth . PROXY_HOST . ':' . (int)PROXY_PORT;
}

function yt_stream_cookies_file(): string
{
    $candidates = [
        getenv('YTDLP_COOKIES') ?: '',
        __DIR__ . '/cookies.txt',
        dirname(__DIR__) . '/cookies.txt',
    ];
    foreach ($candidates as $path) {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            continue;
        }
        if ((int)@filesize($path) > 64 && (time() - (int)@filemtime($path)) <= 86400) {
            return realpath($path) ?: $path;
        }
    }
    return '';
}

function yt_stream_apply_curl(\CurlHandle $ch, array $headers = [], string $ua = '', bool $withCookies = true): void
{
    $proxy = yt_stream_proxy_url();
    if ($proxy !== '') {
        curl_setopt($ch, CURLOPT_PROXY, $proxy);
        if (defined('PROXY_TYPE')) {
            curl_setopt($ch, CURLOPT_PROXYTYPE, PROXY_TYPE);
        }
    }
    if ($ua !== '') {
        curl_setopt($ch, CURLOPT_USERAGENT, $ua);
    }
    if ($headers !== []) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    if ($withCookies) {
        $cookieFile = yt_stream_cookies_file();
        if ($cookieFile !== '') {
            curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
            curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        }
    }
}