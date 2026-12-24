<?php
namespace WorkforceOne\Ai;

if (!defined('ABSPATH')) exit;

/**
 * AI on reports, the chat sheet (3.31.213, docs/tasks/ai-ask-sheet.md §3, §4): the ready questions, and the buttons after the last answer.
 * A button changes the stored plan by a fixed rule and the plugin computes it: no AI, no daily question (owner). The page sends only the
 * button's key; it is accepted only when follow() offers it for that answer.
 *
 * Pure: no WordPress calls.
 */
final class AskButtons
{
    public const MAX = 3;
    /** How many ready questions the row in the page shows; the rest are in the sheet. */
    public const ROW = 5;
    private const BACK = ['this_month' => 'last_month', 'this_week' => 'last_week', 'today' => 'yesterday'];
    private const COUNTS = ['late', 'absent', 'missing_sign_out', 'early_minutes', 'late_minutes'];

    /**
     * The ready questions' keys in order. $on: requests, overtime, schedule, sunday (a working day), lock, admin.
     * @param array<string,bool> $on @return list<string>
     */
    public static function ready(array $on): array
    {
        $r = !empty($on['requests']);
        $s = !empty($on['schedule']);
        $all = ['least' => true, 'late3' => true, 'compare' => true, 'overdue' => $r, 'sunday' => $s && !empty($on['sunday']), 'most' => true, 'dept' => !empty($on['admin']), 'absent' => true,
            'hours' => true, 'pending' => true, 'overtime3' => $r && !empty($on['overtime']), 'office3' => $s, 'changed' => $s && !empty($on['lock'])];
        return array_keys(array_filter($all));
    }

    /**
     * The buttons for an answer: key => what its label needs. @param array<string,mixed> $plan the stored plan @param array<string,mixed> $r the stored result
     * @return array<string,string>
     */
    public static function follow(array $plan, array $r, bool $admin): array
    {
        $p = (string) ($plan['period'] ?? '');
        $q = (string) ($plan['query'] ?? '');
        if ($p === '' || $q === '') return [];   // an answer of an earlier version: its plan is not complete
        $m = (string) ($plan['metric'] ?? '');
        $kind = (string) ($r['kind'] ?? '');
        $rows = (array) ($r['rows'] ?? []);
        $one = (string) ($r['scope']['employee'] ?? '') !== '';
        $att = in_array($q, ['attendance_people', 'attendance_totals'], true);
        $o = [];
        if ($q !== 'requests_overdue') {
            if (isset(self::BACK[$p])) $o['prev'] = self::BACK[$p];
            elseif (in_array($p, ['last_month', 'last_week', 'yesterday'], true) && $q !== 'leave_people') $o['now'] = (string) array_search($p, self::BACK, true);
        }
        if ($q === 'requests_overdue' && $m === 'overdue') $o['all_waiting'] = '';
        if ($kind === 'groups' && ($plan['group_by'] ?? '') === 'department' && isset($rows[0]['name']) && (!empty($rows[0][$m]) || in_array($m, AnswerCard::RATES, true))
            && in_array($q, ['attendance_totals', 'leave_totals'], true)) $o['in_top'] = (string) $rows[0]['name'];
        if (!$one && $kind === 'totals' && $att && in_array($m, self::COUNTS, true) && !empty($r['totals'][$m])) $o['who'] = '';
        if (!$one && $q === 'schedule_day' && $kind === 'totals' && in_array($m, ReportQueries::CATEGORIES, true) && !empty($r['totals'][$m])) $o['who'] = '';
        if ($kind === 'totals' && in_array($q, ['attendance_totals', 'leave_totals', 'requests_totals'], true) && empty($r['compare_period'])) $o['compare'] = '';
        if (!$one && !empty($r['_ranking']) && $kind === 'people' && in_array($m, ['commitment_rate', 'attendance_rate', 'punctuality_rate'], true)) $o['flip'] = ($plan['sort'] ?? 'desc') === 'asc' ? 'desc' : 'asc';
        // "They" are everyone who was late: not after "never late" or "more than 3 times", whose people are others.
        $op = (string) ($plan['op'] ?? '');
        if (!$one && $q === 'attendance_people' && $m === 'late' && !empty($rows[0]['late']) && ($op === '' || ($op === 'gt' && (int) ($plan['value'] ?? 0) === 0))) $o['minutes'] = '';
        if ($q === 'schedule_people' && $p === 'this_week') $o['next_week'] = '';
        if ($admin && !$one && $kind !== 'groups' && in_array($q, ['attendance_people', 'attendance_totals', 'leave_people', 'leave_totals'], true) && empty($plan['department']) && ($plan['team'] ?? '') === '') $o['by_dept'] = '';
        return array_slice($o, 0, self::MAX, true);
    }

    /**
     * The changed plan, or null when it cannot be: a period that is not there, a department the person no longer sees.
     * $ctx: today, ranges, weeks (as ReportQueries::validate()), departments (name => id in the person's scope now).
     * @param array<string,mixed> $plan @param array<string,mixed> $r @param array<string,mixed> $ctx @return array<string,mixed>|null
     */
    public static function apply(string $key, array $plan, array $r, array $ctx): ?array
    {
        $give = static function (string $period) use ($plan, $ctx): ?array {
            $planned = in_array($plan['family'] ?? '', ['schedule', 'vs', 'changes'], true);
            $x = ($planned ? ($ctx['weeks'][$period] ?? null) : null) ?? ($ctx['ranges'][$period] ?? null);
            if (!is_array($x) || ($x[0] ?? '') === '' || ($x[1] ?? '') === '') return null;
            $future = in_array($plan['query'], ['schedule_people', 'schedule_changes'], true);
            $end = !$future && $x[1] > $ctx['today'] ? (string) $ctx['today'] : (string) $x[1];
            return $end < $x[0] ? null : ['period' => $period, 'start' => (string) $x[0], 'end' => $end];
        };
        // What was said about the question stays only where it still holds: a guessed department, one department's own figure, the days counted.
        $keep = ['near_place'];
        if (in_array($key, ['prev', 'now', 'compare'], true)) $keep[] = 'own_department';
        if (!in_array($key, ['prev', 'now', 'next_week'], true)) $keep[] = 'until_today';
        $plan['notes'] = array_values(array_intersect((array) ($plan['notes'] ?? []), $keep));
        $every = !empty($plan['all_expected_on_time']) && in_array($key, ['prev', 'now'], true);   // "every working day": the same condition in the other period
        $plan['all_expected_on_time'] = $every;
        $all = ['limit' => ReportQueries::MAX_ROWS, 'display_limit' => PHP_INT_MAX, 'compare' => null];
        switch ($key) {
            case 'prev':
            case 'now':
                $to = $key === 'prev' ? (self::BACK[$plan['period'] ?? ''] ?? '') : (string) array_search($plan['period'] ?? '', self::BACK, true);
                $d = $to !== '' ? $give($to) : null;
                // As ReportQueries::validate(): up to yesterday, so nobody is left out for a day they have not signed in yet.
                if ($every && $d !== null && $d['end'] >= $ctx['today'] && $d['start'] < $ctx['today']) $d['end'] = gmdate('Y-m-d', strtotime($ctx['today'] . ' 12:00 -1 day'));
                return $d === null ? null : array_merge($plan, $d, ['compare' => null]);
            case 'next_week':
                $d = $give('next_week');
                return $d === null ? null : array_merge($plan, $d);
            case 'compare':
                return array_merge($plan, ['compare' => ReportQueries::comparePeriod((string) $plan['period'], (string) $plan['start'], (string) $plan['end'], 'previous_period')]);
            case 'who':
                if ($plan['query'] === 'schedule_day') return array_merge($plan, $all, ['category' => $plan['metric'], 'group_by' => 'none']);
                return array_merge($plan, $all, ['query' => 'attendance_people', 'op' => 'gt', 'value' => 0, 'sort' => 'desc', 'group_by' => 'none']);
            case 'flip':
                return array_merge($plan, ['sort' => ($plan['sort'] ?? 'desc') === 'asc' ? 'desc' : 'asc']);
            case 'minutes':
                return array_merge($plan, $all, ['metric' => 'late_minutes', 'op' => 'gt', 'value' => 0, 'sort' => 'desc']);
            case 'all_waiting':
                return array_merge($plan, ['metric' => 'waiting']);
            case 'by_dept':
                return array_merge($plan, $all, ['query' => strpos((string) $plan['query'], 'leave') === 0 ? 'leave_totals' : 'attendance_totals', 'group_by' => 'department', 'op' => '', 'value' => null]);
            case 'in_top':
                $id = (int) ($ctx['departments'][(string) ($r['rows'][0]['name'] ?? '')] ?? 0);
                if (!$id) return null;
                $rate = in_array($plan['metric'], AnswerCard::RATES, true);
                return array_merge($plan, $all, ['query' => strpos((string) $plan['query'], 'leave') === 0 ? 'leave_people' : 'attendance_people', 'group_by' => 'none', 'department' => $id],
                    $rate ? ['op' => '', 'value' => null, 'limit' => 5, 'display_limit' => 5] : ['op' => 'gt', 'value' => 0]);
        }
        return null;
    }
}
