<?php
/**
 * Run On Console — automatic sitemaps.
 *
 *   /sitemap.xml                          index of all sitemaps              (sitemap-render.php)
 *   /sitemaps/pages-sitemap.xml           main site pages                    (?map=pages)
 *   /sitemaps/compare-sitemap.xml         every /compare/ page (Deploy 251; products-sitemap.xml is the old name)
 *   /sitemaps/categories-sitemap.xml      every category page                (?map=categories)
 *   /sitemaps/blogs-sitemap.xml           published blogs      -> blog-render.php
 *   /sitemaps/news-sitemap.xml            news, last 2 days    -> blog-render.php?news=1
 *   /sitemaps/cms-pages-sitemap.xml       CMS pages (indexed)  -> page-render.php
 *
 * Pages, products and categories are read from the built website folders, so a new
 * product or category page is listed as soon as it exists. Never listed:
 *   - login, sign-up, forgot/reset password, email verification (/auth/…)
 *   - profile, admin, CMS, API
 *   - any page whose HTML says noindex (e.g. the 404 page)
 */

declare(strict_types=1);

const ROC_SM_BASE = 'https://runonconsole.com';
const ROC_SM_PRIVATE = ['auth', 'profile', 'admin', 'cms', 'api', 'agent', 'cms-templates', 'uploads', 'images',
                        'assets', 'STEP-B', 'migrations', 'cgi-bin', '.well-known', 'sitemaps', '404', 'blogs'];

$root = __DIR__;
$map = (string)($_GET['map'] ?? '');

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=600');
header('X-Robots-Tag: noindex');   // the sitemap file itself should not appear in search results

function rocSmEsc(string $s): string { return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }

/** Page names from each built page's <title> (shown by /sitemap.xsl; search engines ignore them). */
$ROC_SM_TITLES = [];
const ROC_SM_STYLE = '<?xml-stylesheet type="text/css" href="/sitemap.css"?>';

/** Deploy 161: the database (once), for the real dates below. Null when it cannot be reached. */
function rocSmPdo(string $root): ?PDO {
    static $done = false, $pdo = null;
    if ($done) return $pdo;
    $done = true;
    try {
        ob_start();
        if (!defined('ROC_NO_SESSION')) define('ROC_NO_SESSION', 1);
        require_once $root . '/api/v1/config.php';
        ob_end_clean();
        $pdo = function_exists('getDBConnection') ? (getDBConnection() ?: null) : null;
    } catch (\Throwable $e) {
        while (ob_get_level() > 0) ob_end_clean();
        $pdo = null;
    }
    // config.php is shared with the API (session, no-cache headers): undo that for the sitemap.
    if (!headers_sent()) {
        foreach (['Set-Cookie', 'Expires', 'Pragma', 'Cache-Control', 'Access-Control-Allow-Origin', 'Access-Control-Allow-Credentials'] as $h) header_remove($h);
        header('Cache-Control: public, max-age=600');
        header('Content-Type: application/xml; charset=utf-8');   // config.php says JSON
        header('X-Robots-Tag: noindex');
    }
    return $pdo;
}

/** The newest date a query returns (Unix time), 0 when there is none. */
function rocSmNewest(?PDO $pdo, string $sql): int {
    if (!$pdo) return 0;
    try { $v = (string)$pdo->query($sql)->fetchColumn(); } catch (\Throwable $e) { return 0; }
    $t = $v !== '' && strpos($v, '0000-00-00') !== 0 ? (int)strtotime($v . ' UTC') : 0;
    return $t > 0 && $t <= time() ? $t : 0;
}

/**
 * Built pages under $dir (or the site root), indexable ones only: [path => mtime].
 * Deploy 245 (owner): the scan reads every built page (12 seconds when the server's disk cache is cold), so its
 * result is kept in ~/roc-cms-cache/sitemap-built-*.json and made again only when a page may have changed:
 * a deploy (roc-deploy.sh touches ~/roc-cms-cache/site-changed), a CMS menu or announcement save (site-layer.json),
 * .htaccess, this file, or a folder of built pages gaining or losing a page.
 */
function rocSmBuilt(string $root, ?string $dir): array {
    $base = $dir === null ? $root : $root . '/' . $dir;
    if (!is_dir($base)) return [];
    $cdir = dirname($root) . '/roc-cms-cache';
    $stamp = [(int)@filemtime($cdir . '/site-changed'), (int)@filemtime($root . '/cms-templates/site-layer.json'), (int)@filemtime($root . '/.htaccess'),
              (int)@filemtime(__FILE__), (int)@filemtime($base), (int)@filemtime($root . '/products'), (int)@filemtime($root . '/categories')];
    if ($dir === null) foreach ((@scandir($root) ?: []) as $e) {
        if ($e !== '' && $e[0] !== '.' && !in_array($e, ROC_SM_PRIVATE, true) && is_dir($root . '/' . $e)) $stamp[] = $e . ':' . (int)@filemtime($root . '/' . $e);
    }
    $key = md5(json_encode($stamp));
    $file = $cdir . '/sitemap-built-' . ($dir === null ? 'root' : preg_replace('/[^a-z0-9-]/', '', $dir)) . '.json';
    $c = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (is_array($c) && ($c['key'] ?? '') === $key && is_array($c['urls'] ?? null)) {
        foreach ((array)($c['titles'] ?? []) as $p => $t) $GLOBALS['ROC_SM_TITLES'][(string)$p] = (string)$t;
        $GLOBALS['ROC_SM_CACHE'] = 'hit';
        return $c['urls'];
    }
    $urls = rocSmBuiltScan($root, $dir);
    if (is_dir($cdir) || @mkdir($cdir, 0755, true)) {
        $json = json_encode(['key' => $key, 'made' => gmdate('c'), 'urls' => $urls, 'titles' => array_intersect_key($GLOBALS['ROC_SM_TITLES'], $urls)]);
        if (is_string($json) && @file_put_contents($file . '.tmp', $json, LOCK_EX) !== false) @rename($file . '.tmp', $file);
    }
    $GLOBALS['ROC_SM_CACHE'] = 'fresh';
    return $urls;
}

/** The scan itself (rocSmBuilt keeps its result). */
function rocSmBuiltScan(string $root, ?string $dir): array {
    $base = $dir === null ? $root : $root . '/' . $dir;
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        function ($f, $k, $iter) use ($root) {
            if ($iter->hasChildren()) {
                $rel = substr($f->getPathname(), strlen($root) + 1);
                $first = explode('/', str_replace('\\', '/', $rel))[0];
                return !in_array($first, ROC_SM_PRIVATE, true);
            }
            return $f->getFilename() === 'index.html';
        }));
    foreach ($it as $f) {
        $path = str_replace('\\', '/', substr($f->getPathname(), strlen($root)));
        $path = substr($path, 0, -strlen('index.html'));
        if ($dir !== null && $path === '/' . $dir . '/') continue;   // the listing page is in pages-sitemap
        $first = explode('/', trim($path, '/'))[0] ?? '';
        if ($first !== '' && in_array($first, ROC_SM_PRIVATE, true)) continue;
        $head = (string)file_get_contents($f->getPathname(), false, null, 0, 20000);
        if (preg_match('#<meta\s+name=["\']robots["\']\s+content=["\'][^"\']*noindex#i', $head)) continue;
        if ($path === '/categories/') $path = '/gaming-platforms/';   // served by category-render.php
        if (in_array($path, ['/partnerships/', '/policy/', '/author/roc-team/', '/products/'], true)) continue;   // Deploy 246: /products/ answers 410   // these redirect (cli-gaming-platforms-url.php, cli-privacy-policy.php, cli-author-omar.php)
        $out[$path] = $f->getMTime();
        if ($path === '/') $GLOBALS['ROC_SM_TITLES'][$path] = 'Home';
        elseif (preg_match('#<title>([^<]+)</title>#i', $head, $tm)) {
            $GLOBALS['ROC_SM_TITLES'][$path] = trim(preg_replace('/\s*\|\s*Run On Console\s*$/', '', html_entity_decode($tm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }
    }
    // Root page scan also found products/ and categories/ - they have their own sitemaps.
    if ($dir === null) {
        foreach (array_keys($out) as $p) {
            if (preg_match('#^/(products|categories)/.+/$#', $p)) unset($out[$p]);
        }
    }
    ksort($out);
    return $out;
}

function rocSmUrlset(array $urls): void {
    // Deploy 213: home first, then the L1 pages, then the pages inside them.
    uksort($urls, function ($a, $b) { return (substr_count($a, '/') <=> substr_count($b, '/')) ?: strcmp($a, $b); });
    if (!headers_sent() && !empty($GLOBALS['ROC_SM_CACHE'])) header('X-ROC-Sitemap: ' . $GLOBALS['ROC_SM_CACHE']);   // Deploy 245: hit = from the kept scan
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . ROC_SM_STYLE . "\n"
       . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    $lib = __DIR__ . '/api/v1/cms/site-layer-lib.php';
    if (is_file($lib)) require_once $lib;
    foreach ($urls as $path => $mtime) {
        if (function_exists('rocLayerSitemapSkip') && rocLayerSitemapSkip(__DIR__, $path)) continue;   // CMS > Sitemap
        $t = $GLOBALS['ROC_SM_TITLES'][$path] ?? '';
        echo '  <url><loc>' . rocSmEsc(ROC_SM_BASE . $path) . '</loc><lastmod>' . gmdate('c', $mtime) . '</lastmod>'
           . ($t !== '' && ($t = rtrim((string)preg_replace(['/[\x00-\x1F]+/', '/-{2,}/'], [' ', '-'], $t), '-')) !== '' ? '<!--t:' . $t . '-->' : '') . "</url>\n";   // name for the stylesheet (Deploy 77: not roc:title)
    }
    echo "</urlset>\n";
    exit;
}

if ($map === 'pages') {
    $urls = rocSmBuilt($root, null);
    // Extra addresses added in CMS > Sitemap (pages of this site that the scan cannot see).
    $lib = $root . '/api/v1/cms/site-layer-lib.php';
    if (is_file($lib)) {
        require_once $lib;
        foreach ((array)(rocLayerLoad($root)['sitemap']['extra'] ?? []) as $e) {
            $p = (string)($e['path'] ?? '');
            if (!preg_match('#^/[a-z0-9/_.\-]*$#i', $p) || isset($urls[$p])) continue;
            $urls[$p] = (int)(strtotime((string)(rocLayerLoad($root)['updated'] ?? '')) ?: time());
            if (trim((string)($e['title'] ?? '')) !== '') $GLOBALS['ROC_SM_TITLES'][$p] = trim((string)$e['title']);
        }
    }
    // Pages served from the CMS database by blog-render.php (no built folder to scan).
    $ht = (string)@file_get_contents($root . '/.htaccess');
    if (strpos($ht, 'ROC updates BEGIN') !== false && !isset($urls['/updates/'])) { $urls['/updates/'] = rocSmNewest(rocSmPdo($root), "SELECT MAX(COALESCE(content_modified_at, updated_at, published_at)) FROM blogs WHERE status = 'published'") ?: time(); $GLOBALS['ROC_SM_TITLES']['/updates/'] = 'Updates: blogs, news and guides'; }
    rocSmUrlset($urls);
}
if ($map === 'products')   rocSmUrlset(rocSmBuilt($root, 'products'));
if ($map === 'categories') rocSmUrlset(rocSmBuilt($root, 'categories'));

/* index */
$latest = function (array $urls): int { return $urls ? max($urls) : time(); };
// Deploy 161: real dates. time() here told Google every sitemap had changed at each visit, so it stopped trusting them.
$pdo = rocSmPdo($root);
$postTime = "MAX(COALESCE(content_modified_at, updated_at, published_at))";
$children = [
    'pages'      => [$latest(rocSmBuilt($root, null)), 'Main pages'],
    'products'   => [rocSmNewest($pdo, "SELECT MAX(COALESCE(content_modified_at, updated_at, created_at)) FROM products WHERE status = 'published'"), 'Products and product categories'],
    'categories' => [rocSmNewest($pdo, "SELECT MAX(updated_at) FROM gaming_categories WHERE status = 'published'"), 'Gaming platforms'],
    'blogs'      => [rocSmNewest($pdo, "SELECT $postTime FROM blogs WHERE status = 'published' AND (category IS NULL OR (category <> 'News' AND category NOT LIKE 'Guide%'))"), 'Blog posts'],
    'news'       => [rocSmNewest($pdo, "SELECT $postTime FROM blogs WHERE status = 'published' AND category = 'News'"), 'News stories'],
];
// Deploy 251 (audit): this child lists the /compare/ pages, so it is called compare-sitemap.xml once cli-audit-251.php
// added that address to .htaccess (products-sitemap.xml keeps answering with the same list).
if (strpos((string)@file_get_contents($root . '/.htaccess'), 'sitemaps/compare-sitemap') !== false) {
    $children = ['pages' => $children['pages'], 'compare' => [$children['products'][0], 'Comparisons']] + $children;
    unset($children['products']);
}
// "Can I run it?" game pages (game-render.php, switched on by cli-game-pages.php).
// Guides (/guides/, switched on by cli-guides.php).
if (strpos((string)@file_get_contents($root . '/.htaccess'), 'ROC guides BEGIN') !== false) $children['guides'] = [rocSmNewest($pdo, "SELECT $postTime FROM blogs WHERE status = 'published' AND category LIKE 'Guide%'"), 'Guides'];
if (is_file($root . '/game-render.php') && is_file($root . '/roc-steam-games.json')) $children['games'] = [(int)filemtime($root . '/roc-steam-games.json'), 'Can I run it? game pages'];
// CMS pages (About-style pages made in the CMS) are listed only once there is at least one.
try {
    $n = $pdo ? (int)$pdo->query("SELECT COUNT(*) FROM pages WHERE status = 'published' AND (is_noindex = 0 OR is_noindex IS NULL)")->fetchColumn() : 1;
    // Deploy 211: this sitemap also lists pages made by code (GTA 6, how we check, reviews, the owner), so it counts without CMS pages too.
    if ($n > 0 || is_file($root . '/api/v1/methodology-lib.php')) $children['cms-pages'] = [rocSmNewest($pdo, "SELECT MAX(updated_at) FROM pages WHERE status = 'published'"), 'CMS pages'];
} catch (\Throwable $e) {
    $children['cms-pages'] = [0, 'CMS pages'];
}
header('Content-Type: application/xml; charset=utf-8');
header('X-Robots-Tag: noindex');
if (!empty($GLOBALS['ROC_SM_CACHE'])) header('X-ROC-Sitemap: ' . $GLOBALS['ROC_SM_CACHE']);   // Deploy 245: hit = from the kept scan
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . ROC_SM_STYLE . "\n"
   . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
// Plain sitemap index: Google reports any extra tag here as "Invalid XML tag" (sitemap.xsl names them from the address).
foreach ($children as $name => [$t, $label]) {
    echo '  <sitemap><loc>' . ROC_SM_BASE . '/sitemaps/' . $name . '-sitemap.xml</loc>' . ($t > 0 ? '<lastmod>' . gmdate('c', $t) . '</lastmod>' : '') . "</sitemap>\n";
}
echo "</sitemapindex>\n";
