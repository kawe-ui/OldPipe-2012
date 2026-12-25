<?php
require_once __DIR__ . '/session.inc.php';

if (!function_exists('yt_local_logout')) {
    /**
     * Полный выход: раньше удалялся только yt_local_user, а Google-токены, cookie-сессия,
     * выбранный аккаунт и кэши оставались - поэтому "Sign out" не выходил из аккаунта.
     */
    function yt_local_logout(): void {
        if (yt_session_start()) {
            foreach ([
                'yt_local_user', 'user', 'account', 'yt_cookie_user', 'yt_cookie_jar',
                'google_user', 'google_tokens', 'google_oauth_state', 'google_oauth_started_at',
                'google_oauth_continue', 'yt_authuser', 'yt_authuser_for', 'yt_authuser_explicit',
            ] as $key) {
                unset($_SESSION[$key]);
            }
        }

        // куки YouTube, которые браузер присылает на этот сервер (иначе yt_should_auth() останется true)
        if (!headers_sent() && function_exists('yt_cookie_names')) {
            foreach (yt_cookie_names() as $name) {
                if ($name === 'PREF' || $name === 'VISITOR_INFO1_LIVE' || $name === 'YSC') continue; // не авторизационные
                if (isset($_COOKIE[$name])) {
                    setcookie($name, '', [
                        'expires' => time() - 3600,
                        'path' => '/',
                        'secure' => yt_request_is_https(),
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                }
            }
        }

        // кэши аккаунта/подписок во временной папке
        $dirs = [sys_get_temp_dir()];
        if (defined('CACHE_DIR')) $dirs[] = (string)CACHE_DIR;
        foreach ($dirs as $dir) {
            foreach (glob(rtrim($dir, '/\\') . '/{yt_ucid_*,yt_sub_v4_*,guide_subs_*.json}', GLOB_BRACE) ?: [] as $f) {
                @unlink($f);
            }
        }
    }
}
