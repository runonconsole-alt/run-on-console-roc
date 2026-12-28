<?php
/**
 * Run On Console — tests for Deploy 248 (requirements that Steam does not give are not known).
 *
 *   php test-requirements-248.php
 *
 * Reads nothing from the database. The last group reads roc-steam-games.json when it is there (after
 * cli-requirements-248.php --apply): METRO 2039, Judas and Ananta have no score, EXODUS keeps its scores.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
require_once $ROOT . '/api/v1/steam-req-lib.php';
require_once $ROOT . '/api/v1/agent-lib.php';

$pass = 0; $fail = 0;
$t = function (string $name, bool $ok) use (&$pass, &$fail) { if ($ok) $pass++; else $fail++; echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . "\n"; };
$game = function (string $min, string $rec = '') { return rocSrBuildGame(['steam_appid' => 1, 'name' => 'Test', 'pc_requirements' => ['minimum' => $min, 'recommended' => $rec]], 2020); };
$known = function (array $g) { return rocSrKnown($g['req']); };
$li = function (array $rows) { return '<strong>Minimum:</strong><br><ul class="bb_ul">' . implode('', array_map(function ($k, $v) { return '<li><strong>' . $k . ':</strong> ' . $v . '<br></li>'; }, array_keys($rows), $rows)) . '</ul>'; };

echo "Run On Console - Deploy 248 tests\n\nNo requirements\n";
$g = $game('');
$t('empty table: no part known', $known($g) === []);
$t('empty table: no score is made up (graphics, processor, RAM are null)', $g['req']['min']['gpu'] === null && $g['req']['min']['cpu'] === null && $g['req']['min']['ram'] === null);
$g = $game($li(['OS' => 'TBD', 'Processor' => 'TBD', 'Memory' => 'TBD', 'Graphics' => 'TBD', 'Storage' => 'TBD']));
$t('"TBD" everywhere: no part known', $known($g) === []);
$g = $game($li(['OS' => 'TBA', 'Processor' => 'To be announced', 'Memory' => 'N/A', 'Graphics' => '-']));
$t('"TBA", "To be announced", "N/A", "-": no part known', $known($g) === []);
$g = $game('<strong>Minimum:</strong><br><ul class="bb_ul"><li>Requires a 64-bit processor and operating system<br></li><li><strong>OS:</strong> Windows 10 64-bit<br></li><li><strong>Processor:</strong> Requires a 64-bit processor and operating system<br></li></ul>');
$t('only the 64-bit line: no part known', $known($g) === []);
$t('only the 64-bit line: the OS stays', $g['min']['os'] === 'Windows 10 64-bit');
$g = $game('<strong>Minimum:</strong><br><ul class="bb_ul"><li><strong>OS:</strong> Windows 10<br></li><li><strong>DirectX:</strong> Version 12<br></li></ul>');
$t('a DirectX line alone names no graphics card', $known($g) === []);

echo "Partial requirements\n";
$g = $game($li(['OS' => 'TBD', 'Processor' => 'TBD', 'Memory' => '8 GB RAM', 'Graphics' => 'TBD', 'Storage' => '25 GB available space']));
$t('only the RAM: RAM known, processor and graphics card not', $known($g) === ['ram'] && $g['req']['min']['ram'] == 8.0);
$c = rocAgentCheck(['t' => 'Test', 'req' => $g['req'], 'min' => $g['min'], 'rec' => $g['rec']], 4.0, 6.0, 16.0);
$t('partial: no overall score', $c['percent'] === null && strpos($c['verdict'], 'no overall score') === 0);
$t('partial: the missing parts are named', $c['not_announced'] === ['graphics card', 'processor']);

echo "Full requirements\n";
$g = $game($li(['OS' => 'Windows 10 64-bit', 'Processor' => 'Intel Core i5-10400 / AMD Ryzen 5 3600', 'Memory' => '16 GB RAM', 'Graphics' => 'NVIDIA RTX 2060 6GB / AMD RX 6600 8GB', 'Storage' => '110 GB available space']),
           str_replace('Minimum', 'Recommended', $li(['Processor' => 'Intel Core i7-12700', 'Memory' => '16 GB RAM', 'Graphics' => 'NVIDIA RTX 3080'])));
$t('named parts: all three known', $known($g) === ['cpu', 'gpu', 'ram']);
$t('named parts: no estimate', empty($g['req']['min']['est']));
$t('named parts: the same scores as before (EXODUS-like: 6 / 6 / 16)', $g['req']['min']['cpu'] == 6 && $g['req']['min']['gpu'] == 6 && $g['req']['min']['ram'] == 16);
$c = rocAgentCheck(['t' => 'Test', 'req' => $g['req'], 'min' => $g['min'], 'rec' => $g['rec']], 8.5, 8.5, 16.0);
$t('full: a score as before', is_int($c['percent']) && $c['percent'] >= 90);

echo "Real old games with a low requirement (it stays: Steam says so)\n";
$g = $game('<strong>Minimum:</strong><br><ul class="bb_ul"><li>• Windows 7 SP1 or higher<br></li><li>• 1.80GHz Processor<br></li><li>• 2GB Memory<br></li><li>• DX10 Video card with 512MB of VRAM<br></li><li>• 2GB HDD space<br></li></ul>');
$t('Gone Home (bullets, no labels): all three known', $known($g) === ['cpu', 'gpu', 'ram']);
$t('Gone Home: 2 GB of RAM, read from Steam (not a default)', $g['req']['min']['ram'] == 2.0 && empty($g['req']['min']['est']['ram']));
$g = $game('<p><strong>Minimum:</strong> 1.7 GHz Processor, 512MB RAM, DirectX&reg; 8.1 level Graphics Card (Requires support for SSE), Windows&reg; 7 (32/64-bit)/Vista/XP, Mouse, Keyboard, Internet Connection<br></p><p><strong>Recommended:</strong> Pentium 4 processor (3.0GHz, or better), 1GB RAM, DirectX&reg; 9 level Graphics Card, Windows&reg; 7 (32/64-bit)/Vista/XP<br></p>');
$t('Portal (one line, no labels): all three known', $known($g) === ['cpu', 'gpu', 'ram']);
$t('Portal: 512 MB minimum, 1 GB recommended', $g['req']['min']['ram'] == 0.5 && $g['req']['rec']['ram'] == 1.0);
$t('Portal: the recommended part is its own block', $g['rec'] !== null && strpos($g['rec']['cpu'], 'Pentium 4') !== false);
$g = $game('<strong>Minimum:</strong><br><ul class="bb_ul"><li><strong>Operating System:</strong> Windows XP<br></li><li><strong>CPU:</strong> Intel single-core Pentium 4 processor at 2.4GHz<br></li><li><strong>RAM:</strong> 1 GB<br></li><li><strong>Video Card:</strong> Direct X 9.0c compliant video card with 128MB RAM<br></li></ul>');
$t('BioShock (labels "CPU:" and "RAM:"): all three known', $known($g) === ['cpu', 'gpu', 'ram'] && $g['req']['min']['ram'] == 1.0);
$g = $game('<strong>Minimum:</strong><br><ul class="bb_ul"><li><strong>OS *:</strong> Windows XP<br></li><li><strong>Processor:</strong> Pentium II 233 MHz<br></li><li><strong>Memory:</strong> 32 MB RAM<br></li><li><strong>Graphics Card:</strong> Video Card with 8 MB RAM<br></li></ul>');
$t('32 MB of RAM stays a number above 0 (not "not given")', $g['req']['min']['ram'] > 0 && $g['req']['min']['ram'] < 0.1);
$t('"OS *:" and "Graphics Card:" are read', $g['min']['os'] === 'Windows XP' && $g['min']['gpu'] !== '');

echo "Checker answer without requirements\n";
$g = $game('');
$c = rocAgentCheck(['t' => 'Test', 'req' => $g['req'], 'min' => $g['min'], 'rec' => $g['rec']], 1.8, 4.5, 8.0);
$t('no score (it was 5%, "below the minimum")', $c['percent'] === null && $c['verdict'] === 'system requirements not announced yet');

$file = $ROOT . '/roc-steam-games.json';
$d = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
if (is_array($d['games'] ?? null)) {
    require_once $ROOT . '/api/v1/game-pages-lib.php';
    echo "The data file (" . count($d['games']) . " games)\n";
    $by = [];
    foreach ($d['games'] as $x) $by[rocGpSlug((string)$x['t'])] = rocGameFix($x);
    foreach (['metro-2039', 'judas', 'ananta'] as $s) if (isset($by[$s])) {
        $t($s . ': not announced, no score', rocSrNoSpecs($by[$s]) && !rocGpRated($by[$s]));
        $t($s . ': not in the lists (without a graphics card, card pages, comparisons)', !rocGpRated($by[$s]) && rocGpHeavierThan($by[$s], $by)['all'] === null && rocGpWeight($by[$s]) === ['', '']);
    }
    if (isset($by['exodus'])) {
        $e = $by['exodus']['req'];
        $t('exodus: scores 6 / 6 / 16 (minimum), 8 / 8.5 / 16 (recommended), as before', $e['min']['cpu'] == 6 && $e['min']['gpu'] == 6 && $e['min']['ram'] == 16 && $e['rec']['cpu'] == 8 && $e['rec']['gpu'] == 8.5 && $e['rec']['ram'] == 16);
        $t('exodus: in the lists as before', rocGpRated($by['exodus']));
    }
    $made = 0;
    foreach ($d['games'] as $x) foreach (['cpu', 'gpu', 'ram'] as $k) if (is_numeric($x['req']['min'][$k] ?? null) && rocSrBlank((string)($x['min'][$k] ?? '')) && rocSrBlank((string)($x['rec'][$k] ?? ''))) { $made++; break; }
    $t('no game has a score for a part without text from Steam (' . $made . ')', $made === 0);
}

echo "\n{$pass} of " . ($pass + $fail) . " passed.\n";
exit($fail ? 1 : 0);
