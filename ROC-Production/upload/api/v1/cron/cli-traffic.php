<?php
/**
 * Run On Console — who uses the bandwidth (Deploy 209). Reads the web server's access log, changes nothing.
 *
 *   php cli-traffic.php                today's log (cPanel: ~/access-logs)
 *   php cli-traffic.php --file=PATH    another log (also .gz)
 *
 * Shows the megabytes by visitor type, by part of the site and by address, and the server errors by hour.
 * Visitors' IP addresses are never printed.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$home = dirname(__DIR__, 4);
$files = [];
foreach (array_slice($argv, 1) as $a) if (strpos($a, '--file=') === 0) $files[] = substr($a, 7);
if (!$files) foreach (glob($home . '/access-logs/*') ?: [] as $f) if (is_file($f) && strpos(basename($f), 'runonconsole.com') !== false && strpos(basename($f), 'ftp') === false) $files[] = $f;
if (!$files) exit("No access log found in {$home}/access-logs. Give one with --file=PATH\n");

const BOTS = ['Googlebot', 'Google-InspectionTool', 'GoogleOther', 'AdsBot', 'Mediapartners', 'bingbot', 'YandexBot', 'Baiduspider', 'DuckDuckBot', 'Applebot', 'PetalBot', 'SeznamBot',
    'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'PerplexityBot', 'Bytespider', 'Amazonbot', 'CCBot', 'meta-externalagent', 'facebookexternalhit',
    'AhrefsBot', 'AhrefsSiteAudit', 'SemrushBot', 'SiteAuditBot', 'MJ12bot', 'DotBot', 'DataForSeoBot', 'serpstatbot', 'BLEXBot', 'Barkrowler', 'ImagesiftBot', 'TikTokSpider', 'Twitterbot', 'UptimeRobot'];
$who = []; $part = []; $url = []; $err = []; $status = []; $day = []; $n = 0; $bytes = 0; $hour = [];
$add = function (array &$t, string $k, int $b) { if (!isset($t[$k])) $t[$k] = [0, 0]; $t[$k][0]++; $t[$k][1] += $b; };
foreach ($files as $f) {
    $h = @gzopen($f, 'rb');
    if (!$h) { echo "Cannot read {$f}\n"; continue; }
    while (($l = gzgets($h, 16384)) !== false) {
        if (!preg_match('/\[(\d+\/\w+\/\d+):(\d\d):\d\d:\d\d[^\]]*\] "(\S+) (\S+)[^"]*" (\d{3}) (\d+|-)(?: "[^"]*" "([^"]*)")?/', $l, $m)) continue;
        [, $d, $hr, , $u, $s] = $m; $b = (int)$m[6]; $ua = $m[7] ?? '';
        $n++; $bytes += $b;
        $bot = '';
        foreach (BOTS as $x) if (stripos($ua, $x) !== false) { $bot = $x; break; }
        if ($bot === '') $bot = $ua === '' || $ua === '-' ? '(no name)' : (preg_match('/bot|crawl|spider|scrap|python|curl|wget|java\/|go-http|node|axios|headless/i', $ua) ? 'other bot: ' . (preg_match('/([\w.-]*(?:bot|crawl|spider|scrap|headless|python|curl|wget|axios|go-http)[\w.-]*)/i', $ua, $q) ? substr($q[1], 0, 40) : 'unnamed') : 'browser');
        $p = (string)parse_url('http://x' . $u, PHP_URL_PATH);
        $g = preg_match('#\.(png|jpe?g|webp|gif|svg|ico|avif)$#i', $p) ? 'pictures' : (preg_match('#\.(js|css|woff2?|map)$#i', $p) ? 'js, css, fonts'
            : (preg_match('#^/(de|es|pt|fr|ru)/#', $p, $q) ? "/{$q[1]}/…" : (substr_count($p, '/') > 1 ? '/' . explode('/', $p)[1] . '/…' : $p)));
        $add($who, $bot, $b); $add($part, $g, $b); $add($url, $p . (strpos($u, '?data') !== false ? '?data' : ''), $b); $add($status, $s, $b); $add($day, $d, $b);
        $hk = $d . ' ' . $hr . ':00';
        $hour[$hk]['n'] = ($hour[$hk]['n'] ?? 0) + 1; $hour[$hk]['b'] = ($hour[$hk]['b'] ?? 0) + $b; $hour[$hk]['w'][$bot] = ($hour[$hk]['w'][$bot] ?? 0) + 1;
        if ($s[0] === '5' || $s === '408') $err[$d . ' ' . $hr . ':00'][$s] = ($err[$d . ' ' . $hr . ':00'][$s] ?? 0) + 1;
    }
    gzclose($h);
}
if (!$n) exit("The log has no lines yet.\n");
$show = function (string $t, array $a, int $k) use ($bytes) {
    uasort($a, function ($x, $y) { return $y[1] <=> $x[1]; });
    echo "\n{$t}\n";
    foreach (array_slice($a, 0, $k, true) as $x => [$c, $b]) printf("  %8.1f MB %5.1f%% %7d x  %s\n", $b / 1048576, $bytes ? 100 * $b / $bytes : 0, $c, substr((string)$x, 0, 90));
};
printf("Run On Console - traffic from the server log\n%s requests, %.1f MB\n", number_format($n), $bytes / 1048576);
$show('By day', $day, 8); $show('Who', $who, 18); $show('Part of the site', $part, 14); $show('Addresses', $url, 14); $show('Status', $status, 10);
echo "\nLast 30 hours (server time)\n";
foreach (array_slice($hour, -30, null, true) as $h => $x) { arsort($x['w']); $o = []; foreach (array_slice($x['w'], 0, 3, true) as $k => $c) $o[] = "{$k} {$c}"; printf("  %s %6d x %7.1f MB   %s\n", $h, $x['n'], $x['b'] / 1048576, implode(', ', $o)); }
echo "\nServer errors and timeouts by hour (server time)\n";
if (!$err) echo "  none\n";
foreach (array_slice($err, -24, null, true) as $h => $c) { $o = []; foreach ($c as $s => $x) $o[] = "{$s}: {$x}"; echo "  {$h}  " . implode(', ', $o) . "\n"; }
