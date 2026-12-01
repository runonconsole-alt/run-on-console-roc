<?php
/**
 * Run On Console — error monitor (Deploy 193).
 *
 * Owner, 2026-11-27 ("logs mein bas 500, kuch pata nahi"): every PHP crash on the pages and the API is written down
 * with what is needed to fix it: when, which address, the error, the file and line, the memory used. One JSON line
 * per error in ~/roc-logs/php-errors.jsonl (outside public_html; the file is cut to its newest half at 2 MB).
 * Visitors still see the normal error page; nothing about the error is shown to them.
 *   - cron/cli-errors.php shows the last day's errors grouped by place;
 *   - the blog scheduler emails a daily digest when there were new errors (rocErrDigest).
 * Loaded at the top of the page renderers and the API entry points; it does not change how a page works.
 */
if (defined('ROC_ERR_MONITOR')) return;
define('ROC_ERR_MONITOR', 1);

function rocErrLogFile(): string { return dirname(__DIR__, 3) . '/roc-logs/php-errors.jsonl'; }

function rocErrWrite(string $type, string $msg, string $file, int $line): void {
    try {
        $f = rocErrLogFile();
        if (!is_dir(dirname($f))) @mkdir(dirname($f), 0750, true);
        if (is_file($f) && filesize($f) > 2 * 1048576) {   // keep the newest half
            $all = (array)@file($f);
            @file_put_contents($f, implode('', array_slice($all, (int)(count($all) / 2))), LOCK_EX);
        }
        $root = dirname(__DIR__, 2);
        $row = ['t' => gmdate('Y-m-d H:i:s'), 'type' => $type, 'msg' => mb_substr($msg, 0, 600),
                'file' => str_replace($root, '', $file), 'line' => $line,
                'url' => PHP_SAPI === 'cli' ? 'cli:' . basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) : mb_substr((string)($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . (string)($_SERVER['REQUEST_URI'] ?? ''), 0, 300),
                'mem' => round(memory_get_peak_usage(true) / 1048576, 1)];
        @file_put_contents($f, json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
    } catch (\Throwable $e) {}
}

set_exception_handler(function (\Throwable $e) {
    rocErrWrite(get_class($e), $e->getMessage(), $e->getFile(), $e->getLine());
    if (PHP_SAPI !== 'cli' && !headers_sent()) http_response_code(500);
    if (PHP_SAPI === 'cli') fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n");
});
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true))
        rocErrWrite('Fatal', (string)$e['message'], (string)$e['file'], (int)$e['line']);
});

/** Errors since a time (UTC 'Y-m-d H:i:s'), grouped by file:line: [[count, last row], ...] most first. */
function rocErrSince(string $since): array {
    $f = rocErrLogFile();
    if (!is_file($f)) return [];
    $g = [];
    foreach ((array)@file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
        $r = json_decode((string)$l, true);
        if (!is_array($r) || ($r['t'] ?? '') < $since) continue;
        $k = ($r['file'] ?? '') . ':' . ($r['line'] ?? 0) . ' ' . mb_substr((string)($r['msg'] ?? ''), 0, 80);
        $g[$k] = [($g[$k][0] ?? 0) + 1, $r];
    }
    uasort($g, function ($a, $b) { return $b[0] <=> $a[0]; });
    return array_values($g);
}

/** Once a day (from the blog scheduler): an email when there were errors since the last digest. */
function rocErrDigest(PDO $pdo): ?string {
    if (!function_exists('rocBlogGet') || !function_exists('rocNotify')) return null;
    $last = (string)rocBlogGet($pdo, 'err_digest_at', '');
    if ($last !== '' && time() - strtotime($last . ' UTC') < 86400) return null;
    $since = $last !== '' ? $last : gmdate('Y-m-d H:i:s', time() - 86400);
    $now = gmdate('Y-m-d H:i:s');
    rocBlogSet($pdo, 'err_digest_at', $now);
    $g = rocErrSince($since);
    if (!$g) return null;
    $n = array_sum(array_column($g, 0));
    $html = '<p><b>' . $n . ' error(s) on Run On Console since ' . htmlspecialchars($since) . ' UTC</b>, in ' . count($g) . ' place(s):</p><ul>';
    foreach (array_slice($g, 0, 15) as [$c, $r])
        $html .= '<li><b>' . $c . '×</b> ' . htmlspecialchars((string)$r['msg']) . '<br><small>' . htmlspecialchars((string)$r['file'] . ':' . $r['line'] . ' · last: ' . $r['url'] . ' · ' . $r['t'] . ' UTC') . '</small></li>';
    $html .= '</ul><p>All of them: <code>php public_html/api/v1/cron/cli-errors.php</code></p>';
    rocNotify($pdo, 'Errors on the website: ' . $n, $html);
    return "error digest sent ({$n})";
}
