<?php
/**
 * Run On Console — the sitemap for people (Deploy 211): /sitemap/
 *
 * Owner, 2026-12-15: a "Sitemap" link in the footer that opens a normal page, with the XML sitemap right next to it.
 * Every page, product, platform, post, guide and news story from the database, and the game pages that may be in Google.
 * page-render.php sends the slug "sitemap" here. The list is kept for an hour in ~/roc-cms-cache/html-sitemap.html.
 */

const ROC_HSM_PATH = '/sitemap/';

/**
 * Deploy 213 (owner, 2026-12-16): one tree with the home page as the parent of everything.
 * L0 Home > L1 section (/guides/) > L2 page (/guides/x/) > L3 page inside an L2 page (a product inside its category).
 * A node is [path, name, children]; a node with the path '' is only a label (a letter, "Tools") and has no level of its own.
 */
function rocHsmNode(array $n, int $lv, array &$seen): string {
    [$p, $t] = $n; $kids = (array)($n[2] ?? []);
    $t = trim((string)$t);
    if ($t === '' || ($p !== '' && isset($seen[$p]))) return '';
    if ($p !== '') $seen[$p] = $lv;
    $in = '';
    foreach ($kids as $k) $in .= rocHsmNode($k, $p === '' ? $lv : $lv + 1, $seen);
    if ($p === '' && $in === '') return '';
    $link = $p === '' ? '<b>' . rocH($t) . '</b>' : '<a href="' . rocH($p) . '">' . rocH($t) . '</a>';
    if ($in === '') return '<li>' . $link . '</li>';
    $num = substr_count($in, '<a ');
    return '<li class="hs-sub">' . ($p === '' ? '' : $link) . '<details><summary>' . ($p === '' ? rocH($t) : '<span class="hs-lv">L' . ($lv + 1) . '</span> Show pages') . ' <small>' . number_format($num) . '</small></summary><ul class="hs-list">' . $in . '</ul></details></li>';
}

/** The tree below the home page: the L1 sections, [[path, name, children, id], ...]. */
function rocHsmTree(string $root, PDO $pdo): array {
    $rows = function (string $sql) use ($pdo): array { try { return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); } catch (\Throwable $e) { return []; } };

    $other = []; $inPlat = [];
    foreach ($rows("SELECT slug, title, page_type, category_slug FROM pages WHERE status = 'published' AND (is_noindex = 0 OR is_noindex IS NULL) ORDER BY title") as $r) {
        if (($r['page_type'] ?? '') === 'category' && !empty($r['category_slug'])) $inPlat[$r['category_slug']][] = ['/gaming-platforms/' . $r['category_slug'] . '/' . $r['slug'] . '/', $r['title']];
        else $other[] = ['/' . $r['slug'] . '/', $r['title']];
    }

    $cards = []; $letters = []; $all = [];
    try {
        require_once $root . '/api/v1/agent-lib.php';
        require_once $root . '/api/v1/game-pages-lib.php';
        foreach (array_keys(ROC_GP_CARD_PAGES) as $c) $cards[] = [rocGpCardPath($c), rocGpCardShort($c) . ' games'];
        $all = rocGpAll($root);
        $show = array_filter($all, function ($g) { return !rocGpThin($g); });   // only the pages that may be in Google (Deploy 212)
        usort($show, function ($x, $y) { return strcasecmp($x['name'], $y['name']); });
        foreach ($show as $g) { $l = strtoupper(substr($g['slug'], 0, 1)); $letters[ctype_alpha($l) ? $l : '0-9'][] = [rocGpPath($g), $g['name']]; }
        ksort($letters, SORT_STRING);
    } catch (\Throwable $e) { error_log('html sitemap games: ' . $e->getMessage()); }
    $games = [];
    foreach ($letters as $l => $list) $games[] = ['', 'Games: ' . $l, $list];
    $cir = array_merge([['', 'Lists and charts', [['/can-i-run/pc-specs/', 'What are my PC specs?'], ['/can-i-run/gpu-tier-list/', 'GPU tier list'], ['/can-i-run/cpu-tier-list/', 'CPU tier list'],
        ['/can-i-run/gpu-compare/', 'Graphics card comparisons'], ['/can-i-run/game-sizes/', 'PC game sizes'], ['/can-i-run/steam-deck/', 'Steam Deck games'], ['/can-i-run/without-graphics-card/', 'Games that run without a graphics card'],
        ['/can-i-run/4gb-ram-games/', 'Games for 4 GB RAM'], ['/can-i-run/8gb-ram-games/', 'Games for 8 GB RAM'], ['/can-i-run/16gb-ram-games/', 'Games for 16 GB RAM']]],
        ['', 'Games by graphics card', $cards]], $games);

    $plat = [];
    foreach ($rows("SELECT slug, title FROM gaming_categories WHERE status = 'published' ORDER BY sort_rank, title") as $r) $plat[] = ['/gaming-platforms/' . $r['slug'] . '/', $r['title'], $inPlat[$r['slug']] ?? []];

    $names = []; $by = []; $title = []; $prod = [];
    foreach ($rows("SELECT slug, name FROM product_categories WHERE status = 'published' ORDER BY sort_rank, name") as $r) $names[$r['slug']] = $r['name'];
    foreach ($rows("SELECT slug, title, category_slug FROM products WHERE status = 'published' ORDER BY title") as $r) { $by[(string)$r['category_slug']][] = ['/products/' . $r['slug'] . '/', $r['title']]; $title[$r['slug']] = $r['title']; }
    foreach ($names as $slug => $name) { $prod[] = ['/category/' . $slug . '/', $name, $by[$slug] ?? []]; unset($by[$slug]); }
    if ($by) $prod[] = ['', 'More products', array_merge(...array_values($by))];
    $prod[] = ['/category/', 'All product categories'];
    $prod[] = ['/category/pc-hardware/', 'PC hardware'];
    $prod[] = ['/category/gaming-hardware/', 'Gaming hardware'];

    $cmp = [];
    $ct = json_decode((string)(($rows("SELECT setting_value FROM cms_settings WHERE setting_key = 'compare_texts'")[0] ?? [])['setting_value'] ?? ''), true);
    foreach ((array)$ct as $slug => $t)
        if (is_array($t) && !empty($t['summary']) && empty($t['hidden']) && preg_match('/^(.+)-vs-(.+)$/', (string)$slug, $m) && isset($title[$m[1]], $title[$m[2]])) $cmp[] = ['/compare/' . $slug . '/', $title[$m[1]] . ' vs ' . $title[$m[2]]];

    $posts = ['guides' => [], 'blogs' => [], 'news' => []];
    foreach ($rows("SELECT slug, title, category, published_at FROM blogs WHERE status = 'published' AND (is_noindex = 0 OR is_noindex IS NULL) ORDER BY published_at DESC") as $r)
        $posts[rocSectionOf($r)][date('F Y', strtotime((string)$r['published_at']) ?: time())][] = ['/' . rocSectionOf($r) . '/' . $r['slug'] . '/', $r['title']];
    $months = function (array $m): array { $o = []; foreach ($m as $k => $v) $o[] = ['', $k, $v]; return $o; };

    return [
        ['/can-i-run/', 'Can I run it? PC game requirements', $cir, 'games'],
        ['/compatibility/', 'PC tools', [['/what-games-can-my-pc-run/', 'Which games can my PC run?'], ['/bottleneck-calculator/', 'Bottleneck calculator'], ['/pc-upgrade-planner/', 'PC upgrade planner'], ['/gaming-pc-score/', 'Gaming PC score'],
            ['/fps-reports/', 'FPS reports from players'], ['/upcoming-pc-games/', 'Upcoming PC games'], ['/pc-game-requirements-report-2026/', 'PC game requirements report 2026']], 'tools'],
        ['/products/', 'Products', $prod, 'products'],
        ['/compare/', 'Product comparisons', $cmp, 'compare'],
        ['/gaming-platforms/', 'Gaming platforms', $plat, 'platforms'],
        ['/gta-6/', 'GTA 6', [['/gta-6-urdu/', 'GTA 6 (Urdu)'], ['/gta-6-de/', 'GTA 6 (Deutsch)'], ['/gta-6-es/', 'GTA 6 (Español)'], ['/gta-6-pt/', 'GTA 6 (Português)'], ['/gta-6-fr/', 'GTA 6 (Français)'], ['/gta-6-ru/', 'GTA 6 (Русский)']], 'gta-6'],
        ['/guides/', 'Guides', $months($posts['guides']), 'guides'],
        ['/blogs/', 'Blogs', $months($posts['blogs']), 'blogs'],
        ['/news/', 'News', $months($posts['news']), 'news'],
        ['/about/', 'About Run On Console', [['/meet-the-owner/', 'Meet the owner: Omar Abobakar'], ['/author/omar-abobakar/', 'Articles by Omar Abobakar'], ['/how-we-check/', 'How we check games'], ['/reviews/', 'Reviews of Run On Console']], 'about'],
        ['', 'More pages', array_merge([['/updates/', 'Updates: blogs, guides and news'], ['/contact/', 'Contact us'], ['/suggestions/', 'Suggestions'], ['/write-for-us/', 'Write for us and advertising'],
            ['/terms-and-conditions/', 'Terms & Conditions'], ['/privacy-policy/', 'Privacy Policy & Affiliate Disclosure']], $other), 'more'],
    ];
}

function rocHsmBody(string $root, PDO $pdo): string {
    $seen = ['/' => 0]; $nav = ''; $out = '';
    foreach (rocHsmTree($root, $pdo) as [$p, $name, $kids, $id]) {
        if ($p !== '') $seen[$p] = 1;
        $in = ''; $lv = $p === '' ? 1 : 2;
        foreach ($kids as $k) $in .= rocHsmNode($k, $lv, $seen);
        if ($p === '' && $in === '') continue;
        $n = substr_count($in, '<a ');
        $nav .= '<a href="#' . $id . '">' . rocH($name) . '</a>';
        $out .= '<li class="hs-l1" id="' . $id . '"><h2><span class="hs-lv">L1</span> ' . ($p === '' ? rocH($name) : '<a href="' . rocH($p) . '">' . rocH($name) . '</a>') . ($n ? ' <small>' . number_format($n) . '</small>' : '') . '</h2>'
              . ($in !== '' ? ($p === '' ? '' : '<p class="hs-in"><span class="hs-lv">L2</span> Pages in this section</p>') . '<ul class="hs-list">' . $in . '</ul>' : '') . '</li>';
    }
    return '<nav class="hs-nav" aria-label="Parts of the sitemap">' . $nav . '</nav>'
         . '<div class="hs-tree"><p class="hs-home"><span class="hs-lv">Home</span> <a href="/">Run On Console</a></p><ul class="hs-root">' . $out . '</ul></div>';
}

function rocHtmlSitemapPage(string $root, PDO $pdo): void {
    [$headTop, $bodyToMain, $mainOpen, , $afterMain] = rocTemplate($root, 'blog-post.html');
    $file = dirname($root) . '/roc-cms-cache/html-sitemap.html';
    $made = (int)@filemtime($file);
    $body = $made > time() - 3600 && $made >= (int)filemtime(__FILE__) ? (string)@file_get_contents($file) : '';
    if ($body === '') {
        $body = rocHsmBody($root, $pdo);
        if (!is_dir(dirname($file))) @mkdir(dirname($file), 0700, true);
        $tmp = $file . '.' . getmypid();
        if (@file_put_contents($tmp, $body) === strlen($body)) @rename($tmp, $file); else @unlink($tmp);
    }
    $url = ROC_PUBLIC_URL . ROC_HSM_PATH;
    $title = 'Sitemap: All Pages on Run On Console';
    $desc = 'Every part of Run On Console on one page: PC tools, game requirement pages, products, gaming platforms, guides, blogs and news.';
    $h  = '<title>' . rocH($title) . "</title>\n";
    $h .= '    <meta name="description" content="' . rocH($desc) . "\" />\n";
    $h .= "    <meta name=\"robots\" content=\"index, follow, max-image-preview:large\" />\n";
    $h .= '    <link rel="canonical" href="' . $url . "\" />\n";
    $h .= "    <meta property=\"og:type\" content=\"website\" />\n";
    $h .= '    <meta property="og:url" content="' . $url . "\" />\n";
    $h .= '    <meta property="og:title" content="' . rocH($title) . "\" />\n";
    $h .= '    <meta property="og:description" content="' . rocH($desc) . "\" />\n";
    $h .= "    <meta property=\"og:site_name\" content=\"Run On Console\" />\n";
    $h .= rocShareTags($title, $desc);
    $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => ROC_PUBLIC_URL . '/'], ['@type' => 'ListItem', 'position' => 2, 'name' => 'Sitemap', 'item' => $url]]]);
    $h .= '<style>.hs-tree a{color:#047857;text-decoration:none;overflow-wrap:anywhere}.hs-tree a:hover{text-decoration:underline}.hs-tree ul{list-style:none;margin:0;padding:0}'
        . '.hs-home{margin:0;display:inline-block;border-radius:1rem;background:#047857;color:#fff;padding:.7rem 1.1rem;font:800 1.1rem Outfit,Inter,sans-serif}.hs-home a{color:#fff}.hs-lv{font:800 .68rem Inter,sans-serif;background:#d1fae5;color:#065f46;border-radius:99px;padding:.15rem .5rem;vertical-align:middle}'
        . '.hs-root{border-left:2px solid #a7f3d0;margin-left:1.2rem!important;padding:1rem 0 0 1.2rem!important}.hs-l1{position:relative;border:1px solid #e2e8f0;border-radius:1.25rem;background:#fff;padding:1.1rem 1.2rem;margin:0 0 1rem;scroll-margin-top:6rem}'
        . '.hs-l1:before{content:"";position:absolute;left:-1.3rem;top:1.9rem;width:1.2rem;border-top:2px solid #a7f3d0}.hs-l1 h2{font:800 1.25rem Outfit,Inter,sans-serif;color:#0f172a;margin:0 0 .6rem}.hs-tree small{font:700 .72rem Inter,sans-serif;color:#047857;background:#ecfdf5;border-radius:99px;padding:.12rem .5rem}'
        . '.hs-in{margin:0 0 .5rem;color:#64748b;font-size:.8rem}html.roc-dark .hs-in{color:#94a3b8}.hs-l1:before{border-radius:0}.hs-list{columns:1;column-gap:1.5rem}@media(min-width:640px){.hs-list{columns:2}}@media(min-width:1024px){.hs-list{columns:3}}.hs-list li{break-inside:avoid;padding:.25rem 0;font-size:.9rem;line-height:1.4}.hs-list .hs-sub{column-span:all}.hs-sub>a{font-weight:700}'
        . '.hs-sub summary{cursor:pointer;color:#334155;font-weight:700;padding:.35rem 0}.hs-sub .hs-list{border-left:2px solid #d1fae5;margin-left:.5rem;padding-left:1rem}'
        . '.hs-nav{display:flex;flex-wrap:wrap;gap:.5rem}.hs-nav a{border:1px solid #a7f3d0;border-radius:99px;padding:.4rem .85rem;font-size:.82rem;font-weight:700;color:#065f46;background:#ecfdf5;text-decoration:none}'
        . '.hs-xml{display:inline-block;background:#047857;color:#fff;border-radius:.8rem;padding:.6rem 1rem;font-weight:800;font-size:.88rem;text-decoration:none}'
        . 'html.roc-dark .hs-l1{background:#0b1220;border-color:#1e293b}html.roc-dark .hs-l1 h2,html.roc-dark .hs-sub summary{color:#e2e8f0}html.roc-dark .hs-l1 a{color:#6ee7b7}html.roc-dark .hs-root,html.roc-dark .hs-sub .hs-list,html.roc-dark .hs-l1:before{border-color:#065f46}'
        . 'html.roc-dark .hs-nav a,html.roc-dark .hs-tree small,html.roc-dark .hs-lv{background:rgba(16,185,129,.14);border-color:#065f46;color:#a7f3d0}</style>';
    $h .= "    <script src=\"/roc-nav.js\" defer></script>\n  ";
    $m = $mainOpen . '<div class="max-w-6xl mx-auto py-6 space-y-6">'
        . '<nav aria-label="Breadcrumb" class="text-xs text-slate-500 font-medium"><a href="/" class="hover:text-emerald-600">Home</a> <span aria-hidden="true">›</span> <span class="text-slate-700">Sitemap</span></nav>'
        . '<header class="space-y-3"><h1 class="font-display font-extrabold text-3xl sm:text-5xl text-slate-900 leading-tight">Sitemap</h1>'
        . '<p class="text-slate-700 leading-relaxed">Every part of Run On Console, starting from the home page. L1 pages are the main sections; the pages inside them are one or two steps below. Looking for one game? Open the <a class="text-emerald-700 font-bold" href="/can-i-run/">full game list</a> and search by name.</p>'
        . '<a class="hs-xml" href="/sitemap.xml">XML sitemap (for search engines)</a></header>' . $body . '</div>';
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, (int)@filemtime($file) ?: time());
}
