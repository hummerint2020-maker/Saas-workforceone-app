/* Every window of the app on a phone (owner, 2026-12-24; assets/js/workforce-one.js, app-shell.css), in Chromium with a phone's
   keyboard and an iPhone's sliding page acted out: the page behind is held and put back, a finger moves only what scrolls, and the window
   with its close button and its field stays in the part that is seen. The iPhone itself must be tried by hand.
   Usage: WP_CLI="wp --path=..." S=<state dir> node tests/windows_browser.js   (http://127.0.0.1:8080, tests/e2e_setup.php) */
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); }
catch (e) { ({ chromium } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const { execFileSync } = require('child_process');
const B = 'http://127.0.0.1:8080', wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
const setup = () => execFileSync(wp[0], wp.slice(1).concat(['eval-file', path.join(__dirname, 'e2e_setup.php')]), { env: Object.assign({ S: '/tmp' }, process.env) });
const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', code])).toString().trim();
let ok = 0, fail = 0;
const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
(async () => {
  setup();
  // My requests, whose sheets are tried, shows only with My approvals on; put back after.
  const was = php("echo wp_json_encode(get_option('ews_feature_my_approvals',null)); update_option('ews_feature_my_approvals',1,false);");
  const browser = await chromium.launch(), errors = [];
  try {
    const login = async o => { const c = await browser.newContext(Object.assign({ serviceWorkers: 'block' }, o)), p = await c.newPage(); p.setDefaultTimeout(10000); p.on('pageerror', e => { if (!/\/wp-admin\//.test(p.url())) errors.push(p.url() + ' :: ' + e.message); });
      await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'emp1'); await p.fill('#user_pass', 'emp1pass'); await Promise.all([p.waitForNavigation({ waitUntil: 'commit' }), p.click('#wp-submit')]); await p.waitForLoadState('load'); return p; };
    const p = await login({ viewport: { width: 390, height: 800 }, isMobile: true, hasTouch: true });
    const wait = () => p.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(() => setTimeout(r, 260)))));
    const seen = async (h, t) => { await p.evaluate(([h, t]) => { const v = window.visualViewport; if (h) { Object.defineProperty(v, 'height', { value: h, configurable: true }); Object.defineProperty(v, 'offsetTop', { value: t, configurable: true }); } else { delete v.height; delete v.offsetTop; } v.dispatchEvent(new Event('resize')); }, [h, t]); await wait(); };
    // A finger on the element's middle, moved by dy: did the page let it through?
    const drag = (sel, dy, y0 = 500) => p.evaluate(([sel, dy, y0]) => { const t = document.querySelector(sel), at = y => [new Touch({ identifier: 1, target: t, clientX: 90, clientY: y })];
      t.dispatchEvent(new TouchEvent('touchstart', { bubbles: true, cancelable: true, touches: at(y0) })); const m = new TouchEvent('touchmove', { bubbles: true, cancelable: true, touches: at(y0 + dy) }); t.dispatchEvent(m); t.dispatchEvent(new TouchEvent('touchend', { bubbles: true, touches: [] })); return !m.defaultPrevented; }, [sel, dy, y0]);
    const held = () => p.evaluate(() => getComputedStyle(document.body).position === 'fixed');
    const y = () => p.evaluate(() => Math.round(scrollY));
    const tall = () => p.evaluate(() => { const d = document.createElement('div'); d.id = 't-tall'; d.style.height = '1500px'; document.querySelector('.wfo-content').appendChild(d); scrollTo(0, 420); });

    // ---- a form's sheet: New request, then Leave
    await p.goto(B + '/app/?ews_view=requests', { waitUntil: 'load' }); await tall(); await wait();
    const at = await p.evaluate(() => Math.round(document.querySelector('#t-tall').getBoundingClientRect().top));
    check('nothing open: the page is free', !await held() && await y() === 420);
    await p.evaluate(() => window.wfoSheet.open(document.getElementById('wfo-new-sheet'))); await wait();
    check('a sheet open: the page behind is held, and did not jump', await held() && Math.abs(await p.evaluate(() => Math.round(document.querySelector('#t-tall').getBoundingClientRect().top)) - at) < 2);
    await p.evaluate(() => { window.wfoSheet.close(document.getElementById('wfo-new-sheet')); window.wfoSheet.open(document.getElementById('wfo-new-leave')); }); await wait();
    check('one sheet after another: still held', await held());
    const box = async s => p.locator(s).boundingBox();
    const D = '#wfo-new-leave';
    const F = D + ' :is(textarea,input[type=text],input[type=date]) >> visible=true';
    const field = p.locator(F).last();
    await field.focus(); await seen(460, 0);
    let d = await box(D), f = await field.boundingBox();
    check('the keyboard up: the sheet ends above it, its top is seen, the field too', d.y >= 10 && d.y + d.height <= 461 && f.y >= d.y && f.y + f.height <= 460, [d, f]);
    await seen(460, 340); d = await box(D); f = await field.boundingBox();
    check('...and when the iPhone slides the page', d.y >= 350 && d.y + d.height <= 801 && f.y >= d.y && f.y + f.height <= 800, [d, f]);
    if (process.env.WIN_SHOTS) await p.screenshot({ path: process.env.WIN_SHOTS + '/win-leave.png' });
    await p.evaluate(s => { document.querySelector(s).scrollTop = 0; }, D);
    check('a finger down at the top of the sheet moves nothing, up scrolls it', !await drag(D + ' .wfo-sheet-body', 60) && await drag(D + ' .wfo-sheet-body', -60));
    await p.evaluate(s => { const e = document.querySelector(s); e.scrollTop = e.scrollHeight; }, D);
    check('...at its end the other way round', await drag(D + ' .wfo-sheet-body', 60) && !await drag(D + ' .wfo-sheet-body', -60));
    check('a first wobble does not stop the swipe; the dimmed part above the sheet moves nothing', await drag(D + ' .wfo-sheet-body', -2) && !await drag(D, 60, 100));
    // A text longer than its box: the sheet brings the box into sight, the text inside does not jump.
    await seen(0); const area = p.locator(D + ' textarea').last(); await area.fill('line\n'.repeat(40)); await area.evaluate(e => { e.scrollTop = 0; e.blur(); }); await p.evaluate(s => { document.querySelector(s).scrollTop = 0; }, D);
    await area.evaluate(e => e.focus({ preventScroll: true })); await seen(460, 340); f = await area.boundingBox();
    check('a long text: its box is brought into sight, the text stays', f.y + f.height <= 801 && await area.evaluate(e => e.scrollTop) === 0, f);
    await seen(0); d = await box(D);
    check('the keyboard closed: at the bottom as before', Math.abs(d.y + d.height - 800) < 2 && !await p.evaluate(() => document.documentElement.classList.contains('wfo-kb')), d);
    await p.evaluate(s => window.wfoSheet.close(document.querySelector(s)), D); await wait();
    check('closed: the page is free, where it was', !await held() && await y() === 420 && Math.abs(await p.evaluate(() => Math.round(document.querySelector('#t-tall').getBoundingClientRect().top)) - at) < 2, await y());
    check('...and scrolls', await p.evaluate(() => { scrollTo(0, 100); return scrollY === 100; }));

    // ---- the More menu, and a page picked in it
    await p.evaluate(() => scrollTo(0, 420)); await p.locator('[data-wfo-more-open]').first().click(); await wait();
    check('the More menu: held, a finger on what is behind moves nothing', await held() && !await drag('#wfo-more', -60));
    await p.evaluate(() => window.wfoPage.toTop()); check('...a page picked in it shows from its top', await p.evaluate(() => document.body.style.top === '0px'));
    await p.locator('[data-wfo-more-close]').first().click(); await wait(); check('...closed: free', !await held());

    // ---- the older windows: My Profile's password
    await p.goto(B + '/app/?ews_view=profile', { waitUntil: 'load' });
    if (await p.locator('#ews-open-password').count()) {
      await p.evaluate(() => document.getElementById('ews-open-password').click()); await wait();
      const pw = p.locator('#ews-password-modal input[type=password]').last(); await pw.focus(); await seen(460, 340);
      const m = await box('#ews-password-modal .ews-profile-modal'); f = await pw.boundingBox();
      check('the password window: held, and all of it is where it is seen', await held() && m.y >= 340 && m.y + m.height <= 801 && f.y + f.height <= 800, [m, f]);
      if (process.env.WIN_SHOTS) await p.screenshot({ path: process.env.WIN_SHOTS + '/win-password.png' });
      await seen(0); await p.evaluate(() => document.getElementById('ews-close-password').click()); await wait(); check('...closed: free', !await held());
    } else check('My Profile has its password window', false);

    // ---- the bar of the browser hidden: a window is placed against more than the page's own height
    await p.goto(B + '/app/?ews_view=requests', { waitUntil: 'load' }); await p.evaluate(() => { Object.defineProperty(document.documentElement, 'clientHeight', { value: 730, configurable: true }); window.wfoSheet.open(document.getElementById('wfo-new-leave')); }); await wait();
    await field.focus(); await seen(460, 0); d = await box(D);
    check('the browser\'s bar hidden: the sheet still ends above the keyboard', d.y + d.height <= 461, d);

    // ---- a computer is left as it was
    const c = await login({ viewport: { width: 1280, height: 800 } }); await c.goto(B + '/app/?ews_view=requests', { waitUntil: 'load' });
    await c.evaluate(() => window.wfoSheet.open(document.getElementById('wfo-new-sheet'))); await c.waitForTimeout(150);
    check('on a computer the page is not fixed', await c.evaluate(() => getComputedStyle(document.body).position) !== 'fixed');
    check('no JavaScript errors', errors.length === 0, errors);
  } finally {
    await browser.close();
    php(`$o=json_decode('${was}',true); $o===null?delete_option('ews_feature_my_approvals'):update_option('ews_feature_my_approvals',$o,false);`);
  }
  console.log(`\n${ok} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
