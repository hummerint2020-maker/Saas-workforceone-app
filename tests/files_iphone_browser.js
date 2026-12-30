/* Files on an iPhone (3.31.210, assets/js/files.js), in Chromium with an iPhone's name and a stand-in for its share sheet: an export opens
   over the page and the page stays; a file that took a while waits behind one button; closing the share sheet, a refusal and a page instead
   of a file all leave a way on; a phone too old gets a window of its own; a form that answers with a file; other devices are as before.
   Usage: WP_CLI="wp --path=..." S=<state dir> node tests/files_iphone_browser.js   (http://127.0.0.1:8080, admin / admin) */
const path = require('path');
let chromium, devices;
try { ({ chromium, devices } = require('playwright')); }
catch (e) { ({ chromium, devices } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const { execFileSync } = require('child_process');
const B = 'http://127.0.0.1:8080';
const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
execFileSync(wp[0], wp.slice(1).concat(['eval-file', path.join(__dirname, 'e2e_setup.php')]), { env: Object.assign({ S: '/tmp' }, process.env) });
let ok = 0, fail = 0;
const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
// The share sheet: what it was given, and what the person or the phone does next (ok | AbortError | NotAllowedError).
const sheet = old => { window.__shared = []; window.__next = []; window.__opened = []; window.open = u => { window.__opened.push(u); return null; };
  if (old) { Object.defineProperty(navigator, 'canShare', { value: undefined }); Object.defineProperty(navigator, 'share', { value: undefined }); return; }
  Object.defineProperty(navigator, 'canShare', { value: d => !!(d && d.files && d.files.length) });
  Object.defineProperty(navigator, 'share', { value: async d => { const f = d.files[0], how = window.__next.shift() || 'ok'; window.__shared.push({ name: f.name, type: f.type, size: f.size, head: [...new Uint8Array(await f.slice(0, 2).arrayBuffer())], how }); if (how !== 'ok') throw new DOMException('x', how); } }); };
const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', code])).toString().trim();
(async () => {
  const was = php("echo wp_json_encode(get_option('ews_org_chart',null));"); php("update_option('ews_org_chart',['enabled'=>1]);");   // its export is on an admin page
  const browser = await chromium.launch();
  try {
    const login = async (o, old) => { const c = await browser.newContext(Object.assign({ serviceWorkers: 'block' }, o)); await c.addInitScript(sheet, !!old); const p = await c.newPage(); p.setDefaultTimeout(10000);
      await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin'); await Promise.all([p.waitForNavigation({ waitUntil: 'commit' }), p.click('#wp-submit')]); await p.waitForLoadState('load'); return p; };
    const phone = devices['iPhone 13'], REPORT = B + '/app/?ews_view=reports&report=leave';
    const p = await login(phone);
    await p.goto(REPORT, { waitUntil: 'load' });
    const xlsx = p.locator('a[href*="ews31_report_xlsx"]').first(), box = p.locator('.ews-file-box');
    const shared = () => p.evaluate(() => window.__shared), wait = n => p.waitForFunction(k => window.__shared.length >= k, n);
    const stay = async () => p.url() === REPORT && await xlsx.isVisible();

    await xlsx.click(); await wait(1); await box.waitFor({ state: 'detached' });
    let s = await shared();
    check('an Excel report opens in the share sheet, whole and by its name', /\.xlsx$/.test(s[0].name) && s[0].size > 500 && s[0].head.join() === '80,75' && /spreadsheetml/.test(s[0].type), s);
    check('...and the page is still there', await stay());
    await p.locator('a[href*="ews31_report_download"]').first().click(); await wait(2); await box.waitFor({ state: 'detached' });
    s = await shared();
    check('the CSV too', /\.csv$/.test(s[1].name) && s[1].type === 'text/csv' && await stay(), s[1]);

    await p.evaluate(() => { window.__next = ['AbortError']; });
    await xlsx.click(); await wait(3); await box.waitFor({ state: 'detached' });
    check('closing the share sheet returns to the page', await stay());

    await p.evaluate(() => { window.__next = ['NotAllowedError']; });
    await xlsx.click(); await wait(4);
    const open = box.locator('button').first();
    await open.waitFor();
    check('the phone wants a new press (a slow file): the file waits behind a button, the page is not replaced', (await box.textContent()).includes('.xlsx') && await stay(), await box.textContent());
    if (process.env.FI_SHOTS) await p.screenshot({ path: `${process.env.FI_SHOTS}/files-ready.png` });
    await open.click(); await wait(5); await box.waitFor({ state: 'detached' });
    check('...which opens it', (await shared())[4].how === 'ok' && await stay());

    await p.route(/ews31_report_xlsx/, r => r.fulfill({ status: 500, body: 'x' }));
    await xlsx.click(); await p.waitForFunction(() => /could not be prepared/.test(document.querySelector('.ews-file-box').textContent));
    check('a file that fails: said, with a way out', await box.locator('button').last().isVisible());
    await box.locator('button').last().click(); await box.waitFor({ state: 'detached' });
    check('...back on the page', await stay());
    await p.unroute(/ews31_report_xlsx/);
    await p.route(/ews31_report_xlsx/, async r => { await new Promise(f => setTimeout(f, 1500)); await r.continue().catch(() => {}); });
    await xlsx.click(); await box.waitFor();
    if (process.env.FI_SHOTS) await p.screenshot({ path: `${process.env.FI_SHOTS}/files-wait.png` });
    await box.locator('button').last().click();
    await p.waitForTimeout(1900);
    check('closed while it is prepared: nothing opens later', (await shared()).length === 5 && await stay());
    await p.unroute(/ews31_report_xlsx/);
    await p.route(/ews31_report_xlsx/, r => r.fulfill({ status: 200, contentType: 'text/html; charset=UTF-8', body: '<title>Message</title>Nothing to export' }));
    await Promise.all([p.waitForURL(/ews31_report_xlsx/), xlsx.click()]);
    check('a page instead of a file (a message) is shown', (await p.content()).includes('Nothing to export'));
    await p.unroute(/ews31_report_xlsx/);

    // any other export, with nothing on its link; and a form that answers with a file, in the admin pages
    await p.goto(B + '/wp-admin/admin.php?page=ews31-org-chart', { waitUntil: 'load' });
    const url = p.url();
    await p.locator('a[href*="ews_org_export"]').first().evaluate(a => a.click()); await wait(1);
    check('an admin page\'s export too', /\.(xlsx|csv)$/.test((await shared())[0].name) && p.url() === url, await shared());
    await p.goto(B + '/wp-admin/admin.php?page=ews31-settings-overview', { waitUntil: 'load' });
    const f = p.locator('form.ews-so-export');
    check('the settings export form is there', await f.count() === 1);
    await f.evaluate(x => x.requestSubmit()); await wait(1);
    s = await shared();
    check('...its file opens over the page', s[0].size > 50 && !/html/.test(s[0].type) && /settings-overview/.test(p.url()), s);

    // a phone too old to share files
    const o = await login(phone, true);
    await o.goto(REPORT, { waitUntil: 'load' });
    await o.locator('a[href*="ews31_report_xlsx"]').first().click();
    await o.locator('.ews-file-box button').first().waitFor(); await o.locator('.ews-file-box button').first().click();
    check('an old phone: a window of its own, never in place of the app', (await o.evaluate(() => window.__opened)).length === 1 && o.url() === REPORT);

    // everywhere else
    const d = await login({ viewport: { width: 1366, height: 860 } });
    await d.goto(REPORT, { waitUntil: 'load' });
    const [dl] = await Promise.all([d.waitForEvent('download'), d.locator('a[href*="ews31_report_xlsx"]').first().click()]);
    check('a computer downloads as before, and loads nothing of this', /\.xlsx$/.test(dl.suggestedFilename()) && await d.locator('script[src*="files.js"]').count() === 0);
  } catch (e) { fail++; console.log('FAIL ' + (e.stack || e)); }
  finally { await browser.close(); php(was === 'null' ? "delete_option('ews_org_chart');" : `update_option('ews_org_chart',json_decode('${was}',true));`); }
  console.log(`${ok} / ${ok + fail}`);
  process.exit(fail ? 1 : 0);
})();
