<?php
/**
 * Run On Console — public blog pages rendered from the CMS database.
 *
 * Interim fix until the React app reads blogs from the API.
 *
 *   /blogs/                      -> listing          (blog-render.php)
 *   /blogs/{slug}/               -> single post      (blog-render.php?slug=...)
 *   /sitemaps/blogs-sitemap.xml  -> blog sitemap     (blog-render.php?sitemap=1)
 *   /news/                       -> news listing     (blog-render.php?news=1)
 *   /news/{slug}/                -> news story       (blog-render.php?news=1&slug=...)
 *   /sitemaps/news-sitemap.xml   -> Google News sitemap, last 2 days (blog-render.php?news=1&sitemap=1)
 *   /guides/                     -> guides, by type  (blog-render.php?guides=1, ?type=buying ...)
 *   /guides/{slug}/              -> one guide        (blog-render.php?guides=1&slug=...)
 *   /sitemaps/guides-sitemap.xml -> guides sitemap   (blog-render.php?guides=1&sitemap=1)
 *   /updates/                    -> blogs, guides and news together with filters (blog-render.php?updates=1, Deploy 71)
 *
 * Guides (Deploy 70) are posts the owner writes in the CMS with the category "Guides" or "Guides: <type>"
 * (Guides: Buying, Guides: How to use, Guides: Setup, Guides: Game setup ...). Routes: cli-guides.php.
 *
 * News stories are posts with the category "News" (written by api/v1/cms/news-engine-lib.php
 * or in the CMS). They live at /news/{slug}/; a /blogs/ address of a story (or a /news/
 * address of a blog post) sends the visitor to the right one with a 301.
 *
 * The site's own design is reused: header, footer, fonts and CSS come from the
 * prerendered HTML saved in /cms-templates/ by cli-blog-routing.php. The React
 * bundle is NOT loaded on these pages, because the bundle only knows the blogs
 * it was built with and would replace a new post with its 404 screen.
 *
 * Only published posts are shown. Every published post is index, follow with a
 * self-referencing canonical; there is no per-post robots or canonical override.
 */

declare(strict_types=1);

const ROC_PUBLIC_URL = 'https://runonconsole.com';
const ROC_PER_PAGE   = 10;   // posts or news stories per page (owner: at most 10)
// Deploy 149: the owner signs the posts. Up here with the other constants: a top-level const exists only once the
// file has run past it, and the routing below renders pages first (149b: they were further down, every post failed).
const ROC_OWNER = 'Omar Abobakar';
const ROC_OWNER_URL = '/author/omar-abobakar/';
const ROC_OWNER_PHOTO = '/images/omar-abobakar.webp';
const ROC_OWNER_LINKEDIN = 'https://www.linkedin.com/in/omar-abo-bakar/';

$ROOT = __DIR__;
require_once __DIR__ . '/api/v1/error-monitor.php';   // Deploy 193: crashes are written down (cron/cli-errors.php)

// page-render.php includes this file only for its helper functions.
if (!defined('ROC_RENDER_LIB_ONLY')) {
/* ------------------------------------------------------------ request */

$slug     = isset($_GET['slug']) ? strtolower(trim((string)$_GET['slug'], "/ \t\n\r")) : '';
$isMap    = isset($_GET['sitemap']);
$query    = isset($_GET['q']) ? trim(mb_substr((string)$_GET['q'], 0, 80)) : '';
$page     = max(1, (int)($_GET['page'] ?? 1));
$isNews   = isset($_GET['news']);
$isGuide  = isset($_GET['guides']);
$section  = $isNews ? 'news' : ($isGuide ? 'guides' : 'blogs');

if ($slug !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
    rocNotFound($ROOT);
}

// List pages live at /news/page/2/ and /blogs/page/2/ (cli-news-pages.php): old ?page=2 links move there.
$reqPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
if ($slug === '' && !$isMap && !isset($_GET['json']) && !isset($_GET['updates']) && isset($_GET['page'])) {
    $pretty = strpos($reqPath, '/page/') !== false;
    if (!$pretty || $page === 1) {
        header('Location: ' . rocPageUrl('/' . $section . '/', $page) . ($query !== '' ? '?q=' . rawurlencode($query) : ''), true, 301);
        exit;
    }
}

/* ----------------------------------------------------------- database */

$pdo = null;
try {
    ob_start();
    if (!defined('ROC_NO_SESSION')) define('ROC_NO_SESSION', 1);   // Deploy 211: a public page needs no visitor session
    require_once $ROOT . '/api/v1/config.php';
    ob_end_clean();
    require_once $ROOT . '/api/v1/cms/cms-html.php';
    $pdo = function_exists('getDBConnection') ? getDBConnection() : null;
} catch (\Throwable $e) {
    while (ob_get_level() > 0) ob_end_clean();
    error_log('blog-render bootstrap: ' . $e->getMessage());
    $pdo = null;
}

// config.php is shared with the JSON API; undo anything it set for that.
if (!headers_sent()) {
    header_remove('X-Robots-Tag');
    header_remove('Content-Type');
    header_remove('Access-Control-Allow-Origin');
    header_remove('Access-Control-Allow-Credentials');
    foreach (['Set-Cookie', 'Expires', 'Pragma', 'Cache-Control'] as $hh) header_remove($hh);   // Deploy 211: Cloudflare keeps no page with a cookie
}

if (!$pdo) {
    // Database down: serve the old static file if one exists rather than an error.
    $static = $slug === '' ? $ROOT . '/blogs/index.html' : $ROOT . '/blogs/' . $slug . '/index.html';
    if (!$isMap && is_file($static)) {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-cache');
        readfile($static);
        exit;
    }
    http_response_code(503);
    header('Retry-After: 120');
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Temporarily unavailable. Please try again in a moment.';
    exit;
}

/* ------------------------------------------------------------ routing */

if ($isMap) {
    if ($isNews) rocNewsSitemap($pdo);
    if ($isGuide) rocGuidesSitemap($pdo);
    rocSitemap($pdo);
}
if ($slug !== '') {
    $post = rocFetchPost($pdo, $slug);
    if (!$post) rocNotFound($ROOT);
    if (rocSectionOf($post) !== $section) {
        header('Location: ' . rocPostUrlOf($post), true, 301);
        exit;
    }
    rocRenderPost($ROOT, $post, $pdo);
}
if (isset($_GET['updates'])) rocRenderUpdates($ROOT, $pdo, $page);   // /updates/ (cli-updates.php)
if (isset($_GET['feed'])) rocFeed($pdo, (string)$_GET['feed']);       // /feed.xml, /news/feed.xml ... (cli-feed.php, Deploy 97)
if (isset($_GET['json'])) {
    // Published posts for the header search box (/blogs/?json=1).
    // Also used by the home page's latest-articles section (image, date).
    $rows = $pdo->query("SELECT title, slug, category, excerpt, image, image_alt, published_at FROM blogs WHERE status = 'published' ORDER BY published_at DESC")->fetchAll(PDO::FETCH_ASSOC);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    echo json_encode(array_map(function ($r) {
        $pub = rocDate($r['published_at'] ?? null);
        return ['t' => (string)$r['title'], 'c' => rocCategoryLabel((string)($r['category'] ?? '')), 'e' => mb_substr((string)($r['excerpt'] ?? ''), 0, 160),
                'u' => '/' . rocSectionOf($r) . '/' . $r['slug'] . '/', 'i' => (string)($r['image'] ?? ''), 'a' => (string)($r['image_alt'] ?? ''),
                'd' => $pub ? gmdate('Y-m-d', $pub) : ''];
    }, $rows), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if ($isGuide) rocRenderGuides($ROOT, $pdo, $page, (string)($_GET['type'] ?? ''));
rocRenderList($ROOT, $pdo, $query, $page, $isNews);
}


/* ==================================================================== */
/*                               data                                   */
/* ==================================================================== */

function rocFetchPost(PDO $pdo, string $slug): ?array {
    $stmt = $pdo->prepare("SELECT * FROM blogs WHERE slug = ? AND status = 'published' LIMIT 1");
    $stmt->execute([$slug]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function rocOrderSql(): string {
    return 'ORDER BY COALESCE(published_at, created_at) DESC, id DESC';
}

/* ==================================================================== */
/*                              helpers                                 */
/* ==================================================================== */

function rocH($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function rocAbs(string $url): string {
    $url = trim($url);
    if ($url === '') return '';
    if (preg_match('#^https?://#i', $url)) return $url;
    if ($url[0] !== '/') $url = '/' . $url;
    return ROC_PUBLIC_URL . $url;
}

function rocPostUrl(string $slug, bool $news = false): string {
    return ROC_PUBLIC_URL . ($news ? '/news/' : '/blogs/') . $slug . '/';
}

/** Guides: the category "Guides" or "Guides: <type>" (written by the owner in the CMS). */
function rocGuideSql(): string { return "(LOWER(category) IN ('guides', 'guide') OR LOWER(category) LIKE 'guides:%' OR LOWER(category) LIKE 'guide:%')"; }
function rocNotGuideSql(): string { return "NOT (LOWER(COALESCE(category, '')) IN ('guides', 'guide') OR LOWER(COALESCE(category, '')) LIKE 'guides:%' OR LOWER(COALESCE(category, '')) LIKE 'guide:%')"; }
function rocIsGuide(array $p): bool { return (bool)preg_match('/^guides?\s*(:.*)?$/i', trim((string)($p['category'] ?? ''))); }
/** The guide's type ("Buying", "Game setup" ...) from "Guides: Buying"; '' when none. */
function rocGuideType(array $p): string { return preg_match('/^guides?\s*:\s*(.+)$/i', trim((string)($p['category'] ?? '')), $m) ? ucfirst(trim($m[1])) : ''; }
/** Where a post lives: news, guides or blogs. */
/** Deploy 207: published guides (true) or blog posts (false, news not counted). */
function rocGdCount(PDO $pdo, bool $guides): int {
    try { return (int)$pdo->query("SELECT COUNT(*) FROM blogs WHERE status = 'published' AND " . ($guides ? rocGuideSql() : "(category IS NULL OR (category <> 'News' AND " . rocNotGuideSql() . '))'))->fetchColumn(); }
    catch (\Throwable $e) { return 0; }
}
function rocSectionOf(array $p): string { return rocIsNews($p) ? 'news' : (rocIsGuide($p) ? 'guides' : 'blogs'); }
function rocPostUrlOf(array $p): string { return ROC_PUBLIC_URL . '/' . rocSectionOf($p) . '/' . $p['slug'] . '/'; }

/** News stories are posts with the category "News". */
function rocIsNews(array $p): bool {
    return strcasecmp(trim((string)($p['category'] ?? '')), 'News') === 0;
}

/**
 * A meta description that ends cleanly (search results show about 155 characters): a description cut
 * mid-word ("… launch, maki…") ends at its last full sentence instead, or at a whole word with "…".
 */
function rocDescFit(string $d, int $max = 155): string {
    // Deploy 146: whole sentences (rocSeoSentence, Deploy 143-144): a long description in the database was cut
    // here to "...for gamers seeking…" on every page view.
    $lib = __DIR__ . '/api/v1/cms/seo-check-lib.php';
    if (is_file($lib)) { require_once $lib; if (function_exists('rocSeoSentence')) return rocSeoSentence($d, $max); }
    $d = trim((string)preg_replace('/\s+/u', ' ', $d));
    $cut = (bool)preg_match('/(…|\.\.\.)$/u', $d);
    $d = rtrim((string)preg_replace('/(…|\.\.\.)$/u', '', $d));
    if (!$cut && mb_strlen($d) <= $max) return $d;
    $head = mb_substr($d, 0, $max);
    // the last sentence end that keeps at least 70 characters
    if (preg_match_all('/[.!?](?=\s|$)/u', $head, $m, PREG_OFFSET_CAPTURE)) {
        $end = end($m[0]);
        $pos = mb_strlen(substr($head, 0, $end[1])) + 1;
        if ($pos >= 70) return mb_substr($head, 0, $pos);
    }
    $head = mb_substr($d, 0, $max - 1);
    $sp = mb_strrpos($head, ' ');
    if ($sp !== false && $sp > 60) $head = mb_substr($head, 0, $sp);
    return rtrim($head, " ,;:–-") . '…';
}

/**
 * "Leave a comment" under every blog post, guide and news story. It is not published on the page:
 * it goes to comments@runonconsole.com through /api/v1/messages.php (kind comment, CMS > Messages)
 * and the reader gets a copy.
 */
function rocCommentForm(string $title, string $url): string {
    $t = rocH($title); $u = rocH($url);
    return '<style>.rc-box{margin-top:2.5rem;border:1px solid #d1fae5;border-radius:1.25rem;padding:1.25rem;background:#f8fffb}'
        . '.rc-box h2{font:800 1.2rem Outfit,Inter,sans-serif;color:#064e3b;margin:0 0 .25rem}.rc-box p.rc-sub{font-size:.85rem;color:#64748b;margin:0 0 1rem}'
        . '.rc-grid{display:grid;gap:.75rem}@media(min-width:640px){.rc-grid{grid-template-columns:1fr 1fr}}'
        . '.rc-box input,.rc-box textarea{width:100%;border:1px solid #cbd5e1;border-radius:.75rem;padding:.7rem .85rem;font:inherit;font-size:.9rem;background:#fff;color:#0f172a;outline:none}'
        . '.rc-box input:focus,.rc-box textarea:focus{border-color:#10b981;box-shadow:0 0 0 3px rgba(16,185,129,.15)}.rc-box textarea{margin-top:.75rem;min-height:110px;resize:vertical}'
        . '.rc-box button{margin-top:.75rem;background:#047857;color:#fff;border:0;border-radius:.75rem;padding:.75rem 1.25rem;font:800 .9rem Outfit,Inter,sans-serif;cursor:pointer}.rc-box button:disabled{opacity:.6}'
        . '.rc-msg{margin-top:.75rem;font-size:.9rem;font-weight:600}.rc-msg.ok{color:#047857}.rc-msg.bad{color:#be123c}'
        . 'html.roc-dark .rc-box{background:rgba(16,185,129,.06);border-color:rgba(52,211,153,.3)}html.roc-dark .rc-box h2{color:#a7f3d0}'
        . 'html.roc-dark .rc-box input,html.roc-dark .rc-box textarea{background:#0b1220;border-color:#334155;color:#e2e8f0}html.roc-dark .rc-msg.ok{color:#6ee7b7}html.roc-dark .rc-msg.bad{color:#fda4af}'
        // After sending: the comment flies to the Head of Community, and the reply comes back to the inbox.
        . '.rc-dt{display:flex;align-items:center;gap:6px;margin:.6rem 0 .3rem;font-size:.75rem;font-weight:700;color:#047857}.rc-dt span{padding:.3rem .55rem;border-radius:99px;background:#ecfdf5;border:1px solid #a7f3d0;white-space:nowrap}'
        . '.rc-dt i{position:relative;flex:1;min-width:24px;height:3px;border-radius:99px;background:rgba(16,185,129,.2);overflow:hidden}.rc-dt i::after{content:"";position:absolute;inset:0;background:#10b981;transform:scaleX(0);transform-origin:left;animation:rcfill 1.2s ease forwards}'
        . '.rc-dt i.r::after{animation-delay:1.3s}.rc-dt span.h{animation:rcpop .5s ease 1.2s both}@keyframes rcfill{to{transform:scaleX(1)}}@keyframes rcpop{0%{transform:scale(1)}50%{transform:scale(1.12)}100%{transform:scale(1)}}'
        . 'html.roc-dark .rc-dt{color:#6ee7b7}html.roc-dark .rc-dt span{background:rgba(16,185,129,.12);border-color:rgba(52,211,153,.35)}@media(prefers-reduced-motion:reduce){.rc-dt i::after{animation:none;transform:none}}</style>'
        . '<section class="rc-box" aria-labelledby="rc-h"><h2 id="rc-h">Leave a comment</h2>'
        . '<p class="rc-sub">Questions, corrections or your own experience: it goes to comments@runonconsole.com and you get a copy. If it helps other readers, we may show your question (first name only) and our answer on this page.</p>'
        . '<form class="rc-form" data-title="' . $t . '" data-url="' . $u . '" novalidate>'
        . '<input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">'
        . '<div class="rc-grid"><input name="name" required maxlength="120" placeholder="Your name" aria-label="Your name">'
        . '<input name="email" type="email" required maxlength="150" placeholder="Your email (not shown)" aria-label="Your email"></div>'
        . '<textarea name="message" required maxlength="5000" placeholder="Your comment" aria-label="Your comment"></textarea>'
        . '<button type="submit">Send comment</button><div class="rc-msg" role="status"></div></form></section>'
        . '<script>(function(){var f=document.querySelector(".rc-form");if(!f)return;f.addEventListener("submit",function(e){e.preventDefault();'
        . 'var m=f.querySelector(".rc-msg"),b=f.querySelector("button"),v=function(n){return (f.elements[n].value||"").trim()};'
        . 'if(!v("name")||!v("message")||!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v("email"))){m.className="rc-msg bad";m.textContent="Please fill in your name, a valid email and your comment.";return}'
        . 'b.disabled=true;m.className="rc-msg";m.textContent="Sending…";'
        . 'fetch("/api/v1/messages.php",{method:"POST",headers:{"Content-Type":"application/json"},credentials:"same-origin",body:JSON.stringify({kind:"comment",name:v("name"),email:v("email"),'
        . 'subject:"Comment on: "+f.dataset.title,message:v("message"),meta:{page:f.dataset.url},website:v("website")})})'
        . '.then(function(r){return r.json().catch(function(){return {}})}).then(function(d){if(d&&d.success){if(window.rocTrack)rocTrack("roc_comment",f.dataset.title,location.pathname);m.className="rc-msg ok";m.innerHTML="<div class=\"rc-dt\"><span>You</span><i></i><span class=\"h\">Head of Community</span><i class=\"r\"></i><span>Your inbox</span></div>"+"Thanks! Your comment has reached our Head of Community ("+d.reference+"). You will get a reply soon by email; a copy is in your inbox.";f.elements.message.value=""}'
        . 'else{m.className="rc-msg bad";m.textContent=(d&&d.error)||"Your comment could not be sent. Please email comments@runonconsole.com."}})'
        . '.catch(function(){m.className="rc-msg bad";m.textContent="No connection. Please try again."}).then(function(){b.disabled=false})})})();</script>';
}

function rocDate(?string $v): ?int {
    if (!$v || strpos($v, '0000-00-00') === 0) return null;
    $t = strtotime($v);
    return $t ?: null;
}

function rocPublished(array $p): ?int {
    return rocDate($p['published_at'] ?? null) ?? rocDate($p['created_at'] ?? null);
}

function rocModified(array $p): ?int {
    return rocDate($p['content_modified_at'] ?? null)
        ?? rocDate($p['updated_at'] ?? null)
        ?? rocPublished($p);
}

/** "guides-deals" -> "Guides Deals"; "Guides & Deals" stays as written. */
function rocCategoryLabel(?string $cat): string {
    $cat = trim((string)$cat);
    if ($cat === '' || strtolower($cat) === 'general') return 'Gaming Guide';
    if (strpos($cat, ' ') === false && preg_match('/^[a-z0-9-]+$/', $cat)) {
        return ucwords(str_replace('-', ' ', $cat));
    }
    return $cat;
}

function rocInitials(string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) $out .= mb_strtoupper(mb_substr($p, 0, 1));
    return $out !== '' ? $out : 'RC';
}

/**
 * Game names in a post link to their "Can I run" page (Deploy 85): the first mention of each, at most 6
 * a post, never inside a link, a heading, code or a caption. Names of two or more words match in any
 * case ("Elden Ring" = "ELDEN RING"); one-word names only as written and when they are not everyday
 * words ("Control", "Portal" ...), so ordinary text is never linked by mistake.
 */
const ROC_GAMELINK_SKIP = ['control', 'portal', 'inside', 'journey', 'grounded', 'rust', 'prey', 'stray', 'limbo', 'raft', 'dredge', 'outlast', 'hades',
    'tunic', 'abzu', 'gris', 'sifu', 'celeste', 'firewatch', 'brotato', 'spiritfarer', 'unpacking', 'rise', 'rematch', 'squad', 'enlisted', 'warframe',
    'paladins', 'smite', 'deceit', 'turbo', 'the', 'game', 'games', 'steam', 'windows', 'battlefield', 'minecraft', 'roblox', 'valorant', 'overwatch'];
function rocGameLinks(string $root, string $html, ?PDO $pdo = null): string {
    if ($html === '' || !is_file($root . '/api/v1/game-pages-lib.php')) return $html;
    // The linked text is kept in ~/roc-cms-cache/gamelinks/ (the same post, game list and CMS changes = the same result).
    $edits = '';
    if ($pdo) try { $st = $pdo->prepare("SELECT setting_value FROM cms_settings WHERE setting_key = 'game_edits' LIMIT 1"); $st->execute(); $edits = (string)$st->fetchColumn(); } catch (\Throwable $e) {}
    $cdir = dirname($root) . '/roc-cms-cache/gamelinks';
    // Deploy 209: the list counts by its date, not the file time: that changes every few minutes while Steam games are
    // added, and every post was linked again (and kept once more) each time.
    require_once $root . '/api/v1/game-pages-lib.php';
    // Deploy 250: the list of game pages for Google is part of the key, so a new list links the posts again.
    $cfile = $cdir . '/' . md5($html . '|' . rocGpUpdated($root) . '|' . md5($edits) . '|' . (string)@md5_file($root . '/api/v1/games-index.json') . '|250') . '.html';
    if (is_file($cfile)) return (string)file_get_contents($cfile);
    static $sets = null;
    if ($sets === null) {
        $sets = [[], [], []];
        try {
            if (!isset($GLOBALS['ROC_GP_HIDDEN']))
                $GLOBALS['ROC_GP_HIDDEN'] = array_keys(array_filter((array)(json_decode($edits, true) ?: []), function ($e) { return !empty($e['hidden']); }));
            require_once $root . '/api/v1/game-pages-lib.php';
            $multi = []; $single = [];
            $editArr = (array)(json_decode($edits, true) ?: []);
            foreach (rocGpAll($root) as $g) {
                // Deploy 250: a post links only the game pages that may be in Google (a noindex page gets nothing from it).
                if (rocGpThin($g, (array)($editArr[(string)($g['slug'] ?? '')] ?? []))) continue;
                $n = trim((string)$g['name']);
                if (mb_strlen($n) < 4 || !preg_match('/[A-Za-z]/', $n)) continue;
                if (preg_match('/\s/', $n)) $multi[mb_strtolower($n)] = [$n, rocGpPath($g)];
                elseif (mb_strlen($n) >= 6 && !in_array(mb_strtolower($n), ROC_GAMELINK_SKIP, true)) $single[$n] = [$n, rocGpPath($g)];
            }
            // Longest first, so "Counter-Strike 2" wins over a shorter name inside it; in groups (regex size).
            foreach ([[$multi, 'iu'], [$single, 'u']] as $i => [$list, $flags]) {
                uksort($list, function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); });
                foreach (array_chunk($list, 250, true) as $chunk) {
                    $alt = implode('|', array_map(function ($x) { return preg_quote($x[0], '/'); }, $chunk));
                    $sets[$i][] = ['/(?<![\w\-])(' . $alt . ')(?![\w\-])/' . $flags, $chunk];
                }
            }
            // Deploy 250: a graphics card named in a post links its "games a <card> can run" page (one page per card
            // class, ROC_GP_CARD_PAGES), so each card name points at one page only. "RTX 3060" inside "RTX 3060 Ti" is
            // a different card and is left alone.
            $cards = [];
            foreach (ROC_GP_CARD_PAGES as $main => $same) {
                $path = '/can-i-run/' . rocGpCardSlug($main) . '/';
                $label = 'Games the ' . rocGpCardShort($main) . ' can run';
                foreach (array_merge([$main], $same) as $c) {
                    $cards[mb_strtolower($c)] = [$c, $path, $label];
                    $cards[mb_strtolower(rocGpCardShort($c))] = [rocGpCardShort($c), $path, $label];
                }
            }
            $cards['integrated graphics'] = ['integrated graphics', ROC_GP_NOGPU, 'Games that run without a graphics card'];
            uksort($cards, function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); });
            $alt = implode('|', array_map(function ($x) { return preg_quote($x, '/'); }, array_keys($cards)));
            $sets[2][] = ['/(?<![\w\-])(' . $alt . ')(?![\w\-])(?!\s*(?:ti|super|xt|xtx|gre|max-q|mobile|laptop)\b)/iu', $cards];
        } catch (\Throwable $e) { $sets = [[], [], []]; }
    }
    if (!$sets[0] && !$sets[1] && !$sets[2]) return $html;
    $parts = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    $skip = 0; $used = []; $usedPath = []; $count = 0; $links = [];
    foreach ($parts as $k => $part) {
        if ($part === '' ) continue;
        if ($part[0] === '<') {
            if (preg_match('#^<(/?)(a|h[1-6]|code|pre|figcaption|button|script|style)\b#i', $part, $m)) $skip += $m[1] === '/' ? -1 : 1;
            $skip = max(0, $skip);
            continue;
        }
        if ($skip > 0 || $count >= 6) continue;
        foreach ([[0, true], [1, false], [2, true]] as [$i, $ci]) foreach ($sets[$i] as [$re, $chunk]) {
            if ($count >= 6) break 2;
            $part = preg_replace_callback($re, function ($m) use ($chunk, $ci, &$used, &$usedPath, &$count, &$links) {
                $key = $ci ? mb_strtolower($m[1]) : $m[1];
                if ($count >= 6 || !isset($chunk[$key]) || isset($used[$key]) || isset($usedPath[$chunk[$key][1]])) return $m[0];
                $used[$key] = 1; $usedPath[$chunk[$key][1]] = 1; $count++;
                $tip = $chunk[$key][2] ?? ('Can I run ' . $chunk[$key][0] . '? System requirements');
                // A placeholder first: the next names must not match inside a link already made.
                $links[] = '<a href="' . rocH($chunk[$key][1]) . '" title="' . rocH($tip) . '">' . $m[1] . '</a>';
                return "" . (count($links) - 1) . "";
            }, $part);
        }
        $parts[$k] = $part;
    }
    $out = (string)preg_replace_callback('/(\d+)/', function ($m) use ($links) { return $links[(int)$m[1]]; }, implode('', $parts));
    if (!is_dir($cdir)) @mkdir($cdir, 0700, true);
    @file_put_contents($cfile, $out);
    return $out;
}

/** Body as safe HTML. CMS posts are HTML; older seeded posts are Markdown-style text. */
function rocBodyHtml(string $content): string {
    $content = trim($content);
    if ($content === '') return '';
    if (!preg_match('/<(p|h[1-6]|ul|ol|div|br|img|table|blockquote|figure|strong|em|a)\b/i', $content)) {
        $content = rocMarkdownLite($content);
    }
    return rocCmsSanitizeHtml($content);
}

function rocInline(string $text): string {
    $t = htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
        $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $safe = rocCmsSafeUrl($url);
        return $safe === null ? $m[1] : '<a href="' . rocH($safe) . '">' . $m[1] . '</a>';
    }, $t);
    $t = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $t);
    $t = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/s', '<em>$1</em>', $t);
    $t = preg_replace('/`([^`]+)`/', '<code>$1</code>', $t);
    return $t;
}

function rocMarkdownLite(string $text): string {
    $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
    $html = '';
    $para = [];
    $list = null;       // 'ul' | 'ol'
    $flushPara = function () use (&$para, &$html) {
        if ($para) { $html .= '<p>' . rocInline(implode(' ', $para)) . '</p>'; $para = []; }
    };
    $flushList = function () use (&$list, &$html) {
        if ($list) { $html .= '</' . $list . '>'; $list = null; }
    };
    foreach ($lines as $raw) {
        $line = trim($raw);
        if ($line === '') { $flushPara(); $flushList(); continue; }
        if (preg_match('/^(#{1,6})\s+(.*)$/', $line, $m)) {
            $flushPara(); $flushList();
            $lvl = strlen($m[1]);
            $tag = $lvl <= 2 ? 'h2' : ($lvl === 3 ? 'h3' : 'h4');
            $html .= "<{$tag}>" . rocInline($m[2]) . "</{$tag}>";
            continue;
        }
        if (preg_match('/^[-*•]\s+(.*)$/', $line, $m) || preg_match('/^\d+[.)]\s+(.*)$/', $line, $m2)) {
            $flushPara();
            $want = isset($m[1]) ? 'ul' : 'ol';
            $item = isset($m[1]) ? $m[1] : $m2[1];
            if ($list !== $want) { $flushList(); $html .= '<' . $want . '>'; $list = $want; }
            $html .= '<li>' . rocInline($item) . '</li>';
            unset($m, $m2);
            continue;
        }
        if (preg_match('/^>\s?(.*)$/', $line, $m)) {
            $flushPara(); $flushList();
            $html .= '<blockquote><p>' . rocInline($m[1]) . '</p></blockquote>';
            continue;
        }
        $flushList();
        $para[] = $line;
    }
    $flushPara(); $flushList();
    return $html;
}

function rocWordCount(string $html): int {
    $text = rocCmsTextFromHtml($html);
    return $text === '' ? 0 : count(preg_split('/\s+/u', $text) ?: []);
}

function rocReadTime(array $p, string $bodyHtml): string {
    $rt = trim((string)($p['read_time'] ?? ''));
    if ($rt !== '' && $rt !== '5 min read') return $rt;
    $words = rocWordCount($bodyHtml);
    return max(1, (int)ceil($words / 200)) . ' min read';
}

function rocJsonLd(array $node): string {
    $json = json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    // Never let content close the script element.
    $json = str_replace('</', '<\/', (string)$json);
    return '<script type="application/ld+json">' . "\n" . $json . "\n</script>\n";
}

/* ==================================================================== */
/*                             template                                 */
/* ==================================================================== */

/**
 * Split a prerendered page into the parts we keep.
 * Returns [headTop, bodyToMain, mainOpenTag, mainInner, afterMain]
 */
function rocTemplate(string $root, string $name): array {
    $candidates = [
        $root . '/cms-templates/' . $name,
        $name === 'blog-list.html' ? $root . '/blogs/index.html' : '',
    ];
    $html = '';
    foreach ($candidates as $c) {
        if ($c !== '' && is_file($c)) { $html = (string)file_get_contents($c); break; }
    }
    if ($html === '') {
        error_log("blog-render: template {$name} missing; run cli-blog-routing.php --apply");
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Blog template missing.';
        exit;
    }

    $titlePos = stripos($html, '<title');
    $headEnd  = stripos($html, '</head>');
    $mainPos  = stripos($html, '<main');
    $mainEnd  = strripos($html, '</main>');
    if ($titlePos === false || $headEnd === false || $mainPos === false || $mainEnd === false) {
        error_log("blog-render: template {$name} has an unexpected structure");
        http_response_code(503);
        exit('Blog template unreadable.');
    }

    $headTop = substr($html, 0, $titlePos);
    $headTop = preg_replace('#<link[^>]+rel="modulepreload"[^>]*>\s*#i', '', $headTop);
    // Every renderer adds its own roc-nav.js tag; newer builds put the template's copy before <title>.
    $headTop = preg_replace('#<script\b[^>]*\bsrc="/roc-nav\.js"[^>]*>\s*</script>\s*#i', '', $headTop);
    $headTop = preg_replace('#<html\b([^>]*)>#i', '<html$1 data-roc-static="1">', $headTop, 1);

    $bodyToMain = substr($html, $headEnd, $mainPos - $headEnd);  // starts with </head>
    $openEnd    = strpos($html, '>', $mainPos);
    $mainOpen   = substr($html, $mainPos, $openEnd - $mainPos + 1);
    $mainInner  = substr($html, $openEnd + 1, $mainEnd - $openEnd - 1);
    $afterMain  = substr($html, $mainEnd);

    // Remove the React bundle so it cannot replace this page with its own copy.
    $afterMain = preg_replace('#<script\b[^>]*\bsrc="/assets/[^"]+\.js"[^>]*>\s*</script>\s*#i', '', $afterMain);
    $bodyToMain = preg_replace('#<script\b[^>]*\bsrc="/assets/[^"]+\.js"[^>]*>\s*</script>\s*#i', '', $bodyToMain);

    return [$headTop, $bodyToMain, $mainOpen, $mainInner, $afterMain];
}

function rocArticleStyles(): string {
    return <<<CSS
<style>
.roc-article{color:#1e293b;font-size:1rem;line-height:1.8}
.roc-article>*+*{margin-top:1.1em}
.roc-article h2{font-family:Outfit,Inter,sans-serif;font-weight:800;font-size:1.6rem;line-height:1.3;color:#0f172a;margin-top:1.8em}
.roc-article h3{font-family:Outfit,Inter,sans-serif;font-weight:800;font-size:1.3rem;line-height:1.35;color:#0f172a;margin-top:1.6em}
.roc-article h4,.roc-article h5{font-family:Outfit,Inter,sans-serif;font-weight:700;font-size:1.1rem;color:#0f172a;margin-top:1.4em}
.roc-article a{color:#047857;font-weight:600;text-decoration:underline;text-underline-offset:2px}
.roc-article a:hover{color:#059669}
.roc-article ul{list-style:disc;padding-left:1.4em}
.roc-article ol{list-style:decimal;padding-left:1.4em}
.roc-article li+li{margin-top:.4em}
.roc-article strong{color:#0f172a;font-weight:700}
.roc-article blockquote{border-left:4px solid #10b981;background:#ecfdf5;padding:.8em 1.1em;border-radius:0 1rem 1rem 0;color:#064e3b}
.roc-article img{max-width:100%;height:auto;border-radius:1rem;margin-left:auto;margin-right:auto}
.roc-article figure figcaption{font-size:.85rem;color:#64748b;text-align:center;margin-top:.5em}
.roc-article table{width:100%;border-collapse:collapse;font-size:.92rem;display:block;overflow-x:auto}
.roc-article th,.roc-article td{border:1px solid #e2e8f0;padding:.55em .75em;text-align:left;vertical-align:top}
.roc-article th{background:#f1f5f9;font-weight:700}
.roc-article pre{background:#0f172a;color:#e2e8f0;padding:1em;border-radius:.75rem;overflow-x:auto;font-size:.85rem}
.roc-article code{font-family:'JetBrains Mono',monospace;font-size:.9em}
.roc-article hr{border:0;border-top:1px solid #e2e8f0}
@media (min-width:640px){.roc-article{font-size:1.05rem}}
</style>

CSS;
}

/* Deploy 149: the owner signs the posts (audit: "no named people"). */
/** The name a post is signed with: the owner, unless the CMS names someone else (a guest writer). */
function rocAuthorName(array $p): string {
    $a = trim((string)($p['author_name'] ?? ''));
    $own = ['', 'omar abobakar', 'omar', 'roc', 'roc team', 'run on console', 'run on console team', 'run on console editorial team', 'editorial team', 'admin'];
    return in_array(strtolower($a), $own, true) ? ROC_OWNER : $a;
}

/** A paid post: the tag "sponsored" in CMS > Blogs > Tags; it is labelled Sponsored on the page. */
function rocIsSponsored(array $p): bool {
    return (bool)preg_match('/(^|,)\s*#?sponsored\s*(,|$)/i', (string)($p['tags'] ?? ''));
}

/** Deploy 214: the share picture and X (Twitter) tags of the pages drawn by the small libraries. */
function rocShareTags(string $title, string $desc, string $img = ''): string {
    $i = rocH($img !== '' ? $img : ROC_PUBLIC_URL . '/images/battlestation_pc.jpg');
    return ($img === '' ? '    <meta property="og:image" content="' . $i . "\" />\n" : '')
        . "    <meta name=\"twitter:card\" content=\"summary_large_image\" />\n    <meta name=\"twitter:site\" content=\"@RunOnConsole\" />\n"
        . '    <meta name="twitter:title" content="' . rocH($title) . "\" />\n" . '    <meta name="twitter:description" content="' . rocH($desc) . "\" />\n"
        . '    <meta name="twitter:image" content="' . $i . "\" />\n";
}

function rocSendHtml(string $html, ?int $modified = null): void {
    // Announcement bar, site code and meta overrides from the CMS (api/v1/cms/site-layer-lib.php).
    $lib = __DIR__ . '/api/v1/cms/site-layer-lib.php';
    if (is_file($lib)) {
        require_once $lib;
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string)(parse_url($uri, PHP_URL_PATH) ?: '/');
        // Page 2, searches etc. keep their own titles.
        $L = rocLayerLoad(__DIR__);
        $html = rocLayerApply($html, $path, $L, (string)parse_url($uri, PHP_URL_QUERY) === '');
        // A new announcement, code or meta counts as a change of the page (browsers then fetch it again).
        $lu = $L['updated'] !== '' ? strtotime($L['updated']) : false;
        if ($modified && $lu && $lu > $modified) $modified = $lu;
    }
    header('Content-Type: text/html; charset=utf-8');
    // Deploy 190: game pages (page cache on) may stay 3 days at Cloudflare.
    // Deploy 211: every other page 10 minutes; after that the visitor still gets the kept copy at once while
    // Cloudflare fetches the new one. Saving in the CMS empties these pages (cache-clear.php, action "pages").
    $isGame = !empty($GLOBALS['ROC_PAGE_CACHE']);
    // Deploy 251 (audit: 112 sitemap pages took more than 1 s, all Cloudflare misses): one post, news story or guide
    // stays 6 hours at Cloudflare (was 10 minutes). Saving in the CMS still empties it at once (Cache-Tag roc-page).
    // List pages keep 10 minutes, so a new news story shows on /news/ as fast as before (the news writer does not purge).
    $segs = array_values(array_filter(explode('/', (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/')), 'strlen'));
    $edge = $isGame ? 259200 : ((count($segs) >= 2 && $segs[1] !== 'page' && !isset($_GET['q'])) ? 21600 : 600);
    header('Cache-Control: public, max-age=0, s-maxage=' . $edge . ', stale-while-revalidate=86400');
    if (!$isGame) header('Cache-Tag: roc-page');
    header('X-Content-Type-Options: nosniff');
    // Same rule as the page's robots meta tag, also as an HTTP header (some SEO tools look for it).
    if (preg_match('#<meta\s+name="robots"\s+content="([^"]+)"#i', $html, $rm)) header('X-Robots-Tag: ' . $rm[1]);
    if ($modified) header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $modified) . ' GMT');
    // Deploy 178: the game pages keep a copy (api/v1/page-cache-lib.php).
    if (!empty($GLOBALS['ROC_PAGE_CACHE']) && function_exists('rocPageCacheSave')) rocPageCacheSave($html, $modified, (string)($rm[1] ?? ''));
    echo $html;
    exit;
}

function rocNotFound(string $root): void {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    if (is_file($root . '/404.html')) { readfile($root . '/404.html'); }
    else { echo '<!doctype html><title>Page not found</title><h1>Page not found</h1><p><a href="/blogs/">All blogs</a></p>'; }
    exit;
}

/* ==================================================================== */
/*                             single post                              */
/* ==================================================================== */

function rocRenderPost(string $root, array $p, ?PDO $pdo = null): void {
    [$headTop, $bodyToMain, $mainOpen, , $afterMain] = rocTemplate($root, 'blog-post.html');

    $slug     = (string)$p['slug'];
    $news     = rocIsNews($p);
    $guide    = rocIsGuide($p);
    $url      = rocPostUrlOf($p);
    $secBase  = $news ? '/news/' : ($guide ? '/guides/' : '/blogs/');
    $secName  = $news ? 'News' : ($guide ? 'Guides' : 'Blogs');
    $title    = trim((string)$p['title']);
    $metaT    = trim((string)($p['meta_title'] ?? '')) ?: ($title . ' | Run On Console');
    $excerpt  = trim((string)($p['excerpt'] ?? ''));
    $body     = rocGameLinks($root, rocBodyHtml((string)($p['content'] ?? '')), $pdo);
    // Deploy 240: the old "Want to buy? ... use the Amazon button there" boxes point at product pages removed in Deploy 220.
    $body     = (string)preg_replace('~(?:<blockquote>\s*)?<p><strong>Want to buy an? [^<]{1,80}\? Here are \d+ similar picks:</strong></p>\s*<ul>(?:(?!</ul>).)*</ul>\s*<p>Open a product to see its full details, then use the Amazon button there\.</p>(?:\s*</blockquote>)?\s*~s', '', $body);
    // Links to our other pages where the post names them, with the searched words as anchors (link-boost-lib.php).
    if ($pdo) { require_once __DIR__ . '/api/v1/link-boost-lib.php'; $body = rocTopicLinks($pdo, $body, (string)parse_url($url, PHP_URL_PATH)); }
    // Deploy 188: every GTA 6 blog post, news story and guide links the hub and the latest GTA 6 posts of all kinds.
    if ($pdo && is_file(__DIR__ . '/api/v1/gta6-lib.php')) {
        require_once __DIR__ . '/api/v1/gta6-lib.php';
        if (rocGta6Is($title . ' ' . (string)($p['focus_keyword'] ?? ''))) $body .= rocGta6Box($pdo, (string)parse_url($url, PHP_URL_PATH));
    }
    // Affiliate links written into a post (Amazon, or any link with tag=): rel="sponsored nofollow", as Google asks.
    $body = (string)preg_replace_callback('~<a\b([^>]*\bhref="[^"]*(?:amazon\.|amzn\.|[?&]tag=)[^"]*"[^>]*)>~i', function ($m) {
        $a = (string)preg_replace('~\srel="[^"]*"~i', '', $m[1]);
        return '<a' . $a . ' rel="sponsored nofollow noopener">';
    }, $body);
    $metaD    = rocDescFit(trim((string)($p['meta_description'] ?? ''))
                ?: rocCmsTruncate($excerpt !== '' ? $excerpt : rocCmsTextFromHtml($body), 155));
    $image    = trim((string)($p['image'] ?? ''));
    $imageAbs = rocAbs($image);
    $alt      = trim((string)($p['image_alt'] ?? '')) ?: $title;
    // Deploy 149 (owner): posts are signed by the founder, Omar Abobakar, who approves them, with his author page; a name typed
    // in the CMS is shown only when it is someone else (a guest writer).
    $author   = rocAuthorName($p);
    $authorUrl = $author === ROC_OWNER ? ROC_OWNER_URL : '';
    $sponsored = rocIsSponsored($p);
    $category = rocCategoryLabel($p['category'] ?? '');
    $pub      = rocPublished($p);
    $mod      = rocModified($p) ?? $pub;
    $readTime = rocReadTime($p, $body);

    /* ---------------- head */
    $h  = '<title>' . rocH($metaT) . "</title>\n";
    $h .= '    <meta name="title" content="' . rocH($metaT) . "\" />\n";
    $h .= '    <meta name="description" content="' . rocH($metaD) . "\" />\n";
    $h .= "    <meta name=\"robots\" content=\"index, follow, max-image-preview:large\" />\n";
    $h .= '    <link rel="canonical" href="' . rocH($url) . "\" />\n";
    $h .= "    <meta property=\"og:type\" content=\"article\" />\n";
    $h .= '    <meta property="og:url" content="' . rocH($url) . "\" />\n";
    $h .= '    <meta property="og:title" content="' . rocH($metaT) . "\" />\n";
    $h .= '    <meta property="og:description" content="' . rocH($metaD) . "\" />\n";
    if ($imageAbs) {
        $h .= '    <meta property="og:image" content="' . rocH($imageAbs) . "\" />\n";
        $h .= '    <meta property="og:image:alt" content="' . rocH($alt) . "\" />\n";
    }
    $h .= "    <meta property=\"og:site_name\" content=\"Run On Console\" />\n";
    if ($pub) $h .= '    <meta property="article:published_time" content="' . gmdate('c', $pub) . "\" />\n";
    if ($mod) $h .= '    <meta property="article:modified_time" content="' . gmdate('c', $mod) . "\" />\n";
    $h .= "    <meta name=\"twitter:card\" content=\"summary_large_image\" />\n";
    $h .= "    <meta name=\"twitter:site\" content=\"@RunOnConsole\" />\n";
    $h .= '    <meta name="twitter:title" content="' . rocH($metaT) . "\" />\n";
    $h .= '    <meta name="twitter:description" content="' . rocH($metaD) . "\" />\n";
    if ($imageAbs) $h .= '    <meta name="twitter:image" content="' . rocH($imageAbs) . "\" />\n";

    $h .= rocJsonLd([
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home',  'item' => ROC_PUBLIC_URL . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $secName, 'item' => ROC_PUBLIC_URL . $secBase],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $title, 'item' => $url],
        ],
    ]);
    $article = [
        '@context' => 'https://schema.org',
        '@type' => $news ? 'NewsArticle' : 'BlogPosting',
        'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url, 'name' => $title],   // Deploy 195: name (schema audit)
        'url' => $url,
        'headline' => mb_substr($title, 0, 110),
        'description' => $metaD,
    ];
    if ($imageAbs) $article['image'] = [$imageAbs];
    if ($pub) $article['datePublished'] = gmdate('c', $pub);
    if ($mod) $article['dateModified'] = gmdate('c', $mod);
    $article['author'] = ['@type' => 'Person', 'name' => $author];
    if ($authorUrl !== '') $article['author'] += ['@id' => ROC_PUBLIC_URL . ROC_OWNER_URL . '#person', 'url' => ROC_PUBLIC_URL . $authorUrl,
        'jobTitle' => 'Founder of Run On Console', 'sameAs' => [ROC_OWNER_LINKEDIN]];
    $article['publisher'] = [
        '@type' => 'Organization',
        'name' => 'Run On Console',
        'url' => ROC_PUBLIC_URL . '/',
        'logo' => ['@type' => 'ImageObject', 'url' => ROC_PUBLIC_URL . '/images/logo-512.png', 'width' => 512, 'height' => 512],
    ];
    // Deploy 195: the same Organization as the home page (@id) with its profiles (CMS > Website info, roc-site.json),
    // so the publisher is not a second Organization without sameAs.
    $article['publisher'] = ['@id' => ROC_PUBLIC_URL . '/#organization'] + $article['publisher'];
    $rocSite = is_file(__DIR__ . '/roc-site.json') ? json_decode((string)file_get_contents(__DIR__ . '/roc-site.json'), true) : null;
    $rocSame = [];
    foreach ((array)($rocSite['social'] ?? []) as $rocS) {
        $rocU = trim((string)($rocS['url'] ?? ''));
        if (preg_match('#^https://[^\s"<>]+$#', $rocU)) $rocSame[] = $rocU;
    }
    if ($rocSame) $article['publisher']['sameAs'] = array_values(array_unique($rocSame));
    $words = rocWordCount($body);
    if ($words) $article['wordCount'] = $words;
    $h .= rocJsonLd($article);
    // A "FAQ" section in the text (an H2, then H3 questions with their answers): FAQPage markup too.
    if (preg_match('~<h2[^>]*>\s*(?:FAQs?|Frequently asked questions|Common questions)[^<]{0,40}</h2>(.*?)(?=<h2|$)~is', $body, $fm)
        && preg_match_all('~<h3[^>]*>(.*?)</h3>(.*?)(?=<h3|$)~is', $fm[1], $qs, PREG_SET_ORDER) && count($qs) >= 2) {
        $faq = [];
        foreach ($qs as $q) {
            $qq = trim(html_entity_decode(strip_tags($q[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $aa = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($q[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if ($qq !== '' && mb_strlen($aa) >= 20) $faq[] = ['@type' => 'Question', 'name' => $qq, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $aa]];
        }
        if (count($faq) >= 2) $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_slice($faq, 0, 10)]);
    }
    // Deploy 236: a ranked list in the text (headings "1. Name: why", "2. Name: why", ...): ItemList markup, so search
    // engines and AI tools read the picks in order. At least 3 headings numbered 1, 2, 3 in a row.
    if (preg_match_all('~<h[23][^>]*>\s*(\d{1,2})\.\s+(.+?)</h[23]>~is', $body, $lm, PREG_SET_ORDER) && count($lm) >= 3) {
        $li = []; $n = 0;
        foreach ($lm as $x) {
            if ((int)$x[1] !== $n + 1) break;
            $name = trim(html_entity_decode(strip_tags($x[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $name = trim((string)preg_replace('/\s*:.*$/u', '', $name));
            if ($name === '') break;
            $n++;
            $li[] = ['@type' => 'ListItem', 'position' => $n, 'name' => mb_substr($name, 0, 120)];
        }
        if ($n >= 3) $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => mb_substr($title, 0, 110), 'numberOfItems' => $n, 'itemListElement' => $li]);
    }
    $h .= rocArticleStyles();
    if ($news) $h .= rocNewsStyles();
    $h .= "    <script src=\"/roc-nav.js\" defer></script>\n  ";

    /* ---------------- body (news: the story with the latest news and the ad on the right, Geo style) */
    $m  = $mainOpen;
    $m .= $news ? '<div class="rn-post"><article class="py-6 space-y-8 min-w-0">' : '<article class="max-w-4xl mx-auto py-6 space-y-8">';
    $m .= '<div class="flex items-center justify-between">'
        . '<a href="' . $secBase . '" class="bg-white border border-slate-300 hover:border-emerald-600 text-slate-700 font-bold text-xs px-4 py-2 rounded-xl flex items-center gap-2 transition-colors shadow-sm no-underline">'
        . '<span aria-hidden="true">&larr;</span><span>Back to All ' . $secName . '</span></a>'
        . '<button type="button" data-roc-share class="p-2 bg-white border border-slate-300 rounded-xl text-slate-600 hover:text-emerald-600 text-xs font-semibold flex items-center gap-1.5 shadow-sm transition-colors">'
        . '<span>Share Article</span></button></div>';

    $m .= '<header class="space-y-4">'
        . '<span class="bg-emerald-600 text-white text-xs font-extrabold uppercase px-3 py-1 rounded-md tracking-wider shadow-sm badge-glow">' . rocH($category) . '</span>'
        . ($sponsored ? ' <span class="bg-amber-400 text-slate-950 text-xs font-extrabold uppercase px-3 py-1 rounded-md tracking-wider">Sponsored</span>' : '')
        . '<h1 class="font-display font-extrabold text-3xl sm:text-5xl text-slate-900 leading-tight">' . rocH($title) . '</h1>'
        . '<div class="flex flex-wrap items-center justify-between gap-4 py-3 border-y border-slate-200 text-xs text-slate-500 font-medium">'
        .   '<div class="flex items-center gap-3">'
        .     ($authorUrl !== '' ? '<img src="' . ROC_OWNER_PHOTO . '" alt="' . rocH($author) . '" width="36" height="36" class="w-9 h-9 rounded-full object-cover shadow-md" loading="lazy"/>'
                : '<div class="w-9 h-9 rounded-full bg-gradient-to-tr from-emerald-600 to-teal-500 text-white font-bold flex items-center justify-center shadow-md">' . rocH(rocInitials($author)) . '</div>')
        .     '<div>' . ($authorUrl !== '' ? '<a href="' . $authorUrl . '" rel="author" class="font-bold text-slate-900 block no-underline hover:text-emerald-700">' . rocH($author) . '</a><span class="block text-[11px] text-slate-500">Founder of Run On Console</span>' : '<span class="font-bold text-slate-900 block">' . rocH($author) . '</span>') . '</div>'
        .   '</div>'
        .   '<div class="flex items-center gap-3">'
        .     ($pub ? '<time datetime="' . gmdate('c', $pub) . '">' . rocH($news ? rocPkt($pub, 'M j, Y, H:i') : date('M j, Y', $pub)) . '</time><span>•</span>' : '')
        .     '<span class="text-emerald-600 font-bold">' . rocH($readTime) . '</span>'
        .   '</div>'
        . '</div></header>';
    if ($sponsored) $m .= '<p class="bg-amber-50 border border-amber-300 text-amber-900 text-sm rounded-2xl p-4">Sponsored: a brand paid for this article. '
        . 'Its links are marked sponsored, and payment never buys a place in our product picks or rankings.</p>';

    if ($image !== '') {
        $m .= '<div class="relative rounded-3xl overflow-hidden shadow-2xl max-h-[480px] bg-slate-900">'
            . '<a href="' . rocH($image) . '" target="_blank" rel="noopener" title="Open the full picture"><img width="1200" height="675" src="' . rocH($image) . '" alt="' . rocH($alt) . '" class="w-full h-full object-cover max-h-[480px]" fetchpriority="high"/></a></div>';
    }
    if ($excerpt !== '') {
        $m .= '<div class="bg-emerald-50/80 border-l-4 border-emerald-600 p-5 rounded-r-2xl shadow-sm">'
            . '<h2 class="font-display font-extrabold text-base text-emerald-950 mb-1">' . ($news ? 'The story in short' : 'Article Overview &amp; Key Takeaways') . '</h2>'
            . '<p class="text-xs sm:text-sm text-emerald-900 leading-relaxed">' . rocH($excerpt) . '</p></div>';
    }
    // Products Google has not found yet, near the top of the post (Deploy 126, link-boost-lib.php).
    if ($pdo) { require_once __DIR__ . '/api/v1/link-boost-lib.php'; $m .= rocLinkBoostTop($pdo, (string)parse_url($url, PHP_URL_PATH), $p, $body); }
    if ($news) $m .= rocAdUnit('article');
    $m .= '<div class="roc-article">' . $body . '</div>';
    if ($pdo) $m .= rocRelatedPosts($pdo, $p);
    $m .= rocRocSeoBox();
    if ($pdo) $m .= rocTopicChips($pdo, $p);
    // Links to the pages Google has not indexed yet (Deploy 116): news, blogs and guides are indexed quickly.
    if ($pdo) { require_once __DIR__ . '/api/v1/link-boost-lib.php'; $m .= rocLinkBoostBox($pdo, (string)parse_url(rocPostUrlOf($p), PHP_URL_PATH)); }
    // Deploy 192: readers' questions the owner published from CMS > Messages, with the replies.
    if (is_file(__DIR__ . '/api/v1/reader-questions-lib.php')) { require_once __DIR__ . '/api/v1/reader-questions-lib.php'; $m .= rocRqSection($pdo ?? null, (string)parse_url(rocPostUrlOf($p), PHP_URL_PATH)); }
    $m .= rocCommentForm((string)($p['title'] ?? ''), rocPostUrlOf($p));
    $m .= '</article>';
    if ($news) {
        $m .= '<aside class="rn-aside"><div class="rn-sticky">' . rocAdSide()
            . ($pdo ? rocNewsSideList($pdo, true, 'Latest News', $slug, 6) : '') . '</div></aside></div>';
    }

    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $mod);
}

/* ==================================================================== */
/*                               listing                                */
/* ==================================================================== */

function rocRenderList(string $root, PDO $pdo, string $query, int $page, bool $news = false): void {
    [$headTop, $bodyToMain, $mainOpen, $mainInner, $afterMain] = rocTemplate($root, 'blog-list.html');
    $base = $news ? '/news/' : '/blogs/';

    $where = "status = 'published' AND " . ($news ? "category = 'News'" : "(category IS NULL OR (category <> 'News' AND " . rocNotGuideSql() . "))");
    $args = [];
    if ($query !== '') {
        $where .= ' AND (title LIKE ? OR excerpt LIKE ? OR category LIKE ?)';
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $query) . '%';
        $args = [$like, $like, $like];
    }
    $count = $pdo->prepare("SELECT COUNT(*) FROM blogs WHERE {$where}");
    $count->execute($args);
    $total = (int)$count->fetchColumn();
    $pages = max(1, (int)ceil($total / ROC_PER_PAGE));
    if ($page > $pages && $total > 0) rocNotFound($root);

    $offset = ($page - 1) * ROC_PER_PAGE;
    $stmt = $pdo->prepare(
        "SELECT id, title, slug, category, read_time, author_name, image, image_alt, excerpt, content,
                published_at, created_at, updated_at, content_modified_at
           FROM blogs WHERE {$where} " . rocOrderSql() . ' LIMIT ' . ROC_PER_PAGE . ' OFFSET ' . $offset
    );
    $stmt->execute($args);
    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $allPublished = (int)$pdo->query("SELECT COUNT(*) FROM blogs WHERE status = 'published' AND " . ($news ? "category = 'News'" : "(category IS NULL OR (category <> 'News' AND " . rocNotGuideSql() . "))"))->fetchColumn();

    /* ---------------- head: keep the template's title/description */
    $tpl = (string)file_get_contents(is_file($root . '/cms-templates/blog-list.html')
        ? $root . '/cms-templates/blog-list.html' : $root . '/blogs/index.html');
    $title = 'Hardware Reviews & PC Build Guides | Run On Console';
    $desc  = 'Gaming hardware guides, PC build advice, game requirements and buying tips from Run On Console.';
    if (preg_match('#<title>(.*?)</title>#is', $tpl, $m1)) $title = html_entity_decode(trim($m1[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (preg_match('#<meta\s+name="description"\s+content="([^"]*)"#i', $tpl, $m2)) $desc = html_entity_decode($m2[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($news) {
        $title = 'Gaming & PC Hardware News Today | Run On Console';
        $desc  = 'The latest gaming and PC hardware news: new GPUs, CPUs, handhelds, consoles and games, each story checked against trusted sources, with links to the products.';
    }

    $canonical = ROC_PUBLIC_URL . rocPageUrl($base, $page);
    if ($page > 1) { $title = 'Page ' . $page . ' – ' . $title; $desc = 'Page ' . $page . ': ' . $desc; }   // no two pages share a description
    if (mb_strlen($desc) > 155) $desc = rtrim(mb_substr($desc, 0, (int)mb_strrpos(mb_substr($desc, 0, 153), ' ')), ' ,:;') . '…';   // Deploy 125 audit: news page 2+ was 166
    $robots = $query !== '' ? 'noindex, follow' : 'index, follow, max-image-preview:large';

    $ogImage = ROC_PUBLIC_URL . '/images/trending_elden.jpg';
    if (!empty($posts[0]['image'])) $ogImage = rocAbs((string)$posts[0]['image']);

    $h  = '<title>' . rocH($title) . "</title>\n";
    $h .= '    <meta name="title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta name="description" content="' . rocH($desc) . "\" />\n";
    $h .= '    <meta name="robots" content="' . $robots . "\" />\n";
    $h .= '    <link rel="canonical" href="' . rocH($canonical) . "\" />\n";
    $h .= "    <meta property=\"og:type\" content=\"website\" />\n";
    $h .= '    <meta property="og:url" content="' . rocH($canonical) . "\" />\n";
    $h .= '    <meta property="og:title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta property="og:description" content="' . rocH($desc) . "\" />\n";
    $h .= '    <meta property="og:image" content="' . rocH($ogImage) . "\" />\n";
    $h .= "    <meta property=\"og:site_name\" content=\"Run On Console\" />\n";
    $h .= "    <meta name=\"twitter:card\" content=\"summary_large_image\" />\n";
    $h .= "    <meta name=\"twitter:site\" content=\"@RunOnConsole\" />\n";
    $h .= '    <meta name="twitter:title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta name="twitter:description" content="' . rocH($desc) . "\" />\n";
    $h .= '    <meta name="twitter:image" content="' . rocH($ogImage) . "\" />\n";
    $h .= rocJsonLd([
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home',  'item' => ROC_PUBLIC_URL . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $news ? 'News' : 'Blogs', 'item' => ROC_PUBLIC_URL . $base],
        ],
    ]);
    if ($posts && $query === '') {
        $items = [];
        foreach ($posts as $i => $p) {
            $items[] = ['@type' => 'ListItem', 'position' => $offset + $i + 1, 'url' => rocPostUrl((string)$p['slug'], $news)];
        }
        $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'ItemList', 'itemListElement' => $items]);
    }
    $h .= rocNewsStyles();
    $h .= "    <script src=\"/roc-nav.js\" defer></script>\n  ";

    /* ---------------- body: hero from the template, cards from the database */
    $gridMarker = '<div class="grid grid-cols-1 md:grid-cols-2 gap-6">';
    $g = strpos($mainInner, $gridMarker);
    $hero = $g !== false ? substr($mainInner, 0, $g) : '<div class="space-y-12 py-6">';
    // Deploy 207 (owner): the button goes to the guides, so it names the guides and counts them (it said "141 Hardware Reviews & Guides", the blog count).
    $hero = preg_replace('/\d+(<!-- -->)?\s*Hardware Reviews &amp; Guides/', number_format(rocGdCount($pdo, true)) . ' step-by-step guides', $hero, 1);
    $hero = preg_replace('#<canvas\b[^>]*></canvas>#i', '', $hero);
    $hero = str_replace(['font-bold text-white">Buying guides</div>', 'alt="Gaming headset, mouse and keyboard: buying guides"'], ['font-bold text-white">Buying advice</div>', 'alt="Gaming headset, mouse and keyboard: buying advice"'], $hero);   // Deploy 207: the card goes to the blog
    if ($news) {
        // News: Geo style list (lead story, two beside it, the list; ad and blogs on the right).
        $latest = null;
        foreach ($posts as $p) { $t = rocModified($p); if ($t && (!$latest || $t > $latest)) $latest = $t; }
        rocSendHtml($headTop . $h . $bodyToMain . $mainOpen . rocNewsListMain($pdo, $posts, $page, $pages, $query, $total, $allPublished) . $afterMain, $latest);
    }
    $cards = '';
    if ($query !== '') {
        $cards .= '<div class="flex flex-wrap items-center justify-between gap-3 text-sm text-slate-600">'
            . '<span>' . $total . ' result' . ($total === 1 ? '' : 's') . ' for <strong class="text-slate-900">&ldquo;' . rocH($query) . '&rdquo;</strong></span>'
            . '<a href="' . $base . '" class="text-emerald-600 font-bold">Clear search</a></div>';
    }
    $cards .= $gridMarker;
    foreach ($posts as $p) {
        $slug = (string)$p['slug'];
        $img  = trim((string)($p['image'] ?? ''));
        $alt  = trim((string)($p['image_alt'] ?? '')) ?: (string)$p['title'];
        $rt   = rocReadTime($p, rocBodyHtml((string)($p['content'] ?? '')));
        $by   = rocAuthorName($p);
        $cards .= '<a href="' . $base . rocH($slug) . '/" class="block no-underline">'
            . '<div class="game-card flex flex-col justify-between group cursor-pointer h-full">'
            . '<div class="relative bg-slate-900 overflow-hidden" style="aspect-ratio:1200 / 630">'
            . ($img !== '' ? '<img width="1200" height="675" src="' . rocH($img) . '" alt="' . rocH($alt) . '" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"/>' : '')
            // Our own covers already show the category; only other pictures get the label.
            . (strpos($img, '/uploads/blog-covers/') === 0 ? '' : '<span class="absolute top-3 left-3 bg-emerald-600 text-white text-[10px] font-extrabold px-2.5 py-1 rounded-md shadow-sm uppercase badge-glow">' . rocH(rocCategoryLabel($p['category'] ?? '')) . '</span>')
            . '<span class="absolute bottom-3 right-3 bg-slate-900/90 text-white text-[10px] font-bold px-2.5 py-1 rounded-lg flex items-center gap-1 backdrop-blur-sm">' . rocH($rt) . '</span>'
            . '</div>'
            . '<div class="p-6 flex-1 flex flex-col justify-between space-y-4"><div>'
            . '<h2 class="font-display font-extrabold text-lg sm:text-xl text-slate-900 group-hover:text-emerald-600 transition-colors leading-snug line-clamp-2 mb-2">' . rocH($p['title']) . '</h2>'
            . '<p class="text-xs text-slate-500 line-clamp-3 leading-relaxed">' . rocH($p['excerpt'] ?? '') . '</p></div>'
            . '<div class="pt-4 border-t border-slate-100 flex items-center justify-between text-xs">'
            // The date the post was first published (never the date of a later edit).
            . '<div class="flex items-center gap-2 text-slate-600 font-medium"><span>By ' . rocH($by) . '</span>'
            . (!$news && ($pd0 = rocPublished($p)) ? '<span aria-hidden="true">&middot;</span><time datetime="' . gmdate('c', $pd0) . '">' . date('M j, Y', $pd0) . '</time>' : '') . '</div>'
            . '<span class="text-emerald-600 font-bold flex items-center gap-1 group-hover:translate-x-1 transition-transform">' . ($news ? rocH(($pd = rocPublished($p)) ? rocPkt($pd) : 'Read') . ' &rarr;' : 'Read Article &rarr;') . '</span>'
            . '</div></div></div></a>';
    }
    $cards .= '</div>';
    if (!$posts) {
        $cards .= '<p class="text-center text-slate-500 text-sm py-10">'
            . ($query !== '' ? 'No articles match that search.' : ($news ? 'No news yet. New stories appear here as soon as they are checked.' : 'No articles published yet.')) . '</p>';
    }

    $cards .= rocPager($base, $page, $pages, $query);

    $main = $mainOpen . $hero . $cards . '</div>';

    $latest = null;
    foreach ($posts as $p) { $t = rocModified($p); if ($t && (!$latest || $t > $latest)) $latest = $t; }
    rocSendHtml($headTop . $h . $bodyToMain . $main . $afterMain, $latest);
}

/* ==================================================================== */
/*                 updates (/updates/, topics and tags, Deploy 71)      */
/* ==================================================================== */

/** Topic and tag chips under a post: the topic links to its product category page, tags are plain words. */
/**
 * "Keep reading" under every post (Deploy 140). Search Console: 74% of Googlebot's visits refresh known pages and 26%
 * discover new ones; 32 news stories had no link from any other post. Each post links to 4 posts on the same
 * topic (shared title words, the same topic category; ties go to the older story, so old posts get links too) and
 * to the previous and next story of its section by date, so every post has at least two links from other posts.
 */
/**
 * Owner, 2026-11-03 (Deploy 158): ROC SEO (getrocseo.com, a Chrome extension) is Run On Console's own product; a short
 * box after every post introduces it to readers who run a site or a channel. Our own product, so a plain link, said so.
 */
function rocRocSeoBox(): string {
    // Inside the function, not top-level consts: the routing at the top of this file renders posts before a const
    // further down exists (Deploy 158c, the same 500 as Deploy 150).
    $site = 'https://getrocseo.com/';
    $chrome = 'https://chromewebstore.google.com/detail/roc-seo-seo-audit-site-cr/mppegackhdlnoifemlpldcmiaabadajm';
    $utm = '?utm_source=runonconsole&utm_medium=referral&utm_campaign=post_box';
    return '<aside class="rs-box" aria-label="ROC SEO, from Run On Console"><span class="rs-k">From Run On Console</span>'
        . '<strong>Run a gaming blog, a channel site or a store? Try ROC SEO</strong>'
        . '<p>ROC SEO is our free Chrome extension: it audits any page in seconds (titles, schema, Core Web Vitals, AI readiness), crawls up to 1,000 pages of your site for free '
        . 'and checks whether ChatGPT, Perplexity and Google AI cite your website.</p>'
        . '<div class="rs-b"><a class="y" href="' . $chrome . '" target="_blank" rel="noopener" onclick="window.rocTrack&&rocTrack(\'roc_rocseo_click\',\'chrome\',location.pathname)">Add to Chrome, free</a>'
        . '<a class="r" href="' . $site . $utm . '" target="_blank" rel="noopener" onclick="window.rocTrack&&rocTrack(\'roc_rocseo_click\',\'site\',location.pathname)">getrocseo.com</a></div></aside>'
        . '<style>.rs-box{margin-top:2rem;border:1px solid #c7d2fe;background:linear-gradient(135deg,#eef2ff,#ecfeff);border-radius:1.25rem;padding:1.1rem 1.25rem}'
        . '.rs-k{display:block;font:800 .7rem Inter,sans-serif;letter-spacing:.06em;text-transform:uppercase;color:#4338ca}.rs-box strong{display:block;font:800 1.05rem Outfit,Inter,sans-serif;color:#0f172a;margin:.25rem 0 .35rem}'
        . '.rs-box p{font-size:.88rem;color:#334155;line-height:1.6;margin:0}.rs-b{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.75rem}.rs-b a{font:800 .82rem Inter,sans-serif;padding:.55rem .9rem;border-radius:.75rem;text-decoration:none}'
        . '.rs-b a.y{background:#4338ca;color:#fff}.rs-b a.r{border:1px solid #a5b4fc;color:#3730a3;background:#fff}'
        . 'html.roc-dark .rs-box{background:linear-gradient(135deg,#1e1b4b,#083344);border-color:#3730a3}html.roc-dark .rs-box strong{color:#e2e8f0}html.roc-dark .rs-box p{color:#cbd5e1}html.roc-dark .rs-b a.r{background:#0b1220;color:#c7d2fe}</style>';
}

function rocRelatedPosts(PDO $pdo, array $p): string {
    static $all = null;
    if ($all === null) {
        try {
            $all = $pdo->query("SELECT id, title, slug, category, topic_cat, published_at, created_at FROM blogs WHERE status = 'published' " . rocOrderSql())->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            try { $all = $pdo->query("SELECT id, title, slug, category, published_at, created_at FROM blogs WHERE status = 'published' " . rocOrderSql())->fetchAll(PDO::FETCH_ASSOC); }
            catch (\Throwable $e2) { $all = []; }
        }
    }
    $sec = rocSectionOf($p);
    $words = function (string $t) {
        $stop = ['the', 'and', 'for', 'with', 'from', 'your', 'you', 'how', 'what', 'best', 'new', 'its', 'are', 'can', 'all', 'this', 'that', 'into', 'after', 'more', 'than', 'over', 'out', 'gets', 'now', 'set', 'guide', 'review', 'worth', 'buying', 'top', 'picks', '2026', '2027'];
        $w = preg_split('/[^a-z0-9]+/', strtolower($t), -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_unique(array_filter($w, function ($x) use ($stop) { return strlen($x) > 2 && !in_array($x, $stop, true); })));
    };
    $mine = $words((string)$p['title']);
    $same = []; $other = []; $idx = -1;
    foreach ($all as $q) {
        if ((string)$q['slug'] === (string)$p['slug']) { if (rocSectionOf($q) === $sec) $idx = count($same); continue; }
        $score = count(array_intersect($mine, $words((string)$q['title']))) * 2
            + ((string)($q['topic_cat'] ?? '') !== '' && (string)($q['topic_cat'] ?? '') === (string)($p['topic_cat'] ?? '') ? 1 : 0);
        $q['_s'] = $score; $q['_t'] = (int)strtotime((string)($q['published_at'] ?: $q['created_at']));
        if (rocSectionOf($q) === $sec) $same[] = $q; else $other[] = $q;
    }
    // Previous (older) and next (newer) story of the same section; $same is newest first.
    $prev = $idx >= 0 ? ($same[$idx] ?? null) : null;
    $next = $idx > 0 ? ($same[$idx - 1] ?? null) : null;
    $taken = array_filter([(string)($prev['slug'] ?? ''), (string)($next['slug'] ?? '')]);
    $pool = array_merge($same, $sec === 'news' ? [] : $other);
    usort($pool, function ($a, $b) { return [$b['_s'], $a['_t']] <=> [$a['_s'], $b['_t']]; });
    $rel = [];
    foreach ($pool as $q) {
        if (count($rel) >= 4) break;
        if ($q['_s'] <= 0 || in_array((string)$q['slug'], $taken, true)) continue;
        $rel[] = $q; $taken[] = (string)$q['slug'];
    }
    // Too few on the same topic: other stories of the section, older first, so they get links too.
    if (count($rel) < 4) {
        $fill = $sec === 'news' ? $same : array_merge($same, array_filter($other, function ($q) { return rocSectionOf($q) !== 'news'; }));   // blogs and guides mix
        $rest = array_values(array_filter($fill, function ($q) use ($taken) { return !in_array((string)$q['slug'], $taken, true); }));
        usort($rest, function ($a, $b) { return $a['_t'] <=> $b['_t']; });
        $seed = (int)sprintf('%u', crc32((string)$p['slug']));
        $n = count($rest);
        for ($i = 0; $i < $n && count($rel) < 4; $i++) $rel[] = $rest[($seed + $i * 7) % $n];
    }
    if (!$rel && !$prev && !$next) return '';
    $link = function (array $q) { return '<a href="/' . rocSectionOf($q) . '/' . rocH((string)$q['slug']) . '/" class="block p-3 rounded-xl border border-slate-200 bg-white hover:border-emerald-600 no-underline">'
        . '<span class="block text-[11px] font-bold uppercase tracking-wider text-emerald-700">' . rocH(rocSectionOf($q) === 'news' ? 'News' : (rocIsGuide($q) ? 'Guide' : 'Article')) . '</span>'
        . '<span class="block text-sm font-bold text-slate-900 leading-snug">' . rocH((string)$q['title']) . '</span></a>'; };
    $h = '<section class="pt-6 border-t border-slate-200" aria-label="Keep reading"><h2 class="font-display font-extrabold text-xl text-slate-900 mb-3">Keep reading</h2>';
    if ($rel) $h .= '<div class="grid gap-3 sm:grid-cols-2">' . implode('', array_map($link, $rel)) . '</div>';
    if ($prev || $next) {
        $h .= '<nav class="grid gap-3 sm:grid-cols-2 mt-3" aria-label="Previous and next">';
        $h .= $prev ? '<a href="/' . $sec . '/' . rocH((string)$prev['slug']) . '/" rel="prev" class="block p-3 rounded-xl bg-slate-50 border border-slate-200 hover:border-emerald-600 no-underline"><span class="block text-[11px] font-bold text-slate-500">&larr; Previous</span><span class="block text-sm font-bold text-slate-900">' . rocH((string)$prev['title']) . '</span></a>' : '<span></span>';
        $h .= $next ? '<a href="/' . $sec . '/' . rocH((string)$next['slug']) . '/" rel="next" class="block p-3 rounded-xl bg-slate-50 border border-slate-200 hover:border-emerald-600 no-underline text-right"><span class="block text-[11px] font-bold text-slate-500">Next &rarr;</span><span class="block text-sm font-bold text-slate-900">' . rocH((string)$next['title']) . '</span></a>' : '';
        $h .= '</nav>';
    }
    return $h . '</section>';
}

function rocTopicChips(PDO $pdo, array $p): string {
    $lib = __DIR__ . '/api/v1/cms/topics-lib.php';
    if (!is_file($lib)) return '';
    require_once $lib;
    $chips = [];
    $g = (string)($p['topic_group'] ?? ''); $c = (string)($p['topic_cat'] ?? '');
    $groups = rocTopicGroups($pdo);
    // Deploy 220: the product categories are gone, so the topic chips are plain labels.
    if (isset($groups[$g])) $chips[] = ['', $groups[$g]['name'], false];
    if ($c !== '' && ($cn = rocTopicCatName($pdo, $c)) !== '') $chips[] = ['', $cn, false];
    foreach (rocTopicTags((string)($p['tags'] ?? '')) as $t) $chips[] = ['', '#' . $t, false];
    if (!$chips) return '';
    $h = '<div class="flex flex-wrap gap-2 pt-6 border-t border-slate-200" aria-label="Topics and tags">';
    foreach ($chips as [$u, $label, $topic]) $h .= $u !== ''
        ? '<a href="' . rocH($u) . '" class="no-underline text-xs font-bold px-3 py-1.5 rounded-full border bg-emerald-50 border-emerald-200 text-emerald-800 hover:bg-emerald-100">' . rocH($label) . '</a>'
        : '<span class="text-xs font-semibold px-3 py-1.5 rounded-full border bg-white border-slate-200 text-slate-500">' . rocH($label) . '</span>';
    return $h . '</div>';
}

/**
 * /updates/ (owner, 2026-10-16: keep it simple): a hero with pictures and buttons to News, Blogs and Guides,
 * then three columns - Blogs, News, Guides - with the 5 newest of each and an "Explore more" link.
 * No filters and no query strings: any /updates/?... address goes back to /updates/.
 */
function rocRenderUpdates(string $root, PDO $pdo, int $page): void {
    // Old filter addresses go back to /updates/; tracking tags (utm_..., fbclid ...) stay, so social visits are counted.
    $extra = array_filter(array_keys($_GET), function ($k) { return $k !== 'updates' && !preg_match('/^(utm_[a-z]+|fbclid|gclid|ttclid|igshid|mc_[a-z]+)$/i', (string)$k); });
    if ($extra) { header('Location: /updates/', true, 301); exit; }
    [$headTop, $bodyToMain, $mainOpen, , $afterMain] = rocTemplate($root, 'blog-list.html');
    $cols = [
        'blogs'  => ['Blogs', 'Reviews, comparisons and buying advice', "(category IS NULL OR (category <> 'News' AND " . rocNotGuideSql() . '))', '#059669'],
        'news'   => ['News', 'Gaming and hardware news, checked daily', "category = 'News'", '#e11d48'],
        'guides' => ['Guides', 'Step by step: buying, setup, game settings', rocGuideSql(), '#0284c7'],
    ];
    $latest = null; $all = [];
    foreach ($cols as $sec => $c) {
        $st = $pdo->query("SELECT title, slug, category, image, image_alt, excerpt, published_at, created_at, updated_at, content_modified_at FROM blogs
                            WHERE status = 'published' AND {$c[2]} " . rocOrderSql() . ' LIMIT 5');
        $all[$sec] = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($all[$sec] as $p) { $t = rocModified($p); if ($t && (!$latest || $t > $latest)) $latest = $t; }
    }
    $title = 'Gaming Updates: Latest Blogs, News & Guides | Run On Console';
    $desc = 'The newest from Run On Console in one place: gaming and hardware news, blog posts with reviews and buying advice, and step by step guides.';
    $url = ROC_PUBLIC_URL . '/updates/';
    $h  = '<title>' . rocH($title) . "</title>\n";
    $h .= '    <meta name="description" content="' . rocH($desc) . "\" />\n";
    $h .= "    <meta name=\"robots\" content=\"index, follow, max-image-preview:large\" />\n";
    $h .= '    <link rel="canonical" href="' . $url . "\" />\n";
    $h .= "    <meta property=\"og:type\" content=\"website\" />\n    <meta property=\"og:site_name\" content=\"Run On Console\" />\n";
    $h .= '    <meta property="og:url" content="' . $url . "\" />\n";
    $h .= '    <meta property="og:title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta property="og:description" content="' . rocH($desc) . "\" />\n";
    $h .= '    <meta property="og:image" content="' . ROC_PUBLIC_URL . "/images/battlestation_pc.jpg\" />\n";
    $h .= "    <meta name=\"twitter:card\" content=\"summary_large_image\" />\n    <meta name=\"twitter:site\" content=\"@RunOnConsole\" />\n";
    $h .= '    <meta name="twitter:title" content="' . rocH($title) . "\" />\n" . '    <meta name="twitter:description" content="' . rocH($desc) . "\" />\n";
    $h .= '    <meta name="twitter:image" content="' . ROC_PUBLIC_URL . "/images/battlestation_pc.jpg\" />\n";
    $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => ROC_PUBLIC_URL . '/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Updates', 'item' => $url]]]);
    // The page itself: a collection of the newest blogs, news and guides (Deploy 82).
    $items = []; foreach ($all as $sec => $ps) foreach ($ps as $p) $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'url' => rocPostUrlOf($p), 'name' => (string)$p['title']];
    $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => 'Gaming updates: blogs, news and guides', 'url' => $url, 'description' => $desc,
        'isPartOf' => ['@type' => 'WebSite', 'name' => 'Run On Console', 'url' => ROC_PUBLIC_URL . '/'], 'dateModified' => $latest ? gmdate('c', $latest) : null,
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => count($items), 'itemListElement' => $items]]);
    $h .= "<style>"
        . ".up-hero{position:relative;overflow:hidden;border-radius:1.5rem;background:linear-gradient(135deg,#022c22,#065f46 55%,#0f766e);color:#fff;display:grid;gap:1.5rem;padding:2rem 1.5rem}"
        . ".up-hero h1{font-family:Outfit,Inter,sans-serif;font-weight:800;font-size:2.1rem;line-height:1.1;color:#fff}"
        . ".up-hero p{color:#d1fae5;font-size:.95rem;line-height:1.6;max-width:34rem;margin-top:.6rem}"
        . ".up-ctas{display:flex;flex-wrap:wrap;gap:.6rem;margin-top:1.2rem}.up-cta{display:inline-flex;align-items:center;gap:.4rem;font-weight:800;font-size:.85rem;padding:.65rem 1.1rem;border-radius:.9rem;text-decoration:none}"
        . ".up-cta.n{background:#fb7185;color:#4c0519}.up-cta.b{background:#34d399;color:#052e2b}.up-cta.g{background:#7dd3fc;color:#082f49}.up-cta:hover{filter:brightness(1.08)}"
        . ".up-pics{display:grid;grid-template-columns:1fr 1fr;grid-template-rows:1fr 1fr;gap:.6rem;min-height:220px}"
        . ".up-pics a{position:relative;border-radius:1rem;overflow:hidden;display:block}.up-pics a:first-child{grid-row:span 2}"
        . ".up-pics img{width:100%;height:100%;object-fit:cover;transition:transform .5s}.up-pics a:hover img{transform:scale(1.06)}"
        . ".up-pics span{position:absolute;left:.6rem;bottom:.6rem;font-weight:800;font-size:.7rem;text-transform:uppercase;letter-spacing:.08em;padding:.25rem .55rem;border-radius:.4rem;color:#fff}"
        . ".up-cols{display:grid;gap:1.25rem;grid-template-columns:1fr}"
        . ".up-col{background:#fff;border:1px solid #e2e8f0;border-radius:1.25rem;padding:1.1rem;display:flex;flex-direction:column}"
        . ".up-col h2{font-family:Outfit,Inter,sans-serif;font-weight:800;font-size:1.3rem;color:#0f172a;display:flex;align-items:center;gap:.5rem}"
        . ".up-col h2 i{width:.7rem;height:.7rem;border-radius:999px;display:inline-block}"
        . ".up-col .sub{font-size:.8rem;color:#64748b;margin:.2rem 0 .9rem}"
        . ".up-item{display:flex;gap:.75rem;padding:.7rem 0;border-top:1px solid #f1f5f9;text-decoration:none}.up-item:first-of-type{border-top:0}"
        . ".up-item img{width:84px;height:56px;object-fit:cover;border-radius:.6rem;flex-shrink:0;background:#0f172a}"
        . ".up-item b{font-family:Outfit,Inter,sans-serif;font-weight:800;font-size:.92rem;line-height:1.3;color:#0f172a;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}"
        . ".up-item:hover b{color:#047857}.up-item small{display:block;font-size:.72rem;color:#94a3b8;margin-top:.25rem}"
        . ".up-more{margin-top:auto;padding-top:.9rem}.up-more a{display:block;text-align:center;font-weight:800;font-size:.85rem;padding:.7rem;border-radius:.9rem;background:#ecfdf5;color:#047857;text-decoration:none}"
        . ".up-more a:hover{background:#10b981;color:#052e2b}"
        . "@media(min-width:768px){.up-hero{grid-template-columns:1.1fr 1fr;padding:2.5rem}.up-hero h1{font-size:2.8rem}}"
        . "@media(min-width:1024px){.up-cols{grid-template-columns:repeat(3,1fr)}}"
        . "</style>\n";
    $h .= "    <script src=\"/roc-nav.js\" defer></script>\n  ";

    $m = $mainOpen . '<div class="space-y-6 py-6">'
        . '<section class="up-hero"><div><span class="bg-emerald-400 text-slate-950 text-xs font-extrabold uppercase px-3 py-1 rounded-md tracking-wider">Updates</span>'
        . '<h1 class="my-3">Blogs, news &amp; guides</h1>'
        . '<p>Everything new on Run On Console in one place: the latest gaming and hardware news, blog posts with reviews and buying advice, and step by step guides.</p>'
        // Deploy 251 (audit: 272 words): how the posts are made, and where the game requirements are.
        . '<p>Each news post names and links its sources. Guest posts that a brand paid for carry a Sponsored label. Looking for what a game needs? <a href="/can-i-run/">Search the requirements of 12,000+ PC games</a> or <a href="/compatibility/">check your PC</a>.</p>'
        . '<div class="up-ctas"><a class="up-cta n" href="/news/">Latest news &rarr;</a><a class="up-cta b" href="/blogs/">Read the blogs &rarr;</a><a class="up-cta g" href="/guides/">Step by step guides &rarr;</a></div></div>'
        . '<div class="up-pics" aria-hidden="true">'
        . '<a href="/news/" tabindex="-1"><img src="/images/trending_esports.jpg" alt="" width="1200" height="670" loading="eager"><span style="background:#e11d48">News</span></a>'
        . '<a href="/blogs/" tabindex="-1"><img src="/images/battlestation_pc.jpg" alt="" width="1200" height="670" loading="lazy"><span style="background:#059669">Blogs</span></a>'
        . '<a href="/guides/" tabindex="-1"><img src="/images/gaming_monitor.jpg" alt="" width="1200" height="670" loading="lazy"><span style="background:#0284c7">Guides</span></a>'
        . '</div></section>';
    $m .= '<div class="up-cols">';
    foreach ($cols as $sec => [$name, $sub, , $dot]) {
        $m .= '<section class="up-col"><h2><i class="' . $dot . '"></i>' . rocH($name) . '</h2><p class="sub">' . rocH($sub) . '</p>';
        foreach ($all[$sec] as $p) {
            $img = trim((string)($p['image'] ?? ''));
            $pd = rocPublished($p);
            $m .= '<a class="up-item" href="/' . $sec . '/' . rocH((string)$p['slug']) . '/">'
                . ($img !== '' ? '<img src="' . rocH($img) . '" alt="' . rocH(trim((string)($p['image_alt'] ?? '')) ?: (string)$p['title']) . '" loading="lazy" width="84" height="56">' : '')
                . '<span><b>' . rocH($p['title']) . '</b><small>' . ($pd ? rocH($sec === 'news' ? rocPkt($pd) : date('M j, Y', $pd)) : '') . '</small></span></a>';
        }
        if (!$all[$sec]) $m .= '<p class="sub">The first ' . strtolower($name) . ' are on their way.</p>';
        $m .= '<div class="up-more"><a href="/' . $sec . '/">Explore more ' . strtolower($name) . ' &rarr;</a></div></section>';
    }
    $m .= '</div></div>';
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $latest);
}

/**
 * RSS feed of the newest posts (Deploy 97, back without the Publer card): /feed.xml (all),
 * /news/feed.xml, /blogs/feed.xml, /guides/feed.xml. For feed readers and AI search; links are
 * the plain page addresses. The page head links /feed.xml (site-layer-lib.php).
 */
function rocFeed(PDO $pdo, string $which): void {
    $which = in_array($which, ['news', 'blogs', 'guides'], true) ? $which : 'all';
    $where = ['news' => "category = 'News'", 'guides' => rocGuideSql(), 'blogs' => "(category IS NULL OR (category <> 'News' AND " . rocNotGuideSql() . '))', 'all' => '1 = 1'][$which];
    $rows = $pdo->query("SELECT title, slug, category, excerpt, image, image_alt, published_at, created_at, updated_at, content_modified_at FROM blogs
                          WHERE status = 'published' AND {$where} " . rocOrderSql() . ' LIMIT 30')->fetchAll(PDO::FETCH_ASSOC);
    $x = function ($s) { return htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); };
    $self = ROC_PUBLIC_URL . ($which === 'all' ? '' : '/' . $which) . '/feed.xml';
    $names = ['all' => 'Run On Console: blogs, news and guides', 'news' => 'Run On Console: gaming news', 'blogs' => 'Run On Console: blogs', 'guides' => 'Run On Console: guides'];
    $latest = 0;
    $items = '';
    foreach ($rows as $r) {
        $t = rocPublished($r) ?: time(); if ($t > $latest) $latest = $t;
        $link = rocPostUrlOf($r);
        $img = trim((string)($r['image'] ?? ''));
        $items .= "  <item>\n    <title>" . $x($r['title']) . "</title>\n    <link>" . $x($link) . "</link>\n    <guid isPermaLink=\"true\">" . $x($link) . "</guid>\n"
            . '    <pubDate>' . gmdate('D, d M Y H:i:s', $t) . " +0000</pubDate>\n    <category>" . $x(rocSectionOf($r) === 'news' ? 'News' : (rocSectionOf($r) === 'guides' ? 'Guides' : 'Blogs')) . "</category>\n"
            . '    <description>' . $x(trim((string)($r['excerpt'] ?? ''))) . "</description>\n"
            . ($img !== '' ? '    <enclosure url="' . $x(rocAbs($img)) . '" type="' . (preg_match('/\.webp$/i', $img) ? 'image/webp' : (preg_match('/\.png$/i', $img) ? 'image/png' : 'image/jpeg')) . "\" length=\"0\" />\n"
                . '    <media:content url="' . $x(rocAbs($img)) . "\" medium=\"image\" />\n" : '')
            . "  </item>\n";
    }
    header('Content-Type: application/rss+xml; charset=utf-8');
    header('Cache-Control: public, max-age=600');
    header('X-Robots-Tag: noindex');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
       . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/">' . "\n<channel>\n"
       . '  <title>' . $x($names[$which]) . "</title>\n  <link>" . ROC_PUBLIC_URL . ($which === 'all' ? '/updates/' : '/' . $which . '/') . "</link>\n"
       . '  <description>' . $x('The newest from Run On Console (runonconsole.com): gaming and PC hardware news, blogs and step by step guides.') . "</description>\n"
       . "  <language>en</language>\n  <lastBuildDate>" . gmdate('D, d M Y H:i:s', $latest ?: time()) . " +0000</lastBuildDate>\n"
       . '  <atom:link href="' . $x($self) . "\" rel=\"self\" type=\"application/rss+xml\" />\n"
       . "  <image><url>" . ROC_PUBLIC_URL . "/images/logo-512.png</url><title>" . $x($names[$which]) . "</title><link>" . ROC_PUBLIC_URL . "/</link></image>\n"
       . $items . "</channel>\n</rss>\n";
    exit;
}

/* ==================================================================== */
/*                     guides (/guides/, Deploy 70)                     */
/* ==================================================================== */

/**
 * /guides/: every guide, newest first, with a button per type (Buying, How to use, Setup, Game setup ...,
 * from the categories "Guides: <type>" the owner uses). ?type=game-setup shows one type.
 */
function rocRenderGuides(string $root, PDO $pdo, int $page, string $type): void {
    [$headTop, $bodyToMain, $mainOpen, , $afterMain] = rocTemplate($root, 'blog-list.html');
    $all = $pdo->query("SELECT id, title, slug, category, read_time, author_name, image, image_alt, excerpt, content, published_at, created_at, updated_at, content_modified_at
                          FROM blogs WHERE status = 'published' AND " . rocGuideSql() . ' ' . rocOrderSql())->fetchAll(PDO::FETCH_ASSOC);
    $slugOf = function (string $t) { return trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($t)), '-'); };
    $types = [];
    foreach ($all as $p) { $t = rocGuideType($p); if ($t !== '') $types[$slugOf($t)] = $t; }
    ksort($types);
    $type = $slugOf($type);
    if ($type !== '' && !isset($types[$type])) { header('Location: /guides/', true, 301); exit; }
    $list = $type === '' ? $all : array_values(array_filter($all, function ($p) use ($type, $slugOf) { return $slugOf(rocGuideType($p)) === $type; }));
    $total = count($list);
    $pages = max(1, (int)ceil($total / ROC_PER_PAGE));
    if ($page > $pages && $total > 0) rocNotFound($root);
    $posts = array_slice($list, ($page - 1) * ROC_PER_PAGE, ROC_PER_PAGE);

    $base = '/guides/';
    $typeName = $type !== '' ? $types[$type] : '';
    $title = ($typeName !== '' ? $typeName . ' Guides for Gamers: Step by Step' : 'Gaming Guides: Buying, Setup & How-To') . ($page > 1 ? ' – Page ' . $page . ' | ROC' : ' | Run On Console');
    $desc = $typeName !== '' ? $typeName . ' guides from Run On Console: clear, step by step help for gamers, with the gear, settings and checks that matter.'
                             : 'Step by step gaming guides: how to choose and buy gear, set up your PC, console and accessories, and get the best settings in your games.';
    if ($page > 1) $desc = 'Page ' . $page . ': ' . $desc;
    $canonical = ROC_PUBLIC_URL . rocPageUrl($base, $page) . ($type !== '' ? '?type=' . $type : '');
    $h  = '<title>' . rocH($title) . "</title>\n";
    $h .= '    <meta name="title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta name="description" content="' . rocH($desc) . "\" />\n";
    // Deploy 125 audit: a type filter (?type=buying ...) is a thin copy of /guides/ (137-244 words), so Google skips it but follows its links.
    $h .= '    <meta name="robots" content="' . ($type !== '' ? 'noindex, follow' : 'index, follow, max-image-preview:large') . '" />' . "\n";
    $h .= '    <link rel="canonical" href="' . rocH($canonical) . "\" />\n";
    $h .= "    <meta property=\"og:type\" content=\"website\" />\n";
    $h .= '    <meta property="og:url" content="' . rocH($canonical) . "\" />\n";
    $h .= '    <meta property="og:title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta property="og:description" content="' . rocH($desc) . "\" />\n";
    if (!empty($posts[0]['image'])) $h .= '    <meta property="og:image" content="' . rocH(rocAbs((string)$posts[0]['image'])) . "\" />\n";
    $h .= "    <meta property=\"og:site_name\" content=\"Run On Console\" />\n";
    $h .= "    <meta name=\"twitter:card\" content=\"summary_large_image\" />\n    <meta name=\"twitter:site\" content=\"@RunOnConsole\" />\n";
    $h .= '    <meta name="twitter:title" content="' . rocH($title) . "\" />\n" . '    <meta name="twitter:description" content="' . rocH($desc) . "\" />\n";
    if (!empty($posts[0]['image'])) $h .= '    <meta name="twitter:image" content="' . rocH(rocAbs((string)$posts[0]['image'])) . "\" />\n";
    $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => ROC_PUBLIC_URL . '/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Guides', 'item' => ROC_PUBLIC_URL . $base]]]);
    if ($posts) $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'ItemList', 'itemListElement' => array_map(function ($p, $i) {
        return ['@type' => 'ListItem', 'position' => $i + 1, 'url' => rocPostUrlOf($p), 'name' => (string)$p['title']]; }, $posts, array_keys($posts))]);
    $h .= "<style>.gd-chips{display:flex;flex-wrap:wrap;gap:.5rem}.gd-chip{border:1px solid #cbd5e1;border-radius:999px;padding:.4rem .9rem;font-weight:700;font-size:.8rem;color:#334155;background:#fff;text-decoration:none}"
        . ".gd-chip:hover{border-color:#10b981;color:#047857}.gd-chip.on{background:#10b981;border-color:#10b981;color:#052e2b}</style>\n";
    $h .= "    <script src=\"/roc-nav.js\" defer></script>\n  ";

    $m = $mainOpen . '<div class="space-y-8 py-6">'
        . '<div style="--hero-img:url(/images/gaming_cables_accessories.jpg)" class="gradient-hero-bg text-white rounded-3xl p-8 sm:p-12 shadow-xl"><span class="bg-emerald-400 text-slate-950 text-xs font-extrabold uppercase px-3 py-1 rounded-md tracking-wider">Guides</span>'
        . '<h1 class="font-display font-extrabold text-3xl sm:text-5xl text-white my-3">' . rocH($typeName !== '' ? $typeName . ' guides' : 'Gaming guides') . '</h1>'
        . '<p class="text-emerald-100 text-sm sm:text-base max-w-2xl">How to choose and buy gear, set up your PC, console and accessories, and get the best settings in your games, step by step.</p>'
        // Deploy 207 (owner): no type buttons under the banner; the banner links to the blog and the news, as the blog page does.
        . '<div class="flex flex-wrap gap-2.5 pt-4"><a href="/blogs/" class="badge-holo-glow text-emerald-300 text-xs font-bold px-3.5 py-1.5 rounded-xl flex items-center gap-1.5 no-underline"><span>&#128221; ' . number_format(rocGdCount($pdo, false)) . ' blog posts</span></a>'
        . '<a href="/news/" class="badge-holo-glow text-emerald-300 text-xs font-bold px-3.5 py-1.5 rounded-xl flex items-center gap-1.5 no-underline"><span>&#128240; Latest gaming news</span></a></div></div>';
    $m .= '<div class="grid grid-cols-1 md:grid-cols-2 gap-6">';
    foreach ($posts as $p) {
        $img = trim((string)($p['image'] ?? ''));
        $gt = rocGuideType($p);
        $m .= '<a href="/guides/' . rocH((string)$p['slug']) . '/" class="block no-underline"><div class="game-card flex flex-col justify-between group cursor-pointer h-full">'
            . '<div class="relative bg-slate-900 overflow-hidden" style="aspect-ratio:1200 / 630">'
            . ($img !== '' ? '<img width="1200" height="675" src="' . rocH($img) . '" alt="' . rocH(trim((string)($p['image_alt'] ?? '')) ?: (string)$p['title']) . '" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"/>' : '')
            . '<span class="absolute top-3 left-3 bg-emerald-600 text-white text-[10px] font-extrabold px-2.5 py-1 rounded-md shadow-sm uppercase">' . rocH($gt !== '' ? $gt : 'Guide') . '</span></div>'
            . '<div class="p-6 flex-1 flex flex-col justify-between space-y-4"><div>'
            . '<h2 class="font-display font-extrabold text-lg sm:text-xl text-slate-900 group-hover:text-emerald-600 transition-colors leading-snug line-clamp-2 mb-2">' . rocH($p['title']) . '</h2>'
            . '<p class="text-xs text-slate-500 line-clamp-3 leading-relaxed">' . rocH($p['excerpt'] ?? '') . '</p></div>'
            . '<div class="pt-4 border-t border-slate-100 flex items-center justify-between text-xs"><span class="text-slate-600">'
            . (($pd0 = rocPublished($p)) ? '<time datetime="' . gmdate('c', $pd0) . '">' . date('M j, Y', $pd0) . '</time> &middot; ' : '')
            . rocH(rocReadTime($p, rocBodyHtml((string)($p['content'] ?? '')))) . '</span>'
            . '<span class="text-emerald-600 font-bold">Read the guide &rarr;</span></div></div></div></a>';
    }
    $m .= '</div>';
    if (!$posts) $m .= '<p class="text-center text-slate-500 text-sm py-10">The first guides are on their way. Meanwhile, see our <a class="text-emerald-700 underline font-bold" href="/blogs/">articles</a>.</p>';
    $m .= rocPager($base, $page, $pages, '') . '</div>';

    $latest = null;
    foreach ($posts as $p) { $t = rocModified($p); if ($t && (!$latest || $t > $latest)) $latest = $t; }
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $latest);
}

function rocGuidesSitemap(PDO $pdo): void {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=600');
    $rows = $pdo->query("SELECT title, slug, category, published_at, updated_at, content_modified_at, created_at FROM blogs WHERE status = 'published' AND " . rocGuideSql() . ' ' . rocOrderSql())->fetchAll(PDO::FETCH_ASSOC);
    $newest = 0;
    foreach ($rows as $r) $newest = max($newest, (int)rocModified($r));
    $out = rocSmOpen() . rocSmLine(ROC_PUBLIC_URL . '/guides/', $newest ?: null, 'Gaming guides');   // Deploy 161: the newest guide, not now
    foreach ($rows as $r)
        $out .= rocSmLine(rocPostUrlOf($r), rocModified($r), (string)$r['title']);
    echo $out . "</urlset>\n";
    exit;
}

/* ==================================================================== */
/*                news layout (Geo style), pages, ad places             */
/* ==================================================================== */

/** Address of list page $n: /news/, /news/page/2/ ... (rules from cli-news-pages.php). */
function rocPageUrl(string $base, int $n): string {
    return $n <= 1 ? $base : $base . 'page/' . $n . '/';
}

/**
 * Page numbers with "Previous" and "Next": every number up to 15 pages (Deploy 140: the owner wants every post
 * within 3 clicks of the home page; /news/ showed 1 2 ... 9, so pages 4-7 were 4-5 clicks deep), else 1 ... 4 5 6 ... 40.
 */
function rocPager(string $base, int $page, int $pages, string $query = ''): string {
    if ($pages <= 1) return '';
    $qs = $query !== '' ? '?q=' . rawurlencode($query) : '';
    $u = function (int $n) use ($base, $qs) { return rocH(rocPageUrl($base, $n) . $qs); };
    $o = '<nav class="rn-pg" aria-label="Pages">';
    if ($page > 1) $o .= '<a href="' . $u($page - 1) . '" rel="prev">&larr; Previous</a>';
    $last = 0;
    for ($n = 1; $n <= $pages; $n++) {
        if ($pages > 15 && $n !== 1 && $n !== $pages && abs($n - $page) > 2) continue;
        if ($last && $n - $last > 1) $o .= '<span class="gap">&hellip;</span>';
        $o .= $n === $page ? '<span class="on" aria-current="page">' . $n . '</span>' : '<a href="' . $u($n) . '">' . $n . '</a>';
        $last = $n;
    }
    if ($page < $pages) $o .= '<a href="' . $u($page + 1) . '" rel="next">Next &rarr;</a>';
    return $o . '</nav>';
}

/** The AdSense IDs saved in CMS > Settings > Tracking & verification. */
function rocAdIds(): array {
    static $t = null;
    if ($t !== null) return $t;
    $t = [];
    $lib = __DIR__ . '/api/v1/cms/site-layer-lib.php';
    if (is_file($lib)) { require_once $lib; $t = (array)(rocLayerLoad(__DIR__)['tracking'] ?? []); }
    return $t;
}

/** One AdSense unit ($place: side, list or article), or '' while that place has no unit number. */
function rocAdUnit(string $place): string {
    $t = rocAdIds();
    $pub = trim((string)($t['adsense'] ?? '')); $slot = trim((string)($t['ad_' . $place] ?? ''));
    if (!preg_match('/^ca-pub-\d{10,20}$/', $pub) || !preg_match('/^\d{6,14}$/', $slot)) return '';
    return '<div class="rn-ad rn-ad-' . $place . '"><span class="rn-ad-l">Advertisement</span>'
        . '<ins class="adsbygoogle" style="display:block" data-ad-client="' . $pub . '" data-ad-slot="' . $slot . '" data-ad-format="auto" data-full-width-responsive="true"></ins>'
        . '<script>(adsbygoogle=window.adsbygoogle||[]).push({});</script></div>';
}

/** Right side box: the ad, or our own box (checker and products) while there is no ad unit. */
function rocAdSide(): string {
    $ad = rocAdUnit('side');
    if ($ad !== '') return $ad;
    return '<a class="rn-house" href="/compatibility/"><span class="rn-house-k">Free tool</span>'
        . '<strong>Can your PC run it?</strong><span class="rn-house-p">Check 12,000+ PC games against your graphics card, processor and memory.</span>'
        . '<span class="rn-house-b">Check a game &rarr;</span></a>'
        . '<a class="rn-house rn-house-2" href="/compare/"><span class="rn-house-k">Side by side</span>'
        . '<strong>Hardware comparisons</strong><span class="rn-house-p">Headsets, mice, keyboards, monitors and handhelds compared spec by spec.</span>'
        . '<span class="rn-house-b">See the comparisons &rarr;</span></a>';
}

/** A time in Pakistan time (the owner's readers): "Oct 13, 15:10 PKT". */
function rocPkt(int $ts, string $fmt = 'M j, H:i'): string {
    $d = new DateTime('@' . $ts);
    $d->setTimezone(new DateTimeZone('Asia/Karachi'));
    return $d->format($fmt) . ' PKT';
}

/** Category line over a story: "News · Oct 13, 15:10 PKT". */
function rocNewsMeta(array $p): string {
    $pd = rocPublished($p);
    return '<span class="rn-cat">' . rocH(rocCategoryLabel($p['category'] ?? '')) . ($pd ? ' &middot; ' . rocH(rocPkt($pd)) : '') . '</span>';
}

/** One story: picture, category line, title (and the summary when $excerpt). */
function rocNewsItem(array $p, string $cls, string $base, bool $excerpt = false, bool $lazy = true): string {
    $img = trim((string)($p['image'] ?? ''));
    $alt = trim((string)($p['image_alt'] ?? '')) ?: (string)$p['title'];
    return '<a class="rn-a ' . $cls . '" href="' . $base . rocH((string)$p['slug']) . '/">'
        . '<div class="rn-pic">' . ($img !== '' ? '<img width="1200" height="630" src="' . rocH($img) . '" alt="' . rocH($alt) . '"' . ($lazy ? ' loading="lazy"' : ' fetchpriority="high"') . '/>' : '') . '</div>'
        . '<div class="rn-txt">' . rocNewsMeta($p) . '<h2 class="rn-t">' . rocH($p['title']) . '</h2>'
        . ($excerpt && trim((string)($p['excerpt'] ?? '')) !== '' ? '<p class="rn-ex">' . rocH($p['excerpt']) . '</p>' : '') . '</div></a>';
}

/** Side list: the newest stories (news) or posts (blogs) with small pictures. */
function rocNewsSideList(PDO $pdo, bool $news, string $title, string $skipSlug = '', int $n = 6): string {
    $st = $pdo->prepare("SELECT title, slug, category, image, image_alt, published_at, created_at FROM blogs WHERE status = 'published' AND "
        . ($news ? "category = 'News'" : "(category IS NULL OR (category <> 'News' AND " . rocNotGuideSql() . "))") . ' AND slug <> ? ' . rocOrderSql() . ' LIMIT ' . $n);
    $st->execute([$skipSlug]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return '';
    $base = $news ? '/news/' : '/blogs/';
    $o = '<div class="rn-box"><h2 class="rn-h2">' . rocH($title) . '</h2>';
    foreach ($rows as $p) $o .= rocNewsItem($p, 'rn-side-item', $base);
    return $o . '<a class="rn-more" href="' . $base . '">' . ($news ? 'All news' : 'All articles') . ' &rarr;</a></div>';
}

/** The news list page: lead story with two beside it, then the list; ad and blogs on the right. */
function rocNewsListMain(PDO $pdo, array $posts, int $page, int $pages, string $query, int $total, int $allPublished): string {
    $base = '/news/';
    $o = '<div class="rn-wrap"><div class="rn-head"><h1>' . ($query !== '' ? 'News search' : 'Latest News') . '</h1>'
        . '<span class="rn-live"><i></i>Live</span>'
        . '<span class="rn-count">' . ($page > 1 ? 'Page ' . $page . ' of ' . $pages . ' &middot; ' : '') . $allPublished . ' stor' . ($allPublished === 1 ? 'y' : 'ies') . ', each checked against 2+ sources</span></div>'
        . '<div class="rn-grid"><div class="rn-main">';
    if ($query !== '') {
        $o .= '<p class="rn-found">' . $total . ' result' . ($total === 1 ? '' : 's') . ' for <strong>&ldquo;' . rocH($query) . '&rdquo;</strong> &middot; <a href="' . $base . '">Clear search</a></p>';
    }
    $rest = $posts;
    if ($page === 1 && $query === '' && count($posts) >= 1) {
        // The newest story on its own, full width; the ones before it below, newest first.
        $lead = array_shift($rest);
        $o .= '<div class="rn-top">' . rocNewsItem($lead, 'rn-lead', $base, true, false) . '</div>';
    }
    $o .= '<div class="rn-list">';
    foreach (array_values($rest) as $i => $p) {
        $o .= rocNewsItem($p, 'rn-row', $base, true, $page > 1 || $query !== '' ? $i > 1 : true);
        if ($i === 3) $o .= rocAdUnit('list');
    }
    $o .= '</div>';
    if (!$posts) $o .= '<p class="rn-found">' . ($query !== '' ? 'No news matches that search.' : 'No news yet. New stories appear here as soon as they are checked.') . '</p>';
    $o .= rocPager($base, $page, $pages, $query) . '</div>';
    $o .= '<aside class="rn-aside"><div class="rn-sticky">' . rocAdSide() . rocNewsSideList($pdo, false, 'From our blogs', '', 5) . '</div></aside>';
    return $o . '</div></div>';
}

/** Styles of the news pages and the page numbers (plain CSS: these pages have no React styles of their own). */
function rocNewsStyles(): string {
    return <<<CSS
<style>
.rn-wrap{padding:24px 0 8px}
.rn-head{display:flex;align-items:flex-end;flex-wrap:wrap;gap:10px 14px;border-bottom:3px solid #047857;padding-bottom:10px;margin-bottom:22px}
.rn-head h1{font-family:Outfit,Inter,sans-serif;font-weight:900;font-style:italic;text-transform:uppercase;font-size:1.7rem;line-height:1;color:#064e3b;margin:0}
.rn-live{display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:#be123c;background:#fff1f2;border-radius:999px;padding:4px 10px}
.rn-live i{width:7px;height:7px;border-radius:50%;background:#e11d48;animation:rnp 1.4s infinite}
@keyframes rnp{50%{opacity:.25}}
.rn-count{margin-left:auto;font-size:12px;color:#64748b;font-weight:600}
.rn-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:32px}
@media(min-width:1024px){.rn-grid{grid-template-columns:minmax(0,1fr) 300px}}
.rn-main{min-width:0}
a.rn-a{display:block;text-decoration:none;color:inherit}
.rn-pic{position:relative;overflow:hidden;background:#0f172a;border-radius:12px;aspect-ratio:1200/630}
.rn-pic img{display:block;width:100%;height:100%;object-fit:cover;transition:transform .4s}
a.rn-a:hover .rn-pic img{transform:scale(1.04)}
.rn-cat{display:block;font-size:10.5px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:#047857;margin:9px 0 4px}
.rn-t{font-family:Outfit,Inter,sans-serif;font-weight:800;color:#0f172a;line-height:1.3;margin:0;font-size:1rem}
a.rn-a:hover .rn-t{color:#047857}
.rn-ex{font-size:.86rem;color:#475569;line-height:1.55;margin:6px 0 0;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.rn-top{display:grid;grid-template-columns:minmax(0,1fr);gap:20px;padding-bottom:22px;border-bottom:1px solid #e2e8f0}
.rn-lead .rn-t{font-size:1.45rem}
.rn-two{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px}
.rn-small .rn-t{font-size:.92rem}
@media(min-width:768px){.rn-lead .rn-t{font-size:1.9rem}}
a.rn-row{display:grid;grid-template-columns:128px minmax(0,1fr);gap:14px;align-items:start;padding:16px 0;border-bottom:1px solid #e2e8f0}
.rn-row .rn-cat{margin-top:0}
.rn-row .rn-ex{display:none}
@media(min-width:640px){a.rn-row{grid-template-columns:240px minmax(0,1fr);gap:18px}.rn-row .rn-t{font-size:1.12rem}.rn-row .rn-ex{display:-webkit-box;-webkit-line-clamp:2}}
.rn-found{font-size:.9rem;color:#475569;margin:0 0 12px}
.rn-found a{color:#047857;font-weight:700}
.rn-aside{min-width:0}
.rn-sticky{display:flex;flex-direction:column;gap:22px}
@media(min-width:1024px){.rn-sticky{position:sticky;top:96px}}
.rn-ad{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:8px;min-height:100px;overflow:hidden}
.rn-ad-l{display:block;font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.14em;color:#94a3b8;text-align:center;margin-bottom:4px}
.rn-ad-list{margin:16px 0}
a.rn-house{display:flex;flex-direction:column;gap:6px;border-radius:16px;padding:20px;background:linear-gradient(135deg,#064e3b,#047857);color:#fff;text-decoration:none;box-shadow:0 10px 24px -12px rgba(4,120,87,.6)}
a.rn-house-2{background:linear-gradient(135deg,#0f172a,#134e4a)}
.rn-house-k{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.12em;color:#6ee7b7}
a.rn-house strong{font-family:Outfit,Inter,sans-serif;font-size:1.2rem;font-weight:800;line-height:1.2}
.rn-house-p{font-size:.8rem;color:#d1fae5;line-height:1.5}
.rn-house-b{align-self:flex-start;margin-top:6px;background:#34d399;color:#052e2b;font-weight:800;font-size:.78rem;padding:7px 12px;border-radius:10px}
a.rn-house:hover .rn-house-b{background:#6ee7b7}
.rn-box{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:16px}
.rn-h2{font-family:Outfit,Inter,sans-serif;font-weight:900;font-style:italic;text-transform:uppercase;font-size:1rem;color:#064e3b;margin:0 0 4px;padding-bottom:8px;border-bottom:2px solid #047857}
a.rn-side-item{display:grid;grid-template-columns:96px minmax(0,1fr);gap:10px;align-items:start;padding:11px 0;border-bottom:1px solid #f1f5f9}
.rn-side-item .rn-pic{border-radius:8px}
.rn-side-item .rn-cat{margin:0 0 2px;font-size:9.5px}
.rn-side-item .rn-t{font-size:.8rem;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.rn-more{display:inline-block;margin-top:10px;font-size:.8rem;font-weight:800;color:#047857;text-decoration:none}
.rn-pg{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;align-items:center;margin-top:28px}
.rn-pg a,.rn-pg span{min-width:40px;text-align:center;padding:9px 14px;border-radius:12px;border:1px solid #cbd5e1;background:#fff;color:#334155;font-weight:700;font-size:.85rem;text-decoration:none}
.rn-pg a:hover{border-color:#059669;color:#047857}
.rn-pg .on{background:#047857;border-color:#047857;color:#fff}
.rn-pg .gap{border:0;background:none;min-width:0;padding:9px 2px}
.rn-post{display:grid;grid-template-columns:minmax(0,1fr);gap:32px;max-width:1200px;margin:0 auto}
@media(min-width:1024px){.rn-post{grid-template-columns:minmax(0,1fr) 320px}.rn-post .rn-aside{padding-top:24px}}
.rn-ad-article{margin:0}
</style>

CSS;
}

/* ==================================================================== */
/*                               sitemap                                */
/* ==================================================================== */

/* ==================================================================== */
/*                       sitemap helpers (all sitemaps)                 */
/* ==================================================================== */

/**
 * Start of a sitemap. The stylesheet shows it as a readable table (page name, address,
 * last change) when opened in a browser; search engines ignore it. Page names are in an XML
 * comment (<!--t:Name-->): Search Console counted the old roc:title tag as an error on every
 * address (Deploy 77).
 */
function rocSmOpen(): string {
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
         . '<?xml-stylesheet type="text/css" href="/sitemap.css"?>' . "\n"
         . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
}

function rocSmLine(string $loc, ?int $mod, string $title = ''): string {
    // CMS > Sitemap can leave addresses out (and noindex pages never belong in a sitemap).
    $lib = __DIR__ . '/api/v1/cms/site-layer-lib.php';
    if (is_file($lib)) { require_once $lib; if (rocLayerSitemapSkip(__DIR__, $loc)) return ''; }
    $x = function ($v) { return htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8'); };
    return '  <url><loc>' . $x($loc) . '</loc>' . ($mod ? '<lastmod>' . gmdate('c', $mod) . '</lastmod>' : '')
         . rocSmTitle($title) . "</url>\n";
}

/** The page name for the stylesheet, as an XML comment (no "--" inside, which a comment may not hold). */
function rocSmTitle(string $t): string {
    $t = rtrim((string)preg_replace(['/[\x00-\x1F]+/', '/-{2,}/'], [' ', '-'], $t), '-');
    return $t !== '' ? '<!--t:' . $t . '-->' : '';
}


function rocSitemap(PDO $pdo): void {
    $rows = $pdo->query("SELECT slug, title, category, image, published_at, created_at, updated_at, content_modified_at
                           FROM blogs WHERE status = 'published' " . rocOrderSql())->fetchAll(PDO::FETCH_ASSOC);
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    $out  = rocSmOpen();
    $latest = null; $latestNews = null;
    foreach ($rows as $r) {
        $t = rocModified($r);
        if (rocIsNews($r)) { if ($t && (!$latestNews || $t > $latestNews)) $latestNews = $t; }
        elseif ($t && (!$latest || $t > $latest)) $latest = $t;
    }
    // Blog posts only: news stories are in /sitemaps/news-sitemap.xml.
    $out .= rocSmLine(ROC_PUBLIC_URL . '/blogs/', $latest, 'Blogs');
    foreach ($rows as $r) if (!rocIsNews($r) && !rocIsGuide($r)) $out .= rocSmLine(rocPostUrl((string)$r['slug'], false), rocModified($r), (string)$r['title']);
    $out .= "</urlset>\n";
    echo $out;
    exit;
}

/** Google News sitemap: stories of the last 2 days (https://developers.google.com/search/docs/crawling-indexing/sitemaps/news-sitemap). */
function rocNewsSitemap(PDO $pdo): void {
    // Every news story (and /news/); the ones of the last 2 days also carry the Google News tags.
    $rows = $pdo->query("SELECT slug, title, published_at, created_at, updated_at, content_modified_at FROM blogs WHERE status = 'published' AND category = 'News' " . rocOrderSql() . ' LIMIT 5000')->fetchAll(PDO::FETCH_ASSOC);
    $x = function ($v) { return htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8'); };
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
         . '<?xml-stylesheet type="text/css" href="/sitemap.css"?>' . "\n"
         . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
    $latest = null;
    foreach ($rows as $r) { $t = rocModified($r); if ($t && (!$latest || $t > $latest)) $latest = $t; }
    $out .= '  <url><loc>' . ROC_PUBLIC_URL . '/news/</loc>' . ($latest ? '<lastmod>' . gmdate('c', $latest) . '</lastmod>' : '') . "</url>\n";
    // Deploy 228: noindex stories (CMS > Settings > Noindex, e.g. old news without clicks) stay out of the sitemap.
    $lib = __DIR__ . '/api/v1/cms/site-layer-lib.php';
    $skip = is_file($lib) ? (require_once $lib) && function_exists('rocLayerSitemapSkip') : false;
    foreach ($rows as $r) {
        if ($skip && rocLayerSitemapSkip(__DIR__, rocPostUrl((string)$r['slug'], true))) continue;
        $pub = rocDate($r['published_at']) ?: time();
        $mod = rocModified($r);
        $out .= '  <url><loc>' . $x(rocPostUrl((string)$r['slug'], true)) . '</loc>' . ($mod ? '<lastmod>' . gmdate('c', $mod) . '</lastmod>' : '');
        if ($pub >= time() - 2 * 86400) {
            $out .= '<news:news><news:publication><news:name>Run On Console</news:name><news:language>en</news:language></news:publication>'
                  . '<news:publication_date>' . gmdate('c', $pub) . '</news:publication_date><news:title>' . $x($r['title']) . '</news:title></news:news>';
        }
        $out .= "</url>\n";
    }
    echo $out . "</urlset>\n";
    exit;
}
