/* The installable app in a real browser (Chromium): the service worker installs and controls the
   app page, the offline cache is filled, the manifest is valid and the splash screen goes away; it shows once each time
   the app is opened, not on every page (3.31.173).
   Usage: WP_CLI="wp --path=..." node tests/pwa_browser.js   (needs tests/e2e_setup.php users at http://127.0.0.1:8080) */
const { chromium } = require('playwright');
const B = 'http://127.0.0.1:8080';
const { execFileSync } = require('child_process');
const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', code])).toString().trim();
(async () => {
  // Earlier e2e suites save the Features form without the splash fields, which switches it off: start from the defaults
  // (splash on) and put the saved value back at the end.
  const savedSplash = php("echo wp_json_encode(get_option('ews_pwa_splash_settings', null));");
  php("delete_option('ews_pwa_splash_settings');");
  const browser = await chromium.launch();
  const ctx = await browser.newContext();
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', e => /Transition was aborted because of invalid state/.test(e.message) || errors.push(e.message));
  let ok = 0, fail = 0;
  const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };

  await page.goto(B + '/wp-login.php');
  await page.fill('#user_login', 'emp1'); await page.fill('#user_pass', 'emp1pass'); await Promise.all([page.waitForNavigation({ waitUntil: 'commit' }), page.click('#wp-submit')]);
  await page.goto(B + '/app/');
  const sw = await page.evaluate(async () => {
    const reg = await Promise.race([navigator.serviceWorker.ready, new Promise(r => setTimeout(() => r(null), 15000))]);
    if (!reg) return null;
    // `ready` resolves as soon as there is an active worker, which may still be "activating".
    const w = reg.active;
    if (w && w.state === 'activating') await Promise.race([new Promise(r => w.addEventListener('statechange', () => { if (w.state !== 'activating') r(); })), new Promise(r => setTimeout(r, 10000))]);
    return { script: reg.active && reg.active.scriptURL, scope: reg.scope, state: reg.active && reg.active.state };
  });
  check('the service worker installs and activates for the whole site', sw && /\?ews_pwa=sw$/.test(sw.script) && sw.scope === B + '/' && sw.state === 'activated', sw);
  await page.reload();
  const controlled = await page.evaluate(() => !!navigator.serviceWorker.controller);
  check('...and controls the app page', controlled);
  const cache = await page.evaluate(async () => { const keys = await caches.keys(); const c = keys.length ? await caches.open(keys[0]) : null; return { keys, n: c ? (await c.keys()).length : 0 }; });
  check('...its offline cache holds the app\'s static files', cache.keys.length === 1 && /^employee-hub-v/.test(cache.keys[0]) && cache.n === 5, cache);
  const manifest = await page.evaluate(async () => { const l = document.querySelector('link[rel=manifest]'); if (!l) return null; const r = await fetch(l.href); return r.ok ? r.json() : null; });
  check('the manifest loads and is installable (standalone, icons)', manifest && manifest.display === 'standalone' && manifest.icons.length === 2, manifest);
  const cdp = await page.context().newCDPSession(page);
  const parsed = await cdp.send('Page.getAppManifest');
  const pm = parsed.manifest || {};
  check('Chromium reads the manifest without errors; the app keeps its id and opens on the app page', parsed.errors.length === 0 && pm.id === B + '/?ews_view=time'
    && pm.startUrl === B + '/app/?ews_view=time', { errors: parsed.errors, id: pm.id, start: pm.startUrl });
  await page.waitForTimeout(1500);
  check('the splash screen is gone once the page has loaded', await page.locator('#ews-pwa-splash').count() === 0);
  // 3.31.173: the splash shows once each time the app is opened, not on every page.
  const seen = async (p) => p.evaluate(() => ({ cls: document.documentElement.classList.contains('ews-splash-seen'), left: !!document.getElementById('ews-pwa-splash') }));
  await page.goto(B + '/app/?ews_view=schedule'); await page.waitForTimeout(100);
  const again = await seen(page);
  check('the next page of the same app window: no splash (hidden before it paints, then removed)', again.cls === true && again.left === false, again);
  const fresh = await ctx.newPage();
  await fresh.goto(B + '/app/');
  const first = await fresh.evaluate(() => ({ cls: document.documentElement.classList.contains('ews-splash-seen'), was: sessionStorage.getItem('ews_splash_seen') }));
  check('a new app window shows it again (once)', first.cls === false && first.was === '1', first);
  await fresh.close();
  check('the push helpers are ready', await page.evaluate(() => typeof window.ewsEnablePush === 'function' && typeof window.ewsDisablePush === 'function'));
  check('no JavaScript errors', errors.length === 0, errors);
  console.log(ok + ' / ' + (ok + fail));
  await browser.close();
  if (savedSplash !== 'null') php("update_option('ews_pwa_splash_settings', json_decode(base64_decode('" + Buffer.from(savedSplash).toString('base64') + "'), true), false);");
  process.exit(fail ? 1 : 0);
})();
