<?php
declare(strict_types=1);

require_once __DIR__ . '/session.inc.php';

if (!function_exists('yt_google_oauth_ready')) {
    function yt_google_oauth_ready(): bool
    {
        return defined('GOOGLE_CLIENT_ID')
            && defined('GOOGLE_CLIENT_SECRET')
            && GOOGLE_CLIENT_ID !== ''
            && GOOGLE_CLIENT_SECRET !== '';
    }
}

if (!function_exists('yt_safe_local_redirect')) {
    function yt_safe_local_redirect(?string $path): string
    {
        $path = trim((string)$path);
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
            return '/';
        }

        if (str_contains($path, '\\') || preg_match('/[\x00-\x1F\x7F]/', $path)) {
            return '/';
        }

        $parts = parse_url($path);
        if (!is_array($parts) || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user'])) {
            return '/';
        }

        return $path;
    }
}

if (!function_exists('yt_google_oauth_url')) {
    function yt_google_oauth_url(string $continue = '/'): string
    {
        if (!yt_google_oauth_ready()) {
            throw new RuntimeException('Google OAuth is not configured. Add the client ID and client secret to the private configuration file.');
        }

        if (!yt_session_start()) {
            throw new RuntimeException('The PHP session could not be started.');
        }

        $state = bin2hex(random_bytes(32));
        $_SESSION['google_oauth_state'] = $state;
        $_SESSION['google_oauth_started_at'] = time();
        $_SESSION['google_oauth_continue'] = yt_safe_local_redirect($continue);

        session_write_close();

        $parameters = [
            'client_id' => GOOGLE_CLIENT_ID,
            'redirect_uri' => GOOGLE_REDIRECT_URI,
            'response_type' => 'code',
            'scope' => GOOGLE_SCOPES,
            'access_type' => 'offline',
            'include_granted_scopes' => 'true',
            'prompt' => 'consent select_account',
            'state' => $state,
        ];

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }
}

if (!function_exists('yt_google_http_request')) {
    function yt_google_http_request(
        string $url,
        string $method = 'GET',
        array $headers = [],
        ?string $body = null
    ): array {
        $parts = parse_url($url);
        $host = strtolower((string)($parts['host'] ?? ''));
        $allowedHosts = [
            'oauth2.googleapis.com',
            'openidconnect.googleapis.com',
            'www.googleapis.com',
        ];

        if (($parts['scheme'] ?? '') !== 'https' || !in_array($host, $allowedHosts, true)) {
            throw new InvalidArgumentException('The Google API URL is not allowed.');
        }

        $handle = curl_init($url);
        if (!$handle instanceof CurlHandle) {
            throw new RuntimeException('cURL could not be initialized.');
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => GOOGLE_REQUEST_CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT => GOOGLE_REQUEST_TIMEOUT,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
        ];

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($handle, $options);
        $response = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = $response === false ? curl_error($handle) : '';

        if ($response === false) {
            throw new RuntimeException('Google request failed: ' . $error);
        }

        $decoded = $response === '' ? [] : json_decode((string)$response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Google returned a response that was not valid JSON.');
        }

        return [
            'status' => $status,
            'data' => $decoded,
        ];
    }
}

if (!function_exists('yt_google_exchange_code')) {
    function yt_google_exchange_code(string $code): array
    {
        $form = http_build_query([
            'code' => $code,
            'client_id' => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'redirect_uri' => GOOGLE_REDIRECT_URI,
            'grant_type' => 'authorization_code',
        ], '', '&', PHP_QUERY_RFC3986);

        $response = yt_google_http_request(
            'https://oauth2.googleapis.com/token',
            'POST',
            ['Content-Type: application/x-www-form-urlencoded'],
            $form
        );

        if ($response['status'] !== 200 || empty($response['data']['access_token'])) {
            throw new RuntimeException('Google did not issue an access token. Check the OAuth redirect URI and application settings.');
        }

        return $response['data'];
    }
}

if (!function_exists('yt_google_access_token')) {
    function yt_google_access_token(): ?string
    {
        if (!yt_session_start()) {
            return null;
        }

        $tokens = $_SESSION['google_tokens'] ?? null;
        if (!is_array($tokens)) {
            return null;
        }

        $accessToken = (string)($tokens['access_token'] ?? '');
        $expiresAt = (int)($tokens['expires_at'] ?? 0);

        if ($accessToken !== '' && $expiresAt > time() + 60) {
            return $accessToken;
        }

        $refreshToken = (string)($tokens['refresh_token'] ?? '');
        if ($refreshToken === '' || !yt_google_oauth_ready()) {
            return null;
        }

        $form = http_build_query([
            'client_id' => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ], '', '&', PHP_QUERY_RFC3986);

        try {
            $response = yt_google_http_request(
                'https://oauth2.googleapis.com/token',
                'POST',
                ['Content-Type: application/x-www-form-urlencoded'],
                $form
            );
        } catch (Throwable $error) {
            error_log('[google-oauth] token refresh failed: ' . $error->getMessage());
            return null;
        }

        if ($response['status'] !== 200 || empty($response['data']['access_token'])) {
            error_log('[google-oauth] token refresh was rejected with HTTP ' . $response['status']);
            return null;
        }

        $tokens['access_token'] = (string)$response['data']['access_token'];
        $tokens['expires_at'] = time() + max(60, (int)($response['data']['expires_in'] ?? 3600));
        $_SESSION['google_tokens'] = $tokens;

        return $tokens['access_token'];
    }
}

if (!function_exists('yt_google_api_request')) {
    function yt_google_api_request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null
    ): ?array {
        if (!preg_match('~^/youtube/v3/[A-Za-z][A-Za-z0-9]*(?:/[A-Za-z][A-Za-z0-9]*)?$~D', $path)) {
            throw new InvalidArgumentException('Only YouTube Data API v3 endpoints are allowed.');
        }

        $method = strtoupper($method);
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new InvalidArgumentException('The HTTP method is not allowed for YouTube Data API requests.');
        }

        $token = yt_google_access_token();
        if ($token === null) {
            return null;
        }

        $queryString = $query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $payload = $body === null
            ? null
            : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $headers = [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ];
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        try {
            $response = yt_google_http_request(
                'https://www.googleapis.com' . $path . $queryString,
                $method,
                $headers,
                $payload
            );
        } catch (Throwable $error) {
            error_log('[google-api] YouTube Data API request failed: ' . $error->getMessage());
            return null;
        }

        if ($response['status'] < 200 || $response['status'] >= 300) {
            $reason = (string)($response['data']['error']['errors'][0]['reason'] ?? 'api_error');
            error_log('[google-api] YouTube Data API returned HTTP ' . $response['status'] . ' (' . $reason . ').');
            return null;
        }

        return $response['data'] === [] ? ['ok' => true] : $response['data'];
    }
}

if (!function_exists('yt_has_google_api_auth')) {
    function yt_has_google_api_auth(): bool
    {
        return yt_google_access_token() !== null;
    }
}

if (!function_exists('yt_google_user')) {
    function yt_google_user(): ?array
    {
        if (!yt_session_start()) {
            return null;
        }

        $user = $_SESSION['google_user'] ?? null;
        return is_array($user) ? $user : null;
    }
}
