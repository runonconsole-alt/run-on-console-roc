<?php
/**
 * Run On Console — the pictures of the CMS Media library, fast (Deploy 211). Permission: media.view
 *
 *   GET media-list.php            every picture: file, size, alt text (no search through the website)
 *   GET media-list.php?usage=1    {usage: {address: [where it is used, ...]}}, asked for after the list is on the screen
 *
 * Uploading, alt texts and deleting stay in media.php.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/media-index-lib.php';

$session = requireCmsPermission('media', 'view');
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
$pdo = getDBConnection();
if (!$pdo) rocCmsDeny(503, 'Database connection unavailable.');
$ROOT = dirname(__DIR__, 3);
@set_time_limit(60);
$J = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

if (!empty($_GET['usage'])) {
    echo json_encode(['success' => true, 'usage' => (object)rocMiUsage($ROOT, $pdo)], $J);
    exit;
}

$files = rocMiFiles($ROOT);
$items = []; $have = [];
$mime = function (string $u): string { $e = strtolower(pathinfo($u, PATHINFO_EXTENSION)); return 'image/' . ($e === 'svg' ? 'svg+xml' : ($e === 'jpg' ? 'jpeg' : $e)); };
foreach ($pdo->query('SELECT * FROM cms_media ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $u = (string)$r['file_url'];
    if (isset($have[$u]) || strpos($u, '/uploads/og-games/') === 0) continue;
    $have[$u] = 1; $f = $files[$u] ?? null;
    $items[] = ['id' => (int)$r['id'], 'registered' => true, 'file_url' => $u, 'filename' => (string)$r['filename'], 'original_name' => (string)($r['original_name'] ?? ''),
        'folder' => $f ? (strpos($u, '/uploads/') === 0 ? 'uploads' : 'site') : ((string)($r['folder'] ?? '') ?: 'uploads'),
        'file_size' => $f[0] ?? (int)$r['file_size'], 'width' => $f[2] ?? $r['width'], 'height' => $f[3] ?? $r['height'], 'mime_type' => (string)($r['mime_type'] ?? $mime($u)),
        'alt_text' => (string)($r['alt_text'] ?? ''), 'caption' => (string)($r['caption'] ?? ''), 'missing' => $f === null, 'created_at' => (string)($r['created_at'] ?? '')];
}
$rest = array_diff_key($files, $have);
uasort($rest, function ($a, $b) { return $b[1] <=> $a[1]; });   // newest first
foreach ($rest as $u => $f)
    $items[] = ['id' => 'f:' . $u, 'registered' => false, 'file_url' => $u, 'filename' => basename($u), 'original_name' => basename($u), 'folder' => strpos($u, '/uploads/') === 0 ? 'uploads' : 'site',
        'file_size' => $f[0], 'width' => $f[2], 'height' => $f[3], 'mime_type' => $mime($u), 'alt_text' => '', 'caption' => '', 'missing' => false, 'created_at' => gmdate('Y-m-d H:i:s', $f[1])];

echo json_encode(['success' => true, 'media' => $items, 'heavy_limit' => 102400,
    'can' => ['upload' => rocCmsCan($session, 'media', 'upload'), 'edit' => rocCmsCan($session, 'media', 'edit'), 'delete' => rocCmsCan($session, 'media', 'delete')]], $J);
