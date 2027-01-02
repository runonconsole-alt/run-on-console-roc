<?php
/**
 * Run On Console — public product pages rendered from the CMS database.
 *
 *   /products/                       -> all products        (product-render.php)
 *   /category/                       -> all categories hub  (product-render.php?hub=1)
 *   /category/{category}/            -> one category or group (product-render.php?slug=...&catpage=1)
 *   /products/{category}/            -> 301 to /category/{category}/ (old address)
 *   /products/category/{slug}/       -> 301 to /category/{slug}/ (old address)
 *   /products/{slug}/                -> one product         (product-render.php?slug=...)
 *   /sitemaps/products-sitemap.xml   -> products sitemap    (product-render.php?sitemap=1)
 *
 * Same approach as blog-render.php: the site's header, footer, fonts and CSS come
 * from prerendered pages saved in /cms-templates/ by cli-product-routing.php, and
 * the React bundle is not loaded, because it only knows the products it was built
 * with. Only published products and categories are shown; is_noindex rows are
 * shown but kept out of the sitemap and marked noindex.
 */

declare(strict_types=1);

$ROOT = __DIR__;
require_once __DIR__ . '/api/v1/error-monitor.php';   // Deploy 193: crashes are written down (cron/cli-errors.php)

// Shared helpers (rocH, rocAbs, rocDate, rocTemplate, rocSendHtml, rocNotFound, rocJsonLd).
define('ROC_RENDER_LIB_ONLY', true);
require_once $ROOT . '/blog-render.php';

/** Photos the product sheet gave every product of a category (not real product photos). */
const ROC_SHARED_PRODUCT_PHOTOS = ['/images/cyber_keyboard.jpg', '/images/tactical_headset.jpg', '/images/apex_mouse.jpg',
                                   '/images/streaming_vr_gear.jpg', '/images/gaming_monitor.jpg', '/images/battlestation_pc.jpg'];

const ROC_PRODUCT_TEMPLATES = [
    'page'     => 'product-page.html',
    'list'     => 'product-list.html',
    'category' => 'product-category.html',
];

// Icons (same SVGs as the React pages). Defined before routing: top-level
// constants only exist once their line has run.
const ROC_ICON_CART = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-shopping-cart w-4 h-4"><circle cx="8" cy="21" r="1"></circle><circle cx="19" cy="21" r="1"></circle><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"></path></svg>';
const ROC_ICON_EXT  = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-external-link w-4 h-4 opacity-70"><path d="M15 3h6v6"></path><path d="M10 14 21 3"></path><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path></svg>';
const ROC_ICON_BACK = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-arrow-left w-4 h-4"><path d="m12 19-7-7 7-7"></path><path d="M19 12H5"></path></svg>';
const ROC_ICON_NEXT = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-arrow-right w-3.5 h-3.5"><path d="M5 12h14"></path><path d="m12 5 7 7-7 7"></path></svg>';

/* The two main categories, at /category/{group}/. These are the defaults: CMS > Product categories >
   "Main categories" saves names, descriptions, pictures and which category is in which group
   (cms_settings product_groups); rocGroups() returns the saved version. Categories not listed under
   pc-hardware belong to gaming-hardware. */
require_once __DIR__ . '/api/v1/cms/product-groups-lib.php';   // ROC_PRODUCT_GROUPS (defaults)

/* ------------------------------------------------------------ request */

$slug  = isset($_GET['slug']) ? strtolower(trim((string)$_GET['slug'], "/ \t\n\r")) : '';
$cat   = isset($_GET['cat']) ? strtolower(trim((string)$_GET['cat'], "/ \t\n\r")) : '';
$isMap = isset($_GET['sitemap']);
$query = isset($_GET['q']) ? trim(mb_substr((string)$_GET['q'], 0, 80)) : '';
$catPage = isset($_GET['catpage']);      // asked for at /category/{slug}/
$compare = isset($_GET['compare']) ? strtolower(trim((string)$_GET['compare'], "/ \t\n\r")) : null;   // /compare/ and /compare/{a}-vs-{b}/ (Deploy 87)
if ($compare !== null && $compare !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $compare)) rocNotFound($ROOT);

foreach ([$slug, $cat] as $s) {
    if ($s !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $s)) rocNotFound($ROOT);
}

/* ----------------------------------------------------------- database */

$pdo = null;
try {
    ob_start();
    if (!defined('ROC_NO_SESSION')) define('ROC_NO_SESSION', 1);   // Deploy 211: a public page needs no visitor session
    require_once $ROOT . '/api/v1/config.php';
    ob_end_clean();
    $pdo = function_exists('getDBConnection') ? getDBConnection() : null;
} catch (\Throwable $e) {
    while (ob_get_level() > 0) ob_end_clean();
    error_log('product-render bootstrap: ' . $e->getMessage());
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
    // Database down: serve the old static page if there is one rather than an error.
    $static = $ROOT . '/products/' . ($cat !== '' ? 'category/' . $cat . '/' : ($slug !== '' ? $slug . '/' : '')) . 'index.html';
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

$categories = rocProductCategories($pdo);
$GLOBALS['ROC_GROUPS'] = rocLoadGroups($pdo);

if ($isMap) rocProductSitemap($pdo, $categories);

if ($compare !== null) {
    require_once $ROOT . '/api/v1/cms/compare-lib.php';
    if ($compare === '') rocRenderCompareList($ROOT, $pdo, $categories);
    rocRenderCompare($ROOT, $pdo, $categories, $compare);
}

// Deploy 220 (owner, 23 Dec 2026): no affiliate links any more, so no product pages. The product list, every
// product, the category hub and the product categories answer 410 Gone (Google drops them quickly) with links
// to what is left. The comparison pages above stay.
require_once $ROOT . '/api/v1/no-shop-lib.php';
rocNoShopGonePage($ROOT);

if (isset($_GET['json']) && $slug === '' && $cat === '') rocProductsJson($pdo, $categories);

if (isset($_GET['hub'])) rocRenderCategoryHub($ROOT, $pdo, $categories);

if ($cat !== '') {
    // Old address of a category page.
    if (!isset($categories[$cat])) rocNotFound($ROOT);
    header('Location: ' . rocCategoryUrl($cat) . ($query !== '' ? '?q=' . rawurlencode($query) : ''), true, 301);
    exit;
}

if ($slug !== '' && (isset(rocGroups()[$slug]) || isset($categories[$slug]))) {
    // Categories and the two groups live at /category/{slug}/; the old /products/{slug}/ address moves there.
    if (!$catPage) { header('Location: ' . rocCategoryUrl($slug) . ($query !== '' ? '?q=' . rawurlencode($query) : ''), true, 301); exit; }
    rocRenderProductList($ROOT, $pdo, $categories, isset(rocGroups()[$slug]) ? rocProductGroup($slug, $categories) : $categories[$slug], $query);
}

if ($slug !== '' && $catPage) {
    // /category/{x}/ that is not a category: a product address typed under /category/.
    if (rocFetchProduct($pdo, $slug)) { header('Location: ' . rocProductUrl($slug), true, 301); exit; }
    rocNotFound($ROOT);
}

if ($slug !== '') {
    $product = rocFetchProduct($pdo, $slug);
    if (!$product) rocOldProductRedirect($ROOT, $slug, $pdo);
    rocRenderProduct($ROOT, $pdo, $product, $categories);
}


rocRenderProductList($ROOT, $pdo, $categories, null, $query);


/* ==================================================================== */
/*                               data                                   */
/* ==================================================================== */

/**
 * Published categories keyed by slug, in display order.
 * Uses product_categories when cli-product-routing.php has created it; before
 * that, derives categories from the products table so pages still work.
 */
function rocProductCategories(PDO $pdo): array {
    $out = [];
    try {
        $rows = $pdo->query("SELECT * FROM product_categories WHERE status = 'published' ORDER BY sort_rank, name")
                    ->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) $out[(string)$r['slug']] = $r;
        if ($out) return $out;
    } catch (\Throwable $e) { /* table not created yet */ }

    $rows = $pdo->query("SELECT * FROM products WHERE status = 'published'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $name = trim((string)($r['category'] ?? ''));
        $s = rocProductCategorySlug($r);
        if ($s === '' || isset($out[$s])) continue;
        $out[$s] = ['slug' => $s, 'name' => $name, 'description' => '', 'image' => (string)($r['image'] ?? ''),
                    'sort_rank' => 0, 'meta_title' => '', 'meta_description' => '', 'is_noindex' => 0];
    }
    return $out;
}

function rocProductCategorySlug(array $p): string {
    $s = trim((string)($p['category_slug'] ?? ''));
    if ($s !== '') return $s;
    $s = strtolower(trim((string)($p['category'] ?? '')));
    return trim((string)preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}

/** Slugs of categories hidden in the CMS: their products are hidden with them. */
function rocHiddenCategories(PDO $pdo): array {
    static $hidden = null;
    if ($hidden !== null) return $hidden;
    $hidden = [];
    try {
        foreach ($pdo->query("SELECT slug FROM product_categories WHERE status <> 'published'")->fetchAll(PDO::FETCH_COLUMN) as $s) {
            $hidden[(string)$s] = true;
        }
    } catch (\Throwable $e) { /* table not created yet */ }
    return $hidden;
}

function rocFetchProduct(PDO $pdo, string $slug): ?array {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE slug = ? AND status = 'published' LIMIT 1");
    $stmt->execute([$slug]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || isset(rocHiddenCategories($pdo)[rocProductCategorySlug($row)])) return null;
    return $row;
}

/** Published products, optionally one category, in the CMS display order. */
function rocFetchProducts(PDO $pdo, ?array $category, string $query = ''): array {
    $rows = $pdo->query("SELECT * FROM products WHERE status = 'published'")->fetchAll(PDO::FETCH_ASSOC);
    $q = mb_strtolower($query);
    $hidden = rocHiddenCategories($pdo);
    $rows = array_values(array_filter($rows, function ($p) use ($category, $q, $hidden) {
        if (isset($hidden[rocProductCategorySlug($p)])) return false;
        if ($category && isset($category['members'])) {
            if (!in_array(rocProductCategorySlug($p), $category['members'], true)) return false;
        } elseif ($category && rocProductCategorySlug($p) !== (string)$category['slug']
            && strcasecmp(trim((string)($p['category'] ?? '')), trim((string)$category['name'])) !== 0) return false;
        if ($q === '') return true;
        $hay = mb_strtolower(($p['title'] ?? '') . ' ' . ($p['brand'] ?? '') . ' ' . ($p['category'] ?? '') . ' ' . ($p['subtitle'] ?? ''));
        return rocFuzzyMatch($hay, $q);
    }));
    usort($rows, function ($a, $b) {
        $ra = (int)($a['sort_rank'] ?? 0) ?: PHP_INT_MAX;
        $rb = (int)($b['sort_rank'] ?? 0) ?: PHP_INT_MAX;
        return [rocProductCategorySlug($a), $ra, (string)$a['title']] <=> [rocProductCategorySlug($b), $rb, (string)$b['title']];
    });
    return $rows;
}

/**
 * Search that forgives small typos: every word of the query must appear in the text,
 * either as part of it or as a word one letter off (two for long words).
 */
function rocFuzzyMatch(string $hay, string $q): bool {
    $norm = function (string $t): string { return trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($t))); };
    $hay = $norm($hay);
    $words = array_filter(explode(' ', $hay));
    // Words people type that the catalog spells differently.
    $syn = ['mouse' => ['mice'], 'mice' => ['mouse'], 'headset' => ['headsets', 'audio'], 'headphone' => ['headset', 'audio'],
            'headphones' => ['headset', 'audio'], 'gpu' => ['graphics', 'rtx', 'radeon'], 'graphics' => ['gpu'], 'monitor' => ['monitors', 'display'],
            'display' => ['monitor'], 'screen' => ['monitor'], 'speaker' => ['speakers', 'soundbar'], 'mic' => ['microphone', 'wave', 'quadcast', 'seiren']];
    foreach (array_filter(explode(' ', $norm($q))) as $t) {
        $alts = array_merge([$t], $syn[$t] ?? []);
        foreach ($alts as $a) if (mb_strpos($hay, $a) !== false) continue 2;
        $len = mb_strlen($t);
        if ($len < 4) return false;
        $max = $len >= 7 ? 2 : 1;
        $hit = false;
        foreach ($words as $w) {
            // Whole word, or its start ("superlite" ~ "superligh|t").
            if (levenshtein($t, $w) <= $max || levenshtein($t, mb_substr($w, 0, $len)) <= $max) { $hit = true; break; }
        }
        if (!$hit) return false;
    }
    return true;
}

/** A Products-menu group as a category-like array; 'members' lists its category slugs. */
/** A CMS setting (cms_settings), JSON-decoded; null when not set. */
function rocPrSetting(PDO $pdo, string $key) {
    try {
        $st = $pdo->prepare('SELECT setting_value FROM cms_settings WHERE setting_key = ? LIMIT 1');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null || $v === '') ? null : json_decode((string)$v, true);
    } catch (\Throwable $e) { return null; }
}

/** The two main categories: the defaults above, with what is saved in the CMS on top. */
function rocLoadGroups(PDO $pdo): array {
    $g = ROC_PRODUCT_GROUPS;
    $saved = rocPrSetting($pdo, 'product_groups');
    if (!is_array($saved)) return $g;
    foreach ($g as $k => &$def) {
        $s = $saved[$k] ?? null;
        if (!is_array($s)) continue;
        foreach (['name', 'description', 'image'] as $f) if (isset($s[$f]) && trim((string)$s[$f]) !== '') $def[$f] = trim((string)$s[$f]);
    }
    unset($def);
    if (isset($saved['pc-hardware']['members']) && is_array($saved['pc-hardware']['members']))
        $g['pc-hardware']['members'] = array_values(array_filter(array_map('strval', $saved['pc-hardware']['members'])));
    return $g;
}
function rocGroups(): array { return $GLOBALS['ROC_GROUPS'] ?? ROC_PRODUCT_GROUPS; }

function rocProductGroup(string $slug, array $categories): array {
    $g = rocGroups()[$slug];
    $pcMembers = rocGroups()['pc-hardware']['members'];
    $members = $g['members'] ?? array_values(array_filter(array_keys($categories), function ($c) use ($pcMembers) { return !in_array($c, $pcMembers, true); }));
    $first = $categories[$members[0] ?? ''] ?? null;
    return ['slug' => $slug, 'name' => $g['name'], 'description' => $g['description'], 'members' => $members,
            'image' => ($g['image'] ?? '') ?: ($first ? ($first['image'] ?? '') : ''), 'group' => true];
}

/** Published products as JSON for the header search box (/products/?json=1). */
function rocProductsJson(PDO $pdo, array $categories): void {
    $out = [];
    foreach (rocFetchProducts($pdo, null) as $p) {
        $c = $categories[rocProductCategorySlug($p)] ?? null;
        $out[] = ['t' => (string)$p['title'], 'b' => (string)($p['brand'] ?? ''), 'c' => $c ? (string)$c['name'] : (string)($p['category'] ?? ''),
                  'u' => '/products/' . $p['slug'] . '/'];
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Amazon Associates tag saved in CMS -> Social & Amazon tag ('' when unset). */
function rocAmazonTag(PDO $pdo): string {
    static $tag = null;
    if ($tag !== null) return $tag;
    $tag = '';
    try {
        $st = $pdo->prepare("SELECT setting_value FROM cms_settings WHERE setting_key = 'amazon_tag' LIMIT 1");
        $st->execute();
        $v = trim((string)$st->fetchColumn());
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{1,62}-\d{2}$/', $v)) $tag = $v;
    } catch (\Throwable $e) {}
    return $tag;
}

/**
 * Amazon link with the store tag. roc-nav.js adds the tag in the browser too;
 * doing it here as well keeps the tag for visitors without JavaScript.
 */
function rocAmazonUrl(PDO $pdo, array $p): string {
    $url = trim((string)($p['affiliate_amazon'] ?? ''));
    if ($url === '') $url = 'https://www.amazon.com/s?k=' . rawurlencode((string)$p['title']);
    $tag = rocAmazonTag($pdo);
    $host = (string)parse_url($url, PHP_URL_HOST);
    if ($tag === '' || !preg_match('/(^|\.)amazon\.[a-z.]+$/i', $host)) return $url;
    $url = (string)preg_replace('/([?&])tag=[^&#]*&?/i', '$1', $url);
    $url = rtrim($url, '?&');
    return $url . (strpos($url, '?') === false ? '?' : '&') . 'tag=' . rawurlencode($tag);
}

/**
 * Deploy 192 (owner): Daraz affiliate link of a product (products.affiliate_daraz, set with cli-daraz.php), '' when
 * none. Only Daraz addresses (s.daraz.pk short links or daraz.pk product pages).
 */
function rocDarazUrl(array $p): string {
    $u = trim((string)($p['affiliate_daraz'] ?? ''));
    return preg_match('#^https://(?:[a-z0-9-]+\.)?daraz\.pk/[^\s"<>]*$#i', $u) ? $u : '';
}
/**
 * Visitors in Pakistan see the Daraz button first. Deploy 211: decided in the browser (its time zone), because
 * Cloudflare now keeps one copy of the page for all countries.
 */
function rocDarazFirst(): string { return '<script>(function(){try{if(Intl.DateTimeFormat().resolvedOptions().timeZone!=="Asia/Karachi")return;var d=document.getElementById("roc-daraz-buy"),a=document.getElementById("roc-main-buy");if(d&&a)a.parentNode.insertBefore(d,a);window.rocPk=1}catch(e){}})();</script>'; }

function rocProductList(array $p, string $key): array {
    $v = $p[$key] ?? null;
    if (is_string($v) && $v !== '') { $d = json_decode($v, true); if (is_array($d)) return $d; }
    return is_array($v) ? $v : [];
}

function rocProductUrl(string $slug): string { return ROC_PUBLIC_URL . '/products/' . $slug . '/'; }
function rocCategoryUrl(string $slug): string { return ROC_PUBLIC_URL . rocCatPath($slug); }
/** Address of a category or group page: /category/{slug}/ (the products themselves stay at /products/{slug}/). */
function rocCatPath(string $slug): string { return '/category/' . $slug . '/'; }

/**
 * Questions buyers ask, answered from this product's own data (specs, who it is for, the other
 * products of its category), with FAQPage structured data. No invented facts or prices.
 */
function rocProductFaq(string $title, string $catName, string $catSlug, string $bestFor, string $desc, array $specs, array $related, string $amazon, array $written = []): string {
    $qa = [];
    $list = [];
    foreach ($specs as $k => $v) { if (is_array($v)) $v = implode(', ', $v); $v = trim((string)$v); if ($v !== '' && count($list) < 6) $list[] = $k . ': ' . $v; }
    // Only real specs (a brand alone is not a spec list worth a question).
    if (count($list) >= 2) $qa[] = ['What are the main specs of the ' . $title . '?', 'The ' . $title . ' comes with ' . implode('; ', $list) . '. The full list is in the specifications above.'];
    $first = trim((string)preg_replace('/(?<=[.!?])\s.*$/s', '', $desc));
    if ($bestFor !== '' || $first !== '') {
        $qa[] = ['Who is the ' . $title . ' best for?', ($bestFor !== '' ? 'It is a good pick for ' . rtrim(lcfirst($bestFor), '.') . '. ' : '') . $first];
    }
    $names = array_map(function ($r) { return (string)$r['title']; }, array_slice($related, 0, 3));
    $qa[] = ['What are alternatives to the ' . $title . '?', $names
        ? 'Other ' . $catName . ' worth comparing: the ' . implode(', the ', $names) . '. All ' . (count($related) + 1) . ' picks are on our ' . $catName . ' page, with their specs side by side.'
        : 'See our ' . $catName . ' page for the other picks in this category.'];
    // Questions written for this product (About text, "## Common questions", Deploy 78) come after the specs one.
    if ($written) array_splice($qa, $qa && strpos($qa[0][0], 'main specs') !== false ? 1 : 0, 0, $written);
    $qa[] = ['Where can I buy the ' . $title . '?', 'The button on this page opens the ' . $title . ' on Amazon, where you can see the current price, stock and seller. Prices change often, so we do not list them here.'];
    $h = '<div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">'
        . '<h2 class="font-display font-extrabold text-base text-slate-900 uppercase tracking-wider">' . rocH($title) . ': questions buyers ask</h2>';
    foreach ($qa as [$q, $a]) {
        $ans = rocH($a);
        if ($names && strpos($q, 'alternatives') !== false) $ans = str_replace(rocH($catName) . ' page', '<a href="' . rocH(rocCatPath($catSlug)) . '" class="text-emerald-700 font-bold underline">' . rocH($catName) . ' page</a>', $ans);
        $h .= '<details class="group border border-slate-100 rounded-2xl p-4 bg-slate-50"' . ($q === $qa[0][0] ? ' open' : '') . '><summary class="font-bold text-sm text-slate-900 cursor-pointer">' . rocH($q) . '</summary>'
            . '<p class="text-xs sm:text-sm text-slate-600 leading-relaxed mt-2">' . $ans . '</p></details>';
    }
    $ld = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($x) {
        return ['@type' => 'Question', 'name' => $x[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $x[1]]];
    }, $qa)];
    $h .= '<script type="application/ld+json">' . str_replace('</', '<\/', (string)json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '</script></div>';
    return $h;
}

/**
 * Click on the product photo: it opens full size over the page (Esc, a click or the X closes it;
 * "Open picture" shows the file itself). Works with the "Choose version" photos too.
 */
function rocZoomScript(): string {
    return '<script>(function(){var m=document.getElementById("roc-main-img");if(!m)return;m.style.cursor="zoom-in";m.title="Click to zoom";'
        . 'm.addEventListener("click",function(){var src=m.currentSrc||m.src,o=document.createElement("div");'
        . 'o.setAttribute("role","dialog");o.setAttribute("aria-label",m.alt||"Product photo");'
        . 'o.style.cssText="position:fixed;inset:0;z-index:9999;background:rgba(2,6,23,.92);display:flex;align-items:center;justify-content:center;padding:16px;cursor:zoom-out";'
        . 'o.innerHTML=\'<img alt="" style="max-width:100%;max-height:88vh;background:#fff;border-radius:16px;padding:12px;object-fit:contain">\''
        . '+\'<button type="button" aria-label="Close" style="position:absolute;top:14px;right:16px;background:#fff;border:0;border-radius:999px;width:40px;height:40px;font-size:22px;font-weight:700;cursor:pointer">&times;</button>\''
        . '+\'<a target="_blank" rel="noopener" style="position:absolute;bottom:16px;left:50%;transform:translateX(-50%);background:#059669;color:#fff;font:700 13px sans-serif;padding:8px 14px;border-radius:10px;text-decoration:none">Open picture</a>\';'
        . 'o.querySelector("img").src=src;o.querySelector("img").alt=m.alt;o.querySelector("a").href=src;'
        . 'var close=function(){o.remove();document.removeEventListener("keydown",esc);},esc=function(e){if(e.key==="Escape")close();};'
        . 'o.addEventListener("click",function(e){if(e.target.tagName!=="A")close();});document.addEventListener("keydown",esc);document.body.appendChild(o);});})();</script>';
}

/**
 * "Choose version" buttons for products that come in versions (8GB / 16GB, 512GB / 1TB, ...),
 * set in CMS > Products > Versions (or api/v1/cms/product-variants.json until then). A click shows that version's photo at once and opens
 * its own page (its own price link, details and address).
 */
function rocVariantPicker(PDO $pdo, string $slug, array $categories): string {
    static $groups = null;
    // CMS > Products > Versions (cms_settings product_variants); the file is the starting list.
    if ($groups === null) {
        $saved = rocPrSetting($pdo, 'product_variants');
        $groups = is_array($saved) && isset($saved['groups']) ? (array)$saved['groups']
            : (array)(json_decode((string)@file_get_contents(__DIR__ . '/api/v1/cms/product-variants.json'), true)['groups'] ?? []);
    }
    foreach ($groups as $vs) {
        if (!in_array($slug, array_column($vs, 'slug'), true)) continue;
        $h = ''; $n = 0;
        foreach ($vs as $v) {
            $row = rocFetchProduct($pdo, (string)$v['slug']);
            if (!$row) continue;                                   // version taken off the site
            $n++;
            $img = rocProductImage($row, $categories);
            $on = $v['slug'] === $slug;
            $h .= '<a href="/products/' . rocH((string)$v['slug']) . '/" data-roc-variant-img="' . rocH($img) . '"'
                . ($on ? ' aria-current="true"' : '')
                . ' class="no-underline text-xs font-extrabold px-3 py-1.5 rounded-xl border transition-colors '
                . ($on ? 'bg-emerald-600 border-emerald-600 text-white' : 'bg-white border-slate-200 text-slate-700 hover:border-emerald-500 hover:text-emerald-700') . '">'
                . rocH((string)$v['label']) . '</a>';
        }
        if ($n < 2) return '';
        return '<div class="pt-1"><p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1.5">Choose version</p>'
            . '<div class="flex flex-wrap gap-2" data-roc-variants>' . $h . '</div></div>'
            . '<script>(function(){var b=document.querySelector("[data-roc-variants]"),m=document.getElementById("roc-main-img");if(!b||!m)return;'
            . 'b.addEventListener("click",function(e){var a=e.target.closest("a[data-roc-variant-img]");if(!a||a.getAttribute("aria-current"))return;'
            . 'm.removeAttribute("srcset");m.src=a.getAttribute("data-roc-variant-img");});'
            . '[].forEach.call(b.querySelectorAll("a[data-roc-variant-img]"),function(a){var i=new Image();i.src=a.getAttribute("data-roc-variant-img");});})();</script>';
    }
    return '';
}

/** Picture description: the one set in the CMS, or "Title - Category" (better than the bare name). */
function rocImageAlt(array $p, string $title, array $categories): string {
    $alt = trim((string)($p['image_alt'] ?? ''));
    if ($alt !== '' && $alt !== $title) return $alt;
    $cat = (string)(($categories[rocProductCategorySlug($p)]['name'] ?? null) ?: ($p['category'] ?? ''));
    return $cat !== '' ? $title . ' - ' . $cat : $title;
}

/** Amazon product photo (SiteStripe link): white background, shown whole rather than cropped. */
function rocIsAmazonImg(string $src): bool {
    return (bool)preg_match('#^(https://(ws-[a-z]+\.amazon-adsystem\.com|m\.media-amazon\.com)/|/images/products/photos/)#i', $src);
}

/**
 * Image shown for a product: its own photo when one is set in the CMS; otherwise
 * its own name card (/images/products/{slug}.webp; older sites had .svg); otherwise the category image.
 */
function rocProductImage(array $p, array $categories): string {
    $img = trim((string)($p['image'] ?? ''));
    $c = $categories[rocProductCategorySlug($p)] ?? null;
    $catImg = $c ? trim((string)($c['image'] ?? '')) : '';
    // Deploy 220 (owner): no Amazon product photos (Amazon CDN or the /images/products/photos/ copies): the site's own name card instead.
    if ($img !== '' && rocIsAmazonImg($img)) $img = '';
    if ($catImg !== '' && rocIsAmazonImg($catImg)) $catImg = '';   // some category pictures are product photos too
    if ($img !== '' && !in_array($img, ROC_SHARED_PRODUCT_PHOTOS, true) && $img !== $catImg) return $img;
    foreach (['.webp', '.svg'] as $ext) {
        $card = '/images/products/' . $p['slug'] . $ext;
        if (is_file(__DIR__ . $card)) return $card;
    }
    return $img !== '' ? $img : $catImg;
}

/**
 * Link preview image. A real product photo set in the CMS wins; otherwise the
 * 1200 x 630 JPG card (/images/products/share/{slug}.jpg), because WhatsApp,
 * LinkedIn and Facebook do not all show WebP or SVG.
 */
function rocShareImage(string $image, array $p, array $categories): string {
    $isCard = (strpos($image, '/images/products/') === 0 && strpos($image, '/images/products/photos/') !== 0) || preg_match('#^https://#', $image) && rocIsAmazonImg($image);   // Amazon pictures are small squares: use the share card
    if ($image !== '' && !$isCard && substr($image, -4) !== '.svg') return $image;
    $share = '/images/products/share/' . $p['slug'] . '.jpg';
    if (is_file(__DIR__ . $share)) return $share;
    if (substr($image, -4) !== '.svg') return $image;
    $c = $categories[rocProductCategorySlug($p)] ?? null;
    return $c ? trim((string)($c['image'] ?? '')) : '';
}

/** First title that fits in 60 characters (Google cuts longer ones). */
function rocFitTitle(array $options): string {
    // 55 characters stay inside Google's ~560 px title width.
    foreach ($options as $t) if (mb_strlen($t) <= 55) return $t;
    return end($options);
}

/** Products whose old static folder only holds a redirect stub (Phase 4 renames). */
function rocOldProductRedirect(string $root, string $slug, ?PDO $pdo = null): void {
    $stub = $root . '/products/' . $slug . '/index.php';
    if (is_file($stub)) { require $stub; exit; }
    // A product taken off the site (unpublished in the CMS) sends visitors to its category.
    if ($pdo) {
        try {
            $st = $pdo->prepare('SELECT * FROM products WHERE slug = ? LIMIT 1');
            $st->execute([$slug]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row && ($cs = rocProductCategorySlug($row)) !== '') { header('Location: ' . rocCategoryUrl($cs), true, 301); exit; }
        } catch (\Throwable $e) {}
    }
    // A product deleted from the CMS (cli-product-prune.php): its category, so no old link breaks.
    $map = json_decode((string)@file_get_contents($root . '/api/v1/cms/product-redirects.json'), true);
    if (is_array($map) && !empty($map[$slug]) && preg_match('#^/(products|category)/[a-z0-9-]*/?$#', (string)$map[$slug])) {
        $to = (string)preg_replace('#^/products/([a-z0-9-]+)/$#', '/category/$1/', (string)$map[$slug]);
        header('Location: ' . ROC_PUBLIC_URL . $to, true, 301); exit;
    }
    rocNotFound($root);
}

/* ==================================================================== */
/*                            shared markup                             */
/* ==================================================================== */

function rocProductCard(PDO $pdo, array $p, array $categories): string {
    $slug  = (string)$p['slug'];
    $title = (string)$p['title'];
    $img   = rocProductImage($p, $categories);
    $alt   = rocImageAlt($p, $title, $categories);
    $badge = trim((string)($p['badge'] ?? ''));
    $brand = trim((string)($p['brand'] ?? ''));
    $catN  = (string)(($categories[rocProductCategorySlug($p)]['name'] ?? null) ?: ($p['category'] ?? ''));
    $sub   = trim((string)($p['subtitle'] ?? '')) ?: trim((string)($p['short_desc'] ?? ''));
    return '<div class="transition-shadow duration-300 will-change-transform game-card flex flex-col justify-between group p-5 space-y-4"><div class="space-y-3">'
        . '<a href="/products/' . rocH($slug) . '/" class="relative block h-44 rounded-2xl overflow-hidden bg-slate-950 border border-slate-800 shadow-sm">'
        . ($img !== '' ? '<img src="' . rocH($img) . '" alt="' . rocH($alt) . '" width="400" height="300" loading="lazy" decoding="async" class="w-full h-full ' . (rocIsAmazonImg($img) ? 'object-contain bg-white p-3' : 'object-cover opacity-90') . ' group-hover:scale-105 transition-transform duration-500"/>' : '')
        . ($badge !== '' ? '<span class="absolute top-2.5 left-2.5 max-w-[80%] truncate bg-emerald-600 text-white text-[9px] font-extrabold px-2.5 py-0.5 rounded-full uppercase shadow-sm">' . rocH($badge) . '</span>' : '')
        . ($brand !== '' ? '<span class="absolute bottom-2.5 left-2.5 bg-slate-900/90 text-white text-[10px] font-extrabold px-2 py-0.5 rounded backdrop-blur-xs">' . rocH($brand) . '</span>' : '')
        . '</a><div>'
        . '<span class="text-[10px] font-bold text-emerald-600 uppercase tracking-wider block">' . rocH($catN) . '</span>'
        . '<h3 class="font-display font-extrabold text-sm sm:text-base text-slate-900 leading-snug"><a href="/products/' . rocH($slug) . '/" class="text-slate-900 group-hover:text-emerald-600 transition-colors no-underline">' . rocH($title) . '</a></h3>'
        . ($sub !== '' ? '<p class="text-[11px] text-slate-500 line-clamp-2 mt-1">' . rocH($sub) . '</p>' : '')
        . '</div></div>'
        . '<div class="pt-3 border-t border-slate-100 space-y-2">'
        . '<a href="' . rocH(rocAmazonUrl($pdo, $p)) . '" target="_blank" rel="sponsored nofollow noopener noreferrer" aria-label="Check price of ' . rocH($title) . ' on Amazon" class="bg-emerald-600 hover:bg-emerald-700 text-white font-display font-extrabold text-xs py-2.5 px-3 rounded-xl flex items-center justify-center gap-1.5 shadow-md shadow-emerald-600/20 transition-all hover:scale-102 no-underline">'
        . ROC_ICON_CART . '<span>Check price on Amazon</span>' . ROC_ICON_EXT . '</a>'
        . '</div></div>';
}

/** Words that name a category's products, to find blog posts about them (a function: constants
    below the routing code do not exist yet when a page is drawn). */
function rocCatWords(): array { return ['gpu' => ['graphics card', 'gpu'], 'cpu' => ['processor', 'cpu'], 'ram' => ['ram', 'memory'], 'cases' => ['pc case'],
    'monitors' => ['monitor'], 'speakers' => ['speaker'], 'keyboards' => ['keyboard'], 'mice' => ['mouse', 'mice'],
    'audio' => ['headset', 'headphone', 'microphone'], 'chairs' => ['chair'], 'handhelds' => ['handheld'], 'laptops' => ['laptop']]; }

/** Gaming platforms where a category's products are used (links both ways with the platform pages). */
function rocCatPlatforms(): array { return [
    'gpu' => ['pc-handheld-pc', 'vr-ar'], 'cpu' => ['pc-handheld-pc'], 'ram' => ['pc-handheld-pc'], 'cases' => ['pc-handheld-pc'],
    'monitors' => ['pc-handheld-pc', 'sony-playstation', 'microsoft-xbox', 'cloud-gaming'], 'speakers' => ['pc-handheld-pc', 'smart-tv-streaming'],
    'keyboards' => ['pc-handheld-pc', 'cloud-gaming'], 'mice' => ['pc-handheld-pc', 'cloud-gaming'],
    'audio' => ['sony-playstation', 'microsoft-xbox', 'nintendo-home', 'pc-handheld-pc'], 'chairs' => ['sony-playstation', 'microsoft-xbox', 'pc-handheld-pc'],
    'handhelds' => ['pc-handheld-pc', 'nintendo-handhelds', 'sony-handhelds', 'retro-handheld-brands'], 'laptops' => ['pc-handheld-pc'],
]; }

/** Links from a category to the rest of the site: guides about it, its gaming platforms, the game checker. */
function rocCatLinks(PDO $pdo, string $catSlug): array {
    $links = [];
    $words = rocCatWords()[$catSlug] ?? [];
    if ($words) {
        try {
            $w = implode(' OR ', array_fill(0, count($words), 'LOWER(title) LIKE ?'));
            $st = $pdo->prepare("SELECT title, slug, category FROM blogs WHERE status = 'published' AND (category IS NULL OR category <> 'News') AND ({$w}) ORDER BY published_at DESC LIMIT 3");
            $st->execute(array_map(function ($x) { return '%' . $x . '%'; }, $words));
            // Guides live at /guides/ (Deploy 70): link there, not to the old /blogs/ address that redirects.
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $b) $links[] = [(preg_match('/^guides?\s*(:.*)?$/i', trim((string)$b['category'])) ? '/guides/' : '/blogs/') . $b['slug'] . '/', (string)$b['title'], 'Guide'];
        } catch (\Throwable $e) {}
    }
    $plats = rocCatPlatforms()[$catSlug] ?? [];
    if ($plats) {
        try {
            $st = $pdo->prepare("SELECT slug, title FROM gaming_categories WHERE status = 'published' AND slug IN (" . implode(',', array_fill(0, count($plats), '?')) . ')');
            $st->execute($plats);
            $t = []; foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $t[$r['slug']] = $r['title'];
            foreach ($plats as $s) if (isset($t[$s])) $links[] = ['/gaming-platforms/' . $s . '/', $t[$s], 'Gaming platform page'];
        } catch (\Throwable $e) {}
    }
    if (in_array($catSlug, ['gpu', 'cpu', 'ram', 'laptops', 'handhelds'], true))
        $links[] = ['/compatibility/', 'Can I run it?', 'Check 12,000+ PC games against your hardware'];
    return $links;
}

/** A box of links (url, title, note). */
function rocLinkBox(string $heading, array $links): string {
    if (!$links) return '';
    $h = '<div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-3"><h2 class="font-display font-extrabold text-base text-slate-900 uppercase tracking-wider">' . rocH($heading) . '</h2>'
        . '<div class="grid grid-cols-1 sm:grid-cols-2 gap-3">';
    foreach ($links as [$u, $t, $s]) $h .= '<a href="' . rocH($u) . '" class="block border border-slate-200 hover:border-emerald-500 rounded-2xl p-4 no-underline group"><div class="font-bold text-sm text-slate-900 group-hover:text-emerald-700">' . rocH($t) . ' &rarr;</div><div class="text-[11px] text-slate-500 mt-0.5">' . rocH($s) . '</div></a>';
    return $h . '</div></div>';
}

/** "About this product" text (## headings, - lists) as HTML; the first mention of the category links to its page. */
function rocAboutHtml(string $text, string $catName, string $catSlug): string {
    $out = ''; $linked = false;
    $link = function (string $s) use (&$linked, $catName, $catSlug): string {
        $s = rocH($s);
        if ($linked || $catName === '') return $s;
        $n = rocH($catName);
        $pos = stripos($s, $n);
        if ($pos === false) return $s;
        $linked = true;
        return substr($s, 0, $pos) . '<a href="' . rocH(rocCatPath($catSlug)) . '" class="text-emerald-700 font-bold underline">' . substr($s, $pos, strlen($n)) . '</a>' . substr($s, $pos + strlen($n));
    };
    foreach (preg_split('/\n\s*\n/', trim(str_replace("\r\n", "\n", $text))) as $block) {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), 'strlen'));
        if (!$lines) continue;
        $items = [];
        foreach ($lines as $l) {
            if (strpos($l, '## ') === 0) { $out .= '<h3 class="font-display font-extrabold text-base text-slate-900 pt-2">' . rocH(substr($l, 3)) . '</h3>'; continue; }
            if (preg_match('/^[-•]\s+(.*)$/u', $l, $mm)) { $items[] = $mm[1]; continue; }
            if ($items) { $out .= '<ul class="list-disc pl-5 space-y-1">' . implode('', array_map(function ($x) use ($link) { return '<li>' . $link($x) . '</li>'; }, $items)) . '</ul>'; $items = []; }
            $out .= '<p>' . $link($l) . '</p>';
        }
        if ($items) $out .= '<ul class="list-disc pl-5 space-y-1">' . implode('', array_map(function ($x) use ($link) { return '<li>' . $link($x) . '</li>'; }, $items)) . '</ul>';
    }
    return $out;
}

/**
 * Below the product: About (long text from the CMS), pros and cons, the price box (no fixed price:
 * Amazon shows the current one) and links to related pages on the site.
 */
/**
 * The About text split in two: [text above the questions, [[question, answer], ...]].
 * The questions ("## Common questions", then "Q: ..." / "A: ..." blocks) are shown in the FAQ box.
 */
function rocAboutSplit(string $text): array {
    $text = str_replace("\r\n", "\n", $text);
    $i = strpos($text, "\n## Common questions");
    if ($i === false && strpos($text, '## Common questions') === 0) $i = 0;
    if ($i === false) return [$text, []];
    $qa = [];
    if (preg_match_all('/^Q:\s*(.+?)\s*\nA:\s*(.+?)\s*(?=\n\s*\n|\n##|\z)/ms', substr($text, $i), $m, PREG_SET_ORDER))
        foreach ($m as $x) $qa[] = [trim($x[1]), trim((string)preg_replace('/\s+/', ' ', $x[2]))];
    return [rtrim(substr($text, 0, $i)), $qa];
}

function rocProductAbout(PDO $pdo, array $p, string $title, string $catName, string $catSlug, string $amazon): string {
    $about = rocAboutSplit(trim((string)($p['summary'] ?? '')))[0];
    if (trim($about) === trim((string)($p['short_desc'] ?? '')) || mb_strlen($about) < 200) $about = '';
    $pros = rocProductList($p, 'pros'); $cons = rocProductList($p, 'cons');
    $h = '';
    if ($about !== '') {
        $h .= '<div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-3 text-sm text-slate-700 leading-relaxed">'
            . '<h2 class="font-display font-extrabold text-base text-slate-900 uppercase tracking-wider">About the ' . rocH($title) . '</h2>'
            . rocAboutHtml($about, $catName, $catSlug) . '</div>';
    }
    if ($pros || $cons) {
        $col = function (array $l, string $head, string $tone, string $mark): string {
            if (!$l) return '';
            return '<div class="bg-' . $tone . '-50 border border-' . $tone . '-200 rounded-2xl p-5"><h3 class="font-display font-extrabold text-sm text-slate-900 mb-2">' . $head . '</h3><ul class="space-y-2 text-xs sm:text-sm text-slate-700">'
                . implode('', array_map(function ($x) use ($mark) { return '<li class="flex gap-2"><span aria-hidden="true">' . $mark . '</span><span>' . rocH(is_array($x) ? implode(' ', $x) : (string)$x) . '</span></li>'; }, $l)) . '</ul></div>';
        };
        $h .= '<div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4"><h2 class="font-display font-extrabold text-base text-slate-900 uppercase tracking-wider">' . rocH($title) . ' pros and cons</h2>'
            . '<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">' . $col($pros, 'What we like', 'emerald', '✓') . $col($cons, 'Keep in mind', 'rose', '–') . '</div></div>';
    }
    // Price: never a fixed number on the page (Amazon prices change all the time).
    $h .= '<div class="bg-slate-900 text-white rounded-3xl p-6 sm:p-8 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">'
        . '<div><h2 class="font-display font-extrabold text-base uppercase tracking-wider">' . rocH($title) . ' price</h2>'
        . '<p class="text-xs sm:text-sm text-slate-300 mt-1">Prices and deals change every day, so we do not show a fixed price. Amazon shows today\'s price, stock and delivery.</p></div>'
        . '<a href="' . rocH($amazon) . '" target="_blank" rel="sponsored nofollow noopener noreferrer" class="shrink-0 bg-emerald-500 hover:bg-emerald-600 text-slate-950 font-display font-extrabold text-sm py-3 px-5 rounded-xl flex items-center gap-2 no-underline">'
        . ROC_ICON_CART . '<span>See today\'s price</span></a></div>';
    // Related pages on the site.
    $links = [];
    $g = rocGroupOf($catSlug);
    $links[] = [rocCatPath($catSlug), 'All ' . $catName, 'Compare every pick in this category'];
    $links[] = [rocCatPath($g), rocGroups()[$g]['name'], 'The whole ' . rocGroups()[$g]['name'] . ' category'];
    $links = array_merge($links, rocCatLinks($pdo, $catSlug));
    return $h . rocLinkBox('Related on Run On Console', $links);
}

/** The Products-menu group a category belongs to. */
function rocGroupOf(string $catSlug): string {
    return in_array($catSlug, rocGroups()['pc-hardware']['members'], true) ? 'pc-hardware' : 'gaming-hardware';
}

function rocBreadcrumbLd(array $items): string {
    $list = [];
    foreach ($items as $i => [$name, $url]) {
        $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $url];
    }
    return rocJsonLd(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list]);
}

function rocHeadMeta(string $title, string $desc, string $url, string $image, string $robots, string $ogType = 'website', string $imageAlt = ''): string {
    $h  = '<title>' . rocH($title) . "</title>\n";
    $h .= '    <meta name="title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta name="description" content="' . rocH($desc) . "\" />\n";
    $h .= '    <meta name="robots" content="' . rocH($robots) . "\" />\n";
    $h .= '    <link rel="canonical" href="' . rocH($url) . "\" />\n";
    $h .= '    <meta property="og:type" content="' . rocH($ogType) . "\" />\n";
    $h .= '    <meta property="og:url" content="' . rocH($url) . "\" />\n";
    $h .= '    <meta property="og:title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta property="og:description" content="' . rocH($desc) . "\" />\n";
    // Deploy 251 (audit of 1 January 2027): 73 compare pages had no share picture. The site picture, as on the game pages.
    if ($image === '' && is_file(__DIR__ . '/uploads/site/home-hero.webp')) { $image = '/uploads/site/home-hero.webp'; if ($imageAlt === '') $imageAlt = 'Run On Console'; }
    if ($image !== '') {
        $h .= '    <meta property="og:image" content="' . rocH(rocAbs($image)) . "\" />\n";
        $size = strpos($image, '/') === 0 && is_file(__DIR__ . $image) ? @getimagesize(__DIR__ . $image) : false;
        if ($size) $h .= '    <meta property="og:image:width" content="' . (int)$size[0] . "\" />\n" . '    <meta property="og:image:height" content="' . (int)$size[1] . "\" />\n";
        $h .= '    <meta property="og:image:alt" content="' . rocH($imageAlt !== '' ? $imageAlt : $title) . "\" />\n";
    }
    $h .= "    <meta property=\"og:site_name\" content=\"Run On Console\" />\n";
    $h .= "    <meta name=\"twitter:card\" content=\"summary_large_image\" />\n";
    $h .= "    <meta name=\"twitter:site\" content=\"@RunOnConsole\" />\n";
    $h .= '    <meta name="twitter:title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta name="twitter:description" content="' . rocH($desc) . "\" />\n";
    if ($image !== '') $h .= '    <meta name="twitter:image" content="' . rocH(rocAbs($image)) . "\" />\n";
    return $h;
}

function rocProductModified(array $p): ?int {
    return rocDate($p['content_modified_at'] ?? null) ?? rocDate($p['updated_at'] ?? null) ?? rocDate($p['created_at'] ?? null);
}

/* ==================================================================== */
/*                            single product                            */
/* ==================================================================== */

function rocRenderProduct(string $root, PDO $pdo, array $p, array $categories): void {
    [$headTop, $bodyToMain, $mainOpen, , $afterMain] = rocTemplate($root, ROC_PRODUCT_TEMPLATES['page']);

    $slug    = (string)$p['slug'];
    $url     = rocProductUrl($slug);
    $title   = trim((string)$p['title']);
    $catSlug = rocProductCategorySlug($p);
    $cat     = $categories[$catSlug] ?? ['slug' => $catSlug, 'name' => (string)($p['category'] ?? '')];
    $catName = (string)$cat['name'];
    $brand   = trim((string)($p['brand'] ?? ''));
    $badge   = trim((string)($p['badge'] ?? ''));
    $bestFor = trim((string)($p['best_for'] ?? ''));
    $desc    = trim((string)($p['short_desc'] ?? '')) ?: trim((string)($p['summary'] ?? ''));
    $image   = rocProductImage($p, $categories);
    $alt     = rocImageAlt($p, $title, $categories);
    $specs   = rocProductList($p, 'specs_json');
    $feats   = rocProductList($p, 'features_json');
    $amazon  = rocAmazonUrl($pdo, $p);
    $mod     = rocProductModified($p);
    $noindex = !empty($p['is_noindex']);

    // A title saved with the old automatic pattern counts as automatic (it is often too long).
    $metaT = trim((string)($p['meta_title'] ?? ''));
    if ($metaT === $title . ': Specs & Where to Buy | Run On Console') $metaT = '';
    $metaT = $metaT ?: rocFitTitle([
        $title . ': Specs & Where to Buy | Run On Console',
        $title . ' Specs & Where to Buy | ROC',
        $title . ': Specs & Where to Buy',
        $title . ' Specs | Run On Console',
        $title . ' | Run On Console',
        $title,
    ]);
    $metaD = trim((string)($p['meta_description'] ?? '')) ?: rocCmsTruncatePlain($desc, 155);
    if (mb_strlen($metaD) > 155) $metaD = rocCmsTruncatePlain($metaD, 150);

    /* ---------------- head */
    $h  = rocHeadMeta($metaT, $metaD, $url, rocShareImage($image, $p, $categories), $noindex ? 'noindex, follow' : 'index, follow, max-image-preview:large', 'product', $alt);
    $h .= rocBreadcrumbLd([
        ['Home', ROC_PUBLIC_URL . '/'],
        ['Products', ROC_PUBLIC_URL . '/products/'],
        [$catName, rocCategoryUrl($catSlug)],
        [$title, $url],
    ]);
    // No price, rating or review on the page: Google reports a Product without
    // offers/review/aggregateRating as invalid, and we do not invent them. So the
    // page is an ItemPage about the product (no Product type).
    $ld = ['@context' => 'https://schema.org', '@type' => 'ItemPage', 'name' => $title, 'url' => $url, 'description' => $metaD,
           'inLanguage' => 'en', 'isPartOf' => ['@type' => 'WebSite', 'name' => 'Run On Console', 'url' => ROC_PUBLIC_URL . '/'],
           'about' => ['@type' => 'Thing', 'name' => $title, 'description' => $catName . ($brand !== '' ? ' by ' . $brand : '')]];
    if ($image !== '') $ld['primaryImageOfPage'] = ['@type' => 'ImageObject', 'url' => rocAbs($image)];
    if ($mod) $ld['dateModified'] = gmdate('c', $mod);
    $h .= rocJsonLd($ld);
    $h .= "    <script src=\"/roc-nav.js\" defer></script>\n  ";

    /* ---------------- body */
    $m  = $mainOpen . '<div class="max-w-6xl mx-auto py-6 space-y-8 animate-page-in">';
    $m .= '<nav aria-label="Breadcrumb" class="text-xs font-semibold text-slate-500 flex flex-wrap items-center gap-1.5">'
        . '<a href="/products/" class="hover:text-emerald-600 no-underline text-slate-500">Products</a><span>/</span>'
        . '<a href="' . rocH(rocCatPath($catSlug)) . '" class="hover:text-emerald-600 no-underline text-slate-500">' . rocH($catName) . '</a><span>/</span>'
        . '<span class="text-slate-800">' . rocH($title) . '</span></nav>';
    $m .= '<div class="flex items-center justify-between gap-3">'
        . '<a href="' . rocH(rocCatPath($catSlug)) . '" class="bg-white border border-slate-300 hover:border-emerald-600 text-slate-700 font-bold text-xs px-4 py-2 rounded-xl flex items-center gap-2 transition-colors shadow-sm no-underline">'
        . ROC_ICON_BACK . '<span>All ' . rocH($catName) . '</span></a></div>';

    $m .= '<div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-10 shadow-sm grid grid-cols-1 lg:grid-cols-12 gap-8">'
        . '<div class="lg:col-span-5 flex flex-col justify-center"><div class="transition-shadow duration-300 will-change-transform relative rounded-2xl overflow-hidden bg-slate-950 p-4 border border-slate-800 shadow-xl group">'
        . ($image !== '' ? '<img id="roc-main-img" width="800" height="480" src="' . rocH($image) . '" alt="' . rocH($alt) . '" class="w-full h-80 ' . (rocIsAmazonImg($image) ? 'object-contain bg-white p-4' : 'object-cover') . ' rounded-xl group-hover:scale-105 transition-transform duration-500" fetchpriority="high"/>' : '')
        . ($badge !== '' ? '<span class="absolute top-4 left-4 max-w-[85%] bg-emerald-600 text-white font-extrabold text-[10px] px-3 py-1 rounded-full uppercase tracking-wider badge-glow">' . rocH($badge) . '</span>' : '')
        . ($image !== '' ? '<span class="absolute bottom-3 right-3 bg-slate-900/80 text-white text-[10px] font-bold px-2.5 py-1 rounded-lg pointer-events-none">Click to zoom</span>' : '')
        . '</div></div>' . ($image !== '' ? rocZoomScript() : '')
        . '<div class="lg:col-span-7 space-y-5"><div>'
        . '<span class="text-xs font-bold text-emerald-600 uppercase tracking-wider">' . rocH($catName) . '</span>'
        . '<h1 class="font-display font-extrabold text-2xl sm:text-3xl text-slate-900 leading-tight mt-1">' . rocH($title) . '</h1>'
        . '<button type="button" data-roc-wl="1" aria-pressed="false" style="display:inline-flex;align-items:center;gap:4px;margin-top:10px;padding:7px 14px;border:1px solid #cbd5e1;border-radius:999px;font:700 13px Inter,Arial,sans-serif;cursor:pointer;background:#fff;color:#334155">&#9825; Save<span class="roc-wl-s"> to wishlist</span></button>'   // Deploy 195: in the HTML, no jump
        . ($brand !== '' ? '<p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">by <strong class="text-slate-700">' . rocH($brand) . '</strong></p>' : '')
        . '</div>'
        . ($bestFor !== '' ? '<div class="flex flex-wrap items-center gap-3 border-y border-slate-100 py-3"><span class="bg-emerald-50 border border-emerald-200 text-emerald-800 font-extrabold text-xs px-2.5 py-1 rounded-lg flex items-center gap-1.5">' . rocH($bestFor) . '</span></div>' : '')
        . ($desc !== '' ? '<p class="text-xs sm:text-sm text-slate-600 leading-relaxed">' . rocH($desc) . '</p>' : '');
    if ($feats) {
        $m .= '<ul class="flex flex-wrap gap-2">';
        foreach ($feats as $f) $m .= '<li class="text-[11px] font-bold text-slate-700 bg-slate-100 border border-slate-200 px-2.5 py-1 rounded-lg">' . rocH($f) . '</li>';
        $m .= '</ul>';
    }
    $m .= rocVariantPicker($pdo, (string)$p['slug'], $categories);
    // Deploy 192: the Daraz button (Pakistan), first for visitors from Pakistan.
    $daraz = rocDarazUrl($p);
    $darazBtn = $daraz === '' ? '' : '<a id="roc-daraz-buy" href="' . rocH($daraz) . '" target="_blank" rel="sponsored nofollow noopener noreferrer" aria-label="Buy ' . rocH($title) . ' on Daraz (Pakistan)" '
        . 'onclick="window.rocTrack&&rocTrack(\'roc_daraz_click\',location.pathname,\'main\')" '
        . 'class="w-full text-white font-display font-extrabold text-sm py-3.5 px-6 rounded-2xl flex items-center justify-center gap-2 shadow-lg transition-all hover:scale-102 no-underline" style="background:#f85606">'
        . ROC_ICON_CART . '<span>Buy on Daraz (Pakistan)</span>' . ROC_ICON_EXT . '</a>';
    $m .= '<div class="space-y-2 pt-2">'
        . '<a id="roc-main-buy" href="' . rocH($amazon) . '" target="_blank" rel="sponsored nofollow noopener noreferrer" aria-label="Check price of ' . rocH($title) . ' on Amazon" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-display font-extrabold text-sm py-3.5 px-6 rounded-2xl flex items-center justify-center gap-2 shadow-lg shadow-emerald-600/30 transition-all hover:scale-102 no-underline">'
        . ROC_ICON_CART . '<span>Check price &amp; stock on Amazon</span>' . ROC_ICON_EXT . '</a>' . $darazBtn . ($darazBtn !== '' ? rocDarazFirst() : '')
        . '<p class="text-[11px] text-slate-400">Prices and stock change often; the store shows the current price.</p>'
        . '</div></div></div>';

    if ($specs) {
        $m .= '<div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4">'
            . '<h2 class="font-display font-extrabold text-base text-slate-900 uppercase tracking-wider flex items-center gap-2"><span>' . rocH($title) . ' key specifications</span></h2>'
            . '<div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">';
        foreach ($specs as $k => $v) {
            if (is_array($v)) $v = implode(', ', $v);
            $m .= '<div class="flex justify-between gap-4 p-3 bg-slate-50 rounded-xl border border-slate-100">'
                . '<span class="font-bold text-slate-500 shrink-0">' . rocH($k) . ':</span>'
                . '<span class="font-semibold text-slate-900 text-right">' . rocH($v) . '</span></div>';
        }
        $m .= '</div></div>';
    }

    $m .= rocProductAbout($pdo, $p, $title, $catName, $catSlug, $amazon);

    $related = array_values(array_filter(rocFetchProducts($pdo, $cat), function ($r) use ($slug) { return $r['slug'] !== $slug; }));
    // Its comparisons (Deploy 87): "X vs Y" pages that include this product.
    if (is_file($root . '/api/v1/cms/compare-lib.php')) {
        require_once $root . '/api/v1/cms/compare-lib.php';
        $ct = rocCompareTexts($pdo); $cl = [];
        foreach (rocComparePairs($pdo) as $cs => [$x, $y]) if (($x['slug'] === $slug || $y['slug'] === $slug) && !empty($ct[$cs]['summary']) && empty($ct[$cs]['hidden']))
            $cl[] = ['/compare/' . $cs . '/', $x['title'] . ' vs ' . $y['title'], 'Which to buy'];
        if ($cl) $m .= rocLinkBox('Compare ' . $title, $cl);
    }
    $m .= rocProductFaq($title, $catName, $catSlug, $bestFor, $desc, $specs ?: [], $related, $amazon, rocAboutSplit((string)($p['summary'] ?? ''))[1]);
    if ($related) {
        $m .= '<div class="space-y-4"><div class="flex items-center justify-between gap-3">'
            . '<h2 class="font-display font-extrabold text-base text-slate-900 uppercase tracking-wider">More ' . rocH($catName) . '</h2>'
            . '<a href="' . rocH(rocCatPath($catSlug)) . '" class="text-xs font-bold text-emerald-700 hover:text-emerald-900 flex items-center gap-1 no-underline">See all ' . (count($related) + 1) . ' ' . ROC_ICON_NEXT . '</a></div>'
            . '<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">';
        foreach (array_slice($related, 0, 3) as $r) $m .= rocProductCard($pdo, $r, $categories);
        $m .= '</div></div>';
    }
    $m .= '</div>';

    // Deploy 147 (CRO): on phones the Amazon button sits at the end of the first screen and is gone after one scroll
    // down a 14-screen page; a bar at the bottom offers it again once it is out of sight (the chat button moves up).
    if ($amazon !== '') {
        $m .= '<div id="roc-sticky-buy" class="rsb" hidden><span class="t">' . rocH($title) . '</span>'
            . '<a id="roc-sticky-a" href="' . rocH($amazon) . '" target="_blank" rel="sponsored nofollow noopener noreferrer" onclick="window.rocTrack&&rocTrack(this.dataset.d?\'roc_daraz_click\':\'roc_sticky_buy\',location.pathname,this.dataset.d?\'sticky\':\'\')">Check price on Amazon</a></div>'
            . ($daraz !== '' ? '<script>(function(){var d=document.getElementById("roc-daraz-buy"),s=document.getElementById("roc-sticky-a");if(window.rocPk&&d&&s){s.href=d.href;s.dataset.d=1;s.style.background="#f85606";s.textContent="Buy on Daraz"}})();</script>' : '')
            . '<style>.rsb{position:fixed;left:0;right:0;bottom:0;z-index:2147482990;display:flex;align-items:center;gap:10px;padding:10px 14px calc(10px + env(safe-area-inset-bottom));background:#fff;border-top:1px solid #e2e8f0;box-shadow:0 -6px 20px rgba(15,23,42,.12);transform:translateY(110%);transition:transform .25s}'
            . '.rsb.on{transform:none}.rsb .t{flex:1;min-width:0;font:800 13px/1.25 Outfit,Inter,sans-serif;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
            . '.rsb a{flex:none;background:#059669;color:#fff;font:800 13px/1 Inter,sans-serif;padding:12px 14px;border-radius:12px;text-decoration:none}'
            . 'html.roc-dark .rsb{background:#0b1220;border-color:#1e293b}html.roc-dark .rsb .t{color:#e2e8f0}@media(min-width:768px){.rsb{display:none}}'
            . 'body.rsb-on #roc-chat-btn{bottom:84px}</style>'
            . '<script>(function(){var b=document.getElementById("roc-sticky-buy"),m=document.getElementById("roc-main-buy");if(!b||!m||!("IntersectionObserver" in window))return;b.hidden=false;'
            . 'new IntersectionObserver(function(e){var past=!e[0].isIntersecting&&e[0].boundingClientRect.top<0;b.classList.toggle("on",past);document.body.classList.toggle("rsb-on",past&&innerWidth<768);}).observe(m);})();</script>';
    }
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $mod);
}

/* ==================================================================== */
/*                       all products / one category                    */
/* ==================================================================== */

/**
 * /category/: every product category, in its group (PC Hardware, Gaming Hardware), with a real
 * product photo, the number of picks and a link to the category. The header's CATEGORY menu opens it.
 */
function rocRenderCategoryHub(string $root, PDO $pdo, array $categories): void {
    [$headTop, $bodyToMain, $mainOpen, , $afterMain] = rocTemplate($root, ROC_PRODUCT_TEMPLATES['list']);
    $all = rocFetchProducts($pdo, null);
    $counts = []; $photo = [];
    foreach ($all as $p) {
        $s = rocProductCategorySlug($p);
        $counts[$s] = ($counts[$s] ?? 0) + 1;
        $img = trim((string)($p['image'] ?? ''));
        if (!isset($photo[$s]) && strpos($img, '/images/products/photos/') === 0) $photo[$s] = [$img, (string)$p['title']];
    }
    $url = ROC_PUBLIC_URL . '/category/';
    $n = count(array_filter($counts));
    $title = 'Gaming & PC Hardware Categories | Run On Console';
    $desc = 'Shop gaming gear by category: PC Hardware (GPUs, CPUs, RAM, cases, monitors) and Gaming Hardware (keyboards, mice, headsets, chairs, laptops).';
    // Hero picture: the page's own picture (cli-site-images.php) or four product photos.
    $hero = is_file($root . '/uploads/site/category-hero.webp') ? '/uploads/site/category-hero.webp' : '';
    $heroAlt = 'Gaming and PC hardware categories on Run On Console';
    $tiles = [];
    foreach (['gpu', 'cpu', 'audio', 'chairs', 'keyboards', 'monitors', 'mice', 'laptops'] as $s) if (isset($photo[$s]) && count($tiles) < 4) $tiles[$s] = $photo[$s];
    foreach ($photo as $s => $ph) if (count($tiles) < 4 && !isset($tiles[$s])) $tiles[$s] = $ph;
    $first = reset($tiles);
    $h  = rocHeadMeta($title, rocCmsTruncatePlain($desc, 155), $url, $hero !== '' ? $hero : ($first ? $first[0] : ''), 'index, follow, max-image-preview:large', 'website', $hero !== '' ? $heroAlt : 'Product categories on Run On Console');
    $h .= rocBreadcrumbLd([['Home', ROC_PUBLIC_URL . '/'], ['Categories', $url]]);
    $items = []; $i = 0;
    foreach (rocGroups() as $g => $def) {
        $num = 0; foreach ($all as $p) if (rocGroupOf(rocProductCategorySlug($p)) === $g) $num++;
        $items[] = ['@type' => 'ListItem', 'position' => ++$i, 'url' => rocCategoryUrl($g), 'name' => $def['name'], 'description' => $def['description'] . ' ' . $num . ' products.'];
    }
    $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => 'Gaming & PC Hardware Categories', 'description' => $desc, 'url' => $url,
                     'inLanguage' => 'en', 'isPartOf' => ['@type' => 'WebSite', 'name' => 'Run On Console', 'url' => ROC_PUBLIC_URL . '/'],
                     'primaryImageOfPage' => rocAbs($hero !== '' ? $hero : ($first ? $first[0] : '/images/logo.png')),
                     'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => count($items), 'itemListElement' => $items]]);
    $h .= "    <script src=\"/roc-nav.js\" defer></script>\n  ";

    $m  = $mainOpen . '<div class="space-y-10 py-6 animate-page-in">';
    $m .= '<div style="--hero-img:url(/images/gaming_monitor.jpg)" class="gradient-hero-bg text-white rounded-3xl p-6 sm:p-12 shadow-2xl relative overflow-hidden border border-emerald-500/30">'
        . '<div class="absolute -top-20 -left-20 w-80 h-80 bg-emerald-400/25 rounded-full blur-3xl pointer-events-none"></div>'
        . '<div class="absolute -bottom-20 -right-20 w-80 h-80 bg-teal-400/25 rounded-full blur-3xl pointer-events-none"></div>'
        . '<div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center relative z-10"><div class="lg:col-span-7 space-y-4">'
        . '<span class="bg-emerald-400 text-slate-950 text-xs font-extrabold uppercase px-3.5 py-1.5 rounded-full tracking-wider inline-flex items-center gap-1.5">Categories</span>'
        . '<h1 class="font-display font-extrabold text-3xl sm:text-5xl text-white leading-tight">Gaming &amp; PC Hardware Categories</h1>'
        . '<p class="text-emerald-100 text-xs sm:text-sm leading-relaxed max-w-lg">Two categories: PC Hardware for building or upgrading a gaming PC, and Gaming Hardware for the gear you play with. Pick one to see its products.</p>'
        . '<div class="flex flex-wrap gap-2.5 pt-2"><span class="badge-holo-glow badge-static text-emerald-300 text-xs font-bold px-3.5 py-1.5 rounded-xl">2 categories</span>'
        . '<span class="badge-holo-glow badge-static text-emerald-300 text-xs font-bold px-3.5 py-1.5 rounded-xl">' . count($all) . ' products</span></div>'
        . '</div><div class="lg:col-span-5">';
    if ($hero !== '') {
        // The picture shows PC parts and gaming gear together: it opens every product.
        $m .= '<a href="/products/" class="block bg-slate-900/85 border-2 border-emerald-400/40 hover:border-emerald-300 rounded-3xl p-3 shadow-2xl no-underline group"><img width="1200" height="675" src="' . rocH($hero) . '" alt="' . rocH($heroAlt) . '" class="w-full rounded-2xl object-cover group-hover:opacity-90" style="aspect-ratio:16/9"/></a>';
    } else {
        $m .= '<div class="grid grid-cols-2 gap-3">';
        // Each photo opens its own category (a graphics card photo opens Graphics Cards, ...).
        foreach ($tiles as $s => [$img, $t]) $m .= '<a href="' . rocH(rocCatPath($s)) . '" class="block bg-slate-900/85 border-2 border-emerald-400/40 hover:border-emerald-300 rounded-2xl p-3 shadow-2xl no-underline group"><div class="bg-white rounded-xl h-28 overflow-hidden"><img width="400" height="300" src="' . rocH($img) . '" alt="' . rocH($t) . '" class="w-full h-full object-contain p-2 group-hover:scale-105 transition-transform"/></div>'
            . '<div class="text-[10px] text-emerald-300 font-bold mt-2">' . rocH((string)($categories[$s]['name'] ?? '')) . ' &rarr;</div></a>';
        $m .= '</div>';
    }
    $m .= '</div></div></div>';
    // The two categories, each a big card with four of its product photos.
    $m .= '<div class="grid grid-cols-1 md:grid-cols-2 gap-6">';
    foreach (rocGroups() as $g => $def) {
        $num = 0; $pics = [];
        foreach ($all as $p) {
            if (rocGroupOf(rocProductCategorySlug($p)) !== $g) continue;
            $num++;
            $img = trim((string)($p['image'] ?? ''));
            $cs = rocProductCategorySlug($p);
            if (count($pics) < 4 && strpos($img, '/images/products/photos/') === 0 && !isset($pics[$cs])) $pics[$cs] = [$img, (string)$p['title']];
        }
        if (!$num) continue;
        $m .= '<a href="' . rocCatPath($g) . '" class="group bg-white border-2 border-slate-200 hover:border-emerald-500 rounded-3xl p-5 shadow-sm hover:shadow-xl transition-all no-underline flex flex-col gap-4">'
            . '<div class="grid gap-2" style="grid-template-columns:repeat(4,minmax(0,1fr))">';
        foreach ($pics as [$img, $t]) $m .= '<div class="bg-white border border-slate-100 rounded-xl overflow-hidden" style="aspect-ratio:1/1"><img width="200" height="200" loading="lazy" src="' . rocH($img) . '" alt="' . rocH($t) . '" class="w-full h-full object-contain p-1.5 group-hover:scale-105 transition-transform"/></div>';
        $m .= '</div><div><h2 class="font-display font-extrabold text-2xl text-slate-900 group-hover:text-emerald-700">' . rocH($def['name']) . '</h2>'
            . '<p class="text-xs sm:text-sm text-slate-500 mt-1">' . rocH($def['description']) . '</p></div>'
            . '<span class="self-start bg-emerald-600 group-hover:bg-emerald-700 text-white font-display font-extrabold text-xs py-2.5 px-4 rounded-xl">See ' . $num . ' products &rarr;</span></a>';
    }
    // Every category with its count (Deploy 117): a link to each one and a short note on how picks are made,
    // so the hub is not a thin page and categories Google has not found yet get a link from it.
    $m .= '<section class="bg-white border-2 border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-5"><h2 class="font-display font-extrabold text-2xl text-slate-900">Every category</h2>'
        . '<div class="grid gap-3" style="grid-template-columns:repeat(auto-fill,minmax(210px,1fr))">';
    foreach ($categories as $cs => $cat) {
        if (empty($counts[$cs])) continue;
        $m .= '<a href="' . rocH(rocCatPath($cs)) . '" class="flex items-center justify-between gap-3 border border-slate-200 hover:border-emerald-500 rounded-2xl px-4 py-3 no-underline text-slate-900 hover:text-emerald-700 transition-all">'
            . '<span class="font-bold text-sm">' . rocH((string)($cat['name'] ?? $cs)) . '</span><span class="text-xs text-slate-500">' . (int)$counts[$cs] . ' picks</span></a>';
    }
    $m .= '</div><div class="text-sm text-slate-600 leading-relaxed space-y-3">'
        . '<p><strong class="text-slate-900">How we pick:</strong> every product on Run On Console is chosen from its published specifications, official data and independent reviews, and placed where it fits best: budget, competitive play, quiet rooms, small desks or high-end builds. Brands cannot pay for a place on these lists; a paid article is always labelled Sponsored.</p>'
        . '<p><strong class="text-slate-900">Not sure where to start?</strong> Check whether your PC can run your games with the free <a class="text-emerald-700 font-semibold underline" href="/compatibility/">Can I run it checker</a>, compare two picks side by side on the <a class="text-emerald-700 font-semibold underline" href="/compare/">comparisons page</a>, or read our <a class="text-emerald-700 font-semibold underline" href="/guides/">buying and setup guides</a>. Each product page links to Amazon, where you see the current price and stock.</p>'
        . '</div></section>';
    $m .= '</div></div>';
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, time());
}

function rocRenderProductList(string $root, PDO $pdo, array $categories, ?array $cat, string $query): void {
    [$headTop, $bodyToMain, $mainOpen, , $afterMain] = rocTemplate($root, ROC_PRODUCT_TEMPLATES[$cat ? 'category' : 'list']);

    $all = rocFetchProducts($pdo, null);
    $counts = [];
    foreach ($all as $p) { $s = rocProductCategorySlug($p); $counts[$s] = ($counts[$s] ?? 0) + 1; }
    $inScope = $cat ? rocFetchProducts($pdo, $cat) : $all;
    $shown   = $query !== '' ? rocFetchProducts($pdo, $cat, $query) : $inScope;

    // 24 products per page; "Load more" fetches the next 24 (?page=N&partial=1), and ?page=N works without JavaScript.
    $per = 24;
    $pages = max(1, (int)ceil(count($shown) / $per));
    $page = $query === '' ? min($pages, max(1, (int)($_GET['page'] ?? 1))) : 1;
    $pageItems = $query === '' ? array_slice($shown, ($page - 1) * $per, $per) : $shown;
    if (isset($_GET['partial'])) {
        $html = '';
        foreach ($pageItems as $p) $html .= rocProductCard($pdo, $p, $categories);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Robots-Tag: noindex');
        echo json_encode(['html' => $html, 'next' => $page < $pages ? $page + 1 : null, 'left' => max(0, count($shown) - $page * $per)], JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($cat) {
        $name  = (string)$cat['name'];
        $url   = rocCategoryUrl((string)$cat['slug']);
        $n     = count($inScope);
        $title = trim((string)($cat['meta_title'] ?? '')) ?: rocFitTitle(['Best ' . $name . ': ' . $n . ' Picks | Run On Console', 'Best ' . $name . ' | Run On Console', 'Best ' . $name]);
        $desc  = trim((string)($cat['meta_description'] ?? ''))
              ?: (function () use ($cat, $name, $n) {
                  // Description + count line when both fit in 155 characters, else the description alone.
                  $base = trim((string)($cat['description'] ?? '')) ?: ('Our ' . $name . ' picks.');
                  $full = $base . ' ' . $n . ' picks with what each is best for, key specs and a direct Amazon link.';
                  return mb_strlen($full) <= 155 ? $full : rocCmsTruncatePlain($base, 155);
              })();
        $heroTitle = 'Best ' . $name;
        $heroText  = trim((string)($cat['description'] ?? '')) ?: $desc;
        $heroBadge = count($inScope) . ' PICKS';
        $image = trim((string)($cat['image'] ?? ''));
        $crumbs = [['Home', ROC_PUBLIC_URL . '/'], ['Categories', ROC_PUBLIC_URL . '/category/']];
        if (empty($cat['group'])) { $g = rocGroupOf((string)$cat['slug']); $crumbs[] = [rocGroups()[$g]['name'], rocCategoryUrl($g)]; }
        $crumbs[] = [$name, $url];
        $noindex = !empty($cat['is_noindex']);
    } else {
        $url   = ROC_PUBLIC_URL . '/products/';
        [$title, $desc] = rocTemplateMeta($root, ROC_PRODUCT_TEMPLATES['list'], count($all),
            'Gaming Gear Picks by Category | Run On Console',
            'Keyboards, mice, headsets, speakers, monitors and graphics cards, each with what it is best for, key specs and a direct Amazon link.');
        $heroTitle = 'All Gaming & PC Hardware Picks';
        $heroText  = 'Every product on Run On Console in one place: graphics cards, processors, monitors, keyboards, mice, headsets, chairs, handhelds and laptops, each with what it is best for, key specs and a direct Amazon link.';
        $heroBadge = 'ALL PRODUCTS';
        $first = reset($categories);
        $image = $first ? trim((string)($first['image'] ?? '')) : '';
        $crumbs = [['Home', ROC_PUBLIC_URL . '/'], ['Products', $url]];
        $noindex = false;
    }
    // "Best of" list of this category (Deploy 90): top picks with awards, how to choose, questions.
    $best = null; $bestPicks = [];
    if ($cat && empty($cat['group']) && $query === '' && $page === 1 && is_file(__DIR__ . '/api/v1/cms/best-lib.php')) {
        require_once __DIR__ . '/api/v1/cms/best-lib.php';
        $bt = rocBestTexts($pdo)[(string)$cat['slug']] ?? null;
        if (is_array($bt) && !empty($bt['picks']) && empty($bt['hidden'])) {
            $bySlug = []; foreach ($inScope as $p) $bySlug[(string)$p['slug']] = $p;
            foreach ((array)$bt['picks'] as $pk) if (isset($bySlug[$pk['id']])) $bestPicks[] = [$pk, $bySlug[$pk['id']]];
            if (count($bestPicks) >= 2) {
                $best = $bt;
                // The page is the year's best-of list now: say so in the title (unless the CMS set one).
                if (trim((string)($cat['meta_title'] ?? '')) === '') $title = rocFitTitle(['Best ' . $name . ' ' . gmdate('Y') . ': ' . $n . ' Picks | Run On Console', 'Best ' . $name . ' ' . gmdate('Y') . ' | Run On Console', 'Best ' . $name . ' ' . gmdate('Y')]);
            }
        }
    }
    $robots = ($query !== '' || $noindex || $page > 1) ? 'noindex, follow' : 'index, follow, max-image-preview:large';
    if ($page > 1) $url .= '?page=' . $page;

    /* ---------------- head */
    $h  = rocHeadMeta($title, $desc, $url, $image, $robots);
    $h .= rocBreadcrumbLd($crumbs);
    if ($shown && $query === '') {
        $items = [];
        foreach ($pageItems as $i => $p) $items[] = ['@type' => 'ListItem', 'position' => ($page - 1) * $per + $i + 1, 'url' => rocProductUrl((string)$p['slug'])];
        $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'ItemList', 'itemListElement' => $items]);
        // The page itself, dated by its newest product change (or its best-of list), for freshness.
        $mod = (int)($best['t'] ?? 0);
        foreach ($pageItems as $p) $mod = max($mod, (int)(rocProductModified($p) ?? 0));
        $web = ['@context' => 'https://schema.org', '@type' => 'CollectionPage', '@id' => $url, 'url' => $url, 'name' => $title, 'description' => $desc,
                'isPartOf' => ['@id' => ROC_PUBLIC_URL . '/#website'], 'publisher' => ['@id' => ROC_PUBLIC_URL . '/#organization']];
        if ($mod > 0) $web['dateModified'] = gmdate('c', $mod);
        $h .= rocJsonLd($web);
    }
    if ($best && !empty($best['faq'])) $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) {
        return ['@type' => 'Question', 'name' => (string)$f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => (string)$f['a']]]; }, (array)$best['faq'])]);
    $h .= "    <script src=\"/roc-nav.js\" defer></script>\n  ";

    /* ---------------- body */
    $m  = $mainOpen . '<div class="space-y-10 py-6 animate-page-in">';
    $m .= '<div style="--hero-img:url(/images/gaming_monitor.jpg)" class="gradient-hero-bg text-white rounded-3xl p-6 sm:p-12 shadow-2xl relative overflow-hidden border border-emerald-500/30">'
        . '<div class="absolute -top-20 -left-20 w-80 h-80 bg-emerald-400/25 rounded-full blur-3xl pointer-events-none"></div>'
        . '<div class="absolute -bottom-20 -right-20 w-80 h-80 bg-teal-400/25 rounded-full blur-3xl pointer-events-none"></div>'
        . '<div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center relative z-10"><div class="lg:col-span-7 space-y-4">'
        . '<span class="bg-emerald-400 text-slate-950 text-xs font-extrabold uppercase px-3.5 py-1.5 rounded-full tracking-wider inline-flex items-center gap-1.5 badge-glow">' . rocH($heroBadge) . '</span>'
        . '<h1 class="font-display font-extrabold text-3xl sm:text-5xl text-white leading-tight">' . rocH($heroTitle) . '</h1>'
        . '<p class="text-emerald-100 text-xs sm:text-sm leading-relaxed max-w-lg">' . rocH($heroText) . '</p>'
        // Facts, not links (they only repeated what is on the page).
        . '<div class="flex flex-wrap gap-2.5 pt-2"><span class="badge-holo-glow badge-static text-emerald-300 text-xs font-bold px-3.5 py-1.5 rounded-xl flex items-center gap-1.5"><span>' . count($inScope) . ' products</span></span>'
        . '<span class="badge-holo-glow badge-static text-emerald-300 text-xs font-bold px-3.5 py-1.5 rounded-xl flex items-center gap-1.5"><span>Direct Amazon links</span></span></div>'
        . '</div><div class="lg:col-span-5 grid grid-cols-2 gap-3">';
    $tiles = !empty($cat['group']) ? array_slice(array_intersect_key($categories, array_flip($cat['members'])), 0, 4, true)
        : ($cat ? [(string)$cat['slug'] => $cat] : []);
    if (!$cat) {
        // /products/ is the products page (categories are under CATEGORY): four products with a real photo.
        $pick = []; $seen = [];
        foreach ($all as $p) {
            $cs = rocProductCategorySlug($p);
            if (isset($seen[$cs]) || strpos((string)($p['image'] ?? ''), '/images/products/photos/') !== 0) continue;
            $seen[$cs] = 1; $pick[] = $p;
            if (count($pick) === 4) break;
        }
        foreach ($pick as $p)
            $m .= '<a href="/products/' . rocH((string)$p['slug']) . '/" class="bg-slate-900/85 border-2 border-emerald-400/40 rounded-2xl p-3 backdrop-blur-md shadow-2xl group no-underline">'
                . '<div class="bg-white rounded-xl mb-2 h-28 overflow-hidden"><img width="400" height="300" src="' . rocH((string)$p['image']) . '" alt="' . rocH(rocImageAlt($p, (string)$p['title'], $categories)) . '" class="w-full h-full object-contain p-2 group-hover:scale-105 transition-transform"/></div>'
                . '<div class="text-xs font-display font-bold text-white line-clamp-1">' . rocH((string)$p['title']) . '</div>'
                . '<div class="text-[10px] text-emerald-300 font-medium">' . rocH((string)(($categories[rocProductCategorySlug($p)]['name'] ?? '') ?: ($p['category'] ?? ''))) . '</div></a>';
    }
    foreach ($tiles as $s => $c) {
        if (empty($counts[$s])) continue;
        $img = trim((string)($c['image'] ?? ''));
        $m .= '<a href="' . rocH(rocCatPath($s)) . '" class="bg-slate-900/85 border-2 border-emerald-400/40 rounded-2xl p-3 backdrop-blur-md shadow-2xl group no-underline' . (count($tiles) === 1 ? ' col-span-2' : '') . '">'
            . ($img !== '' ? '<img width="800" height="480" src="' . rocH($img) . '" alt="' . rocH($c['name']) . '" class="w-full h-28 object-cover rounded-xl mb-2 group-hover:scale-105 transition-transform"/>' : '')
            . '<div class="text-xs font-display font-bold text-white">' . rocH($c['name']) . '</div>'
            . '<div class="text-[10px] text-emerald-300 font-medium">' . $counts[$s] . ' picks</div></a>';
    }
    $m .= '</div></div></div>';

    // No category buttons: /products/ lists every product; categories are in the CATEGORY menu (/category/...).

    if ($best) {
        $m .= '<section id="top-picks" class="space-y-5 scroll-mt-24"><div class="space-y-2"><h2 class="font-display font-extrabold text-2xl text-slate-900">Our top ' . rocH(strtolower($name)) . ' picks for ' . gmdate('Y') . '</h2>'
            . '<p class="text-sm text-slate-600 leading-relaxed max-w-3xl">' . rocH((string)$best['intro']) . '</p></div><div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">';
        foreach ($bestPicks as $i => [$pk, $p]) {
            $img = rocProductImage($p, $categories);
            $m .= '<div class="bg-white border-2 ' . ($i === 0 ? 'border-emerald-400' : 'border-slate-200') . ' rounded-3xl p-5 shadow-sm flex flex-col gap-3 relative">'
                . '<span class="absolute -top-3 left-5 bg-emerald-600 text-white text-[11px] font-extrabold uppercase tracking-wider px-3 py-1 rounded-full shadow">#' . ($i + 1) . ' ' . rocH((string)$pk['award']) . '</span>'
                . '<a href="/products/' . rocH((string)$p['slug']) . '/" class="block h-40 rounded-2xl overflow-hidden bg-white border border-slate-100 mt-2">'
                . ($img !== '' ? '<img src="' . rocH($img) . '" alt="' . rocH(rocImageAlt($p, (string)$p['title'], $categories)) . '" width="400" height="300" loading="lazy" class="w-full h-full object-contain p-3"/>' : '') . '</a>'
                . '<h3 class="font-display font-extrabold text-base text-slate-900 leading-snug"><a href="/products/' . rocH((string)$p['slug']) . '/" class="text-slate-900 hover:text-emerald-700 no-underline">' . rocH((string)$p['title']) . '</a></h3>'
                . '<p class="text-sm text-slate-600 leading-relaxed">' . rocH((string)$pk['why']) . '</p>'
                . '<a href="' . rocH(rocAmazonUrl($pdo, $p)) . '" target="_blank" rel="sponsored nofollow noopener noreferrer" class="mt-auto bg-emerald-600 hover:bg-emerald-700 text-white font-display font-extrabold text-sm py-2.5 px-4 rounded-xl flex items-center justify-center gap-2 no-underline">'
                . ROC_ICON_CART . '<span>Check price on Amazon</span></a></div>';
        }
        $m .= '</div><p class="text-[11px] text-slate-400">Picked from each product\'s own specs and listing; we do not show fixed prices because they change every day.</p></section>';
    }

    $action = $cat ? rocCatPath(rawurlencode((string)$cat['slug'])) : '/products/';
    $m .= '<form method="get" action="' . rocH($action) . '" class="bg-white border border-slate-200 rounded-2xl p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3 shadow-xs" role="search">'
        . '<div class="relative flex-1 max-w-md"><input type="search" name="q" value="' . rocH($query) . '" placeholder="Search ' . rocH($cat ? strtolower((string)$cat['name']) : 'products') . '…" aria-label="Search products" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3 py-2 text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-500"/></div>'
        . ($query !== '' ? '<a href="' . rocH($action) . '" class="text-[11px] font-bold text-slate-400 hover:text-emerald-600 flex items-center gap-1 px-2 no-underline">Reset</a>' : '')
        . '</form>';

    $listH = $cat ? 'All ' . (string)$cat['name'] : 'All gaming gear';
    $m .= '<div id="all-products" class="space-y-4 scroll-mt-24"><div class="flex flex-wrap items-baseline justify-between gap-2">'
        . '<h2 class="font-display font-extrabold text-lg text-slate-900">' . rocH($listH) . '</h2>'
        . '<div class="text-xs font-bold text-slate-600">Showing <span id="roc-shown" class="text-emerald-600 font-extrabold">' . (($page - 1) * $per + count($pageItems)) . '</span> of ' . count($shown) . ' products</div></div>'
        . '<div id="roc-grid" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-6">';
    foreach ($pageItems as $p) $m .= rocProductCard($pdo, $p, $categories);
    $m .= '</div>';
    if (!$shown) $m .= '<p class="text-center text-slate-500 text-sm py-10">No products match that search.</p>';
    if ($page < $pages) {
        $left = count($shown) - $page * $per;
        $m .= '<div class="text-center pt-2"><a id="roc-more" href="' . rocH($action) . '?page=' . ($page + 1) . '" rel="next" data-roc-local data-base="' . rocH($action) . '" data-next="' . ($page + 1) . '"'
            . ' class="inline-block bg-emerald-600 hover:bg-emerald-700 text-white font-display font-extrabold text-sm py-3 px-6 rounded-xl shadow-md no-underline">'
            . 'Load more products <span data-left>(' . $left . ' more)</span></a></div>'
            . '<script>(function(){var a=document.getElementById("roc-more"),g=document.getElementById("roc-grid"),s=document.getElementById("roc-shown");if(!a||!g)return;'
            . 'a.addEventListener("click",function(e){e.preventDefault();if(a.dataset.busy)return;a.dataset.busy=1;a.style.opacity=".6";'
            . 'fetch(a.dataset.base+"?page="+a.dataset.next+"&partial=1",{headers:{Accept:"application/json"}}).then(function(r){return r.json();}).then(function(d){'
            . 'g.insertAdjacentHTML("beforeend",d.html);if(s)s.textContent=g.children.length;'
            . 'if(d.next){a.dataset.next=d.next;a.href=a.dataset.base+"?page="+d.next;a.querySelector("[data-left]").textContent="("+d.left+" more)";delete a.dataset.busy;a.style.opacity="";}'
            . 'else a.parentNode.remove();}).catch(function(){location.href=a.href;});});})();</script>';
    }
    $m .= '</div>';
    // How to choose and the questions of the best-of list (Deploy 90).
    if ($best && (!empty($best['how']) || !empty($best['faq']))) {
        $m .= '<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">';
        if (!empty($best['how'])) $m .= '<div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-3"><h2 class="font-display font-extrabold text-base text-slate-900 uppercase tracking-wider">How to choose ' . rocH(strtolower($name)) . '</h2>'
            . '<ul class="space-y-2 text-sm text-slate-700">' . implode('', array_map(function ($x) { return '<li class="flex gap-2"><span class="text-emerald-600 font-bold" aria-hidden="true">✓</span><span>' . rocH((string)$x) . '</span></li>'; }, (array)$best['how'])) . '</ul></div>';
        if (!empty($best['faq'])) {
            $m .= '<div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-3"><h2 class="font-display font-extrabold text-base text-slate-900 uppercase tracking-wider">' . rocH($name) . ': questions buyers ask</h2>';
            foreach ((array)$best['faq'] as $i => $f) $m .= '<details class="border border-slate-100 rounded-2xl p-4 bg-slate-50"' . ($i === 0 ? ' open' : '') . '><summary class="font-bold text-sm text-slate-900 cursor-pointer">' . rocH((string)$f['q']) . '</summary><p class="text-xs sm:text-sm text-slate-600 leading-relaxed mt-2">' . rocH((string)$f['a']) . '</p></details>';
            $m .= '</div>';
        }
        $m .= '</div>';
    }
    // Links to the rest of the site: guides, gaming platforms and the checker for this category (or every
    // category of a main category), so every category page is linked with the content about it.
    if ($cat && $query === '') {
        $seen = []; $all = [];
        foreach (!empty($cat['group']) ? (array)$cat['members'] : [(string)$cat['slug']] as $cs)
            foreach (rocCatLinks($pdo, $cs) as $l) if (!isset($seen[$l[0]])) { $seen[$l[0]] = 1; $all[] = $l; }
        $m .= rocLinkBox('Guides and more for ' . (string)$cat['name'], array_slice($all, 0, 8));
    } elseif (!$cat && $query === '') {
        $gs = [];
        foreach (rocGroups() as $g => $def) $gs[] = [rocCatPath($g), $def['name'], 'Browse by category'];
        $m .= rocLinkBox('Explore Run On Console', array_merge($gs, [
            ['/category/', 'All categories', 'Every product category in one place'],
            ['/compatibility/', 'Can I run it?', 'Check 12,000+ PC games against your hardware'],
            ['/gaming-platforms/', 'Gaming platforms', 'PC, PlayStation, Xbox, Nintendo and more'],
            ['/blogs/', 'Blog', 'Buying advice, comparisons and how-to articles'],
        ]));
    }
    $m .= '</div>';

    $latest = null;
    foreach ($inScope as $p) { $t = rocProductModified($p); if ($t && (!$latest || $t > $latest)) $latest = $t; }
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $latest);
}

/* ==================================================================== */
/*                               sitemap                                */
/* ==================================================================== */

/* ==================================================================== */
/*                     comparisons (Deploy 87)                          */
/* ==================================================================== */

/** /compare/{a}-vs-{b}/: two products side by side with the written verdict. */
/**
 * Deploy 250: the blog post that answers the same "X vs Y" question as a comparison page (Search Console showed
 * "asus rog ally x vs z1 extreme" split between the comparison and the blog post). Each side of the post's slug,
 * without words like "which to buy", must be part of the same side of the comparison. [path, title] or null.
 */
function rocCompareGuide(PDO $pdo, string $slug): ?array {
    if (!preg_match('/^(.+)-vs-(.+)$/', $slug, $cm)) return null;
    $fill = ['which', 'to', 'buy', 'should', 'you', 'is', 'better', 'review', 'guide', 'the', 'or', 'and', 'worth', 'it', 'a', 'for', 'one', 'pick', '2025', '2026', '2027'];
    $side = function (string $x) use ($fill) { return array_values(array_diff(explode('-', $x), $fill)); };
    $ca = explode('-', $cm[1]); $cb = explode('-', $cm[2]);
    try {
        $st = $pdo->query("SELECT slug, title, category FROM blogs WHERE status = 'published' AND (category IS NULL OR category <> 'News') AND slug LIKE '%-vs-%' ORDER BY published_at DESC LIMIT 500");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $b) {
            if (!preg_match('/^(.+?)-vs-(.+)$/', (string)$b['slug'], $bm)) continue;
            $ba = $side($bm[1]); $bb = $side($bm[2]);
            if (!$ba || !$bb) continue;
            $fit = function (array $x, array $y) { return !array_diff($x, $y); };
            if (($fit($ba, $ca) && $fit($bb, $cb)) || ($fit($ba, $cb) && $fit($bb, $ca))) {
                $guide = preg_match('/^guides?\s*(:.*)?$/i', trim((string)$b['category']));
                return [($guide ? '/guides/' : '/blogs/') . $b['slug'] . '/', (string)$b['title']];
            }
        }
    } catch (\Throwable $e) {}
    return null;
}

function rocRenderCompare(string $root, PDO $pdo, array $categories, string $slug): void {
    $pairs = rocComparePairs($pdo); $texts = rocCompareTexts($pdo);
    if (!isset($pairs[$slug])) {
        // The other order ("b-vs-a") goes to the page that exists.
        if (preg_match('/^(.+)-vs-(.+)$/', $slug, $mm) && isset($pairs[$mm[2] . '-vs-' . $mm[1]])) { header('Location: /compare/' . $mm[2] . '-vs-' . $mm[1] . '/', true, 301); exit; }
        rocNotFound($root);
    }
    $T = (array)($texts[$slug] ?? []);
    if (empty($T['summary']) || !empty($T['hidden'])) rocNotFound($root);
    [$a, $b, $catSlug] = $pairs[$slug];
    [$headTop, $bodyToMain, $mainOpen, , $afterMain] = rocTemplate($root, ROC_PRODUCT_TEMPLATES['page']);
    $catName = (string)($categories[$catSlug]['name'] ?? $catSlug);
    $an = trim((string)$a['title']); $bn = trim((string)$b['title']);
    $url = ROC_PUBLIC_URL . '/compare/' . $slug . '/';
    $mod = max((int)($T['t'] ?? 0), rocProductModified($a) ?? 0, rocProductModified($b) ?? 0);
    // Long names: shorter forms for the title only (no "Wireless"/"Gaming", the second brand dropped when it is the same).
    $short = function (string $t): string { return trim((string)preg_replace('/\s+/', ' ', preg_replace('/\b(Wireless|Gaming|Mechanical|Keyboard|Headset|Monitor|Mouse|Overclocking|Edition|Series)\b/i', '', $t))); };
    $as = $short($an); $bs = $short($bn);
    $bb = strtok($bn, ' ');
    $bs2 = strcasecmp($bb, (string)strtok($an, ' ')) === 0 ? trim(substr($bs, strlen($bb))) : $bs;
    // Deploy 250: when a blog post answers "which to buy", this page is the specs side by side and links the post,
    // so the two pages do not compete for the same search.
    $guidePost = rocCompareGuide($pdo, $slug);
    $ask = $guidePost ? ': Specs Side by Side' : ': Which to Buy?';
    $title = rocFitTitle([$an . ' vs ' . $bn . $ask . ' | Run On Console', $an . ' vs ' . $bn . $ask, $an . ' vs ' . $bn . ' | ROC', $an . ' vs ' . $bn,
                          $as . ' vs ' . $bs . ' | ROC', $as . ' vs ' . $bs, $as . ' vs ' . $bs2]);
    $desc = rocCmsTruncatePlain($an . ' vs ' . $bn . ': ' . (string)$T['summary'], 155);
    $imgA = rocProductImage($a, $categories); $imgB = rocProductImage($b, $categories);

    $faq = array_map(function ($f) { return [(string)$f['q'], (string)$f['a']]; }, (array)($T['faq'] ?? []));
    $h = rocHeadMeta($title, $desc, $url, rocShareImage($imgA, $a, $categories), 'index, follow, max-image-preview:large', 'article', $an . ' vs ' . $bn);
    // Deploy 239: the category pages left with the products (Deploy 220, 410), so the trail is Home > Comparisons > this page.
    $h .= rocBreadcrumbLd([['Home', ROC_PUBLIC_URL . '/'], ['Comparisons', ROC_PUBLIC_URL . '/compare/'], [$an . ' vs ' . $bn, $url]]);
    $h .= rocJsonLd(array_filter(['@context' => 'https://schema.org', '@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => $an . ' vs ' . $bn, 'description' => $desc,
        'dateModified' => $mod ? gmdate('c', $mod) : null, 'inLanguage' => 'en', 'isPartOf' => ['@type' => 'WebSite', 'name' => 'Run On Console', 'url' => ROC_PUBLIC_URL . '/'],
        'about' => [['@type' => 'Thing', 'name' => $an], ['@type' => 'Thing', 'name' => $bn]],
        'primaryImageOfPage' => $imgA !== '' ? ['@type' => 'ImageObject', 'url' => rocAbs($imgA)] : null], function ($v) { return $v !== null; }));
    if ($faq) $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) {
        return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]]; }, $faq)]);
    $h .= "    <script src=\"/roc-nav.js\" defer></script>\n  ";

    $card = function (array $p, string $img, string $pick) use ($pdo, $categories) {
        $t = (string)$p['title']; $bf = trim((string)($p['best_for'] ?? ''));
        return '<div class="bg-white border border-slate-200 rounded-3xl p-5 shadow-sm flex flex-col gap-3">'
            . ($img !== '' ? '<div class="block h-48 rounded-2xl overflow-hidden bg-slate-950 border border-slate-800">'
            . '<img src="' . rocH($img) . '" alt="' . rocH(rocImageAlt($p, $t, $categories)) . '" width="400" height="300" class="w-full h-full object-cover"/></div>' : '')
            . '<h2 class="font-display font-extrabold text-lg text-slate-900 leading-snug">' . rocH($t) . '</h2>'   // Deploy 239: no links to the removed product pages
            . ($bf !== '' ? '<span class="self-start bg-emerald-50 border border-emerald-200 text-emerald-800 font-extrabold text-xs px-2.5 py-1 rounded-lg">' . rocH($bf) . '</span>' : '')
            . ($pick !== '' ? '<p class="text-sm text-slate-600 leading-relaxed">' . rocH($pick) . '</p>' : '')
            . '</div>';   // Deploy 220: no store button or product page any more
    };
    $box = function (string $head, string $inner) { return '<div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-4"><h2 class="font-display font-extrabold text-base text-slate-900 uppercase tracking-wider">' . rocH($head) . '</h2>' . $inner . '</div>'; };

    $m  = $mainOpen . '<div class="max-w-6xl mx-auto py-6 space-y-8 animate-page-in">';
    $m .= '<nav aria-label="Breadcrumb" class="text-xs font-semibold text-slate-500 flex flex-wrap items-center gap-1.5"><a href="/compare/" class="text-slate-500 no-underline hover:text-emerald-600">Comparisons</a><span>/</span>'
        . '<span>' . rocH($catName) . '</span><span>/</span><span class="text-slate-800">' . rocH($an . ' vs ' . $bn) . '</span></nav>';
    // Hero (Deploy 89): the answer on the left, the two products' own pictures on the right.
    $pic = function (array $p, string $img) use ($categories) {
        if ($img === '') return '';
        return '<div class="block w-28 h-28 sm:w-40 sm:h-40 rounded-2xl overflow-hidden bg-white border-4 border-white/30 shadow-xl shrink-0">'
            . '<img src="' . rocH($img) . '" alt="' . rocH(rocImageAlt($p, (string)$p['title'], $categories)) . '" width="160" height="160" fetchpriority="high" class="w-full h-full object-contain p-2"/></div>';
    };
    // The same hero as Home, About and the product pages (soft light glows, Deploy 89).
    $m .= '<div style="--hero-img:url(/images/gaming_monitor.jpg)" class="gradient-hero-bg text-white rounded-3xl p-6 sm:p-12 shadow-2xl relative overflow-hidden border border-emerald-500/30">'
        . '<div class="absolute -top-20 -left-20 w-80 h-80 bg-emerald-400/25 rounded-full blur-3xl pointer-events-none"></div>'
        . '<div class="absolute -bottom-20 -right-20 w-80 h-80 bg-teal-400/25 rounded-full blur-3xl pointer-events-none"></div>'
        . '<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-center relative z-10"><div class="lg:col-span-7">'
        . '<span class="bg-emerald-400 text-slate-950 text-xs font-extrabold uppercase px-3 py-1 rounded-md tracking-wider">' . rocH($catName) . ' comparison</span>'
        . '<h1 class="font-display font-extrabold text-3xl sm:text-4xl text-white my-3 leading-tight">' . rocH($an) . ' vs ' . rocH($bn) . '</h1>'
        . '<p class="text-emerald-100 text-sm sm:text-base max-w-3xl leading-relaxed">' . rocH((string)$T['summary']) . '</p></div>'
        . '<div class="lg:col-span-5 flex items-center justify-center gap-3 sm:gap-4">' . $pic($a, $imgA)
        . '<span class="font-display font-extrabold text-lg sm:text-2xl bg-emerald-400 text-slate-950 rounded-full w-12 h-12 sm:w-14 sm:h-14 flex items-center justify-center shrink-0 shadow-lg">VS</span>'
        . $pic($b, $imgB) . '</div></div></div>';
    $m .= '<div class="grid grid-cols-1 md:grid-cols-2 gap-6">' . $card($a, $imgA, (string)($T['pick_a'] ?? '')) . $card($b, $imgB, (string)($T['pick_b'] ?? '')) . '</div>';
    if ($guidePost) $m .= $box('Which one should you buy?', '<p class="text-sm text-slate-700 leading-relaxed">This page puts the specs side by side. Who each one suits, and which we would pick, is in our buying guide: '
        . '<a href="' . rocH($guidePost[0]) . '" class="text-emerald-700 font-bold underline">' . rocH($guidePost[1]) . '</a>.</p>');

    if (!empty($T['differences'])) $m .= $box('The differences that matter', '<ul class="space-y-2 text-sm text-slate-700">' . implode('', array_map(function ($d) {
        return '<li class="flex gap-2"><span class="text-emerald-600 font-bold" aria-hidden="true">›</span><span>' . rocH((string)$d) . '</span></li>'; }, (array)$T['differences'])) . '</ul>');

    // Specs side by side (every spec either one lists).
    $sa = rocProductList($a, 'specs_json'); $sb = rocProductList($b, 'specs_json');
    $keys = array_values(array_unique(array_merge(array_keys($sa), array_keys($sb))));
    $val = function ($v) { return is_array($v) ? implode(', ', $v) : trim((string)$v); };
    if (count($keys) >= 2) {
        $rows = '';
        foreach ($keys as $k) $rows .= '<tr class="border-t border-slate-100"><th scope="row" class="text-left py-2.5 pr-3 text-slate-500 font-bold align-top">' . rocH((string)$k) . '</th>'
            . '<td class="py-2.5 pr-3 text-slate-900 align-top">' . rocH($val($sa[$k] ?? '') ?: '—') . '</td><td class="py-2.5 text-slate-900 align-top">' . rocH($val($sb[$k] ?? '') ?: '—') . '</td></tr>';
        $m .= $box('Specs side by side', '<div class="overflow-x-auto"><table class="w-full text-xs sm:text-sm"><thead><tr><th></th><th class="text-left pb-2 font-display font-extrabold text-slate-900">' . rocH($an) . '</th><th class="text-left pb-2 font-display font-extrabold text-slate-900">' . rocH($bn) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>');
    }
    // Pros and cons of each, from their own pages.
    $pc = function (array $p) {
        $pros = rocProductList($p, 'pros'); $cons = rocProductList($p, 'cons');
        if (!$pros && !$cons) return '';
        $li = function ($l, $mark) { return implode('', array_map(function ($x) use ($mark) { return '<li class="flex gap-2"><span aria-hidden="true">' . $mark . '</span><span>' . rocH(is_array($x) ? implode(' ', $x) : (string)$x) . '</span></li>'; }, $l)); };
        return '<div class="space-y-2"><h3 class="font-display font-extrabold text-sm text-slate-900">' . rocH((string)$p['title']) . '</h3><ul class="space-y-1.5 text-xs sm:text-sm text-slate-700">' . $li($pros, '✓') . $li($cons, '–') . '</ul></div>';
    };
    $both = $pc($a) . $pc($b);
    if ($both !== '') $m .= $box('Pros and cons', '<div class="grid grid-cols-1 sm:grid-cols-2 gap-6">' . $both . '</div>');
    if ($faq) {
        $q = '';
        foreach ($faq as $i => [$fq, $fa]) $q .= '<details class="border border-slate-100 rounded-2xl p-4 bg-slate-50"' . ($i === 0 ? ' open' : '') . '><summary class="font-bold text-sm text-slate-900 cursor-pointer">' . rocH($fq) . '</summary><p class="text-xs sm:text-sm text-slate-600 leading-relaxed mt-2">' . rocH($fa) . '</p></details>';
        $m .= $box($an . ' vs ' . $bn . ': questions', $q);
    }
    // More comparisons in this category, and the pages around.
    $links = [['/compare/', 'All comparisons', 'Every "X vs Y" on Run On Console']];   // Deploy 220: no product category pages
    $texts2 = $texts;
    foreach ($pairs as $cs => [$x, $y, $c]) if ($c === $catSlug && $cs !== $slug && !empty($texts2[$cs]['summary']) && empty($texts2[$cs]['hidden']) && count($links) < 8)
        $links[] = ['/compare/' . $cs . '/', $x['title'] . ' vs ' . $y['title'], 'Comparison'];
    // Deploy 239: a checked comparison shows when it was checked and its sources.
    $srcs = array_values(array_filter((array)($T['sources'] ?? []), function ($x) { return is_array($x) && !empty($x['title']) && preg_match('#^https://#', (string)($x['url'] ?? '')); }));
    if ($srcs || !empty($T['checked'])) {
        $m .= $box('Sources', (!empty($T['checked']) ? '<p class="text-sm text-slate-600">Specs checked on ' . rocH(date('j F Y', strtotime((string)$T['checked']))) . ' against the makers\' pages and the reviews below.</p>' : '')
            . ($srcs ? '<ul class="space-y-1.5 text-xs sm:text-sm text-slate-700 list-disc pl-5">' . implode('', array_map(function ($x) {
                return '<li><a href="' . rocH((string)$x['url']) . '" target="_blank" rel="noopener" class="text-emerald-700 underline">' . rocH((string)$x['title']) . '</a></li>'; }, $srcs)) . '</ul>' : ''));
    }
    $m .= rocLinkBox('More on Run On Console', $links);
    $m .= '<p class="text-[11px] text-slate-400">We compare the makers\' published specs and independent reviews; we do not show prices because they change every day.</p>';
    $m .= '</div>';
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $mod);
}

/** /compare/: every written comparison, by category. */
function rocRenderCompareList(string $root, PDO $pdo, array $categories): void {
    $pairs = rocComparePairs($pdo); $texts = rocCompareTexts($pdo);
    $by = []; $mod = 0;
    foreach ($pairs as $cs => [$a, $b, $c]) if (!empty($texts[$cs]['summary']) && empty($texts[$cs]['hidden'])) { $by[$c][] = [$cs, $a, $b]; $mod = max($mod, (int)$texts[$cs]['t']); }
    if (!$by) rocNotFound($root);
    [$headTop, $bodyToMain, $mainOpen, , $afterMain] = rocTemplate($root, ROC_PRODUCT_TEMPLATES['list']);
    $url = ROC_PUBLIC_URL . '/compare/';
    $n = array_sum(array_map('count', $by));
    $title = 'Gaming Gear Comparisons: Which to Buy? | Run On Console';
    $desc = $n . ' side by side comparisons of gaming mice, keyboards, headsets, monitors, graphics cards and more: specs, differences and who should pick which.';
    // Share picture: the first product of the newest comparison (Deploy 89).
    $share = '';
    foreach ($by as $list) foreach ($list as [$cs, $a]) if ($share === '') $share = rocProductImage($a, $categories);
    $h = rocHeadMeta($title, $desc, $url, $share, 'index, follow, max-image-preview:large', 'website', 'Gaming gear comparisons on Run On Console');
    $h .= rocBreadcrumbLd([['Home', ROC_PUBLIC_URL . '/'], ['Comparisons', $url]]);
    $items = []; foreach ($by as $list) foreach ($list as [$cs, $a, $b]) $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'url' => ROC_PUBLIC_URL . '/compare/' . $cs . '/', 'name' => $a['title'] . ' vs ' . $b['title']];
    $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => 'Product comparisons', 'url' => $url, 'description' => $desc,
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => count($items), 'itemListElement' => $items]]);
    $h .= "    <script src=\"/roc-nav.js\" defer></script>\n  ";
    $m  = $mainOpen . '<div class="max-w-6xl mx-auto py-6 space-y-8 animate-page-in">';
    // Hero like Home and About (Deploy 89): the text, and four comparisons as picture tiles (both products).
    $tiles = ''; $used = []; $cats = [];
    // One a category first; then more from the same categories when there are fewer than four.
    foreach ([true, false] as $oneEach) foreach ($by as $list) foreach ($list as [$cs, $a, $b]) {
        if (count($used) >= 4 || isset($used[$cs]) || ($oneEach && isset($cats[$a['category_slug'] ?? '']))) continue;
        $ia = rocProductImage($a, $categories); $ib = rocProductImage($b, $categories);
        if ($ia === '' || $ib === '') continue;
        $used[$cs] = 1; $cats[$a['category_slug'] ?? ''] = 1;
        $tiles .= '<a href="/compare/' . rocH($cs) . '/" class="bg-slate-900/85 border-2 border-emerald-400/40 rounded-2xl p-3 backdrop-blur-md shadow-2xl group no-underline">'
            . '<div class="bg-white rounded-xl mb-2 h-24 flex items-center justify-center gap-1 overflow-hidden px-1">'
            . '<img width="120" height="120" src="' . rocH($ia) . '" alt="' . rocH((string)$a['title']) . '" class="h-20 w-[42%] object-contain group-hover:scale-105 transition-transform"/>'
            . '<span class="font-display font-extrabold text-[10px] bg-emerald-500 text-white rounded-full w-7 h-7 flex items-center justify-center shrink-0">VS</span>'
            . '<img width="120" height="120" src="' . rocH($ib) . '" alt="' . rocH((string)$b['title']) . '" class="h-20 w-[42%] object-contain group-hover:scale-105 transition-transform"/></div>'
            . '<div class="text-[11px] font-display font-bold text-white line-clamp-2 leading-snug">' . rocH($a['title'] . ' vs ' . $b['title']) . '</div></a>';
    }
    $m .= '<div style="--hero-img:url(/images/gaming_monitor.jpg)" class="gradient-hero-bg text-white rounded-3xl p-6 sm:p-12 shadow-2xl relative overflow-hidden border border-emerald-500/30">'
        . '<div class="absolute -top-20 -left-20 w-80 h-80 bg-emerald-400/25 rounded-full blur-3xl pointer-events-none"></div>'
        . '<div class="absolute -bottom-20 -right-20 w-80 h-80 bg-teal-400/25 rounded-full blur-3xl pointer-events-none"></div>'
        . '<div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center relative z-10"><div class="lg:col-span-7 space-y-4">'
        . '<span class="bg-emerald-400 text-slate-950 text-xs font-extrabold uppercase px-3.5 py-1.5 rounded-full tracking-wider inline-flex items-center gap-1.5 badge-glow">Compare</span>'
        . '<h1 class="font-display font-extrabold text-3xl sm:text-5xl text-white leading-tight">Which one should you buy?</h1>'
        . '<p class="text-emerald-100 text-xs sm:text-sm leading-relaxed max-w-lg">' . rocH($desc) . '</p>'
        . '<div class="flex flex-wrap gap-2.5 pt-2"><span class="badge-holo-glow badge-static text-emerald-300 text-xs font-bold px-3.5 py-1.5 rounded-xl">' . $n . ' comparisons</span>'
        . '<span class="badge-holo-glow badge-static text-emerald-300 text-xs font-bold px-3.5 py-1.5 rounded-xl">Specs side by side</span></div></div>'
        . ($tiles !== '' ? '<div class="lg:col-span-5 grid grid-cols-2 gap-3">' . $tiles . '</div>' : '') . '</div></div>';
    $m .= '<div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm text-sm text-slate-700 leading-relaxed space-y-2">'
        . '<h2 class="font-display font-extrabold text-base text-slate-900 uppercase tracking-wider">How we compare</h2>'
        . '<p>Each page puts two of our top picks in a category side by side: the specs each one lists, the differences that matter in games, who should pick which, '
        . 'their pros and cons and the questions buyers ask. We use the products\' own specs and listings and never show prices, because they change every day. We sell no products.</p>'
        . '<p>Checking a game instead? See the <a href="/can-i-run/" class="text-emerald-700 font-bold underline">PC game requirements</a> or the <a href="/compatibility/" class="text-emerald-700 font-bold underline">Can I run it checker</a>.</p></div>';
    foreach ($by as $c => $list) {
        $m .= '<div class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-3"><h2 class="font-display font-extrabold text-base text-slate-900 uppercase tracking-wider">' . rocH((string)($categories[$c]['name'] ?? $c)) . '</h2><div class="grid grid-cols-1 sm:grid-cols-2 gap-3">';
        foreach ($list as [$cs, $a, $b]) $m .= '<a href="/compare/' . rocH($cs) . '/" class="block border border-slate-200 hover:border-emerald-500 rounded-2xl p-4 no-underline group"><div class="font-bold text-sm text-slate-900 group-hover:text-emerald-700">' . rocH($a['title'] . ' vs ' . $b['title']) . ' &rarr;</div>'
            . '<div class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">' . rocH(mb_substr((string)$texts[$cs]['summary'], 0, 140)) . '</div></a>';
        $m .= '</div></div>';
    }
    $m .= '</div>';
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $mod ?: null);
}

function rocProductSitemap(PDO $pdo, array $categories): void {
    $all = array_values(array_filter(rocFetchProducts($pdo, null), function ($p) { return empty($p['is_noindex']); }));
    $latestByCat = [];
    $latest = null;
    foreach ($all as $p) {
        $t = rocProductModified($p);
        if (!$t) continue;
        $s = rocProductCategorySlug($p);
        if (!isset($latestByCat[$s]) || $t > $latestByCat[$s]) $latestByCat[$s] = $t;
        if (!$latest || $t > $latest) $latest = $t;
    }

    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    $out  = rocSmOpen();
    $line = 'rocSmLine';
    // Deploy 220: the product pages and product categories are gone (410); only the comparisons are listed.
    $categories = []; $all = []; $latestByCat = [];
    // /products/ itself is listed in pages-sitemap.xml by sitemap-render.php; the categories page is here.
    if ($latest && $all) $out .= $line(ROC_PUBLIC_URL . '/category/', $latest, 'Gaming & PC Hardware Categories');
    foreach ($categories as $s => $c) {
        if (!isset($latestByCat[$s]) || !empty($c['is_noindex'])) continue;
        // A category changes when it is edited or when any of its products changes.
        $own = rocDate($c['content_modified_at'] ?? null);
        $out .= $line(rocCategoryUrl($s), max($own ?? 0, $latestByCat[$s]) ?: null, (string)$c['name']);
    }
    foreach (array_keys(rocGroups()) as $g) {
        if (!$latestByCat) break;
        $mods = array_intersect_key($latestByCat, array_flip(rocProductGroup($g, $categories)['members']));
        if ($mods) $out .= $line(rocCategoryUrl($g), max($mods), rocGroups()[$g]['name']);
    }
    foreach ($all as $p) $out .= $line(rocProductUrl((string)$p['slug']), rocProductModified($p), (string)$p['title']);
    // Comparison pages with a written verdict (Deploy 87).
    if (is_file(__DIR__ . '/api/v1/cms/compare-lib.php')) {
        require_once __DIR__ . '/api/v1/cms/compare-lib.php';
        $texts = rocCompareTexts($pdo); $pairs = rocComparePairs($pdo); $any = 0;
        foreach ($pairs as $cs => [$a, $b]) if (!empty($texts[$cs]['summary']) && empty($texts[$cs]['hidden'])) {
            $out .= $line(ROC_PUBLIC_URL . '/compare/' . $cs . '/', max((int)$texts[$cs]['t'], rocProductModified($a) ?? 0, rocProductModified($b) ?? 0), $a['title'] . ' vs ' . $b['title']);
            $any = max($any, (int)$texts[$cs]['t']);
        }
        if ($any) $out .= $line(ROC_PUBLIC_URL . '/compare/', $any, 'Product comparisons');
    }
    $out .= "</urlset>\n";
    echo $out;
    exit;
}

/**
 * Title and description of a saved layout template (the live page it was copied
 * from), so list pages keep the wording Google already has. The first number in
 * each (e.g. "Browse 122 …", "15 Gaming Platform Hubs") is set to the current count.
 */
function rocTemplateMeta(string $root, string $name, int $count, string $title, string $desc): array {
    $f = $root . '/cms-templates/' . $name;
    $h = is_file($f) ? (string)file_get_contents($f, false, null, 0, 20000) : '';
    if (preg_match('#<title>(.*?)</title>#is', $h, $m)) $title = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (preg_match('#<meta\s+name="description"\s+content="([^"]*)"#i', $h, $m)) $desc = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $fix = function ($s) use ($count) { return (string)preg_replace('/\b\d+\b/', (string)$count, $s, 1); };
    return [$fix($title), $fix($desc)];
}

/** Plain-text truncation that does not depend on cms-html.php. */
function rocCmsTruncatePlain(string $text, int $max): string {
    $text = trim((string)preg_replace('/\s+/u', ' ', $text));
    if (mb_strlen($text) <= $max) return $text;
    $cut = mb_substr($text, 0, $max - 1);
    $sp = mb_strrpos($cut, ' ');
    return rtrim($sp !== false && $sp > $max * 0.6 ? mb_substr($cut, 0, $sp) : $cut, " ,.;:-") . '…';
}
