"""My approvals, overdue first (3.31.203, docs/tasks/approvals-overdue-first.md): off by default (the page as before); on, only while My
approvals is on: the overdue requests, what a colleague asked, the rest, with what each decision needs on its card; the same forms; "Your last
decisions" from every way a decision is stored, never an automatic one, HR's own record or another person's; what must stay private; Show
older for two months in pages; a person who decides without levels keeps the page; the same number of queries for few and for many.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_approvals_overdue.py <state-dir>
Needs tests/e2e_setup.php users at http://127.0.0.1:8080. Wipes every request; never run against a real site.
"""
import html, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, results, wp, HERE  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
php("""file_put_contents(getenv('S').'/ao_saved.ser',serialize(['o'=>$wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%' AND option_name NOT LIKE '%transient%'",ARRAY_A),
    'w'=>$wpdb->get_results("SELECT * FROM {$p}ews_approval_workflows",ARRAY_A),'s'=>$wpdb->get_results("SELECT * FROM {$p}ews_approval_workflow_steps",ARRAY_A),'t'=>$wpdb->get_results("SELECT * FROM {$p}ews_leave_types",ARRAY_A),
    'b'=>$wpdb->get_results("SELECT * FROM {$p}ews_leave_balances",ARRAY_A),'r'=>$wpdb->get_results("SELECT * FROM {$p}ews_employee_relationships",ARRAY_A)]));""")
opt = lambda k, v: php("update_option('ews_feature_%s',%d,false);" % (k, v))
text = lambda s: re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', s))).strip()
U = '/app/?ews_view=approvals'
SEED = os.path.join(HERE, 'approvals_overdue_seed.php')


def seed(**env):
    for k in ('AO_EMPTY', 'AO_NONE', 'AO_MANY', 'AO_MORE'): os.environ.pop(k, None)
    os.environ.update({k: str(v) for k, v in env.items()})
    return json.loads(wp('eval-file', SEED).splitlines()[-1])


def cards(page):
    return dict(re.findall(r'<article class="wfo-ao-box wfo-ao-card[^>]*data-apv-item="([^"]+)"[^>]*>(.*?)</article>', page, re.S))


def decisions(page):
    return re.findall(r'data-decision="([^"]+)">(.*?)</article>', page, re.S)


def section(page, key):
    m = re.search(r'aria-labelledby="wfo-ao-%s">(.*?)</section>' % key, page, re.S)
    return m.group(1) if m else ''


def named(page, name):
    """The card of a person."""
    return next((c for c in cards(page).values() if '<b dir="auto">%s</b>' % name in c), '')


def form(card):
    return {k: html.unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*name="([^"]+)" value="([^"]*)"', card)}


try:
    ids = seed()
    check('the seed wrote everything', ids['error'] == '', ids)
    opt('approvals_overdue_first', 0)
    adm, mona, sara, karim = Session('admin', 'admin'), Session('aomona', 'aomonapass'), Session('aosara', 'aosarapass'), Session('aokarim', 'aokarimpass')

    # ---------------------------------------------------------------- the switch
    _, off, _ = mona.req(U)
    check('off by default: the page as before, no new stylesheet or script', 'wfo-ao' not in off and 'approvals-overdue' not in off and off.count('data-apv-item') == 7 and 'wfo-apv-kpis' in off)
    check('...a person who decides without levels has no page once nothing waits', 'ews_view=approvals' not in sara.req('/app/')[1])
    _, f, _ = adm.req('/wp-admin/admin.php?page=ews31-features')
    nonce = re.search(r'value="ews31_features_save".*?name="_wpnonce" value="([^"]+)"|name="_wpnonce" value="([^"]+)".*?value="ews31_features_save"', f, re.S)
    nonce = nonce.group(1) or nonce.group(2)
    save = lambda **d: adm.req('/wp-admin/admin-post.php', {'action': 'ews31_features_save', '_wpnonce': nonce, **d})
    state = lambda: php("echo (int)get_option('ews_feature_approvals_overdue_first'),'|',(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_audit_log WHERE action='approvals_overdue_first_feature_update'\");").split('|')
    n0 = int(state()[1])
    save(approvals_overdue_first_present=1, approvals_overdue_first_enabled=1)
    check('saved from Features, with one line in the Audit Log', state() == ['1', str(n0 + 1)], state())
    save(); save(approvals_overdue_first_present=1, approvals_overdue_first_enabled=1)
    check('...a save without the card, or with nothing changed, writes nothing', state() == ['1', str(n0 + 1)], state())
    ids = seed()   # a bare save of the old form switches off what it does not send

    # ---------------------------------------------------------------- the cards
    st, page, _ = mona.req(U)
    check('on: the new page and its stylesheet', st == 200 and 'wfo-ao-main' in page and 'app-approvals-overdue' in page and 'wfo-apv-kpis' not in page)
    late, peer, wait = section(page, 'late'), section(page, 'peer'), section(page, 'wait')
    check('Overdue first (the longest waiting on top), then what a colleague asked, then the rest', 0 < page.find('id="wfo-ao-late"') < page.find('id="wfo-ao-peer"') < page.find('id="wfo-ao-wait"') < page.find('id="wfo-ao-last"')
          and late.index('Salma Nabil') < late.index('Karim Adel') and late.count('data-apv-item') == 2 and peer.count('data-apv-item') == 1 and wait.count('data-apv-item') == 4, (late.count('data-apv-item'), wait.count('data-apv-item')))
    face = lambda name: text(named(page, name).split('wfo-ao-foot')[0])
    t = face('Karim Adel')
    check('a leave: its days and dates, the balance after, the reason, on the card itself', '3 days' in t and '8 days left after' in t and 'Family trip' in t and 'Overdue' in t and 'Annual Leave' in t, t)
    check('...its levels and job inside Details', 'Sales executive' in text(named(page, 'Karim Adel').split('wfo-ao-foot')[1]) and 'Nour Hany' in named(page, 'Karim Adel').split('wfo-ao-foot')[1])
    t = face('Salma Nabil')
    check('overtime: how long, when, why', '3 h' in t and '18:00–21:00' in t.replace('\u2066', '').replace('\u2069', '') and 'Month end closing' in t, t)
    t = face('Youssef Hany')
    check('a swap asked of her: what each will work, Accept and Decline', 'You will work: Office' in t and 'Youssef will work: WFH' in t and '>Accept<' in re.sub(r'<svg.*?</svg>', '', peer) and '>Decline<' in peer, t)
    check('a correction, an advance moved up, a letter with the salary, a schedule change', '17:05' in face('Dina Sami') and 'Phone battery died' in face('Dina Sami') and '6,000' in face('Mostafa Ali') and 'Moved up from Sami Fouad' in face('Mostafa Ali')
          and 'Salary certificate' in face('Laila Samir') and 'Shows the salary' in face('Laila Samir') and '2 days' in face('Hana Magdy') and '1 person' in face('Hana Magdy'), [face(n) for n in ('Dina Sami', 'Mostafa Ali', 'Laila Samir', 'Hana Magdy')])
    check('...the days of the schedule change are in Details', 'wfo-sc-list' in named(page, 'Hana Magdy').split('wfo-ao-in')[1])
    check('Reject asks inside the card; a correction always needs a reason (its handler refuses an empty one)', 'data-ao-need' in named(page, 'Dina Sami') and 'data-ao-need' not in named(page, 'Karim Adel') and 'Why do you reject it?' in named(page, 'Karim Adel'))
    check('...one note field is live, the panel\'s waits for the script', all(len(re.findall(r'<textarea name="note"(?![^>]*disabled)', c)) <= 1 for c in cards(page).values()))
    kinds = text(re.search(r'<nav class="wfo-ao-kinds".*?</nav>', page, re.S).group(0))
    check('the kinds with how many', 'All 7' in kinds and 'Overdue only 2' in kinds and 'Leave 1' in kinds and 'HR letters 1' in kinds, kinds)
    p2 = mona.req(U + '&apv_kind=overtime')[1]
    check('a kind narrows what waits; its counts and the last decisions stay', list(cards(p2)) and len(cards(p2)) == 1 and 'All 7' in text(p2) and len(decisions(p2)) == 5)
    p2 = mona.req(U + '&apv_kind=late')[1]
    check('Overdue only', len(cards(p2)) == 2 and 'wfo-ao-wait"' not in p2)
    p2 = mona.req(U + '&apv_swap=%d' % ids['swap'])[1]
    check('a notification opens on its swap, marked', re.search(r'wfo-ao-card[^"]* is-focus" [^>]*id="apv-swap-%d"' % ids['swap'], p2) is not None)
    php("update_option('ews_approval_reject_note',['vacation'=>1],false);")
    check('a type set to need a reason needs it here', 'data-ao-need' in named(mona.req(U)[1], 'Karim Adel') and 'Needed.' in text(named(mona.req(U)[1], 'Karim Adel')))
    php("update_option('ews_approval_reject_note',[],false);")
    sums = re.findall(r'<summary[^>]*>(.*?)</summary>', page, re.S)
    check('no link, button or field inside a summary', sums and not any(re.search(r'<(a|button|input|select|form)\b', s) for s in sums))

    # ---------------------------------------------------------------- the last decisions
    D = decisions(page)
    keys = [k for k, _ in D]
    check('her last five, newest first', keys == ['leave-%d' % ids['d_open'], 'leave-%d' % ids['d_sub'], 'attendance_correction-%d' % ids['s_hr_stage'], 'schedule_swap-%d' % ids['d_peer'], 'overtime_request-%d' % ids['d_no']], keys)
    d = {k: text(v) for k, v in D}
    t = d['leave-%d' % ids['d_open']]
    check('approved at her level: who has it now, her note escaped, the path', 'Now with Nour Hany' in t and 'Your note Have <b>fun</b>' in t and '<b>fun</b>' not in dict(D)['leave-%d' % ids['d_open']] and 'Mona Adel approved' in t, t)
    check('what Sami decided while she was away says so', 'Decided by Sami Fouad while you were away' in d['leave-%d' % ids['d_sub']], d['leave-%d' % ids['d_sub']])
    check('...what he decided for another manager is not here', 'leave-%d' % ids['d_other_sub'] not in page)
    check('a rejection with its reason; a swap she accepted', 'Rejected' in d['overtime_request-%d' % ids['d_no']] and 'Not agreed before the day' in d['overtime_request-%d' % ids['d_no']] and 'Accepted' in d['schedule_swap-%d' % ids['d_peer']])
    _, old, _ = mona.req(U + '&apv_older=1')
    O = dict(decisions(old))
    later = text(O.get('leave-%d' % ids['d_later'], ''))
    check('Show older: two months of them; approved by her, rejected later by Nour', 'Show older' in page and 'Rejected later' in later and 'leave-%d' % ids['d_old'] not in O and 'Show fewer' in old, later)
    check('someone archived is named so', 'Tarek Zaki (archived)' in text(O.get('leave-%d' % ids['d_gone'], '')))
    every = page + old + sara.req(U)[1]
    check('never the employee\'s reason of a decided request, nor another level\'s note', 'SECRET' not in ' '.join(v for _, v in decisions(every)))
    check('an automatic approval is nobody\'s decision', 'leave-%d' % ids['x_auto'] not in every)
    php("$wpdb->delete($p.'ews_leave_requests',['id'=>%d]);" % ids['d_gone'])
    t = text(dict(decisions(mona.req(U + '&apv_older=1')[1])).get('leave-%d' % ids['d_gone'], ''))
    check('a request deleted since says it is no longer there', 'This request is no longer available.' in t and 'Approved' in t, t)

    # ---------------------------------------------------------------- without levels
    st, sp, _ = sara.req(U)
    S = dict(decisions(sp))
    want = {'overtime_request-%d' % ids['s_overtime'], 'early_leave-%d' % ids['s_early'], 'attendance_correction-%d' % ids['s_correction'], 'attendance_correction-%d' % ids['s_hr_stage'], 'leave-%d' % ids['s_leave']}
    check('Sara keeps the page while nothing waits, with what she decided without levels', 'ews_view=approvals' in sara.req('/app/')[1] and set(S) == want and 'Nothing is waiting for you.' in sp and 'You decided 5 in the last 7 days.' in text(sp), list(S))
    check('...not what HR recorded, nor what the system closed', not any('-%d"' % ids[k] in sp for k in ('x_closed', 'x_hr')) and 'leave-%d"' % ids['x_recorded'] not in sp)
    check('...her reason on a correction, a leave cancelled since', 'You signed out at 15:00' in text(S['attendance_correction-%d' % ids['s_correction']]) and 'Cancelled later' in text(S['leave-%d' % ids['s_leave']]))
    check('an employee who decides nothing has no page, and sees nobody\'s decisions', 'wfo-ao' not in karim.req(U)[1] and 'ews_view=approvals' not in karim.req('/app/')[1])

    # ---------------------------------------------------------------- deciding from the page
    c = named(page, 'Salma Nabil')
    b = form(c)
    _, _, h = mona.req('/wp-admin/admin-post.php', dict(b, decision='approve'))
    after = mona.req(h.get('Location', U).replace('http://127.0.0.1:8080', ''))[1]
    check('Approve posts the same form and comes back here; it is on top of the last decisions', 'ews_view=approvals' in h.get('Location', '') and not named(after, 'Salma Nabil') and decisions(after)[0][0] == 'overtime_request-%d' % ids['overtime'], (h.get('Location'), [k for k, _ in decisions(after)]))
    b = form(named(page, 'Dina Sami'))
    mona.req('/wp-admin/admin-post.php', dict(b, decision='reject', note=''))
    check('a correction rejected with no reason stays', bool(named(mona.req(U)[1], 'Dina Sami')))
    mona.req('/wp-admin/admin-post.php', dict(b, decision='reject', note='You were not in that day'))
    after = mona.req(U)[1]
    check('...with one it goes, with her note', not named(after, 'Dina Sami') and 'You were not in that day' in text(dict(decisions(after)).get('attendance_correction-%d' % ids['correction'], '')), [k for k, _ in decisions(after)])
    b = form(named(after, 'Youssef Hany'))
    mona.req('/wp-admin/admin-post.php', dict(b, decision='accept'))
    t = text(dict(decisions(mona.req(U)[1])).get('schedule_swap-%d' % ids['swap'], ''))
    check('a swap accepted here', 'Accepted' in t, t)

    # ---------------------------------------------------------------- the other ways a decision is stored (review)
    ids = seed(AO_EMPTY=1, AO_MORE=1)
    pg = mona.req(U + '&apv_older=1')[1]
    M = decisions(pg); mk = [k for k, _ in M]; md = {k: text(v) for k, v in M}
    rounds = [text(v) for k, v in M if k == 'leave_cancellation-%d' % ids['m_rounds']]
    check('two rounds of a cancellation without levels are two decisions; the first is not "Rejected later" because of the second', len(rounds) == 2 and 'Rejected' in rounds[0] and 'Approved' in rounds[1] and 'later' not in rounds[1] and 'Withdrawn' not in rounds[1], rounds)
    check('a cancellation with no round kept; never the one HR recorded', 'leave_cancellation-%d' % ids['m_cancel'] in mk and 'leave_cancellation-%d' % ids['m_round_hr'] not in mk, mk)
    check('a schedule change with its note, an advance with its amount, a letter HR cancelled since', 'The week is planned' in md.get('schedule_change-%d' % ids['m_schedule'], '') and '4,500' in md.get('salary_advance-%d' % ids['m_advance'], '')
          and 'Gym letter' in md.get('hr_letter-%d' % ids['m_letter'], '') and 'Cancelled later' in md.get('hr_letter-%d' % ids['m_letter'], '') and 'salary' not in md.get('hr_letter-%d' % ids['m_letter'], '').lower(), [md.get(k) for k in mk if k.split('-')[0] in ('schedule_change', 'salary_advance', 'hr_letter')])
    t = md.get('leave-%d' % ids['m_withdrawn'], '')
    check('withdrawn while the next level had it: says the employee withdrew it', 'Withdrawn by the employee' in t.split('Decided')[0] and 'Cancelled later' not in t, t)
    check('decided without levels after its approval request was closed', 'overtime_request-%d' % ids['m_freed'] in mk)
    check('closed by the system: in Arabic, or marked so on its level, is not her rejection', not {'attendance_correction-%d' % ids[k] for k in ('m_closed_ar', 'm_closed_mark')} & set(mk))
    check('a face reset with no level, and one at a level once, with its path', mk.count('face_reset_request-%d' % ids['m_face']) == 1 and mk.count('face_reset_request-%d' % ids['m_face_level']) == 1 and 'Mona Adel approved' in md['face_reset_request-%d' % ids['m_face_level']], md.get('face_reset_request-%d' % ids['m_face_level']))
    check('never a reason of these either', 'SECRET' not in ' '.join(v for _, v in M))
    check('both stages of one correction, and a face reset at a level, count once each', 'You decided 2 in the last 7 days.' in text(pg), re.findall(r'You decided \d+[^<]*', pg))
    check('the closed notes are the texts shipped', php("$n=WorkforceOne\\Approvals\\LastDecisions::CLOSED_NOTES;$mo=new MO();$mo->import_from_file(EWS_PLUGIN_DIR_T.'/languages/workforce-one-ar.mo');echo (int)($mo->translate($n[0])===$n[1]&&strpos(file_get_contents(EWS_PLUGIN_DIR_T.'/includes/trait-corrections.php'),$n[0])!==false);".replace('EWS_PLUGIN_DIR_T', "(WP_PLUGIN_DIR.'/workforce-one')")).splitlines()[-1] == '1')
    # a swap accepted where swaps have no level (the real handler)
    seed(AO_NONE=1); php("$wpdb->update($p.'ews_approval_workflows',['active'=>0],['workflow_key'=>'shift_swap']);")
    pg = mona.req(U)[1]; b = form(named(pg, 'Youssef Hany'))
    mona.req('/wp-admin/admin-post.php', dict(b, decision='accept'))
    st = php("echo $wpdb->get_var(\"SELECT status FROM {$p}ews_schedule_swaps ORDER BY id DESC LIMIT 1\");").splitlines()[-1]
    D = decisions(mona.req(U)[1])
    check('a swap accepted with no level after it is there', st == 'Accepted' and len(D) == 1 and 'Accepted' in text(D[0][1]), (st, [text(v) for _, v in D]))
    # one who decides without levels, and nothing for two months: the answer is kept, so the menu does not read the tables each time
    q = """$u=get_user_by('login','aosara');wp_set_current_user($u->ID);$r=[];for($i=0;$i<2;$i++){$o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'approvals_decided_lately');$m->setAccessible(true);$a=$wpdb->num_queries;$v=$m->invoke($o,$u->ID);$r[]=[(int)$v,$wpdb->num_queries-$a];}echo wp_json_encode($r);"""
    r = json.loads(php(q).splitlines()[-1])
    check('...and "no" is asked once, not on every page', r[0][0] == 0 and r[1][0] == 0 and r[1][1] <= 2 < r[0][1], r)

    # ---------------------------------------------------------------- few, many, none
    ids = seed(AO_NONE=1)
    pg = mona.req(U)[1]
    check('no decision yet: no empty list', not decisions(pg) and 'Your last decisions' not in pg and len(cards(pg)) == 7)
    ids = seed(AO_EMPTY=1)
    pg = mona.req(U)[1]
    check('nothing at all: says so', 'Nothing is waiting for you.' in pg and not cards(pg))
    cnt = """$u=get_user_by('login','aomona');wp_set_current_user($u->ID);$o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'last_decisions');$m->setAccessible(true);$m->invoke($o,%s,1);$a=$wpdb->num_queries;$r=$m->invoke($o,%s,1);echo $wpdb->num_queries-$a,'|',count($r['rows']);"""
    ids = seed(AO_EMPTY=1, AO_MANY=5)
    few = php(cnt % ('true', 'true')).splitlines()[-1].split('|')
    ids = seed(AO_EMPTY=1, AO_MANY=45)
    many = php(cnt % ('true', 'true')).splitlines()[-1].split('|')
    check('20 decisions ask for no more queries than 5', few[1] == '5' and many[1] == '20' and int(many[0]) <= int(few[0]), (few, many))
    seen = []
    for n in (1, 2, 3): seen += [k for k, _ in decisions(mona.req(U + '&apv_older=1&apv_page=%d' % n)[1])]
    p3 = mona.req(U + '&apv_older=1&apv_page=3')[1]
    check('45 decisions over three pages, each once', len(seen) == 45 and len(set(seen)) == 45 and '>Newer</a>' in p3 and '>Older</a>' not in p3, len(seen))

    # ---------------------------------------------------------------- My approvals off
    opt('my_approvals', 0)
    check('My approvals off: no page, and Features says why', 'wfo-ao' not in mona.req(U)[1] and 'this has no effect until it is on' in re.search(r'id="ews-approvals-overdue-first".*?(?=<div class="wfo-feature-section")', adm.req('/wp-admin/admin.php?page=ews31-features')[1], re.S).group(0))
finally:
    for k in ('AO_EMPTY', 'AO_NONE', 'AO_MANY', 'AO_MORE'): os.environ.pop(k, None)
    php("""$x=unserialize(file_get_contents(getenv('S').'/ao_saved.ser'));$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%' AND option_name NOT LIKE '%transient%'");foreach($x['o'] as $r)$wpdb->insert($wpdb->options,$r);
        foreach(['w'=>'ews_approval_workflows','s'=>'ews_approval_workflow_steps','t'=>'ews_leave_types'] as $k=>$t){$wpdb->query("DELETE FROM {$p}$t");foreach($x[$k] as $r)$wpdb->insert($p.$t,$r);}
        foreach(['ews_leave_requests','ews_leave_balances','ews_overtime_requests','ews_early_leave_requests','ews_attendance_corrections','ews_schedule_swaps','ews_salary_advances','ews_hr_letters','ews_approval_requests','ews_approval_steps','ews_approval_substitutes','ews_schedule_change_requests','ews_schedule_change_days','ews_leave_changes','ews_employee_relationships'] as $t)if($wpdb->get_var("SHOW TABLES LIKE '{$p}$t'"))$wpdb->query("DELETE FROM {$p}$t");
        foreach(['b'=>'ews_leave_balances','r'=>'ews_employee_relationships'] as $k=>$t)foreach($x[$k] as $r)$wpdb->insert($p.$t,$r);
        $wpdb->query("DELETE FROM {$p}ews_schedule WHERE employee_id IN (SELECT id FROM {$p}ews_employees WHERE domain_name LIKE 'ao%')");$wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'ao%'");
        require_once ABSPATH.'wp-admin/includes/user.php';foreach($wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login REGEXP '^ao(mona|sami|nour|sara|karim|salma|youssef|omar|dina|hana|mostafa|laila|gone)$'") as $u)wp_delete_user((int)$u);wp_cache_flush();""")

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
