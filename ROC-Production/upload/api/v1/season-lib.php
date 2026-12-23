<?php
/**
 * Run On Console — seasonal offers (Deploy 229, owner 2026-12-23).
 *
 * The popup, the gift button and the animations themselves are in /roc-nav.js (same dates there). This file only emails
 * the owner when a season starts and when it ends. It runs from the 10-minute cron (cron/cli-blog-scheduler.php) and
 * sends to the address in CMS > Blog writer > Email alerts. Each email goes once (saved in the blog settings).
 *
 * Times are Pakistan time (UTC+5): 25 Dec 2026 00:00 to 31 Dec 23:59, then 1 Jan 2027 00:00 to 15 Jan 23:59.
 */

const ROC_SEASONS = [
    'xmas' => ['name' => 'Christmas offer', 'from' => '2026-12-25 00:00', 'to' => '2027-01-01 00:00', 'pct' => 25, 'code' => 'XMAS25',
               'prices' => ['Standard Guest Article $37.50 (was $50)', 'Featured Hardware Review $90 (was $120)', 'Comprehensive Buyer Guide $150 (was $200)'],
               'shows' => 'falling snow, floating Christmas trees, gifts, stars and baubles, a confetti popper on every button and link click, the offer popup once per visit and the gift button at the bottom left'],
    'ny'   => ['name' => 'New Year 2027 welcome offer', 'from' => '2027-01-01 00:00', 'to' => '2027-01-16 00:00', 'pct' => 27, 'code' => 'NEWYEAR27',
               'prices' => ['Standard Guest Article $36.50 (was $50)', 'Featured Hardware Review $87.60 (was $120)', 'Comprehensive Buyer Guide $146 (was $200)'],
               'shows' => 'fireworks, floating stars, balloons and party hats, a confetti popper on every button and link click, the offer popup once per visit and the gift button at the bottom left'],
];

/** Unix time of a Pakistan-time date. */
function rocSeasonTime(string $pk): int {
    return (int)(new DateTimeImmutable($pk, new DateTimeZone('Asia/Karachi')))->getTimestamp();
}

/** Called every 10 minutes: emails "started" and "ended" once each. Returns a log line or null. */
function rocSeasonTick(PDO $pdo, ?int $now = null): ?string {
    if (!function_exists('rocNotify') || !function_exists('rocBlogGet')) return null;
    $now = $now ?? time();
    $sent = rocBlogGet($pdo, 'season_mail', []);
    $sent = is_array($sent) ? $sent : [];
    $log = [];
    foreach (ROC_SEASONS as $id => $s) {
        $from = rocSeasonTime($s['from']); $to = rocSeasonTime($s['to']);
        $end = date('j F Y', $to - 60) . ' at 11:59 PM';
        if ($now >= $from && $now < $to && empty($sent[$id . '_start'])) {
            $html = '<h2 style="color:#047857;margin:0 0 8px">' . htmlspecialchars($s['name']) . ' is live on Run On Console</h2>'
                . '<p>It started at 12:00 AM Pakistan time and runs until ' . $end . '.</p>'
                . '<p><b>' . (int)$s['pct'] . '% off guest posts and link insertions</b>, code <b>' . $s['code'] . '</b>:</p><ul><li>' . implode('</li><li>', array_map('htmlspecialchars', $s['prices'])) . '</li><li>Link insertion in an existing article: ' . (int)$s['pct'] . '% off your usual price</li></ul>'
                . '<p>Visitors now see ' . htmlspecialchars($s['shows']) . '.</p>'
                . '<p>Check it: <a href="https://runonconsole.com/">runonconsole.com</a> (open it in a private window to see the popup again).</p>'
                . '<p style="color:#b45309">Remember: the Write for Us form still sends the full price, so take ' . (int)$s['pct'] . '% off on the invoice when an order mentions ' . $s['code'] . '.</p>';
            if (rocNotify($pdo, $s['name'] . ' is live: ' . (int)$s['pct'] . '% off guest posts and link insertions', $html)) { $sent[$id . '_start'] = gmdate('c', $now); $log[] = $id . ' start email sent'; }
        }
        if ($now >= $to && $now < $to + 3 * 86400 && empty($sent[$id . '_end'])) {
            $html = '<h2 style="color:#047857;margin:0 0 8px">' . htmlspecialchars($s['name']) . ' has ended</h2>'
                . '<p>It ended on ' . $end . ' Pakistan time. The popup, the discount and the animations are off.</p>'
                . '<p>Orders that mention ' . $s['code'] . ' and were sent before the end still get ' . (int)$s['pct'] . '% off.</p>';
            if (rocNotify($pdo, $s['name'] . ' has ended', $html)) { $sent[$id . '_end'] = gmdate('c', $now); $log[] = $id . ' end email sent'; }
        }
    }
    if (!$log) return null;
    rocBlogSet($pdo, 'season_mail', $sent);
    return 'season: ' . implode(', ', $log);
}
