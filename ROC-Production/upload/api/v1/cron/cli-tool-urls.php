<?php
/**
 * Run On Console — own addresses for the tools and lists that were under /can-i-run/ (Deploy 207, owner's request).
 * Deploy 211: the three tools lose /tools/ as well: /bottleneck-calculator/, /pc-upgrade-planner/, /gaming-pc-score/.
 *
 *   php cli-tool-urls.php            dry run: shows what would change
 *   php cli-tool-urls.php --apply    does it
 *   php cli-tool-urls.php --undo     takes the routing block out again (the old addresses then answer as before)
 *
 *   1. .htaccess: a block after the game rules sends the seven new addresses to game-render.php. The file is copied
 *      to ~/roc-htaccess-before-207.txt first. game-render.php sends the old addresses to the new ones (301) as soon as the block is there.
 *   2. The menus and footer (CMS > Menus & footer) and the links inside posts point straight to the new addresses.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$apply = in_array('--apply', $argv, true);
const TU_BEGIN = '  # ROC tool pages BEGIN (cli-tool-urls.php)';
const TU_END = '  # ROC tool pages END';
const TU_AFTER = '  # ROC game pages END';
const TU_BLOCK = TU_BEGIN . "\n"
    . "  RewriteRule ^tools/?$ /can-i-run/ [R=302,L]\n"
    . "  RewriteRule ^tools/(bottleneck-calculator|pc-upgrade-planner|gaming-pc-score)/?$ /\$1/ [R=301,L]\n"
    . "  RewriteRule ^(bottleneck-calculator|pc-upgrade-planner|gaming-pc-score|what-games-can-my-pc-run|pc-game-requirements-report-2026|fps-reports|upcoming-pc-games|fps-checker)$ /\$1/ [R=301,L]\n"
    . "  RewriteRule ^(bottleneck-calculator|pc-upgrade-planner|gaming-pc-score|what-games-can-my-pc-run|pc-game-requirements-report-2026|fps-reports|upcoming-pc-games|fps-checker)/$ game-render.php?tool=\$1 [L,QSA]\n"
    . TU_END . "\n";
const TU_MAP = ['/can-i-run/my-pc/' => '/what-games-can-my-pc-run/', '/can-i-run/bottleneck-calculator/' => '/bottleneck-calculator/',
    '/can-i-run/upgrade-planner/' => '/pc-upgrade-planner/', '/can-i-run/rate-my-pc/' => '/gaming-pc-score/',
    '/tools/bottleneck-calculator/' => '/bottleneck-calculator/', '/tools/pc-upgrade-planner/' => '/pc-upgrade-planner/', '/tools/gaming-pc-score/' => '/gaming-pc-score/',
    '/can-i-run/report-2026/' => '/pc-game-requirements-report-2026/', '/can-i-run/fps-reports/' => '/fps-reports/', '/can-i-run/upcoming/' => '/upcoming-pc-games/'];

$hf = $ROOT . '/.htaccess';
$ht = (string)@file_get_contents($hf);
if ($ht === '') exit("The .htaccess file could not be read. Nothing was changed.\n");
$has = strpos($ht, TU_BEGIN) !== false;
$same = strpos(str_replace("\r\n", "\n", $ht), TU_BLOCK) !== false;
$save = function (string $new) use ($hf): void {
    $tmp = $hf . '.roc-tmp';
    if (@file_put_contents($tmp, $new) !== strlen($new) || !@chmod($tmp, 0644) || !@rename($tmp, $hf)) { @unlink($tmp); exit("Could not save .htaccess. Nothing was changed.\n"); }
};
if (in_array('--undo', $argv, true)) {
    if (!$has) exit("The routing block is not there. Nothing to undo.\n");
    $save((string)preg_replace('/' . preg_quote(TU_BEGIN, '/') . '.*?' . preg_quote(TU_END, '/') . '\r?\n/s', '', $ht));
    exit("The routing block is out; the old addresses answer again.\n");
}

echo 'Run On Console - own addresses for the tools' . ($apply ? '' : ' (dry run)') . "\n\n";
foreach (TU_MAP as $a => $b) echo "   {$a}  ->  {$b}\n";
if (!$has && !preg_match('/^' . preg_quote(TU_AFTER, '/') . '\r?\n/m', $ht)) exit("\n.htaccess has no game rules block. Nothing was changed.\n");
echo "\n1) .htaccess: " . ($same ? 'done before' : ($has ? 'the rules are replaced' : 'the new rules go after the game rules')) . "\n";
if ($apply && !$same) {
    if (!@copy($hf, dirname($ROOT) . '/roc-htaccess-before-211.txt')) exit("Could not keep a copy of .htaccess. Nothing was changed.\n");
    if ($has) $save((string)preg_replace_callback('/' . preg_quote(TU_BEGIN, '/') . '.*?' . preg_quote(TU_END, '/') . '\r?\n/s', function () { return TU_BLOCK; }, $ht, 1));
    else $save((string)preg_replace_callback('/^' . preg_quote(TU_AFTER, '/') . '\r?\n/m', function ($m) { return $m[0] . TU_BLOCK; }, $ht, 1));
    echo "   saved\n";
}

ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("2) Database unavailable: menus and posts not changed (the old links still work, they redirect).\n");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$rows = [];
foreach (TU_MAP as $a => $b) {
    $st = $pdo->prepare('SELECT id, title FROM blogs WHERE content LIKE ?'); $st->execute(['%' . $a . '%']);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[$r['id']] = $r['title'];
}
echo '2) Posts with old links: ' . count($rows) . "\n";
if ($apply) foreach (array_keys($rows) as $id) {
    $st = $pdo->prepare('SELECT content FROM blogs WHERE id = ?'); $st->execute([$id]);
    $pdo->prepare('UPDATE blogs SET content = ? WHERE id = ?')->execute([strtr((string)$st->fetchColumn(), TU_MAP), $id]);
}
require_once $ROOT . '/api/v1/cms/site-layer-lib.php';
$L = rocLayerFromDb($pdo, $ROOT);
$nav = (array)($L['nav'] ?? []); $n = 0;
array_walk_recursive($nav, function (&$v) use (&$n) { if (is_string($v) && isset(TU_MAP[$v])) { $v = TU_MAP[$v]; $n++; } });
echo "3) Menu and footer links: {$n}\n";
if ($apply && $n) echo '   ' . rocLayerSave($pdo, $ROOT, 'nav', $nav, null) . " page(s) redrawn\n";
echo $apply ? "\nDone.\n" : "\nDry run: nothing changed. Run again with --apply.\n";
