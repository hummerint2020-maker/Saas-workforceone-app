"""Performance of the announcements (owner, 2026-12-22: "واعمل اختبار الاداء عليهم"), on a test site only.

Adds N employees (3000) with accounts, and OLD past announcements (100) sent to all of them, 80% read: 300,000 "sent to" rows. Then
measures each page (time, database time, queries), the send, the outbox (how many notifications a second), the five-minute job with
nothing to do, and RUSH people opening and confirming an important one at the same time. Everything it added is deleted at the end.
The limits below fail the test: queries never grow with the number of people, and no page's median is over PAGE_MS.

Usage: WP_CLI="wp --path=/path/to/wp" OUT=/tmp/load python3 tests/load/announcements.py
"""
import concurrent.futures, html, json, os, re, statistics, subprocess, sys, time, urllib.parse

os.environ.setdefault('N', '3000')
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
from run import B, OUT, php, User as Base  # noqa: E402


class User(Base):
    def req(self, *a, **k):
        return super().req(*a, **k)[1:]   # status, page, headers

N = int(os.environ['N'])
OLD = int(os.environ.get('OLD', '100'))
RUSH = int(os.environ.get('RUSH', '200'))
PAGE_MS = float(os.environ.get('PAGE_MS', '1500'))
T = ['ews_announcements', 'ews_announcement_versions', 'ews_announcement_people', 'ews_announcement_reads', 'ews_announcement_files']
fails, rows = [], []


def limit(name, ok, got):
    print(('PASS ' if ok else 'FAIL ') + name + '  (%s)' % got)
    if not ok:
        fails.append(name)


def clean():
    php("""foreach(%s as $t)$wpdb->query("DROP TABLE IF EXISTS {$p}$t");
        $wpdb->query("DELETE n FROM {$p}ews_notifications n JOIN {$wpdb->users} u ON u.ID=n.user_id WHERE u.user_login LIKE 'anload%%'");
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'anload%%'");$wpdb->query("DELETE FROM {$p}ews_departments WHERE code LIKE 'anld%%'");
        $wpdb->query("DELETE u,m FROM {$wpdb->users} u LEFT JOIN {$wpdb->usermeta} m ON m.user_id=u.ID WHERE u.user_login LIKE 'anload%%'");
        wp_clear_scheduled_hook('ews_announce_tick');wp_unschedule_hook('ews_announce_send');
        foreach(['ews_feature_announcements','ews_announcements_made','ews_announce_grants'] as $o)delete_option($o);
        @unlink(WPMU_PLUGIN_DIR.'/ews-load-profile.php');foreach((array)glob(WP_CONTENT_DIR.'/load-profile/an-*.json') as $f)unlink($f);wp_cache_flush();""" % json.dumps(T))


def seed():
    php("""$h=wp_hash_password('loadpass');$n=%d;$v=[];
        for($i=1;$i<=$n;$i++){$l=sprintf('anload%%05d',$i);$v[]=$wpdb->prepare('(%%s,%%s,%%s,%%s,NOW(),%%s)',$l,$h,$l,$l.'@example.com',$l);if(count($v)===500||$i===$n){$wpdb->query("INSERT INTO {$wpdb->users} (user_login,user_pass,user_nicename,user_email,user_registered,display_name) VALUES ".implode(',',$v));$v=[];}}
        $wpdb->query("INSERT INTO {$wpdb->usermeta} (user_id,meta_key,meta_value) SELECT ID,'{$p}capabilities','".serialize(['subscriber'=>true])."' FROM {$wpdb->users} WHERE user_login LIKE 'anload%%'");
        $d=[];for($i=1;$i<=20;$i++){$wpdb->insert($p.'ews_departments',['name'=>'An load '.$i,'code'=>'anld'.$i]);$d[]=(int)$wpdb->insert_id;}
        $wpdb->query("INSERT INTO {$p}ews_employees (name,domain_name,email,wp_user_id,active,attendance_enabled,department_id) SELECT CONCAT('Load ',user_login),user_login,user_email,ID,1,1,{$d[0]}+(ID%%20) FROM {$wpdb->users} WHERE user_login LIKE 'anload%%'");
        update_option('ews_announce_grants',[(int)$wpdb->get_var("SELECT MIN(id) FROM {$p}ews_employees WHERE domain_name='anload00001'")=>'all'],true);
        copy('%s/profile_mu.php',WPMU_PLUGIN_DIR.'/ews-load-profile.php');""" % (N, HERE))


def turn_on():
    adm = User('admin')
    adm.req('/wp-login.php'); adm.req('/wp-login.php', {'log': 'admin', 'pwd': 'admin', 'testcookie': '1'})
    p = adm.req('/wp-admin/admin.php?page=ews31-features')[1]
    n = re.search(r'name="_wpnonce" value="([^"]+)"[^>]*>.{0,400}?value="ews31_features_save"|value="ews31_features_save".*?name="_wpnonce" value="([^"]+)"', p, re.S)
    adm.req('/wp-admin/admin-post.php', {'action': 'ews31_features_save', '_wpnonce': n.group(1) or n.group(2), 'section': 'announcements', 'announcements_present': '1', 'announcements_enabled': '1'})
    assert php("echo get_option('ews_feature_announcements');") == '1'


def old():
    php("""$u=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->users} WHERE user_login='anload00001'");$e=(int)$wpdb->get_var("SELECT id FROM {$p}ews_employees WHERE wp_user_id=$u");$n=current_time('mysql');
        for($i=0;$i<%d;$i++){$t=gmdate('Y-m-d H:i:s',strtotime($n.' UTC')-86400*(%d-$i));$wpdb->insert($p.'ews_announcements',['submit_token'=>wp_generate_uuid4(),'status'=>'sent','scope'=>'all','audience'=>'{"mode":"everyone"}','title'=>'Old '.$i,'body'=>str_repeat('Some text of an older announcement. ',12),'important'=>0,'author_user_id'=>$u,'author_employee_id'=>$e,'author_name'=>'Load','sent_at'=>$t,'round_at'=>$t,'last_employee_id'=>999999999,'created_at'=>$t,'updated_at'=>$t]);$id=(int)$wpdb->insert_id;
            $wpdb->query("INSERT INTO {$p}ews_announcement_people (announcement_id,employee_id,user_id,department_id,state,added_why,added_at,notified_at,notified_round) SELECT $id,id,wp_user_id,department_id,'in','send','$t','$t',1 FROM {$p}ews_employees WHERE active=1 AND wp_user_id>0 AND id<>$e");
            $wpdb->query("INSERT INTO {$p}ews_announcement_reads (announcement_id,employee_id,round,version,user_id,opened_at) SELECT $id,employee_id,1,1,user_id,'$t' FROM {$p}ews_announcement_people WHERE announcement_id=$id AND (employee_id+$id)%%5>0");}
        foreach(%s as $t)$wpdb->query("ANALYZE TABLE {$p}$t");""" % (OLD, OLD, json.dumps(T)))


def login(i):
    u = User('anload%05d' % i)
    u.req('/wp-login.php'); u.req('/wp-login.php', {'log': u.login, 'pwd': 'loadpass', 'testcookie': '1'})
    return u


def measure(name, who, path, times=5):
    ms = []
    who.req(path)
    for i in range(times):
        t = time.perf_counter(); st, body = who.req(path)[:2]; ms.append((time.perf_counter() - t) * 1000)
        assert st == 200, (name, st)
    who.req(path, profile='an-' + name)
    d = json.loads(php("echo file_get_contents(WP_CONTENT_DIR.'/load-profile/an-%s.json');" % name))
    rows.append({'page': name, 'ms': round(statistics.median(ms)), 'db_ms': d['db_ms'], 'queries': d['queries'], 'kb': round(len(body) / 1024), 'memory_mb': d['memory_mb'], 'slowest': d['slowest'][:2]})
    print('%-22s %5d ms   db %6.1f ms   %4d queries   %5d KB' % (name, rows[-1]['ms'], d['db_ms'], d['queries'], rows[-1]['kb']))
    return body


def hidden(page, action):
    for f in re.findall(r'<form.*?</form>', page, re.S):
        if 'value="%s"' % action in f:
            return {html.unescape(k): html.unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*name="([^"]+)" value="([^"]*)"', f)}
    return {}


def by(name):
    return next(r for r in rows if r['page'] == name)


def main():
    seed()
    hr, reader = login(1), login(2)
    measure('home-off', reader, '/app/')
    turn_on(); old()
    A = '/app/?ews_view=announcements'
    measure('home', reader, '/app/'); measure('list', reader, A); measure('list-page-3', reader, A + '&ann_p=3')
    form = measure('form', hr, A + '&ann_act=new'); measure('sent', hr, A + '&ann_tab=sent')
    pick = html.unescape(re.search(r'data-pick="([^"]+)"', form).group(1)).replace(B, '')
    measure('pick', hr, pick)

    h = hidden(form, 'ews_announce_save')
    day = php("echo gmdate('Y-m-d',strtotime(current_time('mysql').' UTC')+86400*5);")
    loc = lambda r: {k: v[0] for k, v in urllib.parse.parse_qs(urllib.parse.urlparse(r[2].get('Location', '')).query).items()}
    r = loc(hr.req('/wp-admin/admin-post.php', {**h, 'title': 'Performance', 'body': 'Please read it.', 'mode': 'everyone', 'send_when': 'now', 'important': '1', 'confirm_by': day, 'go': 'next'}))
    ann = r['ann']
    check = measure('check', hr, A + '&ann=%s&ann_act=check' % ann)
    t = time.perf_counter(); s = loc(hr.req('/wp-admin/admin-post.php', hidden(check, 'ews_announce_send'))); send_ms = (time.perf_counter() - t) * 1000
    assert s.get('ann_done') == 'sent', s
    left0 = int(php('echo $wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_announcement_people WHERE todo<>\'\'");'))
    t = time.perf_counter(); runs = 0
    while runs < 20 and int(php("$t=microtime(true);do_action('ews_announce_send');echo (int)$wpdb->get_var(\"SELECT COUNT(*) FROM {$p}ews_announcement_people WHERE todo<>''\");") or 0) > 0:
        runs += 1
    secs = time.perf_counter() - t
    got = json.loads(php("""echo wp_json_encode($wpdb->get_row("SELECT COUNT(*) n,COUNT(DISTINCT user_id) u FROM {$p}ews_notifications WHERE title='Performance'"));"""))
    idle = json.loads(php("if(!defined('SAVEQUERIES'))define('SAVEQUERIES',true);$wpdb->queries=[];$t=microtime(true);do_action('ews_announce_tick');echo wp_json_encode(['ms'=>round((microtime(true)-$t)*1000),'q'=>count($wpdb->queries)]);"))
    print('send: %d ms (the first 50 with it, %d left); the rest in %.1f s = %d a second; idle job: %d ms, %d queries' % (send_ms, left0, secs, left0 / max(.1, secs), idle['ms'], idle['q']))

    # The rush: everyone opens it from the notification and confirms.
    people = list(concurrent.futures.ThreadPoolExecutor(8).map(login, range(3, 3 + RUSH)))

    def read(u):
        t = time.perf_counter(); p = u.req(A + '&ann=' + ann)[1]; a = time.perf_counter()
        r = loc(u.req('/wp-admin/admin-post.php', hidden(p, 'ews_announce_confirm'))); b = time.perf_counter()
        return (a - t) * 1000, (b - a) * 1000, r.get('ann_done') == 'confirmed'
    t = time.perf_counter()
    with concurrent.futures.ThreadPoolExecutor(20) as ex:
        out = list(ex.map(read, people))
    took = time.perf_counter() - t
    p95 = lambda v: sorted(v)[int(len(v) * .95) - 1]
    print('rush: %d people, 20 at once, %.1f s; open p95 %d ms, confirm p95 %d ms' % (RUSH, took, p95([o[0] for o in out]), p95([o[1] for o in out])))
    measure('reads', hr, A + '&ann=%s&ann_act=reads' % ann)
    confirmed = int(php('echo $wpdb->get_var("SELECT COUNT(*) FROM {$p}ews_announcement_reads WHERE announcement_id=%s AND confirmed_at IS NOT NULL");' % ann))

    print()
    limit('everyone got exactly one notification', int(got['n']) == int(got['u']) and int(got['n']) >= N - 1, got)
    limit('every confirmation of the rush is saved', all(o[2] for o in out) and confirmed == RUSH, confirmed)
    limit('the Dashboard: at most 2 queries more than with it off', by('home')['queries'] - by('home-off')['queries'] <= 2, '%d -> %d' % (by('home-off')['queries'], by('home')['queries']))
    for n in ('list', 'list-page-3', 'form', 'sent', 'check', 'reads', 'pick'):
        limit(n + ': queries do not grow with the people', by(n)['queries'] <= by('home-off')['queries'] + 25, by(n)['queries'])
    for r in rows:
        limit('%s: under %d ms' % (r['page'], PAGE_MS), r['ms'] <= PAGE_MS, '%d ms' % r['ms'])
    limit('sending answers in 5 s', send_ms < 5000, '%d ms' % send_ms)
    limit('the job with nothing to do: few queries', idle['q'] <= 40, idle)
    json.dump({'n': N, 'old': OLD, 'pages': rows, 'send_ms': round(send_ms), 'per_second': round(left0 / max(.1, secs)), 'idle': idle, 'rush': {'people': RUSH, 'seconds': round(took, 1), 'open_p95': round(p95([o[0] for o in out])), 'confirm_p95': round(p95([o[1] for o in out]))}}, open(os.path.join(OUT, 'announcements.json'), 'w'), indent=1)


clean()
try:
    main()
finally:
    clean()
print('FAILED: ' + ', '.join(fails) if fails else 'OK')
sys.exit(1 if fails else 0)
