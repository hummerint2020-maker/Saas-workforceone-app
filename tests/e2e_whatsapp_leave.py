"""WhatsApp W2 (3.31.179, docs/tasks/whatsapp-w2.md): approving leave requests by swipe-replying on WhatsApp, with the fake gateway
of tests/e2e_whatsapp_mu.php.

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
             'ews_whatsapp_approvals','ews_e2e_wa_log','ews_e2e_wa_accounts','ews_e2e_wa_in','ews_e2e_wa_out','ews_e2e_wa_send_queue','ews_e2e_wa_status'] as $o) delete_option($o);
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


def inbound(mid, login, text, **extra):
    msgs = json.loads(opt('ews_e2e_wa_in', '[]'))
    msgs.append(dict(extra, **{'id': mid, 'direction': 'IN', 'fromMe': False, 'sentViaUm': False, 'isGroup': False, 'channel': 'WHATSAPP', 'messagingAccountId': 'acc_1',
                               'interlocutor': NUM[login], 'content': text, 'sentAt': datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%S.000Z'), 'deletedAt': None, 'attachments': []}))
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


def in_year(a, n):
    """The first offset from a whose n days stay in one year: a leave across the year end is refused (from December on)."""
    while day(a)[:4] != day(a + n - 1)[:4]:
        a += 1
    return a


def wa_tables():
    return [list(r.values())[0] for r in q("SHOW TABLES LIKE '{p}ews\\\\_wa\\\\_%'")]


# ------------------------------------------------------------------ W1 on (the key, the number), W2 off
features(wa_key=KEY)
setopt('ews_e2e_wa_accounts', [{'id': 'acc_1', 'channel': 'WHATSAPP_BAILYES', 'status': 'ACTIVE', 'phone': '201009998887', 'name': 'Support', 'sendIntervalSeconds': 5, 'syncExternalMessages': True}])
pg = adm.req(FEAT)[1]
m = re.search(r'href="([^"]*action=ews_whatsapp_test_connection[^"&]*&amp;_wpnonce[^"]*)"', pg) or re.search(r'href="([^"]*action=ews_whatsapp_test_connection[^"]*)"', pg)
adm.req(html.unescape(m.group(1)).replace('http://127.0.0.1:8080', ''))
st, qs, _ = features(whatsapp_enabled=1)
tick()
for who in ('wlmona', 'wlbig', 'emp1'):
    link(who)
check('setup: WhatsApp on and three people linked', qs.get('features_saved') == '1' and len(q("SELECT user_id FROM {p}ews_wa_contacts WHERE state='confirmed'")) == 3, qs)

n = len(sent())
L0 = new_leave(day(10))
tick()
check('W2 off: a leave gives Mona the short line only; no prompt table', len(to('wlmona', n)) == 1 and 'Swipe' not in to('wlmona', n)[0] and 'ews_wa_tokens' not in ''.join(wa_tables()),
      (to('wlmona', n), wa_tables()))
n = len(sent())
inbound('in_off_1', 'wlmona', '1')
tick()
check('...a "1" on WhatsApp is any other message: no answer, nothing decided', to('wlmona', n) == [] and steps(L0)[1] == [(1, 'PENDING'), (2, 'WAITING')]
      and q("SELECT kind FROM {p}ews_wa_inbound ORDER BY id DESC LIMIT 1")[0]['kind'] == 'other', steps(L0))
pg = mona.req(PROFILE)[1]
check('...My Profile has no approvals line', 'name="approve"' not in pg)
pg = adm.req(FEAT)[1]
check('...Feature Configuration shows the approvals block, off', 'name="wa_approve_present"' in pg and not re.search(r'name="wa_approve_leave" value="1"\s+checked', pg))

# ------------------------------------------------------------------ W2 on
st, qs, _ = features(wa_approve_leave=1, wa_approve_daily='500')
check('bad limits: refused, nothing saved', qs.get('features_error') == 'wa_approve_limits' and opt('ews_whatsapp_approvals', 'null') == 'null', qs)
st, qs, _ = features(wa_approve_leave=1)
check('on: saved, its table made', qs.get('features_saved') == '1' and (json.loads(opt('ews_whatsapp_approvals', '[]')) or {}).get('leave') == 1 and any('ews_wa_tokens' in t for t in wa_tables()), (qs, wa_tables()))
pg = emp.req(PROFILE)[1]
check('My Profile: no approvals line for someone who never approved', 'name="approve"' not in pg)
pg = mona.req(PROFILE)[1]
check('My Profile: the approvals line for an approver, off by default', 'name="approve"' in pg and not re.search(r'name="approve" value="1"\s+checked', pg))
st, body, _ = mona.req('/wp-admin/admin-post.php', {'action': 'ews_whatsapp_prefs', '_wpnonce': form_nonce(pg, 'ews_whatsapp_prefs'), 'ajax': '1',
                                                    'kinds[]': ['leave', 'system', 'schedule', 'correction', 'swap'], 'approve_present': '1', 'approve': '1'})
check('Mona turns it on (in place)', '"ok":true' in body and q("SELECT approve FROM {p}ews_wa_contacts WHERE user_id=%d" % ids['wlmona'])[0]['approve'] in (1, '1'), body[:200])
check('...the leave already waiting gets no prompt (only new ones)', token(L0) == ('void', 'before') and prompt_id(L0) == '', token(L0))

# ------------------------------------------------------------------ a prompt, and approve by swipe-reply
n = len(sent())
a1 = in_year(12, 2)
L1 = new_leave(day(a1), day(a1 + 1))
tick()
texts = to('wlmona', n)
check('a new leave: one prompt to Mona instead of the short line', len(texts) == 1 and 'Leave approval' in texts[0] and 'Sara Ali' in texts[0] and 'Annual Leave' in texts[0]
      and '2 days' in texts[0] and 'Swipe-reply' in texts[0] and 'level 1 of 2' in texts[0], texts)
check('...never the reason', texts and 'XYZ' not in texts[0] and 'wedding' not in texts[0], texts)
check('...the short line counted as sent as the prompt', int((q("SELECT COALESCE(SUM(n),0) n FROM {p}ews_wa_daily WHERE reason='as_prompt'") or [{'n': 0}])[0]['n']) >= 1, '')
pid = prompt_id(L1)
n = len(sent())
inbound('in_a1', 'wlmona', '1', replyToMessageId=pid, replyToExternalId='wamid.a1')
tick()
check('swipe-reply "1": level 1 approved as Mona, the leave goes to level 2', steps(L1)[1] == [(1, 'APPROVED'), (2, 'PENDING')] and token(L1) == ('used', 'advanced'), (steps(L1), token(L1)))
check('...Mona is told it moved to the next level', any('next level' in t for t in to('wlmona', n)), to('wlmona', n))
acted = q("SELECT acted_by_wp_user_id FROM {p}ews_approval_steps s JOIN {p}ews_approval_requests r ON r.id=s.approval_request_id WHERE r.entity_id=%d AND s.step_order=1" % L1)
check('...decided by Mona herself; the audit says from WhatsApp', int(acted[0]['acted_by_wp_user_id']) == ids['wlmona']
      and q("SELECT id FROM {p}ews_audit_log WHERE action='leave_approved' AND entity_id=%d AND details LIKE '%%from WhatsApp%%'" % L1) != []
      and q("SELECT id FROM {p}ews_audit_log WHERE action='whatsapp_decision'") != [], acted)
check('...Mona gets an in-app notice (never on WhatsApp)', q("SELECT id FROM {p}ews_notifications WHERE user_id=%d AND title='You approved a leave from WhatsApp'" % ids['wlmona']) != []
      and not any('You approved' in t for t in to('wlmona', n)), '')
n = len(sent())
inbound('in_a1b', 'wlmona', '1', replyToMessageId=pid)
tick()
check('the same swipe again: "already decided", nothing more', steps(L1)[1] == [(1, 'APPROVED'), (2, 'PENDING')] and any('already decided' in t for t in to('wlmona', n)), to('wlmona', n))
check('Big (level 2) did not opt in: no prompt for him', prompt_id(L1, 'wlbig') == '')

# ------------------------------------------------------------------ reject with a reason
L2 = new_leave(day(15))
tick()
inbound('in_r1', 'wlmona', '2 we need you on that day', replyToMessageId=prompt_id(L2))
tick()
st_, lst = steps(L2)
comment = q("SELECT s.comment FROM {p}ews_approval_steps s JOIN {p}ews_approval_requests r ON r.id=s.approval_request_id WHERE r.entity_id=%d AND s.step_order=1" % L2)
check('swipe-reply "2 reason": rejected, with the reason kept on the level', q("SELECT status FROM {p}ews_leave_requests WHERE id=%d" % L2)[0]['status'] == 'Rejected'
      and 'we need you' in (comment[0]['comment'] or '') and token(L2) == ('used', 'rejected'), (lst, comment))

# ------------------------------------------------------------------ a polite yes is never a reject; an employee's "ok" gets nothing
L2b = new_leave(day(16))
tick()
n = len(sent())
inbound('in_p1', 'wlmona', 'لا مانع', replyToMessageId=prompt_id(L2b))
inbound('in_p2', 'emp1', 'ok')
tick()
check('"لا مانع" on a prompt: nothing decided, the prompt still open (review W2, 1)', steps(L2b)[1] == [(1, 'PENDING'), (2, 'WAITING')] and token(L2b) == ('open', '')
      and not any('rejected' in t for t in to('wlmona', n)), (steps(L2b), token(L2b), to('wlmona', n)))
php("$wpdb->query(\"UPDATE {$p}ews_wa_inbound SET kind='hint_old' WHERE kind='hint'\");")   # the how-to is once an hour: let the next check see its own (rows kept: they stop a message being read twice)
check('...an employee who never turned it on writes "ok": no answer, as in W1', to('emp1', n) == [], to('emp1', n))

# ------------------------------------------------------------------ no swipe; decided in the app first
L3 = new_leave(day(17))
tick()
n = len(sent())
inbound('in_h1', 'wlmona', '1')
tick()
check('"1" without a swipe: nothing decided, a how-to answer', steps(L3)[1] == [(1, 'PENDING'), (2, 'WAITING')] and any('swipe-reply to the request message' in t for t in to('wlmona', n)),
      (to('wlmona', n), q("SELECT kind,from_hash<>'' h FROM {p}ews_wa_inbound ORDER BY id DESC LIMIT 3"), q("SELECT id,kind,status,reason,next_try_at FROM {p}ews_wa_outbox WHERE user_id=%d ORDER BY id DESC LIMIT 4" % ids['wlmona'])))
php("""$o=new EWS_Manager_V31_1(); wp_set_current_user(%d); $r=$o->leave_decide(%d,'approve','',null); echo $r['code'];""" % (ids['wlmona'], L3))
n = len(sent())
inbound('in_h2', 'wlmona', '1', replyToMessageId=prompt_id(L3))
tick()
check('decided in the app first: the swipe changes nothing (first decision wins)', steps(L3)[1] == [(1, 'APPROVED'), (2, 'PENDING')] and token(L3)[0] == 'void'
      and len(q("SELECT id FROM {p}ews_audit_log WHERE action='leave_approved' AND entity_id=%d" % L3)) == 1, (steps(L3), token(L3), to('wlmona', n)))

# ------------------------------------------------------------------ not prompted
n = len(sent())
a4 = in_year(30, 4)   # after the others (25, 27): four days in one year
L4 = new_leave(day(a4), day(a4 + 3))
tick()
check('a leave longer than 3 days: no prompt, the short line instead', prompt_id(L4) == '' and token(L4) == ('void', 'days') and len(to('wlmona', n)) == 1 and 'Swipe' not in to('wlmona', n)[0],
      (token(L4), to('wlmona', n)))

# ------------------------------------------------------------------ quiet hours hold a prompt
now_local = php("echo current_time('H:i');").strip().splitlines()[-1]
h, m_ = map(int, now_local.split(':'))
features(wa_quiet_from='%02d:%02d' % ((h + 23) % 24, m_), wa_quiet_until='%02d:%02d' % ((h + 1) % 24, m_))
n = len(sent())
L5 = new_leave(day(25))
tick()
row = q("SELECT o.status,o.reason FROM {p}ews_wa_outbox o JOIN {p}ews_wa_tokens t ON t.id=o.token_id WHERE t.entity_id=%d" % L5)
check('quiet hours: the prompt waits for the morning', to('wlmona', n) == [] and row and row[0]['status'] == 'queued' and row[0]['reason'] == 'quiet', row)
features()

# ------------------------------------------------------------------ the log
pg = adm.req('/wp-admin/admin.php?page=ews31-whatsapp-log&kind=leave_approval&period=7')[1]
check('the WhatsApp log: approval messages with what Mona replied', 'Leave approval' in pg and 'Reply: Approved; moved to the next level' in pg and 'Reply: Rejected' in pg, '')

# ------------------------------------------------------------------ STOP and the switch close the open prompts
inbound('in_stop', 'wlmona', 'STOP')
tick()
check('STOP: her open prompts are closed', token(L5) == ('void', 'stop'), token(L5))
php("$wpdb->query(\"UPDATE {$p}ews_wa_contacts SET state='confirmed' WHERE user_id=%d\");" % ids['wlmona'])
L6 = new_leave(day(27))
tick()
st, qs, _ = features(wa_approve_leave=None)
n = len(sent())
inbound('in_off_2', 'wlmona', '1', replyToMessageId=prompt_id(L6))
tick()
check('switched off: every open prompt closed, and a swipe "1" decides nothing', token(L6) == ('void', 'off') and steps(L6)[1] == [(1, 'PENDING'), (2, 'WAITING')] and to('wlmona', n) == [],
      (token(L6), steps(L6)))

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
