"""AI on reports: better instructions (3.31.191, docs/tasks/ai-prompts.md), over HTTP with a fake Google (tests/e2e_ai_reports_mu.php).

Pins:
- call 1 carries the Egyptian examples and asks for the language; a Franco-Arabic question is answered in Arabic, and without a
  language the letters decide;
- call 2 gets the main number ("headline") and every date and duration already written (period_label, *_text), in the answer's
  language; the results table shows durations in words;
- a period with Ramadan days: the count is sent, the instruction says so, and the plugin writes a note under the table;
- one clarifying question (escaped, never two in a row, never a name outside the person's scope); a suggestion that fills the box;
- several people with the same name: buttons with the names in the person's scope only (never sent to Google); a choice runs call 2
  only, does not count as a question, and is refused when tampered or after Clear;
- the Audit Log keeps the question, never the clarifying question or the suggestion;
- the weekly summary is sent what stands out, the week written and the lateness written.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_ai_prompts.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes Workforce One test data; never run
against a real site.
"""
import atexit, base64, datetime, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results, today, wp, HERE  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
DAY = (today - datetime.timedelta(days=7)).isoformat()
KEY = 'AQ.TEST_' + 'p' * 40

ids = json.loads(php("""
    $eid=(int)json_decode(file_get_contents(getenv('S').'/ids.json'))->eid;
    foreach(['ews_time_logs','ews_schedule','ews_company_calendar','ews_departments','ews_teams','ews_team_members','ews_audit_log'] as $t) if($wpdb->get_var("SHOW TABLES LIKE '{$p}$t'")) $wpdb->query("DELETE FROM {$p}$t");
    foreach(['ews_feature_ai_reports','ews_feature_ai_summary','ews_ai_reports','ews_ai_usage','ews_ai_summaries','ews_planner_gemini_key','ews_planner_gemini_model','ews_e2e_ai_queue','ews_e2e_ai_log',
             'ews_schedule_types_config','ews_shifts','ews_ramadan','ews_feature_ramadan','ews_ramadan_times','ews_ramadan_checked'] as $o) delete_option($o);
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%%ews\\_ai\\_chat%%'");
    $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '%%ews_ai_uses'");
    update_option('ews_working_days',[0,1,2,3,4,5,6],false);
    update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'11:00','end'=>'17:00'],false); update_option('ews_grace_period',10,false);
    $wpdb->query("UPDATE {$p}ews_employees SET active=0 WHERE id<>$eid");
    $wpdb->insert($p.'ews_departments',['name'=>'Ops','code'=>'ops','active'=>1]); $ops=$wpdb->insert_id;
    $wpdb->insert($p.'ews_departments',['name'=>'Sales','code'=>'sales','active'=>1]); $sales=$wpdb->insert_id;
    $wpdb->update($p.'ews_employees',['name'=>'Mona Manager','department_id'=>$ops,'active'=>1,'attendance_enabled'=>1],['id'=>$eid]);
    $mk=function($name,$dep)use($wpdb,$p){$dn='login_'.strtolower(str_replace(' ','_',$name));$wpdb->insert($p.'ews_employees',['name'=>$name,'domain_name'=>$dn,'email'=>$dn.'@example.com','active'=>1,'attendance_enabled'=>1,'department_id'=>$dep]);return $wpdb->insert_id;};
    $ids=['mona'=>$eid,'lina'=>$mk('Lina Late',$ops),'a1'=>$mk('Ahmed Samy',$ops),'a2'=>$mk('Ahmed Fouad',$ops),'a3'=>$mk('Ahmed Kamal',$ops),'out'=>$mk('Ahmed Outsider',$sales),'sam'=>$mk('Sam Sales',$sales)];
    $day='%(day)s';
    foreach($ids as $k=>$id) $wpdb->insert($p.'ews_schedule',['employee_id'=>$id,'work_date'=>$day,'status'=>'Office']);
    $log=function($k,$type,$time)use($wpdb,$p,$ids,$day){$wpdb->insert($p.'ews_time_logs',['employee_id'=>$ids[$k],'user_id'=>1,'work_date'=>$day,'event_type'=>$type,'event_at'=>$day.' '.$time,'scheduled_status'=>'Office']);};
    foreach(['mona'=>'09:00:00','lina'=>'09:50:00','a1'=>'09:00:00','a2'=>'09:00:00','a3'=>'09:00:00','out'=>'09:00:00','sam'=>'09:00:00'] as $k=>$t){$log($k,'sign_in',$t);$log($k,'sign_out','17:00:00');}
    echo wp_json_encode($ids+['ops'=>$ops,'sales'=>$sales]);
""" % {'day': DAY}).splitlines()[-1])
php("$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); copy('%s',$d.'/ews-e2e-ai-mu.php');" % os.path.join(HERE, 'e2e_ai_reports_mu.php'))
atexit.register(lambda: php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-ai-mu.php'); foreach(['ews_ramadan','ews_feature_ramadan','ews_ramadan_times','ews_ramadan_checked'] as $o) delete_option($o);"))

adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
REP = '/app/?ews_view=reports'
FEAT = '/wp-admin/admin.php?page=ews31-features'


def reply(obj, status=200):
    return {'status': status, 'body': json.dumps({'candidates': [{'finishReason': 'STOP', 'content': {'parts': [{'text': json.dumps(obj, ensure_ascii=False)}]}}]})}


def queue(*items):
    php("update_option('ews_e2e_ai_queue',json_decode(base64_decode('%s'),true),false); update_option('ews_e2e_ai_log',[],false);" % base64.b64encode(json.dumps(list(items)).encode()).decode())


def sent():
    out = php("echo wp_json_encode(get_option('ews_e2e_ai_log',[]));").splitlines()
    return json.loads(out[-1]) if out else []


def body(req):
    return json.loads(req['body'])


def data_of(req):
    return json.loads(body(req)['contents'][0]['parts'][0]['text'])


def instr(req):
    return json.dumps(body(req).get('systemInstruction', {}), ensure_ascii=False)


def form_nonce(page, action):
    for f in re.findall(r'<form.*?</form>', page, re.S):
        if 'name="action" value="%s"' % action in f:
            m = re.search(r'name="_wpnonce" value="([^"]+)"', f)
            if m:
                return m.group(1)
    return None


def ask(sess, text):
    n = form_nonce(sess.req(REP)[1], 'ews_ai_ask')
    st, b, _ = sess.req('/wp-admin/admin-post.php', {'action': 'ews_ai_ask', '_wpnonce': n or 'x', 'text': text, 'ajax': '1'})
    try:
        return st, json.loads(b)
    except ValueError:
        return st, {'raw': b[:200]}


def choose(sess, i):
    n = form_nonce(sess.req(REP)[1], 'ews_ai_ask')
    st, b, _ = sess.req('/wp-admin/admin-post.php', {'action': 'ews_ai_ask', '_wpnonce': n or 'x', 'choice': str(i), 'ajax': '1'})
    try:
        return st, json.loads(b)
    except ValueError:
        return st, {'raw': b[:200]}


def clear(sess):
    n = form_nonce(sess.req(REP)[1], 'ews_ai_chat_reset')
    sess.req('/wp-admin/admin-post.php', {'action': 'ews_ai_chat_reset', '_wpnonce': n or 'x', 'ajax': '1'})


def audit():
    return [r['details'] for r in q("SELECT details FROM {p}ews_audit_log WHERE action='ai_report_ask' ORDER BY id")]


def uses(login):
    out = php("$u=get_user_option('ews_ai_uses',get_user_by('login','%s')->ID); echo is_array($u)?(int)($u['n']??0):0;" % login).splitlines()
    return int(out[-1]) if out else -1


pg = adm.req(FEAT)[1]
adm.post('ews31_features_save', _wpnonce=form_nonce(pg, 'ews31_features_save'), ai_reports_present=1, ai_reports_enabled=1, ai_summary_enabled=1,
         ai_per_user_day='100', ai_site_day='500', ai_summary_hour='0', sp_gemini_key=KEY, schedule_planner_present=1, sp_office_days='3', sp_prefs=1, sp_rotation=1)
check('the AI box shows', 'data-ai-ask' in adm.req(REP)[1])

# ------------------------------------------------------------------ language, examples, labels, the main number
LATE = {'query': 'attendance_people', 'period': 'custom', 'start': DAY, 'end': DAY, 'metric': 'late', 'op': 'gt', 'value': 0}
queue(reply(dict(LATE, language='ar')), reply({'answer': 'ليلى اتأخرت مرة واحدة، ٥٠ دقيقة.'}))
st, j = ask(adm, 'meen et2akhar?')
log = sent()
c1, c2 = (log + [None, None])[:2]
check('a Franco-Arabic question: answered (two calls)', j.get('code') == 'ai_ok' and len(log) == 2, (j.get('code'), len(log)))
s1 = body(c1)['generationConfig']['responseSchema'] if c1 else {}
check('...call 1 asks for the language, a clarifying question and a suggestion', s1.get('properties', {}).get('language', {}).get('enum') == ['ar', 'en']
      and 'clarify' in s1.get('properties', {}) and 'suggestion' in s1.get('properties', {}), s1.get('required'))
check('...call 1\'s instruction has the Egyptian examples', c1 and 'EXAMPLES' in instr(c1) and 'مين اتأخر أكتر من ٣ مرات' in instr(c1))
d2 = data_of(c2) if c2 else {}
check('...call 2 is in Arabic (the pick\'s language), the period and the lateness written in Arabic', d2.get('language') == 'ar'
      and re.search(r'[٠-٩]', d2.get('period_label', '')) and any('دقيقة' in (r.get('late_minutes_text') or '') or 'دقايق' in (r.get('late_minutes_text') or '') for r in d2.get('rows', [])),
      (d2.get('language'), d2.get('period_label'), [r.get('late_minutes_text') for r in d2.get('rows', [])]))
check('...the main number first: headline = the matching people', d2.get('headline') == {'what': 'matching', 'value': 1}, d2.get('headline'))
check('...call 2\'s instruction asks for Egyptian Arabic and the headline', c2 and 'Egyptian Arabic' in instr(c2) and 'headline' in instr(c2))
check('...the Arabic answer with Arabic-Indic digits is kept (the number check reads them)', 'ليلى اتأخرت مرة واحدة' in j.get('html', ''))
check('...the table writes the lateness in words', 'Time late' in j.get('html', '') and '50 min' in j.get('html', ''), re.findall(r'<td class="num">[^<]*</td>', j.get('html', ''))[:6])
queue(reply(LATE), reply({'answer': 'Lina Late was late once, 50 min.'}))
st, j = ask(adm, 'who was late?')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('no language in the pick: from the letters (English)', d2.get('language') == 'en' and d2.get('rows', [{}])[0].get('late_minutes_text') == '50 min', (d2.get('language'), d2.get('rows')))

# ------------------------------------------------------------------ what stands out (3.31.201, docs/tasks/ai-answers.md)
queue(reply(LATE), reply({'answer': 'Lina Late was the only one late.', 'points': ['Lina Late was late 1 time, <b>50 min</b>.', 'Lina Late was late 37 times.', 'It was 93% of the week.']}))
st, j = ask(adm, 'who was late then?')
log = sent()
d2 = data_of(log[1]) if len(log) == 2 else {}
h = j.get('html', '').split('wfo-ai-me')[-1]
check('call 2 gets the plugin\'s own sentences, the measures\' names and the question before', (d2.get('facts') or [''])[0].startswith('1 of 7 employees was late on ') and d2.get('labels', {}).get('late') == 'late arrivals'
      and d2.get('earlier_question') == 'who was late?', (d2.get('facts'), d2.get('labels'), d2.get('earlier_question')))
check('...the answer asks for points', len(log) == 2 and body(log[1])['generationConfig']['responseSchema']['properties']['points']['type'] == 'ARRAY')
check('...the good point is shown, escaped; the wrong numbers leave out their own point only', j.get('code') == 'ai_ok' and '<li>Lina Late was late 1 time, 50 min.</li>' in h and '37 times' not in h and '93%' not in h, h[:600])
# A made-up number that can never be in what was sent: the check also allows the parts of the dates sent (docs/tasks/ai-reports.md §7), so a number up
# to 31 passes on the day of the month it equals (this said 17, and failed on 24 December, when DAY was the 17th).
queue(reply(LATE), reply({'answer': 'Lina Late was late 437 times.', 'points': []}))
st, j = ask(adm, 'who was late again?')
log = sent()
h = j.get('html', '').split('wfo-ai-me')[-1]
check('...the made-up number is not in the data sent (else the next check proves nothing)', len(log) == 2 and '437' not in json.dumps(data_of(log[1])), len(log))
check('the AI\'s words not usable: the plugin\'s own sentences are shown, and said to be its own', j.get('code') == 'ai_table' and 'employees was late on' in h and '437' not in h and 'The words above' in h, h[:600])
# 3.31.202: the report's own year (or day, or month) is not a figure: only a date.
queue(reply(LATE), reply({'answer': 'Lina Late was late %s times.' % DAY[:4], 'points': []}))
st, j = ask(adm, 'who was late once more?')
h = j.get('html', '').split('wfo-ai-me')[-1]
check('a wrong number equal to a part of the report\'s date: withheld too', j.get('code') == 'ai_table' and '%s times' % DAY[:4] not in h, (j.get('code'), h[:300]))
queue(reply(LATE), reply({'answer': 'Lina Late was late on %s.' % DAY, 'points': []}))
st, j = ask(adm, 'when was that?')
check('...and the date itself is kept', j.get('code') == 'ai_ok' and 'was late on %s.' % DAY in j.get('html', ''), j.get('code'))
queue(reply({'query': 'attendance_totals', 'period': 'last_month', 'metric': 'attendance_rate', 'language': 'en'}), reply({'answer': 'Fine.', 'points': []}))
st, j = ask(adm, 'attendance last month?')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('totals of a month: no comparison with a month that has no sign-ins', 'before' not in d2.get('context', {}), d2.get('context'))

# ------------------------------------------------------------------ Ramadan
TOT = {'query': 'attendance_totals', 'period': 'custom', 'start': DAY, 'end': DAY, 'metric': 'late_minutes', 'language': 'en'}
queue(reply(TOT), reply({'answer': 'Lateness was 50 min.'}))
st, j = ask(adm, 'how much lateness?')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('no Ramadan stored: nothing about Ramadan is sent or shown', 'ramadan' not in d2 and 'Ramadan' not in instr(sent()[1]) and 'wfo-ai-rm-note' not in j.get('html', ''))
check('...a totals headline carries the duration written', d2.get('headline', {}).get('text') == '50 min', d2.get('headline'))
php("update_option('ews_ramadan',['v'=>1,'years'=>[1447=>['calc_first'=>'%(d)s','calc_last'=>'%(d)s','calendar'=>'umalqura','first'=>'%(d)s','last'=>'%(d)s','on'=>[['%(d)s',null]]]],'except'=>[]],true);" % {'d': DAY})
queue(reply(TOT), reply({'answer': 'Lateness was 50 min.'}))
st, j = ask(adm, 'how much lateness?')
d2 = data_of(sent()[1]) if len(sent()) == 2 else {}
check('a Ramadan day but no Ramadan times entered: nothing about Ramadan (review 3.31.191, 2)', 'ramadan' not in d2 and 'wfo-ai-rm-note' not in j.get('html', ''), d2.get('ramadan'))
php("update_option('ews_ramadan_times',[0=>[['from'=>'%(d)s','start'=>'09:00','end'=>'15:00']]],true);" % {'d': DAY})
queue(reply(TOT), reply({'answer': 'Lateness was 50 min. The period has 1 Ramadan working day.'}))
st, j = ask(adm, 'how much lateness?')
log = sent()
d2 = data_of(log[1]) if len(log) == 2 else {}
check('a Ramadan day in the period: the count is sent', d2.get('ramadan') == {'days': 1, 'working_days': 1}, d2.get('ramadan'))
check('...the instruction asks for the Ramadan sentence', len(log) == 2 and 'Ramadan working hours' in instr(log[1]))
check('...and the plugin writes the note under the table', 'wfo-ai-rm-note' in j.get('html', '') and 'Ramadan working day' in j.get('html', ''))
php("delete_option('ews_ramadan'); delete_option('ews_ramadan_times');")

# ------------------------------------------------------------------ a clarifying question
clear(adm)
queue(reply({'query': 'none', 'reason': 'unclear', 'clarify': '<b>Which</b> Thursday do you mean: last week\'s or today?', 'language': 'en'}))
st, j = ask(adm, 'who was absent on Thursday?')
check('an unclear question: one clarifying question, one request only', j.get('code') == 'ai_clarify' and j.get('ok') and len(sent()) == 1, (j.get('code'), len(sent())))
h = j.get('html', '')
check('...shown escaped, without the markup', 'Which Thursday do you mean' in h and '<b>Which' not in h and 'wfo-ai-clarify' in h)
check('...the Audit Log keeps the question, not the clarifying question', any('clarify' in x and 'who was absent on Thursday?' in x for x in audit()) and not any('last week\'s or today' in x for x in audit()))
queue(reply({'query': 'none', 'reason': 'unclear', 'clarify': 'Do you mean the morning or the afternoon?', 'language': 'en'}))
st, j = ask(adm, 'last week\'s')
d1 = data_of(sent()[0]) if sent() else {}
check('...the next question is sent with it as the earlier conversation', any((e.get('answer') or '').startswith('Asked: ') for e in d1.get('earlier', [])), d1.get('earlier'))
check('...never two clarifying questions in a row', j.get('code') == 'ai_unclear', j.get('code'))

# ------------------------------------------------------------------ a suggestion
queue(reply({'query': 'none', 'reason': 'not_a_report_question', 'suggestion': 'Who was late more than 3 times this month?', 'language': 'en'}))
st, j = ask(adm, 'why is everyone always late?')
h = j.get('html', '')
check('a question the reports cannot answer: a suggestion', j.get('code') == 'ai_suggest' and 'data-ai-example' in h and 'Who was late more than 3 times this month?' in h, j.get('code'))
check('...with the plugin\'s own message', 'This box answers questions about' in h)
queue(reply({'query': 'none', 'reason': 'not_a_report_question', 'suggestion': 'Call 01001234567 to ask about it', 'language': 'en'}))
st, j = ask(adm, 'what is the weather?')
check('...a suggestion with a number the plugin did not send is not shown', j.get('code') == 'ai_not_report' and '01001234567' not in j.get('html', ''), j.get('code'))

# ------------------------------------------------------------------ several people with the same name (a manager: Ops only)
uid = php("echo get_user_by('login','emp1')->ID;").strip()
php("$u=new WP_User(%s); $u->add_cap('ews_view_reports'); $u->add_cap('ews_ai_reports_ask');" % uid)
clear(emp)
PERSON = {'query': 'attendance_totals', 'metric': 'late', 'period': 'custom', 'start': DAY, 'end': DAY, 'employee_name': 'Ahmed', 'language': 'en'}
queue(reply(PERSON))
before = uses('emp1')
st, j = ask(emp, 'How is Ahmed doing?')
h = j.get('html', '')
check('a name matching 3 in the manager\'s scope: "Which one?" with their buttons', j.get('code') == 'ai_choose' and h.count('data-ai-choice') == 3
      and all(n in h for n in ('Ahmed Samy', 'Ahmed Fouad', 'Ahmed Kamal')), (j.get('code'), h.count('data-ai-choice')))
check('...never someone outside the scope', 'Ahmed Outsider' not in h)
check('...one request only, and no name was sent to Google', len(sent()) == 1 and 'Ahmed Samy' not in json.dumps(sent()), len(sent()))
i = [m.group(1) for m in re.finditer(r'name="choice" value="(\d+)"><button type="submit">([^<]*)<', h) if m.group(2).strip() == 'Ahmed Fouad']
queue(reply({'answer': 'Ahmed Fouad was on time.'}))
st, j = choose(emp, i[0] if i else '9')
log = sent()
d2 = data_of(log[0]) if log else {}
check('a choice: call 2 only, for that person', j.get('code') in ('ai_ok', 'ai_table') and len(log) == 1 and d2.get('scope', {}).get('employee') == 'Ahmed Fouad', (j.get('code'), len(log), d2.get('scope')))
check('...it is not counted as a question', uses('emp1') == before + 1, (before, uses('emp1')))
check('...the answer replaces the buttons', 'data-ai-choice' not in j.get('html', ''))
st, j = choose(emp, 0)
check('...choosing again (no buttons left): refused', j.get('code') == 'ai_choice', j.get('code'))
queue(reply(PERSON))
ask(emp, 'How is Ahmed doing?')
st, j = choose(emp, 7)
check('a tampered choice: refused', j.get('code') == 'ai_choice', j.get('code'))
queue()   # an empty queue and log: a request now would show (and fail)
st, j = choose(emp, '0abc')
check('a malformed choice: refused, never "the first one" (review 3.31.191, 8)', j.get('code') == 'ai_choice' and len(sent()) == 0, (j.get('code'), len(sent())))
clear(emp)
st, j = choose(emp, 0)
check('a choice after Clear: refused', j.get('code') == 'ai_choice', j.get('code'))
queue(reply({'query': 'none', 'reason': 'unclear', 'clarify': 'Do you mean Ahmed Outsider from Sales?', 'language': 'en'}))
st, j = ask(emp, 'is he late?')
check('a clarifying question naming someone outside the scope: withheld', j.get('code') == 'ai_unclear' and 'Outsider' not in j.get('html', ''), j.get('code'))
queue(reply({'query': 'none', 'reason': 'unclear', 'clarify': 'Do you mean Ahmed Samy from Sales?', 'language': 'en'}))
st, j = ask(emp, 'is he late?')
check('...and one naming someone in the scope the person did not name: withheld the same way (no oracle; review 3.31.191, 1)',
      j.get('code') == 'ai_unclear' and 'Ahmed Samy' not in j.get('html', ''), j.get('code'))
php("$u=new WP_User(%s); $u->remove_cap('ews_ai_reports_ask'); $u->remove_cap('ews_view_reports');" % uid)

# ------------------------------------------------------------------ the weekly summary
php("delete_option('ews_ai_summaries');")
queue(*[reply({'summary': 'No notable change from the previous week.'})] * 3)
php("do_action('ews_ai_summary_tick');")
log = sent()
d = data_of(log[0]) if log else {}
check('the weekly summary is sent what stands out, the week and the lateness written', 'notable' in d and 'biggest_change' in d and d.get('week_label') and 'cur' in d.get('late_minutes_text', {}), list(d.keys()))
check('...and its instruction asks for the order', log and 'biggest_change' in instr(log[0]))

print('%d/%d passed' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
