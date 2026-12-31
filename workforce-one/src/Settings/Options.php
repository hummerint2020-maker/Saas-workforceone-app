<?php
namespace WorkforceOne\Settings;

if (!defined('ABSPATH')) exit;

use WorkforceOne\Payroll\PayRules;
use WorkforceOne\Reports\Capacity;

/**
 * Every setting Workforce One keeps in the WordPress options table: what it is, where it is edited
 * and the value used when nothing is saved. Code reads a setting through the plugin's option()
 * helper, which falls back to the default here, so a default is changed in this file only.
 * tests/unit/OptionsTest.php fails when code reads an option that is not listed here, or passes
 * get_option() a different default.
 *
 * Kinds:
 *  - bool, int, number (decimal), text, days (weekday numbers, Sunday = 0): plain values.
 *  - grouped: an array with its own built-in defaults, kept with the code that uses them
 *    ('builtin' describes them); the plugin compares the effective value with them. 'default' is only
 *    what get_option() falls back to.
 *  - secret: never shown or exported, only whether it is set.
 *  - data: employee data stored as an option; only counted.
 * 'internal' marks bookkeeping the plugin writes itself; 'legacy' marks values kept for old data.
 * Names and stored shapes must not change: saved data on every site depends on them.
 *
 * Pure: no WordPress calls.
 */
final class Options
{
    /** Per-kiosk secrets are stored as this prefix + the kiosk id. */
    public const KIOSK_KEY_PREFIX = 'ews_presence_kiosk_key_';
    /** The row standing for all kiosk secrets. */
    public const KIOSK_KEYS = 'ews_presence_kiosk_key_*';

    public const GROUPS = [
        'schedule' => 'Attendance & Schedule',
        'locations' => 'Locations & Presence',
        'requests' => 'Early Leave & Breaks',
        'features' => 'Features',
        'face' => 'Face Sign In',
        'app' => 'Employee App',
        'engagement' => 'Engagement',
        'notifications' => 'Notifications',
        'access' => 'Access',
        'privacy' => 'Privacy',
        'payroll' => 'Payroll',
        'system' => 'System',
    ];

    private const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    private const ALL = [
        // Attendance & Schedule
        'ews_grace_period' => ['group' => 'schedule', 'label' => 'Grace period before Late', 'kind' => 'int', 'default' => 10, 'unit' => 'min', 'page' => 'ews31-schedule-config'],
        'ews_absent_after_minutes' => ['group' => 'schedule', 'label' => 'A no-show on a shift is Absent today after', 'kind' => 'int', 'default' => 120, 'unit' => 'min', 'page' => 'ews31-schedule-config'],
        'ews_allow_overnight_shift' => ['group' => 'schedule', 'label' => 'Overnight shifts allowed', 'kind' => 'bool', 'default' => 0, 'page' => 'ews31-schedule-config'],
        'ews_working_days' => ['group' => 'schedule', 'label' => 'Working days', 'kind' => 'days', 'default' => [0, 1, 2, 3, 4], 'page' => 'ews31-schedule-config'],
        'ews_shifts' => ['group' => 'schedule', 'label' => 'Shifts', 'kind' => 'grouped', 'default' => [], 'builtin' => 'one Standard shift, 08:00–17:00', 'page' => 'ews31-schedule-config'],
        'ews_working_hours' => ['group' => 'schedule', 'label' => 'Company working hours (employees without a shift)', 'kind' => 'grouped', 'default' => [], 'builtin' => '08:00–17:00', 'page' => 'ews31-schedule-config'],
        'ews_schedule_types_config' => ['group' => 'schedule', 'label' => 'Schedule types', 'kind' => 'grouped', 'default' => [], 'builtin' => 'Office, WFH, Vacation, Business Trip, Training Course', 'page' => 'ews31-schedule-config'],
        'ews_attendance_emails' => ['group' => 'schedule', 'label' => 'Attendance email recipients', 'kind' => 'text', 'default' => '', 'page' => 'ews31-email'],

        // Locations & Presence
        'ews_location_latitude' => ['group' => 'locations', 'label' => 'Fallback location latitude (employees without a work location)', 'kind' => 'text', 'default' => '', 'legacy' => true],
        'ews_location_longitude' => ['group' => 'locations', 'label' => 'Fallback location longitude', 'kind' => 'text', 'default' => '', 'legacy' => true],
        'ews_location_radius' => ['group' => 'locations', 'label' => 'Fallback location radius', 'kind' => 'int', 'default' => 200, 'unit' => 'm', 'legacy' => true],
        'ews_location_name' => ['group' => 'locations', 'label' => 'Old single-location name (no longer used)', 'kind' => 'text', 'default' => 'Office HQ', 'legacy' => true],
        'ews_location_enforcement' => ['group' => 'locations', 'label' => 'Old single-location enforcement (no longer used)', 'kind' => 'int', 'default' => 0, 'legacy' => true],
        'ews_presence_qr_signin' => ['group' => 'locations', 'label' => 'QR Sign In at kiosks', 'kind' => 'bool', 'default' => 0, 'page' => 'ews31-features'],
        'ews_presence_verification' => ['group' => 'locations', 'label' => 'Presence verification requests', 'kind' => 'bool', 'default' => 0, 'page' => 'ews31-features'],
        'ews_presence_request_minutes' => ['group' => 'locations', 'label' => 'Time to answer a presence request', 'kind' => 'int', 'default' => 3, 'unit' => 'min', 'page' => 'ews31-features'],
        'ews_capacity_warn_percent' => ['group' => 'locations', 'label' => 'Location Capacity: near capacity from', 'kind' => 'int', 'default' => Capacity::WARN_PCT, 'unit' => '% of seats', 'page' => 'ews31-multi-locations'],
        self::KIOSK_KEYS => ['group' => 'locations', 'label' => 'Kiosk secrets', 'kind' => 'secret', 'default' => '', 'page' => 'ews31-presence-kiosks'],

        // Early Leave & Breaks
        'ews_early_leave_max_minutes' => ['group' => 'requests', 'label' => 'Early leave: max per request', 'kind' => 'int', 'default' => 120, 'unit' => 'min', 'page' => 'ews31-features'],
        'ews_early_leave_monthly_minutes' => ['group' => 'requests', 'label' => 'Early leave: monthly allowance', 'kind' => 'int', 'default' => 240, 'unit' => 'min', 'page' => 'ews31-features'],
        'ews_early_leave_self' => ['group' => 'requests', 'label' => 'Early leave: a manager may decide their own request', 'kind' => 'bool', 'default' => 1, 'page' => 'ews31-features'],
        'ews_early_leave_office_only' => ['group' => 'requests', 'label' => 'Early leave only on Office days', 'kind' => 'bool', 'default' => 1, 'page' => 'ews31-features'],
        'ews_feature_breaks' => ['group' => 'requests', 'label' => 'Breaks', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_breaks_per_day' => ['group' => 'requests', 'label' => 'Breaks per day', 'kind' => 'int', 'default' => 3, 'page' => 'ews31-features'],
        'ews_break_duration_minutes' => ['group' => 'requests', 'label' => 'Break length', 'kind' => 'int', 'default' => 30, 'unit' => 'min', 'page' => 'ews31-features'],
        'ews_break_manager_alert_minutes' => ['group' => 'requests', 'label' => 'Alert the manager after a break of', 'kind' => 'int', 'default' => 45, 'unit' => 'min', 'page' => 'ews31-features'],
        'ews_feature_employee_accounts' => ['group' => 'features', 'label' => 'Employee accounts by invitation (the Add form makes the account: an email invitation, a password, an existing user or none; 3.31.200)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_employee_import' => ['group' => 'features', 'label' => 'Adding employees from a file (a template, a preview, then everyone at once within the plan; 3.32.7)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_break_escalation_company_admin' => ['group' => 'requests', 'label' => 'Long-break alerts reach the company admin (not the support account on a hosted site; 3.31.199)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],

        // Features
        'ews_feature_overtime' => ['group' => 'features', 'label' => 'Overtime requests', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        // 3.31.225 (docs/tasks/early-sign-in.md); autoloaded, so nothing is read while off.
        'ews_overtime_opens_sign_in' => ['group' => 'features', 'label' => 'Sign In opens at the start of approved overtime before the shift (while Overtime requests is on)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_tasks' => ['group' => 'features', 'label' => 'Tasks', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_my_approvals' => ['group' => 'features', 'label' => 'My approvals and My requests (the approvals inbox in the app)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_hub_reports' => ['group' => 'features', 'label' => 'Requests Hub reports (a Reports tab: every request in every status, view only, CSV and Excel; 3.31.159)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_my_requests_leave' => ['group' => 'features', 'label' => 'Leave in My requests (balances, asking to cancel an approved leave, the leave history; 3.31.158)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_my_requests_cx_balance' => ['group' => 'features', 'label' => 'Corrections balance in My requests (the attendance corrections left this month, in "Your balance"; 3.31.163)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_leave_return' => ['group' => 'features', 'label' => 'Leave return (back at work on any day of a leave, more than one change, HR records a return, approved leave days locked in the schedule, the changed leave days report; 3.31.161)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_leave_holidays' => ['group' => 'features', 'label' => 'Company holidays are not leave days (new leaves skip them; HR gives back the days charged before; 3.31.162)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_leave_page' => ['group' => 'features', 'label' => 'The Leave page in the app (off: it goes to My requests; only with Leave in My requests on)', 'kind' => 'bool', 'default' => true, 'page' => 'ews31-features'],
        'ews_shift_history_synced' => ['group' => 'schedule', 'label' => 'Shift history: the last day its new periods were applied', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_shift_history_checked' => ['group' => 'schedule', 'label' => 'Shift history: when it was checked once for gaps (3.31.119)', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_feature_app_api' => ['group' => 'features', 'label' => 'Mobile app API (my profile and screens, my schedule, today\'s attendance, for the Android and iPhone apps)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_api_refresh_safe' => ['group' => 'features', 'label' => 'Safer app sign-in refresh (several refreshes at once or a retry keep the phone signed in; a database error does not sign it out)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_health' => ['group' => 'system', 'label' => 'System health (page times, queries, memory, PHP errors, scheduled jobs)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_health_sample_rate' => ['group' => 'system', 'label' => 'System health: share of requests with query detail', 'kind' => 'int', 'default' => 10, 'unit' => '%', 'page' => 'ews31-features'],
        'ews_health_retention_days' => ['group' => 'system', 'label' => 'System health: days of daily history kept', 'kind' => 'int', 'default' => 90, 'unit' => 'days', 'page' => 'ews31-features'],
        'ews_health_settings' => ['group' => 'system', 'label' => 'System health: thresholds, notice and email alert', 'kind' => 'grouped', 'default' => [], 'builtin' => 'slow 2 s, 150 queries, 80% memory, notice on, email off', 'page' => 'ews31-system-health'],
        'ews_health_schema' => ['group' => 'system', 'label' => 'System health: schema version', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_health_cron_last' => ['group' => 'system', 'label' => 'System health: last run of each scheduled job', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        'ews_health_alerts' => ['group' => 'system', 'label' => 'System health: open alerts', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        'ews_health_findings' => ['group' => 'system', 'label' => 'System health: the latest "Look at this first" list', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        'ews_license_state' => ['group' => 'system', 'label' => 'Licensing: the last check with Workforce One HQ and the last verified licence (only while WFO_HQ_URL is set)', 'kind' => 'data', 'default' => [], 'internal' => true],
        'ews_health_mail' => ['group' => 'system', 'label' => 'System health: emails sent today', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        'ews_health_full' => ['group' => 'system', 'label' => 'System health: row limit reached', 'kind' => 'bool', 'default' => false, 'internal' => true],
        'ews_health_late' => ['group' => 'system', 'label' => 'System health: scheduled jobs that were late at the last summary', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        'ews_health_purged' => ['group' => 'system', 'label' => 'System health: day of the last clean-up', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_health_rollup_at' => ['group' => 'system', 'label' => 'System health: time of the last summary', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_health_insert_error' => ['group' => 'system', 'label' => 'System health: why the daily rows were last written one at a time', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        'ews_feature_advances' => ['group' => 'features', 'label' => 'Salary advances (approvals)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_hr_letters' => ['group' => 'features', 'label' => 'HR letters (approvals)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_hr_letters' => ['group' => 'features', 'label' => 'HR letters: languages, default addressee, "Other", one open request, a new type\'s delivery, currency names', 'kind' => 'grouped', 'default' => [], 'builtin' => 'Arabic and English, "To whom it may concern", Other on, one open request, new types request only', 'page' => 'ews31-features'],
        'ews_feature_occasions' => ['group' => 'features', 'label' => 'Occasions (decorations)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_system_messages' => ['group' => 'features', 'label' => 'System messages (edit the texts the system shows)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_message_overrides' => ['group' => 'features', 'label' => 'System messages: the edited texts, by language', 'kind' => 'data', 'default' => [], 'page' => 'ews31-system-messages'],
        'ews_occasions' => ['group' => 'features', 'label' => 'Occasions: the occasion on, how it shows, last day, kiosks, birthdays, picked people, the cake, the words', 'kind' => 'grouped', 'default' => [], 'builtin' => 'No occasion, top bar and background, kiosks on, birthdays off, the cake for the birthday person, built-in words', 'page' => 'ews31-features'],
        'ews_hr_letter_types' => ['group' => 'features', 'label' => 'HR letters: the letter types and their templates', 'kind' => 'grouped', 'default' => [], 'builtin' => 'five types: employment and salary certificates (PDF), experience and embassy letters (uploaded), bank letter (request only)', 'page' => 'ews31-hr-letters'],
        'ews_hr_letter_letterhead' => ['group' => 'features', 'label' => 'HR letters: the letterhead (company, address, signatory, footer, logo, signature, stamp)', 'kind' => 'grouped', 'default' => [], 'builtin' => 'the site name, no images', 'page' => 'ews31-hr-letters'],
        'ews_hr_letters_ever' => ['group' => 'features', 'label' => 'HR letters: a letter was asked for once (keeps the HR letters page while the feature is off)', 'kind' => 'bool', 'default' => false, 'internal' => true],
        'ews_advance_settings' => ['group' => 'features', 'label' => 'Salary advances: the most (months of salary, a fixed amount), instalments, one open, months with the company', 'kind' => 'grouped', 'default' => [], 'builtin' => 'one month of salary, 12 instalments, one open at a time', 'page' => 'ews31-features'],
        'ews_feature_substitutes' => ['group' => 'features', 'label' => 'A substitute while a manager is away (approvals)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_substitute_settings' => ['group' => 'features', 'label' => 'Substitutes: the manager can still decide, on return, who can be one, asked with leave', 'kind' => 'grouped', 'default' => [], 'builtin' => 'the manager decides too; what waits goes back; anyone; asked, optional', 'page' => 'ews31-features'],
        'ews_substitutes_next_sync' => ['group' => 'features', 'label' => 'Substitutes: next check of their start and end', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_substitutes_due_at' => ['group' => 'features', 'label' => 'Substitutes: when the next start or end is due (3.31.151)', 'kind' => 'text', 'default' => null, 'internal' => true],
        'ews_approval_reject_note' => ['group' => 'features', 'label' => 'Approval workflows: a reason is needed to reject (per workflow)', 'kind' => 'grouped', 'default' => [], 'builtin' => 'Attendance Correction only', 'page' => 'ews31-approvals'],
        'ews_approval_overdue' => ['group' => 'features', 'label' => 'Approval workflows: a request is overdue after (working hours, per workflow)', 'kind' => 'grouped', 'default' => [], 'builtin' => 'the reminder time, or 24 working hours', 'page' => 'ews31-approvals'],
        'ews_feature_corrections' => ['group' => 'features', 'label' => 'Attendance corrections', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_correction_settings' => ['group' => 'features', 'label' => 'Attendance corrections: kinds, deadline, limit, reminder', 'kind' => 'grouped', 'default' => [], 'builtin' => 'all kinds; 7 days; 3 a month, then HR; earlier Sign In to HR; reminder 19:00', 'page' => 'ews31-corrections'],
        'ews_approval_allow_self' => ['group' => 'features', 'label' => 'Approval workflows: may the requester approve their own request (per workflow; before 3.31.100)', 'kind' => 'grouped', 'default' => [], 'builtin' => 'allowed in every workflow', 'page' => 'ews31-approvals'],
        'ews_approval_self_rule' => ['group' => 'features', 'label' => 'Approval workflows: when the approver is the requester (they decide, the next level, or administrators; per workflow)', 'kind' => 'grouped', 'default' => [], 'builtin' => 'as Own requests was saved before (they decide)', 'page' => 'ews31-approvals'],
        'ews_approval_deadlines' => ['group' => 'features', 'label' => 'Approval workflows: remind and move up after working hours (per workflow)', 'kind' => 'grouped', 'default' => [], 'builtin' => 'never', 'page' => 'ews31-approvals'],
        'ews_approval_settings' => ['group' => 'features', 'label' => 'Approval workflows: who HR and Finance are, the working day the deadlines count in', 'kind' => 'grouped', 'default' => [], 'builtin' => 'HR and Finance not set; 09:00–17:00', 'page' => 'ews31-approvals'],
        'ews_feature_schedule_planner' => ['group' => 'features', 'label' => 'Schedule planner (Plan the week on the Attendance page: a draft of the empty days, administrators only; 3.31.170)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_schedule_planner' => ['group' => 'features', 'label' => 'Schedule planner: office days a week, preferred days, fair rotation', 'kind' => 'grouped', 'default' => [], 'builtin' => '3 office days a week; preferred days and fair rotation on', 'page' => 'ews31-features'],
        'ews_feature_planner_gemini' => ['group' => 'features', 'label' => 'Schedule planner: Gemini assistant (sends the planned week to Google)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_planner_gemini_key' => ['group' => 'features', 'label' => 'Schedule planner: Gemini API key (sealed)', 'kind' => 'secret', 'default' => '', 'page' => 'ews31-features'],
        'ews_ai_report_provider' => ['group' => 'features', 'label' => 'Report questions provider', 'kind' => 'text', 'default' => 'gemini', 'page' => 'ews31-features'],
        'ews_ai_groq_key' => ['group' => 'features', 'label' => 'Report questions: Groq API key (sealed)', 'kind' => 'secret', 'default' => '', 'page' => 'ews31-features'],
        'ews_planner_gemini_model' => ['group' => 'features', 'label' => 'Schedule planner: the Gemini model found for the key', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_planner_drafts' => ['group' => 'features', 'label' => 'Schedule planner: who has a draft for which week', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        // AI on reports (3.31.172, docs/tasks/ai-reports.md): the same Gemini key; who may use it is two permissions.
        'ews_feature_ai_reports' => ['group' => 'features', 'label' => 'AI on reports: questions in the Report Center (sends report numbers and names to the selected provider)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_ai_summary' => ['group' => 'features', 'label' => 'AI on reports: last week in brief on the Dashboard (sends weekly totals to Google)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_ai_reports' => ['group' => 'features', 'label' => 'AI on reports: questions a day per person and for the site, the summary hour', 'kind' => 'grouped', 'default' => [], 'builtin' => '20 a person, 200 for the site, the summary at 07:00', 'page' => 'ews31-features'],
        'ews_ai_usage' => ['group' => 'features', 'label' => 'AI on reports: questions asked today on the site', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        'ews_ai_summaries' => ['group' => 'features', 'label' => 'AI on reports: the weekly summaries written (the last 2 weeks)', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        // Leave attachments (3.31.174, docs/tasks/leave-attachments.md): a photo or PDF with a leave request, seen before deciding.
        'ews_feature_leave_files' => ['group' => 'features', 'label' => 'Leave attachments (a photo or PDF with a leave request, seen by the approvers)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_leave_files_table' => ['group' => 'features', 'label' => 'Leave attachments: the files table was made (the daily cleanup looks for files to delete)', 'kind' => 'bool', 'default' => false, 'internal' => true],
        'ews_leave_files' => ['group' => 'features', 'label' => 'Leave attachments: which leave types take files, and the months they are kept after the leave', 'kind' => 'grouped', 'default' => [], 'builtin' => 'no type; 12 months', 'page' => 'ews31-features'],
        // Employee journey (3.31.222, docs/tasks/employee-journey.md): off by default; the first three autoloaded, so nothing is read while off.
        'ews_feature_journey' => ['group' => 'features', 'label' => 'Employee journey (someone new or someone leaving: a list of steps, each with whose it is and its day)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_journey_made' => ['group' => 'features', 'label' => 'Employee journey: the tables were made', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_journey_groups' => ['group' => 'access', 'label' => 'Employee journey: who HR, IT and payroll are (a department, people by name)', 'kind' => 'grouped', 'default' => [], 'builtin' => 'nobody'],
        'ews_journey_reminded_on' => ['group' => 'features', 'label' => 'Employee journey: the last day its reminders went out', 'kind' => 'text', 'default' => '', 'internal' => true],
        // Announcements (3.31.205, docs/tasks/announcements.md): off by default; all three autoloaded, so nothing is read while off.
        'ews_feature_announcements' => ['group' => 'features', 'label' => 'Announcements (HR to anyone, a manager to their own team, with who has read it)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_office_days' => ['group' => 'features', 'label' => 'Office days report', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_leave_limits' => ['group' => 'features', 'label' => 'Leave limits and closed days', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_office_days_made' => ['group' => 'features', 'label' => 'Office days report: the roles have its permissions (1), its saved results have their tables (2)', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_office_days_grants' => ['group' => 'access', 'label' => 'Office days report: people given the permission by name', 'kind' => 'grouped', 'default' => [], 'builtin' => 'nobody', 'page' => 'ews31-roles'],
        'ews_announcements_made' => ['group' => 'features', 'label' => 'Announcements: the tables were made (1), and the roles have its later permission (2)', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_announce_drafts_paused' => ['group' => 'features', 'label' => 'Announcements: when the subscription last paused writing, so no draft is deleted for a week', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_announce_grants' => ['group' => 'access', 'label' => 'Announcements: people given the permission by name', 'kind' => 'grouped', 'default' => [], 'builtin' => 'nobody', 'page' => 'ews31-roles'],
        // WhatsApp notifications (3.31.178, docs/tasks/whatsapp.md): off by default; nothing is read or written while off.
        'ews_feature_whatsapp' => ['group' => 'features', 'label' => 'WhatsApp notifications (through Unlimited Messaging)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_whatsapp_key' => ['group' => 'features', 'label' => 'WhatsApp: Unlimited Messaging API key (sealed)', 'kind' => 'secret', 'default' => '', 'page' => 'ews31-features'],
        'ews_whatsapp_gateway' => ['group' => 'features', 'label' => 'WhatsApp: the linked number chosen at Unlimited Messaging', 'kind' => 'grouped', 'default' => [], 'builtin' => 'none chosen', 'page' => 'ews31-features'],
        'ews_whatsapp_settings' => ['group' => 'features', 'label' => 'WhatsApp: sending limits, quiet hours, the link', 'kind' => 'grouped', 'default' => [], 'builtin' => '8 a person a day, 200 a site a day, 50 a day the first 14 days, quiet 22:00-07:00, link on', 'page' => 'ews31-features'],
        'ews_whatsapp_lid' => ['group' => 'features', 'label' => 'WhatsApp: hidden numbers link by the code alone', 'kind' => 'grouped', 'default' => [], 'builtin' => 'off', 'page' => 'ews31-features'],
        'ews_whatsapp_approvals' => ['group' => 'features', 'label' => 'WhatsApp: approving leave by reply', 'kind' => 'grouped', 'default' => [], 'builtin' => 'off; leave up to 3 days, 20 decisions a day per manager, each message valid 24 hours', 'page' => 'ews31-features'],
        'ews_whatsapp_policy' => ['group' => 'features', 'label' => 'WhatsApp: which notification kinds go to WhatsApp', 'kind' => 'grouped', 'default' => [], 'builtin' => 'leave, vacation, correction, swap, schedule, system', 'page' => 'ews31-notifications'],
        'ews_whatsapp_tables' => ['group' => 'features', 'label' => 'WhatsApp: its tables were made', 'kind' => 'bool', 'default' => false, 'internal' => true],
        'ews_whatsapp_poll' => ['group' => 'features', 'label' => 'WhatsApp: where reading received messages got to', 'kind' => 'grouped', 'default' => [], 'builtin' => 'from when it was turned on', 'internal' => true],
        'ews_whatsapp_health' => ['group' => 'features', 'label' => 'WhatsApp: the linked number\'s last known state', 'kind' => 'grouped', 'default' => [], 'builtin' => 'not checked', 'internal' => true],
        'ews_feature_office_minimum' => ['group' => 'features', 'label' => 'Office minimum', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_week_lock' => ['group' => 'features', 'label' => 'Week lock', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_features_tabs' => ['group' => 'features', 'label' => 'Feature Configuration: the new layout (tabs, search and a Save per section)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_attendance_compact' => ['group' => 'features', 'label' => 'Attendance page: the compact layout (employee app)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_attendance_hide_days' => ['group' => 'features', 'label' => 'Attendance page: the row of days (Set…, Branch…) is hidden', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_requests_waiting_first' => ['group' => 'features', 'label' => 'My requests: waiting first (employee app)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_approvals_overdue_first' => ['group' => 'features', 'label' => 'My approvals: overdue first (employee app)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_insights_pulse' => ['group' => 'features', 'label' => 'Attendance Insights: the Pulse look (employee app)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_dark_mode' => ['group' => 'features', 'label' => 'Dark mode in the employee app (each employee chooses Light, Dark or Same as phone)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_skeleton' => ['group' => 'features', 'label' => 'Skeleton loading (a grey outline of the next screen while it loads)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_attendance_cards' => ['group' => 'features', 'label' => 'Attendance card details (the Attendance page cards open who and when)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_feature_leave_type' => ['group' => 'features', 'label' => 'Leave type on the Attendance page (a day of approved leave shows its type, with a Leave days card)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_attendance_page_cards' => ['group' => 'features', 'label' => 'Attendance page: the cards shown above the grid', 'kind' => 'grouped', 'default' => [], 'builtin' => 'all shown (Leave days only with the leave type)', 'page' => 'ews31-features'],
        'ews_week_lock' => ['group' => 'features', 'label' => 'Week lock: cutoff day and time, employee notification, the final-week banner text', 'kind' => 'grouped', 'default' => [], 'builtin' => 'Thursday 17:00; employees are told; the built-in banner text', 'page' => 'ews31-features'],
        'ews_feature_schedule_change' => ['group' => 'features', 'label' => 'Week lock: change requests to HR (a final week\'s changes go to HR as a request)', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_schedule_change' => ['group' => 'features', 'label' => 'Change requests to HR: statuses, reason, days, past days, a changed day, expiry, CSV, telling the employee', 'kind' => 'grouped', 'default' => [], 'builtin' => 'every status but leave; 10 characters; 25 days; 14 days back; skip a changed day; 14 days; CSV on; told when applied', 'page' => 'ews31-features'],
        'ews_office_minimum' => ['group' => 'features', 'label' => 'Office minimum: number, days, statuses, team numbers, reminder', 'kind' => 'grouped', 'default' => [], 'builtin' => '10 people; Office counts; reminder Thursday 12:00', 'page' => 'ews31-features'],
        'ews_signin_evidence' => ['group' => 'features', 'label' => 'Sign In evidence: refused attempts (days, manager alert) and photo with Face Sign In (days, who sees it)', 'kind' => 'grouped', 'default' => [], 'builtin' => 'both off; attempts 60 days, alert after 3; photos 30 days, HR and department manager', 'page' => 'ews31-features'],
        'ews_notification_links' => ['group' => 'notifications', 'label' => 'Notifications: the page each kind opens (Opens), when not the recommended one', 'kind' => 'grouped', 'default' => [], 'builtin' => 'every kind on its recommended page', 'page' => 'ews31-notifications'],
        'ews_org_chart' => ['group' => 'features', 'label' => 'Organization chart: on/off, who sees it, what an employee sees, the direct-report flag, job title required', 'kind' => 'grouped', 'default' => [], 'builtin' => 'off; administrators only; reporting line; flag above 8; title optional', 'page' => 'ews31-features'],
        'ews_offline_mode' => ['group' => 'features', 'label' => 'Offline mode of the installed app: on/off, longest delay for automatic acceptance, automatic acceptances a month', 'kind' => 'grouped', 'default' => [], 'builtin' => 'off; 12 hours; 8 a month', 'page' => 'ews31-features'],
        'ews_offline_screen' => ['group' => 'features', 'label' => 'Offline screen of the installed app: on/off, seconds to wait for the server, schedule card, keep-open note, every text', 'kind' => 'grouped', 'default' => [], 'builtin' => 'off; 20 seconds; schedule and note shown; English default texts', 'page' => 'ews31-features'],
        'ews_feature_ramadan' => ['group' => 'features', 'label' => 'Ramadan working hours', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_ramadan' => ['group' => 'features', 'label' => 'Ramadan working hours: each year\'s days (calculated and as set), the days it applied, the people excepted', 'kind' => 'grouped', 'default' => [], 'builtin' => 'off; the Umm al-Qura calculation; nobody excepted', 'page' => 'ews31-features'],
        'ews_ramadan_times' => ['group' => 'schedule', 'label' => 'Ramadan working hours: each shift\'s Ramadan start and end (and the company hours\')', 'kind' => 'grouped', 'default' => [], 'builtin' => 'none (the normal times)', 'page' => 'ews31-schedule-config'],
        'ews_ramadan_checked' => ['group' => 'features', 'label' => 'Ramadan working hours: the day it was last checked, and the notices sent', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        'ews_feature_daily_workers' => ['group' => 'features', 'label' => 'Daily workers', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_dw_settings' => ['group' => 'features', 'label' => 'Daily workers: recording, pay period, trades, subcontractors', 'kind' => 'grouped', 'default' => [], 'builtin' => 'foreman records; weekly from Saturday; group photo required', 'page' => 'ews31-daily-workers'],
        'ews_branch_settings' => ['group' => 'features', 'label' => 'Branches: how the branch is decided', 'kind' => 'grouped', 'default' => [], 'builtin' => 'one branch per employee', 'page' => 'ews31-features'],
        'ews_tasks_settings' => ['group' => 'features', 'label' => 'Tasks: parts and limits', 'kind' => 'grouped', 'default' => [], 'builtin' => 'every part on; files up to 5 MB; reminder 1 h before', 'page' => 'ews31-tasks'],
        'ews_achievements_season' => ['group' => 'features', 'label' => 'Achievements: a new season every year', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-achievements'],
        'ews_achievements_season_from' => ['group' => 'features', 'label' => 'Achievements: the first season\'s year (set when it is turned on)', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_achievements_season_off' => ['group' => 'features', 'label' => 'Achievements: the day the season was turned off', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_achievements_year_card' => ['group' => 'features', 'label' => 'Achievements: Year in review card in January', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-achievements'],
        'ews_achievements_progress' => ['group' => 'features', 'label' => 'Achievements: progress to the next badge in My Profile', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-achievements'],
        'ews_achievements_beat_best' => ['group' => 'features', 'label' => 'Achievements: Beat your best', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-achievements'],
        'ews_achievements_art' => ['group' => 'features', 'label' => 'Achievements: drawn badges in place of the emoji', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-achievements'],
        'ews_achievements_full_month' => ['group' => 'features', 'label' => 'Achievements: full month badge', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-achievements'],
        'ews_achievements_full_month_from' => ['group' => 'features', 'label' => 'Achievements: the first month the full month badge counts (set when it is turned on)', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_achievements_month_state' => ['group' => 'features', 'label' => 'Achievements: how far the day\'s look at the month that ended has come', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        'ews_achievements_month_late' => ['group' => 'features', 'label' => 'Achievements: the people whose days of the month that ended were corrected after its last day', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        'ews_feature_achievements' => ['group' => 'features', 'label' => 'Achievements', 'kind' => 'bool', 'default' => true, 'page' => 'ews31-achievements'],
        'ews_feature_recognition' => ['group' => 'features', 'label' => 'Recognition', 'kind' => 'bool', 'default' => true, 'page' => 'ews31-features'],
        'ews_recognition_allow_kudos' => ['group' => 'features', 'label' => 'Kudos between colleagues', 'kind' => 'bool', 'default' => true, 'page' => 'ews31-features'],
        'ews_recognition_weekly_limit_mode' => ['group' => 'features', 'label' => 'Kudos weekly limit', 'kind' => 'text', 'default' => 'limited', 'page' => 'ews31-features'],
        'ews_recognition_weekly_limit' => ['group' => 'features', 'label' => 'Kudos per week', 'kind' => 'int', 'default' => 5, 'page' => 'ews31-features'],
        'ews_confirm_global' => ['group' => 'features', 'label' => 'Ask for confirmation before actions', 'kind' => 'bool', 'default' => 1, 'page' => 'ews31-features'],
        'ews_confirmation_actions' => ['group' => 'features', 'label' => 'Actions that ask for confirmation', 'kind' => 'grouped', 'default' => [], 'builtin' => 'all actions', 'page' => 'ews31-features'],

        // Face Sign In
        'ews_feature_face_signin' => ['group' => 'face', 'label' => 'Face Sign In', 'kind' => 'bool', 'default' => false, 'page' => 'ews31-features'],
        'ews_face_signin_settings' => ['group' => 'face', 'label' => 'Face Sign In settings', 'kind' => 'grouped', 'default' => [], 'builtin' => 'built-in tuning values', 'page' => 'ews31-features'],
        'ews_face_reset_requests' => ['group' => 'face', 'label' => 'Face reset requests', 'kind' => 'data', 'default' => [], 'page' => 'ews31-face-reset-requests'],

        // Employee App
        'ews_pwa_splash_settings' => ['group' => 'app', 'label' => 'Splash screen', 'kind' => 'grouped', 'default' => [], 'builtin' => 'on, "Workforce One", 650 ms', 'page' => 'ews31-features'],
        'ews_frontend_navigation' => ['group' => 'app', 'label' => 'App menu (labels, order, hidden items)', 'kind' => 'grouped', 'default' => [], 'builtin' => 'all items, built-in labels and order', 'page' => 'ews31-navigation'],
        'ews_nav_mobile_requests_106' => ['group' => 'app', 'label' => 'My approvals and My requests turned on in the phone menu once (3.31.106)', 'kind' => 'bool', 'default' => false, 'internal' => true],
        'ews_appearance' => ['group' => 'app', 'label' => 'Appearance (brand, theme colours, font, corners)', 'kind' => 'grouped', 'default' => [], 'builtin' => 'Indigo Night theme, Alexandria font, round corners', 'page' => 'ews31-appearance'],
        'ews_employee_profile_settings' => ['group' => 'app', 'label' => 'Employee profile fields', 'kind' => 'grouped', 'default' => [], 'builtin' => 'photo, name, team and achievements shown', 'page' => 'ews31-employee-profile-settings'],

        // Engagement
        'ews_employee_moments_enabled' => ['group' => 'engagement', 'label' => 'Employee Moments', 'kind' => 'bool', 'default' => 1, 'page' => 'ews31-moments'],
        'ews_employee_moments' => ['group' => 'engagement', 'label' => 'Birthdays and join dates', 'kind' => 'data', 'default' => [], 'page' => 'ews31-moments'],
        'ews_smart_nudges' => ['group' => 'engagement', 'label' => 'Smart Nudges', 'kind' => 'grouped', 'default' => [], 'builtin' => 'on for attendance, tasks, leave and schedule', 'page' => 'ews31-smart-nudges'],

        // Notifications
        'ews_notification_policy' => ['group' => 'notifications', 'label' => 'Notification channels per category', 'kind' => 'grouped', 'default' => [], 'builtin' => 'in-app on; push as set per category', 'page' => 'ews31-notifications'],
        'ews_notification_retention_days' => ['group' => 'notifications', 'label' => 'Keep notifications for', 'kind' => 'int', 'default' => NotificationSettings::DEFAULT_RETENTION, 'unit' => 'days', 'zero' => 'Forever', 'page' => 'ews31-notifications'],
        'ews_vapid_subject' => ['group' => 'notifications', 'label' => 'Push contact (VAPID subject)', 'kind' => 'text', 'default' => null, 'builtin' => 'mailto: + the site admin email', 'page' => 'ews31-notifications'],
        'ews_vapid_public_key' => ['group' => 'notifications', 'label' => 'Push public key', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_vapid_private_key' => ['group' => 'notifications', 'label' => 'Push private key', 'kind' => 'secret', 'default' => ''],
        'ews_push_last_delivery' => ['group' => 'notifications', 'label' => 'Last push delivery (sent, failed, last error)', 'kind' => 'data', 'default' => [], 'internal' => true],

        // Access
        'ews_role_permissions' => ['group' => 'access', 'label' => 'Roles & permissions', 'kind' => 'grouped', 'default' => [], 'builtin' => 'each role keeps its WordPress capabilities', 'page' => 'ews31-roles'],

        // Privacy
        'ews_location_retention_days' => ['group' => 'privacy', 'label' => 'Keep sign-in locations for', 'kind' => 'int', 'default' => 0, 'unit' => 'days', 'zero' => 'Forever', 'page' => 'ews31-features'],
        'ews_face_delete_inactive' => ['group' => 'privacy', 'label' => 'Delete face data of inactive employees', 'kind' => 'bool', 'default' => 1, 'page' => 'ews31-features'],
        'ews_delete_data_on_uninstall' => ['group' => 'privacy', 'label' => 'Delete all data when the plugin is deleted', 'kind' => 'bool', 'default' => 0, 'page' => 'ews31-features'],

        // Payroll (wp-admin → Payroll → Rules; defaults in src/Payroll/PayRules.php)
        'ews_payroll_currency' => ['group' => 'payroll', 'label' => 'Currency', 'kind' => 'text', 'default' => PayRules::DEFAULTS['currency'], 'page' => 'ews31-payroll&tab=rules'],
        'ews_payroll_day_divisor' => ['group' => 'payroll', 'label' => 'A day\'s pay = monthly pay ÷', 'kind' => 'int', 'default' => PayRules::DEFAULTS['day_divisor'], 'unit' => 'days', 'page' => 'ews31-payroll&tab=rules'],
        'ews_payroll_day_base' => ['group' => 'payroll', 'label' => 'A day\'s pay is based on (gross = basic + allowances)', 'kind' => 'text', 'default' => PayRules::DEFAULTS['day_base'], 'page' => 'ews31-payroll&tab=rules'],
        'ews_payroll_absence_days' => ['group' => 'payroll', 'label' => 'An absent day deducts', 'kind' => 'number', 'default' => PayRules::DEFAULTS['absence_days'], 'unit' => 'days\' pay', 'page' => 'ews31-payroll&tab=rules'],
        'ews_payroll_overtime_rate' => ['group' => 'payroll', 'label' => 'Overtime on work days', 'kind' => 'number', 'default' => PayRules::DEFAULTS['overtime_rate'], 'unit' => '× hourly pay', 'page' => 'ews31-payroll&tab=rules'],
        'ews_payroll_overtime_rate_off' => ['group' => 'payroll', 'label' => 'Overtime on days off and holidays', 'kind' => 'number', 'default' => PayRules::DEFAULTS['overtime_rate_off'], 'unit' => '× hourly pay', 'page' => 'ews31-payroll&tab=rules'],
        'ews_payroll_late_mode' => ['group' => 'payroll', 'label' => 'Late arrival is deducted (minute = by the minute, tiers = by tiers)', 'kind' => 'text', 'default' => PayRules::DEFAULTS['late_mode'], 'page' => 'ews31-payroll&tab=rules'],
        'ews_payroll_late_tiers' => ['group' => 'payroll', 'label' => 'Late arrival tiers', 'kind' => 'grouped', 'default' => PayRules::DEFAULTS['late_tiers'], 'builtin' => 'none', 'page' => 'ews31-payroll&tab=rules'],
        'ews_payroll_employee_view' => ['group' => 'payroll', 'label' => 'Employees see their pay in the app (My Pay)', 'kind' => 'bool', 'default' => PayRules::DEFAULTS['employee_view'], 'page' => 'ews31-payroll&tab=rules'],
        'ews_payroll_max_deduction_days' => ['group' => 'payroll', 'label' => 'Deductions limited to', 'kind' => 'number', 'default' => PayRules::DEFAULTS['max_deduction_days'], 'unit' => 'days\' pay', 'zero' => 'No limit', 'page' => 'ews31-payroll&tab=rules'],

        // System (written by the plugin itself)
        'ews_private_files_check' => ['group' => 'system', 'label' => 'Private files: last direct-link check', 'kind' => 'data', 'default' => [], 'internal' => true],
        'ews_schema_failed' => ['group' => 'system', 'label' => 'Database update: what failed (tried again every 10 minutes)', 'kind' => 'data', 'default' => [], 'internal' => true],
        'ews_tables_remade' => ['group' => 'system', 'label' => 'Tables that were missing and were made again, empty', 'kind' => 'data', 'default' => [], 'internal' => true],
        'ews_schema_version' => ['group' => 'system', 'label' => 'Database version', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_week_lock_notified' => ['group' => 'system', 'label' => 'Week lock: last week employees were told about', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_office_minimum_reminded' => ['group' => 'system', 'label' => 'Office minimum: last weekly reminder', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_office_minimum_reminded_depts' => ['group' => 'system', 'label' => 'Office minimum: last weekly reminder of each department with its own settings', 'kind' => 'grouped', 'default' => [], 'builtin' => 'empty', 'internal' => true],
        'ews_corrections_reminded' => ['group' => 'system', 'label' => 'Attendance corrections: last end-of-day reminder', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_schedule_config_schema' => ['group' => 'system', 'label' => 'Schedule settings format', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_integrity_repair_done' => ['group' => 'system', 'label' => 'One-time data repair done', 'kind' => 'bool', 'default' => false, 'internal' => true],
        'ews_app_page_id' => ['group' => 'system', 'label' => 'Employee app page', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_shifts_highest_id' => ['group' => 'system', 'label' => 'Highest shift id used', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_notification_policy_updated_at' => ['group' => 'system', 'label' => 'Notification settings last saved', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_notification_policy_updated_by' => ['group' => 'system', 'label' => 'Notification settings saved by (user id)', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_privacy_cleanup_last_run' => ['group' => 'system', 'label' => 'Privacy cleanup last run', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_access_marked' => ['group' => 'system', 'label' => 'The version that closed the accounts of people already archived (3.31.230; autoloaded, so reading it costs nothing)', 'kind' => 'text', 'default' => '', 'internal' => true],
        'ews_org_moves_next_check' => ['group' => 'system', 'label' => 'Next check for transfers due (3.31.167; autoloaded, so reading it costs nothing)', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_smart_nudges_last_run' => ['group' => 'system', 'label' => 'Smart Nudges last run', 'kind' => 'int', 'default' => 0, 'internal' => true],
        'ews_smart_nudges_last_result' => ['group' => 'system', 'label' => 'Smart Nudges last result', 'kind' => 'grouped', 'default' => [], 'internal' => true],
    ];

    /**
     * All settings, in display order.
     * @return array<string, array{group:string,label:string,kind:string,default:mixed,page:?string,unit:string,zero:?string,builtin:?string,internal:bool,legacy:bool}>
     */
    public static function all(): array
    {
        $out = [];
        foreach (self::ALL as $name => $d) {
            $out[$name] = $d + ['page' => null, 'unit' => '', 'zero' => null, 'builtin' => null, 'internal' => false, 'legacy' => false];
        }
        return $out;
    }

    /** Whether $name is a Workforce One setting (kiosk secrets included). */
    public static function has(string $name): bool
    {
        return isset(self::ALL[$name]) || self::isKioskKey($name);
    }

    public static function isKioskKey(string $name): bool
    {
        return strpos($name, self::KIOSK_KEY_PREFIX) === 0 && ctype_digit(substr($name, strlen(self::KIOSK_KEY_PREFIX)));
    }

    /**
     * What get_option() falls back to for $name.
     * @return mixed
     */
    public static function defaultOf(string $name)
    {
        if (self::isKioskKey($name)) return '';
        if (!isset(self::ALL[$name])) throw new \InvalidArgumentException('Unknown Workforce One option: ' . $name); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- programmer error (an option name in the code), never shown to a user
        return self::ALL[$name]['default'];
    }

    /**
     * Whether a stored plain value differs from its default. Grouped, secret, data, internal and
     * legacy settings are never "changed" here (the plugin compares grouped ones itself).
     * @param mixed $value
     * @param mixed $default overrides the registered default (for defaults known only at runtime)
     */
    public static function isChanged(string $name, $value, $default = null): bool
    {
        $d = self::all()[$name] ?? null;
        if (!$d || $d['internal'] || $d['legacy'] || in_array($d['kind'], ['grouped', 'secret', 'data'], true)) return false;
        $default = $default ?? $d['default'];
        switch ($d['kind']) {
            case 'bool':
                return (bool) $value !== (bool) $default;
            case 'int':
                return (int) $value !== (int) $default;
            case 'number':
                return abs((float) $value - (float) $default) > 1e-9;
            case 'days':
                return self::days($value) !== self::days($default);
            default:
                return trim((string) (is_scalar($value) ? $value : '')) !== (string) $default;
        }
    }

    /**
     * A plain value as text for the overview page. Grouped settings are described by the plugin.
     * @param mixed $value
     */
    public static function display(string $name, $value): string
    {
        $d = self::all()[$name] ?? ['kind' => 'text', 'unit' => '', 'zero' => null];
        switch ($d['kind']) {
            case 'bool':
                return $value ? 'On' : 'Off';
            case 'int':
                if ((int) $value === 0 && $d['zero'] !== null) return $d['zero'];
                return trim((int) $value . ' ' . $d['unit']);
            case 'number':
                if ((float) $value == 0 && $d['zero'] !== null) return $d['zero'];
                return trim(rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.') . ' ' . $d['unit']);
            case 'days':
                $days = self::days($value);
                return $days ? implode(', ', array_map(static function ($n) { return self::DAYS[$n]; }, $days)) : 'None';
            case 'secret':
                return $value !== '' && $value !== null && $value !== false ? 'Set' : 'Not set';
            case 'data':
                $n = is_array($value) ? count($value) : 0;
                return $n . ' ' . ($n === 1 ? 'item' : 'items');
            case 'grouped':
                return is_array($value) ? count($value) . ' ' . (count($value) === 1 ? 'entry' : 'entries') : '—';
            default:
                if (!is_scalar($value) || (string) $value === '') return '(empty)';
                $s = (string) $value;
                return strlen($s) > 120 ? substr($s, 0, 117) . '...' : $s;
        }
    }

    /**
     * The value as written to the export file: secrets become "(set)" or "", employee data a count.
     * @param mixed $value
     * @return mixed
     */
    public static function exportValue(string $name, $value)
    {
        $kind = self::isKioskKey($name) ? 'secret' : (self::all()[$name]['kind'] ?? 'text');
        if ($kind === 'secret') return $value !== '' && $value !== null && $value !== false ? '(set)' : '';
        if ($kind === 'data') return ['count' => is_array($value) ? count($value) : 0];
        if ($value === null) return null;
        if ($kind === 'bool') return (bool) $value;
        if ($kind === 'int' && is_numeric($value)) return (int) $value;
        if ($kind === 'number' && is_numeric($value)) return (float) $value;
        if ($kind === 'days') return self::days($value);
        return $value;
    }

    /**
     * Whether a stored settings array, laid over its built-in defaults, differs from them. Keys the
     * defaults do not have are ignored; values compare loosely ("1" equals 1), as the forms store them.
     * @param mixed $stored
     * @param array<string, mixed> $defaults
     */
    public static function differsFrom($stored, array $defaults): bool
    {
        if (!is_array($stored)) return false;
        $merged = array_intersect_key(array_replace($defaults, $stored), $defaults);
        foreach ($defaults as $key => $value) {
            if (is_array($value) || is_array($merged[$key])) {
                if (self::differsFrom(is_array($merged[$key]) ? $merged[$key] : [], is_array($value) ? $value : [])) return true;
                continue;
            }
            $a = is_bool($merged[$key]) ? (int) $merged[$key] : $merged[$key];
            $b = is_bool($value) ? (int) $value : $value;
            if (is_numeric($a) && is_numeric($b) ? (float) $a !== (float) $b : (string) $a !== (string) $b) return true;
        }
        return false;
    }

    /**
     * Weekday numbers, sorted and unique.
     * @param mixed $value
     * @return int[]
     */
    public static function days($value): array
    {
        $out = [];
        foreach ((array) $value as $v) {
            if (is_numeric($v) && (int) $v >= 0 && (int) $v <= 6) $out[(int) $v] = (int) $v;
        }
        ksort($out);
        return array_values($out);
    }
}
