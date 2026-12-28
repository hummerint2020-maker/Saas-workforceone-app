"""Employee journey, the leaving (3.31.224, docs/tasks/employee-journey-leaving.md; mockup docs/mockups/employee-leaving/), HTTP on a real site.

Pins: until HR says that the person was told, only HR and their manager know, in every place somebody could read it (the page, by address, the menu, the
Dashboard, the messages, WhatsApp's words, Finished, the audit log), also when the person is in HR; told: IT, payroll and the person get their steps, once;
nothing of the plan touches Employees or payroll; HR archives from the road with the archiving of Employees (its permission, not early, not from an old page,
not twice, the road's day and not the post's); archived or active again in Employees directly; a day that moves; staying after all; the advance and the
balance; a site that had the journey on before.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_journey_leave.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin) at http://127.0.0.1:8080. Wipes the audit log and notifications.
"""
import datetime, html, json, os, re, shlex, shutil, subprocess, sys, urllib.parse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import HERE, Session, check, php, q, results, wp  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
OPTS = ['ews_feature_journey', 'ews_journey_made', 'ews_journey_groups', 'ews_journey_reminded_on', 'ews_e2e_jr', 'ews_working_days', 'ews_feature_advances', 'gmt_offset', 'timezone_string']
DROP = "foreach(['ews_journey_list','ews_journeys','ews_journey_steps'] as $t)$wpdb->query(\"DROP TABLE IF EXISTS {$p}$t\");wp_clear_scheduled_hook('ews_journey_tick');delete_transient('ews_journey_tables_wait');"
php("""file_put_contents(getenv('S').'/journey_leave.ser',serialize($wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name IN ('" . implode("','",""" + repr(OPTS) + """) . "')",ARRAY_A)));
    foreach(""" + repr(OPTS[:5]) + """ as $o)delete_option($o);""" + DROP)
MU = php("wp_mkdir_p(WPMU_PLUGIN_DIR);echo WPMU_PLUGIN_DIR;") + '/ews-e2e-journey.php'
shutil.copy(os.path.join(HERE, 'e2e_journey_mu.php'), MU)


def restore():
    if os.path.exists(MU):
        os.unlink(MU)
    php("""foreach(""" + repr(OPTS) + """ as $o)delete_option($o);
        foreach(unserialize(file_get_contents(getenv('S').'/journey_leave.ser')) as $o)$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s) ON DUPLICATE KEY UPDATE option_value=VALUES(option_value),autoload=VALUES(autoload)",$o['option_name'],$o['option_value'],$o['autoload']));
        $ids=$wpdb->get_col("SELECT id FROM {$p}ews_employees WHERE email LIKE '%@jl.example.com'");
        if($ids){$in=implode(',',$ids);foreach(['ews_employee_relationships','ews_leave_balances','ews_schedule'] as $t)$wpdb->query("DELETE FROM {$p}$t WHERE employee_id IN ($in)");
            foreach(['ews_advance_instalments','ews_salary_advances'] as $t)if($wpdb->get_var("SHOW TABLES LIKE '{$p}$t'"))$wpdb->query("DELETE FROM {$p}$t WHERE employee_id IN ($in)");}
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE email LIKE '%@jl.example.com'");$wpdb->query("DELETE FROM {$p}ews_departments WHERE name LIKE 'Jl %'");$wpdb->query("DELETE FROM {$p}ews_leave_types WHERE name='Jl Annual'");
        remove_role('ews_e2e_jl');foreach(['ews_feature_journey','ews_journey_made'] as $o)delete_option($o);wp_cache_flush();""" + DROP)


def main():
    clean = lambda s: re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', s))).strip()
    ids = json.loads(php("""
        foreach(['ews_audit_log','ews_notifications','ews_company_calendar','ews_employee_relationships'] as $t)$wpdb->query("DELETE FROM {$p}$t");
        update_option('ews_working_days',[0,1,2,3,4,5,6],false);update_option('timezone_string','');update_option('gmt_offset',0);update_option('ews_feature_advances',1,false);
        foreach(['Jl People','Jl Design'] as $n){$wpdb->insert($p.'ews_departments',['name'=>$n,'code'=>sanitize_title($n),'active'=>1]);$o[$n]=(int)$wpdb->insert_id;}
        add_role('ews_e2e_jl','Jl employees manager',['read'=>true,'ews_manage_employees'=>true,'ews_view_audit_log'=>true]);
        $mk=function($login,$role,$name,$d)use($wpdb,$p){$u=username_exists($login)?:wp_create_user($login,$login.'pass',$login.'@jl.example.com');$w=new WP_User($u);foreach((array)$w->caps as $c=>$v)$w->remove_cap($c);$w->set_role($role);
            $wpdb->insert($p.'ews_employees',['name'=>$name,'domain_name'=>$login,'email'=>$login.'@jl.example.com','active'=>1,'attendance_enabled'=>1,'department_id'=>$d,'wp_user_id'=>$u,'hire_date'=>'2024-01-01']);return [(int)$wpdb->insert_id,$u];};
        $o['hr']=$mk('jlhr','ews_e2e_jl','Hala People',$o['Jl People']);$o['hr2']=$mk('jlhr2','ews_e2e_jl','Huda People',$o['Jl People']);$o['hr3']=$mk('jlhr3','subscriber','Heba People',$o['Jl People']);
        $o['it']=$mk('jlit','subscriber','Islam Tech',0);$o['pay']=$mk('jlpay','subscriber','Paula Pay',0);$o['boss']=$mk('jlboss','subscriber','Basma Boss',0);
        $o['kim']=$mk('jlkim','subscriber','Karim Leaves',$o['Jl Design']);$o['mate']=$mk('jlmate','subscriber','Mona Mate',$o['Jl Design']);$o['other']=$mk('jlother','subscriber','Omar Other',0);
        foreach([['kim','boss'],['hr2','boss'],['mate','kim'],['other','kim']] as [$e,$m])$wpdb->insert($p.'ews_employee_relationships',['employee_id'=>$o[$e][0],'related_employee_id'=>$o[$m][0],'relationship_type'=>'supervisor','active'=>1,'created_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')]);
        $wpdb->insert($p.'ews_leave_types',['name'=>'Jl Annual','active'=>1]);$lt=(int)$wpdb->insert_id;$wpdb->insert($p.'ews_leave_balances',['employee_id'=>$o['kim'][0],'leave_type_id'=>$lt,'leave_year'=>(int)current_time('Y'),'entitlement'=>21,'used'=>14,'pending'=>1]);
        echo $wpdb->last_error,wp_json_encode($o);""").splitlines()[-1])
    E = {k: v[0] for k, v in ids.items() if isinstance(v, list)}
    U = {k: v[1] for k, v in ids.items() if isinstance(v, list)}
    who = {k: Session('jl' + k, 'jl' + k + 'pass') for k in E}
    adm = who['adm'] = Session('admin', 'admin')
    now = datetime.datetime.utcnow()

    def clock(days, hour=10):
        t = datetime.datetime.combine(now.date() + datetime.timedelta(days=days), datetime.time(hour, 5))
        php("update_option('gmt_offset',%d);" % round((t - datetime.datetime.utcnow()).total_seconds() / 3600))
        return php("echo current_time('Y-m-d');")
    T = datetime.date.fromisoformat(clock(0))
    day = lambda n: (T + datetime.timedelta(days=n)).isoformat()
    names = {'kim': 'Karim Leaves', 'hr2': 'Huda People', 'hr': 'Hala People', 'mate': 'Mona Mate', 'other': 'Omar Other'}
    ref = lambda k: names[k] + ' · #%d' % E[k]
    page = lambda who_, **a: who[who_].req('/app/?' + urllib.parse.urlencode({'ews_view': 'journey', **a}))[1]

    def feature(on):
        pg = adm.req('/wp-admin/admin.php?page=ews31-features')[1]
        n = re.search(r'name="action" value="ews31_features_save".*?name="_wpnonce" value="([^"]+)"|name="_wpnonce" value="([^"]+)"[^>]*>.{0,400}?value="ews31_features_save"', pg, re.S)
        return adm.req('/wp-admin/admin-post.php', {'action': 'ews31_features_save', '_wpnonce': n.group(1) or n.group(2), 'section': 'journey', 'journey_present': '1', **({'journey_enabled': '1'} if on else {})})

    def form(p, action, near=''):
        f = [x for x in re.findall(r'<form method="post".*?</form>', p, re.S) if ('value="ews_journey_%s"' % action in x or 'value="%s"' % action in x) and near in html.unescape(x)]
        return {html.unescape(k): html.unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*?name="([^"]+)" value="([^"]*)"', f[0])} if f else None

    def post(k, data):
        st, body, h = who[k].req('/wp-admin/admin-post.php', data)
        u = urllib.parse.parse_qs(urllib.parse.urlparse(h.get('Location', '')).query)
        return {a: v[0] for a, v in u.items()} | {'_st': st, '_body': clean(body)[:300]}
    said = lambda r: r.get('j_done') or r.get('j_error') or r['_st']
    act = lambda k, p, action, near='', **a: post(k, {**(form(p, action, near) or {'action': 'none'}), **a})
    step = lambda p, title: next((clean(x) for x in re.findall(r'<li class="jr-step.*?</li>', p, re.S) if title in html.unescape(x)), '')
    steps = lambda p: [clean(re.search(r'<b dir="auto">(.*?)(?:<i>.*?)?</b>', x, re.S).group(1)) for x in re.findall(r'<li class="jr-step.*?</li>', p, re.S)]
    asked = lambda k: sorted(steps(page(k).split('id="jr-others"')[0]))
    inner = lambda p: clean((p.split('class="wfo-jr') + [''])[1].split('<nav class="wfo-tab')[0])   # the journey's own part of a page
    hero = lambda p: clean((re.findall(r'<section class="jr-hero.*?</section>', p, re.S) or [''])[0])
    count = lambda t, w='1=1': int(q("SELECT COUNT(*) n FROM {p}ews_%s WHERE %s" % (t, w))[0]['n'])
    row = lambda i: q("SELECT status,outcome,anchor,shared_at,rev,open_key FROM {p}ews_journeys WHERE id=%d" % i)[0]
    broken = lambda what='', how='fail': php("update_option('ews_e2e_jr',['%s'=>'%s'],false);" % (how, what) if what else "delete_option('ews_e2e_jr');")
    def between(text, sql):
        """Somebody else writes this, once, at that query of the next request."""
        php("update_option('ews_e2e_jr',['then'=>['%s',str_replace('{p}',$p,\"%s\")]],false);delete_option('ews_e2e_jr_then');" % (text, sql))
    hit = lambda: php("delete_option('ews_e2e_jr');echo (int)get_option('ews_e2e_jr_then');")
    tick = lambda: php("$wpdb->query(\"DELETE FROM {$p}ews_notifications\");do_action('ews_journey_tick');")
    told = lambda k=None: ([x['message'] for x in q("SELECT message FROM {p}ews_notifications WHERE user_id=%d" % U[k])] if k else sorted(a for a in U if q("SELECT id FROM {p}ews_notifications WHERE user_id=%d" % U[a])))
    emp = lambda k: q("SELECT active,last_working_day FROM {p}ews_employees WHERE id=%d" % E[k])[0]
    bye = lambda k, e, d, know='', **a: post(k, {**(form(page(k, j='bye'), 'leave') or {'action': 'none'}), 'employee_ref': ref(e), 'last_day': d, 'told': know, **a})

    def anywhere(k):
        """Every page of theirs that could say that someone is leaving."""
        return ' '.join(who[k].req(u)[1] for u in ('/app/', '/app/?ews_view=journey', '/app/?ews_view=journey&j=past', '/app/?ews_view=notifications'))

    def nonce(k, action):
        """One that WordPress accepts from them: what refuses is then about who they are."""
        c = next(x for x in next(h for h in who[k].op.handlers if hasattr(h, 'cookiejar')).cookiejar if x.name.startswith('wordpress_logged_in_'))
        return php("$_COOKIE[LOGGED_IN_COOKIE]=urldecode('%s');wp_set_current_user(%d);echo wp_create_nonce('%s');" % (c.value, U[k], action))

    # ---------------------------------------------------------------- a site that had it on before 3.31.224
    php("$s=new \\WorkforceOne\\Journey\\Data\\WordPressJourneyStore($wpdb);$s->ensureSchema();$wpdb->query(\"ALTER TABLE {$p}ews_journey_steps MODIFY told_to VARCHAR(40) NOT NULL DEFAULT ''\");update_option('ews_journey_made',1,true);update_option('ews_feature_journey',1,true);")
    php("$g=['hr'=>['department'=>%d,'people'=>[]],'it'=>['department'=>0,'people'=>[%d]],'payroll'=>['department'=>0,'people'=>[%d]]];update_option('ews_journey_groups',$g,true);" % (ids['Jl People'], E['it'], E['pay']))
    adm.req('/app/')
    col = q("SHOW COLUMNS FROM {p}ews_journey_steps LIKE 'told_to'")[0]['Type']
    check('on before this release: its tables follow once, and nothing opens', col == 'text' and php("echo get_option('ews_journey_made');") == '2' and count('journeys') == 0, col)
    check('off: every action refuses, and archiving from the road too', (feature(False), [who['hr'].req('/wp-admin/admin-post.php', {'action': 'ews_journey_' + a})[0] for a in ('leave', 'told', 'stay', 'review')])[1] == [403] * 4)
    feature(True)

    # ---------------------------------------------------------------- the list, and a last day
    p = page('hr', j='bye')
    check('without a list there is no form, and the page says where to write it', form(p, 'leave') is None and 'Write the steps of a leaving' in hero(p), hero(p))
    r = act('hr', page('hr', j='lists', k='leave'), 'starter')
    check('the suggested list of a leaving is its own; the first days stay empty', said(r) == 'saved' and count('journey_list', "kind='leave'") == 5 and count('journey_list', "kind='join'") == 0 and 'On the last day' in clean(page('hr', j='lists', k='leave')), r)
    r = act('hr', page('hr', j='lists', k='leave'), 'list', 'value="add"', title='Design files', owner='employee', days=2, side='before', department_id=ids['Jl Design'])
    check('a step more for a department, on this list', said(r) == 'saved' and r.get('k') == 'leave' and count('journey_list', "kind='leave' AND department_id=%d" % ids['Jl Design']) == 1, r)
    got = [said(x) for x in (bye('hr', 'kim', day(400)), bye('hr', 'kim', '2023-12-31'), bye('hr', 'kim', day(3), employee_ref='Nobody Real'), bye('hr', 'hr', day(3)), bye('hr', 'kim', day(3), token='x'))]
    check('a day out of reach, nobody, oneself: refused, and nothing opens', got == ['last', 'last', 'employee', 'self', 'save'] and count('journeys') == 0, got)
    bye('hr', 'kim', day(400))
    p = page('hr', j='bye', j_error='last')
    check('what was typed is still there', 'value="%s"' % ref('kim') in html.unescape(p) and 'value="%s"' % day(400) in p)
    check('only HR writes one', who['boss'].req('/wp-admin/admin-post.php', {**form(page('hr', j='bye'), 'leave'), 'employee_ref': ref('kim'), 'last_day': day(3)})[0] == 403 and 'jr-write' not in page('boss', j='bye'))
    before = emp('kim')
    f = form(page('hr', j='bye'), 'leave')
    r = post('hr', {**f, 'employee_ref': ref('kim'), 'last_day': day(3), 'told': ''})
    K = int(r.get('road', 0))
    r2 = post('hr', {**f, 'employee_ref': ref('kim'), 'last_day': day(3), 'told': ''})
    check('a last day opens the steps, once', said(r) == 'leaving' and said(r2) == 'already' and count('journeys') == 1 and count('journey_steps') == 7 and row(K)['shared_at'] is None and row(K)['open_key'] == 'leave:%d' % E['kim'], (r, r2))
    check('nothing changes in Employees', emp('kim') == before and before['active'] == '1' and before['last_working_day'] is None, emp('kim'))
    pay = lambda: php("$m=new EWS_Manager_V31_1();$r=new ReflectionMethod($m,'report_attendance_data');$r->setAccessible(true);echo md5(wp_json_encode($r->invoke($m,'%s','%s','all',%d,'all','all')));" % (day(-20), day(10), E['kim']))
    with_it = pay()
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET status='x',open_key=NULL WHERE id=%d\");" % K)
    without = pay()
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET status='open',open_key='leave:%d' WHERE id=%d\");" % (E['kim'], K))
    check('their attendance is the same with it and without it', with_it == without, (with_it, without))
    check('not twice, by another in HR either', said(bye('hr3', 'kim', day(4))) == 'leaving')

    # ---------------------------------------------------------------- before they were told
    P = page('hr', road=K)
    check('HR sees one thing to do, the steps, and that they do not know', 'Has Karim been told?' in hero(P) and '0 of 7 done' in hero(P) and len(steps(P)) == 7 and 'For IT, once they have been told' in step(P, 'Take back the laptop'), (hero(P), steps(P)))
    check('what waits is not asked of HR yet; the first page has the same one thing', asked('hr') == ['Archive them in Employees', 'Experience letter'] and 'Has Karim been told?' in hero(page('hr')), asked('hr'))
    pb = page('boss', road=K)
    check('the manager knows, and that they were not told; no advance, no balance, no buttons of HR', 'do not speak to them about it' in hero(pb) and 'Hand the work over' in hero(pb) and 'Jl Annual' not in pb and 'advance still' not in pb.lower() and all(form(pb, a) is None for a in ('told', 'stay', 'day', 'add', 'skip')), hero(pb))
    leaks = {k: [w for w in ('Karim', 'last day', 'leaving', 'Hand the work', 'laptop') if w.lower() in clean(page(k, road=K) + page(k)).lower()] for k in ('it', 'pay')}
    check('IT and payroll: not on their page, not by address', leaks == {'it': [], 'pay': []} and 'not yours to see' in page('it', road=K), leaks)
    kp = page('kim', road=K)
    check('the person: no menu, no page, by address the Dashboard as for anyone', 'ews_view=journey' not in who['kim'].req('/app/')[1] and 'wfo-jr' not in kp and 'wfo-jr' not in page('kim') and 'wfo-jr' not in page('other', road=K))
    tick()
    check('only HR and the manager get a message, without a word of what it is', told() == ['boss', 'hr2', 'hr3'] and told('boss') == ['1 step is new or has a new day. 1 is for today.'] and not count('notifications', "CONCAT(title,message) LIKE '%Karim%' OR CONCAT(title,message) LIKE '%leav%' OR CONCAT(title,message) LIKE '%last%' OR CONCAT(title,message) LIKE '%colleague%'"), (told(), told('boss'), told('hr2')))
    rows = q("SELECT action,details FROM {p}ews_audit_log WHERE entity='journey'")
    check('the audit log has a number and no word of it', rows == [{'action': 'journey_opened', 'details': ''}], rows)
    check('HR reads on the page what happened, in words', 'Last day written' in P)
    n = int(q("SELECT id FROM {p}ews_journey_steps WHERE owner='it'")[0]['id'])
    r = {k: post(k, {'action': 'ews_journey_tick', 'step': n, '_wpnonce': nonce(k, 'ews_journey_tick_%d' % n)}) for k in ('it', 'kim')}
    r['kim told'] = post('kim', {'action': 'ews_journey_told', 'road': K, '_wpnonce': nonce('kim', 'ews_journey_told_%d' % K)})
    check('IT and the person, with its number and a good nonce: the same words as for one that is not there', [x.get('j_error') or x['_st'] for x in r.values()] == ['gone', 'gone', 403] and q("SELECT state FROM {p}ews_journey_steps WHERE id=%d" % n)[0]['state'] == 'open', r)

    act('boss', page('boss', road=K), 'tick', 'Hand the work over')
    check('the manager has done theirs: still told not to speak of it', 'Nothing is waiting for you now' in hero(page('boss', road=K)) and 'do not speak to them about it' in hero(page('boss', road=K)), hero(page('boss', road=K)))
    act('boss', page('boss', road=K), 'undo')
    tick()

    # ---------------------------------------------------------------- someone in HR is leaving
    r = bye('hr', 'hr2', day(5))
    H = int(r.get('road', 0))
    hp = page('hr2', road=H)
    check('someone in HR, not told: their own page of HR shows nothing of it, nor by address', said(r) == 'leaving' and 'not yours to see' in hp and 'Karim Leaves' in page('hr2') and 'road=%d"' % H not in page('hr2') and 'road=%d&' % H not in page('hr2') and 'Huda' not in inner(page('hr2')), inner(page('hr2'))[:600])
    au = lambda k: who[k].req('/wp-admin/admin.php?page=ews31-audit')[1]
    cells = lambda k: [clean(x) for x in re.findall(r'<tr>.*?</tr>', au(k), re.S) if re.search(r' journey \d', clean(x))]
    offered = lambda k: 'value="journey_opened"' in au(k)
    seen = [[x for x in cells(k) if 'journey_opened journey %d ' % H in x] for k in ('hr', 'hr2')]
    php("update_option('ews_e2e_jl_audit',$wpdb->get_results(\"SELECT * FROM {$p}ews_audit_log WHERE entity='journey' AND entity_id=%d\",ARRAY_A),false);$wpdb->query(\"DELETE FROM {$p}ews_audit_log WHERE entity='journey' AND entity_id=%d\");" % (K, K))
    lists = (offered('hr'), offered('hr2'))
    broken('AND shared_at IS NULL AND employee_id IN')
    blind = cells('hr2')
    broken()
    php("foreach(get_option('ews_e2e_jl_audit') as $r)$wpdb->insert($p.'ews_audit_log',$r);delete_option('ews_e2e_jl_audit');")
    check('the audit log does not show them that row, nor offers its action; another in HR has it; when it cannot be known, no row of the journey', len(seen[0]) == 1 and seen[1] == [] and lists == (True, False) and blind == [], (seen, lists, blind))
    every = anywhere('hr2')
    check('nowhere else either: the Dashboard, the notifications, Finished', 'Huda People has' not in every and 'ast day of Huda' not in every and 'road=%d' % H not in every and all('road=%d' % K in anywhere(k) or k == 'kim' for k in ('hr', 'boss')))
    check('writing their own last day is refused with the same words as for anyone', said(bye('hr2', 'hr2', day(5))) == 'self')
    r = [post('hr2', {'action': 'ews_journey_' + a, 'road': H, 'rev': 1, 'reason': 'x', 'first_day': day(6), '_wpnonce': nonce('hr2', 'ews_journey_%s_%d' % (a, H))}) for a in ('told', 'stay', 'day', 'skip', 'add')]
    r.append(post('hr2', {**form(who['hr2'].req('/wp-admin/admin.php?page=ews31-employees&s=Huda')[1], 'ews31_employee_archive'), 'journey_id': H, 'rev': 1}))
    check('nor can they press anything on it, with good nonces: it is not there', [x.get('j_error') for x in r] == ['gone'] * 6 and row(H)['shared_at'] is None and emp('hr2')['active'] == '1', r)
    tick()
    check('they get no message of it, the others in HR do', 'hr2' not in told() and 'hr3' in told(), told())
    act('boss', page('boss', road=H), 'tick', 'Hand the work over')
    act('hr', page('hr', road=H), 'stay', reason='Changed her mind')
    check('taken back before she knew, after her manager did a step: the manager is asked to look at it, and still not to speak of it', 'Huda is staying' in hero(page('boss', road=H)) and 'do not speak to them about it' in hero(page('boss', road=H)), hero(page('boss', road=H)))
    act('boss', page('boss', road=H), 'review')
    check('taken back before she knew: she finds it in Finished neither, and nothing in the audit log', 'Huda' not in inner(page('hr2', j='past')) and 'Huda People' in clean(page('hr', j='past')) and 'not yours' in page('hr2', road=H) and not [x for x in cells('hr2') if ' journey %d ' % H in x], inner(page('hr2', j='past'))[:300])
    php("update_option('ews_journey_groups',['hr'=>['department'=>0,'people'=>[%d]],'it'=>['department'=>0,'people'=>[%d]],'payroll'=>['department'=>0,'people'=>[]]],true);" % (E['hr2'], E['it']))
    check('the only one in HR cannot leave without somebody to take the steps', said(bye('adm', 'hr2', day(5))) == 'no_hr_left')
    php("update_option('ews_journey_groups',['hr'=>['department'=>%d,'people'=>[]],'it'=>['department'=>0,'people'=>[%d]],'payroll'=>['department'=>0,'people'=>[%d]]],true);" % (ids['Jl People'], E['it'], E['pay']))

    # ---------------------------------------------------------------- told
    P = page('hr', road=K)
    r = [post(k, form(P, 'told'))['_st'] for k in ('boss', 'it')]
    check('only HR says that they were told', r == [403, 403] and row(K)['shared_at'] is None, r)
    r = act('hr', P, 'told')
    check('told: once, and an old page changes nothing', said(r) == 'told' and row(K)['shared_at'] is not None and said(post('hr', form(P, 'told'))) == 'already', r)
    check('each has their own now', asked('it') == ['Take back the laptop and the access card'] and asked('pay') == ['Check the advance and the leave balance'] and steps(page('it', road=K)) == ['Take back the laptop and the access card'], (asked('it'), asked('pay')))
    kp = page('kim')
    check('the person: thanked, their last day, their own steps and numbers, and nobody else', 'Thank you, Karim' in kp and 'Your last day with us' in clean(kp) and steps(kp) == ['Design files', 'Move the work files to the team folder'] and 'Jl Annual left in' in clean(kp) and '6 days' in clean(kp) and 'What happened' not in kp and 'Basma' not in clean(kp.split('class="wfo-jr"')[1]), clean(kp.split('class="wfo-jr"')[1])[:500])
    tick()
    check('they are told once: IT, payroll and the person; HR hears nothing new', told() == ['it', 'kim', 'pay'] and told('kim') == ['2 steps are new or have a new day.'] and told('it') == ['1 step is new or has a new day.'], (told(), told('kim'), told('it')))
    tick()
    check('and not again', told() == [], told())
    check('the Dashboard says a number and no more', 'Employee journey' in (card := clean((re.findall(r'<a class="wfo-jr-home".*?</a>', who['boss'].req('/app/')[1], re.S) or [''])[0])) and 'is with you' in card and 'colleague' not in card, card)

    # ---------------------------------------------------------------- the advance and the balance
    php("""(function(){$m=new EWS_Manager_V31_1();$r=new ReflectionMethod($m,'ensure_advances_schema');$r->setAccessible(true);$r->invoke($m);})();
        $wpdb->insert($p.'ews_salary_advances',['employee_id'=>%d,'amount'=>6000,'instalments'=>4,'reason'=>'x','status'=>'Paid','requested_at'=>current_time('mysql')]);$a=(int)$wpdb->insert_id;
        foreach([[1,1500,7],[2,1500,0],[3,1500,0],[4,1500,0]] as [$i,$x,$run])$wpdb->insert($p.'ews_advance_instalments',['advance_id'=>$a,'employee_id'=>%d,'month'=>'2027-0'.$i,'seq'=>$i,'amount'=>$x,'taken_run_id'=>$run]);
        $wpdb->insert($p.'ews_salary_advances',['employee_id'=>%d,'amount'=>800,'instalments'=>1,'reason'=>'y','status'=>'Approved','requested_at'=>current_time('mysql')]);""" % (E['kim'], E['kim'], E['kim']))
    n = count('leave_balances')
    see = {k: ('4,500' in (x := inner(page(k, road=K))), '6 days' in x, '800' in x, 'can no longer be paid' in x) for k in ('hr', 'hr3', 'pay', 'kim', 'boss', 'it')}
    check('HR, payroll and the person see them; the manager and IT do not; the page makes no balance', see == {'hr': (True,) * 4, 'hr3': (True,) * 4, 'pay': (True,) * 4, 'kim': (True, True, True, False), 'boss': (False,) * 4, 'it': (False,) * 4} and count('leave_balances') == n, see)
    php("update_option('ews_feature_advances',0,false);")
    check('advances off: no line about them', 'dvance still to be paid' not in page('hr', road=K) and '6 days' in clean(page('hr', road=K)))
    check('who has them as manager: a line for HR only', '2 people have them as their manager' in clean(page('hr', road=K)) and 'as their manager' not in clean(page('boss', road=K)))

    # ---------------------------------------------------------------- the day moves; the person does theirs
    was = step(page('it', road=K), 'laptop')
    P = page('hr', road=K)
    r = act('hr', P, 'day', first_day=day(4))
    r2 = post('hr', {**form(P, 'day'), 'first_day': day(6)})
    check('the last day moves with every open step, and nothing else; the old page is refused', said(r) == 'last_day' and said(r2) == 'changed' and step(page('it', road=K), 'laptop') != was and emp('kim')['last_working_day'] is None, (r, r2))
    check('not before they were hired', said(act('hr', page('hr', road=K), 'day', first_day='2023-05-01')) == 'last')
    act('hr', page('hr', road=K), 'day', first_day=day(2))
    check('they finish their own', said(act('kim', page('kim'), 'tick', 'Design files')) == 'ticked' and 'Done by Karim Leaves' in step(page('hr', road=K), 'Design files'))
    log = clean(page('hr', road=K).split('What happened')[1])
    check('what happened: words for HR, numbers in the audit log', all(x in log for x in ('They were told', 'Last day changed', 'Design files')) and not count('audit_log', "entity='journey' AND (details LIKE '%Design files%' OR details LIKE '%20__-%')"), log[:400])

    # ---------------------------------------------------------------- archiving
    arch = lambda k, **a: post(k, {**(form(page('hr', road=K, ask=1), 'ews31_employee_archive') or {}), **a})
    p = page('hr', road=K, ask=1)
    f = lambda: {'action': 'ews31_employee_archive', 'journey_id': K, 'rev': row(K)['rev'], '_wpnonce': re.search(r'name="action" value="ews31_employee_archive".{0,400}?name="_wpnonce" value="([^"]+)"', who['hr'].req('/wp-admin/admin.php?page=ews31-employees&s=Karim')[1], re.S).group(1)}
    check('before the last day there is no such button, and a sent form archives nobody', 'ews31_employee_archive' not in p and said(post('hr', f())) == 'early' and emp('kim')['active'] == '1', said(post('hr', f())))
    clock(2)
    p = page('hr', road=K)
    check('on the last day it is the one thing to do; HR without the permission reads who does it', 'Today is the last day of Karim' in hero(p) and 'Archive them now' in hero(p) and 'Whoever manages employees archives them' in hero(page('hr3', road=K)) and 'Archive them now' not in page('hr3', road=K), (hero(p), hero(page('hr3', road=K))))
    check('it asks once more, and says what happens', 'Archive Karim?' in hero(page('hr', road=K, ask=1)) and 'cannot come back in' in hero(page('hr', road=K, ask=1)) and 'Archive Karim?' not in page('hr3', road=K, ask=1))
    clock(3), php("delete_option('ews_journey_reminded_on');"), tick()
    check('the day has passed: HR is reminded, it is said in red, and nobody is archived by itself', 'hr' in told() and emp('kim')['active'] == '1' and 'The last day of Karim has passed' in hero(page('hr')) and 'is-bad' in page('hr'), (told(), hero(page('hr'))))
    good = form(page('hr', road=K, ask=1), 'ews31_employee_archive')
    r = [post('hr', {**good, 'rev': 1}).get('j_error'), post('hr3', good)['_st'], post('boss', good)['_st']]
    check('an old page, HR without the permission, the manager: nobody is archived', r[0] == 'changed' and all(x in (403, 500) for x in r[1:]) and emp('kim')['active'] == '1', r)
    # Two people in HR at the same moment: whoever is second finds what the first one did.
    lock = 'journey_leave_%d' % E['kim']
    good = form(page('hr', road=K, ask=1), 'ews31_employee_archive')
    out = []
    for name, sql, back in (('the day is moved', "UPDATE {p}ews_journeys SET anchor='%s',rev=rev+1 WHERE id=%d" % (day(9), K), "UPDATE {p}ews_journeys SET anchor='%s',rev=rev-1 WHERE id=%d" % (day(2), K)),
                            ('they are kept', "UPDATE {p}ews_journeys SET status='cancelled',outcome='stayed',open_key=NULL WHERE id=%d" % K, "UPDATE {p}ews_journeys SET status='open',outcome='',open_key='leave:%d' WHERE id=%d" % (E['kim'], K))):
        between(lock, sql)
        r = post('hr', good)
        out.append((name, hit(), said(r), emp('kim')['active']))
        php('$wpdb->query(str_replace("{p}",$p,"%s"));' % back)
    check('archiving, while another in HR moves the day or keeps them: nobody is archived', out == [('the day is moved', '1', 'changed', '1'), ('they are kept', '1', 'changed', '1')], out)
    P = page('hr3', road=K)
    out = []
    for a, extra in (('stay', {}), ('day', {'first_day': day(9)})):
        between(lock, "UPDATE {p}ews_employees SET active=0 WHERE id=%d" % E['kim'])
        r = act('hr3', P, a, **extra)
        out.append((hit(), said(r), row(K)['status'], row(K)['anchor']))
        php("$wpdb->update($p.'ews_employees',['active'=>1],['id'=>%d]);" % E['kim'])
    check('keeping them or moving the day, while another archives: refused, the leaving is as it was', out == [('1', 'changed', 'open', day(2))] * 2, out)
    check('keeping them from an old page: refused', said(post('hr3', {**form(P, 'stay'), 'rev': 1})) == 'changed' and row(K)['status'] == 'open')
    def while_held(fn):
        """Somebody else has the lock for longer than anyone waits."""
        h = subprocess.Popen(shlex.split(os.environ.get('WP_CLI', 'wp')) + ['eval', "$m=new EWS_Manager_V31_1();$r=new ReflectionMethod($m,'ews_with_lock');$r->setAccessible(true);$r->invoke($m,'%s',function(){echo 'in';flush();sleep(8);});" % lock], stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
        h.stdout.read(2)
        x = fn()
        h.wait()
        return x
    direct = lambda: who['hr'].req('/wp-admin/admin-post.php', {'action': 'ews31_employee_archive', 'id': E['kim'], 'last_working_day': day(3), '_wpnonce': re.search(r'name="action" value="ews31_employee_archive".{0,400}?name="_wpnonce" value="([^"]+)"', who['hr'].req('/wp-admin/admin.php?page=ews31-employees&s=Karim')[1], re.S).group(1)})[2].get('Location', '')
    r = [said(while_held(lambda: post('hr', good))), said(while_held(lambda: act('hr3', P, 'stay'))), re.sub(r'.*employee_error=', '', while_held(direct))]
    check('while somebody else is at it, the road, "They are staying" and Employees wait, and then write nothing', r == ['changed'] * 3 and emp('kim')['active'] == '1' and row(K)['status'] == 'open', r)
    between(lock, "UPDATE {p}ews_journeys SET status='cancelled',outcome='stayed',open_key=NULL WHERE id=%d" % K)
    r = direct()
    n = hit()
    php('$wpdb->query("UPDATE {$p}ews_journeys SET status=\'open\',outcome=\'\',open_key=\'leave:%d\' WHERE id=%d");' % (E['kim'], K))
    check('archiving in Employees itself, while another in HR keeps them: nobody is archived, and it is said', n == '1' and 'employee_error=changed' in r and emp('kim')['active'] == '1', (n, r))
    who['kim'].req('/app/')
    broken('AND (s.state=')   # only archived() has this
    r = post('hr', {**good, 'last_working_day': day(-9), 'id': E['other']})
    broken()
    check('archived: the person and the day are the road\'s, whatever is posted', said(r) == 'archived' and emp('kim') == {'active': '0', 'last_working_day': day(2)} and emp('other')['active'] == '1', (r, emp('kim'), emp('other')))
    was = step(page('hr', road=K), 'Archive them')
    tick()
    P = page('hr', road=K)
    check('the step could not be written: the job finds them archived and closes it', 'Done by' not in was and 'Done by' in step(P, 'Archive them') and row(K)['status'] == 'open', (was, step(P, 'Archive them')))
    check('what is left stays: theirs goes to HR, and the page says so', 'They have left, so HR has it' in step(P, 'Move the work files') and 'Left on' in hero(P), hero(P))
    check('archived twice is nothing', post('hr', {**good, 'rev': row(K)['rev']}).get('j_error') == 'changed')
    check('the person: nothing any more', 'wfo-jr' not in page('kim') and 'Thank you' not in page('kim', road=K))
    check('no way to move the day or to keep them once they are archived', form(P, 'day') is None and form(P, 'stay') is None)
    for t in [x for x in steps(P.split('Done (')[0])]:
        act('hr', page('hr', road=K), 'tick', '"Done: %s"' % t)
    check('with the last step the road is over, in Finished as left', row(K)['status'] == 'done' and row(K)['open_key'] is None and 'Karim Leaves' in clean(page('hr', j='past')) and 'Left the company ·' in clean(page('hr', j='past')), (row(K), clean(page('hr', j='past'))[-300:]))
    r = act('hr', page('hr', road=K), 'undo', 'Undo: Experience letter')
    check('one undone brings it back, while they are archived', said(r) == 'undone' and row(K)['status'] == 'open' and row(K)['open_key'] == 'leave:%d' % E['kim'], r)

    # ---------------------------------------------------------------- Employees directly
    save = lambda k, active, **a: php("$m=new EWS_Manager_V31_1();$c=function($n,...$a)use($m){$r=new ReflectionMethod($m,$n);$r->setAccessible(true);return $r->invoke($m,...$a);};$wpdb->update($p.'ews_employees',['active'=>%d,'last_working_day'=>%s],['id'=>%d]);" % (active, a.get('last', 'null'), E[k]))
    save('kim', 1)
    tick()
    m = {k: told(k) for k in ('hr', 'hr3')}
    check('they came back: whoever finished a step hears that it may have to be put back, HR also of what the person did', any('you finished may have to be put back' in x for x in m['hr']) and any('whoever did it cannot' in x or 'whoever did them cannot' in x for x in m['hr3']), m)
    check('active again in Employees: the leaving ends with it', (row(K)['status'], row(K)['outcome']) == ('cancelled', 'back') and 'is active again' in hero(page('hr', road=K)) and 'wfo-jr' not in page('kim'), row(K))
    clock(0)
    r = bye('hr', 'kim', day(3), '1')
    K2 = int(r.get('road', 0))
    check('someone who knows already: everyone has their steps from the start', said(r) == 'leaving' and row(K2)['shared_at'] is not None and asked('it') == ['Take back the laptop and the access card'] and 'Thank you, Karim' in page('kim') and 'been told?' not in page('hr', road=K2), r)
    tick()
    ef = who['hr'].req('/wp-admin/admin.php?page=ews31-employees&s=Karim')[1]
    n = re.search(r'name="action" value="ews31_employee_archive".{0,400}?name="_wpnonce" value="([^"]+)"', ef, re.S).group(1)
    r = who['hr'].req('/wp-admin/admin-post.php', {'action': 'ews31_employee_archive', 'id': E['kim'], '_wpnonce': n, 'last_working_day': day(0)})
    check('archived in Employees as always: the step closes and the real last day is taken at once', 'employee_notice=archived' in r[2].get('Location', '') and row(K2)['anchor'] == day(0) and 'Done by Hala People' in step(page('hr', road=K2), 'Archive them') and row(K2)['status'] == 'open', (r[2].get('Location'), row(K2)))
    save('kim', 1), tick()
    check('active again after others were asked: they hear that it is not needed', 'it' in told() and 'not needed any more' in told('it')[0], (told(), told('it')))
    r = bye('hr', 'kim', day(-2))
    K4 = int(r.get('road', 0))
    P = page('hr', road=K4)
    check('a last day that has passed: the archiving first, and "They have been told" is still there', 'has passed' in hero(P) and form(P, 'told') is not None and form(page('hr3', road=K4), 'told') is not None, hero(P))
    save('kim', 0, last="'%s'" % day(-2)), tick()
    P = page('hr', road=K4)
    check('archived before anyone said so: that is what is asked, and then the others have their steps', 'Give the others their steps?' in hero(P) and asked('it') == [] and said(act('hr', P, 'told')) == 'told' and asked('it') == ['Take back the laptop and the access card'], hero(P))
    save('kim', 1), tick()

    # ---------------------------------------------------------------- staying after all
    r = bye('hr', 'kim', day(3), '1')
    K3 = int(r.get('road', 0))
    tick()
    act('hr', page('hr', road=K3), 'day', first_day=day(6))   # the day moves, and before anybody hears of that:
    php('$wpdb->query("DELETE FROM {$p}ews_notifications");')
    broken('INSERT INTO `' + php('echo $p;') + 'ews_notifications`')
    r = act('hr', page('hr', road=K3), 'stay', reason='A new offer')
    broken()
    none = [k for k in told() if 'not needed' in ''.join(told(k))]
    tick()
    m = {k: told(k)[-1:] for k in ('it', 'pay', 'boss', 'kim')}
    check('they stay: whoever was asked hears it, without a name, also when it could not be sent at once', said(r) == 'stays' and row(K3)['outcome'] == 'stayed' and m['it'] == ['1 step that was with you is not needed any more.'] and m['kim'] == ['2 steps that were with you are not needed any more.'] and none == [] and 'hr' not in told(), (m, none, told()))
    tick()
    check('and once', told() == [], told())
    check('gone from everyone but HR, the reason too', 'A new offer' in page('hr', road=K3) and all('Karim' not in clean(page(k, road=K3).split('class="wfo-jr"')[-1]) for k in ('it', 'boss')) and 'A new offer' not in page('boss', road=K3) and 'wfo-jr' not in page('kim'))
    # Every step done, archived, over; and then they come back.
    r = bye('hr', 'kim', day(0), '1')
    K6 = int(r.get('road', 0))
    act('it', page('it', road=K6), 'tick')
    for t in ('Hand the work over', 'Check the advance', 'Move the work files', 'Design files', 'Experience letter'):
        act('hr', page('hr', road=K6), 'tick', '"Done: ' + t)
    r = post('hr', form(page('hr', road=K6, ask=1), 'ews31_employee_archive') or {'action': 'none'})
    over = (said(r), row(K6)['status'], 'wfo-jr' in page('it') and 'Karim' in inner(page('it')))
    save('kim', 1), tick()
    check('a leaving that was finished, and they come back: IT is told and finds its step, HR has all of them', over == ('archived', 'done', False) and (row(K6)['status'], row(K6)['outcome']) == ('cancelled', 'back') and told('it') == ['1 step you finished may have to be put back. Look at it in the app.'] and steps(page('it', road=K6)) == ['Take back the laptop and the access card'] and 'Karim is active again' in hero(page('hr', road=K6)) and '6 steps' in hero(page('hr', road=K6)), (over, row(K6), told('it'), hero(page('hr', road=K6))))
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET status='done',outcome='',closed_at='%s 10:00:00' WHERE id=%d\");" % (day(-40), K6))
    tick()
    check('hired again after more than a month: that is no coming back', row(K6)['status'] == 'done' and told() == [], (row(K6), told()))
    php("$wpdb->query(\"DELETE FROM {$p}ews_journeys WHERE id=%d\");$wpdb->query(\"DELETE FROM {$p}ews_journey_steps WHERE journey_id=%d\");" % (K6, K6))

    # Taken back after some of it was done: whoever did it is asked to look at it.
    r = bye('hr', 'kim', day(1), '1')
    K5 = int(r.get('road', 0))
    tick()
    act('it', page('it', road=K5), 'tick'), act('boss', page('boss', road=K5), 'tick', 'Hand the work over'), act('kim', page('kim'), 'tick', 'Design files')
    broken('INSERT INTO `' + php('echo $p;') + 'ews_notifications`')
    act('hr', page('hr', road=K5), 'stay', reason='Stays with us')
    broken()
    tick()
    m = {k: told(k) for k in ('it', 'boss', 'kim', 'pay')}
    check('taken back after steps were done: whoever did one hears that it may have to be put back, also when it could not be sent at once; no name', m['it'] == m['boss'] == ['1 step you finished may have to be put back. Look at it in the app.'] and m['kim'] == ['1 step that was with you is not needed any more.'] and m['pay'] == ['1 step that was with you is not needed any more.'], m)
    tick()
    check('once', told() == [], told())
    pi, ph = page('it', road=K5), page('hr', road=K5)
    check('IT finds its own finished step and nothing else, HR all of them', 'Karim is staying' in hero(page('it')) and steps(pi) == ['Take back the laptop and the access card'] and 'Stays with us' not in pi and '3 steps were finished before that' in hero(ph) and 'Stays with us' in ph and form(page('boss'), 'review') is None and steps(page('boss', road=K5)) == ['Hand the work over to a colleague'], (hero(page('it')), steps(pi), hero(ph)))
    check('payroll, who did nothing, and the person have no page of it', 'not yours to see' in page('pay', road=K5) and 'wfo-jr' not in page('kim', road=K5) and 'wfo-jr' not in page('kim'))
    sid = int(q("SELECT id FROM {p}ews_journey_steps WHERE journey_id=%d AND owner='it'" % K5)[0]['id'])
    r = [post('pay', {'action': 'ews_journey_review', 'step': sid, '_wpnonce': nonce('pay', 'ews_journey_review_%d' % sid)}).get('j_error'), said(act('it', pi, 'review')), said(act('it', pi, 'review'))]
    check('only whoever did it, or HR, says that it was looked at; once', r[0] == 'gone' and r[1] == 'reviewed' and r[2] == 'gone' and 'not yours to see' in page('it', road=K5) and 'looked at by Islam Tech' in step(page('hr', road=K5), 'Take back the laptop') and 'Karim' not in inner(page('it')), r)
    for t in ('Hand the work over', 'Design files'):
        act('hr', page('hr', road=K5), 'review', t)
    check('all of it looked at: it is off the road, and stays in Finished', 'Karim is staying' not in page('hr') and 'road=%d' % K5 not in page('hr') and 'Karim Leaves' in inner(page('hr', j='past')) and 'wfo-jr' not in page('boss'), inner(page('hr'))[:300])
    php("$wpdb->query(\"DELETE FROM {$p}ews_journeys WHERE id=%d\");$wpdb->query(\"DELETE FROM {$p}ews_journey_steps WHERE journey_id=%d\");" % (K5, K5))
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET closed_at='%s 10:00:00' WHERE id=%d\");do_action('ews_privacy_cleanup');" % (day(-179), K3))
    kept = count('journeys', 'id=%d' % K3)
    php("$wpdb->query(\"UPDATE {$p}ews_journeys SET closed_at='%s 10:00:00' WHERE id=%d\");do_action('ews_privacy_cleanup');" % (day(-186), K3))
    check('deleted after six months, not before; the finished ones stay', kept == 1 and count('journeys', 'id=%d' % K3) == 0 and count('journeys', "outcome='back'") == 3, (kept, count('journeys', "outcome='back'")))

    # ---------------------------------------------------------------- on both roads; a write cut short; off
    php("$wpdb->insert($p.'ews_journey_list',['kind'=>'join','department_id'=>0,'title'=>'Tour','owner'=>'manager','day_offset'=>2]);$wpdb->update($p.'ews_employees',['hire_date'=>'%s'],['id'=>%d]);" % (day(0), E['mate']))
    r = post('hr', {**form(page('hr', j='new'), 'open', 'employee_ref'), 'employee_ref': ref('mate'), 'first_day': ''})
    J = int(r.get('road', 0))
    r = bye('hr', 'mate', day(5))
    M = int(r.get('road', 0))
    own = page('mate')
    check('on both roads: the first days are as they were, and nothing there says that they are leaving', J > 0 and M > 0 and 'Welcome, Mona' in own and 'last day' not in clean(own).lower() and page('mate', road=M).count('Thank you') == 0, clean(own)[:300])
    tick()
    P = page('hr', road=M)
    held = lambda: (row(M)['shared_at'] is not None, row(M)['rev'], count('journey_steps', "journey_id=%d AND owner='it' AND told_at IS NULL" % M))
    was = held()
    broken('SET r.shared_at')
    r = act('hr', P, 'told')
    broken()
    same = held()
    broken('SET r.shared_at', 'cut')
    r2 = act('hr', P, 'told')
    broken()
    check('it cannot be written: nothing of it is; the connection lost under it: all of it, or nothing', was == (False, was[1], 0) and said(r) == 'changed' and same == was and held() in (was, (True, str(int(was[1]) + 1), 1)), (was, same, held(), r2))
    act('hr', page('hr', road=M), 'told')
    own = page('mate')
    check('told while their first days go on: the leaving comes first, with the way to the other', 'Thank you, Mona' in own and 'The steps of your first days' in own and 'Welcome, Mona' in page('mate', road=J), clean(own)[:200])
    feature(False)
    who['hr'].req('/wp-admin/admin-post.php', {'action': 'ews31_employee_archive', 'id': E['mate'], '_wpnonce': re.search(r'name="action" value="ews31_employee_archive".{0,400}?name="_wpnonce" value="([^"]+)"', who['hr'].req('/wp-admin/admin.php?page=ews31-employees&s=Mona')[1], re.S).group(1), 'last_working_day': day(0)})
    check('off: archiving is as it always was, and the road is not touched', emp('mate')['active'] == '0' and row(M)['status'] == 'open' and row(M)['anchor'] == day(5) and 'wfo-jr' not in page('mate'), row(M))
    feature(True)
    tick()
    check('on again: the job catches up, for the first days too', row(M)['anchor'] == day(0) and 'Done by' in step(page('hr', road=M), 'Archive them') and (row(J)['status'], row(J)['outcome']) == ('cancelled', 'left'), (row(M), row(J)))


try:
    main()
finally:
    restore()
print('%d/%d passed' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
