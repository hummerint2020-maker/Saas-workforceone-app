<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Achievements\{Builtin,Season,StreakRules as R};
use WorkforceOne\Support\SchemaCheck;

/** The yearly season and the corrected streak (3.31.216, docs/tasks/achievements-season.md). */
final class AchievementsSeasonTest extends TestCase
{
    public function testTheFirstSeason(): void
    {
        $this->assertSame(2027, Season::firstFor('2026-12-24'));
        $this->assertSame(2027, Season::firstFor('2027-01-01'));
        $this->assertSame(2027, Season::firstFor('2027-01-31'));
        $this->assertSame(2028, Season::firstFor('2027-02-01'));
        $this->assertSame(2027, Season::fromWhenOn(0, '', '2026-12-31'));
        $this->assertSame(2027, Season::fromWhenOn(2027, '2027-05-02', '2027-06-10'), 'turned off and on in one year: the running season goes on');
        $this->assertSame(2027, Season::fromWhenOn(2027, '2028-05-02', '2028-06-10'));
        $this->assertSame(2029, Season::fromWhenOn(2027, '2026-12-30', '2028-06-10'), 'never started: not in the middle of a year');
        $this->assertSame(2029, Season::fromWhenOn(2027, '2027-05-02', '2028-06-10'), 'off over a new year');
        $this->assertSame(2027, Season::fromWhenOn(2027, '2026-12-28', '2026-12-30'));
    }

    public function testWhatKeepsABadgeFromBeingGivenAgain(): void
    {
        $this->assertSame(['', ''], Season::blocking('2027-05-01', 0), 'off: any award, as before');
        $this->assertSame(['<', '2027'], Season::blocking('2026-12-31', 2027), 'before the first season: once for life');
        $this->assertSame(['=', '2027'], Season::blocking('2027-01-01', 2027));
        $this->assertSame(['=', '2028'], Season::blocking('2028-03-01', 2027));
        $this->assertFalse(Season::active('2026-12-31', 2027));
        $this->assertFalse(Season::active('2027-01-01', 0));
    }

    public function testAwardsByYear(): void
    {
        $a = function (int $id, string $p) { return (object) ['id' => $id, 'period' => $p]; };
        $g = Season::group([$a(4, '2027'), $a(3, '2026'), $a(2, '2027-01'), $a(1, '')]);
        $this->assertSame([2027, 2026, 0], array_keys($g));
        $this->assertSame([4, 2], array_column($g[2027], 'id'));
        $this->assertSame([2026], array_keys(Season::group([(object) ['period' => '', 'earned_at' => '2026-05-01 10:00:00']])));
    }

    /** @param array<string,mixed> $o */
    private function day(string $date, array $o = [], bool $late = false, bool $open = false): string
    {
        $d = $o + ['status' => 'Office', 'rule' => 'attendance', 'needs_in' => true, 'holiday' => false, 'in' => '09:00', 'out' => '17:00', 'late_event' => false];
        return R::day($date, $d, function () use ($late) { return $late; }, function () use ($open) { return $open; });
    }

    public function testTheCorrectedDayFrom2027(): void
    {
        $x = '2027-01-01'; $none = ['in' => null, 'out' => null];
        $this->assertSame(R::COUNT, $this->day($x));
        $this->assertSame(R::BREAK, $this->day($x, [], true), 'late');
        $this->assertSame(R::BREAK, $this->day($x, ['out' => null], true, true), 'late today, at once');
        $this->assertSame(R::BREAK, $this->day($x, ['late_event' => true]));
        $this->assertSame(R::SKIP, $this->day($x, ['holiday' => true] + $none));
        $this->assertSame(R::SKIP, $this->day($x, ['status' => 'Vacation', 'rule' => 'leave', 'needs_in' => false] + $none));
        $this->assertSame(R::SKIP, $this->day($x, ['status' => 'Leave', 'rule' => null, 'needs_in' => false] + $none));
        $this->assertSame(R::SKIP, $this->day($x, ['status' => 'Business Trip', 'rule' => 'business_trip', 'needs_in' => false] + $none));
        $this->assertSame(R::BREAK, $this->day($x, ['status' => 'Absent', 'rule' => null, 'needs_in' => false] + $none));
        $this->assertSame(R::SKIP, $this->day($x, ['status' => null, 'rule' => null, 'needs_in' => false] + $none));
        $this->assertSame(R::SKIP, $this->day($x, ['status' => 'Not Set', 'rule' => null, 'needs_in' => false] + $none));
        $this->assertSame(R::BREAK, $this->day($x, $none), 'no Sign In');
        $this->assertSame(R::BREAK, $this->day($x, ['out' => null]), 'forgot Sign Out');
        $this->assertSame(R::SKIP, $this->day($x, $none, false, true), 'before today\'s Sign In');
        $this->assertSame(R::SKIP, $this->day($x, ['out' => null], false, true), 'at work now');
        $this->assertSame(R::COUNT, $this->day($x, ['status' => 'Client site']), 'a type of the company that asks for a Sign In');
    }

    public function testTheOldDayUntilTheEndOf2026(): void
    {
        $x = '2026-12-31'; $none = ['in' => null, 'out' => null];
        $this->assertSame(R::COUNT, $this->day($x, [], true), 'late did not end it');
        $this->assertSame(R::BREAK, $this->day($x, ['holiday' => true]));
        $this->assertSame(R::BREAK, $this->day($x, ['status' => 'Vacation', 'rule' => 'leave'] + $none));
        $this->assertSame(R::BREAK, $this->day($x, ['status' => 'Business Trip', 'rule' => 'business_trip'] + $none));
        $this->assertSame(R::SKIP, $this->day($x, ['status' => 'Absent'] + $none));
        $this->assertSame(R::SKIP, $this->day($x, ['status' => null, 'holiday' => true] + $none), 'nothing planned came first');
        $this->assertSame(R::BREAK, $this->day($x, $none));
        $this->assertSame(R::SKIP, $this->day($x, $none, false, true), 'the admin page before Sign In: no longer 0');
    }

    public function testWalkBack(): void
    {
        $all = [0, 1, 2, 3, 4, 5, 6];
        $s = function (array $m) { return function (string $d) use ($m) { return $m[$d] ?? R::COUNT; }; };
        $this->assertSame(['count' => 3, 'ended' => false], R::walkBack('2027-01-03', '2027-01-01', $all, $s([])));
        $this->assertSame(['count' => 1, 'ended' => true], R::walkBack('2027-01-03', '2027-01-01', $all, $s(['2027-01-02' => R::BREAK])));
        $this->assertSame(['count' => 2, 'ended' => false], R::walkBack('2027-01-03', '2027-01-01', $all, $s(['2027-01-02' => R::SKIP])));
        $this->assertSame(['count' => 1, 'ended' => false], R::walkBack('2027-01-03', '2027-01-01', [0, 1, 2, 3, 4], $s(['2027-01-02' => R::BREAK])), 'Friday and Saturday off: not looked at');
        $this->assertSame('2027-01-01', R::floor('2027-03-10', 2027));
        $this->assertSame('2026-03-06', R::floor('2027-03-10', 0));
    }

    public function testACorrectedDayReachesTheEndOfItsStreak(): void
    {
        $all = [0, 1, 2, 3, 4, 5, 6];
        $s = function (array $m) { return function (string $d) use ($m) { return $m[$d] ?? R::COUNT; }; };
        $this->assertSame('2027-01-08', R::lastCounted('2027-01-05', '2027-01-08', $all, $s([])));
        $this->assertSame('2027-01-06', R::lastCounted('2027-01-05', '2027-01-08', $all, $s(['2027-01-07' => R::BREAK])), 'the streak ended since');
        $this->assertSame('2027-01-07', R::lastCounted('2027-01-05', '2027-01-08', $all, $s(['2027-01-08' => R::SKIP])), 'today before Sign Out');
        $this->assertSame('', R::lastCounted('2027-01-05', '2027-01-08', $all, $s(['2027-01-05' => R::BREAK])), 'the day still ends it');
        $this->assertSame('', R::lastCounted('2027-01-08', '2027-01-08', $all, $s(['2027-01-08' => R::SKIP])));
        $this->assertSame('2026-12-31', Season::lastDayWith('2026-12-30', '2027-01-04', 2027), 'December belongs to its own year');
        $this->assertSame('2027-01-04', Season::lastDayWith('2026-12-30', '2027-01-04', 0), 'season off');
        $this->assertSame('2027-01-04', Season::lastDayWith('2027-01-02', '2027-01-04', 2027));
        $this->assertSame('2027-12-31', Season::lastDayWith('2027-12-30', '2028-01-04', 2027));
        $this->assertSame('2026-12-31', Season::lastDayWith('2025-12-30', '2027-01-04', 2027), 'before the first season one streak runs over the years');
    }

    public function testTheBuiltInNames(): void
    {
        $w = ['swap-1' => ['روح الفريق', 'وصف']];
        $this->assertSame(['روح الفريق', 'وصف'], Builtin::text('swap-1', 'Team Player', Builtin::STORED['swap-1'][1], $w));
        $this->assertSame(['Our name', 'وصف'], Builtin::text('swap-1', 'Our name', Builtin::STORED['swap-1'][1], $w), 'changed on the site: as typed');
        $this->assertSame(['Team Player', 'x'], Builtin::text('manual-1', 'Team Player', 'x', $w), 'a badge given by hand');
    }

    public function testTheKeysOfTheAwards(): void
    {
        $t = 'ews_employee_achievements';
        $this->assertSame([], SchemaCheck::wrongKeys([$t => ['PRIMARY', 'employee_achievement_period']]));
        $this->assertSame([$t . ' old key employee_achievement'], SchemaCheck::wrongKeys([$t => ['employee_achievement_period', 'employee_achievement']]));
        $this->assertSame([$t . ' key employee_achievement_period', $t . ' old key employee_achievement'], SchemaCheck::wrongKeys([$t => ['employee_achievement']]));
        $this->assertSame([], SchemaCheck::wrongKeys([]));
    }
}
