<?php
/**
 * Run On Console — no "affiliate" anywhere on the site (Deploy 244, owner asked 26 December 2026).
 *
 *   php cli-no-affiliate-244.php           dry run: lists every place in the database that still says "affiliate"
 *   php cli-no-affiliate-244.php --apply   changes them; the old values are kept in ~/roc-no-affiliate-244.json
 *   php cli-no-affiliate-244.php --undo    puts the old values back
 *
 * What it changes:
 *  - CMS > Menus & footer (site_nav): the footer line and the disclaimer lose "affiliate", and Blogs, News and
 *    Guides become one "Updates" link (/updates/). Saved through rocLayerSave, so the built pages get it too.
 *  - Posts, news and guides (blogs) and CMS pages (pages): title, meta title, meta description, summary and text,
 *    with the same rules the site filter uses (rocNoAffiliatePlain / rocNoAffiliateText in no-shop-lib.php).
 *    The page dates are not changed: this is a wording fix, not new content.
 *  - Comparison texts, metas, the announcement bar and game edits in cms_settings.
 * Other cms_settings rows that contain the word (settings, not text) are only listed.
 * After --apply: php cli-llms.php --apply, php cli-ai-files.php --apply, then Cloudflare Purge Everything.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$keep = dirname($ROOT) . '/roc-no-affiliate-244.json';
$apply = in_array('--apply', $argv, true);

ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
require_once $ROOT . '/api/v1/cms/blog-engine-lib.php';
require_once $ROOT . '/api/v1/cms/site-layer-lib.php';
require_once $ROOT . '/api/v1/no-shop-lib.php';
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("No database connection. Nothing was changed.\n");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/** Text settings whose strings are cleaned (lists and maps of text). */
const ROC_NA_SETTINGS = ['compare_texts', 'meta_overrides', 'site_announcement', 'game_edits', 'site_edits'];
/** Columns that hold text visitors or search engines read. */
const ROC_NA_COLS = ['title', 'meta_title', 'meta_description', 'excerpt', 'summary', 'short_desc', 'content'];

$colsOf = function (string $t) use ($pdo): array {
    $c = [];
    try { $st = $pdo->query("SELECT * FROM {$t} LIMIT 0"); } catch (\Throwable $e) { return []; }
    for ($i = 0; $st && $i < $st->columnCount(); $i++) { $m = $st->getColumnMeta($i); if (!empty($m['name'])) $c[$m['name']] = true; }
    return $c;
};
$clean = function (string $v): string {
    return strpos($v, '<') !== false ? rocNoAffiliateText($v) : rocNoAffiliatePlain($v);
};
$cleanTree = function ($v) use (&$cleanTree, $clean) {
    if (is_string($v)) return preg_match('~^(?:https?://|/)\S*$~', $v) ? $v : $clean($v);   // addresses stay
    if (is_array($v)) { foreach ($v as $k => $x) $v[$k] = $cleanTree($x); }
    return $v;
};
$short = function (string $s): string {
    $s = trim((string)preg_replace('/\s+/u', ' ', strip_tags($s)));
    $p = stripos($s, 'affiliat');
    $s = $p === false ? $s : substr($s, max(0, $p - 60), 150);
    return $s === '' ? '(empty)' : $s;
};
$tables = [];
foreach (['blogs', 'pages'] as $t) {
    $c = $colsOf($t);
    if ($c && isset($c['id'])) $tables[$t] = array_values(array_filter(ROC_NA_COLS, function ($x) use ($c) { return isset($c[$x]); }));
}

if (in_array('--undo', $argv, true)) {
    $k = json_decode((string)@file_get_contents($keep), true);
    if (!is_array($k) || !isset($k['rows'])) exit("No kept values found. Nothing was changed.\n");
    foreach ($k['rows'] as $t => $rows) {
        if (!isset($tables[$t])) continue;
        foreach ($rows as $id => $set) {
            $set = array_intersect_key($set, array_flip($tables[$t]));
            if (!$set) continue;
            $pdo->prepare("UPDATE {$t} SET " . implode(', ', array_map(function ($c) { return "`{$c}` = ?"; }, array_keys($set))) . ' WHERE id = ?')
                ->execute(array_merge(array_values($set), [$id]));
        }
    }
    foreach ($k['settings'] as $key => $v) rocLayerSettingSet($pdo, (string)$key, (string)$v, null);
    if ($k['nav'] !== null) rocLayerSave($pdo, $ROOT, 'nav', (array)json_decode((string)$k['nav'], true), null);
    exit("The old values are back. Run php cli-llms.php --apply, php cli-ai-files.php --apply and purge Cloudflare.\n");
}

echo 'Run On Console - no "affiliate" on the site (Deploy 244)' . ($apply ? '' : ' (dry run)') . "\n";
$k = ['rows' => [], 'settings' => [], 'nav' => null];
$newRows = []; $newSettings = []; $newNav = null; $left = [];

// 1. CMS > Menus & footer.
$L = rocLayerFromDb($pdo, $ROOT);
$nav = (array)($L['nav'] ?? []);
if ($nav) {
    $n = rocNoShopNav($nav);
    if (json_encode($n) !== json_encode($nav)) {
        $k['nav'] = (string)json_encode($nav, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $newNav = $n;
        echo "  menu & footer: footer line and disclaimer without \"affiliate\"; Blogs, News, Guides -> one Updates link\n";
    } else echo "  menu & footer: already clean\n";
} else echo "  menu & footer: the site's own default menu is used (fixed in the code)\n";

// 2. Posts, news, guides and CMS pages.
foreach ($tables as $t => $cols) {
    if (!$cols) continue;
    $where = implode(' OR ', array_map(function ($c) { return "`{$c}` LIKE '%affiliat%'"; }, $cols));
    $sel = implode(', ', array_map(function ($c) { return "`{$c}`"; }, $cols));
    $slugCol = isset($colsOf($t)['slug']) ? ', slug' : '';
    foreach ($pdo->query("SELECT id{$slugCol}, {$sel} FROM {$t} WHERE {$where}")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $set = []; $old = [];
        foreach ($cols as $c) {
            $v = (string)($r[$c] ?? '');
            if (stripos($v, 'affiliat') === false) continue;
            $nv = $clean($v);
            if ($nv !== $v) { $set[$c] = $nv; $old[$c] = $v; }
            if (stripos($nv, 'affiliat') !== false) $left[] = "{$t} " . ($r['slug'] ?? $r['id']) . " ({$c}): " . $short($nv);
        }
        if (!$set) continue;
        $k['rows'][$t][(string)$r['id']] = $old;
        $newRows[$t][(string)$r['id']] = $set;
        foreach ($set as $c => $nv) echo "  {$t} " . ($r['slug'] ?? $r['id']) . " ({$c}): " . $short($old[$c]) . "\n      -> " . $short($nv) . "\n";
    }
}

// 3. Text settings, and a list of the other settings that still contain the word.
foreach ($pdo->query("SELECT setting_key, setting_value FROM cms_settings WHERE setting_value LIKE '%affiliat%'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $key = (string)$r['setting_key'];
    if ($key === 'site_nav') continue;
    if (!in_array($key, ROC_NA_SETTINGS, true)) { echo "  setting {$key}: contains the word, not text (left as it is)\n"; continue; }
    $d = json_decode((string)$r['setting_value'], true);
    $nv = is_array($d) ? (string)json_encode($cleanTree($d), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $clean((string)$r['setting_value']);
    if ($nv === (string)$r['setting_value'] || (is_array($d) && json_encode($cleanTree($d)) === json_encode($d))) { $left[] = "setting {$key}: " . $short((string)$r['setting_value']); continue; }
    $k['settings'][$key] = (string)$r['setting_value'];
    $newSettings[$key] = $nv;
    echo "  setting {$key}: text cleaned\n";
    if (stripos($nv, 'affiliat') !== false) $left[] = "setting {$key}: " . $short($nv);
}

if ($left) { echo "\nStill says \"affiliate\" after the change (send this list to Claude):\n"; foreach ($left as $l) echo "  {$l}\n"; }
if ($newNav === null && !$newRows && !$newSettings) exit("\nNothing to change.\n");
if (!$apply) exit("\nNothing was changed. Add --apply to make the change.\n");

$prev = json_decode((string)@file_get_contents($keep), true);
if (is_array($prev) && isset($prev['rows'])) {   // the first, oldest values stay
    foreach ($prev['rows'] as $t => $rows) $k['rows'][$t] = (array)$rows + (array)($k['rows'][$t] ?? []);
    $k['settings'] = (array)$prev['settings'] + $k['settings'];
    if ($prev['nav'] !== null) $k['nav'] = $prev['nav'];
}
if (@file_put_contents($keep, json_encode($k, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) === false) exit("The old values could not be kept. Nothing was changed.\n");
foreach ($newRows as $t => $rows) foreach ($rows as $id => $set) {
    $pdo->prepare("UPDATE {$t} SET " . implode(', ', array_map(function ($c) { return "`{$c}` = ?"; }, array_keys($set))) . ' WHERE id = ?')
        ->execute(array_merge(array_values($set), [$id]));
}
foreach ($newSettings as $key => $v) rocLayerSettingSet($pdo, $key, $v, null);
$pages = $newNav !== null ? rocLayerSave($pdo, $ROOT, 'nav', $newNav, null) : 0;
echo "Done" . ($newNav !== null ? " ({$pages} built pages got the new footer)" : '') . ". Old values kept in {$keep}.\n";
echo "Now run: php cli-llms.php --apply and php cli-ai-files.php --apply, then Cloudflare Purge Everything.\n";
