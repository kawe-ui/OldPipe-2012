<?php
/**
 * YouTube cookie verification and upstream transport.
 * PHP session ownership lives exclusively in session.inc.php.
 */

require_once __DIR__ . '/session.inc.php';
require_once __DIR__ . '/Nameserver.php';

if (!function_exists('yt_cookie_names')) {
    function yt_cookie_names(): array {
        return [
            'SID', 'HSID', 'SSID', 'APISID', 'SAPISID',
            '__Secure-1PSID', '__Secure-3PSID',
            '__Secure-1PSIDTS', '__Secure-3PSIDTS',
            '__Secure-1PSIDCC', '__Secure-3PSIDCC',
            '__Secure-1PAPISID', '__Secure-3PAPISID',
            'SIDCC', 'LOGIN_INFO', 'PREF', 'VISITOR_INFO1_LIVE', 'YSC'
        ];
    }
}

if (!function_exists('yt_cookie_boot_session')) {
    /** Backwards-compatible alias; session.inc.php owns the actual session. */
    function yt_cookie_boot_session(): void {
        yt_session_start();
    }
}

// Независимый резолв IP через BebasDNS (обход hosts и блокировок)
if (!function_exists('yt_resolve_domain_ip')) {
    function yt_resolve_domain_ip(string $domain = 'www.youtube.com'): string {
        static $resolvedCache = [];
        $domain = strtolower(trim($domain));
        if (isset($resolvedCache[$domain])) return $resolvedCache[$domain];

        $candidates = [];
        try {
            if (class_exists('OldPipe\\Includes\\Nameserver\\Nameserver')) {
                $candidate = \OldPipe\Includes\Nameserver\Nameserver::resolve($domain);
                if (is_string($candidate) && $candidate !== '') {
                    $candidates[] = $candidate;
                }
            }
            if (class_exists('BlueLibraries\\Dns\\Facade\\DNS')) {
                $candidate = \BlueLibraries\Dns\Facade\DNS::resolve($domain);
                if (is_string($candidate) && $candidate !== '') {
                    $candidates[] = $candidate;
                }
            }
        } catch (\Throwable $e) {
            error_log('[yt-dns] custom resolver failed for ' . $domain . ': ' . $e->getMessage());
        }

        // DNS lookup avoids blindly trusting the local hosts-file override.
        if (function_exists('dns_get_record') && defined('DNS_A')) {
            try {
                foreach (@dns_get_record($domain, DNS_A) ?: [] as $record) {
                    if (!empty($record['ip']) && is_string($record['ip'])) {
                        $candidates[] = $record['ip'];
                    }
                }
            } catch (\Throwable $e) {
                // Continue with the remaining resolver options.
            }
        }

        // Last resort: system resolver, but reject loopback results.
        $systemIp = gethostbyname($domain);
        if ($systemIp !== $domain && filter_var($systemIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) $candidates[] = $systemIp;

        foreach ($candidates as $ip) {
            $ip = trim($ip);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) continue;
            if (str_starts_with($ip, '127.') || $ip === '0.0.0.0') continue;
            return $resolvedCache[$domain] = $ip;
        }

        error_log('[yt-dns] no usable upstream IPv4 address for ' . $domain . '; check Nameserver.php / DNS configuration');
        return $resolvedCache[$domain] = '';
    }
}

// Защищенный cURL без устаревшего curl_close()
if (!function_exists('yt_curl_init_secure')) {
    function yt_curl_init_secure(string $url, string $domain = 'www.youtube.com'): \CurlHandle {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            throw new \InvalidArgumentException('Invalid upstream URL');
        }

        $host = strtolower((string)$parts['host']);
        $domain = strtolower(trim($domain));
        if (!in_array($domain, ['www.youtube.com', 'youtube.com'], true) || $host !== $domain) {
            throw new \InvalidArgumentException('Upstream host is not allowed');
        }

        $scheme = strtolower((string)($parts['scheme'] ?? 'https'));
        if ($scheme !== 'https') {
            throw new \InvalidArgumentException('YouTube upstream must use HTTPS');
        }

        $port = (int)($parts['port'] ?? 443);
        $ip = yt_resolve_domain_ip($domain);
        if ($ip === '') {
            throw new \RuntimeException('Could not resolve real upstream IP for ' . $domain);
        }

        // Keep the hostname in the URL so cURL uses correct TLS SNI and hostname validation.
        // CURLOPT_RESOLVE changes only the destination IP, not the HTTPS hostname.
        $ch = curl_init($url);
        if (!$ch instanceof \CurlHandle) {
            throw new \RuntimeException('Failed to initialize cURL');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING => '',
            CURLOPT_RESOLVE => ["{$domain}:{$port}:{$ip}"],
        ]);

        return $ch;
    }
}

// Парсер сырой строки кук в стиле yt2009
if (!function_exists('yt_parse_cookie_string')) {
    function yt_parse_cookie_string(string $raw): array {
        $out = [];
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        foreach (explode("\n", $raw) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            if (stripos($line, 'cookie:') === 0) $line = trim(substr($line, 7));
            if (strpos($line, '=') !== false) {
                foreach (explode(';', $line) as $pair) {
                    $pair = trim($pair);
                    if ($pair === '' || strpos($pair, '=') === false) continue;
                    list($k, $v) = explode('=', $pair, 2);
                    $out[trim($k)] = trim($v);
                }
            }
        }
        return $out;
    }
}

if (!function_exists('yt_cookie_header')) {
    function yt_cookie_header(array $jar): string {
        $allowed = array_fill_keys(yt_cookie_names(), true);
        $parts = [];

        foreach ($jar as $name => $value) {
            if (!is_string($name) || !isset($allowed[$name]) || !is_string($value) || $value === '') {
                continue;
            }
            if (str_contains($value, ';') || str_contains($value, "\r") || str_contains($value, "\n")) {
                continue;
            }
            $parts[] = $name . '=' . $value;
        }

        return implode('; ', $parts);
    }
}

// Генерация подписи SAPISIDHASH
if (!function_exists('yt_sapisidhash')) {
    function yt_sapisidhash(array $jar, string $origin = 'https://www.youtube.com'): ?string {
        $sapisid = $jar['SAPISID'] ?? ($jar['__Secure-3PAPISID'] ?? ($jar['__Secure-1PAPISID'] ?? ''));
        if ($sapisid === '') return null;
        $ts = (string) time();
        return 'SAPISIDHASH ' . $ts . '_' . sha1($ts . ' ' . $sapisid . ' ' . $origin);
    }
}

// Запрос к InnerTube под куками
if (!function_exists('yt_innertube_cookie_post')) {
    function yt_innertube_cookie_post(string $endpoint, array $payload, array $jar): ?array {
        if ($jar === []) return null;
        $key = defined('INNERTUBE_API_KEY') ? INNERTUBE_API_KEY : 'AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8';
        $base = defined('INNERTUBE_BASE_URL') ? INNERTUBE_BASE_URL : 'https://www.youtube.com/youtubei/v1/';
        $url = $base . ltrim($endpoint, '/') . '?key=' . $key;
        
        $clientVer = defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260901.01.00';
        $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';
        
        if (!isset($payload['context'])) {
            $payload = array_merge(['context' => ['client' => [
                'hl' => 'en', 'gl' => 'US',
                'clientName' => defined('INNERTUBE_CLIENT_NAME') ? INNERTUBE_CLIENT_NAME : 'WEB',
                'clientVersion' => $clientVer,
                'userAgent' => $userAgent,
                'osName' => 'Windows',
                'osVersion' => '10.0',
            ]]], $payload);
        }
        
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = [
            'Host: www.youtube.com',
            'Content-Type: application/json',
            'Content-Length: ' . strlen($body),
            'Origin: https://www.youtube.com',
            'Referer: https://www.youtube.com/',
            'X-YouTube-Client-Name: 1',
            'X-YouTube-Client-Version: ' . $clientVer,
            'User-Agent: ' . $userAgent,
            'Accept: application/json, text/plain, */*',
            'Cookie: ' . yt_cookie_header($jar),
        ];
        
        $auth = yt_sapisidhash($jar);
        if ($auth) {
            $headers[] = 'Authorization: ' . $auth;
            $headers[] = 'X-Origin: https://www.youtube.com';
        }

        try {
            $ch = yt_curl_init_secure($url, 'www.youtube.com');
        } catch (\Throwable $e) {
            error_log('[yt-cookie] upstream initialization failed: ' . $e->getMessage());
            return null;
        }
        if (function_exists('yt_curl_ssl_opts')) yt_curl_ssl_opts($ch);
        if (function_exists('yt_curl_proxy_opts')) yt_curl_proxy_opts($ch);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
        ]);

        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        // curl_close убран для совместимости с PHP 8+

        if ($code < 200 || $code >= 300 || !is_string($resp) || $resp === '') return null;
        $j = json_decode($resp, true);
        return is_array($j) ? $j : null;
    }
}

// Резолв channelId через resolve_url, когда account_menu его не отдал
if (!function_exists('yt_cookie_resolve_channel_id')) {
    function yt_cookie_resolve_channel_id(array $jar): string {
        $raw = yt_innertube_cookie_post('navigation/resolve_url', array(
            'url' => 'https://www.youtube.com/account',
        ), $jar);

        $id = (string)($raw['endpoint']['browseEndpoint']['browseId'] ?? '');
        if ($id !== '' and strpos($id, 'UC') === 0) {
            return $id;
        }

        $raw = yt_innertube_cookie_post('navigation/resolve_url', array(
            'url' => 'https://www.youtube.com/profile',
        ), $jar);

        $id = (string)($raw['endpoint']['browseEndpoint']['browseId'] ?? '');
        return ($id !== '' and strpos($id, 'UC') === 0) ? $id : '';
    }
}

// Верификация и вытягивание реального профиля YouTube
if (!function_exists('yt_cookie_verify_account')) {
    function yt_cookie_verify_account(array $jar): ?array {
        if ($jar === array()) {
            return null;
        }

        $hasAuthCookie = false;
        foreach (array(
            'SID', 'HSID', 'SSID', 'APISID', 'SAPISID',
            '__Secure-1PSID', '__Secure-3PSID',
            '__Secure-1PSIDTS', '__Secure-3PSIDTS',
            '__Secure-1PSIDCC', '__Secure-3PSIDCC',
            '__Secure-1PAPISID', '__Secure-3PAPISID',
            'SIDCC', 'LOGIN_INFO'
        ) as $ck) {
            if (!empty($jar[$ck])) {
                $hasAuthCookie = true;
                break;
            }
        }
        if (!$hasAuthCookie) {
            return null;
        }

        $name = '';
        $email = '';
        $handle = '';
        $channelId = '';
        $avatar = '';

        $raw = yt_innertube_cookie_post('account/account_menu', array(
            'deviceTheme' => 'DEVICE_THEME_SUPPORTED',
            'userInterfaceTheme' => 'USER_INTERFACE_THEME_LIGHT',
        ), $jar);

        if (is_array($raw)) {
            $stack = array($raw);
            while ($stack) {
                $node = array_pop($stack);
                if (!is_array($node)) {
                    continue;
                }

                if ($name === '') {
                    if (!empty($node['accountName']['simpleText'])) {
                        $name = trim((string)$node['accountName']['simpleText']);
                    } elseif (!empty($node['accountName']['runs']) and is_array($node['accountName']['runs'])) {
                        $t = '';
                        foreach ($node['accountName']['runs'] as $r) {
                            if (!empty($r['text'])) {
                                $t .= $r['text'];
                            }
                        }
                        $name = trim($t);
                    } elseif (!empty($node['accountItem']['accountName']['simpleText'])) {
                        $name = trim((string)$node['accountItem']['accountName']['simpleText']);
                    }
                }

                if ($email === '' and !empty($node['accountByline']['simpleText'])) {
                    $by = trim((string)$node['accountByline']['simpleText']);
                    if (strpos($by, '@') !== false) {
                        $email = $by;
                    }
                }
                if ($handle === '' && !empty($node['channelHandle']['simpleText'])) {
                    $handle = trim((string)$node['channelHandle']['simpleText']);
                }

                if ($avatar === '') {
                    if (!empty($node['accountPhoto']['thumbnails'][0]['url'])) {
                        $avatar = (string)$node['accountPhoto']['thumbnails'][0]['url'];
                    } elseif (!empty($node['accountItem']['accountPhoto']['thumbnails'][0]['url'])) {
                        $avatar = (string)$node['accountItem']['accountPhoto']['thumbnails'][0]['url'];
                    }
                }

                if ($channelId === '') {
                    $bid = '';
                    if (!empty($node['serviceEndpoint']['browseEndpoint']['browseId'])) {
                        $bid = (string)$node['serviceEndpoint']['browseEndpoint']['browseId'];
                    } elseif (!empty($node['navigationEndpoint']['browseEndpoint']['browseId'])) {
                        $bid = (string)$node['navigationEndpoint']['browseEndpoint']['browseId'];
                    }
                    if ($bid !== '' and strpos($bid, 'UC') === 0) {
                        $channelId = $bid;
                    }
                }

                foreach ($node as $v) {
                    if (is_array($v)) {
                        $stack[] = $v;
                    }
                }
            }
        }

        if ($name === '' and $email === '' and $channelId === '' and $handle === '') {
            return null;
        }

        if ($channelId === '') {
            $channelId = yt_cookie_resolve_channel_id($jar);
        }

        if ($name === '') {
            $name = $email !== '' ? $email : 'YouTube User';
        }
        if ($avatar === '') {
            $avatar = '/dynamic/pfp/default.png';
        }

        return array(
            'name'         => $name,
            'email'        => $email,
            'channelId'    => $channelId,
            'handle'       => $handle,
            'avatar'       => $avatar,
            'is_logged_in' => true,
            'logged_in'    => true,
            'auth'         => 'cookie',
        );
    }
}
// No authentication or session mutation happens merely by including this library.
