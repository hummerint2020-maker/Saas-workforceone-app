"""Behaviour tests for adding new employees from a file (3.32.7, docs/tasks/employee-import.md).

Pins:
- off: no button, the view is the ordinary list, the four actions answer "Access denied";
- the template: opens, its headers are read back in English and in Arabic, its lists hold the company's departments, shifts and managers;
- the preview saves nothing and says why each bad row is refused; Arabic names and headers, a CSV from Arabic Windows, HTML and formulas are only text;
- Add: the same rows as the Add form writes (department, manager, shift history, details, Audit Log), managers in the file before their people;
- the same file again adds nobody; a stale, forged or doubled Add adds nobody twice; a part that was cut off goes on;
- no email by default; with the choice, exactly one to each; Stop, a mail server that fails, an email that belongs to a site user;
- who: Manage Employees and the nonce; accounts only with the right to create users;
- the plan: more people than its room adds nobody; the last seats are never passed; limited mode pauses all of it.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_employee_import.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes Workforce One test data; never run against a real site.
Mail is kept in a file, never sent.
"""
import atexit, io, json, os, re, sys, threading, time, urllib.parse, urllib.request, zipfile
from html import unescape

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import B, Session, check, php, q, results, wp, HERE  # noqa: E402

VIEW = '/wp-admin/admin.php?page=ews31-employees&view=add-import'
LIST = '/wp-admin/admin.php?page=ews31-employees'
POST = '/wp-admin/admin-post.php'
RACE = os.environ.get('WFO_RACE_URL', B)   # a server with several workers (PHP_CLI_SERVER_WORKERS): a real one answers Stop while a part is at work
MU = php('echo WPMU_PLUGIN_DIR;')
NOSAVE, SLOW = MU + '/ews-e2e-import-nosave.txt', MU + '/ews-e2e-import-slow.txt'
MAIL, FAIL = MU + '/ews-e2e-import-mail.txt', MU + '/ews-e2e-import-fail.txt'
OPTS = ['ews_feature_employee_import', 'ews_feature_employee_accounts', 'ews_org_chart', 'ews_e2e_hq', 'ews_e2e_hq_log', 'ews_e2e_hq_queue', 'ews_license_state', 'ews_e2e_hq_enforce', 'ews_e2e_hq_start']
OPTS_PHP = 'array(' + ','.join("'%s'" % o for o in OPTS) + ')'
DOMAIN = 'imp.example'


def clean():
    for f in ('/ews-e2e-import-mail.php', '/ews-e2e-import-mail.txt', '/ews-e2e-import-fail.txt', '/ews-e2e-import-nosave.txt', '/ews-e2e-import-slow.txt', '/ews-e2e-import-slow.txt.reading', '/ews-e2e-licensing-mu.php'):
        if os.path.exists(MU + f):
            os.remove(MU + f)
    php("foreach(%s as $o)delete_option($o);wp_unschedule_hook('ews_license_tick');require_once ABSPATH.'wp-admin/includes/user.php';"
        "foreach($wpdb->get_col(\"SELECT ID FROM {$wpdb->users} WHERE user_email LIKE '%%@%s'\") as $u)wp_delete_user((int)$u);"
        "$wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%%ews_emp_add_%%'\");" % (OPTS_PHP, DOMAIN))


def mails():
    return [json.loads(l) for l in open(MAIL)] if os.path.exists(MAIL) else []


def on(option, value=1):
    php("update_option('%s',%s,false);" % (option, value))


def employees():
    return {r['domain_name']: r for r in q('SELECT * FROM {p}ews_employees')}


def count():
    return int(q('SELECT COUNT(*) AS n FROM {p}ews_employees')[0]['n'])


def wipe():
    """Only emp1 and the boss stay."""
    php("$wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name NOT IN ('emp1','boss','gone')\");$wpdb->query(\"DELETE FROM {$p}ews_audit_log\");"
        "require_once ABSPATH.'wp-admin/includes/user.php';foreach($wpdb->get_col(\"SELECT ID FROM {$wpdb->users} WHERE user_email LIKE '%%@%s'\") as $u)wp_delete_user((int)$u);" % DOMAIN)
    if os.path.exists(MAIL):
        os.remove(MAIL)


def csv(rows, enc='utf-8'):
    return '\r\n'.join(','.join('"%s"' % str(c).replace('"', '""') for c in r) for r in rows).encode(enc)


def upload(sess, data, name='people.csv', page=None, busy=False):
    page = page if page is not None else sess.req(VIEW)[1]
    m = re.search(r'<form method="post" action="([^"]*ews31_employees_import&[^"]*)" enctype', page)
    if not m:   # a preview or a result is on the page: the address is built from a fresh nonce
        close(sess, page)
        page = sess.req(VIEW)[1]
        m = re.search(r'<form method="post" action="([^"]*ews31_employees_import&[^"]*)" enctype', page)
    url = unescape(m.group(1)).replace(B, '')
    bd = 'e2eimportboundary'
    body = ('--%s\r\nContent-Disposition: form-data; name="employees_file"; filename="%s"\r\nContent-Type: application/octet-stream\r\n\r\n' % (bd, name)).encode() + data + ('\r\n--%s--\r\n' % bd).encode()
    r = urllib.request.Request((RACE if busy else B) + url, data=body, headers={'Content-Type': 'multipart/form-data; boundary=' + bd})
    try:
        res = sess.op.open(r)
        loc = res.headers.get('Location', '')
    except urllib.error.HTTPError as e:
        loc = e.headers.get('Location', '')
    return urllib.parse.parse_qs(urllib.parse.urlparse(loc).query)


def fields(page, action):
    for f in re.findall(r'<form.*?</form>', page, re.S):
        if 'name="action" value="%s"' % action in f:
            return {k: unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*name="([^"]+)" value="([^"]*)"', f)}
    return None


def at_once(sess, data):
    """A press while another one is at work: on a server that answers more than one request at a time."""
    try:
        x = sess.op.open(urllib.request.Request(RACE + POST, data=urllib.parse.urlencode(data).encode()), timeout=90)
    except urllib.error.HTTPError as e:
        x = e
    return x.status, x.read().decode('utf-8', 'replace'), dict(x.headers)


def press(sess, action, page, busy=False, **more):
    f = fields(page, action)
    if f is None:
        return 'no form', {}, ''
    st, body, h = at_once(sess, {**f, **more}) if busy else sess.req(POST, urllib.parse.urlencode({**f, **more}).encode())
    return st, urllib.parse.parse_qs(urllib.parse.urlparse(h.get('Location', '')).query), body


def close(sess, page):
    if fields(page, 'ews31_employees_import_apply'):
        press(sess, 'ews31_employees_import_apply', page, cancel=1)
    elif fields(page, 'ews31_employees_import_run'):
        press(sess, 'ews31_employees_import_run', page, close=1)


def state(page):
    m = re.search(r'data-add-state="(\w+)"', page)
    return m.group(1) if m else ''


def finish(sess, limit=60):
    """Goes on, part by part, as the page's own script does."""
    for _ in range(limit):
        page = sess.req(VIEW)[1]
        if 'data-add-go' not in page:
            return page
        press(sess, 'ews31_employees_import_run', page)
    return page


def refusals(page):
    """row number => why"""
    out = {}
    for tr in re.findall(r'<tr class="ews-ef-refused">(.*?)</tr>', page, re.S):
        td = [unescape(re.sub(r'<[^>]+>', '', c)).strip() for c in re.findall(r'<td[^>]*>(.*?)</td>', tr, re.S)]
        out[int(re.search(r'\d+', td[0]).group(0))] = td[2]
    return out


def counts(page):
    return [int(x) for x in re.findall(r'<b>(\d+)</b>', re.search(r'<div class="ews-ef-counts">.*?</div>', page, re.S).group(0))]


atexit.register(clean)
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
clean()
os.makedirs(MU, exist_ok=True)
open(MU + '/ews-e2e-import-mail.php', 'w').write(
    "<?php add_filter('pre_wp_mail',function($n,$a){$f=__DIR__.'/ews-e2e-import-fail.txt';if(file_exists($f)){$slow=(float)file_get_contents($f);if($slow<=0)return false;usleep((int)($slow*1e6));}"
    "file_put_contents(__DIR__.'/ews-e2e-import-mail.txt',wp_json_encode(['to'=>$a['to'],'message'=>$a['message']]).\"\\n\",FILE_APPEND|LOCK_EX);return true;},10,2);\n"
    # "progress:2": after two more writes of the progress, none is kept (a full disk, a lost database). A slow file: its reading takes some seconds.
    "add_filter('query',function($q){$f=__DIR__.'/ews-e2e-import-nosave.txt';if(!file_exists($f)||!preg_match('/^\\s*(INSERT|UPDATE).*_transient_ews_emp_add_([a-z]+)_\\d/s',$q,$m))return $q;"
    "[$what,$n]=explode(':',file_get_contents($f));if($m[2]!==$what)return $q;if((int)$n>0){file_put_contents($f,$what.':'.((int)$n-1));return $q;}return 'UPDATE ews_e2e_no_such_table SET a=1';});\n"
    "add_filter('pre_option_ews_shifts',function($v){static $done=false;$f=__DIR__.'/ews-e2e-import-slow.txt';if(!$done&&($_GET['action']??'')==='ews31_employees_import'&&file_exists($f)){$done=true;$n=(int)file_get_contents($f);rename($f,$f.'.reading');sleep($n);}return $v;});\n")
ids = json.loads(php("""
    $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name<>'emp1'"); $wpdb->query("DELETE FROM {$p}ews_audit_log");
    $wpdb->query("DELETE FROM {$p}ews_departments WHERE code IN ('impfin','impops','impold')");
    foreach([['Finance Imp','impfin',1],['الإدارة المالية','impops',1],['Closed Imp','impold',0]] as $d)$wpdb->insert($p.'ews_departments',['name'=>$d[0],'code'=>$d[1],'active'=>$d[2]]);
    $wpdb->insert($p.'ews_employees',['name'=>'Mona Adel','domain_name'=>'boss','email'=>'boss@company.example','active'=>1,'attendance_enabled'=>1]);$boss=$wpdb->insert_id;
    $wpdb->insert($p.'ews_employees',['name'=>'Old Timer','domain_name'=>'gone','email'=>'gone@company.example','active'=>0,'attendance_enabled'=>1]);
    echo wp_json_encode(['boss'=>$boss,'fin'=>(int)$wpdb->get_var("SELECT id FROM {$p}ews_departments WHERE code='impfin'"),'ops'=>(int)$wpdb->get_var("SELECT id FROM {$p}ews_departments WHERE code='impops'")]);""").splitlines()[-1])
adm = Session('admin', 'admin')
adm.req(LIST)   # a new site writes its first shifts when a page first needs them
shift = json.loads(php("foreach(get_option('ews_shifts') as $s)if(!isset($s['active'])||$s['active']){echo wp_json_encode($s);break;}").splitlines()[-1])
emp1 = Session('emp1', 'emp1pass')

# ------------------------------------------------------------------ off (the default): as before
listed = adm.req(LIST)[1]
check('off: no button on the Employees page, and the view is the ordinary list', 'add-import' not in listed and 'Add Employee</h2>' in adm.req(VIEW)[1])
for a in ('ews31_employees_template', 'ews31_employees_import', 'ews31_employees_import_apply', 'ews31_employees_import_run'):
    st, body, _ = adm.req(POST, urllib.parse.urlencode({'action': a, '_wpnonce': 'x'}).encode())
    check('off: %s answers Access denied' % a, st == 403 and 'Access denied' in body, (st, body[:80]))

on('ews_feature_employee_import')
check('on: the Employees page has the button', 'view=add-import' in adm.req(LIST)[1])
page = adm.req(VIEW)[1]
check('on: the page offers the template and the upload', 'ews31_employees_template' in page and 'name="employees_file"' in page and 'data-add-left' not in page)

# ------------------------------------------------------------------ who
st, body, _ = emp1.req(POST, urllib.parse.urlencode({'action': 'ews31_employees_import', '_wpnonce': 'x'}).encode())
check('an employee: Access denied', st == 403 and 'Access denied' in body, (st, body[:80]))
st, body, h = adm.req(POST + '?action=ews31_employees_import&_wpnonce=bad', b'')
check('a bad nonce is refused', st == 403 and 'add-import' not in h.get('Location', ''), st)

# ------------------------------------------------------------------ the template
UPLOAD = re.search(r'action="([^"]*ews31_employees_import&[^"]*)"', page).group(1)
turl = unescape(re.search(r'href="([^"]*ews31_employees_template[^"]*)"', page).group(1)).replace(B, '')
raw = adm.op.open(B + turl).read()
z = zipfile.ZipFile(io.BytesIO(raw))
sheet = z.read('xl/worksheets/sheet1.xml').decode()
heads = re.findall(r'<t xml:space="preserve">([^<]*)</t>', sheet)
check('the template is an Excel file with the columns, the needed ones marked', heads[:3] == ['Name *', 'Email *', 'Domain name'] and 'Hiring date' in heads and 'Job title' not in heads, heads)
check('...text columns and drop-down lists', 'style="2"' in sheet and 'type="list"' in sheet and 'numFmtId="49"' in z.read('xl/styles.xml').decode())
lists = z.read('xl/worksheets/sheet3.xml').decode()
check('...its lists hold the departments, the shifts and the managers, not the closed or the archived', all(x in lists for x in ('Finance Imp', 'الإدارة المالية', 'boss', shift['name'])) and 'Closed Imp' not in lists and 'gone' not in lists)


def filled(rows):
    """The template with these rows typed in, as Excel would save it."""
    out = io.BytesIO()
    zo = zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED)
    for n in z.namelist():
        d = z.read(n)
        if n == 'xl/worksheets/sheet1.xml':
            xml = ''
            for i, r in enumerate(rows):
                cells = ''.join('<c r="%s%d" %s</c>' % (chr(65 + j), i + 2, ('><v>%d</v>' % v) if isinstance(v, int) else 't="inlineStr"><is><t>%s</t></is>' % v.replace('&', '&amp;').replace('<', '&lt;')) for j, v in enumerate(r) if v != '')
                xml += '<row r="%d">%s</row>' % (i + 2, cells)
            d = d.decode().replace('</sheetData>', xml + '</sheetData>').encode()
        zo.writestr(n, d)
    zo.close()
    return out.getvalue()


# ------------------------------------------------------------------ a whole company from the template
before = count()
#        name, email, domain, department, manager, shift, attendance, name_ar, gender, hire_date
good = [
    ['Omar Under', 'omar@' + DOMAIN, '', 'finance imp', 'Hoda Head', shift['name'], 'yes', 'عمر', 'male', '2021-03-01'],
    ['Hoda Head', 'hoda@' + DOMAIN, 'hoda.h', 'الادارة المالية', 'boss@company.example', '', '', 'هدى', 'أنثى', 44256],
    ['منى السيد', 'mona.s@' + DOMAIN, '', '', 'mona adel', '', 'no', '', '', ''],
]
r = upload(adm, filled(good), 'company.xlsx')
page = adm.req(VIEW)[1]
check('the filled template: the preview, 3 to add, nothing refused', 'add_error' not in r and counts(page) == [3, 0, 0], (r, counts(page) if 'ews-ef-counts' in page else page[-1500:]))
check('...nothing is saved yet, and the page says so', count() == before and 'Nothing is saved yet' in page)
check('...managers are shown by name, also from the file', 'Hoda Head</td>' in page and 'Mona Adel' in page)
check('...without accounts on, no choice of emails and a word that nobody is emailed', 'name="accounts"' not in page and 'no email goes to anyone' in page)
press(adm, 'ews31_employees_import_apply', page)
page = finish(adm)
e = employees()
check('Add: all three are in the company', state(page) == 'done' and count() == before + 3 and '3 of 3 employees added' in page, (state(page), count()))
o, hd, mo = e.get('omar', {}), e.get('hoda.h', {}), e.get('mona.s', {})
check('...with their department, shift, tracking and details', o.get('department_id') == str(ids['fin']) and o.get('default_shift_id') == str(shift['id']) and o.get('name_ar') == 'عمر' and o.get('gender') == 'male' and o.get('hire_date') == '2021-03-01'
      and hd.get('department_id') == str(ids['ops']) and hd.get('gender') == 'female' and hd.get('hire_date') == '2021-03-01' and mo.get('name') == 'منى السيد' and mo.get('attendance_enabled') == '0' and int(mo.get('wp_user_id') or 0) == 0, (o, hd, mo))
sup = {r['employee_id']: r['related_employee_id'] for r in q("SELECT employee_id,related_employee_id FROM {p}ews_employee_relationships WHERE relationship_type='supervisor' AND active=1")}
check('...and their managers: from the company, and from the file (its row came later)', sup.get(o.get('id')) == hd.get('id') and sup.get(hd.get('id')) == str(ids['boss']) and sup.get(mo.get('id')) == str(ids['boss']), sup)
sh = q("SELECT COUNT(*) AS n FROM {p}ews_employee_shift_periods WHERE employee_id=%s" % o.get('id', 0))[0]['n']
check('...the shift is in the history from the beginning', int(sh) == 1, sh)
a = q("SELECT action,details FROM {p}ews_audit_log WHERE action IN ('employee_create','employees_imported') ORDER BY id")
check('...one line each in the Audit Log and one for the file', [x['action'] for x in a] == ['employee_create'] * 3 + ['employees_imported'] and all('import' in x['details'] for x in a[:3]) and 'company.xlsx: 3 added, 0 not added' in a[-1]['details'], a)
check('...no email, no account', mails() == [] and 'No email was sent' in page)

# The same file again.
upload(adm, filled(good), 'company.xlsx')
page = adm.req(VIEW)[1]
check('the same file again: all three are in the company already, nobody to add', counts(page) == [0, 0, 3] and 'data-add-none' not in page, counts(page))
close(adm, page)

# ------------------------------------------------------------------ rows that cannot be added
wipe()
before = count()
bad = [['Name', 'Email', 'Domain name', 'Department', 'Manager', 'Shift', 'Attendance tracking', 'Gender', 'Hiring date', 'Notes'],
       ['', 'x1@' + DOMAIN], ['No Mail', ''], ['Bad Mail', 'not an email'], ['Tricky Mail', 'vic(tim)@' + DOMAIN],
       ['Has Email', 'boss@company.example', 'other'], ['Has Domain', 'x5@' + DOMAIN, 'boss'], ['Old Timer', 'gone@company.example'],
       ['Dep', 'x7@' + DOMAIN, '', 'Closed Imp'], ['Shift', 'x8@' + DOMAIN, '', '', '', 'Moon shift'], ['Track', 'x9@' + DOMAIN, '', '', '', '', 'maybe'],
       ['Gen', 'x10@' + DOMAIN, '', '', '', '', '', 'm'], ['Date', 'x11@' + DOMAIN, '', '', '', '', '', '', '1/3/2021'], ['Future', 'x12@' + DOMAIN, '', '', '', '', '', '', '2099-01-01'],
       ['Man', 'x13@' + DOMAIN, '', '', 'Nobody Known'], ['Selfie', 'x14@' + DOMAIN, '', '', 'x14'], ['Loop A', 'x15@' + DOMAIN, '', '', 'x16'], ['Loop B', 'x16@' + DOMAIN, '', '', 'x15'],
       ['Under bad', 'x17@' + DOMAIN, '', '', 'x7'], ['Under under', 'x18@' + DOMAIN, '', '', 'x17'], ['Twin', 'X7@' + DOMAIN.upper(), 'twin'], ['Fine <b>One</b>', 'fine@' + DOMAIN, '=1+1'],
       ['Fine again', 'FINE@' + DOMAIN, 'fine2'], ['Long ' + 'x' * 200, 'x19@' + DOMAIN]]
upload(adm, csv(bad))
page = adm.req(VIEW)[1]
why = refusals(page)
want = {2: 'name is missing', 3: 'email is missing', 4: 'not a valid email', 5: 'not a valid email', 6: 'Mona Adel already has this email', 7: 'Mona Adel already has this domain', 8: 'is archived', 9: 'No active department',
        10: 'No active shift', 11: 'yes or no', 12: 'male or female', 13: 'YYYY-MM-DD', 14: 'in the future', 15: 'No manager found', 16: 'their own manager', 17: 'circle', 18: 'circle', 19: 'row 9', 20: 'row 19',
        21: 'row 9', 23: 'row 22', 24: 'too long'}
wrong = {k: (v, why.get(k)) for k, v in want.items() if v not in (why.get(k) or '')}
check('each bad row has its own reason', not wrong and set(why) == set(want), (wrong, set(why) ^ set(want)))
check('...the good one is left, with no HTML from the file on the page', counts(page)[0] == 1 and 'Fine One' in page and '<b>One</b>' not in page, counts(page))
check('...a column that is not known is named', 'These columns are not used: Notes' in page)
press(adm, 'ews31_employees_import_apply', page)
page = finish(adm)
check('Add: only the good row is added', count() == before + 1 and '=1+1' in employees(), count() - before)
close(adm, page)

for name, data, code in (('x.csv', b'', 'empty'), ('x.csv', csv([['Name', 'Phone'], ['A', '1']]), 'columns'), ('x.csv', csv([['Name', 'Email', 'E-mail'], ['A', 'a@' + DOMAIN, '']]), 'column_twice'),
                         ('x.pdf', b'%PDF', 'file'), ('x.xlsx', b'PK\x03\x04broken', 'file'), ('x.csv', csv([['Name', 'Email']]), 'empty'),
                         ('x.csv', csv([['Name', 'Email']] + [['P%d' % i, 'p%d@%s' % (i, DOMAIN)] for i in range(1001)]), 'too_many')):
    r = upload(adm, data, name)
    check('a file that cannot be used: %s' % code, r.get('add_error') == [code], r)

# Arabic headers, a file saved by Excel on Arabic Windows.
wipe()
before = count()
upload(adm, csv([['الاسم', 'البريد الإلكتروني', 'الإدارة', 'المدير', 'النوع'], ['أحمد سمير', 'ahmed.s@' + DOMAIN, 'الإدارة المالية', 'Mona Adel', 'ذكر'], ['سارة حسن', 'sara@' + DOMAIN, '', 'احمد سمير', 'أنثى']], 'cp1256'), 'موظفين.csv')
page = adm.req(VIEW)[1]
check('Arabic headers and names from Arabic Windows', counts(page) == [2, 0, 0] and 'أحمد سمير' in page, counts(page) if 'ews-ef-counts' in page else page[-800:])

# ------------------------------------------------------------------ the Add button: another tab, twice at once, cut off
st, r, body = press(adm, 'ews31_employees_import_apply', page, preview='another-tab')
check('a token of another preview adds nobody', r.get('add_error') == ['expired'] and count() == before, r)
f = fields(page, 'ews31_employees_import_apply')
locs = []
twice = [threading.Thread(target=lambda: locs.append(at_once(adm, f)[2].get('Location', ''))) for _ in range(2)]
[t.start() for t in twice]; [t.join() for t in twice]
page = finish(adm)
check('Add pressed twice at once: each person once', count() == before + 2 and state(page) == 'done' and 'Not added' not in page, count() - before)
check('...and neither press is answered with an error', len(locs) == 2 and all('view=add-import' in x and 'add_error' not in x for x in locs), locs)
close(adm, page)

wipe()
before = count()
upload(adm, csv([['Name', 'Email', 'Manager'], ['A One', 'a1@' + DOMAIN, 'a2'], ['A Two', 'a2@' + DOMAIN, 'boss'], ['A Three', 'a3@' + DOMAIN, 'a1']]))
page = adm.req(VIEW)[1]
press(adm, 'ews31_employees_import_apply', page)
# As if the server had stopped right after "A One" (the second to go in) was saved, before it was written down and before their manager was.
php("""$n='ews_emp_add_progress_'.get_user_by('login','admin')->ID;$x=get_transient($n);$ids=$x['ids'];$x['next']=1;$x['running']=true;$x['state']='adding';$x['ids']=array_intersect_key($ids,[3=>1]);
    set_transient($n,$x,3600);$wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name='a3'");$wpdb->query("DELETE FROM {$p}ews_employee_relationships WHERE employee_id=".(int)$ids[2]);""")
page = finish(adm)
e = employees()
sup = {r['employee_id']: r['related_employee_id'] for r in q("SELECT employee_id,related_employee_id FROM {p}ews_employee_relationships WHERE relationship_type='supervisor' AND active=1")}
check('a part that was cut off goes on: nobody twice, nobody lost, the manager put right', count() == before + 3 and state(page) == 'done' and 'Not added' not in page and sup.get(e['a1']['id']) == e['a2']['id'] and sup.get(e['a3']['id']) == e['a1']['id'],
      (count() - before, state(page), sup))
close(adm, page)

# Someone was added by hand between the preview and Add.
wipe()
upload(adm, csv([['Name', 'Email', 'Manager'], ['B One', 'b1@' + DOMAIN, ''], ['B Two', 'b2@' + DOMAIN, 'b1'], ['B Three', 'b3@' + DOMAIN, '']]))
page = adm.req(VIEW)[1]
php("$wpdb->insert($p.'ews_employees',['name'=>'By Hand','domain_name'=>'b1','email'=>'hand@company.example','active'=>1,'attendance_enabled'=>1]);")
press(adm, 'ews31_employees_import_apply', page)
page = finish(adm)
why = refusals(page)
check('a domain name taken since the preview: that row and the one under it are not added, the other is, and the page says so',
      'already has this domain name' in why.get(2, '') and 'row 2' in why.get(3, '') and 'b3' in employees() and 'b2' not in employees() and employees()['b1']['name'] == 'By Hand', why)
close(adm, page)

# ------------------------------------------------------------------ accounts and invitations
on('ews_feature_employee_accounts')
wipe()
php("wp_insert_user(['user_login'=>'imp.site','user_email'=>'site@%s','user_pass'=>wp_generate_password(20),'role'=>'subscriber']);" % DOMAIN)
team = csv([['Name', 'Email'], ['C One', 'c1@' + DOMAIN], ['C Two', 'c2@' + DOMAIN], ['Site User', 'site@' + DOMAIN]])
upload(adm, team)
page = adm.req(VIEW)[1]
check('accounts on: the choice, "no email" first, the number of emails on it (not for a user of the site)', re.search(r'value="none" checked', page) and 'email 2 invitation(s)' in page and 'no invitation</small>' in page and 'send 2 email(s)' in page)
press(adm, 'ews31_employees_import_apply', page)
page = finish(adm)
check('Add without choosing: nobody is emailed and nobody has an account', mails() == [] and all(not int(employees()[d]['wp_user_id'] or 0) for d in ('c1', 'c2', 'site')) and 'No email was sent' in page)
close(adm, page)

wipe()
php("wp_insert_user(['user_login'=>'imp.site','user_email'=>'site@%s','user_pass'=>wp_generate_password(20),'role'=>'subscriber']);" % DOMAIN)
upload(adm, team)
press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1], accounts='invite')
page = finish(adm)
e = employees()
check('Add with invitations: one email to each, with a link; the user of the site gets none, and the page says why',
      sorted(m['to'] for m in mails()) == ['c1@' + DOMAIN, 'c2@' + DOMAIN] and all('action=rp' in m['message'] for m in mails()) and state(page) == 'done' and '2 invitation(s) sent, 0 waiting' in page and 'belongs to a user of the site' in page, (mails(), state(page)))
u = json.loads(php("$u=get_user_by('email','c1@%s');echo wp_json_encode([$u->ID,$u->roles]);" % DOMAIN))
check('...the accounts are EWS Employee, linked', str(u[0]) == e['c1']['wp_user_id'] and u[1] == ['ews_employee'] and int(e['site']['wp_user_id'] or 0) == 0, (u, e['c1']['wp_user_id']))
close(adm, page)

wipe()
open(FAIL, 'w').write('0')
upload(adm, csv([['Name', 'Email']] + [['D %d' % i, 'd%d@%s' % (i, DOMAIN)] for i in range(6)]))
press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1], accounts='invite')
page = finish(adm)
check('the site cannot send email: everyone is added, it stops after three, and three are waiting', all('d%d' % i in employees() for i in range(6)) and state(page) == 'stopped' and '0 invitation(s) sent, 3 waiting' in page and 'Three invitations in a row' in page, state(page))
os.remove(FAIL)
r = upload(adm, b'', page='<form method="post" action="%s" enctype' % UPLOAD)
check('...a file from another tab does not push the waiting ones out', r.get('add_error') == ['unfinished'] and '3 waiting' in adm.req(VIEW)[1] and 'Leave the 3 waiting' in page, r)
press(adm, 'ews31_employees_import_run', page, resume=1)
page = finish(adm)
check('...email works again, "go on" sends the three that waited, once each', sorted(m['to'] for m in mails()) == ['d%d@%s' % (i, DOMAIN) for i in (3, 4, 5)] and state(page) == 'done', mails())
close(adm, page)

wipe()
upload(adm, csv([['Name', 'Email'], ['E 1', 'e1@' + DOMAIN], ['E 2', 'e2@' + DOMAIN]]))
press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1], accounts='invite')
page = adm.req(VIEW)[1]
press(adm, 'ews31_employees_import_run', page, stop=1)
page = adm.req(VIEW)[1]
check('Stop: nothing more is sent', state(page) == 'stopped' and mails() == [] and '2 waiting' in page, (state(page), mails()))
on('ews_feature_employee_accounts', 0)
press(adm, 'ews31_employees_import_run', page)
check('...an old page that goes on by itself does not take Stop back', mails() == [] and state(adm.req(VIEW)[1]) == 'stopped')
press(adm, 'ews31_employees_import_run', page, resume=1)
page = adm.req(VIEW)[1]
check('...accounts turned off meanwhile: still nothing, and the page says so', mails() == [] and 'was turned off' in page)
on('ews_feature_employee_accounts')
close(adm, page)

# Stop while the emails go out, each slow: the part at work hears it.
wipe()
open(FAIL, 'w').write('1.0')
upload(adm, csv([['Name', 'Email']] + [['M %d' % i, 'm%d@%s' % (i, DOMAIN)] for i in range(8)]))
press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1], accounts='invite')
page = adm.req(VIEW)[1]
part = threading.Thread(target=press, args=(adm, 'ews31_employees_import_run', page, True))
part.start(); time.sleep(2.5)
st, r, _ = press(adm, 'ews31_employees_import_run', page, True, stop=1)
part.join()
sent = len(mails())
page = finish(adm)
check('Stop during a part: it ends after the email it was at, no error, nothing more goes', 0 < sent < 6 and 'add_error' not in r and state(page) == 'stopped' and len(mails()) == sent and '%d waiting' % (8 - sent) in page, (sent, r, state(page)))
os.remove(FAIL)
# Failures are counted over the parts: a slow mail server fails only once or twice in each.
open(FAIL, 'w').write('0')
php("$n='ews_emp_add_progress_'.get_user_by('login','admin')->ID;$x=get_transient($n);$x['streak']=2;$x['state']='inviting';set_transient($n,$x,3600);set_transient(str_replace('progress','flag',$n),'go',3600);")
press(adm, 'ews31_employees_import_run', page)
page = adm.req(VIEW)[1]
check('two failures in the part before and one now: it stops', state(page) == 'stopped' and 'Three invitations in a row' in page and '%d waiting' % (7 - sent) in page, state(page))
os.remove(FAIL)
close(adm, page)

# Cut off between the last person added and the first invitation: everyone is still invited.
wipe()
upload(adm, csv([['Name', 'Email'], ['N 1', 'n1@' + DOMAIN], ['N 2', 'n2@' + DOMAIN]]))
press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1], accounts='invite')
x = php("$n='ews_emp_add_progress_'.get_user_by('login','admin')->ID;$x=get_transient($n);echo wp_json_encode([$x['next'],$x['queued'],$x['state']]);")
page = finish(adm)
check('the list of invitations is made when they start, from who was added', json.loads(x) == [2, False, 'adding'] and sorted(m['to'] for m in mails()) == ['n1@' + DOMAIN, 'n2@' + DOMAIN] and state(page) == 'done', (x, mails()))
close(adm, page)

# ------------------------------------------------------------------ two tabs, and progress that cannot be kept (review of PR #26)
def people(letter, n):
    return csv([['Name', 'Email']] + [['%s %d' % (letter, i), '%s%d@%s' % (letter.lower(), i, DOMAIN)] for i in range(n)])


def added(letter):
    return int(q("SELECT COUNT(*) AS n FROM {p}ews_employees WHERE email LIKE '%s%%@%s'" % (letter.lower(), DOMAIN))[0]['n'])


def sent_to(letter):
    return sorted(m['to'] for m in mails() if m['to'].startswith(letter.lower()))


def all_once(letter, n):
    return ['%s%d@%s' % (letter.lower(), i, DOMAIN) for i in range(n)]


def nosave(rule):
    open(NOSAVE, 'w').write(rule)


def being_read():
    """The late upload is past its first look and reads its file."""
    for _ in range(100):
        if os.path.exists(SLOW + '.reading'):
            return
        time.sleep(0.1)
    raise RuntimeError('the slow upload never began')


# A second tab reads a file while the first presses Add: the second may not throw the first one's work away.
wipe()
blank = adm.req(VIEW)[1]
upload(adm, people('R', 4))
page = adm.req(VIEW)[1]
open(SLOW, 'w').write('4')
late = {}
tab = threading.Thread(target=lambda: late.update(upload(adm, people('S', 2), 'late.csv', blank, True)))
tab.start(); being_read()
press(adm, 'ews31_employees_import_apply', page, True, accounts='invite')
tab.join(); os.remove(SLOW + '.reading')
page = adm.req(VIEW)[1]
check('two tabs: a file still being read does not wipe the import that began meanwhile', '4 of 4 employees added' in page and late.get('add_error') == ['unfinished'], (late, state(page), 'ews-ef-counts' in page))
page = finish(adm)
check('...which goes on to its end: everyone invited once', sent_to('r') == all_once('r', 4) and added('s') == 0 and state(page) == 'done', (sent_to('r'), state(page)))
close(adm, page)

# The result of the first file has not been seen yet: the late one does not take its place.
wipe()
blank = adm.req(VIEW)[1]
upload(adm, people('R', 1))
page = adm.req(VIEW)[1]
open(SLOW, 'w').write('4')
late = {}
tab = threading.Thread(target=lambda: late.update(upload(adm, people('S', 2), 'late.csv', blank, True)))
tab.start(); being_read()
press(adm, 'ews31_employees_import_apply', page, True)
tab.join(); os.remove(SLOW + '.reading')
page = adm.req(VIEW)[1]
check('...a finished one keeps its result on the page too', state(page) == 'done' and '1 of 1 employees added' in page and late.get('add_error') == ['other'], (late, state(page)))
close(adm, page)

# Closed while a part is at work: nothing of it is left behind to hold up the next file.
wipe()
open(FAIL, 'w').write('1.0')
upload(adm, people('T', 14))   # more than one part sends
press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1], accounts='invite')
page = adm.req(VIEW)[1]
part = threading.Thread(target=press, args=(adm, 'ews31_employees_import_run', page, True))
part.start(); time.sleep(1.5)
press(adm, 'ews31_employees_import_run', page, True, close=1)
part.join(); os.remove(FAIL)
r = upload(adm, people('U', 1))
page = adm.req(VIEW)[1]
check('closed while a part is at work: the next file is taken', 'add_error' not in r and 'ews-ef-counts' in page, r)
close(adm, page)

# The progress cannot be kept: nobody more is added than what the site can remember.
for after, most in ((0, 0), (2, 2)):
    wipe()
    upload(adm, people('V', 5))
    page = adm.req(VIEW)[1]
    nosave('progress:%d' % (after + 1))   # the first one is the start itself
    r = press(adm, 'ews31_employees_import_apply', page, accounts='invite')[1]
    n = added('v')
    page = adm.req(VIEW + '&add_error=' + r.get('add_error', [''])[0])[1]   # where the browser is sent
    check('progress not kept after %d writes: at most %d added, the page says so and does not go on by itself' % (after, most), n <= most and 'could not be kept' in page and '.click()' not in page, (n, state(page)))
    os.remove(NOSAVE)
    page = finish(adm)
    if state(page) != 'done':
        press(adm, 'ews31_employees_import_run', page, resume=1)
        page = finish(adm)
    check('...the site writes again: the rest are added, nobody twice, everyone invited once', added('v') == 5 and sent_to('v') == all_once('v', 5) and state(page) == 'done' and 'Not added' not in page, (added('v'), sent_to('v'), state(page)))
    close(adm, page)

# The same for the emails: none goes that the site cannot remember.
for after, most in ((0, 0), (3, 2)):
    wipe()
    upload(adm, people('W', 4))
    press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1], accounts='invite')
    page = adm.req(VIEW)[1]
    nosave('progress:%d' % after)
    press(adm, 'ews31_employees_import_run', page)
    press(adm, 'ews31_employees_import_run', page)
    n = len(sent_to('w'))
    page = adm.req(VIEW)[1]
    check('invitations, progress not kept after %d writes: at most %d sent' % (after, most), n <= most, (n, sent_to('w')))
    os.remove(NOSAVE)
    page = finish(adm)
    got = sent_to('w')
    check('...then the rest, and nobody gets two', len(got) == len(set(got)) and len(got) >= 3 and state(page) == 'done', got)
    close(adm, page)

# The start itself cannot be kept: nobody is added, the preview stays, and Add works later.
for what in ('job', 'progress'):
    wipe()
    upload(adm, people('X', 2))
    page = adm.req(VIEW)[1]
    nosave(what + ':0')
    st, r, _ = press(adm, 'ews31_employees_import_apply', page)
    n = added('x')
    os.remove(NOSAVE)
    page = adm.req(VIEW)[1]
    check('the start cannot be kept (%s): nobody is added, the page says so, the preview is still there' % what, n == 0 and r.get('add_error') and 'ews-ef-counts' in page, (n, r))
    press(adm, 'ews31_employees_import_apply', page)
    page = finish(adm)
    check('...and Add works later', added('x') == 2 and state(page) == 'done', (added('x'), state(page)))
    close(adm, page)

# A part that lost the database, and its lock with it, wakes up after another one went on: it does not write over what is newer.
wipe()
open(FAIL, 'w').write('2.0')
upload(adm, people('Z', 3))
press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1], accounts='invite')
page = adm.req(VIEW)[1]
part = threading.Thread(target=press, args=(adm, 'ews31_employees_import_run', page, True))
part.start(); time.sleep(1.2)
php("$n='ews_emp_add_progress_'.get_user_by('login','admin')->ID;$x=get_transient($n);$x['saves']+=5;$x['sent']=77;set_transient($n,$x,3600);")
part.join(); os.remove(FAIL)
check('a part that lost its lock does not write over newer progress, and sends no more', len(sent_to('z')) == 1 and php("echo get_transient('ews_emp_add_progress_'.get_user_by('login','admin')->ID)['sent'];") == '77', sent_to('z'))
finish(adm)
check('...and nobody gets two', sent_to('z') == all_once('z', 3), sent_to('z'))
close(adm, adm.req(VIEW)[1])

# A Stop of an older file does not stop this one.
wipe()
upload(adm, people('Q', 2))
php("set_transient('ews_emp_add_flag_'.get_user_by('login','admin')->ID,'an-older-file:stop',3600);")
press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1])
page = finish(adm)
check('a Stop left by an older file does not stop this one', added('q') == 2 and state(page) == 'done', state(page))
close(adm, page)

# Stop that cannot be written down stops all the same.
wipe()
upload(adm, people('Y', 3))
press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1], accounts='invite')
page = adm.req(VIEW)[1]
nosave('flag:0')
press(adm, 'ews31_employees_import_run', page, stop=1)
os.remove(NOSAVE)
check('Stop that cannot be written down: nothing is sent', sent_to('y') == [], sent_to('y'))
finish(adm)
close(adm, adm.req(VIEW)[1])

# An EWS Manager manages employees but may not create users.
php("(new WP_User(wp_insert_user(['user_login'=>'imp.mgr','user_email'=>'mgr@%s','user_pass'=>'imp-mgr-pass-1','role'=>'ews_manager'])));" % DOMAIN)
mgr = Session('imp.mgr', 'imp-mgr-pass-1')
if os.path.exists(MAIL):
    os.remove(MAIL)
wipe_keep = count()
upload(mgr, csv([['Name', 'Email'], ['F 1', 'f1@' + DOMAIN], ['F 2', 'mgr@' + DOMAIN]]))
page = mgr.req(VIEW)[1]
check('an EWS Manager: no choice of accounts, and not told which emails belong to users', counts(page)[0] == 2 and 'name="accounts"' not in page and 'A user of the site' not in page)
st, r, body = press(mgr, 'ews31_employees_import_apply', page, accounts='invite')
check('...a forged choice is refused whole', st == 403 and count() == wipe_keep and mails() == [], (st, r))
check('...each person has their own preview', 'ews-ef-counts' not in adm.req(VIEW)[1])
press(mgr, 'ews31_employees_import_apply', page)
finish(mgr)
check('...without it, they are added', count() == wipe_keep + 2 and mails() == [])

# ------------------------------------------------------------------ the job title column follows the organization chart
wipe()
on('ews_org_chart', "['enabled'=>1,'title_required'=>1]")
upload(adm, csv([['Name', 'Email', 'Job title'], ['G 1', 'g1@' + DOMAIN, 'Baker'], ['G 2', 'g2@' + DOMAIN, '']]))
page = adm.req(VIEW)[1]
check('organization chart with a required title: the title is shown, a row without one is refused', 'Baker' in page and 'job title is missing' in refusals(page).get(3, ''), refusals(page))
press(adm, 'ews31_employees_import_apply', page)
close(adm, finish(adm))
check('...and saved', employees()['g1']['job_title'] == 'Baker')
php("delete_option('ews_org_chart');")

# ------------------------------------------------------------------ the plan
wipe()
php("copy('%s',WPMU_PLUGIN_DIR.'/ews-e2e-licensing-mu.php');update_option('ews_e2e_hq',1,false);update_option('ews_e2e_hq_enforce',1,false);" % os.path.join(HERE, 'e2e_licensing_mu.php'))


def hq(**sign):
    php("update_option('ews_e2e_hq_queue',json_decode('%s',true),false);" % json.dumps([{'sign': sign}]))
    php("do_action_ref_array('ews_license_tick',[]);")


active = int(q('SELECT COUNT(*) AS n FROM {p}ews_employees WHERE active=1')[0]['n'])
hq(mode='full', status='active', limits={'max_employees': active + 3, 'max_daily_workers': 0})
hq(mode='full', status='active', limits={'max_employees': active + 3, 'max_daily_workers': 0})
page = adm.req(VIEW)[1]
check('the plan: the page says how many more fit', 'room for 3 more' in page, re.findall(r'data-add-left>[^<]*', page))
five = csv([['Name', 'Email']] + [['H %d' % i, 'h%d@%s' % (i, DOMAIN)] for i in range(5)])
upload(adm, five)
page = adm.req(VIEW)[1]
check('...five for three seats: no Add button, how many fit and how many rows to take out', 'data-add-over' in page and 'data-add-none' not in page and 'room for 3' in page and 'Take 2 row(s)' in page)
st, r, body = press(adm, 'ews31_employees_import_apply', page)
check('...Add sent anyway adds nobody', r.get('add_error') == ['seat_limit'] and not [d for d in employees() if d.startswith('h')], r)
upload(adm, csv([['Name', 'Email']] + [['H %d' % i, 'h%d@%s' % (i, DOMAIN)] for i in range(3)]))
page = adm.req(VIEW)[1]
f = fields(page, 'ews31_employees_import_apply')
check('...three for three seats: Add is there', 'data-add-none' in page and f is not None)
press(adm, 'ews31_employees_import_apply', page)
page = finish(adm)
check('...and all three are added, the plan is full', len([d for d in employees() if d.startswith('h')]) == 3 and state(page) == 'done')
close(adm, page)
# The part before was cut off with the plan now full: whoever is in the company already needs no new seat.
wipe()
upload(adm, csv([['Name', 'Email']] + [['K %d' % i, 'k%d@%s' % (i, DOMAIN)] for i in range(3)]))
press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1])
php("$n='ews_emp_add_progress_'.get_user_by('login','admin')->ID;$x=get_transient($n);$x['next']=2;$x['running']=true;$x['state']='adding';array_pop($x['ids']);set_transient($n,$x,3600);")
page = finish(adm)
check('...cut off at the last seat: goes on to the end', state(page) == 'done' and '3 of 3 employees added' in page, state(page))
close(adm, page)
# A seat taken between two parts.
wipe()
upload(adm, csv([['Name', 'Email']] + [['L %d' % i, 'l%d@%s' % (i, DOMAIN)] for i in range(3)]))
press(adm, 'ews31_employees_import_apply', adm.req(VIEW)[1])
php("$n='ews_emp_add_progress_'.get_user_by('login','admin')->ID;$x=get_transient($n);$x['next']=1;$x['state']='adding';$x['ids']=array_slice($x['ids'],0,1,true);set_transient($n,$x,3600);"
    "$wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name IN ('l1','l2')\");$wpdb->insert($p.'ews_employees',['name'=>'Taken','domain_name'=>'taken','email'=>'t@company.example','active'=>1,'attendance_enabled'=>1]);")
page = finish(adm)
check('...a seat taken by someone else meanwhile: it stops before passing the plan, and says so', state(page) == 'stopped' and 'no room for everyone left' in page and 'l1' not in employees() and 'l0' in employees(), state(page))

hq(mode='limited', status='past_due', next_mode='blocked', next_at_offset=40 * 86400, limits={'max_employees': 100, 'max_daily_workers': 0})
page = adm.req(VIEW)[1]
n = count()
check('limited mode: the page opens without Go on or an upload', 'data-add-go' not in page and 'name="employees_file"' not in page and state(page) == 'stopped' and 'Add the rest' not in page and 'data-add-paused' in page and 'name="close"' not in page)
for a in ('ews31_employees_template', 'ews31_employees_import', 'ews31_employees_import_apply', 'ews31_employees_import_run'):
    st, r, _ = adm.post(a, _wpnonce='e2e')
    check('limited mode: %s is paused' % a, st == 303 and 'wfo_sub' in r, (st, r))
php("$wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%ews_emp_add_%'\");")
check('limited mode: with nothing under way the page says that adding is paused', 'data-add-paused' in adm.req(VIEW)[1] and count() == n)

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
