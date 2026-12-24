<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * AI on reports: the words, the figures and the full table of an answer (3.31.213: moved out of report-ask.php, which includes it once).
 * Defines $labels, $kinds, $pct, $num, $label, $list and $table for report-ask.php and report-ask-answer.php.
 *
 * @var string $ui_lang ar|en
 * @var array{requests:bool,schedule:bool} $more
 */
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ai\AnswerCard;
use WorkforceOne\Ai\Wording;
// phpcs:disable WordPress.Security.EscapeOutput -- every value is escaped in the closures below.

$labels = [
    'attendance_rate' => __('Attendance rate', 'workforce-one'), 'punctuality_rate' => __('Punctuality', 'workforce-one'), 'present' => __('Present', 'workforce-one'),
    'late' => __('Late', 'workforce-one'), 'absent' => __('Absent', 'workforce-one'), 'late_minutes' => __('Time late', 'workforce-one'),
    'early_minutes' => __('Early leave time', 'workforce-one'), 'missing_sign_out' => __('Missing Sign-out', 'workforce-one'),
    'leave_days' => __('Leave days', 'workforce-one'), 'approved_requests' => __('Approved requests', 'workforce-one'), 'pending_requests' => __('Pending requests', 'workforce-one'),
    'attended' => __('Attended', 'workforce-one'), 'commitment_rate' => __('Commitment', 'workforce-one'), 'worked_minutes' => __('Time worked', 'workforce-one'),
    'on_leave' => __('On leave', 'workforce-one'), 'rate' => __('Attendance rate', 'workforce-one'),
];
$any_more = !empty($more['requests']) || !empty($more['schedule']);
if ($any_more) $labels += [
    // Requests and the schedule (3.31.175).
    'all' => __('All requests', 'workforce-one'), 'waiting' => __('Waiting', 'workforce-one'), 'approved' => __('Approved', 'workforce-one'), 'rejected' => __('Rejected', 'workforce-one'),
    'withdrawn' => __('Withdrawn', 'workforce-one'), 'cancelled' => __('Cancelled', 'workforce-one'), 'overdue' => __('Overdue', 'workforce-one'),
    'waiting_without_deadline' => __('Waiting with no deadline', 'workforce-one'),
    'office' => __('Office', 'workforce-one'), 'home' => __('Home', 'workforce-one'), 'leave' => __('Leave', 'workforce-one'), 'business_trip' => __('Business trip', 'workforce-one'),
    'off' => __('Off', 'workforce-one'), 'not_set' => __('Not set', 'workforce-one'), 'other' => __('Other', 'workforce-one'), 'office_share' => __('In the office', 'workforce-one'), 'people' => __('People', 'workforce-one'),
    'office_days' => __('Office', 'workforce-one'), 'home_days' => __('Home', 'workforce-one'), 'off_days' => __('Off', 'workforce-one'), 'not_set_days' => __('Not set', 'workforce-one'),
    'planned_office_present' => __('Planned office, came', 'workforce-one'), 'planned_office_absent' => __('Planned office, absent', 'workforce-one'), 'came_unplanned' => __('Came when not planned', 'workforce-one'),
    'changes' => __('Changes', 'workforce-one'), 'by_requests' => __('By requests', 'workforce-one'), 'by_edits' => __('By edits', 'workforce-one'),
    'non_working_day' => __('Not a working day', 'workforce-one'),
];
$kinds = ['leave' => __('Leave', 'workforce-one'), 'leave_cancellation' => __('Leave cancellation', 'workforce-one'), 'overtime' => __('Overtime', 'workforce-one'),
    'early_leave' => __('Early leave', 'workforce-one'), 'correction' => __('Attendance correction', 'workforce-one'), 'shift_swap' => __('Shift swap', 'workforce-one'),
    'schedule_change' => __('Schedule change', 'workforce-one')];
$hows = ['edit' => __('Edited', 'workforce-one'), 'branch' => __('Branch changed', 'workforce-one'), 'leave' => __('Leave request', 'workforce-one'),
    'leave_cancel' => __('Leave cancelled', 'workforce-one'), 'leave_restore' => __('Leave restored', 'workforce-one'), 'leave_holiday_refund' => __('Holiday given back', 'workforce-one'),
    'swap' => __('Shift swap', 'workforce-one'), 'schedule_change' => __('Schedule change request', 'workforce-one')];
$pct = ['commitment_rate', 'attendance_rate', 'punctuality_rate', 'rate', 'office_share'];
// A figure as it is written (3.31.191, 3.31.213): durations in words, rates with their sign, and Arabic-Indic digits on an Arabic
// page, so the card, the table, the dates and the sentence read alike.
$indic = $ui_lang === 'ar';
$num = function ($k, $v) use ($pct, $ui_lang, $indic) {
    if ($v === null) return '–';
    if (in_array($k, AnswerCard::MINUTES, true) && is_numeric($v)) return Wording::duration((int) $v, (string) $ui_lang, $indic);
    if (!is_numeric($v)) return (string) $v;
    return Wording::digits(number_format((float) $v, is_float($v) && floor((float) $v) !== (float) $v ? 1 : 0, '.', ','), (string) $ui_lang, $indic) . (in_array($k, $pct, true) ? ($indic ? '٪' : '%') : '');
};
$fmt = $num;
$label = function ($k) use ($labels) { return $labels[$k] ?? $k; };
// A list answer (3.31.175): one row per request, person or day; each cell carries its column's name for the phone layout (one card a row).
$list = function (array $r, array $cols) use ($label, $kinds, $hows, $num, $ui_lang, $indic) {
    $head = ['kind' => __('Request', 'workforce-one'), 'name' => __('Employee', 'workforce-one'), 'department' => __('Department', 'workforce-one'), 'since' => __('Since', 'workforce-one'),
        'hours' => __('Working hours', 'workforce-one'), 'approver' => __('Waiting with', 'workforce-one'), 'date' => __('Day', 'workforce-one'), 'planned' => __('Planned', 'workforce-one'),
        'from' => __('From', 'workforce-one'), 'to' => __('To', 'workforce-one'), 'by' => __('Changed by', 'workforce-one'), 'at' => __('When', 'workforce-one'), 'how' => __('How', 'workforce-one')];
    $numeric = ['hours'];
    $cell = function (string $c, array $row) use ($label, $kinds, $hows, $num, $ui_lang, $indic): string {
        $v = $row[$c] ?? '';
        switch ($c) {
            case 'kind': return '<span class="wfo-ai-tag">' . esc_html($kinds[(string) $v] ?? (string) $v) . '</span>';
            case 'since': case 'date': return $v !== '' ? esc_html(Wording::day((string) $v, (string) $ui_lang)) : '–';
            case 'at': return $v !== '' ? esc_html(Wording::dateTime((string) $v, (string) $ui_lang)) : '–';
            case 'hours': return esc_html($num('hours', (int) $v));
            case 'planned': return '<span class="wfo-ai-tag is-warn">' . esc_html($label((string) $v)) . '</span>';
            case 'how': return '<span class="wfo-ai-tag' . (in_array($v, ['edit', 'branch'], true) ? '' : ' is-ok') . '">' . esc_html($hows[(string) $v] ?? (string) $v) . '</span>';
            case 'from': return $v !== '' ? '<s>' . esc_html((string) $v) . '</s>' : '–';
            case 'to': return $v !== '' ? '<b>' . esc_html((string) $v) . '</b>' : '–';
            case 'by': return esc_html($v === 'Automatic' ? __('Automatic', 'workforce-one') : ($v === 'Administrator' ? __('Administrator', 'workforce-one') : ((string) $v !== '' ? (string) $v : '–')));
            case 'approver':
                if (!empty($row['administrators'])) return esc_html__('Administrators', 'workforce-one');
                /* translators: 1: substitute, 2: the manager away */
                return esc_html(!empty($row['for']) ? sprintf(__('%1$s for %2$s', 'workforce-one'), (string) $v, (string) $row['for']) : (string) $v);
        }
        return esc_html((string) $v);
    };
    echo '<div class="wfo-ai-table is-list"><table><thead><tr>';
    foreach ($cols as $c) echo '<th' . (in_array($c, $numeric, true) ? ' class="num"' : '') . '>' . esc_html($head[$c] ?? $label($c)) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ((array) ($r['rows'] ?? []) as $row) {
        echo '<tr>';
        foreach ($cols as $c) echo '<td' . (in_array($c, $numeric, true) ? ' class="num"' : '') . ' data-label="' . esc_attr($head[$c] ?? $label($c)) . '">' . $cell($c, (array) $row) . '</td>';
        echo '</tr>';
    }
    if (!(array) ($r['rows'] ?? [])) echo '<tr><td colspan="' . count($cols) . '">' . esc_html__('No one matches.', 'workforce-one') . '</td></tr>';
    echo '</tbody></table></div>';
};
$table = function (array $r, array $plan = []) use ($fmt, $label, $kinds, $list, $ui_lang, &$table) {
    $kind = (string) ($r['kind'] ?? 'totals');
    $cols = AnswerCard::columns((array) ($r['columns'] ?? []), (string) ($r['metric'] ?? ''));   // the measure asked for first
    if ($kind === 'totals') {
        $t = (array) ($r['totals'] ?? []); $p = (array) ($r['previous'] ?? []); $ch = (array) ($r['change'] ?? []);
        echo '<div class="wfo-ai-table"><table><thead><tr><th>' . esc_html__('Measure', 'workforce-one') . '</th><th class="num">' . esc_html__('This period', 'workforce-one') . '</th>';
        if ($p) echo '<th class="num">' . esc_html__('Before', 'workforce-one') . '</th><th class="num">' . esc_html__('Change', 'workforce-one') . '</th>';
        echo '</tr></thead><tbody>';
        foreach (AnswerCard::columns(array_keys($t), (string) ($r['metric'] ?? '')) as $k) {
            $v = $t[$k];
            echo '<tr><td>' . esc_html($label($k)) . '</td><td class="num">' . esc_html($fmt($k, $v)) . '</td>';
            if ($p) {
                $c = (array) ($ch[$k] ?? []);
                $arrow = ($c['direction'] ?? '') === 'up' ? '▲ ' : (($c['direction'] ?? '') === 'down' ? '▼ ' : '');
                echo '<td class="num">' . esc_html($fmt($k, $p[$k] ?? 0)) . '</td><td class="num">' . esc_html($arrow . $fmt($k, $c['diff'] ?? 0)) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';
        return;
    }
    if ($kind === 'list') {
        if (isset($r['list_columns'])) { $t = $r; $t['kind'] = 'totals'; $t['previous'] = null; $table($t); }   // the plan against attendance: its totals first
        $list($r, (array) ($r['list_columns'] ?? $r['columns'] ?? []));
        return;
    }
    $first = $kind === 'trend' ? 'date' : 'name';
    echo '<div class="wfo-ai-table"><table><thead><tr><th>' . esc_html($kind === 'trend' ? __('Day', 'workforce-one') : ($kind === 'groups' ? __('Group', 'workforce-one') : __('Employee', 'workforce-one'))) . '</th>';
    if ($kind === 'people') echo '<th>' . esc_html__('Department', 'workforce-one') . '</th>';
    foreach ($cols as $c) echo '<th class="num">' . esc_html($label($c)) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ((array) ($r['rows'] ?? []) as $row) {
        $first_v = $first === 'date' ? Wording::day((string) $row['date'], (string) $ui_lang) : (($plan['group_by'] ?? '') === 'kind' ? ($kinds[(string) $row['name']] ?? (string) $row['name']) : (string) $row['name']);
        echo '<tr><td>' . esc_html($first_v) . '</td>';
        if ($kind === 'people') echo '<td>' . esc_html((string) ($row['department'] ?? '')) . '</td>';
        foreach ($cols as $c) echo '<td class="num">' . esc_html($fmt($c, array_key_exists($c, $row) ? $row[$c] : 0)) . '</td>';
        echo '</tr>';
    }
    if (!(array) ($r['rows'] ?? [])) echo '<tr><td colspan="' . (count($cols) + ($kind === 'people' ? 2 : 1)) . '">' . esc_html__('No one matches.', 'workforce-one') . '</td></tr>';
    echo '</tbody></table></div>';
};
