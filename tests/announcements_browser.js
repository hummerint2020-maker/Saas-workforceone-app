/* Announcements in a real browser (Chromium), 3.31.205 (docs/tasks/announcements.md): four widths, left to right and right to left, light
   and dark: nothing scrolls the page sideways, no word is cut, the text is readable; the list never reads one by itself; the writing form
   (options shown when needed, search by name, the live count agrees with the check page, a file too large, sent once); without JavaScript
   it still writes and sends.
   Usage: WP_CLI="wp --path=..." S=<state dir> node tests/announcements_browser.js   (tests/e2e_setup.php users at http://127.0.0.1:8080)
   AN_SHOTS=<dir> also saves screenshots. */
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); }
catch (e) { ({ chromium } = require(path.join(require('child_process').execSync('npm root -g').toString().trim(), 'playwright'))); }
const { execFileSync } = require('child_process');
const B = 'http://127.0.0.1:8080';
const wp = (process.env.WP_CLI || 'wp').split(' ').filter(Boolean);
const run = (...a) => execFileSync(wp[0], wp.slice(1).concat(a), { env: Object.assign({ S: '/tmp' }, process.env) }).toString().trim();
const php = code => run('eval', 'global $wpdb;$p=$wpdb->prefix;' + code);
let ok = 0, fail = 0;
const check = (name, cond, extra) => { if (cond) { ok++; console.log('PASS ' + name); } else { fail++; console.log('FAIL ' + name + (extra !== undefined ? '  | ' + JSON.stringify(extra) : '')); } };
const RTL = `$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); file_put_contents($d.'/ews-e2e-rtl-an.php', '<?php add_action("init", function(){ $GLOBALS["wp_locale"]->text_direction="rtl"; wp_styles()->text_direction="rtl"; });');`;
const O = "['ews_feature_announcements','ews_announcements_made','ews_announce_grants','ews_feature_dark_mode']";

(async () => {
  run('eval-file', path.join(__dirname, 'e2e_setup.php'));
  const was = php(`$o=[];foreach(${O} as $k)$o[$k]=get_option($k,null);echo base64_encode(serialize($o));`);
  const errors = []; let browser;
  try {
    const id = JSON.parse(run('eval-file', path.join(__dirname, 'announcements_seed.php')).split('\n').pop());
    browser = await chromium.launch();
    const login = async (u, js = true) => {
      const ctx = await browser.newContext({ viewport: { width: 1366, height: 860 }, serviceWorkers: 'block', javaScriptEnabled: js });
      const p = await ctx.newPage(); p.setDefaultTimeout(8000);
      await p.goto(B + '/wp-login.php'); await p.fill('#user_login', u); await p.fill('#user_pass', u + 'pass'); await Promise.all([p.waitForNavigation({ waitUntil: 'commit' }), p.click('#wp-submit')]); await p.waitForLoadState('load');
      p.on('pageerror', e => { if (!/Transition was aborted/.test(e.message)) errors.push(e.message); });
      return p;
    };
    const laila = await login('anblaila'), nour = await login('anbnour');
    const A = '/app/?ews_view=announcements';
    const views = { home: [laila, '/app/'], list: [laila, A], open: [laila, A + '&ann=' + id.imp], photo: [laila, A + '&ann=' + id.office], write: [nour, A + '&ann_act=new'], reads: [nour, A + '&ann_act=reads&ann=' + id.imp], paused: [nour, A + '&ann_act=reads&ann=' + id.paused], sent_all: [nour, A + '&ann_tab=sent&ann_by=all'], gone: [laila, A + '&ann=' + id.paused], edit: [nour, A + '&ann_act=edit&ann=' + id.imp], sent: [nour, A + '&ann_tab=sent'], planned: [nour, A + '&ann_act=reads&ann=' + id.plan] };

    // reading: before anything opens one
    await laila.goto(B + A); await laila.waitForTimeout(300);
    check('a wide screen opens none by itself: nothing is read', php(`echo $wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_announcement_reads WHERE employee_id=${id.laila}");`) === '0' && await laila.locator('.an-open .an-empty').isVisible());

    for (const mode of ['ltr', 'rtl', 'dark']) {
      if (mode === 'rtl') php(RTL);
      if (mode === 'dark') php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl-an.php');update_option('ews_feature_dark_mode',1,false);foreach(['anblaila','anbnour'] as $l){$u=get_user_by('login',$l);update_user_meta($u->ID,'ews_app_theme','dark');}");
      for (const w of mode === 'ltr' ? [1366, 1024, 768, 390, 340] : [1366, 390]) {
        const bad = [];
        for (const [k, [p, url]] of Object.entries(views)) {
          await p.setViewportSize({ width: w, height: 860 }); await p.goto(B + url, { waitUntil: 'load' });
          if (k === 'write') await p.locator('.an-seg label').last().click();
          if (['reads', 'paused', 'planned'].includes(k)) await p.evaluate(() => document.querySelectorAll('.an-wd').forEach(d => { d.open = true; }));
          await p.waitForTimeout(k === 'write' ? 250 : 60);
          if (process.env.AN_SHOTS) await p.screenshot({ path: `${process.env.AN_SHOTS}/an-${mode}-${w}-${k}.png`, fullPage: true });
          const m = await p.evaluate(() => { window.scrollTo(300, 0);
            const see = e => e.offsetParent && e.getBoundingClientRect().width > 2;
            const rgb = c => { const v = c.match(/[\d.]+/g).map(Number); if (/^color\(/.test(c)) return [v[0] * 255, v[1] * 255, v[2] * 255, v[3] === undefined ? 1 : v[3]]; return [v[0], v[1], v[2], v[3] === undefined ? 1 : v[3]]; };
            const lum = v => { v = v.slice(0, 3).map(x => { x /= 255; return x <= .03928 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4; }); return .2126 * v[0] + .7152 * v[1] + .0722 * v[2]; };
            const bg = e => { for (; e; e = e.parentElement) { const c = rgb(getComputedStyle(e).backgroundColor); if (c[3] > .5) return c; } return [255, 255, 255]; };
            const all = [...document.querySelectorAll('.wfo-an *,.wfo-an-imp,.wfo-an-imp *')].filter(see);
            const text = all.filter(e => [...e.childNodes].some(n => n.nodeType === 3 && n.textContent.trim()) && !e.closest('.screen-reader-text,option,:disabled'));
            return { side: document.documentElement.scrollWidth - innerWidth, x: Math.round(scrollX),
              cut: text.filter(e => e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline' && getComputedStyle(e).textOverflow !== 'ellipsis').map(e => e.className + ':' + e.textContent.trim().slice(0, 30)),
              low: text.map(e => { const a = lum(rgb(getComputedStyle(e).color)), b = lum(bg(e)); return [Math.round((Math.max(a, b) + .05) / (Math.min(a, b) + .05) * 10) / 10, e.textContent.trim().slice(0, 24)]; }).filter(x => x[0] < 4.5).slice(0, 5),
              small: all.filter(e => e.matches('a,button,summary,select') && !e.closest('.an-text,.an-read p') && e.getBoundingClientRect().height < 38).map(e => e.textContent.trim().slice(0, 20)) }; });
          if (m.side > 0 || m.x || m.cut.length || m.low.length || m.small.length) bad.push([k, m]);
        }
        check(`${mode} ${w}: no sideways scroll, no word cut, readable, big enough to press`, !bad.length, bad);
      }
    }
    php("foreach(['anblaila','anbnour'] as $l){$u=get_user_by('login',$l);delete_user_meta($u->ID,'ews_app_theme');}update_option('ews_feature_dark_mode',0,false);");

    // the phone: one open is alone, Back returns to the list; confirm
    await laila.setViewportSize({ width: 390, height: 780 }); await laila.goto(B + A);
    await laila.locator('.wfo-an-imp .an-pri').click(); await laila.waitForLoadState('load');
    check('a phone: the open one alone, its title focused', !(await laila.locator('.an-list').isVisible()) && await laila.evaluate(() => document.activeElement.id) === 'wfo-an-title');
    await laila.locator('.an-green').click(); await laila.waitForLoadState('load');
    check('confirmed, and it says so', await laila.locator('.an-done').isVisible() && await laila.locator('.an-only-phone [role=status]').isVisible());
    await laila.locator('.an-back').click(); await laila.waitForLoadState('load');
    check('back to the list, nothing left to confirm', await laila.locator('.an-list').isVisible() && !(await laila.locator('.wfo-an-imp').count()));

    // the writing form
    await nour.setViewportSize({ width: 390, height: 780 }); await nour.goto(B + A + '&ann_act=new', { waitUntil: 'load' });
    const vis = s => nour.locator(s).isVisible();
    check('options show only what they need', !(await vis('#an-by')) && !(await vis('#an-at')) && !(await vis('#an-new')));
    await nour.check('#an-imp'); await nour.selectOption('#an-when', 'later');
    check('...Important asks for Confirm by, Later for its time', await vis('#an-by') && await vis('#an-at'));
    await nour.selectOption('#an-when', 'now');
    await nour.fill('[name=title]', 'Browser'); await nour.fill('[name=body]', 'Text');
    await nour.locator('.an-seg label').last().click(); await nour.waitForSelector('[data-an-find]:not([hidden])');
    await nour.locator('.an-ck', { hasText: 'Sales (An)' }).click();
    const count = () => nour.locator('[data-an-count]').textContent();
    const sales = await count();
    await nour.fill('#an-q', 'KARIM'); await nour.press('#an-q', 'Enter');
    check('a person of a chosen department is counted once', await count() === sales && await nour.locator('.an-person').count() === 1, [sales, await count()]);
    await nour.fill('#an-q', 'laila'); await nour.locator('.an-hits button').first().click();
    const after = await count();
    check('...someone else adds one', parseInt(after, 10) === parseInt(sales, 10) + 1, [sales, after]);
    // someone inside a chosen department: said, and one press leaves only the people named
    const both = nour.locator('[data-an-both]');
    check('someone in a chosen department: it says all of it gets it', await both.isVisible() && (await both.textContent()).includes('Everyone in Sales (An) gets it') && (await both.locator('button').textContent()) === 'Only these 2 people', await both.textContent());
    if (process.env.AN_SHOTS) await nour.screenshot({ path: `${process.env.AN_SHOTS}/an-both.png`, fullPage: true });
    await both.locator('button').click();
    check('...one press leaves only them', !(await both.isVisible()) && parseInt(await count(), 10) === 2 && await nour.locator('.an-ck input:checked').count() === 0, await count());
    await nour.locator('.an-ck', { hasText: 'Sales (An)' }).click();
    check('no department box is hidden once the search is empty', await nour.evaluate(() => [...document.querySelectorAll('.an-ck')].every(c => c.style.display !== 'none')));
    await nour.setInputFiles('[name=ann_photo]', { name: 'big.jpg', mimeType: 'image/jpeg', buffer: Buffer.alloc(11 * 1048576) });
    check('a file too large is refused at once', await vis('[data-an-file-error]') && await nour.evaluate(() => document.querySelector('[name=ann_photo]').files.length) === 0);
    await nour.evaluate(() => { document.querySelector('[data-an-files]').dataset.total = 1000; });
    await nour.setInputFiles('[name=ann_photo]', { name: 'a.jpg', mimeType: 'image/jpeg', buffer: Buffer.alloc(700) });
    await nour.setInputFiles('[name=ann_pdf]', { name: 'b.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(700) });
    check('two files too large together: the second is refused, nothing typed is lost', await vis('[data-an-file-error]') && await nour.evaluate(() => document.querySelector('[name=ann_photo]').files.length === 1 && !document.querySelector('[name=ann_pdf]').files.length) && await nour.inputValue('[name=title]') === 'Browser');
    await nour.locator('[data-an-clear]').first().click();
    await nour.evaluate(() => { document.querySelector('[data-an-files]').dataset.total = 9e9; });
    await nour.setInputFiles('[name=ann_pdf]', { name: 'rules.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF') });
    await nour.press('[name=title]', 'Enter'); await nour.waitForURL(/ann_act=check/);
    const btn = await nour.locator('form .an-pri').textContent();
    check('the check page counts the same people, and has the file', btn.includes(' ' + parseInt(after, 10) + ' ') && (await nour.locator('.an-prev').textContent()).includes('rules.pdf'), [btn, after]);
    if (process.env.AN_SHOTS) await nour.screenshot({ path: `${process.env.AN_SHOTS}/an-check.png`, fullPage: true });
    let sends = 0; nour.on('request', r => { if (/admin-post/.test(r.url()) && /ews_announce_send/.test(r.postData() || '')) sends++; });
    await nour.locator('form .an-pri').dblclick(); await nour.waitForURL(/ann_act=reads/); await nour.waitForLoadState('load');
    check('a double click sends once', sends === 1 && php(`echo $wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_announcements WHERE title='Browser' AND status='sent'");`) === '1', sends);

    // changing it
    await nour.goto(B + A + '&ann_act=edit&ann=' + id.imp, { waitUntil: 'load' });
    await nour.check('#an-again');
    check('the button says what it does', (await nour.locator('[data-an-save]').textContent()).trim() === 'Save and ask again');

    // pausing it and showing it again
    await nour.goto(B + A + '&ann_act=reads&ann=' + id.imp, { waitUntil: 'load' });
    await nour.locator('.an-wd summary', { hasText: 'Pause it' }).click(); await nour.locator('button', { hasText: 'Yes, pause it' }).click(); await nour.waitForURL(/ann_done=paused/);
    check('paused from its page', await nour.locator('.an-pz .an-pri').isVisible() && await nour.locator('.an-k.is-paused').isVisible());
    await nour.locator('.an-pz .an-pri').click(); await nour.waitForURL(/ann_done=resumed/);
    check('...and shown again', !(await nour.locator('.an-pz').count()) && php(`echo $wpdb->get_var("SELECT status FROM {$p}ews_announcements WHERE id=${id.imp}");`) === 'sent');

    // no JavaScript
    const plain = await login('anbnour', false);
    await plain.goto(B + A + '&ann_act=new');
    await plain.fill('[name=title]', 'No script'); await plain.fill('[name=body]', 'Text'); await plain.locator('.an-seg label').last().click();
    await plain.selectOption('select[name="people[]"]', { label: 'Laila Samir' });
    await plain.locator('button[value=next]').click(); await plain.waitForLoadState('load');
    await plain.waitForTimeout(700);   // the page's own transition ends
    await plain.locator('form .an-pri').click(); await plain.waitForLoadState('load');
    check('without JavaScript: written, checked and sent', php(`echo $wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_announcement_people p JOIN {$p}ews_announcements a ON a.id=p.announcement_id WHERE a.title='No script' AND a.status='sent' AND p.employee_id=${id.laila}");`) === '1');
    check('no script error', !errors.length, errors);
  } catch (e) { fail++; console.log('FAIL ' + (e.stack || e)); }
  finally {
    if (browser) await browser.close();
    php(`@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-rtl-an.php');foreach(['ews_announcements','ews_announcement_versions','ews_announcement_people','ews_announcement_reads','ews_announcement_files'] as $t)$wpdb->query("DROP TABLE IF EXISTS {$p}$t");
      $wpdb->query("DELETE FROM {$p}ews_employees WHERE email LIKE '%@anb.example.com'");$wpdb->query("DELETE FROM {$p}ews_departments WHERE code LIKE 'anb%'");$wpdb->query("DELETE FROM {$p}ews_notifications WHERE entity='announcement'");
      foreach(['anblaila','anbnour'] as $l)if($u=get_user_by('login',$l)){require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user($u->ID);}
      $d=wp_upload_dir()['basedir'].'/workforce-one-announcements/';foreach([str_repeat('b',32).'.jpg',str_repeat('c',32).'.pdf'] as $f)if(is_file($d.$f))unlink($d.$f);
      wp_clear_scheduled_hook('ews_announce_tick');wp_unschedule_hook('ews_announce_send');
      foreach(unserialize(base64_decode('${was}')) as $k=>$v)if($v===null)delete_option($k);else update_option($k,$v,$k!=='ews_feature_dark_mode');`);
  }
  console.log(`${ok} / ${ok + fail}`);
  process.exit(fail ? 1 : 0);
})();
