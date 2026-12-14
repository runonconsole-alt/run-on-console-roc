<?php
/**
 * Run On Console — Claude writes the guides and the news, Groq stops (Deploy 206).
 *
 *   php cli-claude-writers.php           dry run: shows what would change
 *   php cli-claude-writers.php --apply   does it
 *   php cli-claude-writers.php --undo    the guides that are not live yet become drafts and the Groq writers come back
 *
 * Owner, 14 December 2026: "Groq nahi, tum karo ge sab". So:
 *   1. the Thursday guides from 17 December 2026 to 28 January 2027 are already written (guides-2027.json) and saved as
 *      "scheduled" for 12:00 Pakistan time; the scheduler cron publishes them. Only the cover picture is made by AI
 *      (Cloudflare, as for the blog posts), not by Groq;
 *   2. the Groq guide writer, the Groq news writer and the server blog writer are switched off (their settings are
 *      kept in cms_settings writers_before_206 for --undo);
 *   3. the news is written by Claude every weekend and sent with /api/v1/news-agent.php (same token as the blog agent).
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
$guides = json_decode((string)@file_get_contents(__DIR__ . '/guides-2027.json'), true);
if (!is_array($guides) || count($guides) !== 7) exit("guides-2027.json is missing or damaged. Nothing was changed.\n");
$now = gmdate('Y-m-d H:i:s');
$slugs = array_column($guides, 'slug');

if ($undo) {
    $n = 0;
    foreach ($slugs as $s) { $st = $pdo->prepare("UPDATE blogs SET status = 'draft', updated_at = ? WHERE slug = ? AND status = 'scheduled'"); $st->execute([$now, $s]); $n += $st->rowCount(); }
    $old = rocBlogGet($pdo, 'writers_before_206', null);
    if (is_array($old)) foreach ($old as $k => $v) rocBlogSet($pdo, $k, $v);
    exit("Undone: {$n} scheduled guide(s) are drafts now" . (is_array($old) ? ', the old writer settings are back' : '') . ".\n");
}

echo "Run On Console - Claude writes the guides and the news" . ($apply ? '' : ' (dry run)') . "\n\n1) Guides, Thursday 12:00 Pakistan time:\n";
$todo = [];
foreach ($guides as $g) {
    $st = $pdo->prepare('SELECT status FROM blogs WHERE slug = ? OR LOWER(title) = LOWER(?) LIMIT 1');
    $st->execute([$g['slug'], $g['title']]);
    $have = $st->fetchColumn();
    $clash = $have === false ? rocBlogKeywordClash($pdo, $g['kw'], $g['slug']) : null;
    $past = strtotime($g['date'] . ' 07:00 UTC') < time();
    $say = $have !== false ? "already on the site ({$have})" : ($past ? 'its day has passed: goes live on the next run' : 'will be scheduled');
    if ($clash !== null) $say .= ' - note: close to "' . $clash . '"';
    if ($have === false) $todo[] = $g;
    echo '   ' . (new DateTime($g['date']))->format('D j M') . '  ' . $g['title'] . '  [' . $say . "]\n";
}
$in = implode(',', array_fill(0, count($slugs), '?'));
$st = $pdo->prepare("SELECT id, title, published_at FROM blogs WHERE status = 'scheduled' AND category LIKE 'Guide%' AND published_at >= '2026-12-14' AND slug NOT IN ({$in})");
$st->execute($slugs);
$oldGuides = $st->fetchAll(PDO::FETCH_ASSOC);
echo "\n2) Guides scheduled by Groq that become drafts: " . count($oldGuides) . "\n";
foreach ($oldGuides as $r) echo "   {$r['published_at']}  {$r['title']}\n";
$keys = ['guide_writer', 'news_settings', 'blog_engine'];
$cur = [];
foreach ($keys as $k) $cur[$k] = rocBlogGet($pdo, $k, null);
$gw = is_array($cur['guide_writer']) ? $cur['guide_writer'] : [];
$ns = is_array($cur['news_settings']) ? $cur['news_settings'] : [];
echo "3) Groq guide writer: " . (array_key_exists('on', $gw) && empty($gw['on']) ? 'off already' : 'on, will be switched off') . "\n";
echo "4) Groq news writer: " . (!empty($ns['on']) ? 'on, will be switched off' : 'off already') . "\n";
echo "5) Server blog writer: " . (string)($cur['blog_engine'] ?? 'pc') . " -> off\n";
if (!$apply) exit("\nDry run: nothing changed. Run again with --apply.\n");

echo "\n";
foreach ($oldGuides as $r) $pdo->prepare("UPDATE blogs SET status = 'draft', updated_at = ? WHERE id = ? AND status = 'scheduled'")->execute([$now, $r['id']]);
if (rocBlogGet($pdo, 'writers_before_206', null) === null) rocBlogSet($pdo, 'writers_before_206', array_filter($cur, function ($v) { return $v !== null; }));
$gw['on'] = false; rocBlogSet($pdo, 'guide_writer', $gw);
$ns['on'] = false; rocBlogSet($pdo, 'news_settings', $ns);
rocBlogSet($pdo, 'blog_engine', 'off');

$cols = rocBlogCols($pdo, 'blogs');
foreach ($todo as $g) {
    try {
        $content = rocCmsSanitizeHtml($g['html']);
        $words = count(preg_split('/\s+/u', rocCmsTextFromHtml($content)) ?: []);
        try { $image = rocBlogMakeCover($pdo, $ROOT, $g['slug'], $g['title'], 'Guides', null, $g['img'], $g['title']); }
        catch (\Throwable $e) { $image = ''; echo '   (no cover yet: ' . $e->getMessage() . ")\n"; }
        $row = ['id' => 'blog-' . bin2hex(random_bytes(4)), 'title' => $g['title'], 'slug' => $g['slug'], 'excerpt' => $g['ex'], 'content' => $content, 'category' => 'Guides: ' . $g['type'],
                'author_name' => ROC_BLOG_AUTHOR, 'image' => $image, 'image_alt' => $g['title'], 'meta_title' => $g['mt'], 'meta_description' => $g['md'], 'focus_keyword' => $g['kw'],
                'read_time' => max(1, (int)ceil($words / 200)) . ' min read', 'status' => 'scheduled', 'version' => 1, 'published_at' => $g['date'] . ' 07:00:00',
                'content_modified_at' => $now, 'created_at' => $now, 'updated_at' => $now, 'og_title' => $g['mt'], 'og_description' => $g['md'], 'og_image' => $image, 'og_type' => 'article',
                'twitter_card' => 'summary_large_image', 'twitter_title' => $g['mt'], 'twitter_description' => $g['md'], 'twitter_image' => $image, 'is_noindex' => 0, 'is_nofollow' => 0];
        $row = array_filter($row, function ($k) use ($cols) { return in_array($k, $cols, true); }, ARRAY_FILTER_USE_KEY);
        $pdo->prepare('INSERT INTO blogs (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        echo "   Scheduled: {$g['title']} ({$words} words)\n";
    } catch (\Throwable $e) { echo "   FAILED: {$g['title']}: " . $e->getMessage() . "\n"; }
}
$st = $pdo->prepare("SELECT COUNT(*) FROM blogs WHERE status IN ('scheduled', 'published') AND slug IN ({$in})");
$st->execute($slugs);
echo "\nDone: " . (int)$st->fetchColumn() . " of " . count($guides) . " guides are scheduled or live. Groq writes nothing now.\n";
