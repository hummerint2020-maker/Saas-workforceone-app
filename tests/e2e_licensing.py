"""Behaviour tests for licensing, phase 4 (3.31.197, docs/tasks/licensing-observe.md): check in with HQ, observe only.

Pins: without WFO_HQ_URL nothing at all (no option, no event, no request, no menu); with it (a fake HQ in a mu-plugin) the event is
scheduled, one check POSTs the key only in the Authorization header with the body HQ validates, a good licence is verified and kept,
every refusal is recorded in its own words and never replaces the last good licence, a first HQ failure schedules one retry, HQ saying
"blocked" changes nothing on the site, and taking WFO_HQ_URL out removes the event and keeps the state.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_licensing.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Never run against a real site.
"""
import atexit, base64, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, results, wp, HERE  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
KEY = base64.urlsafe_b64encode(b'\x11' * 32).decode().rstrip('=')
php("foreach(['ews_e2e_hq','ews_e2e_hq_log','ews_e2e_hq_queue','ews_license_state'] as $o) delete_option($o); wp_unschedule_hook('ews_license_tick');")
php("$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); copy('%s',$d.'/ews-e2e-licensing-mu.php');" % os.path.join(HERE, 'e2e_licensing_mu.php'))
atexit.register(lambda: php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-licensing-mu.php'); delete_option('ews_e2e_hq'); wp_unschedule_hook('ews_license_tick');"))


def js(code):
    out = php(code).splitlines()
    return json.loads(out[-1]) if out else None


def state():
    return js("echo wp_json_encode(get_option('ews_license_state',null));")


def log():
    return js("echo wp_json_encode(get_option('ews_e2e_hq_log',[]));") or []


def queue(*items):
    php("update_option('ews_e2e_hq_queue',json_decode(base64_decode('%s'),true),false); update_option('ews_e2e_hq_log',[],false);"
        % base64.b64encode(json.dumps(list(items)).encode()).decode())


def tick(args='[]'):
    php("do_action_ref_array('ews_license_tick',%s);" % args)


def scheduled(args='[]'):
    return js("echo wp_json_encode((bool)wp_next_scheduled('ews_license_tick',%s));" % args)


adm = Session('admin', 'admin')
emp = Session('emp1', 'emp1pass')

# ------------------------------------------------------------------ off: nothing at all
st, home, _ = adm.req('/wp-admin/admin.php?page=ews31')
emp.req('/app/')
wp('cron', 'event', 'run', '--due-now')
check('off: the admin home loads', st == 200, st)
check('...no licensing option written', state() is None)
check('...no event scheduled', scheduled() is False)
check('...no request to HQ', log() == [])
check('...no Subscription menu item', 'ews31-subscription' not in home)

# ------------------------------------------------------------------ on: the check
php("update_option('ews_e2e_hq',1,false);")
adm.req('/wp-admin/admin.php?page=ews31')
check('on: the 12-hour event is scheduled by the next request', scheduled() is True)
event = js("$e=wp_get_scheduled_event('ews_license_tick'); echo wp_json_encode([$e?$e->schedule:null,$e?$e->timestamp-time():null]);")
check('...twice daily, the first run within the hour (+1 minute)', event[0] == 'twicedaily' and 0 <= event[1] <= 3700, event)

queue({'sign': {'mode': 'full', 'status': 'trial', 'next_mode': 'limited', 'next_at': 1900000000, 'period_end': '2027-01-31'}})
tick()
lg, s = log(), state()
req = lg[0] if lg else {}
body = json.loads(req.get('body') or '{}')
home_host = js("echo wp_json_encode(strtolower(parse_url(get_option('home'),PHP_URL_HOST)));")
check('one check: one POST to HQ\'s endpoint', len(lg) == 1 and req.get('method') == 'POST' and req.get('url') == 'https://hq.e2e.test/wp-json/wfo-hq/v1/license/check', lg)
check('...the key only in the Authorization header', req.get('headers', {}).get('Authorization') == 'Bearer ' + KEY and KEY not in req.get('body', '') and KEY not in req.get('url', ''))
check('...HTTPS verified, no redirect followed', req.get('sslverify') is True and req.get('redirection') == 0, (req.get('sslverify'), req.get('redirection')))
active = js("echo wp_json_encode((int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_employees WHERE active=1\"));")
check('...the body HQ validates: this site, a fresh nonce, the counts, mode applied none',
      body.get('site') == home_host and len(body.get('nonce', '')) == 22 and body.get('mode_applied') == 'none' and body.get('employees') == active
      and body.get('daily_workers') == 0 and body.get('plugin_version') == js("echo wp_json_encode(EWS_VERSION);") and body.get('php', '').count('.') == 2, body)
check('...a good licence verified and kept', s and s.get('result') == 'ok' and s.get('payload', {}).get('mode') == 'full' and s.get('payload', {}).get('next_mode') == 'limited', s)
check('...the licence key stored nowhere', KEY not in php("echo wp_json_encode(get_option('ews_license_state'));") and not js(
    "echo wp_json_encode((int)$wpdb->get_var($wpdb->prepare(\"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s AND option_name NOT LIKE 'ews\\\\_e2e%%'\",'%THEKEY%')));".replace('THEKEY', KEY)))
good_at = s.get('ok_at') if s else None

# ------------------------------------------------------------------ the Subscription page and "Ask HQ now"
SUB = '/wp-admin/admin.php?page=ews31-subscription'


def refresh_nonce(sess):
    st, page, _ = sess.req(SUB)
    m = re.search(r'name="_wpnonce" value="([^"]+)"', page)
    return m.group(1) if m else None


st, page, _ = adm.req(SUB)
check('page: the admin sees Subscription with the licence HQ sent', st == 200 and 'wfo-sub-chip is-ok' in page and 'Full' in page and 'Trial' in page, st)
check('...the period end HQ sends as a day, shown as that day', 'January 31, 2027' in page)
check('...the "nothing is enforced" band, the limits and the last check', 'nothing is enforced' in page and 'wfo-sub-table' in page and 'Last check' in page)
check('...the menu item and the Settings tab', 'page=ews31-subscription' in adm.req('/wp-admin/admin.php?page=ews31-features')[1])
check('...the key is not on the page, only its first characters', KEY not in page and KEY[:8] in page)
st, page, _ = emp.req(SUB)
# WordPress refuses a page the user may not open with 403, newer versions with 404.
check('...an employee is refused the page', st in (403, 404) and 'wfo-sub' not in page, st)
st, _, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_license_refresh', '_wpnonce': 'x'})
check('...and the button', st == 403, st)
queue({'sign': {}})
st, _, _ = adm.req('/wp-admin/admin-post.php', {'action': 'ews_license_refresh', '_wpnonce': 'wrong'})
check('button: a wrong nonce is refused and HQ is not asked', st == 403 and log() == [], st)
n = refresh_nonce(adm)
st, q, _ = adm.post('ews_license_refresh', _wpnonce=n)
check('...a press within a minute of the last check waits, HQ not asked', st == 302 and q.get('license_done') == 'wait' and log() == [], (st, q))
check('...the page says so', 'Try again in a minute' in adm.req(SUB + '&license_done=wait')[1])
php("$s=get_option('ews_license_state'); $s['attempt_at']-=120; update_option('ews_license_state',$s,false);")
st, q, _ = adm.post('ews_license_refresh', _wpnonce=refresh_nonce(adm))
check('...a press after a minute: one request to HQ, back on the page with the result', st == 302 and q.get('license_done') == 'ok' and len(log()) == 1
      and (state() or {}).get('trigger') == 'button' and 'page=ews31-subscription' in adm.last_location, (st, q, len(log())))
st, q, _ = adm.post('ews_license_refresh', _wpnonce=refresh_nonce(adm))
check('...a second press right away waits', q.get('license_done') == 'wait' and len(log()) == 1, q)
good_at = (state() or {}).get('ok_at')

# ------------------------------------------------------------------ every refusal, in its own words; the last good licence stays
cases = [
    ('401', {'status': 401, 'body': '{"code":"unauthorized","message":"Unauthorized.","data":{"status":401}}'}, 'unauthorized'),
    ('403 another site', {'status': 403, 'body': '{"code":"site_mismatch","message":"x","data":{"status":403}}'}, 'site_mismatch'),
    ('400', {'status': 400, 'body': '{"code":"request_invalid","message":"Missing or invalid field: wp","data":{"status":400}}'}, 'rejected'),
    ('429', {'status': 429, 'headers': {'retry-after': '600'}, 'body': '{"code":"rate_limited"}'}, 'rate_limited'),
    ('302', {'status': 302, 'headers': {'location': 'https://elsewhere.test/'}}, 'redirect'),
    ('a changed character', {'sign': {'tamper': True}}, 'unverified'),
    ('a licence for another site', {'sign': {'site': 'other.example.com'}}, 'unverified'),
    ('another nonce', {'sign': {'nonce': 'AAAAAAAAAAAAAAAAAAAAAA'}}, 'unverified'),
    ('an expired licence', {'sign': {'exp_offset': -1}}, 'unverified'),
    ('an unknown signing key', {'sign': {'kid': 'nope'}}, 'unverified'),
]
for name, answer, result in cases:
    queue(answer)
    tick()
    s = state() or {}
    check('%s: recorded as %s, the last good licence kept' % (name, result),
          s.get('result') == result and s.get('payload', {}).get('mode') == 'full' and s.get('ok_at') == good_at, {k: s.get(k) for k in ('result', 'reason', 'hq_code', 'http')})
check('...HQ\'s own message is never stored', 'Missing or invalid' not in php("echo wp_json_encode(get_option('ews_license_state'));"))

# ------------------------------------------------------------------ a first HQ failure: one retry
php("delete_option('ews_license_state'); wp_unschedule_hook('ews_license_tick');")
adm.req('/wp-admin/admin.php?page=ews31')
queue({'error': True})
tick()
s = state() or {}
check('network failure: recorded, one retry scheduled', s.get('result') == 'network' and s.get('reason') == 'http_request_failed' and scheduled("['retry']") is True, s)
queue({'status': 503, 'headers': {'retry-after': '300'}, 'body': '{"code":"unavailable"}'})
tick("['retry']")
s = state() or {}
check('...the retry fails too: two failures, no second retry queued by it', s.get('result') == 'unavailable' and s.get('failures') == 2 and s.get('trigger') == 'retry', s)

# ------------------------------------------------------------------ HQ says blocked: nothing changes
queue({'sign': {'mode': 'blocked', 'status': 'suspended', 'limits': {'max_employees': 0, 'max_daily_workers': 0}, 'features': {'breaks': False, 'tasks': True}}})
tick()
check('HQ says blocked: kept as reported', (state() or {}).get('payload', {}).get('mode') == 'blocked')
st, page, _ = adm.req(SUB)
check('...the page shows it, the limit above the plan and the feature that differs, as not enforced',
      st == 200 and 'Blocked' in page and 'Suspended' in page and 'Above the plan (not enforced yet)' in page and 'Differs (not enforced yet)' in page, st)
st, app, _ = emp.req('/app/')
check('...the employee app works as before', st == 200 and 'ews_view' in app and 'blocked' not in app.lower(), st)
st, emps, _ = adm.req('/wp-admin/admin.php?page=ews31-employees')
check('...the admin pages work as before', st == 200 and 'ews31-employees' in emps, st)
readers = js(
    "$hits=[]; foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(WP_PLUGIN_DIR.'/workforce-one',FilesystemIterator::SKIP_DOTS)) as $f){ if(substr($f,-4)!=='.php')continue;"
    " $rel=substr((string)$f,strlen(WP_PLUGIN_DIR)+1); if(strpos(file_get_contents($f),'ews_license_state')!==false) $hits[]=$rel; } sort($hits); echo wp_json_encode($hits);") or []
check('...only the licensing module (and the settings list) names the stored licence', readers and all(
    r.startswith('workforce-one/src/Licensing/') or r in ('workforce-one/includes/trait-licensing.php', 'workforce-one/src/Settings/Options.php') for r in readers), readers)

# ------------------------------------------------------------------ WFO_HQ_URL taken out
php("delete_option('ews_e2e_hq');")
adm.req('/wp-admin/admin.php?page=ews31')
check('off again: the event is removed by the next request', scheduled() is False and scheduled("['retry']") is False)
check('...the last state is kept (hidden)', (state() or {}).get('payload', {}).get('mode') == 'blocked')
queue({'sign': {}})
tick()
check('...and nothing is sent any more', log() == [])
st, page, _ = adm.req(SUB)
check('...the Subscription page is gone', st in (403, 404) and 'wfo-sub' not in page, st)
st, _, _ = adm.post('ews_license_refresh', _wpnonce='x')
check('...and the button asks nothing', log() == [], st)

print('%d / %d' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
