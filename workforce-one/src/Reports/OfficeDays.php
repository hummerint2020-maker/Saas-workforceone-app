<?php
namespace WorkforceOne\Reports;

if (!defined('ABSPATH')) exit;

use WorkforceOne\Schedule\WeekLock;
use WorkforceOne\Schedule\WeekPlanner;

/**
 * Who owes office days (3.31.220, docs/tasks/office-days.md): so many days in the office a week; a day missing, or late past the grace, is owed
 * as an extra office day, to be made up within some weeks. Worked out from the chosen period alone, a whole week at a time.
 * Pure: no WordPress calls, no clock.
 */
final class OfficeDays
{
    /** What one day is. */
    public const CAME = 'came';
    public const AWAY = 'away';
    public const OUT = 'out';
    public const NONE = 'none';
    /** Why a day is owed. */
    public const SHORT = 'short';
    public const LATE = 'late';

    public const MAX_WEEKS = 53;
    public const NEED = [1, 5, 2];
    public const WEEKS = [1, 12, 4];

    /**
     * The whole weeks of a period: from the week of its first working day, those whose last working day is inside it and has passed.
     * @param int[] $workingDays weekdays (0 = Sunday), sorted
     * @return list<array{start:string,end:string,days:list<string>}> end = the last working day; at most MAX_WEEKS + 1 (one more says "too long")
     */
    public static function weeks(string $from, string $to, string $today, array $workingDays): array
    {
        $out = [];
        $start = $workingDays ? WeekLock::weekStart($from, $workingDays) : '';
        if ($start === '') return $out;
        if (self::plus($start, self::last($workingDays, $start)) < $from) $start = self::plus($start, 7);   // it begins on days off after that week's work
        while (count($out) <= self::MAX_WEEKS) {
            $days = [];
            for ($i = 0; $i < 7; $i++) {
                $d = self::plus($start, $i);
                if (in_array((int) gmdate('w', self::noon($d)), $workingDays, true)) $days[] = $d;
            }
            $end = $days[count($days) - 1];
            if ($end > $to || $end >= $today) break;
            $out[] = ['start' => $start, 'end' => $end, 'days' => $days];
            $start = self::plus($start, 7);
        }
        return $out;
    }

    /**
     * What a day of the report engine (report_days()) is here. A company holiday and a leave are days away, so are a trip and a training; a day
     * planned in the office with a Sign In is one in the office, also on a holiday.
     * @param array{planned:string,rule:?string,holiday:string,sign_in:string} $row
     * @param string[] $officeTypes
     */
    public static function kind(array $row, array $officeTypes): string
    {
        if ($row['sign_in'] !== '' && in_array($row['planned'], $officeTypes, true)) return self::CAME;
        if ($row['holiday'] !== '' || $row['rule'] === 'leave' || $row['rule'] === 'business_trip' || in_array($row['planned'], ['Leave', 'Vacation'], true)) return self::AWAY;
        return $row['planned'] === '' || $row['planned'] === 'Not Set' ? self::NONE : self::OUT;
    }

    /**
     * One person over the weeks of the period. A day can be both came and off (a company holiday): it counts as a day in the office, and the holiday
     * still lowers the days asked for.
     *
     * In each week: a late day is owed, but the first of its calendar month; then the days missing; then the days beyond those asked for pay the
     * oldest day owed, one of the same week too. What is left over is not kept. A week nobody planned asks for nothing.
     *
     * @param list<array{start:string,end:string,days:list<string>}> $weeks
     * @param array<string,array{kind:string,late:int|null,off?:bool}> $days by date; late = minutes, null = on time; off = a holiday they came on
     * @param array{need:int,weeks:int,free:bool} $rule
     * @param array<string,true> $lateBefore months ('Y-m') with a late office day before the first week
     * @param string $joined the days before it are not theirs ('' = all are)
     * @param string $today for the days left: while the week after the last one is not over, else that last day counts
     * @return array<string,mixed> weeks, debts, free, came, asked, owes, over, made, no_plan, since, left, due, reason
     */
    public static function person(array $weeks, array $days, array $rule, array $lateBefore, string $joined, string $today): array
    {
        $debts = [];
        $free = [];
        $out = [];
        $seen = $lateBefore;
        $came = $asked = $noPlan = $made = 0;
        foreach ($weeks as $w) {
            $n = count($w['days']);
            $away = $in = $none = 0;
            $late = [];
            foreach ($w['days'] as $d) {
                if ($d < $joined) { $away++; continue; }
                $k = $days[$d]['kind'] ?? self::NONE;
                if ($k === self::AWAY) $away++;
                elseif ($k === self::NONE) $none++;
                elseif ($k === self::CAME) {
                    $in++;
                    if (!empty($days[$d]['off'])) $away++;
                    if (($days[$d]['late'] ?? null) !== null) $late[] = $d;
                }
            }
            $empty = $none > 0 && $in === 0 && $none + $away === $n;   // nobody planned it
            $need = $rule['need'] < 1 || $empty ? 0 : min(WeekPlanner::share($rule['need'], $n, $away), $n - $away);
            $before = $w['end'] < $joined;
            if ($need === 0 && !$before) {   // a week with nothing asked gives one more week to what was still in time when it began
                foreach ($debts as $i => $x) if ($x['paid'] === null && $x['due'] >= $w['start']) $debts[$i]['due'] = self::plus($x['due'], 7);
            }
            $owed = 0;
            foreach ($rule['need'] < 1 ? [] : $late as $d) {
                $month = substr($d, 0, 7);
                if ($rule['free'] && !isset($seen[$month])) {
                    $seen[$month] = true;
                    $free[] = ['date' => $d, 'minutes' => (int) $days[$d]['late']];
                    continue;
                }
                $debts[] = ['date' => $d, 'reason' => self::LATE, 'minutes' => (int) $days[$d]['late'], 'week' => $w['start'], 'due' => self::plus($w['end'], 7 * $rule['weeks']), 'paid' => null];
                $owed++;
            }
            $short = max(0, $need - $in);
            for ($i = 0; $i < $short; $i++) $debts[] = ['date' => $w['end'], 'reason' => self::SHORT, 'minutes' => 0, 'week' => $w['start'], 'due' => self::plus($w['end'], 7 * $rule['weeks']), 'paid' => null];
            $paid = 0;
            for ($extra = max(0, $in - $need); $extra > 0; $extra--) {
                $oldest = self::oldest($debts);
                if ($oldest === null) break;
                $debts[$oldest]['paid'] = $w['start'];
                $paid++;
            }
            $out[] = ['start' => $w['start'], 'came' => $in, 'asked' => $need, 'away' => $away, 'short' => $short, 'late' => $owed, 'paid' => $paid, 'no_plan' => $empty, 'before' => $before];
            $came += $in;
            $asked += $need;
            $made += $paid;
            if ($empty) $noPlan++;
        }
        $last = $weeks ? $weeks[count($weeks) - 1]['end'] : '';
        $asOf = self::asOf($last, $today);
        $r = ['weeks' => $out, 'debts' => [], 'free' => $free, 'came' => $came, 'asked' => $asked, 'owes' => 0, 'over' => 0, 'made' => $made, 'no_plan' => $noPlan, 'since' => '', 'left' => null, 'due' => '', 'reason' => ''];
        usort($debts, [self::class, 'byDate']);
        foreach ($debts as $x) {
            $x['over'] = $x['paid'] === null && $x['due'] <= $last;
            $x['left'] = $x['paid'] === null && !$x['over'] ? self::between($asOf, $x['due']) : null;
            $r['debts'][] = $x;
            if ($x['paid'] !== null) continue;
            $r['owes']++;
            $r['over'] += $x['over'] ? 1 : 0;
            if ($r['since'] === '') $r['since'] = $x['date'];
            if (!$x['over'] && ($r['left'] === null || $x['left'] < $r['left'])) [$r['left'], $r['due']] = [$x['left'], $x['due']];
            $r['reason'] = $r['reason'] === '' || $r['reason'] === $x['reason'] ? $x['reason'] : 'both';
        }
        return $r;
    }

    /** @param array<string,mixed>[] $people @return array{people:int,owe:int,over:int,made:int,no_plan:int} people, those who owe, past their time, days made up, with an unplanned week */
    public static function totals(array $people): array
    {
        $t = ['people' => count($people), 'owe' => 0, 'over' => 0, 'made' => 0, 'no_plan' => 0];
        foreach ($people as $r) {
            $t['owe'] += $r['owes'] ? 1 : 0;
            $t['over'] += $r['over'] ? 1 : 0;
            $t['made'] += $r['made'];
            $t['no_plan'] += $r['no_plan'] ? 1 : 0;
        }
        return $t;
    }

    /** The day the time left is counted from: today while the week after the last one is not over, else that last day (a period in the past). */
    public static function asOf(string $last, string $today): string
    {
        return $last !== '' && $today <= self::plus($last, 7) ? max($last, $today) : $last;
    }

    /** Those past their time first, then the least time left, then the most days, then the name. @param array<string,mixed> $a @param array<string,mixed> $b both with 'name' */
    public static function order(array $a, array $b): int
    {
        return [$b['over'] > 0, $a['owes'] ? 0 : 1, $a['left'] ?? 99999, $b['owes'], mb_strtolower((string) $a['name'])] <=> [$a['over'] > 0, $b['owes'] ? 0 : 1, $b['left'] ?? 99999, $a['owes'], mb_strtolower((string) $b['name'])];
    }

    /** A number from the form, inside [least, most], else the usual one. @param array{0:int,1:int,2:int} $of NEED or WEEKS @param mixed $v */
    public static function number($v, array $of): int
    {
        return is_numeric($v) && (int) $v >= $of[0] && (int) $v <= $of[1] ? (int) $v : $of[2];
    }

    /** @param list<array<string,mixed>> $debts @return int|null the oldest unpaid one */
    private static function oldest(array $debts): ?int
    {
        $best = null;
        foreach ($debts as $i => $x) if ($x['paid'] === null && ($best === null || self::byDate($x, $debts[$best]) < 0)) $best = $i;
        return $best;
    }

    /** By day; on the same day a late one before a missing one. @param array<string,mixed> $a @param array<string,mixed> $b */
    private static function byDate(array $a, array $b): int
    {
        return [$a['date'], $a['reason'] === self::LATE ? 0 : 1] <=> [$b['date'], $b['reason'] === self::LATE ? 0 : 1];
    }

    private static function noon(string $d): int
    {
        return (int) strtotime($d . ' 12:00:00 UTC');
    }

    private static function plus(string $d, int $days): string
    {
        return gmdate('Y-m-d', self::noon($d) + $days * 86400);
    }

    /** Days from the start of a week to its last working day. @param int[] $workingDays */
    private static function last(array $workingDays, string $start): int
    {
        for ($i = 6; $i > 0; $i--) if (in_array((int) gmdate('w', self::noon($start) + $i * 86400), $workingDays, true)) return $i;
        return 0;
    }

    private static function between(string $a, string $b): int
    {
        return (int) round((self::noon($b) - self::noon($a)) / 86400);
    }
}
