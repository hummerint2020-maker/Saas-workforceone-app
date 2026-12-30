/* My requests, waiting first, in a real browser (Chromium), 3.31.202 (docs/tasks/requests-waiting-first.md): four widths, left to right and
   right to left, light and dark: nothing scrolls the page sideways and no word is cut; a request opens from the keyboard; "Keep it" goes
   back to Withdraw; "New request" stays on the screen, shrinks going down, and opens its sheet; Withdraw works from the page.
   Seeds emp1's requests (tests/requests_waiting_seed.php) and puts the options back.
   Usage: WP_CLI="wp --path=..." S=<state dir> node tests/requests_waiting_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080) */
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); }
catch (e) { ({ chromium } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const { execFileSync } = require('child_process');
const B = 'http://127.0.0.1:8080';
const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
const run = (...a) => execFileSync(wp[0], wp.slice(1).concat(a), { env: Object.assign({ S: '/tmp' }, process.env) }).toString().trim();
const php = code => run('eval', 'global $wpdb;$p=$wpdb->prefix;' + code);
let ok = 0, fail = 0;
const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
const KEYS = ['my_approvals', 'requests_waiting_first', 'my_requests_leave', 'overtime', 'corrections', 'my_requests_cx_balance', 'dark_mode', 'advances', 'hr_letters'].map(k => 'ews_feature_' + k).concat(['WPLANG']);
const list = '[' + KEYS.map(k => `'${k}'`).join(',') + ']';
const RTL = `$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); file_put_contents($d.'/ews-e2e-rtl-rw.php', '<?php add_action("init", function(){ $GLOBALS["wp_locale"]->text_direction="rtl"; wp_styles()->text_direction="rtl"; });');`;

(async () => {
  run('eval-file', path.join(__dirname, 'e2e_setup.php'));
  const was = php(`$w=['w'=>$wpdb->get_results("SELECT id,approval_mode,active FROM {$p}ews_approval_workflows",ARRAY_A),'t'=>['ews_leave_types'=>$wpdb->get_results("SELECT * FROM {$p}ews_leave_types",ARRAY_A),'ews_leave_balances'=>$wpdb->get_results("SELECT * FROM {$p}ews_leave_balances",ARRAY_A)]];foreach(${list} as $k)$w['o'][$k]=get_option($k,'__absent__');echo base64_encode(serialize($w));`);
  const errors = []; let browser;
  try {
    const ids = JSON.parse(run('eval-file', path.join(__dirname, 'requests_waiting_seed.php')).split('\n').pop());
    php(`foreach(array_diff(${list},['WPLANG','ews_feature_dark_mode']) as $k)update_option($k,1,false);`);
    browser = await chromium.launch();
    const ctx = await browser.newContext({ viewport: { width: 1366, height: 768 }, serviceWorkers: 'block' });
    const page = await ctx.newPage();
    page.on('pageerror', e => { if (!/Transition was aborted/.test(e.message)) errors.push(e.message); });
    await page.goto(B + '/wp-login.php');
    await page.fill('#user_login', 'emp1'); await page.fill('#user_pass', 'emp1pass'); await Promise.all([page.waitForNavigation({ waitUntil: 'commit' }), page.click('#wp-submit')]); await page.waitForLoadState('load');
    const open = async (q = '') => { await page.goto(B + '/app/?ews_view=requests' + q, { waitUntil: 'load' }); await page.waitForTimeout(150); };
    const box = s => page.evaluate(s => { const b = document.querySelector(s).getBoundingClientRect(); return { l: Math.round(b.left), r: Math.round(b.right), t: Math.round(b.top), b: Math.round(b.bottom), w: Math.round(b.width) }; }, s);

    for (const mode of ['ltr', 'rtl', 'dark']) {
      if (mode === 'rtl') php(RTL);
      if (mode === 'dark') php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl-rw.php');update_option('ews_feature_dark_mode',1,false);$u=get_user_by('login','emp1');update_user_meta($u->ID,'ews_app_theme','dark');");
      for (const w of [1366, 1024, 768, 360]) {
        await page.setViewportSize({ width: w, height: 800 }); await open();
        await page.evaluate(() => document.querySelectorAll('.wfo-rw article>details').forEach(d => { d.open = true; }));
        const m = await page.evaluate(() => { window.scrollTo(300, 0); const see = e => e.offsetParent && e.getBoundingClientRect().width > 2;
          const lum = c => { const v = c.match(/[\d.]+/g).slice(0, 3).map(x => { x /= 255; return x <= .03928 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4; }); return .2126 * v[0] + .7152 * v[1] + .0722 * v[2]; };
          const ink = getComputedStyle(document.querySelector('.wfo-rw-tx b')).color, bg = getComputedStyle(document.querySelector('.wfo-rw-card')).backgroundColor, a = lum(ink), b = lum(bg);
          return { dir: getComputedStyle(document.querySelector('.wfo-rw')).direction, side: document.documentElement.scrollWidth - innerWidth, x: Math.round(scrollX), contrast: Math.round((Math.max(a, b) + .05) / (Math.min(a, b) + .05)),
            cut: [...document.querySelectorAll('.wfo-rw-tx b,.wfo-rw-tx small,.wfo-rw-with>span,.wfo-rw .wfo-apv-state,.wfo-rw .wfo-apv-btn,.wfo-rw-bal span,.wfo-rw-bal small,.wfo-rw-dl')].filter(e => see(e) && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline').map(e => e.textContent.trim().slice(0, 40)).slice(0, 5) }; });
        const bal = await box('.wfo-rw-side'), main = await box('.wfo-rw-main'), fab = await box('.wfo-rw-fab');
        check(`${mode} ${w}: no sideways scroll, no word cut, readable`, m.dir === (mode === 'rtl' ? 'rtl' : 'ltr') && m.side <= 0 && m.x === 0 && !m.cut.length && m.contrast >= 7, m);
        check(`${mode} ${w}: the balances ${w > 1000 ? 'beside' : 'above'} the requests; New request at the ${mode === 'rtl' ? 'left' : 'right'} of the screen`,
          (w > 1000 ? (mode === 'rtl' ? bal.r <= main.l : bal.l >= main.r) : bal.b <= main.t + 1) && fab.b <= 800 && (mode === 'rtl' ? fab.l <= 40 : fab.r >= w - 40), { bal, main, fab });
        if (process.env.RW_SHOTS) { await open(); await page.screenshot({ path: `${process.env.RW_SHOTS}/rw-${mode}-${w}.png` }); }
      }
    }
    php("$u=get_user_by('login','emp1');delete_user_meta($u->ID,'ews_app_theme');update_option('ews_feature_dark_mode',0,false);");

    // a phone, by keyboard
    await page.setViewportSize({ width: 390, height: 700 }); await open();
    const card = `[data-req="leave-${ids.leave}"]`;
    check('requests are closed when the page opens', !await page.locator(card + ' .wfo-rw-more').isVisible());
    await page.locator(card + ' summary').first().focus(); await page.keyboard.press('Enter');
    check('Enter opens a request to its levels and Withdraw', await page.locator(card + ' .wfo-apv-path').isVisible() && await page.locator(card + ' .wfo-apv-withdraw>summary').isVisible());
    await page.locator(card + ' .wfo-apv-withdraw>summary').focus(); await page.keyboard.press('Enter'); await page.waitForTimeout(100);
    check('Withdraw asks first, on "Keep it"', await page.locator(card + ' [data-rw-keep]').evaluate(e => e === document.activeElement) && await page.locator(card + ' form button[type=submit]').isVisible());
    await page.keyboard.press('Enter'); await page.waitForTimeout(100);
    check('"Keep it" closes the question and goes back to Withdraw', !await page.locator(card + ' form').isVisible() && await page.locator(card + ' .wfo-apv-withdraw>summary').evaluate(e => e === document.activeElement));

    // New request
    await page.evaluate(() => window.scrollTo(0, 0)); await page.waitForTimeout(300);
    check('the "Add to Home Screen" banner does not cover it', await page.evaluate(() => { const b = document.getElementById('ews-pwa-install'); if (b) b.style.display = 'block'; const f = document.querySelector('.wfo-rw-fab').getBoundingClientRect(), e = document.elementFromPoint(f.left + f.width / 2, f.top + f.height / 2); return !!b && !!e.closest('.wfo-rw-fab'); }));
    const wide = (await box('.wfo-rw-fab')).w;
    await page.mouse.move(195, 300); for (let i = 0; i < 4; i++) { await page.mouse.wheel(0, 150); await page.waitForTimeout(80); } await page.waitForTimeout(350);
    const small = await box('.wfo-rw-fab'), tabs = await box('.wfo-tabbar');
    await page.mouse.wheel(0, -120); await page.waitForTimeout(450);
    check('New request: only its "+" going down, whole again going up, above the tab bar', small.w <= 60 && wide > 120 && (await box('.wfo-rw-fab')).w === wide && small.b <= tabs.t, { wide, small, tabs });
    check('...and it keeps its name for a screen reader', await page.locator('.wfo-rw-fab').getAttribute('aria-label') === 'New request');
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await page.waitForTimeout(400);
    const last = await page.evaluate(() => { const a = [...document.querySelectorAll('.wfo-rw-main>*')].pop().getBoundingClientRect(), f = document.querySelector('.wfo-rw-fab').getBoundingClientRect(); return [Math.round(a.bottom), Math.round(f.top)]; });
    check('at the end of the page it covers nothing', last[0] <= last[1] + 2, last);
    await page.click('.wfo-rw-fab');
    check('it opens the New request sheet', await page.locator('#wfo-new-sheet').isVisible());
    await page.keyboard.press('Escape');

    await open(); await page.locator(card + ' summary').first().click(); await page.locator(card + ' .wfo-apv-withdraw>summary').click();
    await Promise.all([page.waitForNavigation(), page.locator(card + ' form button[type=submit]').click()]);
    check('"Yes, withdraw it" withdraws it: the message, and it is in History', await page.locator('.wfo-apv-toast.is-success').isVisible() && await page.locator('.wfo-rw-rows ' + card).count() === 1 && await page.locator('.wfo-rw-card' + card).count() === 0);
    await Promise.all([page.waitForNavigation(), page.click('.wfo-rw-older')]); await page.waitForTimeout(150);
    check('Show older goes to History, for the keyboard too', await page.evaluate(() => document.activeElement.id === 'wfo-rw-history' && document.getElementById('wfo-rw-history').getBoundingClientRect().top < innerHeight));
    check('no JavaScript errors', errors.length === 0, errors);
  } finally {
    if (browser) await browser.close();
    php(`$w=unserialize(base64_decode('${was}'));foreach($w['o'] as $k=>$v){if($v==='__absent__')delete_option($k);else update_option($k,$v,false);}foreach($w['w'] as $x)$wpdb->update($p.'ews_approval_workflows',['approval_mode'=>$x['approval_mode'],'active'=>$x['active']],['id'=>$x['id']]);@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl-rw.php');$u=get_user_by('login','emp1');delete_user_meta($u->ID,'ews_app_theme');
      foreach(['ews_leave_requests','ews_overtime_requests','ews_early_leave_requests','ews_attendance_corrections','ews_schedule_swaps','ews_hr_letters','ews_salary_advances','ews_advance_instalments','ews_approval_requests','ews_approval_steps'] as $t)$wpdb->query("DELETE FROM {$p}$t");foreach($w['t'] as $t=>$rows){$wpdb->query("DELETE FROM {$p}$t");foreach($rows as $r)$wpdb->insert($p.$t,$r);}$wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'rw%'");
      require_once ABSPATH.'wp-admin/includes/user.php';foreach(['rwmona','rwnour','rwkarim'] as $l)if($u=username_exists($l))wp_delete_user($u);`);
  }
  console.log('\n' + ok + ' passed, ' + fail + ' failed');
  process.exit(fail ? 1 : 0);
})();
