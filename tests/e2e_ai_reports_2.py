"""Behaviour tests for AI on reports, part 2: requests and the attendance schedule (3.31.175, docs/tasks/ai-reports-2.md).

HTTP on a real site with a fake Google (tests/e2e_ai_reports_mu.php). Pins: with the two sub-switches off, call 1 is exactly as in
3.31.172 (no new query, period, field or chip) and a stale pick of a new query is refused; the Features sub-switches save; requests:
the counts equal the Requests Hub's, people with a threshold, overdue with whom (an approver, a substitute "for", the administrators),
a request with no approval level never overdue; the schedule: who is in the office on a day, then the names, office days next week
(not planned days count as not set), the plan against attendance (a home day signed in at a branch counts as came when not
planned; the place is never sent), the changes to a final week (an edit by an administrator, a swap, a leave, with from and to),
the future refused before anything is computed; privacy: never reasons, notes, emails or logins; a manager: their department only.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_ai_reports_2.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site.
"""
import atexit, base64, datetime, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results, today, wp, HERE  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))

# Weeks run Sunday to Saturday here (every day a working day).
SUNDAY = today - datetime.timedelta(days=(today.weekday() + 1) % 7)
DAY = (SUNDAY - datetime.timedelta(days=6)).isoformat()             # Monday of last week
NEXT_SUN = (SUNDAY + datetime.timedelta(days=7)).isoformat()
THIS_DAY = SUNDAY.isoformat()                                       # this week's Sunday (for the final-week changes)
KEY = 'AQ.TEST_' + 'r' * 40

ids = json.loads(php("""
    $eid=(int)json_decode(file_get_contents(getenv('S').'/ids.json'))->eid;
    foreach(['ews_time_logs','ews_schedule','ews_company_calendar','ews_departments','ews_teams','ews_team_members','ews_audit_log','ews_leave_requests','ews_overtime_requests',
             'ews_early_leave_requests','ews_schedule_swaps','ews_approval_requests','ews_approval_steps','ews_leave_schedule_snapshots'] as $t) if($wpdb->get_var("SHOW TABLES LIKE '{$p}$t'")) $wpdb->query("DELETE FROM {$p}$t");
    foreach(['ews_feature_ai_reports','ews_feature_ai_summary','ews_ai_reports','ews_ai_usage','ews_ai_summaries','ews_planner_gemini_key','ews_planner_gemini_model','ews_e2e_ai_queue','ews_e2e_ai_log',
             'ews_schedule_types_config','ews_shifts','ews_feature_week_lock','ews_week_lock','ews_approval_overdue','ews_feature_overtime','ews_office_minimum'] as $o) delete_option($o);
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%%ews\\_ai\\_chat%%'");
    $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '%%ews_ai_uses'");
    update_option('ews_working_days',[0,1,2,3,4,5,6],false);
    update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'11:00','end'=>'17:00'],false); update_option('ews_grace_period',10,false);
    update_option('ews_feature_overtime',1,false); update_option('ews_feature_hub_reports',1,false);   // the Requests answer links to the Hub's Reports tab
    $wpdb->query("UPDATE {$p}ews_employees SET active=0 WHERE id<>$eid");
    $wpdb->insert($p.'ews_departments',['name'=>'Ops','code'=>'ops','active'=>1]); $ops=$wpdb->insert_id;
    $wpdb->insert($p.'ews_departments',['name'=>'Sales','code'=>'sales','active'=>1]); $sales=$wpdb->insert_id;
    $wpdb->update($p.'ews_employees',['name'=>'Mona Manager','department_id'=>$ops,'active'=>1,'attendance_enabled'=>1,'email'=>'mona.secret@example.com'],['id'=>$eid]);
    $mk=function($name,$dep)use($wpdb,$p){$dn='login_'.strtolower(strtok($name,' '));$wpdb->insert($p.'ews_employees',['name'=>$name,'domain_name'=>$dn,'email'=>$dn.'.secret@example.com','active'=>1,'attendance_enabled'=>1,'department_id'=>$dep]);return $wpdb->insert_id;};
    $ids=['mona'=>$eid,'omar'=>$mk('Omar Ontime',$ops),'lina'=>$mk('Lina Late',$ops),'ali'=>$mk('Ali Absent',$ops),'sam'=>$mk('Sam Sales',$sales)];
    $uid=(int)get_user_by('login','emp1')->ID; $admin=(int)get_user_by('login','admin')->ID;
    $loc=(int)$wpdb->get_var("SELECT id FROM {$p}ews_locations ORDER BY is_default DESC,id LIMIT 1");
    if(!$loc){$wpdb->insert($p.'ews_locations',['name'=>'HQ','active'=>1,'is_default'=>1]);$loc=(int)$wpdb->insert_id;}
    // Last week's Monday: Mona, Omar, Lina in the office; Ali absent; Sam at home, but signed in at a branch.
    $day='%(day)s';
    foreach(['mona'=>'Office','omar'=>'Office','lina'=>'Office','ali'=>'Office','sam'=>'WFH'] as $k=>$st) $wpdb->insert($p.'ews_schedule',['employee_id'=>$ids[$k],'work_date'=>$day,'status'=>$st]);
    $log=function($k,$type,$time,$at=0)use($wpdb,$p,$ids,$day){$wpdb->insert($p.'ews_time_logs',['employee_id'=>$ids[$k],'user_id'=>1,'work_date'=>$day,'event_type'=>$type,'event_at'=>$day.' '.$time,'scheduled_status'=>'Office','location_id'=>$at?:null]);};
    foreach(['mona'=>'09:00:00','omar'=>'09:05:00','lina'=>'09:40:00'] as $k=>$t){$log($k,'sign_in',$t,$loc);$log($k,'sign_out','17:00:00');}
    $log('sam','sign_in','09:10:00',$loc);$log('sam','sign_out','17:00:00');
    // Next Sunday: Mona and Omar in the office, Lina at home, Ali on leave, Sam not planned.
    foreach(['mona'=>'Office','omar'=>'Office','lina'=>'WFH','ali'=>'Vacation'] as $k=>$st) $wpdb->insert($p.'ews_schedule',['employee_id'=>$ids[$k],'work_date'=>'%(next)s','status'=>$st]);
    // Requests this month (reasons and notes that must never be sent).
    $now=current_time('mysql');
    $lt=(int)$wpdb->get_var("SELECT id FROM {$p}ews_leave_types ORDER BY id LIMIT 1");
    $leave=function($emp,$status)use($wpdb,$p,$lt,$uid,$now){$wpdb->insert($p.'ews_leave_requests',['employee_id'=>$emp,'leave_type_id'=>$lt,'start_date'=>'2030-01-05','end_date'=>'2030-01-05','requested_days'=>1,'reason'=>'SECRET_REASON','status'=>$status,'requested_by'=>$uid,'requested_at'=>$now]);return (int)$wpdb->insert_id;};
    $ot=function($emp,$status)use($wpdb,$p,$uid,$now){$wpdb->insert($p.'ews_overtime_requests',['employee_id'=>$emp,'overtime_date'=>current_time('Y-m-d'),'start_time'=>'18:00:00','end_time'=>'19:00:00','requested_minutes'=>60,'status'=>$status,'requested_by'=>$uid,'requested_at'=>$now]);return (int)$wpdb->insert_id;};
    $l_omar=$leave($ids['omar'],'Pending'); $l_lina=$leave($ids['lina'],'Pending'); $l_sam=$leave($ids['sam'],'Pending'); $l_mona=$leave($ids['mona'],'Pending');
    $leave($ids['omar'],'Approved');
    foreach(['Pending','Approved','Approved','Rejected'] as $s) $ot($ids['omar'],$s);
    $ot($ids['lina'],'Approved');
    $wpdb->insert($p.'ews_early_leave_requests',['employee_id'=>$ids['ali'],'work_date'=>current_time('Y-m-d'),'leave_minutes'=>30,'status'=>'Pending','requested_by'=>$uid,'requested_at'=>$now]);
    // The open approval levels: Omar's with Mona (40 days), Lina's with Omar for Mona (40 days), Sam's with the administrators (40 days), Mona's own just now.
    $wf=(int)$wpdb->get_var("SELECT id FROM {$p}ews_approval_workflows WHERE workflow_key='vacation'");
    $long=date('Y-m-d H:i:s',strtotime($now)-40*86400);
    $open=function($leave,$emp,$step)use($wpdb,$p,$wf,$now){$wpdb->insert($p.'ews_approval_requests',['workflow_id'=>$wf,'entity_type'=>'leave','entity_id'=>$leave,'requester_employee_id'=>$emp,'status'=>'WAITING_LEVEL_1','current_step'=>1,'created_at'=>$now]);
        $wpdb->insert($p.'ews_approval_steps',array_merge(['approval_request_id'=>(int)$wpdb->insert_id,'step_order'=>1,'resolver_type'=>'LEVEL_1','status'=>'PENDING'],$step));};
    $open($l_omar,$ids['omar'],['approver_employee_id'=>$ids['mona'],'approver_wp_user_id'=>$uid,'pending_since'=>$long]);
    $open($l_lina,$ids['lina'],['approver_employee_id'=>$ids['omar'],'approver_wp_user_id'=>$admin,'for_employee_id'=>$ids['mona'],'pending_since'=>$long]);
    $open($l_sam,$ids['sam'],['approver_employee_id'=>null,'approver_wp_user_id'=>null,'rerouted'=>1,'pending_since'=>$long]);
    $open($l_mona,$ids['mona'],['approver_employee_id'=>$ids['omar'],'approver_wp_user_id'=>$admin,'pending_since'=>$now]);
    // Changes to this week after it became final (the Audit Log rows the week lock writes): an administrator's edit, a swap, a leave.
    $wpdb->insert($p.'ews_schedule_swaps',['requester_employee_id'=>$ids['lina'],'target_employee_id'=>$ids['omar'],'work_date'=>'%(this)s','requester_status'=>'Office','target_status'=>'WFH','status'=>'Approved','requested_by'=>$uid,'created_at'=>$now]);$sw=(int)$wpdb->insert_id;
    $l_ali=$leave($ids['ali'],'Approved');
    $wpdb->insert($p.'ews_leave_schedule_snapshots',['leave_request_id'=>$l_ali,'employee_id'=>$ids['ali'],'work_date'=>'%(this)s','had_schedule'=>1,'status'=>'WFH']);
    $a=function($user,$action,$emp,$details)use($wpdb,$p,$now){$wpdb->insert($p.'ews_audit_log',['user_id'=>$user,'action'=>$action,'entity'=>'employee','entity_id'=>$emp,'details'=>$details,'created_at'=>$now]);};
    $a($admin,'schedule_locked_edit',$ids['omar'],'%(this)s | grid | Office → WFH (final week)');
    $a($admin,'schedule_locked_edit',$ids['mona'],'%(this)s | single | WFH → WFH (final week)');           // nothing changed: left out
    $a($admin,'schedule_locked_by_swap',$ids['lina'],'swap #'.$sw.' | %(this)s (final week)');
    $a($admin,'schedule_locked_by_leave',$ids['ali'],'leave #'.$l_ali.' | %(this)s (final week)');
    $a($admin,'schedule_locked_by_leave',$ids['sam'],'leave #999 | %(this)s (final week)');
    $a($admin,'schedule_locked_refused',0,'2 day(s) not saved (grid): the week is final');
    echo wp_json_encode($ids+['ops'=>$ops,'sales'=>$sales,'uid'=>$uid]);
""" % {'day': DAY, 'next': NEXT_SUN, 'this': THIS_DAY}).splitlines()[-1])
php("$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); copy('%s',$d.'/ews-e2e-ai-mu.php');" % os.path.join(HERE, 'e2e_ai_reports_mu.php'))
atexit.register(lambda: php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-ai-mu.php');"))
# The rows this suite seeded leave nothing behind for the suites after it: open approval levels on the administrator would put a
# count on their My approvals (e2e_layout.py reads the menu), and the requests would show in other suites' lists.
atexit.register(lambda: php("""foreach(['ews_approval_requests','ews_approval_steps','ews_leave_requests','ews_overtime_requests','ews_early_leave_requests','ews_schedule_swaps','ews_leave_schedule_snapshots'] as $t)
    if($wpdb->get_var("SHOW TABLES LIKE '{$p}$t'")) $wpdb->query("DELETE FROM {$p}$t");
    $wpdb->query("DELETE FROM {$p}ews_audit_log WHERE action LIKE 'schedule\\_locked\\_%'");
    foreach(['ews_feature_week_lock','ews_feature_overtime','ews_feature_hub_reports'] as $o) delete_option($o);"""))

adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
REP = '/app/?ews_view=reports'
FEAT = '/wp-admin/admin.php?page=ews31-features'


def reply(obj, status=200):
    return {'status': status, 'body': json.dumps({'candidates': [{'finishReason': 'STOP', 'content': {'parts': [{'text': json.dumps(obj)}]}}]})}


def queue(*items):
    php("update_option('ews_e2e_ai_queue',json_decode(base64_decode('%s'),true),false); update_option('ews_e2e_ai_log',[],false);" % base64.b64encode(json.dumps(list(items)).encode()).decode())


def sent():
    out = php("echo wp_json_encode(get_option('ews_e2e_ai_log',[]));").splitlines()
    return json.loads(out[-1]) if out else []


def data_of(req):
    return json.loads(json.loads(req['body'])['contents'][0]['parts'][0]['text'])


def form_nonce(page, action):
    for f in re.findall(r'<form.*?</form>', page, re.S):
        if 'name="action" value="%s"' % action in f:
            m = re.search(r'name="_wpnonce" value="([^"]+)"', f)
            if m:
                return m.group(1)
    return None


def ask(sess, text):
    n = form_nonce(sess.req(REP)[1], 'ews_ai_ask')
    st, body, _ = sess.req('/wp-admin/admin-post.php', {'action': 'ews_ai_ask', '_wpnonce': n or 'x', 'text': text, 'ajax': '1'})
    try:
        return st, json.loads(body)
    except ValueError:
        return st, {'raw': body[:200]}


def features(**extra):
    pg = adm.req(FEAT)[1]
    data = {'_wpnonce': form_nonce(pg, 'ews31_features_save'), 'schedule_planner_present': 1, 'sp_office_days': '3', 'sp_prefs': 1, 'sp_rotation': 1,
            'ai_reports_present': 1, 'ai_reports_enabled': 1, 'ai_per_user_day': '100', 'ai_site_day': '500', 'ai_summary_hour': '7',
            'overtime_enabled': 1, 'hub_reports_enabled': 1}   # the form saves every switch: these two stay on (overtime is a kind; the Hub link)
    data.update(extra)
    return adm.post('ews31_features_save', **data)


def asked(sess, text, pick, words='Here are the numbers.'):
    queue(reply(pick), reply({'answer': words}))
    st, j = ask(sess, text)
    log = sent()
    d1, d2 = (data_of(log[0]), data_of(log[1])) if len(log) == 2 else ((data_of(log[0]) if log else {}), {})
    return j, d1, d2, log


def picks(log):
    p = json.loads(log[0]['body'])['generationConfig']['responseSchema']['properties'] if log else {}
    return {k: p.get(k, {}).get('enum', []) for k in ('query', 'kind')}


# ------------------------------------------------------------------ the sub-switches off
features(sp_gemini_key=KEY)
j, d1, d2, log = asked(adm, 'Attendance last week', {'query': 'attendance_totals', 'metric': 'attendance_rate', 'period': 'custom', 'start': DAY, 'end': DAY})
body1 = json.loads(log[0]['body']) if log else {}
sys_text = json.dumps(body1.get('systemInstruction', body1.get('system_instruction', '')))
check('off: answered as before', j.get('code') == 'ai_ok', j.get('code'))
check('off: call 1 offers no new query, period or field', set(picks(log)['query']) == {'attendance_totals', 'attendance_people', 'attendance_trend', 'leave_totals', 'leave_people', 'none'}
      and 'next_week' not in json.dumps(body1) and '"kind"' not in json.dumps(body1.get('generationConfig', {})) and 'requests_' not in sys_text.replace('pending_requests', '').replace('approved_requests', ''), picks(log)['query'])   # 3.31.191: the examples name leave's pending_requests
check('off: the box has the 3.31.172 chips and text', 'Which requests are overdue' not in j.get('html', '') and 'requests and the schedule' not in j.get('html', ''))
queue(reply({'query': 'requests_overdue'}))
st, j = ask(adm, 'Which requests are overdue?')
check('off: a stale pick of a new query is refused, nothing computed', j.get('code') == 'ai_scope' and len(sent()) == 1, j.get('code'))

# ------------------------------------------------------------------ Features
st, qs, _ = features(ai_requests_enabled=1, ai_schedule_enabled=1)
saved = json.loads(php("echo wp_json_encode(get_option('ews_ai_reports'));").splitlines()[-1])
check('Features: the two sub-switches saved, the rest at defaults not stored', saved == {'per_user_day': 100, 'site_day': 500, 'requests': 1, 'schedule': 1}, saved)
fp = adm.req(FEAT)[1]
check('...shown checked, with the new lines on what is sent', re.search(r'name="ai_requests_enabled" value="1"\s+checked=', fp) is not None and 'Requests (when on)' in fp, '')
pg = adm.req(REP)[1]
check('...the box: the new chips', 'Which requests are overdue, and with whom?' in pg and 'Who is in the office on Sunday?' in pg, '')

# ------------------------------------------------------------------ requests
j, d1, d2, log = asked(adm, 'How many requests this month?', {'query': 'requests_totals', 'period': 'this_month', 'group_by': 'kind'})
groups = {r['name']: r for r in d2.get('rows', [])}
check('requests: call 1 offers the requests queries and the kinds that are on', 'requests_overdue' in picks(log)['query'] and 'overtime' in picks(log)['kind'], picks(log)['query'])
check('...counts by kind, as the Hub counts them', groups.get('leave', {}).get('all') == 6 and groups.get('leave', {}).get('waiting') == 4 and groups.get('overtime', {}).get('all') == 5
      and groups.get('overtime', {}).get('approved') == 3 and groups.get('early_leave', {}).get('waiting') == 1 and groups.get('shift_swap', {}).get('approved') == 1, groups)
hub = json.loads(php("$f=['types'=>['leave','legacy_vacation','leave_cancellation','overtime','early_leave','shift_swap','correction'],'from'=>current_time('Y-m-01'),'to'=>current_time('Y-m-d'),'employee'=>0,'department'=>0,'status'=>0];"
                     "$n=0;foreach((new \\WorkforceOne\\Requests\\Data\\WordPressHubReportQuery($wpdb,''))->counts($f,current_time('Y-m-d')) as $t=>$x)$n+=array_sum($x);echo $n;").splitlines()[-1] or 0)
check('...the totals equal the Hub\'s counts (13)', d2.get('totals', {}).get('all') == 13 == hub, (d2.get('totals'), hub))
j, d1, d2, log = asked(adm, 'Who has more than 3 overtime requests this month?', {'query': 'requests_people', 'period': 'this_month', 'kind': 'overtime', 'metric': 'all', 'op': 'gt', 'value': 3})
check('people: Omar with 4 overtime requests, nobody else', [(r['name'], r['all']) for r in d2.get('rows', [])] == [('Omar Ontime', 4)], d2.get('rows'))

j, d1, d2, log = asked(adm, 'Which requests are overdue, and with whom?', {'query': 'requests_overdue', 'metric': 'overdue'})
rows = {r['name']: r for r in d2.get('rows', [])}
check('overdue: three, the oldest first, Mona\'s own (just now) not overdue', set(rows) == {'Omar Ontime', 'Lina Late', 'Sam Sales'} and d2.get('totals', {}).get('overdue') == 3 and d2['totals'].get('waiting') == 4, d2.get('rows'))
check('...with whom: an approver, a substitute for the manager away, the administrators', rows.get('Omar Ontime', {}).get('approver') == 'Mona Manager'
      and (rows.get('Lina Late', {}).get('approver'), rows.get('Lina Late', {}).get('for')) == ('Omar Ontime', 'Mona Manager') and rows.get('Sam Sales', {}).get('administrators') is True, rows)
check('...the early leave and the overtime with no approval level: never overdue, waiting with no deadline', d2.get('totals', {}).get('waiting_without_deadline') == 2, d2.get('totals'))
h = j.get('html', '')
check('...the list shows "for" and Administrators, with the phone labels', 'Omar Ontime for Mona Manager' in h and 'Administrators' in h and 'data-label="Waiting with"' in h and 'Open Requests' in h, '')
blob = json.dumps([r['body'] for r in log])
check('...never sent: reasons, emails, logins, ids', 'SECRET_REASON' not in blob and 'secret@example.com' not in blob and 'login_' not in blob and '"approver_employee_id"' not in blob, '')

# ------------------------------------------------------------------ the schedule
j, d1, d2, log = asked(adm, 'Who is in the office next Sunday?', {'query': 'schedule_day', 'weekday': 'sunday', 'period': 'next_week'})
t = d2.get('totals', {})
check('a day: next Sunday, 2 office, 1 home, 1 leave, 1 not set, 40%', d2.get('period', {}).get('start') == NEXT_SUN and (t.get('office'), t.get('home'), t.get('leave'), t.get('not_set'), t.get('office_share')) == (2, 1, 1, 1, 40), (d2.get('period'), t))
j, d1, d2, log = asked(adm, 'Who are they?', {'query': 'schedule_day', 'date': NEXT_SUN, 'category': 'office'})
check('...then the names', [r['name'] for r in d2.get('rows', [])] == ['Mona Manager', 'Omar Ontime'], d2.get('rows'))
check('...the follow-up carried the earlier question', [e['question'] for e in d1.get('earlier', [])][-1:] == ['Who is in the office next Sunday?'], d1.get('earlier'))
j, d1, d2, log = asked(adm, 'Who has fewer than 3 office days next week?', {'query': 'schedule_people', 'period': 'next_week', 'metric': 'office_days', 'op': 'lt', 'value': 3})
sam = [r for r in d2.get('rows', []) if r['name'] == 'Sam Sales']
check('office days next week: everyone under 3, Sam\'s 7 days not set', len(d2.get('rows', [])) == 5 and sam and sam[0]['not_set_days'] == 7 and sam[0]['office_days'] == 0, d2.get('rows'))

j, d1, d2, log = asked(adm, 'Last week: who came when not planned?', {'query': 'schedule_vs_attendance', 'period': 'custom', 'start': DAY, 'end': DAY, 'metric': 'came_unplanned'})
t = d2.get('totals', {})
check('plan against attendance: 3 came, 1 absent, Sam came on a home day signed in at a branch', (t.get('planned_office_present'), t.get('planned_office_absent'), t.get('came_unplanned')) == (3, 1, 1)
      and [(r['name'], r['planned']) for r in d2.get('rows', [])] == [('Sam Sales', 'home')], (t, d2.get('rows')))
blob = json.dumps([r['body'] for r in log])
check('...the sign-in times are never sent', '09:10' not in blob and '09:05' not in blob, '')

j, d1, d2, log = asked(adm, 'What changed in this week after it became final?', {'query': 'schedule_changes', 'period': 'this_week'})
check('changes while the week lock is off: refused', j.get('code') == 'ai_no_lock' and len(log) == 1, j.get('code'))
php("update_option('ews_feature_week_lock',1,false);")
j, d1, d2, log = asked(adm, 'What changed in this week after it became final?', {'query': 'schedule_changes', 'period': 'this_week'})
ch = {r['name']: r for r in d2.get('rows', [])}
check('changes: the admin\'s edit, the swap and the leave, with from and to; the same-status edit left out', set(ch) == {'Omar Ontime', 'Lina Late', 'Ali Absent', 'Sam Sales'}
      and (ch['Omar Ontime']['from'], ch['Omar Ontime']['to'], ch['Omar Ontime']['how']) == ('Office', 'WFH', 'edit')
      and (ch['Lina Late']['from'], ch['Lina Late']['to']) == ('Office', 'WFH') and (ch['Ali Absent']['from'], ch['Ali Absent']['to']) == ('WFH', 'Vacation')
      and (ch['Sam Sales']['from'], ch['Sam Sales']['to']) == ('', 'Vacation'), ch)
check('...totals: 4 changes, 3 by requests, 1 by an edit', d2.get('totals') == {'changes': 4, 'people': 4, 'by_requests': 3, 'by_edits': 1}, d2.get('totals'))

# The future: refused before anything is computed or sent again.
for name, pick, code in [('attendance next week', {'query': 'attendance_totals', 'metric': 'attendance_rate', 'period': 'next_week'}, 'ai_future'),
                         ('"none" with the reason future', {'query': 'none', 'reason': 'future'}, 'ai_future'),
                         ('the schedule after next week', {'query': 'schedule_day', 'date': (SUNDAY + datetime.timedelta(days=30)).isoformat()}, 'ai_future'),
                         ('requests next week', {'query': 'requests_totals', 'period': 'next_week'}, 'ai_future')]:
    queue(reply(pick))
    st, j = ask(adm, 'Who will be late next week?')
    check('the future refused: ' + name, j.get('code') == code and len(sent()) == 1 and 'only tell you what is in the schedule' in j.get('html', ''), j.get('code'))

# ------------------------------------------------------------------ a manager
uid = ids['uid']
php("$u=new WP_User(%s); $u->add_cap('ews_view_reports'); $u->add_cap('ews_ai_reports_ask');" % uid)
j, d1, d2, log = asked(emp, 'Which requests are overdue?', {'query': 'requests_overdue', 'metric': 'overdue'})
check('a manager: overdue in their own department only', {r['name'] for r in d2.get('rows', [])} == {'Omar Ontime', 'Lina Late'} and 'Sam Sales' not in json.dumps(d2), d2.get('rows'))
j, d1, d2, log = asked(emp, 'Who is in the office next Sunday?', {'query': 'schedule_day', 'date': NEXT_SUN, 'category': 'not_set'})
check('...the schedule of their department only', d2.get('rows', []) == [] and d2.get('totals', {}).get('people') == 4, (d2.get('rows'), d2.get('totals')))
php("$u=new WP_User(%s); $u->remove_cap('ews_ai_reports_ask'); $u->remove_cap('ews_view_reports');" % uid)

# ------------------------------------------------------------------ the sub-switches off again
features()
check('off again: the sub-switches cleared', json.loads(php("echo wp_json_encode(get_option('ews_ai_reports',[]));").splitlines()[-1]) == {'per_user_day': 100, 'site_day': 500})
php("delete_option('ews_feature_week_lock'); delete_option('ews_feature_ai_reports'); delete_option('ews_ai_reports'); delete_option('ews_planner_gemini_key'); delete_option('ews_feature_overtime'); delete_option('ews_feature_hub_reports');")

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
