<?php
/**
 * Plugin Name: Workforce One
 * Description: Workforce management platform for schedules, attendance, reporting and employee operations.
 * Version: 3.32.9
 * Author: Wfoneapp.com
 * Author URI: https://wfoneapp.com
 * Text Domain: workforce-one
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: Proprietary (commercial, see LICENSE.txt)
 * Copyright: (c) 2026 Wfoneapp.com. All rights reserved.
 */
if (!defined('ABSPATH')) exit;
if (!defined('EWS_VERSION')) define('EWS_VERSION', '3.32.9');
// The version of the plugin's files in their addresses (?ver=) and in the app's offline cache (owner's test, 2026-11-30): the version
// and the date of this file, so a build that keeps the version number (a test zip, a hotfix) still reaches every browser and the
// installed app, instead of their copies of the old scripts. The version itself (the API, System Health) stays EWS_VERSION.
if (!defined('EWS_ASSET_VERSION')) define('EWS_ASSET_VERSION', EWS_VERSION . '.' . (int) @filemtime(__FILE__));

if (version_compare(PHP_VERSION, '7.4', '<')) {
    add_action('admin_notices', function () {
        echo '<div class="notice notice-error"><p><strong>Workforce One:</strong> PHP 7.4 or newer is required.</p></div>';
    });
    return;
}

// The installed app's offline screen asks "are you back?" with ?ews_pwa=ping (3.31.182, review): answered here, while the plugins load,
// so it never waits for the rest of WordPress (init jobs, the front page's query). The same empty answer as before.
if ('ping' === sanitize_key(wp_unslash($_GET['ews_pwa'] ?? '')) && 'GET' === sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] ?? '')) && !is_admin() && !(defined('WP_CLI') && WP_CLI)) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public "is the server up" check, no data
    nocache_headers();
    status_header(204);
    exit;
}

require_once __DIR__ . '/src/autoload.php';
add_filter('dbdelta_queries', ['WorkforceOne\\Support\\SchemaSql', 'filterQueries']); // one column or key per line for dbDelta (3.31.73)
require_once __DIR__ . '/includes/trait-core.php';
require_once __DIR__ . '/includes/trait-schema.php';
require_once __DIR__ . '/includes/trait-work-time.php';
require_once __DIR__ . '/includes/trait-schedule-types.php';
require_once __DIR__ . '/includes/trait-breaks.php';
require_once __DIR__ . '/includes/trait-face.php';
require_once __DIR__ . '/includes/trait-permissions.php';
require_once __DIR__ . '/includes/trait-profile-account.php';
require_once __DIR__ . '/includes/trait-attendance.php';
require_once __DIR__ . '/includes/trait-api-auth.php';
require_once __DIR__ . '/includes/trait-api-me.php';
require_once __DIR__ . '/includes/trait-schedule-api.php';
require_once __DIR__ . '/includes/trait-attendance-api.php';
require_once __DIR__ . '/includes/trait-leave.php';
require_once __DIR__ . '/includes/trait-overtime.php';
require_once __DIR__ . '/includes/trait-swap.php';
require_once __DIR__ . '/includes/trait-face-reset.php';
require_once __DIR__ . '/includes/trait-admin-requests.php';
require_once __DIR__ . '/includes/trait-leave-admin.php';
require_once __DIR__ . '/includes/trait-leave-holidays.php';
require_once __DIR__ . '/includes/trait-leave-limits.php';
require_once __DIR__ . '/includes/trait-schedule-config.php';
require_once __DIR__ . '/includes/trait-features.php';
require_once __DIR__ . '/includes/trait-employee-admin.php';
require_once __DIR__ . '/includes/trait-employee-accounts.php';
require_once __DIR__ . '/includes/trait-org-chart.php';
require_once __DIR__ . '/includes/trait-org-moves.php';
require_once __DIR__ . '/includes/trait-approval-deadlines.php';
require_once __DIR__ . '/includes/trait-substitutes.php';
require_once __DIR__ . '/includes/trait-shift-history.php';
require_once __DIR__ . '/includes/trait-ramadan.php';   // Ramadan working hours (3.31.186)
require_once __DIR__ . '/includes/trait-advances.php';
require_once __DIR__ . '/includes/trait-hr-letters.php';
require_once __DIR__ . '/includes/trait-schedule-change.php';
require_once __DIR__ . '/includes/trait-occasions.php';
require_once __DIR__ . '/includes/trait-system-health.php';
require_once __DIR__ . '/includes/trait-system-messages.php';
require_once __DIR__ . '/includes/trait-licensing.php';   // Licensing, phase 4: check in with HQ (3.31.197), off without WFO_HQ_URL
require_once __DIR__ . '/includes/trait-my-approvals.php';
require_once __DIR__ . '/includes/trait-org-import.php';
require_once __DIR__ . '/includes/trait-employee-details.php';
require_once __DIR__ . '/includes/trait-employee-import.php';
require_once __DIR__ . '/includes/trait-time-report.php';
require_once __DIR__ . '/includes/trait-settings-pages.php';
require_once __DIR__ . '/includes/trait-achievements-admin.php';
require_once __DIR__ . '/includes/trait-engagement-admin.php';
require_once __DIR__ . '/includes/trait-appearance.php';
require_once __DIR__ . '/includes/trait-dark-mode.php';
require_once __DIR__ . '/includes/trait-insights-pulse.php';
require_once __DIR__ . '/includes/trait-employee-profile.php';
require_once __DIR__ . '/includes/trait-admin-dashboard.php';
require_once __DIR__ . '/includes/trait-attendance-insights.php';
require_once __DIR__ . '/includes/trait-schedule-view.php';
require_once __DIR__ . '/includes/trait-attendance-grid.php';
require_once __DIR__ . '/includes/trait-attendance-cards.php';
require_once __DIR__ . '/includes/trait-leave-view.php';
require_once __DIR__ . '/includes/trait-dashboard-view.php';
require_once __DIR__ . '/includes/trait-my-profile.php';
require_once __DIR__ . '/includes/trait-people-view.php';
require_once __DIR__ . '/includes/trait-app-layout.php';
require_once __DIR__ . '/includes/trait-frontend.php';
require_once __DIR__ . '/includes/trait-pwa.php';
require_once __DIR__ . '/includes/trait-reports.php';
require_once __DIR__ . '/includes/trait-employees.php';
require_once __DIR__ . '/includes/trait-locations.php';
require_once __DIR__ . '/includes/trait-admin.php';
require_once __DIR__ . '/includes/trait-notifications.php';
require_once __DIR__ . '/includes/trait-tasks.php';
require_once __DIR__ . '/includes/trait-corrections.php';
require_once __DIR__ . '/includes/trait-daily-workers.php';
require_once __DIR__ . '/includes/trait-private-files.php';
require_once __DIR__ . '/includes/trait-signin-evidence.php';
require_once __DIR__ . '/includes/trait-offline-screen.php';
require_once __DIR__ . '/includes/trait-office-minimum.php';
require_once __DIR__ . '/includes/trait-week-lock.php';
require_once __DIR__ . '/includes/trait-ai.php';
require_once __DIR__ . '/includes/trait-ai-reports.php';
require_once __DIR__ . '/includes/trait-ai-reports-requests.php';
require_once __DIR__ . '/includes/trait-ai-reports-schedule.php';
require_once __DIR__ . '/includes/trait-leave-files.php';
require_once __DIR__ . '/includes/trait-whatsapp.php';
require_once __DIR__ . '/includes/trait-whatsapp-log.php';
require_once __DIR__ . '/includes/trait-whatsapp-approvals.php';
require_once __DIR__ . '/includes/trait-whatsapp-lid.php';
require_once __DIR__ . '/includes/trait-offline-mode.php';
require_once __DIR__ . '/includes/trait-ai-summary.php';
require_once __DIR__ . '/includes/trait-schedule-planner.php';
require_once __DIR__ . '/includes/trait-services.php';
require_once __DIR__ . '/includes/trait-admin-nav.php';
require_once __DIR__ . '/includes/trait-task-extras.php';
require_once __DIR__ . '/includes/trait-branches.php';
require_once __DIR__ . '/includes/trait-approvals.php';
require_once __DIR__ . '/includes/trait-teams.php';
require_once __DIR__ . '/includes/trait-auto-attendance.php';
require_once __DIR__ . '/includes/trait-achievements.php';
require_once __DIR__ . '/includes/trait-achievements-year.php';
require_once __DIR__ . '/includes/trait-achievements-progress.php';
require_once __DIR__ . '/includes/trait-achievements-month.php';
require_once __DIR__ . '/includes/trait-polls.php';
require_once __DIR__ . '/includes/trait-announcements.php';
require_once __DIR__ . '/includes/trait-announcements-send.php';
require_once __DIR__ . '/includes/trait-journey.php';
require_once __DIR__ . '/includes/trait-journey-tick.php';
require_once __DIR__ . '/includes/trait-journey-leave.php';
require_once __DIR__ . '/includes/trait-office-days.php';
require_once __DIR__ . '/includes/trait-office-days-saved.php';
require_once __DIR__ . '/includes/trait-recognition.php';
require_once __DIR__ . '/includes/trait-departments.php';
require_once __DIR__ . '/includes/trait-presence.php';
require_once __DIR__ . '/includes/trait-privacy.php';
require_once __DIR__ . '/includes/trait-settings-overview.php';
require_once __DIR__ . '/includes/trait-payroll.php';

class EWS_Manager_V31_1 {
    use EWS_Announcements_Trait, EWS_Announcements_Send_Trait, EWS_Journey_Trait, EWS_Journey_Tick_Trait, EWS_Journey_Leave_Trait, EWS_Office_Days_Trait, EWS_Office_Days_Saved_Trait, EWS_Core_Trait, EWS_Schema_Trait, EWS_Work_Time_Trait, EWS_Schedule_Types_Trait, EWS_Breaks_Trait, EWS_Face_Trait, EWS_Permissions_Trait, EWS_Profile_Account_Trait, EWS_Attendance_Trait, EWS_Api_Auth_Trait, EWS_Api_Me_Trait, EWS_Schedule_Api_Trait, EWS_Attendance_Api_Trait, EWS_Leave_Trait, EWS_Leave_Admin_Trait, EWS_Leave_Holidays_Trait, EWS_Leave_Limits_Trait, EWS_Leave_Files_Trait, EWS_Overtime_Trait, EWS_Swap_Trait, EWS_Schedule_Config_Trait, EWS_Features_Trait, EWS_Employee_Admin_Trait, EWS_Employee_Accounts_Trait, EWS_Time_Report_Trait, EWS_Settings_Pages_Trait, EWS_Achievements_Admin_Trait, EWS_Engagement_Admin_Trait, EWS_Appearance_Trait, EWS_Dark_Mode_Trait, EWS_Employee_Profile_Trait, EWS_Admin_Dashboard_Trait, EWS_Attendance_Insights_Trait, EWS_Insights_Pulse_Trait, EWS_Schedule_View_Trait, EWS_Attendance_Grid_Trait, EWS_Attendance_Cards_Trait, EWS_Leave_View_Trait, EWS_Dashboard_View_Trait, EWS_My_Profile_Trait, EWS_People_View_Trait, EWS_App_Layout_Trait, EWS_Face_Reset_Trait, EWS_Admin_Requests_Trait, EWS_Frontend_Trait, EWS_PWA_Trait, EWS_Reports_Trait, EWS_Employees_Trait, EWS_Locations_Trait, EWS_Branches_Trait, EWS_Admin_Trait, EWS_Notifications_Trait, EWS_Tasks_Trait, EWS_Task_Extras_Trait, EWS_Approvals_Trait, EWS_Teams_Trait, EWS_Auto_Attendance_Trait, EWS_Achievements_Trait, EWS_Achievements_Year_Trait, EWS_Achievements_Progress_Trait, EWS_Achievements_Month_Trait, EWS_Polls_Trait, EWS_Recognition_Trait, EWS_Departments_Trait, EWS_Presence_Trait, EWS_Privacy_Trait, EWS_Settings_Overview_Trait, EWS_Payroll_Trait, EWS_Corrections_Trait, EWS_Daily_Workers_Trait, EWS_Private_Files_Trait, EWS_Signin_Evidence_Trait, EWS_Offline_Screen_Trait, EWS_Office_Minimum_Trait, EWS_Week_Lock_Trait, EWS_Ai_Trait, EWS_Ai_Reports_Trait, EWS_Ai_Reports_Requests_Trait, EWS_Ai_Reports_Schedule_Trait, EWS_Ai_Summary_Trait, EWS_Schedule_Planner_Trait, EWS_Services_Trait, EWS_Admin_Nav_Trait, EWS_Org_Chart_Trait, EWS_Org_Moves_Trait, EWS_Org_Import_Trait, EWS_Employee_Details_Trait, EWS_Employee_Import_Trait, EWS_Approval_Deadlines_Trait, EWS_My_Approvals_Trait, EWS_Substitutes_Trait, EWS_Shift_History_Trait, EWS_Ramadan_Trait, EWS_Advances_Trait, EWS_Hr_Letters_Trait, EWS_Schedule_Change_Trait, EWS_Occasions_Trait, EWS_System_Health_Trait, EWS_System_Messages_Trait, EWS_Licensing_Trait, EWS_WhatsApp_Trait, EWS_WhatsApp_Log_Trait, EWS_WhatsApp_Approvals_Trait, EWS_WhatsApp_Lid_Trait, EWS_Offline_Mode_Trait;

    private $employees,$schedule,$leaves,$audit,$time_logs,$locations,$company_calendar;


    function __construct(){
            global $wpdb;
            $this->employees=$wpdb->prefix.'ews_employees';
            $this->schedule=$wpdb->prefix.'ews_schedule';
            $this->leaves=$wpdb->prefix.'ews_leave_requests';
            $this->audit=$wpdb->prefix.'ews_audit_log';
            $this->time_logs=$wpdb->prefix.'ews_time_logs';
            $this->locations=$wpdb->prefix.'ews_locations';
            $this->company_calendar=$wpdb->prefix.'ews_company_calendar';
            /* Schema maintenance is version-gated. The old build ran multiple
               SHOW COLUMNS/dbDelta checks on every front-end page request, which
               made navigation unnecessarily slow. */
            $this->prime_options();
            $this->license_boot();   // Licensing (3.31.197; enforcement 3.31.198): does nothing without WFO_HQ_URL in wp-config.php. Before the features are read.
            $this->maybe_upgrade_schema();
            $this->health_boot();   // System health (3.31.110): does nothing while it is off
            $this->system_messages_boot();   // System messages (3.31.166): does nothing while it is off or nothing is edited
            add_action('init',[$this,'load_textdomain'],1);
            add_shortcode('employee_app',[$this,'app']);
            add_filter('template_include',[$this,'app_fullscreen_template'],99); // Appearance → Full-screen app page
            add_filter('show_admin_bar',[$this,'app_admin_bar']); // no WordPress toolbar in the app for employees
            add_filter('language_attributes',[$this,'dark_mode_html_attr']); // Dark mode (3.31.194): nothing while off
            \WorkforceOne\Api\Hooks::register($this); // REST routes (src/Api/Routes.php)
            add_shortcode('employee_login',[$this,'login_page']);
            add_action('wp_logout',[$this,'after_logout']);
            add_action('wp_login_failed',[$this,'app_login_failed']);
            add_filter('authenticate',[$this,'app_login_empty'],PHP_INT_MAX);
            // An archived or inactive employee's account (3.31.230): their role opens nothing of ours, in wp-admin, the app or the API.
            add_filter('user_has_cap',[$this,'closed_account_caps'],PHP_INT_MAX,4);
            add_action('init',[$this,'access_marks_once'],0);
            add_action('ews_privacy_cleanup',[$this,'access_marks_sync'],10,0);
            add_action('set_user_role',[$this,'access_role_given'],10,2);
            add_action('add_user_role',[$this,'access_role_given'],10,2);
            add_action('admin_init',[$this,'closed_account_gate'],0);
            // Our menu is gone for them, so WordPress refuses the page before admin_init (since 7.2 as one that does not exist): say why.
            add_action('admin_page_access_denied',[$this,'closed_account_gate'],0);
            add_action('wp_admin_page_not_found',[$this,'closed_account_gate'],0);
            add_action('init',[$this,'prevent_dynamic_page_cache'],0);
            add_action('template_redirect',[$this,'prevent_dynamic_page_cache'],0);
            add_action('send_headers',[$this,'send_dynamic_no_cache_headers'],0);
            add_shortcode('employee_schedule',function(){ return $this->app_forced_view('schedule'); });
            add_shortcode('employee_attendance',function(){ return $this->app_forced_view('time'); });
            add_shortcode('employee_reports',function(){ return $this->app_forced_view('reports'); });
            add_action('wp_enqueue_scripts',[$this,'enqueue_frontend_assets']);
            \WorkforceOne\Pwa\Hooks::register($this); // wp_head, wp_footer, manifest and service worker routes (same order as before)
            add_action('admin_menu',[$this,'admin_menu']);
            // The menu in sections with tabs (3.31.88, includes/trait-admin-nav.php).
            add_filter('parent_file',[$this,'admin_nav_parent_file']);
            add_filter('submenu_file',[$this,'admin_nav_submenu_file']);
            add_action('all_admin_notices',[$this,'admin_nav_tabs'],1);
            // Private files: a weekly direct-link check and its warning (3.31.91, includes/trait-private-files.php).
            add_action('admin_init',[$this,'private_files_maybe_check']);
            add_action('admin_post_ews_private_files_check',[$this,'private_files_check_now']);
            // Sign In evidence (3.31.92, includes/trait-signin-evidence.php): attempts sent later, face photos, cleanup.
            add_action('admin_post_ews_signin_offline',[$this,'evidence_offline_report']);
            add_action('admin_post_ews_face_photo',[$this,'face_photo_serve']);
            add_action('ews_privacy_cleanup',[$this,'evidence_cleanup']);
            add_action('all_admin_notices',[$this,'private_files_notice'],2);
            add_action('all_admin_notices',[$this,'ews_schema_notice'],2);   // a database update that did not finish (3.31.92)
            add_action('admin_enqueue_scripts',[$this,'enqueue_admin_ui_foundation']);
            add_action('admin_post_ews31_employee_save',[$this,'employee_save']);
            // Employee accounts by invitation (3.31.200, includes/trait-employee-accounts.php): Send / Resend from the list; off: Access denied.
            add_action('admin_post_ews_employee_invite',[$this,'employee_invite_handler']);
            $this->employee_accounts_hooks();
            add_action('admin_post_ews_kudos_submit',[$this,'recognition_submit']);
            add_action('admin_post_ews31_employee_update',[$this,'employee_update']);
            // An employee's details for letters (HR letters HL2, includes/trait-employee-details.php): the profile's form and the file.
            add_action('admin_post_ews31_employee_details_save',[$this,'employee_details_save']);
            add_action('admin_post_ews31_employee_details_export',[$this,'employee_details_export']);
            add_action('admin_post_ews31_employee_details_import',[$this,'employee_details_import']);
            add_action('admin_post_ews31_employee_details_import_apply',[$this,'employee_details_import_apply']);
            // Adding new employees from a file (3.32.7, includes/trait-employee-import.php); off: Access denied.
            add_action('admin_post_ews31_employees_template',[$this,'employees_template']);
            add_action('admin_post_ews31_employees_import',[$this,'employees_import']);
            add_action('admin_post_ews31_employees_import_apply',[$this,'employees_import_apply']);
            add_action('admin_post_ews31_employees_import_run',[$this,'employees_import_run']);
            // Organization chart (3.31.98, includes/trait-org-moves.php and trait-org-import.php): moves, scheduled moves, the managers file.
            add_action('admin_post_ews_org_move',[$this,'org_move_submit']);
            add_action('admin_post_ews_org_move_cancel',[$this,'org_move_cancel']);
            add_action('admin_post_ews_org_export',[$this,'org_export']);
            add_action('admin_post_ews_org_import',[$this,'org_import_preview']);
            add_action('admin_post_ews_org_import_apply',[$this,'org_import_apply']);
            add_action('ews_privacy_cleanup',[$this,'org_moves_apply_due']);
            add_action('init',[$this,'org_moves_maybe_due'],20);
            add_action('admin_post_ews31_employee_archive',[$this,'employee_archive']);
            add_action('admin_post_ews31_att_single',[$this,'att_single']);
            add_action('admin_post_ews31_att_grid_save',[$this,'att_grid_save']);
            add_action('admin_post_ews31_att_preview',[$this,'att_preview']);
            add_action('admin_post_ews31_att_import',[$this,'att_import']);
            add_action('admin_post_ews_att_cards',[$this,'att_cards_data']);   // the cards' lists (3.31.125); signed-in only
            add_action('admin_post_ews_insights_today',[$this,'insights_today_data']);   // Attendance Insights, Pulse (3.31.195): today again; signed-in only
            add_action('admin_post_ews31_att_sample',[$this,'att_sample']);
            add_action('admin_post_ews31_report_download',[$this,'report_download']);
            add_action('admin_post_ews31_report_xlsx',[$this,'report_xlsx']);
            add_action('admin_post_ews_report_view_save',[$this,'report_view_save']);
            add_action('admin_post_ews_report_view_delete',[$this,'report_view_delete']);
            add_action('admin_post_ews31_report_email',[$this,'report_email']);
            add_action('admin_post_ews31_email_save',[$this,'email_save']);
            add_action('admin_post_ews_smart_nudge_dismiss',[$this,'smart_nudge_dismiss']);
            add_action('admin_post_ews_achievements_settings_save',[$this,'achievements_settings_save']);
            add_action('admin_post_ews_achievement_manual_grant',[$this,'achievement_manual_grant']);
            add_action('admin_post_ews_achievement_award_delete',[$this,'achievement_award_delete']);
            add_action('ews_achievements_month_tick',[$this,'achievement_month_tick']);
            add_action('ews_smart_nudges_tick',[$this,'smart_nudges_cron']);
            add_action('admin_post_ews31_leave_save',[$this,'leave_save']);
            \WorkforceOne\Attendance\Hooks::register($this);
            add_action('admin_post_ews31_time_reset',[$this,'admin_time_reset']);
            add_action('admin_post_ews31_time_save',[$this,'admin_time_save']);
            add_action('admin_post_ews31_time_csv',[$this,'admin_time_csv']);
            add_action('admin_post_ews31_roles_save',[$this,'admin_roles_save']);
            add_filter('ews_ensure_roles',[$this,'roles_ensure_now']);   // hosted sites (3.32.2): tools/update_company.sh
            add_action('admin_post_ews_notification_read',[$this,'notification_read']);
            add_action('admin_post_ews_notification_open',[$this,'notification_open']);
            // Opened from a notification on the phone: marked read (3.31.94).
            add_action('template_redirect',[$this,'notification_mark_landed'],1);
            add_action('admin_init',[$this,'notification_mark_landed'],1);
            add_action('admin_post_ews_notification_read_all',[$this,'notification_read_all']);
            add_action('admin_post_ews_push_subscribe',[$this,'push_subscribe']);
            add_action('admin_post_ews_push_unsubscribe',[$this,'push_unsubscribe']);
            // The service worker's pushsubscriptionchange (3.31.87): proven by the old endpoint, no nonce.
            add_action('admin_post_ews_push_resubscribe',[$this,'push_resubscribe']);
            add_action('admin_post_nopriv_ews_push_resubscribe',[$this,'push_resubscribe']);
            // Offline mode (3.31.183): the phone's key, the server's time, and the presses kept offline (each answers "off" while it is off).
            add_action('template_redirect',[$this,'offline_mode_headers'],2);
            add_action('admin_post_ews_offline_device',[$this,'offline_device_register']);
            add_action('admin_post_ews_offline_anchor',[$this,'offline_anchor']);
            add_action('admin_post_ews_offline_press',[$this,'offline_press_receive']);
            add_action('admin_post_nopriv_ews_offline_press',[$this,'offline_press_nopriv']);
            add_action('admin_post_ews_offline_device_revoke',[$this,'offline_device_revoke']);
            add_action('after_password_reset',function($user){$this->offline_mode_revoke_user($user,'password');});
            add_action('wp_set_password',function($password,$user_id){$this->offline_mode_revoke_user($user_id,'password');},10,2);
            add_action('admin_post_ews_push_test',[$this,'push_test']);
            add_action('admin_post_ews_push_send_test',[$this,'push_send_test']);
            add_action('ews_push_deliver',[$this,'push_deliver'],10,2);
            \WorkforceOne\Leave\Hooks::register($this);
            \WorkforceOne\Overtime\Hooks::register($this);
            \WorkforceOne\Schedule\Hooks::register($this);
            \WorkforceOne\Schedule\ConfigHooks::register($this);
            \WorkforceOne\Schedule\PlannerHooks::register($this);
            \WorkforceOne\Ai\AiHooks::register($this);   // AI on reports (3.31.172): refuses while off
            add_action('admin_post_ews31_features_save',[$this,'features_save_handler']);
            add_action('admin_post_ews31_features_layout',[$this,'features_layout_handler']);   // the new layout's switch (3.31.185)
            \WorkforceOne\Requests\Hooks::register($this);
            \WorkforceOne\Approvals\Hooks::register($this);
            \WorkforceOne\Locations\Hooks::register($this);
            \WorkforceOne\Presence\Hooks::register($this);
            \WorkforceOne\Organization\Hooks::register($this);
            \WorkforceOne\Attendance\AutoHooks::register($this);
            \WorkforceOne\Polls\Hooks::register($this);
            add_action('admin_post_ews_office_days_save',[$this,'office_days_save']);   // a saved result (3.31.221): both refuse while off
            add_action('admin_post_ews_office_days_delete',[$this,'office_days_delete']);
            add_action('admin_post_ews_office_days_export',[$this,'office_days_export']);   // the office days report (3.31.220): refuses while off
            \WorkforceOne\Announcements\Hooks::register($this);   // Announcements (3.31.205): every action refuses while off
            \WorkforceOne\Journey\Hooks::register($this);   // Employee journey (3.31.222): every action refuses while off
            \WorkforceOne\Settings\EngagementHooks::register($this);
            \WorkforceOne\Settings\OverviewHooks::register($this);
            \WorkforceOne\Payroll\Hooks::register($this);
            \WorkforceOne\WhatsApp\Hooks::register($this);   // WhatsApp notifications (3.31.178): off by default
            \WorkforceOne\Messages\Hooks::register($this);   // System messages (3.31.166): its two actions refuse while it is off
            add_action('admin_post_ews_task_save',[$this,'task_save']);
            add_action('admin_post_ews_task_status_update',[$this,'task_status_update']);
            add_action('admin_post_ews_task_delete',[$this,'task_delete']);
            foreach(['task_item_add','task_item_toggle','task_item_delete','task_comment','task_file','task_take','task_repeat_stop'] as $a)add_action('admin_post_ews_'.$a,[$this,$a]);
            add_action('admin_post_ews_tasks_settings_save',[$this,'tasks_settings_save']);
            add_action('ews_tasks_tick',[$this,'tasks_tick']);
            // Attendance corrections (3.31.74)
            foreach(['correction_request','correction_decide','correction_photo','correction_direct','corrections_settings_save','corrections_export'] as $a)add_action('admin_post_ews_'.$a,[$this,$a]);
            add_action('ews_corrections_tick',[$this,'corrections_tick']);
            // Approval deadlines (3.31.100, includes/trait-approval-deadlines.php): remind / move up after working hours.
            add_action('ews_approvals_tick',[$this,'approval_deadlines_tick']);
            // My approvals and My requests (3.31.103, includes/trait-my-approvals.php): withdrawing a waiting request.
            add_action('admin_post_ews_request_withdraw',[$this,'request_withdraw']);
            add_action('admin_post_ews_face_reset_ask',[$this,'face_reset_ask']); // My requests → New request → Face reset (3.31.105)
            // A substitute while a manager is away (3.31.107, includes/trait-substitutes.php).
            add_action('admin_post_ews_substitute_save',[$this,'substitute_save']);
            add_action('admin_post_ews_substitute_end',[$this,'substitute_end']);
            add_action('ews_approvals_tick',[$this,'substitutes_tick']);
            add_action('init',[$this,'substitutes_maybe_sync'],30);
            // Shift history (3.31.108, includes/trait-shift-history.php): a change from a day, and the day it starts.
            add_action('admin_post_ews_shift_period_save',[$this,'shift_period_save']);
            add_action('init',[$this,'shift_history_daily'],31);
            add_action('init',[$this,'ramadan_daily'],32);   // Ramadan working hours (3.31.186): returns at once while off
            // Salary advances (3.31.109, includes/trait-advances.php).
            add_action('admin_post_ews_advance_request_create',[$this,'advance_request_create']);
            add_action('admin_post_ews_advance_respond',[$this,'advance_respond']);
            add_action('admin_post_ews_advance_paid',[$this,'advance_paid']);
            add_action('admin_post_ews_advance_move',[$this,'advance_move']);
            // HR letters (HL3, includes/trait-hr-letters.php): the request, a level's decision, the file; HR's actions on wp-admin → HR letters.
            add_action('admin_post_ews_hr_letter_request',[$this,'hr_letter_request']);
            add_action('admin_post_ews_schedule_change_request',[$this,'schedule_change_request']);   // 3.31.169
            add_action('admin_post_ews_schedule_change_decide',[$this,'schedule_change_decide']);
            add_action('admin_post_ews_hr_letter_respond',[$this,'hr_letter_respond']);
            add_action('admin_post_ews_hr_letter_file',[$this,'hr_letter_file']);
            add_action('admin_post_ews31_hr_letter_action',[$this,'hr_letter_admin_action']);
            add_action('admin_post_ews31_hr_letter_create',[$this,'hr_letter_admin_create']);
            add_action('admin_post_ews31_hr_letter_types_save',[$this,'hr_letter_types_save']);
            add_action('admin_post_ews31_hr_letter_letterhead_save',[$this,'hr_letter_letterhead_save']);
            add_action('admin_post_ews31_hr_letter_preview',[$this,'hr_letter_preview']);
            add_action('admin_post_ews31_hr_letter_image',[$this,'hr_letter_image']);
            // Occasions (3.31.145, includes/trait-occasions.php): an employee hides the decorations until the next occasion.
            add_action('admin_post_ews31_occasion_hide',[$this,'occasion_hide']);
            add_action('ews_office_minimum_tick',[$this,'om_tick']);   // Office minimum weekly reminder (3.31.77)
            add_action('ews_week_lock_tick',[$this,'week_lock_tick']);   // Week lock: tell employees at the cutoff (3.31.121)
            // Daily workers (3.31.76); a worker's own sign-in has no WordPress account (nopriv).
            foreach(['dw_sheet_save'=>'dw_sheet','dw_worker_add'=>'dw_worker_add','dw_move_save'=>'dw_move','dw_change_save'=>'dw_change','dw_change_decide'=>'dw_change_decide','dw_advance_save'=>'dw_advance',
                'dw_paid_save'=>'dw_paid','dw_payout_pdf'=>'dw_payout_pdf','dw_file'=>'dw_file','dw_admin_worker_save'=>'dw_admin_worker','dw_worker_delete'=>'dw_worker_delete','dw_settings_save'=>'dw_settings','dw_export'=>'dw_export','dw_admin_day_save'=>'dw_admin_day'] as $m=>$a)add_action('admin_post_ews_'.$a,[$this,$m]);
            foreach(['dw_worker_login'=>'dw_worker_login','dw_worker_logout'=>'dw_worker_logout','dw_self_signin'=>'dw_self'] as $m=>$a){add_action('admin_post_ews_'.$a,[$this,$m]);add_action('admin_post_nopriv_ews_'.$a,[$this,$m]);}


            add_action('admin_post_ews_notification_settings_save',[$this,'admin_notification_settings_save']);
            add_action('admin_post_ews_notification_policy_save',[$this,'admin_notification_policy_save']);
            add_action('admin_post_ews_profile_photo_save',[$this,'profile_photo_save']);
            add_action('admin_post_ews_profile_password_change',[$this,'profile_password_change']);
            add_action('admin_post_ews_profile_theme_save',[$this,'profile_theme_save']);
            add_action('ews_notifications_cleanup',[$this,'cleanup_notifications']);
            add_action('ews_privacy_cleanup',[$this,'privacy_cleanup_cron']);
            add_filter('cron_schedules',function($s){if(!isset($s['ews_auto_five_minutes']))$s['ews_auto_five_minutes']=['interval'=>300,'display'=>'Every 5 minutes'];if(!isset($s['ews_wa_minute']))$s['ews_wa_minute']=['interval'=>60,'display'=>'Every minute (WhatsApp)'];return $s;});
            // Keep the scheduler present after upgrades/reloads; wp_next_scheduled prevents duplicates.
            if(wp_next_scheduled('ews_auto_attendance_tick')===false) $this->auto_attendance_schedule();
            $this->privacy_schedule();
            if(wp_next_scheduled('ews_smart_nudges_tick')===false) wp_schedule_event(time()+120,'ews_auto_five_minutes','ews_smart_nudges_tick');
            if(wp_next_scheduled('ews_tasks_tick')===false) wp_schedule_event(time()+180,'ews_auto_five_minutes','ews_tasks_tick');
            if(wp_next_scheduled('ews_corrections_tick')===false) wp_schedule_event(time()+240,'ews_auto_five_minutes','ews_corrections_tick');
            if(wp_next_scheduled('ews_approvals_tick')===false) wp_schedule_event(time()+300,'hourly','ews_approvals_tick');
            if(wp_next_scheduled('ews_office_minimum_tick')===false) wp_schedule_event(time()+270,'ews_auto_five_minutes','ews_office_minimum_tick');
            if(wp_next_scheduled('ews_week_lock_tick')===false) wp_schedule_event(time()+285,'ews_auto_five_minutes','ews_week_lock_tick');
            $this->office_days_upgrade();   // the office days report's saved results (3.31.221): only while on and their tables are not made yet; no query else
            $this->announce_schedule();   // Announcements (3.31.205): only while on; no query while off
            $this->journey_schedule();   // Employee journey (3.31.222): the same
            $this->achievement_month_schedule();   // the full month badge (3.31.219): only while on
            $this->whatsapp_schedule();   // WhatsApp (3.31.178): only while on; no query while off
        }

    public function load_textdomain(){
            load_plugin_textdomain('workforce-one',false,dirname(plugin_basename(__FILE__)).'/languages');
        }

    /** The base tables (activation, and again on each schema upgrade so new indexes reach installed sites, 3.31.73). */
    static function base_tables(){
            global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $c=$wpdb->get_charset_collate();
            $e=$wpdb->prefix.'ews_employees';$s=$wpdb->prefix.'ews_schedule';$l=$wpdb->prefix.'ews_leave_requests';$a=$wpdb->prefix.'ews_audit_log';
            dbDelta("CREATE TABLE $e (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,name VARCHAR(190) NOT NULL,domain_name VARCHAR(190) NOT NULL,email VARCHAR(190) NULL,wp_user_id BIGINT UNSIGNED NULL,default_shift_id BIGINT UNSIGNED NULL,attendance_enabled TINYINT(1) NOT NULL DEFAULT 1,active TINYINT(1) NOT NULL DEFAULT 1,last_working_day DATE NULL,name_ar VARCHAR(190) NULL,gender VARCHAR(10) NULL,hire_date DATE NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),UNIQUE KEY domain_name(domain_name),KEY active(active),KEY email(email),KEY wp_user_id(wp_user_id),KEY default_shift_id(default_shift_id)) $c;");
            dbDelta("CREATE TABLE $s (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,employee_id BIGINT UNSIGNED NOT NULL,work_date DATE NOT NULL,status VARCHAR(40) NOT NULL DEFAULT 'Office',note TEXT NULL,updated_by BIGINT UNSIGNED NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),UNIQUE KEY employee_date(employee_id,work_date),KEY work_date(work_date),KEY employee_id(employee_id)) $c;");
            dbDelta("CREATE TABLE {$wpdb->prefix}ews_time_logs (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,employee_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,work_date DATE NOT NULL,event_type VARCHAR(30) NOT NULL,event_at DATETIME NOT NULL,scheduled_status VARCHAR(40) NOT NULL,ip_address VARCHAR(64) NULL,latitude DECIMAL(10,7) NULL,longitude DECIMAL(10,7) NULL,accuracy DECIMAL(10,2) NULL,location_status VARCHAR(30) NULL,distance_meters DECIMAL(12,2) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,source VARCHAR(20) NULL,corrects_id BIGINT UNSIGNED NULL,correction_id BIGINT UNSIGNED NULL,PRIMARY KEY(id),KEY employee_date(employee_id,work_date),KEY event_type(event_type),KEY event_at(event_at),KEY corrects_id(corrects_id),KEY work_date_at(work_date,event_at)) $c;");
            dbDelta("CREATE TABLE $l (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,employee_id BIGINT UNSIGNED NOT NULL,leave_type VARCHAR(40) NOT NULL DEFAULT 'Vacation',start_date DATE NOT NULL,end_date DATE NOT NULL,reason TEXT NULL,status VARCHAR(30) NOT NULL DEFAULT 'Pending',requested_by BIGINT UNSIGNED NULL,approved_by BIGINT UNSIGNED NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),KEY employee_id(employee_id),KEY dates(start_date,end_date),KEY status(status)) $c;");
            dbDelta("CREATE TABLE $a (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,user_id BIGINT UNSIGNED NULL,action VARCHAR(80) NOT NULL,entity VARCHAR(80) NOT NULL,entity_id BIGINT UNSIGNED NULL,details TEXT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),KEY user_id(user_id),KEY entity(entity,entity_id),KEY created_at(created_at)) $c;");
            dbDelta("CREATE TABLE {$wpdb->prefix}ews_tasks (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                title VARCHAR(255) NOT NULL,
                description LONGTEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'todo',
                priority VARCHAR(20) NOT NULL DEFAULT 'normal',
                due_date DATE NULL,
                assigned_to BIGINT UNSIGNED NULL,
                created_by BIGINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                completed_at DATETIME NULL,
                PRIMARY KEY  (id),
                KEY assigned_to (assigned_to),
                KEY created_by (created_by),
                KEY status (status),
                KEY priority (priority),
                KEY due_date (due_date)
            ) $c;");
            $n=$wpdb->prefix.'ews_notifications';
            dbDelta("CREATE TABLE $n (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,user_id BIGINT UNSIGNED NOT NULL,title VARCHAR(190) NOT NULL,message TEXT NOT NULL,type VARCHAR(30) NOT NULL DEFAULT 'info',entity VARCHAR(80) NULL,entity_id BIGINT UNSIGNED NULL,is_read TINYINT(1) NOT NULL DEFAULT 0,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,read_at DATETIME NULL,PRIMARY KEY(id),KEY user_unread(user_id,is_read),KEY created_at(created_at),KEY entity(entity,entity_id)) $c;");
            $p=$wpdb->prefix.'ews_push_subscriptions';
            dbDelta("CREATE TABLE $p (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,user_id BIGINT UNSIGNED NOT NULL,endpoint TEXT NOT NULL,endpoint_hash CHAR(64) NOT NULL,p256dh TEXT NOT NULL,auth TEXT NOT NULL,content_encoding VARCHAR(30) NULL,user_agent TEXT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),UNIQUE KEY endpoint_hash(endpoint_hash),KEY user_id(user_id)) $c;");
        }

    static function activate(){
            ob_start();
            $lost=self::lost_tables();   // a plugin switched off and on again after a table was lost (3.31.231)
            self::base_tables();
            self::lost_tables_remade($lost);
            delete_option('ews_access_marked');   // somebody may have been archived while an older version was on (3.31.230)
            self::activate_vapid_keys();
            add_option('ews_vapid_subject','mailto:'.get_option('admin_email','admin@example.com'));

            add_option('ews_notification_retention_days',90);
            if(!wp_next_scheduled('ews_notifications_cleanup')) wp_schedule_event(time()+3600,'daily','ews_notifications_cleanup');
            add_option('ews_attendance_emails','');
            add_option('ews_location_enforcement',0);
            add_option('ews_location_name','Office HQ');
            add_option('ews_location_latitude','');
            add_option('ews_location_longitude','');
            add_option('ews_location_radius',200);
            add_option('ews_feature_tasks',false,'',false);
            // AI on reports (3.31.172): deactivating cleared the summary's hourly tick; it comes back with the plugin while the summary is on.
            if(get_option('ews_feature_ai_summary') && !wp_next_scheduled('ews_ai_summary_tick')) wp_schedule_event(time()+300,'hourly','ews_ai_summary_tick');
            ob_end_clean();
        }

    static function activate_vapid_keys(){
            if(get_option('ews_vapid_public_key','') && get_option('ews_vapid_private_key','')) return true;
            if(!function_exists('openssl_pkey_new')) return false;
            $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);
            if(!$key)return false;
            if(!openssl_pkey_export($key,$private_pem))return false;
            $details=openssl_pkey_get_details($key);
            if(empty($details['ec']['x'])||empty($details['ec']['y']))return false;
            $public="\x04".$details['ec']['x'].$details['ec']['y'];
            $b64=function($v){return rtrim(strtr(base64_encode($v),'+/','-_'),'=');};
            update_option('ews_vapid_public_key',$b64($public),false);
            update_option('ews_vapid_private_key',$private_pem,false);
            return true;
        }

    /** Every scheduled event of the plugin (3.31.119: also those with arguments), on every site when deactivated for the network. */
    static function deactivate($network_wide=false){
        if(is_multisite() && $network_wide){
            foreach(get_sites(['fields'=>'ids','number'=>0]) as $site_id){switch_to_blog((int)$site_id);\WorkforceOne\Support\Lifecycle::clearCron();restore_current_blog();}
            return;
        }
        \WorkforceOne\Support\Lifecycle::clearCron();
    }

}

register_activation_hook(__FILE__, ['EWS_Manager_V31_1','activate']);
register_deactivation_hook(__FILE__, ['EWS_Manager_V31_1','deactivate']);

/*
 * Do not construct the plugin object during the WordPress plugin-activation
 * request. The activation callback is static and does not need the object.
 */
$ews_activation_request=(is_admin() && isset($_REQUEST['action']) && in_array($_REQUEST['action'],['activate','activate-plugin'],true)); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only detects a plugin activation request; nothing is saved
if(!$ews_activation_request){
    new EWS_Manager_V31_1();
}
