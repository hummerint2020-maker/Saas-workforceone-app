/* The most people away on one day, and closed days (3.31.226, docs/tasks/leave-limit.md; assets/js/leave-limits.js, app-leave-limits.css), in Chromium on a
   phone: the chosen days in the New request sheet and on the Leave page, the suggested days, Send, an older answer coming late, no internet, no JavaScript,
   a long leave, the approver's block, Arabic, and the width of a small phone.
   Usage: WP_CLI="wp --path=..." S=<state dir> node tests/leave_limit_browser.js   (http://127.0.0.1:8080, emp1 / emp1pass, admin / admin; wipes leave data)
   SHOTS=<dir>: keeps pictures. */
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); }
catch (e) { ({ chromium } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const { execFileSync } = require('child_process');
const B = 'http://127.0.0.1:8080', wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean), SHOTS = process.env.SHOTS || '';
const run = a => execFileSync(wp[0], wp.slice(1).concat(a), { env: Object.assign({ S: '/tmp' }, process.env) }).toString().trim();
const php = code => run(['eval', 'global $wpdb;$p=$wpdb->prefix;' + code]).split('\n').pop();
let ok = 0, fail = 0;
const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
const RTL = `$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); file_put_contents($d.'/ews-e2e-rtl-ll.php', '<?php foreach(["locale","pre_determine_locale"] as $f)add_filter($f,function($l){return isset($_COOKIE["llar"])?"ar":$l;}); add_action("init", function(){ if(isset($_COOKIE["llar"])){$GLOBALS["wp_locale"]->text_direction="rtl"; wp_styles()->text_direction="rtl";} });');`;
// A Sunday three weeks ahead, or in the new year: a leave never crosses it.
const base = new Date(Date.now() + 21 * 864e5);
if (new Date(+base + 60 * 864e5).getUTCFullYear() !== new Date().getUTCFullYear() && base.getUTCMonth() > 9) { base.setUTCFullYear(base.getUTCFullYear() + 1, 0, 10); }
while (base.getUTCDay() !== 0) base.setUTCDate(base.getUTCDate() + 1);
const day = n => new Date(+base + n * 864e5).toISOString().slice(0, 10);

(async () => {
  run(['eval-file', path.join(__dirname, 'e2e_setup.php')]);
  const OPT = "['ews_feature_leave_limits','ews_feature_my_approvals','ews_feature_my_requests_leave','ews_feature_leave_page','ews_working_days','ews_feature_dark_mode','ews_feature_approvals_overdue_first','ews_feature_office_minimum']";
  const was = php(`$o=[];foreach(${OPT} as $k)$o[$k]=get_option($k,null);echo base64_encode(serialize([$o,$wpdb->get_results("SELECT * FROM {$p}ews_leave_types",ARRAY_A),$wpdb->get_results("SELECT id,active FROM {$p}ews_approval_workflows",ARRAY_A)]));`);
  let browser;
  try {
    php(RTL + `foreach(['emp1','admin'] as $l)update_user_meta(username_exists($l),'locale','');foreach(['ews_leave_requests','ews_leave_balances'] as $t)$wpdb->query("DELETE FROM {$p}$t");$wpdb->query("UPDATE {$p}ews_approval_workflows SET active=0 WHERE workflow_key='vacation'");
      update_option('ews_feature_leave_limits',1,true);update_option('ews_feature_my_approvals',1);update_option('ews_feature_my_requests_leave',1);update_option('ews_feature_leave_page',1);update_option('ews_working_days',[0,1,2,3,4]);update_option('ews_feature_approvals_overdue_first',0);update_option('ews_feature_office_minimum',0);
      $o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'services');$m->setAccessible(true);$m->invoke($o)->leaveLimits()->ensureSchema();$wpdb->query("DELETE FROM {$p}ews_leave_limits");$m=new ReflectionMethod($o,'ensure_departments_schema');$m->setAccessible(true);$m->invoke($o);
      $wpdb->query("DELETE FROM {$p}ews_departments WHERE code='LLJ'");$wpdb->insert($p.'ews_departments',['name'=>'خدمة العملاء','code'=>'LLJ','active'=>1]);$d=(int)$wpdb->insert_id;
      $wpdb->query("UPDATE {$p}ews_leave_types SET active=0");$t=[];foreach([['Annual Leave','planned'],['Sick Leave','unplanned']] as [$n,$k]){$id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ews_leave_types WHERE name=%s",$n));$r=['name'=>$n,'annual_entitlement'=>100,'deduct_balance'=>1,'active'=>1,'kind'=>$k,'after_days'=>$k==='unplanned'?5:0];if($id)$wpdb->update($p.'ews_leave_types',$r,['id'=>$id]);else{$wpdb->insert($p.'ews_leave_types',$r);$id=(int)$wpdb->insert_id;}$t[$k]=$id;}
      $e=(int)$wpdb->get_var("SELECT id FROM {$p}ews_employees LIMIT 1");$wpdb->update($p.'ews_employees',['department_id'=>$d,'name'=>'عمر عادل'],['id'=>$e]);
      foreach([['نور سامي',0],['سارة محمود',1],['كريم حسن',2]] as $i=>[$n,$from]){$wpdb->insert($p.'ews_employees',['name'=>$n,'domain_name'=>'llj'.$i,'email'=>"llj$i@example.com",'active'=>1,'department_id'=>$d]);$x=(int)$wpdb->insert_id;
        $wpdb->insert($p.'ews_leave_requests',['employee_id'=>$x,'leave_type_id'=>$t['planned'],'start_date'=>['${day(0)}','${day(1)}','${day(2)}'][$i],'end_date'=>['${day(2)}','${day(3)}','${day(4)}'][$i],'requested_days'=>3,'status'=>'Approved','requested_by'=>1,'requested_at'=>current_time('mysql')]);}
      $wpdb->insert($p.'ews_leave_limits',['kind'=>'limit','department_id'=>$d,'amount'=>3,'unit'=>'people','action'=>'stop']);
      $wpdb->insert($p.'ews_leave_limits',['kind'=>'closed','name'=>'افتتاح الفرع الجديد','department_id'=>$d,'start_on'=>'${day(14)}','end_on'=>'${day(18)}','action'=>'stop']);
      $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%ews_leave_days_%'");`);
    const types = JSON.parse(php("echo wp_json_encode($wpdb->get_results(\"SELECT id,kind FROM {$p}ews_leave_types WHERE active=1\"));"));
    const SICK = types.find(t => t.kind === 'unplanned').id, ANNUAL = types.find(t => t.kind === 'planned').id;
    browser = await chromium.launch();
    const login = async (user, pwd, o = {}) => {
      const c = await browser.newContext(Object.assign({ viewport: { width: 390, height: 844 }, serviceWorkers: 'block', deviceScaleFactor: SHOTS ? 2 : 1 }, o.ctx || {}));
      if (o.ar) await c.addCookies([{ name: 'llar', value: '1', url: B }]);
      await c.request.get(B + '/wp-login.php');
      await c.request.post(B + '/wp-login.php', { form: { log: user, pwd: pwd, testcookie: '1' } });
      return c;
    };
    const open = async (c, view, plain) => {
      const p = await c.newPage(); p.errors = [];
      p.on('pageerror', e => p.errors.push(e.message));
      await p.goto(B + '/app/?ews_view=' + view);
      if (!plain) await p.addStyleTag({ content: '#ews-pwa-splash,.ews-location-gate{display:none!important}' });   // never answers without JavaScript
      return p;
    };
    const sheet = p => p.evaluate(() => document.getElementById('wfo-new-leave').showModal());
    const dates = async (p, a, b) => { await p.fill('#ews-vac-start', day(a)); await p.fill('#ews-vac-end', day(b)); };
    const settled = p => p.waitForTimeout(350).then(() => p.waitForFunction(() => !document.querySelector('[data-ll]').classList.contains('is-busy')));
    const tiles = p => p.$$eval('.wfo-ll-days li', x => x.map(l => l.className.replace('is-', '')));
    const wide = p => p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    const shot = async (p, n) => { if (SHOTS) await p.screenshot({ path: path.join(SHOTS, n + '.png') }); };

    const c = await login('emp1', 'emp1pass'), p = await open(c, 'requests');
    await sheet(p);
    check('before the dates: nothing', await p.locator('.wfo-ll').isHidden());
    await dates(p, 0, 4); await settled(p);
    check('the chosen days: the third is full', (await tiles(p)).join() === 'free,free,full,free,free', await tiles(p));
    check('Send is off, and the plain day count is not said twice', await p.locator('#wfo-new-leave .wfo-sheet-submit').isDisabled() && await p.locator('#ews-vac-days').isHidden());
    await p.selectOption('#ews-vac-type', String(SICK)); await settled(p);
    check('sick leave: no strip, Send is on, the day count is back', await p.locator('.wfo-ll').isHidden() && await p.locator('#wfo-new-leave .wfo-sheet-submit').isEnabled() && await p.locator('#ews-vac-days').isVisible());
    await p.selectOption('#ews-vac-type', String(ANNUAL)); await settled(p);
    const near = await p.locator('[data-ll-take]').evaluate(b => [b.dataset.start, b.dataset.end, b.getBoundingClientRect().height]);
    await p.click('[data-ll-take]'); await settled(p);
    check('the suggested days are written in the form, and are free', near[0] === day(7) && await p.inputValue('#ews-vac-start') === day(7) && await p.inputValue('#ews-vac-end') === day(11) && (await tiles(p)).every(x => x === 'free') && await p.locator('#wfo-new-leave .wfo-sheet-submit').isEnabled(), [near, await tiles(p)]);
    check('its button is large enough for a finger', near[2] >= 44, near);
    await dates(p, 14, 15); await settled(p);
    check('closed days: the reason, and Send is off', (await tiles(p)).join() === 'closed,closed' && (await p.locator('.wfo-ll').innerText()).includes('افتتاح الفرع الجديد') && await p.locator('#wfo-new-leave .wfo-sheet-submit').isDisabled());
    // A slow answer to the full days comes after the quick one to free days: it is dropped.
    let first = true;
    await p.route('**/admin-post.php', async r => { if (first) { first = false; const a = await r.fetch(); await new Promise(x => setTimeout(x, 1500)); return r.fulfill({ response: a }).catch(() => {}); } return r.continue(); });
    await dates(p, 2, 2); await p.waitForTimeout(320);
    await dates(p, 7, 8); await p.waitForTimeout(2200);
    check('an older answer coming late changes nothing', (await tiles(p)).join() === 'free,free' && await p.locator('#wfo-new-leave .wfo-sheet-submit').isEnabled(), await tiles(p));
    await p.unroute('**/admin-post.php');
    await dates(p, 0, 4); await settled(p);
    await p.route('**/admin-post.php', r => r.abort());
    await dates(p, 2, 3); await p.waitForTimeout(700);
    check('no internet: no strip, and Send is on (the server decides)', await p.locator('.wfo-ll').isHidden() && await p.locator('#wfo-new-leave .wfo-sheet-submit').isEnabled());
    await p.unroute('**/admin-post.php');
    await dates(p, 0, 11); await settled(p);
    check('a longer leave: one line and only the day in the way', (await tiles(p)).join() === 'full' && (await p.locator('.wfo-ll').innerText()).includes('9 of 10 days are available'), await p.locator('.wfo-ll').innerText());
    check('no error on the page', p.errors.length === 0, p.errors);
    await p.close();

    const l = await open(c, 'vacation');
    await dates(l, 0, 4); await settled(l);
    check('the Leave page shows the same', (await tiles(l)).join() === 'free,free,full,free,free' && await l.locator('.ews-vac-submit').first().isDisabled(), await tiles(l));
    await l.close();

    const nojs = await login('emp1', 'emp1pass', { ctx: { javaScriptEnabled: false } }), n = await open(nojs, 'vacation', true);
    check('without JavaScript the form is as it was: Send is on', await n.locator('.ews-vac-submit').first().isEnabled() && await n.locator('.wfo-ll').isHidden());
    await n.close(); await nojs.close();

    const ar = await login('emp1', 'emp1pass', { ar: true }), a = await open(ar, 'requests');
    await sheet(a); await dates(a, 0, 4); await settled(a);
    const box = await a.$$eval('.wfo-ll-days li', x => x.map(e => e.getBoundingClientRect().left));
    check('Arabic: the first day is on the right, and the words are Arabic', box[0] > box[4] && (await a.locator('.wfo-ll').innerText()).includes('مكتمل'), await a.locator('.wfo-ll').innerText());
    check('Arabic: nothing is wider than the phone', await wide(a) <= 0);
    await shot(a, 'strip-ar');
    await dates(a, 14, 18); await settled(a); await shot(a, 'closed-ar');
    await a.setViewportSize({ width: 320, height: 700 }); await dates(a, 0, 4); await settled(a);
    check('a small phone: five days in one row, nothing cut', await wide(a) <= 0 && new Set(await a.$$eval('.wfo-ll-days li', x => x.map(e => Math.round(e.getBoundingClientRect().top)))).size === 1);
    await a.close();

    // The approver: his request over the limit (it was sent before the third place was taken).
    php(`$e=(int)$wpdb->get_var("SELECT id FROM {$p}ews_employees WHERE domain_name='emp1'");$wpdb->insert($p.'ews_leave_requests',['employee_id'=>$e,'leave_type_id'=>${ANNUAL},'start_date'=>'${day(0)}','end_date'=>'${day(4)}','requested_days'=>5,'status'=>'Pending','requested_by'=>1,'requested_at'=>current_time('mysql')]);`);
    const m = await login('admin', 'admin', { ar: true }), g = await open(m, 'approvals');
    const rows = await g.$$eval('.wfo-ll-box .wfo-ll-n', x => x.map(e => e.textContent));
    check('the approver sees the names, the requester last', rows.join() === 'نور سامي,سارة محمود,كريم حسن,عمر عادل,العدد', rows);
    const bars = await g.$$eval('.wfo-ll-bar', x => x.map(e => { const r = e.getBoundingClientRect(); return [Math.round(r.right), Math.round(r.left)]; }));
    const cols = await g.$$eval('.wfo-ll-d', x => x.map(e => { const r = e.getBoundingClientRect(); return [Math.round(r.right), Math.round(r.left)]; }));
    check('each bar covers its own days', bars[0][0] === cols[0][0] && bars[0][1] === cols[2][1] && bars[2][0] === cols[2][0] && bars[2][1] === cols[4][1] && bars[3][0] === cols[0][0] && bars[3][1] === cols[4][1], { bars, cols });
    check('the fullest day is red', (await g.$$eval('.wfo-ll-c', x => x.map(e => e.className.replace('wfo-ll-c is-', '')))).join() === 'ok,last,over,last,ok');
    check('nothing is wider than the phone', await wide(g) <= 0);
    await shot(g, 'card-ar');
    php("update_option('ews_feature_approvals_overdue_first',1);");
    const o = await open(m, 'approvals');
    check('overdue first: the day is on the card, the block inside Details', await o.locator('.wfo-ao-sig .is-warn').first().isVisible() && await o.locator('.wfo-ll-box').first().isHidden());
    await o.locator('.wfo-ao-more summary').first().click();
    await o.locator('.wfo-ll-box').first().waitFor({ state: 'visible', timeout: 5000 }).catch(() => {});   // the page's own script may still be starting
    check('...and opens with it', await o.locator('.wfo-ll-box').first().isVisible() && await wide(o) <= 0);
    await shot(o, 'overdue-ar');
    php("update_option('ews_feature_approvals_overdue_first',0);update_option('ews_feature_dark_mode',1);");
    await m.addCookies([{ name: 'wfo_theme', value: 'dark', url: B }]);
    if (SHOTS) { const k = await open(m, 'approvals'); await k.evaluate(() => document.documentElement.setAttribute('data-wfo-theme', 'dark')); await k.emulateMedia({ colorScheme: 'dark' }); await k.waitForTimeout(300); await shot(k, 'card-dark'); }
    if (SHOTS) { const w = await login('admin', 'admin', { ctx: { viewport: { width: 1280, height: 1500 } } }); const t = await w.newPage(); await t.goto(B + '/wp-admin/admin.php?page=ews31-leaves&tab=limits&ll_edit=limit'); await t.screenshot({ path: path.join(SHOTS, 'admin.png') }); }
  } catch (e) { check('the test ran to its end', false, String(e && e.stack || e).slice(0, 900)); }
  finally {
    if (browser) await browser.close();
    php(`[$o,$t,$w]=unserialize(base64_decode('${was}'));foreach($o as $k=>$v)if($v===null)delete_option($k);else update_option($k,$v);foreach($t as $r)$wpdb->replace($p.'ews_leave_types',$r);foreach($w as $r)$wpdb->update($p.'ews_approval_workflows',['active'=>$r['active']],['id'=>$r['id']]);
      $wpdb->query("DROP TABLE IF EXISTS {$p}ews_leave_limits");$wpdb->query("DELETE FROM {$p}ews_leave_requests");$wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'llj%'");$wpdb->query("DELETE FROM {$p}ews_departments WHERE code='LLJ'");@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl-ll.php');echo 1;`);
  }
  console.log(`${ok} / ${ok + fail}`);
  process.exit(fail ? 1 : 0);
})();
