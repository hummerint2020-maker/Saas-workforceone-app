<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Ai\PickRepair as R;
use WorkforceOne\Ai\ReportQueries as Q;

/** AI on reports 3.31.211: small slips in the pick are put right, never a different question answered (docs/tasks/ai-understanding.md §3, §4 A–C). */
final class AiPickRepairTest extends TestCase
{
    private const DEPTS = ['d1' => 'Sales', 'd2' => 'HR', 'd3' => 'IT Business Analysis'];

    /** Today: Thursday 10 December 2026. @return array<string,mixed> */
    private function ctx(bool $more = false, array $over = []): array
    {
        return $over + ['today' => '2026-12-10', 'admin' => true, 'departments' => ['d1' => 1, 'd2' => 2, 'd3' => 3], 'teams' => ['t1' => 'Field'],
            'ranges' => ['today' => ['2026-12-10', '2026-12-10'], 'yesterday' => ['2026-12-09', '2026-12-09'], 'this_week' => ['2026-12-06', '2026-12-10'],
                'last_week' => ['2026-11-29', '2026-12-03'], 'this_month' => ['2026-12-01', '2026-12-10'], 'last_month' => ['2026-11-01', '2026-11-30']]]
            + ($more ? ['requests' => true, 'schedule' => true, 'lock' => true, 'kinds' => ['leave', 'overtime'], 'working' => [0, 1, 2, 3, 4],
                'weeks' => ['last_week' => ['2026-11-29', '2026-12-03'], 'this_week' => ['2026-12-06', '2026-12-10'], 'next_week' => ['2026-12-13', '2026-12-17']]] : []);
    }

    /** @param array<string,mixed> $pick @return array<string,mixed> the plan, with the notes and the problem */
    private function plan(array $pick, string $q, bool $more = false, array $over = []): array
    {
        $c = $this->ctx($more, $over);
        $f = R::fix($pick, $c, $q, self::DEPTS, ['t1' => 'Field']);
        return ['notes' => $f['notes'], 'problem' => $f['problem'], 'pick' => $f['pick']] + Q::validate($f['pick'], $c, $q);
    }

    public function testTheMeasureIsTheOneAsked(): void
    {
        $p = $this->plan(['query' => 'attendance_trend', 'metric' => 'attendance_rate', 'period' => 'last_week'], 'Daily attendance trend last week');
        $this->assertSame([true, 'rate'], [$p['ok'], $p['metric']]);
        $p = $this->plan(['query' => 'attendance_people', 'metric' => 'leave_days'], 'أيام الإجازة لكل موظف');
        $this->assertSame(['leave_people', 'leave_days'], [$p['query'], $p['metric']]);
        // Left out: from the question's own words, else asked again; never the attendance rate.
        foreach (['مين مسجلش انصراف امبارح؟' => 'missing_sign_out', 'meen et2akhar aktar men 3 marrat?' => 'late', 'Who was absent last week?' => 'absent', 'إجمالي ساعات التأخير' => 'late_minutes'] as $q => $m) {
            $p = $this->plan(['query' => 'attendance_people', 'period' => 'yesterday'], $q);
            $this->assertSame($m, $p['metric'] ?? null, $q);
        }
        $p = $this->plan(['query' => 'attendance_totals'], 'إيه الأخبار؟');
        $this->assertSame(['metric', false], [$p['problem'], $p['ok']]);
        // Absent is not on leave.
        $p = $this->plan(['query' => 'leave_totals', 'metric' => 'leave_days', 'period' => 'last_month', 'department' => 'd1'], 'قسم المبيعات غاب كام يوم الشهر اللي فات؟');
        $this->assertSame(['attendance_totals', 'absent', 1], [$p['query'], $p['metric'], $p['department']]);
        $p = $this->plan(['query' => 'leave_totals', 'metric' => 'leave_days'], 'غياب وإجازات الشهر ده');
        $this->assertSame('leave_totals', $p['query'], 'leave is named too: the pick stays');
    }

    public function testTheCondition(): void
    {
        $p = $this->plan(['query' => 'attendance_people', 'metric' => 'absent', 'value' => 3], 'مين غاب ٣ أيام؟');
        $this->assertSame(['eq', 3], [$p['op'], $p['value']]);
        $p = $this->plan(['query' => 'attendance_people', 'metric' => 'absent', 'op' => 'gte', 'value' => '2'], 'Who was absent at least twice?');
        $this->assertSame(['gte', 2], [$p['op'], $p['value']]);
        $p = $this->plan(['query' => 'attendance_people', 'metric' => 'early_minutes', 'op' => 'gt'], 'مين مشي بدري؟');
        $this->assertSame(['gt', 0], [$p['op'], $p['value']]);
        $p = $this->plan(['query' => 'attendance_totals', 'metric' => 'absent', 'op' => 'gt', 'value' => 0], 'الغياب كام؟');
        $this->assertSame(['', null], [$p['op'], $p['value']], 'a total has no condition');
        $p = $this->plan(['query' => 'attendance_people', 'metric' => 'absent', 'op' => 'none', 'value' => 0, 'limit' => 0, 'department' => 'none', 'invented' => 'x'], 'الغياب لكل موظف');
        $this->assertSame([true, '', PHP_INT_MAX], [$p['ok'], $p['op'], $p['display_limit']], 'none and 0 are "not asked"; an unknown field is dropped');
    }

    public function testDays(): void
    {
        $day = function (array $pick, string $q, bool $more = false, array $over = []) { $p = $this->plan($pick + ['query' => 'attendance_people', 'metric' => 'absent', 'op' => 'gt', 'value' => 0], $q, $more, $over); return [$p['start'] ?? null, $p['end'] ?? null]; };
        $this->assertSame(['2026-12-03', '2026-12-03'], $day(['date' => '2026-12-03'], 'مين اتأخر يوم ٣ ديسمبر؟'));
        $this->assertSame(['2026-12-03', '2026-12-03'], $day(['weekday' => 'thursday', 'period' => 'last_week'], 'مين غاب الخميس اللي فات؟'));
        $this->assertSame(['2026-12-09', '2026-12-09'], $day(['weekday' => 'wednesday', 'period' => 'last_week'], 'مين غاب الأربع اللي فات؟'), 'the latest one that passed');
        $this->assertSame(['2026-12-02', '2026-12-02'], $day(['weekday' => 'wednesday', 'period' => 'last_week'], 'مين غاب الأربع الأسبوع اللي فات؟'));
        $this->assertSame(['2026-12-06', '2026-12-06'], $day(['weekday' => 'sunday'], 'مين غاب يوم الأحد؟'));
        $p = $this->plan(['query' => 'attendance_people', 'metric' => 'late', 'date' => 'tomorrow'], 'x');
        $this->assertSame('day', $p['problem']);
        // December to its end: up to today, and said.
        $p = $this->plan(['query' => 'attendance_totals', 'metric' => 'absent', 'period' => 'custom', 'start' => '2026-12-01', 'end' => '2026-12-31'], 'غياب شهر ١٢ كله');
        $this->assertSame(['2026-12-10', ['until_today']], [$p['end'], $p['notes']]);
        $p = $this->plan(['query' => 'attendance_totals', 'metric' => 'absent', 'period' => 'custom', 'start' => '2026-12-13', 'end' => '2026-12-17'], 'الغياب الأسبوع الجاي', true);
        $this->assertSame('future', $p['reason']);
        $this->assertSame('too_long', $this->plan(['query' => 'attendance_totals', 'metric' => 'attendance_rate', 'period' => 'custom', 'start' => '2026-01-01', 'end' => '2026-12-10'], 'نسبة الحضور السنة دي')['reason']);
    }

    public function testThePeriodInTheQuestionsWords(): void
    {
        $of = function (string $picked, string $q, array $more = []) { return $this->plan($more + ['query' => 'attendance_people', 'metric' => 'late', 'period' => $picked], $q)['pick']['period']; };
        $this->assertSame('this_week', $of('last_week', 'مين أكتر واحد اتأخر الأسبوع ده؟'));
        $this->assertSame('last_month', $of('this_month', 'Who was late last month?'));
        $this->assertSame('last_week', $of('this_week', 'meen et2akhar el esbo3 elly fat?'));
        $this->assertSame('last_week', $of('last_week', 'مين اتأخر؟'), 'none named: the pick stays');
        $this->assertSame('this_month', $of('this_month', 'الشهر ده زي الشهر اللي فات؟'), 'two named: the pick stays');
        $this->assertSame('this_month', $of('this_month', 'التأخير مقارنة بالشهر اللي فات', ['compare' => 'previous_month']));
    }

    public function testTheWeekdayThatIsToday(): void
    {
        $pick = ['query' => 'attendance_people', 'metric' => 'absent', 'op' => 'gt', 'value' => 0, 'language' => 'ar'];
        foreach ([['weekday' => 'thursday', 'period' => 'this_week'], ['date' => '2026-12-10']] as $d) {
            $p = $this->plan($pick + $d, 'مين غاب يوم الخميس؟');
            $this->assertSame([false, 'unclear', 'تقصد النهارده ولا الخميس اللي فات؟'], [$p['ok'], $p['reason'], $p['pick']['clarify']]);
        }
        $this->assertFalse($this->plan($pick + ['weekday' => 'thursday'], 'meen et2akhar youm el 5ames?')['ok']);
        $this->assertSame('Do you mean today or last Thursday?', $this->plan(['language' => 'en', 'weekday' => 'thursday'] + $pick, 'Who was absent on Thursday?')['pick']['clarify']);
        // Said, or already asked: answered.
        $this->assertTrue($this->plan($pick + ['date' => '2026-12-10'], 'مين غاب النهارده الخميس؟')['ok']);
        $this->assertTrue($this->plan($pick + ['date' => '2026-12-10'], 'مين غاب النهارده؟')['ok']);
        $this->assertTrue($this->plan($pick + ['weekday' => 'thursday'], 'الخميس', false, ['asked' => true])['ok']);
        $this->assertTrue($this->plan($pick + ['weekday' => 'sunday'], 'مين غاب يوم الأحد؟')['ok']);
        // The plan of a day is not a question about the past.
        $this->assertTrue($this->plan(['query' => 'schedule_day', 'metric' => 'office', 'weekday' => 'thursday'], 'مين في المكتب يوم الخميس؟', true)['ok']);
    }

    public function testPlaces(): void
    {
        $of = function (string $place, array $more = []) { return $this->plan($more + ['query' => 'attendance_totals', 'metric' => 'late', 'place' => $place], 'x'); };
        $this->assertSame(1, $of('المبيعات')['department']);
        $this->assertSame(1, $of('قسم المبيعات')['department']);
        $this->assertSame(2, $of('الموارد البشرية')['department']);
        $this->assertSame(3, $of('business analysis')['department']);
        $this->assertSame('Field', $of('Field team')['team']);
        $this->assertSame(1, $this->plan(['query' => 'attendance_totals', 'metric' => 'late', 'department' => 'Sales'], 'x')['department']);
        $this->assertSame(0, $of('الأقسام', ['group_by' => 'department'])['department']);
        // Not theirs, or not there: the same refusal, never everyone's figure.
        $this->assertSame([false, 'out_of_scope'], [$of('الحسابات')['ok'], $of('الحسابات')['reason']]);
        $this->assertSame('', R::place('Sa', self::DEPTS));
        $this->assertSame('', R::place('Sales', ['d1' => 'Sales', 'd2' => 'Sales']), 'two with the name: none is chosen');
        $p = $this->plan(['query' => 'attendance_totals', 'metric' => 'absent', 'group_by' => 'department'], 'أنهي قسم غيابه أكتر؟', false, ['admin' => false]);
        $this->assertSame([true, 'none', ['own_department']], [$p['ok'], $p['group_by'], $p['notes']]);
    }

    public function testRequestsAndTheSchedule(): void
    {
        $p = $this->plan(['query' => 'schedule_day', 'metric' => 'office', 'weekday' => 'sunday'], 'مين في المكتب يوم الأحد؟', true);
        $this->assertSame(['office', '2026-12-13'], [$p['category'], $p['start']]);
        $this->assertSame('2026-12-13', $this->plan(['query' => 'schedule_day', 'metric' => 'office', 'weekday' => 'sunday', 'period' => 'this_week'], 'كام واحد هيكون في المكتب يوم الأحد؟', true)['start']);
        $this->assertSame('2026-12-06', $this->plan(['query' => 'schedule_day', 'metric' => 'office', 'weekday' => 'sunday', 'period' => 'this_week'], 'مين كان في المكتب يوم الأحد؟', true)['start']);
        $this->assertSame('2026-12-06', $this->plan(['query' => 'schedule_day', 'metric' => 'office', 'weekday' => 'sunday', 'period' => 'this_week'], 'مين في المكتب يوم الأحد الأسبوع ده؟', true)['start']);
        $p = $this->plan(['query' => 'schedule_day', 'metric' => 'office', 'weekday' => 'sunday'], 'مين كان في المكتب يوم الأحد؟', true);
        $this->assertSame('2026-12-06', $p['start']);
        $p = $this->plan(['query' => 'schedule_day', 'metric' => 'office', 'category' => 'office', 'weekday' => 'sunday'], 'كام واحد في المكتب يوم الأحد؟', true);
        $this->assertSame('', $p['category'], 'how many: the count');
        $p = $this->plan(['query' => 'schedule_day', 'metric' => 'office', 'period' => 'this_week'], 'مين في المكتب الأسبوع ده؟', true);
        $this->assertSame(['schedule_people', 'office_days', 'gt'], [$p['query'], $p['metric'], $p['op']]);
        $p = $this->plan(['query' => 'schedule_people', 'category' => 'home', 'period' => 'next_week'], 'مين شغال من البيت الأسبوع الجاي؟', true);
        $this->assertSame([true, 'home_days', 'gt'], [$p['ok'], $p['metric'], $p['op']]);
        $p = $this->plan(['query' => 'schedule_people', 'metric' => 'office', 'op' => 'lt', 'value' => 3], 'مين عنده أقل من ٣ أيام مكتب؟', true);
        $this->assertSame(['office_days', 'lt'], [$p['metric'], $p['op']]);
        $p = $this->plan(['query' => 'leave_people', 'metric' => 'leave_days', 'period' => 'next_week'], 'مين إجازة الأسبوع الجاي؟', true);
        $this->assertSame(['schedule_people', 'leave_days', '2026-12-13'], [$p['query'], $p['metric'], $p['start']]);
        $p = $this->plan(['query' => 'requests_people', 'metric' => 'all', 'status' => 'waiting', 'kind' => 'overtime', 'op' => 'gt', 'value' => 0], 'مين عنده طلبات أوفرتايم مستنية؟', true);
        $this->assertSame(['waiting', 'overtime'], [$p['metric'], $p['kind']]);
        $p = $this->plan(['query' => 'requests_overdue'], 'الطلبات المتأخرة عند مين؟', true);
        $this->assertSame('requests_overdue', $p['query'], 'an overdue request is not lateness');
        // The sub-switches off: a stale pick is still refused, and no field of theirs gets in.
        $this->assertFalse($this->plan(['query' => 'schedule_day', 'weekday' => 'sunday'], 'x')['ok']);
        $this->assertSame('out_of_scope', $this->plan(['query' => 'schedule_day'], 'x')['reason']);
        $this->assertTrue($this->plan(['query' => 'attendance_people', 'metric' => 'late', 'kind' => 'leave', 'category' => 'office'], 'مين اتأخر؟')['ok']);
    }

    public function testComparedWith(): void
    {
        $this->assertSame(['2026-11-29', '2026-12-03'], Q::comparePeriod('this_week', '2026-12-06', '2026-12-10', 'previous_period'));
        $this->assertSame(['2026-10-01', '2026-10-31'], Q::comparePeriod('last_month', '2026-11-01', '2026-11-30', 'previous_month'), 'a whole month with the whole month before');
        $this->assertSame(['2026-10-01', '2026-10-31'], Q::comparePeriod('last_month', '2026-11-01', '2026-11-30', 'previous_period'));
        $this->assertSame(['2026-01-01', '2026-01-31'], Q::comparePeriod('custom', '2026-02-01', '2026-02-28', 'previous_period'));
        $this->assertSame(['2026-02-01', '2026-02-28'], Q::comparePeriod('custom', '2026-03-01', '2026-03-31', 'previous_month'));
        $this->assertSame(['2026-11-01', '2026-11-10'], Q::comparePeriod('this_month', '2026-12-01', '2026-12-10', 'previous_period'), 'part of a month with the same days');
        $this->assertSame(['2025-12-01', '2025-12-15'], Q::comparePeriod('this_month', '2026-01-01', '2026-01-15', 'previous_month'));
        $this->assertSame(['2026-12-09', '2026-12-09'], Q::comparePeriod('today', '2026-12-10', '2026-12-10', 'previous_period'));
    }

    public function testRankingsAndTheAuditCopy(): void
    {
        $p = $this->plan(['query' => 'attendance_people', 'metric' => 'late', 'sort' => 'desc', 'limit' => 1], 'مين أكتر واحد اتأخر الأسبوع ده؟');
        $this->assertTrue(Q::ranking($p, 'people'));
        $this->assertFalse(Q::ranking($this->plan(['query' => 'attendance_people', 'metric' => 'late', 'op' => 'gt', 'value' => 3], 'مين اتأخر أكتر من ٣ مرات؟'), 'people'));
        $this->assertFalse(Q::ranking($this->plan(['query' => 'attendance_people', 'metric' => 'absent', 'op' => 'gt', 'value' => 0], 'مين غاب؟'), 'people'));
        $this->assertSame('{"query":"attendance_people","value":3}', Q::safePick(['query' => 'attendance_people', 'metric' => 'salary of Mona', 'value' => 3, 'employee_name' => 'Mona', 'place' => 'x', 'start' => 'y'], $this->ctx()));
        $this->assertSame('', Q::safePick(['query' => 'none', 'reason' => 'unclear'], $this->ctx()));
    }

    /** The review of 3.31.211: each question with the pick that was read wrongly. */
    public function testTheReviewsQuestions(): void
    {
        $pp = function (array $pick, string $q, bool $more = true, array $over = []) { return $this->plan($pick + ['query' => 'attendance_people', 'metric' => 'absent', 'op' => 'gt', 'value' => 0], $q, $more, $over); };
        // 1. A coming day is not the last one.
        $p = $this->plan(['query' => 'leave_people', 'metric' => 'leave_days', 'weekday' => 'sunday', 'period' => 'next_week'], 'مين إجازة الأحد الجاي؟', true);
        $this->assertSame(['schedule_people', '2026-12-13', '2026-12-13'], [$p['query'], $p['start'], $p['end']]);
        $this->assertSame('2026-12-13', $this->plan(['query' => 'schedule_people', 'metric' => 'home_days', 'weekday' => 'sunday', 'period' => 'next_week'], 'مين هيشتغل من البيت يوم الأحد الجاي؟', true)['start']);
        $this->assertSame('2026-12-13', $this->plan(['query' => 'leave_people', 'metric' => 'leave_days', 'weekday' => 'sunday'], 'Who will be on leave next Sunday?', true)['start']);
        $this->assertSame('future', $pp(['weekday' => 'sunday'], 'مين غاب الأحد الجاي؟')['reason']);
        $this->assertFalse($pp(['weekday' => 'sunday'], 'Who is absent next Sunday?', false)['ok']);
        // 2. A date that was picked stays.
        $this->assertSame('2026-11-05', $pp(['date' => '2026-11-05', 'weekday' => 'thursday'], 'مين غاب أول خميس في الشهر اللي فات؟')['start']);
        $this->assertSame('2026-11-26', $pp(['date' => '2026-11-26', 'weekday' => 'thursday'], 'مين غاب الخميس قبل اللي فات؟')['start']);
        // 3. Several days are not one.
        foreach (['Who was absent on Sundays this month?', 'مين غاب أيام الأحد الشهر اللي فات؟', 'مين غاب كل أحد؟'] as $q) $this->assertSame('day', $pp(['weekday' => 'sunday', 'period' => 'this_month'], $q)['problem'], $q);
        // 4. A limit or a comparison is not the period.
        foreach (['كام يوم غاب أحمد لحد النهارده؟', 'How many absences did we have up to yesterday?', 'هل الغياب زاد عن الشهر اللي فات؟'] as $q)
            $this->assertSame('2026-12-01', $this->plan(['query' => 'attendance_totals', 'metric' => 'absent', 'period' => 'this_month'], $q)['start'], $q);
        // 5. Requests stay requests.
        $p = $this->plan(['query' => 'requests_people', 'metric' => 'pending_requests', 'kind' => 'overtime', 'status' => 'waiting', 'op' => 'gt', 'value' => 0], 'مين عنده طلبات أوفرتايم مستنية؟', true);
        $this->assertSame(['requests_people', 'waiting', 'overtime'], [$p['query'], $p['metric'], $p['kind']]);
        $p = $this->plan(['query' => 'requests_totals', 'metric' => 'approved_requests', 'kind' => 'overtime'], 'كام طلب أوفرتايم اتوافق عليه؟', true);
        $this->assertSame(['requests_totals', 'approved'], [$p['query'], $p['metric']]);
        // 6. The office is not a department.
        $this->assertTrue($this->plan(['query' => 'schedule_day', 'metric' => 'office', 'category' => 'office', 'period' => 'today', 'place' => 'المكتب'], 'مين في المكتب النهارده؟', true)['ok']);
        $this->assertTrue($pp(['place' => 'Mona', 'employee_name' => 'Mona'], 'Was Mona absent?')['ok']);
        $this->assertSame([true, '2026-12-09'], array_values(array_intersect_key($pp(['place' => 'الأربع اللي فات', 'weekday' => 'wednesday', 'period' => 'custom', 'start' => '2026-12-02', 'end' => '2026-12-02'], 'مين غاب الأربع اللي فات؟'), ['ok' => 1, 'start' => 1])));
        // 7. A condition is never dropped in silence.
        $p = $this->plan(['query' => 'attendance_totals', 'metric' => 'late', 'op' => 'gt', 'value' => 3], 'كام موظف اتأخر أكتر من ٣ مرات؟');
        $this->assertSame(['attendance_people', 'gt', 3], [$p['query'], $p['op'], $p['value']]);
        $p = $this->plan(['query' => 'attendance_totals', 'metric' => 'absent', 'op' => 'none', 'value' => 0], 'How many employees were absent this month?');
        $this->assertSame(['attendance_people', 'gt', 0], [$p['query'], $p['op'], $p['value']]);
        $p = $this->plan(['query' => 'attendance_totals', 'metric' => 'absent', 'group_by' => 'department', 'op' => 'gt', 'value' => 10], 'Which departments had more than 10 absences?');
        $this->assertSame(['department', 'gt', 10, false], [$p['group_by'], $p['op'], $p['value'], Q::ranking($p, 'groups')]);
        $this->assertSame(2, $this->plan(['query' => 'attendance_people', 'metric' => 'absent', 'op' => 'gt'], 'مين غاب أكتر من مرتين؟')['value']);
        $this->assertSame('condition', $this->plan(['query' => 'attendance_people', 'metric' => 'absent', 'op' => 'gt'], 'مين غاب أكتر من اللازم؟')['problem']);
        // 8. The negated forms.
        foreach (['Who was absent no more than 3 days?' => 'lte', 'مين غاب مش أكتر من ٣ أيام؟' => 'lte', 'مين غاب ٣ أيام أو أكتر؟' => 'gte', 'Who was absent not less than 3 days?' => 'gte', 'مين غاب أكتر من ٣ أيام؟' => 'gt', 'Who was absent 3 days?' => 'eq'] as $q => $op)
            $this->assertSame($op, $this->plan(['query' => 'attendance_people', 'metric' => 'absent', 'value' => 3], $q)['op'], $q);
        // 9. Leave by its other words.
        foreach (['كام يوم غياب مرضي الشهر ده؟', 'Vacation absences last month?', 'Which department has more leaves than absences?'] as $q) $this->assertSame('leave_totals', $this->plan(['query' => 'leave_totals', 'metric' => 'leave_days'], $q)['query'], $q);
        // 10. The place that was written wins; a close one is said.
        $of = function (array $pick, array $d, array $t = []) { return R::fix($pick + ['query' => 'attendance_totals', 'metric' => 'late'], $this->ctx(), 'x', $d, $t); };
        $this->assertSame('t1', $of(['place' => 'Support'], ['d1' => 'Support Operations'], ['t1' => 'Support'])['pick']['team']);
        $f = $of(['place' => 'Sales'], ['d1' => 'Sales Support']);
        $this->assertSame(['d1', ['near_place']], [$f['pick']['department'], $f['notes']]);
        $this->assertSame('d2', $of(['department' => 'd1', 'place' => 'الموارد البشرية'], self::DEPTS)['pick']['department']);
        $this->assertSame('out_of_scope', $this->plan(['query' => 'attendance_totals', 'metric' => 'late', 'department' => 'd1', 'place' => 'Marketing'], 'x')['reason']);
        $this->assertSame(['near_place'], $of(['department' => 'd1', 'place' => 'البيع بالجملة'], self::DEPTS)['notes']);
        // 14, 15.
        $this->assertSame(['2026-09-01', '2026-10-31'], Q::comparePeriod('custom', '2026-10-01', '2026-11-30', 'previous_month'));
        $this->assertSame(['2026-11-29', '2026-12-03'], $this->plan(['query' => 'attendance_totals', 'metric' => 'late', 'period' => 'custom', 'start' => '2026-12-06', 'end' => '2026-12-10', 'compare' => 'previous_period'], 'x')['compare']);
        $this->assertSame('early_minutes', $this->plan(['query' => 'attendance_people'], 'مين عمل انصراف مبكر؟')['metric']);
        $this->assertSame([], $this->plan(['query' => 'attendance_people', 'metric' => 'absent', 'group_by' => 'department'], 'Who was absent the most?', false, ['admin' => false])['notes']);
    }

    /** 3.31.212 (owner): "the most committed", "the most not committed". */
    public function testCommitted(): void
    {
        foreach ([['مين أكتر واحد ملتزم؟', 'desc', 1], ['مين أكتر واحد مش ملتزم؟', 'asc', 1], ['مين مش ملتزم؟', 'asc', 5], ['مين الملتزمين؟', 'desc', 5], ['مين أقل واحد ملتزم؟', 'asc', 1],
            ['meen aktar wa7ed moltazem?', 'desc', 5], ['Who is the least committed?', 'asc', 1], ['Who is not committed?', 'asc', 5]] as [$q, $sort, $limit]) {
            foreach (['punctuality_rate', 'late', 'commitment_rate'] as $m) {
                $p = $this->plan(['query' => 'attendance_people', 'metric' => $m, 'op' => 'gt', 'value' => 0, 'sort' => 'desc'], $q);
                $this->assertSame([true, 'commitment_rate', '', $sort, $limit], [$p['ok'], $p['metric'], $p['op'], $p['sort'], $p['limit']], $q);
            }
        }
        $this->assertSame('punctuality_rate', $this->plan(['query' => 'attendance_people', 'metric' => 'punctuality_rate'], 'مين أكتر واحد ملتزم بالمواعيد؟')['metric']);
        $this->assertSame('punctuality_rate', $this->plan(['query' => 'attendance_people', 'metric' => 'commitment_rate'], 'مين ملتزم بالمواعيد أكتر حد؟')['metric']);
        $p = $this->plan(['query' => 'attendance_people', 'metric' => 'commitment_rate', 'op' => 'lt', 'value' => 80], 'مين التزامه أقل من ٨٠؟');
        $this->assertSame(['lt', 80], [$p['op'], $p['value']]);
        $p = $this->plan(['query' => 'attendance_totals', 'metric' => 'punctuality_rate', 'group_by' => 'department'], 'أنهي قسم مش ملتزم؟');
        $this->assertSame(['attendance_totals', 'department', 'asc'], [$p['query'], $p['group_by'], $p['sort']]);
        $this->assertSame([80, 90], [Q::onAsk(['present' => 8, 'late' => 1, 'absent' => 1, 'net_minutes' => 90])['commitment_rate'], Q::onAsk(['present' => 8, 'net_minutes' => 90])['worked_minutes']]);
        $this->assertSame(0, Q::onAsk(['present' => 0])['commitment_rate']);
    }

    /** The review of 3.31.212. */
    public function testCommittedReview(): void
    {
        $c = function (array $pick, string $q, array $depts = self::DEPTS) { $f = R::fix($pick + ['query' => 'attendance_people', 'metric' => 'commitment_rate'], $this->ctx(), $q, $depts, []); return $f['pick'] + ['op' => '', 'value' => null, 'limit' => 0]; };
        foreach (['مين ماكانش ملتزم؟', 'مين مكنش ملتزم؟', 'مين ليس ملتزما؟', 'مين عديم الالتزام؟', 'مين قليل الالتزام؟', 'مين عنده عدم التزام؟', 'مين الموظفين الغير ملتزمين؟', 'مين أسوأ واحد في الالتزام؟', 'مين أضعف التزام؟',
            'meen aktar wa7ed mosh moltazem?', "Who isn't committed?", 'Who is not very committed?', 'Who has the lowest commitment?', 'Who has the worst commitment?', 'Who is less committed?', 'Who lacks commitment?'] as $q)
            foreach (['asc', 'desc'] as $picked) $this->assertSame('asc', $c(['sort' => $picked], $q)['sort'], $q);
        $this->assertSame('asc', $c(['sort' => 'asc'], 'مين بيستهتر في الالتزام؟')['sort'], 'not said in words we know: the pick stays');
        // The department called Compliance, and another measure beside it.
        $this->assertSame('absent', $c(['query' => 'attendance_totals', 'metric' => 'absent'], 'قسم الالتزام غاب كام يوم؟')['metric']);
        $this->assertSame('late', $c(['metric' => 'late', 'op' => 'gt', 'value' => 0], 'مين اتأخر في الالتزام؟', ['d1' => 'الالتزام'])['metric']);
        foreach ([['late', 'مين اتأخر أكتر من 3 مرات ومش ملتزم؟'], ['absent', 'مين مش ملتزم أكتر من 3 أيام؟']] as [$m, $q]) $this->assertSame([$m, 'gt', 3], [$c(['metric' => $m, 'op' => 'gt', 'value' => 3], $q)['metric'], 'gt', $c(['metric' => $m, 'op' => 'gt', 'value' => 3], $q)['value']], $q);
        // Conditions stay.
        foreach ([['مين نسبة التزامه تحت 80؟', 'lt', 80], ['Who has commitment below 80?', 'lt', 80], ['Who is 100% committed?', 'eq', 100]] as [$q, $op, $v]) { $p = $c(['op' => $op, 'value' => $v], $q); $this->assertSame([$op, $v, 0], [$p['op'], $p['value'], $p['limit']], $q); }
        $p = $c(['query' => 'attendance_totals', 'group_by' => 'department', 'op' => 'gt', 'value' => 90], 'Which departments have commitment above 90?');
        $this->assertSame(['attendance_totals', 'gt', 90], [$p['query'], $p['op'], $p['value']]);
        // A comparison stays one figure; a count is a count.
        $this->assertSame('attendance_totals', $c(['query' => 'attendance_totals', 'compare' => 'previous_month'], 'هل الالتزام الشهر ده أكتر من الشهر اللي فات؟')['query']);
        $this->assertSame('attendance_totals', $c(['query' => 'attendance_totals'], 'نسبة الالتزام أقل من الشهر اللي فات؟')['query']);
        $p = $c(['query' => 'attendance_totals'], 'كام موظف مش ملتزم؟');
        $this->assertSame(['attendance_people', 'lt', 100, 0], [$p['query'], $p['op'], $p['value'], $p['limit']]);
        $this->assertSame(['eq', 100], [$c([], 'عدد الموظفين الملتزمين')['op'], $c([], 'عدد الموظفين الملتزمين')['value']]);
        $this->assertSame(['punctuality_rate', 'asc'], [$c([], 'مين مش ملتزم بميعاده؟')['metric'], $c([], 'مين مش ملتزم بميعاده؟')['sort']]);
        // Hours are minutes.
        foreach ([['worked_minutes', 40, 'مين اشتغل أكتر من 40 ساعة الأسبوع ده؟', 2400], ['worked_minutes', 2400, 'مين اشتغل أكتر من 40 ساعة؟', 2400], ['worked_minutes', 200, 'Who worked more than 200 hours?', 12000], ['late_minutes', 1, 'مين اتأخر أكتر من ساعة؟', 60], ['late_minutes', 30, 'مين اتأخر أكتر من 30 دقيقة؟', 30]] as [$m, $v, $q, $want])
            $this->assertSame([true, $want], [$this->plan(['query' => 'attendance_people', 'metric' => $m, 'op' => 'gt', 'value' => $v], $q)['ok'], $this->plan(['query' => 'attendance_people', 'metric' => $m, 'op' => 'gt', 'value' => $v], $q)['value']], $q);
    }

    /** The second review of 3.31.212: a correct pick is never made worse. Today: Wednesday 23 December 2026. */
    public function testACorrectPickStays(): void
    {
        $over = ['today' => '2026-12-23', 'departments' => ['d1' => 1, 'd2' => 2, 'd3' => 3], 'ranges' => ['today' => ['2026-12-23', '2026-12-23'], 'yesterday' => ['2026-12-22', '2026-12-22'], 'this_week' => ['2026-12-20', '2026-12-24'],
            'last_week' => ['2026-12-13', '2026-12-17'], 'this_month' => ['2026-12-01', '2026-12-23'], 'last_month' => ['2026-11-01', '2026-11-30']],
            'weeks' => ['last_week' => ['2026-12-13', '2026-12-17'], 'this_week' => ['2026-12-20', '2026-12-24'], 'next_week' => ['2026-12-27', '2026-12-31']]];
        $run = function (array $pick, string $q, array $d = self::DEPTS, array $t = ['t1' => 'Field']) use ($over) {
            $c = $this->ctx(true, $over); $f = R::fix($pick + ['query' => 'attendance_people', 'period' => 'this_month'], $c, $q, $d, $t);
            return Q::validate($f['pick'], $c, $q) + ['notes' => $f['notes'], 'problem' => $f['problem'], 'op' => null, 'value' => null];
        };
        // 1. A condition with two numbers, or a number in words.
        foreach (['مين التزامه أقل من ٨٠٪ في آخر ٣٠ يوم؟', 'Who had commitment below 80% in the last 30 days?', 'مين التزامه أقل من ٨٠٪ في شهر ١١؟', 'مين التزامه أقل من تمانين في المية؟'] as $q) {
            $p = $run(['metric' => 'commitment_rate', 'op' => 'lt', 'value' => 80], $q);
            $this->assertSame([true, 'lt', 80, PHP_INT_MAX], [$p['ok'], $p['op'], $p['value'], $p['display_limit']], $q);
        }
        // 2. A weekday that passed, in the plan and in attendance.
        $day = function (array $pick, string $q) use ($run) { return $run($pick + ['query' => 'schedule_day', 'metric' => 'home', 'category' => 'home'], $q)['start']; };
        $this->assertSame('2026-12-20', $day(['weekday' => 'sunday', 'period' => 'this_week'], 'مين اشتغل من البيت يوم الأحد؟'));
        $this->assertSame('2026-12-20', $day(['weekday' => 'sunday', 'period' => 'this_week'], 'Who worked from home on Sunday?'));
        $this->assertSame('2026-12-21', $day(['weekday' => 'monday', 'period' => 'this_week', 'metric' => 'office', 'category' => 'office'], 'مين حضر المكتب يوم الاتنين؟'));
        $this->assertSame('2026-12-20', $day(['weekday' => 'sunday'], 'مين اشتغل من البيت الأحد اللي فات؟'));
        $this->assertSame('2026-12-22', $day(['weekday' => 'tuesday', 'period' => 'last_week'], 'مين كان من البيت التلات اللي فات؟'));
        $this->assertSame('2026-12-20', $day(['date' => '2026-12-27'], 'مين اشتغل من البيت يوم الأحد؟'));
        $this->assertSame('2026-12-20', $day(['weekday' => 'sunday', 'period' => 'next_week'], 'مين اشتغل من البيت يوم الأحد؟'));
        $this->assertSame('2026-12-27', $day(['date' => '2026-12-27'], 'مين هيشتغل من البيت يوم الأحد؟'));
        $this->assertSame([5, 1], [$run(['metric' => 'commitment_rate', 'sort' => 'asc', 'limit' => 1], 'مين ماكانش ملتزم الشهر اللي فات؟')['display_limit'], $run(['metric' => 'commitment_rate', 'sort' => 'asc', 'limit' => 1], 'مين أكتر واحد مش ملتزم؟')['display_limit']]);
        $this->assertSame('2026-12-27', $day(['weekday' => 'sunday', 'period' => 'this_week'], 'مين هيشتغل من البيت يوم الأحد؟'));
        $this->assertSame('2026-12-17', $run(['metric' => 'absent', 'weekday' => 'thursday', 'period' => 'this_week'], 'مين غاب الخميس؟')['start']);
        // 3. A longer department name.
        foreach ([['IT', ['d1' => 'Sales', 'd3' => 'IT Business Analysis'], 'd3', 3], ['المبيعات', ['d1' => 'Sales & Marketing'], 'd1', 1], ['HR', ['d2' => 'HR & Admin'], 'd2', 2], ['الحسابات', ['d1' => 'Finance', 'd2' => 'Accounting'], 'd2', 2]] as [$w, $d, $ref, $id])
            $this->assertSame([true, $id], [$run(['metric' => 'late', 'department' => $ref, 'place' => $w], 'x', $d)['ok'], $run(['metric' => 'late', 'department' => $ref, 'place' => $w], 'x', $d)['department'] ?? 0], $w);
        $this->assertSame([3, ['near_place']], [$run(['metric' => 'late', 'place' => 'IT'], 'x', ['d1' => 'Sales', 'd3' => 'IT Business Analysis'])['department'], $run(['metric' => 'late', 'place' => 'IT'], 'x', ['d1' => 'Sales', 'd3' => 'IT Business Analysis'])['notes']]);
        $this->assertSame('out_of_scope', $run(['metric' => 'late', 'department' => 'd1', 'place' => 'Marketing'], 'x', ['d1' => 'Sales'])['reason']);
        // 4. "Every department" is not "every Sunday".
        foreach (['غياب يوم الأحد في كل قسم', 'غياب يوم الأحد في كل الأقسام', 'Absences on Sunday for each department'] as $q) $this->assertSame(['', '2026-12-20'], [$run(['query' => 'attendance_totals', 'metric' => 'absent', 'group_by' => 'department', 'weekday' => 'sunday', 'period' => 'this_week'], $q)['problem'], $run(['query' => 'attendance_totals', 'metric' => 'absent', 'group_by' => 'department', 'weekday' => 'sunday', 'period' => 'this_week'], $q)['start']], $q);
        $this->assertSame('day', $run(['metric' => 'absent', 'weekday' => 'sunday'], 'مين غاب كل يوم أحد؟')['problem']);
        // 5. A condition that is not computed is said.
        $p = $run(['query' => 'requests_overdue', 'metric' => 'waiting', 'op' => 'gt', 'value' => 3], 'طلبات مستنية أكتر من ٣ أيام عند مين؟');
        $this->assertSame([true, '', ['no_condition']], [$p['ok'], $p['op'], $p['notes']]);
        // 6. Who came, on time or late.
        foreach (['مين حضر امبارح؟' => 'attended', 'مين وصل في الموعد امبارح؟' => 'present', 'meen geh fel ma3ad ennaharda?' => 'present', 'مين جه بدري النهارده؟' => 'present', 'Who came yesterday?' => 'attended'] as $q => $m) $this->assertSame($m, $run(['metric' => 'present', 'op' => 'gt', 'value' => 0], $q)['metric'], $q);
        $this->assertSame(['attendance_trend', 'present'], [$run(['query' => 'attendance_trend', 'metric' => 'attended'], 'كام واحد حضر كل يوم؟')['query'], $run(['query' => 'attendance_trend', 'metric' => 'attended'], 'كام واحد حضر كل يوم؟')['metric']]);
        $this->assertSame('commitment_rate', $run(['metric' => 'attended'], 'مين ملتزم بالحضور؟')['metric']);
        $this->assertSame(9, Q::onAsk(['present' => 7, 'late' => 2])['attended']);
        foreach (['مين جه بدري امبارح؟' => 'present', 'Who arrived early yesterday?' => 'present', 'مين مشي بدري امبارح؟' => 'early_minutes'] as $q => $m) $this->assertSame($m, $run(['metric' => 'early_minutes', 'op' => 'gt', 'value' => 0], $q)['metric'], $q);
        // The third review: what the fixes above took too far.
        $people = function (array $pick, string $q) use ($run) { return $run($pick + ['query' => 'schedule_people', 'op' => 'gt', 'value' => 0, 'weekday' => 'thursday', 'period' => 'this_week'], $q)['start']; };
        $this->assertSame(['2026-12-24', '2026-12-24', '2026-12-17'], [$people(['metric' => 'home_days'], 'مين هيشتغل من البيت يوم الخميس؟'), $people(['metric' => 'leave_days'], 'مين إجازة يوم الخميس؟'), $people(['metric' => 'home_days'], 'مين اشتغل من البيت يوم الخميس؟')]);
        $this->assertSame('2026-12-24', $run(['query' => 'schedule_changes', 'metric' => 'changes', 'weekday' => 'thursday', 'period' => 'this_week'], 'إيه اللي اتغير في جدول يوم الخميس؟')['start']);
        $this->assertSame(['2026-12-24', '2026-12-28', '2026-12-28', '2026-12-24'], [$day(['date' => '2026-12-24'], 'مين كان المفروض يشتغل من البيت بكرة؟'), $day(['date' => '2026-12-28', 'metric' => 'leave', 'category' => 'leave'], 'مين كان واخد إجازة يوم ٢٨ ديسمبر؟'),
            $day(['date' => '2026-12-28', 'metric' => 'leave', 'category' => 'leave'], 'Who had leave booked for 28 December?'), $day(['weekday' => 'thursday', 'period' => 'this_week', 'metric' => 'office', 'category' => 'office'], 'مين راح يكون في المكتب يوم الخميس؟')]);
        foreach ([['قسم التسويق', 'المبيعات والتسويق'], ['Customer Support', 'Support']] as [$w, $name]) $this->assertTrue($run(['metric' => 'late', 'department' => 'd1', 'place' => $w], 'x', ['d1' => $name])['ok'], $w);
        $this->assertTrue($run(['metric' => 'late', 'place' => 'قسم التسويق'], 'x', ['d1' => 'المبيعات والتسويق'])['ok']);
        foreach (['الـ IT', 'الـIT'] as $w) $this->assertSame(3, $run(['metric' => 'late', 'place' => $w], 'x', ['d1' => 'Sales', 'd3' => 'IT Business Analysis'])['department']);
        $this->assertSame([], $run(['metric' => 'late', 'department' => 'd2', 'place' => 'الـ HR'], 'x')['notes']);
        foreach (['كام يوم حضر أحمد من غير تأخير؟', 'Who was not late yesterday?', 'مين ماتأخرش النهارده؟', 'مين جه مظبوط امبارح؟'] as $q) $this->assertSame('present', $run(['metric' => 'present', 'op' => 'gt', 'value' => 0], $q)['metric'], $q);
        foreach (['مين أكتر واحد ملتزم في الوقت الحالي؟', 'Who was the most committed in early December?'] as $q) $this->assertSame('commitment_rate', $run(['metric' => 'commitment_rate', 'sort' => 'desc', 'limit' => 1], $q)['metric'], $q);
        $this->assertSame('absent', $run(['metric' => 'absent', 'sort' => 'desc', 'limit' => 1], 'مين أكتر واحد بيغيب ومش ملتزم؟')['metric']);
        $this->assertSame([0, 1, 1], [$run(['metric' => 'absent', 'op' => 'gt', 'value' => 1], 'مين غاب امبارح؟')['value'], $run(['metric' => 'absent', 'op' => 'gt', 'value' => 1], 'مين غاب أكتر من مرة؟')['value'], $run(['metric' => 'absent', 'op' => 'gt', 'value' => 1], 'Who was absent more than once?')['value']]);
        $this->assertSame('2026-12-21', $run(['metric' => 'absent', 'date' => '2026-12-14', 'weekday' => 'monday'], 'مين غاب الاتنين اللي فات؟')['start']);
        foreach (['Who was late more than 3 times this month?' => 'en', 'Who will be late tomorrow?' => 'en', 'meen et2akhar ennaharda?' => 'ar', 'el ghiab kam el shahr da?' => 'ar', 'meen 3ando agazat?' => 'ar', 'مين اتأخر last month؟' => 'ar'] as $q => $l) $this->assertSame($l, Q::answerLanguage(['language' => 'ar'], $q), $q);
        // 7. The team, not also the department of the same name.
        $p = $run(['query' => 'attendance_totals', 'metric' => 'late', 'team' => 't1', 'place' => 'فريق المبيعات'], 'تأخير فريق المبيعات', self::DEPTS, ['t1' => 'Sales']);
        $this->assertSame([0, 'Field'], [$p['department'], $p['team']]);
        // 8, 9, 10.
        $this->assertSame('punctuality_rate', $run(['metric' => 'punctuality_rate'], 'meen aktar wa7ed moltazem bel mawa3id?')['metric']);
        $this->assertSame('attendance_rate', $run(['query' => 'attendance_totals', 'metric' => 'attendance_rate'], 'نسبة الحضور والالتزام الشهر ده')['metric']);
        foreach (['مين غاب بإذن الشهر ده؟', 'Who had an excused absence this month?'] as $q) $this->assertSame('leave_people', $run(['query' => 'leave_people', 'metric' => 'leave_days', 'op' => 'gt', 'value' => 0], $q)['query'], $q);
        // 11. How many people, with a condition on a rate or on hours.
        foreach ([['commitment_rate', 'lt', 50, 'كام موظف التزامه أقل من ٥٠؟', 50], ['attendance_rate', 'lt', 80, 'كام موظف نسبة حضوره أقل من ٨٠؟', 80], ['worked_minutes', 'gt', 40, 'كام موظف اشتغل أكتر من ٤٠ ساعة؟', 2400]] as [$m, $op, $v, $q, $want]) {
            $p = $run(['query' => 'attendance_totals', 'metric' => $m, 'op' => $op, 'value' => $v], $q);
            $this->assertSame(['attendance_people', $m, $op, $want], [$p['query'] ?? '', $p['metric'] ?? '', $p['op'], $p['value']], $q);
        }
    }
}
