/* The Attendance page's compact layout in a real browser (Chromium), 3.31.198 (docs/tasks/attendance-compact.md):
   - off: no compact class or stylesheet; the switch is saved from Features;
   - on, with the page's own features on (cards, leave type, office minimum with managers, branches, planner): the first employee
     starts higher, every control is still there and works, nothing scrolls the page sideways and no word is cut,
     at 1366, 1024, 820 and 390 pixels, left to right and right to left;
   - a day that has not come shows its plan only.
   Seeds 14 people (domain acb*), two branches and one team, switches the features on, and puts everything back.
   Usage: WP_CLI="wp --path=..." node tests/attendance_compact_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080) */
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); }
catch (e) { ({ chromium } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const { execFileSync } = require('child_process');
const B = 'http://127.0.0.1:8080';
const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', 'global $wpdb;$p=$wpdb->prefix;' + code])).toString().trim();
let ok = 0, fail = 0;
const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
const KEYS = ['attendance_compact', 'attendance_hide_days', 'attendance_cards', 'leave_type', 'office_minimum', 'schedule_planner', 'week_lock', 'schedule_change'].map(k => 'ews_feature_' + k)
  .concat(['ews_office_minimum', 'ews_branch_settings', 'ews_attendance_page_cards', 'ews_working_days', 'WPLANG']);
const list = '[' + KEYS.map(k => `'${k}'`).join(',') + ']';
const CLEAN = `foreach(['ews_schedule','ews_team_members','ews_employee_branches','ews_employee_locations_v321'] as $t)$wpdb->query("DELETE x FROM {$p}$t x JOIN {$p}ews_employees e ON e.id=x.employee_id WHERE e.domain_name LIKE 'acb%'");
  $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'acb%'");$wpdb->query("DELETE FROM {$p}ews_teams WHERE name LIKE 'ACB %'");$wpdb->query("DELETE FROM {$p}ews_locations WHERE name LIKE 'ACB %'");@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl-acb.php');`;
const RTL = `$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); file_put_contents($d.'/ews-e2e-rtl-acb.php', '<?php add_action("init", function(){ $GLOBALS["wp_locale"]->text_direction="rtl"; wp_styles()->text_direction="rtl"; });');`;

(async () => {
  const was = php(`$w=[];foreach(${list} as $k)$w[$k]=get_option($k,'__absent__');echo base64_encode(serialize($w));`);
  const errors = []; let browser;
  try {
    // next week, Sunday to Thursday: all of its days are still to come
    const week = php(CLEAN + `foreach(['attendance_cards','leave_type','office_minimum','schedule_planner'] as $k)update_option('ews_feature_'.$k,1,false);
      foreach(['attendance_compact','attendance_hide_days','week_lock','schedule_change'] as $k)update_option('ews_feature_'.$k,0,false);
      delete_option('ews_attendance_page_cards');update_option('ews_working_days',[0,1,2,3,4],false);
      update_option('ews_office_minimum',['min'=>5000,'statuses'=>['Office'],'mgr'=>1,'mgr_min'=>1],false);
      update_option('ews_branch_settings',['mode'=>'schedule','allow_others'=>1],false);
      $l=[];foreach(['ACB Maadi','ACB New Cairo'] as $i=>$n){$wpdb->insert($p.'ews_locations',['name'=>$n,'latitude'=>29.9+$i/10,'longitude'=>31.2,'radius'=>300,'enforcement'=>1,'is_default'=>0,'active'=>1]);$l[]=$wpdb->insert_id;}
      $wpdb->insert($p.'ews_teams',['name'=>'ACB Team','active'=>1]);$t=$wpdb->insert_id;
      $now=strtotime(current_time('Y-m-d'));$sun=$now-86400*(int)gmdate('w',$now)+7*86400;
      for($i=0;$i<14;$i++){$wpdb->insert($p.'ews_employees',['name'=>'Acb Person '.$i,'domain_name'=>'acb'.$i,'email'=>"acb$i@example.com",'active'=>1,'attendance_enabled'=>1]);$e=$wpdb->insert_id;
        if(!$i)$wpdb->update($p.'ews_teams',['manager_employee_id'=>$e],['id'=>$t]);
        $wpdb->insert($p.'ews_team_members',['team_id'=>$t,'employee_id'=>$e,'active'=>1]);$wpdb->insert($p.'ews_employee_branches',['employee_id'=>$e,'location_id'=>$l[1]]);$wpdb->replace($p.'ews_employee_locations_v321',['employee_id'=>$e,'location_id'=>$l[0]]);
        foreach(['Office','WFH','Office','Vacation'] as $k=>$s)$wpdb->insert($p.'ews_schedule',['employee_id'=>$e,'work_date'=>gmdate('Y-m-d',$sun+86400*$k),'status'=>$s]);}
      echo gmdate('Y-m-d',$sun);`);
    browser = await chromium.launch();
    const ctx = await browser.newContext({ viewport: { width: 1366, height: 768 }, serviceWorkers: 'block' });
    const page = await ctx.newPage();
    page.on('pageerror', e => { if (!/Transition was aborted/.test(e.message) && !/\/wp-admin\//.test(page.url())) errors.push(e.message); });
    page.on('dialog', d => d.accept());
    await page.goto(B + '/wp-login.php');
    await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'admin'); await Promise.all([page.waitForNavigation({ waitUntil: 'commit' }), page.click('#wp-submit')]); await page.waitForLoadState('load');
    const open = async () => { await page.goto(B + '/app/?ews_view=attendance&week=' + week, { waitUntil: 'load' }); await page.waitForTimeout(250); };
    const first = () => page.evaluate(() => Math.round(document.querySelector('.ews-att-employee-row').getBoundingClientRect().top + scrollY));
    const state = () => page.evaluate(() => ({ cls: !!document.querySelector('.wfo-att-compact'), css: [...document.styleSheets].some(s => /attendance-compact/.test(s.href || '')) }));

    await open();
    let s = await state(); const before = { 1366: await first() };
    check('off: the page has no compact class and no compact stylesheet', !s.cls && !s.css, s);
    const controls = () => page.evaluate(() => ({ cards: document.querySelectorAll('.ews-att-stat').length, set: document.querySelectorAll('[data-ews-fill-day]').length, branch: document.querySelectorAll('[data-ews-fill-branch]').length,
      cells: document.querySelectorAll('[data-ews-cell]').length, om: document.querySelectorAll('.wfo-om-day').length, mom: document.querySelectorAll('.wfo-mom-day').length, teams: document.querySelectorAll('[data-om-banner] [data-wfo-sheet]').length, plan: document.querySelectorAll('.wfo-sp-bar button').length }));
    const had = await controls();
    await page.setViewportSize({ width: 390, height: 664 }); await open(); before[390] = await first();
    await page.setViewportSize({ width: 1366, height: 768 });

    await page.goto(B + '/wp-admin/admin.php?page=ews31-features', { waitUntil: 'load' });
    check('Features has the switch, off by default', await page.locator('#ews-attendance-compact input[name=attendance_compact_enabled]').count() === 1 && !await page.locator('#ews-attendance-compact input[name=attendance_compact_enabled]').isChecked());
    const save = async fields => { const nonce = await page.locator('form:has(input[name=action][value=ews31_features_save]) input[name=_wpnonce]').first().inputValue();
      await ctx.request.post(B + '/wp-admin/admin-post.php', { form: Object.assign({ action: 'ews31_features_save', _wpnonce: nonce }, fields) });
      return php("echo (int)get_option('ews_feature_attendance_compact'),'|',(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_audit_log WHERE action='attendance_compact_feature_update'\");").split('|').map(Number); };
    const n = (await save({}))[1];
    let v = await save({ attendance_compact_present: 1, attendance_compact_enabled: 1 });
    check('the switch is saved from Features, and written in the Audit Log', v[0] === 1 && v[1] === n + 1, v);
    v = await save({});
    check('a save without the card keeps it', v[0] === 1 && v[1] === n + 1, v);

    await open();
    s = await state();
    check('on: the compact class and stylesheet', s.cls && s.css, s);
    const has = await controls();
    check('nothing is removed: the same cards, controls, days, counters, warning buttons and planner', JSON.stringify(had) === JSON.stringify(has) && has.cards === 6 && has.mom > 0 && has.teams > 0 && has.plan > 0, { had, has });
    check('a computer: the employees start at least 350px higher', before[1366] - await first() >= 350, [before[1366], await first()]);
    const one = await page.evaluate(() => { const y = q => [...new Set([...document.querySelectorAll(q)].map(e => Math.round(e.getBoundingClientRect().top)))].length; return { cards: y('.ews-att-stat'), days: y('.ews-day-quick'), selects: y('.ews-day-quick select') }; });
    check('the cards, the days, and "Set…" with "Branch…" are each on one line', one.cards === 1 && one.days === 1 && one.selects === 1, one);
    const words = await page.evaluate(() => { const row = [...document.querySelectorAll('.ews-att-employee-row')].find(r => /Acb Person 1\b/.test(r.textContent)); return [...row.querySelectorAll('.ews-att-day')].map(td => [td.dataset.planned, !!td.querySelector('.ews-att-result')]); });
    check('a day to come with a plan shows its plan only; leave and a day with no plan keep their word', !words[0][1] && !words[1][1] && words[3][1] && words[4][1], words);

    // the warning
    check('the warning is closed: its list takes no room', !await page.locator('[data-om-banner] ul').isVisible());
    await page.locator('.wfo-omc summary').focus(); await page.keyboard.press('Enter');
    check('"Details" opens it from the keyboard', await page.locator('[data-om-banner] ul').isVisible());
    const btn = page.locator('[data-om-banner] [data-wfo-sheet]:visible').first(), sheet = await btn.getAttribute('data-wfo-sheet');
    await btn.click();
    check('...and its Teams button opens the teams', await page.locator('#' + sheet).isVisible(), sheet);
    await page.keyboard.press('Escape');
    const mom = page.locator('.ews-att-table th button.wfo-mom-day').first();
    if (await mom.count()) { const id = await mom.getAttribute('data-wfo-sheet'); await mom.click(); check('the managers\' counter in the days\' names opens the managers', await page.locator('#' + id).isVisible(), id); await page.keyboard.press('Escape'); }

    // the controls still work
    check('the list is filtered in the browser (60 people or fewer)', await page.locator('[data-ews-server-list]').count() === 0);
    const shown = q => page.evaluate(q => { const e = [...document.querySelectorAll(q)].find(e => e.offsetParent); return e ? e.textContent.replace(/\s+/g, '') : ''; }, q);
    const n0 = await shown('.ews-att-table th .wfo-om-day');
    await page.fill('#ews-att-search', 'acb person 3');
    await page.selectOption('[data-ews-fill-day="0"]', { label: 'WFH' });
    check('"Set…" changes the person found, and the day\'s counter follows', await page.locator('.ews-att-day.is-changed').count() === 1 && await shown('.ews-att-table th .wfo-om-day') !== n0, [n0, await shown('.ews-att-table th .wfo-om-day')]);
    await page.click('.wfo-attg-undo');
    await page.selectOption('[data-ews-fill-branch="0"]', { label: 'ACB New Cairo' });
    check('"Branch…" changes the person found', await page.locator('.ews-att-day.is-changed').count() === 1);
    await page.click('.wfo-attg-undo'); await page.fill('#ews-att-search', '');

    // widths and directions
    for (const dir of ['ltr', 'rtl']) {
      if (dir === 'rtl') php(RTL);
      for (const w of [1366, 1024, 820, 390]) {
        await page.setViewportSize({ width: w, height: w === 390 ? 664 : 900 }); await open();
        const m = await page.evaluate(() => { window.scrollTo(300, 0); const vis = e => e.offsetParent && e.getBoundingClientRect().width > 2; return { dir: getComputedStyle(document.querySelector('.wfo-att')).direction, side: document.documentElement.scrollWidth - innerWidth, x: Math.round(scrollX),
          cut: [...document.querySelectorAll('.ews-att-stat b,.ews-att-stat small,.ews-att-result span,.wfo-attg-chip b,.wfo-attg-branch,.wfo-omc h3,.wfo-omc-more')].filter(e => vis(e) && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline').map(e => e.textContent.trim()).slice(0, 5),
          narrow: [...document.querySelectorAll('.ews-day-quick select')].map(e => Math.round(e.getBoundingClientRect().width)).sort((a, b) => a - b)[0],
          word: [...document.querySelectorAll('.ews-att-stat small')].map(e => Math.round(e.parentElement.getBoundingClientRect().width)).sort((a, b) => a - b)[0],
          line: innerWidth < 701 || new Set([...document.querySelectorAll('.ews-day-quick')].map(e => Math.round(e.getBoundingClientRect().top))).size === 1,
          arrow: [...document.querySelectorAll('.ews-att-filter select,.ews-day-quick select')].every(e => /svg/.test(getComputedStyle(e).backgroundImage) && getComputedStyle(e).appearance === 'none' && parseFloat(getComputedStyle(e)[getComputedStyle(e).direction === 'rtl' ? 'paddingLeft' : 'paddingRight']) >= 20),
          title: document.querySelector('.ews-att-control-head').getBoundingClientRect().height }; });
        check(`${dir} ${w}: no sideways scroll, no word cut, selects wide enough and with an arrow`, m.dir === dir && m.side <= 0 && m.x === 0 && !m.cut.length && m.narrow >= 80 && m.word >= 60 && m.line && m.arrow && m.title < 220, m);
        if (process.env.ACB_SHOTS) await page.screenshot({ path: `${process.env.ACB_SHOTS}/acb-${dir}-${w}.png` });
      }
      check(`${dir} phone: the employees start at least 600px higher`, before[390] - await first() >= 600, [before[390], await first()]);
      check(`${dir} phone: each day keeps its counters`, await page.locator('.ews-day-quick .wfo-om-day').first().isVisible() && await page.locator('.ews-day-quick .wfo-mom-day').first().isVisible());
      check(`${dir} phone: the filters keep their names for a screen reader`, await page.evaluate(() => [...document.querySelectorAll('.ews-att-filter>span')].every(e => getComputedStyle(e).display !== 'none' && e.textContent.trim())));
    }
    // the row of days hidden (3.31.199), with either layout
    const a0 = php('echo (int)$wpdb->get_var("SELECT MAX(id) FROM {$p}ews_audit_log");');
    v = await (async () => { await page.setViewportSize({ width: 1366, height: 900 }); await page.goto(B + '/wp-admin/admin.php?page=ews31-features', { waitUntil: 'load' });
      const off = !await page.locator('#ews-attendance-hide-days input[name=attendance_hide_days_enabled]').isChecked(); await save({ attendance_hide_days_present: 1, attendance_hide_days_enabled: 1 });
      await save({});
      return [off, php("echo (int)get_option('ews_feature_attendance_hide_days'),'|',(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_audit_log WHERE action='attendance_hide_days_feature_update' AND id>$a0\");".replace('$a0', a0))]; })();
    check('"hide the row of days" is off by default, saved from Features with one line in the Audit Log, and kept by a save without the card', v[0] && v[1] === '1|1', v);
    php("$o=get_option('ews_office_minimum');$o['min']=100;update_option('ews_office_minimum',$o,false);");
    for (const compact of [1, 0]) for (const w of [1366, 390]) {
      php(`update_option('ews_feature_attendance_compact',${compact},false);`); await page.setViewportSize({ width: w, height: 900 }); await open();
      const m = await page.evaluate(() => ({ set: document.querySelectorAll('[data-ews-fill-day],[data-ews-fill-branch]').length, row: !!(document.querySelector('.ews-day-quick-actions') || {}).offsetParent, count: [...document.querySelectorAll('.wfo-om-day')].filter(e => e.offsetParent).length,
        search: !!document.getElementById('ews-att-search').offsetParent, filters: [...document.querySelectorAll('.ews-att-filter select')].filter(e => e.offsetParent).length, side: document.documentElement.scrollWidth - innerWidth,
        fits: (r => !r.offsetParent || (r.scrollWidth <= r.clientWidth && r.offsetHeight <= 120) || [r.scrollWidth, r.clientWidth, r.offsetHeight])(document.querySelector('.ews-day-quick-actions')) }));
      check(`row of days hidden, compact ${compact}, ${w}: no "Set…" or "Branch…"; the search, both filters and one counter a day stay; on a phone the week fits in one row`, m.fits === true && m.set === 0 && m.row === (w === 390) && m.count === 5 && m.search && m.filters === 2 && m.side <= 0, m);
      if (process.env.ACB_SHOTS) await page.screenshot({ path: `${process.env.ACB_SHOTS}/hide-${compact}-${w}.png` });
    }
    await page.locator('.wfo-attg-chip[data-ews-cell]').first().click(); await page.locator('.wfo-attg-picker-list [data-value="Business Trip"]').click();
    check('...and a person\'s day is still changed from the list', await page.locator('.ews-att-day.is-changed').count() === 1);
    php("update_option('ews_feature_office_minimum',0,false);"); await open();
    check('...with no office minimum the row is gone on a phone too', await page.locator('.ews-day-quick').count() === 0 && await page.locator('#ews-att-search').isVisible());
    php("update_option('ews_feature_office_minimum',1,false);update_option('ews_feature_attendance_hide_days',0,false);update_option('ews_feature_attendance_compact',1,false);");
    // five cards (Leave type off, the default), and seven working days
    php("update_option('ews_feature_leave_type',0,false);update_option('ews_working_days',[0,1,2,3,4,5,6],false);@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl-acb.php');");
    for (const w of [901, 1024, 1101, 1240, 1366]) {
      await page.setViewportSize({ width: w, height: 900 }); await open();
      const m = await page.evaluate(() => { const y = q => new Set([...document.querySelectorAll(q)].map(e => Math.round(e.getBoundingClientRect().top))).size; return { cards: document.querySelectorAll('.ews-att-stat').length, days: document.querySelectorAll('.ews-day-quick').length, line: y('.ews-day-quick'),
        out: [...document.querySelectorAll('.ews-att-stat b,.ews-att-stat small')].filter(e => { const g = document.createRange(); g.selectNodeContents(e); return g.getBoundingClientRect().width > e.parentElement.getBoundingClientRect().width + 1; }).map(e => e.textContent), broken: Math.max(...[...document.querySelectorAll('.ews-att-stat small')].map(e => Math.round(e.getBoundingClientRect().height))),
        sel: Math.min(...[...document.querySelectorAll('.ews-day-quick select')].map(e => Math.round(e.getBoundingClientRect().width))) }; });
      check(`${w}, five cards, seven days: the days on one line, no word broken or over the edge`, m.cards === 5 && m.days === 7 && m.line === 1 && !m.out.length && m.broken <= 45 && m.sel >= 70, m);
    }
    // fewer features: one select a day, no warning
    php("foreach(['office_minimum','leave_type'] as $k)update_option('ews_feature_'.$k,0,false);delete_option('ews_branch_settings');update_option('ews_attendance_page_cards',['hidden'=>['rate','late']],false);@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl-acb.php');");
    for (const w of [1366, 390]) {
      await page.setViewportSize({ width: w, height: 768 }); await open();
      const m = await page.evaluate(() => { const q = document.querySelector('.ews-day-quick'), s = q.querySelector('select'); return { sel: Math.round(s.getBoundingClientRect().width), box: q.clientWidth, side: document.documentElement.scrollWidth - innerWidth, cards: document.querySelectorAll('.ews-att-stat').length }; });
      check(`${w}, no branches, no warning, fewer cards: "Set…" takes the day's full width`, m.sel >= m.box - 24 && m.side <= 0 && m.cards === 3, m);
    }
    check('no JavaScript errors', errors.length === 0, errors);
  } finally {
    if (browser) await browser.close();
    php(CLEAN + `$w=unserialize(base64_decode('${was}'));foreach($w as $k=>$v){if($v==='__absent__')delete_option($k);else update_option($k,$v,false);}`);
  }
  console.log('\n' + ok + ' passed, ' + fail + ' failed');
  process.exit(fail ? 1 : 0);
})();
