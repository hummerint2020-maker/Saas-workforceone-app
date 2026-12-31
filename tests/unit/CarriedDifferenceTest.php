<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Payroll\CarriedDifference as C;
use WorkforceOne\Payroll\PayRules;

/** Which adjustments a month takes back when it is reopened (3.31.231, docs/tasks/money-atomic.md §11). On a site: tests/e2e_payroll_carry.py. */
final class CarriedDifferenceTest extends TestCase
{
    private function row(string $reason, string $month = '2026-11', int $employee = 7, int $id = 1): object
    {
        return (object) ['id' => $id, 'employee_id' => $employee, 'month' => $month, 'kind' => 'bonus', 'reason' => $reason];
    }

    private function correction(int $id = 12, string $date = '2026-10-05', ?string $note = '2026-11 +300.00', int $employee = 7): object
    {
        return (object) ['id' => $id, 'employee_id' => $employee, 'work_date' => $date, 'payroll_note' => $note];
    }

    public function test_the_words_of_the_rows_already_on_sites(): void
    {
        $this->assertSame('Attendance correction #12 for 2026-10-05 (closed month 2026-10)', C::reason(12, '2026-10-05'));
        $this->assertSame(0, strpos(C::reason(1, '2026-10-05'), C::BEGINS));
    }

    public function test_what_was_carried_from_the_month_is_taken_back(): void
    {
        $a = $this->row(C::reason(12, '2026-10-05'), '2026-12', 7, 1);
        $b = $this->row(C::reason(13, '2026-10-05'), '2026-11', 7, 2);
        $m = C::match([$a, $b], [$this->correction(), $this->correction(13)], '2026-10');
        $this->assertSame([$a, $b], $m['remove']);
        $this->assertSame(['2026-11', '2026-12'], $m['months']);
        $this->assertSame([], $m['check']);
    }

    public function test_nothing_else_is(): void
    {
        $r = C::reason(12, '2026-10-05');
        foreach ([
            'another month' => [$this->row(C::reason(12, '2026-09-05')), $this->correction(12, '2026-09-05')],
            'another employee' => [$this->row($r, '2026-11', 8), $this->correction()],
            'another date' => [$this->row(C::reason(12, '2026-10-06')), $this->correction()],
            'another number' => [$this->row(C::reason(14, '2026-10-05')), $this->correction()],
            'more words' => [$this->row($r . ' paid'), $this->correction()],
            'words of their own' => [$this->row('Correction of 5 October'), $this->correction()],
            'the month in brackets is another' => [$this->row('Attendance correction #12 for 2026-10-05 (closed month 2026-09)'), $this->correction()],
            'in the month itself' => [$this->row($r, '2026-10'), $this->correction()],
        ] as $what => [$row, $correction]) {
            $correction->payroll_note = null;
            $m = C::match([$row], [$correction], '2026-10');
            $this->assertSame([], $m['remove'], $what);
            $this->assertSame([], $m['months'], $what);
            // Worded like one of this month and none of the plugin's: somebody looks at it.
            $like = strpos($row->reason, C::BEGINS) === 0 && strpos($row->reason, ' for 2026-10') !== false && $row->month > '2026-10';
            $this->assertSame($like ? [$row] : [], $m['left'], $what);
        }
        $m = C::match([$this->row($r)], [], '2026-10');
        $this->assertSame([[], 1], [$m['remove'], count($m['left'])], 'its correction is not an approved one');
        $m = C::match([$this->row($r . ' by hand')], [$this->correction(12, '2026-10-05', 'NOT CARRIED: x')], '2026-10');
        $this->assertSame([1, 0], [count($m['check']), count($m['left'])], 'said once');
    }

    public function test_a_difference_said_and_not_found_is_to_be_looked_at(): void
    {
        $said = $this->correction(12);
        $not = $this->correction(13, '2026-10-06', 'NOT CARRIED: 2026-11 +300.00');
        $none = $this->correction(14, '2026-10-07', null);
        $this->assertSame([$said, $not], C::match([], [$said, $not, $none], '2026-10')['check']);
        $this->assertSame([$not], C::match([$this->row(C::reason(12, '2026-10-05'))], [$said, $not, $none], '2026-10')['check']);
    }

    public function test_months_of_a_link(): void
    {
        $this->assertSame(['2026-11', '2027-01'], C::months('2026-11,2027-01,2026-13,<b>,2026-11,x2026-12,' . "2026-12\n"));
        $this->assertSame([], C::months(''));
        $this->assertNotSame('', PayRules::message('carried_closed'));
    }
}
