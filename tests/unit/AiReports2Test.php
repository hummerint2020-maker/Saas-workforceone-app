<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Ai\ReportQueries as Q;
use WorkforceOne\Ai\RequestFacts as R;
use WorkforceOne\Ai\ScheduleFacts as S;
use WorkforceOne\Requests\HubReport;
use WorkforceOne\Settings\AiSettings;

/** AI on reports, part 2: requests and the schedule (3.31.175, docs/tasks/ai-reports-2.md). Today: Tuesday 1 December 2026. */
final class AiReports2Test extends TestCase
{
    private function ctx(array $on = ['requests' => true, 'schedule' => true, 'lock' => true]): array
    {
        return $on + ['today' => '2026-12-01', 'admin' => true, 'departments' => ['d1' => 7], 'teams' => ['t1' => 'Field'],
            'ranges' => ['today' => ['2026-12-01', '2026-12-01'], 'this_month' => ['2026-12-01', '2026-12-01'], 'last_month' => ['2026-11-01', '2026-11-30'],
                'this_week' => ['2026-11-29', '2026-12-03'], 'last_week' => ['2026-11-22', '2026-11-26']],
            'weeks' => ['last_week' => ['2026-11-22', '2026-11-26'], 'this_week' => ['2026-11-29', '2026-12-03'], 'next_week' => ['2026-12-06', '2026-12-10']],
            'working' => [0, 1, 2, 3, 4], 'kinds' => ['leave', 'overtime', 'correction', 'shift_swap', 'schedule_change', 'leave_cancellation']];
    }

    public function testOffChangesNothingSent(): void
    {
        $off = $this->ctx(['requests' => false, 'schedule' => false, 'lock' => true]);
        // 3.31.191: the Egyptian examples are added to the instruction (docs/tasks/ai-prompts.md); with the sub-switches off, those of 3.31.172's queries only.
        $this->assertSame(Q::instruction(['admin' => true]), Q::instruction($off));
        $this->assertStringNotContainsString('requests_overdue', Q::instruction($off));
        $this->assertSame(Q::schema(), Q::schema($off));
        $this->assertSame(['attendance_totals', 'attendance_people', 'attendance_trend', 'leave_totals', 'leave_people', 'none'], Q::schema($off)['properties']['query']['enum']);
        // A stale pick of a new query, or a new field, is refused while off.
        $this->assertSame('out_of_scope', Q::validate(['query' => 'requests_overdue'], $off)['reason']);
        $this->assertSame('out_of_scope', Q::validate(['query' => 'schedule_day'], $off)['reason']);
        $this->assertSame('unclear', Q::validate(['query' => 'schedule_day', 'weekday' => 'sunday'], $off)['reason']);   // a field of part 2
        $this->assertSame('unclear', Q::validate(['query' => 'attendance_totals', 'kind' => 'leave'], $off)['reason']);
        $this->assertSame('unclear', Q::validate(['query' => 'attendance_totals', 'period' => 'custom', 'start' => '2026-11-01', 'end' => '2026-12-05'], $off)['reason']);
        $this->assertSame(AiSettings::DEFAULTS['requests'], 0);
        $this->assertSame(AiSettings::DEFAULTS['schedule'], 0);
        $this->assertSame(['value' => ['schedule' => 1], 'error' => ''], AiSettings::fromPost(['ai_per_user_day' => '20', 'ai_site_day' => '200', 'ai_summary_hour' => '7', 'ai_schedule_enabled' => '1']));
    }

    public function testEachSubSwitchOpensOnlyItsQueries(): void
    {
        $r = $this->ctx(['requests' => true, 'schedule' => false, 'lock' => true]);
        $this->assertContains('requests_overdue', Q::schema($r)['properties']['query']['enum']);
        $this->assertNotContains('schedule_day', Q::schema($r)['properties']['query']['enum']);
        $this->assertSame('out_of_scope', Q::validate(['query' => 'schedule_people'], $r)['reason']);
        $sc = $this->ctx(['requests' => false, 'schedule' => true, 'lock' => false]);
        $this->assertNotContains('schedule_changes', Q::schema($sc)['properties']['query']['enum']);
        $this->assertSame('no_lock', Q::validate(['query' => 'schedule_changes'], $sc)['reason']);
        $this->assertContains('next_week', Q::schema($sc)['properties']['period']['enum']);
        $this->assertNotContains('next_week', Q::schema($r)['properties']['period']['enum']);
        $this->assertStringContainsString('next_week', Q::instruction($sc));
    }

    public function testPeriodsAndTheFuture(): void
    {
        $c = $this->ctx();
        // next_week only for the schedule; attendance, leave and requests never after today.
        $p = Q::validate(['query' => 'schedule_people', 'period' => 'next_week', 'metric' => 'office_days', 'op' => 'lt', 'value' => 3], $c);
        $this->assertSame(['2026-12-06', '2026-12-10', 'lt', 3], [$p['start'], $p['end'], $p['op'], $p['value']]);
        $this->assertSame('future', Q::validate(['query' => 'attendance_totals', 'period' => 'next_week'], $c)['reason']);
        $this->assertSame('future', Q::validate(['query' => 'requests_totals', 'period' => 'next_week'], $c)['reason']);
        $this->assertSame('future', Q::validate(['query' => 'schedule_vs_attendance', 'period' => 'next_week'], $c)['reason']);
        $this->assertSame('future', Q::validate(['query' => 'attendance_totals', 'period' => 'custom', 'start' => '2026-11-01', 'end' => '2026-12-05'], $c)['reason']);
        $this->assertSame('future', Q::validate(['query' => 'none', 'reason' => 'future'], $c)['reason']);
        $this->assertSame('future', Q::validate(['query' => 'schedule_day', 'date' => '2027-01-01'], $c)['reason']);   // after next week
        $this->assertSame('future', Q::validate(['query' => 'schedule_people', 'period' => 'custom', 'start' => '2026-12-01', 'end' => '2026-12-13'], $c)['reason']);
        $this->assertFalse(Q::validate(['query' => 'schedule_people', 'period' => 'custom', 'start' => '2026-10-01', 'end' => '2026-11-15'], $c)['ok']);   // over 31 days
        // This week for the schedule keeps the whole week; plan against attendance stops today.
        $this->assertSame('2026-12-03', Q::validate(['query' => 'schedule_people', 'period' => 'this_week'], $c)['end']);
        $this->assertSame('2026-12-01', Q::validate(['query' => 'schedule_vs_attendance', 'period' => 'this_week'], $c)['end']);
        $this->assertSame('now', Q::validate(['query' => 'requests_overdue'], $c)['period']);
    }

    public function testWeekdaysResolveToWorkingDays(): void
    {
        $c = $this->ctx();
        $this->assertSame('2026-12-06', Q::validate(['query' => 'schedule_day', 'weekday' => 'sunday'], $c)['start']);   // the next Sunday
        $this->assertSame('2026-12-01', Q::validate(['query' => 'schedule_day', 'weekday' => 'tuesday'], $c)['start']);   // today counts
        $this->assertSame('2026-11-29', Q::validate(['query' => 'schedule_day', 'weekday' => 'sunday', 'period' => 'this_week'], $c)['start']);
        $this->assertSame('2026-11-23', Q::validate(['query' => 'schedule_day', 'weekday' => 'monday', 'period' => 'last_week'], $c)['start']);
        $this->assertSame('no_working_day', Q::validate(['query' => 'schedule_day', 'weekday' => 'friday'], $c)['reason']);
        $this->assertSame('no_working_day', Q::validate(['query' => 'schedule_day', 'date' => '2026-12-04'], $c)['reason']);
        $this->assertSame('2026-12-01', Q::validate(['query' => 'schedule_day'], $c)['start']);
        $this->assertSame('2026-11-30', Q::validate(['query' => 'schedule_day', 'period' => 'yesterday'], $c)['start']);
        $this->assertFalse(Q::validate(['query' => 'schedule_day', 'period' => 'last_week'], $c)['ok']);   // not one day: Gemini must name it
        $this->assertSame('future', Q::validate(['query' => 'attendance_totals', 'period' => 'next_week'], $this->ctx(['requests' => true, 'schedule' => false, 'lock' => false]))['reason']);
        $this->assertFalse(Q::validate(['query' => 'schedule_day', 'weekday' => 'someday'], $c)['ok']);
    }

    public function testKindsCategoriesAndGroups(): void
    {
        $c = $this->ctx();
        $this->assertSame('overtime', Q::validate(['query' => 'requests_people', 'kind' => 'overtime', 'metric' => 'all', 'op' => 'gt', 'value' => 3], $c)['kind']);
        $this->assertSame('out_of_scope', Q::validate(['query' => 'requests_totals', 'kind' => 'early_leave'], $c)['reason']);   // its feature is off
        $this->assertFalse(Q::validate(['query' => 'requests_totals', 'kind' => 'hr_letter'], $c)['ok']);
        $this->assertSame('waiting', Q::validate(['query' => 'requests_people', 'status' => 'waiting'], $c)['metric']);
        $this->assertSame('kind', Q::validate(['query' => 'requests_totals', 'group_by' => 'kind'], $c)['group_by']);
        $this->assertSame('none', Q::validate(['query' => 'requests_people', 'group_by' => 'kind'], $c)['group_by']);
        $this->assertSame('office', Q::validate(['query' => 'schedule_day', 'category' => 'office'], $c)['category']);
        $this->assertFalse(Q::validate(['query' => 'schedule_day', 'category' => 'beach'], $c)['ok']);
        $this->assertFalse(Q::validate(['query' => 'schedule_people', 'metric' => 'late'], $c)['ok']);
        $this->assertSame('out_of_scope', Q::validate(['query' => 'requests_totals', 'department' => 'd9'], $c)['reason']);
        $this->assertFalse(Q::validate(['query' => 'requests_totals', 'group_by' => 'department'], array_merge($c, ['admin' => false]))['ok']);
    }

    public function testRequestFactsMatchTheHub(): void
    {
        $this->assertSame('leave', R::kindOfType(HubReport::TYPE_CODES['legacy_vacation']));
        $this->assertSame('leave_cancellation', R::kindOfType(HubReport::TYPE_CODES['leave_cancellation']));
        $this->assertSame('', R::kindOfType(HubReport::TYPE_CODES['hr_letter']));
        $this->assertSame(['leave', 'legacy_vacation', 'overtime'], R::hubTypes('', ['leave', 'overtime', 'schedule_change']));
        $this->assertSame(['overtime'], R::hubTypes('overtime', ['leave']));
        $this->assertSame('leave_cancellation', R::kindOfStep('vacation', 'leave_cancellation'));
        $this->assertSame('leave', R::kindOfStep('vacation', 'leave'));
        $this->assertSame('correction', R::kindOfStep('attendance_correction', 'attendance_correction'));
        $row = R::add(R::add(R::zero(), HubReport::WAITING, 2), HubReport::APPROVED, 1);
        $this->assertSame(['all' => 3, 'waiting' => 2, 'approved' => 1, 'rejected' => 0, 'withdrawn' => 0, 'cancelled' => 0], $row);
        $this->assertSame(1, R::addChange(R::zero(), 'partial')['approved']);
        $this->assertSame(1, R::addChange(R::zero(), 'expired')['cancelled']);
        $this->assertSame(0, R::addChange(R::zero(), 'odd')['all']);
        // The overdue boundary: at the hours, not before; no start, never.
        $this->assertTrue(R::overdue(24.0, 24));
        $this->assertFalse(R::overdue(23.9, 24));
        $this->assertFalse(R::overdue(null, 24));
    }

    public function testCategoriesAndThePlanAgainstAttendance(): void
    {
        $office = ['Office'];
        $t = function (string $rule, bool $signIn, string $icon = '') { return ['attendance_rule' => $rule, 'requires_sign_in' => $signIn ? 1 : 0, 'icon' => $icon]; };
        $this->assertSame('office', S::category('Office', $t('attendance', true), $office));
        $this->assertSame('home', S::category('WFH', $t('attendance', true, '🏠'), $office));
        $this->assertSame('home', S::category('Remote', $t('attendance', true, '🏠'), $office));
        $this->assertSame('leave', S::category('Vacation', $t('leave', false), $office));
        $this->assertSame('business_trip', S::category('Training Course', $t('business_trip', false), $office));
        $this->assertSame('off', S::category('Day Off', $t('attendance', false), $office));
        $this->assertSame('not_set', S::category('', null, $office));
        $this->assertSame('not_set', S::category('Not Set', null, $office));
        $this->assertSame('office', S::category('Site', $t('attendance', true), ['Office', 'Site']));   // the office-minimum statuses
        $this->assertSame('other', S::category('Office', $t('attendance', true), ['Site']));
        // Truth table (owner, Q3).
        $this->assertSame('planned_office_present', S::versus('office', 'Late', true, true, true));
        $this->assertSame('planned_office_absent', S::versus('office', 'Absent', false, false, true));
        $this->assertSame('', S::versus('office', 'Pending', false, false, true));
        $this->assertSame('came_unplanned', S::versus('off', 'Not Scheduled', true, false, true));
        $this->assertSame('came_unplanned', S::versus('not_set', 'Not Scheduled', true, false, true));
        $this->assertSame('came_unplanned', S::versus('leave', 'Leave', true, false, true));
        $this->assertSame('came_unplanned', S::versus('home', 'Present', true, true, true));   // a home day signed in at a branch
        $this->assertSame('', S::versus('home', 'Present', true, false, true));
        $this->assertSame('came_unplanned', S::versus('not_set', 'Off Day', true, false, false));   // a non-working day
        $this->assertSame('', S::versus('off', 'Not Scheduled', false, false, true));
    }

    public function testFinalWeekChangesAreReadFromEveryFormat(): void
    {
        $e = S::lockedChange('schedule_locked_edit', '2026-12-02 | grid | Office → WFH (final week)');
        $this->assertSame([['date' => '2026-12-02', 'from' => 'Office', 'to' => 'WFH', 'how' => 'edit', 'source' => 'grid', 'ref_type' => '', 'ref_id' => 0]], $e);
        $this->assertSame([], S::lockedChange('schedule_locked_edit', '2026-12-02 | single | WFH → WFH (final week)'));   // nothing changed (G3)
        $this->assertSame('branch', S::lockedChange('schedule_locked_edit', '2026-12-02 | branch | Office → Office (final week)')[0]['how']);
        $this->assertSame('Not Set', S::lockedChange('schedule_locked_edit', '2026-12-02 | import | Not Set → Office (final week)')[0]['from']);
        $l = S::lockedChange('schedule_locked_by_leave', 'leave #12 | 2026-12-01, 2026-12-02 (final week)');
        $this->assertSame([['2026-12-01', '', '', 'leave', 12], ['2026-12-02', '', '', 'leave', 12]], array_map(function ($c) { return [$c['date'], $c['from'], $c['to'], $c['ref_type'], $c['ref_id']]; }, $l));
        $this->assertSame('legacy_vacation', S::lockedChange('schedule_locked_by_leave', 'legacy vacation #5 | 2026-12-01 (final week)')[0]['ref_type']);
        $this->assertSame(9, S::lockedChange('schedule_locked_by_leave_cancel', 'leave #9 from 2026-12-02 | 2026-12-02 (final week)')[0]['ref_id']);
        $f = S::lockedChange('schedule_locked_by_swap', 'swap #3 | 2026-12-01: Office → WFH, 2026-12-02: WFH → WFH (final week)');
        $this->assertSame([['2026-12-01', 'Office', 'WFH']], array_map(function ($c) { return [$c['date'], $c['from'], $c['to']]; }, $f));
        $this->assertSame([], S::lockedChange('schedule_locked_refused', '2 day(s) not saved (grid): the week is final'));
        $this->assertSame([], S::lockedChange('schedule_locked_by_magic', 'x #1 | 2026-12-01 (final week)'));
        $this->assertSame('2026-12-01: Office → Vacation, 2026-12-02', S::recordList(['2026-12-01', '2026-12-02'], ['2026-12-01' => ['Office', 'Vacation']]));
        // A status name with a separator is recorded without from and to, so the row still reads.
        $this->assertSame('2026-12-01', S::recordList(['2026-12-01'], ['2026-12-01' => ['Office', 'Site: A, B']]));
        $this->assertSame(1, count(S::lockedChange('schedule_locked_by_schedule_change', 'schedule change #4 | ' . S::recordList(['2026-12-01'], ['2026-12-01' => ['', 'Office']]) . ' (final week)')));
    }

    public function testListAnswersPassTheNumberCheck(): void
    {
        $sent = ['period' => ['start' => '2026-11-22', 'end' => '2026-11-26'], 'totals' => ['overdue' => 3, 'waiting' => 5, 'waiting_without_deadline' => 2],
            'rows' => [['kind' => 'leave', 'name' => 'Karim Nagi', 'since' => '2026-11-26', 'hours' => 29, 'approver' => 'Ahmed Samir', 'for' => '', 'administrators' => false]], 'rows_total' => 1];
        $ok = \WorkforceOne\Ai\ReportAnswer::read(['answer' => 'Karim Nagi has waited 29 working hours since 26 November; 3 are overdue.'], $sent);
        $this->assertSame('ok', $ok['status']);
        $this->assertSame('withheld', \WorkforceOne\Ai\ReportAnswer::read(['answer' => 'He waited 31 hours.'], $sent)['status']);
        $this->assertSame(\WorkforceOne\Ai\ReportAnswer::INSTRUCTION, \WorkforceOne\Ai\ReportAnswer::instruction(false));
        $this->assertStringContainsString('rows_total', \WorkforceOne\Ai\ReportAnswer::instruction(true));
    }
}
