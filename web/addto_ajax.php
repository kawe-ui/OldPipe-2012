<?php
// ═══════════════════════════════════════════════════════════════════════════════
//  addto_ajax.php — Watch Later, список плейлистов и «Add to» (протокол 2012)
// ═══════════════════════════════════════════════════════════════════════════════

require_once($_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php');

ob_start();

function addto_out(int $code, string $error = '', string $html = '', string $playlistId = ''): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/xml; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');

    $cdata = static fn(string $s): string => str_replace(']]>', ']]]]><![CDATA[>', $s);

    echo '<?xml version="1.0" encoding="utf-8"?><root><return_code>' . $code . '</return_code>'
       . ($error      !== '' ? '<error_message><![CDATA[' . $cdata($error) . ']]></error_message>' : '')
       . ($html       !== '' ? '<html_content><![CDATA[' . $cdata($html) . ']]></html_content>' : '')
       . ($playlistId !== '' ? '<playlist_id><![CDATA[' . $cdata($playlistId) . ']]></playlist_id>' : '')
       . '</root>';
    exit;
}

function addto_extract_playlist_id(array $data): string {
    if (!empty($data['playlistId']) && is_string($data['playlistId'])) {
        return $data['playlistId'];
    }
    foreach ($data as $v) {
        if (is_array($v)) {
            $found = addto_extract_playlist_id($v);
            if ($found !== '') {
                return $found;
            }
        }
    }
    return '';
}

function addto_render_playlist_items(array $playlists): string {
    $out = '';
    foreach ($playlists as $pl) {
        if (!is_array($pl)) continue;
        $id = trim((string)($pl['id'] ?? ''));
        if ($id === '' || $id === 'WL') continue;

        $title   = trim((string)($pl['title'] ?? $id));
        if ($title === '') $title = $id;

        $privacy = strtoupper(trim((string)($pl['privacy'] ?? 'PRIVATE')));
        $isPriv  = ($privacy === 'PRIVATE');
        $inPl    = !empty($pl['contains']) ? '1' : '0';

        $out .= '<li class="playlist-item" data-playlist-id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '">'
              . '<span class="yt-uix-button-menu-item"'
              . ' data-list-id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '"'
              . ' data-list-name="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"'
              . ' data-in-playlist="' . $inPl . '">'
              . '<span class="playlist-name">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</span>'
              . '<span class="playlist-spacer"></span>'
              . '<span class="privacy-icon private" title="Private" style="visibility:' . ($isPriv ? 'visible' : 'hidden') . '"></span>'
              . '<span class="addto-check"></span>'
              . '</span></li>';
    }
    return $out;
}

function addto_fetch_playlists_with_status(string $videoId): array {
    $list = function_exists('yt_get_addto_playlists') ? yt_get_addto_playlists($videoId) : [];
    if (!is_array($list) || $videoId === '' || !yt_valid_video_id($videoId)) {
        return is_array($list) ? $list : [];
    }

    // Дополнительно проверяем InnerTube get_add_to_playlist на наличие обоих вариантов поля
    $res = yt_innertube_authed('playlist/get_add_to_playlist', [
        'videoIds'          => [$videoId],
        'excludeWatchLater' => false,
    ]);
    if (!is_array($res)) {
        return $list;
    }

    $containsMap = [];
    $walk = static function ($node) use (&$walk, &$containsMap): void {
        if (!is_array($node)) return;
        if (isset($node['playlistAddToOptionRenderer']) && is_array($node['playlistAddToOptionRenderer'])) {
            $r   = $node['playlistAddToOptionRenderer'];
            $pid = (string)($r['playlistId'] ?? '');
            if ($pid !== '') {
                $flag = !empty($r['containsSelectedVideos'])
                     || !empty($r['containsSelectedVideo'])
                     || !empty($r['toggled']);
                $containsMap[$pid] = $flag;
            }
            return;
        }
        foreach ($node as $v) {
            $walk($v);
        }
    };
    $walk($res);

    foreach ($list as &$item) {
        $pid = (string)($item['id'] ?? '');
        if ($pid !== '' && array_key_exists($pid, $containsMap)) {
            $item['contains'] = !empty($item['contains']) || $containsMap[$pid];
        }
    }
    unset($item);

    return $list;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    addto_out(1, 'POST only');
}

if (!yt_session_token_valid($_POST['session_token'] ?? null)) {
    addto_out(1, 'Session expired. Please refresh the page and try again.');
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$ADDTO_SIGNIN = 'Sign in to add this to a playlist.';

// Получение списка плейлистов не требует обязательного video_ids
if (isset($_GET['action_get_playlists'])) {
    if (!yt_should_auth()) {
        addto_out(1, $ADDTO_SIGNIN);
    }
    $refVideoId = trim((string)($_POST['video_ids'] ?? $_POST['video_id'] ?? ''));
    if ($refVideoId !== '' && strpos($refVideoId, ',') !== false) {
        $parts = array_filter(array_map('trim', explode(',', $refVideoId)));
        $refVideoId = (string)(reset($parts) ?: '');
    }
    $playlists = addto_fetch_playlists_with_status($refVideoId);
    $html = addto_render_playlist_items($playlists);
    addto_out(0, '', $html);
}

$rawVideos = (string)($_POST['video_ids'] ?? $_POST['video_id'] ?? '');
$videoIds  = array_values(array_unique(array_filter(array_map('trim', explode(',', $rawVideos)))));
if (empty($videoIds)) {
    addto_out(1, 'No video specified.');
}
foreach ($videoIds as $v) {
    if (!yt_valid_video_id($v)) {
        addto_out(1, 'Invalid video id.');
    }
}

function addto_edit_playlist(string $playlistId, array $actions): bool {
    return yt_innertube_authed('browse/edit_playlist', [
        'playlistId' => $playlistId,
        'actions'    => $actions,
    ]) !== null;
}

if (isset($_GET['action_add_to_watch_later_list'])) {
    if (!yt_should_auth()) addto_out(1, $ADDTO_SIGNIN);
    $ok = addto_edit_playlist('WL', array_map(
        static fn(string $v) => ['action' => 'ACTION_ADD_VIDEO', 'addedVideoId' => $v],
        $videoIds
    ));
    $ok ? addto_out(0) : addto_out(1, 'Could not add to Watch Later.');
}

if (isset($_GET['action_delete_from_watch_later_list'])) {
    if (!yt_should_auth()) addto_out(1, $ADDTO_SIGNIN);
    $ok = addto_edit_playlist('WL', array_map(
        static fn(string $v) => ['action' => 'ACTION_REMOVE_VIDEO_BY_VIDEO_ID', 'removedVideoId' => $v],
        $videoIds
    ));
    $ok ? addto_out(0) : addto_out(1, 'Could not remove from Watch Later.');
}

$isAddPlaylist = isset($_GET['action_add_video']) || isset($_GET['action_add_to_playlist']);
$isDelPlaylist = isset($_GET['action_remove_video']) || isset($_GET['action_delete_from_playlist']);

if ($isAddPlaylist || $isDelPlaylist) {
    $playlistId = trim((string)($_POST['playlist_id'] ?? $_POST['list_id'] ?? ''));
    if (preg_match('/^(?:PL|LL|FL|OL|RD|UU|WL)[A-Za-z0-9_-]{0,64}$/', $playlistId) !== 1) {
        addto_out(1, 'Invalid playlist.');
    }
    if (!yt_should_auth()) {
        addto_out(1, $ADDTO_SIGNIN);
    }

    if ($playlistId === 'WL') {
        $ok = addto_edit_playlist('WL', array_map(
            static fn(string $v) => $isAddPlaylist
                ? ['action' => 'ACTION_ADD_VIDEO', 'addedVideoId' => $v]
                : ['action' => 'ACTION_REMOVE_VIDEO_BY_VIDEO_ID', 'removedVideoId' => $v],
            $videoIds
        ));
        $ok ? addto_out(0) : addto_out(1, 'Could not update Watch Later.');
    }

    $ok = addto_edit_playlist($playlistId, array_map(
        static fn(string $v) => $isAddPlaylist
            ? ['action' => 'ACTION_ADD_VIDEO', 'addedVideoId' => $v]
            : ['action' => 'ACTION_REMOVE_VIDEO_BY_VIDEO_ID', 'removedVideoId' => $v],
        $videoIds
    ));
    $ok ? addto_out(0) : addto_out(1, 'Could not update the playlist.');
}

if (isset($_GET['action_create_playlist'])) {
    if (!yt_should_auth()) {
        addto_out(1, $ADDTO_SIGNIN);
    }

    $title = trim((string)($_POST['new_playlist_name'] ?? ''));
    if ($title === '') {
        addto_out(1, 'Please enter a playlist name.');
    }
    if (mb_strlen($title) > 150) {
        addto_out(1, 'Playlist name is too long.');
    }

    $privacy = strtoupper(trim((string)($_POST['new_playlist_privacy'] ?? 'PRIVATE')));
    if (!in_array($privacy, ['PUBLIC', 'UNLISTED', 'PRIVATE'], true)) {
        $privacy = 'PRIVATE';
    }

    $result = yt_innertube_authed('playlist/create', [
        'title'         => $title,
        'privacyStatus' => $privacy,
        'videoIds'      => $videoIds,
    ]);
    $playlistId = is_array($result) ? addto_extract_playlist_id($result) : '';

    if ($playlistId === '') {
        addto_out(1, 'Could not create the playlist.');
    }

    addto_out(0, '', '', $playlistId);
}

if (isset($_GET['action_delete_from_liked'])) {
    if (!yt_should_auth()) {
        addto_out(1, $ADDTO_SIGNIN);
    }
    $ok = true;
    foreach ($videoIds as $v) {
        $ok = yt_action_rate($v, 'none') && $ok;
    }
    $ok ? addto_out(0) : addto_out(1, 'Could not remove from Liked videos.');
}

if (isset($_GET['action_delete_from_favorites'])) {
    addto_out(0);
}

addto_out(1, 'Unknown action.');