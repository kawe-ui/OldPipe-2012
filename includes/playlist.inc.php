<?php
/**
 * includes/playlist.inc.php — получение плейлиста из InnerTube (общий код для
 * watch-страницы через api.php и для playlist_ajax.php).
 *
 *   yt_pl_fetch($listId, $videoId, $indexOrNull, $opts) → [title, count, index, items[]]
 */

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
        if (function_exists('_itube_ssl_opts'))        { _itube_ssl_opts($ch); }
        elseif (function_exists('yt_curl_ssl_opts'))   { yt_curl_ssl_opts($ch); }
        if (function_exists('_itube_proxy_opts'))      { _itube_proxy_opts($ch); }
        elseif (function_exists('yt_curl_proxy_opts')) { yt_curl_proxy_opts($ch); }
        $res  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err  = $res === false ? curl_error($ch) : '';
        curl_close($ch);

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
        if (function_exists('innertube_post_client')) {
            $r = $try('helper-WEB', static fn() => innertube_post_client($endpoint, $payload, $webClient));
            if ($r !== null) { return $r; }
        }
        // 3) TVHTML5
        if (!empty($tvClient)) {
            $r = $try('curl-TV', static fn() => yt_pl_curl($endpoint, $payload, 'TVHTML5', (string)($tvClient['clientVersion'] ?? '7.20250312.15.00')));
            if ($r !== null) { return $r; }
            if (function_exists('innertube_post_client')) {
                $r = $try('helper-TV', static fn() => innertube_post_client($endpoint, $payload, $tvClient));
                if ($r !== null) { return $r; }
            }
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

if (!function_exists('yt_pl_fetch')) {
    /**
     * Получить плейлист целиком: заголовок, точное число видео, список, текущая позиция.
     *
     * @param ?int $indexParam  0-based индекс текущего видео из ?index= (null — неизвестен,
     *                          например сразу после добавления видео: тогда оно последнее в списке)
     * @param array $opts       webClient, tvClient, maxItems (500), maxPages (8),
     *                          ensureVideo ['title'=>,'author'=>] — гарантировать, что текущее видео есть
     *                          в списке (InnerTube сразу после edit_playlist может отдать устаревший кэш),
     *                          keepRaw — вернуть сырой ответ /next для отладки
     * @return array{id:string,title:string,index:int,count:int,items:array,total:int,summary:array,trace:array,next_raw:?array}
     */
    function yt_pl_fetch(string $plId, string $videoId, ?int $indexParam = 0, array $opts = []): array
    {
        $web = (isset($opts['webClient']) && is_array($opts['webClient'])) ? $opts['webClient']
             : ['clientName' => 'WEB', 'clientVersion' => (defined('INNERTUBE_CLIENT_VER') ? (string)INNERTUBE_CLIENT_VER : '2.20260709.01.00')];
        $tv  = (isset($opts['tvClient']) && is_array($opts['tvClient'])) ? $opts['tvClient']
             : ['clientName' => 'TVHTML5', 'clientVersion' => '7.20250312.15.00', 'platform' => 'TV'];
        $maxItems = max(1, (int)($opts['maxItems'] ?? 500));
        $maxPages = max(1, (int)($opts['maxPages'] ?? 8));
        $ensure   = (isset($opts['ensureVideo']) && is_array($opts['ensureVideo'])) ? $opts['ensureVideo'] : null;

        $GLOBALS['__yt_pl_trace'] = [];
        $dbg = [];
        $items = [];
        $title = '';
        $total = 0;
        $current = 0;
        $client = null;
        $nextPl = null;

        // 1) /next — панель плейлиста вокруг текущего видео
        if ($videoId !== '') {
            $payload = ['videoId' => $videoId, 'playlistId' => $plId];
            if ($indexParam !== null) {
                $payload['playlistIndex'] = $indexParam;
            }
            yt_pl_trace('next:');
            $nextPl = yt_pl_request('next', $payload, $web, $tv, $client, static function (array $r): bool {
                $pn = yt_pl_find_panel($r);
                return is_array($pn) && !empty($pn['contents']);
            });
            $dbg[] = 'next client=' . ($client ?? 'NULL');
            if (is_array($nextPl)) {
                $p = yt_pl_parse($nextPl, 'next');
                $items   = $p['items'];
                $title   = $p['title'];
                $total   = $p['total'];
                $current = $p['current'];
                $dbg[]   = 'next: items=' . count($items) . " total={$total} current={$current} title=" . ($title !== '' ? 'yes' : 'no');
            }
        }

        // 2) /browse VL<id> — точный счётчик и полный список, если next не дал всего нужного
        $needBrowse = ($total <= 0) || ($items === []) || (count($items) < min($total, $maxItems));
        if ($needBrowse) {
            $bid = (strpos($plId, 'VL') === 0) ? $plId : 'VL' . $plId;
            $browseItems = [];
            $bTitle = '';
            $bTotal = 0;
            $token  = null;
            for ($page = 0; $page < $maxPages; $page++) {
                $payload = $token === null ? ['browseId' => $bid] : ['continuation' => $token];
                yt_pl_trace("browse#{$page}:");
                $bRaw = yt_pl_request('browse', $payload, $web, $tv, $client, static function (array $r): bool {
                    return yt_pl_parse($r, 'browse')['items'] !== []
                        || isset($r['onResponseReceivedActions']) || isset($r['continuationContents']);
                });
                $dbg[] = "browse#{$page} client=" . ($client ?? 'NULL');
                if (!is_array($bRaw)) {
                    break;
                }
                $b = yt_pl_parse($bRaw, 'browse');
                if ($bTitle === '' && $b['title'] !== '') { $bTitle = $b['title']; }
                if ($bTotal <= 0 && $b['total'] > 0)      { $bTotal = $b['total']; }
                foreach ($b['items'] as $it) {
                    if ($page > 0) {                    // при continuation нумерация идёт заново
                        $it['position'] = count($browseItems) + 1;
                    }
                    $browseItems[] = $it;
                }
                $dbg[] = "browse#{$page}: +" . count($b['items']) . " total={$bTotal} cont=" . ($b['continuation'] ? 'yes' : 'no');
                $token = $b['continuation'];
                if ($token === null || count($browseItems) >= $maxItems || ($bTotal > 0 && count($browseItems) >= $bTotal)) {
                    break;
                }
            }
            if ($title === '' && $bTitle !== '') { $title = $bTitle; }
            if ($bTotal > 0)                      { $total = $bTotal; }          // browse — авторитетный счётчик
            if (count($browseItems) > count($items)) { $items = $browseItems; }  // полный список лучше окна из next
        }

        // 3) текущее видео должно быть в списке (свежедобавленное может отсутствовать в кэше YouTube)
        if ($ensure !== null && $videoId !== '') {
            $has = false;
            foreach ($items as $it) {
                if ($it['id'] === $videoId) { $has = true; break; }
            }
            if (!$has) {
                $pos = count($items) >= $total ? count($items) + 1 : $total;
                $items[] = [
                    'id' => $videoId, 'title' => (string)($ensure['title'] ?? ''),
                    'author' => (string)($ensure['author'] ?? ''), 'position' => $pos, 'selected' => false,
                ];
                $total = max($total, count($items));
                $dbg[] = 'ensure: текущее видео добавлено локально (в ответе YouTube его ещё нет)';
            }
        }

        // 4) позиция и «Now playing»
        $hasSel = false;
        foreach ($items as $it) {
            if (!empty($it['selected'])) { $hasSel = true; break; }
        }
        if (!$hasSel && $videoId !== '') {
            $target = null;
            if ($indexParam !== null) {
                foreach ($items as $k => $it) {
                    if ($it['position'] === $indexParam + 1 && $it['id'] === $videoId) { $target = $k; break; }
                }
                if ($target === null) {
                    foreach ($items as $k => $it) {
                        if ($it['id'] === $videoId) { $target = $k; break; }
                    }
                }
            } else {                                      // индекс неизвестен → только что добавленное = последнее вхождение
                foreach ($items as $k => $it) {
                    if ($it['id'] === $videoId) { $target = $k; }
                }
            }
            if ($target !== null) { $items[$target]['selected'] = true; }
        }
        foreach ($items as $it) {
            if (!empty($it['selected'])) { $current = (int)$it['position']; break; }
        }
        if ($current <= 0) {
            $current = $indexParam !== null ? $indexParam + 1 : max(1, count($items));
        }

        if ($title === '') {
            $names = ['WL' => 'Watch later', 'LL' => 'Liked videos', 'FL' => 'Favorites'];
            $title = $names[$plId] ?? 'Playlist';
        }
        $count = max($total, count($items), $current);

        if ($items === []) {
            error_log('[playlist] no items for list=' . $plId . ' v=' . $videoId . ' | '
                . implode(' | ', array_map('trim', $GLOBALS['__yt_pl_trace'] ?? [])));
        }

        return [
            'id' => $plId, 'title' => $title, 'index' => $current, 'count' => $count, 'items' => $items,
            'total' => $total, 'summary' => $dbg, 'trace' => $GLOBALS['__yt_pl_trace'] ?? [],
            'next_raw' => !empty($opts['keepRaw']) ? $nextPl : null,
        ];
    }
}
