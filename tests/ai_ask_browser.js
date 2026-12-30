/* AI on reports as a chat sheet (3.31.213, docs/tasks/ai-ask-sheet.md; assets/js/report-ask.js), in Chromium with a fake Google
   (tests/e2e_ai_reports_mu.php): the bar and the ready questions, the sheet on a phone and a computer, both directions, dark; a question,
   its waiting state and its answer; the buttons after it; a refusal; the phone's Back button and keyboard; Clear; no JavaScript.
   Usage: WP_CLI="wp --path=..." S=<state dir> node tests/ai_ask_browser.js   (http://127.0.0.1:8080, admin / admin; wipes test data) */
const path = require('path'), fs = require('fs');
let chromium;
try { ({ chromium } = require('playwright')); }
catch (e) { ({ chromium } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const { execFileSync } = require('child_process');
const B = 'http://127.0.0.1:8080', REP = B + '/app/?ews_view=reports';
const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
execFileSync(wp[0], wp.slice(1).concat(['eval-file', path.join(__dirname, 'e2e_setup.php')]), { env: Object.assign({ S: '/tmp' }, process.env) });
let ok = 0, fail = 0;
const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', 'global $wpdb;$p=$wpdb->prefix;' + code])).toString().trim();
const reply = o => ({ status: 200, body: JSON.stringify({ candidates: [{ finishReason: 'STOP', content: { parts: [{ text: JSON.stringify(o) }] } }] }) });
const queue = (...r) => { fs.writeFileSync('/tmp/ai-queue.json', JSON.stringify(r)); php("update_option('ews_e2e_ai_queue',json_decode(file_get_contents('/tmp/ai-queue.json'),true),false);update_option('ews_e2e_ai_log',[],false);"); };
const asked = () => +php("echo count((array)get_option('ews_e2e_ai_log',[]));");
const LATE = { query: 'attendance_people', metric: 'late', op: 'gt', value: 0, period: 'today', sort: 'desc', language: 'en' };
(async () => {
  const grace = php("echo wp_json_encode(get_option('ews_grace_period',null));");
  php(`$d=WPMU_PLUGIN_DIR;if(!is_dir($d))wp_mkdir_p($d);copy('${path.join(__dirname, 'e2e_ai_reports_mu.php')}',$d.'/ews-e2e-ai-mu.php');
    file_put_contents($d.'/ews-e2e-rtl.php','<?php add_action("init",function(){if(isset($_GET["wfo_rtl"])){$GLOBALS["wp_locale"]->text_direction="rtl";}});');
    foreach(['ews_time_logs','ews_schedule','ews_company_calendar'] as $t)$wpdb->query("DELETE FROM {$p}$t");
    foreach(['ews_ai_usage','ews_ai_reports','ews_schedule_types_config','ews_shifts'] as $o)delete_option($o);
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%ews\\\\_ai\\\\_chat%'");$wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '%ews_ai_uses'");
    update_option('ews_working_days',[0,1,2,3,4,5,6],false);update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'11:00','end'=>'17:00'],false);update_option('ews_grace_period',10,false);
    $wpdb->query("UPDATE {$p}ews_employees SET active=0");$wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'askb%'");
    $day=current_time('Y-m-d');$i=0;
    foreach(['Lina Late'=>'09:50','Sara Slow'=>'09:30','Omar Ontime'=>'09:00'] as $n=>$t){$wpdb->insert($p.'ews_employees',['name'=>$n,'domain_name'=>'askb'.(++$i),'email'=>"askb$i@example.com",'active'=>1,'attendance_enabled'=>1]);$id=$wpdb->insert_id;
      foreach([$day,gmdate('Y-m-d',strtotime($day.' 12:00')-86400)] as $x){$wpdb->insert($p.'ews_schedule',['employee_id'=>$id,'work_date'=>$x,'status'=>'Office']);$wpdb->insert($p.'ews_time_logs',['employee_id'=>$id,'user_id'=>1,'work_date'=>$x,'event_type'=>'sign_in','event_at'=>"$x $t:00",'scheduled_status'=>'Office']);}}`);
  const browser = await chromium.launch(), errors = [];
  try {
    const login = async o => { const c = await browser.newContext(Object.assign({ serviceWorkers: 'block' }, o)); const p = await c.newPage(); p.setDefaultTimeout(10000);
      p.on('pageerror', e => errors.push(e.message)); await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin'); await Promise.all([p.waitForNavigation({ waitUntil: 'commit' }), p.click('#wp-submit')]); await p.waitForLoadState('load'); return p; };
    const PHONE = { viewport: { width: 390, height: 800 }, isMobile: true, hasTouch: true };
    const d = await login({ viewport: { width: 1366, height: 860 } });
    // The feature on, with a key, as an administrator saves it.
    await d.goto(B + '/wp-admin/admin.php?page=ews31-features');
    await d.evaluate(async () => { const f = [...document.querySelectorAll('form')].find(x => x.querySelector('[name=action][value=ews31_features_save]')); const b = new URLSearchParams({ action: 'ews31_features_save', _wpnonce: f.querySelector('[name=_wpnonce]').value, ai_reports_present: 1, ai_reports_enabled: 1, ai_per_user_day: 50, ai_site_day: 500, ai_summary_hour: 7, sp_gemini_key: 'AQ.TEST_' + 'b'.repeat(40), schedule_planner_present: 1, sp_office_days: 3, sp_prefs: 1, sp_rotation: 1 }); await fetch('/wp-admin/admin-post.php', { method: 'POST', body: b }); });

    const kit = p => ({ sheet: p.locator('.wfo-ai-sheet'), field: p.locator('[data-ai-form] input[name=text]'), log: p.locator('[data-ai-chat]'), open: () => p.evaluate(() => document.querySelector('.wfo-ai-sheet').open),
      done: () => p.waitForFunction(() => !document.querySelector('[data-ai-ask]').hasAttribute('aria-busy')), last: () => p.locator('[data-ai-answer]').last(), wide: () => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1) });

    // ---- a phone
    const p = await login(PHONE); let k = kit(p);
    await p.goto(REP, { waitUntil: 'load' });
    const top = await p.locator('.wfo-ai-ask').boundingBox();
    check('the page has a slim bar and one row, not the conversation', top.height < 130 && !await k.open() && await k.wide(), top);
    await p.locator('.wfo-ai-bar').click(); await p.waitForTimeout(300);
    let b = await k.sheet.boundingBox();
    check('the bar opens a sheet from the bottom', await k.open() && b.y > 30 && Math.abs(b.y + b.height - 800) < 2 && b.width === 390, b);
    check('empty: what it is for, and the ready questions open', await p.locator('.wfo-ai-intro').isVisible() && await p.locator('[data-ai-ready]').evaluate(e => e.open && e.querySelectorAll('button').length >= 7));
    await p.goBack(); await p.waitForTimeout(100);
    check('Back closes the sheet and stays in Reports', !await k.open() && p.url() === REP, p.url());

    queue(reply(LATE), reply({ answer: 'Two people were late today.' }));
    await p.locator('#wfo-ai-quick [data-ai-example]').first().click();
    const q1 = await p.locator('.wfo-ai-me').last().innerText();
    check('a ready question is asked at once: the sheet opens with it and a waiting state', await k.open() && q1.length > 5 && await p.locator('[data-ai-waiting]').count() === 1, q1);
    await k.done();
    check('...never on time: in words, both names', /Never on time/.test(await k.last().locator('[data-ai-fig]').innerText()) && /Lina Late, Sara Slow/.test(await k.last().locator('[data-ai-fig]').innerText()), await k.last().innerText());
    queue(reply(LATE), reply({ answer: 'Two people were late today.' }));
    await k.field.fill('Who was late today?'); await k.field.press('Enter'); await k.done();
    check('the answer: the figure, the sentence, the bars', /2\s+employees/.test((await k.last().locator('[data-ai-fig]').innerText()).replace(/\n/g, ' ')) && await k.last().getByText('Two people were late today.').isVisible() && await k.last().locator('.wfo-ai-bars li').count() === 2 && await p.locator('[data-ai-waiting]').count() === 0, await k.last().innerText());
    check('...how it was read, and the full table closed', /I read it as: Late, /.test(await k.last().innerText()) && !await k.last().locator('table').isVisible());
    await k.last().locator('.wfo-ai-all summary').click();
    check('"All the figures" opens the table, the measure asked for first', /^Late$/.test(await k.last().locator('th.num').first().innerText()), await k.last().locator('thead').innerText());
    check('it is read out once', /Two people were late today/.test(await p.locator('[data-ai-status]').textContent()));

    await p.evaluate(() => { document.querySelector('[data-ai-form] input[name=text]').dataset.same = '1'; });
    queue();
    const n = await k.last().locator('[name=follow]').count(), left = await p.locator('[data-ai-part=count]').getAttribute('data-left');
    await k.last().locator('[name=follow]').first().click(); await k.done();
    check('a button after the answer: answered without Google, no question used', n >= 2 && asked() === 0 && await p.locator('[data-ai-part=count]').getAttribute('data-left') === left && await p.locator('.wfo-ai-me').last().innerText() === 'And yesterday?', await p.locator('.wfo-ai-me').allInnerTexts());
    check('...only the last answer has buttons; the field is the same one', await p.locator('.wfo-ai-next').count() === 1 && await k.field.getAttribute('data-same') === '1');
    const seen = await p.evaluate(() => document.querySelectorAll('.wfo-ai-me')[2].getBoundingClientRect().top - document.querySelector('.wfo-ai-chat').getBoundingClientRect().top);
    check('...its question is at the top of what is seen, or all of it is', seen >= 0 && seen < 400, seen);

    queue(reply({ query: 'none', reason: 'not_a_report_question', language: 'en' }));
    await k.field.fill('What is the weather?'); await p.locator('.wfo-ai-go').click(); await k.done();
    check('a refusal: said above the field, the question back in it, not in the conversation', await p.locator('.wfo-ai-msg').isVisible() && await k.field.inputValue() === 'What is the weather?' && await p.locator('.wfo-ai-me').count() === 3, await p.locator('.wfo-ai-msg').allInnerTexts());
    await p.route('**/admin-post.php', r => r.abort());
    await p.locator('.wfo-ai-go').click(); await k.done();
    check('no connection: said, and the question is still there', /could not be sent/.test(await p.locator('.wfo-ai-msg').innerText()) && await k.field.inputValue() === 'What is the weather?' && await p.locator('.wfo-ai-me').count() === 3);
    await p.unroute('**/admin-post.php');

    // The keyboard: the part of the page that is seen gets smaller, the page does not.
    await p.evaluate(() => { const v = window.visualViewport; Object.defineProperty(v, 'height', { value: 460, configurable: true }); v.dispatchEvent(new Event('resize')); }); await p.waitForTimeout(150);
    b = await p.locator('.wfo-ai-row').boundingBox(); const s = await k.sheet.boundingBox();
    check('with the keyboard open the field is above it and the sheet is not cut', b.y + b.height <= 460 && s.y >= 0, [b, s]);
    // An iPhone also slides what is seen down the page: the head and the field stay in it (owner's phone, 2026-12-24).
    await p.evaluate(() => { const v = window.visualViewport; Object.defineProperty(v, 'offsetTop', { value: 340, configurable: true }); v.dispatchEvent(new Event('scroll')); }); await p.waitForTimeout(150);
    b = await k.field.boundingBox(); const x1 = await p.locator('.wfo-ai-sheet .wfo-sheet-x').boundingBox();
    check('...and when the phone slides the page, the close button and the field are both seen', x1.y >= 340 && b.y + b.height <= 800, [x1, b]);
    if (process.env.AI_SHOTS) await p.screenshot({ path: process.env.AI_SHOTS + '/ai-ask-keyboard.png' });
    await p.evaluate(() => { delete window.visualViewport.height; delete window.visualViewport.offsetTop; window.visualViewport.dispatchEvent(new Event('resize')); }); await p.waitForTimeout(150);
    check('...and closed again it is as before', Math.abs((await k.sheet.boundingBox()).height - 756) < 3, await k.sheet.boundingBox());
    check('the field does not make an iPhone zoom', await k.field.evaluate(e => parseFloat(getComputedStyle(e).fontSize)) >= 16);
    const small = await p.evaluate(() => [...document.querySelectorAll('.wfo-ai-sheet button, .wfo-ai-sheet summary')].filter(e => e.offsetParent && !e.closest('.wfo-ai-small') && e.getBoundingClientRect().height < 40).map(e => e.textContent.trim()));
    check('everything to press is big enough', small.length === 0, small);
    await p.locator('.wfo-sheet-x').click(); await p.waitForTimeout(150);
    check('Close leaves Reports as it was, with one page in the history', !await k.open() && p.url() === REP);

    // ---- a computer
    k = kit(d);
    await d.goto(REP, { waitUntil: 'load' });
    await d.locator('.wfo-ai-bar').focus(); await d.keyboard.press('Space'); await d.waitForTimeout(300);
    b = await k.sheet.boundingBox();
    check('on a computer: a panel at the side, the whole height, the cursor in the field', b.width === 460 && b.x + b.width === 1366 && b.height === 860 && await k.field.evaluate(e => e === document.activeElement), b);
    check('...opened at the last question', await d.evaluate(() => { const m = [...document.querySelectorAll('.wfo-ai-me')].pop().getBoundingClientRect(), l = document.querySelector('.wfo-ai-chat').getBoundingClientRect(); return m.top >= l.top - 1 && m.bottom <= l.bottom; }));
    queue(reply(Object.assign({}, LATE, { op: 'none', limit: 1 })), reply({ answer: 'Lina Late, once.' }));
    await d.keyboard.type('Who was late the most today?'); await d.keyboard.press('Enter');
    check('the field is empty for the next one', await k.field.inputValue() === ''); await k.done();
    check('a ranking: the names first', /Lina Late/.test(await k.last().locator('[data-ai-fig]').innerText()), await k.last().locator('[data-ai-fig]').innerText());
    await d.keyboard.press('Escape'); await d.waitForTimeout(150);
    check('Escape closes it and goes back to the bar', !await k.open() && await d.evaluate(() => document.activeElement.classList.contains('wfo-ai-bar')) && d.url() === REP, d.url());

    // ---- both directions, dark, reduced motion
    for (const [name, o, url, dark] of [['rtl phone', PHONE, '&wfo_rtl=1'], ['rtl computer', { viewport: { width: 1366, height: 860 } }, '&wfo_rtl=1'], ['dark phone', PHONE, '', true]]) {
      const x = await login(Object.assign({ reducedMotion: 'reduce' }, o)), kx = kit(x);
      await x.goto(REP + url + '#wfo-ai-sheet', { waitUntil: 'load' }); if (dark) await x.evaluate(() => document.documentElement.setAttribute('data-wfo-theme', 'dark')); await x.waitForTimeout(150);
      const bad = await x.evaluate(() => { const l = document.querySelector('.wfo-ai-chat').getBoundingClientRect(); return [...document.querySelectorAll('.wfo-ai-chat *')].filter(e => { const r = e.getBoundingClientRect(); return r.width && !e.closest('table') && (r.left < l.left - 1 || r.right > l.right + 1); }).map(e => e.className + ' ' + e.tagName + ' ' + e.textContent.trim().slice(0, 40)); });
      const lum = await x.evaluate(() => { const f = c => { const [r, g, b] = c.match(/[\d.]+/g).map(Number); return (0.2126 * r + 0.7152 * g + 0.0722 * b); }; const t = document.querySelector('.wfo-ai-text'), s = document.querySelector('.wfo-ai-sheet'); return Math.abs(f(getComputedStyle(t).color) - f(getComputedStyle(s).backgroundColor)); });
      const sb = await kx.sheet.boundingBox();
      check(name + ': opens from its address, nothing cut, readable', await kx.open() && await kx.wide() && bad.length === 0 && lum > 120, [bad, lum]);
      if (name === 'rtl computer') check('...the panel is on the other side', sb.x === 0, sb);
      check(name + ': no motion when it is not wanted', await kx.sheet.evaluate(e => getComputedStyle(e).animationName) === 'none');
      if (process.env.AI_SHOTS) await x.screenshot({ path: `${process.env.AI_SHOTS}/ai-ask-${name.replace(' ', '-')}.png` });
      await x.context().close();
    }

    // ---- Clear
    await d.locator('.wfo-ai-bar').click(); d.once('dialog', x => x.accept());
    await d.locator('.wfo-ai-clear').click(); await k.done();
    check('Clear empties it, the sheet stays, and the ready questions are back', await k.open() && await d.locator('.wfo-ai-me').count() === 0 && await d.locator('.wfo-ai-clear').count() === 0 && await d.locator('[data-ai-ready]').evaluate(e => e.open));
    check('...and the keyboard is still in the sheet', await d.evaluate(() => !!document.activeElement.closest('.wfo-ai-sheet') && document.activeElement !== document.body));
    // The Dashboard's weekly card uses the same stylesheet: its button keeps white words on its colour (review 3.31.213).
    const btn = await d.evaluate(() => { const x = document.createElement('div'); x.className = 'wfo-ai-foot'; x.innerHTML = '<a class="ews-btn" href="#">x</a>'; (document.querySelector('.wfo-ai-ask').parentNode).appendChild(x); const c = getComputedStyle(x.firstChild), o = c.color; x.remove(); return o; });
    check('the weekly card\'s button keeps its colour', btn === 'rgb(255, 255, 255)', btn);

    // ---- no JavaScript
    const bare = await login({ viewport: { width: 390, height: 800 }, javaScriptEnabled: false }).catch(e => { throw e; }); k = kit(bare);
    queue(reply(LATE), reply({ answer: 'Two people were late today.' }));
    await bare.goto(REP + '#wfo-ai-sheet');
    const splash = () => bare.evaluate(() => { const x = document.getElementById('ews-pwa-splash'); if (x) x.remove(); });   // the app's splash waits for a script on every page
    await splash();
    check('without JavaScript the conversation shows in the page', await k.field.isVisible());
    await k.field.fill('Who was late?'); await Promise.all([bare.waitForNavigation({ waitUntil: 'load' }), bare.locator('.wfo-ai-go').press('Enter')]); check('...it comes back to the open sheet', /ai_msg=ai_ok#wfo-ai-sheet$/.test(bare.url()), bare.url());
    check('...a question works as a form, and its answer is there', await bare.getByText('Two people were late today.').isVisible());
    await splash();
    await Promise.all([bare.waitForNavigation(), bare.locator('[name=follow]').first().press('Enter')]);
    check('...and so does a button after it', await bare.locator('.wfo-ai-me').last().innerText() === 'And yesterday?', await bare.locator('.wfo-ai-me').allInnerTexts());
    check('no JavaScript errors', errors.length === 0, errors);
  } finally {
    await browser.close();
    // The next suites get the site as the setup makes it: its employee active, its hours, nobody of ours.
    php(`$wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'askb%'");$g=json_decode('${grace}',true);$g===null?delete_option('ews_grace_period'):update_option('ews_grace_period',$g,false);`);
    execFileSync(wp[0], wp.slice(1).concat(['eval-file', path.join(__dirname, 'e2e_setup.php')]), { env: Object.assign({ S: '/tmp' }, process.env) });
    php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-ai-mu.php');@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl.php');foreach(['ews_feature_ai_reports','ews_ai_reports','ews_ai_usage','ews_planner_gemini_key','ews_e2e_ai_queue','ews_e2e_ai_log'] as $o)delete_option($o);");
  }
  console.log(`\n${ok} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
