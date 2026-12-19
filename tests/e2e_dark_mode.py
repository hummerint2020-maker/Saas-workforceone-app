"""Behaviour tests for dark mode (3.31.194, docs/tasks/dark-mode.md): the Features switch, the employee's choice in
My Profile, what the app page carries, Appearance's dark colours and the offline page.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_dark_mode.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site.
"""
import http.cookiejar, json, os, re, sys, urllib.parse, urllib.request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results, wp, HERE  # noqa: E402
from e2e_features_forms import Form  # noqa: E402

APP = '/app/'
AP = '/wp-admin/admin.php?page=ews31-appearance'
FEAT = '/wp-admin/admin.php?page=ews31-features'

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
was_layout = php("echo wp_json_encode(get_option('ews_feature_features_tabs',null));").splitlines()[-1]
php("delete_option('ews_feature_dark_mode'); delete_option('ews_appearance'); update_option('ews_feature_features_tabs',1,false);"
    " foreach(['emp1','admin'] as $l){$u=get_user_by('login',$l); delete_user_meta($u->ID,'ews_app_theme');}"
    " $wpdb->query(\"DELETE FROM {$p}ews_audit_log WHERE action IN ('dark_mode_feature_update','appearance_update','feature_setting_update')\");"
    " update_option('ews_offline_screen',['enabled'=>1]);")
adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
UID = int(php("echo get_user_by('login','emp1')->ID;").splitlines()[-1])


def meta():
    return php("echo (string)get_user_meta(%d,'ews_app_theme',true);" % UID).strip()


def profile_nonce(sess):
    st, page, _ = sess.req(APP + '?ews_view=profile')
    m = re.search(r'name="action" value="ews_profile_theme_save"><input type="hidden" id="_wpnonce" name="_wpnonce" value="([^"]+)"', page)
    return m.group(1) if m else None, page


# ---------------------------------------------------------------- off (the default): nothing on the page
st, page, _ = emp.req(APP)
check('off: no data-wfo-theme on the page', 'data-wfo-theme' not in page)
check('...no dark colours in the theme', 'prefers-color-scheme:dark' not in page and '--wfo-surface-2' not in page)
check('...no theme saved on the phone', 'ewsAppTheme' not in page)
check('...the status bar colour as before', page.count('name="theme-color"') == 1 and 'content="#101828"' in page)
n, prof = profile_nonce(emp)
check('...no Appearance card in My Profile', n is None and 'wfo-profile-theme' not in prof)
emp.post('ews_profile_theme_save', _wpnonce='x', app_theme='dark')
check('...a save is refused (bad nonce)', meta() == '')
st, off_page, _ = emp.req('/?ews_pwa=offline')
check('...the offline page stays light (owner: follows the switch)', st == 200 and 'prefers-color-scheme' not in off_page and 'ewsAppTheme' not in off_page)
st, ap, _ = adm.req(AP)
check('...Appearance shows the dark section with a note and a link to Features', 'id="wfo-dark"' in ap and 'Dark mode is off' in ap and 'page=ews31-features#ews-dark-mode' in ap)

# ---------------------------------------------------------------- the Features switch
st, page, _ = adm.req(FEAT)
m = re.search(r'<form method="post"[^>]*class="fl-card[^"]*"[^>]*data-section="dark_mode"', page)
check('Features: a Dark mode card on the App tab', m is not None and 'id="ews-dark-mode"' in page)
f = Form()
f.feed(page[m.start():page.index('</form>', m.start()) + 7])
data = [(k, v) for k, v in f.data if k != 'dark_mode_enabled'] + [('dark_mode_enabled', '1'), ('section', 'dark_mode'), ('format', 'json')]
st, body, _ = adm.req('/wp-admin/admin-post.php', urllib.parse.urlencode(data).encode())
check('...turned on', st == 200 and php("echo (int)get_option('ews_feature_dark_mode');").strip() == '1', (st, body[:200]))
check('...one Audit Log row', len(q("SELECT id FROM {p}ews_audit_log WHERE action='dark_mode_feature_update' AND details='enabled'")) == 1)

# ---------------------------------------------------------------- on: same as phone by default
st, page, _ = emp.req(APP)
check('on: <html> and the app say "system"', re.search(r'<html[^>]*data-wfo-theme="system"', page) is not None and 'class="ews-app wfo-app" data-wfo-theme="system"' in page)
check('...the dark colours are in the inline theme, for the phone\'s dark setting', '@media screen and (prefers-color-scheme:dark){html[data-wfo-theme=system]' in page and '--wfo-surface:#181C2E' in page)
check('...the choice is saved on the phone for the offline page', "localStorage.setItem('ewsAppTheme',\"system\")" in page)
check('...the status bar is dark when the phone is', 'name="theme-color" content="#0B1330" media="(prefers-color-scheme: dark)"' in page)
anon = Session.__new__(Session)
from e2e_support import NoRedirect  # noqa: E402
anon.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect)
st, login, _ = anon.req(APP)
check('...the login follows the phone', re.search(r'<html[^>]*data-wfo-theme="system"', login) is not None and 'html[data-wfo-theme=system] .ews-login-wrap.wfo-login' in login)

# ---------------------------------------------------------------- the employee's choice
n, prof = profile_nonce(emp)
check('My Profile: an Appearance card with Light, Dark and Same as phone (Same as phone chosen)', n is not None
      and re.search(r'value="system"\s+checked', prof) is not None and 'value="light"' in prof and 'value="dark"' in prof)
st, qs, _ = emp.post('ews_profile_theme_save', _wpnonce=n, app_theme='dark')
check('...Dark saved', meta() == 'dark' and qs.get('profile_updated') == 'theme', qs)
st, page, _ = emp.req(APP)
check('...the app is dark, with the dark status bar always', re.search(r'<html[^>]*data-wfo-theme="dark"', page) is not None
      and 'name="theme-color" content="#0B1330">' in page)
emp.post('ews_profile_theme_save', _wpnonce=n, app_theme='light')
st, page, _ = emp.req(APP)
check('...Light saved: light page, status bar as before', meta() == 'light' and 'data-wfo-theme="light"' in page and page.count('name="theme-color"') == 1)
st, qs, _ = emp.post('ews_profile_theme_save', _wpnonce=n, app_theme='purple')
check('...anything else is refused', meta() == 'light' and qs.get('profile_error') == 'theme', qs)
emp.post('ews_profile_theme_save', _wpnonce=n, app_theme='system')
check('...Same as phone removes the saved choice', meta() == '')
emp.post('ews_profile_theme_save', _wpnonce=n, app_theme='dark')
st, page, _ = adm.req(APP)
check('...one employee\'s choice is theirs only', re.search(r'<html[^>]*data-wfo-theme="system"', page) is not None)

st, off_page, _ = emp.req('/?ews_pwa=offline')
check('offline page: follows the choice saved on the phone', "localStorage.getItem('ewsAppTheme')" in off_page and ':root[data-wfo-theme=dark]' in off_page)

# ---------------------------------------------------------------- Appearance: dark colours
def ap_nonce():
    st, page, _ = adm.req(AP)
    for form in re.findall(r'<form.*?</form>', page, re.S):
        if 'value="ews31_appearance_save"' in form:
            return re.search(r'name="_wpnonce" value="([^"]+)"', form).group(1)


st, qs, _ = adm.post('ews31_appearance_save', _wpnonce=ap_nonce(), dark_bg='#101010', dark_surface='#1C1C1C', dark_muted='#3A3F55')
saved = json.loads(php("echo wp_json_encode(get_option('ews_appearance'));").splitlines()[-1])
check('Appearance: dark colours saved', saved.get('dark_bg') == '#101010' and saved.get('dark_surface') == '#1C1C1C', saved)
check('...a grey text too dark to read is refused (automatic kept)', saved.get('dark_muted') == '')
st, page, _ = adm.req(AP + '&appearance_notice=saved')
check('...and the page says why', 'grey text on cards' in page)
st, page, _ = emp.req(APP)
check('...the app uses them', '--wfo-bg:#101010' in page and '--wfo-surface:#1C1C1C' in page)
adm.post('ews31_appearance_save', _wpnonce=ap_nonce(), dark_reset='1')
saved = json.loads(php("echo wp_json_encode(get_option('ews_appearance'));").splitlines()[-1])
check('...Reset dark colours: all automatic again', all(saved.get(k) == '' for k in ('dark_bg', 'dark_surface', 'dark_ink', 'dark_muted')))
st, page, _ = emp.req(APP)
st_ap, body_ap, _ = emp.req(AP)
check('...the employee cannot reach Appearance', st_ap in (302, 403) or 'Access denied' in body_ap or 'not allowed' in body_ap or 'id="wfo-dark"' not in body_ap, (st_ap, body_ap[:200]))

# ---------------------------------------------------------------- off again: the choice is kept, nothing on the page
on_nonce, _ = profile_nonce(emp)
php("update_option('ews_feature_dark_mode',0,false);")
st, page, _ = emp.req(APP)
check('off again: nothing on the page', 'data-wfo-theme' not in page and 'ewsAppTheme' not in page)
check('...the employee\'s choice is kept for later', meta() == 'dark')
st, qs, _ = emp.post('ews_profile_theme_save', _wpnonce=on_nonce, app_theme='light')
check('...a save is refused while off', meta() == 'dark' and qs.get('profile_error') == 'theme_off', qs)

php("delete_option('ews_feature_dark_mode'); delete_option('ews_appearance'); delete_user_meta(%d,'ews_app_theme'); delete_option('ews_offline_screen');" % UID)
php(("delete_option('ews_feature_features_tabs');" if was_layout == 'null' else "update_option('ews_feature_features_tabs',json_decode('%s',true),false);" % was_layout))
print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
