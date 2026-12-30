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
      if (el.closest('script,style,noscript,template,.wfo-profile-theme')) continue;   // the Appearance card is new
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
    await page.fill('#user_login', user); await page.fill('#user_pass', pass); await Promise.all([page.waitForNavigation({ waitUntil: 'commit' }), page.click('#wp-submit')]);
    await page.waitForLoadState('load');
    return page;
  };
  const snap = async (page, url, rtl) => {
    await page.goto(url, { waitUntil: 'load' });
    if (rtl) await page.evaluate(() => { document.documentElement.dir = 'rtl'; });
    // Animations (the Sign In button's pulse) would be caught at different moments.
    await page.addStyleTag({ content: '*,*::before,*::after{animation:none!important;transition:none!important}' });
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

  // Dark: no light boxes left and text that reads, on every view. A box is "light" when its own background is light and it is
  // bigger than a small chip; text is checked against the first background behind it that is not transparent.
  const DARK_PROBE = () => {
    const parse = (c) => { const m = c.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,/]+/).filter(Boolean).map(Number); return { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 }; };
    const lum = (c) => { const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }; return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b); };
    const ratio = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
    const bgOf = (el) => { for (let e = el; e; e = e.parentElement) { const cs = getComputedStyle(e); if (cs.backgroundImage !== 'none' && /gradient/.test(cs.backgroundImage)) return null; const c = parse(cs.backgroundColor); if (c && c.a > 0.5) return c; } return parse(getComputedStyle(document.body).backgroundColor); };
    const name = (el) => el.tagName.toLowerCase() + (el.className && typeof el.className === 'string' ? '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.') : '');
    const light = [], low = [];
    for (const el of document.querySelectorAll('body *')) {
      const r = el.getBoundingClientRect(); if (!r.width || !r.height) continue;
      const cs = getComputedStyle(el); if (cs.visibility === 'hidden' || cs.display === 'none' || el.closest('[hidden],svg,img,video,canvas,.wfo-occ')) continue;
      const bg = parse(cs.backgroundColor);
      // The highlight colour (the brand's yellow buttons) is meant to stay bright.
      const hl = parse(getComputedStyle(el).getPropertyValue('--wfo-hl').trim().replace(/^#(..)(..)(..)$/, (m, a, b, c) => 'rgb(' + [a, b, c].map(x => parseInt(x, 16)).join(',') + ')'));
      const isHl = hl && bg && hl.r === bg.r && hl.g === bg.g && hl.b === bg.b;
      if (bg && bg.a > 0.5 && lum(bg) > 0.6 && !isHl && r.width * r.height > 2500) light.push(name(el));
      const own = [...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim());
      if (own && cs.opacity !== '0') { const b = bgOf(el), c = parse(cs.color); if (b && c && ratio(c, b) < 3) low.push(name(el) + ' ' + ratio(c, b).toFixed(1) + ' "' + el.textContent.trim().slice(0, 30) + '"'); }
    }
    return { light: [...new Set(light)], low: [...new Set(low)], bg: getComputedStyle(document.body).backgroundColor };
  };
  const darkCheck = async (user, pass, vs) => {
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, colorScheme: 'dark', serviceWorkers: 'block' });
    const page = await login(ctx, user, pass);
    const errors = []; page.on('pageerror', e => /reading 'serialize'/.test(e.message) || errors.push(e.message));   // wp-admin/js/user-profile.min.js on the dashboard, before dark mode too
    for (const v of vs) {
      await page.goto(B + '/app/?ews_view=' + encodeURIComponent(v), { waitUntil: 'load' });
      await page.waitForTimeout(150);
      const r = await page.evaluate(DARK_PROBE);
      check('dark ' + user + ' ' + v + ': no light boxes', r.light.length === 0, r.light.slice(0, 12));
      check('dark ' + user + ' ' + v + ': text reads (3 : 1 or more)', r.low.length === 0, r.low.slice(0, 12));
    }
    check('dark ' + user + ': no JavaScript errors', errors.length === 0, errors);
    await ctx.close();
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
      if (process.env.DARK) {
        php("update_option('ews_feature_dark_mode',1,false); $u=get_user_by('login','" + user + "'); delete_user_meta($u->ID,'ews_app_theme');");
        await darkCheck(user, pass, vs);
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
