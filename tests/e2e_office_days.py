"""The office days report (3.31.220, docs/tasks/office-days.md; mockup docs/mockups/office-days/), HTTP on a real site.

Pins: off by default (no tab, no permission rows, the export refuses, the switch costs no query); turning it on gives the administrators
its two permissions once (an untick stays); the permissions never open wp-admin nor another report or export; the whole company, their own
team (the people under them, indirect too), by role or for one person by name, nobody under them, a person who left; nothing is worked out
before Run; the numbers of a known month: a day missing, a late day, one made up, a leave, a week without a plan, the first late day of a
month, a person's own number of days; a team that is not theirs; wrong choices; a failed read shows no number; Excel says what the screen
says; the location that does not refuse a Sign In from outside.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_office_days.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes attendance test data.
"""
import datetime, html, io, json, os, re, shutil, sys, urllib.parse, zipfile

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import HERE, S, Session, check, php, q, results, wp  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
OPTS = ['ews_feature_office_days', 'ews_office_days_made', 'ews_office_days_grants']
php("""file_put_contents(getenv('S').'/office_days_saved.ser',serialize($wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%' AND option_name NOT LIKE '%transient%'",ARRAY_A)));
    foreach(""" + repr(OPTS) + """ as $o)delete_option($o);
    $m=get_option('ews_role_permissions'); if(is_array($m)){foreach($m as $r=>$c)unset($m[$r]['ews_office_days_all'],$m[$r]['ews_office_days_team']);update_option('ews_role_permissions',$m,false);}
    foreach(wp_roles()->role_objects as $r){$r->remove_cap('ews_office_days_all');$r->remove_cap('ews_office_days_team');}""")
MU = php("wp_mkdir_p(WPMU_PLUGIN_DIR);echo WPMU_PLUGIN_DIR;") + '/ews-e2e-office-days.php'
shutil.copy(os.path.join(HERE, 'e2e_office_days_mu.php'), MU)


def restore():
    if os.path.exists(MU):
        os.unlink(MU)
    php("""foreach(""" + repr(OPTS + ['ews_e2e_od', 'ews_role_permissions', 'ews_feature_schedule_planner', 'ews_schedule_types_config']) + """ as $o)delete_option($o);   // put back below when they were there
        foreach(unserialize(file_get_contents(getenv('S').'/office_days_saved.ser')) as $o)$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s) ON DUPLICATE KEY UPDATE option_value=VALUES(option_value),autoload=VALUES(autoload)",$o['option_name'],$o['option_value'],$o['autoload']));
        foreach(wp_roles()->role_objects as $r){$r->remove_cap('ews_office_days_all');$r->remove_cap('ews_office_days_team');}
        $ids=$wpdb->get_col("SELECT id FROM {$p}ews_employees WHERE email LIKE '%@od.example.com'");
        if($ids)foreach(['ews_schedule','ews_time_logs','ews_employee_relationships','ews_team_members'] as $t)$wpdb->query("DELETE FROM {$p}$t WHERE employee_id IN (".implode(',',$ids).")");
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE email LIKE '%@od.example.com'"); $wpdb->query("DELETE FROM {$p}ews_teams WHERE name LIKE 'Od %'"); wp_cache_flush();""")


def main():
    T = datetime.date.fromisoformat(php("echo current_time('Y-m-d');"))
    sunday = T - datetime.timedelta(days=(T.weekday() + 1) % 7)
    if T > sunday + datetime.timedelta(days=4):
        sunday += datetime.timedelta(weeks=1)   # Friday and Saturday: this week's last working day has passed, so it is a whole one
    day = lambda w, i=0: (sunday - datetime.timedelta(weeks=9 - w) + datetime.timedelta(days=i)).isoformat()   # week 1..8, the last 8 that are over
    # One letter a week: 2 = both days, 1 = one, 0 = none, 3 = an extra day, L = both and the second late, V = on leave, - = no plan.
    plans = {'short': ('Od Short', '12222222'), 'late': ('Od Late', '22222L22'), 'paid': ('Od Paid', '22222132'), 'away': ('Od Away', '222V2222'),
             'free': ('Od Unplanned', '222-2222'), 'under': ('Od Under', '22222220'), 'out': ('Od Outsider', '22222211'), 'own': ('Od Own', '11111111'),
             'early': ('Od Early', 'LLLLLLLL'), 'gone': ('Od Gone', '00000000'), 'noatt': ('Od Noattendance', '00000000')}
    ids = json.loads(php("""
        foreach(['ews_audit_log','ews_company_calendar','ews_schedule','ews_time_logs'] as $t)$wpdb->query("DELETE FROM {$p}$t");
        foreach(['ews_schedule_types_config','ews_shifts','ews_ramadan'] as $o)delete_option($o);
        update_option('ews_working_days',[0,1,2,3,4],false);update_option('ews_working_hours',['start'=>'09:00','normal_until'=>'09:00','end'=>'17:00'],false);update_option('ews_grace_period',15,false);
        foreach(['Od One','Od Two'] as $n){$wpdb->insert($p.'ews_teams',['name'=>$n,'active'=>1]);$tm[]=(int)$wpdb->insert_id;}
        $o=[];$mk=function($login,$role,$name)use($wpdb,$p,&$o){$u=0;if($role!==''){$u=username_exists($login)?:wp_create_user($login,$login.'pass',$login.'@od.example.com');$w=new WP_User($u);foreach((array)$w->caps as $c=>$v)$w->remove_cap($c);$w->set_role($role);}
            $wpdb->insert($p.'ews_employees',['name'=>$name,'domain_name'=>$login,'email'=>$login.'@od.example.com','active'=>1,'attendance_enabled'=>1,'hire_date'=>'2020-01-01']+($u?['wp_user_id'=>$u]:[]));return (int)$wpdb->insert_id;};
        $o['mgr']=$mk('odmgr','ews_manager','Od Manager');$o['lead']=$mk('odlead','subscriber','Od Lead');$o['none']=$mk('odnone','subscriber','Od Alone');
        $sun=strtotime('%s 12:00:00 UTC');
        foreach(json_decode('%s',true) as $k=>[$name,$plan]){$id=$o[$k]=$mk('od'.$k,'',$name);
            foreach(str_split($plan) as $w=>$c){if($c==='-')continue;
                for($i=0;$i<5;$i++){$d=gmdate('Y-m-d',$sun+86400*(7*($w-8)+$i));$office=$c==='V'?false:$i<($c==='3'?3:2);
                    $wpdb->insert($p.'ews_schedule',['employee_id'=>$id,'work_date'=>$d,'status'=>$c==='V'?'Vacation':($office?'Office':'Work from Home')]);
                    if($office && ($c==='L' || $i<(int)$c))$wpdb->insert($p.'ews_time_logs',['employee_id'=>$id,'user_id'=>1,'work_date'=>$d,'event_type'=>'sign_in','event_at'=>$d.' '.($c==='L'&&$i===1?'09:47:00':'08:55:00'),'scheduled_status'=>'Office']);}}
            $wpdb->insert($p.'ews_team_members',['team_id'=>$tm[in_array($k,['out','own'],true)?1:0],'employee_id'=>$id]);}
        $wpdb->update($p.'ews_employees',['active'=>0],['id'=>$o['gone']]);$wpdb->update($p.'ews_employees',['attendance_enabled'=>0],['id'=>$o['noatt']]);
        $wpdb->query("DELETE FROM {$p}ews_employee_relationships");
        foreach(['short'=>'mgr','late'=>'mgr','paid'=>'mgr','away'=>'mgr','free'=>'mgr','under'=>'short'] as $e=>$m)$wpdb->insert($p.'ews_employee_relationships',['employee_id'=>$o[$e],'related_employee_id'=>$o[$m],'relationship_type'=>'supervisor','active'=>1,'created_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')]);
        echo $wpdb->last_error,wp_json_encode($o);""" .replace('%s 12', sunday.isoformat() + ' 12').replace("json_decode('%s'", "json_decode('" + json.dumps(plans) + "'")).splitlines()[-1])
    adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
    mgr, lead, alone = (Session(u, u + 'pass') for u in ('odmgr', 'odlead', 'odnone'))
    F, ROLES = '/wp-admin/admin.php?page=ews31-features', '/wp-admin/admin.php?page=ews31-roles'

    def feature(on):
        page = adm.req(F)[1]
        n = re.search(r'name="action" value="ews31_features_save".*?name="_wpnonce" value="([^"]+)"|name="_wpnonce" value="([^"]+)"[^>]*>.{0,400}?value="ews31_features_save"', page, re.S)
        return adm.req('/wp-admin/admin-post.php', {'action': 'ews31_features_save', '_wpnonce': n.group(1) or n.group(2), 'section': 'office_days', 'office_days_present': '1', **({'office_days_enabled': '1'} if on else {})})

    RUN = {'od_from': day(1), 'od_to': day(8, 4), 'od_need': 2, 'od_weeks': 4, 'od_form': 1, 'od_free': 1, 'od_run': 1, 'od_show': 'all'}

    def page(who, **a):
        return who.req('/app/?' + urllib.parse.urlencode({'ews_view': 'reports', 'report_type': 'office-days', **a}))[1]

    tab = lambda p: 'office-days' in re.findall(r'class="ews-report-tab[^"]*" href="[^"]*report_type=([a-z-]+)', p)

    def rows(p):
        """name -> (owes, tag, came) of the people on the page, in order."""
        out = {}
        for m in re.finditer(r'<details class="wfo-od-person.*?</details>', p, re.S):
            t = lambda c: html.unescape(re.sub(r'<[^>]+>', '', re.search(r'<span class="wfo-od-%s">(.*?)</span>\s*(?=<span class="wfo-od-|</summary>)' % c, m.group(0), re.S).group(1))).strip()
            out[re.search(r'<b>(.*?)</b>', m.group(0)).group(1)] = (int(t('owes').split()[-1]), t('tag'), t('came'), m.group(0))
        return out

    def save_roles(ticks=None, drop=(), extra=None):
        p = adm.req(ROLES)[1]
        f = next(x for x in re.findall(r'<form.*?</form>', p, re.S) if 'value="ews31_roles_save"' in x)
        d = {html.unescape(k): html.unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*name="([^"]+)" value="([^"]*)"', f)}
        for n in re.findall(r'type="checkbox" name="([^"]+)" value="1"\s+checked', f):
            if n not in drop:
                d[n] = '1'
        for n, body in re.findall(r'<select name="((?:announce|office_days)_grants\[\d+\])".*?>(.*?)</select>', f, re.S):
            d[n] = re.search(r'value="([^"]+)"\s+selected', body).group(1)
        d.update({t: '1' for t in ticks or []})
        d.update(extra or {})
        return adm.req('/wp-admin/admin-post.php', d)

    caps = lambda role: json.loads(php("echo wp_json_encode(array_values(array_filter(array_keys(array_filter((array)get_role('%s')->capabilities)),function($c){return strpos($c,'office_days')!==false;})));" % role))
    grants = lambda: json.loads(php("echo wp_json_encode((object)get_option('ews_office_days_grants',[]));"))
    export = lambda who, url: who.req(html.unescape(url)[html.unescape(url).index('/wp-admin'):])

    # ---------------------------------------------------------------- off
    check('off: the Features page has the switch, unticked', 'id="ews-office-days"' in adm.req(F)[1] and not php("echo (int)get_option('ews_feature_office_days');") == '1')
    p = page(adm)
    check('off: no tab, no style, and the address opens the usual report', not tab(p) and 'wfo-od' not in p and 'app-office-days' not in p and 'data-report="' in p)
    check('off: no permission on the Roles page', 'office_days' not in adm.req(ROLES)[1])
    check('off: the export refuses', adm.req('/wp-admin/admin-post.php?action=ews_office_days_export')[0] != 200)
    check('off: a manager without View reports opens no Reports page', 'data-report="' not in lead.req('/app/?ews_view=reports')[1])

    # ---------------------------------------------------------------- on, permissions
    feature(True)
    check('on: saved, loaded with the other options', php("$a=wp_load_alloptions();echo $a['ews_feature_office_days'];") == '1')
    check('on: the administrators have both, nobody else has any', caps('ews_administrator') == ['ews_office_days_team', 'ews_office_days_all'] and not caps('ews_manager') and not caps('ews_employee') and not caps('administrator'), [caps('ews_administrator'), caps('ews_manager')])
    check('on: it is in the audit log', q("SELECT id FROM {p}ews_audit_log WHERE action='office_days_feature_update'"))
    rp = adm.req(ROLES)[1]
    check('on: two rows and the box on the Roles page', 'Office days report: their own team' in rp and 'Office days report: the whole company' in rp and 'id="ews-office-days-grants"' in rp)
    save_roles(drop=['roles[ews_administrator][ews_office_days_team]'])
    feature(False)
    save_roles()
    feature(True)
    check('an untick stays, also after Roles is saved while off and it is on again', caps('ews_administrator') == ['ews_office_days_all'], caps('ews_administrator'))
    save_roles(ticks=['roles[ews_administrator][ews_office_days_team]'])
    p = page(mgr)
    check('without a permission: the tab is not there, the address opens another report', not tab(p) and 'wfo-od' not in p)
    check('...and an employee has no Reports page', 'wfo-od' not in page(emp) and 'ews_view=reports' not in emp.req('/app/')[1])

    # ---------------------------------------------------------------- the whole company
    p = page(adm)
    check('before Run: the form, no number', 'wfo-od-form' in p and 'wfo-od-kpis' not in p and 'Nothing is kept unless you save it' in p)
    check('the last of the tabs, chosen', re.search(r'class="ews-report-tab active" href="[^"]*office-days"', p) is not None)
    p = page(adm, **RUN)
    r = rows(p)
    owes = {k: v[0] for k, v in r.items() if k.startswith('Od ')}
    link = re.search(r'href="([^"]*ews_office_days_export[^"]*)"', p).group(1)   # the administrator's Excel link, for the failed reads
    check('the days owed', {k: owes.get(k) for k in ('Od Short', 'Od Paid', 'Od Away', 'Od Unplanned', 'Od Under', 'Od Outsider')} == {'Od Short': 1, 'Od Paid': 0, 'Od Away': 0, 'Od Unplanned': 0, 'Od Under': 2, 'Od Outsider': 2}, owes)
    check('the first late day of its month is let go, and shown', owes['Od Late'] == 0 and 'The first of the month, not counted' in r['Od Late'][3] and '47 minutes late' in r['Od Late'][3], r['Od Late'][3][-900:])
    check('neither who left nor who has no attendance is in it', 'Od Early' in r and 'Od Gone' not in r and 'Od Noattendance' not in r, list(r))
    lates = [day(i, 1) for i in range(1, 9)]
    w = next(i for i in range(2, 9) if lates[i - 2][:7] == day(i)[:7] == lates[i - 1][:7])
    want = sum(1 for i in range(w - 1, 8) if any(x[:7] == lates[i][:7] for x in lates[:i]))
    r2 = rows(page(adm, **{**RUN, 'od_from': day(w)}))
    check('a late day of the same month before the period is its first one', r2['Od Early'][0] == want, [w, want, r2['Od Early'][:3]])
    check('one past its time is first', list(r)[0] in ('Od Own', 'Od Short') and r['Od Short'][1] == 'Past the time', list(r))
    left = (datetime.date.fromisoformat(day(8, 4)) + datetime.timedelta(weeks=4) - T).days
    check('the time left', r['Od Under'][1] == '%d days left' % left, r['Od Under'][1])
    check('came, of those asked for: a leave and a week without a plan ask for nothing', r['Od Away'][2] == '14 of 14' and r['Od Unplanned'][2] == '14 of 14' and r['Od Paid'][2] == '16 of 16', [r[k][2] for k in ('Od Away', 'Od Unplanned', 'Od Paid')])
    check('...the week says so', '1 week without a plan' in r['Od Unplanned'][3] and 'No plan' in r['Od Unplanned'][3] and 'Nothing asked' in r['Od Away'][3])
    check('a day made up says when', 'Made up in the week of' in r['Od Paid'][3] and 'is-paid' in r['Od Paid'][3])
    p2 = rows(page(adm, **{k: v for k, v in RUN.items() if k != 'od_free'}))
    check('od_form without the tick: the late day is owed', p2['Od Late'][0] == 1 and p2['Od Late'][2] == '16 of 16', p2['Od Late'][:3])
    p2 = rows(page(adm, **{**RUN, 'od_need': 3}))
    check('another number of days a week', p2['Od Short'][0] == 9 and p2['Od Paid'][0] == 8, {k: v[0] for k, v in p2.items()})
    check('a location that does not refuse a Sign In from outside is named', 'is not refused at: Cairo HQ' in p)
    php("$wpdb->query(\"UPDATE {$p}ews_locations SET enforcement=1\");")
    check('...and not when every one does', 'is not refused' not in page(adm, **RUN))
    show = lambda s, who=adm, **a: rows(page(who, **{**RUN, 'od_show': s, **a}))
    check('Owe days, Past their time, Everyone', set(show('owe')) == {k for k, v in show('all').items() if v[0]} and all(v[1] == 'Past the time' for v in show('over').values()) and 'Od Short' in show('over') and 'Od Under' not in show('over'))
    t = show('all', od_team='Od Two')
    check('one team', set(t) == {'Od Outsider', 'Od Own'}, set(t))
    fri = datetime.date.fromisoformat(day(2)) - datetime.timedelta(days=2)
    check('a period from a Friday does not begin with the week before', '7 whole weeks' in page(adm, **{**RUN, 'od_from': fri.isoformat()}))
    check('a past period says what the time left is counted from', 'A past period' in page(adm, **{**RUN, 'od_to': day(6, 4)}) and 'A past period' not in p)
    check('part of a week: it counts from its start, and the week that is not over is left out', '8 whole weeks' in page(adm, **{**RUN, 'od_from': day(1, 2), 'od_to': (T + datetime.timedelta(days=30)).isoformat()}))

    # ---------------------------------------------------------------- a person's own number
    php("update_option('ews_feature_schedule_planner',1,false);")
    adm.req(F)
    own = php("""$t='';foreach($wpdb->get_col("SHOW TABLES LIKE '{$p}ews_%%'") as $x)if(in_array('office_days',$wpdb->get_col("DESCRIBE $x"),true)&&in_array('employee_id',$wpdb->get_col("DESCRIBE $x"),true))$t=$x;
        if($t){$wpdb->query("DELETE FROM $t WHERE employee_id=%d");$wpdb->insert($t,['employee_id'=>%d,'office_days'=>1]);}echo $t.$wpdb->last_error;""" % (ids['own'], ids['own']))
    r = rows(page(adm, **RUN))
    check('a person with their own number of days is measured by it (Schedule planner)', own and r['Od Own'][0] == 0 and '1 day a week' in r['Od Own'][3], [own, r['Od Own'][:3]])
    php("$wpdb->query('DELETE FROM %s WHERE employee_id=%d');delete_option('ews_feature_schedule_planner');" % (own, ids['own']))
    check('...and by the form again without it', rows(page(adm, **RUN))['Od Own'][0] == 8)

    # ---------------------------------------------------------------- their own team
    save_roles(ticks=['roles[ews_manager][ews_office_days_team]'])
    check('a role is given "their own team"', caps('ews_manager') == ['ews_office_days_team'])
    p = page(mgr, **RUN)
    team = {'Od Short', 'Od Late', 'Od Paid', 'Od Away', 'Od Unplanned', 'Od Under'}
    check('the people under them only, indirect ones too, not themselves', set(rows(p)) == team, set(rows(p)))
    check('the teams to choose from are theirs', 'value="Od One"' in p and 'Od Two' not in p)
    check('a team of others in the address changes nothing', set(rows(page(mgr, **{**RUN, 'od_team': 'Od Two'}))) == team)
    xl = re.search(r'href="([^"]*ews_office_days_export[^"]*)"', p).group(1)

    def book(raw):
        z = zipfile.ZipFile(io.BytesIO(raw))
        names = re.findall(r'<sheet [^>]*name="([^"]+)"', z.read('xl/workbook.xml').decode())
        shared = [html.unescape(re.sub(r'<[^>]+>', '', x)) for x in re.findall(r'<si>(.*?)</si>', z.read('xl/sharedStrings.xml').decode(), re.S)] if 'xl/sharedStrings.xml' in z.namelist() else []
        out = {}
        for i, n in enumerate(names):
            grid = []
            for row in re.findall(r'<row [^>]*>(.*?)</row>', z.read('xl/worksheets/sheet%d.xml' % (i + 1)).decode(), re.S):
                line = []
                for attrs, body in re.findall(r'<c ([^>]*?)(?:/>|>(.*?)</c>)', row, re.S):
                    v = re.search(r'<(?:v|t)[^>]*>(.*?)</(?:v|t)>', body or '', re.S)
                    v = html.unescape(v.group(1)) if v else ''
                    line.append(shared[int(v)] if 't="s"' in attrs and v else v)
                grid.append(line)
            out[n] = grid
        return out
    raw = mgr.op.open('http://127.0.0.1:8080' + html.unescape(xl)[html.unescape(xl).index('/wp-admin'):])
    kind, data = raw.headers.get('Content-Type', ''), raw.read()
    b = book(data) if data[:2] == b'PK' else {}
    flat = [x for g in b.values() for x in g]
    main_rows = {x[0]: x for x in flat if len(x) == 13 and x[0].startswith('Od ')}
    check('Excel: the same people and days as on the screen', 'spreadsheetml' in kind and {k: int(float(x[3])) for k, x in main_rows.items()} == {k: v[0] for k, v in rows(p).items()}, [kind, data[:80], {k: x[:6] for k, x in main_rows.items()}])
    head = next(x for x in flat if 'Asked For' in x)
    col = lambda x, h: x[head.index(h)]
    same = {k: ('%s of %s' % (int(float(col(main_rows[k], 'Came'))), int(float(col(main_rows[k], 'Asked For')))), int(float(col(main_rows[k], 'Overdue'))) > 0) for k in main_rows}
    check('...the same days come and asked for, and who is past their time', same == {k: (v[2], v[1] == 'Past the time') for k, v in rows(p).items()}, same)
    dsheet = [x for x in b.get('Days', []) if x and x[0].startswith('Od ')]
    check('Excel: the sheet of days', sorted((x[0], x[2], x[6]) for x in dsheet) == [('Od Late', 'Late', 'First of the month, not counted'), ('Od Paid', 'Day missing', 'Made up'), ('Od Short', 'Day missing', 'Overdue'), ('Od Under', 'Day missing', 'Owed'), ('Od Under', 'Day missing', 'Owed')], dsheet)
    check('...in the audit log', q("SELECT id FROM {p}ews_audit_log WHERE action='report_export' AND details LIKE 'Office days Excel%'"))
    bad = html.unescape(xl).replace('_wpnonce=', '_wpnonce=0')
    check('the export needs its own link', mgr.req(bad[bad.index('/wp-admin'):])[0] != 200)

    # ---------------------------------------------------------------- one person by name
    save_roles(extra={'office_days_add': 'Od Lead · #%d' % ids['lead'], 'office_days_add_level': 'all'})
    check('given to one person by name, in the audit log', grants() == {str(ids['lead']): 'all'} and 'Od Lead' in ''.join(x['details'] for x in q("SELECT details FROM {p}ews_audit_log WHERE action='office_days_grant_update'")), grants())
    save_roles(extra={'office_days_add': 'Somebody'})
    check('a name not from the list changes nothing', grants() == {str(ids['lead']): 'all'})
    p = page(lead, **RUN)
    check('an employee given the whole company sees everyone, and this report alone', {'Od Outsider', 'Od Short'} <= set(rows(p)) and 'ews-report-tab' not in p and 'ews_view=reports' in lead.req('/app/')[1])
    check('...no other report by its address', all('data-report="office-days"' in lead.req('/app/?ews_view=reports&report_type=' + k)[1] for k in ('summary', 'attendance', 'leave', 'workforce', '')))
    w = lead.req('/wp-admin/admin.php?page=ews31')
    check('...nor wp-admin', w[0] in (302, 403, 404) or 'not allowed' in w[1].lower(), w[0])
    def nonce(who, action):
        """A real nonce of this session: the refusal must come from the permission, not from the link."""
        php("update_option('ews_e2e_od',['nonce'=>'%s'],false);" % action)
        n = who.req('/app/')[1]
        php("delete_option('ews_e2e_od');")
        return n[n.index('nonce:') + 6:]
    n, v = nonce(lead, 'ews31_report'), nonce(lead, 'ews_report_view')
    check('the nonces are real ones', len(n) == 10 and len(v) == 10 and 'Access denied' not in adm.req('/wp-admin/admin-post.php?action=ews31_report_xlsx&report_type=summary&_wpnonce=' + n)[1])
    no = {a: lead.req('/wp-admin/admin-post.php?action=%s&report_type=summary&name=x&view=x&_wpnonce=%s' % (a, m)) for a, m in (('ews31_report_download', n), ('ews31_report_xlsx', n), ('ews31_report_email', n), ('ews_report_view_save', v), ('ews_report_view_delete', v))}
    check('...nor another export, email or saved view', all('Access denied' in x[1] for x in no.values()), {k: (x[0], x[1][:200]) for k, x in no.items()})
    mine = re.search(r'href="([^"]*ews_office_days_export[^"]*)"', p).group(1)
    got = lead.op.open('http://127.0.0.1:8080' + html.unescape(mine)[html.unescape(mine).index('/wp-admin'):]).read()
    check('...but this one\'s Excel', got[:2] == b'PK', got[:80])
    check('...nor Attendance Insights', 'wfo-insights' not in lead.req('/app/?ews_view=attendance-insights')[1])
    php("update_option('ews_office_days_grants',[%d=>'team',%d=>'team'],true);" % (ids['lead'], ids['none']))
    p = page(alone, **RUN)
    check('their own team with nobody under them: it says so', 'There is nobody under you' in p and not rows(p))
    php("update_option('ews_office_days_grants',[%d=>'all'],true);" % ids['mgr'])
    check('by role and by name: the wider of the two', 'Od Outsider' in rows(page(mgr, **RUN)))
    php("$wpdb->query(\"UPDATE {$p}ews_employees SET active=0 WHERE id=%d\");update_option('ews_office_days_grants',[%d=>'all'],true);" % (ids['lead'], ids['lead']))
    check('a person who left sees nothing', not rows(page(lead, **RUN)))
    check('...and the box says so', 'the permission no longer works' in adm.req(ROLES)[1])
    php("$wpdb->query(\"UPDATE {$p}ews_employees SET active=1 WHERE id=%d\");" % ids['lead'])

    # ---------------------------------------------------------------- wrong choices and failed reads
    note = lambda **a: re.sub(r'<[^>]+>', '', (re.search(r'<p class="wfo-od-note" role="status">.*?</p>', page(adm, **{**RUN, **a})) or [''])[0])
    check('no whole week that is over', 'at least one whole week' in note(od_from=(T + datetime.timedelta(days=7)).isoformat(), od_to=(T + datetime.timedelta(days=14)).isoformat()) and 'at least one whole week' in note(od_from=day(8), od_to=day(1)))
    check('more than a year', 'a year at most' in note(od_from=(T - datetime.timedelta(days=800)).isoformat()))
    check('numbers out of range are the usual ones', 'name="od_need" value="2"' in page(adm, **{**RUN, 'od_need': 99, 'od_weeks': 'x'}))
    check('odd values do not break the page', 'wfo-od-form' in adm.req('/app/?ews_view=reports&report_type=office-days&od_run=1&od_from[]=1&od_team[]=x&od_page=-4&od_show=%22%3E')[1])
    php("update_option('ews_e2e_od',['max'=>10],false);")
    check('too much for one run', 'too much for one run' in note())
    for what in ('event_type,event_at,branch_flag', 'ews_schedule', 'ews_company_calendar'):
        php("update_option('ews_e2e_od',['fail'=>'%s'],false);" % what)
        p = page(adm, **RUN)
        check('a failed read (%s): it says so and shows no number' % what, 'could not be read' in p and not rows(p) and 'wfo-od-kpis' not in p, note())
        st = export(adm, link)[0]
        check('...and sends no file', st not in (0, 200), st)
    for what in ('ews_shift_versions', 'ews_team_members', 'ews_employee_relationships'):
        php("update_option('ews_e2e_od',['fail'=>'%s'],false);" % what)
        p = page(mgr, **{**RUN, 'od_team': 'Od One'})
        check('a read made before the run fails (%s): the same' % what, 'could not be read' in p and not rows(p), re.findall(r'<p class="wfo-od-(?:note|empty)".*?</p>', p))
    php("delete_option('ews_e2e_od');")

    # ---------------------------------------------------------------- holidays, many people
    php("foreach(['%s','%s'] as $d)$wpdb->insert($p.'ews_company_calendar',['event_date'=>$d,'title'=>'Holiday','active'=>1]);echo $wpdb->last_error;" % (day(8, 1), day(8, 2)))
    r = rows(page(adm, **RUN))
    check('two holidays in the last week: one day asked; coming on a holiday pays a day owed; staying home owes one', r['Od Short'][0] == 0 and r['Od Under'][0] == 1 and r['Od Short'][2] == '15 of 15', [r[k][:3] for k in ('Od Short', 'Od Under')])
    php("$wpdb->query(\"DELETE FROM {$p}ews_company_calendar\");$v=[];for($i=0;$i<55;$i++)$v[]=\"('Od Many $i','odmany$i','odmany$i@od.example.com',1,1,'2020-01-01')\";$wpdb->query(\"INSERT INTO {$p}ews_employees (name,domain_name,email,active,attendance_enabled,hire_date) VALUES \".implode(',',$v));")
    p, p2 = page(adm, **RUN), page(adm, **{**RUN, 'od_page': 2})
    check('50 people a page, the rest on the next', len(rows(p)) == 50 and 'od_page=2' in p and len(rows(p2)) >= 14 and not set(rows(p)) & set(rows(p2)), [len(rows(p)), len(rows(p2))])
    php("$wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'odmany%'\");")

    # ---------------------------------------------------------------- off again
    feature(False)
    p = page(adm)
    check('off again: the tab and the permissions are gone, what was given is kept', not tab(p) and 'wfo-od' not in p and not rows(page(lead, **RUN)) and grants() == {str(ids['lead']): 'all'} and caps('ews_manager') == ['ews_office_days_team'])
    feature(True)
    check('on again: as before', set(rows(page(mgr, **RUN))) == team)


try:
    main()
finally:
    restore()
print('%d/%d' % (sum(results), len(results)))
sys.exit(0 if results and all(results) else 1)
