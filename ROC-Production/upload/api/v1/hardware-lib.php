<?php
/**
 * Run On Console — four pages competitors had and we did not (Deploy 195, competitor check of 10 December 2026):
 *
 *   /can-i-run/pc-specs/        What are my PC specs? (System Requirements Lab's second biggest page)
 *   /can-i-run/gpu-tier-list/   graphics cards by the share of our games they run on high settings
 *   /can-i-run/cpu-tier-list/   the same for processors
 *   /can-i-run/game-sizes/      how much space PC games need (people search "<game> size pc")
 *
 * Tier lists, not rankings: our scores are requirement classes (agent-lib.php), not benchmarks, and several cards share
 * one class. The pages say so. game-render.php loads this file only for these four addresses, inside a try/catch, so a
 * mistake here can never take the game pages down.
 */

const ROC_HW_PAGES = ['pc-specs', 'gpu-tier-list', 'cpu-tier-list', 'game-sizes'];

/** Draws one page: head, hero, body, questions, links. */
function rocHwPage(array $t, string $slug, string $name, string $title, string $desc, string $h1, string $intro, string $body, array $faqs, array $ldMain): void {
    [$games, $updated, $headTop, $bodyToMain, $mainOpen, $afterMain] = $t;
    $path = '/can-i-run/' . $slug . '/';
    $url = ROC_PUBLIC_URL . $path;
    $crumbs = [['Home', '/'], ['Can I run it?', '/can-i-run/'], [$name, $path]];
    $ld = [rocGpCrumbs($crumbs),
        ['@context' => 'https://schema.org', 'name' => $name, 'url' => $url, 'description' => $desc] + $ldMain
            + ['isPartOf' => ['@type' => 'WebSite', 'name' => 'Run On Console', 'url' => ROC_PUBLIC_URL . '/']],
        ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) {
            return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]];
        }, $faqs)]];
    $h = rocGpHead($title, $desc, $url, $ld, 'index, follow, max-image-preview:large', '', $name . ' on Run On Console');
    $m  = $mainOpen . '<div class="max-w-5xl mx-auto py-6 space-y-6">' . rocGpCrumbHtml($crumbs);
    $m .= '<header class="gp-hero" style="--hero-img:url(/images/battlestation_pc.jpg)"><div><h1>' . rocH($h1) . '</h1><p>' . rocH($intro) . '</p></div></header>';
    $m .= $body . rocAdUnit('list');
    $m .= '<section class="gp-card gp-faq"><h2>Questions</h2>';
    foreach ($faqs as $i => $f) $m .= '<details' . ($i === 0 ? ' open' : '') . '><summary>' . rocH($f[0]) . '</summary><div class="a">' . rocH($f[1]) . '</div></details>';
    $m .= '</section><p class="gp-src">More: <a href="/what-games-can-my-pc-run/">Which games can my PC run?</a> · <a href="/tools/gaming-pc-score/">Gaming PC score</a> · <a href="/tools/pc-upgrade-planner/">PC upgrade planner</a> · <a href="/how-we-check/">How we check games</a></p>';
    $m .= rocGpCardNav($path) . '</div>';
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $updated);
}

/* ------------------------------------------------------------- tier lists */

/** How many games a part takes past their recommended requirement (the minimum when Steam lists no more). */
function rocHwGames(array $games, string $kind, float $score): int {
    $n = 0;
    foreach ($games as $g) {
        if ($kind === 'gpu') { if (rocGpVsTier($g, $score) === 'high') $n++; continue; }
        $mn = (float)($g['req']['min']['cpu'] ?? 0);
        if ($score >= max($mn, (float)($g['req']['rec']['cpu'] ?? $mn))) $n++;
    }
    return $n;
}

function rocHwTierPage(array $t, string $kind): void {
    $games = $t[0];
    $total = max(1, count($games));
    $gpu = $kind === 'gpu';
    $by = [];
    foreach (rocGpRefsAll($kind) as $name => $score) $by[(string)$score][] = (string)$name;
    uksort($by, function ($a, $b) { return (float)$b <=> (float)$a; });
    $bands = $gpu
        ? [[9.5, 'S', 'Top class', 'More than almost every PC game asks for.'], [8, 'A', 'High end', 'High settings in nearly every game.'],
           [6, 'B', 'Mid-range', 'High settings in most games, a step down in the heaviest.'], [4, 'C', 'Entry level', 'Good for esports and older games; new big games on low or medium.'],
           [0, 'D', 'Low end', 'Light, older and indie games.']]
        : [[9.5, 'S', 'Top class', 'No PC game on our list asks for more.'], [8, 'A', 'High end', 'Enough for nearly every game.'],
           [6, 'B', 'Mid-range', 'Meets what most games recommend.'], [4, 'C', 'Entry level', 'Fine for lighter games; the newest ones ask for more.'],
           [0, 'D', 'Low end', 'Older and light games.']];
    $body = '<section class="gp-card"><h2>How to read this list</h2><p>Parts in one row are in the same class: Steam\'s official requirements treat them about alike. '
        . 'It is <b>not a benchmark</b>, and parts in the same row are not equally fast. The top class shows this best: it holds several generations, because all of them are past what games ask for. '
        . ($gpu ? 'Laptop chips count one step below the desktop card of the same name.' : 'Laptop processors are usually slower than the desktop one with a similar name.')
        . ' The number is how many of the ' . number_format($total) . ' PC games we track the part takes to their recommended level.</p></section>';
    foreach ($bands as $i => [$from, $letter, $label, $say]) {
        $rows = '';
        foreach ($by as $score => $names) {
            $s = (float)$score;
            if ($s < $from || ($i > 0 && $s >= $bands[$i - 1][0])) continue;
            sort($names, SORT_NATURAL);
            $c = rocHwGames($games, $kind, $s);
            $cells = implode(', ', array_map(function ($n) use ($gpu) {
                $p = $gpu ? rocGpCardPath($n) : null;
                return $p !== null ? '<a href="' . rocH($p) . '">' . rocH($n) . '</a>' : rocH($n);
            }, $names));
            $rows .= '<tr><td>' . $cells . '</td><td><b>' . number_format($c) . '</b> (' . (int)floor(100 * $c / $total) . '%)</td></tr>';
        }
        if ($rows !== '') $body .= '<section class="gp-card"><h2>' . $letter . ' tier: ' . rocH($label) . '</h2><p class="gp-src">' . rocH($say) . '</p>'
            . '<div class="gp-wrap" style="margin-top:.6rem"><table class="gp-table"><thead><tr><th>' . ($gpu ? 'Graphics cards' : 'Processors') . '</th><th>Games at recommended level</th></tr></thead><tbody>' . $rows . '</tbody></table></div></section>';
    }
    $y = gmdate('Y');
    $word = $gpu ? 'graphics card' : 'processor';
    $faqs = [
        ['Is this a benchmark ranking?', 'No. We do not test hardware. Each ' . $word . ' is placed in a class and compared with the official Steam requirements of ' . number_format($total) . ' games.'],
        ['Why are several parts in the same row?', 'Because game requirements do not tell them apart. A newer or pricier one in the same row can still be faster in a benchmark.'],
        $gpu ? ['Which graphics card tier do I need?', 'For high settings in most games, look at B tier and above. For esports and older games, C tier is usually enough. Check the game you play: every game page shows the card it needs.']
             : ['Which processor tier do I need?', 'B tier meets what most games recommend. At 1440p and 4K the graphics card matters more, so spend there first.'],
    ];
    rocHwPage($t, $kind . '-tier-list', strtoupper($kind) . ' tier list',
        strtoupper($kind) . ' Tier List ' . $y . ': ' . ($gpu ? 'Graphics Cards' : 'Processors') . ' for Gaming',
        'Gaming ' . strtoupper($kind) . ' tier list: each ' . $word . ' class and how many of ' . number_format($total) . ' PC games it takes to the recommended Steam requirements.',
        strtoupper($kind) . ' tier list for gaming (' . $y . ')',
        'Every ' . $word . ' in our tools, grouped by how many PC games it takes to their official recommended requirements.',
        $body, $faqs, ['@type' => 'CollectionPage']);
}

/* ------------------------------------------------------------- game sizes */

/** The space a game asks for in GB (the larger of minimum and recommended), or null. */
function rocHwSize(array $g): ?float {
    $best = null;
    foreach (['min', 'rec'] as $k) {
        $row = $g[$k] ?? null;
        $s = is_array($row) ? (string)($row['storage'] ?? '') : '';
        if (!preg_match('/(\d+(?:[.,]\d+)?)\s*(?:SSD\s*)?(TB|GB|MB)\b/i', $s, $x)) continue;
        $v = (float)str_replace(',', '.', $x[1]) * ['TB' => 1024, 'GB' => 1, 'MB' => 1 / 1024][strtoupper($x[2])];
        if ($v > 0 && $v <= 400 && ($best === null || $v > $best)) $best = $v;   // above 400 GB is a typing mistake on Steam
    }
    return $best;
}

function rocHwSizeText(float $gb): string {
    return $gb >= 1 ? rtrim(rtrim(number_format($gb, 1, '.', ''), '0'), '.') . ' GB' : max(1, (int)round($gb * 1024)) . ' MB';
}

function rocHwSizesPage(array $t): void {
    $list = [];
    foreach ($t[0] as $g) { $s = rocHwSize($g); if ($s !== null) $list[] = [$g, $s]; }
    if (!$list) { rocNotFound(dirname(__DIR__, 2)); return; }
    $n = count($list);
    $popular = array_slice($list, 0, 100);   // the list is most popular first
    $big = $list;
    usort($big, function ($a, $b) { return $b[1] <=> $a[1]; });
    $big = array_slice($big, 0, 100);
    $sizes = array_map(function ($x) { return $x[1]; }, $list);
    sort($sizes);
    $median = $sizes[intdiv($n, 2)];
    $over = count(array_filter($sizes, function ($s) { return $s >= 100; }));
    $table = function (array $rows) {
        $h = '<div class="gp-wrap" style="margin-top:.6rem"><table class="gp-table"><thead><tr><th>Game</th><th>Free space needed</th></tr></thead><tbody>';
        foreach ($rows as [$g, $s]) $h .= '<tr><td><a href="' . rocH(rocGpPath($g)) . '">' . rocH($g['name']) . '</a></td><td><b>' . rocHwSizeText($s) . '</b></td></tr>';
        return $h . '</tbody></table></div>';
    };
    $body = '<section class="gp-card"><h2>At a glance</h2><ul class="gp-qa"><li><b>Games with a size:</b> ' . number_format($n) . '.</li>'
        . '<li><b>Typical PC game:</b> ' . rocHwSizeText($median) . ' (half need less).</li><li><b>100 GB or more:</b> ' . number_format($over) . ' games.</li></ul>'
        . '<p class="gp-src" style="margin-top:.6rem">The free space each game lists on Steam. The download is often smaller, and updates and add-ons can need more.</p></section>'
        . '<section class="gp-card"><h2>Size of the 100 most popular PC games</h2>' . $table($popular) . '</section>'
        . '<section class="gp-card"><h2>The 100 biggest PC games</h2>' . $table($big) . '<div class="gp-btns"><a class="gp-btn s" href="/can-i-run/">Find another game &rarr;</a></div></section>';
    $top = $big[0];
    $faqs = [
        ['What is the biggest PC game?', 'On our list it is ' . $top[0]['name'] . ', which asks for ' . rocHwSizeText($top[1]) . ' of free space on Steam.'],
        ['Is the download the same size?', 'Often not. Steam lists the free space to keep ready. The download is compressed, so it can be smaller, and later updates can make the game larger.'],
        ['How much storage do I need for gaming?', 'A typical game here asks for ' . rocHwSizeText($median) . ', but ' . number_format($over) . ' ask for 100 GB or more. A 1 TB drive holds a handful of the big ones with room for Windows.'],
    ];
    rocHwPage($t, 'game-sizes', 'PC game sizes', 'PC Game Sizes ' . gmdate('Y') . ': How Many GB Each Game Needs',
        'How many GB does a PC game need? The size of popular games and the 100 biggest, from the official Steam requirements.',
        'PC game sizes: how many GB each game needs',
        'The free disk space PC games ask for, from the official Steam requirements of ' . number_format($n) . ' games.',
        $body, $faqs, ['@type' => 'CollectionPage']);
}

/* --------------------------------------------------------------- PC specs */

function rocHwSpecsPage(array $t): void {
    $row = function (string $id, string $label) { return '<tr><th scope="row">' . $label . '</th><td id="' . $id . '">-</td></tr>'; };
    $body = '<section class="gp-card"><h2>Check this PC</h2><p>Nothing to install. Press the button and your browser shows what it can read.</p>'
        . '<p style="margin-top:.7rem"><button type="button" class="gp-btn p" id="ps-go">Show my PC specs</button></p>'
        . '<div class="gp-wrap" style="margin-top:.8rem"><table class="gp-table" aria-live="polite"><tbody>'
        . $row('ps-gpu', 'Graphics card') . $row('ps-cpu', 'Processor threads') . $row('ps-ram', 'Memory (RAM)') . $row('ps-os', 'System') . $row('ps-scr', 'Screen') . $row('ps-hz', 'Refresh rate')
        . '</tbody></table></div><p class="gp-src" style="margin-top:.6rem">The name of the graphics card goes to our server to find its class and is not stored. The rest stays in your browser.</p>'
        . '<div class="gp-btns"><a class="gp-btn s" href="/what-games-can-my-pc-run/">Which games can my PC run? &rarr;</a></div></section>'
        . '<section class="gp-card"><h2>See the exact processor and RAM</h2><p>Browsers hide these for privacy. Windows shows them in a minute:</p><ul class="gp-qa" style="margin-top:.5rem">'
        . '<li><b>Processor and memory:</b> right-click Start, choose System, and read "Processor" and "Installed RAM".</li>'
        . '<li><b>Graphics card:</b> press Ctrl + Shift + Esc, open Performance, and choose GPU.</li>'
        . '<li><b>Everything at once:</b> press Win + R, type dxdiag and press Enter.</li>'
        . '<li><b>Free space:</b> open Settings, System, Storage.</li></ul></section>';
    $faqs = [
        ['Why is my processor name not shown?', 'Browsers do not give websites the processor\'s name, to protect your privacy. They only give the number of threads. Use the Windows steps on this page for the name.'],
        ['Why does it show less RAM than I have?', 'Some browsers report memory only roughly and stop at a low number such as 8 GB, and others report nothing. Windows shows the exact amount.'],
        ['It shows Intel graphics, but I have a gaming card. Why?', 'Laptops with two graphics chips often run the browser on the weaker one to save battery. Check Task Manager, or set the browser to High performance in the Windows graphics settings.'],
        ['Is it safe?', 'Yes. There is nothing to download. The page reads only what your browser gives to any website.'],
    ];
    $js = <<<'JS'
<script>(function(){
var b=document.getElementById('ps-go');if(!b)return;
function set(id,v){document.getElementById(id).textContent=v}
function os(){var u=navigator.userAgent;if(/Android/.test(u))return'Android';if(/iPhone|iPad/.test(u))return'iOS';if(/Windows NT 10/.test(u))return'Windows 10 or 11';if(/Windows/.test(u))return'Windows (older version)';if(/Mac OS X/.test(u))return'macOS';if(/CrOS/.test(u))return'ChromeOS';if(/Linux/.test(u))return'Linux';return'Not shown by your browser'}
function hz(){if(document.hidden){set('ps-hz','Keep this tab open and try again');return}
var t=[];function f(x){t.push(x);if(t.length<62){requestAnimationFrame(f);return}
var d=[];for(var i=1;i<t.length;i++)d.push(t[i]-t[i-1]);d.sort(function(a,c){return a-c});var m=d[Math.floor(d.length/2)];
set('ps-hz',m>0?'About '+Math.round(1000/m)+' Hz':'Not shown by your browser')}requestAnimationFrame(f)}
function gpu(){window.rocDetectGpu().then(function(d){b.disabled=false;
set('ps-gpu',d&&d.name?d.name+(d.score!==null?' (class '+d.score+' of 10)':''):'Not shown by your browser')})}
b.addEventListener('click',function(){b.disabled=true;
set('ps-gpu','Checking…');
set('ps-cpu',navigator.hardwareConcurrency?navigator.hardwareConcurrency+' threads':'Not shown by your browser');
set('ps-ram',navigator.deviceMemory?(navigator.deviceMemory>=8?navigator.deviceMemory+' GB or more':'About '+navigator.deviceMemory+' GB'):'Not shown by your browser');
var r=window.devicePixelRatio||1;set('ps-scr',Math.round(screen.width*r)+' x '+Math.round(screen.height*r));
set('ps-os',os());
var n=navigator.userAgentData;if(n&&n.platform==='Windows'&&n.getHighEntropyValues)n.getHighEntropyValues(['platformVersion']).then(function(v){var k=parseInt(v.platformVersion,10);if(k>0)set('ps-os',k>=13?'Windows 11':'Windows 10')}).catch(function(){});
hz();
if(window.rocDetectGpu)gpu();else{var s=document.createElement('script');s.src='/roc-detect.js?v=153';s.onload=gpu;s.onerror=function(){b.disabled=false;set('ps-gpu','Could not be checked. Please try again.')};document.head.appendChild(s)}
});})();</script>
JS;
    rocHwPage($t, 'pc-specs', 'What are my PC specs?', 'What Are My PC Specs? Free Online Specs Check',
        'See your PC specs in the browser: graphics card, processor threads, memory, screen and refresh rate. Free, with nothing to download.',
        'What are my PC specs?',
        'See your graphics card, processor threads, memory and screen in one click, then check which games your PC can run.',
        $body . $js, $faqs, ['@type' => 'WebApplication', 'applicationCategory' => 'UtilitiesApplication', 'operatingSystem' => 'Any (web browser)', 'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD']]);
}

function rocHwShow(string $slug, array $t): void {
    if ($slug === 'pc-specs') rocHwSpecsPage($t);
    elseif ($slug === 'game-sizes') rocHwSizesPage($t);
    else rocHwTierPage($t, $slug === 'cpu-tier-list' ? 'cpu' : 'gpu');
}
