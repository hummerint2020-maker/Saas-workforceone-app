"""Behaviour tests for Attendance Insights' Pulse look in the employee app (3.31.195, docs/tasks/attendance-insights-pulse.md):
the Features switch (off: the page as before), the ring, statuses, arrival bars, the week's cells and their lists, past and
future days, the team filter and department scope, and the today refresh (admin-post.php?action=ews_insights_today):
nonce, permission, day and scope. Same seed as tests/e2e_app_insights.py.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_app_insights_pulse.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site.
"""
import datetime, html, json, os, re, sys, urllib.parse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, d, php, q, results, site_day, use_utc, wp, HERE  # noqa: E402

use_utc()
today = datetime.date.fromisoformat(site_day(300)).isoformat()
DAY = d(-1)
PAGE = '/app/?ews_view=attendance-insights&focus_date=' + DAY
TODAY = '/app/?ews_view=attendance-insights&focus_date=' + today


def seed():
    wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
    out = php("""
        $eid=(int)json_decode(file_get_contents(getenv('S').'/ids.json'))->eid;
        foreach(['ews_time_logs','ews_schedule','ews_company_calendar','ews_teams','ews_team_members','ews_departments'] as $t) $wpdb->query("DELETE FROM {$p}$t");
        update_option('ews_working_days',[0,1,2,3,4,5,6],false);
        update_option('ews_working_hours',['start'=>'08:00','normal_until'=>'17:00','end'=>'17:00'],false); update_option('ews_grace_period',10,false); delete_option('ews_shifts');
        $types=get_option('ews_schedule_types_config'); if(!is_array($types)||!$types){$m=new ReflectionMethod('EWS_Manager_V31_1','default_schedule_types_config');$m->setAccessible(true);$types=$m->invoke(new EWS_Manager_V31_1());}
        $types=array_values(array_filter($types,function($t){return $t['name']!=='Field Visit';}));
        $types[]=['name'=>'Field Visit','requires_sign_in'=>1,'requires_location'=>0,'attendance_rule'=>'attendance','active'=>1,'icon'=>'•','bg_color'=>'#f2f4f7','text_color'=>'#667085','border_color'=>'#e5e7eb'];
        update_option('ews_schedule_types_config',$types,false);
        $wpdb->insert($p.'ews_departments',['name'=>'Ops','code'=>'ops','active'=>1]); $ops=$wpdb->insert_id;
        $wpdb->insert($p.'ews_departments',['name'=>'Sales','code'=>'sales','active'=>1]); $sales=$wpdb->insert_id;
        $mk=function($name,$dep,$tracking=1)use($wpdb,$p){$dn=strtolower(strtok($name,' '));$wpdb->insert($p.'ews_employees',['name'=>$name,'domain_name'=>$dn,'email'=>$dn.'@example.com','active'=>1,'attendance_enabled'=>$tracking,'department_id'=>$dep]);return $wpdb->insert_id;};
        $wpdb->update($p.'ews_employees',['name'=>'Mona Manager','department_id'=>$ops],['id'=>$eid]);
        $ids=['Mona Manager'=>$eid,'Omar Ontime'=>$mk('Omar Ontime',$ops),'Lina Late'=>$mk('Lina Late',$ops),'Vera Vacation'=>$mk('Vera Vacation',$ops),'Uma Untracked'=>$mk('Uma Untracked',$ops,0),
              'Fadi Field'=>$mk('Fadi Field',$ops),'Tarek Trainee'=>$mk('Tarek Trainee',$ops),'Sam Sales'=>$mk('Sam Sales',$sales)];
        $plan=['Omar Ontime'=>'Office','Lina Late'=>'WFH','Vera Vacation'=>'Vacation','Uma Untracked'=>'Office','Fadi Field'=>'Field Visit','Tarek Trainee'=>'Training Course','Sam Sales'=>'Office'];
        $day='%(day)s';
        foreach($plan as $n=>$st) $wpdb->insert($p.'ews_schedule',['employee_id'=>$ids[$n],'work_date'=>$day,'status'=>$st]);
        $td=current_time('Y-m-d');
        foreach(['Omar Ontime'=>'Office','Sam Sales'=>'Office'] as $n=>$st) $wpdb->insert($p.'ews_schedule',['employee_id'=>$ids[$n],'work_date'=>$td,'status'=>$st]);
        $wpdb->insert($p.'ews_time_logs',['employee_id'=>$ids['Omar Ontime'],'user_id'=>1,'work_date'=>$td,'event_type'=>'sign_in','event_at'=>$td.' 00:01:00','scheduled_status'=>'Office']);
        $wpdb->insert($p.'ews_time_logs',['employee_id'=>$ids['Omar Ontime'],'user_id'=>1,'work_date'=>$day,'event_type'=>'sign_in','event_at'=>$day.' 08:05:00','scheduled_status'=>'Office']);
        $wpdb->insert($p.'ews_time_logs',['employee_id'=>$ids['Omar Ontime'],'user_id'=>1,'work_date'=>$day,'event_type'=>'sign_out','event_at'=>$day.' 17:00:00','scheduled_status'=>'Office']);
        $wpdb->insert($p.'ews_time_logs',['employee_id'=>$ids['Lina Late'],'user_id'=>1,'work_date'=>$day,'event_type'=>'sign_in','event_at'=>$day.' 09:30:00','scheduled_status'=>'WFH']);
        $wpdb->insert($p.'ews_teams',['name'=>'Blue Team','manager_employee_id'=>$eid,'department_id'=>$ops,'active'=>1]); $blue=$wpdb->insert_id;
        $wpdb->insert($p.'ews_teams',['name'=>'Red Team','manager_employee_id'=>$ids['Sam Sales'],'department_id'=>$sales,'active'=>1]); $red=$wpdb->insert_id;
        foreach(['Mona Manager','Omar Ontime','Lina Late'] as $n) $wpdb->insert($p.'ews_team_members',['team_id'=>$blue,'employee_id'=>$ids[$n],'active'=>1]);
        $wpdb->insert($p.'ews_team_members',['team_id'=>$red,'employee_id'=>$ids['Sam Sales'],'active'=>1]);
        echo wp_json_encode($ids);
    """ % {'day': DAY})
    return json.loads(out.splitlines()[-1])



def island(page):
    m = re.search(r'<script type="application/json" id="wfo-pulse-data">(.*?)</script>', page, re.S)
    return json.loads(m.group(1)) if m else None


def who(data, key, ids):
    rev = {v: k for k, v in ids.items()}
    return sorted(rev.get(i, str(i)) for i in (data or {}).get('lists', {}).get(key, []))


def refresh(sess, nonce, day=None, team='all'):
    qs = urllib.parse.urlencode({'action': 'ews_insights_today', '_wpnonce': nonce or '', 'day': day or today, 'team': team})
    st, body, _ = sess.req('/wp-admin/admin-post.php?' + qs)
    try:
        return st, json.loads(body)
    except ValueError:
        return st, body


ids = seed()
php("delete_option('ews_feature_insights_pulse');")
adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')

# ---------------------------------------------------------------- off (the default): the page as before
st, page, _ = adm.req(PAGE)
check('off: the page as before', st == 200 and 'Weekly Workforce Overview' in page and 'data-pulse' not in page and 'app-insights-pulse' not in page)
nonce_off = php("wp_set_current_user(1); echo wp_create_nonce('ews_insights_today');").splitlines()[-1]
st, r = refresh(adm, nonce_off)
check('off: the refresh answers 404 "off"', st == 404 and isinstance(r, dict) and r.get('data', {}).get('reason') == 'off', (st, r))

# ---------------------------------------------------------------- on: a past day
php("update_option('ews_feature_insights_pulse',1,false);")
st, page, _ = adm.req(PAGE)
data = island(page)
check('on: the Pulse look, not the old one', st == 200 and 'data-pulse' in page and 'Weekly Workforce Overview' not in page and 'app-insights-pulse' in page and data is not None)
check('the ring counts everyone expected to sign in (4), 2 of them signed in', 'of 4 signed in' in page and re.search(r'wfo-pulse-ringtext"><b>2</b>', page) is not None)
check('...On time, Late and Absent', (who(data, 'st:Present', ids), who(data, 'st:Late', ids), who(data, 'st:Absent', ids)) == (['Omar Ontime'], ['Lina Late'], ['Fadi Field', 'Sam Sales']),
      (who(data, 'st:Present', ids), who(data, 'st:Late', ids), who(data, 'st:Absent', ids)))
check('...a past day: no "not signed in yet", no refresh', 'st:Pending"' not in page.split('wfo-pulse-statuses')[1].split('</ul>')[0] and 'data-pulse-refresh' not in page and 'data-live' not in page)
check('On leave lists the person on leave', who(data, 'st:Leave', ids) == ['Vera Vacation'], who(data, 'st:Leave', ids))
check('No sign-out after the shift: who signed in and never out', who(data, 'st:Missing', ids) == ['Lina Late'], who(data, 'st:Missing', ids))
check('the arrival bars: 08:00 and 09:30, with the empty ones between', who(data, 'bar:480', ids) == ['Omar Ontime'] and who(data, 'bar:570', ids) == ['Lina Late']
      and data['lists'].get('bar:510') == [] and data['lists'].get('bar:540') == [], {k: v for k, v in data['lists'].items() if k.startswith('bar:')})
check('...a late bar is labelled for screen readers', 'aria-label="09:30–10:00: 0 on time, 1 late"' in page)
check('the week\'s cell lists the planned people', who(data, 'cell:%s:Office' % DAY, ids) == ['Omar Ontime', 'Sam Sales'], who(data, 'cell:%s:Office' % DAY, ids))
check('...Training Course is a business trip, a custom type is Other', who(data, 'cell:%s:Business Trip' % DAY, ids) == ['Tarek Trainee'] and who(data, 'cell:%s:Other' % DAY, ids) == ['Fadi Field'])
check('an employee without attendance tracking is left out', 'Uma Untracked' not in page)
check('the people carry their Sign In time and lateness', data['people'][str(ids['Lina Late'])]['in'] == '09:30' and data['people'][str(ids['Lina Late'])]['l'] == 90, data['people'].get(str(ids['Lina Late'])))
check('a name opens the profile for an admin', 'ews_view=employee' in data.get('profile', ''), data.get('profile'))

st, page, _ = adm.req(PAGE + '&team=Blue+Team')
data = island(page)
check('the team filter keeps the team only', who(data, 'st:Absent', ids) == [] and 'Sam Sales' not in page, who(data, 'st:Absent', ids))

st, page, _ = adm.req('/app/?ews_view=attendance-insights&focus_date=' + d(1))
check('a future day: the planned number, no ring, no chart', 'wfo-pulse-ring' not in page and 'expected to sign in' in page and 'When people arrived' not in page)

# ---------------------------------------------------------------- today and the refresh
st, page, _ = adm.req(TODAY)
nonce = re.search(r'data-nonce="([^"]+)"', page).group(1)
check('today: live, with the refresh button', 'data-live="1"' in page and 'data-pulse-refresh' in page)
st, r = refresh(adm, nonce)
ok = st == 200 and isinstance(r, dict) and r.get('success')
check('the refresh answers today\'s ring and lists', ok and 'data-pulse-today' in r['data']['html'] and str(ids['Omar Ontime']) in json.dumps(r['data']['lists'].get('st:Present', [])), (st, str(r)[:300]))
check('...today only: no week cells', ok and not any(k.startswith('cell:') for k in r['data']['lists']))
st, r = refresh(adm, nonce, day=d(-1))
check('another day is refused (409 "day")', st == 409 and r.get('data', {}).get('reason') == 'day', (st, r))
st, r = refresh(adm, 'bad')
check('a bad nonce is refused (403)', st == 403 and r.get('data', {}).get('reason') == 'nonce', (st, r))

uid = q("SELECT wp_user_id FROM {p}ews_employees WHERE id=%d" % ids['Mona Manager'])[0]['wp_user_id']
st, page, _ = emp.req(TODAY)
check('an employee without the permission does not get the page', 'data-pulse' not in page)
php("$u=new WP_User(%s); $u->add_cap('ews_view_reports');" % uid)
st, page, _ = emp.req(TODAY)
enonce = re.search(r'data-nonce="([^"]+)"', page).group(1) if 'data-nonce=' in page else ''
st, r = refresh(emp, enonce)
people = r.get('data', {}).get('people', {}) if isinstance(r, dict) else {}
check('a department manager\'s refresh: their department only', st == 200 and str(ids['Omar Ontime']) in people and str(ids['Sam Sales']) not in people, (st, list(people)[:10]))
php("$u=new WP_User(%s); $u->remove_cap('ews_view_reports');" % uid)
st, r = refresh(emp, enonce)
check('...without the permission any more: refused (403 "access")', st == 403 and r.get('data', {}).get('reason') == 'access', (st, r))

# ---------------------------------------------------------------- off again
php("delete_option('ews_feature_insights_pulse');")
st, page, _ = adm.req(PAGE)
check('off again: the old page', 'Weekly Workforce Overview' in page and 'data-pulse' not in page)

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
