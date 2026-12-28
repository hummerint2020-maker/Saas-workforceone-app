"""Employee journey, the first days (3.31.222, docs/tasks/employee-journey.md; mockup docs/mockups/employee-journey/), HTTP on a real site.

Pins: off = no tables, no menu, no job, every action refuses; turning it on makes the tables and opens nothing; the list (suggested, written,
changed by two people at once, by department) and who HR, IT and payroll are (a department, people by name, both); someone new is on the road and
nowhere else, the same form twice is one person, a write that fails midway or a lost connection leaves nothing; who sees and does what, also by
address; done, undone, not needed, a step more; a first day that moves; "Add to Employees" with a hiring date ahead of today, for them only (form,
profile, file); declined, back, deleted after six months; the messages: new steps once, reminders on the day and two working days later, never a name;
off again keeps everything.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_journey.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin) at http://127.0.0.1:8080. Wipes the audit log and notifications.
WFO_RACE_URL: a server with several workers (default: the same one), for the same form sent at the same moment.
"""
import datetime, html, json, os, re, shutil, sys, threading, urllib.parse, urllib.request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import HERE, Session, check, php, q, results, wp  # noqa: E402

RACE = os.environ.get('WFO_RACE_URL', 'http://127.0.0.1:8080')
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
OPTS = ['ews_feature_journey', 'ews_journey_made', 'ews_journey_groups', 'ews_journey_reminded_on', 'ews_e2e_jr', 'ews_role_permissions', 'gmt_offset', 'timezone_string', 'ews_working_days', 'ews_feature_substitutes']
DROP = "foreach(['ews_journey_list','ews_journeys','ews_journey_steps'] as $t)$wpdb->query(\"DROP TABLE IF EXISTS {$p}$t\");wp_clear_scheduled_hook('ews_journey_tick');"
php("""file_put_contents(getenv('S').'/journey.ser',serialize($wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE (option_name LIKE 'ews\\\\_%' AND option_name NOT LIKE '%transient%') OR option_name IN ('gmt_offset','timezone_string')",ARRAY_A)));
    foreach(""" + repr(OPTS[:6]) + """ as $o)delete_option($o);""" + DROP)
MU = php("wp_mkdir_p(WPMU_PLUGIN_DIR);echo WPMU_PLUGIN_DIR;") + '/ews-e2e-journey.php'
shutil.copy(os.path.join(HERE, 'e2e_journey_mu.php'), MU)


def restore():
    if os.path.exists(MU):
        os.unlink(MU)
    php("""foreach(""" + repr(OPTS) + """ as $o)delete_option($o);   // put back below when they were there
        foreach(unserialize(file_get_contents(getenv('S').'/journey.ser')) as $o)$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s) ON DUPLICATE KEY UPDATE option_value=VALUES(option_value),autoload=VALUES(autoload)",$o['option_name'],$o['option_value'],$o['autoload']));
        $ids=$wpdb->get_col("SELECT id FROM {$p}ews_employees WHERE email LIKE '%@jr.example.com'");
        if($ids)$wpdb->query("DELETE FROM {$p}ews_employee_relationships WHERE employee_id IN (".implode(',',$ids).")");
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE email LIKE '%@jr.example.com'");$wpdb->query("DELETE FROM {$p}ews_departments WHERE name LIKE 'Jr %'");
        remove_role('ews_e2e_jr');foreach(['ews_feature_journey','ews_journey_made'] as $o)delete_option($o);   // an earlier suite may have turned it on: with the tables gone it is off
        wp_cache_flush();""" + DROP)


def main():
    clean = lambda s: re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', s))).strip()
    ids = json.loads(php("""
        foreach(['ews_audit_log','ews_notifications','ews_company_calendar','ews_employee_relationships'] as $t)$wpdb->query("DELETE FROM {$p}$t");
        update_option('ews_working_days',[0,1,2,3,4,5,6],false);update_option('timezone_string','');update_option('gmt_offset',0);
        foreach(['Jr People','Jr Tech','Jr Sales'] as $n){$wpdb->query($wpdb->prepare("DELETE FROM {$p}ews_departments WHERE name=%s",$n));$wpdb->insert($p.'ews_departments',['name'=>$n,'code'=>sanitize_title($n),'active'=>1]);$o[$n]=(int)$wpdb->insert_id;}
        add_role('ews_e2e_jr','Jr employees manager',['read'=>true,'ews_manage_employees'=>true]);
        $mk=function($login,$role,$name,$d)use($wpdb,$p){$u=0;if($role!==''){$u=username_exists($login)?:wp_create_user($login,$login.'pass',$login.'@jr.example.com');$w=new WP_User($u);foreach((array)$w->caps as $c=>$v)$w->remove_cap($c);$w->set_role($role);}
            $wpdb->insert($p.'ews_employees',['name'=>$name,'domain_name'=>$login,'email'=>$login.'@jr.example.com','active'=>1,'attendance_enabled'=>1,'department_id'=>$d]+($u?['wp_user_id'=>$u]:[]));return [(int)$wpdb->insert_id,$u];};
        $o['hr']=$mk('jrhr','ews_e2e_jr','Hala People',$o['Jr People']);$o['hr2']=$mk('jrhr2','subscriber','Huda People',$o['Jr People']);
        $o['it']=$mk('jrit','subscriber','Islam Named',0);$o['tech']=$mk('jrtech','subscriber','Tamer Tech',$o['Jr Tech']);
        $o['boss']=$mk('jrboss','subscriber','Basma Boss',$o['Jr Sales']);$o['other']=$mk('jrother','subscriber','Omar Other',$o['Jr Sales']);
        $o['pay']=$mk('jrpay','subscriber','Paula Pay',0);$o['ghost']=$mk('jrghost','','Gamal Ghost',0);
        echo $wpdb->last_error,wp_json_encode($o);""").splitlines()[-1])
    E = {k: v[0] for k, v in ids.items() if isinstance(v, list)}
    U = {k: v[1] for k, v in ids.items() if isinstance(v, list)}
    D = {k[3:]: v for k, v in ids.items() if not isinstance(v, list)}
    who = {k: Session('jr' + k, 'jr' + k + 'pass') for k in ('hr', 'hr2', 'it', 'tech', 'boss', 'other', 'pay')}
    adm = who['adm'] = Session('admin', 'admin')
    now = datetime.datetime.utcnow()

    def clock(days, hour=10):
        """The site's time: so many days from today at this hour, through its own time zone (up to four days)."""
        t = datetime.datetime.combine(now.date() + datetime.timedelta(days=days), datetime.time(hour, 5))
        h = round((t - datetime.datetime.utcnow()).total_seconds() / 3600)
        php("update_option('gmt_offset',%d);" % h)
        return php("echo current_time('Y-m-d');")
    T = datetime.date.fromisoformat(clock(0))
    day = lambda n: (T + datetime.timedelta(days=n)).isoformat()
    ref = lambda k: {'hr': 'Hala People', 'it': 'Islam Named', 'boss': 'Basma Boss', 'pay': 'Paula Pay', 'other': 'Omar Other', 'ghost': 'Gamal Ghost'}[k] + ' · #%d' % E[k]

    def feature(on):
        page = adm.req('/wp-admin/admin.php?page=ews31-features')[1]
        n = re.search(r'name="action" value="ews31_features_save".*?name="_wpnonce" value="([^"]+)"|name="_wpnonce" value="([^"]+)"[^>]*>.{0,400}?value="ews31_features_save"', page, re.S)
        return adm.req('/wp-admin/admin-post.php', {'action': 'ews31_features_save', '_wpnonce': n.group(1) or n.group(2), 'section': 'journey', 'journey_present': '1', **({'journey_enabled': '1'} if on else {})})

    def page(k, **a):
        return who[k].req('/app/?' + urllib.parse.urlencode({'ews_view': 'journey', **a}))[1]

    def form(p, action, near=''):
        f = [x for x in re.findall(r'<form method="post".*?</form>', p, re.S) if 'value="ews_journey_%s"' % action in x and near in html.unescape(x)]
        return {html.unescape(k): html.unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*?name="([^"]+)" value="([^"]*)"', f[0])} if f else None

    def post(k, data):
        """@return the query values of where it goes, and the status"""
        st, body, h = who[k].req('/wp-admin/admin-post.php', data)
        u = urllib.parse.parse_qs(urllib.parse.urlparse(h.get('Location', '')).query)
        return {a: v[0] for a, v in u.items()} | {'_st': st, '_body': body[:300]}
    said = lambda r: r.get('j_done') or r.get('j_error') or r['_st']
    act = lambda k, p, action, near='', **a: post(k, {**(form(p, action, near) or {'action': 'none'}), **a})

    def step(p, title):
        """One step as shown on a page: its text, '' = not there."""
        return next((clean(x) for x in re.findall(r'<li class="jr-step.*?</li>', p, re.S) if title in html.unescape(x)), '')
    steps = lambda p: [clean(re.search(r'<b dir="auto">(.*?)(?:<i>.*?)?</b>', x, re.S).group(1)) for x in re.findall(r'<li class="jr-step.*?</li>', p, re.S)]
    onroad = lambda k: page(k)
    asked = lambda k: [x for x in steps(page(k).split('id="jr-others"')[0])]
    count = lambda t, w='1=1': int(q("SELECT COUNT(*) n FROM {p}ews_%s WHERE %s" % (t, w))[0]['n'])
    broken = lambda what='', how='fail': php("update_option('ews_e2e_jr',['%s'=>'%s'],false);" % (how, what) if what else "delete_option('ews_e2e_jr');")
    tick = lambda: php("$wpdb->query(\"DELETE FROM {$p}ews_notifications\");do_action('ews_journey_tick');")
    told = lambda k=None: ([x['message'] for x in q("SELECT message FROM {p}ews_notifications WHERE user_id=%d" % U[k])] if k else sorted(a for a in U if U[a] and q("SELECT id FROM {p}ews_notifications WHERE user_id=%d" % U[a])))
    tables = lambda: len(q("SHOW TABLES LIKE '{p}ews_journey%'"))
    cron = lambda: php("echo wp_next_scheduled('ews_journey_tick')?1:0;")

    # ---------------------------------------------------------------- off
    home = adm.req('/app/')[1]
    check('off: no tables, no job, no menu, the address shows the Dashboard', tables() == 0 and cron() == '0' and 'ews_view=journey' not in home and 'wfo-jr' not in page('adm'), (tables(), cron()))
    check('off: every action refuses', all(who['adm'].req('/wp-admin/admin-post.php', {'action': 'ews_journey_' + a})[0] == 403 for a in ('open', 'leave', 'told', 'stay', 'review', 'tick', 'undo', 'skip', 'add', 'day', 'details', 'decline', 'reopen', 'link', 'unlink', 'remind', 'list', 'starter', 'groups')))
    nav = adm.req('/wp-admin/admin.php?page=ews31-navigation')[1]
    check('off: not on View Navigation or Notification Settings', 'Journey' not in clean(nav) and 'journey' not in adm.req('/wp-admin/admin.php?page=ews31-notifications')[1])

    # ---------------------------------------------------------------- on, the list, who is who
    broken('ews_journey_steps (')
    r = feature(True)
    check('turning on fails safely when a table cannot be made', 'jr_table' in r[2].get('Location', '') and php("echo (int)get_option('ews_feature_journey');") == '0', r[2].get('Location'))
    broken()
    feature(True)
    check('on: the tables and the job are there, nobody is on the road', tables() == 3 and cron() == '1' and count('journeys') == 0, (tables(), cron()))
    check('on: someone it does not concern sees no menu and gets the Dashboard', 'ews_view=journey' not in who['other'].req('/app/')[1] and 'wfo-jr' not in page('other'))
    p = page('adm')
    check('an administrator is told what comes first, and cannot add anyone yet', 'Say who HR is' in p and form(page('adm', j='new'), 'open') is None, clean(p)[:400])
    L = page('adm', j='lists')
    r = act('adm', L, 'groups', hr_department=D['People'], it_department=D['Tech'], it_add=ref('it'), payroll_add='Nobody Real')
    g = json.loads(php("echo wp_json_encode(get_option('ews_journey_groups'));"))
    check('who is who: a department, and a department with someone by name; one not found is said, the rest is saved',
          said(r) == 'not_picked' and g == {'hr': {'department': D['People'], 'people': []}, 'it': {'department': D['Tech'], 'people': [E['it']]}, 'payroll': {'department': 0, 'people': []}}, (r, g))
    check('HR by department has the page; it says how many will be told', 'Lists and people' in page('hr') and '2 people will be told' in clean(page('hr', j='lists')) and form(page('hr', j='lists'), 'groups') is None)
    check('IT by name and by department have the page, without the lists', all('wfo-jr' in page(k) and 'Lists and people' not in page(k) for k in ('it', 'tech')))
    r = act('hr', page('hr', j='lists'), 'starter')
    check('the suggested list is written once', said(r) == 'saved' and count('journey_list') == 11 and form(page('hr', j='lists'), 'starter') is None, r)
    php("$wpdb->query(\"DELETE FROM {$p}ews_journey_list\");")
    add = lambda k, title, owner, days, side, dept=0: act(k, page(k, j='lists'), 'list', 'value="add"', title=title, owner=owner, days=days, side=side, department_id=dept)
    got = [said(add('hr', *x)) for x in (('Contract', 'hr', 2, 'before'), ('Laptop', 'it', 1, 'before'), ('Tour', 'manager', 1, 'after'), ('Rules read', 'employee', 0, 'on'), ('Bank', 'payroll', 2, 'after'), ('Sales kit', 'manager', 1, 'after', D['Sales']))]
    check('steps are written, one for a department', got == ['saved'] * 6 and count('journey_list', 'department_id=%d' % D['Sales']) == 1, got)
    got = [said(add('hr', *x)) for x in (('Contract', 'hr', 2, 'before'), ('', 'hr', 1, 'after'), ('X', 'boss', 1, 'after'), ('X', 'hr', 61, 'after'), ('X', 'hr', 1, 'after', 999999))]
    check('the same step, no title, nobody, a day too far, no such department: refused', got == ['same', 'title', 'owner', 'when', 'department'] and count('journey_list') == 6, got)
    old = page('hr2', j='lists')
    r1 = act('hr', page('hr', j='lists'), 'list', 'value="Laptop"', op='save', title='Laptop and email', owner='it', days=1, side='before', department_id=0)
    r2 = act('hr2', old, 'list', 'value="Laptop"', op='delete')
    check('two people change one line: the second is told, and nothing is lost', said(r1) == 'saved' and said(r2) == 'changed' and count('journey_list', "title='Laptop and email'") == 1, (r1, r2))
    f = form(page('hr', j='lists'), 'list')
    check('IT cannot write the list, HR cannot say who is who', post('it', {**f, 'op': 'delete'})['_st'] == 403 and post('hr', {'action': 'ews_journey_groups', '_wpnonce': f['_wpnonce']})['_st'] == 403)

    # ---------------------------------------------------------------- someone new
    new = {'name': 'Malak Samir', 'first_day': day(4), 'job_title': 'Designer', 'department_id': D['Sales'], 'manager_ref': ref('boss')}
    f = form(page('hr', j='new'), 'open')
    got = [said(post('hr', {**f, **new, **x})) for x in ({'name': ' '}, {'first_day': day(400)}, {'first_day': '2027-02-30'}, {'department_id': 99999}, {'manager_ref': 'Someone'}, {'token': 'x'})]
    check('no name, a day out of reach, no such day, department or manager: refused', got == ['name', 'date', 'date', 'department', 'manager', 'save'] and count('journeys') == 0, got)
    # What was typed stays, also with a manager's name that is on no list; it is shown once, and is not in the address.
    r = post('hr', {**f, **new, 'manager_ref': 'Basma Bos'})
    kept, again = page('hr', j='new', j_error='manager'), page('hr', j='new')
    vals = lambda p: re.findall(r'(?:name="(?:name|first_day|job_title|manager_ref)"[^>]*? value="([^"]*)")', p.split('id="wfo-jr-new"')[1].split('</form>')[0])
    check('the manager typed but not found: nothing typed is lost, the form is open again, and only once', said(r) == 'manager' and 'Malak' not in str(r) and vals(kept) == ['Malak Samir', day(4), 'Designer', 'Basma Bos']
          and r.get('j') == 'new' and re.search(r'value="%d"\s+selected' % D['Sales'], kept) and 'Malak' not in again, (r, vals(kept)))
    for what, how, title in (('ews_journey_steps (journey_id', 'fail', 'the steps cannot be written'), ('ews_journey_steps (journey_id', 'lost', 'the connection is lost between the person and the steps')):
        broken(what, how)
        r = post('hr', {**f, **new})
        broken()
        check('nothing is left when ' + title, said(r) == 'save' and count('journeys') == 0 and count('journey_steps') == 0, (r, count('journeys'), count('journey_steps')))

    out = []

    def at_once():
        try:
            op = who['hr'].op
            rq = urllib.request.Request(RACE + '/wp-admin/admin-post.php', data=urllib.parse.urlencode({**f, **new}).encode())
            try:
                out.append(op.open(rq).headers.get('Location', ''))
            except urllib.error.HTTPError as e:
                out.append(e.headers.get('Location', ''))
        except Exception as e:  # noqa: BLE001
            out.append(repr(e))
    ts = [threading.Thread(target=at_once) for _ in range(4)]
    [t.start() for t in ts], [t.join() for t in ts]
    J = int(q("SELECT id FROM {p}ews_journeys")[0]['id']) if count('journeys') == 1 else 0
    check('the same form at the same moment is one person, and everyone lands on them', J > 0 and count('journey_steps') == 7 and all('road=%d' % J in x for x in out), out)
    check('they are nowhere in Employees', count('employees', "name='Malak Samir'") == 0)
    P = page('hr', road=J)
    check('their steps: everyone\'s, their department\'s, and adding them to Employees, by day',
          steps(P) == ['Add them to Employees', 'Contract', 'Laptop and email', 'Rules read', 'Tour', 'Sales kit', 'Bank'] and 'First day' in P and '0 of 7 done' in clean(P), steps(P))
    check('a step of a group without anyone, and of someone not added yet, is HR\'s and says why', 'Nobody is chosen for Payroll yet' in step(P, 'Bank') and 'not in Employees yet, so HR has it' in step(P, 'Rules read'), (step(P, 'Bank'), step(P, 'Rules read')))

    # ---------------------------------------------------------------- who sees and does what
    check('what is asked of each', (sorted(asked('hr2')), asked('it'), asked('tech'), sorted(asked('boss'))) == (['Add them to Employees', 'Bank', 'Contract', 'Rules read'], ['Laptop and email'], ['Laptop and email'], ['Sales kit', 'Tour']), (asked('hr2'), asked('it'), asked('boss')))
    pit, pb = page('it', road=J), page('boss', road=J)
    check('IT\'s first page counts its own steps only', '0 of 1 done' in clean(page('it')) and 'of 7' not in clean(page('it')), clean(page('it'))[:300])
    check('IT opens the person with its own step only, no log', steps(pit) == ['Laptop and email'] and 'What happened' not in pit and '0 of 7' not in clean(pit), steps(pit))
    check('the manager sees every step and the log, and cannot change the road', len(steps(pb)) == 7 and 'What happened' in pb and all(form(pb, a) is None for a in ('day', 'decline', 'add', 'skip', 'link')) and form(pb, 'tick', '"Done: Contract"') is None, steps(pb))
    check('someone else, by address: the same words as one that is not there', 'wfo-jr' not in page('other', road=J) and 'was not found, or it is not yours' in page('it', road=99999))
    sid = lambda t: int(q("SELECT id FROM {p}ews_journey_steps WHERE journey_id=%d AND title='%s'" % (J, t))[0]['id'])
    tk = lambda k, t, **a: act(k, page(k, road=J), 'tick', '"Done: %s"' % t, **a)
    fi = form(pit, 'tick')
    r = post('it', {**fi, 'step': sid('Contract')})
    check('a step of another, with the wrong number: refused', r['_st'] == 403 and q("SELECT state FROM {p}ews_journey_steps WHERE id=%d" % sid('Contract'))[0]['state'] == 'open', r)
    check('no script needed: the button on the first page finishes it and comes back there', (lambda r: said(r) == 'ticked' and 'road' not in r)(act('it', page('it'), 'tick')), '')
    r = post('tech', {**fi})
    check('a colleague of the group finds it done', 'Done by Islam Named' in step(page('tech', road=J), 'Laptop'), step(page('tech', road=J), 'Laptop'))
    check('only who did it, or HR, can undo', form(page('tech', road=J), 'undo') is None and form(page('boss', road=J), 'undo') is None and form(page('it', road=J), 'undo') is not None and form(page('hr2', road=J), 'undo') is not None)
    check('undone, and done again by HR for them', said(act('it', page('it', road=J), 'undo')) == 'undone' and said(tk('hr2', 'Laptop and email')) == 'ticked' and 'Done by Huda People' in step(page('it', road=J), 'Laptop'))
    check('"Add them to Employees" has no Done button, for HR too', form(page('hr', road=J), 'tick', 'Add them') is None and post('hr', {**form(page('hr', road=J), 'tick', 'Contract'), 'step': int(q("SELECT id FROM {p}ews_journey_steps WHERE sys_key='add_employee'")[0]['id'])})['_st'] == 403)
    P = page('hr', road=J)
    r = act('hr', P, 'skip', step=sid('Bank'), reason='')
    r2 = act('hr', P, 'skip', step=sid('Bank'), reason='Paid in cash')
    other = [act('hr', P, 'skip', step=x, reason='x').get('j_error') for x in (int(q("SELECT id FROM {p}ews_journey_steps WHERE sys_key='add_employee'")[0]['id']), 999999)]
    check('not needed: never adding them to Employees, nor a step of nobody', other == ['changed', 'changed'], other)
    check('not needed asks why, and shows it', said(r) == 'reason' and said(r2) == 'skipped' and 'Not needed, says Hala People: Paid in cash' in step(page('hr', road=J), 'Bank'), (r, r2))
    r = [said(act('hr', page('hr', road=J), 'add', title='Parking', owner='it', days=3, side='before')) for _ in range(2)]
    check('a step more for them only, not twice, and never late the moment it is added', r == ['added', 'same'] and count('journey_list') == 6 and 'Late' not in step(page('it', road=J), 'Parking'), (r, step(page('it', road=J), 'Parking')))

    # ---------------------------------------------------------------- a first day that moves
    before = step(page('hr', road=J), 'Tour')
    P = page('hr', road=J)
    r = act('hr', P, 'day', first_day=day(2))
    r2 = post('hr', {**form(P, 'day'), 'first_day': day(3)})
    after = page('hr', road=J)
    check('the first day moves, every open step with it, and a second change from the old page is refused', said(r) == 'day' and said(r2) == 'changed' and step(after, 'Tour') != before and 'Late' not in clean(after), (r, r2, before, step(after, 'Tour')))

    php("$wpdb->insert($p.'ews_company_calendar',['event_date'=>'%s','event_type'=>'general_leave','active'=>1,'title'=>'Closed']);" % day(2))
    lap = lambda: step(page('it', road=J), 'Parking')
    act('hr', page('hr', road=J), 'day', first_day=day(4))
    a, _ = lap(), php("$wpdb->query(\"DELETE FROM {$p}ews_company_calendar\");")
    dm = lambda n: php("echo date_i18n('D j M',strtotime('%s'));" % day(n))
    check('a holiday is not a working day: three working days before are four days', ('By ' + dm(1)) in lap() and 'Today' in a, (a, lap()))
    broken('ews_company_calendar')
    P = page('hr')
    tick()
    broken()
    check('the holidays cannot be read: the page says so, and nobody is told by wrong days', 'could not be read right now' in P and told() == [], (clean(P)[:200], told()))

    # ---------------------------------------------------------------- the messages
    php("delete_option('ews_journey_reminded_on');")
    act('hr', page('hr', road=J), 'day', first_day=day(4))
    clock(0, 8)
    tick()
    check('new steps: one message each, to whoever has one; HR who put them there is not told', told() == ['boss', 'hr2', 'it', 'tech'] and all(len(told(k)) == 1 for k in told()), (told(), told('hr2')))
    check('the message counts and names nobody', told('boss') == ['2 steps for new colleagues are new or have a new day.'] and not count('notifications', "title LIKE '%Malak%' OR message LIKE '%Malak%'"), told('boss'))
    tick()
    check('nothing is told twice, and there is no reminder before nine', told() == [], told())
    # Contract is due at +2 (hr), Add at +1, Parking at +1 (it).
    clock(1, 8), tick()
    check('the day a step is due, before nine: nothing', told() == [], told())
    clock(1, 10), tick()
    check('from nine, one reminder a person', told() == ['hr', 'hr2', 'it', 'tech'] and told('it') == ['1 step for a new colleague is due.'], (told(), told('it')))
    tick()
    check('once a day', told() == [], told())
    clock(2, 10), tick()
    check('the next day only what is due that day', told() == ['hr', 'hr2'] and told('hr') == ['1 step for a new colleague is due.'], (told(), told('hr')))
    P = page('hr')
    check('late is a word on the page, with whom it is', 'Late, was due' in step(P, 'Parking') and 'IT' in step(P, 'Parking'), step(P, 'Parking'))
    r = act('hr', P, 'remind', 'Parking')
    m = told('it')
    r2 = post('hr', form(P, 'remind', 'Parking'))
    check('Remind asks them once a day', said(r) == 'reminded' and m[-1] == 'Hala People is asking about a step that is with you.' and said(r2) == 'nudged' and 'Reminded today' in step(page('hr'), 'Parking'), (r, m, r2))
    clock(3, 10), tick()
    check('two working days late: once more, and HR is told whose it is not', told('it') == ['1 is late.'] and told('hr2') == ['1 is late. 1 step is late with someone else.'], (told('it'), told('hr2')))
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET anchor='%s',floor_on='%s' WHERE id=%d\");delete_option('ews_journey_reminded_on');" % (day(4), day(0), J))
    tick()
    check('then silence', told('it') == [], told('it'))
    # Both reminders are spent. Someone joins IT's department: they hear of what IT still has, nobody else does.
    N2 = json.loads(php("""$l='jrtech2';$u=username_exists($l)?:wp_create_user($l,$l.'pass',$l.'@jr.example.com');$wpdb->insert($p.'ews_employees',['name'=>'Nada Newtech','domain_name'=>$l,'email'=>$l.'@jr.example.com','active'=>1,'attendance_enabled'=>1,'department_id'=>%d,'wp_user_id'=>$u]);echo wp_json_encode([(int)$wpdb->insert_id,$u]);""" % D['Tech']).splitlines()[-1])
    U['tech2'] = N2[1]
    tick()
    m = told('tech2')
    check('someone new in the group is told of what it still has, late or not, and only they are', told() == ['tech2'] and len(m) == 1 and '1 is late.' in m[0], (told(), m))
    tick()
    check('once', told() == [], told())
    php("$wpdb->update($p.'ews_employees',['department_id'=>0],['id'=>%d]);$g=get_option('ews_journey_groups');update_option('ews_e2e_jr_groups',$g,false);$g['it']=['department'=>0,'people'=>[%d]];update_option('ews_journey_groups',$g,true);" % (N2[0], E['pay']))
    stage = lambda: q("SELECT reminded_stage n FROM {p}ews_journey_steps WHERE journey_id=%d AND title='Parking'" % J)[0]['n']
    was = stage()
    tick()
    check('the group is somebody else altogether: they are told, and the reminders begin again', told() == ['pay'] and (was, stage()) == ('2', '1'), (told(), was, stage()))
    php("update_option('ews_journey_groups',get_option('ews_e2e_jr_groups'),true);delete_option('ews_e2e_jr_groups');")
    tick()
    check('back to those who had it before: they are told again', told() == ['it', 'tech'] and stage() == '1', (told(), stage()))
    # The last reminder is still to come, and she joins again before nine: one message, at nine, while the others get their reminder.
    php("$wpdb->query(\"UPDATE {$p}ews_journey_steps SET told_at='2020-01-01 00:00:00'\");delete_option('ews_journey_reminded_on');$wpdb->update($p.'ews_employees',['department_id'=>%d],['id'=>%d]);" % (D['Tech'], N2[0]))
    clock(3, 8), tick()
    early = told()
    clock(3, 10), tick()
    check('someone who joins before nine hears of a due step once, with the reminder of the others', early == [] and told('it') == ['1 is late.'] and len(told('tech2')) == 1 and 'is new or has a new day' in told('tech2')[0], (early, told('it'), told('tech2')))
    php("$wpdb->update($p.'ews_employees',['department_id'=>0],['id'=>%d]);" % N2[0])
    # Someone else than who opened the road moves the day: the opener hears of it, they do not.
    who['hr2'].req('/wp-admin/admin-post.php', {**form(page('hr2', road=J), 'day'), 'first_day': day(9)})
    tick()
    check('HR who moves the day is not told, the one who opened the road is', 'hr' in told() and 'hr2' not in told() and 'boss' in told(), told())
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET anchor='%s',floor_on='%s' WHERE id=%d\");$wpdb->query(\"UPDATE {$p}ews_journey_steps SET told_at=NULL,asked_by=0\");" % (day(9), day(0), J))
    broken('INSERT INTO `' + php('echo $p;') + 'ews_notifications`', 'cut'), tick(), broken()
    check('the connection is lost while telling: nothing is told, nothing is marked', count('notifications') == 0 and count('journey_steps', 'told_at IS NOT NULL') == 0, (count('notifications'), count('journey_steps', 'told_at IS NOT NULL')))
    broken('SET told_to=', 'cut'), tick(), broken()
    check('nor when it is lost before the marks', count('notifications') == 0 and count('journey_steps', 'told_at IS NOT NULL') == 0, (count('notifications'), count('journey_steps', 'told_at IS NOT NULL')))
    tick()
    one = told('boss')
    tick()
    check('and then once', len(one) == 1 and told() == [], (one, told()))
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET anchor='%s' WHERE id=%d\");" % (day(4), J))
    # A database error: nothing is kept, nothing is lost.
    php("$wpdb->query(\"UPDATE {$p}ews_journey_steps SET reminded_due=NULL,reminded_stage=0,told_at='2020-01-01 00:00:00'\");delete_option('ews_journey_reminded_on');")
    broken('INSERT INTO `' + php('echo $p;') + 'ews_notifications`'), tick(), broken()
    check('a message that cannot be saved leaves the step to be told', count('notifications') == 0 and count('journey_steps', 'reminded_stage>0') == 0 and php("echo get_option('ews_journey_reminded_on','-');") == '-', (count('journey_steps', 'reminded_stage>0'),))
    tick()
    check('and the next run tells it', 'it' in told() and 'hr' in told(), told())
    clock(0)
    php("update_option('ews_working_days',[%d],false);delete_option('ews_journey_reminded_on');$wpdb->query(\"UPDATE {$p}ews_journey_steps SET reminded_due=NULL,reminded_stage=0,told_at='2020-01-01 00:00:00'\");$wpdb->query(\"UPDATE {$p}ews_journeys SET anchor='%s',floor_on='%s'\");" % ((T.weekday() + 3) % 7, day(-1), day(-20)))
    tick()
    check('no reminder on a day off', told() == [], told())
    php("update_option('ews_working_days',[0,1,2,3,4,5,6],false);$wpdb->query(\"UPDATE {$p}ews_journeys SET anchor='%s',floor_on='%s'\");" % (day(4), day(0)))

    # ---------------------------------------------------------------- Employees
    P = page('hr', road=J)
    link = html.unescape(re.search(r'<a class="jr-pri is-sm" href="([^"]+)"', P).group(1))
    check('HR without the employees permission gets no such button', 'Add them</a>' not in page('hr2', road=J))
    F = who['hr'].req(link[link.index('/app'):].split('#')[0])[1]
    check('Add employee is filled from the road', 'value="Malak Samir"' in F and 'name="journey_id" value="%d"' % J in F and 'Department: Jr Sales · Manager: Basma Boss' in clean(F) and 'name="hire_date" value="%s"' % day(4) in F, clean(F)[-500:])
    form1 = re.search(r'<form method="post".*?ews31_employee_save.*?</form>', F, re.S).group(0)
    data = {html.unescape(k): html.unescape(v) for k, v in re.findall(r'name="([^"]+)" value="([^"]*)"', form1)} | {'name': 'Malak Samir', 'domain_name': 'jrmalak', 'email': 'jrmalak@jr.example.com', 'job_title': 'Designer', 'hire_date': day(4)}
    data = {k: v for k, v in data.items() if k != ''}
    r = who['hr'].req('/wp-admin/admin-post.php', {**data, 'journey_id': '0', 'domain_name': 'jrfuture'})
    check('a hiring date ahead of today without someone on the road: refused as before', count('employees', "domain_name='jrfuture'") == 0 and 'future' in r[1].lower(), r[1][:300])
    r = who['boss'].req('/wp-admin/admin-post.php', data)
    check('someone who does not manage employees cannot send it', r[0] in (403, 500) and count('employees', "domain_name='jrmalak'") == 0, r[0])
    r = who['hr'].req('/wp-admin/admin-post.php', data)
    M = q("SELECT id,hire_date,department_id,job_title,attendance_enabled FROM {p}ews_employees WHERE domain_name='jrmalak'")
    row = q("SELECT employee_id,open_key FROM {p}ews_journeys WHERE id=%d" % J)[0]
    m = int(M[0]['id']) if M else 0
    check('added: the hiring date ahead of today, department, job, manager, and the road is theirs', m and M[0]['hire_date'] == day(4) and M[0]['department_id'] == str(D['Sales']) and M[0]['job_title'] == 'Designer' and M[0]['attendance_enabled'] == '1'
          and row == {'employee_id': str(m), 'open_key': 'join:%d' % m} and 'j_done=linked' in r[2].get('Location', '') and count('employee_relationships', 'employee_id=%d AND related_employee_id=%d AND active=1' % (m, E['boss'])) == 1, (M, row, r[2]))
    P = page('hr', road=J)
    check('that step is done; their own is still with HR, since they have no account', 'Done by Hala People' in step(P, 'Add them') and 'no app account yet' in step(P, 'Rules read'), step(P, 'Rules read'))
    check('the same form again adds nobody and changes nothing', who['hr'].req('/wp-admin/admin-post.php', data)[0] != 302 and count('employees', "name='Malak Samir'") == 1)
    tick()
    check('while they have no account, their step is told to HR', 'hr2' in told(), told())
    php("$u=username_exists('jrmalak')?:wp_create_user('jrmalak','jrmalakpass','jrmalak@jr.example.com');$wpdb->update($p.'ews_employees',['wp_user_id'=>$u],['id'=>%d]);" % m)
    who['malak'] = Session('jrmalak', 'jrmalakpass')
    U['malak'] = int(q("SELECT wp_user_id u FROM {p}ews_employees WHERE id=%d" % m)[0]['u'])
    P, H = page('malak'), who['malak'].req('/app/')[1]
    check('the new colleague sees their own steps only, no log and nobody else', steps(P) == ['Rules read'] and 'Welcome, Malak' in P and 'What happened' not in P and '1 step is yours in your first days' in clean(H), (steps(P), clean(P)[:300]))
    X = int(post('hr', {**form(page('hr', j='new'), 'open'), **new, 'name': 'Nada Another'}).get('road', 0))
    P = page('malak', road=X)
    check('they open nobody else by address', X > 0 and 'was not found' in P and 'Nada' not in P, clean(P)[:300])
    php("$wpdb->query(\"DELETE FROM {$p}ews_journeys WHERE id=%d\");$wpdb->query(\"DELETE FROM {$p}ews_journey_steps WHERE journey_id=%d\");" % (X, X))
    tick()
    check('they are told of their own once they have an account, though HR was told before', told('malak') == ['1 step is yours in your first days.'], told('malak'))

    prof = adm.req('/wp-admin/admin.php?page=ews31-employee-profile&employee_id=%d&edit_details=1' % m)[1]
    pf = re.search(r'<form[^>]*>(?:(?!</form>).)*?name="hire_date".*?</form>', prof, re.S).group(0)
    base = {html.unescape(k): html.unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*?name="([^"]+)" value="([^"]*)"', pf)}
    adm.req('/wp-admin/admin-post.php', {**base, 'name_ar': '', 'gender': '', 'hire_date': day(6)})
    hd = lambda i: q("SELECT hire_date FROM {p}ews_employees WHERE id=%d" % i)[0]['hire_date']
    was = hd(m)
    tick()
    check('the hiring date changed on their profile moves the road', was == day(6) and q("SELECT anchor FROM {p}ews_journeys WHERE id=%d" % J)[0]['anchor'] == day(6) and 'journey_day_changed' in [x['action'] for x in q("SELECT action FROM {p}ews_audit_log WHERE entity='journey' ORDER BY id DESC LIMIT 1")], (was,))
    prof = adm.req('/wp-admin/admin.php?page=ews31-employee-profile&employee_id=%d&edit_details=1' % E['other'])[1]
    pf = re.search(r'<form[^>]*>(?:(?!</form>).)*?name="hire_date".*?</form>', prof, re.S).group(0)
    base = {html.unescape(k): html.unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*?name="([^"]+)" value="([^"]*)"', pf)}
    r = adm.req('/wp-admin/admin-post.php', {**base, 'name_ar': '', 'gender': '', 'hire_date': day(6)})
    check('for anyone else a hiring date ahead of today is refused on the profile', 'future_date' in r[2].get('Location', '') and hd(E['other']) is None, r[2])
    r = act('hr', page('hr', road=J), 'day', first_day=day(0))
    check('changing the first day on the road changes the hiring date', said(r) == 'day' and hd(m) == day(0), (r, hd(m)))
    check('HR who does not manage employees cannot change it', form(page('hr2', road=J), 'day') is None)

    # ---------------------------------------------------------------- the end of the road
    P = page('malak')
    check('they finish their own', said(act('malak', P, 'tick')) == 'ticked')
    for t in ('Tour', 'Sales kit'):
        tk('boss', t)
    tk('it', 'Parking')
    r = tk('hr', 'Contract')
    st = lambda i: '/'.join(q("SELECT CONCAT(status,outcome) s FROM {p}ews_journeys WHERE id=%d" % i)[0].values())
    check('the last step ends the road; they are simply at work', said(r) == 'all' and st(J) == 'done' and 'Malak' not in onroad('hr') and 'Malak Samir' in page('hr', j='past') and 'wfo-jr' not in page('malak'), (r, st(J)))
    r = act('hr', page('hr', road=J), 'undo', 'Undo: Contract')
    check('undoing one brings them back', said(r) == 'undone' and st(J) == 'open' and 'Malak' in onroad('hr'), (r, st(J)))
    tk('hr', 'Contract')
    act('hr', page('hr', road=J), 'undo', 'Undo: Rules read')
    r = act('malak', page('malak'), 'tick')
    check('whoever does the last step is told so, though the page is not theirs any more', said(r) == 'all' and 'That was the last step' in page('malak', j_done='all'), r)
    f = form(page('hr', j='new'), 'open', 'employee_ref')
    r = post('hr', {**f, 'employee_ref': ref('other'), 'first_day': ''})
    php("$wpdb->update($p.'ews_employees',['hire_date'=>'2019-01-01'],['id'=>%d]);" % E['other'])
    far = said(post('hr', {**f, 'employee_ref': ref('other'), 'first_day': ''}))
    php("$wpdb->update($p.'ews_employees',['hire_date'=>'%s'],['id'=>%d]);" % (day(-1), E['other']))
    has = said(post('hr', {**f, 'employee_ref': ref('other'), 'first_day': day(0)}))
    check('an old hiring date, and a day beside the hiring date: refused with the reason', (far, has) == ('far', 'has_day') and count('journeys', 'employee_id=%d' % E['other']) == 0, (far, has))
    r2 = post('hr', {**f, 'employee_ref': ref('other'), 'first_day': ''})
    r3 = post('hr', {**form(page('hr', j='new'), 'open', 'employee_ref'), 'employee_ref': ref('other'), 'first_day': day(0)})
    J2 = int(r2.get('road', 0))
    check('someone in Employees already: a day is asked for when they have no hiring date; not twice', said(r) == 'date' and said(r2) == 'opened' and said(r3) == 'on_road' and count('journey_steps', "journey_id=%d AND sys_key<>''" % J2) == 0, (r, r2, r3))
    php("$wpdb->update($p.'ews_employees',['active'=>0],['id'=>%d]);" % E['other'])
    tick()
    check('archived in Employees: the road ends with it', st(J2) == 'cancelledleft' and 'other' not in told(), st(J2))
    php("$wpdb->update($p.'ews_employees',['active'=>1],['id'=>%d]);" % E['other'])

    # ---------------------------------------------------------------- declined
    r = post('hr', {**form(page('hr', j='new'), 'open'), **new, 'name': 'Nour Declines', 'manager_ref': '', 'department_id': 0})
    N = int(r.get('road', 0))
    P = page('hr', road=N)
    check('no manager and no department: the manager\'s step is HR\'s', 'They have no manager yet' in step(P, 'Tour') and 'Sales kit' not in P, step(P, 'Tour'))
    r = act('hr', P, 'link', employee_ref=ref('ghost'))
    check('"This is them" takes someone added another way', said(r) == 'linked' and 'Gamal Ghost' in page('hr', road=N) and form(page('hr', road=N), 'decline') is None, r)
    r = act('hr', page('hr', road=N), 'unlink')
    P = page('hr', road=N)
    check('the wrong person: taken back, Employees as it was', said(r) == 'unlinked' and 'Nour Declines' in P and 'Done by' not in step(P, 'Add them') and count('employees', 'id=%d AND active=1' % E['ghost']) == 1, r)
    act('hr', P, 'link', employee_ref=ref('ghost')), tick()
    # Changing who they are while they are on the road only. The manager's whole name, typed, is enough when nobody else has it.
    r = post('hr', {**form(page('hr', j='new'), 'open'), 'name': 'Rnia Declins', 'first_day': day(4), 'manager_ref': 'basma boss', 'department_id': 0})
    X = int(r.get('road', 0))
    P = page('hr', road=X)
    check('"Edit their details" has the departments to choose from', re.search(r'<option value="%d"[^>]*>Jr Sales</option>' % D['Sales'], P.split('value="ews_journey_details"')[1].split('</form>')[0]) is not None)
    check('a manager typed by their whole name is found', said(r) == 'opened' and 'Manager: Basma Boss' in clean(P) and 'Sales kit' not in P, r)
    tick()
    # A write that fails half way changes nothing, and what was typed is still there.
    # One like the department's, added by hand today by the same person: it is not what a failed change wrote, so it stays.
    act('hr', page('hr', road=X), 'add', title='Sales kit', owner='it', days=2, side='after')
    P = page('hr', road=X)
    mine = q("SELECT id FROM {p}ews_journey_steps WHERE journey_id=%d AND title='Sales kit'" % X)
    for what, how in (('ews_journey_steps (journey_id', 'fail'), ('ews_journey_steps (journey_id', 'cut')):
        broken(what, how)
        r = act('hr', P, 'details', name='Rania Half', job_title='Lead', department_id=D['Sales'], manager_ref=ref('pay'))
        broken()
        p1, p2 = page('hr', road=X, j_error='save'), page('hr', road=X)
        check('the department\'s steps cannot be written (%s): nothing is changed, and nothing typed is lost' % how, said(r) == 'save' and 'value="Rania Half"' in p1 and 'Rnia Declins' in p2 and 'Rania Half' not in p2 and len(mine) == 1 and q("SELECT id FROM {p}ews_journey_steps WHERE journey_id=%d AND title='Sales kit'" % X) == mine, r)
    php("$wpdb->query(\"DELETE FROM {$p}ews_journey_steps WHERE journey_id=%d AND title='Sales kit'\");" % X)
    r = act('hr', page('hr', road=X), 'details', name='Rania Typed', job_title='Lead', department_id=D['Sales'], manager_ref='Basma Bos')
    p1 = page('hr', road=X, j_error='manager')
    check('a manager not found here either: all of it is still in the form, for this person only', said(r) == 'manager' and all(v in p1 for v in ('value="Rania Typed"', 'value="Lead"', 'value="Basma Bos"')) and 'Rania Typed' not in page('hr', road=X), r)
    r = act('hr', page('hr', road=X), 'details', name='Rnia Declins', job_title='', department_id=0, manager_ref='Paula Pay · #%d' % E['boss'])
    check('a name typed over the one that was there: theirs, not the number left behind it', said(r) == 'details' and 'Manager: Paula Pay' in clean(page('hr', road=X)), r)
    act('hr', page('hr', road=X), 'details', name='Rnia Declins', job_title='', department_id=0, manager_ref=ref('boss')), tick()
    P = page('hr', road=X)
    det = {'name': 'Rania Right', 'job_title': 'Lead', 'department_id': D['Sales'], 'manager_ref': ref('pay')}
    r = act('hr', P, 'details', **det)
    r2 = act('hr', P, 'details', **{**det, 'name': 'Other'})   # the page as it was before
    P = page('hr', road=X)
    tick()
    check('their name, job, department and manager can be changed; the department adds its steps; a change from an old page is refused', said(r) == 'details_steps' and said(r2) == 'changed' and 'Rania Right' in P and 'Lead · Jr Sales · Manager: Paula Pay' in clean(P) and 'Sales kit' in P and steps(P).count('Tour') == 1, (r, clean(P)[:300]))
    check('the new manager is told of their steps, the old one is not asked any more', 'pay' in told() and 'boss' not in told() and 'Rania' not in page('boss'), told())
    check('the log says what was changed, the audit log no name', 'Details changed' in P and 'Name, Job title, Department, Their manager' in clean(P) and not count('audit_log', "entity='journey' AND details LIKE '%Rania%'"))
    r = [said(act('hr', page('hr', road=X), 'details', **{**det, **x})) for x in ({'name': ' '}, {'manager_ref': 'Nobody Real'}, {'department_id': 99999}, {})]
    check('no name, no such manager or department: refused; the same again: nothing to do', r == ['name', 'manager', 'department', 'already'], r)
    check('only HR, and only before they are in Employees', form(page('pay', road=X), 'details') is None and form(page('hr', road=N), 'details') is None)
    act('hr', page('hr', road=X), 'decline')
    php("$wpdb->query(\"DELETE FROM {$p}ews_journeys WHERE id=%d\");$wpdb->query(\"DELETE FROM {$p}ews_journey_steps WHERE journey_id=%d\");" % (X, X))
    tick()
    r = post('hr', {**form(page('hr', j='new'), 'open'), **new, 'name': 'Rania Declines'})
    N = int(r.get('road', 0))
    r = act('hr', page('hr', road=N), 'decline', reason='A better offer')
    tick()
    check('they declined: off the road, nobody is asked or told, and only HR reads why', said(r) == 'declined' and st(N) == 'cancelleddeclined' and told() == [] and 'Rania' not in page('boss') and 'A better offer' in page('hr', road=N) and 'A better offer' not in page('boss', road=N), (r, told()))
    check('their name is not in the audit log', not count('audit_log', "entity='journey' AND (details LIKE '%Rania%' OR details LIKE '%better offer%')"), '')
    check('they come after all', said(act('hr', page('hr', road=N), 'reopen')) == 'reopened' and st(N) == 'open')
    act('hr', page('hr', road=N), 'decline')
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET closed_at='%s 10:00:00' WHERE id=%d\");do_action('ews_privacy_cleanup');" % (day(-179), N))
    kept = count('journeys', 'id=%d' % N)
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET closed_at='%s 10:00:00' WHERE id=%d\");do_action('ews_privacy_cleanup');" % (day(-186), N))
    check('deleted after six months, with their steps, not before', kept == 1 and count('journeys', 'id=%d' % N) == 0 and count('journey_steps', 'journey_id=%d' % N) == 0 and count('journeys') == 3, (kept, count('journeys')))

    # ---------------------------------------------------------------- failures, substitutes, off again
    broken('ews_journey_steps WHERE journey_id IN')
    P = page('hr')
    broken()
    check('a read that fails says so and shows no empty road', 'could not be read right now' in P, clean(P)[:300])
    php("update_option('ews_feature_substitutes',1);$t=$p.'ews_approval_substitutes';if($wpdb->get_var(\"SHOW TABLES LIKE '$t'\"))$wpdb->insert($t,['manager_employee_id'=>%d,'substitute_employee_id'=>%d,'starts_at'=>'2020-01-01 00:00:00','ends_at'=>'2035-01-01 00:00:00','status'=>'active','source'=>'hr','created_by'=>1,'created_at'=>current_time('mysql')]);" % (E['boss'], E['tech']))
    r = post('hr', {**form(page('hr', j='new'), 'open'), **new, 'name': 'Salma Last'})
    S1 = int(r.get('road', 0))
    act('hr', page('hr', road=S1), 'skip', step=int(q("SELECT id FROM {p}ews_journey_steps WHERE journey_id=%d AND title='Laptop and email'" % S1)[0]['id']), reason='Has their own')
    check('why a step is not needed: HR and the manager read it, whose it was does not', 'Has their own' in page('boss', road=S1) and 'Not needed' in step(page('it', road=S1), 'Laptop') and 'Has their own' not in page('it', road=S1))
    sub = count('approval_substitutes', 'substitute_employee_id=%d' % E['tech']) if q("SHOW TABLES LIKE '{p}ews_approval_substitutes'") else 0
    check('whoever decides for the manager has their steps too', bool(sub) and 'Tour' in asked('tech') and 'Substitute: Tamer Tech' in clean(page('hr', road=S1)), (sub, asked('tech')))
    if sub:
        php("$wpdb->query(\"DELETE FROM {$p}ews_approval_substitutes WHERE substitute_employee_id=%d\");" % E['tech'])
    n = count('journeys')
    feature(False)
    check('off again: no menu, no job, every action refuses, everything is kept', cron() == '0' and 'ews_view=journey' not in who['hr'].req('/app/')[1] and post('hr', {'action': 'ews_journey_open'})['_st'] == 403 and count('journeys') == n)
    feature(True)
    check('on again: as it was', cron() == '1' and 'Salma Last' in page('hr') and count('journeys') == n)
    for u in ('jrmalak',):
        php("require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user(username_exists('%s'));" % u)


try:
    main()
finally:
    restore()
print('%d/%d passed' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
