"""Signing in before the shift starts (3.31.225, docs/tasks/early-sign-in.md): off by default and nothing changes; "Opens Before" on a
shift and on the company hours, from a day; when the button opens and what the page says; the real time is kept and the hours count from the
start; days before the change stay as they were; approved overtime before the shift (its own switch); a night shift; a database update that
has not finished.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_early_sign_in.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site.
"""
import html, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, break_writes, check, php, q, results, wp, HERE  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
EID = int(json.loads(php("echo file_get_contents(getenv('S').'/ids.json');").splitlines()[-1])['eid'])
CONFIG = '/wp-admin/admin.php?page=ews31-schedule-config'
FEATURES = '/wp-admin/admin.php?page=ews31-features'
KEEP = json.loads(php("$o=[];foreach(['ews_shifts','ews_working_hours','ews_feature_overtime','ews_overtime_opens_sign_in','ews_feature_face_signin'] as $k)$o[$k]=get_option($k,null);echo wp_json_encode($o);").splitlines()[-1])


def clock(hm, day=0):
    """The site's own time becomes hm, give or take a minute (WordPress cuts the seconds of a time zone), on the test's day (+day): the site's
    time zone is moved, nothing else. Returns that date."""
    return php("""$want=strtotime(gmdate('Y-m-d',strtotime('%s +%d days')).' %s UTC')+60;update_option('timezone_string','');
        update_option('gmt_offset',floor(($want-time())/60)/60);echo current_time('Y-m-d');""" % (DAY, day, hm)).splitlines()[-1]


DAY = php("echo gmdate('Y-m-d');").splitlines()[-1]


def call(method, *args):
    return json.loads(php("""$o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'%s');$m->setAccessible(true);echo wp_json_encode($m->invoke($o,%s));""" % (method, ','.join(json.dumps(a) for a in args))).splitlines()[-1])


def report(day):
    return json.loads(php("""$o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'report_days');$m->setAccessible(true);
        $e=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}ews_employees WHERE id=%%d",%d));$r=$m->invoke($o,[$e],'%s','%s')[0]??[];
        echo wp_json_encode(array_intersect_key($r,array_flip(['net_minutes','late_minutes','early_minutes','result','sign_in','counted_from','ot_actual','ot_approved'])));""".replace('$e=$wpdb', "$p=$wpdb->prefix;$e=$wpdb") % (EID, day, day)).splitlines()[-1])


def plan(day, status='Office'):
    php("$wpdb->query($wpdb->prepare(\"DELETE FROM {$wpdb->prefix}ews_schedule WHERE employee_id=%%d AND work_date=%%s\",%d,'%s'));$wpdb->insert($wpdb->prefix.'ews_schedule',['employee_id'=>%d,'work_date'=>'%s','status'=>'%s']);" % (EID, day, EID, day, status))


def log(day, kind, at):
    php("$wpdb->insert($wpdb->prefix.'ews_time_logs',['employee_id'=>%d,'user_id'=>2,'work_date'=>'%s','event_type'=>'%s','event_at'=>'%s','scheduled_status'=>'Office']);" % (EID, day, kind, at))


def clear(day):
    php("$wpdb->query(\"DELETE FROM {$wpdb->prefix}ews_time_logs WHERE employee_id=%d AND work_date='%s'\");$wpdb->query(\"DELETE FROM {$wpdb->prefix}ews_overtime_requests WHERE employee_id=%d\");" % (EID, day, EID))


def overtime(day, start, end, status='Approved'):
    php("$wpdb->insert($wpdb->prefix.'ews_overtime_requests',['employee_id'=>%d,'overtime_date'=>'%s','start_time'=>'%s','end_time'=>'%s','reason'=>'x','status'=>'%s']);if($wpdb->last_error)throw new Exception($wpdb->last_error);" % (EID, day, start, end, status))


def form(page, action):
    m = re.search(r'name="_wpnonce" value="([^"]+)"[^<]*<input type="hidden" name="_wp_http_referer"[^>]*><input type="hidden" name="action" value="%s"' % action, page)
    return m.group(1) if m else 'x'


def save_shifts(early, frm, morning='09:00', night='15', grace=10):
    f = {}
    for i, (sid, name, a, b, over, e) in enumerate([(101, 'Morning', morning, '17:00', 0, early), (103, 'Night', '22:00', '06:00', 1, night)]):
        f.update({'shifts[%d][id]' % i: sid, 'shifts[%d][name]' % i: name, 'shifts[%d][start]' % i: a, 'shifts[%d][end]' % i: b, 'shifts[%d][grace]' % i: grace, 'shifts[%d][sign_in_cutoff_minutes]' % i: 240, 'shifts[%d][active]' % i: 1})
        if over:
            f['shifts[%d][overnight]' % i] = 1
        if e is not None:
            f['shifts[%d][sign_in_early_minutes]' % i] = e
    return adm.post('ews31_shifts_save', _wpnonce=form(adm.req(CONFIG)[1], 'ews31_shifts_save'), times_from=frm, **f)[1]


def page_text():
    p = emp.req('/app/?ews_view=time')[1]
    box = re.search(r'<div class="ews-time-window.*?</div>', p, re.S)
    btn = re.search(r'<button class="ews-time-btn sign-in"[^>]*>', p)
    return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', '', box.group(0) if box else ''))).strip(), btn.group(0) if btn else '', p


def press(kind='sign_in'):
    p = emp.req('/app/?ews_view=time')[1]
    m = re.search(r'name="_wpnonce" value="([^"]+)"[^<]*<input type="hidden" name="_wp_http_referer"[^>]*><input type="hidden" name="action" value="ews31_time_event"><input type="hidden" name="event_type" value="%s"' % kind, p)
    st, qs, _ = emp.post('ews31_time_event', _wpnonce=m.group(1) if m else 'x', event_type=kind, face_verified=1, latitude=30.0444, longitude=31.2357, accuracy=10, location_timestamp=php('echo time()*1000;').splitlines()[-1])
    return qs.get('time_error', '') or qs.get('time_success', '')


def events(day):
    return [(r['event_type'], r['event_at'][11:16]) for r in q("SELECT event_type,event_at FROM {p}ews_time_logs WHERE employee_id=%d AND work_date='%s' ORDER BY event_at" % (EID, day))]


try:
    php("""update_option('ews_feature_face_signin',0,false);update_option('ews_feature_overtime',1,false);delete_option('ews_overtime_opens_sign_in');
        update_option('ews_shifts',[['id'=>101,'name'=>'Morning','start'=>'09:00','end'=>'17:00','grace'=>10,'sign_in_cutoff_minutes'=>240,'overnight'=>0,'active'=>1],
            ['id'=>103,'name'=>'Night','start'=>'22:00','end'=>'06:00','grace'=>10,'sign_in_cutoff_minutes'=>240,'overnight'=>1,'active'=>1]],false);
        update_option('ews_working_hours',['start'=>'08:00','normal_until'=>'16:00','end'=>'16:00'],false);
        $wpdb->update($wpdb->prefix.'ews_employees',['default_shift_id'=>101],['id'=>%d]);
        $o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'shift_history_seed');$m->setAccessible(true);$m->invoke($o);""" % EID)
    adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
    day = clock('08:45')
    yesterday = php("echo gmdate('Y-m-d',strtotime('%s -1 day'));" % day).splitlines()[-1]
    for x in (yesterday, day):
        plan(x)
    clear(day)

    # ------------------------------------------------------------ nothing set: as before
    text, btn, page = page_text()
    check('nothing set: at 8:45 the button is closed and the page says what it always said', text == 'Sign In is not available yet. Your working hours start at 9:00 AM.' and 'disabled' in btn and 'data-opens-in' not in btn, (text, btn))
    r = press()
    check('...a press is refused, with the same words as before', r == 'Sign In is not available yet. Your working hours start at 9:00 AM.' and events(day) == [], r)
    log(yesterday, 'sign_in', yesterday + ' 08:20:00'); log(yesterday, 'sign_out', yesterday + ' 17:00:00')
    was = report(yesterday)
    check('...a day an administrator recorded from 8:20 counts from 8:20, as it always did', was['net_minutes'] == 520 and 'counted_from' not in was, was)

    # ------------------------------------------------------------ 30 minutes, from today
    st, page, _ = adm.req(CONFIG)
    check('Schedule Configuration has the field for every shift and for the company hours, at 0', page.count('[sign_in_early_minutes]" value="0"') == 3 and 'name="early_minutes" value="0"' in page)
    qs = save_shifts(30, day)
    check('30 minutes on the morning shift from today: saved', qs.get('schedule_notice') == 'shifts_saved', qs)
    rows = q("SELECT from_date,sign_in_early_minutes m FROM {p}ews_shift_versions WHERE shift_id=101 ORDER BY from_date")
    check('...the days before keep 0 in the history', [(x['from_date'], x['m']) for x in rows] == [('2000-01-01', '0'), (day, '30')], rows)
    check('...so yesterday counts exactly as it did', report(yesterday) == was, report(yesterday))
    check('...the page shows the number and since when', 'value="30"' in adm.req(CONFIG)[1] and 'opens 30 min before' in adm.req(CONFIG)[1])
    before = q("SELECT COUNT(*) c FROM {p}ews_shift_versions")
    save_shifts(30, day)
    check('...saved again unchanged: no new row in the history', q("SELECT COUNT(*) c FROM {p}ews_shift_versions") == before)
    save_shifts(None, day, night=None)
    check('...a form from before the update, without the field, keeps it', call('working_hours', EID, day)['sign_in_early_minutes'] == 30)

    clock('08:12')
    text, btn, _ = page_text()
    check('at 8:12 the page says when it opens', text == 'Sign In is not available yet. It opens at 8:30 AM, and your working hours start at 9:00 AM.' and 'disabled' in btn, text)
    m = re.search(r'data-opens-in="(\d+)"', btn)
    check('...and counts the seconds to it', bool(m) and 900 < int(m.group(1)) < 1200, btn)
    r = press()
    check('...a press is refused with both times', r == 'Sign In is not available yet. It opens at 8:30 AM, and your working hours start at 9:00 AM.' and events(day) == [], r)
    clock('08:41')
    text, btn, page = page_text()
    check('at 8:41 it is open, and the page says from when the time counts', text == 'Sign In is available now. Your working hours start at 9:00 AM, and your time counts from then.' and 'disabled' not in btn and 'Open until 1:00 PM' in page, (text, btn))
    r = press()
    ev = events(day)
    check('...they sign in, on time, and the real time is kept', len(ev) == 1 and ev[0][0] == 'sign_in' and '08:40' <= ev[0][1] <= '08:43', (r, ev))
    text, _, _ = page_text()
    check('...the page says so', text.startswith('You are signed in. On Time recorded at 08:4') and text.endswith('Your time counts from 9:00 AM.'), text)
    clock('17:02')
    log(day, 'sign_out', day + ' 17:00:00')
    r = report(day)
    check('the day counts 8 hours, from 9:00; the Sign In shows as it was', r['net_minutes'] == 480 and r['counted_from'] == '09:00' and r['sign_in'] == ev[0][1] and r['late_minutes'] == 0 and r['result'] == 'Present', r)
    check('...My profile says the same', '8h 0m' in emp.req('/app/?ews_view=profile')[1])
    page = adm.req('/app/?ews_view=reports&report_type=attendance&start=%s&end=%s' % (day, day))[1]
    check('...the Daily Log too: 8:00, and "counted from 09:00" under the Sign In', 'counted from 09:00' in page and '8:00 / ' in page)
    page = adm.req('/app/?ews_view=reports&report_type=attendance&start=%s&end=%s' % (yesterday, yesterday))[1]
    check('...and not on yesterday', '<small>counted from' not in page and '8:40 / ' in page)
    check('...the Definitions of the exports say it, on a site that uses it', call('early_sign_in_used') is True)

    # ------------------------------------------------------------ approved overtime before the shift
    clear(day); clock('07:05')
    overtime(day, '07:00:00', '09:00:00')
    text, btn, _ = page_text()
    check('approved overtime 7:00 to 9:00, the switch off: nothing opens at 7:05', text.startswith('Sign In is not available yet. It opens at 8:30 AM'), text)
    page = adm.req(FEATURES)[1]
    check('the switch is on the Overtime card, off', 'name="overtime_opens_sign_in" value="1" >' in page or re.search(r'name="overtime_opens_sign_in" value="1"\s*>', page) is not None)
    nonce = re.search(r'name="_wpnonce" value="([^"]+)"', page[page.index('ews_features_save') - 400 if 'ews_features_save' in page else 0:])
    st, body, _ = adm.req('/wp-admin/admin-post.php', {'action': 'ews31_features_save', '_wpnonce': nonce.group(1) if nonce else 'x', 'section': 'overtime', 'format': 'json', 'overtime_enabled': 1, 'overtime_opens_present': 1, 'overtime_opens_sign_in': 1})
    on = php("$a=wp_load_alloptions();echo 'V='.($a['ews_overtime_opens_sign_in']??'none');")
    check('...turned on from the page, and read with the loaded options', 'V=1' in on, (st, body[:200], on))
    php("update_option('ews_overtime_opens_sign_in',1,true);")
    text, btn, _ = page_text()
    check('...at 7:05 Sign In is open, and the page names the overtime', text == 'Sign In is available now. You have approved overtime from 7:00 AM to 9:00 AM. It counts from the moment you sign in.' and 'disabled' not in btn, text)
    press(); ev = events(day)
    check('...they sign in', len(ev) == 1 and '07:04' <= ev[0][1] <= '07:07', ev)
    clock('17:02')
    text, _, _ = page_text()
    check('...no "counts from": all of it counts', 'counts from' not in text and text.startswith('You are signed in.'), text)
    log(day, 'sign_out', day + ' 17:00:00')
    late = int(ev[0][1][3:]); r = report(day)
    check('...the day counts from the Sign In, with the overtime in it once', abs(r['net_minutes'] - (600 - late)) <= 1 and abs(r['ot_actual'] - (120 - late)) <= 1 and r['ot_approved'] == 120 and 'counted_from' not in r, r)
    php("$wpdb->query(\"DELETE FROM {$wpdb->prefix}ews_time_logs WHERE employee_id=%d AND work_date='%s'\");" % (EID, day))
    log(day, 'sign_in', day + ' 07:00:00'); log(day, 'sign_out', day + ' 08:00:00')
    r = report(day)
    check('gone at 8:00: one hour of overtime, not two, and the early leave is the shift, not more', r['ot_actual'] == 60 and r['net_minutes'] == 60 and r['early_minutes'] == 480, r)
    check('...the Overtime page counts the same', call('overtime_attendance_summary', EID, day)['actual_approved_minutes'] == 60)
    for what, a, b, status in (('waiting for a decision', '07:00:00', '09:00:00', 'Pending'), ('that ends at 6:00', '05:00:00', '06:00:00', 'Approved')):
        clear(day); overtime(day, a, b, status); clock('07:05' if status == 'Pending' else '05:05')
        text, _, _ = page_text()
        check('overtime %s opens nothing' % what, text.startswith('Sign In is not available yet. It opens at 8:30 AM'), text)
    # "Opens Before" and overtime together: the page says what the reports will count.
    save_shifts(60, day)
    clear(day); overtime(day, '08:00:00', '09:00:00'); clock('08:05')
    for sw, what in ((0, 'off'), (1, 'on')):
        php("update_option('ews_overtime_opens_sign_in',%d,true);" % sw)
        text, _, _ = page_text()
        check('open since 8:00 for a shift of 9:00, overtime 8:00 to 9:00, the switch %s: the page says that it counts' % what, text == 'Sign In is available now. You have approved overtime from 8:00 AM to 9:00 AM. It counts from the moment you sign in.', text)
    clear(day); overtime(day, '08:30:00', '09:00:00')
    text, _, _ = page_text()
    check('...overtime that begins later: from then', text == 'Sign In is available now. You have approved overtime from 8:30 AM to 9:00 AM, and your time counts from then.', text)
    clear(day); overtime(day, '07:00:00', '08:00:00')
    text, _, _ = page_text()
    check('...overtime that is over: from the start of the shift', text == 'Sign In is available now. Your working hours start at 9:00 AM, and your time counts from then.', text)
    clear(day); save_shifts(30, day)
    clock('09:20')
    b = call('sign_in_window_bounds', EID)
    check('after the start the window still says when it opened (the API reads it)', b['start'] - b['opens'] == 1800, b)

    # ------------------------------------------------------------ a later day, and a form from before the update
    later = php("echo gmdate('Y-m-d',strtotime('%s +4 days'));" % day).splitlines()[-1]
    qs = save_shifts(45, later)
    check('45 minutes from a later day: today keeps 30', qs.get('schedule_notice') == 'shifts_saved' and call('shift_times_on', 101, day)['sign_in_early_minutes'] == 30 and call('shift_times_on', 101, later)['sign_in_early_minutes'] == 45, qs)
    save_shifts(30, day)
    check('...the form saved as it shows today keeps the later change', call('shift_times_on', 101, later)['sign_in_early_minutes'] == 45)
    save_shifts(None, later, night=None, grace=12)
    v = call('shift_times_on', 101, later)
    check('...a form without the field, saved from that day with another grace, keeps the 45 of that day', (v['sign_in_early_minutes'], v['grace']) == (45, 12), v)
    php("$wpdb->query(\"DELETE FROM {$wpdb->prefix}ews_shift_versions WHERE from_date='%s'\");" % later)
    save_shifts(30, day)

    # ------------------------------------------------------------ a press sent later (offline), decided for its own moment
    at = lambda hm: php("echo strtotime('%s %s:00');" % (day, hm)).splitlines()[-1]
    check('decided for a past moment, as an offline press is: 8:35 open, 8:25 not', call('sign_in_window_open', EID, int(at('08:35'))) is True and call('sign_in_window_open', EID, int(at('08:25'))) is False)

    # ------------------------------------------------------------ a night shift, yesterday's still open
    php("$wpdb->update($wpdb->prefix.'ews_employees',['default_shift_id'=>103],['id'=>%d]);$wpdb->query(\"UPDATE {$wpdb->prefix}ews_employee_shift_periods SET shift_id=103 WHERE employee_id=%d\");$wpdb->query(\"DELETE FROM {$wpdb->prefix}ews_time_logs WHERE employee_id=%d\");" % (EID, EID, EID))
    log(yesterday, 'sign_in', yesterday + ' 22:00:00')
    clock('21:30')
    check('a night shift of yesterday with no Sign Out: at 21:30 the page is still on it', call('attendance_day', EID) == yesterday, call('attendance_day', EID))
    clock('21:50')
    check('...at 21:50 Sign In of tonight is open (15 minutes before), and the page moves on', call('attendance_day', EID) == day, call('attendance_day', EID))
    php("$wpdb->query(\"DELETE FROM {$wpdb->prefix}ews_schedule WHERE employee_id=%d AND work_date='%s'\");" % (EID, day))
    check('...unless tonight is a day off: yesterday\'s Sign Out stays there until 22:00, as before', call('attendance_day', EID) == yesterday, call('attendance_day', EID))
    plan(day)
    press(); ev = events(day)
    check('...the Sign In belongs to tonight, on time', len(ev) == 1 and ev[0][0] == 'sign_in' and '21:46' <= ev[0][1] <= '21:59', ev)
    morning = clock('05:59', 1)
    check('...after midnight it is still that shift', call('attendance_day', EID) == day, morning)
    log(day, 'sign_out', morning + ' 06:00:00')
    r = report(day)
    check('...and counts from 22:00', r['net_minutes'] == 480 and r['counted_from'] == '22:00', r)

    # ------------------------------------------------------------ the company hours, for whoever has no shift
    php("$wpdb->update($wpdb->prefix.'ews_employees',['default_shift_id'=>0],['id'=>%d]);$wpdb->query(\"UPDATE {$wpdb->prefix}ews_employee_shift_periods SET shift_id=0 WHERE employee_id=%d\");$wpdb->query(\"DELETE FROM {$wpdb->prefix}ews_time_logs WHERE employee_id=%d\");" % (EID, EID, EID))
    clock('07:50')
    hours = dict(work_start='08:00', work_end='16:00', grace_period=10, absent_after=120, times_from=day)
    st, qs, _ = adm.post('ews31_working_hours_save', _wpnonce=form(adm.req(CONFIG)[1], 'ews31_working_hours_save'), early_minutes=20, **hours)
    text, _, _ = page_text()
    check('the company hours open 20 minutes before too', qs.get('schedule_notice') == 'hours_saved' and text.startswith('Sign In is available now. Your working hours start at 8:00 AM') and 'sign_in_early_minutes' not in call('working_hours', EID, yesterday), (qs, text))
    st, qs, _ = adm.post('ews31_working_hours_save', _wpnonce=form(adm.req(CONFIG)[1], 'ews31_working_hours_save'), **hours)
    check('...a form without the field keeps it', call('working_hours', EID, day)['sign_in_early_minutes'] == 20, qs)

    # ------------------------------------------------------------ back to 0
    qs = save_shifts(0, day, night=0)
    stored = php("echo 'S='.wp_json_encode(get_option('ews_shifts'));")
    check('back to 0: the saved shifts look as they did before the update', qs.get('schedule_notice') == 'shifts_saved' and 'sign_in_early_minutes' not in stored, stored)

    # ------------------------------------------------------------ the database update has not finished
    php("$wpdb->query(\"ALTER TABLE {$wpdb->prefix}ews_shift_versions DROP COLUMN sign_in_early_minutes\");")
    n = q("SELECT COUNT(*) c FROM {p}ews_shift_versions")
    qs = save_shifts(0, day, morning='09:15', night=0)
    check('without the new column a change of times is saved as before', qs.get('schedule_notice') == 'shifts_saved' and call('shift_times_on', 101, day)['start'] == '09:15' and q("SELECT COUNT(*) c FROM {p}ews_shift_versions") == n, qs)
    before = (php("echo 'S='.wp_json_encode(get_option('ews_shifts'));"), q("SELECT shift_id,from_date,start_time FROM {p}ews_shift_versions ORDER BY id"))
    break_writes('ews_shift_versions', 'ALTER')
    qs = save_shifts(25, day, morning='09:15', night=0)
    break_writes()
    check('...while it cannot be added, early minutes are refused and nothing is saved or lost', qs.get('schedule_error') == 'early_schema'
          and before == (php("echo 'S='.wp_json_encode(get_option('ews_shifts'));"), q("SELECT shift_id,from_date,start_time FROM {p}ews_shift_versions ORDER BY id")), qs)
    qs = save_shifts(25, day, morning='09:15', night=0)
    check('...and the first early minutes add the column', qs.get('schedule_notice') == 'shifts_saved' and [x['m'] for x in q("SELECT sign_in_early_minutes m FROM {p}ews_shift_versions WHERE shift_id=101 AND from_date='%s'" % day)] == ['25'], qs)
finally:
    break_writes()
    php("""foreach(json_decode('%s',true) as $k=>$v)$v===null?delete_option($k):update_option($k,$v,$k==='ews_overtime_opens_sign_in');
        update_option('timezone_string','UTC');update_option('gmt_offset',0);
        foreach(['ews_employee_shift_periods','ews_shift_versions','ews_overtime_requests','ews_time_logs'] as $t)$wpdb->query("DELETE FROM {$wpdb->prefix}$t");
        $wpdb->query("UPDATE {$wpdb->prefix}ews_employees SET default_shift_id=0");""" % json.dumps(KEEP).replace("'", "\\'"))
print('%d/%d passed' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
