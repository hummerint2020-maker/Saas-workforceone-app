"""Schema upgrade check (3.31.73): every CREATE TABLE of the plugin reaches dbDelta in a shape it can
read, so an upgrade adds new indexes to an installed site, sends no broken ALTERs and logs no
database errors, and a second upgrade changes nothing.

Simulates an older site first: drops indexes that 3.31.72 and earlier never added on upgrade
(notifications.user_read_date, leave_requests.employee_status/type_year, employees.default_shift_id).

Also (3.31.229): a new install starts with Annual Leave, and an upgrade changes no leave type and adds none.

Usage: WP_CLI="wp --path=/path/to/wp" python3 tests/e2e_schema.py <state-dir>
Needs a site with the plugin active and seeded (e2e_setup.php); puts its leave types back, empties the awards. Meant for MySQL / MariaDB.
"""
import atexit, json, os, re, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from e2e_support import Session, break_writes, check, php, q, results, wp, HERE  # noqa: E402

OLD = {'ews_notifications': 'user_read_date', 'ews_leave_requests': 'employee_status', 'ews_employees': 'default_shift_id'}
for table, key in list(OLD.items()) + [('ews_leave_requests', 'type_year')]:
    php("$t=$p.'%s'; if($wpdb->get_var(\"SHOW INDEX FROM $t WHERE Key_name='%s'\"))$wpdb->query(\"ALTER TABLE $t DROP INDEX %s\");" % (table, key, key))

# 3.31.148: the two indexes of Performance 1, dropped too (a 3.31.147 site has neither); each comes back with its columns.
PERF = [('ews_approval_steps', 'acted_by', ['acted_by_wp_user_id', 'acted_at']), ('ews_time_logs', 'work_date_at', ['work_date', 'event_at'])]
for table, key, _cols in PERF:
    php("$t=$p.'%s'; if($wpdb->get_var(\"SHOW INDEX FROM $t WHERE Key_name='%s'\"))$wpdb->query(\"ALTER TABLE $t DROP INDEX %s\");" % (table, key, key))

out = json.loads(wp('eval-file', os.path.join(HERE, 'schema_check.php')).splitlines()[-1])
first, second = out['runs']

check('the upgrade logs no database errors', not first['errors'], first['errors'][:8])
check('no broken ALTER (an index without a name or columns)', not [a for a in first['alters'] if '``' in a], first['alters'][:8])
check('the missed indexes are added', sum(' ADD KEY ' in a or ' ADD INDEX ' in a for a in first['alters']) >= 4, first['alters'][:8])
check('the upgrade adds the indexes older versions missed', not out['missing'], out['missing'][:10])
check('every plugin table and index was checked', out['tables'] >= 45 and out['indexes'] >= 150, (out['tables'], out['indexes']))
def index_cols(table, key):
    return php("echo implode(',',$wpdb->get_col(\"SELECT Column_name FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$p}%s' AND INDEX_NAME='%s' ORDER BY SEQ_IN_INDEX\"));" % (table, key)).strip().splitlines()[-1:]


for table, key, cols in PERF:
    check('the upgrade adds %s.%s (%s)' % (table, key, ','.join(cols)), index_cols(table, key) == [','.join(cols)], index_cols(table, key))
check('a second upgrade changes nothing', not second['alters'], second['alters'][:8])
check('a second upgrade logs no database errors', not second['errors'], second['errors'][:8])
check('the schema version is recorded', first['version'] == second['version'] == php("$m=new ReflectionMethod('EWS_Manager_V31_1','ews_schema_target'); $m->setAccessible(true); echo $m->invoke(new EWS_Manager_V31_1());"), (first['version'], second['version']))

# ---------------------------------------------------------------- an update that does not finish (3.31.92)
RUN = "delete_option('ews_schema_version'); delete_transient('ews_schema_retry'); new EWS_Manager_V31_1(); echo wp_json_encode(['v'=>get_option('ews_schema_version'),'f'=>get_option('ews_schema_failed'),'retry'=>(bool)get_transient('ews_schema_retry')]);"
php("$wpdb->query(\"DROP TABLE IF EXISTS {$p}ews_signin_attempts\");")
break_writes('ews_signin_attempts')
r = json.loads(php("$wpdb->suppress_errors(true); " + RUN).splitlines()[-1])
break_writes('')
check('a table that cannot be created: the update is not marked done', r['v'] in (False, None, '') and r['f'] and any('ews_signin_attempts' in e for e in r['f']['errors']), r)
check('...it is tried again in 10 minutes, not on every request', r['retry'] is True)
adm = Session('admin', 'admin')
pg = adm.req('/wp-admin/admin.php?page=ews31-features')[1]
check('...and administrators see what failed on Workforce One pages', 'data-schema-failed' in pg and 'ews_signin_attempts' in pg)
r = json.loads(php(RUN).splitlines()[-1])
check('once it works, it is marked done and the warning goes', r['v'] == first['version'] and r['f'] is False and php("echo $wpdb->get_var(\"SHOW TABLES LIKE '{$p}ews_signin_attempts'\");").strip().endswith('ews_signin_attempts'), r)
check('...gone from the page too', 'data-schema-failed' not in adm.req('/wp-admin/admin.php?page=ews31-features')[1])


def types_aside():
    """The site's own leave types put aside, an empty table in their place. Back at the end, also when a step stops the test."""
    atexit.register(types_back)
    php("$wpdb->query(\"RENAME TABLE {$p}ews_leave_types TO {$p}e2e_kept_leave_types\"); $wpdb->query(\"CREATE TABLE {$p}ews_leave_types LIKE {$p}e2e_kept_leave_types\");")


def types_back():
    atexit.unregister(types_back)
    php("$wpdb->query(\"DROP TABLE IF EXISTS {$p}ews_leave_types\"); $wpdb->query(\"RENAME TABLE {$p}e2e_kept_leave_types TO {$p}ews_leave_types\");")


# ---------------------------------------------------------------- one request per site runs the upgrade (3.31.151)
import subprocess, time
from e2e_support import WP, S
LOCK = "global $wpdb; $n='wfo_'.substr(md5((defined('DB_NAME')?DB_NAME:'').'|'.$wpdb->prefix),0,12).'_schema';"
env = {**os.environ, 'S': S}
holder = subprocess.Popen(WP + ['eval', LOCK + " $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$n)); echo 'HELD'; sleep(30);"], stdout=subprocess.PIPE, text=True, env=env)
for _ in range(100):   # until the holder really has it (a slow runner)
    if php(LOCK + " echo 'FREE'.$wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)',$n));").strip().endswith('FREE0'):
        break
    time.sleep(0.2)
r = json.loads(php("add_filter('ews_schema_lock_wait',function(){return 1;}); " + RUN).splitlines()[-1])
check('while another request holds the upgrade, this one waits, then carries on: no upgrade, no failure, no retry', r['v'] in (False, None, '') and r['f'] is False and r['retry'] is False, r)
holder.kill()
holder.wait()
r = json.loads(php(RUN).splitlines()[-1])
check('...once it is free the next request upgrades', r['v'] == first['version'] and r['f'] is False, r)
check('...and gives the lock back', php(LOCK + " echo 'FREE'.$wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)',$n));").strip().endswith('FREE1'))
# No leave type either, as on a new install (put aside before the version: every wp-cli call is a request that upgrades when it loads), so Annual Leave could be added twice
types_aside()
# Two requests at once on an old site: one upgrades, the other waits and finds it done; no false failure, the index there once.
table, key, cols = PERF[1]
php("$t=$p.'%s'; if($wpdb->get_var(\"SHOW INDEX FROM $t WHERE Key_name='%s'\"))$wpdb->query(\"ALTER TABLE $t DROP INDEX %s\"); delete_option('ews_schema_version'); delete_option('ews_schema_failed'); delete_transient('ews_schema_retry');" % (table, key, key))
both = [subprocess.Popen(WP + ['eval', "new EWS_Manager_V31_1(); echo 'DONE';"], stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True, env=env) for _ in range(3)]
outs = [p.communicate() for p in both]
st = json.loads(php("echo wp_json_encode(['v'=>get_option('ews_schema_version'),'f'=>get_option('ews_schema_failed'),'retry'=>(bool)get_transient('ews_schema_retry')]);").splitlines()[-1])
check('three requests at once: the version is set, nothing marked failed, no retry', st['v'] == first['version'] and st['f'] is False and st['retry'] is False, (st, [o[1][-300:] for o in outs]))
check('...no database error in any of them', not any('Duplicate' in o[0] + o[1] or 'database error' in o[0] + o[1] for o in outs), [o[1][-300:] for o in outs])
check('...and the index is there', index_cols(table, key) == [','.join(cols)], index_cols(table, key))
al = php("echo 'N'.(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_leave_types WHERE name='Annual Leave'\");").split('N')[-1]
check('...and the Annual Leave type added once, not once per request', al == '1', al)
types_back()   # the original rows (their ids are what the rest of the data points to)
# a failed upgrade gives the lock back too
php("$wpdb->query(\"DROP TABLE IF EXISTS {$p}ews_signin_attempts\");")
break_writes('ews_signin_attempts')
r = json.loads(php("$wpdb->suppress_errors(true); " + RUN).splitlines()[-1])
break_writes('')
check('a failed upgrade (marked failed) gives the lock back', r['f'] and php(LOCK + " echo 'FREE'.$wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)',$n));").strip().endswith('FREE1'), r)
r = json.loads(php(RUN).splitlines()[-1])
check('...and the next upgrade finishes it', r['v'] == first['version'] and r['f'] is False, r)

# ---------------------------------------------------------------- 3.31.216: an award belongs to a year; the old key goes once the new one is there
AW = "$t=$p.'ews_employee_achievements'; $keys=function() use($wpdb,$t){return array_values(array_unique($wpdb->get_col(\"SHOW INDEX FROM $t\",2)));}; "
OLDKEY = AW + ("$wpdb->query(\"DELETE FROM $t WHERE employee_id>=990000\"); $wpdb->query(\"ALTER TABLE $t DROP INDEX employee_achievement_period, ADD UNIQUE KEY employee_achievement(employee_id,achievement_id)\"); $wpdb->query(\"ALTER TABLE $t DROP COLUMN period\"); "
    "$id=function($s) use($wpdb,$p){return (int)$wpdb->get_var($wpdb->prepare(\"SELECT id FROM {$p}ews_achievements WHERE slug=%s\",$s));}; "
    "foreach([[990001,'attendance-5','2026-05-01 10:00:00',5],[990002,'attendance-20','2027-01-05 10:00:00',20],[990003,'attendance-5','2027-01-09 10:00:00',5],[990004,'swap-25','2027-01-02 10:00:00',25]] as $x)$wpdb->insert($t,['employee_id'=>$x[0],'achievement_id'=>$id($x[1]),'earned_at'=>$x[2],'metric_value'=>$x[3]]); ")
KEYS = AW + "echo wp_json_encode([$keys(),$wpdb->get_results(\"SELECT employee_id e,period FROM $t WHERE employee_id>=990000 ORDER BY id\",ARRAY_N)]);"
php("$wpdb->query(\"DELETE FROM {$p}ews_employee_achievements\"); " + OLDKEY)
r = json.loads(php(RUN).splitlines()[-1])
k, rows = json.loads(php(KEYS).splitlines()[-1])
check('3.31.216: the old key of the awards is replaced', r['f'] is False and 'employee_achievement_period' in k and 'employee_achievement' not in k, (r, k))
check('...every award has the year it was earned in; a streak longer than the new year is old belongs to the year before',
      rows == [['990001', '2026'], ['990002', '2026'], ['990003', '2027'], ['990004', '2027']], rows)
# Stopped after the new key, before the old one went (or gone back to the old version for a while and updated again).
php(AW + "$wpdb->query(\"ALTER TABLE $t ADD UNIQUE KEY employee_achievement(employee_id,achievement_id)\"); $wpdb->query(\"UPDATE $t SET period='' WHERE employee_id=990003\");")
r = json.loads(php(RUN).splitlines()[-1])
k, rows = json.loads(php(KEYS).splitlines()[-1])
check('...an update stopped half way is finished by the next one', r['f'] is False and 'employee_achievement' not in k and rows[2] == ['990003', '2027'], (r, k, rows))
# The new key cannot be made (two rows the same): the administrator is told.
php(AW + "$wpdb->query(\"ALTER TABLE $t DROP INDEX employee_achievement_period\"); $wpdb->query(\"INSERT INTO $t (employee_id,achievement_id,earned_at,metric_value,period) SELECT employee_id,achievement_id,earned_at,metric_value,period FROM $t WHERE employee_id=990001\");")
r = json.loads(php("$wpdb->suppress_errors(true); " + RUN).splitlines()[-1])
check('...a key that could not be made is reported, not marked done', r['v'] in (False, None, '') and r['f'] and any('employee_achievement_period' in e for e in r['f']['errors']), r)
php(AW + "$wpdb->query(\"DELETE FROM $t WHERE employee_id>=990000\");")
r = json.loads(php(RUN).splitlines()[-1])
check('...and finished once it can', r['v'] == first['version'] and r['f'] is False, r)

# ---------------------------------------------------------------- 3.31.229: an upgrade leaves the leave types as the administrator set them
def leave_types():
    return q('SELECT * FROM {p}ews_leave_types ORDER BY id')


def save_type(**f):
    page = adm.req('/wp-admin/admin.php?page=ews31-leaves')[1]
    form = next(x for x in re.findall(r'<form.*?</form>', page, re.S) if 'value="ews_leave_type_save"' in x)
    return adm.post('ews_leave_type_save', _wpnonce=re.search(r'name="_wpnonce" value="([^"]+)"', form).group(1), **f)[1].get('leave_admin_saved')


def old_site(version):
    """The site as it was on an older version: the next request upgrades it."""
    php("delete_transient('ews_schema_retry'); delete_option('ews_schema_failed'); " + ("update_option('ews_schema_version','%s',false);" % version if version else "delete_option('ews_schema_version');"))


def upgraded():
    """One request to the site, and whether it upgraded it (read without loading the plugin, which would upgrade it too)."""
    adm.req('/wp-admin/admin.php?page=ews31-leaves')
    return wp('option', 'get', 'ews_schema_version', '--skip-plugins') == first['version']


# ---------------------------------------------------------------- a table of records is gone, and the update makes it again, empty (3.31.231)
REMADE = "echo wp_json_encode([get_option('ews_tables_remade',[])['tables']??[],(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_audit_log WHERE action='tables_remade'\")]);"
FORGET = "delete_option('ews_tables_remade');$wpdb->query(\"DELETE FROM {$p}ews_audit_log WHERE action='tables_remade'\");"
OPEN = "echo $wpdb->get_var(\"SHOW TABLES LIKE '{$p}ews_break_sessions'\")?1:0;"
php(FORGET + "$wpdb->query(\"RENAME TABLE {$p}ews_break_sessions TO {$p}e2e_aside\");")
# The database does not let it be made again: tried again later, and never said to be made
r = json.loads(php("update_option('ews_schema_version','3.31.216',false);add_filter('query',function($q)use($p){return strpos($q,'CREATE TABLE')!==false&&strpos($q,'ews_break_sessions')!==false?'SELECT no_such_column':$q;});$m=new EWS_Manager_V31_1();$f=new ReflectionMethod($m,'upgrade_schema_locked');$f->setAccessible(true);ob_start();foreach([1,2] as $i)$f->invoke($m,'9.9.9');ob_end_clean();"
                   "$o=get_option('ews_tables_remade');echo wp_json_encode([$o,(int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_audit_log WHERE action='tables_remade'\"),get_option('ews_schema_version')]);").splitlines()[-1])
check('a table that is gone and cannot be made: noted as lost, not said to be made again', r[:2] == [{'lost': ['ews_break_sessions']}, 0] and r[2] != '9.9.9', r)
old_site('3.31.216')
ok = upgraded()
r = json.loads(php(REMADE).splitlines()[-1])
page = adm.req('/wp-admin/admin.php?page=ews31-payroll')[1]
check('a table that was gone is made again, and it is written down and shown', ok and r == [['ews_break_sessions'], 1] and php(OPEN) == '1' and 'data-tables-remade>' in page and 'data-tables-remade-month' in page and 'ews_break_sessions' in page, r)
php(FORGET + "$wpdb->query(\"DROP TABLE {$p}ews_break_sessions\");")
old_site('')
ok = upgraded()
r = json.loads(php(REMADE).splitlines()[-1])
page = adm.req('/wp-admin/admin.php?page=ews31-payroll')[1]
check('...on a new site there is nothing to say', ok and r == [[], 0] and php(OPEN) == '1' and 'data-tables-remade' not in page, r)
php("$wpdb->query(\"DROP TABLE {$p}ews_break_sessions\");$wpdb->query(\"RENAME TABLE {$p}ews_leave_requests TO {$p}e2e_aside2\");EWS_Manager_V31_1::activate();")
r = json.loads(php(REMADE).splitlines()[-1])
check('...the plugin switched off and on again: only what that made is said to be made', r == [['ews_leave_requests'], 1], r)
php(FORGET + "$wpdb->query(\"DROP TABLE {$p}ews_leave_requests\");$wpdb->query(\"RENAME TABLE {$p}e2e_aside2 TO {$p}ews_leave_requests\");$wpdb->query(\"RENAME TABLE {$p}e2e_aside TO {$p}ews_break_sessions\");"
    "$wpdb->insert($p.'ews_break_sessions',['employee_id'=>1,'user_id'=>1,'work_date'=>'2026-01-05','start_at'=>'2026-01-05 12:00:00']);update_option('ews_tables_remade',['lost'=>['ews_break_sessions']],false);EWS_Manager_V31_1::activate();")
r = php("echo wp_json_encode(get_option('ews_tables_remade'));").splitlines()[-1]
check('...and one that was restored, with its rows, is not', r == 'false', r)
php("$wpdb->query(\"DELETE FROM {$p}ews_break_sessions WHERE work_date='2026-01-05'\");")
r = json.loads(php("update_option('ews_tables_remade',['lost'=>['ews_leave_types']],false);EWS_Manager_V31_1::activate();echo wp_json_encode(get_option('ews_tables_remade')['tables']??[]);").splitlines()[-1])
check('...except one that gets rows as it is made: whoever made it stopped before it was said, and it is said now', r == ['ews_leave_types'], r)
php(FORGET + "update_option('ews_tables_remade',['lost'=>['ews_salary_advances']],false);")
old_site('')
ok = upgraded()
r = php("echo wp_json_encode(get_option('ews_tables_remade'));").splitlines()[-1]
check('...and made again on purpose (the version deleted): nothing is said of it, then or later', ok and r == 'false', r)

audit = int(q('SELECT COALESCE(MAX(id),0) m FROM {p}ews_audit_log')[0]['m'])
types_aside()
php("$wpdb->query(\"DROP TABLE {$p}ews_leave_types\");")   # a new install has no table yet
r = json.loads(php(RUN).splitlines()[-1])
t = leave_types()
check('a new install starts with Annual Leave: active, 21 days, deducted', r['f'] is False and [(x['name'], x['active'], x['deduct_balance'], float(x['annual_entitlement'])) for x in t] == [('Annual Leave', '1', '1', 21.0)], (r, t))
ok = [save_type(id=t[0]['id'], name='إجازة سنوية', annual_entitlement='25', deduct_balance='1', active='1'),
      save_type(name='General Leave', annual_entitlement='5', deduct_balance='1'), save_type(name='Unpaid', annual_entitlement='0')]
before = leave_types()
check('the administrator renames Annual Leave and adds a General Leave that deducts (the Leaves page)', ok == ['1'] * 3 and [(x['name'], x['deduct_balance']) for x in before] == [('إجازة سنوية', '1'), ('General Leave', '1'), ('Unpaid', '0')], (ok, before))
old_site('3.31.216')
check('an upgrade from 3.31.216 changes no leave type and adds none', upgraded() and leave_types() == before, leave_types())
old_site('')
check('...nor does one on a site whose version is not known', upgraded() and leave_types() == before, leave_types())
ok = save_type(id=before[0]['id'], name='Annual Leave', annual_entitlement='25')   # switched off, under its first name
before = leave_types()
old_site('3.31.216')
check('...nor one where Annual Leave was switched off', ok == '1' and before[0]['active'] == '0' and upgraded() and leave_types() == before, leave_types())
# The types cannot be counted: that is no new install.
r = json.loads(php("$wpdb->suppress_errors(true); add_filter('query',function($s){return stripos($s,'SELECT COUNT(*) FROM')===0 && strpos($s,'ews_leave_types')!==false?'SELECT broken':$s;}); " + RUN).splitlines()[-1])
check('...nor when the types could not be read: tried again later', r['v'] in (False, None, '') and r['f'] and any(e.startswith('ensure_leave_schema') for e in r['f']['errors']), r)
r = json.loads(php(RUN).splitlines()[-1])
check('...and the next one finishes with the same types', r['v'] == first['version'] and r['f'] is False and leave_types() == before, (r, leave_types()))
types_back()
php("$wpdb->query('DELETE FROM '.$p.\"ews_audit_log WHERE id>%d AND action='leave_type_update'\");" % audit)   # what saving these types wrote: their ids are other types' now

print('%d / %d' % (sum(results), len(results)))
sys.exit(0 if all(results) else 1)
