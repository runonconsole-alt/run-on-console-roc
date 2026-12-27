<?php
/**
 * Run On Console — the "Can I run it?" pages in other languages are gone (Deploy 246, owner).
 *
 *   php cli-languages-off-246.php            dry run: what changes in .htaccess
 *   php cli-languages-off-246.php --apply    every /de/ /es/ /pt/ /fr/ /ru/ address and the language sitemaps answer 410
 *   php cli-languages-off-246.php --undo     puts the old .htaccess back (copy in ~/roc-htaccess-before-246.txt)
 *
 * The block "ROC i18n" from cli-languages.php (Deploy 177) is replaced by a 410 block. The GTA 6 language pages
 * (/gta-6-de/ and the others) are separate addresses and are not touched.
 * Cloudflare answers these addresses with a challenge (403) before they reach the server; the 410 reaches Google
 * only after that Cloudflare rule is changed (Security > Security rules).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$HOME = dirname($ROOT);
$args = array_slice($argv, 1);
$apply = in_array('--apply', $args, true);
$undo = in_array('--undo', $args, true);
$file = $ROOT . '/.htaccess';
$backup = $HOME . '/roc-htaccess-before-246.txt';

const LO_BEGIN = '  # ROC languages gone BEGIN (cli-languages-off-246.php)';
const LO_BLOCK = LO_BEGIN . "\n"
    . "  # Deploy 246: the game pages in other languages are gone; every address answers 410\n"
    . "  RewriteRule ^(de|es|pt|fr|ru)(/.*)?$ - [G,L,NC]\n"
    . "  RewriteRule ^sitemaps/games-(de|es|pt|fr|ru)-sitemap\\.xml$ - [G,L,NC]\n"
    . "  # ROC languages gone END\n";

echo "Run On Console - language pages answer 410 (Deploy 246)" . ($apply ? '' : ($undo ? ' (undo)' : ' (dry run)')) . "\n\n";
$ht = (string)@file_get_contents($file);
if ($ht === '') exit("STOP: could not read {$file}\n");

if ($undo) {
    if (!is_file($backup)) exit("STOP: no copy at {$backup}\n");
    file_put_contents($file, (string)file_get_contents($backup));
    exit("Restored .htaccess from {$backup}. Now: Cloudflare Purge Everything.\n");
}
if (strpos($ht, LO_BEGIN) !== false) exit("  =  .htaccess already answers 410 for the language pages. Nothing to do.\n");

$nl = strpos($ht, "\r\n") !== false ? "\r\n" : "\n";
$t = str_replace("\r\n", "\n", $ht);
if (preg_match('/  # ROC i18n BEGIN \(cli-languages\.php\)\n.*?  # ROC i18n END\n/s', $t, $m)) {
    echo "  -  .htaccess: the language routes (" . substr_count($m[0], 'RewriteRule') . " rules) go\n";
    $new = str_replace($m[0], LO_BLOCK, $t);
} else {
    $anchor = '  # One "Can I run it?" page per PC game';
    if (strpos($t, $anchor) === false) exit("STOP: .htaccess has neither the language block nor the \"Can I run it?\" rules.\n");
    echo "  .  .htaccess has no language block; the 410 block goes before the \"Can I run it?\" rules\n";
    $new = str_replace($anchor, LO_BLOCK . $anchor, $t);
}
echo "  +  .htaccess: /de/ /es/ /pt/ /fr/ /ru/ (and everything under them) and the language sitemaps answer 410\n";
if (!$apply) exit("\nNothing was changed. Add --apply to make the change.\n");

if (!is_file($backup)) file_put_contents($backup, $ht);
file_put_contents($file, str_replace("\n", $nl, $new));
echo "\nDone. Copy of the old file: {$backup}\n"
   . "Cloudflare: change the rule that challenges these addresses, or Google keeps getting 403. Then Purge Everything.\n";
