"""Behaviour tests for WhatsApp notifications, W1 (3.31.178, docs/tasks/whatsapp.md §12–13), HTTP on a real site with a fake gateway.

Pins:
- off by default: no table, no request to the gateway, notify() queues nothing, no card on My Profile, no column in Notification
  Settings;
- turning it on: a key (sealed, never in plain text), the number found by "Test connection", and the number must be connected;
- linking: the person types their number and agrees, then sends "START code" from that number; the wrong number or the wrong code
  links nothing; a message is handled once however often it is read; groups and unknown numbers get no answer;
- notifications: only the kinds the administrator and the person chose, never the notification's own text, the link with ews_nid,
  several waiting ones as one summary, quiet hours hold them;
- sending: a 500 is tried again, a lost answer is found among the sent messages (never sent twice), a refused key stops sending;
- STOP; full numbers for administrators only, and each showing is written to the Audit Log; turning it off stops the minute job.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_whatsapp.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site.
"""
import atexit, base64, datetime, html, json, os, re, sys, urllib.parse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results, wp, HERE  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
UID = json.loads(open(os.path.join(os.environ.get('S', sys.argv[1] if len(sys.argv) > 1 else '.'), 'ids.json')).read())['uid']
KEY = 'um_live_TEST' + 'k' * 30
MINE = '+201001234567'
OTHER = '+201117654321'

RESET = """
    foreach(['ews_wa_contacts','ews_wa_outbox','ews_wa_inbound','ews_wa_daily'] as $t) $wpdb->query("DROP TABLE IF EXISTS {$p}$t");
    foreach(['ews_feature_whatsapp','ews_whatsapp_key','ews_whatsapp_gateway','ews_whatsapp_settings','ews_whatsapp_policy','ews_whatsapp_tables','ews_whatsapp_poll','ews_whatsapp_health',
             'ews_e2e_wa_log','ews_e2e_wa_accounts','ews_e2e_wa_in','ews_e2e_wa_out','ews_e2e_wa_send_queue','ews_e2e_wa_status'] as $o) delete_option($o);
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient%%ews\\\\_wa\\\\_%%'");
    wp_clear_scheduled_hook('ews_whatsapp_tick'); wp_clear_scheduled_hook('ews_whatsapp_send');
"""
php(RESET)
php("$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); copy('%s',$d.'/ews-e2e-whatsapp-mu.php');" % os.path.join(HERE, 'e2e_whatsapp_mu.php'))
atexit.register(lambda: (php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-whatsapp-mu.php');"), php(RESET)))

adm = Session('admin', 'admin')
emp = Session('emp1', 'emp1pass')
FEAT = '/wp-admin/admin.php?page=ews31-features'
PROFILE = '/app/?ews_view=profile'


def opt(name, default="''"):
    return php("echo wp_json_encode(get_option('%s',%s));" % (name, default)).splitlines()[-1]


def setopt(name, value):
    php("update_option('%s',json_decode(base64_decode('%s'),true),false);" % (name, base64.b64encode(json.dumps(value).encode()).decode()))


def log():
    return json.loads(opt('ews_e2e_wa_log', '[]'))


def posts():
    return [r for r in log() if r['method'] == 'POST']


def sent_texts():
    return [json.loads(r['body']) for r in posts()]


def tables():
    return [list(r.values())[0] for r in q("SHOW TABLES LIKE '{p}ews\\\\_wa\\\\_%'")]


def form_nonce(page, action, form_id=None):
    for f in re.findall(r'<form.*?</form>', page, re.S):
        if ('name="action" value="%s"' % action in f) and (form_id is None or 'id="%s"' % form_id in f):
            m = re.search(r'name="_wpnonce" value="([^"]+)"', f)
            if m:
                return m.group(1)
    return None


def features(**extra):
    pg = adm.req(FEAT)[1]
    data = {'_wpnonce': form_nonce(pg, 'ews31_features_save'), 'whatsapp_present': 1, 'wa_quiet_from': '00:00', 'wa_quiet_until': '00:00',
            'wa_person_daily': '50', 'wa_person_hourly': '20', 'wa_site_daily': '500', 'wa_site_per_minute': '20', 'wa_warmup_days': '0', 'wa_warmup_daily': '50',
            'wa_notify_ttl_hours': '12', 'wa_include_link': 1}
    data.update(extra)
    return adm.post('ews31_features_save', **data)


def tick():
    php("$o=new EWS_Manager_V31_1(); $o->whatsapp_tick();")


def notify(category, title='Secret title', message='Sick leave: XYZ reason', uid=None):
    php("$o=new EWS_Manager_V31_1(); $m=new ReflectionMethod($o,'notify'); $m->setAccessible(true); $m->invoke($o,%d,'%s','%s','%s',[]);" % (uid or UID, category, title, message))


def inbound(mid, sender, text, group=False, **extra):
    msgs = json.loads(opt('ews_e2e_wa_in', '[]'))
    msgs.append(dict(extra, **{'id': mid, 'direction': 'IN', 'fromMe': False, 'sentViaUm': False, 'isGroup': group, 'channel': 'WHATSAPP', 'messagingAccountId': 'acc_1',
                 'interlocutor': sender, 'content': text, 'sentAt': datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%S.000Z'), 'deletedAt': None, 'attachments': []}))
    setopt('ews_e2e_wa_in', msgs)


def contact():
    rows = q("SELECT state,number_sealed,number_hash,prefs FROM {p}ews_wa_contacts WHERE user_id=%d" % UID)
    return rows[0] if rows else {}


def outbox(where='1=1'):
    return q("SELECT id,kind,category,status,tries,body,provider_id,next_try_at,reason,nid FROM {p}ews_wa_outbox WHERE %s ORDER BY id" % where)


def profile_post(action, **data):
    pg = emp.req(PROFILE)[1]
    st, qs, _ = emp.post(action, _wpnonce=form_nonce(pg, action) or 'x', **data)
    return qs.get('wa', ''), emp.last_location


ACCOUNT = {'id': 'acc_1', 'channel': 'WHATSAPP_BAILYES', 'status': 'ACTIVE', 'phone': '201009998887', 'name': 'Support', 'sendIntervalSeconds': 5, 'syncExternalMessages': True}

# ------------------------------------------------------------------ off by default
notify('leave')
check('off: no table, no request to the gateway', tables() == [] and log() == [], (tables(), log()))
pg = emp.req(PROFILE)[1]
check('off: no WhatsApp card on My Profile', 'id="wfo-wa"' not in pg)
pg = adm.req('/wp-admin/admin.php?page=ews31-notifications')[1]
check('off: no WhatsApp column and no WhatsApp people in Notification Settings', 'wa_policy' not in pg and 'wfo-wa-people' not in pg)
pg = adm.req(FEAT)[1]
st, body, _ = adm.req('/wp-admin/admin.php?page=ews31-whatsapp-log')
check('off: the WhatsApp log page does not exist, and nothing links to it', ('WhatsApp log' not in body or st != 200) and 'ews31-whatsapp-log' not in adm.req('/wp-admin/admin.php?page=ews31-notifications')[1], st)
check('off: Feature Configuration shows the card, switched off', 'id="wfo-wa"' in pg and 'name="whatsapp_present"' in pg and not re.search(r'name="whatsapp_enabled" value="1"\s+checked', pg), '')
st, qs, _ = features(wa_quiet_from='22:00', wa_quiet_until='07:00', wa_person_daily='8', wa_person_hourly='4', wa_site_daily='200', wa_site_per_minute='4', wa_warmup_days='14')
check('saving the page with it off and its values as they are: nothing written, no table, no request', opt('ews_feature_whatsapp', 'null') == 'null'
      and opt('ews_whatsapp_settings', 'null') == 'null' and tables() == [] and log() == [], qs)

# ------------------------------------------------------------------ turning it on
st, qs, _ = features(whatsapp_enabled=1)
check('on without a key: refused', qs.get('features_error') == 'wa_required' and tables() == [], qs)
st, qs, _ = features(wa_key='short key')
check('a key that is not one: refused', qs.get('features_error') == 'wa_key' and opt('ews_whatsapp_key') == '""', qs)
st, qs, _ = features(wa_key=KEY)
sealed = json.loads(opt('ews_whatsapp_key'))
check('the key saved sealed, never in plain text', sealed != '' and KEY not in sealed and 'TEST' not in sealed and log() == [], qs)
setopt('ews_e2e_wa_accounts', [dict(ACCOUNT, status='INACTIVE'), {'id': 'mail_1', 'channel': 'EMAIL', 'status': 'ACTIVE'}])
pg = adm.req(FEAT)[1]
check('Feature Configuration has a single form for the page (Test connection is a link with its own nonce)', 'action=ews_whatsapp_test_connection' in pg and 'id="wfo-wa-test"' not in pg)
m = re.search(r'href="([^"]*action=ews_whatsapp_test_connection[^"]*)"', pg)
st, _, hdr = adm.req(html.unescape(m.group(1)).replace('http://127.0.0.1:8080', '') if m else '/wp-admin/admin-post.php?action=ews_whatsapp_test_connection')
qs = {k: v[0] for k, v in urllib.parse.parse_qs(urllib.parse.urlparse(hdr.get('Location', '')).query).items()}
gw = json.loads(opt('ews_whatsapp_gateway', '[]'))
check('Test connection: the one WhatsApp number is chosen (an email account is not one)', qs.get('wa_tested') == '1' and gw.get('account_id') == 'acc_1', (qs, gw))
check('...the key only in the Authorization header', all(r['headers'].get('Authorization') == 'Bearer ' + KEY and KEY not in r['url'] + r['body'] for r in log()), '')
st, qs, _ = features(whatsapp_enabled=1)
check('on while the number is disconnected: refused', qs.get('features_error') == 'wa_not_active' and tables() == [], qs)
setopt('ews_e2e_wa_accounts', [ACCOUNT])
st, qs, _ = features(whatsapp_enabled=1)
check('on: the tables (with the log\'s daily counters) are made and the minute job is scheduled', qs.get('features_saved') == '1' and len(tables()) == 4
      and php("echo wp_next_scheduled('ews_whatsapp_tick')?1:0;").strip().endswith('1'), (qs, tables()))
tick()
health = json.loads(opt('ews_whatsapp_health', '[]'))
check('...the minute job reads the number: connected', health.get('status') == 'ACTIVE' and health.get('phone') == '+201009998887', health)
pg = adm.req('/wp-admin/admin.php?page=ews31-notifications')[1]
check('Notification Settings shows the WhatsApp column, leave on and tasks off', 'name="wa_policy_present"' in pg and re.search(r'name="wa_policy\[leave\]" value="1"\s+checked', pg)
      and not re.search(r'name="wa_policy\[task\]" value="1"\s+checked', pg), '')

# ------------------------------------------------------------------ linking a number
pg = emp.req(PROFILE)[1]
check('My Profile: the card, not linked', 'id="wfo-wa"' in pg and 'name="number"' in pg)
check('a number that is not one: refused', profile_post('ews_whatsapp_number', number='12abc', consent=1)[0] == 'number')
check('without agreeing: refused', profile_post('ews_whatsapp_number', number='0100 123 4567')[0] == 'consent')
code, where = profile_post('ews_whatsapp_number', number='0100 123 4567', consent=1)
c = contact()
check('a number and the agreement: waiting for START, the number sealed', code == 'waiting' and c.get('state') == 'pending' and '0100' not in (c.get('number_sealed') or '') and '1234567' not in (c.get('number_sealed') or ''), (code, c))
CODE = php("echo get_transient('ews_wa_code_%d');" % UID).strip().splitlines()[-1]
pg = emp.req(PROFILE)[1]
check('...the page shows the code and a WhatsApp link to the company number with the message ready', CODE in pg and 'https://wa.me/201009998887?text=' in pg and urllib.parse.quote(CODE) in pg, CODE)
m = re.search(r'data-wfo-wa-status="([^"]+)"', pg)
st, body, _ = emp.req(html.unescape(m.group(1)).replace('http://127.0.0.1:8080', '') if m else '/x')
try:
    sj = json.loads(body)
except ValueError:
    sj = {}
check('the waiting card asks for itself in the background (JSON with the card, still pending)', sj.get('ok') is True and sj.get('state') == 'pending' and CODE in sj.get('html', ''), (st, body[:200]))
before = len(posts())
inbound('in_1', OTHER, 'START ' + CODE)
inbound('in_2', MINE, 'START ' + ('A' if CODE[0] != 'A' else 'B') + CODE[1:])
tick()
check('the right code from another number, or the wrong code from the right one: nothing linked, no answer', contact().get('state') == 'pending' and len(posts()) == before,
      (contact().get('state'), q("SELECT kind FROM {p}ews_wa_inbound ORDER BY id")))
inbound('in_3', '201001234567@s.whatsapp.net', 'ابدأ ' + CODE.lower())
tick()
c = contact()
replies = [b for b in sent_texts()[before:] if b['recipient'] == MINE]
check('START with the code from the typed number: linked, and a confirmation sent to that number', c.get('state') == 'confirmed' and len(replies) == 1 and 'STOP' in replies[0]['text']
      and replies[0]['priority'] == 'transactional' and replies[0]['accountId'] == 'acc_1', (c.get('state'), replies))
n = len(posts())
setopt('ews_e2e_wa_in', json.loads(opt('ews_e2e_wa_in', '[]')) + [json.loads(opt('ews_e2e_wa_in', '[]'))[-1]])
inbound('in_4', MINE, 'STOP', group=True)
inbound('in_5', '+201555000111', 'hello')
tick()
check('a message read twice is handled once; a group message and an unknown number get no answer', len(posts()) == n and contact().get('state') == 'confirmed'
      and [r['kind'] for r in q("SELECT kind FROM {p}ews_wa_inbound WHERE kind='unknown'")] != [], q("SELECT kind FROM {p}ews_wa_inbound ORDER BY id"))
pg = emp.req(PROFILE)[1]
check('My Profile: linked, with the kinds to choose, vacation and leave as one "Leave" line', 'name="kinds[]"' in pg and '+20 100 123 4567' in pg
      and 'value="vacation"' not in pg and 'value="leave"' in pg)
pg = adm.req('/wp-admin/admin.php?page=ews31-notifications')[1]
NAME = q("SELECT name FROM {p}ews_employees WHERE wp_user_id=%d LIMIT 1" % UID)[0]['name']
check('Notification Policy Center: how many linked WhatsApp and who (names, never numbers)', 'id="wfo-wa-people"' in pg and html.escape(NAME) in pg and '1234567' not in pg, NAME)

# ------------------------------------------------------------------ notifications
n = len(posts())
notify('leave')
tick()
new = sent_texts()[n:]
check('a leave notification: one message to the linked number', len(new) == 1 and new[0]['recipient'] == MINE and new[0]['priority'] == 'normal', new)
check('...never the notification\'s own text; the link with ews_nid', new and 'XYZ' not in new[0]['text'] and 'Secret' not in new[0]['text'] and 'ews_nid=' in new[0]['text'], new)
n = len(posts())
notify('schedule', 'Schedule Updated', 'Your schedule for <strong>Sunday</strong> is now <strong>Office</strong>.')
tick()
new = sent_texts()[n:]
check('a schedule change: the change itself, as plain text (owner), with the link', len(new) == 1 and 'Your schedule for Sunday is now Office.' in new[0]['text'] and '<strong>' not in new[0]['text']
      and 'ews_nid=' in new[0]['text'], new)
n = len(posts())
notify('task')
tick()
check('a kind the administrator did not choose (tasks): nothing sent', len(posts()) == n and outbox("category='task'") == [])
pg = emp.req(PROFILE)[1]
st, body, _ = emp.req('/wp-admin/admin-post.php', {'action': 'ews_whatsapp_prefs', '_wpnonce': form_nonce(pg, 'ews_whatsapp_prefs') or 'x', 'ajax': '1', 'kinds[]': ['schedule', 'correction', 'swap', 'system', 'vacation', 'signout_reminder', 'smart_nudge']})
try:
    pj = json.loads(body)
except ValueError:
    pj = {}
check('a card form sent in the background answers JSON with the card drawn again (no page load)', pj.get('ok') is True and pj.get('wa') == 'saved' and 'id="wfo-wa"' in pj.get('html', ''), (st, body[:200]))
notify('leave')
tick()
check('a kind the person turned off: nothing sent', len(posts()) == n, json.loads(contact().get('prefs') or '[]'))
ADMIN = int(php("echo get_user_by('login','admin')->ID;").strip().splitlines()[-1])
notify('leave', uid=ADMIN)
daily = {(r['reason'], r['category']): int(r['n']) for r in q("SELECT reason,category,n FROM {p}ews_wa_daily")}
check('not sent: counted per day, reason and kind (the admin\'s kind off, the person\'s choice, not linked), never a row per notification',
      daily.get(('kind_off', 'task'), 0) >= 1 and daily.get(('person_off', 'leave'), 0) >= 1 and daily.get(('not_linked', 'leave'), 0) >= 1
      and outbox("category='task'") == [] and outbox("user_id=%d" % ADMIN) == [], daily)
sent_nid = q("SELECT nid FROM {p}ews_wa_outbox WHERE status='sent' AND kind='notify' ORDER BY id DESC LIMIT 1")
check('...a sent message keeps its in-app notification id (to match them on the log)', sent_nid and int(sent_nid[0]['nid']) > 0, sent_nid)
php("$o=new EWS_Manager_V31_1(); $m=new ReflectionMethod($o,'notify'); $m->setAccessible(true); $m->invoke($o,%d,'schedule','a','b',[]); $m->invoke($o,%d,'correction','c','d',[]);" % (UID, UID))
tick()
new = sent_texts()[n:]
check('two waiting notifications go as one summary', len(new) == 1 and '2' in new[0]['text'] and len(outbox("status='merged'")) == 1, (new, outbox("status IN ('merged','sent')")))

# quiet hours hold notifications
now_local = php("echo current_time('H:i');").strip().splitlines()[-1]
h, m_ = map(int, now_local.split(':'))
qf = '%02d:%02d' % ((h + 23) % 24, m_)
qu = '%02d:%02d' % ((h + 1) % 24, m_)
features(whatsapp_enabled=1, wa_quiet_from=qf, wa_quiet_until=qu)
n = len(posts())
notify('schedule')
tick()
row = outbox("category='schedule' AND status='queued'")
check('quiet hours: the notification waits for the morning, with the reason for the log', len(posts()) == n and len(row) == 1 and row[0]['reason'] == 'quiet', (qf, qu, row))
# The Sign In / Out reminders (owner, 2026-12-06): when turned on, they go now, as they are, each alone; quiet hours do not hold them.
php("$o=new EWS_Manager_V31_1(); $m=new ReflectionMethod($o,'whatsapp_policy'); $m->setAccessible(true); $pol=$m->invoke($o); $pol['signout_reminder']=1; $pol['smart_nudge']=1; update_option('ews_whatsapp_policy',$pol,false);")
notify('signout_reminder', 'You did not sign out today', 'You signed in at 08:55. If you have left, request a correction with the time you left.')
nudged = php("$o=new EWS_Manager_V31_1(); echo $o->whatsapp_nudge(%d,'Your workday started at 9:00 AM. You are not signed in yet.',home_url('/app/?ews_view=time'))?'yes':'no';" % UID).strip().splitlines()[-1]
tick()
new = [t['text'] for t in sent_texts()[n:]]
check('Sign Out and Sign In reminders: sent during quiet hours, each alone, with their own text (the signed-in time)', nudged == 'yes' and len(new) == 2
      and any('You signed in at 08:55' in t and 'Sign-out reminder' in t for t in new) and any('You are not signed in yet' in t and 'Sign-in reminder' in t for t in new)
      and len(outbox("category='schedule' AND status='queued' AND reason='quiet'")) == 1, (nudged, new))
ttl = q("SELECT TIMESTAMPDIFF(MINUTE,created_at,expires_at) m FROM {p}ews_wa_outbox WHERE category='smart_nudge'")
check('...the Sign In reminder is dropped after an hour if it could not go; the Sign Out reminder by midnight', ttl and int(ttl[0]['m']) <= 60
      and int(q("SELECT expires_at<=DATE_ADD(created_at,INTERVAL 1 DAY) ok FROM {p}ews_wa_outbox WHERE category='signout_reminder'")[0]['ok']) == 1, ttl)
nobody = php("$o=new EWS_Manager_V31_1(); echo $o->whatsapp_nudge(get_user_by('login','admin')->ID,'x','')?'yes':'no';").strip().splitlines()[-1]
check('...a person who did not link WhatsApp: the Sign In reminder stays a phone push only', nobody == 'no', nobody)
php("$wpdb->query(\"UPDATE {$p}ews_wa_outbox SET status='expired' WHERE status='queued'\");")
features(whatsapp_enabled=1)

# ------------------------------------------------------------------ sending: errors
setopt('ews_e2e_wa_send_queue', [{'status': 500, 'body': '{"message":"busy"}'}])
n = len(posts())
notify('schedule')
tick()
row = outbox("category='schedule' AND status IN ('queued','sent')")[-1:]
check('a 500: kept, to try again later (reason gw_retry)', row and row[-1]['status'] == 'queued' and int(row[-1]['tries']) == 1 and row[-1]['reason'] == 'gw_retry', row)
php("$wpdb->query(\"UPDATE {$p}ews_wa_outbox SET next_try_at=UTC_TIMESTAMP() WHERE status='queued'\");")
tick()
check('...tried again: sent', outbox("id=%s" % row[-1]['id'])[0]['status'] == 'sent', outbox("id=%s" % row[-1]['id']))
setopt('ews_e2e_wa_send_queue', [{'error': True, 'send': True}])
n = len(posts())
notify('schedule')
tick()
lost = outbox("status='unknown'")
check('a timeout: not counted as failed, not sent again yet', len(lost) == 1 and len(posts()) == n + 1, lost)
tick()
check('...found among the sent messages: sent, never twice', outbox("id=%s" % lost[0]['id'])[0]['status'] == 'sent' and len(posts()) == n + 1, outbox("id=%s" % lost[0]['id']))
setopt('ews_e2e_wa_send_queue', [{'status': 401, 'body': '{"message":"Unauthorized"}'}])
n = len(posts())
notify('schedule')
notify('correction')
tick()
health = json.loads(opt('ews_whatsapp_health', '[]'))
waiting = outbox("status='queued'")
check('a refused key: sending stops for the whole site; both notifications wait, each with its own text (not merged)', len(posts()) == n + 1 and int(health.get('stop_until', 0)) > 0
      and len(waiting) == 2 and all(w['body'] for w in waiting) and outbox("status='merged' AND body IS NULL AND id>%d" % int(waiting[0]['id'])) == []
      and any(w['reason'] == 'gw_paused' for w in waiting), (health, waiting))
php("$wpdb->query(\"UPDATE {$p}ews_wa_outbox SET status='expired' WHERE status='queued'\"); $h=get_option('ews_whatsapp_health'); $h['stop_until']=0; update_option('ews_whatsapp_health',$h,false);")

# Archived while a message waits (quiet hours, tomorrow): it is not sent to them, and a new one is not queued (3.31.230).
notify('correction')
n = len(posts())
waits = outbox("status='queued'")
php("$wpdb->update($p.'ews_employees',['active'=>0],['wp_user_id'=>%d]);$r=new ReflectionMethod('EWS_Manager_V31_1','access_mark');$r->setAccessible(true);$r->invoke(new EWS_Manager_V31_1(),%d,true);" % (UID, UID))
notify('correction')
more = outbox("status='queued'")
tick()
check('archived while a message waits: it is not sent, and no new one is queued', len(waits) == 1 and more == waits and len(posts()) == n and outbox("status='queued'") == []
      and outbox('id=%d' % int(waits[0]['id']))[0]['status'] == 'failed', (waits, more, outbox("id>=%d" % int(waits[0]['id'] if waits else 0))))
php("$wpdb->update($p.'ews_employees',['active'=>1],['wp_user_id'=>%d]);(new WP_User(%d))->remove_cap('ews_access_ended');" % (UID, UID))

# ------------------------------------------------------------------ the WhatsApp log
features(whatsapp_enabled=1, wa_alert_failed_daily='1')
setopt('ews_e2e_wa_send_queue', [{'status': 422, 'body': '{"message":"bad"}'}])
notify('schedule', 'Schedule Updated', 'Your schedule for Monday is now Home.')
tick()
failed = outbox("status='failed' AND reason='gw_rejected'")
check('a refused message: failed, reason gw_rejected', len(failed) == 1, outbox("status='failed'"))
php("$h=get_option('ews_whatsapp_health'); $h['alert_at']=0; unset($h['fail_alarm_day']); update_option('ews_whatsapp_health',$h,false);")
tick()
alarm = q("SELECT user_id FROM {p}ews_notifications WHERE title='WhatsApp messages are failing'")
check('the daily alert: the administrators get it in the app, never on WhatsApp', len(alarm) >= 1 and outbox("user_id=%d" % ADMIN) == [], alarm)
php("$h=get_option('ews_whatsapp_health'); $h['alert_at']=0; update_option('ews_whatsapp_health',$h,false);")
tick()
check('...once a day', len(q("SELECT user_id FROM {p}ews_notifications WHERE title='WhatsApp messages are failing'")) == len(alarm))
st, pg, _ = adm.req('/wp-admin/admin.php?page=ews31-whatsapp-log')
check('the WhatsApp log: its own page, the cards, the counted reasons, the list', st == 200 and 'wfo-wl-cards' in pg and 'Failed' in pg and 'Unlimited Messaging refused it.' in pg
      and 'The person turned this kind off on My Profile' in pg and 'Secret' not in pg and 'XYZ' not in pg, st)
pg2 = adm.req('/wp-admin/admin.php?page=ews31-whatsapp-log&outcome=failed&period=today')[1]
pg2 = pg2[pg2.find('wfo-wl-table'):]  # the list only; the cards are drawn on every view
check('...filtered to failed today: only failed rows', 'Unlimited Messaging refused it.' in pg2 and 'Read</span>' not in pg2 and 'Sent in a summary' not in pg2, '')
pg3 = adm.req('/wp-admin/admin.php?page=ews31-whatsapp-log&person=%d' % UID)[1]
check('"why didn\'t they get it?": would they get it now, their notifications with the title, never the text, the number masked',
      'wfo-wl-matrix' in pg3 and 'Schedule Updated' in pg3 and 'Your schedule for Monday' not in pg3 and 'XYZ' not in pg3 and '+20 ••••' in pg3 and '1234567' not in pg3, '')
m = re.search(r'href="([^"]*number=1[^"]*)"', pg3)
pg4 = adm.req(html.unescape(m.group(1)).replace('http://127.0.0.1:8080', ''))[1] if m else ''
check('...the full number on request for an administrator, audited', '+20 100 123 4567' in pg4 and len(q("SELECT id FROM {p}ews_audit_log WHERE action='whatsapp_numbers_viewed' AND entity_id=%d" % UID)) >= 1, '')
m = re.search(r'href="([^"]*action=ews_whatsapp_log_export[^"]*)"', pg)
st, csv, hdr = adm.req(html.unescape(m.group(1)).replace('http://127.0.0.1:8080', '')) if m else (0, '', {})
check('CSV: with the numbers for an administrator, the counted reasons, audited', 'text/csv' in hdr.get('Content-Type', '') and '+201001234567' in csv and 'Not sent, counted per day' in csv
      and len(q("SELECT id FROM {p}ews_audit_log WHERE action='whatsapp_log_exported'")) >= 1, (st, csv[:200]))
st, csv2, _ = adm.req('/wp-admin/admin-post.php?action=ews_whatsapp_log_export')
check('...without its nonce: refused', 'text/csv' not in str(_.get('Content-Type', '')) and '+201001234567' not in csv2, st)
php("$wpdb->query(\"ALTER TABLE {$p}ews_wa_outbox DROP INDEX created_sum, DROP COLUMN reason\"); $wpdb->query(\"DROP TABLE {$p}ews_wa_daily\"); $h=get_option('ews_whatsapp_health'); $h['schema']=0; update_option('ews_whatsapp_health',$h,false);")
tick()
cols = [r['Field'] for r in q("SHOW COLUMNS FROM {p}ews_wa_outbox")]
check('upgrade from an earlier 3.31.178 test build: the minute job adds the column and the daily table once, WhatsApp stays on', 'reason' in cols and len(tables()) == 4
      and php("echo get_option('ews_feature_whatsapp');").strip().endswith('1'), (cols, tables()))

# ------------------------------------------------------------------ the swipe-reply check (W2, owner 2026-12-06)
pg = adm.req(FEAT)[1]
m = re.search(r'href="([^"]*ews_whatsapp_test_connection[^"]*probe=1[^"]*)"', pg)
adm.req(html.unescape(m.group(1)).replace('http://127.0.0.1:8080', '')) if m else None
pid = q("SELECT provider_id FROM {p}ews_wa_outbox WHERE provider_id IS NOT NULL ORDER BY id DESC LIMIT 1")[0]['provider_id']
inbound('in_probe_1', MINE, 'ok', replyToMessageId=pid, replyToExternalId='wamid.1')
inbound('in_probe_2', MINE, 'hello')
tick()
probe = json.loads(opt('ews_whatsapp_poll', '[]')).get('probe', [])
check('swipe-reply check: an hour of recording from the card; a swiped reply names one of our messages, a plain one does not; no text kept',
      m is not None and len(probe) == 2 and probe[0]['to'] and probe[0]['ext'] and probe[0]['kind'] != '' and not probe[1]['to'] and probe[1]['kind'] == ''
      and 'hello' not in json.dumps(probe), probe)
pg = adm.req(FEAT)[1]
check('...the results on the card', 'one of ours: Yes' in pg and 'Checking swipe-reply' in pg, '')

# ------------------------------------------------------------------ administrators, STOP, off
pg = adm.req(FEAT)[1]
check('Feature Configuration: counts only, until "Show the numbers"', 'Linked: 1' in pg and '+20 100 123 4567' not in pg and 'wa_people=1' in pg, '')
pg = adm.req(FEAT + '&wa_people=1')[1]
audit = q("SELECT action FROM {p}ews_audit_log WHERE action='whatsapp_numbers_viewed'")
check('...the full numbers for an administrator, and the showing in the Audit Log', '+20 100 123 4567' in pg and len(audit) >= 1, audit)
n = len(posts())
inbound('in_6', MINE, 'stop')
tick()
new = sent_texts()[n:]
check('STOP: stopped, with one answer', contact().get('state') == 'stopped' and len(new) == 1 and new[0]['recipient'] == MINE, (contact().get('state'), new))
n = len(posts())
notify('schedule')
tick()
check('...nothing more is sent after STOP', len(posts()) == n)
st, qs, _ = features()
n_rows = len(outbox())
notify('schedule')
check('off again: the minute job is cleared and notify() queues nothing', php("echo wp_next_scheduled('ews_whatsapp_tick')?1:0;").strip().endswith('0') and len(outbox()) == n_rows, qs)

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
