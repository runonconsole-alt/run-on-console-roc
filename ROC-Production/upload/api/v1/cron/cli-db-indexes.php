<?php
/**
 * Run On Console — database indexes for the queries the site runs most (Deploy 193).
 *
 *   php cli-db-indexes.php           dry run: each index, whether it is there, the table size
 *   php cli-db-indexes.php --apply   adds the missing ones (an index only speeds up reads; no data changes)
 *
 * The pages list published posts newest first ("status = 'published' ... ORDER BY published_at"), news and guides by
 * category, and the CMS lists messages by kind. Today the tables are small, so this is to stay fast as they grow
 * (the "full table scan" problem), not an emergency.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$apply = in_array('--apply', array_slice($argv, 1), true);
ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("No database connection.\n");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$WANT = [
    ['blogs', 'roc_blogs_status_pub', ['status', 'published_at']],
    ['blogs', 'roc_blogs_cat_status_pub', ['category', 'status', 'published_at']],
    ['products', 'roc_products_status_cat', ['status', 'category_slug']],
    ['roc_messages', 'roc_messages_kind_created', ['kind', 'created_at']],
    ['roc_message_replies', 'roc_replies_msg_created', ['message_id', 'created_at']],
];
echo "Run On Console - database indexes\n\n";
$add = [];
foreach ($WANT as [$table, $name, $cols]) {
    try { $rows = (int)$pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn(); }
    catch (\Throwable $e) { echo "  {$table}: no such table, skipped\n"; continue; }
    $have = [];
    foreach ($pdo->query("SHOW INDEX FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC) as $ix) $have[$ix['Key_name']][(int)$ix['Seq_in_index']] = $ix['Column_name'];
    $tcols = array_column($pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (array_diff($cols, $tcols)) { echo "  {$table}: column missing for {$name}, skipped\n"; continue; }
    $same = false;
    foreach ($have as $k => $c) { ksort($c); if (array_slice(array_values($c), 0, count($cols)) === $cols) $same = $k; }
    printf("  %-22s %-28s (%s)  %s  [%s rows]\n", $table, $name, implode(', ', $cols), $same ? 'there (' . $same . ')' : 'MISSING', number_format($rows));
    if (!$same) $add[] = [$table, $name, $cols];
}
if (!$add) exit("\nAll indexes are there.\n");
if (!$apply) exit("\nDry run: nothing changed. Run again with --apply to add " . count($add) . " index(es).\n");
foreach ($add as [$table, $name, $cols]) {
    // A text column longer than 191 characters gets a prefix (utf8mb4 index length).
    $parts = [];
    foreach ($cols as $c) {
        $t = strtolower((string)($pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($c))->fetch(PDO::FETCH_ASSOC)['Type'] ?? ''));
        $parts[] = preg_match('/text|varchar\((\d+)\)/', $t, $m) && (strpos($t, 'text') !== false || (int)($m[1] ?? 0) > 191) ? "`{$c}`(100)" : "`{$c}`";
    }
    $pdo->exec("ALTER TABLE `{$table}` ADD INDEX `{$name}` (" . implode(', ', $parts) . ')');
    echo "  added {$name}\n";
}
echo "\nDone.\n";
