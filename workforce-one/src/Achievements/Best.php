<?php
namespace WorkforceOne\Achievements;

if (!defined('ABSPATH')) exit;

/**
 * Beat Your Best (3.31.218, docs/tasks/achievements-season.md): a person's longest streak of the year before, kept with their account once it was
 * worked out, as "year|employee|days|the day it was worked out". Only while the yearly season is on. Pure: no WordPress calls, no clock.
 */
final class Best
{
    /** A shorter best is no goal. */
    public const MIN = 5;

    /**
     * The days kept, or null when they have to be worked out: nothing kept, another year or employee, or worked out in January (days of December
     * could still be corrected) and January is over.
     */
    public static function kept(string $saved, int $year, int $employee, string $today): ?int
    {
        if (!preg_match('/^(\d{4})\|(\d+)\|(\d+)\|(\d{4}-\d\d-\d\d)$/', $saved, $m) || (int) $m[1] !== $year || (int) $m[2] !== $employee) return null;
        $february = ($year + 1) . '-02-01';
        return $m[4] < $february && $today >= $february ? null : (int) $m[3];
    }

    public static function stamp(int $year, int $employee, int $days, string $today): string
    {
        return $year . '|' . $employee . '|' . $days . '|' . $today;
    }

    /**
     * The most days a streak of this year can have by then: the company's working days since 1 January.
     * @param int[] $workingDays 0 (Sunday) to 6
     */
    public static function possible(string $day, array $workingDays): int
    {
        $n = 0;
        for ($t = (int) strtotime(substr($day, 0, 4) . '-01-01 12:00:00 UTC'), $end = (int) strtotime($day . ' 12:00:00 UTC'); $t <= $end; $t += 86400) {
            if (in_array((int) gmdate('w', $t), $workingDays, true)) $n++;
        }
        return $n;
    }
}
