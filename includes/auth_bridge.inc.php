<?php
declare(strict_types=1);

require_once __DIR__ . '/session.inc.php';
require_once __DIR__ . '/cookie_auth.inc.php';

if (!defined('YT_AUTH_ORIGIN')) {
    define('YT_AUTH_ORIGIN', 'https://www.youtube.com');
}

if (!function_exists('_yt_innertube_const')) {
    function _yt_innertube_const(string $name, string $fallback): string {
        return defined($name) ? (string)constant($name) : $fallback;
    }
}

/** Cookies supplied by the browser for the current request to www.youtube.com. */
if (!function_exists('yt_bridge_jar')) {
    function yt_bridge_jar(): array {
        $jar = [];
        foreach (yt_cookie_names() as $name) {
            $value = $_COOKIE[$name] ?? null;
            if (is_string($value) && $value !== '') $jar[$name] = $value;
        }
        return $jar;
    }
}

if (!function_exists('yt_jar_sapisid')) {
    function yt_jar_sapisid(array $jar): string {
        $val = $jar['SAPISID'] ?? ($jar['__Secure-3PAPISID'] ?? ($jar['__Secure-1PAPISID'] ?? ''));
        return is_string($val) ? $val : '';
    }
}

if (!function_exists('yt_current_request_cookie')) {
    function yt_current_request_cookie(): string {
        return yt_cookie_header(yt_bridge_jar());
    }
}

if (!function_exists('yt_should_auth')) {
    function yt_should_auth(): bool {
        return yt_jar_sapisid(yt_bridge_jar()) !== '';
    }
}

if (!function_exists('yt_sapisid_hash')) {
    function yt_sapisid_hash(string $origin = YT_AUTH_ORIGIN): string {
        $sapisid = yt_jar_sapisid(yt_bridge_jar());
        if ($sapisid === '') return '';

        $timestamp = (string)time();
        return 'SAPISIDHASH ' . $timestamp . '_' . sha1($timestamp . ' ' . $sapisid . ' ' . $origin);
    }
}

if (!function_exists('yt_authuser_owner')) {
    /** Хэш текущей куки SAPISID: выбранный аккаунт действителен, только пока кука не менялась. */
    function yt_authuser_owner(): string {
        $sapisid = yt_jar_sapisid(yt_bridge_jar());
        return $sapisid !== '' ? sha1($sapisid) : '';
    }
}

if (!function_exists('yt_authuser_explicit')) {
    /**
     * Аккаунт, который пользователь выбрал сам (?authuser=N, потом хранится в сессии).
     * null - выбора не было, тогда работает аккаунт браузера по умолчанию.
     */
    function yt_authuser_explicit(): ?string {
        static $cached = false;
        if ($cached !== false) return $cached;

        $owner = yt_authuser_owner();

        if (isset($_GET['authuser']) && preg_match('/^\d{1,2}$/', (string)$_GET['authuser'])) {
            $idx = (string)(int)$_GET['authuser'];
            if (yt_session_start()) {
                $_SESSION['yt_authuser'] = $idx;
                $_SESSION['yt_authuser_for'] = $owner;
                $_SESSION['yt_authuser_explicit'] = true;
            }
            return $cached = $idx;
        }

        if (yt_session_start() && !empty($_SESSION['yt_authuser_explicit'])) {
            $saved = $_SESSION['yt_authuser'] ?? null;
            if (is_string($saved) && preg_match('/^\d{1,2}$/', $saved)
                && (string)($_SESSION['yt_authuser_for'] ?? '') === $owner) {
                return $cached = $saved;
            }
        }
        return $cached = null;
    }
}

if (!function_exists('yt_goog_authuser')) {
    function yt_goog_authuser(): string {
        static $cached = null;
        if ($cached !== null) return $cached;

        $explicit = yt_authuser_explicit();
        if ($explicit !== null) return $cached = $explicit;

        if (function_exists('yt_authuser_from_switcher')) {
            try {
                $index = yt_authuser_from_switcher();
                if (is_string($index) && preg_match('/^\d{1,2}$/', $index)) {
                    return $cached = (string)(int)$index;
                }
            } catch (\Throwable $e) {
                error_log('[yt-auth] authuser detection failed: ' . $e->getMessage());
            }
        }
        return $cached = '0';
    }
}

if (!function_exists('yt_auth_headers')) {
    function yt_auth_headers(): array {
        if (!yt_should_auth()) return [];

        $hash = yt_sapisid_hash();
        $cookie = yt_current_request_cookie();
        if ($hash === '' || $cookie === '') return [];

        return [
            'Authorization: ' . $hash,
            'Origin: ' . YT_AUTH_ORIGIN,
            'X-Origin: ' . YT_AUTH_ORIGIN,
            'Cookie: ' . $cookie,
            'X-Goog-AuthUser: ' . yt_goog_authuser(),
        ];
    }
}