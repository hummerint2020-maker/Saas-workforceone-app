"""WhatsApp hidden numbers (3.31.181, docs/tasks/whatsapp-lid.md): a WhatsApp that hides its number ("…@lid") links by the code
alone, with the fake gateway of tests/e2e_whatsapp_mu.php. (The W2 setup below is shared with tests/e2e_whatsapp_leave.py.)

Off (the default): "START code" from a hidden id links nothing, no column is added, the card and the Features page are as before.
On: the columns are made; START + the code from a hidden id links the person (the reply to the typed number, the audit says "by the
code alone", the card says so); wrong codes lock a hidden id after 5 and all hidden ids after 20 an hour (a number still links);
an expired code, a hidden id already linked to someone else; STOP and HELP from the hidden id; a leave prompt approved by a swipe
from the hidden id, never from the typed number; one hint an hour; switched off: replies not read, prompts closed, approving off,
notifications go on; a new number forgets the hidden id.

Off (W1 on, W2 off): a leave gives the approver the short line only, no table, and a "1" sent on WhatsApp is any other message.
On: the switch makes its table; a manager opts in on My Profile (what was already waiting gets no prompt); a new leave gives one
prompt (name, type, days, dates; never the reason) instead of the short line; a swipe-reply "1" approves level 1 as the manager
(the level moves on, the audit says "from WhatsApp", the manager gets an in-app notice); "2 reason" rejects with the reason; a "1"
without a swipe decides nothing; decided in the app first: the reply changes nothing; a leave longer than the limit, their own
request: no prompt; quiet hours hold a prompt; STOP and the switch off close the open prompts.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_whatsapp_leave.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. Wipes Workforce One test data.
"""
import atexit, datetime, html, json, os, re, sys, urllib.parse, base64

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, q, results, today, wp, HERE  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
KEY = 'um_live_TEST' + 'k' * 30
NUM = {'wlmona': '+201001110001', 'wlbig': '+201001110002', 'emp1': '+201001110003'}
FEAT = '/wp-admin/admin.php?page=ews31-features'
PROFILE = '/app/?ews_view=profile'

RESET = """
    foreach(['ews_wa_contacts','ews_wa_outbox','ews_wa_inbound','ews_wa_daily','ews_wa_tokens'] as $t) $wpdb->query("DROP TABLE IF EXISTS {$p}$t");
    foreach(['ews_feature_whatsapp','ews_whatsapp_key','ews_whatsapp_gateway','ews_whatsapp_settings','ews_whatsapp_policy','ews_whatsapp_tables','ews_whatsapp_poll','ews_whatsapp_health',
             'ews_whatsapp_approvals','ews_whatsapp_lid','ews_e2e_wa_log','ews_e2e_wa_accounts','ews_e2e_wa_in','ews_e2e_wa_out','ews_e2e_wa_send_queue','ews_e2e_wa_status'] as $o) delete_option($o);
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient%%ews\\\\_wa\\\\_%%'");
    wp_clear_scheduled_hook('ews_whatsapp_tick'); wp_clear_scheduled_hook('ews_whatsapp_send');
"""
php(RESET)
php("$d=WPMU_PLUGIN_DIR; if(!is_dir($d)) wp_mkdir_p($d); copy('%s',$d.'/ews-e2e-whatsapp-mu.php');" % os.path.join(HERE, 'e2e_whatsapp_mu.php'))
atexit.register(lambda: (php("@unlink(WPMU_PLUGIN_DIR.'/ews-e2e-whatsapp-mu.php');"), php(RESET)))

# ------------------------------------------------------------------ people: emp1 asks, Mona (level 1) then Big (level 2) decide
ids = json.loads(php("""
    $eid=(int)json_decode(file_get_contents(getenv('S').'/ids.json'))->eid;
    foreach(['ews_leave_requests','ews_leave_balances','ews_leave_schedule_snapshots','ews_approval_requests','ews_approval_steps','ews_approval_workflow_steps',
             'ews_employee_relationships','ews_audit_log','ews_notifications','ews_substitutes'] as $t) $wpdb->query("DELETE FROM {$p}$t");
    $wpdb->query("UPDATE {$p}ews_approval_workflows SET approval_mode='NONE',active=0");
    foreach(['ews_approval_allow_self','ews_approval_self_rule','ews_approval_deadlines','ews_approval_settings'] as $o) delete_option($o);
    update_option('ews_working_days',[0,1,2,3,4,5,6],false);
    update_option('ews_feature_my_approvals',1,false);
    $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name IN ('wlmona','wlbig')");
    $out=['emp'=>$eid,'emp1'=>(int)get_user_by('login','emp1')->ID];
    foreach(['wlmona'=>'Mona Manager','wlbig'=>'Big Boss'] as $login=>$name){
        $uid=username_exists($login)?:wp_create_user($login,$login.'pass',$login.'@example.com');
        $u=new WP_User($uid);$u->set_role('subscriber');
        $wpdb->insert($p.'ews_employees',['name'=>$name,'domain_name'=>$login,'email'=>$login.'@example.com','wp_user_id'=>$uid,'active'=>1,'attendance_enabled'=>1]);
        $out[$login.'_eid']=(int)$wpdb->insert_id;$out[$login]=(int)$uid;
    }
    $wpdb->query("UPDATE {$p}ews_employees SET name='Sara Ali' WHERE id=$eid");
    $type=(int)$wpdb->get_var("SELECT id FROM {$p}ews_leave_types WHERE name='Annual Leave'");
    $wpdb->query("UPDATE {$p}ews_leave_types SET active=1,deduct_balance=1,annual_entitlement=30,kind='planned',after_days=0 WHERE id=$type");
    foreach([0,1] as $y) $wpdb->insert($p.'ews_leave_balances',['employee_id'=>$eid,'leave_type_id'=>$type,'leave_year'=>(int)current_time('Y')+$y,'entitlement'=>30,'used'=>0,'pending'=>0]);
    $out['type']=$type;
    echo wp_json_encode($out);
""").splitlines()[-1])
E = ids['emp']
for who, sup in ((E, ids['wlmona_eid']), (ids['wlmona_eid'], ids['wlbig_eid'])):
    php("$wpdb->insert($p.'ews_employee_relationships',['employee_id'=>%d,'relationship_type'=>'supervisor','related_employee_id'=>%d,'active'=>1]);" % (who, sup))
out = php("""$o=new EWS_Manager_V31_1(); $m=new ReflectionMethod('EWS_Manager_V31_1','approval_configure_workflow'); $m->setAccessible(true);
    $r=$m->invoke($o,'vacation','LEVEL_2',[1=>['resolver_type'=>'SUPERVISOR','resolver_value'=>0],2=>['resolver_type'=>'MANAGERS_MANAGER','resolver_value'=>0]],\\WorkforceOne\\Approvals\\Workflows::IN_USE['vacation'][1]);
    echo is_wp_error($r)?$r->get_error_message():'ok';""")
assert out.strip().endswith('ok'), out

adm, emp, mona = Session('admin', 'admin'), Session('emp1', 'emp1pass'), Session('wlmona', 'wlmonapass')


def opt(name, default="''"):
    return php("echo wp_json_encode(get_option('%s',%s));" % (name, default)).splitlines()[-1]


def setopt(name, value):
    php("update_option('%s',json_decode(base64_decode('%s'),true),false);" % (name, base64.b64encode(json.dumps(value).encode()).decode()))


def sent():
    return [json.loads(r['body']) for r in json.loads(opt('ews_e2e_wa_log', '[]')) if r['method'] == 'POST']


def to(login, since=0):
    return [b['text'] for b in sent()[since:] if b['recipient'] == NUM[login]]


def tick():
    php("$o=new EWS_Manager_V31_1(); $o->whatsapp_tick();")


def inbound(mid, login, text, sender=None, **extra):
    msgs = json.loads(opt('ews_e2e_wa_in', '[]'))
    msgs.append(dict(extra, **{'id': mid, 'direction': 'IN', 'fromMe': False, 'sentViaUm': False, 'isGroup': False, 'channel': 'WHATSAPP', 'messagingAccountId': 'acc_1',
                               'interlocutor': sender or NUM[login], 'content': text, 'sentAt': datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%S.000Z'), 'deletedAt': None, 'attachments': []}))
    setopt('ews_e2e_wa_in', msgs)


def form_nonce(page, action):
    for f in re.findall(r'<form.*?</form>', page, re.S):
        if 'name="action" value="%s"' % action in f:
            m = re.search(r'name="_wpnonce" value="([^"]+)"', f)
            if m:
                return m.group(1)
    return None


def features(**extra):
    pg = adm.req(FEAT)[1]
    data = {'_wpnonce': form_nonce(pg, 'ews31_features_save'), 'whatsapp_present': 1, 'wa_quiet_from': '00:00', 'wa_quiet_until': '00:00',
            'wa_person_daily': '50', 'wa_person_hourly': '20', 'wa_site_daily': '500', 'wa_site_per_minute': '20', 'wa_warmup_days': '0', 'wa_warmup_daily': '50',
            'wa_notify_ttl_hours': '12', 'wa_include_link': 1}
    if re.search(r'name="whatsapp_enabled" value="1"\s+checked', pg):   # the page keeps what is on, as a person saving it would
        data['whatsapp_enabled'] = 1
    if 'name="wa_lid_present"' in pg:
        data['wa_lid_present'] = 1
        if re.search(r'name="wa_lid" value="1"\s+checked', pg):
            data['wa_lid'] = 1
    if 'name="wa_approve_present"' in pg:
        data.update({'wa_approve_present': 1, 'wa_approve_max_days': '3', 'wa_approve_daily': '20', 'wa_approve_hours': '24'})
        if re.search(r'name="wa_approve_leave" value="1"\s+checked', pg):
            data['wa_approve_leave'] = 1
    data.update(extra)
    data = {k: v for k, v in data.items() if v is not None}
    return adm.post('ews31_features_save', **data)


def link(login):
    """A confirmed WhatsApp contact for this person (W1's linking is tested in e2e_whatsapp.py)."""
    php("""$o=new EWS_Manager_V31_1(); $r=function($n)use($o){$m=new ReflectionMethod($o,$n);$m->setAccessible(true);return $m;};
        $n='%s'; $uid=(int)get_user_by('login','%s')->ID;
        $r('whatsapp_store')->invoke($o)->saveContact($uid,['number_sealed'=>\\WorkforceOne\\Support\\SecretBox::seal($n,$r('whatsapp_secret')->invoke($o,'number')),
            'number_hash'=>$r('whatsapp_number_hash')->invoke($o,$n),'state'=>'confirmed','confirmed_at'=>gmdate('Y-m-d H:i:s')]);""" % (NUM[login], login))


def new_leave(start, end=None, reason='Family wedding XYZ'):
    n = emp.nonce('ews_vacation_request_create')
    emp.post('ews_vacation_request_create', _wpnonce=n, leave_type_id=ids['type'], start_date=start, end_date=end or start, reason=reason)
    return int(q("SELECT id FROM {p}ews_leave_requests WHERE start_date='%s' ORDER BY id DESC LIMIT 1" % start)[0]['id'])


def steps(lid):
    ar = q("SELECT id,status FROM {p}ews_approval_requests WHERE entity_type='leave' AND entity_id=%d ORDER BY id DESC LIMIT 1" % lid)
    return (ar[0]['status'], [(int(r['step_order']), r['status']) for r in q("SELECT step_order,status FROM {p}ews_approval_steps WHERE approval_request_id=%s ORDER BY step_order" % ar[0]['id'])]) if ar else (None, [])


def prompt_id(lid, login='wlmona'):
    r = q("SELECT o.provider_id FROM {p}ews_wa_outbox o JOIN {p}ews_wa_tokens t ON t.id=o.token_id WHERE t.entity_id=%d AND o.user_id=%d AND o.kind='approval'" % (lid, ids[login]))
    return r[0]['provider_id'] if r and r[0]['provider_id'] else ''


def token(lid, login='wlmona'):
    r = q("SELECT state,outcome FROM {p}ews_wa_tokens WHERE entity_id=%d AND user_id=%d ORDER BY id DESC LIMIT 1" % (lid, ids[login]))
    return (r[0]['state'], r[0]['outcome']) if r else (None, None)


def day(n):
    return (today + datetime.timedelta(days=n)).isoformat()


def wa_tables():
    return [list(r.values())[0] for r in q("SHOW TABLES LIKE '{p}ews\\\\_wa\\\\_%'")]



LID_MONA = '214748364712345@lid'
LID_X = '998877665544332@lid'


def contact(login):
    r = q("SELECT * FROM {p}ews_wa_contacts WHERE user_id=%d" % ids[login])
    return r[0] if r else {}


def kinds(n=1):
    return [r['kind'] for r in q("SELECT kind FROM {p}ews_wa_inbound ORDER BY id DESC LIMIT %d" % n)][::-1]


def cols():
    return [r['Field'] for r in q("SHOW COLUMNS FROM {p}ews_wa_contacts")]


def pending(login):
    """The person types their number on My Profile (as W1): waiting for START, with a code."""
    s = Session(login, login + 'pass')
    pg = s.req(PROFILE)[1]
    s.post('ews_whatsapp_number', _wpnonce=form_nonce(pg, 'ews_whatsapp_number'), number=NUM[login], consent=1)
    return php("echo get_transient('ews_wa_code_%d');" % ids[login]).strip().splitlines()[-1]


# ------------------------------------------------------------------ WhatsApp on, hidden numbers off (the default)
features(wa_key=KEY)
setopt('ews_e2e_wa_accounts', [{'id': 'acc_1', 'channel': 'WHATSAPP_BAILYES', 'status': 'ACTIVE', 'phone': '201009998887', 'name': 'Support', 'sendIntervalSeconds': 5, 'syncExternalMessages': True}])
pg = adm.req(FEAT)[1]
m = re.search(r'href="([^"]*action=ews_whatsapp_test_connection[^"]*)"', pg)
adm.req(html.unescape(m.group(1)).replace('http://127.0.0.1:8080', ''))
st, qs, _ = features(whatsapp_enabled=1)
tick()
link('wlbig')
check('setup: WhatsApp on', qs.get('features_saved') == '1', qs)
pg = adm.req(FEAT)[1]
check('off: the Features page shows the hidden-numbers row, unchecked', 'name="wa_lid_present"' in pg and not re.search(r'name="wa_lid" value="1"\s+checked', pg))
CODE = pending('wlmona')
n = len(sent())
inbound('h_off', 'wlmona', 'START ' + CODE, sender=LID_MONA)
tick()
check('off: START with the right code from a hidden id links nothing, no answer, recorded as hidden', contact('wlmona').get('state') == 'pending' and kinds() == ['hidden']
      and sent()[n:] == [] and q("SELECT from_hash FROM {p}ews_wa_inbound ORDER BY id DESC LIMIT 1")[0]['from_hash'] == '', (contact('wlmona').get('state'), kinds()))
check('off: no hidden-number column is added', 'lid_hash' not in cols(), cols())

# ------------------------------------------------------------------ switched on
st, qs, _ = features(wa_lid=1)
lid_opt = json.loads(opt('ews_whatsapp_lid', '[]')) or {}
check('on: saved, the columns made, audited', qs.get('features_saved') == '1' and lid_opt.get('on') == 1 and lid_opt.get('made') == 1 and 'lid_hash' in cols() and 'linked_via' in cols()
      and q("SELECT id FROM {p}ews_audit_log WHERE action='whatsapp_lid_update'") != [], (qs, lid_opt, cols()))
pg = Session('wlmona', 'wlmonapass').req(PROFILE)[1]
check('My Profile while waiting: "send it from your WhatsApp on that number"', 'Send it from your WhatsApp on that number' in pg)

# wrong codes: 5 an hour from one hidden id
for i in range(5):
    inbound('h_bad_%d' % i, 'wlmona', 'START ZZZZZ' + 'ABCDE'[i], sender=LID_X)
inbound('h_bad_5', 'wlmona', 'START ' + CODE, sender=LID_X)
tick()
check('5 wrong codes from one hidden id: the 6th is locked, even with the right code', kinds(6) == ['lid_bad'] * 5 + ['locked'] and contact('wlmona').get('state') == 'pending', kinds(6))

# a valid code: linked by the code alone
n = len(sent())
inbound('h_ok', 'wlmona', 'START ' + CODE.lower(), sender=LID_MONA.replace('@lid', ':7@lid'))
tick()
c = contact('wlmona')
replies = to('wlmona', n)
check('START + the code from a hidden id: linked by the code, the hidden id kept (hashed)', c.get('state') == 'confirmed' and c.get('linked_via') == 'lid' and len(c.get('lid_hash') or '') == 64
      and '214748364712345' not in json.dumps(q("SELECT * FROM {p}ews_wa_inbound")), (c.get('state'), c.get('linked_via')))
check('...the confirmation goes to the typed number, with its own text', len(replies) == 1 and 'linked by its code' in replies[0], replies)
check('...the audit says "by the code alone"', q("SELECT id FROM {p}ews_audit_log WHERE action='whatsapp_confirmed' AND details LIKE '%%by the code alone%%'") != [])
pg = Session('wlmona', 'wlmonapass').req(PROFILE)[1]
check('My Profile: linked, with the "linked by the code" line', 'hides its number, so it was linked by the code' in pg, '')
n = len(sent())
msgs = json.loads(opt('ews_e2e_wa_in', '[]'))
setopt('ews_e2e_wa_in', msgs + [msgs[-1]])
tick()
check('the same message read twice is handled once', to('wlmona', n) == [], to('wlmona', n))

# another person's code from Mona's hidden id: taken
CODE2 = pending('emp1')
inbound('h_taken', 'emp1', 'START ' + CODE2, sender=LID_MONA)
tick()
check('a hidden id already linked to someone else: not linked again, no reply', kinds() == ['lid_taken'] and contact('emp1').get('state') == 'pending', kinds())

# an expired code
php("$wpdb->query(\"UPDATE {$p}ews_wa_contacts SET code_expires='2001-01-01 00:00:00' WHERE user_id=%d\");" % ids['emp1'])
inbound('h_exp', 'emp1', 'START ' + CODE2, sender='112233445566778@lid')
tick()
check('an expired code: not linked', kinds() == ['lid_bad'] and contact('emp1').get('state') == 'pending', kinds())

# 20 wrong codes an hour from all hidden ids: linking by code pauses; a number still links
php("$wpdb->query(\"UPDATE {$p}ews_wa_contacts SET code_expires=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 20 MINUTE) WHERE user_id=%d\");" % ids['emp1'])
have = len(q("SELECT id FROM {p}ews_wa_inbound WHERE kind='lid_bad'"))
for i in range(20 - have):
    inbound('h_site_%d' % i, 'emp1', 'START QQQQ' + 'ABCDEFGHJK'[i % 10] + 'Z', sender='5%014d@lid' % i)
inbound('h_site_last', 'emp1', 'START ' + CODE2, sender='700000000000001@lid')
tick()
check('20 wrong codes an hour from hidden ids: the next one is paused, even with the right code', kinds() == ['lid_locked'] and contact('emp1').get('state') == 'pending', kinds())
inbound('h_num', 'emp1', 'START ' + CODE2)
tick()
check('...linking from the typed number still works', contact('emp1').get('state') == 'confirmed' and not contact('emp1').get('linked_via'), contact('emp1'))
php("$wpdb->query(\"UPDATE {$p}ews_wa_inbound SET created_at='2001-01-01 00:00:00' WHERE kind IN ('lid_bad','lid_locked','locked')\");")

# HELP from the hidden id
n = len(sent())
inbound('h_help', 'wlmona', 'HELP', sender=LID_MONA)
tick()
check('HELP from the hidden id: the help answer, to the typed number', any('STOP' in t for t in to('wlmona', n)), to('wlmona', n))

# ------------------------------------------------------------------ W2: approving from the hidden id
features(wa_approve_leave=1)
L0 = new_leave(day(10))   # Mona becomes an approver, so My Profile offers her approving (as in e2e_whatsapp_leave.py)
tick()
pg = mona.req(PROFILE)[1]
mona.req('/wp-admin/admin-post.php', {'action': 'ews_whatsapp_prefs', '_wpnonce': form_nonce(pg, 'ews_whatsapp_prefs'), 'ajax': '1',
                                      'kinds[]': ['leave', 'system', 'schedule', 'correction', 'swap'], 'approve_present': '1', 'approve': '1'})
check('Mona (linked by the code) turns approving on', str(contact('wlmona').get('approve')) == '1', contact('wlmona').get('approve'))
n = len(sent())
L1 = new_leave(day(12))
tick()
check('a leave: the prompt goes to the typed number', len(to('wlmona', n)) == 1 and 'Swipe' in to('wlmona', n)[0], to('wlmona', n))
pid = prompt_id(L1)
inbound('h_w2_num', 'wlmona', '1', replyToMessageId=pid)
tick()
check('a swipe "1" from the typed number (unproven) decides nothing; the prompt stays open', steps(L1)[1] == [(1, 'PENDING'), (2, 'WAITING')] and token(L1) == ('open', ''), (steps(L1), token(L1)))
inbound('h_w2_lid', 'wlmona', '1', sender=LID_MONA, replyToMessageId=pid)
tick()
check('a swipe "1" from the hidden id: approved as Mona', steps(L1)[1] == [(1, 'APPROVED'), (2, 'PENDING')] and token(L1) == ('used', 'advanced'), (steps(L1), token(L1)))
n = len(sent())
inbound('h_hint1', 'wlmona', '1', sender=LID_MONA)
inbound('h_hint2', 'wlmona', '2', sender=LID_MONA)
tick()
check('a "1" and a "2" without a swipe from the hidden id: one how-to an hour, not two', len(to('wlmona', n)) == 1, to('wlmona', n))

# ------------------------------------------------------------------ switched off
L2 = new_leave(day(15))
tick()
st, qs, _ = features(wa_lid=None)
c = contact('wlmona')
check('off: Mona stays linked, her prompts are closed and approving from WhatsApp is off', qs.get('features_saved') == '1' and c.get('state') == 'confirmed'
      and token(L2)[0] == 'void' and str(c.get('approve')) == '0', (qs, c.get('state'), token(L2), c.get('approve')))
n = len(sent())
inbound('h_off_stop', 'wlmona', 'STOP', sender=LID_MONA)
tick()
check('...a message from her hidden id is not read (hidden), she stays linked', kinds() == ['hidden'] and contact('wlmona').get('state') == 'confirmed', kinds())
php("$o=new EWS_Manager_V31_1(); $m=new ReflectionMethod($o,'notify'); $m->setAccessible(true); $m->invoke($o,%d,'leave','t','m',[]);" % ids['wlmona'])
tick()
check('...her notifications still go to the typed number', len(to('wlmona', n)) == 1, to('wlmona', n))

# ------------------------------------------------------------------ on again; STOP; a new number
features(wa_lid=1)
inbound('h_stop', 'wlmona', 'STOP', sender=LID_MONA)
tick()
check('on again: STOP from her hidden id stops', contact('wlmona').get('state') == 'stopped', contact('wlmona').get('state'))
pending('wlmona')
check('a new number: the hidden-id link is forgotten (she sends START again)', contact('wlmona').get('lid_hash') is None and contact('wlmona').get('linked_via') is None, contact('wlmona'))

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
