<?php
/**
 * Run On Console — header menu with "Can I Run It" and "FPS Checker" (Deploy 222; Deploy 224: FPS Checker instead of FPS Reports).
 *
 * In the saved menu (CMS > Menus & footer): SYSTEMS (/compatibility/) becomes CAN I RUN IT, and
 * FPS REPORTS (/fps-reports/) comes right after it. Everything else stays as it is.
 *
 *   php cli-menu-checker.php                  dry run: shows the new header
 *   php cli-menu-checker.php --apply          saves it (old menu kept in ~/roc-menu-backup-<time>.json) and redraws the pages
 *   php cli-menu-checker.php --rollback=FILE  puts the old menu back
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

$L = rocLayerFromDb($pdo, $ROOT);
$nav = (array)($L['nav'] ?? []);
if (!$nav) $nav = rocNavDefault();
$before = $nav;
$head = (array)($nav['header'] ?? []);

$out = []; $hasChecker = false;
foreach ($head as $h) {
    $u = rtrim((string)($h['url'] ?? ''), '/') . '/';
    if ($u === '/fps-reports/' || $u === '/fps-checker/') continue;   // placed again below
    if ($u === '/compatibility/' && !$hasChecker) {
        $h['label'] = 'CAN I RUN IT';
        $out[] = $h;
        $out[] = ['label' => 'FPS CHECKER', 'url' => '/fps-checker/'];
        $hasChecker = true;
        continue;
    }
    $out[] = $h;
}
if (!$hasChecker) {   // no checker in the menu: put both after HOME
    $at = ($out && rtrim((string)($out[0]['url'] ?? ''), '/') === '') ? 1 : 0;
    array_splice($out, $at, 0, [['label' => 'CAN I RUN IT', 'url' => '/compatibility/'], ['label' => 'FPS CHECKER', 'url' => '/fps-checker/']]);
}
$nav['header'] = $out;

echo "Header now:  " . implode(' | ', array_map(function ($h) { return ($h['label'] ?? '') . ' ' . ($h['url'] ?? ''); }, $head)) . "\n";
echo "Header after: " . implode(' | ', array_map(function ($h) { return ($h['label'] ?? '') . ' ' . ($h['url'] ?? ''); }, $out)) . "\n";
if (!$apply) exit("Dry run: nothing changed. Run again with --apply.\n");

$bk = $HOME . '/roc-menu-backup-' . date('Ymd-His') . '.json';
file_put_contents($bk, json_encode($before, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
$n = rocLayerSave($pdo, $ROOT, 'nav', $nav, null, null, true);
// Deploy 224: rocLayerSave keeps the old file dates, and LiteSpeed then kept serving the old pages: give them today's date.
foreach (rocLayerStaticFiles($ROOT) as $f) @touch($f);
echo "Saved; {$n} page(s) redrawn. Old menu: {$bk}\n";
