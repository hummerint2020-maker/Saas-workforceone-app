"""Behaviour tests for the two scripts the hosting tools run inside a company site through WP-CLI:
tools/site/company_name.php (tools/new_company.sh: the company's name in the app from the start) and
tools/agent/invite.php (the provisioning agent: the company admin's welcome email with the set-password link).

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_hosting_scripts.py <state-dir>
Needs a WordPress with Workforce One active (tests/e2e_setup.php). Mail is kept in a file, never sent; the site's
Appearance settings are put back afterwards. Never run against a real site.
"""
import atexit, json, os, re, subprocess, sys, urllib.parse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import WP, check, php, results, HERE  # noqa: E402

ROOT = os.path.dirname(HERE)
COMPANY_NAME = os.path.join(ROOT, 'tools', 'site', 'company_name.php')
INVITE = os.path.join(ROOT, 'tools', 'agent', 'invite.php')
MU = php("echo WPMU_PLUGIN_DIR;")
MAIL = MU + '/ews-e2e-hosting-mail.txt'
FAIL = MU + '/ews-e2e-hosting-mail-fail.txt'
MUFILE = MU + '/ews-e2e-hosting-mail.php'
NONCE = '0123456789abcdef'
LOGINS = ['e2e_host_boss', 'e2e_host_staff', 'e2e_host_other']
SAVED = php("$o=get_option('ews_appearance',null); echo wp_json_encode($o===null?['none'=>true]:['value'=>$o]);")
HAD_ROLE = php("echo get_role('wfo_company_admin')?'1':'0';") == '1'


def run_stdin(script, *args):
    """As tools/new_company.sh runs it: the script on standard input, the arguments after "-"."""
    with open(script) as f:
        r = subprocess.run(WP + ['eval-file', '-'] + list(args), stdin=f, capture_output=True, text=True)
    return r.returncode, r.stdout.strip()


def run_file(script, *args):
    """As the agent runs it: wp eval-file <file> <args>."""
    r = subprocess.run(WP + ['eval-file', script] + list(args), capture_output=True, text=True)
    return r.returncode, r.stdout.strip()


def appearance():
    return json.loads(php("echo wp_json_encode(['raw'=>get_option('ews_appearance',null),"
                          "'cfg'=>\\WorkforceOne\\Settings\\Appearance::config(get_option('ews_appearance'))]);"))


def mails():
    return [json.loads(line) for line in open(MAIL)] if os.path.exists(MAIL) else []


def clear_mail():
    for f in (MAIL, FAIL):
        if os.path.exists(f):
            os.remove(f)


def restore():
    for f in (MUFILE, MAIL, FAIL):
        if os.path.exists(f):
            os.remove(f)
    saved = json.loads(SAVED)
    if 'none' in saved:
        php("delete_option('ews_appearance');")
    else:
        php("update_option('ews_appearance',json_decode(%s,true),false);" % json.dumps(json.dumps(saved['value'])))
    php("require_once ABSPATH.'wp-admin/includes/user.php'; foreach(%s as $l){$u=get_user_by('login',$l);if($u)wp_delete_user($u->ID);}"
        % json.dumps(LOGINS).replace('"', "'")
        + ("" if HAD_ROLE else "remove_role('wfo_company_admin');"))


atexit.register(restore)

# ---- tools/site/company_name.php --------------------------------------------------------------------------------
php("delete_option('ews_appearance');")
check('a new site shows the built-in brand name before the script runs', appearance()['cfg']['company_name'] == 'BA Team')
code, out = run_stdin(COMPANY_NAME, 'Nile Bakery')
a = appearance()
check('company_name.php from standard input: set, and the app now shows the company name',
      code == 0 and out == 'company_name=set' and a['cfg']['company_name'] == 'Nile Bakery', (code, out, a))
check('...only the name is saved: the look stays the built-in one',
      a['raw'] == {'company_name': 'Nile Bakery'} and a['cfg']['preset'] == 'indigo' and a['cfg']['app_name'] == 'Workforce One', a)
check('...saved the way the Appearance page saves it (not autoloaded)',
      php("global $wpdb; echo $wpdb->get_var(\"SELECT autoload FROM {$wpdb->options} WHERE option_name='ews_appearance'\");") in ('no', 'off'))

php("update_option('ews_appearance',['preset'=>'nile','company_name'=>'Old Name','tagline'=>'Fresh bread'],false);")
code, out = run_stdin(COMPANY_NAME, 'Nile "Bakery" & Co')
a = appearance()
check('settings already saved are kept; only the name changes, quotes and & as typed',
      out == 'company_name=set' and a['raw'] == {'preset': 'nile', 'company_name': 'Nile "Bakery" & Co', 'tagline': 'Fresh bread'}, a)

long_name = 'مخبز النيل ' + 'x' * 70
code, out = run_stdin(COMPANY_NAME, long_name)
a = appearance()
check('a long name (Arabic letters too) is cut to the 60 characters the Appearance page keeps',
      out == 'company_name=set' and a['raw']['company_name'] == long_name[:60] and a['cfg']['company_name'] == long_name[:60], a)

before = appearance()['raw']
code, out = run_stdin(COMPANY_NAME, '   ')
check('an empty name: skipped, nothing changed', code == 0 and out == 'company_name=skipped' and appearance()['raw'] == before, (code, out))
code, out = run_file(COMPANY_NAME, 'Acme Trading')
check('...and it also works when run from the file', out == 'company_name=set' and appearance()['cfg']['company_name'] == 'Acme Trading', out)

# ---- tools/agent/invite.php -------------------------------------------------------------------------------------
os.makedirs(MU, exist_ok=True)
open(MUFILE, 'w').write(
    "<?php add_filter('pre_wp_mail',function($n,$a){"
    "if(file_exists(__DIR__.'/ews-e2e-hosting-mail-fail.txt'))return false;"
    "file_put_contents(__DIR__.'/ews-e2e-hosting-mail.txt',wp_json_encode(['to'=>$a['to'],'subject'=>$a['subject'],'message'=>$a['message']]).\"\\n\",FILE_APPEND|LOCK_EX);"
    "return true;},10,2);\n")
clear_mail()
php("if(!get_role('wfo_company_admin'))add_role('wfo_company_admin','Company Admin',get_role('administrator')->capabilities);"
    "foreach(['e2e_host_boss'=>'wfo_company_admin','e2e_host_staff'=>'subscriber','e2e_host_other'=>'subscriber'] as $l=>$r){"
    "$id=username_exists($l)?:wp_create_user($l,'pw-'.$l.'-1',$l.'@example.com'); (new WP_User($id))->set_role($r);}")
site = php("echo wp_specialchars_decode(get_option('blogname'),ENT_QUOTES);")

code, out = run_file(INVITE, 'e2e_host_boss', NONCE)
m = mails()
check('invite.php: result=ok with the run\'s word, one email to the company admin',
      out == 'result=ok ' + NONCE and len(m) == 1 and m[0]['to'] == 'e2e_host_boss@example.com', (out, m))
mail = m[0] if m else {'subject': '', 'message': ''}
check('...a welcome: "[site] Your Workforce One site is ready"', mail['subject'] == '[%s] Your Workforce One site is ready' % site, mail['subject'])
check('...not WordPress\'s password-reset text', not re.search(r'password reset|ignore this email|requested', mail['message'], re.I), mail['message'])
check('...it gives the user name and how long the link works',
      'Your user name: e2e_host_boss' in mail['message'] and 'works once, for 24 hours' in mail['message'], mail['message'])
link = re.search(r'(http\S+action=rp\S+)', mail['message'])
link = link.group(1) if link else ''
p = urllib.parse.parse_qs(urllib.parse.urlparse(link).query)
key, login = p.get('key', [''])[0], p.get('login', [''])[0]
check('...the set-password link is WordPress\'s own, for this admin, and the key in it is valid',
      login == 'e2e_host_boss' and php("$r=check_password_reset_key('%s','e2e_host_boss'); echo is_wp_error($r)?'no':'yes';" % key.replace("'", '')) == 'yes', link)

clear_mail()
php("$args=['e2e_host_boss','%s']; ob_start(); include %s; ob_end_clean(); retrieve_password('e2e_host_other');" % (NONCE, json.dumps(INVITE).replace('"', "'")))
m = mails()
check('the welcome words are for the invited admin only: another user\'s reset in the same run keeps WordPress\'s own email',
      len(m) == 2 and 'Your Workforce One site is ready' in m[0]['subject'] and 'Your Workforce One site is ready' not in m[1]['subject']
      and m[1]['to'] == 'e2e_host_other@example.com', m)

clear_mail()
code, out = run_file(INVITE, 'e2e_host_staff', NONCE)
check('a user who is not the company admin: not_company_admin, no email', out == 'result=not_company_admin ' + NONCE and mails() == [], out)
code, out = run_file(INVITE, 'nobody_here', NONCE)
check('no such user: user_not_found, no email', out == 'result=user_not_found ' + NONCE and mails() == [], out)
open(FAIL, 'w').write('1')
code, out = run_file(INVITE, 'e2e_host_boss', NONCE)
check('the site cannot send mail: mail_failed', out == 'result=mail_failed ' + NONCE, out)

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
