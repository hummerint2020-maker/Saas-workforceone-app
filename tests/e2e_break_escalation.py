"""Behaviour tests for "Long-break alerts reach the company admin" (3.31.199, docs/tasks/employee-accounts.md §2b).

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_break_escalation.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site.
"""
import atexit, json, os, re, sys, urllib.parse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results, wp, HERE  # noqa: E402
from e2e_features_forms import Form  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-features'
MU = None


def users():
    """The company admin (role wfo_company_admin, as the lockdown mu-plugin makes it), a second Administrator standing for
    the operator's support account, and an EWS Manager."""
    return json.loads(php(r"""
        if(!get_role('wfo_company_admin'))add_role('wfo_company_admin','Company Admin',get_role('administrator')->capabilities);
        $o=[];
        foreach(['e2e_boss'=>'wfo_company_admin','e2e_operator'=>'administrator','e2e_mgr'=>'ews_manager'] as $login=>$role){
            $id=username_exists($login)?:wp_create_user($login,'pw-'.$login.'-1',$login.'@example.com');
            (new WP_User($id))->set_role($role); $o[$login]=(int)$id;
        }
        $o['admin']=(int)username_exists('admin');
        echo wp_json_encode($o);"""))


def open_break():
    """A break that has run past the alert limit, with its alert not sent yet; returns its id."""
    return int(php(r"""
        $wpdb->query("DELETE FROM {$p}ews_break_sessions"); $wpdb->query("DELETE FROM {$p}ews_notifications");
        $e=$wpdb->get_row("SELECT id,wp_user_id FROM {$p}ews_employees WHERE domain_name='emp1'");
        $wpdb->insert($p.'ews_break_sessions',['employee_id'=>$e->id,'user_id'=>$e->wp_user_id,'work_date'=>current_time('Y-m-d'),
            'start_at'=>date('Y-m-d H:i:s',current_time('timestamp')-3600),'status'=>'Open']);
        echo (int)$wpdb->insert_id;"""))


def alerted(bid):
    php("do_action('ews_break_manager_escalation',%d);" % bid)
    return sorted(int(r['user_id']) for r in q("SELECT user_id FROM {p}ews_notifications WHERE title='Extended Break Alert'"))


def hosted(on):
    """The lockdown mu-plugin defines WFO_LOCKDOWN_VERSION on a hosted site; a stand-in that defines only the constant."""
    mu = php("echo WPMU_PLUGIN_DIR;") + '/ews-e2e-hosted.php'
    if on:
        os.makedirs(os.path.dirname(mu), exist_ok=True)
        open(mu, 'w').write("<?php if(!defined('WFO_LOCKDOWN_VERSION'))define('WFO_LOCKDOWN_VERSION','e2e');\n")
    elif os.path.exists(mu):
        os.remove(mu)


def restore():
    hosted(False)
    php("update_option('ews_feature_breaks',%s,false);" % json.dumps(BREAKS)
        + ("remove_role('wfo_company_admin');" if not HAD_ROLE else '')
        + "delete_option('ews_feature_break_escalation_company_admin'); delete_option('ews_feature_features_tabs');"
        "foreach(['e2e_boss','e2e_operator','e2e_mgr'] as $l){$u=get_user_by('login',$l);if($u){require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user($u->ID);}}")


wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
BREAKS = json.loads(php("echo wp_json_encode(get_option('ews_feature_breaks',0));") or '0')
HAD_ROLE = php("echo get_role('wfo_company_admin')?1:0;") == '1'
atexit.register(restore)
php("update_option('ews_feature_breaks',1,false); delete_option('ews_feature_break_escalation_company_admin');"
    "$wpdb->query(\"DELETE FROM {$p}ews_audit_log\");")
U = users()

# Off (the default): managers and every Administrator, the company admin not; hosted or not makes no difference.
hosted(True)
got = alerted(open_break())
check('off: the alert goes to the manager and every Administrator, as before', {U['e2e_mgr'], U['e2e_operator'], U['admin']} <= set(got), got)
check('off: the company admin gets nothing, as before', U['e2e_boss'] not in got, got)

# The switch on the page, off; saving it on writes the option and the Audit Log.
adm = Session('admin', 'admin')
st, page, _ = adm.req(PAGE)
m = re.search(r'<input[^>]*name="break_escalation_admin_enabled"[^>]*>', page)
check('the switch is on the Feature Configuration page, off', st == 200 and m and 'checked' not in m.group(0), (st, m and m.group(0)))
php("update_option('ews_feature_break_escalation_company_admin',1,false);")

# On, hosted: the company admin and the manager; the operator and the other Administrators are left out.
got = alerted(open_break())
check('on, hosted: the company admin and the manager get the alert', {U['e2e_mgr'], U['e2e_boss']} <= set(got), got)
check('on, hosted: no Administrator (the support account) gets it', U['e2e_operator'] not in got and U['admin'] not in got, got)
HOSTED_GOT = got
php("(new WP_User(%d))->add_role('ews_manager');" % U['e2e_operator'])
got = alerted(open_break())
check('on, hosted: an Administrator who is also a manager is still left out', U['e2e_operator'] not in got, got)
php("(new WP_User(%d))->remove_role('ews_manager');" % U['e2e_operator'])

# On, not hosted: the company admin is added and the Administrators stay.
hosted(False)
got = alerted(open_break())
check('on, not hosted: the company admin is added, the Administrators stay', {U['e2e_mgr'], U['e2e_boss'], U['e2e_operator'], U['admin']} <= set(got), got)
admins = [int(x) for x in json.loads(php("echo wp_json_encode(get_users(['role'=>'administrator','fields'=>'ID']));"))]
check('...(and while hosted none of the site\'s Administrators got it)', not (set(HOSTED_GOT) & set(admins)), (HOSTED_GOT, admins))

# One alert per break: the cron event running twice sends nothing more.
bid = open_break()
alerted(bid)
got = alerted(bid)
check('a second run of the same break sends nothing more', len(got) == len(set(got)), got)

# The page shows it on; saving the page with it off writes the option and the Audit Log.
st, page, _ = adm.req(PAGE)
m = re.search(r'<input[^>]*name="break_escalation_admin_enabled"[^>]*>', page)
check('the page shows the switch on', m and 'checked' in m.group(0), m and m.group(0))
# Saved from the tabs layout's Break Management card, as a browser sends it, with the new switch unticked.
php("update_option('ews_feature_features_tabs',1,false);")
st, page, _ = adm.req(PAGE)
mm = re.search(r'<form method="post"[^>]*class="fl-card[^"]*"[^>]*data-section="breaks"', page)
f = Form()
f.feed(page[mm.start():page.index('</form>', mm.start()) + 7] if mm else '')
data = [(k, v) for k, v in f.data if k != 'break_escalation_admin_enabled']
check('the Break Management card carries the new switch', any(k == 'break_escalation_admin_present' for k, _ in data), data)
st, _, h = adm.req('/wp-admin/admin-post.php', urllib.parse.urlencode(data).encode())
php("delete_option('ews_feature_features_tabs');")
check('saving the page with the switch off turns it off', st in (301, 302, 303) and json.loads(php("echo wp_json_encode((int)get_option('ews_feature_break_escalation_company_admin'));")) == 0, (st, h.get('Location')))
rows = q("SELECT action,details FROM {p}ews_audit_log WHERE action='break_escalation_admin_feature_update'")
check('turning it off is in the Audit Log', len(rows) == 1 and rows[0]['details'].startswith('disabled'), rows)

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
