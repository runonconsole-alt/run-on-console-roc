<?php
/**
 * Run On Console — opens CMS > Settings, Sitemap and Site builder again (Deploy 214).
 *
 *   php cli-cms-settings-fix.php           dry run: shows what would change
 *   php cli-cms-settings-fix.php --apply   makes the change, with a copy of .htaccess, then tests it
 *   php cli-cms-settings-fix.php --undo    puts the old .htaccess line back
 *
 * The security block of Deploy 194 closes library files by name. site-settings.php was on that list by mistake: it is the
 * CMS file those three pages load (it asks for an administrator's sign-in itself), so they got "Forbidden".
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$SITE = 'https://runonconsole.com';
$HT = $ROOT . '/.htaccess';
$apply = in_array('--apply', $argv, true); $undo = in_array('--undo', $argv, true);
const CF_OLD = '|^config\.php|^site-settings\.php|^account-runtime';
const CF_NEW = '|^config\.php|^account-runtime';

$raw = (string)@file_get_contents($HT);
if ($raw === '') exit("The .htaccess file could not be read. Nothing was changed.\n");
$eol = strpos($raw, "\r\n") !== false ? "\r\n" : "\n";
$ht = str_replace("\r\n", "\n", $raw);
$save = function (string $s) use ($HT, $eol): void {
    $s = $eol === "\n" ? $s : str_replace("\n", $eol, $s);
    $tmp = $HT . '.roc-tmp';
    if (@file_put_contents($tmp, $s) !== strlen($s) || !@chmod($tmp, 0644) || !@rename($tmp, $HT)) { @unlink($tmp); exit("Could not save .htaccess. Nothing was changed.\n"); }
};
if ($undo) {
    if (substr_count($ht, CF_NEW) !== 1) exit("The change is not there. Nothing to undo.\n");
    $save(str_replace(CF_NEW, CF_OLD, $ht));
    exit("The old line is back.\n");
}
echo 'Run On Console - CMS settings file' . ($apply ? '' : ' (dry run)') . "\n";
if (strpos($ht, CF_NEW) !== false && strpos($ht, CF_OLD) === false) exit("Done before. Nothing to do.\n");
if (substr_count($ht, CF_OLD) !== 1) exit("The security block looks different than expected. Nothing was changed; send this message to Claude.\n");
echo "  /api/v1/cms/site-settings.php opens again (administrators only)\n";
if (!$apply) exit("\nNothing was changed. Add --apply to make the change.\n");
if (!@copy($HT, dirname($ROOT) . '/roc-htaccess-before-214.txt')) exit("Could not keep a copy of .htaccess. Nothing was changed.\n");
$save(str_replace(CF_OLD, CF_NEW, $ht));
sleep(2);
$get = function (string $p) use ($SITE): int {
    $c = curl_init($SITE . $p . '?roc=' . time());
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) ROC check']);
    curl_exec($c); $s = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c);
    return $s;
};
$home = $get('/blogs/'); $cms = $get('/api/v1/cms/site-settings.php'); $lib = $get('/api/v1/cms/site-layer-lib.php');
echo "  test: website {$home} (want 200), CMS file {$cms} (want 401), library file {$lib} (want 403)\n";
if ($home >= 500) { $save($ht); exit("The website did not answer, so the old .htaccess is back.\n"); }
echo $cms === 401 ? "Done.\n" : "Saved, but the CMS file answers {$cms}. Send this message to Claude.\n";
