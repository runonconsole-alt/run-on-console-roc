<?php
/**
 * Run On Console — things the CMS adds to every page of the website:
 *
 *   1. Announcement bar   a strip above the header (sale, offer, news, maintenance)
 *   2. Site code          custom CSS, code in <head>, HTML at the top and bottom of <body>
 *   3. Meta overrides     title and description for pages that are not in the database
 *                         (home, about, contact, product groups, list pages, …)
 *
 * Everything is published to public_html/cms-templates/site-layer.json and applied on
 * the server, so visitors and search engines get it in the HTML itself:
 *   - pages rendered by PHP (blogs, products, platforms, CMS pages) apply it in
 *     rocSendHtml() (blog-render.php) on every request;
 *   - built pages (home, about, contact, …) are rewritten in place when the CMS saves,
 *     and again after every deploy (cli-refresh-templates.php --apply).
 *
 * Each addition sits between <!--roc-layer-X--> markers and is removed before it is
 * added again, so applying twice changes nothing. A built page whose title was
 * overridden keeps its original title and description in the marker block, so
 * removing an override puts the original back.
 *
 * This file only defines functions; it is included by blog-render.php (no database
 * needed) and by the CMS endpoints (which also store the settings in cms_settings).
 */

if (defined('ROC_SITE_LAYER_LIB')) return;
define('ROC_SITE_LAYER_LIB', 1);

const ROC_LAYER_FILE = '/cms-templates/site-layer.json';
/** Where each part is stored (cms_settings.setting_key). */
const ROC_LAYER_KEYS = ['announcement' => 'site_announcement', 'code' => 'site_code', 'meta' => 'meta_overrides', 'code_pages' => 'site_code_pages',
                        'tracking' => 'site_tracking', 'noindex' => 'noindex_rules', 'sitemap' => 'sitemap_rules', 'nav' => 'site_nav',
                        'edits' => 'site_edits'];
/** Parts that are plain lists/maps (saved as they are, not merged with defaults). */
const ROC_LAYER_LISTS = ['meta', 'code_pages', 'noindex', 'nav', 'edits'];
/** Built pages live in these folders; the others are served by PHP or are not pages. */
const ROC_LAYER_SKIP_DIRS = ['api', 'cms', 'cms-templates', 'uploads', 'images', 'assets', 'fonts', 'products',
                             'categories', 'blogs', 'gaming-platforms', 'partnerships', 'policy', 'node_modules', 'cgi-bin', '.well-known'];
/** Pages served by PHP whose title and description can only be set here. */
const ROC_LAYER_PHP_PAGES = [
    '/blogs/'                    => 'Blogs: list of all posts',
    '/products/'                 => 'Products: all products',
    '/category/'                 => 'Categories: all categories',
    '/category/pc-hardware/'     => 'Category: PC Hardware group',
    '/category/gaming-hardware/' => 'Category: Gaming Hardware group',
    '/gaming-platforms/'         => 'Gaming platforms: all platforms',
];

function rocLayerDefaults(): array {
    return [
        'announcement' => ['enabled' => false, 'icon' => '📣', 'title' => '', 'text' => '', 'link_url' => '', 'link_text' => '',
                           'bg' => '#e4ff1a', 'fg' => '#111111', 'dismissible' => true, 'ends_at' => '', 'scroll' => true, 'speed' => 3],
        'code' => ['css' => '', 'head_html' => '', 'body_top_html' => '', 'body_end_html' => ''],
        'meta' => [],
        'code_pages' => [],
        // Tracking and verification codes (CMS > Settings). Until the CMS saves them, the
        // codes that used to be written in index.html stay in use.
        'tracking' => ['gtm' => 'GTM-TT93MFWB', 'ga4' => 'G-X5LQFPMR0C', 'clarity' => 'ybw9tw3qju',
                       'gsc' => 'google0dcacebd57bb2c52', 'bing' => '9C2164D8729DA6CB7999A97B8756BC22',
                       'pinterest' => '', 'facebook' => '', 'yandex' => '', 'gmb_url' => '', 'gmb_place_id' => '',
                       // Google AdSense: publisher ID and the ad units of the news pages (blog-render.php).
                       'adsense' => '', 'ad_side' => '', 'ad_list' => '', 'ad_article' => ''],
        'noindex' => [],                                   // ["/path/", "/old-section/*"]
        'sitemap' => ['exclude' => [], 'extra' => []],     // exclude: paths; extra: [{path, title}]
        'nav' => [],                                       // CMS > Menus & footer ([] = the site's own menu)
        'edits' => [],                                     // CMS > Site builder: [{id, scope, sel, text?, href?, src?, alt?, hide?, style?, html?, pos?}]
        'updated' => '',
    ];
}

/** Published settings (cached per request). */
function rocLayerLoad(string $root): array {
    static $cache = [];
    if (isset($cache[$root])) return $cache[$root];
    $d = rocLayerDefaults();
    $f = $root . ROC_LAYER_FILE;
    $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    if (is_array($j)) {
        $d['announcement'] = array_merge($d['announcement'], (array)($j['announcement'] ?? []));
        $d['code'] = array_merge($d['code'], (array)($j['code'] ?? []));
        $d['meta'] = (array)($j['meta'] ?? []);
        $d['code_pages'] = (array)($j['code_pages'] ?? []);
        if (is_array($j['tracking'] ?? null)) $d['tracking'] = array_merge($d['tracking'], $j['tracking']);
        $d['noindex'] = array_values(array_filter((array)($j['noindex'] ?? []), 'is_string'));
        if (is_array($j['sitemap'] ?? null)) $d['sitemap'] = array_merge($d['sitemap'], $j['sitemap']);
        $d['nav'] = is_array($j['nav'] ?? null) ? $j['nav'] : [];
        $d['edits'] = array_values(array_filter((array)($j['edits'] ?? []), 'is_array'));
        $d['updated'] = (string)($j['updated'] ?? '');
    }
    // Deploy 149: the Amazon tag (CMS > Social & Amazon tag, roc-site.json) goes into the HTML itself; roc-nav.js only
    // added it after the page loaded, so the built pages (home, checker) showed untagged links to crawlers and audits.
    $site = is_file($root . '/roc-site.json') ? json_decode((string)file_get_contents($root . '/roc-site.json'), true) : null;
    $d['amazon_tag'] = preg_match('/^[A-Za-z0-9-]{3,40}$/', (string)($site['amazon_tag'] ?? '')) ? (string)$site['amazon_tag'] : '';
    return $cache[$root] = $d;
}

function rocLayerH(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }

/* --------------------------------------------------------------- pieces */

/** The latest news story (set by api/v1/cms/news-engine-lib.php) while it is less than a day old. */
function rocLayerLiveNews(array $a): ?array {
    $t = trim((string)($a['live_title'] ?? '')); $u = trim((string)($a['live_url'] ?? ''));
    $at = strtotime((string)($a['live_at'] ?? '')) ?: 0;
    if ($t === '' || !preg_match('#^/news/[a-z0-9-]+/$#', $u) || $at < time() - 86400 || !empty($a['live_off'])) return null;
    return ['title' => $t, 'url' => $u];
}

function rocLayerAnnouncementOn(array $a): bool {
    if (rocLayerLiveNews($a)) return true;                          // a new story shows the bar by itself
    if (empty($a['enabled']) || (trim((string)$a['title']) === '' && trim((string)$a['text']) === '')) return false;
    $end = trim((string)($a['ends_at'] ?? ''));
    return $end === '' || strtotime($end) === false || strtotime($end) > time();
}

function rocLayerAnnouncementCss(): string {
    // Sticky at the top (stays visible while scrolling); the site header (sticky top-0)
    // moves down by the bar's height (--roc-ann-h, set by the bar's script).
    return '.roc-ann{position:sticky;top:0;z-index:1001;background:var(--roc-ann-bg);color:var(--roc-ann-fg);'
        . 'font:500 13px/1.45 Inter,system-ui,-apple-system,"Segoe UI",sans-serif;padding:10px 46px 10px 16px;text-align:center;overflow:hidden}'
        . '.roc-ann[hidden]{display:none}.roc-ann p{margin:0}.roc-ann strong{font-weight:800}'
        . 'header.sticky{top:var(--roc-ann-h,0px)!important}'
        // overflow-x:hidden on html/body stops position:sticky from working; clip keeps the same look.
        . 'html,body{overflow-x:clip!important}'
        . '.roc-ann a{color:inherit;text-decoration:underline;text-underline-offset:2px;font-weight:700;margin-left:6px;white-space:nowrap}'
        . '.roc-ann-x{position:absolute;right:6px;top:50%;transform:translateY(-50%);background:var(--roc-ann-bg);border:0;color:inherit;'
        . 'font-size:22px;line-height:1;cursor:pointer;padding:6px 10px;border-radius:8px;z-index:1}.roc-ann-x:hover{filter:brightness(.92)}'
        // Running text: enters from the right, leaves on the left, starts again. Pauses under the mouse.
        . '.roc-ann-live{display:inline-block;background:#dc2626;color:#fff;font-weight:800;font-size:11px;letter-spacing:.06em;padding:2px 7px;border-radius:6px;margin-right:4px;animation:roc-ann-blink 1.6s ease-in-out infinite}'
        . '.roc-ann a.roc-ann-news{text-decoration:none;font-weight:700;margin-left:2px}'
        . '@keyframes roc-ann-blink{50%{opacity:.55}}'
        . '.roc-ann-run{text-align:left;white-space:nowrap}'
        . '.roc-ann-run p{display:inline-block;padding-left:100%;animation:roc-ann-run var(--roc-ann-dur,20s) linear infinite}'
        . '.roc-ann-run:hover p{animation-play-state:paused}'
        . '@keyframes roc-ann-run{from{transform:translateX(0)}to{transform:translateX(-100%)}}'
        . '@media (prefers-reduced-motion:reduce){.roc-ann-run{text-align:center;white-space:normal}.roc-ann-run p{padding-left:0;animation:none}}';
}

function rocLayerAnnouncementHtml(array $a): string {
    $live = rocLayerLiveNews($a);
    $own = !empty($a['enabled']) && (trim((string)$a['title']) !== '' || trim((string)$a['text']) !== '');
    if (!$own) { $a['title'] = ''; $a['text'] = ''; $a['link_url'] = ''; $a['icon'] = ''; }
    $title = trim((string)$a['title']); $text = trim((string)$a['text']);
    $url = trim((string)$a['link_url']); $label = trim((string)$a['link_text']) ?: 'Learn more';
    $id = substr(md5($title . '|' . $text . '|' . $url . '|' . ($live['url'] ?? '')), 0, 10);
    $end = strtotime((string)($a['ends_at'] ?? '')) ?: 0;
    $run = !empty($a['scroll']);
    // Speed: 1 slow … 5 fast. Longer messages get more time so they read at the same pace.
    $speed = max(1, min(5, (int)($a['speed'] ?? 3)));
    $dur = (int)round((12 + mb_strlen($title . $text . ($url !== '' ? $label : '')) * 0.18) * (1.6 - $speed * 0.2));
    $p = (trim((string)$a['icon']) !== '' ? '<span aria-hidden="true">' . rocLayerH((string)$a['icon']) . '</span> ' : '')
        . ($title !== '' ? '<strong>' . rocLayerH($title) . '</strong>' : '')
        . ($title !== '' && $text !== '' ? ' — ' : '')
        . rocLayerH($text)
        . ($url !== '' ? '<a href="' . rocLayerH($url) . '"' . (preg_match('#^https?://#i', $url) && stripos($url, 'runonconsole.com') === false ? ' target="_blank" rel="noopener"' : '') . '>' . rocLayerH($label) . '</a>' : '')
        // Latest news: "LIVE" + its headline, linked to the story on this site.
        . ($live ? ($own ? ' &nbsp;·&nbsp; ' : '') . '<span class="roc-ann-live">LIVE</span> <a class="roc-ann-news" href="' . rocLayerH($live['url']) . '">'
            . rocLayerH($live['title']) . '</a> <a href="' . rocLayerH($live['url']) . '">Read now &rarr;</a>' : '');
    if ($live && !$own) { $a['bg'] = $a['bg'] ?: '#e4ff1a'; }
    $h = '<div class="roc-ann' . ($run ? ' roc-ann-run' : '') . '" id="roc-ann" data-ann="' . $id . '" data-end="' . ($end * 1000) . '" role="region" aria-label="Announcement"'
        . ' style="--roc-ann-bg:' . rocLayerH((string)$a['bg']) . ';--roc-ann-fg:' . rocLayerH((string)$a['fg']) . ($run ? ';--roc-ann-dur:' . $dur . 's' : '') . '"><p>' . $p . '</p>';
    if (!empty($a['dismissible'])) {
        $h .= '<button type="button" class="roc-ann-x" aria-label="Close announcement" onclick="var b=this.parentNode;b.hidden=true;document.documentElement.style.setProperty(\'--roc-ann-h\',\'0px\');try{localStorage.setItem(\'roc-ann-x\',b.getAttribute(\'data-ann\'))}catch(e){}">&times;</button>';
    }
    // Hide when closed or expired; otherwise tell the sticky header how far to move down.
    $h .= '</div><script>(function(){var b=document.getElementById("roc-ann");if(!b)return;var e=+b.getAttribute("data-end"),r=document.documentElement;'
        . 'try{if((e&&Date.now()>e)||localStorage.getItem("roc-ann-x")===b.getAttribute("data-ann"))b.hidden=true}catch(x){}'
        . 'function h(){r.style.setProperty("--roc-ann-h",(b.hidden?0:b.offsetHeight)+"px")}h();addEventListener("resize",h);addEventListener("load",h)})();</script>';
    return $h;
}

/* ------------------------------------------------------------- tracking */

/** <head> code for the saved tracking and verification IDs (IDs are validated on save). */
function rocLayerTrackingHead(array $t, string $path): string {
    $h = '';
    $id = function ($k, $re) use ($t) { $v = trim((string)($t[$k] ?? '')); return preg_match($re, $v) ? $v : ''; };
    if ($v = $id('gsc', '/^[A-Za-z0-9_-]{10,120}$/')) $h .= '<meta name="google-site-verification" content="' . $v . '" />';
    if ($v = $id('bing', '/^[A-Za-z0-9]{10,64}$/')) $h .= '<meta name="msvalidate.01" content="' . $v . '" />';
    if ($v = $id('pinterest', '/^[A-Za-z0-9]{10,64}$/')) $h .= '<meta name="p:domain_verify" content="' . $v . '" />';
    if ($v = $id('facebook', '/^[A-Za-z0-9]{10,64}$/')) $h .= '<meta name="facebook-domain-verification" content="' . $v . '" />';
    if ($v = $id('yandex', '/^[A-Za-z0-9]{10,64}$/')) $h .= '<meta name="yandex-verification" content="' . $v . '" />';
    // Deploy 141: Google Tag Manager, GA4 and Clarity took 1-3 s of a phone's main thread before the page could be
    // used (Lighthouse, 2026-10-29). Their queues start at once (no hit is lost: dataLayer, gtag and clarity calls
    // wait in them), and the scripts load on the first scroll, tap or key, or 3.5 s after the page has loaded.
    $later = [];
    if ($v = $id('gtm', '/^GTM-[A-Z0-9]{4,12}$/')) {
        $h .= "<script>window.dataLayer=window.dataLayer||[];window.dataLayer.push({'gtm.start':new Date().getTime(),event:'gtm.js'});</script>";
        $later[] = 'https://www.googletagmanager.com/gtm.js?id=' . $v;
    }
    if ($v = $id('ga4', '/^G-[A-Z0-9]{4,15}$/')) {
        $h .= "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','" . $v . "');</script>";
        $later[] = 'https://www.googletagmanager.com/gtag/js?id=' . $v;
    }
    // Google AdSense: the account tag on every page (approval and Auto ads); units only where a slot is set.
    if ($v = $id('adsense', '/^ca-pub-\d{10,20}$/')) {
        $h .= '<meta name="google-adsense-account" content="' . $v . '" />'
            . '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . $v . '" crossorigin="anonymous"></script>';
    }
    if ($v = $id('clarity', '/^[a-z0-9]{6,20}$/')) {
        $h .= '<script>window.clarity=window.clarity||function(){(window.clarity.q=window.clarity.q||[]).push(arguments)};</script>';
        $later[] = 'https://www.clarity.ms/tag/' . $v;
    }
    if ($later) {
        $h .= '<script>(function(u){var done=0,ev=["scroll","pointerdown","keydown","touchstart"];function go(){if(done)return;done=1;'
            . 'ev.forEach(function(e){removeEventListener(e,go,{passive:true})});u.forEach(function(s){var j=document.createElement("script");j.async=true;j.src=s;document.head.appendChild(j)})}'
            . 'ev.forEach(function(e){addEventListener(e,go,{passive:true})});if(document.readyState==="complete")setTimeout(go,3500);else addEventListener("load",function(){setTimeout(go,3500)})})('
            . json_encode($later, JSON_UNESCAPED_SLASHES) . ');</script>';
    }
    // The author page (Deploy 149, was the ROC Team page of Deploy 82): Omar Abobakar, founder, who approves every post.
    if ($path === '/author/omar-abobakar/') {
        $h .= '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'ProfilePage',
            'url' => 'https://runonconsole.com/author/omar-abobakar/', 'name' => 'Omar Abobakar, founder of Run On Console',
            'mainEntity' => ['@type' => 'Person', '@id' => 'https://runonconsole.com/author/omar-abobakar/#person', 'name' => 'Omar Abobakar',
                'url' => 'https://runonconsole.com/author/omar-abobakar/', 'image' => 'https://runonconsole.com/images/omar-abobakar.jpg',
                'jobTitle' => 'Founder of Run On Console', 'sameAs' => ['https://www.linkedin.com/in/omar-abo-bakar/'],
                'description' => 'Omar Abobakar is the founder of Run On Console and a digital marketer by profession. He sets the checks every AI-drafted blog, guide and news article must pass and corrects what readers report.',
                'worksFor' => ['@id' => 'https://runonconsole.com/#organization', '@type' => 'Organization', 'name' => 'Run On Console', 'url' => 'https://runonconsole.com/']]], JSON_UNESCAPED_SLASHES) . '</script>';
    }
    // Google Business Profile: linked from the Organization on the home page.
    $gmb = trim((string)($t['gmb_url'] ?? ''));
    if ($path === '/' && preg_match('#^https://[^\s"<>]+$#', $gmb)) {
        $h .= '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'Organization',
            '@id' => 'https://runonconsole.com/#organization', 'name' => 'Run On Console', 'url' => 'https://runonconsole.com',
            'logo' => 'https://runonconsole.com/images/logo-512.png', 'sameAs' => [$gmb]], JSON_UNESCAPED_SLASHES) . '</script>';
    }
    return $h;
}

function rocLayerTrackingBodyTop(array $t): string {
    $v = trim((string)($t['gtm'] ?? ''));
    return preg_match('/^GTM-[A-Z0-9]{4,12}$/', $v)
        ? '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $v . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' : '';
}

/** Is $path covered by a list of rules ("/exact/" or "/prefix/*")? */
function rocLayerPathIn(string $path, array $rules): bool {
    foreach ($rules as $r) {
        $r = (string)$r;
        if ($r === '') continue;
        if (substr($r, -1) === '*' ? strpos($path, substr($r, 0, -1)) === 0 : $r === $path) return true;
    }
    return false;
}

/** CMS > Sitemap: true when this address must not be listed in any sitemap. */
function rocLayerSitemapSkip(string $root, string $loc): bool {
    $L = rocLayerLoad($root);
    $path = (string)(parse_url($loc, PHP_URL_PATH) ?: '/');
    return rocLayerPathIn($path, (array)($L['sitemap']['exclude'] ?? [])) || rocLayerPathIn($path, (array)($L['noindex'] ?? []))
        || rocLayerPathIn($path, rocLayerRedirectFroms($root));
}

/** Addresses redirected (or gone) by CMS > Settings > Redirects, read from .htaccess: ["/old/", "/old-blog/*"]. */
function rocLayerRedirectFroms(string $root): array {
    static $cache = [];
    if (isset($cache[$root])) return $cache[$root];
    $out = []; $in = false;
    foreach (preg_split('/\R/', (string)@file_get_contents($root . '/.htaccess')) as $line) {
        $t = trim($line);
        if (strpos($t, '# ROC cms-redirects BEGIN') === 0) { $in = true; continue; }
        if (strpos($t, '# ROC cms-redirects END') === 0) break;
        if (!$in || !preg_match('/^RewriteRule\s+\^(\S*?)(\/\?\$|\(\/\.\*\)\?\$)\s+\S+\s+\[([^\]]*)\]/', $t, $m)) continue;
        if (!preg_match('/(^|,)(R=\d+|G)(,|$)/', $m[3])) continue;      // a "keep" rule, not a redirect
        $p = '/' . stripslashes($m[1]);
        $out[] = $m[2] === '/?$' ? rtrim($p, '/') . '/' : rtrim($p, '/') . '/*';
        if ($m[2] !== '/?$') $out[] = rtrim($p, '/') . '/';
    }
    return $cache[$root] = $out;
}

/* ------------------------------------------------------------ site builder */
/* CMS > Site builder: changes made by clicking on the page. Looks (colours, sizes,
   hiding) become CSS here, so they show from the first paint. Text, links, pictures and
   added blocks are put in by /roc-edits.js after React has taken over the page, and again
   whenever React redraws it. Each change has a scope: "*" (whole site), "/products/*"
   (pages like this) or one address. */

const ROC_EDIT_STYLE = ['color', 'background-color', 'font-size', 'font-weight', 'text-align', 'padding', 'margin',
                        'border-radius', 'line-height', 'letter-spacing', 'text-transform'];

function rocEditScope(string $scope, string $path): bool {
    if ($scope === '*') return true;
    if (substr($scope, -1) === '*') { $pre = substr($scope, 0, -1); return strpos($path, $pre) === 0 && $path !== $pre; }
    return $scope === $path;
}

/** CSS for the changes that apply to $path (same rules as cssFor() in /roc-edits.js). */
function rocEditCss(array $edits, string $path): string {
    $out = '';
    foreach ($edits as $e) {
        if (!rocEditScope((string)($e['scope'] ?? ''), $path)) continue;
        $sel = (string)($e['sel'] ?? '');
        if ($sel === '' || preg_match('/[<{};]/', $sel)) continue;
        $rules = [];
        if (!empty($e['hide'])) $rules[] = 'display:none!important';
        foreach ((array)($e['style'] ?? []) as $k => $v) {
            if (in_array($k, ROC_EDIT_STYLE, true) && preg_match('/^[#a-zA-Z0-9 .,%()\-]{1,60}$/', (string)$v)) $rules[] = $k . ':' . $v . '!important';
        }
        if ($rules) $out .= $sel . '{' . implode(';', $rules) . '}';
    }
    return $out;
}

/** What goes in <head> when the site builder has changes. */
function rocEditHead(array $edits, string $path): string {
    if (!$edits) return '';
    $v = @filemtime(dirname(__DIR__, 3) . '/roc-edits.js') ?: 1;
    return '<style id="roc-edits-css">' . str_ireplace('</style', '<\/style', rocEditCss($edits, $path)) . '</style>'
        . '<script>window.__ROC_EDITS=' . json_encode(array_values($edits), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>'
        . '<script src="/roc-edits.js?v=' . $v . '" defer></script>';
}

/* ---------------------------------------------------------- menus & footer */
/* CMS > Menus & footer. The markup below mirrors src/components/Header.jsx,
   ValuePropsFooter.jsx and BrandLogo.jsx (the parts marked data-roc-region /
   data-roc-text / data-roc-logo) so React hydrates the same HTML. */

function rocNavIcon(string $name, string $cls): string {
    static $icons = null;
    if ($icons === null) $icons = json_decode((string)@file_get_contents(__DIR__ . '/nav-icons.json'), true) ?: [];
    $svg = (string)($icons[$name] ?? ($icons['link'] ?? ''));
    return '<span class="inline-flex" aria-hidden="true">' . str_replace('__CLS__', $cls, $svg) . '</span>';
}

/** Same rule as navIsActive() in src/data/siteNav.js. */
function rocNavActive(string $url, string $path): bool {
    return $path === $url || ($url !== '/' && substr($url, -1) === '/' && strpos($path, $url) === 0);
}

function rocNavHeader(array $items, string $path): string {
    $on = 'bg-emerald-600 text-white shadow-sm';
    $off = 'text-slate-700 hover:text-emerald-700 hover:bg-emerald-50';
    $h = ''; $n = count($items);
    foreach (array_values($items) as $i => $it) {
        $url = (string)($it['url'] ?? '/'); $label = rocLayerH((string)($it['label'] ?? ''));
        $active = rocNavActive($url, $path);
        $kids = array_values((array)($it['children'] ?? []));
        if (!$kids) {
            $h .= '<a href="' . rocLayerH($url) . '" class="px-1.5 xl:px-2.5 py-1.5 text-[10px] xl:text-xs font-display font-extrabold uppercase tracking-wide rounded-xl transition-all whitespace-nowrap'
                . ($i === $n - 1 ? ' mr-1 lg:mr-2' : '') . ' ' . ($active ? $on : $off) . '">' . $label . '</a>';
            continue;
        }
        $h .= '<div class="relative roc-dd"><a href="' . rocLayerH($url) . '" class="px-1.5 xl:px-2.5 py-1.5 text-[10px] xl:text-xs font-display font-extrabold uppercase tracking-tight rounded-xl flex items-center gap-0.5 transition-all whitespace-nowrap ' . ($active ? $on : $off) . '">'
            . '<span>' . $label . '</span>' . rocNavIcon('chevron-down', 'w-3 h-3 transition-transform duration-300') . '</a>'
            . '<div class="roc-dd-panel mega-dropdown-mirror absolute top-full left-0 sm:left-1/2 sm:-translate-x-1/2 mt-2 w-[320px] rounded-3xl p-3 shadow-2xl space-y-1.5 animate-page-in z-[99999]">';
        foreach ($kids as $c) {
            $h .= '<a href="' . rocLayerH((string)($c['url'] ?? '/')) . '" class="dropdown-tile p-2.5 rounded-xl cursor-pointer flex items-center justify-between gap-2.5 group no-underline">'
                . '<div class="flex items-center gap-2.5 min-w-0"><div class="w-9 h-9 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0 group-hover:bg-emerald-600 group-hover:text-white transition-colors">'
                . rocNavIcon((string)($c['icon'] ?? 'link') ?: 'link', 'w-4 h-4') . '</div>'
                . '<div class="min-w-0"><span class="block font-display font-bold text-xs text-slate-900 group-hover:text-emerald-700 truncate">' . rocLayerH((string)($c['title'] ?? '')) . '</span>'
                . '<span class="text-[10px] text-slate-500 block truncate">' . rocLayerH((string)($c['desc'] ?? '')) . '</span></div></div>'
                . rocNavIcon('arrow-right', 'w-3.5 h-3.5 text-slate-400 group-hover:text-emerald-600 shrink-0') . '</a>';
        }
        $b = (array)($it['button'] ?? []);
        if (trim((string)($b['label'] ?? '')) !== '') {
            $h .= '<a href="' . rocLayerH((string)($b['url'] ?? '/')) . '" class="block text-center text-xs font-display font-extrabold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl py-2 no-underline">' . rocLayerH((string)$b['label']) . '</a>';
        }
        $h .= '</div></div>';
    }
    return $h;
}

function rocNavFooterPoints(array $points): string {
    $h = '';
    foreach (array_values($points) as $i => $p) {
        $h .= '<div class="flex items-center gap-2 text-xs font-semibold ' . ($i === 0 ? 'text-emerald-300' : 'text-emerald-300/80') . '">'
            . rocNavIcon((string)($p['icon'] ?? 'check') ?: 'check', 'w-4 h-4 text-emerald-400 shrink-0') . '<span>' . rocLayerH((string)($p['text'] ?? '')) . '</span></div>';
    }
    return $h;
}

function rocNavFooterCols(array $cols): string {
    // The brand part takes 5 of 12 and FOLLOW US 3 (both in the built page), the menu columns the other 4
    // (two columns: the same width, so there is no empty gap between them).
    $spans = [1 => [4], 2 => [2, 2], 3 => [2, 1, 1], 4 => [1, 1, 1, 1]];
    $cols = array_values($cols); $n = count($cols); $h = '';
    foreach ($cols as $i => $c) {
        $h .= '<div class="lg:col-span-' . (($spans[$n] ?? [])[$i] ?? 2) . ' space-y-3">'
            . '<p class="m-0 tracking-tight font-display font-extrabold text-xs text-emerald-300 uppercase tracking-wider flex items-center gap-1.5">'
            . rocNavIcon((string)($c['icon'] ?? 'link') ?: 'link', 'w-3.5 h-3.5 text-emerald-400') . '<span>' . rocLayerH((string)($c['title'] ?? '')) . '</span></p>'
            . '<ul class="space-y-2 text-xs text-emerald-100/80 font-medium">';
        foreach ((array)($c['links'] ?? []) as $l) {
            $h .= '<li><a href="' . rocLayerH((string)($l['url'] ?? '/')) . '" class="hover:text-emerald-300 transition-colors flex items-center gap-2 text-left no-underline">'
                . rocNavIcon((string)($l['icon'] ?? 'link') ?: 'link', 'w-3.5 h-3.5 text-emerald-400') . '<span>' . rocLayerH((string)($l['label'] ?? '')) . '</span></a></li>';
        }
        $h .= '</ul></div>';
    }
    return $h;
}

/** Replaces the inside of every element carrying $attr="$value" (nested same-name tags allowed). */
function rocNavReplaceInner(string $html, string $attr, string $value, string $inner): string {
    $needle = $attr . '="' . $value . '"';
    $from = 0;
    while (($p = strpos($html, $needle, $from)) !== false) {
        $open = strrpos(substr($html, 0, $p), '<');
        if ($open === false || !preg_match('/^<([a-z0-9]+)/i', substr($html, $open, 20), $m)) break;
        $tag = strtolower($m[1]);
        $start = strpos($html, '>', $p) + 1;
        // Find the matching close tag.
        $depth = 1; $i = $start;
        while ($depth > 0 && preg_match('#<(/?)' . $tag . '\b[^>]*>#i', $html, $mm, PREG_OFFSET_CAPTURE, $i)) {
            $isClose = $mm[1][0] === '/';
            $selfClose = !$isClose && substr($mm[0][0], -2) === '/>';
            if ($isClose) $depth--; elseif (!$selfClose) $depth++;
            $i = $mm[0][1] + strlen($mm[0][0]);
            if ($depth === 0) { $end = $mm[0][1]; break; }
        }
        if (!isset($end)) break;
        $html = substr($html, 0, $start) . $inner . substr($html, $end);
        $from = $start + strlen($inner);
        unset($end);
    }
    return $html;
}

/** Applies the saved menu, footer and logo to a page (when the CMS has saved them). */
function rocNavApply(string $html, string $path, array $nav): string {
    if (!empty($nav['header']) && is_array($nav['header'])) $html = rocNavReplaceInner($html, 'data-roc-region', 'header-nav', rocNavHeader($nav['header'], $path));
    $f = (array)($nav['footer'] ?? []);
    if ($f) {
        if (isset($f['points'])) $html = rocNavReplaceInner($html, 'data-roc-region', 'footer-points', rocNavFooterPoints((array)$f['points']));
        if (isset($f['columns'])) $html = rocNavReplaceInner($html, 'data-roc-region', 'footer-cols', rocNavFooterCols((array)$f['columns']));
        if (isset($f['about'])) $html = rocNavReplaceInner($html, 'data-roc-text', 'footer-about', rocLayerH((string)$f['about']));
        if (isset($f['copyright'])) $html = rocNavReplaceInner($html, 'data-roc-text', 'footer-copyright', rocLayerH(preg_replace('/\{(?:year|\d{4})\}/i', date('Y'), (string)$f['copyright'])));
        if (isset($f['disclaimer'])) $html = rocNavReplaceInner($html, 'data-roc-text', 'footer-disclaimer', rocLayerH((string)$f['disclaimer']));
    }
    $lg = (array)($nav['logo'] ?? []);
    foreach (['line1', 'line2', 'tagline'] as $k) if (isset($lg[$k])) $html = rocNavReplaceInner($html, 'data-roc-logo', $k, rocLayerH((string)$lg[$k]));
    if (trim((string)($lg['image'] ?? '')) !== '') {
        $html = rocNavReplaceInner($html, 'data-roc-logo', 'icon', '<img src="' . rocLayerH((string)$lg['image']) . '" alt="" class="w-full h-full object-cover rounded-[inherit]"/>');
    }
    return $html;
}

/** The site's own menu (src/data/siteNav.js, written by scripts/generate-nav-icons.mjs). */
function rocNavDefault(): array {
    static $d = null;
    if ($d === null) $d = json_decode((string)@file_get_contents(__DIR__ . '/nav-default.json'), true) ?: [];
    return $d;
}

/* ---------------------------------------------------------------- apply */

/** Removes earlier additions; returns [html, originals|null]. */
/**
 * Deploy 141: the Google Fonts stylesheet blocked the first paint for about a second on phones. It now loads
 * without blocking (preload, then a stylesheet; plain link for browsers without JavaScript) and without JetBrains
 * Mono, which only code boxes used (they fall back to the system monospace font). Runs once per page: a page that
 * already has the new link is left as it is.
 */
const ROC_LAYER_FONTS = 'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Outfit:wght@400;500;600;700;800&display=swap';
function rocLayerFonts(string $html): string {
    if (!preg_match('#<link\b[^>]*href="https://fonts\.googleapis\.com/css2\?[^"]*"[^>]*rel="stylesheet"[^>]*>#i', $html, $m, PREG_OFFSET_CAPTURE)) return $html;
    $u = htmlspecialchars(ROC_LAYER_FONTS, ENT_QUOTES);
    $new = '<link rel="preload" as="style" href="' . $u . '" onload="this.onload=null;this.rel=\'stylesheet\'"><noscript><link rel="stylesheet" href="' . $u . '"></noscript>';
    return substr($html, 0, $m[0][1]) . $new . substr($html, $m[0][1] + strlen($m[0][0]));
}

function rocLayerStrip(string $html): array {
    $orig = null;
    if (preg_match('#<!--roc-orig:([A-Za-z0-9+/=]+)-->#', $html, $m)) {
        $o = json_decode((string)base64_decode($m[1]), true);
        if (is_array($o)) $orig = $o;
    }
    $html = (string)preg_replace('#<!--roc-layer-(head|top|end)-->.*?<!--/roc-layer-\1-->#s', '', $html);
    if ($orig) {
        $html = rocLayerSetMeta($html, (string)($orig['t'] ?? ''), (string)($orig['d'] ?? ''));
        if (isset($orig['r'])) $html = rocLayerSetRobots($html, (string)$orig['r']);
    }
    return [$html, $orig];
}

function rocLayerGetMeta(string $html): array {
    $t = preg_match('#<title>(.*?)</title>#is', $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    $d = preg_match('#<meta\s+name="description"\s+content="([^"]*)"#i', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    return [$t, $d];
}

function rocLayerGetRobots(string $html): string {
    return preg_match('#<meta\s+name="robots"\s+content="([^"]*)"#i', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
}
function rocLayerSetRobots(string $html, string $value): string {
    if ($value === '') return $html;
    if (preg_match('#<meta\s+name="robots"\s+content="[^"]*"#i', $html)) {
        return (string)preg_replace('#(<meta\s+name="robots"\s+content=")[^"]*(")#i', '${1}' . rocLayerH($value) . '${2}', $html, 1);
    }
    return (string)preg_replace('#</head>#i', '<meta name="robots" content="' . rocLayerH($value) . '" /></head>', $html, 1);
}

/** Puts a title and/or description into <title> and the description, Open Graph and X tags. */
function rocLayerSetMeta(string $html, string $title, string $desc): string {
    $rep = function (string $html, string $attr, string $name, string $value): string {
        return (string)preg_replace_callback('#(<meta\s+' . $attr . '="' . preg_quote($name, '#') . '"\s+content=")[^"]*(")#i',
            function ($m) use ($value) { return $m[1] . rocLayerH($value) . $m[2]; }, $html, 1);
    };
    if ($title !== '') {
        $html = (string)preg_replace_callback('#<title>.*?</title>#is', function () use ($title) { return '<title>' . rocLayerH($title) . '</title>'; }, $html, 1);
        foreach ([['name', 'title'], ['property', 'og:title'], ['name', 'twitter:title']] as [$a, $n]) $html = $rep($html, $a, $n, $title);
    }
    if ($desc !== '') {
        foreach ([['name', 'description'], ['property', 'og:description'], ['name', 'twitter:description']] as [$a, $n]) $html = $rep($html, $a, $n, $desc);
    }
    return $html;
}

/** Every Amazon link in the page carries the site's affiliate tag (an old or missing tag is replaced). */
function rocLayerAmazonTag(string $html, string $tag): string {
    return (string)preg_replace_callback('#href="(https?://(?:www\.)?amazon\.[a-z.]+/[^"]*)"#i', function ($m) use ($tag) {
        $u = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $u = rtrim((string)preg_replace('/([?&])tag=[^&#]*&?/i', '$1', $u), '?&');
        $u .= (strpos($u, '?') === false ? '?' : '&') . 'tag=' . rawurlencode($tag);
        return 'href="' . htmlspecialchars($u, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
    }, $html);
}

/**
 * Adds the announcement, site code and (when $metaOn) the meta override for $path.
 * Safe to run on HTML that already has them.
 */
function rocLayerApply(string $html, string $path, array $L, bool $metaOn = true): string {
    if (stripos($html, '</head>') === false || !preg_match('#<body\b[^>]*>#i', $html)) return $html;
    // Deploy 220: no store links, product pages or affiliate notes on any page (api/v1/no-shop-lib.php).
    if (is_file(dirname(__DIR__) . '/no-shop-lib.php')) { require_once dirname(__DIR__) . '/no-shop-lib.php'; $html = rocNoShopHtml($html); }
    $hadNav = strpos($html, 'window.__ROC_NAV') !== false;     // this page shows a CMS menu now
    // Home page date (Deploy 97): set by ai-files-lib.php; a CMS save keeps the one already on the page.
    $homeDate = (string)($L['home_modified'] ?? '');
    if ($path === '/' && $homeDate === '' && preg_match('#<script type="application/ld\+json" id="roc-home-page">[^<]*?"dateModified":"([^"]+)"#s', $html, $m)) $homeDate = $m[1];
    if ($path === '/' && $homeDate === '') $homeDate = (string)($L['home_fallback'] ?? '');
    // Deploy 161: fresh links in the home page's HTML (ai-files-lib.php rocAiHomeFresh); other saves leave them as they are.
    if ($path === '/' && trim((string)($L['home_fresh'] ?? '')) !== '') $html = rocNavReplaceInner($html, 'data-roc-home-fresh', '', (string)$L['home_fresh']);
    [$html, $orig] = rocLayerStrip($html);
    $html = rocLayerFonts($html);
    // Deploy 146: the footer of the built pages says "© {year}" until JavaScript runs; crawlers that read the HTML saw it.
    $html = (string)preg_replace('/©\s*\{(?:year|\d{4})\}/u', '© ' . date('Y'), $html);
    // Deploy 143: Google ignores meta keywords, and every page carried the home page's list.
    $html = (string)preg_replace('#\s*<meta\s+name="keywords"[^>]*>#i', '', $html);
    // Deploy 149: one robots rule on every page (About, Compatibility, Write for Us had no large image previews).
    $html = (string)preg_replace('#(<meta\s+name="robots"\s+content=")index,\s*follow(")#i', '${1}index, follow, max-image-preview:large${2}', $html, 1);
    if (($L['amazon_tag'] ?? '') !== '') $html = rocLayerAmazonTag($html, (string)$L['amazon_tag']);

    // CMS > Menus & footer: draw the saved menu; after a reset, draw the default one again.
    $nav = (array)($L['nav'] ?? []);
    if ($nav && function_exists('rocNoShopNav')) $nav = rocNoShopNav($nav);   // Deploy 220: no product pages in the menu
    if ($nav || $hadNav) {
        $use = $nav ?: rocNavDefault();
        if (function_exists('rocNoShopNav')) $use = rocNoShopNav($use);
        if ($use) {
            $html = rocNavApply($html, $path, $use);
            if (trim((string)($use['logo']['image'] ?? '')) === '' && strpos($html, 'object-cover rounded-[inherit]') !== false) {
                $svg = (string)@file_get_contents(__DIR__ . '/nav-logo.svg');
                if ($svg !== '') $html = rocNavReplaceInner($html, 'data-roc-logo', 'icon', $svg);
            }
        }
    }

    $head = '';
    $ov = $metaOn ? ($L['meta'][$path] ?? null) : null;
    $hasOv = is_array($ov) && (trim((string)($ov['title'] ?? '')) !== '' || trim((string)($ov['description'] ?? '')) !== '');
    $noindex = rocLayerPathIn($path, (array)($L['noindex'] ?? []));
    if ($hasOv || $noindex) {
        [$t0, $d0] = rocLayerGetMeta($html);
        $head .= '<!--roc-orig:' . base64_encode((string)json_encode(['t' => $t0, 'd' => $d0, 'r' => rocLayerGetRobots($html)])) . '-->';
    }
    if ($hasOv) {
        $head .= '<meta name="roc-meta-override" content="1" />';
        $html = rocLayerSetMeta($html, trim((string)($ov['title'] ?? '')), trim((string)($ov['description'] ?? '')));
    }
    if ($noindex) $html = rocLayerSetRobots($html, 'noindex, follow');      // CMS > Settings > Noindex rules
    $head .= rocLayerTrackingHead((array)($L['tracking'] ?? []), $path);
    // RSS feed (Deploy 97, blog-render.php rocFeed) for feed readers and AI search, on every page.
    if ($path !== '/404' && stripos($html, 'application/rss+xml') === false)
        $head .= '<link rel="alternate" type="application/rss+xml" title="Run On Console: blogs, news and guides" href="https://runonconsole.com/feed.xml" />';
    // The home page itself: the same name and description as its meta tags (also after a Metas
    // override), and the date of the newest post or product change, for AI search and Google.
    if ($path === '/') {
        [$t, $d] = rocLayerGetMeta($html);
        $web = ['@context' => 'https://schema.org', '@type' => 'WebPage', '@id' => 'https://runonconsole.com/#webpage', 'url' => 'https://runonconsole.com/',
                'name' => $t, 'description' => $d, 'inLanguage' => 'en',
                'isPartOf' => ['@id' => 'https://runonconsole.com/#website'], 'about' => ['@id' => 'https://runonconsole.com/#organization'],
                'publisher' => ['@id' => 'https://runonconsole.com/#organization']];
        if (strtotime($homeDate)) {
            $iso = gmdate('c', strtotime($homeDate));
            $web['dateModified'] = $iso;
            // The same date shown on the page ("Last updated", HomeView.jsx reads window.__ROC_HOME_DATE).
            $html = rocNavReplaceInner($html, 'data-roc-home-updated', '', 'Last updated: <time datetime="' . $iso . '">' . gmdate('j M Y', strtotime($homeDate)) . '</time>');
            $head .= '<script>window.__ROC_HOME_DATE="' . $iso . '";</script>';
        }
        // CMS > Website info social links (roc-site.json) join the Organization's sameAs, so a new profile counts at once.
        $same = [];
        foreach ((array)($L['site_social'] ?? []) as $s) {
            $u = trim((string)($s['url'] ?? ''));
            if (preg_match('#^https://[^\s"<>]+$#', $u)) $same[] = $u;
        }
        // Deploy 195: the built page already has the full Organization (seoConfig.js: address, contact) with
        // "sameAs": []. Put the links into that one, so Google sees one Organization with its profiles instead of
        // two blocks, one of them without sameAs. Every run sets the current list again (it does not pile up).
        $merged = false;
        if ($same) $html = (string)preg_replace_callback('#(<script type="application/ld\+json"[^>]*>)(.*?)(</script>)#s',
            function ($m) use ($same, &$merged) {
                if ($merged || strpos($m[2], '/#organization"') === false || strpos($m[2], '"contactPoint"') === false) return $m[0];
                $n = preg_replace('#"sameAs"\s*:\s*\[[^\]]*\]#', '"sameAs":' . json_encode(array_values(array_unique($same)), JSON_UNESCAPED_SLASHES), $m[2], 1, $c);
                if (!$c) return $m[0];
                $merged = true;
                return $m[1] . $n . $m[3];
            }, $html);
        if ($same && !$merged) $head .= '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'Organization',
            '@id' => 'https://runonconsole.com/#organization', 'name' => 'Run On Console', 'url' => 'https://runonconsole.com',
            'logo' => 'https://runonconsole.com/images/logo-512.png', 'sameAs' => array_values(array_unique($same))], JSON_UNESCAPED_SLASHES) . '</script>';
        $head .= '<script type="application/ld+json" id="roc-home-page">' . json_encode($web, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
    }
    $head .= rocEditHead((array)($L['edits'] ?? []), $path);
    if ($nav) $head .= '<script>window.__ROC_NAV=' . json_encode($nav, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
    $ann = rocLayerAnnouncementOn($L['announcement']);
    // Whole-site code first, then code for page groups (/products/*) and for this page.
    $codes = [$L['code']];
    foreach ((array)($L['code_pages'] ?? []) as $scope => $c) if (is_array($c) && rocLayerScopeMatch((string)$scope, $path)) $codes[] = $c;
    $pick = function (string $k) use ($codes) { $o = ''; foreach ($codes as $c) $o .= (string)($c[$k] ?? ''); return $o; };
    $css = ($ann ? rocLayerAnnouncementCss() : '');
    foreach ($codes as $c) if (trim((string)($c['css'] ?? '')) !== '') $css .= ($css !== '' ? "\n" : '') . trim((string)$c['css']);
    if ($css !== '') $head .= '<style id="roc-site-css">' . str_ireplace('</style', '<\/style', $css) . '</style>';
    if (trim($pick('head_html')) !== '') $head .= "\n" . $pick('head_html') . "\n";
    $top = rocLayerTrackingBodyTop((array)($L['tracking'] ?? [])) . ($ann ? rocLayerAnnouncementHtml($L['announcement']) : '') . $pick('body_top_html');
    $end = $pick('body_end_html');

    if ($head !== '') {
        $at = stripos($html, '<title');
        if ($at === false || $at > stripos($html, '</head>')) $at = stripos($html, '</head>');
        $html = substr($html, 0, $at) . '<!--roc-layer-head-->' . $head . '<!--/roc-layer-head-->' . substr($html, $at);
    }
    if (trim($top) !== '') {
        $html = (string)preg_replace_callback('#<body\b[^>]*>#i', function ($m) use ($top) {
            return $m[0] . '<!--roc-layer-top-->' . $top . '<!--/roc-layer-top-->';
        }, $html, 1);
    }
    if (trim($end) !== '') {
        $at = strripos($html, '</body>');
        if ($at !== false) $html = substr($html, 0, $at) . '<!--roc-layer-end-->' . $end . '<!--/roc-layer-end-->' . substr($html, $at);
    }
    // Deploy 220: once more after the menu and the site code (they may hold shop links too).
    if (function_exists('rocNoShopHtml')) $html = rocNoShopHtml($html);
    return $html;
}

/** Scope of page code: an exact address (/about/) or a group ending in * (/products/*). */
function rocLayerScopeMatch(string $scope, string $path): bool {
    if ($scope === '' || $scope === '*') return false;          // whole-site code lives in $L['code']
    if (substr($scope, -1) === '*') {
        $pre = substr($scope, 0, -1);
        return strpos($path, $pre) === 0 && $path !== $pre;     // /products/* = pages below /products/, not the list itself
    }
    return $scope === $path;
}

/* ---------------------------------------------------------- built pages */

/** Built pages served as files: [path => file]. */
function rocLayerStaticFiles(string $root): array {
    $out = [];
    if (is_file($root . '/index.html')) $out['/'] = $root . '/index.html';
    $walk = function (string $dir, string $url, int $depth) use (&$walk, &$out, $root) {
        foreach (scandir($dir) ?: [] as $n) {
            if ($n[0] === '.' || !is_dir($dir . '/' . $n)) continue;
            if ($depth === 0 && in_array($n, ROC_LAYER_SKIP_DIRS, true)) continue;
            $p = $url . $n . '/';
            if (is_file($dir . '/' . $n . '/index.html')) $out[$p] = $dir . '/' . $n . '/index.html';
            if ($depth < 2) $walk($dir . '/' . $n, $p, $depth + 1);
        }
    };
    $walk($root, '/', 0);
    if (is_file($root . '/404.html')) $out['/404'] = $root . '/404.html';
    return $out;
}

/**
 * Rewrites built pages (all, or only $paths). Returns the number of files changed. $keepTime keeps each file's date:
 * for the automatic news bar, which is not a change of the page (Deploy 161).
 */
function rocLayerApplyFiles(string $root, array $L, ?array $paths = null, bool $write = true, bool $keepTime = false): int {
    $n = 0;
    if (!isset($L['site_social'])) {      // the home page's sameAs (rocLayerApply)
        $site = is_file($root . '/roc-site.json') ? json_decode((string)file_get_contents($root . '/roc-site.json'), true) : null;
        $L['site_social'] = is_array($site['social'] ?? null) ? $site['social'] : [];
    }
    // A freshly deployed index.html has no date yet: use the one in /ai/summary.json (ai-files-lib.php
    // writes both at the same time), so a website deploy never leaves the home page undated.
    if (!isset($L['home_fallback']) && is_file($root . '/ai/summary.json')) {
        $sum = json_decode((string)file_get_contents($root . '/ai/summary.json'), true);
        $L['home_fallback'] = (string)($sum['updated'] ?? '');
    }
    foreach (rocLayerStaticFiles($root) as $path => $file) {
        if ($paths !== null && !in_array($path, $paths, true)) continue;
        $html = (string)file_get_contents($file);
        $new = rocLayerApply($html, $path, $L, $path !== '/404');
        if ($new === $html) continue;
        $n++;
        if (!$write) continue;
        $tmp = $file . '.roc-tmp' . getmypid();
        $was = $keepTime ? (int)@filemtime($file) : 0;
        if (file_put_contents($tmp, $new) !== false && rename($tmp, $file) && $was) @touch($file, $was);
    }
    return $n;
}

/* ------------------------------------------------------ CMS (database) */

function rocLayerSettingGet(PDO $pdo, string $key): ?string {
    try {
        $st = $pdo->prepare('SELECT setting_value FROM cms_settings WHERE setting_key = ? LIMIT 1');
        $st->execute([$key]);
        $v = $st->fetchColumn();
    } catch (\Throwable $e) { return null; }
    return ($v === false || $v === null) ? null : (string)$v;
}

function rocLayerSettingSet(PDO $pdo, string $key, string $value, ?int $userId): void {
    $st = $pdo->prepare('SELECT COUNT(*) FROM cms_settings WHERE setting_key = ?');
    $st->execute([$key]);
    if ((int)$st->fetchColumn() > 0) {
        $pdo->prepare('UPDATE cms_settings SET setting_value = ?, updated_by = ?, updated_at = CURRENT_TIMESTAMP WHERE setting_key = ?')
            ->execute([$value, $userId, $key]);
    } else {
        $pdo->prepare('INSERT INTO cms_settings (setting_key, setting_value, updated_by, updated_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)')
            ->execute([$key, $value, $userId]);
    }
}

/** Settings as stored in the database (falls back to the published file). */
function rocLayerFromDb(PDO $pdo, string $root): array {
    $L = rocLayerLoad($root);
    foreach (ROC_LAYER_KEYS as $k => $key) {
        $v = rocLayerSettingGet($pdo, $key);
        $d = $v !== null ? json_decode($v, true) : null;
        if (is_array($d)) $L[$k] = in_array($k, ROC_LAYER_LISTS, true) || $k === 'code_pages' ? $d : array_merge(rocLayerDefaults()[$k], $d);
    }
    return $L;
}

/* -------------------------------------------------------------- history */
/*
 * Every change made from the Metas, Announcement bar and Template & code tabs is
 * kept for 30 days in /home2/runoncon/roc-cms-history/ (outside the website), one
 * JSON file per change: {id, kind, key, label, before, after, user, at}. Nothing
 * is ever lost: the CMS lists them and can put any earlier version back.
 */
const ROC_HISTORY_DAYS = 30;

function rocHistDir(string $root): string { return dirname($root) . '/roc-cms-history'; }

function rocHistAdd(string $root, string $kind, string $key, string $label, $before, $after, ?array $session): string {
    if ($before === $after) return '';
    $dir = rocHistDir($root);
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $id = gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
    $row = ['id' => $id, 'kind' => $kind, 'key' => $key, 'label' => $label, 'before' => $before, 'after' => $after,
            'user' => (string)($session['username'] ?? ($session['user_id'] ?? '')), 'at' => gmdate('c')];
    @file_put_contents($dir . '/' . $id . '.json', json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    // Older than 30 days: removed.
    foreach (glob($dir . '/*.json') ?: [] as $f) if (filemtime($f) < time() - ROC_HISTORY_DAYS * 86400) @unlink($f);
    return $id;
}

/** Newest first; optionally only one kind and/or key. */
function rocHistList(string $root, ?string $kind = null, ?string $key = null, int $limit = 200): array {
    $files = glob(rocHistDir($root) . '/*.json') ?: [];
    rsort($files);
    $out = [];
    foreach ($files as $f) {
        if (filemtime($f) < time() - ROC_HISTORY_DAYS * 86400) continue;
        $r = json_decode((string)file_get_contents($f), true);
        if (!is_array($r) || ($kind !== null && $r['kind'] !== $kind) || ($key !== null && $r['key'] !== $key)) continue;
        $out[] = $r;
        if (count($out) >= $limit) break;
    }
    return $out;
}

function rocHistGet(string $root, string $id): ?array {
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{8}$/', $id)) return null;
    $f = rocHistDir($root) . '/' . $id . '.json';
    $r = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($r) ? $r : null;
}

/** Saves one part, publishes site-layer.json and rewrites the built pages. Returns files changed. */
function rocLayerSave(PDO $pdo, string $root, string $part, array $value, ?int $userId, ?array $onlyPaths = null, bool $auto = false): int {
    rocLayerSettingSet($pdo, ROC_LAYER_KEYS[$part], (string)json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $userId);
    $L = rocLayerFromDb($pdo, $root);
    $L[$part] = in_array($part, ROC_LAYER_LISTS, true) || $part === 'code_pages' ? $value : array_merge(rocLayerDefaults()[$part], $value);
    // Deploy 161: every news story saved the bar, which dated all pages "changed now" for Google (Last-Modified and the
    // sitemap) although nothing on them changed, so its dates stopped counting. An automatic save ($auto) keeps the dates.
    if (!$auto) $L['updated'] = gmdate('c');
    $file = $root . ROC_LAYER_FILE;
    if (!is_dir(dirname($file))) @mkdir(dirname($file), 0755, true);
    $tmp = $file . '.tmp' . getmypid();
    file_put_contents($tmp, json_encode($L, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    rename($tmp, $file);
    return rocLayerApplyFiles($root, $L, $onlyPaths, true, $auto);
}
