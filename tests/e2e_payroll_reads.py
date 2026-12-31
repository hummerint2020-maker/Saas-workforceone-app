"""A month is closed on complete figures only (3.31.228, docs/tasks/payroll-close-reads.md).

Pins: every read of closing a month refused by the database, one after the other: the month is never closed and the Audit Log has the database's answer; then it
closes with the right net; a table that does not exist does not block it; the page says so and offers no closing, the Excel export refuses; an attendance correction
in a closed month (its difference is not carried when the pay cannot be read); a bonus, a removal, a correction and a moved instalment while another session is
closing; a write that the database refuses is not called saved.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_payroll_reads.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes Workforce One test data; never run against a real site.
"""
import atexit, html, json, os, re, subprocess, sys, threading, time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import HERE, S, WP, Session, check, ids, php, q, results, wp  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-payroll'
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
E = ids()['eid']
MU = php("wp_mkdir_p(WPMU_PLUGIN_DIR);echo WPMU_PLUGIN_DIR;") + '/ews-e2e-payroll-reads.php'
# bad: the queries that contain a text are refused (an error, not a missing table); wait: closing waits 4 seconds just before its transaction.
open(MU, 'w').write("""<?php $x = get_option('ews_e2e_pr'); if (is_array($x)) add_filter('query', function ($q) use ($x) {
    if (!empty($x['bad']) && strpos($q, $x['bad']) !== false) return 'SELECT no_such_column FROM (SELECT 1 a) t';
    return $q; });""")

FLAG = S + '/pr_closing'


def clean():
    for f in (MU, FLAG):
        if os.path.exists(f):
            os.remove(f)
    php("delete_option('ews_e2e_pr');delete_option('ews_feature_advances');delete_option('ews_payroll_day_divisor');foreach(['ews_payslips','ews_payroll_runs','ews_pay_adjustments','ews_pay_rates','ews_salary_advances','ews_advance_instalments','ews_attendance_corrections'] as $t)$wpdb->query(\"DELETE FROM {$p}$t\");")


atexit.register(clean)
if os.path.exists(FLAG):
    os.remove(FLAG)


def bad(text):
    php("update_option('ews_e2e_pr',%s,true);" % ("['bad'=>%s]" % json.dumps(text).replace('$', '\\$') if text else '[]'))


seed = json.loads(php(r"""
    foreach(['ews_pay_rates','ews_pay_adjustments','ews_payroll_runs','ews_payslips','ews_schedule','ews_time_logs','ews_overtime_requests','ews_early_leave_requests','ews_leave_requests','ews_leave_schedule_snapshots','ews_company_calendar','ews_break_sessions','ews_audit_log','ews_notifications','ews_attendance_corrections'] as $t) $wpdb->query("DELETE FROM {$p}$t");
    foreach(['ews_payroll_day_divisor','ews_payroll_day_base','ews_payroll_absence_days','ews_payroll_overtime_rate','ews_payroll_overtime_rate_off','ews_payroll_max_deduction_days','ews_payroll_currency','ews_payroll_employee_view','ews_shifts','ews_notification_policy'] as $o) delete_option($o);
    update_option('ews_working_days',[0,1,2,3,4],false); update_option('ews_working_hours',['start'=>'08:00','normal_until'=>'10:00','end'=>'16:00'],false); update_option('ews_grace_period',10,false); update_option('ews_feature_breaks',0,false);
    update_option('ews_feature_advances',1,false); $o=new EWS_Manager_V31_1(); $m=new ReflectionMethod($o,'ensure_advances_schema'); $m->setAccessible(true); $m->invoke($o);
    $wpdb->query("DELETE FROM {$p}ews_salary_advances"); $wpdb->query("DELETE FROM {$p}ews_advance_instalments");
    $month=date('Y-m',strtotime('first day of last month',current_time('timestamp'))); $work=[];
    for($t=strtotime($month.'-01');date('Y-m',$t)===$month;$t=strtotime('+1 day',$t)){if((int)date('w',$t)<=4)$work[]=date('Y-m-d',$t);}
    $e=%d; foreach($work as $i=>$d){ $wpdb->insert($p.'ews_schedule',['employee_id'=>$e,'work_date'=>$d,'status'=>'Office']); if($i===1)continue;
        foreach(['sign_in'=>$i===2?'08:12':'08:00','sign_out'=>'16:00'] as $k=>$h)$wpdb->insert($p.'ews_time_logs',['employee_id'=>$e,'user_id'=>0,'work_date'=>$d,'event_type'=>$k,'event_at'=>"$d $h:00",'scheduled_status'=>'Office','location_status'=>'office']); }
    $wpdb->insert($p.'ews_pay_rates',['employee_id'=>$e,'effective_from'=>gmdate('Y-m-01',strtotime($month.'-01 -3 months')),'basic'=>9000,'allowances'=>wp_json_encode([['name'=>'Transport','amount'=>1500]]),'created_by'=>1]);
    $wpdb->insert($p.'ews_salary_advances',['employee_id'=>$e,'amount'=>300,'instalments'=>1,'status'=>'Paid','requested_at'=>current_time('mysql'),'paid_on'=>$month.'-01']); $a=(int)$wpdb->insert_id;
    $wpdb->insert($p.'ews_advance_instalments',['advance_id'=>$a,'employee_id'=>$e,'seq'=>1,'month'=>$month,'amount'=>300]);
    echo wp_json_encode(['month'=>$month,'work'=>$work,'inst'=>(int)$wpdb->insert_id]);""" % E).splitlines()[-1])
MONTH, W, INST = seed['month'], seed['work'], seed['inst']
# 10,500 a month: absent −350.00, 12 minutes late −8.75, the instalment −300.
NET = 9841.25
CALL = "wp_set_current_user(1);$wpdb->suppress_errors(true);$o=new EWS_Manager_V31_1();$f=function($n,...$a)use($o){$m=new ReflectionMethod('EWS_Manager_V31_1',$n);$m->setAccessible(true);return $m->invokeArgs($o,$a);};"
CLEAR = "$wpdb->query(\"DELETE FROM {$p}ews_payslips\");$wpdb->query(\"DELETE FROM {$p}ews_payroll_runs\");$wpdb->query(\"UPDATE {$p}ews_advance_instalments SET taken_run_id=0\");"

# ------------------------------------------------------------------ every read, one after the other, in one process
out = json.loads(php(CALL + """
    $at='';$list=[];$go=true;$hit=0;$sub='SELECT no_such_column FROM (SELECT 1 a) t';
    add_filter('query',function($q)use(&$at,&$list,&$go,&$sub,&$hit){ if($q==='START TRANSACTION')$go=false; if(!$go)return $q; if($at==='')$list[$q]=$q; if($q!==$at||$hit)return $q; $hit++; return $sub; });
    $try=function($k)use(&$at,&$go,&$hit,$f,$wpdb,$p){ wp_cache_flush(); $at=$k;$hit=0;$go=true; $r=$f('payroll_close_locked','%s'); $go=false; $net=$wpdb->get_var("SELECT net FROM {$p}ews_payslips"); %s return [isset($r['run_id'])?'closed':$r['error'],$net,$hit]; };
    $try('');$list=[];$good=$try(''); $res=[]; foreach($list as $k=>$q){ $r=$try($k); $res[]=[$r[0],$r[1],$r[2].' '.substr(preg_replace('/\\s+/',' ',$q),0,110)]; }
    $again=$try(''); $sub='SELECT x FROM ews_e2e_no_such_table'; $missing=null; foreach($list as $k=>$q)if(strpos($q,'ews_early_leave_requests')!==false){$missing=$try($k);break;}
    $go=false; echo wp_json_encode(['good'=>$good,'res'=>$res,'again'=>$again,'missing'=>$missing,'audit'=>(array)$wpdb->get_results("SELECT details FROM {$p}ews_audit_log WHERE action='payroll_unread'",ARRAY_A)]);""" % (MONTH, CLEAR)).splitlines()[-1])
check('the month closes with the right net', out['good'][0] == 'closed' and abs(float(out['good'][1]) - NET) < 0.001, out['good'])
res = out['res']
check('there are enough reads for this to prove something (%d)' % len(res), len(res) > 12 and all(any(t in r[2] for r in res) for t in ('ews_time_logs', 'ews_pay_rates', 'ews_pay_adjustments', 'ews_advance_instalments', 'ews_schedule', 'ews_leave_schedule_snapshots', 'ews_early_leave_requests', 'ews_payroll_runs', 'ews_payroll_day_divisor', 'ews_employees', 'SHOW TABLES')), [r[2] for r in res])
wrong = [r for r in res if r[0] != 'unread' or r[1] is not None or not r[2].startswith('1 ')]
check('any one of them refused: the month is not closed', not wrong, wrong)
check('...each time the Audit Log has the database\'s answer', len(out['audit']) == len(res) and all('no_such_column' in a['details'] and MONTH in a['details'] for a in out['audit']), (len(out['audit']), out['audit'][:1]))
check('and after that it closes with the right net', out['again'][0] == 'closed' and abs(float(out['again'][1]) - NET) < 0.001, out['again'])
check('a table that is not there does not block it', out['missing'] and out['missing'][0] == 'closed' and abs(float(out['missing'][1]) - NET) < 0.001, out['missing'])

# ------------------------------------------------------------------ a table that every site has is gone (3.31.231)
BACK = "foreach(\\WorkforceOne\\Support\\SchemaCheck::MONEY as $t)if($wpdb->get_var(\"SHOW TABLES LIKE '{$p}aside_$t'\")){$wpdb->query(\"DROP TABLE IF EXISTS {$p}$t\");$wpdb->query(\"RENAME TABLE {$p}aside_$t TO {$p}$t\");}"
atexit.register(lambda: php(BACK + "update_option('ews_feature_overtime',0,false);delete_option('ews_journey_made');delete_transient('ews_table_gone');"))


def aside(table):
    php("$wpdb->query(\"RENAME TABLE {$p}%s TO {$p}aside_%s\");" % (table, table))


out = json.loads(php(CALL + """
    update_option('ews_feature_overtime',1,false); delete_transient('ews_table_gone'); $wpdb->query("DELETE FROM {$p}ews_audit_log WHERE action='table_gone'"); $asked=[];
    add_filter('query',function($q)use(&$asked,$p){if(preg_match_all('/ews_[a-z_]+/',str_replace('\\\\','',$q),$m))foreach($m[0] as $t)$asked[$t]=1;return $q;});
    $try=function()use($f,$wpdb,$p,&$asked){ wp_cache_flush(); $asked=[]; $r=$f('payroll_close_locked','%s'); $a=$asked; $n=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_payroll_runs"); $net=$wpdb->get_var("SELECT net FROM {$p}ews_payslips"); %s return [isset($r['run_id'])?'closed':$r['error'],$n,$net,$a]; };
    $good=$try(); $res=[]; foreach(\\WorkforceOne\\Support\\SchemaCheck::MONEY as $t){ $wpdb->query("RENAME TABLE {$p}$t TO {$p}aside_$t"); $r=$try(); $wpdb->query("RENAME TABLE {$p}aside_$t TO {$p}$t"); $res[$t]=[$r[0],$r[1],isset($good[3][$t])]; }
    $f('payroll_close_locked','%s'); $runs=$wpdb->get_results("SELECT * FROM {$p}ews_payroll_runs",ARRAY_A); $slips=$wpdb->get_results("SELECT * FROM {$p}ews_payslips",ARRAY_A); $open=[];
    foreach(\\WorkforceOne\\Support\\SchemaCheck::MONEY as $t){ if($t==='ews_payslips')continue; wp_cache_flush(); $wpdb->query("RENAME TABLE {$p}$t TO {$p}aside_$t"); $r=$f('payroll_reopen_locked','%s'); $wpdb->query("RENAME TABLE {$p}aside_$t TO {$p}$t");
        $open[$t]=[$r['error']??'reopened',$wpdb->get_results("SELECT * FROM {$p}ews_payroll_runs",ARRAY_A)===$runs&&$wpdb->get_results("SELECT * FROM {$p}ews_payslips",ARRAY_A)===$slips]; if(empty($r['error']))$f('payroll_close_locked','%s'); }
    %s $again=$try(); update_option('ews_feature_overtime',0,false); $wpdb->query("RENAME TABLE {$p}ews_overtime_requests TO {$p}aside_ews_overtime_requests"); $off=$try(); $wpdb->query("RENAME TABLE {$p}aside_ews_overtime_requests TO {$p}ews_overtime_requests");
    $had=$wpdb->get_var("SHOW TABLES LIKE '{$p}ews_journeys'"); if($had)$wpdb->query("RENAME TABLE {$p}ews_journeys TO {$p}aside_ews_journeys"); $made=get_option('ews_journey_made',null); $j=[]; foreach([0,1] as $m){update_option('ews_journey_made',$m,true);$j[]=$try()[0];} if($made===null)delete_option('ews_journey_made');else update_option('ews_journey_made',$made,true); if($had)$wpdb->query("RENAME TABLE {$p}aside_ews_journeys TO {$p}ews_journeys");
    echo wp_json_encode(['open'=>$open,'good'=>$good[0],'res'=>$res,'again'=>[$again[0],$again[2]],'off'=>$off[0],'journeys'=>$j,'audit'=>$wpdb->get_col("SELECT details FROM {$p}ews_audit_log WHERE action='table_gone'")]);""" % (MONTH, CLEAR, MONTH, MONTH, MONTH, CLEAR)).splitlines()[-1])
NOT_READ = ['ews_attendance_corrections']   # an approved one has changed the sign-ins already; closing does not ask for it, reopening does
read = {t: r for t, r in out['res'].items() if r[2]}
wrong = {t: r for t, r in read.items() if r[0] != ('save' if t == 'ews_payslips' else 'gone') or r[1]}
check('any table of the figures that is gone: the month is not closed, and it is not "try again" (%d tables)' % len(read), out['good'] == 'closed' and sorted(set(out['res']) - set(read)) == NOT_READ and not wrong, (wrong, sorted(set(out['res']) - set(read))))
kept = {t: r for t, r in out['open'].items() if r != ['gone', True]}
check('...a closed month is not reopened either: its payslips are the only right figures left', len(out['open']) == 18 and not kept, kept)
check('...the Audit Log names it, whichever it is', len(out['audit']) >= 13 and all('is missing from the database' in a for a in out['audit']), out['audit'][:2])
check('...with all of them back, it closes with the right net', out['again'][0] == 'closed' and abs(float(out['again'][1]) - NET) < 0.001, out['again'])
check('the table of a feature that is off is not needed', out['off'] == 'closed', out['off'])
check('journeys that were never made do not block it; made and gone, they do', out['journeys'] == ['closed', 'gone'], out['journeys'])
php("$wpdb->query(\"DELETE FROM {$p}ews_audit_log WHERE action='payroll_unread'\");")

# ------------------------------------------------------------------ the page, the export and closing, over HTTP
adm = Session('admin', 'admin')


def nonce(action, page):
    for form in re.findall(r'<form.*?</form>', page, re.S):
        if 'value="%s"' % action in form:
            return re.search(r'name="_wpnonce" value="([^"]+)"', form).group(1)
    return ''


page = adm.req(PAGE + '&month=' + MONTH)[1]
close_nonce, export = nonce('ews_payroll_close', page), html.unescape(re.search(r'href="([^"]*action=ews_payroll_export[^"]*)"', page).group(1)).split('127.0.0.1:8080')[-1]
detail = adm.req(PAGE + '&month=%s&employee=%d' % (MONTH, E))[1]
add_nonce = nonce('ews_payroll_adjust_save', detail)
UNREAD = 'could not be read'
check('the page of an open month offers to close it and says nothing', bool(close_nonce) and UNREAD not in page)
bad("event_type IN ('sign_in','sign_out')")
hit = php("$x=0;add_filter('query',function($q)use(&$x){if(strpos($q,'no_such_column')!==false)$x++;return $q;},99);" + CALL + "$f('payroll_month','%s');echo $x;" % MONTH)
if hit == '0':
    bad('ews_time_logs')
page = adm.req(PAGE + '&month=' + MONTH)[1]
check('a read refused: the page says so and does not offer to close', UNREAD in page and not nonce('ews_payroll_close', page))
st, _, h = adm.req(export)
check('...the Excel file is refused, with the reason', st == 302 and 'payroll_error=unread' in h.get('Location', ''), (st, h.get('Location'), h.get('Content-Type')))
st, qs, _ = adm.post('ews_payroll_close', _wpnonce=close_nonce, month=MONTH)
check('...and closing it says so', qs.get('payroll_error') == 'unread' and not q("SELECT id FROM {p}ews_payroll_runs"), qs)
bad('')
st, _, h = adm.req(export)
check('with every read back, the file is there', st == 200 and 'spreadsheet' in h.get('Content-Type', ''), (st, h.get('Content-Type')))
aside('ews_leave_requests')
page = adm.req(PAGE + '&month=' + MONTH)[1]
st, _, h = adm.req(export)
closing = adm.post('ews_payroll_close', _wpnonce=close_nonce, month=MONTH)[1]
known = json.loads(php(CALL + "echo json_encode($f('payroll_closed_months','2026-01-01','2026-02-01'));"))
php(BACK)
check('a table that is gone: the page says that it must be restored, and does not offer to close', 'restore it from a backup' in page and not nonce('ews_payroll_close', page))
check('...the file and closing too', 'payroll_error=gone' in h.get('Location', '') and closing.get('payroll_error') == 'gone' and not q("SELECT id FROM {p}ews_payroll_runs"), (h.get('Location'), closing))
aside('ews_payroll_runs')
r = json.loads(php("$wpdb->suppress_errors(true);" + CALL + "echo json_encode([$f('payroll_closed_months','2026-01-01','2026-02-01'),$f('cx_payroll_net',%d,'%s')]);" % (E, MONTH)))
php(BACK)
check('...without the table of the closed months nobody knows which are closed, and a correction is not approved', known == [] and r == [None, False], (known, r))
php("$wpdb->insert($p.'ews_payroll_runs',['month'=>'2026-01','employees'=>0,'closed_by'=>1]);")
aside('ews_attendance_corrections')
r = json.loads(php("$wpdb->suppress_errors(true);" + CALL + "echo json_encode($f('payroll_reopen_locked','2026-01'));"))
php(BACK + "$wpdb->query(\"DELETE FROM {$p}ews_payroll_runs\");")
check('...and a month is not reopened without its corrections: what they carried would stay', r == {'error': 'gone'}, r)


def adjust(amount, reason):
    return adm.post('ews_payroll_adjust_save', _wpnonce=add_nonce, employee_id=E, month=MONTH, kind='bonus', amount=amount, reason=reason)[1]


ADJ = "SELECT id,month,reason,amount FROM {p}ews_pay_adjustments ORDER BY id"
bad('INSERT INTO `%sews_pay_adjustments`' % php('echo $p;'))
qs = adjust('70', 'Refused')
bad('')
check('a bonus the database refuses is not called saved', qs.get('payroll_error') == 'not_saved' and not q(ADJ) and not q("SELECT id FROM {p}ews_audit_log WHERE action='pay_adjustment_added'"), qs)
check('...and then it is saved', adjust('70', 'Kept').get('payroll_saved') == 'adjustment' and len(q(ADJ)) == 1)
aid = int(q(ADJ)[0]['id'])
del_nonce = nonce('ews_payroll_adjust_delete', adm.req(PAGE + '&month=%s&employee=%d' % (MONTH, E))[1])
move_nonce = re.search(r'name="_wpnonce" value="([^"]+)"', next((f for f in re.findall(r'<form.*?</form>', adm.req('/wp-admin/admin.php?page=ews31-advances')[1], re.S) if 'name="instalment_id" value="%d"' % INST in f), 'name="_wpnonce" value="none"')).group(1)

# ------------------------------------------------------------------ while another session is closing
fix = int(php("$wpdb->insert($p.'ews_attendance_corrections',['employee_id'=>%d,'work_date'=>gmdate('Y-m-d',strtotime('%s-10 -1 month')),'type'=>'time','target'=>'sign_out','status'=>'approved','source'=>'employee','reason'=>'x','requested_by'=>1,'requested_at'=>current_time('mysql')]); echo $wpdb->insert_id;" % (E, MONTH)))
old = int(php("$wpdb->insert($p.'ews_attendance_corrections',['employee_id'=>%d,'work_date'=>gmdate('Y-m-d',strtotime('%s-11 -1 month')),'type'=>'time','target'=>'sign_out','status'=>'approved','source'=>'employee','reason'=>'x','requested_by'=>1,'requested_at'=>current_time('mysql')]); echo $wpdb->insert_id;" % (E, MONTH)))
OLD = php("$m=gmdate('Y-m',strtotime('%s-01 -1 month')); $wpdb->insert($p.'ews_payroll_runs',['month'=>$m,'employees'=>0,'closed_by'=>1]); echo $m;" % MONTH)
# One for a day of the month being closed: a forgotten Sign In, approved while it closes.
SAME = int(php("$wpdb->query(\"DELETE FROM {$p}ews_time_logs WHERE employee_id=%d AND work_date='%s'\"); foreach(['sign_in'=>'09:30','sign_out'=>'16:00'] as $k=>$h)$wpdb->insert($p.'ews_time_logs',['employee_id'=>%d,'user_id'=>0,'work_date'=>'%s','event_type'=>$k,'event_at'=>'%s '.$h.':00','scheduled_status'=>'Office','location_status'=>'office']); $wpdb->insert($p.'ews_attendance_corrections',['employee_id'=>%d,'work_date'=>'%s','type'=>'time','target'=>'sign_in','sign_in_at'=>'%s 08:00:00','status'=>'pending','source'=>'employee','reason'=>'x','requested_by'=>1,'requested_at'=>current_time('mysql')]); echo $wpdb->insert_id;" % (E, W[6], E, W[6], W[6], E, W[6], W[6])))
DUE = float(php(CALL + "echo $f('payroll_month','%s',%d)[0]['pay']['net'];" % (MONTH, E)))
closing = subprocess.Popen(WP + ['eval', 'global $wpdb; $p=$wpdb->prefix; ' + CALL + "add_filter('query',function($q){if($q==='START TRANSACTION'){file_put_contents('%s/pr_closing','1');sleep(5);}return $q;}); $r=$f('ews_with_lock','payroll',function()use($f){return $f('payroll_close_locked','%s');},['error'=>'busy'],20); echo isset($r['run_id'])?'closed':$r['error'];" % (S, MONTH)], stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, text=True, env={**os.environ, 'S': S})
for _ in range(100):
    if os.path.exists(FLAG):
        break
    time.sleep(0.1)
got = {}
MOVE = CALL + "$_POST=$_REQUEST=['instalment_id'=>%d,'_wpnonce'=>wp_create_nonce('ews_advance_move_%d')];remove_all_filters('wp_redirect');add_filter('wp_redirect',function($u){echo wp_parse_url($u,PHP_URL_QUERY);exit;});$o->advance_move();" % (INST, INST)
jobs = {
    'bonus': lambda: got.update(bonus=adjust('500', 'Late bonus')),
    'removal': lambda: got.update(removal=adm.post('ews_payroll_adjust_delete', _wpnonce=del_nonce, adjustment_id=aid)[1]),
    'move': lambda: got.update(move=php(MOVE)),
    'same': lambda: got.update(same=php(CALL + "echo $f('cx_finalize',%d,true,'',true,null,'%s');" % (SAME, W[6]))),
    'carry': lambda: got.update(carry=php(CALL + "$c=$f('cx_get',%d);echo $f('cx_month_lock',$c->work_date,function()use($f,$c){return $f('cx_payroll_carry',$c,-100.0);});" % fix)),
}
th = [threading.Thread(target=j) for j in jobs.values()]
for t in th:
    t.start()
for t in th:
    t.join()
closed = closing.communicate()[0].strip()
slip = q("SELECT net FROM {p}ews_payslips")
check('the month closes, with the bonus that was there', closed == 'closed' and len(slip) == 1 and abs(float(slip[0]['net']) - DUE) < 0.001 and DUE < NET + 70, (closed, slip, DUE))
check('a bonus sent meanwhile is told that the month is closed, and is not kept', got['bonus'].get('payroll_error') == 'closed' and not [a for a in q(ADJ) if a['reason'] == 'Late bonus'], (got['bonus'], q(ADJ)))
check('...a removal too, and the bonus stays', got['removal'].get('payroll_error') == 'closed' and [a for a in q(ADJ) if int(a['id']) == aid], got['removal'])
inst = q("SELECT month,moved,taken_run_id FROM {p}ews_advance_instalments WHERE id=%d" % INST)[0]
check('an instalment just taken by the payslip is not moved', 'adv_error=closed' in got['move'] and inst['month'] == MONTH and inst['moved'] == '0' and int(inst['taken_run_id']) > 0, (got['move'], inst))
NEXT = php("echo gmdate('Y-m',strtotime('%s-01 +1 month'));" % MONTH)
carried = [a for a in q(ADJ) if 'Attendance correction #%d ' % fix in a['reason']]
same = [a for a in q(ADJ) if 'Attendance correction #%d ' % SAME in a['reason']]
check('a correction of the month being closed is approved after it, and what it changes goes to the next month', got['same'] == 'approved' and len(same) == 1 and same[0]['month'] == NEXT and abs(float(same[0]['amount']) - (NET + 70 - DUE)) < 0.011, (got['same'], same, NET + 70 - DUE))
check('a correction of an earlier month waits and goes to the next open month', len(carried) == 1 and carried[0]['month'] == NEXT and got['carry'].startswith(NEXT), (got['carry'], carried))

bad('FROM `%sews_payroll_runs`' % php('echo $p;'))
st, _, h = adm.req(export)
closed_page = adm.req(PAGE + '&month=' + MONTH)[1]
bad('')
check('the file of a closed month is not worked out again when the month cannot be read', st == 302 and 'payroll_error=unread' in h.get('Location', '') and UNREAD in closed_page and not nonce('ews_payroll_close', closed_page), (st, h.get('Location')))
check('...and with it, it is its payslips', adm.req(export)[0] == 200)
one_read = php("update_option('ews_payroll_day_divisor',22,false);wp_cache_flush();$wpdb->suppress_errors(true);add_filter('query',function($q){return strpos($q,'option_name IN')!==false?'SELECT no_such_column FROM (SELECT 1 a) t':$q;});new EWS_Manager_V31_1();echo get_option('ews_payroll_day_divisor','default');")
check('settings that could not be read are not taken for never saved', one_read == '22', one_read)
php("delete_option('ews_payroll_day_divisor');")

# ------------------------------------------------------------------ a correction in a closed month, the pay unreadable
php("$wpdb->query(\"DELETE FROM {$p}ews_pay_adjustments WHERE reason LIKE 'Attendance correction%%'\"); $wpdb->update($p.'ews_attendance_corrections',['work_date'=>'%s','payroll_note'=>null],['id'=>%d]);" % (W[1], fix))
SPOIL = "add_filter('query',function($q){return strpos($q,'ews_time_logs')!==false&&strpos($q,'BETWEEN')!==false?'SELECT no_such_column FROM (SELECT 1 a) t':$q;});"
r = json.loads(php(CALL + "$n=$f('cx_payroll_net',%d,'%s');%s echo json_encode([$n,$f('cx_payroll_net',%d,'%s')]);" % (E, MONTH, SPOIL, E, MONTH)))
check('its net can be worked out, and is "not known" when a read is refused', isinstance(r[0], (int, float)) and r[0] > 1000 and r[1] is False, r)
note = php(CALL + SPOIL + "$c=$f('cx_get',%d);echo $f('cx_payroll_carry',$c,9000.0);" % fix)
check('...then nothing is carried, and HR is told', note.startswith('NOT CARRIED') and not [a for a in q(ADJ) if 'Attendance correction' in a['reason']] and q("SELECT payroll_note FROM {p}ews_attendance_corrections WHERE id=%d" % fix)[0]['payroll_note'] == note
      and len(q("SELECT id FROM {p}ews_audit_log WHERE action='pay_adjustment_failed'")) == 1, note)
php("$wpdb->update($p.'ews_attendance_corrections',['type'=>'out','target'=>'','work_date'=>'%s','sign_out_at'=>'%s 16:00:00','status'=>'pending'],['id'=>%d]); $wpdb->query(\"DELETE FROM {$p}ews_time_logs WHERE employee_id=%d AND work_date='%s' AND event_type='sign_out'\");" % (W[4], W[4], fix, E, W[4]))
LOGS = "SELECT COUNT(*) n FROM {p}ews_time_logs WHERE employee_id=%d AND work_date='%s'" % (E, W[4])
one = "add_filter('query',function($q){static $on=false;if(strpos($q,'ews_payroll_runs')!==false)$on=true;return $on&&strpos($q,'ews_time_logs')!==false&&strpos($q,'SELECT')===0?'SELECT no_such_column FROM (SELECT 1 a) t':$q;});"
said = php(CALL + one + "echo $f('cx_finalize',%d,true,'',true);" % fix)
check('the net before it cannot be read: the correction is not approved', said == 'unread' and q("SELECT status FROM {p}ews_attendance_corrections WHERE id=%d" % fix)[0]['status'] == 'pending' and q(LOGS)[0]['n'] == '1', said)
said = php(CALL + "echo $f('cx_finalize',%d,true,'',true);" % fix)
check('...and then it is', said == 'approved' and q(LOGS)[0]['n'] == '2', said)

php("$wpdb->update($p.'ews_attendance_corrections',['status'=>'pending','needs_hr'=>0],['id'=>%d]); $wpdb->query(\"DELETE FROM {$p}ews_time_logs WHERE employee_id=%d AND work_date='%s' AND event_type='sign_out'\");" % (fix, E, W[4]))
said = php(CALL + one + "echo $f('cx_after_manager',%d);" % fix)
row = q("SELECT status,needs_hr FROM {p}ews_attendance_corrections WHERE id=%d" % fix)[0]
check('a manager approves one that cannot be applied: told so, and it stays theirs', said == 'unread' and row == {'status': 'pending', 'needs_hr': '0'}, (said, row))
said = php(CALL + one + "echo $f('cx_after_manager',%d,true);" % fix)
row = q("SELECT status,needs_hr FROM {p}ews_attendance_corrections WHERE id=%d" % fix)[0]
check('with no approval needed, one that cannot be applied waits for HR, not for nobody', said == 'pending_hr' and row == {'status': 'pending_hr', 'needs_hr': '1'}, (said, row))

# ------------------------------------------------------------------ one piece: what happens while an approval waits, and until its difference is carried
RESET = "$wpdb->update($p.'ews_attendance_corrections',['status'=>'pending','needs_hr'=>0,'payroll_note'=>null],['id'=>%d]); $wpdb->query(\"DELETE FROM {$p}ews_time_logs WHERE employee_id=%d AND work_date='%s' AND event_type='sign_out'\"); $wpdb->query(\"DELETE FROM {$p}ews_pay_adjustments WHERE reason LIKE 'Attendance correction%%'\");" % (fix, E, W[4])
STATE = "SELECT status,needs_hr FROM {p}ews_attendance_corrections WHERE id=%d" % fix
for call, who in (("$f('cx_after_manager',%d)" % fix, 'a manager approves it'), ("$f('cx_after_manager',%d,true)" % fix, 'no approval is needed'), ("$f('cx_finalize',%d,true,'',true,'pending','%s')" % (fix, W[4]), 'HR applies it')):
    php(RESET)
    said = php(CALL + "add_filter('query',function($q)use($wpdb,$p){static $n=0;if(strpos($q,'GET_LOCK')!==false&&!$n++)mysqli_query($wpdb->dbh,\"UPDATE {$p}ews_attendance_corrections SET status='cancelled' WHERE id=%d\");return $q;});echo %s;" % (fix, call))
    row = q(STATE)[0]
    check('withdrawn while the approval waits for the lock, it stays withdrawn (%s)' % who, said == 'done' and row == {'status': 'cancelled', 'needs_hr': '0'} and q(LOGS)[0]['n'] == '1', (said, row))
php("$wpdb->update($p.'ews_attendance_corrections',['status'=>'pending'],['id'=>%d]);$wpdb->query(\"DELETE FROM {$p}ews_time_logs WHERE correction_id=%d\");$wpdb->query(\"DELETE FROM {$p}ews_pay_adjustments WHERE reason LIKE 'Attendance correction%%'\");" % (SAME, SAME))
order = json.loads(php(CALL + "$l=[];add_filter('query',function($q)use(&$l,$p){foreach(['GET_LOCK','RELEASE_LOCK','COMMIT','INSERT INTO `'.$p.'ews_pay_adjustments'] as $k)if(strpos($q,$k)===0||strpos($q,'SELECT '.$k)===0)$l[]=substr($k,0,12);return $q;});$r=$f('cx_after_manager',%d);echo json_encode([$r,$l]);" % SAME))
check('the approval and what it carries are under one lock', order[0] == 'approved' and order[1] == ['GET_LOCK', 'COMMIT', 'INSERT INTO ', 'RELEASE_LOCK'], order)
php(RESET + "$wpdb->update($p.'ews_attendance_corrections',['status'=>'pending'],['id'=>%d]);" % old)

# ------------------------------------------------------------------ the lock is not free in time
LOCK = php(CALL + "$n='';add_filter('query',function($q)use(&$n){if(preg_match(\"/GET_LOCK\\('([^']+)'/\",$q,$m))$n=$m[1];return $q;});$f('ews_with_lock','payroll',function(){return 1;});echo $n;")
php("$wpdb->query(\"DELETE FROM {$p}ews_payslips\");$wpdb->query(\"DELETE FROM {$p}ews_payroll_runs WHERE month='%s'\");$wpdb->query(\"UPDATE {$p}ews_advance_instalments SET taken_run_id=0\");" % MONTH)
if os.path.exists(FLAG):   # left by the closing above: it would say the lock is held before it is
    os.remove(FLAG)
holder = subprocess.Popen(WP + ['eval', "global $wpdb;$wpdb->get_var(\"SELECT GET_LOCK('%s',5)\");file_put_contents('%s','1');sleep(26);" % (LOCK, FLAG)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, env={**os.environ, 'S': S})
for _ in range(100):
    if os.path.exists(FLAG):
        break
    time.sleep(0.1)
before = len(q(ADJ))
late = {}
th = [threading.Thread(target=j) for j in (lambda: late.update(bonus=adjust('9', 'No lock')), lambda: late.update(move=php(MOVE)), lambda: late.update(manager=php(CALL + "echo $f('cx_after_manager',%d);" % fix)), lambda: late.update(nobody=php(CALL + "echo $f('cx_after_manager',%d,true);" % old)))]
for t in th:
    t.start()
for t in th:
    t.join()
holder.wait()
check('the lock held too long: a bonus says so and is not kept', late['bonus'].get('payroll_error') == 'busy' and len(q(ADJ)) == before, late['bonus'])
check('...an instalment too', 'adv_error=busy' in late['move'] and q("SELECT moved FROM {p}ews_advance_instalments WHERE id=%d" % INST)[0]['moved'] == '0', late['move'])
row, row2 = q(STATE)[0], q(STATE.replace('=%d' % fix, '=%d' % old))[0]
check('...a manager who approves a correction tries again: it stays theirs', late['manager'] == 'busy' and row == {'status': 'pending', 'needs_hr': '0'} and q(LOGS)[0]['n'] == '1', (late['manager'], row))
check('...one that needs no approval waits for HR', late['nobody'] == 'pending_hr' and row2 == {'status': 'pending_hr', 'needs_hr': '1'}, (late['nobody'], row2))
print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
