<?php
namespace WorkforceOne\Tests;

use PHPUnit\Framework\TestCase;
use WorkforceOne\Leave\Data\LeaveAwayQuery;
use WorkforceOne\Leave\Data\LeaveLimitStore;
use WorkforceOne\Leave\LimitBoard;
use WorkforceOne\Leave\LimitPorts;
use WorkforceOne\Leave\LimitRules;
use WorkforceOne\Leave\LimitService;
use WorkforceOne\Platform\AuditLog;

/** The most people away on one day, and closed days (3.31.226, docs/tasks/leave-limit.md). January 2027: the 10th is a Sunday; the week is Sunday to Thursday. */
final class LeaveLimitTest extends TestCase
{
    private const WEEK = [0, 1, 2, 3, 4];

    private function rule(array $r = []): array
    {
        $rule = LimitRules::fromRow($r + ['id' => 1, 'kind' => 'limit', 'name' => '', 'department_id' => 7, 'amount' => 3, 'unit' => 'people', 'start_on' => null, 'end_on' => null, 'yearly' => 0, 'leave_types' => '', 'action' => 'stop', 'rev' => 1]);
        $this->assertNotNull($rule);
        return $rule;
    }

    private function leave(int $employee, string $from, string $to, array $more = []): array
    {
        return $more + ['id' => $employee * 10, 'employee' => $employee, 'department' => 7, 'type' => 1, 'unplanned' => false, 'start' => "2027-01-$from", 'end' => "2027-01-$to", 'waiting' => false, 'name' => 'P' . $employee];
    }

    private function me(array $more = []): array
    {
        return $more + ['employee' => 99, 'department' => 7, 'type' => 1, 'unplanned' => false, 'name' => 'Me'];
    }

    /** The mockup's week: 10-12, 11-13, 12-14. */
    private function week(): array
    {
        return [$this->leave(1, '10', '12', ['waiting' => true]), $this->leave(2, '11', '13'), $this->leave(3, '12', '14')];
    }

    private function days(string $from, string $to, array $holidays = []): array
    {
        return LimitRules::days("2027-01-$from", "2027-01-$to", self::WEEK, $holidays);
    }

    public function test_the_full_day_of_the_mockup(): void
    {
        $j = LimitRules::judge($this->me(), $this->days('10', '14'), [$this->rule()], $this->week(), []);
        $this->assertSame(['free', 'free', 'full', 'free', 'free'], array_column($j, 'state'));
        $this->assertSame([2, 3, 4, 3, 2], array_map(static function ($d) { return $d['by'][1]['count']; }, array_values($j)));
        $this->assertSame(['code' => 'full', 'day' => '2027-01-12', 'rule' => 0], LimitRules::refusal($j));
        $warn = LimitRules::judge($this->me(), $this->days('10', '14'), [$this->rule(['action' => 'warn'])], $this->week(), []);
        $this->assertNull(LimitRules::refusal($warn));
        $this->assertCount(1, $warn['2027-01-12']['over']);
        $this->assertNotSame('', LimitRules::fingerprint($warn), 'HR is asked about a warning too');
        $this->assertSame('', LimitRules::fingerprint(LimitRules::judge($this->me(), $this->days('10', '11'), [$this->rule()], $this->week(), [])));
    }

    public function test_who_takes_a_place(): void
    {
        $day = ['2027-01-12'];
        $count = function (array $leaves, array $rule = [], array $me = []) use ($day) { return LimitRules::judge($this->me($me), $day, [$this->rule($rule)], $leaves, [])['2027-01-12']['by'][1]['count'] ?? 0; };
        $this->assertSame(2, $count([$this->leave(1, '10', '12'), $this->leave(1, '12', '14')]), 'one person, two leaves: one place');
        $this->assertSame(1, $count([$this->leave(99, '12', '12')]), 'the own leave is not somebody else');
        $this->assertSame(2, $count([$this->leave(1, '12', '12', ['type' => 5, 'unplanned' => true])]), 'sick leave takes a place');
        $this->assertSame(1, $count([$this->leave(1, '12', '12', ['type' => 5])], ['leave_types' => '1,2']), 'a limit on named types counts only them');
        $this->assertSame(1, $count([$this->leave(1, '12', '12', ['department' => 8])]), 'another department');
        $this->assertSame(2, $count([$this->leave(1, '12', '12', ['department' => 8])], ['department_id' => 0]), 'the whole company');
        $this->assertSame(0, $count([], [], ['department' => 0]), 'no department: only the company rules');
        $this->assertSame(1, $count([], ['department_id' => 0], ['department' => 0]));
    }

    public function test_unplanned_leave_is_never_stopped(): void
    {
        $closed = $this->rule(['id' => 2, 'kind' => 'closed', 'name' => 'Opening', 'start_on' => '2027-01-10', 'end_on' => '2027-01-14']);
        $j = LimitRules::judge($this->me(['type' => 5, 'unplanned' => true]), $this->days('10', '14'), [$this->rule(['amount' => 1]), $closed], $this->week(), []);
        $this->assertNull(LimitRules::refusal($j));
        $this->assertSame(4, $j['2027-01-12']['by'][1]['count'], 'and it is still counted');
    }

    public function test_closed_days_and_several_rules(): void
    {
        $closed = $this->rule(['id' => 2, 'kind' => 'closed', 'name' => 'Opening', 'start_on' => '2027-01-12', 'end_on' => '2027-01-13', 'leave_types' => '4']);
        $j = LimitRules::judge($this->me(), $this->days('10', '14'), [$this->rule(['amount' => 1]), $closed], [$this->leave(1, '11', '12')], []);
        $this->assertSame(['free', 'full', 'closed', 'closed', 'free'], array_column($j, 'state'), 'closed beats full');
        $this->assertNull(LimitRules::refusal(LimitRules::judge($this->me(['type' => 4]), $this->days('12', '13'), [$closed], [], [])), 'a type still allowed');
        // A department that only warns, and a company that stops: the company's stops.
        $j = LimitRules::judge($this->me(), ['2027-01-12'], [$this->rule(['amount' => 1, 'action' => 'warn']), $this->rule(['id' => 3, 'department_id' => 0, 'amount' => 2])], $this->week(), []);
        $this->assertSame('full', $j['2027-01-12']['state']);
        $this->assertCount(2, $j['2027-01-12']['over']);
    }

    public function test_a_share_is_rounded_down_and_never_zero(): void
    {
        $r = $this->rule(['unit' => 'percent', 'amount' => 20]);
        $this->assertSame([2, 1, 1, 1, 1, 20], [LimitRules::places($r, 14), LimitRules::places($r, 5), LimitRules::places($r, 4), LimitRules::places($r, 1), LimitRules::places($r, 0), LimitRules::places($r, 100)]);
    }

    public function test_working_days_only(): void
    {
        $this->assertSame(['2027-01-07', '2027-01-10'], $this->days('07', '10'));
        $this->assertSame(['2027-01-10'], $this->days('07', '10', ['2027-01-07']));
        $this->assertSame(['2027-01-13', '2027-01-14'], LimitRules::days('2027-01-10', '2027-01-14', self::WEEK, [], '2027-01-13'), 'past days are not asked about');
        $this->assertSame([], LimitRules::days('2027-01-10', '2027-01-11', self::WEEK, [], '2027-01-13'));
    }

    public function test_periods(): void
    {
        $on = function (string $from, string $to, bool $yearly, string $day) { return LimitRules::covers($this->rule(['start_on' => $from, 'end_on' => $to, 'yearly' => $yearly ? 1 : 0]), $day); };
        $this->assertTrue(LimitRules::covers($this->rule(), '2031-05-05'));
        $this->assertTrue($on('2027-03-01', '2027-03-31', false, '2027-03-31'));
        $this->assertFalse($on('2027-03-01', '2027-03-31', false, '2028-03-31'));
        $this->assertTrue($on('2027-03-01', '2027-03-31', true, '2028-03-01'));
        foreach (['2027-12-27', '2027-12-31', '2028-01-01', '2028-01-05'] as $d) $this->assertTrue($on('2026-12-27', '2027-01-05', true, $d), $d);
        foreach (['2027-12-26', '2028-01-06'] as $d) $this->assertFalse($on('2026-12-27', '2027-01-05', true, $d), $d);
        $this->assertTrue($on('2028-02-20', '2028-02-29', true, '2027-02-28'));
        $this->assertFalse($on('2028-02-20', '2028-02-29', true, '2027-03-01'));
        $this->assertFalse($on('2028-02-29', '2028-02-29', true, '2027-02-28'));
        $new = $this->rule(['start_on' => '2026-12-27', 'end_on' => '2027-01-05', 'yearly' => 1]);
        $this->assertSame(['2027-12-27', '2028-01-05'], LimitRules::occurrence($new, '2027-12-30'));
        $this->assertSame(['2027-12-27', '2028-01-05'], LimitRules::occurrence($new, '2028-01-02'));
        $this->assertSame(['2029-02-20', '2029-02-28'], LimitRules::occurrence($this->rule(['start_on' => '2028-02-20', 'end_on' => '2028-02-29', 'yearly' => 1]), '2029-02-21'));
    }

    public function test_rows_that_make_no_sense_are_left_out(): void
    {
        $ok = ['id' => 1, 'kind' => 'limit', 'department_id' => 0, 'amount' => 3, 'unit' => 'people', 'action' => 'stop'];
        $this->assertNotNull(LimitRules::fromRow($ok));
        foreach ([['amount' => 0], ['unit' => 'dogs'], ['action' => ''], ['unit' => 'percent', 'amount' => 101], ['kind' => 'x'], ['start_on' => '2027-02-01'], ['start_on' => '2027-02-02', 'end_on' => '2027-02-01'],
            ['start_on' => '2027-01-01', 'end_on' => '2028-01-01', 'yearly' => 1], ['start_on' => '2027-02-30', 'end_on' => '2027-03-01'], ['kind' => 'closed', 'name' => 'x'], ['kind' => 'closed', 'start_on' => '2027-01-01', 'end_on' => '2027-01-02']] as $bad) {
            $this->assertNull(LimitRules::fromRow($bad + $ok), json_encode($bad));
        }
    }

    public function test_the_form(): void
    {
        $post = ['department' => '7', 'amount' => '3', 'unit' => 'people', 'over' => 'stop', 'period' => 'all', 'start_on' => 'junk', 'types_which' => 'all', 'types' => ['1']];
        $r = LimitRules::fromPost('limit', $post, [7, 8], [1, 2]);
        $this->assertSame('', $r['error']);
        $this->assertSame(['', '', false, []], [$r['rule']['start'], $r['rule']['end'], $r['rule']['yearly'], $r['rule']['types']]);
        $err = static function (array $p, string $kind = 'limit') use ($post) { return LimitRules::fromPost($kind, $p + $post, [7, 8], [1, 2])['error']; };
        $this->assertSame('department', $err(['department' => '9']));
        $this->assertSame('department', $err(['department' => ['7']]));
        $this->assertSame('', $err(['department' => '0']));
        foreach (['0', '-1', '2.5', '', '99999', 'x'] as $a) $this->assertSame('amount', $err(['amount' => $a]), $a);
        $this->assertSame('dates', $err(['period' => 'dates', 'start_on' => '2027-03-01', 'end_on' => '']));
        $this->assertSame('dates', $err(['period' => 'dates', 'start_on' => '', 'end_on' => '']), 'between two dates, and none written: not all year');
        $this->assertSame('long', $err(['period' => 'dates', 'start_on' => '2027-03-01', 'end_on' => '2028-03-01', 'yearly' => '1']));
        $this->assertSame('types', $err(['types_which' => 'some', 'types' => []]));
        $this->assertSame('types', $err(['types_which' => 'some', 'types' => ['5']]));
        $this->assertSame('name', $err(['name' => ' ', 'start_on' => '2027-03-01', 'end_on' => '2027-03-02'], 'closed'));
        $c = LimitRules::fromPost('closed', ['department' => '0', 'name' => 'Stocktake', 'start_on' => '2026-12-27', 'end_on' => '2026-12-31', 'yearly' => '1', 'types' => ['2']], [7], [1, 2]);
        $this->assertSame([[2], true, 'Stocktake'], [$c['rule']['types'], $c['rule']['yearly'], $c['rule']['name']]);
    }

    public function test_the_nearest_free_period(): void
    {
        $count = LimitRules::days('2026-12-30', '2027-04-30', self::WEEK, []);
        $near = static function (string $a, string $b, int $need, array $taken, array $own = [], string $from = '2026-12-30') use ($count) { $r = LimitRules::nearest($a, $b, $need, $from, $count, array_fill_keys($taken, true), $own); return $r ? $r['start'] . ' ' . $r['end'] : null; };
        // The mockup: 10-14 January with the 12th full; the week before starts nearer the same, so the later of the two equally near weeks.
        $this->assertSame('2027-01-17 2027-01-21', $near('2027-01-10', '2027-01-14', 5, ['2027-01-12']));
        $this->assertSame('2027-01-03 2027-01-07', $near('2027-01-10', '2027-01-14', 5, ['2027-01-12', '2027-01-18']));
        $this->assertSame('2027-01-24 2027-01-28', $near('2027-01-10', '2027-01-14', 5, ['2027-01-12', '2027-01-18'], [['2027-01-07', '2027-01-07']]), 'the own leaves are in the way');
        $this->assertSame('2027-01-13 2027-01-13', $near('2027-01-12', '2027-01-12', 1, ['2027-01-12']));
        $this->assertSame('2027-01-17 2027-01-21', $near('2027-01-10', '2027-01-14', 5, ['2027-01-12'], [], '2027-01-08'), 'not before the first day that may be asked');
        $this->assertNull($near('2027-01-10', '2027-01-14', 32, []));
        $this->assertNull(LimitRules::nearest('2027-12-26', '2027-12-30', 5, '2027-12-26', LimitRules::days('2027-12-26', '2028-01-05', self::WEEK, []), ['2027-12-28' => true], []), 'never over the new year');
    }

    public function test_the_approver_block(): void
    {
        $me = $this->me();
        $rules = [$this->rule(), $this->rule(['id' => 3, 'department_id' => 0, 'amount' => 40])];
        $b = LimitBoard::build($me, LimitRules::judge($me, $this->days('10', '14'), $rules, $this->week(), []), $rules, $this->week());
        $this->assertSame(['department' => 7, 'places' => 3, 'stop' => true, 'everyone' => true], $b['limit']);
        $this->assertSame([['2027-01-10', 2, 'ok'], ['2027-01-11', 3, 'last'], ['2027-01-12', 4, 'over'], ['2027-01-13', 3, 'last'], ['2027-01-14', 2, 'ok']], array_map(static function ($d, $c) { return [$d, $c['count'], $c['state']]; }, array_keys($b['days']), $b['days']));
        $this->assertSame([['P1', [[0, 3]]], ['P2', [[1, 3]]], ['P3', [[2, 3]]], ['Me', [[0, 5]]]], array_map(static function ($r) { return [$r['name'], $r['bars']]; }, $b['rows']));
        $this->assertSame([['day' => '2027-01-12', 'count' => 4, 'places' => 3]], $b['over']);
        $this->assertSame([[], 0, [], '2027-01-11'], [$b['others'], $b['more'], $b['closed'], $b['last']]);

        // A long leave: seven days around the fullest one; nine people away: six names, everybody counted.
        $many = [];
        for ($i = 1; $i <= 9; $i++) $many[] = $this->leave($i, '20', '21');
        $b = LimitBoard::build($me, LimitRules::judge($me, $this->days('03', '31'), $rules, $many, []), $rules, $many);
        $this->assertSame([7, 21, 3, 7, 10], [count($b['days']), $b['total'], $b['more'], count($b['rows']), $b['days']['2027-01-20']['count']]);
        $this->assertSame('2027-01-17', array_keys($b['days'])[0]);
        $this->assertSame(9, $b['away']);
        $far = array_merge($many, [$this->leave(12, '04', '04')]);
        $this->assertSame(10, LimitBoard::build($me, LimitRules::judge($me, $this->days('03', '31'), $rules, $far, []), $rules, $far)['away'], 'also the ones outside the seven days shown');
        $named = [$this->rule(['leave_types' => '1'])];
        $this->assertFalse(LimitBoard::build($me, LimitRules::judge($me, $this->days('20', '21'), $named, $many, []), $named, $many)['limit']['everyone']);

        // Two limits gone over: the other one gets a line. Days closed since the request was sent.
        $rules = [$this->rule(['amount' => 1]), $this->rule(['id' => 3, 'department_id' => 0, 'amount' => 2]), $this->rule(['id' => 4, 'kind' => 'closed', 'name' => 'Opening', 'start_on' => '2027-01-14', 'end_on' => '2027-01-20'])];
        $b = LimitBoard::build($me, LimitRules::judge($me, $this->days('10', '14'), $rules, $this->week(), []), $rules, $this->week());
        $this->assertSame([7, 1], [$b['limit']['department'], $b['limit']['places']]);
        $this->assertSame([['department' => 0, 'day' => '2027-01-11', 'count' => 3, 'places' => 2]], $b['others']);
        $this->assertSame([['name' => 'Opening', 'day' => '2027-01-14']], $b['closed']);
        $this->assertNull(LimitBoard::build($me, LimitRules::judge($me, $this->days('10', '14'), [], [], []), [], []));
    }

    /* ------------------------------------------------------------------ the service */

    private $rows = [];
    private $gone = false;
    private $connections = ['5', '5'];
    private $undone = [];
    private $written = [];
    private $readFails = false;
    private $saved = [];

    private $reserved = true;
    private $there = true;

    public function test_the_days_are_reserved_only_for_a_leave_that_is_there(): void
    {
        $s = $this->service([]);
        foreach ([[true, true, ''], [false, true, 'balance'], [false, false, 'save'], [false, null, 'save'], [null, true, 'save']] as [$this->reserved, $this->there, $answer]) $this->assertSame($answer, $s->reserve(500, 99, 3, 2.0));
    }

    public function test_the_answer_and_what_is_kept_are_the_same(): void
    {
        $s = $this->service([]);
        foreach ([[true, '', false], [false, 'save', true], [null, 'save', false]] as [$this->there, $answer, $lost]) {
            $this->assertSame($answer, $s->settle(500, 99, '5', ''));
            $this->assertSame($lost, $s->lostConnection());
        }
        $this->assertSame('overlap', $s->settle(500, 99, '5', 'overlap'));
        $this->assertFalse($s->lostConnection());
        $this->assertSame([], $this->undone);
        $this->assertSame('save', $s->settle(500, 99, '4', 'overlap'), 'the caller could not roll it back any more');
        $this->assertTrue($s->lostConnection());
        $this->assertSame([[500, 99]], $this->undone);
    }

    /** The connection is lost while the head count is read (wpdb repeats the statement on a new one). */
    private $lostAtHeads = false;

    public function headsRead(): void
    {
        if ($this->lostAtHeads) $this->connections[1] = '6';
    }

    private function service(array $leaves): LimitService
    {
        $t = $this;
        $store = new class($t) implements LeaveLimitStore {
            private $t;
            public function __construct($t) { $this->t = $t; }
            public function ensureSchema(): bool { return true; }
            public function exists(): bool { return !$this->t->peek('gone'); }
            public function rows(): ?array { return $this->t->peek('gone') ? null : $this->t->peek('rows'); }
            public function lockRows(): ?array { return $this->rows(); }
            public function connection(): string { return $this->t->peek('connections')[0]; }
            public function steady(): bool { return true; }
            public function insert(array $row): int { $this->t->keep('saved', $row); return 9; }
            public function update(int $id, int $rev, array $row): ?bool { $this->t->keep('saved', $row + ['id' => $id]); return $rev === 1; }
            public function delete(int $id, int $rev): ?bool { return $rev === 1; }
            public function undoLeave(int $leaveId, int $employeeId): bool { $this->t->keep('undone', [$leaveId, $employeeId]); return true; }
            public function reserveDays(int $leaveId, int $employeeId, int $balanceId, float $days, string $now): ?bool { return $this->t->peek('reserved'); }
            public function leaveIsThere(int $leaveId, int $employeeId): ?bool { return $this->t->peek('there'); }
        };
        $away = new class($t, $leaves) implements LeaveAwayQuery {
            private $t; private $leaves;
            public function __construct($t, $leaves) { $this->t = $t; $this->leaves = $leaves; }
            public function between(string $from, string $to, bool $names = false): ?array
            {
                if ($this->t->peek('readFails')) return null;
                $in = array_values(array_filter($this->leaves, static function ($l) use ($from, $to) { return $l['start'] <= $to && $l['end'] >= $from; }));
                return ['leaves' => $in, 'connection' => $in ? $this->t->peek('connections')[1] : ''];
            }
            public function types(): array { return []; }
            public function heads(): ?array { $this->t->headsRead(); return [0 => 40, 7 => 14]; }
        };
        $site = new class implements LimitPorts {
            public function workingWeekdays(): array { return [0, 1, 2, 3, 4]; }
            public function holidays(string $from, string $to): array { return array_values(array_filter(['2027-01-07'], static function ($d) use ($from, $to) { return $d >= $from && $d <= $to; })); }
            public function holidaysAreFree(): bool { return true; }
            public function today(): string { return '2026-12-29'; }
            public function now(): string { return '2026-12-29 10:00:00'; }
            public function actorId(): int { return 1; }
        };
        $audit = new class($t) implements AuditLog {
            private $t;
            public function __construct($t) { $this->t = $t; }
            public function record(string $action, string $entity, int $entityId, string $details): void { $this->t->keep('written', "$action $details"); }
        };
        return new LimitService($store, $away, $site, $audit);
    }

    public function peek(string $k) { return $this->$k; }
    public function keep(string $k, $v): void { $this->$k[] = $v; }

    private function row(array $r = []): object
    {
        return (object) ($r + ['id' => 1, 'kind' => 'limit', 'name' => '', 'department_id' => 7, 'amount' => 3, 'unit' => 'people', 'start_on' => null, 'end_on' => null, 'yearly' => 0, 'leave_types' => '', 'action' => 'stop', 'rev' => 1]);
    }

    public function test_the_strip_says_states_only(): void
    {
        $this->rows = [$this->row(), $this->row(['id' => 2, 'kind' => 'closed', 'name' => 'Opening', 'start_on' => '2027-01-24', 'end_on' => '2027-01-28', 'leave_types' => '4'])];
        $s = $this->service($this->week());
        $r = $s->strip($this->me(), '2027-01-10', '2027-01-14', '2026-12-30');
        $this->assertSame(['2027-01-10' => 'free', '2027-01-11' => 'free', '2027-01-12' => 'full', '2027-01-13' => 'free', '2027-01-14' => 'free'], $r['days']);
        $this->assertSame([4, true, ['day' => '2027-01-12', 'company' => false], ['start' => '2027-01-17', 'end' => '2027-01-21'], 5], [$r['free'], $r['stop'], $r['full'], $r['nearest'], $r['count']]);
        $this->assertStringNotContainsString('P1', (string) json_encode($r));
        $r = $s->strip($this->me(), '2027-01-24', '2027-01-28', '2026-12-30');
        $this->assertEquals([['name' => 'Opening', 'from' => '2027-01-24', 'to' => '2027-01-28', 'open' => [4]], null, null], [$r['closed'], $r['full'], $r['nearest']]);
        $this->rows[] = $this->row(['id' => 3, 'kind' => 'closed', 'name' => 'Stocktake', 'start_on' => '2027-01-28', 'end_on' => '2027-01-28', 'leave_types' => '5']);
        $this->assertSame([], $s->strip($this->me(), '2027-01-24', '2027-01-28', '2026-12-30')['closed']['open'], 'a type one of the closed days forbids is not offered');
        $this->assertSame('limit_closed_20270128_3', $s->refusal($this->me(['type' => 4]), '2027-01-28', '2027-01-28'), 'the rule that stops it, not the first of the day');
        $this->assertSame('Stocktake', $s->closedRule(3, 7, '2027-01-28')['name']);
        $this->assertNull($s->closedRule(3, 8, '2027-01-28'), 'nor of another department');
        $this->assertNull($s->strip($this->me(['department' => 8]), '2027-01-10', '2027-01-14', '2026-12-30'), 'no rule about this person');
        $this->assertNull($s->strip($this->me(['unplanned' => true]), '2027-01-10', '2027-01-14', '2026-12-30'));
        $this->rows = [$this->row(['action' => 'warn'])];
        $this->assertNull($s->strip($this->me(), '2027-01-10', '2027-01-14', '2026-12-30'), 'the employee is not told about a warning');
        $this->gone = true;
        $this->assertNull($s->strip($this->me(), '2027-01-10', '2027-01-14', '2026-12-30'));
    }

    public function test_saving_under_the_lock(): void
    {
        $this->rows = [$this->row()];
        $mine = $this->leave(99, '10', '14', ['id' => 500]);
        $s = $this->service(array_merge($this->week(), [$mine]));
        $check = function (?string $yes, string $from = '10', string $to = '14') use ($s) { $l = $s->lockRules(); return $s->checkInserted(500, $this->me(), "2027-01-$from", "2027-01-$to", $l['rules'], '5', $yes); };
        $this->assertSame('limit_full_20270112', $check(null));
        $this->assertSame('', $check(null, '10', '11'));
        $this->assertSame('limit_ask', $check(''));
        $c = $s->concerns($this->me(), '2027-01-10', '2027-01-14');
        $this->assertSame([['day' => '2027-01-12', 'closed' => '', 'over' => [['department' => 7, 'count' => 4, 'places' => 3]]]], $c['days']);
        $this->assertNull($s->agreed());
        $this->assertSame('', $check($c['seal']), 'HR said yes to exactly this');
        $this->assertSame($c['days'], $s->agreed(), 'and what they said yes to is kept for the Audit Log');
        $this->assertSame('limit_ask', $check('something older'));
        $this->assertSame([], $this->undone);
        $this->readFails = true;
        $this->assertSame('save', $check(null));
    }

    public function test_a_lost_connection_takes_the_leave_back(): void
    {
        $this->rows = [$this->row(['amount' => 50])];
        $mine = $this->leave(99, '10', '14', ['id' => 500]);
        $this->connections = ['5', '6'];
        $this->assertSame('save', $this->service([$mine])->checkInserted(500, $this->me(), '2027-01-10', '2027-01-14', [$this->rule(['amount' => 50])], '5', null));
        $this->connections = ['5', '5'];
        $this->assertSame('save', $this->service([$this->leave(1, '10', '14')])->checkInserted(500, $this->me(), '2027-01-10', '2027-01-14', [$this->rule(['amount' => 50])], '5', null), 'the own row is not there');
        $this->assertSame([[500, 99], [500, 99]], $this->undone);
        $share = $this->rule(['amount' => 90, 'unit' => 'percent']);
        $this->assertSame('', $this->service([$mine])->checkInserted(500, $this->me(), '2027-01-10', '2027-01-14', [$share], '5', null));
        $this->lostAtHeads = true;
        $this->assertSame('save', $this->service([$mine])->checkInserted(500, $this->me(), '2027-01-10', '2027-01-14', [$share], '5', null), 'lost while counting the people');
    }

    public function test_a_missing_table_lets_requests_pass_and_a_failed_read_does_not(): void
    {
        $this->gone = true;
        $this->assertSame(['ok' => true, 'rules' => [], 'missing' => true], $this->service([])->lockRules());
        $this->assertSame('', $this->service($this->week())->refusal($this->me(), '2027-01-10', '2027-01-14'));
    }

    public function test_boards_of_several_leaves(): void
    {
        $this->rows = [$this->row(['unit' => 'percent', 'amount' => 20])];
        $b = $this->service($this->week())->boards([5 => $this->me() + ['start' => '2027-01-10', 'end' => '2027-01-14'], 6 => $this->me(['department' => 8]) + ['start' => '2027-01-10', 'end' => '2027-01-14'], 7 => $this->me() + ['start' => '2026-12-01', 'end' => '2026-12-02']]);
        $this->assertSame([5], array_keys($b));
        $this->assertSame(2, $b[5]['limit']['places']);
    }

    public function test_the_lists_are_written_with_who_and_what(): void
    {
        $this->rows = [$this->row(['name' => ''])];
        $s = $this->service([]);
        $labels = ['departments' => [7 => 'Support'], 'types' => [1 => 'Annual']];
        $this->assertSame('', $s->save(0, 0, $this->rule(['leave_types' => '1']), $labels));
        $this->assertSame('', $s->save(1, 1, $this->rule(['amount' => 2, 'action' => 'warn']), $labels));
        $this->assertSame('stale', $s->save(1, 3, $this->rule(), $labels));
        $this->assertSame('stale', $s->save(4, 1, $this->rule(), $labels));
        $this->assertSame(['saved' => 0, 'error' => ''], $s->saveRows([1 => ['rev' => '1', 'was' => '3|people|stop', 'amount' => '3', 'unit' => 'people', 'over' => 'stop']], $labels));
        $this->assertSame(['saved' => 1, 'error' => ''], $s->saveRows([1 => ['rev' => '1', 'was' => '3|people|stop', 'amount' => '5', 'unit' => 'people', 'over' => 'stop']], $labels));
        $this->assertSame(['saved' => 0, 'error' => 'amount'], $s->saveRows([1 => ['rev' => '1', 'was' => '3|people|stop', 'amount' => '0', 'unit' => 'people', 'over' => 'stop']], $labels));
        $this->assertSame('', $s->delete(1, 1, $labels));
        $this->assertSame(['leave_limit_added Support · 3 people · all year · Annual · stop', 'leave_limit_updated Support · 3 people · all year · all planned · stop → Support · 2 people · all year · all planned · warn only',
            'leave_limit_updated Support · 3 people · all year · all planned · stop → Support · 5 people · all year · all planned · stop', 'leave_limit_deleted Support · 3 people · all year · all planned · stop'], $this->written);
    }
}
