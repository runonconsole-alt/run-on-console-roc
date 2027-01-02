<?php
/**
 * Run On Console — audit of 1 January 2027: the server-side fixes (Deploy 251).
 *
 *   php cli-audit-251.php            dry run: shows what would change
 *   php cli-audit-251.php --apply    makes the changes (old .htaccess and old texts kept in ~/roc-audit-251/)
 *   php cli-audit-251.php --undo     puts the old .htaccess and the old texts back
 *
 * 1. .htaccess: /de/ /es/ /pt/ /fr/ /ru/ answer 410 at once. The old language block (Deploy 177) still sent /es/ with a
 *    301 to /es/can-i-run/, which then answered 410: a redirect that ends in an error. Same block as cli-languages-off-246.php.
 * 2. .htaccess: /sitemaps/compare-sitemap.xml is the sitemap of the /compare/ pages (it was only "products-sitemap",
 *    a name from the removed product pages). The old address keeps working; the sitemap index lists the new one.
 * 3. .htaccess: roc-nav.js may stay one hour in browsers and at Cloudflare (it had no cache header at all).
 * 4. Database: 4 news and blog titles that were too short or cut off ("Rockstar union vote fails", "... Marvel's B…")
 *    and 9 news descriptions of 162 to 185 characters, rewritten to 55-60 and 115-145 characters.
 * After a change of .htaccess the home page and /can-i-run/ are opened; if either does not answer 200, the old
 * .htaccess goes back at once.
 * Then: CMS > Clear cache, and submit https://runonconsole.com/sitemap.xml again in Search Console.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$HOME = dirname($ROOT);
$KEEP = $HOME . '/roc-audit-251';
$HT = $ROOT . '/.htaccess';
$apply = in_array('--apply', $argv, true);
$undo = in_array('--undo', $argv, true);

$save = function (string $f, string $new): bool {
    $tmp = $f . '.roc-tmp';
    if (@file_put_contents($tmp, $new) === strlen($new) && @chmod($tmp, 0644) && @rename($tmp, $f)) return true;
    @unlink($tmp); return false;
};
$status = function (string $url): int {
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 25, 'ignore_errors' => true, 'follow_location' => 0,
        'header' => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36 roc-audit-251\r\n"]]);
    @file_get_contents($url, false, $ctx);
    $h = isset($http_response_header) ? (array)$http_response_header : [];
    return preg_match('#^HTTP/\S+\s+(\d{3})#', (string)($h[0] ?? ''), $m) ? (int)$m[1] : 0;
};

require_once $ROOT . '/api/v1/config.php';
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;

/* ------------------------------------------------------------------ undo */
if ($undo) {
    echo "Run On Console - audit 251 (undo)\n\n";
    if (is_file($KEEP . '/htaccess.txt')) echo '.htaccess: ' . ($save($HT, (string)file_get_contents($KEEP . '/htaccess.txt')) ? 'put back' : 'COULD NOT BE SAVED') . "\n";
    else echo ".htaccess: no copy found\n";
    $old = json_decode((string)@file_get_contents($KEEP . '/texts.json'), true);
    if (is_array($old) && $pdo) {
        $n = 0;
        foreach ($old as $slug => $cols) foreach ((array)$cols as $col => $val) {
            if (!in_array($col, ['meta_title', 'meta_description'], true)) continue;
            $st = $pdo->prepare("UPDATE blogs SET `{$col}` = ? WHERE slug = ?"); $st->execute([$val, $slug]); $n++;
        }
        echo "Texts: {$n} put back\n";
    } else echo "Texts: no copy found\n";
    exit("\nDone. Now: CMS > Clear cache.\n");
}

echo 'Run On Console - audit 251' . ($apply ? '' : ' (dry run)') . "\n\n";

/* -------------------------------------------------------------- .htaccess */
$ht = (string)@file_get_contents($HT);
if ($ht === '') exit("STOP: .htaccess could not be read. Nothing was changed.\n");
$nl = strpos($ht, "\r\n") !== false ? "\r\n" : "\n";
$t = str_replace("\r\n", "\n", $ht);

const A_LANG = "  # ROC languages gone BEGIN (cli-languages-off-246.php)\n"
    . "  # Deploy 246: the game pages in other languages are gone; every address answers 410\n"
    . "  RewriteRule ^(de|es|pt|fr|ru)(/.*)?$ - [G,L,NC]\n"
    . "  RewriteRule ^sitemaps/games-(de|es|pt|fr|ru)-sitemap\\.xml$ - [G,L,NC]\n"
    . "  # ROC languages gone END\n";
if (strpos($t, '# ROC languages gone BEGIN') !== false) echo "  =  1) /es/ and the other languages already answer 410\n";
elseif (preg_match('/[ \t]*# ROC i18n BEGIN \(cli-languages\.php\)\n.*?# ROC i18n END\n/s', $t, $m)) {
    $t = str_replace($m[0], A_LANG, $t);
    echo "  +  1) /de/ /es/ /pt/ /fr/ /ru/ answer 410 at once (the old language block with its 301s goes)\n";
} else echo "  ?  1) no language block found; nothing to change\n";

$prodRule = 'RewriteRule ^sitemaps/products-sitemap\\.xml$ product-render.php?sitemap=1 [L]';
$cmpRule = 'RewriteRule ^sitemaps/compare-sitemap\\.xml$ product-render.php?sitemap=1 [L]';
if (strpos($t, 'sitemaps/compare-sitemap') !== false) echo "  =  2) compare-sitemap.xml is already there\n";
elseif (preg_match('/^([ \t]*)' . preg_quote($prodRule, '/') . '$/m', $t, $m)) {
    // A comment may not stand on a RewriteRule line (Apache reads it as one more argument), so it gets its own line.
    $t = (string)preg_replace_callback('/^([ \t]*)' . preg_quote($prodRule, '/') . '$/m', function ($mm) use ($cmpRule) {
        return $mm[1] . '# Deploy 251: the sitemap of the /compare/ pages under its own name' . "\n" . $mm[1] . $cmpRule . "\n" . $mm[0];
    }, $t, 1);
    echo "  +  2) /sitemaps/compare-sitemap.xml lists the /compare/ pages (products-sitemap.xml keeps working)\n";
} else echo "  ?  2) the products-sitemap rule was not found; the sitemap keeps its old name\n";

const A_BEGIN = '# ROC audit-251 BEGIN (cli-audit-251.php)';
const A_END = '# ROC audit-251 END';
const A_BLOCK = A_BEGIN . "\n"
    . "<IfModule mod_headers.c>\n"
    . "  <FilesMatch \"^roc-nav\\.js$\">\n"
    . "    Header set Cache-Control \"public, max-age=3600\"\n"
    . "  </FilesMatch>\n"
    . "</IfModule>\n"
    . A_END . "\n";
if (strpos($t, A_BEGIN) !== false) echo "  =  3) roc-nav.js cache rule is already there\n";
else { $t = rtrim($t, "\n") . "\n\n" . A_BLOCK; echo "  +  3) roc-nav.js may stay one hour in browsers and at Cloudflare\n"; }
$newHt = str_replace("\n", $nl, $t);

/* ----------------------------------------------------------------- texts */
const A_TITLES = [
    'rockstar-games-union-vote-fails-with-75-opposition' => 'Rockstar North Union Vote Fails as 75% Oppose Recognition',
    'call-of-duty-modern-warfare-4-tops-us-sales-in-october' => 'Call of Duty: Modern Warfare 4 Tops US Sales in October',
    'games-like-gta-for-windows-7-best-alternatives' => 'Games Like GTA for Windows 7: Best Picks for Low-End PCs',
    'microsoft-extends-arkane-lyon-search-and-seeks-partner-to-finish-marvel-s-blade' => 'Microsoft Extends Arkane Lyon Search, Seeks Blade Partner',
];
const A_DESCS = [
    'intel-raptor-lake-next-cpus-appear-in-shipping-manifests' => "Intel's Raptor Lake Next desktop CPUs show up in driver data and shipping manifests, with 16-core and 20-core samples on the way.",
    'microsoft-extends-arkane-lyon-search-and-seeks-partner-to-finish-marvel-s-blade' => "Microsoft gave Arkane Lyon more time to find a new owner and is looking for a partner to help finish Marvel's Blade.",
    'xiaomi-redmi-book-14-2027-confirmed-with-intel-wildcat-lake-cpu' => "Xiaomi's Redmi Book 14 2027 arrives on October 27 in China with an Intel Wildcat Lake CPU, a 72 Wh battery and a 2.8K screen.",
    'nintendo-switch-2-software-only-jailbreak-revealed-openai-codex-helps' => 'Researcher pepsipu released a software-only Switch 2 jailbreak. Nintendo delisted a game, and the AI help behind the hack sparked debate.',
    'modern-warfare-4-dmz-faces-server-crashes-loot-loss-and-new-free-blueprints' => "Modern Warfare 4's DMZ mode has server crashes that wipe loot, and players found a free trick to get high-tier weapon blueprints.",
    'xbox-project-helix-rumored-to-cost-more-launches-2028' => "Microsoft's Project Helix console is expected in holiday 2028 and may cost more than past Xbox models, with a companion handheld in 2027.",
    'attack-shark-r5-turbo-mouse-with-8k-polling-and-carbon-fiber-build' => 'The Attack Shark R5 Turbo is a 43-gram carbon-fiber mouse with dual 8K polling and a new Dune colour, launching on October 23.',
    'switch-2-free-upgrade-announced-for-cult-of-the-lamb-and-it-takes-two' => 'Nintendo confirms free Switch 2 upgrades for Cult of the Lamb and It Takes Two, with better performance on the new console.',
    'ps5-now-runs-ps2-discs-via-ps5sx2-emulator-on-jailbroken-units' => 'The PS5SX2 emulator lets jailbroken PS5 consoles play original PS2 discs, though it was tested on one console and the disc must be copied first.',
];
$changes = []; $old = [];
if (!$pdo) echo "  ?  4) no database connection: the texts are not changed\n";
else {
    $get = $pdo->prepare('SELECT meta_title, meta_description FROM blogs WHERE slug = ? LIMIT 1');
    foreach (['meta_title' => A_TITLES, 'meta_description' => A_DESCS] as $col => $list) foreach ($list as $slug => $val) {
        $get->execute([$slug]); $r = $get->fetch(PDO::FETCH_ASSOC);
        if (!$r) { echo "  ?  4) {$slug}: post not found, skipped\n"; continue; }
        if ((string)$r[$col] === $val) continue;
        $changes[] = [$slug, $col, $val]; $old[$slug][$col] = $r[$col];
        echo "  +  4) {$slug}: {$col} -> " . $val . "\n";
    }
    if (!$changes) echo "  =  4) the titles and descriptions are already done\n";
}

if (!$apply) exit("\nNothing was changed. Add --apply to make the changes.\n");
if ($newHt === $ht && !$changes) exit("\nNothing to do.\n");

if (!is_dir($KEEP) && !@mkdir($KEEP, 0700, true)) exit("STOP: the folder {$KEEP} could not be made. Nothing was changed.\n");
if (!is_file($KEEP . '/htaccess.txt') && !@copy($HT, $KEEP . '/htaccess.txt')) exit("STOP: the copy of .htaccess could not be made. Nothing was changed.\n");

if ($newHt !== $ht) {
    if (!$save($HT, $newHt)) exit("STOP: .htaccess could not be saved. Nothing was changed.\n");
    sleep(1);
    $home = $status('https://runonconsole.com/?roc-audit-251=' . time());
    $cir = $status('https://runonconsole.com/can-i-run/?roc-audit-251=' . time());
    // A broken .htaccess answers 500 on every page; Cloudflare may also answer 403 to a script, which is not a fault here.
    if ($home === 0 || $home >= 500 || $cir === 0 || $cir >= 500) {
        $save($HT, $ht);
        exit("STOP: after the change the home page answered {$home} and /can-i-run/ {$cir}. The old .htaccess is back; nothing else was changed. Send this message to Claude.\n");
    }
    echo "\n.htaccess saved. Home page {$home}, /can-i-run/ {$cir}. /es/ now answers " . $status('https://runonconsole.com/es/?roc-audit-251=' . time()) . ".\n";
}
if ($changes) {
    $prev = json_decode((string)@file_get_contents($KEEP . '/texts.json'), true) ?: [];
    foreach ($old as $slug => $cols) foreach ($cols as $c => $v) if (!isset($prev[$slug][$c])) $prev[$slug][$c] = $v;
    file_put_contents($KEEP . '/texts.json', json_encode($prev, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    foreach ($changes as [$slug, $col, $val]) { $st = $pdo->prepare("UPDATE blogs SET `{$col}` = ? WHERE slug = ?"); $st->execute([$val, $slug]); }
    echo count($changes) . " titles and descriptions saved.\n";
}
echo "\nCopies: {$KEEP}\nUndo: php public_html/api/v1/cron/cli-audit-251.php --undo\n"
   . "Next: CMS > Clear cache, then submit https://runonconsole.com/sitemap.xml again in Search Console.\n";
