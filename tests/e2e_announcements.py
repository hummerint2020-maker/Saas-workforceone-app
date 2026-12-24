"""Company announcements (3.31.205, docs/tasks/announcements.md; mockups docs/mockups/announcements/), HTTP on a real site.

Pins: off by default (no tables, no menu item, no permission rows, the actions refuse); turning it on makes the tables and the
roles' default ticks once (an untick stays, also when Roles is saved while it is off); its permissions never open wp-admin; a
person given one by name; who a writer may choose (a team writer only the people under them, also when an outsider is posted);
draft, check, send, a second press; read by opening, confirm of the text on the page only; "ask again" keeps the first round;
withdraw, end; a planned one, late, or its writer without the permission; new employees, an account linked later; one reminder,
held back by a leave; "Remind them" once in 20 hours; a stop in the middle of sending; files and who may open them; the export;
WhatsApp for important ones only; query counts.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_announcements.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes announcements and notifications.
"""
import datetime, html, json, os, re, subprocess, sys, urllib.error, urllib.parse, urllib.request, uuid

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import B, HERE, S, WP, Session, check, php, q, results, wp, break_writes  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
SAVED = os.path.join(S, 'announcements_saved.ser')
TABLES = ['ews_announcements', 'ews_announcement_versions', 'ews_announcement_people', 'ews_announcement_reads', 'ews_announcement_files']
php("""file_put_contents(getenv('S').'/announcements_saved.ser',serialize($wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%' AND option_name NOT LIKE '%transient%'",ARRAY_A)));
    foreach(['ews_feature_announcements','ews_announcements_made','ews_announce_grants'] as $o)delete_option($o);
    foreach(""" + repr(TABLES).replace("'", '"') + """ as $t)$wpdb->query("DROP TABLE IF EXISTS {$p}$t");
    $m=get_option('ews_role_permissions'); if(is_array($m)){foreach($m as $r=>$c)unset($m[$r]['ews_announce_all'],$m[$r]['ews_announce_team']);update_option('ews_role_permissions',$m,false);}
    foreach(wp_roles()->role_objects as $r){$r->remove_cap('ews_announce_all');$r->remove_cap('ews_announce_team');}""")


def restore():
    php("""foreach(""" + repr(TABLES).replace("'", '"') + """ as $t)$wpdb->query("DROP TABLE IF EXISTS {$p}$t");
        wp_clear_scheduled_hook('ews_announce_tick');wp_unschedule_hook('ews_announce_send');
        foreach(['ews_feature_announcements','ews_announcements_made','ews_announce_grants','ews_frontend_navigation','ews_role_permissions'] as $o)delete_option($o);   // put back below when they were there
        foreach(unserialize(file_get_contents(getenv('S').'/announcements_saved.ser')) as $o)$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s) ON DUPLICATE KEY UPDATE option_value=VALUES(option_value),autoload=VALUES(autoload)",$o['option_name'],$o['option_value'],$o['autoload']));
        foreach(wp_roles()->role_objects as $r){$r->remove_cap('ews_announce_all');$r->remove_cap('ews_announce_team');}
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'an%' AND email LIKE '%@an.example.com'");
        $wpdb->query("DELETE FROM {$p}ews_departments WHERE name LIKE 'An %'");
        $wpdb->query("DELETE FROM {$p}ews_leave_requests WHERE reason='an-e2e'"); wp_cache_flush();""")


def main():
    ids = json.loads(php("""
        $eid=(int)json_decode(file_get_contents(getenv('S').'/ids.json'))->eid;
        foreach(['ews_notifications','ews_audit_log'] as $t)$wpdb->query("DELETE FROM {$p}$t");
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE email LIKE '%@an.example.com'"); $wpdb->query("DELETE FROM {$p}ews_leave_requests WHERE reason='an-e2e'");
        $wpdb->query("DELETE FROM {$p}ews_departments WHERE name LIKE 'An %'");
        foreach(['An Sales','An Design'] as $n){$wpdb->insert($p.'ews_departments',['name'=>$n,'code'=>'AN'.substr(md5($n),0,6)]);$d[]=(int)$wpdb->insert_id;}
        $mk=function($login,$role,$dept,$name)use($wpdb,$p){$u=username_exists($login)?:wp_create_user($login,$login.'pass',$login.'@an.example.com');$o=new WP_User($u);foreach((array)$o->caps as $c=>$v)$o->remove_cap($c);$o->set_role($role);
            $wpdb->insert($p.'ews_employees',['name'=>$name,'domain_name'=>$login,'email'=>$login.'@an.example.com','wp_user_id'=>$u,'active'=>1,'attendance_enabled'=>1,'department_id'=>$dept]);return [(int)$wpdb->insert_id,(int)$u];};
        $o=['e1'=>[$eid,(int)$wpdb->get_var("SELECT wp_user_id FROM {$p}ews_employees WHERE id=$eid")],'hr'=>$mk('anhr','subscriber',$d[1],'An Hr'),'mgr'=>$mk('anmgr','ews_manager',$d[0],'An Manager'),'rep'=>$mk('anrep','ews_employee',$d[0],'An Report'),'sub'=>$mk('ansub','ews_employee',$d[1],'An Under'),'out'=>$mk('anout','ews_employee',$d[1],'An Outsider')];
        $wpdb->insert($p.'ews_employees',['name'=>'An Noaccount','domain_name'=>'annone','email'=>'annone@an.example.com','active'=>1,'attendance_enabled'=>1,'department_id'=>$d[0]]);$o['none']=[(int)$wpdb->insert_id,0];
        echo wp_json_encode($o+['d'=>$d]);""").splitlines()[-1])
    D1, D2 = ids['d']
    # The organization chart: report under the manager, "under" below the report (indirect).
    wp('eval', """global $wpdb;$p=$wpdb->prefix;$s=function($e,$m)use($wpdb,$p){$wpdb->query("DELETE FROM {$p}ews_employee_relationships WHERE employee_id=$e");$wpdb->insert($p.'ews_employee_relationships',['employee_id'=>$e,'related_employee_id'=>$m,'relationship_type'=>'SUPERVISOR','active'=>1]);};
        $s(%d,%d);$s(%d,%d);""" % (ids['rep'][0], ids['mgr'][0], ids['sub'][0], ids['rep'][0]))
    adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
    hr, mgr, rep, sub, out = (Session(u, u + 'pass') for u in ('anhr', 'anmgr', 'anrep', 'ansub', 'anout'))
    today = php("echo current_time('Y-m-d');")
    day = lambda n: (datetime.date.fromisoformat(today) + datetime.timedelta(days=n)).isoformat()
    F = '/wp-admin/admin.php?page=ews31-features'

    def feature(on):
        page = adm.req(F)[1]
        n = re.search(r'name="action" value="ews31_features_save".*?name="_wpnonce" value="([^"]+)"|name="_wpnonce" value="([^"]+)"[^>]*>.{0,400}?value="ews31_features_save"', page, re.S)
        n = n.group(1) or n.group(2)
        return adm.req('/wp-admin/admin-post.php', {'action': 'ews31_features_save', '_wpnonce': n, 'section': 'announcements', 'announcements_present': '1', **({'announcements_enabled': '1'} if on else {})})

    def page(who, **a):
        return who.req('/app/?' + urllib.parse.urlencode({'ews_view': 'announcements', **a}))[1]

    def listed(who, **a):
        """The page without the header (the bell names earlier notifications)."""
        p = page(who, **a)
        return p[p.index('class="wfo-an'):]

    def form(p, action):
        for f in re.findall(r'<form.*?</form>', p, re.S):
            if 'value="%s"' % action in f:
                return f
        return ''

    def hidden(f):
        return {html.unescape(k): html.unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*name="([^"]+)" value="([^"]*)"', f)}

    def go(who, data, files=None):
        """POST to admin-post; @return the redirect's query values."""
        if files:
            b = uuid.uuid4().hex
            body = b''
            for k, v in data.items():
                for x in (v if isinstance(v, list) else [v]):
                    body += ('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n' % (b, k, x)).encode()
            for k, (name, blob) in files.items():
                body += ('--%s\r\nContent-Disposition: form-data; name="%s"; filename="%s"\r\nContent-Type: application/octet-stream\r\n\r\n' % (b, k, name)).encode() + blob + b'\r\n'
            r = urllib.request.Request(B + '/wp-admin/admin-post.php', data=body + ('--%s--\r\n' % b).encode(), headers={'Content-Type': 'multipart/form-data; boundary=' + b})
            try:
                res = who.op.open(r)
                st, h = res.status, res.headers
            except urllib.error.HTTPError as e:
                st, h = e.code, e.headers
            loc = h.get('Location', '')
        else:
            st, _, h = who.req('/wp-admin/admin-post.php', data)
            loc = h.get('Location', '')
        u = urllib.parse.parse_qs(urllib.parse.urlparse(loc).query)
        return {k: v[0] for k, v in u.items()} | {'_st': st, '_view': u.get('ews_view', [''])[0]}

    def draft(who, files=None, **d):
        h = hidden(form(page(who, ann_act='new'), 'ews_announce_save'))
        return go(who, {**h, 'title': 'T', 'body': 'Some text', 'mode': 'everyone', 'send_when': 'now', 'go': 'next', **d}, files)

    def send(who, r):
        p = page(who, ann=r['ann'], ann_act='check')
        return go(who, hidden(form(p, 'ews_announce_send'))), p

    def write(who, **d):
        r = draft(who, **d)
        assert 'ann' in r and r.get('ann_act') == 'check', r
        s, _ = send(who, r)
        assert s.get('ann_done') == 'sent', s
        return int(r['ann'])

    people = lambda i, w='1=1': [int(x['employee_id']) for x in q("SELECT employee_id FROM {p}ews_announcement_people WHERE announcement_id=%d AND %s ORDER BY employee_id" % (i, w))]
    notes = lambda uid: q("SELECT title,message,link FROM {p}ews_notifications WHERE user_id=%d AND entity='announcement' ORDER BY id" % uid)
    tick = lambda: php("do_action('ews_announce_tick');")
    drain = lambda: php("do_action('ews_announce_send');")
    one = lambda i: q("SELECT * FROM {p}ews_announcements WHERE id=%d" % i)[0]

    # ---------------------------------------------------------------- off
    check('off: no tables', not q("SHOW TABLES LIKE '{p}ews_announcement%'"))
    home = emp.req('/app/')[1]
    check('off: no menu item, no style, no card', 'ews_view=announcements' not in home and 'app-announcements' not in home and 'wfo-an' not in home)
    check('off: the page opens the Dashboard', 'class="wfo-an' not in page(adm) and 'wfo-home' in page(emp))
    roles = '/wp-admin/admin.php?page=ews31-roles'
    check('off: the Roles page is as before', 'ews_announce' not in adm.req(roles)[1] and 'announce_grants' not in adm.req(roles)[1])
    check('off: not on App menu or Notifications', 'nav[announcements]' not in adm.req('/wp-admin/admin.php?page=ews31-navigation')[1] and 'policy[announcement]' not in adm.req('/wp-admin/admin.php?page=ews31-notifications')[1])
    bad = []
    for a in ('save', 'send', 'edit', 'withdraw', 'times', 'pause', 'resume', 'remind', 'confirm', 'export', 'file', 'pick'):
        st, b, h = adm.req('/wp-admin/admin-post.php?action=ews_announce_' + a)
        if st == 200:
            bad.append(a)
    check('off: no action answers', not bad, bad)

    # ---------------------------------------------------------------- on, permissions
    r = feature(True)
    check('on: saved', r[0] in (200, 302) and php("echo get_option('ews_feature_announcements');") == '1', r)
    check('on: five tables', len(q("SHOW TABLES LIKE '{p}ews_announcement%'")) == 5)
    caps = lambda role: json.loads(php("echo wp_json_encode(array_keys(array_filter((array)get_role('%s')->capabilities)));" % role))
    check('on: administrators all three, managers their team, others nothing', {'ews_announce_all', 'ews_announce_team', 'ews_announce_manage'} <= set(caps('ews_administrator')) and 'ews_announce_team' in caps('ews_manager') and 'ews_announce_all' not in caps('ews_manager') and 'ews_announce_manage' not in caps('ews_manager') and not [c for c in caps('ews_employee') if 'announce' in c])
    check('on: WordPress administrators are not given the caps (they may already)', not [c for c in caps('administrator') if 'announce' in c])
    rp = adm.req(roles)[1]
    check('the Roles page has them, first', re.search(r'<tbody>\s*<tr><td><strong>Announcements: to their own team', rp) is not None and 'Announcements: to anyone' in rp and 'ews_announce_manage' in rp)

    def save_roles(p, drop=(), extra=None):
        f = form(p, 'ews31_roles_save')
        d = hidden(f)
        for n in re.findall(r'type="checkbox" name="([^"]+)" value="1"\s+checked', f):
            if n not in drop:
                d[n] = '1'
        for n, body in re.findall(r'<select name="(announce_grants\[\d+\])".*?>(.*?)</select>', f, re.S):
            d[n] = re.search(r'value="([^"]+)"\s+selected', body).group(1)
        d['announce_add_level'] = 'all'
        d.update(extra or {})
        return adm.req('/wp-admin/admin-post.php', d)
    save_roles(rp, drop=['roles[ews_manager][ews_announce_team]'])
    check('an untick is saved', 'ews_announce_team' not in caps('ews_manager'))
    feature(False)
    p0 = adm.req(roles)[1]
    check('off again: the rows are gone', 'ews_announce_' not in p0)
    save_roles(p0)
    feature(True)
    check('...saving Roles while off and turning it on again keep the untick, and the administrators\' ticks', 'ews_announce_team' not in caps('ews_manager') and 'ews_announce_all' in caps('ews_administrator'))
    check('no permission: neither tabs nor the button, and the form opens the list', 'an-tabs' not in page(mgr) and 'ann_act=new' not in page(mgr) and 'data-an-form' not in page(mgr, ann_act='new'))
    f0 = {'roles[ews_manager][ews_announce_team]': '1'}
    save_roles(adm.req(roles)[1], extra={**f0, 'announce_add': 'An Hr · #%d' % ids['hr'][0], 'announce_add_level': 'all'})
    check('the tick is back; one person is given "to anyone" by name', 'ews_announce_team' in caps('ews_manager') and json.loads(php("echo wp_json_encode(get_option('ews_announce_grants'));")) == {str(ids['hr'][0]): 'all'})
    check('...and it is in the audit log by name', 'An Hr' in ''.join(x['details'] for x in q("SELECT details FROM {p}ews_audit_log WHERE action='announce_grant_update'")))
    save_roles(adm.req(roles)[1], extra={'announce_add': 'Somebody'})
    check('a name not from the list changes nothing', json.loads(php("echo wp_json_encode(get_option('ews_announce_grants'));")) == {str(ids['hr'][0]): 'all'})
    w = hr.req('/wp-admin/admin.php?page=ews31')
    check('the grant does not open wp-admin', w[0] in (302, 403, 404) or 'not allowed' in w[1].lower(), w[0])
    check('...nor the managers\' Dashboard', 'is-employee' in hr.req('/app/')[1])
    check('it opens the tabs and the form', 'an-tabs' in page(hr) and 'data-an-form' in page(hr, ann_act='new'))

    # ---------------------------------------------------------------- writing: scope
    f = page(mgr, ann_act='new')
    check('a team writer: only their people are counted', '>2 people<' in f and 'All your team' in f, re.findall(r'an-when-every">([^<]*)', f))
    pick = json.loads(mgr.req(re.search(r'data-pick="([^"]+)"', f).group(1).replace('&#038;', '&').replace('&amp;', '&').replace(B, ''))[1])['data']
    check('...and only they can be searched, the indirect one too', sorted(x[0] for x in pick) == sorted([ids['rep'][0], ids['sub'][0]]), pick)
    a1 = write(mgr, title='Team note', body='Same room, one hour later.', mode='choose', **{'people[]': [ids['out'][0], ids['sub'][0]], 'departments[]': [D1, D2]})
    check('an outsider posted by hand is dropped', people(a1) == sorted([ids['rep'][0], ids['sub'][0]]), people(a1))
    r = draft(mgr, mode='choose', **{'people[]': [ids['out'][0]]})
    s, p = send(mgr, r)
    check('only an outsider: nobody, not sent', s.get('ann_error') == 'nobody' or 'disabled' in form(p, 'ews_announce_send'), s)
    check('it is in their list, with a notification each', 'Team note' in listed(rep) and 'Team note' in listed(sub) and 'Team note' not in listed(out) and len(notes(ids['rep'][1])) == 1 and len(notes(ids['sub'][1])) == 1 and not notes(ids['out'][1]))
    check('...which opens it', 'ann=%d' % a1 in notes(ids['rep'][1])[0]['link'])
    check('someone it was not sent to cannot open it, and is told nothing about it', 'Same room' not in page(out, ann=a1) and 'not available' in page(out, ann=a1) and not q("SELECT id FROM {p}ews_announcement_reads WHERE announcement_id=%d" % a1))

    # The writer's own picture beside their name, or their initials.
    php("$wpdb->update($p.'ews_employees',['profile_image_type'=>'photo','profile_image_url'=>'https://example.com/an-mgr.jpg'],['id'=>%d]);" % ids['mgr'][0])
    by = lambda p: re.search(r'<div class="an-by">.*?</div>', p, re.S).group(0)
    check('the writer\'s profile picture is shown', 'https://example.com/an-mgr.jpg' in by(page(rep, ann=a1)))
    php("$wpdb->update($p.'ews_employees',['profile_image_type'=>'initials'],['id'=>%d]);" % ids['mgr'][0])
    check('...or their initials when they have none', '<img' not in by(page(rep, ann=a1)) and '>AM<' in by(page(rep, ann=a1)))

    # ---------------------------------------------------------------- draft, check, send
    r = draft(hr, title='', body='Kept text')
    p = page(hr, ann=r['ann'], ann_act='new', ann_error='title')
    check('something missing: said, and nothing typed is lost', r.get('ann_error') == 'title' and 'Kept text' in p and 'Write a title' in p, r)
    check('a draft is its writer\'s alone', 'Kept text' not in page(adm, ann=r['ann'], ann_act='new') and 'Kept text' not in page(adm, ann=r['ann']))
    s = go(hr, hidden(form(p, 'ews_announce_discard')))
    check('a draft can be deleted', s.get('ann_done') == 'deleted' and not q("SELECT id FROM {p}ews_announcements WHERE id=%d" % int(r['ann'])), s)
    r = draft(hr, title='New policy <b>x</b>', body='First line\n\nhttps://example.com/a & b', important='1', confirm_by=day(3), show_until=day(30), new_too='1')
    p = page(hr, ann=r['ann'], ann_act='check')
    n = int(re.search(r'Send to ([\d,]+) p', p).group(1).replace(',', ''))
    actives = int(php('echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_employees WHERE active=1 AND wp_user_id>0 AND id<>%d");' % ids['hr'][0]))
    check('check: everyone but the writer', n == actives, (n, actives))
    check('...who has no account is named', 'An Noaccount' in p)
    check('...and nothing is sent yet', not notes(ids['e1'][1]))
    check('preview: as a reader sees it', '&lt;b&gt;x' in page(hr, ann=r['ann'], ann_act='preview') and 'It has not been sent' in page(hr, ann=r['ann'], ann_act='preview'))
    h = hidden(form(p, 'ews_announce_send'))
    s1, s2 = go(hr, h), go(hr, h)
    a2 = int(r['ann'])
    drain()
    check('sent, and a second press sends nothing more', s1.get('ann_done') == 'sent' and 'ann_done' not in s2 and len(notes(ids['e1'][1])) == 1 and len(people(a2, "state='in'")) == actives, (s1, s2))
    check('the writer does not get their own', ids['hr'][0] not in people(a2) and not notes(ids['hr'][1]))
    check('the text is plain: no HTML from it, links work', '&lt;b&gt;x' in page(emp, ann=a2) and '<a href="https://example.com/a"' in page(emp, ann=a2))
    a3 = write(hr, title='Twice', body='x', mode='choose', **{'departments[]': [D1], 'people[]': [ids['rep'][0], ids['out'][0]]})
    both = draft(hr, title='Both', body='x', mode='choose', **{'departments[]': [D1], 'people[]': [ids['rep'][0]]})
    apart = draft(hr, title='Apart', body='x', mode='choose', **{'departments[]': [D1], 'people[]': [ids['out'][0]]})
    check('a named person inside the chosen department: the check says all of it gets it; from another one, nothing', 'Everyone in An Sales gets it' in page(hr, ann=both['ann'], ann_act='check') and 'Everyone in' not in page(hr, ann=apart['ann'], ann_act='check'))
    check('in a department and by name: once', people(a3, "state='in'") == sorted([ids['mgr'][0], ids['rep'][0], ids['out'][0]]), people(a3))

    # ---------------------------------------------------------------- reading
    out.req('/app/?ews_view=announcements')
    check('the list alone reads nothing', not q("SELECT id FROM {p}ews_announcement_reads WHERE employee_id=%d" % ids['out'][0]))
    check('the important one is on the Dashboard', 'data-home-announcement' in out.req('/app/')[1])
    p = page(out, ann=a2)
    c = hidden(form(p, 'ews_announce_confirm'))
    rd = q("SELECT * FROM {p}ews_announcement_reads WHERE announcement_id=%d AND employee_id=%d" % (a2, ids['out'][0]))
    check('opening it: opened, not confirmed', len(rd) == 1 and rd[0]['confirmed_at'] is None)
    s = go(out, c)
    check('confirmed; it leaves the Dashboard', s.get('ann_done') == 'confirmed' and 'data-home-announcement' not in out.req('/app/')[1] and 'You confirmed it' in page(out, ann=a2), s)
    page(out, ann=a3)
    check('its notification is read too, though it was opened from the list', q("SELECT is_read FROM {p}ews_notifications WHERE user_id=%d AND entity_id=%d" % (ids['out'][1], a3))[0]['is_read'] == '1')
    check('an ordinary one is read by opening', 'ews_announce_confirm' not in page(out, ann=a3) and len(q("SELECT id FROM {p}ews_announcement_reads WHERE announcement_id=%d AND employee_id=%d" % (a3, ids['out'][0]))) == 1)
    p = page(hr, ann=a2, ann_act='reads')
    check('who has read it: 1 of all', '<b>1</b>' in p and ('of %d confirmed' % actives) in p.replace(',', ''), re.findall(r'an-big">.*?</div>', p))

    # ---------------------------------------------------------------- change, ask again
    old = hidden(form(page(rep, ann=a2), 'ews_announce_confirm'))
    e = hidden(form(page(hr, ann=a2, ann_act='edit'), 'ews_announce_edit'))
    base = {**e, 'title': 'New policy', 'body': 'Three days', 'confirm_by': day(3), 'show_until': day(30)}
    before = len(notes(ids['out'][1]))
    s = go(hr, base)
    a = one(a2)
    check('a typing mistake: a new text, nobody asked', s.get('ann_done') == 'edited' and a['version'] == '2' and a['round'] == '1' and len(notes(ids['out'][1])) == before and 'You confirmed it' in page(out, ann=a2), s)
    s = go(rep, old)
    check('confirming the text of before the change is refused', s.get('ann_error') == 'text_changed' and not q("SELECT id FROM {p}ews_announcement_reads WHERE announcement_id=%d AND employee_id=%d AND confirmed_at IS NOT NULL" % (a2, ids['rep'][0])), s)
    s = go(hr, {**base, 'body': 'Lost'})
    check('a page of before the change saves nothing', s.get('ann_error') == 'changed' and q("SELECT body FROM {p}ews_announcements WHERE id=%d" % a2)[0]['body'] == 'Three days', s)
    e = hidden(form(page(hr, ann=a2, ann_act='edit'), 'ews_announce_edit'))
    s = go(hr, {**base, **e, 'body': 'Typed and refused', 'confirm_by': day(40)})
    check('a refused change comes back with what was typed', s.get('ann_error') == 'until_before_confirm' and 'Typed and refused' in page(hr, ann=a2, ann_act='edit', ann_error='until_before_confirm') and 'Typed and refused' not in page(hr, ann=a2, ann_act='edit'), s)
    s = go(hr, {**base, **e, 'body': 'Four days', 'again': '1'})
    drain()
    check('ask again: everyone, a new round; the first confirmation stays', s.get('ann_done') == 'asked' and one(a2)['round'] == '2' and len(notes(ids['out'][1])) == before + 1 and 'confirm again' in notes(ids['out'][1])[-1]['title'] and 'data-home-announcement' in out.req('/app/')[1]
          and len(q("SELECT id FROM {p}ews_announcement_reads WHERE announcement_id=%d AND employee_id=%d AND round=1 AND confirmed_at IS NOT NULL" % (a2, ids['out'][0]))) == 1, s)
    check('others may not change it: "to anyone" sees and withdraws, a team writer nothing', 'ews_announce_edit' not in page(adm, ann=a2, ann_act='edit') and 'ews_announce_withdraw' in page(adm, ann=a2, ann_act='reads') and 'an-stats' not in page(mgr, ann=a2, ann_act='reads'))
    s = go(mgr, {'action': 'ews_announce_withdraw', 'ann': a2, '_wpnonce': hidden(form(page(hr, ann=a2, ann_act='reads'), 'ews_announce_withdraw'))['_wpnonce']})
    check('...also by a posted form', one(a2)['status'] == 'sent')

    # ---------------------------------------------------------------- remind
    s = go(hr, hidden(form(page(hr, ann=a2, ann_act='reads'), 'ews_announce_remind')))
    check('Remind them: not within an hour of asking', s.get('ann_error') == 'just_sent', s)
    php("""$wpdb->query("UPDATE {$p}ews_announcements SET round_at=DATE_SUB(round_at,INTERVAL 2 HOUR) WHERE id=%d");""" % a2)
    p = page(hr, ann=a2, ann_act='reads')
    check('...people without an account are counted apart', re.search(r'Not confirmed <i>(\d+)</i>', p).group(1) == re.sub(r'\D', '', re.search(r'of ([\d,]+) confirmed', p).group(1)) and 'no app account' in p, re.findall(r'Not confirmed <i>\d+|of [\d,]+ confirmed', p))
    php("""$wpdb->insert($p.'ews_leave_requests',['employee_id'=>%d,'start_date'=>'%s','end_date'=>'%s','status'=>'Approved','reason'=>'an-e2e']);""" % (ids['rep'][0], day(-1), day(2)))
    n0, n1 = len(notes(ids['sub'][1])), len(notes(ids['rep'][1]))
    s = go(hr, hidden(form(p, 'ews_announce_remind')))
    drain()
    check('Remind them: who has not, the one on leave later', s.get('ann_done') == 'reminded' and s.get('l') == '1' and len(notes(ids['sub'][1])) == n0 + 1 and len(notes(ids['rep'][1])) == n1 and people(a2, "todo='remind' AND todo_at>'%s 23:59:59'" % today) == [ids['rep'][0]], s)
    s = go(hr, hidden(form(p, 'ews_announce_remind')))
    check('...once in 20 hours', s.get('ann_error') == 'reminded', s)
    php("""$wpdb->query("UPDATE {$p}ews_leave_requests SET end_date='%s' WHERE reason='an-e2e'");$wpdb->query("UPDATE {$p}ews_announcement_people SET todo_at='%s 00:00:01' WHERE todo='remind'");""" % (day(-1), today))
    drain()
    check('back from leave: reminded', len(notes(ids['rep'][1])) == n1 + 1 and not people(a2, "todo<>''"))
    # The day before: due whatever the time now is, with the date today and the round 3 days old.
    php("""$wpdb->query("UPDATE {$p}ews_announcements SET confirm_by='%s',round_at='%s 10:00:00',reminded_at=NULL,auto_round=0 WHERE id=%d");$wpdb->query("UPDATE {$p}ews_announcement_people SET notified_at='%s 10:00:00' WHERE announcement_id=%d");""" % (today, day(-3), a2, day(-3), a2))
    go(rep, hidden(form(page(rep, ann=a2), 'ews_announce_confirm')))
    n0, n1 = len(notes(ids['sub'][1])), len(notes(ids['rep'][1]))
    tick(); tick()
    check('the day before: once, and not to someone who confirmed', len(notes(ids['sub'][1])) == n0 + 1 and 'Please read and confirm' in notes(ids['sub'][1])[-1]['title'] and len(notes(ids['rep'][1])) == n1)

    # ---------------------------------------------------------------- new employees, an account later
    php("""$wpdb->update($p.'ews_employees',['wp_user_id'=>990001],['id'=>%d]);$wpdb->insert($p.'ews_employees',['name'=>'An Newcomer','domain_name'=>'annew','email'=>'annew@an.example.com','wp_user_id'=>990002,'active'=>1,'attendance_enabled'=>1,'department_id'=>%d]);""" % (ids['none'][0], D2))
    tick()
    new = int(php("echo $wpdb->get_var(\"SELECT id FROM {$p}ews_employees WHERE domain_name='annew'\");"))
    check('a new employee, and one with an account now, get the one that takes new employees', {new, ids['none'][0]} <= set(people(a2, "state='in'")) and len(notes(990002)) == 1 and len(notes(990001)) == 1 and new not in people(a3), (people(a2), notes(990002)))
    tick()
    check('...once', len(notes(990002)) == 1)

    # ---------------------------------------------------------------- planned
    r = draft(hr, title='Planned one', body='x', send_when='later', send_at=day(1) + 'T09:00', mode='choose', **{'people[]': [ids['rep'][0]]})
    s, p = send(hr, r)
    a4 = int(r['ann'])
    check('planned: nobody has it yet', s.get('ann_done') == 'planned' and one(a4)['status'] == 'planned' and not people(a4) and 'Planned one' not in listed(rep), s)
    tick()
    check('...not before its time', one(a4)['status'] == 'planned')
    php("""$wpdb->query("UPDATE {$p}ews_announcements SET send_at='%s' WHERE id=%d");""" % (php("echo current_time('mysql');"), a4))
    tick(); tick()
    check('...sent at its time, once', one(a4)['status'] == 'sent' and 'Planned one' in listed(rep) and len([x for x in notes(ids['rep'][1]) if x['title'] == 'Planned one']) == 1)

    def planned(who, title, **d):
        r = draft(who, title=title, body='x', send_when='later', send_at=day(1) + 'T09:00', **d)
        s, _ = send(who, r)
        assert s.get('ann_done') == 'planned', s
        return int(r['ann'])
    a5, a6 = planned(hr, 'Late one'), planned(hr, 'No permission')
    a7 = planned(mgr, 'Team later')
    php("""$n=strtotime(current_time('mysql').' UTC');$wpdb->query("UPDATE {$p}ews_announcements SET send_at='".gmdate('Y-m-d H:i:s',$n-90001)."' WHERE id=%d");$wpdb->query("UPDATE {$p}ews_announcements SET send_at='".gmdate('Y-m-d H:i:s',$n-60)."' WHERE id IN (%d,%d)");update_option('ews_announce_grants',[%d=>'team'],true);""" % (a5, a6, a7, ids['hr'][0]))
    tick()
    check('over a day late: not sent, its writer told', one(a5)['stop_reason'] == 'late' and any('Not sent: Late one' == x['title'] for x in notes(ids['hr'][1])))
    check('written for anyone, now only their team: not sent, never made smaller', one(a6)['status'] == 'stopped' and one(a6)['stop_reason'] == 'permission' and not people(a6))
    check('the team one went to the team', one(a7)['status'] == 'sent' and people(a7) == sorted([ids['rep'][0], ids['sub'][0]]))
    php("update_option('ews_announce_grants',[%d=>'all'],true);" % ids['hr'][0])
    a8 = planned(hr, 'Stopped by another')
    s = go(adm, hidden(form(page(adm, ann=a8, ann_act='reads'), 'ews_announce_withdraw')))
    check('someone else with "to anyone" stops a planned one; its writer is told', one(a8)['status'] == 'stopped' and any('Not sent: Stopped by another' == x['title'] for x in notes(ids['hr'][1])), s)
    r = draft(hr, title='Withdrawn by another', body='x')
    send(hr, r)
    a8w = int(r['ann'])
    go(adm, hidden(form(page(adm, ann=a8w, ann_act='reads'), 'ews_announce_withdraw')))
    told = [x for x in notes(ids['hr'][1]) if x['title'] == 'Withdrawn: Withdrawn by another']
    check('someone else withdraws a sent one; its writer is told once', one(a8w)['status'] == 'withdrawn' and len(told) == 1, told)
    check('the second tab is "Sent" for who sees everyone\'s, "Sent by you" for a team writer', 'Sent by you' not in page(adm, ann_tab='sent') and 'Sent by you' in page(mgr, ann_tab='sent'))
    b1 = planned(hr, 'Sent meanwhile')
    stop = hidden(form(page(hr, ann=b1, ann_act='reads'), 'ews_announce_withdraw'))
    php("$wpdb->query(\"UPDATE {$p}ews_announcements SET send_at='\".current_time('mysql').\"' WHERE id=%d\");" % b1)
    tick()
    s = go(hr, stop)
    check('"Stop" pressed just after it was sent does not withdraw it', one(b1)['status'] == 'sent' and s.get('ann_error') == 'changed', s)
    b2 = planned(hr, 'Its last day passed')
    php("$wpdb->query(\"UPDATE {$p}ews_announcements SET send_at='\".gmdate('Y-m-d H:i:s',strtotime(current_time('mysql').' UTC')-60).\"',show_until='%s' WHERE id=%d\");" % (day(-1), b2))
    tick()
    check('its own last day passed first: not sent, its writer told', one(b2)['stop_reason'] == 'late' and not people(b2))
    b3 = planned(hr, 'New account')
    u2 = php("$u=username_exists('anhr2')?:wp_create_user('anhr2','anhr2pass','anhr2@an.example.com');$wpdb->update($p.'ews_employees',['wp_user_id'=>$u],['id'=>%d]);$wpdb->query(\"UPDATE {$p}ews_announcements SET send_at='\".current_time('mysql').\"' WHERE id=%d\");echo $u;" % (ids['hr'][0], b3))
    tick()
    check('its writer has a new account: still theirs, and sent', one(b3)['status'] == 'sent' and 'New account' in listed(Session('anhr2', 'anhr2pass'), ann_tab='sent') and u2)
    php("$wpdb->update($p.'ews_employees',['wp_user_id'=>%d],['id'=>%d]);" % (ids['hr'][1], ids['hr'][0]))
    a9 = planned(mgr, 'Manager leaves')
    php("""$wpdb->update($p.'ews_employees',['active'=>0],['id'=>%d]);$wpdb->query("UPDATE {$p}ews_announcements SET send_at='".current_time('mysql')."' WHERE id=%d");""" % (ids['mgr'][0], a9))
    tick()
    check('its writer left: not sent', one(a9)['status'] == 'stopped' and one(a9)['stop_reason'] == 'left')
    php("$wpdb->update($p.'ews_employees',['active'=>1],['id'=>%d]);" % ids['mgr'][0])

    # ---------------------------------------------------------------- a stop in the middle of sending
    php("""for($i=0;$i<130;$i++)$wpdb->insert($p.'ews_employees',['name'=>'An Crowd '.$i,'domain_name'=>'ancrowd'.$i,'email'=>'ancrowd'.$i.'@an.example.com','wp_user_id'=>991000+$i,'active'=>1,'attendance_enabled'=>1,'department_id'=>%d]);""" % D2)
    a10 = write(hr, title='Crowd', body='x', mode='choose', **{'departments[]': [D2]})
    first = len(q("SELECT id FROM {p}ews_notifications WHERE title='Crowd'"))
    check('the first 50 go with the send itself', first == 50, first)
    k = subprocess.run(WP + ['eval', """$n=0;add_filter('query',function($q)use(&$n){if(strpos($q,'INSERT INTO')===0 && strpos($q,'ews_notifications')!==false && ++$n===20)posix_kill(getmypid(),9);return $q;});do_action('ews_announce_send');"""], capture_output=True)
    mid = len(q("SELECT id FROM {p}ews_notifications WHERE title='Crowd'"))
    check('killed in the middle of the next 50: none of that batch is kept', k.returncode != 0 and mid == 50, (k.returncode, mid))
    before_push = php("echo count((array)_get_cron_array());")
    out_push = php("""$n=0;add_filter('query',function($q)use(&$n){return strpos($q,'INSERT INTO')===0 && strpos($q,'ews_notifications')!==false && ++$n===10?'SELECT broken FROM nowhere':$q;});$wpdb->suppress_errors(true);
        $seen=0;add_action('schedule_event',function($e)use(&$seen){if($e && $e->hook==='ews_push_deliver')$seen++;return $e;});do_action('ews_announce_send');echo 'pushes='.$seen;""")
    check('a database error in the middle: that batch is undone and none of its pushes leave', 'pushes=0' in out_push and len(q("SELECT id FROM {p}ews_notifications WHERE title='Crowd'")) == 50 and before_push, out_push)
    drain()
    c = q("SELECT user_id,COUNT(*) n FROM {p}ews_notifications WHERE title='Crowd' GROUP BY user_id")
    check('...then everyone has exactly one', len(c) == len(people(a10, "state='in'")) and all(int(x['n']) == 1 for x in c), len(c))
    p = page(hr, ann=a10, ann_act='reads')
    check('its page: the first five names, then the rest', p.count('an-row') > 100 and '<summary>' in p)

    # ---------------------------------------------------------------- files
    png = bytes.fromhex('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000d49444154789c6360000002000154a24f5d0000000049454e44ae426082')
    pdf = b'%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n'
    r = draft(hr, files={'ann_photo': ('x.png', b'<svg onload=alert(1)>')}, title='Bad file', mode='choose', **{'people[]': [ids['rep'][0]]})
    check('a photo that is not one is refused, the text kept', r.get('ann_error') == 'photo_kind' and 'Bad file' in page(hr, ann=r['ann'], ann_act='new'), r)
    r = draft(hr, files={'ann_photo': ('x.png', pdf)}, title='Pdf as photo', mode='choose', **{'people[]': [ids['rep'][0]]})
    check('...a PDF as the photo too', r.get('ann_error') == 'photo_kind', r)
    r = draft(hr, files={'ann_photo': ('pic.png', png), 'ann_pdf': ('pol icy.pdf', pdf)}, title='With files', body='x', important='1', mode='choose', **{'people[]': [ids['rep'][0]]})
    send(hr, r)
    a11 = int(r['ann'])
    p = page(rep, ann=a11)
    urls = [html.unescape(u).replace(B, '') for u in re.findall(r'href="([^"]+action=ews_announce_file[^"]+)"', p)]
    g = [rep.req(u) for u in urls]
    check('the reader opens the photo and the PDF, never cached, nosniff', len(g) == 2 and [x[0] for x in g] == [200, 200] and all(x[2].get('X-Content-Type-Options') == 'nosniff' and 'no-store' in x[2].get('Cache-Control', '') for x in g) and g[1][2]['Content-Type'] == 'application/pdf', [(x[0], x[2]) for x in g])
    fid = re.search(r'[?&]id=(\d+)', urls[1]).group(1)
    x = out.req(urls[1])
    check('someone else cannot (their address is refused)', x[0] in (403, 404), x[0])
    e = hidden(form(page(hr, ann=a11, ann_act='edit'), 'ews_announce_edit'))
    s = go(hr, {**e, 'title': 'With files', 'body': 'x', 'confirm_by': '', 'show_until': '', 'remove_pdf': '1'})
    check('the PDF taken off: its readers no longer open it, its earlier text keeps it', s.get('ann_done') == 'edited' and rep.req(urls[1])[0] == 404 and hr.req(urls[1])[0] in (403, 404) and len(q("SELECT id FROM {p}ews_announcement_files WHERE id=%s" % fid)) == 1, s)

    # ---------------------------------------------------------------- withdraw, end
    s = go(hr, hidden(form(page(hr, ann=a11, ann_act='reads'), 'ews_announce_withdraw')))
    check('its own writer withdrawing it gets no notification', not [x for x in notes(ids['hr'][1]) if x['title'].startswith('Withdrawn: With files')])
    check('withdrawn: out of the list, off the Dashboard, its photo closed, its notification says so', s.get('ann_done') == 'withdrawn' and 'With files' not in listed(rep) and rep.req(urls[0])[0] == 404 and 'was withdrawn' in page(rep, ann=a11), s)
    php("""$wpdb->query("UPDATE {$p}ews_announcements SET show_until='%s',new_too=0 WHERE id=%d");""" % (day(-1), a3))
    check('ended: the same, and the record stays', 'Twice' not in listed(out) and 'has ended' in page(out, ann=a3) and 'an-stats' in page(hr, ann=a3, ann_act='reads') and 'ews_announce_remind' not in page(hr, ann=a3, ann_act='reads'))

    # ---------------------------------------------------------------- managing anyone's (3.31.208, docs/tasks/announcements-manage.md)
    # A site that had it on before the permission existed.
    old = """foreach(['ews_administrator'] as $r)get_role($r)->remove_cap('ews_announce_manage');get_role('ews_manager')->remove_cap('ews_announce_team');$m=get_option('ews_role_permissions');foreach($m as $r=>$x)unset($m[$r]['ews_announce_manage']);$m['ews_manager']['ews_announce_team']=false;update_option('ews_role_permissions',$m,false);update_option('ews_announcements_made',1,true);"""
    php(old)
    emp.req('/app/')
    check('upgrade: the administrators\' role gets it, once; another untick stays', 'ews_announce_manage' in caps('ews_administrator') and 'ews_announce_manage' not in caps('ews_manager') and 'ews_announce_team' not in caps('ews_manager') and php("echo get_option('ews_announcements_made');") == '2')
    save_roles(adm.req(roles)[1], drop=['roles[ews_administrator][ews_announce_manage]'], extra=f0)
    emp.req('/app/')
    check('...and unticked by hand it stays so', 'ews_announce_manage' not in caps('ews_administrator') and 'ews_announce_team' in caps('ews_manager'))
    php(old + "update_option('ews_feature_announcements',0,true);")
    emp.req('/app/')
    check('off: the upgrade waits', 'ews_announce_manage' not in caps('ews_administrator'))
    feature(True)
    check('...until it is on', 'ews_announce_manage' in caps('ews_administrator'))
    save_roles(adm.req(roles)[1], extra={**f0, 'announce_add': 'An Outsider · #%d' % ids['out'][0], 'announce_add_level': 'manage'})
    check('given to one person by name', json.loads(php("echo wp_json_encode(get_option('ews_announce_grants'));")).get(str(ids['out'][0])) == 'manage')

    # "out" has only this permission; "hr" writes to anyone and does not have it.
    act = lambda who, a, name: hidden(form(page(who, ann=a, ann_act='reads'), 'ews_announce_' + name))
    told = lambda t: len([x for x in notes(ids['hr'][1]) if x['title'] == t])
    m1 = write(hr, title='Managed one', body='Text one', important='1', confirm_by=day(5), show_until=day(20))
    drain()
    p = page(out, ann_tab='sent')
    check('only this permission: sees everyone\'s, writes nothing', 'Managed one' in p and 'ann_act=new' not in p and 'an-tabs' in p and 'data-an-form' not in page(out, ann_act='new'))
    d1 = int(draft(hr, title='Secret draft', body='x')['ann'])
    check('...no draft', 'Secret draft' not in page(out, ann_tab='sent') and 'Secret draft' not in page(out, ann=d1, ann_act='reads'))
    r1 = page(out, ann=m1, ann_act='reads')
    check('...its page: times, pause, withdraw; no change, reminder or export', all('ews_announce_' + x in r1 for x in ('times', 'pause', 'withdraw')) and not any('ews_announce_' + x in r1 for x in ('remind', 'export')) and 'ann_act=edit' not in r1)
    def nonce(who, uid, action):
        """A right nonce for an action whose form is not offered to them."""
        k = [c for h in who.op.handlers if hasattr(h, 'cookiejar') for c in h.cookiejar if c.name.startswith('wordpress_logged_in')][0].value
        return php("$_COOKIE[LOGGED_IN_COOKIE]=urldecode('%s');wp_set_current_user(%d);echo wp_create_nonce('%s');" % (k, uid, action))

    bad = []
    for x in ('edit', 'remind', 'send', 'discard'):
        z = go(out, {'action': 'ews_announce_' + x, 'ann': m1, '_wpnonce': nonce(out, ids['out'][1], 'ews_announce_%s_%d' % (x, m1)), 'title': 'Hacked', 'body': 'Hacked', 'rev': one(m1)['rev']})
        bad += [] if z.get('ann_error') == 'gone' else [(x, z)]
    check('...posted by hand with a right nonce: refused', not bad and one(m1)['title'] == 'Managed one', bad)
    bad = []
    for x in ('times', 'pause', 'resume'):
        z = go(hr, {'action': 'ews_announce_' + x, 'ann': m1, '_wpnonce': nonce(hr, ids['hr'][1], 'ews_announce_%s_%d' % (x, m1)), 'show_until': day(2), 'rev': one(m1)['rev']})
        bad += [] if z.get('ann_error') == 'gone' else [(x, z)]
    check('"to anyone" posting them by hand, even for their own: refused', not bad and one(m1)['status'] == 'sent' and one(m1)['show_until'] == day(20), bad)
    w = page(hr, ann=m1, ann_act='reads')
    check('"to anyone" without it: withdraws as before, no times, no pause', 'ews_announce_withdraw' in w and 'ews_announce_times' not in w and 'ews_announce_pause' not in w)
    menu = lambda who: set(re.findall(r'page=(ews31[\w-]*)', who.req('/wp-admin/admin.php?page=ews31')[1]))
    check('it opens nothing more in wp-admin than their role does', menu(out) == menu(rep), (menu(out), menu(rep)))

    page(rep, ann=m1)
    go(rep, hidden(form(page(rep, ann=m1), 'ews_announce_confirm')))
    page(sub, ann=m1)
    before = q("SELECT employee_id,opened_at,confirmed_at FROM {p}ews_announcement_reads WHERE announcement_id=%d ORDER BY id" % m1)
    pz = act(out, m1, 'pause')
    pz2 = act(adm, m1, 'pause')
    s, s2 = go(out, pz), go(adm, pz2)
    check('paused; a second person pressing it is told it changed', s.get('ann_done') == 'paused' and one(m1)['status'] == 'paused' and s2.get('ann_error') == 'changed', (s, s2))
    check('...its writer is told once', told('Paused: Managed one') == 1)
    check('...out of the list and off the Dashboard; an old notification says so', 'Managed one' not in listed(sub) and 'Managed one' not in sub.req('/app/')[1].split('data-home-announcement')[-1][:600] and 'is paused for now' in page(sub, ann=m1))
    n_before = len(notes(ids['sub'][1]))
    tick()
    check('...nobody is reminded, and nothing read is lost', len(notes(ids['sub'][1])) == n_before and q("SELECT employee_id,opened_at,confirmed_at FROM {p}ews_announcement_reads WHERE announcement_id=%d ORDER BY id" % m1) == before)
    w = page(hr, ann=m1, ann_act='reads')
    check('...its writer sees it is paused, may correct it, not show it', 'can show it again' in w and 'ann_act=edit' in w and 'ews_announce_resume' not in w and 'ews_announce_remind' not in w)
    e = hidden(form(page(hr, ann=m1, ann_act='edit'), 'ews_announce_edit'))
    s = go(hr, {**e, 'title': 'Managed one', 'body': 'Corrected', 'confirm_by': day(5), 'show_until': day(20), 'again': '1'})
    tick()
    check('...corrected with "ask again": it stays paused, and nobody hears yet', s.get('ann_done') == 'asked_later' and one(m1)['status'] == 'paused' and len(notes(ids['sub'][1])) == n_before, s)
    php("""$wpdb->query("UPDATE {$p}ews_announcements SET show_until='%s',confirm_by=NULL WHERE id=%d");""" % (day(-1), m1))
    s = go(hr, {**hidden(form(page(hr, ann=m1, ann_act='edit'), 'ews_announce_edit')), 'title': 'Managed one', 'body': 'Corrected twice', 'confirm_by': '', 'show_until': day(-1)})
    check('its last day passed while paused: the writer can still correct the text', s.get('ann_done') == 'edited' and one(m1)['body'] == 'Corrected twice', s)
    s = go(out, act(out, m1, 'resume'))
    check('its last day passed meanwhile: not shown before a later one is chosen', s.get('ann_error') == 'resume_until' and one(m1)['status'] == 'paused', s)
    s = go(out, {**act(out, m1, 'times'), 'confirm_by': day(6), 'show_until': day(9)})
    check('...chosen; the writer is told', s.get('ann_done') == 'times' and one(m1)['show_until'] == day(9) and one(m1)['status'] == 'paused' and told('New times: Managed one') == 1, s)
    s = go(out, act(out, m1, 'resume'))
    drain()
    got = [x['title'] for x in notes(ids['sub'][1])][n_before:]
    check('shown again: back in the list, and what waited goes once', s.get('ann_done') == 'resumed' and one(m1)['status'] == 'sent' and one(m1)['withdrawn_at'] is None and 'Managed one' in listed(sub) and got == ['Changed, please confirm again: Managed one'] and told('Shown again: Managed one') == 1, (s, got))
    s = go(out, {**act(out, m1, 'times'), 'confirm_by': day(6), 'show_until': day(9)})
    check('the same times again: nothing changed', s.get('ann_error') == 'same', s)
    old_form = act(out, m1, 'times')
    go(out, {**act(out, m1, 'times'), 'confirm_by': day(7), 'show_until': day(9)})
    s = go(adm, {**act(adm, m1, 'times'), 'rev': old_form['rev'], 'confirm_by': day(8), 'show_until': day(9)})
    check('from a page opened before someone else\'s change: refused', s.get('ann_error') == 'changed' and one(m1)['confirm_by'] == day(7), s)
    s = go(out, {**act(out, m1, 'times'), 'confirm_by': day(7), 'show_until': day(3)})
    w = page(out, ann=m1, ann_act='reads', ann_error='until_before_confirm')
    check('dates that make no sense: refused, and the section is open with what was chosen', s.get('ann_error') == 'until_before_confirm' and 'an-tm" open' in w and 'name="show_until" value="%s"' % day(3) in w, s)
    php("""$wpdb->query("UPDATE {$p}ews_announcements SET show_until='%s',confirm_by=NULL WHERE id=%d");""" % (day(-1), m1))
    gone = 'Managed one' not in listed(sub)
    s = go(out, {**act(out, m1, 'times'), 'confirm_by': '', 'show_until': day(4)})
    check('an ended one with a later last day is shown again', gone and s.get('ann_done') == 'times' and 'Managed one' in listed(sub), s)
    go(out, act(out, m1, 'pause'))
    n_hr = told('Withdrawn: Managed one')
    wd = act(out, m1, 'withdraw')
    s = go(out, wd)
    check('a paused one is cancelled for good', s.get('ann_done') == 'withdrawn' and one(m1)['status'] == 'withdrawn' and told('Withdrawn: Managed one') == n_hr + 1 and 'ews_announce_resume' not in page(out, ann=m1, ann_act='reads'), s)

    m2 = planned(hr, 'Planned, moved')
    s = go(out, {**act(out, m2, 'times'), 'send_at': day(2) + 'T07:30', 'show_until': ''})
    check('a planned one is moved to another time; its writer is told', s.get('ann_done') == 'times' and one(m2)['send_at'] == day(2) + ' 07:30:00' and one(m2)['status'] == 'planned' and told('New times: Planned, moved') == 1, s)
    s = go(out, {**act(out, m2, 'times'), 'send_at': day(-1) + 'T07:30', 'show_until': ''})
    check('...never to the past', s.get('ann_error') == 'times_past', s)
    own = planned(adm, 'Admin planned')
    check('their own planned one has it too', 'ews_announce_times' in page(adm, ann=own, ann_act='reads') and 'ews_announce_times' not in page(hr, ann=m2, ann_act='reads'))
    go(out, act(out, m2, 'withdraw'))
    go(adm, act(adm, own, 'withdraw'))

    # WhatsApp lines still in its queue, and a reminder asked for before the pause.
    m5 = write(hr, title='Queued', body='x', important='1', mode='choose', **{'people[]': [ids['rep'][0], ids['sub'][0]]})
    drain()
    wa = json.loads(php("""$o=get_option('ews_whatsapp_tables',null);$st=new \\WorkforceOne\\WhatsApp\\Data\\WordPressWhatsAppStore($wpdb);$had=(bool)$wpdb->get_var("SHOW TABLES LIKE '{$p}ews_wa_outbox'");$st->ensureSchema();update_option('ews_whatsapp_tables',1,false);
        $n=(int)$wpdb->get_var("SELECT id FROM {$p}ews_notifications WHERE entity='announcement' AND entity_id=%d AND user_id=%d");$t=gmdate('Y-m-d H:i:s');
        foreach([$n,999999999] as $x)$i[]=$st->queue(['user_id'=>%d,'kind'=>'notify','category'=>'announcement','body'=>'x','body_hash'=>'an-e2e','expires_at'=>$t,'next_try_at'=>$t,'nid'=>$x]);
        echo wp_json_encode(['had'=>$had,'opt'=>$o,'ids'=>$i]);""" % (m5, ids['rep'][1], ids['rep'][1])))
    line = lambda k: q("SELECT status,reason,next_try_at>DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 DAY) held,expires_at>UTC_TIMESTAMP() alive FROM {p}ews_wa_outbox WHERE id=%d" % wa['ids'][k])[0]
    php("$wpdb->query(\"UPDATE {$p}ews_announcement_people SET todo='remind',todo_at='2020-01-01' WHERE announcement_id=%d AND employee_id=%d\");" % (m5, ids['sub'][0]))
    n_before = len(notes(ids['sub'][1]))
    go(out, act(out, m5, 'pause'))
    x, y = line(0), line(1)
    check('paused: its WhatsApp lines are held, others go on', (x['status'], x['reason'], x['held']) == ('queued', 'ann_paused', '1') and (y['reason'], y['held']) == ('', '0'), (x, y))
    go(out, act(out, m5, 'resume'))
    drain()
    x = line(0)
    check('shown again: they go, and an old reminder does not', (x['status'], x['reason'], x['held'], x['alive']) == ('queued', '', '0', '1') and len(notes(ids['sub'][1])) == n_before, (x, notes(ids['sub'][1])[n_before:]))
    go(out, act(out, m5, 'withdraw'))
    check('withdrawn: they are dropped', (line(0)['status'], line(0)['reason'], line(1)['status']) == ('expired', 'ann_withdrawn', 'queued'), (line(0), line(1)))
    php("$wpdb->query(\"DELETE FROM {$p}ews_wa_outbox WHERE body_hash='an-e2e'\");" + ("" if wa['opt'] else "delete_option('ews_whatsapp_tables');") + ("" if wa['had'] else "foreach(['contacts','outbox','inbound','daily'] as $t)$wpdb->query(\"DROP TABLE IF EXISTS {$p}ews_wa_$t\");"))

    # A writer who may not write any more, and has only this permission.
    m6, m7 = planned(hr, 'Was a writer'), write(hr, title='Lost level', body='x', mode='choose', **{'people[]': [ids['rep'][0]]})
    g0 = php("echo wp_json_encode(get_option('ews_announce_grants'));")
    php("update_option('ews_announce_grants',[%d=>'manage'],true);" % ids['hr'][0])
    w = page(hr, ann=m6, ann_act='reads')
    s = go(hr, act(hr, m6, 'withdraw'))
    check('...stops their own planned one: it is not a draft nobody can open', 'its writer is told' not in w and s.get('ann_done') == 'stopped' and s.get('ann_tab') == 'sent' and one(m6)['status'] == 'stopped' and told('Not sent: Was a writer') == 0 and 'Secret draft' not in page(hr, ann_tab='sent'), s)
    php("update_option('ews_announce_grants',[],true);")
    go(adm, act(adm, m7, 'pause'))
    x = [x for x in notes(ids['hr'][1]) if x['title'] == 'Paused: Lost level'][0]
    check('...and one with no permission at all is told without a link they cannot open', 'ann_act' not in x['link'] and 'correct' not in x['message'], x)
    php("update_option('ews_announce_grants',json_decode('%s',true),true);" % g0)

    # One batch (3.31.215: who has read is one read for the batch): read before it, read while it runs, another round, stopped ones, a failure.
    P = [ids['rep'], ids['out'], ids['sub']]
    to = {'mode': 'choose', 'people[]': [x[0] for x in P]}
    b1, b2, b3, b4 = [write(hr, title='Batch %d' % i, body='x', **to) for i in (1, 2, 3, 4)]
    heard = lambda a: [int(php("echo (int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_notifications WHERE entity='announcement' AND entity_id=%d AND user_id=%d\");" % (a, x[1])).splitlines()[-1]) for x in P]
    waits = lambda a: [x['todo'] for x in q("SELECT todo FROM {p}ews_announcement_people WHERE announcement_id=%d ORDER BY FIELD(employee_id,%d,%d,%d)" % (a, *[x[0] for x in P]))]
    owe = lambda a, todo='new': php("$wpdb->query(\"UPDATE {$p}ews_announcement_people SET todo='%s',todo_at='2020-01-01 00:00:00' WHERE announcement_id=%d\");" % (todo, a))
    read = lambda a, x, r, ok=1: php("$wpdb->query(\"INSERT INTO {$p}ews_announcement_reads (announcement_id,employee_id,round,version,user_id,opened_at,confirmed_at) VALUES (%d,%d,%d,1,%d,NOW(),%s)\");" % (a, x[0], r, x[1], 'NOW()' if ok else 'NULL'))
    check('(each heard of the four once)', [heard(b) for b in (b1, b2, b3, b4)] == [[1, 1, 1]] * 4, [heard(b) for b in (b1, b2, b3, b4)])
    # b1: the first has read it. b2: round 2, the first read round 1 only. b3: important, the first only opened it, the second confirmed. b4: withdrawn.
    php("$wpdb->query(\"UPDATE {$p}ews_announcements SET round=2 WHERE id=%d\");$wpdb->query(\"UPDATE {$p}ews_announcements SET important=1 WHERE id=%d\");$wpdb->query(\"UPDATE {$p}ews_announcements SET status='withdrawn' WHERE id=%d\");" % (b2, b3, b4))
    read(b1, P[0], 1); read(b2, P[0], 1); read(b3, P[0], 1, 0); read(b3, P[1], 1)
    for b in (b1, b2, b3, b4):
        owe(b)
    # The database refuses a notification: nothing of the batch is kept, nobody heard; the next run sends all of it, once.
    break_writes('ews_notifications', 'INSERT')
    drain()
    left, none = [waits(b) for b in (b1, b2, b3, b4)], [heard(b) for b in (b1, b2, b3, b4)]
    break_writes()
    check('a batch the database refused: all of it still waits, nobody heard', left == [['new'] * 3] * 4 and none == [[1, 1, 1]] * 4, (left, none))
    drain()
    check('...tried again, four announcements in one batch: who read this round is left out, an earlier round or only opening an important one is not, a withdrawn one goes to nobody',
          [heard(b) for b in (b1, b2, b3, b4)] == [[1, 2, 2], [2, 2, 2], [2, 1, 2], [1, 1, 1]] and all(w == [''] * 3 for w in map(waits, (b1, b2, b3, b4))), ([heard(b) for b in (b1, b2, b3, b4)], [waits(b) for b in (b1, b2, b3, b4)]))
    drain()
    check('...and nothing is left to send twice', [heard(b) for b in (b1, b2, b3, b4)] == [[1, 2, 2], [2, 2, 2], [2, 1, 2], [1, 1, 1]])
    # Read by the last one, from another connection, while the batch is being sent: nobody missed, nobody twice; the reminder after it leaves them out.
    owe(b1)
    php('''$n=0;add_filter('query',function($s)use(&$n,$p){if(!$n&&strpos($s,'SET todo=')!==false){$n=1;$o=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
        $o->query("INSERT INTO {$p}ews_announcement_reads (announcement_id,employee_id,round,version,user_id,opened_at,confirmed_at) VALUES (%d,%d,1,1,%d,NOW(),NOW())");}return $s;});do_action('ews_announce_send');echo $n;''' % (b1, P[2][0], P[2][1]))
    h = heard(b1)
    check('read by someone while the batch runs: the others hear once, that person once at most', h[:2] == [1, 3] and h[2] in (2, 3) and waits(b1) == [''] * 3 and len(q("SELECT id FROM {p}ews_announcement_reads WHERE announcement_id=%d AND employee_id=%d" % (b1, P[2][0]))) == 1, h)
    owe(b1, 'remind')
    drain()
    check('...and the reminder after it goes only to who has not read it', [heard(b1)[i] - h[i] for i in range(3)] == [0, 1, 0], (h, heard(b1)))

    # Paused in the middle of sending: nothing is lost, nobody is told twice, and others' announcements still go.
    php("""for($i=0;$i<130;$i++){$u=wp_insert_user(['user_login'=>'anx'.$i,'user_pass'=>'x','user_email'=>'anx'.$i.'@an.example.com']);if(is_wp_error($u))$u=username_exists('anx'.$i);$wpdb->insert($p.'ews_employees',['name'=>'An X'.$i,'domain_name'=>'anx'.$i,'email'=>'anx'.$i.'@an.example.com','wp_user_id'=>$u,'active'=>1,'department_id'=>%d]);}""" % D2)
    r = draft(hr, title='Big one', body='x', mode='choose', **{'departments[]': [D2]})
    send(hr, r)
    m3 = int(r['ann'])
    count = lambda: int(php("echo (int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_notifications WHERE entity='announcement' AND entity_id=%d AND title='Big one'\");" % m3))
    go(out, act(out, m3, 'pause'))
    c1, total = count(), len(people(m3, "state='in'"))
    left = len(people(m3, "todo='new'"))
    m4 = write(hr, title='Other one', body='x', mode='choose', **{'people[]': [ids['rep'][0]]})
    drain()
    tick()
    check('paused in the middle: the rest wait, and another announcement still goes', count() == c1 and len(people(m3, "todo='new'")) == left and left == total - c1 and any(x['title'] == 'Other one' for x in notes(ids['rep'][1])), (c1, left, total))
    go(out, act(out, m3, 'resume'))
    drain()
    twice = php("echo (int)$wpdb->get_var(\"SELECT COUNT(*) FROM (SELECT user_id FROM {$p}ews_notifications WHERE entity='announcement' AND entity_id=%d AND title='Big one' GROUP BY user_id HAVING COUNT(*)>1) t\");" % m3)
    check('...shown again: everyone has it, once', count() == total and twice == '0', (count(), total, twice))
    php("require_once ABSPATH.'wp-admin/includes/user.php';foreach((array)$wpdb->get_col(\"SELECT wp_user_id FROM {$p}ews_employees WHERE domain_name LIKE 'anx%'\") as $u)wp_delete_user((int)$u);$wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'anx%'\");")
    acts = {x['action'] for x in q("SELECT DISTINCT action FROM {p}ews_audit_log WHERE action LIKE 'announcement%'")}
    check('all of it is in the audit log', {'announcement_times', 'announcement_paused', 'announcement_resumed', 'announcement_withdrawn'} <= acts, sorted(acts))

    # ---------------------------------------------------------------- export
    php("""$wpdb->update($p.'ews_employees',['name'=>'=1+1'],['id'=>%d]);""" % ids['sub'][0])
    x = hr.req(html.unescape(re.search(r'href="([^"]+ews_announce_export[^"]+)"', page(hr, ann=a2, ann_act='reads')).group(1)).replace(B, ''))
    check('the export: a line each, the earlier round too, no formula runs', x[0] == 200 and 'text/csv' in x[2]['Content-Type'] and "'=1+1" in x[1] and 'Confirmed an earlier text' in x[1], x[1][:300])

    # ---------------------------------------------------------------- WhatsApp: important ones only
    n = php("""$pol=\\WorkforceOne\\WhatsApp\\WhatsAppSettings::policy(null,['announcement','poll']);echo $pol['announcement'].$pol['poll'];""")
    check('WhatsApp has announcements on by default', n == '10', n)

    php("$wpdb->update($p.'ews_employees',['active'=>0],['id'=>%d]);update_option('ews_announce_grants',[%d=>'all',%d=>'team'],true);" % (ids['out'][0], ids['hr'][0], ids['out'][0]))
    g = adm.req(roles)[1]
    check('Roles: who left and the department are shown beside a named person', 'the permission no longer works' in g and 'An Design' in g[g.index('ews-announce-grants'):])

    # ---------------------------------------------------------------- other settings pages keep what they had
    adm.req('/wp-admin/admin.php?page=ews31-navigation')
    php("$n=get_option('ews_frontend_navigation');$n=is_array($n)?$n:[];$n['announcements']=['label'=>'News','mobile_label'=>'News','desktop_visible'=>1,'mobile_visible'=>1,'desktop_order'=>15,'mobile_order'=>47];update_option('ews_frontend_navigation',$n,false);")
    check('its name in the App menu', '>News<' in emp.req('/app/')[1])
    feature(False)
    p = adm.req('/wp-admin/admin.php?page=ews31-navigation')[1]
    f = form(p, 'ews31_navigation_save')
    d = hidden(f)
    for k, v in re.findall(r'<input type="(?:text|number)"[^>]*name="([^"]+)" value="([^"]*)"', f):
        d[k] = html.unescape(v)
    for k in re.findall(r'<input type="checkbox" name="([^"]+)" value="1"\s+checked', f):
        d[k] = '1'
    adm.req('/wp-admin/admin-post.php', d)
    feature(True)
    check('App menu saved while it is off: its row is kept', 'nav[announcements]' not in p and '>News<' in emp.req('/app/')[1])
    check('no PHP warnings on its pages', not [w for w in (page(hr), page(hr, ann_tab='sent'), page(adm, ann_tab='sent', ann_by='all'), page(emp)) if re.search(r'<b>(Warning|Notice|Fatal error|Deprecated)</b>', w)])


try:
    main()
finally:
    restore()
print('%d / %d' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
