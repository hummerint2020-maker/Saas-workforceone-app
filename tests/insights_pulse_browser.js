/* Attendance Insights, the Pulse look (3.31.195, docs/tasks/attendance-insights-pulse.md) in a real browser (Chromium):
   - every number opens the people behind it: a status, a part of the ring, a bar, a week cell; Esc closes and focus goes back;
   - today refreshes with the button (once per 15 s) and when coming back after more than 5 minutes away, never by itself;
     a past day never asks;
   - a phone: no sideways scroll, the date bar stays at the top, the people open in a sheet from the bottom;
   - right to left and dark mode: no sideways scroll, dark cards;
   - no JavaScript errors.
   Usage: WP_CLI="wp --path=..." node tests/insights_pulse_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080). */
const path = require('path');
let chromium, devices;
try { ({ chromium, devices } = require('playwright')); }
catch (e) { ({ chromium, devices } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const B = 'http://127.0.0.1:8080';
(async () => {
  const { execFileSync } = require('child_process');
  const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
  const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', code])).toString().trim();
  let ok = 0, fail = 0;
  const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra).slice(0, 800) : '')); } };

  execFileSync(wp[0], wp.slice(1).concat(['eval-file', path.join(__dirname, 'e2e_setup.php')]));
  const was = php("echo wp_json_encode([get_option('ews_feature_insights_pulse',null),get_option('ews_working_hours',null),get_option('ews_grace_period',null),get_option('ews_feature_dark_mode',null)]);");
  const today = php("echo current_time('Y-m-d');");
  const yday = php("echo gmdate('Y-m-d',strtotime(current_time('Y-m-d').' -1 day'));");
  // Four people today: on time at 00:05, late at 00:40 (the shift starts at 00:00, 10 minutes' grace), one not signed in yet, one on leave.
  php(`global $wpdb;$p=$wpdb->prefix;
    foreach(['ews_time_logs','ews_schedule'] as $t)$wpdb->query("DELETE FROM {$p}$t");
    update_option('ews_working_hours',['start'=>'00:00','normal_until'=>'23:59','end'=>'23:59'],false);update_option('ews_grace_period',10,false);delete_option('ews_shifts');
    $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'ipb%'");
    $mk=function($n,$i)use($wpdb,$p){$wpdb->insert($p.'ews_employees',['name'=>$n,'domain_name'=>'ipb'.$i,'email'=>'ipb'.$i.'@example.com','active'=>1,'attendance_enabled'=>1]);return $wpdb->insert_id;};
    $a=$mk('Omar Ontime',1);$b=$mk('Lina Late',2);$c=$mk('Paul Pending',3);$v=$mk('Vera Vacation',4);
    foreach(['${today}','${yday}'] as $d){foreach([$a=>'Office',$b=>'WFH',$c=>'Office',$v=>'Vacation'] as $e=>$s)$wpdb->insert($p.'ews_schedule',['employee_id'=>$e,'work_date'=>$d,'status'=>$s]);
      $wpdb->insert($p.'ews_time_logs',['employee_id'=>$a,'user_id'=>1,'work_date'=>$d,'event_type'=>'sign_in','event_at'=>$d.' 00:05:00','scheduled_status'=>'Office']);
      $wpdb->insert($p.'ews_time_logs',['employee_id'=>$b,'user_id'=>1,'work_date'=>$d,'event_type'=>'sign_in','event_at'=>$d.' 00:40:00','scheduled_status'=>'WFH']);}
    update_option('ews_feature_insights_pulse',1,false);`);

  const browser = await chromium.launch();
  const errors = [];
  const login = async (opts) => {
    const ctx = await browser.newContext(Object.assign({ serviceWorkers: 'block' }, opts));
    const page = await ctx.newPage();
    page.on('pageerror', e => /reading 'serialize'/.test(e.message) || errors.push(e.message));   // wp-admin/js/user-profile.min.js on the dashboard, not this page
    await page.goto(B + '/wp-login.php');
    await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'admin'); await Promise.all([page.waitForNavigation({ waitUntil: 'commit' }), page.click('#wp-submit')]);
    await page.waitForLoadState('load');
    return { ctx, page };
  };
  const sheetState = async page => { await page.waitForTimeout(350); return page.evaluate(() => {   // after the opening animation
    const d = document.getElementById('wfo-pulse-sheet');
    return { open: !!(d && d.open), title: d && d.querySelector('[data-pulse-sheet-title]').textContent, count: d && d.querySelector('[data-pulse-sheet-count]').textContent,
      names: d ? [...d.querySelectorAll('.wfo-pulse-person b')].map(b => b.textContent) : [], links: d ? d.querySelectorAll('a.wfo-pulse-person').length : 0,
      rect: d && d.open ? (({ top, bottom, left, right }) => ({ top, bottom, left, right }))(d.getBoundingClientRect()) : null };
  }); };

  try {
    // ---------------------------------------------------------------- computer, today
    let { ctx, page } = await login({ viewport: { width: 1280, height: 900 } });
    let asked = 0;
    page.on('request', r => { if (/action=ews_insights_today/.test(r.url())) asked++; });
    await page.goto(B + '/app/?ews_view=attendance-insights', { waitUntil: 'load' });
    check('the Pulse page opens on today', await page.locator('[data-pulse][data-live="1"]').count() === 1);
    check('the ring: 2 of 3 signed in', (await page.locator('.wfo-pulse-ringtext').innerText()).replace(/\s+/g, ' ').includes('2 of 3 signed in'));

    const st = page.locator('button.wfo-pulse-st[data-pulse-list="st:Present"]');
    await st.click();
    let s = await sheetState(page);
    check('On time opens its people', s.open && s.names.join() === 'Omar Ontime' && s.count.includes('1'), s);
    check('...a name opens the profile (admin)', s.links === 1, s);
    await page.keyboard.press('Escape');
    await page.waitForTimeout(150);
    check('Esc closes it and focus goes back to On time', !(await sheetState(page)).open && await st.evaluate(b => document.activeElement === b));

    await page.locator('circle.wfo-pulse-seg[data-pulse-list="st:Late"]').dispatchEvent('click');
    s = await sheetState(page);
    check('a part of the ring opens its list (Late)', s.open && s.names.join() === 'Lina Late', s);
    await page.keyboard.press('Escape');
    await page.locator('button.wfo-pulse-bar[data-pulse-list="bar:0"]').click();
    s = await sheetState(page);
    check('a bar opens who signed in then', s.open && s.names.join() === 'Omar Ontime', s);
    await page.keyboard.press('Escape');
    await page.locator('button.wfo-pulse-bar.is-pending').click();
    s = await sheetState(page);
    check('the striped bar opens who is still expected', s.open && s.names.join() === 'Paul Pending', s);
    await page.keyboard.press('Escape');
    await page.locator(`button.wfo-pulse-cell[data-pulse-list="cell:${today}:Office"]`).click();
    s = await sheetState(page);
    check("a week cell opens the people planned", s.open && s.names.sort().join() === 'Omar Ontime,Paul Pending', s);
    check('...a side panel on a computer', s.rect && s.rect.right >= 1279 && s.rect.top <= 1, s.rect);
    await page.keyboard.press('Escape');

    const other = page.locator(`button.wfo-pulse-cell:not([data-pulse-list^="cell:${today}:"])`).first();
    if (await other.count()) {
      await other.click();
      const subs = await page.evaluate(() => [...document.querySelectorAll('#wfo-pulse-sheet .wfo-pulse-person small')].map(n => n.textContent));
      check("another day's cell shows names and teams only, not today's Sign In (review)", subs.length > 0 && subs.every(t => !/signed in|starts/.test(t)) && await page.locator('#wfo-pulse-sheet .wfo-pulse-late').count() === 0, subs);
      await page.keyboard.press('Escape');
    }
    check('nothing was asked by itself', asked === 0, asked);
    await page.locator('[data-pulse-refresh]').click();
    await page.waitForResponse(r => /action=ews_insights_today/.test(r.url()));
    await page.waitForTimeout(200);
    check('Refresh asks once, and the day is drawn again', asked === 1 && await page.locator('[data-pulse-today]').count() === 1 && await page.locator('[data-pulse-refresh]').isEnabled());
    check('...focus stays on Refresh, and the update is announced', await page.evaluate(() => document.activeElement && document.activeElement.hasAttribute('data-pulse-refresh'))
      && /\d/.test(await page.locator('[data-pulse-said]').textContent()));
    await page.locator('[data-pulse-refresh]').click();
    await page.waitForTimeout(400);
    check('...a second press within 15 s asks nothing', asked === 1, asked);
    await page.locator('button.wfo-pulse-st[data-pulse-list="st:Late"]').click();
    s = await sheetState(page);
    check('...the new lists open after a refresh', s.open && s.names.join() === 'Lina Late', s);
    await page.keyboard.press('Escape');

    const comeBack = async (awayMs) => {
      await page.evaluate(ms => { window.wfoPulse._set(Date.now() - ms); Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => 'visible' }); document.dispatchEvent(new Event('visibilitychange')); }, awayMs);
      await page.waitForTimeout(600);
    };
    await comeBack(60 * 1000);
    check('coming back after 1 minute asks nothing', asked === 1, asked);
    await comeBack(6 * 60 * 1000);
    check('coming back after more than 5 minutes refreshes once', asked === 2, asked);
    await ctx.close();

    // ---------------------------------------------------------------- a past day never asks
    ({ ctx, page } = await login({ viewport: { width: 1280, height: 900 } }));
    asked = 0;
    page.on('request', r => { if (/action=ews_insights_today/.test(r.url())) asked++; });
    await page.goto(B + '/app/?ews_view=attendance-insights&focus_date=' + yday, { waitUntil: 'load' });
    await page.evaluate(() => { window.wfoPulse._set(Date.now() - 10 * 60 * 1000); document.dispatchEvent(new Event('visibilitychange')); });
    await page.waitForTimeout(500);
    check('a past day: no Refresh, never asks', await page.locator('[data-pulse-refresh]').count() === 0 && asked === 0);
    check('...the final picture: Absent, no "not signed in yet"', await page.locator('[data-pulse-list="st:Absent"]').count() > 0 && await page.locator('button[data-pulse-list="st:Pending"]').count() === 0);
    await ctx.close();

    // ---------------------------------------------------------------- phone
    ({ ctx, page } = await login(Object.assign({}, devices['iPhone 13'], { viewport: { width: 375, height: 812 } })));
    await page.goto(B + '/app/?ews_view=attendance-insights', { waitUntil: 'load' });
    let w = await page.evaluate(() => ({ sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth }));
    check('phone: no sideways scroll', w.sw <= w.cw, w);
    check('...the week is a list of days, not the table', await page.locator('.wfo-pulse-days').isVisible() && !(await page.locator('.wfo-pulse-heatwrap').isVisible()));
    await page.evaluate(() => window.scrollTo(0, 600));
    await page.waitForTimeout(150);
    const top = await page.locator('.wfo-pulse-datebar').evaluate(n => ({ pos: getComputedStyle(n).position, top: n.getBoundingClientRect().top }));
    check('...the date bar stays at the top', top.pos === 'sticky' && top.top >= -1 && top.top < 80, top);
    await page.locator('button.wfo-pulse-st[data-pulse-list="st:Present"]').click();
    s = await sheetState(page);
    check('...the people open in a sheet from the bottom', s.open && Math.abs(s.rect.bottom - 812) < 2 && s.rect.left <= 1, s.rect);
    await ctx.close();

    // ---------------------------------------------------------------- right to left and dark
    php("update_option('ews_feature_dark_mode',1,false); update_user_meta(1,'ews_app_theme','dark');");
    ({ ctx, page } = await login({ viewport: { width: 390, height: 844 }, isMobile: true }));
    await page.goto(B + '/app/?ews_view=attendance-insights', { waitUntil: 'load' });
    await page.evaluate(() => { document.documentElement.dir = 'rtl'; });
    await page.waitForTimeout(150);
    w = await page.evaluate(() => ({ sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth }));
    check('right to left: no sideways scroll', w.sw <= w.cw, w);
    const bg = await page.locator('.wfo-pulse-card').first().evaluate(n => getComputedStyle(n).backgroundColor);
    const lum = (bg.match(/\d+/g) || [255, 255, 255]).slice(0, 3).map(Number).reduce((a, b) => a + b, 0) / 3;
    check('dark: the cards are dark', lum < 80, bg);
    await ctx.close();

    check('no JavaScript errors', errors.length === 0, errors);
  } finally {
    const [pz, hours, grace, dark] = JSON.parse(was);
    const put = (k, v) => v === null ? `delete_option('${k}');` : `update_option('${k}',json_decode('${JSON.stringify(v).replace(/'/g, "\\'")}',true),false);`;
    php(put('ews_feature_insights_pulse', pz) + put('ews_working_hours', hours) + put('ews_grace_period', grace) + put('ews_feature_dark_mode', dark) + "delete_user_meta(1,'ews_app_theme');");
    await browser.close();
  }
  console.log(`\n${ok} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
