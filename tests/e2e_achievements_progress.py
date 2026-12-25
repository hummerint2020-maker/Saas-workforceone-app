"""Behaviour tests for the progress to the next badge, Beat Your Best and the drawn badges (3.31.218, docs/tasks/achievements-season.md).

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_achievements_progress.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Fixed days of 2026 and 2027; the road's day is set by a
test-only mu-plugin, the badges' by the call. Wipes Workforce One test data; never run against a real site.
"""
import atexit, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, ids, php, q, results, wp, HERE  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-achievements'
PROFILE = '/app/?ews_view=profile'
SWITCHES = ['progress', 'beat_best', 'art']
OPTIONS = ['ews_working_days', 'ews_working_hours', 'ews_grace_period', 'ews_feature_achievements', 'ews_achievements_season', 'ews_achievements_season_from', 'ews_achievements_year_card'] + ['ews_achievements_' + s for s in SWITCHES]
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
eid, uid = ids()['eid'], ids()['uid']
CLEAN = """foreach(['ews_time_logs','ews_schedule','ews_company_calendar','ews_schedule_swaps','ews_employee_achievements','ews_notifications'] as $t)$wpdb->query("DELETE FROM {$p}$t");
    $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'prog.%'"); $wpdb->query("DELETE FROM {$p}ews_achievements WHERE rule_type='manual' OR slug='new-best'");
    $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '%ews_best_streak'"); delete_option('wfo_test_achievements_today'); $wpdb->update($p.'ews_employees',['attendance_enabled'=>1],['id'=>EID]);""".replace('EID', str(eid))
KEEP = php("$o=[]; foreach(json_decode('%s') as $k)$o[$k]=get_option($k); echo wp_json_encode($o);" % json.dumps(OPTIONS)).splitlines()[-1]
php(CLEAN + "$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); copy('%s',$d.'/ews-e2e-achievements-progress-mu.php');" % os.path.join(HERE, 'e2e_achievements_progress_mu.php'))
atexit.register(lambda: php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-achievements-progress-mu.php'); foreach(json_decode(%s,true) as $o=>$v)if($v===false)delete_option($o); else update_option($o,$v,false); " % json.dumps(KEEP) + CLEAN))
php("""foreach(['year_card','progress','beat_best','art'] as $k)delete_option('ews_achievements_'.$k); update_option('ews_feature_achievements',1,false);
    update_option('ews_achievements_season',1,false); update_option('ews_achievements_season_from',2027,false); update_option('ews_working_days',[0,1,2,3,4,5,6],false);
    update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'17:00','end'=>'17:00'],false); update_option('ews_grace_period',10,false);""")
adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
CALL = """$m=new EWS_Manager_V31_1(); $c=function($n,...$a) use($m){$r=new ReflectionMethod($m,$n);$r->setAccessible(true);return $r->invoke($m,...$a);}; $e=%d;
    $day=function($d,$in='09:00:00',$out='17:00:00',$who=null,$st='Office') use($wpdb,$p,$e){ $who=$who?:$e; $wpdb->replace($p.'ews_schedule',['employee_id'=>$who,'work_date'=>$d,'status'=>$st]); $wpdb->delete($p.'ews_time_logs',['employee_id'=>$who,'work_date'=>$d]);
        foreach(['sign_in'=>$in,'sign_out'=>$out] as $t=>$at)if($at)$wpdb->insert($p.'ews_time_logs',['employee_id'=>$who,'user_id'=>1,'work_date'=>$d,'event_type'=>$t,'event_at'=>"$d $at",'created_at'=>"$d $at"]); };
    $add=function($d,$n){return gmdate('Y-m-d',strtotime("$d 12:00:00 UTC")+$n*86400);}; $run=function($from,$n,$who=null) use($day,$add){for($i=0;$i<$n;$i++)$day($add($from,$i),'09:00:00','17:00:00',$who);};
    $have=function($who=null) use($wpdb,$p,$e){ return $wpdb->get_col("SELECT CONCAT(d.slug,' ',a.period,' ',a.metric_value) FROM {$p}ews_employee_achievements a JOIN {$p}ews_achievements d ON d.id=a.achievement_id WHERE a.employee_id=".($who?:$e)." ORDER BY a.id"); };
    $ev=function($d) use($c,$e){ $c('achievement_evaluate_attendance',$e,$d); }; $best=function() use($c){return $c('site_user_key','ews_best_streak');};
""" % eid


def run(code):
    return json.loads(php(CALL + code).splitlines()[-1])


def switch(**on):
    php(' '.join("update_option('ews_achievements_%s',%d,false);" % (k, on.get(k, 0)) for k in SWITCHES))


def at(day):
    php("update_option('wfo_test_achievements_today','%s',false);" % day)


def html(s=emp, path=PROFILE):
    return s.req(path)[1]


def text(page, cls='wfo-road-box'):
    m = re.search(r'<div class="%s">.*?(?=<ul class="wfo-profile-achievements"|<p class="wfo-profile-empty"|<details|</section>)' % cls, page, re.S)
    return re.sub(r'\s+', ' ', re.sub(r'<svg.*?</svg>|<[^>]+>', ' ', m.group(0), flags=re.S)).strip() if m else ''


# 2026: 23 days in a row in March, then a late one; 6 in May. 2027: 18 in a row from 1 January.
r = run("$run('2026-03-01',23); $day('2026-03-24','13:00:00'); $run('2026-05-01',6); $day('2026-05-07','13:00:00'); $run('2027-01-01',18); $ev('2027-01-18'); echo wp_json_encode($have());")
check('the days of the tests: two badges of 2027, the others have no part in it', r == ['attendance-5 2027 18', 'attendance-10 2027 18'], r)
at('2027-01-18')
off = html()
check('all off: no road, no picture, nothing kept', 'wfo-road' not in off and 'wfo-bdg' not in off and not q("SELECT 1 x FROM {$wpdb->usermeta} WHERE meta_key LIKE '%%ews_best_streak'"))

# The switches.
st, page, _ = adm.req(PAGE)
form = [f for f in re.findall(r'<form.*?</form>', page, re.S) if 'ews_achievements_settings_save' in f][0]
n = re.search(r'name="_wpnonce" value="([^"]+)"', form).group(1)
check('three switches on the Achievements page, off', all('name="achievements_%s"' % k in form and not re.search(r'name="achievements_%s"[^>]*checked' % k, form) for k in SWITCHES))
adm.post('ews_achievements_settings_save', _wpnonce=n, achievements_enabled=1, achievements_progress=1, achievements_beat_best=1, achievements_art=1)
check('a form that does not show them leaves them alone', php("echo (int)get_option('ews_achievements_progress').(int)get_option('ews_achievements_beat_best').(int)get_option('ews_achievements_art');") == '000')
adm.post('ews_achievements_settings_save', _wpnonce=n, achievements_enabled=1, progress_shown=1, achievements_progress=1, beat_best_shown=1, achievements_beat_best=1, art_shown=1, achievements_art=1)
check('...and they can be turned on, each audited', php("echo (int)get_option('ews_achievements_progress').(int)get_option('ews_achievements_beat_best').(int)get_option('ews_achievements_art');") == '111'
      and len(q("SELECT DISTINCT action FROM {p}ews_audit_log WHERE action IN ('achievement_progress_update','achievement_beat_best_update','achievement_art_update')")) == 3)

# Progress alone.
switch(progress=1)
t = text(html())
check('progress alone: the streak and the days to the next badge; no best', t.startswith('18 Your streak now') and '2 days to go for “Attendance Pro”' in t and 'best' not in t, t)
check('...the swap row is not shown to someone without a department and without swaps', 'swap' not in t, t)
r = run("$wpdb->insert($p.'ews_schedule_swaps',['requester_employee_id'=>$e+1,'target_employee_id'=>$e,'work_date'=>'2027-01-05','requester_status'=>'Office','target_status'=>'WFH','status'=>'Accepted','requested_by'=>1,'created_at'=>'2027-01-04 10:00:00','responded_at'=>'2027-01-04 10:00:00']); echo wp_json_encode(1);")
t = text(html())
check('...and is once they have one', '1 of 5' in t and 'Helpful Teammate' in t and '4 more swaps with your colleagues' in t, t)
check('a colleague\'s profile has no road', 'wfo-road' not in html(adm, '/app/?ews_view=employee&employee_id=%d' % eid))

# Beat your best, alone and together.
switch(beat_best=1)
t = text(html())
kept = q("SELECT meta_value v FROM {$wpdb->usermeta} WHERE user_id=%d AND meta_key LIKE '%%ews_best_streak'" % uid)
check('beat your best alone: the flag and the days to it, no badges and no swaps', 'Your best 23' in t and '6 days to beat your best Your longest streak in 2026: 23 days' in t and 'to go' not in t and 'swap' not in t, t)
check('...the best is worked out once and kept', [x['v'] for x in kept] == ['2026|%d|23|2027-01-18' % eid], kept)
switch(progress=1, beat_best=1)
page = html()
t = text(page)
check('together: both on one road', '2 days to go' in t and '6 days to beat your best' in t and page.count('class="wfo-road-mark') == 3 and page.count('wfo-road-mark is-off') == 1, t)
r = run("$defs=$c('achievement_definitions','attendance'); $q=$wpdb->num_queries; $c('achievement_best_check',[$e=>4],'2027-01-18',$defs); $o=[$wpdb->num_queries-$q]; $q=$wpdb->num_queries; $c('achievement_best_check',[$e=>18],'2027-01-18',$defs); $o[]=$wpdb->num_queries-$q; echo wp_json_encode($o);")
check('a Sign Out under the smallest goal reads nothing more; under the best, only the person', r[0] == 0 and r[1] <= 3, r)
r = run("$run('2027-01-19',5); $ev('2027-01-23'); $a=$have(); $defs=(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_achievements WHERE slug='new-best'\"); update_user_meta(%d,'locale','en_US'); $day('2027-01-24'); $ev('2027-01-24'); $day('2027-01-25'); $ev('2027-01-25'); echo wp_json_encode([$a,$defs,$have(),$wpdb->get_results(\"SELECT title,message FROM {$p}ews_notifications WHERE user_id=%d AND title LIKE '%%best%%'\")]);" % (uid, uid))
check('level with the best: no badge, and the badge is not made before it is needed', 'new-best' not in ' '.join(r[0]) and r[1] == 0, r)
check('one day more: the New best badge, once, with its notice', [x for x in r[2] if 'new-best' in x] == ['new-best 2027 24'] and len(r[3]) == 1 and r[3][0]['title'] == '🎉 New best! 24 days' and r[3][0]['message'] == 'You beat your longest streak of 2026, which was 23 days.', r)
at('2027-01-25')
t = text(html())
check('...and My Profile says so', 'New best: 25 days Your 2026 best was 23 days' in t and '25 days to go for “Attendance Master”' in t, t)
check('...its name is in the list of badges, and a colleague sees it without the number', 'New best' in html().split('wfo-profile-achievements')[1] and 'A longer on-time streak than in the year before.' in html(adm, '/app/?ews_view=employee&employee_id=%d' % eid))
st, page, _ = adm.req(PAGE)
check('...it is not among the automatic ones of the admin page', 'New best' not in page.split('Automatic Achievements', 1)[-1] and st == 200)
r = run("$day('2027-01-26','13:00:00'); $run('2027-01-27',2); echo wp_json_encode(1);")
at('2027-01-28')
t = text(html())
check('a streak that ended: no reproach, a badge held is not offered again, the record stays', t.startswith('2 Your streak now') and 'A new streak has started Your longest this year: 25 days' in t and '48 days to go for “Attendance Master”' in t and 'You beat your 2026 best this year' in t, t)

# Above the highest badge the count is exact; turned on late; a goal under 5 days; the year before corrected; the season off.
r = run("""$wpdb->query("DELETE FROM {$p}ews_employee_achievements"); $wpdb->query("DELETE FROM {$p}ews_time_logs"); $wpdb->query("DELETE FROM {$p}ews_schedule"); delete_metadata('user',0,$best(),'',true);
    $run('2026-02-01',70); $day('2026-04-12','13:00:00'); $run('2027-01-01',69); $ev('2027-03-11'); $a=$have(); $day($add('2027-01-01',69)); $q=$wpdb->num_queries; $ev('2027-03-11'); $ev('2027-03-12'); $day('2027-03-13'); echo wp_json_encode([$a,$have()]);""")
check('over 50 days: no badge at 69 or 70 with a best of 70', 'new-best' not in ' '.join(r[0] + r[1]), r)
r = run("$ev('2027-03-13'); echo wp_json_encode($have());")
check('...and the exact number at 72 (71 and 72 closed since)', [x for x in r if 'new-best' in x] in (['new-best 2027 71'], ['new-best 2027 72']), r)
r = run("""$wpdb->query("DELETE FROM {$p}ews_employee_achievements"); $wpdb->query("DELETE FROM {$p}ews_time_logs"); $wpdb->query("DELETE FROM {$p}ews_schedule"); delete_metadata('user',0,$best(),'',true);
    $run('2026-02-01',4); $day('2026-02-05','13:00:00'); $run('2027-02-01',9); $ev('2027-02-09'); $a=$have(); $day('2026-02-05'); $c('achievement_day_corrected',$e,'2026-02-05'); $kept=get_user_meta(%d,$best(),true); $day('2027-02-10'); $ev('2027-02-10'); echo wp_json_encode([$a,$kept,$have()]);""" % uid)
check('a best of 4 days is no goal', 'new-best' not in ' '.join(r[0]), r)
check('a day of last year corrected: the best is worked out again (5), and passed at the next Sign Out', r[1] == '' and [x for x in r[2] if 'new-best' in x] == ['new-best 2027 10'], r)
r = run("""$wpdb->query("DELETE FROM {$p}ews_employee_achievements"); update_option('ews_achievements_season',0,false); $day('2027-02-11'); $ev('2027-02-11'); echo wp_json_encode($have());""")
at('2027-02-11')
t = text(html())
check('season off: no New best, and no goal on the road', 'new-best' not in ' '.join(r) and 'best' not in t and 'Your streak now' in t, (r, t))
check('...and the Achievements page says it waits', 'Waiting: the Yearly season is off.' in adm.req(PAGE)[1])
php("update_option('ews_achievements_season',1,false); $wpdb->update($p.'ews_employees',['attendance_enabled'=>0],['id'=>%d]);" % eid)
t = text(html())
check('attendance switched off for them: no road, the swaps stay', 'streak' not in t and '1 of 5' in t, t)
php("$wpdb->update($p.'ews_employees',['attendance_enabled'=>1],['id'=>%d]);" % eid)

# The night of 31 December closed on 1 January, a tie, and an administrator's reset of a day of last year.
at('2027-01-06')
r = run("""$wpdb->query("DELETE FROM {$p}ews_employee_achievements"); $wpdb->query("DELETE FROM {$p}ews_time_logs"); $wpdb->query("DELETE FROM {$p}ews_schedule"); delete_metadata('user',0,$best(),'',true);
    $run('2026-12-26',6); $wpdb->query("DELETE FROM {$p}ews_time_logs WHERE work_date='2026-12-31' AND event_type='sign_out'"); update_user_meta(%d,$best(),'2026|'.$e.'|5|2027-01-01'); $o=[]; $day('2026-12-31'); $ev('2026-12-31'); $o[]=get_user_meta(%d,$best(),true);
    update_user_meta(%d,$best(),'2026|'.$e.'|5|2027-01-01'); $wpdb->query("DELETE FROM {$p}ews_time_logs"); $wpdb->query("DELETE FROM {$p}ews_schedule"); $run('2026-11-10',6); $run('2027-01-01',6); $wpdb->query("DELETE FROM {$p}ews_employee_achievements"); $c('achievement_best_check',[$e=>6],'2027-01-06',$c('achievement_definitions','attendance')); $o[]=$have(); $o[]=get_user_meta(%d,$best(),true); echo wp_json_encode($o);""" % (uid, uid, uid, uid))
check('a day of last year closed on 1 January clears the kept best', r[0] == '', r)
check('...and a tie gives no badge though the kept number was a day short', r[1] == [] and r[2].startswith('2026|%d|6|' % eid), r)
st, page, _ = adm.req('/wp-admin/admin.php?page=ews31-time-report&start=2026-11-12&end=2026-11-12')
m = re.search(r'<form(?:(?!</form>).)*?value="ews31_time_reset"(?:(?!</form>).)*?</form>', page, re.S)
n = re.search(r'name="_wpnonce" value="([^"]+)"', m.group(0)).group(1) if m else php("echo 'none';")
adm.post('ews31_time_reset', _wpnonce=n, employee_id=eid, work_date='2026-11-12')
check('a day of last year reset by an administrator clears it too', not q("SELECT 1 x FROM {$wpdb->usermeta} WHERE user_id=%d AND meta_key LIKE '%%ews_best_streak'" % uid), bool(m))

# Many people signed out at once (Auto Attendance).
r = run("""$ids=[];$users=[]; for($i=0;$i<30;$i++){ $u=username_exists('prog'.$i)?:wp_insert_user(['user_login'=>'prog'.$i,'user_pass'=>wp_generate_password(),'role'=>'subscriber']); $wpdb->insert($p.'ews_employees',['name'=>'Prog '.$i,'domain_name'=>'prog.'.$i,'wp_user_id'=>$u,'active'=>1,'attendance_enabled'=>1]); $id=(int)$wpdb->insert_id; $ids[]=$id;$users[]=$u;
      $run('2026-02-01',5,$id); $day('2026-02-06','13:00:00','17:00:00',$id); $run('2027-02-01',7,$id); }
    $defs=$c('achievement_definitions','attendance'); $q=$wpdb->num_queries; $c('achievement_bests',array_combine($ids,$users),2026,'2027-02-07'); $o=[$wpdb->num_queries-$q-30]; $c('achievement_evaluate_people',$ids,'2027-02-07');
    $o[]=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_employee_achievements a JOIN {$p}ews_achievements d ON d.id=a.achievement_id WHERE d.slug='new-best' AND a.metric_value=7"); require_once ABSPATH.'wp-admin/includes/user.php'; foreach($users as $u)wp_delete_user($u); echo wp_json_encode($o);""")
check('30 people at once: their bests in a few reads, everyone gets the badge', r[0] <= 45 and r[1] == 30, r)

# The drawn badges.
php("$i=(int)$wpdb->get_var(\"SELECT id FROM {$p}ews_achievements WHERE slug='new-best'\"); $wpdb->insert($p.'ews_achievements',['slug'=>'manual-prog','name'=>'Prog Star','description'=>'x','category'=>'recognition','rule_type'=>'manual','threshold'=>1,'icon'=>'🏅','badge_style'=>'star','sort_order'=>999,'active'=>1,'created_at'=>current_time('mysql')]); $x=(int)$wpdb->insert_id; foreach([$i,$x] as $k)$wpdb->insert($p.'ews_employee_achievements',['employee_id'=>%d,'achievement_id'=>$k,'earned_at'=>'2027-02-10 10:00:00','metric_value'=>1,'period'=>'2027']);" % eid)
switch()
a = html()
switch(art=1)
b = html()
row = lambda pg, name: re.search(r'<li class="ews-achievement-card">(?:(?!</li>).)*?' + name, pg, re.S).group(0)
check('drawn badges: a built-in one has its picture, one given by hand keeps its emoji', 'wfo-bdg' not in a and 'wfo-bdg' in row(b, 'New best') and '🎉' not in row(b, 'New best') and '🏅' in row(b, 'Prog Star').rsplit('<li', 1)[-1], row(b, 'New best')[:300])
check('...on a colleague\'s profile too, and not in wp-admin', 'wfo-bdg' in html(adm, '/app/?ews_view=employee&employee_id=%d' % eid) and 'wfo-bdg' not in adm.req(PAGE)[1])
switch(progress=1, art=1)
check('...and on the road, over nothing else', 'wfo-bdg' in html().split('wfo-road-box')[1].split('wfo-road-lines')[0])
php("update_option('ews_feature_achievements',0,false);")
check('Achievements off: nothing of it', 'wfo-road' not in html() and 'wfo-bdg' not in html())

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
