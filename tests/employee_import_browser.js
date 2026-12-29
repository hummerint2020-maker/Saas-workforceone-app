/* Adding employees from a file (3.32.7, docs/tasks/employee-import.md) in a real browser (Chromium), as the admin of a made-up company:
   - the template is downloaded, a file over the plan's room is refused with the number of rows to take out;
   - a file with some rows to correct: the preview, the choice of emails changes the button, the page goes on by itself to the end;
   - Stop is heard; Arabic (right to left) and a phone, with no sideways scroll of the page; no JavaScript errors.
   Mail is counted, never sent. Puts back what it changes.
   Usage: WP_CLI="wp --path=..." node tests/employee_import_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080)
   WFO_RACE_URL=<url> of the same site on a server with several workers: the presses go there, so that Stop is answered while a part is at work.
   S=<dir> also saves screenshots. */
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); }
catch (e) { ({ chromium } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const B = 'http://127.0.0.1:8080';
const VIEW = B + '/wp-admin/admin.php?page=ews31-employees&view=add-import';
const SHOTS = process.env.S || '';
(async () => {
  const { execFileSync } = require('child_process');
  const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
  const php = code => execFileSync(wp[0], wp.slice(1).concat(['eval', 'global $wpdb;$p=$wpdb->prefix;' + code])).toString().trim();
  let ok = 0, fail = 0;
  const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
  const shot = async (page, name, full = true) => { if (!SHOTS) return; await page.evaluate(() => scrollTo(0, 0)); await page.waitForTimeout(500); await page.screenshot({ path: SHOTS + '/emp-import-' + name + '.png', fullPage: full }); };
  const OPTS = "['ews_feature_employee_import','ews_feature_employee_accounts','ews_e2e_hq','ews_e2e_hq_log','ews_e2e_hq_queue','ews_license_state','ews_e2e_hq_enforce','ews_e2e_hq_start']";
  const clean = () => php(`foreach(${OPTS} as $o)delete_option($o);update_user_meta(get_user_by('login','admin')->ID,'locale','');wp_unschedule_hook('ews_license_tick');
    foreach(['ews-e2e-licensing-mu.php','ews-e2e-import-mail.php','ews-e2e-import-mail.txt','ews-e2e-rtl.php'] as $f)@unlink(WPMU_PLUGIN_DIR.'/'.$f);
    require_once ABSPATH.'wp-admin/includes/user.php';foreach($wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_email LIKE '%@nile-bakery.example'") as $u)wp_delete_user((int)$u);
    $wpdb->query("DELETE FROM {$p}ews_employees WHERE email LIKE '%@nile-bakery.example'");$wpdb->query("DELETE FROM {$p}ews_departments WHERE code LIKE 'nb%'");
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%ews_emp_add_%'");`);
  clean();
  php(`$d=WPMU_PLUGIN_DIR;wp_mkdir_p($d);copy('${path.join(__dirname, 'e2e_licensing_mu.php')}',$d.'/ews-e2e-licensing-mu.php');
    file_put_contents($d.'/ews-e2e-import-mail.php','<?php add_filter("pre_wp_mail",function($n,$a){usleep(300000);file_put_contents(__DIR__."/ews-e2e-import-mail.txt",$a["to"]."\\n",FILE_APPEND);return true;},10,2);');
    update_option('ews_e2e_hq',1,false);update_option('ews_e2e_hq_enforce',1,false);update_option('ews_feature_employee_import',1,false);update_option('ews_feature_employee_accounts',1,false);
    foreach(['المخبز'=>'nb1','التوصيل'=>'nb2','الحسابات'=>'nb3'] as $n=>$c)$wpdb->insert($p.'ews_departments',['name'=>$n,'code'=>$c,'active'=>1]);
    $wpdb->insert($p.'ews_employees',['name'=>'هالة النجار','domain_name'=>'hala','email'=>'hala@nile-bakery.example','active'=>1,'attendance_enabled'=>1]);`);
  const active = +php(`echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_employees WHERE active=1");`);
  const limit = active + 23;
  for (let i = 0; i < 2; i++) { php(`update_option('ews_e2e_hq_queue',[['sign'=>['mode'=>'full','status'=>'active','limits'=>['max_employees'=>${limit},'max_daily_workers'=>10]]]],false);`); php(`do_action_ref_array('ews_license_tick',[]);`); }
  const mails = () => +php(`$f=WPMU_PLUGIN_DIR.'/ews-e2e-import-mail.txt';echo file_exists($f)?count(file($f)):0;`);
  const csv = rows => Buffer.from('\uFEFF' + rows.map(r => r.map(c => '"' + String(c).replace(/"/g, '""') + '"').join(',')).join('\r\n'));
  const HEAD = ['الاسم', 'البريد الإلكتروني', 'الإدارة', 'المدير', 'النوع', 'تاريخ التعيين'];
  const first = ['أحمد', 'منى', 'كريم', 'سارة', 'يوسف', 'نورا', 'محمود', 'دينا', 'عمر', 'ليلى', 'طارق', 'هبة', 'حسن', 'رانيا', 'مصطفى', 'إيمان', 'شريف', 'سلمى', 'وليد', 'مريم'];
  const last = ['سمير', 'عادل', 'فتحي', 'حسين', 'جمال'];
  const staff = n => Array.from({ length: n }, (_, i) => [first[i % 20] + ' ' + last[Math.floor(i / 20) + i % 3], 'n' + (i + 1) + '@nile-bakery.example', ['المخبز', 'التوصيل', 'الحسابات'][i % 3], i < 3 ? 'هالة النجار' : 'n' + (i % 3 + 1) + '@nile-bakery.example', i % 2 ? 'أنثى' : 'ذكر', '2025-0' + (i % 9 + 1) + '-01']);
  const browser = await chromium.launch();
  const errors = [];
  try {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 850 }, acceptDownloads: true });
    if (process.env.WFO_RACE_URL) await ctx.route(B + '/wp-admin/admin-post.php*', r => r.continue({ url: r.request().url().replace(B, process.env.WFO_RACE_URL) }));
    const p = await ctx.newPage();
    p.on('pageerror', e => errors.push(e.message));
    await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin'); await p.click('#wp-submit'); await p.waitForLoadState();
    const upload = async rows => { await p.goto(VIEW); await p.setInputFiles('[name=employees_file]', { name: 'nile-bakery.csv', mimeType: 'text/csv', buffer: csv([HEAD].concat(rows)) }); await Promise.all([p.waitForNavigation(), p.click('.ews-ef-add form .button-primary')]); };

    await p.goto(B + '/wp-admin/admin.php?page=ews31-employees');
    check('the Employees page has the button', await p.locator('a.page-title-action[href*="add-import"]').count() === 1);
    await p.goto(VIEW);
    await shot(p, '1-start', false);
    const [file] = await Promise.all([p.waitForEvent('download'), p.click('a[href*="ews31_employees_template"]')]);
    check('the template downloads as an Excel file', file.suggestedFilename() === 'new-employees.xlsx');

    await upload(staff(30));
    check('30 people for 23 places: refused with the number to take out', (await p.locator('[data-add-over]').textContent()).includes('Take 7 row') && await p.locator('[data-add-none]').count() === 0);
    await shot(p, '2-over-the-plan', false);
    await Promise.all([p.waitForNavigation(), p.click('[name=cancel]')]);

    const rows = staff(18).concat([['بسمة رشدي', '', 'المخبز', '', '', ''], ['خالد نبيل', 'n5@nile-bakery.example', 'المخبز', '', '', ''], ['علا سعيد', 'ola@nile-bakery.example', 'المبيعات', '', '', ''],
      ['فريد كمال', 'farid@nile-bakery.example', '', 'علا سعيد', '', ''], ['جنى علي', 'jana@nile-bakery.example', '', '', 'أنثى', '1/3/2025'], ['هالة النجار', 'hala@nile-bakery.example', '', '', '', '']]);
    await upload(rows);
    const n = await p.locator('.ews-ef-counts b').allTextContents();
    check('the preview counts: 18 to add, 5 to correct, 1 here already, 23 free', n.join() === '18,5,1,23', n);
    const button = p.locator('[data-add-none]');
    const before = await button.textContent();
    await p.check('[name=accounts][value=invite]');
    check('the choice of emails is on the button before it is pressed', /Add 18 employee/.test(before) && /send 18 email/.test(await button.textContent()), [before, await button.textContent()]);
    await shot(p, '3-preview');
    await p.setViewportSize({ width: 390, height: 844 });
    await p.waitForTimeout(300);
    const wide = await p.evaluate(() => { return [document.documentElement.scrollWidth, innerWidth, [].filter.call(document.querySelectorAll('#wpbody-content *'), e => !e.closest('.ews-ef-scroll table') && e.getBoundingClientRect().right > innerWidth + 1).slice(0, 5).map(e => e.tagName + '.' + e.className)]; });
    check('a phone: the page itself does not scroll sideways', wide[0] <= wide[1] + 1 && !wide[2].length, wide);
    await shot(p, '4-preview-phone', false);
    await p.setViewportSize({ width: 1280, height: 850 });
    await button.click(); await p.waitForLoadState();
    await shot(p, '5-working', false);
    await p.waitForSelector('[data-add-state=done]', { timeout: 60000 });
    check('the page goes on by itself to the end: 18 added, 18 emails', (await p.locator('.ews-ef-add').textContent()).includes('18 of 18 employees added') && mails() === 18, mails());
    await shot(p, '6-done', false);
    await Promise.all([p.waitForNavigation(), p.click('[name=close]')]);

    // The same file, corrected: who is in already is skipped. Then Stop.
    rows[18][1] = 'basma@nile-bakery.example'; rows[19][1] = 'khaled@nile-bakery.example'; rows[20][2] = 'المخبز'; rows[22][5] = '2025-03-01';
    await upload(rows);
    check('corrected and uploaded again: 5 to add, 19 here already', (await p.locator('.ews-ef-counts b').allTextContents()).join() === '5,0,19,5');
    await p.check('[name=accounts][value=invite]');
    await p.click('[data-add-none]'); await p.waitForLoadState();
    await p.click('[name=stop]'); await p.waitForSelector('[data-add-state=stopped]', { timeout: 30000 });
    const sent = mails();
    await p.waitForTimeout(1500);
    check('Stop: nothing more goes by itself', mails() === sent && sent < 23 && await p.locator('[name=resume]').count() === 1, sent);
    await Promise.all([p.waitForNavigation(), p.click('[name=resume]')]);
    await p.waitForSelector('[data-add-state=done]', { timeout: 60000 });
    check('...and "the rest" sends the rest', mails() === 23, mails());
    await p.goto(B + '/wp-admin/admin.php?page=ews31-employees&s=nile-bakery');
    await shot(p, '7-employees', false);
    await p.goto(VIEW); await Promise.all([p.waitForNavigation(), p.click('[name=close]')]);

    // Arabic, right to left.
    php(`file_put_contents(WPMU_PLUGIN_DIR.'/ews-e2e-rtl.php','<?php add_action("init",function(){if(get_user_locale()==="ar"){$GLOBALS["wp_locale"]->text_direction="rtl";wp_styles()->text_direction="rtl";}});');update_user_meta(get_user_by('login','admin')->ID,'locale','ar');`);
    await p.goto(VIEW);
    check('Arabic: the page is in Arabic and right to left', (await p.locator('h1').textContent()).includes('إضافة موظفين من ملف') && await p.evaluate(() => getComputedStyle(document.body).direction) === 'rtl', await p.locator('h1').textContent());
    await shot(p, '8-start-arabic', false);
    await upload([['عمرو دياب سالم', 'amr@nile-bakery.example', 'المبيعات', '', '', ''], ['شيماء فؤاد', 'shimaa@nile-bakery.example', 'المخبز', 'هالة النجار', 'أنثى', '2025-05-01']]);
    await shot(p, '9-preview-arabic', false);
    check('...and a file is read there too', (await p.locator('.ews-ef-counts b').allTextContents()).join() === '1,1,0,0', await p.locator('.ews-ef-counts b').allTextContents());
    check('no JavaScript errors', errors.length === 0, errors);
  } catch (e) { check('the test ran to its end', false, String(e.stack || e).slice(0, 900)); }
  finally { await browser.close(); clean(); }
  console.log(ok + ' / ' + (ok + fail));
  process.exit(fail ? 1 : 0);
})();
