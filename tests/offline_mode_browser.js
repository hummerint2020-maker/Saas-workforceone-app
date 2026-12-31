/* Offline mode (3.31.183) in a real browser (Chromium), with its service worker:
   - online: the phone's key is made and registered, the allowed pages are kept per person (never My Pay);
   - no internet: a kept page opens read-only with the "last updated" bar, what needs internet is turned off;
   - Sign In pressed offline on a kept page: kept on the phone (signed, encrypted), "1 waiting to send";
     back online it is sent and recorded with Source "offline";
   - a page opened online that then loses the network: Sign Out kept and sent when the network returns;
   - Log out with a press not sent: "Stay" keeps it, "Log out anyway" removes the kept pages and presses;
   - no JavaScript errors.
   The server's state (cut off) is set by the flag file of tests/offline_browser.js's mu-plugin, made again here.
   Usage: WP_CLI="wp --path=..." node tests/offline_mode_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080) */
const { chromium } = require('playwright');
const B = 'http://127.0.0.1:8080';
const SHOTS = process.env.OFFLINE_SHOTS || '';
(async () => {
  const { execFileSync } = require('child_process');
  const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
  const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', code])).toString().trim();
  let ok = 0, fail = 0;
  const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
  const shot = async (page, name) => { if (SHOTS) await page.screenshot({ path: SHOTS + '/' + name + '.png' }); };
  const sleep = ms => new Promise(r => setTimeout(r, ms));

  const MU = "WPMU_PLUGIN_DIR.'/ews-e2e-offline.php'";
  php("$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); file_put_contents(" + MU + ", '<?php $f=__DIR__.\"/ews-e2e-offline.flag\"; $u=$_SERVER[\"REQUEST_URI\"]??\"\"; if(is_file($f)){ $m=trim((string)file_get_contents($f)); $app=strpos($u,\"/app/\")===0 || strpos($u,\"ews_pwa=ping\")!==false; if($m===\"cut\" && ($app || strpos($u,\"admin-post.php\")!==false)){ header(\"Content-Length: 5\"); header(\"Content-Length: 9\", false); exit(\"gone!\"); } }');");
  const server = mode => php(mode ? "file_put_contents(WPMU_PLUGIN_DIR.'/ews-e2e-offline.flag','" + mode + "');" : "@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-offline.flag');");
  server('');
  const EID = Number(php("global $wpdb; echo (int)$wpdb->get_var($wpdb->prepare(\"SELECT id FROM {$wpdb->prefix}ews_employees WHERE wp_user_id=%d\",get_user_by('login','emp1')->ID));"));
  const UID = Number(php("echo (int)get_user_by('login','emp1')->ID;"));
  php("global $wpdb; $p=$wpdb->prefix; foreach(['ews_signin_attempts','ews_time_logs','ews_audit_log','ews_attendance_corrections','ews_notifications'] as $t)$wpdb->query(\"DELETE FROM {$p}$t\");"
    + " $wpdb->query($wpdb->prepare(\"DELETE FROM {$p}ews_schedule WHERE employee_id=%d\"," + EID + "));"
    + " $wpdb->insert($p.'ews_schedule',['employee_id'=>" + EID + ",'work_date'=>current_time('Y-m-d'),'status'=>'Office']);"
    + " update_option('ews_working_days',[0,1,2,3,4,5,6],false); update_option('ews_working_hours',['start'=>date('H:i',max(strtotime(current_time('Y-m-d')),current_time('timestamp')-3600)),'end'=>'23:59','normal_until'=>'23:59','sign_in_cutoff_minutes'=>1440],false);"
    + " foreach(['ews_feature_face_signin'=>0,'ews_presence_qr_signin'=>0,'ews_feature_breaks'=>0,'ews_feature_corrections'=>1] as $k=>$v)update_option($k,$v,false);"
    + " update_option('ews_offline_screen',['enabled'=>1],false); update_option('ews_offline_mode',['enabled'=>1,'max_delay_hours'=>12,'monthly_cap'=>8],false);"
    + " foreach(['ews_offline_devices','ews_offline_presses'] as $t)$wpdb->query(\"DROP TABLE IF EXISTS {$p}$t\");"
    + " $m=new EWS_Manager_V31_1(); $r=new ReflectionMethod($m,'ensure_offline_mode_schema'); $r->setAccessible(true); $r->invoke($m);");
  const logs = () => JSON.parse(php("global $wpdb; echo wp_json_encode($wpdb->get_results($wpdb->prepare(\"SELECT event_type,source FROM {$wpdb->prefix}ews_time_logs WHERE employee_id=%d ORDER BY id\"," + EID + "),ARRAY_A));") || '[]');

  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, permissions: ['geolocation'], geolocation: { latitude: 30.0444, longitude: 31.2357, accuracy: 20 } });
  // The app added to the Home Screen (offline Sign In works there only): display-mode standalone.
  await ctx.addInitScript(() => { const mm = window.matchMedia.bind(window); window.matchMedia = q => /display-mode:\s*standalone/.test(q) ? { matches: true, media: q, addListener() {}, removeListener() {}, addEventListener() {}, removeEventListener() {} } : mm(q); });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', e => /Transition was aborted because of invalid state/.test(e.message) || errors.push(page.url() + ': ' + e.message));
  const ready = () => page.evaluate(async () => {
    const reg = await navigator.serviceWorker.ready;
    try { await reg.update(); } catch (e) {}
    for (let i = 0; i < 40 && (reg.installing || reg.waiting || (reg.active && reg.active.state !== 'activated')); i++) await new Promise(r => setTimeout(r, 250));
    return !!reg.active;
  });
  const idb = (store, key) => page.evaluate(([s, k]) => new Promise(ok => {
    const r = indexedDB.open('wfo-offline', 1);
    r.onupgradeneeded = () => { const d = r.result; ['keys', 'anchor', 'queue', 'session'].forEach(n => { if (!d.objectStoreNames.contains(n)) d.createObjectStore(n); }); };
    r.onsuccess = () => { const t = r.result.transaction(s).objectStore(s); const q = k ? t.get(k) : t.getAll(); q.onsuccess = () => ok(k ? (q.result ? { device_id: q.result.device_id, user: q.result.user, has: !!q.result.sign } : null) : q.result.map(x => ({ uuid: x.uuid, type: x.type, enc: x.ct instanceof ArrayBuffer }))); q.onerror = () => ok(null); };
    r.onerror = () => ok(null);
  }), [store, key || null]).catch(() => null);
  const waitFor = async (fn, ms) => { const end = Date.now() + (ms || 15000); let v; while (Date.now() < end) { v = await fn(); if (v) return v; await sleep(400); } return v; };
  const offline = async on => { await ctx.setOffline(on); server(on ? 'cut' : ''); };
  const kept = () => page.evaluate(async uid => { const c = await caches.open('wfo-pages-u' + uid); return (await c.keys()).map(r => new URL(r.url).searchParams.get('ews_view') || 'dashboard'); }, UID);
  const gateReady = () => page.waitForSelector('#ews-location-gate', { state: 'detached', timeout: 20000 }).then(() => true).catch(() => false);

  await page.goto(B + '/wp-login.php');
  await page.fill('#user_login', 'emp1'); await page.fill('#user_pass', 'emp1pass'); await Promise.all([page.waitForNavigation({ waitUntil: 'commit' }), page.click('#wp-submit')]);
  await page.goto(B + '/app/?ews_view=time');
  await ready(); await page.reload(); await ready();

  // ------------------------------------------------------------ online: the key and the kept pages
  const key = await waitFor(() => idb('keys', 'k'));
  check('the phone key is made and registered', key && key.device_id > 0 && key.user === UID && key.has, key);
  check('...the server has it', Number(php("global $wpdb; echo (int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$wpdb->prefix}ews_offline_devices WHERE revoked_at IS NULL\");")) === 1);
  check('...and an anchor for this page', !!(await waitFor(() => page.evaluate(() => new Promise(ok => { const r = indexedDB.open('wfo-offline', 1); r.onsuccess = () => { const q = r.result.transaction('anchor').objectStore('anchor').get('a'); q.onsuccess = () => ok(q.result && q.result.a && q.result.a.sig ? 1 : 0); }; r.onerror = () => ok(0); })))));
  for (const v of ['time', 'schedule', 'profile', 'pay']) { await page.goto(B + '/app/?ews_view=' + v); await sleep(600); }
  const pages = await waitFor(async () => { const k = await kept(); return k.includes('schedule') && k.includes('time') ? k : null; });
  check('the allowed pages are kept on the phone', pages && pages.includes('time') && pages.includes('schedule') && pages.includes('profile'), pages);
  check('...never My Pay', pages && !pages.includes('pay'), pages);
  check('My Profile shows "This phone"', await page.goto(B + '/app/?ews_view=profile').then(() => page.waitForSelector('#wfo-om-device', { timeout: 8000 })).then(() => true).catch(() => false));
  await shot(page, 'om-profile-device');

  // ------------------------------------------------------------ a page opened online that loses the network: kept, sent, automatic
  await page.goto(B + '/app/?ews_view=time'); await gateReady();
  await offline(true);
  await page.click('.ews-time-btn.sign-in');
  const q1 = await waitFor(async () => { const q = await idb('queue'); return q && q.length ? q : null; });
  check('Sign In with the network lost is kept on the phone, encrypted', q1 && q1.length === 1 && q1[0].type === 'sign_in' && q1[0].enc, q1);
  check('...the employee is told it is not recorded yet', /not recorded yet/i.test(await page.locator('#wfo-om-toast').innerText().catch(() => '')));
  check('..."1 waiting to send"', /1/.test(await page.locator('#wfo-om-chip').innerText().catch(() => '')));
  check('...and nothing reached the server', logs().length === 0);
  await shot(page, 'om-time-saved');
  // The page's own "back online" sending is held off, so only the press's wait can send the kept Sign In first (review 3.31.193, 5):
  // without it, the Sign Out would reach the server first.
  await page.evaluate(() => window.addEventListener('online', e => e.stopImmediatePropagation(), true));
  await offline(false);
  // Back online and Sign Out pressed at once (owner, 3.31.193): the button shows it is working, and the kept Sign In reaches the
  // server first. The Sign Out is then removed so the rest runs as before.
  const outBtn = page.locator('form:not([hidden]) button.ews-time-btn.out').first();
  // The spinner is noted in the page the moment it shows (the press may finish and the page change within a few milliseconds).
  await outBtn.evaluate(b => {
    sessionStorage.removeItem('t-busy'); sessionStorage.removeItem('t-said');
    new MutationObserver(() => { if (b.closest('form').dataset.wfoBusy && b.classList.contains('ews-submit-loading') && b.disabled) sessionStorage.setItem('t-busy', '1'); }).observe(b.closest('form'), { attributes: true, subtree: true });   // the form and its button: whichever changes last
    // What the line under the buttons said, in order (owner, 3.31.193).
    new MutationObserver(() => { const n = document.querySelector('.ews-sign-status'); if (n && n.textContent) { const a = JSON.parse(sessionStorage.getItem('t-said') || '[]'); if (a[a.length - 1] !== n.textContent) { a.push(n.textContent); sessionStorage.setItem('t-said', JSON.stringify(a)); } } }).observe(document.body, { childList: true, subtree: true, characterData: true });
  });
  await outBtn.click({ noWaitAfter: true });
  const both = await waitFor(() => { const l = logs(); return l.length >= 2 ? l : null; }, 25000);
  check('...the kept Sign In reaches the server first, then the Sign Out', both && both[0].event_type === 'sign_in' && both[0].source === 'offline' && both[1].event_type === 'sign_out', both || logs());
  await page.waitForLoadState('domcontentloaded').catch(() => {});
  check('...and the button showed it was working', await page.evaluate(() => sessionStorage.getItem('t-busy')).catch(() => null) === '1');
  const said = JSON.parse(await page.evaluate(() => sessionStorage.getItem('t-said')).catch(() => '[]') || '[]');
  check('...and the line under it said what was happening: the saved press first, then the connection, then recording', said[0] === 'Sending the presses saved on this phone first…' && said.includes('Checking the connection…') && said[said.length - 1] === 'Recording your Sign Out…', said);
  php("global $wpdb; $wpdb->query($wpdb->prepare(\"DELETE FROM {$wpdb->prefix}ews_time_logs WHERE employee_id=%d AND event_type='sign_out'\"," + EID + "));");
  const rec = await waitFor(() => { const l = logs(); return l.length ? l : null; }, 20000);
  check('back online: recorded automatically with Source "offline" (the same page: its time is proven)', rec && rec.length === 1 && rec[0].source === 'offline', rec);
  check('...and removed from the phone', (await waitFor(async () => { const q = await idb('queue'); return q && q.length === 0 ? 1 : 0; })) === 1);

  // ------------------------------------------------------------ no internet: a kept page, read-only; a press there goes to the manager
  await page.reload(); await sleep(800);   // the Sign In / Out page kept again, now showing Sign Out
  await offline(true);
  await page.goto(B + '/app/?ews_view=schedule').catch(() => {});
  check('offline: the kept Schedule opens', await page.evaluate(() => !!window.WFO_OFFLINE_COPY).catch(() => false));
  check('...with the "last updated" bar', await page.locator('#wfo-om-bar').isVisible().catch(() => false));
  await shot(page, 'om-saved-schedule');
  await page.goto(B + '/app/?ews_view=time').catch(() => {});
  check('offline: the kept Sign In / Out page opens', await page.evaluate(() => !!window.WFO_OFFLINE_COPY).catch(() => false));
  await gateReady();
  // A later minute than the Sign In: a correction's Sign Out must come after it (the same minute is refused as out of order).
  const inMin = Number(php("global $wpdb; echo (int)floor(strtotime((string)$wpdb->get_var(\"SELECT MAX(event_at) FROM {$wpdb->prefix}ews_time_logs\"))/60);"));
  while (Math.floor(Number(php("echo current_time('timestamp');")) / 60) <= inMin) await sleep(2000);
  await page.click('.ews-time-btn.out');
  const q2 = await waitFor(async () => { const q = await idb('queue'); return q && q.length ? q : null; });
  check('Sign Out on a kept page is kept on the phone', q2 && q2.length === 1 && q2[0].type === 'sign_out', q2);
  await offline(false);
  await sleep(500);
  await page.goto(B + '/app/?ews_view=time');
  const cx = await waitFor(() => { const r = JSON.parse(php("global $wpdb; echo wp_json_encode($wpdb->get_results(\"SELECT type,source FROM {$wpdb->prefix}ews_attendance_corrections\",ARRAY_A));") || '[]'); return r.length ? r : null; }, 20000);
  check('...back online it goes to the manager (the app was opened again offline: owner), as an Offline correction', cx && cx[0].source === 'offline' && cx[0].type === 'out',
    cx || php("global $wpdb; echo wp_json_encode($wpdb->get_results(\"SELECT event_type,decision,reason FROM {$wpdb->prefix}ews_offline_presses ORDER BY id\"));"));
  check('...and nothing was added to the day', logs().length === 1, logs());
  await shot(page, 'om-time-back');

  // ------------------------------------------------------------ Log out with a press not sent
  await page.reload(); await gateReady();
  await offline(true);
  const btn = await page.$('.ews-time-btn.sign-in:visible') || await page.$('.ews-time-btn.out:visible');
  if (btn) await btn.click();
  await waitFor(async () => { const q = await idb('queue'); return q && q.length ? 1 : 0; });
  await ctx.setOffline(false);   // the phone has a network, the server does not answer: the press stays
  await page.evaluate(() => { const a = document.querySelector('a[href*="action=logout"]'); if (a) a.click(); });
  const dlg = await page.waitForSelector('.wfo-om-dialog', { timeout: 10000 }).then(() => true).catch(() => false);
  check('Log out with a press not sent asks first', dlg);
  await shot(page, 'om-logout-guard');
  await page.click('.wfo-om-dialog .is-soft').catch(() => {});
  check('..."Stay" keeps the press', ((await idb('queue')) || []).length === 1);
  server('');
  await page.evaluate(() => { const a = document.querySelector('a[href*="action=logout"]'); if (a) a.click(); });
  await page.waitForSelector('.wfo-om-dialog', { timeout: 10000 }).catch(() => {});
  if (await page.$('.wfo-om-dialog')) await Promise.all([page.waitForNavigation({ timeout: 15000 }).catch(() => {}), page.click('.wfo-om-dialog .is-danger')]);
  await sleep(1000);
  check('..."Log out anyway" removes the kept pages', (await page.evaluate(async () => (await caches.keys()).filter(k => k.indexOf('wfo-pages-') === 0).length).catch(() => -1)) === 0);
  check('...and the presses and key on the phone', ((await idb('queue')) || []).length === 0 && !(await idb('keys', 'k')));
  check('...and the server revoked the key', Number(php("global $wpdb; echo (int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$wpdb->prefix}ews_offline_devices WHERE revoked_at IS NULL\");")) === 0);

  check('no JavaScript errors', errors.length === 0, errors);
  server('');
  php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-offline.php'); delete_option('ews_offline_mode');");
  await browser.close();
  console.log(ok + '/' + (ok + fail) + ' passed');
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
