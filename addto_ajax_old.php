<?php
// ═══════════════════════════════════════════════════════════════════════════════
//  addto_ajax.php — Watch Later и «Add to» (протокол www-core 2012)
//
//  www-core шлёт POST на /addto_ajax?<действие>=1, тело: video_ids (через
//  запятую), session_token, для плейлистов — playlist_id. Действия:
//      action_add_to_watch_later_list / action_delete_from_watch_later_list
//      action_add_to_playlist        / action_delete_from_playlist
//      action_delete_from_liked      / action_delete_from_favorites
//      action_create_playlist  — «Add to new playlist»; тело дополнительно:
//          new_playlist_name (обязательно), new_playlist_privacy (необяз.,
//          PUBLIC|UNLISTED|PRIVATE, по умолчанию PRIVATE). Текущие video_ids
//          сразу попадают в новый плейлист (InnerTube делает это одним
//          вызовом). При успехе в ответе есть <playlist_id> — фронту нужно
//          дорисовать новую строку в панели «Add to» самому, здесь только id.
//  Ответ — XML-конверт www-core: <root><return_code>0</return_code></root>;
//  ошибка — return_code 1 + <error_message> (JS показывает текст пользователю).
//
//  Реальные изменения делает авторизованный InnerTube (browse/edit_playlist,
//  SAPISID-путь из ytactions). Data API-фолбэк для Watch Later невозможен:
//  Google закрыл доступ к WL в v3 ещё в 2016-м. Без входа отвечаем как
//  оригинал незалогиненным — просьбой войти.
// ═══════════════════════════════════════════════════════════════════════════════

require_once($_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php');

// Буферизуем весь вывод с этой точки: если require выше или что-то внутри
// него случайно печатает notice/warning/пробел до заголовков — addto_out()
// его вычистит, и наружу всегда уйдёт чистый XML (как в watch_actions_ajax.php).
ob_start();

function addto_out(int $code, string $error = '', string $html = '', string $playlistId = ''): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/xml; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');

    // Экранируем возможный ]]> внутри CDATA — защита на будущее, если
    // сообщение когда-нибудь станет содержать не только литералы кода.
    $cdata = static fn(string $s): string => str_replace(']]>', ']]]]><![CDATA[>', $s);

    echo '<?xml version="1.0" encoding="utf-8"?><root><return_code>' . $code . '</return_code>'
       . ($error      !== '' ? '<error_message><![CDATA[' . $cdata($error) . ']]></error_message>' : '')
       . ($html       !== '' ? '<html_content><![CDATA[' . $cdata($html) . ']]></html_content>' : '')
       . ($playlistId !== '' ? '<playlist_id><![CDATA[' . $cdata($playlistId) . ']]></playlist_id>' : '')
       . '</root>';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    addto_out(1, 'POST only');
}

if (!yt_session_token_valid($_POST['session_token'] ?? null)) {
    addto_out(1, 'Session expired. Please refresh the page and try again.');
}
// проверка только читала сессию — отпускаем её лок до похода в InnerTube,
// чтобы параллельные ajax того же пользователя не выстраивались в очередь
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

$videoIds = array_values(array_filter(array_map('trim', explode(',', (string)($_POST['video_ids'] ?? '')))));
if (empty($videoIds)) addto_out(1, 'No video specified.');
foreach ($videoIds as $v) {
    if (!yt_valid_video_id($v)) addto_out(1, 'Invalid video id.');
}

/** Правка плейлиста через авторизованный InnerTube; WL — тоже плейлист */
function addto_edit_playlist(string $playlistId, array $actions): bool {
    return yt_innertube_authed('browse/edit_playlist', [
        'playlistId' => $playlistId,
        'actions'    => $actions,
    ]) !== null;
}

$ADDTO_SIGNIN = 'Sign in to add this to a playlist.';

if (isset($_GET['action_add_to_watch_later_list'])) {
    if (!yt_should_auth()) addto_out(1, $ADDTO_SIGNIN);
    $ok = addto_edit_playlist('WL', array_map(
        fn(string $v) => ['action' => 'ACTION_ADD_VIDEO', 'addedVideoId' => $v], $videoIds));
    $ok ? addto_out(0) : addto_out(1, 'Could not add to Watch Later.');
}

if (isset($_GET['action_delete_from_watch_later_list'])) {
    if (!yt_should_auth()) addto_out(1, $ADDTO_SIGNIN);
    $ok = addto_edit_playlist('WL', array_map(
        fn(string $v) => ['action' => 'ACTION_REMOVE_VIDEO_BY_VIDEO_ID', 'removedVideoId' => $v], $videoIds));
    $ok ? addto_out(0) : addto_out(1, 'Could not remove from Watch Later.');
}

if (isset($_GET['action_add_to_playlist']) || isset($_GET['action_delete_from_playlist'])) {
    $playlistId = trim((string)($_POST['playlist_id'] ?? ''));
    if (preg_match('/^(?:PL|LL|FL)[A-Za-z0-9_-]{0,64}$|^WL$/', $playlistId) !== 1) {
        addto_out(1, 'Invalid playlist.');
    }
    if (!yt_should_auth()) addto_out(1, $ADDTO_SIGNIN);
    $add = isset($_GET['action_add_to_playlist']);
    $ok  = addto_edit_playlist($playlistId, array_map(
        fn(string $v) => $add
            ? ['action' => 'ACTION_ADD_VIDEO', 'addedVideoId' => $v]
            : ['action' => 'ACTION_REMOVE_VIDEO_BY_VIDEO_ID', 'removedVideoId' => $v],
        $videoIds));
    $ok ? addto_out(0) : addto_out(1, 'Could not update the playlist.');
}

if (isset($_GET['action_create_playlist'])) {
    if (!yt_should_auth()) addto_out(1, $ADDTO_SIGNIN);

    $title = trim((string)($_POST['new_playlist_name'] ?? ''));
    if ($title === '') addto_out(1, 'Please enter a playlist name.');
    if (mb_strlen($title) > 150) addto_out(1, 'Playlist name is too long.');

    $privacy = strtoupper(trim((string)($_POST['new_playlist_privacy'] ?? 'PRIVATE')));
    if (!in_array($privacy, ['PUBLIC', 'UNLISTED', 'PRIVATE'], true)) {
        $privacy = 'PRIVATE'; // неизвестное значение — безопасный дефолт, не PUBLIC
    }

    // playlist/create создаёт плейлист и одним вызовом кладёт в него
    // переданные videoIds — отдельного add-after-create шага не нужно.
    $result = yt_innertube_authed('playlist/create', [
        'title'         => $title,
        'privacyStatus' => $privacy,
        'videoIds'      => $videoIds,
    ]);
    $playlistId = is_array($result) ? (string)($result['playlistId'] ?? '') : '';

    $playlistId === ''
        ? addto_out(1, 'Could not create the playlist.')
        : addto_out(0, '', '', $playlistId);
}

if (isset($_GET['action_delete_from_liked'])) {
    // «Liked videos» правится снятием лайка — родного эндпоинта у LL нет
    $ok = true;
    foreach ($videoIds as $v) $ok = yt_action_rate($v, 'none') && $ok;
    $ok ? addto_out(0) : addto_out(1, 'Could not remove from Liked videos.');
}

if (isset($_GET['action_delete_from_favorites'])) {
    // Favorites мертвы с 2013 года — молчаливый успех, как и сам YouTube отвечал
    addto_out(0);
}

addto_out(1, 'Unknown action.');
