"""Nobody changes their own attendance or records their own leave (3.31.232, docs/tasks/own-records.md; #119, R91, R65, R49).

A manager, a supervisor and HR are refused on their own record: add, edit, Reset Day, an automatic rule, a direct correction and a direct leave. They go on with their
department. Auto Attendance is the department's. A WordPress administrator may, and the Audit Log marks it.
Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_own_records.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin) at http://127.0.0.1:8080. Wipes Workforce One test data and deletes the users it makes; never run against a real site.
"""
import html, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results, site_day, wp, HERE  # noqa: E402

REPORT = '/wp-admin/admin.php?page=ews31-time-report'
AUTO = '/wp-admin/admin.php?page=ews31-auto-attendance'
FIX = '/wp-admin/admin.php?page=ews31-corrections&tab=direct'
LEAVES = '/wp-admin/admin.php?page=ews31-leaves'
OWN = 'You cannot change your own attendance'
MARK = '(their own record)'
USERS = {'ormgr': 'ews_manager', 'orsup': 'ews_supervisor', 'orhr': 'ews_administrator', 'orfree': 'ews_administrator'}


def seed():
    wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
    out = php("""
        foreach(['ews_audit_log','ews_break_sessions','ews_auto_attendance_rules','ews_attendance_corrections','ews_leave_requests','ews_leave_balances','ews_company_calendar'] as $t) $wpdb->query("DELETE FROM {$p}$t");
        $wpdb->query("DELETE FROM {$p}ews_departments WHERE name LIKE 'OR %%'");
        update_option('ews_feature_corrections',1); update_option('ews_working_days',[0,1,2,3,4,5,6],false);
        $o=['u'=>[],'e'=>[],'d'=>[]];
        foreach(['a'=>'OR Alpha','b'=>'OR Beta'] as $k=>$n){$wpdb->insert($p.'ews_departments',['name'=>$n,'active'=>1]);$o['d'][$k]=(int)$wpdb->insert_id;}
        $emp=function($key,$name,$dept,$user,$active=1)use($wpdb,$p,&$o){$wpdb->insert($p.'ews_employees',['name'=>$name,'domain_name'=>$key,'email'=>$key.'@example.com','wp_user_id'=>$user?:null,'department_id'=>$dept?:null,'active'=>$active,'attendance_enabled'=>1]);$o['e'][$key]=(int)$wpdb->insert_id;};
        foreach(%s as $login=>$role){$u=username_exists($login)?:wp_create_user($login,$login.'pass',$login.'@example.com');(new WP_User($u))->set_role($role);$o['u'][$login]=(int)$u;}
        (new WP_User($o['u']['orsup']))->add_cap('ews_manage_auto_attendance');
        $emp('ormgr','Mona Manager',$o['d']['a'],$o['u']['ormgr']); $emp('orsup','Sami Supervisor',$o['d']['a'],$o['u']['orsup']); $emp('orhr','Hala Hr',$o['d']['a'],$o['u']['orhr']);
        $emp('orcol','Omar Colleague',$o['d']['a'],0); $emp('orbeta','Basma Beta',$o['d']['b'],0); $emp('orold','Mona Old',$o['d']['a'],$o['u']['ormgr'],0);
        $emp('oradm','Adam Admin',$o['d']['b'],(int)username_exists('admin'));
        $wpdb->query("DELETE FROM {$p}ews_leave_types WHERE name='OR Leave'"); $wpdb->insert($p.'ews_leave_types',['name'=>'OR Leave','active'=>1,'deduct_balance'=>1,'annual_entitlement'=>21]); $o['type']=(int)$wpdb->insert_id;
        echo wp_json_encode($o);
    """ % ('[' + ','.join("'%s'=>'%s'" % x for x in USERS.items()) + ']'))
    return json.loads(out.splitlines()[-1])


TODAY = site_day(300, '00:03')
DAY = php("echo gmdate('Y-m-d',strtotime('%s 12:00:00 -1 day'));" % TODAY)
O = seed()
E = O['e']
adm = Session('admin', 'admin')
S = {u: Session(u, u + 'pass') for u in USERS}
PEOPLE = {'ormgr': 'a manager', 'orsup': 'a supervisor', 'orhr': 'an EWS Administrator'}


def field(page, action, name='_wpnonce'):
    for f in re.findall(r'<form.*?</form>', page, re.S):
        if 'value="%s"' % action in f:
            m = re.search(r'name="%s" value="([^"]*)"' % name, f)
            if m:
                return m.group(1)
    return ''


def logs(key, day=None):
    return [(r['id'], r['event_type'], r['event_at'][11:16]) for r in q("SELECT id,event_type,event_at FROM {p}ews_time_logs WHERE employee_id=%d AND work_date='%s' ORDER BY id" % (E[key], day or DAY))]


def put(key, kind, hm, day=None):
    return int(php("$wpdb->insert($p.'ews_time_logs',['employee_id'=>%d,'user_id'=>0,'work_date'=>'%s','event_type'=>'%s','event_at'=>'%s %s:00','scheduled_status'=>'Office','source'=>'app']); echo $wpdb->insert_id;" % (E[key], day or DAY, kind, day or DAY, hm)))


def wipe():
    php("foreach(['ews_time_logs','ews_audit_log','ews_auto_attendance_rules'] as $t)$wpdb->query(\"DELETE FROM {$p}$t\");")


def audit(action):
    return [r['details'] for r in q("SELECT details FROM {p}ews_audit_log WHERE action='%s' ORDER BY id" % action)]


def report(s):
    return s.req(REPORT + '&start=%s&end=%s' % (DAY, DAY))[1]


def save(s, key, hm='09:00', kind='sign_in', time_id=0):
    n = field(s.req(REPORT + '&add_time=1')[1], 'ews31_time_save')
    return s.post('ews31_time_save', _wpnonce=n, time_id=time_id, employee_id=E[key], work_date=DAY, event_type=kind, event_at='%sT%s' % (DAY, hm), latitude='', longitude='', accuracy='')[1]


# ------------------------------------------------------------------ the Sign In / Out Report
for who, label in PEOPLE.items():
    s = S[who]
    wipe()
    mine, other = put(who, 'sign_in', '08:00'), put('orcol', 'sign_in', '08:00')
    form = lambda rid: 'name="time_id" value="%d"' % rid in s.req(REPORT + '&start=%s&end=%s&edit_time_id=%d' % (DAY, DAY, rid))[1]
    check('the edit form of their own row does not open for %s, a colleague\'s does' % label, not form(mine) and form(other))
    page = report(s)
    n_reset = field(page, 'ews31_time_reset')
    r = [save(s, who, '17:00', 'sign_out').get('time_error'), save(s, who, '07:00', time_id=mine).get('time_error')]
    r.append(s.post('ews31_time_reset', _wpnonce=n_reset, employee_id=E[who], work_date=DAY)[1].get('time_error'))
    check('%s is refused on their own record: add, edit, Reset Day' % label, r == ['own'] * 3 and logs(who) == [(str(mine), 'sign_in', '08:00')], (r, logs(who)))
    check('...told why, and nothing is in the Audit Log', OWN in s.req(REPORT + '&time_error=own')[1] and not audit('time_manual_add') + audit('time_manual_edit') + audit('time_reset'))
    r = [save(s, who, '07:30', time_id=other).get('time_error'), save(s, 'orcol', '07:30', time_id=mine).get('time_error')]
    check('...nor take a colleague\'s record, nor give theirs away', r == ['own'] * 2 and logs(who) == [(str(mine), 'sign_in', '08:00')] and logs('orcol') == [(str(other), 'sign_in', '08:00')], r)
    row = [x for x in re.findall(r'<tr.*?</tr>', page, re.S) if '<td>%s</td>' % who in x]
    check('...their own row has no buttons and says why, the colleague\'s has them', len(row) == 1 and 'Your own record' in row[0] and 'Reset Day' not in row[0] and 'edit_time_id' not in row[0] and page.count('>Reset Day</button>') == 1, row)
    r = [save(s, 'orcol', '17:00', 'sign_out').get('time_notice'), save(s, 'orcol', '08:15', time_id=other).get('time_notice'), save(s, 'orbeta').get('time_error')]
    got = logs('orcol')
    r.append(s.post('ews31_time_reset', _wpnonce=n_reset, employee_id=E['orcol'], work_date=DAY)[1].get('time_reset'))
    check('...they go on with their department, and only with it', r == ['saved', 'saved', 'scope', '2'] and [x[1:] for x in got] == [('sign_in', '08:15'), ('sign_out', '17:00')] and not logs('orcol') and not logs('orbeta'), (r, got))
    check('...with no mark in the Audit Log', MARK not in ' '.join(audit('time_manual_add') + audit('time_manual_edit') + audit('time_reset')))

wipe()
old = put('orold', 'sign_in', '08:00')
page = report(S['ormgr'])
check('an archived second record of the same person shows no buttons', 'Mona Old' in page and 'Your own record' in page and '>Reset Day</button>' not in page)
check('...and is refused too', save(S['ormgr'], 'orold', '07:00', time_id=old).get('time_error') == 'own' and logs('orold')[0][2] == '08:00')
check('...and the report still shows them their own records', 'Mona Manager' in S['ormgr'].req(REPORT + '&start=%s&end=%s&add_time=1' % (DAY, DAY))[1])

r = [save(adm, 'oradm').get('time_notice')]
mine = int(logs('oradm')[0][0])
r += [save(adm, 'oradm', '09:30', time_id=mine).get('time_notice'), save(adm, 'orcol').get('time_notice'), save(adm, 'orbeta', '09:40', time_id=mine).get('time_notice')]
put('oradm', 'sign_in', '08:00')
r.append(adm.post('ews31_time_reset', _wpnonce=field(report(adm), 'ews31_time_reset'), employee_id=E['oradm'], work_date=DAY)[1].get('time_reset'))
check('a WordPress administrator adds, edits and resets their own', r == ['saved'] * 4 + ['1'], r)
a, e, z = audit('time_manual_add'), audit('time_manual_edit'), audit('time_reset')
check('...and the Audit Log marks it, not what they do for others', a == ['Admin added Sign In for Adam Admin %s on %s' % (MARK, DAY), 'Admin added Sign In for Omar Colleague on %s' % DAY] and
      e == ['Admin edited Sign In for Adam Admin %s on %s' % (MARK, DAY), 'Admin edited Sign In for Basma Beta on %s / moved from %s' % (DAY, MARK)] and len(z) == 1 and z[0].endswith(' ' + MARK), (a, e, z))


# ------------------------------------------------------------------ automatic rules
def rule(s, key, rid=0, **over):
    n = field(s.req(AUTO)[1], 'ews_auto_attendance_save')
    data = {'action': 'ews_auto_attendance_save', '_wpnonce': n, 'rule_id': rid, 'employee_id': E[key], 'recurrence': 'weekly', 'weekdays[]': [0, 1, 2, 3, 4, 5, 6], 'sign_in_time': '00:01', 'sign_out_time': '', 'enabled': 1}
    data.update(over)
    st, body, h = s.req('/wp-admin/admin-post.php', data)
    loc = h.get('Location', '')
    return 'saved' if 'saved=1' in loc else re.sub(r'.*auto_error=', '', loc) or st


def rules():
    return {int(r['id']): (int(r['employee_id']), int(r['enabled'])) for r in q('SELECT id,employee_id,enabled FROM {p}ews_auto_attendance_rules ORDER BY id')}


def link(page, action, rid):
    m = re.search(r'href="([^"]*action=ews_auto_attendance_%s&(?:amp;|#038;)rule_id=%d[^"]*)"' % (action, rid), page)
    return html.unescape(m.group(1)).split('127.0.0.1:8080')[-1] if m else ''


def go(s, url):
    st, body, h = s.req(url) if url else (0, '', {})
    return re.sub(r'.*auto_error=', '', h.get('Location', '')) if 'auto_error=' in h.get('Location', '') else ('done' if st == 302 else st)


for who in ('ormgr', 'orsup'):
    s = S[who]
    wipe()
    check('%s cannot give themselves an automatic rule' % PEOPLE[who], rule(s, who) == 'own' and not rules(), rules())
    check('...and is told why', OWN in s.req(AUTO + '&auto_error=own')[1])
    check('...a colleague of the department gets one', rule(s, 'orcol') == 'saved' and list(rules().values()) == [(E['orcol'], 1)], rules())
    rid = list(rules())[0]
    page = s.req(AUTO)[1]
    off, gone = link(page, 'toggle', rid), link(page, 'delete', rid)
    check('...a rule of a colleague cannot become theirs', rule(s, who, rid) == 'own' and rules()[rid] == (E['orcol'], 1), rules())
    php("$wpdb->update($p.'ews_auto_attendance_rules',['employee_id'=>%d],['id'=>%d]);" % (E[who], rid))
    r = [rule(s, 'orcol', rid), rule(s, who, rid, sign_in_time='00:02'), go(s, off), go(s, gone)]
    check('...a rule of their own is not given away, edited, switched off or deleted by them', r == ['own'] * 4 and rules() == {rid: (E[who], 1)}, (r, rules()))
    page = s.req(AUTO)[1]
    check('...it is listed without buttons', 'Your own record' in page and not link(page, 'toggle', rid) and 'edit_rule=%d' % rid not in page)
    check('...nothing of it in the Audit Log', len(audit('auto_attendance_rule_create')) == 1 and not audit('auto_attendance_rule_update') + audit('auto_attendance_rule_toggle') + audit('auto_attendance_rule_delete'))
    php("$wpdb->insert($p.'ews_schedule',['employee_id'=>%d,'work_date'=>'%s','status'=>'Office']); do_action('ews_auto_attendance_tick');" % (E[who], TODAY))
    check('...and one from before this version goes on', [x[1] for x in logs(who, TODAY)] == ['sign_in'], logs(who, TODAY))

wipe()
rule(adm, 'orbeta')
rb = list(rules())[0]
page = adm.req(AUTO)[1]
s = S['ormgr']
mine = s.req(AUTO)[1]
opts = re.search(r'<select name="employee_id".*?</select>', mine, re.S).group(0)
check('a rule of another department is not listed, nor its people offered', 'Basma Beta' not in mine and 'Omar Colleague' in opts and 'Emp One' not in opts and 'Basma Beta' in page)
check('...nor opened, saved or taken over', 'name="rule_id" value="%d"' % rb not in s.req(AUTO + '&edit_rule=%d' % rb)[1] and [rule(s, 'orbeta'), rule(s, 'orbeta', rb), rule(s, 'orcol', rb)] == ['scope'] * 3 and rules() == {rb: (E['orbeta'], 1)}, rules())
rule(s, 'orcol')
rc = max(rules())
page = s.req(AUTO)[1]
off, gone = link(page, 'toggle', rc), link(page, 'delete', rc)
php("$wpdb->update($p.'ews_auto_attendance_rules',['employee_id'=>%d],['id'=>%d]);" % (E['orbeta'], rc))
check('...nor switched off or deleted', [go(s, off), go(s, gone)] == ['scope'] * 2 and rules()[rc] == (E['orbeta'], 1), rules())
php("$wpdb->update($p.'ews_auto_attendance_rules',['employee_id'=>%d],['id'=>%d]);" % (E['orcol'], rc))
check('...their department\'s they switch off and delete', [go(s, off), go(s, gone)] == ['done'] * 2 and rc not in rules(), rules())

wipe()
check('a WordPress administrator gives themselves a rule', rule(adm, 'oradm') == 'saved')
rid = list(rules())[0]
page = adm.req(AUTO)[1]
r = [rule(adm, 'oradm', rid), go(adm, link(page, 'toggle', rid)), go(adm, link(page, 'delete', rid)), rule(adm, 'orcol')]
got = [audit('auto_attendance_rule_' + x) for x in ('create', 'update', 'toggle', 'delete')]
check('...changes, switches off and deletes it, each marked in the Audit Log', r == ['saved', 'done', 'done', 'saved'] and [len(x) for x in got] == [2, 1, 1, 1] and all(x[0].endswith(MARK) for x in got) and MARK not in got[0][1], (r, got))

rule(adm, 'oradm')
rid = max(rules())
rule(adm, 'orcol', rid)
check('...one given to a colleague says where it came from', audit('auto_attendance_rule_update')[-1].endswith('/ moved from ' + MARK) and rules()[rid][0] == E['orcol'], audit('auto_attendance_rule_update'))
n = len(rules())
r = rule(S['ormgr'], 'orcol', 999999)
check('a rule that is gone is not saved', r == 500 and len(rules()) == n and len(audit('auto_attendance_rule_update')) == 2, (r, audit('auto_attendance_rule_update')))


# ------------------------------------------------------------------ the bulk Sign Out
def bulk(s):
    m = re.search(r'href="([^"]*action=ews_auto_attendance_bulk_sign_out[^"]*)"', s.req(AUTO)[1])
    return s.req(html.unescape(m.group(1)).split('127.0.0.1:8080')[-1])[2].get('Location', '') if m else ''


wipe()
for k in ('ormgr', 'orcol', 'orbeta', 'oradm'):
    put(k, 'sign_in', '00:00', TODAY)
loc = bulk(S['ormgr'])
state = {k: [x[1] for x in logs(k, TODAY)] for k in ('ormgr', 'orcol', 'orbeta', 'oradm')}
check('a manager\'s bulk Sign Out is their department\'s, without themselves', 'bulk_sign_out=1&' in loc and 'bulk_own=1' in loc and state == {'ormgr': ['sign_in'], 'orcol': ['sign_in', 'sign_out'], 'orbeta': ['sign_in'], 'oradm': ['sign_in']}, (loc, state))
check('...the page says that their own was left open', 'Your own Sign In was left open' in S['ormgr'].req(loc.split('127.0.0.1:8080')[-1])[1])
check('...and the Audit Log what it covered', audit('auto_sign_out_bulk') == ["Date=%s / signed_out=1 / skipped=0 / failed=0 / the manager's department only / own Sign In left open" % TODAY], audit('auto_sign_out_bulk'))
st, page, _ = S['orfree'].req(AUTO)
check('with no department: no rules, no names, no button, and the reason', st == 200 and 'You are not in a department' in page and 'Omar Colleague' not in page and 'bulk_sign_out' not in page, st)
check('...and no rule of theirs is saved', rule(S['orfree'], 'orcol') == 'scope' and not rules(), rules())
loc = bulk(adm)
state = {k: [x[1] for x in logs(k, TODAY)] for k in ('ormgr', 'orbeta', 'oradm')}
got = [x for x in audit('auto_sign_out') if MARK in x]
check('a WordPress administrator signs out everyone, their own marked', 'bulk_sign_out=3&' in loc and 'bulk_own' not in loc and all(v == ['sign_in', 'sign_out'] for v in state.values()) and len(got) == 1 and got[0].startswith('Adam Admin /'), (loc, state, got))


# ------------------------------------------------------------------ HR's direct correction
def fix(s, key):
    page = s.req(FIX)[1]
    n = field(page, 'ews_correction_direct')
    m = re.search(r'value="([^"]*#%d[^"]*)"' % E[key], page) or re.search(r'value="([^"]*\b%d\b[^"]*)"' % E[key], page)
    ref = html.unescape(m.group(1)) if m else str(E[key])
    return s.post('ews_correction_direct', _wpnonce=n, employee_ref=ref, target='sign_in', date=DAY, type='day', time_in='09:00', time_out='17:00', reason='Mission of that day')[1]


def corrections(key):
    return [r['status'] for r in q('SELECT status FROM {p}ews_attendance_corrections WHERE employee_id=%d' % E[key])]


wipe()
r = fix(S['orhr'], 'orhr')
check('HR cannot correct their own attendance alone', r.get('cx_error') == 'own_direct' and not corrections('orhr') and not logs('orhr'), (r, corrections('orhr'), logs('orhr')))
page = S['orhr'].req(FIX + '&cx_error=own_direct')[1]
check('...is told how it is asked for, and what was typed is kept', 'You cannot correct your own attendance here' in page and 'Mission of that day' in page)
r = fix(S['orhr'], 'orcol')
check('...a colleague they correct at once, with no mark', r.get('cx_done') == 'direct' and corrections('orcol') == ['approved'] and len(logs('orcol')) == 2 and MARK not in ' '.join(audit('correction_direct')), (r, corrections('orcol')))
r = fix(S['orfree'], 'orhr')
check('...and somebody else in HR corrects theirs', r.get('cx_done') == 'direct' and corrections('orhr') == ['approved'], r)
r = fix(adm, 'oradm')
check('a WordPress administrator corrects their own, marked in the Audit Log', r.get('cx_done') == 'direct' and audit('correction_direct')[-1].startswith('Adam Admin %s %s: ' % (MARK, DAY)), (r, audit('correction_direct')))


# ------------------------------------------------------------------ a leave recorded as approved
def leave(s, key, **more):
    n = field(s.req(LEAVES)[1], 'ews_admin_leave_record')
    return s.post('ews_admin_leave_record', _wpnonce=n, employee_id=E[key], leave_type_id=O['type'], start_date=TODAY, end_date=TODAY, reason='x', **more)[1]


def left(key):
    return (len(q('SELECT id FROM {p}ews_leave_requests WHERE employee_id=%d' % E[key])), len(q('SELECT id FROM {p}ews_leave_balances WHERE employee_id=%d' % E[key])))


for who in ('ormgr', 'orhr'):
    r = leave(S[who], who)
    check('%s cannot record a leave for themselves; nothing is written' % PEOPLE[who], 'You cannot record a leave for yourself' in r.get('leave_record_error', '').replace('%20', ' ') and left(who) == (0, 0), (r, left(who)))
php("update_option('ews_feature_leave_limits',1,true);")
r = leave(S['orhr'], 'orhr', limit_yes='x')
php("update_option('ews_feature_leave_limits',0,true);")
check('...also with the answer to "over the limit, record it?"', 'leave_record_error' in r and left('orhr') == (0, 0), r)
r = leave(S['ormgr'], 'orcol')
check('...for a colleague it is recorded, with no mark', r.get('leave_recorded') == '1' and left('orcol')[0] == 1 and MARK not in audit('admin_leave_record')[-1], r)
r = leave(adm, 'oradm')
check('a WordPress administrator records their own, marked in the Audit Log', r.get('leave_recorded') == '1' and audit('admin_leave_record')[-1].startswith('Adam Admin %s / OR Leave / ' % MARK), (r, audit('admin_leave_record')))

# The people of this test go again: a later suite finds the site as it was.
php("""require_once ABSPATH.'wp-admin/includes/user.php';
    foreach(%s as $u)wp_delete_user($u);
    foreach(['ews_employees','ews_time_logs','ews_schedule','ews_attendance_corrections','ews_leave_requests','ews_leave_balances','ews_auto_attendance_rules'] as $t)$wpdb->query("DELETE FROM {$p}$t");
    update_option('ews_feature_corrections',0,false); $wpdb->query("DELETE FROM {$p}ews_leave_types WHERE name='OR Leave'"); $wpdb->query("DELETE FROM {$p}ews_departments WHERE name LIKE 'OR %%'");""" % json.dumps(list(O['u'].values())))
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
