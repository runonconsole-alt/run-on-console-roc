<?php
/**
 * Run On Console — the founder's new LinkedIn address everywhere on the live site (Deploy 215).
 *
 *   php cli-linkedin-215.php           dry run: shows where the old address still is
 *   php cli-linkedin-215.php --apply   changes it (built pages, scripts and the database)
 *
 * Old: linkedin.com/in/omar-abo-bakar-21ot02/   New: linkedin.com/in/omar-abo-bakar/
 * Changed files are copied to ~/roc-linkedin-backup-DATE/ first. File and row dates stay as they are, so the
 * sitemaps do not report a whole page as updated because of one link.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$apply = in_array('--apply', $argv, true);
const LI_OLD = 'omar-abo-bakar-21ot02';
const LI_NEW = 'omar-abo-bakar';
echo 'Run On Console - LinkedIn address' . ($apply ? '' : ' (dry run)') . "\n";

/* files: built pages, page templates and scripts */
$backup = dirname($ROOT) . '/roc-linkedin-backup-' . date('Ymd-His');
$skip = ['api', 'uploads', 'images', 'cgi-bin', '.well-known'];
$it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator($ROOT, FilesystemIterator::SKIP_DOTS),
    function ($f, $k, $i) use ($ROOT, $skip) {
        if ($f->isLink()) return false;
        if ($f->isDir()) return !($f->getPath() === $ROOT && in_array($f->getFilename(), $skip, true));
        return in_array(strtolower($f->getExtension()), ['html', 'js', 'json', 'txt', 'md'], true) && $f->getSize() < 6000000;
    }), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
$n = 0;
foreach ($it as $f) {
    $p = $f->getPathname();
    $s = (string)@file_get_contents($p);
    if (strpos($s, LI_OLD) === false) continue;
    $rel = ltrim(str_replace('\\', '/', substr($p, strlen($ROOT))), '/');
    $n++;
    echo "  file {$rel}\n";
    if (!$apply) continue;
    $b = $backup . '/' . $rel;
    if ((!is_dir(dirname($b)) && !@mkdir(dirname($b), 0700, true)) || !@copy($p, $b)) { echo "    no copy possible, left as it is\n"; continue; }
    $new = str_replace(LI_OLD, LI_NEW, $s);
    $t = $f->getMTime(); $tmp = $p . '.roc-tmp';
    if (@file_put_contents($tmp, $new) !== strlen($new) || !@chmod($tmp, 0644) || !@rename($tmp, $p)) { @unlink($tmp); echo "    could not be saved, left as it is\n"; continue; }
    @touch($p, $t);
}

/* database: every text column */
ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("No database connection; only the files were checked.\n");
$cols = $pdo->query("SELECT c.TABLE_NAME t, c.COLUMN_NAME c, c.DATA_TYPE d, c.EXTRA e FROM information_schema.COLUMNS c
    JOIN information_schema.TABLES x ON x.TABLE_SCHEMA = c.TABLE_SCHEMA AND x.TABLE_NAME = c.TABLE_NAME AND x.TABLE_TYPE = 'BASE TABLE'
    WHERE c.TABLE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_ASSOC);
$auto = [];
foreach ($cols as $c) if (stripos((string)$c['e'], 'on update') !== false) $auto[$c['t']][] = "`{$c['c']}` = `{$c['c']}`";
foreach ($cols as $c) {
    if (!in_array(strtolower($c['d']), ['varchar', 'text', 'mediumtext', 'longtext', 'json'], true)) continue;
    try {
        $w = " WHERE `{$c['c']}` LIKE '%" . LI_OLD . "%'";
        $k = (int)$pdo->query("SELECT COUNT(*) FROM `{$c['t']}`" . $w)->fetchColumn();
        if (!$k) continue;
        $n++;
        echo "  database {$c['t']}.{$c['c']}: {$k} row(s)\n";
        if ($apply) $pdo->exec("UPDATE `{$c['t']}` SET " . implode(', ', array_merge(["`{$c['c']}` = REPLACE(`{$c['c']}`, '" . LI_OLD . "', '" . LI_NEW . "')"], $auto[$c['t']] ?? [])) . $w);
    } catch (Throwable $e) { echo "  database {$c['t']}.{$c['c']}: skipped\n"; }
}
echo $n === 0 ? "The old address is nowhere. Nothing to do.\n" : ($apply ? "Done.\n" : "\nNothing was changed. Add --apply to make the change.\n");
