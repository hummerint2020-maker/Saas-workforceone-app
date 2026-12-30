"""The most people away on one day, and closed days (3.31.226, docs/tasks/leave-limit.md, mockup docs/mockups/leave-limit/), HTTP on a real site.

Pins: off by default (no field, no tab, no script, the handlers refuse, no table); the switch makes the table; a full day stops a request and says which day,
a waiting leave takes a place, and a refused, withdrawn or cancelled one gives it back; "warn only" stops nobody and is not told to the employee; closed days
with their reason, a type still allowed, sick leave never stopped; a share of the people; the answer to the form (no name, no number); the approver's block
(names, counts, the same number of queries for one card and many, both layouts, the Leave page); HR is asked first and the Audit Log keeps it; two
administrators changing one row; six people and one last place; the connection lost in the middle; a missing table; switched off again.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_leave_limit.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes Workforce One leave data.
"""
import datetime, json, os, re, subprocess, sys, time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import HERE, S, WP, Session, check, php, q, results, today, wp  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
SAVED = os.path.join(S, 'leave_limit_saved.ser')
php("""file_put_contents('%s',serialize(['o'=>$wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%%' AND option_name NOT LIKE 'ews\\\\_presence\\\\_kiosk%%'",ARRAY_A),
    'w'=>$wpdb->get_results("SELECT id,approval_mode,active FROM {$p}ews_approval_workflows",ARRAY_A),'t'=>$wpdb->get_results("SELECT * FROM {$p}ews_leave_types",ARRAY_A)]));""" % SAVED)

# A Sunday three weeks ahead or more, with six weeks after it in the same year (a leave never crosses the new year).
base = today + datetime.timedelta(days=21)
if (base + datetime.timedelta(days=60)).year != today.year:
    base = datetime.date(today.year + 1, 1, 10) if today.year == base.year or base.month == 12 else base
while base.isoweekday() != 7:
    base += datetime.timedelta(days=1)


def day(n):
    return (base + datetime.timedelta(days=n)).isoformat()


I = json.loads(php("""
    foreach(['ews_leave_requests','ews_leave_balances','ews_leave_schedule_snapshots','ews_approval_requests','ews_approval_steps','ews_notifications','ews_audit_log'] as $t)$wpdb->query("DELETE FROM {$p}$t");
    $wpdb->query("DROP TABLE IF EXISTS {$p}ews_leave_limits");
    foreach(['ews_feature_leave_limits','ews_feature_leave_files','ews_feature_office_minimum','ews_feature_leave_holidays','ews_feature_approvals_overdue_first'] as $o)delete_option($o);
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%%ews_leave_days_%%' OR option_name LIKE '%%ews_leave_limit%%'");
    update_option('ews_feature_my_approvals',1,false);update_option('ews_feature_my_requests_leave',1,false);update_option('ews_working_days',[0,1,2,3,4],false);
    $wpdb->query("UPDATE {$p}ews_approval_workflows SET active=0 WHERE workflow_key='vacation'");
    $wpdb->query("UPDATE {$p}ews_leave_types SET active=0");
    $type=function($name,$kind)use($wpdb,$p){$id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ews_leave_types WHERE name=%%s",$name));$r=['name'=>$name,'annual_entitlement'=>200,'deduct_balance'=>1,'active'=>1,'kind'=>$kind,'after_days'=>$kind==='unplanned'?5:0];
        if($id)$wpdb->update($p.'ews_leave_types',$r,['id'=>$id]);else{$wpdb->insert($p.'ews_leave_types',$r);$id=(int)$wpdb->insert_id;}return $id;};
    $annual=$type('Annual Leave','planned');$study=$type('LL Study','planned');$sick=$type('Sick Leave','unplanned');
    (new ReflectionMethod('EWS_Manager_V31_1','ensure_departments_schema'))->invoke(new EWS_Manager_V31_1());
    $wpdb->query("DELETE FROM {$p}ews_departments WHERE code IN ('LLA','LLB')");
    $dep=[];foreach(['LLA'=>'LL Support','LLB'=>'LL Sales'] as $c=>$n){$wpdb->insert($p.'ews_departments',['name'=>$n,'code'=>$c]+(in_array('active',$wpdb->get_col("SHOW COLUMNS FROM {$p}ews_departments"),true)?['active'=>1]:[]));$dep[$c]=(int)$wpdb->insert_id;}
    $eid=(int)json_decode(file_get_contents(getenv('S').'/ids.json'))->eid;$wpdb->update($p.'ews_employees',['department_id'=>$dep['LLA'],'name'=>'Omar Adel'],['id'=>$eid]);
    $people=[];foreach(['Sara Mahmoud','Karim Hassan','Nour Samy','Mona Fathy','Ali Zaki','Hany Nabil','Dina Lotfy'] as $i=>$n){
        $l='ll'.($i+1);$u=username_exists($l)?:wp_create_user($l,$l.'pass',$l.'@example.com');$wpdb->insert($p.'ews_employees',['name'=>$n,'domain_name'=>$l,'email'=>$l.'@example.com','wp_user_id'=>$u,'active'=>1,'attendance_enabled'=>1,'department_id'=>$i<6?$dep['LLA']:$dep['LLB']]);
        $people[$n]=['id'=>(int)$wpdb->insert_id,'user'=>(int)$u,'login'=>$l];}
    $hol=$wpdb->get_col("SHOW TABLES LIKE '%%ews_company_events'");foreach($hol as $h)$wpdb->query($wpdb->prepare("DELETE FROM $h WHERE event_date BETWEEN %%s AND %%s",'%s','%s'));
    echo wp_json_encode(compact('annual','study','sick','dep','eid','people'));
""" % (day(-40), day(70))).splitlines()[-1])
A, STUDY, SICK, DEP, SALES = I['annual'], I['study'], I['sick'], I['dep']['LLA'], I['dep']['LLB']
P = I['people']
emp, adm = Session('emp1', 'emp1pass'), Session('admin', 'admin')
LEAVES = '/wp-admin/admin.php?page=ews31-leaves'
TAB = LEAVES + '&tab=limits'


def clear():
    php("$wpdb->query(\"DELETE FROM {$p}ews_leave_requests\"); $wpdb->query(\"DELETE FROM {$p}ews_leave_schedule_snapshots\"); $wpdb->query(\"UPDATE {$p}ews_leave_balances SET used=0,pending=0\"); $wpdb->query(\"DELETE FROM {$p}ews_schedule\");")


def away(name, a, b, status='Approved', type_id=None):
    return int(php("$wpdb->insert($p.'ews_leave_requests',['employee_id'=>%d,'leave_type_id'=>%d,'start_date'=>'%s','end_date'=>'%s','requested_days'=>1,'reason'=>'private words','status'=>'%s','requested_by'=>1,'requested_at'=>current_time('mysql')]); echo $wpdb->insert_id;"
                   % (P[name]['id'] if name in P else I['eid'], type_id or A, day(a), day(b), status)))


def rules(*rows):
    """The rows of the table, written directly."""
    php("$wpdb->query(\"DELETE FROM {$p}ews_leave_limits\"); foreach(json_decode('%s',true) as $r)$wpdb->insert($p.'ews_leave_limits',$r+['kind'=>'limit','department_id'=>%d,'amount'=>3,'unit'=>'people','action'=>'stop']);" % (json.dumps(rows), DEP))
    return [int(r['id']) for r in q("SELECT id FROM {p}ews_leave_limits ORDER BY id")]


def ask(a, b, type_id=None, who=emp):
    """The New request sheet: the redirect's keys."""
    st, qs, _ = who.post('ews_vacation_request_create', _wpnonce=who.nonce('ews_vacation_request_create', 'requests'), ews_return='requests', leave_type_id=type_id or A, start_date=day(a), end_date=day(b), reason='')
    return qs


def mine():
    return q("SELECT id,status,start_date,end_date FROM {p}ews_leave_requests WHERE employee_id=%d" % I['eid'])


def field(who=emp, view='requests'):
    m = re.search(r'data-ll data-url="[^"]*" data-nonce="([^"]+)"', who.req('/app/?ews_view=' + view)[1])
    return m.group(1) if m else None


def strip(a, b, type_id=None, who=emp, nonce=None):
    php("$wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%ews_leave_days_%'\"); wp_cache_flush();")
    st, _, body = who.post('ews_leave_days', nonce=nonce if nonce is not None else field(who), type=type_id or A, start=day(a), end=day(b))
    return st, (json.loads(body) if body.startswith('{') else {'raw': body})


def states(ans):
    return re.findall(r'<li class="is-(\w+)">', ans.get('html', ''))


def nonce_of(s, url, action):
    for f in re.findall(r'<form.*?</form>', s.req(url)[1], re.S):
        if 'name="action" value="%s"' % action in f:
            m = re.search(r'name="_wpnonce" value="([^"]+)"', f)
            if m:
                return m.group(1)
    return ''


def switch(on):
    page = adm.req('/wp-admin/admin.php?page=ews31-features')[1]
    n = re.search(r'name="_wpnonce" value="([^"]+)"', [f for f in re.findall(r'<form.*?</form>', page, re.S) if 'value="ews31_features_save"' in f][0]).group(1)
    data = {'_wpnonce': n, 'section': 'leave_limits', 'leave_limits_present': '1'}
    if on:
        data['leave_limits_enabled'] = '1'
    return adm.post('ews31_features_save', **data)


# ------------------------------------------------------------------ off
page = emp.req('/app/?ews_view=requests')[1]
check('off: the form has nothing new', 'data-ll' not in page and 'leave-limits' not in page)
check('off: no tab, and its address shows the Leaves page', 'tab=limits' not in adm.req(LEAVES)[1] and 'Most people away' not in adm.req(TAB)[1])
check('off: the form question is refused', emp.post('ews_leave_days', nonce='x', type=A, start=day(0), end=day(1))[0] == 404)
check('off: the lists cannot be changed', adm.post('ews_leave_limit_save', kind='limit', _wpnonce='x')[0] == 403)
check('off: no table', not q("SHOW TABLES LIKE '%ews_leave_limits'"))
check('off: a request goes as before', 'leave_sent' in ask(0, 0) and len(mine()) == 1, emp.last_location)
clear()

# ------------------------------------------------------------------ on
st, qs, _ = switch(True)
check('the switch is saved and makes the table', bool(q("SHOW TABLES LIKE '%ews_leave_limits'")) and php("echo (int)get_option('ews_feature_leave_limits');") == '1', (st, qs))
check('the switch is in the Audit Log', bool(q("SELECT id FROM {p}ews_audit_log WHERE action='leave_limits_feature_update'")))
check('on, with no limit: a request goes', 'leave_sent' in ask(0, 0))
clear()
page = adm.req(TAB)[1]
check('the tab is there, with the two lists', 'Most people away on one day' in page and 'Closed days' in page and 'No limit yet' in page and 'nav-tab-active' in page)
for t in ('', '&tab=return', '&tab=holidays'):
    check('the tab bar links to it%s' % (t and ' (%s)' % t[5:]), 'tab=limits' in adm.req(LEAVES + t)[1])

# ------------------------------------------------------------------ the lists
form = adm.req(TAB + '&ll_edit=limit')[1]
check('the form lists the departments with their people', 'LL Support (7)' in form and 'LL Sales (1)' in form and 'Whole company' in form)


def save(url=TAB + '&ll_edit=limit', **data):
    base_data = {'_wpnonce': nonce_of(adm, url, 'ews_leave_limit_save'), 'kind': 'limit', 'id': '0', 'rev': '0', 'department': DEP, 'amount': '3', 'unit': 'people', 'over': 'stop', 'period': 'all', 'types_which': 'all'}
    return adm.post('ews_leave_limit_save', **{**base_data, **data})[1]


check('a limit is added', save().get('ll_saved') == '1')
row = q("SELECT * FROM {p}ews_leave_limits")
check('as it was typed', len(row) == 1 and (row[0]['kind'], row[0]['amount'], row[0]['unit'], row[0]['action'], row[0]['start_on'], row[0]['leave_types']) == ('limit', '3', 'people', 'stop', None, ''), row)
check('and is in the Audit Log in words', any('LL Support · 3 people · all year · all planned · stop' in r['details'] for r in q("SELECT details FROM {p}ews_audit_log WHERE action='leave_limit_added'")))
r = save(amount='0', over='warn')
check('a wrong number is refused, and the form keeps what was typed', r.get('ll_error') == 'amount' and re.search(r'value="warn" selected', adm.req('/wp-admin/admin.php?page=ews31-leaves&tab=limits&ll_edit=limit&ll_error=amount')[1].split('ews-ll-form')[-1].replace("selected='selected'", 'selected')) is not None, r)
check('a department that does not exist is refused', save(department='99999').get('ll_error') == 'department')
check('dates the wrong way round are refused', save(period='dates', start_on=day(5), end_on=day(1)).get('ll_error') == 'dates')
check('nothing was saved by them', len(q("SELECT id FROM {p}ews_leave_limits")) == 1)
rid = int(row[0]['id'])
r = adm.post('ews_leave_limits_rows', _wpnonce=nonce_of(adm, TAB, 'ews_leave_limits_rows'), **{'rows[%d][rev]' % rid: '1', 'rows[%d][was]' % rid: '3|people|stop', 'rows[%d][amount]' % rid: '2', 'rows[%d][unit]' % rid: 'people', 'rows[%d][over]' % rid: 'warn'})[1]
now = q("SELECT amount,action,rev FROM {p}ews_leave_limits")[0]
check('the number and what happens are changed in the list', r.get('ll_saved') == '1' and (now['amount'], now['action'], now['rev']) == ('2', 'warn', '2'), (r, now))
r = save(id=rid, rev='1', amount='9')
check('a form opened before that change does not overwrite it', r.get('ll_error') == 'stale' and q("SELECT amount FROM {p}ews_leave_limits")[0]['amount'] == '2', r)
check('"between two dates" without dates is refused, not saved as all year', save(period='dates').get('ll_error') == 'dates' and len(q("SELECT id FROM {p}ews_leave_limits")) == 1)
wrong = save(id=rid, rev='2', amount='0')
php("$wpdb->query(\"UPDATE {$p}ews_leave_limits SET amount=7,rev=3\");")
back = adm.req('/wp-admin/admin.php?page=ews31-leaves&tab=limits&ll_edit=%d&ll_error=amount' % rid)[1].split('ews-ll-form')[-1]
check('a refused form keeps the copy it was opened with', wrong.get('ll_error') == 'amount' and 'name="rev" value="2"' in back, back[:600])
php("$wpdb->query(\"UPDATE {$p}ews_leave_limits SET amount=2,rev=2\");")
second = save(amount='4')
a2, b2 = [int(x['id']) for x in q("SELECT id FROM {p}ews_leave_limits ORDER BY id")]
r = adm.post('ews_leave_limits_rows', _wpnonce=nonce_of(adm, TAB, 'ews_leave_limits_rows'), **{'rows[%d][rev]' % a2: '1', 'rows[%d][was]' % a2: '9|people|stop', 'rows[%d][amount]' % a2: '8', 'rows[%d][unit]' % a2: 'people', 'rows[%d][over]' % a2: 'stop',
                                                                                                  'rows[%d][rev]' % b2: '1', 'rows[%d][was]' % b2: '4|people|stop', 'rows[%d][amount]' % b2: '6', 'rows[%d][unit]' % b2: 'people', 'rows[%d][over]' % b2: 'stop'})[1]
check('a row someone else changed does not hold back the others', r.get('ll_error') == 'stale' and r.get('ll_saved') == '1' and [x['amount'] for x in q("SELECT amount FROM {p}ews_leave_limits ORDER BY id")] == ['2', '6'], r)
php("$wpdb->query(\"DELETE FROM {$p}ews_leave_limits WHERE id=%d\");" % b2)
check('closed days need a reason', save(kind='closed', name='', start_on=day(14), end_on=day(18)).get('ll_error') == 'name')
check('closed days are added', save(kind='closed', name='New branch opening', start_on=day(14), end_on=day(18), **{'types[]': STUDY}).get('ll_saved') == '1')
page = adm.req(TAB)[1]
check('the list says who, when and what stays open', 'New branch opening' in page and 'LL Study, Sick Leave' in page, page[page.find('Closed days'):][:900])
cid = int(q("SELECT id FROM {p}ews_leave_limits WHERE kind='closed'")[0]['id'])
n = re.search(r'id="ews-ll-del-%d".*?name="_wpnonce" value="([^"]+)"' % cid, page, re.S).group(1)
check('deleting with an old copy is refused', adm.post('ews_leave_limit_delete', _wpnonce=n, id=cid, rev=7)[1].get('ll_error') == 'stale')
check('and with this one it is deleted, and logged', adm.post('ews_leave_limit_delete', _wpnonce=n, id=cid, rev=1)[1].get('ll_saved') == 'deleted' and bool(q("SELECT id FROM {p}ews_audit_log WHERE action='leave_closed_deleted'")))
check('an employee cannot open or change the lists', emp.post('ews_leave_limit_save', kind='limit', _wpnonce='x')[0] == 403)

# ------------------------------------------------------------------ a full day (the mockup's week)
rules({'amount': 3})
clear()
w = away('Nour Samy', 0, 2, 'Pending')
away('Sara Mahmoud', 1, 3)
away('Karim Hassan', 2, 4)
FULL = 'limit_full_' + day(2).replace('-', '')
r = ask(0, 4)
check('a leave over a full day is refused, naming the day', r.get('leave_error') == FULL and not mine(), r)
page = emp.req('/app/?ews_view=requests&leave_error=' + FULL)[1]
check('the message says which day', 'is full: the most people away on that day has been reached' in page)
check('and names nobody', 'Sara Mahmoud' not in page and 'Nour Samy' not in page)
check('the days around it are free: the third place is taken', 'leave_sent' in ask(3, 4) and len(mine()) == 1, emp.last_location)
clear()
w = away('Nour Samy', 0, 2, 'Pending')
s2 = away('Sara Mahmoud', 1, 3)
away('Karim Hassan', 2, 4)
st, ans = strip(0, 4)
check('the form shows the days: free, free, full, free, free', states(ans) == ['free', 'free', 'full', 'free', 'free'] and ans['stop'] is True, ans)
check('with the nearest five free days', 'data-start="%s" data-end="%s"' % (day(7), day(11)) in ans['html'], ans['html'][-500:])
check('and no name, no number of people, not the limit', not any(x in ans['html'] for x in ('Sara', 'Karim', 'Nour', 'private', '3 ', ' 3')), ans['html'])
check('sick leave gets no strip and is never stopped', strip(0, 4, SICK)[1] == {'html': '', 'stop': False} and 'leave_sent' in ask(2, 2, SICK), emp.last_location)
clear()
w = away('Nour Samy', 2, 2, 'Pending')
away('Sara Mahmoud', 2, 2)
k = away('Karim Hassan', 2, 2)
check('full', ask(2, 2).get('leave_error') == FULL)
for how, sql in (('refused', "status='Rejected' WHERE id=%d" % w), ('cancelled', "status='Cancelled' WHERE id=%d" % k)):
    php("$wpdb->query(\"UPDATE {$p}ews_leave_requests SET %s\");" % sql)
    check('a %s leave gives its place back' % how, strip(2, 2)[1]['stop'] is False)
    php("$wpdb->query(\"UPDATE {$p}ews_leave_requests SET status='Approved'\");")
php("$wpdb->update($p.'ews_employees',['active'=>0],['id'=>%d]);" % P['Karim Hassan']['id'])
check('someone archived takes no place', strip(2, 2)[1]['stop'] is False)
php("$wpdb->update($p.'ews_employees',['active'=>1],['id'=>%d]);" % P['Karim Hassan']['id'])
php("$wpdb->update($p.'ews_leave_requests',['leave_type_id'=>%d],['id'=>%d]);" % (SICK, k))
check('someone on sick leave takes one', ask(2, 2).get('leave_error') == FULL)
rules({'amount': 3, 'leave_types': str(A)})
check('but not in a limit on named types', strip(2, 2)[1]['stop'] is False)
clear()

# ------------------------------------------------------------------ warn only, a share, two limits
rules({'amount': 1, 'action': 'warn'})
away('Sara Mahmoud', 0, 0)
check('warn only: the employee is told nothing', strip(0, 0)[1] == {'html': '', 'stop': False})
check('and the request goes', 'leave_sent' in ask(0, 0))
clear()
rules({'amount': 20, 'unit': 'percent'})   # 20% of 7 people = 1
away('Sara Mahmoud', 0, 0)
check('a share of the people is rounded down', ask(0, 0).get('leave_error', '').startswith('limit_full_') and '1 of 7 now' in adm.req(TAB)[1])
rules({'amount': 5}, {'department_id': 0, 'amount': 2})
away('Dina Lotfy', 0, 0)
st, ans = strip(0, 0)
check('the whole company\'s limit counts other departments, and says so without "your department"', ans['stop'] and 'Your department' not in ans['html'], ans)
rules({'amount': 50})
check('a limit larger than the department says it never stops anyone', 'This never stops anyone: there are 7 people.' in adm.req(TAB)[1])
clear()

# ------------------------------------------------------------------ closed days
cl = rules({'kind': 'closed', 'name': 'New branch opening', 'amount': 0, 'start_on': day(14), 'end_on': day(18), 'leave_types': str(STUDY)})
st, ans = strip(14, 18)
check('closed days: the reason, the dates and what stays open', states(ans) == ['closed'] * 5 and ans['stop'] and 'New branch opening' in ans['html'] and 'LL Study' in ans['html'] and 'Sick Leave' in ans['html'] and 'data-ll-take' not in ans['html'], ans)
r = ask(13, 14)
CLOSED = 'limit_closed_%s_%d' % (day(14).replace('-', ''), cl[0])
check('a request over them is refused', r.get('leave_error') == CLOSED and not mine(), r)
check('and the message says why', 'New branch opening' in emp.req('/app/?ews_view=requests&leave_error=' + CLOSED)[1])
check('a type still allowed goes', 'leave_sent' in ask(14, 14, STUDY))
check('sick leave goes', 'leave_sent' in ask(15, 15, SICK))
clear()

# ------------------------------------------------------------------ the question of the form
rules({'amount': 1})
n = field()
check('a wrong nonce is refused', strip(0, 0, nonce='bad')[0] == 403)
check('nonsense dates say nothing', emp.post('ews_leave_days', nonce=n, type=A, start='2027-13-40', end='x')[2] == '{"html":"","stop":false}')
check('three years ahead says nothing', strip(1100, 1101)[1] == {'html': '', 'stop': False})
if time.time() % 60 > 35:   # the count starts again with each minute of the clock: all of them in one
    time.sleep(60.5 - time.time() % 60)
code = [emp.post('ews_leave_days', nonce=n, type=A, start=day(0), end=day(0))[0] for _ in range(31)]
check('more than 30 questions a minute are refused', code[-1] == 429 and code[5] == 200, code)
import urllib.request  # noqa: E402
try:
    c = urllib.request.urlopen(urllib.request.Request('http://127.0.0.1:8080/wp-admin/admin-post.php', data=b'action=ews_leave_days')).status
except urllib.error.HTTPError as e:
    c = e.code
check('logged out: refused', c == 400, c)
long = strip(0, 30)[1]
check('a long leave on free days: one line, no tiles', 'days are available' in long['html'] and not states(long), long)
check('the Leave page has the same field', field(view='vacation') is not None or 'ews_view=requests' in emp.req('/app/?ews_view=vacation')[2].get('Location', ''))

# ------------------------------------------------------------------ HR records
rules({'amount': 1})
clear()
away('Sara Mahmoud', 0, 4)
php("$wpdb->query(\"DELETE FROM {$p}ews_audit_log\");")


def record(name, a, b, type_id=None, **more):
    return adm.post('ews_admin_leave_record', _wpnonce=nonce_of(adm, LEAVES, 'ews_admin_leave_record'), employee_id=P[name]['id'], leave_type_id=type_id or A, start_date=day(a), end_date=day(b), reason='a private reason', **more)[1]


r = record('Karim Hassan', 0, 1)
page = adm.req('/wp-admin/admin.php?page=ews31-leaves&leave_limit_ask=1')[1]
check('HR is asked before anything is saved', r.get('leave_limit_ask') == '1' and len(q("SELECT id FROM {p}ews_leave_requests")) == 1 and 'Record it anyway' in page and '2 away, 1 allowed (LL Support)' in page, r)
check('the reason is not in the address', 'private' not in adm.last_location)
seal = re.search(r'name="limit_yes" value="([^"]+)"', page).group(1)
away('Nour Samy', 1, 1)
r = record('Karim Hassan', 0, 1, limit_yes=seal)
check('the days changed since: asked again', r.get('leave_limit_ask') == '1' and '3 away, 1 allowed' in adm.req('/wp-admin/admin.php?page=ews31-leaves&leave_limit_ask=1')[1], r)
seal = re.search(r'name="limit_yes" value="([^"]+)"', adm.req('/wp-admin/admin.php?page=ews31-leaves&leave_limit_ask=1')[1]).group(1)
r = record('Karim Hassan', 0, 1, limit_yes=seal)
check('a yes records it, approved', r.get('leave_recorded') == '1' and q("SELECT status FROM {p}ews_leave_requests WHERE employee_id=%d" % P['Karim Hassan']['id']) == [{'status': 'Approved'}], r)
log = q("SELECT details FROM {p}ews_audit_log WHERE action='leave_limit_over'")
check('and the Audit Log keeps who, which days and how many', len(log) == 1 and 'Karim Hassan' in log[0]['details'] and '3 away, 1 allowed' in log[0]['details'], log)
check('a day with room is recorded without a question', record('Mona Fathy', 7, 7).get('leave_recorded') == '1' and len(q("SELECT id FROM {p}ews_audit_log WHERE action='leave_limit_over'")) == 1)
check('sick leave is recorded without a question', record('Mona Fathy', 0, 0, SICK).get('leave_recorded') == '1')
rules({'kind': 'closed', 'name': 'Stocktake', 'amount': 0, 'start_on': day(20), 'end_on': day(25)})
r = record('Mona Fathy', 21, 22)
check('closed days ask HR too', r.get('leave_limit_ask') == '1' and 'closed for leave (Stocktake)' in adm.req('/wp-admin/admin.php?page=ews31-leaves&leave_limit_ask=1')[1], r)

# ------------------------------------------------------------------ the approver
clear()
rules({'amount': 3})
r = ask(0, 4)
away('Nour Samy', 0, 2, 'Pending')
away('Sara Mahmoud', 1, 3)
away('Karim Hassan', 2, 4)
page = adm.req('/app/?ews_view=approvals')[1]
card = [c for c in re.findall(r'<article.*?</article>', page, re.S) if '<b>Omar Adel</b>' in c][0]
check('the card says who is away on those days', all(x in card for x in ('Away on these days', 'Limit: 3 a day', 'Sara Mahmoud', 'Karim Hassan', 'Nour Samy')))
check('with a count for each day, his own leave in it', re.findall(r'wfo-ll-c is-(\w+)">(\d+)', card) == [('ok', '2'), ('last', '3'), ('over', '4'), ('last', '3'), ('ok', '2')], re.findall(r'wfo-ll-c is-(\w+)">(\d+)', card))
check('and the day over the limit, sent before it', 'is over the limit: 4 away, 3 allowed.' in card and 'took its place when it was sent' in card)
check('never the others\' reasons, and one number only', 'private words' not in card and 'Others in the department away' not in card)
php("update_option('ews_feature_approvals_overdue_first',1,true);")
page = adm.req('/app/?ews_view=approvals')[1]
card = [c for c in re.findall(r'<article.*?</article>', page, re.S) if '>Omar Adel</b>' in c][0]
check('overdue first: the day over the limit is on the card before it is opened', '4 on leave, 3 allowed' in card and 'Away on these days' in card, card[:1500])
php("update_option('ews_feature_approvals_overdue_first',0,true); update_option('ews_feature_leave_page',1);")
page = adm.req('/app/?ews_view=vacation')[1]
check('the Leave page shows the same block', 'Away on these days' in page and 'is over the limit: 4 away, 3 allowed.' in page)
check('an employee sees nobody', all('Sara Mahmoud' not in emp.req('/app/?ews_view=' + v)[1] for v in ('requests', 'vacation', 'approvals')))

COUNT = """wp_set_current_user(1); $o=new EWS_Manager_V31_1(); $r=function($n)use($o){$p=new ReflectionProperty($o,$n);$p->setAccessible(true);return $p;}; $r('my_approvals_full')->setValue($o,true);
    $m=new ReflectionMethod($o,'my_approvals_items');$m->setAccessible(true); $seen=0; add_filter('query',function($q)use(&$seen){if(strpos($q,'ews_leave_limits')!==false||strpos($q,'r.start_date BETWEEN')!==false||strpos($q,'COUNT(*) people')!==false)$seen++;return $q;}); $x=$m->invoke($o); echo $seen.' '.count($x);"""
few = php(COUNT).split()
for i, nm in enumerate(list(P)[:6]):
    away(nm, 7 + i, 8 + i, 'Pending')
many = php(COUNT).split()
check('as many reads for ten cards as for two', few[0] == many[0] and int(many[1]) > int(few[1]) + 4, (few, many))
i = int([m['id'] for m in mine()][0])
form = [f for f in re.findall(r'<form.*?</form>', adm.req('/app/?ews_view=approvals')[1], re.S) if 'name="request_id" value="%d"' % i in f][0]
r = adm.post('ews_vacation_request_respond', _wpnonce=re.search(r'name="_wpnonce" value="([^"]+)"', form).group(1), request_id=i, approval_step=0, decision='approve', ews_return='approvals')
check('a leave over the limit can still be approved', mine()[0]['status'] == 'Approved', (r[1], mine()))
facts = json.loads(php("wp_set_current_user(1); $o=new EWS_Manager_V31_1(); echo wp_json_encode($o->leave_prompt_facts(%d));" % int(q("SELECT id FROM {p}ews_leave_requests WHERE status='Pending' AND start_date='%s'" % day(0))[0]['id'])))
check('the WhatsApp question says it is over the limit, not that the days are closed', facts.get('limit') is True and facts.get('closed') is False, facts)
rules({'kind': 'closed', 'name': 'Opening', 'amount': 0, 'start_on': day(0), 'end_on': day(1)})
facts = json.loads(php("wp_set_current_user(1); $o=new EWS_Manager_V31_1(); echo wp_json_encode($o->leave_prompt_facts(%d));" % int(q("SELECT id FROM {p}ews_leave_requests WHERE status='Pending' AND start_date='%s'" % day(0))[0]['id'])))
check('days closed since are said as such', facts.get('limit') is False and facts.get('closed') is True, facts)

# ------------------------------------------------------------------ six people, one last place
GATE = ("wp_set_current_user(1); $o=new EWS_Manager_V31_1(); $f=function($n,...$a)use($o){$m=new ReflectionMethod('EWS_Manager_V31_1',$n);$m->setAccessible(true);return $m->invokeArgs($o,$a);};"
        "$e=$wpdb->get_row(\"SELECT * FROM {$p}ews_employees WHERE id=%d\"); $t=$wpdb->get_row(\"SELECT * FROM {$p}ews_leave_types WHERE id=" + str(A) + "\"); $b=$f('ensure_leave_balance',(int)$e->id,(int)$t->id," + day(0)[:4] + ");")
SAVE = "$f('leave_limit_begin'); echo $f('leave_transaction_result',function()use($f,$e,$t,$b){$id=$f('leave_insert_request',$e,$t,'" + day(0) + "','" + day(0) + "',1.0,'',$b%s);return is_int($id)?true:$id;});"


def race(codes):
    at = time.time() + 5
    ps = [subprocess.Popen(WP + ['eval', 'global $wpdb; $p=$wpdb->prefix; ' + c.replace('/*AT*/', 'while(microtime(true)<%f)usleep(300);' % at)], stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True, env={**os.environ, 'S': S}) for c in codes]
    return [x.communicate(timeout=120)[0].strip() for x in ps]


six = list(P)[:6]
for title, row, taken in (('a department', {'amount': 3}, 2), ('the whole company', {'department_id': 0, 'amount': 3}, 2)):
    clear()
    rules(row)
    away('Omar', 0, 0)
    away('Dina Lotfy' if row.get('department_id') == 0 else six[5], 0, 0)
    who = six[:5] + ([six[5]] if row.get('department_id') == 0 else [])
    outs = race([GATE % P[n]['id'] + '/*AT*/' + SAVE % '' for n in who])
    have = q("SELECT employee_id FROM {p}ews_leave_requests WHERE start_date='%s'" % day(0))
    check('%d at the same moment, one last place in %s: one gets it' % (len(who), title), outs.count('1') == 1 and len(have) == 3 and all(o in ('1', 'limit_full_' + day(0).replace('-', '')) for o in outs), (outs, have))
    check('and the balances keep only that one', q("SELECT SUM(pending) s FROM {p}ews_leave_balances")[0]['s'] in ('1.00', '1.0', '1'), q("SELECT employee_id,pending FROM {p}ews_leave_balances"))

# ------------------------------------------------------------------ the connection lost in the middle
clear()
rules({'amount': 3})
KILL = "$k=new mysqli(DB_HOST,DB_USER,DB_PASSWORD,DB_NAME); add_filter('query',function($q)use($k,$wpdb){static $done=false; if(!$done && %s){$done=true;$k->query('KILL '.mysqli_thread_id($wpdb->dbh));usleep(300000);} return $q;}); $wpdb->suppress_errors(true);"
for title, when in (('between the lock and the insert', "strpos($q,'INSERT INTO')===0&&strpos($q,'ews_leave_requests')!==false"), ('between the insert and the check', "strpos($q,'r.start_date BETWEEN')!==false"), ('before the lock', "strpos($q,'FOR UPDATE')!==false")):
    out = php(GATE % P[six[0]]['id'] + KILL % when + SAVE % '')
    left = q("SELECT id FROM {p}ews_leave_requests")
    check('the connection lost %s: nothing is saved' % title, out.endswith('save') and not left and float(q("SELECT SUM(pending) s FROM {p}ews_leave_balances")[0]['s'] or 0) == 0, (out, left))
# With a share of the people there is one more read (the head count); and the balance is written last. Neither may reserve days for a leave that went with its transaction.
for title, row, when in (('before the head count', {'amount': 90, 'unit': 'percent'}, "strpos($q,'COUNT(*) people')!==false"), ('before the balance, a share', {'amount': 90, 'unit': 'percent'}, "strpos($q,'SET pending=pending+')!==false"),
                         ('before the balance, a number', {'amount': 3}, "strpos($q,'SET pending=pending+')!==false")):
    clear()
    rules(row)
    out = php(GATE % P[six[0]]['id'] + KILL % when + SAVE % '')
    left = q("SELECT id FROM {p}ews_leave_requests")
    check('the connection lost %s: no leave and no day reserved' % title, out.endswith('save') and not left and float(q("SELECT SUM(pending) s FROM {p}ews_leave_balances")[0]['s'] or 0) == 0, (out, left, q("SELECT employee_id,pending FROM {p}ews_leave_balances WHERE pending>0")))
# What no rule is about, a refusal, and a leave that deducts nothing: the answer and what is kept say the same.
INSERT, OVERLAP, RESERVE = "strpos($q,'INSERT INTO')===0&&strpos($q,'ews_leave_requests')!==false", "strpos($q,'ews_leave_requests')!==false&&strpos($q,'SELECT')===0", "strpos($q,'SET pending=pending+')!==false"
FREE = "$t->deduct_balance=0;"
for title, row, setup, when, taken in (
        ('before the balance, sick leave', [{'amount': 3}], '$t->kind="unplanned";', RESERVE, 0), ('before the balance, no limit at all', [], '', RESERVE, 0),
        ('after the insert, a leave that deducts nothing', [], FREE, OVERLAP, 0), ('at the insert, on days already taken', [], '', INSERT, 1), ('at the insert, on days already taken, with a limit', [{'amount': 3}], '', INSERT, 1)):
    clear()
    rules(*row)
    if taken:
        away(six[0], 0, 0)
    php("delete_transient('ews_connection_lost'); $wpdb->query(\"DELETE FROM {$p}ews_audit_log WHERE action='connection_lost'\");")
    out = php(GATE % P[six[0]]['id'] + setup + KILL % when + SAVE % '' + " $f('leave_limit_lost_audit');")
    left = q("SELECT id FROM {p}ews_leave_requests")
    check('the connection lost %s: refused, nothing kept, and logged' % title, out.endswith('save') and len(left) == taken and float(q("SELECT SUM(pending) s FROM {p}ews_leave_balances")[0]['s'] or 0) == 0
          and len(q("SELECT id FROM {p}ews_audit_log WHERE action='connection_lost'")) == 1, (out, left))
clear()
rules()
away(six[0], 0, 0)
check('days already taken are still said as such', php(GATE % P[six[0]]['id'] + SAVE % '') == 'overlap')
clear()
rules({'amount': 90, 'unit': 'percent'})
out = php(GATE % P[six[0]]['id'] + SAVE % '')
check('and with the connection kept, the leave and its day', out == '1' and len(q("SELECT id FROM {p}ews_leave_requests")) == 1 and float(q("SELECT SUM(pending) s FROM {p}ews_leave_balances")[0]['s']) == 1, out)
clear()
php("$wpdb->query(\"UPDATE {$p}ews_leave_balances SET entitlement=used WHERE employee_id=%d\");" % P[six[0]]['id'])
rules({'amount': 90, 'unit': 'percent'})
out = php(GATE % P[six[0]]['id'] + SAVE % '')
check('too few days left is still said as such', out == 'balance' and not q("SELECT id FROM {p}ews_leave_requests"), out)
php("$wpdb->query(\"UPDATE {$p}ews_leave_balances SET entitlement=200 WHERE employee_id=%d\");" % P[six[0]]['id'])

# ------------------------------------------------------------------ rows and tables that are not right
rules({'amount': 0}, {'amount': 2, 'department_id': 99999})
page = adm.req(TAB)[1]
check('a row that makes no sense is shown and not used', 'This row makes no sense and is not used' in page and 'Archived department' in page and strip(0, 0)[1]['stop'] is False)
php("$wpdb->query(\"DROP TABLE {$p}ews_leave_limits\"); delete_transient('ews_leave_limits_missing');")
check('without its table people can still ask for leave', 'leave_sent' in ask(0, 0), emp.last_location)
page = adm.req(TAB)[1]
check('the tab says so, and it is logged', 'The limits cannot be read' in page and bool(q("SELECT id FROM {p}ews_audit_log WHERE action='leave_limits_unreadable'")))
r = adm.post('ews_leave_limit_save', _wpnonce=nonce_of(adm, TAB, 'ews_leave_limit_save'), repair='1')[1]
check('the table is made again', r.get('ll_saved') == 'repaired' and 'No limit yet' in adm.req(TAB)[1], r)

# ------------------------------------------------------------------ off again
clear()
rules({'amount': 1})
away('Sara Mahmoud', 0, 0)
switch(False)
check('off again: nothing stops, nothing shows, the rules are kept', 'leave_sent' in ask(0, 0) and 'data-ll' not in emp.req('/app/?ews_view=requests')[1] and 'Away on these days' not in adm.req('/app/?ews_view=approvals')[1] and len(q("SELECT id FROM {p}ews_leave_limits")) == 1)
switch(True)
check('and on again they work', strip(0, 0, who=Session('ll2', 'll2pass'))[1]['stop'] is True)

# ------------------------------------------------------------------ back as it was
php("""$s=unserialize(file_get_contents('%s')); $keep=array_column($s['o'],'option_name');
    foreach($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%%' AND option_name NOT LIKE 'ews\\\\_presence\\\\_kiosk%%'") as $o)if(!in_array($o,$keep,true))$wpdb->delete($wpdb->options,['option_name'=>$o]);
    foreach($s['o'] as $o)$wpdb->replace($wpdb->options,$o); foreach($s['w'] as $w)$wpdb->update($p.'ews_approval_workflows',['approval_mode'=>$w['approval_mode'],'active'=>$w['active']],['id'=>$w['id']]);
    foreach($s['t'] as $t)$wpdb->replace($p.'ews_leave_types',$t); $wpdb->query("DELETE FROM {$p}ews_leave_types WHERE name='LL Study'");
    $wpdb->query("DROP TABLE IF EXISTS {$p}ews_leave_limits"); $wpdb->query("DELETE FROM {$p}ews_leave_requests"); $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'll_'"); $wpdb->query("DELETE FROM {$p}ews_departments WHERE code IN ('LLA','LLB')");
    foreach(range(1,7) as $i){$u=username_exists('ll'.$i);if($u){require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user($u);}} wp_cache_flush();""" % SAVED)
print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
