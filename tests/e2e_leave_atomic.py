"""A leave is saved whole or not at all (3.31.227, docs/tasks/leave-atomic.md), on a real site.

Pins: tests/leave_atomic_lab.php (every way of saving a leave, a fault at every statement, limits off and on, with files and approvals): the tables are as
before or as after, never between, and the answer says which; the holder alone (one save inside another, the request ending inside the work, an error in it,
another connection, a site's own database class, a class that only watches the queries); over HTTP, the person gets the usual "could not be saved" and
can send it again, an approver too, and the Audit Log says it once a day.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_leave_atomic.py <state-dir>
Needs tests/e2e_setup.php users (admin/admin, emp1/emp1pass) at http://127.0.0.1:8080. The leave data of the site is put back.
"""
import json, os, re, shutil, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import HERE, S, Session, check, d, in_year, php, q, results, wp  # noqa: E402
from atomic_front import run_lab  # noqa: E402

# ------------------------------------------------------------------ the lab
lab = run_lab('leave_atomic_lab.php', 49, 2900)
check('every one of them is one transaction', all(r['starts'] == 1 for r in lab), [r['name'] for r in lab if r['starts'] != 1])

# ------------------------------------------------------------------ the holder alone
T = "$wpdb->query(\"CREATE TABLE IF NOT EXISTS {$p}ews_e2e_whole (a INT) ENGINE=InnoDB\"); $wpdb->query(\"DELETE FROM {$p}ews_e2e_whole\"); $add=function($n)use($wpdb,$p){return $wpdb->query(\"INSERT INTO {$p}ews_e2e_whole VALUES ($n)\");}; $all=function()use($wpdb,$p){return implode(',',$wpdb->get_col(\"SELECT a FROM {$p}ews_e2e_whole ORDER BY a\"));}; $lost=0; $w=new WorkforceOne\\Platform\\Data\\WordPressWholeSave($wpdb,function()use(&$lost){$lost++;}); $wpdb->suppress_errors(true); $kill=function()use(&$wpdb){$k=new mysqli(DB_HOST,DB_USER,DB_PASSWORD,DB_NAME);$k->query('KILL '.mysqli_thread_id($wpdb->dbh));usleep(300000);};"
ROWS = "SELECT COUNT(*) n FROM {p}ews_e2e_whole"
check('one save inside another: refused inside, nothing of either is kept', php(T + "$r=$w->run(function()use($w,$add){$add(1);$w->run(function()use($add){$add(2);return 'no';});$add(3);return true;}); echo json_encode([$r,$all()]);") == '["save",""]')
check('and kept together', php(T + "$r=$w->run(function()use($w,$add){$add(1);return $w->run(function()use($add){$add(2);return true;});}); echo json_encode([$r,$all()]);") == '[true,"1,2"]')
php(T + "add_action('shutdown',function()use($add){$add(9);}); $w->run(function()use($add){$add(1);exit;});")
check('the request ends inside the work: nothing of it is kept, and what runs at the end is', [r['a'] for r in q('SELECT a FROM {p}ews_e2e_whole')] == ['9'], q('SELECT a FROM {p}ews_e2e_whole'))
check('an error inside the work goes on, and nothing is kept', php(T + "try{$w->run(function()use($add){$add(1);throw new LogicException('x');});}catch(LogicException $e){echo json_encode([$e->getMessage(),$all(),$wpdb->reconnect_retries,has_filter('query',[$w,'beforeStatement']),$lost]);}") == '["x","",5,false,0]')
check('read on one connection, saved on another: refused', php(T + "$on=$w->connection();$kill();$wpdb->get_var('SELECT 1');$r=$w->run(function()use($add){$add(1);return true;},null,$on); echo json_encode([$r,$all(),$w->same($on),$w->lost(),$lost]);") == '["save","",false,true,1]')
check('a read whose connection was lost is not an answer', php(T + "$on=$w->connection();$a=$w->same($on);$wpdb->query('KILL CONNECTION_ID()'); echo json_encode([$a,$w->same($on)]);") == '[true,false]')
check('COMMIT done and its answer lost, nobody can be asked: "not saved", and the files are kept', php(T + "add_filter('query',function($s)use($wpdb,$kill){static $x=0;if($s==='COMMIT'&&!$x++){mysqli_query($wpdb->dbh,'COMMIT');$kill();}return $s;}); $r=$w->run(function()use($add){$add(1);return true;},function()use($wpdb){return $wpdb->get_var('SELECT a FROM no_such_table');}); echo json_encode([$r,$w->uncertain(),$all()]);") == '["save",true,"1"]')
php(T + "register_shutdown_function(function()use($w,$wpdb,$p){update_option('ews_e2e_whole',$w->uncertain()?'kept':'deleted');}); add_filter('query',function($s)use($wpdb,$kill){static $x=0;if($s==='COMMIT'&&!$x++){mysqli_query($wpdb->dbh,'COMMIT');$kill();}if($s==='ROLLBACK')exit;return $s;}); $w->run(function()use($add){$add(1);return true;},function(){return true;});")
check('the request ends before anyone could look (the database stays down): the files are kept', php("echo get_option('ews_e2e_whole');delete_option('ews_e2e_whole');") == 'kept')
# one(): a statement that is a save by itself (3.31.231)
php(T + "add_action('shutdown',function()use($add,$kill){$kill();$add(9);}); $w->one(function()use($add){$add(1);exit;});")
check('a request that ends inside a statement by itself: WordPress connects by itself again', php("echo implode(',',$wpdb->get_col(\"SELECT a FROM {$p}ews_e2e_whole ORDER BY a\"));") == '1,9')
ONE = {
    'its answer as it is, nothing added': ("$sql=[];add_filter('query',function($s)use(&$sql){$sql[]=substr($s,0,6);return $s;}); $r=$w->one(function()use($add){return $add(1);}); $n=count($sql);", '[1,1,"1",false]', 'json_encode([$r,$n,$all(),$w->lost()])'),
    '0 rows is an answer, not a failure': ("$r=$w->one(function()use($wpdb,$p){return $wpdb->query(\"DELETE FROM {$p}ews_e2e_whole\");});", '[0,false]', 'json_encode([$r,$w->lost()])'),
    'refused by the database': ("$r=$w->one(function()use($wpdb){return $wpdb->query('INSERT INTO no_such_table VALUES (1)');},function(){return true;});", '["save","",false,0]', 'json_encode([$r,$all(),$w->lost(),$lost])'),
    'the connection closed before it: not there, so not saved': ("$r=$w->one(function()use($add,$kill){$kill();return $add(1);},function()use($all){return $all()==='1';});", '["save","",false,1]', 'json_encode([$r,$all(),$w->uncertain(),$lost])'),
    'done and the connection closed before its answer: not sent a second time': ("$r=$w->one(function()use($add,$kill,$wpdb){mysqli_query($wpdb->dbh,$wpdb->prepare('INSERT INTO '.$wpdb->prefix.'ews_e2e_whole (a) VALUES (%d)',1));$kill();return $add(1);},function()use($all){return $all()==='1';});", '[true,"1",false,0]', 'json_encode([$r,$all(),$w->uncertain(),$lost])'),
    'WordPress connects by itself again afterwards': ("$was=$wpdb->reconnect_retries;$w->one(function()use($add,$kill){$kill();return $add(1);});$kill();$r=$add(2);", '[1,"2",true,false]', 'json_encode([$r,$all(),$wpdb->reconnect_retries===$was,has_filter("query",[$w,"beforeStatement"])])'),
    'read on another connection: not sent': ("$on=$w->connection();$kill();$wpdb->get_var('SELECT 1');$r=$w->one(function()use($add){return $add(1);},null,$on);", '["save","",true,1]', 'json_encode([$r,$all(),$w->lost(),$lost])'),
    'done and its answer lost: looked up': ("$r=$w->one(function()use($add,$wpdb){$add(1);return $wpdb->query('KILL CONNECTION_ID()');},function()use($all){return $all()==='1';});", '[true,"1",false,0]', 'json_encode([$r,$all(),$w->uncertain(),$lost])'),
    'not done and its answer lost': ("$r=$w->one(function()use($wpdb){return $wpdb->query('KILL CONNECTION_ID()');},function()use($all){return $all()==='1';});", '["save",false,1]', 'json_encode([$r,$w->uncertain(),$lost])'),
    'nobody can say': ("$r=$w->one(function()use($add,$wpdb){$add(1);return $wpdb->query('KILL CONNECTION_ID()');},function()use($wpdb){return $wpdb->get_var('SELECT a FROM no_such_table');});", '["save",true,1]', 'json_encode([$r,$w->uncertain(),$lost])'),
    'inside a save: only the statement': ("$r=$w->run(function()use($w,$add){return $w->one(function()use($add){return $add(1);})===1&&$add(2)===1;});", '[true,"1,2"]', 'json_encode([$r,$all()])'),
}
for what, (code, want, show) in ONE.items():
    said = php(T + code + ' echo %s;' % show)
    check('one statement: ' + what, said == want, said)
OWN = "$GLOBALS['old']=$wpdb; class E2E_Own extends wpdb { %s } $wpdb=new E2E_Own(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);$wpdb->set_prefix($p);"
log = "$sql=[];add_filter('query',function($s)use(&$sql){$sql[]=substr($s,0,6);return $s;});"
check("a site's own way of connecting is left alone: the same statements, nothing held", php(OWN % 'public function check_connection($b=true){return parent::check_connection($b);}' + T + log + "$h=0;$r=$w->run(function()use($add,$wpdb,&$h){$h=$wpdb->reconnect_retries;return $add(1)===1;}); echo json_encode([$r,$w->connection(),$h,array_slice($sql,-3)]);") == '[true,null,5,["START ","INSERT","COMMIT"]]')
check('a class that only watches the queries is held', php(OWN % 'public function query($q){return parent::query($q);}' + T + "$h=0;$r=$w->run(function()use($add,$wpdb,&$h,$kill){$h=$wpdb->reconnect_retries;$add(1);$kill();$add(2);return true;}); echo json_encode([$r,$w->connection()!==null,$h,$all()]);") == '["save",true,0,""]')
php("$wpdb->query(\"DROP TABLE {$p}ews_e2e_whole\");")

# ------------------------------------------------------------------ over HTTP
wp('eval-file', os.path.join(HERE, 'e2e_setup.php'))
SAVED = os.path.join(S, 'leave_atomic_saved.ser')
TABLES = "['ews_leave_requests','ews_leave_balances','ews_leave_schedule_snapshots','ews_approval_requests','ews_approval_steps','ews_schedule','ews_approval_workflows','ews_approval_workflow_steps']"
php("$x=[];foreach(%s as $t)$x[$t]=$wpdb->get_results(\"SELECT * FROM {$p}$t\",ARRAY_A);file_put_contents('%s',serialize(['t'=>$x,'o'=>$wpdb->get_results(\"SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%%'\",ARRAY_A)]));" % (TABLES, SAVED))
MU = php("wp_mkdir_p(WPMU_PLUGIN_DIR);echo WPMU_PLUGIN_DIR;") + '/ews-e2e-journey.php'
shutil.copy(os.path.join(HERE, 'e2e_journey_mu.php'), MU)   # cuts the connection before the query with a text
ERR = php("echo WP_CONTENT_DIR;") + '/db-error.php'
open(ERR, 'w').write('<?php echo "THE DATABASE ERROR PAGE";')
TYPE = int(php("""foreach(['ews_leave_requests','ews_leave_balances','ews_leave_schedule_snapshots','ews_approval_requests','ews_approval_steps','ews_schedule'] as $t)$wpdb->query("DELETE FROM {$p}$t");
    foreach(['ews_feature_leave_limits','ews_feature_leave_files','ews_feature_leave_return'] as $o)delete_option($o); update_option('ews_feature_my_approvals',1,false);update_option('ews_feature_my_requests_leave',1,false);update_option('ews_working_days',[0,1,2,3,4,5,6],false);
    delete_transient('ews_connection_lost'); $wpdb->query("DELETE FROM {$p}ews_audit_log WHERE action='connection_lost'");
    $w=(int)$wpdb->get_var("SELECT id FROM {$p}ews_approval_workflows WHERE workflow_key='vacation'"); $wpdb->query("DELETE FROM {$p}ews_approval_workflow_steps WHERE workflow_id=$w"); $wpdb->update($p.'ews_approval_workflows',['approval_mode'=>'LEVEL_1','active'=>1],['id'=>$w]);
    $wpdb->insert($p.'ews_approval_workflow_steps',['workflow_id'=>$w,'step_order'=>1,'step_type'=>'APPROVAL','resolver_type'=>'SPECIFIC_USER','resolver_value'=>'1','required'=>1,'active'=>1]);
    $id=(int)$wpdb->get_var("SELECT id FROM {$p}ews_leave_types WHERE name='Annual Leave'"); $wpdb->update($p.'ews_leave_types',['active'=>1,'deduct_balance'=>1,'annual_entitlement'=>200,'kind'=>'planned','after_days'=>0],['id'=>$id]); echo $id;""").splitlines()[-1])
emp, adm = Session('emp1', 'emp1pass'), Session('admin', 'admin')
A = in_year(20, 2)


def cut(text):
    php("update_option('ews_e2e_jr',%s);" % ("['cut'=>'%s']" % text if text else '[]'))


def ask():
    n = emp.nonce('ews_vacation_request_create', 'requests')
    return emp.post('ews_vacation_request_create', _wpnonce=n, ews_return='requests', leave_type_id=TYPE, start_date=d(A), end_date=d(A + 1), reason='')


def world():
    return php("echo json_encode([(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_leave_requests\"),(float)$wpdb->get_var(\"SELECT SUM(pending) FROM {$p}ews_leave_balances\"),(float)$wpdb->get_var(\"SELECT SUM(used) FROM {$p}ews_leave_balances\"),(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_approval_requests\"),(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_schedule WHERE status='Vacation'\")]);")


try:
    for where in ('INSERT INTO `wp_ews_approval_requests`'.replace('wp_', php('echo $p;')), 'COMMIT', 'SET pending=pending+'):
        cut(where)
        st, qs, body = ask()
        cut('')
        check('a request, the connection lost at %s: back to the page, not saved' % where[:30], st == 302 and qs.get('leave_error') == 'save' and 'DATABASE ERROR' not in body and world() == '[0,0,0,0,0]', (st, qs, body[:200], world()))
    n = emp.nonce('ews_vacation_request_create', 'requests')
    cut('ews_leave_types WHERE id')
    qs = emp.post('ews_vacation_request_create', _wpnonce=n, ews_return='requests', leave_type_id=TYPE, start_date=d(A), end_date=d(A + 1), reason='')[1]
    cut('')
    check('a request, the connection lost while it was being checked: not saved', qs.get('leave_error') == 'save' and world() == '[0,0,0,0,0]', (qs, world()))
    form = [f for f in re.findall(r'<form.*?</form>', adm.req('/wp-admin/admin.php?page=ews31-leaves&tab=record')[1] + adm.req('/wp-admin/admin.php?page=ews31-leaves')[1], re.S) if 'value="ews_admin_leave_record"' in f][0]
    hr = dict(_wpnonce=re.search(r'name="_wpnonce" value="([^"]+)"', form).group(1), employee_id=json.load(open(os.path.join(S, 'ids.json')))['eid'], leave_type_id=TYPE, start_date=d(A), end_date=d(A + 1), reason='x')
    for where in ('ews_leave_types WHERE id', "`status` = 'Approved'"):
        cut(where.replace("'", "\\'"))
        qs = adm.post('ews_admin_leave_record', **hr)[1]
        cut('')
        check('HR records a leave, the connection lost at %s: said as such, nothing kept' % where, 'Could not commit' in qs.get('leave_record_error', '') and world() == '[0,0,0,0,0]', (qs, world()))
    log = q("SELECT details FROM {p}ews_audit_log WHERE action='connection_lost'")
    check('the audit log says it once, and that nothing was kept', len(log) == 1 and 'nothing of it was kept' in log[0]['details'], log)
    st, qs, _ = ask()
    check('sent again, it is saved with its approval and its days', 'leave_sent' in qs and world() == '[1,2,0,1,0]', (qs, world()))
    lid = int(q('SELECT id FROM {p}ews_leave_requests')[0]['id'])
    for where, last in (('SET pending=GREATEST', False), ('', True)):
        form = [f for f in re.findall(r'<form.*?</form>', adm.req('/app/?ews_view=approvals')[1], re.S) if 'name="request_id" value="%d"' % lid in f][0]
        cut(where)
        st, qs, body = adm.post('ews_vacation_request_respond', _wpnonce=re.search(r'name="_wpnonce" value="([^"]+)"', form).group(1), request_id=lid, approval_step=re.search(r'name="approval_step" value="(\d+)"', form).group(1), decision='approve', ews_return='approvals')
        cut('')
        if last:
            check('approved again, all of it is there', st == 302 and world() == '[1,0,2,1,2]' and q('SELECT status FROM {p}ews_leave_requests')[0]['status'] == 'Approved', (qs, world()))
        else:
            check('an approval, the connection lost: the leave waits as it was', st == 302 and 'save' in qs.values() and world() == '[1,2,0,1,0]' and q('SELECT status FROM {p}ews_leave_requests')[0]['status'] == 'Pending' and q('SELECT status FROM {p}ews_approval_steps')[0]['status'] == 'PENDING', (st, qs, world()))
    # The two alerts on one day: an ordinary loss is written once, and never hides a save nobody can be sure of; each of those is written, with its number.
    ALERTS = "SELECT action,entity,entity_id,details FROM {p}ews_audit_log WHERE action IN ('connection_lost','connection_lost_uncertain') ORDER BY id"
    SURE = "add_filter('query',function($s)use($wpdb){static $x=0;if($s==='COMMIT'&&!$x++){mysqli_query($wpdb->dbh,'COMMIT');$k=new mysqli(DB_HOST,DB_USER,DB_PASSWORD,DB_NAME);$k->query('KILL '.mysqli_thread_id($wpdb->dbh));usleep(300000);}return $s;});"
    LOST = "add_filter('query',function($s)use($wpdb){static $x=0;if(strpos($s,'SET pending=')!==false&&!$x++){$k=new mysqli(DB_HOST,DB_USER,DB_PASSWORD,DB_NAME);$k->query('KILL '.mysqli_thread_id($wpdb->dbh));usleep(300000);}return $s;});"
    php("$wpdb->query(\"UPDATE {$p}ews_approval_workflows SET active=0 WHERE workflow_key='vacation'\"); update_option('ews_feature_leave_return',0);")

    def waiting(k):
        return int(php("$b=$wpdb->get_row(\"SELECT * FROM {$p}ews_leave_balances WHERE leave_type_id=%d LIMIT 1\"); $wpdb->insert($p.'ews_leave_requests',['employee_id'=>$b->employee_id,'leave_type_id'=>%d,'start_date'=>'%s','end_date'=>'%s','requested_days'=>1,'status'=>'Pending','requested_by'=>1,'balance_id'=>$b->id]); echo $wpdb->insert_id;" % (TYPE, TYPE, d(A + k), d(A + k))))

    def decide(rid, fault):
        return json.loads(php("wp_set_current_user(1);$wpdb->suppress_errors(true);$o=new EWS_Manager_V31_1();%s echo json_encode($o->leave_decide(%d,'approve','x',null));" % (fault, rid)))['code']

    for first in ('lost', 'uncertain'):
        php("$wpdb->query(\"DELETE FROM {$p}ews_audit_log WHERE action LIKE 'connection_lost%'\"); delete_transient('ews_connection_lost');")
        w = [waiting((4 if first == 'lost' else 9) + k) for k in range(5)]
        said = [decide(w[0], LOST), decide(w[1], SURE), decide(w[2], SURE), decide(w[3], LOST)] if first == 'lost' else [decide(w[0], SURE), decide(w[1], LOST), decide(w[2], SURE), decide(w[3], LOST)]
        sure = [w[1], w[2]] if first == 'lost' else [w[0], w[2]]
        al = q(ALERTS)
        plain, unsure = [x for x in al if x['action'] == 'connection_lost'], [x for x in al if x['action'] == 'connection_lost_uncertain']
        kept = {int(x['id']): x['status'] for x in q("SELECT id,status FROM {p}ews_leave_requests WHERE id IN (%s)" % ','.join(map(str, w)))}
        check('one day, %s first: the ordinary loss once, each uncertain save with its number' % first, said == ['save'] * 4 and len(plain) == 1 and 'nothing of it was kept' in plain[0]['details']
              and [(x['entity'], int(x['entity_id'])) for x in unsure] == [('leave_request', i) for i in sure] and all('#%d' % i in x['details'] and 'may have been saved' in x['details'] for i, x in zip(sure, unsure)), (said, al))
        check('...and they were right to say so: those were saved, the others were not', all(kept[i] == ('Approved' if i in sure else 'Pending') for i in w), (kept, sure))
finally:
    for f in (MU, ERR):
        os.remove(f)
    php("""$s=unserialize(file_get_contents('%s')); foreach($s['t'] as $t=>$rows){$wpdb->query("DELETE FROM {$p}$t");foreach($rows as $r)$wpdb->insert($p.$t,$r);}
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ews\\\\_%%'");foreach($s['o'] as $o)$wpdb->insert($wpdb->options,$o);wp_cache_flush();delete_transient('ews_connection_lost');""" % SAVED)

print(f"{sum(results)} / {len(results)}")
sys.exit(0 if all(results) else 1)
