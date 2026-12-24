<?php
declare(strict_types=1);

function oldpipe_current_version(): string
{
    if (defined('OLDPIPE_VERSION') && OLDPIPE_VERSION !== '') {
        return (string)OLDPIPE_VERSION;
    }

    // локальный файл VERSION в установке (если его нет — версия по умолчанию)
    $base = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__);
    foreach (['VERSION', 'version.txt'] as $file) {
        $path = $base . DIRECTORY_SEPARATOR . $file;
        if (is_file($path)) {
            $raw = @file_get_contents($path);
            if ($raw !== false) {
                $version = oldpipe_normalize_version($raw);
                if ($version !== '') {
                    return $version;
                }
            }
        }
    }

    return '1.0';
}

function oldpipe_github_repo(): string
{
    if (defined('OLDPIPE_GITHUB_REPO') && OLDPIPE_GITHUB_REPO !== '') {
        return (string)OLDPIPE_GITHUB_REPO;
    }
    return 'kawe-ui/OldPipe-2012';
}

function oldpipe_update_cache_file(): string
{
    $base = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__);
    return $base . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'update_version.json';
}

function oldpipe_read_version_cache(int $ttl): ?array
{
    $file = oldpipe_update_cache_file();
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false) {
        return null;
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || !array_key_exists('version', $data) || !isset($data['time'])) {
        return null;
    }
    if ((int)$data['time'] <= time() - $ttl) {
        return null;
    }
    return ['version' => (string)$data['version'], 'time' => (int)$data['time']];
}

function oldpipe_http_get(string $url): string
{
    $ctx = stream_context_create([
        'http' => [
            'method'  => 'GET',
            'timeout' => 4,
            'header'  => "User-Agent: OldPipe-update-check\r\n"
                . "Accept: */*\r\n",
        ],
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    return $raw === false ? '' : $raw;
}

/** Оставляет из строки только нормальный номер вида 2.0 / 2.0.1 (иначе ''). */
function oldpipe_normalize_version(string $value): string
{
    $value = trim($value);
    if (preg_match('/v?(\d+(?:\.\d+)+|\d+)/i', $value, $m)) {
        return $m[1];
    }
    return '';
}

/**
 * Версия из самого репозитория (repository), как в Cosmic Panda:
 * 1) файл VERSION в корне репозитория (main/master);
 * 2) строка с версией в README.md (например "Version: 2.0");
 * 3) fallback: GitHub releases/tags, если их опубликуют.
 */
function oldpipe_fetch_remote_version(): string
{
    $repo = oldpipe_github_repo();
    $branches = ['main', 'master'];

    // 1) VERSION файл в репозитории
    foreach ($branches as $branch) {
        foreach (['VERSION', 'version.txt'] as $file) {
            $raw = oldpipe_http_get(
                'https://raw.githubusercontent.com/' . $repo . '/' . $branch . '/' . $file
            );
            if ($raw === '') {
                continue;
            }
            $version = oldpipe_normalize_version($raw);
            if ($version !== '') {
                return $version;
            }
        }
    }

    // 2) версия в README.md репозитория
    foreach ($branches as $branch) {
        $raw = oldpipe_http_get(
            'https://raw.githubusercontent.com/' . $repo . '/' . $branch . '/README.md'
        );
        if ($raw === '') {
            continue;
        }
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            if (preg_match('/(?:version|верси)[^0-9]{0,12}v?(\d+(?:\.\d+)+|\d+)/iu', $line, $m)) {
                return $m[1];
            }
        }
    }

    // 3) fallback: releases / tags
    foreach ([
        'https://api.github.com/repos/' . $repo . '/releases/latest',
        'https://api.github.com/repos/' . $repo . '/tags',
    ] as $url) {
        $raw = oldpipe_http_get($url);
        if ($raw === '') {
            continue;
        }
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            continue;
        }
        if (isset($json['tag_name']) && is_string($json['tag_name'])) {
            $version = oldpipe_normalize_version($json['tag_name']);
            if ($version !== '') {
                return $version;
            }
        }
        if (isset($json[0]['tag_name']) && is_string($json[0]['tag_name'])) {
            $version = oldpipe_normalize_version($json[0]['tag_name']);
            if ($version !== '') {
                return $version;
            }
        }
        if (isset($json[0]['name']) && is_string($json[0]['name'])) {
            $version = oldpipe_normalize_version($json[0]['name']);
            if ($version !== '') {
                return $version;
            }
        }
    }

    return '';
}

function oldpipe_latest_version(): string
{
    static $memo = null;
    if ($memo !== null) {
        return $memo;
    }

    if (defined('OLDPIPE_UPDATE_CHECK') && !OLDPIPE_UPDATE_CHECK) {
        return $memo = '';
    }

    $cached = oldpipe_read_version_cache(3600);
    if ($cached !== null && $cached['version'] !== '') {
        return $memo = $cached['version'];
    }

    if ($cached !== null && $cached['version'] === '') {
        return $memo = '';
    }

    $version = oldpipe_fetch_remote_version();

    $file = oldpipe_update_cache_file();
    $dir  = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    @file_put_contents($file, json_encode([
        'version' => $version,
        'time'    => time(),
    ]));

    return $memo = $version;
}

function oldpipe_update_available(): bool
{
    $latest = oldpipe_latest_version();
    if ($latest === '') {
        return false;
    }
    return version_compare($latest, oldpipe_current_version(), '>');
}
