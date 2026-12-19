"""Ramadan working hours (3.31.186, docs/tasks/ramadan-hours.md), over HTTP and through the plugin's own methods:
- off by default: nothing changes (the card says so; no Ramadan columns, chip or note; a Ramadan day counts as any day);
- the switch (Feature Configuration, the Ramadan card's own save): from the first day when it is ahead; an Audit Log row;
- Schedule Configuration: Ramadan times per shift and for the company hours, only while on; a half-filled pair saves nothing;
- working_hours() on a Ramadan day: the Ramadan times (lateness from them), the pay minute value from the normal ones; the days
  around it, and people excepted, keep the normal times;
- the dates: a day either side of the calculation, 29 or 30 days, a day that has begun never moves;
- during Ramadan: the "Ramadan hours" chip (Sign In page, My profile, Employee Profile), the Auto Attendance note;
- the daily check: the review notice 7 days before (Settings managers), the day-before notice (only those it applies to), once;
- switched off: the days ahead count as normal again.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_ramadan.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes Workforce One test data; never run
against a real site.
"""
import datetime, json, os, re, sys, urllib.parse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results, wp, HERE  # noqa: E402
from e2e_features_forms import page_fields  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-features'
CONFIG = '/wp-admin/admin.php?page=ews31-schedule-config'
AUTO = '/wp-admin/admin.php?page=ews31-auto-attendance'
POST = '/wp-admin/admin-post.php'
OPTS = ['ews_feature_ramadan', 'ews_ramadan', 'ews_ramadan_times', 'ews_ramadan_checked']

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
IDS = json.load(open(os.path.join(sys.argv[1], 'ids.json')))
EID, UID = IDS['eid'], IDS['uid']
php("foreach(%s as $o)delete_option($o); $wpdb->query(\"DELETE FROM {$p}ews_audit_log\"); $wpdb->query(\"DELETE FROM {$p}ews_notifications\");"
    "update_option('ews_working_hours',['start'=>'08:00','end'=>'17:00','grace'=>10],false);" % json.dumps(OPTS).replace('"', "'"))


def call(method, *args):
    out = php("$o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'%s');$m->setAccessible(true);echo wp_json_encode($m->invoke($o%s));"
              % (method, ''.join(',' + json.dumps(a) for a in args)))
    return json.loads(out.splitlines()[-1])


def hours(d, eid=EID):
    return call('working_hours', eid, d)


def opt(name):
    return json.loads(php("echo wp_json_encode(get_option('%s',null));" % name).splitlines()[-1])


def today(n=0):
    return (datetime.date.fromisoformat(php("echo current_time('Y-m-d');").splitlines()[-1]) + datetime.timedelta(days=n)).isoformat()


def times_of(sid):
    t = opt('ews_ramadan_times') or {}
    return t.get(str(sid)) if isinstance(t, dict) else (t[sid] if isinstance(t, list) and sid < len(t) else None)


def daily(state):
    """The daily check run with this state, in one request (WordPress runs the check on init: a separate write would come after it)."""
    php("update_option('ews_ramadan',json_decode('%s',true),true); delete_option('ews_ramadan_checked');"
        "$o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'ramadan_forget');$m->setAccessible(true);$m->invoke($o);$o->ramadan_daily();" % json.dumps(state))


def card(sess, **changes):
    """The Ramadan card saved alone (the page's own fields, with changes; None removes a field)."""
    fields = [(k, v) for k, v in page_fields(sess) if k.split('[')[0] not in changes]
    for k, v in changes.items():
        if v is None:
            continue
        for one in (v if isinstance(v, list) else [v]):
            fields.append((k + '[]' if isinstance(v, list) else k, one))
    st, body, _ = sess.req(POST, urllib.parse.urlencode(fields + [('section', 'ramadan'), ('format', 'json')]).encode())
    try:
        return st, json.loads(body)
    except ValueError:
        return st, body


def config_form(sess, action, **changes):
    """A Schedule Configuration form as the page sends it, with changes."""
    st, page, _ = sess.req(CONFIG)
    at = page.find('name="action" value="%s"' % action)
    start = page.rindex('<form', 0, at)
    form = page[start:page.index('</form>', at)]
    data = []
    for m in re.finditer(r'<input([^>]*)>', form):
        a = m.group(1)
        name = re.search(r'name="([^"]+)"', a)
        if not name:
            continue
        typ = (re.search(r'type="([^"]+)"', a) or [None, 'text'])[1]
        val = re.search(r'value="([^"]*)"', a)
        if typ == 'checkbox' and 'checked' not in a:
            continue
        data.append((name.group(1), val.group(1) if val else ''))
    data = [(k, v) for k, v in data if k not in changes and not k.startswith('new_shift')] + [(k, v) for k, v in changes.items() if v is not None]
    st, body, h = sess.req(POST, urllib.parse.urlencode(data).encode())
    return st, h.get('Location', '')


adm = Session('admin', 'admin')
emp = Session('emp1', 'emp1pass')
RD = '2027-02-15'   # inside Ramadan 1448 (8 Feb – 8 Mar 2027)

# ---------------------------------------------------------------- off by default
st, page, _ = adm.req(PAGE)
check('off by default: the card says nothing changes, no date or people controls', 'id="ews-ramadan"' in page
      and 'Off: nothing changes' in page and 'name="ramadan_first"' not in page and 'name="ramadan_except[]"' not in page)
check('...it shows the next Ramadan as calculated', re.search(r'Ramadan 1448: Mon 8 Feb 2027 – Mon 8 Mar 2027 · 29 days', page), re.findall(r'Ramadan 14\d\d:[^<]*', page))
st, page, _ = adm.req(CONFIG)
check('...Schedule Configuration has no Ramadan columns', st == 200 and 'Ramadan start' not in page and 'ramadan_times_present' not in page)
st, page, _ = adm.req(AUTO)
check('...Auto Attendance has no note', st == 200 and 'ews-auto-ramadan' not in page)
h = hours(RD)
check('...a Ramadan day counts as any day', h['start'] == '08:00' and h['end'] == '17:00' and 'ramadan' not in h, h)
check('...and nothing was written', all(opt(o) is None for o in OPTS))
st, _ = config_form(adm, 'ews31_working_hours_save', **{'ramadan_times_present': '1', 'ramadan[0][start]': '09:00', 'ramadan[0][end]': '15:00'})
check('...a post with Ramadan times while it is off saves none', opt('ews_ramadan_times') is None)

# ---------------------------------------------------------------- the switch
st, r = card(adm, ramadan_enabled='1')
check('switched on (the card\'s own save)', st == 200 and isinstance(r, dict) and r.get('ok'), (st, r))
state = opt('ews_ramadan')
y = (state or {}).get('years', {}).get('1448', {})
check('...it counts from the first day (Ramadan is ahead), the calculation kept', y.get('on') == [['2027-02-08', None]] and y.get('calc_first') == '2027-02-08'
      and y.get('calendar') == 'umalqura', state)
check('...one Audit Log row', len(q("SELECT id FROM {p}ews_audit_log WHERE action='ramadan_update'")) == 1)
h = hours(RD)
check('...no shift has Ramadan times yet: still the normal times', h['start'] == '08:00' and 'ramadan' not in h, h)
st, page, _ = adm.req(PAGE)
check('...the card: the dates, the people, the warning that no shift has times', 'name="ramadan_first"' in page and 'name="ramadan_except[]"' in page
      and 'No shift has Ramadan times yet' in page)

# ---------------------------------------------------------------- Schedule Configuration
st, page, _ = adm.req(CONFIG)
check('Schedule Configuration while on: Ramadan start / end for the company hours and each shift', 'name="ramadan[0][start]"' in page
      and page.count('ramadan_times_present') == 2 and 'Ramadan start' in page)
st, loc = config_form(adm, 'ews31_working_hours_save', **{'ramadan[0][start]': '09:00', 'ramadan[0][end]': ''})
check('a half-filled pair: refused, nothing saved', 'schedule_error=ramadan_times' in loc and opt('ews_ramadan_times') is None, loc)
st, loc = config_form(adm, 'ews31_working_hours_save', **{'ramadan[0][start]': '09:00', 'ramadan[0][end]': '15:00'})
check('the company hours\' Ramadan times saved from today', 'hours_saved' in loc and times_of(0) == [{'from': today(), 'start': '09:00', 'end': '15:00'}], (loc, opt('ews_ramadan_times')))
check('...one Audit Log row', len(q("SELECT id FROM {p}ews_audit_log WHERE action='ramadan_times_update'")) == 1)
h = hours(RD)
check('a Ramadan day: the Ramadan times, the normal ones kept for the pay minute value', h['start'] == '09:00' and h['end'] == '15:00' and h.get('ramadan') == 1
      and h.get('base_start') == '08:00' and h.get('base_end') == '17:00', h)
check('...the day before and the day after: the normal times', 'ramadan' not in hours('2027-02-07') and 'ramadan' not in hours('2027-03-09')
      and hours('2027-03-09')['start'] == '08:00')
check('...the payroll minute value is the normal shift\'s (as on the same weekday before Ramadan)', call('payroll_day_minutes', EID, RD) == call('payroll_day_minutes', EID, '2027-02-01'),
      (call('payroll_day_minutes', EID, RD), call('payroll_day_minutes', EID, '2027-02-01')))
st, loc = config_form(adm, 'ews31_working_hours_save')
check('saved again unchanged: no new Audit Log row', len(q("SELECT id FROM {p}ews_audit_log WHERE action='ramadan_times_update'")) == 1)
# a shift's Ramadan times (a shift made for this test)
php("$s=get_option('ews_shifts',[]);$s=is_array($s)?$s:[];$s[]=['id'=>9001,'name'=>'Night RM','start'=>'22:00','end'=>'06:00','grace'=>10,'sign_in_cutoff_minutes'=>240,'overnight'=>1,'active'=>1];"
    "update_option('ews_shifts',$s,false);update_option('ews_shifts_highest_id',9001,false);")
st, loc = config_form(adm, 'ews31_shifts_save', **{'ramadan[9001][start]': '21:00', 'ramadan[9001][end]': '03:00'})
check('a shift\'s Ramadan times (crossing midnight) saved with the shifts', 'shifts_saved' in loc and times_of(9001) == [{'from': today(), 'start': '21:00', 'end': '03:00'}], (loc, opt('ews_ramadan_times')))
st, page, _ = adm.req(PAGE)
check('...the card lists it', '21:00 – 03:00' in page and '09:00 – 15:00' in page and 'No shift has Ramadan times yet' not in page)

# ---------------------------------------------------------------- exceptions
st, r = card(adm, ramadan_except=[str(EID)])
check('a person excepted (from today)', isinstance(r, dict) and r.get('ok') and opt('ews_ramadan')['except'] == {str(EID): [[today(), None]]}, (r, opt('ews_ramadan')))
st, page, _ = adm.req(PAGE)
check('...shown selected on the card', re.search(r'<option value="%d"\s+selected' % EID, page))
h = hours(RD)
check('...keeps the normal times on a Ramadan day', h['start'] == '08:00' and 'ramadan' not in h, h)
st, r = card(adm, ramadan_except=None)
check('...removed the same day: as if never', opt('ews_ramadan')['except'] in ({}, []) and hours(RD).get('ramadan') == 1, opt('ews_ramadan'))

# ---------------------------------------------------------------- the dates
st, r = card(adm, ramadan_first='2027-02-09', ramadan_last='2027-03-09')
y = opt('ews_ramadan')['years']['1448']
check('the first day moved a day (the sighting), the last with it', isinstance(r, dict) and r.get('ok') and y['first'] == '2027-02-09' and y['last'] == '2027-03-09', (r, y))
check('...the old first day counts as normal now', 'ramadan' not in hours('2027-02-08') and hours('2027-03-09').get('ramadan') == 1)
st, r = card(adm, ramadan_first='2027-02-10', ramadan_last='2027-03-09')
check('two days from the calculation: refused', st == 422 and isinstance(r, dict) and r.get('error') == 'ramadan_first' and opt('ews_ramadan')['years']['1448']['first'] == '2027-02-09', (st, r))
st, r = card(adm, ramadan_first='2027-02-07', ramadan_last='2027-03-09')
check('31 days: refused', st == 422 and isinstance(r, dict) and r.get('error') == 'ramadan_length', (st, r))
st, r = card(adm, ramadan_first='2027-02-07', ramadan_last='2027-03-07')
check('the first day moved a day earlier (review): that day counts as Ramadan, the old last day does not',
      isinstance(r, dict) and r.get('ok') and hours('2027-02-07').get('ramadan') == 1 and 'ramadan' not in hours('2027-03-08'), (r, opt('ews_ramadan')['years']['1448']))
card(adm, ramadan_first='2027-02-08', ramadan_last='2027-03-08')
check('...and back', hours('2027-02-08').get('ramadan') == 1 and 'ramadan' not in hours('2027-02-07'))

# ---------------------------------------------------------------- the daily check
st0 = opt('ews_ramadan')
fake = dict(st0)
fake['years'] = dict(st0['years'])
fake['years']['1448'] = dict(st0['years']['1448'], first=today(5), last=today(33), calc_first=today(5), calc_last=today(33), on=[[today(5), None]])
daily(fake)
n = q("SELECT user_id,title FROM {p}ews_notifications ORDER BY id")
check('five days before: the Settings managers are told to review the dates', any(x['title'] == 'Review the Ramadan dates' for x in n)
      and not any(x['title'] == 'Ramadan hours from tomorrow' for x in n), n)
php("$o=new EWS_Manager_V31_1();$o->ramadan_daily();")
check('...once (the same day again: nothing)', len(q("SELECT id FROM {p}ews_notifications")) == len(n))
fake['years']['1448'].update(first=today(1), last=today(29), calc_first=today(1), calc_last=today(29), on=[[today(1), None]])
php("$wpdb->query(\"DELETE FROM {$p}ews_notifications\");")
daily(fake)
n = q("SELECT user_id,title,message FROM {p}ews_notifications WHERE title='Ramadan hours from tomorrow'")
check('the day before: the employee is told their Ramadan times', len(n) == 1 and int(n[0]['user_id']) == UID and '09:00' in n[0]['message'] and '15:00' in n[0]['message'], n)
st, r = card(adm, ramadan_first=today(2), ramadan_last=today(30))
n2 = q("SELECT user_id,title,message FROM {p}ews_notifications WHERE title='Normal hours are back tomorrow'")
check('...the first day moved a day later that evening (the sighting): the same people are told tomorrow is normal after all',
      isinstance(r, dict) and r.get('ok') and len(n2) == 1 and int(n2[0]['user_id']) == UID and '08:00' in n2[0]['message'], (r, n2))
php("$o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'ramadan_notices');$m->setAccessible(true);$m->invoke($o);")
check('...told once', len(q("SELECT id FROM {p}ews_notifications WHERE title IN ('Normal hours are back tomorrow','Ramadan hours from tomorrow')")) == 2)

# ---------------------------------------------------------------- during Ramadan
fake['years']['1448'].update(first=today(-2), last=today(26), calc_first=today(-2), calc_last=today(26), on=[[today(-2), None]])
daily(fake)
h = hours(today())
check('today in Ramadan: today\'s hours are the Ramadan ones', h.get('ramadan') == 1 and h['start'] == '09:00', h)
st, page, _ = emp.req('/app/?ews_view=time')
check('...the Sign In page shows "Ramadan hours" beside them', st == 200 and 'wfo-rm-chip' in page, st)
st, page, _ = emp.req('/app/?ews_view=profile')
check('...My profile too', 'wfo-rm-chip' in page)
st, page, _ = adm.req('/wp-admin/admin.php?page=ews31-employee-profile&employee_id=%d' % EID)
check('...and the Employee Profile', 'Ramadan hours' in page, st)
st, page, _ = adm.req(AUTO)
check('...Auto Attendance has its note', 'id="ews-auto-ramadan"' in page)
st, page, _ = adm.req(PAGE)
check('...the card: the first day has begun (it cannot change), day 3', 'started: it cannot change' in page and 'Day 3 of 29' in page)
st, r = card(adm, ramadan_first=today(-1), ramadan_last=today(27))
check('...moving a day that has begun: refused', st == 422 and isinstance(r, dict) and r.get('error') == 'ramadan_started', (st, r))
n = q("SELECT title FROM {p}ews_notifications WHERE title='Ramadan hours from tomorrow'")
check('...no new notice while it runs (only the day before)', len(n) == 1, n)

# ---------------------------------------------------------------- switched off
st, r = card(adm, ramadan_enabled=None)
y = opt('ews_ramadan')['years']['1448']
check('switched off: it stops today (today stays as it started)', isinstance(r, dict) and r.get('ok') and y['on'] == [[today(-2), today()]] and int(opt('ews_feature_ramadan') or 0) == 0, (r, y))
check('...tomorrow counts as normal', 'ramadan' not in hours(today(1)) and hours(today()).get('ramadan') == 1)
st, page, _ = adm.req(CONFIG)
check('...Schedule Configuration hides the columns again', 'Ramadan start' not in page)

php("foreach(%s as $o)delete_option($o); $s=array_values(array_filter((array)get_option('ews_shifts',[]),function($x){return (int)$x['id']!==9001;})); update_option('ews_shifts',$s,false);"
    % json.dumps(OPTS).replace('"', "'"))
check('the site is left as found', all(opt(o) is None for o in OPTS))
print('%d/%d passed' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
