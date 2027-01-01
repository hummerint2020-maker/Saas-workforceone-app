<?php
namespace WorkforceOne\Support;

if (!defined('ABSPATH')) exit;

/**
 * What the database update must leave behind (3.31.92): the tables every site has, and the columns
 * added to existing tables in later versions (an ALTER that failed used to go unnoticed: the update
 * was marked done anyway). Tables of features are created by their own routines whose errors the
 * update collects. Pure: no WordPress calls.
 */
final class SchemaCheck
{
    /** Tables without the prefix. */
    public const TABLES = [
        'ews_employees', 'ews_schedule', 'ews_time_logs', 'ews_leave_requests', 'ews_audit_log', 'ews_notifications',
        'ews_break_sessions', 'ews_locations', 'ews_departments', 'ews_teams', 'ews_team_members', 'ews_approval_workflows',
        'ews_approval_requests', 'ews_approval_steps', 'ews_leave_types', 'ews_leave_balances', 'ews_overtime_requests',
        'ews_early_leave_requests', 'ews_face_profiles', 'ews_push_subscriptions', 'ews_pay_rates', 'ews_payroll_runs',
        'ews_payslips', 'ews_pay_adjustments', 'ews_attendance_corrections', 'ews_employee_branches', 'ews_signin_attempts',
        'ews_hr_letters', 'ews_schedule_change_requests', 'ews_schedule_change_days',
        'ews_company_calendar', 'ews_leave_schedule_snapshots', 'ews_employee_shift_periods', 'ews_shift_versions', 'ews_salary_advances', 'ews_advance_instalments',
    ];

    /**
     * What pay is worked out from (3.31.231, docs/tasks/money-atomic.md §13). The update makes these on every site, whatever is switched on, so one that is not there is
     * gone, with what was in it: no month is closed without it.
     */
    public const MONEY = [
        'ews_employees', 'ews_schedule', 'ews_time_logs', 'ews_break_sessions', 'ews_overtime_requests', 'ews_company_calendar', 'ews_early_leave_requests',
        'ews_leave_requests', 'ews_leave_schedule_snapshots', 'ews_leave_types', 'ews_pay_rates', 'ews_pay_adjustments', 'ews_payroll_runs', 'ews_payslips',
        'ews_attendance_corrections', 'ews_employee_shift_periods', 'ews_shift_versions', 'ews_salary_advances', 'ews_advance_instalments',
    ];
    /** The version whose update made the last of them: a site whose database is at least that had them all. */
    public const MONEY_SINCE = '3.31.109';
    /** Made with their feature, and read for pay only once its option says that they were. */
    public const MONEY_MADE = ['ews_journeys'];

    /** Columns added to a table after it was first created. */
    public const COLUMNS = [
        'ews_employees' => ['email', 'wp_user_id', 'default_shift_id', 'attendance_enabled', 'department_id', 'last_working_day', 'job_title', 'name_ar', 'gender', 'hire_date'],
        'ews_time_logs' => ['source', 'corrects_id', 'correction_id', 'location_id', 'branch_flag', 'photo_key'],
        'ews_schedule' => ['location_id'],
        'ews_notifications' => ['link'],
        'ews_api_tokens' => ['grace_uses'],
        'ews_schedule_swaps' => ['decided_by', 'decided_at'],
        'ews_leave_requests' => ['cancel_from'],
        'ews_employee_achievements' => ['period'],
        'ews_shift_versions' => ['sign_in_early_minutes'],
    ];

    /** A key that replaced another one: table => [the new key, the one that must be gone]. dbDelta drops none, and a failed ALTER is easy to miss. */
    public const KEYS = [
        'ews_employee_achievements' => ['employee_achievement_period', 'employee_achievement'],
    ];

    /**
     * @param string[] $tables the plugin's tables that exist (without the prefix)
     * @param array<string,string[]> $columns table => its columns
     * @return string[] what is missing ("ews_x", "ews_x.col")
     */
    public static function missing(array $tables, array $columns): array
    {
        $have = array_flip($tables);
        $out = [];
        foreach (self::TABLES as $t) if (!isset($have[$t])) $out[] = $t;
        foreach (self::COLUMNS as $t => $cols) {
            if (!isset($have[$t])) continue;
            $present = array_flip(array_map('strtolower', $columns[$t] ?? []));
            foreach ($cols as $c) if (!isset($present[$c])) $out[] = $t . '.' . $c;
        }
        return $out;
    }

    /**
     * @param array<string,string[]> $keys table => the names of its keys; a table that is not there is left out
     * @return string[] what did not work ("ews_x key y", "ews_x old key z")
     */
    public static function wrongKeys(array $keys): array
    {
        $out = [];
        foreach (self::KEYS as $t => [$new, $old]) {
            if (!isset($keys[$t])) continue;
            if (!in_array($new, $keys[$t], true)) $out[] = $t . ' key ' . $new;
            if (in_array($old, $keys[$t], true)) $out[] = $t . ' old key ' . $old;
        }
        return $out;
    }
}
