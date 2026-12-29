"""Behaviour tests for planning the schedule in limited mode (3.32.5, docs/tasks/limited-schedule.md).

Limited mode keeps sign in open, and sign in needs a planned day: before this release attendance stopped after the last planned day. Pins:
- limited, no planned day: sign in is refused; a manager plans the day on the Attendance page; the employee signs in;
- only planning gets in, in the grid (with and without JavaScript), the CSV file and the planner's draft: a day from today on, never a leave,
  never "Absent"; the other days of the same save go in, and the page says how many did not and why;
- who may save does not change: another department, an employee, the planner for administrators only;
- everything else stays paused, the planner's Gemini too; suspended refuses planning as before; full saves everything as before.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_limited_schedule.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes Workforce One test data; never run against a real site.
"""
import atexit, base64, json, os, re, sys, urllib.parse, urllib.request, uuid

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import B, Session, check, d, php, q, results, site_day, use_utc, wp, HERE  # noqa: E402

use_utc()
site_day(300)
TODAY, PAST, NEXT = d(0), d(-1), d(1)

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
OPTS = ['ews_e2e_hq', 'ews_e2e_hq_log', 'ews_e2e_hq_queue', 'ews_license_state', 'ews_e2e_hq_enforce', 'ews_e2e_hq_start']
KEPT = ['ews_feature_schedule_planner', 'ews_feature_planner_gemini', 'ews_planner_gemini_key', 'ews_schedule_planner', 'ews_feature_week_lock', 'ews_feature_leave_return', 'ews_feature_office_minimum',
        'ews_presence_qr_signin', 'ews_feature_face_signin', 'ews_working_hours', 'ews_allow_overnight_shift', 'ews_working_days', 'ews_shifts', 'ews_schedule_types_config']
WAS = json.loads(php("$o=[]; foreach(%s as $n){$v=get_option($n,null); $o[$n]=$v===null?null:base64_encode(serialize($v));} echo wp_json_encode($o);" % json.dumps(KEPT)).splitlines()[-1])


def clean():
    php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-licensing-mu.php'); foreach(%s as $o) delete_option($o); wp_unschedule_hook('ews_license_tick');" % json.dumps(OPTS)
        + "foreach(json_decode('%s',true) as $n=>$v){ if($v===null)delete_option($n); else update_option($n,unserialize(base64_decode($v)),false); }" % json.dumps(WAS)
        + "$wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name IN ('lp.omar','lp.sam')\"); $wpdb->query(\"DELETE FROM {$p}ews_departments WHERE code IN ('LPA','LPB')\");"
          "$u=get_user_by('login','lpmanager'); if($u){require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($u->ID);} delete_option('ews_planner_drafts');"
          "$wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient%ews\\\\_sp\\\\_draft%'\");")


atexit.register(clean)
php("foreach(%s as $o) delete_option($o); $d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); copy('%s',$d.'/ews-e2e-licensing-mu.php');" % (json.dumps(OPTS), os.path.join(HERE, 'e2e_licensing_mu.php')))
ctx = json.loads(php("""
    foreach(['ews_company_calendar','ews_audit_log','ews_leave_requests'] as $t) $wpdb->query("DELETE FROM {$p}$t");
    foreach(['ews_feature_schedule_planner','ews_feature_planner_gemini','ews_feature_week_lock','ews_feature_leave_return','ews_feature_office_minimum','ews_presence_qr_signin','ews_feature_face_signin'] as $o) update_option($o,0,false);
    delete_option('ews_shifts'); delete_option('ews_schedule_types_config'); update_option('ews_working_days',[0,1,2,3,4,5,6],false);
    $eid=(int)json_decode(file_get_contents(getenv('S').'/ids.json'))->eid;
    $wpdb->query("DELETE FROM {$p}ews_departments WHERE code IN ('LPA','LPB')");
    $wpdb->insert($p.'ews_departments',['name'=>'Limited A','code'=>'LPA','active'=>1]); $a=(int)$wpdb->insert_id;
    $wpdb->insert($p.'ews_departments',['name'=>'Limited B','code'=>'LPB','active'=>1]); $b=(int)$wpdb->insert_id;
    $wpdb->update($p.'ews_employees',['department_id'=>$a],['id'=>$eid]);
    $mk=function($n,$dn,$dep,$u=null)use($wpdb,$p){$r=['name'=>$n,'domain_name'=>$dn,'email'=>$dn.'@example.com','active'=>1,'attendance_enabled'=>1,'department_id'=>$dep]; if($u)$r['wp_user_id']=$u; $wpdb->insert($p.'ews_employees',$r); return (int)$wpdb->insert_id;};
    $u=username_exists('lpmanager')?:wp_create_user('lpmanager','lpmanagerpass','lpmanager@example.com'); (new WP_User($u))->add_cap('ews_manage_attendance');
    echo wp_json_encode(['emp'=>$eid,'omar'=>$mk('Omar Manager','lp.omar',$a,$u),'sam'=>$mk('Sam Sales','lp.sam',$b),'a'=>$a]);
""").splitlines()[-1])
EMP, OMAR, SAM = ctx['emp'], ctx['omar'], ctx['sam']
adm, emp, mgr = Session('admin', 'admin'), Session('emp1', 'emp1pass'), Session('lpmanager', 'lpmanagerpass')


def hq(mode, **more):
    more['mode'] = mode
    more.setdefault('status', {'full': 'active', 'limited': 'past_due', 'blocked': 'suspended'}[mode])
    more.setdefault('limits', {'max_employees': 100, 'max_daily_workers': 10})
    php("update_option('ews_e2e_hq',1,false); update_option('ews_e2e_hq_enforce',1,false);")
    php("update_option('ews_e2e_hq_queue',json_decode(base64_decode('%s'),true),false); do_action_ref_array('ews_license_tick',[]);" % base64.b64encode(json.dumps([{'sign': more}]).encode()).decode())


def mode():
    return php("$c=WorkforceOne\\Licensing\\Config::fromValues(WorkforceOne\\Licensing\\Data\\ConstantsConfig::values()); echo WorkforceOne\\Licensing\\EffectiveMode::decide($c,(array)get_option('ews_license_state',[]),time())->applied();").splitlines()[-1]


def plan(rows):
    """The schedule, set directly: [(employee, date, status)]; everything else is empty."""
    php("$wpdb->query(\"DELETE FROM {$p}ews_schedule\"); $wpdb->query(\"DELETE FROM {$p}ews_time_logs\");"
        + ''.join("$wpdb->insert($p.'ews_schedule',['employee_id'=>%d,'work_date'=>'%s','status'=>'%s','note'=>'']);" % r for r in rows))


def day(e, date):
    r = q("SELECT status FROM {p}ews_schedule WHERE employee_id=%d AND work_date='%s'" % (e, date))
    return r[0]['status'] if r else None


def nonce(page, action):
    for f in re.findall(r'<form.*?</form>', page, re.S):
        if 'name="action" value="%s"' % action in f:
            m = re.search(r'name="_wpnonce" value="([^"]+)"', f)
            if m:
                return m.group(1)
    return 'x'


def args(headers):
    return {k: v[0] for k, v in urllib.parse.parse_qs(urllib.parse.urlparse(headers.get('Location', '')).query).items()}


def att(date):
    return '/app/?ews_view=attendance&week=' + date


def week(date):
    return json.loads(php("$m=new ReflectionMethod('EWS_Manager_V31_1','week_dates_configured'); $m->setAccessible(true); echo wp_json_encode($m->invoke(new EWS_Manager_V31_1(),'%s')[0]);" % date).splitlines()[-1])


DATES = {x: week(x) for x in (d(-2), PAST, TODAY, NEXT)}


def grid(sess, date, changes, js=True):
    """Saves days of one date's week on the Attendance grid: [(employee, status, what the page showed)]."""
    data = {'action': 'ews31_att_grid_save', '_wpnonce': nonce(sess.req(att(date))[1], 'ews31_att_grid_save'), 'week': date, 'attendance_client': 'desktop', '_wp_http_referer': att(date)}
    i = DATES[date].index(date)
    if js:
        data['att_changes_json'] = json.dumps([{'employee': e, 'day': i, 'status': s, 'original': was} for e, s, was in changes])
    else:
        data.update({'att[%d][%d]' % (e, i): s for e, s, _ in changes})
    st, body, h = sess.req('/wp-admin/admin-post.php', data)
    return args(h) or {'http': st, 'body': body[:300]}


def upload(sess, text):
    page, b = sess.req(att(TODAY))[1], uuid.uuid4().hex
    body = ''.join('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n' % (b, k, v) for k, v in {'action': 'ews31_att_preview', '_wpnonce': nonce(page, 'ews31_att_preview')}.items())
    body += '--%s\r\nContent-Disposition: form-data; name="attendance_csv"; filename="plan.csv"\r\nContent-Type: text/csv\r\n\r\n%s\r\n--%s--\r\n' % (b, text, b)
    try:
        r = sess.op.open(urllib.request.Request(B + '/wp-admin/admin-post.php', data=body.encode(), headers={'Content-Type': 'multipart/form-data; boundary=' + b, 'Referer': B + att(TODAY)}))
        return args(dict(r.headers))
    except urllib.error.HTTPError as e:
        return args(dict(e.headers))


def do_import(sess, preview):
    page = sess.req(att(TODAY) + '&preview=' + preview)[1]
    t = re.search(r'name="token" value="([^"]+)"', page)
    st, body, h = sess.req('/wp-admin/admin-post.php', {'action': 'ews31_att_import', '_wpnonce': nonce(page, 'ews31_att_import'), 'token': t.group(1) if t else '', '_wp_http_referer': att(TODAY)})
    return page, args(h) or {'http': st, 'body': body[:300]}


def time_form():
    page = emp.req('/app/?ews_view=time')[1]
    return next((re.search(r'name="_wpnonce" value="([^"]+)"', f).group(1) for f in re.findall(r'<form.*?</form>', page, re.S) if 'value="ews31_time_event"' in f and 'value="sign_in"' in f), None)


def sign_in(n=None):
    return emp.post('ews31_time_event', event_type='sign_in', _wpnonce=n or time_form() or 'x')[1]


def said(sess, date, qs):
    return sess.req(att(date) + '&' + urllib.parse.urlencode(qs))[1]


WHY = 'In limited mode the schedule can be planned from today on. Past days, leave and &quot;Absent&quot; are paused.'
MINE = "SELECT COUNT(*) AS n FROM {p}ews_time_logs WHERE employee_id=%d AND work_date='%s' AND event_type='sign_in'" % (EMP, TODAY)

# ------------------------------------------------------------------ what broke: no planned day, limited, and the manager plans
hq('limited', next_mode='blocked', next_at_offset=20 * 86400)
check('setup: the site runs in limited mode', mode() == 'limited', mode())
plan([(EMP, TODAY, 'WFH')])
FORM = time_form()   # opened while the day was planned: the page offers no Sign In without a planned day
plan([])
check('no planned day: the page offers no Sign In', time_form() is None)
qs = sign_in(FORM)
check('...and the site refuses it, as in every mode', 'not a working day' in qs.get('time_error', '') and q(MINE)[0]['n'] == '0', qs)
qs = grid(mgr, TODAY, [(EMP, 'WFH', None)])
check('a manager plans today on the Attendance page', qs.get('grid_saved') == '1' and 'wfo_sub' not in qs and 'grid_paused' not in qs and day(EMP, TODAY) == 'WFH', qs)
qs = sign_in()
check('...and the employee signs in', bool(qs.get('time_success')) and q(MINE)[0]['n'] == '1', qs)
qs = grid(mgr, NEXT, [(EMP, 'Office', None), (OMAR, 'WFH', None)])
check('the days ahead too', qs.get('grid_saved') == '2' and day(EMP, NEXT) == 'Office' and day(OMAR, NEXT) == 'WFH', qs)
qs = grid(mgr, NEXT, [(EMP, 'WFH', 'Office')])
check('...and a planned day can be changed', day(EMP, NEXT) == 'WFH' and 'grid_paused' not in qs, qs)
check('...in the Audit Log as always', q("SELECT COUNT(*) AS n FROM {p}ews_audit_log WHERE action='attendance_grid'")[0]['n'] == '4')

# ------------------------------------------------------------------ the grid lets nothing else in
plan([(EMP, PAST, 'Office'), (EMP, NEXT, 'Vacation'), (OMAR, NEXT, 'WFH')])
qs = grid(adm, PAST, [(EMP, 'WFH', 'Office'), (OMAR, 'Office', None)])
check('a past day is not changed or filled', qs.get('grid_paused') == '2' and day(EMP, PAST) == 'Office' and day(OMAR, PAST) is None, qs)
qs = grid(adm, NEXT, [(OMAR, 'Vacation', 'WFH')])
check('a day is not turned into a leave', qs.get('grid_paused') == '1' and day(OMAR, NEXT) == 'WFH', qs)
qs = grid(adm, NEXT, [(EMP, 'Office', 'Vacation')])
check('a leave day is not taken away', qs.get('grid_paused') == '1' and day(EMP, NEXT) == 'Vacation', qs)
qs = grid(adm, NEXT, [(EMP, 'Office', 'WFH')])
check('...nor by saying the page showed something else (a conflict)', qs.get('grid_conflict') == '1' and day(EMP, NEXT) == 'Vacation', qs)
qs = grid(adm, NEXT, [(OMAR, 'Absent', 'WFH')])
check('nobody is marked Absent', qs.get('grid_paused') == '1' and day(OMAR, NEXT) == 'WFH', qs)
qs = grid(adm, NEXT, [(OMAR, 'Vacation', 'WFH'), (SAM, 'Office', None)])
check('the other days of the same save go in', qs.get('grid_paused') == '1' and qs.get('grid_saved') == '1' and day(SAM, NEXT) == 'Office' and day(OMAR, NEXT) == 'WFH', qs)
page = said(adm, NEXT, qs)
check('...and the page says how many did not, and why', '1 change was not saved' in page and WHY in page and '1 other change was saved successfully' in page)
qs = grid(adm, PAST, [(EMP, 'WFH', None), (OMAR, 'Office', None)], js=False)
check('without JavaScript: a past day is left alone', qs.get('grid_paused') == '2' and day(EMP, PAST) == 'Office' and day(OMAR, PAST) is None, qs)
qs = grid(adm, NEXT, [(EMP, 'Vacation', None), (OMAR, 'Office', None)], js=False)
check('...an unchanged leave is not counted, the next day is planned', 'grid_paused' not in qs and day(EMP, NEXT) == 'Vacation' and day(OMAR, NEXT) == 'Office', qs)
qs = grid(adm, NEXT, [(EMP, 'Office', None), (OMAR, 'Vacation', None)], js=False)
check('...and a leave is neither taken away nor made', qs.get('grid_paused') == '2' and day(EMP, NEXT) == 'Vacation' and day(OMAR, NEXT) == 'Office', qs)

php("$wpdb->update($p.'ews_schedule',['status'=>'WFH'],['employee_id'=>%d,'work_date'=>'%s']);" % (OMAR, NEXT))
page = said(adm, NEXT, grid(adm, NEXT, [(OMAR, 'Business Trip', 'Office'), (SAM, 'Vacation', 'Office')]))
check('a conflict and a refused day in one save: both are told', 'another manager changed the same cell' in page and '1 change was not saved' in page and WHY in page)

# ------------------------------------------------------------------ after midnight in an overnight shift: the shift is still yesterday's
plan([(OMAR, PAST, 'WFH')])
php("update_option('ews_allow_overnight_shift',1,false); update_option('ews_working_hours',['start'=>'23:59','end'=>'23:58'],false);")
qs = grid(adm, PAST, [(EMP, 'WFH', None), (OMAR, 'Office', 'WFH'), (SAM, 'Vacation', None)])
check('the running shift\'s empty day is planned; a planned one is not changed, and no leave is made', qs.get('grid_saved') == '1' and qs.get('grid_paused') == '2' and [day(x, PAST) for x in (EMP, OMAR, SAM)] == ['WFH', 'WFH', None], qs)
qs = grid(adm, d(-2), [(EMP, 'WFH', None)])
check('...nor the day before it', qs.get('grid_paused') == '1' and day(EMP, d(-2)) is None, qs)
plan([(OMAR, PAST, 'WFH')])
page, qs = do_import(adm, upload(adm, 'domain_name,work_date,status,note\nemp1,%s,WFH,\nlp.omar,%s,Office,\n' % (PAST, PAST)).get('preview', ''))
check('...the same from a file', qs.get('imported') == '1' and day(EMP, PAST) == 'WFH' and day(OMAR, PAST) == 'WFH', qs)
php("delete_option('ews_allow_overnight_shift'); update_option('ews_working_hours',['start'=>'00:00','end'=>'23:59'],false);")

# ------------------------------------------------------------------ who may save
plan([])
qs = grid(mgr, NEXT, [(SAM, 'Office', None)])
check('a manager still cannot plan another department', day(SAM, NEXT) is None and qs.get('grid_invalid') == '1', qs)
qs = grid(emp, NEXT, [(EMP, 'Office', None)])
check('an employee still cannot plan', day(EMP, NEXT) is None and qs.get('http') in (403, 500), qs)

# ------------------------------------------------------------------ the CSV file
plan([(EMP, NEXT, 'Vacation')])
CSV = 'domain_name,work_date,status,note\n' + ''.join('%s,%s,%s,\n' % r for r in [('lp.omar', NEXT, 'Office'), ('lp.omar', PAST, 'Office'), ('lp.sam', NEXT, 'Vacation'), ('emp1', NEXT, 'Office')])
page, qs = do_import(adm, upload(adm, CSV).get('preview', ''))
check('CSV: the preview marks a past day, a leave and a day of leave', re.search(r'<strong>1</strong> row\(s\) ready to import.*?<strong[^>]*>3</strong> row\(s\) will be skipped', page, re.S) is not None and page.count(WHY) == 3, page.count(WHY))
check('...and the rest is imported', qs.get('imported') == '1' and [day(OMAR, NEXT), day(OMAR, PAST), day(SAM, NEXT), day(EMP, NEXT)] == ['Office', None, None, 'Vacation'], qs)
plan([(EMP, NEXT, 'Vacation')])
hq('full')
pre = upload(adm, CSV).get('preview', '')
hq('limited')
page, qs = do_import(adm, pre)
check('...a file previewed before limited mode is checked again', qs.get('imported') == '1' and qs.get('grid_paused') == '3' and [day(OMAR, NEXT), day(OMAR, PAST), day(SAM, NEXT), day(EMP, NEXT)] == ['Office', None, None, 'Vacation'], qs)
page = said(adm, TODAY, qs)
check('...and the page says so', '3 changes were not saved' in page and WHY in page)

# ------------------------------------------------------------------ the planner's draft
plan([])
SUN = php("echo date('Y-m-d',strtotime('next sunday',current_time('timestamp')));").strip()
php("update_option('ews_feature_schedule_planner',1,false); update_option('ews_working_days',[0,1,2,3,4],false); (new WorkforceOne\\Schedule\\Data\\WordPressPlannerPeopleStore($wpdb))->ensureSchema();")
WEEK = week(SUN)


def draft():
    return json.loads(php("echo wp_json_encode(get_transient('ews_sp_draft_'.get_user_by('login','admin')->ID.'_%s')?:null);" % SUN.replace('-', '')).splitlines()[-1])


def sp(action, **data):
    page = adm.req(att(SUN))[1]
    m = re.search(r'data-nonce="([^"]+)"', page)
    return adm.post(action, _wpnonce=m.group(1) if m else nonce(page, 'ews_sp_plan'), week=SUN, **data)


st, qs, _ = sp('ews_sp_plan')
dr = draft()
check('the planner makes a draft', qs.get('sp_msg') == 'planned' and dr and str(OMAR) in dr['cells'], qs)
D1 = WEEK[1]
st, qs, body = sp('ews_sp_edit', rev=dr['rev'], employee=OMAR, date=D1, status='Business Trip')
check('...a day of it can be changed', st == 200 and draft()['cells'][str(OMAR)][D1]['status'] == 'Business Trip', (st, body[:200]))
rev = draft()['rev']
st, qs, body = sp('ews_sp_edit', rev=rev, employee=OMAR, date=D1, status='Vacation')
check('...not to a leave, and it says why', st == 409 and WHY.replace('&quot;', '"') in json.loads(body)['message']['text'] and draft()['rev'] == rev, (st, body[:200]))
php("$k='ews_sp_draft_'.get_user_by('login','admin')->ID.'_%s'; $x=get_transient($k); $x['cells'][%d]['%s']['status']='Vacation'; set_transient($k,$x,3600);" % (SUN.replace('-', ''), OMAR, D1))
st, qs, _ = sp('ews_sp_apply', rev=rev)
check('...a leave put in the draft before the pause is not applied: nothing is', qs.get('sp_msg') == 'paused' and q("SELECT COUNT(*) AS n FROM {p}ews_schedule")[0]['n'] == '0', qs)
check('...and the page says why', WHY in said(adm, SUN, qs))
php("$k='ews_sp_draft_'.get_user_by('login','admin')->ID.'_%s'; $x=get_transient($k); $x['cells'][%d]['%s']['status']='WFH'; set_transient($k,$x,3600);" % (SUN.replace('-', ''), OMAR, D1))
check('...Refresh works', sp('ews_sp_refresh')[1].get('sp_msg') == 'refreshed')
st, qs, _ = sp('ews_sp_apply', rev=draft()['rev'])
check('...and Apply saves the week', qs.get('sp_msg') == 'applied' and day(OMAR, D1) == 'WFH', qs)
plan([])
sp('ews_sp_plan')
check('...Discard works', sp('ews_sp_discard')[1].get('sp_msg') == 'discarded' and draft() is None)
for a in ('ews_sp_ask', 'ews_sp_undo', 'ews_sp_chat_reset', 'ews_sp_employee_save'):
    check('...paused: %s' % a, sp(a, text='x')[1].get('wfo_sub') == 'limited')
php("update_option('ews_feature_schedule_planner',0,false); update_option('ews_working_days',[0,1,2,3,4,5,6],false);")

# ------------------------------------------------------------------ the rest stays paused, and the words say so
for a in ('ews31_att_single', 'ews31_employee_save', 'ews31_employee_archive', 'ews31_leave_save', 'ews_vacation_request_create', 'ews31_time_save', 'ews_shift_period_save', 'ews31_shifts_save', 'ews31_working_days_save',
          'ews31_general_leave_save', 'ews31_features_save', 'ews_swap_create', 'ews_schedule_change_request', 'ews_payroll_rate_save', 'ews_payroll_close'):
    st, qs, _ = adm.post(a, _wpnonce='x')
    check('still paused: %s' % a, st == 303 and qs.get('wfo_sub') == 'limited', (st, qs))
page = adm.req('/wp-admin/admin.php?page=ews31-employees')[1]
check('the bar says that planning keeps working', 'planning the schedule and exports keep working; other changes are paused until payment' in page)
check('...the manager reads it in the app, an employee does not', 'planning the schedule work as usual' in mgr.req('/app/')[1] and 'Sign In / Out works as usual' in emp.req('/app/')[1])
check('...and the Subscription page', 'planning the schedule, viewing and exports keep working' in adm.req('/wp-admin/admin.php?page=ews31-subscription')[1])

# ------------------------------------------------------------------ suspended, and full
plan([])
SAVE = nonce(adm.req(att(NEXT))[1], 'ews31_att_grid_save')
hq('blocked')
for a in ('ews31_att_grid_save', 'ews31_att_preview', 'ews31_att_import', 'ews_sp_plan', 'ews_sp_apply'):
    st, qs, _ = adm.post(a, _wpnonce=SAVE, week=NEXT, att_changes_json=json.dumps([{'employee': EMP, 'day': DATES[NEXT].index(NEXT), 'status': 'Office', 'original': None}]))
    check('suspended refuses it: %s' % a, qs.get('wfo_sub') == 'blocked' and day(EMP, NEXT) is None, (st, qs))
hq('full')
plan([(EMP, NEXT, 'Vacation')])
qs = grid(adm, NEXT, [(EMP, 'Office', 'Vacation'), (OMAR, 'Vacation', None)])
check('full: a leave day changes as before', qs.get('grid_saved') == '2' and 'grid_paused' not in qs and [day(EMP, NEXT), day(OMAR, NEXT)] == ['Office', 'Vacation'], qs)
qs = grid(adm, PAST, [(EMP, 'Office', None)])
check('...and so does a past day', qs.get('grid_saved') == '1' and day(EMP, PAST) == 'Office', qs)

print('%d / %d' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
