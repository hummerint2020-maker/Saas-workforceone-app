"""Behaviour tests for the Year in review card in My Profile and its button on the Dashboard (3.31.217, docs/tasks/achievements-season.md).

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_year_card.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. The day is set by a test-only mu-plugin.
Wipes Workforce One test data; never run against a real site.
"""
import atexit, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, ids, php, q, results, wp, HERE  # noqa: E402
import urllib.request  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-achievements'
HOME, PROFILE = '/app/', '/app/?ews_view=profile'
RESET = ("foreach(['ews_achievements_year_card','wfo_test_year_card_today','ews_achievements_season','ews_achievements_season_from'] as $o)delete_option($o); "
         "$wpdb->query(\"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '%ews_year_card'\");")
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
KEEP = php("echo wp_json_encode([get_option('ews_working_days'),get_option('ews_working_hours'),get_option('ews_grace_period'),get_option('ews_feature_achievements')]);").splitlines()[-1]
php(RESET + "$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); copy('%s',$d.'/ews-e2e-year-card-mu.php');" % os.path.join(HERE, 'e2e_year_card_mu.php'))
atexit.register(lambda: php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-year-card-mu.php'); $k=json_decode(%s,true); foreach(['ews_working_days','ews_working_hours','ews_grace_period','ews_feature_achievements'] as $i=>$o)if($k[$i]===false)delete_option($o); else update_option($o,$k[$i],false); " % json.dumps(KEEP) + RESET))
php("""update_option('ews_feature_achievements',1,false); update_option('ews_working_days',[0,1,2,3,4],false);
    update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'17:00','end'=>'17:00'],false); update_option('ews_grace_period',10,false);
    foreach(['ews_time_logs','ews_schedule','ews_company_calendar','ews_schedule_swaps','ews_employee_achievements'] as $t)$wpdb->query("DELETE FROM {$p}$t");""")
eid, uid = ids()['eid'], ids()['uid']
adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
DAY = """$day=function($d,$st='Office',$in='09:00:00',$out='17:00:00') use($wpdb,$p){ $wpdb->replace($p.'ews_schedule',['employee_id'=>%d,'work_date'=>$d,'status'=>$st]);
    foreach(['sign_in'=>$in,'sign_out'=>$out] as $t=>$at)if($at)$wpdb->insert($p.'ews_time_logs',['employee_id'=>%d,'user_id'=>1,'work_date'=>$d,'event_type'=>$t,'event_at'=>"$d $at",'created_at'=>"$d $at"]); }; """ % (eid, eid)


def at(day):
    php("update_option('wfo_test_year_card_today','%s',false);" % day)


def meta():
    r = q("SELECT meta_value v FROM {$wpdb->usermeta} WHERE user_id=%d AND meta_key LIKE '%%ews_year_card'" % uid)
    return r[0]['v'] if r else ''


def button(s=emp, path=HOME):
    m = re.search(r'<a class="wfo-yr-fab" href="([^"]+)"', s.req(path)[1])
    return m.group(1).replace('&#038;', '&').replace('&amp;', '&') if m else ''


def card(s=emp, path=PROFILE):
    m = re.search(r'<section id="wfo-year".*?</section>', s.req(path)[1], re.S)
    return re.sub(r'\s+', ' ', re.sub(r'<svg.*?</svg>|<[^>]+>', ' ', m.group(0), flags=re.S)).strip() if m else ''


# 1 to 11 March 2026 (Sunday to Wednesday): a holiday, a leave, a late day, a day with no Sign Out; a Friday worked.
php(DAY + """foreach(['01','02','03','04','05','08','10','11'] as $d)$day('2026-03-'.$d); $day('2026-03-09','Vacation',null,null); $day('2026-03-06');
    $day('2026-03-12','Office','13:00:00'); $day('2026-03-15'); $day('2026-03-16','Office','09:00:00',null); $day('2026-03-17');
    $day('2026-01-05'); $wpdb->insert($p.'ews_company_calendar',['event_date'=>'2026-03-04','title'=>'Holiday']); $day('2025-06-01'); $day('2027-01-03');
    $sw=function($at,$dec,$st) use($wpdb,$p){$wpdb->insert($p.'ews_schedule_swaps',['requester_employee_id'=>%d+1,'target_employee_id'=>%d,'work_date'=>substr($at,0,10),'requester_status'=>'Office','target_status'=>'WFH','status'=>$st,'requested_by'=>1,'created_at'=>$at,'responded_at'=>$at,'decided_at'=>$dec]);};
    $sw('2025-05-01 10:00:00',null,'Accepted'); $sw('2026-05-01 10:00:00',null,'Accepted'); $sw('2025-12-31 10:00:00','2026-01-02 09:00:00','Approved'); $sw('2026-06-01 10:00:00',null,'Rejected'); $sw('2026-12-31 10:00:00','2027-01-02 09:00:00','Approved');
    $a=function($slug,$y) use($wpdb,$p){$wpdb->insert($p.'ews_employee_achievements',['employee_id'=>%d,'achievement_id'=>(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ews_achievements WHERE slug=%%s",$slug)),'earned_at'=>$y.'-04-01 10:00:00','metric_value'=>1,'period'=>$y]);};
    $a('attendance-5','2026'); $a('swap-1','2026'); $a('attendance-10','2025');""" % (eid, eid, eid))

at('2027-01-03')
check('off: no button, no card, nothing saved', button() == '' and card() == '' and meta() == '')
st, page, _ = adm.req(PAGE)
check('the switch is on the Achievements page, off, with its dates', 'name="achievements_year_card"' in page and not re.search(r'name="achievements_year_card"[^>]*checked', page) and re.search(r'(Next: the year \d{4}, from|Now: the year \d{4}, until) ', page) is not None)
n = re.search(r'name="_wpnonce" value="([^"]+)"', [f for f in re.findall(r'<form.*?</form>', page, re.S) if 'ews_achievements_settings_save' in f][0]).group(1)
adm.post('ews_achievements_settings_save', _wpnonce=n, achievements_enabled=1, achievements_year_card=1)
check('a form that does not show it leaves it alone', php("echo get_option('ews_achievements_year_card')?'1':'0';") == '0')
adm.post('ews_achievements_settings_save', _wpnonce=n, achievements_enabled=1, year_card_shown=1, achievements_year_card=1)
check('...and it can be turned on, audited', php("echo get_option('ews_achievements_year_card')?'1':'0';") == '1' and int(q("SELECT COUNT(*) c FROM {p}ews_audit_log WHERE action='achievement_year_card_update'")[0]['c']) >= 1)

at('2026-12-31')
check('on, 31 December: nothing yet', button() == '' and card() == '' and meta() == '')
at('2027-01-03')
check('another page than the Dashboard has no button and saves nothing', button(path='/app/?ews_view=schedule') == '' and meta() == '')
req = urllib.request.Request('http://127.0.0.1:8080' + HOME, headers={'Sec-Purpose': 'prefetch;prerender'})
body = emp.op.open(req).read().decode()
check('a page fetched ahead by the browser saves nothing', 'wfo-yr-fab' in body and meta() == '')
b = button()
check('the first Dashboard of the new year: a button to the card', b.endswith('ews_view=profile#wfo-year') and meta() == '2026|2027-01-03|open', (b, meta()))
check('...still there the same day', button() != '')
at('2027-01-04')
check('...and gone the day after', button() == '' and meta() == '2026|2027-01-03|open', meta())
c = card()
# Present: 1 2 3 5 8 10 11 12 15 16 17 March and 5 January (not the 4th, a holiday; not the 6th, a Friday; not the leave). Streak: 5 January (nothing planned after it until March), 1 2 3 5 8 10 11 March.
check('the card: days present as in the reports, the longest streak by the new rules, the swaps and badges of the year', 'Your 2026' in c and '12 days present' in c and 'Longest streak 8 days' in c and 'Helped a colleague 2 times' in c
      and re.search(r'Badges 2 .*Team Player', c) is not None and 'Consistency' not in c and 'Thank you for a full year.' in c and 'Season' not in c and 'Since' not in c, c)
check('...is remembered as seen', meta() == '2026|2027-01-04|done', meta())
at('2027-01-05')
card()
check('...once', meta() == '2026|2027-01-04|done' and card() != '' and button() == '', meta())
st, page, _ = emp.req(PROFILE)
check('the card is first on the page, before the picture', 0 < page.index('id="wfo-year"') < page.index('wfo-profile-hero'))
st, page, _ = adm.req('/app/?ews_view=employee&employee_id=%d' % eid)
check('a colleague\'s profile never has it', 'wfo-year' not in page)
php("update_option('ews_achievements_season',1,false); update_option('ews_achievements_season_from',2027,false);")
check('with the season on, it says the new one has started', 'Season 2027 is on.' in card())
at('2027-01-31')
check('still there on 31 January', card() != '')
at('2027-02-01')
check('gone on 1 February', card() == '' and button() == '')

php("$wpdb->query(\"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '%ews_year_card'\");")
at('2027-01-08')
card()
check('someone who opens My Profile first has seen it: no button after', button() == '' and meta() == '2026|2027-01-08|done', meta())
php(DAY + "$day('2026-12-30'); $wpdb->delete($p.'ews_employee_achievements',['employee_id'=>%d]); $wpdb->query(\"DELETE FROM {$p}ews_schedule_swaps\"); $wpdb->query(\"DELETE FROM {$p}ews_time_logs WHERE work_date<'2026-03-10'\"); $wpdb->query(\"DELETE FROM {$p}ews_schedule WHERE work_date<'2026-03-10'\");" % eid)
c = card()
check('someone who started in March: since that day; a figure of 0 is left out; a day corrected afterwards counts at once', 'Since ' in c and 'March 10, 2026' in c and '7 days present' in c and 'Helped' not in c and 'Badges' not in c and 'your work this year' in c, c)
php("$wpdb->query(\"DELETE FROM {$p}ews_time_logs WHERE work_date<'2027-01-01'\"); $wpdb->query(\"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '%ews_year_card'\");")
check('no attendance in the year: no card and no button, and not read again that day', card() == '' and button() == '' and meta() == '2026|2027-01-08|none', meta())
php(DAY + "$day('2026-12-29');")
check('...a day approved since: the button comes the next day', button() == '')
at('2027-01-09')
check('...', button() != '' and meta() == '2026|2027-01-09|open' and '1 day present' in card(), meta())

# The administrator's preview, before January.
at('2026-12-25')
php("delete_option('ews_achievements_year_card'); $wpdb->query(\"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '%ews_year_card'\");")
check('an employee cannot preview', button(path='/app/?wfo_year_preview=1') == '' and card(path=PROFILE + '&wfo_year_preview=1') == '')
A = php("$u=get_user_by('login','admin'); $id=(int)$wpdb->get_var(\"SELECT id FROM {$p}ews_employees WHERE wp_user_id={$u->ID}\"); if(!$id){$wpdb->insert($p.'ews_employees',['name'=>'Year Admin','domain_name'=>'year.admin','wp_user_id'=>$u->ID,'active'=>1]);} echo $id?'there':'made';").splitlines()[-1]
st, page, _ = adm.req(PAGE)
m = re.search(r'href="([^"]*wfo_year_preview=1[^"]*)"', page)
link = m.group(1).replace('&#038;', '&').replace('&amp;', '&') if m else ''
b = button(adm, link[link.index('/app'):] if '/app' in link else '/none')
c = card(adm, b[b.index('/app'):].split('#')[0]) if b else ''
check('the administrator previews it from the Achievements page: the button, then the card, only theirs and nothing saved', 'wfo_year_preview=1' in b and 'only you see it' in c and 'days present' in c
      and int(q("SELECT COUNT(*) c FROM {$wpdb->usermeta} WHERE meta_key LIKE '%%ews_year_card'")[0]['c']) == 0, (link, b, c))
if A == 'made':
    php("$wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name='year.admin'\");")
php("update_option('ews_achievements_year_card',1,false); update_option('ews_feature_achievements',0,false);")
at('2027-01-05')
check('Achievements off: neither the card nor the button', card() == '' and button() == '')

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
