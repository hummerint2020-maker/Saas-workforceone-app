"""My requests, waiting first (3.31.202, docs/tasks/requests-waiting-first.md): off by default (the page as before); on, only while My
approvals is on: every waiting request on top however old, with whom, since when, which step, and Late; a letter ready for 14 days;
the last two months by activity; Show older and the Leave filter page through everything once; Withdraw and Change the leave from
the page's own forms; the same number of queries for few and for many requests.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_requests_waiting.py <state-dir>
Needs tests/e2e_setup.php users at http://127.0.0.1:8080. Wipes emp1's requests; never run against a real site.
"""
import html, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, php, results, wp, HERE  # noqa: E402

wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
php("""file_put_contents(getenv('S').'/rw_saved.ser',serialize(['o'=>$wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%' AND option_name NOT LIKE '%transient%'",ARRAY_A),
    'w'=>$wpdb->get_results("SELECT id,approval_mode,active FROM {$p}ews_approval_workflows",ARRAY_A),
    't'=>$wpdb->get_results("SELECT * FROM {$p}ews_leave_types",ARRAY_A),'b'=>$wpdb->get_results("SELECT * FROM {$p}ews_leave_balances",ARRAY_A)]));""")
opt = lambda k, v: php("update_option('ews_feature_%s',%d,false);" % (k, v))
text = lambda s: re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', s))).strip()
U = '/app/?ews_view=requests'


def arts(page):
    return dict(re.findall(r'<article class="[^"]*" data-req="([^"]+)">(.*?)</article>', page, re.S))


def parts(page):
    """The keys on top, ready, and in History, in order."""
    main = page[page.index('wfo-rw-main'):]
    top, _, hist = main.partition('id="wfo-rw-history"')
    a, _, ready = top.partition('wfo-rw-ready')
    keys = lambda s: re.findall(r'data-req="([^"]+)"', s)
    ready_keys = re.findall(r'wfo-rw-ready[^>]*data-req="([^"]+)"', top)
    return [k for k in keys(top) if k not in ready_keys], ready_keys, keys(hist)


try:
    ids = json.loads(wp('eval-file', os.path.join(HERE, 'requests_waiting_seed.php')).splitlines()[-1])
    check('the seed wrote everything', ids['error'] == '', ids)
    for k in ('my_approvals', 'my_requests_leave', 'overtime', 'corrections', 'my_requests_cx_balance'): opt(k, 1)
    opt('requests_waiting_first', 0)
    emp, adm = Session('emp1', 'emp1pass'), Session('admin', 'admin')
    K = {k: {'overtime': 'overtime', 'early': 'early', 'swap': 'swap', 'correction': 'correction', 'advance': 'advance'}.get(k, 'letter' if k in ('ready', 'ready_old', 'collect') else 'leave') + '-%d' % v for k, v in ids.items() if k not in ('eid', 'error')}

    # ---------------------------------------------------------------- the switch
    _, off, _ = emp.req(U)
    check('off by default: the page as before, no new stylesheet or script', 'wfo-rw' not in off and 'requests-waiting' not in off and 'wfo-apv-list' in off)
    _, f, _ = adm.req('/wp-admin/admin.php?page=ews31-features')
    nonce = re.search(r'value="ews31_features_save".*?name="_wpnonce" value="([^"]+)"|name="_wpnonce" value="([^"]+)".*?value="ews31_features_save"', f, re.S)
    nonce = nonce.group(1) or nonce.group(2)
    save = lambda **d: adm.req('/wp-admin/admin-post.php', {'action': 'ews31_features_save', '_wpnonce': nonce, **d})
    state = lambda: php("echo (int)get_option('ews_feature_requests_waiting_first'),'|',(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_audit_log WHERE action='requests_waiting_first_feature_update'\");").split('|')
    n0 = int(state()[1])
    save(requests_waiting_first_present=1, requests_waiting_first_enabled=1)
    check('saved from Features, with one line in the Audit Log', state() == ['1', str(n0 + 1)], state())
    save()
    save(requests_waiting_first_present=1, requests_waiting_first_enabled=1)
    check('...a save without the card, or with nothing changed, writes nothing', state() == ['1', str(n0 + 1)], state())

    for k in ('my_approvals', 'my_requests_leave', 'overtime', 'corrections', 'my_requests_cx_balance', 'advances', 'hr_letters'): opt(k, 1)   # a bare save of the old form switches off what it does not send

    # ---------------------------------------------------------------- waiting, ready, history
    st, page, _ = emp.req(U)
    w, r, h = parts(page)
    a = {k: text(v) for k, v in arts(page).items()}
    check('on: the new page and its stylesheet', st == 200 and 'wfo-rw-main' in page and 'app-requests-waiting' in page and 'wfo-apv-list' not in page)
    check('every waiting request is on top, one asked 150 days ago too', set(w) == {K[k] for k in ('leave', 'old', 'cancel', 'overtime', 'early', 'swap', 'correction')}, w)
    t = a[K['leave']]
    check('a leave at its second level: with whom, since when, step 2 of 2', 'With Nour Hany · since yesterday Step 2 of 2' in t and 'Late' not in t.split('Who decides')[0], t)
    check('...opened: the whole path, when it was sent, Withdraw', 'Mona Adel approved' in t and 'Sent ' in t and 'Yes, withdraw it' in t and 'Keep it' in t)
    check('one level: Last step, since today', 'With Mona Adel · since today Last step' in a[K['overtime']], a[K['overtime']])
    check('an old one is Late, by the same rule as My approvals', 'With Mona Adel · for 150 days Late Last step' in a[K['old']], a[K['old']])
    check('early leave has no levels: waiting for an answer, no step, nobody named', 'Waiting for an answer · for 3 days' in a[K['early']] and 'step ' not in a[K['early']].lower(), a[K['early']])
    check('a swap waits for the colleague; every level after them is counted', 'With Karim Adel · for 2 days Step 1 of 3' in a[K['swap']], a[K['swap']])
    check('a correction the managers approved is with HR', 'With HR · for 4 days Step 2 of 2' in a[K['correction']], a[K['correction']])
    t = a[K['cancel']]
    check('a cancellation says so, and the leave\'s date is not given as its own', 'Cancellation waiting' in t and 'Waiting for an answer' in t and 'for 30 days' not in t and 'Leave sent' in t and 'Withdraw the c' in t, t)
    check('ready: a letter issued 13 days ago and one to collect, with where', r == [K['collect'], K['ready']] and 'Second floor' in a[K['collect']] and 'Download' not in a[K['collect']] and 'Download' in a[K['ready']], (r, a[K['collect']]))
    check('...after 14 days it is in History, still to download', K['ready_old'] in h and 'Download the letter' in a[K['ready_old']])
    check('History: what was decided in the last two months, one asked 120 days ago too; an older one is behind Show older', set(h) == {K[k] for k in ('ready_old', 'change', 'late_decided', 'advance')} and 'req_older=1' in page, h)
    check('a rejection\'s reason shows on the row, escaped', 'Too many people off &lt;b&gt;that&lt;/b&gt; day' in arts(page)[K['late_decided']].split('</summary>')[0])
    sums = re.findall(r'<summary[^>]*>(.*?)</summary>', page[page.index('wfo-rw-main'):], re.S)
    check('no link, button or field inside a summary', sums and not any(re.search(r'<(a|button|input|select|form)\b', s) for s in sums))
    check('the balances: the leave types and the corrections left', len(re.findall(r'<li class="wfo-rw-bal', page)) >= 3 and 'Corrections' in text(page))
    check('New request opens the same sheet', 'data-wfo-sheet="wfo-new-sheet"' in page and 'id="wfo-new-sheet"' in page)

    # ---------------------------------------------------------------- filters and Show older
    p2 = emp.req(U + '&req_state=approved')[1]
    w2, r2, h2 = parts(p2)
    check('a state filters History only; the top stays', w2 == w and r2 == r and set(h2) == {K['ready_old'], K['change'], K['advance']}, h2)
    p3 = emp.req(U + '&req_state=waiting')[1]
    check('req_state=waiting (a link elsewhere in the app): the waiting ones only', parts(p3)[0] == w and not parts(p3)[1] and 'wfo-rw-history' not in p3 and 'All requests' in p3)
    php("""$sql=[];for($i=0;$i<95;$i++)$wpdb->insert($p.'ews_overtime_requests',['employee_id'=>%d,'overtime_date'=>'2024-01-01','start_time'=>'17:00:00','end_time'=>'18:00:00','requested_minutes'=>60,'status'=>'Approved','requested_by'=>1,
        'requested_at'=>gmdate('Y-m-d H:i:s',strtotime('2024-06-01')+intdiv($i,3)*3600),'reviewed_at'=>'2024-07-01 08:00:00']);""" % ids['eid'])
    seen, n, more = [], 1, True
    tops = []
    while more and n < 9:
        pg = emp.req(U + '&req_older=1&req_page=%d' % n)[1]
        pw, pr, ph = parts(pg)
        tops.append(len(pw)); seen += ph + (pw + pr if n == 1 else [])
        more = '>Older</a>' in pg
        n += 1
    want = 95 + len(K)
    check('Show older: every request once over its pages; the waiting ones on top of the first only', len(set(seen)) == want and tops[0] == 7 and not any(tops[1:]), (len(seen), len(set(seen)), want, tops))
    check('...and none twice', len(seen) == len(set(seen)), [k for k in set(seen) if seen.count(k) > 1])
    check('...the past leave is there', K['past'] in seen)
    leave = emp.req(U + '&req_kind=leave')[1]
    lw, lr, lh = parts(leave)
    check('the Leave filter: all leave and early leave, no two months\' limit; the top stays whole', set(lh) == {K['change'], K['late_decided'], K['past']} and set(lw) == set(w) and lr == r, (lw, lh))
    empty = emp.req(U + '&req_state=expired')[1]
    check('a filter with nothing says so', 'Nothing to show here.' in empty and 'req_older=1' in empty)

    # ---------------------------------------------------------------- queries
    cnt = """$u=get_user_by('login','emp1');wp_set_current_user($u->ID);$o=new EWS_Manager_V31_1();$m=new ReflectionMethod($o,'requests_waiting_items');$m->setAccessible(true);$m->invoke($o,%d,'',false,1);$a=$wpdb->num_queries;$m->invoke($o,%d,'',false,1);echo $wpdb->num_queries-$a;""" % (ids['eid'], ids['eid'])
    few = int(php(cnt).splitlines()[-1])
    php("""for($i=0;$i<25;$i++)$wpdb->insert($p.'ews_overtime_requests',['employee_id'=>%d,'overtime_date'=>current_time('Y-m-d'),'start_time'=>'17:00:00','end_time'=>'18:00:00','requested_minutes'=>60,'status'=>'Pending','requested_by'=>1,'requested_at'=>current_time('mysql')]);""" % ids['eid'])
    many = int(php(cnt).splitlines()[-1])
    check('25 more requests ask for no more queries', many <= few, (few, many))
    php("$wpdb->query(\"DELETE FROM {$p}ews_overtime_requests WHERE id>%d\");" % ids['overtime'])

    # ---------------------------------------------------------------- the forms
    def form(pg, key, action):
        m = re.search(r'<form[^>]*>((?:(?!</form>).)*name="action" value="%s".*?)</form>' % action, arts(pg)[key], re.S)
        return {k: html.unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*name="([^"]+)" value="([^"]*)"', m.group(1))} if m else {}

    page = emp.req(U)[1]
    d = form(page, K['leave'], 'ews_request_withdraw')
    _, _, hd = emp.req('/wp-admin/admin-post.php', d)
    after = emp.req(U + '&req_done=leave')[1]
    w4, _, h4 = parts(after)
    check('Withdraw: the message, and the request goes to History as Withdrawn', 'req_done=leave' in hd.get('Location', '') and 'Withdrawn. Nobody needs' in after and K['leave'] not in w4 and 'Withdrawn' in text(arts(after)[K['leave']].split('</summary>')[0]), hd.get('Location'))
    d = form(page, K['overtime'], 'ews_request_withdraw'); d['_wpnonce'] = 'bad'
    emp.req('/wp-admin/admin-post.php', d)
    check('...a wrong nonce changes nothing', K['overtime'] in parts(emp.req(U)[1])[0])
    d = form(page, K['change'], 'ews_leave_cancel'); d['lr_mode'] = 'all'
    emp.req('/wp-admin/admin-post.php', d)
    st = php("echo $wpdb->get_var(\"SELECT CONCAT(status,'/',cancellation_status) FROM {$p}ews_leave_requests WHERE id=%d\");" % ids['change'])
    check('Change the leave from the page is recorded', bool(d.get('_wpnonce')) and st in ('Approved/Pending', 'Cancelled/Approved'), st)

    # ---------------------------------------------------------------- review 3.31.202
    php("""$old=gmdate('Y-m-d H:i:s',strtotime(current_time('mysql').' -100 days'));$now=current_time('mysql');$e=%d;
        $wpdb->insert($p.'ews_attendance_corrections',['employee_id'=>$e,'work_date'=>substr($old,0,10),'type'=>'out','sign_out_at'=>$old,'reason'=>'x','status'=>'cancelled','requested_by'=>1,'requested_at'=>$old,'decided_at'=>$now]);
        $wpdb->insert($p.'ews_salary_advances',['employee_id'=>$e,'amount'=>777,'instalments'=>1,'reason'=>'x','status'=>'Cancelled','requested_at'=>$old,'decided_at'=>$now]);
        $wpdb->insert($p.'ews_leave_requests',['employee_id'=>$e,'leave_type_id'=>(int)$wpdb->get_var("SELECT id FROM {$p}ews_leave_types WHERE name='Annual Leave'"),'start_date'=>gmdate('Y-m-d',strtotime($now.' +30 days')),'end_date'=>gmdate('Y-m-d',strtotime($now.' +31 days')),'requested_days'=>2,'status'=>'Approved','requested_at'=>$old,'reviewed_at'=>$old,'reason'=>'soon']);
        update_option('ews_approval_overdue',['early_leave'=>1],false);""" % ids['eid'])
    page = emp.req(U)[1]
    hist = text(page[page.index('id="wfo-rw-history"'):])
    check('asked 100 days ago and closed today: a correction and an advance are in History', 'Attendance correction' in hist and '777' in hist, hist[:900])
    check('an approved leave still to come is in History whenever it was asked for', hist.count('Change the leave') >= 1 and 'Annual Leave' in hist)
    check('early leave past its limit is Late too, as in My approvals', 'Waiting for an answer · for 3 days Late' in text(arts(page)[K['early']]), text(arts(page)[K['early']]))
    opt('my_requests_leave', 0)
    page = emp.req(U)[1]
    check('Leave in My requests off: a cancellation still says what it is', 'Cancellation waiting' in text(arts(page)[K['cancel']]), text(arts(page)[K['cancel']]))
    check('...no balances of leave, no Leave filter', 'req_kind=leave' not in page and 'Annual Leave' not in text(re.search(r'<ul class="wfo-rw-bals">.*?</ul>', page, re.S).group(0)))
    opt('my_requests_leave', 1)
    check('a ready letter\'s number and path are under Details', 'Details' in text(arts(page)[K['ready']]) and 'Sent ' in text(arts(page)[K['ready']]))

    # ---------------------------------------------------------------- nothing waiting, nobody's requests, My approvals off
    php("foreach(['ews_leave_requests','ews_overtime_requests','ews_early_leave_requests','ews_attendance_corrections','ews_schedule_swaps','ews_hr_letters','ews_salary_advances'] as $t)$wpdb->query(\"DELETE FROM {$p}$t WHERE status IN ('Pending','pending_hr') OR '$t' NOT IN ('ews_leave_requests')\");$wpdb->query(\"UPDATE {$p}ews_leave_requests SET cancellation_status='Not Requested',requested_at='2024-01-01',reviewed_at='2024-01-02',cancelled_at=NULL,status='Approved',end_date='2024-01-05',start_date='2024-01-05'\");$wpdb->query(\"DELETE FROM {$p}ews_approval_requests\");$wpdb->query(\"DELETE FROM {$p}ews_approval_steps\");")
    page = emp.req(U)[1]
    check('nothing waiting and nothing recent: both said, with Show older', 'Nothing is waiting' in page and 'Nothing in the last two months.' in page and 'req_older=1' in page)
    php("$wpdb->query(\"DELETE FROM {$p}ews_leave_requests\");")
    page = emp.req(U)[1]
    check('no requests at all: how it starts', 'You have no requests yet.' in page and 'Nothing is waiting' not in page and 'id="wfo-rw-history"' not in page)
    opt('my_approvals', 0)
    f = adm.req('/wp-admin/admin.php?page=ews31-features')[1]
    check('My approvals off: no effect, and Features says so', 'wfo-rw' not in emp.req(U)[1] and 'so this has no effect until it is on' in f)
    log = php("echo is_file(WP_CONTENT_DIR.'/debug.log')?substr_count(file_get_contents(WP_CONTENT_DIR.'/debug.log'),'requests-waiting'):0;")
    check('no PHP warning from the page', int(log.splitlines()[-1]) == 0, log)
finally:
    php("""$s=unserialize(file_get_contents(getenv('S').'/rw_saved.ser'));$keep=array_column($s['o'],'option_name');
        foreach($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_feature\\\\_%'") as $n)if(!in_array($n,$keep,true))delete_option($n);
        foreach($s['o'] as $o)update_option($o['option_name'],maybe_unserialize($o['option_value']),false);
        foreach($s['w'] as $w)$wpdb->update($p.'ews_approval_workflows',['approval_mode'=>$w['approval_mode'],'active'=>$w['active']],['id'=>$w['id']]);
        foreach(['ews_leave_requests','ews_overtime_requests','ews_early_leave_requests','ews_attendance_corrections','ews_schedule_swaps','ews_hr_letters','ews_salary_advances','ews_advance_instalments','ews_approval_requests','ews_approval_steps','ews_leave_types','ews_leave_balances'] as $t)$wpdb->query("DELETE FROM {$p}$t");
        foreach(['t'=>'ews_leave_types','b'=>'ews_leave_balances'] as $k=>$t)foreach($s[$k] as $r)$wpdb->insert($p.$t,$r);
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'rw%'");
        require_once ABSPATH.'wp-admin/includes/user.php';foreach(['rwmona','rwnour','rwkarim'] as $l)if($u=username_exists($l))wp_delete_user($u);""")
print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
