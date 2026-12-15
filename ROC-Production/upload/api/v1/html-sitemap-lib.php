<?php
/**
 * Run On Console — the sitemap for people (Deploy 211): /sitemap/
 *
 * Owner, 2026-12-15: a "Sitemap" link in the footer that opens a normal page, with the XML sitemap right next to it.
 * Every page, product, platform, post, guide and news story from the database; of the 12,000 game pages the 100 most
 * popular and the A to Z letters of /can-i-run/ (the full list would make this page over 1 MB).
 * page-render.php sends the slug "sitemap" here. The list is kept for an hour in ~/roc-cms-cache/html-sitemap.html.
 */

const ROC_HSM_PATH = '/sitemap/';

/** One section: a heading with its count and the links, [[path, name], ...]. */
function rocHsmSection(string $id, string $title, array $links, string $more = '', bool $count = true): string {
    $seen = []; $li = '';
    foreach ($links as [$p, $t]) {
        $t = trim((string)$t);
        if ($t === '' || isset($seen[$p])) continue;
        $seen[$p] = 1;
        $li .= '<li><a href="' . rocH($p) . '">' . rocH($t) . '</a></li>';
    }
    if ($li === '') return '';
    return '<section class="hs-card" id="' . $id . '"><h2>' . rocH($title) . ($count ? ' <small>' . number_format(count($seen)) . '</small>' : '') . '</h2><ul class="hs-list">' . $li . '</ul>' . $more . '</section>';
}

function rocHsmBody(string $root, PDO $pdo): string {
    $rows = function (string $sql) use ($pdo): array { try { return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); } catch (\Throwable $e) { return []; } };
    $S = [];   // [id, menu name, html]
    $add = function (string $id, string $menu, string $html) use (&$S) { if ($html !== '') $S[] = [$id, $menu, $html]; };

    $main = [['/', 'Home'], ['/about/', 'About Run On Console'], ['/meet-the-owner/', 'Meet the owner: Omar Abobakar'], ['/author/omar-abobakar/', 'Articles by Omar Abobakar'], ['/how-we-check/', 'How we check games'],
        ['/reviews/', 'Reviews of Run On Console'], ['/updates/', 'Updates: blogs, guides and news'], ['/contact/', 'Contact us'], ['/suggestions/', 'Suggestions'], ['/write-for-us/', 'Write for us and advertising'],
        ['/terms-and-conditions/', 'Terms & Conditions'], ['/privacy-policy/', 'Privacy Policy & Affiliate Disclosure']];
    foreach ($rows("SELECT slug, title, page_type, category_slug FROM pages WHERE status = 'published' AND (is_noindex = 0 OR is_noindex IS NULL) ORDER BY title") as $r)
        $main[] = [($r['page_type'] ?? '') === 'category' && !empty($r['category_slug']) ? '/gaming-platforms/' . $r['category_slug'] . '/' . $r['slug'] . '/' : '/' . $r['slug'] . '/', $r['title']];
    $add('pages', 'Main pages', rocHsmSection('pages', 'Main pages', $main));

    $tools = [['/compatibility/', 'Can I run it? Game requirements checker'], ['/what-games-can-my-pc-run/', 'Which games can my PC run?'], ['/tools/bottleneck-calculator/', 'Bottleneck calculator'],
        ['/tools/pc-upgrade-planner/', 'PC upgrade planner'], ['/tools/gaming-pc-score/', 'Gaming PC score'], ['/can-i-run/pc-specs/', 'What are my PC specs?'], ['/can-i-run/gpu-tier-list/', 'GPU tier list'],
        ['/can-i-run/cpu-tier-list/', 'CPU tier list'], ['/can-i-run/gpu-compare/', 'Graphics card comparisons'], ['/can-i-run/game-sizes/', 'PC game sizes'], ['/can-i-run/steam-deck/', 'Steam Deck games'],
        ['/can-i-run/without-graphics-card/', 'Games that run without a graphics card'], ['/can-i-run/4gb-ram-games/', 'Games for 4 GB RAM'], ['/can-i-run/8gb-ram-games/', 'Games for 8 GB RAM'],
        ['/can-i-run/16gb-ram-games/', 'Games for 16 GB RAM'], ['/fps-reports/', 'FPS reports from players'], ['/upcoming-pc-games/', 'Upcoming PC games'], ['/pc-game-requirements-report-2026/', 'PC game requirements report 2026']];
    $games = []; $az = '';
    try {
        require_once $root . '/api/v1/agent-lib.php';
        require_once $root . '/api/v1/game-pages-lib.php';
        foreach (array_keys(ROC_GP_CARD_PAGES) as $c) $tools[] = [rocGpCardPath($c), rocGpCardShort($c) . ' games'];
        $all = rocGpAll($root);
        foreach (array_slice($all, 0, 100) as $g) $games[] = [rocGpPath($g), $g['name']];
        $az = '<p class="hs-more"><b>All ' . number_format(count($all)) . ' games A to Z:</b> ';
        foreach (array_merge(['0'], range('A', 'Z')) as $l) $az .= '<a href="/can-i-run/#l-' . $l . '">' . ($l === '0' ? '0-9' : $l) . '</a> ';
        $az .= '</p>';
    } catch (\Throwable $e) { error_log('html sitemap games: ' . $e->getMessage()); }
    $add('tools', 'Tools and lists', rocHsmSection('tools', 'PC tools and game lists', $tools));
    $add('gta-6', 'GTA 6', rocHsmSection('gta-6', 'GTA 6', [['/gta-6/', 'GTA 6: release date, price and PC'], ['/gta-6-urdu/', 'GTA 6 (Urdu)'], ['/gta-6-de/', 'GTA 6 (Deutsch)'], ['/gta-6-es/', 'GTA 6 (Español)'],
        ['/gta-6-pt/', 'GTA 6 (Português)'], ['/gta-6-fr/', 'GTA 6 (Français)'], ['/gta-6-ru/', 'GTA 6 (Русский)']]));
    $add('games', 'Games', rocHsmSection('games', 'Can I run it? Most popular games', $games, $az, false));

    $plat = [['/gaming-platforms/', 'All gaming platforms']];
    foreach ($rows("SELECT slug, title FROM gaming_categories WHERE status = 'published' ORDER BY sort_rank, title") as $r) $plat[] = ['/gaming-platforms/' . $r['slug'] . '/', $r['title']];
    $add('platforms', 'Platforms', rocHsmSection('platforms', 'Gaming platforms', $plat));

    $cats = [['/category/', 'All categories'], ['/products/', 'All products']]; $names = [];
    foreach ($rows("SELECT slug, name FROM product_categories WHERE status = 'published' ORDER BY sort_rank, name") as $r) { $cats[] = ['/category/' . $r['slug'] . '/', $r['name']]; $names[$r['slug']] = $r['name']; }
    $add('categories', 'Product categories', rocHsmSection('categories', 'Product categories', $cats));
    $by = []; $title = [];
    foreach ($rows("SELECT slug, title, category_slug FROM products WHERE status = 'published' ORDER BY title") as $r) { $by[(string)$r['category_slug']][] = ['/products/' . $r['slug'] . '/', $r['title']]; $title[$r['slug']] = $r['title']; }
    $h = ''; $n = 0;
    foreach ($names + array_fill_keys(array_keys($by), 'More products') as $slug => $name) {
        if (empty($by[$slug])) continue;
        $n += count($by[$slug]);
        $h .= '<h3>' . rocH($name) . '</h3><ul class="hs-list">' . implode('', array_map(function ($x) { return '<li><a href="' . rocH($x[0]) . '">' . rocH($x[1]) . '</a></li>'; }, $by[$slug])) . '</ul>';
    }
    if ($n) $add('products', 'Products', '<section class="hs-card" id="products"><h2>Products <small>' . number_format($n) . '</small></h2>' . $h . '</section>');

    $cmp = [['/compare/', 'Compare products']];
    $ct = json_decode((string)(($rows("SELECT setting_value FROM cms_settings WHERE setting_key = 'compare_texts'")[0] ?? [])['setting_value'] ?? ''), true);
    foreach ((array)$ct as $slug => $t)
        if (is_array($t) && !empty($t['summary']) && empty($t['hidden']) && preg_match('/^(.+)-vs-(.+)$/', (string)$slug, $m) && isset($title[$m[1]], $title[$m[2]])) $cmp[] = ['/compare/' . $slug . '/', $title[$m[1]] . ' vs ' . $title[$m[2]]];
    $add('compare', 'Comparisons', rocHsmSection('compare', 'Product comparisons', $cmp));

    $posts = ['guides' => [['/guides/', 'All guides']], 'blogs' => [['/blogs/', 'All blogs']], 'news' => [['/news/', 'All news']]];
    foreach ($rows("SELECT slug, title, category FROM blogs WHERE status = 'published' AND (is_noindex = 0 OR is_noindex IS NULL) ORDER BY published_at DESC") as $r)
        $posts[rocSectionOf($r)][] = ['/' . rocSectionOf($r) . '/' . $r['slug'] . '/', $r['title']];
    foreach (['guides' => 'Guides', 'blogs' => 'Blogs', 'news' => 'News'] as $k => $t) $add($k, $t, rocHsmSection($k, $t, $posts[$k]));

    $o = '<nav class="hs-nav" aria-label="Parts of the sitemap">';
    foreach ($S as [$id, $menu]) $o .= '<a href="#' . $id . '">' . rocH($menu) . '</a>';
    return $o . '</nav>' . implode('', array_column($S, 2));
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
    $h .= rocJsonLd(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => ROC_PUBLIC_URL . '/'], ['@type' => 'ListItem', 'position' => 2, 'name' => 'Sitemap', 'item' => $url]]]);
    $h .= '<style>.hs-card{border:1px solid #e2e8f0;border-radius:1.25rem;background:#fff;padding:1.2rem;scroll-margin-top:6rem}.hs-card h2{font:800 1.3rem Outfit,Inter,sans-serif;color:#0f172a;margin:0 0 .7rem}'
        . '.hs-card h2 small{font:700 .75rem Inter,sans-serif;color:#047857;background:#ecfdf5;border-radius:99px;padding:.15rem .55rem;vertical-align:middle}.hs-card h3{font:800 1rem Outfit,Inter,sans-serif;color:#0f172a;margin:1.1rem 0 .4rem}'
        . '.hs-list{list-style:none;margin:0;padding:0;columns:1;column-gap:1.5rem}@media(min-width:640px){.hs-list{columns:2}}@media(min-width:1024px){.hs-list{columns:3}}.hs-list li{break-inside:avoid;padding:.22rem 0;font-size:.9rem;line-height:1.4}'
        . '.hs-list a,.hs-more a{color:#047857;text-decoration:none;overflow-wrap:anywhere}.hs-list a:hover,.hs-more a:hover{text-decoration:underline}.hs-more{margin:1rem 0 0;font-size:.9rem;line-height:2}.hs-more a{display:inline-block;padding:0 .35rem;font-weight:700}'
        . '.hs-nav{display:flex;flex-wrap:wrap;gap:.5rem}.hs-nav a{border:1px solid #a7f3d0;border-radius:99px;padding:.4rem .85rem;font-size:.82rem;font-weight:700;color:#065f46;background:#ecfdf5;text-decoration:none}'
        . '.hs-xml{display:inline-block;background:#047857;color:#fff;border-radius:.8rem;padding:.6rem 1rem;font-weight:800;font-size:.88rem;text-decoration:none}'
        . 'html.roc-dark .hs-card{background:#0b1220;border-color:#1e293b}html.roc-dark .hs-card h2,html.roc-dark .hs-card h3,html.roc-dark .hs-more{color:#e2e8f0}html.roc-dark .hs-list a,html.roc-dark .hs-more a{color:#6ee7b7}'
        . 'html.roc-dark .hs-nav a,html.roc-dark .hs-card h2 small{background:rgba(16,185,129,.1);border-color:#065f46;color:#a7f3d0}</style>';
    $h .= "    <script src=\"/roc-nav.js\" defer></script>\n  ";
    $m = $mainOpen . '<div class="max-w-6xl mx-auto py-6 space-y-6">'
        . '<nav aria-label="Breadcrumb" class="text-xs text-slate-500 font-medium"><a href="/" class="hover:text-emerald-600">Home</a> <span aria-hidden="true">›</span> <span class="text-slate-700">Sitemap</span></nav>'
        . '<header class="space-y-3"><h1 class="font-display font-extrabold text-3xl sm:text-5xl text-slate-900 leading-tight">Sitemap</h1>'
        . '<p class="text-slate-700 leading-relaxed">All parts of Run On Console on one page. Looking for one game? Open the <a class="text-emerald-700 font-bold" href="/can-i-run/">full game list</a> and search by name.</p>'
        . '<a class="hs-xml" href="/sitemap.xml">XML sitemap (for search engines)</a></header>' . $body . '</div>';
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, (int)@filemtime($file) ?: time());
}
