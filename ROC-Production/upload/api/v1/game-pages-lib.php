<?php
/**
 * Run On Console — one "Can I run it?" page per PC game (Deploy 65).
 *
 *   /can-i-run/                 every game, most popular first, then A to Z   (game-render.php)
 *   /can-i-run/{slug}/          one game: official requirements, a quick check, the cards and
 *                               processors that run it, upgrade picks, FAQ    (game-render.php?slug=...)
 *   /sitemaps/games-sitemap.xml                                                (game-render.php?sitemap=1)
 *
 * The games are the checker's Steam list (roc-steam-games.json, official Steam requirements, written by
 * scripts/fetch-steam-games.mjs). Scores use the same scale as /compatibility/ and ROC (agent-lib.php).
 * Software on Steam (Blender, Godot, benchmark tools ...) and titles without Latin letters are left out.
 */
if (defined('ROC_GAME_PAGES_LIB')) return;
define('ROC_GAME_PAGES_LIB', 1);
require_once __DIR__ . '/agent-lib.php';
require_once __DIR__ . '/steam-req-lib.php';

/**
 * Deploy 248: the game's processor, graphics card and RAM are all known (Steam gives them, by name or in words we
 * estimate). Only these games are in lists that compare or score games: without a graphics card, the card pages,
 * comparisons, "how heavy", similar games, the report and the tools. The others keep their page, which says what is
 * not announced.
 */
function rocGpRated(array $g): bool { return count(rocSrKnown((array)($g['req'] ?? []))) === 3; }

/** Adult games added before steam-update-lib.php skipped Steam's adult content descriptors (Deploy 143). */
const ROC_GP_ADULT = '/hentai|genital|waifu|nsfw|porn|erotic|\bsex(y|ual)?\b|\bnude\b|uncensored|\bstrip\b/i';
const ROC_GP_SOFTWARE = '/Utilities|Design & Illustration|Animation & Modeling|Video Production|Audio Production|Photo Editing|Software Training|Web Publishing|Game Development|Education/';

/** Graphics cards and processors people own, used for "which card runs it" and the quick check. */
const ROC_GP_GPUS = ['Intel UHD / Iris Xe (integrated)', 'GeForce GT 1030', 'GeForce GTX 750 Ti', 'GeForce GTX 960', 'GeForce GTX 1050 Ti',
    'Radeon RX 570', 'GeForce GTX 1650', 'GeForce GTX 1060 6GB', 'Radeon RX 580', 'GeForce RTX 3050', 'GeForce GTX 1660 Super',
    'GeForce GTX 1070', 'GeForce GTX 1080', 'GeForce RTX 2060', 'Radeon RX 5600 XT', 'Radeon RX 6600', 'Intel Arc A750',
    'GeForce RTX 3060', 'GeForce RTX 4060', 'Radeon RX 7600', 'Intel Arc B580', 'GeForce RTX 3070', 'Radeon RX 6700 XT',
    'GeForce RTX 5060', 'GeForce RTX 4070', 'Radeon RX 7800 XT', 'GeForce RTX 5070', 'GeForce RTX 3090', 'Radeon RX 9070 XT',
    'GeForce RTX 4080', 'GeForce RTX 5080', 'GeForce RTX 4090'];
const ROC_GP_CPUS = ['Intel Core 2 Quad Q6600', 'AMD FX-8350', 'Intel Core i3-6100', 'Intel Core i5-4460', 'AMD Ryzen 5 1600',
    'Intel Core i3-10100', 'AMD Ryzen 5 2600', 'Intel Core i5-8400', 'AMD Ryzen 5 3600', 'Intel Core i7-8700', 'Intel Core i5-10400',
    'AMD Ryzen 5 5600', 'Intel Core i5-12400', 'AMD Ryzen 7 3700X', 'Intel Core i7-10700', 'AMD Ryzen 5 7600', 'AMD Ryzen 7 5800X',
    'Intel Core i7-12700', 'Intel Core i9-12900K', 'AMD Ryzen 7 7800X3D'];

/** Parts of the lists above that are still sold new, for upgrade advice. */
const ROC_GP_IN_SHOPS = ['GeForce RTX 3050', 'GeForce RTX 3060', 'GeForce RTX 4060', 'GeForce RTX 5060', 'GeForce RTX 4070', 'GeForce RTX 5070',
    'GeForce RTX 5080', 'Radeon RX 6600', 'Radeon RX 7600', 'Radeon RX 6700 XT', 'Radeon RX 7800 XT', 'Radeon RX 9070 XT', 'Intel Arc B580',
    'Intel Core i3-10100', 'AMD Ryzen 5 5600', 'Intel Core i5-12400', 'AMD Ryzen 5 7600', 'AMD Ryzen 7 5800X', 'Intel Core i7-12700',
    'Intel Core i9-12900K', 'AMD Ryzen 7 7800X3D'];

/** "Baldur's Gate 3" -> "baldurs-gate-3", "Sid Meier’s Civilization® VI" -> "sid-meiers-civilization-vi". */
function rocGpSlug(string $t): string {
    $t = str_replace(['™', '®', '©', "'", '’', '‘', '`'], '', $t);
    // é -> e, ö -> o (the same as the checker page's JavaScript). Not iconv: on the server it turns them into "?".
    if (class_exists('Normalizer')) { $n = \Normalizer::normalize($t, \Normalizer::FORM_KD); if (is_string($n)) $t = (string)preg_replace('/\p{Mn}+/u', '', $n); }
    else $t = strtr($t, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c', 'ý' => 'y', 'É' => 'E', 'Ö' => 'O', 'Ü' => 'U', 'Ä' => 'A']);
    $t = str_replace(["'", '"', '`', '^', '~'], '', strtolower($t));
    $t = str_replace('&', ' and ', $t);
    return trim((string)preg_replace('/[^a-z0-9]+/', '-', $t), '-');
}

/** The game's name as shown on the page (no ™ ® ©). */
function rocGpName(string $t): string {
    return trim((string)preg_replace('/\s+/u', ' ', str_replace(['™', '®', '©'], '', $t)));
}

/** Deploy 200: the games that are not on Steam, with the requirements of their own publisher (roc-own-games.json). */
const ROC_GP_OWN_FROM = 2000000000;   // their ids start here; Steam's are far lower
function rocGpOwnGames(string $root): array {
    return array_values((array)(json_decode((string)@file_get_contents($root . '/roc-own-games.json'), true)['games'] ?? []));
}

/**
 * Deploy 209: the finished list is kept in ~/roc-cms-cache/games-index.ser. With 12,000 games every page that was not
 * cached read the whole JSON and worked out every slug and score again (most of the page's time), and the hosting
 * account ran out of processor time. The copy counts only for exactly these files; any change makes a new one.
 */
function rocGpIndexFile(string $root): string { return dirname($root) . '/roc-cms-cache/games-index.ser'; }
function rocGpIndexKey(string $root): string {
    clearstatcache();
    $k = [PHP_VERSION];
    foreach (['/roc-steam-games.json', '/roc-own-games.json', '/api/v1/game-pages-lib.php', '/api/v1/agent-lib.php'] as $f) $k[] = (int)@filemtime($root . $f) . ':' . (int)@filesize($root . $f);
    return md5(implode('|', $k));
}
function rocGpIndexRead(string $root): ?array {
    $raw = @file_get_contents(rocGpIndexFile($root));
    if (!is_string($raw) || strlen($raw) < 100 || substr($raw, 0, 32) !== rocGpIndexKey($root)) return null;
    $a = @unserialize(substr($raw, 32), ['allowed_classes' => false]);
    return is_array($a) && $a ? $a : null;
}
function rocGpIndexSave(string $root, array $all): void {
    if (!$all) return;
    $f = rocGpIndexFile($root);
    if (!is_dir(dirname($f)) && !@mkdir(dirname($f), 0700, true)) return;
    $tmp = $f . '.' . getmypid();
    $raw = rocGpIndexKey($root) . serialize($all);
    if (@file_put_contents($tmp, $raw) === strlen($raw)) @rename($tmp, $f); else @unlink($tmp);   // a full disk never leaves half a file
}

/** Every game with a page: [slug => game], most popular first; 'updated' is the data date. */
function rocGpAll(string $root): array {
    static $all = null;
    if ($all !== null) return $all;
    $all = rocGpIndexRead($root);
    if ($all !== null) {
        foreach ((array)($GLOBALS['ROC_GP_HIDDEN'] ?? []) as $h) unset($all[$h]);
        return $all;
    }
    $all = [];
    $d = json_decode((string)@file_get_contents($root . '/roc-steam-games.json'), true);
    $seen = [];
    // Deploy 200: big games that are not on Steam (Fortnite, Minecraft, VALORANT, Roblox, League of Legends), first in the list.
    if (!empty($d['games'])) {
        // Deploy 214: one of ours that is on Steam now (Stellar Blade, Throne and Liberty, Black Desert) had two pages; Steam's stays.
        $onSteam = [];
        foreach ($d['games'] as $x) if (!empty($x['req']) && !empty($x['min'])) $onSteam[rocGpSlug((string)($x['t'] ?? ''))] = 1;
        $d['games'] = array_merge(array_filter(rocGpOwnGames($root), function ($x) use ($onSteam) { return !isset($onSteam[rocGpSlug((string)$x['t'])]); }), $d['games']);
    }
    foreach ((array)($d['games'] ?? []) as $g) {
        $id = (int)($g['appid'] ?? 0);
        if ($id <= 0 || isset($seen[$id]) || empty($g['req']) || empty($g['min'])) continue;
        if (preg_match(ROC_GP_SOFTWARE, (string)($g['g'] ?? '')) || preg_match('/benchmark tool/i', (string)$g['t'])) continue;
        if (preg_match(ROC_GP_ADULT, (string)$g['t'])) continue;   // Deploy 143: no adult titles next to Amazon links and ads
        $slug = rocGpSlug((string)$g['t']);
        if (!preg_match('/[a-z]/', $slug) || strlen($slug) < 2) continue;   // only non-Latin letters
        $first = $slug;
        if (isset($all[$slug])) $slug .= '-' . $id;
        $seen[$id] = 1;
        $g['slug'] = $slug;
        $g['name'] = rocGpName((string)$g['t']);
        $g['rank'] = count($all) + 1;
        $g = rocGameFix($g);   // Deploy 155: recommended never below the minimum; "nr" = Steam lists only the minimum (agent-lib.php)
        // Two Steam games with one name (DOOM 3 and its re-release): both names get their Steam year,
        // so the pages do not share a title.
        if ($slug !== $first && !empty($g['y']) && !empty($all[$first]['y']) && (int)$g['y'] !== (int)$all[$first]['y']) {
            if (strpos($all[$first]['name'], ' (') === false) $all[$first]['name'] .= ' (' . (int)$all[$first]['y'] . ')';
            $g['name'] .= ' (' . (int)$g['y'] . ')';
        }
        $all[$slug] = $g;
    }
    rocGpIndexSave($root, $all);
    // Games hidden in CMS > Games (Deploy 85): no page, not in the lists, the sitemap or "similar games".
    foreach ((array)($GLOBALS['ROC_GP_HIDDEN'] ?? []) as $h) unset($all[$h]);
    return $all;
}

/**
 * Deploy 161: the date of one game's page for the sitemap. All 2,370 pages carried the date of the list's file, so one
 * new game marked every page as changed. Now: the last real change of the page template (ROC_GP_PAGES_CHANGED, moved by
 * hand when a deploy changes what the game pages say), the day the game joined, or its own edit in the CMS.
 */
const ROC_GP_PAGES_CHANGED = '2026-12-27';   // Deploy 246: answer and requirements first, no unrelated blocks, fewer template questions (Deploy 196: sizes in the titles (Deploy 162: best graphics cards on every game page)
/** Deploy 196: the games whose title says the size (every second Steam number; they all end in 0). */
function rocGpSizeTitle(array $g): bool { return intdiv((int)($g['appid'] ?? 0), 10) % 2 === 1; }
function rocGpPageTime(array $g, array $edit = []): int {
    return max((int)strtotime(ROC_GP_PAGES_CHANGED . ' 12:00 UTC'), (int)($g['added'] ?? 0), (int)($edit['t'] ?? 0));
}

function rocGpUpdated(string $root): int {
    $t = 0;
    if (preg_match('/"updated"\s*:\s*"([^"]+)"/', (string)@file_get_contents($root . '/roc-steam-games.json', false, null, 0, 600), $m)) $t = (int)strtotime($m[1]);
    return $t ?: (int)@filemtime($root . '/roc-steam-games.json');
}

function rocGpPath(array $g): string { return '/can-i-run/' . $g['slug'] . '/'; }

/**
 * Deploy 251: a game name in capitals, written for a page title ("ELDEN RING" -> "Elden Ring", "STAR WARS Jedi: Survivor" ->
 * "Star Wars Jedi: Survivor"). Short forms (GTA, PUBG, EA, VR), Roman numerals and words with digits stay as they are.
 */
/**
 * Deploy 251 (audit of 1 January 2027): about how wide a title is in Google's results (Arial, 20 px), in pixels.
 * Screaming Frog and Google cut titles at about 580 px; capitals and "m"/"w" are wide, "i", "l" and "t" narrow.
 */
function rocGpTitlePx(string $t): float {
    static $w = null;
    if ($w === null) {
        $w = [];
        foreach (str_split('abdeghnopqu0123456789?$_') as $c) $w[$c] = 11.1;
        foreach (str_split('cksvxyzJ') as $c) $w[$c] = 10.0;
        foreach (str_split('ijl\'|.,:;!') as $c) $w[$c] = 4.5;
        foreach (str_split('ftI ') as $c) $w[$c] = 5.6;
        foreach (str_split('r()-[]') as $c) $w[$c] = 6.7;
        foreach (str_split('mM') as $c) $w[$c] = 16.7;
        foreach (str_split('wW') as $c) $w[$c] = $c === 'w' ? 14.4 : 18.9;
        foreach (str_split('ABEKPSVXY&') as $c) $w[$c] = 13.3;
        foreach (str_split('CDHNRUw') as $c) $w[$c] = 14.4;
        foreach (str_split('GOQ') as $c) $w[$c] = 15.6;
        foreach (str_split('FTZ') as $c) $w[$c] = 12.2;
        $w['L'] = 11.1;
    }
    $px = 0.0;
    foreach (preg_split('//u', $t, -1, PREG_SPLIT_NO_EMPTY) as $c) $px += $w[$c] ?? 11.1;
    return $px;
}

function rocGpCapsFix(string $name): string {
    static $keep = ['GTA', 'PUBG', 'XCOM', 'LEGO', 'NASCAR', 'FIFA', 'WWII', 'WWE', 'UFC', 'NBA', 'NFL', 'NHL', 'MLB', 'PGA', 'EA', 'FC', 'VR', 'AI',
        'RPG', 'FPS', 'MMO', 'MMORPG', 'DLC', 'HD', 'PC', 'USA', 'UK', 'SNK', 'DCS', 'UFO', 'TV', 'DJ', 'ID', 'OK', 'ROC', 'NCAA', 'WRC', 'MX', 'GT', 'RC', 'BMX'];
    $allCaps = !preg_match('/[a-z]/', $name);
    $i = 0;
    return (string)preg_replace_callback("/\\b[A-Z][A-Z']*\\b/", function ($m) use ($keep, $allCaps, &$i) {
        $w = $m[0]; $first = $i++ === 0;
        if (in_array($w, $keep, true) || preg_match('/^[IVXLC]+$/', $w)) return $w;   // short forms, Roman numerals
        if (strlen($w) < ($allCaps ? 2 : 4)) return $w;   // in a mixed name only long capital words change
        $low = strtolower($w);
        if ($allCaps && !$first && in_array($low, ['of', 'the', 'and', 'in', 'on', 'to', 'for', 'a', 'an', 'at', 'by', 'or'], true)) return $low;
        return ucfirst($low);
    }, $name);
}
/**
 * Deploy 146 (programmatic SEO, owner 2026-10-29: 721 of 2,844 pages indexed): a game page with nothing of its own,
 * where Steam names neither a graphics card nor a processor (both estimated) and few people look for it (outside
 * the 800 most popular), is noindex and left out of the sitemap, so Google spends its visits on the pages that
 * answer something. The page stays open and linked. Owner's own text in CMS > Games makes it indexable again.
 */
function rocGpThin(array $g, array $edit = []): bool {
    if (trim((string)($edit['text'] ?? '')) !== '') return false;
    // Deploy 212: after the search drop of 13 December only the games people look for may be in Google
    // (games-index.json: clicks or 50+ impressions in Search Console, or 20,000+ Steam reviews). New games start hidden.
    static $ok = null;
    if ($ok === null) {
        $d = json_decode((string)@file_get_contents(__DIR__ . '/games-index.json'), true);
        $ok = !empty($d['slugs']) ? array_flip((array)$d['slugs']) : false;
    }
    // Deploy 174: an upcoming game is wanted before launch. Deploy 251 (audit of 1 January 2027): but not while Steam
    // has not named its processor, graphics card and RAM: that page mostly says "not announced yet" (Sumalia, Judas,
    // Metro 2039, BioShock 4029400 had 350 to 500 words). It comes back by itself once Steam lists all three, and a game
    // people already look for (games-index.json) or our own game stays in Google.
    if (!empty($g['soon'])) {
        if (!function_exists('rocSrKnown') || count(rocSrKnown((array)($g['req'] ?? []))) >= 3) return false;
        return empty($g['own']) && !($ok && isset($ok[(string)($g['slug'] ?? '')]));
    }
    if ($ok) return empty($g['own']) && !isset($ok[(string)($g['slug'] ?? '')]);
    $est = (array)($g['req']['min']['est'] ?? []);
    return !empty($est['gpu']) && !empty($est['cpu']) && (int)($g['rank'] ?? 0) > 800;
}

/**
 * Deploy 246: our own test of a game (CMS > Games > Edit, game_edits[slug]['test']): the hardware, settings, resolution,
 * average FPS, test date and screenshots. A test counts only with hardware, FPS and date filled in.
 */
function rocGpTestFilled(array $t): bool {
    return trim((string)($t['hw'] ?? '')) !== '' && (int)($t['fps'] ?? 0) > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($t['date'] ?? ''));
}

/** The "Our test" section of a game page; '' when there is no test. */
function rocGpTestHtml(array $t, string $name): string {
    $shots = array_values(array_filter((array)($t['shots'] ?? []), function ($u) { return is_string($u) && preg_match('#^/uploads/[A-Za-z0-9/_.-]+\.(?:jpe?g|png|webp)$#i', $u); }));
    if (!rocGpTestFilled($t)) return '';
    $row = function (string $k, string $v) { return trim($v) !== '' ? '<tr><th>' . rocH($k) . '</th><td>' . rocH($v) . '</td></tr>' : ''; };
    $h = '<section class="gp-card" id="our-test"><h2>Our test: ' . rocH($name) . '</h2>'
       . '<div class="gp-wrap"><table class="gp-table"><tbody>'
       . $row('PC used', (string)$t['hw']) . $row('Settings', (string)($t['settings'] ?? '')) . $row('Resolution', (string)($t['res'] ?? ''))
       . $row('Average FPS', (string)(int)$t['fps']) . $row('Tested on', gmdate('j F Y', (int)strtotime((string)$t['date'] . ' 12:00 UTC')))
       . '</tbody></table></div>';
    if ($shots) {
        $h .= '<div class="gp-shots" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:.6rem;margin-top:.8rem">';
        foreach (array_slice($shots, 0, 6) as $i => $u) $h .= '<a href="' . rocH($u) . '" target="_blank" rel="noopener"><img src="' . rocH($u) . '" alt="' . rocH($name . ' on our test PC, screenshot ' . ($i + 1)) . '" width="640" height="360" loading="lazy" style="width:100%;height:auto;aspect-ratio:16/9;object-fit:cover;border-radius:.6rem"></a>';
        $h .= '</div>';
    }
    return $h . '<p class="gp-src" style="margin-top:.6rem">Played and measured by Run On Console on the PC above. Frame rates change with drivers, patches and settings.</p></section>';
}

/** Deploy 246: the official minimum and recommended requirements are both there, with a named graphics card and processor. */
function rocGpReqComplete(array $g): bool {
    if (!empty($g['req']['nr']) || empty($g['req']['min']) || empty($g['req']['rec'])) return false;
    foreach (['min', 'rec'] as $k) {
        $r = (array)$g['req'][$k];
        if (empty($r['gpu']) || empty($r['cpu']) || !empty($r['est']['gpu']) || !empty($r['est']['cpu'])) return false;
    }
    return true;
}

/** Share of all games (0-100) whose recommended graphics card is lighter than this game's; by genre too. */
function rocGpHeavierThan(array $g, array $games): array {
    static $all = null, $byGenre = [];
    $score = function ($x) { return (float)(($x['req']['rec']['gpu'] ?? null) ?: ($x['req']['min']['gpu'] ?? 0)); };
    if (!rocGpRated($g)) return ['all' => null, 'all_n' => 0, 'genre' => null, 'genre_name' => '', 'genre_n' => 0];   // Deploy 248
    if ($all === null) {
        $all = [];
        foreach ($games as $x) {
            if (!rocGpRated($x)) continue;   // Deploy 248: a game without requirements is not "the lightest"
            $s = $score($x); $all[] = $s;
            foreach (array_slice(array_filter(array_map('trim', explode(',', (string)($x['g'] ?? '')))), 0, 1) as $gn) $byGenre[$gn][] = $s;
        }
    }
    $mine = $score($g);
    // [heavier than, lighter than] in %, or null for fewer than 20 games.
    $pct = function (array $list) use ($mine) { if (count($list) < 20) return null; $lo = 0; $hi = 0; foreach ($list as $s) { if ($s < $mine) $lo++; elseif ($s > $mine) $hi++; }
        return [(int)round(100 * $lo / count($list)), (int)round(100 * $hi / count($list))]; };
    $gn = trim((string)(explode(',', (string)($g['g'] ?? ''))[0] ?? ''));
    return ['all' => $pct($all), 'all_n' => count($all), 'genre' => $gn !== '' && isset($byGenre[$gn]) ? $pct($byGenre[$gn]) : null, 'genre_name' => $gn, 'genre_n' => $gn !== '' ? count($byGenre[$gn] ?? []) : 0];
}

/** The list of games that run on integrated graphics (game-render.php, Deploy 135); no game uses this slug. */
const ROC_GP_NOGPU = '/can-i-run/without-graphics-card/';

/**
 * "What games can a <card> run?" pages (Deploy 136): one per speed class of the checker, named after the card people
 * search most; the cards of the same class (the same score, so the same list) are named on it and link to it, so
 * Google never sees two pages with the same list. Slugs end in "-games"; no game uses one.
 */
const ROC_GP_CARD_PAGES = ['GeForce GT 1030' => [], 'GeForce GTX 750 Ti' => [], 'GeForce GTX 1050 Ti' => ['GeForce GTX 960'], 'Radeon RX 570' => [],
    'GeForce GTX 1650' => ['GeForce RTX 2050'],   // Deploy 241: the GTX 1060 6GB, RX 580 and RTX 3050 are faster (TechPowerUp)
    'GeForce GTX 1660 Super' => ['GeForce GTX 1070', 'GeForce RTX 3050'], 'GeForce RTX 2060' => ['GeForce GTX 1080', 'Radeon RX 5600 XT'],
    'Radeon RX 6600' => ['Intel Arc A750'], 'GeForce RTX 3060' => ['Radeon RX 7600']];
/** Deploy 241: checked facts for each card page (TechPowerUp GPU database; launch prices are the makers' US prices). */
const ROC_GP_CARD_FACTS = [
    'GeForce GT 1030' => ['NVIDIA', 'May 2017', '$79', '2 GB', '30 W', 'It suits light esports games and older games at 720p to 1080p on low settings.'],
    'GeForce GTX 750 Ti' => ['NVIDIA', 'February 2014', '$149', '2 GB', '60 W', 'It is an old card now: older and light games run, usually on low settings.'],
    'GeForce GTX 1050 Ti' => ['NVIDIA', 'October 2016', '$139', '4 GB', '75 W', 'It suits esports and older games at 1080p; newer big games need low settings.'],
    'Radeon RX 570' => ['AMD', 'April 2017', '$169', '4 or 8 GB', '150 W', 'It runs older and lighter games well at 1080p; the 8 GB model copes better with new games.'],
    'GeForce GTX 1650' => ['NVIDIA', 'April 2019', '$149', '4 GB', '75 W', 'It suits esports and older games at 1080p; newer big games need low or medium settings, and 4 GB of memory is the main limit.'],
    'GeForce GTX 1660 Super' => ['NVIDIA', 'October 2019', '$229', '6 GB', '125 W', 'It plays most games up to about 2022 at 1080p on medium to high settings.'],
    'GeForce RTX 2060' => ['NVIDIA', 'January 2019', '$349', '6 GB', '160 W', 'A 12 GB model followed in December 2021. It plays most games at 1080p on high settings and supports ray tracing and DLSS.'],
    'Radeon RX 6600' => ['AMD', 'October 2021', '$329', '8 GB', '132 W', 'It plays most games at 1080p on high settings.'],
    'GeForce RTX 3060' => ['NVIDIA', 'February 2021', '$329', '12 GB', '170 W', 'An 8 GB model followed in 2022. It plays most games at 1080p on high settings, many at 1440p, and supports ray tracing and DLSS.'],
];
/** "GTX 1650", "RX 580", "Arc A750". */
function rocGpCardShort(string $name): string { return (string)preg_replace('/^(?:GeForce|Radeon|Intel)\s+/', '', $name); }
function rocGpCardSlug(string $name): string { return trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(rocGpCardShort($name))), '-') . '-games'; }
/** The page of a card (its own or its class's), or null. */
function rocGpCardPath(string $name): ?string {
    if (strpos($name, 'integrated') !== false) return ROC_GP_NOGPU;
    foreach (ROC_GP_CARD_PAGES as $main => $same) if ($name === $main || in_array($name, $same, true)) return '/can-i-run/' . rocGpCardSlug($main) . '/';
    return null;
}
/** The main card of a "-games" slug, or null. */
function rocGpCardBySlug(string $slug): ?string {
    foreach (array_keys(ROC_GP_CARD_PAGES) as $main) if (rocGpCardSlug($main) === $slug) return $main;
    return null;
}

/** The page of a Steam app id, or null. */
function rocGpByAppid(string $root, int $appid): ?array {
    foreach (rocGpAll($root) as $g) if ((int)$g['appid'] === $appid) return $g;
    return null;
}

/** [name => score] for the reference graphics cards or processors, weakest first. */
function rocGpRefs(string $kind): array {
    static $c = [];
    if (isset($c[$kind])) return $c[$kind];
    $out = [];
    foreach ($kind === 'gpu' ? ROC_GP_GPUS : ROC_GP_CPUS as $n) {
        $s = $kind === 'gpu' ? rocAgentGpuScore($n) : rocAgentCpuScore($n);
        if ($s !== null) $out[$n] = $s;
    }
    asort($out);
    return $c[$kind] = $out;
}

/** The weakest reference parts that reach $need (up to $n, at most one per brand while possible). */
function rocGpPartsFor(string $kind, ?float $need, int $n = 3, bool $inShops = false): array {
    if (!$need) return [];
    $ok = array_filter(rocGpRefs($kind), function ($s) use ($need) { return $s >= $need; });
    // Upgrades: only parts still sold new (not a GTX 1080 or a Core i7-8700).
    if ($inShops) $ok = array_intersect_key($ok, array_flip(ROC_GP_IN_SHOPS));
    // The weakest of each big brand first (NVIDIA and AMD cards, Intel and AMD processors), then the next weakest;
    // a brand only when its weakest part is near the need (not an RX 570 for a game that runs on integrated graphics).
    $pick = [];
    $low = $ok ? min($ok) : 0;
    foreach ($kind === 'gpu' ? ['GeForce', 'Radeon'] : ['Intel', 'AMD'] as $b)
        foreach ($ok as $name => $s) if (strpos($name, $b) === 0) { if ($s <= $low + 1) $pick[] = $name; break; }
    foreach ($ok as $name => $s) if (!in_array($name, $pick, true) && count($pick) < $n) $pick[] = $name;
    $order = array_keys($ok);
    usort($pick, function ($a, $b) use ($order) { return array_search($a, $order, true) <=> array_search($b, $order, true); });
    return array_slice($pick, 0, $n);
}

/** How heavy the game is, from the recommended graphics card score. */
function rocGpWeight(array $g): array {
    if (!rocGpRated($g)) return ['', ''];   // Deploy 248: not known before the requirements are
    $r = (float)(($g['req']['rec']['gpu'] ?? null) ?: ($g['req']['min']['gpu'] ?? 0));
    if ($r <= 2) return ['very light', 'It even runs on integrated graphics, so most laptops and office PCs can play it.'];
    if ($r <= 3.5) return ['light', 'An entry-level graphics card from the last ten years is enough for good settings.'];
    if ($r <= 5) return ['medium', 'A mid-range graphics card such as a GTX 1650 or RX 580 class card plays it well.'];
    if ($r <= 7) return ['demanding', 'For high settings it wants a modern mid-range graphics card (RTX 2060 or RTX 3060 class).'];
    return ['very demanding', 'This is one of the heaviest PC games: high settings need a fast, recent graphics card.'];
}

/** Similar games: same main genre, closest in how heavy they are, popular ones first. */
function rocGpSimilar(string $root, array $g, int $n = 8): array {
    $genre = trim(explode(',', (string)($g['g'] ?? ''))[0] ?? '');
    $w = (float)($g['req']['rec']['gpu'] ?? $g['req']['min']['gpu'] ?? 0);
    $rated = rocGpRated($g);
    $c = [];
    foreach (rocGpAll($root) as $x) {
        if ($x['slug'] === $g['slug'] || rocGpThin($x, (array)($GLOBALS['EDITS'][$x['slug']] ?? [])) || !rocGpRated($x)) continue;   // Deploy 214: only games that are in Google; Deploy 248: with requirements
        $xg = array_map('trim', explode(',', (string)($x['g'] ?? '')));
        // Deploy 248: a game without requirements: the same genre and popular, not "as light as" (its weight is not known).
        $score = ($genre !== '' && in_array($genre, $xg, true) ? 0 : 5) + ($rated ? abs((float)($x['req']['rec']['gpu'] ?? $x['req']['min']['gpu'] ?? 0) - $w) : 0) + $x['rank'] / 400;
        $c[] = [$score, $x];
    }
    usort($c, function ($a, $b) { return $a[0] <=> $b[0]; });
    return array_map(function ($p) { return $p[1]; }, array_slice($c, 0, $n));
}

/** Deploy 214: the first $cap games of a list (most popular first), those that are in Google before the others. $pick gives the game of a row. */
function rocGpTop(array $xs, int $cap, callable $pick): array {
    // Deploy 251 (audit of 1 January 2027): only pages that are in Google. The list used to be filled up with noindex
    // pages, so a graphics card page carried about 1,000 links and 69% of them went to pages Google is told to skip.
    // The rest of a list still comes with "Show all" or the search (rocGpListJs).
    $a = [];
    foreach ($xs as $x) {
        $g = $pick($x);
        if (!rocGpThin($g, (array)($GLOBALS['EDITS'][$g['slug']] ?? []))) { $a[] = $x; if (count($a) >= $cap) break; }
    }
    return $a;
}

/** Deploy 214: the full lists (?list=1) that a long list page asks for when someone searches or presses "Show all". */
function rocGpListJson(array $lists): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=3600, s-maxage=86400');
    header('X-Robots-Tag: noindex');
    echo json_encode($lists, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Deploy 214: the search box and the "Show all" buttons of those pages. */
function rocGpListJs(string $path): string {
    return "<script>(function(){var q=document.getElementById('gp-q'),none=document.getElementById('gp-none'),boxes=document.querySelectorAll('[data-list]'),btns=document.querySelectorAll('[data-all]'),state=0;"
        . "function load(then){if(state===2)return then();if(state===1)return;state=1;for(var i=0;i<btns.length;i++)btns[i].disabled=true;"
        . "fetch('" . $path . "?list=1').then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(d){for(var i=0;i<boxes.length;i++){var h=d[boxes[i].getAttribute('data-list')];if(h)boxes[i].innerHTML=h;}"
        . "for(i=0;i<btns.length;i++)btns[i].parentNode.style.display='none';state=2;then();}).catch(function(){state=0;for(var i=0;i<btns.length;i++)btns[i].disabled=false;});}"
        . "function find(){var v=q.value.trim().toLowerCase(),hit=0,items=document.querySelectorAll('[data-list] li[data-n]');for(var i=0;i<items.length;i++){var ok=!v||items[i].getAttribute('data-n').indexOf(v)>-1;items[i].style.display=ok?'':'none';if(ok)hit++;}"
        . "none.style.display=v&&!hit&&state===2?'':'none';}"
        . "for(var i=0;i<btns.length;i++)btns[i].addEventListener('click',function(){load(find)});"
        . "if(q)q.addEventListener('input',function(){find();if(q.value.trim())load(find);});})();</script>";
}

/** Deploy 214: the "Show all N games" button under a shortened list ('' when the list is complete). */
function rocGpMoreBtn(int $shown, int $all): string {
    return $all > $shown ? '<div class="gp-btns"><button type="button" class="gp-btn s" data-all>Show all ' . number_format($all) . ' games</button></div>' : '';
}

/** Published products of a category for the upgrade box (graphics cards and processors: the weakest that reach $min). */
function rocGpProducts(PDO $pdo, string $cat, ?float $min, int $n = 3): array {
    try {
        $st = $pdo->prepare("SELECT slug, title, image, image_alt, short_desc, best_for, affiliate_amazon FROM products WHERE status = 'published' AND category_slug = ?");
        $st->execute([$cat]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) { return []; }
    foreach ($rows as &$r) $r['_s'] = $cat === 'gpu' ? rocAgentGpuScore((string)$r['title']) : ($cat === 'cpu' ? rocAgentCpuScore((string)$r['title'])
        : ($cat === 'ram' && preg_match('/(\d{1,3})\s*GB/i', (string)$r['title'], $gb) ? (float)$gb[1] : null));   // memory kits: their size in GB
    unset($r);
    if ($min !== null && in_array($cat, ['gpu', 'cpu', 'ram'], true)) {
        $ok = array_values(array_filter($rows, function ($r) use ($min) { return $r['_s'] !== null && $r['_s'] >= $min; }));
        if (!$ok) { $ok = array_values(array_filter($rows, function ($r) { return $r['_s'] !== null; })); usort($ok, function ($a, $b) { return $b['_s'] <=> $a['_s']; }); }
        else usort($ok, function ($a, $b) { return [$a['_s'], $a['title']] <=> [$b['_s'], $b['title']]; });
        $rows = $ok;
    } else {
        usort($rows, function ($a, $b) { return strcmp((string)$a['title'], (string)$b['title']); });
    }
    return array_slice($rows, 0, $n);
}
