<?php

require_once(__DIR__ . '/config.inc.php');
require_once(__DIR__ . '/session.inc.php');
require_once(__DIR__ . '/cookie_auth.inc.php');
require_once(__DIR__ . '/auth_bridge.inc.php');

function yt_signin_url(string $next = '/'): string {
    if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//')) {
        $next = '/';
    }

    return '/oauth/start.php?' . http_build_query([
        'continue' => $next,
    ], '', '&', PHP_QUERY_RFC3986);
}

function yt_add_session_url(string $next = '/'): string {
    return yt_signin_url($next);
}

function yt_on_behalf_of_user(): string {
    static $cached = null;
    if ($cached !== null) return $cached;

    if (!yt_should_auth()) return $cached = '';

    
    if (function_exists('yt_account_info')) {
        
        
    }

    $raw = yt_switcher_raw_cached(yt_authuser_explicit());
    if ($raw === null) return $cached = '';
    $acct = yt_parse_switcher_response($raw);
    if ($acct === null) return $cached = '';

    
    $selected = null;
    foreach ($acct['accounts'] ?? [] as $ch) {
        if (!empty($ch['selected'])) { $selected = $ch; break; }
    }
    if ($selected === null) $selected = $acct['accounts'][0] ?? null;
    if ($selected === null) return $cached = '';

    $pageId = (string)($selected['gaiaId'] ?? '');
    
    
    return $cached = $pageId;
}

function yt_authuser_from_switcher(): ?string {
    try {
        $raw = yt_switcher_raw_cached();
        if ($raw === null || $raw === '') return null;
        $acct = yt_parse_switcher_response($raw);
        if ($acct === null) return null;

        $selected = null;
        foreach ($acct['accounts'] ?? [] as $ch) {
            if (!empty($ch['selected'])) { $selected = $ch; break; }
        }
        if ($selected === null) {
            $selected = $acct['accounts'][0] ?? null;
        }
        if ($selected === null) return null;

        $url = (string)($selected['switchUrl'] ?? '');
        if ($url !== '' && preg_match('/[?&]authuser=(\d{1,2})/', $url, $m)) {
            return (string)(int)$m[1];
        }

        $emails = [];
        $idx = 0;
        foreach ($acct['accounts'] ?? [] as $ch) {
            $em = (string)($ch['groupEmail'] ?? '');
            if ($em === '') $em = (string)($acct['email'] ?? 'primary');
            if (!isset($emails[$em])) $emails[$em] = count($emails);
            if (!empty($ch['selected'])) {
                $idx = $emails[$em];
                break;
            }
        }
        return (string)$idx;
    } catch (Throwable $e) {
        error_log('[yt-auth] authuser_from_switcher: ' . $e->getMessage());
        return null;
    }
}


function yt_first_party_request(string $url, ?string $authuser = null): ?string {
    // Без authuser YouTube всегда отвечает от имени аккаунта браузера по умолчанию (основного):
    // из-за этого в шапке показывался основной аккаунт, а не выбранный.
    if ($authuser !== null && preg_match('/^\d{1,2}$/', $authuser)) {
        $url .= (strpos($url, '?') === false ? '?' : '&') . 'authuser=' . $authuser;
    }
    try {
        $ch = yt_curl_init_secure($url, 'www.youtube.com');
    } catch (Throwable $e) {
        error_log('[yt-auth] upstream initialization failed: ' . $e->getMessage());
        return null;
    }
    $headers = ['Cookie: ' . yt_current_request_cookie()];
    if ($authuser !== null) {
        $hash = yt_sapisid_hash();
        if ($hash !== '') {
            $headers[] = 'Authorization: ' . $hash;
            $headers[] = 'Origin: ' . YT_AUTH_ORIGIN;
            $headers[] = 'X-Origin: ' . YT_AUTH_ORIGIN;
        }
        $headers[] = 'X-Goog-AuthUser: ' . $authuser;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT      => $_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    yt_curl_ssl_opts($ch);
    yt_curl_proxy_opts($ch);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    return ($body === false || $code !== 200) ? null : $body;
}

/** $authuser = null: аккаунт по умолчанию (нужно для автоопределения), иначе - выбранный. */
function yt_switcher_raw_cached(?string $authuser = null): ?string {
    static $cache = [];
    $k = $authuser ?? '-';
    if (array_key_exists($k, $cache)) return $cache[$k];
    if (!yt_should_auth()) return $cache[$k] = null;
    return $cache[$k] = yt_first_party_request(YT_AUTH_ORIGIN . '/getAccountSwitcherEndpoint', $authuser);
}

function _yt_switcher_account_item(array $account, string $groupEmail = ''): array {
    $gaiaId = '';
    $clientCacheKey = '';
    $signinUrl = '';
    foreach ($account['serviceEndpoint']['selectActiveIdentityEndpoint']['supportedTokens'] ?? [] as $token) {
        if (isset($token['pageIdToken']['pageId'])) $gaiaId = $token['pageIdToken']['pageId'];
        if (isset($token['offlineCacheKeyToken']['clientCacheKey'])) {
            $clientCacheKey = $token['offlineCacheKeyToken']['clientCacheKey'];
        }
        
        
        
        if (isset($token['accountSigninToken']['signinUrl'])) $signinUrl = $token['accountSigninToken']['signinUrl'];
    }
    
    
    
    
    
    $hasChannel = (bool)($account['hasChannel'] ?? false);
    $channelId  = ($clientCacheKey !== '' && $hasChannel) ? 'UC' . $clientCacheKey : '';
    $switchUrl  = $signinUrl !== '' ? YT_AUTH_ORIGIN . $signinUrl : '';

    return [
        'name'       => $account['accountName']['simpleText'] ?? '',
        'photo'      => $account['accountPhoto']['thumbnails'][0]['url'] ?? '',
        
        
        'byline'     => $account['accountByline']['simpleText'] ?? '',
        'handle'     => $account['channelHandle']['simpleText'] ?? '',
        'channelId'  => $channelId,
        'selected'   => (bool)($account['isSelected'] ?? false),
        'hasChannel' => $hasChannel,
        'gaiaId'     => $gaiaId,
        'switchUrl'  => $switchUrl,
        
        
        'groupEmail' => $groupEmail,
    ];
}

function yt_parse_switcher_response(string $raw): ?array {
    
    $json = json_decode(substr($raw, 4), true);
    if (!is_array($json)) return null;

    $sections = $json['data']['actions'][0]['getMultiPageMenuAction']['menu']
        ['multiPageMenuRenderer']['sections'] ?? null;
    if (!is_array($sections) || $sections === []) return null;

    $googleHeader = $sections[0]['accountSectionListRenderer']['header']['googleAccountHeaderRenderer'] ?? [];

    $channels = [];
    foreach ($sections as $sec) {
        $sl = $sec['accountSectionListRenderer'] ?? null;
        if ($sl === null) continue;

        foreach ($sl['contents'] ?? [] as $group) {
            $renderer = $group['accountItemSectionRenderer'] ?? null;
            if ($renderer === null) continue;

            
            
            
            $groupEmailRuns = $renderer['header']['accountItemSectionHeaderRenderer']['title']['runs'] ?? [];
            $groupEmail = $groupEmailRuns[0]['text'] ?? '';

            foreach ($renderer['contents'] ?? [] as $it) {
                if (isset($it['accountItem'])) $channels[] = _yt_switcher_account_item($it['accountItem'], $groupEmail);
            }
        }
    }

    $active = null;
    foreach ($channels as $ch) if ($ch['selected']) { $active = $ch; break; }
    if ($active === null) $active = $channels[0] ?? null;
    if ($active === null) return null;

    return [
        'name'      => $googleHeader['name']['simpleText']  ?? $active['name'],
        'email'     => $googleHeader['email']['simpleText'] ?? '',
        'avatar'    => $active['photo'],
        'gaiaId'    => $active['gaiaId'],
        'hasChannel'=> $active['hasChannel'],
        'channelId' => $active['channelId'],
        'handle'    => $active['handle'],
        'byline'    => $active['byline'],
        
        
        'accounts'  => $channels,
    ];
}

function yt_resolve_own_channel_id(array $authHeaders): string {
    if ($authHeaders === []) return '';

    $base = _yt_innertube_const('INNERTUBE_BASE_URL',   'https://www.youtube.com/youtubei/v1/');
    $key  = _yt_innertube_const('INNERTUBE_API_KEY',    'AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8');
    $ver  = _yt_innertube_const('INNERTUBE_CLIENT_VER', '2.20260709.01.00');

    $upstreamUrl = $base . 'navigation/resolve_url?key=' . rawurlencode($key) . '&prettyPrint=false';
    try {
        $ch = yt_curl_init_secure($upstreamUrl, 'www.youtube.com');
    } catch (Throwable $e) {
        error_log('[yt-auth] resolve_url transport failed: ' . $e->getMessage());
        return '';
    }
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode([
            'context' => ['client' => ['clientName' => 'WEB', 'clientVersion' => $ver, 'hl' => 'en', 'gl' => 'US']],
            'url'     => 'https://www.youtube.com/profile',
        ], JSON_UNESCAPED_SLASHES),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        
        
        CURLOPT_HTTPHEADER     => array_merge($authHeaders, [
            'Content-Type: application/json',
            'X-YouTube-Client-Name: 1',
            'X-YouTube-Client-Version: ' . $ver,
        ]),
    ]);
    yt_curl_ssl_opts($ch);
    yt_curl_proxy_opts($ch);
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = curl_error($ch);
    if ($res === false || $code !== 200) {
        error_log('[yt-auth] resolve_url(/profile) failed: HTTP ' . $code
            . ($err !== '' ? ' curl: ' . $err : ''));
        return '';
    }
    $j = json_decode($res, true);
    $browseId = $j['endpoint']['browseEndpoint']['browseId'] ?? '';
    if (!is_string($browseId) || !str_starts_with($browseId, 'UC')) {
        error_log('[yt-auth] resolve_url(/profile) did not return a channel ID.');
        return '';
    }
    return $browseId;
}

function yt_channel_id_by_handle(string $handle): string {
    if ($handle === '' || $handle[0] !== '@') {
        error_log('[yt-auth] channel_id_by_handle: не похоже на @handle: "' . $handle . '"');
        return '';
    }

    $base = _yt_innertube_const('INNERTUBE_BASE_URL',   'https://www.youtube.com/youtubei/v1/');
    $key  = _yt_innertube_const('INNERTUBE_API_KEY',    'AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8');
    $ver  = _yt_innertube_const('INNERTUBE_CLIENT_VER', '2.20260709.01.00');

    $upstreamUrl = $base . 'navigation/resolve_url?key=' . rawurlencode($key) . '&prettyPrint=false';
    try {
        $ch = yt_curl_init_secure($upstreamUrl, 'www.youtube.com');
    } catch (Throwable $e) {
        error_log('[yt-auth] resolve_url transport failed: ' . $e->getMessage());
        return '';
    }
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode([
            'context' => ['client' => ['clientName' => 'WEB', 'clientVersion' => $ver, 'hl' => 'en', 'gl' => 'US']],
            'url'     => 'https://www.youtube.com/' . $handle,
        ], JSON_UNESCAPED_SLASHES),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    yt_curl_ssl_opts($ch);
    yt_curl_proxy_opts($ch);
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($res === false || $code !== 200) {
        error_log('[yt-auth] resolve_url(' . $handle . ') failed: HTTP ' . $code
            . '.');
        return '';
    }
    $id = json_decode($res, true)['endpoint']['browseEndpoint']['browseId'] ?? '';
    if (!is_string($id) || !str_starts_with($id, 'UC')) {
        error_log('[yt-auth] resolve_url(' . $handle . ') did not return a channel ID.');
        return '';
    }
    return $id;
}

function yt_account_info(): ?array {
    static $cached = false;
    if ($cached !== false) return $cached;

    if (yt_should_auth()) {
        $raw = yt_switcher_raw_cached(yt_authuser_explicit());
        if ($raw !== null) {
            $account = yt_parse_switcher_response($raw);
            if ($account !== null) {
                $account['channelId'] = yt_own_channel_id_cached($account);
                return $cached = $account;
            }
        }
    }

    if (function_exists('yt_google_user')) {
        $googleUser = yt_google_user();
        if (is_array($googleUser)) {
            $channelId = (string)($googleUser['channel_id'] ?? '');
            $displayName = (string)($googleUser['channel_title'] ?? '');
            if ($displayName === '') {
                $displayName = (string)($googleUser['name'] ?? 'Google user');
            }

            return $cached = [
                'name' => $displayName,
                'email' => (string)($googleUser['email'] ?? ''),
                'avatar' => (string)($googleUser['avatar'] ?? ''),
                'gaiaId' => (string)($googleUser['id'] ?? ''),
                'hasChannel' => $channelId !== '',
                'channelId' => $channelId,
                'handle' => (string)($googleUser['channel_handle'] ?? ''),
                'byline' => (string)($googleUser['email'] ?? ''),
                'accounts' => [],
                'auth' => 'google_oauth',
            ];
        }
    }

    return $cached = null;
}

function yt_is_logged_in(): bool {
    return yt_account_info() !== null;
}

function yt_own_channel_id_cached(array $acct): string {
    $jar = yt_bridge_jar();
    $identityCookie = (string)($jar['SAPISID'] ?? ($jar['__Secure-3PAPISID'] ?? ($jar['__Secure-1PAPISID'] ?? '')));
    // ключ учитывает выбранный аккаунт/канал (authuser + gaiaId + handle), иначе при смене аккаунта
    // из кэша приходил channelId предыдущего аккаунта
    $cacheFile = sys_get_temp_dir() . '/yt_ucid_v2_' . sha1(
        $identityCookie . '|' . yt_goog_authuser() . '|' . (string)($acct['gaiaId'] ?? '') . '|' . (string)($acct['handle'] ?? '')
    );
    if (is_file($cacheFile) && filemtime($cacheFile) > time() - 21600) {   
        $id = trim((string)@file_get_contents($cacheFile));
        if (str_starts_with($id, 'UC')) return $id;
    }

    
    $id = (string)($acct['channelId'] ?? '');

    
    
    if ($id === '' && !empty($acct['hasChannel'])) {
        $id = yt_resolve_own_channel_id(yt_auth_headers());
    }

    
    if ($id === '') {
        $id = yt_channel_id_by_handle((string)($acct['handle'] ?? ''));
    }

    if ($id === '') {
        error_log('[yt-auth] channelId не резолвится ни одним из путей '
            . '(hasChannel=' . (!empty($acct['hasChannel']) ? '1' : '0')
            . ', handle="' . ($acct['handle'] ?? '') . '")');
    }

    if ($id !== '') @file_put_contents($cacheFile, $id);
    return $id;
};


/** Файл кэша статуса подписки (один и тот же ключ для чтения и для сброса). */
function yt_sub_status_cache_file(string $targetChannelId): string {
    $jar = yt_bridge_jar();
    $sapisid = (string)($jar['SAPISID'] ?? ($jar['__Secure-3PAPISID'] ?? ($jar['__Secure-1PAPISID'] ?? '')));
    return sys_get_temp_dir() . '/yt_sub_v4_' . sha1($sapisid . '|' . yt_goog_authuser() . '|' . $targetChannelId);
}

/**
 * Вызывать после subscribe/unsubscribe: сразу записывает новое состояние в кэш статуса
 * и сбрасывает кэш списка подписок в сайдбаре. Раньше кнопка и сайдбар до 10 минут
 * показывали старое состояние.
 */
function yt_sub_cache_update(string $targetChannelId, ?bool $subscribed): void {
    $file = yt_sub_status_cache_file($targetChannelId);
    if ($subscribed === null) {
        @unlink($file);
    } else {
        @file_put_contents($file, $subscribed ? '1' : '0');
    }
    $dir = defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir();
    foreach (glob(rtrim((string)$dir, '/\\') . '/guide_subs_*.json') ?: [] as $f) {
        @unlink($f);
    }
}

if (!function_exists('yt_is_subscribed')) {

function yt_is_subscribed(string $myChannelId, string $targetChannelId): bool {
    $targetChannelId = trim($targetChannelId);
    if ($targetChannelId === '' || !preg_match('/^UC[A-Za-z0-9_-]{22}$/', $targetChannelId)) {
        return false;
    }

    if (!yt_should_auth() && function_exists('yt_google_api_request')) {
        $response = yt_google_api_request('GET', '/youtube/v3/subscriptions', [
            'part' => 'id',
            'mine' => 'true',
            'forChannelId' => $targetChannelId,
            'maxResults' => 1,
        ]);
        return is_array($response) && !empty($response['items']);
    }

    if ($myChannelId === '' && function_exists('yt_account_info')) {
        $acct = yt_account_info();
        if (is_array($acct)) {
            $myChannelId = (string)($acct['channelId'] ?? $acct['channel_id'] ?? '');
        }
    }
    if ($myChannelId !== '' && $myChannelId === $targetChannelId) {
        return false;
    }

    if (!function_exists('yt_should_auth') || !yt_should_auth()) {
        _yt_sub_debug("no auth / no SAPISID for $targetChannelId");
        return false;
    }

    $cacheKey = yt_sub_status_cache_file($targetChannelId);
    if (is_file($cacheKey) && (time() - filemtime($cacheKey)) < 600) {
        $v = @file_get_contents($cacheKey);
        if ($v === '1') return true;
        if ($v === '0') return false;
    }

    $result = _yt_fetch_subscribed_status($targetChannelId);
    if ($result === null && function_exists('yt_google_api_request')) {
        $apiResult = yt_google_api_request('GET', '/youtube/v3/subscriptions', [
            'part' => 'id',
            'mine' => 'true',
            'forChannelId' => $targetChannelId,
            'maxResults' => 1,
        ]);
        if (is_array($apiResult)) {
            $result = !empty($apiResult['items']);
        }
    }
    if ($result === null) return false;

    @file_put_contents($cacheKey, $result ? '1' : '0');
    return $result;
}

function _yt_sub_debug(string $msg): void {
    $f = sys_get_temp_dir() . '/yt_sub_debug.log';
    @file_put_contents($f, date('H:i:s') . ' ' . $msg . "\n", FILE_APPEND);
}

function _yt_fetch_subscribed_status(string $channelId): ?bool {
    if (!function_exists('yt_auth_headers')) return null;

    $auth = yt_auth_headers();
    if ($auth === []) return null;

    $base = function_exists('_yt_innertube_const')
        ? _yt_innertube_const('INNERTUBE_BASE_URL', 'https://www.youtube.com/youtubei/v1/')
        : (defined('INNERTUBE_BASE_URL') ? INNERTUBE_BASE_URL : 'https://www.youtube.com/youtubei/v1/');
    $key  = function_exists('_yt_innertube_const')
        ? _yt_innertube_const('INNERTUBE_API_KEY', 'AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8')
        : (defined('INNERTUBE_API_KEY') ? INNERTUBE_API_KEY : 'AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8');
    $ver  = function_exists('_yt_innertube_const')
        ? _yt_innertube_const('INNERTUBE_CLIENT_VER', '2.20260709.01.00')
        : (defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00');

    $cookie = function_exists('yt_current_request_cookie') ? yt_current_request_cookie() : '';
    $payload = json_encode([
        'context'  => [
            'client' => [
                'clientName'    => 'WEB',
                'clientVersion' => $ver,
                'hl'            => 'en',
                'gl'            => 'US',
            ],
        ],
        'browseId' => $channelId,
    ], JSON_UNESCAPED_SLASHES);

    $headers = array_merge($auth, [
        'Content-Type: application/json',
        'X-YouTube-Client-Name: 1',
        'X-YouTube-Client-Version: ' . $ver,
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
    ]);
    
    $url = $base . 'browse?key=' . rawurlencode($key) . '&prettyPrint=false';
    try {
        $ch = yt_curl_init_secure($url, 'www.youtube.com');
    } catch (Throwable $error) {
        _yt_sub_debug('upstream initialization failed: ' . $error->getMessage());
        return null;
    }
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 14,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_COOKIE         => rtrim($cookie, '; '),
    ]);
    if (function_exists('yt_curl_ssl_opts'))   yt_curl_ssl_opts($ch);
    if (function_exists('yt_curl_proxy_opts')) yt_curl_proxy_opts($ch);

    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $cerr = curl_error($ch);
    if ($res === false || $code !== 200) {
        _yt_sub_debug("browse request failed: HTTP $code; cURL error: $cerr");
        return null;
    }

    $data = json_decode($res, true);
    if (!is_array($data)) {
        _yt_sub_debug('browse JSON decode fail');
        return null;
    }

    $found = _yt_extract_subscribed_flag($data);
    if ($found === null) {
        _yt_sub_debug('subscription state was not present in the channel response');
    }
    return $found;
}

function _yt_extract_subscribed_flag(array $data): ?bool {
    $mutations = $data['frameworkUpdates']['entityBatchUpdate']['mutations'] ?? [];

    
    $byKey = [];
    foreach ($mutations as $mut) {
        $ent = $mut['payload']['subscriptionStateEntity'] ?? null;
        if (!is_array($ent) || !array_key_exists('subscribed', $ent)) continue;
        $ek = (string)($mut['entityKey'] ?? '');
        if ($ek !== '') $byKey[$ek] = (bool)$ent['subscribed'];
        
        $ik = (string)($ent['key'] ?? '');
        if ($ik !== '') $byKey[$ik] = (bool)$ent['subscribed'];
    }

    
    $hdr = $data['header']['c4TabbedHeaderRenderer'] ?? null;
    if (is_array($hdr)) {
        $btn = $hdr['subscribeButton']['subscribeButtonRenderer'] ?? null;
        if (is_array($btn) && array_key_exists('subscribed', $btn)) {
            return (bool)$btn['subscribed'];
        }
    }

    
    $vm = _yt_find_renderer_by_name($data, 'subscribeButtonViewModel', 0, 12);
    if (is_array($vm)) {
        
        $sk = (string)($vm['stateEntityStoreKey'] ?? '');
        if ($sk !== '' && array_key_exists($sk, $byKey)) {
            return $byKey[$sk];
        }
        
        foreach ([
            $vm['subscribeState']['subscribed'] ?? null,
            $vm['subscribeButtonContent']['subscribeState']['subscribed'] ?? null,
            $vm['unsubscribeButtonContent']['subscribeState']['subscribed'] ?? null,
        ] as $s) {
            if ($s !== null) return (bool)$s;
        }
        
        $k2 = (string)($vm['subscribeButtonContent']['subscribeState']['key'] ?? $vm['subscribeState']['key'] ?? '');
        if ($k2 !== '' && array_key_exists($k2, $byKey)) {
            return $byKey[$k2];
        }
    }

    
    if (count($byKey) === 1) {
        return (bool)reset($byKey);
    }

    
    if (is_array($hdr)) {
        $found = _yt_find_sub_limited($hdr, 0);
        if ($found !== null) return $found;
    }
    
    $ph = $data['header'] ?? $data['contents'] ?? null;
    if (is_array($ph)) {
        $found = _yt_find_sub_limited($ph, 0);
        if ($found !== null) return $found;
    }

    return null;
}

function _yt_find_renderer_by_name(array $node, string $name, int $depth, int $maxDepth) {
    if ($depth > $maxDepth) return null;
    if (isset($node[$name]) && is_array($node[$name])) return $node[$name];
    foreach ($node as $v) {
        if (!is_array($v)) continue;
        $r = _yt_find_renderer_by_name($v, $name, $depth + 1, $maxDepth);
        if ($r !== null) return $r;
    }
    return null;
}

function _yt_find_sub_limited(array $node, int $depth): ?bool {
    if ($depth > 14) return null;
    if (isset($node['subscribeButtonRenderer']) && is_array($node['subscribeButtonRenderer'])) {
        $b = $node['subscribeButtonRenderer'];
        if (array_key_exists('subscribed', $b)) return (bool)$b['subscribed'];
    }
    if (isset($node['subscribeButtonViewModel']) && is_array($node['subscribeButtonViewModel'])) {
        $vm = $node['subscribeButtonViewModel'];
        foreach ([
            $vm['subscribeState']['subscribed'] ?? null,
            $vm['subscribeButtonContent']['subscribeState']['subscribed'] ?? null,
            $vm['unsubscribeButtonContent']['subscribeState']['subscribed'] ?? null,
        ] as $s) {
            if ($s !== null) return (bool)$s;
        }
    }
    foreach ($node as $v) {
        if (!is_array($v)) continue;
        $r = _yt_find_sub_limited($v, $depth + 1);
        if ($r !== null) return $r;
    }
    return null;
}

} 