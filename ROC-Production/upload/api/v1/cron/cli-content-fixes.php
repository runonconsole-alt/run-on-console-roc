<?php
/**
 * Run On Console — corrections from the 24 November audit (Deploy 192).
 *
 *   php cli-content-fixes.php           dry run: every correction and whether its text was found
 *   php cli-content-fixes.php --apply   saves them (a backup of each post first)
 *
 * 1. Six AI GTA 6 posts said things that are not true or not known (that Sony has no PS5 Pro, GTA 6 "4K 60 FPS"
 *    modes, prices in rupees and dirhams, "150 hours"). The paragraph that says it is replaced with what is known.
 * 2. Seven posts were titled "Review" though nobody tested the product: the word goes from the title, the meta and
 *    social titles, a line at the top says how the post was made, and "Performance in Real-World Gaming Scenarios"
 *    becomes "What the specs mean for gaming". The addresses do not change.
 * A paragraph is found by a phrase in its text (tags inside do not matter); nothing else in the post is touched.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$apply = in_array('--apply', array_slice($argv, 1), true);
ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("No database connection.\n");

$P = function (string $t) { return '<p>' . $t . '</p>'; };
// slug => [[phrase, new paragraph HTML], ...]
$FIX = [
    'ps5-or-xbox-series-x-for-gta-6-which-console-wins' => [
        ['No official PS5 Pro', $P('<strong>Future proofing:</strong> the PS5 Pro has been on sale since November 2024 and plays GTA 6 like every PS5 game. Rockstar has not published a full list of PS5 Pro improvements for GTA 6, and Microsoft has not announced a new Xbox console, so both current consoles stay the main way to play.')],
        ['has not announced a PS5 Pro', $P('The PS5 Pro is already on sale (since November 2024). Whether it is worth the extra money for GTA 6 depends on details Rockstar has not fully published yet, so the standard PS5 remains the safe choice for most players.')],
    ],
    'best-4k-tv-for-gta-6-is-it-worth-it-on-ps5-xbox' => [
        ['render at 4K in', $P('Rockstar has not published official resolution or frame-rate modes for GTA 6 on each console, so treat any "4K at 60 FPS" claim with care. What a good 4K TV gives you is a sharper picture on PS5 and Xbox Series X, plus HDR; our GTA 6 hub lists the confirmed details as they come out.')],
    ],
    'gta-6-india-price-release-time-platforms-buying-guide' => [
        ['7,000', $P('Rockstar has not announced a price in Indian rupees. In the US the Standard Edition is $79.99 and the Ultimate Edition $99.99; prices in India are set by the PlayStation Store, the Microsoft Store and local shops, so check them before you buy.')],
    ],
    'gta-6-uae-price-release-time-where-to-buy-in-the-gulf' => [
        ['300 AED', $P('Rockstar has not announced a price in dirhams. In the US the Standard Edition is $79.99 and the Ultimate Edition $99.99; prices in the UAE and the Gulf are set by the PlayStation Store, the Microsoft Store and local shops, so check them before you buy.')],
    ],
    'gta-6-map-size-leonida-vice-city-regions-explained' => [
        ['150 hours', $P('Rockstar has not given an official length. One Rockstar developer, Rob Nelson, said his own playthrough took about 80 hours including some optional content; seeing everything on the map will likely take longer.')],
    ],
    'gta-6-vs-rdr2-story-how-rockstar-s-two-biggest-worlds-compare' => [
        ['hours of story content', $P('Red Dead Redemption 2 has a long story: most guides put the main campaign at around 50 hours, and doing everything takes well over 100. GTA 6 has no official length yet; one Rockstar developer said his own playthrough took about 80 hours.')],
    ],
];
$REVIEWS = ['audeze-maxwell-2-review-rtings-is-it-worth-buying', 'audio-technica-ath-m50x-review-is-it-worth-buying', 'blacklyte-athena-pro-gaming-chair-review-is-it-worth-buying',
    'edifier-g2000-pro-review-is-it-worth-buying', 'elgato-wave-3-review-is-it-worth-buying-for-streamers', 'epos-h6pro-open-review-is-this-headset-worth-buying',
    'hyperx-cloud-alpha-wireless-review-2025-is-it-worth-buying'];
$NOTE = '<p><em>How this guide was made: we have not tested this product ourselves. It is based on the maker\'s specifications and published reviews; check the current price and details on the store\'s page.</em></p>';
$noReview = function (string $t): string {
    $x = trim((string)preg_replace('/\s+review\b(\s+20\d\d)?/i', '', $t));
    if (!preg_match('/[:–\-?]/u', $x)) $x .= ': Is It Worth Buying?';   // "HyperX Cloud Alpha Wireless review 2025"
    return $x;
};

/** Replaces the first block (p, li or blockquote) whose text contains $phrase. */
$swap = function (string $html, string $phrase, string $new, bool &$found) {
    $found = false;
    return (string)preg_replace_callback('#<(p|li|blockquote)\b[^>]*>.*?</\1>#is', function ($m) use ($phrase, $new, &$found) {
        if ($found) return $m[0];
        $t = html_entity_decode(strip_tags($m[0]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = str_replace(["\u{2011}", "\u{2010}"], '-', $t);
        $t = (string)preg_replace('/[\p{Zs}\x{00A0}\x{202F}\x{2009}]+/u', ' ', $t);   // AI text often has narrow or no-break spaces
        if (mb_stripos($t, $phrase) === false) return $m[0];
        $found = true;
        return $new;
    }, $html);
};

$cols = [];
$st = $pdo->query('SELECT * FROM blogs LIMIT 0');
for ($i = 0; $i < $st->columnCount(); $i++) $cols[$st->getColumnMeta($i)['name']] = 1;
$get = $pdo->prepare('SELECT * FROM blogs WHERE slug = ? LIMIT 1');
$changes = []; $miss = 0;
echo "Run On Console - content corrections\n\n";
foreach (array_unique(array_merge(array_keys($FIX), $REVIEWS)) as $slug) {
    $get->execute([$slug]);
    $b = $get->fetch(PDO::FETCH_ASSOC);
    if (!$b) { echo "  NOT FOUND  {$slug}\n"; $miss++; continue; }
    $new = $b; $notes = [];
    foreach ($FIX[$slug] ?? [] as [$phrase, $para]) {
        $f = false; $new['content'] = $swap((string)$new['content'], $phrase, $para, $f);
        $notes[] = ($f ? 'fixed' : 'NOT FOUND') . ': "' . $phrase . '"';
        if (!$f) $miss++;
    }
    // The FAQ question about the PS5 Pro (Deploy 192 audit).
    $new['content'] = str_replace('Will a future PS5 Pro change the decision?', 'Does the PS5 Pro change the decision?', (string)$new['content']);
    if (in_array($slug, $REVIEWS, true)) {
        foreach (['title', 'meta_title', 'og_title', 'twitter_title'] as $k) if (isset($cols[$k]) && (string)$new[$k] !== '') $new[$k] = $noReview((string)$new[$k]);
        if (strpos((string)$new['content'], 'How this guide was made') === false) $new['content'] = $NOTE . "\n" . $new['content'];
        $new['content'] = str_ireplace('Performance in Real-World Gaming Scenarios', 'What the specs mean for gaming', (string)$new['content']);
        $notes[] = 'title: "' . $b['title'] . '" -> "' . $new['title'] . '"';
    }
    echo "  {$slug}\n" . implode('', array_map(function ($n) { return "      {$n}\n"; }, $notes));
    if ($new !== $b) $changes[$slug] = [$b, $new];
}
echo "\n" . count($changes) . " post(s) to change" . ($miss ? ", {$miss} text(s) not found (shown above)" : '') . ".\n";
if (!$apply) exit("Dry run: nothing saved. Run again with --apply.\n");

$bk = dirname($ROOT) . '/roc-backups';
@mkdir($bk, 0750, true);
@file_put_contents($bk . '/content-fixes-' . gmdate('Ymd-His') . '.json', json_encode(array_map(function ($x) { return $x[0]; }, $changes), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
$now = gmdate('Y-m-d H:i:s');
foreach ($changes as $slug => [$old, $new]) {
    $set = []; $vals = [];
    foreach (['title', 'meta_title', 'og_title', 'twitter_title', 'content'] as $k) if (isset($cols[$k]) && $new[$k] !== $old[$k]) { $set[] = "{$k} = ?"; $vals[] = $new[$k]; }
    foreach (['content_modified_at', 'updated_at'] as $k) if (isset($cols[$k])) { $set[] = "{$k} = ?"; $vals[] = $now; }
    $vals[] = $old['id'];
    $pdo->prepare('UPDATE blogs SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($vals);
    try { $pdo->prepare("INSERT INTO cms_cache_queue (content_type, content_id, target_version_id, action, status, created_at) VALUES ('blog', ?, 1, 'purge_and_prerender', 'pending', ?)")->execute([$old['id'], $now]); } catch (\Throwable $e) {}
}
echo "Saved " . count($changes) . " post(s). Backup in {$bk}.\nCMS Dashboard: Clear cache, then Cloudflare: Purge Everything.\n";
