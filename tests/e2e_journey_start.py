"""Employee journey (3.31.222): someone added to Employees three days before their first day, so their manager can plan the first week. The days before
it are not theirs: not an absence in the reports, the Attendance page or payroll, no office day owed, and "Plan the week" leaves them empty.

They are added through the app's own form; then the same data is moved two weeks back, so the first week is over: planned Office from Sunday,
first day on Wednesday (came), Thursday away. Someone else with the same days and no road stays as before.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_journey_start.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin) at http://127.0.0.1:8080. Wipes the schedule, attendance and payroll test data.
"""
import datetime, html, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import HERE, Session, check, php, q, results, wp  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
OPTS = ['ews_feature_journey', 'ews_journey_made', 'ews_journey_groups', 'ews_journey_reminded_on', 'ews_working_days', 'ews_working_hours', 'ews_feature_schedule_planner', 'ews_shifts', 'ews_ramadan', 'ews_schedule_types_config']
php("""file_put_contents(getenv('S').'/journey_start.ser',serialize($wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name IN ('" . implode("','",""" + repr(OPTS) + """) . "')",ARRAY_A)));""")


def restore():
    php("""foreach(""" + repr(OPTS) + """ as $o)delete_option($o);
        foreach(unserialize(file_get_contents(getenv('S').'/journey_start.ser')) as $o)$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s) ON DUPLICATE KEY UPDATE option_value=VALUES(option_value),autoload=VALUES(autoload)",$o['option_name'],$o['option_value'],$o['autoload']));
        $ids=$wpdb->get_col("SELECT id FROM {$p}ews_employees WHERE email LIKE '%@js.example.com'");
        if($ids)foreach(['ews_schedule','ews_time_logs','ews_pay_rates'] as $t)$wpdb->query("DELETE FROM {$p}$t WHERE employee_id IN (".implode(',',$ids).")");
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE email LIKE '%@js.example.com'");
        foreach(['ews_journey_list','ews_journeys','ews_journey_steps'] as $t)$wpdb->query("DROP TABLE IF EXISTS {$p}$t");delete_option('ews_journey_made');delete_option('ews_feature_journey');   // an earlier suite may have turned it on: with the tables gone it is off, or every report that reads them refuses
        wp_clear_scheduled_hook('ews_journey_tick');wp_cache_flush();""")


CALL = """$m=new EWS_Manager_V31_1();$c=function($n,...$a)use($m){$r=new ReflectionMethod($m,$n);$r->setAccessible(true);return $r->invoke($m,...$a);};
    $emp=function($i)use($wpdb,$p){return $wpdb->get_row("SELECT * FROM {$p}ews_employees WHERE id=".(int)$i);};"""


def main():
    T = datetime.date.fromisoformat(php("echo current_time('Y-m-d');"))
    first = T + datetime.timedelta(days=3)
    while first.weekday() != 2:   # a Wednesday, so three working days of its week are before it
        first += datetime.timedelta(days=1)
    php("""foreach(['ews_schedule','ews_time_logs','ews_company_calendar'] as $t)$wpdb->query("DELETE FROM {$p}$t");
        foreach(['ews_schedule_types_config','ews_shifts','ews_ramadan'] as $o)delete_option($o);
        update_option('ews_working_days',[0,1,2,3,4],false);update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'09:00','end'=>'17:00'],false);update_option('ews_feature_schedule_planner',1);
        $s=new \\WorkforceOne\\Journey\\Data\\WordPressJourneyStore($wpdb);$s->ensureSchema();update_option('ews_journey_made',1,true);update_option('ews_feature_journey',1,true);""")
    R = int(php("""$s=new \\WorkforceOne\\Journey\\Data\\WordPressJourneyStore($wpdb);
        echo $s->create(['submit_token'=>wp_generate_uuid4(),'kind'=>'join','name'=>'Malak Early','anchor'=>'%s','floor_on'=>'%s','created_by'=>1,'created_at'=>current_time('mysql')],[['title'=>'Add','owner'=>'hr','day_offset'=>-3,'system'=>'add_employee']]);""" % (first, T)))
    adm = Session('admin', 'admin')
    form = re.search(r'<form method="post".*?ews31_employee_save.*?</form>', adm.req('/app/?ews_view=employees&journey=%d' % R)[1], re.S).group(0)
    data = {html.unescape(k): html.unescape(v) for k, v in re.findall(r'name="([^"]+)" value="([^"]*)"', form)}
    adm.req('/wp-admin/admin-post.php', {**data, 'name': 'Malak Early', 'job_title': '', 'hire_date': first.isoformat(), 'domain_name': 'jsmalak', 'email': 'jsmalak@js.example.com'})
    row = q("SELECT id,hire_date FROM {p}ews_employees WHERE email='jsmalak@js.example.com'")
    check('added before the first day, with the hiring date ahead of today', len(row) == 1 and row[0]['hire_date'] == first.isoformat(), row)
    m = int(row[0]['id'])

    php("foreach([%d] as $e)$wpdb->insert($p.'ews_schedule',['employee_id'=>$e,'work_date'=>'%s','status'=>'Office']);" % (m, T))
    home = adm.req('/wp-admin/admin.php?page=ews31')[1]
    php("update_option('ews_journey_made',0,true);")
    was = adm.req('/wp-admin/admin.php?page=ews31')[1]
    php("update_option('ews_journey_made',1,true);$wpdb->query(\"DELETE FROM {$p}ews_schedule\");")
    check('planned by hand for today, before the first day: not among those who did not come', 'Malak Early' not in home and 'Malak Early' in was, ('Malak Early' in home, 'Malak Early' in was))

    # The planner, while it is still ahead: the week of the first day, empty.
    plan = json.loads(php(CALL + """$wpdb->insert($p.'ews_employees',['name'=>'Omar Before','domain_name'=>'jsomar','email'=>'jsomar@js.example.com','active'=>1,'attendance_enabled'=>1]);$o=(int)$wpdb->insert_id;
        $wk=$c('sp_week','%s');$in=$c('sp_input',$wk);$r=\\WorkforceOne\\Schedule\\WeekPlanner::plan($in);echo wp_json_encode(['o'=>$o,'new'=>array_keys($r['cells'][%d]??[]),'old'=>array_keys($r['cells'][$o]??[])]);""" % (first, m)).splitlines()[-1])
    o = plan['o']
    check('"Plan the week" plans them from their first day; everyone else the whole week', sorted(plan['new']) == [(first + datetime.timedelta(days=i)).isoformat() for i in (0, 1)] and len([d for d in plan['old'] if d >= T.isoformat()]) == len(plan['old']) >= 3, plan)

    # Two or more weeks later: the same person, the same week, over.
    back = 14 + 7 * ((first - T).days // 7 + 1) - 7
    F = first - datetime.timedelta(days=back)
    week = [(F + datetime.timedelta(days=i)).isoformat() for i in range(-3, 2)]
    php("""$wpdb->query($wpdb->prepare("UPDATE {$p}ews_journeys r JOIN {$p}ews_employees e ON e.id=r.employee_id SET r.created_at=%%s,e.created_at=%%s,r.anchor=%%s,e.hire_date=%%s WHERE e.id=%%d",'%s 09:00:00','%s 10:00:00','%s','%s',%d));$wpdb->update($p.'ews_employees',['created_at'=>'2020-01-01 10:00:00'],['id'=>%d]);
        foreach([%d,%d] as $e)foreach(%s as $i=>$d){$wpdb->insert($p.'ews_schedule',['employee_id'=>$e,'work_date'=>$d,'status'=>'Office']);
            if($i===3)foreach(['sign_in'=>'08:55:00','sign_out'=>'17:05:00'] as $k=>$h)$wpdb->insert($p.'ews_time_logs',['employee_id'=>$e,'user_id'=>1,'work_date'=>$d,'event_type'=>$k,'event_at'=>$d.' '.$h,'scheduled_status'=>'Office']);}""" % (week[0], week[0], F, F, m, o, m, o, json.dumps(week)))

    def days(e):
        return json.loads(php(CALL + """echo wp_json_encode(array_map(function($d){return [$d['date'],$d['result'],(int)$d['expected'],(int)$d['expected_minutes']];},$c('report_days',[$emp(%d)],'%s','%s')));""" % (e, week[0], week[4])).splitlines()[-1])

    def grid(e):
        return json.loads(php(CALL + """$o=[];foreach(%s as $i=>$d){$ev=$i===3?['sign_in'=>(object)['event_at'=>$d.' 08:55:00','event_type'=>'sign_in'],'sign_out'=>(object)['event_at'=>$d.' 17:05:00']]:[];$x=$c('insights_day',%d,'Office',$ev,$d,current_time('Y-m-d'),[]);$o[]=[$x['actual'],(int)$x['expected']];}echo wp_json_encode($o);""" % (json.dumps(week), e)).splitlines()[-1])
    none, new, old = 'Not Scheduled', days(m), days(o)
    check('reports: the days before the first one are no absence and expect no hours; the day away after it is one', [x[1] for x in new] == [none] * 3 + ['Present', 'Absent'] and [x[2] for x in new] == [0, 0, 0, 1, 1] and not any(x[3] for x in new[:3]), new)
    check('someone else with the same days: as before', [x[1] for x in old] == ['Absent'] * 3 + ['Present', 'Absent'] and [x[2] for x in old] == [1] * 5, old)
    check('the Attendance page and Insights say the same', grid(m) == [[none, 0]] * 3 + [['Present', 1], ['Absent', 1]] and [x[0] for x in grid(o)] == ['Absent'] * 3 + ['Present', 'Absent'], (grid(m), grid(o)))

    def pay(e, since):
        """The absences payroll takes off in the months of that week, and what it pays from."""
        return json.loads(php(CALL + """$c('ensure_payroll_schema');$wpdb->delete($p.'ews_pay_rates',['employee_id'=>%d]);$wpdb->insert($p.'ews_pay_rates',['employee_id'=>%d,'effective_from'=>'%s','basic'=>3000,'allowances'=>'[]','note'=>'','created_by'=>1]);
            $o=['absent'=>[],'from'=>[],'expected'=>0];foreach(array_unique(['%s','%s']) as $mo)foreach($c('payroll_month',$mo,%d) as $r)if($r['pay']){foreach($r['pay']['absence']['days'] as $d)$o['absent'][]=$d['date'];$o['expected']+=$r['pay']['stats']['expected_days'];if($r['pay']['prorated'])$o['from'][]=$r['pay']['prorated']['from'];}
            echo wp_json_encode($o);""" % (e, e, since, week[0][:7], week[4][:7], e)).splitlines()[-1])
    a, b, z = pay(m, F.isoformat()), pay(m, '2020-01-01'), pay(o, '2020-01-01')
    check('payroll, the salary from the first day: paid from it, one absence', a['absent'] == [week[4]] and F.isoformat() in a['from'] + ([F.isoformat()] if F.day == 1 else []) and a['expected'] == 2, a)
    check('payroll, the salary written from earlier: still no absence before the first day', b['absent'] == [week[4]] and b['expected'] == 2, b)
    check('payroll of someone else: as before', z['absent'] == week[:3] + [week[4]] and z['expected'] == 5, z)

    def office(e):
        return json.loads(php(CALL + """$q=['from'=>'%s','to'=>'%s','team'=>'','need'=>2,'weeks'=>4,'free'=>true];$r=$c('office_days_run',$q,[$emp(%d)],[]);
            echo wp_json_encode(['error'=>$r['error'],'people'=>array_map(function($x){return ['owes'=>$x['owes'],'came'=>$x['came'],'asked'=>$x['asked'],'debts'=>count($x['debts'])];},$r['people'])]);""" % (week[0], week[4], e)).splitlines()[-1])
    n, w = office(m), office(o)
    planned = n
    php("$wpdb->query(\"DELETE FROM {$p}ews_schedule WHERE employee_id=%d AND work_date<'%s'\");" % (m, F))
    check('office days: what is asked of them is of the days from the first one, planned before it or not', n['error'] == '' and len(n['people']) == 1 and n['people'][0]['owes'] == 0 and n['people'][0]['debts'] == 0 and office(m) == planned and w['people'][0]['owes'] == 1, (n, w, office(m)))

    # A trainee made official: here and planned all along, the hiring date written later, and no road. Every absence stays.
    php("$wpdb->update($p.'ews_employees',['created_at'=>'%s 10:00:00','hire_date'=>'%s'],['id'=>%d]);foreach(%s as $d)$wpdb->insert($p.'ews_schedule',['employee_id'=>%d,'work_date'=>$d,'status'=>'Office']);" % (week[0], F, o, json.dumps(week[:3]), m))
    kept = [x[1] for x in days(o)]
    check('a hiring date written later for someone who was here, and never on the road: their absences stay', kept == ['Absent'] * 3 + ['Present', 'Absent'] and pay(o, '2020-01-01')['absent'] == week[:3] + [week[4]], kept)
    # Before they were put on the road, nothing is taken away either.
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET created_at='%s 09:00:00' WHERE employee_id=%d\");" % (week[2], m))
    part = [x[1] for x in days(m)]
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET created_at='%s 09:00:00',status='done' WHERE employee_id=%d\");delete_option('ews_journey_made');" % (week[0], m))
    never = [x[1] for x in days(m)]
    php("update_option('ews_journey_made',1,true);update_option('ews_feature_journey',0,true);")
    after = [x[1] for x in days(m)]
    check('only the days since they were put on the road; a site that never turned it on: as before; road over and turned off: the numbers stay', part == ['Absent'] * 2 + [none, 'Present', 'Absent'] and never == ['Absent'] * 3 + ['Present', 'Absent'] and after == [none] * 3 + ['Present', 'Absent'], (part, never, after))


try:
    main()
finally:
    restore()
print('%d/%d passed' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
