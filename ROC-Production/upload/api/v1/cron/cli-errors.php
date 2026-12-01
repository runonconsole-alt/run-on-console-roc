<?php
/**
 * Run On Console — the website's errors (Deploy 193, error-monitor.php).
 *
 *   php cli-errors.php             the last 24 hours, grouped by place, most first
 *   php cli-errors.php --days=7    the last 7 days
 *   php cli-errors.php --raw=20    the last 20 errors as they were written
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__) . '/error-monitor.php';
$days = 1; $raw = 0;
foreach (array_slice($argv, 1) as $a) {
    if (strpos($a, '--days=') === 0) $days = max(1, (int)substr($a, 7));
    if (strpos($a, '--raw=') === 0) $raw = max(1, (int)substr($a, 6));
}
$f = rocErrLogFile();
echo "Run On Console - errors (log: {$f})\n\n";
if (!is_file($f)) exit("No errors written yet.\n");
if ($raw) { foreach (array_slice((array)file($f, FILE_IGNORE_NEW_LINES), -$raw) as $l) echo $l, "\n"; exit; }
$g = rocErrSince(gmdate('Y-m-d H:i:s', time() - $days * 86400));
if (!$g) exit("No errors in the last {$days} day(s).\n");
foreach ($g as [$c, $r]) printf("%4dx  %s\n       %s:%d   last %s UTC   %s   %s MB\n\n", $c, $r['msg'], $r['file'], $r['line'], $r['t'], $r['url'], $r['mem']);
echo array_sum(array_column($g, 0)) . ' error(s) in ' . count($g) . " place(s).\n";
