<?php
/**
 * playlist_ajax.php — плейлисты (протокол www-core / 2012)
 *
 * Фронт может слать сюда вместо (или вместе с) addto_ajax:
 *   POST /playlist_ajax?action_add_video=1
 *        &video_id=ID  | video_ids=ID,ID
 *        &playlist_id=PL…|WL|LL|FL…
 *        body: session_token
 *
 *   POST /playlist_ajax?action_remove_video=1
 *        &video_id=ID|&set_video_id=…  &playlist_id=…
 *
 *   POST /playlist_ajax?action_create_playlist=1
 *        body: n|new_playlist_name, p|new_playlist_privacy, video_ids, session_token
 *
 *   POST /playlist_ajax?action_delete_playlist=1
 *        &playlist_id=…
 *
 * Ответ: XML <root><return_code>0|1</return_code>…</root>
 * (как addto_ajax) либо JSON result — смотря по Accept/legacy.
 */

ob_start();

require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php';

function pl_out(int $code, string $error = '', string $html = '', string $playlistId = '', array $extra = [], int $http = 0): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($http > 0 ? $http : ($code === 0 ? 200 : 400));
    header('Content-Type: text/xml; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');

    $cdata = static fn(string $s): string => str_replace(']]>', ']]]]><![CDATA[>', $s);

    $extraXml = '';
    foreach ($extra as $k => $v) {
        $k = preg_replace('/[^a-z0-9_]/i', '', (string)$k);
        if ($k === '') continue;
        $extraXml .= '<' . $k . '><![CDATA[' . $cdata((string)$v) . ']]></' . $k . '>';
    }

    echo '<?xml version="1.0" encoding="utf-8"?><root><return_code>' . $code . '</return_code>'
       . ($error      !== '' ? '<error_message><![CDATA[' . $cdata($error) . ']]></error_message>' : '')
       . ($html       !== '' ? '<html_content><![CDATA[' . $cdata($html) . ']]></html_content>' : '')
       . ($playlistId !== '' ? '<playlist_id><![CDATA[' . $cdata($playlistId) . ']]></playlist_id>' : '')
       . $extraXml
       . '</root>';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET, POST');
    pl_out(1, 'Method not allowed', '', '', [], 405);
}

// Изменяющие действия — только POST (иначе их можно вызвать <img src=...> с чужого сайта).
// GET разрешён лишь для чтения.
$reqEarly = array_merge($_GET, $_POST);
$readOnly = isset($reqEarly['action_get_playlists'])
    || isset($reqEarly['action_get_addto_playlists'])
    || isset($reqEarly['action_get_playlist_bar']);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' && !$readOnly) {
    header('Allow: POST');
    pl_out(1, 'POST required.', '', '', [], 405);
}

// CSRF: для POST обязателен (hash_equals внутри yt_session_token_valid); GET — только чтение
$token = $_POST['session_token'] ?? ($_GET['session_token'] ?? null);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!function_exists('yt_session_token_valid') || !yt_session_token_valid(is_string($token) ? $token : null)) {
        pl_out(1, 'Session expired. Please refresh the page and try again.', '', '', [], 403);
    }
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$req = array_merge($_GET, $_POST);

// video id(s)
$videoIds = [];
if (!empty($req['video_ids'])) {
    $videoIds = array_values(array_filter(array_map('trim', explode(',', (string)$req['video_ids']))));
} elseif (!empty($req['video_id'])) {
    $videoIds = [trim((string)$req['video_id'])];
}
foreach ($videoIds as $v) {
    if (!yt_valid_video_id($v)) {
        pl_out(1, 'Invalid video id.');
    }
}

$playlistId = trim((string)($req['playlist_id'] ?? $req['list'] ?? ''));

function pl_edit(string $playlistId, array $actions): bool {
    return yt_innertube_authed('browse/edit_playlist', [
        'playlistId' => $playlistId,
        'actions'    => $actions,
    ]) !== null;
}

// ─── реальный список плейлистов пользователя (для панели Add to) ─────────────
// playlist_ajax.php раньше рассчитывал на функции yt_get_addto_playlists()/
// yt_video_in_watch_later(), которых нигде не было — отсюда всегда только
// фоллбэк «Favorites». Эндпоинт playlist/get_add_to_playlist — тот самый,
// которым сам youtube.com заполняет эту панель (структура ответа подтверждена
// парсером youtubei.js: playlistId, title, privacy, containsSelectedVideos).
if (!function_exists('_yt_addto_walk_options')) {
    function _yt_addto_walk_options($node, callable $onOption): void {
        if (!is_array($node)) return;
        if (isset($node['playlistAddToOptionRenderer']) && is_array($node['playlistAddToOptionRenderer'])) {
            $onOption($node['playlistAddToOptionRenderer']);
            return; // внутрь уже найденного renderer'а не спускаемся
        }
        foreach ($node as $v) _yt_addto_walk_options($v, $onOption);
    }
}

if (!function_exists('yt_get_addto_playlists')) {
    /** @return array<int, array{id:string, title:string, privacy:string, contains:bool}> */
    function yt_get_addto_playlists(string $videoId): array {
        if (!yt_valid_video_id($videoId)) return [];

        $result = yt_innertube_authed('playlist/get_add_to_playlist', [
            'videoIds'          => [$videoId],
            'excludeWatchLater' => true, // WL рисуется отдельной строкой сверху
        ]);
        if (!is_array($result)) return [];

        $out = [];
        _yt_addto_walk_options($result, function (array $r) use (&$out) {
            $pid = (string)($r['playlistId'] ?? '');
            if ($pid === '' || $pid === 'WL') return;
            $title = $r['title']['simpleText']
                ?? ($r['title']['runs'][0]['text'] ?? $pid);
            $out[] = [
                'id'       => $pid,
                'title'    => (string)$title,
                'privacy'  => strtoupper((string)($r['privacy'] ?? 'PRIVATE')),
                'contains' => ($r['containsSelectedVideos'] ?? '') === 'ALL',
            ];
        });
        return $out;
    }
}

if (!function_exists('yt_video_in_watch_later')) {
    function yt_video_in_watch_later(string $videoId): bool {
        if (!yt_valid_video_id($videoId)) return false;
        $result = yt_innertube_authed('playlist/get_add_to_playlist', ['videoIds' => [$videoId]]);
        if (!is_array($result)) return false;

        $found = false;
        _yt_addto_walk_options($result, function (array $r) use (&$found) {
            if (($r['playlistId'] ?? '') === 'WL') {
                $found = ($r['containsSelectedVideos'] ?? '') === 'ALL';
            }
        });
        return $found;
    }
}

function pl_valid_list_id(string $id): bool {
    if ($id === '' || strlen($id) > 128) return false;
    return (bool)preg_match('/^[A-Za-z0-9_-]+$/', $id);
}

$SIGNIN = 'Sign in to manage playlists.';

if (isset($req['action_add_video']) || isset($req['action_add_to_playlist'])) {
    if (!yt_should_auth()) pl_out(1, $SIGNIN, '', '', [], 401);
    if ($playlistId === '' || !pl_valid_list_id($playlistId)) pl_out(1, 'Invalid playlist.');
    if (empty($videoIds)) pl_out(1, 'No video specified.');

    if ($playlistId === 'LL') {
        $ok = true;
        foreach ($videoIds as $v) {
            $res = yt_innertube_authed('like/like', ['target' => ['videoId' => $v]]);
            if ($res === null) { $ok = false; break; }
        }
    } else {
        $ok = pl_edit($playlistId, array_map(
            static fn(string $v) => ['action' => 'ACTION_ADD_VIDEO', 'addedVideoId' => $v],
            $videoIds
        ));
    }
    $ok ? pl_out(0, '', '', $playlistId) : pl_out(1, 'Could not add to playlist.');
}

if (isset($req['action_remove_video']) || isset($req['action_delete_from_playlist'])) {
    if (!yt_should_auth()) pl_out(1, $SIGNIN, '', '', [], 401);
    if ($playlistId === '' || !pl_valid_list_id($playlistId)) pl_out(1, 'Invalid playlist.');
    if (empty($videoIds)) pl_out(1, 'No video specified.');

    if ($playlistId === 'LL') {
        $ok = true;
        foreach ($videoIds as $v) {
            $res = yt_innertube_authed('like/removelike', ['target' => ['videoId' => $v]]);
            if ($res === null) { $ok = false; break; }
        }
    } else {
        $ok = pl_edit($playlistId, array_map(
            static fn(string $v) => ['action' => 'ACTION_REMOVE_VIDEO_BY_VIDEO_ID', 'removedVideoId' => $v],
            $videoIds
        ));
    }
    $ok ? pl_out(0) : pl_out(1, 'Could not remove from playlist.');
}

// ─── Watch Later shortcuts ───────────────────────────────────────────────────
if (isset($req['action_add_to_watch_later_list']) || isset($req['action_watch_later'])) {
    if (!yt_should_auth()) pl_out(1, $SIGNIN, '', '', [], 401);
    if (empty($videoIds)) pl_out(1, 'No video specified.');
    $ok = pl_edit('WL', array_map(
        static fn(string $v) => ['action' => 'ACTION_ADD_VIDEO', 'addedVideoId' => $v],
        $videoIds
    ));
    $ok ? pl_out(0) : pl_out(1, 'Could not add to Watch Later.');
}

if (isset($req['action_delete_from_watch_later_list'])) {
    if (!yt_should_auth()) pl_out(1, $SIGNIN, '', '', [], 401);
    if (empty($videoIds)) pl_out(1, 'No video specified.');
    $ok = pl_edit('WL', array_map(
        static fn(string $v) => ['action' => 'ACTION_REMOVE_VIDEO_BY_VIDEO_ID', 'removedVideoId' => $v],
        $videoIds
    ));
    $ok ? pl_out(0) : pl_out(1, 'Could not remove from Watch Later.');
}

// ─── create playlist ─────────────────────────────────────────────────────────
if (isset($req['action_create_playlist'])) {
    if (!yt_should_auth()) pl_out(1, $SIGNIN, '', '', [], 401);

    $title = trim((string)($req['new_playlist_name'] ?? $req['n'] ?? $req['name'] ?? ''));
    if ($title === '') pl_out(1, 'Please enter a playlist name.');
    if (mb_strlen($title) > 150) pl_out(1, 'Playlist name is too long.');

    $privacy = strtoupper(trim((string)($req['new_playlist_privacy'] ?? $req['p'] ?? $req['privacy'] ?? 'PRIVATE')));
    if (!in_array($privacy, ['PUBLIC', 'UNLISTED', 'PRIVATE'], true)) {
        $privacy = 'PRIVATE';
    }

    $result = yt_innertube_authed('playlist/create', [
        'title'         => $title,
        'privacyStatus' => $privacy,
        'videoIds'      => $videoIds,
    ]);
    $newId = is_array($result) ? (string)($result['playlistId'] ?? '') : '';

    $newId === ''
        ? pl_out(1, 'Could not create the playlist.')
        : pl_out(0, '', '', $newId, ['result' => $newId]);
}

// ─── delete playlist ─────────────────────────────────────────────────────────
if (isset($req['action_delete_playlist'])) {
    if (!yt_should_auth()) pl_out(1, $SIGNIN, '', '', [], 401);
    if ($playlistId === '' || !pl_valid_list_id($playlistId) || $playlistId === 'WL') {
        pl_out(1, 'Invalid playlist.');
    }
    $ok = yt_innertube_authed('playlist/delete', ['playlistId' => $playlistId]) !== null;
    $ok ? pl_out(0) : pl_out(1, 'Could not delete the playlist.');
}


// ─── заметка к добавленному видео ────────────────────────────────────────────
// В InnerTube нет эндпоинта для заметок к элементам плейлиста (в оригинале 2012 они хранились
// на стороне YouTube), поэтому честно отвечаем ошибкой — меню покажет панель ошибки,
// а не «Unknown action». Если захотите хранить заметки у себя — сохраняйте их здесь.
if (isset($req['action_add_note'])) {
    if (!yt_should_auth()) pl_out(1, $SIGNIN, '', '', [], 401);
    pl_out(1, 'Notes are not supported.');
}

// ─── список плейлистов для меню Add to (быстрый AJAX) ────────────────────────
if (isset($req['action_get_playlists']) || isset($req['action_get_addto_playlists'])) {
    if (!yt_should_auth()) pl_out(1, $SIGNIN, '', '', [], 401);

    $vid = $videoIds[0] ?? trim((string)($req['v'] ?? $req['video_id'] ?? ''));
    $list = function_exists('yt_get_addto_playlists') ? yt_get_addto_playlists($vid) : [];

    // HTML-фрагмент для <ul id="addto-playlist-list"> — разметка как в оригинальном меню Add to (2012):
    //   <li class="playlist-item"><span class="yt-uix-button-menu-item" data-list-id data-list-name data-in-playlist>
    //     [<span class="private-icon">]  <span class="playlist-name">…</span>  [<span class="playlist-count">(N)</span>]
    // Замок — спрайтовый .private-icon из www-core (www-refresh-vflMaphyY.png, -85px -144px), свой рисунок не нужен.
    // Клик по строке = add, повторный клик по уже добавленной = remove (состояние — в data-in-playlist).
    $row = static function (string $id, string $title, string $priv, bool $contains, $cnt): string {
        $pid    = htmlspecialchars($id, ENT_QUOTES);
        $ptitle = htmlspecialchars($title, ENT_QUOTES);
        $lock   = ($priv === 'PRIVATE' || $priv === 'UNLISTED')
            ? '<span class="private-icon" title="' . ($priv === 'UNLISTED' ? 'Unlisted' : 'Private') . '"></span>'
            : '';
        $count  = ($cnt !== null && $cnt !== '') ? '<span class="playlist-count">(' . (int)$cnt . ')</span>' : '';
        return '<li class="playlist-item" data-playlist-id="' . $pid . '">'
            . '<span class="yt-uix-button-menu-item" onclick=";return false;" data-list-id="' . $pid
            . '" data-list-name="' . $ptitle . '" data-in-playlist="' . ($contains ? '1' : '0') . '">'
            . $lock
            . '<span class="playlist-name">' . $ptitle . '</span>'
            . $count
            . '</span></li>';
    };

    $items = '';
    foreach ($list as $pl) {
        $items .= $row(
            (string)$pl['id'],
            (string)$pl['title'],
            strtoupper((string)($pl['privacy'] ?? 'PRIVATE')),
            !empty($pl['contains']),
            $pl['count'] ?? null
        );
    }
    if ($items === '') {
        // Фоллбэк Favorites
        $items = $row('FL', 'Favorites', 'PRIVATE', false, null);
    }
    pl_out(0, '', $items);
}

// ─── данные для playlist bar на watch-странице ───────────────────────────────
// Вызывается после добавления видео через меню «Add to»: бар должен появиться
// с содержимым плейлиста, как в оригинале 2012. Ответ: <playlist_title>, <playlist_count>,
// <playlist_index>, <items_json> (JSON-массив {id,title,author,position,selected}).
//   POST /playlist_ajax?action_get_playlist_bar=1
//        playlist_id=…  video_id=ТЕКУЩЕЕ  [video_title=… video_author=…]  [ensure=0|1]  session_token
// ensure=1 (по умолчанию) — гарантирует, что текущее видео есть в списке даже если
// YouTube ещё отдаёт кэш без только что добавленного ролика; ensure=0 — для «удалили из списка».
if (isset($req['action_get_playlist_bar'])) {
    if ($playlistId === '' || !pl_valid_list_id($playlistId)) pl_out(1, 'Invalid playlist.');
    $barVideo = $videoIds[0] ?? '';

    require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/playlist.inc.php';

    $ensureOn = (string)($req['ensure'] ?? '1') !== '0' && $barVideo !== '';
    $pl = yt_pl_fetch($playlistId, $barVideo, null, [
        'maxItems'    => 300,
        'maxPages'    => 3,     // AJAX должен отвечать быстро; полный список подгрузит страница при следующем заходе
        'ensureVideo' => $ensureOn ? [
            'title'  => mb_substr(trim((string)($req['video_title'] ?? '')), 0, 200),
            'author' => mb_substr(trim((string)($req['video_author'] ?? '')), 0, 100),
        ] : null,
    ]);

    $items = array_map(static fn(array $i): array => [
        'id'       => (string)$i['id'],
        'title'    => (string)$i['title'],
        'author'   => (string)($i['author'] ?? ''),
        'position' => (int)$i['position'],
        'selected' => !empty($i['selected']),
    ], $pl['items']);

    pl_out(0, '', '', $playlistId, [
        'playlist_title' => $pl['title'],
        'playlist_count' => (string)$pl['count'],
        'playlist_index' => (string)$pl['index'],
        'items_json'     => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
    ]);
}

pl_out(1, 'Unknown action.');