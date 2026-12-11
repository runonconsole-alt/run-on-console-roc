/* Run On Console: live site check with Playwright (Deploy 197). Run after every deploy:
     npm run site-check            checks https://runonconsole.com
   Opens the main pages on a phone and a computer, and fails when a page, script or style does not load (as on 11 December
   2026, when a zip gave roc-nav.js and the CMS the wrong permissions), on JavaScript errors, sideways scrolling, pictures
   without alt text, or a page that does not have exactly one h1. Read-only: it never signs in or sends a form. */
import { chromium } from 'playwright';
const BASE = process.argv[2] || 'https://runonconsole.com';
const PAGES = ['/', '/blogs/', '/news/', '/guides/', '/products/', '/category/gpu/', '/can-i-run/', '/can-i-run/dota-2/', '/can-i-run/pc-specs/', '/can-i-run/gpu-tier-list/', '/compatibility/', '/contact/', '/cms/'];
const b = await chromium.launch(process.env.CHROME_EXE ? { executablePath: process.env.CHROME_EXE } : {});
let bad = 0;
for (const [name, width, height, phone] of [['computer', 1440, 900, false], ['phone', 390, 844, true]]) {
  const c = await b.newContext({ viewport: { width, height }, isMobile: phone, hasTouch: phone });
  for (const path of PAGES) {
    const p = await c.newPage(), why = [];
    p.on('pageerror', e => why.push('JavaScript: ' + e.message.slice(0, 100)));
    p.on('response', r => { if (r.url().startsWith(BASE) && r.status() >= 400 && !/\/api\//.test(r.url())) why.push(r.status() + ' ' + r.url().replace(BASE, '')); });
    try {
      await p.goto(BASE + path, { waitUntil: 'load', timeout: 45000 });
      await p.waitForTimeout(1500);
      const r = await p.evaluate(() => ({ side: document.documentElement.scrollWidth - innerWidth, h1: document.querySelectorAll('h1').length, alt: [...document.images].filter(i => !i.hasAttribute('alt')).length }));
      if (r.side > 1) why.push('scrolls sideways by ' + r.side + 'px');
      if (path !== '/cms/' && r.h1 !== 1) why.push(r.h1 + ' h1 headings');
      if (r.alt) why.push(r.alt + ' pictures without alt');
    } catch (e) { why.push(e.message.split('\n')[0].slice(0, 120)); }
    if (why.length) bad++;
    console.log((why.length ? 'FAIL ' : 'ok   ') + name.padEnd(9) + path + (why.length ? '  ' + [...new Set(why)].join(' | ') : ''));
    await p.close();
    await new Promise(r => setTimeout(r, 700));
  }
  await c.close();
}
await b.close();
console.log(bad ? `\n${bad} problem page(s).` : '\nAll pages are fine.');
process.exit(bad ? 1 : 0);
