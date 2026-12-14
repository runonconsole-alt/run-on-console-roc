<?php
/**
 * Run On Console — news agent endpoint (Deploy 206). Claude writes the news on the owner's PC and sends it here.
 *
 * Every request needs the header  X-ROC-Agent-Token: <token>  (the same token as the blog agent, made in CMS > Blog agent;
 * only its SHA-256 is stored).
 *
 * GET  /api/v1/news-agent.php           the last 40 news stories, so the same story is not written twice
 * POST /api/v1/news-agent.php           {title, focus_keyword, meta_title, meta_description, excerpt, content_html,
 *                                         image_prompt, image_alt?, sources: [{title, link, src, official?}]}
 *      Published at once in the News category with the "Verified by N sources" box. At least 2 sources from
 *      2 different sites are needed. The cover picture is made by the server's image AI (Cloudflare).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/cms/blog-engine-lib.php';
require_once __DIR__ . '/cms/news-engine-lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function newsAgentOut(int $code, array $d): void { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); exit; }

$pdo = getDBConnection();
if (!$pdo) newsAgentOut(503, ['success' => false, 'error' => 'Database unavailable.']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ROOT = dirname(__DIR__, 2);

$hash = rocLayerSettingGet($pdo, 'blog_agent_token_hash');
$given = (string)($_SERVER['HTTP_X_ROC_AGENT_TOKEN'] ?? '');
if ($hash === null || $hash === '' || $given === '' || !hash_equals($hash, hash('sha256', $given))) {
    usleep(300000);
    newsAgentOut(401, ['success' => false, 'error' => 'Agent token missing or wrong. Make one in CMS > Blog agent.']);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $rows = $pdo->query("SELECT title, slug, published_at FROM blogs WHERE category = 'News' AND status = 'published' ORDER BY published_at DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC);
    newsAgentOut(200, ['success' => true, 'now_utc' => gmdate('c'),
        'recent_news' => array_map(function ($r) { return ['title' => $r['title'], 'url' => 'https://runonconsole.com/news/' . $r['slug'] . '/', 'published' => $r['published_at']]; }, $rows)]);
}

$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) newsAgentOut(400, ['success' => false, 'error' => 'Send JSON.']);

$items = []; $hosts = []; $official = false;
foreach ((array)($in['sources'] ?? []) as $s) {
    $link = trim((string)($s['link'] ?? ''));
    $host = strtolower((string)parse_url($link, PHP_URL_HOST));
    if (!preg_match('#^https://#i', $link) || $host === '') continue;
    $host = preg_replace('/^www\./', '', $host);
    $items[] = ['title' => mb_substr(trim(strip_tags((string)($s['title'] ?? ''))), 0, 200) ?: $host, 'link' => $link,
                'src' => mb_substr(trim(strip_tags((string)($s['src'] ?? ''))), 0, 80) ?: $host, 'official' => !empty($s['official'])];
    $hosts[$host] = true;
    if (!empty($s['official'])) $official = true;
}
if (count($hosts) < 2) newsAgentOut(422, ['success' => false, 'error' => 'At least 2 sources from 2 different sites are needed (https links).']);
$st = $pdo->prepare("SELECT COUNT(*) FROM blogs WHERE category = 'News' AND LOWER(title) = LOWER(?)");
$st->execute([trim((string)($in['title'] ?? ''))]);
if ((int)$st->fetchColumn() > 0) newsAgentOut(422, ['success' => false, 'error' => 'A news story with this title already exists.']);

$c = ['sources' => count($hosts), 'official' => $official, 'items' => $items,
      'match' => rocNewsMatch($pdo, (string)($in['title'] ?? '') . ' ' . (string)($in['excerpt'] ?? '') . ' ' . (string)($in['focus_keyword'] ?? ''))];
$r = rocNewsCreate($pdo, $ROOT, $in, $c, 'Claude');
if (!$r['ok']) newsAgentOut(422, ['success' => false, 'error' => 'Fix the listed problems and send again.', 'errors' => $r['errors']]);
try { rocNewsToBar($pdo, $ROOT, $r['title'], '/news/' . $r['slug'] . '/'); } catch (\Throwable $e) {}
try { rocNotifyNews($pdo, $r, $c); } catch (\Throwable $e) {}
unset($r['ok']);
newsAgentOut(201, ['success' => true] + $r);
