<?php
namespace WorkforceOne\Ai;

if (!defined('ABSPATH')) exit;

/**
 * AI on reports, the chat sheet (3.31.213, docs/tasks/ai-ask-sheet.md §2): what an answer shows first. The large figure (or "nobody"),
 * what it is, what is said beside it, and a few bars or lines, all taken from the stored result: nothing is computed again, so the card
 * and the full table under it cannot differ. Keys and numbers only; templates/app/report-ask-answer.php writes the words.
 *
 * Pure: no WordPress calls.
 */
final class AnswerCard
{
    public const BARS = 5;
    public const NAMES = 8;
    public const RATES = ['attendance_rate', 'punctuality_rate', 'commitment_rate', 'rate', 'office_share'];
    public const MINUTES = ['late_minutes', 'early_minutes', 'worked_minutes'];
    private const LESS_IS_GOOD = ['late', 'absent', 'late_minutes', 'early_minutes', 'missing_sign_out', 'overdue'];

    /**
     * @param array<string,mixed> $entry a stored answer (result, plan)
     * @return array{fig:array<string,mixed>,title:array<string,mixed>,sub:list<list<mixed>>,viz:array<string,mixed>}|null null: only the text and the table
     */
    public static function make(array $entry): ?array
    {
        $r = is_array($entry['result'] ?? null) ? $entry['result'] : [];
        $plan = is_array($entry['plan'] ?? null) ? $entry['plan'] : [];
        $m = (string) ($r['metric'] ?? '');
        $q = (string) ($plan['query'] ?? '');
        $t = is_array($r['totals'] ?? null) ? $r['totals'] : [];
        $rows = array_values(array_filter((array) ($r['rows'] ?? []), 'is_array'));
        $total = (int) ($r['rows_total'] ?? count($rows));
        if ($m === '') return null;
        $person = (string) ($r['scope']['employee'] ?? '');
        if ($person !== '' && $q !== 'requests_overdue' && $q !== 'schedule_changes' && isset($t[$m]) && ($r['kind'] ?? '') !== 'trend') return self::person($r, $plan, $person, $m, $t);
        switch ((string) ($r['kind'] ?? '')) {
            case 'totals': return isset($t[$m]) ? self::totals($r, $q, $m, $t) : null;
            case 'people': return !empty($r['_ranking']) ? self::ranking($r, $m, $rows, $total) : self::people($r, $m, $rows, $total);
            case 'groups': return !empty($r['filter']) && empty($r['_ranking']) ? self::groups($m, $rows, $total) : self::ranking($r, $m, $rows, $total);
            case 'trend': return self::trend($m, $rows);
            case 'list': return self::listed($r, $q, $m, $t, $rows, $total);
        }
        return null;
    }

    /** Whether a change is good news: true, false, or null when it is neither. */
    public static function good(string $metric, string $direction): ?bool
    {
        if ($direction !== 'up' && $direction !== 'down') return null;
        if (in_array($metric, self::LESS_IS_GOOD, true)) return $direction === 'down';
        if (in_array($metric, ['attendance_rate', 'punctuality_rate', 'commitment_rate'], true)) return $direction === 'up';
        return null;
    }

    /** The columns of the full table, the measure asked for first. @param list<string> $cols @return list<string> */
    public static function columns(array $cols, string $metric): array
    {
        if (!in_array($metric, $cols, true)) return array_values($cols);
        return array_merge([$metric], array_values(array_diff($cols, [$metric])));
    }

    /** @param array<string,mixed> $r @param array<string,mixed> $t @return array<string,mixed> */
    private static function totals(array $r, string $q, string $m, array $t): array
    {
        $sub = [];
        $viz = ['type' => 'none'];
        $empty = self::noBefore($r);
        if (!$empty && is_array($r['previous'] ?? null) && isset($r['previous'][$m])) {
            $c = (array) ($r['change'][$m] ?? []);
            $dir = (string) ($c['direction'] ?? 'same');
            $sub[] = ['change', $dir, $c['diff'] ?? 0, self::good($m, $dir)];
            $viz = self::bars($m, [['key' => 'now', 'value' => $t[$m]], ['key' => 'before', 'value' => $r['previous'][$m]]]);
        } elseif ($q === 'schedule_day') {
            $sub[] = ['of', (int) ($t['people'] ?? 0)];
            $viz = self::bars('people', self::keys($t, ReportQueries::CATEGORIES), (int) ($t['people'] ?? 0));
        } elseif (in_array($q, ['requests_totals', 'requests_people'], true)) {
            $viz = self::bars('all', self::keys($t, array_slice(ReportQueries::REQUESTS, 1)), (int) ($t['all'] ?? 0));
        } elseif ($q === 'schedule_vs_attendance') {
            $viz = self::bars($m, self::keys($t, ReportQueries::VS));
        } elseif (isset($t['present'], $t['late'], $t['absent']) && !in_array($m, self::MINUTES, true) && $m !== 'missing_sign_out') {
            $viz = self::bars('present', self::keys($t, ['present', 'late', 'absent']));
        }
        if (self::noDays($m, $t)) $sub[] = ['nodata'];
        if ($empty) $sub[] = ['nodata_before'];
        return ['fig' => ['metric' => $m, 'value' => $t[$m]], 'title' => ['label' => $m], 'sub' => $sub, 'viz' => $viz];
    }

    /** One person: their own figure, never "1 employee". @param array<string,mixed> $r @param array<string,mixed> $plan @param array<string,mixed> $t @return array<string,mixed> */
    private static function person(array $r, array $plan, string $name, string $m, array $t): array
    {
        $sub = [['label', $m]];
        if (($plan['query'] ?? '') === 'schedule_day') {
            foreach (ReportQueries::CATEGORIES as $c) if (!empty($t[$c])) return ['fig' => ['word' => $c], 'title' => ['names' => [$name], 'more' => 0], 'sub' => [], 'viz' => ['type' => 'none']];
        }
        $empty = self::noBefore($r);
        if (!$empty && is_array($r['previous'] ?? null) && isset($r['previous'][$m])) {
            $dir = (string) ($r['change'][$m]['direction'] ?? 'same');
            $sub[] = ['change', $dir, $r['change'][$m]['diff'] ?? 0, self::good($m, $dir)];
        } elseif ($m === 'commitment_rate') $sub[] = ['days', (int) ($t['present'] ?? 0), (int) ($t['late'] ?? 0), (int) ($t['absent'] ?? 0)];
        if (self::noDays($m, $t)) $sub[] = ['nodata'];
        if ($empty) $sub[] = ['nodata_before'];
        return ['fig' => ['metric' => $m, 'value' => $t[$m]], 'title' => ['names' => [$name], 'more' => 0], 'sub' => $sub, 'viz' => ['type' => 'none']];
    }

    /** @param array<string,mixed> $r @param list<array<string,mixed>> $rows @return array<string,mixed> */
    private static function people(array $r, string $m, array $rows, int $total): array
    {
        if (!$rows) return self::nobody($m);
        $sub = [['cond']];
        if ((int) ($r['_people'] ?? 0) >= $total) $sub[] = ['of', (int) $r['_people']];
        return ['fig' => ['count' => $total], 'title' => ['count' => 'employees'], 'sub' => $sub, 'viz' => self::bars($m, self::named($rows, $m), (int) ($r['working_days'] ?? 0))];
    }

    /** @param list<array<string,mixed>> $rows @return array<string,mixed> */
    private static function groups(string $m, array $rows, int $total): array
    {
        if (!$rows) return ['fig' => ['word' => 'nothing'], 'title' => ['label' => $m], 'sub' => [['only']], 'viz' => ['type' => 'none']];
        return ['fig' => ['count' => $total], 'title' => ['count' => 'groups'], 'sub' => [['cond']], 'viz' => self::bars($m, self::named($rows, $m))];
    }

    /** @param array<string,mixed> $r @param list<array<string,mixed>> $rows @return array<string,mixed> */
    private static function ranking(array $r, string $m, array $rows, int $total): array
    {
        $most = ($r['_order'] ?? 'desc') === 'desc';
        if (!$rows || ($most && ($rows[0][$m] ?? 0) == 0)) return self::nobody($m);
        $ties = max(1, (int) ($r['_ties'] ?? 1));
        $top = $rows[0];
        $names = array_map('strval', array_column(array_slice($rows, 0, min($ties, 3)), 'name'));
        $sub = [['label', $m]];
        if ($ties > 1) $sub[] = ['equal', $ties];
        elseif ($m === 'commitment_rate' && isset($top['present'])) $sub[] = ['days', (int) $top['present'], (int) ($top['late'] ?? 0), (int) ($top['absent'] ?? 0)];
        $list = self::named($rows, $m);
        foreach ((array) ($r['_after'] ?? []) as $a) if (is_array($a) && count($list) < self::BARS) $list[] = ['name' => (string) ($a['name'] ?? ''), 'value' => $a['value'] ?? 0];
        if ($most) $list = array_values(array_filter($list, static function ($x) { return $x['value'] != 0; }));
        $viz = count($list) > 1 ? self::bars($m, $list) : ['type' => 'none'];
        $viz['soft'] = !$most;
        // Never on time in days they had to come: in words, clearer than a large 0%.
        $fig = $m === 'commitment_rate' && isset($top['present']) && !$top['present'] ? ['word' => 'no_day'] : ['metric' => $m, 'value' => $top[$m] ?? 0];
        return ['fig' => $fig, 'title' => ['names' => $names, 'more' => max(0, $ties - count($names))], 'sub' => $sub, 'viz' => $viz];
    }

    /** @param list<array<string,mixed>> $rows @return array<string,mixed>|null */
    private static function trend(string $m, array $rows): ?array
    {
        $m = $rows && !array_key_exists($m, $rows[0]) ? 'rate' : $m;
        $last = null;
        $cols = [];
        foreach ($rows as $x) {
            $v = $x[$m] ?? null;
            $cols[] = ['date' => (string) ($x['date'] ?? ''), 'value' => $v];
            if ($v !== null) $last = $x;
        }
        if ($last === null) return ['fig' => ['word' => 'nothing'], 'title' => ['label' => $m], 'sub' => [['nodata']], 'viz' => ['type' => 'none']];
        $max = in_array($m, self::RATES, true) ? 100 : max(1, (int) max(array_map(static function ($c) { return (float) ($c['value'] ?? 0); }, $cols)));
        return ['fig' => ['metric' => $m, 'value' => $last[$m]], 'title' => ['label' => $m], 'sub' => [['day', (string) $last['date']]],
            'viz' => count($cols) > 1 ? ['type' => 'columns', 'metric' => $m, 'max' => $max, 'rows' => $cols] : ['type' => 'none']];
    }

    /** Lists: requests waiting, the names of a day, the plan against attendance, changes. @param array<string,mixed> $r @param array<string,mixed> $t @param list<array<string,mixed>> $rows @return array<string,mixed> */
    private static function listed(array $r, string $q, string $m, array $t, array $rows, int $total): array
    {
        $lines = ['type' => $rows ? 'lines' : 'none', 'of' => $q, 'rows' => array_slice($rows, 0, $q === 'schedule_day' ? self::NAMES : self::BARS)];
        $lines['more'] = max(0, $total - count($lines['rows']));
        if ($q === 'requests_overdue') {
            $n = (int) ($t[$m] ?? $total);
            $sub = (int) ($t['waiting_without_deadline'] ?? 0) ? [['no_deadline', (int) $t['waiting_without_deadline']]] : [];
            return ['fig' => $n ? ['count' => $n] : ['word' => 'nothing'], 'title' => $n ? ['count' => 'requests', 'label' => $m] : ['label' => $m], 'sub' => $sub, 'viz' => $lines];
        }
        if ($q === 'schedule_day') {
            $c = (string) ($r['category'] ?? $m);
            if (!$rows) return array_merge(self::nobody($c), ['sub' => []]);
            return ['fig' => ['count' => $total], 'title' => ['count' => 'employees'], 'sub' => array_merge([['label', $c]], isset($t['people']) ? [['of', (int) $t['people']]] : []), 'viz' => $lines];
        }
        if ($q === 'schedule_changes') {
            if (!$rows) return ['fig' => ['word' => 'nothing'], 'title' => ['label' => 'changes'], 'sub' => [], 'viz' => ['type' => 'none']];
            return ['fig' => ['count' => $total], 'title' => ['count' => 'changes'], 'sub' => [['people', (int) ($t['people'] ?? 0)], ['by', (int) ($t['by_requests'] ?? 0), (int) ($t['by_edits'] ?? 0)]], 'viz' => $lines];
        }
        return ['fig' => ['metric' => $m, 'value' => $t[$m] ?? $total], 'title' => ['label' => $m], 'sub' => [], 'viz' => $lines];
    }

    /** @return array<string,mixed> */
    private static function nobody(string $m): array
    {
        return ['fig' => ['word' => 'nobody'], 'title' => ['label' => $m], 'sub' => [['only']], 'viz' => ['type' => 'none']];
    }

    /** Compared with a period nobody had to come in (a day off, a new site): there is no change to show. @param array<string,mixed> $r */
    private static function noBefore(array $r): bool
    {
        $p = $r['previous'] ?? null;
        return is_array($p) && isset($p['present'], $p['late'], $p['absent']) && (int) $p['present'] + (int) $p['late'] + (int) $p['absent'] === 0;
    }

    /** @param array<string,mixed> $t */
    private static function noDays(string $m, array $t): bool
    {
        return in_array($m, ['attendance_rate', 'punctuality_rate', 'commitment_rate'], true) && (int) ($t['present'] ?? 0) + (int) ($t['late'] ?? 0) + (int) ($t['absent'] ?? 0) === 0;
    }

    /** @param array<string,mixed> $t @param list<string> $keys @return list<array{key:string,value:mixed}> only those above 0 */
    private static function keys(array $t, array $keys): array
    {
        $o = [];
        foreach ($keys as $k) if (!empty($t[$k])) $o[] = ['key' => $k, 'value' => $t[$k]];
        return $o;
    }

    /** @param list<array<string,mixed>> $rows @return list<array{name:string,value:mixed}> */
    private static function named(array $rows, string $m): array
    {
        $o = [];
        foreach (array_slice($rows, 0, self::BARS) as $x) $o[] = ['name' => (string) ($x['name'] ?? ''), 'value' => $x[$m] ?? 0];
        return $o;
    }

    /**
     * Rates out of 100, the rest out of $max or of the largest shown; each with its width in percent.
     * @param list<array<string,mixed>> $rows @return array<string,mixed>
     */
    private static function bars(string $m, array $rows, int $max = 0): array
    {
        if (count($rows) < 1) return ['type' => 'none'];
        $top = in_array($m, self::RATES, true) ? 100.0 : (float) max($max, 1, (float) max(array_map(static function ($x) { return (float) $x['value']; }, $rows)));
        foreach ($rows as $i => $x) $rows[$i]['w'] = (int) round(min(100, max(0, (float) $x['value'] / $top * 100)));
        return ['type' => 'bars', 'metric' => $m, 'rows' => $rows];
    }
}
