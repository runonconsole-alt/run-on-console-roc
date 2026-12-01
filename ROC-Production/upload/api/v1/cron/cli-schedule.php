<?php
/**
 * Run On Console — the publishing schedule (Deploy 193).
 *
 *   php cli-schedule.php           shows the schedule now and what this sets (nothing changes)
 *   php cli-schedule.php --apply   saves it
 *
 * Owner, 1 December 2026:
 *   - blog posts and guides pause until 15 December;
 *   - then blog posts on Monday, Wednesday and Friday, one a day at 12:00 (Saturday and Sunday off);
 *   - guides once a week, Thursday 12:00 (four a month) - set in guide-writer-lib.php;
 *   - news only on Saturday and Sunday: the week's stories (2+ trusted sources, as always) go out from 09:00 to 23:00,
 *     one every 3 hours;
 *   - no end date for the AI writers (it was 31 December).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$apply = in_array('--apply', array_slice($argv, 1), true);
ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
require_once $ROOT . '/api/v1/cms/blog-engine-lib.php';
require_once $ROOT . '/api/v1/cms/news-engine-lib.php';
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("No database connection.\n");

$news = rocNewsSettings($pdo);
$NEW = [
    'ai_pause_until' => '2026-12-15',
    'ai_last_day' => '',
    'blog_days' => [1, 3, 5],
    'blog_times' => ['12:00'],
    'news_settings' => array_merge($news, ['days' => [6, 7], 'gap_min' => 180, 'per_day' => 5, 'start' => '09:00', 'end' => '23:00']),
];
$show = function ($v) { return is_array($v) ? json_encode($v, JSON_UNESCAPED_SLASHES) : var_export($v, true); };
echo "Run On Console - publishing schedule\n\n";
foreach ($NEW as $k => $v) {
    $old = rocBlogGet($pdo, $k, null);
    if ($k === 'news_settings') { $old = array_intersect_key((array)$old, array_flip(['on', 'days', 'gap_min', 'per_day', 'start', 'end'])); $v = array_intersect_key($v, array_flip(['on', 'days', 'gap_min', 'per_day', 'start', 'end'])); }
    printf("  %-15s now: %s\n  %-15s new: %s\n\n", $k, $old === null ? '(default)' : $show($old), '', $show($v));
}
echo "Result: blogs Mon/Wed/Fri 12:00 and guides Thursday 12:00 from 15 December; news Saturday and Sunday every 3 hours"
   . ($news['on'] ? '' : ' (news is OFF in CMS > Blog writer > News; switch it on there)') . ".\n";
if (!$apply) exit("\nDry run: nothing saved. Run again with --apply.\n");
foreach ($NEW as $k => $v) rocBlogSet($pdo, $k, $v);
rocBlogLog($pdo, ['type' => 'plan', 'message' => 'Schedule (Deploy 193): pause to 15 Dec; blogs Mon/Wed/Fri 12:00; guides Thursday; news weekends every 3 hours']);
echo "\nSaved.\n";
