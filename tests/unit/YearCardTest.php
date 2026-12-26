<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Achievements\{StreakRules as R, YearCard as Y};

/** The Year in review card (3.31.217, docs/tasks/achievements-season.md). */
final class YearCardTest extends TestCase
{
    public function testItIsAboutTheYearThatEndedInJanuaryOnly(): void
    {
        $this->assertSame(0, Y::endedYear('2026-12-31'));
        $this->assertSame(2026, Y::endedYear('2027-01-01'));
        $this->assertSame(2026, Y::endedYear('2027-01-31'));
        $this->assertSame(0, Y::endedYear('2027-02-01'));
        $this->assertSame(['now' => false, 'year' => 2026, 'from' => '2027-01-01', 'to' => '2027-01-31'], Y::next('2026-12-25'));
        $this->assertSame(['now' => true, 'year' => 2026, 'from' => '2027-01-01', 'to' => '2027-01-31'], Y::next('2027-01-09'));
        $this->assertSame(['now' => false, 'year' => 2027, 'from' => '2028-01-01', 'to' => '2028-01-31'], Y::next('2027-02-01'));
    }

    public function testTheButtonShowsOnOneDay(): void
    {
        $d = '2027-01-03';
        $this->assertSame(Y::ASK, Y::button($d, 2026, ''));
        $this->assertSame(Y::ASK, Y::button($d, 2026, '2025|2026-01-02|done'), 'last year\'s');
        $open = Y::stamp($d, 2026, Y::OPEN);
        $this->assertSame('2026|2027-01-03|open', $open);
        $this->assertSame(Y::SHOW, Y::button($d, 2026, $open), 'the rest of that day');
        $this->assertSame(Y::NO, Y::button('2027-01-04', 2026, $open), 'the day is over');
        $this->assertSame(Y::NO, Y::button($d, 2026, Y::stamp($d, 2026, Y::DONE)));
        $none = Y::stamp($d, 2026, Y::NONE);
        $this->assertSame(Y::NO, Y::button($d, 2026, $none), 'no attendance: not read again that day');
        $this->assertSame(Y::ASK, Y::button('2027-01-04', 2026, $none));
        $this->assertSame(Y::ASK, Y::button($d, 2026, '2026|x'), 'a value that is not ours');
        $this->assertTrue(Y::seen(2026, Y::stamp($d, 2026, Y::DONE)));
        $this->assertFalse(Y::seen(2026, $open));
        $this->assertFalse(Y::seen(2027, Y::stamp($d, 2026, Y::DONE)));
        $this->assertFalse(Y::seen(2026, ''));
    }

    public function testPresentAndSince(): void
    {
        $week = [0, 1, 2, 3, 4];
        $this->assertTrue(Y::present('2026-03-02', $week, false, 'attendance', true));
        $this->assertFalse(Y::present('2026-03-06', $week, false, 'attendance', true), 'a Friday off');
        $this->assertFalse(Y::present('2026-03-02', $week, true, 'attendance', true), 'a holiday');
        $this->assertFalse(Y::present('2026-03-02', $week, false, 'leave', true));
        $this->assertFalse(Y::present('2026-03-02', $week, false, 'attendance', false));
        $this->assertSame('', Y::since('2026-01-04', 2026));
        $this->assertSame('', Y::since('2026-01-31', 2026));
        $this->assertSame('2026-02-01', Y::since('2026-02-01', 2026));
    }

    public function testTheLongestStreakOfAYear(): void
    {
        $all = [0, 1, 2, 3, 4, 5, 6];
        $s = function (array $m) { return function (string $d) use ($m) { return $m[$d] ?? R::COUNT; }; };
        $this->assertSame(10, R::longest('2026-03-01', '2026-03-10', $all, $s([])));
        $this->assertSame(6, R::longest('2026-03-01', '2026-03-10', $all, $s(['2026-03-04' => R::BREAK])), 'the longer part, not the last');
        $this->assertSame(6, R::longest('2026-03-01', '2026-03-10', $all, $s(['2026-03-07' => R::BREAK])));
        $this->assertSame(9, R::longest('2026-03-01', '2026-03-10', $all, $s(['2026-03-04' => R::SKIP])));
        $this->assertSame(0, R::longest('2026-03-01', '2026-03-02', $all, $s(['2026-03-01' => R::BREAK, '2026-03-02' => R::SKIP])));
    }

    public function testTheCorrectedRulesForADayOf2026(): void
    {
        $day = ['status' => 'Vacation', 'rule' => 'leave', 'needs_in' => false, 'holiday' => false, 'in' => null, 'out' => null, 'late_event' => false];
        $yes = function () { return true; }; $no = function () { return false; };
        $this->assertSame(R::BREAK, R::day('2026-03-01', $day, $no, $no));
        $this->assertSame(R::SKIP, R::day('2026-03-01', $day, $no, $no, true));
        $late = ['status' => 'Office', 'rule' => 'attendance', 'needs_in' => true, 'in' => '2026-03-01 13:00:00', 'out' => '2026-03-01 17:00:00'] + $day;
        $this->assertSame(R::COUNT, R::day('2026-03-01', $late, $yes, $no));
        $this->assertSame(R::BREAK, R::day('2026-03-01', $late, $yes, $no, true));
    }
}
