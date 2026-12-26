<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Achievements\{MonthRules as M, StreakRules as S};

/** The full month badge (3.31.219): which month, when, and what a month is worth. Behaviour: tests/e2e_achievements_month.py. */
final class AchievementsMonthTest extends TestCase
{
    private const ALL = [0, 1, 2, 3, 4, 5, 6];

    private function judge(array $days, array $working = self::ALL, bool $open = false): array
    {
        return M::judge('2027-01-01', '2027-01-31', $working, function ($d) use ($days) { return $days[(int) substr($d, 8)] ?? S::SKIP; }, function () use ($open) { return $open; });
    }

    public function testAMonthNeedsTenWorkedDaysAndNoLostOne(): void
    {
        $this->assertSame(['result' => M::NO, 'worked' => 0], $this->judge([]), 'all leave, or nothing planned');
        $this->assertSame(['result' => M::NO, 'worked' => 9], $this->judge(array_fill(1, 9, S::COUNT)));
        $this->assertSame(['result' => M::GIVE, 'worked' => 10], $this->judge(array_fill(22, 10, S::COUNT)), 'joined on the 22nd');
        $this->assertSame(['result' => M::GIVE, 'worked' => 31], $this->judge(array_fill(1, 31, S::COUNT)));
        $this->assertSame(M::NO, $this->judge([1 => S::BREAK] + array_fill(2, 30, S::COUNT))['result']);
        $this->assertSame(M::NO, $this->judge([15 => S::BREAK] + array_fill(1, 31, S::COUNT), self::ALL, true)['result'], 'an open shift excuses the last day only');
    }

    public function testADayThatIsNotAWorkingOneIsPassedOver(): void
    {
        // Fridays (5) and Saturdays (6) off: 2027-01-01 is a Friday.
        $days = [1 => S::BREAK, 2 => S::BREAK] + array_fill(1, 31, S::COUNT);
        $this->assertSame(['result' => M::GIVE, 'worked' => 21], $this->judge($days, [0, 1, 2, 3, 4]));
        $this->assertSame(['result' => M::NO, 'worked' => 0], $this->judge($days, []));
    }

    public function testTheNightShiftOfTheLastDay(): void
    {
        $days = [31 => S::BREAK] + array_fill(1, 30, S::COUNT);
        $this->assertSame(['result' => M::WAIT, 'worked' => 30], $this->judge($days, self::ALL, true));
        $this->assertSame(['result' => M::NO, 'worked' => 30], $this->judge($days));
    }

    public function testTheFirstMonth(): void
    {
        $this->assertSame('2027-01', M::firstFor('2026-12-25'));
        $this->assertSame('2027-01', M::firstFor('2027-01-05'), 'December 2026 is never counted');
        $this->assertSame('2027-01', M::firstFor('2027-02-01'));
        $this->assertSame('2027-01', M::firstFor('2027-02-10'), 'turned on in time for the month that ended');
        $this->assertSame('2027-02', M::firstFor('2027-02-11'));
        $this->assertSame('2027-12', M::firstFor('2028-01-10'));
    }

    public function testTheMonthOfADay(): void
    {
        $jan = ['month' => '2027-01', 'first' => '2027-01-01', 'last' => '2027-01-31', 'closes' => '2027-02-11 00:00:00'];
        $this->assertEquals($jan + ['open' => true], M::due('2027-02-01', '2027-01'));
        $this->assertEquals($jan + ['open' => true], M::due('2027-02-10', '2027-01'));
        $this->assertEquals($jan + ['open' => false], M::due('2027-02-11', '2027-01'));
        $this->assertEquals($jan + ['open' => false], M::due('2027-02-28', '2027-01'));
        $this->assertSame('2027-02-28', M::due('2027-03-31', '2027-01')['last']);
        $this->assertSame('2028-02-29', M::due('2028-03-01', '2027-01')['last']);
        $this->assertSame('2027-12', M::due('2028-01-01', '2027-01')['month']);
        $this->assertNull(M::due('2027-01-31', '2027-01'));
        $this->assertNull(M::due('2027-02-15', '2027-02'), 'turned on after the 10th');
        $this->assertNull(M::due('2027-01-05', '2026-12'), 'never before January 2027');
        $this->assertNull(M::due('2027-02-05', ''));
    }

    public function testOnePassADayAndAClosingOne(): void
    {
        $s = function ($day, $after, $done, $tries = 0) { return ['month' => '2027-01', 'day' => $day, 'after' => $after, 'done' => $done, 'tries' => $tries]; };
        $this->assertSame(0, M::start('2027-02-01', '2027-01', []));
        $this->assertNull(M::start('2027-02-01', '2027-01', $s('2027-02-01', 0, true)));
        $this->assertSame(200, M::start('2027-02-01', '2027-01', $s('2027-02-01', 200, false)), 'goes on from where it was');
        $this->assertSame(0, M::start('2027-02-02', '2027-01', $s('2027-02-01', 200, false)));
        $this->assertSame(0, M::start('2027-02-10', '2027-01', $s('2027-02-09', 0, true)));
        $this->assertNull(M::start('2027-02-10', '2027-01', $s('2027-02-10', 0, true)));
        $this->assertSame(0, M::start('2027-02-11', '2027-01', $s('2027-02-10', 0, true)), 'the closing pass: what was corrected late on the 10th');
        $this->assertNull(M::start('2027-02-12', '2027-01', $s('2027-02-11', 0, true)), 'the month is closed');
        $this->assertSame(0, M::start('2027-02-15', '2027-01', $s('2027-02-07', 0, true)), 'the jobs stood still');
        $this->assertNull(M::start('2027-02-28', '2027-01', $s('2027-02-15', 0, true)));
        $this->assertSame(0, M::start('2027-03-01', '2027-02', $s('2027-02-15', 0, true)));
    }

    public function testABadgeThatCouldNotBeSavedIsTriedAgain(): void
    {
        $s = function ($day, $tries, $done = true, $after = 0) { return ['month' => '2027-01', 'day' => $day, 'after' => $after, 'done' => $done, 'tries' => $tries]; };
        $this->assertSame(0, M::start('2027-02-05', '2027-01', $s('2027-02-05', 1)), 'an hour later, everybody');
        $this->assertSame(0, M::start('2027-02-11', '2027-01', $s('2027-02-11', 1)), 'after the last day too');
        $this->assertSame(0, M::start('2027-02-12', '2027-01', $s('2027-02-11', M::TRIES - 1)));
        $this->assertNull(M::start('2027-02-12', '2027-01', $s('2027-02-11', M::TRIES)), 'not for ever');
        $this->assertSame(300, M::start('2027-02-11', '2027-01', $s('2027-02-11', 2, false, 300)));
    }

    public function testTheMonthsOfAProfile(): void
    {
        $a = function ($slug, $period) { return (object) ['slug' => $slug, 'period' => $period]; };
        $rows = [$a('month-full', '2028-01'), $a('swap-1', '2027'), $a('month-full', '2027-03'), $a('month-full', '2027-01'), $a('attendance-5', '2027')];
        $this->assertSame([2028 => [1], 2027 => [1, 3]], M::byYear($rows));
        $this->assertSame(['swap-1', 'attendance-5'], array_map(function ($r) { return $r->slug; }, M::others($rows)));
        $this->assertSame(['month-full', 'swap-1', 'attendance-5'], array_map(function ($r) { return $r->slug; }, M::once($rows)));
        $this->assertSame([], M::byYear([$a('swap-1', '2027-01'), $a('month-full', '2027')]));
    }
}
