<?php
/**
 * Run On Console — content batch 3 (Deploy 239, owner approved 25 December 2026).
 *
 *   php cli-content-239.php           dry run: shows what would change
 *   php cli-content-239.php --apply   makes the change; the old values are kept in ~/roc-content-239.json
 *   php cli-content-239.php --undo    puts the old values back
 *
 * Draft: Content-Drafts/03-batch3-compare-and-news.md.
 *  - Two comparisons (cms_settings compare_texts): BlackShark V3 Pro vs Arctis Nova 7 Gen 2 (the old text said the
 *    BlackShark has no Bluetooth and the Nova 7 is on-ear) and Vanguard Pro 96 vs Huntsman V3 Pro TKL ("mechanical"
 *    actuation; no real specs). New summary, differences, picks, questions, sources and a "checked" date.
 *  - The four products' own specs, pros and cons (they feed every comparison they are in).
 *  - Three news stories corrected: Cyberpunk 2077 2.5 (no co-op in the update), Xbox Labs (Halo 3 is only a hint),
 *    Intel XeSS on Proton (code under review, not an announcement). Their slugs go first in content_checked.
 * After --apply: php cli-llms.php --apply, then Cloudflare Purge Everything.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$keep = dirname($ROOT) . '/roc-content-239.json';
$apply = in_array('--apply', $argv, true);
$D = json_decode(<<<'JSON'
{
 "compare": {
  "razer-blackshark-v3-pro-vs-steelseries-arctis-nova-7-wireless-gen-2": {
   "summary": "The BlackShark V3 Pro is the pick for competitive PC players: it adds active noise cancelling, a detachable mic and about 70 hours of battery on PC. The Arctis Nova 7 Gen 2 is lighter (325 g vs 367 g) and can play 2.4 GHz game audio and Bluetooth at the same time, which suits console and phone users who do not need noise cancelling.",
   "pick_a": "Razer BlackShark V3 Pro suits PC players who want noise cancelling for noisy rooms, a detachable mic and very long battery life.",
   "pick_b": "SteelSeries Arctis Nova 7 Wireless Gen 2 suits players who switch between PC, console and phone and want game audio and Bluetooth calls at the same time, in a lighter headset.",
   "differences": [
    "Noise cancelling: the BlackShark V3 Pro has active noise cancelling; the Arctis Nova 7 Gen 2 has none.",
    "Bluetooth: both have Bluetooth, but only the Arctis Nova 7 Gen 2 plays 2.4 GHz and Bluetooth audio at the same time.",
    "Battery: Razer rates the BlackShark V3 Pro at up to 70 hours on PC (48 on console); SteelSeries rates the Arctis Nova 7 Gen 2 at over 50 hours.",
    "Weight: the Arctis Nova 7 Gen 2 is lighter at 325 g; the BlackShark V3 Pro weighs 367 g.",
    "Microphone: the BlackShark V3 Pro's mic detaches; the Arctis Nova 7 Gen 2's mic slides into the ear cup.",
    "Drivers: 50 mm on the BlackShark V3 Pro, 40 mm on the Arctis Nova 7 Gen 2."
   ],
   "faq": [
    {
     "q": "Which has noise cancelling, the BlackShark V3 Pro or the Arctis Nova 7 Gen 2?",
     "a": "Only the BlackShark V3 Pro. The Arctis Nova 7 Gen 2 has no active noise cancelling."
    },
    {
     "q": "Which has the longer battery?",
     "a": "On PC, the BlackShark V3 Pro: Razer rates it at up to 70 hours against over 50 hours for the Arctis Nova 7 Gen 2. Real battery life drops with noise cancelling on and loud volume."
    },
    {
     "q": "Can I take calls on my phone while gaming?",
     "a": "Yes on the Arctis Nova 7 Gen 2: it plays 2.4 GHz and Bluetooth at the same time. The BlackShark V3 Pro has both connections and multipoint Bluetooth; check Razer's page for which combinations work together on your platform."
    },
    {
     "q": "Which is better for PS5 or Xbox?",
     "a": "Both have versions for consoles. The Arctis Nova 7 Gen 2 is the easier all-rounder thanks to simultaneous Bluetooth; the BlackShark V3 Pro is rated at 48 hours of battery on console."
    }
   ],
   "sources": [
    {
     "title": "Tom's Hardware: Razer BlackShark V3 Pro review",
     "url": "https://www.tomshardware.com/peripherals/gaming-headsets/razer-blackshark-v3-pro-review"
    },
    {
     "title": "PC Gamer: Razer BlackShark V3 Pro review",
     "url": "https://www.pcgamer.com/hardware/gaming-headsets/razer-blackshark-v3-pro-review"
    },
    {
     "title": "Notebookcheck: BlackShark V3 Pro unveiled with ANC and 70 hours of battery",
     "url": "https://www.notebookcheck.net/Razer-BlackShark-V3-Pro-gaming-headset-unveiled-with-ANC-new-drivers-and-70-hours-of-battery-life.1071897.0.html"
    },
    {
     "title": "SteelSeries: Introducing Arctis Nova 7 Wireless Gen 2",
     "url": "https://steelseries.com/en-my/blog/introducing-arctis-nova-7-wireless-gen-2"
    },
    {
     "title": "Tom's Guide: SteelSeries Arctis Nova 7 Gen 2 review",
     "url": "https://www.tomsguide.com/gaming/gaming-peripherals/steelseries-arctis-nova-7-gen-2-review"
    },
    {
     "title": "KitGuru: Arctis Nova 7 Wireless Gen 2 review",
     "url": "https://www.kitguru.net/peripherals/mat-mynett/steelseries-arctis-nova-7-wireless-gen-2-headset-review/"
    }
   ]
  },
  "corsair-vanguard-pro-96-vs-razer-huntsman-v3-pro-tkl": {
   "summary": "Both are fast wired keyboards with adjustable actuation and Rapid Trigger. The Corsair Vanguard Pro 96 uses magnetic Hall Effect switches, a 96% layout with a number pad, 8,000 Hz polling and a small LCD screen. The Razer Huntsman V3 Pro TKL uses analog optical switches in a smaller tenkeyless body at 1,000 Hz, with a magnetic wrist rest.",
   "pick_a": "Corsair Vanguard Pro 96 suits players who want a number pad, the highest polling rate and Hall Effect switches in one board.",
   "pick_b": "Razer Huntsman V3 Pro TKL suits players who want more room for the mouse, analog optical switches and a wrist rest in the box.",
   "differences": [
    "Switches: the Vanguard Pro 96 has magnetic Hall Effect switches (Corsair MGX Hyperdrive); the Huntsman V3 Pro TKL has Razer Analog Optical Switches Gen-2. Both let you set the actuation point and use Rapid Trigger.",
    "Layout: the Vanguard Pro 96 is a 96% board with a number pad; the Huntsman V3 Pro TKL is tenkeyless, with no number pad.",
    "Polling rate: 8,000 Hz on the Vanguard Pro 96; 1,000 Hz on the Huntsman V3 Pro TKL (Razer sells a separate 8KHz version).",
    "Extras: the Vanguard Pro 96 has a 1.9-inch LCD screen; the Huntsman V3 Pro TKL comes with a magnetic wrist rest.",
    "Launch price: $229.99 for the Vanguard Pro 96, $219.99 for the Huntsman V3 Pro TKL."
   ],
   "faq": [
    {
     "q": "Which is better for CS2 and Valorant?",
     "a": "Both have Rapid Trigger and adjustable actuation, the features that matter most in tactical shooters. Pick the tenkeyless Huntsman if you need mouse room; pick the Vanguard if you want a number pad and 8,000 Hz."
    },
    {
     "q": "Hall Effect or analog optical: which is better?",
     "a": "Both measure how far a key is pressed, so both allow adjustable actuation and Rapid Trigger. The feel and software differ more than the speed."
    },
    {
     "q": "Is either keyboard wireless?",
     "a": "No. Both are wired. Corsair sells a separate wireless Vanguard 96 with different switches."
    }
   ],
   "sources": [
    {
     "title": "Corsair: Vanguard Pro 96",
     "url": "https://www.corsair.com/vanguard-pro-96"
    },
    {
     "title": "Tom's Guide: Corsair Vanguard Pro 96 review",
     "url": "https://www.tomsguide.com/gaming/gaming-peripherals/corsair-vanguard-pro-96-review"
    },
    {
     "title": "GamesRadar+: Corsair Vanguard Pro 96 review",
     "url": "https://www.gamesradar.com/hardware/gaming-keyboards/corsair-vanguard-pro-96-review"
    },
    {
     "title": "Razer: Huntsman V3 Pro Tenkeyless",
     "url": "https://www.razer.com/gaming-keyboards/razer-huntsman-v3-pro-tenkeyless"
    },
    {
     "title": "Tom's Hardware: Razer Huntsman V3 Pro TKL review",
     "url": "https://www.tomshardware.com/peripherals/keyboards/razer-huntsman-v3-pro-tkl-review"
    },
    {
     "title": "PC Gamer: Razer Huntsman V3 Pro TKL review",
     "url": "https://pcgamer.com/hardware/gaming-keyboards/razer-huntsman-v3-pro-tkl-review"
    }
   ]
  }
 },
 "products": {
  "razer-blackshark-v3-pro": {
   "specs": {
    "Type": "Over-ear, closed",
    "Drivers": "50 mm TriForce Bio-Cellulose Gen-2",
    "Wireless": "2.4 GHz HyperSpeed + Bluetooth 5.3",
    "Wired": "3.5 mm",
    "Active noise cancelling": "Yes",
    "Battery (maker's rating)": "Up to 70 h (PC, 2.4 GHz), 48 h (console)",
    "Microphone": "Detachable HyperClear full-band mic",
    "Weight": "367 g"
   },
   "pros": [
    "Active noise cancelling",
    "Up to 70 hours of battery on PC",
    "2.4 GHz, Bluetooth and 3.5 mm wired in one headset",
    "Detachable mic"
   ],
   "cons": [
    "Heavier at 367 g",
    "Reviewers found its noise cancelling only average and the mic weaker than the BlackShark V2 Pro's",
    "Expensive (launched at $249.99)"
   ]
  },
  "steelseries-arctis-nova-7-wireless-gen-2": {
   "specs": {
    "Type": "Over-ear, closed",
    "Drivers": "40 mm",
    "Wireless": "2.4 GHz + Bluetooth (at the same time)",
    "Wired": "USB-C",
    "Active noise cancelling": "No",
    "Battery (maker's rating)": "Over 50 h",
    "Microphone": "Retractable boom mic",
    "Weight": "325 g"
   },
   "pros": [
    "2.4 GHz and Bluetooth at the same time",
    "Light at 325 g",
    "Over 50 hours of battery",
    "Retractable mic is out of the way when you do not need it"
   ],
   "cons": [
    "No active noise cancelling",
    "Reviewers found the mic thin",
    "Small changes over the first Arctis Nova 7"
   ]
  },
  "corsair-vanguard-pro-96": {
   "specs": {
    "Layout": "96% (with number pad)",
    "Switches": "Corsair MGX Hyperdrive magnetic (Hall Effect)",
    "Adjustable actuation": "Yes, 0.1 to 4.0 mm",
    "Rapid Trigger": "Yes",
    "Polling rate": "8,000 Hz",
    "Connection": "Wired",
    "Extras": "1.9-inch LCD screen",
    "Launch price": "$229.99"
   },
   "pros": [
    "Hall Effect switches with adjustable actuation and Rapid Trigger",
    "Number pad in a compact 96% layout",
    "8,000 Hz polling",
    "LCD screen for profiles and system info"
   ],
   "cons": [
    "Wired only",
    "Takes more desk space than a tenkeyless board",
    "The highest launch price of the two"
   ]
  },
  "razer-huntsman-v3-pro-tkl": {
   "specs": {
    "Layout": "Tenkeyless (no number pad)",
    "Switches": "Razer Analog Optical Gen-2",
    "Adjustable actuation": "Yes (set in Razer Synapse or on the keyboard)",
    "Rapid Trigger": "Yes",
    "Polling rate": "1,000 Hz (8KHz version sold apart)",
    "Connection": "Wired",
    "Extras": "Magnetic wrist rest, media dial",
    "Launch price": "$219.99"
   },
   "pros": [
    "Analog optical switches with adjustable actuation and Rapid Trigger",
    "Tenkeyless body leaves room for wide mouse movements",
    "Magnetic wrist rest in the box"
   ],
   "cons": [
    "No number pad",
    "1,000 Hz (the 8KHz model costs more)",
    "Wired only"
   ]
  }
 },
 "news": {
  "cyberpunk-2077-2-5-update-brings-console-mods-co-op-edgerunners-2": {
   "title": "Cyberpunk 2077 Update 2.5: Console Mods, Dual-Wielding and an Edgerunners 2 Quest",
   "meta_title": "Cyberpunk 2077 2.5: Console Mods, Dual-Wielding, Edgerunners",
   "meta_description": "Cyberpunk 2077 update 2.5 brings mods to PS5, Xbox and Switch 2, dual-wielding pistols, a new Edgerunners 2 side quest and an FOV slider on console.",
   "excerpt": "CD Projekt Red released the free Edgerunners 2 Update (2.5) for Cyberpunk 2077 on 22 October 2026, with mod support on consoles, dual-wielding and a new side quest tied to the anime.",
   "content": "<p>CD Projekt Red released Cyberpunk 2077 update 2.5, called the Edgerunners 2 Update, on 22 October 2026 on PC, Mac, PlayStation 5 and Xbox Series X|S. The Switch 2 version followed later. The update is free.</p>\n<h2>What is new</h2>\n<ul>\n<li><strong>Mods on consoles:</strong> cross-platform mod support through mod.io, opened from a new Mods option in the main menu. Push Square counted more than 50 mods on PS5 at launch.</li>\n<li><strong>Dual-wielding:</strong> a new perk, Double Trouble, in the Cool tree lets V carry two pistols or revolvers, with four extra perks around it.</li>\n<li><strong>New side quest:</strong> \"Clampdown\" is set before the events of Edgerunners 2. It unlocks after The Heist and two gigs for Wakako.</li>\n<li><strong>More Edgerunners:</strong> a gear set and a new radio station with music from the anime.</li>\n<li><strong>Quality of life:</strong> an FOV slider on console, saves grouped by playthrough and filters for stashes.</li>\n<li><strong>PC graphics:</strong> DLSS 4.5 support; FSR 3 upscaling is removed while FSR 2.1, FSR 4 and FSR 3.1 frame generation stay.</li>\n</ul>\n<h2>What about co-op?</h2>\n<p>Update 2.5 does not add co-op. The co-op some sites mentioned is a separate fan-made PC mod (NightCoop), not part of the official update.</p>\n<h2>Why it matters</h2>\n<p>Mods on console were the biggest missing piece for PlayStation and Xbox players. Installing them from the game's own menu, without PC tools, makes them easy to try.</p>\n<h2>What to do now</h2>\n<p>Update the game, then open Mods from the main menu. On PC, check that your graphics card supports the new DLSS or FSR options, and see if your PC handles the game on our <a href=\"/can-i-run/cyberpunk-2077/\">Can I run Cyberpunk 2077</a> page.</p>\n<h2>Sources</h2>\n<p><strong>Verified by 7 trusted sources</strong>. This story was written from the reports below and checked against them; it was corrected on 25 December 2026.</p>\n<ul><li><a href=\"https://www.pushsquare.com/news/2026/10/cyberpunk-2077-has-over-50-mods-on-ps5-including-new-quests-improved-romance-cut-content-and-more\" target=\"_blank\" rel=\"noopener noreferrer\">Cyberpunk 2077 Has Over 50 Mods on PS5</a> (Push Square)</li><li><a href=\"https://www.theverge.com/games/1015755/cyberpunk-2077-2-5-edgerunners-mods-dual-wield\" target=\"_blank\" rel=\"noopener noreferrer\">Cyberpunk 2077's update for Edgerunners 2 brings mods to PS5, Switch 2, and Xbox</a> (The Verge)</li><li><a href=\"https://www.eurogamer.net/cyberpunk-2077-update-edgerunners-2-mod-support\" target=\"_blank\" rel=\"noopener noreferrer\">CD Projekt Red details new Cyberpunk 2077 update</a> (Eurogamer)</li><li><a href=\"https://www.ign.com/articles/everything-coming-to-cyberpunk-2077-with-the-25-update-including-new-side-quests-new-double-trouble-perk-and-much-more\" target=\"_blank\" rel=\"noopener noreferrer\">Everything Coming to Cyberpunk 2077 With the 2.5 Update</a> (IGN)</li><li><a href=\"https://www.gamespot.com/articles/everything-new-in-cyberpunk-2077-update-2-5/\" target=\"_blank\" rel=\"noopener noreferrer\">Everything New In Cyberpunk 2077 Update 2.5</a> (GameSpot)</li><li><a href=\"https://www.nintendolife.com/news/2026/10/cyberpunk-2077-edgerunners-2-update-2-5-officially-revealed-here-are-the-full-patch-notes\" target=\"_blank\" rel=\"noopener noreferrer\">Cyberpunk 2077: Edgerunners 2 Update (2.5) full patch notes</a> (Nintendo Life)</li><li><a href=\"https://www.polygon.com/cyberpunk-2077-co-op-mod-nightcoop/\" target=\"_blank\" rel=\"noopener noreferrer\">'Cyberpunk 2077' is getting a huge new co-op mod (NightCoop, a fan mod)</a> (Polygon)</li></ul>\n<p><em>Updated 25 December 2026: corrected the co-op claim (co-op is a fan mod, not part of update 2.5) and added the full list of changes.</em></p>"
  },
  "xbox-labs-shows-classic-360-blades-dashboard-running-in-pc-browser": {
   "title": "Xbox Labs Shows the Xbox 360 Blades Dashboard Running in a PC Browser",
   "meta_title": "Xbox 360 Blades Dashboard Runs in a PC Browser (Xbox Labs)",
   "meta_description": "Xbox Labs showed the Xbox 360 Blades, NXE and Metro dashboards running in a PC browser, and a hint of Halo 3. What was shown and what is not confirmed.",
   "excerpt": "Xbox CTO Scott Van Vliet posted a video of the classic Xbox 360 dashboards running in a PC web browser, the first public demo from the new Xbox Labs team. The clip ends with a hint of Halo 3, but nothing has been announced.",
   "content": "<p>On 22 October 2026, Xbox CTO Scott Van Vliet posted a short video of the Xbox 360 Blades dashboard running inside a PC web browser. The same clip showed the later NXE and Metro dashboards. Xbox CEO Asha Sharma shared it and asked fans: \"Do we like this experiment?\"</p>\n<h2>What we know</h2>\n<ul>\n<li>It comes from <strong>Xbox Labs</strong>, a team set up on 13 October 2026 under Scott Van Vliet to try new ways of playing Xbox content.</li>\n<li>The browser address in the video includes the dashboard's title ID, which suggests the original software running (emulation or translation), not a redrawn copy.</li>\n<li>The video ends with <strong>Halo 3</strong> starting in what looks like Microsoft Edge, with a prompt for mouse and keyboard.</li>\n</ul>\n<h2>What is not confirmed</h2>\n<p>Microsoft has not said whether the dashboards or Halo 3 will be released in a browser, or when. Treat Halo 3 as a hint, not an announcement.</p>\n<h2>Why it matters</h2>\n<p>If Xbox 360 games can run in a browser, old games could become playable on almost any PC without the console. For now it is an experiment.</p>\n<h2>What to do now</h2>\n<p>Nothing to install yet. Xbox Cloud Gaming is the official way to play Xbox games in a browser today; see our <a href=\"/gaming-platforms/microsoft-xbox/\">Microsoft Xbox platform guide</a> and our <a href=\"/gaming-platforms/cloud-gaming/\">cloud gaming guide</a>.</p>\n<h2>Sources</h2>\n<p><strong>Verified by 5 trusted sources</strong>. This story was written from the reports below and checked against them; it was corrected on 25 December 2026.</p>\n<ul><li><a href=\"https://www.techpowerup.com/353999/xbox-labs-revives-the-xbox-360-blades-dashboard-inside-a-pc-browser\" target=\"_blank\" rel=\"noopener noreferrer\">Xbox Labs Revives the Xbox 360 Blades Dashboard Inside a PC Browser</a> (TechPowerUp)</li><li><a href=\"https://www.windowscentral.com/gaming/xbox/xbox-just-brought-the-legendary-xbox-360-blades-dashboard-back-to-life-but-will-it-ever-come-to-your-console\" target=\"_blank\" rel=\"noopener noreferrer\">Xbox Labs Revives the Classic Xbox 360 Dashboard</a> (Windows Central)</li><li><a href=\"https://www.gamespot.com/articles/halo-3-looks-like-it-could-come-to-browsers-via-xbox-labs/\" target=\"_blank\" rel=\"noopener noreferrer\">Halo 3 Looks Like It Could Come To Browsers Via Xbox Labs</a> (GameSpot)</li><li><a href=\"https://videocardz.com/newz/xbox-demos-classic-xbox-360-dashboards-in-a-browser-could-game-emulation-be-next\" target=\"_blank\" rel=\"noopener noreferrer\">Xbox demos classic Xbox 360 dashboards in a browser</a> (VideoCardz)</li><li><a href=\"https://www.tweaktown.com/news/114202/xbox-labs-shows-off-classic-xbox-360-blades-dashboard-running-in-a-web-browser/index.html\" target=\"_blank\" rel=\"noopener noreferrer\">Xbox Labs shows off classic Xbox 360 Blades dashboard running in a web browser</a> (TweakTown)</li></ul>\n<p><em>Updated 25 December 2026: made clear that Halo 3 in a browser is a hint, not an announcement, and added when Xbox Labs was formed.</em></p>"
  },
  "intel-to-add-xmx-accelerated-xess-support-to-valve-s-proton-on-steamos": {
   "title": "Intel Sends Code to Bring XMX-Accelerated XeSS to Valve's Proton",
   "meta_title": "Intel XeSS With XMX Cores Coming to Proton on SteamOS?",
   "meta_description": "An Intel engineer sent code to Proton, Wine, DXVK and VKD3D-Proton so XeSS can use the fast XMX path on Intel Arc GPUs under Linux. Not merged yet.",
   "excerpt": "On 19 October 2026 an Intel engineer submitted four code changes so that XeSS can use Intel Arc's XMX hardware when Windows games run through Proton on Linux and SteamOS. They were still under review, with no release date.",
   "content": "<p>Intel engineer Damian Tomczak submitted four connected code changes on 19 October 2026, for Proton, Wine, DXVK and VKD3D-Proton. Together they would let Intel's XeSS upscaler use the XMX units in Intel Arc graphics cards when Windows games run on Linux or SteamOS through Valve's Proton.</p>\n<h2>What changes</h2>\n<ul>\n<li>Today, under Proton, XeSS on Intel Arc falls back to a slower general path (DP4a).</li>\n<li>With these changes, it could use XMX, the dedicated AI hardware in Arc GPUs, which is the faster way XeSS runs on Windows.</li>\n</ul>\n<h2>Status</h2>\n<p>The code was under review and not merged at the time of the reports. Valve and Intel have given no release date. In early November, PC Gamer reported that a separate community project had released an experimental way to use XeSS in Proton games.</p>\n<h2>Who benefits</h2>\n<p>Owners of Intel Arc graphics cards and Intel-based handheld PCs who play on Linux or SteamOS. The Steam Deck (AMD) is not affected.</p>\n<h2>What to do now</h2>\n<p>Nothing yet. When the change lands, it will arrive with a Proton update. Choosing a graphics card for Linux? See <a href=\"/guides/how-to-choose-which-graphics-card-to-buy-for-your-pc-and-budget/\">how to choose which graphics card to buy</a>.</p>\n<h2>Sources</h2>\n<p><strong>Verified by 4 trusted sources</strong>. This story was written from the reports below and checked against them; it was corrected on 25 December 2026.</p>\n<ul><li><a href=\"https://www.pcgamer.com/hardware/handheld-gaming-pcs/intel-bringing-faster-upscaler-to-valves-proton-xmx-accelerated-xess-could-come-to-steamos-in-boost-to-future-intel-powered-handheld-gaming-pcs/\" target=\"_blank\" rel=\"noopener noreferrer\">Intel bringing faster upscaler to Valve's Proton</a> (PC Gamer)</li><li><a href=\"https://www.techpowerup.com/353884/intel-readies-xmx-accelerated-xess-support-for-valves-proton-compatibility-layer\" target=\"_blank\" rel=\"noopener noreferrer\">Intel Readies XMX-Accelerated XeSS Support for Valve's Proton Compatibility Layer</a> (TechPowerUp)</li><li><a href=\"https://www.gamingonlinux.com/2026/10/intel-submits-code-to-proton-to-improve-xess-to-use-the-fast-upscaler-xmx/\" target=\"_blank\" rel=\"noopener noreferrer\">Intel submits code to Proton to improve XeSS to use the fast upscaler XMX</a> (GamingOnLinux)</li><li><a href=\"https://www.pcgamer.com/hardware/handheld-gaming-pcs/experimental-project-beats-intel-in-bringing-real-intel-xess-super-resolution-to-steamos-and-proton-games-on-linux/\" target=\"_blank\" rel=\"noopener noreferrer\">Experimental project brings real Intel XeSS to SteamOS and Proton games</a> (PC Gamer)</li></ul>\n<p><em>Updated 25 December 2026: corrected \"Intel announced\" to code sent for review (not merged), and removed the claim that SteamOS handhelds with Intel chips get it now.</em></p>"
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

echo 'Run On Console - content batch 3 (Deploy 239)' . ($apply ? '' : ' (dry run)') . "\n";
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
foreach ($D['news'] as $slug => $n) {
    $r = $row('blogs', $slug);
    if (!$r) { echo "  news not found: {$slug}\n"; continue; }
    if (strpos((string)$r['content'], 'corrected on 25 December 2026') !== false) { echo "  news {$slug}: already corrected, skipped\n"; continue; }
    $set = $n;
    foreach (['content_modified_at', 'updated_at'] as $c) if (isset($cols['blogs'][$c])) $set[$c] = $now;
    $k['blogs'][$slug] = array_intersect_key($r, $set);
    $newBlogs[$slug] = $set;
    echo "  news {$slug}: corrected text, title, meta title, meta description, summary\n";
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
