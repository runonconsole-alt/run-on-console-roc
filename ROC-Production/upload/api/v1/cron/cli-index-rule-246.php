<?php
/**
 * Run On Console — the owner's indexing rule for game pages (Deploy 246). COUNT FIRST, apply only after the owner's yes.
 *
 *   php cli-index-rule-246.php            dry run: how many of the game pages in Google today pass the rule
 *   php cli-index-rule-246.php --list     the same, with the passing and failing pages
 *   php cli-index-rule-246.php --apply    games-index.json keeps only the passing pages (a copy is kept first)
 *   php cli-index-rule-246.php --undo     puts the old games-index.json back
 *
 * Rule: a game page may be in Google only with complete requirements (official minimum and recommended, with a named
 * graphics card and processor, not our estimate) and at least one thing of our own: our own test (CMS > Games > Edit:
 * PC used, average FPS, date), our own screenshots, or real players' FPS reports that we published.
 * Every other game page stays open and linked, but noindex and out of the sitemap (rocGpThin in game-pages-lib.php).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$HOME = dirname($ROOT);
$args = array_slice($argv, 1);
$apply = in_array('--apply', $args, true);
$undo = in_array('--undo', $args, true);
$list = in_array('--list', $args, true);
define('ROC_NO_SESSION', 1);
ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
require_once $ROOT . '/api/v1/game-pages-lib.php';
require_once $ROOT . '/api/v1/fps-lib.php';
require_once $ROOT . '/api/v1/cms/blog-engine-lib.php';

$idxFile = $ROOT . '/api/v1/games-index.json';
$backup = $HOME . '/roc-games-index-before-246.json';
echo "Run On Console - indexing rule for game pages (Deploy 246)" . ($apply ? '' : ($undo ? ' (undo)' : ' (dry run)')) . "\n\n";
if ($undo) {
    if (!is_file($backup)) exit("STOP: no copy at {$backup}\n");
    copy($backup, $idxFile);
    exit("Restored games-index.json from {$backup}. Now: CMS > Clear cache, then Cloudflare Purge Everything.\n");
}

$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("STOP: no database connection (the players' FPS reports are in the database).\n");
$edits = rocBlogGet($pdo, 'game_edits', []);
$edits = is_array($edits) ? $edits : [];
$idx = json_decode((string)@file_get_contents($idxFile), true);
if (!is_array($idx) || empty($idx['slugs'])) exit("STOP: could not read {$idxFile}\n");

$all = rocGpAll($ROOT);
$n = ['in Google now' => 0, 'complete requirements' => 0, 'our own test' => 0, 'our own screenshots' => 0, 'player FPS reports' => 0, 'PASS' => 0];
$pass = []; $fail = [];
foreach ($all as $slug => $g) {
    $E = (array)($edits[$slug] ?? []);
    if (!empty($E['hidden']) || rocGpThin($g, $E)) continue;   // only the pages that may be in Google today
    $n['in Google now']++;
    $why = [];
    $full = rocGpReqComplete($g);
    if ($full) $n['complete requirements']++; else $why[] = 'requirements not complete';
    $t = (array)($E['test'] ?? []);
    $own = [];
    if (rocGpTestFilled($t)) { $own[] = 'own test'; $n['our own test']++; }
    if (!empty($t['shots'])) { $own[] = 'own screenshots'; $n['our own screenshots']++; }
    $reps = count(rocFpsReports($pdo, $slug));
    if ($reps > 0) { $own[] = $reps . ' FPS report' . ($reps === 1 ? '' : 's'); $n['player FPS reports']++; }
    if (!$own) $why[] = 'nothing of our own';
    if ($full && $own) { $n['PASS']++; $pass[$slug] = implode(', ', $own); } else $fail[$slug] = implode('; ', $why);
}
foreach ($n as $k => $v) printf("  %-24s %5d\n", $k, $v);
echo "\n  Pages that pass keep index; the other " . count($fail) . " would become noindex and leave the sitemap.\n";
if ($list) {
    echo "\nPASS:\n"; foreach ($pass as $s => $w) echo "  /can-i-run/{$s}/  ({$w})\n";
    echo "\nFAIL:\n"; foreach ($fail as $s => $w) echo "  /can-i-run/{$s}/  ({$w})\n";
}
if (!$apply) exit("\nNothing was changed. Add --apply only after the owner says yes.\n");

if (!is_file($backup)) copy($idxFile, $backup);
$idx['slugs'] = array_keys($pass);
$idx['made'] = gmdate('Y-m-d');
$idx['note'] = 'Deploy 246 (owner rule): only game pages with complete official requirements and something of our own (own test, own screenshots or published player FPS reports). Older list: ' . basename($backup) . '.';
file_put_contents($idxFile, json_encode($idx, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
echo "\nDone: games-index.json has " . count($pass) . " games. Copy of the old list: {$backup}\n"
   . "Now: CMS > Clear cache, then Cloudflare Purge Everything. Undo: php cli-index-rule-246.php --undo\n";
