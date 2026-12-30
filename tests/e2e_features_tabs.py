"""Feature Configuration, the new layout (3.31.185, docs/tasks/features-page-ui.md), over HTTP:
- off by default: the classic page, unchanged but for the one-line offer; none of the new layout's files;
- the layout switch: needs the Settings permission and its nonce, written to the Audit Log, and back;
- on: every card is a form of its own holding exactly its section's fields (the classic page's own, nothing lost or added); every card
  posted untouched saves and changes nothing (no Audit Log row);
- the summary counts what the cards show; without JavaScript a save comes back to its card, and a confirmation is a box in it;
- a Settings manager who is not a site administrator sees admin-only cards as view-only; a saved key is never in the page.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_features_tabs.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin) at http://127.0.0.1:8080. Never run against a real site.
"""
import html, json, os, re, sys, urllib.parse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results  # noqa: E402
from e2e_features_forms import Form, REG, owner, snap  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-features'
POST = '/wp-admin/admin-post.php'
ORIGINAL = snap()
LAYOUT = php("echo wp_json_encode(get_option('ews_feature_features_tabs',null));").splitlines()[-1]
php("delete_option('ews_feature_features_tabs'); $wpdb->query(\"DELETE FROM {$p}ews_audit_log WHERE action IN ('features_layout_update','feature_setting_update')\");")
adm = Session('admin', 'admin')


def cards(page):
    """section => the fields its card's form sends (as a browser would), for each card form on the page."""
    out = {}
    for m in re.finditer(r'<form method="post"[^>]*class="fl-card[^"]*"[^>]*data-section="([a-z_]+)"', page):
        end = page.index('</form>', m.start())
        f = Form()
        f.feed(page[m.start():end + 7])
        out[m.group(1)] = f.data
    return out


def post(sess, data, **extra):
    st, body, h = sess.req(POST, urllib.parse.urlencode(list(data) + list(extra.items())).encode())
    try:
        return st, json.loads(body), h
    except ValueError:
        return st, body, h


# ---------------------------------------------------------------- off by default
st, page, _ = adm.req(PAGE)
check('off by default: the classic page with its one Save', st == 200 and 'wfo-savebar' in page and 'role="tablist"' not in page)
check('...the offer above it, and none of the new layout\'s files', 'wfo-layout-offer' in page and 'admin-features-tabs' not in page)


def links_open(page, who):
    """Every link on the page to a Workforce One admin page opens for this person (owner, 2026-12-11: Daily Workers' "Settings"
    answered "not found" while the feature was off: its page exists only while it is on)."""
    bad = []
    for href in sorted(set(re.findall(r'href="(?:http://127\.0\.0\.1:8080)?(/wp-admin/admin\.php\?page=ews31-[^"#]*)', page))):
        if 'page=ews31-features' in href:
            continue
        st2, body2, _ = who.req(html.unescape(href))
        if st2 != 200 or 'not allowed to access this page' in body2 or 'id="loginform"' in body2:
            bad.append((href, st2))
    return bad


php("update_option('ews_feature_corrections',0,false); update_option('ews_feature_daily_workers',0,false);")
st, page, _ = adm.req(PAGE)
check('every link on the classic page opens (features off: no link to a page that is not there)', not links_open(page, adm), links_open(page, adm))
classic = Form()
at = page.find('value="ews31_features_save"')
classic.feed(page[page.rindex('<form method="post"', 0, at):])
classic_names = {k.split('[')[0] for k, _ in classic.data} - {'_wpnonce', '_wp_http_referer', 'action'}
nonce = re.search(r'name="action" value="ews31_features_layout">.*?name="_wfo_layout_nonce" value="([0-9a-f]+)"', page, re.S)

# ---------------------------------------------------------------- the switch
php("$u=username_exists('ftsub')?:wp_create_user('ftsub','ftsubpass','ftsub@example.com'); (new WP_User($u))->set_role('subscriber');")
sub = Session('ftsub', 'ftsubpass')
st, _, _ = post(sub, [('action', 'ews31_features_layout'), ('to', 'tabs'), ('_wfo_layout_nonce', nonce.group(1) if nonce else '')])
check('the switch: refused without the Settings permission', php("echo (int)get_option('ews_feature_features_tabs');").splitlines()[-1] == '0', st)
st, _, h = post(adm, [('action', 'ews31_features_layout'), ('to', 'tabs'), ('_wfo_layout_nonce', 'bad')])
check('...and without its nonce', php("echo (int)get_option('ews_feature_features_tabs');").splitlines()[-1] == '0', st)
st, _, h = post(adm, [('action', 'ews31_features_layout'), ('to', 'tabs'), ('_wfo_layout_nonce', nonce.group(1) if nonce else '')])
check('...switched on, back on the page, one Audit Log row', php("echo (int)get_option('ews_feature_features_tabs');").splitlines()[-1] == '1'
      and h.get('Location', '').endswith('page=ews31-features') and len(q("SELECT id FROM {p}ews_audit_log WHERE action='features_layout_update' AND details='layout=tabs'")) == 1, h.get('Location'))

# ---------------------------------------------------------------- the new layout: the same fields, a form per card
# Occasions keeps the people it names; one removed since (another suite's data) is dropped by any save, as it should be.
php("$o=get_option('ews_occasions'); if(is_array($o)){ $o['people']=[]; update_option('ews_occasions',$o,false); }")
st, page, _ = adm.req(PAGE)
c = cards(page)
check('on: the tabs, a form per card, and its files', 'role="tablist"' in page and len(c) == len(REG) - 1 and 'admin-features-tabs.js' in page and 'admin-features-tabs.css' in page, sorted(c))
check('...no classic Save at the bottom, no offer', 'wfo-savebar' not in page and 'wfo-layout-offer' not in page)
check('...and every link on it opens', not links_open(page, adm), links_open(page, adm))
wrong = {}
for key, data in c.items():
    mine = {key, 'schedule_change'} if key == 'week_lock' else {key}
    stray = sorted({k for k, _ in data if k not in ('_wpnonce', 'action') and not k.startswith('rev[') and owner(k) not in mine})
    if stray:
        wrong[key] = stray
check('each card holds only its own section\'s fields', not wrong, wrong)
tab_names = {k.split('[')[0] for d in c.values() for k, _ in d} - {'_wpnonce', 'action', 'rev'}
check('...and together exactly the classic page\'s (nothing lost; "Delete all data" now has its own card)', tab_names == classic_names | {'uninstall_present'},
      (sorted(classic_names - tab_names), sorted(tab_names - classic_names)))
one = page.count('name="_wpnonce" value="')
check('...one nonce field per card, none with an id (no duplicate ids)', one == len(c) and 'id="_wpnonce"' not in page, one)

before = snap()
changed = {}
for key, data in c.items():
    for sec in (['week_lock', 'schedule_change'] if key == 'week_lock' else [key]):
        st, r, _ = post(adm, data, section=sec, format='json')
        if st != 200 or not isinstance(r, dict) or r.get('changed'):
            changed[sec] = (st, r if not isinstance(r, dict) else {k: r.get(k) for k in ('error', 'changed', 'missing')})
check('every card posted untouched: saved, nothing changed', not changed, changed)
check('...no Audit Log row', not q("SELECT id FROM {p}ews_audit_log WHERE action='feature_setting_update'"))
def same(a, b):
    # A card saved for the first time stores its defaults in full: what was stored before is kept as it was.
    if isinstance(a, dict) and isinstance(b, dict):
        return all(k in b and same(v, b[k]) for k, v in a.items())
    return a == b or str(a) == str(b)


diff = {o: (before[o], after) for o, after in snap().items() if before[o] is not None and not same(before[o], after)}
check('...and every setting as it was', not diff, diff)

# ---------------------------------------------------------------- the summary
st, page, _ = adm.req(PAGE)
on = len(re.findall(r'class="fl-card[^"]*"[^>]*data-on="1"', page))
total = len(re.findall(r'class="fl-card[^"]*"[^>]*data-on="[01]"', page)) + (1 if re.search(r'data-section="week_lock"', page) else 0)
big = re.search(r'<div class="fl-sum-big"><span dir="ltr">(\d+) / (\d+)</span>', page)
counts = [tuple(map(int, x)) for x in re.findall(r'<span class="fl-count" dir="ltr">(\d+)/(\d+)</span>', page)]
sc_on = int(php("echo (int)get_option('ews_feature_schedule_change');").splitlines()[-1])   # inside the week lock's card
check('the summary: N of 44 sections with a switch (Ramadan working hours made it 34, dark mode 35, Pulse 36, the compact Attendance page 37, its row of days 38, My requests waiting first 39, My approvals overdue first 40, Announcements 41, the office days report 42, the employee journey 43, leave limits 44), as the cards show them; the tabs add up to it',
      big and int(big.group(2)) == 44 and int(big.group(1)) == on + sc_on and total == 44 and sum(a for a, _ in counts) == int(big.group(1)) and sum(b for _, b in counts) == 44,
      (big.groups() if big else None, counts, on, sc_on, total))

# ---------------------------------------------------------------- without JavaScript
tasks = c['tasks']
st, body, h = post(adm, [(k, v) for k, v in tasks], section='tasks')
loc = h.get('Location', '')
check('without JavaScript a Save comes back to its card', 'features_saved=1' in loc and 'section=tasks' in loc and loc.endswith('#ews-tasks'), loc)
st, page, _ = adm.req(loc.replace('http://127.0.0.1:8080', '').split('#')[0])
check('...which says Saved', re.search(r'data-section="tasks".*?<span class="fl-state is-saved"[^>]*>Saved</span>', page, re.S) is not None)
php("update_option('ews_offline_screen',array_merge((array)get_option('ews_offline_screen',[]),['enabled'=>1]),false); update_option('ews_feature_corrections',1,false);"
    "$m=new EWS_Manager_V31_1(); $r=new ReflectionMethod($m,'ensure_offline_mode_schema'); $r->setAccessible(true); $r->invoke($m);"
    "update_option('ews_offline_mode',['enabled'=>1,'max_delay_hours'=>12,'monthly_cap'=>8],false);")
cx = [(k, v) for k, v in cards(adm.req(PAGE)[1])['corrections'] if k != 'corrections_enabled']
st, body, h = post(adm, cx, section='corrections')
loc = h.get('Location', '')
check('...a save to confirm comes back to its card asking', 'features_confirm=corrections' in loc and php("echo (int)get_option('ews_feature_corrections');").splitlines()[-1] == '1', loc)
st, page, _ = adm.req(loc.replace('http://127.0.0.1:8080', '').split('#')[0])
box = re.search(r'<div class="fl-confirm-box".*?</div>', page, re.S)
check('...with what goes off, and a box to tick', box and 'Offline mode goes off too' in box.group(0) and 'name="confirm_dependents"' in box.group(0))
st, body, h = post(adm, cx + [('confirm_dependents', '1')], section='corrections')
check('...ticked: saved', 'features_saved=1' in h.get('Location', '') and php("echo (int)get_option('ews_feature_corrections');").splitlines()[-1] == '0'
      and php("echo (int)get_option('ews_offline_mode')['enabled'];").splitlines()[-1] == '0', h.get('Location'))

# ---------------------------------------------------------------- a Settings manager; keys never in the page
php("$u=username_exists('ftmgr2')?:wp_create_user('ftmgr2','ftmgr2pass','ftmgr2@example.com'); $o=new WP_User($u); $o->set_role('editor'); $o->add_cap('ews_manage_settings');")
mgr = Session('ftmgr2', 'ftmgr2pass')
st, page, _ = mgr.req(PAGE)
ro = {}
for key in ('offline_mode', 'whatsapp', 'ai_reports', 'leave_files', 'schedule_planner', 'uninstall', 'week_lock'):   # week lock: "Edit a locked week" 
    m = re.search(r'data-section="%s".*?</form>' % key, page, re.S)
    ro[key] = bool(m) and 'fieldset class="fl-ro" disabled' in m.group(0) and 'name="section"' not in m.group(0) and 'View only' in m.group(0)
check('a Settings manager (not a site administrator): admin-only cards are view-only', all(ro.values()), ro)
m = re.search(r'data-section="tasks".*?</form>', page, re.S)
check('...their own cards keep their Save', m and 'name="section" value="tasks"' in m.group(0))
php("update_option('ews_planner_gemini_key','E2E-SECRET-GEMINI',false); update_option('ews_ai_groq_key','E2E-SECRET-GROQ',false); update_option('ews_whatsapp_key','E2E-SECRET-WA',false);")
st, page, _ = adm.req(PAGE)
check('a saved key is never in the page', 'E2E-SECRET' not in page)

# ---------------------------------------------------------------- back
st, page, _ = adm.req(PAGE)
back = re.search(r'name="action" value="ews31_features_layout"><input type="hidden" name="to" value="classic">.*?name="_wfo_layout_nonce" value="([0-9a-f]+)"', page, re.S)
st, _, h = post(adm, [('action', 'ews31_features_layout'), ('to', 'classic'), ('_wfo_layout_nonce', back.group(1) if back else '')])
check('"Back to the classic layout" switches it off', php("echo (int)get_option('ews_feature_features_tabs');").splitlines()[-1] == '0' and 'wfo-savebar' in adm.req(PAGE)[1])

php("$o=json_decode(base64_decode('%s'),true); foreach($o as $k=>$v){ if($v===null)delete_option($k); else update_option($k,$v,false); }"
    "$l=json_decode('%s',true); if($l===null) delete_option('ews_feature_features_tabs'); else update_option('ews_feature_features_tabs',$l,false);"
    "require_once ABSPATH.'wp-admin/includes/user.php'; foreach(['ftsub','ftmgr2'] as $n){ $u=username_exists($n); if($u) wp_delete_user($u); }"
    % (__import__('base64').b64encode(json.dumps(ORIGINAL).encode()).decode(), LAYOUT))
check('the site is left as found', snap() == ORIGINAL)
print('%d/%d passed' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
