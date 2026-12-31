"""Reopening a month takes back what its corrections carried to a later one (3.31.231, docs/tasks/money-atomic.md §11; owner, 31 December 2026).

Pins: an attendance correction in a closed month M goes to the next open month N; M reopened: the row is gone, M has the corrected day itself, and the two months
together pay it once; N closed: M is not reopened, says which month, and nothing changes; N reopened leaves M's row alone; two corrections, a deduction, a day
corrected twice; what HR typed by hand stays and is said; NOT CARRIED is said; the employee archived, corrections and advances switched off; every read of it refused:
not reopened; no amount in the Audit Log.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_payroll_carry.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes Workforce One test data; never run against a real site.
"""
import atexit, html, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import HERE, Session, check, ids, php, q, results, wp  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-payroll'
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
E = ids()['eid']
TABLES = "['ews_payslips','ews_payroll_runs','ews_pay_adjustments','ews_pay_rates','ews_salary_advances','ews_advance_instalments','ews_attendance_corrections','ews_time_logs','ews_schedule','ews_audit_log','ews_overtime_requests','ews_early_leave_requests','ews_leave_requests','ews_leave_schedule_snapshots','ews_company_calendar','ews_notifications']"
OPTIONS = "['ews_payroll_day_divisor','ews_payroll_day_base','ews_payroll_absence_days','ews_payroll_max_deduction_days','ews_payroll_currency','ews_payroll_employee_view','ews_payroll_late_mode','ews_shifts','ews_feature_advances','ews_feature_corrections']"
CALL = "wp_set_current_user(1);$o=new EWS_Manager_V31_1();$f=function($n,...$a)use($o){$m=new ReflectionMethod('EWS_Manager_V31_1',$n);$m->setAccessible(true);return $m->invokeArgs($o,$a);};"
WIPE = "$wpdb->suppress_errors(true);foreach(%s as $t)$wpdb->query(\"DELETE FROM {$p}$t\");foreach(%s as $x)delete_option($x);" % (TABLES, OPTIONS)
atexit.register(lambda: php(WIPE + "$wpdb->update($p.'ews_employees',['active'=>1,'last_working_day'=>null],['id'=>%d]);" % E))
adm = Session('admin', 'admin')


def seed():
    """Three past months, every working day worked but the first two of the first month. @return the months and that month's working days"""
    x = json.loads(php(CALL + "$f('ensure_payroll_schema');$f('ensure_advances_schema');$f('ensure_corrections_schema');" + WIPE + r"""
        update_option('ews_working_days',[0,1,2,3,4],false); update_option('ews_working_hours',['start'=>'08:00','normal_until'=>'10:00','end'=>'16:00'],false); update_option('ews_grace_period',10,false); update_option('ews_feature_breaks',0,false); update_option('ews_feature_corrections',1,false);
        $now=strtotime(current_time('Y-m').'-01'); $m=[]; foreach([-3,-2,-1] as $n)$m[]=gmdate('Y-m',strtotime("$n month",$now)); $e=%d; $work=[];
        for($t=strtotime($m[0].'-01');$t<$now;$t+=86400){ if((int)gmdate('w',$t)>4)continue; $d=gmdate('Y-m-d',$t); $wpdb->insert($p.'ews_schedule',['employee_id'=>$e,'work_date'=>$d,'status'=>'Office']);
            if(substr($d,0,7)===$m[0]){$work[]=$d;if(count($work)<3)continue;}
            foreach(['sign_in'=>'08:00:00','sign_out'=>'16:00:00'] as $k=>$h)$wpdb->insert($p.'ews_time_logs',['employee_id'=>$e,'user_id'=>0,'work_date'=>$d,'event_type'=>$k,'event_at'=>"$d $h",'scheduled_status'=>'Office','location_status'=>'office']); }
        $wpdb->insert($p.'ews_pay_rates',['employee_id'=>$e,'effective_from'=>'2020-01-01','basic'=>9000,'allowances'=>'[]','note'=>'','created_by'=>1]);
        echo wp_json_encode([$m,$work]);""" % E).splitlines()[-1])
    return x


def press(action, month):
    """Closes or reopens a month from its page. @return what the link back says"""
    page = adm.req(PAGE + '&month=' + month)[1]
    form = [f for f in re.findall(r'<form.*?</form>', page, re.S) if 'value="%s"' % action in f]
    n = re.search(r'name="_wpnonce" value="([^"]+)"', form[0]).group(1) if form else 'none'
    return adm.post(action, _wpnonce=n, month=month)[1]


close = lambda m: press('ews_payroll_close', m)  # noqa: E731
reopen = lambda m: press('ews_payroll_reopen', m)  # noqa: E731


def after():
    return html.unescape(re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', adm.req('/wp-admin/admin.php?' + adm.last_location.split('?', 1)[1])[1])))


def net(month):
    return round(float(php(CALL + "$r=$f('payroll_run','%s');$x=$r?$f('payroll_payslips',(int)$r->id):$f('payroll_month','%s');echo $x[0]['pay']['net'];" % (month, month))), 2)


def fix(day, first='08:00', last='16:00', kind='day', hr=True):
    """HR corrects a day by themselves, or approves a request for it. @return the correction's id"""
    row = {'day': "'type'=>'day','sign_in_at'=>'%s %s:00','sign_out_at'=>'%s %s:00'" % (day, first, day, last), 'in': "'type'=>'time','target'=>'sign_in','sign_in_at'=>'%s %s:00'" % (day, first)}[kind]
    out = php(CALL + "$wpdb->insert($p.'ews_attendance_corrections',['employee_id'=>%d,'work_date'=>'%s',%s,'reason'=>'x','status'=>'pending','source'=>'hr','requested_by'=>1,'requested_at'=>current_time('mysql')]);$id=(int)$wpdb->insert_id;echo $id.' '.$f('cx_finalize',$id,true,'',%s);" % (E, day, row, 'true' if hr else 'false')).split()
    assert out[1] == 'approved', out
    return int(out[0])


ADJ = "SELECT id,month,kind,amount,reason FROM {p}ews_pay_adjustments ORDER BY id"
note = lambda i: q("SELECT payroll_note FROM {p}ews_attendance_corrections WHERE id=%d" % i)[0]['payroll_note']  # noqa: E731
shape = lambda: [(a['month'], a['kind'], float(a['amount'])) for a in q(ADJ)]  # noqa: E731
runs = lambda: sorted(r['month'] for r in q("SELECT month FROM {p}ews_payroll_runs"))  # noqa: E731
name = lambda m: php("echo gmdate('F Y',strtotime('%s-01'));" % m)  # noqa: E731

# ------------------------------------------------------------------ carried, reopened, closed again: paid once
(M, N, O), W = seed()
qs = close(M)
check('the first month closes with two absent days', qs.get('payroll_saved') == 'closed' and net(M) == 8400.0, (qs, net(M)))
a = fix(W[0], hr=False)
check('a day corrected after it: the difference goes to the next month', shape() == [(N, 'bonus', 300.0)] and net(N) == 9300.0 and note(a).startswith(N), (shape(), net(N), note(a)))
log = ' '.join(r['details'] for r in q("SELECT details FROM {p}ews_audit_log WHERE action LIKE '%correction%' OR action LIKE 'pay_adjustment%'"))
check('the Audit Log names the month and never the amount', 'payroll: ' + N in log and '300' not in log, log)
qs = reopen(M)
said = after()
check('the month is reopened: what it carried is taken back', qs.get('payroll_saved') == 'reopened' and shape() == [] and note(a) is None and net(N) == 9000.0 and net(M) == 8700.0, (qs, shape(), net(N), net(M)))
check('...and the page says so, with the month', 'The difference of 1 attendance correction was removed from %s' % name(N) in said and 'of this month:' not in said, said[-900:])
log = q("SELECT details FROM {p}ews_audit_log WHERE action='pay_adjustment_removed'")
check('...and the Audit Log, without the amount', len(log) == 1 and 'Attendance correction #%d' % a in log[0]['details'] and M + ' was reopened' in log[0]['details'] and '300' not in log[0]['details'], log)
b = fix(W[1])
check('a correction while it is open carries nothing', shape() == [] and note(b) is None and net(M) == 9000.0, (shape(), net(M)))
close(M), close(N)
check('closed again, both months together pay each day once', net(M) + net(N) == 18000.0 and shape() == [], (net(M), net(N)))

# ------------------------------------------------------------------ the later month is closed
(M, N, O), W = seed()
close(M)
a = fix(W[0])
close(N)
c = fix(W[1])
check('a second correction goes to the month after, as the next one is closed', shape() == [(N, 'bonus', 300.0), (O, 'bonus', 300.0)], shape())
before = (q(ADJ), runs(), note(a), note(c), q("SELECT id,net FROM {p}ews_payslips ORDER BY id"))
qs = reopen(M)
said = after()
check('the month is not reopened, and the page says which month is in the way', qs.get('payroll_error') == 'carried_closed' and qs.get('later') == N and 'is closed. Nothing was changed' in said and 'Closed: %s.' % name(N) in said, (qs, said[-700:]))
check('...and nothing changed, also not in the open month', before == (q(ADJ), runs(), note(a), note(c), q("SELECT id,net FROM {p}ews_payslips ORDER BY id")), q(ADJ))
qs = reopen(N)
check('the later month reopened keeps what the first one carried to it', qs.get('payroll_saved') == 'reopened' and 'removed' not in qs and len(shape()) == 2 and net(N) == 9300.0, (qs, shape()))
qs = reopen(M)
check('...and then the first one is reopened, and both are taken back', qs.get('payroll_saved') == 'reopened' and qs.get('removed') == '2' and qs.get('later') == N + ',' + O and shape() == [] and [net(x) for x in (M, N, O)] == [9000.0] * 3, (qs, shape()))

# ------------------------------------------------------------------ a deduction; a day corrected twice
(M, N, O), W = seed()
close(M)
a = fix(W[0], '12:00')
b = fix(W[0], '08:00', kind='in')
c = fix(W[5], '12:00', kind='in')
s = shape()
check('a day corrected twice carries two differences, and a later Sign In a deduction', len(s) == 3 and round(s[0][2] + s[1][2], 2) == 300.0 and s[2][1] == 'deduction', s)
qs = reopen(M)
check('all of them are taken back', qs.get('removed') == '3' and shape() == [] and net(N) == 9000.0, (qs, shape()))

# ------------------------------------------------------------------ by hand
(M, N, O), W = seed()
close(M)
a, b, c = fix(W[0]), fix(W[1]), fix(W[2], '12:00', kind='in')
row = "$wpdb->insert($p.'ews_pay_adjustments',['employee_id'=>%d,'month'=>'%s','kind'=>'bonus','amount'=>300,'reason'=>%s,'created_by'=>1,'created_at'=>current_time('mysql')]);"
kept = ['Correction of ' + W[1], 'Attendance correction #999 for %s (closed month %s)' % (W[1], M), 'Attendance correction #%d for %s (closed month %s) paid' % (a, W[0], M)]
php("$wpdb->query(\"DELETE FROM {$p}ews_pay_adjustments WHERE reason LIKE '%%#%d for%%'\");$wpdb->update($p.'ews_attendance_corrections',['payroll_note'=>'NOT CARRIED: %s +300.00'],['id'=>%d]);" % (b, N, b) + ''.join(row % (E, N, json.dumps(k)) for k in kept))
page = adm.req('/wp-admin/admin.php?page=ews31-corrections&month=' + M)[1]
check('Corrections says "NOT CARRIED", not "carried to NOT CARRIED"', 'NOT CARRIED: ' + N in page and 'carried to NOT CARRIED' not in page)
qs = reopen(M)
said = after()
check('what was typed by hand stays, and the one it may stand for is said', qs.get('removed') == '2' and qs.get('check') == '3' and [r['reason'] for r in q(ADJ)] == kept and 'Check 3 attendance corrections of this month' in said, (qs, q(ADJ), said[-900:]))
log = q("SELECT entity_id,details FROM {p}ews_audit_log WHERE action='pay_adjustment_check' ORDER BY id")
check('...the Audit Log says which: the correction, and the two that are worded like one', len(log) == 3 and all(k in log[i]['details'] and 'was not taken back' in log[i]['details'] for i, k in ((1, kept[1]), (2, kept[2]))) and '300' not in str(log) and 'correction #%d for %s' % (b, W[1]) in log[0]['details'] and int(log[0]['entity_id']) == E, log)
close(M)
qs = reopen(M)
check('reopened once more, the correction is not said again; what is still there is', qs.get('payroll_saved') == 'reopened' and qs.get('check') == '2' and 'removed' not in qs, qs)

# ------------------------------------------------------------------ the employee left; the features switched off since
(M, N, O), W = seed()
close(M)
fix(W[0])
php("$wpdb->update($p.'ews_employees',['active'=>0,'last_working_day'=>'%s-28'],['id'=>%d]);update_option('ews_feature_corrections',0,false);update_option('ews_feature_advances',0,false);" % (N, E))
qs = reopen(M)
log = q("SELECT details FROM {p}ews_audit_log WHERE action='pay_adjustment_removed'")
who = q("SELECT name FROM {p}ews_employees WHERE id=%d" % E)[0]['name']
check('someone who left, with corrections switched off since: taken back the same', qs.get('removed') == '1' and shape() == [] and log and log[0]['details'].startswith(who), (qs, log))
php("$wpdb->update($p.'ews_employees',['active'=>1,'last_working_day'=>null],['id'=>%d]);" % E)

# ------------------------------------------------------------------ each read refused
(M, N, O), W = seed()
close(M)
fix(W[0])
for what, words in (('the adjustments', ['ews_pay_adjustments', 'reason LIKE']), ('whether there are corrections', ['SHOW TABLES', 'corrections']), ('the corrections', ['employee_name', 'corrections']), ('the closed months', ['payroll_runs', 'month BETWEEN'])):
    r = json.loads(php("$wpdb->suppress_errors(true);" + CALL + "$n=0;$go=true;add_filter('query',function($s)use(&$n,&$go){if($s==='START TRANSACTION')$go=false;if($go&&!$n&&strpos($s,'%s')!==false&&strpos($s,'%s')!==false){$n++;return 'SELECT no_such_column FROM (SELECT 1 a) t';}return $s;});$r=$f('payroll_reopen_locked','%s');echo json_encode([$r['error']??'reopened',$n]);" % (words[0], words[1], M)))
    check('a read refused (%s): not reopened, nothing taken back' % what, r == ['reopen_save', 1] and runs() == [M] and len(shape()) == 1, r)
log = q("SELECT details FROM {p}ews_audit_log WHERE action='payroll_unread'")
check('...and the Audit Log has the database\'s words', len(log) == 4 and 'no_such_column' in log[0]['details'] and 'reopened' in log[0]['details'], log)
check('then it is', reopen(M).get('removed') == '1')
print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
