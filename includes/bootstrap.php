<?php
declare(strict_types=1);

require_once __DIR__ . '/config.inc.php';
require_once __DIR__ . '/cookie_auth.inc.php';
require_once __DIR__ . '/auth_bridge.inc.php';
require_once __DIR__ . '/auth.inc.php';
require_once __DIR__ . '/oauth.inc.php';

if (!function_exists('yt_jar_from_request')) {
    function yt_jar_from_request(): array
    {
        return yt_bridge_jar();
    }
}

$ytUser = null;

if (yt_session_start()) {
    $jar = yt_jar_from_request();

    if (yt_should_auth() && $jar !== []) {
        $fingerprint = hash('sha256', json_encode($jar, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $cachedFingerprint = (string)($_SESSION['yt_jar_fingerprint'] ?? '');
        $cachedUser = $_SESSION['yt_cookie_user'] ?? null;

        if (
            $cachedFingerprint !== ''
            && hash_equals($cachedFingerprint, $fingerprint)
            && is_array($cachedUser)
            && !empty($cachedUser['is_logged_in'])
        ) {
            $ytUser = $cachedUser;
        } else {
            $account = yt_cookie_verify_account($jar);
            if (is_array($account) && !empty($account['is_logged_in'])) {
                if (empty($_SESSION['yt_cookie_user']) && !headers_sent()) {
                    session_regenerate_id(true);
                }

                $_SESSION['yt_jar_fingerprint'] = $fingerprint;
                $_SESSION['yt_cookie_user'] = $account;
                $_SESSION['yt_cookie_jar'] = $jar;
                $_SESSION['user'] = $account;
                $_SESSION['account'] = $account;
                $ytUser = $account;
            } else {
                unset(
                    $_SESSION['yt_jar_fingerprint'],
                    $_SESSION['yt_cookie_user'],
                    $_SESSION['yt_cookie_jar'],
                    $_SESSION['yt_auth']
                );
            }
        }
    } else {
        unset(
            $_SESSION['yt_jar_fingerprint'],
            $_SESSION['yt_cookie_user'],
            $_SESSION['yt_cookie_jar'],
            $_SESSION['yt_auth']
        );
    }

    if ($ytUser === null) {
        $googleUser = $_SESSION['google_user'] ?? null;
        if (is_array($googleUser) && !empty($googleUser['id'])) {
            $displayName = (string)($googleUser['channel_title'] ?? '');
            if ($displayName === '') {
                $displayName = (string)($googleUser['name'] ?? 'Google user');
            }

            $ytUser = [
                'name' => $displayName,
                'email' => (string)($googleUser['email'] ?? ''),
                'avatar' => (string)($googleUser['avatar'] ?? ''),
                'channelId' => (string)($googleUser['channel_id'] ?? ''),
                'handle' => (string)($googleUser['channel_handle'] ?? ''),
                'is_logged_in' => true,
                'logged_in' => true,
                'auth' => 'google_oauth',
            ];
        }
    }

    if ($ytUser === null && empty($_SESSION['google_user'])) {
        unset($_SESSION['user'], $_SESSION['account']);
    } elseif ($ytUser !== null) {
        $_SESSION['user'] = $ytUser;
        $_SESSION['account'] = $ytUser;
    }

    session_write_close();
}

$GLOBALS['yt_user'] = $ytUser;
