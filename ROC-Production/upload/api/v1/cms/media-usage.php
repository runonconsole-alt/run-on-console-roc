<?php
/**
 * Run On Console — CMS Media library: which pictures the website really uses.
 *
 *   GET media-usage.php            {used: {"/uploads/x.webp": 1, ...}, scanned: ISO date}
 *   GET media-usage.php?fresh=1    scans again now
 *
 * Same rules as the clean-up (api/v1/cms/media-refs-lib.php), so "not used" in the CMS is exactly
 * what api/v1/cron/cli-media-cleanup.php would move. The scan reads the whole site, so its result is
 * kept in ~/roc-cms-cache/media-usage.json (cli-media-cleanup.php writes it too).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/media-refs-lib.php';

$session = requireCmsAdmin();
$pdo = getDBConnection();
if (!$pdo) rocCmsDeny(503, 'Database connection unavailable.');

$ROOT = dirname(__DIR__, 3);
$dir = dirname($ROOT) . '/roc-cms-cache';
$file = $dir . '/media-usage.json';
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
$c = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
$have = is_array($c) && !empty($c['used']);
$lock = $dir . '/media-usage.lock';
$busy = is_file($lock) && time() - (int)filemtime($lock) < 600;
$finish = function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : (function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request' : '');
// Deploy 211: the scan takes minutes on this website, so nobody waits for it. The last result is sent at once; when it
// is older than 6 hours (or ?fresh=1) a new scan runs after the answer is sent.
$scan = !$busy && $finish !== '' && (!$have || isset($_GET['fresh']) || time() - (int)($c['t'] ?? 0) > 21600);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['success' => true, 'used' => $have ? (object)$c['used'] : null, 'scanned' => $have ? gmdate('c', (int)$c['t']) : null, 'scanning' => $scan || $busy], JSON_UNESCAPED_SLASHES);
if (!$scan) exit;
$finish();
ignore_user_abort(true);
@set_time_limit(280);
if (!is_dir($dir)) @mkdir($dir, 0755, true);
@touch($lock);
try { rocMediaRefsCache($ROOT, rocMediaRefs($pdo, $ROOT)); } catch (\Throwable $e) { error_log('media-usage: ' . $e->getMessage()); }
@unlink($lock);
