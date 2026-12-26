"""Behaviour tests for the full month badge (3.31.219, docs/tasks/achievements-season.md).

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_achievements_month.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Fixed days of 2027; the day is set by a test-only
mu-plugin. Wipes Workforce One test data; never run against a real site.
"""
import atexit, json, os, re, subprocess, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, ids, php, q, results, wp, HERE  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-achievements'
PROFILE = '/app/?ews_view=profile'
OPTIONS = ['ews_working_days', 'ews_working_hours', 'ews_grace_period', 'ews_feature_achievements', 'ews_achievements_season', 'ews_achievements_season_from',
           'ews_achievements_progress', 'ews_achievements_beat_best', 'ews_achievements_art', 'ews_achievements_full_month', 'ews_achievements_full_month_from', 'ews_achievements_month_state', 'ews_achievements_month_late']
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
eid, uid = ids()['eid'], ids()['uid']
CLEAN = """foreach(['ews_time_logs','ews_schedule','ews_company_calendar','ews_schedule_swaps','ews_employee_achievements','ews_notifications'] as $t)$wpdb->query("DELETE FROM {$p}$t");
    $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'mon.%'"); $wpdb->query("DELETE FROM {$p}ews_achievements WHERE rule_type='manual' OR slug='month-full'");
    foreach(['wfo_test_achievements_today','wfo_test_month_hour','wfo_test_month_stop'] as $o)delete_option($o); wp_unschedule_hook('ews_achievements_month_tick'); $wpdb->update($p.'ews_employees',['attendance_enabled'=>1,'active'=>1],['id'=>EID]);""".replace('EID', str(eid))
KEEP = php("$o=[]; foreach(json_decode('%s') as $k)$o[$k]=get_option($k); echo wp_json_encode($o);" % json.dumps(OPTIONS)).splitlines()[-1]
php(CLEAN + "$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); copy('%s',$d.'/ews-e2e-achievements-month-mu.php');" % os.path.join(HERE, 'e2e_achievements_month_mu.php'))
atexit.register(lambda: php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-achievements-month-mu.php'); foreach(json_decode(%s,true) as $o=>$v)if($v===false)delete_option($o); else update_option($o,$v,$o==='ews_achievements_full_month'); " % json.dumps(KEEP) + CLEAN))
php("""foreach(['season','progress','beat_best','art','full_month','full_month_from','month_state','month_late'] as $k)delete_option('ews_achievements_'.$k); update_option('ews_feature_achievements',1,false);
    update_option('ews_working_days',[0,1,2,3,4,5,6],false); update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'17:00','end'=>'17:00'],false); update_option('ews_grace_period',10,false);""")
adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
CALL = """$m=new EWS_Manager_V31_1(); $c=function($n,...$a) use($m){$r=new ReflectionMethod($m,$n);$r->setAccessible(true);return $r->invoke($m,...$a);}; $e=%d;
    $day=function($d,$in='09:00:00',$out='17:00:00',$who=null,$st='Office') use($wpdb,$p,$e){ $who=$who?:$e; $wpdb->replace($p.'ews_schedule',['employee_id'=>$who,'work_date'=>$d,'status'=>$st,'updated_at'=>"$d 08:00:00"]); $wpdb->delete($p.'ews_time_logs',['employee_id'=>$who,'work_date'=>$d]);
        foreach(['sign_in'=>$in,'sign_out'=>$out] as $t=>$at)if($at)$wpdb->insert($p.'ews_time_logs',['employee_id'=>$who,'user_id'=>1,'work_date'=>$d,'event_type'=>$t,'event_at'=>"$d $at",'created_at'=>"$d $at"]); };
    $run=function($from,$n,$who=null) use($day){for($i=0;$i<$n;$i++)$day(gmdate('Y-m-d',strtotime("$from 12:00:00 UTC")+$i*86400),'09:00:00','17:00:00',$who);};
    $have=function($who=null) use($wpdb,$p,$e){ return $wpdb->get_col("SELECT CONCAT(a.period,' ',a.metric_value) FROM {$p}ews_employee_achievements a JOIN {$p}ews_achievements d ON d.id=a.achievement_id AND d.slug='month-full' WHERE a.employee_id=".($who?:$e)." ORDER BY a.period"); };
    $is=function($d){update_option('wfo_test_achievements_today',$d,false);}; $go=function(){(new EWS_Manager_V31_1())->achievement_month_tick();}; $tick=function($d) use($is,$go){$is($d);$go();};
    $wipe=function() use($wpdb,$p){foreach(['ews_time_logs','ews_schedule','ews_company_calendar','ews_employee_achievements','ews_notifications'] as $t)$wpdb->query("DELETE FROM {$p}$t"); delete_option('ews_achievements_month_state');delete_option('ews_achievements_month_late');};
    $on=function($from='2027-01'){update_option('ews_achievements_full_month',1,true);update_option('ews_achievements_full_month_from',$from,false);};
    $new=function($name,$more=[]) use($wpdb,$p){$wpdb->insert($p.'ews_employees',$more+['name'=>'Mon '.$name,'domain_name'=>'mon.'.$name,'email'=>"mon.$name@example.com",'active'=>1,'attendance_enabled'=>1,'created_at'=>'2027-01-01 08:00:00']);return (int)$wpdb->insert_id;};
""" % eid


def run(code):
    return json.loads(php(CALL + code).splitlines()[-1])


def html(s=emp, path=PROFILE):
    return s.req(path)[1]


def card(page):
    return re.findall(r'<div class="wfo-mon.*?</ul>', page, re.S)


def months(block, cls='is-full'):
    return re.findall(r'<li class="%s"[^>]*>([^<]+)</li>' % cls, block)


def save(**fields):
    form = [f for f in re.findall(r'<form.*?</form>', adm.req(PAGE)[1], re.S) if 'ews_achievements_settings_save' in f][0]
    adm.post('ews_achievements_settings_save', _wpnonce=re.search(r'name="_wpnonce" value="([^"]+)"', form).group(1), achievements_enabled=1, **fields)
    return form


STATE = "echo wp_json_encode([(int)get_option('ews_achievements_full_month'),get_option('ews_achievements_full_month_from'),wp_next_scheduled('ews_achievements_month_tick')!==false]);"

# Off: nothing at all.
r = run("update_option('ews_achievements_full_month_from','2027-01',false); $run('2027-01-01',31); $tick('2027-02-01'); $c('achievement_day_corrected',$e,'2027-01-20'); echo wp_json_encode([$have(),(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_achievements WHERE slug='month-full'\"),wp_next_scheduled('ews_achievements_month_tick'),get_option('ews_achievements_month_state')]);")
check('off: no badge, no definition, no job, nothing kept', r == [[], 0, False, False], r)
check('off: no card on My Profile', not card(html()))

# The switch.
php("update_option('wfo_test_achievements_today','2026-12-25',false);")
form = save()
check('the switch is on the Achievements page, off, with its first month', 'name="achievements_full_month"' in form and not re.search(r'name="achievements_full_month"[^>]*checked', form) and 'First month: January 2027.' in form)
check('a form that does not show it leaves it alone', json.loads(php(STATE))[0] == 0)
save(full_month_shown=1, achievements_full_month=1)
r = json.loads(php(STATE))
check('turned on in December 2026: from January 2027, with its job', r == [1, '2027-01', True], r)
save(full_month_shown=1)
r = json.loads(php(STATE))
check('turned off: the job goes', r[0] == 0 and r[2] is False, r)
for d, want in (('2027-02-10', '2027-01'), ('2027-02-11', '2027-02')):
    php("update_option('wfo_test_achievements_today','%s',false);" % d)
    save(full_month_shown=1, achievements_full_month=1)
    r = json.loads(php(STATE))
    save(full_month_shown=1)
    check('turned on on %s: from %s' % (d, want), r[1] == want, r)

# A clean month.
r = run("$wipe(); $on(); $run('2027-01-01',31); $tick('2027-01-31'); $a=$have(); $tick('2027-02-01'); $b=$have(); $q=$wpdb->num_queries; $go(); $q=$wpdb->num_queries-$q; $tick('2027-02-02'); echo wp_json_encode([$a,$b,$q,$have(),$wpdb->get_results(\"SELECT title,message FROM {$p}ews_notifications WHERE user_id=%d AND type='achievement'\"),$wpdb->get_var(\"SELECT details FROM {$p}ews_audit_log WHERE action='achievement_earned' ORDER BY id DESC LIMIT 1\")]);" % uid)
check('a clean January: nothing in January, the badge on 1 February, once', r[0] == [] and r[1] == ['2027-01 31'] and r[3] == ['2027-01 31'], r)
check('...the second run of a day reads next to nothing', r[2] <= 8, r[2])
check('...one notice, with the month and the days', r[4] == [{'title': '🎉 A full January!', 'message': '31 days in January, never late and never absent.'}], r[4])
check('...and the audit names the month', str(r[5]).endswith('(month-full) 2027-01'), r[5])
r = run("$day('2027-01-12',null,null); $c('achievement_day_corrected',$e,'2027-01-12'); $tick('2027-02-03'); $o=[$have()]; $run('2027-02-01',28); $tick('2027-03-01'); $o[]=$have(); update_option('ews_achievements_season',1,false); update_option('ews_achievements_season_from',2027,false); $run('2027-03-01',31); $tick('2027-04-01'); $o[]=$have(); echo wp_json_encode($o);")
check('a badge given stays when a day is removed afterwards', r[0] == ['2027-01 31'], r)
check('February and March after January, season off and on', r[1] == ['2027-01 31', '2027-02 28'] and r[2] == ['2027-01 31', '2027-02 28', '2027-03 31'], r)

# What loses a month and what does not. One person a case.
r = run("""$wipe(); $o=[]; $p2=[];
    $case=function($name,$break,$n=20) use(&$p2,$new,$run,$day,$wpdb,$p){$id=$new($name);$p2[$name]=$id;$run('2027-01-03',$n,$id);$break($id);};
    $case('clean',function($id){}); $case('nine',function($id){},9); $case('ten',function($id){},11);
    $case('late',function($id) use($day){$day('2027-01-05','09:30:00','17:00:00',$id);}); $case('grace',function($id) use($day){$day('2027-01-05','09:08:00','17:00:00',$id);});
    $case('absent',function($id) use($day){$day('2027-01-05',null,null,$id,'Absent');}); $case('noin',function($id) use($day){$day('2027-01-05',null,null,$id);}); $case('noout',function($id) use($day){$day('2027-01-05','09:00:00',null,$id);});
    $case('vacation',function($id) use($day){$day('2027-01-05',null,null,$id,'Vacation');}); $case('early',function($id) use($day){$day('2027-01-05','09:00:00','13:00:00',$id);}); $case('wfh',function($id) use($day){$day('2027-01-05','09:00:00','17:00:00',$id,'WFH');});
    $case('holiday',function($id) use($wpdb,$p){$wpdb->delete($p.'ews_time_logs',['employee_id'=>$id,'work_date'=>'2027-01-07']);}); $wpdb->insert($p.'ews_company_calendar',['event_date'=>'2027-01-07','title'=>'Christmas','created_at'=>'2027-01-01 08:00:00']);
    $case('archived',function($id) use($wpdb,$p){$wpdb->update($p.'ews_employees',['active'=>0],['id'=>$id]);}); $case('off',function($id) use($wpdb,$p){$wpdb->update($p.'ews_employees',['attendance_enabled'=>0],['id'=>$id]);});
    $tick('2027-02-01'); foreach($p2 as $n=>$id)if($have($id))$o[$n]=$have($id)[0]; echo wp_json_encode([$o,$wpdb->last_error,count($c('company_leave_dates','2027-01-01','2027-01-31'))]);""")
check('late, absent, no Sign In, no Sign Out, nine days, archived, attendance off: nothing; a leave, a holiday, leaving early, the grace, WFH: the badge',
      r[0] == {'clean': '2027-01 19', 'ten': '2027-01 10', 'grace': '2027-01 19', 'vacation': '2027-01 18', 'early': '2027-01 19', 'wfh': '2027-01 19', 'holiday': '2027-01 19'}, r)

# Corrected in time, at the last moment, too late; a leave approved late.
FIX = "$day('2027-01-20'); $c('achievement_day_corrected',$e,'2027-01-20');"
for d, want in (('2027-02-09', ['2027-01 31']), ('2027-02-10', ['2027-01 31']), ('2027-02-11', [])):
    r = run("$wipe(); $run('2027-01-01',31); $day('2027-01-20','09:00:00',null); $tick('2027-02-01'); $a=$have(); $tick('2027-02-10'); $is('%s'); %s echo wp_json_encode([$a,$have(),count($wpdb->get_col(\"SELECT id FROM {$p}ews_notifications WHERE title LIKE '%%full January%%'\"))]);" % (d, FIX))
    check('a missing Sign Out corrected on %s: %s' % (d, 'the badge at once' if want else 'too late'), r == [[], want, len(want)], r)
r = run("$tick('2027-02-12'); echo wp_json_encode($have());")
check('...and the job does not give it afterwards', r == [], r)
r = run("$wipe(); $run('2027-01-01',31); $day('2027-01-20',null,null); $tick('2027-02-03'); $a=$have(); $wpdb->update($p.'ews_schedule',['status'=>'Vacation'],['employee_id'=>$e,'work_date'=>'2027-01-20']); $tick('2027-02-04'); echo wp_json_encode([$a,$have()]);")
check('a leave approved afterwards: the next day\'s run gives it', r == [[], ['2027-01 30']], r)
LATE = "$wpdb->query(\"DELETE FROM {$p}ews_audit_log WHERE action='achievement_month_left_out'\"); $wipe(); $run('2027-01-01',31); $day('2027-01-20',null,null); $tick('2027-02-10'); $a=$have(); $wpdb->update($p.'ews_schedule',['status'=>'Vacation','updated_at'=>'%s'],['employee_id'=>$e,'work_date'=>'2027-01-20']); $go(); $b=$have(); $tick('2027-02-11'); echo wp_json_encode([$a,$b,$have(),(int)get_option('ews_achievements_month_state')['done'],(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_audit_log WHERE action='achievement_month_left_out' AND details LIKE '2027-01: 1 full now%% employees $e%%'\")]);"
r = run(LATE % '2027-02-10 23:30:00')
check('a leave approved on the 10th at 23:30, after the last run of the day: the closing run gives it', r == [[], [], ['2027-01 30'], 1, 0], r)
r = run(LATE % '2027-02-11 00:00:00')
check('...approved a moment after the 10th: too late, though the closing run has not been', r == [[], [], [], 1, 1], r)
r = run("$wipe(); $run('2027-01-01',31); $day('2027-01-20','09:00:00',null); $tick('2027-02-05'); $is('2027-02-10'); $wpdb->insert($p.'ews_time_logs',['employee_id'=>$e,'user_id'=>1,'work_date'=>'2027-01-20','event_type'=>'sign_out','event_at'=>'2027-01-20 17:00:00','created_at'=>'2027-02-10 23:50:00']); $tick('2027-02-11'); echo wp_json_encode($have());")
check('a Sign Out saved late on the 10th counts in the closing run', r == ['2027-01 31'], r)
r = run("$wipe(); $run('2027-01-01',31); $day('2027-01-20','09:00:00',null); $tick('2027-02-10'); $is('2027-02-11'); $day('2027-01-20'); $c('achievement_day_corrected',$e,'2027-01-20'); $l=get_option('ews_achievements_month_late'); $go(); $a=$have(); $k=get_option('ews_achievements_month_late'); $c('achievement_day_corrected',$e,'2027-01-20'); $tick('2027-02-12'); echo wp_json_encode([$l,$a,$k,get_option('ews_achievements_month_late'),$have()]);")
check('a record saved on the 11th before the closing run is not counted by it, and nothing is kept after it', r == [{'month': '2027-01', 'ids': [eid]}, [], False, False, []], r)
r = run("""$wipe(); $run('2027-01-01',31); $wpdb->delete($p.'ews_time_logs',['employee_id'=>$e,'work_date'=>'2027-01-07']); $o=[]; foreach(['2027-02-10 23:00:00','2027-02-11 08:00:00'] as $at){ $wpdb->query("DELETE FROM {$p}ews_company_calendar"); $wpdb->insert($p.'ews_company_calendar',['event_date'=>'2027-01-07','title'=>'x','created_at'=>$at]); $wpdb->query("DELETE FROM {$p}ews_employee_achievements"); delete_option('ews_achievements_month_state'); $tick('2027-02-11'); $o[]=$have(); } echo wp_json_encode($o);""")
check('a holiday added on the 10th counts, one added on the 11th does not', r == [['2027-01 30'], []], r)

form = next((x for x in re.findall(r'<form.*?</form>', adm.req('/wp-admin/admin.php?page=ews31-schedule-config')[1], re.S) if 'ews31_general_leave_save' in x), '')
zone = php("$z=[get_option('timezone_string'),get_option('gmt_offset')]; update_option('timezone_string',''); update_option('gmt_offset',5); $wpdb->query(\"DELETE FROM {$p}ews_company_calendar\"); echo wp_json_encode($z);").splitlines()[-1]
adm.post('ews31_general_leave_save', _wpnonce=re.search(r'name="_wpnonce" value="([^"]+)"', form).group(1), event_date='2027-01-07', title='By hand')
r = run("$o=abs(strtotime((string)$wpdb->get_var(\"SELECT created_at FROM {$p}ews_company_calendar WHERE title='By hand'\"))-strtotime(current_time('mysql'))); $z=json_decode('%s'); update_option('gmt_offset',$z[1]); update_option('timezone_string',$z[0]); echo wp_json_encode($o);" % zone)
check('...and a holiday is saved with the site\'s time, not the database\'s', r < 120, r)

# A shift set after the month closed: for the month itself, or only from now on.
r = run("""$o=[]; foreach([[['2000-01-01',null,'2027-02-11 08:00:00']],[['2000-01-01','2027-01-14','2027-02-11 08:00:00'],['2027-01-15',null,'2027-02-11 08:00:00']],[['2000-01-01','2027-01-14','2027-01-14 08:00:00'],['2027-01-15',null,'2027-01-14 08:00:00']]] as $h){
    $wipe(); $run('2027-01-01',31); $wpdb->query("DELETE FROM {$p}ews_employee_shift_periods"); foreach($h as $x)$wpdb->insert($p.'ews_employee_shift_periods',['employee_id'=>$e,'shift_id'=>0,'from_date'=>$x[0],'to_date'=>$x[1],'reason'=>'','created_by'=>1,'created_at'=>$x[2]]);
    $k=new ReflectionProperty($m,'ews_shift_periods_cache'); $k->setAccessible(true); $k->setValue(null,[]); $tick('2027-02-11'); $o[]=count($have()); } $wpdb->query("DELETE FROM {$p}ews_employee_shift_periods"); echo wp_json_encode($o);""")
check('a shift set after the month closed leaves the month alone only when it is not about it', r == [1, 0, 1], r)

# A badge that cannot be saved.
r = run("""$wipe(); $f=$new('fails'); $run('2027-01-01',31); $run('2027-01-01',31,$f); $no=function($sql) use($p,$f){return strpos($sql,"INSERT INTO `{$p}ews_employee_achievements`")===0 && strpos($sql,"($f,")!==false?'INSERT INTO nowhere_at_all VALUES (1)':$sql;};
    $s=function(){$x=get_option('ews_achievements_month_state');return [$x['day'],$x['done'],$x['tries']];}; $wpdb->suppress_errors(true); add_filter('query',$no); $tick('2027-02-10'); $o=[count($have()),count($have($f)),$s()]; $go(); $o[]=$s(); $x=get_option('ews_achievements_month_state'); $x['tries']=24; update_option('ews_achievements_month_state',$x,false); $tick('2027-02-11'); $o[]=$s(); $o[]=count($have($f)); remove_filter('query',$no); $wpdb->suppress_errors(false);
    $go(); $o[]=count($have($f)); $o[]=$s(); $q=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_employee_achievements"); $go(); $o[]=$q===(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_employee_achievements"); echo wp_json_encode($o);""")
check('a badge that could not be saved in the last run of the 10th: tried again every hour, and given once it can be, once',
      r == [1, 0, ['2027-02-10', True, 1], ['2027-02-10', True, 2], ['2027-02-11', True, 1], 0, 1, ['2027-02-11', True, 0], True], r)
r = run("$wipe(); $run('2027-01-01',31); $day('2027-01-20','09:00:00',null); $wpdb->update($p.'ews_employees',['active'=>0],['id'=>$e]); $is('2027-02-05'); %s $a=$have(); $wpdb->update($p.'ews_employees',['active'=>1],['id'=>$e]); echo wp_json_encode([$a]);" % FIX)
check('a correction of someone archived gives nothing', r == [[]], r)

# The night shift of the last day, by the real clock: its month waits.
r = run("$z=[get_option('timezone_string'),get_option('gmt_offset')]; update_option('timezone_string',''); update_option('gmt_offset',12-(int)gmdate('G')); $h=(int)current_time('G'); $wipe(); $w=get_option('ews_shifts'); $f=function($n){return sprintf('%02d:00',$n);}; update_option('ews_shifts',[['id'=>77,'name'=>'Night','start'=>$f($h+2),'end'=>$f($h+1),'grace'=>10,'overnight'=>1,'active'=>1]],false); $wpdb->update($p.'ews_employees',['default_shift_id'=>77],['id'=>$e]); $y=gmdate('Y-m-d',strtotime(current_time('Y-m-d').' 12:00:00 UTC')-86400); $first=gmdate('Y-m-d',strtotime(\"$y 12:00:00 UTC\")-14*86400); for($i=0;$i<14;$i++){$x=gmdate('Y-m-d',strtotime(\"$first 12:00:00 UTC\")+$i*86400);$day($x,$f($h+2).':00','23:30:00');} $day($y,$f($h+2).':00',null); $o=[$c('attendance_day',$e)===$y]; $due=['month'=>'2027-01','first'=>$first,'last'=>$y,'open'=>true]; $st=$c('achievement_days_read',[$e],$first,$y); $j=\\WorkforceOne\\Achievements\\MonthRules::judge($first,$y,range(0,6),$c('achievement_day_state',$e,$st[0][$e],$st[1][$e],[],false,function(){}),function() use($c,$e,$y){return $c('attendance_day',$e)===$y;}); $c('achievement_month_people',[$e],$due); $o[]=$j; $o[]=$have(); $wpdb->insert($p.'ews_time_logs',['employee_id'=>$e,'user_id'=>1,'work_date'=>$y,'event_type'=>'sign_out','event_at'=>current_time('mysql'),'created_at'=>current_time('mysql')]); $c('achievement_month_people',[$e],$due); $o[]=$have(); if($w===false)delete_option('ews_shifts'); else update_option('ews_shifts',$w,false); $wpdb->update($p.'ews_employees',['default_shift_id'=>0],['id'=>$e]); update_option('gmt_offset',$z[1]); update_option('timezone_string',$z[0]); echo wp_json_encode($o);")
check('a night shift of the last day still running: the month waits, and is given once it is closed', r[0] and r[1] == {'result': 'wait', 'worked': 14} and r[2] == [] and r[3] == ['2027-01 15'], r)

# The jobs stood still; the hour; the first month.
r = run("$wipe(); $run('2027-01-01',31); $tick('2027-02-15'); $a=$have(); echo wp_json_encode([$a]);")
check('jobs that stood still until the 15th: given then', r == [['2027-01 31']], r)
r = run("$wipe(); $run('2027-01-01',31); update_option('wfo_test_month_hour',24,false); $tick('2027-02-01'); $a=$have(); $s=get_option('ews_achievements_month_state'); delete_option('wfo_test_month_hour'); $go(); echo wp_json_encode([$a,$s,$have()]);")
check('before its hour the job waits, without closing the day', r == [[], False, ['2027-01 31']], r)
r = run("$wipe(); $on('2027-02'); $run('2027-01-01',31); $tick('2027-02-11'); $a=$have(); $on(); echo wp_json_encode($a);")
check('a month before the first one is not given', r == [], r)

# Many people: stopped in the middle, failed reads, two at once.
r = run("""$wipe(); $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'mon.%'"); $all=[]; for($i=0;$i<150;$i++)$all[]=$new('m'.$i);
    $rows=[];$logs=[]; foreach($all as $id)for($d=4;$d<16;$d++){$x=sprintf('2027-01-%02d',$d);$rows[]="($id,'$x','Office','$x 08:00:00')";$logs[]="($id,1,'$x','sign_in','$x 09:00:00','$x 09:00:00'),($id,1,'$x','sign_out','$x 17:00:00','$x 17:00:00')";}
    foreach(array_chunk($rows,400) as $g)$wpdb->query("INSERT INTO {$p}ews_schedule (employee_id,work_date,status,updated_at) VALUES ".implode(',',$g)); foreach(array_chunk($logs,400) as $g)$wpdb->query("INSERT INTO {$p}ews_time_logs (employee_id,user_id,work_date,event_type,event_at,created_at) VALUES ".implode(',',$g));
    $n=function() use($wpdb,$p){return (int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_employee_achievements WHERE period='2027-01'");};
    $break=function($sql){return strpos($sql,'ews_schedule WHERE employee_id IN')!==false?'SELECT broken FROM nowhere_at_all':$sql;}; $wpdb->suppress_errors(true); add_filter('query',$break); $tick('2027-02-01'); $a=[$n(),get_option('ews_achievements_month_state')]; remove_filter('query',$break); $wpdb->suppress_errors(false);
    $people=function($sql){return strpos($sql,'SELECT id FROM')===0 && strpos($sql,'attendance_enabled')!==false?'SELECT broken FROM nowhere_at_all':$sql;}; $shift=function($sql){return strpos($sql,'SELECT id,default_shift_id')===0?'SELECT broken FROM nowhere_at_all':$sql;}; $history=function($sql){return strpos($sql,'ews_employee_shift_periods WHERE')!==false?'SELECT broken FROM nowhere_at_all':$sql;};
    foreach([$people,$shift,$history] as $f){$wpdb->suppress_errors(true); add_filter('query',$f); $go(); $a[]=$n(); $a[]=get_option('ews_achievements_month_state'); remove_filter('query',$f); $wpdb->suppress_errors(false);}
    $go(); $b=[$n(),get_option('ews_achievements_month_state')['done']];
    $wpdb->query("DELETE FROM {$p}ews_employee_achievements"); update_option('ews_achievements_month_state',['month'=>'2027-01','day'=>'2027-02-02','after'=>$all[99],'done'=>false],false); $tick('2027-02-02'); $x=$n(); $tick('2027-02-03'); echo wp_json_encode([$a,$b,$x,$n()]);""")
check('days that cannot be read: nobody is passed over (the plan, the people, the shifts)', r[0] == [0, False] * 4, r)
check('...and the next run gives all of them', r[1] == [150, True], r)
check('a run that was stopped goes on from where it was; the next day looks at everybody', r[2] == 50 and r[3] == 150, r)
run("$wpdb->query(\"DELETE FROM {$p}ews_employee_achievements\"); $wpdb->query(\"DELETE FROM {$p}ews_notifications\"); delete_option('ews_achievements_month_state'); echo 1;")
r = run("update_option('wfo_test_month_stop',1,false); $tick('2027-02-01'); $s=get_option('ews_achievements_month_state'); $n=(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_employee_achievements\"); $w=wp_next_scheduled('ews_achievements_month_tick',['more']); wp_unschedule_hook('ews_achievements_month_tick'); $go(); echo wp_json_encode([$s['done'],$n,$w!==false,(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_employee_achievements\"),get_option('ews_achievements_month_state')['done']]);")
check('a run out of time leaves the rest to an event right after it', r[0] is False and 0 < r[1] < 150 and r[2] and r[3:] == [150, True], r)
r = run("""delete_option('wfo_test_month_stop'); $wpdb->query("DELETE FROM {$p}ews_employee_achievements"); $wpdb->query("DELETE FROM {$p}ews_notifications"); delete_option('ews_achievements_month_state');
    $w2=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST); $w2->get_var("SELECT GET_LOCK('wfo_".substr(md5(DB_NAME.'|'.$wpdb->prefix),0,12)."_achievements_month',0)"); $go(); $a=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_employee_achievements"); $w2->close(); echo wp_json_encode([$a,get_option('ews_achievements_month_state')]);""")
check('while another run works, this one does nothing', r == [0, False], r)
r = run("$x=new ReflectionMethod($m,'health_cron_hooks'); $x->setAccessible(true); $o=[in_array('ews_achievements_month_tick',$x->invoke($m),true)]; update_option('ews_achievements_full_month',0,true); $o[]=in_array('ews_achievements_month_tick',$x->invoke($m),true); update_option('ews_achievements_full_month',1,true); echo wp_json_encode($o);")
check('System health follows the job only while it is on', r == [True, False], r)
two = [subprocess.Popen(os.environ['WP_CLI'].split() + ['eval', "do_action('ews_achievements_month_tick');"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL) for _ in range(2)]
[t.wait() for t in two]
r = run("echo wp_json_encode([(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_employee_achievements\"),(int)$wpdb->get_var(\"SELECT COUNT(DISTINCT employee_id) FROM {$p}ews_employee_achievements\")]);")
check('two runs at once: one badge each', r == [150, 150], r)

# My Profile, a colleague's, wp-admin.
SEED = """$wipe(); $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'mon.%%'"); $def=$c('achievement_month_definition'); $sw=(int)$wpdb->get_var("SELECT id FROM {$p}ews_achievements WHERE slug='swap-1'");
    $y=current_time('Y'); foreach(['01','03'] as $mo)$wpdb->insert($p.'ews_employee_achievements',['employee_id'=>$e,'achievement_id'=>$def->id,'earned_at'=>"$y-$mo-28 10:00:00",'metric_value'=>20,'period'=>"$y-$mo"]); $wpdb->insert($p.'ews_employee_achievements',['employee_id'=>$e,'achievement_id'=>$sw,'earned_at'=>"$y-01-28 10:00:00",'metric_value'=>1,'period'=>$y]);
    $on('2026-01'); update_option('ews_achievements_season',%d,false); update_option('ews_achievements_season_from',(int)$y,false); update_user_meta(%d,'locale','en_US'); echo wp_json_encode((int)$y);"""
for season in (0, 1):
    year = run(SEED % (season, uid))
    page = html()
    cards = card(page)
    name = 'season on' if season else 'season off'
    check('%s: one card, twelve months, two of them full; the other badge in the list' % name, len(cards) == 1 and months(cards[0]) == ['Jan', 'Mar'] and cards[0].count('<li') == 12 and '>2</strong>' in cards[0] and 'ews-achievement-name">Full month%s<' % ('' if season else ' · %d' % year) in cards[0]
          and page.count('class="ews-achievement-card"') == 1 and 'Team Player' in page and '3 earned' in page, cards)
    page = html(adm, '/app/?ews_view=employee&employee_id=%d' % eid)
    cards = card(page)
    check('...a colleague sees the full ones only', len(cards) == 1 and months(cards[0]) == ['Jan', 'Mar'] and cards[0].count('<li') == 2 and '3 earned' in page, cards)
page = adm.req('/wp-admin/admin.php?page=ews31-employee-profile&employee_id=%d' % eid)[1]
check('wp-admin names the month of each', 'Full month: January %d' % year in page and 'Full month: March %d' % year in page)
page = adm.req(PAGE)[1]
check('the admin page counts each month', re.search(r'Earned achievements</div><div class="v">3<', page) is not None, re.findall(r'Earned achievements.{0,40}', page))
check('...and does not list it among the thresholds', 'Full month' not in page.split('Automatic Achievements', 1)[-1])
php("update_option('ews_achievements_art',1,false);")
cards = card(html())
check('the drawn badge', 'is-art' in cards[0] and 'wfo-bdg' in cards[0] and '📅' not in cards[0], cards)
r = run("$wpdb->query(\"DELETE FROM {$p}ews_employee_achievements\"); echo 1;")
page = html()
check('none yet: the empty card, and no other message', len(card(page)) == 1 and 'Your first full month will appear here' in page and months(card(page)[0]) == [] and 'wfo-profile-empty">A new season' not in page)
r = run("$def=$c('achievement_month_definition'); $y=(int)current_time('Y')-1; $wpdb->insert($p.'ews_employee_achievements',['employee_id'=>$e,'achievement_id'=>$def->id,'earned_at'=>\"$y-03-28 10:00:00\",'metric_value'=>20,'period'=>\"$y-02\"]); echo 1;")
page = html()
check('...none yet this year, one of the year before: said so', 'Your full months of %d will appear here' % year in page and 'Your first full month' not in page and len(card(page)) == 2)
run("$wpdb->query(\"DELETE FROM {$p}ews_employee_achievements\"); echo 1;")
check('...not on a colleague\'s profile', not card(html(adm, '/app/?ews_view=employee&employee_id=%d' % eid)))
php("update_option('ews_achievements_full_month',0,true);")
check('turned off without a badge: no card', not card(html()))
r = run(SEED % (1, uid))
php("update_option('ews_achievements_full_month',0,true);")
check('turned off with badges: they stay', len(card(html())) == 1)

# Its notice in Arabic (WordPress switches only to a language it has a file for), and the job when the feature is off.
AR = php("$f=WP_LANG_DIR.'/ar.mo'; if(is_file($f))echo 'there'; else{wp_mkdir_p(WP_LANG_DIR); file_put_contents($f,pack('V7',0x950412de,0,0,28,28,0,28)); echo 'made';}").splitlines()[-1]
r = run("$wipe(); $on(); update_user_meta(%d,'locale','ar'); $run('2027-01-01',12); $tick('2027-02-01'); $x=$wpdb->get_row(\"SELECT title,message FROM {$p}ews_notifications WHERE title LIKE '🎉%%' ORDER BY id DESC\"); delete_user_meta(%d,'locale'); wp_schedule_event(time()+999,'hourly','ews_achievements_month_tick'); update_option('ews_feature_achievements',0,false); $go(); $s=wp_next_scheduled('ews_achievements_month_tick'); update_option('ews_feature_achievements',1,false); echo wp_json_encode([$x,$s]);" % (uid, uid))
if AR == 'made':
    php("unlink(WP_LANG_DIR.'/ar.mo');")
check('the notice in the person\'s language', 'كامل!' in r[0]['title'] and 'حضرت 12' in r[0]['message'], r)
check('Achievements off: the job removes itself', r[1] is False, r)

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
