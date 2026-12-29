<?php
/**
 * Run On Console — requirements that Steam does not give are not known (Deploy 248).
 *
 *   php cli-requirements-248.php                    dry run: the counts before and after, with examples
 *   php cli-requirements-248.php --fetch            also asks Steam again for the games whose stored text names no part
 *                                                   (old one-line pages such as Portal; games that were "TBD" before)
 *   php cli-requirements-248.php --fetch --apply    writes roc-steam-games.json (a copy goes to roc-steam-backups first)
 *
 * Before, an empty or "TBD" processor, graphics card or RAM was read as the weakest PC (graphics 1, processor 1.5,
 * 2 GB RAM), so METRO 2039, Judas and Ananta read as "runs on integrated graphics". Now a part that Steam does not
 * give has no score (null): the page says "not announced", and the game is in no list that needs the part.
 * Every game is scored again from its stored text with the same rules as new games (steam-req-lib.php rocSrReq).
 * To undo: copy the backup back over public_html/roc-steam-games.json.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$args = array_slice($argv, 1);
$apply = in_array('--apply', $args, true);
$fetch = in_array('--fetch', $args, true);
require_once $ROOT . '/api/v1/steam-req-lib.php';

echo "Run On Console - requirements that Steam does not give (Deploy 248)\n\n";
$file = $ROOT . '/roc-steam-games.json';
$d = json_decode((string)@file_get_contents($file), true);
if (!is_array($d) || !is_array($d['games'] ?? null)) exit("STOP: could not read {$file}\n");
require_once $ROOT . '/api/v1/game-pages-lib.php';
$index = array_flip((array)(json_decode((string)@file_get_contents($ROOT . '/api/v1/games-index.json'), true)['slugs'] ?? []));
$slug = function (string $t) { return rocGpSlug($t); };

// A part counts as given when its text says something (not empty, not "TBD") or, for the old data, when it was not estimated.
$given = function (?array $b, string $k): bool { return is_array($b) && !rocSrBlank((string)($b[$k] ?? '')); };
$cat = function (array $req): string { $n = count(rocSrKnown($req)); return $n === 0 ? 'none' : ($n < 3 ? 'partial' : 'full'); };

// Before: what the pages show now. "Made up" = a part with a score but no text from Steam.
$before = ['made_up' => 0, 'made_up_all' => 0];
foreach ($d['games'] as $g) {
    $mk = 0;
    foreach (['cpu', 'gpu', 'ram'] as $k) if (is_numeric($g['req']['min'][$k] ?? null) && !$given($g['min'] ?? null, $k) && !$given($g['rec'] ?? null, $k)) $mk++;
    if ($mk) $before['made_up']++;
    if ($mk === 3) $before['made_up_all']++;
}

// Steam again for the games whose text names no part at all.
$asked = 0; $got = 0; $busy = false;
if ($fetch) {
    $todo = [];
    foreach ($d['games'] as $i => $g) {
        if ((int)($g['appid'] ?? 0) <= 0) continue;
        $n = 0; foreach (['cpu', 'gpu', 'ram'] as $k) if ($given($g['min'] ?? null, $k)) $n++;
        if ($n < 3) $todo[] = $i;   // a part missing: old labels ("CPU:", "Graphics Card:") or a one-line page the old parser did not read
    }
    echo count($todo) . " games miss a part in their stored text: asking Steam again (about " . ceil(count($todo) * 1.6 / 60) . " minutes)...\n";
    foreach ($todo as $n => $i) {
        $id = (int)$d['games'][$i]['appid'];
        $raw = null;
        for ($try = 0; $try < 2 && $raw === null; $try++) {
            $ctx = stream_context_create(['http' => ['timeout' => 20, 'header' => "User-Agent: Mozilla/5.0 (compatible; RunOnConsole/1.0)\r\n"]]);
            $body = @file_get_contents('https://store.steampowered.com/api/appdetails?appids=' . $id . '&l=english', false, $ctx);
            $raw = is_string($body) ? json_decode($body, true) : null;
            if ($raw === null) sleep(60);   // Steam busy: one more try a minute later
        }
        $asked++;
        if ($raw === null) { $busy = true; echo "  Steam does not answer: stopped after {$asked}. Run again later; the rest keep their text.\n"; break; }
        $app = !empty($raw[$id]['success']) ? (array)$raw[$id]['data'] : null;
        if ($app && !empty($app['pc_requirements']['minimum'])) {
            $new = rocSrBuildGame($app + ['steam_appid' => $id, 'name' => (string)$d['games'][$i]['t']], (int)($d['games'][$i]['y'] ?? 0));
            $d['games'][$i]['min'] = $new['min'];
            $d['games'][$i]['rec'] = $new['rec'];
            $got++;
        }
        $d['games'][$i]['checked'] = time();
        if (($n + 1) % 25 === 0) echo '  ' . ($n + 1) . ' of ' . count($todo) . "\n";
        usleep(1600000);
    }
    echo "  {$asked} asked, {$got} with requirements on Steam.\n\n";
}

// After: every game scored again from its text; "TBD" text goes.
$after = ['none' => 0, 'partial' => 0, 'full' => 0]; $changed = 0; $ex = []; $noneEx = []; $inIndex = []; $exodus = '';
foreach ($d['games'] as $i => $g) {
    $old = $g['req'] ?? [];
    foreach (['min', 'rec'] as $k) if (is_array($g[$k] ?? null)) foreach ($g[$k] as $f => $v) if (rocSrBlank((string)$v)) $d['games'][$i][$k][$f] = '';
    $min = (array)($d['games'][$i]['min'] ?? []); $min += ['os' => '', 'cpu' => '', 'ram' => '', 'gpu' => '', 'storage' => ''];
    $rec = is_array($d['games'][$i]['rec'] ?? null) ? $d['games'][$i]['rec'] + ['os' => '', 'cpu' => '', 'ram' => '', 'gpu' => '', 'storage' => ''] : null;
    if ($rec !== null && trim(implode('', array_map('strval', $rec))) === '') $rec = null;
    $new = rocSrReq($min, $rec);
    $d['games'][$i]['req'] = $new;
    $c = $cat($new); $after[$c]++;
    $s = $slug((string)$g['t']);
    $same = true;
    foreach (['min', 'rec'] as $b) foreach (['cpu', 'gpu', 'ram'] as $k) {
        $o = $old[$b][$k] ?? null; $n = $new[$b][$k] ?? null;
        if (($o === null) !== ($n === null) || ($o !== null && abs((float)$o - (float)$n) > 0.001)) $same = false;
    }
    if (!$same) {
        $changed++;
        if (count($ex) < 25 && $c !== 'none') $ex[] = '  ' . $g['t'] . ': ' . json_encode($old['min'] ?? null) . ' -> ' . json_encode($new['min']);
    }
    if ($c === 'none' && count($noneEx) < 40) $noneEx[] = $s;
    if ($c !== 'full' && isset($index[$s])) $inIndex[] = $s . ' (' . $c . ')';
    if ($s === 'exodus') $exodus = $same ? 'Exodus: the same scores as before.' : 'Exodus CHANGES: ' . json_encode($old) . ' -> ' . json_encode($new);
}

echo "BEFORE (what the pages show now)\n";
echo '  ' . count($d['games']) . " games; {$before['made_up']} have at least one part with a score but no text from Steam; {$before['made_up_all']} have no part from Steam at all but show scores.\n\n";
echo "AFTER\n";
echo "  {$after['full']} with processor, graphics card and RAM; {$after['partial']} with some of them (the rest: \"not announced\"); {$after['none']} with none (\"System requirements not announced yet\").\n";
echo "  {$changed} games change. " . ($exodus ?: 'Exodus: not in the list.') . "\n\n";
echo "Examples that change:\n" . implode("\n", $ex) . "\n\n";
echo "Some games without requirements now:\n  " . implode(', ', $noneEx) . "\n\n";
echo 'Pages in Google (games-index.json) that are no longer complete: ' . ($inIndex ? implode(', ', $inIndex) : 'none') . "\n\n";
if (!$apply) exit("Dry run: nothing changed. Run again with --apply" . ($fetch ? '' : ' (and --fetch to ask Steam again for the games without text)') . ".\n");

$bdir = dirname($ROOT) . '/roc-steam-backups';
if (!is_dir($bdir)) @mkdir($bdir, 0700, true);
$backup = $bdir . '/roc-steam-games-' . date('Ymd-His') . '-before-248.json';
if (!@copy($file, $backup)) exit("STOP: could not write the backup {$backup}\n");
$d['updated'] = gmdate('Y-m-d');
$tmp = $file . '.roc-tmp';
if (@file_put_contents($tmp, json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false || !@rename($tmp, $file)) exit("STOP: could not write {$file}\n");
@touch($file);   // the game pages' list (rocGpIndexRead) is made again from the new file
echo "Done. Backup: {$backup}\nUndo: cp {$backup} {$file}\n";
