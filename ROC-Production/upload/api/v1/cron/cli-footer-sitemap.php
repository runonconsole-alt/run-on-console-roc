<?php
/**
 * Run On Console — "Sitemap" and "XML Sitemap" next to each other in the footer (Deploy 211).
 *
 *   php cli-footer-sitemap.php           dry run
 *   php cli-footer-sitemap.php --apply   adds them (CMS > Menus & footer can move or remove them later)
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$ROOT = dirname(__DIR__, 3);
$apply = in_array('--apply', $argv, true);
ob_start();
require_once $ROOT . '/api/v1/config.php';
ob_end_clean();
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) exit("Database unavailable. Nothing was changed.\n");
require_once $ROOT . '/api/v1/cms/site-layer-lib.php';
$nav = (array)(rocLayerFromDb($pdo, $ROOT)['nav'] ?? []);
if (empty($nav['footer']['columns'])) $nav = array_replace(rocNavDefault(), array_filter($nav));
$cols = array_values((array)($nav['footer']['columns'] ?? []));
if (!$cols) exit("The footer has no columns. Nothing was changed.\n");
// The column with the privacy policy, else the last one.
$to = count($cols) - 1;
foreach ($cols as $i => $c) foreach ((array)($c['links'] ?? []) as $l) if (strpos((string)($l['url'] ?? ''), 'privacy-policy') !== false) $to = $i;
foreach ($cols as $i => $c) $cols[$i]['links'] = array_values(array_filter((array)($c['links'] ?? []), function ($l) { return !in_array(rtrim((string)($l['url'] ?? ''), '/'), ['/sitemap', '/sitemap.xml'], true); }));
$cols[$to]['links'][] = ['label' => 'Sitemap', 'url' => '/sitemap/', 'icon' => 'grid'];
$cols[$to]['links'][] = ['label' => 'XML Sitemap', 'url' => '/sitemap.xml', 'icon' => 'file-text'];
$nav['footer']['columns'] = $cols;
echo 'Footer column "' . ($cols[$to]['title'] ?? '') . "\":\n";
foreach ($cols[$to]['links'] as $l) echo '   ' . $l['label'] . '  ' . $l['url'] . "\n";
if (!$apply) exit("\nDry run: nothing changed. Run again with --apply.\n");
echo "\n" . rocLayerSave($pdo, $ROOT, 'nav', $nav, null) . " page(s) redrawn\nDone.\n";
