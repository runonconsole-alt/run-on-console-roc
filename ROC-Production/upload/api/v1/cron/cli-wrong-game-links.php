<?php
/**
 * Run On Console — wrong game links in posts (Deploy 209). The old writer linked plain words to a game page
 * ("1 TB and 2 TB" went to Attack on Titan 2). The words stay; the link goes, or points to the right page.
 *
 *   php cli-wrong-game-links.php           dry run
 *   php cli-wrong-game-links.php --apply   does it (a copy of each changed post in ~/roc-posts-before-209.json)
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$apply = in_array('--apply', $argv, true);
// [game slug, the words, right page or '']. Only these exact pairs change.
const WG = [['grand-theft-auto-san-andreas-the-definitive-edition', 'AMD Radeon', ''], ['attack-on-titan-2-a-o-t-2', 'and 2', ''],
    ['poppy-playtime', '16GB of RAM', '/can-i-run/16gb-ram-games/'], ['sifu', '16GB RAM', '/can-i-run/16gb-ram-games/'], ['maneater', 'Steam Deck', '/can-i-run/steam-deck/'],
    ['salt-and-sanctuary', 'any other', ''], ['aliens-dark-descent', '1440p monitor', ''], ['the-beginners-guide', 'game requirements', '/can-i-run/'],
    ['dynasty-warriors-origins', 'AMD Ryzen 5 5600', '']];
ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("Database unavailable. Nothing was changed.\n");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
echo 'Run On Console - wrong game links in posts' . ($apply ? '' : ' (dry run)') . "\n\n";
$new = []; $old = []; $n = 0;
foreach ($pdo->query("SELECT id, title, content FROM blogs WHERE content LIKE '%/can-i-run/%'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $c = (string)$r['content']; $k = 0;
    foreach (WG as [$slug, $words, $to]) {
        $re = '#<a\b[^>]*\bhref=(["\'])(?:https://runonconsole\.com)?/can-i-run/' . preg_quote($slug, '#') . '/?\1[^>]*>(\s*' . str_replace(' ', '\s+', preg_quote($words, '#')) . '\s*)</a>#i';
        $x = preg_replace_callback($re, function ($m) use ($to) { return $to === '' ? $m[2] : '<a href="' . $to . '">' . $m[2] . '</a>'; }, $c, -1, $q);
        if (is_string($x)) { $c = $x; $k += $q; }
    }
    if (!$k) continue;
    $n += $k; $new[$r['id']] = $c; $old[$r['id']] = $r['content'];
    echo "  {$k}x  {$r['title']}\n";
}
echo "\n{$n} link(s) in " . count($new) . " post(s)\n";
if ($apply && $new) {
    $f = dirname($ROOT) . '/roc-posts-before-209.json';
    if (!is_file($f)) {
        $j = json_encode($old, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($j) || @file_put_contents($f, $j) !== strlen($j)) exit("The safety copy could not be saved. Nothing was changed.\n");
    }
    foreach ($new as $id => $c) $pdo->prepare('UPDATE blogs SET content = ? WHERE id = ?')->execute([$c, $id]);
    echo "Done.\n";
} elseif (!$apply) echo "Dry run: nothing changed. Run again with --apply.\n";
