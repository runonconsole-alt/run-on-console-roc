<?php
/**
 * Run On Console — new popular Steam games for the "Can I run" pages (Deploy 87).
 *
 *   php cli-steam-update.php            what the monthly update did and what is still in its queue
 *   php cli-steam-update.php --now=N    asks Steam about N candidates now (the scheduler does 6 a run by itself)
 *   php cli-steam-update.php --off | --on   stops / restarts the automatic update
 *   php cli-steam-update.php --refresh      makes this month's list again now, with Steam's most played games (Deploy 171)
 *   php cli-steam-update.php --add=APPID[,APPID]   puts these Steam games first in the queue (asked again even if skipped before)
 *   php cli-steam-update.php --refresh --deep=3     also SteamSpy's most owned games, 1,000 a page (one page a minute, Deploy 172)
 *   php cli-steam-update.php --refresh --deep=10 --from=2000   also games released since 2000 (normally 2013); games skipped before only for their age are asked again (Deploy 203)
 *   php cli-steam-update.php --refresh --top=50   also the Steam store's top sellers (games only), 100 a page, up to 50 pages (Deploy 204)
 *   php cli-steam-update.php --add-file=PATH   puts the Steam app ids in this file (one a line) in the queue; games skipped before stay skipped (Deploy 205)
 *   php cli-steam-update.php --block=APPID[,APPID]   takes these games off the site for good; also every game with a hate or porn title (Deploy 207)
 *   php cli-steam-update.php --images   reads the real Steam picture address of every game (100 a request; Deploy 207)
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$args = array_slice($argv, 1);
echo "Run On Console - new Steam games\n\n";
ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("Database unavailable.\n");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
require_once $ROOT . '/api/v1/steam-update-lib.php';
if (in_array('--off', $args, true) || in_array('--on', $args, true)) {
    rocBlogSet($pdo, 'steam_update_auto', in_array('--on', $args, true) ? 'on' : 'off');
    exit('Automatic Steam update is ' . (in_array('--on', $args, true) ? 'on' : 'off') . ".\n");
}
// Deploy 173: any error is shown (the site's settings hide PHP errors).
set_exception_handler(function ($e) { echo "\nError: " . $e->getMessage() . "\n"; exit(1); });
// Deploy 207: games taken off the site (the owner's list and hate or porn titles).
foreach ($args as $a) if (strpos($a, '--block=') === 0 || $a === '--block') {
    $ids = array_values(array_filter(array_map('intval', explode(',', (string)substr($a, 8)))));
    $block = rocBlogGet($pdo, 'steam_block', []); $block = array_values(array_unique(array_merge(is_array($block) ? array_map('intval', $block) : [], $ids)));
    rocBlogSet($pdo, 'steam_block', $block);
    rocSteamLoadBlock($pdo);
    $file = $ROOT . '/roc-steam-games.json';
    $d = json_decode((string)@file_get_contents($file), true);
    if (!is_array($d) || empty($d['games'])) exit("The games list could not be read. Nothing was changed.\n");
    $gone = [];
    $d['games'] = array_values(array_filter($d['games'], function ($g) use (&$gone) {
        $bad = rocSteamBad((int)($g['appid'] ?? 0), (string)($g['t'] ?? $g['name'] ?? ''));
        if ($bad) $gone[] = (string)($g['t'] ?? $g['name'] ?? $g['appid']);
        return !$bad;
    }));
    if ($gone) {
        $d['updated'] = gmdate('Y-m-d');
        $tmp = $file . '.roc-tmp';
        if (@file_put_contents($tmp, json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false || !@rename($tmp, $file)) exit("Could not save the list.\n");
        @chmod($file, 0644);
    }
    echo count($gone) . ' game(s) taken off the site' . ($gone ? ': ' . implode(', ', $gone) : '') . ".\n";
    echo count($block) . " game(s) on the block list; they never come back.\n\n";
}
// Deploy 207: the real picture address of every game, 100 games a request.
if (in_array('--images', $args, true)) {
    $d = json_decode((string)@file_get_contents($ROOT . '/roc-steam-games.json'), true);
    $ids = [];
    foreach ((array)($d['games'] ?? []) as $g) { $id = (int)($g['appid'] ?? 0); if ($id > 0 && $id < 2000000000) $ids[] = $id; }
    $names = []; $fail = 0;
    foreach (array_chunk($ids, 100) as $n => $chunk) {
        $r = rocSteamImgFetch($chunk);
        if ($r === null) { $fail++; sleep(5); $r = rocSteamImgFetch($chunk); }
        if ($r !== null) $names += $r;
        usleep(1500000);
        if ($n % 10 === 9) { echo '  ' . (($n + 1) * 100) . " games read\n"; try { $pdo->query('SELECT 1'); } catch (\Throwable $e) {} }
    }
    rocSteamImgSave($ROOT, $names);
    foreach (glob(dirname($ROOT) . '/roc-cms-cache/pages/*') ?: [] as $f) if (is_file($f)) @unlink($f);   // the kept copies still show the old addresses
    $new = count(array_filter($names, function ($v) { return $v !== 'header.jpg'; }));
    echo count($names) . ' of ' . count($ids) . " games read; {$new} use a new picture address" . ($fail ? " ({$fail} request(s) retried)" : '') . ".\n\n";
}
// Deploy 171: a new list now, or chosen games first.
// Deploy 203: the first release year kept (normally 2013).
$from = 0;
foreach ($args as $a) if (strpos($a, '--from=') === 0) $from = max(1995, min(2013, (int)substr($a, 7)));
if ($from) { rocBlogSet($pdo, 'steam_update_from', $from); echo "Games released since {$from} are kept now.\n"; }
$add = [];
// Deploy 205: a long list of app ids from a file (the deploy zip brings it), most popular first.
$fileIds = [];
foreach ($args as $a) if (strpos($a, '--add-file=') === 0) {
    $fp = substr($a, 11);
    if (!is_file($fp)) exit("File not found: {$fp}\n");
    $fileIds = array_values(array_filter(array_map('intval', preg_split('/\s+/', (string)file_get_contents($fp)))));
    echo count($fileIds) . " app id(s) read from the file.\n";
}
foreach ($args as $a) if (strpos($a, '--add=') === 0) $add = array_values(array_filter(array_map('intval', explode(',', substr($a, 6)))));
if (in_array('--refresh', $args, true) || $add || $fileIds) {
    $st = rocBlogGet($pdo, 'steam_update', []); $st = is_array($st) ? $st : [];
    $skip = rocBlogGet($pdo, 'steam_skip', []); $skip = is_array($skip) ? array_map('intval', $skip) : [];
    $haveIds = [];
    foreach ((array)(json_decode((string)@file_get_contents($ROOT . '/roc-steam-games.json'), true)['games'] ?? []) as $g) $haveIds[(int)($g['appid'] ?? 0)] = 1;
    $queue = array_map('intval', (array)($st['queue'] ?? []));
    if (in_array('--refresh', $args, true)) {
        $cand = rocSteamCandidates();
        if (!$cand) exit("Steam did not answer. Try again in a few minutes.\n");
        // Deploy 172: --deep=N adds the N first pages of SteamSpy's list of all games (most owned first).
        $deep = 0;
        foreach ($args as $a) if (strpos($a, '--deep=') === 0) $deep = max(0, min(10, (int)substr($a, 7)));
        for ($pg = 0; $pg < $deep; $pg++) {
            // Deploy 173: the database closes a connection left idle for a few minutes (the save then failed
            // silently after the waits), so it is pinged while waiting.
            if ($pg > 0) {
                echo "  waiting a minute for SteamSpy (page " . ($pg + 1) . " of {$deep})...\n";
                for ($s = 1; $s <= 61; $s++) { sleep(1); if ($s % 15 === 0) { try { $pdo->query('SELECT 1'); } catch (\Throwable $e) {} } }
            }
            $all = rocSteamGet('https://steamspy.com/api.php?request=all&page=' . $pg);
            foreach ((array)$all as $a) if (!empty($a['appid'])) $cand[] = (int)$a['appid'];
        }
        // Deploy 204: SteamSpy's full list stops after about 2,300 games, so the Steam store's own top sellers
        // (games only, most sold first) are read too: 100 a page, a second and a half apart.
        $top = 0;
        foreach ($args as $a) if (strpos($a, '--top=') === 0) $top = max(0, min(50, (int)substr($a, 6)));
        for ($pg = 0; $pg < $top; $pg++) {
            $r = rocSteamGet('https://store.steampowered.com/search/results/?query&start=' . ($pg * 100) . '&count=100&filter=topsellers&category1=998&cc=us&l=english&infinite=1');
            if (!preg_match_all('/data-ds-appid="(\d+)"/', (string)($r['results_html'] ?? ''), $mm)) { echo "  Steam top sellers: stopped at page " . ($pg + 1) . "\n"; break; }
            foreach ($mm[1] as $id) $cand[] = (int)$id;
            usleep(1500000);
            if ($pg % 10 === 9) { echo "  Steam top sellers: " . (($pg + 1) * 100) . " read\n"; try { $pdo->query('SELECT 1'); } catch (\Throwable $e) {} }
        }
        $queue = array_merge($cand, $queue);
    }
    $queue = array_merge($add, $queue, $fileIds);   // Deploy 205: the file's games after this month's list
    $skip = array_values(array_diff($skip, $add));
    $skipSet = $from ? [] : array_flip($skip);   // Deploy 203: with --from, skipped games are asked again (most were skipped for their age)
    $queue = array_values(array_unique(array_filter($queue, function ($id) use ($haveIds, $skipSet) { return $id > 0 && !isset($haveIds[$id]) && !isset($skipSet[$id]); })));
    $st['month'] = (new DateTime('now', new DateTimeZone('Asia/Karachi')))->format('Y-m');
    $st['queue'] = $queue; $st['added'] = (array)($st['added'] ?? []); $st['checked'] = (int)($st['checked'] ?? 0); $st['last'] = time();
    rocBlogSet($pdo, 'steam_update', $st);
    rocBlogSet($pdo, 'steam_skip', $skip);
    echo count($queue) . " game(s) in the queue now; the scheduler adds 6 every 10 minutes. Faster: --now=30\n\n";
}
$now = 0;
foreach ($args as $a) if (strpos($a, '--now=') === 0) $now = max(1, min(60, (int)substr($a, 6)));
if ($now) { $r = rocSteamUpdateTick($pdo, $ROOT, $now); echo ($r ?? 'Nothing new.') . "\n\n"; }
$d = json_decode((string)@file_get_contents($ROOT . '/roc-steam-games.json'), true);
$st = rocBlogGet($pdo, 'steam_update', []);
echo '  Games in the list: ' . count((array)($d['games'] ?? [])) . ' (updated ' . ($d['updated'] ?? '?') . ")\n";
echo '  This month (' . ($st['month'] ?? 'not started') . '): ' . count((array)($st['queue'] ?? [])) . ' to check, ' . (int)($st['checked'] ?? 0) . ' checked, ' . count((array)($st['added'] ?? [])) . " added\n";
if (!empty($st['added'])) echo '  Added: ' . implode(', ', array_slice((array)$st['added'], -15)) . "\n";
echo '  Games kept from: ' . (int)rocBlogGet($pdo, 'steam_update_from', ROC_STEAM_FROM_YEAR) . "\n";
echo '  Automatic: ' . ((string)rocBlogGet($pdo, 'steam_update_auto', 'on') === 'off' ? 'off' : 'on (6 a scheduler run, every month)') . "\n";
