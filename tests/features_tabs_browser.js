/* Feature Configuration, the new layout (3.31.185, docs/tasks/features-page-ui.md) in a real browser (Chromium):
   - off by default: the classic page, with its one-line offer; the offer switches it on (Audit Log);
   - tabs by click and keyboard, a link to a card opens its tab, search in English and Arabic;
   - a Save per card: saved without leaving the page, the summary and the tab counts follow, unsaved changes marked and warned of;
   - a wrong value: the field in red, nothing saved; offline mode depending on Attendance Corrections: the confirmation inside the
     page (no browser box), Cancel saves nothing, Confirm turns both off and the Offline Mode card shows it without a reload;
   - changed by someone else meanwhile: refused, "Load the saved values"; an expired nonce is renewed and the save goes through;
   - a Settings manager who is not a site administrator: admin-only cards are view-only;
   - without JavaScript every card is shown and its Save comes back to it; Arabic on a phone: right to left, no sideways scroll.
   No JavaScript errors. Puts every setting it changes back.
   Usage: WP_CLI="wp --path=..." node tests/features_tabs_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080)
   FT_SHOTS=<dir> also saves screenshots. */
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); }
catch (e) { ({ chromium } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const B = 'http://127.0.0.1:8080';
const PAGE = B + '/wp-admin/admin.php?page=ews31-features';
const SHOTS = process.env.FT_SHOTS || '';
let loads = 0;   // a new query string each time: a link that changes only the # part does not load the page again
(async () => {
  const { execFileSync } = require('child_process');
  const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
  const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', code])).toString().trim();
  const opt = name => JSON.parse(php(`echo wp_json_encode(get_option('${name}',null));`));
  let ok = 0, fail = 0;
  const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
  const shot = async (page, name) => { if (SHOTS) await page.screenshot({ path: SHOTS + '/ftabs-' + name + '.png' }); };

  // Every option a section writes, and the layout switch, are put back at the end.
  const saved = php(`$o=[]; foreach(\\WorkforceOne\\Settings\\FeatureSections::all() as $s) foreach($s['options'] as $n) $o[$n]=get_option($n,null);
    foreach(['ews_feature_features_tabs','ews_feature_my_approvals'] as $n) $o[$n]=get_option($n,null); echo base64_encode(serialize($o));`);
  const restore = () => php(`foreach(unserialize(base64_decode('${saved}')) as $n=>$v){ if($v===null) delete_option($n); else update_option($n,$v,false); }
    $u=username_exists('ftmgr'); if($u){ require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($u); }
    update_user_meta(get_user_by('login','admin')->ID,'locale',''); @unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl.php');`);
  php(`delete_option('ews_feature_features_tabs'); update_option('ews_feature_tasks',0,false); update_option('ews_feature_overtime',0,false);
    update_option('ews_early_leave_max_minutes',120,false); update_option('ews_early_leave_monthly_minutes',240,false); delete_option('ews_offline_mode');
    global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}ews_audit_log WHERE action IN ('features_layout_update','feature_setting_update')");`);

  const browser = await chromium.launch();
  const errors = [];
  const watch = p => { p.on('pageerror', e => errors.push(e.message)); p.on('console', m => { if (m.type() === 'error' && !/gravatar|ERR_TUNNEL|ERR_PROXY|Failed to load resource/.test(m.text())) errors.push(m.text()); }); };
  const login = async (ctx, user, pass) => { const p = await ctx.newPage(); watch(p); await p.goto(B + '/wp-login.php'); await p.fill('#user_login', user); await p.fill('#user_pass', pass); await Promise.all([p.waitForNavigation({ waitUntil: 'commit' }), p.click('#wp-submit')]); await p.waitForLoadState(); return p; };
  try {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const p = await login(ctx, 'admin', 'admin');

    // ------------------------------------------------------------ off by default, the offer
    await p.goto(PAGE);
    check('off by default: the classic page (one Save at the bottom, no tabs)', await p.locator('.wfo-savebar').count() === 1 && await p.locator('[role="tablist"]').count() === 0);
    check('...with the one-line offer above it', await p.locator('.wfo-layout-offer button').count() === 1);
    check('...and none of the new layout\'s files', !(await p.content()).includes('admin-features-tabs'));
    await p.click('.wfo-layout-offer button');
    await p.waitForLoadState();
    check('the offer switches the site to the new layout', await p.locator('[role="tablist"]').count() === 1 && String(opt('ews_feature_features_tabs')) === '1');
    check('...written to the Audit Log', php(`global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ews_audit_log WHERE action='features_layout_update' AND details LIKE '%tabs%'");`) === '1');
    await shot(p, 'start');

    // ------------------------------------------------------------ tabs, links, search
    const selected = () => p.evaluate(() => (document.querySelector('.fl-tab[aria-selected="true"]') || {}).getAttribute('data-tab'));
    const visibleCards = () => p.evaluate(() => [].filter.call(document.querySelectorAll('.fl-card'), c => c.offsetParent !== null).map(c => c.getAttribute('data-section') || 'info'));
    check('six tabs; the first is open and only its cards show', await p.locator('.fl-tab').count() === 6 && await selected() === 'attendance' && (await visibleCards()).every(s => ['corrections', 'attendance_cards', 'att_page_cards', 'attendance_compact', 'attendance_hide_days', 'signin_attempts', 'presence', 'breaks', 'early_leave', 'face'].includes(s)), await visibleCards());
    check('...and the page did not jump down', await p.evaluate(() => scrollY) === 0);
    await p.click('#fl-tab-people');
    check('a tab opens by click', await selected() === 'people' && (await visibleCards()).includes('tasks'));
    await p.focus('#fl-tab-people');
    await p.keyboard.press('ArrowRight');
    check('...and by the arrow keys', await selected() === 'reports' && await p.evaluate(() => document.activeElement.id) === 'fl-tab-reports');
    await p.keyboard.press('Home');
    check('...Home goes to the first', await selected() === 'attendance');
    await p.goto(PAGE + '&n=' + (++loads) + '#ews-advances');
    await p.waitForTimeout(150);
    check('a link to a card (#ews-advances) opens its tab and shows it', await selected() === 'requests' && await p.locator('#ews-advances').isVisible());
    // (CI once found the search box not visible here: wait for it, and say why if it stays hidden.)
    const box = await p.waitForSelector('#fl-q', { state: 'visible', timeout: 10000 }).catch(() => null);
    if (!box) check('the search box shows', false, await p.evaluate(() => { const t = document.querySelector('.fl-tools'); return { hidden: t && t.hidden, display: t && getComputedStyle(t).display, js: document.getElementById('wfo-ftabs').className, url: location.href }; }));
    await p.fill('#fl-q', 'offline');
    const rows = await p.locator('#fl-result-list .fl-row').allTextContents();
    check('search: "offline" finds the offline cards across tabs', rows.length >= 2 && rows.some(r => r.includes('Offline Mode')) && rows.some(r => r.includes('Offline Screen')), rows);
    check('...with the count read out', /Results: \d+ · Tabs: \d+/.test(await p.locator('#fl-results').textContent()));
    await p.fill('#fl-q', 'واتساب');
    const ar = await p.locator('#fl-result-list .fl-row').allTextContents();
    check('...and in Arabic: "واتساب" finds WhatsApp', ar.length >= 1 && ar[0].includes('WhatsApp'), ar);
    await p.fill('#fl-q', 'اوف لاين');
    const nh = await p.locator('#fl-result-list .fl-row').allTextContents();
    check('...written without the hamza ("اوف لاين"), it still finds offline mode', nh.some(r => r.includes('Offline Mode')), nh);
    await p.fill('#fl-q', 'واتساب');
    await p.locator('#fl-result-list .fl-row').first().click();
    check('...a result opens its tab at the card', await selected() === 'people' && await p.locator('#wfo-wa').isVisible() && await p.inputValue('#fl-q') === '');
    await p.fill('#fl-q', 'breaks');
    await p.keyboard.press('Escape');
    check('...Esc clears it and the tabs are back', await p.inputValue('#fl-q') === '' && await p.locator('#fl-result-list').isHidden() && (await visibleCards()).length > 0);

    // ------------------------------------------------------------ a Save per card, without leaving the page
    await p.goto(PAGE + '&n=' + (++loads) + '#tab-people');
    const tasks = p.locator('form.fl-card[data-section="tasks"]');
    const before = await p.locator('#fl-sum .fl-sum-big span').textContent();
    await tasks.locator('input[name="tasks_enabled"]').check();
    check('a change marks the card and its tab as not saved', await tasks.evaluate(f => f.classList.contains('is-dirty')) && await p.locator('#fl-tab-people .fl-unsaved').isVisible());
    let navs = 0;
    p.on('framenavigated', f => { if (f === p.mainFrame()) navs++; });
    const resp = p.waitForResponse(r => r.url().includes('admin-post.php') && r.request().method() === 'POST');
    await tasks.locator('button[name="section"]').click();
    const json = await (await resp).json();
    await p.waitForFunction(() => /Saved/.test(document.querySelector('form.fl-card[data-section="tasks"] .fl-state').textContent));
    await p.waitForTimeout(400);
    check('Save: one request, the page stays (no reload)', navs === 0 && json.ok === true && json.section === 'tasks', [navs, json]);
    check('...saved, and only that section', String(opt('ews_feature_tasks')) === '1' && String(opt('ews_feature_overtime')) === '0');
    check('...its row in the Audit Log', php(`global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ews_audit_log WHERE action='feature_setting_update' AND details LIKE 'section=tasks;%'");`) === '1');
    check('...the card and the tab are clean again', !(await tasks.evaluate(f => f.classList.contains('is-dirty'))) && await p.locator('#fl-tab-people .fl-unsaved').isHidden());
    const after = await p.locator('#fl-sum .fl-sum-big span').textContent();
    check('...the summary counts it', parseInt(after, 10) === parseInt(before, 10) + 1, [before, after]);
    await shot(p, 'saved');

    // ------------------------------------------------------------ a wrong value
    await p.click('#fl-tab-attendance');
    const early = p.locator('form.fl-card[data-section="early_leave"]');
    await early.locator('input[name="early_leave_monthly"]').fill('60');
    await early.locator('button[name="section"]').click();
    await p.waitForFunction(() => document.querySelector('form.fl-card[data-section="early_leave"] .fl-state.is-err'));
    check('a wrong value: the field is marked and named, nothing saved', await early.locator('input[name="early_leave_monthly"]').getAttribute('aria-invalid') === 'true'
      && await early.locator('.fl-field-err').count() === 1 && String(opt('ews_early_leave_monthly_minutes')) === '240');
    check('...the focus is on it', await p.evaluate(() => document.activeElement.name) === 'early_leave_monthly');
    await shot(p, 'field-error');
    await early.locator('input[name="early_leave_monthly"]').fill('240');
    check('...fixing it clears the mark', await early.locator('input[name="early_leave_monthly"]').getAttribute('aria-invalid') === null);

    // ------------------------------------------------------------ the confirmation inside the page
    php(`update_option('ews_offline_screen',array_merge((array)get_option('ews_offline_screen',[]),['enabled'=>1]),false); update_option('ews_feature_corrections',1,false);
      $m=new EWS_Manager_V31_1(); $r=new ReflectionMethod($m,'ensure_offline_mode_schema'); $r->setAccessible(true); $r->invoke($m);
      update_option('ews_offline_mode',['enabled'=>1,'max_delay_hours'=>12,'monthly_cap'=>8],false);`);
    await p.goto(PAGE + '&n=' + (++loads) + '#tab-attendance');
    let boxes = 0;   // a browser box (alert / confirm) never shows
    p.on('dialog', d => { if (d.type() === 'beforeunload') { d.accept().catch(() => {}); return; } boxes++; d.dismiss().catch(() => {}); });
    const cx = p.locator('form.fl-card[data-section="corrections"]');
    await cx.locator('input[name="corrections_enabled"]').uncheck();
    await cx.locator('button[name="section"]').click();
    await p.waitForSelector('#fl-dialog[open]');
    const dtext = await p.locator('#fl-dialog').textContent();
    check('switching off what offline mode needs: asked first, inside the page', /Offline mode goes off too/.test(dtext) && boxes === 0, dtext);
    await shot(p, 'confirm');
    await p.click('#fl-dialog button[value="cancel"]');
    await p.waitForTimeout(200);
    check('...Cancel: nothing saved, the card still shows the change', String(opt('ews_feature_corrections')) === '1' && opt('ews_offline_mode').enabled == 1 && await cx.evaluate(f => f.classList.contains('is-dirty')));
    await cx.locator('button[name="section"]').click();
    await p.waitForSelector('#fl-dialog[open]');
    await p.click('#fl-dialog button[value="ok"]');
    await p.waitForFunction(() => /Saved/.test(document.querySelector('form.fl-card[data-section="corrections"] .fl-state').textContent));
    await p.waitForTimeout(500);
    check('...Confirm: Corrections and offline mode are off', String(opt('ews_feature_corrections')) === '0' && opt('ews_offline_mode').enabled == 0);
    check('...and the Offline Mode card shows it without a reload', !(await p.locator('form.fl-card[data-section="offline_mode"] input[name="offline_mode_enabled"]').isChecked()) && boxes === 0);

    // ------------------------------------------------------------ changed by someone else; an expired nonce
    await p.goto(PAGE + '&n=' + (++loads) + '#tab-requests');
    const ot = p.locator('form.fl-card[data-section="overtime"]');
    php(`update_option('ews_feature_overtime',1,false);`);   // someone else, meanwhile
    await ot.locator('input[name="overtime_enabled"]').check();
    await ot.locator('button[name="section"]').click();
    await p.waitForFunction(() => document.querySelector('form.fl-card[data-section="overtime"] .fl-state.is-err'));
    check('changed by someone else since the page opened: refused, nothing written', String(opt('ews_feature_overtime')) === '1' && /Someone else changed/.test(await ot.locator('.fl-state').textContent())
      && php(`global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ews_audit_log WHERE action='feature_setting_update' AND details LIKE 'section=overtime;%'");`) === '0');
    await shot(p, 'stale');
    await ot.locator('.fl-state button').click();
    await p.waitForSelector('#fl-dialog[open]');
    await p.click('#fl-dialog button[value="ok"]');
    await p.waitForFunction(() => !document.querySelector('form.fl-card[data-section="overtime"] .fl-state.is-err'));
    await p.waitForTimeout(300);
    check('...Load the saved values (asked first: the change is lost): the card shows theirs and is clean', !(await ot.evaluate(f => f.classList.contains('is-dirty'))) && await ot.locator('.fl-state.is-err').count() === 0);
    await p.evaluate(() => document.querySelectorAll('form.fl-card input[name="_wpnonce"]').forEach(i => { i.value = 'expired'; }));
    await ot.locator('input[name="overtime_enabled"]').uncheck();
    await ot.locator('button[name="section"]').click();
    await p.waitForFunction(() => /Saved/.test(document.querySelector('form.fl-card[data-section="overtime"] .fl-state').textContent));
    check('an expired nonce is renewed and the save goes through', !Number(opt('ews_feature_overtime')), [opt('ews_feature_overtime'), await ot.locator('.fl-state').textContent()]);

    // Two cards with changes, both saved by someone else meanwhile: loading one card's saved values keeps the other one protected (review).
    await p.goto(PAGE + '&n=' + (++loads) + '#tab-requests');
    const hub = p.locator('form.fl-card[data-section="hub_reports"]');
    const hubWas = await hub.locator('input[name="hub_reports_enabled"]').isChecked();
    await hub.locator('input[name="hub_reports_enabled"]').setChecked(!hubWas);
    await ot.locator('input[name="overtime_enabled"]').check();
    php(`update_option('ews_feature_overtime',1,false); update_option('ews_feature_hub_reports',${hubWas ? 0 : 1},false);`);
    await ot.locator('button[name="section"]').click();
    await p.waitForFunction(() => document.querySelector('form.fl-card[data-section="overtime"] .fl-state.is-err'));
    await ot.locator('.fl-state button').click();
    await p.waitForSelector('#fl-dialog[open]');
    await p.click('#fl-dialog button[value="ok"]');
    await p.waitForFunction(() => !document.querySelector('form.fl-card[data-section="overtime"] .fl-state.is-err'));
    await p.waitForTimeout(300);
    await hub.locator('button[name="section"]').click();
    await p.waitForFunction(() => document.querySelector('form.fl-card[data-section="hub_reports"] .fl-state.is-err'));
    check('...loading one card\'s saved values does not lift the other card\'s protection', /Someone else changed/.test(await hub.locator('.fl-state').textContent()));
    php(`update_option('ews_feature_hub_reports',${hubWas ? 1 : 0},false);`);

    // A card saved twice in a row: the second save uses the fingerprint the first returned (review).
    await p.goto(PAGE + '&n=' + (++loads) + '#tab-people');
    const tk = p.locator('form.fl-card[data-section="tasks"]');
    for (let i = 0; i < 2; i++) {
      await tk.locator('input[name="tasks_enabled"]').setChecked(!(await tk.locator('input[name="tasks_enabled"]').isChecked()));
      await tk.locator('button[name="section"]').click();
      await p.waitForFunction(() => /Saved|Someone else/.test(document.querySelector('form.fl-card[data-section="tasks"] .fl-state').textContent));
    }
    check('a card saved twice in a row: both saved', /Saved/.test(await tk.locator('.fl-state').textContent()), await tk.locator('.fl-state').textContent());

    // ------------------------------------------------------------ leaving with unsaved changes
    await tk.locator('input[name="tasks_enabled"]').setChecked(!(await tk.locator('input[name="tasks_enabled"]').isChecked()));
    let warned = false;
    p.removeAllListeners('dialog');
    p.on('dialog', d => { if (d.type() === 'beforeunload') warned = true; d.dismiss().catch(() => {}); });
    await p.close({ runBeforeUnload: true });
    await new Promise(r => setTimeout(r, 400));
    check('leaving with a change not saved asks first', warned);

    // ------------------------------------------------------------ "Delete all data" (owner): a warning, and switching it on is asked first
    {
      const q = await (await browser.newContext({ viewport: { width: 1280, height: 900 }, storageState: await ctx.storageState() })).newPage();
      watch(q);
      await q.goto(PAGE + '&n=' + (++loads) + '#tab-reports');
      const un = q.locator('form.fl-card[data-section="uninstall"]');
      check('"Delete all data": its red warning is on the card', /cannot be undone/.test(await un.locator('.wfo-uninstall-warn').textContent()));
      await un.locator('input[name="delete_data_on_uninstall"]').check();
      await un.locator('button[name="section"]').click();
      await q.waitForSelector('#fl-dialog[open]');
      check('...switching it on asks first, saying what it deletes', /Delete all data/.test(await q.locator('#fl-dialog h2').textContent()) && /cannot be undone/.test(await q.locator('#fl-dialog').textContent()));
      await shot(q, 'uninstall-confirm');
      await q.click('#fl-dialog button[value="cancel"]');
      await q.waitForTimeout(300);
      check('...Cancel: still off', String(opt('ews_delete_data_on_uninstall') || 0) === '0');
      await un.locator('button[name="section"]').click();
      await q.waitForSelector('#fl-dialog[open]');
      await q.click('#fl-dialog button[value="ok"]');
      await q.waitForFunction(() => /Saved/.test(document.querySelector('form.fl-card[data-section="uninstall"] .fl-state').textContent));
      check('...confirmed: on', String(opt('ews_delete_data_on_uninstall')) === '1');
      php(`update_option('ews_delete_data_on_uninstall',0,false);`);
      await q.context().close();
    }

    // ------------------------------------------------------------ a Settings manager (not a site administrator)
    php(`$u=username_exists('ftmgr')?:wp_create_user('ftmgr','ftmgrpass','ftmgr@example.com'); $o=new WP_User($u); $o->set_role('editor'); $o->add_cap('ews_manage_settings'); update_user_meta($u,'locale','en_US');`);
    const mctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const m = await login(mctx, 'ftmgr', 'ftmgrpass');
    await m.goto(PAGE + '&n=' + (++loads) + '#tab-app');
    const om = m.locator('form.fl-card[data-section="offline_mode"]');
    check('a Settings manager: admin-only cards are view-only (no Save, fields off)', await om.locator('button[name="section"]').count() === 0 && await om.locator('fieldset.fl-ro[disabled]').count() === 1 && /View only/.test(await om.locator('.fl-card-foot').textContent()));
    check('...the "Delete all data" card too', await m.locator('form.fl-card[data-section="uninstall"] button[name="section"]').count() === 0);
    check('...their own cards keep their Save', await m.locator('form.fl-card[data-section="tasks"] button[name="section"]').count() === 1);
    await mctx.close();

    // ------------------------------------------------------------ without JavaScript
    const nctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, javaScriptEnabled: false, storageState: await ctx.storageState() });
    const n = await nctx.newPage();
    await n.goto(PAGE);
    const shown = await n.evaluate(() => [].filter.call(document.querySelectorAll('form.fl-card'), c => c.offsetParent !== null).length);
    check('without JavaScript every card is shown', shown >= 36, shown);
    await n.locator('form.fl-card[data-section="tasks"] input[name="tasks_enabled"]').uncheck();
    await Promise.all([n.waitForNavigation(), n.locator('form.fl-card[data-section="tasks"] button[name="section"]').click()]);
    check('...a Save posts that section and comes back to its card, saved', /features_saved=1/.test(n.url()) && /section=tasks/.test(n.url()) && !Number(opt('ews_feature_tasks'))
      && /Saved/.test(await n.locator('form.fl-card[data-section="tasks"] .fl-state').textContent()), [n.url(), opt('ews_feature_tasks'), await n.locator('form.fl-card[data-section="tasks"] .fl-state').textContent()]);
    await nctx.close();

    // ------------------------------------------------------------ Arabic on a phone
    php(`$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); file_put_contents($d.'/ews-e2e-rtl.php', '<?php add_action("init", function(){ if(get_user_locale()==="ar"){ $GLOBALS["wp_locale"]->text_direction="rtl"; wp_styles()->text_direction="rtl"; } });');
      update_user_meta(get_user_by('login','admin')->ID,'locale','ar');`);
    const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, storageState: await ctx.storageState() });
    const pp = await phone.newPage();
    watch(pp);
    await pp.goto(PAGE);
    await pp.waitForTimeout(300);
    check('Arabic on a phone: right to left, no sideways scroll', await pp.evaluate(() => getComputedStyle(document.body).direction === 'rtl' && document.documentElement.scrollWidth <= innerWidth + 1));
    check('...the right-to-left styles are used, the first tab is on the right', (await pp.content()).includes('admin-features-tabs-rtl.css')
      && await pp.evaluate(() => { const t = document.querySelectorAll('.fl-tab'); return t[0].getBoundingClientRect().right > t[1].getBoundingClientRect().right; }));
    const save = pp.locator('form.fl-card[data-section="corrections"] .fl-card-foot');
    check('...a card\'s Save bar is within reach on the screen', await save.isVisible() && (await save.boundingBox()).width <= 390);
    await shot(pp, 'phone-ar');
    await phone.close();

    check('no JavaScript errors', errors.length === 0, errors);
  } finally {
    await browser.close();
    restore();
  }
  console.log(`${ok} / ${ok + fail}`);
  process.exit(fail ? 1 : 0);
})();
