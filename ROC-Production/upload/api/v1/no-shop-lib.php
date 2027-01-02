<?php
/**
 * Run On Console — the site sells nothing (Deploy 220).
 *
 * Owner, 23 December 2026: no Amazon or Daraz affiliate links any more, and the product pages
 * (/products/…, the product categories at /category/…) are gone. Comparison pages stay, as plain
 * spec comparisons.
 *
 * rocNoShopHtml() runs on every page the site sends (rocLayerApply in cms/site-layer-lib.php, which
 * blog-render.php's rocSendHtml() and the rewrite of the built pages both use), so links written
 * into old posts and built pages are cleaned too, without editing every post:
 *   - a store link (Amazon, amzn.to, Daraz) that is a button ("Check price on Amazon") is removed;
 *     one around a product name keeps the name as plain text;
 *   - a link to a product page or product category keeps its text ("Full review" buttons go);
 *   - the affiliate notes ("Some links are affiliate links…") are removed;
 *   - Deploy 244: sentences that still say "no affiliate links" lose those words (rocNoAffiliateText).
 */

if (defined('ROC_NO_SHOP_LIB')) return;
define('ROC_NO_SHOP_LIB', 1);

/** Store addresses. */
const ROC_NO_SHOP_STORE = '~^https?://(?:[a-z0-9-]+\.)*(?:amazon\.[a-z.]+|amzn\.(?:to|eu|asia)|a\.co|daraz\.(?:pk|com|lk|com\.bd|com\.np|com\.mm))(?:[/?#]|$)~i';

/** Our own addresses that no longer exist: product pages, the product list and product categories. */
function rocNoShopGone(string $path): bool {
    $path = (string)(parse_url($path, PHP_URL_PATH) ?? '');
    if ($path === '') return false;
    if (preg_match('~^(?:https?://(?:www\.)?runonconsole\.com)?/(?:products|category)(?:/|$)~i', $path)) return true;
    return false;
}

/** A link's text that only makes sense as a shop button. */
function rocNoShopButtonText(string $text): bool {
    $t = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    if ($t === '') return true;   // an image or icon only
    return (bool)preg_match('~^(?:check|see|view|buy|shop|get|order|compare)?\s*(?:the\s+)?(?:price|prices|deal|deals|it|now|on|at|from)?\s*(?:on|at|from)?\s*(?:amazon|daraz)\b|^(?:amazon|daraz)(?:\.(?:com|pk))?$|^(?:buy|shop|order)\b|\b(?:check|see|view) (?:the )?(?:latest )?price|^(?:our|full|read( the)?) review$|^(?:view|see) (?:product|details|deal)$|^all (?:products|picks)|^(?:all )?gaming gear$|^(?:products|category|categories|our picks|product picks|gear)$|^(?:explore|browse|view|see|shop) (?:all )?(?:the )?(?:\d+ )?(?:gear|products|picks)\b~i', $t);
}

function rocNoShopHtml(string $html): string {
    $p = stripos($html, '<body');
    if ($p === false) $p = 0;
    $head = substr($html, 0, $p);
    $body = substr($html, $p);
    // Links: <a …href="…">…</a> (not nested, which HTML does not allow anyway).
    $body = (string)preg_replace_callback('~<a\b([^>]*)>(.*?)</a>~is', function ($m) {
        if (!preg_match('~\bhref\s*=\s*(["\'])(.*?)\1~is', $m[1], $h)) return $m[0];
        $href = html_entity_decode(trim($h[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $store = (bool)preg_match(ROC_NO_SHOP_STORE, $href);
        if (!$store && !rocNoShopGone($href)) return $m[0];
        if (stripos($m[2], '<img') === false && rocNoShopButtonText($m[2])) return '';
        // Keep what was linked (a name, a picture) without the link.
        // The link's own class keeps the layout (a picture box, a title style); a block box stays a block.
        $cls = preg_match('~\bclass\s*=\s*(["\'])(.*?)\1~is', $m[1], $c) ? ' class="' . $c[2] . '"' : '';
        $tag = preg_match('~\b(?:block|flex|grid)\b~', $cls) || stripos($m[2], '<div') !== false ? 'div' : 'span';
        return '<' . $tag . $cls . '>' . $m[2] . '</' . $tag . '>';
    }, $body);
    // Pictures hosted by Amazon (product images, widgets) are removed.
    $body = (string)preg_replace('~<img\b[^>]*\bsrc="https?://(?:m\.media-amazon\.com|images-[a-z]+\.ssl-images-amazon\.com|[a-z-]+\.amazon-adsystem\.com)/[^"]*"[^>]*>~i', '', $body);
    // The header search looked in the products first; now it starts with the blogs.
    $body = (string)preg_replace('~(<form\b[^>]*\bdata-roc-search\b[^>]*\baction=")/products/(")~i', '$1/blogs/$2', $body);
    $body = (string)preg_replace('~(<form\b[^>]*\baction=")/products/("[^>]*\bdata-roc-search\b)~i', '$1/blogs/$2', $body);
    $body = (string)preg_replace('~<option\b[^>]*\bvalue="products"[^>]*>[^<]*</option>~i', '', $body);
    $body = (string)preg_replace('~(<select\b[^>]*\b)defaultValue="products"~i', '$1', $body);
    // Affiliate notes.
    $body = (string)preg_replace([
        '~<(p|small|div)\b[^>]*>\s*(?:<[^>]+>\s*)*(?:Some|These|Our) links (?:on this page |in this (?:post|article|guide) )?are affiliate links[^<]*(?:</[^>]+>\s*)*</\1>~i',
        '~<(p|small|div)\b[^>]*>\s*(?:<[^>]+>\s*)*(?:As an Amazon Associate|Affiliate disclosure)[^<]*(?:</[^>]+>\s*)*</\1>~i',
        '~\s*(?:Some|These) links (?:on this page )?are affiliate links(?::| and) (?:we )?may earn (?:us )?a commission at no extra cost to you\.~i',
        '~\s*As an Amazon Associate,? (?:we|I) earn from qualifying purchases\.~i',
    ], '', $body);
    // Deploy 244 (owner): no accounts, so no wishlist button (cached game pages still have it).
    $body = (string)preg_replace('~<button\b[^>]*\bdata-roc-wl\b[^>]*>.*?</button>~is', '', $body);
    // Deploy 244b: old page templates (comparisons) still had Sign In / Join Free links in the header.
    $body = (string)preg_replace('~<a\b[^>]*\bhref="/(?:auth|profile)/[^"]*"[^>]*>.*?</a>~is', '', $body);
    // Deploy 244: the word "affiliate" in what visitors read (old posts, built pages).
    if (stripos($body, 'affiliat') !== false) $body = rocNoAffiliateText($body);
    if (stripos($head, 'affiliat') !== false) {   // the title and the descriptions search engines and share cards show
        $head = (string)preg_replace_callback('~(<title>)([^<]*)(</title>)~i', function ($m) { return $m[1] . rocNoAffiliatePlain($m[2]) . $m[3]; }, $head);
        $head = (string)preg_replace_callback('~(<meta\b[^>]*\b(?:name|property)="(?:description|og:description|og:title|twitter:description|twitter:title)"[^>]*\bcontent=")([^"]*)(")~i', function ($m) { return $m[1] . rocNoAffiliatePlain($m[2]) . $m[3]; }, $head);
    }
    // Product structured data (offers, prices) has no page to point at any more.
    $head = (string)preg_replace_callback('~<script type="application/ld\+json">(.*?)</script>~is', function ($m) {
        return preg_match('~"@type"\s*:\s*"(?:Product|Offer|AggregateOffer)"~', $m[1]) && preg_match('~"offers"\s*:~', $m[1]) ? '' : $m[0];
    }, $head);
    return $head . $body;
}

/**
 * Deploy 244 (owner, 26 December 2026): no "affiliate" anywhere on the site. Only the text between tags is changed,
 * never an address or an attribute (a CSS class or a tracking name keeps working). "No affiliate links" phrases become
 * "sells nothing"; a sentence that is a disclosure ("… affiliate links … commission …") is dropped.
 */
function rocNoAffiliateText(string $html): string {
    // Scripts and styles are code, not text: they stay as they are.
    $parts = preg_split('~(<(script|style)\b.*?</\2>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts)) return $html;
    $out = '';
    for ($i = 0, $n = count($parts); $i < $n; $i++) {
        $seg = $parts[$i];
        if (preg_match('~^<(?:script|style)\b~i', $seg)) { $out .= $seg; $i++; continue; }   // skip the captured tag name too
        $out .= (string)preg_replace_callback('~(^|>)([^<]*affiliat[^<]*)(?=<|$)~i', function ($m) {
            return $m[1] . rocNoAffiliatePlain($m[2]);
        }, $seg);
    }
    return $out;
}

/** The same for plain text (a title, a description, a menu label). */
function rocNoAffiliatePlain(string $t): string {
    if (stripos($t, 'affiliat') === false) return $t;
    // A disclosure sentence ("Some links are affiliate links … commission …") goes as a whole.
    $t = (string)preg_replace('~(?:^|(?<=[.!?:]))\s*[^.!?:]*\baffiliat\w*[^.!?]*\b(?:commissions?|qualifying purchases|at no extra cost)\b[^.!?]*[.!?]~i', '', $t);
    $t = (string)preg_replace('~(?:^|(?<=[.!?:]))\s*[^.!?:]*\bcommissions?\b[^.!?]*\baffiliat\w*[^.!?]*[.!?]~i', '', $t);
    // A heading or label that only says "No affiliate links".
    $t = (string)preg_replace_callback('~^(\s*)no\s+affiliate\s+links(\s*)$~i', function ($m) {
        return $m[1] . (strtoupper(trim($m[0])) === trim($m[0]) ? 'WE SELL NO PRODUCTS' : 'We sell no products') . $m[2];
    }, $t);
    $t = (string)preg_replace('~\s*&(?:amp;)?\s*affiliate\s+disclosure\b~i', '', $t);
    $t = (string)preg_replace('~\ban\s+affiliate\b~i', 'a partner', $t);
    // "… sells nothing and uses no affiliate links" -> "… sells nothing"
    $t = (string)preg_replace('~,?\s+(?:and|or)\s+(?:we\s+|it\s+)?(?:uses?|has|have|do(?:es)? not use|doesn\'t use|don\'t use)\s+(?:no\s+)?affiliate\s+(?:or\s+store\s+)?links\b~i', '', $t);
    // "We use no affiliate links" -> "We sell nothing"
    $t = (string)preg_replace_callback('~\b(we|it|the site|run on console|roc)\s+(uses?|has|have)\s+no\s+affiliate\s+(?:or\s+store\s+)?links\b~i', function ($m) {
        return $m[1] . (preg_match('~^(?:uses|has)$~i', $m[2]) ? ' sells' : ' sell') . ' no products';
    }, $t);
    $t = (string)preg_replace('~\b(do(?:es)?)\s+not\s+use\s+affiliate\s+links\b~i', '$1 not sell products', $t);
    // "No affiliate links: we sell nothing" -> "We sell nothing"
    $t = (string)preg_replace_callback('~\bno\s+affiliate\s+links\s*[:;,.-]\s*(\w)~i', function ($m) { return strtoupper($m[1]); }, $t);
    $t = (string)preg_replace('~,?\s*(?:and\s+)?no\s+affiliate\s+links\b~i', '', $t);
    // Whatever is left: plain words.
    $t = (string)preg_replace('~\bAffiliate\s+Disclosure\b~', 'Disclosure', $t);
    $t = (string)preg_replace('~\baffiliate\s+disclosure\b~i', 'disclosure', $t);
    $t = (string)preg_replace('~\baffiliated\s+with\b~i', 'connected with', $t);
    $t = (string)preg_replace('~\baffiliate\s+(links?|programs?|commissions?|partners?)\b~i', 'store $1', $t);
    $t = (string)preg_replace('~\baffiliates\b~i', 'partners', $t);
    $t = (string)preg_replace('~\baffiliate\b~i', 'partner', $t);
    $t = (string)preg_replace('~\s+([.,;:!?])~', '$1', $t);
    return $t;
}

/** The page a gone product address sends visitors to see instead: 410 with links to what is left. */
function rocNoShopGonePage(string $root): void {
    // Deploy 251 (audit of 1 January 2027): a removed category with a page that answers the same question today goes
    // there (301), so its links and visitors are not lost. Everything else stays 410.
    $moved = ['handhelds' => '/gaming-platforms/pc-handheld-pc/', 'gpu' => '/can-i-run/gpu-tier-list/', 'cpu' => '/can-i-run/cpu-tier-list/'];
    if (preg_match('#^/category/([a-z0-9-]+)/?$#', (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), $mm) && isset($moved[$mm[1]])) {
        header('Cache-Control: public, max-age=86400');
        header('Location: ' . $moved[$mm[1]], true, 301);
        exit;
    }
    http_response_code(410);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: public, max-age=0, s-maxage=86400');
    header('X-Robots-Tag: noindex');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>This page was removed | Run On Console</title>'
        . '<style>body{font:16px/1.6 Inter,system-ui,-apple-system,"Segoe UI",sans-serif;margin:0;background:#f8fafc;color:#0f172a}'
        . 'main{max-width:640px;margin:12vh auto;padding:0 20px}h1{font-size:28px;margin:0 0 8px}a{color:#047857;font-weight:600}'
        . 'ul{padding-left:20px}li{margin:6px 0}</style></head><body><main>'
        . '<h1>This page was removed</h1>'
        . '<p>Run On Console no longer has product pages. You can still check what your PC can run and read our guides:</p><ul>'
        . '<li><a href="/compatibility/">Can I run it? Check your PC</a></li>'
        . '<li><a href="/can-i-run/">Game system requirements</a></li>'
        . '<li><a href="/compare/">Hardware comparisons</a></li>'
        . '<li><a href="/blogs/">Blogs</a> and <a href="/guides/">guides</a></li>'
        . '<li><a href="/">Home</a></li></ul></main></body></html>';
    exit;
}

/** The CMS menu (CMS > Menus & footer) without product pages, and without the affiliate line in the footer. */
function rocNoShopNav(array $nav): array {
    $clean = function ($items) use (&$clean) {
        if (!is_array($items)) return $items;
        $out = [];
        foreach ($items as $k => $it) {
            if (is_array($it) && isset($it['url']) && is_string($it['url']) && rocNoShopGone($it['url'])) continue;
            $out[$k] = is_array($it) ? $clean($it) : $it;
        }
        return array_keys($items) === range(0, count($items) - 1) ? array_values($out) : $out;
    };
    $nav = $clean($nav);
    // Deploy 244 (owner, 26 December 2026): the word "affiliate" is not used anywhere on the site any more.
    if (isset($nav['footer']['disclaimer']) && preg_match('~affiliat|commission|amazon|daraz|associate|qualifying purchases~i', (string)$nav['footer']['disclaimer'])) {
        $nav['footer']['disclaimer'] = 'Run On Console sells no products. Sponsored posts are labelled Sponsored. Game requirements come from official store pages.';
    }
    if (isset($nav['footer']['points']) && is_array($nav['footer']['points'])) {
        foreach ($nav['footer']['points'] as $i => $pt)
            if (is_array($pt) && preg_match('~affiliat~i', (string)($pt['text'] ?? ''))) $nav['footer']['points'][$i]['text'] = 'We sell no products: no store pays us';
    }
    if (isset($nav['footer']['columns']) && is_array($nav['footer']['columns'])) {
        foreach ($nav['footer']['columns'] as &$col) {
            $links = []; $updates = false;
            foreach ((array)($col['links'] ?? []) as $l) {
                if (!is_array($l)) { $links[] = $l; continue; }
                if (preg_match('~affiliat~i', (string)($l['label'] ?? ''))) $l['label'] = 'Privacy Policy';
                // Deploy 244 (owner): short names for the two game links.
                $u = rtrim((string)($l['url'] ?? ''), '/');
                if ($u === '/compatibility') $l['label'] = 'Compatibility Checker';
                if ($u === '/can-i-run') $l['label'] = 'Can I Run It';
                // Deploy 244 (owner): Blogs, News and Guides are one "Updates" link (/updates/ shows all three).
                if (preg_match('~^/(?:blogs|news|guides|updates)/?$~i', (string)($l['url'] ?? ''))) {
                    if (!$updates) $links[] = ['label' => 'Updates', 'url' => '/updates/', 'icon' => 'newspaper'];
                    $updates = true;
                    continue;
                }
                $links[] = $l;
            }
            if (isset($col['links'])) $col['links'] = $links;
        }
        unset($col);
        // Deploy 251 (audit of 1 January 2027): the HTML sitemap (/sitemap/) had one link pointing to it. It goes next to
        // the Privacy Policy in the footer, unless the footer already links it.
        $has = false; $at = null;
        foreach ($nav['footer']['columns'] as $ci => $col)
            foreach ((array)($col['links'] ?? []) as $l) {
                $u = is_array($l) ? rtrim((string)($l['url'] ?? ''), '/') : '';
                if ($u === '/sitemap') $has = true;
                if ($u === '/privacy-policy' && $at === null) $at = $ci;
            }
        if (!$has && $at !== null) $nav['footer']['columns'][$at]['links'][] = ['label' => 'Sitemap', 'url' => '/sitemap/', 'icon' => 'compass'];
    }
    return $nav;
}
