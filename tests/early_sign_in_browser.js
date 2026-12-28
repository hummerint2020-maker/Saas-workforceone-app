/* Sign In opens before the shift's start (3.31.225, docs/tasks/early-sign-in.md; assets/js/time.js), in Chromium on a phone: the page left open
   is read again when Sign In opens; not while a window is open or something is being written; without internet at that moment the button opens on its
   own; a copy kept for offline use holds nothing back.
   Usage: WP_CLI="wp --path=..." S=<state dir> node tests/early_sign_in_browser.js   (http://127.0.0.1:8080, emp1 / emp1pass; wipes test data) */
const path = require('path');
let chromium, devices;
try { ({ chromium, devices } = require('playwright')); }
catch (e) { ({ chromium, devices } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const { execFileSync } = require('child_process');
const B = 'http://127.0.0.1:8080', wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
const run = a => execFileSync(wp[0], wp.slice(1).concat(a), { env: Object.assign({ S: '/tmp' }, process.env) }).toString().trim();
const php = code => run(['eval', 'global $wpdb;$p=$wpdb->prefix;' + code]).split('\n').pop();
let ok = 0, fail = 0;
const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
run(['eval-file', path.join(__dirname, 'e2e_setup.php')]);
// The site's clock is moved by its time zone, as in tests/e2e_early_sign_in.py. The day is fixed, so both clocks stay on it.
const day = php("echo gmdate('Y-m-d');");
const clock = hm => php(`$want=strtotime('${day} ${hm} UTC')+60;update_option('timezone_string','');update_option('gmt_offset',floor(($want-time())/60)/60);echo current_time('H:i');`);
(async () => {
  const keep = php("echo wp_json_encode(['ews_shifts'=>get_option('ews_shifts',null),'ews_feature_face_signin'=>get_option('ews_feature_face_signin',null)]);");
  const browser = await chromium.launch();
  try {
    php(`foreach(['ews_employee_shift_periods','ews_shift_versions','ews_time_logs','ews_schedule'] as $t)$wpdb->query("DELETE FROM {$p}$t");update_option('ews_feature_face_signin',0,false);
      update_option('ews_shifts',[['id'=>101,'name'=>'Morning','start'=>'09:00','end'=>'17:00','grace'=>10,'sign_in_cutoff_minutes'=>240,'overnight'=>0,'active'=>1,'sign_in_early_minutes'=>30]],false);
      $e=(int)$wpdb->get_var("SELECT id FROM {$p}ews_employees LIMIT 1");$wpdb->update($p.'ews_employees',['default_shift_id'=>101],['id'=>$e]);$wpdb->insert($p.'ews_schedule',['employee_id'=>$e,'work_date'=>'${day}','status'=>'Office']);`);
    const open = async () => {
      const c = await browser.newContext(Object.assign({}, devices['Pixel 7'], { geolocation: { latitude: 30.0444, longitude: 31.2357 }, permissions: ['geolocation'], serviceWorkers: 'block' }));
      await c.request.get(B + '/wp-login.php');
      await c.request.post(B + '/wp-login.php', { form: { log: 'emp1', pwd: 'emp1pass', testcookie: '1' } });
      return c;
    };
    const page = async (c, copy) => {
      const p = await c.newPage(); p.loads = 0;
      p.on('load', () => p.loads++);
      await p.clock.install();
      if (copy) await p.addInitScript(() => { window.WFO_OFFLINE_COPY = Date.now(); });
      await p.goto(B + '/app/?ews_view=time');
      await p.clock.runFor(1500);
      await p.waitForFunction(() => !document.getElementById('ews-location-gate') || document.getElementById('ews-location-gate').classList.contains('is-ready'), null, { polling: 100 });
      await p.clock.runFor(500);
      return p;
    };
    const btn = p => p.locator('.ews-time-btn.sign-in').first();
    const state = async p => ({ disabled: await btn(p).isDisabled(), loads: p.loads, held: await btn(p).getAttribute('data-opens-in') });
    const wait = async (p, loads) => { for (let i = 0; i < 50 && p.loads < loads; i++) await new Promise(r => setTimeout(r, 100)); };

    const now = clock('08:12');
    check('the site is at 8:12', /^08:1[123]$/.test(now), now);
    const c1 = await open(), c2 = await open(), c3 = await open(), c4 = await open();   // one after the other: logins at the same moment overwrite each other's session
    const [left, busy, off, copy] = await Promise.all([page(c1), page(c2), page(c3), page(c4, true)]);
    if (!await btn(left).count()) console.log('page: ' + (await left.locator('body').innerText()).slice(0, 400));
    let s = await state(left);
    check('at 8:12, with the location in hand, the button still waits', s.disabled && Number(s.held) > 900, s);
    s = await state(copy);
    check('...on a copy kept for offline use it does not: the press is kept and decided later, as before', !s.disabled && s.held === null, s);
    clock('08:31');
    await busy.evaluate(() => { const m = document.querySelector('.ews-face-modal') || document.body.appendChild(Object.assign(document.createElement('div'), { className: 'ews-face-modal' })); m.classList.add('is-open'); });
    await c3.setOffline(true);
    await Promise.all([left, busy, off].map(p => p.clock.runFor(20 * 60 * 1000)));
    await wait(left, 2);
    s = await state(left);
    check('when Sign In opens, the page left open is read again', s.loads === 2 && s.held === null, s);
    check('...and says so', (await left.locator('.ews-time-window').innerText()).includes('Sign In is available now.'));
    s = await state(busy);
    check('...not over an open window (the camera)', s.loads === 1, s);
    await busy.evaluate(() => document.querySelector('.ews-face-modal').classList.remove('is-open'));
    await busy.clock.runFor(2000); await wait(busy, 2);
    check('......once it is closed', busy.loads === 2, busy.loads);
    s = await state(off);
    check('...without internet at that moment the button opens on its own', s.loads === 1 && !s.disabled && s.held === null, s);
    await c3.setOffline(false);
    await off.clock.runFor(2000); await wait(off, 2);
    check('......and the page is read again when it is back', off.loads === 2, off.loads);
    await left.clock.runFor(5 * 60 * 1000);
    check('it does not go on reading itself again', left.loads === 2, left.loads);
  } finally {
    php(`foreach(json_decode('${keep.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}',true) as $k=>$v)$v===null?delete_option($k):update_option($k,$v,false);update_option('timezone_string','UTC');update_option('gmt_offset',0);
      foreach(['ews_employee_shift_periods','ews_shift_versions'] as $t)$wpdb->query("DELETE FROM {$p}$t");$wpdb->query("UPDATE {$p}ews_employees SET default_shift_id=0");`);
    await browser.close();
  }
  console.log(`${ok}/${ok + fail} passed`);
  process.exit(fail ? 1 : 0);
})().catch(e => { console.log('FAIL', e.message); process.exit(1); });
