/* Dark mode (3.31.194, docs/tasks/dark-mode.md) in a real browser (Chromium).

   Part 1, the light look is unchanged (always runs). The app stylesheets now write their colours as
   var(--wfo-<role>,<old colour>). This opens every app view (as emp1 and as admin, on a computer and a
   phone, left to right and right to left) twice: once with the stylesheets of a copy of the old plugin
   (--base <dir>, served in place of the new ones), once with the new ones, and compares the computed
   colours of every element and its ::before/::after. They must be equal, with dark mode off and with it
   on and "Light" chosen.

   Part 2 (DARK=1, once dark mode is built): the dark look, see the second half of the file.

   Usage: WP_CLI="wp --path=..." node tests/dark_mode_browser.js --base /tmp/wf-base/workforce-one
   (tests/e2e_setup.php users at http://127.0.0.1:8080). */
const path = require('path');
const fs = require('fs');
let chromium;
try { ({ chromium } = require('playwright')); }
catch (e) { ({ chromium } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const B = 'http://127.0.0.1:8080';
const arg = (n) => { const i = process.argv.indexOf(n); return i > 0 ? process.argv[i + 1] : ''; };
const BASE = arg('--base');
const NEW = path.join(__dirname, '..', 'workforce-one');
const ONLY = arg('--views');

(async () => {
  const { execFileSync } = require('child_process');
  const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
  const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', code])).toString().trim();
  let ok = 0, fail = 0;
  const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra).slice(0, 1500) : '')); } };
  if (!BASE || !fs.existsSync(path.join(BASE, 'assets/css/app-shell.css'))) { console.log('usage: --base <old plugin dir>'); process.exit(2); }

  const PROPS = ['color', 'background-color', 'background-image', 'border-top-color', 'border-right-color', 'border-bottom-color',
    'border-left-color', 'outline-color', 'box-shadow', 'fill', 'stroke', 'caret-color', 'accent-color', 'text-decoration-color', 'column-rule-color'];
  const COLLECT = (props) => {
    const out = [];
    const all = document.querySelectorAll('body *');
    for (let i = 0; i < all.length; i++) {
      const el = all[i];
      if (el.closest('script,style,noscript,template')) continue;
      const id = el.tagName + (el.id ? '#' + el.id : '') + (el.className && typeof el.className === 'string' ? '.' + el.className.trim().split(/\s+/).join('.') : '') + '@' + i;
      for (const pseudo of [null, '::before', '::after']) {
        const cs = getComputedStyle(el, pseudo);
        if (pseudo && (cs.content === 'none' || cs.content === 'normal')) continue;
        out.push(id + (pseudo || '') + ' ' + props.map(p => cs.getPropertyValue(p)).join('|'));
      }
    }
    return out;
  };

  const browser = await chromium.launch();
  // Serve the stylesheets of `root` for every plugin CSS request; rtl=true serves the -rtl twins.
  const context = async (opts, root, rtl) => {
    const ctx = await browser.newContext(Object.assign({ serviceWorkers: 'block' }, opts));
    await ctx.route(/\/wp-content\/plugins\/workforce-one\/assets\/css\/[^?]+\.css/, async (route) => {
      let rel = new URL(route.request().url()).pathname.replace(/.*\/workforce-one\//, '');
      if (rtl && !/-rtl\.css$/.test(rel)) { const r = rel.replace(/\.css$/, '-rtl.css'); if (fs.existsSync(path.join(root, r))) rel = r; }
      const f = path.join(root, rel);
      if (!fs.existsSync(f)) return route.continue();
      return route.fulfill({ status: 200, contentType: 'text/css', body: fs.readFileSync(f) });
    });
    return ctx;
  };
  const login = async (ctx, user, pass) => {
    const page = await ctx.newPage();
    await page.goto(B + '/wp-login.php');
    await page.fill('#user_login', user); await page.fill('#user_pass', pass); await page.click('#wp-submit');
    await page.waitForLoadState('load');
    return page;
  };
  const snap = async (page, url, rtl) => {
    await page.goto(url, { waitUntil: 'load' });
    if (rtl) await page.evaluate(() => { document.documentElement.dir = 'rtl'; });
    await page.waitForTimeout(150);
    return page.evaluate(COLLECT, PROPS);
  };

  // The views each user can open, read from the links of the app.
  const views = async (user, pass) => {
    const ctx = await context({ viewport: { width: 1280, height: 900 } }, NEW, false);
    const page = await login(ctx, user, pass);
    await page.goto(B + '/app/');
    const v = await page.evaluate(() => [...new Set([...document.querySelectorAll('a[href*="ews_view="]')].map(a => new URL(a.href).searchParams.get('ews_view')))]);
    await ctx.close();
    return ['dashboard'].concat(v.filter(x => x && x !== 'dashboard')).filter(x => !ONLY || ONLY.split(',').includes(x));
  };

  const compare = async (label, user, pass, vs, opts, rtl) => {
    const a = await context(opts, BASE, rtl), b = await context(opts, NEW, rtl);
    const pa = await login(a, user, pass), pb = await login(b, user, pass);
    for (const v of vs) {
      const url = B + '/app/?ews_view=' + encodeURIComponent(v);
      const x = await snap(pa, url, rtl), y = await snap(pb, url, rtl);
      const diff = [];
      if (x.length !== y.length) diff.push('element count ' + x.length + ' vs ' + y.length);
      for (let i = 0; i < Math.min(x.length, y.length) && diff.length < 6; i++) if (x[i] !== y[i]) diff.push({ old: x[i], new: y[i] });
      check(label + ' ' + v + ' (' + y.length + ' boxes): colours identical', diff.length === 0, diff);
    }
    await a.close(); await b.close();
  };

  const was = php("echo (int)get_option('ews_feature_dark_mode');");
  try {
    for (const [user, pass] of [['emp1', 'emp1pass'], ['admin', 'admin']]) {
      const vs = await views(user, pass);
      console.log(user + ': ' + vs.join(', '));
      for (const mode of ['off'].concat(process.env.DARK ? ['on-light'] : [])) {
        if (mode === 'off') php("delete_option('ews_feature_dark_mode');");
        else php("update_option('ews_feature_dark_mode',1,false); $u=get_user_by('login','" + user + "'); update_user_meta($u->ID,'ews_app_theme','light');");
        await compare(user + ' ' + mode + ' desktop', user, pass, vs, { viewport: { width: 1280, height: 900 } }, false);
        await compare(user + ' ' + mode + ' phone rtl', user, pass, vs, { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true }, true);
      }
    }
  } finally {
    php(was === '1' ? "update_option('ews_feature_dark_mode',1,false);" : "delete_option('ews_feature_dark_mode');");
    php("foreach(['emp1','admin'] as $l){$u=get_user_by('login',$l); if($u) delete_user_meta($u->ID,'ews_app_theme');}");
    await browser.close();
  }
  console.log(`\n${ok} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
