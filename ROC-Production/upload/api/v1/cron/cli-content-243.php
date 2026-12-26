<?php
/**
 * Run On Console — content batch 7 (Deploy 243, owner approved 26 December 2026).
 *
 *   php cli-content-243.php           dry run: shows what would change
 *   php cli-content-243.php --apply   makes the change; the old values are kept in ~/roc-content-243.json
 *   php cli-content-243.php --undo    puts the old values back
 *
 * Draft: Content-Drafts/07-batch7-compare-pages.md.
 *  - Four comparisons (cms_settings compare_texts): ROG Ally X vs Ally Z1 Extreme, Pebble Pro vs Pebble Plus,
 *    PG27UCDM vs PG27AQWP-W, Zephyrus G14 vs G16 (2026).
 *  - Seven products' own specs, pros and cons (they feed every comparison with these products).
 * After --apply: php cli-llms.php --apply, then Cloudflare Purge Everything.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$keep = dirname($ROOT) . '/roc-content-243.json';
$apply = in_array('--apply', $argv, true);
$D = json_decode(<<<'JSON'
{
 "compare": {
  "asus-rog-ally-x-vs-asus-rog-ally-z1-extreme": {
   "summary": "Both use the same AMD Ryzen Z1 Extreme chip and the same 7-inch 1080p 120 Hz LCD, so games run at similar speed. The ROG Ally X doubles the battery to 80 Wh and adds 24 GB of faster memory, 1 TB of storage and a second USB-C port. The original ROG Ally (Z1 Extreme) is lighter and cheaper.",
   "pick_a": "The ROG Ally X suits players who play away from a charger and want much longer sessions, more storage and two USB-C ports.",
   "pick_b": "The ROG Ally Z1 Extreme suits players who want the lowest price for the same chip and mostly play near a charger or docked.",
   "differences": [
    "Battery: 80 Wh on the Ally X, 40 Wh on the original Ally.",
    "Memory: 24 GB LPDDR5X-7500 on the Ally X, 16 GB LPDDR5-6400 on the original. The graphics share this memory, so some games run a little smoother on the Ally X.",
    "Storage: 1 TB in a full-size M.2 2280 slot on the Ally X; 512 GB in the smaller M.2 2230 on the original.",
    "Ports: two USB-C (one USB4) on the Ally X; one USB-C plus the XG Mobile port on the original.",
    "Weight: about 678 g for the Ally X, 608 g for the original.",
    "Launch price: $799.99 for the Ally X, $699.99 for the original Z1 Extreme model."
   ],
   "faq": [
    {
     "q": "Is the ROG Ally X faster than the Z1 Extreme?",
     "a": "Only a little. Both use the same chip; the extra and faster memory helps some games, but the big gain is battery life."
    },
    {
     "q": "Does the ROG Ally X have a kickstand or OLED screen?",
     "a": "No to both. It uses the same 7-inch LCD as the original, and neither model has a kickstand."
    },
    {
     "q": "Can I upgrade the storage?",
     "a": "Yes on both: the Ally X takes a standard M.2 2280 drive, the original the shorter M.2 2230."
    }
   ],
   "sources": [
    {
     "title": "ASUS ROG: ROG Ally X specifications",
     "url": "https://rog.asus.com/us/gaming-handhelds/rog-ally/rog-ally-x-2024/spec/"
    },
    {
     "title": "ASUS ROG: ROG Ally (2023) specifications",
     "url": "https://rog.asus.com/gaming-handhelds/rog-ally/rog-ally-2023/spec/"
    },
    {
     "title": "Digital Trends: ROG Ally vs ROG Ally X",
     "url": "https://www.digitaltrends.com/computing/asus-rog-ally-vs-rog-ally-x/"
    }
   ]
  },
  "creative-pebble-pro-vs-creative-pebble-plus": {
   "summary": "The Pebble Pro is the newer, more flexible pair: USB-C, Bluetooth 5.3, a 3.5 mm input, a headphone and mic jack, RGB light and more power. The Pebble Plus is cheaper and adds a small down-firing subwoofer for more bass, but has no Bluetooth.",
   "pick_a": "The Pebble Pro suits players who want one small pair for PC, phone and console, with Bluetooth and a headset jack on the speaker.",
   "pick_b": "The Pebble Plus suits players on a tight budget who want more bass from a desk setup and only need a wired PC connection.",
   "differences": [
    "Layout: the Pebble Pro is 2.0 with a passive bass radiator in each speaker; the Pebble Plus is 2.1 with a down-firing subwoofer.",
    "Power: the Pebble Pro gives 10 W RMS (20 W peak) from a USB port, and Creative says up to 30 W RMS with a 30 W USB-C PD adapter; the Pebble Plus is rated at 8 W RMS.",
    "Connections: Pebble Pro has USB-C audio, Bluetooth 5.3, 3.5 mm input, plus headphone and mic jacks; Pebble Plus uses USB power and a 3.5 mm input, with no Bluetooth.",
    "Extras: the Pebble Pro has RGB lighting at the base and Creative's app features for calls; the Pebble Plus has a high gain switch.",
    "Price at launch: about $59.99 for the Pebble Pro, $39.99 for the Pebble Plus."
   ],
   "faq": [
    {
     "q": "Which has more bass, Pebble Pro or Pebble Plus?",
     "a": "The Pebble Plus, thanks to its subwoofer. The Pebble Pro sounds fuller than older Pebbles but has no sub."
    },
    {
     "q": "Does the Pebble Plus have Bluetooth?",
     "a": "No. Only the Pebble Pro has Bluetooth (5.3)."
    },
    {
     "q": "Can I plug a headset into the Pebble Pro?",
     "a": "Yes. It has a headphone output and a mic input on the speaker."
    }
   ],
   "sources": [
    {
     "title": "Creative: Pebble Pro product page",
     "url": "https://gr.creative.com/p/speakers/creative-pebble-pro"
    },
    {
     "title": "Tom's Hardware: Creative Pebble Pro review",
     "url": "https://www.tomshardware.com/reviews/creative-pebble-pro-review-small-and-mighty"
    },
    {
     "title": "Music Photo Life: Creative Pebble Pro review",
     "url": "https://musicphotolife.com/2022/12/creative-pebble-pro-review-speakers/"
    }
   ]
  },
  "asus-rog-swift-oled-pg27ucdm-vs-asus-rog-swift-oled-pg27aqwp-w": {
   "summary": "Both are 26.5-inch ASUS OLED monitors, but they aim at different players. The PG27UCDM is a 4K 240 Hz QD-OLED for sharp detail and HDR. The PG27AQWP-W is a 1440p 540 Hz glossy Tandem WOLED that can switch to 1080p at 720 Hz, made for fast competitive shooters.",
   "pick_a": "The PG27UCDM suits players who want the sharpest image and HDR in single-player and open world games, with a graphics card that can drive 4K.",
   "pick_b": "The PG27AQWP-W suits competitive players who want the highest refresh rate and lowest motion blur in esports games.",
   "differences": [
    "Resolution and speed: PG27UCDM is 3840 x 2160 at 240 Hz; PG27AQWP-W is 2560 x 1440 at 540 Hz, with a dual mode up to 720 Hz at 1080p.",
    "Panel: PG27UCDM uses QD-OLED; PG27AQWP-W uses LG's Tandem WOLED with a glossy finish.",
    "Sharpness: about 166 ppi on the 4K model against about 111 ppi on the 1440p model at the same 26.5 inches.",
    "Graphics card: 1440p at very high frame rates is easier to drive than 4K at 240 Hz.",
    "Ports: both have DisplayPort 2.1 and two HDMI 2.1; the PG27AQWP-W has no USB-C.",
    "Warranty: both have 3 years including burn-in."
   ],
   "faq": [
    {
     "q": "Which is better for competitive shooters?",
     "a": "The PG27AQWP-W: 540 Hz (or 720 Hz at 1080p) gives clearer motion than 240 Hz."
    },
    {
     "q": "Is the PG27AQWP-W a QD-OLED?",
     "a": "No. It uses LG Display's Tandem WOLED panel with a glossy finish; the PG27UCDM is the QD-OLED."
    },
    {
     "q": "Do both have burn-in warranty?",
     "a": "Yes, ASUS gives 3 years including burn-in on both."
    }
   ],
   "sources": [
    {
     "title": "ASUS ROG: PG27AQWP-W specifications",
     "url": "https://rog.asus.com/monitors/27-to-31-5-inches/rog-swift-oled-pg27aqwp-w/spec/"
    },
    {
     "title": "ASUS ROG: PG27UCDM specifications",
     "url": "https://rog.asus.com/monitors/27-to-31-5-inches/rog-swift-oled-pg27ucdm/spec/"
    },
    {
     "title": "Tom's Hardware: PG27AQWP-W review",
     "url": "https://www.tomshardware.com/monitors/gaming-monitors/asus-rog-swift-pg27aqwp-w-27-inch-540-hz-qhd-qd-oled-gaming-monitor-review"
    },
    {
     "title": "PCWorld: PG27AQWP-W review",
     "url": "https://pcworld.com/article/2987078/asus-rog-swift-oled-pg27aqwp-w-review.html"
    }
   ]
  },
  "asus-rog-zephyrus-g14-2026-vs-asus-rog-zephyrus-g16-2026": {
   "summary": "Both 2026 Zephyrus laptops use Intel's Core Ultra 9 386H and an OLED screen. The G14 is the travel laptop: 14-inch 3K 120 Hz OLED and about 1.5 kg. The G16 has a 16-inch 2.5K 240 Hz OLED, stronger graphics options and a bigger battery for about 1.85 kg.",
   "pick_a": "The Zephyrus G14 (2026) suits players who carry their laptop every day and want strong graphics in a 14-inch, 1.5 kg body.",
   "pick_b": "The Zephyrus G16 (2026) suits players who want a bigger, faster 240 Hz screen and the strongest graphics options, and can carry a bit more weight.",
   "differences": [
    "Screen: G14 has a 14-inch 2880 x 1800 OLED at 120 Hz; G16 has a 16-inch 2560 x 1600 OLED at 240 Hz.",
    "Graphics (US models): up to RTX 5070 Ti Laptop GPU in the G14, up to RTX 5080 Laptop GPU in the G16. ASUS's global announcement lists higher options in some regions.",
    "Battery: 73 Wh in the G14; 90 Wh in the US G16.",
    "Weight: about 1.5 to 1.58 kg for the G14, about 1.85 kg for the G16.",
    "Memory and storage: G14 up to 32 GB and one M.2 slot (US); G16 up to 64 GB and two M.2 slots. Memory is soldered on both.",
    "US launch price: from $3,599.99 for the G14 and $3,699.99 for the G16 (RTX 5070 Ti models, May 2026)."
   ],
   "faq": [
    {
     "q": "What is the difference between the Zephyrus G14 and G16 2026?",
     "a": "Size and speed: the G14 has a 14-inch 120 Hz OLED and weighs about 1.5 kg; the G16 has a 16-inch 240 Hz OLED, stronger graphics options and weighs about 1.85 kg."
    },
    {
     "q": "Can I upgrade the RAM?",
     "a": "No. Memory is soldered on both; choose enough at purchase. Storage can be upgraded."
    },
    {
     "q": "Which has the better battery?",
     "a": "The G16 in the US (90 Wh against 73 Wh), though its bigger, faster screen also uses more power."
    }
   ],
   "sources": [
    {
     "title": "ASUS USA: Zephyrus G14 and G16 arrive in the US (22 May 2026)",
     "url": "https://www.asus.com/us/news/asus-rog-zephyrus-g14-and-g16-arrive-in-the-us-with-intel-core-ultra-series-3-and-rtx-50-series/"
    },
    {
     "title": "ASUS ROG: The 2026 ROG Zephyrus G14 and G16",
     "url": "https://rog.asus.com/articles/rog-gaming-laptops/the-2026-rog-zephyrus-g14-and-g16-dazzle-from-every-angle/"
    }
   ]
  }
 },
 "products": {
  "asus-rog-ally-x": {
   "specs": {
    "Chip": "AMD Ryzen Z1 Extreme",
    "Memory": "24 GB LPDDR5X-7500",
    "Storage": "1 TB, M.2 2280",
    "Screen": "7-inch 1080p 120 Hz LCD",
    "Battery": "80 Wh",
    "Ports": "2x USB-C (one USB4), microSD, 3.5 mm",
    "Weight": "About 678 g",
    "Launch price": "$799.99 (2024)"
   },
   "pros": [
    "Twice the battery of the original",
    "24 GB of faster memory",
    "1 TB in a standard M.2 2280 slot",
    "Two USB-C ports"
   ],
   "cons": [
    "Heavier than the original",
    "Same chip, so only small speed gains",
    "LCD, not OLED"
   ]
  },
  "asus-rog-ally-z1-extreme": {
   "specs": {
    "Chip": "AMD Ryzen Z1 Extreme",
    "Memory": "16 GB LPDDR5-6400",
    "Storage": "512 GB, M.2 2230",
    "Screen": "7-inch 1080p 120 Hz LCD",
    "Battery": "40 Wh",
    "Ports": "1x USB-C, XG Mobile port, microSD, 3.5 mm",
    "Weight": "About 608 g",
    "Launch price": "$699.99 (2023)"
   },
   "pros": [
    "Same chip as the Ally X for less money",
    "Lighter",
    "Bright 120 Hz screen"
   ],
   "cons": [
    "Short battery life in demanding games",
    "Only one USB-C port",
    "Small M.2 2230 drive slot"
   ]
  },
  "creative-pebble-pro": {
   "specs": {
    "Layout": "2.0, full-range driver and passive radiator per speaker",
    "Power": "10 W RMS (20 W peak) on USB; up to 30 W RMS with a 30 W USB-C PD adapter",
    "Connections": "USB-C audio, Bluetooth 5.3, 3.5 mm in, headphone out, mic in",
    "Lighting": "RGB at the base",
    "Cable between speakers": "1.8 m",
    "Launch price": "About $59.99"
   },
   "pros": [
    "Bluetooth, USB-C and 3.5 mm in one small pair",
    "Headphone and mic jacks on the speaker",
    "More power with a USB-C PD adapter",
    "Small footprint"
   ],
   "cons": [
    "No subwoofer, so bass is limited",
    "No EQ in the app",
    "Best power needs a separate adapter"
   ]
  },
  "creative-pebble-plus": {
   "specs": {
    "Layout": "2.1, two angled drivers and a down-firing subwoofer",
    "Power": "8 W RMS, USB powered",
    "Connections": "3.5 mm input, USB power",
    "Bluetooth": "No",
    "Launch price": "About $39.99"
   },
   "pros": [
    "Very cheap 2.1 set",
    "The subwoofer adds real bass for its size",
    "Simple USB power"
   ],
   "cons": [
    "No Bluetooth",
    "Low maximum volume",
    "The subwoofer needs floor or desk space"
   ]
  },
  "asus-rog-swift-oled-pg27aqwp-w": {
   "specs": {
    "Size": "26.5 in",
    "Panel": "Tandem WOLED, glossy",
    "Resolution / refresh": "2560 x 1440 at 540 Hz; dual mode up to 720 Hz at 1080p",
    "Response time": "0.02 ms (GtG)",
    "HDR": "VESA DisplayHDR 500 True Black, up to 1,500 nits peak",
    "VRR": "FreeSync Premium Pro, G-SYNC Compatible",
    "Ports": "1x DisplayPort 2.1, 2x HDMI 2.1, 3x USB-A hub, headphone jack",
    "Stand": "Tilt, swivel, pivot, 110 mm height",
    "Warranty": "3 years including burn-in",
    "Launch price": "$1,099 (US)"
   },
   "pros": [
    "540 Hz at 1440p, plus a 720 Hz mode",
    "Very low motion blur",
    "Bright Tandem OLED panel",
    "3-year burn-in warranty"
   ],
   "cons": [
    "Glossy screen reflects room light",
    "No USB-C",
    "1440p is less sharp than 4K for single-player games"
   ]
  },
  "asus-rog-zephyrus-g14-2026": {
   "specs": {
    "Processor": "Intel Core Ultra 9 386H (an AMD Ryzen AI version is listed for some regions)",
    "Graphics": "Up to RTX 5070 Ti Laptop GPU (US)",
    "Screen": "14-inch 2880 x 1800 OLED, 120 Hz, DisplayHDR True Black 1000",
    "Memory": "Up to 32 GB LPDDR5X-8533, soldered (US)",
    "Storage": "1x M.2 2280 PCIe 4.0",
    "Battery": "73 Wh",
    "Weight": "1.5 to 1.58 kg",
    "Ports": "Thunderbolt 4, USB-C, 2x USB-A, HDMI 2.1, SD card reader",
    "US price": "From $3,599.99"
   },
   "pros": [
    "Light and small for its power",
    "Sharp 3K OLED screen",
    "Thunderbolt 4 and full-size HDMI"
   ],
   "cons": [
    "Expensive",
    "Memory cannot be upgraded",
    "120 Hz is slower than the G16's 240 Hz"
   ]
  },
  "asus-rog-zephyrus-g16-2026": {
   "specs": {
    "Processor": "Intel Core Ultra 9 386H",
    "Graphics": "Up to RTX 5080 Laptop GPU (US)",
    "Screen": "16-inch 2560 x 1600 OLED, 240 Hz, DisplayHDR True Black 1000",
    "Memory": "Up to 64 GB LPDDR5X-8533, soldered",
    "Storage": "2x M.2 2280 slots",
    "Battery": "90 Wh (US)",
    "Weight": "About 1.85 kg",
    "Ports": "Thunderbolt 4, USB-C, 2x USB-A, HDMI 2.1, SD card reader",
    "US price": "From $3,699.99"
   },
   "pros": [
    "240 Hz OLED",
    "Strongest graphics options in the Zephyrus line",
    "Two SSD slots",
    "Bigger battery"
   ],
   "cons": [
    "Very expensive with the RTX 5080 ($4,799.99)",
    "Memory cannot be upgraded",
    "Heavier than the G14"
   ]
  }
 },
 "posts": {}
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

echo 'Run On Console - content batch 7 (Deploy 243)' . ($apply ? '' : ' (dry run)') . "\n";
$now = date('Y-m-d H:i:s');
$k = ['blogs' => [], 'products' => [], 'compare' => [], 'content_checked' => $checked()];
$newBlogs = []; $newProducts = [];
$texts = rocCompareTextsRaw($pdo);
$newTexts = $texts; $nCmp = 0;
foreach ($D['compare'] as $slug => $c) {
    $old = $texts[$slug] ?? null;
    if (is_array($old) && ($old['checked'] ?? '') === '2026-12-26') { echo "  compare {$slug}: already done, skipped\n"; continue; }
    if (!is_array($old) || empty($old['summary'])) { echo "  compare {$slug}: no written comparison found, skipped\n"; continue; }
    $k['compare'][$slug] = $old;
    $newTexts[$slug] = ['summary' => $c['summary'], 'differences' => $c['differences'], 'pick_a' => $c['pick_a'], 'pick_b' => $c['pick_b'],
        'faq' => $c['faq'], 'sources' => $c['sources'], 'checked' => '2026-12-26', 't' => time()] + array_intersect_key($old, ['hidden' => 1]);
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
    if (strpos((string)$r['content'], 'Updated 25 December 2026:') !== false) { echo "  post {$slug}: already updated, skipped\n"; continue; }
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
