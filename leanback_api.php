<?php

declare(strict_types=1);

$root = $_SERVER['DOCUMENT_ROOT'] ?? __DIR__;
$sm = $root . '/api/servermain.php';
if (is_file($sm)) {
    require_once $sm;
} elseif (is_file(__DIR__ . '/api/servermain.php')) {
    require_once __DIR__ . '/api/servermain.php';
}

header('Access-Control-Allow-Origin: *');
header('Cache-Control: private, max-age=60');

function lb_text($node): string
{
    if (!is_array($node)) {
        return is_string($node) ? trim($node) : '';
    }
    if (!empty($node['simpleText'])) {
        return trim((string)$node['simpleText']);
    }
    if (!empty($node['runs']) && is_array($node['runs'])) {
        $o = '';
        foreach ($node['runs'] as $r) {
            $o .= $r['text'] ?? '';
        }
        return trim($o);
    }
    return '';
}

function lb_thumb(array $thumbs, string $vid = ''): string
{
    if ($thumbs !== []) {
        usort($thumbs, static fn($a, $b) => (int)($b['width'] ?? 0) <=> (int)($a['width'] ?? 0));
        $u = (string)($thumbs[0]['url'] ?? '');
        if ($u !== '') {
            if (str_starts_with($u, '//')) {
                $u = 'https:' . $u;
            }
            return $u;
        }
    }
    return $vid !== '' ? ('https://i.ytimg.com/vi/' . rawurlencode($vid) . '/hqdefault.jpg') : '';
}

function lb_video_from_renderer(array $vr): ?array
{
    $id = (string)($vr['videoId'] ?? '');
    if ($id === '' || !preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
        return null;
    }
    $title = lb_text($vr['title'] ?? []);
    if ($title === '') {
        return null;
    }
    $author = lb_text($vr['ownerText'] ?? ($vr['shortBylineText'] ?? ($vr['longBylineText'] ?? [])));
    $views = lb_text($vr['viewCountText'] ?? ($vr['shortViewCountText'] ?? []));
    $viewsNum = 0;
    if (preg_match('/([\d,\.]+)/', $views, $m)) {
        $viewsNum = (int)str_replace([',', '.', ' '], '', $m[1]);
    }
    $dur = lb_text($vr['lengthText'] ?? []);
    $durSec = 0;
    if ($dur !== '' && preg_match('/^(\d+):(\d+)$/', $dur, $m)) {
        $durSec = (int)$m[1] * 60 + (int)$m[2];
    } elseif ($dur !== '' && preg_match('/^(\d+):(\d+):(\d+)$/', $dur, $m)) {
        $durSec = (int)$m[1] * 3600 + (int)$m[2] * 60 + (int)$m[3];
    }
    if ($durSec <= 0) {
        foreach ($vr['thumbnailOverlays'] ?? [] as $ov) {
            $t = lb_text($ov['thumbnailOverlayTimeStatusRenderer']['text'] ?? []);
            if ($t !== '' && preg_match('/^(\d+):(\d+)$/', $t, $m)) {
                $durSec = (int)$m[1] * 60 + (int)$m[2];
                break;
            }
        }
    }
    return [
        'id' => $id,
        'title' => $title,
        'author' => $author,
        'views' => $views,
        'viewsNum' => $viewsNum,
        'duration' => $dur,
        'durationSec' => $durSec,
        'thumbnail' => lb_thumb($vr['thumbnail']['thumbnails'] ?? [], $id),
    ];
}

function lb_collect(array $root, int $limit = 40): array
{
    $out = [];
    $seen = [];
    $stack = [$root];
    $d = 0;
    while ($stack && count($out) < $limit && $d < 8000) {
        $node = array_pop($stack);
        $d++;
        if (!is_array($node)) {
            continue;
        }
        foreach (['videoRenderer', 'gridVideoRenderer', 'compactVideoRenderer', 'playlistVideoRenderer'] as $k) {
            if (isset($node[$k]) && is_array($node[$k])) {
                $v = lb_video_from_renderer($node[$k]);
                if ($v && empty($seen[$v['id']])) {
                    $seen[$v['id']] = true;
                    $out[] = $v;
                }
            }
        }
        foreach ($node as $v) {
            if (is_array($v)) {
                $stack[] = $v;
            }
        }
    }
    return $out;
}

function lb_innertube(string $endpoint, array $payload): ?array
{
    if (function_exists('innertube_post')) {
        $r = innertube_post($endpoint, $payload);
        return is_array($r) ? $r : null;
    }
    return null;
}

function lb_fetch_videos_for_list(string $listId, int $max = 25, int $start = 1): array
{
    $listId = trim($listId);
    $raw = null;

    if ($listId === '' || preg_match('/^LB(pop|tr)/i', $listId) || stripos($listId, 'most_popular') !== false
        || stripos($listId, 'STmost') !== false || $listId === 'popular') {
        $raw = lb_innertube('browse', ['browseId' => 'FEtrending']);
        if ($raw === null) {
            $raw = lb_innertube('browse', ['browseId' => 'FEwhat_to_watch']);
        }
    } elseif (preg_match('/^FL|^PL|^UU|^OL|^RD|^WL|^LL/i', $listId)) {
        $bid = str_starts_with($listId, 'VL') ? $listId : ('VL' . $listId);
        $raw = lb_innertube('browse', ['browseId' => $bid]);
    } elseif (preg_match('/^[A-Za-z0-9_-]{11}$/', $listId)) {
        $raw = lb_innertube('next', ['videoId' => $listId]);
    } else {
        $raw = lb_innertube('browse', ['browseId' => $listId]);
    }

    $videos = is_array($raw) ? lb_collect($raw, $max + $start + 5) : [];
    if ($start > 1) {
        $videos = array_slice($videos, $start - 1);
    }
    return array_slice($videos, 0, $max);
}

function lb_gdata_entry(array $v): array
{
    $id = $v['id'];
    $thumb = $v['thumbnail'] !== '' ? $v['thumbnail'] : ('https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg');
    $sec = (int)($v['durationSec'] ?? 0);
    return [
        'id' => ['$t' => 'tag:youtube.com,2008:video:' . $id],
        'title' => ['$t' => $v['title']],
        'author' => [['name' => ['$t' => $v['author'] !== '' ? $v['author'] : 'YouTube']]],
        'media$group' => [
            'media$title' => ['$t' => $v['title']],
            'media$thumbnail' => [
                ['url' => $thumb, 'height' => 360, 'width' => 480, 'time' => '00:00:00'],
                ['url' => 'https://i.ytimg.com/vi/' . $id . '/default.jpg', 'height' => 90, 'width' => 120, 'time' => '00:00:00'],
                ['url' => 'https://i.ytimg.com/vi/' . $id . '/mqdefault.jpg', 'height' => 180, 'width' => 320, 'time' => '00:00:00'],
                ['url' => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg', 'height' => 360, 'width' => 480, 'time' => '00:00:00'],
            ],
            'yt$duration' => ['seconds' => (string)max(1, $sec)],
            'yt$videoid' => ['$t' => $id],
            'media$player' => [['url' => '/watch?v=' . $id]],
        ],
        'yt$statistics' => ['viewCount' => (string)max(0, (int)($v['viewsNum'] ?? 0))],
        'link' => [
            ['rel' => 'alternate', 'type' => 'text/html', 'href' => '/watch?v=' . $id],
        ],
    ];
}

function lb_gdata_feed(array $videos, string $title = 'YouTube Feed'): array
{
    $entries = [];
    foreach ($videos as $v) {
        $entries[] = lb_gdata_entry($v);
    }
    return [
        'version' => '1.0',
        'encoding' => 'UTF-8',
        'feed' => [
            'xmlns' => 'http://www.w3.org/2005/Atom',
            'xmlns$media' => 'http://search.yahoo.com/mrss/',
            'xmlns$openSearch' => 'http://a9.com/-/spec/opensearch/1.1/',
            'xmlns$yt' => 'http://gdata.youtube.com/schemas/2007',
            'id' => ['$t' => 'http://gdata.youtube.com/feeds/api/videos'],
            'title' => ['$t' => $title],
            'openSearch$totalResults' => ['$t' => (string)count($entries)],
            'openSearch$startIndex' => ['$t' => '1'],
            'openSearch$itemsPerPage' => ['$t' => (string)count($entries)],
            'entry' => $entries,
        ],
    ];
}

function lb_out_json($data): void
{
    $alt = strtolower((string)($_GET['alt'] ?? 'json'));
    $cb = preg_replace('/[^A-Za-z0-9._]/', '', (string)($_GET['callback'] ?? ''));
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($alt === 'json-in-script' || $cb !== '') {
        header('Content-Type: application/javascript; charset=utf-8');
        $name = $cb !== '' ? $cb : 'callback';
        echo $name . '(' . $json . ');';
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    echo $json;
    exit;
}

$gdataPath = (string)($_GET['__gdata'] ?? '');
if ($gdataPath === '' && !empty($_SERVER['PATH_INFO'])) {
    $gdataPath = ltrim((string)$_SERVER['PATH_INFO'], '/');
}
$uri = (string)($_SERVER['REQUEST_URI'] ?? '');
if ($gdataPath === '' && preg_match('#/feeds/api/(.+)$#', $uri, $m)) {
    $gdataPath = $m[1];
    if (($q = strpos($gdataPath, '?')) !== false) {
        $gdataPath = substr($gdataPath, 0, $q);
    }
}

$max = max(1, min(50, (int)($_GET['max-results'] ?? 25)));
$start = max(1, (int)($_GET['start-index'] ?? 1));
$action = strtolower(trim((string)($_GET['action'] ?? '')));

if ($gdataPath !== '' && preg_match('#^playlists/([A-Za-z0-9_,.-]+)#', $gdataPath, $m)) {
    $listId = $m[1];
    if (str_contains($listId, ',')) {
        $listId = explode(',', $listId)[0];
    }
    $videos = lb_fetch_videos_for_list($listId, $max, $start);
    lb_out_json(lb_gdata_feed($videos, 'Playlist'));
}

if ($gdataPath !== '' && preg_match('#^standardfeeds/([A-Za-z0-9_]+)#', $gdataPath, $m)) {
    $feed = $m[1];
    $videos = lb_fetch_videos_for_list('popular', $max, $start);
    lb_out_json(lb_gdata_feed($videos, $feed));
}

if ($gdataPath !== '' && preg_match('#^videos(?:/([A-Za-z0-9_-]{11}))?#', $gdataPath, $m)) {
    if (!empty($m[1])) {
        $vid = $m[1];
        $meta = function_exists('yt_video_metadata') ? yt_video_metadata($vid) : null;
        $v = [
            'id' => $vid,
            'title' => is_array($meta) ? (string)($meta['title'] ?? $vid) : $vid,
            'author' => is_array($meta) ? (string)($meta['author'] ?? '') : '',
            'views' => '',
            'viewsNum' => is_array($meta) ? (int)($meta['viewCount'] ?? 0) : 0,
            'duration' => '',
            'durationSec' => is_array($meta) ? (int)($meta['lengthSeconds'] ?? 0) : 0,
            'thumbnail' => 'https://i.ytimg.com/vi/' . $vid . '/hqdefault.jpg',
        ];
        lb_out_json([
            'version' => '1.0',
            'encoding' => 'UTF-8',
            'entry' => lb_gdata_entry($v),
        ]);
    }
    $q = trim((string)($_GET['q'] ?? $_GET['vq'] ?? ''));
    if ($q !== '') {
        $raw = lb_innertube('search', ['query' => $q]);
        $videos = is_array($raw) ? lb_collect($raw, $max) : [];
        lb_out_json(lb_gdata_feed($videos, 'Search: ' . $q));
    }
    $videos = lb_fetch_videos_for_list('popular', $max, $start);
    lb_out_json(lb_gdata_feed($videos, 'Videos'));
}

if ($gdataPath !== '' && preg_match('#^users/#', $gdataPath)) {
    $videos = lb_fetch_videos_for_list('popular', $max, $start);
    lb_out_json(lb_gdata_feed($videos, 'User'));
}

if ($action === 'featured') {
    $sets = [];
    foreach (
        [
            ['id' => 'popular', 'title' => 'Most Popular', 'list' => 'popular'],
            ['id' => 'trending', 'title' => 'Trending', 'list' => 'popular'],
        ] as $s
    ) {
        $videos = lb_fetch_videos_for_list($s['list'], 12, 1);
        if ($videos === []) {
            continue;
        }
        $sets[] = [
            'id' => $s['id'],
            'title' => $s['title'],
            'video_count' => count($videos),
            'thumbnail' => $videos[0]['thumbnail'],
            'list_id' => $s['list'],
            'videos' => $videos,
        ];
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'sets' => $sets], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($gdataPath !== '') {
    $videos = lb_fetch_videos_for_list('popular', $max, $start);
    lb_out_json(lb_gdata_feed($videos, 'Feed'));
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true, 'service' => 'leanback_api', 'hint' => 'use /feeds/api/...']);