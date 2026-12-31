/* A press is felt (3.31.207, owner), in Chromium at phone size: every kind of button and link on the app's pages changes while it is
   pressed; a link stays marked until the next page is there and not after coming back; a button that sends a form shows the spinner, also
   one without a type; "reduce motion" only dims.
   Usage: node tests/press_feedback_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080) */
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); }
catch (e) { ({ chromium } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const { execFileSync } = require('child_process');
const B = 'http://127.0.0.1:8080';
const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
execFileSync(wp[0], wp.slice(1).concat(['eval-file', path.join(__dirname, 'e2e_setup.php')]), { env: Object.assign({ S: '/tmp' }, process.env) });
let ok = 0, fail = 0;
const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
(async () => {
  const browser = await chromium.launch();
  try {
    const open = async o => { const c = await browser.newContext({ viewport: { width: 390, height: 844 }, serviceWorkers: 'block', permissions: ['geolocation'], geolocation: { latitude: 30.0445, longitude: 31.2358, accuracy: 20 }, ...o }); const p = await c.newPage(); p.setDefaultTimeout(8000);
      await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'emp1'); await p.fill('#user_pass', 'emp1pass'); await Promise.all([p.waitForNavigation({ waitUntil: 'commit' }), p.click('#wp-submit')]); await p.waitForLoadState('load'); return p; };
    const p = await open({});
    for (const v of ['', 'schedule', 'time', 'vacation', 'notifications', 'profile']) {
      await p.goto(B + '/app/?ews_view=' + (v || 'dashboard'), { waitUntil: 'load' }); await p.waitForTimeout(700);
      await p.evaluate(() => document.addEventListener('dragstart', e => e.preventDefault()));   // sliding off a link would drag it
      // A real press on every control on the first screen: down, look, slide away, up (nothing is opened).
      const spots = await p.evaluate(() => [...document.querySelectorAll('.wfo-app button,.wfo-app a[href]')].map(e => { const r = e.getBoundingClientRect(), x = r.left + r.width / 2, y = r.top + r.height / 2, h = document.elementFromPoint(x, y); return r.width > 3 && y > 0 && y < innerHeight && !e.disabled && h && h.closest('button,a[href]') === e ? [x, y, (e.className || '').toString().slice(0, 40) + '|' + e.textContent.trim().slice(0, 20)] : null; }).filter(Boolean));
      const dead = [];
      for (const [x, y, name] of spots) {
        await p.mouse.move(x, y); await p.mouse.down();
        const on = await p.evaluate(([a, b]) => { const e = document.elementFromPoint(a, b), t = e && e.closest('button,a[href]'); if (!t) return false; const s = getComputedStyle(t); return s.scale === '0.97' && s.filter !== 'none'; }, [x, y]);
        await p.mouse.move(195, 1); await p.mouse.up(); if (!on) dead.push(name);
      }
      check(`${v || 'dashboard'}: all ${spots.length} buttons and links answer a press`, spots.length > 4 && !dead.length, dead);
    }
    // a slow page
    await p.goto(B + '/app/', { waitUntil: 'load' }); await p.waitForTimeout(700);
    await p.route(/ews_view=schedule/, async r => { await new Promise(f => setTimeout(f, 1500)); await r.continue(); });
    const tab = p.locator('.wfo-tab[href*="ews_view=schedule"]').first();
    // Written down as it happens: the page cannot be asked while the next one is on its way.
    await p.evaluate(() => new MutationObserver(m => m.forEach(x => { if (x.target.classList && x.target.classList.contains('wfo-going')) sessionStorage.setItem('going', getComputedStyle(x.target).scale); })).observe(document, { attributes: true, subtree: true }));
    await tab.click({ noWaitAfter: true }); await p.waitForURL(/ews_view=schedule/); await p.waitForLoadState('load');
    check('a link stays marked while its page is on the way', await p.evaluate(() => sessionStorage.getItem('going')) === '0.97');
    await p.goBack(); await p.waitForTimeout(600);
    check('...and not after coming back', await p.locator('a.wfo-going').count() === 0);
    // a form whose button has no type: looked at in the same moment, before the page leaves
    const busy = await p.evaluate(() => { const f = document.createElement('form'); f.innerHTML = '<button class="ews-btn">Send</button>'; f.action = location.href; document.querySelector('.wfo-app').prepend(f); const t = f.querySelector('button'); t.click();
      return [t.classList.contains('ews-submit-loading'), !!t.querySelector('.ews-btn-spinner'), t.disabled]; });
    check('a button without a type shows it is working', busy.every(Boolean), busy);
    const q = await open({ reducedMotion: 'reduce' }); await q.goto(B + '/app/', { waitUntil: 'load' }); await q.waitForTimeout(500);
    const box = await q.locator('.wfo-home-action').boundingBox(); await q.mouse.move(box.x + 20, box.y + 20); await q.mouse.down();
    check('reduce motion: dimmed, not smaller', await q.evaluate(() => { const s = getComputedStyle(document.querySelector('.wfo-home-action')); return s.scale === '1' && s.opacity === '0.65'; }));
  } catch (e) { fail++; console.log('FAIL ' + (e.stack || e)); }
  await browser.close();
  console.log(`${ok} / ${ok + fail}`); process.exit(fail ? 1 : 0);
})();
