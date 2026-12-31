"""Offline mode of the installed app (3.31.183, docs/tasks/offline-mode.md), server side: off by default and off changes nothing
(the service worker byte for byte, the app page, the endpoints), the Features switch and what it needs, the headers that let the
service worker keep a page, the phone's key and the server's time, and presses sent later: signed and checked, accepted
automatically, sent to the manager as a correction, waiting for a Sign In, refused, answered once, and the key revoked on Log out.
The behaviour on a phone (IndexedDB, the service worker, the saved pages) is in tests/offline_mode_browser.js.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_offline_mode.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site.
"""
import base64, datetime, html, json, os, re, sys, time, urllib.parse, urllib.request, uuid
from html.parser import HTMLParser

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import B, Session, check, php, q, results, wp, HERE  # noqa: E402

PAGE = '/wp-admin/admin.php?page=ews31-features'
CAIRO = (30.0445, 31.2358)


class Form(HTMLParser):
    """The Features form's fields as the browser would send them."""
    def __init__(self):
        super().__init__()
        self.inside, self.data, self.area, self.select = False, [], None, None

    def handle_starttag(self, tag, a):
        a = dict(a)
        if tag == 'form':
            self.inside = True
        if not self.inside:
            return
        if tag == 'input' and a.get('name'):
            t = a.get('type', 'text')
            if t in ('checkbox', 'radio') and 'checked' not in a:
                return
            self.data.append((a['name'], a.get('value', 'on' if t == 'checkbox' else '')))
        elif tag == 'textarea' and a.get('name'):
            self.area = [a['name'], '']
        elif tag == 'select' and a.get('name'):
            self.select = [a['name'], None, None]
        elif tag == 'option' and self.select:
            if self.select[2] is None:
                self.select[2] = a.get('value', '')
            if 'selected' in a:
                self.select[1] = a.get('value', '')

    def handle_data(self, d):
        if self.area is not None:
            self.area[1] += d

    def handle_endtag(self, tag):
        if tag == 'textarea' and self.area is not None:
            self.data.append((self.area[0], html.unescape(self.area[1])))
            self.area = None
        elif tag == 'select' and self.select:
            self.data.append((self.select[0], self.select[1] if self.select[1] is not None else self.select[2]))
            self.select = None
        elif tag == 'form':
            self.inside = False


def now_utc():
    return datetime.datetime.now(datetime.timezone.utc)


def form(sess):
    st, page, _ = sess.req(PAGE)
    f = Form()
    f.feed(page[page.index('<form method="post"'):] if '<form method="post"' in page else '')
    return f.data, page


def save(sess, **over):
    fields, _ = form(sess)
    out = [(k, v) for k, v in fields if k not in over]
    for k, v in over.items():
        if v is not None:
            out.append((k, v))
    st, body, h = sess.req('/wp-admin/admin-post.php', urllib.parse.urlencode(out).encode())
    return h.get('Location', '')


def opt():
    return json.loads(php("echo wp_json_encode(get_option('ews_offline_mode'));").splitlines()[-1] or 'null')


def sw_text():
    st, body, h = Session('admin', 'admin').req('/?ews_pwa=sw')
    return body


def config(sess, view='time'):
    st, page, h = sess.req('/app/?ews_view=' + view)
    m = re.search(r'window\.WFO_OFFLINE=(\{.*?\});</script>', page)
    return (json.loads(m.group(1)) if m else None), page, h


def send(sess, body, header=True):
    hd = {'Content-Type': 'application/json'}
    if header:
        hd['X-WFO-Offline'] = '1'
    r = urllib.request.Request(B + '/wp-admin/admin-post.php?action=ews_offline_press', data=json.dumps(body).encode(), headers=hd)
    try:
        x = sess.op.open(r)
        return x.status, json.loads(x.read().decode() or 'null')
    except urllib.error.HTTPError as e:
        t = e.read().decode('utf-8', 'replace')
        try:
            return e.code, json.loads(t)
        except ValueError:
            return e.code, t


def keypair():
    out = php("""$k=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']); openssl_pkey_export($k,$pem);
        $pub=openssl_pkey_get_details($k)['key']; $der=base64_decode(preg_replace('/-----[^-]+-----|\\s/','',$pub));
        echo wp_json_encode(['pem'=>base64_encode($pem),'spki'=>base64_encode($der)]);""").splitlines()[-1]
    return json.loads(out)


def sign(pem_b64, data):
    """ECDSA P-256 / SHA-256 over data, as WebCrypto returns it: r||s, 64 bytes, base64."""
    return php("""$pem=base64_decode('%s'); $data=base64_decode('%s'); openssl_sign($data,$der,openssl_pkey_get_private($pem),OPENSSL_ALGO_SHA256);
        $o=2; if(ord($der[1])&0x80)$o+=ord($der[1])&0x7f; $int=function()use(&$o,$der){$o++;$l=ord($der[$o]);$o++;$v=substr($der,$o,$l);$o+=$l;return str_pad(ltrim($v,"\\0"),32,"\\0",STR_PAD_LEFT);};
        $r=$int(); $s=$int(); echo base64_encode($r.$s);""" % (pem_b64, base64.b64encode(data.encode()).decode())).splitlines()[-1]


def press(key, anchor, typ, doc, mono=1000, wall=None, phone_press=None, anchor_phone=None, lat=CAIRO[0], lng=CAIRO[1], acc=20, face=None):
    phone_press = phone_press if phone_press is not None else anchor['server_ms'] + mono
    p = {'uuid': str(uuid.uuid4()), 'type': typ, 'anchor': anchor, 'anchor_phone_ms': anchor_phone if anchor_phone is not None else anchor['server_ms'],
         'press_doc': doc, 'mono_ms': mono, 'wall_ms': wall if wall is not None else mono, 'phone_press_ms': phone_press,
         'lat': lat, 'lng': lng, 'acc': acc, 'loc_ts': phone_press, 'face': face}
    raw = json.dumps(p, separators=(',', ':'))
    return p, {'payload': raw, 'sig': sign(key['pem'], raw)}


def upload(sess, items, phone_upload=None):
    return send(sess, {'presses': items, 'phone_upload_ms': phone_upload if phone_upload is not None else int(time.time() * 1000)})


def audits(action):
    return q("SELECT details FROM {p}ews_audit_log WHERE action='%s' ORDER BY id" % action)


# ---------------------------------------------------------------- set-up
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
ids = json.load(open(os.path.join(sys.argv[1], 'ids.json')))
E = ids['eid']
start = max(now_utc() - datetime.timedelta(hours=1), now_utc().replace(hour=0, minute=0, second=0, microsecond=0)).strftime('%H:%M')
TODAY = php("echo current_time('Y-m-d');").splitlines()[-1]
php("""delete_option('ews_offline_mode'); delete_option('ews_offline_screen'); update_option('ews_feature_corrections',0,false);
    update_option('ews_working_hours',['start'=>'%s','end'=>'23:59','sign_in_cutoff_minutes'=>1440],false); update_option('ews_working_days',[0,1,2,3,4,5,6],false);
    foreach(['ews_feature_face_signin'=>0,'ews_presence_qr_signin'=>0,'ews_feature_breaks'=>0,'ews_feature_signin_attempts'=>1] as $k=>$v)update_option($k,$v,false);
    foreach(['ews_attendance_corrections','ews_notifications','ews_audit_log','ews_company_calendar','ews_break_sessions'] as $t)$wpdb->query("DELETE FROM {$p}$t");
    foreach(['ews_offline_devices','ews_offline_presses'] as $t)$wpdb->query("DROP TABLE IF EXISTS {$p}$t");
    $wpdb->update($p.'ews_schedule',['status'=>'Office'],['employee_id'=>%d]);""" % (start, E))
php("""$wf=(int)$wpdb->get_var("SELECT id FROM {$p}ews_approval_workflows WHERE workflow_key='attendance_correction'");
    if($wf){$wpdb->update($p.'ews_approval_workflows',['approval_mode'=>'NONE','active'=>0],['id'=>$wf]);$wpdb->query("DELETE FROM {$p}ews_approval_workflow_steps WHERE workflow_id=".$wf);}""")   # "No approval": an offline press must still wait for a person
adm, emp = Session('admin', 'admin'), Session('emp1', 'emp1pass')
UID = int(php("echo (int)get_user_by('login','emp1')->ID;").splitlines()[-1])

# ---------------------------------------------------------------- off: nothing changes
base_sw = sw_text()
check('off: the service worker has no offline-mode block', 'wfo-pages-' not in base_sw and 'wfo-presses' not in base_sw, base_sw[:300])
c, pg, h = config(emp)
check('off: the app page has no offline-mode script', c is None and 'offline-mode.js' not in pg and 'wfo-offline-copy' not in pg)
check('off: no offline headers', 'X-WFO-Offline-User' not in h and 'X-WFO-Offline-Copy' not in h, h)
st, r = upload(emp, [{'payload': json.dumps({'uuid': str(uuid.uuid4())}), 'sig': 'x'}])
check('off: a press is answered "off" and nothing is kept', st == 200 and r['results'][0]['outcome'] == 'off', r)
check('off: no tables are made', not q("SHOW TABLES LIKE '{p}ews_offline_presses'"))
st, body, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_offline_device', '_wpnonce': 'x'})
check('off: the phone key cannot be registered', st in (200, 403) and '"device_id"' not in body, body[:200])

# ---------------------------------------------------------------- Features: needs the Offline screen and Corrections
fields, page = form(adm)
check('Features shows the block, off', 'id="ews-offline-mode"' in page and 'offline_mode_present' in dict(fields) and 'offline_mode_enabled' not in dict(fields))
loc = save(adm, offline_mode_enabled='1')
check('turning it on without the Offline screen and Corrections is refused', 'features_error=offline_mode_needs' in loc, loc)
check('...and nothing is saved', not (opt() or {}).get('enabled'), opt())
loc = save(adm, offline_mode_enabled='1', offline_mode_delay='99')
check('numbers out of range are refused', 'features_error=offline_mode_numbers' in loc or 'offline_mode_needs' in loc, loc)
php("update_option('ews_offline_screen',array_merge((array)get_option('ews_offline_screen',[]),['enabled'=>1]),false); update_option('ews_feature_corrections',1,false);")
screen_sw = sw_text()   # the Offline screen on, offline mode still off: what "off again" must give back
loc = save(adm, offline_mode_enabled='1', offline_mode_delay='12', offline_mode_cap='8')
o = opt() or {}
check('with both on it saves', o.get('enabled') == 1 and o.get('max_delay_hours') == 12 and o.get('monthly_cap') == 8, (loc, o))
check('...its tables are made', len(q("SHOW TABLES LIKE '{p}ews_offline_%'")) == 2)
check('...and the Audit Log has it', audits('offline_mode_update'))

# ---------------------------------------------------------------- on: the service worker and the page
sw = sw_text()
check('on: the service worker keeps pages and sends presses', 'wfo-pages-u' in sw and "'wfo-presses'" in sw and 'X-WFO-Offline-Copy' in sw)
check('...and keeps everything it had before', all(x in sw for x in ['OFFLINE_URL', 'pushsubscriptionchange', 'notificationclick', 'keepOffline']))
c, pg, h = config(emp, 'time')
check('on: the app page loads the phone script with its settings', c and c['user'] == UID and c['nonce'] and 'offline-mode.js' in pg and '<!--wfo-offline-copy-->' in pg, c)
check('...and the 3.31.92 note is not used (no double record)', not re.search(r'\}\)\(\{"url":', pg))
check('on: the Sign In / Out page may be kept', h.get('X-WFO-Offline-User') == str(UID) and h.get('X-WFO-Offline-Copy') == '1', h)
_, _, h2 = emp.req('/app/?ews_view=pay')
check('...My Pay is never kept', h2.get('X-WFO-Offline-User') == str(UID) and 'X-WFO-Offline-Copy' not in h2, h2)
h3 = dict(urllib.request.build_opener().open(B + '/app/').headers)
check('signed out: user 0, nothing kept', h3.get('X-WFO-Offline-User') == '0' and 'X-WFO-Offline-Copy' not in h3, h3)

# ---------------------------------------------------------------- the phone's key and the server's time
key = keypair()
DOC = str(uuid.uuid4())
st, body, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_offline_device', '_wpnonce': 'bad', 'device_uuid': str(uuid.uuid4()), 'public_key': key['spki'], 'doc': DOC})
check('registering needs the nonce', 'device_id' not in body and body.strip() in ('-1', '0') or st in (400, 403), (st, body[:120]))
st, body, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_offline_device', '_wpnonce': c['nonce'], 'device_uuid': str(uuid.uuid4()), 'public_key': 'AAAA', 'doc': DOC})
check('a key that is not P-256 is refused', st == 400, (st, body[:120]))
st, body, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_offline_device', '_wpnonce': c['nonce'], 'device_uuid': str(uuid.uuid4()), 'public_key': key['spki'], 'doc': DOC})
reg = json.loads(body)
check('the phone key is registered and an anchor comes back', reg.get('ok') and reg.get('device_id') and reg['anchor']['doc'] == DOC and reg['anchor']['uid'] == UID, reg)
check('...one active device, audited', q("SELECT COUNT(*) n FROM {p}ews_offline_devices WHERE user_id=%d AND revoked_at IS NULL" % UID)[0]['n'] in (1, '1') and audits('offline_device_registered'))
DEV = reg['device_id']
st, body, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_offline_anchor', '_wpnonce': c['nonce'], 'device_id': DEV, 'doc': DOC, 'perf': 1234})
an = json.loads(body)
check('the anchor is refreshed for this page', an.get('ok') and an['anchor']['server_ms'] >= reg['anchor']['server_ms'], an)
st, body, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_offline_anchor', '_wpnonce': c['nonce'], 'device_id': DEV + 999, 'doc': DOC})
check('...only for this person\'s own phone', st == 403, (st, body[:120]))
A = an['anchor']
# Performance review: the anchor comes in the page itself, for the page's own id, so the phone needs no request of its own.
cp, _, _ = config(emp, 'time')
check('the app page carries a signed anchor for its own id and this phone', cp['anchor'] and cp['anchor']['doc'] == cp['doc'] and cp['anchor']['device_id'] == DEV and cp['anchor']['uid'] == UID, cp.get('anchor'))
before = q("SELECT contacts FROM {p}ews_offline_devices WHERE id=%d" % DEV)[0]['contacts']
config(emp, 'schedule')
check('...a page opened outside the installed app is not a contact of the phone', q("SELECT contacts FROM {p}ews_offline_devices WHERE id=%d" % DEV)[0]['contacts'] == before)

# ---------------------------------------------------------------- presses
time.sleep(2)
st, r = send(emp, {'presses': [], 'phone_upload_ms': 0}, header=False)
check('without the X-WFO-Offline header: refused (a cross-site form cannot send it)', st == 400, (st, r))
st, r = send(Session('admin', 'wrong'), {'presses': [], 'phone_upload_ms': 0})
check('signed out: 401, so the phone keeps the presses', st == 401, (st, r))

p_in, item_in = press(key, A, 'sign_in', DOC, mono=1000)
bad = dict(item_in, payload=item_in['payload'].replace('"lat":30.0445', '"lat":30.0446'))
st, r = upload(emp, [bad])
check('a changed press is dropped as invalid', r['results'][0]['outcome'] == 'invalid' and audits('offline_press_invalid'), r)
forged = dict(A, server_ms=A['server_ms'] - 3600000)
p_f, item_f = press(key, forged, 'sign_in', DOC)
st, r = upload(emp, [item_f])
check('an anchor with a changed time is invalid', r['results'][0]['outcome'] == 'invalid', r)

st, r = upload(emp, [item_in])
res = r['results'][0]
check('a sound Sign In is recorded automatically', res['outcome'] == 'auto' and res['message'], r)
logs = q("SELECT id,event_type,source,location_status FROM {p}ews_time_logs WHERE employee_id=%d AND work_date='%s'" % (E, TODAY))
check('...as an event with Source "offline"', len(logs) == 1 and logs[0]['source'] == 'offline' and logs[0]['event_type'] in ('sign_in', 'late_sign_in'), logs)
row = q("SELECT decision,time_sure,time_log_id,delay_s FROM {p}ews_offline_presses WHERE press_uuid='%s'" % p_in['uuid'])
check('...the press keeps its decision, the event and the delay', row and row[0]['decision'] == 'auto' and int(row[0]['time_log_id']) == int(logs[0]['id']) and int(row[0]['time_sure']) == 1, row)
check('...audited, and the employee is told', audits('offline_press_auto') and q("SELECT id FROM {p}ews_notifications WHERE user_id=%d" % UID))
st, r = upload(emp, [item_in])
check('the same press again: the same answer, nothing added', r['results'][0]['outcome'] == 'auto' and len(q("SELECT id FROM {p}ews_time_logs WHERE employee_id=%d AND work_date='%s'" % (E, TODAY))) == 1, r)

# A Sign Out whose page restarted and whose phone clock moved: the time is not proven, so the manager decides.
while time.time() * 1000 < A['server_ms'] + 64000:   # a later minute than the Sign In (a correction's Sign Out must be after it)
    time.sleep(1)
p_out, item_out = press(key, A, 'sign_out', str(uuid.uuid4()), mono=0, wall=0, phone_press=A['server_ms'] + 62000)
st, r = upload(emp, [item_out], phone_upload=int(time.time() * 1000) + 600000)
check('a Sign Out with an unproven time goes to the manager', r['results'][0]['outcome'] == 'manager', r)
cx = q("SELECT id,type,source,status FROM {p}ews_attendance_corrections WHERE employee_id=%d ORDER BY id DESC LIMIT 1" % E)
check('...as a correction with source "offline"', cx and cx[0]['source'] == 'offline' and cx[0]['type'] == 'out', cx)
check('...waiting for a person, never approved by itself (owner)', cx and cx[0]['status'] in ('pending', 'pending_hr'), cx)
pr = q("SELECT decision,reason,correction_id FROM {p}ews_offline_presses WHERE press_uuid='%s'" % p_out['uuid'])
check('...the press points to it with its reason', pr and pr[0]['decision'] == 'manager' and pr[0]['reason'] == 'restarted' and int(pr[0]['correction_id']) == int(cx[0]['id']), pr)
mc = php("$m=new EWS_Manager_V31_1(); $r=new ReflectionMethod($m,'cx_month_count'); $r->setAccessible(true); echo (int)$r->invoke($m,%d,'%s');" % (E, TODAY)).splitlines()[-1]
check('...not counted in the employee\'s monthly corrections (Q3)', mc == '0', mc)
_, apg, _ = adm.req('/wp-admin/admin.php?page=ews31-corrections&tab=list')
check('...the admin list marks it "Offline press"', 'Offline press' in apg)
check('...the evidence carries the press checks', '"offline"' in php("$m=new EWS_Manager_V31_1(); $r=new ReflectionMethod($m,'cx_evidence'); $r->setAccessible(true); $c=$r->invoke($m,(object)['id'=>%d,'employee_id'=>%d,'work_date'=>'%s','source'=>'offline','photo_key'=>'','type'=>'out']); echo wp_json_encode($c);" % (int(cx[0]['id']), E, TODAY)))

# Waiting: a Sign Out before any Sign In of that day, then the Sign In arrives.
php("$wpdb->query(\"DELETE FROM {$p}ews_time_logs WHERE employee_id=%d\"); $wpdb->query(\"DELETE FROM {$p}ews_attendance_corrections\");" % E)
st, body, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_offline_anchor', '_wpnonce': c['nonce'], 'device_id': DEV, 'doc': DOC, 'perf': 1})
A2 = json.loads(body)['anchor']
time.sleep(3)
p_o2, item_o2 = press(key, A2, 'sign_out', DOC, mono=2000)
st, r = upload(emp, [item_o2])
check('a Sign Out with no Sign In yet waits', r['results'][0]['outcome'] == 'waiting', r)
p_i2, item_i2 = press(key, A2, 'sign_in', DOC, mono=1000)
st, r = upload(emp, [item_i2])
check('its Sign In arrives and is recorded', r['results'][0]['outcome'] == 'auto', r)
php("$m=new EWS_Manager_V31_1(); $r=new ReflectionMethod($m,'offline_mode_tick'); $r->setAccessible(true); $r->invoke($m);")
w = q("SELECT decision FROM {p}ews_offline_presses WHERE press_uuid='%s'" % p_o2['uuid'])
check('...then the waiting Sign Out is decided', w and w[0]['decision'] in ('auto', 'manager'), w)
check('...and the day has both, from offline', sorted(x['event_type'] for x in q("SELECT event_type FROM {p}ews_time_logs WHERE employee_id=%d AND work_date='%s' AND source='offline'" % (E, TODAY))) in (['sign_in', 'sign_out'], ['late_sign_in', 'sign_out']) or w[0]['decision'] == 'manager')

# Refused with the online rule's words: a day that is not a working day.
php("$wpdb->query(\"DELETE FROM {$p}ews_time_logs WHERE employee_id=%d\"); $wpdb->update($p.'ews_schedule',['status'=>'Off'],['employee_id'=>%d]); update_option('ews_working_days',[],false);" % (E, E))
p_r, item_r = press(key, A2, 'sign_in', DOC, mono=1500)
st, r = upload(emp, [item_r])
check('a Sign In on a day off is refused, as online', r['results'][0]['outcome'] == 'refused' and not q("SELECT id FROM {p}ews_time_logs WHERE employee_id=%d" % E), r)
php("$wpdb->update($p.'ews_schedule',['status'=>'Office'],['employee_id'=>%d]); update_option('ews_working_days',[0,1,2,3,4,5,6],false);" % E)

# Another person's anchor or key: invalid.
p_x, item_x = press(key, dict(A2, uid=UID + 1), 'sign_in', DOC)
st, r = upload(emp, [item_x])
check('an anchor for another person is invalid', r['results'][0]['outcome'] == 'invalid', r)

# ---------------------------------------------------------------- a newer phone, Log out on this phone, a new password
key2 = keypair()
st, body, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_offline_device', '_wpnonce': c['nonce'], 'device_uuid': str(uuid.uuid4()), 'public_key': key2['spki'], 'doc': DOC})
reg2 = json.loads(body)
check('a second phone replaces the first', reg2.get('ok') and q("SELECT revoked_reason r FROM {p}ews_offline_devices WHERE id=%d" % DEV)[0]['r'] == 'replaced', reg2)
p_old, item_old = press(key, A2, 'sign_in', DOC, mono=1200)
st, r = upload(emp, [item_old])
check('...a press the first phone kept before that still arrives (signed by its key, anchor given before the change)', r['results'][0]['outcome'] not in ('invalid',), r)
time.sleep(1)
late_anchor = dict(A2, server_ms=int(time.time() * 1000) + 5000)
p_new, item_new = press(key, late_anchor, 'sign_in', DOC)
st, r = upload(emp, [item_new])
check('...but nothing newer from the replaced phone', r['results'][0]['outcome'] == 'invalid', r)
DEV2 = reg2['device_id']
st, body, _ = Session('admin', 'admin').req('/wp-admin/admin-post.php', {'action': 'ews_offline_device_revoke', '_wpnonce': 'x', 'device_id': DEV2})
check('another person cannot revoke this phone', (st in (400, 403) or body.strip() == '-1') and q("SELECT revoked_at FROM {p}ews_offline_devices WHERE id=%d" % DEV2)[0]['revoked_at'] is None, (st, body[:100]))
st, body, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_offline_device_revoke', '_wpnonce': c['nonce'], 'device_id': DEV2})
check('...this phone\'s key is revoked, audited', json.loads(body).get('ok') and q("SELECT revoked_reason r FROM {p}ews_offline_devices WHERE id=%d" % DEV2)[0]['r'] == 'logout' and audits('offline_device_revoked'), body)
st, body, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_offline_device', '_wpnonce': c['nonce'], 'device_uuid': str(uuid.uuid4()), 'public_key': key['spki'], 'doc': DOC})
php("wp_set_password('emp1pass',%d);" % UID)
check('a new password revokes every phone of the person', q("SELECT COUNT(*) n FROM {p}ews_offline_devices WHERE user_id=%d AND revoked_at IS NULL" % UID)[0]['n'] in (0, '0'))
st, r = upload(Session('emp1', 'emp1pass'), [press(key, A2, 'sign_in', DOC, mono=1300)[1]])
check('...and its presses are no longer taken', r['results'][0]['outcome'] == 'invalid', r)

# ---------------------------------------------------------------- turned off after being on (owner, 3.31.183)
php("update_option('ews_signin_evidence',['attempts'=>1,'attempt_days'=>60],false); $wpdb->query(\"DELETE FROM {$p}ews_time_logs WHERE employee_id=%d\"); $wpdb->query(\"DELETE FROM {$p}ews_signin_attempts\");" % E)
emp3 = Session('emp1', 'emp1pass')
c3, _, _ = config(emp3, 'time')
key3 = keypair()
DOC3 = str(uuid.uuid4())
reg3 = json.loads(emp3.req('/wp-admin/admin-post.php', {'action': 'ews_offline_device', '_wpnonce': c3['nonce'], 'device_uuid': str(uuid.uuid4()), 'public_key': key3['spki'], 'doc': DOC3})[1])
A3 = reg3['anchor']
time.sleep(3)
p_w, item_w = press(key3, A3, 'sign_out', DOC3, mono=2000)
st, r = upload(emp3, [item_w])
check('(a Sign Out waiting for its Sign In)', r['results'][0]['outcome'] == 'waiting', r)
p_late, item_late = press(key3, A3, 'sign_in', DOC3, mono=1000)   # kept on the phone, sent after the switch-off
_, fpage = form(adm)
check('Features warns what turning it off leaves: 1 waiting, 1 phone', re.search(r'Turning it off: 1 Sign Out\(s\) waiting.*?1 phone\(s\)', fpage, re.S))
loc = save(adm, offline_mode_enabled=None)
check('turned off', not (opt() or {}).get('enabled'), opt())
w = q("SELECT decision,reason FROM {p}ews_offline_presses WHERE press_uuid='%s'" % p_w['uuid'])
check('...the waiting Sign Out became a Sign In attempt, not attendance (owner)', w and w[0]['decision'] == 'attempt' and not q("SELECT id FROM {p}ews_time_logs WHERE employee_id=%d" % E), w)
check('...kept in the attempts report, marked offline', q("SELECT id FROM {p}ews_signin_attempts WHERE employee_id=%d AND event_type='sign_out' AND source='offline'" % E))
st, r = upload(emp3, [item_late])
check('a press arriving after the switch-off is checked and kept as an attempt (owner)', r['results'][0]['outcome'] == 'attempt' and r['results'][0]['message'], r)
check('...not attendance', not q("SELECT id FROM {p}ews_time_logs WHERE employee_id=%d" % E))
check('...and kept in the attempts report', q("SELECT id FROM {p}ews_signin_attempts WHERE employee_id=%d AND event_type='sign_in' AND source='offline'" % E))
st, r = upload(emp3, [item_late])
check('...sent again: the same answer, one attempt', r['results'][0]['outcome'] == 'attempt' and len(q("SELECT id FROM {p}ews_signin_attempts WHERE employee_id=%d AND event_type='sign_in'" % E)) == 1, r)
sw_off = sw_text()
check('...the service worker drops the offline-mode block and removes what phones kept (after sending their presses)', 'wfo-pages-u' not in sw_off and 'wfoDrain' in sw_off and "action=ews_offline_press" in sw_off)
check('...and keeps everything else', all(x in sw_off for x in ['OFFLINE_URL', 'pushsubscriptionchange', 'notificationclick', 'keepOffline']))
emp2 = Session('emp1', 'emp1pass')
c2, pg2, h4 = config(emp2)
check('...the app page as before', c2 is None and 'X-WFO-Offline-User' not in h4)
check('...the presses and devices are kept (switching back on keeps the history)', q("SELECT COUNT(*) n FROM {p}ews_offline_presses")[0]['n'] not in (0, '0'))

# The Offline Screen or Corrections turned off: offline mode goes off with it and stays off (owner).
save(adm, offline_mode_enabled='1')
check('(on again)', (opt() or {}).get('enabled') == 1, opt())
save(adm, offline_mode_enabled='1', corrections_enabled=None)
check('turning Corrections off turns offline mode off too, audited', not (opt() or {}).get('enabled') and q("SELECT id FROM {p}ews_audit_log WHERE action='offline_mode_update' AND details LIKE '%%turned off because Attendance Corrections%%'"), opt())
save(adm, corrections_enabled='1')
check('...and turning Corrections back on does not turn it on again', not (opt() or {}).get('enabled'), opt())

# A press sent again (the payroll lock was busy, 3.31.231) is not a replay of its own face; one sent after it was decided is.
face = php("""$o=new EWS_Manager_V31_1();$f=function($n,...$a)use($o){$m=new ReflectionMethod('EWS_Manager_V31_1',$n);$m->setAccessible(true);return $m->invokeArgs($o,$a);};
    update_option('ews_feature_face_signin',1,false); $e=$f('people_employee',%d); wp_set_current_user((int)$e->wp_user_id); $d=array_map(function($i){return $i/1000;},range(1,128));
    $wpdb->query("DELETE FROM {$p}ews_face_profiles WHERE employee_id={$e->id}"); $wpdb->insert($p.'ews_face_profiles',['employee_id'=>$e->id,'face_template'=>$f('face_encrypt_template',$d),'status'=>'active']);
    $live=$d;$live[3]+=0.05; $look=function()use($f,$e,&$live){return $f('offline_face_state',$e,['d'=>$live],'sign_in');};
    $r=[$look(),$look()]; $f('face_remember',(int)$e->wp_user_id,$live); $r[]=$look(); echo implode(' ',$r);
    $wpdb->query("DELETE FROM {$p}ews_face_profiles WHERE employee_id={$e->id}"); delete_user_meta((int)$e->wp_user_id,$f('site_user_key','ews_face_recent')); update_option('ews_feature_face_signin',0,false);""" % E).splitlines()[-1]
check('the face of a press sent again is not called a replay before the press was decided', face == 'matched matched replay', face)

# Leave the site as the next tests expect it (the Offline screen, Corrections and offline mode off, their tables gone).
php("""delete_option('ews_offline_mode'); delete_option('ews_offline_screen'); update_option('ews_feature_corrections',0,false);
    foreach(['ews_offline_devices','ews_offline_presses'] as $t)$wpdb->query("DROP TABLE IF EXISTS {$p}$t");""")

print('%d/%d passed' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
