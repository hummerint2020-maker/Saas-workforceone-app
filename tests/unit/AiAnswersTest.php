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
            'The first three account for 75% of all late arrivals.', 'The department with the largest number of them is Sales: 3 of 6.', 'Also with absences: Mona Fouad (3 days), Ali Zaki (1 day).'], F::build($this->res(), 'en'));
        $ar = F::build($this->res(), 'ar');
        $this->assertSame('٦ موظفين من ٢٣ اتأخروا في الفترة ١–١٠ ديسمبر ٢٠٢٦.', $ar[0]);
        $this->assertStringContainsString('Ali Zaki (٦ مرات، ساعتين و١٥ دقيقة)', $ar[1]);
        $this->assertSame('أول ٣ عليهم ٧٥٪ من إجمالي التأخير.', $ar[2]);
        // Not every row is here: nothing is counted from a part (the first three's share is of everyone's total).
        $part = F::build($this->res(['rows_total' => 60, 'totals' => ['late' => 200, 'absent' => 8]]), 'en');
        $this->assertCount(2, $part, implode(' ', $part));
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
        $this->assertSame(['Highest punctuality rate in 1–10 December 2026: 100%, shared by 12 employees, among them A A, B B, C C.'], F::build($this->res(['filter' => null, 'metric' => 'punctuality_rate', 'rows' => $rows, 'rows_total' => 23, 'tied_first' => 12]), 'en'));
    }

    /** 3.32.0: a ranking's sentence names the same first ones as its card, from the whole list and not from the rows shown. */
    public function testARankingSaysWhatItsCardSays(): void
    {
        $rows = array_map(function ($i) { return ['name' => 'E' . $i, 'department' => 'Ops', 'commitment_rate' => 100, 'present' => 21 - $i]; }, range(1, 5));
        $rank = ['filter' => null, 'metric' => 'commitment_rate', 'rows' => $rows, 'rows_total' => 20, 'sort' => 'desc', '_ranking' => true, 'tied_first' => 12];
        $one = implode(' ', F::build($this->res($rank + ['_ties' => 1]), 'en'));
        $this->assertStringContainsString('E1 (100%)', $one);
        $this->assertStringNotContainsString('shared by', $one, 'more days on time decide it: E1 is first alone');
        $this->assertStringContainsString('shared by 12 employees', implode(' ', F::build($this->res($rank + ['_ties' => 12]), 'en')), 'the whole list, not the 5 shown');
        $g = ['kind' => 'groups', 'group_by' => 'department', 'filter' => null, 'metric' => 'commitment_rate', 'rows_total' => 3, 'sort' => 'desc', '_ranking' => true, '_ties' => 1,
            'rows' => [['name' => 'Sales', 'commitment_rate' => 90], ['name' => 'HR', 'commitment_rate' => 90], ['name' => 'Ops', 'commitment_rate' => 70]]];
        $this->assertStringContainsString(': Sales (90%)', F::build($this->res($g), 'en')[0]);
        // "Nobody below 100%" is said only for "who is the least committed".
        $none = ['filter' => null, 'metric' => 'commitment_rate', 'rows' => [], 'rows_total' => 0, '_ranking' => true, 'totals' => ['present' => 8, 'late' => 1, 'absent' => 1, 'commitment_rate' => 80]];
        $this->assertStringContainsString('below 100%', F::build($this->res($none + ['sort' => 'asc']), 'en')[0]);
        $this->assertStringContainsString('nothing to show', F::build($this->res($none + ['kind' => 'groups', 'group_by' => 'department', 'sort' => 'desc']), 'en')[0]);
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
        $this->assertSame(['Highest late arrivals in 1–10 December 2026: Sales (15 late arrivals); lowest: Store (2 late arrivals).', 'Sales accounts for 75% of the total (20 late arrivals).'], F::build($g, 'en'));
        $this->assertCount(1, F::build(['group_by' => 'team'] + $g, 'en'), 'teams can share people: no share of the total');
        $tr = $this->res(['kind' => 'trend', 'metric' => 'rate', 'filter' => null, 'totals' => null, 'rows_total' => 3, 'rows' => [['date' => '2026-12-06', 'rate' => 95, 'present' => 19, 'late' => 0, 'absent' => 1], ['date' => '2026-12-07', 'rate' => null, 'present' => 0, 'late' => 0, 'absent' => 0],
            ['date' => '2026-12-08', 'rate' => 80, 'present' => 12, 'late' => 4, 'absent' => 4]]]);
        $this->assertSame('أقل يوم: التلات ٨ ديسمبر (٨٠٪)، وأعلى يوم: الأحد ٦ ديسمبر (٩٥٪).', F::build($tr, 'ar')[1]);
        $od = $this->res(['kind' => 'list', 'metric' => 'overdue', 'filter' => null, 'totals' => ['overdue' => 3, 'waiting' => 7, 'waiting_without_deadline' => 1], 'rows_total' => 3, 'rows' => [
            ['kind' => 'overtime', 'name' => 'Ali Zaki', 'department' => 'Sales', 'since' => '2026-12-06', 'hours' => 30, 'approver' => 'Mona Fouad', 'administrators' => false], ['kind' => 'leave', 'name' => 'Sara Adel', 'department' => 'Sales', 'since' => '2026-12-07', 'hours' => 26, 'approver' => 'Mona Fouad', 'administrators' => false],
            ['kind' => 'leave', 'name' => 'Omar Hassan', 'department' => 'Sales', 'since' => '2026-12-08', 'hours' => 25, 'approver' => '', 'administrators' => true]]]);
        $this->assertSame(['3 overdue requests now of 7 waiting.', "Longest waiting: Ali Zaki's overtime request, with Mona Fouad since Sunday 6 December (30 working hours).", 'The largest number wait with Mona Fouad (2 of 3).'], F::build($od, 'en'));
        $day = $this->res(['kind' => 'totals', 'metric' => 'office', 'filter' => null, 'period' => ['start' => '2026-12-13', 'end' => '2026-12-13'], 'totals' => ['office' => 9, 'home' => 3, 'leave' => 2, 'business_trip' => 0, 'off' => 0, 'not_set' => 0, 'office_share' => 64, 'people' => 14]]);
        $this->assertSame(['٩ من ١٤ في المكتب يوم الأحد ١٣ ديسمبر ٢٠٢٦ (٦٤٪).', 'والباقي: ٣ شغالين من البيت، ٢ في إجازة.'], F::build($day, 'ar'));
        // A name that was not in the rows sent (the first 20) never leaves in a fact.
        $rows = [];
        for ($i = 0; $i < 60; $i++) $rows[] = ['kind' => 'leave', 'name' => "P$i", 'department' => 'Ops', 'since' => '2026-12-06', 'hours' => 30, 'approver' => $i < 20 ? "M$i" : 'Hidden Person', 'administrators' => false];
        $this->assertStringNotContainsString('Hidden Person', implode(' ', F::build(['rows' => $rows, 'rows_total' => 60] + $od, 'en')));
    }

    /** The review of 3.31.201: sentences that would have been untrue. */
    public function testTheSentencesStayTrue(): void
    {
        $all = function (array $r, string $l = 'en') { return implode(' ', F::build($this->res($r), $l)); };
        $f = function (string $m, string $op, int $v) { return ['metric' => $m, 'filter' => ['metric' => $m, 'op' => $op, 'value' => $v]]; };
        $rows = $this->res()['rows'];
        // The scope is said: "nobody" in Sales is not nobody; one kind of request is not all of them.
        $this->assertSame('Sales: Nobody was late in 1–10 December 2026.', $all(['rows' => [], 'rows_total' => 0, 'scope' => ['department' => 'Sales', 'team' => '', 'employee' => '']]));
        $this->assertStringContainsString('overtime: no requests', $all(['kind' => 'totals', 'filter' => null, 'metric' => 'all', 'kinds' => ['overtime'], 'totals' => ['all' => 0, 'waiting' => 0, 'approved' => 0, 'rejected' => 0]]));
        // One person on one day.
        $day = ['kind' => 'list', 'category' => 'office', 'filter' => null, 'metric' => 'office', 'rows' => [], 'rows_total' => 0, 'people' => 1, 'period' => ['start' => '2026-12-13', 'end' => '2026-12-13'], 'scope' => ['department' => 'all', 'team' => '', 'employee' => 'Ali Zaki'],
            'totals' => ['office' => 0, 'home' => 1, 'leave' => 0, 'business_trip' => 0, 'off' => 0, 'not_set' => 0, 'office_share' => 0, 'people' => 1]];
        $this->assertSame('Ali Zaki on Sunday 13 December 2026: working from home.', $all($day));
        // "Who is the most late?" (one row of many): the name, and who shares the place.
        $this->assertStringContainsString('Most: Ali Zaki (6 times, 2 h 15 min).', $all(['rows' => [$rows[0]], 'tied_first' => 1]));
        $this->assertStringContainsString('Ali Zaki (6 times, 2 h 15 min), and 1 more with the same.', $all(['rows' => [$rows[0]], 'tied_first' => 2, 'filter' => null]));
        // On time every working day is its own condition.
        $this->assertStringContainsString('2 of 23 employees were on time on every working day', $all(['all_expected_on_time' => true, 'rows' => array_slice($rows, 4), 'rows_total' => 2] + $f('present', 'gt', 0)));
        // Rates under a limit: the lowest first, never "most".
        $rate = [['name' => 'A A', 'department' => 'Ops', 'attendance_rate' => 60], ['name' => 'B B', 'department' => 'Ops', 'attendance_rate' => 79]];
        $this->assertStringContainsString('Lowest: A A (60%), B B (79%).', $all(['rows' => $rate, 'rows_total' => 2, 'sort' => 'asc'] + $f('attendance_rate', 'lt', 80)));
        // A threshold on time has its noun.
        $this->assertStringContainsString('were late by more than 1 h in all', $all(['rows' => array_slice($rows, 0, 2), 'rows_total' => 2] + $f('late_minutes', 'gt', 60)));
        $this->assertStringContainsString('محدش مجموع تأخيره أكتر من ساعة', $all(['rows' => [], 'rows_total' => 0] + $f('late_minutes', 'gt', 60), 'ar'));
        // A ranking of nothing; a comparison with nothing.
        $zero = array_map(function ($x) { return ['late' => 0, 'late_minutes' => 0] + $x; }, $rows);
        $this->assertSame('محدش اتأخر في الفترة ١–١٠ ديسمبر ٢٠٢٦.', $all(['rows' => $zero, 'filter' => null], 'ar'));
        $t = ['attendance_rate' => 95, 'punctuality_rate' => 90, 'present' => 90, 'late' => 10, 'absent' => 5, 'late_minutes' => 60];
        $none = array_fill_keys(array_keys($t), 0);
        $cmp = $all(['kind' => 'totals', 'filter' => null, 'metric' => 'attendance_rate', 'totals' => $t, 'previous' => $none, 'change' => W::change($t, $none), 'compare_period' => ['start' => '2026-11-01', 'end' => '2026-11-10']]);
        $this->assertStringNotContainsString('from 0%', $cmp);
        $this->assertStringContainsString('Nothing is recorded in 1–10 November 2026', $cmp);
        // Groups cut to a first few are never "all the same"; a tie has no single lowest.
        $g = ['kind' => 'groups', 'filter' => null, 'metric' => 'attendance_rate', 'group_by' => 'department', 'totals' => ['attendance_rate' => 90], 'rows' => [['name' => 'S', 'attendance_rate' => 100], ['name' => 'O', 'attendance_rate' => 100]], 'rows_total' => 5];
        $this->assertStringNotContainsString('all the same', $all($g));
        $this->assertStringContainsString('Highest attendance rate in 1–10 December 2026: S, O (100%).', $all($g));
        $this->assertSame([], F::scopeContext(['A' => ['people' => 5, 'rate' => 80], 'B' => ['people' => 5, 'rate' => 80], 'C' => ['people' => 5, 'rate' => 90]], []));
        // The administrators count as who a request waits with.
        $w = function (bool $adm, string $n) { return ['kind' => 'leave', 'name' => $n, 'department' => 'Ops', 'since' => '2026-12-06', 'hours' => 9, 'approver' => $adm ? '' : 'Mona Fouad', 'administrators' => $adm]; };
        $this->assertStringContainsString('The largest number wait with the administrators (3 of 5).', $all(['kind' => 'list', 'filter' => null, 'metric' => 'overdue', 'totals' => ['overdue' => 5, 'waiting' => 5, 'waiting_without_deadline' => 0], 'rows_total' => 5,
            'rows' => [$w(true, 'A'), $w(true, 'B'), $w(true, 'C'), $w(false, 'D'), $w(false, 'E')]]));
        // The trend answers the measure that was asked about.
        $tr = ['kind' => 'trend', 'metric' => 'late', 'filter' => null, 'totals' => null, 'rows_total' => 2, 'rows' => [['date' => '2026-12-06', 'rate' => 95, 'present' => 15, 'late' => 4, 'absent' => 1], ['date' => '2026-12-07', 'rate' => 80, 'present' => 15, 'late' => 1, 'absent' => 4]]];
        $this->assertSame('Most late arrivals: Sunday 6 December (4).', F::build($this->res($tr), 'en')[0]);
        // Every branch in Arabic: no notice (a comma after "$when" would be another variable's name to PHP), no English left.
        $this->assertStringContainsString('فمفيش نسبة التزام', $all(['kind' => 'totals', 'filter' => null, 'metric' => 'punctuality_rate', 'totals' => ['punctuality_rate' => 0, 'attendance_rate' => 0, 'present' => 0, 'late' => 0, 'absent' => 3]], 'ar'));
        $ch = ['kind' => 'list', 'filter' => null, 'metric' => 'changes', 'totals' => ['changes' => 3, 'people' => 2, 'by_requests' => 1, 'by_edits' => 2], 'rows_total' => 3, 'rows' => [['name' => 'علي زكي'], ['name' => 'علي زكي'], ['name' => 'منى فؤاد']]];
        $this->assertSame('٣ تغييرات بعد قفل الأسبوع في الفترة ١–١٠ ديسمبر ٢٠٢٦، على موظفين اتنين. ١ عن طريق طلبات و٢ تعديل مباشر. أكتر حد جدوله اتغير: علي زكي (٢).', $all($ch, 'ar'));
        $vs = ['kind' => 'list', 'filter' => null, 'metric' => 'planned_office_absent', 'totals' => ['planned_office_absent' => 3], 'rows_total' => 3, 'rows' => [['name' => 'علي زكي', 'date' => '2026-12-06'], ['name' => 'علي زكي', 'date' => '2026-12-07'], ['name' => 'منى فؤاد', 'date' => '2026-12-07']]];
        $this->assertSame('٣ أيام مكتب فيها غياب في الفترة ١–١٠ ديسمبر ٢٠٢٦. أكتر حد متكرر: علي زكي (٢). أكتر يوم: الاتنين ٧ ديسمبر (٢).', $all($vs, 'ar'));
        // A digit in a name stays as it is written.
        $this->assertStringStartsWithText('Team 1: ٦ موظفين', $all(['scope' => ['department' => 'all', 'team' => 'Team 1', 'employee' => '']], 'ar'));
    }

    private function assertStringStartsWithText(string $start, string $text): void
    {
        $this->assertSame($start, mb_substr($text, 0, mb_strlen($start)));
    }

    public function testTheQuestionBeforeAllowsNoNumber(): void
    {
        $this->assertSame('withheld', A::readAnswer(['answer' => '17 people were late.', 'points' => []], ['earlier_question' => 'who was late more than 17 times?', 'rows_total' => 4])['status']);
        $c = ['today' => '2026-12-10', 'admin' => true, 'departments' => [], 'teams' => [], 'ranges' => ['this_month' => ['2026-12-01', '2026-12-10']]];
        $this->assertSame('asc', Q::validate(['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'attendance_rate', 'op' => 'lt', 'value' => 80], $c)['sort'] ?? null);
        $this->assertSame('desc', Q::validate(['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'attendance_rate', 'op' => 'lt', 'value' => 80, 'sort' => 'desc'], $c)['sort'] ?? null);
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

    /** 3.31.202: the report's day, month and year are allowed only where they are written as a date. */
    public function testADatesNumbersCountOnlyAsADate(): void
    {
        $day = ['period' => ['start' => '2026-12-17', 'end' => '2026-12-17'], 'period_label' => 'Thursday 17 December 2026', 'rows' => [['name' => 'Lina Late', 'late' => 1, 'late_minutes' => 50]], 'facts' => ['1 of 7 employees was late on Thursday 17 December 2026.']];
        $month = ['period' => ['start' => '2026-12-11', 'end' => '2026-12-24'], 'period_label' => '١١–٢٤ ديسمبر ٢٠٢٦', 'late' => 31];
        $across = ['period' => ['start' => '2026-11-28', 'end' => '2026-12-13'], 'late' => 40];
        $ok = [
            [$day, ['Lina was late on 17 December, 50 min.', 'Thursday 17 December 2026: 50 min.', 'On December 17, 50 min late.', 'December 17, 2026: 50 min.', 'December 17th was the day.', 'the 17th of December', 'on the 17th', 'Dec. 17, 2026',
                'on 2026-12-17: 50', 'on 17/12/2026', 'on 12/17/2026', 'يوم 17/12', 'ليلى اتأخرت ٥٠ دقيقة يوم ١٧ ديسمبر.', 'ليلى اتأخرت يوم ١٧.', '١٧ من ديسمبر', 'في ديسمبر ٢٠٢٦', 'in 2026', 'خلال سنة ٢٠٢٦', 'في شهر ١٢',
                'The lowest day was Thursday, December 17 (50).', 'December 17 was the day.', 'It was December 17', 'أقل يوم كان الخميس ١٧ (٥٠).', '17-12-2026', '2026/12/17', '١٧ / ١٢ / ٢٠٢٦', 'يوم ١٧ من الشهر', 'the 17th of the month']],
            [$month, ['31 late in 11–24 December 2026', '11-24 December', 'from December 11 to December 24', 'between 11 and 24 December', '٣١ تأخير في ١١–٢٤ ديسمبر ٢٠٢٦', 'من ١١ لـ٢٤ ديسمبر', 'من ١١ إلى ٢٤ ديسمبر', 'من يوم ١١ لحد يوم ٢٤ ديسمبر',
                'between December 11 and 24', 'December 11–24', 'من ١١ وحتى ٢٤ ديسمبر', 'من يوم ١١ لـ٢٤', "11\u{2011}24 December", '١١ـ٢٤ ديسمبر']],
            [$across, ['40 in 28 November – 13 December 2026', 'from 28 November to 13 December', 'من ٢٨ نوفمبر لـ١٣ ديسمبر ٢٠٢٦']],
        ];
        $no = [
            [$day, ['Lina was late 17 times.', 'ليلى اتأخرت ١٧ مرة', '17 people were late', 'late 12 times', 'late 2026 times', 'ليلى اتأخرت ١٧ مرة يوم ١٧ ديسمبر', 'In December 17 people were late', 'في ديسمبر ١٧ موظف اتأخروا', 'كل يوم ١٧ موظف', 'every day 17 left',
                'for the 17th time', '17%', '12/17 of them', 'شهر ١٢ مرة', '17 may have been late', 'on 18 December', 'on 17 November', 'on 17 December 2025', 'يوم ١٨ ديسمبر',
                // The review: a date taken out never joins the word before it to the number after it; a count is not the start of a range.
                'يوم ١٧ ديسمبر ١٧ اتأخروا', 'يوم ١٧/١٢ ١٧ اتأخروا', 'day 17 December 17 were late', 'Late arrivals: 17 – 17 December 2026', 'On December 17 of them were late', 'يوم ١٧ من الموظفين اتأخروا', 'the 17th consecutive late day', 'a total of 2026 sign-ins', 'In December 17.']],
            [$month, ['24 to 11 December', 'من يوم ١١ لـ٢٥', '24 late in 11–24 December', '١١ اتأخروا', 'من ١١ لـ٢٥ ديسمبر', '11–24 people']],
        ];
        foreach ($ok as [$sent, $texts]) foreach ($texts as $t) $this->assertTrue(A::figuresOk($t, $sent), $t);
        foreach ($no as [$sent, $texts]) foreach ($texts as $t) $this->assertFalse(A::figuresOk($t, $sent), $t);
        $this->assertTrue(A::figuresOk('17 were late on 17 December', ['late' => 17] + $day), 'a figure that really is 17');
        // The main sentence, a point beside a name, and the weekly summary.
        $this->assertSame('withheld', A::readAnswer(['answer' => 'Lina Late was late 17 times.', 'points' => []], $day)['status']);
        $this->assertSame(['Lina Late was late on 17 December.'], A::readAnswer(['answer' => 'One was late.', 'points' => ['Lina Late was late 17 times.', 'Lina Late was late on 17 December.']], $day)['points']);
        $this->assertSame('withheld', A::read(['summary' => '13 employees were absent.'], ['week' => ['start' => '2026-12-13', 'end' => '2026-12-17'], 'absent' => 4], 'summary')['status']);
        // Beside a name, a day of the period under 11 is not a figure either; another person's date is not theirs.
        $two = ['period' => ['start' => '2026-12-01', 'end' => '2026-12-05'], 'rows' => [['name' => 'Ali Zaki', 'late' => 2], ['name' => 'Sara Adel', 'late' => 3, 'date' => '2026-12-04']]];
        $this->assertFalse(A::namedNumbersOk('Ali Zaki was late 5 times', $two));
        $this->assertTrue(A::namedNumbersOk('Ali Zaki was late 2 times up to 5 December', $two));
        $this->assertFalse(A::namedNumbersOk('Ali Zaki was late on 4 December', $two));
        // Everything the plugin writes about a period passes its own check.
        foreach (['ar', 'en'] as $l) foreach ([['2026-12-17', '2026-12-17'], ['2026-12-11', '2026-12-24'], ['2026-11-28', '2026-12-13'], ['2026-12-28', '2027-01-13']] as [$s, $e]) {
            $label = \WorkforceOne\Ai\Wording::period($s, $e, $l);
            $this->assertTrue(A::figuresOk($label . ' ' . \WorkforceOne\Ai\Wording::day($e, $l), ['period' => ['start' => $s, 'end' => $e]]), $label);
        }
    }

    public function testPointsAreCheckedOneByOne(): void
    {
        $sent = ['facts' => F::build($this->res(), 'en')] + $this->res();
        $sent['rows'][0]['late_minutes_text'] = '2 h 15 min';   // as air_labels() writes it
        $r = A::readAnswer(['answer' => '6 of 23 employees were late.', 'points' => ['- Ali Zaki was late 6 times, 2 h 15 min in all.', 'Ali Zaki was late 4 times.', 'Sales has 88% of them.', 'Sales has 3 of the 6.', '', 5, 'Sales has 3 of the 6.', '<b>75%</b> of late arrivals come from three people.', 'A fourth point about 6.']], $sent);
        $this->assertSame('ok', $r['status']);
        $this->assertSame(['Ali Zaki was late 6 times, 2 h 15 min in all.', 'Sales has 3 of the 6.', '75% of late arrivals come from three people.'], $r['points'], 'someone else\'s number, a made-up number, a repeat and a fourth point are left out');
        $this->assertTrue(A::namedNumbersOk('وAli Zaki ٦ مرات', $sent));
        $this->assertFalse(A::namedNumbersOk('وAli Zaki ٥ مرات', $sent));
        $this->assertFalse(A::namedNumbersOk('Ali Zaki was late 23 times', $sent), 'how many people there are is not a figure of his');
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
        $p = Q::validate(['query' => 'attendance_totals', 'metric' => 'attendance_rate', 'period' => 'custom', 'start' => '2026-12-01', 'end' => '2026-12-31'], $c);
        $this->assertSame('2026-12-10', $p['end'] ?? null, 'this month by its dates: up to today');
        $this->assertFalse(Q::validate(['query' => 'attendance_totals', 'metric' => 'attendance_rate', 'period' => 'custom', 'start' => '2026-12-05', 'end' => '2026-12-20'], $c)['ok'], 'the future is still refused');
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
