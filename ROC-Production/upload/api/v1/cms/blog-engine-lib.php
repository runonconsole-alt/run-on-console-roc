<?php
/**
 * Run On Console (ROC) — the blog engine: content plan, internal links and writers.
 *
 * Used by:
 *   api/v1/blog-agent.php            the writer on the PC (Claude app) asks for the next topic and posts
 *   api/v1/cms/blog-agent-admin.php  CMS > Blog agent (plan, writer, times, log)
 *   api/v1/cron/cli-blog-scheduler.php
 *       every 10 minutes: publishes due posts, refreshes their "Keep reading" links and,
 *       when the writer is "server", writes the next post with Google Gemini (free key).
 *       Nothing on the PC is needed then, and no Claude subscription.
 *
 * Content plan (cms_settings.blog_plan):
 *   {pillars: [{id, name, url, kind}], topics: [{id, pillar, stage: tofu|mofu|bofu, title,
 *    keyword, secondary[], products[], status: planned|written|skipped, post_id?, slug?}]}
 *   A pillar is a topic cluster: its hub page (a product category, the game checker or
 *   the platform guides) plus every post about it. Each post links up to its hub, across
 *   to its sister posts and down to the products; the hub gets links back from every post.
 *   Topics rotate TOFU (learn) -> MOFU (compare) -> BOFU (buy) so every cluster grows evenly.
 *
 * Server writers: Google Gemini (blog_gemini_key) first, then Groq (blog_groq_key, free, OpenAI-style API)
 * when Gemini is missing or fails. Either key alone is enough.
 *
 * Settings (cms_settings): blog_engine (server | pc | off), blog_gemini_key, blog_gemini_model, blog_groq_key, blog_groq_model,
 *   blog_slots (["16:00","23:00"], Pakistan time), blog_plan, blog_agent_log, blog_engine_state.
 */
if (defined('ROC_BLOG_ENGINE_LIB')) return;
define('ROC_BLOG_ENGINE_LIB', 1);

require_once __DIR__ . '/site-layer-lib.php';
require_once __DIR__ . '/cms-html.php';
require_once __DIR__ . '/seo-check-lib.php';   // Deploy 127: one check for titles and descriptions

const ROC_BLOG_TZ = 'Asia/Karachi';
const ROC_BLOG_SLOTS = ['16:00', '23:00'];
const ROC_BLOG_AUTHOR = 'Omar Abobakar';   // Deploy 149: the owner signs the posts (blog-render.php rocAuthorName)
const ROC_GEMINI_MODEL = 'gemini-2.5-flash';
const ROC_GEMINI_API = 'https://generativelanguage.googleapis.com/v1beta';
const ROC_GROQ_API = 'https://api.groq.com/openai/v1';
const ROC_CF_API = 'https://api.cloudflare.com/client/v4';
const ROC_CF_IMAGE_MODEL = '@cf/black-forest-labs/flux-1-schnell';
/** Groq models to prefer, best first (the first one this key can use is taken). */
const ROC_GROQ_MODELS = ['openai/gpt-oss-120b', 'llama-3.3-70b-versatile', 'moonshotai/kimi-k2-instruct', 'qwen/qwen3-32b', 'llama-3.1-8b-instant'];
const ROC_BLOG_STAGES = ['tofu', 'mofu', 'bofu'];
const ROC_RELATED_H2 = 'Keep reading';
/** The server writer starts this many seconds before each publishing time (2 hours). */
const ROC_WRITER_LEAD = 7200;
/**
 * Review (owner, 2026-10-15): posts written by AI wait at least this long before they go live, so the
 * owner can approve, edit or reject them in CMS > Blog writer; without a decision they go live at their
 * time. News is not held (it gets old). CMS setting blog_review: 'on' (default) or 'off'.
 */
const ROC_BLOG_REVIEW_HOURS = 24;

// Owner, 2026-10-16: no approval step any more (the switch in CMS > Blog writer can turn it on again).
function rocBlogReviewOn(PDO $pdo): bool { return (string)rocBlogGet($pdo, 'blog_review', 'off') === 'on'; }

/**
 * The server writer writes blog posts by itself until this Pakistan date (owner, 2026-10-16: from Monday
 * 19 October the owner writes the blog posts; covers are still made by Cloudflare AI). CMS setting
 * blog_auto_until moves it ('' = no end). News is not affected.
 */
const ROC_BLOG_AUTO_UNTIL = '2026-10-19';
function rocBlogAutoUntil(PDO $pdo): string { $v = rocBlogGet($pdo, 'blog_auto_until', null); return $v === null ? ROC_BLOG_AUTO_UNTIL : (string)$v; }
/**
 * Owner, 2026-10-27: from 1 November 2026 the server writes the blog posts again, on 3 days a week (Monday,
 * Wednesday, Friday), one post a day at the first free publishing time, going on with the plan and every rule
 * above (category rounds, 1,000+ words, buy boxes, internal links) plus the real Google searches (gsc-lib.php).
 * CMS settings: blog_auto_from ('' = do not start again), blog_days ([1, 3, 5]; 1 = Monday ... 7 = Sunday),
 * blog_per_day (1).
 * Owner, 2026-10-27 (Deploy 126): 4 days a week instead, Monday, Wednesday, Friday and Sunday, every week, and each
 * post goes live at exactly 12:00 Pakistan time (ROC_BLOG_TIME, CMS setting blog_time) from blog_auto_from on;
 * the server writes it 2 hours before. Guides have their own days (guide-writer-lib.php) and never take a blog day.
 */
const ROC_BLOG_AUTO_FROM = '2026-11-02';   // Deploy 126: the week of Monday 2 November (was 1 November)
const ROC_BLOG_DAYS = [1, 3, 5, 7];
const ROC_BLOG_PER_DAY = 1;
const ROC_BLOG_TIME = '12:00';
/** Owner, 2026-11-03 (Deploy 158): two posts on every blog day, at 12:00 and 18:00 Pakistan time, each on a new topic. */
const ROC_BLOG_TIMES = ['12:00', '18:00'];
function rocBlogTime(PDO $pdo): string { return implode(' and ', rocBlogTimes($pdo)); }
/** The publishing times of a blog day (CMS setting blog_times, else ROC_BLOG_TIMES). */
function rocBlogTimes(PDO $pdo): array {
    $t = rocBlogGet($pdo, 'blog_times', null);
    $t = is_array($t) ? array_values(array_filter(array_map('strval', $t), function ($x) { return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $x); })) : [];
    sort($t);
    return $t ?: ROC_BLOG_TIMES;
}
function rocBlogAutoFrom(PDO $pdo): string { $v = rocBlogGet($pdo, 'blog_auto_from', null); return $v === null ? ROC_BLOG_AUTO_FROM : (string)$v; }
function rocBlogDays(PDO $pdo): array {
    $d = rocBlogGet($pdo, 'blog_days', null);
    $d = is_array($d) ? array_values(array_unique(array_filter(array_map('intval', $d), function ($x) { return $x >= 1 && $x <= 7; }))) : [];
    return $d ?: ROC_BLOG_DAYS;
}
function rocBlogPerDay(PDO $pdo): int { return max(1, min(6, (int)rocBlogGet($pdo, 'blog_per_day', ROC_BLOG_PER_DAY))); }
/**
 * Owner, 2026-11-05 (Deploy 166): 30 November 2026 is the last day the AI writes blog posts, guides and news and
 * makes cover pictures (it was 15 November, Deploy 145). CMS setting ai_last_day moves it ('' = no end).
 */
// Deploy 193 (owner, 1 December): no end date any more; blogs and guides pause until 15 December (ROC_AI_PAUSE_UNTIL).
const ROC_AI_LAST_DAY = '';
const ROC_AI_PAUSE_UNTIL = '2026-12-15';   // Deploy 188 (owner, 19 November): until the end of December, topics around GTA 6
function rocAiLastDay(PDO $pdo): string { $v = rocBlogGet($pdo, 'ai_last_day', null); return $v === null ? ROC_AI_LAST_DAY : (string)$v; }
function rocAiEnded(PDO $pdo): bool {
    $last = rocAiLastDay($pdo);
    return $last !== '' && (new DateTime('now', new DateTimeZone(ROC_BLOG_TZ)))->format('Y-m-d') > $last;
}

function rocBlogAutoEnded(PDO $pdo): bool {
    if (rocAiEnded($pdo)) return true;
    // Deploy 193 (owner): no blog posts before 15 December (CMS setting ai_pause_until moves it, '' = no pause).
    $pause = (string)rocBlogGet($pdo, 'ai_pause_until', ROC_AI_PAUSE_UNTIL);
    if ($pause !== '' && (new DateTime('now', new DateTimeZone(ROC_BLOG_TZ)))->format('Y-m-d') < $pause) return true;
    $today = (new DateTime('now', new DateTimeZone(ROC_BLOG_TZ)))->format('Y-m-d');
    $from = rocBlogAutoFrom($pdo);
    if ($from !== '' && $today >= $from) return false;
    $u = rocBlogAutoUntil($pdo);
    return $u !== '' && $today >= $u;
}

/** Posts waiting for review: [post id => time it was written], only the ones still scheduled. */
function rocBlogPending(PDO $pdo): array {
    $p = rocBlogGet($pdo, 'blog_review_pending', []);
    $p = is_array($p) ? $p : [];
    if (!$p) return [];
    $in = implode(',', array_fill(0, count($p), '?'));
    $st = $pdo->prepare("SELECT id FROM blogs WHERE status = 'scheduled' AND id IN ({$in})");
    $st->execute(array_keys($p));
    $live = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    $keep = array_intersect_key($p, $live);
    if (count($keep) !== count($p)) rocBlogSet($pdo, 'blog_review_pending', $keep);
    return $keep;
}

function rocBlogPendingSet(PDO $pdo, string $id, bool $on): void {
    $p = rocBlogGet($pdo, 'blog_review_pending', []);
    $p = is_array($p) ? $p : [];
    if ($on) $p[$id] = gmdate('Y-m-d H:i:s'); else unset($p[$id]);
    rocBlogSet($pdo, 'blog_review_pending', $p);
}

/* -------------------------------------------------------------- settings */

function rocBlogGet(PDO $pdo, string $k, $default = null) {
    $v = rocLayerSettingGet($pdo, $k);
    if ($v === null || $v === '') return $default;
    $d = json_decode($v, true);
    return $d === null && $v !== 'null' ? $v : $d;
}
function rocBlogSet(PDO $pdo, string $k, $v, ?int $uid = null): void {
    rocLayerSettingSet($pdo, $k, is_string($v) ? $v : (string)json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $uid);
}
function rocBlogEngine(PDO $pdo): string {
    $e = (string)rocBlogGet($pdo, 'blog_engine', 'pc');
    return in_array($e, ['server', 'pc', 'off'], true) ? $e : 'pc';
}
function rocBlogSlots(PDO $pdo): array {
    $s = rocBlogGet($pdo, 'blog_slots', null);
    $s = is_array($s) ? array_values(array_filter($s, function ($x) { return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$x); })) : [];
    sort($s);
    return $s ?: ROC_BLOG_SLOTS;
}
function rocBlogCols(PDO $pdo, string $t): array {
    try { $st = $pdo->query("SELECT * FROM {$t} LIMIT 0"); } catch (\Throwable $e) { return []; }
    $c = []; for ($i = 0; $i < $st->columnCount(); $i++) $c[] = strtolower((string)$st->getColumnMeta($i)['name']);
    return $c;
}
function rocBlogSlug(string $s): string {
    $s = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s), '-'));
    return trim(substr($s, 0, 90), '-');
}
function rocBlogLog(PDO $pdo, array $entry): void {
    $log = rocBlogGet($pdo, 'blog_agent_log', []);
    $log = is_array($log) ? $log : [];
    array_unshift($log, $entry + ['created' => gmdate('Y-m-d H:i:s')]);
    rocBlogSet($pdo, 'blog_agent_log', array_slice($log, 0, 100));
}

/* ----------------------------------------------------------------- slots */

/**
 * Free slots (UTC 'Y-m-d H:i:s' => label) for today and the next days, after now + 5 minutes: only on the
 * blog days (rocBlogDays) and at most rocBlogPerDay posts a day.
 */
function rocBlogFreeSlots(PDO $pdo, int $days = 7): array {
    $tz = new DateTimeZone(ROC_BLOG_TZ);
    $taken = [];
    // News (CMS > Blog writer > News) has its own limits and does not take a blog time.
    // Guides (category "Guides: ...") have their own days too (Deploy 126).
    $q = $pdo->query("SELECT published_at FROM blogs WHERE status IN ('scheduled', 'published') AND (category IS NULL OR (category <> 'News' AND category NOT LIKE 'Guide%')) AND published_at >= '" . gmdate('Y-m-d H:i:s', time() - 86400) . "'");
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $t) $taken[] = strtotime($t . ' UTC');
    $perDay = rocBlogPerDay($pdo); $blogDays = rocBlogDays($pdo);
    // From the restart day the posts go live at fixed times (12:00 and 18:00, Deploy 158), one post per time.
    $from = rocBlogAutoFrom($pdo);
    $fixed = $from !== '' && (new DateTime('now', $tz))->format('Y-m-d') >= $from;
    $slots = $fixed ? rocBlogTimes($pdo) : rocBlogSlots($pdo);
    if ($fixed) $perDay = count($slots);
    $onDay = [];
    foreach ($taken as $t) { $k = (new DateTime('@' . $t))->setTimezone($tz)->format('Y-m-d'); $onDay[$k] = ($onDay[$k] ?? 0) + 1; }
    $out = [];
    for ($d = 0; $d < $days; $d++) {
        $day = new DateTime('today', $tz);
        $day->modify("+{$d} day");
        if (!in_array((int)$day->format('N'), $blogDays, true)) continue;
        $n = $onDay[$day->format('Y-m-d')] ?? 0;
        foreach ($slots as $hm) {
            if ($n >= $perDay) break;
            $local = new DateTime('today ' . $hm, $tz);
            $local->modify("+{$d} day");
            $ts = $local->getTimestamp();
            if ($ts < time() + 300) continue;
            foreach ($taken as $t) if (abs($t - $ts) < 1800) continue 2;    // a post within 30 min of the slot
            $out[gmdate('Y-m-d H:i:s', $ts)] = $local->format('D j M, H:i') . ' (Pakistan time)';
            $n++;
        }
    }
    return $out;
}

/* ------------------------------------------------------------- site data */

/** Products, product categories, platforms and posts, with their addresses. */
function rocBlogSite(PDO $pdo, bool $fresh = false): array {
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $cats = []; $byName = [];
    if (rocBlogCols($pdo, 'product_categories')) {
        foreach ($pdo->query("SELECT name, slug FROM product_categories WHERE status = 'published' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $cats[$c['slug']] = ['name' => $c['name'], 'slug' => $c['slug'], 'url' => '/category/' . $c['slug'] . '/'];
            $byName[strtolower($c['name'])] = $c['slug'];
        }
    }
    $products = [];
    if (rocBlogCols($pdo, 'products')) {
        foreach ($pdo->query("SELECT title, slug, category, affiliate_amazon FROM products WHERE status = 'published' ORDER BY category, title")->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $cs = $byName[strtolower((string)$p['category'])] ?? (isset($cats[$p['category']]) ? $p['category'] : '');
            $products[$p['slug']] = ['title' => $p['title'], 'url' => '/products/' . $p['slug'] . '/', 'cat' => $cs, 'category' => $p['category'],
                                     'dp' => strpos((string)$p['affiliate_amazon'], '/dp/') !== false];
        }
    }
    $plats = [];
    if (rocBlogCols($pdo, 'gaming_categories')) {
        foreach ($pdo->query("SELECT title, slug FROM gaming_categories WHERE status = 'published'")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $plats[$c['slug']] = ['name' => $c['title'], 'url' => '/gaming-platforms/' . $c['slug'] . '/'];
        }
    }
    $posts = [];
    foreach ($pdo->query("SELECT id, title, slug, status, category, published_at FROM blogs ORDER BY COALESCE(published_at, created_at) DESC")->fetchAll(PDO::FETCH_ASSOC) as $b) {
        $cat = trim((string)$b['category']);
        $posts[$b['id']] = $b + ['url' => (strcasecmp($cat, 'News') === 0 ? '/news/' : (preg_match('/^guides?\s*(:.*)?$/i', $cat) ? '/guides/' : '/blogs/')) . $b['slug'] . '/'];
    }
    return $cache = ['cats' => $cats, 'products' => $products, 'platforms' => $plats, 'posts' => $posts];
}

/* ---------------------------------------------------------- content plan */

/** Words used in topic titles for each product category. */
function rocBlogNouns(string $slug, string $name): array {
    $m = ['gpu' => ['graphics card', 'graphics cards', 'GPU'], 'monitors' => ['gaming monitor', 'gaming monitors', 'monitor'],
          'mice' => ['gaming mouse', 'gaming mice', 'mouse'], 'keyboards' => ['gaming keyboard', 'gaming keyboards', 'keyboard'],
          'audio' => ['gaming headset', 'gaming headsets', 'headset'], 'speakers' => ['PC speakers', 'PC speakers', 'speakers'],
          'cpu' => ['gaming CPU', 'gaming CPUs', 'CPU'], 'ram' => ['RAM kit', 'RAM kits for gaming', 'RAM'], 'cases' => ['PC case', 'PC cases', 'case'],
          'chairs' => ['gaming chair', 'gaming chairs', 'chair'], 'handhelds' => ['gaming handheld', 'gaming handhelds', 'handheld'],
          'laptops' => ['gaming laptop', 'gaming laptops', 'laptop']];
    if (isset($m[$slug])) return $m[$slug];
    $n = strtolower(preg_replace('/\s*\(.*\)$/', '', $name));
    return [rtrim($n, 's'), $n, rtrim($n, 's')];
}

/** Extra learn (TOFU) topics per category: the questions people really search. */
function rocBlogCatExtras(string $slug): array {
    $x = [
        'gpu' => [['How much VRAM do you need for gaming in 2026?', 'how much vram for gaming'], ['Ray tracing explained: is it worth it for gamers?', 'is ray tracing worth it'],
                  ['DLSS vs FSR vs XeSS: upscaling explained', 'dlss vs fsr'], ['How to tell if your GPU is bottlenecked by your CPU', 'gpu bottleneck']],
        'monitors' => [['Refresh rate vs response time: what matters for gaming', 'refresh rate vs response time'], ['OLED vs IPS gaming monitors: which is better?', 'oled vs ips for gaming'],
                       ['1080p vs 1440p vs 4K: which resolution should gamers pick?', '1440p vs 4k gaming'], ['Best monitor settings for gaming, step by step', 'best monitor settings for gaming']],
        'mice' => [['Mouse DPI and polling rate explained for gamers', 'mouse dpi explained'], ['Wired vs wireless gaming mice: is there still a difference?', 'wired vs wireless gaming mouse'],
                   ['Palm, claw or fingertip grip: how to pick a mouse shape', 'mouse grip types'], ['Lightweight gaming mice: why weight matters', 'lightweight gaming mouse']],
        'keyboards' => [['Hall effect vs mechanical switches: what is the difference?', 'hall effect vs mechanical'], ['What is rapid trigger and who needs it?', 'what is rapid trigger'],
                        ['Keyboard sizes explained: full, TKL, 75% and 60%', 'keyboard sizes explained'], ['Linear vs tactile vs clicky switches for gaming', 'linear vs tactile switches']],
        'audio' => [['Open-back vs closed-back headphones for gaming', 'open back vs closed back gaming'], ['Gaming headset or headphones plus a mic?', 'gaming headset vs headphones'],
                    ['Spatial audio for games explained', 'spatial audio gaming'], ['Wireless gaming headsets: latency and battery explained', 'wireless gaming headset latency']],
        'cpu' => [['How many CPU cores do you need for gaming?', 'how many cores for gaming'], ['Intel vs AMD CPUs for gaming: what is the difference?', 'intel vs amd for gaming'],
                  ['What is a CPU bottleneck and how to avoid it', 'cpu bottleneck explained'], ['X3D CPUs explained: why extra cache helps games', 'x3d cpu gaming']],
        'ram' => [['How much RAM do you need for gaming?', 'how much ram for gaming'], ['DDR4 vs DDR5 RAM for gaming', 'ddr4 vs ddr5 gaming'],
                  ['RAM speed and latency explained for gamers', 'ram speed vs latency'], ['How to enable XMP or EXPO for faster RAM', 'how to enable xmp']],
        'cases' => [['PC case sizes explained: ATX, mATX and ITX', 'pc case sizes explained'], ['PC case airflow: how to set up your fans', 'pc case airflow guide'],
                    ['Glass panel vs mesh front cases for gaming PCs', 'mesh vs glass pc case'], ['How to pick a case that fits your graphics card', 'gpu clearance pc case']],
        'chairs' => [['How to set up a gaming chair for good posture', 'gaming chair posture'], ['Gaming chair vs office chair: which is better?', 'gaming chair vs office chair'],
                     ['Fabric vs leather gaming chairs', 'fabric vs leather gaming chair'], ['What size gaming chair do you need?', 'gaming chair size guide']],
        'handhelds' => [['Handheld gaming PCs explained: what can they play?', 'what can handheld gaming pcs play'], ['Battery life on gaming handhelds: how to get more', 'gaming handheld battery life'],
                        ['Windows vs SteamOS on gaming handhelds', 'windows vs steamos handheld'], ['Best settings for games on a handheld PC', 'handheld pc game settings']],
        'laptops' => [['Gaming laptop vs gaming PC: which should you buy?', 'gaming laptop vs desktop'], ['Laptop GPU wattage (TGP) explained', 'laptop gpu tgp explained'],
                      ['How to keep a gaming laptop cool', 'gaming laptop cooling tips'], ['Do you need a 240Hz screen on a gaming laptop?', 'gaming laptop refresh rate']],
        'speakers' => [['2.0 vs 2.1 speakers for a gaming desk', '2.1 vs 2.0 speakers'], ['Bookshelf speakers vs computer speakers', 'bookshelf vs computer speakers'],
                       ['Soundbar or desktop speakers for a gaming setup?', 'soundbar vs pc speakers'], ['How to place desktop speakers for the best sound', 'desktop speaker placement']],
    ];
    return $x[$slug] ?? [];
}

const ROC_BLOG_SEED_V = 2;

const ROC_BLOG_GAMES = ['Cyberpunk 2077', 'Elden Ring', 'GTA V', 'Red Dead Redemption 2', 'Baldur\'s Gate 3', 'Call of Duty: Black Ops 6', 'Fortnite',
                        'Valorant', 'Counter-Strike 2', 'Minecraft', 'Apex Legends', 'Black Myth: Wukong', 'Starfield', 'Hogwarts Legacy', 'Forza Horizon 5'];

/** The plan built from the site: pillars and topics. Topics already in $old keep their status. */
function rocBlogPlanSeed(PDO $pdo, array $old = []): array {
    $S = rocBlogSite($pdo);
    $pillars = []; $topics = [];
    $add = function (string $pillar, string $stage, string $title, string $kw, array $products = [], array $sec = []) use (&$topics) {
        $id = substr(rocBlogSlug($pillar . '-' . $title), 0, 80);
        $topics[$id] = ['id' => $id, 'pillar' => $pillar, 'stage' => $stage, 'title' => $title, 'keyword' => strtolower($kw),
                        'secondary' => $sec, 'products' => $products, 'status' => 'planned'];
    };
    $year = gmdate('Y');
    foreach ($S['cats'] as $slug => $c) {
        [$one, $many] = rocBlogNouns($slug, $c['name']);
        $pid = 'cat-' . $slug;
        $pillars[] = ['id' => $pid, 'name' => $c['name'], 'url' => $c['url'], 'kind' => 'category'];
        $prods = array_values(array_filter($S['products'], function ($p) use ($slug) { return $p['cat'] === $slug; }));
        $pslugs = array_map(function ($p) { return basename(rtrim($p['url'], '/')); }, $prods);
        // Learn (TOFU)
        $add($pid, 'tofu', "How to choose a {$one}: a simple guide for gamers", "how to choose a {$one}", [], ["{$one} buying guide", "what to look for in a {$one}"]);
        $add($pid, 'tofu', ucfirst($one) . ' specs explained: what actually matters', "{$one} specs explained");
        $add($pid, 'tofu', ucfirst($one) . ' buying mistakes to avoid', "{$one} mistakes");
        $add($pid, 'tofu', "How long does a {$one} last, and when to upgrade?", "when to upgrade {$one}");
        foreach (rocBlogCatExtras($slug) as [$t, $kw]) $add($pid, 'tofu', $t, $kw);
        // Compare (MOFU): neighbouring products in the list, then use cases.
        for ($i = 0; $i + 1 < count($prods) && $i < 10; $i += 2) {
            $a = $prods[$i]; $b = $prods[$i + 1];
            $add($pid, 'mofu', "{$a['title']} vs {$b['title']}: which should you buy?", strtolower("{$a['title']} vs {$b['title']}"), [$pslugs[$i], $pslugs[$i + 1]]);
        }
        foreach (['competitive FPS games', 'a small desk', 'streaming and content creation'] as $use) {
            $add($pid, 'mofu', ucfirst($many) . " for {$use}: what to look for", "{$many} for {$use}", array_slice($pslugs, 0, 4));
        }
        // Buy (BOFU)
        $add($pid, 'bofu', "Best {$many} in {$year}: our picks", "best {$many} {$year}", array_slice($pslugs, 0, 6), ["best {$many}", "top {$many}"]);
        $add($pid, 'bofu', "Best budget {$many} that are still great", "best budget {$many}", array_slice($pslugs, -4));
        foreach (array_slice($prods, 0, 6) as $i => $p) {
            $add($pid, 'bofu', "{$p['title']} review: is it worth buying?", strtolower("{$p['title']} review"), [$pslugs[$i]]);
        }
    }
    // Game checker cluster.
    $pillars[] = ['id' => 'games', 'name' => 'Can I run it? Game requirements', 'url' => '/compatibility/', 'kind' => 'checker'];
    $gpus = array_values(array_map(function ($p) { return basename(rtrim($p['url'], '/')); }, array_filter($S['products'], function ($p) { return $p['cat'] === 'gpu'; })));
    $add('games', 'tofu', 'How to check if your PC can run a game', 'can my pc run it', [], ['check pc requirements for games']);
    $add('games', 'tofu', 'Minimum vs recommended requirements explained', 'minimum vs recommended requirements');
    $add('games', 'tofu', 'How to find your PC specs on Windows in 2 minutes', 'how to check pc specs');
    foreach (ROC_BLOG_GAMES as $g) $add('games', 'mofu', "Can I run {$g}? PC requirements and best settings", "can i run {$g}", array_slice($gpus, 0, 3), ["{$g} pc requirements", "{$g} system requirements"]);
    $add('games', 'bofu', "Best graphics card upgrades for 1080p and 1440p gaming", 'best gpu upgrade for 1440p', array_slice($gpus, 0, 5));
    // Platforms cluster.
    if ($S['platforms']) {
        $pillars[] = ['id' => 'platforms', 'name' => 'Gaming platforms', 'url' => '/gaming-platforms/', 'kind' => 'platforms'];
        $add('platforms', 'tofu', 'Which gaming platform should you choose?', 'which gaming platform to choose');
        $add('platforms', 'tofu', 'Handheld gaming PCs explained', 'handheld gaming pc explained');
        $add('platforms', 'mofu', 'PC vs console gaming: an honest comparison', 'pc vs console gaming');
        $add('platforms', 'mofu', 'Retro handhelds: what they can and cannot play', 'retro handhelds explained');
        $add('platforms', 'bofu', 'Best gaming accessories for a PC setup', 'best pc gaming accessories', []);
        $add('platforms', 'bofu', 'Best headsets and speakers for console gaming', 'best headset for console gaming', []);
    }
    // Keep what was already written, skipped or added by hand.
    $oldTopics = [];
    foreach ((array)($old['topics'] ?? []) as $t) if (!empty($t['id'])) $oldTopics[$t['id']] = $t;
    foreach ($oldTopics as $id => $t) {
        if (isset($topics[$id])) $topics[$id] = array_merge($topics[$id], array_intersect_key($t, array_flip(['status', 'post_id', 'slug', 'title', 'keyword', 'secondary', 'stage'])));
        elseif (($t['status'] ?? '') !== 'planned' || !empty($t['manual']) || ($t['source'] ?? '') === 'gsc') $topics[$id] = $t;
    }
    return ['pillars' => $pillars, 'topics' => array_values($topics), 'built' => gmdate('c'), 'seed_v' => ROC_BLOG_SEED_V,
            'last_pillar' => $old['last_pillar'] ?? null, 'round' => $old['round'] ?? null];
}

function rocBlogPlan(PDO $pdo): array {
    $p = rocBlogGet($pdo, 'blog_plan', null);
    if (!is_array($p) || empty($p['topics'])) { $p = rocBlogPlanSeed($pdo); rocBlogSet($pdo, 'blog_plan', $p); }
    // New learn topics for every category (Deploy 65): added to the plan once, written posts kept.
    elseif ((int)($p['seed_v'] ?? 1) < ROC_BLOG_SEED_V) { $p = rocBlogPlanSeed($pdo, $p); rocBlogSet($pdo, 'blog_plan', $p); }
    // Category pages live at /category/{slug}/ (/products/{slug}/ and /products/category/{slug}/ only redirect there).
    foreach ($p['pillars'] as &$pl) $pl['url'] = (string)preg_replace('#^/products/(?:category/)?(pc-hardware|gaming-hardware|' . implode('|', array_map('preg_quote', array_keys(rocBlogSite($pdo)['cats']))) . ')/$#', '/category/$1/', (string)$pl['url']);
    unset($pl);
    return $p;
}

/** Marks the posts already on the site against the plan (by matching keyword or title). */
function rocBlogPlanSync(PDO $pdo, array &$plan): void {
    $S = rocBlogSite($pdo);
    foreach ($plan['topics'] as &$t) {
        if (!empty($t['post_id']) && !isset($S['posts'][$t['post_id']])) { $t['status'] = 'planned'; unset($t['post_id'], $t['slug']); }
    }
    unset($t);
}

const ROC_CLUSTER_ROUND = 6;   // posts per cluster before moving to the next one (2 learn, 2 compare, 2 buy)

/**
 * The owner's pattern (from ROC_BLOG_PATTERN_FROM, Pakistan date; CMS setting blog_pattern_from can move it):
 * one product category at a time, 2-3 learn posts (TOFU), then a buying post (BOFU), then a comparison
 * (MOFU); then the next category (monitors, keyboards, RAM, CPUs, graphics cards, mice ...), the one with
 * the fewest posts first, so every category gets posts. Posts are at least 1,000 words, and each product
 * section gets a "Want to buy? 3 similar picks" box linking to our product pages (rocBlogBuyBoxes).
 */
const ROC_BLOG_PATTERN_FROM = '2026-10-16';
const ROC_BLOG_ROUND = ['tofu', 'tofu', 'tofu', 'bofu', 'mofu'];
const ROC_BLOG_MIN_WORDS = 1000;

function rocBlogNewPattern(PDO $pdo): bool {
    $from = (string)rocBlogGet($pdo, 'blog_pattern_from', ROC_BLOG_PATTERN_FROM);
    if ($from === 'off') return false;
    return (new DateTime('now', new DateTimeZone(ROC_BLOG_TZ)))->format('Y-m-d') >= $from;
}

/** The next topic of the round under way (plan.round = {pillar, step}), or the first of a new round. */
function rocBlogNextInRound(array $plan, array $open): ?array {
    $openBy = [];
    // Topics from real Google searches (source gsc, gsc-lib.php) go first in their category and stage.
    foreach ($open as $t) if (strpos((string)$t['pillar'], 'cat-') === 0) {
        $openBy[$t['pillar']][$t['stage']] = $openBy[$t['pillar']][$t['stage']] ?? [];
        if (($t['source'] ?? '') === 'gsc') array_unshift($openBy[$t['pillar']][$t['stage']], $t); else $openBy[$t['pillar']][$t['stage']][] = $t;
    }
    if (!$openBy) return null;
    $pick = function (string $pillar, int $from) use ($openBy): ?array {
        for ($i = $from; $i < count(ROC_BLOG_ROUND); $i++) {
            // A third learn post only when the category still has one; otherwise go on to the buying post.
            if (!empty($openBy[$pillar][ROC_BLOG_ROUND[$i]])) return $openBy[$pillar][ROC_BLOG_ROUND[$i]][0];
        }
        return null;
    };
    $round = (array)($plan['round'] ?? []);
    $cur = (string)($round['pillar'] ?? '');
    if ($cur !== '' && isset($openBy[$cur]) && ($t = $pick($cur, (int)($round['step'] ?? 0)))) return $t;
    // A new round: the category with the fewest posts (not the one just finished), then by name.
    $written = [];
    foreach ($plan['topics'] as $t) if (($t['status'] ?? '') === 'written') $written[$t['pillar']] = ($written[$t['pillar']] ?? 0) + 1;
    $ids = array_keys($openBy);
    usort($ids, function ($a, $b) use ($written, $cur) {
        return [$a === $cur ? 1 : 0, $written[$a] ?? 0, $a] <=> [$b === $cur ? 1 : 0, $written[$b] ?? 0, $b];
    });
    foreach ($ids as $id) if ($t = $pick($id, 0)) return $t;
    return null;
}

/** After a post is written: where the round stands (called by rocBlogCreate). */
function rocBlogRoundAfter(array $plan, array $topic): array {
    $round = (array)($plan['round'] ?? []);
    $step = ($round['pillar'] ?? '') === $topic['pillar'] ? (int)($round['step'] ?? 0) : 0;
    for ($i = $step; $i < count(ROC_BLOG_ROUND); $i++) if (ROC_BLOG_ROUND[$i] === $topic['stage']) { $step = $i + 1; break; }
    return $step >= count(ROC_BLOG_ROUND) ? ['pillar' => $topic['pillar'], 'step' => count(ROC_BLOG_ROUND), 'done' => gmdate('c')]
                                          : ['pillar' => $topic['pillar'], 'step' => $step];
}

/**
 * "Want to buy?" boxes: after each section that is about a product (links one of our product pages), a box
 * with 3 similar products of the same category, linking to our product pages (where the Amazon button is).
 * At most 3 boxes; a post about a category with no product section gets one box after its second section.
 */
function rocBlogBuyBoxes(PDO $pdo, string $content, ?array $topic): string {
    return $content;   // Deploy 220: no product pages or store links any more (Deploy 240: returns the post unchanged; it returned '' and would empty new posts)
    $S = rocBlogSite($pdo);
    preg_match_all('#href="/products/([a-z0-9-]+)/"#', $content, $m);
    $inPost = array_flip($m[1]);
    try {
        $info = [];
        foreach ($pdo->query("SELECT slug, best_for, short_desc FROM products WHERE status = 'published'")->fetchAll(PDO::FETCH_ASSOC) as $r)
            $info[$r['slug']] = trim((string)($r['best_for'] ?: '')) ?: rocCmsTruncate(strip_tags((string)$r['short_desc']), 90);
    } catch (\Throwable $e) { $info = []; }
    $used = [];
    $box = function (string $cat, string $skip) use ($S, $inPost, $info, &$used): string {
        $list = [];
        foreach ($S['products'] as $slug => $p) {
            if ($p['cat'] !== $cat || $slug === $skip || isset($inPost[$slug]) || isset($used[$slug])) continue;
            $list[] = [$p['dp'] ? 0 : 1, $slug, $p];
        }
        usort($list, function ($a, $b) { return [$a[0], $a[1]] <=> [$b[0], $b[1]]; });   // with a direct Amazon page first
        $list = array_slice($list, 0, 3);
        if (count($list) < 2) return '';
        [$one] = rocBlogNouns($cat, $S['cats'][$cat]['name'] ?? $cat);
        $li = '';
        foreach ($list as [, $slug, $p]) {
            $used[$slug] = 1;
            $li .= '<li><a href="' . rocLayerH($p['url']) . '">' . rocLayerH($p['title']) . '</a>' . (($info[$slug] ?? '') !== '' ? ': ' . rocLayerH($info[$slug]) : '') . '</li>';
        }
        return "\n<blockquote><p><strong>Want to buy " . (preg_match('/^[aeiou]/i', $one) ? 'an ' : 'a ') . rocLayerH($one) . "? Here are " . count($list) . " similar picks:</strong></p><ul>{$li}</ul>"
             . "<p>Open a product to see its full details, then use the Amazon button there.</p></blockquote>\n";
    };
    $parts = preg_split('#(?=<h2[\s>])#i', $content);
    $n = 0; $out = '';
    foreach ($parts as $i => $sec) {
        $out .= $sec;
        if ($n >= 3 || !preg_match('#^<h2[^>]*>(.*?)</h2>#is', $sec, $hm) || preg_match('/\b(faq|conclusion|verdict|final|keep reading|questions)\b/i', strip_tags($hm[1]))) continue;
        if (preg_match('#href="/products/([a-z0-9-]+)/"#', $sec, $pm) && isset($S['products'][$pm[1]])) {
            $b = $box($S['products'][$pm[1]]['cat'], $pm[1]);
            if ($b !== '') { $out .= $b; $n++; }
        }
    }
    if ($n === 0 && $topic && strpos((string)$topic['pillar'], 'cat-') === 0) {
        $b = $box(substr((string)$topic['pillar'], 4), '');
        if ($b !== '') {
            $out = ''; $h2 = 0;
            foreach ($parts as $sec) { $out .= $sec; if (preg_match('#^<h2[\s>]#i', $sec) && ++$h2 === 2) $out .= $b; }
            if ($h2 < 2) $out .= $b;
        }
    }
    return $out;
}

/**
 * Next topic. One cluster at a time: keep writing in the cluster that is under way until it has
 * ROC_CLUSTER_ROUND more posts, so its posts can link to each other quickly; then the cluster with
 * the fewest posts. Inside the cluster, the funnel stage that is furthest behind
 * (target mix 40% learn, 35% compare, 25% buy). Topics added by hand go first.
 */
function rocBlogNextTopic(PDO $pdo, array $plan): ?array {
    $open = array_values(array_filter($plan['topics'], function ($t) { return ($t['status'] ?? '') === 'planned'; }));
    if (!$open) return null;
    foreach ($open as $t) if (!empty($t['manual'])) return $t;
    if (rocBlogNewPattern($pdo)) { $t = rocBlogNextInRound($plan, $open); if ($t) return $t; }
    $written = []; $byStage = [];
    foreach ($plan['topics'] as $t) {
        if (($t['status'] ?? '') !== 'written') continue;
        $written[$t['pillar']] = ($written[$t['pillar']] ?? 0) + 1;
        $byStage[$t['pillar']][$t['stage']] = ($byStage[$t['pillar']][$t['stage']] ?? 0) + 1;
    }
    $hasOpen = [];
    foreach ($open as $t) $hasOpen[$t['pillar']] = true;
    // The cluster under way: the most recent post's cluster, while its round is not full.
    $focus = null;
    $last = (string)($plan['last_pillar'] ?? '');
    if ($last !== '' && isset($hasOpen[$last]) && ($written[$last] ?? 0) % ROC_CLUSTER_ROUND !== 0) $focus = $last;
    if ($focus === null) {
        $ids = array_keys($hasOpen);
        usort($ids, function ($a, $b) use ($written) { return ($written[$a] ?? 0) <=> ($written[$b] ?? 0); });
        $focus = $ids[0];
    }
    // "sales" (default): mostly buying posts, so readers click through to Amazon;
    // "balanced": the long-term mix for topical authority (CMS setting blog_focus).
    $sales = (string)rocBlogGet($pdo, 'blog_focus', 'sales') !== 'balanced';
    $want = $sales ? ['bofu' => 0.50, 'mofu' => 0.35, 'tofu' => 0.15] : ['tofu' => 0.40, 'mofu' => 0.35, 'bofu' => 0.25];
    if ($sales) {
        // Buying topics about products with a direct Amazon page come first, in any cluster.
        $S = rocBlogSite($pdo);
        foreach (['bofu', 'mofu'] as $st) foreach ($open as $t) {
            if ($t['stage'] !== $st || empty($t['products'])) continue;
            $allDp = true;
            foreach ($t['products'] as $ps) if (empty($S['products'][$ps]['dp'])) { $allDp = false; break; }
            $doneSt = 0; foreach ($plan['topics'] as $x) if (($x['status'] ?? '') === 'written') $doneSt++;
            if ($allDp && ($st === 'bofu' || $doneSt % 3 === 1)) return $t;
        }
    }
    $done = $byStage[$focus] ?? [];
    $total = max(1, array_sum($done));
    $order = array_keys($want);
    usort($order, function ($a, $b) use ($done, $want, $total) { return (($done[$a] ?? 0) / $total - $want[$a]) <=> (($done[$b] ?? 0) / $total - $want[$b]); });
    foreach ($order as $stage) foreach ($open as $t) if ($t['pillar'] === $focus && $t['stage'] === $stage) return $t;
    return null;
}

/** Links a post on this topic must carry: up to its hub, down to products, across to sister posts. */
function rocBlogTopicLinks(PDO $pdo, array $plan, array $topic): array {
    $S = rocBlogSite($pdo);
    $pillar = null;
    foreach ($plan['pillars'] as $p) if ($p['id'] === $topic['pillar']) $pillar = $p;
    $must = []; $may = [];
    if ($pillar) $must[] = ['url' => $pillar['url'], 'text' => $pillar['name'], 'why' => 'hub page of this topic cluster: link it in the first two paragraphs'];
    foreach ((array)($topic['products'] ?? []) as $ps) if (isset($S['products'][$ps])) $must[] = ['url' => $S['products'][$ps]['url'], 'text' => $S['products'][$ps]['title'], 'why' => 'product this post is about'];
    // Sister posts already live in the same cluster.
    $sisters = [];
    foreach ($plan['topics'] as $t) {
        if ($t['pillar'] !== $topic['pillar'] || ($t['status'] ?? '') !== 'written' || empty($t['post_id'])) continue;
        $b = $S['posts'][$t['post_id']] ?? null;
        if ($b && $b['status'] === 'published') $sisters[] = ['url' => $b['url'], 'text' => $b['title'], 'why' => 'sister post in the same cluster (' . strtoupper($t['stage']) . ')'];
    }
    $must = array_merge($must, array_slice($sisters, 0, 2));
    $may = array_slice($sisters, 2, 4);
    // More products of this category when the topic names none.
    if ($pillar && $pillar['kind'] === 'category' && empty($topic['products'])) {
        $slug = substr($pillar['id'], 4); $n = 0;
        foreach ($S['products'] as $ps => $p) if ($p['cat'] === $slug && $n++ < 5) $may[] = ['url' => $p['url'], 'text' => $p['title'], 'why' => 'product in this category'];
    }
    if ($topic['pillar'] !== 'games') $may[] = ['url' => '/compatibility/', 'text' => 'Can I run it? game requirements checker', 'why' => 'tool'];
    foreach ($plan['pillars'] as $p) if ($p['id'] !== $topic['pillar']) $may[] = ['url' => $p['url'], 'text' => $p['name'], 'why' => 'another cluster hub (use one if it fits naturally)'];
    if ($topic['pillar'] === 'platforms') foreach (array_slice($S['platforms'], 0, 8) as $p) $may[] = ['url' => $p['url'], 'text' => $p['name'], 'why' => 'platform guide'];
    return ['must' => $must, 'may' => array_slice($may, 0, 14)];
}

/* ----------------------------------------------------------- post create */

/**
 * Checks and saves one article as "scheduled" for a free slot.
 * $in: title, focus_keyword, meta_title, meta_description, excerpt, category, content_html, image_alt?, publish_at, topic_id?
 * Returns ['ok' => true, ...] or ['ok' => false, 'errors' => [...]].
 */
function rocBlogCreate(PDO $pdo, string $root, array $in, string $source): array {
    rocBlogSite($pdo, true);
    $t = function ($k, $max) use ($in) { return trim(mb_substr((string)preg_replace('/\s+/u', ' ', strip_tags((string)($in[$k] ?? ''))), 0, $max)); };
    $title = rocSeoCap($t('title', 220)); $metaT = rocSeoCap($t('meta_title', 255)); $metaD = rocSeoCap(rocSeoLead($t('meta_description', 500)));   // Deploy 179: no "Learn ..." refusals
    $excerpt = rocSeoCap($t('excerpt', 600)); $category = $t('category', 100) ?: 'Guides'; $focus = $t('focus_keyword', 200);
    $alt = $t('image_alt', 300) ?: $title;
    $content = rocBlogCleanLinks(rocCmsSanitizeHtml((string)($in['content_html'] ?? '')), $pdo);
    $words = count(preg_split('/\s+/u', rocCmsTextFromHtml($content)) ?: []);

    $errors = [];
    if (mb_strlen($title) < 20) $errors['title'] = 'Title is too short.';
    if ($metaT === '' || mb_strlen($metaT) > 60) $errors['meta_title'] = 'Meta title must be 1-60 characters.';
    if (mb_strlen($metaD) < 70 || mb_strlen($metaD) > 160) $errors['meta_description'] = 'Meta description must be 70-160 characters.';
    if ($excerpt === '') $errors['excerpt'] = 'Excerpt is required.';
    foreach (rocSeoCheck(['title' => $title, 'meta_title' => $metaT, 'meta_description' => $metaD, 'excerpt' => $excerpt, 'focus_keyword' => $focus,
                          'slug' => (string)($in['slug'] ?? '')]) as $k => $m) if (!isset($errors[$k])) $errors[$k] = $m;
    $minWords = rocBlogNewPattern($pdo) ? ROC_BLOG_MIN_WORDS : 600;
    if ($words < $minWords) $errors['content_html'] = "Content has {$words} words; at least {$minWords} are needed. Write more useful detail in every section.";

    $slug = rocBlogSlug((string)($in['slug'] ?? '') ?: $title);
    if ($slug === '') $errors['slug'] = 'Slug needs letters or numbers.';
    $st = $pdo->prepare('SELECT COUNT(*) FROM blogs WHERE slug = ? OR LOWER(title) = LOWER(?)');
    $st->execute([$slug, $title]);
    if ((int)$st->fetchColumn() > 0) $errors['title'] = 'A post with this title or address already exists. Choose another topic.';

    // Deploy 196 (owner: no keyword cannibalization): one page per keyword. A post whose keyword another post already has is refused.
    if ($focus !== '' && ($clash = rocBlogKeywordClash($pdo, $focus)) !== null)
        $errors['focus_keyword'] = 'The post "' . $clash . '" already targets this keyword. Write about another keyword, or nothing.';

    $free = rocBlogFreeSlots($pdo);
    try { $when = new DateTime((string)($in['publish_at'] ?? '')); $when->setTimezone(new DateTimeZone('UTC')); }
    catch (\Throwable $e) { $when = null; }
    $at = $when ? $when->format('Y-m-d H:i:s') : '';
    if (!isset($free[$at])) $errors['publish_at'] = 'Use one of the free slots: ' . implode(', ', array_map(function ($u) { return str_replace(' ', 'T', $u) . 'Z'; }, array_keys($free)));
    if ($errors) return ['ok' => false, 'errors' => $errors];

    // The topic from the plan: its cluster's "Keep reading" links go at the end.
    $plan = rocBlogPlan($pdo);
    $topicId = (string)($in['topic_id'] ?? '');
    $topic = null;
    foreach ($plan['topics'] as $tp) if ($tp['id'] === $topicId) $topic = $tp;
    if (rocBlogNewPattern($pdo)) $content = rocBlogBuyBoxes($pdo, $content, $topic);   // "Want to buy?" boxes to our product pages
    if ($topic) $content = rocBlogWithRelated($pdo, $plan, $topic, $content, '');

    // The product photo of the topic says best what the post is about; AI picture only without one.
    $image = rocBlogMakeCover($pdo, $root, $slug, $title, $category, $topic, (string)($in['image_prompt'] ?? ''), $alt);
    $cols = rocBlogCols($pdo, 'blogs');
    $id = 'blog-' . bin2hex(random_bytes(4));
    $now = gmdate('Y-m-d H:i:s');
    $row = ['id' => $id, 'title' => $title, 'slug' => $slug, 'excerpt' => $excerpt, 'content' => $content, 'category' => $category,
            'author_name' => ROC_BLOG_AUTHOR, 'image' => $image, 'image_alt' => $alt, 'meta_title' => $metaT, 'meta_description' => $metaD,
            'focus_keyword' => $focus, 'read_time' => max(1, (int)ceil($words / 200)) . ' min read', 'status' => 'scheduled', 'version' => 1,
            'published_at' => $at, 'content_modified_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            'og_title' => $metaT, 'og_description' => $metaD, 'og_image' => $image, 'og_type' => 'article', 'twitter_card' => 'summary_large_image',
            'twitter_title' => $metaT, 'twitter_description' => $metaD, 'twitter_image' => $image, 'is_noindex' => 0, 'is_nofollow' => 0];
    $row = array_filter($row, function ($k) use ($cols) { return in_array($k, $cols, true); }, ARRAY_FILTER_USE_KEY);
    $pdo->prepare('INSERT INTO blogs (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')
        ->execute(array_values($row));

    if ($topic) {
        foreach ($plan['topics'] as &$tp) if ($tp['id'] === $topicId) { $tp['status'] = 'written'; $tp['post_id'] = $id; $tp['slug'] = $slug; unset($tp['manual']); }
        unset($tp);
        $plan['last_pillar'] = $topic['pillar'];
        if (rocBlogNewPattern($pdo)) $plan['round'] = rocBlogRoundAfter($plan, $topic);
        rocBlogSet($pdo, 'blog_plan', $plan);
    }
    if (rocBlogReviewOn($pdo)) rocBlogPendingSet($pdo, $id, true);   // waits for the owner's review (CMS > Blog writer)
    rocBlogLog($pdo, ['id' => $id, 'title' => $title, 'slug' => $slug, 'publish_at' => $at, 'words' => $words, 'by' => $source,
                      'stage' => $topic['stage'] ?? '', 'cluster' => $topic['pillar'] ?? '']);
    $local = (new DateTime($at . ' UTC'))->setTimezone(new DateTimeZone(ROC_BLOG_TZ));
    return ['ok' => true, 'id' => $id, 'slug' => $slug, 'url' => 'https://runonconsole.com/blogs/' . $slug . '/', 'image' => $image, 'words' => $words,
            'publish_at' => $at . ' UTC', 'publish_local' => $local->format('D j M, H:i') . ' Pakistan time',
            'message' => 'Scheduled. It goes live at ' . $local->format('H:i') . ' Pakistan time (the server publishes it, the PC can be off).'];
}

/** Deploy 196: the title of a live or scheduled post with (nearly) the same focus keyword, or null. News is not counted. */
function rocBlogKeywordClash(PDO $pdo, string $kw, string $selfSlug = ''): ?string {
    $words = function (string $s): array {
        preg_match_all('/[a-z0-9]+/', strtolower($s), $m);
        $w = array_diff($m[0], ['a', 'an', 'the', 'for', 'to', 'in', 'on', 'of', 'and', 'or', 'is', 'are', 'it', 'my', 'your', 'you', 'what', 'how', 'do', 'does']);
        $w = array_map(function ($x) { return strlen($x) > 3 ? preg_replace('/s$/', '', $x) : $x; }, $w);
        $w = array_values(array_unique($w)); sort($w); return $w;
    };
    $a = $words($kw);
    if (count($a) < 2 || !in_array('focus_keyword', rocBlogCols($pdo, 'blogs'), true)) return null;
    foreach ($pdo->query("SELECT slug, title, focus_keyword FROM blogs WHERE status IN ('published', 'scheduled') AND (category IS NULL OR category <> 'News')")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ($r['slug'] === $selfSlug) continue;
        $b = $words((string)$r['focus_keyword']);
        if (count($b) < 2) continue;
        if (count(array_intersect($a, $b)) / count(array_unique(array_merge($a, $b))) >= 0.75) return (string)$r['title'];
    }
    return null;
}

/** Internal links must point to real pages: a link to an unknown address becomes plain text. */
function rocBlogCleanLinks(string $html, PDO $pdo): string {
    $S = rocBlogSite($pdo);
    $ok = ['/' => 1, '/products/' => 1, '/blogs/' => 1, '/news/' => 1, '/guides/' => 1, '/can-i-run/' => 1, '/compatibility/' => 1, '/gaming-platforms/' => 1, '/about/' => 1, '/contact/' => 1,
           '/category/' => 1, '/category/pc-hardware/' => 1, '/category/gaming-hardware/' => 1,
           '/what-games-can-my-pc-run/' => 1, '/can-i-run/pc-specs/' => 1, '/can-i-run/game-sizes/' => 1, '/can-i-run/gpu-tier-list/' => 1, '/can-i-run/cpu-tier-list/' => 1,   // Deploy 196
           '/pc-upgrade-planner/' => 1, '/gaming-pc-score/' => 1, '/can-i-run/gpu-compare/' => 1, '/can-i-run/steam-deck/' => 1, '/can-i-run/without-graphics-card/' => 1,
           '/can-i-run/4gb-ram-games/' => 1, '/can-i-run/8gb-ram-games/' => 1, '/can-i-run/16gb-ram-games/' => 1, '/can-i-run/gtx-1650-games/' => 1, '/can-i-run/rtx-3060-games/' => 1,
           '/gta-6/' => 1, '/can-i-run/red-dead-redemption-2/' => 1, '/can-i-run/grand-theft-auto-v-enhanced/' => 1, '/bottleneck-calculator/' => 1, '/upcoming-pc-games/' => 1];   // Deploy 185
    foreach ($S['cats'] as $c) $ok[$c['url']] = 1;
    foreach ($S['products'] as $p) $ok[$p['url']] = 1;
    foreach ($S['platforms'] as $p) $ok[$p['url']] = 1;
    foreach ($S['posts'] as $b) if ($b['status'] === 'published') $ok[$b['url']] = 1;
    return (string)preg_replace_callback('#<a\b([^>]*)>(.*?)</a>#is', function ($m) use ($ok) {
        if (!preg_match('#href="([^"]*)"#i', $m[1], $h)) return $m[2];
        $u = html_entity_decode($h[1]);
        $u = preg_replace('#^https?://(www\.)?runonconsole\.com#i', '', $u);
        if ($u === '' || $u[0] !== '/') return $m[0];                    // external link: keep
        $path = (string)parse_url($u, PHP_URL_PATH);
        if ($path !== '' && substr($path, -1) !== '/' && strpos(basename($path), '.') === false) $path .= '/';
        return isset($ok[$path]) ? '<a href="' . htmlspecialchars($path, ENT_QUOTES) . '">' . $m[2] . '</a>' : $m[2];
    }, $html);
}

/** Puts (or refreshes) the "Keep reading" list of sister posts at the end of a post. */
function rocBlogWithRelated(PDO $pdo, array $plan, array $topic, string $content, string $selfSlug): string {
    $S = rocBlogSite($pdo);
    $content = (string)preg_replace('#\s*<h2>' . ROC_RELATED_H2 . '[^<]*</h2>\s*<ul>.*?</ul>\s*$#is', '', $content);
    $pillar = null;
    foreach ($plan['pillars'] as $p) if ($p['id'] === $topic['pillar']) $pillar = $p;
    $items = [];
    if ($pillar) $items[] = '<li><a href="' . rocLayerH($pillar['url']) . '">' . rocLayerH($pillar['name']) . '</a></li>';
    $sis = [];
    foreach ($plan['topics'] as $t) {
        if ($t['pillar'] !== $topic['pillar'] || empty($t['post_id']) || ($t['slug'] ?? '') === $selfSlug || $t['id'] === $topic['id']) continue;
        $b = $S['posts'][$t['post_id']] ?? null;
        if ($b && $b['status'] === 'published') $sis[] = $b;
    }
    usort($sis, function ($a, $b) { return strcmp((string)$b['published_at'], (string)$a['published_at']); });
    foreach (array_slice($sis, 0, 5) as $b) $items[] = '<li><a href="' . rocLayerH($b['url']) . '">' . rocLayerH($b['title']) . '</a></li>';
    if (count($items) < 2) return $content;
    return rtrim($content) . "\n<h2>" . ROC_RELATED_H2 . ': more on ' . rocLayerH($pillar ? $pillar['name'] : 'this topic') . "</h2>\n<ul>" . implode('', $items) . '</ul>';
}

/** After a post goes live: refresh "Keep reading" on it and on its sister posts, so the cluster links both ways. */
function rocBlogRelink(PDO $pdo, string $postId): int {
    rocBlogSite($pdo, true);
    $plan = rocBlogPlan($pdo);
    $topic = null;
    foreach ($plan['topics'] as $t) if (($t['post_id'] ?? '') === $postId) $topic = $t;
    if (!$topic) return 0;
    $n = 0;
    $get = $pdo->prepare('SELECT id, slug, content, status FROM blogs WHERE id = ?');
    $upd = $pdo->prepare('UPDATE blogs SET content = ?, updated_at = ? WHERE id = ?');
    foreach ($plan['topics'] as $t) {
        if ($t['pillar'] !== $topic['pillar'] || empty($t['post_id'])) continue;
        $get->execute([$t['post_id']]); $b = $get->fetch(PDO::FETCH_ASSOC);
        if (!$b || !in_array($b['status'], ['published', 'scheduled'], true)) continue;
        $new = rocBlogWithRelated($pdo, $plan, $t, (string)$b['content'], (string)$b['slug']);
        if ($new !== $b['content']) { $upd->execute([$new, gmdate('Y-m-d H:i:s'), $b['id']]); $n++; }
    }
    return $n;
}

/** A product photo for a topic's cover: one of its products, else one from its cluster (site files only). */
function rocBlogCoverPhoto(PDO $pdo, string $root, ?array $topic): ?string {
    if ((string)rocBlogGet($pdo, 'blog_cover_photos', '1') === '0') return null;
    if (!$topic || !rocBlogCols($pdo, 'products')) return null;
    $ok = function (string $img) use ($root): bool {
        // Real photos only: /images/products/photos/... or an upload (never the old name cards, never Amazon copies).
        return (bool)preg_match('#^/(images/products/photos|uploads)/[^?"<>]+\.(jpe?g|png|webp)$#i', $img) && is_file($root . $img);
    };
    $st = $pdo->prepare('SELECT image FROM products WHERE slug = ?');
    foreach ((array)($topic['products'] ?? []) as $ps) {
        $st->execute([$ps]);
        $img = (string)$st->fetchColumn();
        if ($ok($img)) return $root . $img;
    }
    // Else a photo from the cluster's category: a different product for each post.
    $cat = strpos((string)($topic['pillar'] ?? ''), 'cat-') === 0 ? substr($topic['pillar'], 4) : '';
    if ($cat === '' && !empty($topic['products'])) {
        $S = rocBlogSite($pdo);
        $cat = (string)($S['products'][$topic['products'][0]]['cat'] ?? '');
    }
    if ($cat === '') return null;
    $S = rocBlogSite($pdo);
    $pool = [];
    foreach ($S['products'] as $ps => $pr) {
        if ($pr['cat'] !== $cat) continue;
        $st->execute([$ps]);
        $img = (string)$st->fetchColumn();
        if ($ok($img)) $pool[] = $img;
    }
    return $pool ? $root . $pool[abs(crc32((string)($topic['id'] ?? ''))) % count($pool)] : null;
}

/**
 * Cover image: 1200 x 630 JPG. Left: the brand, the category and the title on a dark green
 * background with soft light; right: the product photo on a white diagonal panel (the photos
 * are on white, so they blend into it). Without a photo: the title, bigger, with the same style.
 */
function rocBlogCover(string $root, string $slug, string $title, string $category, ?string $photo = null, bool $fill = false): string {
    $title = str_replace("\u{2011}", '-', $title);   // Deploy 166: the cover font has no non-breaking hyphen (it drew a box)
    $fallback = '/images/hero_cod.jpg';
    if (!function_exists('imagettftext') || !function_exists('imagejpeg')) return $fallback;
    $font = null;
    foreach (array_merge([__DIR__ . '/fonts/Montserrat-ExtraBold.ttf', '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
                          '/usr/share/fonts/liberation/LiberationSans-Bold.ttf', 'C:/Windows/Fonts/segoeuib.ttf'],
                         glob('/usr/share/fonts/*/*Bold.ttf') ?: [], glob('/usr/share/fonts/*/*/*Bold.ttf') ?: []) as $f) {
        if (is_file($f)) { $font = $f; break; }
    }
    if (!$font) return $fallback;
    $W = 1200; $H = 630;
    $im = imagecreatetruecolor($W, $H);
    imagealphablending($im, true);
    // Background: deep green gradient.
    for ($y = 0; $y < $H; $y++) {
        $k = $y / $H;
        imageline($im, 0, $y, $W, $y, imagecolorallocate($im, (int)(3 + 4 * $k), (int)(38 - 12 * $k), (int)(33 - 6 * $k)));
    }
    // Soft lights.
    foreach ([[180, 120, 520, [16, 185, 129]], [520, 640, 460, [20, 184, 166]]] as [$cx, $cy, $r, $c]) {
        for ($i = $r; $i > 0; $i -= 8) {
            $a = (int)(127 - 18 * (1 - $i / $r));
            imagefilledellipse($im, $cx, $cy, $i * 2, $i * 2, imagecolorallocatealpha($im, $c[0], $c[1], $c[2], max(110, $a)));
        }
    }
    // Fine grid.
    $grid = imagecolorallocatealpha($im, 110, 231, 183, 118);
    for ($x = 0; $x < $W; $x += 40) imageline($im, $x, 0, $x, $H, $grid);
    for ($y = 0; $y < $H; $y += 40) imageline($im, 0, $y, $W, $y, $grid);

    // The background alone, to repaint the left side over a picture that fills the panel.
    $bg = imagecreatetruecolor($W, $H);
    imagecopy($bg, $im, 0, 0, 0, 0, $W, $H);
    $src = null;
    if ($photo && is_file($photo)) {
        $ext = strtolower(pathinfo($photo, PATHINFO_EXTENSION));
        if ($ext === 'webp' && function_exists('imagecreatefromwebp')) $src = @imagecreatefromwebp($photo);
        elseif ($ext === 'png') $src = @imagecreatefrompng($photo);
        elseif (in_array($ext, ['jpg', 'jpeg'], true)) $src = @imagecreatefromjpeg($photo);
    }
    $textW = 1000;
    if ($src && $fill) {
        // A picture made for this post (AI): it fills the right panel, cut along the diagonal.
        $x0 = 640; $slant = 120;
        $left = $x0 - $slant - 14;
        $sw = imagesx($src); $sh = imagesy($src);
        $pw = $W - $left; $scale = max($pw / $sw, $H / $sh);
        $cw = (int)($pw / $scale); $ch = (int)($H / $scale);
        imagecopyresampled($im, $src, $left, 0, (int)(($sw - $cw) / 2), (int)(($sh - $ch) / 2), $pw, $H, $cw, $ch);
        imagedestroy($src); $src = true;
        for ($y = 0; $y < $H; $y++) {
            $xb = (int)($x0 - 14 - $slant * $y / $H);
            if ($xb > 0) imagecopy($im, $bg, 0, $y, 0, $y, $xb, 1);
        }
        imagefilledpolygon($im, [$x0 - 14, 0, $x0, 0, $x0 - $slant, $H, $x0 - 14 - $slant, $H], imagecolorallocate($im, 52, 211, 153));
        $textW = 470;
    } elseif ($src) {
        // White diagonal panel with a green edge, the photo inside it.
        $x0 = 600; $slant = 110;
        imagefilledpolygon($im, [$x0 - 14, 0, $W, 0, $W, $H, $x0 - 14 - $slant, $H], imagecolorallocate($im, 52, 211, 153));
        imagefilledpolygon($im, [$x0, 0, $W, 0, $W, $H, $x0 - $slant, $H], imagecolorallocate($im, 255, 255, 255));
        // Trim the white margin of the photo so the product fills the panel.
        $sw = imagesx($src); $sh = imagesy($src);
        $l = $sw; $t = $sh; $r = 0; $b = 0;
        for ($yy = 0; $yy < $sh; $yy += 3) for ($xx = 0; $xx < $sw; $xx += 3) {
            $c = imagecolorat($src, $xx, $yy);
            if ((($c >> 16) & 255) < 236 || (($c >> 8) & 255) < 236 || ($c & 255) < 236) { if ($xx < $l) $l = $xx; if ($xx > $r) $r = $xx; if ($yy < $t) $t = $yy; if ($yy > $b) $b = $yy; }
        }
        if ($r <= $l || $b <= $t) { $l = 0; $t = 0; $r = $sw - 1; $b = $sh - 1; }
        $cw = $r - $l + 1; $ch = $b - $t + 1;
        $bw = $W - $x0 - 40; $bh = $H - 90;
        $scale = min($bw / $cw, $bh / $ch);
        $dw = (int)($cw * $scale); $dh = (int)($ch * $scale);
        imagecopyresampled($im, $src, $x0 - 30 + (int)(($bw - $dw) / 2) + 20, 45 + (int)(($bh - $dh) / 2), $l, $t, $dw, $dh, $cw, $ch);
        imagedestroy($src);
        // Keep the diagonal clean over the photo's white edge.
        imagefilledpolygon($im, [$x0 - 14 - 1, 0, $x0 - 1, 0, $x0 - $slant - 1, $H, $x0 - 14 - $slant - 1, $H], imagecolorallocate($im, 52, 211, 153));
        $textW = 470;
    }
    $white = imagecolorallocate($im, 248, 250, 252); $green = imagecolorallocate($im, 52, 211, 153);
    $mint = imagecolorallocate($im, 167, 243, 208); $dark = imagecolorallocate($im, 2, 44, 34);
    $X = 64;
    // Brand.
    imagefilledellipse($im, $X + 7, 68, 14, 14, $green);
    imagettftext($im, 15, 0, $X + 24, 75, $mint, $font, 'RUN ON CONSOLE');
    // Category pill.
    $cat = strtoupper(mb_substr($category, 0, 28));
    $bb = imagettfbbox(15, 0, $font, $cat);
    $pw = $bb[2] - $bb[0] + 36;
    imagefilledrectangle($im, $X + 12, 108, $X + $pw - 12, 148, $green);
    imagefilledellipse($im, $X + 12, 128, 40, 40, $green);
    imagefilledellipse($im, $X + $pw - 12, 128, 40, 40, $green);
    imagettftext($im, 15, 0, $X + 18, 136, $dark, $font, $cat);
    // Title.
    $max = $src ? 4 : 4;
    for ($size = $src ? 44 : 60; $size >= 24; $size -= 2) {
        $lines = []; $cur = '';
        foreach (preg_split('/\s+/', trim($title)) as $w) {
            $try = $cur === '' ? $w : "$cur $w";
            $b2 = imagettfbbox($size, 0, $font, $try);
            if ($cur !== '' && $b2[2] - $b2[0] > $textW) { $lines[] = $cur; $cur = $w; } else $cur = $try;
        }
        if ($cur !== '') $lines[] = $cur;
        if (count($lines) <= $max) break;
    }
    $lines = array_slice($lines, 0, $max);
    $lh = (int)($size * 1.28);
    $y = 200 + $size;
    foreach ($lines as $i => $l) imagettftext($im, $size, 0, $X, $y + $i * $lh, $white, $font, $l);
    // Accent and call to action.
    $yb = min(560, $y + count($lines) * $lh + 10);
    imagefilledrectangle($im, $X, $yb - 6, $X + 70, $yb - 1, $green);
    $cta = 'READ ON RUNONCONSOLE.COM';
    imagettftext($im, 13, 0, $X, $yb + 34, $mint, $font, $cta);
    imagedestroy($bg);
    return rocBlogSaveCover($im, $root, $slug) ?? $fallback;
}

/** Saves a cover as WebP under 95 KB (JPG when the server has no WebP). Returns its address or null. */
function rocBlogSaveCover($im, string $root, string $slug): ?string {
    $dir = $root . '/uploads/blog-covers';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $ok = false;
    if (function_exists('imagewebp')) {
        $name = $slug . '-' . time() . '.webp';
        $f = $dir . '/' . $name;
        for ($q = 82; $q >= 40; $q -= 7) { $ok = imagewebp($im, $f, $q); clearstatcache(); if (!$ok || filesize($f) <= 95000) break; }
        if ($ok) { imagedestroy($im); rocBlogDropOldCovers($dir, $slug, $name); return '/uploads/blog-covers/' . $name; }
    }
    $name = $slug . '-' . time() . '.jpg';
    $f = $dir . '/' . $name;
    for ($q = 86; $q >= 50; $q -= 6) { $ok = imagejpeg($im, $f, $q); clearstatcache(); if (!$ok || filesize($f) <= 95000) break; }
    imagedestroy($im);
    if ($ok) rocBlogDropOldCovers($dir, $slug, $name);
    return $ok ? '/uploads/blog-covers/' . $name : null;
}

/**
 * Removes the earlier covers of a post. Each cover has its own file name (slug-time.webp), so pages
 * and the media library always point at the file in use, without "?v=".
 */
function rocBlogDropOldCovers(string $dir, string $slug, string $keep): void {
    foreach (glob($dir . '/' . $slug . '*') ?: [] as $f) {
        if (basename($f) !== $keep && preg_match('/^' . preg_quote($slug, '/') . '(-\d{9,})?\.(webp|jpg)$/', basename($f))) @unlink($f);
    }
}

/**
 * The cover of a post or a news story: a picture made for its title (Cloudflare AI, different for
 * every post) in the ROC pattern; without it the product photo; else one of the site's own pictures
 * (never a cover with the title alone). When the AI picture failed (the free daily quota ran out),
 * the post is listed in cover_retry and gets its own picture later (rocBlogRetryCovers).
 * The alt text goes to the media library too.
 */
function rocBlogMakeCover(PDO $pdo, string $root, string $slug, string $title, string $category, ?array $topic, string $prompt = '', string $alt = ''): string {
    $img = null;
    $cf = rocAiEnded($pdo) ? null : rocBlogCf($pdo);   // Deploy 145: no AI pictures after the last AI day
    if ($cf && function_exists('imagecreatefromstring')) {
        $r = rocCfImage($cf, rocBlogImagePrompt($title, $prompt));
        if ($r['ok']) {
            $tmp = tempnam(sys_get_temp_dir(), 'roccov');
            file_put_contents($tmp, $r['bytes']);
            $probe = @imagecreatefromstring($r['bytes']);
            if ($probe) { imagejpeg($probe, $tmp . '.jpg', 92); imagedestroy($probe); $img = rocBlogCover($root, $slug, $title, $category, $tmp . '.jpg', true); @unlink($tmp . '.jpg'); }
            @unlink($tmp);
        } else {
            $st = rocBlogGet($pdo, 'blog_engine_state', []); $st = is_array($st) ? $st : [];
            $st['last_image_error'] = gmdate('Y-m-d H:i') . ' UTC: ' . $r['error'];
            rocBlogSet($pdo, 'blog_engine_state', $st);
        }
    }
    if ($img === null) {
        $photo = rocBlogCoverPhoto($pdo, $root, $topic);
        if ($photo) $img = rocBlogCover($root, $slug, $title, $category, $photo);
        else {
            // No product photo (game news, for example): one of our own pictures for now.
            $pic = rocBlogStockPhoto($root, $slug);
            $img = $pic ? rocBlogCover($root, $slug, $title, $category, $pic, true) : rocBlogCover($root, $slug, $title, $category);
            if ($cf) rocBlogCoverRetryAdd($pdo, $slug);
        }
    }
    rocMediaAlt($pdo, $root, $img, $alt !== '' ? $alt : $title . ' - Run On Console');
    return $img;
}

/**
 * The site's own pictures (no games, brands or people: see cli-copyright-images.php and
 * cli-site-images.php), used behind a cover when there is no AI picture and no product photo.
 * The same post always gets the same one.
 */
function rocBlogStockPhoto(string $root, string $slug): ?string {
    $pool = [];
    foreach (['/images/trending_spiderman.jpg', '/images/trending_elden.jpg', '/images/hero_cod.jpg', '/images/trending_forza.jpg',
              '/images/trending_esports.jpg', '/uploads/site/news-hero.webp', '/uploads/site/home-hero.webp', '/uploads/site/compat-hero.webp'] as $p)
        if (is_file($root . $p)) $pool[] = $root . $p;
    return $pool ? $pool[abs(crc32($slug)) % count($pool)] : null;
}

/** Remembers a post whose cover still needs its own AI picture. */
function rocBlogCoverRetryAdd(PDO $pdo, string $slug): void {
    $list = rocBlogGet($pdo, 'cover_retry', []);
    $list = is_array($list) ? array_values(array_diff($list, [$slug])) : [];
    $list[] = $slug;
    rocBlogSet($pdo, 'cover_retry', array_slice($list, -50));
}

/**
 * Gives the next post in cover_retry its own AI picture (cron, one a run). After a failure (the free
 * Cloudflare quota is back at 05:00 Pakistan time) it waits 3 hours. Returns a line for the log or null.
 */
function rocBlogRetryCovers(PDO $pdo, string $root): ?string {
    $list = rocBlogGet($pdo, 'cover_retry', []);
    if (!is_array($list) || !$list) return null;
    $cf = rocAiEnded($pdo) ? null : rocBlogCf($pdo);   // Deploy 145
    if (!$cf || !function_exists('imagecreatefromstring')) return null;
    if (time() - (int)rocBlogGet($pdo, 'cover_retry_at', 0) < 3 * 3600) return null;
    $slug = (string)$list[0];
    $st = $pdo->prepare("SELECT id, slug, title, category, image_alt FROM blogs WHERE slug = ? AND status <> 'archived'");
    $st->execute([$slug]);
    $b = $st->fetch(PDO::FETCH_ASSOC);
    $drop = function () use ($pdo, $slug) {
        $l = rocBlogGet($pdo, 'cover_retry', []);
        rocBlogSet($pdo, 'cover_retry', array_values(array_diff(is_array($l) ? $l : [], [$slug])));
    };
    if (!$b) { $drop(); return null; }
    $r = rocCfImage($cf, rocBlogImagePrompt((string)$b['title'], ''));
    // Cloudflare's filter sometimes refuses a harmless prompt: another random one usually passes.
    if (!$r['ok'] && stripos($r['error'], 'NSFW') !== false) $r = rocCfImage($cf, rocBlogImagePrompt('', ''));
    if (!$r['ok']) {
        // To the end of the list, so one post that keeps failing does not hold up the others; after 5 tries
        // it keeps the site picture.
        $tries = rocBlogGet($pdo, 'cover_retry_tries', []); $tries = is_array($tries) ? $tries : [];
        $tries[$slug] = (int)($tries[$slug] ?? 0) + 1;
        $l = rocBlogGet($pdo, 'cover_retry', []); $l = array_values(array_diff(is_array($l) ? $l : [], [$slug]));
        if ($tries[$slug] < 5) $l[] = $slug; else unset($tries[$slug]);
        rocBlogSet($pdo, 'cover_retry', $l);
        rocBlogSet($pdo, 'cover_retry_tries', $tries);
        if (stripos($r['error'], 'NSFW') === false) rocBlogSet($pdo, 'cover_retry_at', time());
        return 'cover picture later (' . $r['error'] . '): ' . $b['title'];
    }
    $probe = @imagecreatefromstring($r['bytes']);
    if (!$probe) return null;
    $tmp = tempnam(sys_get_temp_dir(), 'roccov') . '.jpg';
    imagejpeg($probe, $tmp, 92); imagedestroy($probe);
    $img = rocBlogCover($root, (string)$b['slug'], (string)$b['title'], (string)$b['category'], $tmp, true);
    @unlink($tmp);
    if (strpos($img, '/uploads/blog-covers/') !== 0) return null;
    $set = array_values(array_intersect(['image', 'og_image', 'twitter_image'], rocBlogCols($pdo, 'blogs')));
    $pdo->prepare('UPDATE blogs SET ' . implode(' = ?, ', $set) . ' = ?, updated_at = ? WHERE id = ?')
        ->execute(array_merge(array_fill(0, count($set), $img), [gmdate('Y-m-d H:i:s'), $b['id']]));
    rocMediaAlt($pdo, $root, $img, trim((string)$b['image_alt']) ?: $b['title'] . ' - Run On Console');
    $drop();
    return 'new cover picture: ' . $b['title'];
}

/** Puts a file of /uploads in the media library with its alt text (or updates the alt text). */
function rocMediaAlt(PDO $pdo, string $root, string $url, string $alt): void {
    $path = (string)strtok($url, '?');
    if (strpos($path, '/uploads/') !== 0 || !is_file($root . $path)) return;
    try {
        $size = (int)filesize($root . $path); $dim = @getimagesize($root . $path) ?: [0, 0];
        $mime = (string)(@mime_content_type($root . $path) ?: 'image/webp');
        $st = $pdo->prepare('SELECT id FROM cms_media WHERE file_url = ?');
        $st->execute([$path]);
        $id = $st->fetchColumn();
        if ($id) $pdo->prepare('UPDATE cms_media SET alt_text = ?, file_size = ?, width = ?, height = ?, mime_type = ? WHERE id = ?')->execute([mb_substr($alt, 0, 250), $size, $dim[0], $dim[1], $mime, $id]);
        else $pdo->prepare('INSERT INTO cms_media (filename, original_name, filepath, file_url, mime_type, file_size, width, height, alt_text, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                 ->execute([basename($path), basename($path), $root . $path, $path, $mime, $size, $dim[0], $dim[1], mb_substr($alt, 0, 250), gmdate('Y-m-d H:i:s')]);
    } catch (\Throwable $e) { /* the media library is optional */ }
    try {
        // A new cover removes the post's older cover files (rocBlogDropOldCovers): their library rows go too,
        // so the Media library shows no "not used" cards that cannot be opened or deleted.
        if (preg_match('#^/uploads/blog-covers/(.+)-\d{9,}\.(webp|jpg)$#', $path, $cm)) {
            $old = $pdo->prepare('SELECT id, file_url FROM cms_media WHERE file_url LIKE ? AND file_url <> ?');
            $old->execute(['/uploads/blog-covers/' . $cm[1] . '%', $path]);
            foreach ($old->fetchAll(PDO::FETCH_ASSOC) as $o) {
                if (preg_match('#^/uploads/blog-covers/' . preg_quote($cm[1], '#') . '(-\d{9,})?\.(webp|jpg)$#', (string)$o['file_url']) && !is_file($root . $o['file_url']))
                    $pdo->prepare('DELETE FROM cms_media WHERE id = ?')->execute([$o['id']]);
            }
        }
    } catch (\Throwable $e) {}
}

/* ------------------------------------------- AI cover (Cloudflare Workers AI) */

/** Cloudflare account ID and token from CMS > Blog writer, or null. */
function rocBlogCf(PDO $pdo): ?array {
    $a = trim((string)rocBlogGet($pdo, 'blog_cf_account', ''));
    $t = trim((string)rocBlogGet($pdo, 'blog_cf_token', ''));
    return $a !== '' && $t !== '' ? ['account' => $a, 'token' => $t] : null;
}

/** Makes one picture with FLUX on Cloudflare Workers AI. Returns JPEG/PNG bytes or an error. */
function rocCfImage(array $cf, string $prompt): array {
    $url = (getenv('ROC_CF_TEST_BASE') ?: ROC_CF_API) . '/accounts/' . rawurlencode($cf['account']) . '/ai/run/' . ROC_CF_IMAGE_MODEL;   // env: local tests only
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_POST => true,
                           CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cf['token'], 'Content-Type: application/json'],
                           CURLOPT_POSTFIELDS => json_encode(['prompt' => $prompt, 'steps' => 6], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
    $raw = (string)curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    $err = curl_error($c);
    curl_close($c);
    $j = json_decode($raw, true);
    if ($code !== 200 || empty($j['result']['image'])) {
        $m = (string)($j['errors'][0]['message'] ?? ($err ?: "HTTP {$code}"));
        return ['ok' => false, 'error' => 'Cloudflare: ' . $m];
    }
    $bytes = base64_decode((string)$j['result']['image'], true);
    return $bytes ? ['ok' => true, 'bytes' => $bytes] : ['ok' => false, 'error' => 'Cloudflare sent no picture.'];
}

/** The picture description: the writer's, else one made from the title. */
/**
 * The picture description. The title itself is never sent: the image model would paint its words
 * on the picture. Instead the subject (headset, mouse, console...) is taken from the title, and the
 * setting, angle and light change every time, so no two covers look alike.
 */
function rocBlogImagePrompt(string $title, string $given): string {
    $t = strtolower($title . ' ' . $given);
    $subjects = [
        'microphone|\bmic\b|wave:?3|quadcast|seiren|alias' => 'a studio USB microphone on a boom arm',
        'speaker|soundbar|edifier|pebble|nommo|arena|audioengine' => 'a pair of desktop speakers with soft RGB glow',
        'headset|headphone|earbud|audio|audeze|maxwell|arctis|astro|blackshark|inzone|hyperx|ath-m50|hd 560' => 'a premium over-ear gaming headset',
        'mouse|mice' => 'a sleek wireless gaming mouse on a large mouse pad',
        'keyboard' => 'a mechanical gaming keyboard with glowing keycaps',
        'monitor|oled|display' => 'a curved gaming monitor showing abstract colorful light',
        'graphics card|gpu|rtx|radeon|geforce' => 'a modern graphics card with three fans',
        'cpu|processor|ryzen|intel core' => 'a desktop processor chip on a motherboard socket',
        '\bram\b|memory|ddr5|ddr4' => 'RGB desktop memory sticks in a motherboard',
        'case|tower|airflow' => 'a glass-panel PC case with RGB fans',
        'chair' => 'an ergonomic gaming chair in a tidy room',
        'handheld|steam deck|rog ally|legion go|claw' => 'a handheld gaming PC held at an angle',
        'laptop|notebook' => 'a thin gaming laptop with a backlit keyboard',
        'playstation|ps5|ps4' => 'a white home video game console with a wireless gamepad',
        'xbox' => 'a black tower video game console with a controller',
        'nintendo|switch' => 'a hybrid video game console with small detachable controllers',
        '\bvr\b|virtual reality|quest' => 'a virtual reality headset with two motion controllers',
        'news|sales|market|launch' => 'video game consoles and controllers arranged on a shelf',
    ];
    $subject = 'a modern gaming setup with a PC, monitor, keyboard and headset';
    foreach ($subjects as $re => $what) if (preg_match('/' . $re . '/', $t)) { $subject = $what; break; }
    $settings = ['on a wooden desk in a cozy room', 'on a clean white desk by a window', 'on a dark desk with neon reflections',
                 'in a minimal studio with a soft gradient backdrop', 'on a concrete shelf with plants', 'on a glass desk in a modern apartment',
                 'next to a coffee cup and a notebook', 'on a gaming desk with LED strips behind it'];
    $light  = ['warm evening light', 'cool teal and green light', 'soft morning daylight', 'dramatic side light', 'purple and blue ambient light', 'bright studio light'];
    $angle  = ['close-up product shot', 'three-quarter angle', 'top-down flat lay', 'low angle hero shot', 'wide shot with depth of field'];
    $pick = function (array $a) { return $a[random_int(0, count($a) - 1)]; };
    return 'Photorealistic photo, ' . $pick($angle) . ': ' . $subject . ' ' . $pick($settings) . ', ' . $pick($light) . ', sharp focus, high detail. '
         . 'Any screen shows only abstract colors. Absolutely no text, no letters, no words, no numbers, no captions, no titles, no signs, no logos, '
         . 'no brand names, no watermarks, no people faces.';
}

/** AI cover, cropped to 1200 x 630. Null when Cloudflare is not set up or fails (then the title cover is used). */
function rocBlogAiCover(PDO $pdo, string $root, string $slug, string $title, string $prompt): ?string {
    $cf = rocAiEnded($pdo) ? null : rocBlogCf($pdo);   // Deploy 145
    if (!$cf || !function_exists('imagecreatefromstring')) return null;
    $r = rocCfImage($cf, rocBlogImagePrompt($title, $prompt));
    if (!$r['ok']) {
        $st = rocBlogGet($pdo, 'blog_engine_state', []); $st = is_array($st) ? $st : [];
        $st['last_image_error'] = gmdate('Y-m-d H:i') . ' UTC: ' . $r['error'];
        rocBlogSet($pdo, 'blog_engine_state', $st);
        return null;
    }
    $src = @imagecreatefromstring($r['bytes']);
    if (!$src) return null;
    $W = 1200; $H = 630; $sw = imagesx($src); $sh = imagesy($src);
    $scale = max($W / $sw, $H / $sh);
    $cw = (int)($W / $scale); $ch = (int)($H / $scale);
    $im = imagecreatetruecolor($W, $H);
    imagecopyresampled($im, $src, 0, 0, (int)(($sw - $cw) / 2), (int)(($sh - $ch) / 2), $W, $H, $cw, $ch);
    imagedestroy($src);
    return rocBlogSaveCover($im, $root, $slug);
}

/** Draws a new cover for a post (CMS > Blog writer > "New cover"). */
function rocBlogRecover(PDO $pdo, string $root, string $postId): ?string {
    $st = $pdo->prepare('SELECT id, slug, title, category, image_alt FROM blogs WHERE id = ?');
    $st->execute([$postId]);
    $b = $st->fetch(PDO::FETCH_ASSOC);
    if (!$b) return null;
    $topic = null;
    foreach (rocBlogPlan($pdo)['topics'] as $t) if (($t['post_id'] ?? '') === $postId) $topic = $t;
    $img = rocBlogMakeCover($pdo, $root, $b['slug'], $b['title'], (string)$b['category'], $topic, '', (string)($b['image_alt'] ?? ''));
    $cols = rocBlogCols($pdo, 'blogs');
    $set = array_values(array_intersect(['image', 'og_image', 'twitter_image'], $cols));
    $pdo->prepare('UPDATE blogs SET ' . implode(' = ?, ', $set) . ' = ?, updated_at = ? WHERE id = ?')
        ->execute(array_merge(array_fill(0, count($set), $img), [gmdate('Y-m-d H:i:s'), $postId]));
    return $img;
}

/* ------------------------------------------------- real search keywords */

/** Google's autocomplete for a phrase (what people search, most searched first). Free, no key. */
function rocBlogSuggest(string $q): array {
    if (!function_exists('curl_init')) return [];
    $c = curl_init('https://suggestqueries.google.com/complete/search?client=firefox&hl=en&gl=us&q=' . rawurlencode($q));
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
                           CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; RunOnConsole/1.0)']);
    $raw = (string)curl_exec($c);
    curl_close($c);
    $j = json_decode(mb_convert_encoding($raw, 'UTF-8', 'UTF-8, ISO-8859-1'), true);
    return array_values(array_filter(array_map('strval', (array)($j[1] ?? []))));
}

/**
 * Focus keyword = the most searched phrasing Google suggests for the topic keyword (it must keep
 * the topic's main words); secondary keywords = the other popular phrasings.
 */
function rocBlogKeywords(string $kw): array {
    $words = array_filter(preg_split('/\s+/', strtolower($kw)), function ($w) { return strlen($w) > 2 && !in_array($w, ['the', 'and', 'for', 'with', 'what', 'how', 'which', 'you'], true); });
    $sugg = rocBlogSuggest($kw);
    if (count($sugg) < 3) $sugg = array_merge($sugg, rocBlogSuggest(implode(' ', array_slice($words, 0, 3))));
    $focus = $kw; $more = [];
    foreach ($sugg as $sg) {
        $l = strtolower($sg);
        if (preg_match('/\b(reddit|near me|amazon|walmart|best buy|ebay|youtube|meme|wiki)\b/', $l)) continue;   // not keywords to write for
        if (preg_match('/\b(rtings|ign|pcmag|pc ?gamer|tom\'?s ?hardware|techradar|cnet|gamespot|the verge|wirecutter|digital foundry|gamesradar|eurogamer|kotaku|notebookcheck|hardware ?unboxed|gamers ?nexus|linus|mkbhd)\b/', $l)) continue;   // another review site's name (Deploy 123: "audeze maxwell 2 review rtings")
        $hits = 0; foreach ($words as $w) if (strpos($l, rtrim($w, 's')) !== false) $hits++;
        if ($focus === $kw && $words && $hits >= max(1, (int)ceil(count($words) * 0.7))) { $focus = $l; continue; }
        if ($hits >= 1 && $l !== $focus) $more[] = $l;
    }
    return ['focus' => $focus, 'secondary' => array_slice(array_values(array_unique($more)), 0, 8), 'source' => $sugg ? 'google-autocomplete' : 'plan'];
}

/* ----------------------------------------------------------- the brief */

/** What any writer (Gemini on the server or Claude on the PC) gets for the next post. */
function rocBlogBrief(PDO $pdo, ?array $topic = null): ?array {
    rocBlogSite($pdo, true);
    $plan = rocBlogPlan($pdo);
    $topic = $topic ?: rocBlogNextTopic($pdo, $plan);
    if (!$topic) return null;
    $pillarName = '';
    foreach ($plan['pillars'] as $p) if ($p['id'] === $topic['pillar']) $pillarName = $p['name'];
    $intent = ['tofu' => 'TOFU (top of funnel): the reader is learning. Explain clearly, answer the question fully, define terms, give practical tips. Mention products only as examples and point to the hub page for picks.',
               'mofu' => 'MOFU (middle of funnel): the reader is comparing options. Compare honestly (strengths, weaknesses, who each is for), use a comparison table, end with "which one should you pick" by type of gamer.',
               'bofu' => 'BOFU (bottom of funnel): the reader is ready to buy. Give clear picks with who each is for, key specs from the product pages, pros and cons, and a clear call to check the product page. No prices.'][$topic['stage']];
    $recent = array_slice(array_values(array_map(function ($b) { return $b['title']; }, rocBlogSite($pdo)['posts'])), 0, 60);
    $kw = rocBlogKeywords((string)$topic['keyword']);
    $secondary = array_values(array_unique(array_merge($kw['secondary'], (array)($topic['secondary'] ?? []))));
    // What people really searched on Google before landing on ROC (Search Console, gsc-lib.php).
    $searches = [];
    try { require_once __DIR__ . '/gsc-lib.php'; $searches = rocGscForTopic($pdo, $topic); } catch (\Throwable $e) {}
    $links = rocBlogTopicLinks($pdo, $plan, $topic);
    // Deploy 185: GTA 6 topics get the checked fact sheet and the GTA 6 hub as their first link.
    $facts = '';
    if (strpos((string)$topic['id'], 'gta6-') === 0 && is_file(dirname(__DIR__) . '/gta6-lib.php')) {
        require_once dirname(__DIR__) . '/gta6-lib.php';
        $facts = rocGta6Facts();
        array_unshift($links['must'], ['url' => '/gta-6/', 'text' => 'GTA 6 release date, price and PC status', 'why' => 'the GTA 6 hub: link it in the first two paragraphs']);
        // Deploy 188: GTA 6 news, guides and posts already on the site, so the cluster links together.
        $more = [];
        foreach (rocGta6Posts($pdo, 10) as $b) $more[] = ['url' => $b['url'], 'text' => $b['title'], 'why' => 'GTA 6 ' . strtolower($b['kind']) . ' on ROC: link 2-3 of these where they fit'];
        $links['may'] = array_merge($more, $links['may']);
    }
    return ['topic_id' => $topic['id'], 'stage' => $topic['stage'], 'cluster' => $pillarName, 'title_idea' => $topic['title'],
            'focus_keyword' => $kw['focus'], 'secondary_keywords' => array_slice($secondary, 0, 8), 'keyword_source' => $kw['source'], 'intent' => $intent,
            'links' => $links, 'avoid_titles' => $recent, 'searches' => $searches, 'facts' => $facts,
            'categories' => ['Buying Guides', 'Can I Run It', 'How To', 'Platforms', 'Comparisons']];
}

/** The writing instructions (same rules for both writers). */
function rocBlogPrompt(array $brief, string $publishAt): string {
    $links = function ($l) { return implode("\n", array_map(function ($x) { return "- {$x['url']}  ({$x['text']}; {$x['why']})"; }, $l)); };
    return "You write for runonconsole.com (ROC, Run On Console): an independent gaming site with gaming gear picks, a \"Can I run it\" PC game requirements checker and guides to gaming platforms. Readers are gamers. Write ONE blog post.\n\n"
        . "TOPIC CLUSTER: {$brief['cluster']}\n"
        . "FUNNEL STAGE: {$brief['intent']}\n"
        . "TITLE IDEA: {$brief['title_idea']} (you may improve it; keep the focus keyword)\n"
        . "FOCUS KEYWORD: {$brief['focus_keyword']}\n"
        . ($brief['secondary_keywords'] ? 'SECONDARY KEYWORDS (use naturally): ' . implode(', ', $brief['secondary_keywords']) . "\n" : '')
        . (!empty($brief['facts']) ? "\n" . $brief['facts'] . "\n\n" : '')
        . (!empty($brief['searches']) ? 'REAL GOOGLE SEARCHES that brought readers to ROC (Search Console). Answer the ones that fit this post, for example as an <h2> or an FAQ question, in honest helpful words; skip any that do not fit the topic: ' . implode(' | ', $brief['searches']) . "\n" : '')
        . "\nINTERNAL LINKS YOU MUST USE (each once). Anchor text = the searched keyword of the page it points to: for a product its full name plus its type (\"Razer Viper V4 Pro gaming mouse\"), for a hub page its \"best ...\" phrase (\"best gaming mice\"), for a post its main keyword. Never \"click here\" or \"this page\":\n" . $links($brief['links']['must'])
        . "\n\nINTERNAL LINKS YOU MAY USE (3-6 of them, so the post has 5-10 internal links in all):\n" . $links($brief['links']['may'])
        . "\nUse NO other internal addresses. External links only to official sources (game publishers, manufacturers) and only if essential, plus ROC SEO when the rules below allow it.\n\n"
        . "RULES\n"
        . "- ROC SEO: only when the topic is about running a website, a gaming blog, a YouTube or Twitch channel, streaming or growing an audience online, add ONE short paragraph that mentions ROC SEO (https://getrocseo.com/), Run On Console's own free Chrome extension for SEO audits, site crawls and checking whether AI assistants cite a site, as a genuinely useful tool, linked once. Never mention it in any other post.\n"
        . "- At least 1,000 words (aim for 1,200-1,600) of genuinely useful, accurate content in clear natural English. No filler, no keyword stuffing.\n"
        . "- When the post covers products, give each product its own <h2> or <h3> section that links its product page once (from the links above): who it is for, key features, pros and cons. The site adds a short \"similar products\" box after such sections, so do not write one yourself.\n"
        . "- VOICE (owner, December 2026: posts must not read like AI): write like a friendly gamer explaining it to a mate. Use contractions (it's, don't, you'll), short sentences next to longer ones, and everyday gamer words (rig, FPS, backlog, potato PC, frames) where they fit. One light joke or everyday example every few sections is enough. Take a clear side: say who should NOT buy or do it. Say plainly what is not known.\n"
        . "- Never use these worn-out phrases: in today's world, delve, elevate, unleash, seamless, game-changer, look no further, whether you're a casual or hardcore gamer, in conclusion, it's important to note, when it comes to, take your gaming to the next level, ultimate guide, dive in. No em dashes. Do not open every section the same way, do not end sections with a summary sentence, and do not put three adjectives in a row.\n"
        . "- Never invent experience: no \"we tested\", \"I played\", \"in our experience\", and no made-up people, quotes or numbers.\n"
        . "- Focus keyword in the title, in the first 100 words, in one <h2> and in the meta description.\n"
        . "- Start with a 2-3 sentence intro that answers the search intent straight away. Link the hub page in the first two paragraphs.\n"
        . "- Sections with <h2>; <h3> only inside an <h2> section. Never <h1>. Every <h2> text must be different.\n"
        . "- Include a short comparison <table> when comparing things. End with an <h2>FAQ</h2> of 3-4 <h3> questions with <p> answers (real questions gamers search), then a short conclusion <h2>.\n"
        . "- No prices or discounts (say \"check the current price on the product page\"). No invented benchmarks or test results; never say \"we tested\". If unsure of a spec, leave it out.\n"
        . "- Allowed HTML only: p, h2, h3, ul, ol, li, strong, em, a, table, thead, tbody, tr, th, td, blockquote.\n"
        . "- Do not reuse any of these existing titles or near-duplicates: " . implode(' | ', array_slice($brief['avoid_titles'], 0, 40)) . "\n\n"
        . "TITLE AND DESCRIPTION RULES (checked by the site; a post that breaks one is sent back):\n"
        . "- Never name another review site or magazine (RTINGS, IGN, PCMag, Tom's Hardware, TechRadar ...) anywhere, not even if it is in a keyword.\n"
        . "- Write product and brand names the way the maker does: \"ATH-M50x\", \"RTX 4060\", \"NVIDIA\", \"Xbox\", \"PS5\", \"GPU\", \"FPS\"; never in lowercase.\n"
        . "- Start the title, meta title and meta description with a capital letter; the meta description starts with what the reader gets, never with \"Discover\", \"Read our\", \"Learn\" or \"Check out\".\n"
        . "- Meta title at most 60 characters; meta description 120-155 characters; the focus keyword once in the title, in natural words.\n\n"
        . "Answer with ONLY a JSON object with exactly these keys:\n"
        . "{\"title\": \"30-70 characters, with the focus keyword\", \"focus_keyword\": \"...\", \"meta_title\": \"max 60 characters\", "
        . "\"meta_description\": \"120-155 characters with the keyword and a clear benefit\", \"excerpt\": \"1-2 sentences\", "
        . "\"category\": \"one of: " . implode(', ', $brief['categories']) . "\", \"content_html\": \"the article HTML\", \"image_alt\": \"short description of the cover\", "
        . "\"image_prompt\": \"one sentence describing a realistic cover photo for this article: the gaming gear or scene, lighting, setting; no text, no letters, no brand logos, no faces\", "
        . "\"topic_id\": \"{$brief['topic_id']}\", \"publish_at\": \"{$publishAt}\"}\n";
}

/* --------------------------------------------------------- Gemini writer */

function rocGeminiCall(string $key, string $method, string $path, ?array $body = null, int $timeout = 170): array {
    $c = curl_init((getenv('ROC_GEMINI_TEST_BASE') ?: ROC_GEMINI_API) . $path);   // env: local tests only
    $h = ['x-goog-api-key: ' . $key, 'Content-Type: application/json'];
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_HTTPHEADER => $h,
                           CURLOPT_CUSTOMREQUEST => $method]);
    if ($body !== null) curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $raw = (string)curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    $err = curl_error($c);
    curl_close($c);
    $j = json_decode($raw, true);
    if ($code !== 200) return ['ok' => false, 'code' => $code, 'error' => (string)($j['error']['message'] ?? ($err ?: "HTTP {$code}"))];
    return ['ok' => true, 'data' => $j];
}

/** A free "flash" model that this key can use (when the saved one has gone). */
function rocGeminiPickModel(string $key): ?string {
    $r = rocGeminiCall($key, 'GET', '/models?pageSize=200', null, 20);
    if (!$r['ok']) return null;
    $best = null;
    foreach ((array)($r['data']['models'] ?? []) as $m) {
        $n = substr((string)($m['name'] ?? ''), 7);
        if (!in_array('generateContent', (array)($m['supportedGenerationMethods'] ?? []), true)) continue;
        if (!preg_match('/^gemini-[\d.]+-flash(-latest)?$/', $n)) continue;
        if ($best === null || version_compare(preg_replace('/\D+([\d.]+).*/', '$1', $n), preg_replace('/\D+([\d.]+).*/', '$1', $best), '>')) $best = $n;
    }
    return $best;
}

/** Writes the article JSON with Gemini. */
function rocGeminiWrite(PDO $pdo, string $key, string $prompt, ?string &$used = null): array {
    $model = (string)rocBlogGet($pdo, 'blog_gemini_model', ROC_GEMINI_MODEL) ?: ROC_GEMINI_MODEL;
    $body = ['contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
             'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.8, 'maxOutputTokens' => 16000]];
    $r = rocGeminiCall($key, 'POST', '/models/' . rawurlencode($model) . ':generateContent', $body);
    if (!$r['ok'] && in_array($r['code'], [400, 404], true) && stripos($r['error'], 'model') !== false) {
        $alt = rocGeminiPickModel($key);
        if ($alt && $alt !== $model) {
            $model = $alt; rocBlogSet($pdo, 'blog_gemini_model', $alt);
            $r = rocGeminiCall($key, 'POST', '/models/' . rawurlencode($model) . ':generateContent', $body);
        }
    }
    $used = $model;
    if (!$r['ok']) return ['ok' => false, 'error' => 'Gemini: ' . $r['error']];
    $text = '';
    foreach ((array)($r['data']['candidates'][0]['content']['parts'] ?? []) as $p) if (empty($p['thought'])) $text .= (string)($p['text'] ?? '');
    $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($text)));
    $a = json_decode($text, true);
    if (!is_array($a)) return ['ok' => false, 'error' => 'Gemini did not answer with an article (finish: ' . (string)($r['data']['candidates'][0]['finishReason'] ?? '?') . ').'];
    return ['ok' => true, 'article' => $a];
}

/* ----------------------------------------------------------- Groq writer */

function rocGroqCall(string $key, string $method, string $path, ?array $body = null, int $timeout = 170): array {
    $c = curl_init((getenv('ROC_GROQ_TEST_BASE') ?: ROC_GROQ_API) . $path);   // env: local tests only
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_CUSTOMREQUEST => $method,
                           CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json']]);
    if ($body !== null) curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $raw = (string)curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    $err = curl_error($c);
    curl_close($c);
    $j = json_decode($raw, true);
    if ($code !== 200) return ['ok' => false, 'code' => $code, 'error' => (string)($j['error']['message'] ?? ($err ?: "HTTP {$code}"))];
    return ['ok' => true, 'data' => $j];
}

/** The best model this Groq key can use (from ROC_GROQ_MODELS). */
function rocGroqPickModel(string $key): ?string {
    $r = rocGroqCall($key, 'GET', '/models', null, 20);
    if (!$r['ok']) return null;
    $have = array_column((array)($r['data']['data'] ?? []), 'id');
    foreach (ROC_GROQ_MODELS as $m) if (in_array($m, $have, true)) return $m;
    foreach ($have as $m) if (preg_match('/70b|120b|kimi|qwen/i', (string)$m)) return $m;
    return $have[0] ?? null;
}

/**
 * Writes the article JSON with Groq.
 * Deploy 163: Groq counts each model's daily tokens on its own. Blog posts, guides and news all used one model, the news
 * filled its 200,000 tokens and no blog post was written after 18 October ("Rate limit reached"). Now a model at its limit
 * waits (content_model_wait) and the next strong model writes; $otherFirst (news) starts with the other models, so the main
 * model is left for the blog posts and guides. The small 8b models are not used for articles.
 */
function rocGroqWrite(PDO $pdo, string $key, string $prompt, ?string &$used = null, bool $otherFirst = false): array {
    $main = (string)rocBlogGet($pdo, 'blog_groq_model', '');
    if ($main === '') { $main = rocGroqPickModel($key) ?: ROC_GROQ_MODELS[1]; rocBlogSet($pdo, 'blog_groq_model', $main); }
    require_once __DIR__ . '/content-writer-lib.php';
    $others = array_values(array_filter(rocContentModels($pdo, $key), function ($m) use ($main) { return $m !== $main && !preg_match('/8b|instant/i', $m); }));
    $models = $otherFirst ? array_merge($others, [$main]) : array_merge([$main], $others);
    $wait = rocBlogGet($pdo, 'content_model_wait', []); $wait = is_array($wait) ? $wait : [];
    $errors = [];
    foreach ($models as $model) {
        if ((int)($wait[$model] ?? 0) > time()) { $errors[] = $model . ': at its daily limit'; continue; }
        // The other models allow fewer tokens a minute: a request asking for 8,000 would be refused as too large.
        $body = ['model' => $model, 'temperature' => 0.7, 'max_tokens' => $model === $main ? 8000 : 5000, 'response_format' => ['type' => 'json_object'],
                 'messages' => [['role' => 'system', 'content' => 'You are an expert gaming hardware writer. Answer with one JSON object only.'],
                                ['role' => 'user', 'content' => $prompt]]];
        $r = rocGroqCall($key, 'POST', '/chat/completions', $body);
        if (!$r['ok'] && $model === $main && in_array($r['code'], [400, 404], true) && stripos($r['error'], 'model') !== false) {
            $alt = rocGroqPickModel($key);
            if ($alt && $alt !== $model) { rocBlogSet($pdo, 'blog_groq_model', $alt); $body['model'] = $alt; $model = $alt; $r = rocGroqCall($key, 'POST', '/chat/completions', $body); }
        }
        if (!$r['ok']) {
            if ((int)($r['code'] ?? 0) === 429 || stripos((string)$r['error'], 'rate limit') !== false) {
                $sec = rocContentRetryIn((string)$r['error']);
                if ($sec > 90) { $wait[$model] = time() + $sec; rocBlogSet($pdo, 'content_model_wait', $wait); }
            }
            $errors[] = $model . ': ' . mb_substr((string)$r['error'], 0, 160);
            continue;
        }
        $text = trim((string)($r['data']['choices'][0]['message']['content'] ?? ''));
        $text = trim((string)preg_replace('/^```(?:json)?\s*|\s*```$/', '', $text));
        $a = json_decode($text, true);
        if (!is_array($a)) { $errors[] = $model . ': did not answer with an article'; continue; }
        $used = $model;
        return ['ok' => true, 'article' => $a];
    }
    $used = $main;
    return ['ok' => false, 'error' => 'Groq: ' . implode(' | ', $errors)];
}

/** Writers that have a key, in order: Gemini, then Groq. */
function rocBlogWriters(PDO $pdo): array {
    $w = [];
    $g = trim((string)rocBlogGet($pdo, 'blog_gemini_key', ''));
    $q = trim((string)rocBlogGet($pdo, 'blog_groq_key', ''));
    if ($g !== '') $w['gemini'] = $g;
    if ($q !== '') $w['groq'] = $q;
    return $w;
}

/** Writes with the first writer that works. */
function rocBlogWriteAny(PDO $pdo, string $prompt, ?string &$used = null, bool $otherFirst = false): array {
    $errors = [];
    foreach (rocBlogWriters($pdo) as $name => $key) {
        $model = null;
        $r = $name === 'gemini' ? rocGeminiWrite($pdo, $key, $prompt, $model) : rocGroqWrite($pdo, $key, $prompt, $model, $otherFirst);
        if ($r['ok']) { $used = $name . ' ' . $model; return $r; }
        $errors[] = $r['error'];
    }
    return ['ok' => false, 'error' => $errors ? implode(' | ', $errors) : 'No writer key saved.'];
}

/** A short real test of each saved key (writes one sentence). */
function rocBlogTestWriters(PDO $pdo): array {
    $out = [];
    foreach (rocBlogWriters($pdo) as $name => $key) {
        $p = 'Answer with JSON {"ok": true, "word": "<one gaming word>"}.';
        $m = null;
        $r = $name === 'gemini' ? rocGeminiWrite($pdo, $key, $p, $m) : rocGroqWrite($pdo, $key, $p, $m);
        $out[$name] = $r['ok'] ? ['ok' => true, 'model' => $m] : ['ok' => false, 'error' => $r['error']];
    }
    return $out;
}

/**
 * Server writer, run by the scheduler cron every 10 minutes. Writes the next post when the
 * next free slot is less than 2.5 hours away. One try every 30 minutes at most.
 */
function rocBlogServerTick(PDO $pdo, string $root, bool $force = false): ?string {
    if (!$force && rocBlogEngine($pdo) !== 'server') return null;
    if (!$force && rocBlogAutoEnded($pdo)) return null;   // the owner writes the posts now (rocBlogAutoUntil)
    if (!rocBlogWriters($pdo)) return 'No Gemini or Groq key saved (CMS > Blog writer).';
    $state = rocBlogGet($pdo, 'blog_engine_state', []);
    $state = is_array($state) ? $state : [];
    if (!$force && !empty($state['last_try']) && time() - strtotime($state['last_try'] . ' UTC') < 1800) return null;
    // With review on, the post goes to a time at least 24 hours away, so the owner has a day to look at it.
    $hold = rocBlogReviewOn($pdo) ? ROC_BLOG_REVIEW_HOURS * 3600 : 0;
    $free = array_filter(rocBlogFreeSlots($pdo, $hold ? 3 : 2), function ($k) use ($hold) { return strtotime($k . ' UTC') - time() >= $hold; }, ARRAY_FILTER_USE_KEY);
    if (!$free) return null;
    $slot = array_key_first($free);
    if (!$force && strtotime($slot . ' UTC') - time() > ROC_WRITER_LEAD + $hold) return null;     // not yet: 2 hours (+ the review day) before the time
    $brief = rocBlogBrief($pdo);
    if (!$brief) return 'The content plan has no topics left. Add topics or press "Refresh plan" in CMS > Blog agent.';
    $state['last_try'] = gmdate('Y-m-d H:i:s');
    rocBlogSet($pdo, 'blog_engine_state', $state);
    $at = str_replace(' ', 'T', $slot) . 'Z';
    $prompt = rocBlogPrompt($brief, $at);
    $msg = null;
    for ($try = 1; $try <= 2; $try++) {
        $model = null;
        $w = rocBlogWriteAny($pdo, $prompt, $model);
        if (!$w['ok']) { $msg = $w['error']; continue; }
        $a = $w['article'];
        $a['publish_at'] = $at; $a['topic_id'] = $brief['topic_id'];
        $r = rocBlogCreate($pdo, $root, $a, 'server (' . $model . ')');
        if ($r['ok']) {
            $state['last_ok'] = gmdate('Y-m-d H:i:s'); $state['last_error'] = ''; $state['last_by'] = $model;
            rocBlogSet($pdo, 'blog_engine_state', $state);
            return 'Written: ' . $r['url'] . ' (' . $r['publish_local'] . ')';
        }
        $msg = 'Article not accepted: ' . rocSeoReasons($r['errors']);
        $prompt .= "\n\nYour previous answer was rejected: " . rocSeoReasons($r['errors']) . ' Fix this.';
    }
    $state['last_error'] = gmdate('Y-m-d H:i') . ' UTC: ' . $msg;
    rocBlogSet($pdo, 'blog_engine_state', $state);
    rocWriterAlert($pdo, 'blog post', (string)$msg);
    return $msg;
}

/**
 * Deploy 163: the owner hears of it when a writer fails (one email a day each): the blog writer failed from 2 November
 * without anyone knowing. Only when not forced from the command line, where the message is on the screen.
 */
function rocWriterAlert(PDO $pdo, string $what, string $error): void {
    if (!function_exists('rocNotify')) return;
    $k = 'writer_alert_' . preg_replace('/\W+/', '_', $what);
    $day = (new DateTime('now', new DateTimeZone(ROC_BLOG_TZ)))->format('Y-m-d');
    if ((string)rocBlogGet($pdo, $k, '') === $day) return;
    rocBlogSet($pdo, $k, $day);
    try {
        rocNotify($pdo, 'The ' . $what . ' writer failed on Run On Console',
            '<p><b>The server could not write a ' . rocLayerH($what) . ' today.</b> It keeps trying every 30 minutes.</p><p>' . rocLayerH(mb_substr($error, 0, 600)) . '</p>');
    } catch (\Throwable $e) {}
}
