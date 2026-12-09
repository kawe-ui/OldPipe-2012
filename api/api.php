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
                        'mimeType' => $fmt['mimeType'],
                        'url'      => $fmt['url'],
                        'type'     => 'adaptive',
                        'itag'     => $fmt['itag'] ?? 0,
                    ];
                }
            }
        }

        if (!empty($playerRaw['streamingData']['formats'])) {
            foreach ($playerRaw['streamingData']['formats'] as $fmt) {
                if (empty($fmt['url'])) {
                    continue;
                }

                $itag    = $fmt['itag'] ?? 0;
                $quality = getQualityFromItag($itag);

                if ($quality !== null) {
                    $formats[] = [
                        'quality'  => $quality,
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
        if ($depth > 25 || count($out) >= 20) {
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
    // Рекурсивно ищет в миниатюре/оверлеях строку-таймкод (3:45, 1:02:33).
    function _find_duration_text(array $node, int $depth = 0): string
    {
        if ($depth > 14) {
            return '';
        }
        // Названия/описания не трогаем, чтобы не принять заголовок «1:30» за длительность.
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

            // Автор: byline → metadataRows → accessibility (без «views»)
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
            foreach ($rows as $ri => $row) {
                foreach ($row['metadataParts'] ?? [] as $part) {
                    $acc = '';
                    if (!empty($part['text']['accessibility']['accessibilityData']['label'])) {
                        $acc = trim((string)$part['text']['accessibility']['accessibilityData']['label']);
                    }
                    $txt = $acc !== '' ? $acc : _pick_text($part['text'] ?? []);
                    if ($txt === '') {
                        continue;
                    }
                    // первая строка metadata часто канал; «N views» — просмотры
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
            // иногда автор только в avatar/decorators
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

        // Таймкод: ищем «M:SS» / «H:MM:SS» в оверлеях и бейджах миниатюры (формат у YouTube меняется).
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

        return innertube_post($endpoint, $payload);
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

// Флаги со страницы /flags. Их можно использовать в шаблоне watch-страницы.
$showPlayerToggle = !flag('hide_player_toggle'); // показывать ссылку "Toggle player..."
$showAnnotationsBtn = !flag('hide_annotations_button'); // показывать кнопку "Annotations" в меню под видео
$showDislikes     = flag('show_dislikes');       // показывать дизлайки и полоску
$watchWide        = flag('wide_player');         // большой плеер по умолчанию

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

if ($playerRaw === null) {
    $playerRaw = innertube_post_client('player', [
        'videoId'        => $video_id,
        'racyCheckOk'    => true,
        'contentCheckOk' => true,
    ], $CLIENT_WEB);
    if ($playerRaw !== null) {
        $playerClientUsed = 'WEB';
    }
}

$playerMeta = innertube_post_client('player', [
    'videoId'        => $video_id,
    'racyCheckOk'    => true,
    'contentCheckOk' => true,
], $CLIENT_WEB);

$videoDetails  = [];
$microformat   = [];
$streamingData = [];
$playStatus    = '';

if ($playerRaw !== null || $playerMeta !== null) {
    $srcPlayer = $playerRaw ?? $playerMeta;
    $srcMeta   = $playerMeta ?? $playerRaw;

    // Статус берём "лучший" из двух клиентов: если хоть один сказал OK - видео живое.
    $statusRaw  = (string)($playerRaw['playabilityStatus']['status']  ?? '');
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
}

$hasDetails = !empty($videoDetails['videoId']) || !empty($videoDetails['title']);
$hasStreams = !empty($streamingData['formats'])
    || !empty($streamingData['adaptiveFormats'])
    || !empty($streamingData['hlsManifestUrl']);

// Предварительно запрашиваем /next - он нужен и для проверки существования видео, и дальше для страницы.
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

// Редирект на watch_404 ТОЛЬКО если видео реально удалено / не существует.
// Если есть данные о видео или потоки - видео существует (возрастное ограничение,
// запрет встраивания, LOGIN_REQUIRED/бот-проверка и т.п. - это НЕ удалённое видео).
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

$videoLength       = (int)($videoDetails['lengthSeconds'] ?? 0);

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

// Правки владельца из watch_inlineedit_ajax.php (название, описание, теги, категория).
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

// ═══════════════════════════════════════════════════════════════════════════════
//  ПЛЕЙЛИСТ (?list=...&index=N) — всё берём из InnerTube, ничего не угадываем.
//    1) next  {videoId, playlistId, playlistIndex}  → панель playlist.playlist
//       (title, totalVideos, currentIndex, contents[] — окно вокруг текущего видео)
//    2) browse VL<id> (+ continuation)              → полный список и точный счётчик
//  Поддерживаются старые (playlistVideoRenderer / playlistHeaderRenderer)
//  и новые (lockupViewModel / pageHeaderRenderer) формы ответа.
// ═══════════════════════════════════════════════════════════════════════════════
// watch.php подключает ytactions.inc.php ПОСЛЕ api.php — поэтому здесь авторизованный
// InnerTube раньше был недоступен. Подключаем сами (require_once — повторно не загрузится).
if (!function_exists('yt_innertube_authed') && !empty($_SERVER['DOCUMENT_ROOT'])
    && is_file($_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php')) {
    try { require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php'; } catch (Throwable $e) { error_log('[playlist] ytactions load failed: ' . $e->getMessage()); }
}

if (!function_exists('yt_pl_text')) {
    /** simpleText | runs[] | {content} | string → string */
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

    /** «72 videos» / «1,234 videos» / «1 video» / «72 видео» → число (0, если не похоже) */
    function yt_pl_count_from_text(string $s): int
    {
        if (preg_match('/(\d[\d,.\x{00A0}\x{202F} ]*)\s*(?:videos?|видео|відео)\b/iu', $s, $m)) {
            // «7.5K videos» не считаем точным числом
            if (preg_match('/\d\s*[KMkм]\s*(?:videos?|видео|відео)/iu', $s)) {
                return 0;
            }
            return (int)preg_replace('/\D/', '', $m[1]);
        }
        return 0;
    }

    /** Найти панель плейлиста в ответе /next (разные клиенты — разные пути) */
    function yt_pl_find_panel($node, int $depth = 0): ?array
    {
        if (!is_array($node) || $depth > 12) { return null; }
        if (isset($node['playlist']['playlist']) && is_array($node['playlist']['playlist'])
            && (isset($node['playlist']['playlist']['contents']) || isset($node['playlist']['playlist']['title']))) {
            return $node['playlist']['playlist'];
        }
        if (isset($node['playlistPanelRenderer']) && is_array($node['playlistPanelRenderer'])) {
            return $node['playlistPanelRenderer'];
        }
        foreach ($node as $k => $v) {
            if ($k === 'counterpart') { continue; }
            if (is_array($v)) {
                $f = yt_pl_find_panel($v, $depth + 1);
                if ($f !== null) { return $f; }
            }
        }
        return null;
    }

    /**
     * Разбор любого ответа next/browse в единую структуру.
     * $ctx: 'next' | 'browse'. Для 'next' берём только панель плейлиста
     * (иначе в items попадут «похожие видео»).
     */
    function yt_pl_parse(array $root, string $ctx): array
    {
        $r = [
            'items' => [], 'title' => '', 'total' => 0,
            'current' => 0, 'continuation' => null, 'owner' => '',
        ];
        $pos = 0;

        // ── targeted: панель плейлиста в /next ────────────────────────────────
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

        // ── targeted: шапка/метаданные в /browse ─────────────────────────────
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

        // ── generic walk ────────────────────────────────────────────────────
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
                return; // counterpart (альтернативная версия того же ролика) не трогаем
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

            // новая форма (browse): lockupViewModel с видео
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

            // continuation-токен следующей страницы (последний найденный в ответе)
            if (isset($node['continuationItemRenderer']['continuationEndpoint']['continuationCommand']['token'])) {
                $r['continuation'] = (string)$node['continuationItemRenderer']['continuationEndpoint']['continuationCommand']['token'];
                return;
            }

            // счётчик видео в старых/новых шапках и сайдбаре
            if ($r['total'] <= 0 && $ctx === 'browse') {
                foreach (['numVideosText', 'videoCountText'] as $k) {
                    if (!empty($node[$k])) {
                        $n = yt_pl_count_from_text(yt_pl_text($node[$k]));
                        if ($n > 0) {
                            $r['total'] = $n;
                        }
                    }
                }
                if (isset($node['stats']) && is_array($node['stats'])) {         // playlistSidebarPrimaryInfoRenderer
                    foreach ($node['stats'] as $st) {
                        $n = yt_pl_count_from_text(yt_pl_text($st));
                        if ($n > 0) {
                            $r['total'] = $n;
                            break;
                        }
                    }
                }
                if (isset($node['metadataParts']) && is_array($node['metadataParts'])) { // pageHeaderViewModel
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
            // только элементы панели — иначе в список попадут «похожие видео»
            if (is_array($panel) && isset($panel['contents']) && is_array($panel['contents'])) {
                $walk($panel['contents'], true);
            }
        } else {
            $walk($root, false);
        }

        // tileRenderer (TV-клиент) и общий запасной сбор videoId — только для /browse,
        // где на странице плейлиста нет «похожих» (на /next так делать нельзя)
        if ($ctx === 'browse' && $r['items'] === []) {
            $seen = [];
            $gen = static function ($n) use (&$gen, &$seen, &$r): void {
                if (!is_array($n)) { return; }
                $vid = ''; $t = '';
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
                    // тот же ролик встретился снова (например «Play all») — дополним пустое название
                    if ($t !== '' && $r['items'][$seen[$vid]]['title'] === '') { $r['items'][$seen[$vid]]['title'] = $t; }
                } elseif ($vid !== '' && preg_match('/^[A-Za-z0-9_-]{11}$/', $vid)) {
                    $seen[$vid] = count($r['items']);
                    $r['items'][] = [
                        'id' => $vid, 'title' => $t,
                        'author' => yt_pl_text($n['shortBylineText'] ?? ''),
                        'position' => count($r['items']) + 1, 'selected' => false,
                    ];
                }
                foreach ($n as $k => $v) {
                    if ($k === 'counterpart') { continue; }
                    if (is_array($v)) { $gen($v); }
                }
            };
            $gen($root);
        }
        if ($ctx === 'browse') {
            // в browse «inPanel» не нужен — повторно пройдём без ограничения
            // (walk для browse не фильтрует по панели, см. условие ctx==='next' выше)
        }
        return $r;
    }

    /** Трассировка попыток (видна в ?pldebug=1 и в HTML-комментарии страницы) */
    function yt_pl_trace(string $msg): void
    {
        $GLOBALS['__yt_pl_trace'][] = $msg;
    }

    /**
     * Прямой запрос к InnerTube без внешних хелперов — известное поведение
     * (прокси/SSL-опции подхватываются, если функции есть).
     */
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
        if (function_exists('yt_curl_ssl_opts'))   { yt_curl_ssl_opts($ch); }
        if (function_exists('yt_curl_proxy_opts')) { yt_curl_proxy_opts($ch); }
        $res  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err  = $res === false ? curl_error($ch) : '';
        // curl_close() не нужен с PHP 8.0 (deprecated в 8.5): хэндл освобождается сам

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

    /**
     * Запрос с цепочкой источников. Для каждого ответа вызывается $accept(array): bool —
     * если ответ «пустой» для плейлиста, пробуем следующий источник, а не останавливаемся
     * на первом непустом JSON (раньше любой HTTP-200 без списка считался успехом).
     */
    function yt_pl_request(string $endpoint, array $payload, array $webClient, ?array $tvClient, ?string &$usedClient = null, ?callable $accept = null): ?array
    {
        $usedClient = null;
        $first = null;
        $ok = static function (?array $r) use ($accept): bool {
            if (!is_array($r)) { return false; }
            return $accept === null ? true : (bool)$accept($r);
        };
        $try = static function (string $label, callable $fn) use (&$usedClient, &$first, $ok): ?array {
            try { $r = $fn(); } catch (Throwable $e) { yt_pl_trace("  {$label}: exception " . $e->getMessage()); return null; }
            if (!is_array($r)) { yt_pl_trace("  {$label}: null"); return null; }
            if ($first === null) { $first = [$label, $r]; }
            if ($ok($r)) { $usedClient = $label; yt_pl_trace("  {$label}: usable"); return $r; }
            yt_pl_trace("  {$label}: JSON без нужных данных");
            return null;
        };

        // 0) авторизованный запрос — нужен для private/WL/LL, а для публичных обходит отказ анониму
        if (function_exists('yt_should_auth') && yt_should_auth() && function_exists('yt_innertube_authed')) {
            $r = $try('authed', static function () use ($endpoint, $payload) {
                $x = yt_innertube_authed($endpoint, $payload);
                if ($x === null && function_exists('yt_innertube_last_error')) {
                    $e = yt_innertube_last_error();
                    if ($e) { yt_pl_trace("  authed {$endpoint} error: HTTP " . ($e['http'] ?? '?') . ' ' . mb_substr((string)($e['body'] ?? ''), 0, 160)); }
                }
                return $x;
            });
            if ($r !== null) { return $r; }
        }
        // 1) прямой curl как WEB
        $r = $try('curl-WEB', static fn() => yt_pl_curl($endpoint, $payload, 'WEB', (string)($webClient['clientVersion'] ?? '2.20260709.01.00')));
        if ($r !== null) { return $r; }
        // 2) существующий хелпер проекта (WEB)
        $r = $try('helper-WEB', static fn() => innertube_post_client($endpoint, $payload, $webClient));
        if ($r !== null) { return $r; }
        // 3) TVHTML5
        if (!empty($tvClient)) {
            $r = $try('curl-TV', static fn() => yt_pl_curl($endpoint, $payload, 'TVHTML5', (string)($tvClient['clientVersion'] ?? '7.20250312.15.00')));
            if ($r !== null) { return $r; }
            $r = $try('helper-TV', static fn() => innertube_post_client($endpoint, $payload, $tvClient));
            if ($r !== null) { return $r; }
        }
        // 4) дефолтный innertube_post
        if (function_exists('innertube_post')) {
            $r = $try('innertube_post', static fn() => innertube_post($endpoint, $payload));
            if ($r !== null) { return $r; }
        }
        // ничего «подходящего» — отдаём первый полученный JSON (для парсера/дебага), либо null
        if ($first !== null) { $usedClient = $first[0] . '(no-data)'; return $first[1]; }
        return null;
    }
}

$plId         = trim((string)($_GET['list'] ?? ''));
$plIndexParam = max(0, (int)($_GET['index'] ?? 1) - 1);
if ($plId !== '' && preg_match('/^[A-Za-z0-9_-]{2,128}$/', $plId)) {
    $GLOBALS['__yt_pl_trace'] = [];
    $plDbg    = [];
    $plItems  = [];
    $plTitle  = '';
    $plTotal  = 0;
    $plCurrent = 0;
    $plMaxItems = 500;   // потолок, чтобы не уйти в бесконечную подгрузку

    // 1) /next — панель плейлиста вокруг текущего видео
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
        $plDbg[]   = "next: items=" . count($plItems) . " total={$plTotal} current={$plCurrent} title=" . ($plTitle !== '' ? 'yes' : 'no');
    }

    // 2) /browse VL<id> — точный счётчик и полный список, если next не дал всего нужного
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
                // при continuation нумерация идёт заново — продолжаем сквозную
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
            $plTotal = $bTotal;                 // browse — авторитетный счётчик
        }
        // полный список из browse лучше окна из next
        if (count($browseItems) > count($plItems)) {
            $plItems = $browseItems;
        }
    }

    // 3) текущая позиция и выделение «Now playing»
    $hasSel = false;
    foreach ($plItems as $it) {
        if (!empty($it['selected'])) { $hasSel = true; break; }
    }
    if (!$hasSel) {
        // сначала по ?index=, потом по videoId
        $target = null;
        foreach ($plItems as $k => $it) {
            if ($it['position'] === $plIndexParam + 1 && $it['id'] === $video_id) { $target = $k; break; }
        }
        if ($target === null) {
            foreach ($plItems as $k => $it) {
                if ($it['id'] === $video_id) { $target = $k; break; }
            }
        }
        if ($target !== null) {
            $plItems[$target]['selected'] = true;
        }
    }
    foreach ($plItems as $it) {
        if (!empty($it['selected'])) { $plCurrent = (int)$it['position']; break; }
    }
    if ($plCurrent <= 0) {
        $plCurrent = $plIndexParam + 1;
    }

    $plCount = max($plTotal, count($plItems), $plCurrent);

    // Короткая запись в error_log, если список так и не получен — видно в логе PHP
    if ($plItems === []) {
        error_log('[playlist] no items for list=' . $plId . ' v=' . $video_id . ' | ' . implode(' | ', array_map('trim', $GLOBALS['__yt_pl_trace'] ?? [])));
    }
    $GLOBALS['watchPlaylistDebug'] = [
        'list' => $plId, 'video' => $video_id, 'items' => count($plItems), 'total' => $plTotal,
        'authed' => (function_exists('yt_should_auth') && yt_should_auth()) ? 'yes' : 'no',
        'trace' => $GLOBALS['__yt_pl_trace'] ?? [], 'summary' => $plDbg,
    ];

    // Fallback: простой /next+/browse без фильтров yt_pl_request (иначе часто 0 items → «1 / 0»)
    if ($plItems === []) {
        $fbNext = function_exists('innertube_post')
            ? innertube_post('next', [
                'videoId' => $video_id,
                'playlistId' => $plId,
                'playlistIndex' => $plIndexParam,
            ])
            : null;
        if (is_array($fbNext)) {
            $stack = [$fbNext];
            $d = 0;
            $seen = [];
            while ($stack && count($plItems) < 200 && $d < 5000) {
                $node = array_pop($stack);
                $d++;
                if (!is_array($node)) continue;
                $vr = $node['playlistPanelVideoRenderer']
                    ?? $node['playlistVideoRenderer']
                    ?? null;
                if (is_array($vr)) {
                    $vid = (string)($vr['videoId'] ?? '');
                    if ($vid !== '' && empty($seen[$vid]) && preg_match('/^[A-Za-z0-9_-]{11}$/', $vid)) {
                        $seen[$vid] = true;
                        $title = '';
                        if (!empty($vr['title']['simpleText'])) {
                            $title = (string)$vr['title']['simpleText'];
                        } elseif (!empty($vr['title']['runs'])) {
                            foreach ($vr['title']['runs'] as $run) {
                                $title .= $run['text'] ?? '';
                            }
                        }
                        $author = '';
                        foreach (['shortBylineText', 'longBylineText', 'ownerText'] as $f) {
                            if (!empty($vr[$f]['runs'][0]['text'])) {
                                $author = (string)$vr[$f]['runs'][0]['text'];
                                break;
                            }
                            if (!empty($vr[$f]['simpleText'])) {
                                $author = (string)$vr[$f]['simpleText'];
                                break;
                            }
                        }
                        $pos = (int)($vr['index']['simpleText'] ?? 0);
                        if ($pos <= 0) {
                            $pos = count($plItems) + 1;
                        }
                        $plItems[] = [
                            'id' => $vid,
                            'title' => trim($title) !== '' ? trim($title) : $vid,
                            'author' => $author,
                            'position' => $pos,
                            'selected' => ($vid === $video_id),
                        ];
                    }
                }
                // title from panel
                if ($plTitle === '' && isset($node['playlistPanelRenderer']['title'])) {
                    $pt = $node['playlistPanelRenderer']['title'];
                    if (is_string($pt)) {
                        $plTitle = $pt;
                    } elseif (is_array($pt)) {
                        $plTitle = (string)($pt['simpleText'] ?? '');
                        if ($plTitle === '' && !empty($pt['runs'])) {
                            foreach ($pt['runs'] as $run) {
                                $plTitle .= $run['text'] ?? '';
                            }
                        }
                    }
                }
                if ($plTotal <= 0 && isset($node['playlistPanelRenderer']['totalVideos'])) {
                    $plTotal = (int)$node['playlistPanelRenderer']['totalVideos'];
                }
                foreach ($node as $v) {
                    if (is_array($v)) {
                        $stack[] = $v;
                    }
                }
            }
        }

        // browse VL + list id
        if (count($plItems) < 5) {
            $bid = (strpos($plId, 'VL') === 0) ? $plId : ('VL' . $plId);
            $fbBrowse = function_exists('innertube_post')
                ? innertube_post('browse', ['browseId' => $bid])
                : null;
            if (is_array($fbBrowse)) {
                $stack = [$fbBrowse];
                $d = 0;
                $seen = [];
                foreach ($plItems as $it) {
                    $seen[$it['id']] = true;
                }
                $browseItems = [];
                while ($stack && count($browseItems) < 300 && $d < 6000) {
                    $node = array_pop($stack);
                    $d++;
                    if (!is_array($node)) continue;
                    $vr = $node['playlistVideoRenderer'] ?? $node['playlistPanelVideoRenderer'] ?? null;
                    if (is_array($vr)) {
                        $vid = (string)($vr['videoId'] ?? '');
                        if ($vid !== '' && empty($seen[$vid]) && preg_match('/^[A-Za-z0-9_-]{11}$/', $vid)) {
                            $seen[$vid] = true;
                            $title = '';
                            if (!empty($vr['title']['runs'])) {
                                foreach ($vr['title']['runs'] as $run) {
                                    $title .= $run['text'] ?? '';
                                }
                            } elseif (!empty($vr['title']['simpleText'])) {
                                $title = (string)$vr['title']['simpleText'];
                            }
                            $author = '';
                            foreach (['shortBylineText', 'longBylineText'] as $f) {
                                if (!empty($vr[$f]['runs'][0]['text'])) {
                                    $author = (string)$vr[$f]['runs'][0]['text'];
                                    break;
                                }
                            }
                            $browseItems[] = [
                                'id' => $vid,
                                'title' => trim($title) !== '' ? trim($title) : $vid,
                                'author' => $author,
                                'position' => count($browseItems) + 1,
                                'selected' => ($vid === $video_id),
                            ];
                        }
                    }
                    if ($plTitle === '') {
                        $meta = $node['playlistMetadataRenderer']['title'] ?? null;
                        if (is_string($meta) && $meta !== '') {
                            $plTitle = $meta;
                        }
                    }
                    if ($plTotal <= 0) {
                        foreach (['numVideosText', 'videoCountText'] as $k) {
                            if (!empty($node['playlistHeaderRenderer'][$k])) {
                                $txt = $node['playlistHeaderRenderer'][$k]['simpleText']
                                    ?? (($node['playlistHeaderRenderer'][$k]['runs'][0]['text'] ?? '') ?: '');
                                if (preg_match('/([\d,\.]+)/', (string)$txt, $m)) {
                                    $plTotal = (int)str_replace([',', '.'], '', $m[1]);
                                }
                            }
                        }
                    }
                    foreach ($node as $v) {
                        if (is_array($v)) {
                            $stack[] = $v;
                        }
                    }
                }
                if (count($browseItems) > count($plItems)) {
                    $plItems = $browseItems;
                }
            }
        }

        // mark selected + recount
        $hasSel = false;
        foreach ($plItems as $it) {
            if (!empty($it['selected'])) {
                $hasSel = true;
                break;
            }
        }
        if (!$hasSel) {
            foreach ($plItems as $k => $it) {
                if ($it['id'] === $video_id) {
                    $plItems[$k]['selected'] = true;
                    $plCurrent = (int)$it['position'];
                    $hasSel = true;
                    break;
                }
            }
        }
        if ($plCurrent <= 0) {
            $plCurrent = $plIndexParam + 1;
        }
        if ($plTotal < count($plItems)) {
            $plTotal = count($plItems);
        }
        $plCount = max($plTotal, count($plItems), $plCurrent);
        if ($plTitle === '') {
            $plTitle = 'Playlist';
        }
    }

    // гарантируем count >= 1 при наличии list=
    if ($plCount <= 0) {
        $plCount = max(1, count($plItems), $plCurrent, $plIndexParam + 1);
    }
    if ($plCurrent <= 0) {
        $plCurrent = 1;
    }
    // если items пусты — хотя бы текущее видео, чтобы не было серой «…»
    if ($plItems === []) {
        $plItems = [[
            'id' => $video_id,
            'title' => (string)($videoTitle ?? $video_id),
            'author' => (string)($videoAuthor ?? ''),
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

    // ?pldebug=1 — что именно вернул InnerTube; ?pldebug=raw — ещё и кусок JSON
    if (isset($_GET['pldebug'])) {
        header('Content-Type: text/plain; charset=utf-8');
        echo "plId={$plId}\nvideo={$video_id}\n";
        echo "items=" . count($plItems) . "\ntotal(InnerTube)={$plTotal}\ncount(shown)={$plCount}\n";
        echo "title={$plTitle}\nindex={$plCurrent}\n\n";
        echo "authed=" . $GLOBALS['watchPlaylistDebug']['authed'] . "\n";
        echo implode("\n", $plDbg) . "\n\n";
        echo "--- trace ---\n" . implode("\n", $GLOBALS['__yt_pl_trace'] ?? []) . "\n\n";
        if (is_array($nextPl)) {
            echo "next top-level keys: " . implode(',', array_keys($nextPl)) . "\n";
            $pn = $nextPl['contents']['twoColumnWatchNextResults']['playlist']['playlist'] ?? null;
            echo "next playlist.playlist: " . (is_array($pn) ? 'present, keys=' . implode(',', array_keys($pn)) : 'ABSENT') . "\n";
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

$streamFormats        = extractAllVideoFormats($playerRaw ?? $playerMeta ?? []);
$highestQualityFormat = !empty($streamFormats) ? $streamFormats[0] : null;

if (empty($streamFormats) && !empty(($playerRaw ?? $playerMeta)['streamingData']['hlsManifestUrl'])) {
    $streamFormats[] = [
        'quality'  => 'HLS Live',
        'url'      => ($playerRaw ?? $playerMeta)['streamingData']['hlsManifestUrl'],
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
                $videoDate = ltrim($ds, 'Published on ');
            }
        }

        $sldVM = _find_renderer($vpir, 'segmentedLikeDislikeButtonViewModel');
        if ($sldVM !== null) {
            $lbvm = _find_renderer($sldVM, 'likeButtonViewModel');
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

        if ($likeCountExact === null) {
            $lbvm2 = _find_renderer($vpir, 'likeButtonViewModel');
            if ($lbvm2 !== null) {
                $ent2 = is_array($lbvm2['likeCountEntity'] ?? null) ? $lbvm2['likeCountEntity'] : [];
                $likeCandidates = [
                    $ent2['expandedLikeCountIfIndifferent']['content'] ?? null,
                    $ent2['likeCountIfIndifferent']['content'] ?? null,
                    $ent2['likeCountIfLiked']['content'] ?? null,
                ];

                foreach ($likeCandidates as $candidate) {
                    $parsedCount = _parse_exact_vote_count($candidate);
                    if ($parsedCount !== null) {
                        $likeCountExact = $parsedCount;
                        break;
                    }
                }
            }
        }
    }

    if (($videoDescription === null || $videoDescription === '')) {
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
        $cText = $ch['countText']['runs'][0]['text']
            ?? $ch['countText']['simpleText']
            ?? '';
        if ($cText !== '') {
            $commentsCount    = $cText;
            $comments_enabled = true;
        }
    }

    $continuationItem = _find_renderer($nextRaw, 'continuationItemRenderer');
    if ($continuationItem !== null) {
        $commentsContinuationToken = $continuationItem['continuationEndpoint']['continuationCommand']['token']
            ?? ($continuationItem['button']['buttonRenderer']['command']['continuationCommand']['token'] ?? null);
    }

    $secondary = $nextRaw['contents']['twoColumnWatchNextResults']['secondaryResults']['secondaryResults']['results'] ?? [];
    // Отладка: /watch?v=ID&relateddebug=1 - показывает сырые данные первых related и найденный таймкод.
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

    // Всегда добираем из всего /next (не только secondary) — иначе часто 4–6 роликов.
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

// Точные просмотры related («8,312,456», а не «8.3M»).
// 1) пакетный запрос из servermain (с кэшем); 2) добор тех, что не пришли, через TV/WEB клиенты.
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

    // Таймкод для тех related, у которых его не оказалось в /next: берём lengthSeconds из /player (с кэшем).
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
}

// Автор для related, у которых парсер не нашёл название канала: берём videoDetails.author из /player (с кэшем).
if (!empty($relatedVideos)) {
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
$dislikesInt = _parse_exact_vote_count($__ratings['dislikes'] ?? null);

if ($likeCountExact !== null && $ratingsLikesInt !== null) {
    $likesInt = max($likeCountExact, $ratingsLikesInt);
} else {
    $likesInt = $ratingsLikesInt ?? $likeCountExact;
}

if ($rawViews === 0 && !empty($__ratings['viewCount'])) {
    $rawViews  = (int)$__ratings['viewCount'];
    $viewCount = number_format($rawViews, 0, '.', ',');
}

// userVideoRating выставляет watch.php через yt_get_video_rating / файловый кэш.
// Сессионный fallback здесь конфликтовал с кэшем и сбрасывал кнопку после F5.

$likeCount = $likesInt !== null
    ? number_format($likesInt, 0, '.', ',')
    : null;
$dislikeCount = $dislikesInt !== null
    ? number_format($dislikesInt, 0, '.', ',')
    : null;

if ($likesInt !== null && $dislikesInt !== null) {
    $totalVotes = (float)$likesInt + (float)$dislikesInt;
    if ($totalVotes > 0.0) {
        $likePercent = round(((float)$likesInt / $totalVotes) * 100, 2);
        $dislikePercent = round(100 - $likePercent, 2);
    } else {
        $likePercent = 0;
        $dislikePercent = 0;
    }
} else {
    $likePercent = 0;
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

// Страница НЕ ждёт сеть: берём потоки из кэша (даже устаревшего). Если кэш не свежий,
// обновляем его уже после отправки страницы - к моменту запроса видео он обычно готов.
$localStreams = null;
if (function_exists('innertube_peek_streams')) {
    $localStreams = innertube_peek_streams($video_id);
    if (function_exists('innertube_streams_fresh') && !innertube_streams_fresh($video_id)
        && function_exists('fastcgi_finish_request')) {
        register_shutdown_function(static function () use ($video_id): void {
            if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
                @session_write_close();
            }
            @fastcgi_finish_request();
            ignore_user_abort(true);
            @set_time_limit(60);
            try {
                innertube_get_streams($video_id);
            } catch (Throwable $e) {
            }
        });
    }
} elseif (function_exists('innertube_get_streams')) {
    $localStreams = innertube_get_streams($video_id);
}
$playerQualityMap = function_exists('yt_quality_map') ? yt_quality_map($localStreams) : [];

// Фолбэк: если локальные потоки не получены (yt-dlp / ANDROID / IOS / TV упали),
// собираем карту из форматов, которые уже вернул /player (itag 18, 22 и т.п.),
// чтобы fmt_list и url_encoded_fmt_stream_map не оставались пустыми.
if (empty($playerQualityMap) && !empty($streamFormats)) {
    $itagSize = [
        18 => [640, 360],  22 => [1280, 720], 37 => [1920, 1080],
        34 => [640, 360],  35 => [854, 480],  43 => [640, 360],
        44 => [854, 480],  45 => [1280, 720], 46 => [1920, 1080],
    ];
    foreach ($streamFormats as $sf) {
        $it = (int)($sf['itag'] ?? 0);
        // Только готовые muxed: video-only itag без ffmpeg отдать нельзя, плеер выбрал бы их и получил другое качество.
        if ($it <= 0 || !isset($itagSize[$it]) || ($sf['type'] ?? '') === 'hls' || ($sf['type'] ?? '') === 'adaptive') {
            continue;
        }
        $hh = (int)str_replace('p', '', (string)($sf['quality'] ?? '0'));
        if ($hh <= 0) {
            continue;
        }
        $playerQualityMap[$it] = [
            'native'  => true,
            'height'  => $hh,
            'width'   => $itagSize[$it][0] ?? (int)round($hh * 16 / 9),
            'mime'    => (string)($sf['mimeType'] ?? 'video/mp4'),
            'quality' => $hh . 'p',
        ];
    }
}

// Adaptive (video-only) качества отдаются только через склейку ffmpeg в get_video.php.
// Без ffmpeg их нельзя показывать плееру - он выберет их и получит ошибку.
// Adaptive-качества (720p/1080p через склейку ffmpeg) включаются ТОЛЬКО явно:
//   define('PLAYER_ENABLE_ADAPTIVE', true);  в includes/config.inc.php
// По умолчанию отдаём только готовые muxed-потоки: они стабильно перематываются
// и не вешают плеер при смене качества в настройках.
$hasFfmpeg = defined('FFMPEG_BIN') && FFMPEG_BIN !== ''
    && defined('PLAYER_ENABLE_ADAPTIVE') && PLAYER_ENABLE_ADAPTIVE;
if (!$hasFfmpeg) {
    $playerQualityMap = array_filter($playerQualityMap, static fn(array $q): bool => !array_key_exists('native', $q) || !empty($q['native']));
}

// Порядок: готовые muxed (native) раньше adaptive, внутри - лучшее качество не выше 720p, затем остальные.
if (!empty($playerQualityMap)) {
    uasort($playerQualityMap, static function (array $x, array $y): int {
        $nx = !empty($x['native']) ? 1 : 0;
        $ny = !empty($y['native']) ? 1 : 0;
        if ($nx !== $ny) {
            return $ny <=> $nx;
        }
        $px = $x['height'] <= 720 ? 1 : 0;
        $py = $y['height'] <= 720 ? 1 : 0;
        if ($px !== $py) {
            return $py <=> $px;
        }
        return $y['height'] <=> $x['height'];
    });
}

// Старый плеер ждёт имена качества YouTube (small/medium/large/hd720...), а не «360p».
$ytQualityName = static function (int $h): string {
    if ($h >= 2160) return 'hd2160';
    if ($h >= 1440) return 'hd1440';
    if ($h >= 1080) return 'hd1080';
    if ($h >= 720)  return 'hd720';
    if ($h >= 480)  return 'large';
    if ($h >= 360)  return 'medium';
    if ($h >= 240)  return 'small';
    return 'tiny';
};

$playerFmtListParts   = [];
$playerStreamMapParts = [];
$HTTP_Host_Full       = $HTTP_Host_Full ?? (
    (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
);
$HTTP_Host = $HTTP_Host ?? ($_SERVER['HTTP_HOST'] ?? 'localhost');

$seenQualityNames = [];
foreach ($playerQualityMap as $itag => $q) {
    $w = $q['width'] ?: 640;
    $h = $q['height'] ?: 360;
    $qn = $ytQualityName((int)$h);
    if (isset($seenQualityNames[$qn])) {
        continue; // плеер хранит один формат на имя качества
    }
    $seenQualityNames[$qn] = true;
    $playerFmtListParts[] = "{$itag}/{$w}x{$h}/9/0/115";

    // type обязан содержать codecs, иначе canPlayType() в плеере отклоняет формат.
    $mime = (string)($q['mime'] ?? 'video/mp4');
    if (stripos($mime, 'codecs') === false) {
        $mime = 'video/mp4; codecs="avc1.64001F, mp4a.40.2"';
    }

    $localUrl = $HTTP_Host_Full . '/get_video.php?video_id=' . urlencode($video_id) . '&itag=' . $itag . '&h=' . (int)$h;
    $playerStreamMapParts[] = 'itag=' . $itag
        . '&url=' . urlencode($localUrl)
        . '&type=' . urlencode($mime)
        . '&quality=' . $qn
        . '&fallback_host=' . urlencode($HTTP_Host);
}
$playerFmtList   = implode(',', $playerFmtListParts);
$playerStreamMap = implode(',', $playerStreamMapParts);

if (isset($_GET['playerdebug'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo "localStreams: " . ($localStreams === null ? 'NULL (потоки не получены)' : 'ok') . "\n";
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
    ]);
}
$playerRvs = implode(',', $playerRvsParts);

$playerFlashVars = [
    'video_id'                   => $video_id,
    'vid'                        => $video_id,
    'title'                      => $videoTitle ?? '',
    'length_seconds'             => $videoLength,
    'keywords'                   => $videoTags,
    'fmt_list'                   => $playerFmtList,
    'url_encoded_fmt_stream_map' => $playerStreamMap,
    'rvs'                        => $playerRvs,
    'ttsurl'                     => '/timedtext',
    'allow_embed'                => 1,
    'allow_ratings'              => 1,
    'live_playback'              => $videoisLive ? 1 : 0,
    'vq'                         => flag_player_vq(),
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
    'iv_read_url'                => $HTTP_Host_Full . '/annotations_iv/read2.php?video_id=' . $video_id,
    'iv3_module'                 => $HTTP_Host_Full . '/yts/swfbin/modules/2012_iv3_module-vfl7CyC10.swf',
    'iv_storage_server'          => $HTTP_Host_Full . '/annotations_iv/',
    'cc3_module'                 => '/yts/swfbin/modules/2012_subtitles3_module-vflX-PxNh.swf',
    'showpopout'                 => 1,
    'pltype'                     => 'contentugc',
    'plid'                       => 'AATQJdc1-gxnOCVY',
    'timestamp'                  => time(),
    'referrer'                   => $HTTP_Host_Full . '/watch?v=' . $video_id,
    'sdetail'                    => 'p:/watch/' . $video_id,
    'sourceid'                   => 'y',
    'watermark'                  => '',
    't'                          => 'vjVQa1PpcFPTXpgY6mYDGHvfyt_a_bp1XtYr2eqEPNU=',
];
// Флаг show_annotations: если выключен, не передаём плееру параметры аннотаций,
// и кнопка аннотаций в самом плеере полностью пропадает. Включили флаг - она возвращается.
if (!flag('show_annotations')) {
    foreach (['iv_load_policy', 'iv_read_url', 'iv3_module', 'iv_storage_server'] as $__ivKey) {
        unset($playerFlashVars[$__ivKey]);
    }
}
$playerSwfUrl      = '/yts/swfbin/2012lplayer_localhost_patched.swf';
$playerFlashVarsQS = http_build_query($playerFlashVars, '', '&');

// Используем HTML5 по умолчанию и не включаем Flash даже по параметру ?flash=1.
// На современных браузерах Flash отсутствует, а CSP сайта запрещает object/embed.
$useFlashPlayer = false;

// Размер плеера: берём размер лучшего доступного качества, иначе дефолт
// 640x360 (16:9), как в классическом плеере. Считаем ДО сборки
// $ytPlayerConfig, т.к. в оригинальном 2012-м формате width/height были
// полями верхнего уровня конфига, по которым yt.player.update() сам
// выставлял размер контейнера #watch-player.
$__bestQ      = null;
if (!empty($playerQualityMap) && is_array($playerQualityMap)) {
    $__bestKey = array_key_first($playerQualityMap);   // key() может вернуть null -> deprecated
    $__bestQ   = ($__bestKey !== null) ? ($playerQualityMap[$__bestKey] ?? null) : null;
}
$playerBoxW   = (int)($__bestQ['width']  ?? 0) ?: 640;
$playerBoxH   = (int)($__bestQ['height'] ?? 0) ?: 360;

$ytPlayerConfig = [
    'width'       => $playerBoxW,
    'height'      => $playerBoxH,
    'assets' => [
        'css_actions' => '/yts/cssbin/www-player-actions-vflB-Vjb3.css',
        'html'        => '/html5_player_template',
        'css'         => $toggled ? '/yts/cssbin/www-player-vflwl1JvU.css' : '/yts/cssbin/www-player-vflF70GRK.css',
        'js'          => $toggled ? '/yts/jsbin/html5player-en_US-vflhZC-Jn.js' : '/yts/jsbin/html5player-vflfWlguy.js',
    ],
    // Не передаём SWF URL: HTML5-плееру он не нужен, а CSP запрещает Flash.
    'args'        => $playerFlashVars,
    'html5'       => true,
    'disable'     => ['flash' => true],
];

$swfEmbedHtml = '<embed type="application/x-shockwave-flash" src="' . $playerSwfUrl . '" id="movie_player"'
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

$__authJar = array();
if (function_exists('yt_auth_jar')) {
    $__authJar = yt_auth_jar();
}
if ($__authJar === array() and !empty($_SESSION['yt_cookie_jar']) and is_array($_SESSION['yt_cookie_jar'])) {
    $__authJar = $_SESSION['yt_cookie_jar'];
}

if (!function_exists('yt_comments_token_from')) {
    function yt_comments_token_from(array $data): ?string
    {
        $stack = array($data);
        $depth = 0;
        while ($stack and $depth < 4000) {
            $node = array_pop($stack);
            $depth++;
            if (!is_array($node)) {
                continue;
            }
            $sid = '';
            if (!empty($node['sectionIdentifier']) and is_string($node['sectionIdentifier'])) {
                $sid = $node['sectionIdentifier'];
            }
            if ($sid !== '' and strpos($sid, 'comment') !== false) {
                foreach ($node['contents'] ?? array() as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $t = $c['continuationItemRenderer']['continuationEndpoint']['continuationCommand']['token'] ?? null;
                    if (is_string($t) and $t !== '') {
                        return $t;
                    }
                }
            }
            $t2 = $node['continuationItemRenderer']['continuationEndpoint']['continuationCommand']['token'] ?? null;
            if (is_string($t2) and $t2 !== '' and $sid !== '' and strpos($sid, 'comment') !== false) {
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

$token = null;
if (!empty($commentsContinuationToken) and is_string($commentsContinuationToken)) {
    $token = $commentsContinuationToken;
}

if ($token === null and isset($nextRaw) and is_array($nextRaw)) {
    $token = yt_comments_token_from($nextRaw);
}

if ($token !== null) {
    if ($__authJar !== array() and function_exists('yt_innertube_cookie_post')) {
        $commentsPageRaw = yt_innertube_cookie_post('next', array('continuation' => $token), $__authJar);
    }
    if ($commentsPageRaw === null) {
        $commentsPageRaw = innertube_post_client('next', array(
            'continuation' => $token,
        ), $CLIENT_WEB);
    }
}

if ($commentsPageRaw === null) {
    $payload = array(
        'videoId' => $video_id,
        'params'  => 'wAEB',
    );
    if ($__authJar !== array() and function_exists('yt_innertube_cookie_post')) {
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
        if (preg_match('/[\d][\d,\.\s]*/', $cText, $m)) {
            $commentsCount    = trim($m[0]);
            $comments_enabled = true;
        }
    }

    $payloadById = [];
    foreach ($commentsPageRaw['frameworkUpdates']['entityBatchUpdate']['mutations'] ?? [] as $mut) {
        $pl = $mut['payload']['commentEntityPayload'] ?? null;
        if ($pl === null) {
            continue;
        }
        $cid = $pl['properties']['commentId'] ?? '';
        if ($cid !== '') {
            $payloadById[$cid] = $pl;
        }
    }

    $orderedIds = [];
    $collectVm  = static function (array $data, array &$out, int $depth = 0) use (&$collectVm): void {
        if ($depth > 30 || count($out) >= 40) {
            return;
        }
        foreach ($data as $k => $v) {
            if (!is_array($v)) {
                continue;
            }
            if ($k === 'commentViewModel' && !empty($v['commentId'])) {
                $out[$v['commentId']] = true;
            } elseif ($k === 'commentViewModel' && !empty($v['commentViewModel']['commentId'])) {
                $out[$v['commentViewModel']['commentId']] = true;
            } else {
                $collectVm($v, $out, $depth + 1);
            }
        }
    };
    $collectVm($commentsPageRaw, $orderedIds);
    $orderedIds = array_keys($orderedIds);
    if (empty($orderedIds)) {
        $orderedIds = array_keys($payloadById);
    }

    foreach ($orderedIds as $cid) {
        $pl = $payloadById[$cid] ?? null;
        if ($pl === null) {
            continue;
        }
        if ((int)($pl['properties']['replyLevel'] ?? 0) > 0) {
            continue;
        }

        $authorId = $pl['author']['channelId'] ?? '';
        $videoComments[] = [
            'id'         => $cid,
            'author'     => $pl['author']['displayName'] ?? '',
            'authorId'   => $authorId,
            'authorUrl'  => $authorId ? '/channel/' . $authorId : '',
            'avatar'     => function_exists('default_avatar')
                ? default_avatar($pl['author']['avatarThumbnailUrl'] ?? '')
                : ($pl['author']['avatarThumbnailUrl'] ?? ''),
            'text'       => $pl['properties']['content']['content'] ?? '',
            'likes'      => $pl['toolbar']['likeCountNotliked'] ?? '0',
            'date'       => $pl['properties']['publishedTime'] ?? '',
            'replyTo'    => '',
            'replyToUrl' => '',
        ];
        $comments_enabled = true;
        if (count($videoComments) >= 20) {
            break;
        }
    }

    if (empty($videoComments)) {
        $commentsItems = [];
        _collect_comment_renderers($commentsPageRaw, $commentsItems);

        foreach ($commentsItems as $cr) {
            $author = '';
            foreach ($cr['authorText']['runs'] ?? [] as $r) {
                $author .= $r['text'] ?? '';
            }
            if ($author === '') {
                $author = $cr['authorText']['simpleText'] ?? '';
            }

            $authorId = $cr['authorEndpoint']['browseEndpoint']['browseId'] ?? '';

            $avArr  = $cr['authorThumbnail']['thumbnails'] ?? [];
            $avatar = '';
            if (!empty($avArr)) {
                usort($avArr, static fn($a, $b) => (int)($b['width'] ?? 0) - (int)($a['width'] ?? 0));
                $avatar = $avArr[0]['url'] ?? '';
            }

            $text = '';
            foreach ($cr['contentText']['runs'] ?? [] as $r) {
                $text .= $r['text'] ?? '';
            }
            if ($text === '') {
                $text = $cr['contentText']['simpleText'] ?? '';
            }

            $likeCountC = $cr['voteCount']['simpleText'] ?? '0';
            $dateStr    = $cr['publishedTimeText']['runs'][0]['text']
                ?? ($cr['publishedTimeText']['simpleText'] ?? '');

            $videoComments[] = [
                'id'         => $cr['commentId'] ?? '',
                'author'     => $author,
                'authorId'   => $authorId,
                'authorUrl'  => $authorId ? '/channel/' . $authorId : '',
                'avatar'     => function_exists('default_avatar') ? default_avatar($avatar) : $avatar,
                'text'       => $text,
                'likes'      => $likeCountC,
                'date'       => $dateStr,
                'replyTo'    => '',
                'replyToUrl' => '',
            ];
            $comments_enabled = true;
            if (count($videoComments) >= 20) {
                break;
            }
        }
    }
}

$commentsCountInt = 0;
$ccStr = strtoupper(str_replace([',', ' ', '.'], ['', '', '.'], (string)$commentsCount));
if (preg_match('/^([\d.]+)([KMB]?)$/', $ccStr, $ccm)) {
    $ccMult = ['' => 1, 'K' => 1000, 'M' => 1000000, 'B' => 1000000000][$ccm[2]] ?? 1;
    $commentsCountInt = (int)round((float)$ccm[1] * $ccMult);
}