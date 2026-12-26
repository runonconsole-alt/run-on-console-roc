<?php
/**
 * Run On Console — no sign-in, sign-up or profile on the website (Deploy 244, owner asked 26 December 2026).
 *
 *   php cli-no-login-244.php            dry run: shows what would change
 *   php cli-no-login-244.php --apply    does it (.htaccess is copied to ~/roc-htaccess-before-244.txt first)
 *   php cli-no-login-244.php --undo     takes the block out again
 *
 * .htaccess block (after the "ROC redirects" block, before the real-file rules):
 *   - /auth/... (sign in, sign up, password pages) and /profile/ go to the home page (301);
 *   - the account API refuses new sign-ups and email codes (403). The CMS has its own login (api/v1/cms/)
 *     and is not touched.
 * The chat (ROC) answers everyone without an account (api/v1/agent.php), and the header has no sign-in buttons.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$apply = in_array('--apply', $argv, true);
const NL_BEGIN = '  # ROC no accounts BEGIN (cli-no-login-244.php)';
const NL_END = '  # ROC no accounts END';
const NL_BLOCK = NL_BEGIN . "\n"
    . "  RewriteRule ^auth(/.*)?$ / [R=301,L,NC]\n"
    . "  RewriteRule ^profile(/.*)?$ / [R=301,L,NC]\n"
    . "  RewriteCond %{QUERY_STRING} (^|&)action=(signup|register|resend-verification|verify-email|verify-email-code)(&|$) [NC]\n"
    . "  RewriteRule ^api/v1/auth\\.php$ - [F,L]\n"
    . NL_END . "\n";
const NL_AFTER = '  # ROC redirects END';
const NL_BEFORE = ['  # Sitemaps are generated automatically', '  # Real file or folder'];

$hf = $ROOT . '/.htaccess';
$ht = (string)@file_get_contents($hf);
if ($ht === '') exit("The .htaccess file could not be read. Nothing was changed.\n");
$has = strpos($ht, NL_BEGIN) !== false;
$save = function (string $new) use ($hf): void {
    $tmp = $hf . '.roc-tmp';
    if (@file_put_contents($tmp, $new) !== strlen($new) || !@chmod($tmp, 0644) || !@rename($tmp, $hf)) { @unlink($tmp); exit("Could not save .htaccess. Nothing was changed.\n"); }
};
if (in_array('--undo', $argv, true)) {
    if (!$has) exit("The block is not there. Nothing to undo.\n");
    $save((string)preg_replace('/' . preg_quote(NL_BEGIN, '/') . '.*?' . preg_quote(NL_END, '/') . '\r?\n/s', '', $ht));
    exit("The block is out: the sign-in pages answer again.\n");
}

echo 'Run On Console - no sign-in, sign-up or profile' . ($apply ? '' : ' (dry run)') . "\n";
if ($has) exit("  .htaccess: done before. Nothing to change.\n");
$new = null; $where = '';
if (preg_match('/^' . preg_quote(NL_AFTER, '/') . '\r?\n/m', $ht)) {
    $new = (string)preg_replace_callback('/^' . preg_quote(NL_AFTER, '/') . '\r?\n/m', function ($m) { return $m[0] . NL_BLOCK; }, $ht, 1);
    $where = 'after the ROC redirects block';
} else foreach (NL_BEFORE as $a) {
    if (strpos($ht, $a) === false) continue;
    $p = strpos($ht, $a);
    $new = substr($ht, 0, $p) . NL_BLOCK . substr($ht, $p);
    $where = 'before "' . trim($a) . '"';
    break;
}
if ($new === null) exit("  .htaccess: no place found for the block (send this message to Claude). Nothing was changed.\n");
echo "  .htaccess: /auth/... and /profile/ -> home page (301); no new sign-ups ({$where})\n";
if (!$apply) exit("\nNothing was changed. Add --apply to make the change.\n");
if (!@copy($hf, dirname($ROOT) . '/roc-htaccess-before-244.txt')) exit("Could not keep a copy of .htaccess. Nothing was changed.\n");
$save($new);
echo "Done. Copy of the old file: " . dirname($ROOT) . "/roc-htaccess-before-244.txt\n";
