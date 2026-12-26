<?php
namespace WorkforceOne\Achievements;

if (!defined('ABSPATH')) exit;

/**
 * What one day does to the streak of on-time days (docs/tasks/achievements-season.md). The corrected rules start on 1 January 2027 (owner,
 * 2026-12-24); a day before it keeps the rule it was worked under. Pure: no WordPress calls, no clock.
 *
 * From then on: a company holiday, a leave, a business trip or training, and a day with nothing planned are passed over; a late Sign In,
 * a missing Sign In or Sign Out and a day marked Absent end the streak.
 */
final class StreakRules
{
    public const SINCE = '2027-01-01';
    public const COUNT = 'count';
    public const SKIP = 'skip';
    public const BREAK = 'break';

    /**
     * @param array{status:?string,rule:?string,needs_in:bool,holiday:bool,in:?string,out:?string,late_event:bool} $d the day: its planned type
     *        (null = nothing planned), that type's attendance rule (null = no such type), its first Sign In and Sign Out, and whether the
     *        Sign In was typed as late by an administrator
     * @param callable():bool $late whether the Sign In is late for that day's shift (asked only when it decides)
     * @param callable():bool $open whether the day's shift is still running (asked only when a Sign In or Sign Out is missing)
     * @param bool $corrected the corrected rules for a day before them too (a year's longest streak, compared with the next year's)
     */
    public static function day(string $date, array $d, callable $late, callable $open, bool $corrected = false): string
    {
        return $date < self::SINCE && !$corrected ? self::before($d, $open) : self::now($d, $late, $open);
    }

    private static function now(array $d, callable $late, callable $open): string
    {
        $status = trim((string) $d['status']);
        if ($d['holiday'] || $status === '' || $status === 'Not Set') return self::SKIP;
        if ($status === 'Absent') return self::BREAK;
        if ($d['rule'] !== 'attendance' || !$d['needs_in']) return self::SKIP;   // leave, trip, training, no Sign In asked, or a type that is gone
        if (!$d['in']) return $open() ? self::SKIP : self::BREAK;
        if ($d['late_event'] || $late()) return self::BREAK;
        if (!$d['out']) return $open() ? self::SKIP : self::BREAK;
        return self::COUNT;
    }

    /** The rule until 31 December 2026: a holiday and a leave ended the streak, a late Sign In did not. Today before Sign Out is passed over. */
    private static function before(array $d, callable $open): string
    {
        if ($d['status'] === null) return self::SKIP;
        if ($d['holiday'] || in_array($d['status'], ['Vacation', 'Leave'], true)) return self::BREAK;
        if (!in_array($d['status'], ['Office', 'WFH', 'Business Trip'], true)) return self::SKIP;
        if ($d['late_event']) return self::BREAK;
        if ($d['in'] && $d['out']) return self::COUNT;
        return $open() ? self::SKIP : self::BREAK;
    }

    /**
     * From a day back to another, both included, over the company's working days.
     * @param int[] $workingDays 0 (Sunday) to 6
     * @param callable(string):string $state the day's COUNT, SKIP or BREAK
     * @return array{count:int,ended:bool} the days counted, and whether a day ended the streak
     */
    public static function walkBack(string $through, string $from, array $workingDays, callable $state): array
    {
        $count = 0;
        for ($t = (int) strtotime($through . ' 12:00:00 UTC'), $end = (int) strtotime($from . ' 12:00:00 UTC'); $t >= $end; $t -= 86400) {
            if (!in_array((int) gmdate('w', $t), $workingDays, true)) continue;
            $s = $state(gmdate('Y-m-d', $t));
            if ($s === self::BREAK) return ['count' => $count, 'ended' => true];
            if ($s === self::COUNT) $count++;
        }
        return ['count' => $count, 'ended' => false];
    }

    /**
     * The longest streak between two days, both included.
     * @param int[] $workingDays 0 (Sunday) to 6
     * @param callable(string):string $state the day's COUNT, SKIP or BREAK
     */
    public static function longest(string $from, string $to, array $workingDays, callable $state): int
    {
        $best = $run = 0;
        for ($t = (int) strtotime($from . ' 12:00:00 UTC'), $end = (int) strtotime($to . ' 12:00:00 UTC'); $t <= $end; $t += 86400) {
            if (!in_array((int) gmdate('w', $t), $workingDays, true)) continue;
            $s = $state(gmdate('Y-m-d', $t));
            if ($s === self::BREAK) $run = 0;
            elseif ($s === self::COUNT) $best = max($best, ++$run);
        }
        return $best;
    }

    /**
     * The last counted day of the streak a day is part of, up to another day (3.31.216): a day corrected afterwards may complete a streak that
     * has ended since. '' when the day itself ends the streak, or nothing is counted from it on.
     * @param int[] $workingDays 0 (Sunday) to 6
     * @param callable(string):string $state the day's COUNT, SKIP or BREAK
     */
    public static function lastCounted(string $day, string $to, array $workingDays, callable $state): string
    {
        $last = '';
        for ($t = (int) strtotime($day . ' 12:00:00 UTC'), $end = (int) strtotime($to . ' 12:00:00 UTC'); $t <= $end; $t += 86400) {
            if (!in_array((int) gmdate('w', $t), $workingDays, true)) continue;
            $s = $state(gmdate('Y-m-d', $t));
            if ($s === self::BREAK) break;
            if ($s === self::COUNT) $last = gmdate('Y-m-d', $t);
        }
        return $last;
    }

    /** The first day a streak through this day may reach: 1 January in a season, else about a year back. */
    public static function floor(string $through, int $seasonFrom): string
    {
        if (Season::active($through, $seasonFrom)) return Season::year($through) . '-01-01';
        return gmdate('Y-m-d', (int) strtotime($through . ' 12:00:00 UTC') - 369 * 86400);
    }
}
