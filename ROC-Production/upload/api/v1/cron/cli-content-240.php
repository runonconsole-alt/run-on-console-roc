<?php
/**
 * Run On Console — content batch 4 (Deploy 240, owner approved 25 December 2026).
 *
 *   php cli-content-240.php           dry run: shows what would change
 *   php cli-content-240.php --apply   makes the change; the old values are kept in ~/roc-content-240.json
 *   php cli-content-240.php --undo    puts the old values back
 *
 * Draft: Content-Drafts/04-batch4-headphones-monitors-ally.md.
 *  - Three posts rewritten with checked specs: ATH-M50x review, Maxwell 2 vs ATH-M50x, ROG Ally X vs Z1 Extreme.
 *  - Two comparisons (cms_settings compare_texts): Arctis Nova Pro Wireless vs Nova 7 Gen 2, PG32UCDM Gen3 vs PG27UCDM.
 *  - Three products' own specs, pros and cons. The posts' slugs go first in content_checked.
 * After --apply: php cli-llms.php --apply, then Cloudflare Purge Everything.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$keep = dirname($ROOT) . '/roc-content-240.json';
$apply = in_array('--apply', $argv, true);
$D = json_decode(<<<'JSON'
{
 "compare": {
  "steelseries-arctis-nova-pro-wireless-vs-steelseries-arctis-nova-7-wireless-gen-2": {
   "summary": "The Arctis Nova Pro Wireless is the premium pick: it adds active noise cancelling, a base station with a volume dial and two USB inputs, and two swappable batteries so it never needs to stop for charging. The Arctis Nova 7 Gen 2 is lighter, costs less and runs over 50 hours on one charge, but has no noise cancelling.",
   "pick_a": "SteelSeries Arctis Nova Pro Wireless suits players who want noise cancelling, a desk base station that switches between PC and console, and batteries they can swap mid-session.",
   "pick_b": "SteelSeries Arctis Nova 7 Wireless Gen 2 suits players who want a lighter, simpler wireless headset with a very long battery and Bluetooth at the same time as game audio.",
   "differences": [
    "Noise cancelling: the Nova Pro Wireless has active noise cancelling; the Nova 7 Gen 2 has none.",
    "Battery: the Nova Pro Wireless comes with two swappable batteries rated at up to 22 hours each (one charges in the base station); the Nova 7 Gen 2 has one built-in battery rated at over 50 hours.",
    "Base station: the Nova Pro Wireless connects through a base station with a display, volume dial and two USB inputs (for example PC and PS5); the Nova 7 Gen 2 uses a small USB-C dongle.",
    "Bluetooth: both play 2.4 GHz and Bluetooth audio at the same time.",
    "Weight: about 339 g for the Nova Pro Wireless, 325 g for the Nova 7 Gen 2.",
    "Launch price: $349.99 for the Nova Pro Wireless."
   ],
   "faq": [
    {
     "q": "Does the Arctis Nova Pro Wireless have better battery life than the Nova 7 Gen 2?",
     "a": "Per charge, no: up to 22 hours against over 50. But the Nova Pro has a second battery charging in the base station, so you can swap and keep playing."
    },
    {
     "q": "Which is better for PS5 and PC on one desk?",
     "a": "The Nova Pro Wireless: its base station has two USB inputs and switches between them."
    },
    {
     "q": "Do both have noise cancelling?",
     "a": "No. Only the Nova Pro Wireless has active noise cancelling."
    }
   ],
   "sources": [
    {
     "title": "SteelSeries: Arctis Nova Pro Wireless",
     "url": "https://steelseries.com/gaming-headsets/arctis-nova-pro-wireless-pc-playstation"
    },
    {
     "title": "Tom's Hardware: Arctis Nova Pro Wireless review",
     "url": "https://www.tomshardware.com/reviews/steelseries-arctis-nova-pro-wireless-headset"
    },
    {
     "title": "RTINGS: Arctis Nova Pro Wireless review",
     "url": "https://www.rtings.com/headphones/reviews/steelseries/arctis-nova-pro-wireless"
    },
    {
     "title": "SoundGuys: Arctis Nova Pro Wireless review",
     "url": "https://www.soundguys.com/steelseries-arctis-nova-pro-wireless-review-74616/"
    },
    {
     "title": "SteelSeries: Introducing Arctis Nova 7 Wireless Gen 2",
     "url": "https://steelseries.com/en-my/blog/introducing-arctis-nova-7-wireless-gen-2"
    },
    {
     "title": "Tom's Guide: Arctis Nova 7 Gen 2 review",
     "url": "https://www.tomsguide.com/gaming/gaming-peripherals/steelseries-arctis-nova-7-gen-2-review"
    }
   ]
  },
  "asus-rog-swift-oled-pg32ucdm-gen3-vs-asus-rog-swift-oled-pg27ucdm": {
   "summary": "Both are 4K, 240 Hz QD-OLED gaming monitors from ASUS. The PG32UCDM Gen3 is the 31.5-inch model with a BlackShield film that keeps blacks darker in bright rooms and DisplayHDR 500 True Black. The PG27UCDM packs 4K into 26.5 inches for a sharper picture (about 166 ppi against 139) and a more adjustable stand, at a lower launch price.",
   "pick_a": "ASUS ROG Swift OLED PG32UCDM Gen3 suits players who want a bigger 4K screen for single-player games and films, and who play in a bright room.",
   "pick_b": "ASUS ROG Swift OLED PG27UCDM suits players with a smaller desk, or who want the sharpest text and image and a cheaper 4K OLED.",
   "differences": [
    "Size: 31.5 inches (PG32UCDM Gen3) against 26.5 inches (PG27UCDM). Both are 3840 x 2160 at 240 Hz.",
    "Sharpness: about 166 ppi on the PG27UCDM against 139 ppi on the PG32UCDM Gen3.",
    "Coating: the PG32UCDM Gen3 adds ASUS's BlackShield film, which ASUS says keeps blacks darker in bright rooms and resists scratches better.",
    "HDR: the PG32UCDM Gen3 is certified DisplayHDR 500 True Black.",
    "Ports: both have DisplayPort 2.1 at full bandwidth (UHBR20) and HDMI 2.1; the PG32UCDM Gen3 adds USB-C with 90 W charging.",
    "Launch price: $1,299 for the PG32UCDM Gen3, $1,099 for the PG27UCDM."
   ],
   "faq": [
    {
     "q": "Which is better for competitive shooters?",
     "a": "Both run 4K at 240 Hz with very fast OLED response. The smaller PG27UCDM lets you see the whole screen without moving your eyes as much."
    },
    {
     "q": "What does Gen3 change on the PG32UCDM?",
     "a": "A brighter panel, the BlackShield film, DisplayHDR 500 True Black, DisplayPort 2.1 and 90 W USB-C. Reviewers say gaming performance is the same as the first model."
    },
    {
     "q": "Can I get burn-in on these monitors?",
     "a": "OLED can burn in with static images over time. Both have pixel-care features; hide static bars and let the monitor run its care cycles."
    }
   ],
   "sources": [
    {
     "title": "ASUS: ROG Swift OLED PG32UCDM Gen3 and BlackShield film",
     "url": "https://rog.asus.com/in/articles/gaming-monitors/the-rog-swift-oled-pg32ucdm-gen-3-offers-deep-contrast-with-blackshield-film/"
    },
    {
     "title": "TFTCentral: Asus ROG Swift PG32UCDM3 review",
     "url": "https://tftcentral.co.uk/reviews/asus-rog-swift-pg32ucdm3"
    },
    {
     "title": "TweakTown: ASUS ROG Swift PG32UCDM3 review",
     "url": "https://www.tweaktown.com/reviews/11414/asus-rog-swift-pg32ucdm3-gaming-monitor-unbeatable-oled-just-got-even-better/index.html"
    },
    {
     "title": "RTINGS: PG27UCDM vs PG32UCDM Gen3",
     "url": "https://www.rtings.com/monitor/tools/compare/asus-rog-swift-oled-pg27ucdm-vs-asus-rog-swift-oled-pg32ucdm-gen3/88031/127421"
    },
    {
     "title": "Tom's Hardware: Asus ROG Swift PG27UCDM review",
     "url": "https://www.tomshardware.com/monitors/gaming-monitors/asus-rog-swift-pg27ucdm-4k-240-hz-qd-oled-gaming-monitor-review"
    },
    {
     "title": "PC Gamer: Asus ROG Swift PG27UCDM review",
     "url": "https://www.pcgamer.com/hardware/gaming-monitors/asus-rog-swift-pg27ucdm-review"
    }
   ]
  }
 },
 "products": {
  "steelseries-arctis-nova-pro-wireless": {
   "specs": {
    "Type": "Over-ear, closed",
    "Drivers": "40 mm",
    "Wireless": "2.4 GHz (base station) + Bluetooth 5.0, at the same time",
    "Active noise cancelling": "Yes",
    "Battery (maker's rating)": "Up to 22 h per battery, 2 hot-swappable batteries",
    "Base station": "Display, volume dial, 2 USB inputs, charges the spare battery",
    "Microphone": "Retractable boom mic",
    "Weight": "About 339 g"
   },
   "pros": [
    "Active noise cancelling",
    "Swappable batteries, no waiting to charge",
    "Base station switches between two devices",
    "2.4 GHz and Bluetooth at the same time"
   ],
   "cons": [
    "Expensive (launched at $349.99)",
    "Reviewers rate the noise cancelling as average",
    "The base station takes desk space",
    "SteelSeries has since released a newer model (Arctis Nova Pro Omni)"
   ]
  },
  "asus-rog-swift-oled-pg32ucdm-gen3": {
   "specs": {
    "Size": "31.5 in",
    "Resolution / refresh": "3840 x 2160, 240 Hz",
    "Panel": "QD-OLED with BlackShield film",
    "Pixel density": "About 139 ppi",
    "HDR": "DisplayHDR 500 True Black",
    "Ports": "DisplayPort 2.1a (UHBR20), 2x HDMI 2.1, USB-C 90 W",
    "Launch price": "$1,299"
   },
   "pros": [
    "Big 4K OLED with 240 Hz",
    "BlackShield film for bright rooms",
    "DisplayPort 2.1 and USB-C 90 W"
   ],
   "cons": [
    "Expensive",
    "Reviewers found gaming performance the same as the first PG32UCDM",
    "OLED burn-in care needed for static images"
   ]
  },
  "asus-rog-swift-oled-pg27ucdm": {
   "specs": {
    "Size": "26.5 in",
    "Resolution / refresh": "3840 x 2160, 240 Hz",
    "Panel": "QD-OLED",
    "Pixel density": "About 166 ppi",
    "HDR": "HDR, Dolby Vision",
    "Ports": "DisplayPort 2.1 (UHBR20), HDMI 2.1",
    "Launch price": "$1,099"
   },
   "pros": [
    "Very sharp 4K at 26.5 inches",
    "More adjustable stand",
    "Dolby Vision"
   ],
   "cons": [
    "Expensive for its size",
    "OLED burn-in care needed for static images",
    "Reviewers criticised some design choices"
   ]
  }
 },
 "posts": {
  "audio-technica-ath-m50x-review-is-it-worth-buying": {
   "title": "Audio-Technica ATH-M50x Review: Is It Good for Gaming?",
   "meta_title": "Audio-Technica ATH-M50x Review for Gaming: Worth It?",
   "meta_description": "ATH-M50x review for gamers: checked specs (45 mm drivers, 38 ohms, 285 g), detachable cables, no mic, and which mic to pair it with for PC or PS5.",
   "excerpt": "The ATH-M50x is a wired studio headphone, not a gaming headset. It sounds clear, isolates well and lasts for years thanks to detachable cables and replaceable pads, but it has no microphone, so gamers need a separate mic.",
   "content": "<p><strong>How we made this review:</strong> we have not tested the ATH-M50x ourselves. It is based on Audio-Technica's specifications and on reviews from sites that tested it (listed at the end).</p>\n<p>The ATH-M50x has been one of the most popular studio headphones for more than ten years. Many players use it for gaming because it is comfortable, sounds clear and costs less than most premium gaming headsets. The catch: it is made for music, so it has no microphone and no wireless.</p>\n<h2>Key specifications</h2>\n<table><thead><tr><th>Spec</th><th>Audio-Technica ATH-M50x</th></tr></thead><tbody><tr><td>Type</td><td>Closed-back, over-ear, wired</td></tr><tr><td>Drivers</td><td>45 mm dynamic, neodymium magnets</td></tr><tr><td>Frequency response</td><td>15 Hz to 28 kHz</td></tr><tr><td>Impedance</td><td>38 ohms</td></tr><tr><td>Sensitivity</td><td>99 dB</td></tr><tr><td>Weight</td><td>About 285 g without cable</td></tr><tr><td>Cables</td><td>Detachable: 1.2 m coiled, 1.2 m and 3 m straight (3.5 mm, with 6.3 mm adapter)</td></tr><tr><td>Microphone</td><td>None</td></tr><tr><td>Wireless</td><td>No (a separate model, the ATH-M50xBT2, is the Bluetooth version)</td></tr></tbody></table>\n<h2>Sound for games</h2>\n<p>Reviewers describe the M50x as clear and lively, with strong bass and crisp highs. Footsteps and gunfire are easy to hear, and the closed back blocks room noise. Its sound stage is narrower than open-back headphones, so it does not feel as \"wide\" as some gaming sets with virtual surround. It does not need an amplifier: 38 ohms is easy to drive from a PC, laptop or controller.</p>\n<h2>Comfort and build</h2>\n<p>The ear cups swivel 90 degrees and fold, and the pads can be replaced. Reviewers praise the build, but some find the clamp tight at first and the leatherette pads warm in long sessions.</p>\n<h2>Using it for gaming: you need a mic</h2>\n<ul><li><strong>PC:</strong> add a USB or clip-on microphone, or use a headset adapter with a mic.</li><li><strong>PS5 and Xbox:</strong> plug the 3.5 mm cable into the controller. For party chat, use a separate mic or the controller's built-in mic (PS5).</li></ul>\n<h2>Pros</h2>\n<ul><li>Clear, detailed sound that works for music and games</li><li>Detachable cables and replaceable ear pads</li><li>Easy to drive, no amplifier needed</li><li>Folds for travel</li></ul>\n<h2>Cons</h2>\n<ul><li>No microphone</li><li>Wired only</li><li>Pads can get warm; clamp is firm at first</li><li>Narrower sound stage than open-back headphones</li></ul>\n<h2>Who should buy it</h2>\n<ul><li><strong>Buy it</strong> if you want one pair of headphones for music and games and you have, or will buy, a separate mic.</li><li><strong>Skip it</strong> if you want a single wireless headset with a built-in mic: see our <a href=\"/blogs/best-gaming-headsets-2026-our-top-picks-for-every-play-style/\">best gaming headsets 2026</a> or <a href=\"/blogs/how-to-choose-a-gaming-headset-a-simple-guide-for-gamers/\">how to choose a gaming headset</a>.</li></ul>\n<p>Comparing it with a wireless planar headset? Read <a href=\"/blogs/audeze-maxwell-2-vs-audio-technica-ath-m50x-which-should-you-buy/\">Audeze Maxwell 2 vs ATH-M50x</a>.</p>\n<h2>FAQ</h2>\n<h3>Is the ATH-M50x good for gaming?</h3>\n<p>Yes for sound, but it has no mic. Pair it with a separate microphone for voice chat.</p>\n<h3>Does the ATH-M50x work with PS5 and Xbox?</h3>\n<p>Yes. Plug the 3.5 mm cable into the controller's headphone jack.</p>\n<h3>Does the ATH-M50x need an amp?</h3>\n<p>No. At 38 ohms it runs well from a PC, laptop, phone adapter or controller.</p>\n<h3>Are the ATH-M50x cables replaceable?</h3>\n<p>Yes. The cable is detachable, and the box includes a coiled cable and two straight cables.</p>\n<h3>Is there a wireless ATH-M50x?</h3>\n<p>Yes, a separate Bluetooth model, the ATH-M50xBT2. Bluetooth adds delay, so it suits music more than fast games.</p>\n<h2>Sources</h2>\n<ul><li>Audio-Technica: ATH-M50x product page and specifications</li><li>RTINGS, SoundGuys and Crutchfield: ATH-M50x reviews and listings</li></ul>\n<p><em>Updated 25 December 2026: specs checked against Audio-Technica, wrong impedance removed, rewritten for gamers.</em></p>"
  },
  "audeze-maxwell-2-vs-audio-technica-ath-m50x-which-should-you-buy": {
   "title": "Audeze Maxwell 2 vs Audio-Technica ATH-M50x: Which Should You Buy?",
   "meta_title": "Audeze Maxwell 2 vs ATH-M50x: Which Should You Buy?",
   "meta_description": "Audeze Maxwell 2 vs Audio-Technica ATH-M50x: wireless planar gaming headset with mic against a wired studio headphone. Checked specs and who each suits.",
   "excerpt": "The Maxwell 2 is a wireless gaming headset with 90 mm planar drivers, a mic and an 80+ hour battery. The ATH-M50x is a lighter wired studio headphone with no mic. Pick the Maxwell 2 for an all-in-one gaming set, the M50x for music first and a lower price.",
   "content": "<p><strong>How we made this comparison:</strong> we have not tested either model ourselves. It is based on the makers' specifications and on reviews from sites that tested them (listed at the end).</p>\n<p>These two are very different products. The Audeze Maxwell 2 is a wireless gaming headset with planar magnetic drivers. The ATH-M50x is a wired studio headphone that many gamers use with a separate mic.</p>\n<h2>Specs side by side</h2>\n<table><thead><tr><th>Spec</th><th>Audeze Maxwell 2</th><th>Audio-Technica ATH-M50x</th></tr></thead><tbody><tr><td>Type</td><td>Wireless gaming headset, closed-back</td><td>Wired studio headphone, closed-back</td></tr><tr><td>Drivers</td><td>90 mm planar magnetic</td><td>45 mm dynamic</td></tr><tr><td>Frequency response</td><td>10 Hz to 50 kHz</td><td>15 Hz to 28 kHz</td></tr><tr><td>Connection</td><td>2.4 GHz USB-C dongle, Bluetooth 5.3 (LE Audio, LDAC), USB-C and 3.5 mm wired</td><td>3.5 mm wired, detachable cables</td></tr><tr><td>Battery</td><td>80+ hours</td><td>None needed</td></tr><tr><td>Microphone</td><td>Detachable boom mic</td><td>None</td></tr><tr><td>Weight</td><td>560 g</td><td>About 285 g</td></tr><tr><td>Launch price</td><td>$329 (PlayStation), $349 (Xbox)</td><td>About $169 list price</td></tr></tbody></table>\n<h2>The differences that matter</h2>\n<ol><li><strong>Wireless and mic:</strong> the Maxwell 2 is wireless with a boom mic; the M50x needs a cable and a separate mic.</li><li><strong>Drivers:</strong> planar magnetic drivers in the Maxwell 2 are known for low distortion and detail; the M50x uses dynamic drivers with strong bass.</li><li><strong>Weight:</strong> the Maxwell 2 is about twice as heavy (560 g against 285 g). Its headband spreads the weight, but some players will feel it.</li><li><strong>Price:</strong> the Maxwell 2 costs about twice as much.</li></ol>\n<h2>Which should you buy?</h2>\n<ul><li><strong>All-in-one gaming on PC, PlayStation or Xbox:</strong> Maxwell 2 (buy the Xbox edition if you play on Xbox at all).</li><li><strong>Music first, games second, already own a mic:</strong> ATH-M50x.</li><li><strong>Light headset for long sessions:</strong> ATH-M50x.</li><li><strong>Phone calls and Bluetooth music on the same headset:</strong> Maxwell 2.</li></ul>\n<p>Read the full reviews: <a href=\"/blogs/audeze-maxwell-2-review-rtings-is-it-worth-buying/\">Audeze Maxwell 2 review</a> and <a href=\"/blogs/audio-technica-ath-m50x-review-is-it-worth-buying/\">ATH-M50x review</a>. Not sure which specs matter? See <a href=\"/blogs/gaming-headset-specs-explained-what-actually-matters/\">gaming headset specs explained</a>.</p>\n<h2>FAQ</h2>\n<h3>Is the Audeze Maxwell 2 wireless?</h3>\n<p>Yes. It has a 2.4 GHz USB-C dongle and Bluetooth 5.3, and it can also be used with a cable.</p>\n<h3>Which is better for competitive shooters?</h3>\n<p>Both make footsteps easy to hear. The Maxwell 2 has a mic built in and no cable; the M50x is lighter. Comfort and the mic matter more than the small sound differences.</p>\n<h3>Do I need an amplifier for either?</h3>\n<p>No. The Maxwell 2 has its own amplifier, and the M50x (38 ohms) is easy to drive.</p>\n<h3>Which lasts longer?</h3>\n<p>Both are well built. The M50x has no battery to wear out and its cables and pads can be replaced; the Maxwell 2's mic and pads are replaceable too.</p>\n<h2>Sources</h2>\n<ul><li>Audeze: Maxwell 2 product page; Audio-Technica: ATH-M50x specifications</li><li>Tom's Hardware, TechRadar and SoundGuys: Maxwell 2 reviews; RTINGS and SoundGuys: ATH-M50x reviews</li></ul>\n<p><em>Updated 25 December 2026: corrected the Maxwell 2 (wireless, 560 g) and the M50x cable (detachable).</em></p>"
  },
  "asus-rog-ally-x-vs-z1-extreme-which-to-buy": {
   "title": "ASUS ROG Ally X vs ROG Ally Z1 Extreme: Which to Buy?",
   "meta_title": "ROG Ally X vs ROG Ally Z1 Extreme: Which Should You Buy?",
   "meta_description": "ROG Ally X vs the original ROG Ally Z1 Extreme: same chip, double the battery (80 Wh), 24 GB RAM and 1 TB storage. Checked specs and who should buy which.",
   "excerpt": "Both use the AMD Ryzen Z1 Extreme chip and the same 7-inch 1080p 120 Hz screen. The Ally X doubles the battery to 80 Wh, adds RAM, storage and a second USB-C port, and costs more. Neither has an OLED screen.",
   "content": "<p><strong>How we made this comparison:</strong> we have not tested these handhelds ourselves. It is based on ASUS's specifications and on reviews from sites that tested them (listed at the end).</p>\n<p>\"Z1 Extreme\" is the name of the AMD chip inside the original ROG Ally (2023). The ROG Ally X (2024) uses the same chip, so the question is really: is the Ally X worth the extra money over the original Ally? There is no OLED version of either: both use an LCD screen.</p>\n<h2>Specs side by side</h2>\n<table><thead><tr><th>Spec</th><th>ROG Ally (Z1 Extreme)</th><th>ROG Ally X</th></tr></thead><tbody><tr><td>Chip</td><td>AMD Ryzen Z1 Extreme</td><td>AMD Ryzen Z1 Extreme</td></tr><tr><td>Memory</td><td>16 GB LPDDR5-6400</td><td>24 GB LPDDR5X-7500</td></tr><tr><td>Storage</td><td>512 GB (M.2 2230)</td><td>1 TB (M.2 2280)</td></tr><tr><td>Screen</td><td>7-inch 1080p 120 Hz LCD</td><td>7-inch 1080p 120 Hz LCD</td></tr><tr><td>Battery</td><td>40 Wh</td><td>80 Wh</td></tr><tr><td>USB</td><td>1x USB-C + XG Mobile port</td><td>2x USB-C (one USB4)</td></tr><tr><td>Weight</td><td>608 g</td><td>About 678 g</td></tr><tr><td>Launch price</td><td>$699.99</td><td>$799.99</td></tr></tbody></table>\n<h2>The differences that matter</h2>\n<ol><li><strong>Battery:</strong> the Ally X has twice the battery (80 Wh against 40 Wh). This is the biggest reason to buy it: reviewers got far longer play time in the same games.</li><li><strong>Memory:</strong> 24 GB of faster memory helps, because the graphics part of the chip shares system memory. Some games run a little smoother on the Ally X.</li><li><strong>Storage:</strong> 1 TB in a standard full-size M.2 slot, easy to upgrade.</li><li><strong>Ports:</strong> two USB-C ports, so you can charge and use a dock or controller at the same time.</li><li><strong>Weight:</strong> the Ally X is heavier (about 678 g against 608 g), but reviewers found the new grips more comfortable.</li></ol>\n<p>Performance with the same power setting is close, because the chip is the same. Do not expect big FPS gains from the Ally X; expect longer sessions.</p>\n<h2>What about the ROG Xbox Ally?</h2>\n<p>In October 2025 ASUS and Microsoft released the ROG Xbox Ally and ROG Xbox Ally X, with newer AMD Ryzen Z2 chips and an Xbox-style full-screen mode. They cost more; see our <a href=\"/blogs/best-gaming-handheld-2026-performance-our-top-picks/\">best gaming handheld 2026</a> picks if you are open to newer models.</p>\n<h2>Which one should you buy?</h2>\n<ul><li><strong>Long sessions away from a charger:</strong> ROG Ally X.</li><li><strong>Lowest price for Windows handheld gaming:</strong> the original ROG Ally, especially on sale.</li><li><strong>Plays mostly near a charger or docked:</strong> the original ROG Ally is enough.</li></ul>\n<p>New to handhelds? Start with <a href=\"/blogs/how-choose-gaming-handheld-a-simple-guide-for-gamers/\">how to choose a gaming handheld</a> and <a href=\"/blogs/gaming-handheld-specs-explained-what-really-matters/\">gaming handheld specs explained</a>. Check a game against these specs with our <a href=\"/what-games-can-my-pc-run/\">Can I run it checker</a>.</p>\n<h2>FAQ</h2>\n<h3>Is the ROG Ally X faster than the ROG Ally Z1 Extreme?</h3>\n<p>Only a little. Both use the same chip; the Ally X's extra and faster memory helps some games, but the main gain is battery life.</p>\n<h3>Does the ROG Ally X have an OLED screen?</h3>\n<p>No. Both the ROG Ally and the ROG Ally X use a 7-inch 1080p 120 Hz LCD.</p>\n<h3>How much bigger is the ROG Ally X battery?</h3>\n<p>Twice as big: 80 Wh against 40 Wh on the original ROG Ally.</p>\n<h3>Can I upgrade the storage?</h3>\n<p>Yes on both. The Ally X takes a standard M.2 2280 drive; the original takes the smaller M.2 2230.</p>\n<h2>Sources</h2>\n<ul><li>ASUS ROG: ROG Ally vs ROG Ally X comparison article and spec pages</li><li>Digital Trends: ROG Ally vs ROG Ally X</li><li>ASUS ROG: ROG Ally vs ROG Xbox Ally and ROG Xbox Ally X</li></ul>\n<p><em>Updated 25 December 2026: removed the \"ROG Ally Z1 Extreme OLED\" (no such model), corrected the battery (80 Wh, not 8000 mAh), memory and storage, and removed the old store boxes.</em></p>\n<p>## Technical work</p>\n<ul><li>One deploy: blog-render.php (hide old \"Want to buy?\" boxes), blog-engine-lib.php (empty-post bug), llms-lib.php (/news/ links), and a script for Parts B to F (dry run, --apply, --undo; old texts kept).</li><li>Schema: BlogPosting, Breadcrumb and FAQPage on the three posts; WebPage, Breadcrumb and FAQPage on the two comparisons.</li><li>Sitemap dates move to today, the pages go into llms.txt \"Recently updated (facts checked)\" and to the top of the indexing queue.</li><li>All internal links above checked before deploy (status 200).</li></ul>"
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

echo 'Run On Console - content batch 4 (Deploy 240)' . ($apply ? '' : ' (dry run)') . "\n";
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
