<?php
declare(strict_types=1);

namespace OldPipe\Auth;

final class CookieJar
{
    private array $cookies = [];

    public function __construct(array $cookies = [])
    {
        foreach ($cookies as $name => $value) {
            $this->set((string) $name, (string) $value);
        }
    }

    public static function fromString(string $raw): self
    {
        $jar = new self();
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);

        foreach (explode("\n", $raw) as $line) {
            $line = trim($line);
            if ($line === '' || (isset($line[0]) && $line[0] === '#')) {
                continue;
            }
            if (stripos($line, 'cookie:') === 0) {
                $line = trim(substr($line, 7));
            }
            if (strpos($line, '=') === false) {
                continue;
            }
            foreach (explode(';', $line) as $pair) {
                $pair = trim($pair);
                if ($pair === '' || strpos($pair, '=') === false) {
                    continue;
                }
                [$k, $v] = explode('=', $pair, 2);
                $jar->set(trim($k), trim($v));
            }
        }

        return $jar;
    }

    public static function fromRequestCookies(): self
    {
        $names = [
            'SID', 'HSID', 'SSID', 'APISID', 'SAPISID',
            '__Secure-1PSID', '__Secure-3PSID',
            '__Secure-1PAPISID', '__Secure-3PAPISID',
            'LOGIN_INFO', 'PREF', 'VISITOR_INFO1_LIVE', 'YSC',
            'YT2012SESS', 'YTSESSID',
        ];

        $jar = new self();
        foreach ($names as $name) {
            if (isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) && $_COOKIE[$name] !== '') {
                $jar->set($name, $_COOKIE[$name]);
            }
        }
        return $jar;
    }

    public function set(string $name, string $value): void
    {
        if ($name === '') {
            return;
        }
        $this->cookies[$name] = $value;
    }

    public function get(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->cookies[$name]) && $this->cookies[$name] !== '';
    }

    public function all(): array
    {
        return $this->cookies;
    }

    public function isEmpty(): bool
    {
        return $this->cookies === [];
    }

    public function hasAuthCookies(): bool
    {
        $authKeys = [
            'SID', 'HSID', 'SSID', 'APISID', 'SAPISID',
            '__Secure-1PSID', '__Secure-3PSID', 'LOGIN_INFO',
        ];
        foreach ($authKeys as $key) {
            if ($this->has($key)) {
                return true;
            }
        }
        return false;
    }

    public function toHeader(): string
    {
        $parts = [];
        foreach ($this->cookies as $name => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            $parts[] = $name . '=' . $value;
        }
        return implode('; ', $parts);
    }

    public function merge(CookieJar $other): void
    {
        foreach ($other->all() as $name => $value) {
            $this->set($name, $value);
        }
    }
}