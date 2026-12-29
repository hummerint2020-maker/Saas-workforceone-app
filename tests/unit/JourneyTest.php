<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Journey\JourneyRules as J;

/** The employee journey's rules (3.31.222, docs/tasks/employee-journey.md). Behaviour: tests/e2e_journey.py. */
final class JourneyTest extends TestCase
{
    private const SUN_THU = [0, 1, 2, 3, 4];

    public function testDaysAreCountedInWorkingDays(): void
    {
        // Sunday 3 January 2027.
        $due = function (int $n, array $off = [], string $floor = '') { return J::due('2027-01-03', $n, $floor, self::SUN_THU, $off); };
        $this->assertSame('2027-01-03', $due(0));
        $this->assertSame('2027-01-04', $due(1));
        $this->assertSame('2027-01-10', $due(5));       // over a weekend
        $this->assertSame('2026-12-31', $due(-1));      // the Thursday before
        $this->assertSame('2026-12-29', $due(-3));
        $this->assertSame('2026-12-30', $due(-1, ['2026-12-31' => 'Holiday']));
        $this->assertSame('2027-01-05', $due(1, ['2027-01-04' => '']));   // a holiday without a name is one too
        $this->assertSame('2026-12-30', $due(-3, [], '2026-12-30'));       // nothing is due before the floor
        $this->assertSame('2027-01-04', $due(1, [], '2026-12-30'));
        // The first day itself, also on a Friday.
        $this->assertSame('2027-01-01', J::due('2027-01-01', 0, '', self::SUN_THU, []));
        // No working days set: plain days. A calendar without one working day ends all the same.
        $this->assertSame('2027-01-08', J::due('2027-01-03', 5, '', [], []));
        $all = [];
        for ($i = -700; $i < 700; $i++) $all[J::addDays('2027-01-03', $i)] = '';
        $this->assertGreaterThan('2027-01-03', J::due('2027-01-03', 3, '', self::SUN_THU, $all));
        $this->assertSame(J::due('2027-01-03', 60, '', self::SUN_THU, []), J::due('2027-01-03', 900, '', self::SUN_THU, []));
    }

    public function testWhen(): void
    {
        $w = function (string $d) { return J::when($d, '2026-12-27'); };
        $this->assertSame(['late', 'today', 'soon', 'soon', 'later'], array_map($w, ['2026-12-26', '2026-12-27', '2026-12-28', '2027-01-10', '2027-01-11']));
        $this->assertSame('before', J::station('2026-12-28', '2026-12-27'));
        $this->assertSame('week', J::station('2026-12-27', '2026-12-27'));
    }

    public function testRemindersComeOnTheDayAndTwoWorkingDaysLater(): void
    {
        $s = function (string $today, ?string $was = null, int $stage = 0) { return J::stage('2026-12-30', $today, $was, $stage, self::SUN_THU, []); };   // a Wednesday
        $this->assertSame(0, $s('2026-12-29'));
        $this->assertSame(1, $s('2026-12-30'));
        $this->assertSame(0, $s('2026-12-30', '2026-12-30', 1));
        $this->assertSame(0, $s('2026-12-31', '2026-12-30', 1));
        $this->assertSame(0, $s('2027-01-02', '2026-12-30', 1));   // the weekend is not counted
        $this->assertSame(2, $s('2027-01-03', '2026-12-30', 1));
        $this->assertSame(0, $s('2027-02-03', '2026-12-30', 2));   // then silence
        $this->assertSame(2, $s('2027-01-20'));                    // the site was asleep: the latest one only
        $this->assertSame(1, $s('2026-12-31', '2026-12-20', 2));   // the day moved: again from the start
    }

    /** @param array<string,mixed> $f @return array<string,mixed> */
    private function facts(array $f = []): array
    {
        return $f + ['groups' => ['hr' => [1, 2], 'it' => [5], 'payroll' => []], 'manager' => 7, 'manager_ok' => true, 'substitute' => 0, 'employee' => 9, 'employee_ok' => true];
    }

    public function testWhoOwesAStep(): void
    {
        $this->assertSame(['to' => [1, 2], 'as' => 'hr', 'why' => ''], J::owes('hr', $this->facts()));
        $this->assertSame(['to' => [5], 'as' => 'it', 'why' => ''], J::owes('it', $this->facts()));
        $this->assertSame(['to' => [1, 2], 'as' => 'hr', 'why' => 'group'], J::owes('payroll', $this->facts()));
        $this->assertSame(['to' => [7], 'as' => 'manager', 'why' => ''], J::owes('manager', $this->facts()));
        $this->assertSame([7, 8], J::owes('manager', $this->facts(['substitute' => 8]))['to']);
        $this->assertSame([8], J::owes('manager', $this->facts(['manager_ok' => false, 'substitute' => 8]))['to']);
        $this->assertSame(['to' => [1, 2], 'as' => 'hr', 'why' => 'manager'], J::owes('manager', $this->facts(['manager_ok' => false])));
        $this->assertSame('no_manager', J::owes('manager', $this->facts(['manager' => 0, 'manager_ok' => false]))['why']);
        $this->assertSame([9], J::owes('employee', $this->facts())['to']);
        $this->assertSame('no_account', J::owes('employee', $this->facts(['employee_ok' => false]))['why']);
        $this->assertSame('not_added', J::owes('employee', $this->facts(['employee' => 0, 'employee_ok' => false]))['why']);
        $this->assertSame([], J::owes('it', $this->facts(['groups' => []]))['to']);
    }

    public function testWhoHasNotHeardOfAStep(): void
    {
        $this->assertSame(['new' => [3, 5], 'fresh' => true, 'ids' => [3, 5]], J::untold([3, 5], null, '3'));                       // new, or its day moved
        $this->assertSame(['new' => [], 'fresh' => false, 'ids' => [3, 5]], J::untold([3, 5], '2026-12-27 10:00:00', '3,5'));
        $this->assertSame(['new' => [8], 'fresh' => false, 'ids' => [3, 5, 8]], J::untold([3, 8], '2026-12-27 10:00:00', '3,5'));   // one left IT, one came
        $this->assertSame(['new' => [8], 'fresh' => true, 'ids' => [8]], J::untold([8], '2026-12-27 10:00:00', '3,5'));       // other hands altogether
        $this->assertSame(['new' => [], 'fresh' => false, 'ids' => [3]], J::untold([], '2026-12-27 10:00:00', '3'));                // nobody there
        $this->assertSame(['new' => [], 'fresh' => false, 'ids' => []], J::untold([], null, ''));
    }

    public function testWhoSeesAndDoesWhat(): void
    {
        $road = ['manager' => 7, 'substitute' => 8, 'employee' => 9];
        $me = function (int $e, bool $hr = false, array $g = []) { return ['employee' => $e, 'hr' => $hr, 'groups' => $g]; };
        $this->assertSame(['hr'], J::roles($me(1, true, ['hr']), $road));
        $this->assertSame(['hr'], J::roles($me(0, true), $road));
        $this->assertSame(['manager'], J::roles($me(7), $road));
        $this->assertSame(['manager'], J::roles($me(8), $road));
        $this->assertSame(['it'], J::roles($me(5, false, ['it']), $road));
        $this->assertSame(['employee'], J::roles($me(9), $road));
        $this->assertSame([], J::roles($me(4), $road));
        $this->assertSame([], J::roles($me(0), ['manager' => 0, 'substitute' => 0, 'employee' => 0]));   // no employee is nobody's manager
        // Someone who decides for their own manager sees their own steps, not the manager's view of themselves.
        $this->assertSame(['employee'], J::roles($me(9), ['manager' => 7, 'substitute' => 9, 'employee' => 9]));

        $it = J::owes('it', $this->facts());
        foreach ([[['hr'], true], [['manager'], true], [['it'], true], [['payroll'], false], [['employee'], false]] as [$r, $sees]) $this->assertSame($sees, J::sees($r, 'it', $it, 3), implode($r));
        $this->assertTrue(J::ticks(['it'], '', $it, 5));
        $this->assertTrue(J::ticks(['hr'], '', $it, 1));
        $this->assertFalse(J::ticks(['manager'], '', $it, 7));                 // the manager sees IT's step, and cannot say it is done
        $this->assertFalse(J::ticks(['hr'], 'add_employee', $it, 1));          // only the real thing closes it
        $this->assertTrue(J::undoes(['it'], '', 50, 50));
        $this->assertFalse(J::undoes(['it'], '', 51, 50));
        $this->assertTrue(J::undoes(['hr'], '', 51, 50));
        $this->assertFalse(J::undoes(['hr'], 'add_employee', 50, 50));
        $this->assertFalse(J::undoes([], '', 0, 0));
    }

    public function testTheRoadEndsWhenAllIsDoneAndTheyAreHere(): void
    {
        $this->assertTrue(J::complete(0, true, '2027-01-03', '2027-01-03'));
        $this->assertFalse(J::complete(1, true, '2027-01-03', '2027-01-03'));
        $this->assertFalse(J::complete(0, false, '2027-01-03', '2027-01-03'));
        $this->assertFalse(J::complete(0, true, '2027-01-03', '2027-01-02'));
    }

    public function testWhatIsTyped(): void
    {
        $this->assertTrue(J::dayOk('2027-01-03', '2026-12-26'));
        foreach (['2026-11-24', '2027-12-28', '2027-02-30', '3/1/2027', ''] as $d) $this->assertFalse(J::dayOk($d, '2026-12-26'), $d);
        $this->assertSame([-3, 3, 0, 0], [J::offset('3', 'before'), J::offset('3', 'after'), J::offset('', 'on'), J::offset('0', 'before')]);
        foreach ([['61', 'before'], ['-2', 'after'], ['x', 'after'], ['2', 'sideways'], ['', 'before']] as [$n, $s]) $this->assertNull(J::offset($n, $s));
        $this->assertSame('a b', J::line(" a\n\t b ", 10));
        $this->assertSame('مرحب', J::line('مرحبا', 4));
        $people = [(object) ['id' => 3, 'name' => 'Mona  Adel'], (object) ['id' => 4, 'name' => 'Sara Omar'], (object) ['id' => 5, 'name' => 'Sara Omar'], (object) ['id' => 6, 'name' => 'منى عادل']];
        $this->assertSame([3, 6, -1, -1, -1], array_map(function ($t) use ($people) { return J::named($t, $people); }, [' mona adel ', 'منى عادل', 'Sara Omar', 'Mona', '']));
        $this->assertSame([5, 4, 3, -1, -1], [J::chosen('Sara Omar · #5', 5, $people), J::chosen('Sara Omar · #4', 4, $people), J::chosen('Mona Adel · #4', 4, $people),   // a name typed over another's number
            J::chosen('Sara Omar · #3', 3, $people), J::chosen('Nobody · #3', 3, $people)]);
        $this->assertSame(['department' => 0, 'people' => []], J::groups('x')['it']);
        $this->assertSame(['department' => 4, 'people' => [3, 5]], J::groups(['it' => ['department' => '4', 'people' => ['3', 3, -1, 'x', 5]]])['it']);
    }

    public function testOneMessageAPersonADay(): void
    {
        $d = J::digest([['stage' => 1, 'to' => [5], 'employee' => 9], ['stage' => 2, 'to' => [5], 'employee' => 9], ['stage' => 2, 'to' => [1, 2], 'employee' => 0], ['stage' => 1, 'to' => [9], 'employee' => 9]], [1, 2]);
        $this->assertSame(['own' => 0, 'due' => 1, 'late' => 1, 'others' => 0], $d[5]);
        $this->assertSame(['own' => 0, 'due' => 0, 'late' => 1, 'others' => 1], $d[1]);
        $this->assertSame(['own' => 1, 'due' => 0, 'late' => 0, 'others' => 0], $d[9]);
        $this->assertCount(4, $d);
        // Told of it a moment ago: not counted as late with someone else either.
        $this->assertSame([2], array_keys(J::digest([['stage' => 2, 'to' => [], 'just' => [1], 'employee' => 0]], [1, 2])));
    }

    /** The leaving (3.31.224): until they were told, only HR and the manager. */
    public function testLeavingWhoSees(): void
    {
        $me = function (int $e, bool $hr = false, array $g = [], int $u = 0) { return ['employee' => $e, 'hr' => $hr, 'groups' => $g, 'user' => $u]; };
        $road = ['manager' => 4, 'substitute' => 6, 'employee' => 9, 'user' => 90, 'kind' => 'leave', 'told' => false];
        $told = ['told' => true] + $road;
        foreach ([[1, true, ['hr'], ['hr'], ['hr']], [4, false, [], ['manager'], ['manager']], [6, false, ['it'], ['manager'], ['manager', 'it']], [2, false, ['it'], [], ['it']], [3, false, ['payroll'], [], ['payroll']], [8, false, [], [], []],
            [9, false, [], [], ['employee']], [9, true, ['hr', 'it'], [], ['employee']]] as [$e, $hr, $g, $before, $after]) {
            $this->assertSame([$before, $after], [J::roles($me($e, $hr, $g), $road), J::roles($me($e, $hr, $g), $told)], "employee $e");
        }
        // Archived: no employee any more, but the same WordPress user, also an administrator.
        $this->assertSame([], J::roles($me(0, true, [], 90), $road));
        $this->assertSame(['employee'], J::roles($me(0, true, [], 90), $told));
        $this->assertSame(['hr'], J::roles($me(0, true, [], 1), $road));
        // The first days are as they were: HR about themselves too.
        $this->assertSame(['hr', 'employee'], J::roles($me(9, true, ['hr']), ['kind' => 'join'] + $road));
    }

    public function testLeavingWhoOwes(): void
    {
        $f = ['groups' => ['hr' => [1, 2], 'it' => [3], 'payroll' => [5]], 'manager' => 4, 'manager_ok' => true, 'substitute' => 0, 'employee' => 9, 'employee_ok' => true, 'left' => false];
        foreach (['it' => [3], 'payroll' => [5], 'employee' => [9]] as $o => $to) {
            $this->assertSame(['to' => [1, 2], 'as' => 'hr', 'why' => 'not_told'], J::owes($o, ['held' => true] + $f));
            $this->assertSame(['to' => $to, 'as' => $o, 'why' => ''], J::owes($o, ['held' => false] + $f));
        }
        $this->assertSame([4], J::owes('manager', ['held' => true] + $f)['to']);
        $this->assertSame(['to' => [1, 2], 'as' => 'hr', 'why' => ''], J::owes('hr', ['held' => true] + $f));
        $this->assertSame(['to' => [1, 2], 'as' => 'hr', 'why' => 'left'], J::owes('employee', ['left' => true, 'employee_ok' => false] + $f));
        $this->assertSame([3], J::owes('it', ['left' => true] + $f)['to']);
    }

    public function testLeavingMessagesAndDays(): void
    {
        // Late with IT: HR hears of it, the one leaving does not, though they are in HR; and the text is told that a leaving is in it.
        $this->assertSame([3 => ['own' => 0, 'due' => 0, 'late' => 1, 'others' => 0, 'leave' => true], 1 => ['own' => 0, 'due' => 0, 'late' => 0, 'others' => 1, 'leave' => true]],
            J::digest([['stage' => 2, 'to' => [3], 'employee' => 2, 'leave' => true]], [1, 2]));
        $this->assertSame([3 => ['own' => 0, 'due' => 1, 'late' => 0, 'others' => 0]], J::digest([['stage' => 1, 'to' => [3], 'employee' => 2]], [1]));
        $this->assertSame([true, true, false, false, false, false], [J::lastDayOk('2026-12-31', '2026-12-28', ''), J::lastDayOk('2026-12-28', '2026-12-28', '2026-12-28'), J::lastDayOk('2026-12-20', '2026-12-28', '2026-12-21'),
            J::lastDayOk('2026-11-01', '2026-12-28', ''), J::lastDayOk('2028-01-01', '2026-12-28', ''), J::lastDayOk('0000-00-00', '2026-12-28', '')]);
        $this->assertSame(['last', 'last', 'before'], [J::station('2026-12-31', '2026-12-28', 'leave'), J::station('2026-12-01', '2026-12-28', 'leave'), J::station('2026-12-31', '2026-12-28')]);
    }
}
