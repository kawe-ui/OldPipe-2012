<?php
if (defined('DEBUG_MODE') && DEBUG_MODE) {
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
}
$video_id = isset($_GET['v']) ? trim((string)$_GET['v']) : '';
global $video_id;
$videoUnavailable = false;
require_once ($_SERVER['DOCUMENT_ROOT'] . '/models/api.php');

if ($video_id === '' || !preg_match('/^[A-Za-z0-9_-]{11}$/', $video_id) || !empty($videoUnavailable)) {
    header('HTTP/1.0 404 Not Found');
    require $_SERVER['DOCUMENT_ROOT'] . '/controllers/watch_404.php';
    exit;
}
require_once ($_SERVER['DOCUMENT_ROOT'] . '/includes/ytactions.inc.php');
$videoCategory = $videoCategory ?? '';
$safeThumbId = preg_match('/^[A-Za-z0-9_-]{11}$/', $video_id) ? $video_id : '';

function yt_h(?string $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function yt_safe_url(?string $url): string {
    $url = trim((string)$url);
    // локальный путь (не //host и не /\host) или http(s)
    return preg_match('~^(?:/(?![/\\\\])|https?://)[^\x00-\x20\\\\]*$~iD', $url) ? $url : '';
}

/** Whitelist: a, br, b, strong, i, em, span. Всё остальное разворачивается в текст. */
function yt_sanitize_description(string $html): string {
    if (trim($html) === '') return '';
    if (!class_exists('DOMDocument')) {
        return nl2br(yt_h(html_entity_decode(strip_tags(preg_replace('~<br\s*/?>~i', "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')), false);
    }
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    $walk = static function (DOMNode $node) use (&$walk): string {
        if ($node instanceof DOMText) return yt_h($node->nodeValue);
        if (!$node instanceof DOMElement) return '';
        $tag = strtolower($node->nodeName);
        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'template', 'svg', 'math'], true)) return '';
        $inner = '';
        foreach ($node->childNodes as $child) $inner .= $walk($child);
        if ($tag === 'br') return '<br>';
        if (in_array($tag, ['b', 'strong', 'i', 'em', 'span'], true)) return "<$tag>$inner</$tag>";
        if ($tag !== 'a') return $inner;

        $href = $node->getAttribute('href');
        $href = $href === '#' ? '#' : yt_safe_url($href);
        if ($href === '') return $inner;
        $attrs = ' href="' . yt_h($href) . '" rel="nofollow noopener"';
        // таймкоды: onclick не копируется, а собирается заново из проверенного числа
        if (preg_match('~^\s*yt\.www\.watch\.player\.seekTo\(([0-9*+ ]{1,32})\);?(?:\s*return false;?)?\s*$~', $node->getAttribute('onclick'), $m)
            && preg_match('~^ *\d+(?: *[*+] *\d+)* *$~', $m[1])) {
            $attrs .= ' onclick="yt.www.watch.player.seekTo(' . yt_h($m[1]) . ');return false;"';
        }
        return "<a$attrs>$inner</a>";
    };

    $root = $doc->getElementsByTagName('body')->item(0);
    $out = '';
    if ($root) foreach ($root->childNodes as $child) $out .= $walk($child);
    // внешняя обёртка <div> в whitelist не входит и уже развёрнута
    return $out;
}

$videoAuthorUrl = yt_safe_url($videoAuthorUrl ?? '');
$ytJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;

$canReadRating = !empty($ytLoggedIn) || (function_exists('yt_should_auth') && yt_should_auth());
$userVideoRating = $userVideoRating ?? null;
if ($canReadRating && function_exists('yt_get_video_rating')) {
    try {
        $__rc = function_exists('yt_rating_cache_get') ? yt_rating_cache_get($video_id) : null;
        if (is_array($__rc)) {
            $userVideoRating = ($__rc['r'] === 'like' || $__rc['r'] === 'dislike') ? $__rc['r'] : null;
        } else {
            $userVideoRating = yt_get_video_rating($video_id);
        }
    } catch (Throwable $__e) {
        error_log('[watch] rating lookup failed: ' . $__e->getMessage());
    }
}
if ($userVideoRating !== 'like' && $userVideoRating !== 'dislike') {
    $userVideoRating = null;
}

if ($canReadRating && !empty($_COOKIE['yt_rl']) && is_string($_COOKIE['yt_rl'])) {
    foreach (explode('~', $_COOKIE['yt_rl']) as $__it) {
        $__p = explode(':', $__it);
        if (count($__p) !== 4 || $__p[0] !== $video_id) continue;
        $__ageMs = (int)(microtime(true) * 1000) - (int)$__p[3];
        if ($__ageMs > 365 * 86400 * 1000) break;
        if ($__p[1] === 'l')      $userVideoRating = 'like';
        elseif ($__p[1] === 'd')  $userVideoRating = 'dislike';
        elseif ($__p[1] === 'n')  $userVideoRating = null;
        break;
    }
}

if (!empty($_GET['list'])) {
    $listId = trim((string)$_GET['list']);
    if ($listId !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $listId)) {
        $stubIdx = max(1, (int)($_GET['index'] ?? 1));
        if (empty($watchPlaylist) || !is_array($watchPlaylist)) {
            $watchPlaylist = [
                'id'    => $listId,
                'index' => $stubIdx,
                'count' => max($stubIdx, 1),
                'title' => 'Playlist',
                'items' => [[
                    'id'       => $video_id,
                    'title'    => (string)($videoTitle ?? ''),
                    'author'   => (string)($videoAuthor ?? ''),
                    'position' => $stubIdx,
                    'selected' => true,
                ]],
            ];
        } else {
            if (empty($watchPlaylist['id'])) {
                $watchPlaylist['id'] = $listId;
            }
            if ((int)($watchPlaylist['index'] ?? 0) <= 0) {
                $watchPlaylist['index'] = $stubIdx;
            }
            if ((int)($watchPlaylist['count'] ?? 0) <= 0) {
                $watchPlaylist['count'] = max(
                    (int)($watchPlaylist['index'] ?? 1),
                    count($watchPlaylist['items'] ?? []),
                    1
                );
            }
            if (empty($watchPlaylist['items']) || !is_array($watchPlaylist['items'])) {
                $watchPlaylist['items'] = [[
                    'id'       => $video_id,
                    'title'    => (string)($videoTitle ?? ''),
                    'author'   => (string)($videoAuthor ?? ''),
                    'position' => (int)$watchPlaylist['index'],
                    'selected' => true,
                ]];
            }
            if (empty($watchPlaylist['title'])) {
                $watchPlaylist['title'] = 'Playlist';
            }
        }
    }
}

$plPrevUrl = $plNextUrl = '';
$plUrls = [];
if (!empty($watchPlaylist['items'])) {
    $plItemsArr = array_values($watchPlaylist['items']);
    $plUrl = static function (array $it) use ($watchPlaylist): string {
        return '/watch?v=' . rawurlencode($it['id']) . '&list=' . rawurlencode($watchPlaylist['id'])
             . '&index=' . (int)$it['position'];
    };
    $plSel = null;
    foreach ($plItemsArr as $k => $it) {
        if (!empty($it['selected'])) { $plSel = $k; break; }
    }
    if ($plSel !== null) {
        if ($plSel > 0)                         $plPrevUrl = $plUrl($plItemsArr[$plSel - 1]);
        if ($plSel < count($plItemsArr) - 1)    $plNextUrl = $plUrl($plItemsArr[$plSel + 1]);
    }
    foreach ($plItemsArr as $it) {
        $plUrls[] = $plUrl($it);
    }
}

function timeAgo(?string $dateStr): string {
    $dateStr = trim((string)$dateStr);
    if ($dateStr === '') return '';

    if (preg_match('/\bago\b/i', $dateStr)) {
        return preg_replace('/^Streamed\s+/i', '', $dateStr);
    }

    $ts = strtotime($dateStr);
    if ($ts === false || $ts <= 0) return '';

    $diff = time() - $ts;
    if ($diff < 0)          return 'just now';
    if ($diff < 60)         return $diff . ' seconds ago';
    if ($diff < 3600)       return (int)($diff / 60) . ' minutes ago';
    if ($diff < 86400)      return (int)($diff / 3600) . ' hours ago';
    if ($diff < 604800)     return (int)($diff / 86400) . ' days ago';
    if ($diff < 2592000)    return (int)($diff / 604800) . ' weeks ago';
    if ($diff < 31536000)   return (int)($diff / 2592000) . ' months ago';
    return (int)($diff / 31536000) . ' years ago';
}

function videoCountLabel(?string $count): string {
    $count = trim((string)$count);
    if ($count === '') return '';
    $plural = ($count === '1') ? 'video' : 'videos';
    return $count . ' ' . $plural;
}

// "John Smith", "@johnsmith" и "+JohnSmith" должны находить одного автора
function yt_mention_key(string $name): string {
    return mb_strtolower((string)preg_replace('/[\s@+]+/u', '', $name));
}

function yt_comment_parent_id(array $c): string {
    foreach (['parentId', 'parent_id', 'parent', 'replyToId', 'reply_to', 'in_reply_to', 'threadId', 'thread_id'] as $k) {
        if (!empty($c[$k]) && is_scalar($c[$k])) return (string)$c[$k];
    }
    foreach (['replyTo', 'reply_to_comment', 'parentComment'] as $k) {
        if (!empty($c[$k]) && is_array($c[$k])) {
            $pid = (string)($c[$k]['id'] ?? $c[$k]['commentId'] ?? '');
            if ($pid !== '') return $pid;
        }
    }
    return '';
}

function yt_comments_flatten(array $raw, string $parent = ''): array {
    $out = [];
    foreach ($raw as $c) {
        if (!is_array($c)) continue;
        $id = (string)($c['id'] ?? $c['commentId'] ?? '');
        if ($id === '') continue;
        $p = $parent !== '' ? $parent : yt_comment_parent_id($c);
        if ($p === '' && ($dot = strpos($id, '.')) !== false) $p = substr($id, 0, $dot);
        $c['id'] = $id;
        $c['_parent'] = $p;
        $out[] = $c;
        $subs = [];
        if (!empty($c['replies']) && is_array($c['replies'])) {
            if (isset($c['replies']['comments']) && is_array($c['replies']['comments'])) $subs = $c['replies']['comments'];
            elseif (isset($c['replies']['items']) && is_array($c['replies']['items'])) $subs = $c['replies']['items'];
            elseif (array_is_list($c['replies'])) $subs = $c['replies'];
        } elseif (!empty($c['children']) && is_array($c['children'])) {
            $subs = $c['children'];
        }
        foreach (yt_comments_flatten($subs, $id) as $r) $out[] = $r;
    }
    return $out;
}

function yt_comments_build(array $raw): array {
    $uniq = [];
    $authors = [];
    foreach (yt_comments_flatten($raw) as $c) {
        $id = (string)$c['id'];
        if (isset($uniq[$id])) continue;
        $uniq[$id] = $c;
        $name = yt_mention_key((string)($c['author'] ?? ''));
        if ($name !== '' && !isset($authors[$name]) && !empty($c['authorUrl'])) {
            $authors[$name] = (string)$c['authorUrl'];
        }
    }
    $tops = [];
    $children = [];
    foreach ($uniq as $id => $c) {
        $p = (string)$c['_parent'];
        if ($p !== '' && isset($uniq[$p]) && (string)$uniq[$p]['_parent'] !== '' && isset($uniq[(string)$uniq[$p]['_parent']])) {
            $p = (string)$uniq[$p]['_parent'];
        }
        if ($p !== '' && isset($uniq[$p]) && (string)$uniq[$p]['_parent'] === '') {
            $children[$p][] = $c;
        } else {
            $tops[] = $c;
        }
    }
    $top = array_values(array_filter($tops, static function ($c) {
        return (int)preg_replace('/\D/', '', (string)($c['likes'] ?? 0)) > 0;
    }));
    usort($top, static function ($a, $b) {
        return (int)preg_replace('/\D/', '', (string)($b['likes'] ?? 0)) <=> (int)preg_replace('/\D/', '', (string)($a['likes'] ?? 0));
    });
    return ['tops' => $tops, 'children' => $children, 'top' => array_slice($top, 0, 5), 'authors' => $authors];
}

function yt_comment_text_html(array $c, array $authors): string {
    $map = $authors;
    if (!empty($c['mentions']) && is_array($c['mentions'])) {
        foreach ($c['mentions'] as $name => $url) {
            if (is_string($name) && is_string($url) && $url !== '') {
                $map[yt_mention_key($name)] = $url;
            }
        }
    }
    if (!empty($c['replyTo']) && !empty($c['replyToUrl'])) {
        $map[yt_mention_key((string)$c['replyTo'])] = (string)$c['replyToUrl'];
    }
    $html = yt_h((string)($c['text'] ?? ''));
    $out = preg_replace_callback(
        '/(^|[\s(])([+@])@?([\p{L}\p{N}_](?:[\p{L}\p{N}_.\-]*[\p{L}\p{N}_])?)/u',
        static function ($m) use ($map) {
            $url = $map[yt_mention_key($m[3])] ?? '';
            if ($url === '' || !preg_match('~^(/(?!/)|https?://)~i', $url)) return $m[0];
            return $m[1] . '<a href="' . yt_h($url) . '" class="yt-uix-sessionlink yt-user-name" dir="ltr">' . $m[2] . $m[3] . '</a>';
        },
        $html
    );
    return $out === null ? $html : $out;
}

function yt_comment_item(array $c, array $authors, string $threadId, bool $isReply, bool $loggedIn, string $videoId, string $mode, string $replyParams = ''): void {
    $id = (string)($c['id'] ?? '');
    $likes = (int)preg_replace('/\D/', '', (string)($c['likes'] ?? 0));
    $isTop = $mode === 'top';
    $login = '/ServiceLogin?continue=' . rawurlencode('/watch?v=' . $videoId);
    ?>
<li class="comment yt-tile-default<?= $isReply ? ' comment-reply' : '' ?>"<?= $isTop ? ' data-tag="top"' : '' ?> data-author-id="<?= yt_h($c['authorId'] ?? '') ?>" data-author="<?= yt_h($c['author'] ?? '') ?>" data-id="<?= yt_h($id) ?>" data-score="<?= $likes ?>"<?php if (!$isTop): ?> data-thread="<?= yt_h($threadId) ?>"<?php endif; ?><?php if ($isReply): ?> data-parent="<?= yt_h($threadId) ?>" style="margin-left: 30px;"<?php endif; ?>>
  <div class="comment-body">
    <div class="content-container">
      <div class="content">
        <div class="comment-text" dir="ltr">
          <p><?= yt_comment_text_html($c, $authors) ?></p>
        </div>
        <p class="metadata">
          <span class="author ">
            <a href="<?= yt_h(yt_safe_url($c['authorUrl'] ?? '')) ?>" class="yt-uix-sessionlink yt-user-name " dir="ltr"><?= yt_h($c['author'] ?? '') ?></a>
          </span>
          <span class="time" dir="ltr">
            <a dir="ltr" href="/comment?lc=<?= yt_h($id) ?>"><?= !empty($c['date']) ? yt_h(timeAgo((string)$c['date'])) : '' ?></a>
          </span>
<?php if ($likes > 0): ?>
          <span dir="ltr" class="comments-rating-positive" title="<?= $likes ?> up, 0 down"><?= $likes ?> <img class="comments-rating-thumbs-up" src="/yts/img/pixel-vfl3z5WfW.gif"></span>
<?php endif; ?>
        </p>
      </div>
      <div class="comment-actions">
        <span class="yt-uix-button-group"><button type="button" class="start comment-action-vote-up comment-action yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" title="Vote Up" data-action="vote-up" data-tooltip-show-delay="300" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-comment-vote-up" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Vote Up"><span class="yt-uix-button-valign"></span></span></button><button type="button" class="end comment-action-vote-down comment-action yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" title="Vote Down" data-action="vote-down" data-tooltip-show-delay="300" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-comment-vote-down" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Vote Down"><span class="yt-uix-button-valign"></span></span></button></span>
        <span class="yt-uix-button-group">
<?php if (!$isTop): ?>
<?php if ($loggedIn): ?>
          <button type="button" class="start comment-action yt-uix-button yt-uix-button-default" data-action="reply" role="button"><span class="yt-uix-button-content">Reply</span></button>
<?php else: ?>
          <button type="button" class="start comment-action yt-uix-button yt-uix-button-default" onclick="window.location.href='<?= yt_h($login) ?>';return false;" role="button"><span class="yt-uix-button-content">Reply</span></button>
<?php endif; ?>
<?php endif; ?>
          <button type="button" class="flip end yt-uix-button yt-uix-button-default yt-uix-button-empty" data-button-has-sibling-menu="true" role="button" aria-pressed="false" aria-expanded="false" aria-haspopup="true" aria-activedescendant=""><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><div class=" yt-uix-button-menu yt-uix-button-menu-default" style="display: none;"><ul><li class="comment-action-remove comment-action" data-action="remove"><span class="yt-uix-button-menu-item">Remove</span></li><li class="comment-action" data-action="flag"><span class="yt-uix-button-menu-item">Flag for spam</span></li><li class="comment-action-block comment-action" data-action="block"><span class="yt-uix-button-menu-item">Block User</span></li><li class="comment-action-unblock comment-action" data-action="unblock"><span class="yt-uix-button-menu-item">Unblock User</span></li></ul></div></button>
        </span>
      </div>
    </div>
  </div>
</li>
<?php if ($loggedIn && !$isTop): ?>
<li id="reply_to_<?= yt_h($id) ?>" style="display: none;<?= $isReply ? ' margin-left: 30px;' : '' ?>" class="comment yt-tile-default  child" data-tag="O" data-author-viewing="" data-reply-form="1" data-thread="<?= yt_h($threadId) ?>" data-score="<?= $likes ?>" data-author="<?= yt_h($c['author'] ?? '') ?>">
  <div class="comment-body">
    <div class="content-container">
      <div class="content">
        <div class="comment-text" dir="ltr">
          <form class="comments-reply-form" method="post" action="/comment_servlet?add_comment=1" data-parent="<?= yt_h($threadId) ?>">
            <input type="hidden" name="id" value="<?= yt_h($threadId) ?>">
            <input type="hidden" name="v" value="<?= yt_h($videoId) ?>">
            <input type="hidden" name="video_id" value="<?= yt_h($videoId) ?>">
            <input type="hidden" name="reply_parent_id" value="<?= yt_h($threadId) ?>">
            <input type="hidden" name="reply_params" value="<?= yt_h($replyParams) ?>">
            <textarea style="resize:none;padding:5px;border-radius:5px;background-color:white;border: 1px solid #d3d3d3; width: 577px; resize: none;" cols="32" placeholder="Share your thoughts" name="comment"></textarea><br><br>
            <input style="float: none; margin-right: 0px; margin-top: 0px;" class="comments-reply-submit yt-uix-button yt-uix-button-default" type="submit" value="Reply" name="replysubmit">
            <input name="session_token" type="hidden" value="<?= yt_h(yt_session_token()) ?>">
          </form>
        </div>
      </div>
    </div>
  </div>
</li>
<?php endif; ?>
<?php
}

// Comments come from backend (Innertube / $videoComments). Nest replies under parents.
$__vcRaw = $videoComments ?? null;
$__vc = [];
if (is_array($__vcRaw)) {
    // Unwrap common API envelopes
    if (isset($__vcRaw['comments']) && is_array($__vcRaw['comments'])) {
        $__vc = $__vcRaw['comments'];
    } elseif (isset($__vcRaw['items']) && is_array($__vcRaw['items'])) {
        $__vc = $__vcRaw['items'];
    } elseif (isset($__vcRaw['contents']) && is_array($__vcRaw['contents'])) {
        $__vc = $__vcRaw['contents'];
    } elseif (isset($__vcRaw['data']) && is_array($__vcRaw['data'])) {
        $__vc = $__vcRaw['data'];
    } elseif (array_is_list($__vcRaw)) {
        $__vc = $__vcRaw;
    } else {
        $__vc = $__vcRaw;
    }
}
// Normalize Innertube / alternate field names → expected keys
$__norm = [];
foreach ($__vc as $__c) {
    if (!is_array($__c)) continue;
    if (isset($__c['commentThreadRenderer']) && is_array($__c['commentThreadRenderer'])) {
        $__c = $__c['commentThreadRenderer'];
    }
    if (isset($__c['comment']['commentRenderer']) && is_array($__c['comment']['commentRenderer'])) {
        $__threadReplies = $__c['replies']['commentRepliesRenderer']['contents'] ?? null;
        $__c = $__c['comment']['commentRenderer'];
        if (is_array($__threadReplies)) $__c['replies'] = $__threadReplies;
    } elseif (isset($__c['commentRenderer']) && is_array($__c['commentRenderer'])) {
        $__c = $__c['commentRenderer'];
    }
    $__id = (string)($__c['id'] ?? $__c['commentId'] ?? $__c['comment_id'] ?? '');
    if ($__id === '' && !empty($__c['commentKey'])) $__id = (string)$__c['commentKey'];
    if ($__id === '') continue;
    $__text = (string)($__c['text'] ?? $__c['content'] ?? '');
    if ($__text === '' && isset($__c['contentText']['runs']) && is_array($__c['contentText']['runs'])) {
        $__bits = [];
        foreach ($__c['contentText']['runs'] as $__run) {
            if (isset($__run['text'])) $__bits[] = (string)$__run['text'];
        }
        $__text = implode('', $__bits);
    }
    if ($__text === '' && isset($__c['contentText']) && is_string($__c['contentText'])) $__text = $__c['contentText'];
    if ($__text === '' && isset($__c['content_text'])) $__text = (string)$__c['content_text'];
    $__author = (string)($__c['author'] ?? $__c['authorDisplayName'] ?? '');
    if ($__author === '' && isset($__c['authorText']['simpleText'])) $__author = (string)$__c['authorText']['simpleText'];
    if ($__author === '' && isset($__c['authorText']) && is_string($__c['authorText'])) $__author = $__c['authorText'];
    $__authorUrl = (string)($__c['authorUrl'] ?? $__c['authorChannelUrl'] ?? '');
    if ($__authorUrl === '' && isset($__c['authorEndpoint']['browseEndpoint']['canonicalBaseUrl'])) {
        $__authorUrl = (string)$__c['authorEndpoint']['browseEndpoint']['canonicalBaseUrl'];
    }
    $__likes = $__c['likes'] ?? $__c['likeCount'] ?? $__c['voteCount'] ?? 0;
    if (is_array($__likes)) $__likes = $__likes['simpleText'] ?? $__likes['text'] ?? 0;
    $__date = (string)($__c['date'] ?? $__c['publishedAt'] ?? $__c['time'] ?? '');
    if ($__date === '' && isset($__c['publishedTimeText']['simpleText'])) $__date = (string)$__c['publishedTimeText']['simpleText'];
    if ($__date === '' && isset($__c['publishedTimeText']) && is_string($__c['publishedTimeText'])) $__date = $__c['publishedTimeText'];
    $__parent = '';
    foreach (['parentId', 'parent_id', 'parent', 'replyToId', 'reply_to'] as $__pk) {
        if (!empty($__c[$__pk]) && is_scalar($__c[$__pk])) { $__parent = (string)$__c[$__pk]; break; }
    }
    $__norm[] = [
        'id' => $__id,
        'author' => $__author,
        'authorUrl' => $__authorUrl,
        'authorId' => (string)($__c['authorId'] ?? $__c['authorChannelId'] ?? ''),
        'text' => $__text,
        'date' => $__date,
        'likes' => $__likes,
        'parentId' => $__parent,
        'replies' => $__c['replies'] ?? $__c['children'] ?? [],
        'replyParams' => (string)($__c['replyParams'] ?? ''),
        'mentions' => is_array($__c['mentions'] ?? null) ? $__c['mentions'] : [],
    ];
}
$__vc = $__norm;
// Flat list without parentId: recover threads from +Author mentions
if (count($__vc) > 0) {
    $__byAuthor = [];
    foreach ($__vc as $__c) {
        if ((string)($__c['parentId'] ?? '') !== '') continue;
        $__name = yt_mention_key((string)($__c['author'] ?? ''));
        if ($__name !== '') $__byAuthor[$__name] = (string)$__c['id'];
    }
    foreach ($__vc as &$__c) {
        if ((string)($__c['parentId'] ?? '') !== '') continue;
        $__txt = trim((string)($__c['text'] ?? ''));
        if ($__txt !== '' && $__txt[0] === '+' && preg_match('/^\+([\p{L}\p{N}_][\p{L}\p{N}_.\-]*)/u', $__txt, $__m)) {
            $__target = yt_mention_key($__m[1]);
            if (!empty($__byAuthor[$__target]) && $__byAuthor[$__target] !== (string)$__c['id']) {
                $__c['parentId'] = $__byAuthor[$__target];
            }
        }
    }
    unset($__c);
}
$ytCommentsTree = yt_comments_build($__vc);
$ytCommentsLoggedIn = !empty($ytLoggedIn);
?>
<!DOCTYPE html>
  <html lang="en" dir="ltr" >

<head>
      <script>
var yt = yt || {};yt.timing = yt.timing || {};yt.timing.data_ = yt.timing.data_ || {};yt.timing.tick = function(label, opt_time) {var timer = yt.timing.data_['timer'] || {};if(opt_time) {timer[label] = opt_time;}else {timer[label] = new Date().getTime();}yt.timing.data_['timer'] = timer;};yt.timing.info = function(label, value) {var info_args = yt.timing.data_['info_args'] || {};info_args[label] = value;yt.timing.data_['info_args'] = info_args;};yt.timing.info('e', "922401,920704,912806,925703,925706,928001,922403,913605,913546,913556,908493,920201,911116,901451");yt.timing.data_['wff'] = true;yt.timing.info('an', "");if (document.webkitVisibilityState == 'prerender') {document.addEventListener('webkitvisibilitychange', function() {yt.timing.tick('start');}, false);}yt.timing.tick('start');yt.timing.info('li','0');try {yt.timing.data_['srt'] = window.gtbExternal && window.gtbExternal.pageT() ||window.external && window.external.pageT;} catch(e) {}if (window.chrome && window.chrome.csi) {yt.timing.data_['srt'] = Math.floor(window.chrome.csi().pageT);}if (window.msPerformance && window.msPerformance.timing) {yt.timing.data_['srt'] = window.msPerformance.timing.responseStart - window.msPerformance.timing.navigationStart;}    </script>

<script>var yt = yt || {};yt.preload = {};yt.preload.counter_ = 0;yt.preload.start = function(src) {var img = new Image();var counter = ++yt.preload.counter_;yt.preload[counter] = img;img.onload = img.onerror = function () {delete yt.preload[counter];};img.src = src;img = null;};</script><title><?php echo yt_h($videoTitle ?? '') ?> - YouTube</title><link rel="search" type="application/opensearchdescription+xml" href="https://www.youtube.com/opensearch?locale=en_US" title="YouTube Video Search"><link rel="icon" href="/yts/img/favicon-vfldLzJxy.ico" type="image/x-icon"><link rel="shortcut icon" href="/yts/img/favicon-vfldLzJxy.ico" type="image/x-icon">   <link rel="icon" href="/yts/img/favicon_32-vflWoMFGx.png" sizes="32x32"><link rel="canonical" href="/watch?v=<?php echo yt_h($video_id) ?>"><link rel="alternate" media="handheld" href="https://m.youtube.com/watch?v=<?php echo yt_h($video_id) ?>"><link rel="alternate" media="only screen and (max-width: 640px)" href="https://m.youtube.com/watch?v=<?php echo yt_h($video_id) ?>"><link rel="shortlink" href="https://youtu.be/<?php echo yt_h($video_id) ?>">    <meta name="title" content="<?php echo yt_h($videoTitle ?? '') ?>">

    <meta name="description" content="<?php echo yt_h($videoDescription ?? '') ?>">

    <meta name="keywords" content="<?php echo yt_h($videoTags ?? '') ?>">

    <?php
    require_once $_SERVER['DOCUMENT_ROOT'] . '/views/share_meta.php';
    echo oldpipe_share_meta([
        'video_id'    => $video_id,
        'title'       => $videoTitle ?? '',
        'description' => $videoDescription ?? '',
        'thumbnail'   => $videoThumbnail ?? '',
        'quality_map' => $playerQualityMap ?? [],
        'site_name'   => 'OldPipe',
    ]);
    ?>

  <link id="css-617957165" rel="stylesheet" href="/yts/cssbin/www-core-vflJ0FjpG.css">

  <link id="css-1181818654" rel="stylesheet" href="/yts/cssbin/www-watch-transcript-vfl-zKZyz.css">

  <style id="rating-toggled-style">
    #watch-like.yt-uix-button-toggled .yt-uix-button-icon {
      filter: brightness(0) invert(46%) sepia(97%) saturate(1369%) hue-rotate(195deg) brightness(71%);
    }
    #watch-unlike.yt-uix-button-toggled .yt-uix-button-icon {
      filter: brightness(0);
    }
    #watch-actions-ajax:empty {
      display: none !important;
    }
  </style>

  <script>
    var gYouTubePlayerReady = false;
    if (!window['onYouTubePlayerReady']) {
      window['onYouTubePlayerReady'] = function() {
        gYouTubePlayerReady = true;
      };
    }
  </script>
      <script>
if (window.yt.timing) {yt.timing.tick("ct");}    </script>

</head>
<!-- machid: pOVVWMjY1Mlk2ZGhvb0ZQdTNXODVoX1dFcmMyVnhnelVtQXU4bm9fOEtXSUJ3WDFNQlNoek9B -->

  <body id="" class="date-20121205 en_US ltr   ytg-old-clearfix guide-feed-v2 " dir="ltr">

  <div id="body-container">
    <form name="logoutForm" method="POST" action="/logout">
      <input type="hidden" name="action_logout" value="1">
    </form>

      <div id="page" class="  watch  ">
          
  <div id="masthead-container">
 <?php require_once ($_SERVER['DOCUMENT_ROOT'] . '/views/header.php'); ?>
  <div id="content-container">
    <div id="content">
      
<div id="watch-container" itemscope itemid="" itemtype="http://schema.org/VideoObject">
      <link itemprop="url" href="https://www.youtube.com/watch?v=<?php echo yt_h($video_id) ?>">
    <meta itemprop="name" content="<?php echo yt_h($videoTitle ?? '') ?>">
    <meta itemprop="description" content="<?php echo yt_h($videoDescription ?? '') ?>">
<?php
  // Реальная длительность вместо захардкоженного PT0M18S
  $__durSec = 0;
  if (!empty($ytPlayerConfig['args']['length_seconds'])) {
      $__durSec = (int)$ytPlayerConfig['args']['length_seconds'];
  } elseif (!empty($ytPlayerConfig['args']['raw_player_response']['videoDetails']['lengthSeconds'])) {
      $__durSec = (int)$ytPlayerConfig['args']['raw_player_response']['videoDetails']['lengthSeconds'];
  } elseif (!empty($videoLengthSeconds)) {
      $__durSec = (int)$videoLengthSeconds;
  } elseif (!empty($videoDuration) && is_numeric($videoDuration)) {
      $__durSec = (int)$videoDuration;
  }
  if ($__durSec > 0) {
      $h = intdiv($__durSec, 3600);
      $m = intdiv($__durSec % 3600, 60);
      $s = $__durSec % 60;
      $__isoDur = 'PT' . ($h > 0 ? $h . 'H' : '') . ($m > 0 || $h > 0 ? $m . 'M' : '') . $s . 'S';
  } else {
      $__isoDur = 'PT0S';
  }
?>
    <meta itemprop="duration" content="<?php echo yt_h($__isoDur) ?>">
    <meta itemprop="unlisted" content="<?php echo !empty($videoIsUnlisted) ? 'True' : 'False' ?>">
    <meta itemprop="paid" content="False">
      <span itemprop="author" itemscope itemtype="http://schema.org/Person">
        <link itemprop="url" href="<?php echo yt_h($videoAuthorUrl ?? '') ?>">
      </span>
    <link itemprop="thumbnailUrl" href="https://i3.ytimg.com/vi/<?php echo yt_h($safeThumbId) ?>/hqdefault.jpg">
    <span itemprop="thumbnail" itemscope itemtype="http://schema.org/ImageObject">
      <link itemprop="url" href="https://i3.ytimg.com/vi/<?php echo yt_h($safeThumbId) ?>/mqdefault.jpg">
      <meta itemprop="width" content="320">
      <meta itemprop="height" content="180">
    </span>
      <link itemprop="embedURL" href="https://www.youtube.com/v/<?php echo yt_h($video_id) ?>?version=3&autohide=1">
      <meta itemprop="playerType" content="Flash">
      <meta itemprop="width" content="480">
      <meta itemprop="height" content="360">
      <meta itemprop="isFamilyFriendly" content="True">
      <meta itemprop="regionsAllowed" content="AD,AE,AF,AG,AI,AL,AM,AN,AO,AQ,AR,AS,AT,AU,AW,AX,AZ,BA,BB,BD,BE,BF,BG,BH,BI,BJ,BL,BM,BN,BO,BR,BS,BT,BV,BW,BY,BZ,CA,CC,CD,CF,CG,CH,CI,CK,CL,CM,CN,CO,CR,CU,CV,CX,CY,CZ,DE,DJ,DK,DM,DO,DZ,EC,EE,EG,EH,ER,ES,ET,FI,FJ,FK,FM,FO,FR,GA,GB,GD,GE,GF,GG,GH,GI,GL,GM,GN,GP,GQ,GR,GS,GT,GU,GW,GY,HK,HM,HN,HR,HT,HU,ID,IE,IL,IM,IN,IO,IQ,IR,IS,IT,JE,JM,JO,JP,KE,KG,KH,KI,KM,KN,KP,KR,KW,KY,KZ,LA,LB,LC,LI,LK,LR,LS,LT,LU,LV,LY,MA,MC,MD,ME,MF,MG,MH,MK,ML,MM,MN,MO,MP,MQ,MR,MS,MT,MU,MV,MW,MX,MY,MZ,NA,NC,NE,NF,NG,NI,NL,NO,NP,NR,NU,NZ,OM,PA,PE,PF,PG,PH,PK,PL,PM,PN,PR,PS,PT,PW,PY,QA,RE,RO,RS,RU,RW,SA,SB,SC,SD,SE,SG,SH,SI,SJ,SK,SL,SM,SN,SO,SR,SS,ST,SV,SY,SZ,TC,TD,TF,TG,TH,TJ,TK,TL,TM,TN,TO,TR,TT,TV,TW,TZ,UA,UG,UM,US,UY,UZ,VA,VC,VE,VG,VI,VN,VU,WF,WS,YE,YT,ZA,ZM,ZW">

<?php
  $ytIsVideoOwner = !empty($ytLoggedIn) && !empty($videoAuthorId)
      && ($ytUserChannelId ?? '') === $videoAuthorId;
?>

  <div id="watch-headline-container">
<?php if ($ytIsVideoOwner): ?>
  <div id="watch-owner-container">
            <div id="masthead-subnav" class="yt-nav yt-nav-dark">
    <ul class="yt-nav-aside">
          <li>
    <a href="/analytics#fi=v-<?php echo yt_h($video_id) ?>" class="yt-uix-button  yt-uix-button-subnav  yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Analytics
</span></a>
  </li>

    <li>
    <a href="/my_videos" class="yt-uix-button  yt-uix-button-subnav  yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Video Manager</span></a>
  </li>

    </ul>

    <ul>
      <li>
        <a href="/my_videos_edit?ns=1&video_id=<?php echo yt_h($video_id) ?>" class="yt-uix-button  yt-uix-button-subnav yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Edit</span></a>
      </li>

            <li>
    <a href="/enhance?feature=wenh&v=<?php echo yt_h($video_id) ?>" class="yt-uix-button  yt-uix-button-subnav yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Enhancements</span></a>
  </li>

            <li>
    <a href="/audio?feature=wenh&v=<?php echo yt_h($video_id) ?>" class="yt-uix-button  yt-uix-button-subnav yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Audio</span></a>
  </li>

          <?php if (!empty($showAnnotationsBtn)): ?>
          <li>
    <a href="/my_videos_annotate?v=<?php echo yt_h($video_id) ?>" class="yt-uix-button  yt-uix-button-subnav yt-uix-sessionlink yt-uix-button-dark"><span class="yt-uix-button-content">Annotations</span></a>
  </li>
          <?php endif; ?>

    <li>
      <button type="button" class=" yt-uix-button yt-uix-button-dark yt-uix-button-empty" role="button" aria-pressed="false" aria-expanded="false" aria-haspopup="true" aria-activedescendant=""><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><ul class=" yt-uix-button-menu yt-uix-button-menu-dark" role="menu" aria-haspopup="true" style="display: none;"><li role="menuitem" id="aria-id-82239352096"><span href="/my_videos_timedtext?video_id=<?php echo yt_h($video_id) ?>" class=" yt-uix-button-menu-item" onclick=";window.location.href=this.getAttribute('href');return false;">Captions</span></li><li role="menuitem" id="aria-id-93589831653"><span href="/my_video_ad?v=<?php echo yt_h($video_id) ?>&utm_source=youtube&utm_campaign=yt_watch&utm_medium=permanent&utm_content=header_menu&utm_term=dropdown" class=" yt-uix-button-menu-item" onclick=";window.location.href=this.getAttribute('href');return false;">Promote</span></li></ul></button>
    </li>

    </ul>
  </div>

      </div>
<?php endif; ?>

      <div id="watch-headline" class="watch-headline">
<?php if (!empty($ytIsVideoOwner)): ?>
        <form id="watch-headline-title-form" action="/watch_inlineedit_ajax?action_save_video=1" method="POST" class="hid">
    <input type="hidden" name="session_token" value="<?php echo yt_h(yt_session_token()); ?>">
    <input name="video_id" value="<?php echo yt_h($video_id); ?>" type="hidden">
    <span class=" yt-uix-form-input-container "><input class="yt-uix-form-input-text " name="field_myvideo_title" value="<?php echo yt_h($videoTitle ?? ''); ?>"></span>
    <span class="form-buttons">
      <button type="submit" class=" yt-uix-button yt-uix-button-primary" role="button"><span class="yt-uix-button-content">Save </span></button>
      <button type="button" id="watch-headline-title-reset" class=" yt-uix-button yt-uix-button-default" role="button"><span class="yt-uix-button-content">Cancel </span></button>
    </span>
  </form>
<?php endif; ?>
      <h1 id="watch-headline-title">
  <span id="eow-title" class=" " dir="ltr" title="<?php echo yt_h($videoTitle ?? ''); ?>">
    <?php echo yt_h($videoTitle ?? ''); ?>
  </span>
  </h1>

    <div id="watch-headline-user-info">
      <?php
      $ytIsSubscribed = !empty($ytLoggedIn) && !empty($videoAuthorId)
          ? yt_action_is_subscribed($videoAuthorId)
          : false;
      ?>
      <span class="yt-uix-button-group"><button href="<?php echo yt_h($videoAuthorUrl ?? '') ?>?feature=watch" type="button" class="start yt-uix-button yt-uix-button-default" onclick=";window.location.href=this.getAttribute('href');return false;"  role="button"><span class="yt-uix-button-content"><?php echo yt_h($videoAuthor ?? '') ?> </span></button><div class="yt-subscription-button-hovercard yt-uix-hovercard" data-card-class="watch-subscription-card"><span class="yt-uix-button-context-light yt-uix-button-subscription-container"><?php if (!empty($ytIsVideoOwner)): ?>
  <button disabled="True" title="No need to subscribe to yourself!" type="button" class="yt-subscription-button end yt-uix-button yt-uix-button-default yt-uix-tooltip" role="button"><span class="yt-uix-button-content">Subscribe </span></button>
<span class="yt-subscription-button-disabled-mask"></span>
<?php elseif (!empty($ytLoggedIn) && !empty($videoAuthorId)): ?><button id="subscribe-button" type="button" class="yt-subscription-button end yt-uix-button yt-uix-button-subscription<?php echo $ytIsSubscribed ? ' subscribed' : '' ?>" data-subscription-value="<?php echo yt_h($videoAuthorId) ?>" data-subscription-feature="watch" role="button"><?php else: ?><button href="/ServiceLogin?continue=<?php echo rawurlencode('/watch?v=' . $video_id); ?>" onclick=";window.location.href=this.getAttribute('href');return false;" type="button" class="yt-subscription-button end  yt-uix-button yt-uix-button-subscription" data-enable-hovercard="true" data-subscription-value="<?php echo yt_h($videoAuthorId ?? '') ?>" data-force-position="true" data-position="topright" data-subscription-feature="watch" data-subscription-type="" role="button"><?php endif; ?><?php if (empty($ytIsVideoOwner)): ?><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-subscribe" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="yt-uix-button-valign"></span></span><span class="yt-uix-button-content">  <span class="subscribe-label">Subscribe</span>
  <span class="subscribed-label">Subscribed</span>
  <span class="unsubscribe-label">Unsubscribe</span>
 </span></button><span class="yt-subscription-button-disabled-mask"></span><?php endif; ?></span><div class="yt-uix-hovercard-content hid">  <p class="yt-spinner">
      <img src="/yts/img/pixel-vfl3z5WfW.gif" class="yt-spinner-img" alt="Loading icon">

Loading...
  </p>
</div></div></span>

        <button onclick="_toggleclass(this,'yt-uix-expander-collapsed');return false;" type="button" id="watch-mfu-button" class="yt-uix-expander-collapsed yt-uix-button yt-uix-button-default" data-button-toggle="true" data-video-user-id="<?php echo yt_h($videoAuthorId ?? '') ?>" data-button-menu-id="some-nonexistent-menu" data-video-id="<?php echo yt_h($video_id) ?>" data-button-action="yt.www.watch.watch5.handleToggleMoreFromUser" role="button"><span class="yt-uix-button-content"><?php echo yt_h(videoCountLabel($channelVideoCount ?? '')) ?> </span><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""></button>
        <?php if (!empty($showPlayerToggle)): ?>
        <button onclick="window.location.href='/testtube/changeplayer';" type="button" class="yt-uix-expander-collapsed yt-uix-button yt-uix-button-default" data-button-toggle="true" data-button-menu-id="some-nonexistent-menu" role="button"><span class="yt-uix-button-content"><?php echo yt_h($togglePText ?? '') ?></span></button>
        <?php endif; ?>
        <?php if (!empty($showAnnotationsBtn)): ?>
        <button onclick="(function(){var C='oldpipe_flags',v={},m=document.cookie.match(new RegExp('(?:^|; )'+C+'=([^;]*)'));try{if(m)v=JSON.parse(decodeURIComponent(m[1]))||{};}catch(e){}if(v.show_annotations===false){delete v.show_annotations;}else{v.show_annotations=false;}document.cookie=C+'='+encodeURIComponent(JSON.stringify(v))+'; path=/; max-age=31536000; SameSite=Lax';location.reload();})();return false;" type="button" id="watch-toggle-annotations" class="yt-uix-expander-collapsed yt-uix-button yt-uix-button-default" role="button"><span class="yt-uix-button-content"><?php echo flag('show_annotations') ? 'Hide annotations' : 'Show annotations'; ?></span></button>
        <?php endif; ?>
    </div>

    <div id="watch-more-from-user" class="collapsed">
      <div id="watch-channel-discoverbox" class="yt-rounded">
        <span id="watch-channel-loading">Loading...</span>
      </div>
    </div>

  </div>

  </div>
<div id="watch-video-container">
    <div id="watch-video" >
          <script>
if (window.yt.timing) {yt.timing.tick("bf");}    </script>

          <div id="watch-player" class="<?php echo !empty($useFlashPlayer) ? 'flash-player' : 'html5-player' ?>"></div>
<?php if (!empty($useFlashPlayer)): ?>
    <script>
      (function() {
        var swf = <?php echo json_encode($swfEmbedHtml ?? '', $ytJsonFlags) ?>;
        document.getElementById('watch-player').innerHTML = swf;
      })()
    </script>
<?php endif; ?>

      <div id="watch-video-extra">
        
      </div>
    </div>
  </div>
  <div id="watch-main-container">
    <div id="watch-main">
      <div id="watch-panel">
            <div class="yt-alert yt-alert-default yt-alert-warn hid " id="flash10-promo-div">  <div class="yt-alert-icon">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon">
  </div>
<div class="yt-alert-buttons"><button type="button" class="close yt-uix-close yt-uix-button yt-uix-button-close" onclick="yt.flash.dismissFlashUpgradePromo();return false;" data-close-parent-class="yt-alert" role="button"><span class="yt-uix-button-content">Close </span></button></div><div class="yt-alert-content" role="alert">    <span class="yt-alert-vertical-trick"></span>
    <div class="yt-alert-message">
            Upgrade to the latest Flash Player for improved playback performance. <a href="http://www.adobe.com/go/getflashplayer/" onmousedown="urchinTracker('/Events/VideoWatch/GetFlashUpgrade');">Upgrade now</a> or <a href="//support.google.com/youtube/bin/answer.py?answer=95402">more info</a>.
    </div>
</div></div>

  <?php if (!empty($ytIsVideoOwner)): ?>
  <div id="watch-privacy-contain">
      <div id="eow-privacy">
        <div class="yt-alert yt-alert-default yt-alert-warn  " id="watch-video-notification-alert"><div class="yt-alert-buttons"></div><div class="yt-alert-content" role="alert">    <span class="yt-alert-vertical-trick"></span>
    <div class="yt-alert-message">
            This video is public.
    </div>
</div></div>
      </div>
    </div>
<?php endif; ?>
  
<div id="watch-actions">
  <?php if (empty($videoisLive)): ?> 
          <div id="watch-actions-right">
    <span class="watch-view-count">
      <strong><?php echo ($viewCount !== null && $viewCount !== '' && ctype_digit((string)$viewCount)) ? number_format((int)$viewCount, 0, '.', ',') : yt_h((string)($viewCount ?? '')) ?></strong>
    </span>
    <button title="Show video statistics" type="button" id="watch-insight-button" class="yt-uix-tooltip yt-uix-tooltip-reverse yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" data-button-action="yt.www.watch.actions.stats" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-insight" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Show video statistics"><span class="yt-uix-button-valign"></span></span></button>
  </div>
  <?php else: ?>
    <div class="concurrent-viewers hid" id="watch-actions-right">
    <span class="watch-view-count">
      <strong>
        <span class="concurrent-viewers-number" data-video-id="<?php echo yt_h($video_id); ?>"></span>
      </strong>
watching now
    </span>
  </div>
  <?php endif; ?>

        <?php
  $__ur = $userVideoRating ?? null;
  $__likeCls = 'start yt-uix-tooltip-reverse yt-uix-button yt-uix-button-default yt-uix-tooltip';
  $__disCls  = 'end yt-uix-tooltip-reverse yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty';
  if ($__ur === 'like')    $__likeCls .= ' yt-uix-button-toggled';
  if ($__ur === 'dislike') $__disCls  .= ' yt-uix-button-toggled';
?>
<span id="watch-like-unlike" class="yt-uix-button-group <?php echo $__ur === 'like' ? 'liked' : ($__ur === 'dislike' ? 'unliked' : '') ?>" data-button-toggle-group="optional"><button title="I like this" type="button" class="<?php echo $__likeCls ?>" id="watch-like" data-button-toggle="true" data-button-action="yt.www.watch.actions.like" data-user-rating="<?php echo yt_h((string)($__ur ?? '')) ?>" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-like" src="/yts/img/pixel-vfl3z5WfW.gif" alt="I like this"><span class="yt-uix-button-valign"></span></span><span class="yt-uix-button-content">Like </span></button><button title="I dislike this" type="button" class="<?php echo $__disCls ?>" id="watch-unlike" data-button-toggle="true" data-button-action="yt.www.watch.actions.unlike" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-unlike" src="/yts/img/pixel-vfl3z5WfW.gif" alt="I dislike this"><span class="yt-uix-button-valign"></span></span></button></span>

  <?php if (!empty($ytLoggedIn)): ?>
  <button title="Add to favorites or playlist" type="button" class="addto-button watch show-label yt-uix-tooltip-reverse yt-uix-button yt-uix-button-default yt-uix-tooltip" id="watch-addto-button" data-addto-trigger="1" data-video-ids="<?php echo yt_h($video_id) ?>" data-feature="watch" role="button"><img class="yt-uix-button-icon yt-uix-button-icon-addto" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Add to favorites or playlist"><span class="yt-uix-button-content"><span class="addto-label">Add to</span> </span><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""></button>
  <?php else: ?>
  <button type="button" class="yt-uix-tooltip-reverse  yt-uix-button yt-uix-button-default yt-uix-tooltip" title="Add to favorites or playlist" data-upsell="playlist" data-button-action="yt.www.watch.actions.addto" role="button"><span class="yt-uix-button-content"><span class="addto-label">Add to</span> </span></button>
  <?php endif; ?>

    <button title="Share or embed this video" type="button" class="yt-uix-tooltip-reverse yt-uix-button yt-uix-button-default yt-uix-tooltip" id="watch-share" data-button-action="yt.www.watch.actions.share" role="button"><span class="yt-uix-button-content">Share </span></button>

    <button title="Flag as inappropriate" type="button" class="yt-uix-tooltip-reverse  yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" id="watch-flag" data-button-action="yt.www.watch.actions.flag" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-watch-flag" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Flag as inappropriate"><span class="yt-uix-button-valign"></span></span></button>

      <button title="Interactive Transcript" type="button" class="yt-uix-tooltip-reverse yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" id="watch-transcript" data-button-action="yt.www.watch.actions.transcript" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-transcript" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Interactive Transcript"><span class="yt-uix-button-valign"></span></span></button>

  </div>

  <div id="watch-actions-area-container" class="hid">
    <div id="watch-actions-area" class="yt-rounded">
        <div id="watch-actions-loading" class="watch-actions-panel hid">
Loading...
  </div>
      <div id="watch-actions-logged-out" class="watch-actions-panel hid">
      <div class="yt-alert yt-alert-naked yt-alert-warn  ">  <div class="yt-alert-icon">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon">
  </div>
<div class="yt-alert-buttons"></div><div class="yt-alert-content" role="alert">    <span class="yt-alert-vertical-trick"></span>
    <div class="yt-alert-message">
              <strong><a href="/ServiceLogin?continue=<?php echo rawurlencode('/watch?v=' . $video_id); ?>">Sign in</a> or <a href="/signup?next=%2Fwatch%3Fv%3D<?php echo yt_h($video_id) ?>">sign up</a> now!
</strong>

    </div>
</div></div>
  </div>

    <div id="watch-actions-error" class="watch-actions-panel hid">
    <div class="yt-alert yt-alert-naked yt-alert-error  ">  <div class="yt-alert-icon">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon">
  </div>
<div class="yt-alert-buttons"></div><div class="yt-alert-content" role="alert" id="watch-error-string"></div></div>
  </div>

  <div id="watch-actions-addto" class="watch-actions-panel hid"></div>

    <div id="watch-actions-share" class="watch-actions-panel hid">
    <div id="watch-actions-share-loading">
Loading...
    </div>
    <div id="watch-actions-share-panel" class="hid"></div>
  </div>

<?php if (empty($videoisLive)): ?> 
      <div id="watch-actions-transcript" class="watch-actions-panel hid">
      <div id="caption-line-template" class="hid">
    <div class="caption-line-time">
      <div class="caption-line-start">__start__</div>
    </div>
    <div class="editable-line-text">
      <span class="editable-line-text-original">__original__</span>
      <label class="editable-line-text-current hid">__current__</label>
      <textarea class="editable-line-text-input hid">__input__</textarea>
    </div>
  </div>

    <div id="watch-transcript-container" >
      <div id="watch-transcript-not-found" class="hid">
The interactive transcript could not be loaded.
      </div>

    </div>
  </div>
<?php endif; ?>

  <div id="watch-actions-ajax" class="watch-actions-panel hid"></div>

  <div class="close">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="close-button" onclick="yt.www.watch.actions.hide();">
  </div>

    </div>
  </div>

  <div id="watch-info">
      <div id="watch-description" class="yt-uix-expander  yt-uix-expander-collapsed" data-expander-action="yt.www.watch.watch5.handleToggleDescription">
    <div id="watch-description-clip">
      <p id="watch-uploader-info">
        <?php if (empty($videoisLive)): ?>
<?php if (!empty($isPremiered)): ?>
Premiered by <a href="<?php echo yt_h($videoAuthorUrl ?? '') ?>" class="yt-uix-sessionlink yt-user-name author" rel="author" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" dir="ltr"><?php echo yt_h($videoAuthor ?? '') ?></a> on <span id="eow-date" class="watch-video-date" ><?php echo yt_h($premieredDate ?? '') ?></span>
<?php else: ?>
Uploaded by <a href="<?php echo yt_h($videoAuthorUrl ?? '') ?>" class="yt-uix-sessionlink yt-user-name author" rel="author" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" dir="ltr"><?php echo yt_h($videoAuthor ?? '') ?></a> on <span id="eow-date" class="watch-video-date" ><?php echo yt_h($videoDate ?? '') ?></span>
<?php endif; ?>
<?php else: ?>
  Streamed live on <span id="eow-date" class="watch-video-date" ><?php echo yt_h($videoDate ?? '') ?></span> by <a href="<?php echo yt_h($videoAuthorUrl ?? '') ?>" class="yt-uix-sessionlink yt-user-name author" rel="author" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" dir="ltr"><?php echo yt_h($videoAuthor ?? '') ?></a>
<?php endif; ?>      </p>
      <div id="watch-description-text">
        <p id="eow-description" ><?php echo yt_sanitize_description((string)($videoDescriptionHTML ?? '')) ?></p>
      </div>
        <div id="watch-description-extras">
    <h4>
Category:
    </h4>
        <p id="eow-category"><a href="/<?php echo rawurlencode((string)$videoCategory) ?>"><?php echo yt_h($videoCategory) ?></a></p>
<?php if (!empty($videoTags)): ?>
      <h4>
Tags:
      </h4>
        <ul id="eow-tags" class="watch-info-tag-list">
    <li><a href="/results?search_query=<?php echo rawurlencode((string)$videoTags) ?>&search=tag"><?php echo yt_h((string)$videoTags) ?></a></li>
  </ul>
<?php endif; ?>
      <h4>License:</h4>
        <p id="eow-reuse">
<a href="/t/creative_commons" target="_blank">Creative Commons Attribution license</a> (reuse allowed)
  </p>

  </div>

    </div>

      <ul id="watch-description-extra-info">
      <li>
            <div class="video-extras-sparkbars">
    <div class="video-extras-sparkbar-likes" style="width: <?php echo yt_h((string)($likePercent ?? 0)) ?>%"></div>
    <div class="video-extras-sparkbar-dislikes" style="width: <?php echo yt_h((string)($dislikePercent ?? 0)) ?>%"></div>
  </div>
  <span class="video-extras-likes-dislikes">
    <span class="likes"><?php echo yt_h((string)($likeCount ?? 0)) ?></span> likes, <span class="dislikes"><?php echo yt_h((string)($dislikeCount ?? 0)) ?></span> dislikes
  </span>

      </li>

      <li class="watch-extra-info-long">
          <img class="metadata-icon source-videos" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Source videos:">
  <span class="metadata-info link-list">
Source videos:
    <span id="watch-source-videos-list">Loading...</span>
  </span>
  <a class="attribution-link" href="/attribution?v=<?php echo yt_h($video_id) ?>">View attributions »</a>

      </li>
  </ul>

        <div class="yt-horizontal-rule "><span class="first"></span><span class="second"></span><span class="third"></span></div>

  <div id="watch-description-toggle" class="yt-uix-expander-head">
    <div id="watch-description-expand" class="expand">
      <button type="button" class="metadata-inline yt-uix-button yt-uix-button-text"  role="button"><span class="yt-uix-button-content">Show more <img src="/yts/img/pixel-vfl3z5WfW.gif" alt="Show more">
 </span></button>
    </div>
    <div id="watch-description-collapse" class="collapse">
      <button type="button" class="metadata-inline yt-uix-button yt-uix-button-text"  role="button"><span class="yt-uix-button-content">Show less <img src="/yts/img/pixel-vfl3z5WfW.gif" alt="Show less">
 </span></button>
    </div>
  </div>

  </div> 

  </div>

  <?php if (!empty($ytIsVideoOwner)): ?>
      <form action="/watch_inlineedit_ajax?action_save_video=1" method="POST" id="watch-video-info-form" class="hid">
    <input type="hidden" name="session_token" value="<?php echo yt_h(yt_session_token()); ?>">
    <input name="video_id" value="<?php echo yt_h($video_id); ?>" type="hidden">
    <input name="ignore_broadcast_settings" value="0" type="hidden">

    <p class="yt">
      <label class="yt-uix-form-label">
Description:
        <span class="yt-uix-form-input-container "><textarea class="yt-uix-form-textarea " name="field_myvideo_descr" rows="6"><?php echo yt_h($videoDescription ?? ''); ?></textarea></span>
      </label>
    </p>
    <p class="yt">
      <label class="yt-uix-form-label">
Category:<br>
        <span class="yt-uix-form-input-select "><span class="yt-uix-form-input-select-content"><img src="/yts/img/pixel-vfl3z5WfW.gif" class="yt-uix-form-input-select-arrow"><span class="yt-uix-form-input-select-value"><?php echo yt_h($videoCategory ?? 'People & Blogs'); ?></span></span><select class="yt-uix-form-input-select-element " name="field_myvideo_categories">
    <option value="2"<?php echo (($videoCategoryId ?? '')==='2')?' selected':''; ?>>Autos & Vehicles</option>
    <option value="23"<?php echo (($videoCategoryId ?? '')==='23')?' selected':''; ?>>Comedy</option>
    <option value="27"<?php echo (($videoCategoryId ?? '')==='27')?' selected':''; ?>>Education</option>
    <option value="24"<?php echo (($videoCategoryId ?? '')==='24')?' selected':''; ?>>Entertainment</option>
    <option value="1"<?php echo (($videoCategoryId ?? '')==='1')?' selected':''; ?>>Film & Animation</option>
    <option value="20"<?php echo (($videoCategoryId ?? '')==='20')?' selected':''; ?>>Gaming</option>
    <option value="26"<?php echo (($videoCategoryId ?? '')==='26')?' selected':''; ?>>Howto & Style</option>
    <option value="10"<?php echo (($videoCategoryId ?? '')==='10')?' selected':''; ?>>Music</option>
    <option value="25"<?php echo (($videoCategoryId ?? '')==='25')?' selected':''; ?>>News & Politics</option>
    <option value="29"<?php echo (($videoCategoryId ?? '')==='29')?' selected':''; ?>>Nonprofits & Activism</option>
    <option value="22"<?php echo (($videoCategoryId ?? '')==='22' || ($videoCategoryId ?? '')==='')?' selected':''; ?>>People & Blogs</option>
    <option value="15"<?php echo (($videoCategoryId ?? '')==='15')?' selected':''; ?>>Pets & Animals</option>
    <option value="28"<?php echo (($videoCategoryId ?? '')==='28')?' selected':''; ?>>Science & Technology</option>
    <option value="17"<?php echo (($videoCategoryId ?? '')==='17')?' selected':''; ?>>Sports</option>
    <option value="19"<?php echo (($videoCategoryId ?? '')==='19')?' selected':''; ?>>Travel & Events</option>
</select></span>
      </label>
    </p>
      <p class="yt">
        <label class="yt-uix-form-label">
License:<br>
          <span class="yt-uix-form-input-select "><span class="yt-uix-form-input-select-content"><img src="/yts/img/pixel-vfl3z5WfW.gif" class="yt-uix-form-input-select-arrow"><span class="yt-uix-form-input-select-value">Standard YouTube License</span></span><select class="yt-uix-form-input-select-element " name="reuse">
  <option value="all_rights_reserved" selected>Standard YouTube License</option>
  <option value="creative_commons">Creative Commons Attribution license (reuse allowed)</option>
</select></span>
        </label>
      </p>
    <p class="yt">
      <label class="yt-uix-form-label">
Privacy:<br>
        <span class="yt-uix-form-input-select "><span class="yt-uix-form-input-select-content"><img src="/yts/img/pixel-vfl3z5WfW.gif" class="yt-uix-form-input-select-arrow"><span class="yt-uix-form-input-select-value">Public</span></span><select class="yt-uix-form-input-select-element " name="privacy">
  <option value="public" selected>Public</option>
  <option value="private">Private</option>
  <option value="unlisted">Unlisted</option>
</select></span>
      </label>
    </p>
   <p class="yt">
      <button type="submit" class=" yt-uix-button yt-uix-button-primary" role="button"><span class="yt-uix-button-content">Save </span></button>
      <button type="button" id="watch-video-info-reset" class=" yt-uix-button yt-uix-button-default" role="button"><span class="yt-uix-button-content">Cancel </span></button>
    </p>
  </form>
<?php endif; ?>

<div id="watch-discussion">
  <?php if (empty($comments_enabled)): ?>
          <div id="comments-view" class="comments-disabled">
    <div class="comments-section">
      <h4>All Comments</h4>
      <div class="comments-disabled-message">
        <img src="/yts/img/icon_comments_disabled-vflxokpZC.png">
          <span>Comments are disabled for this video.</span>
      </div>
    </div>
  </div>
      <?php endif; ?>

      <?php if (!empty($comments_enabled)): ?>
        <div id="comments-view" data-type="highlights" class="">

                <?php if (!empty($ytCommentsTree['top'])): ?>
          <div class="comments-section">
      <h4>
          <strong>Top Comments</strong>
  </h4>
      <ul class="comment-list" id="comments-top-list">
<?php foreach ($ytCommentsTree['top'] as $__c): yt_comment_item($__c, $ytCommentsTree['authors'], (string)$__c['id'], false, $ytCommentsLoggedIn, $video_id, 'top'); endforeach; ?>
  </ul>
  </div>
<?php endif; ?>


          <div class="comments-section" >
      <h4>
          <strong>All Comments</strong><?php
            $__ccRaw = trim((string)($commentsCount ?? ''));
            if ((int)($commentsCountInt ?? 0) > 0 || $__ccRaw !== ''):
                $__ccDisplay = preg_match('/[KMB]\s*$/i', $__ccRaw)
                    ? $__ccRaw
                    : (((int)($commentsCountInt ?? 0) > 0) ? yt_format_comment_count((int)$commentsCountInt) : $__ccRaw);
          ?> (<?php echo yt_h($__ccDisplay) ?>)<?php endif; ?>

        <a class="comments-section-see-all" href="/all_comments?v=<?php echo yt_h($video_id) ?>">
see all
        </a>
  </h4>

          <?php if (!empty($ytLoggedIn)): ?>
        <div class="comments-post-container clearfix">
          <form class="comments-post" method="post" action="/comment_servlet?add_comment=1">
    <div class="yt-alert yt-alert-default yt-alert-error hid comments-post-message" style="display:none">  <div class="yt-alert-icon">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon">
  </div>
<div class="yt-alert-buttons"></div><div class="yt-alert-content" role="alert"><span class="yt-alert-vertical-trick"></span><div class="yt-alert-message"></div></div></div>

    <input type="hidden" name="session_token" value="<?php echo yt_h(yt_session_token()) ?>">
    <input type="hidden" name="video_id" value="<?php echo yt_h($video_id) ?>">

    <input type="hidden" name="form_id" value="">
    <input type="hidden" name="source" value="w">
    <input type="hidden" value="" name="reply_parent_id">

<a href="<?php echo yt_h($ytUserChannel ?? '/') ?>" class="yt-user-photo comments-post-profile"><span class="video-thumb ux-thumb yt-thumb-square-46 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="<?php echo yt_h($ytUserAvatar ?? '/dynamic/pfp/default.png') ?>" alt="<?php echo yt_h($ytUserName ?? '') ?>" width="46" onerror="this.onerror=null;this.src='/dynamic/pfp/default.png'"><span class="vertical-align"></span></span></span></span></a><div class="comments-textarea-container" onclick="yt.www.comments.initForm(this, true, false);"><img src="/yts/img/pixel-vfl3z5WfW.gif" alt="" class="comments-textarea-tip"><label class="comments-textarea-label">Respond to this video...</label>  <div class="yt-uix-form-input-fluid yt-grid-fluid ">
      <textarea id="" class="yt-uix-form-textarea comments-textarea" onfocus="yt.www.comments.initForm(this, false, false);" name="comment"></textarea>

  </div>
</div>
    <p class="comments-remaining" data-max-count="500">
<span class="comments-remaining-count" data-max-count="500"></span> characters remaining
    </p>
    <p class="comments-threshold-countdown hid">
<span class="comments-threshold-count"></span> seconds remaining before you can post
    </p>
    <p class="comments-post-buttons">
<button type="submit" class="comments-post yt-uix-button yt-uix-button-default" role="button"><span class="yt-uix-button-content">Post </span></button>    </p>
  </form>

    </div>
      <?php else: ?>
          <div class="comments-post-container clearfix">
        <div class="comments-post-alert">
          <a href="/ServiceLogin?continue=<?php echo rawurlencode('/watch?v=' . $video_id); ?>">Sign In</a> or <a href="/signup?next=%2Fwatch%3Fv%3D<?php echo yt_h($video_id) ?>">Sign Up</a><span class="comments-post-form-rollover-text"> now to post a comment!</span>

        </div>
    </div>
      <?php endif; ?>

        <ul class="comment-list" id="comments-all-list">
<?php foreach ($ytCommentsTree['tops'] as $__c):
    $__cid = (string)$__c['id'];
    yt_comment_item($__c, $ytCommentsTree['authors'], $__cid, false, $ytCommentsLoggedIn, $video_id, 'all', (string)($__c['replyParams'] ?? ''));
    foreach (($ytCommentsTree['children'][$__cid] ?? []) as $__r):
        yt_comment_item($__r, $ytCommentsTree['authors'], $__cid, true, $ytCommentsLoggedIn, $video_id, 'all', (string)($__c['replyParams'] ?? ''));
    endforeach;
endforeach; ?>
  </ul>

  </div>

          <div class="comments-section">
      <div class="comments-pagination" data-ajax-enabled="true">
<?php
  $__pageSize = 10;
  $__totalComments = (int)($commentsCountInt ?? 0);
  if ($__totalComments <= 0) {
      $__totalComments = count($ytCommentsTree['tops'] ?? []);
      foreach (($ytCommentsTree['children'] ?? []) as $__ch) $__totalComments += count($__ch);
  }
  $__totalPages = max(1, (int)ceil($__totalComments / $__pageSize));
  $__currentPage = 1;
  if (!empty($_GET['page']) && ctype_digit((string)$_GET['page'])) {
      $__currentPage = max(1, min($__totalPages, (int)$_GET['page']));
  }
  $__window = 7;
  $__startPage = max(1, $__currentPage - (int)floor(($__window - 1) / 2));
  $__endPage = min($__totalPages, $__startPage + $__window - 1);
  if ($__endPage - $__startPage + 1 < $__window) {
      $__startPage = max(1, $__endPage - $__window + 1);
  }
?>
    <div class="yt-uix-pager" role="navigation">
<?php if ($__totalPages > 1): ?>
<?php for ($__p = $__startPage; $__p <= $__endPage; $__p++): ?>
<a href="/all_comments?v=<?php echo yt_h($video_id) ?>&page=<?php echo $__p ?>" class="yt-uix-button yt-uix-pager-button yt-uix-sessionlink yt-uix-button-default<?php echo $__p === $__currentPage ? ' yt-uix-button-toggled' : '' ?>" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" data-page="<?php echo $__p ?>" aria-label="Go to page <?php echo $__p ?>"><span class="yt-uix-button-content"><?php echo $__p ?></span></a>
<?php endfor; ?>
<?php if ($__currentPage < $__totalPages): ?>
<a href="/all_comments?v=<?php echo yt_h($video_id) ?>&page=<?php echo ($__currentPage + 1) ?>" class="yt-uix-button yt-uix-pager-button yt-uix-sessionlink yt-uix-button-default" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D" data-page="<?php echo ($__currentPage + 1) ?>" id="comments-next-button"><span class="yt-uix-button-content">Next »</span></a>
<?php endif; ?>
<?php endif; ?>
    </div>

      </div>
  </div>

      <ul>
    <li class="hid" id="parent-comment-loading"> Loading comment...</li>
  </ul>

    <div id="comments-loading" class="hid">Loading...</div>
  </div>
      <?php endif; ?>

  </div>

      </div>
 <div id="watch-sidebar">

      <div class="watch-sidebar-section">
        <ul id="watch-related" class="video-list watch-sidebar-body">
<?php foreach (($relatedVideos ?? []) as $rel): ?>
  <?php $relId = preg_match('/^[A-Za-z0-9_-]{11}$/', (string)($rel['id'] ?? '')) ? (string)$rel['id'] : ''; ?>
            <li class="video-list-item">
              <a href="/watch?v=<?php echo yt_h($relId) ?>" class="related-video yt-uix-contextlink yt-uix-sessionlink" data-sessionlink="feature=related"><span class="ux-thumb-wrap contains-addto "><span class="video-thumb ux-thumb yt-thumb-default-120 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="<?php echo yt_h(($rel['thumbnail'] ?? '') !== '' ? $rel['thumbnail'] : ('https://i.ytimg.com/vi/' . $relId . '/mqdefault.jpg')) ?>" alt="<?php echo yt_h($rel['title'] ?? '') ?>" data-thumb="<?php echo yt_h($rel['thumbnail'] ?? '') ?>" width="120" ><span class="vertical-align"></span></span></span></span><?php if (trim((string)($rel['duration'] ?? '')) !== ''): ?><span class="video-time"><?php echo yt_h((string)$rel['duration']) ?></span><?php endif; ?>
  <button title="Watch Later" type="button" class="addto-button video-actions spf-nolink addto-watch-later-button-sign-in yt-uix-button yt-uix-button-default yt-uix-button-short yt-uix-tooltip" data-button-menu-id="shared-addto-watch-later-login" data-video-ids="<?php echo yt_h($relId) ?>" role="button"><span class="yt-uix-button-content">  <img src="/yts/img/pixel-vfl3z5WfW.gif" alt="Watch Later">
 </span><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""></button>
</span><span dir="ltr" class="title" title="<?php echo yt_h($rel['title'] ?? '') ?>"><?php echo yt_h($rel['title'] ?? '') ?></span><?php if (trim((string)($rel['author'] ?? '')) !== ''): ?><span class="stat attribution">by <span class="yt-user-name " dir="ltr"><?php echo yt_h((string)$rel['author']) ?></span></span><?php endif; ?><span class="stat view-count"><?php
    if (function_exists('format_view_count')) {
        echo yt_h(format_view_count($rel['views'] ?? ''));
    } else {
        $n = (int)preg_replace('/\D/', '', (string)($rel['views'] ?? ''));
        if ($n <= 0)      echo 'No views';
        elseif ($n === 1) echo '1 view';
        else              echo number_format($n, 0, '.', ',') . ' views';
    }
?></span>
              </a>
            </li>
<?php endforeach; ?>
        </ul>
          <ul id="watch-more-related" class="video-list hid">
            <li id="watch-more-related-loading">
Loading more suggestions...
            </li>
          </ul>
          <div class="watch-sidebar-foot">
            <p class="content">
              <button type="button" id="watch-more-related-button" class=" yt-uix-button yt-uix-button-default" role="button"><span class="yt-uix-button-content">Load more suggestions </span></button>
            </p>
          </div>
      </div>

            <span class="yt-vertical-rule-main"></span>
    <span class="yt-vertical-rule-corner-top"></span>
    <span class="yt-vertical-rule-corner-bottom"></span>

      </div>
      <div class="clear"></div>
    </div>
      <div style="visibility: hidden; height: 0px; padding: 0px; overflow: hidden;">

  </div>

  </div>
</div>

    </div>
  </div>

<?php require_once ($_SERVER['DOCUMENT_ROOT'] . '/views/footer.php'); ?>

<?php if (!empty($GLOBALS['watchPlaylistDebug'])): ?><!-- PLDEBUG <?php echo str_replace('--', '- -', json_encode($GLOBALS['watchPlaylistDebug'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)) ?> -->
<?php endif; ?>  <div id="playlist-bar" class="<?php echo empty($watchPlaylist) ? 'hid passive editable' : 'active autoplay-on shuffle-off max' ?>" style="<?php echo empty($watchPlaylist) ? '' : 'display:block;visibility:visible;' ?>" data-video-url="/watch?v=&playnext=1&list=<?php echo empty($watchPlaylist) ? 'QL' : yt_h($watchPlaylist['id']) ?>" data-list-id="<?php echo empty($watchPlaylist) ? '' : yt_h($watchPlaylist['id']) ?>" data-list-type="<?php echo empty($watchPlaylist) ? 'QL' : 'PL' ?>">
    <div id="playlist-bar-bar-container">
      <div id="playlist-bar-bar">
        <div class="yt-alert yt-alert-naked yt-alert-success hid " id="playlist-bar-notifications">  <div class="yt-alert-icon">
    <img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon">
  </div>
<div class="yt-alert-content" role="alert"></div></div>
<span id="playlist-bar-info"><span class="playlist-bar-active playlist-bar-group"><button title="Previous video" type="button" id="playlist-bar-prev-button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty"  role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-prev" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Previous video"><span class="yt-uix-button-valign"></span></span></button><span class="playlist-bar-count"><span class="playing-index"><?php echo (int)($watchPlaylist['index'] ?? 0) ?></span> / <span class="item-count"><?php echo (int)($watchPlaylist['count'] ?? 0) ?></span></span><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty" id="playlist-bar-next-button"  role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-next" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="yt-uix-button-valign"></span></span></button></span><span class="playlist-bar-active playlist-bar-group"><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-button-empty" id="playlist-bar-autoplay-button" data-button-toggle="true" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-autoplay" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="yt-uix-button-valign"></span></span></button><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-button-empty" id="playlist-bar-shuffle-button" data-button-toggle="true" role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-shuffle" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="yt-uix-button-valign"></span></span></button></span><span class="playlist-bar-passive playlist-bar-group"><button title="Play videos" type="button" id="playlist-bar-play-button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-default yt-uix-tooltip yt-uix-button-empty"  role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-play" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Play videos"><span class="yt-uix-button-valign"></span></span></button><span class="playlist-bar-count"><span class="item-count"><?php echo (int)($watchPlaylist['count'] ?? 0) ?></span></span></span><span id="playlist-bar-title" class="yt-uix-button-group"><span class="playlist-title"><?php echo !empty($watchPlaylist) ? yt_h($watchPlaylist['title'] ?? '') : 'Unsaved Playlist' ?></span></span></span>
        <a id="playlist-bar-lists-back" href="#">
Return to active list
        </a>

<span id="playlist-bar-controls"><span class="playlist-bar-group"><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked  yt-uix-button yt-uix-button-text yt-uix-button-empty" id="playlist-bar-toggle-button"  role="button"><span class="yt-uix-button-icon-wrapper"><img class="yt-uix-button-icon yt-uix-button-icon-playlist-bar-toggle" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="yt-uix-button-valign"></span></span></button></span><span class="playlist-bar-group"><button type="button" class="yt-uix-tooltip yt-uix-tooltip-masked yt-uix-button-reverse flip yt-uix-button yt-uix-button-text" data-button-menu-id="playlist-bar-options-menu" data-button-has-sibling-menu="true" role="button"><span class="yt-uix-button-content">Options </span><img class="yt-uix-button-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""></button></span></span>      </div>
    </div>

<div id="playlist-bar-tray-container"><div id="playlist-bar-tray" class="yt-uix-slider yt-uix-slider-fluid"><button class="yt-uix-button playlist-bar-tray-button yt-uix-button-default yt-uix-slider-prev" onclick="return false;"><img class="yt-uix-slider-prev-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Previous video"></button><button class="yt-uix-button playlist-bar-tray-button yt-uix-button-default yt-uix-slider-next" onclick="return false;"><img class="yt-uix-slider-next-arrow" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Next video"></button><div class="yt-uix-slider-body"><div id="playlist-bar-tray-content" class="yt-uix-slider-slide"><ol class="video-list"><?php if (!empty($watchPlaylist)): foreach ($watchPlaylist['items'] as $plIt): ?><li class="playlist-bar-item yt-uix-slider-slide-unit<?php echo !empty($plIt['selected']) ? ' playlist-bar-item-playing' : '' ?>" data-video-id="<?php echo yt_h($plIt['id']) ?>"><a href="/watch?v=<?php echo rawurlencode((string)$plIt['id']) ?>&list=<?php echo rawurlencode((string)$watchPlaylist['id']) ?>&index=<?php echo (int)$plIt['position'] ?>" title="<?php echo yt_h($plIt['title']) ?>" class="yt-uix-sessionlink"><span class="video-thumb ux-thumb yt-thumb-default-106 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="//i.ytimg.com/vi/<?php echo rawurlencode((string)$plIt['id']) ?>/default.jpg" alt="<?php echo yt_h($plIt['title']) ?>" width="106"><span class="vertical-align"></span></span></span></span><span class="screen"></span><span class="count"><strong><?php echo (int)$plIt['position'] ?></strong></span><span class="play"><img src="/yts/img/pixel-vfl3z5WfW.gif"></span><span class="now-playing">Now playing</span><span dir="ltr" class="title"><span><?php echo yt_h($plIt['title']) ?>  <?php if (($plIt['author'] ?? '') !== ''): ?><span class="uploader">by <?php echo yt_h($plIt['author']) ?></span><?php endif; ?>
</span></span></a></li><?php endforeach; endif; ?></ol><ol id="playlist-bar-help"<?php echo !empty($watchPlaylist) ? ' class="hid"' : '' ?>><li class="empty playlist-bar-help-message">Your queue is empty. Add videos to your queue using this button: <img src="/yts/img/pixel-vfl3z5WfW.gif" class="addto-button-help"><br> or <a href="/ServiceLogin?continue=<?php echo rawurlencode('/watch?v=' . $video_id); ?>">sign in</a> to load a different list.</li></ol></div><div class="yt-uix-slider-shade-left"></div><div class="yt-uix-slider-shade-right"></div></div></div><div id="playlist-bar-save"></div><div id="playlist-bar-lists" class="dark-lolz"></div><div id="playlist-bar-loading"><img src="/yts/img/pixel-vfl3z5WfW.gif" alt="Loading..."><span id="playlist-bar-loading-message">Loading...</span><span id="playlist-bar-saving-message" class="hid">Saving...</span></div><div id="playlist-bar-template" style="display: none;" data-video-thumb-url="//i4.ytimg.com/vi/__video_encrypted_id__/default.jpg"><!--<li class="playlist-bar-item yt-uix-slider-slide-unit __classes__" data-video-id="__video_encrypted_id__"><a href="__video_url__" title="__video_title__" class="yt-uix-sessionlink" data-sessionlink="ei=CJ6l17ndhLQCFeOCRAodBDLN_A%3D%3D&amp;feature=BFa"><span class="video-thumb ux-thumb yt-thumb-default-106 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="/yts/img/pixel-vfl3z5WfW.gif" alt="__video_title__" data-thumb-manual="true" data-thumb="__video_thumb_url__" width="106" ><span class="vertical-align"></span></span></span></span><span class="screen"></span><span class="count"><strong>__list_position__</strong></span><span class="play"><img src="/yts/img/pixel-vfl3z5WfW.gif"></span><span class="yt-uix-button yt-uix-button-default delete"><img class="yt-uix-button-icon-playlist-bar-delete" src="/yts/img/pixel-vfl3z5WfW.gif" alt="Delete"></span><span class="now-playing">Now playing</span><span dir="ltr" class="title"><span>__video_title__  <span class="uploader">by __video_display_name__</span>
</span></span><span class="dragger"></span></a></li>--></div><div id="playlist-bar-next-up-template" style="display: none;"><!--<div class="playlist-bar-next-thumb"><span class="video-thumb ux-thumb yt-thumb-default-74 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner"><img src="//i4.ytimg.com/vi/__video_encrypted_id__/default.jpg" alt="Thumbnail" width="74" ><span class="vertical-align"></span></span></span></span></div>--></div></div>      <div id="playlist-bar-options-menu" class="hid">

    <div id="playlist-bar-extras-menu">
        <ul>
      <li><span class="yt-uix-button-menu-item" data-action="clear">
Clear all videos from this list
      </span></li>
  </ul>

    </div>

    <ul>
      <li><span class="yt-uix-button-menu-item" onclick="window.location.href='//support.google.com/youtube/bin/answer.py?answer=146749&hl=en-US'">Learn more</span></li>
    </ul>
  </div>

  </div>

    <div id="shared-addto-watch-later-login" class="hid">
      <a href="/ServiceLogin?continue=<?php echo rawurlencode('/watch?v=' . $video_id); ?>" >Sign in</a> to add this to a playlist

    </div>

  <style type="text/css">
  #shared-addto-menu { position: absolute; z-index: 1000002; background-color: #fff; color: #666; font: 12px arial, sans-serif; text-align: left; -webkit-box-sizing: content-box; box-sizing: content-box; }
  #shared-addto-menu .menu-panel, #shared-addto-menu textarea, #shared-addto-menu input { -webkit-box-sizing: content-box; box-sizing: content-box; }
  #shared-addto-menu .yt-uix-button-menu-item { display: block; cursor: pointer; white-space: nowrap; text-decoration: none; }
  #shared-addto-menu .yt-uix-button-menu-item.create-playlist { white-space: normal; }
  #shared-addto-menu.sign-in .yt-uix-button-menu-item { cursor: default; }
  #shared-addto-menu .yt-uix-button-menu-item.addto-hover { background: #555; color: #fff; }
  #shared-addto-menu .yt-uix-button-menu-item.addto-busy { opacity: .6; cursor: default; }
  #shared-addto-menu .playlists ul { margin: 0; padding: 0; }
  #shared-addto-menu .playlists .private-icon { margin-top: 1px; }
  #shared-addto-menu .playlists .yt-uix-button-menu-item { position: relative; }
  #shared-addto-menu .playlist-message .addto-message-row { display: block; margin: 0 8px; padding: 6px; color: #999; font-weight: normal; }
  #shared-addto-menu .loading-content img { display: inline-block; }
  #addto-list-saving-panel .loading-content { margin: 0 auto; }
  #shared-addto-menu .addto-success-icon { display: inline-block; width: 20px; height: 20px; margin-right: 6px; vertical-align: middle; border-radius: 3px; background-color: #4d7730; background-image: -webkit-linear-gradient(top, #74a446 0, #4d7730 100%); background-image: linear-gradient(to bottom, #74a446 0, #4d7730 100%); }
  #shared-addto-menu .addto-success-icon img { display: block; margin: 0; }
  #shared-addto-menu .panel-content .message { display: inline; vertical-align: middle; line-height: 23px; }
  #shared-addto-menu .panel-content .addto-title { display: inline-block; max-width: 125px; margin-top: 0; vertical-align: middle; color: #333; }
  #addto-note-saved-panel .panel-content, #addto-note-error-panel .panel-content, #addto-list-error-panel .panel-content, #addto-list-saving-panel .panel-content { text-align: center; }
  #addto-note-saved-panel .addto-success-icon { display: block; margin: 0 auto 5px; }
  #addto-note-saved-panel .panel-content .addto-title { max-width: none; }
  #addto-note-error-panel .message, #addto-list-error-panel .message { color: #666; font-weight: bold; }
  #addto-note-error-panel .show-menu-link, #addto-list-error-panel .show-menu-link { display: inline-block; margin-top: 4px; }
  #shared-addto-menu .addto-text-box label { cursor: text; }
  #shared-addto-menu .addto-text-box textarea { font: 12px arial, sans-serif; }
  #shared-addto-menu .addto-text-box textarea:focus { outline: 0; border-color: #4496e7; }
  #shared-addto-menu .yt-uix-char-counter-remaining.too-many { color: #f00; }
  #addto-create-panel .panel-content { margin: 8px 12px 0; }
  #addto-create-panel .addto-create-title { margin-bottom: 8px; color: #333; font-weight: bold; font-size: 12px; }
  #addto-create-panel .addto-create-input { display: block; width: 167px; padding: 6px 8px; border: 1px solid #b9b9b9; border-radius: 3px; background: #f4f4f4; color: #666; font: 12px arial, sans-serif; -webkit-box-shadow: inset 0 0 3px rgba(0,0,0,.3); box-shadow: inset 0 0 3px rgba(0,0,0,.3); }
  #addto-create-panel .addto-create-input:focus { outline: 0; border-color: #4496e7; }
  #addto-create-panel #addto-playlist-privacy-setting label { display: block; margin-bottom: 3px; cursor: default; }
  #addto-create-panel #addto-playlist-privacy-setting select { width: 185px; font: 12px arial, sans-serif; color: #555; }
  #addto-create-panel .addto-create-error { display: none; margin: 0 12px; color: #c00; font-size: 11px; }
  </style>
  <div id="shared-addto-menu" style="display: none;" class="hid<?php echo empty($ytLoggedIn) ? ' sign-in' : ''; ?>">
    <div class="addto-menu">
<?php if (empty($ytLoggedIn)): ?>
      <div id="addto-list-panel" class="menu-panel active-panel">
        <span class="yt-uix-button-menu-item yt-uix-tooltip sign-in" data-possible-tooltip="" data-tooltip-show-delay="750"><a href="/ServiceLogin?continue=<?php echo rawurlencode('/watch?v=' . $video_id); ?>" >Sign in</a> to add this to a playlist
</span>
      </div>
<?php else: ?>
      <div id="addto-list-loading-panel" class="menu-panel">
        <div class="loading-content"><img src="/yts/img/pixel-vfl3z5WfW.gif" alt=""> <span>Loading playlists...</span></div>
      </div>

      <div id="addto-list-panel" class="menu-panel active-panel">
        <span class="yt-uix-button-menu-item addto-watch-later" data-list-id="WL" data-list-name="Watch Later">Watch Later</span>
        <div class="playlists">
          <span class="addto-label">Add to:</span>
          <ul id="addto-playlist-list"></ul>
        </div>
        <span class="yt-uix-button-menu-item create-playlist" data-action="create-playlist">Add to new playlist</span>
      </div>

      <div id="addto-list-saving-panel" class="menu-panel">
        <div class="panel-content"><div class="loading-content"><img src="/yts/img/pixel-vfl3z5WfW.gif" alt=""> <span>Saving...</span></div></div>
      </div>

      <div id="addto-list-saved-panel" class="menu-panel">
        <div class="close-note" role="button" title="Close"><div class="close-button"></div></div>
        <div class="panel-content">
          <span class="addto-success-icon"><img class="icon" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""></span><span class="message" id="addto-saved-message">Added to</span> <span class="addto-title" id="addto-saved-title"></span>
        </div>
      </div>

      <div id="addto-note-input-panel" class="menu-panel">
        <div class="close-note" role="button" title="Close"><div class="close-button"></div></div>
        <div class="panel-content">
          <span class="addto-success-icon"><img class="icon" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""></span><span class="message">Added to playlist:</span> <span class="addto-title" id="addto-note-title"></span>
        </div>
        <div class="addto-text-box">
          <textarea id="addto-note" maxlength="150"></textarea>
          <label for="addto-note" id="addto-note-label">Add an optional note</label>
        </div>
        <span class="yt-uix-char-counter-remaining" id="addto-note-counter">150</span>
        <button type="button" class="yt-uix-button yt-uix-button-default playlist-save-note" id="addto-note-save" disabled="disabled"><span class="yt-uix-button-content">Add note</span></button>
      </div>

      <div id="addto-note-saved-panel" class="menu-panel">
        <div class="close-note" role="button" title="Close"><div class="close-button"></div></div>
        <div class="panel-content">
          <span class="addto-success-icon"><img class="icon" src="/yts/img/pixel-vfl3z5WfW.gif" alt=""></span>
          <span class="addto-title">Note added</span>
        </div>
      </div>

      <div id="addto-note-error-panel" class="menu-panel">
        <div class="close-note" role="button" title="Close"><div class="close-button"></div></div>
        <div class="panel-content">
          <img src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="message">Could not save your note.</span>
          <span class="error-details"></span>
          <a class="show-menu-link">Back to list</a>
        </div>
      </div>
      <div id="addto-list-error-panel" class="menu-panel">
        <div class="close-note" role="button" title="Close"><div class="close-button"></div></div>
        <div class="panel-content">
          <img src="/yts/img/pixel-vfl3z5WfW.gif" alt=""><span class="message">Something went wrong.</span>
          <span class="error-details"></span>
          <a class="show-menu-link">Back to list</a>
        </div>
      </div>

      <div id="addto-create-panel" class="menu-panel">
        <div class="panel-content">
          <div class="addto-create-title">Add to new playlist</div>
          <input type="text" id="addto-create-name" class="addto-create-input" maxlength="150" placeholder="Playlist name" autocomplete="off">
        </div>
        <div id="addto-playlist-privacy-setting">
          <label for="addto-create-privacy">Privacy:</label>
          <select id="addto-create-privacy">
            <option value="PRIVATE">Private</option>
            <option value="UNLISTED">Unlisted</option>
            <option value="PUBLIC">Public</option>
          </select>
        </div>
        <div class="addto-create-error" id="addto-create-error"></div>
        <div class="addto-create-buttons">
          <button type="button" class="yt-uix-button yt-uix-button-default addto-create-cancel-button" id="addto-create-cancel"><span class="yt-uix-button-content">Cancel</span></button>
          <button type="button" class="yt-uix-button yt-uix-button-default create-playlist-button" id="addto-create-submit" disabled="disabled"><span class="yt-uix-button-content">Create playlist</span></button>
        </div>
      </div>
<?php endif; ?>
    </div>
  </div>

          <div class="yt-dialog hid" id="feed-privacy-lb">
    <div class="yt-dialog-base">
      <span class="yt-dialog-align"></span>
      <div class="yt-dialog-fg">
        <div class="yt-dialog-fg-content">
          <div class="yt-dialog-loading">
              <div class="yt-dialog-waiting-content">
    <div class="yt-spinner-img"></div><div class="yt-dialog-waiting-text">Loading...</div>
  </div>

          </div>
          <div class="yt-dialog-content">
              <div id="feed-privacy-dialog">
  </div>

          </div>
          <div class="yt-dialog-working">
              <div id="yt-dialog-working-overlay">
  </div>
  <div id="yt-dialog-working-bubble">
    <div class="yt-dialog-waiting-content">
      <div class="yt-spinner-img"></div><div class="yt-dialog-waiting-text">Working...</div>
    </div>
  </div>

          </div>
        </div>
      </div>
    </div>
  </div>

      </div>
  </div>

    <script id="js-4108856425" src="/yts/jsbin/www-core-vflegKBuo-fix1.js?v=6" data-loaded="true"></script>

  <script>
        yt.setConfig({
      'XSRF_TOKEN': <?php echo json_encode((string)yt_session_token(), $ytJsonFlags) ?>,
      'XSRF_FIELD_NAME': 'session_token'
    });

    yt.setConfig('XSRF_REDIRECT_TOKEN', 'NZmAXQA4KvUInd9_8z1c3cjkjNp8MTM1NDg0NzI0OUAxMzU0NzYwODQ5');

    yt.setConfig({
      'EVENT_ID': "CJ6l17ndhLQCFeOCRAodBDLN_A==",
      'CURRENT_URL': "https:\/\/www.youtube.com\/watch?v=<?php echo yt_h($video_id) ?>",
      'LOGGED_IN': <?php echo !empty($ytLoggedIn) ? 'true' : 'false' ?>,
      'SESSION_INDEX': <?php echo !empty($ytLoggedIn) ? '0' : 'null' ?>,

      'WATCH_CONTEXT_CLIENTSIDE': false,

      'FEEDBACK_LOCALE_LANGUAGE': "en",
      'FEEDBACK_LOCALE_EXTRAS': {"logged_in": false, "experiments": "922401,920704,912806,925703,925706,928001,922403,913605,913546,913556,908493,920201,911116,901451", "guide_subs": "NA", "accept_language": null}    });
  </script>

      <script>
if (window.yt.timing) {yt.timing.tick("js_head");}    </script>

      <script>
      ['subscription_ajax', 'watch_actions_ajax', 'comment_servlet', 'comment_voting', 'link_ajax',
       'playlist_bar_ajax', 'playlist_ajax', 'addto_ajax'].forEach(function (name) {
        yt.setAjaxToken(name, yt.getConfig('XSRF_TOKEN'));
      });
    yt.pubsub.subscribe('init', yt.www.subscriptions.SubscriptionButton.init);

    function subscribe() {
      var btn = document.getElementById('subscribe-button');
      if (!btn || btn.getAttribute('data-busy')) return;
      var channelId  = btn.getAttribute('data-subscription-value') || '';
      if (!channelId) return;
      var subscribed = /(^|\s)subscribed(\s|$)/.test(' ' + btn.className + ' ');
      var act = subscribed ? 'action_unsubscribe' : 'action_subscribe';
      var body = 'session_token=' + encodeURIComponent(yt.getAjaxToken('subscription_ajax') || '')
               + '&channel_id=' + encodeURIComponent(channelId)
               + '&subscription_value=' + encodeURIComponent(channelId);
      btn.setAttribute('data-busy', '1');
      var x = new XMLHttpRequest();
      x.open('POST', '/watch_actions_ajax?' + act + '=1', true);
      x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
      x.timeout = 10000;
      x.onreadystatechange = function () {
        if (x.readyState !== 4) return;
        btn.removeAttribute('data-busy');
        var res = yt.net.parseResponse(x);
        var ok = res.ok === true;
        if (!ok) console.warn('[subscribe]', res.status, res.err || res.text.slice(0, 240));
        if (ok) {
          btn.className = subscribed
            ? btn.className.replace(/(^|\s)subscribed(?=\s|$)/g, ' ').replace(/\s+/g, ' ').trim()
            : (btn.className + ' subscribed').replace(/\s+/g, ' ').trim();
        }
      };
      x.send(body);
    }
    (function () {
      var b = document.getElementById('subscribe-button');
      if (b) b.addEventListener('click', subscribe);
    })();
  </script>
  <script>
    yt.setConfig({
        'CONVERSION_CONFIG_DICT': {"uid": "4QobU6STFB0P71PMvOGN5A", "rmktPingThreshold": 0, "rmktEnabled": false, "vid": "<?php echo yt_h($video_id) ?>", "baseUrl": ""},
      'VIDEO_ID': "<?php echo yt_h($video_id) ?>"    });

    if (window['gYouTubePlayerReady']) {
      yt.registerGlobal('gYouTubePlayerReady');
    }
  </script>

    <?php if (!empty($videoisLive)): ?>
  <script  src="//s.ytimg.com/yt/jsbin/www-watch-livestreaming-vfltcl4g5.js" data-loaded="true"></script>

    <script>
        yt.pubsub.subscribe('init', function() {
          new yt.www.livestreaming.ConcurrentViewers(30000)
          });
    </script>
    <?php endif; ?>

  <script>
    // Шаблон плеера (/html5_player_template) приходит с XML-типом, и Firefox пытается разобрать его как XML
    // (ошибка "очікується </input>"). Плееру нужен responseText как HTML, поэтому принудительно text/html.
    (function () {
      var origOpen = XMLHttpRequest.prototype.open;
      XMLHttpRequest.prototype.open = function (method, url) {
        var r = origOpen.apply(this, arguments);
        try {
          if (typeof url === 'string' && url.indexOf('html5_player_template') !== -1) {
            this.overrideMimeType('text/html; charset=utf-8');
          }
        } catch (e) {}
        return r;
      };
    })();
  </script>
  <script>
    yt = yt || {};
      yt.playerConfig = <?php echo json_encode($ytPlayerConfig ?? new stdClass(), $ytJsonFlags) ?>;
      yt.setConfig({
    'EMBED_HTML_TEMPLATE': "\u003ciframe width=\"__width__\" height=\"__height__\" src=\"__url__\" frameborder=\"0\" allowfullscreen\u003e\u003c\/iframe\u003e",
    'EMBED_HTML_URL': "https:\/\/www.youtube.com\/embed\/__videoid__"
  });
    yt.setMsg('FLASH_UPGRADE', "\u003cdiv class=\"yt-alert yt-alert-default yt-alert-error  yt-alert-player\"\u003e  \u003cdiv class=\"yt-alert-icon\"\u003e\n    \u003cimg s\u0072c=\"\/yts\/img\/pixel-vfl3z5WfW.gif\" class=\"icon master-sprite\" alt=\"Alert icon\"\u003e\n  \u003c\/div\u003e\n\u003cdiv class=\"yt-alert-buttons\"\u003e\u003c\/div\u003e\u003cdiv class=\"yt-alert-content\" role=\"alert\"\u003e    \u003cspan class=\"yt-alert-vertical-trick\"\u003e\u003c\/span\u003e\n    \u003cdiv class=\"yt-alert-message\"\u003e\n            You need to upgrade your Adobe Flash Player to watch this video. \u003cbr\u003e \u003ca href=\"https:\/\/get.adobe.com\/flashplayer\/\" onmousedown=\"urchinTracker('/Events/VideoWatch/GetFlashUpgrade');\"\u003eDownload it from Adobe.\u003c\/a\u003e\n    \u003c\/div\u003e\n\u003c\/div\u003e\u003c\/div\u003e");
  yt.setMsg('PLAYER_FALLBACK', "\u003cdiv class=\"yt-alert yt-alert-default yt-alert-error  yt-alert-player\"\u003e  \u003cdiv class=\"yt-alert-icon\"\u003e\n    \u003cimg s\u0072c=\"\/yts\/img\/pixel-vfl3z5WfW.gif\" class=\"icon master-sprite\" alt=\"Alert icon\"\u003e\n  \u003c\/div\u003e\n\u003cdiv class=\"yt-alert-buttons\"\u003e\u003c\/div\u003e\u003cdiv class=\"yt-alert-content\" role=\"alert\"\u003e    \u003cspan class=\"yt-alert-vertical-trick\"\u003e\u003c\/span\u003e\n    \u003cdiv class=\"yt-alert-message\"\u003e\n            The Adobe Flash Player or an HTML5 supported browser is required for video playback. \u003cbr\u003e \u003ca href=\"https:\/\/get.adobe.com\/flashplayer\/\"\u003eGet the latest Flash Player\u003c\/a\u003e \u003cbr\u003e \u003ca href=\"\/html5\"\u003eLearn more about upgrading to an HTML5 browser\u003c\/a\u003e\n    \u003c\/div\u003e\n\u003c\/div\u003e\u003c\/div\u003e");
  yt.setMsg('QUICKTIME_FALLBACK', "\u003cdiv class=\"yt-alert yt-alert-default yt-alert-error  yt-alert-player\"\u003e  \u003cdiv class=\"yt-alert-icon\"\u003e\n    \u003cimg s\u0072c=\"\/yts\/img\/pixel-vfl3z5WfW.gif\" class=\"icon master-sprite\" alt=\"Alert icon\"\u003e\n  \u003c\/div\u003e\n\u003cdiv class=\"yt-alert-buttons\"\u003e\u003c\/div\u003e\u003cdiv class=\"yt-alert-content\" role=\"alert\"\u003e    \u003cspan class=\"yt-alert-vertical-trick\"\u003e\u003c\/span\u003e\n    \u003cdiv class=\"yt-alert-message\"\u003e\n            The Adobe Flash Player or QuickTime is required for video playback. \u003cbr\u003e \u003ca href=\"https:\/\/get.adobe.com\/flashplayer\/\"\u003eGet the latest Flash Player\u003c\/a\u003e \u003cbr\u003e \u003ca href=\"https:\/\/www.apple.com\/quicktime\/download\/\"\u003eGet the latest version of QuickTime\u003c\/a\u003e\n    \u003c\/div\u003e\n\u003c\/div\u003e\u003c\/div\u003e");

    (function() {
      var forceUpdate = yt.www.watch.player.updateConfig(yt.playerConfig);
      var youTubePlayer = yt.player.update('watch-player', yt.playerConfig,
          forceUpdate, gYouTubePlayerReady);
      yt.setConfig({'PLAYER_REFERENCE': youTubePlayer});
    })();
  </script>

  <script>
// Fullscreen: родной режим браузера (Fullscreen API) на корне плеера, запасной CSS-режим только при сбое.
// Плюс патч duration: если media обрезана (~1:04), UI берёт length_seconds из конфига.
(function () {
  var d = document, de = d.documentElement, W = window;
  var ATTR = 'data-player-size';
  var cssOn = false, manualCss = false, offTimer = null, kickTimers = [];

  function nativeEl() {
    return d.fullscreenElement || d.webkitFullscreenElement || d.mozFullScreenElement || d.msFullscreenElement || null;
  }
  function nativeEnabled() {
    var v = d.fullscreenEnabled;
    if (v === undefined) v = d.webkitFullscreenEnabled;
    if (v === undefined) v = d.mozFullScreenEnabled;
    if (v === undefined) v = d.msFullscreenEnabled;
    return !!v;
  }
  function firstFn(o, names) {
    for (var i = 0; i < names.length; i++) if (typeof o[names[i]] === 'function') return o[names[i]];
    return null;
  }
  function define(obj, name, descriptor) {
    try { if (!(name in obj)) { descriptor.configurable = true; Object.defineProperty(obj, name, descriptor); } } catch (e) {}
  }
  function isPlayerEl(el) {
    return !!(el && el.closest && el.closest('#movie_player, .html5-video-player, #watch-player'));
  }

  // --- CSS: нативный fullscreen + запасной режим на весь viewport ---
  if (!d.getElementById('oldpipe-fs-css')) {
    var st = d.createElement('style');
    st.id = 'oldpipe-fs-css';
    st.textContent = [
      /* В этой разметке весь контент лежит ВНУТРИ #masthead-container, а CSS плеера прячет его целиком
         при fullscreen и вместе с ним плеер. Контейнер оставляем, прячем только шапку. */
      'body[data-player-size=fullscreen] #masthead-container { display:block !important; }',
      'body[data-player-size=fullscreen] #masthead-container > :not(#content-container) { display:none !important; }',
      '#watch-player:fullscreen, #movie_player:fullscreen, .html5-video-player:fullscreen {',
      '  width:100% !important; height:100% !important; background:#000 !important;',
      '}',
      '#watch-player:-webkit-full-screen, #movie_player:-webkit-full-screen, .html5-video-player:-webkit-full-screen {',
      '  width:100% !important; height:100% !important; background:#000 !important;',
      '}',
      '#watch-player:-moz-full-screen, #movie_player:-moz-full-screen, .html5-video-player:-moz-full-screen {',
      '  width:100% !important; height:100% !important; background:#000 !important;',
      '}',
      /* запасной режим: чёрная подложка закрывает страницу, даже если плеер не найден */
      'html.oldpipe-fs, html.oldpipe-fs body {',
      '  overflow:hidden !important; background:#000 !important; margin:0 !important; height:100% !important;',
      '}',
      'html.oldpipe-fs::before {',
      '  content:""; position:fixed; left:0; top:0; right:0; bottom:0; background:#000; z-index:2147483600;',
      '}',
      'html.oldpipe-fs #masthead-container > :not(#content-container),',
      'html.oldpipe-fs #watch-headline-container,',
      'html.oldpipe-fs #watch-main-container,',
      'html.oldpipe-fs #watch-sidebar,',
      'html.oldpipe-fs #watch-discussion,',
      'html.oldpipe-fs #footer-container,',
      'html.oldpipe-fs #playlist-bar,',
      'html.oldpipe-fs #guide {',
      '  display:none !important;',
      '}',
      /* предки плеера не должны становиться контейнером для position:fixed */
      'html.oldpipe-fs #page,',
      'html.oldpipe-fs #content,',
      'html.oldpipe-fs #watch-container,',
      'html.oldpipe-fs #watch-video-container,',
      'html.oldpipe-fs #watch-video,',
      'html.oldpipe-fs #player,',
      'html.oldpipe-fs #player-api {',
      '  position:static !important; width:100% !important; height:100% !important;',
      '  margin:0 !important; padding:0 !important; overflow:visible !important;',
      '  background:transparent !important; transform:none !important; filter:none !important;',
      '  contain:none !important; will-change:auto !important; perspective:none !important;',
      '}',
      'html.oldpipe-fs #watch-player,',
      'html.oldpipe-fs #movie_player,',
      'html.oldpipe-fs .html5-video-player {',
      '  position:fixed !important; left:0 !important; top:0 !important;',
      '  width:100% !important; height:100% !important;',
      '  max-width:none !important; max-height:none !important;',
      '  z-index:2147483646 !important; background:#000 !important;',
      '  margin:0 !important; padding:0 !important; overflow:hidden !important;',
      '}',
      'html.oldpipe-fs .html5-video-container {',
      '  position:absolute !important; left:0 !important; top:0 !important;',
      '  width:100% !important; height:100% !important; background:#000 !important;',
      '}',
      'html.oldpipe-fs video.html5-main-video,',
      'html.oldpipe-fs video.video-stream,',
      'html.oldpipe-fs .html5-main-video {',
      '  opacity:1 !important; visibility:visible !important; display:block !important;',
      '  background:#000 !important;',
      '}',
      'html.oldpipe-fs .html5-video-controls,',
      'html.oldpipe-fs .html5-player-chrome {',
      '  z-index:2147483647 !important; display:block !important;',
      '  visibility:visible !important; opacity:1 !important; pointer-events:auto !important;',
      '}'
    ].join('\n');
    (d.head || de).appendChild(st);
  }

  // --- Совместимость старого плеера (2013) с современным Fullscreen API ---
  // Плеер ищет fullScreenEnabled / fullScreen / fullScreenElement / requestFullScreen / cancelFullScreen
  // с заглавной S, а в браузерах теперь fullscreenEnabled / fullscreenElement / requestFullscreen.
  define(d, 'fullScreenEnabled', { get: nativeEnabled });
  define(d, 'fullScreen', { get: function () { return !!nativeEl(); } });
  define(d, 'fullScreenElement', { get: nativeEl });

  var EP = W.Element && Element.prototype;
  if (EP && !('requestFullScreen' in EP)) {
    Object.defineProperty(EP, 'requestFullScreen', {
      configurable: true, writable: true, enumerable: false,
      value: function () {
        var f = firstFn(this, ['requestFullscreen', 'webkitRequestFullscreen', 'webkitRequestFullScreen',
                               'mozRequestFullScreen', 'msRequestFullscreen']);
        return f ? f.apply(this, arguments) : (W.Promise ? Promise.reject(new Error('no fullscreen api')) : undefined);
      }
    });
  }
  if (!('cancelFullScreen' in d)) {
    try {
      Object.defineProperty(d, 'cancelFullScreen', {
        configurable: true, writable: true, enumerable: false,
        value: function () {
          var f = firstFn(d, ['exitFullscreen', 'webkitExitFullscreen', 'webkitCancelFullScreen',
                              'mozCancelFullScreen', 'msExitFullscreen']);
          return f ? f.apply(d, arguments) : undefined;
        }
      });
    } catch (e) {}
  }

  // Запрос fullscreen для плеера: если браузер отказал (iframe без allowfullscreen и т.п.) — запасной CSS-режим.
  if (EP && typeof EP.requestFullScreen === 'function') {
    var baseRequest = EP.requestFullScreen;
    Object.defineProperty(EP, 'requestFullScreen', {
      configurable: true, writable: true, enumerable: false,
      value: function () {
        var el = this;
        if (!isPlayerEl(el)) return baseRequest.apply(el, arguments);
        if (cssOn && manualCss) { setCss(false); return W.Promise ? Promise.resolve() : undefined; }
        var p;
        try { p = baseRequest.apply(el, arguments); } catch (e) { p = null; setCss(true, true); return p; }
        if (p && typeof p.then === 'function') {
          p.then(null, function () { if (!nativeEl()) setCss(true, true); });
        } else {
          setTimeout(function () { if (!nativeEl() && !cssOn) setCss(true, true); }, 600);
        }
        return p;
      }
    });
  }

  // Несколько раз сообщаем плееру о смене размера: он пересчитывает letterbox по resize.
  function kickResize() {
    while (kickTimers.length) clearTimeout(kickTimers.pop());
    [0, 80, 200, 450, 900].forEach(function (ms) {
      kickTimers.push(setTimeout(function () {
        try { W.dispatchEvent(new Event('resize')); } catch (e) {}
      }, ms));
    });
  }

  function setCss(on, manual) {
    if (on === cssOn) { if (on && manual) manualCss = true; return; }
    cssOn = on;
    manualCss = on ? !!manual : false;
    de.classList.toggle('oldpipe-fs', on);
    kickResize();
  }

  function attrIsFS() {
    return !!(d.body && d.body.getAttribute(ATTR) === 'fullscreen');
  }

  // Режим через атрибут body (когда плеер сам решил, что fullscreen нет в браузере, например iPhone)
  function sync() {
    if (nativeEl()) {
      if (cssOn) setCss(false);
      return;
    }
    if (manualCss) return;
    if (attrIsFS()) {
      if (offTimer) { clearTimeout(offTimer); offTimer = null; }
      setCss(true, false);
    } else if (cssOn && !offTimer) {
      offTimer = setTimeout(function () {
        offTimer = null;
        if (!attrIsFS() && !manualCss) setCss(false);
      }, 300);
    }
  }

  // Страховка: в родном fullscreen элемент показывается поверх всего (чёрная подложка закрывает страницу),
  // но если у него есть предок с display:none (например, правило CSS плеера), то не виден ничего.
  // Находим таких предков, показываем на время fullscreen и возвращаем как было при выходе.
  var healed = [], healTimers = [];
  function healAncestors() {
    var el = nativeEl();
    if (!el) return;
    for (var n = el; n && n.nodeType === 1 && n !== de; n = n.parentElement) {
      var cs;
      try { cs = W.getComputedStyle(n); } catch (e) { continue; }
      if (cs.display === 'none') {
        n.style.setProperty('display', 'block', 'important');
        if (healed.indexOf(n) < 0) healed.push(n);
      }
      if (cs.visibility === 'hidden' && n !== el) {
        n.style.setProperty('visibility', 'visible', 'important');
        if (healed.indexOf(n) < 0) healed.push(n);
      }
    }
  }
  function scheduleHeal() {
    while (healTimers.length) clearTimeout(healTimers.pop());
    [0, 60, 200, 500, 1200].forEach(function (ms) { healTimers.push(setTimeout(healAncestors, ms)); });
  }
  function restoreHealed() {
    while (healTimers.length) clearTimeout(healTimers.pop());
    while (healed.length) {
      var n = healed.pop();
      n.style.removeProperty('display');
      n.style.removeProperty('visibility');
    }
  }

  ['fullscreenchange', 'webkitfullscreenchange', 'mozfullscreenchange', 'MSFullscreenChange'].forEach(function (ev) {
    d.addEventListener(ev, function () {
      kickResize();
      if (nativeEl()) scheduleHeal(); else restoreHealed();
      sync();
    });
  });

  function observe() {
    if (!d.body) return false;
    try {
      new MutationObserver(sync).observe(d.body, { attributes: true, attributeFilter: [ATTR] });
    } catch (e) {}
    sync();
    return true;
  }
  if (!observe()) d.addEventListener('DOMContentLoaded', observe);

  // Esc: родной режим закрывает сам браузер; для запасного CSS-режима выходим вручную
  d.addEventListener('keydown', function (e) {
    if (e.keyCode !== 27 || !cssOn) return;
    if (manualCss) { setCss(false); return; }
    var b = d.querySelector('.html5-fullscreen-button, .ytp-fullscreen-button');
    if (b) b.click();
  });

  // --- Duration fix: length_seconds из конфига, если media врёт (обрезка ~1:04) ---
  function knownDuration() {
    try {
      var a = (window.yt && yt.playerConfig && yt.playerConfig.args) || {};
      var L = parseInt(a.length_seconds, 10);
      return (L > 0 && isFinite(L)) ? L : 0;
    } catch (e) { return 0; }
  }

  function patchDuration(target) {
    var L = knownDuration();
    if (L < 30) return;
    var v = (target && target.tagName === 'VIDEO') ? target
      : d.querySelector('video.html5-main-video, video.video-stream, #watch-player video');
    if (!v || !playerVideo(v)) return;
    if (v.__opDurSrc !== undefined) {
      if (v.__opDurSrc === v.currentSrc) return;
      delete v.duration;
      delete v.__opDurSrc;
    }
    var mediaDur = 0;
    try { mediaDur = v.duration; } catch (e) {}
    // media короче конфига больше чем на 15% и похоже на обрезку
    if (!(mediaDur > 0 && mediaDur < L * 0.85)) return;

    // патчим HTMLMediaElement.prototype.duration через getter на этом элементе
    try {
      Object.defineProperty(v, 'duration', {
        configurable: true,
        get: function () { return L; }
      });
      v.__opDurSrc = v.currentSrc;
    } catch (e2) {}

    // обновить таймкод в UI (старый плеер)
    try {
      var ends = d.querySelectorAll('.html5-duration-time, .ytp-time-duration, .html5-progress-info .duration');
      var m = Math.floor(L / 60), s = L % 60;
      var txt = m + ':' + (s < 10 ? '0' : '') + s;
      if (L >= 3600) {
        var h = Math.floor(L / 3600); m = Math.floor((L % 3600) / 60);
        txt = h + ':' + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
      }
      for (var i = 0; i < ends.length; i++) ends[i].textContent = txt;
    } catch (e3) {}
  }

  function playerVideo(v) {
    for (var n = v; n; n = n.parentNode) {
      if (n.id === 'watch-player' || n.id === 'movie_player') return true;
    }
    return false;
  }
  d.addEventListener('emptied', function (e) {
    var v = e.target;
    if (v && v.__opDurSrc !== undefined) { delete v.duration; delete v.__opDurSrc; }
  }, true);
  ['loadedmetadata', 'durationchange'].forEach(function (name) {
    d.addEventListener(name, function (e) {
      var v = e.target;
      if (v && v.tagName === 'VIDEO') setTimeout(function () { patchDuration(v); }, 50);
    }, true);
  });
  // повторно после старта
  [1000, 3000, 6000].forEach(function (ms) { setTimeout(function () { patchDuration(); }, ms); });
})();
  </script>

<?php if (empty($videoisLive)): ?> 
      <script>
    yt.pubsub.subscribe("init", function() {
      yt.net.scriptloader.load("\/yts\/jsbin\/www-watch-transcript-vflGexCWv.js", function() {
        yt.www.watch.transcript.init();
      });
    });
  </script>
<?php endif; ?> 

  <script>
    yt.setConfig({
      'SUBSCRIBE_AXC': "",

      'IS_OWNER_VIEWING': <?php echo !empty($ytIsVideoOwner) ? 'true' : 'null' ?>,
      'IS_WIDESCREEN': false,
      'PREFER_LOW_QUALITY': false,
      'ALLOW_EMBED': true,
      'ALLOW_RATINGS': true,

      'LIST_AUTO_PLAY_ON': false,
      'LIST_AUTO_PLAY_VALUE': 1,
      'SHUFFLE_VALUE': 0,
      'SHUFFLE_ENABLED': false,
      'YPC_CAN_RATE_VIDEO': true,
      'YPC_SHOW_VPPA_CONFIRM_RATING': false,

        'TTS_URL': "\/api\/timedtext?sparams=caps%2Cv%2Cexpire\u0026hl=en_US\u0026v=<?php echo yt_h($video_id) ?>\u0026caps=\u0026expire=1354786049\u0026key=yttt1\u0026signature=083CBA5C29117FFD6F087D63B86A897A5726A0F1.5559FC19BA63F32148836CCF07B8B4346C709966",

      'PLAYBACK_ID': "AATQJdc1-gxnOCVY",
      'PLAY_ALL_MAX': 480    });

    yt.setMsg({
        'HTML5_SUBS_ASR': "automatic captions",
      'LOADING': "Loading...",
      'WATCH_ERROR_MESSAGE': "This feature is not available right now. Please try again later."    });

      yt.setMsg({
    'UNBLOCK_USER': "Are you sure you want to unblock this user?",
    'BLOCK_USER': "Are you sure you want to block this user?"
  });
  yt.setConfig('BLOCK_USER_AJAX_XSRF', 'session_token=' + encodeURIComponent(yt.getConfig('XSRF_TOKEN')));

  yt.setConfig({
    'COMMENTS_SIGNIN_URL': <?php echo !empty($ytLoggedIn) ? '""' : json_encode('/ServiceLogin?continue=' . rawurlencode('/watch?v=' . $video_id), $ytJsonFlags); ?>,
    'COMMENTS_THRESHHOLD': -5,
    'COMMENTS_PAGE_SIZE': 10,
    'COMMENTS_COUNT': <?php echo (int)($commentsCountInt ?? 0) ?>,
    'COMMENTS_YPC_CAN_POST_OR_REACT_TO_COMMENT': true,
    'COMMENT_SOURCE': "w",
    'COMMENT_OPEN_REPLY_BOX' : false  });

  yt.setMsg({
    'CHARACTERS_REMAINING': {"case1": "1 character remaining", "case0": "No characters remaining", "other": "# characters remaining"},
    'COMMENT_OK': "OK",
    'COMMENT_BLOCKED': "You have been blocked by the owner of this video.",
    'COMMENT_CAPTCHAFAIL': "The response to the letters on the image was not correct, please try again.",
    'COMMENT_PENDING': "Comment Pending Approval!",
    'COMMENT_ERROR_EMAIL': "Error, account unverified (see email)",
    'COMMENT_ERROR': "Error, try again",
    'COMMENT_FAILED_MAINTENANCE': "We're currently performing site maintenace, please try later.",
    'COMMENT_OWNER_LINKING': "Comments can't contain links, please put the link in your video description and refer to it in the comment.",
    'SECONDS_REMAINING': {"case1": "1 second remaining before you can post", "case0": "You can post again", "other": "# seconds remaining before you can post"}
  });

    yt.pubsub.subscribe('init', yt.www.comments.init);

      yt.setConfig('ENABLE_AUTO_LARGE', true);
      yt.www.watch.watch5.updatePlayerSize();
      yt.pubsub.subscribe('init', function() {
        yt.events.listen(window, 'resize',
            yt.www.watch.watch5.handleResize);
      });

    yt.pubsub.subscribe('init', yt.www.watch.activity.init);
    yt.pubsub.subscribe('init', yt.www.watch.player.init);
    yt.pubsub.subscribe('init', yt.www.watch.actions.init);
    yt.pubsub.subscribe('init', yt.www.watch.shortcuts.init);

    yt.pubsub.subscribe('init', function() {
      var description = _gel('watch-description');
      if (!_hasclass(description, 'yt-uix-expander-collapsed')) {
        yt.www.watch.watch5.handleToggleDescription(description);
      }
    });

      yt.pubsub.subscribe('init', yt.tracking.resolution);
  </script>

  <script>
    yt.setConfig('PYV_REQUEST', false);
  </script>
    <script>
        yt.www.ads.pyv.showPpvOnWatch();
    </script>

      <script>
if (window.yt.timing) {yt.timing.tick("js_page");}    </script>

        <script>
yt.setConfig('TIMING_ACTION', "watch5");    </script>

  <script>yt.setConfig('THUMB_DELAY_LOAD_BUFFER', 0);</script>

  <script>
  yt.setMsg({
    'LIST_CLEARED': "List cleared"
  });
  </script>

  <script>
  (function () {
    var btn = document.getElementById('watch-more-related-button');
    var list = document.getElementById('watch-more-related');
    var foot = btn && btn.parentNode ? btn.parentNode : null;
    if (!btn || !list) return;

    var mainList = document.getElementById('watch-related');
    var offset = mainList ? mainList.querySelectorAll('li.video-list-item').length : 0;
    var loading = false;
    var done = false;
    var limit = 12;
    var videoId = (window.yt && yt.getConfig && yt.getConfig('VIDEO_ID')) || '';
    if (!videoId) {
      var m = location.search.match(/[?&]v=([A-Za-z0-9_-]{11})/);
      if (m) videoId = m[1];
    }

    function hideButton() {
      btn.style.display = 'none';
      if (foot) foot.style.display = 'none';
      done = true;
    }

    btn.addEventListener('click', function (e) {
      e.preventDefault();
      if (loading || done) return;
      loading = true;
      btn.style.visibility = 'hidden';
      list.className = list.className.replace(/\bhid\b/g, '').replace(/\s+/g, ' ').trim();
      var loadLi = document.getElementById('watch-more-related-loading');
      if (loadLi) {
        loadLi.style.display = '';
        loadLi.textContent = 'Loading more suggestions...';
      }

      var shown = [];
      try {
        var nodes = document.querySelectorAll('#watch-related li.video-list-item a.related-video, #watch-more-related li.video-list-item a.related-video');
        for (var i = 0; i < nodes.length; i++) {
          var href = nodes[i].getAttribute('href') || '';
          var mm = href.match(/[?&]v=([A-Za-z0-9_-]{11})/);
          if (mm) shown.push(mm[1]);
        }
      } catch (e) {}
      var url = '/watch_ajax?action_get_more_related=1&v=' + encodeURIComponent(videoId)
              + '&offset=' + offset + '&limit=' + limit
              + (shown.length ? '&exclude=' + encodeURIComponent(shown.join(',')) : '');
      var x = new XMLHttpRequest();
      x.open('GET', url, true);
      x.timeout = 10000;
      x.onreadystatechange = function () {
        if (x.readyState !== 4) return;
        loading = false;
        if (loadLi) {
          if (loadLi.parentNode) loadLi.parentNode.removeChild(loadLi);
        }
        var res = yt.net.parseResponse(x);
        var html = res.html.trim();
        if (res.ok === false || !res.data) {
          console.warn('[related]', res.status, res.text.slice(0, 240));
          btn.style.visibility = '';
          return;
        }
        if (!html) {
          hideButton();
          return;
        }
        var tmp = document.createElement('ul');
        tmp.innerHTML = html;
        var added = 0;
        while (tmp.firstChild) {
          if (tmp.firstChild.nodeType === 1) added++;
          list.appendChild(tmp.firstChild);
        }
        offset += added;
        if (added < limit) {
          hideButton();
        } else {
          btn.style.visibility = '';
        }
      };
      x.ontimeout = function () {
        loading = false;
        btn.style.visibility = '';
      };
      x.onerror = function () {
        loading = false;
        btn.style.visibility = '';
      };
      x.send();
    }, false);
  })();
  </script>

  <script>
(function () {
  if (window.__oldpipeComments) return;
  window.__oldpipeComments = true;

  var MSG_BY_CODE = {
    BLOCKED: 'COMMENT_BLOCKED', CAPTCHAFAIL: 'COMMENT_CAPTCHAFAIL', PENDING: 'COMMENT_PENDING',
    ERROR_EMAIL: 'COMMENT_ERROR_EMAIL', FAILED_MAINTENANCE: 'COMMENT_FAILED_MAINTENANCE',
    OWNER_LINKING: 'COMMENT_OWNER_LINKING'
  };
  var MSG_FALLBACK = {
    COMMENT_ERROR: 'Error, try again',
    COMMENT_BLOCKED: 'You have been blocked by the owner of this video.',
    COMMENT_CAPTCHAFAIL: 'The response to the letters on the image was not correct, please try again.',
    COMMENT_PENDING: 'Comment Pending Approval!',
    COMMENT_ERROR_EMAIL: 'Error, account unverified (see email)',
    COMMENT_FAILED_MAINTENANCE: "We're currently performing site maintenace, please try later.",
    COMMENT_OWNER_LINKING: "Comments can't contain links, please put the link in your video description and refer to it in the comment."
  };
  function msg(key) {
    var v = '';
    try { v = (window.yt && yt.getMsg && yt.getMsg(key)) || ''; } catch (e) {}
    return v || MSG_FALLBACK[key] || MSG_FALLBACK.COMMENT_ERROR;
  }
  function ensureAlertStructure(box) {
    if (!box) return null;
    var content = box.querySelector('.yt-alert-content');
    if (!content) {
      content = document.createElement('div');
      content.className = 'yt-alert-content';
      content.setAttribute('role', 'alert');
      box.appendChild(content);
    }
    var msgEl = content.querySelector('.yt-alert-message');
    if (!msgEl) {
      content.innerHTML = '<span class="yt-alert-vertical-trick"></span><div class="yt-alert-message"></div>';
      msgEl = content.querySelector('.yt-alert-message');
    }
    if (!box.querySelector('.yt-alert-icon')) {
      var icon = document.createElement('div');
      icon.className = 'yt-alert-icon';
      icon.innerHTML = '<img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon">';
      box.insertBefore(icon, box.firstChild);
    }
    return msgEl;
  }
  function msgBox(form, create) {
    var box = form.querySelector('.comments-post-message');
    if (!box && create) {
      box = document.createElement('div');
      box.className = 'yt-alert yt-alert-default yt-alert-error hid comments-post-message';
      box.innerHTML =
        '<div class="yt-alert-icon"><img src="/yts/img/pixel-vfl3z5WfW.gif" class="icon master-sprite" alt="Alert icon"></div>' +
        '<div class="yt-alert-buttons"></div>' +
        '<div class="yt-alert-content" role="alert">' +
          '<span class="yt-alert-vertical-trick"></span>' +
          '<div class="yt-alert-message"></div>' +
        '</div>';
      form.insertBefore(box, form.firstChild);
    }
    return box;
  }
  function showFormError(form, detail) {
    var box = msgBox(form, true);
    if (!box) return;
    var msgEl = ensureAlertStructure(box);
    var text = msg('COMMENT_ERROR');
    if (typeof detail === 'string' && detail.trim() !== '') {
      var d = detail.trim();
      if (d.indexOf('COMMENT_') === 0) {
        text = msg(d);
      } else if (MSG_BY_CODE[d]) {
        text = msg(MSG_BY_CODE[d]);
      } else if (/^(ERROR|FAILED|FAIL|UNKNOWN|TIMEOUT|NETWORK|HTTP\s*\d+)/i.test(d) ||
                 /return_code|Server code|Empty error|JSON error/i.test(d)) {
        text = msg('COMMENT_ERROR');
      } else if (d.length < 180 && !/^[{\[]/.test(d)) {
        text = d;
      }
    }
    if (msgEl) msgEl.textContent = text;
    box.className = (box.className || '').replace(/(^|\s)hid(?=\s|$)/g, ' ').replace(/\s+/g, ' ').trim();
    box.style.display = '';
    try { console.error('[OldPipe comments error]', detail, form && form.action); } catch (e) {}
  }
  function hideFormError(form) {
    var box = msgBox(form, false);
    if (!box) return;
    if (!/(^|\s)hid(\s|$)/.test(box.className || '')) {
      box.className = ((box.className || '') + ' hid').replace(/\s+/g, ' ').trim();
    }
    box.style.display = 'none';
  }

  function logged() {
    return !!((window.yt && yt.getConfig && yt.getConfig('LOGGED_IN')) ||
      document.querySelector('form.comments-post, form.comments-reply-form'));
  }
  function token() {
    return yt.getAjaxToken('comment_servlet') || yt.getConfig('XSRF_TOKEN') || '';
  }
  function videoId() {
    if (window.yt && yt.getConfig && yt.getConfig('VIDEO_ID')) return yt.getConfig('VIDEO_ID');
    var m = location.search.match(/[?&]v=([A-Za-z0-9_-]{11})/);
    return m ? m[1] : '';
  }
  function parseServerResponse(x) {
    var r = yt.net.parseResponse(x);
    var raw = r.text, html = r.html, ok = r.ok === true;
    if (r.ok === null && !r.data) {
      // старый формат: голый фрагмент комментария или "OK"
      if (/^<(li|div)\b[^>]*class="[^"]*comment/i.test(raw) && !/<html|<!doctype/i.test(raw)) { ok = true; html = raw; }
      else if (/^(ok|success|true|0)$/i.test(raw)) ok = true;
    }
    var code = r.code || (ok ? 'OK' : r.status === 0 ? 'NETWORK' : (r.status < 200 || r.status >= 300) ? 'HTTP ' + r.status : 'FAILED');
    return { ok: ok, html: html, err: r.err, code: code };
  }

  function post(action, body, cb) {
    var url = action.charAt(0) === '/' ? action : '/watch_actions_ajax?' + action + '=1';
    var x = new XMLHttpRequest();
    x.open('POST', url, true);
    x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
    x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    var tok = token();
    if (tok) {
      try { x.setRequestHeader('X-Youtube-Session-Token', tok); } catch (e) {}
    }
    x.timeout = 20000;
    x.onreadystatechange = function () {
      if (x.readyState !== 4) return;
      var res = parseServerResponse(x);
      if (!res.ok) {
        console.warn('[OldPipe comments body]', x.status, String(x.responseText || '').replace(/\s+/g, ' ').slice(0, 240));
      }
      cb(res.ok, res.html, res.err, res.code);
    };
    x.ontimeout = function () { cb(false, '', 'Request timed out (20s)', 'TIMEOUT', false, 0); };
    x.onerror = function () { cb(false, '', 'Network error (request failed or blocked)', 'NETWORK', false, 0); };
    x.send(body);
  }
  function hasClass(el, c) {
    return !!el && el.nodeType === 1 && (' ' + el.className + ' ').indexOf(' ' + c + ' ') !== -1;
  }
  function closestComment(el) {
    while (el && el !== document) {
      if (el.nodeType === 1 && el.tagName === 'LI' && hasClass(el, 'comment') && el.getAttribute('data-id')) return el;
      el = el.parentNode;
    }
    return null;
  }
  function closestForm(el) {
    while (el && el !== document) {
      if (el.nodeType === 1 && el.tagName === 'FORM' && (hasClass(el, 'comments-post') || hasClass(el, 'comments-reply-form'))) return el;
      el = el.parentNode;
    }
    return null;
  }
  function closestAction(el, name) {
    while (el && el !== document) {
      if (el.nodeType === 1 && el.getAttribute && el.getAttribute('data-action') === name) return el;
      el = el.parentNode;
    }
    return null;
  }
  function hasComment(list, id) {
    if (!id) return false;
    var items = list.querySelectorAll('li.comment[data-id]');
    for (var i = 0; i < items.length; i++) {
      if (items[i].getAttribute('data-id') === id) return true;
    }
    return false;
  }
  function escHtml(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }
  function buildFallbackCommentHtml(text) {
    var profLink = document.querySelector('.comments-post-profile');
    var authorName = 'You';
    var authorUrl = profLink ? (profLink.getAttribute('href') || '/') : '/';
    var img = profLink ? profLink.querySelector('img') : null;
    if (img && img.getAttribute('alt')) authorName = img.getAttribute('alt');
    var cid = 'local-' + (new Date().getTime()) + '-' + Math.floor(Math.random() * 10000);
    return '<li class="comment yt-tile-default" data-id="' + escHtml(cid) + '" data-author="' + escHtml(authorName) + '" data-score="0">' +
      '<div class="comment-body"><div class="content-container"><div class="content">' +
      '<div class="comment-text" dir="ltr"><p>' + escHtml(text) + '</p></div>' +
      '<p class="metadata"><span class="author"><a href="' + escHtml(authorUrl) + '" class="yt-uix-sessionlink yt-user-name" dir="ltr">' + escHtml(authorName) + '</a></span> ' +
      '<span class="time" dir="ltr">just now</span></p>' +
      '</div></div></div></li>';
  }
  function insertComment(html, parentId, fallbackText) {
    var list = document.getElementById('comments-all-list');
    if (!list) return false;
    var effectiveHtml = (html && String(html).trim() !== '') ? html : (fallbackText ? buildFallbackCommentHtml(fallbackText) : '');
    if (!effectiveHtml) return false;
    var tmp = document.createElement('ul');
    tmp.innerHTML = effectiveHtml;
    var li = tmp.querySelector('li.comment') || tmp.querySelector('li');
    if (!li) {
      var body = tmp.querySelector('.comment-body') || tmp.querySelector('.content-container');
      if (!body) return false;
      li = document.createElement('li');
      li.className = 'comment yt-tile-default';
      if (!body.className || body.className.indexOf('comment-body') === -1) {
        var wrap = document.createElement('div');
        wrap.className = 'comment-body';
        wrap.appendChild(body);
        li.appendChild(wrap);
      } else {
        li.appendChild(body);
      }
    }
    var cid = li.getAttribute('data-id') || '';
    if (!cid) {
      var idNode = li.querySelector('[data-id]');
      if (idNode) {
        cid = idNode.getAttribute('data-id') || '';
        if (cid) li.setAttribute('data-id', cid);
      }
    }
    if (!cid) cid = 'local-' + (new Date().getTime()) + '-' + Math.floor(Math.random() * 10000);
    li.setAttribute('data-id', cid);
    if (hasComment(list, cid)) return true;
    if (parentId) {
      li.style.marginLeft = '30px';
      li.setAttribute('data-parent', parentId);
      li.setAttribute('data-thread', parentId);
      var nodes = list.querySelectorAll('li[data-thread]');
      var last = null;
      for (var i = 0; i < nodes.length; i++) {
        if (nodes[i].getAttribute('data-thread') === parentId) last = nodes[i];
      }
      if (last) last.parentNode.insertBefore(li, last.nextSibling);
      else list.appendChild(li);
    } else {
      list.insertBefore(li, list.firstChild);
    }
    return true;
  }
  function sendForm(form) {
    if (form.getAttribute('data-busy')) return;
    if (!logged()) { showFormError(form, 'COMMENT_ERROR'); return; }
    var ta = form.querySelector('textarea[name="comment"], textarea');
    var textVal = ta ? String(ta.value || '').replace(/^\s+|\s+$/g, '') : '';
    if (!textVal) { showFormError(form, 'Comment text is empty'); return; }
    if (textVal.length > 500) { showFormError(form, 'COMMENT_ERROR'); return; }
    hideFormError(form);

    var isReply = hasClass(form, 'comments-reply-form') ||
      !!(form.elements['reply_parent_id'] && form.elements['reply_parent_id'].value);
    var parent = '';
    if (isReply) {
      parent = form.getAttribute('data-parent')
        || (form.elements['reply_parent_id'] && form.elements['reply_parent_id'].value)
        || (form.elements['parent_id'] && form.elements['parent_id'].value)
        || (form.elements['id'] && form.elements['id'].value)
        || '';
    }

    var btns = form.querySelectorAll('button, input[type="submit"]');
    form.setAttribute('data-busy', '1');
    for (var i = 0; i < btns.length; i++) btns[i].disabled = true;

    if (ta) ta.value = textVal;
    var tok = token();
    var vid = videoId();
    function ensureHidden(name, value) {
      var el = form.elements[name];
      if (el && el.tagName) { el.value = value; return; }
      el = document.createElement('input');
      el.type = 'hidden';
      el.name = name;
      el.value = value;
      form.appendChild(el);
    }
    if (tok) ensureHidden('session_token', tok);
    if (vid) { ensureHidden('video_id', vid); ensureHidden('v', vid); }
    ensureHidden('source', 'w');
    ensureHidden('reply_parent_id', parent || '');
    if (isReply) {
      ensureHidden('id', parent || '');
      ensureHidden('parent_id', parent || '');
    }

    var formAttrAction = (form.getAttribute('action') || '').trim();
    var baseAction = formAttrAction || '/comment_servlet?add_comment=1';
    if (baseAction.indexOf('add_comment=') === -1) {
      baseAction += (baseAction.indexOf('?') === -1 ? '?' : '&') + 'add_comment=1';
    }
    var target = baseAction;
    if (target.indexOf('return_ajax=') === -1) {
      target += (target.indexOf('?') === -1 ? '?' : '&') + 'return_ajax=true';
    }
    if (isReply && target.indexOf('reply=') === -1) target += '&reply=1';

    var parts = [];
    function add(k, v) {
      parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v == null ? '' : String(v)));
    }
    add('session_token', tok);
    add('video_id', vid);
    add('v', vid);
    add('comment', textVal);
    add('source', 'w');
    add('form_id', form.elements['form_id'] ? (form.elements['form_id'].value || '') : '');
    add('reply_parent_id', parent || '');
    if (isReply) {
      add('id', parent || '');
      add('parent_id', parent || '');
      var fld = form.elements['reply_params'];
      add('reply_params', fld ? fld.value : '');
    }
    add('len', String(textVal.length));
    add('wc', String((textVal.match(/\S+/g) || []).length));
    var body = parts.join('&');

    function finish(ok, errDetail) {
      form.removeAttribute('data-busy');
      for (var j = 0; j < btns.length; j++) btns[j].disabled = false;
      if (!ok) { showFormError(form, errDetail || 'COMMENT_ERROR'); return; }
      if (ta) {
        ta.value = '';
        var ev = document.createEvent('Event');
        ev.initEvent('keyup', true, false);
        ta.dispatchEvent(ev);
      }
      hideFormError(form);
      if (isReply) {
        var box = form;
        while (box && !(box.tagName === 'LI' && box.getAttribute('data-reply-form'))) box = box.parentNode;
        if (box) box.style.display = 'none';
      }
    }
    function done(html) {
      // без location.reload(): комментарий уже принят сервером
      if (!insertComment(html, parent, textVal)) {
        showFormError(form, 'Comment posted. Refresh the page to see it.');
      }
    }

    post(target, body, function (ok, html, err, code) {
      var detail = err || code || 'COMMENT_ERROR';
      if (ok) {
        finish(true);
        done(html);
      } else {
        finish(false, detail);
      }
    });
  }

  document.addEventListener('submit', function (e) {
    var form = closestForm(e.target);
    if (!form) return;
    e.preventDefault();
    sendForm(form);
  }, false);

  document.addEventListener('click', function (e) {
    var t = e.target;

    var n;

    var cancel = null;
    n = t;
    while (n && n !== document) {
      if (hasClass(n, 'comments-reply-cancel')) { cancel = n; break; }
      n = n.parentNode;
    }
    if (cancel) {
      e.preventDefault();
      var cf = cancel.parentNode;
      while (cf && !(cf.tagName === 'LI' && cf.getAttribute('data-reply-form'))) cf = cf.parentNode;
      if (cf) cf.style.display = 'none';
      return;
    }

    var reply = closestAction(t, 'reply');
    if (reply) {
      var rli = closestComment(reply);
      if (!rli) return;
      var rbox = document.getElementById('reply_to_' + rli.getAttribute('data-id'));
      if (!rbox) return;
      e.preventDefault();
      if (!logged()) return;
      var currentDisplay = (rbox.style && rbox.style.display) || '';
      var isHidden = currentDisplay === 'none' || /(^|\s)hid(\s|$)/.test(rbox.className || '');
      if (isHidden) {
        rbox.className = (rbox.className || '').replace(/(^|\s)hid(?=\s|$)/g, ' ').replace(/\s+/g, ' ').trim();
        rbox.style.display = '';
        var rta = rbox.querySelector('textarea');
        if (rta) {
          if (rli.getAttribute('data-parent') && !rta.value) {
            var who = (rli.getAttribute('data-author') || '').replace(/[\s@+]+/g, '');
            if (who) rta.value = '+' + who + ' ';
          }
          rta.focus();
        }
      } else {
        rbox.style.display = 'none';
      }
      return;
    }

    var vote = closestAction(t, 'vote-up') || closestAction(t, 'vote-down');
    if (!vote) return;
    var li = closestComment(vote);
    if (!li || !logged()) return;
    e.preventDefault();
    var action = vote.getAttribute('data-action');
    var api = action === 'vote-down' ? 'action_dislike_comment' : 'action_like_comment';
    if (/\byt-uix-button-toggled\b|\bactive\b/.test(vote.className)) api = 'action_remove_comment_rating';
    var voteBody = 'session_token=' + encodeURIComponent(token())
                 + '&video_id=' + encodeURIComponent(videoId())
                 + '&v=' + encodeURIComponent(videoId())
                 + '&comment_id=' + encodeURIComponent(li.getAttribute('data-id') || '');
    post(api, voteBody, function (ok, html, err) {
      if (!ok) {
        try { console.error('[OldPipe comment vote error]', err); } catch (e) {}
        return;
      }
      var group = vote.parentNode;
      if (group) {
        var btns = group.querySelectorAll('.comment-action-vote-up, .comment-action-vote-down');
        for (var i = 0; i < btns.length; i++) {
          btns[i].className = btns[i].className.replace(/\byt-uix-button-toggled\b/g, '').replace(/\bactive\b/g, '').replace(/\s+/g, ' ').trim();
        }
      }
      if (api !== 'action_remove_comment_rating') {
        vote.className = (vote.className + ' yt-uix-button-toggled active').replace(/\s+/g, ' ').trim();
      }
    });
  }, false);
})();
  </script>

<script>
(function(){
  try {
    var m = location.search.match(/[?&]list=([A-Za-z0-9_-]+)/);
    if (!m) return;
    var bar = document.getElementById('playlist-bar');
    if (!bar) return;

    var PL = <?php echo json_encode([
      'id' => $watchPlaylist['id'] ?? '', 'title' => $watchPlaylist['title'] ?? '',
      'index' => (int)($watchPlaylist['index'] ?? 0), 'count' => (int)($watchPlaylist['count'] ?? 0),
      'items' => array_map(static function ($i) {
        return ['id' => $i['id'], 'title' => $i['title'], 'author' => $i['author'] ?? '', 'position' => (int)$i['position'], 'selected' => !empty($i['selected'])];
      }, array_values($watchPlaylist['items'] ?? [])),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

    function esc(x) {
      return String(x == null ? '' : x)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    }

    function reassert() {
      try {
        var cnts = bar.querySelectorAll('.item-count');
        for (var i = 0; i < cnts.length; i++) if (PL.count > 0) cnts[i].textContent = PL.count;
        var idx = bar.querySelector('.playing-index');
        if (idx && PL.index > 0) idx.textContent = PL.index;
        var ttl = bar.querySelector('.playlist-title');
        if (ttl && PL.title) ttl.textContent = PL.title;

        var ol = bar.querySelector('#playlist-bar-tray-content ol.video-list');
        if (!ol || !PL.items.length) return;
        var have = ol.querySelectorAll('li.playlist-bar-item[data-video-id]').length;
        var thumbs = ol.querySelectorAll('img[src*="ytimg.com"]').length;
        if (have === PL.items.length && thumbs === have) return;

        var html = '';
        for (var k = 0; k < PL.items.length; k++) {
          var it = PL.items[k];
          var url = '/watch?v=' + encodeURIComponent(it.id) + '&list=' + encodeURIComponent(PL.id) + '&index=' + it.position;
          html += '<li class="playlist-bar-item yt-uix-slider-slide-unit' + (it.selected ? ' playlist-bar-item-playing' : '') + '" data-video-id="' + esc(it.id) + '">' +
            '<a href="' + esc(url) + '" title="' + esc(it.title) + '" class="yt-uix-sessionlink">' +
            '<span class="video-thumb ux-thumb yt-thumb-default-106 "><span class="yt-thumb-clip"><span class="yt-thumb-clip-inner">' +
            '<img src="//i.ytimg.com/vi/' + encodeURIComponent(it.id) + '/default.jpg" alt="' + esc(it.title) + '" width="106"><span class="vertical-align"></span></span></span></span>' +
            '<span class="screen"></span><span class="count"><strong>' + it.position + '</strong></span>' +
            '<span class="play"><img src="/yts/img/pixel-vfl3z5WfW.gif"></span><span class="now-playing">Now playing</span>' +
            '<span dir="ltr" class="title"><span>' + esc(it.title) + '  ' + (it.author ? '<span class="uploader">by ' + esc(it.author) + '</span>' : '') + '</span></span></a></li>';
        }
        ol.innerHTML = html;
        var help = bar.querySelector('#playlist-bar-help'); if (help) help.className = 'hid';
        var cur = ol.querySelector('.playlist-bar-item-playing'), body = bar.querySelector('.yt-uix-slider-body');
        if (cur && body) body.scrollLeft = Math.max(0, cur.offsetLeft - (body.clientWidth - cur.offsetWidth) / 2);
      } catch (e) {}
    }
    reassert();
    [300, 1000, 2500, 5000].forEach(function (ms) { setTimeout(reassert, ms); });
    window.addEventListener('load', function () { reassert(); setTimeout(reassert, 400); });

    var PREV = <?php echo json_encode($plPrevUrl, $ytJsonFlags) ?>;
    var NEXT = <?php echo json_encode($plNextUrl, $ytJsonFlags) ?>;
    var ALL  = <?php echo json_encode($plUrls, $ytJsonFlags) ?>;

    var autoplay = true, shuffle = false;
    try { autoplay = localStorage.getItem('pl_autoplay') !== '0'; shuffle = localStorage.getItem('pl_shuffle') === '1'; } catch (e) {}

    function paint() {
      bar.className = 'active ' + (autoplay ? 'autoplay-on' : 'autoplay-off') + ' ' +
                      (shuffle ? 'shuffle-on' : 'shuffle-off') + ' max';
      bar.style.display = 'block';
      bar.style.visibility = 'visible';
      var a = document.getElementById('playlist-bar-autoplay-button');
      var s = document.getElementById('playlist-bar-shuffle-button');
      if (a) a.className = a.className.replace(/\s*yt-uix-button-toggled/g, '') + (autoplay ? ' yt-uix-button-toggled' : '');
      if (s) s.className = s.className.replace(/\s*yt-uix-button-toggled/g, '') + (shuffle ? ' yt-uix-button-toggled' : '');
    }
    bar.setAttribute('data-list-id', m[1]);
    paint();

    function nextUrl() {
      if (shuffle && ALL.length > 1) {
        var cur = location.pathname + location.search, pool = [];
        for (var i = 0; i < ALL.length; i++) if (ALL[i].indexOf('v=' + (location.search.match(/[?&]v=([^&]+)/) || [,''])[1]) < 0) pool.push(ALL[i]);
        if (pool.length) return pool[Math.floor(Math.random() * pool.length)];
      }
      return NEXT;
    }

    function bind(id, fn) {
      var el = document.getElementById(id);
      if (!el) return;
      el.addEventListener('click', function (e) { e.preventDefault(); e.stopImmediatePropagation(); fn(); }, true);
    }
    bind('playlist-bar-prev-button',    function () { if (PREV) location.href = PREV; });
    bind('playlist-bar-next-button',    function () { var u = nextUrl(); if (u) location.href = u; });
    bind('playlist-bar-autoplay-button', function () { autoplay = !autoplay; try { localStorage.setItem('pl_autoplay', autoplay ? '1' : '0'); } catch (e) {} paint(); });
    bind('playlist-bar-shuffle-button',  function () { shuffle  = !shuffle;  try { localStorage.setItem('pl_shuffle',  shuffle  ? '1' : '0'); } catch (e) {} paint(); });

    var pb = document.getElementById('playlist-bar-prev-button');
    var nb = document.getElementById('playlist-bar-next-button');
    if (pb && !PREV) pb.disabled = true;
    if (nb && !NEXT && !shuffle) nb.disabled = true;

    var cur = bar.querySelector('.playlist-bar-item-playing');
    var body = bar.querySelector('.yt-uix-slider-body');
    if (cur && body) {
      body.scrollLeft = Math.max(0, cur.offsetLeft - (body.clientWidth - cur.offsetWidth) / 2);
    }

    // media-события не всплывают, поэтому capture; работает и для нового <video>
    document.addEventListener('ended', function (e) {
      var v = e.target;
      if (!autoplay || !v || v.tagName !== 'VIDEO') return;
      var host = document.getElementById('watch-player') || document.getElementById('movie_player');
      if (!host || !host.contains(v)) return;
      var u = nextUrl();
      if (u) location.href = u;
    }, true);
  } catch(e) {}
})();
</script>

<?php if (!empty($ytIsVideoOwner)): ?>
        <link rel="stylesheet" href="/yts/cssbin/www-watch-inlineedit-vflwS811J.css">
    <script src="/yts/jsbin/www-watch-edit-vflGVJE5d.js"></script>
  <script>
    yt.setConfig({
      'IS_OWNER_VIEWING': true
    });

    function ytWatchEditInit() {
      if (yt.www && yt.www.watch && typeof yt.www.watch.Edit === 'function') {
        new yt.www.watch.Edit();
        return;
      }
      function $(id) { return document.getElementById(id); }
      function showEl(el) {
        if (!el) return;
        el.style.display = '';
        el.className = (el.className || '').replace(/\bhid\b/g, '').replace(/\s+/g, ' ').trim();
      }
      function hideEl(el) {
        if (!el) return;
        el.style.display = 'none';
        if (!/\bhid\b/.test(el.className || '')) el.className = ((el.className || '') + ' hid').trim();
      }
      function q(cls, root) {
        root = root || document;
        return root.querySelector ? root.querySelector('.' + cls) : null;
      }

      var titleH1 = $('watch-headline-title');
      var titleForm = $('watch-headline-title-form');
      var titleReset = $('watch-headline-title-reset');
      var descBox = $('watch-description');
      var descClip = $('watch-description-clip');
      var metaForm = $('watch-video-info-form');
      var metaReset = $('watch-video-info-reset');
      var privacyIcon = $('watch-privacy-icon');

      if (titleH1 && titleForm) {
        titleH1.style.cursor = 'pointer';
        titleH1.onclick = function() {
          hideEl(titleH1);
          showEl(titleForm);
          var inp = q('yt-uix-form-input-text', titleForm);
          if (inp) { try { inp.focus(); inp.select(); } catch (e) {} }
        };
      }
      if (titleReset && titleForm && titleH1) {
        titleReset.onclick = function() {
          hideEl(titleForm);
          showEl(titleH1);
          return false;
        };
      }
      function openMeta() {
        if (!metaForm) return;
        hideEl(descBox);
        showEl(metaForm);
        try { metaForm.scrollIntoView(); } catch (e) {}
        var ta = q('yt-uix-form-textarea', metaForm);
        if (ta) { try { ta.focus(); ta.select(); } catch (e) {} }
      }
      if (descClip) {
        descClip.style.cursor = 'pointer';
        descClip.onclick = function(e) {
          var t = e.target || e.srcElement;
          if (t && (t.closest && (t.closest('#watch-description-toggle') || t.closest('button')))) return;
          openMeta();
        };
      }
      if (privacyIcon) {
        privacyIcon.onclick = function(e) {
          if (e && e.stopPropagation) e.stopPropagation();
          openMeta();
        };
      }
      if (metaReset && metaForm && descBox) {
        metaReset.onclick = function() {
          showEl(descBox);
          hideEl(metaForm);
          return false;
        };
      }
      if (titleForm) {
        titleForm.onsubmit = function() {
          return true;
        };
      }
    }

    if (yt.pubsub && yt.pubsub.subscribe) {
      yt.pubsub.subscribe('init', ytWatchEditInit);
    } else {
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ytWatchEditInit);
      } else {
        ytWatchEditInit();
      }
    }
  </script>
<?php endif; ?>

<script>
(function () {
  if (!window.yt || !yt.getConfig || !yt.getConfig('LOGGED_IN')) return;

  var group = document.getElementById('watch-like-unlike');
  var likeBtn = document.getElementById('watch-like');
  var dislikeBtn = document.getElementById('watch-unlike');
  var info = document.getElementById('watch-description-extra-info');
  if (!group || !likeBtn || !dislikeBtn || !info) return;

  var likesEl = info.querySelector('.likes');
  var dislikesEl = info.querySelector('.dislikes');
  var likeBar = info.querySelector('.video-extras-sparkbar-likes');
  var dislikeBar = info.querySelector('.video-extras-sparkbar-dislikes');
  if (!likesEl || !dislikesEl) return;

  function readCount(el) {
    var value = parseInt((el.textContent || '').replace(/[^\d]/g, ''), 10);
    return isNaN(value) ? 0 : Math.max(0, value);
  }

  function formatCount(value) {
    return Math.max(0, value).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  }

  function currentRating() {
    if (/(^|\s)liked(\s|$)/.test(group.className)) return 'like';
    if (/(^|\s)unliked(\s|$)/.test(group.className)) return 'dislike';
    if (/(^|\s)yt-uix-button-toggled(\s|$)/.test(likeBtn.className)) return 'like';
    if (/(^|\s)yt-uix-button-toggled(\s|$)/.test(dislikeBtn.className)) return 'dislike';
    return 'none';
  }

  var previousRating = currentRating();
  var dislikeCount = readCount(dislikesEl);
  var syncQueued = false;
  var requestPending = false;

  function paint(likes, dislikes) {
    likes = Math.max(0, likes);
    dislikes = Math.max(0, dislikes);
    likesEl.textContent = formatCount(likes);
    dislikesEl.textContent = formatCount(dislikes);

    var total = likes + dislikes;
    var likePercent = total ? (likes / total) * 100 : 0;
    var dislikePercent = total ? (dislikes / total) * 100 : 0;
    if (likeBar) likeBar.style.width = likePercent + '%';
    if (dislikeBar) dislikeBar.style.width = dislikePercent + '%';
  }

  function syncCounts(rating) {
    if (requestPending) return;
    requestPending = true;

    var token = yt.getAjaxToken('watch_actions_ajax') || '';
    var videoId = <?php echo json_encode((string)$video_id, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '/watch_actions_ajax?action_video_counts=1', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
    xhr.timeout = 12000;

    xhr.onreadystatechange = function () {
      if (xhr.readyState !== 4) return;
      requestPending = false;
      if (xhr.status !== 200) return;

      try {
        var res = yt.net.parseResponse(xhr);
        var xml = res.root;
        if (res.ok !== true || !xml) return;

        var tag = rating === 'like' ? 'like_count_like'
          : (rating === 'dislike' ? 'like_count_dislike' : 'like_count_none');
        var countNode = xml.querySelector(tag);
        if (!countNode) return;
        var likes = parseInt(countNode.textContent, 10);
        if (isNaN(likes)) return;
        paint(likes, dislikeCount);
      } catch (e) {}
    };

    xhr.ontimeout = function () {
      requestPending = false;
    };
    xhr.onerror = function () {
      requestPending = false;
    };

    xhr.send('session_token=' + encodeURIComponent(token)
      + '&video_id=' + encodeURIComponent(videoId));
  }

  function handleStateChange() {
    var nextRating = currentRating();
    if (nextRating === previousRating) return;

    if (previousRating === 'dislike') dislikeCount = Math.max(0, dislikeCount - 1);
    if (nextRating === 'dislike') dislikeCount += 1;

    previousRating = nextRating;
    paint(readCount(likesEl), dislikeCount);
    syncCounts(nextRating);
  }

  var observer = new MutationObserver(function () {
    if (syncQueued) return;
    syncQueued = true;
    window.setTimeout(function () {
      syncQueued = false;
      handleStateChange();
    }, 0);
  });

  observer.observe(group, { attributes: true, attributeFilter: ['class'] });
  observer.observe(likeBtn, { attributes: true, attributeFilter: ['class'] });
  observer.observe(dislikeBtn, { attributes: true, attributeFilter: ['class'] });
})();
</script>

  <script>
  (function () {
    if (!window.yt || !yt.getConfig || !yt.getConfig('LOGGED_IN')) return;

    var VIDEO_ID = yt.getConfig('VIDEO_ID') || '';
    var TOKEN = yt.getAjaxToken('addto_ajax') || yt.getConfig('XSRF_TOKEN') || '';

    var menu = document.getElementById('shared-addto-menu');
    if (!menu) return;

    var SLIDE_MS = 300;
    var LIST = 'addto-list-panel';
    var LOADING = 'addto-list-loading-panel';

    var anchorBtn = null;
    var playlistsLoaded = false, playlistsLoading = false;
    var current = null;
    var activeId = LIST, panelTimer = null;

    function byId(id) { return document.getElementById(id); }
    function hasClass(el, c) { return !!el && (' ' + el.className + ' ').indexOf(' ' + c + ' ') !== -1; }
    function addClass(el, c) { if (el && !hasClass(el, c)) el.className = (el.className + ' ' + c).replace(/^\s+|\s+$/g, ''); }
    function removeClass(el, c) {
      if (!el) return;
      el.className = (' ' + el.className + ' ').split(' ' + c + ' ').join(' ').replace(/\s+/g, ' ').replace(/^\s+|\s+$/g, '');
    }
    function isOpen() { return menu.style.display === 'block' && !hasClass(menu, 'hid'); }
    function esc(s) {
      return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function hideWatchActionsLoading() {
      var box = byId('watch-actions-area-container');
      if (box) { addClass(box, 'hid'); box.style.height = ''; box.style.display = 'none'; }
      addClass(byId('watch-actions-loading'), 'hid');
    }

    function resetPanels(id) {
      var ps = menu.querySelectorAll('.menu-panel');
      for (var i = 0; i < ps.length; i++) {
        removeClass(ps[i], 'active-panel'); removeClass(ps[i], 'dismissed-panel');
        removeClass(ps[i], 'slide'); removeClass(ps[i], 'fade');
      }
      addClass(byId(id), 'active-panel');
      activeId = id;
      clearHover();
    }
    function settle() {
      if (panelTimer) { clearTimeout(panelTimer); panelTimer = null; }
      resetPanels(activeId);
    }
    function showPanel(id, mode) {
      settle();
      if (id === activeId) return;
      var from = byId(activeId), to = byId(id);
      if (!to) return;
      if (!mode || mode === 'none' || !isOpen()) { resetPanels(id); return; }
      addClass(to, mode);
      void to.offsetWidth;
      removeClass(from, 'active-panel');
      addClass(from, 'dismissed-panel'); addClass(from, mode);
      addClass(to, 'active-panel');
      activeId = id;
      panelTimer = setTimeout(function () { panelTimer = null; resetPanels(activeId); }, SLIDE_MS + 50);
    }

    function positionMenu() {
      if (!anchorBtn || !anchorBtn.getBoundingClientRect) return;
      var r = anchorBtn.getBoundingClientRect();
      var sx = window.pageXOffset || document.documentElement.scrollLeft || 0;
      var sy = window.pageYOffset || document.documentElement.scrollTop || 0;
      var w = menu.offsetWidth || 211;
      var vw = document.documentElement.clientWidth || window.innerWidth;
      var left = sx + r.left, flip = false;
      if (r.left + w > vw - 4) { left = sx + r.right - w; flip = true; }
      menu.style.top = (sy + r.bottom - 1) + 'px';
      menu.style.left = Math.max(sx + 2, left) + 'px';
      if (flip) addClass(menu, 'flip'); else removeClass(menu, 'flip');
    }

    function openMenu(btn) {
      anchorBtn = btn || anchorBtn;
      removeClass(menu, 'hid');
      menu.style.display = 'block';
      addClass(anchorBtn, 'yt-uix-button-active');
      settle();
      resetPanels(playlistsLoaded ? LIST : LOADING);
      positionMenu();
      loadPlaylists();
    }

    function closeMenu() {
      settle();
      menu.style.display = 'none';
      addClass(menu, 'hid');
      removeClass(anchorBtn, 'yt-uix-button-active');
      clearHover();
    }

    function post(action, params, cb) {
      var endpoints = ['/playlist_ajax', '/addto_ajax'];
      var body = 'session_token=' + encodeURIComponent(TOKEN) +
                 '&video_ids=' + encodeURIComponent(VIDEO_ID) +
                 '&video_id=' + encodeURIComponent(VIDEO_ID) + (params || '');
      function tryOne(i) {
        if (i >= endpoints.length) { cb(false, 'Network error', '', null); return; }
        var x = new XMLHttpRequest();
        x.open('POST', endpoints[i] + '?' + action + '=1', true);
        x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        if (TOKEN) {
          try { x.setRequestHeader('X-Youtube-Session-Token', TOKEN); } catch (e) {}
        }
        x.timeout = 20000;
        var done = false;
        function finish() {
          if (done) return;
          done = true;
          if (x.status === 404 && i + 1 < endpoints.length) { tryOne(i + 1); return; }
          var res = yt.net.parseResponse(x);
          var ok = res.ok === true;
          var pid = (res.data && res.data.playlist_id) || '';
          var err = res.err || (x.status === 0 ? 'Network error' : '');
          if (!ok) console.warn('[addto]', action, x.status, res.text.slice(0, 240));
          cb(ok, err, pid, res);
        }
        x.onreadystatechange = function () { if (x.readyState === 4) finish(); };
        x.ontimeout = finish;
        x.send(body);
      }
      tryOne(0);
    }

    function rowHtml(id, name, isPrivate, inPlaylist, count) {
      return '<li class="playlist-item" data-playlist-id="' + esc(id) + '">' +
        '<span class="yt-uix-button-menu-item" data-list-id="' + esc(id) +
        '" data-list-name="' + esc(name) + '" data-in-playlist="' + (inPlaylist ? '1' : '0') + '">' +
        (isPrivate ? '<span class="private-icon" title="Private"></span>' : '') +
        '<span class="playlist-name">' + esc(name) + '</span>' +
        (count != null ? '<span class="playlist-count">(' + count + ')</span>' : '') +
        '</span></li>';
    }

    function loadPlaylists() {
      if (playlistsLoading || playlistsLoaded) return;
      var ul = byId('addto-playlist-list');
      if (!ul) return;
      playlistsLoading = true;
      post('action_get_playlists', '', function (ok, err, pid, res) {
        playlistsLoading = false;
        var html = res ? res.html : '';
        if (ok && html) {
          ul.innerHTML = html;
          playlistsLoaded = true;
        } else {
          ul.innerHTML = '<li class="playlist-item playlist-message"><span class="addto-message-row">Could not load your playlists</span></li>' +
                         rowHtml('FL', 'Favorites', true, false, null);
          playlistsLoaded = false;
        }
        if (isOpen() && activeId === LOADING) showPanel(LIST, 'none');
      });
    }

    function appendPlaylistRow(id, name, isPrivate) {
      var ul = byId('addto-playlist-list');
      if (!ul) return;
      var old = ul.querySelectorAll('.playlist-message');
      for (var i = 0; i < old.length; i++) old[i].parentNode.removeChild(old[i]);
      ul.insertAdjacentHTML('beforeend', rowHtml(id, name, isPrivate, true, null));
      playlistsLoaded = true;
    }

    function updateNoteState() {
      var ta = byId('addto-note'), btn = byId('addto-note-save');
      var cnt = byId('addto-note-counter'), lab = byId('addto-note-label');
      if (!ta) return;
      var left = 150 - ta.value.length;
      if (cnt) { cnt.textContent = String(left); if (left < 0) addClass(cnt, 'too-many'); else removeClass(cnt, 'too-many'); }
      if (btn) btn.disabled = ta.value.replace(/\s+/g, '') === '' || left < 0;
      if (lab) { if (ta.value.length > 0) addClass(lab, 'hid'); else removeClass(lab, 'hid'); }
    }

    function showNoteInput(name, id, mode) {
      current = { id: id, name: name };
      byId('addto-note-title').textContent = name;
      byId('addto-note').value = '';
      updateNoteState();
      showPanel('addto-note-input-panel', mode);
      setTimeout(function () { if (activeId === 'addto-note-input-panel') { try { byId('addto-note').focus(); } catch (e) {} } }, SLIDE_MS + 60);
    }

    function showSaved(message, name, mode) {
      byId('addto-saved-message').textContent = message;
      byId('addto-saved-title').textContent = name;
      showPanel('addto-list-saved-panel', mode);
    }

    function showError(msg, panelId, mode) {
      var el = menu.querySelector('#' + panelId + ' .error-details');
      if (el) el.textContent = msg || '';
      showPanel(panelId, mode || 'slide');
    }

    function toggleRow(row) {
      if (hasClass(row, 'addto-busy')) return;
      var id = row.getAttribute('data-list-id');
      var name = row.getAttribute('data-list-name') || id;
      var isWL = id === 'WL';
      var inPl = !isWL && row.getAttribute('data-in-playlist') === '1';
      var action = isWL ? 'action_add_to_watch_later_list' : (inPl ? 'action_remove_video' : 'action_add_video');

      addClass(row, 'addto-busy');
      var savingShown = false;
      var t = setTimeout(function () { savingShown = true; showPanel('addto-list-saving-panel', 'slide'); }, 250);

      post(action, isWL ? '' : '&playlist_id=' + encodeURIComponent(id), function (ok, err) {
        clearTimeout(t);
        removeClass(row, 'addto-busy');
        if (ok && !isWL) row.setAttribute('data-in-playlist', inPl ? '0' : '1');
        if (!isOpen()) return;
        var mode = savingShown ? 'fade' : 'slide';
        if (!ok) { showError(err || 'Could not update the playlist.', 'addto-list-error-panel', mode); return; }
        if (isWL)      showSaved('Added to', 'Watch Later', mode);
        else if (inPl) showSaved('Removed from playlist:', name, mode);
        else           showNoteInput(name, id, mode);
      });
    }

    function saveNote() {
      var ta = byId('addto-note'), btn = byId('addto-note-save');
      if (!ta || !current || btn.disabled) return;
      btn.disabled = true;
      post('action_add_note', '&playlist_id=' + encodeURIComponent(current.id) +
           '&note=' + encodeURIComponent(ta.value.substring(0, 150)),
        function (ok, err) {
          if (!isOpen()) return;
          if (!ok) { showError(err || 'Please try again.', 'addto-note-error-panel', 'slide'); updateNoteState(); return; }
          showPanel('addto-note-saved-panel', 'fade');
        });
    }

    function openCreate() {
      var inpt = byId('addto-create-name');
      inpt.value = '';
      byId('addto-create-privacy').value = 'PRIVATE';
      byId('addto-create-submit').disabled = true;
      byId('addto-create-error').style.display = 'none';
      showPanel('addto-create-panel', 'slide');
      setTimeout(function () { if (activeId === 'addto-create-panel') { try { inpt.focus(); } catch (e) {} } }, SLIDE_MS + 60);
    }

    function submitCreate() {
      var name = byId('addto-create-name').value.replace(/^\s+|\s+$/g, '');
      var priv = byId('addto-create-privacy').value;
      var er = byId('addto-create-error'), btn = byId('addto-create-submit');
      if (!name || btn.disabled) return;
      btn.disabled = true;
      post('action_create_playlist',
        '&new_playlist_name=' + encodeURIComponent(name) + '&new_playlist_privacy=' + encodeURIComponent(priv),
        function (ok, err, newId) {
          if (!ok || !newId) {
            er.textContent = err || 'Could not create the playlist.';
            er.style.display = 'block';
            btn.disabled = false;
            return;
          }
          appendPlaylistRow(newId, name, priv !== 'PUBLIC');
          if (isOpen()) showNoteInput(name, newId, 'slide');
        });
    }

    function visibleRows() {
      var all = menu.querySelectorAll('#' + LIST + ' .yt-uix-button-menu-item'), out = [];
      for (var i = 0; i < all.length; i++) {
        if (all[i].getAttribute('data-list-id') || all[i].getAttribute('data-action')) out.push(all[i]);
      }
      return out;
    }
    function clearHover() {
      var h = menu.querySelectorAll('.addto-hover');
      for (var i = 0; i < h.length; i++) removeClass(h[i], 'addto-hover');
    }
    function moveHover(dir) {
      var rows = visibleRows(), idx = -1;
      for (var i = 0; i < rows.length; i++) if (hasClass(rows[i], 'addto-hover')) idx = i;
      clearHover();
      if (!rows.length) return;
      idx += dir;
      if (idx < 0) idx = rows.length - 1;
      if (idx >= rows.length) idx = 0;
      addClass(rows[idx], 'addto-hover');
      var box = menu.querySelector('.playlists');
      if (box && box.contains(rows[idx])) {
        var t = rows[idx].offsetTop - box.offsetTop, b = t + rows[idx].offsetHeight;
        if (t < box.scrollTop) box.scrollTop = t;
        else if (b > box.scrollTop + box.clientHeight) box.scrollTop = b - box.clientHeight;
      }
    }

    function findAddtoButton(t) {
      while (t && t !== document) {
        if (t.getAttribute && t.getAttribute('data-addto-trigger')) return t;
        t = t.parentNode;
      }
      return null;
    }

    document.addEventListener('click', function (e) {
      var btn = findAddtoButton(e.target);
      if (!btn) return;
      e.preventDefault();
      hideWatchActionsLoading();
      setTimeout(hideWatchActionsLoading, 50);
      setTimeout(hideWatchActionsLoading, 300);
      if (isOpen() && anchorBtn === btn) closeMenu(); else openMenu(btn);
    }, false);

    document.addEventListener('click', function (e) {
      if (!isOpen()) return;
      var t = e.target;
      if (!menu.contains(t)) {
        if (findAddtoButton(t)) return;
        closeMenu();
        return;
      }
      while (t && t !== menu) {
        if (hasClass(t, 'close-note')) { e.preventDefault(); closeMenu(); return; }
        if (hasClass(t, 'show-menu-link')) { e.preventDefault(); showPanel(LIST, 'slide'); return; }
        if (t.id === 'addto-note-save') { e.preventDefault(); saveNote(); return; }
        if (t.id === 'addto-create-cancel') { e.preventDefault(); showPanel(LIST, 'slide'); return; }
        if (t.id === 'addto-create-submit') { e.preventDefault(); submitCreate(); return; }
        if (t.getAttribute && t.getAttribute('data-action') === 'create-playlist') {
          e.preventDefault(); e.stopPropagation(); openCreate(); return;
        }
        if (t.getAttribute && t.getAttribute('data-list-id')) {
          e.preventDefault(); e.stopPropagation(); toggleRow(t); return;
        }
        t = t.parentNode;
      }
    }, true);

    menu.addEventListener('input', function (e) {
      if (e.target && e.target.id === 'addto-note') updateNoteState();
      if (e.target && e.target.id === 'addto-create-name') {
        byId('addto-create-submit').disabled = e.target.value.replace(/\s+/g, '') === '';
        byId('addto-create-error').style.display = 'none';
      }
    }, false);

    menu.addEventListener('mouseover', function () { clearHover(); }, false);

    document.addEventListener('keydown', function (e) {
      if (!isOpen()) return;
      var k = e.keyCode, tag = (e.target && e.target.tagName || '').toLowerCase();
      if (k === 27) { closeMenu(); return; }
      if (tag === 'input' && e.target.id === 'addto-create-name' && k === 13) {
        e.preventDefault(); submitCreate(); return;
      }
      if (tag === 'textarea' || tag === 'input' || tag === 'select') return;
      if (activeId === LIST) {
        if (k === 40) { e.preventDefault(); moveHover(1); }
        else if (k === 38) { e.preventDefault(); moveHover(-1); }
        else if (k === 13) {
          var h = menu.querySelector('.addto-hover');
          if (h) { e.preventDefault(); toggleRow(h); }
        }
      }
    }, true);

    window.addEventListener('resize', function () { if (isOpen()) positionMenu(); }, false);
  })();
  </script>
</body>
</html>