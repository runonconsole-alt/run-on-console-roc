<?php
/**
 * Run On Console — two wrong sentences in the PC cases post and one double page title (Deploy 214, audit of 16 December 2026).
 *
 *   php cli-blog-fix-214.php           dry run: shows what would change
 *   php cli-blog-fix-214.php --apply   makes the change; the old texts are kept in ~/roc-blog-fix-214.json
 *   php cli-blog-fix-214.php --undo    puts the old texts back
 *
 * "the newest 48 cm cards": no graphics card is 48 cm long. "case reviews": the page it links to is a product list.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$keep = dirname($ROOT) . '/roc-blog-fix-214.json';
$apply = in_array('--apply', $argv, true);
const BF_POSTS = [
    'best-pc-cases-2026-for-gaming-our-top-picks' => ['text' => [   // Deploy 215: the 48 cm sentence has a narrow space (U+202F) in it, so the space can be any kind
        '/the newest 48(?:[\s\x{00A0}\x{202F}\x{2009}]|\\\\u(?:202f|00a0|2009)|&nbsp;)*cm cards/iu' => 'very long graphics cards',
        '/Our full catalog of case reviews lives in/u' => 'Our full list of PC cases lives in']],
    'athena-pro-gaming-chair-vs-autonomous-ergochair-pro-which-to-choose' => ['set' => ['meta_title' => 'Athena Pro vs ErgoChair Pro: Which Gaming Chair to Choose?']],
];
ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("No database connection. Nothing was changed.\n");
$save = function (string $slug, array $cols) use ($pdo): void {
    $st = $pdo->prepare('UPDATE blogs SET ' . implode(', ', array_map(function ($c) { return "`{$c}` = ?"; }, array_keys($cols))) . ' WHERE slug = ?');
    $st->execute(array_merge(array_values($cols), [$slug]));
};
if (in_array('--undo', $argv, true)) {
    $kept = json_decode((string)@file_get_contents($keep), true);
    if (!is_array($kept) || !$kept) exit("No kept texts found. Nothing was changed.\n");
    foreach ($kept as $slug => $cols) $save((string)$slug, $cols);
    exit("The old texts are back.\n");
}
echo 'Run On Console - two blog posts' . ($apply ? '' : ' (dry run)') . "\n";
$new = []; $old = [];
foreach (BF_POSTS as $slug => $do) {
    $st = $pdo->prepare('SELECT * FROM blogs WHERE slug = ? LIMIT 1');
    $st->execute([$slug]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) { echo "  not found: {$slug}\n"; continue; }
    foreach ($row as $c => $v) {
        if ($c === 'slug' || !(is_string($v) || $v === null)) continue;
        $x = isset($do['set'][$c]) ? $do['set'][$c] : (isset($do['text']) ? (preg_replace(array_keys($do['text']), array_values($do['text']), (string)$v) ?? (string)$v) : (string)$v);
        if ($x === (string)$v) continue;
        $new[$slug][$c] = $x; $old[$slug][$c] = $v;
        if (isset($do['set'][$c])) echo "  {$slug}\n    {$c}: \"{$v}\" -> \"{$x}\"\n";
        else foreach ($do['text'] as $a => $b) if (preg_match($a, (string)$v, $m)) echo "  {$slug}\n    {$c}: \"{$m[0]}\" -> \"{$b}\"\n";
    }
}
if (!$new) exit("Nothing to change (done before, or the texts are different now).\n");
if (!$apply) exit("\nNothing was changed. Add --apply to make the change.\n");
$kept = json_decode((string)@file_get_contents($keep), true) ?: [];
foreach ($kept as $slug => $cols) $old[$slug] = $cols + ($old[$slug] ?? []);   // the first, oldest texts stay
if (@file_put_contents($keep, json_encode($old, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) === false) exit("The old texts could not be kept. Nothing was changed.\n");
foreach ($new as $slug => $cols) $save((string)$slug, $cols);
echo "Done.\n";
