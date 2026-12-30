/* WhatsApp card on My Profile in a real browser (Chromium), 3.31.178 (owner's test: "Something went wrong. Try again. (HTTP 404)"):
   - the card's forms are sent in the background to the form's own address (a hidden field named "action" must not be taken
     for it), and the card is drawn again in place, with no page load;
   - typing the number and pressing Next shows the code; "Change the number" brings the number field back;
   - linked: one "Leave" line for leave and vacation; the outline buttons are white with coloured text (readable).
   Usage: WP_CLI="wp --path=..." node tests/whatsapp_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080) */
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); }
catch (e) { ({ chromium } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const B = 'http://127.0.0.1:8080';
(async () => {
  const { execFileSync } = require('child_process');
  const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
  const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', code])).toString().trim().split('\n').pop();
  let ok = 0, fail = 0;
  const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
  const RESET = "global $wpdb; foreach(['ews_wa_contacts','ews_wa_outbox','ews_wa_inbound','ews_wa_daily'] as $t) $wpdb->query(\"DROP TABLE IF EXISTS {$wpdb->prefix}$t\");"
    + " foreach(['ews_feature_whatsapp','ews_whatsapp_tables','ews_whatsapp_health','ews_whatsapp_policy','ews_whatsapp_settings'] as $o) delete_option($o);"
    + " $wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient%ews\\\\_wa\\\\_%'\"); wp_clear_scheduled_hook('ews_whatsapp_tick'); wp_clear_scheduled_hook('ews_whatsapp_send');";
  const contact = () => JSON.parse(php("global $wpdb; $u=get_user_by('login','emp1'); echo wp_json_encode($wpdb->get_row($wpdb->prepare(\"SELECT state FROM {$wpdb->prefix}ews_wa_contacts WHERE user_id=%d\",$u->ID)));") || 'null');

  php(RESET);
  // On, as the Features page turns it on: the tables, the switch (autoloaded), the schema step done.
  php("$o=new EWS_Manager_V31_1(); $m=new ReflectionMethod($o,'whatsapp_store'); $m->setAccessible(true); $m->invoke($o)->ensureSchema(true);"
    + " update_option('ews_whatsapp_tables',1,false); add_option('ews_feature_whatsapp',1,'','yes'); update_option('ews_whatsapp_health',['schema'=>2],false);");

  const browser = await chromium.launch();
  const page = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  const errors = [];
  page.on('pageerror', e => { if (/Transition was aborted because of invalid state/.test(e.message)) return; if (!/\/wp-admin\//.test(page.url())) errors.push(page.url() + ' :: ' + e.message); });   // wp-admin's own scripts after login are not ours
  try {
    await page.goto(B + '/wp-login.php');
    await page.fill('#user_login', 'emp1'); await page.fill('#user_pass', 'emp1pass'); await Promise.all([page.waitForNavigation({ waitUntil: 'commit' }), page.click('#wp-submit')]);
    await page.waitForLoadState('load');
    await page.goto(B + '/app/?ews_view=profile');
    check('My Profile shows the WhatsApp card, not linked', await page.locator('#wfo-wa input[name=number]').count() === 1);

    let loads = 0;
    page.on('framenavigated', f => { if (f === page.mainFrame()) loads++; });
    const posts = [];
    page.on('response', r => { if (r.request().method() === 'POST') posts.push([r.url(), r.status()]); });
    await page.fill('#wfo-wa input[name=number]', '01550550525');
    await page.check('#wfo-wa input[name=consent]');
    await page.click('#wfo-wa button[type=submit]');
    await page.waitForSelector('#wfo-wa .wfo-wa-code, #wfo-wa .wfo-wa-msg', { timeout: 15000 });
    const card = await page.locator('#wfo-wa').innerText();
    check('Next: sent in the background to admin-post.php (never to "[object HTMLInputElement]"), answered 200',
      posts.length === 1 && /\/wp-admin\/admin-post\.php$/.test(posts[0][0]) && posts[0][1] === 200, posts);
    check('...the card shows the code to send, drawn in place with no page load', await page.locator('#wfo-wa .wfo-wa-code').count() === 1 && loads === 0
      && !/HTTP 404|Something went wrong/.test(card), [loads, card.slice(0, 200)]);
    check('...saved, waiting for START', (contact() || {}).state === 'pending', contact());

    await page.click('#wfo-wa .wfo-wa-ghost');
    await page.waitForSelector('#wfo-wa input[name=number]', { timeout: 15000 });
    check('"Change the number": the number field is back, in place', loads === 0 && posts.length === 2 && posts[1][1] === 200, [loads, posts]);

    // Linked (the number typed again, then START as if received): one "Leave" line, and buttons that can be read.
    await page.fill('#wfo-wa input[name=number]', '01550550525');
    await page.check('#wfo-wa input[name=consent]');
    await page.click('#wfo-wa button[type=submit]');
    await page.waitForSelector('#wfo-wa .wfo-wa-code', { timeout: 15000 });
    php("global $wpdb; $u=get_user_by('login','emp1'); $wpdb->update($wpdb->prefix.'ews_wa_contacts',['state'=>'confirmed','confirmed_at'=>gmdate('Y-m-d H:i:s')],['user_id'=>$u->ID]);");
    await page.goto(B + '/app/?ews_view=profile');
    const lines = await page.locator('#wfo-wa .wfo-wa-cats label').allInnerTexts();
    check('linked: leave and vacation are one "Leave" line', lines.filter(t => t.trim() === 'Leave').length === 1
      && await page.locator('#wfo-wa input[value=vacation]').count() === 0, lines);
    const look = await page.evaluate(() => [...document.querySelectorAll('#wfo-wa .wfo-wa-ghost')].map(b => { const s = getComputedStyle(b); return [b.textContent.trim(), s.backgroundColor, s.color]; }));
    check('"Send me a test" and "Turn off WhatsApp": white, with purple and red text (readable)', look.length === 2
      && look.every(l => l[1] === 'rgb(255, 255, 255)') && look[0][2] === 'rgb(60, 42, 158)' && look[1][2] === 'rgb(180, 35, 24)', look);

    await page.click('#wfo-wa .wfo-wa-actions button[type=submit]:not(.wfo-wa-ghost)');
    await page.waitForSelector('#wfo-wa .wfo-wa-msg.is-ok', { timeout: 15000 });
    check('Save: in place, "Saved."', loads === 1 && (await page.locator('#wfo-wa .wfo-wa-msg.is-ok').innerText()).includes('Saved'), loads);
    check('no JavaScript error', errors.length === 0, errors);
  } finally {
    await browser.close();
    php(RESET);
  }
  console.log(ok + ' passed, ' + fail + ' failed');
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
