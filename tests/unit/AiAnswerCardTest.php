<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Ai\AnswerCard as C;
use WorkforceOne\Ai\AskButtons as B;

/** AI on reports, the chat sheet (3.31.213, docs/tasks/ai-ask-sheet.md §2–§4): what an answer shows first, and the buttons after it. */
final class AiAnswerCardTest extends TestCase
{
    /** @param array<string,mixed> $r @param array<string,mixed> $plan @return array<string,mixed>|null */
    private function card(array $r, array $plan = []): ?array
    {
        return C::make(['result' => $r + ['metric' => 'late', 'rows' => [], 'scope' => ['department' => 'all', 'team' => '', 'employee' => '']], 'plan' => $plan + ['query' => 'attendance_people']]);
    }

    public function testTotalsAndComparison(): void
    {
        $c = $this->card(['kind' => 'totals', 'metric' => 'attendance_rate', 'totals' => ['attendance_rate' => 91, 'present' => 139, 'late' => 27, 'absent' => 17]], ['query' => 'attendance_totals']);
        $this->assertSame(['metric' => 'attendance_rate', 'value' => 91], $c['fig']);
        $this->assertSame(['present', 'late', 'absent'], array_column($c['viz']['rows'], 'key'));
        $this->assertSame([100, 19, 12], array_column($c['viz']['rows'], 'w'));
        $c = $this->card(['kind' => 'totals', 'metric' => 'attendance_rate', 'totals' => ['attendance_rate' => 91, 'present' => 1], 'previous' => ['attendance_rate' => 92], 'change' => ['attendance_rate' => ['diff' => 1, 'direction' => 'down']]], ['query' => 'attendance_totals']);
        $this->assertSame([['change', 'down', 1, false]], $c['sub'], 'less attendance is not good news');
        $this->assertSame([91, 92], array_column($c['viz']['rows'], 'w'), 'a rate is out of 100');
        $this->assertSame([true, false, null, null], [C::good('late', 'down'), C::good('absent', 'up'), C::good('leave_days', 'up'), C::good('late', 'same')]);
        $c = $this->card(['kind' => 'totals', 'metric' => 'commitment_rate', 'totals' => ['commitment_rate' => 0, 'present' => 0, 'late' => 0, 'absent' => 0]], ['query' => 'attendance_totals']);
        $this->assertSame([['nodata']], $c['sub']);
        $c = $this->card(['kind' => 'totals', 'metric' => 'late_minutes', 'totals' => ['late_minutes' => 90, 'present' => 3, 'late' => 1, 'absent' => 1]], ['query' => 'attendance_totals']);
        $this->assertSame('none', $c['viz']['type'], 'minutes beside days would mislead');
    }

    public function testPeopleAndRankings(): void
    {
        $rows = [['name' => 'Laila', 'late' => 11], ['name' => 'Sara', 'late' => 8], ['name' => 'Karim', 'late' => 4]];
        $c = $this->card(['kind' => 'people', 'rows' => $rows, 'rows_total' => 3, '_people' => 12, 'filter' => ['x']]);
        $this->assertSame([['count' => 3], ['count' => 'employees'], [['cond'], ['of', 12]]], [$c['fig'], $c['title'], $c['sub']]);
        $this->assertSame([100, 73, 36], array_column($c['viz']['rows'], 'w'));
        $this->assertSame(['word' => 'nobody'], $this->card(['kind' => 'people', 'rows' => [], 'rows_total' => 0])['fig']);
        // The first, then who comes after them.
        $c = $this->card(['kind' => 'people', 'rows' => [$rows[0]], 'rows_total' => 3, '_ranking' => true, '_order' => 'desc', '_ties' => 1, '_after' => [['name' => 'Sara', 'value' => 8], ['name' => 'Karim', 'value' => 4]]]);
        $this->assertSame([['metric' => 'late', 'value' => 11], ['Laila'], ['Laila', 'Sara', 'Karim'], false], [$c['fig'], $c['title']['names'], array_column($c['viz']['rows'], 'name'), $c['viz']['soft']]);
        // Equal people, more than are named.
        $c = $this->card(['kind' => 'people', 'metric' => 'commitment_rate', 'rows' => array_map(function ($i) { return ['name' => 'P' . $i, 'commitment_rate' => 100, 'present' => 17]; }, range(1, 20)), 'rows_total' => 25, '_ranking' => true, '_order' => 'desc', '_ties' => 25]);
        $this->assertSame([3, 22, [['label', 'commitment_rate'], ['equal', 25]], 5], [count($c['title']['names']), $c['title']['more'], $c['sub'], count($c['viz']['rows'])]);
        // Nobody was late: no names.
        $this->assertSame(['word' => 'nobody'], $this->card(['kind' => 'people', 'rows' => [['name' => 'A', 'late' => 0]], 'rows_total' => 9, '_ranking' => true, '_order' => 'desc', '_ties' => 9])['fig']);
        // The least committed, never on time: in words; their bar is 0.
        $c = $this->card(['kind' => 'people', 'metric' => 'commitment_rate', 'rows' => [['name' => 'Laila', 'commitment_rate' => 0, 'present' => 0, 'late' => 11, 'absent' => 6]], 'rows_total' => 6, '_ranking' => true, '_order' => 'asc', '_ties' => 1, '_after' => [['name' => 'Sara', 'value' => 53]]]);
        $this->assertSame([['word' => 'no_day'], [['label', 'commitment_rate'], ['days', 0, 11, 6]], true, [0, 53]], [$c['fig'], $c['sub'], $c['viz']['soft'], array_column($c['viz']['rows'], 'w')]);
        // An answer of an earlier version: no _after, no _people.
        $c = $this->card(['kind' => 'people', 'rows' => $rows, 'rows_total' => 3]);
        $this->assertSame([['cond']], $c['sub']);
    }

    public function testOnePersonGroupsAndTrend(): void
    {
        $c = $this->card(['kind' => 'people', 'rows' => [['name' => 'Omar', 'late' => 2]], 'rows_total' => 1, 'totals' => ['late' => 2], 'scope' => ['employee' => 'Omar']]);
        $this->assertSame([['metric' => 'late', 'value' => 2], ['Omar']], [$c['fig'], $c['title']['names']], 'their figure, not "1 employee"');
        $c = $this->card(['kind' => 'totals', 'metric' => 'office', 'totals' => ['office' => 0, 'home' => 1], 'scope' => ['employee' => 'Omar']], ['query' => 'schedule_day']);
        $this->assertSame(['word' => 'home'], $c['fig']);
        $c = $this->card(['kind' => 'groups', 'metric' => 'absent', 'rows' => [['name' => 'Ops', 'absent' => 13], ['name' => 'Sales', 'absent' => 4]], 'rows_total' => 2, '_ranking' => true, '_order' => 'desc', '_ties' => 1], ['group_by' => 'department']);
        $this->assertSame([['Ops'], [100, 31]], [$c['title']['names'], array_column($c['viz']['rows'], 'w')]);
        $c = $this->card(['kind' => 'trend', 'metric' => 'rate', 'rows' => [['date' => '2026-12-13', 'rate' => 100], ['date' => '2026-12-14', 'rate' => 82], ['date' => '2026-12-15', 'rate' => null]]], ['query' => 'attendance_trend']);
        $this->assertSame([82, [['day', '2026-12-14']], 'columns'], [$c['fig']['value'], $c['sub'], $c['viz']['type']]);
        $this->assertSame(['word' => 'nothing'], $this->card(['kind' => 'trend', 'metric' => 'rate', 'rows' => [['date' => '2026-12-15', 'rate' => null]]])['fig']);
    }

    public function testListsAndTheUnknown(): void
    {
        $c = $this->card(['kind' => 'list', 'metric' => 'overdue', 'totals' => ['overdue' => 7, 'waiting' => 9, 'waiting_without_deadline' => 2], 'rows' => array_fill(0, 7, ['name' => 'A', 'kind' => 'leave']), 'rows_total' => 7], ['query' => 'requests_overdue']);
        $this->assertSame([['count' => 7], [['no_deadline', 2]], 5, 2], [$c['fig'], $c['sub'], count($c['viz']['rows']), $c['viz']['more']]);
        $c = $this->card(['kind' => 'list', 'metric' => 'office', 'category' => 'office', 'totals' => ['people' => 12], 'rows' => array_fill(0, 11, ['name' => 'A']), 'rows_total' => 11], ['query' => 'schedule_day']);
        $this->assertSame([8, 3, [['label', 'office'], ['of', 12]]], [count($c['viz']['rows']), $c['viz']['more'], $c['sub']]);
        $this->assertSame(['word' => 'nothing'], $this->card(['kind' => 'list', 'metric' => 'changes'], ['query' => 'schedule_changes'])['fig']);
        $this->assertNull($this->card(['kind' => 'something new']));
        $this->assertNull(C::make([]));
        $this->assertSame(['late', 'present', 'absent'], C::columns(['present', 'late', 'absent'], 'late'));
        $this->assertSame(['present'], C::columns(['present'], 'x'));
    }

    public function testReadyQuestions(): void
    {
        $this->assertSame(['least', 'late3', 'compare', 'most', 'absent', 'hours', 'pending'], B::ready([]));
        $all = B::ready(['requests' => true, 'overtime' => true, 'schedule' => true, 'sunday' => true, 'lock' => true, 'admin' => true]);
        $this->assertSame([13, 'overdue', 'sunday'], [count($all), $all[3], $all[4]]);
        $this->assertNotContains('overtime3', B::ready(['requests' => true]), 'not while overtime is off');
        $this->assertNotContains('sunday', B::ready(['schedule' => true]));
    }

    public function testTheButtonsAfterAnAnswer(): void
    {
        $ctx = ['today' => '2026-12-23', 'departments' => ['Ops' => 7], 'ranges' => ['today' => ['2026-12-23', '2026-12-23'], 'yesterday' => ['2026-12-22', '2026-12-22'], 'this_week' => ['2026-12-20', '2026-12-24'], 'last_week' => ['2026-12-13', '2026-12-17'],
            'this_month' => ['2026-12-01', '2026-12-31'], 'last_month' => ['2026-11-01', '2026-11-30']], 'weeks' => ['this_week' => ['2026-12-20', '2026-12-24'], 'next_week' => ['2026-12-27', '2026-12-31']]];
        $plan = ['query' => 'attendance_people', 'family' => 'attendance', 'period' => 'this_month', 'start' => '2026-12-01', 'end' => '2026-12-23', 'metric' => 'commitment_rate', 'op' => '', 'value' => null, 'sort' => 'asc', 'group_by' => 'none', 'department' => 0, 'team' => '', 'limit' => 1, 'display_limit' => 1, 'notes' => ['until_today']];
        $r = ['kind' => 'people', '_ranking' => true, 'rows' => [['name' => 'Laila']], 'scope' => ['employee' => '']];
        $this->assertSame(['prev' => 'last_month', 'flip' => 'desc', 'by_dept' => ''], B::follow($plan, $r, true));
        $this->assertSame(['prev', 'flip'], array_keys(B::follow($plan, $r, false)), 'a manager has one department');
        $this->assertSame([], B::follow(array_diff_key($plan, ['period' => 1]), $r, true), 'an answer of an earlier version');
        $p = B::apply('prev', $plan, $r, $ctx);
        $this->assertSame(['last_month', '2026-11-01', '2026-11-30', []], [$p['period'], $p['start'], $p['end'], $p['notes']]);
        $p = B::apply('now', ['period' => 'last_month'] + $plan, $r, $ctx);
        $this->assertSame(['2026-12-01', '2026-12-23'], [$p['start'], $p['end']], 'up to today');
        $this->assertSame('desc', B::apply('flip', $plan, $r, $ctx)['sort']);
        $p = B::apply('by_dept', $plan, $r, $ctx);
        $this->assertSame(['attendance_totals', 'department', '', PHP_INT_MAX], [$p['query'], $p['group_by'], $p['op'], $p['display_limit']]);
        // The people of the first department, only one the person sees now.
        $g = ['kind' => 'groups', 'rows' => [['name' => 'Ops', 'absent' => 13]], 'scope' => ['employee' => '']];
        $gp = ['query' => 'attendance_totals', 'group_by' => 'department', 'metric' => 'absent'] + $plan;
        $this->assertSame('Ops', B::follow($gp, $g, true)['in_top']);
        $p = B::apply('in_top', $gp, $g, $ctx);
        $this->assertSame(['attendance_people', 7, 'gt', 0], [$p['query'], $p['department'], $p['op'], $p['value']]);
        $this->assertNull(B::apply('in_top', $gp, $g, ['departments' => []] + $ctx));
        // Totals: who, and compared. Never for one person.
        $t = ['kind' => 'totals', 'totals' => ['absent' => 17], 'scope' => ['employee' => '']];
        $tp = ['query' => 'attendance_totals', 'metric' => 'absent'] + $plan;
        $this->assertSame(['prev', 'who', 'compare'], array_keys(B::follow($tp, $t, true)));
        $this->assertSame(['prev', 'compare'], array_keys(B::follow($tp, ['scope' => ['employee' => 'Omar']] + $t, true)));
        $this->assertSame(['2026-11-01', '2026-11-23'], B::apply('compare', $tp, $t, $ctx)['compare']);
        // The schedule reaches next week; the past is cut at today.
        $sp = ['query' => 'schedule_people', 'family' => 'schedule', 'period' => 'this_week', 'metric' => 'office_days'] + $plan;
        $this->assertSame(['2026-12-27', '2026-12-31'], array_values(array_intersect_key(B::apply('next_week', $sp, $r, $ctx), ['start' => 1, 'end' => 1])));
        $this->assertNull(B::apply('next_week', $sp, $r, ['weeks' => []] + $ctx));
        $this->assertNull(B::apply('drop table', $plan, $r, $ctx));
        $this->assertSame(['all_waiting' => ''], B::follow(['query' => 'requests_overdue', 'period' => 'now', 'metric' => 'overdue'] + $plan, ['kind' => 'list', 'rows' => [1]], true));
    }

    /** Review of 3.31.213. */
    public function testNothingMisleads(): void
    {
        // Compared with a day off: no "up 88%", no bar of 0.
        $zero = ['attendance_rate' => 0, 'present' => 0, 'late' => 0, 'absent' => 0];
        $r = ['kind' => 'totals', 'metric' => 'attendance_rate', 'totals' => ['attendance_rate' => 88, 'present' => 7, 'late' => 0, 'absent' => 1], 'previous' => $zero, 'change' => ['attendance_rate' => ['diff' => 88, 'direction' => 'up']]];
        $c = $this->card($r, ['query' => 'attendance_totals']);
        $this->assertSame([[['nodata_before']], ['present', 'absent']], [$c['sub'], array_column($c['viz']['rows'], 'key')]);
        $c = $this->card(['scope' => ['employee' => 'Omar']] + $r, ['query' => 'attendance_totals']);
        $this->assertSame([['label', 'attendance_rate'], ['nodata_before']], $c['sub']);
        $c = $this->card(['previous' => ['present' => 1] + $zero] + $r, ['query' => 'attendance_totals']);
        $this->assertSame('change', $c['sub'][0][0]);
        // Nobody: the measure once, and the category of the list, not another measure.
        $this->assertSame([['only']], $this->card(['kind' => 'people', 'rows' => [], 'rows_total' => 0])['sub']);
        $c = $this->card(['kind' => 'list', 'metric' => 'office', 'category' => 'home', 'totals' => ['people' => 12]], ['query' => 'schedule_day']);
        $this->assertSame([['label' => 'home'], []], [$c['title'], $c['sub']]);
    }

    /** A button's "they" are the people of the answer, and its condition is not lost (review of 3.31.213). */
    public function testButtonsKeepTheMeaning(): void
    {
        $ctx = ['today' => '2026-12-23', 'departments' => [], 'weeks' => [], 'ranges' => ['this_month' => ['2026-12-01', '2026-12-31'], 'last_month' => ['2026-11-01', '2026-11-30']]];
        $plan = ['query' => 'attendance_people', 'family' => 'attendance', 'period' => 'this_month', 'start' => '2026-12-01', 'end' => '2026-12-22', 'metric' => 'present', 'op' => 'gt', 'value' => 0, 'sort' => 'desc', 'group_by' => 'none', 'department' => 0, 'team' => '', 'notes' => ['near_place', 'own_department', 'until_today'], 'all_expected_on_time' => true];
        $r = ['kind' => 'people', 'rows' => [['name' => 'Omar', 'present' => 15, 'late' => 0]], 'scope' => ['employee' => '']];
        $p = B::apply('prev', $plan, $r, $ctx);
        $this->assertSame([true, '2026-11-30', ['near_place', 'own_department']], [$p['all_expected_on_time'], $p['end'], $p['notes']]);
        $p = B::apply('now', ['period' => 'last_month'] + $plan, $r, $ctx);
        $this->assertSame([true, '2026-12-22'], [$p['all_expected_on_time'], $p['end']], 'up to yesterday, as the question itself');
        $p = B::apply('by_dept', $plan, $r, $ctx);
        $this->assertSame([false, ['near_place', 'until_today']], [$p['all_expected_on_time'], $p['notes']]);
        $late = function ($op, $value, $n) use ($plan) { return isset(B::follow(['metric' => 'late', 'op' => $op, 'value' => $value] + $plan, ['kind' => 'people', 'rows' => [['name' => 'A', 'late' => $n]], 'scope' => ['employee' => '']], false)['minutes']); };
        $this->assertSame([true, true, false, false, false], [$late('gt', 0, 4), $late('', null, 4), $late('gt', 3, 4), $late('eq', 0, 0), $late('', null, 0)]);
        $dept = function ($m, $v) use ($plan) { return isset(B::follow(['query' => 'attendance_totals', 'group_by' => 'department', 'metric' => $m] + $plan, ['kind' => 'groups', 'rows' => [['name' => 'Ops', $m => $v]], 'scope' => ['employee' => '']], true)['in_top']); };
        $this->assertSame([true, false, true], [$dept('absent', 3), $dept('absent', 0), $dept('commitment_rate', 0)]);
    }
}
