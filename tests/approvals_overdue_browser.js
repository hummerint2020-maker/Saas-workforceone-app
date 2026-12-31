/* My approvals, overdue first, in a real browser (Chromium), 3.31.203 (docs/tasks/approvals-overdue-first.md): four widths, left to right and
   right to left, light and dark: nothing scrolls the page sideways and no word is cut; Reject asks inside the card (Keep it, Escape, a
   reason where one is needed, one note only, sent once, no second dialog); Select across the sections, with the number on the button; the
   last decisions open from the keyboard; without JavaScript every card still decides.
   Seeds its own people and requests (tests/approvals_overdue_seed.php), removes them and puts the options back.
   Usage: WP_CLI="wp --path=..." S=<state dir> node tests/approvals_overdue_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080)
   AO_SHOTS=<dir> also saves screenshots. */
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
const RTL = `$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); file_put_contents($d.'/ews-e2e-rtl-ao.php', '<?php add_action("init", function(){ $GLOBALS["wp_locale"]->text_direction="rtl"; wp_styles()->text_direction="rtl"; });');`;
const TABLES = "['ews_approval_workflows','ews_approval_workflow_steps','ews_leave_types','ews_leave_balances','ews_employee_relationships']";

(async () => {
  run('eval-file', path.join(__dirname, 'e2e_setup.php'));
  const was = php(`$w=['o'=>$wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE (option_name LIKE 'ews\\\\_%' AND option_name NOT LIKE '%transient%')",ARRAY_A)];foreach(${TABLES} as $t)$w['t'][$t]=$wpdb->get_results("SELECT * FROM {$p}$t",ARRAY_A);$f=getenv('S').'/ao_browser.ser';file_put_contents($f,serialize($w));echo $f;`).split('\n').pop();
  const errors = []; let browser;
  try {
    const seed = () => JSON.parse(run('eval-file', path.join(__dirname, 'approvals_overdue_seed.php')).split('\n').pop());
    seed();
    php("update_option('ews_feature_approvals_overdue_first',1,false);update_option('ews_approval_reject_note',['overtime'=>1],false);delete_option('ews_confirm_global');delete_option('ews_confirmation_actions');");   // the "Are you sure?" dialogs as they come
    browser = await chromium.launch();
    const login = async js => {
      const ctx = await browser.newContext({ viewport: { width: 1366, height: 800 }, serviceWorkers: 'block', javaScriptEnabled: js });
      const p = await ctx.newPage(); p.setDefaultTimeout(8000);
      await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'aomona'); await p.fill('#user_pass', 'aomonapass'); await Promise.all([p.waitForNavigation({ waitUntil: 'commit' }), p.click('#wp-submit')]); await p.waitForLoadState('load');
      return p;
    };
    const page = await login(true);
    page.on('pageerror', e => { if (!/Transition was aborted/.test(e.message) && !/wp-(admin|includes)\/js/.test(e.stack || '')) errors.push(e.message); });   // WordPress's own profile page, left while it loads, is not ours
    const posts = []; page.on('request', r => { if (r.method() === 'POST' && /admin-post\.php/.test(r.url())) posts.push(r.postData() || ''); });
    const open = async (q = '') => { await page.goto(B + '/app/?ews_view=approvals' + q, { waitUntil: 'load' }); await page.waitForTimeout(150); };
    const card = name => page.locator('.wfo-ao-card', { has: page.locator('b', { hasText: name }) });

    // a tall and a wide photo stay inside their square, on a card and in the last decisions (owner, 2026-12-22, a screenshot)
    await page.route('**/ao-photo-*.svg', r => { const [w, h] = /tall/.test(r.request().url()) ? [600, 1100] : [1100, 600]; r.fulfill({ contentType: 'image/svg+xml', body: `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}"><rect width="${w}" height="${h}" fill="#c63"/></svg>` }); });
    php(`foreach(['aokarim'=>'tall','aosalma'=>'wide','aoomar'=>'tall','aodina'=>'wide'] as $u=>$k)$wpdb->update($p.'ews_employees',['profile_image_type'=>'photo','profile_image_url'=>'${B}/ao-photo-'.$k.'.svg'],['domain_name'=>$u]);`);
    await page.setViewportSize({ width: 390, height: 760 }); await open(); await page.waitForTimeout(200);
    const pics = await page.evaluate(() => [...document.querySelectorAll('.wfo-ao-av img')].map(i => { const a = i.getBoundingClientRect(), b = i.parentElement.getBoundingClientRect(); return [i.naturalWidth > 0, Math.round(a.width), Math.round(a.height), Math.round(a.top - b.top), Math.round(a.left - b.left), !!i.closest('[data-decision]')]; }));
    check('photos of any shape fill their square and no more, on the cards and in the last decisions', pics.length >= 5 && pics.some(x => x[5]) && pics.some(x => !x[5]) && pics.every(x => x[0] && x[1] === 42 && x[2] === 42 && !x[3] && !x[4]), pics);
    if (process.env.AO_SHOTS) await page.screenshot({ path: `${process.env.AO_SHOTS}/ao-photos.png`, fullPage: true });

    for (const mode of ['ltr', 'rtl', 'dark']) {
      if (mode === 'rtl') php(RTL);
      if (mode === 'dark') php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl-ao.php');update_option('ews_feature_dark_mode',1,false);$u=get_user_by('login','aomona');update_user_meta($u->ID,'ews_app_theme','dark');");
      for (const w of [1366, 1024, 768, 360]) {
        await page.setViewportSize({ width: w, height: 800 }); await open();
        if (process.env.AO_SHOTS) await page.screenshot({ path: `${process.env.AO_SHOTS}/ao-${mode}-${w}.png`, fullPage: true });
        const flat = await page.evaluate(() => { const hit = (a, b) => { const x = a.getBoundingClientRect(), y = b.getBoundingClientRect(); return x.width && y.width && x.left < y.right - 1 && y.left < x.right - 1 && x.top < y.bottom - 1 && y.top < x.bottom - 1; };
          return [...document.querySelectorAll('.wfo-ao-foot')].filter(f => { const s = f.querySelector('summary'); return s && [...f.querySelectorAll('.wfo-ao-acts>*')].some(b => hit(s, b)); }).length; });
        await page.evaluate(() => document.querySelectorAll('.wfo-ao details').forEach(d => { d.open = true; }));
        const m = await page.evaluate(() => { window.scrollTo(300, 0); const see = e => e.offsetParent && e.getBoundingClientRect().width > 2;
          const lum = c => { const v = c.match(/[\d.]+/g).slice(0, 3).map(x => { x /= 255; return x <= .03928 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4; }); return .2126 * v[0] + .7152 * v[1] + .0722 * v[2]; };
          const ink = getComputedStyle(document.querySelector('.wfo-ao-who b')).color, bg = getComputedStyle(document.querySelector('.wfo-ao-card')).backgroundColor, a = lum(ink), b = lum(bg), side = document.querySelector('.wfo-ao-side').getBoundingClientRect(), main = document.querySelector('.wfo-ao-main').getBoundingClientRect();
          return { dir: getComputedStyle(document.querySelector('.wfo-ao')).direction, side: document.documentElement.scrollWidth - innerWidth, x: Math.round(scrollX), contrast: Math.round((Math.max(a, b) + .05) / (Math.min(a, b) + .05)),
            place: side.bottom <= main.top + 1 ? 'above' : (side.left >= main.right ? 'right' : (side.right <= main.left ? 'left' : 'over')), small: [...document.querySelectorAll('.wfo-ao-acts>*,.wfo-ao-more>summary')].filter(e => see(e) && e.getBoundingClientRect().height < 43.5).length,
            cut: [...document.querySelectorAll('.wfo-ao-who b,.wfo-ao-who small,.wfo-ao-what>*,.wfo-ao-sig li:not(.is-quote) span,.wfo-ao-wait,.wfo-ao .wfo-apv-btn,.wfo-ao-facts dd,.wfo-ao-kinds span')].filter(e => see(e) && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline').map(e => e.textContent.trim().slice(0, 40)).slice(0, 5) }; });
        check(`${mode} ${w}: no sideways scroll, no word cut, readable, buttons big enough and apart`, m.dir === (mode === 'rtl' ? 'rtl' : 'ltr') && m.side <= 0 && m.x === 0 && !m.cut.length && m.contrast >= 7 && !m.small && !flat, [m, flat]);
        check(`${mode} ${w}: the kinds ${w > 1000 ? 'beside' : 'above'} the requests`, m.place === (w > 1000 ? (mode === 'rtl' ? 'left' : 'right') : 'above'), m.place);
      }
    }
    php("$u=get_user_by('login','aomona');delete_user_meta($u->ID,'ews_app_theme');update_option('ews_feature_dark_mode',0,false);");

    // ---- Reject, on a phone, by keyboard
    await page.setViewportSize({ width: 390, height: 760 }); await open();
    const karim = card('Karim Adel'), salma = card('Salma Nabil');
    await karim.locator('.wfo-ao-more>summary').click(); await karim.locator('[data-ao-note]').fill('Too many away');
    await karim.locator('[data-ao-reject]').focus(); await page.keyboard.press('Enter'); await page.waitForTimeout(100);
    check('Reject opens its question in the card and sends nothing; the note already written is there, under the cursor', posts.length === 0 && await karim.locator('[data-ao-panel]').isVisible() && !await karim.locator('.wfo-ao-foot').isVisible()
      && await karim.locator('[data-ao-why]').evaluate(e => e === document.activeElement && e.value === 'Too many away'));
    check('...one note field is live', await karim.locator('form').evaluate(f => new FormData(f).getAll('note').length) === 1);
    if (process.env.AO_SHOTS) await page.screenshot({ path: `${process.env.AO_SHOTS}/ao-reject.png` });
    await karim.locator('[data-ao-keep]').click();
    check('Keep it closes it and goes back to Reject; the note is as it was', !await karim.locator('[data-ao-panel]').isVisible() && await karim.locator('[data-ao-reject]').evaluate(e => e === document.activeElement && e.getAttribute('aria-expanded') === 'false') && await karim.locator('[data-ao-note]').inputValue() === 'Too many away'
      && await karim.locator('form').evaluate(f => new FormData(f).getAll('note').length) === 1);
    await karim.locator('[data-ao-reject]').click(); await karim.locator('[data-ao-why]').fill('You were late three times'); await karim.locator('[data-ao-keep]').click();
    check('what was written about rejecting is not sent with Approve', JSON.stringify(await karim.locator('form').evaluate(f => new FormData(f).getAll('note'))) === '["Too many away"]');
    await karim.locator('[data-ao-reject]').click();
    check('...and is still there if Reject is pressed again', await karim.locator('[data-ao-why]').inputValue() === 'You were late three times');
    await salma.locator('[data-ao-reject]').click();
    check('one question at a time', !await karim.locator('[data-ao-panel]').isVisible() && await salma.locator('[data-ao-panel]').isVisible());
    await page.keyboard.press('Escape');
    check('Escape closes it', !await salma.locator('[data-ao-panel]').isVisible());
    await salma.locator('[data-ao-reject]').click(); await salma.locator('[data-ao-go]').click(); await page.waitForTimeout(150);
    check('a type that needs a reason asks for it and sends nothing', posts.length === 0 && await salma.locator('[data-ao-err]').isVisible() && await salma.locator('[data-ao-why]').getAttribute('aria-invalid') === 'true' && await page.locator('#ews-action-confirm-modal').count() === 0);
    await salma.locator('[data-ao-why]').fill('Not agreed before the day');
    check('...writing it clears the message', !await salma.locator('[data-ao-err]').isVisible());
    await Promise.all([page.waitForNavigation(), salma.locator('[data-ao-go]').evaluate(b => { b.click(); b.click(); })]);
    check('two presses send it once, with no second dialog', posts.length === 1 && /reject/.test(posts[0]) && await page.locator('#ews-action-confirm-modal').count() === 0, posts.length);
    const first = page.locator('[data-decision]').first();
    check('it is on top of the last decisions, with the reason', await salma.count() === 0 && /Salma Nabil/.test(await first.innerText()) && /Rejected/.test(await first.innerText()));
    await first.locator('summary').focus(); await page.keyboard.press('Enter');
    check('...which opens from the keyboard', await first.getByText('Not agreed before the day').isVisible());
    const youssef = card('Youssef Hany');
    await open(); posts.length = 0; await youssef.getByRole('button', { name: 'Decline' }).click();   // opened again: the result's own message is over the page await page.waitForTimeout(150);
    check('declining a colleague asks as before', posts.length === 0 && await page.locator('#ews-action-confirm-modal').isVisible());
    await page.locator('.ews-ux-cancel').click();

    // ---- several at once
    await open(); await karim.locator('[data-ao-reject]').click();
    await page.locator('[data-apv-select]').click(); await page.waitForTimeout(80);
    check('Select closes an open question; the boxes show, not on a swap asked of her, whose own buttons stay', !await karim.locator('[data-ao-panel]').isVisible() && await karim.locator('[data-apv-pick]').isVisible() && await youssef.locator('[data-apv-pick]').count() === 0
      && await youssef.getByRole('button', { name: 'Accept' }).isVisible() && !await karim.locator('.wfo-ao-acts').isVisible());
    await karim.locator('[data-apv-pick]').check(); await card('Mostafa Ali').locator('[data-apv-pick]').check();
    const bar = await page.evaluate(() => { const b = document.querySelector('[data-apv-bulk]').getBoundingClientRect(), t = document.querySelector('.wfo-tabbar').getBoundingClientRect(); return [Math.round(b.bottom), Math.round(t.top || innerHeight), document.querySelector('[data-apv-bulk-go]').textContent]; });
    check('the button says how many, above the tab bar', bar[2] === 'Approve 2' && bar[0] <= bar[1], bar);
    if (process.env.AO_SHOTS) await page.screenshot({ path: `${process.env.AO_SHOTS}/ao-select.png` });
    await page.waitForTimeout(1100);   // decisions are kept to the second: the rejection above must not share it with these two
    await Promise.all([page.waitForURL(/apv_bulk=/), page.locator('[data-apv-bulk-go]').click()]);
    check('both are approved: the message, and both are in the last decisions', /2 requests approved/.test(await page.locator('.wfo-apv-toast').innerText()) && await karim.count() === 0 && (await page.locator('[data-decision]').allInnerTexts()).slice(0, 2).every(t => /Karim Adel|Mostafa Ali/.test(t)), await page.locator('.wfo-apv-toast').allInnerTexts());
    await Promise.all([page.waitForNavigation(), page.getByRole('link', { name: 'Show older' }).click()]); await page.waitForTimeout(150);
    check('Show older goes to the decisions, for the keyboard too', await page.evaluate(() => document.activeElement.id === 'wfo-ao-last'));

    // ---- no JavaScript
    seed(); const bare = await login(false);
    await bare.goto(B + '/app/?ews_view=approvals');
    await bare.evaluate(() => { const s = document.getElementById('ews-pwa-splash'); if (s) s.remove(); });   // the app's splash waits for a script on every page
    const dina = bare.locator('.wfo-ao-card', { has: bare.locator('b', { hasText: 'Dina Sami' }) });
    await dina.locator('.wfo-ao-more>summary').click(); await dina.locator('[data-ao-note]').fill('Not in that day');
    await dina.locator('[data-ao-reject]').click(); await bare.waitForLoadState('load');
    check('without JavaScript Reject sends the card with the note of its Details', await dina.count() === 0 && /Dina Sami/.test(await bare.locator('[data-decision]').first().innerText()));
    check('no JavaScript errors', errors.length === 0, errors);
  } finally {
    if (browser) await browser.close();
    php(`$w=unserialize(file_get_contents('${was}'));$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%' AND option_name NOT LIKE '%transient%'");foreach($w['o'] as $r)$wpdb->insert($wpdb->options,$r);@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl-ao.php');
      foreach(['ews_leave_requests','ews_overtime_requests','ews_early_leave_requests','ews_attendance_corrections','ews_schedule_swaps','ews_salary_advances','ews_hr_letters','ews_approval_requests','ews_approval_steps','ews_approval_substitutes','ews_schedule_change_requests','ews_schedule_change_days','ews_leave_changes'] as $t)if($wpdb->get_var("SHOW TABLES LIKE '{$p}$t'"))$wpdb->query("DELETE FROM {$p}$t");
      foreach($w['t'] as $t=>$rows){$wpdb->query("DELETE FROM {$p}$t");foreach($rows as $r)$wpdb->insert($p.$t,$r);}$wpdb->query("DELETE FROM {$p}ews_schedule WHERE employee_id IN (SELECT id FROM {$p}ews_employees WHERE domain_name LIKE 'ao%')");$wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'ao%'");
      require_once ABSPATH.'wp-admin/includes/user.php';foreach($wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login REGEXP '^ao(mona|sami|nour|sara|karim|salma|youssef|omar|dina|hana|mostafa|laila|gone)$'") as $u)wp_delete_user((int)$u);wp_cache_flush();`);
  }
  console.log('\n' + ok + ' passed, ' + fail + ' failed');
  process.exit(fail ? 1 : 0);
})();
