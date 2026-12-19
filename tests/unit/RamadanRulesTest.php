<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Schedule\RamadanRules as R;
use WorkforceOne\Support\HijriDate;
use WorkforceOne\Attendance\ShiftDay;

/** Ramadan working hours (3.31.186, docs/tasks/ramadan-hours.md): the dates, the days, exceptions, times by date, and the changes. */
final class RamadanRulesTest extends TestCase
{
    private function year(): array
    {
        return ['calc_first' => '2027-02-08', 'calc_last' => '2027-03-08', 'calendar' => 'umalqura', 'first' => '2027-02-08', 'last' => '2027-03-08', 'on' => [['2027-02-08', null]]];
    }

    public function testHijriRamadanDates(): void
    {
        $tab = HijriDate::ramadan(1448, false);
        $this->assertSame(['first' => '2027-02-08', 'last' => '2027-03-09', 'calendar' => 'tabular'], $tab);
        $this->assertSame('2028-01-28', HijriDate::ramadan(1449, false)['first']);
        if (class_exists('IntlCalendar')) {
            $this->assertSame(['first' => '2027-02-08', 'last' => '2027-03-08', 'calendar' => 'umalqura'], HijriDate::ramadan(1448, true));
            $this->assertSame(['first' => '2026-02-18', 'last' => '2026-03-19', 'calendar' => 'umalqura'], HijriDate::ramadan(1447, true));
        }
        $this->assertSame(1448, HijriDate::ramadanYear('2026-12-12', false));
        $this->assertSame(1448, HijriDate::ramadanYear('2027-02-20', false));
        $this->assertSame(1449, HijriDate::ramadanYear('2027-03-12', false), 'after Ramadan: next year\'s');
    }

    public function testDaysAndExceptions(): void
    {
        $years = [1448 => $this->year()];
        $this->assertFalse(R::isRamadanDay($years, '2027-02-07'));
        $this->assertTrue(R::isRamadanDay($years, '2027-02-08'));
        $this->assertTrue(R::isRamadanDay($years, '2027-03-08'));
        $this->assertFalse(R::isRamadanDay($years, '2027-03-09'));
        $years[1448]['on'] = [['2027-02-08', '2027-02-20']];
        $this->assertTrue(R::isRamadanDay($years, '2027-02-20'));
        $this->assertFalse(R::isRamadanDay($years, '2027-02-21'), 'switched off: from the next day');
        $except = [5 => [['2027-02-10', null]], 6 => [['2027-01-01', '2027-02-12']]];
        $this->assertFalse(R::excepted($except, 5, '2027-02-09'));
        $this->assertTrue(R::excepted($except, 5, '2027-02-10'));
        $this->assertTrue(R::excepted($except, 6, '2027-02-12'));
        $this->assertFalse(R::excepted($except, 6, '2027-02-13'));
        $this->assertFalse(R::excepted($except, 7, '2027-02-13'));
    }

    public function testTimesAndApply(): void
    {
        $times = [3 => [['from' => '2027-01-20', 'start' => '09:00', 'end' => '15:00'], ['from' => '2027-02-15', 'start' => '10:00', 'end' => '16:00'], ['from' => '2027-02-25', 'start' => '', 'end' => '']]];
        $this->assertNull(R::timesOn($times[3], '2027-01-19'));
        $this->assertSame(['start' => '09:00', 'end' => '15:00'], R::timesOn($times[3], '2027-02-14'));
        $this->assertSame(['start' => '10:00', 'end' => '16:00'], R::timesOn($times[3], '2027-02-15'));
        $this->assertNull(R::timesOn($times[3], '2027-02-26'), 'set to none');
        $state = ['years' => [1448 => $this->year()], 'except' => [9 => [['2027-02-01', null]]], 'times' => $times + [0 => [['from' => '2027-01-01', 'start' => '20:00', 'end' => '02:00']]]];
        $shift = ['id' => 3, 'start' => '09:00', 'end' => '17:00', 'overnight' => 0, 'grace' => 10];
        $r = R::apply($shift, 1, '2027-02-10', $state);
        $this->assertSame(['09:00', '15:00', 0, 1, '09:00', '17:00', 0, 10], [$r['start'], $r['end'], $r['overnight'], $r['ramadan'], $r['base_start'], $r['base_end'], $r['base_overnight'], $r['grace']]);
        $this->assertSame($shift, R::apply($shift, 9, '2027-02-10', $state), 'excepted');
        $this->assertSame($shift, R::apply($shift, 1, '2027-02-07', $state), 'not a Ramadan day');
        $this->assertSame($shift, R::apply(['id' => 4] + $shift, 1, '2027-02-10', $state) === ['id' => 4] + $shift ? $shift : null, 'a shift without Ramadan times');
        $c = R::apply(['id' => 0, 'start' => '08:00', 'end' => '17:00', 'overnight' => 0], 1, '2027-02-10', $state);
        $this->assertSame(['20:00', '02:00', 1], [$c['start'], $c['end'], $c['overnight']], 'company hours; times past midnight are overnight');
        $this->assertSame($shift, R::apply($shift, 1, '2027-02-10', ['years' => []]), 'nothing stored: unchanged');
        $this->assertTrue(R::validTimes('', ''));
        $this->assertTrue(R::validTimes('09:00', '15:00'));
        $this->assertFalse(R::validTimes('09:00', ''));
        $this->assertFalse(R::validTimes('9:00', '15:00'));
        $this->assertFalse(R::validTimes('09:00', '09:00'));
    }

    public function testSwitch(): void
    {
        $calc = ['first' => '2027-02-08', 'last' => '2027-03-08', 'calendar' => 'umalqura'];
        $s = R::switchOn([], 1448, $calc, '2026-12-12');
        $this->assertSame([['2027-02-08', null]], $s['years'][1448]['on'], 'before Ramadan: from its first day');
        $this->assertSame($s, R::switchOn($s, 1448, $calc, '2026-12-13'), 'already on');
        $s = R::switchOn([], 1448, $calc, '2027-02-15');
        $this->assertSame([['2027-02-16', null]], $s['years'][1448]['on'], 'during: from tomorrow');
        $off = R::switchOff($s, '2027-02-20');
        $this->assertSame([['2027-02-16', '2027-02-20']], $off['years'][1448]['on'], 'today stays');
        $off2 = R::switchOff(R::switchOn([], 1448, $calc, '2026-12-12'), '2026-12-20');
        $this->assertSame([], $off2['years'][1448]['on'], 'a range ahead is removed');
        $again = R::switchOn($off, 1448, $calc, '2027-02-25');
        $this->assertSame([['2027-02-16', '2027-02-20'], ['2027-02-26', null]], $again['years'][1448]['on']);
    }

    public function testMoves(): void
    {
        $y = $this->year();
        $this->assertSame('', R::moveCheck($y, '2027-02-09', '2027-03-09', '2026-12-12'));
        $this->assertSame('', R::moveCheck($y, '2027-02-07', '2027-03-07', '2026-12-12'));
        $this->assertSame('ramadan_first', R::moveCheck($y, '2027-02-10', '2027-03-09', '2026-12-12'));
        $this->assertSame('ramadan_last', R::moveCheck($y, '2027-02-08', '2027-03-10', '2026-12-12'));
        $this->assertSame('ramadan_length', R::moveCheck($y, '2027-02-09', '2027-03-07', '2026-12-12'), '27 days');
        $this->assertSame('ramadan_length', R::moveCheck($y, '2027-02-07', '2027-03-09', '2026-12-12'), '31 days');
        $this->assertSame('ramadan_started', R::moveCheck($y, '2027-02-09', '2027-03-09', '2027-02-08'), 'the first day began today');
        $this->assertSame('', R::moveCheck($y, '2027-02-08', '2027-03-09', '2027-03-07'), 'the 29th evening: one more day');
        $y30 = ['last' => '2027-03-09'] + $y;
        $this->assertSame('', R::moveCheck($y30, '2027-02-08', '2027-03-08', '2027-03-07'), 'one day less, decided the evening before');
        $this->assertSame('ramadan_started', R::moveCheck($y30, '2027-02-08', '2027-03-08', '2027-03-09'), 'the day to drop already began');
    }

    public function testExceptionsAndTimesUpdates(): void
    {
        $e = R::exceptionsUpdate([], [5, 6], '2027-02-10');
        $this->assertSame([5 => [['2027-02-10', null]], 6 => [['2027-02-10', null]]], $e);
        $e = R::exceptionsUpdate($e, [5], '2027-02-10');
        $this->assertSame([5 => [['2027-02-10', null]]], $e, 'added and removed the same day: gone');
        $e = R::exceptionsUpdate($e, [], '2027-02-15');
        $this->assertSame([5 => [['2027-02-10', '2027-02-14']]], $e, 'removed: stops yesterday');
        $e = R::exceptionsUpdate($e, [5], '2027-02-20');
        $this->assertSame([5 => [['2027-02-10', '2027-02-14'], ['2027-02-20', null]]], $e);
        $this->assertSame($e, R::exceptionsUpdate($e, [5], '2027-02-21'), 'unchanged');
        $t = R::timesUpdate([], '09:00', '15:00', '2027-01-20');
        $this->assertSame([['from' => '2027-01-20', 'start' => '09:00', 'end' => '15:00']], $t);
        $this->assertSame($t, R::timesUpdate($t, '09:00', '15:00', '2027-02-01'), 'the same times: nothing');
        $t2 = R::timesUpdate($t, '10:00', '16:00', '2027-02-15');
        $this->assertSame('2027-02-15', $t2[1]['from']);
        $t3 = R::timesUpdate($t2, '10:30', '16:30', '2027-02-15');
        $this->assertSame(2, count($t3), 'changed again the same day: replaced');
        $t4 = R::timesUpdate($t3, '', '', '2027-02-20');
        $this->assertNull(R::timesOn($t4, '2027-02-21'));
        $this->assertSame(['start' => '10:30', 'end' => '16:30'], R::timesOn($t4, '2027-02-19'), 'past days keep theirs');
        $this->assertSame([], R::timesUpdate([], '', '', '2027-02-20'), 'none to none: nothing stored');
    }

    public function testResolveAcross(): void
    {
        $n = ['start' => '22:00', 'end' => '06:00', 'overnight' => true];
        foreach (['01:00', '05:59', '06:00', '07:00', '21:00', '23:00'] as $hm) foreach ([true, false] as $open) {
            $this->assertSame(ShiftDay::resolve('2027-03-09', $hm, '22:00', '06:00', true, $open), ShiftDay::resolveAcross('2027-03-09', $hm, $n, $n, $open), "equal hours $hm");
        }
        $day = ['start' => '09:00', 'end' => '17:00', 'overnight' => false];
        $rm = ['start' => '20:00', 'end' => '02:00', 'overnight' => true];
        $this->assertSame('2027-03-08', ShiftDay::resolveAcross('2027-03-09', '01:00', $rm, $day, false), 'the night after the last Ramadan day: yesterday\'s');
        $this->assertSame('2027-03-09', ShiftDay::resolve('2027-03-09', '01:00', '09:00', '17:00', false, false), '(resolve alone would say today)');
        $this->assertSame('2027-02-08', ShiftDay::resolveAcross('2027-02-08', '01:00', $day, $rm, false), 'the night before the first: today\'s');
    }

    public function testMoveYearMovesTheRangeFromTheFirstDay(): void
    {
        $y = ['calc_first' => '2027-02-08', 'calc_last' => '2027-03-08', 'first' => '2027-02-08', 'last' => '2027-03-08', 'on' => [['2027-02-08', null]]];
        $m = R::moveYear($y, '2027-02-07', '2027-03-07');
        $this->assertSame([['2027-02-07', null]], $m['on']);
        $this->assertTrue(R::isRamadanDay([1448 => $m], '2027-02-07'), 'the new first day counts');
        $this->assertFalse(R::isRamadanDay([1448 => $m], '2027-03-08'), 'the old last day does not');
        $later = R::moveYear($y, '2027-02-09', '2027-03-09');
        $this->assertFalse(R::isRamadanDay([1448 => $later], '2027-02-08'));
        $this->assertTrue(R::isRamadanDay([1448 => $later], '2027-02-09'));
        $y['on'] = [['2027-02-20', null]];   // switched on during Ramadan: that range is not "from the first day"
        $this->assertSame([['2027-02-20', null]], R::moveYear($y, '2027-02-07', '2027-03-07')['on']);
    }

    public function testBoundaryOnlyWhenRamadanStartsOrStops(): void
    {
        $years = [1448 => ['first' => '2027-02-08', 'last' => '2027-03-08', 'on' => [['2027-02-08', null]]]];
        $this->assertTrue(R::boundary($years, '2027-02-08'));
        $this->assertTrue(R::boundary($years, '2027-03-09'));
        $this->assertFalse(R::boundary($years, '2027-02-15'));
        $this->assertFalse(R::boundary($years, '2027-04-01'));
        $this->assertFalse(R::boundary([], '2027-02-08'));
    }
}
