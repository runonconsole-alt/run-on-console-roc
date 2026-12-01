<?php
/**
 * Run On Console — Daraz affiliate links of the products (Deploy 192).
 *
 *   php cli-daraz.php --list                         which products have a Daraz link
 *   php cli-daraz.php --import=daraz.csv             dry run: what the file would set
 *   php cli-daraz.php --import=daraz.csv --apply     saves the links (a backup of the old ones first)
 *   php cli-daraz.php --set=razer-viper-v4-pro=https://s.daraz.pk/s.XXXX --apply
 *   php cli-daraz.php --remove=razer-viper-v4-pro --apply
 *
 * Owner, 2026-11-27: the Daraz Affiliate Program (Pakistan) is approved. Each product gets its own Daraz short link
 * (made in the Daraz affiliate dashboard: find the product on Daraz, make the link, paste it in the sheet). The
 * product page then shows "Buy on Daraz (Pakistan)", first for visitors from Pakistan (product-render.php).
 * The CSV: one product per line, "product page or slug, Daraz link" (a header line and empty links are skipped).
 * Only https links on daraz.pk are taken. The column products.affiliate_daraz is added the first time.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$args = array_slice($argv, 1);
$apply = in_array('--apply', $args, true);
$arg = function ($k) use ($args) { foreach ($args as $a) if (strpos($a, '--' . $k . '=') === 0) return substr($a, strlen($k) + 3); return null; };

ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("No database connection.\n");
echo "Run On Console - Daraz links\n\n";

$cols = [];
foreach ($pdo->query('SELECT * FROM products LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [] as $k => $v) $cols[$k] = 1;
if (!$cols) {   // empty table: read the columns another way
    $st = $pdo->query('SELECT * FROM products LIMIT 0');
    for ($i = 0; $i < $st->columnCount(); $i++) $cols[$st->getColumnMeta($i)['name']] = 1;
}
if (!isset($cols['affiliate_daraz'])) {
    if (!$apply) echo "The products table has no affiliate_daraz column yet; --apply adds it.\n";
    else { $pdo->exec('ALTER TABLE products ADD COLUMN affiliate_daraz VARCHAR(500) NULL'); echo "Added the column affiliate_daraz.\n"; $cols['affiliate_daraz'] = 1; }
}
$ok = function (string $u): bool { return (bool)preg_match('#^https://(?:[a-z0-9-]+\.)?daraz\.pk/[^\s"<>]*$#i', $u); };
$slugOf = function (string $x): string { $x = trim($x); if (preg_match('#/products/([a-z0-9-]+)/?#i', $x, $m)) return strtolower($m[1]); return strtolower(trim($x, " /")); };
$have = [];
foreach ($pdo->query('SELECT slug, title' . (isset($cols['affiliate_daraz']) ? ', affiliate_daraz' : '') . ' FROM products')->fetchAll(PDO::FETCH_ASSOC) as $r)
    $have[$r['slug']] = [$r['title'], (string)($r['affiliate_daraz'] ?? '')];

if (in_array('--list', $args, true)) {
    $n = 0;
    foreach ($have as $s => [$t, $d]) if ($d !== '') { $n++; echo "  {$s}: {$d}\n"; }
    exit("\n{$n} of " . count($have) . " products have a Daraz link.\n");
}

$set = [];   // slug => link ('' = remove)
if (($f = $arg('import')) !== null) {
    if (!is_file($f)) exit("File not found: {$f}\n");
    $h = fopen($f, 'r');
    while (($row = fgetcsv($h)) !== false) {
        if (count($row) < 2) continue;
        $s = $slugOf((string)$row[0]); $u = trim((string)$row[count($row) - 1]);
        if ($u === '' || !isset($have[$s])) continue;
        if (!$ok($u)) { echo "  skipped (not a daraz.pk https link): {$s} -> {$u}\n"; continue; }
        $set[$s] = $u;
    }
    fclose($h);
}
if (($x = $arg('set')) !== null && strpos($x, '=') !== false) {
    [$s, $u] = explode('=', $x, 2); $s = $slugOf($s); $u = trim($u);
    if (!isset($have[$s])) exit("No product with the slug {$s}.\n");
    if (!$ok($u)) exit("Not a daraz.pk https link: {$u}\n");
    $set[$s] = $u;
}
if (($x = $arg('remove')) !== null) { $s = $slugOf($x); if (isset($have[$s])) $set[$s] = ''; }
if (!$set) exit("Nothing to change. Use --import=file.csv, --set=slug=link or --remove=slug (see the top of this file).\n");

$chg = 0;
foreach ($set as $s => $u) {
    if ($have[$s][1] === $u) continue;
    $chg++;
    echo '  ' . ($u === '' ? 'remove ' : 'set    ') . str_pad($s, 44) . ' ' . ($u === '' ? '' : $u) . "\n";
}
echo "\n{$chg} product(s) would change.\n";
if (!$apply) exit("Dry run: nothing saved. Run again with --apply.\n");
if (!isset($cols['affiliate_daraz'])) exit("The column is missing.\n");

$bk = dirname($ROOT) . '/roc-backups';
@mkdir($bk, 0750, true);
$old = []; foreach ($set as $s => $u) $old[$s] = $have[$s][1];
@file_put_contents($bk . '/daraz-links-' . gmdate('Ymd-His') . '.json', json_encode($old, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$up = isset($cols['updated_at']);
$st = $pdo->prepare('UPDATE products SET affiliate_daraz = ?' . ($up ? ', updated_at = ?' : '') . ' WHERE slug = ?');
$now = gmdate('Y-m-d H:i:s');
foreach ($set as $s => $u) if ($have[$s][1] !== $u) $st->execute($up ? [$u === '' ? null : $u, $now, $s] : [$u === '' ? null : $u, $s]);
echo "Saved. Backup of the old links in {$bk}.\nCMS Dashboard: Clear cache, then Cloudflare: Purge Everything.\n";
