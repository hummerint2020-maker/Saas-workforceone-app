<?php
namespace WorkforceOne\Settings;

if (!defined('ABSPATH')) exit;

/**
 * Normalises the values of the Feature Configuration page. Pure: no WordPress calls.
 * Option names are kept by the caller.
 */
final class FeatureSettings
{
    public const FACE_DEFAULTS = [
        'baseline_samples' => 15, 'sample_interval_ms' => 100, 'eye_drop_threshold' => 0.90,
        'blink_min_drop' => 0.94, 'blink_min_ms' => 60, 'challenge_timeout_sec' => 12,
        'head_move_px' => 8, 'head_move_ratio' => 0.018, 'face_match_threshold' => 0.60,
        'enrollment_samples' => 5, 'enrollment_interval_ms' => 650,
        'detector_score_threshold' => 0.35, 'detector_input_size' => 320,
    ];

    /** [label, min, max, step] of each face tuning field (detector_input_size is a choice). */
    public const FACE_FIELDS = [
        'baseline_samples' => ['Open-eye calibration samples', 5, 60, 1],
        'sample_interval_ms' => ['Calibration interval (ms)', 50, 500, 1],
        'eye_drop_threshold' => ['Blink start ratio', 0.70, 0.99, 0.01],
        'blink_min_drop' => ['Blink confirm ratio', 0.70, 0.99, 0.01],
        'blink_min_ms' => ['Minimum blink duration (ms)', 30, 300, 1],
        'challenge_timeout_sec' => ['Liveness timeout (sec)', 5, 30, 1],
        'head_move_px' => ['Head movement minimum (px)', 2, 40, 1],
        'head_move_ratio' => ['Head movement ratio', 0.005, 0.08, 0.001],
        'face_match_threshold' => ['Face match distance', 0.30, 0.90, 0.01],
        'enrollment_samples' => ['Enrollment samples', 3, 10, 1],
        'enrollment_interval_ms' => ['Enrollment interval (ms)', 200, 2000, 1],
        'detector_score_threshold' => ['Face detector confidence', 0.10, 0.90, 0.01],
    ];

    /** Input sizes supported by the face detector model. */
    public const DETECTOR_SIZES = [160, 224, 320, 416, 512];

    public const SPLASH_DEFAULTS = [
        'enabled' => 1, 'duration_ms' => 650, 'title' => 'Workforce One', 'subtitle' => 'Workforce Management Platform',
        'background' => '#f7f7fb', 'accent' => '#6125c9', 'logo' => '',
    ];

    /** Actions that can ask for confirmation, with their labels. All default to on. */
    public const CONFIRM_ACTIONS = [
        'swap_cancel' => 'Cancel Shift Swap', 'swap_reject' => 'Reject Shift Swap',
        'leave_cancel' => 'Cancel Leave Request', 'leave_cancel_reject' => 'Reject Leave Cancellation',
        'leave_reject' => 'Reject Leave Request', 'request_reject' => 'Reject any other request in My approvals',
        'overtime_reject' => 'Reject Overtime Request', 'early_leave_reject' => 'Reject Early Leave Request',
        'attendance_reset' => 'Reset Attendance Day', 'general_leave_delete' => 'Delete General Leave',
        'employee_delete' => 'Delete Employee', 'feature_disable' => 'Disable Feature',
    ];

    /** @return array<string, int|float> stored values merged over the defaults, each clamped to its range. */
    public static function face($posted): array
    {
        $posted = is_array($posted) ? $posted : [];
        $out = [];
        foreach (self::FACE_DEFAULTS as $key => $default) {
            if ($key === 'detector_input_size') {
                $size = (int) ($posted[$key] ?? $default);
                $out[$key] = in_array($size, self::DETECTOR_SIZES, true) ? $size : $default;
                continue;
            }
            [, $min, $max] = self::FACE_FIELDS[$key];
            $value = is_float($default) ? (float) ($posted[$key] ?? $default) : (int) ($posted[$key] ?? $default);
            $out[$key] = max($min, min($max, $value));
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $posted title/subtitle already sanitised; colours as typed.
     * @return array<string, mixed>
     */
    public static function splash($posted): array
    {
        $posted = is_array($posted) ? $posted : [];
        $d = self::SPLASH_DEFAULTS;
        $text = static function ($value, string $fallback, int $max): string {
            $value = trim((string) $value);
            return $value === '' ? $fallback : (function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max));
        };
        return [
            'enabled' => !empty($posted['enabled']) ? 1 : 0,
            'duration_ms' => max(0, min(3000, (int) ($posted['duration_ms'] ?? $d['duration_ms']))),
            'title' => $text($posted['title'] ?? '', $d['title'], 60),
            'subtitle' => $text($posted['subtitle'] ?? '', $d['subtitle'], 100),
            'background' => self::hex($posted['background'] ?? '', $d['background']),
            'accent' => self::hex($posted['accent'] ?? '', $d['accent']),
            'logo' => (string) ($posted['logo'] ?? ''),
        ];
    }

    /** @return array{per_day: int, duration: int, escalation: int} the manager alert always comes after the break ends. */
    public static function breaks($perDay, $duration, $escalation): array
    {
        $duration = max(1, min(480, (int) $duration));
        return ['per_day' => max(1, min(20, (int) $perDay)), 'duration' => $duration, 'escalation' => max($duration + 1, min(1440, (int) $escalation))];
    }

    /** @return array{0: array{max: int, monthly: int}, 1: ?string} values and an error code */
    public static function earlyLeave($max, $monthly): array
    {
        $max = max(1, min(480, (int) $max));
        $monthly = max(1, min(7440, (int) $monthly));
        return [['max' => $max, 'monthly' => $monthly], $monthly < $max ? 'early_leave_monthly' : null];
    }

    /** @return array{mode: string, limit: int} */
    public static function recognition($mode, $limit): array
    {
        return ['mode' => in_array($mode, ['limited', 'unlimited'], true) ? $mode : 'limited', 'limit' => max(1, min(1000, (int) $limit))];
    }

    /** @return array<string, int> every action, on or off */
    /** Minutes an employee has to answer a presence verification request: 1 to 60. @param mixed $value */
    public static function presenceMinutes($value): int
    {
        return max(1, min(60, (int) $value));
    }

    public static function confirmActions($posted): array
    {
        $posted = is_array($posted) ? $posted : [];
        $out = [];
        foreach (array_keys(self::CONFIRM_ACTIONS) as $key) $out[$key] = !empty($posted[$key]) ? 1 : 0;
        return $out;
    }

    /** Stored confirmation settings with unset actions on (the default). @return array<string, int> */
    public static function confirmState($stored): array
    {
        $stored = is_array($stored) ? $stored : [];
        $out = [];
        foreach (array_keys(self::CONFIRM_ACTIONS) as $key) $out[$key] = array_key_exists($key, $stored) ? (int) !empty($stored[$key]) : 1;
        return $out;
    }

    public static function errorMessage(string $code): string
    {
        $om = [
            'om_min' => 'Office Minimum: enter a minimum of 1 or more people. Nothing was saved.',
            'om_day' => 'Office Minimum: a weekday\'s number must be 0 or more. Nothing was saved.',
            'om_team' => 'Office Minimum: a team\'s fixed number must be 0 or more. Nothing was saved.',
            'om_statuses' => 'Office Minimum: tick at least one status that counts as in the office. Nothing was saved.',
            'om_time' => 'Office Minimum: the reminder time is not valid. Nothing was saved.',
            'om_mgr_min' => 'Office Minimum: enter a managers\' minimum of 1 or more. Nothing was saved.',
            'om_dept' => 'Office Minimum: that department is no longer active. Nothing was saved.',
            'om_mgr_day' => 'Office Minimum: a weekday\'s number of managers must be 0 or more. Nothing was saved.',
            'wl_day' => 'Week lock: choose the cutoff day. Nothing was saved.',
            'wl_time' => 'Week lock: the cutoff time is not valid. Nothing was saved.',
            'sc_reason_min' => 'Change requests to HR: the reason needs 1 to 200 characters at least. Nothing was saved.',
            'sc_max_days' => 'Change requests to HR: the most days in one request is 1 to 200. Nothing was saved.',
            'sc_past_days' => 'Change requests to HR: past days are 0 to 90. Nothing was saved.',
            'sc_expire_days' => 'Change requests to HR: the expiry is 0 to 90 days. Nothing was saved.',
            'sc_statuses' => 'Change requests to HR: tick at least one status that can be asked for. Nothing was saved.',
            'sc_my_approvals' => 'Change requests to HR need My approvals (HR decides there): switch My approvals on first. Nothing was saved.',
            'occ_bad_key' => 'Occasions: choose an occasion from the list. Nothing was saved.',
            'occ_bad_mode' => 'Occasions: choose how it shows. Nothing was saved.',
            'occ_bad_date' => 'Occasions: a date is not valid. Nothing was saved.',
            'occ_until_past' => 'Occasions: the last day must be today or later. Nothing was saved.',
            'occ_founded_future' => 'Occasions: the founding date cannot be in the future. Nothing was saved.',
            'occ_text_long' => 'Occasions: one of the words is longer than its box allows. Nothing was saved.',
            'sp_days' => 'Schedule planner: office days a week must be a number from 0 to 7. Nothing was saved.',
            'sp_key' => 'Schedule planner: that is not a Gemini API key (letters, digits, - _ and . only). Nothing was saved.',
            'sp_sodium' => 'Schedule planner: this server cannot store the key safely (PHP sodium is missing). Nothing was saved.',
            'ai_provider' => 'Choose Gemini or Groq for report questions.',
            'ai_groq_key' => 'Enter a Groq API key beginning with gsk_. To remove a key, leave the field blank.',
            'ai_groq_storage' => 'Enable PHP sodium to store the Groq key securely.',
            'ai_groq_required' => 'Add a Groq API key or choose Gemini for report questions.',
            'ai_limits' => 'AI on reports: questions a day must be a number from 1 to 1000 a person and from 1 to 100000 for the site. Nothing was saved.',
            'ai_hour' => 'AI on reports: the summary hour must be from 0 to 23. Nothing was saved.',
            'lf_months' => 'Leave attachments: choose how many months the files are kept. Nothing was saved.',
            'lf_exposed' => 'Leave attachments were not turned on: private files can be opened by a direct link on this server, and these are medical files. Fix it as the warning above says, then turn it on. Nothing was saved.',
            'nonce' => 'The page had expired. Reload it and save again. Nothing was saved.',
            'section_unknown' => 'That section does not exist. Nothing was saved.',
            'section_forbidden' => 'You cannot change this section. Nothing was saved.',
            'section_missing' => 'Some of this section\'s fields were missing, so nothing was saved (an older page?). Reload it and save again.',
            'section_confirm' => 'Turning this off also turns off another feature that needs it. Confirm to go ahead.',
            'section_offline_admin' => 'Offline mode is on and needs this. Only a site administrator can turn it off. Nothing was saved.',
            'uninstall_confirm' => 'When the plugin is deleted, every Workforce One table, setting, role and Kiosk key (attendance, leave, payroll: everything) is deleted with it. This cannot be undone. Confirm that you understand to turn it on. Nothing was saved.',
            'ramadan_first' => 'Ramadan: the first day can move by a day either side of the calculation only. Nothing was saved.',
            'ramadan_last' => 'Ramadan: the last day can move by a day either side of the calculation only. Nothing was saved.',
            'ramadan_length' => 'Ramadan: it is 29 or 30 days. Nothing was saved.',
            'ramadan_busy' => 'Ramadan working hours were not saved: another save of them was running. Try again.',
            'ramadan_started' => 'Ramadan: a day that has begun cannot change; only days after today can. Nothing was saved.',
            'section_stale' => 'Someone else changed this section since you opened the page. Nothing was saved, so their change is not overwritten: load the saved values and make your change again.',
            'offline_mode_needs' => 'Offline mode needs the Offline Screen and Attendance Corrections on first. Nothing was saved.',
            'offline_mode_table' => 'Offline mode could not be turned on: its tables could not be made. Nothing was saved.',
            'offline_mode_numbers' => 'Offline mode: the delay must be 1 to 72 hours and the monthly number 0 to 31. Nothing was saved.',
            'll_proxy' => 'Leave limits could not be turned on: this site reaches its database through a proxy or read replicas, so two people asking for the last place could not be kept apart. Nothing was saved.',
            'll_table' => 'Leave limits could not be turned on: their table could not be made. Nothing was saved.',
            'od_table' => 'The office days report could not be turned on: its tables could not be made. Nothing was saved.',
            'jr_table' => 'The employee journey could not be turned on: its tables could not be made. Nothing was saved.',
            'an_table' => 'Announcements could not be turned on: their tables could not be made. Nothing was saved.',
            'lf_table' => 'Leave attachments could not be turned on: its table could not be made. Nothing was saved.',
            'wa_key' => 'WhatsApp: that is not an API key (20 to 512 characters, no spaces). Nothing was saved.',
            'wa_storage' => 'WhatsApp: this server cannot store the key safely (PHP sodium is missing). Nothing was saved.',
            'wa_required' => 'WhatsApp: save an Unlimited Messaging API key first. Nothing was saved.',
            'wa_account' => 'WhatsApp: test the connection and choose the WhatsApp number first. Nothing was saved.',
            'wa_key_refused' => 'WhatsApp: Unlimited Messaging refused the API key. Nothing was saved.',
            'wa_scope' => 'WhatsApp: the API key cannot read the linked numbers (give it read and write access). Nothing was saved.',
            'wa_not_active' => 'WhatsApp was not turned on: the chosen number is not connected at Unlimited Messaging (scan its QR code again). Nothing was saved.',
            'wa_unreachable' => 'WhatsApp: Unlimited Messaging could not be reached. Try again in a minute.',
            'wa_no_number' => 'WhatsApp: no WhatsApp number is linked to this Unlimited Messaging account yet. Link one with its QR code, then test again.',
            'wa_table' => 'WhatsApp could not be turned on: its tables could not be made. Nothing was saved.',
            'wa_approve_needs_wa' => 'Approving leave from WhatsApp: turn on WhatsApp notifications first. Nothing was saved.',
            'wa_approve_limits' => 'Approving leave from WhatsApp: leave days must be 0.5–30, decisions a day 1–100, and hours 1–72. Nothing was saved.',
            'wa_limits' => 'WhatsApp: check the sending limits (whole numbers in range; an hour\'s limit cannot be above the day\'s, nor the warm-up above the site\'s day). Nothing was saved.',
            'wa_quiet' => 'WhatsApp: quiet hours must be times like 22:00. Nothing was saved.',
        ];
        if (isset($om[$code])) return $om[$code];
        return $code === 'early_leave_monthly'
            ? 'Early Leave: the Monthly allowance cannot be lower than the maximum per request. Nothing was saved.'
            : 'The configuration could not be saved.';
    }

    private static function hex($value, string $fallback): string
    {
        $value = trim((string) $value);
        return preg_match('/^#(?:[0-9a-fA-F]{3}){1,2}$/', $value) ? strtolower($value) : $fallback;
    }
}
