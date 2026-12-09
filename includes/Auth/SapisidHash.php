<?php
declare(strict_types=1);

namespace OldPipe\Auth;

final class SapisidHash
{
    public static function generate(CookieJar $jar, string $origin = 'https://www.youtube.com'): ?string
    {
        $sapisid = $jar->get('SAPISID')
            ?? $jar->get('__Secure-3PAPISID')
            ?? $jar->get('__Secure-1PAPISID')
            ?? '';

        if ($sapisid === '') {
            return null;
        }

        $ts = (string) time();
        $hash = sha1($ts . ' ' . $sapisid . ' ' . $origin);

        return 'SAPISIDHASH ' . $ts . '_' . $hash;
    }
}