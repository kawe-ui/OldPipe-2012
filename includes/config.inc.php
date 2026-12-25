<?php

if (defined('YT2012_CONFIG_LOADED')) return;
define('YT2012_CONFIG_LOADED', true);

function yt_secret_config(): array {
    static $values = null;
    if ($values !== null) return $values;

    $values = [];
    $file = dirname(__DIR__, 1) . '/private/yt2012-secrets.php';
    if (is_file($file)) {
        $loaded = require $file;
        if (is_array($loaded)) $values = $loaded;
    }
    return $values;
}

function yt_env(string $name, string $default = ''): string {
    $local = yt_secret_config();
    $value = $local[$name] ?? getenv($name);
    if ($value === false || !is_scalar($value)) $value = $default;
    return trim((string)$value);
}

define('APP_URL', rtrim(yt_env('YT_APP_URL', 'http://localhost:5000/'), '/') . '/');
define('APP_ENV', yt_env('YT_APP_ENV', 'development'));

define('DEBUG_MODE', APP_ENV !== 'production');
define('SHOW_PRIVATE_CONTENT', false);
define('PLAYER_ENABLE_ADAPTIVE', true);
if (DEBUG_MODE) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

function yt_send_security_headers(): void {
    if (headers_sent()) return;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');

    header("Content-Security-Policy: base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
}
yt_send_security_headers();

define('PROXY_HOST', '');
define('PROXY_PORT', 0);
define('PROXY_USER', '');
define('PROXY_PASS', '');
define('PROXY_TYPE', defined('CURLPROXY_HTTP') ? CURLPROXY_HTTP : 0);

function yt_ca_bundle(): string|false {
    static $bundle = null;
    if ($bundle !== null) return $bundle;

    foreach (['SSL_CERT_FILE', 'REQUESTS_CA_BUNDLE'] as $envName) {
        $envPath = getenv($envName);
        if (is_string($envPath) && $envPath !== '' && @is_file($envPath)) return $bundle = $envPath;
    }

    $ini = (string)ini_get('curl.cainfo');
    if ($ini !== '' && is_file($ini)) return $bundle = $ini;

    foreach ([
        'C:/Python314/Lib/site-packages/certifi/cacert.pem',
        'C:/Program Files/Ampps/php/extras/ssl/cacert.pem',
        'C:/Program Files/Ampps/php82/extras/ssl/cacert.pem',
        'C:/Ampps/php/extras/ssl/cacert.pem',
        'C:/xampp/apache/bin/curl-ca-bundle.crt',
        'C:/xampp/php/extras/ssl/cacert.pem',
        '/etc/ssl/certs/ca-certificates.crt',
        '/etc/pki/tls/certs/ca-bundle.crt',
    ] as $c) {
        if (@is_file($c)) return $bundle = $c;
    }
    return $bundle = false;
}

function yt_curl_ssl_opts(CurlHandle $ch): void {
    $bundle = yt_ca_bundle();

    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    if ($bundle !== false) curl_setopt($ch, CURLOPT_CAINFO, $bundle);
}

function yt_curl_proxy_opts(CurlHandle $ch): void {
    if (PROXY_HOST === '' || PROXY_PORT <= 0) return;
    curl_setopt($ch, CURLOPT_PROXY,     PROXY_HOST);
    curl_setopt($ch, CURLOPT_PROXYPORT, PROXY_PORT);
    curl_setopt($ch, CURLOPT_PROXYTYPE, PROXY_TYPE);
    if (PROXY_USER !== '') curl_setopt($ch, CURLOPT_PROXYUSERPWD, PROXY_USER . ':' . PROXY_PASS);
}

$__ff = null;
foreach ([
    'C:/ffmpeg/bin/ffmpeg.exe',
    'C:/Program Files/ffmpeg/bin/ffmpeg.exe',
    'C:/Program Files/Ampps/ffmpeg/bin/ffmpeg.exe',
    '/usr/bin/ffmpeg',
    '/usr/local/bin/ffmpeg',
    'C:\Users\USER\AppData\Local\Microsoft\WinGet\Packages\Gyan.FFmpeg_Microsoft.Winget.Source_8wekyb3d8bbwe\ffmpeg-7.1.1-full_build\bin\ffmpeg.exe'
] as $__c) {
    if (@is_file($__c)) { $__ff = $__c; break; }
}
define('FFMPEG_BIN', $__ff ?? '');
define('FFMPEG_CACHE_MAX_MB', 4096);

$__ydl = null;
foreach ([
    'C:/Windows/System32/yt-dlp.exe',
    'C:/Program Files/yt-dlp/yt-dlp.exe',
    'C:/yt-dlp/yt-dlp.exe',
    '/usr/bin/yt-dlp',
    '/usr/local/bin/yt-dlp',
    'C:\nvm4w\nodejs\node_modules\youtube-dl-exec\bin\yt-dlp.exe'
] as $__c) {
    if (@is_file($__c)) { $__ydl = $__c; break; }
}
define('YTDLP_BIN', $__ydl ?? '');
define('YTDLP_TIMEOUT', 90);

define('YTDLP_CA_BUNDLE', yt_ca_bundle() ?: '');
if (!defined('SSL_CERT_FILE')) define('SSL_CERT_FILE', YTDLP_CA_BUNDLE);
if (!defined('REQUESTS_CA_BUNDLE')) define('REQUESTS_CA_BUNDLE', YTDLP_CA_BUNDLE);
foreach (['SSL_CERT_FILE', 'REQUESTS_CA_BUNDLE'] as $__caVar) {
    if (YTDLP_CA_BUNDLE !== '' && (string)getenv($__caVar) === '') putenv($__caVar . '=' . YTDLP_CA_BUNDLE);
}

$documentRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__)), '/\\');
define('CACHE_DIR', $documentRoot . '/cache');
define('CACHE_TTL_STREAMS',  3 * 3600);
define('CACHE_TTL_CHANNEL', 24 * 3600);
define('CACHE_TTL_RATINGS', 30 * 86400);
define('CACHE_TTL_COMMENTS',     1800);
define('CACHE_TTL_METADATA',      600);
define('CACHE_TTL_ANNOTATIONS', 30 * 86400);
define('CACHE_TTL_PFP',         30 * 86400);
define('CACHE_TTL_INSIGHT',     30 * 86400);
define('CACHE_TTL_TIMEDTEXT',    6 * 3600);

if (!is_dir(CACHE_DIR) && !@mkdir(CACHE_DIR, 0775, true) && !is_dir(CACHE_DIR)) {
    error_log('[config] cache directory could not be created: ' . CACHE_DIR);
}

define('DEFAULT_CHANNEL_AVATAR', '/dynamic/pfp/default.png');
define('DEFAULT_VIDEO_THUMB',    '/yts/img/pixel-vfl3z5WfW.gif');
define('PIXEL_GIF',              '/yts/img/pixel-vfl3z5WfW.gif');

define('PFP_API_URL', '/dynamic/pfp/pfp.php');

const PFP_ALLOWED_HOSTS = [
    'yt3.ggpht.com', 'yt4.ggpht.com', 'lh3.ggpht.com',
    'yt3.googleusercontent.com', 'yt4.googleusercontent.com',
    'lh3.googleusercontent.com', 'yt3.gstatic.com',
];

function pfp_normalize_url(string $url): string {
    $url = trim($url);
    if ($url === '') return '';
    if (str_starts_with($url, '//')) $url = 'https:' . $url;
    if (!preg_match('~^https?://~i', $url)) return '';
    return preg_replace('~^http://~i', 'https://', $url);
}

function pfp_is_google_avatar(string $url): bool {
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    return $host !== '' && in_array($host, PFP_ALLOWED_HOSTS, true);
}

function default_avatar(?string $url): string {
    $raw = trim((string)$url);
    if ($raw === '') return DEFAULT_CHANNEL_AVATAR;

    $norm = pfp_normalize_url($raw);
    if ($norm === '') return $raw;
    if (!pfp_is_google_avatar($norm)) return $norm;

    return PFP_API_URL . '?u=' . urlencode($norm);
}

function yoodles_logo_url(string $style): string {
    $styles = [
        'default'                         => '',
        'YouTube_Nij3F'                   => '/yts/img/yoodles/YouTube_Nij3F.webp',
        'Hungary_launch_yoodle-vfl-LtVkD' => '/yts/img/yoodles/Hungary_launch_yoodle-vfl-LtVkD.webp',
        'Ukraine_launch_110x30-vflUbIt4m' => '/yts/img/yoodles/Ukraine_launch_110x30-vflUbIt4m.webp',
        'Olympics_yoodle-vfl2tEjKP'       => '/yts/img/yoodles/Olympics_yoodle-vfl2tEjKP.webp',
    ];
    return $styles[$style] ?? '';
}

function yoodles_logo_download(): array {
    $downloaded = [];
    $cacheDir = defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir() . '/pfp';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $urls = [
        'sketch'   => 'https://logos.fandom.com/wiki/File:YouTube_Yoodle_Sketch.svg',
        'musician' => 'https://logos.fandom.com/wiki/File:YouTube_Yoodle_Musician.svg',
        'gamer'    => 'https://logos.fandom.com/wiki/File:YouTube_Yoodle_Gamer.svg',
        'painter'  => 'https://logos.fandom.com/wiki/File:YouTube_Yoodle_Painter.svg',
        'robot'    => 'https://logos.fandom.com/wiki/File:YouTube_Yoodle_Robot.svg',
    ];
    foreach ($urls as $style => $url) {
        $file = $cacheDir . '/yoodle_' . $style . '.png';
        if (!file_exists($file)) {
            $result = @copy($url, $file);
            if ($result === false) {
                $downloaded[$style] = $url;
                continue;
            }
            @chmod($file, 0644);
        }
        $downloaded[$style] = $file;
    }
    return $downloaded;
}

define('GOOGLE_API_KEY',       yt_env('YT_GOOGLE_API_KEY'));
define('GOOGLE_CLIENT_ID',     yt_env('YT_GOOGLE_CLIENT_ID'));
define('GOOGLE_CLIENT_SECRET', yt_env('YT_GOOGLE_CLIENT_SECRET'));

define('GOOGLE_REDIRECT_URI', yt_env('YT_GOOGLE_REDIRECT_URI', rtrim(APP_URL, '/') . '/oauth/callback.php'));

define('GOOGLE_API_BASE_URL',            'https://www.googleapis.com');

define('GOOGLE_REQUEST_TIMEOUT',          10);
define('GOOGLE_REQUEST_CONNECT_TIMEOUT',   5);

define('GOOGLE_MAX_RETRIES',               3);
define('GOOGLE_RETRY_DELAY_MS',          500);

define('GOOGLE_REQUESTS_PER_SECOND',      10);
define('GOOGLE_DAILY_QUOTA_LIMIT',     10000);

define('GOOGLE_RESPONSE_FORMAT',       'json');
define('GOOGLE_SSL_VERIFY', true);
define('GOOGLE_SCOPES', implode(' ', [
    'https://www.googleapis.com/auth/userinfo.email',
    'https://www.googleapis.com/auth/userinfo.profile',
    'openid',
    'https://www.googleapis.com/auth/youtube.readonly',
    'https://www.googleapis.com/auth/youtube.force-ssl',
]));

define('TMDB_API_KEY', yt_env('TMDB_API_KEY', ''));
define('TMDB_API_BASE', 'https://api.themoviedb.org/3');
define('TMDB_IMG', 'https://image.tmdb.org/t/p');
define('CACHE_TTL_TMDB', 6 * 3600);

require_once __DIR__ . '/session.inc.php';
yt_session_start_readonly();

if (str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'text/html')) {
    yt_session_ensure_csrf_token();
}

require_once __DIR__ . '/cookie_auth.inc.php';
require_once __DIR__ . '/auth_bridge.inc.php';
require_once __DIR__ . '/auth.inc.php';
require_once __DIR__ . '/oauth.inc.php';