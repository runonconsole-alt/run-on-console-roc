<?php
/**
 * Run On Console — content batch 1 (Deploy 236, owner approved 25 December 2026).
 *
 *   php cli-content-236.php           dry run: shows what would change
 *   php cli-content-236.php --apply   makes the change; the old texts are kept in ~/roc-content-236.json
 *   php cli-content-236.php --undo    puts the old texts back
 *
 * 1. "Best PC Cases 2026 for Gaming" rewritten. Every spec on the old page was wrong when checked against the makers
 *    (example: Pure Base 501 Airflow GPU length said 420 mm, it is 368 mm) and three boxes pointed to product pages
 *    that Deploy 220 removed. New text: quick picks, checked specs with sources, how we picked, FAQ, keyword links.
 * 2. Four related posts get one sentence that links to it (skipped when the link is already there).
 * 3. Its slug goes first in cms_settings.content_checked (llms.txt lists those as "Recently updated guides").
 * After --apply: php cli-llms.php --apply, then Cloudflare Purge Everything.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$keep = dirname($ROOT) . '/roc-content-236.json';
$apply = in_array('--apply', $argv, true);

const C236_SLUG = 'best-pc-cases-2026-for-gaming-our-top-picks';
const C236_URL = '/blogs/best-pc-cases-2026-for-gaming-our-top-picks/';

$C236_SET = [
    'meta_title' => 'Best PC Cases 2026 for Gaming: 6 Picks With Real Specs',
    'meta_description' => 'Six of the best PC cases for gaming in 2026, with checked GPU length, cooler height and fan specs. Quick picks for airflow, quiet builds, big GPUs and budget.',
    'excerpt' => 'Six of the best PC cases for gaming in 2026 with specs checked against each maker: quick picks for quiet builds, value, glass showcase builds, big GPUs and maximum airflow.',
    'content' => <<<'HTML'
<p><em>By Omar Abobakar, founder of Run On Console. Updated 25 December 2026.</em></p>
<p>A case decides three things you will feel every day: how hot your graphics card runs, how loud the PC is, and how easy the build is. Below are six cases we would put a gaming PC in this year, with the numbers that matter checked against each maker's own spec sheet.</p>
<p><strong>How we picked:</strong> we compared official specifications (GPU length, CPU cooler height, fans in the box, radiator support) and read independent reviews from sites that test cases. We have not lab-tested these six cases ourselves, so we do not quote temperatures or noise levels we did not measure. Where sources disagree on a number, we say so.</p>
<h2>Quick picks</h2>
<table>
<thead><tr><th>If you want</th><th>Pick</th><th>Why</th></tr></thead>
<tbody>
<tr><td>A quiet build that still breathes</td><td>be quiet! Pure Base 501 Airflow</td><td>Mesh front, two 140 mm Pure Wings 3 fans included</td></tr>
<tr><td>The best value for an ATX build</td><td>Corsair 3200D Airflow</td><td>Three RS120 fans included, 360 mm top radiator, USB-C 20 Gbps</td></tr>
<tr><td>A glass showcase build</td><td>Corsair 3500X</td><td>Glass on two sides, room for ten 120 mm fans</td></tr>
<tr><td>A bigger quiet case with fans</td><td>be quiet! Shadow Base 800</td><td>Three 140 mm fans, graphics cards up to 430 mm</td></tr>
<tr><td>Maximum airflow and huge GPUs</td><td>Cooler Master HAF 700</td><td>Graphics cards up to 490 mm, SSI-EEB boards</td></tr>
<tr><td>A flagship showpiece</td><td>Cooler Master Cosmos Alpha</td><td>Aluminum frame, two 200 mm fans, EEB boards</td></tr>
</tbody>
</table>
<p>Not sure which size you need? Our <a href="/blogs/pc-case-sizes-explained-atx-micro-atx-mini-itx-guide/">PC case sizes guide for ATX, Micro-ATX and Mini-ITX</a> explains it in five minutes.</p>
<h2>1. be quiet! Pure Base 501 Airflow: best quiet airflow case</h2>
<p><strong>Who it is for:</strong> a mid-range or high-end gaming PC that should stay quiet under load.</p>
<ul>
<li>Mid-tower for ATX, Micro-ATX and Mini-ITX boards</li>
<li>Mesh front panel</li>
<li>Two 140 mm Pure Wings 3 PWM fans included (front and rear)</li>
<li>Graphics cards up to 368 mm</li>
<li>Up to a 360 mm radiator in the front, 240 mm on top</li>
</ul>
<p><strong>Good:</strong> be quiet! tunes its fans for low noise, and the mesh front lets them run slowly. <strong>Watch out:</strong> 368 mm is enough for most cards, but measure the biggest models before you buy. Only two fans come in the box, so a hot CPU may want a third.</p>
<h2>2. Corsair 3200D Airflow: best value ATX case</h2>
<p><strong>Who it is for:</strong> a first build or a budget build that should not feel cheap.</p>
<ul>
<li>Mid-tower for ATX, Micro-ATX and Mini-ITX, including reverse-connector boards</li>
<li>Three RS120 fans included at the front (PWM or ARGB version)</li>
<li>Graphics cards up to 375 mm with the front fans fitted, 400 mm without</li>
<li>CPU coolers up to 165 mm, 360 mm radiator on top</li>
<li>Front USB 3.2 Gen 2x2 Type-C (20 Gbps)</li>
</ul>
<p><strong>Good:</strong> three fans in the box means good airflow without buying extras, and back-connector motherboards hide the cables. <strong>Watch out:</strong> 165 mm cooler height rules out the tallest air coolers.</p>
<h2>3. Corsair 3500X: best glass showcase case</h2>
<p><strong>Who it is for:</strong> a build you want to look at, with RGB fans and a clean side view.</p>
<ul>
<li>Mid-tower with glass on the front corner and side</li>
<li>Room for up to ten 120 mm or five 140 mm fans</li>
<li>Graphics cards up to 410 mm (Corsair's manual; its EU product page says 425 mm)</li>
<li>CPU coolers up to 170 mm, 360 mm radiators on top and side</li>
<li>The basic model has no fans; the ARGB version includes three RS120 ARGB fans</li>
</ul>
<p><strong>Good:</strong> huge fan and radiator support for a mid-tower. <strong>Watch out:</strong> buy the version with fans, or budget for three to five fans, because a glass box without fans runs hot.</p>
<h2>4. be quiet! Shadow Base 800: best bigger quiet case</h2>
<p><strong>Who it is for:</strong> a powerful PC with a long graphics card that should still be quiet.</p>
<ul>
<li>Supports E-ATX, ATX, Micro-ATX and Mini-ITX</li>
<li>Three 140 mm Pure Wings 3 PWM fans included</li>
<li>Graphics cards up to 430 mm</li>
<li>CPU coolers up to 180 mm</li>
<li>Room for up to eight fans</li>
</ul>
<p><strong>Good:</strong> three large fans included and space for the biggest cards. <strong>Watch out:</strong> it is a big case, so check your desk space. See how it compares with its smaller brother in <a href="/blogs/be-quiet-pure-base-501-airflow-vs-be-quiet-shadow-base-800/">Pure Base 501 Airflow vs Shadow Base 800</a>.</p>
<h2>5. Cooler Master HAF 700: best for maximum airflow</h2>
<p><strong>Who it is for:</strong> a high-end PC with a very large graphics card, or a builder who wants room for everything.</p>
<ul>
<li>Full tower for boards up to SSI-EEB</li>
<li>Graphics cards up to 490 mm</li>
<li>CPU coolers up to 166 mm (one listing says 185 mm, so check your version)</li>
<li>Power supplies up to 200 mm</li>
</ul>
<p><strong>Good:</strong> few cases fit a longer graphics card. <strong>Watch out:</strong> it is heavy and large, and 166 mm cooler height means a liquid cooler is the better choice for a hot CPU.</p>
<h2>6. Cooler Master Cosmos Alpha: best flagship showpiece</h2>
<p><strong>Who it is for:</strong> an enthusiast build where looks matter as much as cooling.</p>
<ul>
<li>Full tower with an aluminum frame and a glass side panel</li>
<li>Two 200 mm fans included</li>
<li>E-ATX and EEB boards, graphics cards up to 400 mm, power supplies up to 240 mm</li>
<li>420 mm radiator support</li>
<li>About $400 at launch (Newegg listed it at $399.99)</li>
</ul>
<p><strong>Good:</strong> a true flagship design with room for big custom cooling. <strong>Watch out:</strong> reviewers call it more showpiece than practical, and it is large (669 x 330 x 639 mm). We compare it with the HAF 700 in <a href="/blogs/cooler-master-cosmos-alpha-vs-haf-700-which-should-you-buy/">Cosmos Alpha vs HAF 700: which should you buy?</a></p>
<h2>Spec comparison</h2>
<table>
<thead><tr><th>Case</th><th>Boards</th><th>Max GPU</th><th>Max cooler</th><th>Fans included</th></tr></thead>
<tbody>
<tr><td>Pure Base 501 Airflow</td><td>ATX</td><td>368 mm</td><td>check the spec sheet</td><td>2 x 140 mm</td></tr>
<tr><td>Corsair 3200D Airflow</td><td>ATX</td><td>375 mm (400 mm without front fans)</td><td>165 mm</td><td>3 x 120 mm</td></tr>
<tr><td>Corsair 3500X</td><td>ATX</td><td>410 mm</td><td>170 mm</td><td>none (ARGB version: 3 x 120 mm)</td></tr>
<tr><td>Shadow Base 800</td><td>E-ATX</td><td>430 mm</td><td>180 mm</td><td>3 x 140 mm</td></tr>
<tr><td>HAF 700</td><td>SSI-EEB</td><td>490 mm</td><td>166 mm</td><td>depends on the version</td></tr>
<tr><td>Cosmos Alpha</td><td>EEB</td><td>400 mm</td><td>check the spec sheet</td><td>2 x 200 mm</td></tr>
</tbody>
</table>
<h2>How to choose the right gaming case</h2>
<ol>
<li><strong>Measure your graphics card first.</strong> Compare its length with the case's GPU limit and keep 10 to 20 mm spare for cables. Our <a href="/blogs/pc-case-specs-explained-what-really-matters-for-your-build/">PC case specs explained</a> guide shows which numbers matter.</li>
<li><strong>Count the fans in the box.</strong> A case with no fans can cost more in the end than one with three included. Our <a href="/blogs/pc-case-fan-airflow-guide-set-up-fans-for-optimal-cooling/">PC case fan airflow guide</a> shows where to put them.</li>
<li><strong>Pick your cooler before the case.</strong> Tall air coolers need cooler height; liquid coolers need radiator space.</li>
<li><strong>Match the case to the PC.</strong> A strong graphics card in a small, closed case loses performance to heat. Check what your parts can run with our <a href="/what-games-can-my-pc-run/">Can I run it checker</a> and the <a href="/fps-checker/">FPS checker</a>, and see if your CPU holds back your GPU with the <a href="/bottleneck-calculator/">bottleneck calculator</a>.</li>
<li><strong>On a budget?</strong> Start with our <a href="/blogs/best-budget-pc-cases-2026-top-picks-for-value/">best budget PC cases 2026</a>.</li>
</ol>
<h2>FAQ</h2>
<h3>What is the best PC case for gaming in 2026?</h3>
<p>For most gaming PCs, the be quiet! Pure Base 501 Airflow (quiet, mesh front) or the Corsair 3200D Airflow (three fans included, good value). For very long graphics cards, the Cooler Master HAF 700 fits cards up to 490 mm.</p>
<h3>How much GPU clearance do I need?</h3>
<p>Check your card's length on the maker's page and add 10 to 20 mm. Many high-end cards are longer than 300 mm; all six cases here take at least 368 mm.</p>
<h3>Is a mesh front better than glass for gaming?</h3>
<p>For temperatures, usually yes: mesh lets the front fans pull in more air. Glass looks better; if you choose glass, make sure the case has enough fans and side or bottom intakes.</p>
<h3>How many fans does a gaming PC case need?</h3>
<p>Two intake fans and one exhaust fan is a good minimum for a gaming PC. High-end graphics cards and CPUs benefit from three intakes.</p>
<h3>Can I fit a 360 mm radiator in these cases?</h3>
<p>The Corsair 3200D (top), Corsair 3500X (top or side) and Pure Base 501 Airflow (front) take a 360 mm radiator, and the Cosmos Alpha supports up to 420 mm.</p>
<h2>Sources</h2>
<ul>
<li><a href="https://www.corsair.com/us/en/explorer/diy-builder/cases/corsair-3200d-everything-you-need-to-know/" rel="noopener">Corsair: 3200D, everything you need to know</a></li>
<li><a href="https://www.corsair.com/us/en/explorer/diy-builder/cases/3500x-mid-tower-case/" rel="noopener">Corsair: 3500X manual and specifications</a></li>
<li><a href="https://www.bequiet.com/en/case/5322" rel="noopener">be quiet!: Pure Base 501 Airflow</a> and the <a href="https://overclock3d.net/reviews/cases_cooling/be-quiet-pure-base-501-airflow-pc-case-review/" rel="noopener">Overclock3D review</a></li>
<li><a href="https://www.bequiet.com/en/case/4478" rel="noopener">be quiet!: Shadow Base 800</a></li>
<li><a href="https://www.coolermaster.com/en-in/products/haf-700.html" rel="noopener">Cooler Master: HAF 700</a> and <a href="https://www.guru3d.com/news-story/cooler-master-haf-700-high-airflow-full-tower-supporting-ssi-eeb-form-factor.html" rel="noopener">Guru3D</a></li>
<li><a href="https://www.coolermaster.com/en-us/products/cosmos-alpha.html" rel="noopener">Cooler Master: Cosmos Alpha</a> and the <a href="https://www.tomshardware.com/pc-components/pc-cases/hands-on-with-cooler-masters-cosmos-alpha-full-tower-chassis" rel="noopener">Tom's Hardware hands-on</a></li>
</ul>
HTML
];

// One sentence that links to the rewritten post, with a keyword anchor (added before the FAQ, or at the end).
const C236_LINKS = [
    'best-graphics-cards-2026-for-gaming-our-top-picks' => '<p>Long cards need room: see our <a href="/blogs/best-pc-cases-2026-for-gaming-our-top-picks/">best PC cases for gaming</a> with checked GPU clearance for each case.</p>',
    'best-budget-pc-cases-2026-top-picks-for-value' => '<p>Can spend a little more? Our <a href="/blogs/best-pc-cases-2026-for-gaming-our-top-picks/">best PC cases 2026</a> list adds quiet, showcase and full-tower picks with checked specs.</p>',
    'pc-case-sizes-explained-atx-micro-atx-mini-itx-guide' => '<p>Know your size? Compare real cases in our <a href="/blogs/best-pc-cases-2026-for-gaming-our-top-picks/">best gaming PC cases of 2026</a>.</p>',
    'gta-6-pc-price-gpu-guide-for-the-future-port' => '<p>Planning a new build for it? Pick <a href="/blogs/best-pc-cases-2026-for-gaming-our-top-picks/">a PC case with room for a long GPU</a> before you buy the card.</p>',
];

ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("No database connection. Nothing was changed.\n");
$cols = [];
$st = $pdo->query('SELECT * FROM blogs LIMIT 0');
for ($i = 0; $st && $i < $st->columnCount(); $i++) {
    $m = $st->getColumnMeta($i);
    if (!empty($m['name'])) $cols[$m['name']] = true;
}
$save = function (string $slug, array $set) use ($pdo, $cols): void {
    $set = array_intersect_key($set, $cols);
    if (!$set) return;
    $st = $pdo->prepare('UPDATE blogs SET ' . implode(', ', array_map(function ($c) { return "`{$c}` = ?"; }, array_keys($set))) . ' WHERE slug = ?');
    $st->execute(array_merge(array_values($set), [$slug]));
};
$getSetting = function () use ($pdo) {
    $st = $pdo->prepare('SELECT setting_value FROM cms_settings WHERE setting_key = ? LIMIT 1');
    $st->execute(['content_checked']);
    $v = $st->fetchColumn();
    return $v === false ? null : (string)$v;
};
$putSetting = function (?string $v) use ($pdo): void {
    $pdo->prepare('DELETE FROM cms_settings WHERE setting_key = ?')->execute(['content_checked']);
    if ($v !== null) $pdo->prepare('INSERT INTO cms_settings (setting_key, setting_value, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP)')->execute(['content_checked', $v]);
};

if (in_array('--undo', $argv, true)) {
    $kept = json_decode((string)@file_get_contents($keep), true);
    if (!is_array($kept) || !isset($kept['posts'])) exit("No kept texts found. Nothing was changed.\n");
    foreach ($kept['posts'] as $slug => $set) $save((string)$slug, $set);
    $putSetting($kept['content_checked']);
    exit("The old texts are back. Run php cli-llms.php --apply and purge Cloudflare.\n");
}

echo 'Run On Console - content batch 1 (Deploy 236)' . ($apply ? '' : ' (dry run)') . "\n";
$new = []; $old = [];
$row = function (string $slug) use ($pdo) {
    $st = $pdo->prepare('SELECT * FROM blogs WHERE slug = ? LIMIT 1');
    $st->execute([$slug]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
};
$now = date('Y-m-d H:i:s');

$r = $row(C236_SLUG);
if (!$r) exit("Not found: " . C236_SLUG . ". Nothing was changed.\n");
if (strpos((string)$r['content'], 'Updated 25 December 2026') !== false) echo "  " . C236_SLUG . ": already rewritten, skipped\n";
else {
    foreach ($C236_SET as $c => $v) { $new[C236_SLUG][$c] = $v; $old[C236_SLUG][$c] = $r[$c] ?? null; }
    foreach (['content_modified_at', 'updated_at'] as $c) if (isset($cols[$c])) { $new[C236_SLUG][$c] = $now; $old[C236_SLUG][$c] = $r[$c] ?? null; }
    echo "  " . C236_SLUG . ": new text (" . str_word_count(strip_tags($C236_SET['content'])) . " words), meta title, meta description, excerpt\n";
}
foreach (C236_LINKS as $slug => $p) {
    $x = $row($slug);
    if (!$x) { echo "  not found: {$slug}\n"; continue; }
    $c = (string)$x['content'];
    if (strpos($c, C236_URL) !== false) { echo "  {$slug}: already links to it, skipped\n"; continue; }
    $c2 = preg_match('~<h2[^>]*>\s*(?:FAQs?|Frequently asked questions|Common questions)~i', $c, $fm, PREG_OFFSET_CAPTURE)
        ? substr($c, 0, $fm[0][1]) . $p . "\n" . substr($c, $fm[0][1]) : rtrim($c) . "\n" . $p;
    $new[$slug] = ['content' => $c2]; $old[$slug] = ['content' => $c];
    echo "  {$slug}: one link sentence added\n";
}
if (!$new) exit("Nothing to change (done before).\n");
if (!$apply) exit("\nNothing was changed. Add --apply to make the change.\n");

$kept = json_decode((string)@file_get_contents($keep), true);
if (!is_array($kept) || !isset($kept['posts'])) $kept = ['posts' => [], 'content_checked' => $getSetting()];
foreach ($old as $slug => $set) $kept['posts'][$slug] = ($kept['posts'][$slug] ?? []) + $set;   // the first, oldest texts stay
if (@file_put_contents($keep, json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) === false) exit("The old texts could not be kept. Nothing was changed.\n");
foreach ($new as $slug => $set) $save((string)$slug, $set);
$list = json_decode((string)$getSetting(), true);
$list = is_array($list) ? array_values(array_diff($list, [C236_SLUG])) : [];
array_unshift($list, C236_SLUG);
$putSetting(json_encode(array_slice($list, 0, 50)));
echo "Done. Now run: php cli-llms.php --apply, then Cloudflare Purge Everything.\n";
