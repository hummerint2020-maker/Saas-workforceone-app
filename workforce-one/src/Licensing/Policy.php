<?php
namespace WorkforceOne\Licensing;

if (!defined('ABSPATH')) exit;

/**
 * What each mode allows (docs/tasks/licensing-enforce.md §4.2), as data. Deny by default: an admin-post action or a
 * REST route that is not listed here is refused in limited, blocked and setup. In limited only sign in/out, breaks,
 * planning the schedule, viewing, exports and the user's own account and devices keep working; in blocked only the exports (for the admin);
 * in setup nothing but the way back. "Ask HQ now" works in every mode.
 */
final class Policy
{
    public const ALWAYS = ['ews_license_refresh'];

    /** Sign in/out, breaks, presence, daily-worker attendance. */
    public const ATTENDANCE = [
        'ews31_time_event', 'ews_break_start', 'ews_break_resume',
        'ews_offline_press', 'ews_offline_anchor', 'ews_offline_device', 'ews_signin_offline',
        'ews_presence_qr_signin', 'ews_presence_verify', 'ews_presence_request',
        'ews_dw_worker_login', 'ews_dw_worker_logout', 'ews_dw_self', 'ews_dw_sheet',
    ];

    /**
     * Planning the schedule on the Attendance page (3.32.5, docs/tasks/limited-schedule.md): without a planned day nobody can sign in.
     * Only from today on and never a leave: Schedule\LimitedPlan, checked by each of the saves. The planner's Gemini box stays paused.
     */
    public const PLANNING = [
        'ews31_att_grid_save', 'ews31_att_preview', 'ews31_att_import',
        'ews_sp_plan', 'ews_sp_edit', 'ews_sp_refresh', 'ews_sp_discard', 'ews_sp_apply',
    ];

    /** Downloads: read only; the handlers still check capabilities. */
    public const EXPORTS = [
        'ews31_report_download', 'ews31_report_xlsx', 'ews31_time_csv', 'ews31_att_sample',
        'ews31_employee_details_export', 'ews_org_export', 'ews31_requests_export', 'ews_settings_export',
        'ews_payroll_export', 'ews_payroll_pdf', 'ews_payslip_pdf',
        'ews_corrections_export', 'ews_dw_export', 'ews_dw_payout_pdf', 'ews_poll_export', 'ews_whatsapp_log_export', 'ews_schedule_pdf',
        'ews_announce_export', 'ews_office_days_export',
    ];

    /** Viewing files and data, and the user's own view state. */
    public const VIEWING = [
        'ews_face_photo', 'ews_leave_file', 'ews_task_file', 'ews_dw_file', 'ews_correction_photo', 'ews_hr_letter_file',
        'ews31_hr_letter_image', 'ews31_hr_letter_preview', 'ews_att_cards', 'ews_insights_today',
        'ews_notification_open', 'ews_notification_read', 'ews_notification_read_all',
        'ews_smart_nudge_dismiss', 'ews31_occasion_hide', 'ews_report_view_save', 'ews_report_view_delete', 'ews_private_files_check',
        // Announcements (3.32.0): their files, and "I have read it" for one that was already sent; writing, sending and changing one is paused.
        'ews_announce_file', 'ews_announce_confirm',
    ];

    /** The user's own account and devices. */
    public const ACCOUNT = [
        'ews_profile_password_change', 'ews_profile_theme_save',
        'ews_push_subscribe', 'ews_push_unsubscribe', 'ews_push_resubscribe', 'ews_offline_device_revoke',
    ];

    /** REST routes allowed in limited besides every GET/HEAD/OPTIONS, as "METHOD path" from Api\Routes::table(). */
    public const REST_LIMITED = [
        'POST /auth/login', 'POST /auth/refresh', 'POST /auth/logout', 'POST /face/verify', 'POST /face/enroll',
        'DELETE /me/devices/(?P<id>[a-f0-9]{32})', 'POST /daily-workers/sites/(?P<id>\d+)/day',
    ];

    /** REST routes allowed in blocked and setup. */
    public const REST_CLOSED = ['GET /meta', 'POST /auth/logout'];

    public const OWN_PREFIXES = ['ews_', 'ews31_'];

    /** Whether an admin-post action belongs to this plugin (others are not judged). */
    public static function isOwnAction(string $action): bool
    {
        foreach (self::OWN_PREFIXES as $p) {
            if (strncmp($action, $p, strlen($p)) === 0) return true;
        }
        return false;
    }

    /** @return list<string> the admin-post actions a mode allows ('full' allows everything) */
    public static function actions(string $mode): array
    {
        switch ($mode) {
            case 'limited':
                return array_merge(self::ALWAYS, self::ATTENDANCE, self::PLANNING, self::EXPORTS, self::VIEWING, self::ACCOUNT);
            case 'blocked':
                return array_merge(self::ALWAYS, self::EXPORTS);
            default:
                return self::ALWAYS;
        }
    }

    /** @param mixed $action as sent ($_REQUEST['action']); anything but a string is refused outside full */
    public static function allowsAction(string $mode, $action): bool
    {
        if ($mode === 'full') return true;
        if (!is_string($action)) return false;
        if (!self::isOwnAction($action)) return true;
        return in_array($action, self::actions($mode), true);
    }

    /** @param string $route the route path as registered (Routes::table() "path") */
    public static function allowsRoute(string $mode, string $method, string $route): bool
    {
        if ($mode === 'full') return true;
        $method = strtoupper($method);
        $key = $method . ' ' . $route;
        if ($mode === 'limited') {
            return in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) || in_array($key, self::REST_LIMITED, true);
        }
        return in_array($key, self::REST_CLOSED, true);
    }
}
