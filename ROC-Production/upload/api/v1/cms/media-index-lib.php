<?php
/**
 * Run On Console — fast lists for the CMS Media library and Pages (Deploy 211).
 *
 * The first versions (media.php, site-pages.php) opened every picture on the disk to measure it and then searched for
 * every picture in the text of every page: thousands of pictures times hundreds of pages. With the game share cards
 * that took minutes, so both sections only showed the spinner. Here:
 *   - sizes are measured once and kept in ~/roc-cms-cache/media-sizes.json (again only when a file changes);
 *   - every text is read once and the picture addresses are taken out of it.
 * Used by media-list.php and pages-list.php. Reading only; uploads, changes and deletes stay in media.php.
 */
if (defined('ROC_MEDIA_INDEX_LIB')) return;
define('ROC_MEDIA_INDEX_LIB', 1);

const ROC_MI_PIC = '#(?:uploads|images)/[^\s"\'<>()\\\\?\#&;,]+?\.(?:jpe?g|png|webp|gif|svg|avif)(?![a-z0-9])#i';

function rocMiSvgSize(string $file): array {
    $h = (string)@file_get_contents($file, false, null, 0, 4096);
    if (preg_match('/<svg[^>]*\swidth="([\d.]+)(?:px)?"/i', $h, $a) && preg_match('/<svg[^>]*\sheight="([\d.]+)(?:px)?"/i', $h, $b)) return [(int)round((float)$a[1]), (int)round((float)$b[1])];
    if (preg_match('/viewBox="[\d.\-]+[\s,]+[\d.\-]+[\s,]+([\d.]+)[\s,]+([\d.]+)"/i', $h, $m)) return [(int)round((float)$m[1]), (int)round((float)$m[2])];
    return [null, null];
}

/**
 * Every picture under /uploads/ and /images/: [url => [size, changed, width, height]]. The game share cards
 * (/uploads/og-games/, one per game, made by the site) are left out. Measuring stops after $seconds; the rest is
 * measured the next time (the list is complete, only the width and height are missing until then).
 */
function rocMiFiles(string $root, float $seconds = 6.0): array {
    $cache = dirname($root) . '/roc-cms-cache/media-sizes.json';
    $old = is_file($cache) ? (json_decode((string)file_get_contents($cache), true) ?: []) : [];
    $out = []; $new = false; $until = microtime(true) + $seconds;
    foreach (['uploads', 'images'] as $dir) {
        $base = $root . '/' . $dir;
        if (!is_dir($base)) continue;
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            function ($f) { return !($f->isDir() && $f->getFilename() === 'og-games'); }));
        foreach ($it as $f) {
            if (!$f->isFile() || !preg_match('/\.(jpe?g|png|webp|gif|svg|avif)$/i', $f->getFilename(), $m)) continue;
            $url = str_replace('\\', '/', substr($f->getPathname(), strlen($root)));
            $size = (int)$f->getSize(); $at = (int)$f->getMTime();
            $o = $old[$url] ?? null;
            if (is_array($o) && count($o) === 4 && $o[0] === $size && $o[1] === $at) { $out[$url] = $o; continue; }
            if (microtime(true) > $until) { $out[$url] = [$size, $at, null, null, 1]; continue; }
            if (strtolower($m[1]) === 'svg') [$w, $h] = rocMiSvgSize($f->getPathname());
            else { $i = @getimagesize($f->getPathname()); $w = $i[0] ?? null; $h = $i[1] ?? null; }
            $out[$url] = [$size, $at, $w, $h]; $new = true;
        }
    }
    if ($new || count($old) !== count($out)) {
        $keep = array_filter($out, function ($v) { return count($v) === 4; });
        if (!is_dir(dirname($cache))) @mkdir(dirname($cache), 0755, true);
        $tmp = $cache . '.' . getmypid();
        if (@file_put_contents($tmp, json_encode($keep, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) !== false) @rename($tmp, $cache);
    }
    return $out;
}

/** The pictures named in a text: ['/uploads/a.webp' => 1, ...]. */
function rocMiPics(string $text): array {
    if (stripos($text, 'uploads') === false && stripos($text, 'images') === false) return [];
    if (strpos($text, '\\/') !== false) $text = str_replace('\\/', '/', $text);
    $r = [];
    if (preg_match_all(ROC_MI_PIC, $text, $m)) foreach ($m[0] as $u) $r['/' . rawurldecode($u)] = 1;
    return $r;
}

/** The address of a post: news, guides or blogs (same rule as blog-render.php). */
function rocMiPostUrl(array $r): string {
    $c = trim((string)($r['category'] ?? ''));
    return (strcasecmp($c, 'News') === 0 ? '/news/' : (preg_match('/^guides?\s*(:.*)?$/i', $c) ? '/guides/' : '/blogs/')) . $r['slug'] . '/';
}

/** Everything with pictures in the database: calls $each([type, label, id, title, status, url, editable], column, text). */
function rocMiRows(PDO $pdo, callable $each): void {
    $t = [
        'blogs' => ['Blog post', 'title', 'rocMiPostUrl'],
        'pages' => ['CMS page', 'title', function ($r) { return ($r['page_type'] ?? '') === 'category' && !empty($r['category_slug']) ? '/gaming-platforms/' . $r['category_slug'] . '/' . $r['slug'] . '/' : '/' . $r['slug'] . '/'; }],
        'products' => ['Product', 'title', function ($r) { return '/products/' . $r['slug'] . '/'; }],
        'product_categories' => ['Product category', 'name', function ($r) { return '/category/' . $r['slug'] . '/'; }],
        'gaming_categories' => ['Gaming platform', 'title', function ($r) { return '/gaming-platforms/' . $r['slug'] . '/'; }],
        'authors' => ['Author', 'name', function ($r) { return '/author/' . $r['slug'] . '/'; }],
    ];
    foreach ($t as $table => [$label, $name, $url]) {
        try { $st = $pdo->query('SELECT * FROM ' . $table); } catch (\Throwable $e) { continue; }
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $slug = (string)($r['slug'] ?? '');
            $info = ['type' => $table, 'label' => $label, 'id' => (string)($r['id'] ?? $slug), 'title' => (string)($r[$name] ?? $slug), 'status' => $r['status'] ?? null,
                     'url' => $slug !== '' && in_array($r['status'] ?? 'published', ['published', 'active', null], true) ? $url($r) : null, 'editable' => $table === 'blogs', 'row' => $r];
            $each($info, '', '');
            foreach ($r as $col => $v) if (is_string($v) && strlen($v) > 12) $each($info, $col, $v);
        }
    }
}

/** The pages that are files on the server (home, about, contact, ...): [address => file]. */
function rocMiBuilt(string $root): array {
    $skip = ['cms', 'api', 'agent', 'cms-templates', 'uploads', 'images', 'assets', 'blogs', 'guides', 'news', 'products', 'categories', 'migrations', 'STEP-B', 'cgi-bin', 'sitemaps'];
    $out = is_file($root . '/index.html') ? ['/' => $root . '/index.html'] : [];
    foreach (array_merge(glob($root . '/*/index.html') ?: [], glob($root . '/*/*/index.html') ?: []) as $f) {
        $u = str_replace('\\', '/', substr($f, strlen($root), -strlen('index.html')));
        if (!in_array(explode('/', trim($u, '/'))[0], $skip, true)) $out[$u] = $f;
    }
    return $out;
}

/** Where every picture is used: [url => [{type, label, id, title, status, url, fields, editable}, ...]]. */
function rocMiUsage(string $root, PDO $pdo): array {
    $use = [];
    $add = function (array $pics, array $i, string $field) use (&$use) {
        unset($i['row']);
        foreach ($pics as $u => $_) {
            $k = $i['type'] . '|' . $i['id'];
            if (!isset($use[$u][$k])) $use[$u][$k] = $i + ['fields' => []];
            if (!in_array($field, $use[$u][$k]['fields'], true)) $use[$u][$k]['fields'][] = $field;
        }
    };
    rocMiRows($pdo, function (array $i, string $col, string $text) use ($add) {
        if ($col !== '') $add(rocMiPics($text), $i, $col === 'draft_data_json' ? 'unsaved draft' : $col);
    });
    foreach (rocMiBuilt($root) as $u => $f) {
        $html = (string)@file_get_contents($f);
        $title = preg_match('#<title>(.*?)</title>#is', $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $u;
        $add(rocMiPics($html), ['type' => 'page', 'label' => 'Website page', 'id' => $u, 'title' => $title, 'status' => 'live', 'url' => $u, 'editable' => false], 'built page');
    }
    $code = array_merge([$root . '/roc-nav.js', $root . '/roc-chat.js', $root . '/roc-theme.css'], glob($root . '/cms-templates/*.html') ?: []);
    if (preg_match_all('#/assets/[A-Za-z0-9._-]+\.(?:js|css)#', (string)@file_get_contents($root . '/index.html'), $m)) foreach (array_unique($m[0]) as $a) $code[] = $root . $a;
    foreach ($code as $f) if (is_file($f)) $add(rocMiPics((string)file_get_contents($f)), ['type' => 'code', 'label' => 'Website code', 'id' => basename($f), 'title' => basename($f), 'status' => 'live', 'url' => null, 'editable' => false], 'built into the site code');
    return array_map('array_values', $use);
}
