<?php
namespace WorkforceOne\Schedule;

if (!defined('ABSPATH')) exit;

/**
 * Ramadan working hours (3.31.186, docs/tasks/ramadan-hours.md; owner 2026-12-12): which days are Ramadan days, who is excepted, a
 * shift's Ramadan times on a day, and how the switch, the dates, the exceptions and the times change. Every change counts from today
 * (or tomorrow), never a past day, so reports of past days and closed payroll months never move. Pure: no WordPress calls.
 *
 * State (options ews_ramadan and ews_ramadan_times):
 *  years  Hijri year => {calc_first, calc_last, calendar (frozen when stored), first, last (after the administrator's moves),
 *         on: list of [from, to|null] (the days it counts; written by the switch)}
 *  except employee id => list of [from, to|null]
 *  times  shift id (0 = the company working hours) => list of {from, start, end} (start '' = no Ramadan times from that day)
 */
final class RamadanRules
{
    /** @param array<int|string,array<string,mixed>> $years */
    public static function isRamadanDay(array $years, string $d): bool
    {
        foreach ($years as $y) {
            if (!is_array($y) || ($y['first'] ?? '') === '' || $d < (string) $y['first'] || $d > (string) ($y['last'] ?? '')) continue;
            if (self::covers((array) ($y['on'] ?? []), $d)) return true;
        }
        return false;
    }

    /** @param array<int|string,list<array{0:string,1:?string}>> $except */
    public static function excepted(array $except, int $eid, string $d): bool
    {
        return isset($except[$eid]) && self::covers((array) $except[$eid], $d);
    }

    /**
     * A shift's Ramadan times on a day: the version in force then, or null (none set, or set to none).
     * @param list<array{from:string,start:string,end:string}> $versions @return array{start:string,end:string}|null
     */
    public static function timesOn(array $versions, string $d): ?array
    {
        $found = null;
        foreach ($versions as $v) if (is_array($v) && (string) ($v['from'] ?? '') <= $d) $found = $v;
        return $found && ($found['start'] ?? '') !== '' && ($found['end'] ?? '') !== '' ? ['start' => (string) $found['start'], 'end' => (string) $found['end']] : null;
    }

    /**
     * The day's hours: the shift (or the company hours, id 0) with its Ramadan times on a Ramadan day for someone not excepted, its
     * normal times kept as base_*; unchanged otherwise.
     * @param array<string,mixed> $shift id, start, end, overnight
     * @param array{years?:array<mixed>,except?:array<mixed>,times?:array<mixed>} $state
     * @return array<string,mixed>
     */
    public static function apply(array $shift, int $eid, string $d, array $state): array
    {
        if (empty($state['years']) || !self::isRamadanDay((array) $state['years'], $d) || self::excepted((array) ($state['except'] ?? []), $eid, $d)) return $shift;
        $t = self::timesOn((array) (($state['times'] ?? [])[(int) ($shift['id'] ?? 0)] ?? []), $d);
        if (!$t) return $shift;
        return array_merge($shift, ['start' => $t['start'], 'end' => $t['end'], 'overnight' => $t['end'] < $t['start'] ? 1 : 0, 'ramadan' => 1,
            'base_start' => (string) ($shift['start'] ?? ''), 'base_end' => (string) ($shift['end'] ?? ''), 'base_overnight' => (int) ($shift['overnight'] ?? 0)]);
    }

    /** "HH:MM" both, different; or both empty (no Ramadan times). */
    public static function validTimes(string $start, string $end): bool
    {
        if ($start === '' && $end === '') return true;
        $hm = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';
        return (bool) preg_match($hm, $start) && (bool) preg_match($hm, $end) && $start !== $end;
    }

    /**
     * Switched on: the year is kept as computed when not stored yet, and it counts from its first day when that is still ahead,
     * else from tomorrow (today stays as it started: owner Q8).
     * @param array<string,mixed> $state @param array{first:string,last:string,calendar:string} $calc @return array<string,mixed>
     */
    public static function switchOn(array $state, int $hy, array $calc, string $today): array
    {
        $years = (array) ($state['years'] ?? []);
        $y = $years[$hy] ?? ['calc_first' => $calc['first'], 'calc_last' => $calc['last'], 'calendar' => $calc['calendar'], 'first' => $calc['first'], 'last' => $calc['last'], 'on' => []];
        $from = $today < (string) $y['first'] ? (string) $y['first'] : self::day($today, 1);
        $on = (array) ($y['on'] ?? []);
        $open = false;
        foreach ($on as $r) if (($r[1] ?? null) === null && (string) $r[0] <= $from) $open = true;
        if (!$open) $on[] = [$from, null];
        $y['on'] = array_values($on);
        $years[$hy] = $y;
        $state['years'] = $years;
        return $state;
    }

    /**
     * Switched off: a range in force stops today (today stays as it started); ranges that would start later are removed. Past days
     * keep how they were counted.
     * @param array<string,mixed> $state @return array<string,mixed>
     */
    public static function switchOff(array $state, string $today): array
    {
        $years = (array) ($state['years'] ?? []);
        foreach ($years as $hy => $y) {
            $on = [];
            foreach ((array) ($y['on'] ?? []) as $r) {
                if ((string) $r[0] > $today) continue;
                if ($r[1] === null || (string) $r[1] > $today) $r[1] = $today;
                $on[] = $r;
            }
            $years[$hy]['on'] = $on;
        }
        $state['years'] = $years;
        return $state;
    }

    /**
     * Moving the first or last day (a sighting a day apart): within a day of the calculation, 29 or 30 days, and only days after today
     * may change (so a past day, or today, never changes how it counts). '' = allowed, else the reason.
     * @param array<string,mixed> $y the year
     */
    public static function moveCheck(array $y, string $first, string $last, string $today): string
    {
        $date = '/^\d{4}-\d{2}-\d{2}$/';
        if (!preg_match($date, $first) || abs(self::daysBetween((string) $y['calc_first'], $first)) > 1) return 'ramadan_first';
        if (!preg_match($date, $last) || abs(self::daysBetween((string) $y['calc_last'], $last)) > 1) return 'ramadan_last';
        $len = self::daysBetween($first, $last) + 1;
        if ($len < 29 || $len > 30) return 'ramadan_length';
        foreach (self::changedDays((string) $y['first'], (string) $y['last'], $first, $last) as $d) if ($d <= $today) return 'ramadan_started';
        return '';
    }

    /**
     * A checked move applied (review 3.31.186): the first and last day, and the ranges that counted "from the first day" start from
     * the new first day (moveCheck already made sure no changed day is today or earlier).
     * @param array<string,mixed> $y the year @return array<string,mixed>
     */
    public static function moveYear(array $y, string $first, string $last): array
    {
        $old = (string) ($y['first'] ?? '');
        $on = [];
        foreach ((array) ($y['on'] ?? []) as $r) {
            if ((string) $r[0] === $old) $r[0] = $first;
            $on[] = $r;
        }
        $y['first'] = $first;
        $y['last'] = $last;
        $y['on'] = $on;
        return $y;
    }

    /**
     * Whether the company's Ramadan days start or stop between yesterday and today (only then can the night between them be
     * yesterday's shift with other times; pure, from the state already loaded).
     * @param array<int|string,array<string,mixed>> $years
     */
    public static function boundary(array $years, string $today): bool
    {
        return $years && self::isRamadanDay($years, self::day($today, -1)) !== self::isRamadanDay($years, $today);
    }

    /**
     * The people excepted from today: those added count from today, those removed stop yesterday (a range that started today goes).
     * Exceptions stay until removed (next year too: owner Q6).
     * @param array<int|string,list<array{0:string,1:?string}>> $except @param list<int> $wanted @return array<int,list<array{0:string,1:?string}>>
     */
    public static function exceptionsUpdate(array $except, array $wanted, string $today): array
    {
        $wanted = array_values(array_unique(array_filter(array_map('intval', $wanted))));
        $out = [];
        foreach ($except as $eid => $ranges) $out[(int) $eid] = array_values((array) $ranges);
        foreach ($wanted as $eid) if (!self::excepted($out, $eid, $today)) $out[$eid][] = [$today, null];
        foreach ($out as $eid => $ranges) {
            if (in_array($eid, $wanted, true)) continue;
            $kept = [];
            foreach ($ranges as $r) {
                $covers = (string) $r[0] <= $today && ($r[1] === null || (string) $r[1] >= $today);
                if ($covers && (string) $r[0] === $today) continue;           // added today, removed today: as if never
                if ($covers) $r[1] = self::day($today, -1);
                if ((string) $r[0] > $today) continue;
                $kept[] = $r;
            }
            if ($kept) $out[$eid] = $kept; else unset($out[$eid]);
        }
        ksort($out);
        return $out;
    }

    /**
     * A shift's Ramadan times from today: a change today replaces today's; the same times again change nothing.
     * @param list<array{from:string,start:string,end:string}> $versions @return list<array{from:string,start:string,end:string}>
     */
    public static function timesUpdate(array $versions, string $start, string $end, string $today): array
    {
        $versions = array_values(array_filter($versions, 'is_array'));
        $now = self::timesOn($versions, $today);
        $want = $start !== '' && $end !== '' ? ['start' => $start, 'end' => $end] : null;
        if ($now === $want) return $versions;
        if (!$versions && $want === null) return $versions;
        $last = end($versions);
        if ($last && (string) $last['from'] === $today) array_pop($versions);
        $versions[] = ['from' => $today, 'start' => $want['start'] ?? '', 'end' => $want['end'] ?? ''];
        return $versions;
    }

    /** @param list<array{0:string,1:?string}> $ranges */
    private static function covers(array $ranges, string $d): bool
    {
        foreach ($ranges as $r) if (is_array($r) && (string) ($r[0] ?? '9999') <= $d && (($r[1] ?? null) === null || (string) $r[1] >= $d)) return true;
        return false;
    }

    /** @return list<string> the days in one range and not the other */
    private static function changedDays(string $a1, string $a2, string $b1, string $b2): array
    {
        $out = [];
        $lo = min($a1, $b1);
        $hi = max($a2, $b2);
        for ($d = $lo, $i = 0; $d <= $hi && $i < 400; $d = self::day($d, 1), $i++) {
            if (($d >= $a1 && $d <= $a2) !== ($d >= $b1 && $d <= $b2)) $out[] = $d;
        }
        return $out;
    }

    public static function day(string $d, int $n): string
    {
        return gmdate('Y-m-d', (int) strtotime($d . ' 12:00:00 UTC') + $n * 86400);
    }

    public static function daysBetween(string $a, string $b): int
    {
        return (int) round(((int) strtotime($b . ' 12:00:00 UTC') - (int) strtotime($a . ' 12:00:00 UTC')) / 86400);
    }
}
