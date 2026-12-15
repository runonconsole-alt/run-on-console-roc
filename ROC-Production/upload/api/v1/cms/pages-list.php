<?php
/**
 * Run On Console — every page of the website for CMS > Pages, fast (Deploy 211). Permission: pages.view
 *
 *   GET pages-list.php            {pages: [{url, title, group, editable, edit, source, indexed, images}, ...]}
 *   GET pages-list.php?count=1    {count: N} for the number in the sidebar
 *
 * The 12,000 "Can I run it?" pages are one line (they are managed in CMS > Games).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/media-index-lib.php';

$session = requireCmsPermission('pages', 'view');
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
$pdo = getDBConnection();
if (!$pdo) rocCmsDeny(503, 'Database connection unavailable.');
$ROOT = dirname(__DIR__, 3);

const PL_TOOLS = ['/can-i-run/' => 'Can I run it? All PC game pages', '/what-games-can-my-pc-run/' => 'Which games can my PC run?', '/bottleneck-calculator/' => 'Bottleneck calculator',
    '/pc-upgrade-planner/' => 'PC upgrade planner', '/gaming-pc-score/' => 'Gaming PC score', '/fps-reports/' => 'FPS reports from players', '/upcoming-pc-games/' => 'Upcoming PC games',
    '/pc-game-requirements-report-2026/' => 'PC game requirements report', '/can-i-run/pc-specs/' => 'What are my PC specs?', '/can-i-run/gpu-tier-list/' => 'GPU tier list', '/can-i-run/cpu-tier-list/' => 'CPU tier list',
    '/can-i-run/gpu-compare/' => 'Graphics card comparisons', '/can-i-run/game-sizes/' => 'PC game sizes', '/can-i-run/steam-deck/' => 'Steam Deck games', '/can-i-run/without-graphics-card/' => 'Games without a graphics card'];
const PL_LISTS = ['/blogs/' => 'Blogs', '/guides/' => 'Guides', '/news/' => 'News', '/updates/' => 'Updates', '/products/' => 'All products', '/category/' => 'Product categories', '/compare/' => 'Compare products',
    '/gaming-platforms/' => 'Gaming platforms', '/gta-6/' => 'GTA 6', '/meet-the-owner/' => 'Meet the owner', '/author/omar-abobakar/' => 'Articles by Omar Abobakar', '/how-we-check/' => 'How we check', '/reviews/' => 'Reviews', '/sitemap/' => 'Sitemap'];

if (!empty($_GET['count'])) {
    $n = count(PL_TOOLS) + count(array_diff_key(PL_LISTS, $b = rocMiBuilt($ROOT))) + count($b);
    foreach (['blogs', 'pages', 'products', 'product_categories', 'gaming_categories'] as $t)
        try { $n += (int)$pdo->query("SELECT COUNT(*) FROM {$t} WHERE status = 'published'")->fetchColumn(); } catch (\Throwable $e) {}
    echo json_encode(['success' => true, 'count' => $n]);
    exit;
}

$files = rocMiFiles($ROOT, 2.0);
$pics = function (array $set) use ($files): array {
    $o = [];
    foreach ($set as $u => $_) if (isset($files[$u]) && count($o) < 24) $o[] = ['file_url' => $u, 'filename' => basename($u), 'file_size' => $files[$u][0], 'width' => $files[$u][2], 'height' => $files[$u][3]];
    return $o;
};
$groups = ['blogs' => 'Blog posts', 'pages' => 'CMS pages', 'products' => 'Products', 'product_categories' => 'Product categories', 'gaming_categories' => 'Gaming platforms'];
$db = []; $set = [];
rocMiRows($pdo, function (array $i, string $col, string $text) use (&$db, &$set, $groups) {
    if (!isset($groups[$i['type']]) || ($i['status'] ?? '') !== 'published' || $i['url'] === null) return;
    if ($col === '') {
        $db[$i['url']] = ['url' => $i['url'], 'title' => $i['title'], 'group' => $groups[$i['type']], 'editable' => true,
            'edit' => $i['type'] === 'blogs' ? ['type' => 'blog', 'id' => $i['id']] : ($i['type'] === 'pages' ? ['type' => 'page', 'id' => $i['id']] : null),
            'source' => $i['label'] . ' · CMS database', 'indexed' => empty($i['row']['is_noindex'])];
        $set[$i['url']] = [];
    } elseif (strpos($col, 'draft') === false) $set[$i['url']] += rocMiPics($text);
});
$pages = [];
foreach ($db as $u => $p) $pages[] = $p + ['images' => $pics($set[$u])];
foreach (rocMiBuilt($ROOT) as $u => $f) {
    if (isset($db[$u])) continue;
    $html = (string)@file_get_contents($f);
    $title = preg_match('#<title>(.*?)</title>#is', $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $u;
    $private = (bool)preg_match('#^/(auth|profile|admin)/#', $u);
    $db[$u] = 1;
    $pages[] = ['url' => $u, 'title' => $title, 'group' => $private ? 'Account pages' : 'Site pages', 'editable' => false, 'edit' => null, 'source' => 'Written in the website code',
        'indexed' => !$private && !preg_match('#<meta\s+name="robots"\s+content="[^"]*noindex#i', $html), 'images' => $pics(rocMiPics($html))];
}
foreach (PL_TOOLS as $u => $t) if (!isset($db[$u])) $pages[] = ['url' => $u, 'title' => $t, 'group' => 'PC tools', 'editable' => false, 'edit' => null, 'source' => $u === '/can-i-run/' ? 'Every game page: CMS > Games' : 'Written in the website code', 'indexed' => true, 'images' => []];
foreach (PL_LISTS as $u => $t) if (!isset($db[$u])) $pages[] = ['url' => $u, 'title' => $t, 'group' => 'Site pages', 'editable' => false, 'edit' => null, 'source' => 'Made from the CMS database', 'indexed' => true, 'images' => []];

$order = array_flip(['Site pages', 'CMS pages', 'PC tools', 'Blog posts', 'Products', 'Product categories', 'Gaming platforms', 'Account pages']);
usort($pages, function ($a, $b) use ($order) { return [$order[$a['group']], $a['url']] <=> [$order[$b['group']], $b['url']]; });
echo json_encode(['success' => true, 'pages' => $pages], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
