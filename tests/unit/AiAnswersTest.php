<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Ai\Gemini;
use WorkforceOne\Ai\Groq;
use WorkforceOne\Ai\ReportAnswer as A;
use WorkforceOne\Ai\ReportFacts as F;
use WorkforceOne\Ai\ReportQueries as Q;
use WorkforceOne\Ai\WeeklySummary as W;

/** AI reports: answers that say what stands out (3.31.201, docs/tasks/ai-answers.md). Made-up names. */
final class AiAnswersTest extends TestCase
{
    /** @param array<string,mixed> $over @return array<string,mixed> */
    private function res(array $over = []): array
    {
        return $over + ['kind' => 'people', 'metric' => 'late', 'people' => 23, 'period' => ['start' => '2026-12-01', 'end' => '2026-12-10'], 'compare_period' => null, 'scope' => ['department' => 'all', 'team' => '', 'employee' => ''],
            'filter' => ['metric' => 'late', 'op' => 'gt', 'value' => 0], 'columns' => ['late', 'absent', 'late_minutes'], 'totals' => ['late' => 20, 'absent' => 8], 'previous' => null, 'change' => null, 'rows_total' => 6, 'rows' => [
                ['name' => 'Ali Zaki', 'department' => 'Sales', 'late' => 6, 'absent' => 1, 'late_minutes' => 135], ['name' => 'Sara Adel', 'department' => 'Sales', 'late' => 5, 'absent' => 0, 'late_minutes' => 60],
                ['name' => 'Omar Hassan', 'department' => 'Sales', 'late' => 4, 'absent' => 0, 'late_minutes' => 50], ['name' => 'Mona Fouad', 'department' => 'Ops', 'late' => 2, 'absent' => 3, 'late_minutes' => 20],
                ['name' => 'Nour Ashraf', 'department' => 'Ops', 'late' => 1, 'absent' => 0, 'late_minutes' => 9], ['name' => 'Rana Maged', 'department' => 'Store', 'late' => 1, 'absent' => 0, 'late_minutes' => 9]]];
    }

    public function testPeopleFacts(): void
    {
        $this->assertSame(['6 of 23 employees were late in 1–10 December 2026.', 'Most: Ali Zaki (6 times, 2 h 15 min), Sara Adel (5 times, 1 h), Omar Hassan (4 times, 50 min).',
            'The first three account for 79% of all late arrivals.', 'The department with most of them is Sales: 3 of 6.', 'Also with absences: Mona Fouad (3 days), Ali Zaki (1 day).'], F::build($this->res(), 'en'));
        $ar = F::build($this->res(), 'ar');
        $this->assertSame('٦ موظفين من ٢٣ اتأخروا في الفترة ١–١٠ ديسمبر ٢٠٢٦.', $ar[0]);
        $this->assertStringContainsString('Ali Zaki (٦ مرات، ساعتين و١٥ دقيقة)', $ar[1]);
        $this->assertSame('أول ٣ عليهم ٧٩٪ من إجمالي التأخير.', $ar[2]);
        // Not every row is here: nothing is counted from a part.
        $part = F::build($this->res(['rows_total' => 60]), 'en');
        $this->assertCount(3, $part, implode(' ', $part));
        $this->assertStringNotContainsString('%', implode(' ', $part));
        // Nobody.
        $none = ['rows' => [], 'rows_total' => 0];
        $this->assertSame(['محدش اتأخر في الفترة ١–١٠ ديسمبر ٢٠٢٦.'], F::build($this->res($none), 'ar'));
        $this->assertSame(['Nobody was late more than 3 times in 1–10 December 2026.'], F::build($this->res($none + ['filter' => ['metric' => 'late', 'op' => 'gt', 'value' => 3]]), 'en'));
        $this->assertSame(['Nobody had missing sign-outs in 1–10 December 2026.'], F::build($this->res($none + ['metric' => 'missing_sign_out', 'filter' => ['metric' => 'missing_sign_out', 'op' => 'gt', 'value' => 0]]), 'en'));
        // One person: singular.
        $one = ['rows' => [$this->res()['rows'][4]], 'rows_total' => 1];
        $this->assertSame('موظف واحد من ٢٣ اتأخر في الفترة ١–١٠ ديسمبر ٢٠٢٦.', F::build($this->res($one), 'ar')[0]);
        // "The best 5" of many with the same rate is not a first five.
        $rows = array_map(function ($n) { return ['name' => $n, 'department' => 'Ops', 'punctuality_rate' => 100]; }, ['A A', 'B B', 'C C']);
        $this->assertSame(['Punctuality rate in 1–10 December 2026 is the same (100%) for A A, B B, C C and 9 more.'], F::build($this->res(['filter' => null, 'metric' => 'punctuality_rate', 'rows' => $rows, 'rows_total' => 23, 'tied_first' => 12]), 'en'));
    }

    public function testTotalsSayHowTheyCompare(): void
    {
        $t = ['attendance_rate' => 91, 'punctuality_rate' => 80, 'present' => 160, 'late' => 40, 'absent' => 20, 'late_minutes' => 600, 'early_minutes' => 0, 'missing_sign_out' => 0];
        $r = $this->res(['kind' => 'totals', 'metric' => 'attendance_rate', 'filter' => null, 'rows' => [], 'rows_total' => 0, 'totals' => $t,
            'context' => ['before' => ['period' => ['start' => '2026-11-01', 'end' => '2026-11-10'], 'attendance_rate' => 95, 'punctuality_rate' => 81]] + F::scopeContext(['Sales' => ['people' => 8, 'rate' => 86], 'Ops' => ['people' => 8, 'rate' => 97], 'Tiny' => ['people' => 2, 'rate' => 40]],
                ['2026-12-01' => ['present' => 5, 'late' => 0, 'absent' => 0, 'rate' => 100], '2026-12-02' => ['present' => 3, 'late' => 0, 'absent' => 2, 'rate' => 60], '2026-12-03' => ['present' => 1, 'late' => 0, 'absent' => 1, 'rate' => 50], '2026-12-06' => ['present' => 4, 'late' => 0, 'absent' => 1, 'rate' => 80]])]);
        $en = F::build($r, 'en');
        $this->assertSame('Attendance rate in 1–10 December 2026: 91%.', $en[0]);
        $this->assertSame('Attendance rate went down from 95% to 91% compared with 1–10 November 2026.', $en[1]);
        $all = implode(' ', $en);
        $this->assertStringContainsString('lowest attendance rate is in Sales (86%), the highest in Ops (97%)', $all);
        $this->assertStringNotContainsString('Tiny', $all, 'a group under 3 people is never named');
        $this->assertStringContainsString('lowest day was Wednesday 2 December (60%)', $all, 'a day with 2 people is not compared');
        // Under 2 points: "close to", not a change.
        $r['context']['before']['attendance_rate'] = 92;
        $this->assertStringContainsString('is close to 1–10 November 2026 (92%)', F::build($r, 'en')[1]);
        // Asked for: before and now, and what moved most.
        $r['context'] = [];
        $r['compare_period'] = ['start' => '2026-11-01', 'end' => '2026-11-10'];
        $r['change'] = W::change($t, ['attendance_rate' => 92, 'punctuality_rate' => 90, 'present' => 180, 'late' => 20, 'absent' => 19, 'late_minutes' => 200, 'early_minutes' => 0, 'missing_sign_out' => 0]);
        $this->assertStringContainsString('التأخير زاد من ٢٠ مرة لـ٤٠ مرة.', implode(' ', F::build($r, 'ar')));
        // Nothing recorded: never "0%".
        $r['totals'] = array_fill_keys(array_keys($t), 0);
        $this->assertSame(['No attendance or absence is recorded in 1–10 December 2026.'], F::build($r, 'en'));
    }

    public function testGroupsTrendAndLists(): void
    {
        $g = $this->res(['kind' => 'groups', 'group_by' => 'department', 'filter' => null, 'totals' => ['late' => 20], 'rows' => [['name' => 'Sales', 'late' => 15], ['name' => 'Ops', 'late' => 3], ['name' => 'Store', 'late' => 2]], 'rows_total' => 3]);
        $this->assertSame(['Highest late arrivals in 1–10 December 2026: Sales (15 late arrivals); lowest: Store (2 late arrivals).', 'Sales alone accounts for 75% of the total (20 late arrivals).'], F::build($g, 'en'));
        $this->assertCount(1, F::build(['group_by' => 'team'] + $g, 'en'), 'teams can share people: no share of the total');
        $tr = $this->res(['kind' => 'trend', 'metric' => 'rate', 'filter' => null, 'totals' => null, 'rows_total' => 3, 'rows' => [['date' => '2026-12-06', 'rate' => 95, 'present' => 19, 'late' => 0, 'absent' => 1], ['date' => '2026-12-07', 'rate' => null, 'present' => 0, 'late' => 0, 'absent' => 0],
            ['date' => '2026-12-08', 'rate' => 80, 'present' => 12, 'late' => 4, 'absent' => 4]]]);
        $this->assertSame('أقل يوم: التلات ٨ ديسمبر (٨٠٪، ٤ أيام غياب)، وأعلى يوم: الأحد ٦ ديسمبر (٩٥٪).', F::build($tr, 'ar')[1]);
        $od = $this->res(['kind' => 'list', 'metric' => 'overdue', 'filter' => null, 'totals' => ['overdue' => 3, 'waiting' => 7, 'waiting_without_deadline' => 1], 'rows_total' => 3, 'rows' => [
            ['kind' => 'overtime', 'name' => 'Ali Zaki', 'department' => 'Sales', 'since' => '2026-12-06', 'hours' => 30, 'approver' => 'Mona Fouad', 'administrators' => false], ['kind' => 'leave', 'name' => 'Sara Adel', 'department' => 'Sales', 'since' => '2026-12-07', 'hours' => 26, 'approver' => 'Mona Fouad', 'administrators' => false],
            ['kind' => 'leave', 'name' => 'Omar Hassan', 'department' => 'Sales', 'since' => '2026-12-08', 'hours' => 25, 'approver' => '', 'administrators' => true]]]);
        $this->assertSame(['3 overdue requests now of 7 waiting.', "Longest waiting: Ali Zaki's overtime request, with Mona Fouad since Sunday 6 December (30 working hours).", 'Most of them wait with Mona Fouad (2 of 3).'], F::build($od, 'en'));
        $day = $this->res(['kind' => 'totals', 'metric' => 'office', 'filter' => null, 'period' => ['start' => '2026-12-13', 'end' => '2026-12-13'], 'totals' => ['office' => 9, 'home' => 3, 'leave' => 2, 'business_trip' => 0, 'off' => 0, 'not_set' => 0, 'office_share' => 64, 'people' => 14]]);
        $this->assertSame(['٩ من ١٤ في المكتب يوم الأحد ١٣ ديسمبر ٢٠٢٦ (٦٤٪).', 'والباقي: ٣ شغالين من البيت، ٢ في إجازة.'], F::build($day, 'ar'));
        // A name that was not in the rows sent (the first 20) never leaves in a fact.
        $rows = [];
        for ($i = 0; $i < 60; $i++) $rows[] = ['kind' => 'leave', 'name' => "P$i", 'department' => 'Ops', 'since' => '2026-12-06', 'hours' => 30, 'approver' => $i < 20 ? "M$i" : 'Hidden Person', 'administrators' => false];
        $this->assertStringNotContainsString('Hidden Person', implode(' ', F::build(['rows' => $rows, 'rows_total' => 60] + $od, 'en')));
    }

    public function testTheEarlierPeriodOfAnUnaskedComparison(): void
    {
        $this->assertSame(['2026-11-29', '2026-12-03'], F::before('this_week', '2026-12-06', '2026-12-10'), 'the same weekdays a week back');
        $this->assertSame(['2026-11-01', '2026-11-10'], F::before('this_month', '2026-12-01', '2026-12-10'));
        $this->assertSame(['2026-10-01', '2026-10-31'], F::before('last_month', '2026-11-01', '2026-11-30'), 'a whole month: the whole month before');
        $this->assertSame(['2026-02-01', '2026-02-28'], F::before('custom', '2026-03-01', '2026-03-30'));
        $this->assertNull(F::before('today', '2026-12-10', '2026-12-10'), 'one day is not compared: it is not over yet');
        $this->assertNull(F::before('custom', '2026-12-03', '2026-12-09'));
    }

    public function testPointsAreCheckedOneByOne(): void
    {
        $sent = ['facts' => F::build($this->res(), 'en')] + $this->res();
        $sent['rows'][0]['late_minutes_text'] = '2 h 15 min';   // as air_labels() writes it
        $r = A::readAnswer(['answer' => '6 of 23 employees were late.', 'points' => ['- Ali Zaki was late 6 times, 2 h 15 min in all.', 'Ali Zaki was late 4 times.', 'Sales has 88% of them.', 'Sales has 3 of the 6.', '', 5, 'Sales has 3 of the 6.', '<b>79%</b> of late arrivals come from three people.', 'A fourth point about 6.']], $sent);
        $this->assertSame('ok', $r['status']);
        $this->assertSame(['Ali Zaki was late 6 times, 2 h 15 min in all.', 'Sales has 3 of the 6.', '79% of late arrivals come from three people.'], $r['points'], 'someone else\'s number, a made-up number, a repeat and a fourth point are left out');
        $this->assertTrue(A::namedNumbersOk('وAli Zaki ٦ مرات', $sent));
        $this->assertFalse(A::namedNumbersOk('وAli Zaki ٥ مرات', $sent));
        $this->assertTrue(A::namedNumbersOk('Ali Zaki has 6 of the 20 late arrivals', $sent), 'the totals are allowed beside a name');
        $bad = A::readAnswer(['answer' => '77 people were late.', 'points' => ['Sales has 3 of the 6.']], $sent);
        $this->assertSame(['text' => '', 'points' => [], 'status' => 'withheld'], $bad, 'a wrong main answer still withholds everything');
        $this->assertSame([], A::readAnswer(['answer' => '6 were late.'], $sent)['points'], 'no points is fine');
    }

    public function testTheRequests(): void
    {
        $s = A::answerSchema();
        $this->assertSame(['answer', 'points'], $s['required']);
        $g = Groq::body('I', [], $s)['response_format']['json_schema']['schema'];
        $this->assertSame(['array', 'string'], [$g['properties']['points']['type'], $g['properties']['points']['items']['type']]);
        $this->assertSame('ARRAY', Gemini::body('I', [], $s, 'gemini-3.5-flash-lite')['generationConfig']['responseSchema']['properties']['points']['type']);
        foreach (['"facts"', '"points"', 'labels', 'Never guess a reason'] as $x) $this->assertStringContainsString($x, A::INSTRUCTION);
        $this->assertSame(['late' => 'تأخير'], F::labels(['late', 'whatever'], 'ar'));
    }

    public function testAGoodPickIsNotRefusedForItsForm(): void
    {
        $c = ['today' => '2026-12-10', 'admin' => true, 'departments' => [], 'teams' => [], 'ranges' => ['this_month' => ['2026-12-01', '2026-12-10']]];
        $this->assertSame('rate', Q::validate(['query' => 'attendance_trend', 'period' => 'this_month', 'metric' => 'attendance_rate'], $c)['metric'] ?? null);
        $this->assertSame('attendance_rate', Q::validate(['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'rate'], $c)['metric'] ?? null);
        $this->assertSame(3, Q::validate(['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'late', 'op' => 'gt', 'value' => '3'], $c)['value'] ?? null);
        $this->assertFalse(Q::validate(['query' => 'attendance_people', 'metric' => 'late', 'op' => 'gt', 'value' => '3x'], $c)['ok']);
        $p = Q::validate(['query' => 'attendance_totals', 'period' => 'custom', 'start' => '2026-12-01', 'end' => '2026-12-31'], $c);
        $this->assertSame('2026-12-10', $p['end'] ?? null, 'this month by its dates: up to today');
        $this->assertFalse(Q::validate(['query' => 'attendance_totals', 'period' => 'custom', 'start' => '2026-12-05', 'end' => '2026-12-20'], $c)['ok'], 'the future is still refused');
    }

    public function testWeekFacts(): void
    {
        $cur = ['attendance_rate' => 91, 'punctuality_rate' => 80, 'present' => 160, 'late' => 40, 'absent' => 20, 'late_minutes' => 600];
        $prev = ['attendance_rate' => 95, 'punctuality_rate' => 85, 'present' => 170, 'late' => 30, 'absent' => 10, 'late_minutes' => 400];
        $f = implode(' ', F::week(['week' => ['start' => '2026-11-29', 'end' => '2026-12-03'], 'previous_week' => ['start' => '2026-11-22', 'end' => '2026-11-26'], 'attendance' => ['cur' => $cur, 'prev' => $prev, 'change' => W::change($cur, $prev)],
            'departments' => [['name' => 'Sales', 'attendance_rate' => 86, 'before' => 96, 'diff' => 10, 'direction' => 'down'], ['name' => 'Ops', 'attendance_rate' => 97, 'before' => 97, 'diff' => 0, 'direction' => 'same']]], 'en'));
        $this->assertStringContainsString('went down from 95% to 91%', $f);
        $this->assertStringContainsString('The biggest drop is in Sales: from 96% to 86%.', $f);
        $this->assertStringContainsString('"facts"', W::INSTRUCTION);
    }
}
