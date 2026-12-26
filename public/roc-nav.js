/*
 * Run On Console — blog and product navigation bridge (interim, until React reads them from the API).
 *
 * 1. On React pages: any navigation to /blogs/... or /products/... becomes a normal page load, so the
 *    visitor always gets the server-rendered page with the current CMS content instead
 *    of the copy that was baked into the React bundle.
 * 2. Header search box on every page (products, blogs and games, with typo-tolerant matching).
 * 3. On the server-rendered blog pages (<html data-roc-static>): small replacements for
 *    the React-only header controls — mobile menu, share button, AI button.
 */
/* ---------- Site events (Deploy 142) for GA4 through Google Tag Manager and for Microsoft Clarity.
   rocTrack('roc_search', 'gpu', 'products') pushes {event, roc_label, roc_value} to the dataLayer (one GTM
   trigger "Custom Event ^roc_" and one GA4 event tag send them all) and names the event in Clarity, so
   Clarity's funnels and recordings can be filtered by it. Both queues exist before GTM loads (Deploy 141). */
window.dataLayer = window.dataLayer || [];
window.clarity = window.clarity || function () { (window.clarity.q = window.clarity.q || []).push(arguments); };
window.rocTrack = function (name, label, value) {
  try {
    var o = { event: name, roc_label: String(label == null ? '' : label).slice(0, 100), roc_value: String(value == null ? '' : value).slice(0, 100) };
    window.dataLayer.push(o);
    window.clarity('event', name);
  } catch (e) {}
};

(function () {
  'use strict';

  function blogPath(href) {
    try {
      var u = new URL(href, location.href);
      // Blogs, news, products and gaming platforms are rendered by the server from the CMS database.
      return u.origin === location.origin && /^\/(blogs|news|products|category|categories|gaming-platforms)(\/|$)/.test(u.pathname) ? u : null;
    } catch (e) { return null; }
  }

  /* ---------- 1. full page loads for /blogs links (capture phase runs before React) */
  window.addEventListener('click', function (ev) {
    if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
    var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
    if (!a || (a.target && a.target !== '_self') || a.hasAttribute('download') || a.hasAttribute('data-roc-local')) return;   // data-roc-local: the page handles it (Load more)
    var u = blogPath(a.getAttribute('href'));
    if (!u) return;
    ev.preventDefault();
    ev.stopImmediatePropagation();
    location.assign(u.href);
  }, true);

  // Router navigations that do not come from a link (buttons, cards with onClick).
  ['pushState', 'replaceState'].forEach(function (name) {
    var original = history[name];
    if (typeof original !== 'function') return;
    history[name] = function (state, title, url) {
      if (url != null) {
        var u = blogPath(String(url));
        if (u && u.pathname + u.search !== location.pathname + location.search) {
          location.assign(u.href);
          return;
        }
      }
      return original.apply(this, arguments);
    };
  });

  /* ---------- SEO overrides from the CMS (title + description).
     The server already patched the page HTML; this keeps React from putting its
     built-in values back after it loads or when it navigates between pages. */
  (function () {
    var map = window.__ROC_SEO_MAP__ || {};
    function apply() {
      var o = map[location.pathname] || map[location.pathname.replace(/\/?$/, '/')];
      if (!o) return;
      if (o.title && document.title !== o.title) document.title = o.title;
      if (o.description) {
        var d = document.querySelector('meta[name="description"]');
        if (d && d.getAttribute('content') !== o.description) d.setAttribute('content', o.description);
      }
    }
    function watch() {
      apply();
      if (!window.MutationObserver || !document.head) return;
      new MutationObserver(apply).observe(document.head, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['content'] });
      window.addEventListener('popstate', apply);
    }
    try {
      fetch('/roc-seo-map.json', { cache: 'no-cache' }).then(function (r) { return r.ok ? r.json() : {}; })
        .then(function (m) { for (var k in m) if (!map[k]) map[k] = m[k]; apply(); }).catch(function () {});
    } catch (e) {}
    ['pushState', 'replaceState'].forEach(function (name) {
      var wrapped = history[name];
      history[name] = function () { var r = wrapped.apply(this, arguments); setTimeout(apply, 0); return r; };
    });
    if (document.readyState !== 'loading') watch(); else document.addEventListener('DOMContentLoaded', watch);
  })();

  /* ---------- Buy / affiliate link clicks -> CMS Live activity */
  (function () {
    var AFF = /(^|\.)(amazon\.[a-z.]+|amzn\.to|a\.co|daraz\.pk|bestbuy\.com|newegg\.com|walmart\.com|ebay\.[a-z.]+)$/i;
    function send(a) {
      try {
        var u = new URL(a.href, location.href);
        var sponsored = /sponsored/i.test(a.getAttribute('rel') || '');
        if (u.origin === location.origin || !(sponsored || AFF.test(u.hostname))) return;
        var label = (a.getAttribute('aria-label') || a.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 200);
        var card = a.closest('[class*="card"], article, section');
        var heading = card && card.querySelector('h2, h3, h4');
        if (heading && heading.textContent) label = heading.textContent.trim().slice(0, 160) + (label ? ' · ' + label : '');
        try { window.clarity('event', 'affiliate_click'); } catch (e) {}
        var body = JSON.stringify({ type: 'affiliate_click', url: u.href, label: label, page: location.pathname });
        if (navigator.sendBeacon) navigator.sendBeacon('/api/v1/track.php', new Blob([body], { type: 'application/json' }));
        else fetch('/api/v1/track.php', { method: 'POST', body: body, keepalive: true, headers: { 'Content-Type': 'application/json' } });
      } catch (e) {}
    }
    document.addEventListener('click', function (ev) { var a = ev.target && ev.target.closest && ev.target.closest('a[href]'); if (a) send(a); }, true);
    document.addEventListener('auxclick', function (ev) { var a = ev.target && ev.target.closest && ev.target.closest('a[href]'); if (a && ev.button === 1) send(a); }, true);
  })();

  /* ---------- Site settings from the CMS (/roc-site.json):
     - social profile links in the footer (cards marked data-roc-social="facebook" …;
       older pages are matched by their placeholder link, e.g. https://facebook.com)
     - Amazon affiliate tag, added to every Amazon link on the page */
  (function () {
    var cfg = null;
    function setVisible(a, on) {
      if (on) { a.removeAttribute('hidden'); a.classList.remove('hidden'); if (!a.classList.contains('flex') && a.getAttribute('data-roc-social')) a.classList.add('flex'); a.style.display = ''; }
      else { a.setAttribute('hidden', ''); a.style.display = 'none'; }
    }
    function applySocial() {
      if (!cfg || !cfg.social || !cfg.social.some(function (x) { return x.url; })) return;   // nothing saved yet: keep the built footer
      var foot = document.querySelector('footer');
      if (!foot) return;
      cfg.social.forEach(function (x) {
        var nodes = Array.prototype.slice.call(document.querySelectorAll('a[data-roc-social="' + x.platform + '"]'));
        // Boxes that only make sense with a link (e.g. the Discord card on the contact page).
        document.querySelectorAll('[data-roc-social-box="' + x.platform + '"]').forEach(function (b) { b.style.display = x.url ? '' : 'none'; });
        if (!nodes.length && x.match) {
          var re = new RegExp('^https?://(www\\.)?' + x.match.replace(/\./g, '\\.') + '/?$', 'i');
          foot.querySelectorAll('a[href]').forEach(function (a) {
            var orig = a.getAttribute('data-roc-orig') || a.getAttribute('href');
            if (re.test(orig)) { a.setAttribute('data-roc-orig', orig); nodes.push(a); }
          });
        }
        nodes.forEach(function (a) {
          if (x.url) {
            if (a.getAttribute('href') !== x.url) a.setAttribute('href', x.url);
            a.setAttribute('target', '_blank'); a.setAttribute('rel', 'noopener me');
            setVisible(a, true);
          } else {
            setVisible(a, false);
          }
        });
      });
    }
    function tagUrl(href) {
      try {
        var u = new URL(href, location.href);
        if (!/(^|\.)amazon\.[a-z.]+$/i.test(u.hostname)) return null;
        if (u.searchParams.get('tag') === cfg.amazon_tag) return null;
        u.searchParams.set('tag', cfg.amazon_tag);
        return u.href;
      } catch (e) { return null; }
    }
    function applyTag(root) {
      if (!cfg || !cfg.amazon_tag) return;
      (root || document).querySelectorAll('a[href*="amazon."]').forEach(function (a) {
        var t = tagUrl(a.getAttribute('href')); if (t) a.setAttribute('href', t);
      });
    }
    /* Daraz for Pakistan (CMS > Social profiles & Amazon tag): Amazon does not deliver to most of
       Pakistan, so visitors there (their clock is on Pakistan time) get a "Check on Daraz" button
       before each Amazon buy button: the product's own Daraz page when the CMS has one, else a Daraz
       search for it, through the affiliate link template when one is saved. ?country=pk / ?country=off
       tries it from anywhere (remembered in this browser). */
    function inPakistan() {
      try {
        var q = new URLSearchParams(location.search).get('country');
        if (q) localStorage.setItem('roc_country', q.toLowerCase());
        var f = localStorage.getItem('roc_country');
        if (f === 'pk') return true;
        if (f === 'off') return false;
      } catch (e) {}
      try { return /^Asia\/Karachi$/.test(Intl.DateTimeFormat().resolvedOptions().timeZone || ''); } catch (e) { return false; }
    }
    function productOf(a) {
      // The product page itself, or the product card the button sits in.
      var m = /^\/products\/([a-z0-9-]+)\/$/.exec(location.pathname);
      var el = a, link = null, box = null, name = '';
      // The smallest box around the button that links exactly one product (a card); stop at a box with several.
      for (var i = 0; i < 7; i++) {
        el = el.parentElement;
        if (!el || el === document.body) break;
        var seen = {}, n = 0, first = null;
        el.querySelectorAll('a[href^="/products/"]').forEach(function (x) {
          var s = (/^\/products\/([a-z0-9-]+)\/?$/.exec(x.getAttribute('href')) || [])[1];
          if (s && s !== 'category' && !seen[s]) { seen[s] = 1; n++; if (!first) first = x; }
        });
        if (n > 1) break;
        if (n === 1) { if (!link) link = first; box = el; if (el.querySelector('h2, h3, h4, .rp-title, a.t')) break; }   // up to the card's title
      }
      var slug = link ? (/^\/products\/([a-z0-9-]+)/.exec(link.getAttribute('href')) || [])[1] : (m ? m[1] : null);
      var h = box ? box.querySelector('h2, h3, h4, .rp-title, a.t') : document.querySelector('h1');
      name = h ? (h.textContent || '').trim() : '';
      if (!name && link) { var img = link.querySelector('img'); name = (img && img.getAttribute('alt')) || (link.textContent || '').trim(); }
      try { var k = new URL(a.href).searchParams.get('k'); if (!name && k) name = k; } catch (e) {}
      return { slug: slug, name: name.replace(/\s+/g, ' ').slice(0, 90) };
    }
    function applyDaraz() {
      var z = cfg && cfg.daraz;
      if (!z || !z.on || (z.who !== 'all' && !inPakistan())) return;
      document.querySelectorAll('a[href*="amazon."]:not([data-roc-dz])').forEach(function (a) {
        if (!/\/dp\/|\/gp\/product\/|\/s\?|amzn\.to|a\.co\//.test(a.href)) return;   // buy buttons only, not help pages
        a.setAttribute('data-roc-dz', '1');
        var p = productOf(a);
        if (!p.slug && !p.name) return;
        var url = (p.slug && z.links && z.links[p.slug]) || ('https://www.daraz.pk/catalog/?q=' + encodeURIComponent(p.name));
        if (z.template) url = z.template.replace('{url}', encodeURIComponent(url));
        var b = a.cloneNode(false);
        b.removeAttribute('data-roc-dz');
        b.setAttribute('data-roc-daraz', '1');
        b.setAttribute('href', url);
        b.setAttribute('target', '_blank');
        b.setAttribute('rel', 'sponsored nofollow noopener');
        b.style.background = '#f85606'; b.style.color = '#fff'; b.style.borderColor = '#f85606';
        var t = (a.textContent || '').trim();
        b.textContent = /amazon/i.test(t) ? t.replace(/amazon/i, 'Daraz') : 'Check on Daraz';
        b.setAttribute('aria-label', (p.name ? p.name + ': ' : '') + 'check on Daraz (Pakistan)');
        a.parentNode.insertBefore(b, a);
        if (a.parentNode && getComputedStyle(a.parentNode).display.indexOf('flex') < 0 && getComputedStyle(b).display === 'inline') b.style.marginRight = '8px';
      });
    }
    function apply() { applySocial(); applyTag(); applyDaraz(); }
    // A click can come before the page finished loading the settings: tag it right then.
    document.addEventListener('click', function (ev) {
      var a = ev.target && ev.target.closest ? ev.target.closest('a[href*="amazon."]') : null;
      if (a && cfg && cfg.amazon_tag) { var t = tagUrl(a.getAttribute('href')); if (t) a.setAttribute('href', t); }
    }, true);
    function start() {
      fetch('/roc-site.json', { cache: 'no-cache' }).then(function (r) { return r.ok ? r.json() : null; })
        .then(function (j) { cfg = j; apply(); setTimeout(apply, 1500); }).catch(function () {});
      if (window.MutationObserver) {
        var t = null;
        new MutationObserver(function () { clearTimeout(t); t = setTimeout(apply, 60); })
          .observe(document.body, { childList: true, subtree: true });
      }
    }
    if (document.readyState !== 'loading') start(); else document.addEventListener('DOMContentLoaded', start);
  })();

  /* ---------- Header search (every page): <form data-roc-search> with a scope select.
     Products, blogs, guides, news and platforms come live from the server, games from the website build.
     Matching forgives small typos ("logitec", "deathader"). Deploy 81: no "All" any more; Products is the
     default, then Blogs, Games, Guides, News and Platforms (the select is rewritten on every page). */
  (function () {
    var data = null, loading = null;
    // Deploy 220: no product pages any more; games are searched first.
    var PAGES = { blogs: '/blogs/', games: '/can-i-run/', guides: '/guides/', news: '/news/', platforms: '/gaming-platforms/' };
    var LABELS = { blogs: 'Blogs', games: 'Games & compatibility', guides: 'Guides', news: 'News', platforms: 'Gaming platforms' };
    var OPTIONS = '<option value="blogs">Blogs</option><option value="games">Games</option><option value="guides">Guides</option><option value="news">News</option><option value="platforms">Platforms</option>';
    function scopeOf(f) { var v = f['in'] ? f['in'].value : 'games'; return PAGES[v] ? v : 'games'; }
    /* Deploy 148 (owner, 2026-10-30): one search on every screen. The desktop header had no section list, so it only
       searched products ("Elden Ring" found nothing); the phone menu had one. Now every search looks in every section,
       shows the best of each under its heading, and Enter opens the section with the best match. */
    var ORDER = ['games', 'guides', 'blogs', 'news', 'platforms'];
    (function () {
      var st = document.createElement('style');
      st.textContent = 'form[data-roc-search] select[name="in"]{display:none!important}';
      (document.head || document.documentElement).appendChild(st);
    })();
    function best(q) {
      var words = norm(q).split(' ').filter(Boolean), out = [];
      if (!words.length || !data) return out;
      ORDER.forEach(function (s) {
        var top = 0;
        (data[s] || []).forEach(function (it) { var v = score(it, words); if (v > top) top = v; });
        if (top > 0) out.push({ s: s, top: top });
      });
      // Highest match first; a tie keeps the order above (products, then games ...).
      return out.sort(function (a, b) { return b.top - a.top || ORDER.indexOf(a.s) - ORDER.indexOf(b.s); });
    }
    function pageScope() {
      var p = location.pathname;
      return /^\/blogs\//.test(p) ? 'blogs' : /^\/guides\//.test(p) ? 'guides' : /^\/news\//.test(p) ? 'news'
        : /^\/(compatibility|can-i-run)\//.test(p) ? 'games' : /^\/gaming-platforms\//.test(p) ? 'platforms' : 'games';
    }
    function fixSelects() {
      document.querySelectorAll('form[data-roc-search] select[name="in"]').forEach(function (s) {
        if (s.getAttribute('data-roc-scopes') === '2') return;
        s.innerHTML = OPTIONS;
        s.value = pageScope();
        s.setAttribute('data-roc-scopes', '2');
      });
    }
    fixSelects();
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fixSelects);
    window.addEventListener('load', fixSelects);
    if (window.MutationObserver) new MutationObserver(function () { if (document.querySelector('form[data-roc-search] select[name="in"]:not([data-roc-scopes="2"])')) fixSelects(); })
      .observe(document.documentElement, { childList: true, subtree: true });

    function load() {
      if (data) return Promise.resolve(data);
      if (loading) return loading;
      function get(u) { return fetch(u, { cache: 'no-cache' }).then(function (r) { return r.ok ? r.json() : []; }).catch(function () { return []; }); }
      // Games: every "Can I run" page (/can-i-run/?json=1, Deploy 89); the old checker list only when that is not there.
      loading = Promise.all([Promise.resolve([]), get('/blogs/?json=1'), get('/can-i-run/?json=1').then(function (x) { return Array.isArray(x) && x.length ? x : get('/roc-games.json'); }), get('/gaming-platforms/?json=1')]).then(function (r) {
        // /blogs/?json=1 has every post: blogs, guides and news (their address says which).
        var posts = r[1] || [], kind = function (k) { return posts.filter(function (p) { return String(p.u || '').indexOf('/' + k + '/') === 0; }); };
        data = { blogs: kind('blogs'), guides: kind('guides'), news: kind('news'), games: r[2] || [], platforms: Array.isArray(r[3]) ? r[3] : [] };
        return data;
      });
      return loading;
    }

    // Words people type that the catalog spells differently.
    var SYNONYMS = { mouse: ['mice'], mice: ['mouse'], headset: ['headsets', 'audio'], headphone: ['headset', 'audio'], headphones: ['headset', 'audio'],
      earbuds: ['buds'], gpu: ['graphics', 'rtx', 'radeon'], graphics: ['gpu'], videocard: ['graphics'], monitor: ['monitors', 'display'],
      display: ['monitor'], screen: ['monitor'], speaker: ['speakers', 'soundbar'], mic: ['microphone', 'wave', 'quadcast', 'seiren'] };
    function norm(t) { return String(t || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim(); }
    function lev(a, b, max) {
      if (Math.abs(a.length - b.length) > max) return max + 1;
      var prev = [], cur, i, j;
      for (j = 0; j <= b.length; j++) prev[j] = j;
      for (i = 1; i <= a.length; i++) {
        cur = [i];
        for (j = 1; j <= b.length; j++) cur[j] = Math.min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
        prev = cur;
      }
      return prev[b.length];
    }
    /** 0 = no match; higher = better. Every query word must match (exactly, as a prefix, or one or two letters off). */
    function score(item, words) {
      var title = norm(item.t), hay = title + ' ' + norm((item.b || '') + ' ' + (item.c || '') + ' ' + (item.g || '') + ' ' + (item.e || ''));
      var hayWords = hay.split(' '), total = 0;
      for (var i = 0; i < words.length; i++) {
        var w = words[i], alts = [w].concat(SYNONYMS[w] || []);
        if (alts.some(function (a) { return title.indexOf(a) !== -1; })) { total += 3; continue; }
        if (alts.some(function (a) { return hay.indexOf(a) !== -1; })) { total += 2; continue; }
        if (w.length < 4) return 0;
        var hit = false;
        for (var k = 0; k < hayWords.length && !hit; k++) {
          // Two letters off for long words, and (Deploy 178) for 4+ letter words that start right ("taken" ~ "tekken").
          var max = w.length >= 7 || (w.length >= 4 && hayWords[k].charAt(0) === w.charAt(0)) ? 2 : 1;
          // Whole word, or its start ("superlite" ~ "superligh|t").
          if (lev(w, hayWords[k], max) <= max || lev(w, hayWords[k].slice(0, w.length), max) <= max) hit = true;
        }
        if (!hit) return 0;
        total += 1;
      }
      if (title.indexOf(words.join(' ')) === 0) total += 2;
      return total;
    }
    function find(scope, q, limit) {
      var words = norm(q).split(' ').filter(Boolean);
      if (!words.length || !data) return [];
      return (data[scope] || []).map(function (it) { return { it: it, s: score(it, words) }; })
        .filter(function (x) { return x.s > 0; })
        .sort(function (a, b) { return b.s - a.s; })
        .slice(0, limit).map(function (x) { return x.it; });
    }
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

    function css() {
      if (document.getElementById('roc-search-css')) return;
      var st = document.createElement('style');
      st.id = 'roc-search-css';
      st.textContent = '.roc-sr{position:absolute;right:0;top:calc(100% + 8px);width:min(380px,calc(100vw - 24px));max-height:420px;overflow-y:auto;background:#fff;border:2px solid #34d399;border-radius:18px;padding:8px;box-shadow:0 20px 50px -12px rgba(15,23,42,.35);z-index:100000;font-family:Inter,system-ui,sans-serif}' +
        '.roc-sr h6{margin:6px 8px 4px;font:800 10px Outfit,Inter,sans-serif;letter-spacing:.06em;text-transform:uppercase;color:#047857}' +
        '.roc-sr a{display:block;padding:7px 10px;border-radius:10px;text-decoration:none;color:#0f172a}' +
        '.roc-sr a:hover,.roc-sr a.on{background:#ecfdf5}' +
        '.roc-sr a b{display:block;font-size:12.5px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}' +
        '.roc-sr a small{display:block;font-size:11px;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}' +
        '.roc-sr .all{margin-top:4px;text-align:center;font-size:12px;font-weight:800;color:#fff;background:#059669}' +
        '.roc-sr .all:hover{background:#047857}' +
        '.roc-sr p{margin:12px;font-size:12px;color:#64748b;text-align:center}';
      document.head.appendChild(st);
    }

    function targetUrl(scope, q) {
      if (!PAGES[scope]) scope = 'games';
      // Guides and platforms have no search page: the list itself. Games: the A to Z list, filtered by q.
      return PAGES[scope] + (q && scope !== 'guides' && scope !== 'platforms' ? '?q=' + encodeURIComponent(q) : '');
    }

    function render(form) {
      var q = form.q.value.trim(), scope = scopeOf(form);
      var box = form.querySelector('.roc-sr');
      if (!q) { if (box) box.remove(); return; }
      css();
      if (!box) { box = document.createElement('div'); box.className = 'roc-sr'; box.setAttribute('role', 'listbox'); form.appendChild(box); }
      if (!data) { box.innerHTML = '<p>Searching…</p>'; return; }
      var ranked = best(q), scopes = ranked.map(function (x) { return x.s; }), html = '', any = false;
      if (ranked.length) scope = ranked[0].s;
      scopes.forEach(function (s) {
        var list = find(s, q, ranked.length > 1 ? 4 : 10);
        if (!list.length) return;
        any = true;
        html += '<h6>' + LABELS[s] + '</h6>' + list.map(function (it) {
          var sub = s === 'products' ? [it.b, it.c].filter(Boolean).join(' · ') : s === 'games' ? (it.g ? it.g + ' · check if it runs' : 'Check if it runs') : (it.c || it.e || '');
          return '<a href="' + esc(it.u) + '"><b>' + esc(it.t) + '</b>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</a>';
        }).join('');
      });
      box.innerHTML = any ? html + '<a class="all" href="' + esc(targetUrl(scope, q)) + '">See all results for “' + esc(q) + '”</a>'
        : '<p>Nothing found for “' + esc(q) + '”.</p>';
    }

    function formOf(el) { return el && el.closest ? el.closest('form[data-roc-search]') : null; }
    // Only the text box: focusing a result link must not rebuild the list, or the click on it is lost.
    document.addEventListener('focusin', function (e) { var f = formOf(e.target); if (f && e.target.name === 'q') load().then(function () { render(f); }); });
    document.addEventListener('input', function (e) { var f = formOf(e.target); if (f) { render(f); load().then(function () { render(f); }); } });
    document.addEventListener('change', function (e) { var f = formOf(e.target); if (f && e.target.name === 'in') { render(f); if (f.q.value.trim()) f.q.focus(); } });
    document.addEventListener('submit', function (e) {
      var f = formOf(e.target);
      if (!f) return;
      e.preventDefault();
      e.stopPropagation();
      var q = f.q.value.trim();
      load().then(function () {
        var r = best(q), scope = r.length ? r[0].s : pageScope();
        if (q) window.rocTrack('roc_search', q, scope);
        location.assign(targetUrl(scope, q));
      });
    }, true);
    document.addEventListener('keydown', function (e) {
      var f = formOf(e.target);
      if (!f) return;
      var box = f.querySelector('.roc-sr');
      if (e.key === 'Escape' && box) { box.remove(); return; }
      if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && box) {
        var links = Array.prototype.slice.call(box.querySelectorAll('a')), i = links.indexOf(document.activeElement);
        e.preventDefault();
        var next = links[e.key === 'ArrowDown' ? Math.min(links.length - 1, i + 1) : i - 1];
        if (next) next.focus(); else f.q.focus();
      }
    });
    document.addEventListener('click', function (e) {
      document.querySelectorAll('form[data-roc-search] .roc-sr').forEach(function (box) {
        if (!box.parentNode.contains(e.target)) box.remove();
      });
    });
    // Keep the words in the box on the results page.
    function fill() {
      var p = new URLSearchParams(location.search), q = p.get('q');
      if (!q) return;
      fixSelects();
      var scope = pageScope();
      document.querySelectorAll('form[data-roc-search]').forEach(function (f) { if (!f.q.value) f.q.value = q; if (f['in']) f['in'].value = scope; });
    }
    if (document.readyState !== 'loading') setTimeout(fill, 0); else document.addEventListener('DOMContentLoaded', fill);
  })();

  /* ---------- 2. server-rendered pages only */
  if (!document.documentElement.hasAttribute('data-roc-static')) return;

  function ready(fn) {
    if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn);
  }

  ready(function () {
    var header = document.querySelector('header');

    // Mobile menu: rebuild from the desktop nav links.
    var toggle = document.querySelector('button[aria-label="Toggle mobile navigation menu"]');
    if (toggle && header) {
      var panel = null;
      toggle.setAttribute('aria-expanded', 'false');
      toggle.addEventListener('click', function () {
        if (!panel) {
          panel = document.createElement('nav');
          panel.setAttribute('aria-label', 'Mobile');
          panel.style.cssText = 'display:none;background:#fff;border-top:1px solid #e2e8f0;padding:10px 16px 16px;box-shadow:0 12px 24px rgba(15,23,42,.08)';
          var seen = {};
          header.querySelectorAll('nav a[href]').forEach(function (a) {
            var label = (a.textContent || '').trim();
            if (!label || seen[label]) return;
            seen[label] = 1;
            var l = document.createElement('a');
            l.href = a.href;
            l.textContent = label;
            l.style.cssText = 'display:block;padding:10px 12px;border-radius:12px;font:800 13px Outfit,Inter,sans-serif;color:#0f172a;text-decoration:none;letter-spacing:.02em';
            panel.appendChild(l);
          });
          var s = document.createElement('form');
          s.action = '/can-i-run/';
          s.setAttribute('data-roc-search', '');
          s.setAttribute('role', 'search');
          s.style.cssText = 'margin-top:8px;position:relative;display:flex;gap:6px';
          s.innerHTML = '<input name="q" type="search" placeholder="Search games, guides, blogs..." aria-label="Search" ' +
            'style="flex:1;min-width:0;box-sizing:border-box;padding:10px 12px;border:1px solid #cbd5e1;border-radius:12px;font-size:14px">';
          panel.appendChild(s);
          header.appendChild(panel);
        }
        var open = panel.style.display === 'none';
        panel.style.display = open ? 'block' : 'none';
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    }

    // Share button.
    document.querySelectorAll('[data-roc-share]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var data = { title: document.title, url: location.href.split('#')[0] };
        window.rocTrack('roc_share', navigator.share ? 'share sheet' : 'copy link', location.pathname);
        if (navigator.share) { navigator.share(data).catch(function () {}); return; }
        var done = function () {
          var label = btn.querySelector('span');
          if (!label) return;
          var old = label.textContent;
          label.textContent = 'Link copied';
          setTimeout(function () { label.textContent = old; }, 1800);
        };
        if (navigator.clipboard) navigator.clipboard.writeText(data.url).then(done, function () {});
      });
    });

  });
})();

/* Amazon product pictures (SiteStripe links) can be blocked by ad blockers or come back
   blank: show the site's own picture instead. The fallback is in the link after "#fb="
   (or the data-fb attribute); without one, the picture is hidden. Pictures that failed
   before this script ran are found by the scan below. */
(function () {
  var AMZ = /amazon-adsystem\.com|media-amazon\.com/;
  function swap(img) {
    if (!img || img.getAttribute('data-roc-fb-done')) return;
    var src = img.getAttribute('src') || '';
    if (!AMZ.test(src)) return;
    img.setAttribute('data-roc-fb-done', '1');
    var m = src.match(/#fb=([^#]+)$/), fb = img.getAttribute('data-fb') || (m ? decodeURIComponent(m[1]) : '');
    if (fb) { img.removeAttribute('srcset'); img.src = fb; img.style.objectFit = 'cover'; img.style.padding = '0'; }
    else img.style.visibility = 'hidden';
  }
  function bad(img) { return img.complete && img.naturalWidth <= 2; }
  window.addEventListener('error', function (e) { if (e.target && e.target.tagName === 'IMG') swap(e.target); }, true);
  window.addEventListener('load', function (e) { var t = e.target; if (t && t.tagName === 'IMG' && AMZ.test(t.src) && bad(t)) swap(t); }, true);
  function scan() { [].forEach.call(document.querySelectorAll('img'), function (i) { if (AMZ.test(i.getAttribute('src') || '') && bad(i)) swap(i); }); }
  scan();
  document.addEventListener('DOMContentLoaded', scan);
  window.addEventListener('load', function () { scan(); setTimeout(scan, 1500); });
  if (window.MutationObserver) new MutationObserver(function () { setTimeout(scan, 300); }).observe(document.documentElement, { childList: true, subtree: true });
})();

/* ROC, the site assistant: the chat box on every page (roc-chat.js, answers from /api/v1/agent.php). */
(function () {
  if (window.__rocChat || /^\/cms\//.test(location.pathname)) return;
  var s = document.createElement('script');
  s.src = '/roc-chat.js?v=142';
  s.defer = true;
  (document.head || document.documentElement).appendChild(s);
})();

/* Clicks on the internal link boxes (Deploy 142): Keep reading under posts, the gear strips and boxes. */
document.addEventListener('click', function (e) {
  var a = e.target && e.target.closest ? e.target.closest('a[href^="/"]') : null;
  if (!a) return;
  var box = a.closest('[aria-label="Keep reading"], [aria-label="Previous and next"], .lb-box');
  if (box) window.rocTrack('roc_related_click', a.getAttribute('href'), location.pathname);
}, true);

/* The contact form above the footer (data-roc-contact-form): sent to /api/v1/messages.php, the same as the
   Contact page, so it lands in CMS > Messages and is emailed to contact@runonconsole.com. Works on every
   page (the PHP pages have no React). */
document.addEventListener('submit', function (e) {
  var f = e.target;
  if (!f || !f.hasAttribute || !f.hasAttribute('data-roc-contact-form')) return;
  e.preventDefault();
  var note = f.querySelector('[data-roc-contact-note]'), btn = f.querySelector('button[type=submit]');
  var val = function (n) { var el = f.elements[n]; return el ? String(el.value || '').trim() : ''; };
  var say = function (t, ok) { if (note) { note.textContent = t; note.style.color = ok ? '#047857' : '#b91c1c'; } };
  if (!val('name') || !val('message')) return say('Please fill in your name and message.');
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val('email'))) return say('Please enter a valid email address.');
  if (f.elements.agree && !f.elements.agree.checked) return say('Please tick the box to agree to the Terms and Privacy Policy.');
  if (btn) { btn.disabled = true; btn.textContent = 'Sending...'; }
  fetch('/api/v1/messages.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin',
    body: JSON.stringify({ kind: 'contact', name: val('name'), email: val('email'), subject: val('subject'), message: val('message'),
                           website: val('website'), meta: { page: location.pathname, form: 'footer' } }) })
    .then(function (r) { return r.json().catch(function () { return {}; }); })
    .then(function (d) {
      if (d && d.success) { window.rocTrack('roc_contact', 'footer form', location.pathname); f.reset(); say('Thank you! Your message was sent' + (d.reference ? ' (' + d.reference + ')' : '') + '. We usually reply within 2 working days.', true); }
      else say((d && d.error) || 'Your message could not be sent. Please email contact@runonconsole.com.');
    })
    .catch(function () { say('No connection. Please try again or email contact@runonconsole.com.'); })
    .then(function () { if (btn) { btn.disabled = false; btn.textContent = 'Send message'; } });
});

/* ---------- Wishlist (Deploy 70): a "Save" button on product pages (/products/{slug}/) and game pages
   (/can-i-run/{slug}/). Signed-in members save them (api/v1/member.php); the list is in Profile > Wishlist.
   Visitors who are not signed in go to the sign-in page and come back here. */
(function () {
  var state = null, busy = false;
  function item() {
    var m = /^\/products\/([a-z0-9-]+)\/$/.exec(location.pathname);
    if (m && m[1] !== 'category') return { type: 'product', key: m[1] };
    m = /^\/can-i-run\/([a-z0-9-]+)\/$/.exec(location.pathname);
    return m ? { type: 'game', key: m[1] } : null;
  }
  function load(cb) {
    if (state) return cb();
    fetch('/api/v1/member.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .then(function (d) { state = d && d.success ? d : { signed_in: false, keys: [] }; cb(); })
      .catch(function () { state = { signed_in: false, keys: [] }; cb(); });
  }
  function paint(b, it) {
    var on = state.keys.indexOf(it.type + ':' + it.key) > -1;
    b.innerHTML = (on ? '♥ Saved' : '♡ Save') + '<span class="roc-wl-s">' + (on ? ' · in your wishlist' : ' to wishlist') + '</span>';
    b.setAttribute('aria-pressed', on ? 'true' : 'false');
    b.style.background = on ? '#fff1f2' : '#fff'; b.style.borderColor = on ? '#fda4af' : '#cbd5e1'; b.style.color = on ? '#be123c' : '#334155';
  }
  function add() {
    return;   // Deploy 244 (owner): the site has no accounts any more, so no wishlist.
    var it = item();
    if (!it || document.querySelector('[data-roc-wl-on]')) return;
    // Deploy 195: game and product pages now have the button in their HTML (no layout jump); use it when it is there.
    var b = document.querySelector('[data-roc-wl]');
    if (!b) {
      var h1 = document.querySelector('main h1') || document.querySelector('h1');
      if (!h1) return;
      b = document.createElement('button');
      b.type = 'button'; b.setAttribute('data-roc-wl', '1');
      b.style.cssText = 'display:inline-flex;align-items:center;gap:4px;margin-top:10px;padding:7px 14px;border:1px solid #cbd5e1;border-radius:999px;font:700 13px Inter,Arial,sans-serif;cursor:pointer;background:#fff;color:#334155';
      h1.insertAdjacentElement('afterend', b);
      b.innerHTML = '♡ Save<span class="roc-wl-s"> to wishlist</span>';
    }
    b.setAttribute('data-roc-wl-on', '1');
    load(function () { paint(b, it); });
    b.addEventListener('click', function () {
      if (!state || busy) return;
      if (!state.signed_in) { location.href = '/auth/login/?return=' + encodeURIComponent(location.pathname); return; }
      busy = true;
      fetch('/api/v1/member.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'toggle', type: it.type, key: it.key }) })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d && d.success) {
            var k = it.type + ':' + it.key, i = state.keys.indexOf(k);
            if (d.saved && i < 0) state.keys.push(k); if (!d.saved && i > -1) state.keys.splice(i, 1);
            paint(b, it);
            if (d.saved && !document.querySelector('[data-roc-wl-tip]')) {
              var t = document.createElement('a'); t.setAttribute('data-roc-wl-tip', '1'); t.href = '/profile/?tab=wishlist';
              t.textContent = 'See your wishlist →'; t.style.cssText = 'margin-left:10px;font:700 13px Inter,Arial,sans-serif;color:#047857;text-decoration:underline';
              b.insertAdjacentElement('afterend', t);
            }
          } else if (d && d.login) location.href = '/auth/login/?return=' + encodeURIComponent(location.pathname);
        })
        .catch(function () {})
        .then(function () { busy = false; });
    });
  }
  function start() {
    add();
    if (window.MutationObserver) { var t = null; new MutationObserver(function () { clearTimeout(t); t = setTimeout(add, 200); }).observe(document.body, { childList: true, subtree: true }); }
  }
  if (document.readyState !== 'loading') start(); else document.addEventListener('DOMContentLoaded', start);
})();

/* ---------- Green light under the pointer on every white card or box (Deploy 71; owner: the whole site).
   The same effect as the React cards (.roc-spot in the site CSS: a soft green circle follows the pointer
   behind the content). Here it is added to any white, rounded box the pointer is over, on every page
   (also the server-drawn ones: game pages, blogs, products). Menus, forms and the chat are left alone. */
(function () {
  if (!window.matchMedia || window.matchMedia('(hover: none)').matches || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var SKIP = 'header, nav, form, input, textarea, select, button, .roc-dd-panel, #roc-chat, .veil, [data-roc-region="header-nav"]';
  var cache = typeof WeakMap === 'function' ? new WeakMap() : null;
  function ok(el) {
    if (cache && cache.has(el)) return cache.get(el);
    var cs = getComputedStyle(el), r = el.getBoundingClientRect(), yes = false;
    var white = /^rgba?\((25[0-5]|24\d), (25[0-5]|24\d), (25[0-5]|24\d)(, (1|0\.[89]\d*))?\)$/.test(cs.backgroundColor);
    if (white && parseFloat(cs.borderTopLeftRadius) >= 6 && (cs.position === 'static' || cs.position === 'relative')
        && r.width >= 120 && r.height >= 60 && r.width < window.innerWidth * 0.98 && !el.closest(SKIP)) yes = true;
    if (cache) cache.set(el, yes);
    return yes;
  }
  // A brighter light (owner, 2026-10-16): the same rule as src/index.css, also for pages built with an older stylesheet.
  var st = document.createElement('style');
  st.textContent = '.roc-spot::before{background:radial-gradient(340px circle at var(--mx,50%) var(--my,50%),rgba(16,185,129,.40),rgba(52,211,153,.12) 45%,transparent 70%)!important}';
  (document.head || document.documentElement).appendChild(st);
  var raf = 0, ev = null;
  document.addEventListener('pointermove', function (e) {
    ev = e;
    if (raf) return;
    raf = requestAnimationFrame(function () {
      raf = 0;
      var el = ev.target && ev.target.nodeType === 1 ? ev.target : null;
      for (var i = 0; el && i < 8 && el !== document.body; i++, el = el.parentElement) {
        if (el.classList.contains('roc-spot') || ok(el)) {
          if (!el.classList.contains('roc-spot')) el.classList.add('roc-spot');
          var r = el.getBoundingClientRect();
          el.style.setProperty('--mx', (ev.clientX - r.left) + 'px');
          el.style.setProperty('--my', (ev.clientY - r.top) + 'px');
          return;
        }
      }
    });
  }, { passive: true });
})();

/* ---------- Visits from social media (Deploy 74): once per visit, the platform (from utm_source on a
   utm_medium=social link, or from the site the visitor came from) and the landing page are counted by
   api/v1/social-visit.php. Nothing about the person is sent. CMS > Social posts > Social traffic. */
(function () {
  try { if (sessionStorage.getItem('roc_soc')) return; } catch (e) { return; }
  var q = new URLSearchParams(location.search), src = '';
  var map = { facebook: 'facebook', fb: 'facebook', instagram: 'instagram', ig: 'instagram', x: 'x', twitter: 'x', linkedin: 'linkedin', pinterest: 'pinterest',
              tiktok: 'tiktok', youtube: 'youtube', reddit: 'reddit', quora: 'quora', whatsapp: 'whatsapp', feed: 'feed' };
  if ((q.get('utm_medium') || '').toLowerCase() === 'social') src = map[(q.get('utm_source') || '').toLowerCase()] || 'other';
  if (!src && document.referrer) {
    var h = '';
    try { h = new URL(document.referrer).hostname.replace(/^www\.|^m\.|^l\.|^lm\./, ''); } catch (e) {}
    var hosts = [[/(^|\.)facebook\.com$|(^|\.)fb\.com$/, 'facebook'], [/(^|\.)instagram\.com$/, 'instagram'], [/^t\.co$|(^|\.)x\.com$|(^|\.)twitter\.com$/, 'x'],
                 [/(^|\.)linkedin\.com$|^lnkd\.in$/, 'linkedin'], [/(^|\.)pinterest\./, 'pinterest'], [/(^|\.)tiktok\.com$/, 'tiktok'],
                 [/(^|\.)youtube\.com$|^youtu\.be$/, 'youtube'], [/(^|\.)reddit\.com$/, 'reddit'], [/(^|\.)quora\.com$/, 'quora'], [/whatsapp\.com$/, 'whatsapp']];
    for (var i = 0; i < hosts.length; i++) if (hosts[i][0].test(h)) { src = hosts[i][1]; break; }
  }
  if (!src) return;
  try { sessionStorage.setItem('roc_soc', src); } catch (e) {}
  var body = JSON.stringify({ src: src, path: location.pathname.slice(0, 190) });
  if (navigator.sendBeacon) navigator.sendBeacon('/api/v1/social-visit.php', new Blob([body], { type: 'application/json' }));
  else fetch('/api/v1/social-visit.php', { method: 'POST', body: body, keepalive: true, headers: { 'Content-Type': 'application/json' } });
})();

/* Day / night theme: the sun/moon button in the header ([data-roc-theme], Header.jsx). The choice is saved in
   localStorage "roc-theme" and put on <html> as .roc-dark before the page paints (inline script in index.html);
   the colours are in /roc-theme.css (scripts/gen-roc-theme.py). Works on React and server-rendered pages. */
(function () {
  var root = document.documentElement;
  function isDark() { return root.classList.contains('roc-dark'); }
  function label() {
    document.querySelectorAll('[data-roc-theme]').forEach(function (b) {
      b.setAttribute('aria-label', isDark() ? 'Switch to day mode' : 'Switch to night mode');
      b.setAttribute('aria-pressed', isDark() ? 'true' : 'false');
    });
    var m = document.querySelector('meta[name="theme-color"]');
    if (m) m.setAttribute('content', isDark() ? '#020617' : '#064E3B');
  }
  function set(dark, animate) {
    if (animate) { root.classList.add('roc-theme-anim'); setTimeout(function () { root.classList.remove('roc-theme-anim'); }, 450); }
    root.classList.toggle('roc-dark', dark);
    try { localStorage.setItem('roc-theme', dark ? 'dark' : 'light'); } catch (e) {}
    label();
  }
  document.addEventListener('click', function (ev) {
    var b = ev.target && ev.target.closest && ev.target.closest('[data-roc-theme]');
    if (!b) return;
    ev.preventDefault();
    set(!isDark(), true);
  });
  // Another tab changed it: follow.
  window.addEventListener('storage', function (ev) { if (ev.key === 'roc-theme') { root.classList.toggle('roc-dark', ev.newValue === 'dark'); label(); } });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', label); else label();
  if (window.MutationObserver) new MutationObserver(function () { var b = document.querySelector('[data-roc-theme]:not([aria-pressed])'); if (b) label(); })
    .observe(document.documentElement, { childList: true, subtree: true });
})();

/* Deploy 190 (speed): the footer map loads only when the visitor asks for it (it was ~1 s on every page). */
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('[data-roc-map-show]') : null;
    if (!b) return;
    var box = b.closest('[data-roc-map]');
    if (!box) return;
    var f = document.createElement('iframe');
    f.title = 'Run On Console location on Google Maps';
    f.src = box.getAttribute('data-roc-map');
    f.loading = 'lazy';
    f.referrerPolicy = 'no-referrer-when-downgrade';
    f.style.cssText = 'border:0;width:100%;height:100%;min-height:18rem;border-radius:1.5rem;display:block';
    box.innerHTML = '';
    box.style.padding = '0';
    box.appendChild(f);
  });
})();

/* Deploy 215 (owner): "Tools & products" under FOLLOW US in the footer: the owner's other sites with their logos.
   Added after the page has loaded, so React has finished with the footer; put back if it redraws. */
(function () {
  var SITES = [
    ['ROC SEO', 'https://getrocseo.com/', 'roc-seo.svg', 'Free SEO audit and AI citation checker'],
    ['ROC Toolz', 'https://roctoolz.com/', 'roc-toolz.png', 'Free online tools for images, PDFs and files'],
    ['Omar Abobakar', 'https://omarabobakar.com/', 'omar-abobakar-mark.svg', 'SEO expert, founder of Run On Console'],
    ['Sheikh Farmhouse', 'https://sheikhfarmhouse.com/', 'sheikh-farmhouse.webp', 'Private farmhouse on rent in Lahore', 'nofollow']
  ];
  function add() {
    var a = document.querySelector('footer a[data-roc-social]'), col = a && a.parentNode && a.parentNode.parentNode;
    if (!col || col.querySelector('[data-roc-brands]')) return;
    var box = document.createElement('div');
    box.setAttribute('data-roc-brands', '');
    box.style.paddingTop = '1rem';
    box.innerHTML = '<p class="m-0 tracking-tight font-display font-extrabold text-xs text-emerald-300 uppercase tracking-wider">Tools &amp; products</p>' +
      '<div class="grid grid-cols-4 gap-3 max-w-[13rem]" style="margin-top:.75rem">' + SITES.map(function (s) {
        var full = s[2].indexOf('-mark.') > 0, px = full ? 44 : 28;   // a mark with its own background fills the circle
        return '<a href="' + s[1] + '" target="_blank" rel="noopener' + (s[4] ? ' ' + s[4] : '') + '" title="' + s[0] + ': ' + s[3] + '" aria-label="' + s[0] + ': ' + s[3] + '" class="w-11 h-11 rounded-full bg-white border border-emerald-400/40 flex items-center justify-center shadow-md hover:scale-110 transition-transform no-underline" style="overflow:hidden">' +
          '<img src="/images/brands/' + s[2] + '" alt="' + s[0] + '" width="' + px + '" height="' + px + '" loading="lazy" style="width:' + px + 'px;height:' + px + 'px;max-width:none;flex:none;object-fit:contain"></a>';
      }).join('') + '</div>';
    col.appendChild(box);
  }
  function start() {
    add();
    var f = document.querySelector('footer'), t;
    if (f && window.MutationObserver) new MutationObserver(function () { clearTimeout(t); t = setTimeout(add, 200); }).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'complete') setTimeout(start, 300); else window.addEventListener('load', function () { setTimeout(start, 300); });
})();

/* ---------- Deploy 229 (owner, 2026-12-23): the seasons. Everything below (popup, gift, animations, the Write for Us
   notice) reads window.__ROC_SEASON. Pakistan time: Christmas 25 Dec 2026 00:00 to 31 Dec 23:59, New Year 2027 from
   1 Jan 00:00 to 15 Jan 23:59; outside those dates nothing shows. The owner's email at the start and end of each season
   comes from the server (api/v1/season-lib.php, same dates). Preview on any day: ?roc-season=xmas or ?roc-season=ny. */
(function () {
  var S = [
    { id: 'xmas', name: 'Christmas', from: Date.UTC(2026, 11, 25), to: Date.UTC(2027, 0, 1), pct: 25, code: 'XMAS25', prices: ['$37.50', '$90', '$150'],
      tag: 'CHRISTMAS OFFER', title: '25% off guest posts and link insertions, 25 to 31 December', dates: '25 to 31 December',
      text: 'Every guest post and every link insertion in an existing article costs a quarter less this Christmas week. Each one is read and edited before it goes live and is labelled Sponsored.',
      note: 'Valid for orders sent from 25 to 31 December 2026. Write XMAS25 in your message.', gift: 'Christmas gift',
      snow: true, fireworks: false, deco: ['tree', 'gift', 'star', 'ball', 'tree', 'gift'] },
    { id: 'ny', name: 'New Year', from: Date.UTC(2027, 0, 1), to: Date.UTC(2027, 0, 16), pct: 27, code: 'NEWYEAR27', prices: ['$36.50', '$87.60', '$146'],
      tag: 'WELCOME 2027', title: 'Welcome 2027: 27% off guest posts and link insertions, 1 to 15 January', dates: '1 to 15 January',
      text: 'Start the new year with 27% off every guest post and every link insertion in an existing article. Each one is read and edited before it goes live and is labelled Sponsored.',
      note: 'Valid for orders sent from 1 to 15 January 2027. Write NEWYEAR27 in your message.', gift: 'New Year gift',
      snow: false, fireworks: true, deco: ['star', 'balloon', 'hat', 'spark', 'balloon', 'star'] }
  ];
  var pick = null, q = location.search, m = q.match(/[?&]roc-season=(xmas|ny)\b/);
  try {
    if (m) pick = m[1] === 'ny' ? S[1] : S[0];
    else if (/[?&]roc-xmas=1\b/.test(q)) pick = S[0];
    if (pick) pick.preview = true;
    else {
      var pk = Date.now() + 5 * 3600 * 1000;                     // Pakistan time, UTC+5
      for (var i = 0; i < S.length; i++) if (pk >= S[i].from && pk < S[i].to) pick = S[i];
    }
  } catch (e) { pick = null; }
  window.__ROC_SEASON = pick;
})();

/* ---------- Deploy 223 (owner, 2026-12-23): Christmas offer popup, 25% off guest posts, 25 to 31 December 2026
   (Pakistan time). Shown once per visit (browser session), in the middle of the screen. Only the close button
   (or the Escape key, for keyboard users) closes it; a click outside does nothing. Preview any day with ?roc-xmas=1. */
(function () {
  try {
    if (/^\/(cms|auth)\//.test(location.pathname)) return;
    var SEA = window.__ROC_SEASON;                               // Deploy 229: Christmas or New Year (or nothing)
    if (!SEA) return;
    var seen = !SEA.preview && sessionStorage.getItem('roc_' + SEA.id + '_seen') === '1';
  } catch (e) { return; }

  function show() {
    if (document.getElementById('roc-xmas')) return;
    try { window.dispatchEvent(new Event('roc-xmas-show')); } catch (e) {}
    try { sessionStorage.setItem('roc_' + SEA.id + '_seen', '1'); } catch (e) {}
    var st = document.createElement('style');
    st.textContent =
      '#roc-xmas{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(2,6,23,.72)}' +
      '#roc-xmas .x-card{position:relative;width:100%;max-width:460px;max-height:calc(100vh - 32px);overflow:auto;background:linear-gradient(170deg,#065f46 0%,#064e3b 100%);border-radius:20px;box-shadow:0 24px 60px rgba(0,0,0,.45);font-family:Inter,system-ui,sans-serif;color:#fff}' +
      '#roc-xmas .x-ban{position:relative;height:150px;border-radius:20px 20px 0 0;overflow:hidden;background:linear-gradient(135deg,#047857 0%,#059669 55%,#065f46 100%)}' +
      '#roc-xmas .x-ban svg{position:absolute;inset:0;width:100%;height:100%}' +
      '#roc-xmas .x-off{position:absolute;left:22px;bottom:18px;color:#fff;font:900 54px/1 Outfit,Inter,sans-serif;letter-spacing:-.02em;text-shadow:0 2px 0 #022c22}' +
      '#roc-xmas .x-off small{display:block;font:800 13px/1.2 Outfit,Inter,sans-serif;letter-spacing:.12em;color:#6ee7b7;text-shadow:none;margin-bottom:6px}' +
      '#roc-xmas .x-body{padding:20px 22px 22px}' +
      '#roc-xmas h2{margin:0 0 6px;font:800 21px/1.25 Outfit,Inter,sans-serif}' +
      '#roc-xmas p{margin:0 0 12px;font-size:14px;line-height:1.55;color:#d1fae5}' +
      '#roc-xmas ul{list-style:none;margin:0 0 14px;padding:0;border:1px solid rgba(167,243,208,.35);border-radius:14px;background:rgba(2,44,34,.35)}' +
      '#roc-xmas li{display:flex;justify-content:space-between;gap:10px;padding:10px 14px;font-size:14px;border-top:1px solid rgba(167,243,208,.25)}' +
      '#roc-xmas li:first-child{border-top:0}' +
      '#roc-xmas li s{color:#a7f3d0;margin-right:6px}' +
      '#roc-xmas li b{color:#6ee7b7}' +
      '#roc-xmas .x-go{display:flex;align-items:center;justify-content:center;min-height:46px;border-radius:12px;background:#34d399;color:#022c22;font:800 15px Outfit,Inter,sans-serif;text-decoration:none;cursor:pointer}' +
      '#roc-xmas .x-go:hover{background:#6ee7b7}' +
      '#roc-xmas .x-go:focus-visible,#roc-xmas .x-close:focus-visible{outline:3px solid #a7f3d0;outline-offset:2px}' +
      '#roc-xmas .x-note{margin:10px 0 0;font-size:12px;color:#a7f3d0;text-align:center}' +
      '#roc-xmas .x-close{position:absolute;top:10px;right:10px;z-index:2;width:44px;height:44px;border:0;border-radius:50%;background:rgba(255,255,255,.95);color:#0f172a;font:700 24px/1 Inter,sans-serif;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.25)}' +
      '#roc-xmas .x-close:hover{background:#fff;transform:scale(1.06)}' +
      '';
    document.head.appendChild(st);

    // The banner picture: drawn here (snowflakes and a ribbon), so no image file has to load.
    var flakes = '';
    [[40,30,5],[95,70,3],[150,22,4],[210,55,3],[270,28,5],[330,62,4],[390,30,3],[430,80,4],[300,110,3],[360,120,5],[240,125,3]].forEach(function (f) {
      flakes += '<g stroke="#ecfdf5" stroke-width="1.6" stroke-linecap="round" opacity=".55" transform="translate(' + f[0] + ' ' + f[1] + ')">' +
        '<line x1="-' + f[2] + '" y1="0" x2="' + f[2] + '" y2="0"/><line x1="0" y1="-' + f[2] + '" x2="0" y2="' + f[2] + '"/>' +
        '<line x1="-' + f[2] * .7 + '" y1="-' + f[2] * .7 + '" x2="' + f[2] * .7 + '" y2="' + f[2] * .7 + '"/><line x1="-' + f[2] * .7 + '" y1="' + f[2] * .7 + '" x2="' + f[2] * .7 + '" y2="-' + f[2] * .7 + '"/></g>';
    });
    if (SEA.id === 'ny') {   // New Year banner: fireworks and a large 2027 instead of snowflakes and a ribbon
      flakes = '<text x="452" y="140" text-anchor="end" font-family="Outfit,Inter,sans-serif" font-weight="900" font-size="74" fill="#ecfdf5" opacity=".16">2027</text>';
      [[330, 40, 26, '#a7f3d0'], [410, 70, 20, '#67e8f9'], [250, 30, 16, '#ffffff'], [380, 112, 14, '#6ee7b7']].forEach(function (f) {
        for (var a = 0; a < 12; a++) {
          var t = a * Math.PI / 6, x1 = f[0] + Math.cos(t) * f[2] * .35, y1 = f[1] + Math.sin(t) * f[2] * .35, x2 = f[0] + Math.cos(t) * f[2], y2 = f[1] + Math.sin(t) * f[2];
          flakes += '<line x1="' + x1.toFixed(1) + '" y1="' + y1.toFixed(1) + '" x2="' + x2.toFixed(1) + '" y2="' + y2.toFixed(1) + '" stroke="' + f[3] + '" stroke-width="2" stroke-linecap="round" opacity=".8"/>';
        }
      });
      [[60, 30], [140, 18], [200, 60], [290, 95], [440, 20]].forEach(function (d) { flakes += '<circle cx="' + d[0] + '" cy="' + d[1] + '" r="2" fill="#ecfdf5" opacity=".7"/>'; });
    }
    var svg = '<svg viewBox="0 0 460 150" preserveAspectRatio="xMidYMid slice" aria-hidden="true">' + flakes +
      (SEA.id === 'ny' ? '' : '<rect x="370" y="0" width="16" height="150" fill="#10b981"/><rect x="0" y="22" width="460" height="12" fill="#10b981" opacity=".9"/>' +
      '<circle cx="378" cy="28" r="10" fill="#a7f3d0"/><circle cx="378" cy="28" r="4" fill="#047857"/>') + '</svg>';

    var wrap = document.createElement('div');
    wrap.id = 'roc-xmas';
    wrap.innerHTML =
      '<div class="x-card" role="dialog" aria-modal="true" aria-labelledby="roc-xmas-t">' +
        '<button type="button" class="x-close" aria-label="Close the ' + SEA.name + ' offer">&times;</button>' +
        '<div class="x-ban">' + svg + '<div class="x-off"><small>' + SEA.tag + '</small>' + SEA.pct + '% OFF</div></div>' +
        '<div class="x-body">' +
          '<h2 id="roc-xmas-t">' + SEA.title + '</h2>' +
          '<p>' + SEA.text + '</p>' +
          '<ul>' +
            '<li><span>Standard Guest Article</span><span><s>$50</s><b>' + SEA.prices[0] + '</b></span></li>' +
            '<li><span>Featured Hardware Review</span><span><s>$120</s><b>' + SEA.prices[1] + '</b></span></li>' +
            '<li><span>Comprehensive Buyer Guide</span><span><s>$200</s><b>' + SEA.prices[2] + '</b></span></li>' +
            '<li><span>Link insertion in an existing article</span><span><b>' + SEA.pct + '% off</b></span></li>' +
          '</ul>' +
          '<a class="x-go" href="/write-for-us/">Order at ' + SEA.pct + '% off</a>' +
          '<p class="x-note">' + SEA.note + '</p>' +
        '</div>' +
      '</div>';
    document.body.appendChild(wrap);
    var prevOverflow = document.documentElement.style.overflow;
    document.documentElement.style.overflow = 'hidden';
    var closeBtn = wrap.querySelector('.x-close');
    function close() {
      wrap.remove(); st.remove();
      document.documentElement.style.overflow = prevOverflow;
      document.removeEventListener('keydown', onKey, true);
      if (window.rocTrack) rocTrack('roc_xmas_close', 'guest-post', '');
    }
    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); close(); return; }
      if (e.key === 'Tab') {   // keep the keyboard inside the popup
        var f = wrap.querySelectorAll('button, a[href]'), a = f[0], z = f[f.length - 1];
        if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); }
        else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
      }
    }
    closeBtn.addEventListener('click', close);
    document.addEventListener('keydown', onKey, true);
    wrap.querySelector('.x-go').addEventListener('click', function () { if (window.rocTrack) rocTrack('roc_xmas_click', 'guest-post', ''); });
    closeBtn.focus();
    if (window.rocTrack) rocTrack('roc_xmas_show', 'guest-post', '');
  }
  window.rocXmasOffer = show;
  if (seen) return;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(show, 600); });
  else setTimeout(show, 600);
})();

/* ---------- Deploy 224 (owner, 2026-12-23): Christmas mood on every page, 25 to 31 December 2026 (Pakistan time):
   falling snow, a party popper on every click of a button or link, confetti when the offer opens, and a gift button
   (bottom left) that pops confetti and opens the offer again. One canvas that never takes clicks; it stops while the
   tab is hidden. With "reduce motion" switched on in the device settings there is no snow or confetti, only the gift.
   Preview any day with ?roc-xmas=1. */
(function () {
  try {
    if (/^\/(cms|auth)\//.test(location.pathname)) return;
    var SEA = window.__ROC_SEASON;                               // Deploy 229
    if (!SEA) return;
  } catch (e) { return; }
  var still = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  function start() {
    if (document.getElementById('roc-xmas-fx')) return;
    var st = document.createElement('style');
    st.textContent =
      '#roc-xmas-fx{position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:2147482000}' +
      '#roc-xmas-gift{position:fixed;left:16px;bottom:16px;z-index:2147482500;width:56px;height:56px;border:0;border-radius:16px;cursor:pointer;' +
        'background:#047857;box-shadow:0 8px 22px rgba(4,120,87,.45);display:flex;align-items:center;justify-content:center;padding:0}' +
      '#roc-xmas-gift:hover{background:#065f46;transform:translateY(-2px)}' +
      '#roc-xmas-gift:focus-visible{outline:3px solid #059669;outline-offset:3px}' +
      '#roc-xmas-gift svg{width:32px;height:32px}' +
      '#roc-xmas-gift.pop{animation:rocGiftPop .5s ease-out}' +
      '@keyframes rocGiftPop{0%{transform:scale(1)}35%{transform:scale(1.25) rotate(-10deg)}70%{transform:scale(.95) rotate(6deg)}100%{transform:scale(1)}}' +
      '#roc-xmas-unlock{position:fixed;left:16px;bottom:84px;z-index:2147482600;width:min(320px,calc(100vw - 32px));background:linear-gradient(160deg,#047857 0%,#064e3b 100%);color:#fff;border-radius:18px;' +
        'padding:18px 18px 16px;box-shadow:0 18px 40px rgba(15,23,42,.28);border-top:6px solid #34d399;font-family:Inter,system-ui,sans-serif}' +
      '@media (prefers-reduced-motion:no-preference){#roc-xmas-unlock{animation:rocUnlockIn .35s cubic-bezier(.2,.9,.3,1.2)}}' +
      '@keyframes rocUnlockIn{from{opacity:0;transform:translateY(16px) scale(.9)}to{opacity:1;transform:none}}' +
      '#roc-xmas-unlock .u-tag{margin:0 0 4px;font:800 11px/1 Inter,sans-serif;letter-spacing:.08em;text-transform:uppercase;color:#a7f3d0}' +
      '#roc-xmas-unlock h2{margin:0 28px 6px 0;font:900 20px/1.2 Outfit,Inter,sans-serif;color:#fff}' +
      '#roc-xmas-unlock p{margin:0;font-size:14px;line-height:1.5;color:#d1fae5}' +
      '#roc-xmas-unlock .u-btns{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}' +
      '#roc-xmas-unlock .u-go,#roc-xmas-unlock .u-more{min-height:44px;display:inline-flex;align-items:center;padding:0 16px;border-radius:12px;font:800 14px Inter,sans-serif;cursor:pointer;text-decoration:none}' +
      '#roc-xmas-unlock .u-go{background:#34d399;color:#022c22}#roc-xmas-unlock .u-go:hover{background:#6ee7b7}' +
      '#roc-xmas-unlock .u-more{background:transparent;color:#fff;border:2px solid rgba(167,243,208,.6)}#roc-xmas-unlock .u-more:hover{background:rgba(255,255,255,.1)}' +
      '#roc-xmas-unlock .u-x{position:absolute;top:10px;right:10px;width:36px;height:36px;border:0;border-radius:10px;background:rgba(255,255,255,.15);color:#fff;font-size:16px;cursor:pointer}' +
      '#roc-xmas-unlock .u-x:hover{background:rgba(255,255,255,.25)}' +
      '#roc-xmas-unlock a:focus-visible,#roc-xmas-unlock button:focus-visible{outline:3px solid #a7f3d0;outline-offset:2px}' +
      '@media (prefers-reduced-motion:no-preference){#roc-xmas-gift{animation:rocGiftBob 2.8s ease-in-out infinite}}' +
      '@keyframes rocGiftBob{0%,100%{transform:translateY(0) rotate(0)}50%{transform:translateY(-4px) rotate(-4deg)}}';
    document.head.appendChild(st);

    // The gift: a present drawn in SVG; it opens the Christmas offer with a burst of confetti.
    var gift = document.createElement('button');
    gift.type = 'button'; gift.id = 'roc-xmas-gift';
    gift.setAttribute('aria-label', 'Open the Christmas offer');
    gift.innerHTML = '<svg viewBox="0 0 32 32" aria-hidden="true"><rect x="5" y="13" width="22" height="15" rx="2" fill="#fff"/><rect x="3" y="9" width="26" height="6" rx="1.5" fill="#a7f3d0"/>' +
      '<rect x="14" y="9" width="4" height="19" fill="#064e3b"/><path d="M16 9c-2-4-7-5-7-2 0 2 4 2 7 2zm0 0c2-4 7-5 7-2 0 2-4 2-7 2z" fill="#a7f3d0" stroke="#064e3b" stroke-width="1.2"/></svg>';
    document.body.appendChild(gift);
    // Deploy 225: the gift opens with a message ("You unlocked ...") and confetti; the full offer is one click away.
    // To change the deal, edit GIFT below (and the prices in the popup above).
    var GIFT = { tag: SEA.gift, title: 'You unlocked ' + SEA.pct + '% off guest posts and link insertions!', text: 'Use code ' + SEA.code + ' when you order, ' + SEA.dates + '.', cta: 'Order now', href: '/write-for-us/', more: 'See the prices' };
    var card = null;
    function closeCard() { if (card) { card.remove(); card = null; gift.setAttribute('aria-expanded', 'false'); gift.focus(); } }
    function openCard() {
      if (card) return;
      card = document.createElement('div'); card.id = 'roc-xmas-unlock'; card.setAttribute('role', 'dialog'); card.setAttribute('aria-labelledby', 'roc-xmas-unlock-h');
      card.innerHTML = '<button type="button" class="u-x" aria-label="Close">&#10005;</button>' +
        '<p class="u-tag">' + GIFT.tag + '</p><h2 id="roc-xmas-unlock-h">' + GIFT.title + '</h2><p>' + GIFT.text + '</p>' +
        '<div class="u-btns"><a class="u-go" href="' + GIFT.href + '">' + GIFT.cta + '</a><button type="button" class="u-more">' + GIFT.more + '</button></div>';
      document.body.appendChild(card); gift.setAttribute('aria-expanded', 'true');
      card.querySelector('.u-x').addEventListener('click', closeCard);
      card.querySelector('.u-more').addEventListener('click', function () { closeCard(); if (window.rocXmasOffer) window.rocXmasOffer(); });
      card.querySelector('.u-go').addEventListener('click', function () { if (window.rocTrack) rocTrack('roc_xmas_click', 'gift', GIFT.href); });
      card.addEventListener('keydown', function (k) { if (k.key === 'Escape') closeCard(); });
      card.querySelector('.u-go').focus();
    }
    gift.setAttribute('aria-expanded', 'false');
    gift.addEventListener('click', function (e) {
      e.stopPropagation();
      if (card) { closeCard(); return; }
      gift.classList.remove('pop'); void gift.offsetWidth; gift.classList.add('pop');
      var r = gift.getBoundingClientRect(), x = r.left + r.width / 2;
      burst(x, r.top, 80);                                     // from the gift
      setTimeout(function () { burst(innerWidth * .3, innerHeight * .35, 50); }, 250);   // and two more around the page
      setTimeout(function () { burst(innerWidth * .7, innerHeight * .3, 50); }, 450);
      openCard();
      if (window.rocTrack) rocTrack('roc_xmas_gift', 'guest-post', '');
    });
    if (still) return;

    var cv = document.createElement('canvas'); cv.id = 'roc-xmas-fx'; cv.setAttribute('aria-hidden', 'true');
    document.body.appendChild(cv);
    var cx = cv.getContext('2d'), W = 0, H = 0, dpr = Math.min(2, window.devicePixelRatio || 1);
    function size() { W = innerWidth; H = innerHeight; cv.width = W * dpr; cv.height = H * dpr; cx.setTransform(dpr, 0, 0, dpr, 0, 0); }
    size(); addEventListener('resize', size);

    var flakes = [], bits = [], COLORS = ['#10b981', '#34d399', '#06b6d4', '#a7f3d0', '#047857', '#ffffff', '#22d3ee'];
    var nSnow = SEA.snow ? (W < 640 ? 28 : 55) : 0;
    for (var i = 0; i < nSnow; i++) flakes.push({ x: Math.random() * W, y: Math.random() * H, r: 1.2 + Math.random() * 2.6, s: .35 + Math.random() * .9, w: Math.random() * 6.28 });
    // Deploy 228 (owner): Christmas trees, gift boxes, stars and baubles float among the snow, each in its own random
    // direction (left, right, up or down), turning slowly and coming back in from the other side of the screen.
    var deco = [], KINDS = SEA.deco;
    var nDeco = W < 640 ? 7 : 14;
    for (var k = 0; k < nDeco; k++) {
      var ang = Math.random() * 6.283, sp = .25 + Math.random() * .55;
      deco.push({ t: KINDS[k % KINDS.length], x: Math.random() * W, y: Math.random() * H, vx: Math.cos(ang) * sp, vy: Math.sin(ang) * sp,
        z: 24 + Math.random() * 16, r: (Math.random() - .5) * .6, vr: (Math.random() - .5) * .012, w: Math.random() * 6.28, c: k % 3 });
    }
    function drawDeco(d) {
      var z = d.z;
      cx.save(); cx.translate(d.x, d.y); cx.rotate(d.r); cx.globalAlpha = .95;
      cx.shadowColor = 'rgba(255,255,255,.95)'; cx.shadowBlur = 8;   // a soft white glow: visible on the green hero and on white
      if (d.t === 'tree') {
        cx.fillStyle = '#7c4a1e'; cx.fillRect(-z * .1, z * .45, z * .2, z * .22);
        cx.fillStyle = d.c ? '#047857' : '#10b981';
        cx.beginPath(); cx.moveTo(0, -z * .6); cx.lineTo(z * .45, z * .05); cx.lineTo(-z * .45, z * .05); cx.closePath(); cx.fill();
        cx.beginPath(); cx.moveTo(0, -z * .3); cx.lineTo(z * .55, z * .48); cx.lineTo(-z * .55, z * .48); cx.closePath(); cx.fill();
        cx.fillStyle = '#a7f3d0'; star(0, -z * .62, z * .14);
        cx.fillStyle = '#22d3ee'; dot(-z * .18, z * .2, z * .06); dot(z * .22, z * .32, z * .06); cx.fillStyle = '#fff'; dot(z * .08, -z * .05, z * .05);
      } else if (d.t === 'gift') {
        cx.fillStyle = ['#059669', '#06b6d4', '#065f46'][d.c]; cx.fillRect(-z * .4, -z * .25, z * .8, z * .65);
        cx.fillStyle = ['#34d399', '#22d3ee', '#10b981'][d.c]; cx.fillRect(-z * .46, -z * .38, z * .92, z * .17);
        cx.fillStyle = '#fff'; cx.fillRect(-z * .07, -z * .38, z * .14, z * .78);
        cx.beginPath(); cx.ellipse(-z * .14, -z * .46, z * .14, z * .08, -.5, 0, 6.283); cx.ellipse(z * .14, -z * .46, z * .14, z * .08, .5, 0, 6.283); cx.fill();
      } else if (d.t === 'balloon') {   // New Year
        cx.fillStyle = ['#10b981', '#06b6d4', '#34d399'][d.c];
        cx.beginPath(); cx.ellipse(0, -z * .12, z * .32, z * .4, 0, 0, 6.283); cx.fill();
        cx.beginPath(); cx.moveTo(-z * .06, z * .3); cx.lineTo(z * .06, z * .3); cx.lineTo(0, z * .22); cx.fill();
        cx.shadowBlur = 0; cx.strokeStyle = 'rgba(255,255,255,.85)'; cx.lineWidth = 1.2;
        cx.beginPath(); cx.moveTo(0, z * .3); cx.quadraticCurveTo(z * .12, z * .5, 0, z * .7); cx.stroke();
        cx.fillStyle = 'rgba(255,255,255,.55)'; dot(-z * .12, -z * .28, z * .07);
      } else if (d.t === 'hat') {
        cx.fillStyle = ['#047857', '#06b6d4', '#10b981'][d.c];
        cx.beginPath(); cx.moveTo(0, -z * .5); cx.lineTo(z * .34, z * .4); cx.lineTo(-z * .34, z * .4); cx.closePath(); cx.fill();
        cx.fillStyle = '#ffffff'; cx.fillRect(-z * .22, 0, z * .44, z * .08); cx.fillRect(-z * .3, z * .24, z * .6, z * .08);
        cx.fillStyle = '#a7f3d0'; dot(0, -z * .52, z * .1);
      } else if (d.t === 'spark') {
        cx.fillStyle = d.c === 1 ? '#67e8f9' : '#ffffff';
        cx.beginPath(); cx.moveTo(0, -z * .45); cx.quadraticCurveTo(0, 0, z * .45, 0); cx.quadraticCurveTo(0, 0, 0, z * .45); cx.quadraticCurveTo(0, 0, -z * .45, 0); cx.quadraticCurveTo(0, 0, 0, -z * .45); cx.fill();
      } else if (d.t === 'star') {
        cx.fillStyle = d.c === 1 ? '#22d3ee' : '#a7f3d0'; star(0, 0, z * .42);
      } else {
        cx.fillStyle = ['#10b981', '#06b6d4', '#047857'][d.c]; dot(0, z * .05, z * .32);
        cx.fillStyle = '#cbd5e1'; cx.fillRect(-z * .08, -z * .36, z * .16, z * .1);
        cx.fillStyle = 'rgba(255,255,255,.7)'; dot(-z * .1, -z * .05, z * .08);
      }
      cx.restore();
    }
    function dot(x, y, r) { cx.beginPath(); cx.arc(x, y, r, 0, 6.283); cx.fill(); }
    function star(x, y, r) {
      cx.beginPath();
      for (var i = 0; i < 10; i++) { var a = -Math.PI / 2 + i * Math.PI / 5, q = i % 2 ? r * .45 : r; cx.lineTo(x + Math.cos(a) * q, y + Math.sin(a) * q); }
      cx.closePath(); cx.fill();
    }
    function burst(x, y, n) {
      if (still) return;
      for (var i = 0; i < (n || 34); i++) {
        var a = -Math.PI / 2 + (Math.random() - .5) * Math.PI * 1.1, v = 4 + Math.random() * 7;
        bits.push({ x: x, y: y, vx: Math.cos(a) * v, vy: Math.sin(a) * v, c: COLORS[i % COLORS.length], w: 5 + Math.random() * 5, h: 3 + Math.random() * 4, r: Math.random() * 6.28, vr: (Math.random() - .5) * .4, life: 70 + Math.random() * 40 });
      }
      wake();
    }
    window.rocXmasBurst = burst;
    function firework(x, y) {   // Deploy 229, New Year: a round burst in every direction that falls slowly
      if (still) return;
      var n = 46, c1 = COLORS[Math.floor(Math.random() * COLORS.length)], c2 = Math.random() < .5 ? '#ffffff' : '#67e8f9';
      for (var i = 0; i < n; i++) {
        var a = i / n * 6.283, v = 2.2 + Math.random() * 2.4;
        bits.push({ x: x, y: y, vx: Math.cos(a) * v, vy: Math.sin(a) * v, c: i % 3 ? c1 : c2, w: 3.2, h: 3.2, r: 0, vr: 0, life: 55 + Math.random() * 25, round: true, g: .05 });
      }
      wake();
    }
    if (SEA.fireworks && !still) {
      (function next() {
        setTimeout(function () { if (!document.hidden) firework(W * (.12 + Math.random() * .76), H * (.12 + Math.random() * .35)); next(); }, 1400 + Math.random() * 1800);
      })();
    }

    var running = false;
    function frame() {
      if (document.hidden) { running = false; return; }
      cx.clearRect(0, 0, W, H);
      // Pale cyan flakes (the site's cyan) show on the light theme; white ones on the night theme.
      cx.fillStyle = document.documentElement.classList.contains('roc-dark') ? 'rgba(255,255,255,.85)' : 'rgba(103,232,249,.6)';
      for (var i = 0; i < flakes.length; i++) {
        var f = flakes[i]; f.y += f.s; f.w += .02; f.x += Math.sin(f.w) * .45;
        if (f.y > H + 5) { f.y = -5; f.x = Math.random() * W; }
        cx.beginPath(); cx.arc(f.x, f.y, f.r, 0, 6.283); cx.fill();
      }
      for (var m = 0; m < deco.length; m++) {
        var d = deco[m], pad = d.z;
        d.w += .015; d.x += d.vx + Math.sin(d.w) * .25; d.y += d.vy + Math.cos(d.w) * .2; d.r += d.vr;
        if (d.x < -pad) d.x = W + pad; else if (d.x > W + pad) d.x = -pad;
        if (d.y < -pad) d.y = H + pad; else if (d.y > H + pad) d.y = -pad;
        drawDeco(d);
      }
      for (var j = bits.length - 1; j >= 0; j--) {
        var b = bits[j]; b.vy += b.g || .22; b.vx *= .985; b.x += b.vx; b.y += b.vy; b.r += b.vr; b.life--;
        if (b.life <= 0 || b.y > H + 20) { bits.splice(j, 1); continue; }
        cx.save(); cx.translate(b.x, b.y); cx.rotate(b.r); cx.globalAlpha = Math.min(1, b.life / 30);
        cx.fillStyle = b.c; if (b.round) dot(0, 0, b.w / 2 + .6); else cx.fillRect(-b.w / 2, -b.h / 2, b.w, b.h); cx.restore();
      }
      requestAnimationFrame(frame);
    }
    function wake() { if (!running && !document.hidden) { running = true; requestAnimationFrame(frame); } }
    document.addEventListener('visibilitychange', wake);
    wake();

    // A party popper wherever a button or link is clicked (it does not stop the click).
    document.addEventListener('click', function (e) {
      var t = e.target && e.target.closest && e.target.closest('a, button, [role="button"], input[type="submit"], summary');
      if (t && t.id !== 'roc-xmas-gift') burst(e.clientX || 0, e.clientY || 0, 26);
    }, true);
    window.addEventListener('roc-xmas-show', function () { burst(W / 2, H * .45, 90); if (SEA.fireworks) { firework(W * .3, H * .25); setTimeout(function () { firework(W * .7, H * .2); }, 300); } });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();

/* ---------- Deploy 229 (owner, 2026-12-23): during a season the Write for Us page shows the offer above its content,
   with the reduced prices and the code to write in the message (the form itself still lists the normal prices). */
(function () {
  var SEA = window.__ROC_SEASON;
  if (!SEA || !/^\/write-for-us\/?$/.test(location.pathname)) return;
  function put() {
    if (document.getElementById('roc-season-note')) return;
    var main = document.querySelector('main') || document.body;
    var box = document.createElement('section');
    box.id = 'roc-season-note'; box.setAttribute('aria-label', SEA.name + ' offer');
    box.innerHTML = '<p class="sn-tag">' + SEA.tag + '</p><h2>' + SEA.pct + '% off every guest post and link insertion, ' + SEA.dates + '</h2>' +
      '<p>Standard Guest Article <s>$50</s> <b>' + SEA.prices[0] + '</b> · Featured Hardware Review <s>$120</s> <b>' + SEA.prices[1] + '</b> · Comprehensive Buyer Guide <s>$200</s> <b>' + SEA.prices[2] + '</b></p>' +
      '<p>Link insertions (your link added to one of our existing articles) are ' + SEA.pct + '% off too: ask for one in your message.</p>' +
      '<p>Write <b class="sn-code">' + SEA.code + '</b> in your message and the discount comes off your invoice.</p>';
    var st = document.createElement('style');
    st.textContent = '#roc-season-note{max-width:72rem;margin:16px auto;padding:18px 22px;border-radius:18px;color:#fff;font-family:Inter,system-ui,sans-serif;' +
      'background:linear-gradient(135deg,#047857 0%,#065f46 60%,#064e3b 100%);box-shadow:0 10px 26px rgba(4,120,87,.25)}' +
      '#roc-season-note h2{margin:2px 0 6px;font:900 22px/1.25 Outfit,Inter,sans-serif;color:#fff}' +
      '#roc-season-note p{margin:4px 0;font-size:14px;line-height:1.55;color:#d1fae5}#roc-season-note s{color:#a7f3d0}#roc-season-note b{color:#fff}' +
      '#roc-season-note .sn-tag{margin:0;font:800 11px/1 Inter,sans-serif;letter-spacing:.08em;color:#a7f3d0}' +
      '#roc-season-note .sn-code{display:inline-block;padding:1px 8px;border-radius:8px;background:#34d399;color:#022c22}' +
      '.roc-sn-new{color:#047857;font-weight:800}html.roc-dark .roc-sn-new{color:#6ee7b7}' +
      '@media (max-width:640px){#roc-season-note{margin:12px;padding:16px}#roc-season-note h2{font-size:19px}}';
    document.head.appendChild(st);
    main.insertBefore(box, main.firstChild);
    cut();
  }
  // The pricing cards and the form: "$50" becomes "<s>$50</s> $37.50" (only text that is exactly a price, once).
  var MAP = { '$50': SEA.prices[0], '$120': SEA.prices[1], '$200': SEA.prices[2] };
  function cut() {
    var w = document.createTreeWalker(document.querySelector('main') || document.body, NodeFilter.SHOW_TEXT), n, hits = [];
    while ((n = w.nextNode())) {
      if (n.parentNode.closest('#roc-season-note, s, .roc-sn-new, script, style, option, textarea')) continue;
      if (/\$(50|120|200)\b/.test(n.nodeValue)) hits.push(n);
    }
    hits.forEach(function (t) {
      var span = document.createElement('span');
      span.innerHTML = t.nodeValue.replace(/[&<>]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]; })
        .replace(/\$(50|120|200)\b/g, function (p) { return '<s style="opacity:.6">' + p + '</s> <span class="roc-sn-new">' + MAP[p] + '</span>'; });
      t.parentNode.replaceChild(span, t);
    });
  }
  // The page is drawn again by React after it loads, which can remove the notice: put it back when that happens.
  function watch() {
    put();
    new MutationObserver(function () { if (!document.getElementById('roc-season-note') && document.querySelector('main')) put(); else cut(); })
      .observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watch); else watch();
})();
