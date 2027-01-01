"""Behaviour tests for licensing, phase 5 (3.31.198, docs/tasks/licensing-enforce.md): the site applies the mode HQ sends.

Pins:
- off: without WFO_HQ_URL no Gate, no feature filter; with WFO_HQ_URL but no WFO_HQ_ENFORCE the site only observes
  (mode_applied "none", nothing refused);
- full: everything works and HQ is told "full";
- limited: plugin admin-post actions are refused unless listed (sign in/out, breaks, exports, viewing, own account
  stay), REST writes are refused with SUBSCRIPTION_LIMITED while GETs work, imports and the tasks job stop, cron
  jobs that serve attendance run; Ask HQ now works;
- blocked: plugin pages lead to Subscription, REST refuses GETs too (but /meta), attendance actions are refused;
- setup: a new company without a licence;
- next_mode applies at next_at offline; a full licence past exp gives limited; a stored payload is never trusted;
- capacity: the plan's employee limit refuses an add and a reactivation; two admins adding the last seat at once:
  exactly one passes;
- features: a feature the plan turns off reads 0, the stored choice stays, saving keeps it.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_licensing_enforce.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080, and WORKFORCE_ONE_API_ALLOW_HTTP
as for tests/e2e_api_auth.py. Never run against a real site.
"""
import atexit, base64, json, os, re, sys, threading, time, urllib.request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import B, Session, check, php, q, results, wp, HERE  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
OPTS = ['ews_e2e_hq', 'ews_e2e_hq_log', 'ews_e2e_hq_queue', 'ews_license_state', 'ews_e2e_hq_enforce', 'ews_e2e_hq_start']
php("foreach(%s as $o) delete_option($o); wp_unschedule_hook('ews_license_tick');" % json.dumps(OPTS).replace('[', 'array(').replace(']', ')'))
php("$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); copy('%s',$d.'/ews-e2e-licensing-mu.php');" % os.path.join(HERE, 'e2e_licensing_mu.php'))
atexit.register(lambda: php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-licensing-mu.php'); foreach(%s as $o) delete_option($o); wp_unschedule_hook('ews_license_tick');"
                            % json.dumps(OPTS).replace('[', 'array(').replace(']', ')')))
SUB = '/wp-admin/admin.php?page=ews31-subscription'
API = B + '/wp-json/workforce-one/v1'


def js(code):
    out = php(code).splitlines()
    return json.loads(out[-1]) if out else None


def state():
    return js("echo wp_json_encode(get_option('ews_license_state',null));") or {}


def log():
    return js("echo wp_json_encode(get_option('ews_e2e_hq_log',[]));") or []


def queue(*items):
    php("update_option('ews_e2e_hq_queue',json_decode(base64_decode('%s'),true),false); update_option('ews_e2e_hq_log',[],false);"
        % base64.b64encode(json.dumps(list(items)).encode()).decode())


def tick():
    php("do_action_ref_array('ews_license_tick',[]);")


def hq_says(**sign):
    """HQ signs a licence with these fields; the site checks once and keeps it."""
    queue({'sign': sign})
    tick()


def mode():
    return js("$c=WorkforceOne\\Licensing\\Config::fromValues(WorkforceOne\\Licensing\\Data\\ConstantsConfig::values()); $s=get_option('ews_license_state');"
              " $e=WorkforceOne\\Licensing\\EffectiveMode::decide($c,is_array($s)?$s:[],time()); echo wp_json_encode([$e->mode,$e->reason,$e->enforced,$e->applied()]);")


def call(method, path, body=None, token=None):
    h = {'Content-Type': 'application/json'}
    if token:
        h['Authorization'] = 'Bearer ' + token
    r = urllib.request.Request(API + path, data=json.dumps(body).encode() if body is not None else None, headers=h, method=method)
    try:
        resp = urllib.request.urlopen(r)
        return resp.status, json.loads(resp.read().decode() or 'null')
    except urllib.error.HTTPError as e:
        raw = e.read().decode()
        try:
            return e.code, json.loads(raw)
        except ValueError:
            return e.code, raw


def api_code(resp):
    st, body = resp
    return st, (body.get('error', {}).get('code') if isinstance(body, dict) and 'error' in body else 'ok')


def gate(sess, action, **data):
    """POSTs an admin-post action without a valid nonce: the Gate refuses it (303 with wfo_sub) or lets it reach its handler."""
    st, qs, _ = sess.post(action, _wpnonce='e2e', **data)
    return 'refused' if (st == 303 and 'wfo_sub' in qs) else 'passed'


adm = Session('admin', 'admin')
emp = Session('emp1', 'emp1pass')
ctx = json.loads(php("""
    $wpdb->insert($p.'ews_departments',['name'=>'Lic Ops '.wp_rand(1,999999),'code'=>'licops'.wp_rand(1,999999),'active'=>1]); $d=$wpdb->insert_id;
    echo wp_json_encode(['d'=>$d]);""").splitlines()[-1])
token = None
st, body = call('POST', '/auth/login', {'username': 'emp1', 'password': 'emp1pass', 'device': {'installation_id': 'e2e-lic-0001', 'platform': 'android', 'model': 'X', 'app_version': '1.0.0'}})
if st == 200:
    token = body['data']['access_token']
check('setup: the app API logs in emp1', bool(token), (st, body))

# ------------------------------------------------------------------ off
check('off: no feature filter without WFO_HQ_URL', js("echo wp_json_encode(has_filter('pre_option_ews_feature_tasks'));") is False)
check('...an unlisted action reaches its handler', gate(adm, 'ews31_employee_save') == 'passed')

# ------------------------------------------------------------------ observe: WFO_HQ_URL, no WFO_HQ_ENFORCE
php("update_option('ews_e2e_hq',1,false);")
hq_says(mode='limited', status='past_due')
check('observe: HQ says limited, the site computes it but does not apply it', mode() == ['limited', 'licence', False, 'full'], mode())
check('...nothing refused', gate(adm, 'ews31_employee_save') == 'passed' and api_code(call('POST', '/corrections', {}, token))[1] != 'SUBSCRIPTION_LIMITED')
check('...HQ is told "none"', json.loads(log()[0]['body']).get('mode_applied') == 'none' if log() else False, log()[:1])
check('...no feature filter while observing', js("echo wp_json_encode(has_filter('pre_option_ews_feature_tasks'));") is False)
check('...the Subscription page says what it would apply', 'If it were, it would apply' in adm.req(SUB)[1])

# ------------------------------------------------------------------ enforce: full
php("update_option('ews_e2e_hq_enforce',1,false);")
hq_says(mode='full', status='active')
hq_says(mode='full', status='active')
check('full: applied, and HQ is told "full"', mode()[3] == 'full' and json.loads(log()[0]['body']).get('mode_applied') == 'full', [mode(), log()[:1]])
check('...an unlisted action works', gate(adm, 'ews31_employee_save') == 'passed')
check('...the Gate is registered', js("echo wp_json_encode((bool)has_filter('rest_request_before_callbacks'));") is True)
check('...no bar in plain full mode', 'wfo-subbar' not in adm.req('/wp-admin/admin.php?page=ews31-employees')[1])

# ------------------------------------------------------------------ limited
hq_says(mode='limited', status='past_due', next_mode='blocked', next_at_offset=40 * 86400)
check('limited: applied', mode() == ['limited', 'licence', True, 'limited'], mode())
n_emp = q("SELECT COUNT(*) AS n FROM {p}ews_employees")[0]['n']
check('...an admin save is refused, back with wfo_sub=limited', gate(adm, 'ews31_employee_save', name='X', domain_name='lx', email='lx@example.com', department_id=ctx['d']) == 'refused'
      and q("SELECT COUNT(*) AS n FROM {p}ews_employees")[0]['n'] == n_emp)
for a in ['ews_leave_request', 'ews_overtime_request', 'ews_correction_request', 'ews_features_save', 'ews31_att_single', 'ews_announce_send', 'ews_announce_pause', 'ews_brand_new_action']:
    check('...refused in limited: %s' % a, gate(emp if 'request' in a else adm, a) == 'refused')
for a in ['ews31_time_event', 'ews_break_start', 'ews_break_resume', 'ews31_report_download', 'ews31_time_csv', 'ews_notification_read', 'ews_profile_password_change', 'ews_license_refresh', 'ews_announce_confirm', 'ews_announce_export', 'ews_office_days_export']:
    check('...passes in limited: %s' % a, gate(emp if a in ('ews31_time_event', 'ews_break_start', 'ews_break_resume', 'ews_notification_read', 'ews_profile_password_change') else adm, a) == 'passed')
for a in (' ews31_employee_save', '<b></b>ews31_employee_save', '%41ews31_employee_save', '\tews31_employee_save'):
    check('...a disguised action name is judged as core reads it: %r' % a, gate(adm, a) == 'refused')
check('...another plugin\'s action is not judged', gate(adm, 'some_other_plugin_action') == 'passed')
st, body = call('GET', '/me', None, token)
check('...REST: GET /me works', st == 200, (st, body))
check('...REST: POST /corrections is refused with SUBSCRIPTION_LIMITED (403)', api_code(call('POST', '/corrections', {'date': '2026-01-01'}, token)) == (403, 'SUBSCRIPTION_LIMITED'))
check('...REST: logout stays allowed', api_code(call('POST', '/auth/logout', {}, 'not-a-token'))[1] != 'SUBSCRIPTION_LIMITED')
st, page, _ = adm.req(SUB)
check('...the Subscription page opens', st == 200 and 'wfo-sub' in page, st)
check('...it shows what is applied now', 'Applied now' in page and 'Limited mode' in page)
st, page, _ = adm.req('/wp-admin/admin.php?page=ews31-employees&wfo_sub=limited')
check('...wp-admin: the bar and the refusal line', 'Limited mode: the subscription is not paid' in page and 'This action is paused while the subscription is in limited mode' in page)
ids0 = json.load(open(os.path.join(sys.argv[1], 'ids.json')))
st, page, _ = emp.req('/app/')
check('...the app: a neutral line for the employee, and the app works', st == 200 and 'Some features are paused for now' in page and 'Limited mode: the subscription' not in page, st)
ran = js("$GLOBALS['ews_e2e_ran']=[]; foreach(['ews_tasks_tick','ews_announce_tick','ews_auto_attendance_tick','ews_license_tick'] as $h){ add_action($h,function()use($h){$GLOBALS['ews_e2e_ran'][]=$h;},5); }"
         " update_option('ews_e2e_hq_queue',[['sign'=>['mode'=>'limited','status'=>'past_due']]],false);"
         " foreach(['ews_tasks_tick','ews_announce_tick','ews_auto_attendance_tick','ews_license_tick'] as $h) do_action($h); echo wp_json_encode($GLOBALS['ews_e2e_ran']);")
check('...cron: the tasks and announcement jobs are skipped, attendance and the licence check run', ran == ['ews_auto_attendance_tick', 'ews_license_tick'], ran)
check('...an import is refused', gate(adm, 'ews_org_import_apply') == 'refused')
audit = q("SELECT details FROM {p}ews_audit_log WHERE action='license_mode' ORDER BY id DESC LIMIT 1")
check('...the Audit Log names the change of mode', bool(audit) and 'limited' in audit[0]['details'], audit)

# Signing in before the shift (the main version's 3.31.225, 3.32.6): open in limited as Sign In is, and only that: its settings are paused.
EID = int(ids0['eid'])
ER_OPTS = ['ews_working_hours', 'ews_feature_face_signin', 'ews_overtime_opens_sign_in', 'ews_feature_overtime', 'timezone_string', 'gmt_offset']
er_before = js("$o=[];foreach(json_decode('%s',true) as $k)$o[$k]=get_option($k,null);$o['shift']=(int)$wpdb->get_var(\"SELECT default_shift_id FROM {$p}ews_employees WHERE id=%d\");echo wp_json_encode($o);" % (json.dumps(ER_OPTS), EID))
er_day = php("echo gmdate('Y-m-d');").splitlines()[-1]
ER_CLEAR = ("foreach(['ews_employee_shift_periods','ews_shift_versions'] as $t)$wpdb->query(\"DELETE FROM {$p}$t\");"
            "foreach(['ews_time_logs','ews_schedule'] as $t)$wpdb->query(\"DELETE FROM {$p}$t WHERE employee_id=%d AND work_date='%s'\");" % (EID, er_day))


def er_restore():
    php(ER_CLEAR + "$wpdb->insert($p.'ews_schedule',['employee_id'=>%d,'work_date'=>'%s','status'=>'Office']);" % (EID, er_day) +
        "$o=json_decode(base64_decode('%s'),true);$wpdb->update($p.'ews_employees',['default_shift_id'=>$o['shift']],['id'=>%d]);unset($o['shift']);"
        "foreach($o as $k=>$v)$v===null?delete_option($k):update_option($k,$v);" % (base64.b64encode(json.dumps(er_before).encode()).decode(), EID))


def er_clock(hm):
    """The site's own time becomes hm on that day (its time zone is moved; the licence reads the real clock)."""
    php("$want=strtotime('%s %s UTC')+60;update_option('timezone_string','');update_option('gmt_offset',floor(($want-time())/60)/60);" % (er_day, hm))


def er_press():
    p = emp.req('/app/?ews_view=time')[1]
    n = re.search(r'name="_wpnonce" value="([^"]+)"[^<]*<input type="hidden" name="_wp_http_referer"[^>]*><input type="hidden" name="action" value="ews31_time_event"><input type="hidden" name="event_type" value="sign_in"', p)
    qs = emp.post('ews31_time_event', _wpnonce=n.group(1) if n else 'x', event_type='sign_in', face_verified=1, latitude=30.0444, longitude=31.2357, accuracy=10, location_timestamp=int(time.time() * 1000))[1]
    return p, qs.get('time_error', '') or qs.get('time_success', ''), [r['event_at'][11:16] for r in q("SELECT event_at FROM {p}ews_time_logs WHERE employee_id=%d AND work_date='%s'" % (EID, er_day))]


atexit.register(er_restore)
php(ER_CLEAR + "update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'17:00','end'=>'17:00','sign_in_early_minutes'=>30],false);update_option('ews_feature_face_signin',0,false);"
    "$wpdb->update($p.'ews_employees',['default_shift_id'=>0],['id'=>%d]);$wpdb->insert($p.'ews_schedule',['employee_id'=>%d,'work_date'=>'%s','status'=>'Office']);"
    "$o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'shift_history_seed');$m->setAccessible(true);$m->invoke($o);" % (EID, EID, er_day))
er_clock('08:15')
p, said, at = er_press()
check('...before the shift, limited: at 8:15 Sign In says when it opens, and is refused', 'It opens at 8:30 AM' in p and 'It opens at 8:30 AM' in said and at == [], (said, at))
er_clock('08:45')
p, said, at = er_press()
check('...at 8:45 it is open for a shift of 9:00, and they sign in', 'your time counts from then' in p and len(at) == 1 and '08:44' <= at[0] <= '08:48', (said, at))
for a in ('ews31_working_hours_save', 'ews31_shifts_save', 'ews31_features_save'):
    check('...how early it opens cannot be changed in limited: %s' % a, gate(adm, a) == 'refused')
er_restore()

# ------------------------------------------------------------------ the stored payload is never trusted
php("$s=get_option('ews_license_state'); $s['payload']['mode']='full'; update_option('ews_license_state',$s,false);")
check('tampering: a payload edited to full changes nothing', mode()[0] == 'limited')
php("$s=get_option('ews_license_state'); $s['token'][5]=$s['token'][5]==='A'?'B':'A'; update_option('ews_license_state',$s,false);")
check('...a changed token gives limited (unverified), never blocked', mode()[:2] == ['limited', 'unverified'], mode())

# ------------------------------------------------------------------ blocked
hq_says(mode='blocked', status='suspended')
check('blocked: applied', mode()[3] == 'blocked', mode())
st, _, h = adm.req('/wp-admin/admin.php?page=ews31-employees')
check('...a plugin page leads the admin to Subscription', st in (301, 302, 303) and 'ews31-subscription' in h.get('Location', ''), (st, h.get('Location')))
check('...the Subscription page still opens', adm.req(SUB)[0] == 200)
page = adm.req(SUB)[1]
check('...with the data downloads', 'Your data' in page and 'ews31_time_csv' in page and 'ews_settings_export' in page)
check('...sign in is refused', gate(emp, 'ews31_time_event') == 'refused')
check('...exports pass', gate(adm, 'ews31_time_csv') == 'passed')
check('...REST GET /me is refused (SUBSCRIPTION_BLOCKED)', api_code(call('GET', '/me', None, token)) == (403, 'SUBSCRIPTION_BLOCKED'))
check('...REST GET /meta still answers', call('GET', '/meta')[0] == 200)
ids = json.load(open(os.path.join(sys.argv[1], 'ids.json')))
st, page, _ = emp.req('/?page_id=%d' % ids['pid'])
check('...the app shows the suspended page', st == 403 and 'Subscription suspended' in page and 'ews31_time_event' not in page, st)
kkey = js("echo wp_json_encode((string)get_option('ews_presence_kiosk_key_%d',''));" % ids['kid'])
st, page, _ = emp.req('/?ews_kiosk=%d&kiosk_key=%s&kiosk_payload=1' % (ids['kid'], kkey))
check('...the kiosk\'s code answers 403 subscription', st == 403 and page.strip() == 'subscription', (st, page[:80]))
st, page, _ = emp.req('/?ews_kiosk=%d&kiosk_key=%s' % (ids['kid'], kkey))
check('...the kiosk screen shows that it is paused', st == 403 and 'This kiosk is paused' in page, st)
st, page, _ = emp.req('/?ews_kiosk=%d&kiosk_key=wrong&kiosk_payload=1' % ids['kid'])
check('...a wrong kiosk key gets the kiosk\'s own answer', st == 403 and page.strip() == 'denied', (st, page[:80]))
check('...an action padded with a space is still refused', gate(emp, ' ews31_time_event') == 'refused')
st, page, _ = adm.req('/?page_id=%d' % ids['pid'])
check('...an admin opening the app gets the Subscription link', 'page=ews31-subscription' in page)
queue({'sign': {'mode': 'full', 'status': 'active'}})
st, qs, _ = adm.post('ews_license_refresh', _wpnonce=re.search(r'name="_wpnonce" value="([^"]+)"', adm.req(SUB)[1]).group(1))
if qs.get('license_done') == 'wait':
    php("$s=get_option('ews_license_state'); $s['attempt_at']-=120; update_option('ews_license_state',$s,false);")
    st, qs, _ = adm.post('ews_license_refresh', _wpnonce=re.search(r'name="_wpnonce" value="([^"]+)"', adm.req(SUB)[1]).group(1))
check('...Ask HQ now with HQ saying full brings everything back', qs.get('license_done') == 'ok' and mode()[3] == 'full', (qs, mode()))

# ------------------------------------------------------------------ next_at offline, exp passed
hq_says(mode='full', status='past_due', next_mode='limited', next_at_offset=2)
check('next_at: full before it', mode()[3] == 'full')
time.sleep(3)
check('...limited at next_at, with no call to HQ', mode()[:2] == ['limited', 'scheduled'], mode())
hq_says(mode='full', status='active', exp_offset=2)
time.sleep(3)
check('exp passed: full becomes limited (unconfirmed); attendance passes', mode()[:2] == ['limited', 'unconfirmed'] and gate(emp, 'ews31_time_event') == 'passed', mode())

# ------------------------------------------------------------------ setup
php("delete_option('ews_license_state'); update_option('ews_e2e_hq_start','setup',false);")
check('setup: a new company without a licence', mode()[:2] == ['setup', 'awaiting_setup'], mode())
st, page, _ = emp.req('/?page_id=%d' % ids['pid'])
check('...the app shows the being-prepared page', st == 403 and 'Being prepared' in page, st)
check('...sign in is refused', gate(emp, 'ews31_time_event') == 'refused')
php("delete_option('ews_e2e_hq_start');")
check('first wait: an existing company with no licence stays full', mode()[:2] == ['full', 'first_wait'], mode())
check('...the 7 days count from the first request that enforced', isinstance(state().get('enforce_since'), int), state())
php("update_option('ews_license_state',['v'=>1,'since'=>time()-30*86400,'enforce_since'=>time()-60],false);")
check('...weeks of observing before enforcing do not use them up', mode()[:2] == ['full', 'first_wait'], mode())
php("update_option('ews_license_state',['v'=>1,'since'=>time()-8*86400,'enforce_since'=>time()-8*86400],false);")
check('...limited after 7 days', mode()[:2] == ['limited', 'first_overdue'], mode())

# ------------------------------------------------------------------ capacity
active = int(q("SELECT COUNT(*) AS n FROM {p}ews_employees WHERE active=1")[0]['n'])
hq_says(mode='full', status='active', limits={'max_employees': active + 1, 'max_daily_workers': 10})
PAGE = '/wp-admin/admin.php?page=ews31-employees'


def add_nonce(sess):
    page = sess.req(PAGE)[1]
    for form in re.findall(r'<form.*?</form>', page, re.S):
        if 'value="ews31_employee_save"' in form:
            m = re.search(r'name="_wpnonce" value="([^"]+)"', form)
            if m:
                return m.group(1)
    return None


seq = [0]


def add(sess, nonce=None):
    seq[0] += 1
    n = seq[0]
    return sess.post('ews31_employee_save', _wpnonce=nonce or add_nonce(sess), name='Seat %d' % n, domain_name='seat%d%d' % (n, int(time.time()) % 100000),
                     email='seat%d@example.com' % n, department_id=ctx['d'], default_shift_id=0, attendance_enabled=1)[1]


a, b = Session('admin', 'admin'), Session('admin', 'admin')
na, nb = add_nonce(a), add_nonce(b)
out = {}
t1 = threading.Thread(target=lambda: out.__setitem__('a', add(a, na)))
t2 = threading.Thread(target=lambda: out.__setitem__('b', add(b, nb)))
t1.start(); t2.start(); t1.join(); t2.join()
after = int(q("SELECT COUNT(*) AS n FROM {p}ews_employees WHERE active=1")[0]['n'])
errors = sorted(r.get('employee_error', '') for r in out.values())
check('capacity: two admins add the last seat at once, exactly one passes', after == active + 1 and errors in (['', 'seat_limit'], ['', 'busy']), (after, active, out))
qs = add(adm)
check('...the next add is refused with seat_limit', qs.get('employee_error') == 'seat_limit', qs)

# Someone who left through the employee journey, made active again with a full plan (3.32.4): nobody comes back and their leaving stays ended.
JL_WAS = js("echo wp_json_encode([get_option('ews_feature_journey',null),get_option('ews_journey_made',null),(bool)$wpdb->get_var(\"SHOW TABLES LIKE '{$p}ews_journeys'\")]);")
JL_BACK = (''.join("delete_option('%s');" % n if w is None else "update_option('%s',%s,true);" % (n, json.dumps(w)) for n, w in zip(('ews_feature_journey', 'ews_journey_made'), JL_WAS))
           + "wp_clear_scheduled_hook('ews_journey_tick');$wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name='jl.seat'\");"
           + ("$wpdb->query(\"DELETE r,s FROM {$p}ews_journeys r LEFT JOIN {$p}ews_journey_steps s ON s.journey_id=r.id WHERE r.name='Left Seat'\");" if JL_WAS[2] else
              "foreach(['ews_journey_list','ews_journeys','ews_journey_steps'] as $t)$wpdb->query(\"DROP TABLE IF EXISTS {$p}$t\");"))
atexit.register(lambda: php(JL_BACK))
gone, jl = js("$s=new \\WorkforceOne\\Journey\\Data\\WordPressJourneyStore($wpdb);$s->ensureSchema();update_option('ews_journey_made',2,true);update_option('ews_feature_journey',1,true);"
              "$wpdb->insert($p.'ews_employees',['name'=>'Left Seat','domain_name'=>'jl.seat','email'=>'jl.seat@example.com','department_id'=>%d,'active'=>0,'attendance_enabled'=>1,'last_working_day'=>current_time('Y-m-d')]);$e=(int)$wpdb->insert_id;"
              "$r=$s->create(['submit_token'=>wp_generate_uuid4(),'kind'=>'leave','employee_id'=>$e,'open_key'=>'leave:'.$e,'name'=>'Left Seat','job_title'=>'','department_id'=>0,'manager_employee_id'=>0,"
              "'anchor'=>current_time('Y-m-d'),'floor_on'=>current_time('Y-m-d'),'created_by'=>1,'created_at'=>current_time('mysql'),'shared_at'=>current_time('mysql')],[['title'=>'Archive in Employees','owner'=>'hr','day_offset'=>0,'system'=>'archive']]);"
              "$wpdb->update($p.'ews_journeys',['status'=>'done','open_key'=>null,'closed_at'=>current_time('mysql')],['id'=>$r]);echo wp_json_encode([$e,$r]);" % ctx['d'])


def back_again():
    n = next(re.search(r'name="_wpnonce" value="([^"]+)"', f).group(1) for f in re.findall(r'<form.*?</form>', adm.req(PAGE)[1], re.S) if 'value="ews31_employee_update"' in f)
    qs = adm.post('ews31_employee_update', _wpnonce=n, id=gone, name='Left Seat', domain_name='jl.seat', email='jl.seat@example.com', department_id=ctx['d'], default_shift_id=0, attendance_enabled=1, active=1)[1]
    return qs, q("SELECT active FROM {p}ews_employees WHERE id=%d" % gone)[0]['active'], [q("SELECT status,outcome FROM {p}ews_journeys WHERE id=%d" % jl)[0][k] for k in ('status', 'outcome')]


qs, on, road = back_again()
check('...so is making active again someone who left through the journey: their leaving stays ended', gone and jl and qs.get('employee_error') == 'seat_limit' and str(on) == '0' and road == ['done', ''], (gone, jl, qs, on, road))
hq_says(mode='full', status='active', limits={'max_employees': after + 1, 'max_daily_workers': 10})
qs, on, road = back_again()
check('...with one more seat they come back, and the leaving is taken back', qs.get('employee_notice') == 'updated' and str(on) == '1' and road == ['cancelled', 'back'], (qs, on, road))
php(JL_BACK)

# ------------------------------------------------------------------ features
tasks_before = js("echo wp_json_encode(get_option('ews_feature_tasks',null));")
atexit.register(lambda: php("delete_option('ews_feature_tasks');" if tasks_before is None else "update_option('ews_feature_tasks',%s);" % json.dumps(tasks_before)))
php("update_option('ews_feature_tasks',1);")
hq_says(mode='full', status='active', features={'tasks': False, 'breaks': True})
got = js("wp_cache_delete('ews_feature_tasks','options'); global $wpdb; echo wp_json_encode([get_option('ews_feature_tasks'), $wpdb->get_var(\"SELECT option_value FROM {$wpdb->options} WHERE option_name='ews_feature_tasks'\")]);")
check('features: the plan turns tasks off; the stored choice stays 1', got == ['0', '1'], got)
check('...the features page shows it locked', 'Not included in your plan' in adm.req('/wp-admin/admin.php?page=ews31-features')[1])
php("update_option('ews_feature_tasks',1); update_option('ews_feature_tasks',0);")
got = js("global $wpdb; echo wp_json_encode($wpdb->get_var(\"SELECT option_value FROM {$wpdb->options} WHERE option_name='ews_feature_tasks'\"));")
check('...saving does not change the stored choice', got == '1', got)
hq_says(mode='full', status='active', features={'tasks': True})
check('...allowed again: the choice comes back', js("wp_cache_delete('ews_feature_tasks','options'); echo wp_json_encode(get_option('ews_feature_tasks'));") in ('1', 1))

# Approved overtime that opens Sign In (3.32.6): it needs Overtime Requests, so a plan without them opens nothing; the choice stays.
php("update_option('ews_feature_overtime',1,false);update_option('ews_overtime_opens_sign_in',1,true);")
OT_OPENS = "$o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'overtime_opens_sign_in');$m->setAccessible(true);echo wp_json_encode([$m->invoke($o),(int)get_option('ews_overtime_opens_sign_in')]);"
hq_says(mode='full', status='active', features={'tasks': True, 'overtime': True})
check('approved overtime opens Sign In: with the plan', js(OT_OPENS) == [True, 1], js(OT_OPENS))
hq_says(mode='full', status='active', features={'tasks': True, 'overtime': False})
check('...not when the plan has no overtime requests, and the choice stays', js(OT_OPENS) == [False, 1], js(OT_OPENS))
hq_says(mode='full', status='active', features={'tasks': True})   # first: a locked feature keeps its stored value
er_restore()

# Announcements read the loaded options themselves: the plan's lock counts there too (3.32.0).
an_before = js("echo wp_json_encode([get_option('ews_feature_announcements',null),get_option('ews_announcements_made',null)]);")
for name, was in zip(('ews_feature_announcements', 'ews_announcements_made'), an_before):
    atexit.register(lambda n=name, w=was: php("delete_option('%s');" % n if w is None else "update_option('%s',%s,true);" % (n, json.dumps(w))))
php("update_option('ews_feature_announcements',1,true); update_option('ews_announcements_made',2,true);")
AN_ON = ("foreach($GLOBALS['wp_filter']['ews_privacy_cleanup']->callbacks as $cbs) foreach($cbs as $cb) if(is_array($cb['function']) && is_a($cb['function'][0],'EWS_Manager_V31_1')) $o=$cb['function'][0];"
         " echo wp_json_encode($o->announce_on());")
check('announcements: on while the plan has them', js(AN_ON) is True)
hq_says(mode='full', status='active', features={'tasks': True, 'announcements': False})
check('...off when the plan does not', js(AN_ON) is False)
hq_says(mode='full', status='active', features={'tasks': True, 'announcements': True})
check('...and back with the plan', js(AN_ON) is True)
# The office days report reads them the same way (3.32.1).
# Its "made" option is written first: without it the next request makes the tables and gives the roles their permissions (3.31.221).
od_before = js("echo wp_json_encode([get_option('ews_feature_office_days',null),get_option('ews_office_days_made',null)]);")
for name, was in zip(('ews_feature_office_days', 'ews_office_days_made'), od_before):
    atexit.register(lambda n=name, w=was: php("delete_option('%s');" % n if w is None else "update_option('%s',%s,true);" % (n, json.dumps(w))))
php("update_option('ews_office_days_made',2,true); update_option('ews_feature_office_days',1,true);")
OD_ON = AN_ON.replace('announce_on', 'office_days_on')
check('office days report: on while the plan has it', js(OD_ON) is True)
hq_says(mode='full', status='active', features={'tasks': True, 'office_days': False})
check('...off when the plan does not', js(OD_ON) is False)
# The employee journey too (3.32.3). Its options alone, without its tables (2: they count as made, 3.31.224): they go back at once.
jr_before = js("echo wp_json_encode([get_option('ews_feature_journey',null),get_option('ews_journey_made',null)]);")
JR_BACK = ''.join("delete_option('%s');" % n if w is None else "update_option('%s',%s,true);" % (n, json.dumps(w)) for n, w in zip(('ews_feature_journey', 'ews_journey_made'), jr_before)) + "wp_clear_scheduled_hook('ews_journey_tick');"
atexit.register(lambda: php(JR_BACK))
php("update_option('ews_feature_journey',1,true); update_option('ews_journey_made',2,true);")
JR_ON = AN_ON.replace('announce_on', 'journey_on')
hq_says(mode='full', status='active', features={'tasks': True, 'journey': True})
check('employee journey: on while the plan has it', js(JR_ON) is True)
hq_says(mode='full', status='active', features={'tasks': True, 'journey': False})
check('...off when the plan does not', js(JR_ON) is False)
php(JR_BACK)
# Leave limits and closed days (3.32.8): the plan's lock counts, the stored choice stays, and the leave form asks nothing while new requests are paused.
ll_before = js("echo wp_json_encode([get_option('ews_feature_leave_limits',null),(bool)$wpdb->get_var(\"SHOW TABLES LIKE '{$p}ews_leave_limits'\")]);")
LL_BACK = (("delete_option('ews_feature_leave_limits');" if ll_before[0] is None else "update_option('ews_feature_leave_limits',%s,true);" % json.dumps(ll_before[0]))
           + ('' if ll_before[1] else "$wpdb->query(\"DROP TABLE IF EXISTS {$p}ews_leave_limits\");"))
atexit.register(lambda: php("delete_option('ews_e2e_hq_enforce');" + LL_BACK))   # a locked feature keeps its stored value
php("(new WorkforceOne\\Leave\\Data\\WordPressLeaveLimitStore($wpdb))->ensureSchema(); update_option('ews_feature_leave_limits',1,true);")
LL_ON = ("$o=new EWS_Manager_V31_1();$f=function($n,...$a)use($o){$m=new ReflectionMethod($o,$n);$m->setAccessible(true);return $m->invoke($o,...$a);};"
         "echo wp_json_encode([$f('leave_limits_on'),$f('leave_limits_features_validate',['leave_limits_present'=>'1']),(int)$wpdb->get_var(\"SELECT option_value FROM {$wpdb->options} WHERE option_name='ews_feature_leave_limits'\")]);")


def ll_form():
    """[the leave form is there, it asks about the chosen days]"""
    p = emp.req('/app/?ews_view=vacation')[1]
    return ['id="ews-vac-type"' in p, 'data-ll ' in p]


hq_says(mode='full', status='active', features={'tasks': True, 'leave_limits': True})
got = [js(LL_ON), ll_form()]
check('leave limits: on while the plan has them, and the leave form asks about the days', got == [[True, False, 1], [True, True]], got)
hq_says(mode='full', status='active', features={'tasks': True, 'leave_limits': False})
got = [js(LL_ON), ll_form()]
check('...off when the plan does not; saving Features does not touch the stored choice', got == [[False, None, 1], [True, False]], got)
hq_says(mode='limited', status='past_due')
got = [js(LL_ON)[0], ll_form()]
check('...limited: still on, and the form asks nothing', got == [True, [True, False]], got)
for who, a in ((emp, 'ews_leave_days'), (emp, 'ews_vacation_request_create'), (adm, 'ews_leave_limit_save'), (adm, 'ews_leave_limits_rows'), (adm, 'ews_leave_limit_delete'), (adm, 'ews_admin_leave_record'), (adm, 'ews_vacation_request_respond')):
    check('...limited: %s is refused' % a, gate(who, a) == 'refused')
st, page, _ = adm.req('/wp-admin/admin.php?page=ews31-leaves&tab=limits')
check('...limited: the limits and closed days open to read', st == 200 and 'ews-ll' in page, st)
php(LL_BACK)
# Someone who left before the update to 3.32.9: their account closes in limited mode too, with the daily job.
GONE = "require_once ABSPATH.'wp-admin/includes/user.php';$u=get_user_by('login','lic_gone');if($u)wp_delete_user($u->ID);$wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name='lic.gone'\");"
atexit.register(lambda: php(GONE))
php(GONE + "$id=wp_create_user('lic_gone','lic-gone-pass-1','lic.gone@example.com');(new WP_User($id))->set_role('ews_manager');"
    "$wpdb->insert($p.'ews_employees',['name'=>'Lic Gone','domain_name'=>'lic.gone','email'=>'lic.gone@example.com','wp_user_id'=>$id,'active'=>0,'attendance_enabled'=>1]);")
php("do_action('ews_privacy_cleanup');")
got = js("$u=get_user_by('login','lic_gone');echo wp_json_encode([user_can($u,'ews_manage_employees'),array_values($u->roles)]);")
gone = Session('lic_gone', 'lic-gone-pass-1')
check('...limited: an archived manager opens nothing', got == [False, ['ews_manager']] and gone.req('/wp-admin/admin.php?page=ews31-employees')[0] == 403 and 'Your access has ended' in gone.req('/app/')[1], got)
php(GONE)
php("delete_option('ews_announce_drafts_paused'); do_action('ews_privacy_cleanup');")
check('...limited: no draft is deleted, and the week starts again after it', js("echo (int)get_option('ews_announce_drafts_paused');") > 0 or not js("echo wp_json_encode((bool)$wpdb->get_var(\"SHOW TABLES LIKE '{$wpdb->prefix}ews_announcements'\"));"))
php("delete_option('ews_announce_drafts_paused');")

# ------------------------------------------------------------------ off again
php("delete_option('ews_e2e_hq_enforce');")
check('WFO_HQ_ENFORCE removed: back to observing', mode()[2] is False and gate(adm, 'ews_brand_new_action') == 'passed')
php("delete_option('ews_e2e_hq');")
check('WFO_HQ_URL removed: no Gate', gate(adm, 'ews_brand_new_action') == 'passed')

print('%d / %d' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
