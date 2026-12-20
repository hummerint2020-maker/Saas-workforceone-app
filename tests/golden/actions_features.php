<?php
/**
 * The golden harness's Feature Configuration save trace (tests/golden/run.py; docs/tasks/features-page-ui.md §7, the 3.31.184 review's
 * leftover): the page's full post (no section) and a few section posts through the real admin-post handler (tests/golden/exit.php):
 * untouched, everything on, everything off, a partial post (one *_present only), wrong values, Corrections off while offline mode is on,
 * My approvals off while a change request to HR waits, a Settings manager posting a site administrator's fields, an Office minimum
 * department's tab; a section saved, and one refused for a wrong value. For each: where it went, the exact SQL in order and the query
 * count; at the end the settings every section writes and the Audit Log. The same script runs on the old and the new code from the
 * same snapshot; the traces must be equal (only what each release lists in expected.json may differ).
 * Usage: GOLDEN_CTX='{json}' GOLDEN_DIR=tests/golden wp eval-file tests/golden/actions_features.php   (prints one JSON line)
 */
global $wpdb;
$p = $wpdb->prefix;
require_once rtrim((string) getenv('GOLDEN_DIR'), '/') . '/exit.php';
$o = new EWS_Manager_V31_1();

// ---------------------------------------------------------------- recording
$D0 = current_time('Y-m-d');
$sql = [];
$mgrId = 0;   // the test manager's user id differs between the two runs: shown as MGR
add_filter('query', function ($q) use (&$sql, $D0, &$mgrId) {
    $n = preg_replace('/\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/', 'T', $q);
    if ($mgrId) $n = preg_replace('/(INSERT INTO `\w+ews_audit_log` \(`user_id`.*?VALUES \()' . $mgrId . ',/', '$1MGR,', $n);
    $n = preg_replace("/(_transient_timeout_\w+', ')\d+/", '$1TS', $n);
    $n = preg_replace('/\b\d{10,13}\b/', 'TS', $n);
    $n = preg_replace("/SET `option_value` = '.*?' WHERE `option_name` = 'cron'/s", "SET `option_value` = 'CRON' WHERE `option_name` = 'cron'", $n);
    $sql[] = str_replace("`", "", str_replace($D0, 'D0', trim(preg_replace('/\s+/', ' ', $n))));   // table names sent through %i come back in backticks; the query is the same
    return $q;
}, 1);
$norm = function ($v) {
    $v = preg_replace('/_wpnonce=[0-9a-f]+/', '_wpnonce=N', (string) $v);
    return preg_replace('#^https?://[^/]+#', '', $v);
};
$trace = [];
$run = function ($label, array $fields, $user = 'admin', $nonce = 'ews_features_save') use (&$trace, &$sql, $norm, $o) {
    wp_set_current_user((int) get_user_by('login', $user)->ID);
    wp_cache_flush();   // every call starts with a cold object cache
    $sql = [];
    $r = golden_post($o, 'features_save_handler', $fields, $nonce);
    $trace[$label] = ['return' => ['exit' => $r['exit'], 'to' => $norm($r['to'])], 'queries' => count($sql), 'sql' => $sql];
};

// ---------------------------------------------------------------- the posts
$present = ['corrections_present', 'daily_workers_present', 'office_minimum_present', 'week_lock_present', 'attendance_cards_present',
    'leave_type_present', 'att_page_cards_present', 'evidence_present', 'offline_present', 'org_present', 'my_approvals_present', 'app_api_present',
    'substitutes_present', 'advances_present', 'hr_letters_present', 'health_present', 'system_messages_present', 'skeleton_present'];
$values = ['action' => 'ews31_features_save', 'breaks_per_day' => '3', 'break_duration' => '30', 'break_escalation' => '45', 'early_leave_max' => '120',
    'early_leave_monthly' => '240', 'location_retention_days' => '90', 'recognition_weekly_limit_mode' => 'limited', 'recognition_weekly_limit' => '5',
    'om_min' => '3', 'om_reminder_day' => '4', 'om_reminder_time' => '10:00', 'om_statuses' => ['Office'], 'wl_cutoff_day' => '4', 'wl_cutoff_time' => '17:00',
    'evidence_attempt_days' => '60', 'evidence_alert' => '3', 'offline_timeout' => '20', 'org_audience' => 'everyone', 'org_employee_view' => 'full',
    'org_wide_span' => '12', 'advance_months_salary' => '1', 'advance_max_amount' => '0', 'advance_max_instalments' => '12', 'advance_min_service' => '0',
    'advance_max_moves' => '1', 'hl_addressee_ar' => 'إلى من يهمه الأمر', 'hl_addressee_en' => 'To whom it may concern', 'hl_currency_ar' => 'جنيه',
    'hl_currency_en' => 'EGP', 'health_sample_rate' => '0.1', 'health_retention_days' => '14', 'substitute_on_return' => 'back', 'substitute_who' => 'any',
    'substitute_ask' => 'optional'];
$base = array_fill_keys($present, '1') + $values;
$switches = ['tasks_enabled', 'corrections_enabled', 'overtime_enabled', 'break_enabled', 'face_signin_enabled', 'recognition_enabled', 'recognition_allow_kudos',
    'presence_qr_signin', 'attendance_cards_enabled', 'leave_type_enabled', 'my_approvals_enabled', 'hub_reports_enabled', 'app_api_enabled', 'substitutes_enabled',
    'advances_enabled', 'hr_letters_enabled', 'skeleton_enabled', 'system_messages_enabled', 'daily_workers_enabled', 'confirm_global', 'org_enabled', 'evidence_attempts'];
$on = $base + array_fill_keys($switches, '1');

$wpdb->query("DELETE FROM {$p}ews_audit_log");
$run('legacy_untouched', $base);
$run('legacy_all_on', $on);
$run('legacy_all_off', $base);
$run('legacy_partial_hub_reports', ['action' => 'ews31_features_save', 'hub_reports_present' => '1', 'hub_reports_enabled' => '1']);
$run('legacy_early_leave_wrong', ['early_leave_monthly' => '60'] + $on);
$run('legacy_om_min_wrong', ['om_min' => '0', 'office_minimum_enabled' => '1'] + $on);
$run('legacy_week_lock_time_wrong', ['wl_cutoff_time' => '99:99'] + $on);
$run('legacy_bad_nonce', $on, 'admin', 'bad');

// Corrections off while offline mode is on: the full post turns offline mode off with it (no question on the full post).
update_option('ews_offline_screen', array_merge((array) get_option('ews_offline_screen', []), ['enabled' => 1]), false);
update_option('ews_feature_corrections', 1, false);
update_option('ews_offline_mode', ['enabled' => 1, 'max_delay_hours' => 12, 'monthly_cap' => 8], false);
$off = $on;
unset($off['corrections_enabled']);
$run('legacy_corrections_off_offline_on', $off);

// A Settings manager who is not a site administrator posting a site administrator's fields.
$u = username_exists('gdfsmgr') ?: wp_create_user('gdfsmgr', 'gdfsmgrpass', 'gdfsmgr@example.com');
$mgrId = (int) $u;
$mgr = new WP_User($u);
$mgr->set_role('editor');
$mgr->add_cap('ews_manage_settings');
$run('legacy_manager_admin_fields', $on + ['ai_reports_present' => '1', 'ai_reports_enabled' => '1', 'ai_per_user_day' => '20', 'ai_site_day' => '200',
    'ai_summary_hour' => '7', 'leave_files_present' => '1', 'leave_files_enabled' => '1', 'lf_months' => '12', 'offline_mode_present' => '1',
    'offline_mode_enabled' => '1', 'delete_data_on_uninstall' => '1'], 'gdfsmgr');

// An Office minimum department's tab.
$wpdb->insert($p . 'ews_departments', ['name' => 'GD Features', 'code' => 'gd-features', 'active' => 1]);
$dept = (int) $wpdb->insert_id;
$run('legacy_department_tab', $on + ['om_dept_present' => '1', 'om_dept' => (string) $dept, 'om_dept_own' => '1', 'om_min' => '2', 'office_minimum_enabled' => '1']);

// Section posts (3.31.184) whose answer is the same on both: a section saved and one refused for a wrong value (redirects, not JSON).
$run('section_tasks', ['section' => 'tasks', 'tasks_enabled' => '1'] + $base);
$run('section_early_leave_wrong', ['section' => 'early_leave', 'early_leave_monthly' => '60'] + $base);

// ---------------------------------------------------------------- what was saved
$opts = [];
foreach (\WorkforceOne\Settings\FeatureSections::all() as $s) foreach ($s['options'] as $n) $opts[$n] = get_option($n, null);
ksort($opts);
$trace['_rows:options'] = json_decode(preg_replace('/\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/', 'T', (string) wp_json_encode($opts)), true);
$audit = $wpdb->get_results("SELECT user_id,action,entity,entity_id,details FROM {$p}ews_audit_log ORDER BY id", ARRAY_A);
foreach ($audit as &$a) if ((int) $a['user_id'] === $mgrId) $a['user_id'] = 'MGR';
unset($a);
$trace['_rows:audit'] = json_decode(str_replace((string) $dept, 'DEPT', (string) wp_json_encode($audit)), true);
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user($u);
echo "\n" . wp_json_encode($trace);
