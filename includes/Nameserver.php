<?php
declare(strict_types=1);

namespace OldPipe\Includes\Nameserver;

use RuntimeException;

final class Nameserver
{
    public static function resolve(string $host): string
    {
        $host = strtolower(trim($host));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) {
            return '';
        }

        $candidates = [];

        if (class_exists('BlueLibraries\\Dns\\Facade\\DNS')) {
            try {
                $resolved = \BlueLibraries\Dns\Facade\DNS::resolve($host);
                if (is_string($resolved)) {
                    $candidates[] = $resolved;
                }
            } catch (\Throwable $error) {
                error_log('[nameserver] DNS resolver failed for ' . $host . ': ' . $error->getMessage());
            }
        }

        if (function_exists('dns_get_record') && defined('DNS_A')) {
            try {
                foreach (@dns_get_record($host, DNS_A) ?: [] as $record) {
                    if (isset($record['ip']) && is_string($record['ip'])) {
                        $candidates[] = $record['ip'];
                    }
                }
            } catch (\Throwable $error) {
                error_log('[nameserver] DNS record lookup failed for ' . $host . ': ' . $error->getMessage());
            }
        }

        foreach ($candidates as $candidate) {
            $ip = trim($candidate);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }

        return '';
    }

    public static function resolveAndRequest(string $url, string $targetIp = '', string $cookieHeader = ''): string|false
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new RuntimeException('The upstream URL is invalid.');
        }

        $scheme = strtolower((string)$parts['scheme']);
        $host = strtolower((string)$parts['host']);
        $port = (int)($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        if ($scheme !== 'https') {
            throw new RuntimeException('Upstream requests must use HTTPS.');
        }

        if (!self::isAllowedHost($host)) {
            throw new RuntimeException('The upstream host is not on the allowed list.');
        }

        if ($targetIp === '') {
            $targetIp = self::resolve($host);
        }

        if (!filter_var($targetIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new RuntimeException('A public upstream IP address could not be resolved.');
        }

        $headers = [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/128.0.0.0 Safari/537.36',
            'Accept: */*',
            'Accept-Language: en-US,en;q=0.9',
        ];

        if ($cookieHeader !== '') {
            if ($host !== 'www.youtube.com' && $host !== 'youtube.com') {
                throw new RuntimeException('YouTube cookies may only be sent to YouTube.');
            }
            if (str_contains($cookieHeader, "\r") || str_contains($cookieHeader, "\n")) {
                throw new RuntimeException('The cookie header contains invalid line breaks.');
            }
            $headers[] = 'Cookie: ' . $cookieHeader;
        }

        $handle = curl_init($url);
        if (!$handle instanceof \CurlHandle) {
            throw new RuntimeException('cURL could not be initialized.');
        }

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RESOLVE => [sprintf('%s:%d:%s', $host, $port, $targetIp)],
        ]);

        $response = curl_exec($handle);
        if ($response === false) {
            error_log('[nameserver] upstream request failed: ' . curl_error($handle));
        }

        return is_string($response) ? $response : false;
    }

    private static function isAllowedHost(string $host): bool
    {
        $allowed = [
            'youtube.com',
            'www.youtube.com',
            'youtubei.googleapis.com',
            'www.googleapis.com',
            'oauth2.googleapis.com',
            'openidconnect.googleapis.com',
        ];

        return in_array($host, $allowed, true);
    }
}
