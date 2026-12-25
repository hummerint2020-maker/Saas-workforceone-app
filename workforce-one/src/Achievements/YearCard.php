<?php
namespace WorkforceOne\Achievements;

if (!defined('ABSPATH')) exit;

/**
 * The Year in review card (3.31.217, docs/tasks/achievements-season.md): from 1 to 31 January My Profile opens with the year that ended, and
 * the Dashboard points to it once with a button. Pure: no WordPress calls, no clock; days are 'Y-m-d' of the site.
 */
final class YearCard
{
    public const SHOW = 'show';   // print the button
    public const ASK = 'ask';     // not decided yet: work out the figures, then stamp() open or none
    public const NO = 'no';

    public const OPEN = 'open';   // the button showed on that day: until the day ends
    public const NONE = 'none';   // nothing to show that day (no attendance); asked again the next one
    public const DONE = 'done';   // the card was seen

    /** The year the card is about, 0 outside January. */
    public static function endedYear(string $today): int
    {
        return substr($today, 5, 2) === '01' ? (int) substr($today, 0, 4) - 1 : 0;
    }

    /** The days it shows, now or next. @return array{now:bool,year:int,from:string,to:string} */
    public static function next(string $today): array
    {
        $now = self::endedYear($today) > 0;
        $y = (int) substr($today, 0, 4) + ($now ? 0 : 1);
        return ['now' => $now, 'year' => $y - 1, 'from' => $y . '-01-01', 'to' => $y . '-01-31'];
    }

    /** What to do with the button, from what was saved for the person ('' = nothing). */
    public static function button(string $today, int $year, string $saved): string
    {
        [$y, $day, $what] = array_pad(explode('|', $saved), 3, '');
        if ((int) $y !== $year) return self::ASK;
        if ($what === self::OPEN) return $day === $today ? self::SHOW : self::NO;
        if ($what === self::NONE) return $day === $today ? self::NO : self::ASK;
        return $what === self::DONE ? self::NO : self::ASK;
    }

    /** The person has seen this year's card. */
    public static function seen(int $year, string $saved): bool
    {
        return strpos($saved, $year . '|') === 0 && substr($saved, -5) === '|' . self::DONE;
    }

    public static function stamp(string $today, int $year, string $what): string
    {
        return $year . '|' . $today . '|' . $what;
    }

    /** Whether a day with a Sign In counts as present, as in the reports: a working day, no holiday, on a type that asks for attendance. */
    public static function present(string $date, array $workingDays, bool $holiday, ?string $rule, bool $needsIn): bool
    {
        return !$holiday && $rule === 'attendance' && $needsIn && in_array((int) gmdate('w', (int) strtotime($date . ' 12:00:00 UTC')), $workingDays, true);
    }

    /** The first day in the company's records that year when it is after January, else '' (the card is then about a whole year). */
    public static function since(string $firstDay, int $year): string
    {
        return $firstDay > $year . '-01-31' ? $firstDay : '';
    }
}
