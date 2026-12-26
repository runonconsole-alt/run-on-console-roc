<?php
/**
 * Run On Console — content batch 6 (Deploy 242, owner approved 26 December 2026).
 *
 *   php cli-content-242.php           dry run: shows what would change
 *   php cli-content-242.php --apply   makes the change; the old values are kept in ~/roc-content-242.json
 *   php cli-content-242.php --undo    puts the old values back
 *
 * Draft: Content-Drafts/06-batch6-chair-maps-vbios.md.
 *  - Blacklyte Athena Pro review: specs checked against Blacklyte (330 lb, 90-149 degrees, built-in lumbar).
 *  - Biggest open world maps guide: the actually biggest maps, the source of each size, official PC requirements.
 *  - News, Panchovix VBIOS tools: the hardware risk is not "eliminated"; tools and cards corrected.
 * The slugs go first in content_checked.
 * After --apply: php cli-llms.php --apply, then Cloudflare Purge Everything.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$keep = dirname($ROOT) . '/roc-content-242.json';
$apply = in_array('--apply', $argv, true);
$D = json_decode(<<<'JSON'
{
 "compare": {},
 "products": {},
 "posts": {
  "blacklyte-athena-pro-gaming-chair-review-is-it-worth-buying": {
   "title": "Blacklyte Athena Pro Review: Is It Worth Buying?",
   "meta_title": "Blacklyte Athena Pro Review: Specs, Comfort and Price",
   "meta_description": "Blacklyte Athena Pro review: checked specs (330 lb limit, 149° recline, built-in 4-way lumbar, magnetic head pillow), what reviewers liked and who it fits.",
   "excerpt": "The Athena Pro is a mid-priced gaming chair with built-in 4-way lumbar support, a magnetic memory foam head pillow and a 330 lb (150 kg) limit. Reviewers like its comfort and price; the leatherette marks easily.",
   "content": "<p><strong>How we made this review:</strong> we have not tested the Athena Pro ourselves. The specs come from Blacklyte's Athena Pro page (checked on 26 December 2026) and the opinions from reviews by sites that tested it, listed at the end.</p>\n<p>The Athena Pro is Blacklyte's main gaming chair. It aims at players who want a Secretlab-style chair for less money: a firm, wraparound backrest, lumbar support built into the back instead of a loose cushion, and a head pillow held by magnets.</p>\n<h2>Key specifications</h2>\n<table><thead><tr><th>Spec</th><th>Blacklyte Athena Pro</th></tr></thead><tbody><tr><td>Size</td><td>One size, for people about 165 to 190 cm (5'5\" to 6'3\")</td></tr><tr><td>Maximum user weight</td><td>150 kg (330 lb)</td></tr><tr><td>Recline</td><td>90° to 149°, with a rocking mode of 0° to 14°</td></tr><tr><td>Lumbar support</td><td>Built-in, 4-way (height and depth)</td></tr><tr><td>Head pillow</td><td>Memory foam, attached with magnets</td></tr><tr><td>Foam</td><td>Two layers: memory foam over a high-density polyurethane core</td></tr><tr><td>Armrests</td><td>4D (height, width, depth, angle)</td></tr><tr><td>Cover</td><td>DuraGen leatherette or FlexKnit fabric</td></tr><tr><td>Base and lift</td><td>Aluminium alloy base, Class 4 gas lift, 50 mm PU casters</td></tr><tr><td>Warranty</td><td>Up to 5 years</td></tr><tr><td>Price</td><td>From $429 on sale ($499 list) for standard colours; team and game editions cost more</td></tr></tbody></table>\n<p>PC Guide's review lists a wider recline (90° to 168°) and a 59.5 cm (23.4\") seat width. Blacklyte's own page says 149°, so we use the maker's figure.</p>\n<h2>Comfort and support</h2>\n<p>The built-in lumbar support is the main reason to pick this chair over cheaper ones. You move it up, down, in and out, so it fits your lower back instead of sliding around like a strap-on pillow. PC Guide rated the chair 4 out of 5 and praised its comfort and lumbar support. The seat is on the firm side, as is usual for this style of chair.</p>\n<h2>Who it fits</h2>\n<ul><li>People between about 165 and 190 cm tall and up to 150 kg.</li><li>Players who sit for long sessions and want adjustable lower-back support.</li><li>Buyers who like the Secretlab look but want to spend less.</li></ul>\n<p>It is a poor fit if you are much taller than 190 cm, or if you want a soft, sofa-like seat.</p>\n<h2>Pros and cons</h2>\n<p><strong>Pros</strong></p>\n<ul><li>Built-in 4-way lumbar support.</li><li>330 lb (150 kg) weight limit and Class 4 gas lift.</li><li>Magnetic head pillow that stays in place.</li><li>Quiet PU casters and long warranty.</li><li>Cheaper than the best-known rivals.</li></ul>\n<p><strong>Cons</strong></p>\n<ul><li>Leatherette marks easily, according to PC Guide.</li><li>Only one size.</li><li>Build quality and finish are a step below Secretlab, according to PC Guide.</li></ul>\n<h2>How it compares</h2>\n<p>If you are deciding between this and an office-style chair, read <a href=\"/blogs/athena-pro-gaming-chair-vs-autonomous-ergochair-pro-which-to-choose/\">Athena Pro vs Autonomous ErgoChair Pro</a>. To understand terms like 4D armrests, gas lift classes and recline angles, see <a href=\"/blogs/gaming-chair-specs-explained-what-actually-matters/\">gaming chair specs explained</a>, and for a step-by-step choice, our <a href=\"/blogs/how-to-choose-a-gaming-chair-a-simple-guide-for-gamers/\">guide to choosing a gaming chair</a>.</p>\n<h2>FAQ</h2>\n<h3>What is the Blacklyte Athena Pro weight limit?</h3>\n<p>150 kg (330 lb), according to Blacklyte.</p>\n<h3>How tall can you be for the Athena Pro?</h3>\n<p>Blacklyte lists 165 to 190 cm (5'5\" to 6'3\"). It comes in one size.</p>\n<h3>Does the Athena Pro have lumbar support?</h3>\n<p>Yes, built into the backrest. It adjusts four ways: up, down, in and out.</p>\n<h3>How far does the Athena Pro recline?</h3>\n<p>From 90° to 149° on Blacklyte's page, with a rocking mode of up to 14°.</p>\n<h3>Is the Athena Pro cheaper than a Secretlab Titan Evo?</h3>\n<p>Usually yes. In PC Guide's UK test it cost £359 against £469 for the Titan Evo. Prices change, so check both on the day you buy.</p>\n<h2>Sources</h2>\n<ul><li>Blacklyte: Athena Pro features and specifications page</li><li>PC Guide: Blacklyte Athena Pro review (Aaron Ritchie, 4/5)</li><li>Tom's Hardware: Blacklyte Athena Pro review</li></ul>\n<p><em>Updated 26 December 2026: specs checked against Blacklyte (weight limit 330 lb, not 300; recline 149°, not 120°; memory foam, not cold foam), unchecked Secretlab table removed.</em></p>"
  },
  "big-open-world-games-pc-map-size-guide": {
   "title": "Biggest Open World Game Maps on PC: Sizes and Requirements",
   "meta_title": "Biggest Open World Game Maps on PC, With Their Specs",
   "meta_description": "The biggest open world maps you can play on PC, from Just Cause 3 to Flight Simulator, with honest size estimates and the official PC requirements of each.",
   "excerpt": "The biggest maps on PC belong to flight, driving and action sandbox games, not to story games like RDR2. Most map sizes are fan estimates; this guide says which numbers come from the developers and lists each game's official PC requirements.",
   "content": "<p><strong>How we made this guide:</strong> map sizes are hard to measure, and most developers never publish one. Where a developer gave a figure we say so; other numbers are community estimates, marked as such. PC requirements are the official ones from each game's Steam page.</p>\n<h2>The short answer</h2>\n<p>If \"big\" means pure size, Microsoft Flight Simulator 2024 wins by miles: it streams the whole Earth. Among games you explore on foot or by car, Just Cause 3 is one of the largest at about 1,036 km² (400 square miles), a figure from its developer. Story games such as Red Dead Redemption 2 and Elden Ring have much smaller maps, but far more detail per square kilometre.</p>\n<h2>Map sizes compared</h2>\n<table><thead><tr><th>Game</th><th>Map size</th><th>Where the number comes from</th></tr></thead><tbody><tr><td>Microsoft Flight Simulator 2024</td><td>The whole planet</td><td>Microsoft (streamed map data)</td></tr><tr><td>Just Cause 3</td><td>About 1,036 km² (400 sq mi)</td><td>Developer figure</td></tr><tr><td>Ghost Recon Wildlands</td><td>Roughly 440 km² or more</td><td>Community estimate; Ubisoft called it its biggest action-adventure world at launch</td></tr><tr><td>Forza Horizon 5</td><td>About 107 km²</td><td>Community estimate; Playground Games said 50% bigger than Forza Horizon 4</td></tr><tr><td>Elden Ring</td><td>About 79 km²</td><td>Community estimate, before the Shadow of the Erdtree expansion</td></tr><tr><td>Grand Theft Auto V</td><td>About 76 km² of land</td><td>Community estimate; figures that include the sea are much higher</td></tr><tr><td>Red Dead Redemption 2</td><td>Not published</td><td>Rockstar has not given a size, and fan estimates disagree</td></tr></tbody></table>\n<p>Two warnings. First, the size includes sea, sky and empty land in some lists and not in others, so the same game can be \"76 km²\" on one site and \"127 km²\" on another. Second, The Crew (2014), often listed with a huge scaled-down USA, can no longer be played: Ubisoft shut its servers in 2024.</p>\n<h2>What each big map needs on PC</h2>\n<table><thead><tr><th>Game</th><th>Minimum graphics card</th><th>Recommended graphics card</th><th>RAM (min / rec)</th></tr></thead><tbody><tr><td><a href=\"/can-i-run/red-dead-redemption-2/\">Red Dead Redemption 2</a></td><td>GTX 770 2GB / R9 280</td><td>GTX 1060 6GB / RX 480</td><td>8 / 12 GB</td></tr><tr><td><a href=\"/can-i-run/grand-theft-auto-v-enhanced/\">GTA V Enhanced</a></td><td>GTX 1630 / RX 6400</td><td>RTX 3060 / RX 6600 XT</td><td>8 / 16 GB</td></tr><tr><td><a href=\"/can-i-run/elden-ring/\">Elden Ring</a></td><td>GTX 1060 3GB / RX 580</td><td>GTX 1070 / RX Vega 56</td><td>12 / 16 GB</td></tr><tr><td><a href=\"/can-i-run/just-cause-3/\">Just Cause 3</a></td><td>GTX 670 / HD 7870</td><td>GTX 780 / R9 290</td><td>8 / 8 GB</td></tr><tr><td><a href=\"/can-i-run/the-crew-motorfest/\">The Crew Motorfest</a></td><td>GTX 1060 6GB / RX 480</td><td>RTX 2060 / RX 5700 XT</td><td>8 / 8 GB</td></tr><tr><td>Forza Horizon 5</td><td>GTX 970 / RX 470</td><td>GTX 1070 / RX 590</td><td>8 / 16 GB</td></tr><tr><td>Microsoft Flight Simulator 2024</td><td>GTX 970 / RX 5700</td><td>RTX 2080 / RX 5700 XT</td><td>16 / 32 GB</td></tr></tbody></table>\n<p>Open any linked game to check it against your own graphics card, processor and RAM, or run the <a href=\"/compatibility/\">full PC check</a>.</p>\n<h2>Does a bigger map need a faster PC?</h2>\n<p>Not directly. What costs performance is how much the game streams and simulates around you: dense cities, traffic, crowds and long draw distance. Just Cause 3 has a far bigger map than GTA V Enhanced but much lower requirements, because it is older and less detailed. Two things do matter for any big world:</p>\n<ul><li><strong>An SSD.</strong> Big worlds load as you move. On a hard drive you get pop-in and stutter when driving or flying fast.</li><li><strong>Enough RAM.</strong> 16 GB is the comfortable amount for current open world games; Flight Simulator 2024 recommends 32 GB.</li></ul>\n<p>Storage needs are large too: Red Dead Redemption 2 needs 150 GB and GTA V Enhanced 105 GB. Our <a href=\"/can-i-run/game-sizes/\">PC game sizes list</a> has the space each game needs. A strong processor helps in busy cities; see <a href=\"/blogs/best-cpus-for-gta-6-big-open-worlds/\">the best CPUs for big open worlds</a>.</p>\n<h2>What about GTA 6?</h2>\n<p>GTA 6 is a console game for now and Rockstar has not announced a PC version or published a map size. What has been shown is covered in our <a href=\"/blogs/gta-6-map-size-leonida-vice-city-regions-explained/\">GTA 6 map guide</a>.</p>\n<h2>FAQ</h2>\n<h3>What is the biggest open world game on PC?</h3>\n<p>Microsoft Flight Simulator 2024, which streams the whole planet. Among sandbox action games, Just Cause 3 (about 1,036 km²) is one of the largest.</p>\n<h3>Is the Red Dead Redemption 2 map bigger than GTA V?</h3>\n<p>Rockstar has not published either size, and fan estimates disagree, so there is no reliable answer. RDR2's world feels larger because it is slower to cross and denser in detail.</p>\n<h3>How big is the Elden Ring map?</h3>\n<p>About 79 km² by community estimates, without the Shadow of the Erdtree expansion.</p>\n<h3>Do big open world games need an SSD?</h3>\n<p>Yes, in practice. They stream the world while you move, and a hard drive causes stutter and textures that load late.</p>\n<h2>Sources</h2>\n<ul><li>Steam store pages of each game (system requirements)</li><li>Microsoft Flight Simulator 2024 official site (whole-planet map)</li><li>Avalanche Studios statements on Just Cause 3 (400 square miles), as reported by gaming press</li><li>Playground Games / Xbox Wire on Forza Horizon 5 (50% bigger than Forza Horizon 4); Dexerto on community size estimates</li><li>VGMaps and PC Gamer community map size tables (Elden Ring, GTA V, Ghost Recon Wildlands)</li></ul>\n<p><em>Updated 26 December 2026: rewritten with the actually biggest maps, sources for each size, official PC requirements, and unsourced RDR2 and Starfield claims removed.</em></p>"
  },
  "panchovix-releases-tools-to-edit-rtx-vbios-without-flashing": {
   "title": "Panchovix Tools Load Edited VBIOS on RTX Cards Without Flashing",
   "meta_title": "Panchovix VBIOS Tools: Edit RTX VBIOS Without Flashing",
   "meta_description": "Panchovix's Vix Editor and Vix Loader let RTX 20 to 50 cards run an edited VBIOS from the driver, without flashing. What it changes and the real risks.",
   "excerpt": "Developer Panchovix released the Vix Editor and Vix Loader, which make NVIDIA's driver load an edited VBIOS from the Windows registry instead of the card's chip. The card cannot be bricked by a bad flash, but higher power limits can still damage it.",
   "content": "<p>Developer Panchovix has released tools that let owners of NVIDIA GeForce RTX cards run an edited VBIOS without flashing it to the card. The Vix Editor changes VBIOS settings, and the Vix Loader makes the NVIDIA driver load the edited copy at Windows start-up. The tools were reported by Tom's Hardware and TechPowerUp around 19 October 2026 and by Hardware Busters on 20 October.</p>\n<h2>How it works</h2>\n<p>According to the project's GitHub page, the Windows loader stores the edited VBIOS in the graphics card's driver key in the Windows registry. After a full Windows restart, the driver uses that copy instead of the one on the card. Nothing is written to the card's flash chip, and an \"unload\" option removes the override. A separate Linux loader works through NVIDIA's open kernel modules.</p>\n<h2>What you can change</h2>\n<p>Hardware Busters reports that the editor can raise the board power limit and the voltage ceiling and change clock offsets. Memory timings cannot be changed this way, because the card reads them from its own chip. Reported examples include an RTX 5080 raised from 360 W to 500 W and an RTX 5090 Founders Edition from 600 W to 700 W. The GitHub page lists tests on RTX 30, 40 and 50 cards, including an RTX 4090 at 671 W, with RTX 20 (Turing) support marked experimental.</p>\n<h2>The risks</h2>\n<ul><li><strong>No bricked chip, but real hardware risk.</strong> The project itself warns that an edited VBIOS can push power, clocks and voltage beyond the card's design limits and damage it. Hardware Busters points out that the 16-pin power connector on cards like the RTX 5080 was rated around its stock limit.</li><li><strong>Driver updates can undo it.</strong> A clean driver install or a driver change can remove the override; the developer advises checking after each update. NVIDIA could also block the method in a future driver.</li><li><strong>Admin rights and antivirus.</strong> The loader needs administrator rights, and some antivirus tools flagged older versions.</li><li><strong>More watts is not more frames.</strong> Raising the power limit often adds heat and noise for small gains.</li></ul>\n<h2>What this means for gamers</h2>\n<p>For most players, nothing: a stock RTX card is already tuned close to its limit, and undervolting with standard tools gives better results for less risk. The tools are interesting for enthusiasts who want to test power limits without the risk of a failed flash. If you are choosing a card, our <a href=\"/blogs/best-graphics-cards-2026-for-gaming-our-top-picks/\">best graphics cards</a> and <a href=\"/blogs/graphics-card-specs-meaning-what-actually-matters/\">graphics card specs explained</a> are a better place to start.</p>\n<h2>Sources</h2>\n<ul><li><a href=\"https://github.com/panchovix/nvidia-windows-vbios-vix-loader\" target=\"_blank\" rel=\"noopener noreferrer\">nvidia-windows-vbios-vix-loader: project page and warnings</a> (Panchovix on GitHub)</li><li><a href=\"https://hwbusters.com/news/custom-vbios-without-flashing-panchovixs-vix-loader-pushes-an-rtx-5080-to-500w-from-the-registry/\" target=\"_blank\" rel=\"noopener noreferrer\">Custom VBIOS without flashing: Vix Loader pushes an RTX 5080 to 500W</a> (Hardware Busters)</li><li><a href=\"https://www.tomshardware.com/pc-components/gpu-drivers/vbios-on-rtx-cards-can-be-modified-without-flashing-thanks-to-a-solo-developers-project-provides-a-ui-for-quick-vbios-configuration\" target=\"_blank\" rel=\"noopener noreferrer\">VBIOS on RTX cards can be modified without flashing thanks to a solo developer's project</a> (Tom's Hardware)</li><li><a href=\"https://www.techpowerup.com/353849/new-tools-let-users-edit-and-load-modified-vbios-on-geforce-rtx-gpus-without-flashing\" target=\"_blank\" rel=\"noopener noreferrer\">New tools let users edit and load modified VBIOS on GeForce RTX GPUs without flashing</a> (TechPowerUp)</li></ul>\n<p><em>Corrected on 26 December 2026: the risk is not \"eliminated\" (the developer warns of hardware damage), tool names and supported cards corrected, unrelated links removed.</em></p>"
  }
 }
}
JSON
, true);
if (!is_array($D)) exit("The batch data is damaged. Nothing was changed.\n");

ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
require_once $ROOT . '/api/v1/cms/blog-engine-lib.php';
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("No database connection. Nothing was changed.\n");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$colsOf = function (string $t) use ($pdo): array {
    $c = []; $st = $pdo->query("SELECT * FROM {$t} LIMIT 0");
    for ($i = 0; $st && $i < $st->columnCount(); $i++) { $m = $st->getColumnMeta($i); if (!empty($m['name'])) $c[$m['name']] = true; }
    return $c;
};
$cols = ['blogs' => $colsOf('blogs'), 'products' => $colsOf('products')];
$row = function (string $t, string $slug) use ($pdo) {
    $st = $pdo->prepare("SELECT * FROM {$t} WHERE slug = ? LIMIT 1"); $st->execute([$slug]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
};
$save = function (string $t, string $slug, array $set) use ($pdo, $cols): void {
    $set = array_intersect_key($set, $cols[$t]);
    if (!$set) return;
    $st = $pdo->prepare("UPDATE {$t} SET " . implode(', ', array_map(function ($c) { return "`{$c}` = ?"; }, array_keys($set))) . ' WHERE slug = ?');
    $st->execute(array_merge(array_values($set), [$slug]));
};
$checked = function () use ($pdo) { $v = rocLayerSettingGet($pdo, 'content_checked'); return $v === null ? null : (string)$v; };

if (in_array('--undo', $argv, true)) {
    $k = json_decode((string)@file_get_contents($keep), true);
    if (!is_array($k) || !isset($k['blogs'])) exit("No kept values found. Nothing was changed.\n");
    foreach ($k['blogs'] as $s => $set) $save('blogs', (string)$s, $set);
    foreach ($k['products'] as $s => $set) $save('products', (string)$s, $set);
    $texts = rocCompareTextsRaw($pdo);
    foreach ($k['compare'] as $s => $old) { if ($old === null) unset($texts[$s]); else $texts[$s] = $old; }
    rocBlogSet($pdo, 'compare_texts', $texts);
    if ($k['content_checked'] !== null) rocLayerSettingSet($pdo, 'content_checked', $k['content_checked'], null);
    exit("The old values are back. Run php cli-llms.php --apply and purge Cloudflare.\n");
}
function rocCompareTextsRaw(PDO $pdo): array { $t = rocBlogGet($pdo, 'compare_texts', []); return is_array($t) ? $t : []; }

echo 'Run On Console - content batch 6 (Deploy 242)' . ($apply ? '' : ' (dry run)') . "\n";
$now = date('Y-m-d H:i:s');
$k = ['blogs' => [], 'products' => [], 'compare' => [], 'content_checked' => $checked()];
$newBlogs = []; $newProducts = [];
$texts = rocCompareTextsRaw($pdo);
$newTexts = $texts; $nCmp = 0;
foreach ($D['compare'] as $slug => $c) {
    $old = $texts[$slug] ?? null;
    if (is_array($old) && ($old['checked'] ?? '') === '2026-12-25') { echo "  compare {$slug}: already done, skipped\n"; continue; }
    if (!is_array($old) || empty($old['summary'])) { echo "  compare {$slug}: no written comparison found, skipped\n"; continue; }
    $k['compare'][$slug] = $old;
    $newTexts[$slug] = ['summary' => $c['summary'], 'differences' => $c['differences'], 'pick_a' => $c['pick_a'], 'pick_b' => $c['pick_b'],
        'faq' => $c['faq'], 'sources' => $c['sources'], 'checked' => '2026-12-25', 't' => time()] + array_intersect_key($old, ['hidden' => 1]);
    $nCmp++;
    echo "  compare {$slug}: new summary, " . count($c['differences']) . " differences, " . count($c['faq']) . " questions, " . count($c['sources']) . " sources\n";
}
foreach ($D['products'] as $slug => $p) {
    $r = $row('products', $slug);
    if (!$r) { echo "  product not found: {$slug}\n"; continue; }
    $set = ['specs_json' => json_encode($p['specs'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'pros' => json_encode($p['pros'], JSON_UNESCAPED_UNICODE), 'cons' => json_encode($p['cons'], JSON_UNESCAPED_UNICODE)];
    if ((string)($r['specs_json'] ?? '') === $set['specs_json']) { echo "  product {$slug}: already done, skipped\n"; continue; }
    foreach (['content_modified_at', 'updated_at'] as $c) if (isset($cols['products'][$c])) $set[$c] = $now;
    $k['products'][$slug] = array_intersect_key($r, $set);
    $newProducts[$slug] = $set;
    echo "  product {$slug}: " . count($p['specs']) . " specs, " . count($p['pros']) . " pros, " . count($p['cons']) . " cons\n";
}
foreach ($D['posts'] as $slug => $n) {
    $r = $row('blogs', $slug);
    if (!$r) { echo "  post not found: {$slug}\n"; continue; }
    if (strpos((string)$r['content'], '26 December 2026:') !== false) { echo "  post {$slug}: already updated, skipped\n"; continue; }
    $set = $n;
    foreach (['content_modified_at', 'updated_at'] as $c) if (isset($cols['blogs'][$c])) $set[$c] = $now;
    $k['blogs'][$slug] = array_intersect_key($r, $set);
    $newBlogs[$slug] = $set;
    echo "  post {$slug}: new text, title, meta title, meta description, summary (" . str_word_count(strip_tags($n['content'])) . " words)\n";
}
if (!$nCmp && !$newProducts && !$newBlogs) exit("Nothing to change (done before).\n");
if (!$apply) exit("\nNothing was changed. Add --apply to make the change.\n");

$prev = json_decode((string)@file_get_contents($keep), true);
if (is_array($prev) && isset($prev['blogs'])) {   // the first, oldest values stay
    foreach (['blogs', 'products', 'compare'] as $g) $k[$g] = (array)$prev[$g] + $k[$g];
    $k['content_checked'] = $prev['content_checked'];
}
if (@file_put_contents($keep, json_encode($k, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) === false) exit("The old values could not be kept. Nothing was changed.\n");
foreach ($newProducts as $s => $set) $save('products', $s, $set);
foreach ($newBlogs as $s => $set) $save('blogs', $s, $set);
if ($nCmp) rocBlogSet($pdo, 'compare_texts', $newTexts);
if ($newBlogs) {
    $list = json_decode((string)$checked(), true);
    $list = is_array($list) ? array_values(array_diff($list, array_keys($newBlogs))) : [];
    rocLayerSettingSet($pdo, 'content_checked', json_encode(array_slice(array_merge(array_keys($newBlogs), $list), 0, 50)), null);
}
echo "Done. Now run: php cli-llms.php --apply, then Cloudflare Purge Everything.\n";
