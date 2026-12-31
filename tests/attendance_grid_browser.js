/* The Attendance grid's editing in a real browser (Chromium), 3.31.197:
   - "Set…" changes the people shown only: a row the team filter or the search hides keeps its day;
   - once a day is changed the save bar is on the screen, wherever the page is scrolled; with no change it stays at the end of the list;
   - on a computer the days' names stay at the top of the screen while scrolling; a table wider than its card still scrolls sideways;
   - a phone, and Arabic: no sideways scroll, the save bar above the tab bar.
   Seeds 14 people in two teams (domain agb*) and removes them.
   Usage: WP_CLI="wp --path=..." node tests/attendance_grid_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080) */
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
const CLEAN = `foreach(['ews_schedule','ews_team_members'] as $t)$wpdb->query("DELETE x FROM {$p}$t x JOIN {$p}ews_employees e ON e.id=x.employee_id WHERE e.domain_name LIKE 'agb%'");
  $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'agb%'");$wpdb->query("DELETE FROM {$p}ews_teams WHERE name LIKE 'AGB %'");`;

(async () => {
  php(CLEAN + `$t=[];foreach(['AGB Red','AGB Blue'] as $n){$wpdb->insert($p.'ews_teams',['name'=>$n,'active'=>1]);$t[]=$wpdb->insert_id;}
    for($i=0;$i<14;$i++){$wpdb->insert($p.'ews_employees',['name'=>'Agb Person '.$i,'domain_name'=>'agb'.$i,'email'=>"agb$i@example.com",'active'=>1,'attendance_enabled'=>1]);
    $wpdb->insert($p.'ews_team_members',['team_id'=>$t[$i%2],'employee_id'=>$wpdb->insert_id,'active'=>1]);}`);
  const errors = []; let browser;
  try {
    browser = await chromium.launch();
    const ctx = await browser.newContext({ viewport: { width: 1366, height: 768 }, serviceWorkers: 'block' });
    const page = await ctx.newPage();
    page.on('pageerror', e => { if (!/Transition was aborted/.test(e.message) && !/\/wp-admin\//.test(page.url())) errors.push(e.message); });
    page.on('dialog', d => d.accept());   // the unsaved changes warning
    await page.goto(B + '/wp-login.php');
    await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'admin'); await Promise.all([page.waitForNavigation({ waitUntil: 'commit' }), page.click('#wp-submit')]); await page.waitForLoadState('load');
    const open = (q = '') => page.goto(B + '/app/?ews_view=attendance' + q, { waitUntil: 'load' });
    const changed = () => page.evaluate(() => { const o = { shown: 0, hidden: 0, rows: 0 }; document.querySelectorAll('.ews-att-employee-row').forEach(r => { const s = r.style.display !== 'none'; if (s) o.rows++; if (r.querySelector('.is-changed')) o[s ? 'shown' : 'hidden']++; }); return o; });
    const box = s => page.evaluate(s => { const b = document.querySelector(s).getBoundingClientRect(); return { top: Math.round(b.top), bottom: Math.round(b.bottom), vh: innerHeight }; }, s);
    const scroll = async y => { await page.evaluate(y => window.scrollTo(0, y), y); await page.waitForTimeout(150); };
    const inView = b => b.top >= 0 && b.bottom <= b.vh;

    await open();
    check('the list is filtered in the browser (60 people or fewer)', await page.locator('[data-ews-server-list]').count() === 0);
    await scroll(900);
    let th = await box('.wfo-attg th.is-today, .wfo-attg th:last-child');
    check('the days\' names stay at the top of the screen while scrolling', th.top === 0, th);
    check('no change: the save bar is not over the list', !inView(await box('.ews-att-savebar')), await box('.ews-att-savebar'));
    await scroll(0);
    await page.selectOption('#ews-att-team', { label: 'AGB Red' });
    await page.selectOption('[data-ews-fill-day="1"]', { label: 'WFH' });
    let c = await changed();
    check('"Set…" with a team chosen changes that team only', c.rows === 7 && c.shown === 7 && c.hidden === 0, c);
    await page.selectOption('#ews-att-team', 'all');
    check('...and the save bar is on the screen', inView(await box('.ews-att-savebar')), await box('.ews-att-savebar'));
    await scroll(900);
    check('...also after scrolling', inView(await box('.ews-att-savebar')), await box('.ews-att-savebar'));
    await scroll(0);
    await page.click('.wfo-attg-undo');
    await page.fill('#ews-att-search', 'agb person 3');
    await page.selectOption('[data-ews-fill-day="1"]', { label: 'WFH' });
    c = await changed();
    check('"Set…" with a search changes the people found only', c.rows === 1 && c.shown === 1 && c.hidden === 0, c);
    await page.click('.wfo-attg-undo'); await page.fill('#ews-att-search', '');
    await page.selectOption('[data-ews-fill-day="1"]', { label: 'WFH' });
    c = await changed();
    check('"Set…" with no filter still changes everyone', c.shown >= 14 && c.hidden === 0, c);
    await page.click('.wfo-attg-undo');

    await page.setViewportSize({ width: 900, height: 768 }); await page.waitForTimeout(200);
    const wide = await page.evaluate(() => { const w = document.querySelector('.ews-att-table-wrap'); w.scrollLeft = 100; return [Math.round(w.scrollLeft), document.documentElement.scrollWidth <= innerWidth]; });
    check('a narrow screen: the table still scrolls sideways inside its card, the page does not', wide[0] === 100 && wide[1], wide);

    await page.setViewportSize({ width: 1366, height: 768 }); await page.waitForTimeout(200);
    const grown = await page.evaluate(async () => {
      const w = document.querySelector('.ews-att-table-wrap'), fit = w.classList.contains('is-fit');
      document.querySelectorAll('.ews-att-employee-row .wfo-attg-chip b').forEach(b => { b.style.whiteSpace = 'nowrap'; b.textContent = 'Work from the Alexandria branch office'; });
      await new Promise(r => setTimeout(r, 200)); w.scrollLeft = 5000;
      return { fit, after: w.classList.contains('is-fit'), left: Math.round(w.scrollLeft) };
    });
    check('a table that grows past its card scrolls sideways (no day is cut off)', grown.fit && !grown.after && grown.left > 0, grown);

    for (const lang of ['', 'ar']) {
      // WordPress's own Arabic may not be installed: this must-use file makes the page right to left (as tests/attendance_cards_browser.js)
      if (lang) php(`$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); file_put_contents($d.'/ews-e2e-rtl-agb.php', '<?php add_action("init", function(){ $GLOBALS["wp_locale"]->text_direction="rtl"; wp_styles()->text_direction="rtl"; });'); update_option('WPLANG','ar');`);
      await page.setViewportSize({ width: 390, height: 664 });
      await open(); await page.waitForTimeout(200);
      const name = lang ? 'Arabic phone' : 'phone';
      if (lang) check(name + ': right to left', await page.evaluate(() => getComputedStyle(document.querySelector('.wfo-att')).direction) === 'rtl');
      check(name + ': no sideways scroll', await page.evaluate(() => { window.scrollTo(200, 0); return document.documentElement.scrollWidth <= innerWidth && Math.round(window.scrollX) === 0; }));
      await scroll(1200);
      check(name + ': no change, no save bar over the list', !inView(await box('.ews-att-savebar')), await box('.ews-att-savebar'));
      await scroll(0);
      await page.locator('[data-ews-fill-day="1"]').selectOption('WFH'); await scroll(0);
      const top = await page.evaluate(() => { let b = document.getElementById('ews-pwa-install'); if (b) b.style.display = 'flex'; const s = document.querySelector('.ews-save-all').getBoundingClientRect(); const e = document.elementFromPoint(s.left + s.width / 2, s.top + s.height / 2); return { top: Math.round(s.top), vh: innerHeight, hit: !!(e && e.closest('.ews-save-all')), banner: !!b }; });
      check(name + ': after "Set…" at the top of the page, Save is on the screen and can be pressed', top.hit, top);
      const bar1 = await box('.ews-att-savebar');
      check(name + ': the bar leaves room for the list (two short lines)', bar1.bottom - bar1.top <= 115, bar1);
      if (process.env.AGB_SHOTS) await page.screenshot({ path: process.env.AGB_SHOTS + '/agb-' + (lang || 'en') + '.png' });
      await page.click('.wfo-attg-undo');
      const chip = page.locator('.wfo-attg-chip[data-ews-cell]').nth(12);
      await chip.scrollIntoViewIfNeeded(); await chip.click();
      await page.evaluate(() => window.dispatchEvent(new Event('resize')));
      check(name + ': the browser\'s bar coming back does not close the day\'s list', await page.locator('.wfo-attg-picker-list').isVisible());
      await page.locator('.wfo-attg-picker-list [data-value="Business Trip"]').click(); await page.waitForTimeout(200);
      const bar = await box('.ews-att-savebar'), tabs = await box('.wfo-tabbar');
      check(name + ': a changed day brings the save bar, above the tab bar', bar.top >= 0 && bar.bottom <= tabs.top, { bar, tabs });
    }
    check('no JavaScript errors', errors.length === 0, errors);
  } finally {
    if (browser) await browser.close();
    php(CLEAN + "update_option('WPLANG',''); @unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl-agb.php');");
  }
  console.log('\n' + ok + ' passed, ' + fail + ' failed');
  process.exit(fail ? 1 : 0);
})();
