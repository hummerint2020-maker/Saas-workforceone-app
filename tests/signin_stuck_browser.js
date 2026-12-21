/* Sign In buttons that did nothing until the phone restarted (3.31.192), in a real browser (Chromium):
   - a press whose request never gets an answer: the buttons are locked at first (no second send), and after 25 s they work again
     with "No answer from the server yet"; a second press is sent;
   - a normal press: recorded, and no such message on the page that follows;
   - a location service that answers neither way: after 20 s the timeout message and Try again, instead of waiting for ever;
   - offline mode on (the installed app), online: a press right after the page opened is sent at once (3.31.193).
   Usage: WP_CLI="wp --path=..." node tests/signin_stuck_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080) */
const { chromium } = require('playwright');
const B = 'http://127.0.0.1:8080';
(async () => {
  const { execFileSync } = require('child_process');
  const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
  const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', code])).toString().trim();
  let ok = 0, fail = 0;
  const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };

  const EID = Number(php("global $wpdb; echo (int)$wpdb->get_var($wpdb->prepare(\"SELECT id FROM {$wpdb->prefix}ews_employees WHERE wp_user_id=%d\",get_user_by('login','emp1')->ID));"));
  const reset = () => php("global $wpdb; $p=$wpdb->prefix; $wpdb->query($wpdb->prepare(\"DELETE FROM {$p}ews_time_logs WHERE employee_id=%d\"," + EID + "));"
    + " $wpdb->query($wpdb->prepare(\"DELETE FROM {$p}ews_schedule WHERE employee_id=%d\"," + EID + "));"
    + " $wpdb->insert($p.'ews_schedule',['employee_id'=>" + EID + ",'work_date'=>current_time('Y-m-d'),'status'=>'Office']);"
    + " update_option('ews_working_days',[0,1,2,3,4,5,6],false); update_option('ews_working_hours',['start'=>date('H:i',max(strtotime(current_time('Y-m-d')),current_time('timestamp')-3600)),'end'=>'23:59','normal_until'=>'23:59'],false);"
    + " delete_option('ews_offline_screen'); update_option('ews_feature_face_signin',0); update_option('ews_presence_qr_signin',1);");   // face off (it would catch the press first); the QR window on the page   // a face check would catch the press first
  const signedIn = () => Number(php("global $wpdb; echo (int)$wpdb->get_var($wpdb->prepare(\"SELECT COUNT(*) FROM {$wpdb->prefix}ews_time_logs WHERE employee_id=%d AND event_type='sign_in'\"," + EID + "));"));
  const faceWas = php("echo (string)get_option('ews_feature_face_signin','');"), qrWas = php("echo (string)get_option('ews_presence_qr_signin','');");
  reset();

  const browser = await chromium.launch();
  const login = async ctx => {
    const page = await ctx.newPage();
    await page.goto(B + '/wp-login.php');
    await page.fill('#user_login', 'emp1'); await page.fill('#user_pass', 'emp1pass');
    await Promise.all([page.waitForURL(u => !/wp-login/.test(u.toString()), { waitUntil: 'domcontentloaded' }), page.click('#wp-submit', { noWaitAfter: true })]);
    return page;
  };
  const errors = [];

  // ------------------------------------------------------------------ a press with no answer
  let ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, permissions: ['geolocation'], geolocation: { latitude: 30.0444, longitude: 31.2357 } });
  let page = await login(ctx);
  page.on('pageerror', e => /\/wp-admin\/js\//.test(String(e.stack)) || errors.push(e.message));   // WordPress's own profile page after login is not this test's
  await page.goto(B + '/app/?ews_view=time', { waitUntil: 'domcontentloaded' });
  await page.waitForSelector('#ews-location-gate', { state: 'detached', timeout: 10000 }).catch(() => {});
  const btn = page.locator('form:not([hidden]) button.ews-time-btn.sign-in').first();
  check('the time page: Sign In ready once the location is in', await btn.isEnabled().catch(() => false));
  // The server not answering: the press is held in the page after the form locks (a window listener runs after the guard on
  // document), so the page stays as it does while a request waits for an answer that never comes. (A request held on the server
  // stops the browser's test protocol until the answer, so the page could not be read meanwhile.)
  await page.evaluate(() => { window.__hold = true; window.__sent = 0; window.addEventListener('submit', e => { if (e.defaultPrevented) return; window.__sent++; if (window.__hold) e.preventDefault(); }); });
  const sent = () => page.evaluate(() => window.__sent);
  // A face check already used (as after the face window): the watchdog must make the next press check the face again.
  await btn.evaluate(b => { const f = b.form; f.querySelector('input[name="face_verified"]').value = '1'; let t = f.querySelector('input[name="face_token"]'); if (!t) { t = document.createElement('input'); t.type = 'hidden'; t.name = 'face_token'; f.appendChild(t); } t.value = 'used-token'; });
  const t0 = Date.now();
  await btn.click();
  await page.waitForTimeout(1500);
  check('...pressed: sent once, the button locked (no second send)', await sent() === 1 && !(await btn.isEnabled()), await sent());
  await page.evaluate(() => { const b = document.querySelector('form:not([hidden]) button.ews-time-btn.sign-in'); const was = b.disabled; b.disabled = false; b.click(); b.disabled = was; });   // a tap that reaches the form anyway
  check('...a second tap while waiting sends nothing', await sent() === 1, await sent());
  const status = () => page.evaluate(() => { const n = document.querySelector('.ews-sign-status'); return n ? (n.classList.contains('is-slow') ? 'slow:' : '') + n.textContent : ''; });
  check('...the line under the button says what is happening', await status() === 'Recording your Sign In…', await status());
  await page.waitForTimeout(Math.max(0, 9000 - (Date.now() - t0)));
  check('...after 8 s: the connection is slow, still trying', /^slow:The connection is slow\. Still trying/.test(await status()), await status());
  await page.waitForSelector('#ews-stuck-modal', { timeout: 30000 }).catch(() => {});
  const waited = Date.now() - t0;
  check('...no answer: after about 25 s the message', await page.locator('#ews-stuck-modal').count() === 1 && waited >= 24000 && waited < 30000, waited);
  check('...it says what to do', /No answer from the server yet/.test(await page.locator('#ews-stuck-modal h3').innerText().catch(() => ''))
    && /internet connection/.test(await page.locator('#ews-stuck-modal p').innerText().catch(() => '')));
  check('...and the button works again', await btn.isEnabled() && await btn.getAttribute('aria-busy') === null);
  check('...and the line under it is gone', await status() === '', await status());
  check('...and a face check already used is asked again', await btn.evaluate(b => { const f = b.form; return f.querySelector('input[name="face_verified"]').value === '0' && f.querySelector('input[name="face_token"]').value === ''; }));
  await page.locator('#ews-stuck-modal .ews-ux-ok').click();
  check('...OK closes the message', await page.locator('#ews-stuck-modal').count() === 0);
  // Sent by script after the face check (f.submit() fires no submit event): the same spinner and line (owner, 3.31.193).
  await btn.evaluate(b => { const f = b.form; f.dataset.ewsSubmitting = ''; window.ewsMarkSending(f); });   // the very form of the button checked
  await page.waitForFunction(() => /Recording/.test((document.querySelector('.ews-sign-status') || {}).textContent || ''), null, { timeout: 2000 }).catch(() => {});   // the text is set on the next frame
  const fs = await btn.evaluate(b => ({ dis: b.disabled, loading: b.classList.contains('ews-submit-loading'), action: (b.form.querySelector('input[name="action"]') || {}).value, sending: b.form.dataset.ewsSubmitting }));
  check('a face-checked send: the button shows it is working, with the line', fs.dis && fs.loading && /Recording your Sign In/.test(await status()), { fs, line: await status() });
  await btn.evaluate(b0 => { const f = b0.form; f.dataset.ewsSubmitting = ''; f.dataset.ewsSubmitAt = ''; window.ewsSignStatus(f, null); f.querySelectorAll('button').forEach(b => { b.disabled = false; b.classList.remove('ews-submit-loading'); const x = b.querySelector('.ews-btn-spinner'); if (x) x.remove(); }); });
  // QR Sign In: the press inside the QR window shows the spinner and the line there (dark text on the white card).
  const qr = await page.evaluate(() => {
    const f = document.getElementById('wfo-qr-form'); if (!f) return null;
    document.getElementById('wfo-qr-modal').classList.add('is-open');
    const b = document.getElementById('wfo-qr-submit'); b.disabled = false; f.requestSubmit(b);
    const n = f.parentNode.querySelector(':scope > .ews-sign-status');
    return { busy: b.disabled && b.classList.contains('ews-submit-loading'), line: !!n };
  });
  await page.waitForTimeout(300);
  const qrLine = await page.evaluate(() => { const n = document.querySelector('#wfo-qr-form ~ .ews-sign-status'); return n ? [n.textContent, getComputedStyle(n).color] : null; });
  check('QR Sign In: the button shows it is working, with the line in the QR window', qr !== null && (qr.busy && qrLine && /Recording your Sign In/.test(qrLine[0]) && qrLine[1] !== 'rgba(255, 255, 255, 0.9)'), { qr, qrLine });
  await page.evaluate(() => { const f = document.getElementById('wfo-qr-form'); if (f) { f.dataset.ewsSubmitting = ''; window.ewsSignStatus(f, null); } document.getElementById('wfo-qr-modal') && document.getElementById('wfo-qr-modal').classList.remove('is-open'); });
  await page.evaluate(() => { window.__hold = false; });
  await Promise.all([page.waitForURL(u => /time_success|ews_note_sig/.test(u.toString()), { timeout: 20000 }).catch(() => {}), btn.click()]);
  check('...pressed again: sent and recorded', signedIn() === 1, { signed: signedIn(), url: page.url() });
  await ctx.close();

  // ------------------------------------------------------------------ a location service that never answers
  reset();
  // Allowed (not the browser's own question, which the screen waits for), but the location service never answers: each request is
  // kept so the test can answer it late.
  ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, permissions: ['geolocation'] });
  await ctx.addInitScript(() => { window.__geo = []; try { Object.defineProperty(navigator, 'geolocation', { value: { getCurrentPosition: function (ok, no) { window.__geo.push({ ok: ok, no: no }); }, watchPosition: function () { return 0; }, clearWatch: function () {} }, configurable: true }); } catch (e) {} });
  page = await login(ctx);
  page.on('pageerror', e => /\/wp-admin\/js\//.test(String(e.stack)) || errors.push(e.message));   // WordPress's own profile page after login is not this test's
  await page.goto(B + '/app/?ews_view=time', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(3000);
  check('a stuck location service: the screen waits at first', await page.locator('#ews-location-gate').count() === 1 && await page.locator('#ews-location-retry').isHidden());
  await page.waitForTimeout(18500);
  check('...after 20 s: the timeout message and Try again', await page.locator('#ews-location-retry').isVisible().catch(() => false)
    && /timed out/.test(await page.locator('#ews-location-message').innerText().catch(() => '')));
  await page.locator('#ews-location-retry').click();
  await page.waitForTimeout(1000);
  check('...Try again asks again (waiting, no message for 20 s)', await page.locator('#ews-location-retry').isHidden());
  // Review 3.31.192, 1: the first request answers late with a position, then the second fails: the position wins.
  await page.evaluate(() => { window.__geo[0].ok({ coords: { latitude: 30.0444, longitude: 31.2357, accuracy: 10 }, timestamp: Date.now() }); });
  await page.waitForTimeout(500);
  const sib = page.locator('form:not([hidden]) button.ews-time-btn.sign-in').first();
  check('...a late position: the screen goes and Sign In works', await page.locator('#ews-location-gate').count() === 0 && await sib.isEnabled(), await page.evaluate(() => window.__geo.length));
  await page.evaluate(() => { window.__geo[1].no({ code: 3 }); });
  await page.waitForTimeout(300);
  check('...then the other request failing late does not lock Sign In again', await sib.isEnabled());
  await ctx.close();

  // ------------------------------------------------------------------ offline mode on, online, pressed just after the page opened
  // 3.31.193: offline mode held every press on the installed app, and when the server had answered less than 15 s before it sent
  // the press again from inside that same press, which the browser ignores: nothing was sent, kept or said.
  reset();
  const omWas = php("echo wp_json_encode([get_option('ews_offline_screen',null),get_option('ews_offline_mode',null),get_option('ews_feature_corrections',null)]);");
  // Offline mode needs the Offline Screen and Attendance Corrections on.
  php("update_option('ews_offline_screen',['enabled'=>1],false); update_option('ews_offline_mode',['enabled'=>1,'max_delay_hours'=>12,'monthly_cap'=>8],false); update_option('ews_feature_corrections',1,false);"
    + " $m=new EWS_Manager_V31_1(); $r=new ReflectionMethod($m,'ensure_offline_mode_schema'); $r->setAccessible(true); $r->invoke($m);");
  const omRestore = () => php("$w=json_decode('" + omWas.replace(/'/g, "\\'") + "',true); foreach(['ews_offline_screen','ews_offline_mode','ews_feature_corrections'] as $i=>$k){ if($w[$i]===null) delete_option($k); else update_option($k,$w[$i],false); }");
  try {
  ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, permissions: ['geolocation'], geolocation: { latitude: 30.0444, longitude: 31.2357, accuracy: 20 } });
  await ctx.addInitScript(() => { const mm = window.matchMedia.bind(window); window.matchMedia = q => /display-mode:\s*standalone/.test(q) ? { matches: true, media: q, addListener() {}, removeListener() {}, addEventListener() {}, removeEventListener() {} } : mm(q); });
  page = await login(ctx);
  page.on('pageerror', e => /\/wp-admin\/js\/|Transition was aborted/.test(String(e.stack) + e.message) || errors.push(e.message));
  await page.goto(B + '/app/?ews_view=time', { waitUntil: 'domcontentloaded' });
  await page.waitForSelector('#ews-location-gate', { state: 'detached', timeout: 10000 }).catch(() => {});
  const om = page.locator('form:not([hidden]) button.ews-time-btn.sign-in').first();
  check('offline mode on (installed app): its script runs', await page.evaluate(() => !!window.WFO_OFFLINE));
  check('offline mode on (installed app): the page is less than 15 s old when pressed', await page.evaluate(() => performance.now() < 15000), await page.evaluate(() => performance.now()));
  await Promise.all([page.waitForURL(u => /time_success|ews_note_sig/.test(u.toString()), { timeout: 15000 }).catch(() => {}), om.click({ noWaitAfter: true })]);
  await page.waitForTimeout(1500);
  check('...Sign In pressed online is sent and recorded at once', signedIn() === 1, { signed: signedIn(), url: page.url() });
  await ctx.close();

  } finally { omRestore(); }   // offline mode is put back even when a step throws (review 3.31.193)

  check('no script errors', errors.length === 0, errors);
  await browser.close();
  reset();
  php("update_option('ews_feature_face_signin','" + faceWas.replace(/[^0-9]/g, '') + "'); update_option('ews_presence_qr_signin','" + qrWas.replace(/[^0-9]/g, '') + "');");
  console.log(ok + ' / ' + (ok + fail));
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
