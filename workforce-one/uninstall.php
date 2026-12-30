<?php
/**
 * Workforce One uninstall.
 *
 * Runs when the plugin is deleted from the Plugins screen (not on deactivate).
 * Data is removed ONLY if an administrator enabled
 * "Delete all Workforce One data when the plugin is deleted" under
 * Feature Configuration → Privacy & Data Retention. Otherwise only scheduled
 * events are cleared and all data is kept, so a reinstall picks up where it left off.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
if (!defined('ABSPATH')) exit;
// The list of the plugin's scheduled events and roles (3.31.119); uninstall runs without the plugin's autoloader.
require_once __DIR__ . '/src/Support/Lifecycle.php';
// The per-site private folder and user-meta key of a network (3.31.147); the same logic the plugin uses.
require_once __DIR__ . '/src/Support/SiteScope.php';

function ews_uninstall_site() {
    global $wpdb;

    \WorkforceOne\Support\Lifecycle::clearCron();

    if ((int) get_option('ews_delete_data_on_uninstall', 0) !== 1) return;

    // Private folders: files attached to task comments (3.31.70), correction request photos (3.31.74),
    // daily workers' photos (3.31.76); in uploads and, when set, in WFO_PRIVATE_DIR (3.31.91).
    $private_bases = [trailingslashit(wp_upload_dir()['basedir'])];
    $custom = (string) apply_filters('wfo_private_dir', defined('WFO_PRIVATE_DIR') ? (string) WFO_PRIVATE_DIR : '');
    // On a network each site but the main one has its own folder under the base (3.31.147): only this site's files are removed. A single site and the main site are unchanged.
    if ($custom !== '' && is_multisite() && !is_main_site()) $custom = \WorkforceOne\Support\SiteScope::privateBase(untrailingslashit(wp_normalize_path($custom)), true, false, (int) get_current_blog_id());
    if ($custom !== '') $private_bases[] = trailingslashit($custom);
    foreach ($private_bases as $private_base) foreach (['workforce-one-tasks', 'workforce-one-corrections', 'workforce-one-daily-workers', 'workforce-one-face-photos', 'workforce-one-letters', 'workforce-one-leave-files', 'workforce-one-announcements'] as $folder) {
        $task_dir = $private_base . $folder;
        if (is_dir($task_dir) && !is_link($task_dir)) {
            foreach ((array) scandir($task_dir) as $name) if ($name !== '.' && $name !== '..' && is_file($task_dir . '/' . $name)) wp_delete_file($task_dir . '/' . $name);
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removes the plugin's own private folder once its files are deleted
            @rmdir($task_dir);
        }
    }

    // Uploaded employee profile photos (only files inside the uploads directory).
    $employees = $wpdb->prefix . 'ews_employees';
    // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $employees)) === $employees
        && $wpdb->get_var("SHOW COLUMNS FROM `{$employees}` LIKE 'profile_image_url'")) {
    // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $uploads = wp_upload_dir();
        $base = rtrim((string) $uploads['baseurl'], '/') . '/';
        $root = wp_normalize_path(trailingslashit($uploads['basedir']));
        foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT profile_image_url FROM %i WHERE profile_image_url IS NOT NULL AND profile_image_url<>''",$employees)) as $url) {
            if (strpos($url, $base) !== 0) continue;
            $path = wp_normalize_path($root . ltrim(substr($url, strlen($base)), '/'));
            if (strpos($path, $root) === 0 && strpos($path, '..') === false && is_file($path)) wp_delete_file($path);
        }
    }

    $tables = [
        'ews_achievements', 'ews_approval_requests', 'ews_approval_steps', 'ews_approval_substitutes', 'ews_employee_shift_periods', 'ews_shift_versions', 'ews_salary_advances', 'ews_advance_instalments', 'ews_hr_letters', 'ews_schedule_change_requests', 'ews_schedule_change_days', 'ews_health_hourly', 'ews_health_daily', 'ews_health_queries', 'ews_health_errors', 'ews_approval_workflow_steps',
        'ews_api_devices', 'ews_api_idempotency', 'ews_api_rate_limits', 'ews_api_tokens', 'ews_approval_workflows', 'ews_audit_log', 'ews_auto_attendance_rules', 'ews_break_sessions',
        'ews_company_calendar', 'ews_departments', 'ews_early_leave_requests', 'ews_employee_achievements', 'ews_employee_branches',
        'ews_employee_locations_v321', 'ews_employee_relationships', 'ews_employees', 'ews_face_profiles',
        'ews_kiosks', 'ews_kudos', 'ews_leave_balances', 'ews_leave_requests', 'ews_leave_schedule_snapshots', 'ews_leave_changes', 'ews_leave_holiday_refunds',
        'ews_leave_types', 'ews_attendance_corrections', 'ews_dw_workers', 'ews_dw_sites', 'ews_dw_foremen', 'ews_dw_moves', 'ews_dw_days', 'ews_dw_sheets', 'ews_dw_advances', 'ews_dw_payouts', 'ews_dw_lines', 'ews_dw_changes', 'ews_signin_attempts', 'ews_offline_devices', 'ews_offline_presses', 'ews_org_moves', 'ews_locations', 'ews_notifications', 'ews_overtime_requests', 'ews_pay_adjustments', 'ews_pay_rates', 'ews_payroll_runs', 'ews_payslips', 'ews_poll_options',
        'ews_poll_votes', 'ews_polls', 'ews_presence_verifications', 'ews_push_subscriptions', 'ews_schedule',
        'ews_schedule_swaps', 'ews_shift_swaps', 'ews_tasks', 'ews_task_items', 'ews_task_comments', 'ews_task_activity', 'ews_team_members', 'ews_teams', 'ews_time_logs',
        'ews_vacation_requests', 'ews_planner_people', 'ews_leave_files', 'ews_leave_limits', 'ews_office_day_results', 'ews_office_day_result_people', 'ews_announcements', 'ews_announcement_versions', 'ews_announcement_people', 'ews_announcement_reads', 'ews_announcement_files', 'ews_journey_list', 'ews_journeys', 'ews_journey_steps', 'ews_wa_contacts', 'ews_wa_outbox', 'ews_wa_inbound', 'ews_wa_daily', 'ews_wa_tokens',
    ];
    foreach ($tables as $t) {
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
        $wpdb->query("DROP TABLE IF EXISTS `{$wpdb->prefix}{$t}`");
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    // Options (ews_*, including per-kiosk keys) and transients (ews_*, ews31_*).
    $like = [
        $wpdb->esc_like('ews_') . '%',
        $wpdb->esc_like('_transient_ews') . '%',
        $wpdb->esc_like('_transient_timeout_ews') . '%',
    ];
    foreach ($like as $pattern) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $pattern));
    }
    if (is_multisite()) {
        // A network (3.31.147): the user settings are kept per site as {blog prefix}ews_*, so only this site's go; other companies keep theirs.
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like($wpdb->get_blog_prefix() . 'ews_') . '%'));
    } else {
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like('ews_') . '%'));
        // Per-site user options (3.31.118: {blog prefix}ews_api_sessions_before).
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", '%' . $wpdb->esc_like('ews_api_sessions_before')));
    }

    // Custom roles and the ews_* capabilities granted to Administrator.
    \WorkforceOne\Support\Lifecycle::removeRoles();
    // The mark of people who left (3.31.230, AccountAccess::ENDED), kept beside their roles.
    foreach ((array) get_users(['capability' => 'ews_access_ended', 'fields' => 'ID']) as $user_id) (new WP_User((int) $user_id))->remove_cap('ews_access_ended');
    $admin = get_role('administrator');
    if ($admin) {
        foreach (array_keys($admin->capabilities) as $cap) {
            if (strpos($cap, 'ews_') === 0) $admin->remove_cap($cap);
        }
    }

    wp_cache_flush();
}

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site_id) {
        switch_to_blog($site_id);
        ews_uninstall_site();
        restore_current_blog();
    }
} else {
    ews_uninstall_site();
}
