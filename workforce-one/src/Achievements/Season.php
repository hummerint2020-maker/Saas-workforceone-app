<?php
namespace WorkforceOne\Achievements;

if (!defined('ABSPATH')) exit;

/**
 * The yearly season of the achievements (3.31.216, docs/tasks/achievements-season.md): from its first year on, every badge can be earned
 * once a year. A day here is the attendance day or the day a swap was completed ('Y-m-d', site time). $from is the first season's year,
 * 0 = off. Pure: no WordPress calls, no clock.
 */
final class Season
{
    /** The first season when it is turned on: this year in January (nobody is far into it yet), else the next one. */
    public static function firstFor(string $today): int
    {
        return (int) substr($today, 0, 4) + (substr($today, 5, 2) === '01' ? 0 : 1);
    }

    /**
     * The first year when it is turned on: turned off and on in the same year of a season already running, that one goes on; otherwise it starts
     * like the first time, so no year starts in its middle.
     * @param int $saved the first year it had (0 = never on)
     * @param string $off the day it was turned off ('' = never)
     */
    public static function fromWhenOn(int $saved, string $off, string $today): int
    {
        return $off !== '' && self::year($off) === self::year($today) && self::active($today, $saved) ? $saved : self::firstFor($today);
    }

    public static function active(string $day, int $from): bool
    {
        return $from > 0 && (int) substr($day, 0, 4) >= $from;
    }

    /** The year an award of this day belongs to; kept whether the season is on or not. */
    public static function year(string $day): string
    {
        return substr($day, 0, 4);
    }

    /**
     * The awards that keep a badge from being given again on this day: those of the same year in a season; before the first season those before
     * it; all of them while it is off.
     * @return array{0:string,1:string} [comparison, year] for the award's year, ['', ''] = any
     */
    public static function blocking(string $day, int $from): array
    {
        if (self::active($day, $from)) return ['=', self::year($day)];
        return $from > 0 ? ['<', (string) $from] : ['', ''];
    }

    /**
     * The badges someone has for this day's season, as blocking() counts them.
     * @param object[] $awards with ->achievement_id and ->period
     * @return array<int,true> achievement id => true
     */
    public static function held(array $awards, string $day, int $from): array
    {
        [$cmp, $year] = self::blocking($day, $from);
        $out = [];
        foreach ($awards as $a) {
            $y = substr((string) ($a->period ?? ''), 0, 4);
            if ($cmp === '' || ($cmp === '=' ? $y === $year : $y < $year)) $out[(int) $a->achievement_id] = true;
        }
        return $out;
    }

    /** The last day a streak that holds this day may reach: today, or the 31 December before a season it is not part of. */
    public static function lastDayWith(string $day, string $today, int $from): string
    {
        if (!self::active($today, $from) || self::year($day) === self::year($today)) return $today;
        return (self::active($day, $from) ? self::year($day) : (string) ($from - 1)) . '-12-31';
    }

    /** Awards by year, the newest year first; the order inside a year stays. @param object[] $awards with ->period @return array<int,object[]> */
    public static function group(array $awards): array
    {
        $out = [];
        foreach ($awards as $a) $out[(int) substr((string) ($a->period ?? '') ?: (string) ($a->earned_at ?? ''), 0, 4)][] = $a;   // no year yet: the one it was earned in
        krsort($out);
        return $out;
    }
}
