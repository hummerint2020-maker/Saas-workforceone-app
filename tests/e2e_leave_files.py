"""Leave attachments (3.31.174, docs/tasks/leave-attachments.md, mockups docs/mockups/leave-attachments/), HTTP on a real site.

Pins: off by default (no field, no tiles, the handlers refuse, no table, the permission hidden); turning it on is refused while
private files open by a direct link, and makes the table and the permission when it is allowed; the Leaves page's Files rule;
a new request with a required type (refused without a file), the wrong kind, too many files; a photo saved without its EXIF
(the place it was taken) and a PDF; who may open them (the employee, every level of the path, HR's permission, administrators;
not another employee, not logged out) and how (the sniffed type, nosniff, never cached, a photo in a sandbox); adding and
removing while it waits, add only after level 1, locked once decided, never the last file of a required type; the Requests
Hub's links and the report's count; the retention cleanup (also with the feature off); switched off again, nothing shows.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_leave_files.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes Workforce One leave data.
"""
import base64, html, json, os, re, shutil, sys, urllib.error, urllib.parse, urllib.request, uuid

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import B, NoRedirect, Session, S, check, d, php, q, results, wp, HERE  # noqa: E402

PRIV = os.path.join(S, 'wfo-private-leave-files')
MU = "WPMU_PLUGIN_DIR.'/ews-e2e-leave-files-dir.php'"
DIR = os.path.join(PRIV, 'workforce-one-leave-files')

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
# Every plugin option is put back at the end (the Features form saves the other switches too).
php("""file_put_contents(getenv('S').'/leave_files_saved.ser',serialize(['o'=>$wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%' AND option_name NOT LIKE '%transient%'",ARRAY_A),
    'w'=>$wpdb->get_results("SELECT id,approval_mode,active FROM {$p}ews_approval_workflows",ARRAY_A)]));""")
php("@unlink(%s); $wpdb->query(\"DROP TABLE IF EXISTS {$p}ews_leave_files\"); foreach(['ews_feature_leave_files','ews_leave_files','ews_leave_files_table','ews_private_files_check'] as $o) delete_option($o); $wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%%transient%%ews\\_lfv\\_%%'\");" % MU)   # opened today, by an earlier run
shutil.rmtree(PRIV, ignore_errors=True)
ids = json.loads(php("""
    $eid=(int)json_decode(file_get_contents(getenv('S').'/ids.json'))->eid;
    foreach(['ews_leave_requests','ews_leave_balances','ews_approval_requests','ews_approval_steps','ews_notifications','ews_audit_log'] as $t) $wpdb->query("DELETE FROM {$p}$t");
    update_option('ews_feature_my_approvals',1,false); update_option('ews_working_days',[0,1,2,3,4,5,6],false);
    $sick=(int)$wpdb->get_var("SELECT id FROM {$p}ews_leave_types WHERE name='Sick Leave'");
    if(!$sick){$wpdb->insert($p.'ews_leave_types',['name'=>'Sick Leave','annual_entitlement'=>15,'deduct_balance'=>0,'active'=>1]);$sick=(int)$wpdb->insert_id;}
    $wpdb->query("UPDATE {$p}ews_leave_types SET active=1,deduct_balance=0,kind='planned',after_days=0 WHERE id=$sick");
    $annual=(int)$wpdb->get_var("SELECT id FROM {$p}ews_leave_types WHERE name='Annual Leave'");
    $wpdb->query("UPDATE {$p}ews_leave_types SET active=1,deduct_balance=0,kind='planned',after_days=0 WHERE id=$annual");
    $mk=function($login,$cap)use($wpdb,$p){$u=username_exists($login)?:wp_create_user($login,$login.'pass',$login.'@example.com');$o=new WP_User($u);$o->set_role('subscriber');foreach((array)$o->caps as $c=>$v)if(strpos($c,'ews_')===0)$o->remove_cap($c);if($cap)$o->add_cap($cap);return (int)$u;};
    $m1=$mk('lfmgr1','');$m2=$mk('lfmgr2','');$hr=$mk('lfhr','ews_view_leave_files');$ot=$mk('lfother','');
    $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name IN ('lfmgr1','lfmgr2','lfhr','lfother')");
    foreach(['lfmgr1'=>$m1,'lfmgr2'=>$m2,'lfhr'=>$hr,'lfother'=>$ot] as $l=>$u)$wpdb->insert($p.'ews_employees',['name'=>ucfirst($l),'domain_name'=>$l,'email'=>$l.'@example.com','wp_user_id'=>$u,'active'=>1,'attendance_enabled'=>1]);
    // Leave approvals: two levels, each a named person.
    $wf=(int)$wpdb->get_var("SELECT id FROM {$p}ews_approval_workflows WHERE workflow_key='vacation'");
    $wpdb->query("DELETE FROM {$p}ews_approval_workflow_steps WHERE workflow_id=".$wf);
    $wpdb->update($p.'ews_approval_workflows',['approval_mode'=>'LEVEL_2','active'=>1],['id'=>$wf]);
    foreach([1=>$m1,2=>$m2] as $i=>$u)$wpdb->insert($p.'ews_approval_workflow_steps',['workflow_id'=>$wf,'step_order'=>$i,'step_type'=>'APPROVAL','resolver_type'=>'SPECIFIC_USER','resolver_value'=>(string)$u,'required'=>1,'active'=>1]);
    echo wp_json_encode(['emp'=>$eid,'sick'=>$sick,'annual'=>$annual]);
""").splitlines()[-1])
E, SICK, ANNUAL = ids['emp'], ids['sick'], ids['annual']

# A real JPEG with an EXIF block carrying a place, a PNG, a PDF, an SVG.
JPEG = base64.b64decode(php("""$i=imagecreatetruecolor(40,30); imagefill($i,0,0,imagecolorallocate($i,200,60,60)); ob_start(); imagejpeg($i,null,90); $j=ob_get_clean();
    $exif="Exif\\0\\0GPS-LAT-30.0444-LON-31.2357"; $app1="\\xFF\\xE1".pack('n',strlen($exif)+2).$exif; echo base64_encode(substr($j,0,2).$app1.substr($j,2));""").splitlines()[-1])
PNG = bytes.fromhex('89504e470d0a1a0a0000000d4948445200000001000000010806000000'
                    '1f15c4890000000d49444154789c6360000002000154a24f5d0000000049454e44ae426082')
PDF = b'%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n'
SVG = b'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'

emp, adm = Session('emp1', 'emp1pass'), Session('admin', 'admin')
m1, m2, hr, other = Session('lfmgr1', 'lfmgr1pass'), Session('lfmgr2', 'lfmgr2pass'), Session('lfhr', 'lfhrpass'), Session('lfother', 'lfotherpass')


def multipart(s, fields, files):
    """POST to admin-post.php with files: [(name, filename, content type, bytes)]. Returns the redirect's query args."""
    boundary = uuid.uuid4().hex
    body = b''
    for k, v in fields.items():
        body += ('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n' % (boundary, k, v)).encode()
    for name, fn, ct, data in files:
        body += ('--%s\r\nContent-Disposition: form-data; name="%s"; filename="%s"\r\nContent-Type: %s\r\n\r\n' % (boundary, name, fn, ct)).encode() + data + b'\r\n'
    body += ('--%s--\r\n' % boundary).encode()
    req = urllib.request.Request(B + '/wp-admin/admin-post.php', data=body, headers={'Content-Type': 'multipart/form-data; boundary=' + boundary})
    try:
        r = s.op.open(req)
        loc = r.headers.get('Location', '')
    except urllib.error.HTTPError as e:
        loc = e.headers.get('Location', '')
    return {k: v[0] for k, v in urllib.parse.parse_qs(urllib.parse.urlparse(loc).query).items()}


def ask(files, type_id=None, start=None, end=None):
    n = emp.nonce('ews_vacation_request_create', 'requests') or emp.nonce('ews_vacation_request_create')
    return multipart(emp, {'action': 'ews_vacation_request_create', '_wpnonce': n, 'leave_type_id': type_id or SICK, 'start_date': start or d(5), 'end_date': end or d(5), 'reason': 'Flu'}, files)


def leaves():
    return q("SELECT id,status FROM {p}ews_leave_requests ORDER BY id")


def files_of(lid, live=True):
    return q("SELECT * FROM {p}ews_leave_files WHERE leave_request_id=%d%s ORDER BY id" % (lid, ' AND deleted_at IS NULL' if live else ''))


def fetch(s, url):
    st, body, h = s.req(html.unescape(url).replace(B, ''))
    return st, h


def nonce_as(sess, login, action):
    """A nonce made by WordPress for that session's user (as a page would print it)."""
    jar = [x for x in [hh for hh in sess.op.handlers if hasattr(hh, 'cookiejar')][0].cookiejar if x.name.startswith('wordpress_logged_in_')][0]
    return php("$_COOKIE[LOGGED_IN_COOKIE]=%s; wp_set_current_user((int)get_user_by('login','%s')->ID); echo wp_create_nonce('%s');" % (json.dumps(urllib.parse.unquote(jar.value)), login, action)).strip().splitlines()[-1]


def features_nonce():
    pg = adm.req('/wp-admin/admin.php?page=ews31-features')[1]
    for form in re.findall(r'<form.*?</form>', pg, re.S):
        if 'value="ews31_features_save"' in form:
            m = re.search(r'name="_wpnonce" value="([^"]+)"', form)
            return m.group(1) if m else ''
    return ''


def turn(on, months='12'):
    data = {'_wpnonce': features_nonce(), 'leave_files_present': '1', 'lf_months': months}
    if on:
        data['leave_files_enabled'] = '1'
    st, qs, _ = adm.post('ews31_features_save', **data)
    # The form saves every other switch too: keep My approvals on for the rest.
    php("update_option('ews_feature_my_approvals',1,false);")
    return qs


def card(sess, lid):
    pg = sess.req('/app/?ews_view=approvals')[1]
    for a in re.findall(r'<article class="wfo-apv-item.*?</article>', pg, re.S):
        if 'name="request_id" value="%d"' % lid in a:
            return a.replace('&#038;', '&amp;')
    return ''


def mine(lid):
    pg = emp.req('/app/?ews_view=requests')[1]
    m = re.search(r'<article class="wfo-apv-item[^"]*" data-req="leave-%d">.*?</article>' % lid, pg, re.S)
    return m.group(0).replace('&#038;', '&amp;') if m else ''


def decide(sess, lid, decision='approve'):
    a = card(sess, lid)
    form = re.search(r'<form[^>]*data-apv-form.*?</form>', a, re.S)
    fields = dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', form.group(0))) if form else {}
    fields['decision'] = decision
    return sess.post(fields.pop('action', 'ews_vacation_request_respond'), **fields)


# ---------------------------------------------------------------- off (the default): as before
pg = emp.req('/app/?ews_view=requests')[1]
check('off: no files field on the leave form, no multipart form', 'data-lf-field' not in pg and 'name="leave_files[]"' not in pg and 'data-files=' not in pg)
check('off: no files table is made', php("echo $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$p.'ews_leave_files'))?'y':'n';").strip().endswith('n'))
st, h = fetch(emp, '/wp-admin/admin-post.php?action=ews_leave_file&id=1&_wpnonce=' + nonce_as(emp, 'emp1', 'ews_leave_file_1'))
check('off: the file address answers 404', st == 404, st)
check('off: the Leaves page has no Files field', 'name="files_rule"' not in adm.req('/wp-admin/admin.php?page=ews31-leaves')[1])
check('off: "See leave attachments" is not on the Roles page', 'See leave attachments' not in adm.req('/wp-admin/admin.php?page=ews31-roles')[1])
check('off: the Features page shows the card, switched off', 'id="ews-leave-files"' in adm.req('/wp-admin/admin.php?page=ews31-features')[1])

# ---------------------------------------------------------------- turning it on
php("update_option('ews_private_files_check',['at'=>time(),'status'=>'exposed','where'=>'uploads'],false);")
qs = turn(True)
check('refused while private files open by a direct link (owner Q8)', qs.get('features_error') == 'lf_exposed' and php("echo (int)get_option('ews_feature_leave_files');").strip().endswith('0'), qs)
check('...and nothing was made', php("echo $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$p.'ews_leave_files'))?'y':'n';").strip().endswith('n'))
# Files kept outside the website folder (WFO_PRIVATE_DIR): nothing to ask the site.
php("$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); file_put_contents(%s,\"<?php add_filter('wfo_private_dir',function(){return '%s';});\"); delete_option('ews_private_files_check');" % (MU, PRIV))
qs = turn(True)
check('turned on: saved, the table made, the cleanup told', 'features_error' not in qs and php("echo (int)get_option('ews_feature_leave_files').(int)get_option('ews_leave_files_table');").strip().endswith('11')
      and php("echo $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$p.'ews_leave_files'))?'y':'n';").strip().endswith('y'), qs)
check('...in the Audit Log', len(q("SELECT id FROM {p}ews_audit_log WHERE action='leave_files_feature_update' AND details='enabled'")) == 1)
check('..."See leave attachments" on the Roles page, given to EWS Administrator', 'See leave attachments' in adm.req('/wp-admin/admin.php?page=ews31-roles')[1]
      and php("echo get_role('ews_administrator')->has_cap('ews_view_leave_files')?'y':'n';").strip().endswith('y'))
pg = emp.req('/app/?ews_view=requests')[1]
check('on, but no type takes files yet: no field', 'data-lf-field' not in pg)

# ---------------------------------------------------------------- the Leaves page: Sick Leave required
lp = adm.req('/wp-admin/admin.php?page=ews31-leaves')[1]
check('the Leaves page has a Files field for each type', lp.count('name="files_rule"') >= 2)
form = [f for f in re.findall(r'<form.*?</form>', lp, re.S) if 'name="id" value="%d"' % SICK in f][0]
fields = dict(re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"', form))
fields.update({'name': 'Sick Leave', 'annual_entitlement': '15', 'paid_percent': '100', 'kind': 'planned', 'carry_mode': 'none', 'active': '1', 'files_rule': 'required'})
fields.pop('deduct_balance', None)
adm.post(fields.pop('action'), **fields)
check('Sick Leave set to "Required" is saved (only what differs from the defaults)', json.loads(php("echo wp_json_encode(get_option('ews_leave_files'));").splitlines()[-1]) == {'types': {str(SICK): 'required'}})
check('...and audited with the type', len(q("SELECT id FROM {p}ews_audit_log WHERE action='leave_type_update' AND details LIKE '%%files required%%'")) == 1)
pg = emp.req('/app/?ews_view=requests')[1]
check('the leave form takes files now: multipart, the field, each type\'s rule', 'enctype="multipart/form-data"' in pg and 'data-lf-field' in pg and 'data-files="required"' in pg and 'data-files="none"' in pg)
check('...with the camera and the gallery buttons', 'capture="environment"' in pg and 'accept="image/*,application/pdf"' in pg)

# ---------------------------------------------------------------- a new request
before = len(leaves())
check('a required type without a file is refused, nothing saved', ask([]).get('leave_error') == 'files_required' and len(leaves()) == before)
check('an SVG is refused (only a photo or a PDF)', ask([('leave_files[]', 'x.svg', 'image/svg+xml', SVG)]).get('leave_error') == 'files_kind' and len(leaves()) == before)
check('an HTML file named .jpg is refused (the kind is read from the bytes)', ask([('leave_files[]', 'x.jpg', 'image/jpeg', b'<html><script>1</script>')]).get('leave_error') == 'files_kind')
check('a WebP is refused (not one of the owner\'s kinds)', ask([('leave_files[]', 'x.webp', 'image/webp', b'RIFF\x24\x00\x00\x00WEBPVP8 ' + b'\x00' * 24)]).get('leave_error') == 'files_kind')
check('4 files are refused (up to 3)', ask([('leave_files[]', 'a%d.png' % i, 'image/png', PNG) for i in range(4)]).get('leave_error') == 'files_count' and len(leaves()) == before)
check('...and nothing refused was left in the folder', not os.path.isdir(DIR) or not [f for f in os.listdir(DIR) if not f.startswith('.') and f != 'index.php' and f != 'web.config'])
qs = ask([('leave_files[]', 'تقرير طبي.jpg', 'image/jpeg', JPEG), ('leave_files[]', 'prescription.pdf', 'application/pdf', PDF)])
L1 = int(leaves()[-1]['id']) if len(leaves()) > before else 0
rows = files_of(L1)
check('a photo and a PDF are sent with the request', 'leave_sent' in qs and len(rows) == 2 and [r['kind'] for r in rows] == ['jpeg', 'pdf'], (qs, rows))
check('...their names as uploaded, kept for showing only; random names on disk', rows and rows[0]['orig_name'] == 'تقرير طبي.jpg' and re.match(r'^[A-Za-z0-9]{32}\.jpg$', rows[0]['file_key']), rows)
disk = open(os.path.join(DIR, rows[0]['file_key']), 'rb').read() if rows and os.path.isfile(os.path.join(DIR, rows[0]['file_key'])) else b''
check('...kept outside the website folder (WFO_PRIVATE_DIR)', disk != b'')
check('...the photo saved again without its EXIF: no place it was taken', disk.startswith(b'\xff\xd8') and b'GPS-LAT' not in disk, len(disk))
check('the approvers are told it has a file', len(q("SELECT id FROM {p}ews_notifications WHERE message LIKE '%%2 files attached%%'")) >= 1)
check('the request is audited with its files', len(q("SELECT id FROM {p}ews_audit_log WHERE action='leave_request' AND details LIKE '%%2 file(s)%%'")) == 1)

# ---------------------------------------------------------------- who may open them
c = card(m1, L1)
links = [html.unescape(u) for u in re.findall(r'href="([^"]*action=ews_leave_file&amp;id=\d+[^"]*)"', c)]
check('level 1 sees them on My approvals, before Approve and Reject', len(links) == 2 and c.find('wfo-lf') < c.find('wfo-apv-acts') and 'data-wfo-photo' in c, (len(links), c[:300]))
check('...nothing is loaded with the page: the photo is a "Show" button that opens it (owner)', '<img' not in c and 'wfo-lf-show' in c)
st, h = fetch(m1, links[0]) if links else (0, {})
check('level 1 opens the photo: its sniffed type, nosniff, never cached, in a sandbox', st == 200 and h.get('Content-Type') == 'image/jpeg' and h.get('X-Content-Type-Options') == 'nosniff'
      and 'no-store' in h.get('Cache-Control', '') and 'sandbox' in h.get('Content-Security-Policy', ''), (st, h))
check('...under a name of its own, the uploaded one only for saving (filename*)', 'filename="leave-%d-1.jpg"' % L1 in h.get('Content-Disposition', '') and "filename*=UTF-8''" in h.get('Content-Disposition', ''), h.get('Content-Disposition'))
st, h = fetch(m1, links[1]) if len(links) > 1 else (0, {})
check('...and the PDF, shown in the browser', st == 200 and h.get('Content-Type') == 'application/pdf' and h.get('Content-Disposition', '').startswith('inline'), (st, h.get('Content-Type')))
check('opening one is audited, once a day per person and file', len(q("SELECT id FROM {p}ews_audit_log WHERE action='leave_file_viewed'")) == 2)
fetch(m1, links[0])
check('...not again the same day', len(q("SELECT id FROM {p}ews_audit_log WHERE action='leave_file_viewed'")) == 2)
fid = int(files_of(L1)[0]['id'])
for who, sess, login, want in [('the employee', emp, 'emp1', 200), ('level 2 (still waiting)', m2, 'lfmgr2', 200), ('HR (See leave attachments)', hr, 'lfhr', 200),
                               ('an administrator', adm, 'admin', 200), ('another employee', other, 'lfother', 403)]:
    st, _ = fetch(sess, '/wp-admin/admin-post.php?action=ews_leave_file&id=%d&_wpnonce=%s' % (fid, nonce_as(sess, login, 'ews_leave_file_%d' % fid)))
    check('%s: %d' % (who, want), st == want, st)
anon = Session.__new__(Session)
anon.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(), NoRedirect)
st, _, h = anon.req('/wp-admin/admin-post.php?action=ews_leave_file&id=%d&_wpnonce=x' % fid)
check('logged out: sent to the login page', st in (301, 302) and 'wp-login.php' in h.get('Location', ''), (st, h.get('Location')))
check('the employee sees their own files on My requests, with remove and "Add a file"', mine(L1).count('ews_leave_file_remove') == 2 and 'ews_leave_file_add' in mine(L1))

# ---------------------------------------------------------------- adding and removing while it waits
def add(lid, files):
    a = mine(lid)
    m = re.search(r'name="action" value="ews_leave_file_add"><input type="hidden" name="leave_id" value="%d"><input type="hidden" name="_wpnonce" value="([^"]+)"' % lid, a)
    return multipart(emp, {'action': 'ews_leave_file_add', 'leave_id': lid, '_wpnonce': m.group(1) if m else 'x'}, files)


def remove(fid):
    return emp.post('ews_leave_file_remove', file_id=fid, _wpnonce=nonce_as(emp, 'emp1', 'ews_leave_file_remove_%d' % fid))[1]


check('a third file is added while it waits', add(L1, [('leave_files[]', 'scan.png', 'image/png', PNG)]).get('lf_done') == 'added' and len(files_of(L1)) == 3)
check('...not a fourth', add(L1, [('leave_files[]', 'more.png', 'image/png', PNG)]).get('lf_error') in ('files_count', None) and len(files_of(L1)) == 3)
check('another employee cannot add to it', multipart(other, {'action': 'ews_leave_file_add', 'leave_id': L1, '_wpnonce': nonce_as(other, 'lfother', 'ews_leave_file_add_%d' % L1)},
                                                        [('leave_files[]', 'x.png', 'image/png', PNG)]).get('lf_error') == 'access' and len(files_of(L1)) == 3)
third = int(files_of(L1)[-1]['id'])
key3 = files_of(L1)[-1]['file_key']
check('the employee removes one before anyone decided', remove(third).get('lf_done') == 'removed' and len(files_of(L1)) == 2)
# The connection lost while a file is saved or removed (3.31.227, docs/tasks/leave-atomic.md): the rows and the files on disk stay as they were.
JR = php("echo WPMU_PLUGIN_DIR;") + '/ews-e2e-journey.php'
shutil.copy(os.path.join(HERE, 'e2e_journey_mu.php'), JR)
disk = sorted(os.listdir(DIR))
for where in ('ews_leave_files` (', 'COMMIT'):
    php("update_option('ews_e2e_jr',['cut'=>'%s']);" % where)
    lost = add(L1, [('leave_files[]', 'scan.png', 'image/png', PNG)])
    php("delete_option('ews_e2e_jr');")
    check('the connection lost at %s: the file is not added, nor left on disk' % where, lost.get('lf_error') == 'save' and len(files_of(L1)) == 2 and sorted(os.listdir(DIR)) == disk, (lost, os.listdir(DIR), disk))
php("update_option('ews_e2e_jr',['cut'=>'COMMIT']);")
lost = remove(int(files_of(L1)[-1]['id']))
php("delete_option('ews_e2e_jr');")
check('the connection lost while one is removed: it is still there, and its file', lost.get('lf_error') == 'save' and len(files_of(L1)) == 2 and sorted(os.listdir(DIR)) == disk, (lost, os.listdir(DIR), disk))
os.remove(JR)
check('...its row stays (deleted by the employee), the file is gone', q("SELECT deleted_why FROM {p}ews_leave_files WHERE id=%d" % third)[0]['deleted_why'] == 'employee' and not os.path.isfile(os.path.join(DIR, key3)))
check('another employee cannot remove one', other.post('ews_leave_file_remove', file_id=int(files_of(L1)[0]['id']), _wpnonce=nonce_as(other, 'lfother', 'ews_leave_file_remove_%d' % int(files_of(L1)[0]['id'])))[1].get('lf_error') == 'access')
decide(m1, L1)
check('level 1 approved: it still waits for level 2', leaves()[-1]['status'] == 'Pending')
check('after level 1: removing is refused (owner Q4)', remove(int(files_of(L1)[0]['id'])).get('lf_error') == 'files_acted' and len(files_of(L1)) == 2)
check('...adding still works', add(L1, [('leave_files[]', 'late.pdf', 'application/pdf', PDF)]).get('lf_done') == 'added' and len(files_of(L1)) == 3)
check('...and level 1, who decided, can still open them', fetch(m1, '/wp-admin/admin-post.php?action=ews_leave_file&id=%d&_wpnonce=%s' % (fid, nonce_as(m1, 'lfmgr1', 'ews_leave_file_%d' % fid)))[0] == 200)
decide(m2, L1)
check('level 2 approved: the request is approved', q("SELECT status FROM {p}ews_leave_requests WHERE id=%d" % L1)[0]['status'] == 'Approved')
check('decided: nothing can be added', add(L1, [('leave_files[]', 'x.png', 'image/png', PNG)]).get('lf_error') in ('files_locked', None) and len(files_of(L1)) == 3)
check('...or removed', remove(int(files_of(L1)[0]['id'])).get('lf_error') == 'files_locked')
check('...My requests says the files are locked', 'ews_leave_file_add' not in mine(L1) and 'ews_leave_file_remove' not in mine(L1) and 'wfo-lf-tile' in mine(L1))

# The last file of a required type cannot be removed.
qs = ask([('leave_files[]', 'one.png', 'image/png', PNG)], start=d(9), end=d(9))
L2 = int(leaves()[-1]['id'])
check('a second request with one file', 'leave_sent' in qs and len(files_of(L2)) == 1)
check('...its only file of a required type cannot be removed', remove(int(files_of(L2)[0]['id'])).get('lf_error') == 'files_last' and len(files_of(L2)) == 1)
check('...nor is its × shown', 'ews_leave_file_remove' not in mine(L2))

# ---------------------------------------------------------------- the Requests Hub
hub = adm.req('/wp-admin/admin.php?page=ews31-requests')[1].replace('&#038;', '&amp;')
check('the Requests Hub: the waiting leave\'s files as links for an administrator', 'action=ews_leave_file&amp;id=%d' % int(files_of(L2)[0]['id']) in hub)

# A type made required later: a request without a file is marked, not blocked (owner Q5).
php("$wpdb->query(\"UPDATE {$p}ews_leave_types SET name='Sick Leave' WHERE id=%d\");" % SICK)
php("update_option('ews_leave_files',['types'=>[%d=>'optional']],false);" % SICK)
qs = ask([], start=d(12), end=d(12))
L3 = int(leaves()[-1]['id'])
check('an optional type: sent without a file', 'leave_sent' in qs and len(files_of(L3)) == 0)
php("update_option('ews_leave_files',['types'=>[%d=>'required']],false);" % SICK)
check('...made required later: the approver sees "No file attached" and can still decide', 'No file attached' in card(m1, L3) and 'wfo-apv-acts' in card(m1, L3))

# ---------------------------------------------------------------- retention (also with the feature off)
php("update_option('ews_feature_leave_files',0,false); $wpdb->query(\"UPDATE {$p}ews_leave_requests SET start_date='2020-01-05',end_date='2020-01-06' WHERE id=%d\");" % L1)
keys = [r['file_key'] for r in files_of(L1)]
n = php("$m=new EWS_Manager_V31_1(); echo (int)$m->leave_files_purge();").strip().splitlines()[-1]
check('the daily cleanup deletes the files of a leave that ended more than 12 months ago, also switched off', n == '3' and not files_of(L1) and not any(os.path.isfile(os.path.join(DIR, k)) for k in keys), n)
check('...their rows stay (deleted by retention), the request stays', len(q("SELECT id FROM {p}ews_leave_files WHERE leave_request_id=%d AND deleted_why='retention'" % L1)) == 3 and q("SELECT status FROM {p}ews_leave_requests WHERE id=%d" % L1)[0]['status'] == 'Approved')
check('...once in the Audit Log', len(q("SELECT id FROM {p}ews_audit_log WHERE action='leave_files_purged'")) == 1)
check('...a waiting request\'s files are never deleted', len(files_of(L2)) == 1)
php("update_option('ews_feature_leave_files',1,false);")
check('the employee\'s request says its files were deleted after 12 months', '3 files deleted' in mine(L1) and '12 months' in mine(L1))

# ---------------------------------------------------------------- the HR page (owner, 2026-11-30): decided leaves too
st, hp, _ = hr.req('/wp-admin/admin.php?page=ews31-leave-files')
hp = hp.replace('&#038;', '&amp;')
check('HR ("See leave attachments") opens wp-admin → Leave attachments', st == 200 and hp.count('data-lf-row') == 2, (st, hp.count('data-lf-row')))
check('...a decided leave whose files were deleted says so', '3 files deleted after 12 months' in hp)
m = re.search(r'href="([^"]*action=ews_leave_file&amp;id=%d[^"]*)"' % int(files_of(L2)[0]['id']), hp)
check('...a file of a waiting one opens for HR from there', m is not None and fetch(hr, m.group(1))[0] == 200)
check('...the filters: by employee, and a month with none', hr.req('/wp-admin/admin.php?page=ews31-leave-files&emp=%d' % E)[1].count('data-lf-row') == 2
      and hr.req('/wp-admin/admin.php?page=ews31-leave-files&month=2019-01')[1].count('data-lf-row') == 0)
lp = adm.req('/wp-admin/admin.php?page=ews31-leaves')[1]
check('it is a tab of the Leaves page (owner): "Leave attachments" next to "Types and balances"', 'page=ews31-leave-files' in lp and 'Leave attachments</a>' in lp)
ap = adm.req('/wp-admin/admin.php?page=ews31-leave-files')[1]
check('...and opened, the Leaves tab bar with it active', 'Leave Management' in ap and re.search(r'nav-tab nav-tab-active"[^>]*>Leave attachments<', ap) is not None)
check('...HR, who may not open the Leaves page, has it on its own', 'Leave Management' not in hp and 'page=ews31-leaves"' not in hp)
st, op, _ = other.req('/wp-admin/admin.php?page=ews31-leave-files')
check('...another employee cannot open it', 'data-lf-row' not in op, st)

# ---------------------------------------------------------------- switched off again
turn(False)
check('switched off: no field, no tiles, the address answers 404', 'data-lf-field' not in emp.req('/app/?ews_view=requests')[1] and 'wfo-lf' not in card(m1, L2)
      and fetch(m1, '/wp-admin/admin-post.php?action=ews_leave_file&id=%d&_wpnonce=%s' % (fid, nonce_as(m1, 'lfmgr1', 'ews_leave_file_%d' % fid)))[0] == 404)
check('...and the HR page is gone from the menu', 'data-lf-row' not in hr.req('/wp-admin/admin.php?page=ews31-leave-files')[1] and 'ews31-leave-files' not in adm.req('/wp-admin/admin.php?page=ews31-leaves')[1])
check('...the files are kept (only the cleanup deletes them)', len(files_of(L2)) == 1 and os.path.isfile(os.path.join(DIR, files_of(L2)[0]['file_key'])))

# ---------------------------------------------------------------- put everything back
php("@unlink(%s);" % MU)
php("""$s=unserialize(file_get_contents(getenv('S').'/leave_files_saved.ser'));
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%' AND option_name NOT LIKE '%transient%'");
    foreach($s['o'] as $o)$wpdb->insert($wpdb->options,$o);
    foreach($s['w'] as $w)$wpdb->update($p.'ews_approval_workflows',['approval_mode'=>$w['approval_mode'],'active'=>$w['active']],['id'=>$w['id']]);
    $wpdb->query("DROP TABLE IF EXISTS {$p}ews_leave_files"); wp_cache_flush();
    foreach(['ews_leave_requests','ews_approval_requests','ews_approval_steps'] as $t) $wpdb->query("DELETE FROM {$p}$t");""")
shutil.rmtree(PRIV, ignore_errors=True)
print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
