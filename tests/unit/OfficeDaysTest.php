<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Reports\OfficeDays as O;

/** The office days report (3.31.220): the owner's rule, as he tried it in docs/mockups/office-days. Behaviour: tests/e2e_office_days.py. */
final class OfficeDaysTest extends TestCase
{
    private const SUN_THU = [0, 1, 2, 3, 4];
    private const RULE = ['need' => 2, 'weeks' => 4, 'free' => true];
    private const TODAY = '2026-12-25';

    /**
     * Weeks as in the mockup: "1 3.12" = came on Monday, and on Wednesday 12 minutes late; "V" a week of leave; "-" nobody planned it;
     * "a2" two days away at the end of the week. Days are 0 (Sunday) to 4.
     * @param string[] $spec
     */
    private function run1(array $spec, array $rule = self::RULE, string $first = '2026-11-01', string $today = self::TODAY, array $before = [], string $joined = ''): array
    {
        $last = gmdate('Y-m-d', strtotime($first . ' 12:00 UTC') + (count($spec) * 7 - 3) * 86400);
        $weeks = O::weeks($first, $last, $today, self::SUN_THU);
        $this->assertCount(count($spec), $weeks);
        $days = [];
        foreach ($spec as $i => $w) {
            foreach ($weeks[$i]['days'] as $j => $d) $days[$d] = ['kind' => $w === 'V' ? O::AWAY : ($w === '-' ? O::NONE : O::OUT), 'late' => null];
            if ($w === 'V' || $w === '-') continue;
            foreach (array_filter(explode(' ', $w), 'strlen') as $x) {
                if ($x[0] === 'a') { for ($k = 0; $k < (int) substr($x, 1); $k++) $days[$weeks[$i]['days'][4 - $k]] = ['kind' => O::AWAY, 'late' => null]; continue; }
                [$d, $m] = array_pad(explode('.', $x), 2, null);
                $days[$weeks[$i]['days'][(int) $d]] = ['kind' => O::CAME, 'late' => $m === null ? null : (int) $m];
            }
        }
        return O::person($weeks, $days, $rule, $before, $joined, $today);
    }

    private function debts(array $r): array
    {
        return array_map(function ($x) { return $x['date'] . ' ' . $x['reason'] . ($x['paid'] ? ' paid ' . $x['paid'] : ($x['over'] ? ' over' : ' ' . $x['left'])); }, $r['debts']);
    }

    public function testTheWeeksOfAPeriod(): void
    {
        $w = O::weeks('2026-12-02', '2026-12-24', self::TODAY, self::SUN_THU);
        $this->assertSame(['2026-11-29', '2026-12-06', '2026-12-13', '2026-12-20'], array_column($w, 'start'), 'from the middle of a week: from its start');
        $this->assertSame(['2026-12-20', '2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24'], $w[3]['days']);
        $this->assertCount(3, O::weeks('2026-12-02', '2026-12-23', self::TODAY, self::SUN_THU), 'a week not wholly in the period is left out');
        $this->assertCount(3, O::weeks('2026-12-02', '2026-12-31', '2026-12-24', self::SUN_THU), 'its last day is not over yet');
        $this->assertCount(4, O::weeks('2026-12-02', '2026-12-31', '2026-12-25', self::SUN_THU));
        $this->assertSame('2026-12-26', O::weeks('2026-12-20', '2026-12-31', '2026-12-31', [0, 1, 2, 3, 4, 6])[0]['end'], 'a working Saturday belongs to the week before');
        $this->assertSame([], O::weeks('2026-12-20', '2026-12-31', self::TODAY, []));
        $this->assertSame([], O::weeks('2027-01-10', '2027-02-10', self::TODAY, self::SUN_THU));
        $this->assertCount(O::MAX_WEEKS + 1, O::weeks('2020-01-01', '2026-01-01', self::TODAY, self::SUN_THU), 'stops one past the limit');
    }

    public function testWhatADayIs(): void
    {
        $k = function ($planned, $rule, $in = '', $holiday = '') { return O::kind(['planned' => $planned, 'rule' => $rule, 'holiday' => $holiday, 'sign_in' => $in], ['Office', 'Branch']); };
        $this->assertSame(O::CAME, $k('Office', 'attendance', '09:00'));
        $this->assertSame(O::CAME, $k('Branch', 'attendance', '09:00'));
        $this->assertSame(O::CAME, $k('Office', 'attendance', '09:00', 'Eid'), 'came on a holiday');
        $this->assertSame(O::OUT, $k('Office', 'attendance'));
        $this->assertSame(O::OUT, $k('WFH', 'attendance', '09:00'));
        $this->assertSame(O::OUT, $k('Absent', null));
        $this->assertSame(O::AWAY, $k('Office', 'attendance', '', 'Eid'));
        $this->assertSame(O::AWAY, $k('Not Set', null, '', 'Eid'));
        $this->assertSame(O::AWAY, $k('Vacation', 'leave'));
        $this->assertSame(O::AWAY, $k('Leave', null));
        $this->assertSame(O::AWAY, $k('Business Trip', 'business_trip'));
        $this->assertSame(O::AWAY, $k('Training Course', 'business_trip', '09:00'));
        $this->assertSame(O::NONE, $k('Not Set', null));
        $this->assertSame(O::NONE, $k('Not Set', null, '09:00'), 'a Sign In on a day nobody planned');
    }

    public function testThePeopleOfTheMockup(): void
    {
        $r = $this->run1(['1 3', '2', '0 3', '1 4', '2.12 4', '1 3', '0 2.25', '1 3']);
        $this->assertSame(['2026-11-12 short over', '2026-12-15 late 20'], $this->debts($r), 'Ahmed: the first late day of December is let go');
        $this->assertSame([2, 1, '2026-11-12', 20, 'both', 15, 16], [$r['owes'], $r['over'], $r['since'], $r['left'], $r['reason'], $r['came'], $r['asked']]);
        $this->assertSame([['date' => '2026-12-01', 'minutes' => 12]], $r['free']);
        $this->assertSame(['2026-12-03 short 6'], $this->debts($this->run1(['0 2', '1 3', '1 3', '0 2', '3', '1 2', '0 4', '1 3'])), 'Mona');
        $r = $this->run1(['1 2', '0 3', '2 4', '1 3', '', 'V', '0 1 3', '2 4']);
        $this->assertSame(['2026-12-03 short paid 2026-12-13', '2026-12-03 short 13'], $this->debts($r), 'Youssef: a week on leave gave a week more');
        $this->assertSame([1, 14], [$r['made'], $r['asked']]);
        $this->assertSame(['2026-11-26 short paid 2026-12-13', '2026-12-21 late 27'], $this->debts($this->run1(['0 1', '2 3', '1 4', '3', '2.9 3', '1 3', '0 2 4', '1.18 3'])), 'Karim');
        $this->assertSame(0, $this->run1(['0 1', '2 4', '1 3', '0 2', '1 4', '2 3', '0 1 4', '1 2'])['owes'], 'Omar: a third day is not kept');
    }

    public function testLeaveHolidaysAndTripsLowerWhatIsAsked(): void
    {
        foreach ([[1, 2], [2, 1], [3, 1], [4, 0], [5, 0]] as [$away, $asked]) $this->assertSame($asked, $this->run1(["a$away"])['asked'], "away $away of 5");
        $this->assertSame(1, $this->run1(['a2'])['owes']);
        $this->assertSame(0, $this->run1(['a2 0'])['owes']);
        $this->assertSame(4, $this->run1(['a1'], ['need' => 5] + self::RULE)['asked']);
    }

    public function testAnExtraDayPaysTheOldestAndNothingIsKept(): void
    {
        $this->assertSame(['2026-11-05 short paid 2026-11-15', '2026-11-12 short 21'], $this->debts($this->run1(['1', '1', '0 1 2'], self::RULE, '2026-11-01', '2026-12-04')));
        $this->assertSame(['2026-11-12 short 27'], $this->debts($this->run1(['0 1 2 3', '1'], self::RULE, '2026-11-01', '2026-11-13')), 'days ahead count for nothing');
        $r = $this->run1(['0.5', '1.20 2 3'], self::RULE, '2026-11-01', '2026-11-13');
        $this->assertSame(['2026-11-05 short paid 2026-11-08', '2026-11-09 late 27'], $this->debts($r), 'the first of the month let go; one extra day pays the older');
        $this->assertSame(['2026-11-10 late paid 2026-11-08'], $this->debts($this->run1(['0 1', '2.20 3 4'], ['free' => false] + self::RULE)), 'made up in the same week');
        $this->assertSame(['2026-11-05 late 27', '2026-11-05 short 27'], $this->debts($this->run1(['4.9'], ['free' => false] + self::RULE, '2026-11-01', '2026-11-06')), 'on the same day the late one first');
    }

    public function testTheFirstLateDayOfAMonth(): void
    {
        $r = $this->run1(['0.5 1.6', '0.7 1', '0 1', '0 1', '0.8 2.9', '0 1'], self::RULE);
        $this->assertSame(['2026-11-01', '2026-12-01'], array_column($r['free'], 'date'), 'one a month, whatever the week');
        $this->assertSame(['2026-11-02', '2026-11-08', '2026-11-29'], array_column($r['debts'], 'date'));
        $this->assertCount(1, $this->run1(['0.5 1'], self::RULE, '2026-11-01', self::TODAY, ['2026-11' => true])['debts'], 'late earlier in the month, before the period');
        $this->assertCount(0, $this->run1(['0.5 1'], self::RULE, '2026-11-01', self::TODAY, ['2025-11' => true])['debts'], 'another year');
    }

    public function testTheDeadline(): void
    {
        $spec = ['1', '0 1', '0 1', '0 1', '0 1'];
        $r = $this->run1(array_slice($spec, 0, 4), self::RULE, '2026-11-01', '2026-11-27');
        $this->assertSame(['2026-11-05 short 6'], $this->debts($r), 'the last working day of the 4th week after');
        $this->assertSame('2026-12-03', $r['debts'][0]['due']);
        $this->assertSame(['2026-11-05 short over'], $this->debts($this->run1($spec, self::RULE, '2026-11-01', '2026-12-04')), 'that week is over');
        $this->assertSame(['2026-11-05 short paid 2026-11-29'], $this->debts($this->run1(array_merge(array_slice($spec, 0, 4), ['0 1 2']), self::RULE, '2026-11-01', '2026-12-04')), 'made up in the last week');
        $this->assertSame(['2026-11-05 short 7'], $this->debts($this->run1(['1', '0 1', 'V', '0 1', '0 1'], self::RULE, '2026-11-01', '2026-12-25')), 'a week on leave: one week more; in a past period counted from its end');
        $this->assertSame(['2026-11-05 short over'], $this->debts($this->run1(['1', '0 1', '0 1', '0 1', '0 1', 'V'], self::RULE)), 'leave after the time is over changes nothing');
        $this->assertSame('2026-11-12', $this->run1(['1'], ['weeks' => 1] + self::RULE)['debts'][0]['due']);
    }

    public function testAWeekNobodyPlannedAndSomeoneNew(): void
    {
        $r = $this->run1(['0 1', '-', '0']);
        $this->assertSame([1, 1, 4], [$r['no_plan'], $r['owes'], $r['asked']]);
        $this->assertTrue($r['weeks'][1]['no_plan']);
        $this->assertSame(0, $this->run1(['0'], ['need' => 0] + self::RULE)['owes'], 'nothing is asked of them');
        $this->assertSame([], $this->run1(['0.30 1.30'], ['need' => 0] + self::RULE)['debts'], 'nor owed for being late');
        $r = $this->run1(['', '', '3 4'], self::RULE, '2026-11-01', self::TODAY, [], '2026-11-17');
        $this->assertSame([0, 1, 0], [$r['owes'], $r['asked'], $r['no_plan']], 'joined on a Tuesday: 3 of 5 days, 1 asked');
        $this->assertTrue($r['weeks'][0]['before']);
    }

    public function testNothingPlannedInAPlannedWeekIsADayNotCome(): void
    {
        $weeks = O::weeks('2026-11-01', '2026-11-05', self::TODAY, self::SUN_THU);
        $r = O::person($weeks, ['2026-11-01' => ['kind' => O::CAME, 'late' => null]], self::RULE, [], '', self::TODAY);
        $this->assertSame([1, 1, 0], [$r['came'], $r['owes'], $r['no_plan']]);
        $r = O::person($weeks, ['2026-11-01' => ['kind' => O::AWAY, 'late' => null]], self::RULE, [], '', self::TODAY);
        $this->assertSame([0, 1], [$r['owes'], $r['no_plan']], 'a holiday alone is no plan');
    }

    public function testTheOrderAndTheForm(): void
    {
        $p = function ($name, $over, $owes, $left) { return compact('name', 'over', 'owes', 'left'); };
        $l = [$p('d', 0, 0, null), $p('c', 0, 1, 9), $p('b', 0, 1, 2), $p('a', 1, 1, null), $p('e', 0, 2, 9), $p('f', 0, 0, null)];
        usort($l, [O::class, 'order']);
        $this->assertSame(['a', 'b', 'e', 'c', 'd', 'f'], array_column($l, 'name'));
        $this->assertSame([3, 2, 2, 2, 12, 4], [O::number('3', O::NEED), O::number('9', O::NEED), O::number('x', O::NEED), O::number(null, O::NEED), O::number(12, O::WEEKS), O::number('', O::WEEKS)]);
    }

    public function testAPeriodThatBeginsOnTheWeekend(): void
    {
        $starts = function ($from, $days = self::SUN_THU) { return array_column(O::weeks($from, '2026-11-26', self::TODAY, $days), 'start'); };
        $this->assertSame(['2026-11-08', '2026-11-15', '2026-11-22'], $starts('2026-11-06'), 'Friday: nothing of the week before is in the period');
        $this->assertSame(['2026-11-08', '2026-11-15', '2026-11-22'], $starts('2026-11-07'), 'Saturday');
        $this->assertSame('2026-11-01', $starts('2026-11-05')[0], 'its last working day is');
        $this->assertSame('2026-11-09', $starts('2026-11-07', [1, 2, 3, 4, 5])[0], 'Monday to Friday, from a Saturday');
        $this->assertSame([], O::weeks('2026-11-06', '2026-11-07', self::TODAY, self::SUN_THU));
    }

    public function testComingOnAHoliday(): void
    {
        $weeks = O::weeks('2026-11-01', '2026-11-12', self::TODAY, self::SUN_THU);
        $days = ['2026-11-01' => ['kind' => O::CAME, 'late' => null], '2026-11-08' => ['kind' => O::CAME, 'late' => null, 'off' => true], '2026-11-09' => ['kind' => O::AWAY, 'late' => null], '2026-11-10' => ['kind' => O::CAME, 'late' => null]];
        foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-11', '2026-11-12'] as $d) $days[$d] = ['kind' => O::OUT, 'late' => null];
        $r = O::person($weeks, $days, self::RULE, [], '', self::TODAY);
        $this->assertSame([3, 3, 0, 1], [$r['came'], $r['asked'], $r['owes'], $r['made']], 'two holidays leave one day asked; the holiday they came on is the extra one');
    }

    public function testNoMoreDaysThanTheWeekHas(): void
    {
        $weeks = O::weeks('2026-11-01', '2026-11-04', self::TODAY, [0, 1, 2, 3]);
        $days = array_fill_keys($weeks[0]['days'], ['kind' => O::CAME, 'late' => null]);
        $this->assertSame([4, 0], [($r = O::person($weeks, $days, ['need' => 5] + self::RULE, [], '', self::TODAY))['asked'], $r['owes']]);
    }

    public function testThePastPeriod(): void
    {
        $this->assertSame(['2026-11-05', '2026-11-12', '2026-11-05'], [O::asOf('2026-11-05', '2026-11-04'), O::asOf('2026-11-05', '2026-11-12'), O::asOf('2026-11-05', '2026-11-13')]);
    }

    /** What a saved result keeps (3.31.221): the row comes back from JSON the same, null and 0 apart, and the totals are of whoever is shown. */
    public function testASavedPersonComesBackTheSame(): void
    {
        $a = $this->run1(['0.47 1', '1', '0 1 2'], ['free' => false] + self::RULE) + ['name' => 'أحمد "=1+1"', 'own' => 0];
        $b = $this->run1(['0 1'], self::RULE, '2026-11-01', '2026-12-03') + ['name' => 'B', 'own' => null];
        foreach ([$a, $b] as $x) $this->assertSame($x, json_decode((string) json_encode($x), true));
        $this->assertSame(['people' => 2, 'owe' => 1, 'over' => $a['over'] ? 1 : 0, 'made' => $a['made'], 'no_plan' => 0], O::totals([$a, $b]));
        $this->assertSame(['people' => 0, 'owe' => 0, 'over' => 0, 'made' => 0, 'no_plan' => 0], O::totals([]));
    }
}
