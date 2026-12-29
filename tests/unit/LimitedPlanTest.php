<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Schedule\LimitedPlan;

/** Planning in limited mode (3.32.5, docs/tasks/limited-schedule.md): from today on, and never a leave. */
final class LimitedPlanTest extends TestCase
{
    private const TODAY = '2026-12-29';

    private static function ask(string $date, string $new, ?string $newRule, ?string $old = null, ?string $oldRule = null): string
    {
        return LimitedPlan::refuses($date, self::TODAY, $new, $newRule, $old, $oldRule);
    }

    public function testTodayAndLaterArePlanned(): void
    {
        foreach (['2026-12-29', '2026-12-30', '2027-01-01'] as $d) {
            $this->assertSame('', self::ask($d, 'Office', 'attendance'), $d);
            $this->assertSame('', self::ask($d, 'WFH', 'attendance', 'Office', 'attendance'), $d);
            $this->assertSame('', self::ask($d, 'Business Trip', 'business_trip', '', null), $d);
        }
    }

    public function testAPastDayIsACorrection(): void
    {
        $this->assertSame('past', self::ask('2026-12-28', 'Office', 'attendance'));
        $this->assertSame('past', self::ask('2025-12-30', 'Office', 'attendance', 'Absent', null));
    }

    public function testALeaveIsNeitherMadeNorTakenAway(): void
    {
        $this->assertSame('leave', self::ask('2026-12-30', 'Vacation', 'leave'));
        $this->assertSame('leave', self::ask('2026-12-30', 'Leave', null));
        $this->assertSame('leave', self::ask('2026-12-30', 'Office', 'attendance', 'Vacation', 'leave'));
        $this->assertSame('leave', self::ask('2026-12-30', 'Office', 'attendance', ' Leave ', null), 'a status from an old version');
        $this->assertSame('leave', self::ask('2026-12-30', 'Vacation', 'leave', 'Vacation', 'leave'), 'its note neither');
        $this->assertSame('leave', self::ask('2026-12-30', 'Office', 'attendance', 'Vacation', 'attendance'), 'an approved leave, whatever rule the type was given');
    }

    public function testAbsentIsAResultNotAPlan(): void
    {
        $this->assertSame('status', self::ask('2026-12-29', 'Absent', null));
        $this->assertSame('', self::ask('2026-12-29', 'Office', 'attendance', 'Absent', null), 'a day marked absent can be planned again');
    }
}
