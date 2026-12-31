"""An archived or inactive employee's account opens nothing of Workforce One (3.31.230, docs/tasks/archived-access.md).

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_archived_access.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080.
Wipes Workforce One test data; never run against a real site.
"""
import json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, check, ids, php, q, results, wp, HERE  # noqa: E402

ADMIN = '/wp-admin/admin.php?page='
PAGES = ['ews31', 'ews31-employees', 'ews31-attendance-insights', 'ews31-audit', 'ews31-features']
ENDED = 'Your access has ended'


def seed():
    wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
    out = php("""
        foreach(['ews_audit_log','ews_employee_relationships'] as $t) $wpdb->query("DELETE FROM {$p}$t");
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name<>'emp1'");
        $out=[];
        foreach(['aamgr'=>'ews_manager','aahr'=>'ews_administrator','aafin'=>'subscriber','aaboss'=>'administrator','aafree'=>'ews_manager'] as $login=>$role){
            $u=username_exists($login)?:wp_create_user($login,$login.'pass',$login.'@example.com');
            (new WP_User($u))->remove_cap('ews_access_ended'); (new WP_User($u))->set_role($role); $out[$login]=['user'=>(int)$u,'emp'=>0];
            if($login==='aafree')continue;   // a manager with no employee record
            $wpdb->insert($p.'ews_employees',['name'=>'Person '.$login,'domain_name'=>$login,'email'=>$login.'@example.com','wp_user_id'=>$u,'active'=>1,'attendance_enabled'=>1]);
            $out[$login]['emp']=(int)$wpdb->insert_id;
        }
        update_option('ews_feature_advances',1); update_option('ews_approval_settings',['hr_user'=>0,'finance_user'=>$out['aafin']['user']]);
        echo wp_json_encode($out);
    """)
    return json.loads(out.splitlines()[-1])


P = seed()
adm = Session('admin', 'admin')


def nonce(form_id_or_action, employee):
    st, page, _ = adm.req(ADMIN + 'ews31-employees')
    for form in re.findall(r'<form.*?</form>', page, re.S):
        if 'value="%s"' % form_id_or_action in form and 'name="id" value="%d"' % employee in form:
            m = re.search(r'name="_wpnonce" value="([^"]+)"', form)
            if m:
                return m.group(1)
    return 'none'


def row(login):
    return q("SELECT * FROM {p}ews_employees WHERE id=%d" % P[login]['emp'])[0]


def archive(login):
    return adm.post('ews31_employee_archive', _wpnonce=nonce('ews31_employee_archive', P[login]['emp']), id=P[login]['emp'])[1]


def save(login, **over):
    e = row(login)
    data = {'_wpnonce': nonce('ews31_employee_update', int(e['id'])), 'id': e['id'], 'name': e['name'], 'domain_name': e['domain_name'], 'email': e['email'],
            'wp_user_id': e['wp_user_id'] or 0, 'default_shift_id': e['default_shift_id'] or 0, 'department_id': e['department_id'] or 0, 'supervisor_employee_id': 0,
            'attendance_enabled': 1, 'active': e['active']}
    data.update(over)
    return adm.post('ews31_employee_update', **data)[1]


def codes(sess):
    return [sess.req(ADMIN + x)[0] for x in PAGES]


def last_access(login):
    r = q("SELECT action,details FROM {p}ews_audit_log WHERE action LIKE 'employee_access%%' AND entity='employee' AND entity_id=%d ORDER BY id DESC LIMIT 1" % P[login]['emp'])
    return (r[0]['action'], r[0]['details'].replace('#%d' % P[login]['user'], '#U')) if r else ()


def roles(login):
    return json.loads(php("echo wp_json_encode(array_values((new WP_User(%d))->roles));" % P[login]['user']).splitlines()[-1])


# ---- Archive: an EWS Manager already signed in
mgr = Session('aamgr', 'aamgrpass')
check('while active, the manager opens the pages of their role', codes(mgr) == [200] * len(PAGES), codes(mgr))
st, page, _ = mgr.req(ADMIN + 'ews31-employees')
theirs = re.search(r'name="action" value="ews31_employee_save".*?name="_wpnonce" value="([^"]+)"', page, re.S)
check('archived on the Employees page', archive('aamgr').get('employee_notice') == 'archived' and row('aamgr')['active'] == '0')
check('...the same session is refused on its next page', codes(mgr) == [403] * len(PAGES), codes(mgr))
st, page, _ = mgr.req('/wp-admin/')
check('...the Workforce One menu is gone', st in (200, 302) and 'page=ews31' not in page, st)
n = len(q('SELECT id FROM {p}ews_employees'))
st = mgr.req('/wp-admin/admin-post.php', {'action': 'ews31_employee_save', '_wpnonce': theirs.group(1) if theirs else 'x', 'name': 'Made After', 'domain_name': 'after',
                                          'email': 'after@example.com', 'attendance_enabled': 1})[0]
check('...a form opened before cannot be sent', bool(theirs) and st == 403 and len(q('SELECT id FROM {p}ews_employees')) == n, st)
st, page, _ = mgr.req('/app/?ews_view=employees')
check('...the app says that their access has ended, and only that', st == 200 and ENDED in page and 'Log out' in page and 'Emp One' not in page and 'ews_view=' not in page, st)
again = Session('aamgr', 'aamgrpass')
check('signed in again: the same', codes(again) == [403] * len(PAGES) and ENDED in again.req('/app/')[1], codes(again))
check('the Audit Log says which role ended', last_access('aamgr') == ('employee_access_ended', 'WordPress user #U / access ended: EWS Manager'), last_access('aamgr'))
check('...and the role is still on the user', roles('aamgr') == ['ews_manager'], roles('aamgr'))

# ---- What is sent to everyone with a permission is not sent to them, and nothing else is: not to them by name, not by a push already queued
TOLD = """$m=new EWS_Manager_V31_1();$f=function($n,...$a)use($m){$r=new ReflectionMethod($m,$n);$r->setAccessible(true);return $r->invokeArgs($m,$a);};
    $wpdb->query("DELETE FROM {$p}ews_notifications");"""
left, free = P['aamgr']['user'], P['aafree']['user']
who = json.loads(php(TOLD + """
    foreach(get_users(['capability'=>'ews_manage_time','fields'=>['ID']]) as $u)$f('notify',(int)$u->ID,'system','To all','x');
    $ids=array_map('intval',$wpdb->get_col("SELECT user_id FROM {$p}ews_notifications"));
    $hr=$f('permission_holders','ews_manage_time');$one=$f('notify',%d,'system','By name','x');
    $f('ensure_push_schema');$t=$f('push_table');$wpdb->query("DELETE FROM $t WHERE user_id IN (%d,%d)");
    foreach([%d,%d] as $u)$wpdb->insert($t,['user_id'=>$u,'endpoint'=>'https://push.invalid/'.$u,'endpoint_hash'=>md5('x'.$u),'p256dh'=>'x','auth'=>'x','created_at'=>'2026-01-01 00:00:00','updated_at'=>'2026-01-01 00:00:00']);
    $asked=[];add_filter('query',function($s)use(&$asked,$t){if(strpos($s,"SELECT * FROM $t")===0)$asked[]=$s;return $s;});
    $f('push_deliver',[['user_id'=>%d,'title'=>'x','message'=>'x','category'=>'system'],['user_id'=>%d,'title'=>'x','message'=>'x','category'=>'system']]);
    $wpdb->query("DELETE FROM $t WHERE user_id IN (%d,%d)");
    echo wp_json_encode(['ids'=>$ids,'hr'=>$hr,'one'=>$one,'asked'=>$asked]);
""" % ((left, left, free) * 1 + (left, free) * 3)).splitlines()[-1])
check('a notice to everyone with a permission does not go to them, and goes to the others', left not in who['ids'] + who['hr'] and free in who['ids'] and free in who['hr'], who)
check('...nor one to them by name', who['one'] == 0, who['one'])
check('...nor a push queued before they were archived', len(who['asked']) == 1 and str(left) not in re.findall(r'\d+', who['asked'][0]) and str(free) in re.findall(r'\d+', who['asked'][0]), who['asked'])

# ---- Active again
save('aamgr', active=1)
check('made active again: the same role opens again', codes(mgr) == [200] * len(PAGES) and ENDED not in mgr.req('/app/')[1], codes(mgr))
check('...and the Audit Log says so', last_access('aamgr') == ('employee_access_restored', 'WordPress user #U / access back: EWS Manager'), last_access('aamgr'))

# ---- Inactive on the employee's form
save('aamgr', active=0, last_working_day='2026-10-20')
check('made Inactive with Save: refused as well', codes(mgr) == [403] * len(PAGES), codes(mgr))
check('...with the role in the Audit Log', last_access('aamgr') == ('employee_access_ended', 'WordPress user #U / access ended: EWS Manager'), last_access('aamgr'))

# ---- Unlinking an inactive employee's user does not open the door again (WordPress itself refuses the pages then: 403, or 404 since 7.2)
save('aamgr', wp_user_id=0)
check('their user is unlinked: still closed, in wp-admin and in the app', row('aamgr')['wp_user_id'] in (None, '0') and codes(mgr) == [403] * len(PAGES) and ENDED in mgr.req('/app/')[1], codes(mgr))
save('aamgr', active=1)
check('...also when the employee without a user is made active', codes(mgr) == [403] * len(PAGES), codes(mgr))
save('aamgr', wp_user_id=P['aamgr']['user'])
check('...and open, with the same role, when an active employee has the user again', codes(mgr) == [200] * len(PAGES) and roles('aamgr') == ['ews_manager'], (codes(mgr), roles('aamgr')))
save('aamgr', active=0, wp_user_id=0)
check('made Inactive and unlinked in one save: closed', codes(mgr) == [403] * len(PAGES), codes(mgr))
php("$u=new WP_User(%d);$u->set_role('ews_supervisor');" % P['aamgr']['user'])
r = q("SELECT details FROM {p}ews_audit_log WHERE action='employee_access_given' AND entity_id=%d" % P['aamgr']['user'])
check('a role given again in WordPress opens it, and is in the Audit Log', mgr.req(ADMIN + 'ews31')[0] == 200 and [x['details'] for x in r] == ['WordPress user #%d / access given again with the role EWS Supervisor' % P['aamgr']['user']], r)

# ---- The database refuses the mark: nobody is archived with an account still open
hr = Session('aahr', 'aahrpass')
check('an EWS Administrator opens the pages', codes(hr) == [200] * len(PAGES), codes(hr))


def refuse_mark(on):
    php("$wpdb->query('DROP TRIGGER IF EXISTS aa_refuse');" + ("$wpdb->query(\"CREATE TRIGGER aa_refuse BEFORE UPDATE ON {$wpdb->usermeta} FOR EACH ROW BEGIN IF NEW.meta_value LIKE '%ews_access_ended%' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='refused'; END IF; END\");echo $wpdb->last_error;" if on else ''))


def marked(login):
    return php("echo empty((new WP_User(%d))->caps['ews_access_ended'])?'no':'yes';" % P[login]['user']).splitlines()[-1]


refuse_mark(True)
r1, a1 = archive('aahr'), row('aahr')['active']
r2, a2 = save('aahr', active=0, last_working_day='2026-10-20'), row('aahr')['active']
check('the mark cannot be written: not archived, not made inactive, and HR is told', (r1.get('employee_error'), a1, r2.get('employee_error'), a2, marked('aahr')) == ('save', '1', 'save', '1', 'no'), (r1, a1, r2, a2))
check('...and nothing in the Audit Log says that their access ended', last_access('aahr') == (), last_access('aahr'))
# Archived before the update, and the mark is refused on every page: closed all the same, and tried again.
php("$wpdb->update($p.'ews_employees',['active'=>0],['id'=>%d]); delete_option('ews_access_marked');" % P['aahr']['emp'])
check('archived before the update and the mark refused: every page is closed all the same', codes(hr) == [403] * len(PAGES) and marked('aahr') == 'no' and php("echo (string)get_option('ews_access_marked');") == '', codes(hr))
php("delete_transient('ews_access_retry');")
other = json.loads(php("$m=new EWS_Manager_V31_1();wp_set_current_user(%d);add_filter('query',function($q){return strpos($q,'GET_LOCK')!==false?'SELECT 0':$q;});$m->access_marks_once();echo wp_json_encode([current_user_can('ews_manage_settings')||current_user_can('ews_manage_employees'),get_transient('ews_access_retry')]);" % P['aahr']['user']).splitlines()[-1])
check('...also while another request is doing the marking', other[0] is False, other)
told = json.loads(php("$m=new EWS_Manager_V31_1();$f=new ReflectionMethod($m,'still_here');$f->setAccessible(true);echo wp_json_encode($f->invoke($m,[1,%d,%d]));" % (P['aahr']['user'], P['aafree']['user'])).splitlines()[-1])
check('...and they are told of nothing, while the others are', told == [1, P['aafree']['user']], told)
codes(hr)
check('...and it is not tried by every request', php("echo get_transient('ews_access_retry')?1:0;").strip().endswith('1'))
refuse_mark(False)
php("delete_transient('ews_access_retry');")
check('...and marked once the database takes it', codes(hr) == [403] * len(PAGES) and marked('aahr') == 'yes')
php("$wpdb->update($p.'ews_employees',['active'=>1],['id'=>%d]);(new WP_User(%d))->remove_cap('ews_access_ended');" % (P['aahr']['emp'], P['aahr']['user']))
r3 = archive('aahr')
check('...archiving works again, and closes', r3.get('employee_notice') == 'archived' and codes(hr) == [403] * len(PAGES), r3)
save('aahr', active=1)

# ---- Archived before this version: the first page after the update closes them
check('an EWS Administrator opens the pages again', codes(hr) == [200] * len(PAGES), codes(hr))
php("$wpdb->update($p.'ews_employees',['active'=>0],['id'=>%d]); delete_option('ews_access_marked');" % P['aahr']['emp'])
check('archived before the update: refused, on the first page asked after it', codes(hr) == [403] * len(PAGES), codes(hr))
st, _, _ = hr.req(ADMIN + 'ews31-substitutes')
check('...a page that asks for no permission of its own too', st == 403, st)
php("(new WP_User(%d))->remove_cap('ews_access_ended'); do_action('ews_privacy_cleanup');" % P['aahr']['user'])
check('a mark that was lost is back after the daily job', codes(hr) == [403] * len(PAGES), codes(hr))
php("$wpdb->update($p.'ews_employees',['active'=>1],['id'=>%d]);" % P['aahr']['emp'])
check('active again outside the plugin: a mark left behind keeps nobody out', codes(hr) == [200] * len(PAGES), codes(hr))

# ---- Access given by name, not by role: the Finance user, and an approver
fin = Session('aafin', 'aafinpass')
APPROVER = """$o=new ReflectionMethod('EWS_Manager_V31_1','%s');$o->setAccessible(true);$m=new EWS_Manager_V31_1();"""
req = json.loads(php("""
    $e=(int)json_decode(file_get_contents(getenv('S').'/ids.json'))->eid;$out=[];
    $wf=(int)$wpdb->get_var("SELECT id FROM {$p}ews_approval_workflows WHERE workflow_key='leave'")?:(int)$wpdb->get_var("SELECT MIN(id) FROM {$p}ews_approval_workflows");
    $wpdb->insert($p.'ews_approval_requests',['workflow_id'=>$wf,'entity_type'=>'aatest','entity_id'=>1,'requester_employee_id'=>$e,'status'=>'WAITING_LEVEL_1','current_step'=>1]);$r=(int)$wpdb->insert_id;
    $wpdb->insert($p.'ews_approval_steps',['approval_request_id'=>$r,'step_order'=>1,'resolver_type'=>'FINANCE','approver_wp_user_id'=>%d,'status'=>'PENDING']);
    echo wp_json_encode(['id'=>$r,'err'=>$wpdb->last_error]);
""" % P['aafin']['user']).splitlines()[-1])


def may_decide():
    out = php("wp_set_current_user(%d);" % P['aafin']['user'] + APPROVER % 'approval_can_act' + "$a=$o->invoke($m,%d);" % req['id']
              + "$d=new ReflectionMethod($m,'approval_act');$d->setAccessible(true);$r=$a?'yes':$d->invoke($m,%d,'approve');echo wp_json_encode([$a,is_wp_error($r)?$r->get_error_code():$r]);" % req['id'])
    return json.loads(out.splitlines()[-1])


def finance_approver():
    out = php("""$s=new ReflectionMethod('EWS_Manager_V31_1','services');$s->setAccessible(true);$g=$s->invoke(new EWS_Manager_V31_1())->approvals();
        $f=new ReflectionMethod($g,'resolveApprover');$f->setAccessible(true);$r=$f->invoke($g,%d,'FINANCE','',[]);echo wp_json_encode($r?(int)$r->wp_user_id:null);""" % ids()['eid'])
    return json.loads(out.splitlines()[-1])


st, page, _ = fin.req(ADMIN + 'ews31-advances')
check('the Finance user opens Advances, decides what waits for them, and new requests go to them', st == 200 and may_decide() == [True, 'yes'] and finance_approver() == P['aafin']['user'], (st, may_decide(), req))
archive('aafin')
check('...and not once archived', fin.req(ADMIN + 'ews31-advances')[0] == 403 and 'ews31-advances' not in fin.req('/wp-admin/')[1])
check('...they decide nothing any more', may_decide() == [False, 'approval_not_authorized'], may_decide())
check('...and a new request does not wait for them', finance_approver() is None, finance_approver())
told = json.loads(php("""
    $f=new ReflectionMethod('EWS_Manager_V31_1','advance_tell_finance');$f->setAccessible(true);$l=new ReflectionMethod('EWS_Manager_V31_1','hr_letter_hr_users');$l->setAccessible(true);
    $u=username_exists('aapay')?:wp_create_user('aapay','aapaypass','aapay@example.com');$pay=new WP_User($u);$pay->set_role('subscriber');$pay->add_cap('ews_manage_payroll');
    $wpdb->query("DELETE FROM {$p}ews_notifications");$m=new EWS_Manager_V31_1();$f->invoke($m,1,(object)['name'=>'Someone']);
    $old=get_option('ews_approval_settings');update_option('ews_approval_settings',['hr_user'=>%d,'finance_user'=>%d]);$hr=$l->invoke($m);update_option('ews_approval_settings',$old);
    $who=array_map('intval',$wpdb->get_col("SELECT user_id FROM {$p}ews_notifications"));$pay->remove_cap('ews_manage_payroll');
    echo wp_json_encode(['pay'=>(int)$u,'who'=>$who,'hr'=>array_map('intval',$hr)]);
""" % (P['aafin']['user'], P['aafin']['user'])).splitlines()[-1])
check('...whoever may pay is told of an approved advance, and not them; the same for HR letters', told['pay'] in told['who'] and P['aafin']['user'] not in told['who'] + told['hr'], told)
CLOSED = 'Your employee record is no longer active'
sent = [fin.req('/wp-admin/admin-post.php?action=' + a) for a in ('ews_notification_read_all', '%3Cb%3Eews_notification_read_all', '%25aaews_notification_read_all', '%20ews_notification_read_all',
                                                                       '%3C!%22%3Eews_notification_read_all', 'ews%3C%3F%27%3F%3E_notification_read_all')]
check('...nor any action of ours, however its name is written', all(s == 403 and CLOSED in p for s, p, _ in sent), [(s, re.sub('<[^>]+>', ' ', p)[-120:]) for s, p, _ in sent])
save('aafin', wp_user_id=0)
check('...also after they are unlinked', fin.req(ADMIN + 'ews31-advances')[0] == 403 and may_decide() == [False, 'approval_not_authorized'] and finance_approver() is None)
php("$wpdb->delete($p.'ews_approval_requests',['id'=>%d]);$wpdb->delete($p.'ews_approval_steps',['approval_request_id'=>%d]);" % (req['id'], req['id']))

# ---- Many people archived before the update: some at each request, the one who asks first
out = php("""
    $have=[];for($i=1;$i<=250;$i++){$u=username_exists('aaold'.$i);if(!$u){$wpdb->insert($wpdb->users,['user_login'=>'aaold'.$i,'user_email'=>"aaold$i@example.com",'user_pass'=>'x','user_registered'=>'2020-01-01 00:00:00']);$u=(int)$wpdb->insert_id;}
        update_user_meta($u,$p.'capabilities',['ews_manager'=>true]);$have[]=$u;$wpdb->insert($p.'ews_employees',['name'=>'Old '.$i,'domain_name'=>'aaold'.$i,'email'=>"aaold$i@example.com",'wp_user_id'=>$u,'active'=>0,'attendance_enabled'=>1]);}
    delete_option('ews_access_marked');$m=new EWS_Manager_V31_1();$n=function()use($have){return count(get_users(['capability'=>'ews_access_ended','include'=>$have,'fields'=>'ID']));};
    wp_set_current_user(end($have));$m->access_marks_once();$a=[$n(),(string)get_option('ews_access_marked'),current_user_can('ews_view_people')];$m->access_marks_once();$b=[$n(),get_option('ews_access_marked')===EWS_VERSION.' +'];
    $before=$wpdb->num_queries;$m->access_marks_once();$b[]=$wpdb->num_queries-$before;
    wp_set_current_user(0);foreach($have as $u){$wpdb->delete($wpdb->users,['ID'=>$u]);$wpdb->delete($wpdb->usermeta,['user_id'=>$u]);}$wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'aaold%'");
    echo wp_json_encode([$a,$b]);""")
check('250 people archived before: 200 at the first request, the one who asks among them, the rest at the next, then nothing is read', json.loads(out.splitlines()[-1]) == [[200, '', False], [250, True, 0]], out)

# ---- Two people at the same moment: archived while the daily job, or somebody making them active, takes the mark away
RACE = """wp_set_current_user(1);$m=new EWS_Manager_V31_1();$f=function($n,...$a)use($m){$r=new ReflectionMethod($m,$n);$r->setAccessible(true);return $r->invokeArgs($m,$a);};$e=%d;$u=%d;
    $wpdb->update($p.'ews_employees',['active'=>1],['id'=>$e]);$f('access_mark',$u,false);$has=function()use($u){wp_cache_delete($u,'user_meta');return !empty((new WP_User($u))->caps['ews_access_ended']);};""" % (P['aahr']['emp'], P['aahr']['user'])
r = json.loads(php(RACE + """add_filter('query',function($q)use($wpdb,$u,$p){static $n=0;if(strpos($q,"UPDATE `{$p}ews_employees` SET `active`")===0&&!$n++)mysqli_query($wpdb->dbh,"UPDATE {$wpdb->usermeta} SET meta_value='".serialize(['ews_administrator'=>true])."' WHERE user_id=$u AND meta_key='{$p}capabilities'");return $q;});
    $s=$f('services')->employees();$r=$s->archive($e,$s->status($e),'2026-10-20');echo wp_json_encode([$r['error'],$has()]);""").splitlines()[-1])
check('the mark taken away while they are being archived: it is there afterwards', r == [None, True], r)
r = json.loads(php(RACE + """$f('access_mark',$u,true);add_filter('query',function($q)use($wpdb,$e,$p){static $n=0;if(strpos($q,'SELECT MAX(active)')===0&&++$n===2)mysqli_query($wpdb->dbh,"UPDATE {$p}ews_employees SET active=0 WHERE id=$e");return $q;});
    $m->access_marks_sync();echo wp_json_encode($has());""").splitlines()[-1])
check('archived while the daily job takes a mark away: it is put back', r is True, r)
r = json.loads(php(RACE + """$q0=$wpdb->num_queries;delete_option('ews_access_marked');update_option('ews_access_marked',EWS_VERSION,true);wp_load_alloptions();$q0=$wpdb->num_queries;$a=$f('still_here',[1,$u]);$n=$wpdb->num_queries-$q0;
    $f('access_mark',$u,true);$wpdb->update($p.'ews_employees',['active'=>0],['id'=>$e]);$f('services')->people();$b=(new EWS_Manager_V31_1())&&true?$f('still_here',[1,$u]):0;echo wp_json_encode([$a,$n,$b,get_option('ews_access_marked')===EWS_VERSION.' +']);""").splitlines()[-1])
check('while nobody ever left, nothing is read to know whom to tell; from the first one on, it is', r == [[1, P['aahr']['user']], 0, [1], True], r)

# Two HR users at the same moment, the first to archive anybody: this request still remembers that nobody is marked
FLAG = "$wpdb->query(\"UPDATE {$wpdb->options} SET option_value='\".EWS_VERSION.\"%s' WHERE option_name='ews_access_marked'\");"
r = json.loads(php(RACE + "delete_option('ews_access_marked');update_option('ews_access_marked',EWS_VERSION,true);wp_load_alloptions();" + FLAG % ' +'
                   + "$s=$f('services')->employees();$r=$s->archive($e,$s->status($e),'2026-10-20');echo wp_json_encode([$r['error'],$has(),$f('still_here',[1,$u])]);").splitlines()[-1])
check('two people archived by two HR users at the same moment, the first ones ever: both are', r == [None, True, [1]], r)
r = json.loads(php(RACE + "update_option('ews_access_marked','3.31.1',true);add_filter('query',function($q)use($wpdb,$e,$u,$p){static $n=0;if(strpos($q,'ews_access_marked')!==false&&stripos($q,'UPDATE')===0&&!$n++){mysqli_query($wpdb->dbh,\"UPDATE {$p}ews_employees SET active=0 WHERE id=$e\");"
                   "mysqli_query($wpdb->dbh,\"UPDATE {$wpdb->usermeta} SET meta_value='\".serialize(['ews_administrator'=>true,'ews_access_ended'=>true]).\"' WHERE user_id=$u AND meta_key='{$p}capabilities'\");wp_cache_flush();}return $q;});"
                   "$m->access_marks_sync();$f('access_mark',$u,true);echo wp_json_encode([$has(),get_option('ews_access_marked')===EWS_VERSION.' +']);").splitlines()[-1])
check('archived while the daily job was finding nobody: the site knows that somebody is marked', r == [True, True], r)
r = json.loads(php(RACE + "$wpdb->update($p.'ews_employees',['active'=>0],['id'=>$e]);delete_option('ews_access_marked');add_filter('query',function($q){return strpos($q,'HAVING MAX(active)=0')!==false?'SELECT no_such_column FROM (SELECT 1 a) t':$q;});$wpdb->suppress_errors(true);$m->access_marks_sync();echo wp_json_encode((string)get_option('ews_access_marked'));").splitlines()[-1])
check('who left could not be read: not taken for nobody', r == '', r)
r = json.loads(php(RACE + "$wpdb->update($p.'ews_employees',['active'=>0],['id'=>$e]);for($i=0;$i<230;$i++)$wpdb->insert($p.'ews_employees',['name'=>'No user','domain_name'=>'aanouser'.$i,'email'=>'x@example.com','wp_user_id'=>8000000+$i,'active'=>0,'attendance_enabled'=>1]);"
                   "delete_option('ews_access_marked');$wpdb->update($p.'ews_employees',['wp_user_id'=>9000000],['domain_name'=>'aanouser0']);$m->access_marks_once();echo wp_json_encode([$has(),get_option('ews_access_marked')===EWS_VERSION.' +']);$wpdb->query(\"DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'aanouser%'\");").splitlines()[-1])
check('hundreds of leavers whose WordPress user was deleted: done in one request, and the others are marked', r == [True, True], r)
r = json.loads(php(RACE + "update_option('ews_access_marked',EWS_VERSION,true);$wpdb->update($p.'ews_employees',['active'=>0],['id'=>$e]);EWS_Manager_V31_1::activate();$m->access_marks_once();echo wp_json_encode($has());").splitlines()[-1])
check('archived while an older version was put back: closed once the plugin is switched on again', r is True, r)
r = json.loads(php(RACE + "$wpdb->insert($p.'ews_employees',['name'=>'Second record','domain_name'=>'aasecond','email'=>'x@example.com','wp_user_id'=>$u,'active'=>1,'attendance_enabled'=>1]);$id=(int)$wpdb->insert_id;$wpdb->query(\"DELETE FROM {$p}ews_audit_log WHERE action LIKE 'employee_access%'\");"
                   "$s=$f('services')->employees();$s->archive($id,$s->status($id),'2026-10-20');echo wp_json_encode([(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_audit_log WHERE action LIKE 'employee_access%'\"),$f('account_open',$u)]);$wpdb->delete($p.'ews_employees',['id'=>$id]);").splitlines()[-1])
check('one of two records of the same person archived: their access stays, and the Audit Log does not say that it ended', r == [0, True], r)

# ---- A plain employee, whose role has no page in wp-admin: the app
emp1 = Session('emp1', 'emp1pass')
check('an employee opens the app', 'ews_view=' in emp1.req('/app/?ews_view=schedule')[1])
E1 = {'emp': ids()['eid'], 'user': ids()['uid']}
P['emp1'] = E1
archive('emp1')
page = emp1.req('/app/?ews_view=schedule')[1]
check('archived: the app says so, without its menu', ENDED in page and 'ews_view=' not in page)
save('emp1', active=1)
check('active again: the app is back', ENDED not in emp1.req('/app/?ews_view=schedule')[1])

# ---- Who is left alone
boss = Session('aaboss', 'aabosspass')
archive('aaboss')
check('a WordPress administrator archived as an employee keeps their access', codes(boss) == [200] * len(PAGES) and ENDED not in boss.req('/app/')[1], codes(boss))
check('...and the Audit Log says so', last_access('aaboss') == ('employee_access_kept', 'WordPress user #U is a WordPress administrator: access kept'), last_access('aaboss'))
free = Session('aafree', 'aafreepass')
check('a manager with no employee record keeps their access', codes(free) == [200] * len(PAGES) and ENDED not in free.req('/app/')[1], codes(free))
archive('aahr')
out = php("""$u=new WP_User(%d);$u->add_role('editor');echo wp_json_encode([user_can($u,'edit_others_posts'),user_can($u,'ews_manage_employees'),user_can($u,'ews_view_people')]);""" % P['aahr']['user'])
check('what other plugins and WordPress let them do is not touched', json.loads(out.splitlines()[-1]) == [True, False, False], out)
# The people of this test go: a second administrator would be told of things by the tests after this one.
php("""delete_option('ews_approval_settings');update_option('ews_feature_advances',0);require_once ABSPATH.'wp-admin/includes/user.php';
    foreach(['aamgr','aahr','aafin','aaboss','aafree','aapay'] as $login){if($u=username_exists($login))wp_delete_user($u);$wpdb->delete($p.'ews_employees',['domain_name'=>$login]);}""")

print(f'{sum(results)} / {len(results)}')
sys.exit(0 if all(results) else 1)
