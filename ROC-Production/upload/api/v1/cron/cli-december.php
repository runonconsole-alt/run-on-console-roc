<?php
/**
 * Run On Console — blog posts of December 2026 and January 2027 (Deploy 196).
 *
 *   php cli-december.php           dry run: shows what would change
 *   php cli-december.php --apply   does it
 *   php cli-december.php --undo    the posts that are not live yet become drafts and the old topic plan comes back
 *
 * Owner, 10 December 2026: new blog posts on Monday, Wednesday and Friday from 14 to 31 December, on new topics, nothing
 * that competes with a page we have; what was planned before goes away. Groq may allow only 100 free requests a day from
 * 14 December, so these eight posts are already written (december-2026.json),
 * and so are the 13 posts of January (january-2027.json; owner, 11 December). Only their cover pictures are made by AI:
 *   1. the posts are saved as "scheduled" for 12:00 Pakistan time; the scheduler cron publishes them;
 *   2. blog posts of the old plan that wait for a day in that time become drafts (nothing is deleted);
 *   3. the topics of the old plan are skipped (a copy is kept). New topics come from real Google searches (gsc-lib.php);
 *   4. publishing days Monday, Wednesday, Friday at 12:00; the pause ends on 14 December;
 *   5. the news story about the G.Skill malware loses its live link to the attackers' domain.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$apply = in_array('--apply', $argv, true);
$undo = in_array('--undo', $argv, true);
ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
require_once $ROOT . '/api/v1/cms/blog-engine-lib.php';
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("No database connection.\n");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$posts = [];
foreach (['december-2026.json' => 8, 'january-2027.json' => 13] as $file => $want) {
    $x = json_decode((string)@file_get_contents(__DIR__ . '/' . $file), true);
    if (!is_array($x) || count($x) !== $want) exit("{$file} is missing or damaged. Nothing was changed.\n");
    $posts = array_merge($posts, $x);
}
$now = gmdate('Y-m-d H:i:s');
$slugs = array_column($posts, 'slug');

if ($undo) {
    $n = 0;
    foreach ($slugs as $s) { $st = $pdo->prepare("UPDATE blogs SET status = 'draft', updated_at = ? WHERE slug = ? AND status = 'scheduled'"); $st->execute([$now, $s]); $n += $st->rowCount(); }
    $old = rocBlogGet($pdo, 'blog_plan_before_196', null);
    if (is_array($old)) rocBlogSet($pdo, 'blog_plan', $old);
    exit("Undone: {$n} scheduled post(s) are drafts now" . (is_array($old) ? ', the old topic plan is back' : '') . ".\n");
}

echo "Run On Console - December and January posts" . ($apply ? '' : ' (dry run)') . "\n\n1) New posts, 12:00 Pakistan time:\n";
$todo = [];
foreach ($posts as $p) {
    $st = $pdo->prepare('SELECT status FROM blogs WHERE slug = ? OR LOWER(title) = LOWER(?) LIMIT 1');
    $st->execute([$p['slug'], $p['title']]);
    $have = $st->fetchColumn();
    $clash = $have === false ? rocBlogKeywordClash($pdo, $p['kw'], $p['slug']) : null;
    $past = strtotime($p['date'] . ' 07:00 UTC') < time();
    $say = $have !== false ? "already on the site ({$have})" : ($past ? 'its day has passed: goes live on the next run' : 'will be scheduled');
    if ($clash !== null) $say .= ' - note: close to "' . $clash . '"';
    if ($have === false) $todo[] = $p;
    echo '   ' . (new DateTime($p['date']))->format('D j M') . '  ' . $p['title'] . '  [' . $say . "]\n";
}

$in = implode(',', array_fill(0, count($slugs), '?'));
$st = $pdo->prepare("SELECT id, title, published_at FROM blogs WHERE status = 'scheduled' AND (category IS NULL OR (category <> 'News' AND category NOT LIKE 'Guide%'))
                     AND published_at >= '2026-12-10' AND published_at < '2027-02-01' AND slug NOT IN ({$in})");
$st->execute($slugs);
$oldPosts = $st->fetchAll(PDO::FETCH_ASSOC);
echo "\n2) Old scheduled blog posts that become drafts: " . count($oldPosts) . "\n";
foreach ($oldPosts as $r) echo "   {$r['published_at']}  {$r['title']}\n";

$plan = rocBlogPlan($pdo);
$open = count(array_filter($plan['topics'], function ($t) { return ($t['status'] ?? '') === 'planned'; }));
$done = rocBlogGet($pdo, 'blog_plan_before_196', null) !== null;
echo "\n3) Old topics to skip: " . ($done ? "done before\n" : "{$open}\n");
echo "4) Days: Monday, Wednesday, Friday at 12:00 (now: " . implode(',', rocBlogDays($pdo)) . ' at ' . rocBlogTime($pdo) . ")\n";
$bad = $pdo->query("SELECT id, content FROM blogs WHERE content LIKE '%gskill.cfd%'")->fetchAll(PDO::FETCH_ASSOC);
$bad = array_values(array_filter($bad, function ($r) { return preg_match('#<a\b[^>]*gskill\.cfd#i', (string)$r['content']); }));
echo "5) Posts linking to the attackers' domain: " . count($bad) . "\n";
if (!$apply) exit("\nDry run: nothing changed. Run again with --apply.\n");

echo "\n";
foreach ($oldPosts as $r) $pdo->prepare("UPDATE blogs SET status = 'draft', updated_at = ? WHERE id = ? AND status = 'scheduled'")->execute([$now, $r['id']]);
if (!$done) {
    rocBlogSet($pdo, 'blog_plan_before_196', $plan);
    foreach ($plan['topics'] as &$t) if (($t['status'] ?? '') === 'planned') { $t['status'] = 'skipped'; unset($t['manual']); }
    unset($t);
    rocBlogSet($pdo, 'blog_plan', $plan);
}
rocBlogSet($pdo, 'ai_pause_until', '2026-12-14');
rocBlogSet($pdo, 'blog_days', [1, 3, 5]);
rocBlogSet($pdo, 'blog_times', ['12:00']);
foreach ($bad as $r) $pdo->prepare('UPDATE blogs SET content = ? WHERE id = ?')->execute([preg_replace('#<a\b[^>]*gskill\.cfd[^>]*>(.*?)</a>#is', '$1', (string)$r['content']), $r['id']]);

$cols = rocBlogCols($pdo, 'blogs');
foreach ($todo as $p) {
    try {
        $content = rocBlogBuyBoxes($pdo, rocCmsSanitizeHtml($p['html']), null);
        $words = count(preg_split('/\s+/u', rocCmsTextFromHtml($content)) ?: []);
        try { $image = rocBlogMakeCover($pdo, $ROOT, $p['slug'], $p['title'], $p['cat'], null, $p['img'], $p['title']); }
        catch (\Throwable $e) { $image = ''; echo '   (no cover yet: ' . $e->getMessage() . ")\n"; }
        $row = ['id' => 'blog-' . bin2hex(random_bytes(4)), 'title' => $p['title'], 'slug' => $p['slug'], 'excerpt' => $p['ex'], 'content' => $content, 'category' => $p['cat'],
                'author_name' => ROC_BLOG_AUTHOR, 'image' => $image, 'image_alt' => $p['title'], 'meta_title' => $p['mt'], 'meta_description' => $p['md'], 'focus_keyword' => $p['kw'],
                'read_time' => max(1, (int)ceil($words / 200)) . ' min read', 'status' => 'scheduled', 'version' => 1, 'published_at' => $p['date'] . ' 07:00:00',
                'content_modified_at' => $now, 'created_at' => $now, 'updated_at' => $now, 'og_title' => $p['mt'], 'og_description' => $p['md'], 'og_image' => $image, 'og_type' => 'article',
                'twitter_card' => 'summary_large_image', 'twitter_title' => $p['mt'], 'twitter_description' => $p['md'], 'twitter_image' => $image, 'is_noindex' => 0, 'is_nofollow' => 0];
        $row = array_filter($row, function ($k) use ($cols) { return in_array($k, $cols, true); }, ARRAY_FILTER_USE_KEY);
        $pdo->prepare('INSERT INTO blogs (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        rocBlogLog($pdo, ['id' => $row['id'], 'title' => $p['title'], 'slug' => $p['slug'], 'publish_at' => $row['published_at'], 'words' => $words, 'by' => 'Deploy 196', 'stage' => '', 'cluster' => '']);
        echo "   Scheduled: {$p['title']} ({$words} words)\n";
    } catch (\Throwable $e) { echo "   FAILED: {$p['title']}: " . $e->getMessage() . "\n"; }
}
$st = $pdo->prepare("SELECT COUNT(*) FROM blogs WHERE status IN ('scheduled', 'published') AND slug IN ({$in})");
$st->execute($slugs);
echo "\nDone: " . (int)$st->fetchColumn() . " of " . count($posts) . " posts are scheduled or live. See them in CMS > Updates.\n";
