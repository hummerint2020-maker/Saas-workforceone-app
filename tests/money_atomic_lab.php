<?php
/**
 * The lab of "advances and payroll are saved whole or not at all" (3.31.231, docs/tasks/money-atomic.md §5). Run by tests/e2e_money_atomic.py, never part of
 * the plugin:  wp eval-file tests/money_atomic_lab.php [only-these-scenarios (a regex)]
 * The engine (every fault at every statement): tests/atomic_lab.php. After every try the rules of money below are asked on another connection.
 */
require_once __DIR__ . '/atomic_lab.php';
global $wpdb;
$only = $args[0] ?? '';
$p = $wpdb->prefix;
$wpdb->suppress_errors(true);
$TABLES = ['salary_advances', 'advance_instalments', 'approval_requests', 'approval_steps', 'pay_adjustments', 'payroll_runs', 'payslips', 'pay_rates', 'attendance_corrections', 'approval_workflows', 'approval_workflow_steps'];
$EXTRA = ['employees', 'time_logs', 'schedule', 'notifications', 'audit_log', 'employee_relationships', 'company_calendar', 'leave_requests', 'leave_schedule_snapshots'];

/* ------------------------------------------------------------------ the world */
$SAVED = $wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name LIKE 'ews\\_%'", ARRAY_A);
$LAB = ['', '/(?:adv|payroll)_error=(?:save|not_saved|reopen_save|unread|approval|busy)$|^\'(?:save|not_saved|reopen_save|unread)\'$/'];
update_option('ews_feature_advances', 1);
$first = new Lab($TABLES, ...$LAB);
foreach (['ensure_advances_schema', 'ensure_payroll_schema'] as $f) $first->call($f);
remove_filter('query', [$first, 'watch'], 10);
$L = new Lab($TABLES, ...$LAB);
$whole = new Lab(array_merge($TABLES, $EXTRA));
$KEEP = $whole->rows();
remove_filter('query', [$whole, 'watch'], 10);

/** What must be true of the money in the tables, whatever happened. */
$RULES = function (mysqli $db) use ($p) {
    $all = function ($q) use ($db) { return $db->query($q)->fetch_all(MYSQLI_ASSOC); };
    $bad = [];
    $runs = array_column($all("SELECT * FROM {$p}ews_payroll_runs"), null, 'id');
    $slips = $all("SELECT * FROM {$p}ews_payslips");
    $n = $net = $on = $closed = $added = [];
    foreach ($runs as $r) $closed[$r['month']] = 1;
    foreach ($slips as $s) {
        if (!isset($runs[$s['run_id']])) { $bad[] = 'a payslip of no month'; continue; }
        $n[$s['run_id']] = ($n[$s['run_id']] ?? 0) + 1;
        $net[$s['run_id']] = ($net[$s['run_id']] ?? 0) + (float) $s['net'];
        $pay = json_decode($s['data'], true)['pay'];
        foreach (array_merge($pay['manual']['items'], $pay['bonuses']['items']) as $i) {
            foreach (array_merge([$i['instalment_id'] ?? 0], $i['instalment_ids'] ?? []) as $x) if ($x) $on[$x] = $s['run_id'];
            if (!empty($i['id'])) $added[$i['id']] = 1;
        }
    }
    foreach ($runs as $id => $r) if ((int) $r['employees'] !== ($n[$id] ?? 0) || abs((float) $r['total_net'] - ($net[$id] ?? 0)) > 0.01) $bad[] = 'a closed month without all its payslips';
    $sum = $count = [];
    foreach ($all("SELECT * FROM {$p}ews_advance_instalments") as $i) {
        if ((int) $i['taken_run_id'] !== (int) ($on[$i['id']] ?? 0)) $bad[] = 'an instalment taken without a payslip, or on one and not taken';
        $sum[$i['advance_id']] = ($sum[$i['advance_id']] ?? 0) + (float) $i['amount'];
        $count[$i['advance_id']] = ($count[$i['advance_id']] ?? 0) + 1;
    }
    $ar = [];
    foreach ($all("SELECT * FROM {$p}ews_approval_requests WHERE entity_type='salary_advance'") as $a) $ar[$a['entity_id']] = $a['status'];
    $adv = array_column($all("SELECT * FROM {$p}ews_salary_advances"), null, 'id');
    foreach ($adv as $id => $a) {
        if ($a['status'] === 'Paid' ? abs(($sum[$id] ?? 0) - (float) $a['amount']) > 0.01 || $count[$id] !== (int) $a['instalments'] : isset($count[$id])) $bad[] = 'the instalments are not those of the advance (' . $a['status'] . ')';
        $s = $ar[$id] ?? 'none';
        $is = ['Pending' => in_array($s, ['PENDING', 'IN_PROGRESS', 'WAITING'], true) || strpos($s, 'LEVEL') !== false, 'Approved' => $s === 'APPROVED', 'Paid' => $s === 'APPROVED', 'Rejected' => $s === 'REJECTED', 'Cancelled' => $s === 'CANCELLED'][$a['status']];
        if (!$is) $bad[] = 'the advance is ' . $a['status'] . ' and its approval ' . $s;
    }
    foreach ($ar as $id => $s) if (!isset($adv[$id])) $bad[] = 'an approval of no advance';
    foreach ($all("SELECT * FROM {$p}ews_pay_adjustments") as $a) {
        if (preg_match('/\(closed month (\d{4}-\d\d)\)$/', $a['reason'], $m) && !isset($closed[$m[1]])) $bad[] = 'carried from a month that is open';
        if (isset($closed[$a['month']]) && !isset($added[$a['id']])) $bad[] = 'an adjustment of a closed month on no payslip';
    }
    return array_values(array_unique($bad));
};

$fatal = true;
register_shutdown_function(function () use (&$fatal) { if ($fatal) echo "LAB STOPPED\n"; });
try {
    foreach (['ews_payroll_day_divisor', 'ews_payroll_day_base', 'ews_payroll_absence_days', 'ews_payroll_max_deduction_days', 'ews_payroll_late_mode', 'ews_payroll_employee_view', 'ews_advance_settings', 'ews_feature_breaks', 'ews_feature_substitutes', 'ews_feature_whatsapp'] as $x) delete_option($x);
    update_option('ews_feature_advances', 1); update_option('ews_feature_my_approvals', 1); update_option('ews_payroll_overtime_rate', 1.5, false); update_option('ews_working_days', [0, 1, 2, 3, 4], false);
    foreach (array_diff($TABLES, ['approval_workflows', 'approval_workflow_steps']) as $t) $wpdb->query("DELETE FROM {$p}ews_$t");
    foreach (['notifications', 'time_logs', 'schedule'] as $t) $wpdb->query("DELETE FROM {$p}ews_$t");
    $wpdb->query("UPDATE {$p}ews_employees SET active=0,last_working_day=NULL");
    $user = function ($l) { return (int) (username_exists($l) ?: wp_create_user($l, $l . 'pass', "$l@example.com")); };
    $U = ['emp' => $user('money0'), 'm1' => $user('money1'), 'm2' => $user('money2'), 'admin' => 1];
    $E = [];
    $now = strtotime(current_time('Y-m') . '-01');
    $M = function ($n) use ($now) { return gmdate('Y-m', strtotime("$n month", $now)); };   // $M(-1) = last month
    foreach (['emp', 'm1', 'm2'] as $i => $k) {
        $wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name='money$i'");
        $wpdb->insert($p . 'ews_employees', ['name' => "Money $i", 'domain_name' => "money$i", 'email' => "money$i@example.com", 'wp_user_id' => $U[$k], 'active' => 1, 'attendance_enabled' => $i ? 0 : 1, 'department_id' => 0, 'hire_date' => '2020-01-01']);
        $E[$k] = (int) $wpdb->insert_id;
        $wpdb->insert($p . 'ews_pay_rates', ['employee_id' => $E[$k], 'effective_from' => '2020-01-01', 'basic' => 9000 + 1000 * $i, 'allowances' => '[]', 'note' => '', 'created_by' => 1, 'created_at' => '2020-01-01 00:00:00']);
    }
    for ($d = strtotime($M(-3) . '-01'); $d < $now; $d += 86400) if ((int) gmdate('w', $d) <= 4) foreach (['sign_in' => '08:00:00', 'sign_out' => '16:00:00'] as $ev => $h) {
        $wpdb->insert($p . 'ews_time_logs', ['employee_id' => $E['emp'], 'user_id' => $U['emp'], 'work_date' => gmdate('Y-m-d', $d), 'event_type' => $ev, 'event_at' => gmdate('Y-m-d', $d) . ' ' . $h, 'scheduled_status' => 'Office', 'location_status' => 'office']);
    }
    $wf = function () use ($wpdb, $p) { return (int) $wpdb->get_var("SELECT id FROM {$p}ews_approval_workflows WHERE workflow_key='salary_advance'"); };
    $L->call('advance_workflow_ready');
    $levels = function ($n, $min = null) use ($wpdb, $p, $wf, $U) {   // a path of the company's own, never the default one
        $wpdb->query("DELETE FROM {$p}ews_approval_workflow_steps WHERE workflow_id=" . $wf());
        $wpdb->update($p . 'ews_approval_workflows', ['approval_mode' => 'LEVEL_' . $n, 'active' => 1], ['id' => $wf()]);
        for ($i = 1; $i <= $n; $i++) $wpdb->insert($p . 'ews_approval_workflow_steps', ['workflow_id' => $wf(), 'step_order' => $i, 'step_type' => 'APPROVAL', 'resolver_type' => 'SPECIFIC_USER', 'resolver_value' => (string) $U['m' . $i], 'min_amount' => $min, 'required' => 1, 'active' => 1]);
    };
    $as = function ($k) use ($U) { wp_set_current_user($U[$k]); };
    $quiet = function (callable $f) use ($L) { try { return $f(); } catch (LabStop $e) { $L->stopped(); return $e->getMessage(); } };
    $post = function (string $handler, string $nonce, array $fields, $who = 'admin') use ($L, $as) {
        return function () use ($L, $as, $handler, $nonce, $fields, $who) {
            $as($who);
            $_POST = $_REQUEST = $fields + ['_wpnonce' => wp_create_nonce($nonce)];
            try { return $L->o->$handler(); } finally { $_POST = $_REQUEST = []; }
        };
    };
    $max = function ($t) use ($wpdb, $p) { return (int) $wpdb->get_var("SELECT MAX(id) FROM {$p}ews_$t"); };
    $L->base = $L->rows();
    $L->only = $only;
    $L->users = array_values($U);
    $L->strict = true;
    $L->rules = $RULES;
    $L->settings = true;
    $L->refs = ['advance_id' => 'salary_advances', 'run_id' => 'payroll_runs', 'taken_run_id' => 'payroll_runs', 'approval_request_id' => 'approval_requests', 'workflow_id' => 'approval_workflows'];
    $path = function ($n, $min = null) use ($L, $levels) { $L->restore($L->base); $levels($n, $min); $L->base = $L->rows(); };

    /* ------------------------------------------------------------------ advances */
    $ask = $post('advance_request_create', 'ews_advance_request_create', ['amount' => '900', 'instalments' => 3, 'reason' => 'car'], 'emp');
    $path(1);
    $L->scenario('ask, 1 level', null, function () use ($ask) { return $ask; }, true);
    $path(2);
    $L->scenario('ask, 2 levels', null, function () use ($ask) { return $ask; }, true);
    $path(1, 5000);
    $L->scenario('ask, approved at once', null, function () use ($ask) { return $ask; }, true);
    // The first one ever: the plugin saves the default path first, in a transaction of its own, which stays.
    $all = $L->tables;
    $L->tables = array_values(array_diff($all, [$p . 'ews_approval_workflows', $p . 'ews_approval_workflow_steps']));
    $none = $L->base;
    $L->base = array_intersect_key($none, array_flip($L->tables));
    $never = function () use ($wpdb, $p, $wf) { $wpdb->query("DELETE FROM {$p}ews_approval_workflow_steps WHERE workflow_id=" . $wf()); $wpdb->update($p . 'ews_approval_workflows', ['approval_mode' => 'NONE', 'active' => 0], ['id' => $wf()]); };
    $L->ends = 2;
    $L->scenario('ask, the first one ever', null, function () use ($ask, $never, $L) { return function () use ($ask, $never, $L) { $L->aside($never); return $ask(); }; }, true);
    $L->ends = 1;
    $L->tables = $all; $L->base = $none;
    $path(2);
    $waiting = function () use ($quiet, $ask, $max) { $quiet($ask); return $max('salary_advances'); };
    $decide = function ($who, $what) use ($post) { return function ($id) use ($post, $who, $what) { return $post('advance_respond', 'ews_advance_respond', ['advance_id' => $id, 'decision' => $what, 'approval_note' => 'because', 'note' => 'because'], $who); }; };
    $second = function () use ($waiting, $decide, $quiet) { $id = $waiting(); $quiet($decide('m1', 'approve')($id)); return $id; };
    foreach (['approve', 'reject'] as $what) {
        $L->scenario("$what, first of 2 levels", $waiting, $decide('m1', $what));
        $L->scenario("$what, last of 2 levels", $second, $decide('m2', $what));
    }
    $L->scenario('withdraw', $waiting, function ($id) use ($L, $as, $E) { return function () use ($L, $as, $id, $E) { $as('emp'); return $L->call('advance_withdraw', $id, $E['emp']); }; }, true);
    $approved = function ($n) use ($second, $decide, $quiet, $wpdb, $p) { return function () use ($second, $decide, $quiet, $wpdb, $p, $n) { $id = $second(); $quiet($decide('m2', 'approve')($id)); $wpdb->update($p . 'ews_salary_advances', ['instalments' => $n], ['id' => $id]); return $id; }; };
    $pay = function ($on) use ($post) { return function ($id) use ($post, $on) { return $post('advance_paid', 'ews_advance_paid_' . $id, ['advance_id' => $id, 'paid_on' => $on, 'paid_method' => 'cash', 'paid_note' => 'x']); }; };
    foreach ([1, 3] as $n) $L->scenario("record as paid, $n month(s)", $approved($n), $pay(current_time('Y-m-d')), true);
    $paid = function ($months, $on) use ($approved, $pay, $quiet, $max) { return function () use ($approved, $pay, $quiet, $months, $on) { $id = $approved($months)(); $quiet($pay($on)($id)); return $id; }; };
    $L->scenario('move an instalment', $paid(3, current_time('Y-m-d')), function ($id) use ($post, $wpdb, $p) { $i = (int) $wpdb->get_var("SELECT MIN(id) FROM {$p}ews_advance_instalments WHERE advance_id=$id"); return $post('advance_move', 'ews_advance_move_' . $i, ['instalment_id' => $i]); }, true);

    /* ------------------------------------------------------------------ payroll */
    $close = function ($month) use ($post) { return $post('payroll_close', 'ews_payroll_close', ['month' => $month]); };
    $reopen = function ($month) use ($post) { return $post('payroll_reopen', 'ews_payroll_reopen', ['month' => $month]); };
    $do = function ($act) { return function () use ($act) { return $act; }; };
    $L->scenario('close a month', null, $do($close($M(-1))), true);
    update_option('ews_payroll_employee_view', 1, false);
    $L->scenario('close a month, employees see their pay', null, $do($close($M(-1))), true);
    delete_option('ews_payroll_employee_view');
    $L->scenario('close a month with an instalment', $paid(3, $M(-2) . '-10'), $do($close($M(-1))), true);
    $L->scenario('close a month with a late instalment too', $paid(3, $M(-3) . '-10'), $do($close($M(-1))), true);
    $L->scenario('close the last month of someone who left', function () use ($paid, $M, $wpdb, $p, $E) { $paid(3, $M(-2) . '-10')(); $wpdb->update($p . 'ews_employees', ['active' => 0, 'last_working_day' => $M(-1) . '-20'], ['id' => $E['emp']]); }, $do($close($M(-1))), true);
    $wpdb->update($p . 'ews_employees', ['active' => 1, 'last_working_day' => null], ['id' => $E['emp']]);
    $closed = function ($month, $before = null) use ($quiet, $close) { return function () use ($quiet, $close, $month, $before) { if ($before) $before(); return $quiet($close($month)); }; };
    $L->scenario('reopen a month', $closed($M(-1)), $do($reopen($M(-1))), true);
    $L->scenario('reopen a month with an instalment', $closed($M(-1), $paid(3, $M(-2) . '-10')), $do($reopen($M(-1))), true);
    $L->scenario('reopen it with advances switched off since', $closed($M(-1), $paid(3, $M(-2) . '-10')), function () use ($reopen, $M, $L) { return function () use ($reopen, $M, $L) { $L->aside(function () { update_option('ews_feature_advances', 0); }); try { return $reopen($M(-1))(); } finally { $L->aside(function () { update_option('ews_feature_advances', 1); }); } }; }, true);
    // Two corrections of the closed month: one carried to each of the later ones; and one whose difference could not be carried.
    $carried = function ($to) use ($wpdb, $p, $E, $M, $quiet, $close) {
        return function () use ($wpdb, $p, $E, $M, $quiet, $close, $to) {
            $quiet($close($M(-3)));
            foreach ($to as $i => $month) {
                $day = $M(-3) . '-0' . ($i + 3);
                $wpdb->insert($p . 'ews_attendance_corrections', ['employee_id' => $E['emp'], 'work_date' => $day, 'type' => 'time', 'target' => 'sign_in', 'reason' => 'x', 'status' => 'approved', 'source' => 'hr', 'requested_by' => 1, 'requested_at' => $day . ' 10:00:00', 'payroll_note' => $month === '' ? 'NOT CARRIED: x' : $month . ' +100.00']);
                $c = (int) $wpdb->insert_id;
                if ($month !== '') $wpdb->insert($p . 'ews_pay_adjustments', ['employee_id' => $E['emp'], 'month' => $month, 'kind' => 'bonus', 'amount' => 100, 'reason' => "Attendance correction #$c for $day (closed month " . $M(-3) . ')', 'created_by' => 1, 'created_at' => current_time('mysql')]);
            }
        };
    };
    $L->scenario('reopen a month whose corrections were carried', $carried([$M(-2), $M(-1), '']), $do($reopen($M(-3))), true);
    $fields = ['employee_id' => $E['emp'], 'month' => $M(-1), 'kind' => 'bonus', 'amount' => '500', 'reason' => 'Project'];
    $L->scenario('add a bonus', null, $do($post('payroll_adjust_save', 'ews_payroll_adjust_save', $fields)), true);
    $L->scenario('remove a bonus', function () use ($post, $fields, $quiet, $max) { $quiet($post('payroll_adjust_save', 'ews_payroll_adjust_save', $fields)); return $max('pay_adjustments'); }, function ($id) use ($post) { return $post('payroll_adjust_delete', 'ews_payroll_adjust_delete', ['adjustment_id' => $id]); }, true);
    $rate = $post('payroll_rate_save', 'ews_payroll_rate_save', ['employee_id' => $E['emp'], 'effective_from' => $M(0) . '-01', 'basic' => '12000', 'note' => 'raise', 'allowance_name' => ['Transport'], 'allowance_amount' => ['500']]);
    $L->scenario('a new salary', null, $do($rate), true);
    $L->scenario('remove a salary', function () use ($rate, $quiet, $max) { $quiet($rate); return $max('pay_rates'); }, function ($id) use ($post) { return $post('payroll_rate_delete', 'ews_payroll_rate_delete', ['rate_id' => $id]); }, true);

    /* ------------------------------------------------------------------ the payroll rules: ten settings, all of them or none */
    $L->options = ['ews_payroll_absence_days', 'ews_payroll_currency', 'ews_payroll_day_base', 'ews_payroll_day_divisor', 'ews_payroll_employee_view', 'ews_payroll_late_mode', 'ews_payroll_late_tiers', 'ews_payroll_max_deduction_days', 'ews_payroll_overtime_rate', 'ews_payroll_overtime_rate_off'];
    $rules = function ($n) use ($post) { return $post('payroll_rules_save', 'ews_payroll_rules_save', ['currency' => $n ? 'USD' : 'EGP', 'day_divisor' => 22 + $n, 'day_base' => $n ? 'basic' : 'gross', 'absence_days' => 1 + $n, 'overtime_rate' => 1.5 + $n,
        'overtime_rate_off' => 2 + $n, 'max_deduction_days' => 3 + $n, 'late_mode' => 'minute'] + ($n ? ['employee_view' => 1] : [])); };
    $none = function () use ($L) { foreach ($L->options as $x) delete_option($x); };
    $L->scenario('save the payroll rules, the first time', $none, $do($rules(0)), true);
    $L->scenario('save the payroll rules', function () use ($rules, $quiet) { $quiet($rules(0)); }, $do($rules(1)), true);
    $L->options = [];
    foreach (['ews_payroll_absence_days', 'ews_payroll_currency', 'ews_payroll_day_base', 'ews_payroll_day_divisor', 'ews_payroll_employee_view', 'ews_payroll_late_mode', 'ews_payroll_late_tiers', 'ews_payroll_max_deduction_days', 'ews_payroll_overtime_rate_off'] as $x) delete_option($x);
    update_option('ews_payroll_overtime_rate', 1.5, false);

    /* ------------------------------------------------------------------ a large company */
    $rows = [];
    for ($i = 0; $i < 300; $i++) $rows[] = "('Many $i','many$i','many$i@example.com',1,0,'2020-01-01')";
    $wpdb->query("INSERT INTO {$p}ews_employees (name,domain_name,email,active,attendance_enabled,hire_date) VALUES " . implode(',', $rows));
    $wpdb->query("INSERT INTO {$p}ews_pay_rates (employee_id,effective_from,basic,allowances,note,created_by) SELECT id,'2020-01-01',7000,'[]','',1 FROM {$p}ews_employees WHERE domain_name LIKE 'many%'");
    $L->restore(array_diff_key($L->base, [$p . 'ews_pay_rates' => 1]));
    $L->base = $L->rows();
    $n = 0;
    $L->only_at = function ($sql, $at, $last, $fault) use (&$n, $p) {
        if (strpos($sql, "INSERT INTO `{$p}ews_payslips`") === 0) return in_array(intdiv($n++, 3), [0, 150, 302], true);
        return $at === $last || strpos($sql, 'SELECT COUNT(*) FROM `' . $p . 'ews_payslips`') === 0 || strpos($sql, "UPDATE {$p}ews_advance_instalments") === 0;
    };
    $L->scenario('close a month of 303 people', $paid(3, $M(-2) . '-10'), $do($close($M(-1))), true);
    $L->only_at = null;
    $fatal = false;
} catch (Throwable $e) {
    echo 'LAB ERROR ', $e->getMessage(), ' ', $e->getFile(), ':', $e->getLine(), "\n", $e->getTraceAsString(), "\n";
} finally {
    $whole->restore($KEEP);
    $side = $whole->side;
    $side->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ews\\_%'");
    foreach ($SAVED as $r) $side->query("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES ('" . implode("','", array_map([$side, 'real_escape_string'], $r)) . "')");
    wp_cache_flush();
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach (['money0', 'money1', 'money2'] as $l) if ($u = username_exists($l)) wp_delete_user($u);
}
echo "LAB DONE\n";
flush();
posix_kill(getmypid(), SIGKILL);   // the jobs that thousands of tries left for the end of the request are not wanted
