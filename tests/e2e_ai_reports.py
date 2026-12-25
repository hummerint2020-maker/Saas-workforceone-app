"""Behaviour tests for AI on reports (3.31.172, docs/tasks/ai-reports.md), HTTP on a real site with a fake Google.

Pins: off, nothing shows, the actions refuse and nothing is sent (the Roles page as before); the Features section (validated, the
summary's hourly tick only while on, the two permissions appear); a question: call 1 picks a query, the plugin computes it from its
own report (the same numbers as the Attendance Summary), call 2's words kept only when every number was sent, else the table only;
what is sent (names and numbers; never emails, logins or ids; the key only in its header); a pick outside the person's scope, an
unknown field or "none" refused; Google's refusals; the daily limits stop a question before Google; the conversation (the earlier
questions are sent with a follow-up; Clear the conversation); a manager is held to their own department; without the permission
nothing shows; the weekly summary (written by the tick, totals only, the Dashboard never calls Google, Write again once a day).

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_ai_reports.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site.
"""
import atexit, base64, datetime, html, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results, today, wp, HERE  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))

# A day of last week (weeks run Sunday to Saturday here: every day is a working day).
SUNDAY = today - datetime.timedelta(days=(today.weekday() + 1) % 7)
DAY = (SUNDAY - datetime.timedelta(days=6)).isoformat()
KEY = 'AQ.TEST_' + 'r' * 40

ids = json.loads(php("""
    $eid=(int)json_decode(file_get_contents(getenv('S').'/ids.json'))->eid;
    foreach(['ews_time_logs','ews_schedule','ews_company_calendar','ews_departments','ews_break_sessions','ews_teams','ews_team_members','ews_audit_log','ews_leave_requests'] as $t) $wpdb->query("DELETE FROM {$p}$t");
    foreach(['ews_feature_ai_reports','ews_feature_ai_summary','ews_ai_reports','ews_ai_usage','ews_ai_summaries','ews_planner_gemini_key','ews_planner_gemini_model','ews_e2e_ai_queue','ews_e2e_ai_log','ews_e2e_ai_models','ews_schedule_types_config','ews_shifts'] as $o) delete_option($o);
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%%ews\\_ai\\_chat%%'");
    $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '%%ews_ai_uses'");
    wp_clear_scheduled_hook('ews_ai_summary_tick');
    update_option('ews_working_days',[0,1,2,3,4,5,6],false);
    update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'11:00','end'=>'17:00'],false); update_option('ews_grace_period',10,false);
    $wpdb->query("UPDATE {$p}ews_employees SET active=0 WHERE id<>$eid");
    $wpdb->insert($p.'ews_departments',['name'=>'Ops','code'=>'ops','active'=>1]); $ops=$wpdb->insert_id;
    $wpdb->insert($p.'ews_departments',['name'=>'Sales','code'=>'sales','active'=>1]); $sales=$wpdb->insert_id;
    $wpdb->update($p.'ews_employees',['name'=>'Mona Manager','department_id'=>$ops,'active'=>1,'attendance_enabled'=>1,'email'=>'mona.secret@example.com'],['id'=>$eid]);
    $mk=function($name,$dep)use($wpdb,$p){$dn='login_'.strtolower(strtok($name,' '));$wpdb->insert($p.'ews_employees',['name'=>$name,'domain_name'=>$dn,'email'=>$dn.'.secret@example.com','active'=>1,'attendance_enabled'=>1,'department_id'=>$dep]);return $wpdb->insert_id;};
    $ids=['mona'=>$eid,'omar'=>$mk('Omar Ontime',$ops),'lina'=>$mk('Lina Late',$ops),'ali'=>$mk('Ali Absent',$ops),'sam'=>$mk('Sam Sales',$sales)];
    $day='%(day)s';
    foreach(['mona','omar','lina','ali','sam'] as $k) $wpdb->insert($p.'ews_schedule',['employee_id'=>$ids[$k],'work_date'=>$day,'status'=>'Office']);
    $log=function($k,$type,$time)use($wpdb,$p,$ids,$day){$wpdb->insert($p.'ews_time_logs',['employee_id'=>$ids[$k],'user_id'=>1,'work_date'=>$day,'event_type'=>$type,'event_at'=>$day.' '.$time,'scheduled_status'=>'Office']);};
    foreach(['mona'=>'09:00:00','omar'=>'09:05:00','lina'=>'09:40:00','sam'=>'09:50:00'] as $k=>$t){$log($k,'sign_in',$t);$log($k,'sign_out','17:00:00');}
    echo wp_json_encode($ids+['ops'=>$ops,'sales'=>$sales]);
""" % {'day': DAY}).splitlines()[-1])
php("$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); copy('%s',$d.'/ews-e2e-ai-mu.php');" % os.path.join(HERE, 'e2e_ai_reports_mu.php'))
atexit.register(lambda: php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-ai-mu.php');"))

adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
REP = '/app/?ews_view=reports'
FEAT = '/wp-admin/admin.php?page=ews31-features'


def reply(obj, status=200, finish='STOP'):
    return {'status': status, 'body': json.dumps({'candidates': [{'finishReason': finish, 'content': {'parts': [{'text': json.dumps(obj)}]}}]})}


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


def ask(sess, text, nonce=None):
    n = nonce or form_nonce(sess.req(REP)[1], 'ews_ai_ask')
    st, body, _ = sess.req('/wp-admin/admin-post.php', {'action': 'ews_ai_ask', '_wpnonce': n or 'x', 'text': text, 'ajax': '1'})
    try:
        return st, json.loads(body)
    except ValueError:
        return st, {'raw': body[:200]}


def features(**extra):
    pg = adm.req(FEAT)[1]
    data = {'_wpnonce': form_nonce(pg, 'ews31_features_save'), 'schedule_planner_present': 1, 'sp_office_days': '3', 'sp_prefs': 1, 'sp_rotation': 1,
            'ai_reports_present': 1, 'ai_per_user_day': '20', 'ai_site_day': '200', 'ai_summary_hour': '0'}
    data.update(extra)
    return adm.post('ews31_features_save', **data)


def audit(action):
    return [r['details'] for r in q("SELECT details FROM {p}ews_audit_log WHERE action='%s' ORDER BY id" % action)]


# ------------------------------------------------------------------ off
pg = adm.req(REP)[1]
check('off: no question box in the Report Center', 'data-ai-ask' not in pg and 'wfo-ai-' not in pg, '')
check('off: no summary card on the Dashboard', 'wfo-ai-sum' not in adm.req('/app/?ews_view=dashboard')[1])
queue(reply({'query': 'attendance_totals'}))
off_nonce = php("wp_set_current_user(get_user_by('login','admin')->ID); echo wp_create_nonce('ews_ai_ask');").strip()
st, j = ask(adm, 'anything', off_nonce)
check('off: a question is refused and nothing is sent to Google', st in (403, 404) and not j.get('ok') and sent() == [], (st, j))
roles = adm.req('/wp-admin/admin.php?page=ews31-roles')[1]
check('off: the Roles page does not show the AI permissions', 'Ask AI about reports' not in roles and 'See the AI weekly summary' not in roles)
check('off: no summary tick is scheduled', php("echo wp_next_scheduled('ews_ai_summary_tick')?1:0;").strip() == '0')
fp = adm.req(FEAT)[1]
check('Features: the Google Gemini card and the AI on reports section (off), with what is sent', 'id="ews-gemini"' in fp and 'id="ews-ai-reports"' in fp
      and 'name="ai_reports_enabled" value="1" >' in fp and 'Report questions are sent to the selected provider' in fp and 'What the numbers are set against' in fp)

# ------------------------------------------------------------------ Features
st, qs, _ = features(ai_reports_enabled=1, ai_per_user_day='0')
check('Features: 0 questions a day is refused, nothing saved', qs.get('features_error') == 'ai_limits' and php("echo (int)get_option('ews_feature_ai_reports');").strip() == '0', qs)
st, qs, _ = features(ai_reports_enabled=1, ai_summary_enabled=1)
check('Features: both on, the summary tick scheduled, Audit Log rows', php("echo (int)get_option('ews_feature_ai_reports'),(int)get_option('ews_feature_ai_summary'),wp_next_scheduled('ews_ai_summary_tick')?1:0;").strip() == '111'
      and audit('ai_reports_feature_update') == ['enabled'] and audit('ai_summary_feature_update') == ['enabled'], qs)
check('...the summary hour saved', json.loads(php("echo wp_json_encode(get_option('ews_ai_reports'));").splitlines()[-1]) == {'summary_hour': 0})
roles = adm.req('/wp-admin/admin.php?page=ews31-roles')[1]
check('...the Roles page shows the two permissions', 'Ask AI about reports' in roles and 'See the AI weekly summary' in roles)
check('On without a key: still no box', 'data-ai-ask' not in adm.req(REP)[1])
features(ai_reports_enabled=1, ai_summary_enabled=1, sp_gemini_key=KEY)
pg = adm.req(REP)[1]
check('With the key: the box shows, 20 questions left', 'data-ai-ask' in pg and '20 questions left today' in pg, '')

# ------------------------------------------------------------------ a question
pick = {'query': 'attendance_people', 'period': 'custom', 'start': DAY, 'end': DAY, 'metric': 'late', 'op': 'gt', 'value': 0}
words = 'Lina Late and Sam Sales were late on %s: 1 time each, 40 and 50 minutes. <script>alert(1)</script>' % DAY
queue(reply(pick), reply({'answer': words}))
st, j = ask(adm, 'Who was late more than 0 times last week? <img src=x onerror=alert(1)>')
log = sent()
check('ask: JSON, answered, the box comes back', st == 200 and j.get('ok') and j.get('code') == 'ai_ok' and 'data-ai-ask' in j.get('html', ''), (st, str(j)[:300]))
h = j.get('html', '')
check('...the plugin\'s table: the two late people with their numbers', re.search(r'<td>Lina Late</td><td>Ops</td>.*?</tr>', h, re.S) is not None and 'Sam Sales' in h and 'Omar Ontime' not in h.split('wfo-ai-text')[-1], '')
check('...Gemini\'s words, escaped, with "It can be wrong"', 'were late on' in h and '<script>' not in h and 'It can be wrong' in h)
check('...the question kept as plain text (its tags taken out)', 'Who was late more than 0 times last week?</p>' in h and 'onerror' not in h, '')
check('...two requests: pick, then explain', len(log) == 2 and all(':generateContent' in r['url'] for r in log), [r['url'] for r in log])
d1, d2 = (data_of(log[0]), data_of(log[1])) if len(log) == 2 else ({}, {})
check('...call 1: the question, the queries it may pick, the departments as references', 'Who was late' in d1.get('question', '') and 'queries' not in d1 and 'attendance_people: one row per employee' in log[0]['body']
      and {x['name'] for x in d1.get('departments', [])} == {'Ops', 'Sales'} and all(re.match(r'^d\d+$', x['ref']) for x in d1.get('departments', [])), d1.get('departments'))
check('...call 2: the computed rows with names, and the totals', [r['name'] for r in d2.get('rows', [])] == ['Sam Sales', 'Lina Late'] and d2.get('rows_total') == 2 and d2.get('language') == 'en', d2.get('rows'))
blob = json.dumps([r['body'] for r in log]) + json.dumps([r['url'] for r in log])
check('...never sent: emails, logins, employee or department ids', 'secret@example.com' not in blob and 'login_' not in blob and '"employee_id"' not in blob
      and not any(('"%d"' % v) in blob or (': %d,' % v) in blob for k, v in ids.items() if k in ('ops', 'sales')), '')
check('...the key goes in the x-goog-api-key header only', all(r['headers'].get('x-goog-api-key') == KEY and KEY not in r['url'] and KEY not in r['body'] for r in log))
summary = adm.req('/app/?ews_view=reports&report_type=summary&start=%s&end=%s' % (DAY, DAY))[1]
check('...the same numbers as the Attendance Summary (2 late in the period)', d2.get('totals', {}).get('late') == 2, d2.get('totals'))
check('...the Audit Log keeps the question and the query, not the answer', any('answered' in x and 'Who was late' in x and 'attendance_people' in x and 'were late on' not in x for x in audit('ai_report_ask')))

# A number that was not sent: the words are withheld, the table stays. Not a number up to 31: the parts of the dates sent are allowed.
queue(reply(pick), reply({'answer': 'Lina Late was late 437 times.'}))
st, j = ask(adm, 'And again?')
check('a made-up number: the words withheld, the table shown', j.get('ok') and j.get('code') == 'ai_table' and 'had a number that is not in the report' in j.get('html', '') and 'late 437 times' not in j.get('html', ''), str(j)[:300])

# A follow-up carries the conversation.
queue(reply(dict(pick, period='custom')), reply({'answer': 'Same as before.'}))
st, j = ask(adm, 'And Ops only?')
d1 = data_of(sent()[0]) if sent() else {}
check('a follow-up: the earlier questions and answers are sent with it', [e['question'] for e in d1.get('earlier', [])][:2] == ['Who was late more than 0 times last week?', 'And again?'], d1.get('earlier'))   # tags are taken out of the question
check('...the box shows 3 questions, 17 left', j.get('html', '').count('class="wfo-ai-me"') == 3 and '17 questions left today' in j.get('html', ''), '')

# Refusals: outside the scope, an unknown field, "none", a reply that is not finished.
for name, r, code in [('a department that was not sent', reply({'query': 'attendance_totals', 'metric': 'late', 'department': 'd99'}), 'ai_scope'),
                      ('an unknown field', reply({'query': 'attendance_totals', 'sql': 'DROP TABLE x'}), 'ai_unclear'),
                      ('"none"', reply({'query': 'none', 'reason': 'not_a_report_question'}), 'ai_not_report'),
                      ('an unfinished reply', reply({'query': 'attendance_totals'}, finish='MAX_TOKENS'), 'ai_unreadable'),
                      ('an employee not in the reports', reply({'query': 'attendance_totals', 'metric': 'late', 'employee_name': 'Nobody Here'}), 'ai_person')]:
    queue(r)
    st, j = ask(adm, 'test ' + name)
    n = 2 if code in ('ai_unclear', 'ai_unreadable') else 1   # 3.31.211: what could not be read or used is asked once more
    log = sent()
    check('refused, %s: %s, %d request(s), nothing explained' % (name, code, n), st == 409 and j.get('code') == code and len(log) == n, (st, j.get('code'), len(log)))
    if n == 2: check('...the second says why, with the same question', 'try_again' in data_of(log[1]) and data_of(log[1]).get('question') == 'test ' + name and 'try_again' not in data_of(log[0]), data_of(log[-1]))

# 3.31.211: the second try is used, and it is still one question.
used = php("$u=get_user_option('ews_ai_uses',get_user_by('login','admin')->ID); echo (int)($u['n']??0);").strip()
queue(reply({'query': 'attendance_totals', 'period': 'custom', 'start': DAY, 'end': DAY}), reply(pick), reply({'answer': 'Two people were late.'}))
st, j = ask(adm, 'What about that day?')
check('no measure in the pick: asked again, answered, one question counted', j.get('code') == 'ai_ok' and len(sent()) == 3
      and int(php("$u=get_user_option('ews_ai_uses',get_user_by('login','admin')->ID); echo (int)($u['n']??0);").strip()) == int(used) + 1, (j.get('code'), len(sent()), used))
check('...how it was read is under the answer', 'I read it as: Late, highest first, ' in html.unescape(j.get('html', '')) or 'I read it as: Late, ' in j.get('html', ''), re.findall(r'I read it as[^<]*', j.get('html', '')))
check('...the Audit Log says it was asked again', any('asked again: metric' in x for x in audit('ai_report_ask')))

# 3.31.211: a ranking names who is first, with whoever is equal.
queue(reply(dict(pick, op='none', value=0, limit=1, sort='desc')), reply({'answer': 'Sam Sales and Lina Late, once each.'}))
st, j = ask(adm, 'Who was late the most that day?')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('a ranking: the first and whoever is equal, not a count', sorted((d2.get('headline') or {}).get('names', [])) == ['Lina Late', 'Sam Sales'] and d2['headline'].get('value') == 1 and '_ranking' not in d2, d2.get('headline'))
check('...both are in the table, "highest first"', 'highest first' in j.get('html', '') and len(d2.get('rows', [])) == 2, len(d2.get('rows', [])))
queue(reply({'query': 'attendance_totals', 'metric': 'absent', 'group_by': 'department', 'period': 'custom', 'start': DAY, 'end': DAY}), reply({'answer': 'Ops.'}))
st, j = ask(adm, 'Which department was absent the most?')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('which department: its name is the main point', (d2.get('headline') or {}).get('names') == ['Ops'], d2.get('headline'))
queue(reply(dict(pick, metric='early_minutes', op='none', value=0, limit=1, sort='desc')), reply({'answer': 'Nobody.'}))
st, j = ask(adm, 'Who left early the most that day?')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('a ranking where every figure is 0 names nobody', (d2.get('headline') or {}).get('what', '').startswith('nobody') and 'names' not in d2['headline'] and '_ties' not in d2, d2.get('headline'))
# 3.31.212: the most committed, and the least, from days on time out of the days they had to come.
for text, names, rate in [('مين أكتر واحد ملتزم؟', ['Mona Manager', 'Omar Ontime'], 100), ('مين أكتر واحد مش ملتزم؟', ['Ali Absent', 'Lina Late', 'Sam Sales'], 0)]:
    queue(reply(dict(pick, metric='punctuality_rate', op='none', value=0, limit=1, sort='desc')), reply({'answer': 'تمام.'}))
    st, j = ask(adm, text)
    d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
    head = d2.get('headline') or {}
    check('committed: %s' % names, sorted(head.get('names', [])) == names and head.get('value') == rate and 'commitment_rate' in d2.get('definitions', {}), head)
    check('...its column and how it is counted show', 'Commitment</th>' in j.get('html', '') and 'Commitment = days on time' in j.get('html', ''))
queue(reply(dict(pick, metric='worked_minutes', op='none', value=0, limit=1, sort='desc')), reply({'answer': 'Mona Manager.'}))
st, j = ask(adm, 'Who worked the most hours that day?')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('time worked: the first, written as hours', (d2.get('headline') or {}).get('names') == ['Mona Manager'] and ' h' in d2['headline'].get('text', '') and 'commitment_rate' not in d2['rows'][0], d2.get('headline'))
# Who came: on time or late; and "never absent" leaves out who was on leave all the time.
queue(reply(dict(pick, metric='present')), reply({'answer': 'Four came.'}))
st, j = ask(adm, 'مين حضر اليوم ده؟')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('who came: the late ones too', sorted(r['name'] for r in d2.get('rows', [])) == ['Lina Late', 'Mona Manager', 'Omar Ontime', 'Sam Sales'] and 'Attended</th>' in j.get('html', ''), d2.get('rows'))
check('...the explanation has room for a long list', json.loads(sent()[1]['body'])['generationConfig']['maxOutputTokens'] == 4096)
php("$wpdb->update($p.'ews_schedule',['status'=>'Vacation'],['employee_id'=>%d]);" % ids['ali'])
queue(reply(dict(pick, metric='absent', op='eq', value=0)), reply({'answer': 'Four.'}))
st, j = ask(adm, 'Who was never absent that day?')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('never absent: not someone who was on leave', 'Ali Absent' not in [r['name'] for r in d2.get('rows', [])] and d2.get('rows_total') == 4, d2.get('rows'))
php("$wpdb->update($p.'ews_schedule',['status'=>'Office'],['employee_id'=>%d]);" % ids['ali'])
queue(reply({'query': 'attendance_totals', 'metric': 'absent', 'group_by': 'department', 'op': 'gt', 'value': 1, 'period': 'custom', 'start': DAY, 'end': DAY}), reply({'answer': 'None.'}))
st, j = ask(adm, 'Which departments had more than 1 absence?')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('departments with a condition: only those that meet it', d2.get('rows') == [] and (d2.get('headline') or {}).get('value') == 0, (d2.get('rows'), d2.get('headline')))
# 3.31.213: the buttons after the last answer: no provider, no question counted, only what that answer offers, in the person's own scope.
def follow(sess, value):
    n = form_nonce(sess.req(REP)[1], 'ews_ai_ask')
    st, body, _ = sess.req('/wp-admin/admin-post.php', {'action': 'ews_ai_ask', '_wpnonce': n or 'x', 'follow': value, 'ajax': '1'})
    return st, json.loads(body)


php("delete_user_option(get_user_by('login','admin')->ID,'ews_ai_uses');")   # this suite asks more than the 20 a day
uses = lambda: php("$u=get_user_option('ews_ai_uses',get_user_by('login','admin')->ID); echo (int)($u['n']??0);").strip()
queue(reply(dict(pick, metric='commitment_rate', op='none', value=0, limit=1, sort='asc')), reply({'answer': 'Three of them.'}))
st, j = ask(adm, 'Who is the least committed that day?')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('what is kept for the card is not sent', not any(k.startswith('_') for k in d2), [k for k in d2 if k.startswith('_')])
btn = re.findall(r'name="follow" value="([^"]+)"', j.get('html', ''))
check('the last answer has its buttons', [b.split('|')[0] for b in btn] == ['flip', 'by_dept'], btn)
before = uses()
queue()
st, j = follow(adm, btn[0])
h = j.get('html', '')
check('a button: answered by the plugin, nothing sent, no question counted', st == 200 and j.get('code') == 'ai_ok' and sent() == [] and uses() == before, (st, j.get('code'), len(sent())))
check('...the other end of the ranking, and it is in the conversation', 'And who is the highest?</p>' in h and re.search(r'data-ai-fig.{0,400}(Mona Manager|Omar Ontime)', h.split('And who is the highest?</p>')[-1], re.S) is not None, h[-600:])
check('...no "withheld" warning on it', 'did not explain' not in h.split('And who is the highest?</p>')[-1] and 'was withheld' not in h.split('And who is the highest?</p>')[-1])
st, j2 = follow(adm, btn[0])
check('the same button again, from the older page: refused', st == 409 and j2.get('code') == 'ai_choice' and sent() == [], (st, j2.get('code')))
new = re.findall(r'name="follow" value="([^"]+)"', h)
st, j2 = follow(adm, 'drop|' + new[0].split('|')[1])
check('a key that is not offered: refused', st == 409 and j2.get('code') == 'ai_choice', (st, j2.get('code')))
check('...the Audit Log has the button and the refusals', any(x.startswith('follow | flip') for x in audit('ai_report_ask')) and any('follow | refused | old' in x for x in audit('ai_report_ask')) and any('follow | refused | key' in x for x in audit('ai_report_ask')))
# "Every working day" is a condition: said in the reading line, and kept by "last month".
queue(reply({'query': 'attendance_people', 'metric': 'present', 'op': 'gt', 'value': 0, 'period': 'this_month'}), reply({'answer': 'Nobody.'}))
st, j = ask(adm, 'مين حضر في ميعاده كل ايام الشغل الشهر ده؟')
one = html.unescape(j.get('html', '')).split('I read it as')[-1][:120]
btn = [b for b in re.findall(r'name="follow" value="([^"]+)"', j.get('html', '')) if b.startswith('prev|')]
queue()
st, j = follow(adm, btn[0] if btn else 'x|x')
two = html.unescape(j.get('html', '')).split('I read it as')[-1][:120]
check('every working day: the condition is said, and the button keeps it', 'on every working day' in one and 'on every working day' in two and one != two, (one, two))
queue(reply({'query': 'attendance_totals', 'metric': 'late', 'place': 'المبيعات', 'period': 'custom', 'start': DAY, 'end': DAY}), reply({'answer': 'مرة واحدة.'}))
st, j = ask(adm, 'التأخير في المبيعات')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('a department by its Arabic name', (d2.get('scope') or {}).get('department') == 'Sales' and d2.get('totals', {}).get('late') == 1, d2.get('scope'))
queue(reply({'query': 'attendance_totals', 'metric': 'late', 'place': 'Nowhere', 'period': 'custom', 'start': DAY, 'end': DAY}))
st, j = ask(adm, 'Lateness in Nowhere')
check('a department that is not there: refused, never everyone\'s figure', j.get('code') == 'ai_scope' and len(sent()) == 1, j.get('code'))
php("delete_user_option(get_user_by('login','admin')->ID,'ews_ai_uses'); delete_option('ews_ai_usage');")

for name, r, code in [('a refused key', {'status': 403, 'body': '{"error":{"code":403,"message":"denied","status":"PERMISSION_DENIED"}}'}, 'ai_key'),
                      ('the limit', {'status': 429, 'body': '{"error":{"code":429,"status":"RESOURCE_EXHAUSTED"}}'}, 'ai_quota')]:
    queue(r)
    st, j = ask(adm, 'test ' + name)
    check('Google, %s: %s with its message' % (name, code), st == 409 and j.get('code') == code and (j.get('message') or {}).get('text'), (st, j.get('code')))

# The limits stop a question before Google is asked.
php("update_user_option(get_user_by('login','admin')->ID,'ews_ai_uses',['date'=>current_time('Y-m-d'),'n'=>20]);")
queue(reply(pick))
st, j = ask(adm, 'one more')
check('the person\'s limit: refused, nothing sent', j.get('code') == 'ai_limit_user' and sent() == [], j.get('code'))
check('...and the box that comes back says why (no reload)', 'used today' in j.get('html', '') and 'wfo-ai-msg' in j.get('html', ''), '')
php("delete_user_option(get_user_by('login','admin')->ID,'ews_ai_uses'); update_option('ews_ai_usage',['date'=>current_time('Y-m-d'),'n'=>200],false);")
st, j = ask(adm, 'one more')
check('the site\'s limit: refused, nothing sent', j.get('code') == 'ai_limit_site' and sent() == [], j.get('code'))
php("delete_option('ews_ai_usage');")

# "all" departments is no filter; a trend has no comparison and no rate on a day nobody was expected.
queue(reply({'query': 'attendance_totals', 'metric': 'attendance_rate', 'period': 'custom', 'start': DAY, 'end': DAY, 'department': 'all'}), reply({'answer': 'All good.'}))
st, j = ask(adm, 'Attendance in all departments')
check('department "all": no filter, answered', j.get('code') == 'ai_ok', j.get('code'))
TWO = (datetime.date.fromisoformat(DAY) - datetime.timedelta(days=1)).isoformat()
queue(reply({'query': 'attendance_trend', 'period': 'custom', 'start': TWO, 'end': DAY, 'compare': 'previous_period'}), reply({'answer': 'Steady.'}))
st, j = ask(adm, 'Trend please')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('a trend: no comparison sent, a day nobody was expected has no rate (not 0)', d2.get('compare_period') is None and d2.get('rows', [{}])[0].get('rate') is None
      and d2.get('rows', [{}, {}])[1].get('rate') == 80, d2.get('rows'))

# Clear the conversation.
n = form_nonce(adm.req(REP)[1], 'ews_ai_chat_reset')
st, body, _ = adm.req('/wp-admin/admin-post.php', {'action': 'ews_ai_chat_reset', '_wpnonce': n or 'x', 'ajax': '1'})
j = json.loads(body) if body.startswith('{') else {}
check('Clear the conversation: gone, the Audit Log says so', j.get('code') == 'chat_cleared' and 'class="wfo-ai-me"' not in j.get('html', '') and len(audit('ai_report_chat_cleared')) == 1, str(j)[:200])

# ------------------------------------------------------------------ a manager
uid = php("echo get_user_by('login','emp1')->ID;").strip()
php("$u=new WP_User(%s); $u->add_cap('ews_view_reports'); $u->add_cap('ews_ai_reports_ask');" % uid)
pg = emp.req(REP)[1]
check('manager with the permission: the box shows', 'data-ai-ask' in pg, '')
queue(reply({'query': 'attendance_people', 'period': 'custom', 'start': DAY, 'end': DAY, 'metric': 'late', 'op': 'gt', 'value': 0}), reply({'answer': 'Lina Late was late once.'}))
st, j = ask(emp, 'Who was late?')
log = sent()
d1, d2 = (data_of(log[0]), data_of(log[1])) if len(log) == 2 else ({}, {})
check('...only their own department is sent', [x['name'] for x in d1.get('departments', [])] == ['Ops'], d1.get('departments'))
check('...the rows are their department\'s only', [r['name'] for r in d2.get('rows', [])] == ['Lina Late'] and 'Sam Sales' not in json.dumps(d2), d2.get('rows'))
queue(reply({'query': 'attendance_totals', 'metric': 'late', 'employee_name': 'Sam Sales'}))
st, j = ask(emp, 'How is Sam?')
check('...another department\'s employee by name: refused', j.get('code') == 'ai_person', j.get('code'))
php("$u=new WP_User(%s); $u->remove_cap('ews_ai_reports_ask');" % uid)
check('...without "Ask AI about reports": no box', 'data-ai-ask' not in emp.req(REP)[1])
queue(reply(pick))
st, j = ask(emp, 'Who was late?', form_nonce(pg, 'ews_ai_ask'))
check('...and a question is refused, nothing sent', st == 404 and j.get('code') == 'ai_off' and sent() == [], (st, j.get('code')))
php("$u=new WP_User(%s); $u->remove_cap('ews_view_reports');" % uid)

# ------------------------------------------------------------------ the weekly summary
php("delete_option('ews_ai_summaries');")
queue(reply({'summary': 'Attendance held steady and lateness was low.'}), reply({'summary': 'Ops kept a good week.'}))
php("do_action('ews_ai_summary_tick');")
log = sent()
sums = json.loads(php("echo wp_json_encode(get_option('ews_ai_summaries'));").splitlines()[-1] or '{}')
week = sorted(sums.keys())[-1] if sums else ''
check('the tick writes the company\'s and Ops\' (Sales has 1 person: none)', sorted((sums.get(week) or {}).keys()) == sorted(['company', 'd%d' % ids['ops']])
      and all(e['status'] == 'ok' for e in (sums.get(week) or {}).values()), sums)
d0 = data_of(log[0]) if log else {}
check('...totals only are sent: no names', 'Lina' not in json.dumps([r['body'] for r in log]) and 'Sam Sales' not in json.dumps([r['body'] for r in log])
      and d0.get('attendance', {}).get('cur', {}).get('late') == 2 and [x['name'] for x in d0.get('departments', [])] == ['Ops'], d0.get('attendance'))
queue()
dash = adm.req('/app/?ews_view=dashboard')[1]
check('the Dashboard: the company\'s summary, its numbers, Write again; no request to Google', 'Last week in brief' in dash and 'Attendance held steady' in dash and 'Write again' in dash and sent() == [], '')
check('...a manager without the permission does not see it', 'wfo-ai-sum' not in emp.req('/app/?ews_view=dashboard')[1])
queue(reply({'summary': 'Rewritten.'}))
n = form_nonce(dash, 'ews_ai_summary_regen')
adm.req('/wp-admin/admin-post.php', {'action': 'ews_ai_summary_regen', '_wpnonce': n or 'x', 'scope': 'company'})
dash = adm.req('/app/?ews_view=dashboard')[1]
check('Write again: rewritten now, then not again today', 'Rewritten.' in dash and 'Write again' not in dash and len(audit('ai_summary_rewritten')) == 1, '')
queue(reply({'summary': 'Third.'}))
adm.req('/wp-admin/admin-post.php', {'action': 'ews_ai_summary_regen', '_wpnonce': n or 'x', 'scope': 'company'})
check('...a second Write again today sends nothing', sent() == [] and len(audit('ai_summary_rewritten')) == 1)

# ------------------------------------------------------------------ off again
features(sp_gemini_key='')
check('off again: the tick is cleared, nothing shows', php("echo wp_next_scheduled('ews_ai_summary_tick')?1:0,(int)get_option('ews_feature_ai_reports');").strip() == '00'
      and 'data-ai-ask' not in adm.req(REP)[1] and 'wfo-ai-sum' not in adm.req('/app/?ews_view=dashboard')[1])
php("delete_option('ews_planner_gemini_key');")

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
