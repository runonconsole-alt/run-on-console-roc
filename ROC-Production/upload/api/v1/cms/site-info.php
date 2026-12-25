<?php
/**
 * Run On Console (ROC) — CMS > Website info (administrators)
 *
 * GET  what the website is built with, what each part is for, when it was made, the tools
 *      connected to it (with a live status from the saved settings) and every deploy
 *      (roc-releases/deploy-NN.json next to public_html). Read-only; no key is ever shown.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/news-engine-lib.php';

requireCmsAdmin();
$pdo = getDBConnection();
if (!$pdo) rocCmsDeny(503, 'Database connection unavailable.');

$ROOT = dirname(__DIR__, 3);
$g = function (string $k) use ($pdo): string { try { return trim((string)rocLayerSettingGet($pdo, $k)); } catch (\Throwable $e) { return ''; } };
$ago = function (string $utc): string {
    if ($utc === '') return '';
    $t = strtotime(preg_replace('/\s*\(.*$/', '', $utc) . ' UTC');
    if (!$t) return '';
    $d = time() - $t;
    return $d < 3600 ? max(1, (int)($d / 60)) . ' min ago' : ($d < 172800 ? (int)($d / 3600) . ' hours ago' : (int)($d / 86400) . ' days ago');
};

/* ---------------------------------------------------------------- history */
$history = [];
foreach (glob(dirname($ROOT) . '/roc-releases/deploy-*.json') ?: [] as $f) {
    $r = json_decode((string)file_get_contents($f), true);
    if (is_array($r) && isset($r['deploy'])) $history[] = ['deploy' => (int)$r['deploy'], 'date' => (string)($r['date'] ?? ''), 'title' => (string)($r['title'] ?? '')];
}
usort($history, function ($a, $b) { return $b['deploy'] <=> $a['deploy']; });

/* ------------------------------------------------------------------ counts */
$count = function (string $sql) use ($pdo): int { try { return (int)$pdo->query($sql)->fetchColumn(); } catch (\Throwable $e) { return 0; } };
// Deploy 237: products left the site in Deploy 220 (410), so they are no longer counted; guides are counted apart.
$guides = $count("SELECT COUNT(*) FROM blogs WHERE status = 'published' AND category REGEXP '^guides?( *:.*)?$'");
$blogs = $count("SELECT COUNT(*) FROM blogs WHERE status = 'published' AND (category IS NULL OR category <> 'News')") - $guides;
$news = $count("SELECT COUNT(*) FROM blogs WHERE status = 'published' AND category = 'News'");
$plats = $count("SELECT COUNT(*) FROM gaming_categories WHERE status = 'published'");

$facts = [
    ['Address', 'https://runonconsole.com'],
    ['What it is', 'ROC (Run On Console): an independent gaming and PC site with a free "Can I run it" game checker for 3,400+ games, an FPS checker, a bottleneck calculator and other PC tools, gaming platform guides, blogs, guides and news. No affiliate links since Deploy 220; it earns from ads and clearly labelled sponsored posts.'],
    ['Founded', '2026 (Lahore, Pakistan); updated with every deploy below.'],
    ['Latest deploy', $history ? '#' . $history[0]['deploy'] . ' on ' . $history[0]['date'] . ': ' . $history[0]['title'] : 'unknown'],
    ['Content now', "{$blogs} blog posts · {$guides} guides · {$news} news stories · {$plats} gaming platforms"],
    ['Hosting', 'cPanel shared hosting (LiteSpeed web server, PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . ', MySQL); files in /home2/runoncon/public_html'],
    ['Code', 'GitHub repository runonconsole-alt/run-on-console-roc (every change is a pull request, deployed as a zip)'],
];

$stack = [
    ['name' => 'React 18', 'purpose' => 'The look and the interactive parts of the main pages (home, "Can I run it" checker, platforms).'],
    ['name' => 'Vite 5', 'purpose' => 'Builds the React code into fast static files and prerenders every page to HTML for Google.'],
    ['name' => 'Tailwind CSS 3', 'purpose' => 'The design (colours, spacing, layout on phones and computers).'],
    ['name' => 'Lucide icons', 'purpose' => 'The icons in the menus, cards and buttons.'],
    ['name' => 'PHP renderers', 'purpose' => 'product-render.php, blog-render.php, category-render.php, page-render.php and sitemap-render.php build product, blog, news, platform and CMS pages straight from the database, so a change in the CMS is live at once.'],
    ['name' => 'MySQL database', 'purpose' => 'Products, categories, blog posts, news, pages, CMS users, settings and messages.'],
    ['name' => 'This CMS', 'purpose' => 'A one-file admin app (cms/index.html) with its API in api/v1/cms/: content, site builder, menus, metas, sitemap, analytics, blog and news writer.'],
    ['name' => 'Cron jobs (cPanel)', 'purpose' => 'cli-blog-scheduler.php runs every few minutes on the server: publishes the scheduled posts at their time (written ahead by Claude), makes their cover pictures and sends the email alerts. No PC needed.'],
    ['name' => 'roc-nav.js', 'purpose' => 'The header search box and the menu from the CMS, on every page.'],
    ['name' => '.htaccess (LiteSpeed)', 'purpose' => 'Clean addresses (/products/..., /blogs/..., /news/...), redirects, HTTPS and security rules.'],
    ['name' => 'GD image library', 'purpose' => 'Draws the blog and news cover pictures (title + product photo).'],
];

/* ------------------------------------------------------------------- tools */
$bstate = rocBlogGet($pdo, 'blog_engine_state', []); $bstate = is_array($bstate) ? $bstate : [];
$nstate = rocNewsState($pdo);
$nset = rocNewsSettings($pdo);
// Deploy 237: what really runs now (Claude writes ahead, the cron publishes, Claude sends the news).
$one = function (string $sql) use ($pdo): string { try { return (string)$pdo->query($sql)->fetchColumn(); } catch (\Throwable $e) { return ''; } };
$nowLocal = date('Y-m-d H:i:s');
$schedN = $count("SELECT COUNT(*) FROM blogs WHERE status = 'scheduled'");
$schedLast = $one("SELECT MAX(published_at) FROM blogs WHERE status = 'scheduled'");
$schedDays = $schedLast !== '' ? max(0, (int)floor((strtotime($schedLast) - time()) / 86400)) : 0;
$overdue = $count("SELECT COUNT(*) FROM blogs WHERE status = 'scheduled' AND published_at < '" . date('Y-m-d H:i:s', time() - 3600) . "'");
$lastPub = $one("SELECT MAX(published_at) FROM blogs WHERE status = 'published' AND published_at <= '{$nowLocal}'");
$lastNews = $one("SELECT MAX(published_at) FROM blogs WHERE status = 'published' AND category = 'News'");
$newsDays = $lastNews !== '' ? max(0, (int)floor((time() - strtotime($lastNews)) / 86400)) : null;
$lastCover = $one("SELECT image FROM blogs WHERE status = 'published' AND published_at <= '{$nowLocal}' ORDER BY published_at DESC LIMIT 1") !== '';
$imgErrT = !empty($bstate['last_image_error']) ? strtotime(substr((string)$bstate['last_image_error'], 0, 16) . ' UTC') : 0;
$imgErrRecent = $imgErrT && $imgErrT > time() - 7 * 86400;
$ga4 = $g('ga4_property_id'); $gsc = $g('gsc_site_url');
$saKey = false;
if (is_file(dirname($ROOT) . '/roc-google-sa.json')) $saKey = true;
$mail = (string)rocBlogGet($pdo, 'notify_email', '');
$tools = [
    ['name' => 'Claude (writer)', 'url' => '', 'purpose' => 'Writes the blog posts, guides and news ahead of time; they are saved as scheduled and the server publishes each one at its time. Groq and Gemini are off since Deploy 206.',
     'status' => $schedN === 0 ? 'bad' : ($schedDays < 14 ? 'warn' : 'ok'),
     'detail' => $schedN === 0 ? 'Nothing is scheduled: ask Claude for the next batch of posts.' : $schedN . ' posts scheduled, the last on ' . date('j M Y', strtotime($schedLast)) . ' (' . $schedDays . ' days left)' . ($schedDays < 14 ? ': ask Claude for the next batch.' : '.')],
    ['name' => 'Cloudflare Workers AI', 'url' => 'https://dash.cloudflare.com/', 'purpose' => 'Makes a cover picture for posts that have no product photo (FLUX model, free).',
     'status' => rocBlogCf($pdo) ? ($imgErrRecent && !$lastCover ? 'bad' : 'ok') : 'off',
     'detail' => ($lastCover ? 'The newest post has its cover picture.' : 'The newest post has no cover picture.') . ($imgErrRecent ? ' Last problem: ' . $bstate['last_image_error'] : '')],
    ['name' => 'Google Analytics 4', 'url' => 'https://analytics.google.com/', 'purpose' => 'Counts visitors, pages and traffic sources (CMS > Analytics).',
     'status' => $ga4 !== '' && $saKey ? 'ok' : ($ga4 !== '' ? 'bad' : 'off'), 'detail' => $ga4 !== '' ? 'Property ' . $ga4 . ($saKey ? '' : ' (service account key file missing)') : ''],
    ['name' => 'Google Search Console', 'url' => 'https://search.google.com/search-console', 'purpose' => 'Google searches, clicks and positions (CMS > Analytics); sitemaps are submitted here.',
     'status' => $gsc !== '' && $saKey ? 'ok' : ($gsc !== '' ? 'bad' : 'off'), 'detail' => $gsc],
    ['name' => 'Google autocomplete', 'url' => '', 'purpose' => 'Finds the keywords people really search, for blog titles and links (free, no key).', 'status' => function_exists('curl_init') ? 'ok' : 'bad', 'detail' => ''],
    ['name' => 'News (Claude news agent)', 'url' => '', 'purpose' => 'Claude writes the news from 2+ trusted sources and sends it to /api/v1/news-agent.php (needs the agent token from CMS > Updates writer). The old RSS news writer is off.',
     'status' => $newsDays === null ? 'off' : ($newsDays > 10 ? 'warn' : 'ok'),
     'detail' => $newsDays === null ? 'No news story yet.' : 'Last news story ' . $newsDays . ' days ago' . ($newsDays > 10 ? ': the agent needs a new token in CMS > Updates writer to send news again.' : '.')],
    ['name' => 'Email alerts', 'url' => '', 'purpose' => 'Emails you when a blog post or a news story goes live (server mail).',
     'status' => $mail !== '' ? (strpos((string)($nstate['last_email'] ?? ''), 'failed') !== false ? 'bad' : 'ok') : 'off',
     'detail' => $mail !== '' ? 'To ' . $mail . (!empty($nstate['last_email']) ? '. Last email ' . $ago((string)$nstate['last_email']) . '.' : '') : 'Set an address in CMS > Blog & news writer > News.'],
    ['name' => 'Server cron', 'url' => '', 'purpose' => 'Runs the scheduler every few minutes: it publishes each scheduled post at its time.',
     'status' => $overdue > 0 ? 'bad' : ($lastPub !== '' ? 'ok' : 'unknown'),
     'detail' => $overdue > 0 ? $overdue . ' scheduled post(s) are more than an hour late: the cron job in cPanel may have stopped.' : ($lastPub !== '' ? 'On time. Last post published ' . $ago(gmdate('Y-m-d H:i:s', strtotime($lastPub))) . '.' : '')],
    ['name' => 'GitHub', 'url' => 'https://github.com/runonconsole-alt/run-on-console-roc', 'purpose' => 'Keeps all the code and every change (pull requests).', 'status' => 'unknown', 'detail' => ''],
];

echo json_encode(['success' => true, 'facts' => $facts, 'stack' => $stack, 'tools' => $tools, 'history' => $history], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
