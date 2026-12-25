<?php
/**
 * Run On Console — content batch 2 (Deploy 238, owner approved 25 December 2026).
 *
 *   php cli-content-238.php           dry run: shows what would change
 *   php cli-content-238.php --apply   makes the change; the old texts are kept in ~/roc-content-238.json
 *   php cli-content-238.php --undo    puts the old texts back
 *
 * Three pages rewritten with checked facts (draft: Content-Drafts/02-batch2-gta6-cs2-maxwell2.md):
 *   GTA 6 PC price (no official PC specs; Rockstar's Steam requirements; GPU tiers with launch prices),
 *   CS2 best settings (real CS2 setting names; DirectX 11, not 12; no CS:GO commands),
 *   Audeze Maxwell 2 review (90 mm planar, no ANC, 560 g; the old page had every spec wrong).
 * Their slugs go first in cms_settings.content_checked (llms.txt "Recently updated guides").
 * After --apply: php cli-llms.php --apply, then Cloudflare Purge Everything.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$keep = dirname($ROOT) . '/roc-content-238.json';
$apply = in_array('--apply', $argv, true);
const C238_MARK = 'Updated 25 December 2026';

$C238 = [
    'gta-6-pc-price-gpu-guide-for-the-future-port' => [
        'title' => 'GTA 6 PC Price: What a Gaming PC for GTA 6 May Need',
        'meta_title' => 'GTA 6 PC Price: What a Gaming PC for GTA 6 May Need',
        'meta_description' => 'No official GTA 6 PC specs yet. See what Rockstar\'s last PC games ask for, three GPU tiers with launch prices, and when to buy or wait.',
        'excerpt' => 'GTA 6 is not on PC yet and has no official PC requirements. What Rockstar\'s current PC games ask for, three graphics card tiers with launch prices, and when to buy or wait.',
        'content' => <<<'HTML'
<p><em>By Omar Abobakar, founder of Run On Console. Updated 25 December 2026.</em></p>
<p>GTA 6 came out on PlayStation 5 and Xbox Series X|S on 19 November 2026. A PC version has not been announced: Rockstar has published no PC release date, no store page and no system requirements. So any "GTA 6 PC requirements" list you see today is a guess, including ours.</p>
<p>What we can do is look at what Rockstar's own PC games ask for, and pick parts that leave room. This guide does that, and keeps guesses clearly marked.</p>
<p><strong>Where things stand:</strong> one report from GamesBeat, based on anonymous sources, says the PC version is planned for the first quarter of 2027. Rockstar has not confirmed it. For history: GTA V reached PC about 19 months after its console launch. Read more in <a href="/blogs/gta-6-pc-release-date-what-rockstar-has-announced/">GTA 6 PC release date: what Rockstar has announced</a>.</p>
<h2>What Rockstar's current PC games need</h2>
<p>These are the official Steam requirements, the best guide to what Rockstar expects from a PC:</p>
<table>
<thead><tr><th>Game</th><th>Minimum graphics card</th><th>Recommended graphics card</th><th>Recommended memory</th></tr></thead>
<tbody>
<tr><td><a href="/can-i-run/grand-theft-auto-v-enhanced/">GTA V Enhanced</a></td><td>GTX 1630 4 GB / RX 6400 4 GB</td><td>RTX 3060 8 GB / RX 6600 XT 8 GB</td><td>16 GB</td></tr>
<tr><td><a href="/can-i-run/red-dead-redemption-2/">Red Dead Redemption 2</a></td><td>GTX 770 2 GB / R9 280 3 GB</td><td>GTX 1060 6 GB / RX 480 4 GB</td><td>12 GB</td></tr>
</tbody>
</table>
<p><strong>Our estimate (not official):</strong> GTA 6 is a newer, much bigger world than both, so expect its recommended specs to sit above GTA V Enhanced's: a graphics card with at least 8 GB of video memory, a 6-core or better processor and 16 GB of RAM as a floor. For the reasons, see <a href="/blogs/gta-6-pc-requirements-for-high-graphics-why-every-list-is-a-guess/">GTA 6 PC requirements: why every list is a guess</a>.</p>
<h2>Three graphics card tiers for a GTA 6 PC</h2>
<p>The graphics card decides most of the cost and most of the frame rate. Prices below are the makers' launch prices (MSRP) in US dollars; shop prices change by country and week.</p>
<table>
<thead><tr><th>Tier</th><th>Target</th><th>Cards to consider</th><th>Video memory</th><th>Launch price</th></tr></thead>
<tbody>
<tr><td>Entry</td><td>1080p</td><td>AMD Radeon RX 9060 XT 16GB, NVIDIA GeForce RTX 5060 Ti 16GB</td><td>16 GB</td><td>$349 / $429</td></tr>
<tr><td>Mid</td><td>1440p</td><td>AMD Radeon RX 9070, NVIDIA GeForce RTX 5070</td><td>16 GB / 12 GB</td><td>$549 / $549</td></tr>
<tr><td>High</td><td>4K</td><td>AMD Radeon RX 9070 XT, NVIDIA GeForce RTX 5080</td><td>16 GB / 16 GB</td><td>$599 / $999</td></tr>
</tbody>
</table>
<p>Why 16 GB at the entry tier: open-world games load huge amounts of textures, and 8 GB cards already struggle in some new games at high settings. We explain it in <a href="/blogs/is-8gb-vram-enough-for-gaming-2027/">Is 8GB VRAM enough for gaming in 2027?</a></p>
<p>We do not give FPS numbers for GTA 6 on these cards: nobody can measure them until the PC version exists.</p>
<h2>The rest of the PC</h2>
<ul>
<li><strong>Processor:</strong> a modern 6-core or 8-core CPU. Big open worlds lean on the processor for traffic and people; see <a href="/blogs/best-cpus-for-gta-6-big-open-worlds/">best CPUs for GTA 6 and big open worlds</a>.</li>
<li><strong>Memory:</strong> 16 GB as a minimum, 32 GB if you also stream or keep apps open.</li>
<li><strong>Storage:</strong> a fast NVMe SSD with plenty of free space. The console version is already one of the largest downloads; see <a href="/blogs/gta-6-file-size-ps5-how-much-space-you-need/">GTA 6 file size</a>.</li>
<li><strong>Case and cooling:</strong> new graphics cards are long and warm. Check clearance in our <a href="/blogs/best-pc-cases-2026-for-gaming-our-top-picks/">best PC cases 2026</a>.</li>
</ul>
<h2>Should you buy now or wait?</h2>
<ol>
<li><strong>Your PC is already good</strong> (RTX 3060 / RX 6600 XT or better, 16 GB RAM): wait for the official requirements. You may not need anything.</li>
<li><strong>Your PC is old</strong> (GTX 1060 class or older): an upgrade helps every game today, not only GTA 6. Start with <a href="/blogs/what-is-a-good-upgrade-from-a-gtx-1060-in-2026/">what is a good upgrade from a GTX 1060</a>.</li>
<li><strong>You want to play now:</strong> GTA 6 is out on PS5 and Xbox. Compare in <a href="/blogs/ps5-or-xbox-series-x-for-gta-6-which-console-wins/">PS5 or Xbox Series X for GTA 6</a>.</li>
</ol>
<p>Check your current PC against Rockstar's games with our <a href="/what-games-can-my-pc-run/">Can I run it checker</a>, see if your processor holds back your graphics card with the <a href="/bottleneck-calculator/">bottleneck calculator</a>, or estimate frame rates with the <a href="/fps-checker/">FPS checker</a>. Prices in your country: <a href="/blogs/gaming-pc-for-gta-6-price-in-india-2026-build-guide/">GTA 6 PC price in India</a> and <a href="/blogs/gta-6-in-pakistan-store-regions-gta-6-in-pakistan-price/">GTA 6 in Pakistan</a>. Everything about the game is in our <a href="/gta-6/">GTA 6 hub</a>.</p>
<h2>FAQ</h2>
<h3>Is GTA 6 out on PC?</h3>
<p>No. It launched on PS5 and Xbox Series X|S on 19 November 2026. Rockstar has not announced a PC version or date.</p>
<h3>What are the GTA 6 PC requirements?</h3>
<p>There are none yet. Rockstar has not published any. Lists online are guesses. GTA V Enhanced, Rockstar's newest PC release, recommends an RTX 3060 8 GB or RX 6600 XT 8 GB with 16 GB RAM, and GTA 6 will likely ask for more.</p>
<h3>How much does a PC for GTA 6 cost?</h3>
<p>It depends on the resolution. The graphics card alone ranges from about $349 (RX 9060 XT 16GB, launch price) for 1080p to $599-$999 for 4K cards. Wait for the official requirements before spending.</p>
<h3>Is 8 GB of VRAM enough for GTA 6 on PC?</h3>
<p>We cannot say until it is out, but 8 GB already limits some new open-world games at high settings. If you buy a card now, 12-16 GB is the safer choice.</p>
<h3>Will GTA 6 come to PC in 2027?</h3>
<p>One report (GamesBeat, anonymous sources) says the first quarter of 2027. Rockstar has not confirmed it.</p>
<h2>Sources</h2>
<ul>
<li>Steam: Grand Theft Auto V Enhanced and Red Dead Redemption 2 system requirements (checked December 2026)</li>
<li>GamesBeat: Grand Theft Auto VI's PC release is slated for Q1 2027 (unconfirmed report)</li>
<li>AMD and NVIDIA launch announcements for the Radeon RX 9000 and GeForce RTX 50 series (launch prices)</li>
</ul>
HTML
    ],
    'cs2-best-settings-for-high-fps-on-a-mid-range-pc' => [
        'title' => 'CS2 Best Settings for High FPS on a Mid-Range PC',
        'meta_title' => 'CS2 Best Settings for High FPS on a Mid-Range PC (2026)',
        'meta_description' => 'The CS2 video settings that raise FPS on a mid-range PC without hiding enemies: what to lower, what to keep, Reflex, FSR, fps_max and a simple config.',
        'excerpt' => 'CS2 video settings that raise FPS on a mid-range PC without hiding enemies, using the game\'s real setting names, plus fps_max, an FPS counter and a simple autoexec.',
        'content' => <<<'HTML'
<p><em>By Omar Abobakar, founder of Run On Console. Updated 25 December 2026.</em></p>
<p>Counter-Strike 2 is light by today's standards, but frame rate matters more here than in almost any other game: a higher, steadier FPS means less input delay. This guide uses the real setting names from CS2's video menu, explains what each one costs, and leaves out old CS:GO tweaks that no longer do anything.</p>
<p>"Mid-range PC" here means something like a GTX 1660 Super, RTX 3060 or RX 6600 with a 6-core processor and 16 GB of RAM.</p>
<h2>Can your PC run CS2?</h2>
<p>Valve's official minimum (Steam): Windows 10, a processor with 4 threads (Intel Core i5 750 or better), 8 GB RAM, a DirectX 11 graphics card with 1 GB of video memory and Shader Model 5.0, and 85 GB of free space. CS2 runs on DirectX 11 on Windows (Vulkan on Linux). Check your exact parts on our <a href="/can-i-run/counter-strike-2/">Can I run Counter-Strike 2</a> page.</p>
<h2>Step 1: Update your graphics driver</h2>
<p>Install the newest driver from NVIDIA, AMD or Intel. New drivers often fix stutter in popular games like CS2.</p>
<h2>Step 2: Video settings</h2>
<p>Open Settings, then Video. These are CS2's own setting names:</p>
<table>
<thead><tr><th>Setting</th><th>Our pick</th><th>Why</th></tr></thead>
<tbody>
<tr><td>Resolution</td><td>Your monitor's native resolution</td><td>Lower only if FPS is still too low (see Step 5)</td></tr>
<tr><td>Display Mode</td><td>Fullscreen</td><td>Lowest input delay</td></tr>
<tr><td>Refresh Rate</td><td>Your monitor's highest</td><td>A 144 Hz monitor needs 144 Hz here</td></tr>
<tr><td>Boost Player Contrast</td><td>Enabled</td><td>Makes players easier to see; small cost</td></tr>
<tr><td>Wait for Vertical Sync</td><td>Disabled</td><td>V-Sync adds input delay</td></tr>
<tr><td>Multisampling Anti-Aliasing Mode</td><td>CMAA2 or 2x MSAA</td><td>CMAA2 is cheap; higher MSAA costs FPS</td></tr>
<tr><td>Global Shadow Quality</td><td>Medium</td><td>Low can hide useful shadows; High costs FPS</td></tr>
<tr><td>Dynamic Shadows</td><td>All</td><td>Shows enemy shadows; drop to Sun Only if you must</td></tr>
<tr><td>Model / Texture Detail</td><td>Low or Medium</td><td>Mostly uses video memory, little visibility gain</td></tr>
<tr><td>Texture Filtering Mode</td><td>Bilinear or Anisotropic 4x</td><td>Small cost either way</td></tr>
<tr><td>Shader Detail</td><td>Low</td><td>Saves FPS</td></tr>
<tr><td>Particle Detail</td><td>Low</td><td>Saves FPS and cuts smoke and spark clutter</td></tr>
<tr><td>Ambient Occlusion</td><td>Disabled</td><td>A large FPS cost for little gain</td></tr>
<tr><td>High Dynamic Range</td><td>Performance</td><td>Cheaper than Quality</td></tr>
<tr><td>FidelityFX Super Resolution</td><td>Disabled, or Quality if FPS is low</td><td>Upscaling raises FPS but softens the image</td></tr>
<tr><td>NVIDIA Reflex Low Latency</td><td>Enabled (or Enabled + Boost)</td><td>Lower system delay on NVIDIA cards</td></tr>
</tbody>
</table>
<p>Guides disagree on a few of these (shadows, anti-aliasing, ambient occlusion), so treat the table as a starting point and test on your own PC.</p>
<h2>Step 3: Turn on the developer console and an FPS counter</h2>
<ol>
<li>Settings, Game: set <strong>Enable Developer Console (~)</strong> to Yes.</li>
<li>To see your frame rate, turn on the frame-rate display under Settings, Game, Telemetry, or type <code>cl_showfps 1</code> in the console.</li>
</ol>
<h2>Step 4: A few console commands that still matter</h2>
<pre><code>fps_max 0                 // no frame-rate cap
engine_no_focus_sleep 0   // the game keeps running at full speed when you alt-tab</code></pre>
<p><code>fps_max 0</code> gives the highest FPS. If your frame rate jumps around a lot, try a cap a little above your monitor's refresh rate (for example <code>fps_max 300</code> on a 240 Hz monitor) for steadier frame times.</p>
<p>Skip commands from old CS:GO guides such as <code>mat_queue_mode</code>, <code>r_dynamic</code> or <code>cl_forcepreload</code>, and launch options like <code>-threads</code>: CS2 runs on the newer Source 2 engine and these give no FPS. The <code>-high</code> launch option (high process priority) is optional; it helps only if other programs compete for the processor.</p>
<p><strong>Save your commands:</strong> put them in a file called <code>autoexec.cfg</code> in <code>Steam\steamapps\common\Counter-Strike Global Offensive\game\csgo\cfg</code>, then add <code>+exec autoexec</code> to the game's launch options in Steam.</p>
<h2>Step 5: Windows and background apps</h2>
<ul>
<li>Turn <strong>Game Mode</strong> on (Windows Settings, Gaming).</li>
<li>Close browsers, launchers and recording apps you do not need while playing.</li>
<li>Laptop: plug in the charger and set the GPU for CS2 to "High performance" (Windows Settings, System, Display, Graphics).</li>
<li>Watch temperatures: a hot laptop or PC lowers its own speed. See <a href="/guides/how-to-check-cpu-and-gpu-temperature-while-gaming/">how to check CPU and GPU temperature while gaming</a>.</li>
</ul>
<p>If FPS is still too low, lower Model / Texture Detail and Global Shadow Quality first, then turn on FSR (Quality), then lower the resolution.</p>
<h2>Step 6: Test one change at a time</h2>
<p>Play the same map or a workshop FPS benchmark map after each change and watch the FPS counter. Change one setting, test, then the next, so you know what helped.</p>
<p>Want a rough idea of your FPS before you start? Try our <a href="/fps-checker/">FPS checker</a>, and check whether your processor holds back your graphics card with the <a href="/bottleneck-calculator/">bottleneck calculator</a>. For a new mouse, see <a href="/blogs/best-gaming-mice-2026-wireless-top-picks-for-fps-cs2-mmo/">best gaming mice 2026 for FPS and CS2</a>.</p>
<h2>FAQ</h2>
<h3>What is the best FPS setting in CS2?</h3>
<p>Turn V-Sync off, set Particle Detail, Shader Detail and Ambient Occlusion low or off, keep Boost Player Contrast on, and use <code>fps_max 0</code> or a cap above your refresh rate.</p>
<h3>Does CS2 use DirectX 12?</h3>
<p>No. On Windows, CS2 runs on DirectX 11. On Linux it uses Vulkan.</p>
<h3>Is fps_max 0 safe?</h3>
<p>Yes. It only removes the frame-rate cap. The graphics card works harder, so it uses more power and gets warmer.</p>
<h3>Do old CS:GO launch options work in CS2?</h3>
<p>Most give nothing. CS2 is on the Source 2 engine. <code>-high</code> is optional; <code>-threads</code>, <code>-nojoy</code> and the old rendering commands are not needed.</p>
<h3>How do I show FPS in CS2?</h3>
<p>Turn on the frame-rate display in Settings, Game, Telemetry, or type <code>cl_showfps 1</code> in the developer console.</p>
<h2>Sources</h2>
<ul>
<li>Steam: Counter-Strike 2 system requirements</li>
<li>ProSettings.net: CS2 settings and video options guide</li>
<li>Dexerto and Dot Esports: CS2 best settings guides (where guides disagree, we say so)</li>
</ul>
HTML
    ],
    'audeze-maxwell-2-review-rtings-is-it-worth-buying' => [
        'title' => 'Audeze Maxwell 2 Review: Is It Worth Buying?',
        'meta_title' => 'Audeze Maxwell 2 Review: Specs, Pros, Cons, Worth It?',
        'meta_description' => 'Audeze Maxwell 2 with checked specs: 90 mm planar drivers, 80+ hour battery, 560 g, no ANC. Pros, cons, what changed from Maxwell and who should buy.',
        'excerpt' => 'Audeze Maxwell 2 with checked specs (90 mm planar drivers, 80+ hour battery, 560 g, no ANC), what changed from the first Maxwell, pros, cons and who should buy it.',
        'content' => <<<'HTML'
<p><em>By Omar Abobakar, founder of Run On Console. Updated 25 December 2026.</em></p>
<p><strong>How we made this review:</strong> we have not tested the Maxwell 2 ourselves. It is based on Audeze's specifications and on reviews from sites that tested it (listed at the end). We do not quote measurements we did not make.</p>
<p>The Maxwell 2 is Audeze's second wireless gaming headset with planar magnetic drivers, the same kind of driver used in expensive studio headphones. Reviewers agree it is one of the best-sounding gaming headsets you can buy. They disagree on whether it is a big step up from the first Maxwell.</p>
<h2>Key specifications</h2>
<table>
<thead><tr><th>Spec</th><th>Audeze Maxwell 2</th></tr></thead>
<tbody>
<tr><td>Drivers</td><td>90 mm planar magnetic</td></tr>
<tr><td>Frequency response</td><td>10 Hz to 50 kHz</td></tr>
<tr><td>Battery</td><td>80+ hours (at 80 dBA), USB-C charging, full charge about 2 hours</td></tr>
<tr><td>Wireless</td><td>2.4 GHz USB-C dongle, Bluetooth 5.3 with LE Audio, Auracast, LDAC and AAC</td></tr>
<tr><td>Microphone</td><td>Detachable boom mic (hypercardioid) with AI noise reduction, plus built-in mics</td></tr>
<tr><td>Active noise cancelling</td><td>No</td></tr>
<tr><td>Weight</td><td>560 g</td></tr>
<tr><td>Editions</td><td>Xbox edition and PlayStation edition</td></tr>
<tr><td>Launch price</td><td>$329 (PlayStation), $349 (Xbox)</td></tr>
</tbody>
</table>
<h2>What changed from the first Maxwell</h2>
<ul>
<li><strong>New headband and ear cups:</strong> a wider, ventilated strap and redesigned cups.</li>
<li><strong>Better Bluetooth:</strong> version 5.3 with LE Audio and LDAC.</li>
<li><strong>New mute switch position</strong>, now on the right ear cup (some reviewers prefer the old one).</li>
<li><strong>The same strengths:</strong> 90 mm planar drivers and a battery that lasts days of play.</li>
<li><strong>Price:</strong> up from the first Maxwell's $299.</li>
</ul>
<p>Tom's Hardware called it closer to a "Maxwell 1.5" than a new headset, and TechRadar said not to expect a big upgrade. If you already own the first Maxwell, there is little reason to switch.</p>
<h2>Pros</h2>
<ul>
<li>Excellent, detailed sound from large planar drivers</li>
<li>80+ hour battery</li>
<li>Clear detachable boom mic</li>
<li>Wireless dongle plus modern Bluetooth (LE Audio, LDAC)</li>
</ul>
<h2>Cons</h2>
<ul>
<li>Heavy at 560 g</li>
<li>No active noise cancelling</li>
<li>The dongle and Bluetooth cannot play audio at the same time</li>
<li>Small upgrade over the first Maxwell</li>
<li>Expensive for a gaming headset</li>
</ul>
<h2>Who should buy it</h2>
<ul>
<li><strong>Buy it</strong> if sound quality matters most and you play long sessions at home on PC, PlayStation or Xbox.</li>
<li><strong>Skip it</strong> if you want noise cancelling for travel, a light headset, or you already own the first Maxwell.</li>
<li><strong>Which edition:</strong> if you play on Xbox at all, buy the Xbox edition. The PlayStation edition does not connect to an Xbox.</li>
</ul>
<p>Not sure which specs matter? Read <a href="/blogs/gaming-headset-specs-explained-what-actually-matters/">gaming headset specs explained</a> and <a href="/blogs/how-to-choose-a-gaming-headset-a-simple-guide-for-gamers/">how to choose a gaming headset</a>. Comparing options: <a href="/blogs/audeze-maxwell-2-vs-audio-technica-ath-m50x-which-should-you-buy/">Audeze Maxwell 2 vs Audio-Technica ATH-M50x</a>, <a href="/compare/razer-blackshark-v3-pro-vs-steelseries-arctis-nova-7-wireless-gen-2/">Razer BlackShark V3 Pro vs SteelSeries Arctis Nova 7 Gen 2</a> and our <a href="/blogs/best-gaming-headsets-2026-our-top-picks-for-every-play-style/">best gaming headsets 2026</a>. On a budget: <a href="/blogs/best-budget-gaming-headsets-that-deliver-big-sound-without-breaking-the-bank/">best budget gaming headsets</a>.</p>
<h2>FAQ</h2>
<h3>Does the Audeze Maxwell 2 have noise cancelling (ANC)?</h3>
<p>No. It has no active noise cancelling for listening. Its "AI noise reduction" cleans up your microphone voice, not the sound you hear.</p>
<h3>How long does the Maxwell 2 battery last?</h3>
<p>Audeze rates it at over 80 hours at a normal listening level (80 dBA). A full charge takes about 2 hours.</p>
<h3>Does the Maxwell 2 work with PS5 and Xbox?</h3>
<p>Yes, through its 2.4 GHz USB-C dongle. Buy the Xbox edition for Xbox; the PlayStation edition does not work on Xbox.</p>
<h3>Can I use Bluetooth and the dongle at the same time?</h3>
<p>No. Reviewers list this as one of its main drawbacks.</p>
<h3>Is the Maxwell 2 worth it over the first Maxwell?</h3>
<p>Only if you do not own the first one. The sound and battery are about the same; the changes are mostly comfort, Bluetooth and the mute switch.</p>
<h2>Sources</h2>
<ul>
<li>Audeze: Maxwell 2 product page and specifications</li>
<li>Tom's Hardware, TechRadar, SoundGuys, PC Gamer, GamesRadar+, Android Headlines: Audeze Maxwell 2 reviews</li>
</ul>
HTML
    ],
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

echo 'Run On Console - content batch 2 (Deploy 238)' . ($apply ? '' : ' (dry run)') . "\n";
$new = []; $old = [];
$now = date('Y-m-d H:i:s');
foreach ($C238 as $slug => $set) {
    $st = $pdo->prepare('SELECT * FROM blogs WHERE slug = ? LIMIT 1');
    $st->execute([$slug]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) { echo "  not found: {$slug}\n"; continue; }
    if (strpos((string)$r['content'], C238_MARK) !== false) { echo "  {$slug}: already rewritten, skipped\n"; continue; }
    foreach ($set as $c => $v) { $new[$slug][$c] = $v; $old[$slug][$c] = $r[$c] ?? null; }
    foreach (['content_modified_at', 'updated_at'] as $c) if (isset($cols[$c])) { $new[$slug][$c] = $now; $old[$slug][$c] = $r[$c] ?? null; }
    echo "  {$slug}: new text (" . str_word_count(strip_tags($set['content'])) . " words), title, meta title, meta description, excerpt\n";
}
if (!$new) exit("Nothing to change (done before).\n");
if (!$apply) exit("\nNothing was changed. Add --apply to make the change.\n");

$kept = json_decode((string)@file_get_contents($keep), true);
if (!is_array($kept) || !isset($kept['posts'])) $kept = ['posts' => [], 'content_checked' => $getSetting()];
foreach ($old as $slug => $set) $kept['posts'][$slug] = ($kept['posts'][$slug] ?? []) + $set;
if (@file_put_contents($keep, json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) === false) exit("The old texts could not be kept. Nothing was changed.\n");
foreach ($new as $slug => $set) $save((string)$slug, $set);
$list = json_decode((string)$getSetting(), true);
$list = is_array($list) ? array_values(array_diff($list, array_keys($new))) : [];
$list = array_merge(array_keys($new), $list);
$putSetting(json_encode(array_slice($list, 0, 50)));
echo "Done. Now run: php cli-llms.php --apply, then Cloudflare Purge Everything.\n";
