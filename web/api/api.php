<?php
declare(strict_types=1);

require_once($_SERVER['DOCUMENT_ROOT'] . '/api/servermain.php');
require_once($_SERVER['DOCUMENT_ROOT'] . '/includes/flags.php');
$__helpers = $_SERVER['DOCUMENT_ROOT'] . '/api/innertube_helpers.php';
if (is_file($__helpers)) {
    require_once $__helpers;
}

if (!function_exists('getQualityFromItag')) {
    function getQualityFromItag($itag)
    {
        $map = [
            18  => '360p',
            22  => '720p',
            34  => '360p',
            35  => '480p',
            37  => '1080p',
            43  => '360p',
            44  => '480p',
            45  => '720p',
            46  => '1080p',
            133 => '240p',
            134 => '360p',
            135 => '480p',
            136 => '720p',
            137 => '1080p',
            242 => '240p',
            243 => '360p',
            244 => '480p',
            247 => '720p',
            248 => '1080p',
        ];
        return $map[$itag] ?? null;
    }
}

if (!function_exists('extractAllVideoFormats')) {
    function extractAllVideoFormats($playerRaw)
    {
        $formats = [];

        if (!empty($playerRaw['streamingData']['adaptiveFormats'])) {
            foreach ($playerRaw['streamingData']['adaptiveFormats'] as $fmt) {
                if (empty($fmt['url']) || empty($fmt['mimeType'])) {
                    continue;
                }
                if (strpos($fmt['mimeType'], 'video') === false) {
                    continue;
                }

                $height = $fmt['height'] ?? 0;
                if ($height === 0) {
                    if (preg_match('/height=(\d+)/', $fmt['mimeType'], $m)) {
                        $height = (int)$m[1];
                    } else {
                        continue;
                    }
                }

                if ($height > 0) {
                    $formats[] = [
                        'quality'  => $height . 'p',
                        'height'   => $height,
                        'width'    => (int)($fmt['width'] ?? (int)round($height * 16 / 9)),
                        'mimeType' => $fmt['mimeType'],
                        'url'      => $fmt['url'],
                        'type'     => 'adaptive',
                        'itag'     => (int)($fmt['itag'] ?? 0),
                    ];
                }
            }
        }

        if (!empty($playerRaw['streamingData']['formats'])) {
            foreach ($playerRaw['streamingData']['formats'] as $fmt) {
                if (empty($fmt['url'])) {
                    continue;
                }

                $itag    = (int)($fmt['itag'] ?? 0);
                $quality = getQualityFromItag($itag);
                if ($quality === null && !empty($fmt['height'])) {
                    $quality = (int)$fmt['height'] . 'p';
                }

                if ($quality !== null) {
                    $h = (int)str_replace('p', '', $quality);
                    $formats[] = [
                        'quality'  => $quality,
                        'height'   => $h,
                        'width'    => (int)($fmt['width'] ?? (int)round($h * 16 / 9)),
                        'mimeType' => $fmt['mimeType'] ?? 'video/mp4',
                        'url'      => $fmt['url'],
                        'type'     => 'simple',
                        'itag'     => $itag,
                    ];
                }
            }
        }

        usort($formats, static function ($a, $b) {
            $heightA = (int)str_replace('p', '', $a['quality']);
            $heightB = (int)str_replace('p', '', $b['quality']);
            return $heightB <=> $heightA;
        });

        $unique        = [];
        $seenQualities = [];
        foreach ($formats as $fmt) {
            if (!in_array($fmt['quality'], $seenQualities, true)) {
                $unique[]        = $fmt;
                $seenQualities[] = $fmt['quality'];
            }
        }

        return $unique;
    }
}

if (!function_exists('_find_renderer')) {
    function _find_renderer(array $data, string $key, int $depth = 0): ?array
    {
        if ($depth > 25) {
            return null;
        }
        foreach ($data as $k => $v) {
            if ($k === $key && is_array($v)) {
                return $v;
            }
            if (is_array($v)) {
                $r = _find_renderer($v, $key, $depth + 1);
                if ($r !== null) {
                    return $r;
                }
            }
        }
        return null;
    }
}

if (!function_exists('_collect_toggle_buttons')) {
    function _collect_toggle_buttons(array $data, array &$out, int $depth = 0): void
    {
        if ($depth > 15) {
            return;
        }
        foreach ($data as $k => $v) {
            if ($k === 'toggleButtonRenderer' && is_array($v)) {
                $out[] = $v;
            } elseif (is_array($v)) {
                _collect_toggle_buttons($v, $out, $depth + 1);
            }
        }
    }
}

if (!function_exists('_collect_comment_renderers')) {
    function _collect_comment_renderers(array $data, array &$out, int $depth = 0): void
    {
        if ($depth > 30 || count($out) >= 60) {
            return;
        }
        foreach ($data as $k => $v) {
            if ($k === 'commentRenderer' && is_array($v)) {
                $out[] = $v;
            } elseif (is_array($v)) {
                _collect_comment_renderers($v, $out, $depth + 1);
            }
        }
    }
}

if (!function_exists('_pick_text')) {
    function _pick_text($node): string
    {
        if (!is_array($node)) {
            return is_string($node) ? trim($node) : '';
        }
        if (!empty($node['simpleText'])) {
            return trim((string)$node['simpleText']);
        }
        if (!empty($node['content'])) {
            return trim((string)$node['content']);
        }
        if (!empty($node['runs']) && is_array($node['runs'])) {
            $out = '';
            foreach ($node['runs'] as $run) {
                $out .= $run['text'] ?? '';
            }
            return trim($out);
        }
        if (!empty($node['accessibility']['accessibilityData']['label'])) {
            return trim((string)$node['accessibility']['accessibilityData']['label']);
        }
        if (!empty($node['accessibilityData']['label'])) {
            return trim((string)$node['accessibilityData']['label']);
        }
        return '';
    }
}

if (!function_exists('_normalize_views_exact')) {
    function _normalize_views_exact(string $raw): string
    {
        $raw = trim(str_replace(["\xc2\xa0", "\u{00a0}"], ' ', $raw));
        if ($raw === '' || stripos($raw, 'no view') !== false) {
            return '';
        }

        if (preg_match('/(\d{1,3}(?:,\d{3})+|\d{4,})\s*(?:views?|просмотр)?/iu', $raw, $m)) {
            $digits = str_replace(',', '', $m[1]);
            if (ctype_digit($digits)) {
                return number_format((int)$digits, 0, '.', ',');
            }
        }

        $compact = str_replace(' ', '', $raw);
        if (preg_match('/([\d]+(?:[.,]\d+)?)\s*([KMBКМ])/iu', $compact, $m)) {
            $num    = (float)str_replace(',', '.', $m[1]);
            $suffix = mb_strtoupper($m[2], 'UTF-8');
            $mult   = 1;
            if ($suffix === 'K' || $suffix === 'К') {
                $mult = 1000;
            } elseif ($suffix === 'M' || $suffix === 'М') {
                $mult = 1000000;
            } elseif ($suffix === 'B') {
                $mult = 1000000000;
            }
            return number_format((int)round($num * $mult), 0, '.', ',');
        }

        if (preg_match('/(\d+)/', $raw, $m)) {
            return number_format((int)$m[1], 0, '.', ',');
        }

        return '';
    }
}

if (!function_exists('_parse_exact_vote_count')) {
    function _parse_exact_vote_count(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (!is_string($value)) {
            return null;
        }

        $value = trim(str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $value));
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d+(?:[.,]\d+)?)\s*([KMBКМ])(?:\s*(?:likes?|dislikes?))?$/iu', $value, $compactMatch)) {
            $suffix = strtoupper(strtr($compactMatch[2], ['к' => 'К', 'м' => 'М']));
            $power = match ($suffix) {
                'K', 'К' => 3,
                'M', 'М' => 6,
                'B' => 9,
                default => 0,
            };

            if ($power === 0) {
                return null;
            }

            $numberParts = explode('.', str_replace(',', '.', $compactMatch[1]), 2);
            $whole = ltrim($numberParts[0], '0');
            $whole = $whole === '' ? '0' : $whole;
            $fraction = $numberParts[1] ?? '';
            $fractionHead = str_pad(substr($fraction, 0, $power), $power, '0');
            $digits = ltrim($whole . $fractionHead, '0');
            $digits = $digits === '' ? '0' : $digits;

            if (isset($fraction[$power]) && (int)$fraction[$power] >= 5) {
                $carry = true;
                for ($index = strlen($digits) - 1; $index >= 0; $index--) {
                    if ($digits[$index] !== '9') {
                        $digits[$index] = (string)((int)$digits[$index] + 1);
                        $carry = false;
                        break;
                    }
                    $digits[$index] = '0';
                }
                if ($carry) {
                    $digits = '1' . $digits;
                }
            }

            $maxInt = (string)PHP_INT_MAX;
            if (strlen($digits) > strlen($maxInt)
                || (strlen($digits) === strlen($maxInt) && strcmp($digits, $maxInt) > 0)) {
                return null;
            }

            return (int)$digits;
        }

        if (!preg_match('/^(\d{1,3}(?:[,\.\s]\d{3})+|\d+)(?:\s*(?:likes?|dislikes?))?$/iu', $value, $match)) {
            return null;
        }

        $digits = preg_replace('/[,\.\s]/u', '', $match[1]);
        if (!is_string($digits) || $digits === '' || !ctype_digit($digits)) {
            return null;
        }

        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return 0;
        }

        $maxInt = (string)PHP_INT_MAX;
        if (strlen($digits) > strlen($maxInt)
            || (strlen($digits) === strlen($maxInt) && strcmp($digits, $maxInt) > 0)) {
            return null;
        }

        return (int)$digits;
    }
}

if (!function_exists('_format_duration')) {
    function _format_duration(int $sec): string
    {
        if ($sec <= 0) {
            return '';
        }
        $h = intdiv($sec, 3600);
        $m = intdiv($sec % 3600, 60);
        $s = $sec % 60;
        return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
    }
}

if (!function_exists('_find_duration_text')) {
    function _find_duration_text(array $node, int $depth = 0): string
    {
        if ($depth > 14) {
            return '';
        }
        $skip = ['title' => 1, 'metadata' => 1, 'accessibilityText' => 1];
        foreach ($node as $k => $v) {
            if (is_string($k) && isset($skip[$k])) {
                continue;
            }
            if (is_string($v)) {
                $t = trim($v);
                if (preg_match('/^\d{1,2}(?::\d{2}){1,2}$/', $t)) {
                    return $t;
                }
                continue;
            }
            if (is_array($v)) {
                $r = _find_duration_text($v, $depth + 1);
                if ($r !== '') {
                    return $r;
                }
            }
        }
        return '';
    }
}

if (!function_exists('_parse_related_item')) {
    function _parse_related_item(array $item): ?array
    {
        $rid       = '';
        $rtitle    = '';
        $rauthor   = '';
        $rviews    = '';
        $rduration = '';
        $rthumb    = '';

        if (!empty($item['compactVideoRenderer']) && is_array($item['compactVideoRenderer'])) {
            $vr     = $item['compactVideoRenderer'];
            $rid    = (string)($vr['videoId'] ?? '');
            $rtitle = _pick_text($vr['title'] ?? []);

            foreach (['shortBylineText', 'longBylineText', 'ownerText'] as $f) {
                $a = _pick_text($vr[$f] ?? []);
                if ($a !== '') {
                    $rauthor = $a;
                    break;
                }
            }

            if (!empty($vr['viewCountText']['accessibility']['accessibilityData']['label'])) {
                $rviews = trim((string)$vr['viewCountText']['accessibility']['accessibilityData']['label']);
            }
            if ($rviews === '' && !empty($vr['shortViewCountText']['accessibility']['accessibilityData']['label'])) {
                $rviews = trim((string)$vr['shortViewCountText']['accessibility']['accessibilityData']['label']);
            }
            if ($rviews === '') {
                $rviews = _pick_text($vr['viewCountText'] ?? []);
            }
            if ($rviews === '') {
                $rviews = _pick_text($vr['shortViewCountText'] ?? []);
            }

            $rduration = _pick_text($vr['lengthText'] ?? []);
            if ($rduration === '') {
                foreach ($vr['thumbnailOverlays'] ?? [] as $ov) {
                    $t = _pick_text($ov['thumbnailOverlayTimeStatusRenderer']['text'] ?? []);
                    if ($t !== '' && !preg_match('/live|premiere|upcoming/i', $t)) {
                        $rduration = $t;
                        break;
                    }
                }
            }

            $thumbs = $vr['thumbnail']['thumbnails'] ?? [];
            if (!empty($thumbs) && is_array($thumbs)) {
                usort($thumbs, static fn($a, $b) => (int)($b['width'] ?? 0) - (int)($a['width'] ?? 0));
                $rthumb = (string)($thumbs[0]['url'] ?? '');
            }
        }

        if ($rid === '' && !empty($item['lockupViewModel']) && is_array($item['lockupViewModel'])) {
            $lv     = $item['lockupViewModel'];
            $rid    = (string)($lv['contentId'] ?? '');
            $md     = $lv['metadata']['lockupMetadataViewModel'] ?? [];
            $rtitle = _pick_text($md['title'] ?? []);

            $rauthor = _pick_text($md['byline']['text'] ?? ($md['byline'] ?? []));
            if ($rauthor === '' && !empty($md['byline']['contentMetadataViewModel']['metadataRows'])) {
                foreach ($md['byline']['contentMetadataViewModel']['metadataRows'] as $row) {
                    foreach ($row['metadataParts'] ?? [] as $part) {
                        $a = _pick_text($part['text'] ?? []);
                        if ($a !== '' && stripos($a, 'view') === false) {
                            $rauthor = $a;
                            break 2;
                        }
                    }
                }
            }
            $rows = $md['metadata']['contentMetadataViewModel']['metadataRows'] ?? [];
            foreach ($rows as $row) {
                foreach ($row['metadataParts'] ?? [] as $part) {
                    $acc = '';
                    if (!empty($part['text']['accessibility']['accessibilityData']['label'])) {
                        $acc = trim((string)$part['text']['accessibility']['accessibilityData']['label']);
                    }
                    $txt = $acc !== '' ? $acc : _pick_text($part['text'] ?? []);
                    if ($txt === '') {
                        continue;
                    }
                    if ($rauthor === '' && stripos($txt, 'view') === false && !preg_match('/^\d/', $txt)
                        && stripos($txt, 'ago') === false && stripos($txt, 'stream') === false) {
                        $rauthor = _pick_text($part['text'] ?? []);
                        if ($rauthor === '') {
                            $rauthor = preg_replace('/\s*•.*$/', '', $txt);
                        }
                    } elseif ($rviews === '' && (stripos($txt, 'view') !== false || preg_match('/\d/', $txt))) {
                        $rviews = $txt;
                    }
                }
            }
            if ($rauthor === '' && !empty($md['image']['decoratedAvatarViewModel']['rendererContext']['accessibilityContext']['label'])) {
                $rauthor = trim((string)$md['image']['decoratedAvatarViewModel']['rendererContext']['accessibilityContext']['label']);
            }

            $thumbs = $lv['contentImage']['thumbnailViewModel']['image']['sources']
                ?? ($lv['contentImage']['thumbnailViewModel']['thumbnail']['sources'] ?? []);
            if (!empty($thumbs) && is_array($thumbs)) {
                usort($thumbs, static fn($a, $b) => (int)($b['width'] ?? 0) - (int)($a['width'] ?? 0));
                $rthumb = (string)($thumbs[0]['url'] ?? '');
            }

            foreach ($lv['contentImage']['thumbnailViewModel']['overlays'] ?? [] as $ov) {
                $t = $ov['thumbnailOverlayBadgeViewModel']['thumbnailBadges'][0]['thumbnailBadgeViewModel']['text']
                    ?? _pick_text($ov['thumbnailOverlayTimeStatusRenderer']['text'] ?? []);
                if ($t !== '') {
                    $rduration = (string)$t;
                    break;
                }
            }
        }

        if ($rid === '' && !empty($item['videoRenderer']) && is_array($item['videoRenderer'])) {
            $vr     = $item['videoRenderer'];
            $rid    = (string)($vr['videoId'] ?? '');
            $rtitle = _pick_text($vr['title'] ?? []);
            foreach (['ownerText', 'shortBylineText', 'longBylineText'] as $f) {
                $a = _pick_text($vr[$f] ?? []);
                if ($a !== '') {
                    $rauthor = $a;
                    break;
                }
            }
            $rviews = _pick_text($vr['viewCountText'] ?? []);
            if ($rviews === '') {
                $rviews = _pick_text($vr['shortViewCountText'] ?? []);
            }
            $rduration = _pick_text($vr['lengthText'] ?? []);
            $thumbs = $vr['thumbnail']['thumbnails'] ?? [];
            if (!empty($thumbs) && is_array($thumbs)) {
                usort($thumbs, static fn($a, $b) => (int)($b['width'] ?? 0) - (int)($a['width'] ?? 0));
                $rthumb = (string)($thumbs[0]['url'] ?? '');
            }
        }

        if ($rduration === '') {
            $rduration = _find_duration_text($item);
        }

        if ($rid === '' || !preg_match('/^[A-Za-z0-9_-]{11}$/', $rid)) {
            return null;
        }
        if (trim($rtitle) === '') {
            return null;
        }
        if ($rthumb === '') {
            $rthumb = 'https://i.ytimg.com/vi/' . $rid . '/hqdefault.jpg';
        }

        return [
            'id'        => $rid,
            'title'     => $rtitle,
            'author'    => $rauthor,
            'views'     => _normalize_views_exact($rviews),
            'duration'  => $rduration,
            'thumbnail' => $rthumb,
        ];
    }
}

if (!function_exists('innertube_post_client')) {
    function innertube_post_client(string $endpoint, array $payload, array $client): ?array
    {
        $clientName = (string)($client['clientName'] ?? 'WEB');
        $clientVer  = (string)($client['clientVersion'] ?? (defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00'));

        $nameMap = [
            'WEB'     => '1',
            'TVHTML5' => '7',
            'ANDROID' => '3',
            'IOS'     => '5',
        ];
        $clientId = $nameMap[$clientName] ?? '1';

        $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';
        if ($clientName === 'TVHTML5') {
            $ua = 'Mozilla/5.0 (ChromiumStylePlatform) Cobalt/Version';
        } elseif ($clientName === 'ANDROID') {
            $ua = 'com.google.android.youtube/' . $clientVer . ' (Linux; U; Android 11) gzip';
        } elseif ($clientName === 'IOS') {
            $ua = 'com.google.ios.youtube/' . $clientVer . ' (iPhone16,2; U; CPU iOS 18_3_2 like Mac OS X;)';
        }

        $headers = [
            'Origin: https://www.youtube.com',
            'Referer: https://www.youtube.com/',
            'X-YouTube-Client-Name: ' . $clientId,
            'X-YouTube-Client-Version: ' . $clientVer,
            'X-Origin: https://www.youtube.com',
            'User-Agent: ' . $ua,
            'Accept-Language: en-US,en;q=0.9',
        ];

        if (function_exists('innertube_post_as')) {
            $r = innertube_post_as($endpoint, $payload, $client, $headers);
            if (is_array($r)) {
                return $r;
            }
        }

        if (function_exists('innertube_post')) {
            return innertube_post($endpoint, $payload);
        }

        if (function_exists('innertube_post_as')) {
            $fallbackClient = [
                'clientName'    => defined('INNERTUBE_CLIENT_NAME') ? INNERTUBE_CLIENT_NAME : 'WEB',
                'clientVersion' => defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : $clientVer,
                'platform'      => 'DESKTOP',
            ];
            $fallbackHeaders = [
                'Origin: https://www.youtube.com',
                'Referer: https://www.youtube.com/',
                'X-YouTube-Client-Name: 1',
                'X-YouTube-Client-Version: ' . $fallbackClient['clientVersion'],
                'X-Origin: https://www.youtube.com',
                'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
                'Accept-Language: en-US,en;q=0.9',
            ];

            return innertube_post_as($endpoint, $payload, $fallbackClient, $fallbackHeaders);
        }

        error_log('[api.php] Innertube POST unavailable: innertube_post() and innertube_post_as() are missing');
        return null;
    }
}

$CLIENT_TVHTML5 = [
    'clientName'    => 'TVHTML5',
    'clientVersion' => '7.20250312.15.00',
    'platform'      => 'TV',
];

$CLIENT_WEB = [
    'clientName'    => 'WEB',
    'clientVersion' => '2.20260709.01.00',
];

$videoTitle             = null;
$videoAuthor            = null;
$videoAuthorId          = null;
$videoAuthorUrl         = null;
$videoDate              = null;
$videoDescription       = null;
$videoDescriptionHTML   = null;
$videoThumbnail         = null;
$viewCount              = null;
$likeCount              = null;
$dislikeCount           = 0;
$userVideoRating        = null;
$commentsCount          = 0;
$videoLength            = 0;
$videoLengthFormat      = '0:00';
$videoRating            = null;
$likePercent            = 0;
$dislikePercent         = 0;
$videoTags              = '';
$videoCategory          = '';
$channelVideoCount      = null;
$channelSubscriberCount = null;
$channelAvatar          = defined('DEFAULT_CHANNEL_AVATAR') ? DEFAULT_CHANNEL_AVATAR : '/dynamic/pfp/default.png';
$videoMetadataUrl       = '';
$comments_enabled       = false;
$videoComments          = [];
$relatedVideos          = [];
$streamFormats          = [];
$highestQualityFormat   = null;
$html5                  = null;
$Calender               = ['Days' => 0, 'Hours' => 0, 'Minutes' => 0, 'Seconds' => 0];
$togglePText            = '';
$toggled                = false;
$videoisLive            = false;
$videoIsShort           = false;
$videoIsUnlisted        = false;
$watchPlaylist          = null;
$isPremiered            = false;
$premieredDate          = null;
$videoPublishType       = 'Uploaded';

if (isset($_COOKIE['playertoggled'])) {
    if ($_COOKIE['playertoggled'] == '0') {
        $togglePText = 'Toggle player to 2014';
        $toggled     = false;
    } else {
        $togglePText = 'Toggle player back to 2012';
        $toggled     = true;
    }
} else {
    $togglePText = 'Toggle player to 2014';
    $toggled     = false;
}

$showPlayerToggle   = !flag('hide_player_toggle');
$showAnnotationsBtn = !flag('hide_annotations_button');
$showDislikes       = flag('show_dislikes');
$watchWide          = flag('wide_player');

if (empty($video_id)) {
    $video_id = isset($_GET['v']) ? trim((string)$_GET['v']) : '';
}
$video_id = trim((string)$video_id);
if (isset($_GET['html5'])) {
    $html5 = $_GET['html5'];
}

$videoUnavailable = false;
if ($video_id === '' || !preg_match('/^[A-Za-z0-9_-]{11}$/', $video_id)) {
    $videoUnavailable = true;
    return;
}
$videoMetadataUrl = '/get_video_metadata?video_id=' . rawurlencode($video_id);

if (isset($_GET['apidebug'])) {
    $dbgTv  = innertube_post_client('player', [
        'videoId' => $video_id, 'racyCheckOk' => true, 'contentCheckOk' => true,
    ], $CLIENT_TVHTML5);
    $dbgWeb = innertube_post_client('player', [
        'videoId' => $video_id, 'racyCheckOk' => true, 'contentCheckOk' => true,
    ], $CLIENT_WEB);
    $dbgNext = innertube_post_client('next', ['videoId' => $video_id], $CLIENT_WEB);
    echo '<pre style="background:#111;color:#0f0;padding:10px;font-size:10px;position:fixed;top:0;left:0;right:0;max-height:80vh;overflow:auto;z-index:9999">';
    echo "=== /player TVHTML5 ===\n" . json_encode($dbgTv, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
    echo "=== /player WEB ===\n" . json_encode($dbgWeb, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
    echo "=== /next WEB ===\n" . json_encode($dbgNext, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    echo '</pre>';
    exit;
}

$playerRaw = null;
$playerMeta = null;
$playerClientUsed = null;
$playabilityStatusDebug = 'UNKNOWN';
$playabilityReasonDebug = '';

if (function_exists('itube_fetch_player')) {
    $__pr = itube_fetch_player($video_id, true);
    if (!empty($__pr['success']) && is_array($__pr['data'])) {
        $playerRaw = $__pr['data'];
        $playerClientUsed = $__pr['client'] ?? null;
    }
}

if ($playerRaw === null) {
    $playerRaw = innertube_post_client('player', [
        'videoId'        => $video_id,
        'racyCheckOk'    => true,
        'contentCheckOk' => true,
    ], $CLIENT_TVHTML5);
    if ($playerRaw !== null) {
        $playerClientUsed = 'TVHTML5';
    }
}

$playerMeta = innertube_post_client('player', [
    'videoId'        => $video_id,
    'racyCheckOk'    => true,
    'contentCheckOk' => true,
], $CLIENT_WEB);

if ($playerRaw === null && $playerMeta !== null) {
    $playerRaw = $playerMeta;
    $playerClientUsed = 'WEB';
}

$videoDetails  = [];
$microformat   = [];
$streamingData = [];
$playStatus    = '';

if ($playerRaw !== null || $playerMeta !== null) {
    $srcPlayer = $playerRaw ?? $playerMeta;
    $srcMeta   = $playerMeta ?? $playerRaw;

    $statusRaw  = (string)($playerRaw['playabilityStatus']['status'] ?? '');
    $statusMeta = (string)($playerMeta['playabilityStatus']['status'] ?? '');
    if ($statusRaw === 'OK' || $statusMeta === 'OK') {
        $playStatus = 'OK';
    } else {
        $playStatus = (string)($srcPlayer['playabilityStatus']['status'] ?? ($statusMeta ?: $statusRaw));
    }

    $videoDetails = $srcMeta['videoDetails'] ?? ($srcPlayer['videoDetails'] ?? []);
    if (empty($videoDetails['videoId'])) {
        $videoDetails = $playerRaw['videoDetails'] ?? ($playerMeta['videoDetails'] ?? []);
    }
    $microformat = $srcMeta['microformat']['playerMicroformatRenderer']
        ?? ($srcPlayer['microformat']['playerMicroformatRenderer'] ?? []);
    if (empty($microformat)) {
        $microformat = $playerRaw['microformat']['playerMicroformatRenderer']
            ?? ($playerMeta['microformat']['playerMicroformatRenderer'] ?? []);
    }
    $streamingData = $srcPlayer['streamingData'] ?? [];
    if (empty($streamingData)) {
        $streamingData = $playerRaw['streamingData'] ?? ($playerMeta['streamingData'] ?? []);
    }

    $playabilityStatusDebug = $playStatus !== '' ? $playStatus : 'UNKNOWN';
    foreach ([
        $playerRaw['playabilityStatus'] ?? [],
        $playerMeta['playabilityStatus'] ?? [],
    ] as $playabilityInfo) {
        if (!is_array($playabilityInfo) || $playabilityInfo === []) {
            continue;
        }

        $reasonNode = $playabilityInfo['reason']
            ?? ($playabilityInfo['errorScreen']['playerErrorMessageRenderer']['reason'] ?? null);
        $reasonText = _pick_text($reasonNode);
        if ($reasonText === '') {
            $reasonText = _pick_text(
                $playabilityInfo['errorScreen']['playerErrorMessageRenderer']['subreason'] ?? null
            );
        }
        if ($reasonText !== '') {
            $playabilityReasonDebug = $reasonText;
            break;
        }
    }
}

$hasDetails = !empty($videoDetails['videoId']) || !empty($videoDetails['title']);
$hasStreams = !empty($streamingData['formats'])
    || !empty($streamingData['adaptiveFormats'])
    || !empty($streamingData['hlsManifestUrl']);

$nextRaw     = null;
$nextFetched = false;
$fetchNext   = static function () use (&$nextRaw, &$nextFetched, $video_id, $CLIENT_WEB) {
    if ($nextFetched) {
        return $nextRaw;
    }
    $nextFetched = true;
    if (function_exists('yt_should_auth') && yt_should_auth() && function_exists('yt_innertube_authed')) {
        $nextRaw = yt_innertube_authed('next', ['videoId' => $video_id]);
    }
    if ($nextRaw === null) {
        $nextRaw = innertube_post_client('next', ['videoId' => $video_id], $CLIENT_WEB);
    }
    return $nextRaw;
};

if (!$hasDetails && !$hasStreams && $playStatus !== 'OK') {
    $nx = $fetchNext();

    $existsByNext = false;
    if (is_array($nx)) {
        $existsByNext = _find_renderer($nx, 'videoPrimaryInfoRenderer') !== null
            || _find_renderer($nx, 'videoSecondaryInfoRenderer') !== null;
    }

    if (!$existsByNext) {
        $videoUnavailable = true;
        return;
    }
}

$videoTitle     = $videoDetails['title'] ?? null;
$videoisLive    = !empty($videoDetails['isLive']);
$videoAuthorId  = $videoDetails['channelId'] ?? null;
$videoAuthor    = $videoDetails['author'] ?? null;
$videoAuthorUrl = $videoAuthorId ? '/channel/' . $videoAuthorId : null;

$videoDescription = $videoDetails['shortDescription'] ?? null;
if (($videoDescription === null || $videoDescription === '') && !empty($microformat['description']['simpleText'])) {
    $videoDescription = $microformat['description']['simpleText'];
}
if ($videoDescription !== null && $videoDescription !== '') {
    $videoDescriptionHTML = nl2br(htmlspecialchars($videoDescription, ENT_QUOTES, 'UTF-8'));
} else {
    $videoDescription     = null;
    $videoDescriptionHTML = null;
}

$videoLength = (int)($videoDetails['lengthSeconds'] ?? 0);

$videoIsShort = false;
if (!empty($microformat['isShortsEligible'])) {
    $videoIsShort = true;
} elseif ($videoLength > 0 && $videoLength <= 60 && ($playerClientUsed ?? '') === 'WEB_REMIX') {
    $videoIsShort = true;
} elseif ($videoLength > 0 && $videoLength <= 60) {
    $th = $microformat['thumbnail']['thumbnails'] ?? ($videoDetails['thumbnail']['thumbnails'] ?? []);
    if (is_array($th) && $th) {
        $w = (int)($th[0]['width'] ?? 0);
        $h = (int)($th[0]['height'] ?? 0);
        if ($h > 0 && $w > 0 && $h > $w) {
            $videoIsShort = true;
        }
    }
}
$videoLengthFormat = function_exists('SecondsFormater') ? SecondsFormater($videoLength) : gmdate('i:s', $videoLength);

$rem                 = $videoLength;
$Calender['Days']    = (int)floor($rem / 86400);
$rem %= 86400;
$Calender['Hours']   = (int)floor($rem / 3600);
$rem %= 3600;
$Calender['Minutes'] = (int)floor($rem / 60);
$Calender['Seconds'] = $rem % 60;

$rawViews = (int)($videoDetails['viewCount'] ?? 0);
if ($rawViews === 0 && !empty($microformat['viewCount'])) {
    $rawViews = (int)$microformat['viewCount'];
}
$viewCount = $rawViews > 0 ? number_format($rawViews, 0, '.', ',') : null;

if (!empty($videoDetails['isScheduledLiveVideo'])) {
    $isPremiered      = true;
    $videoPublishType = 'Premiered';
    if (!empty($videoDetails['publishDate'])) {
        $premieredDate = $videoDetails['publishDate'];
    }
}

$videoTags = !empty($videoDetails['keywords'])
    ? implode(',', $videoDetails['keywords'])
    : '';

$tArr = $videoDetails['thumbnail']['thumbnails'] ?? [];
if (!empty($tArr)) {
    usort($tArr, static fn($a, $b) => (int)($b['width'] ?? 0) - (int)($a['width'] ?? 0));
    $videoThumbnail = $tArr[0]['url'] ?? null;
}
if (empty($videoThumbnail)) {
    $videoThumbnail = "https://i.ytimg.com/vi/{$video_id}/maxresdefault.jpg";
}

$publishedDate = $microformat['publishDate'] ?? $microformat['uploadDate'] ?? null;
if ($publishedDate) {
    $videoDate = date('M j, Y', strtotime($publishedDate));
}

$videoCategory = trim((string)($microformat['category'] ?? ''));
if ($videoCategory === '' && !empty($videoDetails['category'])) {
    $videoCategory = trim((string)$videoDetails['category']);
}

$videoCategoryId = $videoCategoryId ?? '';
if (!empty($video_id) && defined('CACHE_DIR')) {
    $ovFile = CACHE_DIR . '/video_overrides/' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)$video_id) . '.json';
    $ov     = is_file($ovFile) ? json_decode((string)@file_get_contents($ovFile), true) : null;
    if (is_array($ov)) {
        if (!empty($ov['title']) && is_string($ov['title'])) {
            $videoTitle = $ov['title'];
        }
        if (isset($ov['description']) && is_string($ov['description'])) {
            $videoDescription     = $ov['description'] !== '' ? $ov['description'] : null;
            $videoDescriptionHTML = $ov['description'] !== ''
                ? nl2br(htmlspecialchars($ov['description'], ENT_QUOTES, 'UTF-8'))
                : null;
        }
        if (isset($ov['tags']) && is_array($ov['tags'])) {
            $videoTags = implode(',', array_map('strval', $ov['tags']));
        }
        if (!empty($ov['categoryId']) && preg_match('/^\d{1,3}$/', (string)$ov['categoryId'])) {
            $videoCategoryId = (string)$ov['categoryId'];
            $ovCatNames = [
                '1' => 'Film & Animation', '2' => 'Autos & Vehicles', '10' => 'Music', '15' => 'Pets & Animals',
                '17' => 'Sports', '19' => 'Travel & Events', '20' => 'Gaming', '22' => 'People & Blogs',
                '23' => 'Comedy', '24' => 'Entertainment', '25' => 'News & Politics', '26' => 'Howto & Style',
                '27' => 'Education', '28' => 'Science & Technology', '29' => 'Nonprofits & Activism',
            ];
            if (isset($ovCatNames[$videoCategoryId])) {
                $videoCategory = $ovCatNames[$videoCategoryId];
            }
        }
    }
}

$videoIsUnlisted = (bool)($microformat['isUnlisted'] ?? false);

if (!function_exists('yt_innertube_authed') && !empty($_SERVER['DOCUMENT_ROOT'])
    && is_file($_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php')) {
    try {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php';
    } catch (Throwable $e) {
        error_log('[playlist] ytactions load failed: ' . $e->getMessage());
    }
}

if (!function_exists('yt_pl_text')) {
    function yt_pl_text($v): string
    {
        if (is_string($v)) {
            return trim($v);
        }
        if (!is_array($v)) {
            return '';
        }
        if (isset($v['simpleText'])) {
            return trim((string)$v['simpleText']);
        }
        if (isset($v['content']) && is_string($v['content'])) {
            return trim($v['content']);
        }
        if (!empty($v['runs']) && is_array($v['runs'])) {
            $s = '';
            foreach ($v['runs'] as $r) {
                $s .= (string)($r['text'] ?? '');
            }
            return trim($s);
        }
        return '';
    }

    function yt_pl_count_from_text(string $s): int
    {
        if (preg_match('/(\d[\d,.\x{00A0}\x{202F} ]*)\s*(?:videos?|видео|відео)\b/iu', $s, $m)) {
            if (preg_match('/\d\s*[KMkм]\s*(?:videos?|видео|відео)/iu', $s)) {
                return 0;
            }
            return (int)preg_replace('/\D/', '', $m[1]);
        }
        return 0;
    }

    function yt_pl_find_panel($node, int $depth = 0): ?array
    {
        if (!is_array($node) || $depth > 12) {
            return null;
        }
        if (isset($node['playlist']['playlist']) && is_array($node['playlist']['playlist'])
            && (isset($node['playlist']['playlist']['contents']) || isset($node['playlist']['playlist']['title']))) {
            return $node['playlist']['playlist'];
        }
        if (isset($node['playlistPanelRenderer']) && is_array($node['playlistPanelRenderer'])) {
            return $node['playlistPanelRenderer'];
        }
        foreach ($node as $k => $v) {
            if ($k === 'counterpart') {
                continue;
            }
            if (is_array($v)) {
                $f = yt_pl_find_panel($v, $depth + 1);
                if ($f !== null) {
                    return $f;
                }
            }
        }
        return null;
    }

    function yt_pl_parse(array $root, string $ctx): array
    {
        $r = [
            'items' => [], 'title' => '', 'total' => 0,
            'current' => 0, 'continuation' => null, 'owner' => '',
        ];
        $pos = 0;

        $panel = $ctx === 'next' ? yt_pl_find_panel($root) : null;
        if ($ctx === 'next' && is_array($panel)) {
            $r['title'] = yt_pl_text($panel['title'] ?? '');
            $r['total'] = (int)($panel['totalVideos'] ?? 0);
            if ($r['total'] <= 0 && !empty($panel['totalVideosText'])) {
                $r['total'] = yt_pl_count_from_text(yt_pl_text($panel['totalVideosText']));
            }
            if (isset($panel['currentIndex'])) {
                $r['current'] = (int)$panel['currentIndex'] + 1;
            }
            $r['owner'] = yt_pl_text($panel['ownerName'] ?? ($panel['shortBylineText'] ?? ''));
        }

        if ($ctx === 'browse') {
            $meta = $root['metadata']['playlistMetadataRenderer'] ?? null;
            if (is_array($meta)) {
                $r['title'] = yt_pl_text($meta['title'] ?? '');
            }
            $hdr = $root['header']['playlistHeaderRenderer'] ?? null;
            if (is_array($hdr)) {
                if ($r['title'] === '') {
                    $r['title'] = yt_pl_text($hdr['title'] ?? '');
                }
                foreach (['numVideosText', 'videoCountText'] as $k) {
                    if ($r['total'] <= 0 && !empty($hdr[$k])) {
                        $r['total'] = yt_pl_count_from_text(yt_pl_text($hdr[$k]));
                    }
                }
                $r['owner'] = yt_pl_text($hdr['ownerText'] ?? '');
            }
            $ph = $root['header']['pageHeaderRenderer'] ?? null;
            if (is_array($ph)) {
                if ($r['title'] === '') {
                    $r['title'] = yt_pl_text($ph['pageTitle'] ?? '');
                }
                if ($r['title'] === '') {
                    $r['title'] = yt_pl_text($ph['content']['pageHeaderViewModel']['title'] ?? '');
                }
            }
        }

        $walk = static function ($node, bool $inPanel) use (&$walk, &$r, &$pos, $ctx): void {
            if (!is_array($node)) {
                return;
            }

            if (isset($node['playlistPanelVideoRenderer']) && is_array($node['playlistPanelVideoRenderer'])) {
                $x   = $node['playlistPanelVideoRenderer'];
                $vid = (string)($x['videoId'] ?? '');
                if ($vid !== '') {
                    $pos++;
                    $idx = isset($x['navigationEndpoint']['watchEndpoint']['index'])
                        ? (int)$x['navigationEndpoint']['watchEndpoint']['index'] + 1 : 0;
                    $r['items'][] = [
                        'id'       => $vid,
                        'title'    => yt_pl_text($x['title'] ?? ''),
                        'author'   => yt_pl_text($x['shortBylineText'] ?? ($x['longBylineText'] ?? '')),
                        'position' => $idx > 0 ? $idx : $pos,
                        'selected' => !empty($x['selected']),
                    ];
                }
                return;
            }

            if (isset($node['playlistVideoRenderer']) && is_array($node['playlistVideoRenderer'])) {
                $x   = $node['playlistVideoRenderer'];
                $vid = (string)($x['videoId'] ?? '');
                if ($vid !== '') {
                    $pos++;
                    $idx = (int)preg_replace('/\D/', '', yt_pl_text($x['index'] ?? ''));
                    $r['items'][] = [
                        'id'       => $vid,
                        'title'    => yt_pl_text($x['title'] ?? ''),
                        'author'   => yt_pl_text($x['shortBylineText'] ?? ''),
                        'position' => $idx > 0 ? $idx : $pos,
                        'selected' => false,
                    ];
                }
                return;
            }

            if ($ctx === 'browse' && isset($node['lockupViewModel']) && is_array($node['lockupViewModel'])) {
                $x = $node['lockupViewModel'];
                if (($x['contentType'] ?? '') === 'LOCKUP_CONTENT_TYPE_VIDEO' && !empty($x['contentId'])) {
                    $pos++;
                    $mv     = $x['metadata']['lockupMetadataViewModel'] ?? [];
                    $author = '';
                    foreach (($mv['metadata']['contentMetadataViewModel']['metadataRows'] ?? []) as $row) {
                        foreach (($row['metadataParts'] ?? []) as $part) {
                            $t = yt_pl_text($part['text'] ?? '');
                            if ($t !== '' && !preg_match('/\b(views?|ago|watching|просмотр)/iu', $t)) {
                                $author = $t;
                                break 2;
                            }
                        }
                    }
                    $r['items'][] = [
                        'id'       => (string)$x['contentId'],
                        'title'    => yt_pl_text($mv['title'] ?? ''),
                        'author'   => $author,
                        'position' => $pos,
                        'selected' => false,
                    ];
                }
                return;
            }

            if (isset($node['continuationItemRenderer']['continuationEndpoint']['continuationCommand']['token'])) {
                $r['continuation'] = (string)$node['continuationItemRenderer']['continuationEndpoint']['continuationCommand']['token'];
                return;
            }

            if ($r['total'] <= 0 && $ctx === 'browse') {
                foreach (['numVideosText', 'videoCountText'] as $k) {
                    if (!empty($node[$k])) {
                        $n = yt_pl_count_from_text(yt_pl_text($node[$k]));
                        if ($n > 0) {
                            $r['total'] = $n;
                        }
                    }
                }
                if (isset($node['stats']) && is_array($node['stats'])) {
                    foreach ($node['stats'] as $st) {
                        $n = yt_pl_count_from_text(yt_pl_text($st));
                        if ($n > 0) {
                            $r['total'] = $n;
                            break;
                        }
                    }
                }
                if (isset($node['metadataParts']) && is_array($node['metadataParts'])) {
                    foreach ($node['metadataParts'] as $part) {
                        $n = yt_pl_count_from_text(yt_pl_text($part['text'] ?? ''));
                        if ($n > 0) {
                            $r['total'] = $n;
                            break;
                        }
                    }
                }
            }

            foreach ($node as $k => $v) {
                if ($k === 'counterpart') {
                    continue;
                }
                if (is_array($v)) {
                    $walk($v, $inPanel);
                }
            }
        };

        if ($ctx === 'next') {
            if (is_array($panel) && isset($panel['contents']) && is_array($panel['contents'])) {
                $walk($panel['contents'], true);
            }
        } else {
            $walk($root, false);
        }

        if ($ctx === 'browse' && $r['items'] === []) {
            $seen = [];
            $gen = static function ($n) use (&$gen, &$seen, &$r): void {
                if (!is_array($n)) {
                    return;
                }
                $vid = '';
                $t = '';
                if (isset($n['videoId']) && is_string($n['videoId'])) {
                    $vid = $n['videoId'];
                } elseif (isset($n['contentId'], $n['contentType']) && is_string($n['contentId'])
                    && stripos((string)$n['contentType'], 'VIDEO') !== false) {
                    $vid = $n['contentId'];
                }
                if ($vid !== '' && preg_match('/^[A-Za-z0-9_-]{11}$/', $vid)) {
                    $t = yt_pl_text($n['title'] ?? ($n['headline'] ?? ''));
                    if ($t === '' && isset($n['metadata']['tileMetadataRenderer']['title'])) {
                        $t = yt_pl_text($n['metadata']['tileMetadataRenderer']['title']);
                    }
                }
                if ($vid !== '' && isset($seen[$vid])) {
                    if ($t !== '' && $r['items'][$seen[$vid]]['title'] === '') {
                        $r['items'][$seen[$vid]]['title'] = $t;
                    }
                } elseif ($vid !== '' && preg_match('/^[A-Za-z0-9_-]{11}$/', $vid)) {
                    $seen[$vid] = count($r['items']);
                    $r['items'][] = [
                        'id'       => $vid,
                        'title'    => $t,
                        'author'   => yt_pl_text($n['shortBylineText'] ?? ''),
                        'position' => count($r['items']) + 1,
                        'selected' => false,
                    ];
                }
                foreach ($n as $k => $v) {
                    if ($k === 'counterpart') {
                        continue;
                    }
                    if (is_array($v)) {
                        $gen($v);
                    }
                }
            };
            $gen($root);
        }

        return $r;
    }

    function yt_pl_trace(string $msg): void
    {
        $GLOBALS['__yt_pl_trace'][] = $msg;
    }

    function yt_pl_curl(string $endpoint, array $payload, string $clientName = 'WEB', string $clientVer = '2.20260709.01.00'): ?array
    {
        $base = defined('INNERTUBE_BASE_URL') ? (string)INNERTUBE_BASE_URL : 'https://www.youtube.com/youtubei/v1/';
        $key  = defined('INNERTUBE_API_KEY') ? (string)INNERTUBE_API_KEY : 'AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8';
        $ids  = ['WEB' => '1', 'TVHTML5' => '7', 'ANDROID' => '3', 'IOS' => '5'];

        $payload['context']['client'] = ['clientName' => $clientName, 'clientVersion' => $clientVer, 'hl' => 'en', 'gl' => 'US'];
        $ua = $clientName === 'TVHTML5'
            ? 'Mozilla/5.0 (ChromiumStylePlatform) Cobalt/Version'
            : 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';

        $ch = curl_init($base . $endpoint . '?key=' . rawurlencode($key) . '&prettyPrint=false');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Origin: https://www.youtube.com',
                'Referer: https://www.youtube.com/',
                'X-Origin: https://www.youtube.com',
                'X-YouTube-Client-Name: ' . ($ids[$clientName] ?? '1'),
                'X-YouTube-Client-Version: ' . $clientVer,
                'Accept-Language: en-US,en;q=0.9',
                'Cookie: SOCS=CAI',
                'User-Agent: ' . $ua,
            ],
        ]);
        if (function_exists('yt_curl_ssl_opts')) {
            yt_curl_ssl_opts($ch);
        }
        if (function_exists('yt_curl_proxy_opts')) {
            yt_curl_proxy_opts($ch);
        }
        $res  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err  = $res === false ? curl_error($ch) : '';

        if ($res === false || $code < 200 || $code >= 300) {
            yt_pl_trace("  curl/{$clientName} {$endpoint}: HTTP {$code} " . ($err !== '' ? "err={$err}" : 'body=' . mb_substr((string)$res, 0, 200)));
            return null;
        }
        $j = json_decode((string)$res, true);
        if (!is_array($j)) {
            yt_pl_trace("  curl/{$clientName} {$endpoint}: HTTP {$code}, not JSON");
            return null;
        }
        yt_pl_trace("  curl/{$clientName} {$endpoint}: HTTP {$code} OK (" . strlen((string)$res) . " bytes)");
        return $j;
    }

    function yt_pl_request(string $endpoint, array $payload, array $webClient, ?array $tvClient, ?string &$usedClient = null, ?callable $accept = null): ?array
    {
        $usedClient = null;
        $first = null;
        $ok = static function (?array $r) use ($accept): bool {
            if (!is_array($r)) {
                return false;
            }
            return $accept === null ? true : (bool)$accept($r);
        };
        $try = static function (string $label, callable $fn) use (&$usedClient, &$first, $ok): ?array {
            try {
                $r = $fn();
            } catch (Throwable $e) {
                yt_pl_trace("  {$label}: exception " . $e->getMessage());
                return null;
            }
            if (!is_array($r)) {
                yt_pl_trace("  {$label}: null");
                return null;
            }
            if ($first === null) {
                $first = [$label, $r];
            }
            if ($ok($r)) {
                $usedClient = $label;
                yt_pl_trace("  {$label}: usable");
                return $r;
            }
            yt_pl_trace("  {$label}: JSON без нужных данных");
            return null;
        };

        if (function_exists('yt_should_auth') && yt_should_auth() && function_exists('yt_innertube_authed')) {
            $r = $try('authed', static function () use ($endpoint, $payload) {
                $x = yt_innertube_authed($endpoint, $payload);
                if ($x === null && function_exists('yt_innertube_last_error')) {
                    $e = yt_innertube_last_error();
                    if ($e) {
                        yt_pl_trace("  authed {$endpoint} error: HTTP " . ($e['http'] ?? '?') . ' ' . mb_substr((string)($e['body'] ?? ''), 0, 160));
                    }
                }
                return $x;
            });
            if ($r !== null) {
                return $r;
            }
        }

        $r = $try('curl-WEB', static fn() => yt_pl_curl($endpoint, $payload, 'WEB', (string)($webClient['clientVersion'] ?? '2.20260709.01.00')));
        if ($r !== null) {
            return $r;
        }

        $r = $try('helper-WEB', static fn() => innertube_post_client($endpoint, $payload, $webClient));
        if ($r !== null) {
            return $r;
        }

        if (!empty($tvClient)) {
            $r = $try('curl-TV', static fn() => yt_pl_curl($endpoint, $payload, 'TVHTML5', (string)($tvClient['clientVersion'] ?? '7.20250312.15.00')));
            if ($r !== null) {
                return $r;
            }
            $r = $try('helper-TV', static fn() => innertube_post_client($endpoint, $payload, $tvClient));
            if ($r !== null) {
                return $r;
            }
        }

        if (function_exists('innertube_post')) {
            $r = $try('innertube_post', static fn() => innertube_post($endpoint, $payload));
            if ($r !== null) {
                return $r;
            }
        }

        if ($first !== null) {
            $usedClient = $first[0] . '(no-data)';
            return $first[1];
        }
        return null;
    }
}

$plId         = trim((string)($_GET['list'] ?? ''));
$plIndexParam = max(0, (int)($_GET['index'] ?? 1) - 1);
if ($plId !== '' && preg_match('/^[A-Za-z0-9_-]{2,128}$/', $plId)) {
    $GLOBALS['__yt_pl_trace'] = [];
    $plDbg      = [];
    $plItems    = [];
    $plTitle    = '';
    $plTotal    = 0;
    $plCurrent  = 0;
    $plMaxItems = 500;

    $client = null;
    yt_pl_trace('next:');
    $nextPl = yt_pl_request('next', [
        'videoId'       => $video_id,
        'playlistId'    => $plId,
        'playlistIndex' => $plIndexParam,
    ], $CLIENT_WEB, $CLIENT_TVHTML5 ?? null, $client, static function (array $r): bool {
        $pn = yt_pl_find_panel($r);
        return is_array($pn) && !empty($pn['contents']);
    });
    $plDbg[] = 'next client=' . ($client ?? 'NULL');
    if (is_array($nextPl)) {
        $p = yt_pl_parse($nextPl, 'next');
        $plItems   = $p['items'];
        $plTitle   = $p['title'];
        $plTotal   = $p['total'];
        $plCurrent = $p['current'];
        $plDbg[]   = 'next: items=' . count($plItems) . " total={$plTotal} current={$plCurrent} title=" . ($plTitle !== '' ? 'yes' : 'no');
    }

    $needBrowse = ($plTotal <= 0) || ($plItems === []) || (count($plItems) < min($plTotal, $plMaxItems));
    if ($needBrowse) {
        $bid = (strpos($plId, 'VL') === 0) ? $plId : 'VL' . $plId;
        $browseItems = [];
        $bTitle = '';
        $bTotal = 0;
        $token  = null;
        for ($page = 0; $page < 8; $page++) {
            $payload = $token === null ? ['browseId' => $bid] : ['continuation' => $token];
            yt_pl_trace("browse#{$page}:");
            $bRaw = yt_pl_request('browse', $payload, $CLIENT_WEB, $CLIENT_TVHTML5 ?? null, $client, static function (array $r): bool {
                return yt_pl_parse($r, 'browse')['items'] !== []
                    || isset($r['onResponseReceivedActions']) || isset($r['continuationContents']);
            });
            $plDbg[] = "browse#{$page} client=" . ($client ?? 'NULL');
            if (!is_array($bRaw)) {
                break;
            }
            $b = yt_pl_parse($bRaw, 'browse');
            if ($bTitle === '' && $b['title'] !== '') {
                $bTitle = $b['title'];
            }
            if ($bTotal <= 0 && $b['total'] > 0) {
                $bTotal = $b['total'];
            }
            foreach ($b['items'] as $it) {
                if ($page > 0) {
                    $it['position'] = count($browseItems) + 1;
                }
                $browseItems[] = $it;
            }
            $plDbg[] = "browse#{$page}: +" . count($b['items']) . " total={$bTotal} cont=" . ($b['continuation'] ? 'yes' : 'no');
            $token = $b['continuation'];
            if ($token === null || count($browseItems) >= $plMaxItems || ($bTotal > 0 && count($browseItems) >= $bTotal)) {
                break;
            }
        }
        if ($plTitle === '' && $bTitle !== '') {
            $plTitle = $bTitle;
        }
        if ($bTotal > 0) {
            $plTotal = $bTotal;
        }
        if (count($browseItems) > count($plItems)) {
            $plItems = $browseItems;
        }
    }

    $hasSel = false;
    foreach ($plItems as $it) {
        if (!empty($it['selected'])) {
            $hasSel = true;
            break;
        }
    }
    if (!$hasSel) {
        $target = null;
        foreach ($plItems as $k => $it) {
            if ($it['position'] === $plIndexParam + 1 && $it['id'] === $video_id) {
                $target = $k;
                break;
            }
        }
        if ($target === null) {
            foreach ($plItems as $k => $it) {
                if ($it['id'] === $video_id) {
                    $target = $k;
                    break;
                }
            }
        }
        if ($target !== null) {
            $plItems[$target]['selected'] = true;
        }
    }
    foreach ($plItems as $it) {
        if (!empty($it['selected'])) {
            $plCurrent = (int)$it['position'];
            break;
        }
    }
    if ($plCurrent <= 0) {
        $plCurrent = $plIndexParam + 1;
    }

    $plCount = max($plTotal, count($plItems), $plCurrent);

    if ($plItems === []) {
        error_log('[playlist] no items for list=' . $plId . ' v=' . $video_id . ' | ' . implode(' | ', array_map('trim', $GLOBALS['__yt_pl_trace'] ?? [])));
    }
    $GLOBALS['watchPlaylistDebug'] = [
        'list'    => $plId,
        'video'   => $video_id,
        'items'   => count($plItems),
        'total'   => $plTotal,
        'authed'  => (function_exists('yt_should_auth') && yt_should_auth()) ? 'yes' : 'no',
        'trace'   => $GLOBALS['__yt_pl_trace'] ?? [],
        'summary' => $plDbg,
    ];

    if ($plCount <= 0) {
        $plCount = max(1, count($plItems), $plCurrent, $plIndexParam + 1);
    }
    if ($plCurrent <= 0) {
        $plCurrent = 1;
    }
    if ($plItems === []) {
        $plItems = [[
            'id'       => $video_id,
            'title'    => (string)($videoTitle ?? $video_id),
            'author'   => (string)($videoAuthor ?? ''),
            'position' => $plCurrent,
            'selected' => true,
        ]];
        $plCount = max($plCount, 1);
    }

    $watchPlaylist = [
        'id'    => $plId,
        'title' => $plTitle !== '' ? $plTitle : 'Playlist',
        'index' => $plCurrent,
        'count' => $plCount,
        'items' => $plItems,
    ];

    if (isset($_GET['pldebug'])) {
        header('Content-Type: text/plain; charset=utf-8');
        echo "plId={$plId}\nvideo={$video_id}\n";
        echo 'items=' . count($plItems) . "\ntotal(InnerTube)={$plTotal}\ncount(shown)={$plCount}\n";
        echo "title={$plTitle}\nindex={$plCurrent}\n\n";
        echo 'authed=' . $GLOBALS['watchPlaylistDebug']['authed'] . "\n";
        echo implode("\n", $plDbg) . "\n\n";
        echo "--- trace ---\n" . implode("\n", $GLOBALS['__yt_pl_trace'] ?? []) . "\n\n";
        if (is_array($nextPl)) {
            echo 'next top-level keys: ' . implode(',', array_keys($nextPl)) . "\n";
            $pn = $nextPl['contents']['twoColumnWatchNextResults']['playlist']['playlist'] ?? null;
            echo 'next playlist.playlist: ' . (is_array($pn) ? 'present, keys=' . implode(',', array_keys($pn)) : 'ABSENT') . "\n";
        } else {
            echo "next: NULL (запрос не прошёл)\n";
        }
        foreach (array_slice($plItems, 0, 10) as $it) {
            echo " - {$it['position']}. {$it['id']} " . ($it['selected'] ? '[*] ' : '') . "{$it['title']}\n";
        }
        if ($_GET['pldebug'] === 'raw' && is_array($nextPl)) {
            echo "\n--- raw playlist panel (6000 chars) ---\n";
            $pn = $nextPl['contents']['twoColumnWatchNextResults']['playlist']['playlist'] ?? $nextPl;
            echo substr(json_encode($pn, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), 0, 6000);
        }
        exit;
    }
}

$sourceStreamingData = [];
foreach ([$playerMeta, $playerRaw] as $playerSource) {
    if (!is_array($playerSource) || !is_array($playerSource['streamingData'] ?? null)) {
        continue;
    }

    foreach ($playerSource['streamingData'] as $streamKey => $streamValue) {
        if (in_array($streamKey, ['formats', 'adaptiveFormats'], true) && is_array($streamValue)) {
            $mergedFormats = [];
            foreach (array_merge(
                is_array($sourceStreamingData[$streamKey] ?? null) ? $sourceStreamingData[$streamKey] : [],
                $streamValue
            ) as $formatIndex => $formatItem) {
                if (!is_array($formatItem) || empty($formatItem['url'])) {
                    continue;
                }

                $formatKey = !empty($formatItem['itag'])
                    ? 'itag:' . (int)$formatItem['itag']
                    : 'url:' . (string)$formatItem['url'];
                $mergedFormats[$formatKey] = $formatItem;
            }
            $sourceStreamingData[$streamKey] = array_values($mergedFormats);
            continue;
        }

        if (!array_key_exists($streamKey, $sourceStreamingData) || $streamValue !== null && $streamValue !== '') {
            $sourceStreamingData[$streamKey] = $streamValue;
        }
    }
}

$playerFormatSource = ['streamingData' => $sourceStreamingData];
$streamFormats = extractAllVideoFormats($playerFormatSource);
$highestQualityFormat = !empty($streamFormats) ? $streamFormats[0] : null;

if (empty($streamFormats) && !empty($sourceStreamingData['hlsManifestUrl'])) {
    $streamFormats[] = [
        'quality'  => 'HLS Live',
        'url'      => (string)$sourceStreamingData['hlsManifestUrl'],
        'mimeType' => 'application/x-mpegURL',
        'type'     => 'hls',
    ];
    $highestQualityFormat = $streamFormats[0];
}

$nextRaw = $fetchNext();

$commentsContinuationToken = null;
$likeCountExact = null;

if ($nextRaw !== null) {
    $vpir = _find_renderer($nextRaw, 'videoPrimaryInfoRenderer');
    if ($vpir !== null) {
        if (empty($videoTitle)) {
            foreach ($vpir['title']['runs'] ?? [] as $r) {
                $videoTitle .= $r['text'] ?? '';
            }
        }
        if (empty($videoDate)) {
            $ds = $vpir['dateText']['simpleText'] ?? '';
            if ($ds) {
                $videoDate = preg_replace('/^Published on\s+/i', '', $ds);
            }
        }

        $sldVM = _find_renderer($vpir, 'segmentedLikeDislikeButtonViewModel');
        $lbvm  = $sldVM !== null
            ? _find_renderer($sldVM, 'likeButtonViewModel')
            : _find_renderer($vpir, 'likeButtonViewModel');

        if ($lbvm !== null) {
            $ent = is_array($lbvm['likeCountEntity'] ?? null) ? $lbvm['likeCountEntity'] : [];
            $likeCandidates = [
                $ent['expandedLikeCountIfIndifferent']['content'] ?? null,
                $ent['likeCountIfIndifferent']['content'] ?? null,
                $ent['likeCountIfLiked']['content'] ?? null,
            ];

            foreach ($likeCandidates as $candidate) {
                $parsedCount = _parse_exact_vote_count($candidate);
                if ($parsedCount !== null) {
                    $likeCountExact = $parsedCount;
                    break;
                }
            }
        }

        if ($likeCountExact === null) {
            $toggles = [];
            _collect_toggle_buttons($vpir, $toggles);
            foreach ($toggles as $tb) {
                $label = $tb['defaultText']['simpleText']
                    ?? ($tb['defaultText']['accessibility']['accessibilityData']['label'] ?? null);
                $parsedCount = _parse_exact_vote_count($label);
                if ($parsedCount !== null) {
                    $likeCountExact = $parsedCount;
                    break;
                }
            }
        }
    }

    if ($videoDescription === null || $videoDescription === '') {
        $exp = _find_renderer($nextRaw, 'expandableVideoDescriptionBodyRenderer');
        if ($exp !== null) {
            $desc = '';
            if (!empty($exp['descriptionBodyText']['runs'])) {
                foreach ($exp['descriptionBodyText']['runs'] as $r) {
                    $desc .= $r['text'] ?? '';
                }
            } elseif (!empty($exp['attributedDescriptionBodyText']['content'])) {
                $desc = (string)$exp['attributedDescriptionBodyText']['content'];
            }
            if (trim($desc) !== '') {
                $videoDescription     = $desc;
                $videoDescriptionHTML = nl2br(htmlspecialchars($desc, ENT_QUOTES, 'UTF-8'));
            }
        }
    }

    if ($videoCategory === '') {
        $knownCategories = [
            'Music', 'Entertainment', 'People & Blogs', 'Gaming', 'Sports',
            'News & Politics', 'Howto & Style', 'Science & Technology',
            'Education', 'Comedy', 'Film & Animation', 'Autos & Vehicles',
            'Travel & Events', 'Pets & Animals', 'Nonprofits & Activism',
        ];
        $metaRows = _find_renderer($nextRaw, 'videoSecondaryInfoRenderer');
        if ($metaRows !== null) {
            $stack = [$metaRows];
            while ($stack && $videoCategory === '') {
                $n = array_pop($stack);
                if (!is_array($n)) {
                    continue;
                }
                if (isset($n['simpleText']) && is_string($n['simpleText'])) {
                    $t = trim($n['simpleText']);
                    if (in_array($t, $knownCategories, true)) {
                        $videoCategory = $t;
                        break;
                    }
                }
                foreach ($n as $v) {
                    if (is_array($v)) {
                        $stack[] = $v;
                    }
                }
            }
        }
    }

    $ch = _find_renderer($nextRaw, 'commentsHeaderRenderer');
    if ($ch !== null) {
        $cText = '';
        foreach ($ch['countText']['runs'] ?? [] as $r) {
            $cText .= $r['text'] ?? '';
        }
        if ($cText === '') {
            $cText = $ch['countText']['simpleText'] ?? '';
        }
        if ($cText !== '') {
            $comments_enabled = true;
            // Modern YouTube puts the label "Comments" here instead of a number;
            // only accept it as the count when it actually contains digits.
            if (preg_match('/(\d[\d,\.\s]*[KMB]?)/i', $cText, $m)) {
                $commentsCount = trim($m[1]);
            }
        }
    }

    // Exact comment count comes from the comments engagement panel header's contextualInfo.
    foreach ($nextRaw['engagementPanels'] ?? [] as $panel) {
        $eps = $panel['engagementPanelSectionListRenderer'] ?? null;
        if (!is_array($eps) || ($eps['panelIdentifier'] ?? '') !== 'engagement-panel-comments-section') {
            continue;
        }
        $hdr = $eps['header']['engagementPanelTitleHeaderRenderer'] ?? null;
        if (!is_array($hdr)) {
            continue;
        }
        $ctx = '';
        foreach ($hdr['contextualInfo']['runs'] ?? [] as $r) {
            $ctx .= $r['text'] ?? '';
        }
        if ($ctx === '') {
            $ctx = (string)($hdr['contextualInfo']['simpleText'] ?? '');
        }
        if (preg_match('/(\d[\d,\.\s]*[KMB]?)/i', $ctx, $m)) {
            $commentsCount    = trim($m[1]);
            $comments_enabled = true;
            break;
        }
    }

    $continuationItem = _find_renderer($nextRaw, 'continuationItemRenderer');
    if ($continuationItem !== null) {
        $commentsContinuationToken = $continuationItem['continuationEndpoint']['continuationCommand']['token']
            ?? ($continuationItem['button']['buttonRenderer']['command']['continuationCommand']['token'] ?? null);
    }

    $secondary = $nextRaw['contents']['twoColumnWatchNextResults']['secondaryResults']['secondaryResults']['results'] ?? [];
    if (isset($_GET['relateddebug'])) {
        header('Content-Type: text/plain; charset=utf-8');
        $n = 0;
        foreach ($secondary as $dbgItem) {
            if (!is_array($dbgItem) || (!isset($dbgItem['compactVideoRenderer']) && !isset($dbgItem['lockupViewModel']))) {
                continue;
            }
            $p = _parse_related_item($dbgItem);
            echo 'parsed: ' . json_encode($p, JSON_UNESCAPED_UNICODE) . "\n";
            echo 'found duration text: ' . var_export(_find_duration_text($dbgItem), true) . "\n";
            echo 'raw: ' . substr(json_encode($dbgItem, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 2500) . "\n\n";
            if (++$n >= 3) {
                break;
            }
        }
        exit;
    }

    $seenRel = [];
    foreach ($secondary as $item) {
        if (!is_array($item)) {
            continue;
        }
        $parsed = _parse_related_item($item);
        if ($parsed === null || isset($seenRel[$parsed['id']])) {
            continue;
        }
        $seenRel[$parsed['id']] = true;
        $relatedVideos[] = $parsed;
        if (count($relatedVideos) >= 40) {
            break;
        }
    }

    if (count($relatedVideos) < 40) {
        $stack = [$nextRaw];
        $depth = 0;
        while ($stack && count($relatedVideos) < 40 && $depth < 6000) {
            $node = array_pop($stack);
            $depth++;
            if (!is_array($node)) {
                continue;
            }
            if (isset($node['compactVideoRenderer']) || isset($node['lockupViewModel']) || isset($node['videoRenderer'])) {
                $parsed = _parse_related_item($node);
                if ($parsed !== null && empty($seenRel[$parsed['id']])) {
                    $seenRel[$parsed['id']] = true;
                    $relatedVideos[] = $parsed;
                }
            }
            foreach ($node as $v) {
                if (is_array($v)) {
                    $stack[] = $v;
                }
            }
        }
    }
}

if (!empty($relatedVideos)) {
    $relIds     = array_slice(array_column($relatedVideos, 'id'), 0, 40);
    $exactViews = function_exists('yt_batch_exact_views') ? yt_batch_exact_views($relIds, 40) : [];

    $missingIds = [];
    foreach ($relIds as $rid) {
        if (empty($exactViews[$rid])) {
            $missingIds[] = $rid;
        }
    }

    foreach (array_slice($missingIds, 0, 10) as $rid) {
        foreach ([$CLIENT_TVHTML5, $CLIENT_WEB] as $cl) {
            $pr = innertube_post_client('player', [
                'videoId'        => $rid,
                'racyCheckOk'    => true,
                'contentCheckOk' => true,
            ], $cl);
            $v = is_array($pr) ? (int)($pr['videoDetails']['viewCount'] ?? 0) : 0;
            if ($v <= 0 && is_array($pr)) {
                $v = (int)($pr['microformat']['playerMicroformatRenderer']['viewCount'] ?? 0);
            }
            if ($v > 0) {
                $exactViews[$rid] = $v;
                if (defined('CACHE_DIR')) {
                    @file_put_contents(CACHE_DIR . '/vviews_' . $rid . '.json', json_encode(['views' => $v, 'ts' => time()]));
                }
                break;
            }
        }
    }

    foreach ($relatedVideos as &$rvExact) {
        $eid = $rvExact['id'] ?? '';
        if ($eid !== '' && !empty($exactViews[$eid])) {
            $rvExact['views'] = number_format((int)$exactViews[$eid], 0, '.', ',');
        }
    }
    unset($rvExact);

    $needLen = [];
    foreach ($relatedVideos as $rvL) {
        if (trim((string)($rvL['duration'] ?? '')) === '' && !empty($rvL['id'])) {
            $needLen[] = $rvL['id'];
        }
    }
    $lenById = [];
    foreach (array_slice($needLen, 0, 12) as $lid) {
        $lf = defined('CACHE_DIR') ? CACHE_DIR . '/vlen_' . $lid . '.json' : null;
        if ($lf !== null && is_file($lf) && (time() - (int)@filemtime($lf)) < 86400) {
            $lc = json_decode((string)@file_get_contents($lf), true);
            if (is_array($lc) && !empty($lc['len'])) {
                $lenById[$lid] = (int)$lc['len'];
                continue;
            }
        }
        foreach ([$CLIENT_WEB, $CLIENT_TVHTML5] as $cl) {
            $pr = innertube_post_client('player', [
                'videoId'        => $lid,
                'racyCheckOk'    => true,
                'contentCheckOk' => true,
            ], $cl);
            $ls = is_array($pr) ? (int)($pr['videoDetails']['lengthSeconds'] ?? 0) : 0;
            if ($ls > 0) {
                $lenById[$lid] = $ls;
                if ($lf !== null) {
                    @file_put_contents($lf, json_encode(['len' => $ls]));
                }
                break;
            }
        }
    }
    if ($lenById !== []) {
        foreach ($relatedVideos as &$rvLen) {
            $lid = $rvLen['id'] ?? '';
            if (trim((string)($rvLen['duration'] ?? '')) === '' && isset($lenById[$lid])) {
                $rvLen['duration'] = _format_duration($lenById[$lid]);
            }
        }
        unset($rvLen);
    }

    $needAuthor = [];
    foreach ($relatedVideos as $rvA) {
        if (trim((string)($rvA['author'] ?? '')) === '' && !empty($rvA['id'])) {
            $needAuthor[] = $rvA['id'];
        }
    }
    $authorById = [];
    foreach (array_slice($needAuthor, 0, 40) as $aid) {
        $af = defined('CACHE_DIR') ? CACHE_DIR . '/vauthor_' . $aid . '.json' : null;
        if ($af !== null && is_file($af) && (time() - (int)@filemtime($af)) < 604800) {
            $ac = json_decode((string)@file_get_contents($af), true);
            if (is_array($ac) && trim((string)($ac['author'] ?? '')) !== '') {
                $authorById[$aid] = (string)$ac['author'];
                continue;
            }
        }
        foreach ([$CLIENT_WEB, $CLIENT_TVHTML5] as $cl) {
            $pr = innertube_post_client('player', [
                'videoId'        => $aid,
                'racyCheckOk'    => true,
                'contentCheckOk' => true,
            ], $cl);
            $an = is_array($pr) ? trim((string)($pr['videoDetails']['author'] ?? '')) : '';
            if ($an !== '') {
                $authorById[$aid] = $an;
                if ($af !== null) {
                    @file_put_contents($af, json_encode(['author' => $an]));
                }
                break;
            }
        }
    }
    if ($authorById !== []) {
        foreach ($relatedVideos as &$rvAuth) {
            $aid = $rvAuth['id'] ?? '';
            if (trim((string)($rvAuth['author'] ?? '')) === '' && isset($authorById[$aid])) {
                $rvAuth['author'] = $authorById[$aid];
            }
        }
        unset($rvAuth);
    }
}

$__ratings = function_exists('yt_video_ratings')
    ? yt_video_ratings($video_id, $likeCountExact)
    : ['likes' => null, 'dislikes' => null, 'viewCount' => null];

if (!is_array($__ratings)) {
    $__ratings = ['likes' => null, 'dislikes' => null, 'viewCount' => null];
}

$ratingsLikesInt = _parse_exact_vote_count($__ratings['likes'] ?? null);
$dislikesInt     = _parse_exact_vote_count($__ratings['dislikes'] ?? null);

if ($likeCountExact !== null && $ratingsLikesInt !== null) {
    $likesInt = max($likeCountExact, $ratingsLikesInt);
} else {
    $likesInt = $ratingsLikesInt ?? $likeCountExact;
}

if ($rawViews === 0 && !empty($__ratings['viewCount'])) {
    $rawViews  = (int)$__ratings['viewCount'];
    $viewCount = number_format($rawViews, 0, '.', ',');
}

$likeCount    = $likesInt !== null ? number_format($likesInt, 0, '.', ',') : null;
$dislikeCount = $dislikesInt !== null ? number_format($dislikesInt, 0, '.', ',') : null;

if ($likesInt !== null && $dislikesInt !== null) {
    $totalVotes = (float)$likesInt + (float)$dislikesInt;
    if ($totalVotes > 0.0) {
        $likePercent    = round(((float)$likesInt / $totalVotes) * 100, 2);
        $dislikePercent = round(100 - $likePercent, 2);
    } else {
        $likePercent    = 0;
        $dislikePercent = 0;
    }
} else {
    $likePercent    = 0;
    $dislikePercent = 0;
}

if ($nextRaw !== null) {
    $vor = _find_renderer($nextRaw, 'videoOwnerRenderer');
    if ($vor !== null) {
        $scStr = $vor['subscriberCountText']['simpleText']
            ?? (function_exists('runs_to_text') ? runs_to_text($vor['subscriberCountText']['runs'] ?? []) : '');
        if (preg_match('/([\d][\d.,]*\s*[KMBКМтысмлн.]*)/u', trim($scStr), $m)) {
            $channelSubscriberCount = trim($m[1]);
        }
        if (function_exists('default_avatar') && function_exists('best_thumb')) {
            $channelAvatar = default_avatar(best_thumb($vor['thumbnail']['thumbnails'] ?? []));
        } else {
            $channelAvatar = $vor['thumbnail']['thumbnails'][0]['url'] ?? $channelAvatar;
        }

        if (empty($videoAuthorId)) {
            $videoAuthorId = $vor['navigationEndpoint']['browseEndpoint']['browseId'] ?? $videoAuthorId;
        }
        if (empty($videoAuthor)) {
            $videoAuthor = (function_exists('runs_to_text')
                ? runs_to_text($vor['title']['runs'] ?? [])
                : ($vor['title']['simpleText'] ?? '')) ?: $videoAuthor;
        }
    }
}
$videoAuthorUrl = $videoAuthorId ? '/channel/' . $videoAuthorId : $videoAuthorUrl;

if (!empty($videoAuthorId)) {
    if (isset($microformat['videoCount']) && $microformat['videoCount'] !== '') {
        $channelVideoCount = number_format((int)$microformat['videoCount'], 0, '.', ',');
    }

    if (empty($channelVideoCount)) {
        $__vcCache = (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir())
            . '/ch_vc_' . preg_replace('/[^A-Za-z0-9_-]/', '', $videoAuthorId) . '.json';
        if (is_file($__vcCache) && (time() - filemtime($__vcCache)) < 21600) {
            $__vc = json_decode((string)@file_get_contents($__vcCache), true);
            if (is_array($__vc) && !empty($__vc['count'])) {
                $channelVideoCount = $__vc['count'];
            }
        }
    }

    if (empty($channelVideoCount)) {
        $chanRaw = innertube_post_client('browse', [
            'browseId' => $videoAuthorId,
            'params'   => 'EgZ2aWRlb3PyBgQKAjoA',
        ], $CLIENT_WEB);

        if ($chanRaw !== null) {
            $videoCountText = null;
            array_walk_recursive($chanRaw, static function ($val, $key) use (&$videoCountText) {
                if ($videoCountText !== null) {
                    return;
                }
                if ($key === 'videoCountText' && is_array($val)) {
                    $videoCountText = $val;
                }
            });
            if ($videoCountText !== null) {
                $vcStr = function_exists('runs_to_text')
                    ? runs_to_text($videoCountText['runs'] ?? [])
                    : ($videoCountText['simpleText'] ?? '');
                if ($vcStr === '') {
                    $vcStr = $videoCountText['simpleText'] ?? '';
                }
                if (preg_match('/^([\d][\d.,\x{00A0}\s]*(?:[KMB]|\s*тыс\.?|\s*млн\.?|\s*млрд\.?)?)/u', trim($vcStr), $m)) {
                    $channelVideoCount = trim($m[1]);
                }
            }

            if (empty($channelVideoCount)) {
                $vcFound = null;
                array_walk_recursive($chanRaw, static function ($val) use (&$vcFound) {
                    if ($vcFound !== null || !is_string($val)) {
                        return;
                    }
                    if (preg_match('/^([\d][\d.,\x{00A0}\s]*(?:[KMB]|\s*тыс\.?|\s*млн\.?|\s*млрд\.?)?)\s+(?:videos?|видео)$/iu', trim($val), $m)) {
                        $vcFound = trim($m[1]);
                    }
                });
                if ($vcFound !== null) {
                    $channelVideoCount = $vcFound;
                }
            }

            if (empty($channelVideoCount)) {
                $gridCount = 0;
                $stack     = [$chanRaw];
                while ($stack) {
                    $node = array_pop($stack);
                    if (!is_array($node)) {
                        continue;
                    }
                    foreach ($node as $k => $v) {
                        if (!is_array($v)) {
                            continue;
                        }
                        if ($k === 'gridVideoRenderer' || $k === 'richItemRenderer' || $k === 'lockupViewModel') {
                            $gridCount++;
                        } else {
                            $stack[] = $v;
                        }
                    }
                }
                if ($gridCount > 0) {
                    $channelVideoCount = $gridCount . '+';
                }
            }

            if (!empty($channelVideoCount) && !empty($__vcCache)) {
                @file_put_contents($__vcCache, json_encode(['count' => $channelVideoCount]), LOCK_EX);
            }
        }
    }
}

$streamFormatsByItag = [];
foreach ($streamFormats as $fmt) {
    if (!empty($fmt['itag'])) {
        $streamFormatsByItag[(int)$fmt['itag']] = $fmt;
    }
}

$localStreams = null;
$__streamErr  = '';

$__loadLocalStreams = static function (string $vid, bool $force = false) use (&$__streamErr): ?array {
    if (!function_exists('innertube_get_streams') && !function_exists('innertube_peek_streams')) {
        return null;
    }
    try {
        if (!$force && function_exists('innertube_peek_streams')) {
            $peek = innertube_peek_streams($vid);
            if (is_array($peek)
                && (!empty($peek['formats']) || !empty($peek['videoOnly']) || !empty($peek['hlsUrl']))) {
                if (!function_exists('innertube_streams_fresh') || innertube_streams_fresh($vid)) {
                    return $peek;
                }
            }
        }
        if (function_exists('innertube_get_streams')) {
            $fetched = innertube_get_streams($vid, $force);
            if (is_array($fetched)
                && (!empty($fetched['formats']) || !empty($fetched['videoOnly']) || !empty($fetched['hlsUrl']))) {
                return $fetched;
            }
        }
    } catch (Throwable $e) {
        $__streamErr = get_class($e) . ': ' . $e->getMessage();
        error_log('[api.php] stream load failed v=' . $vid . ' ' . $__streamErr);
    }
    return null;
};

$localStreams = $__loadLocalStreams($video_id, false);
if ($localStreams === null) {
    $localStreams = $__loadLocalStreams($video_id, true);
}

if (is_array($localStreams)
    && function_exists('innertube_streams_fresh')
    && !innertube_streams_fresh($video_id)
    && function_exists('fastcgi_finish_request')) {
    register_shutdown_function(static function () use ($video_id): void {
        if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }
        @fastcgi_finish_request();
        ignore_user_abort(true);
        @set_time_limit(60);
        try {
            if (function_exists('innertube_get_streams')) {
                innertube_get_streams($video_id, true);
            }
        } catch (Throwable $e) {
            error_log('[api.php] background stream refresh failed v=' . $video_id . ' ' . get_class($e) . ': ' . $e->getMessage());
        }
    });
}

$hasFfmpeg = true;

$buildQualityMapFromStreams = static function (?array $st) use ($hasFfmpeg): array {
    $out = [];
    if (!is_array($st)) {
        return $out;
    }

    $rawMap = function_exists('yt_quality_map') ? yt_quality_map($st) : [];
    if (is_array($rawMap)) {
        foreach ($rawMap as $itagKey => $qInfo) {
            if (!is_array($qInfo) || empty($qInfo['url'])) {
                continue;
            }

            $itag = (int)$itagKey;
            $height = (int)($qInfo['height'] ?? 0);
            $width = (int)($qInfo['width'] ?? 0);
            if ($itag <= 0 || $height <= 0) {
                continue;
            }

            $isNative = array_key_exists('native', $qInfo) ? !empty($qInfo['native']) : true;
            if (!$hasFfmpeg && !$isNative) {
                continue;
            }

            if ($width <= 0) {
                $width = (int)round($height * 16 / 9);
            }

            $out[$itag] = [
                'native'  => $isNative,
                'height'  => $height,
                'width'   => $width,
                'mime'    => (string)($qInfo['mime'] ?? $qInfo['mimeType'] ?? 'video/mp4'),
                'quality' => (string)($qInfo['quality'] ?? ($height . 'p')),
                'url'     => (string)$qInfo['url'],
            ];
        }
    }

    if ($out === [] && !empty($st['formats']) && is_array($st['formats'])) {
        foreach ($st['formats'] as $itagKey => $formatInfo) {
            if (!is_array($formatInfo) || empty($formatInfo['url'])) {
                continue;
            }

            $itag = (int)($formatInfo['itag'] ?? $itagKey);
            $height = (int)($formatInfo['height'] ?? 0);
            if ($height <= 0 && isset($formatInfo['quality'])) {
                $height = (int)preg_replace('/\D/', '', (string)$formatInfo['quality']);
            }
            if ($height <= 0) {
                $height = 360;
            }
            if ($itag <= 0) {
                continue;
            }

            $width = (int)($formatInfo['width'] ?? (int)round($height * 16 / 9));
            $out[$itag] = [
                'native'  => true,
                'height'  => $height,
                'width'   => $width > 0 ? $width : 640,
                'mime'    => (string)($formatInfo['mime'] ?? $formatInfo['mimeType'] ?? 'video/mp4'),
                'quality' => (string)($formatInfo['quality'] ?? ($height . 'p')),
                'url'     => (string)$formatInfo['url'],
            ];
        }
    }

    return $out;
};

$hasAudioTrack = is_array($localStreams['audioOnly'] ?? null)
    && !empty($localStreams['audioOnly']['url']);

if (!$hasAudioTrack) {
    foreach ($sourceStreamingData['adaptiveFormats'] ?? [] as $sourceFormat) {
        if (is_array($sourceFormat)
            && !empty($sourceFormat['url'])
            && str_starts_with((string)($sourceFormat['mimeType'] ?? ''), 'audio/')) {
            $hasAudioTrack = true;
            break;
        }
    }
}

$hasMuxedTrack = false;
foreach ($localStreams['formats'] ?? [] as $sourceFormat) {
    if (is_array($sourceFormat) && !empty($sourceFormat['url'])) {
        $hasMuxedTrack = true;
        break;
    }
}
if (!$hasMuxedTrack) {
    foreach ($sourceStreamingData['formats'] ?? [] as $sourceFormat) {
        if (is_array($sourceFormat) && !empty($sourceFormat['url'])) {
            $hasMuxedTrack = true;
            break;
        }
    }
}

$rawQualityMap     = function_exists('yt_quality_map') ? yt_quality_map($localStreams) : [];
$playerQualityMap = $buildQualityMapFromStreams($localStreams);

if ($playerQualityMap === [] && function_exists('innertube_get_streams')) {
    try {
        $forcedStreams = innertube_get_streams($video_id, true);
        if (is_array($forcedStreams)
            && (!empty($forcedStreams['formats']) || !empty($forcedStreams['videoOnly']) || !empty($forcedStreams['hlsUrl']))) {
            $localStreams = $forcedStreams;
            $rawQualityMap = function_exists('yt_quality_map') ? yt_quality_map($localStreams) : [];
            $playerQualityMap = $buildQualityMapFromStreams($localStreams);

            if (is_array($localStreams['audioOnly'] ?? null) && !empty($localStreams['audioOnly']['url'])) {
                $hasAudioTrack = true;
            }
            if (!empty($localStreams['formats'])) {
                $hasMuxedTrack = true;
            }
            if (!empty($localStreams['videoOnly']) && is_array($localStreams['audioOnly'] ?? null)) {
                $hasAudioTrack = true;
            }
        }
    } catch (Throwable $e) {
        $__streamErr = get_class($e) . ': ' . $e->getMessage();
    }
}

$itagSize = [
    18 => [640, 360], 22 => [1280, 720], 37 => [1920, 1080],
    34 => [640, 360], 35 => [854, 480], 43 => [640, 360],
    44 => [854, 480], 45 => [1280, 720], 46 => [1920, 1080],
];

foreach ($streamFormats as $streamFormat) {
    if (!is_array($streamFormat) || empty($streamFormat['url'])) {
        continue;
    }

    $type = (string)($streamFormat['type'] ?? 'simple');
    if ($type === 'hls') {
        continue;
    }

    $itag = (int)($streamFormat['itag'] ?? 0);
    if ($itag <= 0) {
        continue;
    }

    $height = (int)($streamFormat['height'] ?? str_replace('p', '', (string)($streamFormat['quality'] ?? '0')));
    if ($height <= 0) {
        continue;
    }

    $isNative = $type === 'simple';
    if (!$isNative && !$hasAudioTrack) {
        continue;
    }

    if (isset($playerQualityMap[$itag])) {
        continue;
    }

    $defaultWidth = $itagSize[$itag][0] ?? (int)round($height * 16 / 9);
    $playerQualityMap[$itag] = [
        'native'  => $isNative,
        'height'  => $height,
        'width'   => (int)($streamFormat['width'] ?? $defaultWidth),
        'mime'    => (string)($streamFormat['mimeType'] ?? 'video/mp4'),
        'quality' => $height . 'p',
        'url'     => (string)$streamFormat['url'],
    ];

    if ($isNative) {
        $hasMuxedTrack = true;
    }
}

foreach ($playerQualityMap as $itag => $qualityInfo) {
    if (!is_array($qualityInfo)) {
        unset($playerQualityMap[$itag]);
        continue;
    }

    // Adaptive video without a known audio track: keep if get_video can still resolve audio later,
    // but prefer native muxed when available.
    if (empty($qualityInfo['native']) && !$hasAudioTrack && $hasMuxedTrack) {
        unset($playerQualityMap[$itag]);
        continue;
    }

    if (!empty($qualityInfo['native']) && !$hasMuxedTrack && empty($qualityInfo['url'])) {
        unset($playerQualityMap[$itag]);
    }
}

$playerHlsUrl = '';
if (is_array($localStreams) && !empty($localStreams['hlsUrl'])) {
    $playerHlsUrl = (string)$localStreams['hlsUrl'];
}
if ($playerHlsUrl === '' && !empty($sourceStreamingData['hlsManifestUrl'])) {
    $playerHlsUrl = (string)$sourceStreamingData['hlsManifestUrl'];
}
if ($playerHlsUrl === '') {
    foreach ($streamFormats as $streamFormat) {
        if (is_array($streamFormat) && ($streamFormat['type'] ?? '') === 'hls' && !empty($streamFormat['url'])) {
            $playerHlsUrl = (string)$streamFormat['url'];
            break;
        }
    }
}

if ($playerQualityMap === [] && $playerHlsUrl !== '') {
    $playerQualityMap['hls'] = [
        'native'  => true,
        'height'  => 0,
        'width'   => 0,
        'mime'    => 'application/x-mpegURL',
        'quality' => 'HLS Live',
        'url'     => $playerHlsUrl,
        'hls'     => true,
    ];
}

if ($playerQualityMap !== []) {
    uasort($playerQualityMap, static function (array $left, array $right): int {
        $leftHls = !empty($left['hls']) ? 1 : 0;
        $rightHls = !empty($right['hls']) ? 1 : 0;
        if ($leftHls !== $rightHls) {
            return $leftHls <=> $rightHls;
        }

        $leftNative = !empty($left['native']) ? 1 : 0;
        $rightNative = !empty($right['native']) ? 1 : 0;
        if ($leftNative !== $rightNative) {
            return $rightNative <=> $leftNative;
        }

        $leftPreferred = (int)($left['height'] ?? 0) <= 720 ? 1 : 0;
        $rightPreferred = (int)($right['height'] ?? 0) <= 720 ? 1 : 0;
        if ($leftPreferred !== $rightPreferred) {
            return $rightPreferred <=> $leftPreferred;
        }

        return (int)($right['height'] ?? 0) <=> (int)($left['height'] ?? 0);
    });
}

$ytQualityName = static function (int $height): string {
    if ($height >= 1440) return 'highres';
    if ($height >= 1080) return 'hd1080';
    if ($height >= 720)  return 'hd720';
    if ($height >= 480)  return 'large';
    if ($height >= 360)  return 'medium';
    if ($height >= 240)  return 'small';
    return 'tiny';
};

$normalizePlayerMime = static function (string $mime): string {
    $clean = trim($mime);
    if ($clean === '') {
        return 'video/mp4; codecs="avc1.64001F, mp4a.40.2"';
    }
    if (stripos($clean, 'codecs') !== false) {
        return $clean;
    }
    if (stripos($clean, 'webm') !== false) {
        return 'video/webm; codecs="vp8, vorbis"';
    }
    return 'video/mp4; codecs="avc1.64001F, mp4a.40.2"';
};

$playerFmtListParts   = [];
$playerStreamMapParts = [];
$HTTP_Host = $HTTP_Host ?? ($_SERVER['HTTP_HOST'] ?? 'localhost');
if (empty($HTTP_Host_Full)) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $HTTP_Host_Full = ($isHttps ? 'https://' : 'http://') . $HTTP_Host;
}

$seenQualityNames = [];
foreach ($playerQualityMap as $itag => $qualityInfo) {
    if (!empty($qualityInfo['hls'])) {
        $playerFmtListParts[] = '0/640x360/9/0/115';
        $playerStreamMapParts[] = 'itag=0'
            . '&url=' . rawurlencode((string)$qualityInfo['url'])
            . '&type=' . rawurlencode('application/x-mpegURL')
            . '&quality=' . rawurlencode('auto')
            . '&fallback_host=' . rawurlencode($HTTP_Host);
        continue;
    }

    $itag = (int)$itag;
    $height = (int)($qualityInfo['height'] ?? 0);
    $width = (int)($qualityInfo['width'] ?? 0);
    if ($itag <= 0 || $height <= 0 || empty($qualityInfo['url'])) {
        continue;
    }

    $isNative = !empty($qualityInfo['native']);
    if (!$isNative && !$hasAudioTrack) {
        continue;
    }

    if ($width <= 0) {
        $width = (int)round($height * 16 / 9);
    }

    $qualityName = $ytQualityName($height);
    if (isset($seenQualityNames[$qualityName])) {
        continue;
    }
    $seenQualityNames[$qualityName] = true;

    $playerFmtListParts[] = "{$itag}/{$width}x{$height}/9/0/115";
    $mime = $normalizePlayerMime((string)($qualityInfo['mime'] ?? 'video/mp4'));
    $localUrl = $HTTP_Host_Full . '/get_video.php?video_id=' . rawurlencode($video_id)
        . '&itag=' . $itag . '&h=' . $height;

    $playerStreamMapParts[] = 'itag=' . $itag
        . '&url=' . rawurlencode($localUrl)
        . '&type=' . rawurlencode($mime)
        . '&quality=' . rawurlencode($qualityName)
        . '&fallback_host=' . rawurlencode($HTTP_Host);
}

$playerFmtList   = implode(',', $playerFmtListParts);
$playerStreamMap = implode(',', $playerStreamMapParts);

if ($highestQualityFormat === null && $playerQualityMap !== []) {
    $firstMapItem = reset($playerQualityMap);
    if (is_array($firstMapItem) && empty($firstMapItem['hls'])) {
        $highestQualityFormat = [
            'quality'  => (string)($firstMapItem['quality'] ?? ((int)($firstMapItem['height'] ?? 360) . 'p')),
            'height'   => (int)($firstMapItem['height'] ?? 360),
            'width'    => (int)($firstMapItem['width'] ?? 640),
            'mimeType' => (string)($firstMapItem['mime'] ?? 'video/mp4'),
            'url'      => (string)($firstMapItem['url'] ?? ''),
            'type'     => !empty($firstMapItem['native']) ? 'simple' : 'adaptive',
            'itag'     => (int)array_key_first($playerQualityMap),
        ];
    }
}
if ($highestQualityFormat === null && $playerHlsUrl !== '') {
    $highestQualityFormat = [
        'quality'  => 'HLS Live',
        'height'   => 0,
        'width'    => 0,
        'mimeType' => 'application/x-mpegURL',
        'url'      => $playerHlsUrl,
        'type'     => 'hls',
    ];
}

if ($__streamErr !== '') {
    error_log('[api.php] stream error v=' . $video_id . ' ' . $__streamErr);
}
if ($playerQualityMap === []) {
    error_log(
        '[api.php] NO playable formats v=' . $video_id
        . ' playabilityStatus=' . $playabilityStatusDebug
        . ($playabilityReasonDebug !== '' ? ' reason=' . $playabilityReasonDebug : '')
        . ' audio=' . ($hasAudioTrack ? 'yes' : 'no')
        . ' muxed=' . ($hasMuxedTrack ? 'yes' : 'no')
        . ' hls=' . ($playerHlsUrl !== '' ? 'yes' : 'no')
    );
}

if (isset($_GET['playerdebug'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'localStreams: ' . ($localStreams === null ? 'NULL (потоки не получены)' : 'ok') . "\n";
    echo 'playabilityStatus: ' . $playabilityStatusDebug . "\n";
    echo 'playabilityReason: ' . ($playabilityReasonDebug !== '' ? $playabilityReasonDebug : '-') . "\n";
    echo 'stream error: ' . ($__streamErr !== '' ? $__streamErr : '-') . "\n";
    echo 'audio track: ' . ($hasAudioTrack ? 'yes' : 'no') . "\n";
    echo 'muxed track: ' . ($hasMuxedTrack ? 'yes' : 'no') . "\n";
    echo 'HLS fallback: ' . ($playerHlsUrl !== '' ? 'yes' : 'no') . "\n";
    echo 'formats count: ' . count($playerQualityMap) . "\n";
    echo "fmt_list: {$playerFmtList}\n\n";
    echo "url_encoded_fmt_stream_map:\n" . str_replace(',', "\n", $playerStreamMap) . "\n";
    exit;
}

$playerRvsParts = [];
foreach (array_slice($relatedVideos, 0, 12) as $rv) {
    $lenSec = 0;
    if (preg_match('/^(?:(\d+):)?(\d+):(\d{2})$/', $rv['duration'] ?? '', $dm) === 1) {
        $lenSec = ((int)($dm[1] ?: 0)) * 3600 + ((int)$dm[2]) * 60 + (int)$dm[3];
    }
    $rvsViews = preg_replace('/[^\d]/', '', (string)($rv['views'] ?? ''));
    $playerRvsParts[] = http_build_query([
        'view_count'     => $rvsViews !== '' ? $rvsViews : '0',
        'author'         => $rv['author'] ?? '',
        'title'          => $rv['title'] ?? '',
        'length_seconds' => $lenSec,
        'id'             => $rv['id'] ?? '',
    ], '', '&', PHP_QUERY_RFC3986);
}
$playerRvs = implode(',', $playerRvsParts);

$playerFlashVars = [
    'video_id'                   => $video_id,
    'vid'                        => $video_id,
    'title'                      => (string)($videoTitle ?? ''),
    'length_seconds'             => (int)$videoLength,
    'keywords'                   => (string)$videoTags,
    'fmt_list'                   => $playerFmtList,
    'url_encoded_fmt_stream_map' => $playerStreamMap,
    'rvs'                        => $playerRvs,
    'ttsurl'                     => '/timedtext',
    'allow_embed'                => 1,
    'allow_ratings'              => 1,
    'live_playback'              => $videoisLive ? 1 : 0,
    'vq'                         => function_exists('flag_player_vq') ? (string)flag_player_vq() : 'medium',
    'autohide'                   => '2',
    'autoplay'                   => flag('autoplay') ? '1' : '0',
    'cr'                         => 'US',
    'hl'                         => 'en_US',
    'csi_page_type'              => 'watch5',
    'enablejsapi'                => 1,
    'enablecsi'                  => '0',
    'sendtmp'                    => '0',
    'no_get_video_log'           => '1',
    'iv_load_policy'             => flag('show_annotations') ? 1 : 3,
    'metadata_url'               => $videoMetadataUrl,
    'iv_read_url'                => $HTTP_Host_Full . '/annotations_iv/read2.php?video_id=' . rawurlencode($video_id),
    'iv3_module'                 => $HTTP_Host_Full . '/yts/swfbin/modules/2012_iv3_module-vfl7CyC10.swf',
    'iv_storage_server'          => $HTTP_Host_Full . '/annotations_iv/',
    'cc3_module'                 => '/yts/swfbin/modules/2012_subtitles3_module-vflX-PxNh.swf',
    'showpopout'                 => 1,
    'pltype'                     => 'contentugc',
    'plid'                       => 'AATQJdc1-gxnOCVY',
    'timestamp'                  => time(),
    'referrer'                   => $HTTP_Host_Full . '/watch?v=' . rawurlencode($video_id),
    'sdetail'                    => 'p:/watch/' . rawurlencode($video_id),
    'sourceid'                   => 'y',
    'watermark'                  => '',
    't'                          => 'vjVQa1PpcFPTXpgY6mYDGHvfyt_a_bp1XtYr2eqEPNU=',
];
if (!flag('show_annotations')) {
    foreach (['iv_load_policy', 'iv_read_url', 'iv3_module', 'iv_storage_server'] as $__ivKey) {
        unset($playerFlashVars[$__ivKey]);
    }
}
$playerSwfUrl      = '/yts/swfbin/2012lplayer_localhost_patched.swf';
$playerFlashVarsQS = http_build_query($playerFlashVars, '', '&', PHP_QUERY_RFC3986);

$useFlashPlayer = false;

$__bestQ = null;
if ($playerQualityMap !== []) {
    $__bestKey = array_key_first($playerQualityMap);
    $__bestQ   = ($__bestKey !== null) ? ($playerQualityMap[$__bestKey] ?? null) : null;
}
$playerBoxW = (int)($__bestQ['width'] ?? 0) ?: 640;
$playerBoxH = (int)($__bestQ['height'] ?? 0) ?: 360;

$ytPlayerConfig = [
    'assets' => [
        'css_actions' => '/yts/cssbin/www-player-actions-vflB-Vjb3.css',
        'html'        => '/html5_player_template',
        'css'         => $toggled ? '/yts/cssbin/www-player-vflwl1JvU.css' : '/yts/cssbin/www-player-vflF70GRK.css',
        'js'          => $toggled ? '/yts/jsbin/html5player-en_US-vflhZC-Jn.js' : '/yts/jsbin/html5player-vflfWlguy.js',
    ],
    'args'    => $playerFlashVars,
    'html5'   => true,
    'disable' => ['flash' => true],
];

$swfEmbedHtml = '<embed type="application/x-shockwave-flash" src="' . htmlspecialchars($playerSwfUrl, ENT_QUOTES, 'UTF-8') . '" id="movie_player"'
    . ' flashvars="' . htmlspecialchars($playerFlashVarsQS, ENT_QUOTES, 'UTF-8') . '"'
    . ' width="' . $playerBoxW . '" height="' . $playerBoxH . '"'
    . ' style="position:absolute;top:0;left:0;width:100%;height:100%;"'
    . ' allowscriptaccess="always" allowfullscreen="true" bgcolor="#000000">'
    . '<noembed><div class="yt-alert yt-alert-default yt-alert-error  yt-alert-player">'
    . '<div class="yt-alert-icon"><img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon"></div>'
    . '<div class="yt-alert-buttons"></div><div class="yt-alert-content" role="alert">'
    . '<span class="yt-alert-vertical-trick"></span><div class="yt-alert-message">'
    . 'You need Adobe Flash Player to watch this video. <br> '
    . '<a href="http://get.adobe.com/flashplayer/">Download it from Adobe.</a>'
    . '</div></div></div></noembed>';

$commentsPageRaw = null;

$__authJar = [];
if (function_exists('yt_auth_jar')) {
    $__authJar = yt_auth_jar();
}
if ($__authJar === [] && !empty($_SESSION['yt_cookie_jar']) && is_array($_SESSION['yt_cookie_jar'])) {
    $__authJar = $_SESSION['yt_cookie_jar'];
}

if (!function_exists('yt_comments_token_from')) {
    function yt_comments_token_from(array $data): ?string
    {
        $stack = [$data];
        $depth = 0;
        while ($stack && $depth < 4000) {
            $node = array_pop($stack);
            $depth++;
            if (!is_array($node)) {
                continue;
            }
            $sid = '';
            if (!empty($node['sectionIdentifier']) && is_string($node['sectionIdentifier'])) {
                $sid = $node['sectionIdentifier'];
            }
            if ($sid !== '' && strpos($sid, 'comment') !== false) {
                foreach ($node['contents'] ?? [] as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $t = $c['continuationItemRenderer']['continuationEndpoint']['continuationCommand']['token'] ?? null;
                    if (is_string($t) && $t !== '') {
                        return $t;
                    }
                }
            }
            $t2 = $node['continuationItemRenderer']['continuationEndpoint']['continuationCommand']['token'] ?? null;
            if (is_string($t2) && $t2 !== '' && $sid !== '' && strpos($sid, 'comment') !== false) {
                return $t2;
            }
            foreach ($node as $v) {
                if (is_array($v)) {
                    $stack[] = $v;
                }
            }
        }
        return null;
    }
}

$token = is_array($nextRaw) ? yt_comments_token_from($nextRaw) : null;
if ($token === null && !empty($commentsContinuationToken) && is_string($commentsContinuationToken)) {
    $token = $commentsContinuationToken;
}

if ($token !== null) {
    if ($__authJar !== [] && function_exists('yt_innertube_cookie_post')) {
        $commentsPageRaw = yt_innertube_cookie_post('next', ['continuation' => $token], $__authJar);
    }
    if ($commentsPageRaw === null) {
        $commentsPageRaw = innertube_post_client('next', [
            'continuation' => $token,
        ], $CLIENT_WEB);
    }
}

if ($commentsPageRaw === null) {
    $payload = [
        'videoId' => $video_id,
        'params'  => 'wAEB',
    ];
    if ($__authJar !== [] && function_exists('yt_innertube_cookie_post')) {
        $commentsPageRaw = yt_innertube_cookie_post('next', $payload, $__authJar);
    }
    if ($commentsPageRaw === null) {
        $commentsPageRaw = innertube_post_client('next', $payload, $CLIENT_WEB);
    }
}

if ($commentsPageRaw !== null) {
    $chr = _find_renderer($commentsPageRaw, 'commentsHeaderRenderer');
    if ($chr !== null) {
        $cText = '';
        foreach ($chr['countText']['runs'] ?? [] as $r) {
            $cText .= $r['text'] ?? '';
        }
        if ($cText === '') {
            $cText = $chr['countText']['simpleText'] ?? '';
        }
        if (preg_match('/(\d[\d,\.\s]*[KMB]?)/i', $cText, $m)) {
            $commentsCount    = trim($m[1]);
            $comments_enabled = true;
        }
    }

    // Authed continuation responses may omit the real count. Public (no-cookie)
    // continuations can return exact "N Comments" (e.g. 2,464,179).
    $needsExactCount = !preg_match('/\d/', (string)$commentsCount) || preg_match('/[KMB]/i', (string)$commentsCount);
    if ($needsExactCount && $token !== null) {
        $tryCountTokens = [$token];
        // Sort-menu continuations sometimes carry the exact total when the main one doesn't.
        foreach ($nextRaw['engagementPanels'] ?? [] as $panel) {
            $eps = $panel['engagementPanelSectionListRenderer'] ?? null;
            if (!is_array($eps) || ($eps['panelIdentifier'] ?? '') !== 'engagement-panel-comments-section') continue;
            foreach ($eps['header']['engagementPanelTitleHeaderRenderer']['menu']['sortFilterSubMenuRenderer']['subMenuItems'] ?? [] as $si) {
                $st = $si['serviceEndpoint']['continuationCommand']['token'] ?? null;
                if (is_string($st) && $st !== '' && !in_array($st, $tryCountTokens, true)) $tryCountTokens[] = $st;
            }
        }
        $tryCountTokens = array_slice($tryCountTokens, 0, 3);
        foreach ($tryCountTokens as $ctTok) {
            $pubBody = json_encode([
                'context' => ['client' => [
                    'clientName' => 'WEB',
                    'clientVersion' => (defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00'),
                    'hl' => 'en',
                    'gl' => 'US',
                ]],
                'continuation' => $ctTok,
            ], JSON_UNESCAPED_SLASHES);
            $chPub = curl_init('https://www.youtube.com/youtubei/v1/next?prettyPrint=false');
            curl_setopt_array($chPub, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $pubBody,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Origin: https://www.youtube.com',
                    'Referer: https://www.youtube.com/',
                    'X-YouTube-Client-Name: 1',
                    'X-YouTube-Client-Version: ' . (defined('INNERTUBE_CLIENT_VER') ? INNERTUBE_CLIENT_VER : '2.20260709.01.00'),
                ],
            ]);
            if (function_exists('_itube_ssl_opts')) _itube_ssl_opts($chPub);
            $pubOut = curl_exec($chPub);
            if (PHP_VERSION_ID < 80500) {
                @curl_close($chPub);
            }
            $pubComments = (is_string($pubOut) && $pubOut !== '') ? json_decode($pubOut, true) : null;
            if (!is_array($pubComments)) continue;
            $chr2 = _find_renderer($pubComments, 'commentsHeaderRenderer');
            if ($chr2 === null) continue;
            $cText2 = '';
            foreach ($chr2['countText']['runs'] ?? [] as $r) $cText2 .= $r['text'] ?? '';
            if ($cText2 === '') $cText2 = $chr2['countText']['simpleText'] ?? '';
            if (preg_match('/(\d[\d,\.\s]*[KMB]?)/i', $cText2, $m2)) {
                $commentsCount    = trim($m2[1]);
                $comments_enabled = true;
                if (!preg_match('/[KMB]/i', $commentsCount)) break; // exact (no suffix) — best possible
            }
        }
    }

    $payloadById = [];
    foreach ($commentsPageRaw['frameworkUpdates']['entityBatchUpdate']['mutations'] ?? [] as $mut) {
        $pl = $mut['payload']['commentEntityPayload'] ?? null;
        if ($pl === null) {
            continue;
        }
        $cid = (string)($pl['properties']['commentId'] ?? $pl['key'] ?? '');
        if ($cid !== '') {
            $payloadById[$cid] = $pl;
        }
    }

    $orderedIds = [];
    $parentOfVm = []; 
    $collectVm  = static function (array $data, array &$out, array &$parents, string $threadParent = '', int $depth = 0) use (&$collectVm): void {
        if ($depth > 35 || count($out) >= 80) {
            return;
        }
        foreach ($data as $k => $v) {
            if (!is_array($v)) {
                continue;
            }
            if ($k === 'commentThreadRenderer' && is_array($v)) {
                $rootId = (string)($v['comment']['commentRenderer']['commentId']
                    ?? $v['comment']['commentViewModel']['commentId']
                    ?? $v['comment']['commentViewModel']['commentViewModel']['commentId']
                    ?? $v['commentViewModel']['commentViewModel']['commentId']
                    ?? $v['commentViewModel']['commentId']
                    ?? '');
                if ($rootId !== '') {
                    $out[$rootId] = true;
                }
                $collectVm($v, $out, $parents, $rootId !== '' ? $rootId : $threadParent, $depth + 1);
                continue;
            }
            if ($k === 'commentViewModel') {
                $cid = '';
                if (!empty($v['commentId'])) {
                    $cid = (string)$v['commentId'];
                } elseif (!empty($v['commentViewModel']['commentId'])) {
                    $cid = (string)$v['commentViewModel']['commentId'];
                }
                if ($cid !== '') {
                    $out[$cid] = true;
                    if ($threadParent !== '' && $threadParent !== $cid) {
                        $parents[$cid] = $threadParent;
                    }
                }
                $collectVm($v, $out, $parents, $threadParent, $depth + 1);
                continue;
            }
            if ($k === 'commentRenderer' && is_array($v) && !empty($v['commentId'])) {
                $cid = (string)$v['commentId'];
                $out[$cid] = true;
                if ($threadParent !== '' && $threadParent !== $cid) {
                    $parents[$cid] = $threadParent;
                }
            }
            $collectVm($v, $out, $parents, $threadParent, $depth + 1);
        }
    };
    $collectVm($commentsPageRaw, $orderedIds, $parentOfVm);
    $orderedIds = array_keys($orderedIds);
    if (empty($orderedIds)) {
        $orderedIds = array_keys($payloadById);
    }

    $pushComment = static function (
        string $id,
        string $author,
        string $authorId,
        string $avatar,
        string $text,
        $likes,
        string $date,
        string $parentId = ''
    ) use (&$videoComments, &$comments_enabled): void {
        if ($id === '' && $text === '') {
            return;
        }
        if ($id === '') {
            $id = 'gen-' . substr(sha1($author . '|' . $text . '|' . $date), 0, 16);
        }
        foreach ($videoComments as $existing) {
            if (($existing['id'] ?? '') === $id) {
                return;
            }
        }
        $videoComments[] = [
            'id'         => $id,
            'author'     => $author,
            'authorId'   => $authorId,
            'authorUrl'  => $authorId !== '' ? '/channel/' . $authorId : '',
            'avatar'     => function_exists('default_avatar') ? default_avatar($avatar) : $avatar,
            'text'       => $text,
            'likes'      => $likes,
            'date'       => $date,
            'parentId'   => $parentId,
            'replyTo'    => '',
            'replyToUrl' => '',
        ];
        $comments_enabled = true;
    };

    foreach ($orderedIds as $cid) {
        $pl = $payloadById[$cid] ?? null;
        if ($pl === null) {
            continue;
        }

        $replyLevel = (int)($pl['properties']['replyLevel'] ?? 0);
        $parentId   = (string)(
            $pl['properties']['parentCommentId']
            ?? $pl['properties']['parentId']
            ?? $pl['properties']['replyToCommentId']
            ?? $parentOfVm[$cid]
            ?? ''
        );
        if ($replyLevel > 0 && $parentId === '') {
            $parentId = $parentOfVm[$cid] ?? '';
        }

        $authorId = (string)($pl['author']['channelId'] ?? '');
        $pushComment(
            $cid,
            (string)($pl['author']['displayName'] ?? ''),
            $authorId,
            (string)($pl['author']['avatarThumbnailUrl'] ?? ''),
            (string)($pl['properties']['content']['content'] ?? ''),
            $pl['toolbar']['likeCountNotliked'] ?? '0',
            (string)($pl['properties']['publishedTime'] ?? ''),
            $parentId
        );
        if (count($videoComments) >= 40) {
            break;
        }
    }

    if (count($videoComments) < 2) {
        $parseCr = static function (array $cr, string $parentId = '') use ($pushComment): void {
            $author = '';
            foreach ($cr['authorText']['runs'] ?? [] as $r) {
                $author .= $r['text'] ?? '';
            }
            if ($author === '') {
                $author = (string)($cr['authorText']['simpleText'] ?? '');
            }
            $authorId = (string)($cr['authorEndpoint']['browseEndpoint']['browseId'] ?? '');
            $avArr  = $cr['authorThumbnail']['thumbnails'] ?? [];
            $avatar = '';
            if (!empty($avArr) && is_array($avArr)) {
                usort($avArr, static fn($a, $b) => (int)($b['width'] ?? 0) - (int)($a['width'] ?? 0));
                $avatar = (string)($avArr[0]['url'] ?? '');
            }
            $text = '';
            foreach ($cr['contentText']['runs'] ?? [] as $r) {
                $text .= $r['text'] ?? '';
            }
            if ($text === '') {
                $text = (string)($cr['contentText']['simpleText'] ?? '');
            }
            $likeCountC = $cr['voteCount']['simpleText'] ?? ($cr['voteCount']['runs'][0]['text'] ?? '0');
            $dateStr    = (string)(
                $cr['publishedTimeText']['runs'][0]['text']
                ?? ($cr['publishedTimeText']['simpleText'] ?? '')
            );
            $cid = (string)($cr['commentId'] ?? '');
            $pushComment($cid, $author, $authorId, $avatar, $text, $likeCountC, $dateStr, $parentId);
        };

        $threads = [];
        $collectThreads = static function (array $data, array &$out, int $depth = 0) use (&$collectThreads): void {
            if ($depth > 30 || count($out) >= 40) {
                return;
            }
            foreach ($data as $k => $v) {
                if (!is_array($v)) {
                    continue;
                }
                if ($k === 'commentThreadRenderer') {
                    $out[] = $v;
                } else {
                    $collectThreads($v, $out, $depth + 1);
                }
            }
        };
        $collectThreads($commentsPageRaw, $threads);

        foreach ($threads as $thr) {
            $rootCr = $thr['comment']['commentRenderer'] ?? null;
            $rootId = '';
            if (is_array($rootCr)) {
                $rootId = (string)($rootCr['commentId'] ?? '');
                $parseCr($rootCr, '');
            }
            $replyContents = $thr['replies']['commentRepliesRenderer']['contents'] ?? [];
            if (is_array($replyContents)) {
                foreach ($replyContents as $rcItem) {
                    $rcr = $rcItem['commentRenderer'] ?? null;
                    if (is_array($rcr)) {
                        $parseCr($rcr, $rootId);
                    }
                }
            }
            if (count($videoComments) >= 40) {
                break;
            }
        }

        if (empty($videoComments)) {
            $commentsItems = [];
            _collect_comment_renderers($commentsPageRaw, $commentsItems);
            foreach ($commentsItems as $cr) {
                if (!is_array($cr)) {
                    continue;
                }
                $parseCr($cr, '');
                if (count($videoComments) >= 40) {
                    break;
                }
            }
        }
    }

    // в первой странице ответов нет, только continuation у каждой ветки
    $replyThreads = [];
    $findReplyThreads = static function (array $data, int $depth = 0) use (&$findReplyThreads, &$replyThreads): void {
        foreach ($data as $k => $v) {
            if (!is_array($v) || $depth > 30 || count($replyThreads) >= 5) {
                continue;
            }
            if ($k !== 'commentThreadRenderer') {
                $findReplyThreads($v, $depth + 1);
                continue;
            }
            $rootId = (string)($v['commentViewModel']['commentViewModel']['commentId']
                ?? $v['commentViewModel']['commentId']
                ?? $v['comment']['commentRenderer']['commentId']
                ?? '');
            $more  = _find_renderer($v['replies'] ?? [], 'continuationItemRenderer');
            $token = $more['continuationEndpoint']['continuationCommand']['token']
                ?? ($more['button']['buttonRenderer']['command']['continuationCommand']['token'] ?? null);
            if ($rootId !== '' && is_string($token)) {
                $replyThreads[$rootId] = $token;
            }
        }
    };
    $findReplyThreads($commentsPageRaw);

    foreach ($replyThreads as $rootId => $replyToken) {
        $rootId      = (string)$rootId;
        $repliesPage = null;
        if ($__authJar !== [] && function_exists('yt_innertube_cookie_post')) {
            $repliesPage = yt_innertube_cookie_post('next', ['continuation' => $replyToken], $__authJar);
        }
        if ($repliesPage === null) {
            $repliesPage = innertube_post_client('next', ['continuation' => $replyToken], $CLIENT_WEB);
        }
        foreach ($repliesPage['frameworkUpdates']['entityBatchUpdate']['mutations'] ?? [] as $mut) {
            $pl  = $mut['payload']['commentEntityPayload'] ?? null;
            $cid = (string)($pl['properties']['commentId'] ?? '');
            if ($cid === '' || $cid === $rootId) {
                continue;
            }
            $pushComment(
                $cid,
                (string)($pl['author']['displayName'] ?? ''),
                (string)($pl['author']['channelId'] ?? ''),
                (string)($pl['author']['avatarThumbnailUrl'] ?? ''),
                (string)($pl['properties']['content']['content'] ?? ''),
                $pl['toolbar']['likeCountNotliked'] ?? '0',
                (string)($pl['properties']['publishedTime'] ?? ''),
                $rootId
            );
        }
    }
}

$commentsCountInt = yt_parse_comment_count((string)$commentsCount);