<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- a template: included inside render_template() / print_template(), so its variables are local to that call
/**
 * AI on reports: "Ask about the reports" in the Report Center (3.31.172, docs/tasks/ai-reports.md; mockup docs/mockups/ai-reports/ask).
 * Every value is escaped here: the person's question, Gemini's words (already plain text) and the plugin's own numbers.
 *
 * @var list<array<string,mixed>> $chat     the last questions: q, text, status (ok|withheld|unreadable|failed|late), result, link
 * @var int                       $left     questions left today
 * @var string                    $nonce
 * @var string                    $post_url
 * @var array{type:string,text:string}|null $message
 * @var string                  $ui_lang  ar|en: the page's language, for durations written in words (3.31.191)
 * @var array{requests:bool,schedule:bool}  $more    3.31.175 (docs/tasks/ai-reports-2.md; mockups docs/mockups/ai-reports-2/): the sub-switches;
 *                                                   both off, the box is as in 3.31.172
 */
if (!defined('ABSPATH')) exit;

use WorkforceOne\Ui\Icons;
// phpcs:disable WordPress.Security.EscapeOutput -- Icons::svg() is static markup.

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
// 3.31.191 (owner): durations in words ("2 h 15 min" / "ساعتين و15 دقيقة"), in the digits of the rest of the table.
$fmt = function ($k, $v) use ($pct, $ui_lang) { if ($v === null) return '–'; if (in_array($k, ['late_minutes', 'early_minutes', 'worked_minutes'], true) && is_numeric($v)) return \WorkforceOne\Ai\Wording::duration((int) $v, (string) $ui_lang, false); return is_numeric($v) ? number_format_i18n((float) $v, is_float($v) && floor((float) $v) !== (float) $v ? 1 : 0) . (in_array($k, $pct, true) ? '%' : '') : (string) $v; };
$label = function ($k) use ($labels) { return $labels[$k] ?? $k; };
// A list answer (3.31.175): one row per request, person or day; each cell carries its column's name for the phone layout (one card a row).
$list = function (array $r, array $cols) use ($label, $kinds, $hows) {
    $head = ['kind' => __('Request', 'workforce-one'), 'name' => __('Employee', 'workforce-one'), 'department' => __('Department', 'workforce-one'), 'since' => __('Since', 'workforce-one'),
        'hours' => __('Working hours', 'workforce-one'), 'approver' => __('Waiting with', 'workforce-one'), 'date' => __('Day', 'workforce-one'), 'planned' => __('Planned', 'workforce-one'),
        'from' => __('From', 'workforce-one'), 'to' => __('To', 'workforce-one'), 'by' => __('Changed by', 'workforce-one'), 'at' => __('When', 'workforce-one'), 'how' => __('How', 'workforce-one')];
    $num = ['hours'];
    $cell = function (string $c, array $row) use ($label, $kinds, $hows): string {
        $v = $row[$c] ?? '';
        switch ($c) {
            case 'kind': return '<span class="wfo-ai-tag">' . esc_html($kinds[(string) $v] ?? (string) $v) . '</span>';
            case 'since': case 'date': return $v !== '' ? esc_html(date_i18n('D j M', strtotime((string) $v . ' 12:00'))) : '–';
            case 'at': return $v !== '' ? esc_html(date_i18n('j M, H:i', strtotime((string) $v))) : '–';
            case 'hours': return esc_html(number_format_i18n((int) $v));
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
    foreach ($cols as $c) echo '<th' . (in_array($c, $num, true) ? ' class="num"' : '') . '>' . esc_html($head[$c] ?? $label($c)) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ((array) ($r['rows'] ?? []) as $row) {
        echo '<tr>';
        foreach ($cols as $c) echo '<td' . (in_array($c, $num, true) ? ' class="num"' : '') . ' data-label="' . esc_attr($head[$c] ?? $label($c)) . '">' . $cell($c, (array) $row) . '</td>';
        echo '</tr>';
    }
    if (!(array) ($r['rows'] ?? [])) echo '<tr><td colspan="' . count($cols) . '">' . esc_html__('No one matches.', 'workforce-one') . '</td></tr>';
    echo '</tbody></table></div>';
};
$table = function (array $r) use ($fmt, $label, $list, &$table) {
    $kind = (string) ($r['kind'] ?? 'totals');
    $cols = (array) ($r['columns'] ?? []);
    if ($kind === 'totals') {
        $t = (array) ($r['totals'] ?? []); $p = (array) ($r['previous'] ?? []); $ch = (array) ($r['change'] ?? []);
        echo '<div class="wfo-ai-table"><table><thead><tr><th>' . esc_html__('Measure', 'workforce-one') . '</th><th class="num">' . esc_html__('This period', 'workforce-one') . '</th>';
        if ($p) echo '<th class="num">' . esc_html__('Before', 'workforce-one') . '</th><th class="num">' . esc_html__('Change', 'workforce-one') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($t as $k => $v) {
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
        $list($r, (array) ($r['list_columns'] ?? $cols));
        return;
    }
    $first = $kind === 'trend' ? 'date' : 'name';
    echo '<div class="wfo-ai-table"><table><thead><tr><th>' . esc_html($kind === 'trend' ? __('Day', 'workforce-one') : ($kind === 'groups' ? __('Group', 'workforce-one') : __('Employee', 'workforce-one'))) . '</th>';
    if ($kind === 'people') echo '<th>' . esc_html__('Department', 'workforce-one') . '</th>';
    foreach ($cols as $c) echo '<th class="num">' . esc_html($label($c)) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ((array) ($r['rows'] ?? []) as $row) {
        $first_v = $first === 'date' ? date_i18n('D d M', strtotime((string) $row['date'] . ' 12:00')) : (string) $row['name'];
        echo '<tr><td>' . esc_html($first_v) . '</td>';
        if ($kind === 'people') echo '<td>' . esc_html((string) ($row['department'] ?? '')) . '</td>';
        foreach ($cols as $c) echo '<td class="num">' . esc_html($fmt($c, array_key_exists($c, $row) ? $row[$c] : 0)) . '</td>';
        echo '</tr>';
    }
    if (!(array) ($r['rows'] ?? [])) echo '<tr><td colspan="' . (count($cols) + ($kind === 'people' ? 2 : 1)) . '">' . esc_html__('No one matches.', 'workforce-one') . '</td></tr>';
    echo '</tbody></table></div>';
};
$examples = [__('Who was late more than 3 times this month?', 'workforce-one'), __('Attendance rate this month compared with last month', 'workforce-one'), __('Who has pending leave requests?', 'workforce-one'),
    __('Who is the most committed this month?', 'workforce-one'), __('Who is the least committed this month?', 'workforce-one'), __('Who was absent the most last month?', 'workforce-one'), __('Who worked the most hours last week?', 'workforce-one')];
if (!empty($more['requests'])) array_push($examples, __('Who has more than 3 overtime requests this month?', 'workforce-one'), __('Which requests are overdue, and with whom?', 'workforce-one'));
if (!empty($more['schedule'])) array_push($examples, __('Who is in the office on Sunday?', 'workforce-one'), __('Who has fewer than 3 office days next week?', 'workforce-one'));
if (!empty($more['lock'])) $examples[] = __('What changed in this week after it became final?', 'workforce-one');
?>
<section class="wfo-ai-ask" data-ai-ask aria-label="<?php esc_attr_e('Ask about the reports', 'workforce-one'); ?>">
    <div class="wfo-ai-ask-head"><?php echo Icons::svg('sparkle', 20, 2); ?><div><b><?php esc_html_e('Ask about the reports', 'workforce-one'); ?></b><span><?php echo !empty($groq) ? esc_html__('Ask about your reports. Groq explains the figures calculated by the plugin.', 'workforce-one') : ($any_more ? esc_html__('Ask in your own words about attendance, leave, requests and the schedule. The plugin computes the numbers; Gemini explains them.', 'workforce-one') : esc_html__('Ask in your own words about attendance and leave. The plugin computes the numbers; Gemini explains them.', 'workforce-one')); ?></span></div>
        <?php if ($chat): ?><form method="post" action="<?php echo esc_url($post_url); ?>" data-ai-reset data-confirm="<?php esc_attr_e('Clear the conversation?', 'workforce-one'); ?>"><input type="hidden" name="action" value="ews_ai_chat_reset"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>"><button type="submit" class="ews-btn ews-btn-ghost wfo-ai-clear"><?php esc_html_e('Clear the conversation', 'workforce-one'); ?></button></form><?php endif; ?>
    </div>
    <?php if ($message && $message['text'] !== ''): ?><div class="ews-notice wfo-ai-msg is-<?php echo esc_attr($message['type']); ?>" role="<?php echo $message['type'] === 'error' ? 'alert' : 'status'; ?>"><?php echo esc_html($message['text']); ?></div><?php endif; ?>
    <?php if ($chat): ?><div class="wfo-ai-chat" aria-live="polite" data-ai-chat>
        <?php foreach ($chat as $ci => $c):
            // 3.31.191 (docs/tasks/ai-prompts.md; mockups docs/mockups/ai-prompts/): a clarifying question, a suggestion, a name choice.
            $type = (string) ($c['type'] ?? '');
            if ($type === 'clarify' || $type === 'suggest' || $type === 'choose'): ?>
        <p class="wfo-ai-me"><?php echo esc_html((string) $c['q']); ?></p>
        <?php if ($type === 'clarify'): ?>
        <div class="wfo-ai-a wfo-ai-clarify"><p class="wfo-ai-text"><?php echo esc_html((string) $c['text']); ?></p><p class="wfo-ai-label"><?php esc_html_e('Reply in the box below.', 'workforce-one'); ?></p></div>
        <?php elseif ($type === 'suggest'): ?>
        <div class="wfo-ai-a is-refused"><?php if (!empty($c['why']['text'])): ?><p class="wfo-ai-text"><?php echo esc_html((string) $c['why']['text']); ?></p><?php endif; ?>
            <div class="wfo-ai-try"><?php esc_html_e('Try:', 'workforce-one'); ?> <button type="button" class="wfo-ai-chip" data-ai-example><?php echo esc_html((string) $c['text']); ?></button></div></div>
        <?php else: $pending = $ci === count($chat) - 1; ?>
        <div class="wfo-ai-a wfo-ai-clarify"><p class="wfo-ai-text"><?php
            /* translators: 1: how many people, 2: the name as typed */
            if ((string) ($c['who'] ?? '') !== '') echo esc_html(sprintf(__('%1$d employees in your reports match "%2$s". Which one?', 'workforce-one'), count((array) $c['ids']), (string) $c['who']));
            /* translators: %d: how many people */
            else echo esc_html(sprintf(__('%d employees in your reports match that name. Which one?', 'workforce-one'), count((array) $c['ids']))); ?></p>
            <?php if ($pending): ?><div class="wfo-ai-choices"><?php foreach ((array) $c['names'] as $i => $nm): ?><form method="post" action="<?php echo esc_url($post_url); ?>" data-ai-choice><input type="hidden" name="action" value="ews_ai_ask"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>"><input type="hidden" name="choice" value="<?php echo (int) $i; ?>"><button type="submit"><?php echo esc_html((string) $nm[0]); ?><?php if ((string) $nm[1] !== ''): ?> <span>· <?php echo esc_html((string) $nm[1]); ?></span><?php endif; ?></button></form><?php endforeach; ?></div>
            <p class="wfo-ai-label"><?php esc_html_e('This does not count as a new question.', 'workforce-one'); ?></p><?php endif; ?></div>
        <?php endif; continue; endif;
            $r = (array) $c['result']; $ok = ($c['status'] ?? '') === 'ok'; ?>
        <p class="wfo-ai-me"><?php echo esc_html((string) $c['q']); ?></p>
        <div class="wfo-ai-a<?php echo $ok ? '' : ' is-withheld'; ?>">
            <?php if ($ok): ?><p class="wfo-ai-text"><?php echo esc_html((string) $c['text']); ?></p>
            <p class="wfo-ai-label"><?php echo Icons::svg('sparkle', 14, 2); ?><?php if (!empty($groq)) esc_html_e('Written by Groq from these numbers. It can be wrong.', 'workforce-one'); else esc_html_e('Written by Gemini from these numbers. It can be wrong.', 'workforce-one'); ?></p>
            <?php elseif (($c['status'] ?? '') === 'withheld'): ?><p class="wfo-ai-label"><?php echo Icons::svg('alert', 14, 2); ?><?php esc_html_e('The explanation was withheld: it had a number that is not in the report. The numbers below are the plugin\'s own.', 'workforce-one'); ?></p>
            <?php else: ?><p class="wfo-ai-label"><?php echo Icons::svg('alert', 14, 2); ?><?php if (!empty($groq)) esc_html_e('Groq did not return a verified explanation. The table shows the report figures.', 'workforce-one'); else esc_html_e('Google did not explain these numbers this time. The numbers below are the plugin\'s own.', 'workforce-one'); ?></p><?php endif; ?>
            <?php $table($r);
            if (!empty($r['ramadan']['days'])) {
                // 3.31.191 (owner): written by the plugin, so it shows even when the words are withheld.
                /* translators: %d: Ramadan working days in the period */
                echo '<p class="wfo-ai-rm-note">' . Icons::svg('sun', 14, 2) . ' ' . esc_html(sprintf(_n('The period has %d Ramadan working day: lateness and early leave on it are counted from the Ramadan hours, where they apply.', 'The period has %d Ramadan working days: lateness and early leave on them are counted from the Ramadan hours, where they apply.', (int) $r['ramadan']['days'], 'workforce-one'), (int) $r['ramadan']['days'])) . '</p>';
            }
            $more_report = in_array($r['report'] ?? '', ['Requests', 'Schedule'], true);
            if ($more_report) {
                // 3.31.175: what the numbers mean, under the table (mockups ai-reports-2).
                $notes = [];
                $q = (string) ($c['plan']['query'] ?? '');
                if ($q === 'requests_overdue') {
                    $notes[] = __('Overdue = waiting longer than the step allows, as in My approvals. Early-leave requests and older requests with no approval path are never overdue.', 'workforce-one');
                    $nd = (int) ($r['totals']['waiting_without_deadline'] ?? 0);
                    /* translators: %d: requests */
                    if ($nd) $notes[] = sprintf(_n('%d more request is waiting with no deadline.', '%d more requests are waiting with no deadline.', $nd, 'workforce-one'), $nd);
                } elseif ($q === 'schedule_people') $notes[] = __('Days not planned yet count as "Not set".', 'workforce-one');
                elseif ($q === 'schedule_vs_attendance') $notes[] = !empty($groq) ? __('Sign-in places and times stay inside the plugin.', 'workforce-one') : __('Sign-in places and times are read inside the plugin only and never sent to Google.', 'workforce-one');
                elseif ($q === 'schedule_changes') {
                    $notes[] = __('Any change after the week became final counts, even one an administrator made.', 'workforce-one');
                }
                foreach ($notes as $n) echo '<p class="wfo-ai-note">' . esc_html($n) . '</p>';
            }
            $said = (array) ($c['plan']['notes'] ?? []);
            if (($r['metric'] ?? '') === 'commitment_rate') echo '<p class="wfo-ai-note">' . esc_html__('Commitment = days on time out of the days they had to come. Late and absent days lower it; leave is not counted.', 'workforce-one') . '</p>';
            if (in_array('until_today', $said, true)) echo '<p class="wfo-ai-note">' . esc_html__('Counted up to today: the rest of the period has not happened yet.', 'workforce-one') . '</p>';
            if (in_array('near_place', $said, true)) echo '<p class="wfo-ai-note">' . esc_html__('No department or team has exactly the name you wrote. This is the closest one.', 'workforce-one') . '</p>';
            if (in_array('no_condition', $said, true)) echo '<p class="wfo-ai-note">' . esc_html__('Every waiting request is listed: the condition in the question was not applied.', 'workforce-one') . '</p>';
            if (in_array('own_department', $said, true)) echo '<p class="wfo-ai-note">' . esc_html__('Your reports have one department, so this is its own figure.', 'workforce-one') . '</p>';
            ?>
            <div class="wfo-ai-foot"><span><?php
                $ps = (string) ($r['period']['start'] ?? ''); $pe = (string) ($r['period']['end'] ?? '');
                $period = $more_report && $ps === $pe ? date_i18n('D j M Y', strtotime($ps . ' 12:00')) : date_i18n('d M', strtotime($ps . ' 12:00')) . ' – ' . date_i18n('d M Y', strtotime($pe . ' 12:00'));
                $q_name = (string) ($c['plan']['query'] ?? '');
                $rname = ['Leave & Balances' => __('Leave & Balances', 'workforce-one'), 'Requests' => __('Requests report', 'workforce-one'), 'Schedule' => __('Schedule', 'workforce-one')][$r['report']] ?? __('Attendance Summary', 'workforce-one');
                if (($c['plan']['query'] ?? '') === 'requests_overdue') $period = __('now', 'workforce-one');
                // 3.31.211: how the question was read, so a wrong reading is seen at once.
                $plan = (array) ($c['plan'] ?? []);
                $what = [];
                if (!empty($plan['kind'])) $what[] = $kinds[(string) $plan['kind']] ?? '';
                if (($r['kind'] ?? '') !== 'trend' && $q_name !== 'requests_overdue' && $q_name !== 'schedule_changes') $what[] = $label(!empty($plan['category']) ? (string) $plan['category'] : (string) ($r['metric'] ?? ''));
                $op = (string) ($plan['op'] ?? ''); $n = $fmt((string) ($r['metric'] ?? ''), $plan['value'] ?? 0);
                /* translators: %s: a number, for example "more than 3" */
                if ($op === 'gt' && (int) ($plan['value'] ?? 0) > 0) $what[] = sprintf(__('more than %s', 'workforce-one'), $n);
                /* translators: %s: a number */
                elseif ($op === 'gte') $what[] = sprintf(__('at least %s', 'workforce-one'), $n);
                /* translators: %s: a number */
                elseif ($op === 'lt') $what[] = sprintf(__('less than %s', 'workforce-one'), $n);
                /* translators: %s: a number */
                elseif ($op === 'lte') $what[] = sprintf(__('at most %s', 'workforce-one'), $n);
                /* translators: %s: a number */
                elseif ($op === 'eq') $what[] = sprintf(__('exactly %s', 'workforce-one'), $n);
                if (!empty($r['_ranking'])) $what[] = ($plan['sort'] ?? 'desc') === 'asc' ? __('lowest first', 'workforce-one') : __('highest first', 'workforce-one');
                $parts = array_values(array_filter([$rname, implode(__(', ', 'workforce-one'), array_filter($what, 'strlen')), $period], 'strlen'));
                if (!empty($r['compare_period']['start']))
                    /* translators: %s: an earlier period, for example "01 Nov – 23 Nov 2026" */
                    $parts[] = sprintf(__('compared with %s', 'workforce-one'), date_i18n('d M', strtotime($r['compare_period']['start'] . ' 12:00')) . ' – ' . date_i18n('d M Y', strtotime($r['compare_period']['end'] . ' 12:00')));
                if (!empty($r['scope']['department']) && $r['scope']['department'] !== 'all') $parts[] = (string) $r['scope']['department'];
                if (!empty($r['scope']['team'])) $parts[] = (string) $r['scope']['team'];
                if (!empty($r['scope']['employee'])) $parts[] = (string) $r['scope']['employee'];
                /* translators: 1: rows shown, 2: rows in all */
                if (in_array($r['kind'] ?? '', ['people', 'groups', 'list', 'trend'], true))
                    $parts[] = sprintf(/* translators: 1: rows shown, 2: all rows */ __('%1$d of %2$d', 'workforce-one'), count($r['rows']), (int) $r['rows_total']);
                echo esc_html(implode(' · ', $parts));
            ?></span>
            <?php if ((string) $c['link'] !== ''): ?><a class="ews-btn" href="<?php echo esc_url((string) $c['link']); ?>"><?php echo esc_html(!$more_report ? __('Open in Reports', 'workforce-one') : ($r['report'] === 'Requests' ? __('Open Requests', 'workforce-one') : __('Open the week in Attendance', 'workforce-one'))); ?> <?php echo Icons::svg('arrow', 14, 2); ?></a><?php endif; ?></div>
        </div>
        <?php endforeach; ?>
    </div><?php endif; ?>
    <div class="wfo-ai-chips"><?php foreach ($examples as $x): ?><button type="button" class="wfo-ai-chip" data-ai-example><?php echo esc_html($x); ?></button><?php endforeach; ?></div>
    <form class="wfo-ai-row" method="post" action="<?php echo esc_url($post_url); ?>" data-ai-form data-thinking="<?php if (!empty($groq)) esc_attr_e('Groq is working on your question…', 'workforce-one'); else esc_attr_e('Gemini is working on it… This can take up to a minute.', 'workforce-one'); ?>" data-failed="<?php esc_attr_e('The question could not be sent. Try again.', 'workforce-one'); ?>">
        <input type="hidden" name="action" value="ews_ai_ask"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>">
        <input type="text" name="text" maxlength="300" required aria-label="<?php esc_attr_e('Your question', 'workforce-one'); ?>" placeholder="<?php esc_attr_e('e.g. Who was absent more than 2 days last week?', 'workforce-one'); ?>"<?php echo $left > 0 ? '' : ' disabled'; ?>>
        <button type="submit" class="ews-btn wfo-ai-go"<?php echo $left > 0 ? '' : ' disabled'; ?>><?php echo Icons::svg('sparkle', 16, 2); ?> <?php esc_html_e('Ask', 'workforce-one'); ?></button>
    </form>
    <p class="wfo-ai-thinking" data-ai-status role="status" hidden></p>
    <p class="wfo-ai-note"><?php echo esc_html(sprintf(/* translators: %d: questions left today */ _n('%d question left today.', '%d questions left today.', $left, 'workforce-one'), $left)); ?> <?php echo !empty($groq) ? esc_html__('Sent to Groq: your question, report context and a sample of matching rows with names and figures.', 'workforce-one') : ($any_more ? esc_html__('Sent to Google: your question, and the department and employee names in the answer with their numbers only.', 'workforce-one') : esc_html__('Sent to Google: your question, and the department and employee names in the report with their numbers only.', 'workforce-one')); ?></p>
</section>
