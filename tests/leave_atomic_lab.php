<?php
/**
 * The lab of "a leave is saved whole or not at all" (3.31.227, docs/tasks/leave-atomic.md §7). Run by tests/e2e_leave_atomic.py, never part of the plugin:
 *   wp eval-file tests/leave_atomic_lab.php [only-these-scenarios (a regex)]
 *
 * Every way of saving a leave runs once untouched, which counts its statements. Then it runs again for each statement and each fault: the connection closed
 * before the statement, lost during it, the transaction taken back by the server (a deadlock), and COMMIT done but its answer lost. After each try the tables
 * must be exactly as before or as after, never between, the answer must say which, the files on disk must follow, and WordPress must be as it was.
 */
global $wpdb;
$only = $args[0] ?? '';
$p = $wpdb->prefix;
$wpdb->suppress_errors(true);
$TABLES = ['leave_requests', 'leave_balances', 'leave_schedule_snapshots', 'leave_changes', 'leave_holiday_refunds', 'leave_files', 'approval_requests', 'approval_steps', 'schedule', 'vacation_requests'];

final class LabStop extends Exception {}   // a redirect or wp_die, the end of a request

final class Lab
{
    public $o; public $side; public $tables = []; public $report = []; public $folder = 'workforce-one-leave-files'; public $base = []; public $only = ''; public $made = [];
    private $count = 0; private $at = 0; private $fault = ''; public $sql = []; private $committed = false; private $aside = false; public $starts = 0; public $opened = 0;

    public function __construct(array $tables)
    {
        global $wpdb;
        $this->o = new EWS_Manager_V31_1();
        $this->side = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
        $this->side->set_charset($wpdb->charset ?: 'utf8mb4');
        $this->side->query("SET SESSION sql_mode=''");
        foreach ($tables as $t) if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}ews_$t'")) $this->tables[] = $wpdb->prefix . 'ews_' . $t;
        add_filter('query', [$this, 'watch'], 10);
        remove_all_filters('wp_redirect');
        add_filter('wp_redirect', function ($url) { throw new LabStop((string) wp_parse_url($url, PHP_URL_QUERY)); });
        $die = function () { return function ($m) { throw new LabStop('die:' . wp_strip_all_tags(is_wp_error($m) ? $m->get_error_message() : (string) $m)); }; };
        add_filter('wp_die_handler', $die);
        add_filter('pre_wp_mail', '__return_true');
        add_filter('pre_http_request', function () { return new WP_Error('lab', 'no network'); });
    }

    public function call(string $name, ...$a)
    {
        $m = new ReflectionMethod('EWS_Manager_V31_1', $name);
        $m->setAccessible(true);
        return $m->invokeArgs($this->o, $a);
    }

    /** What the page has read before it saves: not spoiled. */
    public function aside(callable $f)
    {
        $this->aside = true;
        try { return $f(); } finally { $this->aside = false; }
    }

    private function kill(): void
    {
        global $wpdb;
        $id = (int) mysqli_thread_id($wpdb->__get('dbh'));
        $this->side->query("KILL $id");
        for ($i = 0; $i < 500; $i++) {   // until the server has undone its transaction
            $r = $this->side->query("SELECT COUNT(*) FROM information_schema.processlist WHERE id=$id")->fetch_row();
            if (!(int) $r[0]) return;
            usleep(500);
        }
    }

    /** Counts the statements until COMMIT, and spoils the chosen one. */
    public function watch($sql)
    {
        global $wpdb;
        if ($this->at < 0 || $this->committed || $this->aside) return $sql;
        $n = ++$this->count;
        if ($this->fault === '') $this->sql[$n] = $sql;
        if (stripos($sql, 'START TRANSACTION') === 0) $this->starts++;
        $last = strtoupper(trim($sql)) === 'COMMIT';
        if ($last || strtoupper(trim($sql)) === 'ROLLBACK') $this->committed = true;
        if ($n !== $this->at) return $sql;
        if ($this->fault === 'closed') { $this->kill(); return $sql; }
        if ($this->fault === 'during') return 'KILL CONNECTION_ID()';
        if ($this->fault === 'deadlock') { mysqli_query($wpdb->__get('dbh'), 'ROLLBACK'); return "SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO=1213"; }
        if ($this->fault === 'answer' && $last) { mysqli_query($wpdb->__get('dbh'), 'COMMIT'); $this->kill(); }
        return $sql;
    }

    /** The rows as they are, to put them back. */
    public function rows(): array
    {
        $out = [];
        foreach ($this->tables as $t) $out[$t] = $this->side->query("SELECT * FROM $t")->fetch_all(MYSQLI_ASSOC);
        return $out;
    }

    public function restore(array $rows): void
    {
        $this->side->begin_transaction();
        foreach ($rows as $t => $list) {
            $this->side->query("DELETE FROM $t");
            foreach ($list as $r) {
                $v = array_map(function ($x) { return $x === null ? 'NULL' : "'" . $this->side->real_escape_string($x) . "'"; }, $r);
                if (!$this->side->query("INSERT INTO $t (`" . implode('`,`', array_keys($r)) . '`) VALUES (' . implode(',', $v) . ')')) throw new RuntimeException($this->side->error);
            }
        }
        $this->side->commit();
    }

    /** What the tables say, without the ids and the times, which differ from run to run. */
    public function print(array $rows): string
    {
        $out = [];
        foreach ($rows as $t => $list) {
            $x = [];
            foreach ($list as $r) {
                foreach (array_keys($r) as $k) if ($k === 'id' || preg_match('/_(id|at)$/', $k)) $r[$k] = $r[$k] === null || $r[$k] === '0' ? $r[$k] : '#';
                if (isset($r['note'])) $r['note'] = preg_replace('/#\d+/', '#', $r['note']);
                if (isset($r['file_key'])) $r['file_key'] = 'key';
                if (isset($r['schedule_data'])) $r['schedule_data'] = $r['schedule_data'] === null ? null : 'json';
                foreach ($r as $k => $v) if (is_string($v) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d/', $v)) $r[$k] = '~';
                $x[] = json_encode($r);
            }
            sort($x);
            $out[$t] = $x;
        }
        return json_encode($out);
    }

    /** The state WordPress must be in after every try. */
    private function wp(): string
    {
        global $wpdb, $wp_current_filter;
        $hooks = [];
        foreach (['query', 'gettext', 'shutdown'] as $h) $hooks[$h] = isset($GLOBALS['wp_filter'][$h]) ? array_sum(array_map('count', $GLOBALS['wp_filter'][$h]->callbacks)) : 0;
        return json_encode([$wpdb->__get('reconnect_retries'), $wpdb->suppress_errors, $wpdb->show_errors, error_reporting(), $wp_current_filter, $hooks['query'], $hooks['gettext'], $wpdb->get_var('SELECT 7'), $wpdb->get_var('SELECT @@in_transaction') ?? $wpdb->get_var('SELECT COUNT(*) FROM information_schema.innodb_trx WHERE trx_mysql_thread_id=CONNECTION_ID()')]);
    }

    /** Stopping in the filter of the redirect leaves its name, which a real request does not live to see. */
    public function stopped(): void
    {
        while ($GLOBALS['wp_current_filter'] && in_array(end($GLOBALS['wp_current_filter']), ['wp_redirect', 'wp_die_handler'], true)) array_pop($GLOBALS['wp_current_filter']);
    }

    /** One try. @return array{answer:string,print:string,wp:string,files:int} */
    public function once(callable $act, int $at, string $fault): array
    {
        $this->count = 0; $this->starts = 0; $this->committed = false; $this->at = $at; $this->fault = $fault;
        if ($fault === '') $this->sql = [];
        $keys = [];
        try {
            $answer = $act($keys);
            $answer = is_scalar($answer) ? var_export($answer, true) : json_encode($answer);
        } catch (LabStop $e) {
            $answer = $e->getMessage();
            $this->stopped();
        }
        $this->at = -1;
        $n = $this->count;
        $this->o->private_files_cleanup();   // the end of the request
        $files = 0;
        foreach ($keys as $k) {
            $path = $this->call('private_files_path', $this->folder, $k);
            if (is_file($path)) { $files++; unlink($path); }
        }
        $wp = $this->wp();
        return ['answer' => preg_replace('/\d{4}-\d\d-\d\d|_wpnonce=\w+/', '~', $answer), 'print' => $this->print($this->rows()), 'wp' => $wp, 'files' => $files, 'n' => $n];
    }

    /** @param callable|null $prepare the state before, made by the plugin itself @param bool $asks whether a lost answer of COMMIT is looked up */
    public function scenario(string $name, ?callable $prepare, callable $make, bool $asks = false, int $files = 0): void
    {
        if ($this->only !== '' && !preg_match("~$this->only~", $name)) return;
        $t0 = microtime(true);
        $this->at = -1;
        $this->restore($this->base);
        $ctx = $prepare ? $prepare() : null;
        $act = $make($ctx);
        $before = $this->rows();
        $printed = $this->print($before);
        $wp = $this->wp();
        $good = $this->once($act, 0, '');
        $r = ['name' => $name, 'statements' => $good['n'], 'answer' => substr($good['answer'], 0, 160), 'changed' => $good['print'] !== $printed, 'starts' => $this->starts, 'tries' => 0, 'bad' => [],
            'ddl' => array_values(array_filter($this->sql, function ($q) { return (bool) preg_match('/^\s*(CREATE|ALTER|DROP|TRUNCATE|LOCK TABLES)/i', $q); })), 'files' => $good['files'] === $files, 'wp' => $good['wp'] === $wp ? true : [$wp, $good['wp']]];
        $list = [];
        $begin = 0;
        foreach ($this->sql as $n => $q) if (stripos($q, 'START TRANSACTION') === 0) $begin = $n;
        for ($n = 1; $n <= $good['n']; $n++) foreach ($n > $begin ? ['closed', 'during', 'deadlock'] : ['closed', 'during'] as $f) $list[] = [$n, $f];   // a read outside a transaction is never the victim of a deadlock
        $list[] = [$good['n'], 'answer'];
        foreach ($list as [$n, $f]) {
            $this->restore($before);
            $x = $this->once($act, $n, $f);
            $r['tries']++;
            $state = $x['print'] === $printed ? 'before' : ($x['print'] === $good['print'] ? 'after' : 'BETWEEN');
            $said = $x['answer'] === $good['answer'];
            $fine = $state !== 'BETWEEN' && $x['wp'] === $wp && $x['files'] === ($state === 'after' ? $files : 0) && !preg_match('/Error (re|es)/', $x['answer']);   // WordPress's own page about the database
            if ($n > $begin && !$said) $fine = $fine && preg_match('/_error=save$|^\'(save ?|error|Could not commit the leave record\.)\'$|"failed":1/', $x['answer']);   // nothing else is a true answer
            if ($f === 'answer') $fine = $fine && $state === 'after' && ($said || !$asks);   // a decision whose COMMIT got no answer says "not saved" (accepted, §4)
            else $fine = $fine && $said === ($state === 'after');
            if (!$fine) $r['bad'][] = [$n, $f, $state, substr($x['answer'], -90), $x['files'], $x['wp'] === $wp ? '' : substr($x['wp'], 0, 120), substr(preg_replace('/\s+/', ' ', $this->sql[$n] ?? ''), 0, 90)];
        }
        $r['seconds'] = round(microtime(true) - $t0, 1);
        $this->report[] = $r;
        if ($r['changed'] === false) echo 'UNCHANGED ', json_encode(array_values(array_map(function ($q) { return substr(preg_replace('/\s+/', ' ', $q), 0, 260); }, $this->sql))), "\n";
        echo json_encode(['failures' => count($r['bad']), 'bad' => array_slice($r['bad'], 0, 4)] + $r), "\n";
    }

    /** A staged file as the upload leaves it. */
    public function staged(array &$keys, int $n): array
    {
        $rows = [];
        $m = new ReflectionProperty('EWS_Manager_V31_1', 'private_files_staged');
        $m->setAccessible(true);
        for ($i = 0; $i < $n; $i++) {
            $key = bin2hex(random_bytes(16)) . '.pdf';
            $path = $this->call('private_files_path', $this->folder, $key);
            wp_mkdir_p(dirname($path));
            file_put_contents($path, '%PDF-1.4');
            $m->setValue($this->o, $m->getValue($this->o) + [$key => [$this->folder, false]]);
            $rows[] = ['file_key' => $key, 'kind' => 'pdf', 'orig_name' => 'note.pdf', 'size' => 8];
            $keys[] = $this->made[] = $key;
        }
        return $rows;
    }
}

/* ------------------------------------------------------------------ the world */
$SAVED = ['o' => $wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name LIKE 'ews\\_%'", ARRAY_A)];
$EXTRA = ['leave_types', 'approval_workflows', 'approval_workflow_steps', 'company_calendar', 'employees', 'leave_limits', 'notifications', 'audit_log', 'employee_relationships'];
$ALL = new Lab($TABLES);
$L = $ALL;
$L->call('ensure_leave_schema');
$L->call('leave_files_store')->ensureSchema();
$L = new Lab($TABLES);   // with every table there now
$limits = new ReflectionMethod($L->call('services')->leaveLimits(), 'ensureSchema');
$limits->invoke($L->call('services')->leaveLimits());
$whole = new Lab(array_merge($TABLES, $EXTRA));
$KEEP = $whole->rows();
remove_filter('query', [$ALL, 'watch'], 10);
remove_filter('query', [$whole, 'watch'], 10);

$fatal = true;
register_shutdown_function(function () use (&$fatal) { if ($fatal) echo "LAB STOPPED\n"; });
try {
    foreach (['ews_feature_leave_return', 'ews_feature_leave_limits', 'ews_feature_leave_files', 'ews_feature_leave_holidays', 'ews_feature_office_minimum', 'ews_feature_week_lock', 'ews_feature_substitutes'] as $x) delete_option($x);
    update_option('ews_feature_my_approvals', 1); update_option('ews_feature_my_requests_leave', 1); update_option('ews_working_days', [0, 1, 2, 3, 4], false);
    foreach ($TABLES as $t) $wpdb->query("DELETE FROM {$p}ews_$t");
    foreach (['notifications', 'leave_limits'] as $t) $wpdb->query("DELETE FROM {$p}ews_$t");
    $user = function ($l) { $u = username_exists($l) ?: wp_create_user($l, $l . 'pass', "$l@example.com"); return (int) $u; };
    $U = ['emp' => $user('atomic0'), 'm1' => $user('atomic1'), 'm2' => $user('atomic2'), 'admin' => 1];
    $E = [];
    foreach (['emp', 'm1', 'm2'] as $i => $k) {
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name='atomic$i'");
        $wpdb->insert($p . 'ews_employees', ['name' => "Atomic $i", 'domain_name' => "atomic$i", 'email' => "atomic$i@example.com", 'wp_user_id' => $U[$k], 'active' => 1, 'attendance_enabled' => 1, 'department_id' => 0]);
        $E[$k] = (int) $wpdb->insert_id;
    }
    $mk = function ($name, $deduct) use ($wpdb, $p) { $wpdb->delete($p . 'ews_leave_types', ['name' => $name]); $wpdb->insert($p . 'ews_leave_types', ['name' => $name, 'annual_entitlement' => 30, 'deduct_balance' => $deduct, 'active' => 1, 'kind' => 'planned']); return (int) $wpdb->insert_id; };
    $T = $mk('Atomic', 1); $FREE = $mk('Atomic free', 0);
    $year = (int) gmdate('Y') + 1;
    $day = strtotime("first sunday of march $year");
    $D = function ($n) use ($day) { return gmdate('Y-m-d', $day + $n * 86400); };
    $wpdb->query($wpdb->prepare("DELETE FROM {$p}ews_company_calendar WHERE event_date BETWEEN %s AND %s", $D(0), $D(30)));
    $wf = (int) $wpdb->get_var("SELECT id FROM {$p}ews_approval_workflows WHERE workflow_key='vacation'");
    $levels = function ($n, $min = null) use ($wpdb, $p, $wf, $U) {
        $wpdb->query("DELETE FROM {$p}ews_approval_workflow_steps WHERE workflow_id=$wf");
        $wpdb->update($p . 'ews_approval_workflows', ['approval_mode' => $n ? 'LEVEL_' . $n : 'NONE', 'active' => $n ? 1 : 0], ['id' => $wf]);
        for ($i = 1; $i <= $n; $i++) $wpdb->insert($p . 'ews_approval_workflow_steps', ['workflow_id' => $wf, 'step_order' => $i, 'step_type' => 'APPROVAL', 'resolver_type' => 'SPECIFIC_USER', 'resolver_value' => (string) $U['m' . $i], 'min_amount' => $min, 'required' => 1, 'active' => 1]);
    };
    $as = function ($k) use ($U) { wp_set_current_user($U[$k]); };
    $emp = function () use ($L, $E) { return $L->call('people_employee', $E['emp']); };
    $type = function ($id) use ($wpdb, $p) { return $wpdb->get_row("SELECT * FROM {$p}ews_leave_types WHERE id=$id"); };
    $bal = function ($id) use ($L, $E, $year) { return $L->call('ensure_leave_balance', $E['emp'], $id, $year); };
    $as('emp');
    $bal($T); $bal($FREE);
    $L->base = $L->rows();
    $L->only = $only;
    $quiet = function (callable $f) use ($L) { try { return $f(); } catch (LabStop $e) { $L->stopped(); return $e->getMessage(); } };
    $newest = function () use ($wpdb, $p) { return (int) $wpdb->get_var("SELECT MAX(id) FROM {$p}ews_leave_requests"); };

    $ask = function ($t, $files = 0) use ($L, $emp, $type, $bal, $D, $as, $T) {
        return function (&$keys = []) use ($L, $emp, $type, $bal, $D, $as, $t, $files) {
            $as('emp');
            [$e, $ty, $b, $st] = $L->aside(function () use ($emp, $type, $bal, $t, $files, $L, &$keys) { return [$emp(), $type($t), $bal($t), $files ? $L->staged($keys, $files) : []]; });
            return $L->call('ews_with_lock', 'leave_emp_' . $e->id, function () use ($L, $e, $ty, $b, $st, $D) { $L->call('leave_request_create_locked', $e, $ty, $D(0), $D(4), 5.0, 'why', $b, $st); }, 'busy');
        };
    };
    $record = function () use ($L, $emp, $type, $bal, $D, $as, $T) {
        $as('admin');
        $on = (bool) get_option('ews_feature_leave_limits');
        $L->call('leave_limit_begin');
        $a = $L->aside(function () use ($emp, $type, $bal, $T, $D, $on) { return [$emp(), $type($T), $D(0), $D(4), 5.0, 'why', $bal($T), current_time('mysql'), 30.0, $on ? '' : null]; });
        if ((new ReflectionMethod('EWS_Manager_V31_1', 'leave_admin_record_locked'))->getParameters()[0]->getName() === 'wpdb') array_unshift($a, $GLOBALS['wpdb']);   // before 3.31.227
        return $L->call('ews_with_lock', 'leave_emp_' . $a[0]->id, function () use ($L, $a) { [$error] = $L->call('leave_admin_record_locked', ...$a); return $error === '' ? 'recorded' : $error; }, 'busy');
    };
    $waiting = function () use ($quiet, $ask, $T, $newest) { $quiet($ask($T)); return $newest(); };
    $approved = function () use ($quiet, $record, $newest) { $quiet($record); return $newest(); };
    $post = function (string $handler, string $nonce, array $fields, $who) use ($L, $as) {
        return function () use ($L, $as, $handler, $nonce, $fields, $who) {
            $as($who);
            $_POST = $_REQUEST = $fields + ['_wpnonce' => wp_create_nonce($nonce)];
            try { return $L->o->$handler(); } finally { $_POST = $_REQUEST = []; }
        };
    };
    $code = function ($r) { return is_array($r) ? ($r['code'] ?? '') . ' ' . ($r['outcome'] ?? '') : $r; };

    /* ------------------------------------------------------------------ the scenarios */
    foreach ([0, 1] as $on) {
        $on ? update_option('ews_feature_leave_limits', 1, true) : delete_option('ews_feature_leave_limits');
        if ($on) $wpdb->insert($p . 'ews_leave_limits', ['kind' => 'limit', 'name' => '', 'department_id' => 0, 'amount' => 90, 'unit' => 'percent', 'action' => 'stop']);
        $x = $on ? 'limits on: ' : 'limits off: ';
        $levels(0);
        $L->scenario($x . 'request, no levels', null, function () use ($ask, $T) { return $ask($T); }, true);
        $L->scenario($x . 'request that deducts nothing', null, function () use ($ask, $FREE) { return $ask($FREE); }, true);
        $L->scenario($x . 'request, no levels, 2 files', null, function () use ($ask, $T) { return $ask($T, 2); }, true, 2);
        $L->scenario($x . 'HR records', null, function () use ($record) { return $record; }, true);
        $levels(2);
        $L->scenario($x . 'request, 2 levels, 2 files', null, function () use ($ask, $T) { return $ask($T, 2); }, true, 2);
        $levels(1, 100);
        $L->scenario($x . 'request approved at once', null, function () use ($ask, $T) { return $ask($T); }, true);
    }
    delete_option('ews_feature_leave_limits');

    $decide = function ($who, $what) use ($L, $as, $code) { return function ($id) use ($L, $as, $who, $what, $code) { return function () use ($L, $as, $who, $what, $id, $code) { $as($who); return $code($L->o->leave_decide($id, $what, 'because', null)); }; }; };
    $hub = function ($cancel, $what) use ($L, $as) { return function ($id) use ($L, $as, $cancel, $what) { return function () use ($L, $as, $cancel, $what, $id) { $as('admin'); return $L->call('leave_admin_decide', $id, $cancel, $what); }; }; };
    $levels(2);
    $L->scenario('approve, first of 2 levels', $waiting, $decide('m1', 'approve'));
    $L->scenario('reject, first of 2 levels', $waiting, $decide('m1', 'reject'));
    $second = function () use ($waiting, $decide, $quiet) { $id = $waiting(); $quiet($decide('m1', 'approve')($id)); return $id; };
    $L->scenario('approve, last of 2 levels', $second, $decide('m2', 'approve'));
    $L->scenario('Requests page: approve a level', $waiting, $hub(false, 'approve'));
    $L->scenario('Requests page: approve the last level', $second, $hub(false, 'approve'));
    $withdraw = function ($id) use ($L, $as, $E) { return function () use ($L, $as, $id, $E) { $as('emp'); return $L->call('leave_withdraw', $id, $E['emp']); }; };
    $L->scenario('withdraw, with levels', $waiting, $withdraw);
    $levels(0);
    $L->scenario('approve, no levels', $waiting, $decide('admin', 'approve'));
    $L->scenario('reject, no levels', $waiting, $decide('admin', 'reject'));
    $L->scenario('Requests page: approve, no levels', $waiting, $hub(false, 'approve'));
    $L->scenario('Requests page: reject, no levels', $waiting, $hub(false, 'reject'));
    $L->scenario('withdraw, no levels', $waiting, $withdraw);
    $L->scenario('remove a file', function () use ($quiet, $ask, $T, $newest, $wpdb, $p) {
        update_option('ews_feature_leave_files', 1); $quiet($ask($T, 2)); $wpdb->query("UPDATE {$p}ews_leave_files SET leave_request_id=" . $newest()); return (int) $wpdb->get_var("SELECT MIN(id) FROM {$p}ews_leave_files");
    }, function ($id) use ($post) { return $post('leave_file_remove', 'ews_leave_file_remove_' . $id, ['file_id' => $id], 'emp'); }, true);

    foreach ([0, 1] as $return) {
        $return ? update_option('ews_feature_leave_return', 1) : delete_option('ews_feature_leave_return');
        $x = $return ? 'Leave return on: ' : 'Leave return off: ';
        foreach ([0, 1] as $n) {
            $levels($n);
            $y = $x . ($n ? 'a level, ' : 'no levels, ');
            $askBack = function ($id) use ($post) { return $post('leave_cancel_request', 'ews_leave_cancel', ['request_id' => $id, 'lr_mode' => 'all'], 'emp'); };
            $asked = function () use ($approved, $askBack, $quiet) { $id = $approved(); $quiet($askBack($id)); return $id; };
            if ($n || $return) $L->scenario($y . 'ask to cancel', $approved, $askBack);   // else one statement, no transaction
            $round = function ($id) use ($wpdb, $p, $return) { return $return ? (int) $wpdb->get_var("SELECT MAX(id) FROM {$p}ews_leave_changes WHERE leave_request_id=$id") : null; };
            foreach (['approve', 'reject'] as $what) {
                $L->scenario($y . $what . ' a cancellation', $asked, function ($id) use ($L, $as, $what, $round, $n, $code) {
                    $r = $round($id);
                    return function () use ($L, $as, $id, $what, $r, $n, $code) { $as($n ? 'm1' : 'admin'); return $code($L->o->leave_cancel_decide($id, $what, 'because', null, $r)); };
                });
            }
            $L->scenario($y . 'Requests page: approve a cancellation', $asked, function ($id) use ($hub, $round) {
                $r = $round($id); $f = $hub(true, 'approve')($id);
                return function () use ($f, $r) { $_POST['round'] = $r; try { return $f(); } finally { $_POST = []; } };
            });
            $L->scenario($y . 'withdraw a cancellation', $asked, function ($id) use ($L, $as, $E) { return function () use ($L, $as, $E, $id) { $as('emp'); return $L->call('leave_cancel_withdraw', $id, $E['emp']); }; });
            if ($return) $L->scenario($y . 'HR records back at work', $asked, function ($id) use ($L, $as, $emp, $D) {
                return function () use ($L, $as, $emp, $D, $id) {
                    $as('admin'); $s = $L->call('services')->leaveReturns(); [$v, $e] = $L->aside(function () use ($s, $L, $id, $D, $emp) { return [$s->preview($L->call('leave_request_row', $id), $D(2)), $emp()]; });
                    return $s->recordReturn($id, $e, $D(2), 'back', current_time('mysql'), (string) $v['effective'], (int) $v['days'])['result'];
                };
            });
        }
    }
    $levels(0);
    $L->scenario('put a day back to leave', function () use ($approved, $wpdb, $p, $D, $E) {
        $id = $approved(); $wpdb->update($p . 'ews_schedule', ['status' => 'Office'], ['employee_id' => $E['emp'], 'work_date' => $D(1)]);
        return (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ews_leave_schedule_snapshots WHERE leave_request_id=%d AND work_date=%s", $id, $D(1)));
    }, function ($snap) use ($L, $as) { return function () use ($L, $as, $snap) { $as('admin'); return $L->call('services')->leaveReturns()->putBackDay($snap); }; });
    $L->scenario('company holidays given back', function () use ($approved, $wpdb, $p, $D) {
        $wpdb->query("DELETE FROM {$p}ews_company_calendar WHERE title='Atomic day'"); $id = $approved();
        foreach ([1, 2] as $n) $wpdb->insert($p . 'ews_company_calendar', ['event_date' => $D($n), 'title' => 'Atomic day', 'event_type' => 'general_leave', 'active' => 1]);
        update_option('ews_feature_leave_holidays', 1); return $id;
    }, function ($id) use ($L, $as) { return function () use ($L, $as, $id) { $as('admin'); return $L->call('services')->leaveHolidays()->giveBack([$id]); }; });
    foreach (['approve', 'reject'] as $what) $L->scenario('old vacation table: ' . $what, function () use ($wpdb, $p, $E, $D) {
        $wpdb->insert($p . 'ews_vacation_requests', ['employee_id' => $E['emp'], 'start_date' => $D(7), 'end_date' => $D(9), 'requested_days' => 3, 'status' => 'Pending', 'requested_by' => 1]); return (int) $wpdb->insert_id;
    }, function ($id) use ($L, $as, $what) { return function () use ($L, $as, $id, $what) { $as('admin'); return $L->call('legacy_vacation_admin_decide', $id, $what); }; });
    $fatal = false;
} catch (Throwable $e) {
    echo 'LAB ERROR ', $e->getMessage(), ' ', $e->getFile(), ':', $e->getLine(), "\n", $e->getTraceAsString(), "\n";
} finally {
    $whole->restore($KEEP);
    foreach ($L->made as $key) $L->call('private_files_delete', $L->folder, $key);
    $side = $whole->side;
    $side->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ews\\_%'");
    foreach ($SAVED['o'] as $r) $side->query("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES ('" . implode("','", array_map([$side, 'real_escape_string'], $r)) . "')");
    wp_cache_flush();
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach (['atomic0', 'atomic1', 'atomic2'] as $l) if ($u = username_exists($l)) wp_delete_user($u);
}
echo "LAB DONE\n";
flush();
posix_kill(getmypid(), SIGKILL);   // the jobs that thousands of tries left for the end of the request are not wanted
