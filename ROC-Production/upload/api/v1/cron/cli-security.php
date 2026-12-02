<?php
/**
 * Run On Console — security hardening of .htaccess (Deploy 194, 2 December 2026).
 *
 *   php cli-security.php                 dry run: shows what would change
 *   php cli-security.php --apply         makes the change, with a backup, then tests the site
 *   php cli-security.php --rollback=DIR  undoes an --apply using its backup
 *
 * Found on the live site (2 December 2026):
 *   1. Directory listing was on. /api/v1/, /api/v1/cms/, /api/v1/oauth/, /uploads/, /images/
 *      and /assets/ showed a full list of file names, sizes and dates to anyone.
 *   2. Library files (/api/v1/*-lib.php, config.php, site-settings.php …) could be run
 *      from the web. They print nothing today, but they are only meant to be included
 *      by other PHP files, never opened by a browser.
 *   3. Every blocked address (/.env, /.git/config …) answered with the full 81 KB error
 *      page, so bots probing for secrets also used bandwidth.
 *
 * What --apply adds at the end of public_html/.htaccess (one marked block):
 *   - Options -Indexes                    : no folder lists anywhere on the site
 *   - FilesMatch … Require all denied     : library files answer 403 to the web
 *                                           (PHP still includes them normally)
 *   - ErrorDocument 403 "Forbidden"       : a 9-byte answer for blocked addresses
 *
 * After writing it, the script opens the home page, a blog list and a library file.
 * If the home page does not answer 200, the old .htaccess is put back at once.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

$ROOT = dirname(__DIR__, 3);
$HOME = dirname($ROOT);
$SITE = 'https://runonconsole.com';
$args = array_slice($argv, 1);
$apply = in_array('--apply', $args, true);
$rollback = null;
foreach ($args as $a) if (strpos($a, '--rollback=') === 0) $rollback = substr($a, 11);

const SEC_BEGIN = '# ROC security BEGIN (cli-security.php, Deploy 194)';
const SEC_BLOCK = "\n" . SEC_BEGIN . "\n"
    . "Options -Indexes\n"
    . '<FilesMatch "(-lib\.php|^config\.php|^site-settings\.php|^account-runtime\.php|^error-monitor\.php|^client-ip\.php|^auth-code-email\.php)$">' . "\n"
    . "  Require all denied\n"
    . "</FilesMatch>\n"
    . "ErrorDocument 403 \"Forbidden\"\n"
    . "# ROC security END\n";

echo "Run On Console - security hardening\npublic_html: {$ROOT}\n\n";

function secGet($url) {
    $url .= (strpos($url, '?') === false ? '?' : '&') . 'roc_sec=' . time();
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (ROC security check)']);
        $body = curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        curl_close($c);
        return [$code, (string)$body];
    }
    $ctx = stream_context_create(['http' => ['timeout' => 25, 'ignore_errors' => true, 'follow_location' => 0,
        'user_agent' => 'Mozilla/5.0 (ROC security check)']]);
    $body = @file_get_contents($url, false, $ctx);
    $code = 0;
    foreach (($http_response_header ?? []) as $h) if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $code = (int)$m[1];
    return [$code, (string)$body];
}

/* -------------------------------------------------------------- rollback */
if ($rollback !== null) {
    $dir = rtrim($rollback, '/');
    if (!is_file($dir . '/files/.htaccess')) exit("Backup folder not found: {$dir}\n");
    copy($dir . '/files/.htaccess', $ROOT . '/.htaccess');
    echo "Restored .htaccess from {$dir}\n\nDone.\n";
    exit(0);
}

/* ---------------------------------------------------------------- checks */
$ht = (string)@file_get_contents($ROOT . '/.htaccess');
if ($ht === '') exit("STOP: public_html/.htaccess not found or empty. Nothing was changed.\n");
if (strpos($ht, SEC_BEGIN) !== false) exit("The security block is already in .htaccess. Nothing to do.\n");

[$c1] = secGet($SITE . '/api/v1/');
[$c2] = secGet($SITE . '/api/v1/config.php');
echo "Now:\n";
echo "  /api/v1/ folder list:      " . ($c1 === 200 ? "OPEN (200)" : $c1) . "\n";
echo "  /api/v1/config.php by web: " . ($c2 === 200 ? "RUNS (200)" : $c2) . "\n\n";
echo "Will add to the end of .htaccess:\n" . SEC_BLOCK . "\n";
if (!$apply) exit("DRY RUN - nothing changed. Run again with --apply.\n");

/* ----------------------------------------------------------------- apply */
$backup = $HOME . '/roc-security-backup-' . date('Ymd-His');
mkdir($backup . '/files', 0700, true);
copy($ROOT . '/.htaccess', $backup . '/files/.htaccess');
echo "Backup: {$backup}\n";

file_put_contents($ROOT . '/.htaccess.roc-tmp', rtrim($ht, "\n") . "\n" . SEC_BLOCK);
rename($ROOT . '/.htaccess.roc-tmp', $ROOT . '/.htaccess');
echo ".htaccess updated. Testing the site...\n\n";
sleep(2);

$tests = [
    ['Home page',              '/',                                200],
    ['Blog list',              '/blogs/',                          200],
    ['Blog list JSON (search)', '/blogs/?json=1',                  200],
    ['Folder list /api/v1/',   '/api/v1/',                         403],
    ['Folder list /uploads/',  '/uploads/',                        403],
    ['Library file',           '/api/v1/config.php',               403],
    ['CMS library file',       '/api/v1/cms/site-layer-lib.php',   403],
];
$bad = 0;
foreach ($tests as [$label, $path, $want]) {
    [$code] = secGet($SITE . $path);
    $ok = $code === $want;
    if (!$ok) $bad++;
    printf("  %-26s %s  (got %d, want %d)\n", $label, $ok ? 'OK  ' : 'FAIL', $code, $want);
}

[$home] = secGet($SITE . '/');
if ($home === 0) {
    exit("\nThe server could not reach the site to test it (no answer), so nothing was undone.\n"
        . "Open https://runonconsole.com/ in your browser now. If it shows an error, run:\n"
        . "  php " . __FILE__ . " --rollback={$backup}\n");
}
if ($home !== 200) {
    copy($backup . '/files/.htaccess', $ROOT . '/.htaccess');
    exit("\nThe home page did not answer 200, so the old .htaccess was put back. Nothing changed on the site.\n"
        . "Send this output to Claude.\n");
}
echo $bad ? "\nThe site works, but {$bad} check(s) above did not match. Send this output to Claude.\n"
          : "\nAll checks passed.\n";
echo "Undo: php " . __FILE__ . " --rollback={$backup}\n";
