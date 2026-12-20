"""Feature Configuration saved one section at a time (3.31.184, docs/tasks/features-safety.md): every section saved alone changes
only its own settings; a section post missing its fields, from someone who may not change it, or with a wrong value changes nothing;
switching off what another feature needs asks first (and is refused for someone who may not change that one); the evidence card and
Face Verification each keep the other's part; one Audit Log row per changed setting; the page's full post works as before.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_features_sections.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin) at http://127.0.0.1:8080. Wipes Workforce One test data; never run against a real site.
"""
import html, json, os, re, sys, urllib.parse
from html.parser import HTMLParser

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results, wp, HERE  # noqa: E402
from e2e_features_forms import Form, REG, OPTIONS, owner, snap, page_fields, page_fields_url  # noqa: E402,F401

PAGE = '/wp-admin/admin.php?page=ews31-features'
POST = '/wp-admin/admin-post.php'


def section_post(sess, key, fields, json_mode=True, **extra):
    # The whole page's fields with the section named (review): the server must keep only that section's own.
    data = list(fields)
    data += [('section', key)] + ([('format', 'json')] if json_mode else []) + list(extra.items())
    st, body, h = sess.req(POST, urllib.parse.urlencode(data).encode())
    try:
        return st, json.loads(body), h
    except ValueError:
        return st, body, h


def with_field(fields, name, value):
    """The fields with one changed (None removes it, as an unticked box)."""
    out = [(k, v) for k, v in fields if k != name]
    return out + ([(name, value)] if value is not None else [])


def audits(action):
    return q("SELECT details FROM {p}ews_audit_log WHERE action='%s' ORDER BY id" % action)


def others_same(before, after, key):
    mine = set(REG[key]['options']) if key in REG else set()
    return {o: (before[o], after[o]) for o in OPTIONS if o not in mine and before[o] != after[o]}


# ---------------------------------------------------------------- set-up: a known state, saved once by the full page
ORIGINAL = snap()   # every section's settings as found, before this test changes any: put back at the end for the suites after it
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
php("$wpdb->query(\"DELETE FROM {$p}ews_audit_log\"); update_option('ews_feature_tasks',1,false); update_option('ews_feature_overtime',1,false); update_option('ews_feature_breaks',1,false);"
    "update_option('ews_feature_recognition',1,false); update_option('ews_confirm_global',1,false); update_option('ews_location_retention_days',90,false);"
    "update_option('ews_signin_evidence',['attempts'=>1,'attempt_days'=>60,'alert'=>3,'photo'=>1,'photo_days'=>30,'photo_viewers'=>'hr_manager'],false);")
adm = Session('admin', 'admin')
fields = page_fields(adm)
check('the page posts fields of every section it shows', len({owner(k) for k, _ in fields if owner(k)}) >= 30, len({owner(k) for k, _ in fields}))
check('...and no field without a section', [k for k, _ in fields if not owner(k) and k not in ('_wpnonce', '_wp_http_referer', 'action')] == [],
      [k for k, _ in fields if not owner(k)])

# ---------------------------------------------------------------- every section alone changes only itself
SKIP_FLIP = {'whatsapp', 'leave_files', 'ai_reports', 'offline_mode', 'schedule_planner', 'health', 'office_minimum', 'week_lock', 'schedule_change'}
for key in REG:
    fields = page_fields(adm)
    # "Delete all data" (3.31.185): its own card on the new layout only; the classic page keeps its box inside Privacy.
    if key == 'uninstall':
        fields = fields + [('uninstall_present', '1')]
    if not any(owner(k) == key for k, _ in fields):
        check('section %s is on the page' % key, False)
        continue
    sw = next((f for f in REG[key]['fields'] if f.endswith('_enabled') or f in ('tasks_enabled', 'overtime_enabled', 'confirm_global', 'presence_qr_signin')), None)
    post = fields
    if sw and key not in SKIP_FLIP:
        on = any(k == sw for k, _ in fields)
        post = with_field(fields, sw, None if on else '1')
    before = snap()
    st, r, _ = section_post(adm, key, post)
    if st == 409:
        st, r, _ = section_post(adm, key, post, confirm_dependents='1')
    after = snap()
    diff = others_same(before, after, key)
    check('saving %s alone: answered' % key, st == 200 and isinstance(r, dict) and r.get('ok'), (st, str(r)[:300]))
    check('...and only its own settings changed', not diff, diff)

# ---------------------------------------------------------------- refused posts change nothing
fields = page_fields(adm)
before = snap()
st, r, _ = section_post(adm, 'breaks', [(k, v) for k, v in fields if k != 'breaks_per_day'])
check('a section post missing a required field is refused (400) and lists it', st == 400 and r['error'] == 'section_missing' and 'breaks_per_day' in r['missing'], (st, r))
st, r, _ = section_post(adm, 'nosuch', fields)
check('an unknown section is refused (400)', st == 400 and r['error'] == 'section_unknown', (st, r))
st, r, _ = section_post(adm, 'tasks', with_field(fields, '_wpnonce', 'bad'))
check('a bad nonce is refused (403)', st == 403 and r['error'] == 'nonce', (st, r))
st, r, _ = section_post(adm, 'early_leave', with_field(with_field(fields, 'early_leave_max', '200'), 'early_leave_monthly', '100'))
check('a wrong value is refused inside its section (422)', st == 422 and r['section'] == 'early_leave' and r['error'] == 'early_leave_monthly', (st, r))
check('...nothing changed by any of them', snap() == before, others_same(before, snap(), ''))
st, r, _ = section_post(adm, 'tasks', with_field(with_field(fields, 'early_leave_max', '200'), 'early_leave_monthly', '100'))
check('another section\'s wrong value does not stop this one', st == 200 and r['ok'], (st, r))

# ---------------------------------------------------------------- someone who may not change a section
php("$u=username_exists('fsmgr')?:wp_create_user('fsmgr','fsmgrpass','fsmgr@example.com'); $o=new WP_User($u); $o->set_role('editor'); $o->add_cap('ews_manage_settings');")
mgr = Session('fsmgr', 'fsmgrpass')
mfields = page_fields(mgr)
before = snap()
st, r, _ = section_post(mgr, 'offline_mode', mfields + [('offline_mode_present', '1'), ('offline_mode_enabled', '1')])
check('a settings manager (not a site administrator) cannot save offline mode (403)', st == 403 and r['error'] == 'section_forbidden', (st, r))
st, r, _ = section_post(mgr, 'whatsapp', mfields + [('whatsapp_present', '1')])
check('...nor WhatsApp (403)', st == 403 and r['error'] == 'section_forbidden', (st, r))
check('...and nothing changed', snap() == before)
st, r, _ = section_post(mgr, 'tasks', mfields)
check('...but saves a section of theirs', st == 200 and r['ok'], (st, r))

# ---------------------------------------------------------------- what depends on a section (owner: confirmation first)
php("update_option('ews_offline_screen',array_merge((array)get_option('ews_offline_screen',[]),['enabled'=>1]),false); update_option('ews_feature_corrections',1,false);"
    "$m=new EWS_Manager_V31_1(); $r=new ReflectionMethod($m,'ensure_offline_mode_schema'); $r->setAccessible(true); $r->invoke($m);"
    "update_option('ews_offline_mode',['enabled'=>1,'max_delay_hours'=>12,'monthly_cap'=>8],false);")
fields = page_fields(adm)
off = with_field(fields, 'corrections_enabled', None)
st, r, _ = section_post(mgr, 'corrections', page_fields(mgr) and with_field(page_fields(mgr), 'corrections_enabled', None))
check('Corrections off while offline mode is on, by someone who may not change offline mode: refused (owner)', st == 403 and r['error'] == 'section_offline_admin', (st, r))
st, r, _ = section_post(adm, 'corrections', off)
check('...by an administrator: asked first (409), naming offline mode', st == 409 and r['error'] == 'section_confirm' and r['dependents'][0]['section'] == 'offline_mode', (st, r))
check('...nothing changed yet', json.loads(php("echo wp_json_encode([get_option('ews_feature_corrections'),get_option('ews_offline_mode')['enabled']]);").splitlines()[-1]) in ([1, 1], ['1', 1]))
st, r, _ = section_post(adm, 'corrections', off, confirm_dependents='1')
om = json.loads(php("echo wp_json_encode(get_option('ews_offline_mode'));").splitlines()[-1])
check('...confirmed: Corrections off and offline mode off with it, audited', st == 200 and not om['enabled'] and [a for a in audits('offline_mode_update') if 'Attendance Corrections' in a['details']], (st, r, om))
php("update_option('ews_feature_corrections',1,false); delete_option('ews_offline_mode');")

# ---------------------------------------------------------------- the evidence card and Face Verification keep each other's part
fields = page_fields(adm)
st, r, _ = section_post(adm, 'signin_attempts', with_field(fields, 'evidence_attempt_days', '90'))
ev = json.loads(php("echo wp_json_encode(get_option('ews_signin_evidence'));").splitlines()[-1])
check('the attempts card saves its part only', st == 200 and ev['attempt_days'] == 90 and ev['photo_days'] == 30, ev)
st, r, _ = section_post(adm, 'face', with_field(page_fields(adm), 'evidence_photo_days', '60'))
ev = json.loads(php("echo wp_json_encode(get_option('ews_signin_evidence'));").splitlines()[-1])
check('Face Verification saves the photo part only', st == 200 and ev['photo_days'] == 60 and ev['attempt_days'] == 90, ev)

# ---------------------------------------------------------------- the Audit Log: one row per changed setting
php("$wpdb->query(\"DELETE FROM {$p}ews_audit_log\");")
fields = page_fields(adm)
tasks_on = any(k == 'tasks_enabled' for k, _ in fields)
st, r, _ = section_post(adm, 'tasks', with_field(fields, 'tasks_enabled', None if tasks_on else '1'))
rows = audits('feature_setting_update')
check('one row for the changed setting, before → after (owner)', len(rows) == 1 and 'section=tasks' in rows[0]['details'] and '→' in rows[0]['details'], rows)
check('...and the full page row is not written', not audits('feature_update'))
st, r, _ = section_post(adm, 'tasks', page_fields(adm))
check('saving it unchanged writes no row', len(audits('feature_setting_update')) == 1)

# ---------------------------------------------------------------- without JavaScript: back to the card
st, body, h = section_post(adm, 'tasks', page_fields(adm), json_mode=False)
check('a section post without JSON comes back to its card', 'features_saved=1' in h.get('Location', '') and 'section=tasks' in h.get('Location', '') and h.get('Location', '').endswith('#ews-tasks'), h.get('Location'))

# ---------------------------------------------------------------- the page's full post, as before
fields = page_fields(adm)
st, body, h = adm.req(POST, urllib.parse.urlencode(fields).encode())
check('the page\'s full post still saves and comes back', 'features_saved=1' in h.get('Location', '') and 'section=' not in h.get('Location', ''), h.get('Location'))
check('...with its own Audit Log row as before', audits('feature_update'))

# ---------------------------------------------------------------- 3.31.185: what the new page needs from a refused save
fields = page_fields(adm)
st, r, _ = section_post(adm, 'early_leave', with_field(with_field(fields, 'early_leave_max', '120'), 'early_leave_monthly', '60'))
check('a wrong value names its field for the page to mark (3.31.185)', st == 422 and r['field'] == 'early_leave_monthly' and r['fields'] == ['early_leave_monthly'], (st, r))
st, r, _ = section_post(adm, 'office_minimum', with_field(with_field(fields, 'office_minimum_enabled', '1'), 'om_min', '0'))
check('...Office minimum: the minimum', st == 422 and r['error'] == 'om_min' and r['field'] == 'om_min', (st, r))
st, r, _ = section_post(adm, 'tasks', fields, **{'rev[tasks]': 'not-what-is-saved'})
check('a save over someone else\'s newer one is refused, nothing written (owner)', st == 409 and r['error'] == 'section_stale' and r['field'] == '', (st, r))
rev = re.search(r'name="rev\[tasks\]" value="([0-9a-f]{32})"', (php("update_option('ews_feature_features_tabs',1,false);") or '') + adm.req(PAGE)[1])
php("delete_option('ews_feature_features_tabs');")
st, r, _ = section_post(adm, 'tasks', fields, **{'rev[tasks]': rev.group(1) if rev else 'x'})
check('...the fingerprint the page shows is the saved one: saved, with the new one back', st == 200 and r['rev']['tasks'] == (rev.group(1) if rev else '') and r['refresh'] == ['tasks'], (st, r))
tasks_on = any(k == 'tasks_enabled' for k, _ in fields)
st, r, _ = section_post(adm, 'tasks', with_field(fields, 'tasks_enabled', None if tasks_on else '1'), **{'rev[tasks]': r['rev']['tasks'] if isinstance(r, dict) else ''})
st2, r2, _ = section_post(adm, 'tasks', with_field(fields, 'tasks_enabled', '1' if tasks_on else None), **{'rev[tasks]': r['rev']['tasks'] if isinstance(r, dict) else ''})
check('...a switch flipped, then saved again with the fingerprint that save returned: accepted (review: the cache held true, the next request reads "1")',
      st == 200 and st2 == 200 and r2.get('ok'), (st, r, st2, r2))

# "Delete all data" (owner: its own card, a site administrator only).
st, r, _ = section_post(mgr, 'uninstall', page_fields(mgr) + [('uninstall_present', '1'), ('delete_data_on_uninstall', '1')])
check('"Delete all data": refused for a Settings manager who is not a site administrator', st == 403 and r['error'] == 'section_forbidden' and not int(php("echo (int)get_option('ews_delete_data_on_uninstall');").splitlines()[-1]), (st, r))
st, r, _ = section_post(adm, 'uninstall', page_fields(adm) + [('uninstall_present', '1'), ('delete_data_on_uninstall', '1')])
check('...an administrator switching it on is asked first, with the warning (owner), nothing saved', st == 409 and r['error'] == 'uninstall_confirm' and 'cannot be undone' in r['message']
      and r.get('title') and php("echo (int)get_option('ews_delete_data_on_uninstall');").splitlines()[-1] == '0', (st, r))
php("$wpdb->query(\"DELETE FROM {$p}ews_audit_log WHERE action='uninstall_delete_data_update'\");")
st, r, _ = section_post(adm, 'uninstall', page_fields(adm) + [('uninstall_present', '1'), ('delete_data_on_uninstall', '1')], confirm_dependents='1')
check('...confirmed: its own Audit Log row', st == 200 and [a['details'] for a in audits('uninstall_delete_data_update')] == ['on'], (st, r, audits('uninstall_delete_data_update')))
check('...saved by an administrator, and Privacy\'s other settings untouched', st == 200 and php("echo (int)get_option('ews_delete_data_on_uninstall');").splitlines()[-1] == '1'
      and php("echo (int)get_option('ews_location_retention_days');").splitlines()[-1] == '90', (st, r))
st, r, _ = section_post(adm, 'privacy', with_field(page_fields(adm), 'delete_data_on_uninstall', None))
check('...and a Privacy save no longer turns it off', st == 200 and php("echo (int)get_option('ews_delete_data_on_uninstall');").splitlines()[-1] == '1', (st, r))
php("update_option('ews_delete_data_on_uninstall',0,false);")
# The classic page's full post (owner, 2026-12-11): a Settings manager cannot change it; an administrator confirms switching it on.
st, body, h = mgr.req(POST, urllib.parse.urlencode(page_fields(mgr) + [('delete_data_on_uninstall', '1'), ('delete_data_confirm', '1')]).encode())
check('the full post by a Settings manager leaves "Delete all data" as it is (the rest saved)', 'features_saved=1' in h.get('Location', '')
      and php("echo (int)get_option('ews_delete_data_on_uninstall');").splitlines()[-1] == '0', h.get('Location'))
check('...their page shows it without a box to tick', 'name="delete_data_on_uninstall"' not in mgr.req(PAGE)[1])
st, body, h = adm.req(POST, urllib.parse.urlencode(page_fields(adm) + [('delete_data_on_uninstall', '1')]).encode())
check('...an administrator without the confirmation: refused, nothing saved', 'features_error=uninstall_confirm' in h.get('Location', '')
      and php("echo (int)get_option('ews_delete_data_on_uninstall');").splitlines()[-1] == '0', h.get('Location'))
st, body, h = adm.req(POST, urllib.parse.urlencode(page_fields(adm) + [('delete_data_on_uninstall', '1'), ('delete_data_confirm', '1')]).encode())
check('...with it ticked: on, with its Audit Log row', 'features_saved=1' in h.get('Location', '') and php("echo (int)get_option('ews_delete_data_on_uninstall');").splitlines()[-1] == '1'
      and audits('uninstall_delete_data_update')[-1]['details'] == 'on', h.get('Location'))
st, body, h = adm.req(POST, urllib.parse.urlencode(with_field(page_fields(adm), 'delete_data_on_uninstall', None)).encode())
check('...and switching it off needs no confirmation', php("echo (int)get_option('ews_delete_data_on_uninstall');").splitlines()[-1] == '0' and audits('uninstall_delete_data_update')[-1]['details'] == 'off')

# Change requests to HR waiting (owner Q5): My approvals or the week lock off asks first, naming them; confirmed, they are closed.
php("update_option('ews_feature_my_approvals',1,false); update_option('ews_feature_week_lock',1,false); update_option('ews_feature_schedule_change',1,false);"
    "$m=new EWS_Manager_V31_1(); $r=new ReflectionMethod($m,'ensure_schedule_change_schema'); $r->setAccessible(true); $r->invoke($m);"
    "$wpdb->query(\"DELETE FROM {$p}ews_schedule_change_requests\");"
    "$wpdb->insert($p.'ews_schedule_change_requests',['requester_employee_id'=>(int)json_decode(file_get_contents(getenv('S').'/ids.json'))->eid,'reason'=>'e2e','status'=>'pending','days'=>1,"
    "'first_date'=>current_time('Y-m-d'),'last_date'=>current_time('Y-m-d'),'requested_at'=>current_time('mysql')]);")
fields = page_fields(adm)
st, r, _ = section_post(adm, 'my_approvals', with_field(fields, 'my_approvals_enabled', None))
check('Q5: My approvals off while a change request to HR waits: asked first, naming it', st == 409 and r['error'] == 'section_confirm'
      and r['closed'] and r['closed'][0]['section'] == 'schedule_change' and r['closed'][0]['text'].startswith('1 waiting change request'), (st, r))
st, r, _ = section_post(adm, 'week_lock', with_field(with_field(fields, 'week_lock_enabled', None), 'wl_cutoff_time', '99:99'))
check('...the week lock off with a wrong time: the wrong time is said first (no question before the values are right)', st == 422 and r['error'] == 'wl_time' and r['field'] == 'wl_cutoff_time', (st, r))
st, r, _ = section_post(adm, 'week_lock', with_field(fields, 'week_lock_enabled', None))
check('...the week lock off: asked too', st == 409 and r['closed'] and r['closed'][0]['section'] == 'schedule_change', (st, r))
check('...nothing changed yet', q("SELECT status FROM {p}ews_schedule_change_requests")[0]['status'] == 'pending' and php("echo (int)get_option('ews_feature_my_approvals');").splitlines()[-1] == '1')
st, r, _ = section_post(adm, 'my_approvals', with_field(fields, 'my_approvals_enabled', None), confirm_dependents='1')
check('...confirmed: My approvals off, the request closed, the answer says how many', st == 200 and r['closed_count'] == 1 and 'schedule_change' in r['refresh']
      and q("SELECT status FROM {p}ews_schedule_change_requests")[0]['status'] != 'pending', (st, r))
php("update_option('ews_feature_my_approvals',1,false); update_option('ews_feature_schedule_change',0,false); $wpdb->query(\"DELETE FROM {$p}ews_schedule_change_requests\");")

# A department's tab through the section save: that department only; back on its tab; a department archived meanwhile refused.
dept = int(php("$wpdb->query(\"DELETE FROM {$p}ews_departments WHERE code='fs-dept'\"); $wpdb->insert($p.'ews_departments',['name'=>'FS Dept','code'=>'fs-dept','active'=>1]); echo (int)$wpdb->insert_id;").splitlines()[-1])
company = json.loads(php("echo wp_json_encode(get_option('ews_office_minimum',[]));").splitlines()[-1])
dfields = page_fields_url(adm, PAGE + '&om_dept=%d' % dept)
dpost = with_field(with_field(with_field(dfields, 'om_dept_own', '1'), 'om_min', '2'), 'office_minimum_enabled', '1')
st, body, h = section_post(adm, 'office_minimum', dpost, json_mode=False)
om = json.loads(php("echo wp_json_encode(get_option('ews_office_minimum',[]));").splitlines()[-1])
check('a department tab saves that department only (section save), back on its tab', 'om_dept=%d' % dept in h.get('Location', '') and str(dept) in (om.get('depts') or {})
      and {k: v for k, v in om.items() if k != 'depts'} == {k: v for k, v in company.items() if k != 'depts'}, (h.get('Location'), om))
php("$wpdb->update($p.'ews_departments',['active'=>0],['code'=>'fs-dept']);")
st, r, _ = section_post(adm, 'office_minimum', dpost)
check('...a department archived meanwhile: refused (422), nothing saved', st == 422 and r['error'] == 'om_dept' and r['fields'] == [], (st, r))
php("$wpdb->query(\"DELETE FROM {$p}ews_departments WHERE code='fs-dept'\");")

# Leave the site as the next tests expect it: every section's settings as found, no test user.
php("$o=json_decode(base64_decode('%s'),true); foreach($o as $k=>$v){ if($v===null)delete_option($k); else update_option($k,$v,false); }"
    "$u=username_exists('fsmgr'); if($u){require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($u);}" % __import__('base64').b64encode(json.dumps(ORIGINAL).encode()).decode())
check('the site is left as found', snap() == ORIGINAL, others_same(ORIGINAL, snap(), ''))

print('%d/%d passed' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
