"""Saved results of the office days report (3.31.221, docs/tasks/office-days.md; mockup docs/mockups/office-days/), HTTP on a real site.

Pins: off = no tables, and both actions refuse; turning it on makes them, and so does the next request of a site that had 3.31.220's report on (an
unticked permission stays unticked; a failure is tried again later and the report works meanwhile); a copy is what the screen showed and stays so
after attendance, names, teams and the plan change; the same form twice, also at the same moment, is one copy; a change between Run and Save saves
nothing and keeps the name; a write that fails midway, or a connection lost on the way, leaves nothing; 50 a person; who sees, opens, exports and deletes what: the whole company,
a manager and their own people only, someone who moved, a level that changed; a failed read shows no number.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_office_days_saved.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes attendance test data.
WFO_RACE_URL: a server with several workers (default: the same one), for the same form sent at the same moment.
"""
import datetime, html, io, json, os, re, shutil, sys, threading, urllib.error, urllib.parse, urllib.request, zipfile

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import HERE, Session, check, php, q, results, wp  # noqa: E402

RACE = os.environ.get('WFO_RACE_URL', 'http://127.0.0.1:8080')
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
OPTS = ['ews_feature_office_days', 'ews_office_days_made', 'ews_office_days_grants', 'ews_e2e_od', 'ews_role_permissions']
DROP = "foreach(['ews_office_day_results','ews_office_day_result_people'] as $t)$wpdb->query(\"DROP TABLE IF EXISTS {$p}$t\");delete_transient('ews_office_days_wait');"
php("""file_put_contents(getenv('S').'/office_days_saved.ser',serialize($wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%' AND option_name NOT LIKE '%transient%'",ARRAY_A)));
    foreach(""" + repr(OPTS) + """ as $o)delete_option($o);foreach(wp_roles()->role_objects as $r){$r->remove_cap('ews_office_days_all');$r->remove_cap('ews_office_days_team');}""" + DROP)
MU = php("wp_mkdir_p(WPMU_PLUGIN_DIR);echo WPMU_PLUGIN_DIR;") + '/ews-e2e-office-days.php'
shutil.copy(os.path.join(HERE, 'e2e_office_days_mu.php'), MU)


def restore():
    if os.path.exists(MU):
        os.unlink(MU)
    php("""foreach(""" + repr(OPTS) + """ as $o)delete_option($o);   // put back below when they were there
        foreach(unserialize(file_get_contents(getenv('S').'/office_days_saved.ser')) as $o)$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s) ON DUPLICATE KEY UPDATE option_value=VALUES(option_value),autoload=VALUES(autoload)",$o['option_name'],$o['option_value'],$o['autoload']));
        foreach(wp_roles()->role_objects as $r){$r->remove_cap('ews_office_days_all');$r->remove_cap('ews_office_days_team');}
        $ids=$wpdb->get_col("SELECT id FROM {$p}ews_employees WHERE email LIKE '%@od.example.com'");
        if($ids)foreach(['ews_schedule','ews_time_logs','ews_employee_relationships','ews_team_members'] as $t)$wpdb->query("DELETE FROM {$p}$t WHERE employee_id IN (".implode(',',$ids).")");
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE email LIKE '%@od.example.com'"); $wpdb->query("DELETE FROM {$p}ews_teams WHERE name LIKE 'Od %'"); wp_cache_flush();""" + DROP)


def main():
    T = datetime.date.fromisoformat(php("echo current_time('Y-m-d');"))
    sunday = T - datetime.timedelta(days=(T.weekday() + 1) % 7)
    if T > sunday + datetime.timedelta(days=4):
        sunday += datetime.timedelta(weeks=1)
    day = lambda w, i=0: (sunday - datetime.timedelta(weeks=5 - w) + datetime.timedelta(days=i)).isoformat()   # week 1..4, the last 4 that are over
    plans = {'ann': ('Od Ann', '1222'), 'ben': ('Od Ben', '2220'), 'cat': ('Od Cat', '2102'), 'dan': ('Od Dan', '1111')}
    ids = json.loads(php("""
        foreach(['ews_audit_log','ews_company_calendar','ews_schedule','ews_time_logs','ews_employee_relationships'] as $t)$wpdb->query("DELETE FROM {$p}$t");
        foreach(['ews_schedule_types_config','ews_shifts','ews_ramadan'] as $o)delete_option($o);
        update_option('ews_working_days',[0,1,2,3,4],false);update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'09:00','end'=>'17:00'],false);update_option('ews_grace_period',15,false);
        $wpdb->insert($p.'ews_teams',['name'=>'Od One','active'=>1]);$tm=(int)$wpdb->insert_id;$o=[];
        $mk=function($login,$role,$name)use($wpdb,$p){$u=0;if($role!==''){$u=username_exists($login)?:wp_create_user($login,$login.'pass',$login.'@od.example.com');$w=new WP_User($u);foreach((array)$w->caps as $c=>$v)$w->remove_cap($c);$w->set_role($role);}
            $wpdb->insert($p.'ews_employees',['name'=>$name,'domain_name'=>$login,'email'=>$login.'@od.example.com','active'=>1,'attendance_enabled'=>1,'hire_date'=>'2020-01-01']+($u?['wp_user_id'=>$u]:[]));return (int)$wpdb->insert_id;};
        foreach(['m1'=>'Od Mona','m2'=>'Od Nabil','m3'=>'Od Omar'] as $k=>$n)$o[$k]=$mk('od'.$k,'subscriber',$n);
        $sun=strtotime('SUN 12:00:00 UTC');
        foreach(json_decode('PLANS',true) as $k=>[$name,$plan]){$id=$o[$k]=$mk('od'.$k,'',$name);
            foreach(str_split($plan) as $w=>$c)for($i=0;$i<5;$i++){$d=gmdate('Y-m-d',$sun+86400*(7*($w-4)+$i));
                $wpdb->insert($p.'ews_schedule',['employee_id'=>$id,'work_date'=>$d,'status'=>$i<2?'Office':'Work from Home']);
                if($i<2 && $i<(int)$c)$wpdb->insert($p.'ews_time_logs',['employee_id'=>$id,'user_id'=>1,'work_date'=>$d,'event_type'=>'sign_in','event_at'=>$d.' 08:55:00','scheduled_status'=>'Office']);}
            if($k!=='dan')$wpdb->insert($p.'ews_team_members',['team_id'=>$tm,'employee_id'=>$id]);}
        echo $wpdb->last_error,wp_json_encode($o);""".replace('SUN', sunday.isoformat()).replace('PLANS', json.dumps(plans))).splitlines()[-1])

    def boss(who, of):
        php("$wpdb->query(\"DELETE FROM {$p}ews_employee_relationships WHERE employee_id=%d\");" % ids[who] + ("$wpdb->insert($p.'ews_employee_relationships',['employee_id'=>%d,'related_employee_id'=>%d,'relationship_type'=>'supervisor','active'=>1,'created_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')]);" % (ids[who], ids[of]) if of else ''))
    boss('ann', 'm1'), boss('ben', 'm1'), boss('cat', 'm2'), boss('dan', 'm2')
    adm, m1, m2, m3 = Session('admin', 'admin'), Session('odm1', 'odm1pass'), Session('odm2', 'odm2pass'), Session('odm3', 'odm3pass')
    F = '/wp-admin/admin.php?page=ews31-features'
    RUN = {'od_from': day(1), 'od_to': day(4, 4), 'od_need': 2, 'od_weeks': 4, 'od_form': 1, 'od_free': 1, 'od_run': 1, 'od_show': 'all'}

    def feature(on):
        page = adm.req(F)[1]
        n = re.search(r'name="action" value="ews31_features_save".*?name="_wpnonce" value="([^"]+)"|name="_wpnonce" value="([^"]+)"[^>]*>.{0,400}?value="ews31_features_save"', page, re.S)
        return adm.req('/wp-admin/admin-post.php', {'action': 'ews31_features_save', '_wpnonce': n.group(1) or n.group(2), 'section': 'office_days', 'office_days_present': '1', **({'office_days_enabled': '1'} if on else {})})

    def page(who, **a):
        return who.req('/app/?' + urllib.parse.urlencode({'ews_view': 'reports', 'report_type': 'office-days', **a}))[1]

    def rows(p):
        out = {}
        for m in re.finditer(r'<details class="wfo-od-person.*?</details>', p, re.S):
            t = re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', m.group(0)))).strip()
            out[re.search(r'<b>(.*?)</b>', m.group(0)).group(1)] = t
        return out

    # On a period's last day the page says "Last day today"; a kept copy says "Last day", since it is read on other days.
    kept = lambda people: {name: t.replace('Last day today', 'Last day') for name, t in people.items()}
    kpis = lambda p: re.findall(r'<dd>(.*?)</dd>', p)
    note = lambda p: ' | '.join(re.sub(r'<[^>]+>', '', x) for x in re.findall(r'<p class="wfo-od-note[^"]*" role="(?:status|alert)">.*?</p>', p))
    count = lambda t='results': int(q("SELECT COUNT(*) n FROM {p}ews_office_day_%s" % t)[0]['n'])
    tables = lambda: len(q("SHOW TABLES LIKE '{p}ews_office_day_%'"))
    grants = lambda **g: php("update_option('ews_office_days_grants',[%s],true);" % ','.join("%d=>'%s'" % (ids[k], v) for k, v in g.items()))
    broken = lambda what='', how='fail': php("update_option('ews_e2e_od',['%s'=>'%s'],false);" % (how, what) if what else "delete_option('ews_e2e_od');")
    P = php('echo $p;')
    alone = lambda: int(q("SELECT COUNT(*) n FROM {p}ews_office_day_result_people p LEFT JOIN {p}ews_office_day_results r ON r.id=p.result_id WHERE r.id IS NULL")[0]['n'])   # people without their result

    def form(p, action='ews_office_days_save', at=0):
        f = [x for x in re.findall(r'<form method="post".*?</form>', p, re.S) if 'value="%s"' % action in x][at]
        return {html.unescape(k): html.unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*?name="([^"]+)" value="([^"]*)"', f)}

    def post(who, data):
        """@return the query values of where it goes"""
        st, body, h = who.req('/wp-admin/admin-post.php', data)
        u = urllib.parse.parse_qs(urllib.parse.urlparse(h.get('Location', '')).query)
        return {k: v[0] for k, v in u.items()} | {'_st': st, '_body': body[:300]}

    def save(who, name, **a):
        return int(post(who, {**form(page(who, **{**RUN, **a})), 'od_name': name}).get('od_saved', 0))

    listed = lambda p: re.findall(r'<li><div><(a|b)[^>]*>(.*?)</\1>', p)

    def excel(who, url):
        u = html.unescape(url)
        r = who.op.open('http://127.0.0.1:8080' + u[u.index('/wp-admin'):]).read()
        if r[:2] != b'PK':
            return ''
        return html.unescape(' '.join(re.findall(r'<t[^>]*>(.*?)</t>', zipfile.ZipFile(io.BytesIO(r)).read('xl/worksheets/sheet1.xml').decode(), re.S)))
    xurl = lambda p: re.search(r'href="([^"]*ews_office_days_export[^"]*)"', p).group(1)

    # ---------------------------------------------------------------- the tables
    adm.req('/app/')
    check('off: no tables', tables() == 0)
    check('off: both actions refuse', all('Access denied' in adm.req('/wp-admin/admin-post.php?action=ews_office_days_' + a)[1] for a in ('save', 'delete')) and tables() == 0)
    broken('ews_office_day_result')
    r = feature(True)
    check('the tables cannot be made: it is not turned on, and says so', 'od_table' in r[2].get('Location', '') and php("echo (int)get_option('ews_feature_office_days');") == '0', r[2].get('Location'))
    broken()
    # A site that had 3.31.220's report on, with a permission someone took away.
    php("update_option('ews_feature_office_days',1,true);update_option('ews_office_days_made',1,true);update_option('ews_e2e_od',['fail'=>'ews_office_day_result'],false);")   # in one go: WP-CLI's next start would make them
    p = page(adm, **RUN)
    check('on since 3.31.220, and the tables cannot be made: the report works, without Save', 'Od Ann' in rows(p) and 'ews_office_days_save' not in p and php("echo (int)get_option('ews_office_days_made').'/'.(int)get_transient('ews_office_days_wait');") == '1/1' and tables() == 0)
    broken()
    adm.req('/app/')
    check('...not tried again at once', tables() == 0)
    php("delete_transient('ews_office_days_wait');")
    adm.req('/app/')
    check('...then the next request makes them; no role is given a permission by it', tables() == 2 and php("echo get_option('ews_office_days_made');") == '2' and php("echo (int)get_role('ews_administrator')->has_cap('ews_office_days_all');") == '0')
    feature(False)
    p = page(adm, **RUN)
    check('off again: nothing on the page, the tables stay', 'wfo-od' not in p and tables() == 2)
    feature(True)

    # ---------------------------------------------------------------- save and open
    p = page(adm, **RUN)
    check('nothing saved: no list; the result can be saved', 'wfo-od-saved' not in p and 'Save result' in p and count() == 0)
    check('before Run there is nothing to save', 'ews_office_days_save' not in page(adm))
    f = form(p)
    r = post(adm, {**f, 'od_name': 'December "review" & Co'})
    check('saved: it opens the copy', r.get('od_saved') and r.get('od_done') == 'saved' and count() == 1 and count('result_people') == len(rows(p)), r)
    a = int(r['od_saved'])
    c = page(adm, od_saved=a, od_show='all', od_done='saved')
    shown, summary = kept(rows(p)), kpis(p)
    check('the copy is what was on the screen', rows(c) == shown and kpis(c) == summary, [rows(c).get('Od Ann'), shown.get('Od Ann')])
    check('...with its name as typed, who and when, the rule, and no form to run', 'December &quot;review&quot; &amp; Co' in c and 'Saved by you on' in c and '2 days a week' in c and 'A fixed copy' in c and 'wfo-od-form' not in c and 'The result is saved' in note(c))
    check('...in the audit log', any(str(a) in map(str, x.values()) and 'December' in x['details'] for x in q("SELECT * FROM {p}ews_audit_log WHERE action='office_days_saved'")))
    r2 = post(adm, {**f, 'od_name': 'Again'})
    check('the same form again under another name: the same copy, and it says so', int(r2['od_saved']) == a and count() == 1 and r2.get('od_done') == 'already' and 'saved already' in note(page(adm, od_saved=a, od_done='already')))
    check('...under the same name: saved', post(adm, {**f, 'od_name': 'December "review" & Co'}).get('od_done') == 'saved' and count() == 1)
    php("""$wpdb->query("DELETE FROM {$p}ews_time_logs WHERE employee_id=%d");$wpdb->update($p.'ews_employees',['name'=>'Od Changed'],['id'=>%d]);$wpdb->query("DELETE FROM {$p}ews_schedule WHERE employee_id=%d");$wpdb->query("UPDATE {$p}ews_teams SET name='Od Renamed' WHERE name='Od One'");""" % (ids['ann'], ids['ann'], ids['cat']))
    c = page(adm, od_saved=a, od_show='all')
    check('the attendance, a name, a plan and a team changed: the copy is the same, a new run is not', rows(c) == shown and kpis(c) == summary and kept(rows(page(adm, **RUN))) != shown)
    check('its Excel has the numbers of that day and its name', 'Od Ann' in (x := excel(adm, xurl(c))) and 'December' in x and 'Od Changed' not in x, x[:300])
    check('the filters keep the copy', 'od_saved=%d' % a in c and rows(page(adm, od_saved=a, od_show='over')).keys() <= shown.keys() and 'wfo-od-copy' in page(adm, od_saved=a, od_show='over'))

    # ---------------------------------------------------------------- what cannot be saved
    p = page(adm, **RUN)
    f = form(p)
    php("$wpdb->insert($p.'ews_time_logs',['employee_id'=>%d,'user_id'=>1,'work_date'=>'%s','event_type'=>'sign_in','event_at'=>'%s 08:50:00','scheduled_status'=>'Office']);" % (ids['dan'], day(1, 1), day(1, 1)))
    r = post(adm, {**f, 'od_name': 'Too late'})
    check('a Sign In added between Run and Save: nothing is saved', r.get('od_error') == 'changed' and count() == 1, r)
    n = page(adm, **{k: v for k, v in r.items() if k.startswith('od_')})
    check('...the new numbers are shown, it says so, and the name is still there', 'Something changed' in note(n) and 'value="Too late"' in n and rows(n) and form(n)['od_print'] != f['od_print'])
    check('...and saved when pressed again', post(adm, {**form(n), 'od_name': 'Too late'}).get('od_saved') and count() == 2)
    f = form(page(adm, **RUN))
    check('other choices than those shown: nothing is saved', post(adm, {**f, 'od_need': '1', 'od_name': 'x'}).get('od_error') == 'changed' and post(adm, {**f, 'od_print': '', 'od_name': 'x'}).get('od_error') == 'changed' and count() == 2)
    check('without a name, too long, or without a token', post(adm, {**f, 'od_name': '  '}).get('od_error') == 'name' and post(adm, {**f, 'od_name': 'x' * 61}).get('od_error') == 'name' and post(adm, {**f, 'od_token': 'x', 'od_name': 'x'}).get('od_error') == 'save' and count() == 2)
    check('without its nonce', post(adm, {**f, '_wpnonce': 'x', 'od_name': 'x'})['_st'] == 403 and count() == 2)
    for what, how in (('ews_office_day_result_people (result_id', 'fail'), ('COMMIT', 'fail'), ('COUNT(*) FROM ' + P + 'ews_office_day_results', 'fail'), ('COUNT(*) FROM ' + P + 'ews_office_day_result_people', 'fail'), ('ews_office_day_result_people (result_id', 'lost')):
        broken(what, how)
        r = post(adm, {**f, 'od_name': 'Broken'})
        broken()
        check('a save that fails (%s, %s) leaves nothing' % (how, what.replace(P, '')), r.get('od_error') == 'save' and count() == 2 and alone() == 0, [r, alone()])
    broken('1', 'busy')
    r = post(adm, {**f, 'od_name': 'Twice'})
    n = page(adm, **{k: v for k, v in r.items() if k.startswith('od_')})
    broken()
    check('the first press is still saving: it says so, and the form it gives is the same one', r.get('od_error') == 'busy' and 'still being saved' in note(n) and form(n)['od_token'] == f['od_token'] and 'value="Twice"' in n and count() == 2, r)
    out = []

    def at_once():
        body = urllib.parse.urlencode({**f, 'od_name': 'Twice'}).encode()
        try:
            adm.op.open(urllib.request.Request(RACE + '/wp-admin/admin-post.php', data=body))
        except urllib.error.HTTPError as e:
            out.append({k: v[0] for k, v in urllib.parse.parse_qs(urllib.parse.urlparse(e.headers.get('Location', '')).query).items()})
    th = [threading.Thread(target=at_once) for _ in range(4)]
    [t.start() for t in th], [t.join() for t in th]
    check('the same form sent four times at once: one copy', count() == 3 and len(out) == 4 and len({x.get('od_saved') for x in out}) == 1 and out[0].get('od_saved'), out)
    php("for($i=0;$i<47;$i++)$wpdb->query(\"INSERT INTO {$p}ews_office_day_results (submit_token,name,scope,period_start,period_end,need,make_up_weeks,counted_from,meta,saved_by,saved_at) VALUES ('fill-$i','Fill $i','all','2026-01-04','2026-01-08',2,4,'2026-01-08','{}',1,'2026-01-09 10:00:00')\");")
    check('the 51st is refused, none is removed', post(adm, {**form(page(adm, **RUN)), 'od_name': 'One more'}).get('od_error') == 'full' and count() == 50)
    lp = page(adm)
    check('50 in the list, newest first', len(listed(lp)) == 50 and 'Fill 46' in listed(lp)[0][1])
    php("for($i=50;$i<55;$i++)$wpdb->query(\"INSERT INTO {$p}ews_office_day_results (submit_token,name,scope,period_start,period_end,need,make_up_weeks,counted_from,meta,saved_by,saved_at) VALUES ('fill-$i','Fill $i','all','2026-01-04','2026-01-08',2,4,'2026-01-08','{}',99999,'2026-01-09 10:00:00')\");")
    l1, l2 = listed(page(adm)), listed(page(adm, od_list=2))
    check('more than 50: the rest on the next page', len(l1) == 50 and len(l2) == 5 and not {x[1] for x in l1} & {x[1] for x in l2}, [len(l1), len(l2)])
    php("$wpdb->query(\"DELETE FROM {$p}ews_office_day_results WHERE submit_token LIKE 'fill-%'\");")
    broken('COUNT(*) FROM ' + P + 'ews_office_day_results')
    n = page(adm)
    broken()
    check('the list cannot be read: it says so', 'saved results could not be read' in note(n) and not listed(n))

    # ---------------------------------------------------------------- a manager and their own people
    grants(m1='team', m2='team')
    s1 = save(m1, 'Mona team')
    check('a manager saves a result of their team', s1 and int(q("SELECT people_count n FROM {p}ews_office_day_results WHERE id=%d" % s1)[0]['n']) == 2 and q("SELECT scope FROM {p}ews_office_day_results WHERE id=%d" % s1)[0]['scope'] == 'team')
    check('they see theirs, not the whole-company ones', [x[1] for x in listed(page(m1))] == ['Mona team'] and 'not available' in note(page(m1, od_saved=a)) and not rows(page(m1, od_saved=a, od_show='all')))
    check('another manager with nobody in it does not', not listed(page(m2)) and not rows(page(m2, od_saved=s1, od_show='all')))
    check('...the same words as for one that is not there', note(page(m2, od_saved=s1)) == note(page(m2, od_saved=999999)) != '')
    check('...nor its Excel by the number', excel_refused(m2, xurl(page(m2, **RUN)), s1))
    boss('ben', 'm2')
    c = page(m2, od_saved=s1, od_show='all')
    check('someone in it moved to them: they see the copy, that person only, and the numbers of that person', [x[1] for x in listed(page(m2))] == ['Mona team'] and list(rows(c)) == ['Od Ben'] and 'Saved by Od Mona on' in c and kpis(c)[0] == '1', [rows(c).keys(), kpis(c)])
    check('...in Excel too', 'Od Ben' in (x := excel(m2, xurl(c))) and 'Od Changed' not in x and 'Od Ann' not in x, x[:300])
    check('...and who saved it no longer sees that person', list(rows(page(m1, od_saved=s1, od_show='all'))) == ['Od Changed'])
    check('a manager may not delete another\'s', 'ews_office_days_delete' not in c and 'ews_office_days_delete' in page(m1, od_saved=s1))
    check('a part of it says that it is one, on the page and in Excel', 'Only the people under you now are shown' in c and 'only the people under the reader now' in excel(m2, xurl(c)) and 'Only the people' not in page(adm, od_saved=s1))
    boss('ann', None)
    c = page(m1, od_saved=s1, od_show='all')
    check('nobody left under them: it stays in their list, empty', [x[1] for x in listed(page(m1))] == ['Mona team'] and not rows(c) and 'wfo-od-copy' in c and kpis(c)[0] == '0' and 'None of the people in this result are under you now' in c and 'There is nobody under you' not in c)
    boss('ann', 'm1'), boss('ben', 'm1')
    check('the whole company sees all of it', len(rows(page(adm, od_saved=s1, od_show='all'))) == 2 and 'Mona team' in [x[1] for x in listed(page(adm))])

    # ---------------------------------------------------------------- levels that change
    grants(m1='team', m3='all')
    s3 = save(m3, 'Omar all')
    check('the whole company by name: saves everyone', len(rows(page(m3, od_saved=s3, od_show='all'))) == len(rows(page(adm, **RUN))))
    boss('dan', 'm3')
    grants(m1='team', m3='team')
    lp = page(m3)
    check('now their own team only: the name of their old one stays, without opening it', ('b', 'Omar all') in listed(lp) and 'you can delete it, not open it' in lp and not rows(page(m3, od_saved=s3, od_show='all')))
    check('...and they may delete it', post(m3, form(lp, 'ews_office_days_delete')).get('od_done') == 'deleted' and not q("SELECT id FROM {p}ews_office_day_results WHERE id=%d" % s3))
    grants(m1='all')
    check('a manager who now sees the whole company opens everything', len(rows(page(m1, od_saved=a, od_show='all'))) == len(shown) and len(rows(page(m1, od_saved=s1, od_show='all'))) == 2)
    grants()
    check('no permission any more: nothing', 'wfo-od' not in page(m1, od_saved=s1) and 'Access denied' in m1.req('/wp-admin/admin-post.php', {'action': 'ews_office_days_delete', 'od_saved': s1})[1])
    grants(m1='team', m2='team')

    # ---------------------------------------------------------------- failed reads, delete
    broken('ews_office_day_result_people')
    c = page(adm, od_saved=a, od_show='all')
    broken()
    check('the people cannot be read: it says so and shows no number', 'could not be read' in note(c) and not rows(c) and not kpis(c), note(c))
    php("$wpdb->query(\"DELETE FROM {$p}ews_office_day_result_people WHERE result_id=%d LIMIT 1\");" % a)
    check('someone of it is missing: the same', 'could not be read' in note(page(adm, od_saved=a, od_show='all')))
    f = form(page(m1, od_saved=s1), 'ews_office_days_delete')
    check('delete needs the nonce of that one', m1.req('/wp-admin/admin-post.php', {**f, 'od_saved': a})[0] == 403 and count() >= 2)
    def whole(who, i, was):
        """The result is all there: its row, everyone in it, the page and the Excel as before."""
        c = page(who, od_saved=i, od_show='all')
        n = int(q("SELECT COUNT(*) n FROM {p}ews_office_day_result_people WHERE result_id=%d" % i)[0]['n'])
        head = q("SELECT people_count n FROM {p}ews_office_day_results WHERE id=%d" % i)
        return bool(head) and int(head[0]['n']) == n > 0 and rows(c) == was and bool(was) and all(x in excel(who, xurl(c)) for x in was)
    was = rows(page(m1, od_saved=s1, od_show='all'))
    check('the result is whole before any of this', len(was) == 2 and whole(m1, s1, was), was)
    for what, how in (('DELETE ', 'fail'), ('1', 'held')):
        broken(what, how)
        r = post(m1, f)
        broken()
        check('a delete that fails (%s) says so, and the result still opens and exports with everyone in it' % how, r.get('od_error') == 'delete' and whole(m1, s1, was) and not q("SELECT id FROM {p}ews_audit_log WHERE action='office_days_deleted' AND details LIKE 'Mona%'"), r)
    s4 = save(m1, 'Lost on the way')
    f4 = form(page(m1, od_saved=s4), 'ews_office_days_delete')
    broken('ews_office_day_result_people', 'lost')   # just before the people are deleted
    r = post(m1, f4)
    broken()
    gone = not q("SELECT id FROM {p}ews_office_day_results WHERE id=%d" % s4) and not q("SELECT employee_id FROM {p}ews_office_day_result_people WHERE result_id=%d" % s4)
    check('a connection lost while deleting: all of it is deleted, or nothing is, and the message is true', (r.get('od_done') == 'deleted' and gone) or (r.get('od_error') == 'delete' and whole(m1, s4, was)), [r, gone])
    r = post(m1, f)
    check('deleted, with its people, in the audit log', r.get('od_done') == 'deleted' and not q("SELECT employee_id FROM {p}ews_office_day_result_people WHERE result_id=%d" % s1) and 'Mona team' in ''.join(x['details'] for x in q("SELECT details FROM {p}ews_audit_log WHERE action='office_days_deleted'")))
    check('a second press changes nothing', post(m1, f).get('od_error') == 'gone' and len(q("SELECT id FROM {p}ews_audit_log WHERE action='office_days_deleted' AND details LIKE 'Mona%'")) == 1)
    s2 = save(m2, 'Nabil team')
    check('the whole company deletes anyone\'s', post(adm, form(page(adm, od_saved=s2), 'ews_office_days_delete')).get('od_done') == 'deleted' and not q("SELECT id FROM {p}ews_office_day_results WHERE id=%d" % s2))
    un = open(os.path.join(HERE, '..', 'workforce-one', 'uninstall.php')).read()
    check('uninstalling removes both tables', "'ews_office_day_results'" in un and "'ews_office_day_result_people'" in un)


def excel_refused(who, url, saved):
    """Their own export link (a real nonce), with someone else's result."""
    n = re.search(r'_wpnonce=([a-f0-9]+)', html.unescape(url)).group(1)
    st, body, _ = who.req('/wp-admin/admin-post.php?action=ews_office_days_export&od_saved=%d&_wpnonce=%s' % (saved, n))
    return st != 200 and body[:2] != 'PK'


try:
    main()
finally:
    restore()
print('%d/%d' % (sum(results), len(results)))
sys.exit(0 if results and all(results) else 1)
