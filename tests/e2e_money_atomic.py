"""Advances and payroll are saved whole or not at all (3.31.231, docs/tasks/money-atomic.md), on a real site.

Pins: tests/money_atomic_lab.php (every way of saving an advance, a month, a bonus and a salary, a fault at every statement; the rules of money after each); over
HTTP, the connection cut on the way: deciding, paying, closing and reopening a month, a bonus, a salary and the payroll rules say that nothing was saved, nothing
of it is there, and the same form then works; a write that the database refuses is never called saved; an offline press of an earlier month waits for its closing.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_money_atomic.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes Workforce One test data; never run against a real site.
"""
import atexit, json, os, re, shutil, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import HERE, Session, break_writes, check, ids, php, q, results, wp  # noqa: E402
from atomic_front import run_lab  # noqa: E402

run_lab('money_atomic_lab.php', 28, 1250, twice=('ask, the first one ever',))

# ------------------------------------------------------------------ over HTTP
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
E = ids()['eid']
MU = php("wp_mkdir_p(WPMU_PLUGIN_DIR);echo WPMU_PLUGIN_DIR;") + '/ews-e2e-journey.php'
ERR = php("echo WP_CONTENT_DIR;") + '/db-error.php'
shutil.copy(os.path.join(HERE, 'e2e_journey_mu.php'), MU)   # cuts the connection before the query with a text
open(ERR, 'w').write('<?php echo "THE DATABASE ERROR PAGE";')
TABLES = "['ews_payslips','ews_payroll_runs','ews_pay_adjustments','ews_pay_rates','ews_salary_advances','ews_advance_instalments','ews_attendance_corrections','ews_time_logs','ews_schedule','ews_audit_log','ews_approval_requests','ews_approval_steps']"
OPTIONS = "['ews_payroll_day_divisor','ews_payroll_day_base','ews_payroll_absence_days','ews_payroll_max_deduction_days','ews_payroll_currency','ews_payroll_employee_view','ews_feature_advances','ews_advance_settings','ews_e2e_jr']"
CALL = "wp_set_current_user(1);$o=new EWS_Manager_V31_1();$f=function($n,...$a)use($o){$m=new ReflectionMethod('EWS_Manager_V31_1',$n);$m->setAccessible(true);return $m->invokeArgs($o,$a);};"
WIPE = "$wpdb->suppress_errors(true);foreach(%s as $t)$wpdb->query(\"DELETE FROM {$p}$t\");foreach(%s as $x)delete_option($x);delete_transient('ews_connection_lost');delete_transient('ews_table_gone');" % (TABLES, OPTIONS)


def clean():
    break_writes()
    for f in (MU, ERR):
        if os.path.exists(f):
            os.remove(f)
    php(WIPE + "delete_option('ews_feature_corrections');update_option('ews_working_days',[0,1,2,3,4],false);$wpdb->query(\"DELETE FROM {$p}ews_offline_presses\");$wpdb->update($p.'ews_employees',['attendance_enabled'=>1],['id'=>%d]);$w=(int)$wpdb->get_var(\"SELECT id FROM {$p}ews_approval_workflows WHERE workflow_key='salary_advance'\");$wpdb->query(\"DELETE FROM {$p}ews_approval_workflow_steps WHERE workflow_id=$w\");$wpdb->update($p.'ews_approval_workflows',['approval_mode'=>'NONE','active'=>0],['id'=>$w]);" % E)


atexit.register(clean)
MONTH = php(CALL + "$f('ensure_payroll_schema');$f('ensure_advances_schema');" + WIPE + """
    update_option('ews_feature_advances',1,false);update_option('ews_feature_my_approvals',1,false);$wpdb->update($p.'ews_employees',['attendance_enabled'=>0,'hire_date'=>'2020-01-01'],['id'=>%d]);
    $wpdb->insert($p.'ews_pay_rates',['employee_id'=>%d,'effective_from'=>'2020-01-01','basic'=>9000,'allowances'=>'[]','note'=>'','created_by'=>1]);
    $w=(int)$wpdb->get_var("SELECT id FROM {$p}ews_approval_workflows WHERE workflow_key='salary_advance'");$wpdb->query("DELETE FROM {$p}ews_approval_workflow_steps WHERE workflow_id=$w");$wpdb->update($p.'ews_approval_workflows',['approval_mode'=>'LEVEL_1','active'=>1],['id'=>$w]);
    $wpdb->insert($p.'ews_approval_workflow_steps',['workflow_id'=>$w,'step_order'=>1,'step_type'=>'APPROVAL','resolver_type'=>'SPECIFIC_USER','resolver_value'=>'1','required'=>1,'active'=>1]);
    echo gmdate('Y-m',strtotime(current_time('Y-m').'-01 -1 month'));""" % (E, E)).splitlines()[-1]
emp, adm = Session('emp1', 'emp1pass'), Session('admin', 'admin')
PAY = '/wp-admin/admin.php?page=ews31-payroll'
P = php('echo $p;')


def cut(text):
    php("update_option('ews_e2e_jr',%s,true);" % ("['cut'=>%s]" % json.dumps(text).replace('$', '\\$') if text else '[]'))


def form(session, page, action):
    """The fields of a form as the page has it: hidden ones, with its nonce."""
    f = [x for x in re.findall(r'<form.*?</form>', session.req(page)[1], re.S) if 'value="%s"' % action in x][0]
    out = {}
    for tag in re.findall(r'<input[^>]*type="hidden"[^>]*>', f):
        n, v = re.search(r'name="([^"]*)"', tag), re.search(r'value="([^"]*)"', tag)
        if n and n.group(1) not in ('action', '_wp_http_referer'):
            out[n.group(1)] = v.group(1) if v else ''
    return out


def world():
    return php("$x=[];foreach(['salary_advances','advance_instalments','approval_requests','approval_steps','pay_adjustments','payroll_runs','payslips','pay_rates'] as $t)$x[$t]=$wpdb->get_results(\"SELECT * FROM {$p}ews_$t ORDER BY id\",ARRAY_A);$x[]=$wpdb->get_results(\"SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name LIKE 'ews\\_payroll\\_%%' ORDER BY option_name\",ARRAY_A);echo md5(json_encode($x));")


def try_it(name, session, page, action, fields, places, error, done):
    """The form sent with the connection cut at each place: nothing is kept; then as it is: saved."""
    for place in places:
        before, f = world(), form(session, page, action)
        cut(place.replace('{p}', P))
        st, qs, body = session.post(action, **{**f, **fields})
        cut('')
        check('%s, the connection lost at %s: not saved, and said' % (name, place[:34]), st == 302 and qs.get(error[0]) == error[1] and 'DATABASE ERROR' not in body and world() == before, (st, qs, body[:200]))
    f = form(session, page, action)
    st, qs, _ = session.post(action, **{**f, **fields})
    check('...sent again, it is done', st == 302 and qs.get(done[0]) == done[1], (st, qs))


try_it('asking for an advance', emp, '/app/?ews_view=requests', 'ews_advance_request_create', dict(amount=900, instalments=3, reason='car'), ('INSERT INTO `{p}ews_approval_requests`', 'COMMIT'), ('adv_error', 'save'), ('adv_sent', '1'))
try_it('approving it', adm, '/app/?ews_view=approvals', 'ews_advance_respond', dict(decision='approve', ews_return='approvals'), ("SET `status` = 'Approved'", 'COMMIT'), ('adv_error', 'save'), ('adv_done', '1'))
FIRST = php("echo gmdate('Y-m-d',strtotime('%s-01 -1 month'));" % MONTH)
try_it('recording it as paid', adm, '/wp-admin/admin.php?page=ews31-advances', 'ews_advance_paid', dict(paid_on=FIRST, paid_method='cash'), ('INSERT INTO `{p}ews_advance_instalments`', 'COMMIT'), ('adv_error', 'save'), ('adv_done', 'paid'))
check('three instalments of 300, and Paid once', [float(i['amount']) for i in q('SELECT amount FROM {p}ews_advance_instalments')] == [300.0] * 3 and q('SELECT status FROM {p}ews_salary_advances')[0]['status'] == 'Paid')
try_it('a bonus', adm, PAY + '&month=%s&employee=%d' % (MONTH, E), 'ews_payroll_adjust_save', dict(kind='bonus', amount=500, reason='Project'), ('SELECT GET_LOCK',), ('payroll_error', 'not_saved'), ('payroll_saved', 'adjustment'))
try_it('closing the month', adm, PAY + '&month=' + MONTH, 'ews_payroll_close', {}, ('INSERT INTO `{p}ews_payslips`', 'UPDATE {p}ews_advance_instalments', 'COMMIT'), ('payroll_error', 'save'), ('payroll_saved', 'closed'))
slip = q('SELECT net FROM {p}ews_payslips')
check('the payslip has the bonus and the instalment', len(slip) == 1 and float(slip[0]['net']) == 9200.0, slip)
try_it('reopening it', adm, PAY + '&month=' + MONTH, 'ews_payroll_reopen', {}, ('DELETE FROM `{p}ews_payslips`', 'UPDATE `{p}ews_advance_instalments`', 'COMMIT'), ('payroll_error', 'reopen_save'), ('payroll_saved', 'reopened'))
SALARY = {'employee_id': E, 'effective_from': MONTH + '-01', 'basic': 12000}
try_it('a salary', adm, PAY + '&tab=salaries', 'ews_payroll_rate_save', SALARY, ('FROM {p}ews_employees WHERE id=',), ('payroll_error', 'not_saved'), ('payroll_saved', 'rate'))
RULES = dict(currency='EGP', day_divisor=22, day_base='gross', absence_days=1, overtime_rate='1.35', overtime_rate_off=2, max_deduction_days=0)
try_it('the payroll rules', adm, PAY + '&tab=rules', 'ews_payroll_rules_save', RULES, ("'ews_payroll_day_divisor', '22'", "'1.35'", "'ews_payroll_employee_view', '0'", 'COMMIT'), ('payroll_error', 'not_saved'), ('payroll_saved', 'rules'))
log = q("SELECT details FROM {p}ews_audit_log WHERE action='connection_lost'")
check('the audit log says it once a day, and that nothing was kept', len(log) == 1 and 'payroll' in log[0]['details'] and 'nothing of it was kept' in log[0]['details'], log)

# ------------------------------------------------------------------ a write that the database refuses
for name, table, verb, page, action, fields in (
        ('a salary', 'ews_pay_rates', 'INSERT', PAY + '&tab=salaries', 'ews_payroll_rate_save', SALARY),
        ('removing a salary', 'ews_pay_rates', 'DELETE', PAY + '&tab=salaries', 'ews_payroll_rate_delete', {}),
        ('a bonus', 'ews_pay_adjustments', 'INSERT', PAY + '&month=%s&employee=%d' % (MONTH, E), 'ews_payroll_adjust_save', dict(kind='bonus', amount=5, reason='x')),
        ('removing a bonus', 'ews_pay_adjustments', 'DELETE', PAY + '&month=%s&employee=%d' % (MONTH, E), 'ews_payroll_adjust_delete', {}),
        ('moving an instalment', 'ews_advance_instalments', 'UPDATE', PAY + '&month=%s&employee=%d' % (MONTH, E), 'ews_advance_move', {})):
    before, f = world(), form(adm, page, action)
    break_writes(table, verb)
    qs = adm.post(action, **{**f, **fields})[1]
    break_writes()
    check('%s that the database refuses is not called saved' % name, (qs.get('payroll_error') == 'not_saved' or qs.get('adv_error') == 'save') and world() == before, qs)

before, f = json.loads(php(CALL + "echo json_encode($f('payroll_rules'));")), form(adm, PAY + '&tab=rules', 'ews_payroll_rules_save')
cut('')
php("update_option('ews_e2e_jr',['fail'=>\"'ews_payroll_day_divisor', '26'\"],true);$wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name='ews_payroll_day_divisor'\");wp_cache_flush();")
was = world()
qs = adm.post('ews_payroll_rules_save', **{**f, **RULES, 'day_divisor': 26})[1]
cut('')
check('one of the payroll rules that the database refuses: not called saved, and the other nine are as before', before['day_divisor'] == 22 and qs.get('payroll_error') == 'not_saved' and world() == was, (before, qs))
qs = adm.post('ews_payroll_rules_save', **{**f, **RULES, 'day_divisor': 26})[1]
check('...and then they are', qs.get('payroll_saved') == 'rules', qs)

# ------------------------------------------------------------------ the rules saved while a closing waits for the lock (it had read the old ones); the settings in a table without transactions
RACE = "add_filter('query',function($s)use($wpdb){static $n=0;if(strpos($s,'GET_LOCK')!==false&&strpos($s,'payroll')&&!$n++){%s}return $s;});"
r = json.loads(php(CALL + "$was=$f('payroll_rules');" + RACE % "mysqli_query($wpdb->dbh,\"UPDATE {$wpdb->options} SET option_value='20' WHERE option_name='ews_payroll_day_divisor'\");mysqli_query($wpdb->dbh,\"UPDATE {$wpdb->options} SET option_value='basic' WHERE option_name='ews_payroll_day_base'\");"
                   + "$x=$f('ews_with_lock','payroll',function()use($f){return $f('payroll_close_locked','%s');});$d=json_decode($wpdb->get_var(\"SELECT data FROM {$p}ews_payslips\"),true);$f('payroll_reopen_locked','%s');echo json_encode([$was['day_divisor'],isset($x['run_id']),$d['rules']['day_divisor'],$d['rules']['day_base']]);" % (MONTH, MONTH)))
check('a month closed after new rules were saved while it waited is closed on the new ones', r == [26, True, 20, 'basic'], r)
qs = adm.post('ews_payroll_rules_save', **{**f, **RULES, 'day_divisor': 26})[1]
# A's save loses its connection; B, who waited for the lock, saves before A is back: B's rules stay
r = json.loads(php(CALL + "$n=$f('payroll_rules');$mine=['day_divisor'=>21,'currency'=>'USD']+$n;$on=$f('services')->wholeSave()->connection();"
                   "add_filter('query',function($s)use($wpdb){static $n=0;if(strpos($s,\"'ews_payroll_currency', 'USD'\")!==false||strpos($s,\"'USD'\")!==false){if(!$n++){$b=mysqli_connect(DB_HOST,DB_USER,DB_PASSWORD,DB_NAME);@mysqli_query($wpdb->dbh,'KILL '.mysqli_thread_id($wpdb->dbh));usleep(200000);"
                   "$b->query(\"UPDATE {$wpdb->options} SET option_value='29' WHERE option_name='ews_payroll_day_divisor'\");$b->query(\"UPDATE {$wpdb->options} SET option_value='basic' WHERE option_name='ews_payroll_day_base'\");}}return $s;});"
                   "$e=$f('ews_with_lock','payroll',function()use($f,$mine,$on){return $f('payroll_rules_write',$mine,$on);},'busy',20);$f('payroll_rules_forget');$now=$f('payroll_rules');echo json_encode([$e,$now['day_divisor'],$now['day_base'],$now['currency']]);"))
check('a save of the rules that was lost does not undo what somebody else saved meanwhile', r == ['not_saved', 29, 'basic', 'EGP'], r)
qs = adm.post('ews_payroll_rules_save', **{**f, **RULES, 'day_divisor': 26})[1]
engine = php("echo $wpdb->get_var(\"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$wpdb->options}'\");")
php("$wpdb->query(\"ALTER TABLE {$wpdb->options} ENGINE=MyISAM\");")
was = world()
php("update_option('ews_e2e_jr',['error'=>\"= 'ews_payroll_overtime_rate_off'\"],true);")
qs = adm.post('ews_payroll_rules_save', **{**f, **RULES, 'day_divisor': 21, 'overtime_rate_off': 3})[1]
cut('')
check('settings kept in a table without transactions: one refused, and the ones before it are put back', qs.get('payroll_error') == 'not_saved' and world() == was, qs)
cut("= 'ews_payroll_overtime_rate_off'")
qs = adm.post('ews_payroll_rules_save', **{**f, **RULES, 'day_divisor': 21, 'overtime_rate_off': 3})[1]
cut('')
check('...the same when the connection is lost there', qs.get('payroll_error') == 'not_saved' and world() == was, qs)
php("$wpdb->query(\"ALTER TABLE {$wpdb->options} ENGINE=%s\");" % engine)

# ------------------------------------------------------------------ two instalments moved at the same moment, with one move allowed
MOVE = """%s update_option('ews_advance_settings',['max_moves'=>%d]+(array)get_option('ews_advance_settings',[]),false);
    $wpdb->insert($p.'ews_salary_advances',['employee_id'=>%d,'amount'=>900,'instalments'=>3,'status'=>'Paid','requested_at'=>current_time('mysql'),'paid_on'=>current_time('Y-m-d')]); $a=(int)$wpdb->insert_id; $ids=[]; $audit=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_audit_log WHERE action='advance_instalment_moved'");
    foreach(['2031-01','2031-02','2031-03'] as $k=>$m){$wpdb->insert($p.'ews_advance_instalments',['advance_id'=>$a,'employee_id'=>%d,'seq'=>$k+1,'month'=>$m,'amount'=>300]);$ids[]=(int)$wpdb->insert_id;}
    %s remove_all_filters('wp_redirect'); add_filter('wp_redirect',function($u)use($wpdb,$p,$a,$audit){echo json_encode([wp_parse_url($u,PHP_URL_QUERY),$wpdb->get_results("SELECT month,moved FROM {$p}ews_advance_instalments WHERE advance_id=$a ORDER BY seq",ARRAY_N),(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_audit_log WHERE action='advance_instalment_moved'")-$audit]);$wpdb->query("DELETE FROM {$p}ews_salary_advances WHERE id=$a");$wpdb->query("DELETE FROM {$p}ews_advance_instalments WHERE advance_id=$a");exit;});
    $_POST=$_REQUEST=['instalment_id'=>$ids[0],'_wpnonce'=>wp_create_nonce('ews_advance_move_'.$ids[0])]; $o->advance_move();"""


def move(limit, meanwhile, then=''):
    race = RACE.replace('use($wpdb)', 'use($wpdb,$p,$ids)') % ("mysqli_query($wpdb->dbh,\"UPDATE {$p}ews_advance_instalments SET %s\");" % meanwhile) if meanwhile else ''
    code = MOVE % (CALL, limit, E, E, race)
    if then:   # the form as the page had it (its month), sent once more; '' = a page loaded again
        again = "$wpdb->query(\"UPDATE {$p}ews_advance_instalments SET month='2031-04',moved=1 WHERE id={$ids[0]}\");$_POST['instalment_month']='%s';$o->advance_move();" % then
        code = code.replace('$o->advance_move();', again)
    r = json.loads(php(code).splitlines()[-1])
    return r[0].split('page=')[-1].split('&')[-1], r[1], r[2]


r = move(1, '')
check('an instalment moves to after the last one', r == ('adv_done=moved', [['2031-04', '1'], ['2031-02', '0'], ['2031-03', '0']], 1), r)
r = move(1, "month='2031-04',moved=1 WHERE id={$ids[1]}")
check('another one moved while it waited, and one move is allowed: refused', r == ('adv_error=moves', [['2031-01', '0'], ['2031-04', '1'], ['2031-03', '0']], 0), r)
r = move(2, "month='2031-04',moved=1 WHERE id={$ids[1]}")
check('...with two allowed, it goes after that one', r == ('adv_done=moved', [['2031-05', '1'], ['2031-04', '1'], ['2031-03', '0']], 1), r)
for limit in (1, 0):
    r = move(limit, "month='2031-04',moved=1 WHERE id={$ids[0]}")
    check('the same button pressed twice (limit %d): moved once' % limit, r == ('adv_done=moved', [['2031-04', '1'], ['2031-02', '0'], ['2031-03', '0']], 0), r)
for limit in (1, 2, 0):
    r = move(limit, '', then='2031-01')
    check('...also when the first press had finished (limit %d)' % limit, r == ('adv_done=moved', [['2031-04', '1'], ['2031-02', '0'], ['2031-03', '0']], 0), r)
r = move(2, '', then='2031-04')
check('the same instalment moved on purpose a second time, with two allowed: moved, and that is two', r == ('adv_done=moved', [['2031-05', '2'], ['2031-02', '0'], ['2031-03', '0']], 1), r)
r = move(1, '', then='2031-04')
check('...with one allowed: refused', r == ('adv_error=moves', [['2031-04', '1'], ['2031-02', '0'], ['2031-03', '0']], 0), r)
r = move(2, "moved=2 WHERE id={$ids[1]}")
check('...the limit is of moves in all, whichever instalment', r[0] == 'adv_error=moves' and r[2] == 0, r)
r = move(1, 'taken_run_id=7 WHERE id={$ids[0]}')
check('taken by a payslip while it waited: stays', r == ('adv_error=closed', [['2031-01', '0'], ['2031-02', '0'], ['2031-03', '0']], 0), r)
php("delete_option('ews_advance_settings');")

# ------------------------------------------------------------------ a read that the database refuses, the connection alive
inst = q('SELECT id,month FROM {p}ews_advance_instalments ORDER BY seq')
page = PAY + '&month=%s&employee=%d' % (inst[0]['month'], E)
f = form(adm, page, 'ews_advance_move')
qs = adm.post('ews_advance_move', **{**f, '_wp_http_referer': page + '&adv_done=moved'})[1]
said = adm.req('/wp-admin/admin.php?' + adm.last_location.split('?', 1)[1])[1]
check('an instalment moved from Payroll: its page says so', qs.get('adv_done') == 'moved' and 'data-instalment-notice' in said and 'The instalment moved' in said, qs)
php("$wpdb->update($p.'ews_advance_instalments',['taken_run_id'=>999],['id'=>%s]);" % f['instalment_id'])
qs = adm.post('ews_advance_move', **{**f, '_wp_http_referer': page + '&adv_done=moved'})[1]
said = adm.req('/wp-admin/admin.php?' + adm.last_location.split('?', 1)[1])[1]
check('...one that cannot move says why, not what the last one said', qs.get('adv_error') == 'closed' and 'adv_done' not in qs and 'already taken in a closed month' in said and 'The instalment moved' not in said, qs)
php("$wpdb->update($p.'ews_advance_instalments',['taken_run_id'=>0],['id'=>%s]);" % f['instalment_id'])


def refused(text):
    php("update_option('ews_e2e_jr',%s,true);" % ("['error'=>%s]" % json.dumps(text).replace('$', '\\$') if text else '[]'))


php("$wpdb->query(\"UPDATE {$p}ews_salary_advances SET status='Cancelled'\");")
f = form(emp, '/app/?ews_view=requests', 'ews_advance_request_create')
ASK = dict(amount=600, instalments=2, reason='car')
before = world()
refused('ews_salary_advances')
qs = emp.post('ews_advance_request_create', **{**f, **ASK})[1]
refused('')
check('whether there is an open advance could not be read: not asked', qs.get('adv_error') == 'save' and world() == before, qs)
php("$wpdb->query(\"RENAME TABLE {$p}ews_salary_advances TO {$p}ews_e2e_aside\");")
qs = emp.post('ews_advance_request_create', **{**f, **ASK})[1]
php("$wpdb->query(\"RENAME TABLE {$p}ews_e2e_aside TO {$p}ews_salary_advances\");")
check('the table of the advances is gone: nobody asks for a second one', qs.get('adv_error') == 'save' and world() == before and q("SELECT details FROM {p}ews_audit_log WHERE action='table_gone'")[0]['details'].startswith('The table %sews_salary_advances is missing' % P), qs)
emp.post('ews_advance_request_create', **{**f, **ASK})
f = form(adm, '/app/?ews_view=approvals', 'ews_advance_respond')
before = world()
refused('SELECT * FROM `%sews_salary_advances` WHERE id=' % P)
qs = adm.post('ews_advance_respond', **{**f, 'decision': 'approve', 'ews_return': 'approvals'})[1]
refused('')
check('the advance could not be read: not "decided"', qs.get('adv_error') == 'save' and 'adv_done' not in qs and world() == before, qs)

emp_page = PAY + '&month=%s&employee=%d' % (MONTH, E)
adm.post('ews_payroll_adjust_save', **{**form(adm, emp_page, 'ews_payroll_adjust_save'), 'kind': 'bonus', 'amount': 5, 'reason': 'x'})
for name, page, action, text in (('a bonus', emp_page, 'ews_payroll_adjust_delete', 'SELECT a.*,e.name FROM'), ('a salary', PAY + '&tab=salaries', 'ews_payroll_rate_delete', 'SELECT r.employee_id,r.effective_from,e.name FROM')):
    before, f = world(), form(adm, page, action)
    refused(text)
    qs = adm.post(action, **f)[1]
    refused('')
    check('%s to remove that could not be read: not "does not exist"' % name, qs.get('payroll_error') == 'not_saved' and world() == before, qs)

# ------------------------------------------------------------------ the closed months cannot be read
r = json.loads(php("$wpdb->suppress_errors(true);" + CALL + "$a=$f('payroll_closed_months','2026-01-10','2026-03-02');add_filter('query',function($s){return strpos($s,'month BETWEEN')!==false?'SELECT no_such_column FROM (SELECT 1 a) t':$s;});echo json_encode([$a,$f('payroll_closed_months','2026-01-10','2026-03-02')]);"))
check('closed months that cannot be read are "not known", neither closed nor open', r == [[], None], r)

# ------------------------------------------------------------------ an offline press of an earlier month, while that month is being closed
r = json.loads(php("""%s $wpdb->suppress_errors(true); update_option('ews_working_days',[0,1,2,3,4,5,6],false); update_option('ews_working_hours',['start'=>'08:00','normal_until'=>'10:00','end'=>'16:00'],false);
    $f('offline_store')->ensureSchema(); $wpdb->query("DELETE FROM {$p}ews_payroll_runs"); $wpdb->query("DELETE FROM {$p}ews_payslips"); $wpdb->query("DELETE FROM {$p}ews_time_logs"); $wpdb->update($p.'ews_employees',['attendance_enabled'=>1,'created_at'=>'2020-01-01 00:00:00'],['id'=>%d]);
    wp_set_current_user((int)$f('people_employee',%d)->wp_user_id); $e=$f('people_employee',%d); update_option('ews_feature_corrections',1,false); $at=strtotime('%s-20 08:05:00'); $out=[]; $wpdb->query("DELETE FROM {$p}ews_schedule"); $wpdb->insert($p.'ews_schedule',['employee_id'=>$e->id,'work_date'=>gmdate('Y-m-d',$at),'status'=>'Office']);
    foreach([0,1] as $k){ $wpdb->query("DELETE FROM {$p}ews_time_logs"); $wpdb->query("DELETE FROM {$p}ews_attendance_corrections");
        $wpdb->insert($p.'ews_offline_presses',['press_uuid'=>wp_generate_uuid4(),'employee_id'=>$e->id,'user_id'=>$e->wp_user_id,'event_type'=>'sign_in','press_unix'=>$at,'latitude'=>30.0444,'longitude'=>31.2357,'accuracy'=>20,'location_ts'=>$at*1000,'received_at'=>current_time('mysql')]);
        $row=$wpdb->get_row("SELECT * FROM {$p}ews_offline_presses ORDER BY id DESC LIMIT 1");
        if($k)add_filter('query',function($s)use($wpdb,$p){static $n=0;if(strpos($s,'GET_LOCK')!==false&&strpos($s,'payroll')&&!$n++)mysqli_query($wpdb->dbh,"INSERT INTO {$p}ews_payroll_runs (month,employees,total_net,currency,closed_by) VALUES ('%s',0,0,'EGP',1)");return $s;});
        $f('offline_press_decide_locked',$e,$row,[],true,'not_required');
        $x=$wpdb->get_row($wpdb->prepare("SELECT decision,reason FROM {$p}ews_offline_presses WHERE id=%%d",$row->id),ARRAY_A);
        $out[]=[$x['decision'],$x['reason'],(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_time_logs"),(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_attendance_corrections")]; }
    $wpdb->query("DELETE FROM {$p}ews_payroll_runs");$wpdb->query("DELETE FROM {$p}ews_offline_presses"); echo wp_json_encode([$wpdb->last_error,$out]);""" % (CALL, E, E, E, MONTH, MONTH)))
check('an offline press of an open month is recorded; when its month closes just before, the manager gets it', r[1] == [['auto', '', 1, 0], ['manager', 'month_closed', 0, 1]], r)
print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
