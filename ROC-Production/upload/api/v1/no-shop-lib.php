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
 *   - the affiliate notes ("Some links are affiliate links…") are removed.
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
    // Product structured data (offers, prices) has no page to point at any more.
    $head = (string)preg_replace_callback('~<script type="application/ld\+json">(.*?)</script>~is', function ($m) {
        return preg_match('~"@type"\s*:\s*"(?:Product|Offer|AggregateOffer)"~', $m[1]) && preg_match('~"offers"\s*:~', $m[1]) ? '' : $m[0];
    }, $head);
    return $head . $body;
}

/** The page a gone product address sends visitors to see instead: 410 with links to what is left. */
function rocNoShopGonePage(string $root): void {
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
    if (isset($nav['footer']['disclaimer']) && preg_match('~affiliate|commission|store|amazon|daraz|associate|qualifying purchases~i', (string)$nav['footer']['disclaimer'])) {
        $nav['footer']['disclaimer'] = 'Run On Console sells nothing and uses no affiliate links. Game requirements come from official store pages.';
    }
    if (isset($nav['footer']['columns']) && is_array($nav['footer']['columns'])) {
        foreach ($nav['footer']['columns'] as &$col) foreach ((array)($col['links'] ?? []) as $i => $l)
            if (is_array($l) && preg_match('~affiliate disclosure~i', (string)($l['label'] ?? ''))) $col['links'][$i]['label'] = 'Privacy Policy';
        unset($col);
    }
    return $nav;
}
