"""Golden harness (3.31.127, docs/tasks/layered-modules.md §2.2): the old and the new code, the same site, the same data.

For each side (the base's plugin folder, then this tree's): the plugin link points at it, the database is put back to one
snapshot, a PHP server is started, and every page of pages.json is fetched with the same login cookies; then the actions
(actions.php) run from the snapshot again. The pass:
  - every page's HTML is the same (after pages.json's short "normalise" list: the version), and the base gives the same
    HTML twice (else the page is not stable enough to compare and says so);
  - the new code runs no more queries per page than the old;
  - the actions leave the same trace (what each call returned, the rows written, times as placeholders);
  - the hooks, admin-post actions, shortcodes and REST routes the plugin registers are the same (a text inventory).
Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/golden/run.py <state-dir> --base <base-plugin-dir> [--keep]
Needs the port 8080 free (it starts and stops its own server) and the tests/e2e_setup.php users. Never on a real site.
"""
import difflib, json, math, os, re, shlex, subprocess, sys, time, urllib.parse

HERE = os.path.dirname(os.path.abspath(__file__))
TESTS = os.path.dirname(HERE)
sys.path.insert(0, TESTS)
from e2e_support import Session, check as _check, results, site_day  # noqa: E402

FAILED = []


def check(name, cond, extra=''):
    _check(name, cond, extra)
    if not cond:
        FAILED.append(name[:150] + '  | ' + str(extra)[:1500])

S = sys.argv[1]
BASE = os.path.abspath(sys.argv[sys.argv.index('--base') + 1])
HEAD = os.path.abspath(os.path.join(TESTS, '..', 'workforce-one'))
WP = shlex.split(os.environ.get('WP_CLI', 'wp'))
CFG = json.load(open(os.path.join(HERE, 'pages.json')))
EXPECTED = json.load(open(os.path.join(HERE, 'expected.json')))
if not (os.environ.get('CI') or os.environ.get('GOLDEN_OK')):
    sys.exit('the golden harness empties every ews_* table: it runs in CI, or with GOLDEN_OK=1 on a test site')


def wp(*args, env=None):
    r = subprocess.run(WP + list(args), capture_output=True, text=True, env={**os.environ, 'S': S, **(env or {})})
    if r.returncode:
        raise RuntimeError('wp ' + ' '.join(args[:2]) + '\n' + (r.stderr if len(r.stderr) < 3000 else r.stderr[:1200] + ' ... ' + r.stderr[-1500:]))
    return r.stdout.strip()


def php(code):
    return wp('eval', code)


ABSPATH = php('echo rtrim(ABSPATH,"/");').splitlines()[-1]
LINK = php('echo WP_PLUGIN_DIR;').splitlines()[-1] + '/workforce-one'
MU = php('echo WPMU_PLUGIN_DIR;').splitlines()[-1]
SITE = php('echo home_url();').splitlines()[-1]
if not re.match(r'^https?://(127\.0\.0\.1|localhost)(:\d+)?/?$', SITE):
    sys.exit('not a test site (%s): the golden harness runs only on 127.0.0.1' % SITE)
if not os.path.islink(LINK):
    sys.exit('the plugin folder must be a link (%s): the harness points it at each side' % LINK)
ORIGINAL = os.readlink(LINK)
# Some actions are "20 minutes ago" and "5 minutes ago": just after midnight both are 00:00, and the two sides differ by the minute they ran in.
site_day(900, '00:21')
SNAP = os.path.join(S, 'golden-snapshot.json')
server = None


def point(target):
    tmp = LINK + '.golden-tmp'
    if os.path.lexists(tmp):
        os.unlink(tmp)
    os.symlink(target, tmp)
    os.replace(tmp, LINK)


def port_free():
    import socket
    with socket.socket() as s:
        return s.connect_ex(('127.0.0.1', 8080)) != 0


def start():
    global server
    if not port_free():
        sys.exit('the port 8080 is taken: the golden harness starts its own server (stop the other one)')
    # A fresh process for each side: no file or realpath cache of the other side's code.
    # Uploads up to 20 MB (3.31.143): run.py's correction photo of 8 MiB + 1 byte must reach the plugin's own size check.
    server = subprocess.Popen(['php', '-d', 'realpath_cache_size=0', '-d', 'upload_max_filesize=20M', '-d', 'post_max_size=24M', '-S', '127.0.0.1:8080', '-t', ABSPATH, os.path.join(TESTS, 'router.php')],
                              stdout=subprocess.DEVNULL, stderr=open(os.path.join(S, 'golden-server.log'), 'a'))
    for _ in range(60):
        if server.poll() is not None:
            sys.exit('the golden server stopped (see golden-server.log)')
        try:
            import urllib.request
            urllib.request.urlopen('http://127.0.0.1:8080/wp-login.php', timeout=2)
            return
        except Exception:
            time.sleep(0.5)
    sys.exit('the golden server did not start')


def stop():
    global server
    if server:
        server.terminate()
        server.wait(10)
        server = None


def restore():
    wp('eval-file', os.path.join(HERE, 'snapshot.php'), env={'GOLDEN_MODE': 'restore', 'GOLDEN_FILE': SNAP})


def fill(url, ctx):
    url = url.replace('{week}', ctx['week'])
    for i, d in enumerate(ctx['dates']):
        url = url.replace('{d%d}' % i, d)
    for k, v in ctx.items():   # the ids of the seeds ({omar}, {ops}, ...)
        if isinstance(v, (int, str)):
            url = url.replace('{%s}' % k, str(v))
    return url


def normalise(html):
    for pat, to in CFG['normalise']:
        html = re.sub(pat, to, html)
    return html


def tick():
    """WordPress's nonce tick: every nonce on every page changes at 00:00 and 12:00 UTC (wp_nonce_tick(), half of nonce_life)."""
    return math.ceil(time.time() / 43200)


def render(side, sessions, ctx, only=None):
    """{page index: (html, queries, status)} for the code the link points at."""
    out = {}
    for i, p in enumerate(CFG['pages']):
        if only is not None and i not in only:
            continue
        opts = p.get('options') or {}
        if opts:
            # An array option is written as decoded JSON (a PHP array), a scalar as itself.
            php(''.join("update_option(%s,json_decode(%s,true),false);" % (json.dumps(k), json.dumps(json.dumps(v))) for k, v in opts.items()))
        status, html, _ = sessions[p['user']].req(fill(p['url'], ctx))
        m = re.findall(r'<!--EWSQ=(\d+)-->', html)
        out[i] = (normalise(html), int(m[-1]) if m else -1, status)
        if opts:
            php(''.join("delete_option(%s);" % json.dumps(k) for k in opts))
    return out


def actions(ctx):
    """actions.php's trace, and the trace of every other actions_<name>.php under 'name:<key>' (each from the same snapshot)."""
    out = {}
    for f in sorted(x for x in os.listdir(HERE) if re.fullmatch(r'actions(_\w+)?\.php', x)):
        restore()
        t = json.loads(wp('eval-file', os.path.join(HERE, f), env={'GOLDEN_CTX': json.dumps(ctx), 'GOLDEN_DIR': HERE}).splitlines()[-1])
        prefix = '' if f == 'actions.php' else f[8:-4] + ':'
        out.update({prefix + k: v for k, v in t.items()})
    return out


PNG = bytes.fromhex('89504e470d0a1a0a0000000d4948445200000001000000010806000000'
                    '1f15c4890000000d49444154789c6360000002000100e221bc330000000049454e44ae426082')


def uploads():
    """Correction photos sent as real multipart posts (is_uploaded_file() cannot pass in process; docs/tasks/attendance-corrections.md §11.5):
    a valid PNG, a file that is not an image, 8 MiB + 1 byte. For each: where the form went back to, then cxq_a's requests and whether each
    photo file is there with the bytes sent. On the side the link points at, from the snapshot, with the server running."""
    import hashlib, urllib.request, uuid
    php("update_option('ews_feature_corrections',1,false); update_option('ews_correction_settings',['photo'=>['out'=>'off','in'=>'optional','time'=>'optional','day'=>'required']],false);")
    day = lambda back: php("echo gmdate('Y-m-d',strtotime(current_time('Y-m-d').' -%d days'));" % back).splitlines()[-1]
    s = Session('cxq_a', 'cxq_a-pass')
    _, pg, _ = s.req('/app/?ews_view=corrections')
    nonce = ''
    for f in re.findall(r'<form.*?</form>', pg, re.S):
        m = re.search(r'name="_wpnonce" value="([^"]+)"', f)
        if 'name="action" value="ews_correction_request"' in f and m:
            nonce = m.group(1)
            break
    out = {'nonce_found': bool(nonce)}
    def send(label, fields, name, ctype, data):
        b = uuid.uuid4().hex
        body = b''.join(('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n' % (b, k, v)).encode() for k, v in fields.items())
        body += ('--%s\r\nContent-Disposition: form-data; name="photo"; filename="%s"\r\nContent-Type: %s\r\n\r\n' % (b, name, ctype)).encode() + data + ('\r\n--%s--\r\n' % b).encode()
        req = urllib.request.Request('http://127.0.0.1:8080/wp-admin/admin-post.php', data=body, headers={'Content-Type': 'multipart/form-data; boundary=' + b})
        try:
            r = s.op.open(req)
            st, loc = r.status, r.headers.get('Location', '')
        except urllib.error.HTTPError as e:
            st, loc = e.code, e.headers.get('Location', '')
        qs = urllib.parse.parse_qs(urllib.parse.urlparse(loc).query)
        out[label] = {'status': st, 'back': {k: v[0] for k, v in qs.items() if k.startswith('cx')}}
    base = {'action': 'ews_correction_request', '_wpnonce': nonce, 'target': '', 'time_in': '', 'time_out': '', 'reason': 'photo attached'}
    send('valid_png', {**base, 'date': day(4), 'type': 'in', 'time_in': '08:00'}, 'visit.png', 'image/png', PNG)
    send('not_an_image', {**base, 'date': day(2), 'type': 'time', 'target': 'sign_out', 'time_out': '16:40'}, 'notes.png', 'image/png', b'this is not an image at all')
    send('too_big', {**base, 'date': day(2), 'type': 'time', 'target': 'sign_out', 'time_out': '16:50'}, 'big.png', 'image/png', PNG + b'\0' * (8 * 1048576 + 1 - len(PNG)))
    rows = json.loads(php("""global $wpdb; $p=$wpdb->prefix; $m=new EWS_Manager_V31_1(); $r=new ReflectionMethod($m,'private_files_dir'); $r->setAccessible(true); $dir=$r->invoke($m,'workforce-one-corrections');
        $out=[]; foreach((array)$wpdb->get_results($wpdb->prepare("SELECT type,target,status,reason,photo_key,photo_name FROM {$p}ews_attendance_corrections WHERE employee_id=%%d ORDER BY id",%d),ARRAY_A) as $x){
            $k=(string)$x['photo_key']; $x['photo_key']=$k===''?'':(preg_match('/^[A-Za-z0-9]{32}\\.png$/',$k)?'KEY.png':'BAD '.$k); $x['file']=$k!==''&&is_file($dir.'/'.$k)?md5_file($dir.'/'.$k):''; $out[]=$x; }
        echo wp_json_encode($out);""" % int(ctx['cxq_a'])).splitlines()[-1])
    out['rows'] = rows
    out['png_md5'] = hashlib.md5(PNG).hexdigest()
    return out


HOOK = re.compile(r"""(?:add_action|add_filter|add_shortcode|register_rest_route)\(\s*['"]([^'"]+)['"]""")


def inventory(root):
    names = []
    for d, _, files in os.walk(root):
        for f in files:
            if f.endswith('.php'):
                names += HOOK.findall(open(os.path.join(d, f), encoding='utf-8', errors='replace').read())
    return sorted(names)


try:
    # The same data for both sides: the usual seed, then one snapshot.
    point(HEAD)
    wp('eval-file', os.path.join(TESTS, 'e2e_setup.php'))
    seed = subprocess.run([sys.executable, os.path.join(TESTS, 'e2e_attendance_cards.py'), S, '--seed', 'big'], capture_output=True, text=True, env={**os.environ, 'S': S})
    if seed.returncode:
        sys.exit(seed.stderr[-2000:])
    ctx = json.loads(seed.stdout.strip().splitlines()[-1])
    php("""delete_option('ews_feature_attendance_cards'); global $wpdb; $p=$wpdb->prefix;
        $u=username_exists('acomar')?:wp_create_user('acomar','acomar-pass','acomar@example.com');
        $wpdb->update($p.'ews_employees',['wp_user_id'=>(int)$u],['id'=>%d]);
        foreach([%d,%d] as $e) for($i=1;$i<=14;$i++){ $d=gmdate('Y-m-d',strtotime(current_time('Y-m-d').' +'.$i.' days')); $wpdb->replace($p.'ews_schedule',['employee_id'=>$e,'work_date'=>$d,'status'=>'Office']); }""" % (ctx['omar'], ctx['omar'], ctx['mona']))
    # The approvals' people, workflows and open requests (plain SQL; the pages of the approvals read them).
    wp('eval-file', os.path.join(HERE, 'seed_approvals.php'))
    # The people module's reporting lines, managers, teams and org-move history (ids merged into ctx for the page urls).
    ctx.update(json.loads(wp('eval-file', os.path.join(HERE, 'seed_people.php'), env={'GOLDEN_CTX': json.dumps(ctx), 'GOLDEN_DIR': HERE}).splitlines()[-1]))
    # The attendance module's rows: today's events (one corrected), coordinates, breaks, an approved overtime request.
    ctx.update(json.loads(wp('eval-file', os.path.join(HERE, 'seed_attendance.php'), env={'GOLDEN_CTX': json.dumps(ctx), 'GOLDEN_DIR': HERE}).splitlines()[-1]))
    # The attendance corrections: requests in every status, the events of their days, a user with the HR capability.
    ctx.update(json.loads(wp('eval-file', os.path.join(HERE, 'seed_corrections.php'), env={'GOLDEN_CTX': json.dumps(ctx), 'GOLDEN_DIR': HERE}).splitlines()[-1]))
    # The query count of a page, printed at its end (web requests only).
    os.makedirs(MU, exist_ok=True)   # a fresh WordPress has no mu-plugins folder
    open(os.path.join(MU, 'ews-golden-q.php'), 'w').write('<?php if(defined("WP_CLI")&&WP_CLI) return; add_action("shutdown",function(){ global $wpdb; if(!wp_doing_ajax() && !(defined("REST_REQUEST")&&REST_REQUEST)) echo "<!--EWSQ=".(int)$wpdb->num_queries."-->"; },PHP_INT_MAX);')
    wp('eval-file', os.path.join(HERE, 'snapshot.php'), env={'GOLDEN_MODE': 'save', 'GOLDEN_FILE': SNAP, 'GOLDEN_BASE': os.path.abspath(BASE)})

    pages = {}
    sessions = None
    # When a nonce tick passes while the pages are read (the push of 2026-12-24 ran over 12:00 UTC: 21 pages), the readings on its two sides say
    # nothing about each other: all of them are thrown away and every page is read again on every side, once, in the same order. The checks below
    # see one whole set of readings, as in any other run; no page is excused.
    for again in (False, True):
        t0 = tick()
        for side, target in (('base', BASE), ('base2', BASE), ('head', HEAD)):
            point(target)
            restore()
            start()
            # One login for all sides: the same session, so the same nonces on every page.
            if sessions is None:
                sessions = {'admin': Session('admin', 'admin'), 'emp1': Session('emp1', 'emp1pass'),
                            'gdmgr': Session('gdmgr', 'gdmgr-pass'), 'gdreq': Session('gdreq', 'gdreq-pass'), 'acomar': Session('acomar', 'acomar-pass'), 'atrmgr': Session('atr_mgr', 'atr_mgr-pass'), 'cxhr': Session('cxhr', 'cxhr-pass')}
            pages[side] = render(side, sessions, ctx)
            stop()
            os.makedirs(os.path.join(S, 'golden-pages', side), exist_ok=True)
            for i, (html, _q, _st) in pages[side].items():
                open(os.path.join(S, 'golden-pages', side, '%02d.html' % i), 'w').write(html)
        if tick() == t0:
            break
        if not again:
            print('A nonce tick (00:00 / 12:00 UTC) passed while the pages were read: all of them are read again on every side')
    # A page that differs is fetched once more on both sides (a clock boundary between two sides is not a difference).
    differ = [i for i in pages['head'] if pages['base'][i][0] != pages['head'][i][0] and pages['base'][i][0] == pages['base2'][i][0]]
    if differ:
        for side, target in (('base', BASE), ('head', HEAD)):
            point(target)
            restore()
            start()
            again = render(side, sessions, ctx, set(differ))
            stop()
            for i in differ:
                pages[side + '_again'] = pages.get(side + '_again', {})
                pages[side + '_again'][i] = again[i]
    # An entry may name its user (3.31.142): then only that user's page is allowed to differ.
    allowed = {(p['url'], json.dumps(p.get('options') or {}, sort_keys=True), p.get('user', '*')) for p in EXPECTED.get('pages', [])}
    everywhere = {}
    for i, p in enumerate(CFG['pages']):
        name = '%s %s%s' % (p['user'], p['url'], (' with ' + ','.join(p['options'])) if p.get('options') else '')
        b, b2, h = pages['base'][i], pages['base2'][i], pages['head'][i]
        check('the page answers 200 on both sides: ' + name, b[2] == 200 and h[2] == 200 and 'critical error' not in h[0], (b[2], h[2]))
        if p.get('expect'):
            check('the page shows what it should (%s): %s' % (p['expect'], name), p['expect'] in h[0] and p['expect'] in b[0] and 'id="loginform"' not in h[0], len(h[0]))
        if b[0] != b2[0]:
            check('stable on the old code: ' + name, False, 'the old code gave two different pages: add a pattern to pages.json normalise')
            continue
        # expected.json "everywhere": an exact text the release adds to every page; taken out of the new page only, so any other difference still fails.
        for e in EXPECTED.get('everywhere', []):
            if e['text'] not in b[0] and h[0].count(e['text']) == 1:
                h = (h[0].replace(e['text'], ''),) + tuple(h[1:])
                everywhere[e['text']] = everywhere.get(e['text'], 0) + 1
                if i in differ:
                    pages['head_again'][i] = (pages['head_again'][i][0].replace(e['text'], '', 1),) + tuple(pages['head_again'][i][1:])
        same = b[0] == h[0] or (i in differ and pages['base_again'][i][0] == pages['head_again'][i][0])
        pk = (p['url'], json.dumps(p.get('options') or {}, sort_keys=True))
        if pk + ('*',) in allowed or pk + (p['user'],) in allowed:
            print('EXPECTED (expected.json) %s: %s' % ('the same' if same else 'changed', name))
            continue
        diff = '' if same else ''.join(list(difflib.unified_diff(b[0].splitlines(True), h[0].splitlines(True), n=1))[:30])
        check('the same page: ' + name, same and len(b[0]) > 500, diff or len(b[0]))
        check('...no more queries (%d → %d)' % (b[1], h[1]), 0 <= h[1] <= b[1], (b[1], h[1]))

    for e in EXPECTED.get('everywhere', []):
        check('the intended text is on the pages (%s)' % e['reason'], everywhere.get(e['text']), 'listed in expected.json but on no page of the new code alone')
    point(BASE)
    tb = actions(ctx)
    point(HEAD)
    th = actions(ctx)
    up = {}
    for side, target in (('base', BASE), ('head', HEAD)):
        point(target)
        restore()
        start()
        try:
            up[side] = uploads()
        finally:
            stop()
    check('the same correction photo uploads (real multipart posts)', up['base'] == up['head'], (up['base'], up['head']))
    ub = up['base']
    check('...the uploads really saved a photo and refused the others (else they prove nothing)',
          ub.get('nonce_found') and ub['valid_png']['back'].get('cx_sent') and ub['not_an_image']['back'].get('cx_error') == 'photo_file' and ub['too_big']['back'].get('cx_error') == 'photo_size'
          and [r['file'] for r in ub['rows'] if r['reason'] == 'photo attached'] == [ub['png_md5']] and [r['photo_name'] for r in ub['rows'] if r['reason'] == 'photo attached'] == ['visit.png'], ub)
    json.dump({k: v for k, v in th.items() if k.startswith(('org:', 'employees:'))}, open(os.path.join(S, 'golden-org-trace.json'), 'w'), indent=1)
    def first_difference(a, b):
        """Where two traces first differ, for the failure message: the first SQL statement that is not the same."""
        if isinstance(a, dict) and isinstance(b, dict) and isinstance(a.get('sql'), list) and isinstance(b.get('sql'), list):
            for i in range(max(len(a['sql']), len(b['sql']))):
                x, y = (a['sql'][i] if i < len(a['sql']) else None), (b['sql'][i] if i < len(b['sql']) else None)
                if x != y:
                    around = lambda q: [str(t)[:110] for t in q['sql'][max(0, i - 3):i + 4]]
                    return 'statement %d: old %s | new %s || OLD AROUND %s || NEW AROUND %s' % (i, json.dumps(x)[:200], json.dumps(y)[:200], json.dumps(around(a)), json.dumps(around(b)))
        ra, rb = (a.get('return') if isinstance(a, dict) else None), (b.get('return') if isinstance(b, dict) else None)
        if isinstance(ra, dict) and isinstance(rb, dict) and 'body' in ra and ra.get('body') != rb.get('body'):
            d = [l.rstrip()[:240] for l in difflib.unified_diff(ra['body'].splitlines(), rb['body'].splitlines(), n=0, lineterm='') if not l.startswith(('---', '+++', '@@'))]
            return 'page differs: ' + ' || '.join(d[:8])
        return (json.dumps(a)[:300], json.dumps(b)[:300])
    intended = EXPECTED.get('actions', {})
    def compared(k, side):
        """A trace without the statements expected.json "may_ask" allows in it: what a release asks on some days of the month only, so it cannot be listed as a change that is always there."""
        t = side.get(k)
        for m in EXPECTED.get('may_ask', []):
            if k.startswith(m['actions']) and isinstance(t, dict) and isinstance(t.get('sql'), list):
                kept = [x for x in t['sql'] if not re.fullmatch(m['sql'], str(x))]
                t = {**t, 'sql': kept, 'queries': len(kept)}
        return t
    for k in tb:
        if k in intended:
            want = intended[k]
            changed = tb[k] != th.get(k)
            check('the intended change is there: ' + k + ' (' + (want['reason'] if isinstance(want, dict) else want) + ')', changed, 'listed in expected.json but the same on both sides')
            if isinstance(want, dict) and 'return' in want:
                check('...and the new code returns what expected.json says', isinstance(th.get(k), dict) and th[k].get('return') == want['return'], (th.get(k) or {}).get('return') if isinstance(th.get(k), dict) else th.get(k))
            continue
        old, new = compared(k, tb), compared(k, th)
        check('the same action trace: ' + k, old == new, first_difference(old, new))
    check('...no action the old code had is missing', set(tb) == set(th), sorted(set(tb) ^ set(th)))
    check('...the actions really saved, notified and claimed the week (else they prove nothing)', tb.get('week_lock_notified') and tb.get('notifications') and tb.get('grid_insert', {}).get('ok'),
          (tb.get('week_lock_notified'), len(tb.get('notifications') or [])))
    org = {k[4:]: v for k, v in tb.items() if k.startswith('org:')}
    def ret(k):
        return (org.get(k) or {}).get('return')
    def to(k):
        r = ret(k)
        return r.get('to', '') if isinstance(r, dict) else ''
    check('...the org-writes trace really moved, scheduled, failed, imported, saved and archived (else it proves nothing)',
          bool(org) and 'org_notice=moved' in to('submit_move_now') and 'org_notice=scheduled' in to('submit_scheduled') and 'org_error=apply' in to('fault_move_commit')
          and ret('apply_due') == 4 and 'requests=' in to('submit_move_now') and bool(tb.get('org:_rows:notifications')) and 'org_notice=imported' in to('import_now') and 'department_saved=1' in to('dept_edit_ok') and 'team_saved=1' in to('team_new')
          and 'department_deleted=1' in to('dept_archive_empty') and 'department_error=has_teams' in to('dept_archive_with_teams') and 'team_error=save' in to('fault_team_commit')
          and any('ROLLBACK' in q for q in (org.get('fault_team_member_insert') or {}).get('sql', []))
          and ret('check_loop') == 'loop' and ret('set_supervisor') is True and ret('fault_set_only_commit') is False,
          {k: ret(k) for k in ('submit_move_now', 'apply_due', 'check_loop', 'set_supervisor', 'fault_set_only_commit')})
    emp = {k[10:]: v for k, v in tb.items() if k.startswith('employees:')}
    def eto(k):
        r = (emp.get(k) or {}).get('return')
        return r.get('to', '') if isinstance(r, dict) else ''
    check('...the employee-writes trace really added, updated, archived, revoked sessions, moved a supervisor and saved a picture (else it proves nothing)',
          bool(emp) and 'employee_notice=added' in eto('save_ok') and 'employee_notice=updated' in eto('update_nochange') and 'employee_notice=archived' in eto('archive_ok')
          and 'advance_left=' in eto('archive_advance') and 'employee_error=save' in eto('update_fault_employee_update') and 'employee_error=teams' in eto('update_fault_team_members_insert')
          and 'profile_updated=avatar' in eto('profile_avatar_ok') and 'profile_error=size' in eto('profile_upload_size')
          and any(r.get('revoked_reason') == 'employee_archived' for r in emp.get('_rows:devices', []))
          and any(r.get('action') == 'org_move' and 'waiting approval step(s) moved' in r.get('details', '') for r in emp.get('_rows:audit', [])) and bool(emp.get('_rows:notifications'))
          and any('ROLLBACK' in q for q in (emp.get('update_fault_periods_insert') or {}).get('sql', [])),
          {k: eto(k) for k in ('save_ok', 'update_nochange', 'archive_ok')})
    att = {k[11:]: v for k, v in tb.items() if k.startswith('attendance:')}
    def aret(k):
        return (att.get(k) or {}).get('return')
    json.dump({k: v for k, v in th.items() if k.startswith(('attendance:', 'signin:', 'records:', 'evidence:'))}, open(os.path.join(S, 'golden-att-trace.json'), 'w'), indent=1)
    check('...the attendance trace really read events, a superseded one hidden, locations, breaks and an overtime day (else it proves nothing)',
          bool(att) and set(aret('today_events_omar') or {}) == {'sign_in'} and set(aret('today_events_lina') or {}) == {'sign_in', 'sign_out'}
          and str((aret('today_events_mona') or {}).get('sign_in', {}).get('id')) == str(ctx['att_corrected'])
          and isinstance(aret('last_device_location_omar'), dict) and aret('last_device_location_lina') is None
          and len(aret('break_sessions_lina') or []) == 2 and (aret('break_open_omar') or {}).get('status') == 'Open' and aret('break_remaining_lina') == 0
          and all((aret('hours_overnight_' + w) or {}).get('shift_id') == 0 for w in ('sam', 'twin', 'nour')) and aret('attendance_day_overnight_open') == 'D-1' and aret('attendance_day_overnight_closed') == 'D0' and aret('attendance_day_overnight_none') == 'D0' and set(aret('today_events_overnight_open') or {}) == {'sign_in'} and (aret('overtime_summary_lina') or {}).get('sign_out') == 'T'
          and all(att.get('_rows:' + t) for t in ('time_logs', 'break_sessions')),
          {k: aret(k) for k in ('today_events_omar', 'last_device_location_omar', 'break_remaining_lina', 'attendance_day_overnight_open')})
    sg = {k[7:]: v for k, v in tb.items() if k.startswith('signin:')}
    def sto(k):
        r = (sg.get(k) or {}).get('return')
        return (r.get('to', '') if isinstance(r, dict) else '') or ''
    def sret(k):
        return (sg.get(k) or {}).get('return') or {}
    check('...the Sign In trace really signed in and out, refused, took a Face photo, checked the position, claimed keys, took breaks, failed each write and ran the break crons (else it proves nothing)',
          bool(sg) and 'time_success' in sto('in_ok') and 'time_success' in sto('out_ok') and 'already%20signed%20in' in sto('in_again') and 'time_success' in sto('face_ok_photo')
          and 'outside%20your%20assigned' in sto('loc_outside') and 'time_success' in sto('loc_inside_in') and 'Unable%20to%20record' in sto('fault_insert')
          and 'already%20signed%20in' in sto('fault_first_row') and 'time_success' in sto('fault_lock_busy')
          and sret('idem_replay').get('details', {}).get('event_id') == sret('idem_first').get('details', {}).get('event_id') and sret('idem_conflict').get('code') == 'idempotency_conflict'
          and sret('idem_claim_broken').get('code') == 'in_progress' and sret('idem_save_failed_released').get('code') == 'save_failed' and sret('idem_retry_after_release').get('ok') is True
          and 'break_success' in sto('break_1_start') and 'break_success' in sto('break_1_resume') and 'break_error' in sto('break_3_none_left') and 'break_error' in sto('fault_break_insert')
          and len(sg.get('crons_after_break_1') or []) == 2 and any(r.get('photo_key') for r in sg.get('_rows:time_logs', []))
          and any(r.get('title') == 'Break Time Ended' for r in sg.get('_rows:notifications', [])) and any(r.get('title') == 'Extended Break Alert' for r in sg.get('_rows:notifications', []))
          and any(r.get('action') == 'time_sign_in' for r in sg.get('_rows:audit', [])) and any(r.get('action') == 'time_sign_in_failed' for r in sg.get('_rows:audit', []))
          and bool(sg.get('_rows:break_sessions')) and bool(sg.get('_rows:idempotency'))
          and (any('GET_LOCK' in q for q in sg['in_ok']['sql']) == any('RELEASE_LOCK' in q for q in sg['in_ok']['sql'])) and all(any('GET_LOCK' in q for q in sg[k]['sql']) == any('GET_LOCK' in q for q in sg['in_ok']['sql']) for k in ('fault_lock_busy', 'fault_lock_null', 'out_ok')),
          {k: sto(k)[-70:] for k in ('in_ok', 'face_ok_photo', 'loc_outside', 'fault_insert', 'break_1_start')})
    rc = {k[8:]: v for k, v in tb.items() if k.startswith('records:')}
    def rto(k):
        r = (rc.get(k) or {}).get('return')
        return (r.get('to', '') if isinstance(r, dict) else '') or ''
    def rret(k):
        return (rc.get(k) or {}).get('return') or {}
    audit_actions = [r.get('action') for r in rc.get('_rows:audit', [])]
    check('...the records trace really ran the tick, recorded and refused automatic events, saved / toggled / deleted rules, signed out in bulk with a break, added / edited / refused manual records and reset a day (else it proves nothing)',
          bool(rc) and 'auto_sign_in' in audit_actions and 'auto_sign_out' in audit_actions and 'auto_sign_out_bulk' in audit_actions and 'break_auto_closed' in audit_actions
          and 'auto_sign_in_failed' in audit_actions and 'auto_attendance_rule_create' in audit_actions and 'auto_attendance_rule_update' in audit_actions
          and 'auto_attendance_rule_toggle' in audit_actions and 'auto_attendance_rule_delete' in audit_actions
          and 'time_manual_add' in audit_actions and 'time_manual_edit' in audit_actions and 'time_manual_add_failed' in audit_actions and 'time_manual_edit_failed' in audit_actions and 'time_reset' in audit_actions
          and rret('event_in_ok').get('ok') is True and rret('event_in_again').get('reason') == 'already_signed_in' and rret('event_out_before_in').get('reason') == 'sign_in_after_target'
          and rret('event_fault_insert').get('reason') == 'db_error' and rret('event_fault_first_row').get('reason') == 'already_signed_in' and rret('event_attendance_disabled').get('reason') == 'attendance_disabled'
          and 'saved=1' in rto('rule_save_create') and 'saved=1' in rto('rule_save_update_deleted_id') and 'bulk_sign_out=' in rto('bulk_ok') and 'bulk_failed=0' in rto('bulk_ok') and 'bulk_sign_out=0' in rto('bulk_again')
          and rc.get('crons_after_bulk') == [] and len(rc.get('crons_before_bulk') or []) == 2
          and 'time_notice=saved' in rto('man_add_in') and 'time_error=duplicate' in rto('man_add_in_duplicate') and 'time_error=order' in rto('man_add_out_before_in') and 'time_error=scope' in rto('man_mgr_other_department')
          and 'time_error=save' in rto('man_fault_insert') and 'time_error=not_found' in rto('man_edit_not_found') and 'break_reset=2' in rto('reset_with_breaks') and 'time_error=scope' in rto('reset_scope')
          and any(r.get('enabled') == '0' for r in rc.get('rules_after_ticks', [])) and any(r.get('enabled') == '1' for r in rc.get('rules_after_ticks', []))
          and all(sum('GET_LOCK' in q for q in rc[k]['sql']) == sum('RELEASE_LOCK' in q for q in rc[k]['sql']) for k in ('tick_1', 'bulk_ok', 'event_in_ok')),
          {k: rto(k)[-60:] for k in ('rule_save_create', 'bulk_ok', 'man_add_in', 'reset_with_breaks')})
    ev = {k[9:]: v for k, v in tb.items() if k.startswith('evidence:')}
    def evr(k):
        return (ev.get(k) or {}).get('return') or {}
    def evj(k):
        return (evr(k).get('json') or {}).get('data') or {}
    ev_audit = [r.get('action') for r in ev.get('_rows:audit', [])]
    def evsql(k):
        return ' '.join((ev.get(k) or {}).get('sql', []))
    csv_admin = (tb.get('timecsv:csv_admin') or {}).get('return') or ''
    csv_mgr = (tb.get('timecsv_mgr:csv_manager') or {}).get('return') or ''
    def holds(fn):
        try:
            return bool(fn())
        except Exception:
            return False
    ev_conditions = [
        ('bool(ev)', lambda: bool(ev)),
        ("'signin_refused' in ev_audit", lambda: 'signin_refused' in ev_audit),
        ("'face_check_failed' in ev_audit", lambda: 'face_check_failed' in ev_audit),
        ("'signin_not_reached' in ev_audit", lambda: 'signin_not_reached' in ev_audit),
        ("ev_audit.count('face_photo_viewed') >= 1", lambda: ev_audit.count('face_photo_viewed') >= 1),
        ("any(r.get('title') == 'Sign In refused several times' for r in ev.get(", lambda: any(r.get('title') == 'Sign In refused several times' for r in ev.get('_rows:notifications', []))),
        ("ev['keep_refused']['return'] > 0", lambda: ev['keep_refused']['return'] > 0),
        ("ev['keep_off']['return'] == 0", lambda: ev['keep_off']['return'] == 0),
        ("ev['keep_no_employee']['return'] == 0", lambda: ev['keep_no_employee']['return'] == 0),
        ("ev['keep_insert_fault']['return'] == 0", lambda: ev['keep_insert_fault']['return'] == 0),
        ("ev['keep_face_ok']['return'] > 0", lambda: ev['keep_face_ok']['return'] > 0),
        ("ev['alert_first']['return'] > 0", lambda: ev['alert_first']['return'] > 0),
        ("any('ews_notifications' in q for q in ev['alert_second_tells_the_manag", lambda: any('ews_notifications' in q for q in ev['alert_second_tells_the_manager']['sql'])),
        ("not any('ews_notifications' in q for q in ev['alert_third_is_quiet']['", lambda: not any('ews_notifications' in q for q in ev['alert_third_is_quiet']['sql'])),
        ("any('ews_notifications' in q for q in ev['alert_no_manager_tells_the_a", lambda: any('ews_notifications' in q for q in ev['alert_no_manager_tells_the_administrators']['sql'])),
        ("evj('offline_kept').get('kept') is True", lambda: evj('offline_kept').get('kept') is True),
        ("evj('offline_kept_not_sure_sign_out').get('kept') is True", lambda: evj('offline_kept_not_sure_sign_out').get('kept') is True),
        ("[evj(k).get('reason') for k in ('offline_off', 'offline_other_account'", lambda: [evj(k).get('reason') for k in ('offline_off', 'offline_other_account', 'offline_no_employee', 'offline_old', 'offline_reached_by_a_record', 'offline_reached_by_an_attempt', 'offline_limit')] == ['off', 'account', 'employee', 'old', 'reached', 'reached', 'limit']),
        ("evj('offline_logged_out').get('reason') == 'login'", lambda: evj('offline_logged_out').get('reason') == 'login'),
        ("evj('offline_bad_type').get('reason') == 'type'", lambda: evj('offline_bad_type').get('reason') == 'type'),
        ("evr('offline_bad_nonce').get('exit') == 'die'", lambda: evr('offline_bad_nonce').get('exit') == 'die'),
        ("evj('offline_insert_fault').get('kept') is False", lambda: evj('offline_insert_fault').get('kept') is False),
        ("evr('serve_logged_out').get('exit') == 'redirect'", lambda: evr('serve_logged_out').get('exit') == 'redirect'),
        ("evr('serve_bad_nonce').get('exit') == 'die'", lambda: evr('serve_bad_nonce').get('exit') == 'die'),
        ("evr('serve_admin_attempt').get('exit') == 'none'", lambda: evr('serve_admin_attempt').get('exit') == 'none'),
        ("evr('serve_admin_log_full').get('exit') == 'none'", lambda: evr('serve_admin_log_full').get('exit') == 'none'),
        ("evr('serve_plain_user').get('exit') == 'die'", lambda: evr('serve_plain_user').get('exit') == 'die'),
        ("evr('serve_unknown_kind').get('exit') == 'die'", lambda: evr('serve_unknown_kind').get('exit') == 'die'),
        ("evr('serve_bad_key').get('exit') == 'die'", lambda: evr('serve_bad_key').get('exit') == 'die'),
        ("evr('serve_missing_file').get('exit') == 'die'", lambda: evr('serve_missing_file').get('exit') == 'die'),
        ("any('face_photo_viewed' in q for q in ev['serve_admin_log_full']['sql'", lambda: any('face_photo_viewed' in q for q in ev['serve_admin_log_full']['sql'])),
        ("not any('face_photo_viewed' in q for q in ev['serve_admin_log_thumbnai", lambda: not any('face_photo_viewed' in q for q in ev['serve_admin_log_thumbnail']['sql'])),
        ("len(ev['files_after_cleanup']) < len(ev['files_before_cleanup'])", lambda: len(ev['files_after_cleanup']) < len(ev['files_before_cleanup'])),
        ("any(q.startswith('DELETE FROM') and 'signin_attempts' in q for q in ev", lambda: any(q.startswith('DELETE FROM') and 'signin_attempts' in q for q in ev['cleanup']['sql'])),
        ("not any('signin_attempts' in q for q in ev['cleanup_no_attempts_table'", lambda: not any('signin_attempts' in q for q in ev['cleanup_no_attempts_table']['sql'] if not q.startswith('SHOW TABLES'))),
        ("len(ev['cleanup_no_attempts_table']['sql']) == 1", lambda: len(ev['cleanup_no_attempts_table']['sql']) == 1),
        ("len((ev['timeline_admin_today'].get('return') or {}).get('items', []))", lambda: len((ev['timeline_admin_today'].get('return') or {}).get('items', [])) >= 2),
        ("ev['timeline_manager_other_department']['return'] is None", lambda: ev['timeline_manager_other_department']['return'] is None),
        ("ev['timeline_bad_date']['return'] is None", lambda: ev['timeline_bad_date']['return'] is None),
        ("'UNION ALL' in evsql('report_admin_both')", lambda: 'UNION ALL' in evsql('report_admin_both')),
        ("'UNION ALL' not in evsql('report_admin_recorded')", lambda: 'UNION ALL' not in evsql('report_admin_recorded')),
        ("'signin_attempts' not in evsql('report_attempts_off')", lambda: 'signin_attempts' not in evsql('report_attempts_off')),
        ("'1=0' in evsql('report_manager_without_department')", lambda: '1=0' in evsql('report_manager_without_department')),
        ("evr('report_admin_both').get('len', 0) > 2000", lambda: evr('report_admin_both').get('len', 0) > 2000),
        ("evr('report_plain_user').get('exit') == 'die'", lambda: evr('report_plain_user').get('exit') == 'die'),
        ("evr('auto_page_no_capability').get('exit') == 'die'", lambda: evr('auto_page_no_capability').get('exit') == 'die'),
        ("evr('auto_page_edit').get('len', 0) > 1000", lambda: evr('auto_page_edit').get('len', 0) > 1000),
        ("all(evr(k).get('exit') == 'die' for k in ('csv_invalid_range', 'csv_re", lambda: all(evr(k).get('exit') == 'die' for k in ('csv_invalid_range', 'csv_reversed_range', 'csv_bad_nonce', 'csv_no_capability'))),
        ("csv_admin.startswith('\\ufeffDate,Weekday,Employee')", lambda: csv_admin.startswith('\ufeffDate,Weekday,Employee')),
        ("csv_admin.count('\\n') >= 4", lambda: csv_admin.count('\n') >= 4),
        ("csv_mgr.startswith('\\ufeffDate,Weekday,Employee')", lambda: csv_mgr.startswith('\ufeffDate,Weekday,Employee')),
    ]
    ev_false = [label for label, fn in ev_conditions if not holds(fn)]
    check('...the evidence trace really kept refused, failed and unsent attempts, told the managers, answered every offline report, served and refused photos, cleaned up, drew the timeline and the report page and exported the CSV (else it proves nothing)',
          not ev_false, [ev_false, 'csv_admin=' + repr(csv_admin[:260]), 'csv_mgr=' + repr(csv_mgr[:120])])
    cx = {k[18:]: v for k, v in tb.items() if k.startswith('corrections_reads:')}
    def cxr(k):
        return (cx.get(k) or {}).get('return')
    cx_csv = ((tb.get('cxcsv:csv_corrections') or {}).get('return')) or ''
    cx_conditions = [
        ('bool(cx)', lambda: bool(cx)),
        ('mgr may decide a pending request', lambda: cxr('can_decide_pending_mgr') is True),
        ('the owner may not', lambda: cxr('can_decide_pending_owner') is False),
        ('HR decides a pending_hr one', lambda: cxr('can_decide_pending_hr_hr') is True),
        ('mgr sees the other department\'s request? no', lambda: cxr('can_decide_other_dept_mgr') is False),
        ('modes', lambda: cxr('workflow_mode_levels') == 'LEVEL_1' and cxr('workflow_mode_none') in ('', 'NONE')),
        ('levels: the approver decides', lambda: cxr('can_decide_levels_gdmgr') is True),
        ('to decide without a workflow (mgr)', lambda: len(cxr('to_decide_none_mgr')) >= 1),
        ('to decide with levels (the approver)', lambda: len(cxr('to_decide_levels_gdmgr')) == 1),
        ('to decide (HR)', lambda: len(cxr('to_decide_none_hr')) >= 1),
        ('a superseded Sign In is skipped', lambda: cxr('day_lina_4_superseded')['in'] is not None and cxr('day_lina_4_superseded')['out'] is not None),
        ('recent days', lambda: len(cxr('recent_days_r13')) >= 1 and cxr('recent_days_none') == []),
        ('evidence', lambda: 'events' in cxr('evidence_pending') and 'month_count' in cxr('evidence_pending')),
        ('my requests', lambda: len(cxr('my_requests_r13')) >= 2 and len(cxr('my_requests_limit1')) == 1),
        ('hub rows', lambda: len(cxr('hub_rows')) >= 1),
        ('the app page', lambda: cxr('app_page_employee')['len'] > 1000 and len(str(cxr('app_page_off')['body'])) < 300),
        ('the admin list and report', lambda: cxr('admin_list')['len'] > 1000 and cxr('admin_report')['len'] > 1000 and cxr('admin_settings')['len'] > 1000),
        ('the admin refusals', lambda: cxr('admin_plain_user')['exit'] == 'die' and cxr('admin_manager')['exit'] == 'die'),
        ('the photo', lambda: cxr('photo_admin')['exit'] == 'none' and cxr('photo_plain')['exit'] == 'die' and cxr('photo_logged_out')['exit'] == 'redirect' and cxr('photo_unknown')['exit'] == 'die'),
        ('the export file', lambda: cx_csv.startswith('\ufeffEmployee,Department,Day') and cx_csv.count('\n') >= 3),
    ]
    cx_false = [label for label, fn in cx_conditions if not holds(fn)]
    check('...the corrections reads trace really read days, requests, who may decide, the lists, the pages and the export (else it proves nothing)', not cx_false, [cx_false, 'modes=' + repr((cxr('workflow_mode_none'), cxr('workflow_mode_levels'))), 'page_employee=' + repr((cxr('app_page_employee') or {}).get('len')), 'page_off=' + repr(str((cxr('app_page_off') or {}).get('body'))[:300]), 'csv_lines=' + str(cx_csv.count(chr(10)))])
    cq = {k[21:]: v for k, v in tb.items() if k.startswith('corrections_requests:')}
    def cqr(k):
        return (cq.get(k) or {}).get('return')
    def cqe(k):
        r = cqr(k)
        return r.get('error') if isinstance(r, dict) else None
    def cqs(k):
        r = cqr(k)
        return r.get('status') if isinstance(r, dict) else None
    def cqto(k):
        r = cqr(k)
        return r.get('to', '') if isinstance(r, dict) else ''
    def cqsql(k):
        return (cq.get(k) or {}).get('sql') or []
    cq_audit = [r.get('action') for r in cq.get('_rows:audit', [])]
    cq_codes = {'type_unknown': 'type', 'date_bad': 'date', 'future': 'future', 'deadline': 'deadline', 'pending': 'pending', 'reason': 'reason', 'photo_required': 'photo',
                'time_missing': 'time', 'time_bad': 'time', 'time_target': 'time', 'no_in': 'no_in', 'has_out': 'has_out', 'has_in': 'has_in', 'has_events': 'has_events',
                'no_event': 'no_event', 'same': 'same', 'order': 'order', 'future_time': 'future_time'}
    cq_conditions = [('bool(cq)', lambda: bool(cq))]
    cq_conditions += [('refused: ' + k, (lambda k=k, want=want: cqe('create_refused_' + k) == want)) for k, want in cq_codes.items()]
    cq_conditions += [
        ('before the start, no employee, off, a kind switched off', lambda: [cqe(k) for k in ('create_before_start', 'create_no_employee', 'create_feature_off', 'create_type_switched_off')] == ['before_start', 'employee', 'disabled', 'type']),
        ('a fake upload and an upload error are refused; no file is no photo', lambda: [cqe(k) for k in ('create_fake_upload', 'create_upload_error', 'create_no_file_entry')] == ['photo_file', 'photo_file', 'photo']),
        ('no workflow set: pending, the managers told, the photo of a Sign Out ignored', lambda: cqs('create_none_set_photo_off') == 'pending' and cqs('create_none_set_as_manager') == 'pending' and cqe('create_none_set_pending_again') == 'pending'
            and any(r.get('type') == 'correction' for r in cq.get('_rows:notifications', [])) and any('ews_notifications' in q for q in cqsql('create_none_set_photo_off'))),
        ('no workflow set: the INSERT fault is save', lambda: cqe('fault_none_set_insert') == 'save'),
        ('NONE: approved at once, pending_hr for an earlier Sign In, a whole day approved', lambda: cqs('create_mode_none_out') == 'approved' and cqs('create_mode_none_time_earlier') == 'pending_hr' and cqs('create_mode_none_day') == 'approved'),
        ('NONE: the finalize BEGIN fails: status save without error (CX-z)', lambda: cqs('fault_mode_none_first_begin') == 'save' and cqe('fault_mode_none_first_begin') is None),
        ('NONE: the engine INSERT fault is approval; the second event rolls back', lambda: cqe('fault_mode_none_start_insert') == 'approval' and cqs('fault_mode_none_second_event') == 'save' and any(q.startswith('ROLLBACK') for q in cqsql('fault_mode_none_second_event'))),
        ('LEVEL_1: pending, the approver told; the engine faults are approval', lambda: cqs('create_level1_out') == 'pending' and cqs('create_level1_in') == 'pending' and cqe('fault_level1_request_insert') == 'approval'
            and any(q.startswith('INSERT INTO') and 'ews_notifications' in q for q in cqsql('create_level1_out'))),
        ('HR: applied at once; refused; every fault is an error and the row goes', lambda: cqs('create_hr_day') == 'approved' and cqs('create_hr_old_day') == 'approved' and cqe('create_hr_refused_time') == 'time' and cqe('create_hr_refused_reason') == 'reason'
            and all(cqe(k) for k in ('fault_hr_insert', 'fault_hr_begin', 'fault_hr_second_event', 'fault_hr_approved_update', 'fault_hr_commit'))
            and any(q.startswith('DELETE FROM') and 'attendance_corrections' in q for q in cqsql('fault_hr_second_event'))),
        ('the app form: sent, refused, bad nonce, logged out, no employee', lambda: 'cx_sent=' in cqto('form_request_sent') and 'cx_error=deadline' in cqto('form_request_refused') and cqr('form_request_bad_nonce')['exit'] == 'die'
            and cqr('form_request_logged_out')['exit'] == 'die' and 'cx_error=employee' in cqto('form_request_no_employee')),
        ('the direct form: done, no employee, refused, not HR', lambda: 'cx_done=direct' in cqto('form_direct_ok') and 'cx_error=employee' in cqto('form_direct_no_employee') and 'cx_error=time' in cqto('form_direct_refused') and cqr('form_direct_not_hr')['exit'] == 'die'),
        ('the API: 201, VALIDATION_FAILED, not linked, off', lambda: cqr('api_created')['status'] == 201 and cqr('api_refused')['body']['error']['details']['reason'] == 'deadline' and cqr('api_not_linked')['body']['success'] is False and cqr('api_off')['body']['error']['details']['reason'] == 'disabled'),
        ('withdraw: every state', lambda: [cqr(k) for k in ('withdraw_ok', 'withdraw_again', 'withdraw_other_employee', 'withdraw_approved', 'withdraw_rejected', 'withdraw_unknown', 'withdraw_pending_hr', 'withdraw_level1_open')] == [True, 'done', 'done', 'done', 'done', 'done', True, True]),
        ('withdraw: every fault, rolled back', lambda: [cqr(k) for k in ('fault_withdraw_begin', 'fault_withdraw_update', 'fault_withdraw_update_zero', 'fault_withdraw_commit', 'fault_withdraw_engine')] == ['save', 'save', 'done', 'save', 'save']
            and all(any(q.startswith('ROLLBACK') for q in cqsql(k)) for k in ('fault_withdraw_update', 'fault_withdraw_update_zero', 'fault_withdraw_commit', 'fault_withdraw_engine'))),
        ('withdraw: the open approval request is cancelled first', lambda: any(r.get('status') == 'CANCELLED' for r in cq.get('_rows:approval_requests', []))),
        ('the audits', lambda: all(a in cq_audit for a in ('correction_request', 'correction_direct', 'correction_withdrawn'))),
        ('approved rows wrote correction events', lambda: any(r.get('source') == 'correction' and r.get('correction_id') for r in cq.get('_rows:time_logs', []))),
        ('the reminder: off, before the time, feature off, then once', lambda: [cqr(k) for k in ('tick_reminder_off', 'tick_before_the_time', 'tick_feature_off')] == [False, False, False] and cqr('tick_first') == 'D0'
            and any('ews_notifications' in q for q in cqsql('tick_first')) and not any('ews_notifications' in q for q in cqsql('tick_second')) and cqr('remind_today') >= 1),
    ]
    cq_false = [label for label, fn in cq_conditions if not holds(fn)]
    check('...the corrections requests trace really refused, sent, approved, applied for HR, failed, withdrew and reminded (else it proves nothing)', not cq_false,
          [cq_false] + ['%s=%s' % (k, json.dumps(cqr(k))[:(600 if k == 'diag_none_day' else 200)]) for k in ('diag_none_day', 'create_mode_none_out', 'create_mode_none_time_earlier', 'create_mode_none_day', 'fault_mode_none_first_begin', 'fault_mode_none_start_insert', 'fault_mode_none_second_event', 'create_level1_out',
                                                     'create_hr_day', 'api_created', 'api_refused', 'api_not_linked', 'api_off', 'form_request_sent', 'form_request_refused', 'form_request_bad_nonce', 'form_request_logged_out', 'form_request_no_employee', 'withdraw_ok', 'tick_first', 'remind_today')])
    ib, ih = inventory(BASE), inventory(HEAD)
    from collections import Counter
    removed, added = Counter(ib) - Counter(ih), Counter(ih) - Counter(ib)
    check('no hook, admin-post action, shortcode or REST route removed (%d)' % len(ih), not removed, sorted(removed)[:20])
    extra = sorted(set(added) - set(EXPECTED.get('hooks_added', [])))
    check('...and none added that expected.json does not name', not extra, extra[:20])
finally:
    stop()
    point(ORIGINAL)
    try:
        os.unlink(os.path.join(MU, 'ews-golden-q.php'))
    except OSError:
        pass
    if '--keep' not in sys.argv and os.path.exists(SNAP):
        restore()

for f in FAILED:
    print('FAILED CHECK: ' + f)
print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
