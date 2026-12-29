<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Attendance\EarlySignIn as E;
use WorkforceOne\Reports\DayMetrics as M;

/** Signing in before the shift (3.31.225, docs/tasks/early-sign-in.md). */
final class EarlySignInTest extends TestCase
{
    private const D = '2026-12-29';

    private static function at(string $hm, int $day = 0): int { return (int) strtotime(self::D . ' ' . $hm . ':00') + $day * 86400; }

    /** @param array<int,array{0:string,1:string}> $w @return list<array{0:int,1:int}> */
    private static function before(array $w, string $start = '09:00', string $end = '17:00'): array
    {
        $s = self::at($start); $e = self::at($end); if ($e <= $s) $e += 86400;
        return E::before(self::D, $s, $e, array_map(static function ($x) { return ['start' => $x[0], 'end' => $x[1]]; }, $w));
    }

    private static function opens(int $minutes, array $w = [], string $start = '09:00', string $end = '17:00'): string
    {
        return gmdate('H:i', E::opens(self::at($start), $minutes, self::before($w, $start, $end)));
    }

    public function testTheMinutesAreKeptInBounds(): void
    {
        $this->assertSame([0, 0, 30, 180, 0, 0], [E::minutes(null), E::minutes(-5), E::minutes('30'), E::minutes(999), E::minutes('x'), E::minutes(['30'])]);
    }

    public function testWhenTheButtonOpens(): void
    {
        $this->assertSame('09:00', self::opens(0), 'nothing set: with the shift, as before');
        $this->assertSame('08:30', self::opens(30));
        $this->assertSame('00:00', self::opens(30, [], '00:15', '08:00'), 'never on the day before');
        $this->assertSame('21:45', self::opens(15, [], '22:00', '06:00'));
    }

    public function testApprovedOvertimeOpensItOnlyWhenItReachesTheShift(): void
    {
        $this->assertSame('07:00', self::opens(0, [['07:00', '09:00']]));
        $this->assertSame('09:00', self::opens(0, [['05:00', '06:00']]), 'a gap: it could not be worked with one Sign In a day');
        $this->assertSame('09:00', self::opens(0, [['07:00', '08:30']]));
        $this->assertSame('07:00', self::opens(30, [['07:00', '08:30']]), 'it reaches the moment the shift opens');
        $this->assertSame('06:00', self::opens(0, [['06:00', '07:30'], ['07:30', '09:00']]));
        $this->assertSame('07:30', self::opens(0, [['05:00', '07:00'], ['07:30', '09:00']]));
        $this->assertSame('05:00', self::opens(0, [['05:00', '09:00'], ['06:00', '07:00']]), 'one inside another');
        $this->assertSame('09:00', self::opens(0, [['17:00', '19:00']]), 'after the shift');
        $this->assertSame('20:00', self::opens(0, [['20:00', '22:00']], '22:00', '06:00'));
        $this->assertSame('22:00', self::opens(0, [['06:00', '08:00']], '22:00', '06:00'), 'the morning after a night shift');
        $this->assertSame([[self::at('06:00'), self::at('09:00')]], self::before([['07:30', '09:00'], ['06:00', '07:30'], ['17:00', '18:00']]), 'windows that touch are one, to read and to count');
    }

    public function testFromWhenItCounts(): void
    {
        $f = static function (string $in, array $w) { return gmdate('H:i', E::countsFrom(self::at($in), self::at('09:00'), self::before($w))); };
        $this->assertSame('09:00', $f('08:41', []));
        $this->assertSame('08:05', $f('08:05', [['08:00', '09:00']]));
        $this->assertSame('09:00', $f('08:45', [['07:00', '08:30']]), 'that overtime is over');
        $this->assertSame('08:30', $f('08:05', [['08:30', '09:00']]), 'not begun yet');
        $this->assertSame('09:12', $f('09:12', []));
    }

    private static function hours(string $in, string $out, array $w = [], string $start = '09:00', string $end = '17:00', int $outDay = 0): int
    {
        return intdiv(E::seconds(E::counted(self::at($in), self::at($out, $outDay), self::at($start), self::before($w, $start, $end))), 60);
    }

    public function testWhatCounts(): void
    {
        $this->assertSame(480, self::hours('08:41', '17:00'), 'from the start of the shift');
        $this->assertSame(470, self::hours('09:10', '17:00'), 'late: from the Sign In');
        $this->assertSame(600, self::hours('07:00', '17:00', [['07:00', '09:00']]), 'overtime counts');
        $this->assertSame(596, self::hours('07:04', '17:00', [['07:00', '09:00']]), 'from the Sign In, not from its start');
        $this->assertSame(570, self::hours('07:00', '17:00', [['07:00', '08:30']]), 'the half hour between them does not');
        $this->assertSame(60, self::hours('07:00', '08:00', [['07:00', '09:00']]), 'gone before the shift');
        $this->assertSame(0, self::hours('08:40', '08:50'));
        $this->assertSame(600, self::hours('07:00', '17:00', [['07:00', '09:00'], ['08:00', '09:00']]), 'nothing twice');
        $this->assertSame(480, self::hours('21:50', '06:00', [], '22:00', '06:00', 1));
        $this->assertSame(600, self::hours('20:00', '06:00', [['20:00', '22:00']], '22:00', '06:00', 1));
    }

    public function testBreaksOutsideTheTimeThatCountsTakeNothingOff(): void
    {
        $c = E::counted(self::at('08:30'), self::at('17:00'), self::at('09:00'), []);
        $this->assertSame(0, E::breakMinutes([[self::at('08:35'), self::at('08:50'), 15]], $c));
        $this->assertSame(10, E::breakMinutes([[self::at('08:50'), self::at('09:10'), 20]], $c));
        $this->assertSame(31, E::breakMinutes([[self::at('13:00'), self::at('13:30'), 31]], $c), 'inside it: the minutes recorded, as before');
    }

    private static function day(array $over): array
    {
        return array_merge(['date' => self::D, 'today' => '2026-12-31', 'now' => '2026-12-31 10:00:00', 'holiday' => null, 'planned' => 'Office', 'rule' => 'attendance', 'requires_sign_in' => true,
            'shift_start' => '09:00', 'shift_end' => '17:00', 'normal_until' => '11:00', 'grace' => 10, 'overnight' => false, 'break_allowance' => 0,
            'first_in' => self::D . ' 08:41:00', 'first_in_legacy_late' => false, 'last_out' => self::D . ' 17:00:00', 'break_minutes' => 0], $over);
    }

    public function testADayInTheReports(): void
    {
        $was = M::compute(self::day([]));
        $this->assertSame([499, 'Present'], [$was['net_minutes'], $was['result']], 'a shift that does not open early counts as it always did');
        $this->assertArrayNotHasKey('counted_from', $was);
        $m = M::compute(self::day(['from_start' => true]));
        $this->assertSame([480, 'Present', 0, 0, '09:00'], [$m['net_minutes'], $m['result'], $m['late_minutes'], $m['early_minutes'], $m['counted_from']]);
        $m = M::compute(self::day(['from_start' => true, 'first_in' => self::D . ' 07:00:00', 'windows' => [['start' => '07:00', 'end' => '09:00']]]));
        $this->assertSame(600, $m['net_minutes']);
        $this->assertArrayNotHasKey('counted_from', $m, 'it counts from the Sign In');
        $m = M::compute(self::day(['from_start' => true, 'holiday' => 'Feast']));
        $this->assertSame(499, $m['net_minutes'], 'a holiday has no shift');
        $m = M::compute(self::day(['from_start' => true, 'break_minutes' => 35, 'breaks' => [[self::at('08:42'), self::at('08:52'), 10], [self::at('13:00'), self::at('13:25'), 25]]]));
        $this->assertSame([25, 455], [$m['break_minutes'], $m['net_minutes']]);
        $m = M::compute(self::day(['from_start' => true, 'last_out' => null]));
        $this->assertSame([0, '09:00'], [$m['net_minutes'], $m['counted_from']]);
    }

    public function testGoneBeforeTheShiftStarted(): void
    {
        $out = ['first_in' => self::D . ' 07:00:00', 'last_out' => self::D . ' 08:00:00'];
        $this->assertSame(540, M::compute(self::day($out))['early_minutes'], 'as before while nothing opens early');
        $this->assertSame(480, M::compute(self::day($out + ['cap_early' => true]))['early_minutes'], 'the whole shift, not more');
        $w = [['start' => '07:00', 'end' => '09:00']];
        $this->assertSame(120, M::overtime(self::D, '09:00', '17:00', $out['first_in'], $out['last_out'], $w)['actual'], 'as before');
        $this->assertSame(60, M::overtime(self::D, '09:00', '17:00', $out['first_in'], $out['last_out'], $w, true)['actual'], 'the hour that was worked');
        $this->assertSame(120, M::overtime(self::D, '09:00', '17:00', $out['first_in'], null, $w, true)['actual'], 'no Sign Out yet');
    }
}
