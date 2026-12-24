<?php
/**
 * Run On Console — menu clean-up after the shop was removed (Deploy 231, owner 2026-12-24).
 *
 * The saved menu (CMS > Menus & footer) still had CATEGORY (/category/) and PRODUCTS (/products/), both gone (410)
 * since Deploy 220. The site already hid them; this takes them out of the saved menu for good, in the header and in
 * every footer column, and gives the redrawn pages a new date (LiteSpeed served old copies when dates were kept).
 * It also says whether CMS > Blog writer > Email alerts has an address (the season emails go there).
 *
 *   php cli-menu-cleanup.php                  dry run
 *   php cli-menu-cleanup.php --apply          saves it (old menu kept in ~/roc-menu-backup-<time>.json)
 *   php cli-menu-cleanup.php --rollback=FILE  puts the old menu back
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

$ROOT = dirname(__DIR__, 3);
$HOME = dirname($ROOT);
$args = array_slice($argv, 1);
$apply = in_array('--apply', $args, true);
$rollback = null;
foreach ($args as $a) if (strpos($a, '--rollback=') === 0) $rollback = substr($a, 11);

ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("Database unavailable.\n");
require_once $ROOT . '/api/v1/cms/site-layer-lib.php';

if ($rollback !== null) {
    $old = json_decode((string)@file_get_contents($rollback), true);
    if (!is_array($old)) exit("Cannot read {$rollback}.\n");
    $n = rocLayerSave($pdo, $ROOT, 'nav', $old, null, null, true);
    foreach (rocLayerStaticFiles($ROOT) as $f) @touch($f);
    exit("Old menu put back; {$n} page(s) redrawn.\n");
}

$gone = function ($item): bool {
    $u = '/' . trim((string)(parse_url((string)($item['url'] ?? ''), PHP_URL_PATH) ?? ''), '/') . '/';
    return $u === '/category/' || $u === '/products/' || strpos($u, '/category/') === 0 || strpos($u, '/products/') === 0;
};
$removed = [];
// Walks any list of menu items (and their children); drops the shop ones.
$clean = function (array $items) use (&$clean, $gone, &$removed): array {
    $out = [];
    foreach ($items as $it) {
        if (!is_array($it)) { $out[] = $it; continue; }
        if (isset($it['url']) && $gone($it)) { $removed[] = trim(($it['label'] ?? '') . ' ' . $it['url']); continue; }
        foreach (['children', 'items', 'links'] as $k) if (isset($it[$k]) && is_array($it[$k])) $it[$k] = $clean($it[$k]);
        $out[] = $it;
    }
    return $out;
};

$L = rocLayerFromDb($pdo, $ROOT);
$nav = (array)($L['nav'] ?? []);
if (!$nav) exit("No saved menu: the site uses the built-in menu, which has no shop links. Nothing to do.\n");
$before = $nav;
foreach ($nav as $k => $v) if (is_array($v)) $nav[$k] = $clean($v);

echo "Run On Console - menu clean-up" . ($apply ? '' : ' (dry run)') . "\n\n";
echo $removed ? "Taken out:\n   " . implode("\n   ", $removed) . "\n" : "No CATEGORY or PRODUCTS links in the saved menu.\n";
echo "Header after: " . implode(' | ', array_map(function ($h) { return ($h['label'] ?? '') . ' ' . ($h['url'] ?? ''); }, (array)($nav['header'] ?? []))) . "\n";

// Email alerts (season emails, news alerts): only whether an address is there, shown half hidden.
try {
    $v = (string)rocLayerSettingGet($pdo, 'notify_email');   // same store as rocBlogGet (cms_settings)
    $j = json_decode($v, true);
    $to = trim(is_string($j) ? $j : $v);
} catch (\Throwable $e) { $to = null; }
if ($to === null) echo "\nEmail alerts: could not be read here; check CMS > Blog writer > Email alerts.\n";
elseif (filter_var($to, FILTER_VALIDATE_EMAIL)) { [$a, $d] = explode('@', $to, 2); echo "\nEmail alerts go to: " . substr($a, 0, 2) . str_repeat('*', max(1, strlen($a) - 2)) . '@' . $d . " (season emails will come here)\n"; }
else echo "\nEmail alerts: NO address saved. Add one in CMS > Blog writer > News > Email alerts, or the season emails cannot be sent.\n";

if (!$removed) exit("\nNothing to save.\n");
if (!$apply) exit("\nDry run: nothing changed. Run again with --apply.\n");
$bk = $HOME . '/roc-menu-backup-' . date('Ymd-His') . '.json';
file_put_contents($bk, json_encode($before, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
$n = rocLayerSave($pdo, $ROOT, 'nav', $nav, null, null, true);
foreach (rocLayerStaticFiles($ROOT) as $f) @touch($f);
echo "\nSaved; {$n} page(s) redrawn. Old menu: {$bk}\n";
