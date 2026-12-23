<?php
/**
 * Run On Console — FPS checker (Deploy 224, owner 2026-12-23).
 *
 * /fps-checker/: pick a game, graphics card, processor, RAM and resolution; the page gives an estimated frame rate on
 * low, medium and high settings, worked out from the game's official requirements (the same data and part scores as the
 * Can I run pages). It is an estimate, and the page says so. Below it: what players reported for that game, and a card
 * with the 5 newest FPS reports on the site (players' own numbers, fps-lib.php).
 *
 * How the estimate works (also written on the page):
 *   - Publishers usually set the recommended specs for about 60 FPS at 1080p on high settings, and the minimum for
 *     about 30 FPS at 1080p on low settings. That is the anchor.
 *   - The part scores (1.8 integrated graphics ... 10 the fastest cards) are a tier scale: one point is about 1.37x the
 *     frame rate for graphics cards (GTX 1650 to RTX 3060 is about 2.2x), so FPS = anchor x e^(0.315 x score difference).
 *   - The processor sets a ceiling: about 90 FPS with the recommended one, x e^(0.25 x score difference), the same on
 *     every preset. 1440p is about 0.7x and 4K about 0.45x of the 1080p frame rate; low about 1.7x and medium 1.3x of high.
 *   - RAM below the minimum: stutter, so 0.75x. Results are shown as a range (-15% to +15%), capped at 240 FPS.
 */

const ROC_GP_FPS_CHECKER = '/fps-checker/';

function rocGpFpsChecker(string $root, ?PDO $pdo, array $games, int $updated, string $headTop, string $bodyToMain, string $mainOpen, string $afterMain): void {
    require_once $root . '/api/v1/fps-lib.php';
    $n = count($games);
    $url = ROC_PUBLIC_URL . ROC_GP_FPS_CHECKER;
    $reps = rocFpsAll($pdo, $games);
    $crumbs = [['Home', '/'], ['FPS checker', ROC_GP_FPS_CHECKER]];
    $title = 'FPS Checker: How Many FPS Will You Get? (' . gmdate('Y') . ')';
    $desc = 'Estimate your FPS in ' . number_format($n) . ' PC games on low, medium and high settings from your graphics card, processor and RAM, with real FPS reports from players.';
    if (mb_strlen($desc) > 155) $desc = 'Estimate your FPS in PC games on low, medium and high settings from your graphics card, processor and RAM, with real FPS reports from players.';
    $faqs = [
        ['How does the FPS checker work?', 'It compares your graphics card, processor and RAM with the official minimum and recommended requirements of the game. Publishers usually set the recommended specs for about 60 FPS at 1080p on high settings and the minimum for about 30 FPS on low, so the checker works out from there how much faster or slower your parts are.'],
        ['Is the FPS number exact?', 'No. It is an estimate, shown as a range. Real frame rates change with the scene, patches, drivers, laptop power limits and upscaling such as DLSS or FSR. Where players have shared their FPS for the game, you see their numbers next to the estimate.'],
        ['Why does my processor lower the FPS?', 'When the processor is below what the game recommends, it cannot prepare frames fast enough for the graphics card, so the frame rate stops rising however strong the card is. The checker puts a ceiling on the estimate for your processor.'],
        ['How do I check my real FPS?', 'Turn on an FPS counter: in Steam it is under Settings, In Game; the NVIDIA app and AMD Software have their own overlays. Play a normal part of the game for a few minutes and read the average.'],
        ['Can I share my FPS?', 'Yes. Open the game on Run On Console, go to the FPS section and press Share your FPS. Reports are checked before they appear.'],
    ];
    $ld = [rocGpCrumbs($crumbs),
        ['@context' => 'https://schema.org', '@type' => 'WebApplication', 'name' => 'FPS checker (Run On Console)', 'url' => $url, 'description' => $desc,
         'applicationCategory' => 'UtilitiesApplication', 'operatingSystem' => 'Any (web browser)', 'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD'],
         'publisher' => ['@type' => 'Organization', 'name' => 'Run On Console', 'url' => ROC_PUBLIC_URL . '/']],
        ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) {
            return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]]; }, $faqs)]];
    $h = rocGpHead($title, $desc, $url, $ld, 'index, follow, max-image-preview:large', '', 'FPS checker on Run On Console');
    $h .= '<style>'
        . '.fc-game{position:relative}.fc-game input{width:100%}'
        . '.fc-sug{position:absolute;left:0;right:0;top:100%;z-index:30;margin:.25rem 0 0;padding:.25rem;list-style:none;background:#fff;border:1px solid #cbd5e1;border-radius:.75rem;box-shadow:0 12px 30px rgba(15,23,42,.15);max-height:18rem;overflow:auto}'
        . '.fc-sug button{display:block;width:100%;text-align:left;padding:.55rem .7rem;border:0;background:none;border-radius:.5rem;font:600 .9rem Inter,sans-serif;color:#0f172a;cursor:pointer}'
        . '.fc-sug button:hover,.fc-sug button:focus-visible{background:#ecfdf5;outline:none}.fc-sug small{color:#64748b;font-weight:500}'
        . '.fc-res{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.75rem;margin-top:.8rem}'
        . '.fc-box{border:1px solid #e2e8f0;border-radius:1rem;padding:1rem;text-align:center;background:#f8fafc}'
        . '.fc-box b{display:block;font:900 1.9rem/1.1 Outfit,Inter,sans-serif;color:#064e3b}.fc-box span{display:block;font-size:.8rem;color:#475569;margin-top:.25rem}'
        . '.fc-box.hi{background:#ecfdf5;border-color:#6ee7b7}.fc-box .q{display:inline-block;margin-top:.4rem;font-size:.72rem;font-weight:800;letter-spacing:.04em;padding:.15rem .5rem;border-radius:99px}'
        . '.fc-box .q{font-style:normal}.q.g{background:#d1fae5;color:#065f46}.q.o{background:#fef3c7;color:#92400e}.q.r{background:#fee2e2;color:#991b1b}'
        . '.fc-verdict{font:800 1.15rem Outfit,Inter,sans-serif;color:#064e3b;margin-top:.2rem}'
        . '.fc-rep{display:grid;gap:.6rem;margin-top:.7rem}'
        . '.fc-r{display:grid;grid-template-columns:4.5rem 1fr;gap:.8rem;align-items:center;border:1px solid #e2e8f0;border-radius:1rem;padding:.75rem .9rem;background:#fff}'
        . '.fc-r .f{font:900 1.5rem/1 Outfit,Inter,sans-serif;color:#047857;text-align:center}.fc-r .f small{display:block;font:700 .65rem Inter,sans-serif;color:#64748b;letter-spacing:.06em;margin-top:.2rem}'
        . '.fc-r a{font-weight:800;color:#0f172a;text-decoration:none}.fc-r a:hover{color:#047857;text-decoration:underline}.fc-r p{margin:.15rem 0 0;font-size:.82rem;color:#475569}'
        . '@media(max-width:560px){.fc-res{grid-template-columns:1fr}.fc-box b{font-size:1.6rem}}'
        . 'html.roc-dark .fc-box{background:#0f172a;border-color:#334155}html.roc-dark .fc-box.hi{background:#052e2b;border-color:#047857}html.roc-dark .fc-box b,html.roc-dark .fc-verdict{color:#a7f3d0}'
        . 'html.roc-dark .fc-box span,html.roc-dark .fc-r p{color:#cbd5e1}html.roc-dark .fc-r{background:#0f172a;border-color:#334155}html.roc-dark .fc-r a{color:#f1f5f9}'
        . 'html.roc-dark .fc-sug{background:#0f172a;border-color:#334155}html.roc-dark .fc-sug button{color:#f1f5f9}html.roc-dark .fc-sug button:hover{background:#064e3b}'
        . '</style>';

    // The 5 newest reports, drawn on the server so they are in the page for everyone.
    $recent = '';
    foreach (array_slice($reps, 0, 5) as $r) $recent .= rocFcReportRow($r);
    $repJson = array_map(function ($r) {
        return [$r['game']['slug'], $r['gpu'], $r['cpu'], $r['ram'], $r['res'], $r['preset'], $r['fps'], $r['up'] ? 1 : 0, $r['name'], gmdate('j M Y', $r['t'])];
    }, array_slice($reps, 0, 400));

    $ramOpt = implode('', array_map(function ($r) { return '<option value="' . $r . '"' . ($r === 16 ? ' selected' : '') . '>' . $r . ' GB</option>'; }, [4, 6, 8, 12, 16, 24, 32, 64]));
    $m  = $mainOpen . '<div class="max-w-5xl mx-auto py-6 space-y-6">' . rocGpCrumbHtml($crumbs);
    $m .= '<header class="gp-hero" style="--hero-img:url(/images/battlestation_pc.jpg)"><div><h1>FPS checker</h1>'
        . '<p>How many FPS will you get? Pick a game and your parts: the checker estimates your frame rate on low, medium and high settings from the game&rsquo;s official requirements, '
        . 'and shows what players with real PCs reported. ' . number_format($n) . ' PC games.</p></div></header>';
    $m .= '<section class="gp-card"><h2>Your game and PC</h2><div class="gp-check" style="margin-top:.6rem" id="fc-box">'
        . '<label class="fc-game">Game<input id="fc-q" type="search" autocomplete="off" placeholder="Type a game, for example Fortnite" aria-autocomplete="list" aria-controls="fc-sug"><ul class="fc-sug" id="fc-sug" role="listbox" hidden></ul></label>'
        . '<label>Graphics card<select data-k="gpu">' . rocPartsOptions('gpu', 'GeForce RTX 3060') . '</select></label>'
        . '<label>Processor<select data-k="cpu">' . rocPartsOptions('cpu', 'AMD Ryzen 5 5600') . '</select></label>'
        . '<label>Memory (RAM)<select data-k="ram">' . $ramOpt . '</select></label>'
        . '<label>Resolution<select data-k="res"><option value="1080">1080p (Full HD)</option><option value="1440">1440p (QHD)</option><option value="2160">4K (Ultra HD)</option></select></label>'
        . '</div><p class="gp-src" style="margin-top:.6rem">Your PC from the game pages and <a href="/what-games-can-my-pc-run/">Which games can my PC run?</a> is filled in when you saved one.</p></section>';
    $m .= '<section class="gp-card" aria-live="polite"><h2 id="fc-h">Estimated FPS</h2><div id="fc-out"><p class="gp-src">Loading the games…</p></div></section>';
    $m .= '<section class="gp-card"><h2 id="fc-ph">What players reported for this game</h2><div class="fc-rep" id="fc-pr"><p class="gp-src">Pick a game to see its reports.</p></div></section>';
    $m .= '<section class="gp-card"><h2>Recent FPS reports</h2><p class="gp-src">The 5 newest frame rates players shared on Run On Console, checked before they appear.</p>'
        . ($recent !== '' ? '<div class="fc-rep">' . $recent . '</div>' : '<p class="gp-src" style="margin-top:.6rem">No reports yet. Be the first: open a game and press Share your FPS.</p>')
        . '<div class="gp-btns" style="margin-top:.8rem"><a class="gp-btn s" href="' . rocFpsPagePath() . '">All FPS reports &rarr;</a></div></section>';
    $m .= rocAdUnit('list');
    $m .= '<section class="gp-card"><h2>How the estimate works</h2><p>Publishers usually set the <b>recommended</b> specs for about 60 FPS at 1080p on high settings and the <b>minimum</b> for about 30 FPS on low. '
        . 'The checker compares your graphics card and processor with those parts on our tier scale (the same one as the Can I run pages), where one step up is roughly a third more frames for a graphics card. '
        . 'Your processor sets a ceiling on the frame rate (about 90 FPS with the recommended one) that settings do not change. 1440p gives about 70% and 4K about 45% of the 1080p frame rate; low settings about 1.7 times and medium about 1.3 times the frames of high. '
        . 'The result is a range, not a measurement, and is capped at 240 FPS.</p></section>';
    $m .= '<section class="gp-card gp-faq"><h2>FPS checker: questions</h2>';
    foreach ($faqs as $i => $f) $m .= '<details' . ($i === 0 ? ' open' : '') . '><summary>' . rocH($f[0]) . '</summary><div class="a">' . rocH($f[1]) . '</div></details>';
    $m .= '</section>';
    $m .= '<p class="gp-src">More: <a href="/compatibility/">Can I run it checker</a> · <a href="' . ROC_GP_BOTTLENECK . '">Bottleneck calculator</a> · <a href="/what-games-can-my-pc-run/">Which games can my PC run?</a> · <a href="' . rocFpsPagePath() . '">FPS reports</a></p>';
    $m .= rocGpCardNav(ROC_GP_FPS_CHECKER) . '</div>';
    $m .= '<script type="application/json" id="fc-reps">' . str_replace('</', '<\/', (string)json_encode($repJson, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '</script>';
    $m .= <<<'JS'
<script>(function(){
var box=document.getElementById('fc-box'),q=document.getElementById('fc-q'),sug=document.getElementById('fc-sug'),out=document.getElementById('fc-out'),pr=document.getElementById('fc-pr'),ph=document.getElementById('fc-ph'),fh=document.getElementById('fc-h');
var R=[];try{R=JSON.parse(document.getElementById('fc-reps').textContent)||[]}catch(e){}
var D=null,G=null,list=[];
function sel(k){return box.querySelector('[data-k="'+k+'"]')}
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
function norm(s){return String(s).toLowerCase().replace(/[^a-z0-9]+/g,' ').trim()}
function r5(x){return Math.max(5,Math.round(x/5)*5)}
function est(g,h,res){var m=g[3],r=g[4],gp=h[0],cp=h[1],ram=h[2],base,gpuRef,cpuRef;
 if(r[0]>0){base=60;gpuRef=r[0];cpuRef=r[1]||m[1]}else if(m[0]>0){base=30/1.7;gpuRef=m[0];cpuRef=m[1]}else return null;
 var f=base*Math.exp(0.315*(gp-gpuRef))*(res>=2160?0.45:res>=1440?0.7:1);
 // The processor sets a ceiling that hardly moves with settings or resolution (the recommended one gives about 90 FPS).
 var cap=cpuRef>0&&cp>0?90*Math.exp(0.25*(cp-cpuRef)):240;
 var minRam=m[2]||0,rf=minRam&&ram<minRam?0.75:1;
 var o={low:f*1.7,med:f*1.3,high:f};Object.keys(o).forEach(function(k){o[k]=Math.min(240,cap,o[k])*rf});
 o.belowMin=(m[0]>0&&gp<m[0])||(m[1]>0&&cp<m[1])||(minRam&&ram<minRam);o.ramLow=minRam&&ram<minRam;return o}
function qual(f){return f>=60?['g','Smooth']:f>=30?['o','Playable']:['r','Choppy']}
function box3(label,f,hi){var a=r5(f*0.85),b=r5(f*1.15),c=qual(f);return '<div class="fc-box'+(hi?' hi':'')+'"><b>'+(a===b?a:a+'–'+b)+'</b><span>FPS on '+label+'</span><i class="q '+c[0]+'">'+c[1]+'</i></div>'}
function render(){if(!D)return;if(!G){out.innerHTML='<p class="gp-src">Type a game above to see your estimated FPS.</p>';return}
 var h=[D.gpu[sel('gpu').value]||0,D.cpu[sel('cpu').value]||0,+sel('ram').value],res=+sel('res').value,e=est(G,h,res),rl=res>=2160?'4K':res>=1440?'1440p':'1080p';
 fh.textContent='Estimated FPS in '+G[1];
 if(!e){out.innerHTML='<p class="gp-src">'+esc(G[1])+' has no official graphics card requirement, so the FPS cannot be estimated. <a href="/can-i-run/'+esc(G[0])+'/">See its requirements</a>.</p>';}
 else{var best=e.high>=60?'high':e.med>=60?'medium':e.low>=30?'low':'';if(e.low>=60&&e.med<60&&best==='low')best='low';
  var v=e.belowMin?'Your PC is below the minimum for '+G[1]+': expect trouble even on low settings.':best==='high'?'High settings at '+rl+' should run smoothly.':best==='medium'?'Medium settings at '+rl+' are the sweet spot.':best==='low'?(e.low>=60?'Low settings at '+rl+' run smoothly.':'Low settings at '+rl+' are playable.'):'Expect a low frame rate at '+rl+'; try a lower resolution.';
  out.innerHTML='<p class="fc-verdict">'+esc(v)+'</p><div class="fc-res">'+box3('low settings',e.low,best==='low')+box3('medium settings',e.med,best==='medium')+box3('high settings',e.high,best==='high')+'</div>'
  +(e.ramLow?'<p class="gp-src" style="margin-top:.6rem">Your RAM is below the minimum ('+G[3][2]+' GB): expect stutter.</p>':'')
  +'<p class="gp-src" style="margin-top:.6rem">Estimate at '+rl+' from the official requirements, not a measurement. <a href="/can-i-run/'+esc(G[0])+'/">'+esc(G[1])+' requirements</a></p>'}
 var mine=R.filter(function(x){return x[0]===G[0]}).slice(0,8);ph.textContent='What players reported for '+G[1];
 pr.innerHTML=mine.length?mine.map(row).join(''):'<p class="gp-src">No player has shared FPS for '+esc(G[1])+' yet. <a href="/can-i-run/'+esc(G[0])+'/#fps">Share yours</a>.</p>'}
function row(x){return '<div class="fc-r"><div class="f">'+x[6]+'<small>FPS</small></div><div><a href="/can-i-run/'+esc(x[0])+'/">'+esc((D&&D.n[x[0]])||x[0])+'</a><p>'+esc(x[1])+' · '+esc(x[2])+' · '+x[3]+' GB RAM</p><p>'+esc(x[4])+' · '+esc(x[5])+(x[7]?' · upscaling on':'')+' · '+esc(x[8]||'Player')+', '+esc(x[9])+'</p></div></div>'}
function choose(g){G=g;q.value=g[1];sug.hidden=true;q.setAttribute('aria-expanded','false');render();try{history.replaceState(null,'','?game='+encodeURIComponent(g[0]))}catch(e){}if(window.rocTrack)rocTrack('roc_fps_check',g[0],sel('gpu').value)}
function suggest(){var t=norm(q.value);if(!D||t.length<2){sug.hidden=true;return}
 var a=[],b=[];for(var i=0;i<list.length&&a.length<8;i++){var n=list[i][9];if(n.indexOf(t)===0)a.push(list[i]);else if(b.length<8&&n.indexOf(t)>-1)b.push(list[i])}
 var hits=a.concat(b).slice(0,8);if(!hits.length){sug.innerHTML='<li><button type="button" disabled>No game found</button></li>';sug.hidden=false;return}
 sug.innerHTML=hits.map(function(g,i){return '<li><button type="button" role="option" data-i="'+i+'">'+esc(g[1])+' <small>'+(g[2]||'')+'</small></button></li>'}).join('');
 sug._h=hits;sug.hidden=false;q.setAttribute('aria-expanded','true')}
q.addEventListener('input',suggest);
q.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();if(sug._h&&sug._h.length&&!sug.hidden)choose(sug._h[0])}else if(e.key==='ArrowDown'&&!sug.hidden){var f=sug.querySelector('button');if(f){e.preventDefault();f.focus()}}else if(e.key==='Escape'){sug.hidden=true}});
sug.addEventListener('click',function(e){var b=e.target.closest('button[data-i]');if(b)choose(sug._h[+b.getAttribute('data-i')])});
sug.addEventListener('keydown',function(e){var b=document.activeElement;if(e.key==='ArrowDown'&&b.parentNode.nextSibling){e.preventDefault();b.parentNode.nextSibling.firstChild.focus()}else if(e.key==='ArrowUp'){e.preventDefault();if(b.parentNode.previousSibling)b.parentNode.previousSibling.firstChild.focus();else q.focus()}else if(e.key==='Escape'){sug.hidden=true;q.focus()}});
document.addEventListener('click',function(e){if(!e.target.closest('.fc-game'))sug.hidden=true});
box.addEventListener('change',function(e){if(e.target!==q)render()});
function pick(s,name,score,refs){var o=[].filter.call(s.options,function(x){return x.value===name})[0];if(!o&&score){var best=null;[].forEach.call(s.options,function(x){var v=refs[x.value];if(v<=score&&(!best||v>refs[best.value]))best=x});o=best}if(o)s.value=o.value}
fetch('/what-games-can-my-pc-run/?data=1').then(function(r){return r.json()}).then(function(d){D=d;D.n={};var seen={};
 d.g.forEach(function(g){if(seen[g[0]])return;seen[g[0]]=1;D.n[g[0]]=g[1];list.push(g.slice(0,6).concat([0,0,0,norm(g[1])]))});
 var p=null;try{p=JSON.parse(localStorage.getItem('roc_pc')||'null')}catch(e){}
 if(p){pick(sel('gpu'),p.gpu,p.gs,D.gpu);pick(sel('cpu'),p.cpu,p.cs,D.cpu);if(p.ram)sel('ram').value=String(p.ram)}
 var want=(location.search.match(/[?&]game=([a-z0-9-]+)/)||[])[1]||'fortnite',g=list.filter(function(x){return x[0]===want})[0]||list[0];
 if(g){G=g;q.value=g[1]}render()}).catch(function(){out.innerHTML='<p class="gp-src">The games could not be loaded. Please refresh the page.</p>'});
})();</script>
JS;
    rocSendHtml($headTop . $h . $bodyToMain . $m . $afterMain, $updated);
}

/** One FPS report as a card row (server side; the page script draws the same rows). */
function rocFcReportRow(array $r): string {
    $g = $r['game'];
    return '<div class="fc-r"><div class="f">' . (int)$r['fps'] . '<small>FPS</small></div><div>'
        . '<a href="' . rocH(rocGpPath($g)) . '">' . rocH((string)$g['name']) . '</a>'
        . '<p>' . rocH($r['gpu']) . ' · ' . rocH($r['cpu']) . ' · ' . (int)$r['ram'] . ' GB RAM</p>'
        . '<p>' . rocH($r['res']) . ' · ' . rocH($r['preset']) . ($r['up'] ? ' · upscaling on' : '') . ' · ' . rocH($r['name'] !== '' ? $r['name'] : 'Player') . ', ' . gmdate('j M Y', (int)$r['t']) . '</p>'
        . '</div></div>';
}
