<?php
namespace WorkforceOne\Achievements;

if (!defined('ABSPATH')) exit;

/**
 * The full month badge (3.31.219, docs/tasks/achievements-season.md): a calendar month with no late day and no missing one, by the rules of
 * StreakRules, and at least MIN days worked. Given in the first LAST_DAY days of the month after, which are also the time to correct it.
 * A month is 'Y-m', a day 'Y-m-d', site time. Pure: no WordPress calls, no clock.
 */
final class MonthRules
{
    public const SLUG = 'month-full';
    public const MIN = 10;
    public const SINCE = '2027-01';
    public const LAST_DAY = 10;
    /** The hour of the day from which the badges are given: the notices do not come at night. */
    public const HOUR = 9;
    public const GIVE = 'give';
    public const WAIT = 'wait';
    public const NO = 'no';

    /** The first month when it is turned on: the one that has just ended while it can still be given, else this one; never before SINCE. */
    public static function firstFor(string $today): string
    {
        return max(self::SINCE, (int) substr($today, 8, 2) <= self::LAST_DAY ? self::before($today) : substr($today, 0, 7));
    }

    /**
     * The month to look at on this day, null when it is before the first one.
     * @return array{month:string,first:string,last:string,open:bool}|null open = its days can still be corrected
     */
    public static function due(string $today, string $from): ?array
    {
        $month = self::before($today);
        if ($from === '' || $month < max($from, self::SINCE)) return null;
        return ['month' => $month, 'first' => $month . '-01', 'last' => self::lastDay($month), 'open' => (int) substr($today, 8, 2) <= self::LAST_DAY];
    }

    /**
     * Where the day's pass over the people starts: after this person, or null when there is nothing left to do.
     * @param array{month?:string,day?:string,after?:int,done?:bool} $state the last pass
     */
    public static function start(string $today, string $month, array $state): ?int
    {
        $same = ($state['month'] ?? '') === $month;
        $day = (string) ($state['day'] ?? '');
        if ($same && !empty($state['done'])) {
            // The last day to correct is looked at every hour: a leave approved in the afternoon counts too. After it, only what a site whose jobs
            // stood still has missed.
            $last = substr($today, 0, 8) . sprintf('%02d', self::LAST_DAY);
            if ($today !== $last && ($day === $today || $day >= $last)) return null;
        }
        return $same && $day === $today && empty($state['done']) ? (int) ($state['after'] ?? 0) : 0;
    }

    /**
     * One person's month.
     * @param int[] $workingDays 0 (Sunday) to 6
     * @param callable(string):string $state the day's StreakRules COUNT, SKIP or BREAK
     * @param callable():bool $lastOpen whether the shift of the last day is still running (asked only when that day would lose the month)
     * @return array{result:string,worked:int}
     */
    public static function judge(string $first, string $last, array $workingDays, callable $state, callable $lastOpen): array
    {
        $worked = 0;
        for ($t = (int) strtotime($first . ' 12:00:00 UTC'), $end = (int) strtotime($last . ' 12:00:00 UTC'); $t <= $end; $t += 86400) {
            if (!in_array((int) gmdate('w', $t), $workingDays, true)) continue;
            $s = $state(gmdate('Y-m-d', $t));
            if ($s === StreakRules::BREAK) return ['result' => $t === $end && $lastOpen() ? self::WAIT : self::NO, 'worked' => $worked];
            if ($s === StreakRules::COUNT) $worked++;
        }
        return ['result' => $worked >= self::MIN ? self::GIVE : self::NO, 'worked' => $worked];
    }

    /** @param object $award with ->slug */
    public static function is(object $award): bool
    {
        return ($award->slug ?? '') === self::SLUG;
    }

    /**
     * The full months among someone's badges, by year.
     * @param object[] $awards with ->slug and ->period
     * @return array<int,int[]> year (the newest first) => its months, 1 to 12, in order
     */
    public static function byYear(array $awards): array
    {
        $out = [];
        foreach ($awards as $a) if (self::is($a) && preg_match('/^(\d{4})-(\d\d)$/', (string) ($a->period ?? ''), $m)) $out[(int) $m[1]][] = (int) $m[2];
        foreach ($out as &$months) sort($months);
        unset($months);
        krsort($out);
        return $out;
    }

    /** The other badges: the full months have a card of their own. @param object[] $awards @return object[] */
    public static function others(array $awards): array
    {
        return array_values(array_filter($awards, static function ($a) { return !self::is($a); }));
    }

    /** One of each picture for a row of pictures: the full month once, however many there are. @param object[] $awards @return object[] */
    public static function once(array $awards): array
    {
        $seen = false;
        return array_values(array_filter($awards, static function ($a) use (&$seen) {
            if (!self::is($a)) return true;
            $first = !$seen;
            $seen = true;
            return $first;
        }));
    }

    /** The month before a day's. */
    private static function before(string $day): string
    {
        return gmdate('Y-m', (int) strtotime(substr($day, 0, 7) . '-01 12:00:00 UTC') - 86400);
    }

    private static function lastDay(string $month): string
    {
        return gmdate('Y-m-t', (int) strtotime($month . '-01 12:00:00 UTC'));
    }
}
