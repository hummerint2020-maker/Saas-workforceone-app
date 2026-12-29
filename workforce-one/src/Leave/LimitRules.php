<?php
namespace WorkforceOne\Leave;

if (!defined('ABSPATH')) exit;

/**
 * The most people away on one day, and closed days (3.31.226, docs/tasks/leave-limit.md). Pure: no WordPress calls. Days are Y-m-d.
 *
 * A place: one person on one day that is a working day and not a company holiday. A leave takes its places from the moment it is sent (Pending) until it
 * is refused, withdrawn or cancelled. Sick and other unplanned leave takes a place and is never stopped (owner, 2026-12-29).
 * Several rules on one day: all of them apply; closed beats full, stop beats warn.
 */
final class LimitRules
{
    public const KINDS = ['limit', 'closed'];
    public const UNITS = ['people', 'percent'];
    public const ACTIONS = ['stop', 'warn'];
    public const MAX_ROWS = 100;
    public const MAX_PEOPLE = 5000;
    /** The nearest free period is looked for from so many days before the asked one to so many after it. */
    public const LOOK_BACK = 45;
    public const LOOK_AHEAD = 90;
    /** No suggestion for a longer leave (days it counts). */
    public const SUGGEST_MAX = 31;

    /**
     * A saved row, or null when it makes no sense (the rules leave it out; the list shows it in red).
     * @param object|array<string,mixed> $row
     * @return array{id:int,kind:string,name:string,department:int,amount:int,unit:string,start:string,end:string,yearly:bool,types:list<int>,action:string,rev:int}|null
     */
    public static function fromRow($row): ?array
    {
        $r = (array) $row;
        $rule = ['id' => (int) ($r['id'] ?? 0), 'kind' => (string) ($r['kind'] ?? ''), 'name' => (string) ($r['name'] ?? ''), 'department' => (int) ($r['department_id'] ?? 0),
            'amount' => (int) ($r['amount'] ?? 0), 'unit' => (string) ($r['unit'] ?? ''), 'start' => (string) ($r['start_on'] ?? ''), 'end' => (string) ($r['end_on'] ?? ''),
            'yearly' => (bool) (int) ($r['yearly'] ?? 0), 'types' => self::ids(explode(',', (string) ($r['leave_types'] ?? ''))), 'action' => (string) ($r['action'] ?? ''), 'rev' => (int) ($r['rev'] ?? 0)];
        return self::problem($rule) === '' ? $rule : null;
    }

    /**
     * The Limits form. @param array<string,mixed> $post @param int[] $departments ids that may be chosen @param int[] $types planned leave types that may be chosen
     * @return array{rule:?array<string,mixed>,error:string} error: '' | department | amount | dates | long | name | types
     */
    public static function fromPost(string $kind, array $post, array $departments, array $types): array
    {
        $text = static function (string $k) use ($post): string { return isset($post[$k]) && is_scalar($post[$k]) ? trim((string) $post[$k]) : ''; };
        $no = static function (string $e): array { return ['rule' => null, 'error' => $e]; };
        $dep = $text('department');
        if ($dep === '' || !ctype_digit($dep) || ((int) $dep !== 0 && !in_array((int) $dep, array_map('intval', $departments), true))) return $no('department');
        $all = $kind === 'limit' && $text('period') !== 'dates';
        $rule = ['id' => 0, 'kind' => $kind, 'name' => $kind === 'closed' ? mb_substr($text('name'), 0, 190) : '', 'department' => (int) $dep, 'amount' => 0, 'unit' => 'people',
            'start' => $all ? '' : $text('start_on'), 'end' => $all ? '' : $text('end_on'), 'yearly' => !$all && !empty($post['yearly']),
            'types' => self::ids(is_array($post['types'] ?? null) ? $post['types'] : []), 'action' => 'stop', 'rev' => 0];
        if (array_diff($rule['types'], array_map('intval', $types))) return $no('types');
        if (!$all && ($rule['start'] === '' || $rule['end'] === '')) return $no('dates');   // without dates a row means all year
        if ($kind === 'limit') {
            if ($text('types_which') !== 'some') $rule['types'] = [];
            elseif (!$rule['types']) return $no('types');
            $amount = $text('amount');
            $rule['amount'] = ctype_digit($amount) && strlen($amount) < 6 ? (int) $amount : 0;
            $rule['unit'] = $text('unit');
            $rule['action'] = $text('over');
        }
        $error = self::problem($rule);
        return $error === '' ? ['rule' => $rule, 'error' => ''] : $no($error);
    }

    /** What is wrong with a rule ('' = nothing). @param array<string,mixed> $r */
    private static function problem(array $r): string
    {
        if (!in_array($r['kind'], self::KINDS, true) || $r['department'] < 0) return 'department';
        if ($r['kind'] === 'limit') {
            $most = $r['unit'] === 'percent' ? 100 : self::MAX_PEOPLE;
            if (!in_array($r['unit'], self::UNITS, true) || !in_array($r['action'], self::ACTIONS, true) || $r['amount'] < 1 || $r['amount'] > $most) return 'amount';
        } elseif (trim($r['name']) === '') return 'name';
        if ($r['start'] === '' && $r['end'] === '' && $r['kind'] === 'limit') return $r['yearly'] ? 'dates' : '';
        if (!self::day($r['start']) || !self::day($r['end']) || $r['end'] < $r['start']) return 'dates';
        if ($r['yearly'] && $r['end'] >= self::nextYear($r['start'])) return 'long';
        return '';
    }

    /** @param array<mixed> $list @return list<int> */
    private static function ids(array $list): array
    {
        $out = [];
        foreach ($list as $v) if (is_scalar($v) && (int) $v > 0) $out[(int) $v] = (int) $v;
        sort($out);
        return $out;
    }

    public static function day(string $d): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function nextYear(string $day): string
    {
        return sprintf('%04d', (int) substr($day, 0, 4) + 1) . substr($day, 4);
    }

    /** A day moved by so many days. */
    public static function shift(string $day, int $by): string
    {
        return gmdate('Y-m-d', (int) strtotime($day . ' 00:00:00 UTC') + $by * 86400);
    }

    /** Whether the rule is about this day: all year, between two dates, or between the same two dates of every year (also over the new year). */
    public static function covers(array $rule, string $day): bool
    {
        if ($rule['start'] === '') return true;
        if (!$rule['yearly']) return $day >= $rule['start'] && $day <= $rule['end'];
        $from = substr($rule['start'], 5);
        $to = substr($rule['end'], 5);
        $d = substr($day, 5);
        return $from <= $to ? $d >= $from && $d <= $to : $d >= $from || $d <= $to;
    }

    /** The rule's dates around a day it covers (a yearly rule: this year's, or the ones over the new year). @return array{0:string,1:string} ['',''] = all year */
    public static function occurrence(array $rule, string $day): array
    {
        if ($rule['start'] === '' || !$rule['yearly']) return [$rule['start'], $rule['end']];
        $year = (int) substr($day, 0, 4);
        $from = substr($rule['start'], 5);
        $to = substr($rule['end'], 5);
        $over = $from > $to;
        $back = $over && substr($day, 5) <= $to ? 1 : 0;
        $at = static function (int $y, string $md): string { return self::day(sprintf('%04d-%s', $y, $md)) ? sprintf('%04d-%s', $y, $md) : sprintf('%04d-02-28', $y); };
        return [$at($year - $back, $from), $at($year - $back + ($over ? 1 : 0), $to)];
    }

    /** Whether the rule is about a person of this department (0 = none: only the whole-company rules). */
    public static function touches(array $rule, int $departmentId): bool
    {
        return $rule['department'] === 0 || $rule['department'] === $departmentId;
    }

    /** Whether the rule can stop a leave of this type. Unplanned leave is never stopped. */
    public static function stops(array $rule, int $typeId, bool $unplanned): bool
    {
        if ($unplanned) return false;
        if ($rule['kind'] === 'closed') return !in_array($typeId, $rule['types'], true);
        return $rule['action'] === 'stop' && self::counts($rule, $typeId);
    }

    /** Whether a leave of this type takes a place in this limit: every type, unless the limit names its types. */
    public static function counts(array $rule, int $typeId): bool
    {
        return $rule['kind'] === 'limit' && (!$rule['types'] || in_array($typeId, $rule['types'], true));
    }

    /** How many may be away: a share is rounded down, and is never less than one person. */
    public static function places(array $rule, int $headcount): int
    {
        return $rule['unit'] === 'percent' ? max(1, intdiv(max(0, $headcount) * $rule['amount'], 100)) : $rule['amount'];
    }

    /**
     * The days of a leave that take a place: working days that are not company holidays, from $from on ('' = all).
     * @param int[] $weekdays 0 = Sunday … 6 = Saturday @param string[] $holidays @return list<string>
     */
    public static function days(string $start, string $end, array $weekdays, array $holidays, string $from = ''): array
    {
        if ($from !== '' && $from > $start) $start = $from;
        return $end < $start ? [] : array_values(WorkingDays::dates($start, $end, $weekdays, $holidays));
    }

    /**
     * Who is away on each day, by one limit: one person once a day, whatever leaves they have.
     * @param array<string,mixed> $rule @param list<array<string,mixed>> $leaves @param list<string> $days ascending
     * @return array<string,array<int,true>> day => employee => true
     */
    public static function away(array $rule, array $leaves, array $days, int $except): array
    {
        $out = array_fill_keys($days, []);
        if (!$days) return $out;
        $first = $days[0];
        $last = $days[count($days) - 1];
        foreach ($leaves as $l) {
            if ($l['employee'] === $except || !self::touches($rule, $l['department']) || !self::counts($rule, $l['type'])) continue;
            $to = min($last, $l['end']);
            for ($d = max($first, $l['start']); $d <= $to; $d = self::shift($d, 1)) if (isset($out[$d])) $out[$d][$l['employee']] = true;
        }
        return $out;
    }

    /**
     * Each day of a leave against the rules.
     * @param array{employee:int,department:int,type:int,unplanned:bool} $me
     * @param list<string> $days ascending @param list<array<string,mixed>> $rules fromRow()
     * @param list<array<string,mixed>> $leaves of everybody: employee, department, type, start, end
     * @param array<int,int> $heads department => active people, 0 => the whole company
     * @return array<string,array{state:string,closed:int,over:list<array{rule:int,stop:bool,count:int,places:int}>,by:array<int,array{count:int,places:int}>}>
     *         state: free | full | closed (full and closed stop this leave); closed: the rule; count: the others and this person
     */
    public static function judge(array $me, array $days, array $rules, array $leaves, array $heads): array
    {
        $out = [];
        foreach ($days as $d) $out[$d] = ['state' => 'free', 'closed' => 0, 'over' => [], 'by' => []];
        foreach ($rules as $rule) {
            if (!self::touches($rule, $me['department'])) continue;
            $stops = self::stops($rule, $me['type'], $me['unplanned']);
            if ($rule['kind'] === 'closed') {
                if ($stops) foreach ($days as $d) if (!$out[$d]['closed'] && self::covers($rule, $d)) { $out[$d]['closed'] = $rule['id']; $out[$d]['state'] = 'closed'; }
                continue;
            }
            if (!self::counts($rule, $me['type'])) continue;
            $on = array_values(array_filter($days, static function ($d) use ($rule) { return self::covers($rule, $d); }));
            if (!$on) continue;
            $places = self::places($rule, (int) ($heads[$rule['department']] ?? 0));
            foreach (self::away($rule, $leaves, $on, $me['employee']) as $d => $who) {
                $count = count($who) + 1;
                $out[$d]['by'][$rule['id']] = ['count' => $count, 'places' => $places];
                if ($count <= $places) continue;
                $out[$d]['over'][] = ['rule' => $rule['id'], 'stop' => $stops, 'count' => $count, 'places' => $places];
                if ($stops && $out[$d]['state'] === 'free') $out[$d]['state'] = 'full';
            }
        }
        return $out;
    }

    /** The first day that stops the leave, or null. @return array{code:string,day:string,rule:int}|null rule: the closed days that stop it, 0 = a limit */
    public static function refusal(array $judged): ?array
    {
        foreach ($judged as $day => $j) if ($j['state'] !== 'free') return ['code' => $j['state'], 'day' => (string) $day, 'rule' => $j['closed']];
        return null;
    }

    /** What HR is asked about before recording a leave: closed days and every limit gone over (the ones that only warn too). '' = nothing. */
    public static function fingerprint(array $judged): string
    {
        $all = [];
        foreach ($judged as $day => $j) if ($j['closed'] || $j['over']) $all[$day] = [$j['closed'], $j['over']];
        return $all ? md5((string) json_encode($all)) : '';
    }

    /**
     * The nearest period with the same number of leave days and nothing in the way: first one as short on the calendar as the asked one, then the nearest
     * start, then the later one. Always inside one year (a leave never crosses the new year).
     * @param list<string> $count days a leave counts, ascending, over the whole window @param array<string,true> $taken full or closed days
     * @param list<array{0:string,1:string}> $own the person's own leaves
     * @return array{start:string,end:string}|null
     */
    public static function nearest(string $start, string $end, int $need, string $earliest, array $count, array $taken, array $own): ?array
    {
        if ($need < 1 || $need > self::SUGGEST_MAX) return null;
        $low = max($earliest, self::shift($start, -self::LOOK_BACK));
        $high = self::shift($start, self::LOOK_AHEAD);
        $stamp = static function (string $d): int { return intdiv((int) strtotime($d . ' 00:00:00 UTC'), 86400); };
        $span = $stamp($end) - $stamp($start);
        $best = null;
        for ($i = 0, $n = count($count) - $need; $i <= $n; $i++) {
            $a = $count[$i];
            $b = $count[$i + $need - 1];
            if ($a < $low || $a > $high || substr($a, 0, 4) !== substr($b, 0, 4)) continue;
            for ($k = $i; $k < $i + $need; $k++) if (isset($taken[$count[$k]])) continue 2;
            foreach ($own as [$os, $oe]) if ($os <= $b && $oe >= $a) continue 2;
            $rank = [$stamp($b) - $stamp($a) > $span ? 1 : 0, abs($stamp($a) - $stamp($start)), -$stamp($a)];
            if ($best === null || $rank < $best[0]) $best = [$rank, $a, $b];
        }
        return $best === null ? null : ['start' => $best[1], 'end' => $best[2]];
    }
}
