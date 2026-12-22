<?php
/**
 * Data for tests/e2e_approvals_overdue.py and tests/approvals_overdue_browser.js (3.31.203): what waits for Mona Adel (aomona), a manager, and
 * what she, her substitute Sami and Sara of HR (aosara: Manage Sign In / Out, no reports, no level) decided, each way a decision is stored.
 * Wipes every request; never run on a real site. Prints JSON: ids by name.
 * Usage: wp eval-file tests/approvals_overdue_seed.php (after tests/e2e_setup.php; env S = its state dir)
 */
if (!defined('ABSPATH')) exit;
global $wpdb;
$p = $wpdb->prefix;
$o = new EWS_Manager_V31_1();
foreach (['my_approvals', 'overtime', 'corrections', 'advances', 'hr_letters', 'week_lock', 'schedule_change', 'substitutes', 'my_requests_leave'] as $f) update_option('ews_feature_' . $f, 1, false);
foreach (['ensure_leave_schema', 'ensure_overtime_schema', 'ensure_corrections_schema_once', 'ensure_swap_schema', 'ensure_approval_schema', 'advances_tables', 'hr_letters_enabled', 'leave_return_on', 'sc_enabled'] as $m)
    if (method_exists($o, $m)) { $r = new ReflectionMethod($o, $m); $r->setAccessible(true); $r->invoke($o); }
WorkforceOne\Schedule\Data\ScheduleChangeSchema::create($wpdb);
$today = current_time('Y-m-d');
$day = static function (int $n, string $t = '') use ($today) { return gmdate('Y-m-d', strtotime($today . ' ' . ($n >= 0 ? '+' : '') . $n . ' days')) . ($t !== '' ? ' ' . $t : ''); };
foreach (['ews_leave_requests', 'ews_leave_balances', 'ews_overtime_requests', 'ews_early_leave_requests', 'ews_attendance_corrections', 'ews_schedule_swaps', 'ews_salary_advances', 'ews_advance_instalments', 'ews_hr_letters', 'ews_approval_requests',
    'ews_approval_steps', 'ews_approval_substitutes', 'ews_schedule_change_requests', 'ews_schedule_change_days', 'ews_leave_changes', 'ews_employee_relationships'] as $t) if ($wpdb->get_var("SHOW TABLES LIKE '{$p}$t'")) $wpdb->query("DELETE FROM {$p}$t");
delete_option('ews_face_reset_requests');
update_option('ews_working_days', [0, 1, 2, 3, 4, 5, 6], false);
$wpdb->query("DELETE FROM {$p}ews_employees WHERE domain_name LIKE 'ao%'");
$P = [];
foreach (['mona' => 'Mona Adel', 'sami' => 'Sami Fouad', 'nour' => 'Nour Hany', 'sara' => 'Sara Nabil', 'karim' => 'Karim Adel', 'salma' => 'Salma Nabil', 'youssef' => 'Youssef Hany', 'omar' => 'Omar Fathy', 'dina' => 'Dina Sami', 'hana' => 'Hana Magdy', 'mostafa' => 'Mostafa Ali', 'laila' => 'Laila Samir', 'gone' => 'Tarek Zaki'] as $k => $name) {
    $uid = username_exists('ao' . $k) ?: wp_create_user('ao' . $k, 'ao' . $k . 'pass', 'ao' . $k . '@example.com');
    $u = new WP_User($uid); $u->set_role('subscriber'); $u->remove_cap('ews_manage_time');
    if ($k === 'sara') $u->add_cap('ews_manage_time');
    delete_transient('ews_apv_lately_' . $uid);
    $wpdb->insert($p . 'ews_employees', ['name' => $name, 'domain_name' => 'ao' . $k, 'email' => 'ao' . $k . '@example.com', 'job_title' => $k === 'karim' ? 'Sales executive' : 'Designer', 'wp_user_id' => $uid, 'active' => $k === 'gone' ? 0 : 1, 'attendance_enabled' => 1]);
    $P[$k] = ['id' => (int) $wpdb->insert_id, 'uid' => (int) $uid];
}
foreach (['karim', 'salma', 'omar', 'dina', 'hana', 'mostafa', 'laila', 'gone'] as $k) $wpdb->insert($p . 'ews_employee_relationships', ['employee_id' => $P[$k]['id'], 'relationship_type' => 'supervisor', 'related_employee_id' => $P['mona']['id'], 'active' => 1]);
$cfg = new ReflectionMethod($o, 'approval_configure_workflow'); $cfg->setAccessible(true);
foreach (['vacation', 'overtime', 'attendance_correction', 'salary_advance', 'hr_letter', 'shift_swap'] as $k) $cfg->invoke($o, $k, 'LEVEL_2', [1 => ['resolver_type' => 'SUPERVISOR', 'resolver_value' => 0], 2 => ['resolver_type' => 'SPECIFIC_USER', 'resolver_value' => $P['nour']['uid']]]);
$cfg->invoke($o, 'schedule_change', 'LEVEL_1', [1 => ['resolver_type' => 'SPECIFIC_USER', 'resolver_value' => $P['mona']['uid']]]);
$wf = [];
foreach ($wpdb->get_results("SELECT id,workflow_key FROM {$p}ews_approval_workflows") as $w) $wf[$w->workflow_key] = (int) $w->id;
/** steps: [approver, resolver, status, since or decided, extra columns] */
$approve = static function (string $key, string $entity, int $id, string $who, string $status, array $steps, string $created) use ($wpdb, $p, $wf, $P) {
    $wpdb->insert($p . 'ews_approval_requests', ['workflow_id' => $wf[$key] ?? 0, 'entity_type' => $entity, 'entity_id' => $id, 'requester_employee_id' => $P[$who]['id'], 'status' => $status === 'PENDING' ? 'WAITING_FOR_LEVEL_1' : $status, 'current_step' => 1, 'created_at' => $created,
        'entity_round' => 1 + (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}ews_approval_requests WHERE entity_type=%s AND entity_id=%d", $entity, $id))]);
    $ar = (int) $wpdb->insert_id;
    foreach ($steps as $i => $s) {
        [$ap, $resolver, $st, $at] = $s;
        $wpdb->insert($p . 'ews_approval_steps', ($s[4] ?? []) + ['approval_request_id' => $ar, 'step_order' => $i + 1, 'resolver_type' => $resolver, 'approver_wp_user_id' => $ap ? $P[$ap]['uid'] : 0, 'status' => $st]
            + ($st === 'PENDING' ? ['pending_since' => $at] : ($at !== '' ? ['acted_at' => $at, 'acted_by_wp_user_id' => $ap ? $P[$ap]['uid'] : 0] : [])));
    }
    return $ar;
};
$row = static function (string $t, array $d) use ($wpdb, $p) { $wpdb->insert($p . $t, $d); return (int) $wpdb->insert_id; };
$type = (int) $wpdb->get_var("SELECT id FROM {$p}ews_leave_types WHERE name='Annual Leave'");
$wpdb->update($p . 'ews_leave_types', ['active' => 1, 'deduct_balance' => 1], ['id' => $type]);
$bal = $row('ews_leave_balances', ['employee_id' => $P['karim']['id'], 'leave_type_id' => $type, 'leave_year' => (int) substr($today, 0, 4), 'entitlement' => 21, 'used' => 10, 'pending' => 3]);
$leave = static function (string $who, int $from, int $to, string $status, string $sent, array $x = []) use ($row, $P, $type, $day) {
    return $row('ews_leave_requests', $x + ['employee_id' => $P[$who]['id'], 'leave_type_id' => $type, 'start_date' => $day($from), 'end_date' => $day($to), 'requested_days' => $to - $from + 1, 'status' => $status, 'requested_at' => $sent, 'requested_by' => $P[$who]['uid'], 'reason' => 'SECRET reason']);
};
$ids = ['type' => $type, 'uid' => array_map(static function ($x) { return $x['uid']; }, $P)];
$now = current_time('mysql');
if (getenv('AO_EMPTY') !== '1') {
    // ---- waiting for Mona
    $ids['leave'] = $leave('karim', 5, 7, 'Pending', $day(-3, '09:00:00'), ['reason' => 'Family trip', 'balance_id' => $bal]);
    $approve('vacation', 'leave', $ids['leave'], 'karim', 'PENDING', [['mona', 'SUPERVISOR', 'PENDING', $day(-3, '09:00:00')], ['nour', 'SPECIFIC_USER', 'WAITING', '']], $day(-3, '09:00:00'));
    $ids['overtime'] = $row('ews_overtime_requests', ['employee_id' => $P['salma']['id'], 'overtime_date' => $day(-5), 'start_time' => '18:00:00', 'end_time' => '21:00:00', 'requested_minutes' => 180, 'reason' => 'Month end closing', 'status' => 'Pending', 'requested_by' => $P['salma']['uid'], 'requested_at' => $day(-4, '09:00:00')]);
    $approve('overtime', 'overtime_request', $ids['overtime'], 'salma', 'PENDING', [['mona', 'SUPERVISOR', 'PENDING', $day(-4, '09:00:00')]], $day(-4, '09:00:00'));
    $ids['swap'] = $row('ews_schedule_swaps', ['requester_employee_id' => $P['youssef']['id'], 'target_employee_id' => $P['mona']['id'], 'work_date' => $day(2), 'requester_status' => 'Office', 'target_status' => 'WFH', 'status' => 'Pending', 'requested_by' => $P['youssef']['uid'], 'created_at' => $now]);
    foreach ([['youssef', 'Office'], ['mona', 'WFH']] as [$w, $s]) $wpdb->replace($wpdb->prefix . 'ews_schedule', ['employee_id' => $P[$w]['id'], 'work_date' => $day(2), 'status' => $s]);
    $ids['correction'] = $row('ews_attendance_corrections', ['employee_id' => $P['dina']['id'], 'work_date' => $day(-2), 'type' => 'out', 'sign_out_at' => $day(-2, '17:05:00'), 'reason' => 'Phone battery died', 'status' => 'pending', 'source' => 'employee', 'requested_by' => $P['dina']['uid'], 'requested_at' => $now]);
    $approve('attendance_correction', 'attendance_correction', $ids['correction'], 'dina', 'PENDING', [['mona', 'SUPERVISOR', 'PENDING', $now]], $now);
    $ids['advance'] = $row('ews_salary_advances', ['employee_id' => $P['mostafa']['id'], 'amount' => 6000, 'instalments' => 3, 'reason' => 'Rent', 'status' => 'Pending', 'requested_at' => $now]);
    $approve('salary_advance', 'salary_advance', $ids['advance'], 'mostafa', 'PENDING', [['mona', 'SUPERVISOR', 'PENDING', $now, ['escalations' => 1, 'escalated_from_wp_user_id' => $P['sami']['uid']]]], $now);
    $ids['letter'] = $row('ews_hr_letters', ['employee_id' => $P['laila']['id'], 'requested_by' => $P['laila']['uid'], 'source' => 'employee', 'type_key' => 'salary', 'type_label' => 'Salary certificate', 'addressee' => 'Banque Misr', 'language' => 'en', 'status' => 'pending', 'with_salary' => 1, 'delivery' => 'upload', 'requested_at' => $now]);
    $approve('hr_letter', 'hr_letter', $ids['letter'], 'laila', 'PENDING', [['mona', 'SUPERVISOR', 'PENDING', $now]], $now);
    $ids['schedule'] = $row('ews_schedule_change_requests', ['requester_employee_id' => $P['hana']['id'], 'requested_by' => $P['hana']['uid'], 'source' => 'manager', 'reason' => 'Client visit', 'status' => 'pending', 'days' => 2, 'first_date' => $day(6), 'last_date' => $day(7), 'requested_at' => $now]);
    foreach ([6, 7] as $n) $row('ews_schedule_change_days', ['request_id' => $ids['schedule'], 'employee_id' => $P['omar']['id'], 'work_date' => $day($n), 'had_row' => 0, 'old_status' => 'Office', 'new_status' => 'WFH', 'open_key' => $P['omar']['id'] . '-' . $day($n)]);
    $approve('schedule_change', 'schedule_change', $ids['schedule'], 'hana', 'PENDING', [['mona', 'SPECIFIC_USER', 'PENDING', $now]], $now);
}
if (getenv('AO_EMPTY') !== '1' && getenv('AO_NONE') !== '1') {
    // ---- decided by Mona: her level, then Nour's; rejected with a note; approved then rejected by Nour; a colleague's swap accepted
    $ids['d_open'] = $leave('omar', 10, 11, 'Pending', $day(-1, '08:00:00'));
    $approve('vacation', 'leave', $ids['d_open'], 'omar', 'PENDING', [['mona', 'SUPERVISOR', 'APPROVED', $day(-1, '10:20:00'), ['comment' => 'Have <b>fun</b>']], ['nour', 'SPECIFIC_USER', 'PENDING', $day(-1, '10:20:00')]], $day(-1, '08:00:00'));
    $ids['d_no'] = $row('ews_overtime_requests', ['employee_id' => $P['dina']['id'], 'overtime_date' => $day(-9), 'start_time' => '18:00:00', 'end_time' => '20:00:00', 'requested_minutes' => 120, 'reason' => 'SECRET reason', 'status' => 'Rejected', 'requested_by' => $P['dina']['uid'], 'requested_at' => $day(-9, '08:00:00'), 'reviewed_by' => $P['mona']['uid'], 'reviewed_at' => $day(-8, '10:00:00')]);
    $approve('overtime', 'overtime_request', $ids['d_no'], 'dina', 'REJECTED', [['mona', 'SUPERVISOR', 'REJECTED', $day(-8, '10:00:00'), ['comment' => 'Not agreed before the day']]], $day(-9, '08:00:00'));
    $ids['d_later'] = $leave('laila', 30, 30, 'Rejected', $day(-12, '08:00:00'), ['reviewed_by' => $P['nour']['uid'], 'reviewed_at' => $day(-10, '09:00:00')]);
    $approve('vacation', 'leave', $ids['d_later'], 'laila', 'REJECTED', [['mona', 'SUPERVISOR', 'APPROVED', $day(-11, '09:00:00')], ['nour', 'SPECIFIC_USER', 'REJECTED', $day(-10, '09:00:00'), ['comment' => 'SECRET note of Nour']]], $day(-12, '08:00:00'));
    $ids['d_peer'] = $row('ews_schedule_swaps', ['requester_employee_id' => $P['hana']['id'], 'target_employee_id' => $P['mona']['id'], 'work_date' => $day(-1), 'requester_status' => 'Office', 'target_status' => 'WFH', 'status' => 'Approved', 'requested_by' => $P['hana']['uid'], 'created_at' => $day(-7, '08:00:00'), 'responded_by' => $P['mona']['uid'], 'responded_at' => $day(-6, '09:00:00')]);
    // by Sami for Mona while she was away; by Mona for Nour (as her substitute)
    $row('ews_approval_substitutes', ['manager_employee_id' => $P['mona']['id'], 'substitute_employee_id' => $P['sami']['id'], 'starts_at' => $day(-4, '00:00:00'), 'ends_at' => $day(-2, '23:00:00'), 'status' => 'ended', 'source' => 'self', 'created_by' => $P['mona']['uid'], 'created_at' => $day(-4, '00:00:00')]);
    $ids['d_sub'] = $leave('mostafa', 12, 12, 'Approved', $day(-4, '08:00:00'), ['reviewed_by' => $P['sami']['uid'], 'reviewed_at' => $day(-3, '11:00:00')]);
    $approve('vacation', 'leave', $ids['d_sub'], 'mostafa', 'APPROVED', [['sami', 'SUPERVISOR', 'APPROVED', $day(-3, '11:00:00'), ['for_employee_id' => $P['mona']['id']]]], $day(-4, '08:00:00'));
    $ids['d_other_sub'] = $leave('youssef', 13, 13, 'Approved', $day(-4, '08:00:00'), ['reviewed_by' => $P['sami']['uid'], 'reviewed_at' => $day(-3, '11:30:00')]);   // Sami for someone else: not Mona's
    $approve('vacation', 'leave', $ids['d_other_sub'], 'youssef', 'APPROVED', [['sami', 'SUPERVISOR', 'APPROVED', $day(-3, '11:30:00'), ['for_employee_id' => $P['nour']['id']]]], $day(-4, '08:00:00'));
    // archived since; an old one, before the two months
    $ids['d_gone'] = $leave('gone', -20, -20, 'Approved', $day(-25, '08:00:00'), ['reviewed_by' => $P['mona']['uid'], 'reviewed_at' => $day(-24, '09:00:00')]);
    $approve('vacation', 'leave', $ids['d_gone'], 'gone', 'APPROVED', [['mona', 'SUPERVISOR', 'APPROVED', $day(-24, '09:00:00')]], $day(-25, '08:00:00'));
    $ids['d_old'] = $leave('karim', -150, -150, 'Approved', $day(-160, '08:00:00'), ['reviewed_by' => $P['mona']['uid'], 'reviewed_at' => $day(-159, '09:00:00')]);
    $approve('vacation', 'leave', $ids['d_old'], 'karim', 'APPROVED', [['mona', 'SUPERVISOR', 'APPROVED', $day(-159, '09:00:00')]], $day(-160, '08:00:00'));
    // never anyone's own: a skipped level (approved automatically; the row names who asked), a level still waiting
    $ids['x_auto'] = $leave('mona', 40, 40, 'Approved', $day(-2, '08:00:00'), ['reviewed_by' => $P['mona']['uid'], 'reviewed_at' => $day(-2, '08:00:00')]);
    $approve('vacation', 'leave', $ids['x_auto'], 'mona', 'APPROVED', [['mona', 'SUPERVISOR', 'SKIPPED', '', ['skip_reason' => 'self']]], $day(-2, '08:00:00'));
    // ---- Sara decides without levels: overtime, early leave, a correction, a leave; not hers: one HR recorded, one the system closed, one asked and approved in one step
    $s = $P['sara']['uid'];
    $ids['s_overtime'] = $row('ews_overtime_requests', ['employee_id' => $P['karim']['id'], 'overtime_date' => $day(-3), 'start_time' => '18:00:00', 'end_time' => '19:00:00', 'requested_minutes' => 60, 'reason' => 'x', 'status' => 'Approved', 'requested_by' => $P['karim']['uid'], 'requested_at' => $day(-3, '08:00:00'), 'reviewed_by' => $s, 'reviewed_at' => $day(-1, '12:00:00')]);
    $ids['s_early'] = $row('ews_early_leave_requests', ['employee_id' => $P['salma']['id'], 'work_date' => $day(1), 'leave_minutes' => 90, 'reason' => 'x', 'status' => 'Rejected', 'requested_by' => $P['salma']['uid'], 'requested_at' => $day(-2, '08:00:00'), 'reviewed_by' => $s, 'reviewed_at' => $day(-1, '11:00:00')]);
    $ids['s_correction'] = $row('ews_attendance_corrections', ['employee_id' => $P['omar']['id'], 'work_date' => $day(-3), 'type' => 'out', 'sign_out_at' => $day(-3, '17:00:00'), 'reason' => 'SECRET reason', 'status' => 'rejected', 'source' => 'employee', 'requested_by' => $P['omar']['uid'], 'requested_at' => $day(-3, '18:00:00'), 'decided_by' => $s, 'decided_at' => $day(-1, '10:00:00'), 'decision_note' => 'You signed out at 15:00']);
    $ids['s_hr_stage'] = $row('ews_attendance_corrections', ['employee_id' => $P['karim']['id'], 'work_date' => $day(-4), 'type' => 'out', 'sign_out_at' => $day(-4, '17:00:00'), 'reason' => 'x', 'status' => 'approved', 'source' => 'employee', 'needs_hr' => 1, 'requested_by' => $P['karim']['uid'], 'requested_at' => $day(-4, '18:00:00'), 'manager_by' => $P['mona']['uid'], 'manager_at' => $day(-3, '09:30:00'), 'decided_by' => $s, 'decided_at' => $day(-1, '09:30:00')]);
    $approve('attendance_correction', 'attendance_correction', $ids['s_hr_stage'], 'karim', 'APPROVED', [['mona', 'SUPERVISOR', 'APPROVED', $day(-3, '09:30:00')]], $day(-4, '18:00:00'));
    $ids['s_leave'] = $leave('dina', 15, 16, 'Cancelled', $day(-6, '08:00:00'), ['reviewed_by' => $s, 'reviewed_at' => $day(-5, '09:00:00'), 'cancellation_status' => 'Approved', 'cancelled_by' => $P['nour']['uid'], 'cancelled_at' => $day(-4, '09:00:00')]);
    $ids['x_recorded'] = $leave('hana', 17, 17, 'Approved', $day(-1, '08:00:00'), ['requested_by' => $s, 'reviewed_by' => $s, 'reviewed_at' => $day(-1, '08:00:00')]);
    $ids['x_closed'] = $row('ews_attendance_corrections', ['employee_id' => $P['laila']['id'], 'work_date' => $day(-5), 'type' => 'out', 'reason' => 'x', 'status' => 'rejected', 'source' => 'employee', 'requested_by' => $P['laila']['uid'], 'requested_at' => $day(-5, '18:00:00'), 'decided_by' => $s, 'decided_at' => $day(-1, '09:00:00'), 'decision_note' => 'Closed automatically: the day is now a leave, a holiday or a day off.']);
    $ids['x_hr'] = $row('ews_attendance_corrections', ['employee_id' => $P['laila']['id'], 'work_date' => $day(-6), 'type' => 'out', 'sign_out_at' => $day(-6, '17:00:00'), 'reason' => 'x', 'status' => 'approved', 'source' => 'hr', 'requested_by' => $s, 'requested_at' => $day(-6, '18:00:00'), 'decided_by' => $s, 'decided_at' => $day(-1, '08:30:00')]);
}
if (getenv('AO_MORE') === '1') {   // the ways a decision is stored that the lists above do not have (review of 3.31.203); Mona's, 14 days ago
    $m = $P['mona']['uid']; $at = static function (int $h) use ($day) { return $day(-14, sprintf('%02d:00:00', $h)); };
    // two rounds of a cancellation with no level: the first approved, the second rejected since
    $ids['m_rounds'] = $leave('karim', 20, 24, 'Approved', $day(-20, '08:00:00'), ['cancellation_status' => 'Rejected', 'reviewed_by' => $P['nour']['uid'], 'reviewed_at' => $day(-19, '08:00:00')]);
    foreach ([[1, 'Approved', 8], [2, 'Rejected', 9]] as [$n, $st, $h]) $row('ews_leave_changes', ['leave_request_id' => $ids['m_rounds'], 'employee_id' => $P['karim']['id'], 'round' => $n, 'source' => 'employee', 'asked_from' => $day(23), 'status' => $st, 'end_before' => $day(24), 'requested_by' => $P['karim']['uid'], 'requested_at' => $day(-15), 'decided_by' => $m, 'decided_at' => $at($h)]);
    $ids['m_round_hr'] = $leave('salma', 20, 21, 'Approved', $day(-20, '08:00:00'), ['cancellation_status' => 'Approved', 'cancelled_by' => $m, 'cancelled_at' => $at(10)]);   // HR recorded it: not a decision
    $row('ews_leave_changes', ['leave_request_id' => $ids['m_round_hr'], 'employee_id' => $P['salma']['id'], 'round' => 1, 'source' => 'hr', 'asked_from' => $day(21), 'status' => 'Recorded', 'end_before' => $day(21), 'requested_by' => $m, 'requested_at' => $at(10), 'decided_by' => $m, 'decided_at' => $at(10)]);
    $ids['m_cancel'] = $leave('omar', 25, 26, 'Cancelled', $day(-20, '08:00:00'), ['cancellation_status' => 'Approved', 'cancelled_by' => $m, 'cancelled_at' => $at(11)]);
    $ids['m_schedule'] = $row('ews_schedule_change_requests', ['requester_employee_id' => $P['hana']['id'], 'requested_by' => $P['hana']['uid'], 'source' => 'manager', 'reason' => 'SECRET reason', 'status' => 'rejected', 'days' => 1, 'first_date' => $day(3), 'last_date' => $day(3), 'requested_at' => $day(-15), 'decided_by' => $m, 'decided_at' => $at(12), 'decision_note' => 'The week is planned']);
    $ids['m_advance'] = $row('ews_salary_advances', ['employee_id' => $P['mostafa']['id'], 'amount' => 4500, 'instalments' => 1, 'reason' => 'SECRET reason', 'status' => 'Approved', 'requested_at' => $day(-15), 'decided_at' => $at(13)]);
    $approve('salary_advance', 'salary_advance', $ids['m_advance'], 'mostafa', 'APPROVED', [['mona', 'SUPERVISOR', 'APPROVED', $at(13)]], $day(-15, '08:00:00'));
    $ids['m_letter'] = $row('ews_hr_letters', ['employee_id' => $P['laila']['id'], 'requested_by' => $P['laila']['uid'], 'source' => 'employee', 'type_key' => 'other', 'type_label' => 'Other', 'other_text' => 'Gym letter', 'addressee' => 'Gym', 'language' => 'ar', 'status' => 'cancelled', 'with_salary' => 1, 'delivery' => 'upload', 'requested_at' => $day(-15), 'decided_at' => $at(14)]);
    $approve('hr_letter', 'hr_letter', $ids['m_letter'], 'laila', 'APPROVED', [['mona', 'SUPERVISOR', 'APPROVED', $at(14)]], $day(-15, '08:00:00'));
    // approved by her, withdrawn by the employee while Nour had it
    $ids['m_withdrawn'] = $leave('dina', 28, 28, 'Cancelled', $day(-15, '08:00:00'), ['cancelled_by' => $P['dina']['uid'], 'cancelled_at' => $day(-13)]);
    $approve('vacation', 'leave', $ids['m_withdrawn'], 'dina', 'CANCELLED', [['mona', 'SUPERVISOR', 'APPROVED', $at(15)], ['nour', 'SPECIFIC_USER', 'CANCELLED', '']], $day(-15, '08:00:00'));
    // its approval request was closed with the workflow, then she decided without levels
    $ids['m_freed'] = $row('ews_overtime_requests', ['employee_id' => $P['karim']['id'], 'overtime_date' => $day(-16), 'start_time' => '18:00:00', 'end_time' => '19:00:00', 'requested_minutes' => 60, 'reason' => 'x', 'status' => 'Approved', 'requested_by' => $P['karim']['uid'], 'requested_at' => $day(-16), 'reviewed_by' => $m, 'reviewed_at' => $at(16)]);
    $approve('overtime', 'overtime_request', $ids['m_freed'], 'karim', 'CANCELLED', [['nour', 'SPECIFIC_USER', 'CANCELLED', '']], $day(-16, '08:00:00'));
    // both stages of a correction at once: one decision; one the system closed while an Arabic reader's press found the day gone
    $cx = static function (string $who, array $x) use ($row, $P, $day) { return $row('ews_attendance_corrections', $x + ['employee_id' => $P[$who]['id'], 'work_date' => $day(-16), 'type' => 'out', 'sign_out_at' => $day(-16, '17:00:00'), 'reason' => 'x', 'source' => 'employee', 'requested_by' => $P[$who]['uid'], 'requested_at' => $day(-15)]); };
    $ids['m_both'] = $cx('omar', ['status' => 'approved', 'needs_hr' => 1, 'manager_by' => $m, 'manager_at' => $day(-1, '07:00:00'), 'decided_by' => $m, 'decided_at' => $day(-1, '07:00:01')]);
    $ids['m_closed_ar'] = $cx('hana', ['status' => 'rejected', 'decided_by' => $m, 'decided_at' => $at(17), 'decision_note' => WorkforceOne\Approvals\LastDecisions::CLOSED_NOTES[1]]);
    $ids['m_closed_mark'] = $cx('laila', ['status' => 'rejected', 'decided_by' => $m, 'decided_at' => $at(17), 'decision_note' => 'closed, in a language not shipped']);
    $approve('attendance_correction', 'attendance_correction', $ids['m_closed_mark'], 'laila', 'CANCELLED', [['mona', 'SUPERVISOR', 'CANCELLED', '', ['skip_reason' => 'closed']]], $day(-15, '08:00:00'));
    // face resets: with no level; at a level (its option names her too)
    $ids['m_face'] = $P['salma']['id']; $ids['m_face_level'] = $P['karim']['id'];
    update_option('ews_face_reset_requests', [$P['salma']['id'] => ['status' => 'approved', 'requested_at' => $day(-15), 'handled_by' => $m, 'handled_at' => $at(18)], $P['karim']['id'] => ['status' => 'approved', 'requested_at' => $day(-15), 'handled_by' => $m, 'handled_at' => $day(-1, '06:00:01')]], false);
    $wf['face_reset'] = $wf['face_reset'] ?? 0;
    $approve('face_reset', 'face_reset_request', $P['karim']['id'], 'karim', 'APPROVED', [['mona', 'SUPERVISOR', 'APPROVED', $day(-1, '06:00:00')]], $day(-15, '08:00:00'));
}
if ((int) getenv('AO_MANY')) for ($i = 0; $i < (int) getenv('AO_MANY'); $i++) {   // more of Mona's, for the paging and the number of queries
    $l = $leave(['karim', 'salma', 'omar', 'dina', 'hana'][$i % 5], -3, -3, 'Approved', $day(-20, '08:00:00'), ['reviewed_by' => $P['mona']['uid'], 'reviewed_at' => $day(-13, sprintf('09:%02d:00', $i % 60))]);
    $approve('vacation', 'leave', $l, 'karim', 'APPROVED', [['mona', 'SUPERVISOR', 'APPROVED', $day(-13, sprintf('09:%02d:00', $i % 60))]], $day(-20, '08:00:00'));
}
$ids['error'] = $wpdb->last_error;
echo wp_json_encode($ids);
