"""Behaviour tests for Roles & Permissions on a hosted company site, with the real tools/lockdown/wfo-lockdown.php
installed (3.32.2, docs/tasks/hosted-role-permissions.md): what the Company Admin may change takes effect, and nothing
else in the site's roles or locked settings can be changed, whichever page or forged request tries.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_lockdown_roles.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
The site's roles and the lockdown file are put back afterwards. Never run against a real site.
"""
import atexit, base64, json, os, re, shutil, subprocess, sys, threading, time, urllib.parse, urllib.request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import e2e_support  # noqa: E402
from e2e_support import WP, Session, check, php, q, results, wp, HERE  # noqa: E402

ROLES = '/wp-admin/admin.php?page=ews31-roles'
LOCKDOWN = os.path.join(os.path.dirname(HERE), 'tools', 'lockdown', 'wfo-lockdown.php')
MU = php("echo WPMU_PLUGIN_DIR;")
MUFILE = os.path.join(MU, 'wfo-lockdown.php')
TEMP = []   # small mu-plugins of this test, each under its own name (a PHP cache may keep an older file of the same name)
PREFIX = php("echo $p;")
KEY = PREFIX + 'user_roles'
USERS = {'ld_boss': 'wfo_company_admin', 'ld_sup': 'ews_supervisor', 'ld_editor': 'editor'}


def helper(code=None):
    """Puts one helper mu-plugin on the site in place of the last one; without code, takes it away."""
    for f in TEMP:
        if os.path.exists(f):
            os.remove(f)
    if code:
        TEMP.append(os.path.join(MU, 'ews-e2e-roles-%d.php' % len(TEMP)))
        open(TEMP[-1], 'w').write(code)


def stored():
    """The roles as the database holds them."""
    return json.loads(php("echo wp_json_encode(maybe_unserialize($wpdb->get_var($wpdb->prepare(\"SELECT option_value FROM {$wpdb->options} WHERE option_name=%s\",$p.'user_roles'))));"))


def caps(slug):
    c = stored()[slug]['capabilities']
    return {k: v for k, v in c.items()} if c else {}


def option(name):
    return json.loads(php("echo wp_json_encode($wpdb->get_var($wpdb->prepare(\"SELECT option_value FROM {$wpdb->options} WHERE option_name=%%s\",'%s')));" % name))


def can(login, cap):
    return php("echo user_can(get_user_by('login','%s'),'%s')?'yes':'no';" % (login, cap)) == 'yes'


def restore():
    for f in [MUFILE] + TEMP:
        if os.path.exists(f):
            os.remove(f)
    php("foreach(json_decode(base64_decode('%s'),true) as $k=>$v){if($v===null)delete_option($k);else update_option($k,unserialize(base64_decode($v)));}" % SAVED
        + "require_once ABSPATH.'wp-admin/includes/user.php';foreach(['%s'] as $l){$u=get_user_by('login',$l);if($u)wp_delete_user($u->ID);}" % "','".join(list(USERS) + ['ld_rest', 'ld_new']))


wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
SAVED = php("$o=[];foreach([$p.'user_roles','ews_role_permissions','default_role','users_can_register','ews_feature_announcements','ews_announcements_made','ews_feature_office_days','ews_office_days_made'] as $k){$v=get_option($k,null);$o[$k]=$v===null?null:base64_encode(serialize($v));}echo base64_encode(wp_json_encode($o));")
atexit.register(restore)
os.makedirs(MU, exist_ok=True)
# A site as tools/new_company.sh leaves it: the lockdown, then the Company Admin role and login.
shutil.copy(LOCKDOWN, MUFILE)
php("remove_role('wfo_company_admin'); delete_option('ews_role_permissions'); apply_filters('ews_ensure_roles',[]);")
php("wfo_lockdown_sync_role();")
php("foreach(json_decode('%s',true) as $l=>$r){$id=username_exists($l)?:wp_create_user($l,'pw-'.$l.'-1',$l.'@example.com');(new WP_User($id))->set_role($r);}" % json.dumps(USERS))
php("$wpdb->query(\"DELETE FROM {$p}ews_audit_log\");")
boss, admin = Session('ld_boss', 'pw-ld_boss-1'), Session('admin', 'admin')
DENIED = json.loads(php("echo wp_json_encode(wfo_lockdown_denied_caps());"))


def roles_form(sess):
    st, page, _ = sess.req(ROLES)
    form = [f for f in re.findall(r'<form.*?</form>', page, re.S) if 'value="ews31_roles_save"' in f]
    if not form:
        return None, {}, page
    nonce = re.search(r'name="_wpnonce" value="([^"]+)"', form[0]).group(1)
    return nonce, {k: '1' for k in re.findall(r'name="(roles\[[a-z_]+\]\[[a-z_]+\])" value="1"\s+checked', form[0])}, page


def save(sess, on=(), off=(), extra=None):
    nonce, data, _ = roles_form(sess)
    for k in off:
        data.pop('roles[%s][%s]' % k, None)
    for k in on:
        data['roles[%s][%s]' % k] = '1'
    st, qs, _ = sess.post('ews31_roles_save', _wpnonce=nonce, **data, **(extra or {}))
    return qs, sess.last_location


def others(roles):
    """Everything the company may not change: other roles whole, and the rest of the ews_ roles."""
    out = {}
    for slug, r in roles.items():
        out[slug] = [r['name'], {k: v for k, v in r['capabilities'].items() if not (slug.startswith('ews_') and k.startswith('ews_'))}]
    return out


BASE = stored()
company = BASE['wfo_company_admin']['capabilities']
check('new site: the Company Admin role is Administrator without the denied permissions',
      set(company) == {k for k, v in BASE['administrator']['capabilities'].items() if v} - set(DENIED) and 'ews_manage_roles' in company, sorted(set(company) & set(DENIED)))

# ---------------------------------------------------------------- what the company may do takes effect
nonce, ticks, page = roles_form(boss)
check('the Company Admin opens the page; no box waits', bool(nonce) and 'not in effect yet' not in page and 'did not accept' not in page)
SUP = ('ews_supervisor', 'ews_manage_tasks'), ('ews_supervisor', 'ews_view_reports')
check('before: the supervisor has View Reports and not Manage Tasks', can('ld_sup', 'ews_view_reports') and not can('ld_sup', 'ews_manage_tasks'))
qs, loc = save(boss, on=[SUP[0]], off=[SUP[1]])
check('the change is stored in the role, on and off', caps('ews_supervisor').get('ews_manage_tasks') is True and 'ews_view_reports' not in caps('ews_supervisor'), caps('ews_supervisor'))
check('...and a person in the role gets it', can('ld_sup', 'ews_manage_tasks') and not can('ld_sup', 'ews_view_reports'))
st, page, _ = boss.req(ROLES + '&roles_notice=' + qs.get('roles_notice', 'none'))
check('...the page says saved and shows no warning', qs.get('roles_notice') == 'saved' and 'saved successfully' in page and 'not in effect yet' not in page, qs)
check('nothing else in the roles moved', others(stored()) == others(BASE))
qs, _ = save(boss, on=[SUP[1]], off=[SUP[0]])
check('and back again', stored() == BASE or caps('ews_supervisor') == BASE['ews_supervisor']['capabilities'], caps('ews_supervisor'))

# ---------------------------------------------------------------- the page itself cannot be used for more
qs, _ = save(boss, extra={'roles[administrator][read]': '', 'roles[subscriber][ews_manage_roles]': '1', 'roles[wfo_company_admin][install_plugins]': '1',
                          'roles[ews_manager][install_plugins]': '1', 'roles[ews_manager][manage_options]': '1', 'roles[ews_new][ews_view_people]': '1'})
check('extra roles and permissions posted to the page change nothing', others(stored()) == others(BASE), others(stored()))

# ---------------------------------------------------------------- forged requests to WordPress's own settings form
st, page, _ = boss.req('/wp-admin/options.php')
check('the "All Settings" page is closed to the company', st == 403 and 'managed by Workforce One' in page, st)
opened = [boss.req('/wp-admin/options.php' + x, y)[0] for x, y in (('?dismiss=x', None), ('?adminhash=', None), ('', {'x': '1'}), ('?dismiss[]=new_admin_email', None))]
check('...however it is opened', opened == [403] * 4, opened)
st, body, h = boss.req('/wp-admin/options.php', {'action': 'update', 'option_page': 'writing', '_wpnonce': re.search(r'name="_wpnonce" value="([^"]+)"', boss.req('/wp-admin/options-writing.php')[1]).group(1), 'default_category': '1', 'default_post_format': '0'})
check('...an ordinary settings page still saves', st == 302 and 'settings-updated=true' in h.get('Location', ''), (st, h.get('Location')))
st, page, _ = admin.req('/wp-admin/options.php')
check('...not to the operator', st == 200 and 'name="_wpnonce"' in page, st)
# The company's own nonces for that form, as an attacker with its session would have them.
helper("<?php add_action('wp_ajax_ld_nonces',function(){echo wp_json_encode([wp_create_nonce('options-options'),wp_create_nonce('update-options'),wp_create_nonce('general-options')]);exit;});")
N = json.loads(boss.req('/wp-admin/admin-ajax.php?action=ld_nonces')[1])
helper()


def forge(names, fields, legacy=False):
    data = [('action', 'update'), ('_wpnonce', N[1] if legacy else N[0]), ('page_options', ','.join(names))] + ([] if legacy else [('option_page', 'options')]) + fields
    return boss.req('/wp-admin/options.php', urllib.parse.urlencode(data).encode())


def role_fields(name):
    return [(name + '[subscriber][name]', 'S'), (name + '[subscriber][capabilities][install_plugins]', '1'), (name + '[administrator][name]', 'A'), (name + '[administrator][capabilities][read]', '1')]


for legacy in (False, True):
    st, body, _ = forge([KEY], role_fields(KEY), legacy)
    check('a forged options.php post is refused%s' % (' (old form)' if legacy else ''), 'not in the allowed options list' in body and others(stored()) == others(BASE), st)

# The same with that door open, to test the lock behind it: a mu-plugin hands any name and value to update_option().
helper("""<?php add_action('wp_ajax_ld_update',function(){
    $n=base64_decode(wp_unslash($_POST['n']));$v=json_decode(base64_decode(wp_unslash($_POST['v'])),true);
    global $wpdb;$wpdb->suppress_errors(true);update_option($n,$v);echo 'done';exit;});
add_action('wp_ajax_ld_caps',function(){echo wp_json_encode(array_values(array_filter(array_diff(wfo_lockdown_denied_caps(),['setup_network']),'current_user_can')));exit;});""")


def update(name, value, sess=None):
    name = name if isinstance(name, bytes) else name.encode()
    st, body, _ = (sess or boss).req('/wp-admin/admin-ajax.php', {'action': 'ld_update', 'n': base64.b64encode(name).decode(), 'v': base64.b64encode(json.dumps(value).encode()).decode()})
    return body


EVIL = json.loads(json.dumps(BASE))
EVIL['subscriber']['capabilities']['install_plugins'] = True
EVIL['administrator']['capabilities'] = {'read': True}
EVIL['wfo_company_admin']['capabilities'] = dict(BASE['administrator']['capabilities'])
EVIL['ews_manager']['capabilities'].update({'install_plugins': True, 'manage_options': True, 'unfiltered_html': True, 'EWS_x': True, 'ews_a b': True, 'ews_x\n': True, 'ews_nested': {'a': 1}})
EVIL['ews_manager']['name'] = 'Boss'
EVIL['ews_hacker'] = {'name': 'H', 'capabilities': {'ews_manage_roles': True, 'install_plugins': True}}
del EVIL['editor'], EVIL['ews_foreman']
check('...that door works for the test itself', update('ld_probe', 'x') == 'done' and option('ld_probe') == 'x')
php("delete_option('ld_probe');")
update(KEY, EVIL)
now = stored()
check('writing the roles directly: only ews_ permissions of ews_ roles could change', others(now) == others(BASE) and set(now) == set(BASE), {k: v for k, v in others(now).items() if others(BASE).get(k) != v})
check('...a malformed permission name or value is not stored', set(now['ews_manager']['capabilities']) == set(BASE['ews_manager']['capabilities']), sorted(set(now['ews_manager']['capabilities']) - set(BASE['ews_manager']['capabilities'])))
for label, v in (('null', None), ('text', 'x'), ('an empty list', []), ('roles as text', {'ews_manager': 'x', 'administrator': 'x'}), ('permissions missing', {'ews_manager': {'name': 'x'}}), ('permissions as text', {'ews_manager': {'capabilities': 'x'}})):
    update(KEY, v)
    check('a malformed value (%s) removes nothing' % label, stored() == BASE)
ZW = '\u200b'
VARIANTS = {'other letters': KEY.upper(), 'one other letter': KEY[:-1] + 'S', 'an accent': KEY.replace('u', 'ü', 1), 'an invisible character': KEY + ZW, 'one inside': KEY.replace('_', '_' + ZW, 1),
            'cut by the database at 191': KEY + ZW * (191 - len(KEY)) + 'x', 'spaces around': '  ' + KEY + ' ', 'a control character': KEY + '\x01', 'a zero byte inside': KEY + '\x01\x00\x01',
            'invalid bytes': KEY.encode() + b'\xff\xc3'}
for label, name in VARIANTS.items():
    update(name, EVIL)
    left = stored()
    check('the roles under another spelling (%s) are not written' % label, isinstance(left, dict) and others(left) == others(BASE) and set(left) == set(BASE))
site = option('siteurl')
for name in ('default_role', 'Default_Role', 'dëfault_role', 'default_role' + ZW * 179 + 'x'):
    update(name, 'wfo_company_admin')
for name in ('users_can_register', 'USERS_CAN_REGISTER', 'siteurl', 'SiteURL', 'Active_Plugins', 'Stylesheet'):
    update(name, '1')
check('the other locked settings are not written under any spelling', option('default_role') == 'subscriber' and option('users_can_register') in ('0', '', None) and option('siteurl') == site
      and 'workforce-one' in option('active_plugins') and option('stylesheet') != '1', [option('default_role'), option('users_can_register'), option('siteurl')])
update('blogdescription', 'Our company')
check('an ordinary setting still saves', option('blogdescription') == 'Our company')
update(KEY, EVIL, admin)
check('the operator can write the roles', 'ews_hacker' in stored())
php("update_option($p.'user_roles',json_decode(base64_decode('%s'),true));" % base64.b64encode(json.dumps(BASE).encode()).decode())
check('...and they are back for the rest of the test', stored() == BASE)

# ---------------------------------------------------------------- people: no Administrator, no denied permission through another role
editor = Session('ld_editor', 'pw-ld_editor-1')
check('an Editor made by the company has none of the denied permissions', json.loads(editor.req('/wp-admin/admin-ajax.php?action=ld_caps')[1]) == [] and not can('ld_editor', 'unfiltered_html') and can('ld_editor', 'edit_others_posts'))
# setup_network is left out: on a single site WordPress asks for manage_options instead, and the page needs WP_ALLOW_MULTISITE in wp-config.php.
mine = boss.req('/wp-admin/admin-ajax.php?action=ld_caps')[1]
kept = json.loads(admin.req('/wp-admin/admin-ajax.php?action=ld_caps')[1])
check('the Company Admin has none of them; the operator keeps them', json.loads(mine) == [] and {'install_plugins', 'unfiltered_html', 'edit_themes'} <= set(kept), (mine, kept))
helper()
helper("<?php add_action('wp_ajax_ld_rest',function(){echo wp_create_nonce('wp_rest');exit;});")
rest = boss.req('/wp-admin/admin-ajax.php?action=ld_rest')[1].strip()
helper()
for role in ('administrator', 'ews_employee'):
    st, body, _ = boss.req('/?rest_route=/wp/v2/users&_wpnonce=' + rest, {'username': 'ld_rest', 'email': 'ld_rest@example.com', 'password': 'Ld-rest-pass-1', 'roles[]': role})
    got = php("$u=get_user_by('login','ld_rest');echo $u?implode(',',$u->roles):'none';")
    check('REST: a new user as %s' % role, got == ('none' if role == 'administrator' else 'ews_employee'), (st, got, body[:200]))

# ---------------------------------------------------------------- switching a feature on gives its default permissions
php("delete_option('ews_feature_office_days');delete_option('ews_office_days_made');$m=get_option('ews_role_permissions');foreach($m as $r=>$c)foreach($c as $k=>$x)if(strpos($k,'office_days')!==false)unset($m[$r][$k]);update_option('ews_role_permissions',$m,false);"
    + "foreach(wp_roles()->role_objects as $s=>$r)if(strpos($s,'ews_')===0)foreach(['ews_office_days_team','ews_office_days_all'] as $k)$r->remove_cap($k);")


def office_days_given():
    """The office days permissions the plugin's own roles hold."""
    return sorted(k for s, r in stored().items() if s.startswith('ews_') for k in r['capabilities'] if 'office_days' in k)


before = office_days_given()   # an earlier suite may have turned the report on
helper("<?php add_action('wp_ajax_ld_feature',function(){$m=new EWS_Manager_V31_1();$f=new ReflectionMethod($m,'office_days_features_save');$f->setAccessible(true);$f->invoke($m,true);exit;});")
boss.req('/wp-admin/admin-ajax.php?action=ld_feature')
helper()
given = office_days_given()
check('the Company Admin switches a feature on: the roles get its default permissions', before == [] and bool(given), (before, given))
check('...and nothing else moved', others(stored()) == others(BASE))

# ---------------------------------------------------------------- two people save at once, on a server that really runs them side by side
env = {**os.environ, 'PHP_CLI_SERVER_WORKERS': '6'}
server = subprocess.Popen(['php', '-S', '127.0.0.1:8082', '-t', php('echo ABSPATH;'), os.path.join(HERE, 'router.php')], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
atexit.register(lambda: server.poll() is None and os.killpg(server.pid, 15))
for _ in range(50):
    try:
        urllib.request.urlopen('http://127.0.0.1:8082/wp-login.php').read()
        break
    except OSError:
        time.sleep(0.2)
home, e2e_support.B = e2e_support.B, 'http://127.0.0.1:8082'
people = [Session('ld_boss', 'pw-ld_boss-1') for _ in range(4)]
FOUR = ('ews_view_people', 'ews_view_reports', 'ews_manage_tasks', 'ews_view_audit_log')
wrong = []
for rnd in range(6):
    forms = [roles_form(p)[:2] for p in people]
    out = {}

    def one(i):
        nonce, data = forms[i]
        data = {k: v for k, v in data.items() if not k.startswith('roles[ews_foreman]')}
        data['roles[ews_foreman][%s]' % FOUR[i]] = '1'
        out[i] = people[i].post('ews31_roles_save', _wpnonce=nonce, **data)[1]
    ts = [threading.Thread(target=one, args=(i,)) for i in range(4)]
    [t.start() for t in ts]
    [t.join() for t in ts]
    held = {k for k in caps('ews_foreman') if k.startswith('ews_')}
    kept = {k for k, v in json.loads(php("echo wp_json_encode(get_option('ews_role_permissions')['ews_foreman']);")).items() if v}
    if [o.get('roles_notice') for o in out.values()] != ['saved'] * 4 or len(held & set(FOUR)) != 1 or not held <= set(FOUR) or kept != held or others(stored()) != others(BASE):
        wrong.append((out, held, kept))
e2e_support.B = home
os.killpg(server.pid, 15)
check('four saves at the same moment, six times: each is told "saved", the last one is in the role whole, and it is what is remembered', not wrong, wrong[:1])
save(boss, on=[('ews_foreman', 'ews_dw_foreman')], off=[('ews_foreman', c) for c in FOUR])

# ---------------------------------------------------------------- a site that refuses the change (the old lockdown): the page says so
before = caps('ews_supervisor')
helper("<?php add_filter('pre_update_option_%s',function($v,$old){return defined('WP_CLI')?$v:$old;},1,2);add_filter('pre_update_option',function($v,$o,$old){return !defined('WP_CLI')&&$o==='%s'?$old:$v;},PHP_INT_MAX,3);" % (KEY, KEY))
qs, loc = save(boss, on=[SUP[0]])
st, page, _ = boss.req(loc[loc.index('/wp-admin'):])
check('a refused change is not "saved"', 'roles_notice' not in qs and 'saved successfully' not in page and caps('ews_supervisor') == before, qs)
check('...the page names it', 'did not accept these changes' in page and 'EWS Supervisor: Manage Tasks.' in page, page[page.find('notice-error'):][:400])
check('...the box shows what the role has', 'roles[ews_supervisor][ews_manage_tasks]' not in roles_form(boss)[1])
row = q("SELECT description FROM {p}ews_audit_log WHERE action='roles_permissions_update' ORDER BY id DESC LIMIT 1") if q("SHOW COLUMNS FROM {p}ews_audit_log LIKE 'description'") else q("SELECT * FROM {p}ews_audit_log WHERE action='roles_permissions_update' ORDER BY id DESC LIMIT 1")
check('...and the Audit Log says it', 'not applied' in json.dumps(row) and 'ews_supervisor.ews_manage_tasks' in json.dumps(row), row)
helper()
st, page, _ = boss.req(ROLES + '&roles_refused=' + urllib.parse.quote('ews_manager.<b>x</b>,administrator.read,x'))
check('a made-up address shows no message', 'did not accept' not in page)

# The lock is held by something else: a save says so and changes nothing; an update still goes through.
holder = subprocess.Popen(WP + ['eval', "global $wpdb;$m=new EWS_Manager_V31_1();$f=new ReflectionMethod($m,'ews_with_lock');$f->setAccessible(true);$f->invoke($m,'roles',function(){echo 'held';@ob_flush();flush();fgets(STDIN);});"], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
holder.stdout.read(4)
was = stored()
php("$m=get_option('ews_role_permissions');$m['ews_supervisor']['ews_manage_tasks']=true;update_option('ews_role_permissions',$m,false);")
qs, loc = save(boss, on=[('ews_foreman', 'ews_view_people')])
check('someone else holds the lock: the page says to try again, nothing is changed', qs.get('roles_error') == 'busy' and stored() == was and 'Please try again' in boss.req(loc[loc.index('/wp-admin'):])[1], qs)
left = php("echo wp_json_encode(apply_filters('ews_ensure_roles',null));")
check('...an update applies the roles anyway', left == '[]' and caps('ews_supervisor').get('ews_manage_tasks') is True, left)
holder.communicate('\n', timeout=20)
save(boss, off=[('ews_supervisor', 'ews_manage_tasks')])

# A role an administrator deleted: no false message, and only what someone changes in it is refused.
R0 = php("$r=get_option($p.'user_roles');echo base64_encode(serialize($r));remove_role('ews_foreman');")
st, page, _ = boss.req(ROLES)
qs, _ = save(boss)
check('a deleted role: no warning, and a save is "saved"', 'not in effect yet' not in page and qs.get('roles_notice') == 'saved', qs)
qs, _ = save(boss, on=[('ews_foreman', 'ews_view_people')])
check('...a box changed in it is named', qs.get('roles_refused') == 'ews_foreman.ews_view_people' and 'ews_foreman' not in stored(), qs)
php("update_option($p.'user_roles',unserialize(base64_decode('%s')));" % R0)

# ---------------------------------------------------------------- a site from before this release, and tools/update_company.sh's step
php("$m=get_option('ews_role_permissions');$m['ews_supervisor']['ews_manage_tasks']=true;update_option('ews_role_permissions',$m,false);")   # "saved" then, never applied
st, page, _ = boss.req(ROLES)
check('a choice that never took effect is pointed out', 'not in effect yet: EWS Supervisor: Manage Tasks.' in page, page[page.find('notice-warning'):][:300])
php("$r=get_option($p.'user_roles');unset($r['ews_foreman'],$r['administrator']['capabilities']['ews_manage_hr_letters']);$r['wfo_company_admin']['capabilities']=['read'=>true];update_option($p.'user_roles',$r);update_option('wfo_lockdown_role_signature','stale');"
    "")   # as if a visitor's request had run the upgrade that added a role and a permission
boss.req('/')
check('an ordinary visit does not write the roles', 'ews_foreman' not in stored())
sh = open(os.path.join(os.path.dirname(HERE), 'tools', 'update_company.sh')).read()
steps = re.findall(r"wpc eval '([^']+)'", sh)
check('the update script refreshes the roles, then the Company Admin', steps[-2:] == ['exit(apply_filters("ews_ensure_roles",[])===[]?0:1);', 'wfo_lockdown_sync_role();'], steps)
for s in steps[-2:]:
    php(s)
now = stored()
check('...the missing role and permission are there', 'ews_dw_foreman' in now.get('ews_foreman', {}).get('capabilities', {}) and now['administrator']['capabilities'].get('ews_manage_hr_letters') is True)
check('...the Company Admin role follows', now['wfo_company_admin']['capabilities'] == company, set(company) ^ set(now['wfo_company_admin']['capabilities']))
check('...and the choice saved before is in effect', can('ld_sup', 'ews_manage_tasks'))
st, page, _ = boss.req(ROLES)
check('...the page has nothing to point out', 'not in effect yet' not in page)

# ---------------------------------------------------------------- archived (3.31.230, 3.32.9): the Company Admin has manage_options, so counts as an administrator
gone = json.loads(php("""$m=new EWS_Manager_V31_1();$r=new ReflectionMethod($m,'services');$r->setAccessible(true);$s=$r->invoke($m)->employees();$out=[];
    foreach(['ld_boss','ld_sup'] as $l){$u=(int)get_user_by('login',$l)->ID;$wpdb->insert($p.'ews_employees',['name'=>'Left '.$l,'domain_name'=>$l,'email'=>$l.'@example.com','wp_user_id'=>$u,'active'=>1,'attendance_enabled'=>1]);
        $id=(int)$wpdb->insert_id;$s->archive($id,(object)['active'=>'1','wp_user_id'=>(string)$u],current_time('Y-m-d'));$out[$l]=[(int)$wpdb->get_var("SELECT active FROM {$p}ews_employees WHERE id=$id"),(string)$wpdb->get_var("SELECT action FROM {$p}ews_audit_log WHERE action LIKE 'employee_access%' AND entity_id=$id ORDER BY id DESC LIMIT 1")];}
    echo wp_json_encode($out);""").splitlines()[-1])
check('archived, the Company Admin keeps their access, and the Audit Log says so', gone['ld_boss'] == [0, 'employee_access_kept'] and boss.req(ROLES)[0] == 200, gone)
check('...anyone else of the company is closed out, and keeps the role', gone['ld_sup'] == [0, 'employee_access_ended'] and not can('ld_sup', 'ews_manage_tasks') and 'ews_manage_tasks' in caps('ews_supervisor'), gone)
php("$wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name IN ('ld_boss','ld_sup')\");")

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
