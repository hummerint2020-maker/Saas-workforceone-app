"""Behaviour tests for the wp-admin "Achievements" page: feature switch, manual grants and removing
an award from the employee profile.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_achievements.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site.
"""
import json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, ids, php, q, results, wp, HERE  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-achievements'


def seed():
    wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
    php("""
        $wpdb->query("DELETE FROM {$p}ews_employee_achievements"); $wpdb->query("DELETE FROM {$p}ews_achievements WHERE rule_type='manual'");
        $wpdb->query("DELETE FROM {$p}ews_notifications"); $wpdb->query("DELETE FROM {$p}ews_audit_log");
        update_option('ews_feature_achievements',0,false);
    """)


def form_nonce(sess, url, action):
    st, page, _ = sess.req(url)
    for form in re.findall(r'<form.*?</form>', page, re.S):
        if 'value="%s"' % action in form:
            m = re.search(r'name="_wpnonce" value="([^"]+)"', form)
            if m:
                return m.group(1), page
    return None, page


def awards():
    return q("SELECT a.id,d.name,d.icon,d.badge_style,d.description,d.active,d.id def_id FROM {p}ews_employee_achievements a JOIN {p}ews_achievements d ON d.id=a.achievement_id WHERE a.employee_id=%d" % ids()['eid'])


seed()
eid = ids()['eid']
adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
st, page, _ = adm.req(PAGE)
check('Achievements page opens for the administrator', st == 200 and 'Achievements Feature' in page, st)
st, page, _ = emp.req(PAGE)
check('employee cannot open the page', 'Achievements Feature' not in page, st)

n_set, page = form_nonce(adm, PAGE, 'ews_achievements_settings_save')
check('while disabled, the grant form is hidden', 'ews_achievement_manual_grant' not in page)
_, qs, _ = adm.post('ews_achievements_settings_save', _wpnonce=n_set, achievements_enabled=1)
st, page, _ = adm.req(PAGE + '&achievement_notice=' + qs.get('achievement_notice', 'none'))
check('the feature can be enabled', php("echo get_option('ews_feature_achievements')?'1':'0';") == '1' and 'Achievement settings saved.' in page, qs)

n_grant, page = form_nonce(adm, PAGE, 'ews_achievement_manual_grant')
check('the grant form is shown', bool(n_grant))
check('the icon picker labels the icons as icons', 'Badge Icon' in page)


def grant(**over):
    data = dict(_wpnonce=n_grant, employee_id=eid, achievement_name="Ahmed's Helper", achievement_description='Covered a shift', achievement_icon='🤝', badge_style='star')
    data.update(over)
    return adm.post('ews_achievement_manual_grant', **data)[1]


qs = grant()
rows = awards()
check('an achievement is granted', len(rows) == 1 and rows[0]['name'] == "Ahmed's Helper" and rows[0]['icon'] == '🤝' and rows[0]['badge_style'] == 'star' and qs.get('achievement_notice') == 'granted', (qs, rows))
check('...the employee is notified', int(q("SELECT COUNT(*) c FROM {p}ews_notifications WHERE user_id=%d AND entity='achievement'" % ids()['uid'])[0]['c']) == 1)
st, page, _ = adm.req(PAGE)
auto = page.split('Automatic Achievements', 1)[-1]
check('manual achievements are not listed as automatic ones', "Ahmed&#039;s Helper" not in auto and "Ahmed's Helper" not in auto)
qs = grant(achievement_name='Other', achievement_icon='<script>', badge_style='hexagon', achievement_description='')
r = [x for x in awards() if x['name'] == 'Other']
check('an unknown icon or shape falls back to the defaults, and an empty description gets the default text', r and r[0]['icon'] == '🏅' and r[0]['badge_style'] == 'circle' and r[0]['description'], r)
qs = grant(achievement_name='  ')
check('a name is required', qs.get('achievement_error') == 'required' and len(awards()) == 2, qs)
qs = grant(employee_id=999999)
check('an unknown employee is refused', qs.get('achievement_error') == 'employee', qs)
st, page, _ = adm.req(PAGE + '&achievement_error=employee')
check('errors are explained on the page', 'notice-error' in page and 'Employee not found' in page)
emp.post('ews_achievement_manual_grant', _wpnonce=n_grant, employee_id=eid, achievement_name='Self')
check('employee cannot grant achievements', len(awards()) == 2)

# Remove an award from the employee profile.
st, page, _ = adm.req('/wp-admin/admin.php?page=ews31-employee-profile&employee_id=%d' % eid)
award = [x for x in awards() if x['name'] == "Ahmed's Helper"][0]
m = re.search(r'href="([^"]*action=ews_achievement_award_delete[^"]*award_id=%s[^"]*)"' % award['id'], page)
url = m.group(1).replace('&amp;', '&').replace('&#038;', '&') if m else '/none'
st, body, h = adm.req(url[url.index('/wp-admin'):] if '/wp-admin' in url else url)
loc = h.get('Location', '')
check('an award can be removed from the profile', not [x for x in awards() if x['name'] == "Ahmed's Helper"], (st, url))
check('...the definition of a removed manual achievement is retired', q("SELECT active FROM {p}ews_achievements WHERE id=%d" % int(award['def_id']))[0]['active'] == '0')
st, page, _ = adm.req(loc[loc.index('/wp-admin'):] if '/wp-admin' in loc else '/none')
check('...and the profile confirms it', 'Achievement removed' in page, loc)
check('...it is audited', int(q("SELECT COUNT(*) c FROM {p}ews_audit_log WHERE action='achievement_award_deleted'")[0]['c']) == 1)


# ---------------------------------------------------------------- the yearly season and the corrected streak (3.31.216, docs/tasks/achievements-season.md)
CALL = """$m=new EWS_Manager_V31_1(); $c=function($n,...$a) use($m){$r=new ReflectionMethod($m,$n);$r->setAccessible(true);return $r->invoke($m,...$a);}; $e=%d; $e2=%d;
    $day=function($d,$st='Office',$in='09:00:00',$out='17:00:00',$who=null) use($wpdb,$p,$e){ $who=$who?:$e; $wpdb->replace($p.'ews_schedule',['employee_id'=>$who,'work_date'=>$d,'status'=>$st]);
        if($in)$wpdb->insert($p.'ews_time_logs',['employee_id'=>$who,'user_id'=>1,'work_date'=>$d,'event_type'=>'sign_in','event_at'=>"$d $in",'created_at'=>"$d $in"]);
        if($out)$wpdb->insert($p.'ews_time_logs',['employee_id'=>$who,'user_id'=>1,'work_date'=>$d,'event_type'=>'sign_out','event_at'=>"$d $out",'created_at'=>"$d $out"]); };
    $add=function($d,$n){return gmdate('Y-m-d',strtotime("$d 12:00:00 UTC")+$n*86400);};
    $have=function() use($wpdb,$p,$e){ return $wpdb->get_col("SELECT CONCAT(d.slug,' ',a.period) FROM {$p}ews_employee_achievements a JOIN {$p}ews_achievements d ON d.id=a.achievement_id WHERE a.employee_id=$e AND d.rule_type<>'manual' ORDER BY a.id"); };
"""
other = int(php("$id=(int)$wpdb->get_var(\"SELECT id FROM {$p}ews_employees WHERE domain_name='ach.other'\"); if(!$id){$wpdb->insert($p.'ews_employees',['name'=>'Ach Other','domain_name'=>'ach.other','active'=>1]);$id=(int)$wpdb->insert_id;} echo $id;").splitlines()[-1])


def run(code):
    return json.loads(php(CALL % (eid, other) + code).splitlines()[-1])


CLEAN = """$wpdb->query("DELETE FROM {$p}ews_time_logs"); $wpdb->query("DELETE FROM {$p}ews_schedule"); $wpdb->query("DELETE FROM {$p}ews_company_calendar"); $wpdb->query("DELETE FROM {$p}ews_schedule_swaps");
    $wpdb->query("DELETE a FROM {$p}ews_employee_achievements a JOIN {$p}ews_achievements d ON d.id=a.achievement_id WHERE d.rule_type<>'manual'"); $wpdb->query("DELETE FROM {$p}ews_notifications");
    delete_transient('ews_swap_milestone_check_'.$e); """
KEEP = php("echo wp_json_encode([get_option('ews_working_days'),get_option('ews_working_hours'),get_option('ews_grace_period')]);").splitlines()[-1]
php("update_option('ews_working_days',[0,1,2,3,4,5,6],false); update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'17:00','end'=>'17:00'],false); update_option('ews_grace_period',10,false); $wpdb->query(\"UPDATE {$p}ews_employees SET default_shift_id=0\"); $wpdb->query(\"DELETE FROM {$p}ews_employee_shift_periods\");")
STREAK = "$s=function($through,$who=null) use($c,$e){ $who=$who?:$e; return $c('achievement_streaks',[$who],$through,$c('achievement_definitions','attendance'))[$who]; };"
r = run(CLEAN + STREAK + """
    for($i=0;$i<12;$i++)$day($add('2027-03-01',$i)); $o=['plain'=>$s('2027-03-12')];
    $set=function($d,$st,$in=null,$out=null) use($wpdb,$p,$e,$day){ $wpdb->delete($p.'ews_time_logs',['employee_id'=>$e,'work_date'=>$d]); $day($d,$st,$in,$out); };
    $set('2027-03-08','Vacation'); $o['leave']=$s('2027-03-12'); $set('2027-03-08','Business Trip'); $o['trip']=$s('2027-03-12'); $set('2027-03-08','Training Course'); $o['course']=$s('2027-03-12');
    $set('2027-03-08','Absent'); $o['absent']=$s('2027-03-12'); $set('2027-03-08','Office','09:10:00','17:00:00'); $o['grace']=$s('2027-03-12');
    $set('2027-03-08','Office','09:10:01','17:00:00'); $o['late']=$s('2027-03-12'); $set('2027-03-08','Office','09:00:00'); $o['no_out']=$s('2027-03-12'); $set('2027-03-08','Office'); $o['no_in']=$s('2027-03-12');
    echo wp_json_encode($o);""")
check('2027: a leave, a trip and a training day are passed over', [r['plain'], r['leave'], r['trip'], r['course']] == [12, 11, 11, 11], r)
check('...late (after the grace), Absent, no Sign Out and no Sign In end the streak', [r['grace'], r['late'], r['absent'], r['no_out'], r['no_in']] == [12, 4, 4, 4, 4], r)
r = run(CLEAN + STREAK + """
    for($i=0;$i<6;$i++)$day($add('2027-03-01',$i)); $wpdb->insert($p.'ews_company_calendar',['event_date'=>'2027-03-04','title'=>'Holiday']); $o=['holiday'=>$s('2027-03-06')];
    for($i=0;$i<6;$i++)$day($add('2026-10-01',$i)); $wpdb->insert($p.'ews_company_calendar',['event_date'=>'2026-10-04','title'=>'Holiday']); $o['holiday_2026']=$s('2026-10-06'); $o['err']=$wpdb->last_error;
    echo wp_json_encode($o);""")
check('a company holiday is passed over from 2027; in 2026 it still ends the streak', r['holiday'] == 5 and r['holiday_2026'] == 2, r)
r = run(CLEAN + STREAK + """
    $day('2026-10-01','Office','13:00:00'); $day('2026-10-02'); $o=['late_2026'=>$s('2026-10-02')];
    $wpdb->query("DELETE FROM {$p}ews_schedule"); $wpdb->query("DELETE FROM {$p}ews_time_logs"); for($i=0;$i<8;$i++)$day($add('2027-03-01',$i)); for($i=8;$i<100;$i++)$day($add('2027-03-01',$i),'Vacation',null,null); for($i=100;$i<104;$i++)$day($add('2027-03-01',$i)); $o['long_leave']=$s($add('2027-03-01',103));
    $q=$wpdb->num_queries; $s($add('2027-03-01',103)); $o['queries']=$wpdb->num_queries-$q; echo wp_json_encode($o);""")
check('in 2026 a late day still counts (the corrected rules start in 2027)', r['late_2026'] == 2, r)
check('2027: a streak goes on across 92 days of leave, read in a few windows', r['long_leave'] == 12 and r['queries'] <= 24, r)

# A badge again in the new season.
SIGN_OUT = "$ev=function($d) use($c,$e){ $r=new ReflectionProperty('EWS_Manager_V31_1','ews_achievement_evaluated'); $c('achievement_evaluate_attendance',$e,$d); };"
WEEK = "for($i=0;$i<6;$i++)$day($add('2026-12-27',$i)); for($i=6;$i<12;$i++)$day($add('2026-12-27',$i)); "
r = run(CLEAN + SIGN_OUT + "update_option('ews_achievements_season',0,false);" + WEEK + "$ev('2026-12-31'); $a=$have(); $ev('2027-01-07'); echo wp_json_encode([$a,$have()]);")
check('season off: a badge once for life, the streak runs over the new year', r == [['attendance-5 2026'], ['attendance-5 2026', 'attendance-10 2027']], r)
r = run(CLEAN + SIGN_OUT + "update_option('ews_achievements_season',1,false); update_option('ews_achievements_season_from',2027,false);" + WEEK
        + "$ev('2026-12-31'); $a=$have(); $ev('2027-01-04'); $b=$have(); $ev('2027-01-05'); $ev('2027-01-06'); $ev('2027-01-07'); echo wp_json_encode([$a,$b,$have()]);")
check('season on: from zero on 1 January, and the same badge again as 2027\'s, once', r == [['attendance-5 2026'], ['attendance-5 2026'], ['attendance-5 2026', 'attendance-5 2027']], r)
r = run(CLEAN + """$sw=function($at,$dec=null) use($wpdb,$p,$e,$e2){ $wpdb->insert($p.'ews_schedule_swaps',['requester_employee_id'=>$e2,'target_employee_id'=>$e,'work_date'=>'2027-01-20','requester_status'=>'Office','target_status'=>'WFH','status'=>$dec?'Approved':'Accepted','requested_by'=>1,'created_at'=>$at,'responded_at'=>$at]+($dec?['decided_at'=>$dec]:[])); };
    $sw('2026-12-29 10:00:00'); $sw('2026-12-31 23:59:59'); $sw('2026-12-31 20:00:00','2027-01-02 09:00:00');
    $n=function($d) use($c,$e){return $c('achievement_swap_counts',[$e],$d)[$e]??0;}; $o=['y26'=>$n('2026-12-31'),'y27'=>$n('2027-01-05'),'y28'=>$n('2028-01-05')];
    $c('achievement_evaluate_swap_milestones',$e,'2027-01-05'); $c('achievement_evaluate_swap_milestones',$e,'2026-12-31'); $c('achievement_evaluate_swap_milestones',$e,'2027-01-06'); $o['have']=$have();
    update_option('ews_achievements_season',0,false); $o['off']=$n('2027-01-05'); echo wp_json_encode($o);""")
check('a swap counts in the year it was completed (the approver\'s decision, else the acceptance); all of them while the season is off',
      [r['y26'], r['y27'], r['y28'], r['off']] == [2, 1, 0, 3] and r['have'] == ['swap-1 2027', 'swap-1 2026'], r)

# Every way a day is closed or put right, and every final approval of a swap, gives the badge at once (review of 3.31.216).
AUTO = "$t=current_time('Y-m-d'); $y=$add($t,-1); $times=function($d) use($wpdb,$p,$e){return (int)$wpdb->get_var($wpdb->prepare(\"SELECT COUNT(*) FROM {$p}ews_time_logs WHERE employee_id=%d AND work_date=%s AND event_type='sign_out'\",$e,$d));}; "
r = run(CLEAN + AUTO + """for($i=1;$i<5;$i++)$day($add($t,-$i)); $day($t,'Office','00:00:00',null); $wpdb->query("DELETE FROM {$p}ews_auto_attendance_rules");
    $wpdb->insert($p.'ews_auto_attendance_rules',['employee_id'=>$e,'recurrence'=>'one_time','run_date'=>$t,'sign_out_time'=>'00:01','enabled'=>1,'created_by'=>1,'created_at'=>current_time('mysql')]);
    $a=$have(); $c('services')->autoAttendance()->tick($t,$y,'23:59'); $o=[$a,$have(),$times($t)]; $c('services')->autoAttendance()->tick($t,$y,'23:59'); $o[]=count($have()); $wpdb->query("DELETE FROM {$p}ews_auto_attendance_rules"); echo wp_json_encode($o);""")
check('an automatic Sign Out gives the badge, once', r[0] == [] and [x.split()[0] for x in r[1]] == ['attendance-5'] and r[2] == 1 and r[3] == 1, r)
r = run(CLEAN + AUTO + """foreach([$e,$e2] as $w){for($i=1;$i<5;$i++)$day($add($t,-$i),'Office','09:00:00','17:00:00',$w); $day($t,'Office','00:00:00',null,$w);} $x=$c('services')->autoAttendance()->bulkSignOut($t,current_time('mysql'));
    echo wp_json_encode([$x['signed_out'],$have(),(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_employee_achievements a JOIN {$p}ews_achievements d ON d.id=a.achievement_id WHERE a.employee_id=$e2 AND d.slug='attendance-5'")]);""")
check('the bulk Sign Out gives everyone their badge', r[0] == 2 and [x.split()[0] for x in r[1]] == ['attendance-5'] and r[2] == 1, r)
FIX = "update_option('ews_feature_corrections',1,false); $wpdb->query(\"DELETE FROM {$p}ews_attendance_corrections\"); $fix=function($d) use($wpdb,$p,$e,$c){ wp_set_current_user(1); $wpdb->insert($p.'ews_attendance_corrections',['employee_id'=>$e,'work_date'=>$d,'type'=>'out','sign_out_at'=>\"$d 17:00:00\",'reason'=>'forgot','status'=>'pending_hr','needs_hr'=>1,'requested_by'=>1,'requested_at'=>current_time('mysql')]); return $c('cx_finalize',(int)$wpdb->insert_id,true,'ok',false,'pending_hr'); }; "
r = run(CLEAN + AUTO + FIX + """for($i=2;$i<8;$i++)$day($add($t,-$i),'Office','09:00:00',$i===4?null:'17:00:00'); $day($y,'Office',null,null); $c('achievement_evaluate_attendance',$e,$add($t,-2)); $a=$have();
    $x=$fix($add($t,-4)); $o=[$a,$x,$have(),(int)$wpdb->get_var("SELECT MAX(metric_value) FROM {$p}ews_employee_achievements a JOIN {$p}ews_achievements d ON d.id=a.achievement_id WHERE d.rule_type<>'manual'")]; echo wp_json_encode($o);""")
check('an approved correction of a past day gives the badge of the streak it completes, though that streak ended since', r[0] == [] and r[1] == 'approved' and [x.split()[0] for x in r[2]] == ['attendance-5'] and r[3] == 6, r)
r = run(CLEAN + AUTO + FIX + """for($i=1;$i<7;$i++)$day($add($t,-$i),'Office','09:00:00',in_array($i,[2,4],true)?null:'17:00:00'); $x=[$fix($add($t,-4))]; $o=[count($have())]; $x[]=$fix($add($t,-2)); echo wp_json_encode([$x,$o,$have()]);""")
check('two corrections approved one after the other: the badge comes with the second', r[0] == ['approved', 'approved'] and r[1] == [0] and [x.split()[0] for x in r[2]] == ['attendance-5'], r)
r = run(CLEAN + AUTO + """for($i=2;$i<7;$i++)$day($add($t,-$i)); $day($y,'Office',null,null); $x=$c('attendance_site_at',current_time('timestamp')-4*86400,time()-4*86400); $x['evaluateAchievements']($e,$add($t,-4)); $o=[$have()];
    $wpdb->query("DELETE FROM {$p}ews_employee_achievements WHERE employee_id=$e"); $wpdb->update($p.'ews_employees',['active'=>0],['id'=>$e]); $m2=new EWS_Manager_V31_1(); $r=new ReflectionMethod($m2,'achievement_day_corrected'); $r->setAccessible(true); $r->invoke($m2,$e,$add($t,-4)); $o[]=$have();
    $wpdb->update($p.'ews_employees',['active'=>1],['id'=>$e]); echo wp_json_encode($o);""")
check('an offline Sign Out that arrives after later days were closed gives the badge of the whole streak; an archived person gets none', [x.split()[0] for x in r[0]] == ['attendance-5'] and r[1] == [], r)
php("delete_option('ews_feature_corrections'); $wpdb->query(\"DELETE FROM {$p}ews_attendance_corrections\");")
d4 = run(CLEAN + AUTO + "for($i=1;$i<7;$i++)$day($add($t,-$i),'Office','09:00:00',$i===4?null:'17:00:00'); echo wp_json_encode([$add($t,-4),count($have())]);")
st, page, _ = adm.req('/wp-admin/admin.php?page=ews31-time-report&start=%s&end=%s' % (d4[0], d4[0]))
n_time, _ = form_nonce(adm, '/wp-admin/admin.php?page=ews31-time-report&start=%s&end=%s&add_time=1' % (d4[0], d4[0]), 'ews31_time_save')
_, qs, _ = adm.post('ews31_time_save', _wpnonce=n_time, employee_id=eid, work_date=d4[0], event_type='sign_out', event_at=d4[0] + 'T17:00')
r = run("echo wp_json_encode($have());")
check('a Sign Out added by an administrator gives it too', d4[1] == 0 and qs.get('time_notice') == 'saved' and [x.split()[0] for x in r] == ['attendance-5'], (qs, r))
r = run(CLEAN + AUTO + """update_option('ews_achievements_season',1,false); update_option('ews_achievements_season_from',(int)substr($t,0,4)+1,false); update_option('ews_feature_achievements',0,false);
    for($i=1;$i<6;$i++)$day($add($t,-$i)); $q=$wpdb->num_queries; $c('achievement_day_corrected',$e,$add($t,-3)); $c('achievement_evaluate_people',[$e2],$y); $n=$wpdb->num_queries-$q; $o=[$have(),$n]; update_option('ews_feature_achievements',1,false); delete_option('ews_achievements_season'); delete_option('ews_achievements_season_from'); echo wp_json_encode($o);""")
check('the feature off: no badge and no read', r[0] == [] and r[1] == 0, r)

# The switch.
# A swap completed on 31 December and first seen in January; many people at once cost no more reads than a few; the season turned on in January.
r = run(CLEAN + "$y=(int)current_time('Y'); update_option('ews_achievements_season',1,false); update_option('ews_achievements_season_from',$y,false); $at=($y-1).'-12-31 21:00:00'; $wpdb->insert($p.'ews_schedule_swaps',['requester_employee_id'=>$e2,'target_employee_id'=>$e,'work_date'=>$y.'-01-05','requester_status'=>'Office','target_status'=>'WFH','status'=>'Approved','requested_by'=>1,'created_at'=>$at,'responded_at'=>$at,'decided_at'=>$at]); $c('employee_achievements',$e); $c('employee_achievements',$e); echo wp_json_encode([$have(),$y-1]);")
check('a swap completed on 31 December and first seen in the new year is the old year\'s', r[0] == ['swap-1 %d' % r[1]], r)
r = run(CLEAN + """$ids=[];for($i=0;$i<40;$i++){$wpdb->insert($p.'ews_employees',['name'=>'Ach Many '.$i,'domain_name'=>'ach.many.'.$i,'active'=>1]);$ids[]=(int)$wpdb->insert_id;} $t=current_time('Y-m-d');
    foreach($ids as $x)for($i=1;$i<4;$i++)$day($add($t,-$i),'Office','09:00:00',$i===1?null:'17:00:00',$x); $defs=$c('achievement_definitions','attendance'); $n=function($ids) use($c,$defs,$t,$wpdb){$q=$wpdb->num_queries;$c('achievement_streaks',$ids,$t,$defs,true);return $wpdb->num_queries-$q;};
    $c('achievement_streaks',[$ids[0]],$t,$defs,true); $o=[$n(array_slice($ids,1,4)),$n(array_slice($ids,5,35))]; $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'ach.many.%'"); echo wp_json_encode($o);""")
check('the admin page: 35 people with an unfinished yesterday cost as many reads as 4', r[1] <= r[0], r)
r = run(CLEAN + "$y=(int)current_time('Y'); update_option('ews_achievements_season_from',$y,false); $i=function($s) use($wpdb,$p){return (int)$wpdb->get_var($wpdb->prepare(\"SELECT id FROM {$p}ews_achievements WHERE slug=%s\",$s));}; foreach([['attendance-20',20],['attendance-5',5]] as $x)$wpdb->insert($p.'ews_employee_achievements',['employee_id'=>$e,'achievement_id'=>$i($x[0]),'metric_value'=>$x[1],'period'=>(string)$y,'earned_at'=>$y.'-01-08 10:00:00']); $c('achievements_season_started'); echo wp_json_encode([$have(),$y]);")
check('turned on in January: a streak badge given for December\'s days moves to the year before', r[0] == ['attendance-20 %d' % (r[1] - 1), 'attendance-5 %d' % r[1]], r)
php("delete_option('ews_achievements_season'); delete_option('ews_achievements_season_from'); delete_option('ews_achievements_season_off');")
n_set, page = form_nonce(adm, PAGE, 'ews_achievements_settings_save')
year = int(php("$t=current_time('Y-m-d'); echo substr($t,5,2)==='01'?substr($t,0,4):(int)substr($t,0,4)+1;"))
check('the season is off by default and the page says when it would start', 'name="achievements_season"' in page and not re.search(r'name="achievements_season"[^>]*checked', page) and 'First season: %d' % year in page)
adm.post('ews_achievements_settings_save', _wpnonce=n_set, achievements_enabled=1, achievements_season=1)
check('a form that does not show the season leaves it alone', php("echo get_option('ews_achievements_season')?'1':'0';") == '0')
adm.post('ews_achievements_settings_save', _wpnonce=n_set, achievements_enabled=1, season_shown=1, achievements_season=1)
check('turned on: it starts on the next 1 January', php("echo get_option('ews_achievements_season')?'1':'0',' ',get_option('ews_achievements_season_from');") == '1 %d' % year)
adm.post('ews_achievements_settings_save', _wpnonce=n_set, achievements_enabled=1, season_shown=1)
check('...and off', php("echo get_option('ews_achievements_season')?'1':'0';") == '0')

# The pages: a streak still running today, the total, the profile by year (the season set as already started), Arabic.
this = php("echo current_time('Y');")
php(CALL % (eid, other) + CLEAN + "$t=current_time('Y-m-d'); for($i=1;$i<4;$i++)$day($add($t,-$i)); $day($t,'Office',null,null); $wpdb->insert($p.'ews_employee_achievements',['employee_id'=>$e,'achievement_id'=>(int)$wpdb->get_var(\"SELECT id FROM {$p}ews_achievements WHERE slug='attendance-5'\"),'period'=>(string)((int)current_time('Y')-1),'earned_at'=>((int)current_time('Y')-1).'-06-01 10:00:00']);")
manual = int(q("SELECT COUNT(*) c FROM {p}ews_employee_achievements")[0]['c'])
st, page, _ = adm.req(PAGE)
row = page[page.index('Successful Swaps</th>'):]
if True:
    check('the admin page before today\'s Sign In shows the streak, not 0', '3 / ' in row, row[:900])
total = re.search(r'Earned achievements</div><div class="v">(\d+)', page)
check('the total counts each badge once', total and int(total.group(1)) == manual, (total and total.group(1), manual))
st, before, _ = emp.req('/app/?ews_view=profile')
check('season off: the profile is the plain list', 'wfo-ach-year' not in before and 'Your earned milestones' in before and 'Perfect Start' in before)
php("update_option('ews_achievements_season',1,false); update_option('ews_achievements_season_from',%s,false);" % this)
st, page, _ = emp.req('/app/?ews_view=profile')
check('season on: this year\'s badges, and the year before folded under its own name', 'Season ' + this in page and re.search(r'<details class="wfo-ach-year">\s*<summary><span>%d badges \(1\)' % (int(this) - 1), page) and page.index('Perfect Start') > page.index('wfo-ach-year'), st)
st, page, _ = adm.req(PAGE)
total = re.search(r'Earned achievements</div><div class="v">(\d+)', page)
check('...and the admin total is this season\'s', total and int(total.group(1)) == manual - 1, (total and total.group(1), manual))
# WordPress switches only to a language it has a file for (none in wp-admin's own words here).
AR = php("$f=WP_LANG_DIR.'/ar.mo'; if(is_file($f))echo 'there'; else{wp_mkdir_p(WP_LANG_DIR); file_put_contents($f,pack('V7',0x950412de,0,0,28,28,0,28)); echo 'made';}").splitlines()[-1]
r = run("switch_to_locale('ar'); echo wp_json_encode([$c('achievement_text',(object)['slug'=>'swap-1','name'=>'Team Player','description'=>'Helped a teammate by completing a successful schedule swap.']),$c('achievement_text',(object)['slug'=>'manual-x','name'=>'Team Player','description'=>'y'])],JSON_UNESCAPED_UNICODE);")
check('a built-in badge is read in Arabic, one given by hand as it was typed', r[0] == ['روح الفريق', 'ساعد زميلًا بإتمام تبديل شيفت ناجح.'] and r[1] == ['Team Player', 'y'], r)
r = run(CLEAN + "update_user_meta(%d,'locale','ar'); $wpdb->insert($p.'ews_schedule_swaps',['requester_employee_id'=>$e2,'target_employee_id'=>$e,'work_date'=>current_time('Y-m-d'),'requester_status'=>'Office','target_status'=>'WFH','status'=>'Accepted','requested_by'=>1,'created_at'=>current_time('mysql'),'responded_at'=>current_time('mysql')]); $c('achievement_evaluate_swap_milestones',$e); delete_user_meta(%d,'locale'); echo wp_json_encode([$wpdb->get_col(\"SELECT message FROM {$p}ews_notifications WHERE entity='achievement'\"),get_locale()],JSON_UNESCAPED_UNICODE);" % (ids()['uid'], ids()['uid']))
check('the notification is in the receiver\'s language', len(r[0]) == 1 and 'روح الفريق' in r[0][0] and r[1] == 'en_US', r)
if AR == 'made':
    php("unlink(WP_LANG_DIR.'/ar.mo');")
php("$k=json_decode(%s,true); foreach(['ews_working_days','ews_working_hours','ews_grace_period'] as $i=>$o)if($k[$i]===false)delete_option($o); else update_option($o,$k[$i],false); delete_option('ews_achievements_season'); delete_option('ews_achievements_season_from'); delete_option('ews_achievements_season_off'); $wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name='ach.other'\");" % json.dumps(KEEP))

n_set, _ = form_nonce(adm, PAGE, 'ews_achievements_settings_save')
adm.post('ews_achievements_settings_save', _wpnonce=n_set)
qs = grant()
check('granting while the feature is off is refused with a message', qs.get('achievement_error') == 'disabled', qs)
php("update_option('ews_feature_achievements',1,false);")

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
