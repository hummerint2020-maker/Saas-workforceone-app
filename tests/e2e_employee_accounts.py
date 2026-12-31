"""Behaviour tests for employee accounts by invitation (3.31.200, docs/tasks/employee-accounts.md §2a).

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_employee_accounts.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site. Mail is kept in a file, never sent.
"""
import atexit, json, os, re, sys, urllib.parse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results, wp, HERE  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-employees'
POST = '/wp-admin/admin-post.php'
MU = php("echo WPMU_PLUGIN_DIR;")
MAIL = MU + '/ews-e2e-accounts-mail.txt'
FAIL = MU + '/ews-e2e-accounts-mail-fail.txt'
LOGINS = ['acc_mgr', 'exist1', 'ahmed.samir', 'pw.user', 'linked.other', 'karim.f', 'karim.f2', 'sara.h', 'race.one', 'typo.user', 'road.leave', 'gone.link']
JOURNEY_GONE = ("foreach(['ews_feature_journey','ews_journey_made'] as $o)delete_option($o);wp_clear_scheduled_hook('ews_journey_tick');"
                "foreach(['ews_journey_list','ews_journeys','ews_journey_steps'] as $t)$wpdb->query(\"DROP TABLE IF EXISTS {$p}$t\");")


def setup_mail():
    os.makedirs(MU, exist_ok=True)
    open(MU + '/ews-e2e-accounts-mail.php', 'w').write(
        "<?php add_filter('pre_wp_mail',function($n,$a){"
        "if(file_exists(__DIR__.'/ews-e2e-accounts-mail-fail.txt'))return false;"
        "file_put_contents(__DIR__.'/ews-e2e-accounts-mail.txt',wp_json_encode(['to'=>$a['to'],'subject'=>$a['subject'],'message'=>$a['message']]).\"\\n\",FILE_APPEND|LOCK_EX);"
        "return true;},10,2);\n")
    for f in (MAIL, FAIL):
        if os.path.exists(f):
            os.remove(f)


def mails():
    return [json.loads(l) for l in open(MAIL)] if os.path.exists(MAIL) else []


def restore():
    for f in (MU + '/ews-e2e-accounts-mail.php', MAIL, FAIL):
        if os.path.exists(f):
            os.remove(f)
    php(JOURNEY_GONE)
    php("delete_option('ews_feature_employee_accounts'); require_once ABSPATH.'wp-admin/includes/user.php';"
        "foreach(%s as $l){$u=get_user_by('login',$l);if($u)wp_delete_user($u->ID);}"
        "foreach(['ahmed.s@nile.example','pw@nile.example','karim.f@nile.example','sara.h@nile.example','typo@nile.exmaple','fixed@nile.example','road.leave@nile.example','gone.link@nile.example'] as $e){$u=get_user_by('email',$e);if($u)wp_delete_user($u->ID);}"
        % json.dumps(LOGINS).replace('[', 'array(').replace(']', ')'))


def form_nonce(sess, action):
    st, page, _ = sess.req(PAGE)
    for f in re.findall(r'<form.*?</form>', page, re.S):
        if 'name="action" value="%s"' % action in f:
            m = re.search(r'name="_wpnonce" value="([^"]+)"', f)
            if m:
                return m.group(1), page
    return None, page


def add(sess, **fields):
    n, _ = form_nonce(sess, 'ews31_employee_save')
    data = {'action': 'ews31_employee_save', '_wpnonce': n or 'x', 'name': 'Ahmed Samir', 'domain_name': 'ahmed.s', 'email': 'ahmed.s@nile.example',
            'attendance_enabled': 1, **fields}
    st, body, h = sess.req(POST, urllib.parse.urlencode({k: v for k, v in data.items() if v is not None}).encode())
    loc = h.get('Location', '')
    m = re.search(r'employee_(notice|error)=([a-z_]+)', loc)
    return (m.group(1), m.group(2)) if m else ('status', str(st) + ' ' + re.sub(r'<[^>]+>', ' ', body)[:120].strip())


def invite(sess, eid, nonce=None):
    if nonce is None:
        _, page = form_nonce(sess, 'ews31_employee_save')
        m = re.search(r'<form id="ews-invite-%d".*?name="_wpnonce" value="([^"]+)"' % eid, page, re.S)
        nonce = m.group(1) if m else 'missing'
    st, body, h = sess.req(POST, urllib.parse.urlencode({'action': 'ews_employee_invite', 'employee_id': eid, '_wpnonce': nonce}).encode())
    loc = h.get('Location', '')
    m = re.search(r'employee_(notice|error)=([a-z_]+)', loc)
    return (m.group(1), m.group(2)) if m else ('status', str(st) + ' ' + re.sub(r'\s+', ' ', re.sub(r'<style.*?</style>|<[^>]+>', ' ', body, flags=re.S))[:200].strip())


def emp(domain):
    r = q("SELECT id,wp_user_id,active FROM {p}ews_employees WHERE domain_name='%s'" % domain)
    return r[0] if r else None


def user(login):
    return json.loads(php("$u=get_user_by('login','%s'); echo wp_json_encode($u?['id'=>$u->ID,'email'=>$u->user_email,'roles'=>array_values($u->roles),'key'=>$u->user_activation_key,'invite'=>get_user_meta($u->ID,'ews_invite',true)]:null);" % login))


def link_of(mail):
    m = re.search(r'(http\S+action=rp\S+)', mail['message'])
    return m.group(1) if m else ''


def key_ok(url):
    p = urllib.parse.parse_qs(urllib.parse.urlparse(url).query)
    k, login = p.get('key', [''])[0], p.get('login', [''])[0]
    return php("$r=check_password_reset_key('%s','%s'); echo is_wp_error($r)?'no':'yes';" % (k.replace("'", ''), login.replace("'", ''))) == 'yes'


def audit(action):
    return q("SELECT details FROM {p}ews_audit_log WHERE action='%s' ORDER BY id" % action)


atexit.register(restore)
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
restore()
setup_mail()
php("delete_option('ews_feature_employee_accounts'); $wpdb->query(\"DELETE FROM {$p}ews_audit_log\");"
    "$wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name<>'emp1'\");")
adm = Session('admin', 'admin')

# ------------------------------------------------------------------ off (the default): exactly as before
_, page = form_nonce(adm, 'ews31_employee_save')
check('off: the Add form has no account choice, and the old user field', 'name="account_mode"' not in page and 'name="wp_user_ref"' in page and 'ews-invite-' not in page)
r = add(adm, account_mode='invite', account_login='ahmed.samir', domain_name='off.one', email='off.one@nile.example')
check('off: an account choice sent anyway is ignored (added, no user made)', r == ('notice', 'added') and emp('off.one') and int(emp('off.one')['wp_user_id']) == 0 and user('ahmed.samir') is None, (r, emp('off.one')))
r = invite(adm, int(emp('off.one')['id']), nonce='x')
check('off: the invitation action answers Access denied', r[0] == 'status' and 'Access denied' in r[1], r)
check('off: no mail', mails() == [], mails())

# ------------------------------------------------------------------ on
php("update_option('ews_feature_employee_accounts',1,false);")
_, page = form_nonce(adm, 'ews31_employee_save')
check('on: the Add form offers the four choices, invitation first', all('name="account_mode" value="%s"' % m in page for m in ('invite', 'password', 'existing', 'none'))
      and re.search(r'value="invite" checked', page) is not None)

r = add(adm, account_mode='invite', account_login='ahmed.samir')
u = user('ahmed.samir')
e = emp('ahmed.s')
check('invite: added, and the invitation sent', r == ('notice', 'invite_sent'), r)
check('...a new user with the login, the email and the EWS Employee role, linked to the employee',
      u and u['email'] == 'ahmed.s@nile.example' and u['roles'] == ['ews_employee'] and e and int(e['wp_user_id']) == u['id'], (u, e))
m = mails()
check('...one email to them, with their login and a set-password link', len(m) == 1 and m[0]['to'] == 'ahmed.s@nile.example' and 'ahmed.samir' in m[0]['message'] and link_of(m[0]) != '', m)
first_link = link_of(m[0]) if m else ''
check('...the link works', key_ok(first_link))
check('...the Audit Log has the invitation', len(audit('employee_invite_sent')) == 1, audit('employee_invite_sent'))
_, page = form_nonce(adm, 'ews31_employee_save')
check('...the list shows "Invitation sent" with Resend', 'data-account="sent"' in page and 'form="ews-invite-%s"' % e['id'] in page)

r = invite(adm, int(e['id']))
check('resend at once: refused (a minute between sends)', r == ('error', 'invite_too_soon'), r)
php("$u=get_user_by('login','ahmed.samir'); $i=get_user_meta($u->ID,'ews_invite',true); $i['sent_at']-=61; update_user_meta($u->ID,'ews_invite',$i);")
r = invite(adm, int(e['id']))
m = mails()
check('resend a minute later: sent, the new link works and the old one no longer does', r == ('notice', 'invite_sent') and len(m) == 2 and key_ok(link_of(m[1])) and not key_ok(first_link), (r, len(m)))
php("$u=get_user_by('login','ahmed.samir'); $i=get_user_meta($u->ID,'ews_invite',true); $i['sent_at']-=61; $i['sends_today']=5; update_user_meta($u->ID,'ews_invite',$i);")
r = invite(adm, int(e['id']))
check('five sends a day: the sixth is refused', r == ('error', 'invite_daily_cap'), r)
r = invite(adm, int(e['id']), nonce='bad-nonce')
check('a forged or old form (bad nonce) changes nothing', r[0] == 'status' and len(mails()) == 2, r)

# They set their password through WordPress: the invitation is accepted.
php("$u=get_user_by('login','ahmed.samir'); reset_password($u,'a very long password 1');")
u = user('ahmed.samir')
check('setting the password accepts the invitation (once, in the Audit Log)', u['invite'].get('accepted_at') and len(audit('employee_invite_accepted')) == 1, u)
php("$u=get_user_by('login','ahmed.samir'); $i=get_user_meta($u->ID,'ews_invite',true); $i['sends_today']=0; $i['sent_at']=0; update_user_meta($u->ID,'ews_invite',$i);")
r = invite(adm, int(e['id']))
check('...then no more invitations', r == ('error', 'invite_accepted'), r)
_, page = form_nonce(adm, 'ews31_employee_save')
check('...and the list shows Accepted, without a button', 'data-account="accepted"' in page and 'form="ews-invite-%s"' % e['id'] not in page)

# A password given now.
r = add(adm, account_mode='password', account_login='pw.user', account_password='short', domain_name='pw.user', email='pw@nile.example')
check('password: too weak is refused, and nothing is made', r == ('error', 'password_weak') and user('pw.user') is None and emp('pw.user') is None, r)
secret = 'correct horse battery 9'
before = len(mails())
r = add(adm, account_mode='password', account_login='pw.user', account_password=secret, domain_name='pw.user', email='pw@nile.example')
u = user('pw.user')
check('password: added with the user, no email', r == ('notice', 'added') and u and int(emp('pw.user')['wp_user_id']) == u['id'] and len(mails()) == before, r)
check('...the password works', php("$u=get_user_by('login','pw.user'); echo wp_check_password('%s',$u->user_pass,$u->ID)?'y':'n';" % secret) == 'y')
leak = php("global $wpdb; echo (int)$wpdb->get_var($wpdb->prepare(\"SELECT COUNT(*) FROM {$wpdb->prefix}ews_audit_log WHERE details LIKE %%s\",'%%'.$wpdb->esc_like('%s').'%%')) + (int)$wpdb->get_var($wpdb->prepare(\"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %%s\",'%%'.$wpdb->esc_like('%s').'%%'));" % (secret, secret))
check('...and it is nowhere in the Audit Log or the options', leak == '0', leak)

# Emails and logins that cannot make a new account.
r = add(adm, account_mode='invite', account_login='ahmed.samir', domain_name='dup.login', email='dup.login@nile.example')
check('a login name already taken: refused', r == ('error', 'login_taken'), r)
r = add(adm, account_mode='invite', account_login='No Good', domain_name='bad.login', email='bad.login@nile.example')
check('a bad login name: refused', r == ('error', 'login_bad'), r)
php("if(!username_exists('exist1'))wp_create_user('exist1','pw-exist1-long','exist1@nile.example'); (new WP_User(get_user_by('login','exist1')->ID))->set_role('subscriber');")
r = add(adm, account_mode='invite', account_login='exist.two', domain_name='exist1', email='exist1@nile.example')
check('an email of an existing user: refused without the tick', r == ('error', 'email_exists_unlinked') and emp('exist1') is None, r)
before = len(mails())
r = add(adm, account_mode='invite', account_login='', account_link_existing=1, domain_name='exist1', email='exist1@nile.example')
u = user('exist1')
check('...with the tick: linked to that user, whose role is not changed, and no email', r == ('notice', 'linked_existing') and int(emp('exist1')['wp_user_id']) == u['id'] and u['roles'] == ['subscriber'] and len(mails()) == before, (r, u))
r = add(adm, account_mode='invite', account_login='', account_link_existing=1, domain_name='exist.again', email='exist1@nile.example')
check('an email whose user is another employee\'s: refused', r == ('error', 'email_user_taken'), r)
r = add(adm, account_mode='invite', account_login='', account_link_existing=1, domain_name='op.mail', email='ci@example.com')
check('the Administrator\'s (support account\'s) email: refused', r == ('error', 'email_operator') and emp('op.mail') is None, r)

# No account yet, then "Send invitation" from the list.
r = add(adm, account_mode='none', domain_name='karim.f', email='karim.f@nile.example', name='Karim Fathy')
k = emp('karim.f')
check('no account yet: added unlinked', r == ('notice', 'added') and int(k['wp_user_id']) == 0, r)
_, page = form_nonce(adm, 'ews31_employee_save')
check('...the list offers Send invitation', 'data-account="none"' in page and 'form="ews-invite-%s"' % k['id'] in page)
r = invite(adm, int(k['id']))
u = user('karim.f')
check('...sending it makes the user from the email and links it', r == ('notice', 'invite_sent') and u and int(emp('karim.f')['wp_user_id']) == u['id'] and mails()[-1]['to'] == 'karim.f@nile.example', (r, u))

# The mail fails: the employee stays, and the admin is told to resend.
open(FAIL, 'w').write('1')
r = add(adm, account_mode='invite', account_login='sara.h', domain_name='sara.h', email='sara.h@nile.example', name='Sara Hassan')
check('mail fails: the employee and the user stay, the notice says to resend, the Audit Log says it failed',
      r == ('notice', 'invite_failed') and emp('sara.h') and user('sara.h') and len(audit('employee_invite_failed')) == 1, r)
os.remove(FAIL)
_, page = form_nonce(adm, 'ews31_employee_save')
s0 = emp('sara.h')
check('...the list says Not delivered, with Resend', 'data-account="failed"' in page and 'form="ews-invite-%s"' % s0['id'] in page)
r = invite(adm, int(s0['id']))
check('...and Resend works at once (a failed send is not counted)', r == ('notice', 'invite_sent') and mails()[-1]['to'] == 'sara.h@nile.example', r)

# A typo in the email: corrected on the employee, the next invitation goes to the corrected address.
r = add(adm, account_mode='invite', account_login='typo.user', domain_name='typo', email='typo@nile.exmaple', name='Typo User')
t = emp('typo')
php("$wpdb->update($p.'ews_employees',['email'=>'fixed@nile.example'],['id'=>%d]); $u=get_user_by('login','typo.user'); $i=get_user_meta($u->ID,'ews_invite',true); $i['sent_at']-=61; update_user_meta($u->ID,'ews_invite',$i);" % int(t['id']))
r = invite(adm, int(t['id']))
check('a corrected email: the new invitation goes to it, and the user\'s email follows', r == ('notice', 'invite_sent') and mails()[-1]['to'] == 'fixed@nile.example' and user('typo.user')['email'] == 'fixed@nile.example', (r, mails()[-1]['to']))

# A row with no valid email: no invitation.
php("$wpdb->insert($p.'ews_employees',['name'=>'No Mail','domain_name'=>'no.mail','email'=>'','wp_user_id'=>0,'active'=>1,'attendance_enabled'=>1]);")
nm = emp('no.mail')
_, page = form_nonce(adm, 'ews31_employee_save')
check('a row without an email shows no Send button', 'form="ews-invite-%s"' % nm['id'] not in page)
before = len(mails())
r = invite(adm, int(nm['id']))
check('...and a send without its form is refused, with no user made', r[0] in ('error', 'status') and int(emp('no.mail')['wp_user_id']) == 0 and len(mails()) == before, r)

# Archived: the pending link stops working.
s = emp('sara.h')
php("$u=get_user_by('login','sara.h'); $i=get_user_meta($u->ID,'ews_invite',true); $i['sent_at']-=61; update_user_meta($u->ID,'ews_invite',$i);")
invite(adm, int(s['id']))
link = link_of(mails()[-1])
check('(sara\'s new link works before the archive)', key_ok(link))
n, _ = form_nonce(adm, 'ews31_employee_archive')
adm.req(POST, urllib.parse.urlencode({'action': 'ews31_employee_archive', 'id': s['id'], '_wpnonce': n, 'last_working_day': php("echo current_time('Y-m-d');")}).encode())
check('archiving the employee makes the pending link useless', int(emp('sara.h')['active']) == 0 and not key_ok(link))

# The same from the leaving of the employee journey (3.32.4): its archiving is another way in, and the link stops there too.
r = add(adm, account_mode='invite', account_login='road.leave', domain_name='road.leave', email='road.leave@nile.example', name='Rana Leaves')
rl, link = emp('road.leave'), link_of(mails()[-1])
n, _ = form_nonce(adm, 'ews31_employee_archive')
road = php("$s=new \\WorkforceOne\\Journey\\Data\\WordPressJourneyStore($wpdb);$s->ensureSchema();update_option('ews_journey_made',2,true);update_option('ews_feature_journey',1,true);"
           "echo 'road='.$s->create(['submit_token'=>wp_generate_uuid4(),'kind'=>'leave','employee_id'=>%d,'open_key'=>'leave:%d','name'=>'Rana Leaves','job_title'=>'','department_id'=>0,'manager_employee_id'=>0,"
           "'anchor'=>current_time('Y-m-d'),'floor_on'=>current_time('Y-m-d'),'created_by'=>1,'created_at'=>current_time('mysql'),'shared_at'=>current_time('mysql')],[['title'=>'Archive in Employees','owner'=>'hr','day_offset'=>0,'system'=>'archive']]);"
           % (int(rl['id']), int(rl['id'])))
road = int(re.search(r'road=(\d+)', road).group(1))
was = key_ok(link)
leave = lambda rev: adm.req(POST, urllib.parse.urlencode({'action': 'ews31_employee_archive', 'journey_id': road, 'rev': rev, '_wpnonce': n}).encode())[2].get('Location', '')
old = leave(99)
check('an old page of the leaving archives nobody, and the link still works', 'j_error=changed' in old and int(emp('road.leave')['active']) == 1 and was and key_ok(link), (r, old, was))
rev = int(q("SELECT rev FROM {p}ews_journeys WHERE id=%d" % road)[0]['rev'])
new = leave(rev)
check('archiving from the leaving makes the pending link useless too', 'j_done=archived' in new and int(emp('road.leave')['active']) == 0 and not key_ok(link), new)
php(JOURNEY_GONE)   # also in restore(), should something above stop it

# Made inactive and unlinked from their user in one save: the link may still set a password, and the account opens nothing (3.31.230, 3.32.9).
r = add(adm, account_mode='invite', account_login='gone.link', domain_name='gone.link', email='gone.link@nile.example', name='Gone Link')
g = emp('gone.link')
n, _ = form_nonce(adm, 'ews31_employee_update')
_, page, _ = adm.req(PAGE)
for f in re.findall(r'<form.*?</form>', page, re.S):
    if 'value="ews31_employee_update"' in f and 'name="id" value="%s"' % g['id'] in f:
        n = re.search(r'name="_wpnonce" value="([^"]+)"', f).group(1)
qs = adm.post('ews31_employee_update', _wpnonce=n, id=g['id'], name=g['name'], domain_name='gone.link', email=g['email'], wp_user_id=0, default_shift_id=g['default_shift_id'] or 0,
              department_id=0, supervisor_employee_id=0, attendance_enabled=1, active=0, last_working_day=php("echo current_time('Y-m-d');"))[1]
php("reset_password(get_user_by('login','gone.link'),'gone-link-pass-1');")
left = emp('gone.link')
page = Session('gone.link', 'gone-link-pass-1').req('/app/')[1]
check('made inactive and unlinked in one save: the account their invitation made opens nothing', r == ('notice', 'invite_sent') and qs.get('employee_notice') == 'updated' and int(left['active']) == 0
      and not int(left['wp_user_id'] or 0) and 'Your access has ended' in page and 'ews_view=' not in page, (r, qs, left['active'], left['wp_user_id']))

# An EWS Manager (no right to create users): as before.
php("if(!username_exists('acc_mgr'))wp_create_user('acc_mgr','acc-mgr-pass-1','acc_mgr@nile.example'); (new WP_User(get_user_by('login','acc_mgr')->ID))->set_role('ews_manager');")
mgr = Session('acc_mgr', 'acc-mgr-pass-1')
_, page = form_nonce(mgr, 'ews31_employee_save')
check('an EWS Manager sees no account choice', 'name="ews31_employee_save"' not in page and 'name="account_mode"' not in page and 'name="wp_user_ref"' in page)
r = add(mgr, account_mode='invite', account_login='race.one', domain_name='mgr.add', email='mgr.add@nile.example')
check('...an account choice sent anyway is ignored (added, no user made)', r == ('notice', 'added') and int(emp('mgr.add')['wp_user_id']) == 0 and user('race.one') is None, r)
n, _ = form_nonce(adm, 'ews31_employee_save')
r = invite(mgr, int(emp('mgr.add')['id']), nonce='x')
check('...and cannot send invitations', r[0] == 'status' and 'Access denied' in r[1], r)

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
