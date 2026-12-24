<?php
declare(strict_types=1);

if (defined('YT2012_SESSION_LOADED')) {
    return;
}

define('YT2012_SESSION_LOADED', true);
const YT_SESSION_NAME = 'YT2012SESS';

function yt_request_is_https(): bool
{
    return isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== ''
        && strtolower((string)$_SERVER['HTTPS']) !== 'off';
}

function yt_session_cookie_setup(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (session_name() !== YT_SESSION_NAME) {
            throw new RuntimeException('A PHP session was started with a different session name. Load init.php before starting a session.');
        }
        return;
    }

    if (headers_sent()) {
        throw new RuntimeException('Session settings must be applied before response output.');
    }

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    session_name(YT_SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => yt_request_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function yt_session_start(): bool
{
    if (PHP_SAPI === 'cli') {
        return false;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        if (session_name() !== YT_SESSION_NAME) {
            error_log('[session] another session name was started before session.inc.php');
            return false;
        }
        return true;
    }

    if (headers_sent()) {
        return false;
    }

    yt_session_cookie_setup();
    return session_start();
}

function yt_session_start_readonly(): bool
{
    if (PHP_SAPI === 'cli') {
        return false;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        return session_name() === YT_SESSION_NAME;
    }

    if (headers_sent() || empty($_COOKIE[YT_SESSION_NAME])) {
        return false;
    }

    yt_session_cookie_setup();
    return session_start(['read_and_close' => true]);
}

function yt_session_ensure_csrf_token(): void
{
    if (!yt_session_start()) {
        return;
    }

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    session_write_close();
}

function yt_session_reopen_write(): bool
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return false;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        return session_name() === YT_SESSION_NAME;
    }

    if (empty($_COOKIE[YT_SESSION_NAME])) {
        return false;
    }

    yt_session_cookie_setup();
    session_cache_limiter('');
    return session_start();
}

function yt_set_preference_cookie(string $name, string $value): void
{
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
        throw new InvalidArgumentException('Invalid preference cookie name.');
    }

    setcookie($name, $value, [
        'expires' => time() + 31536000,
        'path' => '/',
        'secure' => yt_request_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
