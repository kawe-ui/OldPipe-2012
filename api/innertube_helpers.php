<?php
declare(strict_types=1);

if (!function_exists('itube_clients')) {
    function itube_clients(): array
    {
        $webVer = defined('INNERTUBE_CLIENT_VER') ? (string) INNERTUBE_CLIENT_VER : '2.20260709.01.00';
        return [
            'WEB' => [
                'clientName' => 'WEB',
                'clientVersion' => $webVer,
                'clientId' => '1',
                'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
            ],
            'ANDROID' => [
                'clientName' => 'ANDROID',
                'clientVersion' => '20.10.38',
                'clientId' => '3',
                'ua' => 'com.google.android.youtube/20.10.38 (Linux; U; Android 11) gzip',
            ],
            'TVHTML5' => [
                'clientName' => 'TVHTML5',
                'clientVersion' => '7.20250312.15.00',
                'clientId' => '7',
                'ua' => 'Mozilla/5.0 (ChromiumStylePlatform) Cobalt/Version',
            ],
            'IOS' => [
                'clientName' => 'IOS',
                'clientVersion' => '20.10.4',
                'clientId' => '5',
                'ua' => 'com.google.ios.youtube/20.10.4 (iPhone16,2; U; CPU iOS 18_3_2 like Mac OS X;)',
            ],
            'WEB_REMIX' => [
                'clientName' => 'WEB_REMIX',
                'clientVersion' => '1.20240724.01.00',
                'clientId' => '67',
                'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
            ],
        ];
    }
}

if (!function_exists('itube_build_context')) {
    function itube_build_context(array $client): array
    {
        $ctx = [
            'client' => [
                'hl' => 'en',
                'gl' => 'US',
                'clientName' => $client['clientName'],
                'clientVersion' => $client['clientVersion'],
                'userAgent' => $client['ua'],
                'originalUrl' => defined('INNERTUBE_ORIGIN') ? INNERTUBE_ORIGIN : 'https://www.youtube.com',
                'platform' => 'DESKTOP',
                'utcOffsetMinutes' => 0,
            ],
            'user' => ['lockedSafetyMode' => false],
            'request' => [
                'useSsl' => true,
                'internalExperimentFlags' => [],
                'consistencyTokenJars' => [],
            ],
        ];
        if (($client['clientName'] ?? '') === 'ANDROID') {
            $ctx['client']['androidSdkVersion'] = 30;
            $ctx['client']['osName'] = 'Android';
            $ctx['client']['osVersion'] = '11';
            $ctx['client']['platform'] = 'MOBILE';
        } elseif (($client['clientName'] ?? '') === 'IOS') {
            $ctx['client']['deviceMake'] = 'Apple';
            $ctx['client']['deviceModel'] = 'iPhone16,2';
            $ctx['client']['osName'] = 'iPhone';
            $ctx['client']['osVersion'] = '18.3.2.22D82';
            $ctx['client']['platform'] = 'MOBILE';
        } elseif (($client['clientName'] ?? '') === 'TVHTML5') {
            $ctx['client']['platform'] = 'TV';
        }
        if (function_exists('innertube_context')) {
            $base = innertube_context();
            if (is_array($base)) {
                if (!empty($base['client']) && is_array($base['client'])) {
                    $ctx['client'] = array_merge($base['client'], $ctx['client']);
                    $ctx['client']['clientName'] = $client['clientName'];
                    $ctx['client']['clientVersion'] = $client['clientVersion'];
                }
            }
        }
        return $ctx;
    }
}

if (!function_exists('itube_raw_post')) {
    function itube_raw_post(string $endpoint, array $payload, array $client): array
    {
        $baseUrl = defined('INNERTUBE_BASE_URL')
            ? rtrim((string) INNERTUBE_BASE_URL, '/') . '/'
            : 'https://www.youtube.com/youtubei/v1/';
        $apiKey = defined('INNERTUBE_API_KEY')
            ? (string) INNERTUBE_API_KEY
            : 'AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8';

        $body = $payload;
        $body['context'] = itube_build_context($client);
        $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return ['ok' => false, 'error' => 'json_encode failed', 'data' => null, 'http' => 0];
        }

        $url = $baseUrl . ltrim($endpoint, '/') . '?key=' . rawurlencode($apiKey) . '&prettyPrint=false';
        $headers = [
            'Content-Type: application/json',
            'Content-Length: ' . strlen($json),
            'Accept: application/json',
            'Accept-Language: en-US,en;q=0.9',
            'Origin: ' . (defined('INNERTUBE_ORIGIN') ? INNERTUBE_ORIGIN : 'https://www.youtube.com'),
            'Referer: ' . (defined('INNERTUBE_ORIGIN') ? INNERTUBE_ORIGIN : 'https://www.youtube.com') . '/',
            'X-YouTube-Client-Name: ' . ($client['clientId'] ?? '1'),
            'X-YouTube-Client-Version: ' . ($client['clientVersion'] ?? ''),
            'X-Origin: ' . (defined('INNERTUBE_ORIGIN') ? INNERTUBE_ORIGIN : 'https://www.youtube.com'),
            'User-Agent: ' . ($client['ua'] ?? 'Mozilla/5.0'),
        ];

        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'error' => 'curl_init failed', 'data' => null, 'http' => 0];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_ENCODING => '',
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        if (function_exists('_itube_ssl_opts')) {
            _itube_ssl_opts($ch);
        } else {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        }
        if (function_exists('_itube_proxy_opts')) {
            _itube_proxy_opts($ch);
        }

        $raw = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);

        if ($raw === false || $raw === '') {
            return ['ok' => false, 'error' => ($err !== '' ? $err : 'empty body') . ' HTTP' . $http, 'data' => null, 'http' => $http];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return ['ok' => false, 'error' => 'bad json HTTP' . $http, 'data' => null, 'http' => $http];
        }
        if ($http >= 400 && $http !== 404) {
            $msg = is_array($data['error'] ?? null)
                ? (string) ($data['error']['message'] ?? ('HTTP ' . $http))
                : ('HTTP ' . $http);
            return ['ok' => false, 'error' => $msg, 'data' => $data, 'http' => $http];
        }
        return ['ok' => true, 'error' => '', 'data' => $data, 'http' => $http];
    }
}

if (!function_exists('innertube_request')) {
    function innertube_request(string $endpoint, array $payload, array $preferClients = ['WEB', 'ANDROID', 'TVHTML5']): array
    {
        if (function_exists('innertube_post') && in_array('WEB', $preferClients, true)) {
            $data = @innertube_post($endpoint, $payload);
            if (is_array($data) && $data !== []) {
                $badPlayer = $endpoint === 'player'
                    && isset($data['playabilityStatus']['status'])
                    && !in_array($data['playabilityStatus']['status'], ['OK', 'LIVE_STREAM', 'LIVE_STREAM_OFFLINE'], true)
                    && empty($data['streamingData'])
                    && empty($data['videoDetails']);
                if (!$badPlayer) {
                    return ['success' => true, 'error' => '', 'data' => $data, 'client' => 'WEB'];
                }
            }
        }

        if (function_exists('innertube_post_as')) {
            $clients = itube_clients();
            foreach ($preferClients as $name) {
                if ($name === 'WEB' || !isset($clients[$name])) {
                    continue;
                }
                $c = $clients[$name];
                $clientArr = [
                    'clientName' => $c['clientName'],
                    'clientVersion' => $c['clientVersion'],
                ];
                if ($name === 'ANDROID') {
                    $clientArr['androidSdkVersion'] = 30;
                    $clientArr['osName'] = 'Android';
                    $clientArr['osVersion'] = '11';
                } elseif ($name === 'IOS') {
                    $clientArr['deviceMake'] = 'Apple';
                    $clientArr['deviceModel'] = 'iPhone16,2';
                    $clientArr['osName'] = 'iPhone';
                    $clientArr['osVersion'] = '18.3.2.22D82';
                } elseif ($name === 'TVHTML5') {
                    $clientArr['platform'] = 'TV';
                }
                $headers = [
                    'Origin: ' . (defined('INNERTUBE_ORIGIN') ? INNERTUBE_ORIGIN : 'https://www.youtube.com'),
                    'Referer: ' . (defined('INNERTUBE_ORIGIN') ? INNERTUBE_ORIGIN : 'https://www.youtube.com') . '/',
                    'X-YouTube-Client-Name: ' . $c['clientId'],
                    'X-YouTube-Client-Version: ' . $c['clientVersion'],
                    'User-Agent: ' . $c['ua'],
                    'Accept-Language: en-US,en;q=0.9',
                ];
                $data = @innertube_post_as($endpoint, $payload, $clientArr, $headers);
                if (is_array($data) && $data !== []) {
                    return ['success' => true, 'error' => '', 'data' => $data, 'client' => $name];
                }
            }
        }

        $clients = itube_clients();
        $last = 'no clients';
        foreach ($preferClients as $name) {
            if (!isset($clients[$name])) {
                continue;
            }
            $res = itube_raw_post($endpoint, $payload, $clients[$name]);
            if (!$res['ok'] || !is_array($res['data'])) {
                $last = $res['error'] !== '' ? $res['error'] : $last;
                continue;
            }
            return ['success' => true, 'error' => '', 'data' => $res['data'], 'client' => $name];
        }
        return ['success' => false, 'error' => $last, 'data' => null, 'client' => null];
    }
}

if (!function_exists('itube_get')) {
    function itube_get($node, array $path, $default = null)
    {
        foreach ($path as $k) {
            if (!is_array($node) || !array_key_exists($k, $node)) {
                return $default;
            }
            $node = $node[$k];
        }
        return $node;
    }
}

if (!function_exists('itube_runs_text')) {
    function itube_runs_text($node): string
    {
        if (is_string($node)) {
            return trim($node);
        }
        if (!is_array($node)) {
            return '';
        }
        if (isset($node['simpleText']) && is_string($node['simpleText'])) {
            return trim($node['simpleText']);
        }
        if (isset($node['content']) && is_string($node['content'])) {
            return trim($node['content']);
        }
        if (!empty($node['runs']) && is_array($node['runs'])) {
            $s = '';
            foreach ($node['runs'] as $r) {
                if (is_array($r)) {
                    $s .= $r['text'] ?? '';
                }
            }
            return trim($s);
        }
        $a = itube_get($node, ['accessibility', 'accessibilityData', 'label'], null);
        if (is_string($a)) {
            return trim($a);
        }
        $b = itube_get($node, ['accessibilityData', 'label'], null);
        return is_string($b) ? trim($b) : '';
    }
}

if (!function_exists('itube_https')) {
    function itube_https(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, '//')) {
            return 'https:' . $url;
        }
        if (str_starts_with($url, 'http://')) {
            return 'https://' . substr($url, 7);
        }
        return $url;
    }
}

if (!function_exists('itube_best_thumb')) {
    function itube_best_thumb(array $thumbs): string
    {
        $best = '';
        $bestW = -1;
        foreach ($thumbs as $t) {
            if (!is_array($t)) {
                continue;
            }
            $u = (string) ($t['url'] ?? '');
            if ($u === '') {
                continue;
            }
            $w = (int) ($t['width'] ?? 0);
            if ($w >= $bestW) {
                $bestW = $w;
                $best = $u;
            }
        }
        return itube_https($best);
    }
}

if (!function_exists('itube_thumb_id')) {
    function itube_thumb_id(string $id): string
    {
        return $id !== '' ? ('https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg') : '';
    }
}

if (!function_exists('itube_normalize_views')) {
    /**
     * Return only a formatted integer view count (e.g. "11,145,560").
     * Templates append " views" themselves — never include the word here.
     */
    function itube_normalize_views($raw): string
    {
        if ($raw === null || $raw === '') {
            return '';
        }
        if (is_int($raw) || is_float($raw)) {
            $n = (int) $raw;
            return $n > 0 ? number_format($n, 0, '.', ',') : '';
        }
        $s = trim((string) $raw);
        if ($s === '') {
            return '';
        }
        /* already pure digits / formatted */
        if (preg_match('/^[\d\s,]+$/', $s)) {
            $n = (int) preg_replace('/[^\d]/', '', $s);
            return $n > 0 ? number_format($n, 0, '.', ',') : '';
        }
        if (function_exists('expand_count')) {
            $exp = expand_count($s);
            if ($exp !== '' && ctype_digit($exp) && (int) $exp > 0) {
                return number_format((int) $exp, 0, '.', ',');
            }
        }
        /* K/M/B manual */
        if (preg_match('/([\d]+(?:[.,][\d]+)?)\s*([KMB])/i', $s, $m)) {
            $mult = ['K' => 1000, 'M' => 1000000, 'B' => 1000000000][strtoupper($m[2])];
            $n = (int) round((float) str_replace(',', '', $m[1]) * $mult);
            return $n > 0 ? number_format($n, 0, '.', ',') : '';
        }
        $digits = preg_replace('/[^\d]/', '', $s);
        if ($digits !== '' && $digits !== null) {
            $n = (int) $digits;
            return $n > 0 ? number_format($n, 0, '.', ',') : '';
        }
        return '';
    }
}

if (!function_exists('itube_parse_content_item')) {
    /**
     * Normalize one feed/renderer item into a stable array for OldPipe templates.
     * Handles videoRenderer, gridVideoRenderer, compactVideoRenderer,
     * reelItemRenderer, shortsLockupViewModel, lockupViewModel (video + live + short).
     * All deep keys use null-safe accessors — never throws on missing structure.
     */
    function itube_parse_content_item(array $item): ?array
    {
        $empty = static function (string $id, string $title, array $extra = []): array {
            $base = [
                'id'           => $id,
                'title'        => $title,
                'author'       => '',
                'authorId'     => '',
                'authorAvatar' => function_exists('default_avatar') ? default_avatar('') : '',
                'thumbnail'    => itube_thumb_id($id),
                'duration'     => '',
                'views'        => '',
                'description'  => '',
                'publishedAgo' => '',
                'type'         => 'video',
                'isLive'       => false,
                'isShort'      => false,
                'isUpcoming'   => false,
            ];
            return array_merge($base, $extra);
        };

        /* ---------- classic video renderers ---------- */
        $vr = $item['videoRenderer'] ?? $item['gridVideoRenderer'] ?? $item['compactVideoRenderer'] ?? null;
        if (is_array($vr)) {
            $id = (string) ($vr['videoId'] ?? '');
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                return null;
            }
            $title = itube_runs_text($vr['title'] ?? []);
            if ($title === '') {
                return null;
            }

            $isLive = false;
            $isUpcoming = false;
            $duration = itube_runs_text($vr['lengthText'] ?? []);

            foreach ($vr['thumbnailOverlays'] ?? [] as $ov) {
                if (!is_array($ov)) {
                    continue;
                }
                $style = (string) itube_get($ov, ['thumbnailOverlayTimeStatusRenderer', 'style'], '');
                $txt = itube_runs_text(itube_get($ov, ['thumbnailOverlayTimeStatusRenderer', 'text'], []));
                if ($style === 'LIVE' || stripos($txt, 'LIVE') !== false) {
                    $isLive = true;
                    $duration = 'LIVE';
                } elseif ($style === 'UPCOMING' || stripos($txt, 'UPCOMING') !== false || stripos($txt, 'Scheduled') !== false) {
                    $isUpcoming = true;
                    if ($duration === '') {
                        $duration = $txt !== '' ? $txt : 'UPCOMING';
                    }
                } elseif ($duration === '' && preg_match('/^\d{1,2}(?::\d{2}){1,2}$/', $txt)) {
                    $duration = $txt;
                }
            }
            foreach ($vr['badges'] ?? [] as $b) {
                if (!is_array($b)) {
                    continue;
                }
                $style = (string) ($b['metadataBadgeRenderer']['style'] ?? '');
                if ($style === 'BADGE_STYLE_TYPE_LIVE_NOW') {
                    $isLive = true;
                    $duration = 'LIVE';
                }
            }

            $author = '';
            $authorId = '';
            foreach (['ownerText', 'shortBylineText', 'longBylineText'] as $f) {
                $run = $vr[$f]['runs'][0] ?? null;
                if (!is_array($run)) {
                    continue;
                }
                $t = trim((string) ($run['text'] ?? ''));
                if ($t === '' || preg_match('/uploaded a video|started streaming|streaming live/i', $t)) {
                    continue;
                }
                $author = $t;
                $authorId = (string) itube_get($run, ['navigationEndpoint', 'browseEndpoint', 'browseId'], '');
                if ($authorId === '') {
                    $authorId = (string) itube_get($run, ['navigationEndpoint', 'browseEndpoint', 'canonicalBaseUrl'], '');
                    if (str_starts_with($authorId, '/channel/')) {
                        $authorId = substr($authorId, 9);
                    } else {
                        $authorId = '';
                    }
                }
                break;
            }

            $ch = itube_get($vr, ['channelThumbnailSupportedRenderers', 'channelThumbnailWithLinkRenderer', 'thumbnail', 'thumbnails'], []);
            if (!is_array($ch) || $ch === []) {
                $ch = $vr['channelThumbnail']['thumbnails'] ?? [];
            }
            $avatar = itube_best_thumb(is_array($ch) ? $ch : []);
            if (function_exists('default_avatar')) {
                $avatar = default_avatar($avatar);
            }

            $thumb = itube_best_thumb($vr['thumbnail']['thumbnails'] ?? []);
            if ($thumb === '') {
                $thumb = itube_thumb_id($id);
            }

            $views = itube_runs_text($vr['viewCountText'] ?? []);
            if ($views === '') {
                $views = itube_runs_text($vr['shortViewCountText'] ?? []);
            }
            /* live often uses "watching now" */
            if ($views === '') {
                $views = itube_runs_text($vr['videoInfo'] ?? []);
            }

            $desc = '';
            if (!empty($vr['descriptionSnippet']['runs']) && is_array($vr['descriptionSnippet']['runs'])) {
                foreach ($vr['descriptionSnippet']['runs'] as $r) {
                    if (is_array($r)) {
                        $desc .= (string) ($r['text'] ?? '');
                    }
                }
            } elseif (!empty($vr['descriptionSnippet']['simpleText'])) {
                $desc = (string) $vr['descriptionSnippet']['simpleText'];
            } elseif (!empty($vr['detailedMetadataSnippets'][0]['snippetText']['runs']) && is_array($vr['detailedMetadataSnippets'][0]['snippetText']['runs'])) {
                foreach ($vr['detailedMetadataSnippets'][0]['snippetText']['runs'] as $r) {
                    if (is_array($r)) {
                        $desc .= (string) ($r['text'] ?? '');
                    }
                }
            }
            $desc = trim(preg_replace('/\s+/u', ' ', $desc));
            if (mb_strlen($desc) > 160) {
                $desc = mb_substr($desc, 0, 157) . '...';
            }

            $ago = itube_runs_text($vr['publishedTimeText'] ?? []);

            $type = 'video';
            if ($isLive) {
                $type = 'live';
            } elseif ($isUpcoming) {
                $type = 'upcoming';
            }

            return $empty($id, $title, [
                'author'       => $author,
                'authorId'     => $authorId,
                'authorAvatar' => $avatar,
                'thumbnail'    => $thumb,
                'duration'     => $duration,
                'views'        => itube_normalize_views($views),
                'description'  => $desc,
                'publishedAgo' => $ago,
                'type'         => $type,
                'isLive'       => $isLive,
                'isUpcoming'   => $isUpcoming,
            ]);
        }

        /* ---------- Shorts: reelItemRenderer ---------- */
        $reel = $item['reelItemRenderer'] ?? null;
        if (is_array($reel)) {
            $id = (string) ($reel['videoId'] ?? '');
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                return null;
            }
            $title = itube_runs_text($reel['headline'] ?? ($reel['accessibility']['accessibilityData']['label'] ?? []));
            if ($title === '') {
                $title = 'Short';
            }
            $thumb = itube_best_thumb($reel['thumbnail']['thumbnails'] ?? []);
            if ($thumb === '') {
                $thumb = 'https://i.ytimg.com/vi/' . $id . '/oqdefault.jpg';
            }

            $author = '';
            $authorId = '';
            foreach (['shortBylineText', 'longBylineText', 'ownerText'] as $f) {
                $run = $reel[$f]['runs'][0] ?? null;
                if (!is_array($run)) {
                    continue;
                }
                $author = trim((string) ($run['text'] ?? ''));
                $authorId = (string) itube_get($run, ['navigationEndpoint', 'browseEndpoint', 'browseId'], '');
                if ($authorId === '') {
                    $authorId = (string) itube_get($run, ['navigationEndpoint', 'browseEndpoint', 'canonicalBaseUrl'], '');
                    if (str_starts_with($authorId, '/channel/')) {
                        $authorId = substr($authorId, 9);
                    } else {
                        $authorId = '';
                    }
                }
                if ($author !== '') {
                    break;
                }
            }

            $avatar = '';
            $chThumbs = itube_get($reel, ['channelThumbnail', 'thumbnails'], []);
            if (!is_array($chThumbs) || $chThumbs === []) {
                $chThumbs = itube_get($reel, ['channelThumbnailSupportedRenderers', 'channelThumbnailWithLinkRenderer', 'thumbnail', 'thumbnails'], []);
            }
            if (is_array($chThumbs) && $chThumbs !== []) {
                $avatar = itube_best_thumb($chThumbs);
            }
            if (function_exists('default_avatar')) {
                $avatar = default_avatar($avatar);
            }

            $ago = itube_runs_text($reel['publishedTimeText'] ?? []);
            if ($ago === '') {
                $ago = itube_runs_text($reel['publishedTimeText']['accessibility']['accessibilityData']['label'] ?? []);
            }

            return $empty($id, $title, [
                'author'       => $author,
                'authorId'     => $authorId,
                'authorAvatar' => $avatar,
                'thumbnail'    => $thumb,
                'views'        => itube_normalize_views(itube_runs_text($reel['viewCountText'] ?? [])),
                'publishedAgo' => $ago,
                'type'         => 'short',
                'isShort'      => true,
            ]);
        }

        /* ---------- Shorts: shortsLockupViewModel / lockup short ---------- */
        $slv = $item['shortsLockupViewModel'] ?? null;
        if ($slv === null && isset($item['lockupViewModel']) && is_array($item['lockupViewModel'])) {
            $ct = (string) ($item['lockupViewModel']['contentType'] ?? '');
            if (stripos($ct, 'SHORT') !== false) {
                $slv = $item['lockupViewModel'];
            }
        }
        if (is_array($slv)) {
            $id = (string) ($slv['contentId'] ?? ($slv['entityId'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                $id = (string) itube_get($slv, ['onTap', 'innertubeCommand', 'reelWatchEndpoint', 'videoId'], '');
            }
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                $id = (string) itube_get($slv, ['rendererContext', 'commandContext', 'onTap', 'innertubeCommand', 'reelWatchEndpoint', 'videoId'], '');
            }
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                $id = (string) itube_get($slv, ['onTap', 'innertubeCommand', 'watchEndpoint', 'videoId'], '');
            }
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                return null;
            }

            $title = itube_runs_text($slv['accessibilityText'] ?? []);
            if ($title === '') {
                $title = itube_runs_text(itube_get($slv, ['overlayMetadata', 'primaryText'], []));
            }
            if ($title === '') {
                $md = $slv['metadata']['lockupMetadataViewModel'] ?? [];
                $title = itube_runs_text($md['title'] ?? []);
            }
            if ($title === '') {
                $title = 'Short';
            }

            $views = itube_runs_text(itube_get($slv, ['overlayMetadata', 'secondaryText'], []));
            $ago = '';
            $author = '';
            $authorId = '';
            $avatar = '';

            $md = is_array($slv['metadata']['lockupMetadataViewModel'] ?? null)
                ? $slv['metadata']['lockupMetadataViewModel']
                : [];
            if ($author === '') {
                $author = itube_runs_text($md['byline']['text'] ?? ($md['byline'] ?? []));
            }
            foreach (itube_get($md, ['metadata', 'contentMetadataViewModel', 'metadataRows'], []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                foreach ($row['metadataParts'] ?? [] as $part) {
                    if (!is_array($part)) {
                        continue;
                    }
                    $txt = itube_runs_text($part['text'] ?? []);
                    if ($txt === '') {
                        continue;
                    }
                    $low = mb_strtolower($txt);
                    if ((str_contains($low, 'view') || str_contains($low, 'watching')) && $views === '') {
                        $views = $txt;
                    } elseif (preg_match('/\bago\b|назад|month|week|day|year|hour|minute|streamed/i', $txt) && $ago === '') {
                        $ago = $txt;
                    } elseif (
                        $author === ''
                        && !preg_match('/uploaded|streaming|^\d|view|watching|ago|live|playlist/i', $txt)
                    ) {
                        $author = trim(preg_replace('/\s*[•·|].*$/u', '', $txt));
                    }
                    $aid = (string) itube_get($part, ['text', 'commandRuns', 0, 'onTap', 'innertubeCommand', 'browseEndpoint', 'browseId'], '');
                    if ($aid === '') {
                        $aid = (string) itube_get($part, ['text', 'runs', 0, 'navigationEndpoint', 'browseEndpoint', 'browseId'], '');
                    }
                    if ($authorId === '' && preg_match('/^UC[A-Za-z0-9_-]{22}$/', $aid)) {
                        $authorId = $aid;
                    }
                }
            }
            if ($authorId === '') {
                $aid = (string) itube_get($md, ['byline', 'commandRuns', 0, 'onTap', 'innertubeCommand', 'browseEndpoint', 'browseId'], '');
                if ($aid === '') {
                    $aid = (string) itube_get($md, ['byline', 'text', 'commandRuns', 0, 'onTap', 'innertubeCommand', 'browseEndpoint', 'browseId'], '');
                }
                if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $aid)) {
                    $authorId = $aid;
                }
            }

            $avSrc = itube_get($md, ['image', 'decoratedAvatarViewModel', 'avatar', 'avatarViewModel', 'image', 'sources'], []);
            if (!is_array($avSrc) || $avSrc === []) {
                $avSrc = itube_get($md, ['image', 'avatarViewModel', 'image', 'sources'], []);
            }
            if (is_array($avSrc) && $avSrc !== []) {
                $avatar = itube_best_thumb($avSrc);
            }
            if (function_exists('default_avatar')) {
                $avatar = default_avatar($avatar);
            }

            $thumbs = itube_get($slv, ['thumbnail', 'sources'], []);
            if (!is_array($thumbs) || $thumbs === []) {
                $thumbs = itube_get($slv, ['contentImage', 'thumbnailViewModel', 'image', 'sources'], []);
            }
            $thumb = itube_best_thumb(is_array($thumbs) ? $thumbs : []);
            if ($thumb === '') {
                $thumb = 'https://i.ytimg.com/vi/' . $id . '/oqdefault.jpg';
            }

            /* accessibility often: "Title by Channel · 1.2M views · 3 months ago" */
            $a11y = itube_runs_text($slv['accessibilityText'] ?? ($slv['accessibility']['accessibilityData']['label'] ?? []));
            if ($author === '' && $a11y !== '' && preg_match('/\bby\s+(.+?)(?:\s*[·•|]|\s+\d|\s+views?\b)/iu', $a11y, $m)) {
                $author = trim($m[1]);
            }
            if ($ago === '' && $a11y !== '' && preg_match('/(\d+\s+(?:second|minute|hour|day|week|month|year)s?\s+ago)/i', $a11y, $m)) {
                $ago = $m[1];
            }
            if ($views === '' && $a11y !== '' && preg_match('/([\d][\d.,\s]*[KMB]?)\s*views?/i', $a11y, $m)) {
                $views = $m[0];
            }

            return $empty($id, $title, [
                'author'       => $author,
                'authorId'     => $authorId,
                'authorAvatar' => $avatar,
                'thumbnail'    => $thumb,
                'views'        => itube_normalize_views($views),
                'publishedAgo' => $ago,
                'type'         => 'short',
                'isShort'      => true,
            ]);
        }

        /* ---------- modern lockupViewModel (home/trending feed) ---------- */
        if (!empty($item['lockupViewModel']) && is_array($item['lockupViewModel'])) {
            $lv = $item['lockupViewModel'];
            $ct = (string) ($lv['contentType'] ?? '');
            /* playlists / channels / mixed shelves — never as video cards */
            if ($ct !== '') {
                $ctUp = strtoupper($ct);
                if (str_contains($ctUp, 'PLAYLIST')
                    || str_contains($ctUp, 'CHANNEL')
                    || str_contains($ctUp, 'SOURCE')
                    || (str_contains($ctUp, 'VIDEO') === false && str_contains($ctUp, 'SHORT') === false)
                ) {
                    return null;
                }
            }
            /* reject playlist navigation endpoints even if contentType is missing */
            $tapCmd = itube_get($lv, ['rendererContext', 'commandContext', 'onTap', 'innertubeCommand'], []);
            if (!is_array($tapCmd) || $tapCmd === []) {
                $tapCmd = itube_get($lv, ['onTap', 'innertubeCommand'], []);
            }
            if (is_array($tapCmd)) {
                if (!empty($tapCmd['watchEndpoint']) === false
                    && (!empty($tapCmd['browseEndpoint']) || !empty($tapCmd['showPlaylistEndpoint']))
                ) {
                    return null;
                }
                if (!empty($tapCmd['browseEndpoint']['browseId'])
                    && is_string($tapCmd['browseEndpoint']['browseId'])
                    && str_starts_with($tapCmd['browseEndpoint']['browseId'], 'VL')
                ) {
                    return null;
                }
            }

            $id = (string) ($lv['contentId'] ?? '');
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                $id = (string) itube_get($lv, ['rendererContext', 'commandContext', 'onTap', 'innertubeCommand', 'watchEndpoint', 'videoId'], '');
            }
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                $id = (string) itube_get($lv, ['onTap', 'innertubeCommand', 'watchEndpoint', 'videoId'], '');
            }
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                return null;
            }

            $md = is_array($lv['metadata']['lockupMetadataViewModel'] ?? null)
                ? $lv['metadata']['lockupMetadataViewModel']
                : [];

            $title = itube_runs_text($md['title'] ?? []);
            if ($title === '') {
                $title = itube_runs_text($lv['accessibilityText'] ?? []);
            }
            /* accessibility often: "Title by Channel · 1.2M views · 3 days ago" */
            $a11y = itube_runs_text($lv['accessibilityText'] ?? ($lv['accessibility']['accessibilityData']['label'] ?? []));
            if ($title === '' && $a11y !== '') {
                $title = preg_split('/\s+by\s+/i', $a11y, 2)[0] ?? $a11y;
            }
            if ($title === '') {
                return null;
            }
            /* drop playlist shelf cards that leaked as video lockups */
            if (preg_match('/\bview full playlist\b|\bplaylist\b/i', $title)
                || preg_match('/\bview full playlist\b/i', $a11y)
            ) {
                return null;
            }

            $author = '';
            $authorId = '';
            $views = '';
            $ago = '';

            /* byline paths used by different clients */
            $author = itube_runs_text($md['byline']['text'] ?? ($md['byline'] ?? []));
            if ($author === '' && isset($md['metadata']['contentMetadataViewModel']['byline'])) {
                $author = itube_runs_text($md['metadata']['contentMetadataViewModel']['byline']);
            }
            /* avatar accessibility label is often the channel name */
            if ($author === '') {
                $author = itube_runs_text(itube_get($md, ['image', 'decoratedAvatarViewModel', 'rendererContext', 'accessibilityContext', 'label'], []));
            }
            if ($author === '') {
                $author = itube_runs_text(itube_get($md, ['image', 'decoratedAvatarViewModel', 'a11y'], []));
            }
            /* parse "by Channel" from accessibility */
            if ($author === '' && $a11y !== '' && preg_match('/\bby\s+(.+?)(?:\s*[·•|]|\s+\d|\s+views?\b|\s+watching\b)/iu', $a11y, $m)) {
                $author = trim($m[1]);
            }

            foreach (itube_get($md, ['metadata', 'contentMetadataViewModel', 'metadataRows'], []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                foreach ($row['metadataParts'] ?? [] as $part) {
                    if (!is_array($part)) {
                        continue;
                    }
                    $txt = itube_runs_text($part['text'] ?? []);
                    if ($txt === '') {
                        continue;
                    }
                    $low = mb_strtolower($txt);

                    if ((str_contains($low, 'view') || str_contains($low, 'watching') || str_contains($low, 'зрител')) && $views === '') {
                        $views = $txt;
                    } elseif (preg_match('/\bago\b|назад|streamed/i', $txt) && $ago === '') {
                        $ago = $txt;
                    } elseif (
                        $author === ''
                        && !preg_match('/uploaded|streaming|^\d|view|watching|ago|live|streamed|scheduled/i', $txt)
                        && !preg_match('/^\d{1,2}:\d{2}/', $txt)
                    ) {
                        $author = trim(preg_replace('/\s*[•·|].*$/u', '', $txt));
                    }

                    $aid = (string) itube_get($part, ['text', 'commandRuns', 0, 'onTap', 'innertubeCommand', 'browseEndpoint', 'browseId'], '');
                    if ($aid === '') {
                        $aid = (string) itube_get($part, ['text', 'runs', 0, 'navigationEndpoint', 'browseEndpoint', 'browseId'], '');
                    }
                    if ($aid === '') {
                        $aid = (string) itube_get($part, ['onTap', 'innertubeCommand', 'browseEndpoint', 'browseId'], '');
                    }
                    if ($authorId === '' && preg_match('/^UC[A-Za-z0-9_-]{22}$/', $aid)) {
                        $authorId = $aid;
                    }
                }
            }

            /* authorId from byline commandRuns */
            if ($authorId === '') {
                $aid = (string) itube_get($md, ['byline', 'commandRuns', 0, 'onTap', 'innertubeCommand', 'browseEndpoint', 'browseId'], '');
                if ($aid === '') {
                    $aid = (string) itube_get($md, ['byline', 'text', 'commandRuns', 0, 'onTap', 'innertubeCommand', 'browseEndpoint', 'browseId'], '');
                }
                if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $aid)) {
                    $authorId = $aid;
                }
            }

            /* views/ago from a11y if still empty */
            if ($views === '' && $a11y !== '' && preg_match('/([\d][\d.,\s]*[KMB]?)\s*(views?|watching)/i', $a11y, $m)) {
                $views = trim($m[0]);
            }
            if ($ago === '' && $a11y !== '' && preg_match('/(\d+\s+(?:second|minute|hour|day|week|month|year)s?\s+ago)/i', $a11y, $m)) {
                $ago = $m[1];
            }

            $avatar = '';
            $avSrc = itube_get($md, ['image', 'decoratedAvatarViewModel', 'avatar', 'avatarViewModel', 'image', 'sources'], []);
            if (!is_array($avSrc) || $avSrc === []) {
                $avSrc = itube_get($md, ['image', 'avatarViewModel', 'image', 'sources'], []);
            }
            if (!is_array($avSrc) || $avSrc === []) {
                $avSrc = itube_get($md, ['image', 'decoratedAvatarViewModel', 'avatar', 'image', 'sources'], []);
            }
            if (is_array($avSrc) && $avSrc !== []) {
                $avatar = itube_best_thumb($avSrc);
            }
            if (function_exists('default_avatar')) {
                $avatar = default_avatar($avatar);
            }

            $thumbs = itube_get($lv, ['contentImage', 'thumbnailViewModel', 'image', 'sources'], []);
            if (!is_array($thumbs) || $thumbs === []) {
                $thumbs = itube_get($lv, ['contentImage', 'thumbnailViewModel', 'thumbnail', 'sources'], []);
            }
            if (!is_array($thumbs) || $thumbs === []) {
                $thumbs = itube_get($lv, ['contentImage', 'sources'], []);
            }
            $thumb = itube_best_thumb(is_array($thumbs) ? $thumbs : []);
            if ($thumb === '' || (is_string($thumb) && !str_contains($thumb, 'ytimg') && !str_contains($thumb, 'googleusercontent'))) {
                $thumb = itube_thumb_id($id);
            }

            $dur = '';
            $isLive = false;
            $isUpcoming = false;
            foreach (itube_get($lv, ['contentImage', 'thumbnailViewModel', 'overlays'], []) as $ov) {
                if (!is_array($ov)) {
                    continue;
                }
                $t = (string) itube_get($ov, ['thumbnailOverlayBadgeViewModel', 'thumbnailBadges', 0, 'thumbnailBadgeViewModel', 'text'], '');
                if ($t === '') {
                    $t = itube_runs_text(itube_get($ov, ['thumbnailOverlayTimeStatusRenderer', 'text'], []));
                }
                $style = (string) itube_get($ov, ['thumbnailOverlayTimeStatusRenderer', 'style'], '');
                if ($style === 'LIVE' || stripos($t, 'live') !== false) {
                    $dur = 'LIVE';
                    $isLive = true;
                    break;
                }
                if ($style === 'UPCOMING' || stripos($t, 'upcoming') !== false || stripos($t, 'scheduled') !== false) {
                    $isUpcoming = true;
                    $dur = $t !== '' ? $t : 'UPCOMING';
                    break;
                }
                if (preg_match('/^\d{1,2}(?::\d{2}){1,2}$/', $t)) {
                    $dur = $t;
                    break;
                }
            }
            if (!$isLive && (stripos($views, 'watching') !== false || stripos($views, 'зрител') !== false)) {
                $isLive = true;
                if ($dur === '') {
                    $dur = 'LIVE';
                }
            }

            $type = 'video';
            if ($isLive) {
                $type = 'live';
            } elseif ($isUpcoming) {
                $type = 'upcoming';
            }

            /* scrub garbage metadata (playlist CTAs often land in views) */
            if (preg_match('/playlist/i', $views) || preg_match('/view full/i', $views)) {
                $views = '';
            }
            if (preg_match('/playlist/i', $author) || preg_match('/view full/i', $author)) {
                $author = '';
            }
            if (preg_match('/\bview full playlist\b/i', $title)) {
                return null;
            }

            return $empty($id, $title, [
                'author'       => $author,
                'authorId'     => $authorId,
                'authorAvatar' => $avatar,
                'thumbnail'    => $thumb,
                'duration'     => $dur,
                'views'        => itube_normalize_views($views),
                'publishedAgo' => $ago,
                'type'         => $type,
                'isLive'       => $isLive,
                'isUpcoming'   => $isUpcoming,
            ]);
        }

        return null;
    }
}

if (!function_exists('itube_collect_feed_items')) {
    /**
     * Recursively walk an InnerTube JSON tree and collect normalized feed items.
     * Depth-limited; dedupe is left to the caller.
     */
    function itube_collect_feed_items(array $node, array &$out, int $depth = 0, int $limit = 80): void
    {
        if ($depth > 35 || count($out) >= $limit) {
            return;
        }
        $keys = [
            'videoRenderer', 'gridVideoRenderer', 'compactVideoRenderer',
            'reelItemRenderer', 'shortsLockupViewModel', 'lockupViewModel', 'richItemRenderer',
        ];
        foreach ($node as $k => $v) {
            if (!is_array($v)) {
                continue;
            }
            if (in_array($k, $keys, true)) {
                if ($k === 'richItemRenderer') {
                    $inner = $v['content'] ?? $v;
                    if (is_array($inner)) {
                        itube_collect_feed_items($inner, $out, $depth + 1, $limit);
                    }
                    continue;
                }
                $p = itube_parse_content_item([$k => $v]);
                if ($p !== null && !empty($p['id'])) {
                    if (empty($p['thumbnail']) || !is_string($p['thumbnail'])) {
                        $p['thumbnail'] = itube_thumb_id((string) $p['id']);
                    }
                    if (empty($p['authorAvatar']) && function_exists('default_avatar')) {
                        $p['authorAvatar'] = default_avatar('');
                    }
                    $out[] = $p;
                    if (count($out) >= $limit) {
                        return;
                    }
                }
                /* still walk children for nested lockups, but avoid double-counting known leaf keys */
                if ($k !== 'lockupViewModel' && $k !== 'videoRenderer' && $k !== 'reelItemRenderer') {
                    itube_collect_feed_items($v, $out, $depth + 1, $limit);
                }
            } else {
                itube_collect_feed_items($v, $out, $depth + 1, $limit);
            }
            if (count($out) >= $limit) {
                return;
            }
        }
    }
}

if (!function_exists('itube_enrich_feed_items')) {
    /**
     * Fill missing author / views / description / duration via player.
     * Views are always exact formatted numbers (no "K"/"M", no "views" suffix).
     */
    function itube_enrich_feed_items(array &$videos, int $limit = 20): void
    {
        $targets = [];
        foreach ($videos as $i => $v) {
            if (!is_array($v)) {
                continue;
            }
            $id = (string) ($v['id'] ?? '');
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                continue;
            }
            $needAuthor = empty($v['author']);
            $needViews  = empty($v['views']) || !preg_match('/^\d{1,3}(,\d{3})*$/', trim((string) $v['views']));
            $needDesc   = empty($v['description']) && empty($v['isShort']);
            $needDur    = empty($v['duration']) && empty($v['isLive']) && empty($v['isShort']);
            $needThumb  = empty($v['thumbnail']) || !is_string($v['thumbnail'])
                || !str_contains((string) $v['thumbnail'], 'ytimg');
            if (!$needAuthor && !$needViews && !$needDesc && !$needDur && !$needThumb) {
                continue;
            }
            $targets[$i] = $id;
            if (count($targets) >= $limit) {
                break;
            }
        }

        /* batch exact views first when available */
        if (function_exists('yt_batch_exact_views') && $targets !== []) {
            $exact = yt_batch_exact_views(array_values($targets), count($targets));
            if (is_array($exact)) {
                foreach ($targets as $idx => $vid) {
                    if (!empty($exact[$vid]) && (int) $exact[$vid] > 0) {
                        $videos[$idx]['views'] = number_format((int) $exact[$vid], 0, '.', ',');
                    }
                }
            }
        }

        foreach ($targets as $idx => $vid) {
            /* guarantee thumbnail */
            if (empty($videos[$idx]['thumbnail'])
                || !is_string($videos[$idx]['thumbnail'])
                || !str_contains((string) $videos[$idx]['thumbnail'], 'ytimg')
            ) {
                $videos[$idx]['thumbnail'] = 'https://i.ytimg.com/vi/' . $vid . '/mqdefault.jpg';
            }

            $needAuthor = empty($videos[$idx]['author']);
            $needViews  = empty($videos[$idx]['views'])
                || !preg_match('/^\d{1,3}(,\d{3})*$/', trim((string) $videos[$idx]['views']));
            $needDesc   = empty($videos[$idx]['description']) && empty($videos[$idx]['isShort']);
            $needDur    = empty($videos[$idx]['duration']) && empty($videos[$idx]['isLive']) && empty($videos[$idx]['isShort']);
            if (!$needAuthor && !$needViews && !$needDesc && !$needDur) {
                continue;
            }

            $raw = null;
            if (function_exists('innertube_post')) {
                $raw = innertube_post('player', [
                    'videoId'        => $vid,
                    'racyCheckOk'    => true,
                    'contentCheckOk' => true,
                ]);
            }
            if (!is_array($raw) && function_exists('innertube_request')) {
                $rr = innertube_request('player', [
                    'videoId'        => $vid,
                    'racyCheckOk'    => true,
                    'contentCheckOk' => true,
                ], ['WEB', 'ANDROID']);
                $raw = (!empty($rr['success']) && is_array($rr['data'] ?? null)) ? $rr['data'] : null;
            }
            if (!is_array($raw)) {
                continue;
            }

            $vd = is_array($raw['videoDetails'] ?? null) ? $raw['videoDetails'] : [];
            if ($vd === []) {
                continue;
            }

            if ($needAuthor) {
                $a = trim((string) ($vd['author'] ?? ''));
                if ($a !== '') {
                    $videos[$idx]['author'] = $a;
                }
            }
            if (empty($videos[$idx]['authorId'])) {
                $aid = (string) ($vd['channelId'] ?? '');
                if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $aid)) {
                    $videos[$idx]['authorId'] = $aid;
                }
            }
            if ($needViews) {
                $vc = (int) ($vd['viewCount'] ?? 0);
                if ($vc <= 0) {
                    $vc = (int) itube_get($raw, ['microformat', 'playerMicroformatRenderer', 'viewCount'], 0);
                }
                if ($vc > 0) {
                    $videos[$idx]['views'] = number_format($vc, 0, '.', ',');
                }
            }
            if ($needDesc) {
                $desc = trim(preg_replace('/\s+/u', ' ', (string) ($vd['shortDescription'] ?? '')));
                if ($desc !== '') {
                    if (mb_strlen($desc) > 140) {
                        $desc = mb_substr($desc, 0, 137) . '...';
                    }
                    $videos[$idx]['description'] = $desc;
                }
            }
            if ($needDur) {
                $sec = (int) ($vd['lengthSeconds'] ?? 0);
                if ($sec > 0) {
                    $h = intdiv($sec, 3600);
                    $m = intdiv($sec % 3600, 60);
                    $s = $sec % 60;
                    $videos[$idx]['duration'] = $h > 0
                        ? sprintf('%d:%02d:%02d', $h, $m, $s)
                        : sprintf('%d:%02d', $m, $s);
                }
            }
            if (!empty($vd['isLiveContent']) && empty($videos[$idx]['isLive'])) {
                $videos[$idx]['isLive'] = true;
                $videos[$idx]['type'] = 'live';
                if (empty($videos[$idx]['duration'])) {
                    $videos[$idx]['duration'] = 'LIVE';
                }
            }
        }

        /* final pass: strip "views" word and normalize all view strings */
        foreach ($videos as &$row) {
            if (!is_array($row)) {
                continue;
            }
            if (!empty($row['views'])) {
                $row['views'] = itube_normalize_views($row['views']);
            }
            if (empty($row['thumbnail']) && !empty($row['id'])) {
                $row['thumbnail'] = 'https://i.ytimg.com/vi/' . $row['id'] . '/mqdefault.jpg';
            }
        }
        unset($row);
    }
}

if (!function_exists('itube_fetch_player')) {
    function itube_fetch_player(string $videoId, bool $tryReel = true): array
    {
        $order = ['ANDROID', 'TVHTML5', 'IOS', 'WEB'];
        $last = 'fail';
        $meta = null;
        $metaClient = null;
        foreach ($order as $cn) {
            $r = innertube_request('player', [
                'videoId' => $videoId,
                'racyCheckOk' => true,
                'contentCheckOk' => true,
            ], [$cn]);
            if (!$r['success'] || !is_array($r['data'])) {
                $last = $r['error'] ?: $last;
                continue;
            }
            if (!empty($r['data']['streamingData'])) {
                return ['success' => true, 'data' => $r['data'], 'client' => $cn, 'error' => ''];
            }
            if ($meta === null && !empty($r['data']['videoDetails'])) {
                $meta = $r['data'];
                $metaClient = $cn;
            }
            $last = 'no streamingData via ' . $cn;
        }
        if ($tryReel) {
            $r2 = innertube_request('reel/reel_item_watch', [
                'videoId' => $videoId,
                'playerParams' => 'CAY=',
                'params' => '',
            ], ['WEB_REMIX', 'ANDROID']);
            if ($r2['success'] && is_array($r2['data'])) {
                $pr = $r2['data']['playerResponse'] ?? $r2['data'];
                if (is_array($pr) && !empty($pr['streamingData'])) {
                    return ['success' => true, 'data' => $pr, 'client' => $r2['client'] ?? 'WEB_REMIX', 'error' => ''];
                }
            }
        }
        if ($meta !== null) {
            return ['success' => true, 'data' => $meta, 'client' => $metaClient, 'error' => ''];
        }
        return ['success' => false, 'data' => null, 'client' => null, 'error' => $last];
    }
}
