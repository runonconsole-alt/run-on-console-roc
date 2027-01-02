<?php
/**
 * Run On Console — "Can I run it?" pages, one per PC game (Deploy 65).
 *
 *   /can-i-run/                  every game: search, the most popular, then A to Z   (game-render.php)
 *   /can-i-run/{slug}/           one game                                              (game-render.php?slug=...)
 *   /can-i-run/without-graphics-card/  the games that run on integrated graphics (Deploy 135)
 *   /can-i-run/{card}-games/     what games a graphics card runs, e.g. gtx-1650-games (Deploy 136)
 *   /sitemaps/games-sitemap.xml  all game pages                                        (game-render.php?sitemap=1)
 *
 * The games come from roc-steam-games.json (official Steam requirements), see api/v1/game-pages-lib.php.
 * Header, footer and styles are the site's own (cms-templates/blog-post.html, as blog-render.php).
 * Installed by api/v1/cron/cli-game-pages.php (.htaccess rules and the sitemap).
 */

declare(strict_types=1);

define('ROC_RENDER_LIB_ONLY', true);
require __DIR__ . '/blog-render.php';          // helpers only: rocTemplate, rocH, rocJsonLd, rocSendHtml, …
require_once __DIR__ . '/api/v1/game-pages-lib.php';
require_once __DIR__ . '/api/v1/steam-deck-lib.php';   // Deploy 157

$ROOT  = __DIR__;
require_once __DIR__ . '/api/v1/error-monitor.php';   // Deploy 193: crashes are written down (cron/cli-errors.php)
$slug  = isset($_GET['slug']) ? strtolower(trim((string)$_GET['slug'], "/ \t\n\r")) : '';
$isMap = isset($_GET['sitemap']);
if ($slug !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) rocNotFound($ROOT);
// Deploy 207 (owner): the tools and lists are not "Can I run" pages, so they have their own addresses.
// .htaccess (cron/cli-tool-urls.php) sends the tool addresses here with ?tool= (Deploy 211: without /tools/); the old
// /can-i-run/{x}/ addresses move there for good (301). The data the tool pages load (?data=1) keeps working at both.
const ROC_GP_TOOL_URL = ['my-pc' => '/what-games-can-my-pc-run/', 'bottleneck-calculator' => '/bottleneck-calculator/',
    'upgrade-planner' => '/pc-upgrade-planner/', 'rate-my-pc' => '/gaming-pc-score/', 'report-2026' => '/pc-game-requirements-report-2026/',
    'fps-reports' => '/fps-reports/', 'upcoming' => '/upcoming-pc-games/', 'fps-checker' => '/fps-checker/'];
if (isset($_GET['tool'])) {
    $tool = '/' . trim(strtolower((string)$_GET['tool']), '/') . '/';
    $slug = '';
    foreach (ROC_GP_TOOL_URL as $k => $v) if ($v === $tool || $v === '/tools' . $tool) $slug = $k;
    if ($slug === '') rocNotFound($ROOT);
} elseif (isset(ROC_GP_TOOL_URL[$slug]) && !isset($_GET['data']) && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
    && strpos((string)@file_get_contents($ROOT . '/.htaccess'), 'ROC tool pages BEGIN') !== false) {   // only once the new addresses work
    $q = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
    header('Location: ' . ROC_PUBLIC_URL . ROC_GP_TOOL_URL[$slug] . ($q !== '' ? '?' . $q : ''), true, 301);
    header('Cache-Control: public, max-age=86400');
    exit;
}

/* The database: the CMS changes of the game pages (all of them) and the upgrade picks. The pages work without it. */
$pdo = null;
try {
    ob_start();
    if (!defined('ROC_NO_SESSION')) define('ROC_NO_SESSION', 1);   // Deploy 211: a public page needs no visitor session
    require_once $ROOT . '/api/v1/config.php';
    ob_end_clean();
    $pdo = function_exists('getDBConnection') ? getDBConnection() : null;
} catch (\Throwable $e) {
    while (ob_get_level() > 0) ob_end_clean();
    $pdo = null;
}
if (!headers_sent()) foreach (['X-Robots-Tag', 'Content-Type', 'Access-Control-Allow-Origin', 'Access-Control-Allow-Credentials', 'Set-Cookie', 'Expires', 'Pragma', 'Cache-Control'] as $hh) header_remove($hh);

// CMS > Games (Deploy 85): {slug: {title, description, intro, text, hidden, no_picture, t}}.
$EDITS = [];
if ($pdo) try {
    $st = $pdo->prepare("SELECT setting_value FROM cms_settings WHERE setting_key = 'game_edits' LIMIT 1");
    $st->execute();
    $EDITS = json_decode((string)$st->fetchColumn(), true) ?: [];
} catch (\Throwable $e) { $EDITS = []; }
// Deploy 178: a page drawn in the last hours, unchanged since, is sent as it is (api/v1/page-cache-lib.php).
require_once __DIR__ . '/api/v1/page-cache-lib.php';
if (!defined('ROC_GP_AS_LIB') && !$isMap) rocPageCacheTry($ROOT, $pdo);
$GLOBALS['ROC_GP_HIDDEN'] = array_keys(array_filter($EDITS, function ($e) { return !empty($e['hidden']); }));

$games   = rocGpAll($ROOT);
$updated = rocGpUpdated($ROOT);
require_once __DIR__ . '/api/v1/ram-pages-lib.php';   // Deploy 172: games for 4 / 8 / 16 GB RAM
require_once __DIR__ . '/api/v1/upcoming-lib.php';    // Deploy 174: upcoming games
require_once __DIR__ . '/api/v1/gpu-vs-lib.php';      // Deploy 176: graphics card comparisons
require_once __DIR__ . '/api/v1/bottleneck-lib.php';  // Deploy 180: bottleneck calculator
require_once __DIR__ . '/api/v1/upgrade-lib.php';     // Deploy 190: PC upgrade planner
require_once __DIR__ . '/api/v1/parts-lib.php';       // Deploy 191: the long list of parts for the tools
require_once __DIR__ . '/api/v1/rate-lib.php';        // Deploy 191: Rate my PC
require_once __DIR__ . '/api/v1/fps-checker-lib.php'; // Deploy 224: FPS checker
require_once __DIR__ . '/api/v1/game-votes-lib.php';  // Deploy 181: "Did it run?" answers
require_once __DIR__ . '/api/v1/i18n-lib.php';        // Deploy 177: the game pages in other languages
if (!$games) { if ($isMap) { http_response_code(503); exit; } rocNotFound($ROOT); }
// Deploy 248: lists, comparisons and tools use only the games whose processor, graphics card and RAM Steam gives.
$rated = array_filter($games, 'rocGpRated');

/* ------------------------------------------------------------- sitemap */
if ($isMap) {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    header('X-Robots-Tag: noindex');
    // Deploy 246: tools that do not change when a game joins the list keep the date of the last real change.
    $toolT = (int)strtotime(ROC_GP_PAGES_CHANGED . ' 12:00 UTC');
    $out = rocSmOpen() . rocSmLine(ROC_PUBLIC_URL . '/can-i-run/', $updated, 'Can I run it? All PC games')
         . rocSmLine(ROC_PUBLIC_URL . ROC_GP_NOGPU, $updated, 'Games that run without a graphics card')
         . rocSmLine(ROC_PUBLIC_URL . '/pc-game-requirements-report-2026/', $updated, 'PC Game Requirements Report')
         . rocSmLine(ROC_PUBLIC_URL . '/what-games-can-my-pc-run/', $updated, 'Which games can my PC run?')
         . (function () use ($games, $updated) { [$s, $o] = rocGpUpcomingSplit($games); return ($s || $o) ? rocSmLine(ROC_PUBLIC_URL . ROC_GP_UPCOMING, $updated, 'Upcoming PC games') : ''; })()
         . rocSmLine(ROC_PUBLIC_URL . ROC_GP_VS_HUB, $toolT, 'GPU comparisons for gaming')
         . rocSmLine(ROC_PUBLIC_URL . ROC_GP_FPS_CHECKER, $toolT, 'FPS checker for PC games')
         . rocSmLine(ROC_PUBLIC_URL . ROC_GP_BOTTLENECK, $toolT, 'Bottleneck calculator for games')
         . rocSmLine(ROC_PUBLIC_URL . ROC_GP_UPGRADE, $toolT, 'PC upgrade planner')
         . rocSmLine(ROC_PUBLIC_URL . ROC_GP_RATE, $toolT, 'Gaming PC score')
         . rocSmLine(ROC_PUBLIC_URL . '/can-i-run/pc-specs/', $toolT, 'What are my PC specs?')
         . rocSmLine(ROC_PUBLIC_URL . '/can-i-run/gpu-tier-list/', $toolT, 'GPU tier list for gaming')
         . rocSmLine(ROC_PUBLIC_URL . '/can-i-run/cpu-tier-list/', $toolT, 'CPU tier list for gaming')
         . rocSmLine(ROC_PUBLIC_URL . '/can-i-run/game-sizes/', $updated, 'PC game sizes')
         . implode('', array_map(function ($gb) use ($updated) { return rocSmLine(ROC_PUBLIC_URL . ROC_GP_RAM_PAGES[$gb], $updated, 'Games for ' . $gb . ' GB RAM'); }, array_keys(ROC_GP_RAM_PAGES)))
         . (function () use ($ROOT, $pdo, $games) { require_once $ROOT . '/api/v1/fps-lib.php'; $r = rocFpsAll($pdo, $games);
              return $r ? rocSmLine(ROC_PUBLIC_URL . rocFpsPagePath(), max(array_column($r, 't')), 'FPS reports from real players') : ''; })()
         . rocSmLine(ROC_PUBLIC_URL . ROC_DECK_PAGE, max($updated, (int)(rocDeckLoad($ROOT)['updated'] ?? 0)), 'Steam Deck games');
    foreach (array_keys(ROC_GP_CARD_PAGES) as $cn) $out .= rocSmLine(ROC_PUBLIC_URL . rocGpCardPath($cn), $updated, 'What games can a ' . rocGpCardShort($cn) . ' run?');
    foreach ($games as $g) if (!rocGpThin($g, (array)($EDITS[$g['slug']] ?? []))) $out .= rocSmLine(ROC_PUBLIC_URL . rocGpPath($g), rocGpPageTime($g, (array)($EDITS[$g['slug']] ?? [])), 'Can I run ' . $g['name'] . '?');
    echo $out . "</urlset>\n";
    exit;
}


/* ---------------------------------------------------------- shared bits */
/**
 * The share picture of a game page (Deploy 82): a 1200x630 card with the game's name and what it needs,
 * drawn once with GD into /uploads/og-games/{slug}.png (no game art: those pictures belong to the
 * publishers). Facebook, WhatsApp and X do not show SVG, so the old logo never appeared.
 * Returns the address, or '' when GD or a font is missing.
 */
function rocGpOgCard(string $root, string $slug, string $title, string $line, int $updated): string {
    $rel = '/uploads/og-games/' . $slug . '.png';
    $file = $root . $rel;
    if (is_file($file) && filemtime($file) >= $updated) return $rel;
    if (!function_exists('imagettftext') || !function_exists('imagepng')) return '';
    $font = null;
    foreach (array_merge([$root . '/api/v1/cms/fonts/Montserrat-ExtraBold.ttf', '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
                          'C:/Windows/Fonts/segoeuib.ttf'], glob('/usr/share/fonts/*/*Bold.ttf') ?: []) as $f) if (is_file($f)) { $font = $f; break; }
    if (!$font) return '';
    $W = 1200; $H = 630;
    $im = imagecreatetruecolor($W, $H);
    // Dark green with a teal band, like the page header (flat colours keep the file small).
    imagefilledrectangle($im, 0, 0, $W, $H, imagecolorallocate($im, 2, 44, 34));
    imagefilledrectangle($im, 0, $H - 120, $W, $H, imagecolorallocate($im, 6, 95, 70));
    $white = imagecolorallocate($im, 255, 255, 255); $mint = imagecolorallocate($im, 167, 243, 208); $green = imagecolorallocate($im, 52, 211, 153);
    imagefilledrectangle($im, 0, 0, 14, $H, $green);
    $pad = 72;
    imagettftext($im, 26, 0, $pad, 112, $green, $font, 'CAN I RUN IT?');
    // The title, as big as fits in three lines.
    $size = 64; $lines = [];
    for (; $size >= 34; $size -= 4) {
        $lines = []; $cur = '';
        foreach (preg_split('/\s+/u', $title) as $w) {
            $try = $cur === '' ? $w : $cur . ' ' . $w;
            $b = imagettfbbox($size, 0, $font, $try);
            if ($b[2] - $b[0] > $W - 2 * $pad && $cur !== '') { $lines[] = $cur; $cur = $w; } else $cur = $try;
        }
        if ($cur !== '') $lines[] = $cur;
        if (count($lines) <= 3) break;
    }
    $y = 200;
    foreach (array_slice($lines, 0, 3) as $l) { $y += (int)($size * 1.25); imagettftext($im, $size, 0, $pad, $y, $white, $font, $l); }
    if ($line !== '') imagettftext($im, 24, 0, $pad, min($H - 130, $y + 70), $mint, $font, $line);
    imagettftext($im, 22, 0, $pad, $H - 56, $green, $font, 'RUN ON CONSOLE');
    $site = 'runonconsole.com/can-i-run';
    $b = imagettfbbox(20, 0, $font, $site);
    imagettftext($im, 20, 0, $W - $pad - ($b[2] - $b[0]), $H - 56, $white, $font, $site);
    $dir = dirname($file);
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $data = '';
    // A 32-colour PNG: about 15 KB each (12,000+ games, so small for the disk), drawn only when a page is first opened.
    imagetruecolortopalette($im, false, 32);
    ob_start(); imagepng($im, null, 9); $data = (string)ob_get_clean();
    imagedestroy($im);
    $tmp = $file . '.roc-tmp';
    if (@file_put_contents($tmp, $data) === false || !@rename($tmp, $file)) { @unlink($tmp); return ''; }
    return $rel;
}

/**
 * The game's own picture for the page header (Deploy 84, owner's request): its Steam store header
 * (460x215), shown from Steam's own server and credited, never copied to this site. The share
 * picture (og:image) stays the site's own card.
 */
function rocGpSteamImg(int $appid): string {
    if ($appid <= 0 || $appid >= ROC_GP_OWN_FROM) return '';
    // Deploy 207: newer Steam pictures live at apps/ID/<code>/header.jpg (the plain address is 404 or an old picture).
    static $map = null;
    if ($map === null) { $map = json_decode((string)@file_get_contents(__DIR__ . '/roc-steam-img.json'), true); $map = is_array($map) ? $map : []; }
    $f = (string)($map[(string)$appid] ?? 'header.jpg');
    if (!preg_match('#^([0-9a-f]{20,}/)?header\.jpg$#', $f)) $f = 'header.jpg';
    return 'https://shared.akamai.steamstatic.com/store_item_assets/steam/apps/' . $appid . '/' . $f;
}

/** Steam pictures of the first 6 games of a list for a page's hero (as /can-i-run/). */
function rocGpWall(array $list): string {
    $w = '';
    $list = array_values(array_filter($list, function ($x) { return empty($x['own']); }));   // Deploy 200: no Steam picture
    foreach (array_slice($list, 0, 6) as $i => $wg) {
        $w .= '<a href="' . rocGpPath($wg) . '" title="Can I run ' . rocH($wg['name']) . '?"><img src="' . rocH(rocGpSteamImg((int)$wg['appid'])) . '" alt="' . rocH($wg['name']) . ' (Steam store picture)" width="460" height="215"'
            . ($i < 3 ? ' fetchpriority="high"' : ' loading="lazy"') . ' onerror="this.parentNode.style.display=\'none\'"></a>';
    }
    return $w === '' ? '' : '<div class="gp-wall">' . $w . '<small>Popular games on this list. Pictures: Steam store, © their publishers.</small></div>';
}

/** Links to every "What games can a <card> run?" page and the integrated graphics list. */
function rocGpCardNav(string $here = ''): string {
    $h = '<section class="gp-card"><h2>Games by graphics card</h2><div class="gp-sim">';
    if ($here !== ROC_GP_NOGPU) $h .= '<a href="' . ROC_GP_NOGPU . '"><strong>No graphics card</strong><span>Integrated graphics (Intel UHD / Iris Xe)</span></a>';
    if (function_exists('rocGpRamLinks')) $h .= rocGpRamLinks($here);   // Deploy 172
    if (defined('ROC_GP_VS_HUB') && $here !== ROC_GP_VS_HUB) $h .= '<a href="' . ROC_GP_VS_HUB . '"><strong>GPU comparisons</strong><span>Two cards, game by game</span></a>';   // Deploy 176
    if (defined('ROC_GP_FPS_CHECKER') && $here !== ROC_GP_FPS_CHECKER) $h .= '<a href="' . ROC_GP_FPS_CHECKER . '"><strong>FPS checker</strong><span>Your FPS on low, medium and high</span></a>';   // Deploy 224
    if (defined('ROC_GP_BOTTLENECK') && $here !== ROC_GP_BOTTLENECK) $h .= '<a href="' . ROC_GP_BOTTLENECK . '"><strong>Bottleneck calculator</strong><span>CPU or GPU: what holds games back</span></a>';   // Deploy 180
    if (defined('ROC_GP_RATE') && $here !== ROC_GP_RATE) $h .= '<a href="' . ROC_GP_RATE . '"><strong>Gaming PC score</strong><span>Your gaming PC score out of 100</span></a>';   // Deploy 191
    if (defined('ROC_GP_UPGRADE') && $here !== ROC_GP_UPGRADE) $h .= '<a href="' . ROC_GP_UPGRADE . '"><strong>PC upgrade planner</strong><span>What to upgrade first, step by step</span></a>';   // Deploy 190
    foreach (['pc-specs' => ['What are my PC specs?', 'See them in one click'], 'gpu-tier-list' => ['GPU tier list', 'Graphics cards by games they run'],
              'cpu-tier-list' => ['CPU tier list', 'Processors by games they run'], 'game-sizes' => ['PC game sizes', 'How many GB each game needs']] as $hs => $ht)   // Deploy 195
        if ($here !== '/can-i-run/' . $hs . '/') $h .= '<a href="/can-i-run/' . $hs . '/"><strong>' . $ht[0] . '</strong><span>' . $ht[1] . '</span></a>';
    foreach (ROC_GP_CARD_PAGES as $main => $same) {
        $p = rocGpCardPath($main);
        if ($p === $here) continue;
        $h .= '<a href="' . $p . '"><strong>' . rocH(rocGpCardShort($main)) . ' games</strong><span>' . rocH($same ? 'Also ' . implode(', ', array_map('rocGpCardShort', $same)) : 'What it runs') . '</span></a>';
    }
    return $h . '</div></section>';
}

function rocGpHead(string $title, string $desc, string $url, array $ld, string $robots = 'index, follow, max-image-preview:large', string $img = '', string $imgAlt = ''): string {
    // Share picture: the game's card, else the site picture (the SVG logo does not show on social sites).
    $img = ROC_PUBLIC_URL . ($img !== '' ? $img : '/uploads/site/home-hero.webp');
    $h  = '<title>' . rocH($title) . "</title>\n";
    $h .= '    <meta name="title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta name="description" content="' . rocH($desc) . "\" />\n";
    $h .= '    <meta name="robots" content="' . $robots . "\" />\n";
    $h .= '    <link rel="canonical" href="' . rocH($url) . "\" />\n";
    $h .= "    <meta property=\"og:type\" content=\"website\" />\n";
    $h .= '    <meta property="og:url" content="' . rocH($url) . "\" />\n";
    $h .= '    <meta property="og:title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta property="og:description" content="' . rocH($desc) . "\" />\n";
    $h .= "    <meta property=\"og:site_name\" content=\"Run On Console\" />\n";
    $h .= "    <meta property=\"og:locale\" content=\"en_US\" />\n";
    $h .= '    <meta property="og:image" content="' . rocH($img) . "\" />\n";
    if (strpos($img, '/uploads/og-games/') !== false) $h .= "    <meta property=\"og:image:type\" content=\"image/png\" />
    <meta property=\"og:image:width\" content=\"1200\" />
    <meta property=\"og:image:height\" content=\"630\" />
";
    $h .= '    <meta property="og:image:alt" content="' . rocH($imgAlt !== '' ? $imgAlt : $title) . "\" />\n";
    $h .= "    <meta name=\"twitter:card\" content=\"summary_large_image\" />\n";
    $h .= "    <meta name=\"twitter:site\" content=\"@RunOnConsole\" />\n";
    $h .= '    <meta name="twitter:title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta name="twitter:description" content="' . rocH($desc) . "\" />\n";
    $h .= '    <meta name="twitter:image" content="' . rocH($img) . "\" />\n";
    foreach ($ld as $node) $h .= rocJsonLd($node);
    return $h . rocGpStyles() . "    <script src=\"/roc-nav.js\" defer></script>\n  ";
}

function rocGpCrumbs(array $crumbs): array {
    return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(function ($c, $i) {
        return ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => ROC_PUBLIC_URL . $c[1]];
    }, $crumbs, array_keys($crumbs))];
}

function rocGpCrumbHtml(array $crumbs): string {
    $last = count($crumbs) - 1;
    return '<nav aria-label="Breadcrumb" class="text-xs text-slate-500 font-medium">' . implode(' <span aria-hidden="true">›</span> ', array_map(function ($c, $i) use ($last) {
        return $i === $last ? '<span class="text-slate-700">' . rocH($c[0]) . '</span>' : '<a href="' . rocH($c[1]) . '" class="hover:text-emerald-600">' . rocH($c[0]) . '</a>';
    }, $crumbs, array_keys($crumbs))) . '</nav>';
}

function rocGpStyles(): string {
    return "<style>"
        // The same hero as Home and About (Deploy 89): bright emerald with soft light glows.
        . ".gp-hero{position:relative;overflow:hidden;background:linear-gradient(135deg,#059669,#10b981 55%,#0d9488);color:#fff;border-radius:1.5rem;padding:1.6rem 1.4rem;border:1px solid rgba(16,185,129,.3);box-shadow:0 25px 50px -12px rgba(0,0,0,.25)}"
        . ".gp-hero:before,.gp-hero:after{content:'';position:absolute;width:20rem;height:20rem;border-radius:999px;filter:blur(64px);pointer-events:none}"
        . ".gp-hero:before{top:-5rem;left:-5rem;background:rgba(52,211,153,.25)}.gp-hero:after{bottom:-5rem;right:-5rem;background:rgba(45,212,191,.25)}"
        . ".gp-hero>*{position:relative;z-index:1}"
        . ".gp-hero h1{font-family:Outfit,Inter,sans-serif;font-weight:800;font-size:1.9rem;line-height:1.15;color:#fff}"
        . ".gp-hero p{color:#ecfdf5;font-size:.95rem;line-height:1.6;margin-top:.6rem;max-width:46rem}"
        . ".gp-tags{display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.9rem}.gp-tag{background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);border-radius:999px;padding:.2rem .7rem;font-size:.72rem;font-weight:700;color:#ecfdf5}"
        . ".gp-tag.w{background:#fff;color:#065f46;border-color:#fff}"
        . ".gp-card{background:#fff;border:1px solid #e2e8f0;border-radius:1.25rem;padding:1.2rem 1.25rem}"
        . ".gp-card h2{font-family:Outfit,Inter,sans-serif;font-weight:800;font-size:1.35rem;color:#0f172a;margin-bottom:.8rem}"
        . ".gp-card p{color:#475569;line-height:1.7;font-size:.95rem}.gp-card p+p{margin-top:.6rem}"
        . ".gp-table{width:100%;border-collapse:collapse;font-size:.9rem}.gp-table th,.gp-table td{border-top:1px solid #e2e8f0;padding:.65rem .6rem;text-align:left;vertical-align:top}"
        . ".gp-table thead th{border-top:0;background:#f1f5f9;font-family:Outfit,Inter,sans-serif;font-weight:800;color:#0f172a}.gp-table tbody th{color:#334155;font-weight:700;width:7.5rem}"
        . ".gp-table td{color:#1e293b}.gp-wrap{overflow-x:auto}"
        . ".gp-check{display:grid;gap:.7rem;grid-template-columns:1fr}.gp-check label{display:flex;flex-direction:column;gap:.3rem;font-size:.75rem;font-weight:800;color:#334155;text-transform:uppercase;letter-spacing:.04em}"
        . ".gp-check select{border:2px solid #e2e8f0;border-radius:.8rem;padding:.6rem .7rem;font-size:.9rem;font-weight:600;color:#0f172a;background:#f8fafc;text-transform:none;letter-spacing:0}"
        . ".gp-check select:focus{outline:none;border-color:#10b981;background:#fff}"
        . ".gp-res{margin-top:1rem;border-radius:1rem;padding:1rem 1.1rem;background:#f1f5f9;color:#334155;font-size:.92rem;line-height:1.6}.gp-res:empty{min-height:13.25rem}"
        . ".gp-bn-h{display:block;font-weight:800;margin-top:.35rem}.gp-bn{list-style:none;margin:.5rem 0 0;padding:0;display:grid;gap:.2rem;font-size:.86rem}.gp-bn li{padding-left:1.25rem;position:relative}.gp-bn li::before{position:absolute;left:0;font-weight:800}.gp-bn li.y::before{content:'\\2713'}.gp-bn li.n::before{content:'!';left:.25rem}.gp-bn li.x::before{content:'\\2717'}"
        . ".gp-best td,.gp-best th{vertical-align:top}.gp-best a.y{display:inline-block;margin-top:.3rem;font-weight:800;font-size:.8rem;color:#047857}"
        . ".gp-res b{font-family:Outfit,Inter,sans-serif;font-size:1.6rem;font-weight:800;display:block;line-height:1.1}"
        . ".gp-res.ok{background:#ecfdf5;color:#065f46}.gp-res.mid{background:#fefce8;color:#854d0e}.gp-res.low{background:#fff7ed;color:#9a3412}.gp-res.no{background:#fef2f2;color:#991b1b}"
        . ".gp-bar{height:.55rem;border-radius:999px;background:rgba(15,23,42,.08);margin:.5rem 0;overflow:hidden}.gp-bar i{display:block;height:100%;border-radius:999px;background:currentColor}"
        . ".gp-btns{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1rem}.gp-btn{display:inline-flex;align-items:center;gap:.3rem;font-weight:800;font-size:.82rem;padding:.6rem 1rem;border-radius:.8rem;text-decoration:none;cursor:pointer;font-family:inherit}"
        . ".gp-btn.p{background:#10b981;color:#052e2b}.gp-btn.p:hover{background:#34d399}.gp-btn.s{border:1px solid #cbd5e1;color:#334155;background:#fff}.gp-btn.s:hover{border-color:#10b981;color:#047857}"
        . ".gp-parts{display:grid;gap:.8rem;grid-template-columns:1fr}.gp-parts>div{border:1px solid #e2e8f0;border-radius:1rem;padding:.9rem 1rem;background:#f8fafc}"
        . ".gp-parts h3{font-family:Outfit,Inter,sans-serif;font-weight:800;color:#0f172a;font-size:1rem;margin-bottom:.4rem}.gp-parts ul{list-style:disc;padding-left:1.2rem;color:#334155;font-size:.9rem;line-height:1.7}"
        . ".gp-prod{display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(210px,1fr))}"
        . ".gp-builds{display:grid;gap:1rem;grid-template-columns:1fr}@media(min-width:760px){.gp-builds{grid-template-columns:1fr 1fr}}"
        . ".gp-build{border:2px solid #d1fae5;border-radius:1.1rem;padding:1rem;background:#f8fffb}.gp-build:last-child{border-color:#34d399}"
        . ".gp-build h3{font-family:Outfit,Inter,sans-serif;font-weight:800;font-size:1.05rem;color:#064e3b}.gp-build .d{font-size:.8rem;color:#64748b;margin:.15rem 0 .6rem}"
        . ".gp-build ul{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:.55rem}.gp-build li{display:flex;align-items:center;gap:.7rem;background:#fff;border:1px solid #e2e8f0;border-radius:.8rem;padding:.5rem .6rem}"
        . ".gp-build li img{width:56px;height:56px;object-fit:contain;border-radius:.5rem;flex:none}.gp-build li div{flex:1;min-width:0}"
        . ".gp-build .k{display:block;font-size:.66rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#059669}.gp-build .t{font-weight:700;font-size:.85rem;color:#0f172a;text-decoration:none}.gp-build .t:hover{color:#047857}"
        . ".gp-build .y{flex:none;background:#10b981;color:#052e2b;font-weight:800;font-size:.72rem;padding:.4rem .7rem;border-radius:.6rem;text-decoration:none}"
        . ".gp-link{background:none;border:0;padding:0;color:#047857;font-weight:800;text-decoration:underline;cursor:pointer;font:inherit}"
        . ".gp-p{border:1px solid #e2e8f0;border-radius:1.1rem;background:#fff;overflow:hidden;display:flex;flex-direction:column}"
        . ".gp-p img{width:100%;height:150px;object-fit:contain;background:#fff;padding:.6rem}.gp-p .b{padding:.9rem;display:flex;flex-direction:column;gap:.35rem;flex:1}"
        . ".gp-p .k{font-size:.65rem;font-weight:800;text-transform:uppercase;letter-spacing:.1em;color:#059669}"
        . ".gp-p a.t{font-family:Outfit,Inter,sans-serif;font-weight:800;color:#0f172a;line-height:1.3}.gp-p a.t:hover{color:#059669}.gp-p .d{font-size:.8rem;color:#64748b;line-height:1.5}"
        . ".gp-p .a{display:flex;flex-wrap:wrap;gap:.4rem;margin-top:auto;padding-top:.4rem}.gp-p .a a{font-size:.72rem;font-weight:800;padding:.45rem .7rem;border-radius:.7rem}"
        . ".gp-p .a .m{border:1px solid #cbd5e1;color:#334155}.gp-p .a .y{background:#f59e0b;color:#0f172a}.gp-p .a .y:hover{background:#d97706}"
        . ".gp-note{font-size:.72rem;color:#94a3b8;margin-top:.8rem}"
        . ".gp-deck{display:inline-block;font-weight:800;font-size:.75rem;padding:.2rem .6rem;border-radius:99px;margin-right:.3rem;vertical-align:1px}.gp-deck.ok{background:#dcfce7;color:#166534}.gp-deck.mid{background:#fef9c3;color:#854d0e}.gp-deck.no{background:#fee2e2;color:#991b1b}.gp-deck.low{background:#e2e8f0;color:#334155}"
        . ".gp-deck-list{list-style:none;padding:0;margin:.7rem 0 0;display:grid;gap:.35rem}.gp-deck-list li{padding-left:1.5rem;position:relative;color:#334155}.gp-deck-list li::before{position:absolute;left:0;font-weight:800}.gp-deck-list li.y::before{content:'\\2713';color:#16a34a}.gp-deck-list li.n::before{content:'!';color:#b45309;left:.35rem}.gp-deck-list li.x::before{content:'\\2717';color:#dc2626}.gp-deck-list li.i::before{content:'i';color:#0e7490;left:.35rem;font-style:italic}"
        . "html.roc-dark .gp-deck-list li{color:#cbd5e1}"
        . ".gp-faq details{border:1px solid #e2e8f0;border-radius:1rem;background:#fff;padding:.85rem 1.05rem}.gp-faq details+details{margin-top:.6rem}"
        . ".gp-faq summary{cursor:pointer;font-weight:800;font-family:Outfit,Inter,sans-serif;color:#0f172a}.gp-faq details[open]{border-color:#10b981;background:#f0fdf4}"
        . ".gp-faq .a{margin-top:.5rem;color:#334155;line-height:1.7;font-size:.93rem}"
        . ".gp-sim{display:grid;gap:.6rem;grid-template-columns:repeat(auto-fill,minmax(200px,1fr))}"
        . ".gp-sim a{display:flex;flex-direction:column;border:1px solid #e2e8f0;border-radius:.9rem;padding:.7rem .85rem;background:#fff;text-decoration:none}"
        . ".gp-sim a:hover{border-color:#10b981;background:#f0fdf4}.gp-sim strong{font-weight:800;color:#0f172a;font-size:.9rem;line-height:1.3}.gp-sim span{font-size:.72rem;color:#64748b;margin-top:.2rem}"
        . ".gp-src{font-size:.78rem;color:#64748b}.gp-src a{color:#047857;font-weight:700;text-decoration:underline}"
        . ".gp-search{width:100%;border:2px solid #e2e8f0;border-radius:1rem;padding:.8rem 1rem;font-size:1rem;font-weight:600;color:#0f172a;background:#fff}"
        . ".gp-search:focus{outline:none;border-color:#10b981}"
        . ".gp-az{display:flex;flex-wrap:wrap;gap:.3rem}.gp-az a{min-width:2rem;text-align:center;border:1px solid #e2e8f0;border-radius:.6rem;padding:.3rem .45rem;font-weight:800;font-size:.8rem;color:#334155;background:#fff}"
        . ".gp-az a:hover{border-color:#10b981;color:#047857}"
        . ".gp-up{margin-top:.8rem;border:1px solid #a7f3d0;background:#ecfdf5;border-radius:1rem;padding:.9rem 1rem}.gp-up .k{font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.04em;color:#047857}"
        . ".gp-vote{margin-top:.8rem;border:1px dashed #a7f3d0;border-radius:1rem;padding:.8rem 1rem;font-size:.9rem;display:flex;flex-wrap:wrap;gap:.5rem;align-items:center}.gp-vote[hidden]{display:none}"
        . ".gp-vote button{border:1px solid #6ee7b7;background:#fff;color:#065f46;border-radius:.7rem;padding:.4rem .75rem;font-weight:800;font-size:.82rem;cursor:pointer}.gp-vote button:disabled{opacity:.6}.gp-vote-msg{flex-basis:100%}"
        . ".gp-votes{margin-top:.8rem;font-size:.88rem;color:#334155}html.roc-dark .gp-votes{color:#cbd5e1}html.roc-dark .gp-vote button{background:#0b1220;color:#6ee7b7}"
        . ".gp-up .t{display:block;font-family:Outfit,Inter,sans-serif;font-weight:800;color:#0f172a;margin:.2rem 0 .3rem}.gp-up .w{display:block;font-size:.8rem;color:#475569;margin:0 0 .6rem}html.roc-dark .gp-up .w{color:#94a3b8}.gp-up .b{display:flex;flex-wrap:wrap;gap:.5rem}"
        . ".gp-up a{font-weight:800;font-size:.82rem;padding:.6rem .9rem;border-radius:.75rem;text-decoration:none}.gp-up a.y{background:#059669;color:#fff}.gp-up a.r{border:1px solid #6ee7b7;color:#065f46;background:#fff}"
        . "html.roc-dark .gp-up{background:#052e2b;border-color:#065f46}html.roc-dark .gp-up .t{color:#e2e8f0}html.roc-dark .gp-up a.r{background:#0b1220;color:#6ee7b7}"
        . ".gp-answer{margin-top:.5rem;font-size:1rem;line-height:1.55;color:#0f172a}.gp-hero .gp-answer{color:inherit}"   // Deploy 251
        . ".gp-qa{display:grid;gap:.45rem;margin-top:.6rem;font-size:.92rem;list-style:none;padding:0}.gp-qa li{padding-left:1.1rem;position:relative}.gp-qa li::before{content:\"\";position:absolute;left:0;top:.55em;width:.45rem;height:.45rem;border-radius:99px;background:#10b981}.gp-qa a{color:#047857;font-weight:700;text-decoration:underline}"
        . ".gp-list{columns:1;column-gap:1.5rem}.gp-list li{break-inside:avoid;padding:.22rem 0;font-size:.9rem}.gp-list a{color:#0f172a;font-weight:600}.gp-list a:hover{color:#047857;text-decoration:underline}"
        . ".gp-list small{color:#94a3b8;font-size:.72rem;margin-left:.3rem}.gp-azl{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:1px;background:#e2e8f0;border:1px solid #e2e8f0;border-radius:.9rem;overflow:hidden;font-size:.86rem;line-height:1.35;margin:.4rem 0 1.2rem}.gp-azl a{display:block;background:#fff;padding:.55rem .8rem;color:#0f172a;font-weight:600}.gp-azl a:hover{background:#ecfdf5;color:#047857}html.roc-dark .gp-azl{background:#1e293b;border-color:#1e293b}html.roc-dark .gp-azl a{color:#e2e8f0;background:#0b1220}html.roc-dark .gp-azl a:hover{background:#064e3b;color:#a7f3d0}.gp-letter{font-family:Outfit,Inter,sans-serif;font-weight:800;font-size:1.3rem;color:#047857;margin:1.2rem 0 .4rem;scroll-margin-top:90px}"
        . ".gp-hero.pic{display:grid;gap:1.2rem;align-items:center}.gp-pic{margin:0;border-radius:1rem;overflow:hidden;background:#022c22;box-shadow:0 18px 40px -18px rgba(0,0,0,.6);border:1px solid rgba(255,255,255,.15)}"
        . ".gp-pic img{display:block;width:100%;height:auto;aspect-ratio:460/215;object-fit:cover}.gp-pic figcaption{font-size:.62rem;color:#a7f3d0;padding:.3rem .6rem;background:rgba(2,44,34,.85)}"
        . ".gp-wall{display:grid;grid-template-columns:repeat(3,1fr);gap:.5rem}.gp-wall a{display:block;border-radius:.7rem;overflow:hidden;border:1px solid rgba(255,255,255,.15);transition:transform .25s}.gp-wall a:hover{transform:translateY(-3px)}"
        . ".gp-wall img{display:block;width:100%;height:auto;aspect-ratio:460/215;object-fit:cover;background:#022c22}.gp-wall small{grid-column:1/-1;font-size:.62rem;color:#a7f3d0}"
        . "@media(min-width:900px){.gp-hero.pic{grid-template-columns:minmax(0,1fr) 380px}}"
        . "@media(min-width:640px){.gp-hero{padding:2.2rem 2.2rem}.gp-hero h1{font-size:2.6rem}.gp-check{grid-template-columns:repeat(3,1fr)}.gp-parts{grid-template-columns:1fr 1fr}.gp-list{columns:2}}"
        . "@media(min-width:640px){.gp-res:empty{min-height:11.8rem}}"
        . "@media(min-width:1024px){.gp-list{columns:3}}"
        . "</style>\n";
}

[$headTop, $bodyToMain, $mainOpen, , $afterMain] = rocTemplate($ROOT, 'blog-post.html');
if (defined('ROC_GP_AS_LIB')) return;   // Deploy 177: game-i18n.php uses the data and functions, then draws its own page

/* ------------------------------------------- Steam Deck games (Deploy 157) */
if ($slug === 'steam-deck') {
    require_once $ROOT . '/api/v1/steam-deck-page.php';
    rocGpDeckPage($ROOT, $games, max($updated, (int)(rocDeckLoad($ROOT)['updated'] ?? 0)), $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}

/* --------------------------------- which games can my PC run (Deploy 156) */
if ($slug === 'my-pc') {
    require_once $ROOT . '/api/v1/mypc-lib.php';
    if (isset($_GET['data'])) rocGpMyPcData($rated);
    rocGpMyPc($ROOT, $rated, $updated, $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}

/* --------- PC specs, GPU / CPU tier lists, game sizes (Deploy 195); a mistake there must not break the game pages */
if (in_array($slug, ['pc-specs', 'gpu-tier-list', 'cpu-tier-list', 'game-sizes'], true)) {
    try {
        require_once $ROOT . '/api/v1/hardware-lib.php';
        rocHwShow($slug, [$rated, $updated, $headTop, $bodyToMain, $mainOpen, $afterMain]);
    } catch (\Throwable $e) {
        error_log('hardware-lib.php: ' . $e->getMessage() . ' line ' . $e->getLine());
        if (!headers_sent()) rocNotFound($ROOT);
    }
    exit;
}

/* ------------------------------------------ bottleneck calculator (Deploy 180) */
if ($slug === 'rate-my-pc') {   // Deploy 191
    rocGpRateMyPc($ROOT, $rated, $updated, $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}
if ($slug === 'upgrade-planner') {   // Deploy 190
    rocGpUpgradePlanner($ROOT, $pdo, $rated, $updated, $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}
if ($slug === 'fps-checker') {   // Deploy 224
    rocGpFpsChecker($ROOT, $pdo, $rated, $updated, $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}
if ($slug === 'bottleneck-calculator') {
    rocGpBottleneck($ROOT, $rated, $updated, $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}

/* ------------------------------------ graphics card comparisons (Deploy 176) */
if ($slug === 'gpu-compare') {
    rocGpVsHub($ROOT, $rated, $updated, $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}
if (($vs = rocGpVsBySlug($slug)) !== null) {
    if (!$vs[1]) { header('Location: ' . ROC_PUBLIC_URL . rocGpVsPath($vs[0]), true, 301); exit; }
    rocGpVsPage($ROOT, $pdo, $rated, $vs[0], $updated, $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}

/* -------------------------------------------- upcoming games (Deploy 174) */
if ($slug === 'upcoming') {
    rocGpUpcomingPage($ROOT, $games, $updated, $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}

/* ------------------------------------------- RAM pages (Deploy 172) */
if (rocGpRamSlug($slug)) {
    rocGpRamPage($ROOT, $rated, rocGpRamSlug($slug), $updated, $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}

/* --------------------------------------------- FPS reports (Deploy 169) */
if ($slug === 'fps-reports') {
    require_once $ROOT . '/api/v1/fps-lib.php';
    rocFpsPage($ROOT, $pdo, $games, $updated, $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}

/* ------------------------------------- requirements report (Deploy 154) */
if ($slug === 'report-2026') {
    require_once $ROOT . '/api/v1/report-lib.php';
    rocGpReport($ROOT, $rated, $updated, $headTop, $bodyToMain, $mainOpen, $afterMain);
    exit;
}

/* --------------------------------------------- without a graphics card */
// Owner, 2026-10-29 (Deploy 135): Search Console shows "can i run <game> without graphics card", "can <game> run on
// integrated graphics" and "games that i can run" on many game pages. One page lists every game a laptop with
// integrated graphics plays, with the same rules as the checker and the game pages' laptop answer (70%+ = medium
// to high settings, 41-69% = low settings), and every game page links to it.
if ($slug === 'without-graphics-card') {
    $gpus = rocGpRefs('gpu'); $cpus = rocGpRefs('cpu');
    $good = []; $low = [];
    foreach ($rated as $g) {   // Deploy 248: not the games without requirements (they read as integrated graphics before)
        $p = (int)rocAgentCheck($g, $gpus['Intel UHD / Iris Xe (integrated)'], $cpus['Intel Core i5-8400'], 8.0)['percent'];
        if ($p >= 70) $good[] = [$g, $p]; elseif ($p > 40) $low[] = [$g, $p];
    }
    $n = count($good) + count($low);
    $url = ROC_PUBLIC_URL . ROC_GP_NOGPU;
    $crumbs = [['Home', '/'], ['Can I run it?', '/can-i-run/'], ['Without a graphics card', ROC_GP_NOGPU]];
    $title = 'Games That Run Without a Graphics Card: ' . number_format($n) . ' PC Games';
    $desc = number_format($n) . ' PC games that run without a graphics card, on the integrated graphics of most laptops and office PCs (Intel UHD, Iris Xe), from Steam requirements.';
    if (mb_strlen($desc) > 155) $desc = mb_substr($desc, 0, 152) . '…';
    $laptopGuide = '/guides/gaming-laptop-performance-tips-power-cooling-settings-guide/';
    $faqs = [
        ['Can you play games without a graphics card?', 'Yes. Most laptop and many desktop processors have graphics built in (integrated graphics), and the ' . number_format($n) . ' games on this page run on it. '
            . 'Intel processors whose name ends in F, and many older AMD Ryzen desktop processors, have no built-in graphics and need a graphics card to show anything.'],
        ['Which integrated graphics are best for gaming?', 'Newer is much faster. Intel Iris Xe and the Arc graphics of recent Core Ultra laptops, and AMD Radeon 680M and 780M in recent Ryzen laptops, run games far better than older Intel UHD graphics. This list uses the Intel UHD / Iris Xe level of our checker: on older Intel UHD graphics expect lower settings, on faster integrated graphics better ones.'],
        ['How can I make games run better on integrated graphics?', 'Plug the laptop in and choose the best performance power mode, use two RAM sticks (dual channel, which matters a lot for integrated graphics), play at 720p or 900p, turn on FSR when the game has it and update the graphics driver.'],
        ['Is 8 GB of RAM enough for gaming on integrated graphics?', 'For the lighter games here, yes. Integrated graphics borrow part of the RAM as video memory, so 16 GB in two sticks gives newer games more room and more speed.'],
    ];
    $top = array_slice($good, 0, 30);
    $ld = [rocGpCrumbs($crumbs), ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => 'Games that run without a graphics card', 'url' => $url, 'description' => $desc,
        'isPartOf' => ['@type' => 'WebSite', 'name' => 'Run On Console', 'url' => ROC_PUBLIC_URL . '/'],
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => $n, 'itemListElement' => array_map(function ($x, $i) {
            return ['@type' => 'ListItem', 'position' => $i + 1, 'url' => ROC_PUBLIC_URL . rocGpPath($x[0]), 'name' => $x[0]['name']];
        }, $top, array_keys($top))]],
        ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) {
            return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]];
        }, $faqs)]];
    $og = rocGpOgCard($ROOT, '_no-gpu', 'Games that run without a graphics card', number_format($n) . ' PC games for integrated graphics', $updated);
    if ($og !== '') $ld[1]['primaryImageOfPage'] = ['@type' => 'ImageObject', 'url' => ROC_PUBLIC_URL . $og, 'width' => 1200, 'height' => 630];
    $h = rocGpHead($title, $desc, $url, $ld, 'index, follow, max-image-preview:large', $og, 'Games that run without a graphics card on Run On Console');

    $item = function ($x) { return '<li data-n="' . rocH(strtolower($x[0]['name'])) . '"><a href="' . rocGpPath($x[0]) . '">' . rocH($x[0]['name']) . '</a><small>' . (int)$x[0]['y'] . ' · ' . $x[1] . '%</small></li>'; };
    if (isset($_GET['list'])) rocGpListJson(['good' => implode('', array_map($item, $good)), 'low' => implode('', array_map($item, $low))]);
    $game = function ($x) { return $x[0]; };
    $goodTop = rocGpTop($good, 200, $game); $lowTop = rocGpTop($low, 100, $game);   // Deploy 214
    $m  = $mainOpen . '<div class="max-w-6xl mx-auto py-6 space-y-6">' . rocGpCrumbHtml($crumbs);
    $wall = rocGpWall(array_column($good, 0));
    $m .= '<header class="gp-hero' . ($wall !== '' ? ' pic' : '') . '"><div><h1>Games that run without a graphics card</h1>'
        . '<p>' . number_format($n) . ' PC games that play on integrated graphics, the graphics built into the processor of most laptops and office PCs. '
        . 'Each game is checked with its official Steam requirements against a laptop with Intel UHD / Iris Xe graphics, a Core i5-8400 class processor and 8 GB of RAM, '
        . 'with the same rules as our checker. Open a game to see its full requirements and check your own PC.</p>'
        . '<div class="gp-btns"><a class="gp-btn p" href="/compatibility/">Check my PC &rarr;</a><a class="gp-btn s" href="/can-i-run/">All ' . number_format(count($games)) . ' games</a></div></div>' . $wall . '</header>';
    $m .= '<section class="gp-card"><label for="gp-q" class="sr-only">Search a game</label>'
        . '<input id="gp-q" class="gp-search" type="search" placeholder="Search these ' . number_format($n) . ' games…" autocomplete="off">'
        . '<p id="gp-none" class="gp-src" style="display:none;margin-top:.6rem">Not on this list: it probably needs a graphics card. Search it on <a href="/can-i-run/">all games</a>.</p></section>';
    $m .= '<section class="gp-card gp-nogpu"><h2>Plays well on integrated graphics (' . number_format(count($good)) . ' games)</h2>'
        . '<p class="gp-src">Medium to high settings in our checker (70% or more), popular ones first.</p><ul class="gp-list" data-list="good" style="margin-top:.6rem">' . implode('', array_map($item, $goodTop)) . '</ul>' . rocGpMoreBtn(count($goodTop), count($good)) . '</section>';
    $m .= rocAdUnit('list');
    if ($low) $m .= '<section class="gp-card gp-nogpu"><h2>Playable on low settings (' . number_format(count($low)) . ' games)</h2>'
        . '<p class="gp-src">Low settings only (41 to 69% in our checker): fine at 720p, better with faster integrated graphics or 16 GB of RAM.</p><ul class="gp-list" data-list="low" style="margin-top:.6rem">' . implode('', array_map($item, $lowTop)) . '</ul>' . rocGpMoreBtn(count($lowTop), count($low)) . '</section>';
    $m .= '<section class="gp-card gp-faq"><h2>Gaming without a graphics card: questions</h2>';
    foreach ($faqs as $i => $f) $m .= '<details' . ($i === 0 ? ' open' : '') . '><summary>' . rocH($f[0]) . '</summary><div class="a">' . rocH($f[1]) . '</div></details>';
    $m .= '</section>';
    $m .= '<section class="gp-card"><h2>More for laptop players</h2><div class="gp-sim">'
        . '<a href="' . $laptopGuide . '"><strong>Laptop gaming performance</strong><span>Power, cooling and settings, step by step</span></a>'
        . '<a href="/compatibility/"><strong>Full PC check</strong><span>Your exact graphics, processor and RAM</span></a>'
        . '<a href="/can-i-run/"><strong>All PC games</strong><span>' . number_format(count($games)) . ' games with their requirements</span></a></div></section>';
    $m .= rocGpCardNav(ROC_GP_NOGPU);
    $m .= '<p class="gp-src">Requirements: the official <a href="https://store.steampowered.com/" target="_blank" rel="noopener">Steam store</a> page of each game, updated ' . gmdate('F Y', $updated) . '.</p>';
    $m .= '</div>';
    $m .= rocGpListJs(ROC_GP_NOGPU);
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $updated);
}

/* ------------------------------------------- what games a card runs */
// Owner, 2026-10-29 (Deploy 136): Search Console shows "can rtx2050 run witcher 3", "can ... gtx 750 1gb ... run bo3":
// one page per card class with every game sorted by how it runs with that card. Only the graphics card counts (the
// checker with no processor or RAM given), so a game is not "too heavy" for an RTX 3060 because of an old processor.
$cardMain = $slug !== '' ? rocGpCardBySlug($slug) : null;
if ($cardMain !== null) {
    $gpus = rocGpRefs('gpu');
    $score = (float)$gpus[$cardMain];
    $cs = rocGpCardShort($cardMain);
    $a = preg_match('/^(?:RX|RTX|Arc|8)/', $cs) ? 'an' : 'a';
    $same = array_map('rocGpCardShort', ROC_GP_CARD_PAGES[$cardMain]);
    $tiers = ['high' => [], 'mid' => [], 'low' => [], 'no' => []];
    // The card against the game's minimum and recommended graphics card: below the minimum, at least 75% of the
    // recommended (medium to high), the recommended or more (high); in between, low settings.
    foreach ($rated as $g) {   // Deploy 248
        $gm = (float)($g['req']['min']['gpu'] ?? 0); $gr = max($gm, (float)($g['req']['rec']['gpu'] ?? $gm));
        $t = $gm > 0 && $score < $gm ? 'no' : ($gr <= 0 || $score >= $gr ? (empty($g['req']['nr']) || $score >= $gm + 2 ? 'high' : 'mid') : ($score >= 0.75 * $gr ? 'mid' : 'low'));   // nr: Deploy 155
        $tiers[$t][] = [$g, $t];
    }
    $runs = count($tiers['high']) + count($tiers['mid']) + count($tiers['low']);
    $path = rocGpCardPath($cardMain);
    $url = ROC_PUBLIC_URL . $path;
    $crumbs = [['Home', '/'], ['Can I run it?', '/can-i-run/'], [$cs . ' games', $path]];
    $title = 'What Games Can ' . $a . ' ' . $cs . ' Run? ' . number_format($runs) . ' PC Games';
    $desc = 'The PC games ' . $a . ' ' . $cs . ' graphics card runs: ' . number_format(count($tiers['high'])) . ' on high settings, ' . number_format(count($tiers['mid'])) . ' on medium and '
        . number_format(count($tiers['low'])) . ' on low, from official Steam requirements.';
    if (mb_strlen($desc) > 155) $desc = mb_substr($desc, 0, 152) . '…';
    $names = function (array $xs, int $n) { $l = array_map(function ($x) { return $x[0]['name']; }, array_slice($xs, 0, $n)); return count($l) > 1 ? implode(', ', array_slice($l, 0, -1)) . ' and ' . end($l) : ($l[0] ?? ''); };

    // FAQ: the counts, the popular games it struggles with (the searches are "can <card> run <game>"), the upgrade.
    $faqs = [['What games can ' . $a . ' ' . $cs . ' run?', number_format($runs) . ' of the ' . number_format(count($games)) . ' PC games on Run On Console: ' . number_format(count($tiers['high'])) . ' on high settings'
        . ($tiers['high'] ? ' (such as ' . $names($tiers['high'], 5) . ')' : '') . ', ' . number_format(count($tiers['mid'])) . ' on medium to high and ' . number_format(count($tiers['low'])) . ' on low settings.']];
    $hard = array_slice(array_merge($tiers['no'], $tiers['low'], $tiers['mid']), 0, 3);
    foreach ($hard as [$hg, $ht]) {
        $faqs[] = ['Can ' . $a . ' ' . $cs . ' run ' . $hg['name'] . '?', ['no' => 'Not well: the ' . $cs . ' is below the minimum graphics card of ' . $hg['name'] . '.',
            'low' => 'Yes, on low settings: the ' . $cs . ' reaches the minimum graphics card of ' . $hg['name'] . ' but not the recommended one.',
            'mid' => 'Yes, on medium to high settings: the ' . $cs . ' is a little below the recommended graphics card of ' . $hg['name'] . '.'][$ht]
            . ' Your processor and RAM need to meet the game too: open the game page for all its requirements.'];
    }
    $up = rocGpPartsFor('gpu', $score + 1.5, 3, true);
    if ($up) $faqs[] = ['What is a good upgrade from the ' . $cs . '?', 'For more games on high settings, ' . (preg_match('/^(?:RX|RTX|Arc)/', rocGpCardShort($up[0])) ? 'an ' : 'a ') . implode(', ', array_map('rocGpCardShort', $up)) . ' class card is a good step up; each of these is still sold new.'];
    if ($same) $faqs[] = ['Is the ' . implode(' or ', array_slice($same, 0, 2)) . ' the same as the ' . $cs . ' for games?', 'Close enough: ' . implode(', ', $same) . ' are in the same speed class as the ' . $cs . ' in our checker, so this list is for them too. Laptop versions of a card are usually a little slower.'];

    $top = rocGpTop(array_merge($tiers['high'], $tiers['mid']), 30, function ($x) { return $x[0]; });   // Deploy 251: pages in Google only
    $ld = [rocGpCrumbs($crumbs), ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => 'What games can ' . $a . ' ' . $cs . ' run?', 'url' => $url, 'description' => $desc,
        'dateModified' => gmdate('c', $updated),   // Deploy 251: the date of the game list the page is drawn from
        'isPartOf' => ['@type' => 'WebSite', 'name' => 'Run On Console', 'url' => ROC_PUBLIC_URL . '/'],
        'about' => ['@type' => 'Thing', 'name' => $cardMain, 'description' => (defined('ROC_GP_CARD_FACTS') && isset(ROC_GP_CARD_FACTS[$cardMain])) ? ROC_GP_CARD_FACTS[$cardMain][0] . ' graphics card released in ' . ROC_GP_CARD_FACTS[$cardMain][1] . ', ' . ROC_GP_CARD_FACTS[$cardMain][3] . ' of video memory, ' . ROC_GP_CARD_FACTS[$cardMain][4] . ' power limit' : 'Graphics card'],   // Deploy 241: the checked facts   // Deploy 139: a Product needs offers or a review in Google, a Thing does not
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => $runs, 'itemListElement' => array_map(function ($x, $i) {
            return ['@type' => 'ListItem', 'position' => $i + 1, 'url' => ROC_PUBLIC_URL . rocGpPath($x[0]), 'name' => $x[0]['name']];
        }, $top, array_keys($top))]],
        ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) {
            return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]];
        }, $faqs)]];
    $og = rocGpOgCard($ROOT, '_card-' . $slug, 'What games can ' . $a . ' ' . $cs . ' run?', number_format($runs) . ' PC games: ' . number_format(count($tiers['high'])) . ' on high settings', $updated);
    if ($og !== '') $ld[1]['primaryImageOfPage'] = ['@type' => 'ImageObject', 'url' => ROC_PUBLIC_URL . $og, 'width' => 1200, 'height' => 630];
    $h = rocGpHead($title, $desc, $url, $ld, 'index, follow, max-image-preview:large', $og, 'What games can ' . $a . ' ' . $cs . ' run? on Run On Console');

    $item = function ($x) { return '<li data-n="' . rocH(strtolower($x[0]['name'])) . '"><a href="' . rocGpPath($x[0]) . '">' . rocH($x[0]['name']) . '</a><small>' . (int)$x[0]['y'] . '</small></li>'; };
    // Deploy 251 (audit of 1 January 2027): the page had about 1,000 links, 69% of them to noindex pages. Each list now
    // shows up to 100 popular games that are in Google; "Show all" and the search load the whole list (?list=1).
    if (isset($_GET['list'])) rocGpListJson(['high' => implode('', array_map($item, $tiers['high'])), 'medium' => implode('', array_map($item, $tiers['mid'])),
        'low' => implode('', array_map($item, $tiers['low'])), 'too-heavy' => implode('', array_map($item, $tiers['no']))]);
    $CAP = 100;
    $list = function (string $id, string $h2, string $note, array $xs) use ($item, $CAP) {
        if (!$xs) return '';
        $shown = rocGpTop($xs, $CAP, function ($x) { return $x[0]; });
        return '<section class="gp-card gp-nogpu" id="' . $id . '"><h2>' . $h2 . ' (' . number_format(count($xs)) . (count($xs) === 1 ? ' game' : ' games') . ')</h2><p class="gp-src">' . $note
            . (count($xs) > count($shown) ? ' The most searched ones are listed; press "Show all" or search for any other.' : '') . '</p>'
            . '<ul class="gp-list" data-list="' . $id . '" style="margin-top:.6rem">' . implode('', array_map($item, $shown)) . '</ul>' . rocGpMoreBtn(count($shown), count($xs)) . '</section>';
    };
    $m  = $mainOpen . '<div class="max-w-6xl mx-auto py-6 space-y-6">' . rocGpCrumbHtml($crumbs);
    $wall = rocGpWall(array_column(array_merge($tiers['high'], $tiers['mid']), 0));
    $m .= '<header class="gp-hero' . ($wall !== '' ? ' pic' : '') . '"><div><h1>What games can ' . $a . ' ' . rocH($cs) . ' run?</h1>'
        // Deploy 251 (audit: AI citability 53/100): a short, direct answer first, then how it is worked out.
        . '<p class="gp-answer"><b>' . ($runs > 0 ? 'Yes.' : 'Very few.') . '</b> ' . number_format($runs) . ' of ' . number_format(count($games)) . ' PC games run on ' . $a . ' ' . rocH($cs) . ': ' . number_format(count($tiers['high'])) . ' on high settings, '
        . number_format(count($tiers['mid'])) . ' on medium to high and ' . number_format(count($tiers['low'])) . ' on low settings. ' . number_format(count($tiers['no'])) . ' need a faster card.</p>'
        . '<p>The official minimum and recommended graphics cards of each game on Steam are compared with the ' . rocH($cs) . ' '
        . 'in our card table (not measured FPS). Your processor and RAM need to meet the game too: open a game or check your whole PC.'
        . ($same ? ' The ' . rocH(implode(', ', $same)) . ' ' . (count($same) > 1 ? 'are' : 'is') . ' in the same speed class, so this list is for ' . (count($same) > 1 ? 'them' : 'it') . ' too.' : '') . '</p>'
        . '<p class="gp-src">Updated <time datetime="' . gmdate('Y-m-d', $updated) . '">' . gmdate('j F Y', $updated) . '</time>. Sources: the official Steam requirements of each game and the TechPowerUp GPU database.</p>'
        . '<div class="gp-btns"><a class="gp-btn p" href="/compatibility/">Check my PC &rarr;</a></div></div>' . $wall . '</header>';
    // Deploy 241: checked facts about the card itself.
    if (defined('ROC_GP_CARD_FACTS') && isset(ROC_GP_CARD_FACTS[$cardMain])) {
        [$fMk, $fLaunch, $fPrice, $fMem, $fPow, $fNote] = ROC_GP_CARD_FACTS[$cardMain];
        $m .= '<section class="gp-card" aria-label="About the card"><h2>About the ' . rocH($cardMain) . '</h2>'
            . '<p>' . rocH($fMk) . ' released the ' . rocH($cs) . ' in ' . rocH($fLaunch) . ' at a launch price of ' . rocH($fPrice) . ', with ' . rocH($fMem) . ' of video memory and a ' . rocH($fPow) . ' power limit. ' . rocH($fNote) . '</p>'
            . '<p class="gp-src">Specs: <a href="https://www.techpowerup.com/gpu-specs/" target="_blank" rel="noopener">TechPowerUp GPU database</a>. Speed classes from TechPowerUp relative performance, checked December 2026.</p></section>';
    }
    $m .= '<section class="gp-card"><label for="gp-q" class="sr-only">Search a game</label>'
        . '<input id="gp-q" class="gp-search" type="search" placeholder="Search the games on this page…" autocomplete="off">'
        . '<p id="gp-none" class="gp-src" style="display:none;margin-top:.6rem">Not on this page. Search it on <a href="/can-i-run/">all games</a>.</p></section>';
    $m .= $list('high', 'High settings', 'The ' . rocH($cs) . ' meets the recommended graphics card, most popular first.', $tiers['high']);
    $m .= $list('medium', 'Medium to high settings', 'A little below the recommended graphics card.', $tiers['mid']);
    $m .= rocAdUnit('list');
    $m .= $list('low', 'Low settings only', 'Reaches the minimum graphics card, not the recommended: playable with low settings or a lower resolution.', $tiers['low']);
    $m .= $list('too-heavy', 'Too heavy for the ' . rocH($cs), 'Below the minimum graphics card: these need a faster card.', $tiers['no']);
    // Deploy 176: the comparisons with this card and its class.
    $vsHere = '';
    foreach (rocGpVsPairs() as $vp) if (array_intersect($vp, array_merge([$cardMain], ROC_GP_CARD_PAGES[$cardMain]))) $vsHere .= '<a href="' . rocGpVsPath($vp) . '"><strong>' . rocH(rocGpCardShort($vp[0]) . ' vs ' . rocGpCardShort($vp[1])) . '</strong><span>Which runs more games?</span></a>';
    if ($vsHere !== '') $m .= '<section class="gp-card"><h2>Compare the ' . rocH($cs) . '</h2><div class="gp-sim">' . $vsHere . '</div></section>';
    if (false) {   // Deploy 220: no product pages any more
        $prods = rocGpProducts($pdo, 'gpu', $score + 1.5, 4);
        if ($prods) $m .= '<section class="gp-card"><h2>Faster graphics cards in our guides</h2><div class="gp-sim">'
            . implode('', array_map(function ($pr) { return '<a href="/products/' . rocH($pr['slug']) . '/"><strong>' . rocH($pr['title']) . '</strong><span>' . rocH(mb_substr(strip_tags((string)($pr['best_for'] ?: $pr['short_desc'] ?: 'Our review')), 0, 90)) . '</span></a>'; }, $prods))
            . '</div></section>';
    }
    $m .= '<section class="gp-card gp-faq"><h2>' . rocH($cs) . ' games: questions</h2>';
    foreach ($faqs as $i => $f) $m .= '<details' . ($i === 0 ? ' open' : '') . '><summary>' . rocH($f[0]) . '</summary><div class="a">' . rocH($f[1]) . '</div></details>';
    $m .= '</section>';
    $m .= rocGpCardNav($path);
    $m .= '<p class="gp-src">Requirements: the official <a href="https://store.steampowered.com/" target="_blank" rel="noopener">Steam store</a> page of each game, updated ' . gmdate('F Y', $updated) . '. Laptop versions of a graphics card are usually a little slower.</p>';
    $m .= '</div>';
    $m .= rocGpListJs($path);   // Deploy 251: searches the whole list, not only the games shown
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $updated);
}

/* ------------------------------------------------------------ the list */
if ($slug === '' && isset($_GET['json'])) {
    // Every game page for the header search box (/can-i-run/?json=1, Deploy 89): name, genre, year, address.
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    header('X-Robots-Tag: noindex');
    echo json_encode(array_values(array_map(function ($g) { return ['t' => $g['name'], 'g' => (string)($g['g'] ?? ''), 'e' => (string)(int)($g['y'] ?? 0), 'u' => rocGpPath($g)]; }, $games)),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if ($slug === '') {
    $n = count($games);
    $url = ROC_PUBLIC_URL . '/can-i-run/';
    $crumbs = [['Home', '/'], ['Can I run it?', '/can-i-run/']];
    $title = 'Can I Run It? Requirements for ' . number_format($n) . ' PC Games | ROC';
    $desc = 'Official minimum and recommended PC requirements for ' . number_format($n) . ' popular games, with a free check for your graphics card, processor and RAM.';
    $ld = [rocGpCrumbs($crumbs), ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => 'Can I run it? PC game system requirements', 'url' => $url, 'description' => $desc,
        'isPartOf' => ['@type' => 'WebSite', 'name' => 'Run On Console', 'url' => ROC_PUBLIC_URL . '/'],
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => $n, 'itemListElement' => array_map(function ($g, $i) {
            return ['@type' => 'ListItem', 'position' => $i + 1, 'url' => ROC_PUBLIC_URL . rocGpPath($g), 'name' => $g['name']];
        }, array_slice(array_values($games), 0, 30), range(0, min(29, $n - 1)))]]];
    // Deploy 251 (audit: the hub sat at position 26 with 0.10% CTR): the questions people ask before they pick a game,
    // each answered from how the site works (no FPS is measured, the requirements are Steam's).
    $hubFaq = [
        ['How do I know if my PC can run a game?', 'Open the game\'s page and compare your graphics card, processor and RAM with its minimum and recommended requirements, or pick your parts in the check on that page. On Windows, press Win + R and type dxdiag to see your parts.'],
        ['Where do the requirements come from?', 'From the official Steam store page of each game. The list was last updated in ' . gmdate('F Y', $updated) . '. When Steam has not announced a part yet, the page says so and gives no score.'],
        ['Do you measure FPS?', 'No. We compare your parts with the official requirements of each game; we do not run the games, so the pages show no FPS numbers we did not measure.'],
        ['Can I play without a graphics card?', 'Many lighter games run on integrated graphics such as Intel UHD or Iris Xe. The list of games without a graphics card shows them, with the same rules as the checker.'],
        ['What games can my graphics card run?', 'Each graphics card page, for example the GTX 1650 page, lists the games it runs on high, medium and low settings and the ones that are too heavy for it.'],
    ];
    $ld[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) {
        return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]];
    }, $hubFaq)];
    $og = rocGpOgCard($ROOT, '_all', 'System requirements for ' . number_format($n) . ' PC games', 'Free check for your graphics card, processor and RAM', $updated);
    $h = rocGpHead($title, $desc, $url, $ld, 'index, follow, max-image-preview:large', $og, 'Can I run it? PC game system requirements on Run On Console');

    $byLetter = [];
    $sorted = array_values($games);
    usort($sorted, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
    foreach ($sorted as $g) {
        $l = strtoupper(substr($g['slug'], 0, 1));
        $byLetter[preg_match('/^[A-Z]$/', $l) ? $l : '#'][] = $g;
    }
    ksort($byLetter);
    if (isset($byLetter['#'])) { $num = $byLetter['#']; unset($byLetter['#']); $byLetter = ['#' => $num] + $byLetter; }
    $item = function ($g) { return '<li data-n="' . rocH(strtolower($g['name'])) . '"><a href="' . rocGpPath($g) . '">' . rocH($g['name']) . '</a><small>' . (int)$g['y'] . '</small></li>'; };

    $m  = $mainOpen . '<div class="max-w-6xl mx-auto py-6 space-y-6">' . rocGpCrumbHtml($crumbs);
    $wall = '';
    foreach (array_slice(array_values(array_filter($games, function ($x) { return empty($x['own']); })), 0, 6) as $i => $wg) {
        $wall .= '<a href="' . rocGpPath($wg) . '" title="Can I run ' . rocH($wg['name']) . '?"><img src="' . rocH(rocGpSteamImg((int)$wg['appid'])) . '" alt="' . rocH($wg['name']) . ' (Steam store picture)" width="460" height="215"'
            . ($i < 3 ? ' fetchpriority="high"' : '') . ' onerror="this.parentNode.style.display=\'none\'"></a>';
    }
    $m .= '<header class="gp-hero pic"><div><h1>Can I run it? ' . number_format($n) . ' PC games</h1>'
        . '<p>Pick a game to see its official minimum and recommended requirements from Steam, which graphics cards and processors run it, '
        . 'and check your own PC in a few seconds. The full checker also covers consoles, handhelds and phones.</p>'
        . '<div class="gp-btns"><a class="gp-btn p" href="/compatibility/">Open the full checker &rarr;</a><a class="gp-btn s" href="' . ROC_GP_NOGPU . '">Games without a graphics card</a>'
        . '<a class="gp-btn s" href="/what-games-can-my-pc-run/">Which games can my PC run?</a><a class="gp-btn s" href="' . ROC_DECK_PAGE . '">Steam Deck games</a><a class="gp-btn s" href="/bottleneck-calculator/">Bottleneck calculator</a><a class="gp-btn s" href="/pc-upgrade-planner/">Upgrade planner</a><a class="gp-btn s" href="/gaming-pc-score/">Gaming PC score</a><a class="gp-btn s" href="/upcoming-pc-games/">Upcoming games</a><a class="gp-btn s" href="/fps-reports/">FPS reports</a><a class="gp-btn s" href="/pc-game-requirements-report-2026/">Requirements report ' . date('Y') . '</a></div></div>'
        . '<div class="gp-wall">' . $wall . '<small>Most popular games. Pictures: Steam store, © their publishers.</small></div></header>';
    $m .= '<section class="gp-card"><label for="gp-q" class="sr-only">Search a game</label>'
        . '<input id="gp-q" class="gp-search" type="search" placeholder="Search ' . number_format($n) . ' games, e.g. GTA, Elden Ring, Valorant…" autocomplete="off">'
        . '<p id="gp-none" class="gp-src" style="display:none;margin-top:.6rem">No game found. Try another name, or ask ROC in the chat.</p></section>';
    // Deploy 251: how the check works, in three steps, before the lists.
    $m .= '<section class="gp-card" id="how"><h2>How the check works</h2><ol class="gp-qa" style="list-style:decimal;padding-left:1.2rem">'
        . '<li><b>Find the game</b> in the search above or in the lists below.</li>'
        . '<li><b>Read its requirements:</b> the minimum and recommended processor, graphics card, RAM and storage from its Steam page.</li>'
        . '<li><b>Check your PC:</b> pick your graphics card, processor and RAM on the game page to see if it runs on low, medium or high settings, and which part to upgrade first.</li>'
        . '</ol><p class="gp-src" style="margin-top:.6rem"><a href="/how-we-check/">How we check games</a> · <a href="/can-i-run/gtx-1650-games/">Games a GTX 1650 runs</a> · <a href="/what-games-can-my-pc-run/">Every game your PC runs</a></p></section>';
    $m .= rocGpCardNav();
    // Deploy 251: the popular list links only pages that are in Google.
    $m .= '<section class="gp-card" id="gp-pop"><h2>Most popular</h2><ul class="gp-list">' . implode('', array_map($item, rocGpTop(array_values($games), 60, function ($g) { return $g; }))) . '</ul></section>';
    $m .= rocAdUnit('list');
    $m .= '<section class="gp-card" id="gp-all"><h2>PC games A to Z</h2><nav class="gp-az" aria-label="Letters">';
    foreach (array_keys($byLetter) as $l) $m .= '<a href="#l-' . ($l === '#' ? '0' : $l) . '">' . $l . '</a>';
    $m .= '</nav>';
    // Deploy 178: one link per game (a list item with its year made 9,000 page elements and a slow page on phones).
    // The search words: the name, and its initials so "gta", "cs2" and "cod" find Grand Theft Auto, Counter-Strike 2 and Call of Duty.
    $azWords = function ($name) { $n = trim((string)preg_replace('/[^a-z0-9]+/', ' ', strtolower($name))); $w = explode(' ', $n);
        if (count($w) < 2) return $n; $ini = implode('', array_map(function ($x) { return $x[0]; }, $w)); return $n . ' ' . $ini . ' ' . substr($ini, 0, 3); };
    $azItem = function ($g) use ($azWords) { return '<a data-n="' . rocH($azWords($g['name'])) . '" data-r="' . (int)$g['rank'] . '" href="' . rocGpPath($g) . '">' . rocH($g['name']) . '</a> '; };
    // Deploy 214: the page was 1.5 MB. It lists the games that are in Google; the rest comes with the search or "Show all".
    if (isset($_GET['list'])) { $o = []; foreach ($byLetter as $l => $list) $o[$l === '#' ? '0' : $l] = implode('', array_map($azItem, $list)); rocGpListJson($o); }
    $azShown = 0;
    foreach ($byLetter as $l => $list) {
        $list = array_filter($list, function ($g) use ($EDITS) { return !rocGpThin($g, (array)($EDITS[$g['slug']] ?? [])); });
        $azShown += count($list);
        $m .= '<h3 class="gp-letter" id="l-' . ($l === '#' ? '0' : $l) . '">' . $l . '</h3><p class="gp-azl" data-l="' . ($l === '#' ? '0' : $l) . '">' . implode('', array_map($azItem, $list)) . '</p>';
    }
    if ($azShown < $n) $m .= '<div class="gp-btns"><button type="button" class="gp-btn s" id="gp-more">Show all ' . number_format($n) . ' games</button></div>';
    $m .= '</section>';
    $m .= '<section class="gp-card gp-faq"><h2>Can I run it? Questions</h2>';
    foreach ($hubFaq as $i => $f) $m .= '<details' . ($i === 0 ? ' open' : '') . '><summary>' . rocH($f[0]) . '</summary><div class="a">' . rocH($f[1]) . '</div></details>';
    $m .= '</section>';
    $m .= '<p class="gp-src">Requirements: the official <a href="https://store.steampowered.com/" target="_blank" rel="noopener">Steam store</a> page of each game, updated ' . gmdate('F Y', $updated) . '.</p>';
    $m .= '</div>';
    $m .= <<<'ROCJS'
<script>(function(){
var q=document.getElementById('gp-q'),pop=document.getElementById('gp-pop'),none=document.getElementById('gp-none'),all=document.getElementById('gp-all');
if(!q||!all)return;
var items=all.querySelectorAll('a[data-n]'),more=document.getElementById('gp-more'),state=more?0:2,heads=all.querySelectorAll('.gp-letter,.gp-az'),msg=none.innerHTML;
function norm(t){return String(t||'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();}
function lev(a,b,max){if(Math.abs(a.length-b.length)>max)return max+1;var p=[],c,i,j;for(j=0;j<=b.length;j++)p[j]=j;
for(i=1;i<=a.length;i++){c=[i];for(j=1;j<=b.length;j++)c[j]=Math.min(p[j]+1,c[j-1]+1,p[j-1]+(a[i-1]===b[j-1]?0:1));p=c;}return p[b.length];}
/* Deploy 178: a name typed with a letter or two wrong ("taken" for Tekken) still finds the game. */
function near(v){var ws=v.split(' ').filter(function(w){return w.length>=3}),out=[];if(!ws.length)return out;
for(var i=0;i<items.length;i++){var hw=items[i].getAttribute('data-n').split(' '),s=0,ok=true;
for(var k=0;k<ws.length&&ok;k++){var w=ws[k],best=9;for(var h=0;h<hw.length;h++){var x=hw[h],m=(w.length>=7||(w.length>=4&&x.charAt(0)===w.charAt(0)))?2:1;
var d=Math.min(lev(w,x,m),lev(w,x.slice(0,w.length),m));if(d<=m&&d<best)best=d;}if(best===9)ok=false;else s+=best;}
if(ok)out.push([s,+items[i].getAttribute('data-r')||9999,i]);}
out.sort(function(a,b){return a[1]-b[1]});return out.slice(0,8).map(function(x){return items[x[2]]});}
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]});}
/* Deploy 214: the whole list comes when someone searches or asks for it. */
function load(then){if(state===2)return then();if(state===1)return;state=1;more.disabled=true;
fetch('/can-i-run/?list=1').then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(d){var ps=all.querySelectorAll('[data-l]');
for(var i=0;i<ps.length;i++){var h=d[ps[i].getAttribute('data-l')];if(h)ps[i].innerHTML=h;}
items=all.querySelectorAll('a[data-n]');more.parentNode.style.display='none';state=2;then();}).catch(function(){state=0;more.disabled=false;});}
if(more)more.addEventListener('click',function(){load(find)});
q.addEventListener('input',function(){find();if(norm(q.value))load(find);});
function find(){var v=norm(q.value),hit=0;pop.style.display=v?'none':'';
for(var i=0;i<items.length;i++){var ok=!v||items[i].getAttribute('data-n').indexOf(v)>-1;items[i].style.display=ok?'':'none';if(ok)hit++;}
for(var j=0;j<heads.length;j++)heads[j].style.display=v?'none':'';
if(v&&!hit&&state===2){var n=near(v);none.innerHTML=n.length?'No exact match. Did you mean: '+n.map(function(a){return '<a class="text-emerald-700 font-bold" href="'+a.getAttribute('href')+'">'+esc(a.textContent)+'</a>'}).join(', ')+'?':msg;}
none.style.display=v&&!hit&&state===2?'':'none';}
var g=new URLSearchParams(location.search).get('q');if(g){q.value=g;q.dispatchEvent(new Event('input'));}})();</script>
ROCJS;
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $updated);
}

/* ------------------------------------------------------------ one game */
$g = $games[$slug] ?? null;
if (!$g) {
    // An old address (a name that changed on Steam): the game with the same Steam id, if any.
    if (preg_match('/-(\d{3,8})$/', $slug, $mm) && ($x = rocGpByAppid($ROOT, (int)$mm[1]))) { header('Location: ' . rocGpPath($x), true, 301); exit; }
    rocNotFound($ROOT);
}

$name = $g['name'];
$url  = ROC_PUBLIC_URL . rocGpPath($g);
$min  = (array)($g['min'] ?? []);
$rec  = is_array($g['rec'] ?? null) ? $g['rec'] : [];
$rMin = (array)($g['req']['min'] ?? []);
$rRec = (array)($g['req']['rec'] ?? $rMin);
// Deploy 248: the parts Steam gives. None: "System requirements not announced yet", no score, no FPS, no example PCs,
// no "lighter than", no FAQ. Some: the rest says "not announced" and there is no overall score.
$knownParts = rocSrKnown((array)($g['req'] ?? []));
$noSpecs = !$knownParts;
$fullSpecs = count($knownParts) === 3;
$partName = ['cpu' => 'processor', 'gpu' => 'graphics card', 'ram' => 'RAM'];
$missingParts = array_values(array_map(function ($k) use ($partName) { return $partName[$k]; }, array_diff(['cpu', 'gpu', 'ram'], $knownParts)));
[$weight, $weightTxt] = rocGpWeight($g);
$year  = (int)([730 => 2023][(int)$g['appid']] ?? ($g['y'] ?? 0));   // Steam keeps CS:GO's 2012 date for Counter-Strike 2
$genre = trim((string)($g['g'] ?? ''));
$clean = function ($s) { return trim((string)preg_replace('/\s+/', ' ', str_replace(['™', '®'], '', (string)$s))); };
$ramGb = function ($v) { return is_numeric($v) && $v > 0 ? rtrim(rtrim(number_format((float)$v, 1), '0'), '.') . ' GB' : ''; };
$gpuMin = rocGpPartsFor('gpu', isset($rMin['gpu']) ? (float)$rMin['gpu'] : null);
// Deploy 246: the recommended part is never weaker than the minimum one.
$gpuRec = rocGpPartsFor('gpu', isset($rRec['gpu']) ? max((float)$rRec['gpu'], (float)($rMin['gpu'] ?? 0)) : null);
$cpuMin = rocGpPartsFor('cpu', isset($rMin['cpu']) ? (float)$rMin['cpu'] : null);
$cpuRec = rocGpPartsFor('cpu', isset($rRec['cpu']) ? max((float)$rRec['cpu'], (float)($rMin['cpu'] ?? 0)) : null);
$cpuSame = $cpuMin && $cpuRec && $cpuMin === $cpuRec;   // Deploy 246: the same list is shown once
$gbOf = function (string $s) { return preg_match('/(\d+(?:\.\d+)?)\s*GB/i', $s, $sm) ? (float)$sm[1] : (preg_match('/(\d+)\s*MB/i', $s, $sm) ? round((int)$sm[1] / 1024, 1) : null); };
$storage = $clean($rec['storage'] ?? '') ?: $clean($min['storage'] ?? '');
// Deploy 149 (audit): a few Steam pages ask more space for the minimum than the recommended (HELLDIVERS 2: 135 GB
// and 40 GB); the page then said 40 GB. The larger of the two is the space to plan for.
$storageOdd = $clean($min['storage'] ?? '') !== '' && $clean($rec['storage'] ?? '') !== '' && (float)$gbOf($clean($min['storage'])) > (float)$gbOf($clean($rec['storage']));
if ($storageOdd) $storage = $clean($min['storage']);
$storageGb = $gbOf($storage);

// What a few common PCs get (the same rules as the checker and ROC).
$common = [['GeForce GTX 1650', 'Intel Core i5-8400', 16, 'GTX 1650 + Core i5-8400 + 16 GB'], ['GeForce RTX 3060', 'AMD Ryzen 5 5600', 16, 'RTX 3060 + Ryzen 5 5600 + 16 GB'],
           ['Intel UHD / Iris Xe (integrated)', 'Intel Core i5-8400', 8, 'Laptop with integrated graphics + 8 GB']];
$gpus = rocGpRefs('gpu'); $cpus = rocGpRefs('cpu');
$runs = [];
foreach ($common as [$gn, $cn, $ram, $lbl]) $runs[$gn] = rocAgentCheck($g, $gpus[$gn], $cpus[$cn], (float)$ram) + ['label' => $lbl];
$short = function (int $p) { return $p >= 90 ? 'high settings' : ($p >= 70 ? 'medium to high settings' : ($p > 40 ? 'low settings only' : 'below the minimum, not playable well')); };

/* text */
$an = function (string $w) { return (preg_match('/^(?:[aeio]|u(?!ni)|RX\b|RTX|FX|8)/i', $w) ? 'an ' : 'a ') . $w; };
$genres = array_values(array_filter(array_map(function ($x) { $x = trim($x); return in_array($x, ['RPG', 'Indie'], true) ? ($x === 'Indie' ? 'indie' : $x) : strtolower($x); },
    explode(',', $genre)), function ($x) { return $x !== '' && !in_array($x, ['free to play', 'early access', 'violent', 'gore', 'massively multiplayer'], true); }));
$gPhrase = count($genres) > 1 ? implode(', ', array_slice($genres, 0, -1)) . ' and ' . end($genres) : ($genres[0] ?? '');
$intro = $name . ($year && !preg_match('/\(\d{4}\)/', $name) ? ' (' . $year . ')' : '') . ' is ' . ($gPhrase !== '' ? $an($gPhrase) . ' game' : 'a PC game')
    . ($weight !== '' ? ' and ' . $an($weight) . ' game for a PC. ' . $weightTxt
        : '. ' . ($noSpecs ? 'Its system requirements are not announced yet.' : 'Steam does not list its ' . implode(' or ', $missingParts) . ' yet.'));
$cardTxt = function (array $l, string $tail) use ($an) { return strpos($l[0], 'integrated') !== false ? 'integrated graphics (Intel UHD / Iris Xe) or any graphics card' : $an($l[0]) . $tail; };
// Deploy 149 (audit): "a GTX 960 class card" under a table that says GTX 1050 Ti read as a mistake (same speed, other
// name). When Steam names the parts in a short line, the summary uses Steam's words; our class names stay the fallback.
$official = function (array $b, array $r, string $k) use ($clean) {
    $t = trim((string)preg_replace('/^\s*(?:\d+\s*(?:GB|MB)\s+(?:VRAM\s*)?)/i', '', $clean($b[$k] ?? '')));
    $t = trim((string)preg_replace('/[\s,]*(?:or\s+(?:similar|equivalent|better|higher|above|newer)|equivalent(?:\s+or\s+better)?)\.?$/i', '', $t));
    $model = $k === 'gpu' ? '/\b(?:gtx|rtx|gt|rx|radeon|geforce|arc|iris|uhd|hd)\b.*\d/i' : '/\b(?:i[3579]|ryzen|core|fx|athlon|pentium|xeon)\b.*\d/i';
    return empty($r['est'][$k]) && $t !== '' && mb_strlen($t) <= 70 && preg_match($model, $t) && !preg_match('/directx|compatible|equivalent|better|similar/i', $t) ? $t : '';
};
$gpuTxt = function (string $o, ?array $l, string $tail) use ($cardTxt) { return $o !== '' ? $o . ' (or a card of the same speed)' : ($l ? $cardTxt($l, $tail) : ''); };
$cpuTxt = function (string $o, ?array $l) use ($an) { return $o !== '' ? $o . ' (or a processor of the same speed)' : ($l ? $an($l[0]) . ' class processor' : ''); };
$oGm = $official($min, $rMin, 'gpu'); $oCm = $official($min, $rMin, 'cpu'); $oGr = $official($rec, $rRec, 'gpu'); $oCr = $official($rec, $rRec, 'cpu');
$needLine = 'To play it you need at least ' . (($gpuMin || $oGm !== '') ? $gpuTxt($oGm, $gpuMin, ' class graphics card') : 'the graphics card on the list below')
    . (($cpuMin || $oCm !== '') ? ', ' . $cpuTxt($oCm, $cpuMin) : '') . ($ramGb($rMin['ram'] ?? null) ? ' and ' . $ramGb($rMin['ram'] ?? null) . ' of RAM' : '') . '.';
// Deploy 248: only the parts Steam gives; the others are "not announced yet".
if (!$fullSpecs) $needLine = ($noSpecs ? '' : 'Steam lists ' . implode(', ', array_filter([($gpuMin || $oGm !== '') ? $gpuTxt($oGm, $gpuMin, ' class graphics card') : '',
        ($cpuMin || $oCm !== '') ? $cpuTxt($oCm, $cpuMin) : '', $ramGb($rMin['ram'] ?? null) ? $ramGb($rMin['ram'] ?? null) . ' of RAM' : ''])) . ' for the minimum. ')
    . 'Not announced yet: ' . implode(', ', $missingParts) . '.';
elseif ($rec) $needLine .= ' For the recommended (high) settings: ' . (($gpuRec || $oGr !== '') ? ($oGr !== '' ? $oGr . ' or faster' : $cardTxt($gpuRec, ' or faster')) : 'a faster card')
    . (($cpuRec || $oCr !== '') ? ', ' . $cpuTxt($oCr, $cpuRec) : '') . ($ramGb($rRec['ram'] ?? null) ? ' and ' . $ramGb($rRec['ram'] ?? null) . ' of RAM' : '') . '.';

$E = (array)($EDITS[$slug] ?? []);
if (!empty($E['t'])) $updated = max($updated, (int)$E['t']);
if (trim((string)($E['intro'] ?? '')) !== '') $intro = trim((string)$E['intro']);
// The longest title that fits Google's ~60 characters (Deploy 90: 2,367 titles were 70-90 long).
// Deploy 251 (audit: 19 titles wider than about 580 px were cut in Google): the width is estimated too, and when no
// form fits the shortest one is used (was the last one, which could still be 70 characters).
$fit = function (array $opts) {
    foreach ($opts as $o) if (mb_strlen($o) <= 60 && rocGpTitlePx($o) <= 580) return $o;
    usort($opts, function ($a, $b) { return rocGpTitlePx($a) <=> rocGpTitlePx($b); });
    return $opts[0];
};
// Very long Steam names: a shorter form without the edition part ("- Enhanced Edition", "Game of the Year Edition", "(2009)" ...).
$nm = trim((string)preg_replace('/\s*[-:–]?\s*\b(?:(?:The\s+)?(?:Game of the Year|GOTY|Enhanced|Deluxe|Definitive|Complete|Anniversary|40th Anniversary|Gold|Ultimate|Remastered)\s+)?Edition\b.*$|\s+\(\d{4}\)/iu', '', $name)) ?: $name;
$nm2 = preg_match('/^(.{4,}?)\s*(?::|\s[-–\/]\s)/u', $nm, $nmm) ? trim($nmm[1]) : $nm;   // the part before ": " or " - "
// Deploy 214: a short form that fits another game too ("The Dark Pictures Anthology", "Grand Theft Auto: San Andreas" for the
// Definitive Edition) gave two pages one title, so only a short form nobody else has may be used.
$nmOf = function (string $x): array {
    $a = trim((string)preg_replace('/\s*[-:–]?\s*\b(?:(?:The\s+)?(?:Game of the Year|GOTY|Enhanced|Deluxe|Definitive|Complete|Anniversary|40th Anniversary|Gold|Ultimate|Remastered)\s+)?Edition\b.*$|\s+\(\d{4}\)/iu', '', $x)) ?: $x;
    return [$a, preg_match('/^(.{4,}?)\s*(?::|\s[-–\/]\s)/u', $a, $mm) ? trim($mm[1]) : $a];
};
foreach ($games as $x) {
    if ($x['slug'] === $g['slug'] || stripos($x['name'], mb_substr($nm2, 0, 4)) !== 0) continue;
    [$xa, $xb] = $nmOf($x['name']);
    if (in_array(strtolower($nm), [strtolower($x['name']), strtolower($xa)], true)) $nm = $name;
    if (in_array(strtolower($nm2), [strtolower($x['name']), strtolower($xa), strtolower($xb)], true)) $nm2 = $nm;
}
// Deploy 122: Search Console shows people search "<game> system requirements" far more than "PC requirements",
// and those searches rank at 40-90 while "can i run <game>" ranks 3-9, so every title now says "System Requirements".
// Deploy 175: "<game> system requirements" and "<game> pc requirements" are most of the game searches, and the pages
// that rank above ours start their title with the game and "System Requirements" and show the year. Same order now.
$tY = gmdate('Y');
// Deploy 251 (audit of 1 January 2027): 98 titles had a name in capitals ("ELDEN RING System Requirements"): wider, and it
// reads as shouting in the results. Only the title writes such names with capital first letters; the page keeps Steam's name.
$tKeep = [$name, $nm, $nm2];
[$name, $nm, $nm2] = array_map('rocGpCapsFix', $tKeep);
// A name with its own year ("Modern Warfare 3 (2011)") gets no second year: it would read as the game's year.
$tYear = preg_match('/\(\d{4}\)/', $name) ? [] : [$name . ' System Requirements (' . $tY . '): Can I Run It?', $name . ' System Requirements (' . $tY . ')', $nm . ' System Requirements (' . $tY . ')'];
// Deploy 196 (Search Console: many people search "<game> size pc" and CTR is 0.4%): half of the games, chosen by their Steam
// number, say the size in the title. Compare the two halves in Search Console after 28 days (from the day this went live).
$tSize = [];
if (empty($g['soon']) && rocGpSizeTitle($g) && $storageGb !== null && $storageGb >= 1) {
    $tGb = rtrim(rtrim(number_format((float)$storageGb, 1, '.', ''), '0'), '.') . ' GB';
    $tSize = [$name . ' System Requirements & PC Size (' . $tGb . ')', $name . ' Requirements & PC Size (' . $tGb . ')', $nm . ' Requirements & PC Size (' . $tGb . ')'];
}
// Deploy 248: no requirements yet: the title says so.
if ($noSpecs) { $tSize = []; $tYear = [$name . ' System Requirements: Not Announced Yet', $nm . ' System Requirements: Not Announced Yet', $nm2 . ' System Requirements: Not Announced Yet']; }
$metaT = trim((string)($E['title'] ?? '')) ?: $fit(array_merge($tSize, $tYear, ['Can I Run ' . $name . '? Minimum & Recommended System Requirements',
    'Can I Run ' . $name . '? System Requirements | Run On Console', 'Can I Run ' . $name . '? System Requirements | ROC',
    'Can I Run ' . $name . '? System Requirements', $name . ' System Requirements: Can I Run It?',
    'Can I Run ' . $nm . '? System Requirements', $name . ' System Requirements', $nm . ' System Requirements',
    'Can I Run ' . $nm2 . '? System Requirements', 'Can I Run ' . $name . '?', $nm2 . ' System Requirements', 'Can I Run ' . $nm2 . '?', $name . ' PC Requirements',
    $nm . ' PC Requirements', $nm2 . ' PC Requirements']));
[$name, $nm, $nm2] = $tKeep;
// Deploy 167: the minimum PC comes first and the description always ends in a whole sentence: the longest one that
// fits in 155 characters (what Google and SEO tools show in full), never one cut with "…".
$metaMin = $gpuMin ? (strpos($gpuMin[0], 'integrated') !== false ? 'integrated graphics' : $gpuMin[0] . ' class') . ($ramGb($rMin['ram'] ?? null) ? ', ' . $ramGb($rMin['ram'] ?? null) . ' RAM' : '') : '';
$metaD = '';
foreach ($metaMin !== ''
    ? ['Can your PC run ' . $name . '? Minimum: ' . $metaMin . '. See the official requirements and check your graphics card, CPU and RAM for free.',
       'Can your PC run ' . $name . '? Minimum: ' . $metaMin . '. Check your graphics card, CPU and RAM for free.',
       'Can your PC run ' . $name . '? Minimum: ' . $metaMin . '. Free check for your PC.',
       $name . ' minimum: ' . $metaMin . '. Free check for your PC.']
    : ['Can your PC run ' . $name . '? See the official minimum and recommended system requirements and check your graphics card, CPU and RAM for free.',
       'Can your PC run ' . $name . '? See the official requirements and check your PC for free.'] as $metaTry) {
    if (mb_strlen($metaTry) <= 155) { $metaD = $metaTry; break; }
}
// Deploy 174: a game not out yet says so first (Steam's release date), when it fits.
if (!empty($g['soon']) && trim((string)($E['description'] ?? '')) === '') {
    foreach (['Can your PC run ' . $name . '? It comes out ' . $g['soon'] . '. Minimum PC on Steam: ' . ($metaMin !== '' ? $metaMin : 'see the page') . '. Check yours for free.',
              $name . ' comes out ' . $g['soon'] . '. Minimum PC on Steam: ' . ($metaMin !== '' ? $metaMin : 'see the page') . '. Check yours for free.',
              $name . ' comes out ' . $g['soon'] . '. See its PC requirements and check your PC for free.'] as $metaTry) {
        if (mb_strlen($metaTry) <= 155) { $metaD = $metaTry; break; }
    }
}
// Deploy 248: no requirements yet.
if ($noSpecs && trim((string)($E['description'] ?? '')) === '') {
    $metaD = '';
    foreach ([$name . ' system requirements are not announced yet' . (!empty($g['soon']) ? ' (release on Steam: ' . $g['soon'] . ')' : '') . '. We check its Steam page every week and add them when they are published.',
              $name . ' system requirements are not announced yet. We check its Steam page every week and add them when they are published.',
              $name . ' system requirements are not announced yet. We add them when Steam publishes them.'] as $metaTry) {
        if (mb_strlen($metaTry) <= 155) { $metaD = $metaTry; break; }
    }
}
// A very long game name: its official requirements, cut at a whole word.
if ($metaD === '') $metaD = rtrim((string)preg_replace('/\s+\S*$/u', '', mb_substr($name, 0, 120))) . ' system requirements. Free check for your PC.';
if (trim((string)($E['description'] ?? '')) !== '') $metaD = trim((string)$E['description']);

/* FAQ (each answer from the data) */
$faqs = [];
$faqs[] = ['What are the minimum system requirements for ' . $name . '?',
    'Minimum: ' . implode('; ', array_filter([$clean($min['os'] ?? '') ? 'OS ' . $clean($min['os']) : '', $clean($min['cpu'] ?? '') ? 'processor ' . $clean($min['cpu']) : '',
        $clean($min['ram'] ?? '') ? $clean($min['ram']) : '', $clean($min['gpu'] ?? '') ? 'graphics ' . $clean($min['gpu']) : '', $clean($min['storage'] ?? '') ? $clean($min['storage']) : ''])) . '.'];
if ($rec) $faqs[] = ['What are the recommended requirements for ' . $name . '?',
    'Recommended: ' . implode('; ', array_filter([$clean($rec['cpu'] ?? '') ? 'processor ' . $clean($rec['cpu']) : '', $clean($rec['ram'] ?? '') ? $clean($rec['ram']) : '',
        $clean($rec['gpu'] ?? '') ? 'graphics ' . $clean($rec['gpu']) : '', $clean($rec['storage'] ?? '') ? $clean($rec['storage']) : ''])) . '.'];
if ($gpuMin) $faqs[] = ['What graphics card do I need for ' . $name . '?',
    'At least a ' . implode(', ', $gpuMin) . ' or a card of the same speed for the minimum settings' . ($gpuRec && $rec ? '; for the recommended settings a ' . implode(', ', $gpuRec) . ' or faster.' : '.')];
$r1650 = $runs['GeForce GTX 1650'];
$c1650 = $gpus['GeForce GTX 1650'];
$faqs[] = ['Can a GTX 1650 run ' . $name . '?',
    ((float)($rMin['gpu'] ?? 0) <= $c1650 ? 'Yes. The GTX 1650 reaches the minimum graphics' . ((float)($rRec['gpu'] ?? 0) <= $c1650 ? ' and the recommended graphics too.' : ', not the recommended.')
        : 'Not well: the GTX 1650 is below the minimum graphics card for ' . $name . '.')
    . ' A whole PC with a GTX 1650, a Core i5-8400 and 16 GB of RAM gets ' . $r1650['percent'] . '% in our checker (' . $short((int)$r1650['percent']) . ').'];
$rInt = $runs['Intel UHD / Iris Xe (integrated)'];
$faqs[] = ['Can ' . $name . ' run without a graphics card (integrated graphics)?',
    ((float)($rMin['gpu'] ?? 9) <= 1.8 ? 'Yes. The minimum graphics are integrated graphics level, so a laptop or PC without a graphics card can run it, usually on low to medium settings.'
        : 'Not well. The minimum is a dedicated graphics card' . ($gpuMin ? ' (' . $gpuMin[0] . ' class)' : '') . '; with integrated graphics our checker gives ' . $rInt['percent'] . '% (' . $short((int)$rInt['percent']) . ').')];
// Deploy 124: Search Console shows "can my laptop run <game>" and "can you play <game> on laptop" searches.
$pInt = (int)$rInt['percent']; $p1650 = (int)$r1650['percent'];
$faqs[] = ['Can I play ' . $name . ' on a laptop?',
    ($pInt >= 70 ? 'Yes. Even an everyday laptop with integrated graphics and 8 GB of RAM gets ' . $pInt . '% in our checker (' . $short($pInt) . ').'
        : ($p1650 > 40 ? 'Yes, on a gaming laptop: one with GTX 1650 class graphics or better gets about ' . $p1650 . '% in our checker (' . $short($p1650) . '). '
            . 'An everyday laptop with integrated graphics and 8 GB of RAM gets ' . $pInt . '% (' . $short($pInt) . ').'
            : 'Only on a strong gaming laptop. GTX 1650 class graphics get ' . $p1650 . '% in our checker (' . $short($p1650) . ')'
            . ($gpuRec ? '; look for a laptop at the level of a ' . $gpuRec[0] . ' or faster.' : '.')))
    . ' Use the checker above with your laptop\'s graphics card for an exact answer.'];
$rmn = (float)($rMin['ram'] ?? 0); $rrc = (float)($rRec['ram'] ?? $rmn);
if ($rmn > 0) $faqs[] = ['Is 8 GB of RAM enough for ' . $name . '?',
    $rmn > 8 ? 'No. ' . $name . ' needs at least ' . $ramGb($rmn) . ' of RAM.' : ($rrc > 8 ? 'Yes for the minimum settings; ' . $ramGb($rrc) . ' is recommended for smooth play.' : 'Yes. 8 GB meets the ' . ($rec ? 'recommended' : 'minimum') . ' memory for ' . $name . '.')];
// Deploy 175: the RAM questions people search ("can I play <game> with 4 GB of RAM"), from the Steam numbers.
if ($rmn > 0) $faqs[] = ['Can I play ' . $name . ' with 4 GB of RAM?',
    $rmn > 4 ? 'No. ' . $name . ' needs at least ' . $ramGb($rmn) . ' of RAM.' : ($rrc > 4 ? 'Yes, on the minimum settings; ' . $ramGb($rrc) . ' is recommended.' : 'Yes. 4 GB meets the ' . ($rec ? 'recommended' : 'minimum') . ' memory for ' . $name . '.')];
if ($rrc > 8) $faqs[] = ['Is 16 GB of RAM enough for ' . $name . '?',
    $rmn > 16 ? 'No. ' . $name . ' needs at least ' . $ramGb($rmn) . ' of RAM.' : ($rrc > 16 ? 'Yes for the minimum settings; ' . $ramGb($rrc) . ' is recommended.' : 'Yes. 16 GB meets the recommended memory for ' . $name . '.')];
if ($storage !== '') $faqs[] = ['How many GB is ' . $name . '?', $name . ' needs ' . preg_replace('/\s*available space/i', '', $storage) . ' of free space' . ($storageGb !== null && $storageGb >= 50 ? '. An SSD is a good idea for faster loading.' : '.')];
// Deploy 162: the best graphics cards for this game: the lowest cards still sold new that reach the minimum, the
// recommended and a level with room to spare, each with a product of ours when there is one. No FPS: we do not measure it.
$bestGpu = [];
$gMinNeed = (float)($rMin['gpu'] ?? 0); $gRecNeed = max($gMinNeed, (float)($rRec['gpu'] ?? 0));
$noRec = !empty($g['req']['nr']);
$tiersBest = [];
if (in_array('gpu', $knownParts, true)) {   // Deploy 248: no graphics card from Steam, no picks
if ($gMinNeed > 1.8) $tiersBest[] = ['Minimum', 'Reaches the minimum', $gMinNeed];
if (!$noRec && $gRecNeed > $gMinNeed) $tiersBest[] = ['High settings', 'Reaches the recommended', $gRecNeed];
$tiersBest[] = ['Room to spare', 'Faster than the game asks for', min(10.0, ($noRec ? max($gMinNeed, 3.0) : max($gRecNeed, 3.0)) + 2)];
}
$refsBest = rocGpRefs('gpu'); $floorBest = 0.0; $usedProd = [];
foreach ($tiersBest as [$tl, $tw, $tn]) {
    // Each pick is faster than the one before; cards of about the same speed share a row.
    $tn = max($tn, $floorBest + 0.01);
    $cards = rocGpPartsFor('gpu', $tn, 2, true);
    if (!$cards) continue;
    $top = (float)$refsBest[$cards[0]] + 1;
    $cards = array_values(array_filter($cards, function ($c) use ($refsBest, $top) { return (float)$refsBest[$c] <= $top; }));
    $most = max(array_map(function ($c) use ($refsBest) { return (float)$refsBest[$c]; }, $cards));
    $floorBest = $most;
    $prod = null;
    if ($pdo) foreach (rocGpProducts($pdo, 'gpu', $tn, 8) as $pr) {
        if ($pr['_s'] === null || $pr['_s'] < $tn || $pr['_s'] > $most + 0.5 || isset($usedProd[$pr['slug']])) continue;
        $prod = $pr; $usedProd[$pr['slug']] = 1; break;
    }
    $bestGpu[] = ['label' => $tl, 'why' => $tw, 'cards' => $cards, 'product' => $prod];
}
if ($bestGpu) $faqs[] = ['What is the best graphics card for ' . $name . '?', implode(' ', array_map(function ($b) { return $b['label'] . ': ' . implode(' or ', $b['cards']) . ' (' . lcfirst($b['why']) . ').'; }, $bestGpu))
    . ($gMinNeed <= 1.8 ? ' It also runs without a graphics card, on integrated graphics.' : '')];
// Deploy 157: Valve's Steam Deck rating (steam-deck-lib.php), a question people search for every game.
$deck = rocDeckOf($ROOT, (int)$g['appid']);
// Deploy 246: only questions with an answer about this game (no GTX 1650, laptop, integrated graphics or RAM template questions).
$faqs = array_values(array_filter($faqs, function ($f) {
    return !preg_match('/^(?:Can a GTX 1650 run |Can .+ run without a graphics card|Can I play .+ on a laptop\?|Is (?:8|16) GB of RAM enough for |Can I play .+ with 4 GB of RAM\?)/', (string)$f[0]);
}));
if ($noSpecs) $faqs = [];   // Deploy 248: nothing to answer about requirements, so no FAQ (and no FAQ schema)
if (!$noSpecs && $deck && $deck['c'] > 0) $faqs[] = ['Can you play ' . $name . ' on Steam Deck?', ($deck['c'] === 3 ? 'Yes. ' : ($deck['c'] === 2 ? 'Yes, with some extra steps. ' : 'No. '))
    . 'Valve rates ' . $name . ' as Steam Deck ' . $deck['label'] . ': it ' . $deck['say'] . '.'];

/* upgrade picks */
$picks = [];
if ($pdo) {
    $picks['gpu'] = ['Graphics card for the recommended settings', rocGpProducts($pdo, 'gpu', isset($rRec['gpu']) ? (float)$rRec['gpu'] : null, 3)];
    $picks['cpu'] = ['Processor for the recommended settings', rocGpProducts($pdo, 'cpu', isset($rRec['cpu']) ? (float)$rRec['cpu'] : null, 2)];
    if ($rrc >= 16) $picks['ram'] = ['Memory (' . $ramGb($rrc) . ' or more)', rocGpProducts($pdo, 'ram', $rrc, 2)];
    if ($storageGb !== null && $storageGb >= 60) $picks['storage'] = ['Storage', rocGpProducts($pdo, 'storage', null, 1)];
}
$picks = array_filter($picks, function ($p) { return !empty($p[1]); });

/* PC builds for this game (Deploy 91): the lowest graphics card, processor and memory kit of our product
   guides that reach the minimum, and the ones that reach the recommended specs. */
$builds = [];
if ($pdo) {
    $part = function (string $cat, $need) use ($pdo) { $r = rocGpProducts($pdo, $cat, $need !== null ? (float)$need : null, 1); return $r[0] ?? null; };
    // Memory that fits the processor: AM4 Ryzen (1000-5000) and older Intel take DDR4; AM5 Ryzen (7000+) and Core Ultra take DDR5.
    $ddr = function (?array $cpu) {
        $t = strtolower((string)($cpu['title'] ?? ''));
        if (preg_match('/ryzen\s*\d\s*[1-5]\d{3}|core\s*i\d[\s-]*([4-9]|10|11)\d{3}\b/', $t)) return 'ddr4';
        if (preg_match('/ryzen\s*\d\s*[7-9]\d{3}|core\s*ultra/', $t)) return 'ddr5';
        return '';
    };
    $mk = function (array $req) use ($part, $pdo, $ddr) {
        $ram = max(8, (float)($req['ram'] ?? 8));
        $cpu = $part('cpu', $req['cpu'] ?? null);
        $type = $ddr($cpu); $mem = null;
        foreach (rocGpProducts($pdo, 'ram', $ram, 20) as $r) if ($type === '' || stripos((string)$r['title'], $type) !== false) { $mem = $r; break; }
        // A kit of the right type whose name has no size ("DDR4-3600"): better than the wrong type.
        if ($mem === null && $type !== '') foreach (rocGpProducts($pdo, 'ram', null, 50) as $r) if (stripos((string)$r['title'], $type) !== false) { $mem = $r; break; }
        return array_filter(['Graphics card' => $part('gpu', $req['gpu'] ?? null), 'Processor' => $cpu,
                             'Memory (' . rtrim(rtrim(number_format($ram, 1), '0'), '.') . ' GB+' . ($type !== '' ? ', ' . strtoupper($type) : '') . ')' => $mem]);
    };
    $bMin = $mk($rMin); $bRec = $mk($rRec);
    $ids = function (array $b) { return implode('|', array_map(function ($x) { return $x['slug']; }, $b)); };
    if (count($bRec) >= 2) {
        if ($ids($bMin) !== $ids($bRec) && count($bMin) >= 2) $builds[] = ['Minimum build', 'Plays ' . $name . ' on low to medium settings', $bMin];
        $builds[] = ['Recommended build', 'Plays ' . $name . ' on high settings (the recommended specs)', $bRec];
    }
}

// Deploy 147 (CRO): phones met the first product 4.7 screens down; the quick check result now names the part to
// upgrade first and links its product page and Amazon, from the recommended build of this game.
$upData = [];
if (!empty($bRec)) foreach ($bRec as $label => $pr) {
    $k = strpos($label, 'Graphics') === 0 ? 'gpu' : (strpos($label, 'Processor') === 0 ? 'cpu' : (strpos($label, 'Memory') === 0 ? 'ram' : ''));
    if ($k === '' || empty($pr['slug'])) continue;
    $buy = trim((string)($pr['affiliate_amazon'] ?? ''));
    $upData[$k] = ['t' => (string)$pr['title'], 'u' => '/products/' . $pr['slug'] . '/', 'a' => preg_match('#^https?://#i', $buy) ? $buy : ''];
}
$upData = [];   // Deploy 220: no product pages or store links any more

/* head */
$crumbs = [['Home', '/'], ['Can I run it?', '/can-i-run/'], [$name, rocGpPath($g)]];
$ld = [rocGpCrumbs($crumbs),
    ['@context' => 'https://schema.org', '@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => 'Can I run ' . $name . '?', 'description' => $metaD,
     'dateModified' => gmdate('c', $updated), 'isPartOf' => ['@type' => 'WebSite', 'name' => 'Run On Console', 'url' => ROC_PUBLIC_URL . '/'],
     'about' => array_filter(['@type' => 'VideoGame', 'name' => $name,
                              // Deploy 195 (schema audit): its picture and a short description.
                              'image' => empty($E['no_picture']) ? (rocGpSteamImg((int)$g['appid']) ?: null) : null,
                              'description' => mb_substr($intro, 0, 300) ?: null,
                              'gamePlatform' => $deck && $deck['c'] >= 2 ? ['PC', 'Steam Deck'] : 'PC', 'genre' => $genre !== '' ? array_map('trim', explode(',', $genre)) : null,
                              'datePublished' => ($year && empty($g['soon'])) ? (string)$year : null, 'sameAs' => (string)($g['u'] ?? '') ?: null,
                              // Its official minimum requirements (VideoGame is a SoftwareApplication).
                              'applicationCategory' => 'Game', 'operatingSystem' => $clean($min['os'] ?? '') ?: null,
                              'processorRequirements' => $clean($min['cpu'] ?? '') ?: null, 'memoryRequirements' => $clean($min['ram'] ?? '') ?: null,
                              'storageRequirements' => $clean($min['storage'] ?? '') ?: null])],
    ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) {
        return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]];
    }, $faqs)]];
if (!$faqs) array_pop($ld);   // Deploy 248: no FAQ, no FAQ schema
$ogLine = $noSpecs ? 'Requirements not announced yet' : implode(' · ', array_filter(['Minimum: ' . ($gpuMin ? (strpos($gpuMin[0], 'integrated') !== false ? 'integrated graphics' : $gpuMin[0]) : 'see the list'),
    $ramGb($rMin['ram'] ?? null) ? $ramGb($rMin['ram'] ?? null) . ' RAM' : '']));
$og = rocGpOgCard($ROOT, (string)$g['slug'], $name, $ogLine, $updated);
if ($og !== '') $ld[1]['primaryImageOfPage'] = ['@type' => 'ImageObject', 'url' => ROC_PUBLIC_URL . $og, 'width' => 1200, 'height' => 630];
$h = rocGpHead($metaT, $metaD, $url, $ld, rocGpThin($g, $E) ? 'noindex, follow' : 'index, follow, max-image-preview:large', $og, 'Can I run ' . $name . '? System requirements card');

/* body */
$row = function ($label, $a, $b) use ($clean, $rec) {
    $a = $clean($a); $b = $clean($b);
    if ($a === '' && $b === '') return '';
    return '<tr><th scope="row">' . $label . '</th><td>' . ($a !== '' ? rocH($a) : '<span class="text-slate-400">Not announced</span>') . '</td>'
        . ($rec ? '<td>' . ($b !== '' ? rocH($b) : '<span class="text-slate-400">Not announced</span>') . '</td>' : '') . '</tr>';
};
$m  = $mainOpen . '<article class="max-w-4xl mx-auto py-6 space-y-6">' . rocGpCrumbHtml($crumbs);
$pic = empty($E['no_picture']) ? rocGpSteamImg((int)$g['appid']) : '';
$m .= '<header class="gp-hero' . ($pic !== '' ? ' pic' : '') . '"><div><h1>' . ($noSpecs ? rocH($name) . ' system requirements: not announced yet' : 'Can I run ' . rocH($name) . '?') . '</h1>'
    // Deploy 244 (owner): no accounts, so no wishlist button.
    . '<p>' . rocH($intro) . '</p>'
    . (!empty($g['soon']) ? '<p style="background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.35);border-radius:.8rem;padding:.55rem .8rem;font-weight:600">'
        . '<b>Not out yet</b> · Release on Steam: ' . rocH((string)$g['soon']) . '. ' . ($noSpecs ? 'Steam lists no requirements yet; we check again every few days. ' : 'These are the requirements Steam lists today; they can change before launch, and we check them again every few days. ')
        . '<a href="/upcoming-pc-games/" style="color:#fff;text-decoration:underline">More upcoming games</a></p>' : '')
    . '<div class="gp-tags">' . ($weight !== '' ? '<span class="gp-tag w">' . rocH(ucfirst($weight)) . '</span>' : '') . ($year ? '<span class="gp-tag">' . $year . '</span>' : '')
    . implode('', array_map(function ($x) { return '<span class="gp-tag">' . rocH(trim($x)) . '</span>'; }, array_slice(array_filter(explode(',', $genre)), 0, 3)))
    . '<span class="gp-tag">PC (Windows)</span></div></div>'
    . ($pic !== '' ? '<figure class="gp-pic"><img src="' . rocH($pic) . '" alt="' . rocH($name) . ' (Steam store picture)" width="460" height="215" fetchpriority="high"'
        . ' onerror="this.closest(\'figure\').remove()"><figcaption>Picture: <a href="' . rocH((string)($g['u'] ?? '')) . '" target="_blank" rel="noopener" style="color:inherit">Steam store</a>, © ' . rocH($name) . ' publisher</figcaption></figure>' : '')
    . '</header>';
// Deploy 146 (programmatic SEO): the answer first, from Run On Console's own data, different on every page: the card
// classes it needs (linked to the card pages), how three common PCs do in our checker, and how heavy it is next to
// every other game we track and its genre.
$hv = rocGpHeavierThan($g, $games);
$cardLink = function (?array $l) { if (!$l) return ''; $p = rocGpCardPath($l[0]); $t = strpos($l[0], 'integrated') !== false ? 'integrated graphics' : rocH($l[0]) . ' class';
    return $p !== null ? '<a href="' . $p . '">' . $t . '</a>' : $t; };
// Deploy 251 (audit: AI citability): the answer in one paragraph first, from this game's Steam requirements.
$qa = '<section class="gp-card" id="quick-answer"><h2>Quick answer</h2>' . ($needLine !== '' ? '<p class="gp-answer">' . rocH($needLine) . '</p>' : '') . '<ul class="gp-qa">';
$qa .= '<li><b>Minimum graphics card:</b> ' . ($gpuMin ? $cardLink($gpuMin) : 'not announced yet') . ($gpuRec && $rec ? '. <b>For high settings:</b> ' . $cardLink($gpuRec) : '') . '.'
    // Deploy 199: say it when the card is our estimate (Steam gives no model our scale knows), as /how-we-check/ explains.
    . ($gpuMin && !empty($rMin['est']['gpu']) ? ' <a class="gp-src" href="/how-we-check/">Our estimate: Steam names no exact card.</a>' : '') . '</li>';
if (!$fullSpecs) $qa .= '<li><b>Not announced yet:</b> ' . rocH(implode(', ', $missingParts)) . '. No overall score until Steam lists them.</li>';   // Deploy 248
else foreach (array_values($runs) as $c) $qa .= '<li><b>' . rocH($c['label']) . ':</b> ' . (int)$c['percent'] . '%, ' . rocH($short((int)$c['percent'])) . '.</li>';
// Heavier than most: "needs more graphics power than 85%"; lighter than most: "lighter than 70%" (never "more than 0%").
$heavy = function (array $p, string $of) { return $p[0] >= $p[1] ? 'needs more graphics power than ' . $p[0] . '% of ' . $of : 'is lighter than ' . $p[1] . '% of ' . $of; };
if ($hv['all'] !== null) $qa .= '<li><b>How heavy:</b> ' . rocH($name) . ' ' . $heavy($hv['all'], 'the ' . number_format($hv['all_n']) . ' PC games on Run On Console')
    . ($hv['genre'] !== null ? ', and ' . $heavy($hv['genre'], 'the ' . number_format($hv['genre_n']) . ' ' . rocH(strtolower($hv['genre_name'])) . ' games') : '') . '.</li>';
$osMin = trim((string)preg_replace('/\s+/', ' ', strip_tags((string)($min['os'] ?? ''))));
if ($osMin !== '' && mb_strlen($osMin) <= 80) $qa .= '<li><b>Windows:</b> ' . rocH($osMin) . ' (minimum).</li>';   // Deploy 251
if ($storage !== '') $qa .= '<li><b>Download size:</b> ' . rocH(preg_replace('/\s*available space/i', '', $storage)) . '.</li>';
if ($deck) $qa .= '<li><b>Steam Deck:</b> <a href="#steam-deck">' . rocH($deck['label']) . '</a> (Valve\'s rating).</li>';
$qa .= '</ul><p class="gp-src" style="margin-top:.6rem">From the official Steam requirements and our checker\'s scores (<a href="/how-we-check/">how we check</a>).' . ($fullSpecs ? ' Check your own PC below.' : '') . '</p></section>';
// Deploy 248: no requirements on Steam: what is known instead, and nothing worked out.
if ($noSpecs) {
    $chk = (int)($g['checked'] ?? 0) ?: $updated;
    $listed = array_filter([$clean($min['os'] ?? '') !== '' ? 'OS: ' . $clean($min['os']) : '', $storage !== '' ? 'storage: ' . preg_replace('/\s*available space/i', '', $storage) : '']);
    $qa = '<section class="gp-card" id="quick-answer"><h2>System requirements not announced yet</h2>'
        . '<p>' . rocH($name) . '\'s Steam page does not list a processor, graphics card or RAM yet, so we cannot say which PC runs it. We do not guess.</p><ul class="gp-qa">'
        . (!empty($g['soon']) ? '<li><b>Release date:</b> ' . rocH((string)$g['soon']) . ' (Steam).</li>' : ($year ? '<li><b>Released:</b> ' . $year . '.</li>' : ''))
        . ($listed ? '<li><b>Listed so far:</b> ' . rocH(implode('; ', $listed)) . '.</li>' : '')
        . '<li><b>Store page:</b> <a href="' . rocH((string)($g['u'] ?? '')) . '" target="_blank" rel="noopener">' . rocH($name) . ' on Steam</a>.</li>'
        . '<li><b>Last checked:</b> ' . gmdate('j F Y', $chk) . '.</li>'
        . ($deck ? '<li><b>Steam Deck:</b> <a href="#steam-deck">' . rocH($deck['label']) . '</a> (Valve\'s rating).</li>' : '')
        . '</ul><p class="gp-src" style="margin-top:.6rem">When Steam publishes the requirements, this page fills in by itself on our next data update.</p></section>';
}
$m .= $qa;
// The owner's own text about this game (CMS > Games > Edit, Deploy 85): plain text, a blank line = a new paragraph.
if (trim((string)($E['text'] ?? '')) !== '') {
    $m .= '<section class="gp-card"><h2>About ' . rocH($name) . '</h2>'
        . implode('', array_map(function ($p) { return '<p>' . nl2br(rocH(trim($p))) . '</p>'; }, array_filter(preg_split('/\n\s*\n/', (string)$E['text']), 'trim')))
        . '</section>';
}

// Deploy 246: our own test of this game (CMS > Games > Edit), only when it is filled in.
$m .= rocGpTestHtml((array)($E['test'] ?? []), $name);

// Deploy 200: what its publisher says about this game (roc-own-games.json, our own file).
if (!empty($g['own']) && !empty($g['html'])) $m .= '<section class="gp-card">' . $g['html'] . '</section>';

// Quick check
$opt = function (array $refs, string $pick) { $o = ''; foreach ($refs as $n => $s) $o .= '<option value="' . $s . '"' . ($n === $pick ? ' selected' : '') . '>' . rocH($n) . '</option>'; return $o; };
// Deploy 246: the answer and the official requirements come first; the checker follows them.
$checkHtml = '<section class="gp-card" id="check"><h2>Check your PC</h2>'
    . '<p>Choose the parts closest to yours (<a href="/how-we-check/">how to find your parts</a>).</p>'   // Deploy 251: the long help text was the same on every game page
    // Deploy 153: the browser can read the graphics card (WebGL); processor and RAM stay the visitor's choice.
    . '<p style="margin-top:.7rem"><button type="button" class="gp-btn s" id="gp-detect">Detect my graphics card</button> <span class="gp-src" id="gp-detect-msg"></span></p>'
    // Deploy 156: the PC is remembered in this browser (localStorage "roc_pc", shared with /what-games-can-my-pc-run/).
    . '<p class="gp-src" id="gp-saved" style="margin-top:.4rem"><a href="/what-games-can-my-pc-run/">See every game your PC can run &rarr;</a></p>'
    . '<div class="gp-check" style="margin-top:.9rem" data-req="' . rocH(json_encode(['min' => $rMin, 'rec' => $rRec, 'nr' => !empty($g['req']['nr'])])) . '">'
    . '<label>Graphics card<select data-k="gpu">' . $opt($gpus, 'GeForce GTX 1650') . '</select></label>'
    . '<label>Processor<select data-k="cpu">' . $opt($cpus, 'Intel Core i5-8400') . '</select></label>'
    . '<label>Memory (RAM)<select data-k="ram">' . implode('', array_map(function ($r) { return '<option value="' . $r . '"' . ($r === 16 ? ' selected' : '') . '>' . $r . ' GB</option>'; }, [4, 6, 8, 12, 16, 24, 32, 64])) . '</select></label>'
    . '</div><div class="gp-res" id="gp-res" aria-live="polite"></div>'
    . '<div class="gp-up" id="gp-up" hidden data-up="' . rocH(json_encode((object)$upData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"></div>'
    // Deploy 181: the players' answers (from ROC_VOTES_MIN), and the question after the player's own check.
    . rocVotesHtml(rocVotesFor($pdo, $slug))
    . (empty($g['soon']) ? '<div class="gp-vote" id="gp-vote" hidden data-game="' . rocH($slug) . '"><b>Played ' . rocH($name) . ' on this PC?</b> '
        . '<button type="button" data-v="ok">Ran well</button><button type="button" data-v="slow">Ran, but slow</button><button type="button" data-v="no">Did not run</button>'
        . '<span class="gp-vote-msg gp-src" role="status">Your answer helps other players. Only the parts you chose are saved, no name.</span></div>' : '')
    . '<div class="gp-btns"><a class="gp-btn p" rel="nofollow" href="/compatibility/?steam=' . (int)$g['appid'] . '">Full check (laptops, consoles, more parts) &rarr;</a>'
    . '<a class="gp-btn s" href="#requirements">See the requirements</a>'
    . '<a class="gp-btn s" href="/pc-upgrade-planner/">Plan an upgrade</a>'
    . '<button type="button" class="gp-btn s" data-roc-ask="' . rocH('Can my PC run ' . $name . '? My graphics card: , processor: , RAM: ') . '">Ask ROC about my PC</button></div></section>';

// Players' FPS reports (Deploy 160): published after the owner checks them (api/v1/fps-lib.php).
require_once __DIR__ . '/api/v1/fps-lib.php';
$fpsLater = '';
if (empty($g['soon']) && !$noSpecs) {   // Deploy 174: no FPS before launch; Deploy 248: none without requirements
    $fpsHtml = rocFpsSection($pdo, $slug, $name, $gpus, $cpus);
    if (strpos($fpsHtml, 'gp-fps-empty') !== false) $fpsLater = $fpsHtml; else $m .= $fpsHtml;   // Deploy 246: the form alone goes under the checker
}

// Steam Deck (Deploy 157): Valve's rating and the test results behind it.
if ($deck) {
    $m .= '<section class="gp-card" id="steam-deck"><h2>' . rocH($name) . ' on Steam Deck: ' . rocH($deck['label']) . '</h2>'
        . '<p><span class="gp-deck ' . $deck['cls'] . '">' . rocH($deck['label']) . '</span> ' . rocH($name) . ' ' . rocH($deck['say']) . '.</p>';
    $its = array_values(array_filter(array_map(function ($it) { $t = rocDeckItem((string)$it[1]); return $t !== '' ? [(int)$it[0], $t] : null; }, $deck['items'])));
    if ($its) $m .= '<ul class="gp-deck-list">' . implode('', array_map(function ($it) { return '<li class="' . ([4 => 'y', 3 => 'n', 2 => 'x'][$it[0]] ?? 'i') . '">' . rocH($it[1]) . '</li>'; }, $its)) . '</ul>';
    $m .= '<p class="gp-src" style="margin-top:.6rem">Rating from Valve\'s Steam Deck tests, as shown on the game\'s Steam page' . ($deck['t'] ? ', checked ' . gmdate('F Y', $deck['t']) : '') . '. '
        . '<a href="' . ROC_DECK_PAGE . '">All Steam Deck games</a>.</p></section>';
}

// Requirements (Deploy 248: not when Steam lists none; the box above says what is known)
if (!$noSpecs) $m .= '<section class="gp-card" id="requirements"><h2>' . rocH($name) . ' system requirements</h2><div class="gp-wrap"><table class="gp-table">'
    . '<thead><tr><th></th><th>Minimum</th>' . ($rec ? '<th>Recommended</th>' : '') . '</tr></thead><tbody>'
    . $row('OS', $min['os'] ?? '', $rec['os'] ?? '') . $row('Processor', $min['cpu'] ?? '', $rec['cpu'] ?? '') . $row('Memory', $min['ram'] ?? '', $rec['ram'] ?? '')
    . $row('Graphics', $min['gpu'] ?? '', $rec['gpu'] ?? '') . $row('Storage', $min['storage'] ?? '', $rec['storage'] ?? '')
    . '</tbody></table></div>'
    . ($rec ? '' : '<p class="gp-src" style="margin-top:.6rem">The game\'s Steam page lists only the minimum requirements.</p>')
    . ($storageOdd ? '<p class="gp-src" style="margin-top:.6rem">Steam lists more free space for the minimum (' . rocH(preg_replace('/\s*available space/i', '', $clean($min['storage']))) . ') than for the recommended settings (' . rocH(preg_replace('/\s*available space/i', '', $clean($rec['storage']))) . '): keep ' . rocH(preg_replace('/\s*available space/i', '', $storage)) . ' free to be safe.</p>' : '')
    . '<p class="gp-src" style="margin-top:.6rem">Source: the official <a href="' . rocH((string)$g['u']) . '" target="_blank" rel="noopener">' . rocH($name) . ' Steam page</a>, checked ' . gmdate('F Y', $updated) . '. <a href="/how-we-check/">How we check games</a>.</p></section>';

$m .= rocAdUnit('article');

// Which parts run it
$li = function (array $xs) { return '<ul>' . implode('', array_map(function ($x) { $p = rocGpCardPath($x); return '<li>' . ($p !== null ? '<a href="' . $p . '">' . rocH($x) . '</a>' : rocH($x)) . '</li>'; }, $xs)) . '</ul>'; };
if (!$noSpecs) {   // Deploy 248
$m .= '<section class="gp-card"><h2>Which PC runs ' . rocH($name) . '?</h2><div class="gp-parts" style="margin-top:.9rem">';   // Deploy 251: the answer is in the quick answer
if ($gpuMin) $m .= '<div><h3>Graphics card: minimum</h3>' . $li($gpuMin) . '</div>';
if ($gpuRec && $rec) $m .= '<div><h3>Graphics card: high settings</h3>' . $li($gpuRec) . '</div>';
if ($cpuMin) $m .= '<div><h3>' . ($cpuSame && $rec ? 'Processor: minimum and high settings' : 'Processor: minimum') . '</h3>' . $li($cpuMin) . '</div>';
if ($cpuRec && $rec && !$cpuSame) $m .= '<div><h3>Processor: high settings</h3>' . $li($cpuRec) . '</div>';
// Deploy 246: no "how common PCs do" percentages (worked out, not measured).
$m .= '</div>'
    . '<p class="gp-src" style="margin-top:.6rem">Parts with the same speed work too.</p></section>';
}
$m .= ($fullSpecs ? $checkHtml : '') . $fpsLater;   // Deploy 248: no overall score without all three parts

// Deploy 189 (owner): the answer as charts: graphics card chart and the requirements ladder (api/v1/game-charts-lib.php).
if (is_file(__DIR__ . '/api/v1/game-charts-lib.php')) {
    require_once __DIR__ . '/api/v1/game-charts-lib.php';
    $lad = rocGcLadder($g, $name);   // Deploy 246: no graphics card chart (worked out, not measured)
    if (!$fullSpecs) $lad = str_replace(' Check your PC above and <b style="color:#2563eb">your PC</b> shows on each scale.', '', $lad);   // Deploy 248: no checker on this page
    $m .= rocGcCss() . $lad;
}

// Deploy 162: the best graphics cards for this game.
if ($bestGpu) {
    $m .= '<section class="gp-card" id="best-gpu"><h2>Best graphics cards for ' . rocH($name) . '</h2>'
        . ($gMinNeed <= 1.8 ? '<p>' . rocH($name) . ' runs without a graphics card, on integrated graphics. If you want one anyway:</p>' : '')
        . '<div class="gp-wrap"><table class="gp-table gp-best"><thead><tr><th>Pick</th><th>Graphics cards still sold new</th><th>Why</th></tr></thead><tbody>';
    foreach ($bestGpu as $b) {
        $names = implode(' or ', array_map(function ($c) { $p = rocGpCardPath($c); return $p !== null ? '<a href="' . $p . '">' . rocH($c) . '</a>' : rocH($c); }, $b['cards']));
        $prod = '';
        if (false && $b['product']) {   // Deploy 220: no product pages or store links
            $buy = trim((string)($b['product']['affiliate_amazon'] ?? ''));
            $prod = '<br><a class="y" href="/products/' . rocH((string)$b['product']['slug']) . '/">' . rocH((string)$b['product']['title']) . '</a>'
                . (preg_match('#^https?://#i', $buy) ? ' · <a class="y" href="' . rocH($buy) . '" target="_blank" rel="sponsored nofollow noopener">Check price on Amazon</a>' : '');
        }
        $m .= '<tr><td><b>' . rocH($b['label']) . '</b></td><td>' . $names . $prod . '</td><td>' . rocH($b['why']) . '</td></tr>';
    }
    $m .= '</tbody></table></div><p class="gp-src" style="margin-top:.5rem">From the official Steam requirements and our tier scale (<a href="/how-we-check/">how we check</a>).</p></section>';
}

// Upgrade picks
if (false && $builds) {   // Deploy 220: the builds listed product pages and store links
    $m .= '<section class="gp-card" id="pc-build"><h2>PC builds for ' . rocH($name) . '</h2><p>Parts from our product guides: the lowest of each that reaches the game\'s ' . (count($builds) > 1 ? 'minimum and recommended' : 'recommended') . ' specs. Prices change every day, so Amazon shows today\'s price.</p>'
        . '<div class="gp-builds" style="margin-top:.9rem">';
    foreach ($builds as [$bt, $bd, $parts]) {
        $m .= '<div class="gp-build"><h3>' . rocH($bt) . '</h3><p class="d">' . rocH($bd) . '</p><ul>';
        foreach ($parts as $label => $pr) {
            $buy = trim((string)($pr['affiliate_amazon'] ?? ''));
            $m .= '<li>' . (!empty($pr['image']) ? '<img src="' . rocH($pr['image']) . '" alt="' . rocH($pr['image_alt'] ?: $pr['title']) . '" width="56" height="56" loading="lazy">' : '')
                . '<div><span class="k">' . rocH($label) . '</span><a class="t" href="/products/' . rocH($pr['slug']) . '/">' . rocH($pr['title']) . '</a></div>'
                . (preg_match('#^https?://#i', $buy) ? '<a class="y" href="' . rocH($buy) . '" target="_blank" rel="sponsored nofollow noopener">Amazon</a>' : '') . '</li>';
        }
        $m .= '</ul></div>';
    }
    $m .= '</div><p class="gp-note">Already have some parts? <button type="button" class="gp-link" data-roc-ask="' . rocH('Can my PC run ' . $name . '? My graphics card: , processor: , RAM: ') . '">Ask ROC</button> what to upgrade first. </p></section>';
}
if (false && $picks && !$builds) {   // Deploy 220
    $m .= '<section class="gp-card"><h2>Upgrade picks for ' . rocH($name) . '</h2><p>Parts from our product guides that reach the recommended specs.</p><div class="gp-prod" style="margin-top:.9rem">';
    foreach ($picks as [$label, $rows]) foreach ($rows as $pr) {
        $buy = trim((string)($pr['affiliate_amazon'] ?? ''));
        $m .= '<div class="gp-p">' . (!empty($pr['image']) ? '<a href="/products/' . rocH($pr['slug']) . '/"><img src="' . rocH($pr['image']) . '" alt="' . rocH($pr['image_alt'] ?: $pr['title']) . '" loading="lazy"></a>' : '')
            . '<div class="b"><span class="k">' . rocH($label) . '</span><a class="t" href="/products/' . rocH($pr['slug']) . '/">' . rocH($pr['title']) . '</a>'
            . (trim((string)($pr['best_for'] ?: $pr['short_desc'])) !== '' ? '<p class="d">' . rocH(mb_substr(strip_tags((string)($pr['best_for'] ?: $pr['short_desc'])), 0, 120)) . '</p>' : '')
            . '<div class="a"><a class="m" href="/products/' . rocH($pr['slug']) . '/">Our review</a>'
            . (preg_match('#^https?://#i', $buy) ? '<a class="y" href="' . rocH($buy) . '" target="_blank" rel="sponsored nofollow noopener">Check on Amazon</a>' : '') . '</div></div></div>';
    }
    $m .= '</div></section>';
}

// FAQ (Deploy 248: none without requirements)
if ($faqs) {
$m .= '<section class="gp-card gp-faq"><h2>' . rocH($name) . ': questions</h2>';
foreach ($faqs as $i => $f) $m .= '<details' . ($i === 0 ? ' open' : '') . '><summary>' . rocH($f[0]) . '</summary><div class="a">' . rocH($f[1]) . '</div></details>';
$m .= '</section>';
}

// Similar games
$sim = rocGpSimilar($ROOT, $g, 8);
if ($sim) {
    $m .= '<section class="gp-card"><h2>Similar games: can you run them?</h2><div class="gp-sim">';
    foreach ($sim as $s) { [$sw] = rocGpWeight($s); $m .= '<a href="' . rocGpPath($s) . '"><strong>' . rocH($s['name']) . '</strong><span>' . (int)$s['y'] . ' · ' . rocH($sw) . '</span></a>'; }
    $m .= '</div><div class="gp-btns"><a class="gp-btn s" href="/can-i-run/">All ' . number_format(count($games)) . ' games &rarr;</a></div></section>';
}
// More on the site (Deploy 82): the pages a player checking requirements needs next.
$more = [['/compatibility/?steam=' . (int)$g['appid'], 'Full PC check', 'Laptops, consoles, handhelds and more parts'],
         [ROC_GP_NOGPU, 'Games without a graphics card', 'The games a laptop with integrated graphics plays'],
         ['/what-games-can-my-pc-run/', 'Which games can my PC run?', 'Every game checked with your PC at once'],
         [ROC_DECK_PAGE, 'Steam Deck games', 'Valve\'s Verified and Playable ratings'],
         ['/pc-game-requirements-report-2026/', 'PC requirements report', 'What ' . number_format(count($games)) . ' games need, year by year'],
         $fullSpecs ? ['/fps-checker/?game=' . $g['slug'], 'FPS checker', 'Your estimated FPS in ' . $name . ' on low, medium and high'] : null,
         ['/fps-reports/', 'FPS reports', 'Real frame rates players shared, game by game'],
         ['/upcoming-pc-games/', 'Upcoming PC games', 'Requirements of games not out yet'],
         ['/bottleneck-calculator/', 'Bottleneck calculator', 'Is your graphics card or processor holding games back?'],
         (function () use ($g) { $mr = (float)($g['req']['min']['ram'] ?? 0); $gb = 16; foreach (array_keys(ROC_GP_RAM_PAGES) as $x) if ($mr > 0 && $mr <= $x) { $gb = $x; break; }
             return [ROC_GP_RAM_PAGES[$gb], 'Games for ' . $gb . ' GB RAM', 'What else runs on ' . $gb . ' GB of memory']; })(),
         ['/gaming-platforms/pc-handheld-pc/', 'PC and handheld PC hub', 'Gaming platform page'],
         ['/guides/', 'Gaming guides', 'Buying, setup and game settings, step by step'], ['/can-i-run/', 'All PC games', number_format(count($games)) . ' games with their requirements']];
$more = array_values(array_filter($more));   // Deploy 248: no FPS estimate link without requirements
// Gear pages that still need links (Deploy 116): the Can I run pages are indexed, the product pages less so.
// Deploy 246: no "Hardware comparisons" box (chairs and PC cases have nothing to do with the game).
$m .= '<section class="gp-card"><h2>More for PC players</h2><div class="gp-sim">'
    . implode('', array_map(function ($l) { return '<a href="' . rocH($l[0]) . '"' . (strpos($l[0], '?steam=') !== false ? ' rel="nofollow"' : '') . '><strong>' . rocH($l[1]) . '</strong><span>' . rocH($l[2]) . '</span></a>'; }, $more)) . '</div></section>';
// Deploy 251: the "Ask ROC" line was the same on every game page; the chat button is on every page anyway.
$m .= '</article>';

// The quick check: the same rules as ROC (graphics 50%, processor 30%, RAM 20% of the recommended; under the minimum = at most 40%; under the recommended = at most 89%).
$m .= "<script>(function(){var box=document.querySelector('.gp-check'),res=document.getElementById('gp-res');if(!box)return;var R=JSON.parse(box.getAttribute('data-req'));"
    . "function v(k){return parseFloat(box.querySelector('[data-k=\"'+k+'\"]').value)}"
    . "function run(){var have={gpu:v('gpu'),cpu:v('cpu'),ram:v('ram')},mn=R.min||{},rc=R.rec||mn,w={gpu:.5,cpu:.3,ram:.2},s=0,t=0,below=false,miss=[],rat={};"
    . "for(var k in w){var need=rc[k]||mn[k];if(need>0){rat[k]=have[k]/need;s+=w[k]*Math.min(1,have[k]/need);t+=w[k];if(have[k]<need)miss.push(k);}if(mn[k]>0&&have[k]<mn[k])below=true;}miss.sort(function(a,b){return rat[a]-rat[b]});"
    . "var p=Math.round(100*s/(t||1));if(below)p=Math.min(p,40);var room=!R.nr||(have.gpu>=(mn.gpu||0)+2&&have.cpu>=(mn.cpu||0)+2&&have.ram>=2*(mn.ram||0));if(miss.length||!room)p=Math.min(p,89);p=Math.max(5,p);"
    . "var c=p>=90?'ok':p>=70?'mid':p>40?'low':'no',txt=p>=90?'Runs on high settings (meets the recommended specs).':p>=70?'Playable on medium to high settings.':p>40?'Playable on low settings only.':'Below the minimum specs: it will not run well.';"
    . "var names={gpu:'graphics card',cpu:'processor',ram:'RAM'},up=miss.map(function(k){return names[k]});"
    . "res.className='gp-res '+c;res.innerHTML='<b>'+p+'%</b><div class=\"gp-bar\"><i style=\"width:'+p+'%\"></i></div>'+txt+(up.length?' <span class=\"gp-bn-h\">Holding you back most: '+up[0]+'.</span>':'')"
    // Deploy 162: each part against this game (bottleneck check).
    . "+'<ul class=\"gp-bn\">'+['gpu','cpu','ram'].filter(function(x){return rat[x]!==undefined}).map(function(x){var low=mn[x]>0&&have[x]<mn[x],ok=miss.indexOf(x)<0;"
    . "return '<li class=\"'+(low?'x':ok?'y':'n')+'\">'+names[x].charAt(0).toUpperCase()+names[x].slice(1)+': '+(low?'below the minimum':ok?(R.nr?'meets the minimum':'meets the recommended'):'meets the minimum, below the recommended')+'</li>'}).join('')+'</ul>';"
    // Deploy 147: the product for the first missing part (graphics card, then processor, then RAM) under the result.
    // Deploy 169: the part that holds the PC back most, always (a category page when we have no product for it),
    // with why and a link to the checker (Deploy 220: no store button), and the card's views and clicks counted (roc_upgrade_show / roc_upgrade_click).
    . "var ub=document.getElementById('gp-up');if(ub){var U=JSON.parse(ub.getAttribute('data-up')||'{}'),k=miss[0];"
    . "if(!k){ub.hidden=true;ub.removeAttribute('data-k');}else{var C={gpu:['/compatibility/','Check which graphics card you need'],cpu:['/bottleneck-calculator/','Check your processor and graphics card together'],ram:['/compatibility/','Check how much RAM you need']},"
    . "x=U[k]||{t:C[k][1],u:C[k][0],a:''},e=function(s){return String(s).replace(/[&<>\"]/g,function(ch){return{'&':'&amp;','<':'&lt;','>':'&gt;','\"':'&quot;'}[ch]})},"
    . "why=(mn[k]>0&&have[k]<mn[k])?'Your '+names[k]+' is below the minimum for this game.':'Your '+names[k]+' meets the minimum but not the recommended specs.';"
    . "ub.innerHTML='<span class=\"k\">Upgrade first: '+names[k]+'</span><span class=\"t\">'+e(x.t)+'</span><span class=\"w\">'+why+'</span><div class=\"b\">'"
    . "+'<a class=\"y\" data-c=\"roc\" href=\"'+e(x.u)+'\">'+(U[k]?'See specs on ROC':'Check my PC')+'</a></div>';ub.hidden=false;"
    . "if(ub.getAttribute('data-k')!==k){ub.setAttribute('data-k',k);if(ub.getAttribute('data-shown')&&window.rocTrack)rocTrack('roc_upgrade_show',k,x.t);}ub.setAttribute('data-shown','1');}"
    . "if(!ub.getAttribute('data-ck')){ub.setAttribute('data-ck','1');ub.addEventListener('click',function(ev){var a=ev.target.closest&&ev.target.closest('a');if(a&&window.rocTrack)rocTrack('roc_upgrade_click',ub.getAttribute('data-k')||'',a.getAttribute('data-c')||'');});}}}"
    . "var db=document.getElementById('gp-detect'),dm=document.getElementById('gp-detect-msg');if(db)db.addEventListener('click',function(){db.disabled=true;dm.textContent='Reading your graphics card…';"
    . "var go=function(){window.rocDetectGpu().then(function(d){db.disabled=false;var sel=box.querySelector('[data-k=\"gpu\"]');"
    . "if(!d||d.score===null){dm.textContent=d&&d.name?'Your browser shows \"'+d.name+'\", which we cannot rate yet: please choose the closest card.':'Your browser does not share the graphics card (Safari and some privacy settings hide it): please choose it.';return;}"
    . "var best=null,low=null;[].forEach.call(sel.options,function(o){var v=parseFloat(o.value);if(!low||v<parseFloat(low.value))low=o;if(v<=d.score&&(!best||v>parseFloat(best.value)))best=o;});best=best||low;sel.value=best.value;"
    . "dm.textContent='Found: '+d.name+(d.laptop?' (laptop versions are often a little slower)':'')+'. Set to '+best.textContent+'. Now choose your processor and RAM.';"
    . "box.dispatchEvent(new Event('change'));if(window.rocTrack)rocTrack('roc_detect_gpu',d.name,'');});};"
    . "if(window.rocDetectGpu)go();else{var sc=document.createElement('script');sc.src='/roc-detect.js?v=153';sc.onload=go;sc.onerror=function(){db.disabled=false;dm.textContent='Could not load the detector. Please choose your card.'};document.head.appendChild(sc);}});"
    . "var K='roc_pc',sv=document.getElementById('gp-saved'),sl=function(k){return box.querySelector('[data-k=\"'+k+'\"]')};"
    . "function pk(s,name,score){var o=[].filter.call(s.options,function(x){return x.text===name})[0];if(!o&&score){var b=null;[].forEach.call(s.options,function(x){var v=parseFloat(x.value);if(v<=score&&(!b||v>parseFloat(b.value)))b=x});o=b}if(o)s.selectedIndex=o.index}"
    . "function note(on){sv.innerHTML=(on?'Using your saved PC (change it above). <a href=\"#\" id=\"gp-forget\">Forget it</a> · ':'')+'<a href=\"/what-games-can-my-pc-run/\">See every game your PC can run &rarr;</a>';var f=document.getElementById('gp-forget');if(f)f.onclick=function(e){e.preventDefault();try{localStorage.removeItem(K)}catch(x){}note(false)}}"
    . "try{var P=JSON.parse(localStorage.getItem(K)||'null');if(P){pk(sl('gpu'),P.gpu,P.gs);pk(sl('cpu'),P.cpu,P.cs);if(P.ram){var ro=[].filter.call(sl('ram').options,function(x){return +x.value===+P.ram})[0];if(ro)sl('ram').value=ro.value}note(true)}}catch(e){}"
    . "box.addEventListener('change',function(){try{var g=sl('gpu'),c=sl('cpu');localStorage.setItem(K,JSON.stringify({gpu:g.options[g.selectedIndex].text,cpu:c.options[c.selectedIndex].text,ram:+sl('ram').value,gs:+g.value,cs:+c.value}));note(true)}catch(e){}});"
    . "box.addEventListener('change',function(){run();if(window.rocTrack)rocTrack('roc_quick_check',document.title.split('?')[0].replace('Can I Run ',''),(res.querySelector('b')||{}).textContent||'');});run();})();</script>";
if (function_exists('rocGcScript')) $m .= rocGcScript();   // Deploy 189: the player's PC on the charts
$m .= <<<'ROCJS'
<script>(function(){
/* Deploy 181: "Did it run on your PC?" after the player's own check (not the default parts on load). */
var box=document.querySelector('.gp-check'),vb=document.getElementById('gp-vote');if(!box||!vb)return;
var game=vb.getAttribute('data-game'),K='roc_vote_'+game,done=false;try{done=!!localStorage.getItem(K)}catch(e){}
function sel(k){var s=box.querySelector('[data-k="'+k+'"]');return s?s.options[s.selectedIndex]:null}
box.addEventListener('change',function(){if(!done)vb.hidden=false});
vb.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('button[data-v]');if(!b)return;
var g=sel('gpu'),c=sel('cpu'),r=sel('ram'),msg=vb.querySelector('.gp-vote-msg');
[].forEach.call(vb.querySelectorAll('button'),function(x){x.disabled=true});msg.textContent='Saving…';
fetch('/api/v1/game-vote.php',{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',
body:JSON.stringify({game:game,vote:b.getAttribute('data-v'),gpu:g?g.text:'',cpu:c?c.text:'',ram:r?parseInt(r.value,10):0})})
.then(function(x){return x.json().catch(function(){return{}})}).then(function(d){if(d&&d.success){done=true;try{localStorage.setItem(K,b.getAttribute('data-v'))}catch(e){}
msg.textContent='Thanks! Your answer counts for this game.';if(window.rocTrack)rocTrack('roc_game_vote',game,b.getAttribute('data-v'))}
else{msg.textContent=(d&&d.error)||'Your answer could not be saved.';[].forEach.call(vb.querySelectorAll('button'),function(x){x.disabled=false})}})
.catch(function(){msg.textContent='No connection. Please try again.';[].forEach.call(vb.querySelectorAll('button'),function(x){x.disabled=false})});});
})();</script>
ROCJS;

// Deploy 200: a game that is not on Steam names its publisher instead.
if (!empty($g['own'])) {
    $by = rocH((string)$g['by']);
    $own = ['official ' . rocH($name) . ' Steam page' => $by . ' requirements page', rocH($name) . ' Steam page</a>' => $by . ' requirements page</a>', 'the official Steam requirements' => 'the official requirements', 'official Steam requirements' => 'official requirements',
            'not named on Steam' => 'not named by ' . $by, 'Steam names no exact card' => $by . ' names no exact card', "The game's Steam page lists" => $by . ' lists', 'from Steam' => 'from ' . $by,
            '/compatibility/?steam=' . (int)$g['appid'] => '/compatibility/'];
    if (!empty($g['checked'])) $own['checked ' . gmdate('F Y', $updated)] = 'checked ' . $g['checked'];
    $h = strtr($h, $own); $m = strtr($m, $own);
    foreach ((array)($g['fix'] ?? []) as $fx) foreach (['h', 'm'] as $v) {
        $r = preg_replace((string)$fx[0], (string)$fx[1], $$v);
        if (is_string($r)) $$v = $r;
    }
}

$h = str_replace(' a Intel ', ' an Intel ', $h); $m = str_replace(' a Intel ', ' an Intel ', $m);   // Deploy 200
// Deploy 177: this page in other languages.
// Deploy 246: the language pages are gone (410), so no "Also in" links.
if (false && rocI18nOn($ROOT) && empty($g['own']) && ($ap = strrpos($m, '</article>')) !== false) $m = substr($m, 0, $ap) . '<p class="gp-src">Also in: ' . implode(' · ', array_map(function ($l) use ($g) {
    return '<a hreflang="' . $l . '" lang="' . $l . '" href="' . rocI18nPath($l, rocGpPath($g)) . '">' . rocH(rocI18n($l)['name']) . '</a>'; }, ROC_I18N_LANGS)) . '</p>' . substr($m, $ap);
rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $updated);
