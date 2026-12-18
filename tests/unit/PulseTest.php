<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Attendance\Pulse as P;

/** Attendance Insights, the Pulse look (3.31.195, docs/tasks/attendance-insights-pulse.md): ring, arrival chart, heat map. */
final class PulseTest extends TestCase
{
    public function testRingCountsEveryoneExpectedAndPutsTheRestInOther(): void
    {
        $r = P::ring([
            1 => ['actual' => 'Present', 'expected' => true], 2 => ['actual' => 'Late', 'expected' => true],
            3 => ['actual' => 'Pending', 'expected' => true], 4 => ['actual' => 'Absent', 'expected' => true],
            5 => ['actual' => 'Mission', 'expected' => true],   // a business trip that needs a sign-in (owner: an "Other" slice)
            6 => ['actual' => 'Leave', 'expected' => false], 7 => ['actual' => 'Not Scheduled', 'expected' => false],
        ]);
        $this->assertSame(5, $r['total'], 'the total is everyone expected to sign in');
        $this->assertSame(2, $r['signed_in']);
        $this->assertSame(['Present' => [1], 'Late' => [2], 'Pending' => [3], 'Absent' => [4], 'Other' => [5]], $r['parts']);
        $this->assertSame(0, P::ring([])['total']);
        $this->assertSame(0, P::ring([1 => ['actual' => 'Leave', 'expected' => false]])['total'], 'a holiday: nobody expected');
    }

    public function testMinuteOf(): void
    {
        $this->assertSame(599, P::minuteOf('2026-12-16 09:59:30', '2026-12-16'));
        $this->assertSame(600, P::minuteOf('2026-12-16 10:00:00', '2026-12-16'));
        $this->assertSame(1470, P::minuteOf('2026-12-17 00:30:00', '2026-12-16'), 'overnight: the day after');
        $this->assertSame(-30, P::minuteOf('2026-12-15 23:30:00', '2026-12-16'), 'the day before');
        $this->assertSame(510, P::minuteOf('2026-03-29 08:30:00', '2026-03-29'), 'no zone, so no daylight-saving jump');
        $this->assertNull(P::minuteOf('junk', '2026-12-16'));
        $this->assertNull(P::minuteOf('2026-12-16 09:00:00', 'junk'));
    }

    public function testBucketsAndLabels(): void
    {
        $this->assertSame(570, P::bucketStart(599));
        $this->assertSame(600, P::bucketStart(600));
        $this->assertSame(-30, P::bucketStart(-1), 'floor below zero too');
        $this->assertSame(['time' => '00:30', 'day' => 1], P::label(1470));
        $this->assertSame(['time' => '23:30', 'day' => -1], P::label(-30));
        $this->assertSame(['time' => '08:00', 'day' => 0], P::label(480));
    }

    public function testArrivalsKeepEmptyBarsAndSplitLate(): void
    {
        $a = P::arrivals([['id' => 1, 'minute' => 480, 'late' => false], ['id' => 2, 'minute' => 545, 'late' => true], ['id' => 3, 'minute' => 482, 'late' => false]]);
        $this->assertSame(['08:00', '08:30', '09:00'], array_column($a, 'label'));
        $this->assertSame([1, 3], $a[0]['on_time']);
        $this->assertSame([], $a[1]['on_time'] + $a[1]['late'], 'an empty bar is kept');
        $this->assertSame([2], $a[2]['late']);
        $this->assertSame([], P::arrivals([]));
    }

    public function testArrivalsKeepTheBusiestWindowAndFoldBothEnds(): void
    {
        // A morning crowd and a night shift (review 3.31.195): the morning stays readable, the night folds into one 'after' bar.
        $rows = [];
        foreach ([480, 490, 500, 510, 520, 530, 540] as $i => $m) $rows[] = ['id' => $i + 1, 'minute' => $m, 'late' => false];
        foreach ([1310, 1320, 1330] as $i => $m) $rows[] = ['id' => 100 + $i, 'minute' => $m, 'late' => true];
        $a = P::arrivals($rows);
        $this->assertLessThanOrEqual(P::MAX_BARS, count($a));
        $this->assertSame('08:00', $a[0]['label']);
        $this->assertNull($a[0]['edge']);
        $last = $a[count($a) - 1];
        $this->assertSame('after', $last['edge']);
        $this->assertSame([100, 101, 102], $last['late']);

        // One early outlier before a crowd: it folds into 'before'.
        $rows = [['id' => 1, 'minute' => 0, 'late' => false]];
        foreach (range(0, 9) as $i) $rows[] = ['id' => 10 + $i, 'minute' => 480 + $i * 10, 'late' => false];
        $a = P::arrivals($rows);
        $this->assertSame('before', $a[0]['edge']);
        $this->assertSame([1], $a[0]['on_time']);
        $this->assertLessThanOrEqual(P::MAX_BARS, count($a));
        $all = [];
        foreach ($a as $bar) $all = array_merge($all, $bar['on_time'], $bar['late']);
        $this->assertCount(11, $all, 'nobody is lost by folding');
    }

    public function testHeatHidesEmptyRowsAndLevelsCells(): void
    {
        $h = P::heat(['2026-12-13' => ['Office' => 9, 'WFH' => 11], '2026-12-14' => ['Office' => 10, 'WFH' => 0, 'Leave' => 2]]);
        $this->assertSame(['Office', 'WFH', 'Leave'], $h['rows']);
        $this->assertContains('Business Trip', $h['zero']);
        $this->assertSame(11, $h['max']);
        $this->assertSame(4, $h['level']['2026-12-13']['WFH']);
        $this->assertSame(0, $h['level']['2026-12-14']['WFH']);
        $this->assertSame(1, $h['level']['2026-12-14']['Leave']);
        $this->assertSame(['2026-12-13' => 20, '2026-12-14' => 12], $h['day_total']);
        $this->assertSame(['Office' => 19, 'WFH' => 11, 'Leave' => 2], $h['row_total']);
    }

    public function testDaysOffAndFoldZeros(): void
    {
        $this->assertSame([5, 6], P::daysOff([0, 1, 2, 3, 4]));
        $this->assertSame([], P::daysOff(['0', '1', '2', '3', '4', '5', '6']));
        $this->assertSame(['shown' => ['Late' => 3], 'zero' => ['Absent']], P::foldZeros(['Absent' => 0, 'Late' => 3]));
    }
}
