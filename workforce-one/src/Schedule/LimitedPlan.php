<?php
namespace WorkforceOne\Schedule;

if (!defined('ABSPATH')) exit;

/**
 * Planning in limited mode (3.32.5, docs/tasks/limited-schedule.md): the schedule can still be planned, so people can sign in,
 * and nothing else gets in through the same save. A past day is a correction, and a leave day (made or taken away) is a leave
 * decision: both wait until the subscription is paid. Pure.
 */
final class LimitedPlan
{
    /**
     * May this day be saved while the subscription is in limited mode?
     * @param string $new the status asked, with its type's attendance rule (null: not a schedule type)
     * @param string|null $old the day's status now (null or '': none), with its type's rule
     * @return string '' (yes), 'past', 'status' or 'leave'
     */
    public static function refuses(string $date, string $today, string $new, ?string $newRule, ?string $old, ?string $oldRule): string
    {
        if ($date < $today) return 'past';
        if (self::isLeave($new, $newRule) || self::isLeave((string) $old, $oldRule)) return 'leave';
        return $newRule === null ? 'status' : '';   // "Absent" is a result, not a plan
    }

    private static function isLeave(string $status, ?string $rule): bool
    {
        return trim($status) === 'Leave' || $rule === 'leave';   // "Leave": as Attendance\Insights reads it
    }
}
