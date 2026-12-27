<?php
/**
 * Run On Console — tests for the game page hardware matching (Deploy 246).
 *
 *   php test-game-req-246.php      prints PASS/FAIL for each case; exit code 1 when one fails
 *
 * Covers: processor lines without a model count their clock speed (The Isle: "Quad-core 3.0 GHz" minimum and
 * "Quad-core 3.4 GHz" recommended gave the same processor list twice), the part lists never name a part weaker
 * than the need, the recommended lists differ from the minimum lists when the need differs, and the "our test" box.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
require_once $ROOT . '/api/v1/steam-req-lib.php';
require_once $ROOT . '/api/v1/game-pages-lib.php';
if (!function_exists('rocH')) { function rocH($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } }

$fail = 0; $n = 0;
$t = function (string $label, bool $ok, string $got = '') use (&$fail, &$n) {
    $n++; if (!$ok) $fail++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $label . ($ok || $got === '' ? '' : '  (got ' . $got . ')') . "\n";
};
$eq = function ($a, $b) { return abs((float)$a - (float)$b) < 0.001; };

echo "Processor lines without a model\n";
$isleMin = 'Quad-core Intel or AMD processor, 3.0 GHz or faster.';
$isleRec = 'Quad-core Intel or AMD processor, 3.4 GHz or faster.';
$t('The Isle minimum (quad-core 3.0 GHz) = 3', $eq(rocSrCpu($isleMin), 3), (string)rocSrCpu($isleMin));
$t('The Isle recommended (quad-core 3.4 GHz) = 3.5', $eq(rocSrCpu($isleRec), 3.5), (string)rocSrCpu($isleRec));
$t('quad-core 4.0 GHz = 4', $eq(rocSrCpu('Quad core CPU 4.0 GHz'), 4), (string)rocSrCpu('Quad core CPU 4.0 GHz'));
$t('quad-core with a comma (3,5 GHz) = 3.5', $eq(rocSrCpu('Quad-Core 3,5 GHz'), 3.5), (string)rocSrCpu('Quad-Core 3,5 GHz'));
$t('quad-core without a speed = 3', $eq(rocSrCpu('Any quad-core processor'), 3), (string)rocSrCpu('Any quad-core processor'));
$t('dual-core 2.4 GHz = 2', $eq(rocSrCpu('Dual-core 2.4 GHz'), 2), (string)rocSrCpu('Dual-core 2.4 GHz'));
$t('dual-core 3.2 GHz = 2.5', $eq(rocSrCpu('Dual-core 3.2 GHz'), 2.5), (string)rocSrCpu('Dual-core 3.2 GHz'));
$t('quad-core 3400 MHz = 3.5', $eq(rocSrCpu('Quad core 3400 MHz'), 3.5), (string)rocSrCpu('Quad core 3400 MHz'));

echo "Named processors keep their score (the clock speed does not change them)\n";
$t('Core i5-8400 with "2.8 GHz" = Core i5-8400', $eq(rocSrCpu('Intel Core i5-8400 2.8 GHz'), rocSrCpu('Intel Core i5-8400')), (string)rocSrCpu('Intel Core i5-8400 2.8 GHz'));
$t('Ryzen 5 2600 / Core i5-8400: the lower one counts', $eq(rocSrCpu('Intel Core i5-8400 / AMD Ryzen 5 2600'), min(rocSrCpu('Intel Core i5-8400'), rocSrCpu('AMD Ryzen 5 2600'))));

echo "Part lists\n";
$minL = rocGpPartsFor('cpu', rocSrCpu($isleMin)); $recL = rocGpPartsFor('cpu', rocSrCpu($isleRec));
$t('The Isle: the high-settings processors differ from the minimum ones', $minL !== $recL, implode(', ', $minL) . ' | ' . implode(', ', $recL));
foreach (['cpu', 'gpu'] as $kind) {
    $refs = rocGpRefs($kind); $bad = [];
    foreach ([1, 1.8, 2, 2.5, 3, 3.5, 4, 4.5, 5, 6, 7, 8, 9] as $need)
        foreach (rocGpPartsFor($kind, (float)$need) as $p) if (($refs[$p] ?? 0) < $need) $bad[] = $p . ' for ' . $need;
    $t("no {$kind} weaker than the need is listed", !$bad, implode('; ', $bad));
}
$t('no need = no list', rocGpPartsFor('gpu', null) === [] && rocGpPartsFor('cpu', 0.0) === []);

echo "Complete requirements\n";
$full = ['req' => ['min' => ['gpu' => 3, 'cpu' => 3, 'ram' => 8], 'rec' => ['gpu' => 5, 'cpu' => 4.5, 'ram' => 16]]];
$t('named minimum and recommended = complete', rocGpReqComplete($full));
$est = $full; $est['req']['min']['est'] = ['gpu' => true];
$t('an estimated part = not complete', !rocGpReqComplete($est));
$nr = $full; $nr['req']['nr'] = 1;
$t('no recommended = not complete', !rocGpReqComplete($nr));

echo "Our own test box\n";
$test = ['hw' => 'RTX 3060, Ryzen 5 5600, 16 GB', 'settings' => 'High', 'res' => '1080p', 'fps' => 72, 'date' => '2026-12-20', 'shots' => ['/uploads/tests/isle-1.webp', 'https://evil.example/x.png']];
$h = rocGpTestHtml($test, 'The Isle');
$t('filled test is shown', strpos($h, 'Our test: The Isle') !== false && strpos($h, '72') !== false);
$t('only /uploads/ screenshots are shown', strpos($h, '/uploads/tests/isle-1.webp') !== false && strpos($h, 'evil.example') === false);
$t('no FPS = no box', rocGpTestHtml(['hw' => 'x', 'date' => '2026-12-20'], 'X') === '');
$t('no date = no box', rocGpTestHtml(['hw' => 'x', 'fps' => 60], 'X') === '');
$t('empty test = no box', rocGpTestHtml([], 'X') === '');

echo "\n" . ($n - $fail) . " of {$n} passed.\n";
exit($fail ? 1 : 0);
