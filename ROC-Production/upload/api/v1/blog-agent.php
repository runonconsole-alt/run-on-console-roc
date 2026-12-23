<?php
/**
 * Run On Console — blog agent endpoint (the writer that runs on the owner's PC).
 *
 * Every request needs the header  X-ROC-Agent-Token: <token>  (made in CMS > Blog agent;
 * only its SHA-256 is stored, in cms_settings.blog_agent_token_hash).
 *
 * GET  /api/v1/blog-agent.php?action=context
 *      writer (server | pc | off), free_slots, brief (the next topic from the content plan:
 *      cluster, funnel stage, keywords, the internal links it must carry), recent posts.
 *      When writer is "server" the server writes the posts itself (Gemini) and the PC stops.
 * POST /api/v1/blog-agent.php
 *      {title, focus_keyword, meta_title, meta_description, excerpt, category,
 *       content_html, image_alt?, publish_at, topic_id}
 *      Saved as "scheduled"; the server cron publishes it at that time.
 *
 * The plan, links and checks live in cms/blog-engine-lib.php.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/cms/blog-engine-lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function agentOut(int $code, array $d): void { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); exit; }

$pdo = getDBConnection();
if (!$pdo) agentOut(503, ['success' => false, 'error' => 'Database unavailable.']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ROOT = dirname(__DIR__, 2);

/* ------------------------------------------------------------------ auth */
$hash = rocLayerSettingGet($pdo, 'blog_agent_token_hash');
$given = (string)($_SERVER['HTTP_X_ROC_AGENT_TOKEN'] ?? '');
if ($hash === null || $hash === '' || $given === '' || !hash_equals($hash, hash('sha256', $given))) {
    usleep(300000);
    agentOut(401, ['success' => false, 'error' => 'Agent token missing or wrong. Make one in CMS > Blog agent.']);
}

/* ------------------------------------------- existing pages (Deploy 219) */
/*
 * The traffic drop of 13 December 2026: the pages that had Google clicks get better titles, descriptions,
 * content and internal links. These actions work whoever writes the new posts (server, PC or off).
 *
 * GET  ?action=post&slug=X     one post (blog, news or guide) with its content
 * GET  ?action=layer           the meta overrides and noindex rules of CMS > Metas / Settings > Noindex
 * POST {action:'update', slug, meta_title?, meta_description?, excerpt?, content_html?}
 *      The old version goes to cms_revisions first (CMS > post > History can put it back).
 * POST {action:'meta', items:{"/path/": {title, description}}}   merged into CMS > Metas; empty title and
 *      description remove an override.
 * POST {action:'noindex', add:["/path/"], remove:["/path/"]}       CMS > Settings > Noindex
 * Both layer changes are kept 30 days in the CMS history like a change made in the CMS.
 */
$action = (string)($_GET['action'] ?? '');
$in = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) agentOut(400, ['success' => false, 'error' => 'Send JSON.']);
    $action = (string)($in['action'] ?? '');
}
$agentSession = ['username' => 'blog agent'];

if ($action === 'post' && $in === null) {
    $st = $pdo->prepare("SELECT id, title, slug, category, status, excerpt, content, meta_title, meta_description, version,
                                published_at, content_modified_at FROM blogs WHERE slug = ? AND status <> 'archived' LIMIT 1");
    $st->execute([(string)($_GET['slug'] ?? '')]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) agentOut(404, ['success' => false, 'error' => 'No post with that slug.']);
    agentOut(200, ['success' => true, 'post' => $p]);
}

if ($action === 'layer' && $in === null) {
    $L = rocLayerFromDb($pdo, $ROOT);
    agentOut(200, ['success' => true, 'meta' => (object)$L['meta'], 'noindex' => $L['noindex']]);
}

if ($action === 'update') {
    $st = $pdo->prepare("SELECT * FROM blogs WHERE slug = ? AND status <> 'archived' LIMIT 1");
    $st->execute([(string)($in['slug'] ?? '')]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) agentOut(404, ['success' => false, 'error' => 'No post with that slug.']);
    $set = []; $err = [];
    if (isset($in['meta_title'])) {
        $t = trim((string)$in['meta_title']);
        if (mb_strlen($t) < 20 || mb_strlen($t) > 65) $err[] = 'meta_title must be 20-65 characters.'; else $set['meta_title'] = $t;
    }
    if (isset($in['meta_description'])) {
        $d = trim((string)$in['meta_description']);
        if (mb_strlen($d) < 70 || mb_strlen($d) > 165) $err[] = 'meta_description must be 70-165 characters.'; else $set['meta_description'] = $d;
    }
    if (isset($in['excerpt'])) $set['excerpt'] = mb_substr(trim((string)$in['excerpt']), 0, 600);
    if (isset($in['content_html'])) {
        $c = trim((string)$in['content_html']);
        // Same limits as a new post: real text, no scripts or frames.
        if (str_word_count(strip_tags($c)) < 300) $err[] = 'content_html needs at least 300 words.';
        elseif (preg_match('#<\s*(script|iframe|object|embed|form)\b#i', $c) || preg_match('#\son[a-z]+\s*=#i', $c)) $err[] = 'content_html may not hold scripts, frames, forms or on* attributes.';
        else $set['content'] = $c;
    }
    if ($err) agentOut(422, ['success' => false, 'error' => 'Fix the listed fields and send again.', 'errors' => $err]);
    if (!$set) agentOut(422, ['success' => false, 'error' => 'Nothing to change.']);
    $now = gmdate('Y-m-d H:i:s');
    $cols = rocBlogCols($pdo, 'blogs');
    // The share cards follow the new title and description.
    if (isset($set['meta_title'])) foreach (['og_title', 'twitter_title'] as $c) if (in_array($c, $cols, true)) $set[$c] = $set['meta_title'];
    if (isset($set['meta_description'])) foreach (['og_description', 'twitter_description'] as $c) if (in_array($c, $cols, true)) $set[$c] = $set['meta_description'];
    // Only a content change is a new "Updated" date for readers and Google.
    if (isset($set['content'])) $set['content_modified_at'] = $now;
    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO cms_revisions (content_type, content_id, version_num, data_json, created_by, created_at) VALUES ('blog', ?, ?, ?, NULL, ?)")
        ->execute([$p['id'], (int)$p['version'], json_encode(['before_agent_update' => true] + array_intersect_key($p, $set + ['title' => 1]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $now]);
    $pdo->prepare('UPDATE blogs SET ' . implode(' = ?, ', array_keys($set)) . ' = ?, version = version + 1, updated_at = ? WHERE id = ?')
        ->execute(array_merge(array_values($set), [$now, $p['id']]));
    $pdo->prepare("INSERT INTO cms_cache_queue (content_type, content_id, target_version_id, action, status, created_at) VALUES ('blog', ?, ?, 'purge_and_prerender', 'pending', ?)")
        ->execute([$p['id'], (int)$p['version'] + 1, $now]);
    $pdo->commit();
    if (function_exists('logCmsAudit')) logCmsAudit('cms_blog_agent_update', 'blog', $p['id'], ['fields' => array_keys($set)]);
    agentOut(200, ['success' => true, 'slug' => $p['slug'], 'changed' => array_keys($set), 'version' => (int)$p['version'] + 1]);
}

if ($action === 'meta' || $action === 'noindex') {
    $L = rocLayerFromDb($pdo, $ROOT);
    $okPath = function ($x) { return is_string($x) && preg_match('#^/[a-z0-9/_*.-]*$#i', $x) && strpos($x, '..') === false && strlen($x) < 200; };
    if ($action === 'meta') {
        $before = (array)$L['meta']; $after = $before; $n = 0;
        foreach ((array)($in['items'] ?? []) as $path => $m) {
            if (!$okPath($path) || strpos($path, '*') !== false || !is_array($m)) agentOut(422, ['success' => false, 'error' => 'Bad path: ' . $path]);
            $t = trim((string)($m['title'] ?? '')); $d = trim((string)($m['description'] ?? ''));
            if ($t === '' && $d === '') { unset($after[$path]); $n++; continue; }
            if (mb_strlen($t) > 65 || mb_strlen($d) > 165) agentOut(422, ['success' => false, 'error' => 'Too long (title 65, description 165): ' . $path]);
            $after[$path] = ['title' => $t, 'description' => $d]; $n++;
        }
        if (!$n) agentOut(422, ['success' => false, 'error' => 'Nothing to change.']);
        rocLayerSave($pdo, $ROOT, 'meta', $after, null);
        rocHistAdd($ROOT, 'meta', 'meta', 'Metas (blog agent, ' . $n . ' pages)', $before, $after, $agentSession);
        agentOut(200, ['success' => true, 'changed' => $n, 'overrides' => count($after)]);
    }
    $before = array_values((array)$L['noindex']);
    $add = array_values(array_filter((array)($in['add'] ?? []), $okPath));
    $rem = array_values(array_filter((array)($in['remove'] ?? []), $okPath));
    if (in_array('/', $add, true) || in_array('/*', $add, true)) agentOut(422, ['success' => false, 'error' => 'The home page and the whole site cannot be noindexed here.']);
    $after = array_values(array_unique(array_merge(array_diff($before, $rem), $add)));
    if ($after === $before) agentOut(422, ['success' => false, 'error' => 'Nothing to change.']);
    rocLayerSave($pdo, $ROOT, 'noindex', $after, null);
    rocHistAdd($ROOT, 'noindex', 'noindex', 'Noindex (blog agent)', $before, $after, $agentSession);
    agentOut(200, ['success' => true, 'rules' => count($after), 'added' => count(array_diff($after, $before)), 'removed' => count(array_diff($before, $after))]);
}
if ($action !== '' && $action !== 'context') agentOut(400, ['success' => false, 'error' => 'Unknown action: ' . $action]);

/* --------------------------------------------------------------- context */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $slots = [];
    foreach (rocBlogFreeSlots($pdo) as $utc => $label) $slots[] = ['publish_at' => str_replace(' ', 'T', $utc) . 'Z', 'label' => $label];
    $brief = rocBlogBrief($pdo);
    $S = rocBlogSite($pdo);
    agentOut(200, ['success' => true, 'site' => 'https://runonconsole.com', 'now_utc' => gmdate('c'),
        'writer' => rocBlogEngine($pdo), 'free_slots' => $slots, 'brief' => $brief,
        'instructions' => $brief && $slots ? rocBlogPrompt($brief, $slots[0]['publish_at']) : '',
        'recent_posts' => array_slice(array_values(array_map(function ($b) { return ['title' => $b['title'], 'url' => $b['url'], 'status' => $b['status']]; }, $S['posts'])), 0, 60)]);
}

/* ----------------------------------------------------------------- create */
$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) agentOut(400, ['success' => false, 'error' => 'Send JSON.']);
if (rocBlogEngine($pdo) !== 'pc') agentOut(409, ['success' => false, 'error' => 'The PC writer is switched off in CMS > Blog agent (the server writes the posts).']);
$r = rocBlogCreate($pdo, $ROOT, $in, 'pc');
if (!$r['ok']) agentOut(422, ['success' => false, 'error' => 'Fix the listed fields and send again.', 'errors' => $r['errors']]);
unset($r['ok']);
agentOut(201, ['success' => true] + $r);
