<?php
declare(strict_types=1);

namespace OldPipe\Network;

final class NetworkClient
{
    private const DEFAULT_TIMEOUT = 20;
    private const DEFAULT_CONNECT_TIMEOUT = 10;

    private string $userAgent;
    private string $origin;
    private array $defaultHeaders;
    private ?string $proxyHost;
    private int $proxyPort;
    private int $proxyType;
    private string $proxyUser;
    private string $proxyPass;
    private bool $verifySsl;
    private ?string $caBundle;

    public function __construct(
        string $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
        string $origin = 'https://www.youtube.com',
        ?string $proxyHost = null,
        int $proxyPort = 0,
        int $proxyType = CURLPROXY_HTTP,
        string $proxyUser = '',
        string $proxyPass = '',
        bool $verifySsl = true,
        ?string $caBundle = null
    ) {
        $this->userAgent = $userAgent;
        $this->origin = $origin;
        $this->defaultHeaders = [
            'Accept' => 'application/json, text/plain, */*',
            'Accept-Language' => 'en-US,en;q=0.9',
            'Origin' => $origin,
            'Referer' => rtrim($origin, '/') . '/',
        ];
        $this->proxyHost = $proxyHost;
        $this->proxyPort = $proxyPort;
        $this->proxyType = $proxyType;
        $this->proxyUser = $proxyUser;
        $this->proxyPass = $proxyPass;
        $this->verifySsl = $verifySsl;
        $this->caBundle = $caBundle;
    }

    public static function fromConfig(): self
    {
        $proxyHost = defined('PROXY_HOST') ? (string) PROXY_HOST : '';
        $proxyPort = defined('PROXY_PORT') ? (int) PROXY_PORT : 0;
        $proxyType = defined('PROXY_TYPE') ? (int) PROXY_TYPE : CURLPROXY_HTTP;
        $proxyUser = defined('PROXY_USER') ? (string) PROXY_USER : '';
        $proxyPass = defined('PROXY_PASS') ? (string) PROXY_PASS : '';

        $caBundle = null;
        foreach ([
            'C:/Program Files/Ampps/php/extras/ssl/cacert.pem',
            'C:/Ampps/php/extras/ssl/cacert.pem',
            '/etc/ssl/certs/ca-certificates.crt',
        ] as $candidate) {
            if (is_file($candidate)) {
                $caBundle = $candidate;
                break;
            }
        }

        return new self(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
            'https://www.youtube.com',
            $proxyHost !== '' ? $proxyHost : null,
            $proxyPort,
            $proxyType,
            $proxyUser,
            $proxyPass,
            true,
            $caBundle
        );
    }

    public function get(string $url, array $headers = [], array $cookies = []): Response
    {
        return $this->request('GET', $url, null, $headers, $cookies);
    }

    public function post(string $url, $body = null, array $headers = [], array $cookies = []): Response
    {
        return $this->request('POST', $url, $body, $headers, $cookies);
    }

    public function postJson(string $url, array $payload, array $headers = [], array $cookies = []): Response
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return new Response(0, '', [], 'Failed to encode JSON payload');
        }

        $headers['Content-Type'] = 'application/json';
        $headers['Content-Length'] = (string) strlen($json);

        return $this->request('POST', $url, $json, $headers, $cookies);
    }

    private function request(
        string $method,
        string $url,
        $body,
        array $headers,
        array $cookies
    ): Response {
        $ch = curl_init();
        if ($ch === false) {
            return new Response(0, '', [], 'curl_init failed');
        }

        $mergedHeaders = array_merge($this->defaultHeaders, $headers);
        $mergedHeaders['User-Agent'] = $this->userAgent;

        if ($cookies !== []) {
            $cookieParts = [];
            foreach ($cookies as $name => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $cookieParts[] = $name . '=' . $value;
            }
            if ($cookieParts !== []) {
                $mergedHeaders['Cookie'] = implode('; ', $cookieParts);
            }
        }

        $headerLines = [];
        foreach ($mergedHeaders as $key => $value) {
            $headerLines[] = $key . ': ' . $value;
        }

        $opts = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::DEFAULT_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => self::DEFAULT_CONNECT_TIMEOUT,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_ENCODING => '',
        ];

        if (strtoupper($method) === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = $body ?? '';
        } else {
            $opts[CURLOPT_HTTPGET] = true;
        }

        if ($this->verifySsl) {
            $opts[CURLOPT_SSL_VERIFYPEER] = true;
            $opts[CURLOPT_SSL_VERIFYHOST] = 2;
            if ($this->caBundle !== null) {
                $opts[CURLOPT_CAINFO] = $this->caBundle;
            }
        } else {
            $opts[CURLOPT_SSL_VERIFYPEER] = false;
            $opts[CURLOPT_SSL_VERIFYHOST] = 0;
        }

        if ($this->proxyHost !== null && $this->proxyPort > 0) {
            $opts[CURLOPT_PROXY] = $this->proxyHost;
            $opts[CURLOPT_PROXYPORT] = $this->proxyPort;
            $opts[CURLOPT_PROXYTYPE] = $this->proxyType;
            if ($this->proxyUser !== '') {
                $opts[CURLOPT_PROXYUSERPWD] = $this->proxyUser . ':' . $this->proxyPass;
            }
        }

        curl_setopt_array($ch, $opts);

        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);

        if ($raw === false || $errno !== 0) {
            return new Response(0, '', [], $error !== '' ? $error : 'Network error');
        }

        $rawHeaders = substr((string) $raw, 0, $headerSize);
        $bodyContent = substr((string) $raw, $headerSize);
        $parsedHeaders = $this->parseHeaders($rawHeaders);

        return new Response($statusCode, $bodyContent, $parsedHeaders, null);
    }

    private function parseHeaders(string $raw): array
    {
        $result = [];
        $lines = explode("\r\n", $raw);
        foreach ($lines as $line) {
            if ($line === '' || str_starts_with($line, 'HTTP/')) {
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $name = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));
            $result[$name] = $value;
        }
        return $result;
    }
}