"""An archived or inactive employee's account opens nothing of Workforce One (3.31.230, docs/tasks/archived-access.md).

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_archived_access.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site.
"""
import json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, ids, php, q, results, wp, HERE  # noqa: E402

ADMIN = '/wp-admin/admin.php?page='
PAGES = ['ews31', 'ews31-employees', 'ews31-attendance-insights', 'ews31-audit', 'ews31-features']
ENDED = 'Your access has ended'


def seed():
    wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
    out = php("""
        foreach(['ews_audit_log','ews_employee_relationships'] as $t) $wpdb->query("DELETE FROM {$p}$t");
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name<>'emp1'");
        $out=[];
        foreach(['aamgr'=>'ews_manager','aahr'=>'ews_administrator','aafin'=>'subscriber','aaboss'=>'administrator','aafree'=>'ews_manager'] as $login=>$role){
            $u=username_exists($login)?:wp_create_user($login,$login.'pass',$login.'@example.com');
            (new WP_User($u))->set_role($role); $out[$login]=['user'=>(int)$u,'emp'=>0];
            if($login==='aafree')continue;   // a manager with no employee record
            $wpdb->insert($p.'ews_employees',['name'=>'Person '.$login,'domain_name'=>$login,'email'=>$login.'@example.com','wp_user_id'=>$u,'active'=>1,'attendance_enabled'=>1]);
            $out[$login]['emp']=(int)$wpdb->insert_id;
        }
        update_option('ews_feature_advances',1); update_option('ews_approval_settings',['hr_user'=>0,'finance_user'=>$out['aafin']['user']]);
        echo wp_json_encode($out);
    """)
    return json.loads(out.splitlines()[-1])


P = seed()
adm = Session('admin', 'admin')


def nonce(form_id_or_action, employee):
    st, page, _ = adm.req(ADMIN + 'ews31-employees')
    for form in re.findall(r'<form.*?</form>', page, re.S):
        if 'value="%s"' % form_id_or_action in form and 'name="id" value="%d"' % employee in form:
            m = re.search(r'name="_wpnonce" value="([^"]+)"', form)
            if m:
                return m.group(1)
    return 'none'


def row(login):
    return q("SELECT * FROM {p}ews_employees WHERE id=%d" % P[login]['emp'])[0]


def archive(login):
    return adm.post('ews31_employee_archive', _wpnonce=nonce('ews31_employee_archive', P[login]['emp']), id=P[login]['emp'])[1]


def save(login, **over):
    e = row(login)
    data = {'_wpnonce': nonce('ews31_employee_update', int(e['id'])), 'id': e['id'], 'name': e['name'], 'domain_name': e['domain_name'], 'email': e['email'],
            'wp_user_id': e['wp_user_id'] or 0, 'default_shift_id': e['default_shift_id'] or 0, 'department_id': e['department_id'] or 0, 'supervisor_employee_id': 0,
            'attendance_enabled': 1, 'active': e['active']}
    data.update(over)
    return adm.post('ews31_employee_update', **data)[1]


def codes(sess):
    return [sess.req(ADMIN + x)[0] for x in PAGES]


def last_status(login):
    r = q("SELECT details FROM {p}ews_audit_log WHERE action='employee_status_change' AND entity_id=%d ORDER BY id DESC LIMIT 1" % P[login]['emp'])
    return r[0]['details'] if r else ''


def roles(login):
    return json.loads(php("echo wp_json_encode(array_values((new WP_User(%d))->roles));" % P[login]['user']).splitlines()[-1])


# ---- Archive: an EWS Manager already signed in
mgr = Session('aamgr', 'aamgrpass')
check('while active, the manager opens the pages of their role', codes(mgr) == [200] * len(PAGES), codes(mgr))
st, page, _ = mgr.req(ADMIN + 'ews31-employees')
theirs = re.search(r'name="action" value="ews31_employee_save".*?name="_wpnonce" value="([^"]+)"', page, re.S)
check('archived on the Employees page', archive('aamgr').get('employee_notice') == 'archived' and row('aamgr')['active'] == '0')
check('...the same session is refused on its next page', codes(mgr) == [403] * len(PAGES), codes(mgr))
st, page, _ = mgr.req('/wp-admin/')
check('...the Workforce One menu is gone', st in (200, 302) and 'page=ews31' not in page, st)
n = len(q('SELECT id FROM {p}ews_employees'))
st = mgr.req('/wp-admin/admin-post.php', {'action': 'ews31_employee_save', '_wpnonce': theirs.group(1) if theirs else 'x', 'name': 'Made After', 'domain_name': 'after',
                                          'email': 'after@example.com', 'attendance_enabled': 1})[0]
check('...a form opened before cannot be sent', bool(theirs) and st == 403 and len(q('SELECT id FROM {p}ews_employees')) == n, st)
st, page, _ = mgr.req('/app/?ews_view=employees')
check('...the app says that their access has ended, and only that', st == 200 and ENDED in page and 'Log out' in page and 'Emp One' not in page and 'ews_view=' not in page, st)
again = Session('aamgr', 'aamgrpass')
check('signed in again: the same', codes(again) == [403] * len(PAGES) and ENDED in again.req('/app/')[1], codes(again))
check('the Audit Log says which role ended', last_status('aamgr').endswith(' / access ended: EWS Manager'), last_status('aamgr'))
check('...and the role is still on the user', roles('aamgr') == ['ews_manager'], roles('aamgr'))

# ---- Active again
save('aamgr', active=1)
check('made active again: the same role opens again', codes(mgr) == [200] * len(PAGES) and ENDED not in mgr.req('/app/')[1], codes(mgr))
check('...and the Audit Log says so', last_status('aamgr') == 'Status: Inactive -> Active / access back: EWS Manager', last_status('aamgr'))

# ---- Inactive on the employee's form
save('aamgr', active=0, last_working_day='2026-10-20')
check('made Inactive with Save: refused as well', codes(mgr) == [403] * len(PAGES), codes(mgr))
check('...with the role in the Audit Log', last_status('aamgr') == 'Status: Active -> Inactive / last working day 2026-10-20 / access ended: EWS Manager', last_status('aamgr'))

# ---- Unlinking an inactive employee's user does not open the door again (WordPress itself refuses then: 403, or 404 since 7.2)
save('aamgr', wp_user_id=0)
check('their user is unlinked: the role is taken, and nothing opens', row('aamgr')['wp_user_id'] in (None, '0') and roles('aamgr') == [] and set(codes(mgr)) <= {403, 404}, (roles('aamgr'), codes(mgr)))
r = q("SELECT details FROM {p}ews_audit_log WHERE action='employee_access_removed'")
check('...and the Audit Log says which', [x['details'] for x in r] == ['WordPress user #%d unlinked while inactive / roles removed: EWS Manager' % P['aamgr']['user']], r)

# ---- Archived before this version: nothing ran for them
hr = Session('aahr', 'aahrpass')
check('an EWS Administrator opens the pages', codes(hr) == [200] * len(PAGES), codes(hr))
php("$wpdb->update($p.'ews_employees',['active'=>0],['id'=>%d]);" % P['aahr']['emp'])
check('archived before the update: refused without any upgrade', codes(hr) == [403] * len(PAGES), codes(hr))
st, _, _ = hr.req(ADMIN + 'ews31-substitutes')
check('...a page that asks for no permission of its own too', st == 403, st)

# ---- Access given by name, not by role: the Finance user
fin = Session('aafin', 'aafinpass')
check('the Finance user opens Advances', fin.req(ADMIN + 'ews31-advances')[0] == 200)
archive('aafin')
check('...and not once archived', fin.req(ADMIN + 'ews31-advances')[0] == 403 and 'ews31-advances' not in fin.req('/wp-admin/')[1])
st = fin.req('/wp-admin/admin-post.php', {'action': 'ews_advance_paid', 'id': 1})[0]
check('...nor any action of ours', st == 403, st)

# ---- A plain employee: the app's schedule was open to them
emp1 = Session('emp1', 'emp1pass')
check('an employee opens the app', ENDED not in emp1.req('/app/?ews_view=schedule')[1])
php("$wpdb->update($p.'ews_employees',['active'=>0],['id'=>%d]);" % ids()['eid'])
st, page, _ = emp1.req('/app/?ews_view=schedule')
check('archived: the app shows them nobody', ENDED in page and 'Person aaboss' not in page)
php("$wpdb->update($p.'ews_employees',['active'=>1],['id'=>%d]);" % ids()['eid'])
check('active again: the app is back', ENDED not in emp1.req('/app/?ews_view=schedule')[1])

# ---- Who is left alone
boss = Session('aaboss', 'aabosspass')
archive('aaboss')
check('a WordPress administrator archived as an employee keeps their access', codes(boss) == [200] * len(PAGES) and ENDED not in boss.req('/app/')[1], codes(boss))
check('...and the Audit Log says so', last_status('aaboss').endswith(' / access kept: WordPress administrator'), last_status('aaboss'))
free = Session('aafree', 'aafreepass')
check('a manager with no employee record keeps their access', codes(free) == [200] * len(PAGES) and ENDED not in free.req('/app/')[1], codes(free))
out = php("""$u=new WP_User(%d);$u->add_role('editor');echo wp_json_encode([user_can($u,'edit_others_posts'),user_can($u,'ews_manage_employees'),user_can($u,'ews_view_people')]);""" % P['aahr']['user'])
check('what other plugins and WordPress let them do is not touched', json.loads(out.splitlines()[-1]) == [True, False, False], out)
php("""delete_option('ews_approval_settings');update_option('ews_feature_advances',0);""")

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
