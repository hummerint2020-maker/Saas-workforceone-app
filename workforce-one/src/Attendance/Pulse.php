<?php
namespace WorkforceOne\Attendance;

if (!defined('ABSPATH')) exit;

/**
 * Attendance Insights, the "Pulse" look of the employee app (3.31.195, docs/tasks/attendance-insights-pulse.md): the ring
 * for the day, the arrival chart (30-minute bars) and the week's heat map. Pure: no WordPress calls.
 */
final class Pulse
{
    /** The ring's parts, in drawing order. 'Other' = expected to sign in, but in none of the others (a business trip that needs one). */
    public const RING = ['Present', 'Late', 'Pending', 'Absent', 'Other'];
    public const STEP = 30;
    public const MAX_BARS = 12;   // 6 hours; earlier sign-ins fold into one 'before' bar

    /**
     * The ring: everyone expected to sign in (owner, decision 3), by what they did.
     * @param array<int,array{actual:string,expected:bool}> $days by employee id
     * @return array{total:int,signed_in:int,parts:array<string,list<int>>}
     */
    public static function ring(array $days): array
    {
        $parts = array_fill_keys(self::RING, []);
        foreach ($days as $id => $d) {
            if (empty($d['expected'])) continue;
            $a = (string) $d['actual'];
            $parts[in_array($a, ['Present', 'Late', 'Pending', 'Absent'], true) ? $a : 'Other'][] = (int) $id;
        }
        $total = 0;
        foreach ($parts as $ids) $total += count($ids);
        return ['total' => $total, 'signed_in' => count($parts['Present']) + count($parts['Late']), 'parts' => $parts];
    }

    /**
     * Minutes from $workDate 00:00 to $eventAt (both site-local, no zone): negative for the day before, 1440 or more for
     * the day after (overnight shifts). Null when either cannot be read.
     */
    public static function minuteOf(string $eventAt, string $workDate): ?int
    {
        $utc = new \DateTimeZone('UTC');
        $at = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', substr($eventAt, 0, 19), $utc);
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $workDate, $utc);
        if (!$at || !$day) return null;
        return (int) floor(($at->getTimestamp() - $day->getTimestamp()) / 60);
    }

    /** The start of the bar a minute falls in (floor, also below zero). */
    public static function bucketStart(int $minute, int $step = self::STEP): int
    {
        return (int) (floor($minute / $step) * $step);
    }

    /** 'H:i' of a minute from 00:00, and the day it falls on (0 = the work day, 1 = the day after, -1 = the day before). */
    public static function label(int $minute): array
    {
        $day = (int) floor($minute / 1440);
        $m = $minute - $day * 1440;
        return ['time' => sprintf('%02d:%02d', intdiv($m, 60), $m % 60), 'day' => $day];
    }

    /**
     * The arrival chart: one bar per $step minutes from the first sign-in's bar to the last's, empty bars kept so the
     * time axis is even. Past $max bars, the busiest window is kept and what lies outside folds into one 'before' and one
     * 'after' bar (a morning crowd and a night shift both stay readable).
     * @param list<array{id:int,minute:int,late:bool}> $rows
     * @return list<array{from:int,to:int,label:string,day:int,edge:?string,on_time:list<int>,late:list<int>}>
     */
    public static function arrivals(array $rows, int $step = self::STEP, int $max = self::MAX_BARS): array
    {
        if (!$rows || $step <= 0) return [];
        $first = PHP_INT_MAX;
        $last = PHP_INT_MIN;
        foreach ($rows as $r) {
            $b = self::bucketStart((int) $r['minute'], $step);
            $first = min($first, $b);
            $last = max($last, $b);
        }
        $span = intdiv($last - $first, $step) + 1;
        $lo = $first;
        $hi = $last;
        if ($span > $max) {
            // Keep the $max - 2 bars with the most sign-ins (the earliest such window); fold the rest into a 'before' and an 'after' bar.
            $count = [];
            foreach ($rows as $r) {
                $b = self::bucketStart((int) $r['minute'], $step);
                $count[$b] = ($count[$b] ?? 0) + 1;
            }
            $keep = max(1, $max - 2);
            $best = -1;
            for ($s = $first; $s + ($keep - 1) * $step <= $last; $s += $step) {
                $sum = 0;
                for ($k = 0; $k < $keep; $k++) $sum += $count[$s + $k * $step] ?? 0;
                if ($sum > $best) { $best = $sum; $lo = $s; }
            }
            $hi = $lo + ($keep - 1) * $step;
        }
        $bars = [];
        if ($lo > $first) {
            $l = self::label($lo);
            $bars[$first] = ['from' => $first, 'to' => $lo, 'label' => $l['time'], 'day' => $l['day'], 'edge' => 'before', 'on_time' => [], 'late' => []];
        }
        for ($b = $lo; $b <= $hi; $b += $step) {
            $l = self::label($b);
            $bars[$b] = ['from' => $b, 'to' => $b + $step, 'label' => $l['time'], 'day' => $l['day'], 'edge' => null, 'on_time' => [], 'late' => []];
        }
        if ($hi < $last) {
            $l = self::label($hi + $step);
            $bars[$last + $step] = ['from' => $hi + $step, 'to' => $last + $step, 'label' => $l['time'], 'day' => $l['day'], 'edge' => 'after', 'on_time' => [], 'late' => []];
        }
        usort($rows, static function ($a, $b) { return $a['minute'] <=> $b['minute']; });
        foreach ($rows as $r) {
            $b = self::bucketStart((int) $r['minute'], $step);
            $key = $b < $lo ? $first : ($b > $hi ? $last + $step : $b);
            $bars[$key][!empty($r['late']) ? 'late' : 'on_time'][] = (int) $r['id'];
        }
        return array_values($bars);
    }

    /**
     * The week as a heat map: planned people per category and day. Rows that are 0 all week are left out (listed in
     * 'zero'); each cell gets a level 0-4 (0 = nobody, 4 = the week's largest cell).
     * @param array<string,array<string,int>> $counts [date][category] for Insights::PLAN_ROWS
     * @return array{rows:list<string>,zero:list<string>,max:int,level:array<string,array<string,int>>,day_total:array<string,int>,row_total:array<string,int>}
     */
    public static function heat(array $counts): array
    {
        $max = 0;
        $rowTotal = array_fill_keys(Insights::PLAN_ROWS, 0);
        $dayTotal = [];
        foreach ($counts as $date => $byCat) {
            $dayTotal[$date] = 0;
            foreach (Insights::PLAN_ROWS as $cat) {
                $v = (int) ($byCat[$cat] ?? 0);
                $max = max($max, $v);
                $rowTotal[$cat] += $v;
                $dayTotal[$date] += $v;
            }
        }
        $rows = [];
        $zero = [];
        foreach (Insights::PLAN_ROWS as $cat) {
            if ($rowTotal[$cat] > 0) $rows[] = $cat;
            else $zero[] = $cat;
        }
        $level = [];
        foreach ($counts as $date => $byCat) {
            foreach ($rows as $cat) {
                $v = (int) ($byCat[$cat] ?? 0);
                $level[$date][$cat] = $v <= 0 || $max <= 0 ? 0 : max(1, min(4, (int) ceil($v / $max * 4)));
            }
        }
        return ['rows' => $rows, 'zero' => $zero, 'max' => $max, 'level' => $level, 'day_total' => $dayTotal, 'row_total' => array_intersect_key($rowTotal, array_flip($rows))];
    }

    /**
     * Weekdays that are not working days (0 = Sunday ... 6 = Saturday).
     * @param array<int|string> $workingDays
     * @return list<int>
     */
    public static function daysOff(array $workingDays): array
    {
        $on = array_map('intval', $workingDays);
        return array_values(array_diff(range(0, 6), $on));
    }

    /**
     * Statuses with people stay; those at 0 go to one "none" line.
     * @param array<string,int> $counts
     * @return array{shown:array<string,int>,zero:list<string>}
     */
    public static function foldZeros(array $counts): array
    {
        $shown = [];
        $zero = [];
        foreach ($counts as $k => $v) {
            if ((int) $v > 0) $shown[$k] = (int) $v;
            else $zero[] = (string) $k;
        }
        return ['shown' => $shown, 'zero' => $zero];
    }
}
