<?php
/**
 * Run On Console — fast pages and a CMS that never waits in line (Deploy 211).
 *
 *   php cli-speed.php            dry run: shows what would change
 *   php cli-speed.php --apply    makes the changes (copies in ~/roc-speed-backup-<date>/)
 *   php cli-speed.php --undo=DIR puts the two files back from that copy
 *
 * 1. api/v1/config.php: public pages (ROC_NO_SESSION) start no visitor session, so Cloudflare may keep them; CMS
 *    requests release the session at once. PHP lets only one request per session run, so a slow CMS request used to
 *    hold up every other one. Sign-in data is still read; only api/v1/cms/auth.php keeps the session open.
 * 2. .htaccess: the built pages (home, about, contact, ...) may stay 10 minutes at Cloudflare. Account pages, the CMS
 *    and the API stay "no-cache".
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

$ROOT = dirname(__DIR__, 3);
$HOME = dirname($ROOT);
$apply = in_array('--apply', $argv, true);
$CFG = $ROOT . '/api/v1/config.php';
$HT = $ROOT . '/.htaccess';
$save = function (string $f, string $new): bool {
    $tmp = $f . '.roc-tmp';
    if (@file_put_contents($tmp, $new) === strlen($new) && @chmod($tmp, 0644) && @rename($tmp, $f)) return true;
    @unlink($tmp); return false;
};
foreach ($argv as $a) if (strpos($a, '--undo=') === 0) {
    $d = rtrim(substr($a, 7), '/');
    foreach (['config.php' => $CFG, 'htaccess.txt' => $HT] as $n => $f) echo $n . ': ' . (is_file($d . '/' . $n) && $save($f, (string)file_get_contents($d . '/' . $n)) ? 'put back' : 'no copy found') . "\n";
    exit;
}

const SP_OLD = "if (session_status() === PHP_SESSION_NONE && php_sapi_name() !== 'cli') {";
const SP_NEW = "if (session_status() === PHP_SESSION_NONE && php_sapi_name() !== 'cli' && !defined('ROC_NO_SESSION')) {";
const SP_FREE = "    // Deploy 211: a CMS request does not hold the session (one slow request made all the others wait).\n"
    . "    if (preg_match('#/api/v1/cms/(?!auth\\.php)#', (string)(\$_SERVER['SCRIPT_NAME'] ?? ''))) session_write_close();\n";
const SP_BEGIN = '# ROC edge-cache BEGIN (cli-speed.php)';
const SP_END = '# ROC edge-cache END';
const SP_BLOCK = SP_BEGIN . "\n"
    . "<IfModule mod_setenvif.c>\n"
    . '  SetEnvIf Request_URI "^/(index\.html)?$" ROC_EDGE' . "\n"
    . '  SetEnvIf Request_URI "^/(about|contact|compatibility|suggestions|write-for-us|privacy-policy|terms-and-conditions)/(index\.html)?$" ROC_EDGE' . "\n"
    . "  <IfModule mod_headers.c>\n"
    . '    <FilesMatch "^index\.html$">' . "\n"   // Deploy 212: a FilesMatch, because the older no-cache rule for .html is one too and won
    . '    Header set Cache-Control "public, max-age=0, s-maxage=600, stale-while-revalidate=86400" env=ROC_EDGE' . "\n"
    . '    Header set Cache-Tag "roc-page" env=ROC_EDGE' . "\n"
    . "    </FilesMatch>\n"
    . "  </IfModule>\n"
    . "</IfModule>\n"
    . SP_END . "\n";

echo 'Run On Console - fast pages' . ($apply ? '' : ' (dry run)') . "\n\n";
$cfg = (string)@file_get_contents($CFG); $ht = (string)@file_get_contents($HT);
if ($cfg === '' || $ht === '') exit("config.php or .htaccess could not be read. Nothing was changed.\n");
$eol = strpos($cfg, "\r\n") !== false ? "\r\n" : "\n";
$c = str_replace("\r\n", "\n", $cfg);
if (strpos($c, 'ROC_NO_SESSION') === false) {
    if (substr_count($c, SP_OLD) !== 1 || !preg_match('/^    session_start\(\);\n\}/m', $c)) exit("1) config.php looks different than expected. Nothing was changed; send this message to Claude.\n");
    $c = str_replace(SP_OLD, SP_NEW, $c);
    $at = strpos($c, "    session_start();\n}", strpos($c, SP_NEW)) + strlen("    session_start();\n");
    $c = substr($c, 0, $at) . SP_FREE . substr($c, $at);
}
$newCfg = str_replace("\n", $eol, $c);
$newHt = strpos($ht, SP_BEGIN) !== false
    ? (string)preg_replace_callback('/' . preg_quote(SP_BEGIN, '/') . '.*?' . preg_quote(SP_END, '/') . '\r?\n/s', function () { return SP_BLOCK; }, $ht)
    : rtrim($ht, "\r\n") . "\n\n" . SP_BLOCK;
echo '1) Session rules in api/v1/config.php: ' . ($newCfg === $cfg ? 'done before' : 'change') . "\n";
echo '2) Built pages may stay at Cloudflare (.htaccess): ' . ($newHt === $ht ? 'done before' : 'change') . "\n";
if (!$apply || ($newCfg === $cfg && $newHt === $ht)) exit("\n" . ($apply ? "Done.\n" : "Nothing was changed. Add --apply to do it.\n"));

$bak = $HOME . '/roc-speed-backup-' . date('Ymd-His');
if (!@mkdir($bak, 0700, true) || !@copy($CFG, $bak . '/config.php') || !@copy($HT, $bak . '/htaccess.txt')) exit("The copy could not be made. Nothing was changed.\n");
if ($newCfg !== $cfg) {
    $test = $bak . '/new-config.php';
    file_put_contents($test, $newCfg);
    $out = []; $rc = 1;
    @exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($test) . ' 2>&1', $out, $rc);
    if ($rc !== 0) exit("The new config.php did not pass the syntax check. Nothing was changed.\n");
    if (!$save($CFG, $newCfg)) exit("Could not save config.php. Nothing was changed.\n");
}
if ($newHt !== $ht && !$save($HT, $newHt)) exit("config.php is changed, .htaccess could not be saved.\n");
echo "\nSaved. Copy of the old files: {$bak}\nUndo: php cli-speed.php --undo={$bak}\n\nDone.\n";
