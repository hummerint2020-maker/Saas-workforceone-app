<?php
/**
 * Data for tests/e2e_requests_waiting.py and tests/requests_waiting_browser.js (3.31.202): one request of emp1's in every state My
 * requests, waiting first has to show, with their approvals as the engine stores them. Wipes emp1's requests; never run on a real site.
 * Prints JSON: ids by name. Usage: wp eval-file tests/requests_waiting_seed.php (after tests/e2e_setup.php; env S = its state dir)
 */
if (!defined('ABSPATH')) exit;
global $wpdb;
$p = $wpdb->prefix;
$o = new EWS_Manager_V31_1();
foreach (['ensure_leave_schema', 'ensure_overtime_schema', 'ensure_corrections_schema_once', 'ensure_swap_schema', 'ensure_approval_schema'] as $m) if (method_exists($o, $m)) { $r = new ReflectionMethod($o, $m); $r->setAccessible(true); $r->invoke($o); }
foreach (['advances', 'hr_letters'] as $f) update_option('ews_feature_' . $f, 1, false);
foreach (['advances_tables', 'hr_letters_enabled'] as $m) if (method_exists($o, $m)) { $r = new ReflectionMethod($o, $m); $r->setAccessible(true); $r->invoke($o); }
$eid = (int) json_decode(file_get_contents(getenv('S') . '/ids.json'))->eid;
$today = current_time('Y-m-d');
$day = static function (int $n, string $t = '') use ($today) { return gmdate('Y-m-d', strtotime($today . ' ' . ($n >= 0 ? '+' : '') . $n . ' days')) . ($t !== '' ? ' ' . $t : ''); };
foreach (['ews_leave_requests', 'ews_leave_balances', 'ews_overtime_requests', 'ews_early_leave_requests', 'ews_attendance_corrections', 'ews_schedule_swaps', 'ews_salary_advances', 'ews_advance_instalments', 'ews_hr_letters',
    'ews_approval_requests', 'ews_approval_steps', 'ews_schedule_change_requests', 'ews_schedule_change_days', 'ews_leave_changes'] as $t) if ($wpdb->get_var("SHOW TABLES LIKE '{$p}$t'")) $wpdb->query("DELETE FROM {$p}$t");
$wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'rw%'");
$people = [];
foreach (['mona' => 'Mona Adel', 'nour' => 'Nour Hany', 'karim' => 'Karim Adel'] as $k => $name) {
    $uid = username_exists('rw' . $k) ?: wp_create_user('rw' . $k, 'rw' . $k . 'pass', 'rw' . $k . '@example.com');
    $wpdb->insert($p . 'ews_employees', ['name' => $name, 'domain_name' => 'rw' . $k, 'email' => 'rw' . $k . '@example.com', 'wp_user_id' => $uid, 'active' => 1, 'attendance_enabled' => 1]);
    $people[$k] = ['id' => (int) $wpdb->insert_id, 'uid' => (int) $uid];
}
$wf = [];
foreach ($wpdb->get_results("SELECT id,workflow_key FROM {$p}ews_approval_workflows") as $w) $wf[$w->workflow_key] = (int) $w->id;
$wpdb->update($p . 'ews_approval_workflows', ['approval_mode' => 'LEVEL_2', 'active' => 1], ['workflow_key' => 'shift_swap']);
/** steps: [who, resolver, status, since or decided] */
$approve = static function (string $key, string $entity, int $id, string $status, array $steps, string $created) use ($wpdb, $p, $wf, $eid, $people) {
    $wpdb->insert($p . 'ews_approval_requests', ['workflow_id' => $wf[$key] ?? 0, 'entity_type' => $entity, 'entity_id' => $id, 'requester_employee_id' => $eid, 'status' => $status, 'current_step' => 1, 'created_at' => $created]);
    $ar = (int) $wpdb->insert_id;
    foreach ($steps as $i => [$who, $resolver, $st, $at]) $wpdb->insert($p . 'ews_approval_steps', ['approval_request_id' => $ar, 'step_order' => $i + 1, 'resolver_type' => $resolver, 'approver_wp_user_id' => $who ? $people[$who]['uid'] : 0, 'status' => $st]
        + ($st === 'PENDING' ? ['pending_since' => $at] : ($at !== '' ? ['acted_at' => $at, 'acted_by_wp_user_id' => $who ? $people[$who]['uid'] : 0] : [])));
};
$types = [];
foreach (['Annual Leave' => 21, 'Casual Leave' => 6] as $n => $ent) {
    $t = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$p}ews_leave_types WHERE name=%s", $n));
    if (!$t) { $wpdb->insert($p . 'ews_leave_types', ['name' => $n, 'active' => 1]); $t = (int) $wpdb->insert_id; }
    $wpdb->update($p . 'ews_leave_types', ['active' => 1, 'deduct_balance' => 1, 'annual_entitlement' => $ent], ['id' => $t]);
    $wpdb->insert($p . 'ews_leave_balances', ['employee_id' => $eid, 'leave_type_id' => $t, 'leave_year' => (int) substr($today, 0, 4), 'entitlement' => $ent, 'used' => 2, 'pending' => 0]);
    $types[$n] = $t;
}
$leave = static function (string $type, int $from, int $to, string $status, string $sent, array $x = []) use ($wpdb, $p, $eid, $types, $day) {
    $wpdb->insert($p . 'ews_leave_requests', $x + ['employee_id' => $eid, 'leave_type_id' => $types[$type], 'start_date' => $day($from), 'end_date' => $day($to), 'requested_days' => $to - $from + 1, 'status' => $status, 'requested_at' => $sent, 'reason' => 'x']);
    return (int) $wpdb->insert_id;
};
$ids = ['eid' => $eid];
// waiting
$ids['leave'] = $leave('Annual Leave', 6, 8, 'Pending', $day(-1, '10:12:00'));
$approve('vacation', 'leave', $ids['leave'], 'PENDING', [['mona', 'SUPERVISOR', 'APPROVED', $day(-1, '14:05:00')], ['nour', 'HR', 'PENDING', $day(-1, '14:05:00')]], $day(-1, '10:12:00'));
$ids['old'] = $leave('Annual Leave', 40, 41, 'Pending', $day(-150, '09:00:00'));   // asked long ago, still waiting: on top, and late
$approve('vacation', 'leave', $ids['old'], 'PENDING', [['mona', 'SUPERVISOR', 'PENDING', $day(-150, '09:00:00')]], $day(-150, '09:00:00'));
$ids['cancel'] = $leave('Casual Leave', 20, 21, 'Approved', $day(-30, '08:00:00'), ['cancellation_status' => 'Pending', 'reviewed_at' => $day(-29, '08:00:00')]);
$wpdb->insert($p . 'ews_overtime_requests', ['employee_id' => $eid, 'overtime_date' => $day(-5), 'start_time' => '17:00:00', 'end_time' => '19:30:00', 'requested_minutes' => 150, 'status' => 'Pending', 'requested_by' => 1, 'requested_at' => $day(0, '00:00:01')]);
$ids['overtime'] = (int) $wpdb->insert_id;
$approve('overtime', 'overtime_request', $ids['overtime'], 'PENDING', [['mona', 'SUPERVISOR', 'PENDING', $day(0, '00:00:01')]], $day(0, '00:00:01'));
$wpdb->insert($p . 'ews_early_leave_requests', ['employee_id' => $eid, 'work_date' => $day(1), 'leave_minutes' => 90, 'status' => 'Pending', 'requested_by' => 1, 'requested_at' => $day(-3, '09:00:00')]);
$ids['early'] = (int) $wpdb->insert_id;
$wpdb->insert($p . 'ews_schedule_swaps', ['requester_employee_id' => $eid, 'target_employee_id' => $people['karim']['id'], 'work_date' => $day(4), 'requester_status' => 'Office', 'target_status' => 'WFH', 'status' => 'Pending', 'requested_by' => 1, 'created_at' => $day(-2, '16:40:00')]);
$ids['swap'] = (int) $wpdb->insert_id;
$wpdb->insert($p . 'ews_attendance_corrections', ['employee_id' => $eid, 'work_date' => $day(-6), 'type' => 'out', 'sign_out_at' => $day(-6, '17:05:00'), 'reason' => 'x', 'status' => 'pending_hr', 'requested_by' => 1, 'requested_at' => $day(-5, '09:00:00')]);
$ids['correction'] = (int) $wpdb->insert_id;
$approve('attendance_correction', 'attendance_correction', $ids['correction'], 'APPROVED', [['mona', 'SUPERVISOR', 'APPROVED', $day(-4, '10:00:00')]], $day(-5, '09:00:00'));
// letters: ready 13 days ago (in "Ready for you"), 14 days ago (History), one to collect
$letter = static function (string $label, string $status, int $issued, string $note = '') use ($wpdb, $p, $eid, $day) {
    $wpdb->insert($p . 'ews_hr_letters', ['employee_id' => $eid, 'requested_by' => 1, 'source' => 'employee', 'type_key' => 'salary', 'type_label' => $label, 'addressee' => 'Banque Misr', 'language' => 'en', 'status' => $status,
        'requested_at' => $day(-16, '11:30:00'), 'decided_at' => $day(-15, '09:00:00'), 'issued_at' => $day($issued, '10:00:00'), 'decision_note' => $note]);
    return (int) $wpdb->insert_id;
};
$ids['ready'] = $letter('Salary certificate', 'issued', -13);
$ids['ready_old'] = $letter('Experience letter', 'issued', -14);
$ids['collect'] = $letter('Embassy letter', 'ready', -1, 'Second floor');
// history
$ids['change'] = $leave('Casual Leave', 14, 14, 'Approved', $day(-8, '08:50:00'), ['reviewed_at' => $day(-8, '12:10:00')]);
$approve('vacation', 'leave', $ids['change'], 'APPROVED', [['mona', 'SUPERVISOR', 'APPROVED', $day(-8, '12:10:00')]], $day(-8, '08:50:00'));
$ids['late_decided'] = $leave('Annual Leave', 60, 60, 'Rejected', $day(-120, '08:00:00'), ['reviewed_at' => $day(0, '00:00:01')]);   // sent long ago, decided today: shown
$approve('vacation', 'leave', $ids['late_decided'], 'REJECTED', [['mona', 'SUPERVISOR', 'REJECTED', $day(0, '00:00:01')]], $day(-120, '08:00:00'));
$wpdb->query("UPDATE {$p}ews_approval_steps SET comment='Too many people off <b>that</b> day' WHERE status='REJECTED'");
$ids['past'] = $leave('Annual Leave', -100, -99, 'Approved', $day(-110, '08:00:00'), ['reviewed_at' => $day(-109, '08:00:00')]);   // behind "Show older"
$wpdb->insert($p . 'ews_salary_advances', ['employee_id' => $eid, 'amount' => 6000, 'instalments' => 3, 'reason' => 'x', 'status' => 'Paid', 'requested_at' => $day(-12, '12:00:00'), 'decided_at' => $day(-11, '09:30:00'), 'paid_on' => $day(-10)]);
$ids['advance'] = (int) $wpdb->insert_id;
for ($i = 1; $i <= 3; $i++) $wpdb->insert($p . 'ews_advance_instalments', ['advance_id' => $ids['advance'], 'employee_id' => $eid, 'seq' => $i, 'month' => gmdate('Y-m', strtotime($today . ' +' . $i . ' months')), 'amount' => 2000, 'taken_run_id' => 0]);
$ids['error'] = $wpdb->last_error;
echo wp_json_encode($ids);
