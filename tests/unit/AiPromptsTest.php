<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Ai\Groq;
use WorkforceOne\Ai\ReportAnswer as A;
use WorkforceOne\Ai\ReportQueries as Q;
use WorkforceOne\Ai\WeeklySummary as W;
use WorkforceOne\Ai\Wording;

/** AI reports: better instructions (3.31.191, docs/tasks/ai-prompts.md). */
final class AiPromptsTest extends TestCase
{
    private function ctx(array $on = []): array
    {
        return $on + ['today' => '2026-12-10', 'admin' => true, 'departments' => ['d1' => 7], 'teams' => ['t1' => 'Field'],
            'ranges' => ['today' => ['2026-12-10', '2026-12-10'], 'yesterday' => ['2026-12-09', '2026-12-09'], 'this_week' => ['2026-12-06', '2026-12-10'],
                'last_week' => ['2026-11-29', '2026-12-03'], 'this_month' => ['2026-12-01', '2026-12-10'], 'last_month' => ['2026-11-01', '2026-11-30']],
            'weeks' => ['last_week' => ['2026-11-29', '2026-12-03'], 'this_week' => ['2026-12-06', '2026-12-10'], 'next_week' => ['2026-12-13', '2026-12-17']],
            'working' => [0, 1, 2, 3, 4], 'kinds' => ['leave', 'overtime', 'correction'], 'lock' => false];
    }

    public function testDurations(): void
    {
        $this->assertSame('0 min', Wording::duration(0, 'en'));
        $this->assertSame('59 min', Wording::duration(59, 'en'));
        $this->assertSame('1 h', Wording::duration(60, 'en'));
        $this->assertSame('2 h 15 min', Wording::duration(135, 'en'));
        $this->assertSame('27 h 5 min', Wording::duration(1625, 'en'), 'over a day stays in hours');
        $this->assertSame('دقيقة', Wording::duration(1, 'ar'));
        $this->assertSame('دقيقتين', Wording::duration(2, 'ar'));
        $this->assertSame('٥ دقايق', Wording::duration(5, 'ar'));
        $this->assertSame('٢٥ دقيقة', Wording::duration(25, 'ar'));
        $this->assertSame('نص ساعة', Wording::duration(30, 'ar'));
        $this->assertSame('ساعة', Wording::duration(60, 'ar'));
        $this->assertSame('ساعة و١٠ دقايق', Wording::duration(70, 'ar'));
        $this->assertSame('ساعتين و١٥ دقيقة', Wording::duration(135, 'ar'));
        $this->assertSame('ساعتين ونص', Wording::duration(150, 'ar'));
        $this->assertSame('٣ ساعات', Wording::duration(180, 'ar'));
        $this->assertSame('١٨ ساعة و٤٠ دقيقة', Wording::duration(1120, 'ar'));
        $this->assertSame('18 ساعة و40 دقيقة', Wording::duration(1120, 'ar', false), 'the table keeps the page\'s digits');
    }

    public function testPeriodsAndDays(): void
    {
        $this->assertSame('1–12 December 2026', Wording::period('2026-12-01', '2026-12-12', 'en'));
        $this->assertSame('١–١٢ ديسمبر ٢٠٢٦', Wording::period('2026-12-01', '2026-12-12', 'ar'));
        $this->assertSame('28 November – 3 December 2026', Wording::period('2026-11-28', '2026-12-03', 'en'));
        $this->assertSame('28 December 2026 – 3 January 2027', Wording::period('2026-12-28', '2027-01-03', 'en'));
        $this->assertSame('Thursday 10 December 2026', Wording::period('2026-12-10', '2026-12-10', 'en'));
        $this->assertSame('الخميس ١٠ ديسمبر ٢٠٢٦', Wording::period('2026-12-10', '2026-12-10', 'ar'));
        $this->assertSame('الأحد ٦ ديسمبر', Wording::day('2026-12-06', 'ar'));
        $this->assertSame('6 December, 14:05', Wording::dateTime('2026-12-06 14:05:00', 'en'));
        $this->assertSame('٦ ديسمبر، ١٤:٠٥', Wording::dateTime('2026-12-06 14:05:00', 'ar'));
        $this->assertSame('26 working hours', Wording::workingHours(26, 'en'));
        $this->assertSame('٢٦ ساعة شغل', Wording::workingHours(26, 'ar'));
        // Labels keep the number check working: their numbers are allowed.
        $allowed = A::allowed(['late_minutes_text' => Wording::duration(135, 'ar')]);
        $this->assertTrue(A::numbersOk('اتأخروا ساعتين و١٥ دقيقة', $allowed));
    }

    public function testSchemaAndLanguage(): void
    {
        foreach ([[], ['requests' => true, 'schedule' => true]] as $on) {
            $sch = Q::schema($this->ctx($on));
            $this->assertSame(['ar', 'en'], $sch['properties']['language']['enum']);
            $this->assertSame('STRING', $sch['properties']['clarify']['type']);
            $this->assertSame('STRING', $sch['properties']['suggestion']['type']);
            $this->assertContains('language', $sch['required']);
            $body = Groq::body('x', [], $sch);
            $this->assertArrayNotHasKey('propertyOrdering', $body['response_format']['json_schema']['schema']);
            $this->assertSame('string', $body['response_format']['json_schema']['schema']['properties']['language']['type'] ?? 'string', 'Groq takes flat fields');
        }
        $this->assertSame('ar', Q::answerLanguage(['language' => 'ar'], 'meen et2akhar ennaharda?'));
        $this->assertSame('en', Q::answerLanguage(['language' => 'xx'], 'who was late?'), 'an invalid language: from the letters');
        $this->assertSame('ar', Q::answerLanguage(null, 'مين اتأخر؟'));
        $plan = Q::validate(['query' => 'attendance_people', 'period' => 'today', 'metric' => 'late', 'op' => 'gt', 'value' => 0, 'language' => 'ar', 'clarify' => '', 'suggestion' => ''], $this->ctx(), 'x');
        $this->assertTrue($plan['ok'], 'the new fields are accepted');
        $this->assertFalse(Q::validate(['query' => 'attendance_people', 'invented' => 1], $this->ctx())['ok'], 'unknown fields are still refused');
    }

    public function testExamplesValidate(): void
    {
        $all = $this->ctx(['requests' => true, 'schedule' => true]);
        foreach (Q::EXAMPLES as [$q, $pick, $need]) {
            $plan = Q::validate(\WorkforceOne\Ai\PickRepair::fix($pick, $all, $q, ['d1' => 'Finance'])['pick'], $all, $q);
            $this->assertTrue($plan['ok'], 'example: ' . $q . ' ' . json_encode($plan));
        }
        $off = Q::instruction($this->ctx(['admin' => false]));
        $this->assertStringContainsString('مين اتأخر أكتر من ٣ مرات', $off);
        $this->assertStringNotContainsString('group_by', Q::examplesText($this->ctx(['admin' => false])), 'a manager never sees the department ranking example');
        $this->assertStringNotContainsString('requests_overdue', $off);
        $this->assertStringContainsString('requests_overdue', Q::instruction($all));
        $this->assertStringContainsString('EXAMPLES', Q::instruction($all));
        $this->assertSame(1, substr_count(Q::instruction($all), 'Answer only with JSON matching the schema.'));
    }

    public function testFollowUp(): void
    {
        $allowed = A::allowed(['today' => '2026-12-10', 'x' => 3]);
        $unclear = ['ok' => false, 'reason' => 'unclear'];
        $f = function (array $pick, array $plan = null, string $lang = 'ar', bool $last = false, array $forbid = []) use ($allowed, $unclear) {
            return Q::followUp($pick, $plan ?? $unclear, $lang, 'مين غاب يوم الخميس؟', $last, $allowed, $forbid);
        };
        $c = 'تقصد الخميس اللي فات ولا النهارده الخميس ١٠ ديسمبر؟';
        $this->assertSame(['type' => 'clarify', 'text' => $c], $f(['clarify' => $c]));
        $this->assertSame('', $f(['clarify' => $c], ['ok' => true])['type'], 'a valid query wins');
        $this->assertSame('', $f(['clarify' => $c], null, 'ar', true)['type'], 'never two clarifying questions in a row');
        $this->assertSame('suggest', $f(['clarify' => $c, 'suggestion' => 'مين غاب الأسبوع اللي فات؟'], null, 'ar', true)['type'], 'then a suggestion if there is one');
        $this->assertSame('', $f(['clarify' => 'Which Thursday do you mean?'])['type'], 'wrong language');
        $this->assertSame('', $f(['clarify' => 'كلمني على 01001234567 تقصد ايه؟'])['type'], 'a number the plugin did not send');
        $this->assertSame('', $f(['clarify' => 'ابعت ايميل لـ a@b.co تقصد ايه؟'])['type']);
        $this->assertSame('', $f(['clarify' => 'شوف www.example.com تقصد ايه'])['type']);
        $this->assertSame('', $f(['clarify' => 'ادخل example.com وقولي تقصد ايه'])['type'], 'a bare domain (review 3.31.191, 9)');
        $this->assertSame('', $f(['clarify' => 'تقصد أحمد سامي من المبيعات؟'], null, 'ar', false, [Q::normaliseName('أحمد سامي')])['type'], 'a name outside the scope');
        $this->assertSame('', $f(['clarify' => 'مين غاب يوم الخميس؟'])['type'], 'the question itself');
        $long = $f(['clarify' => str_repeat('تقصد ايه بالظبط ', 30)]);
        $this->assertTrue(mb_strlen($long['text']) <= Q::MAX_FOLLOW);
        $this->assertStringNotContainsString("\n", $f(['clarify' => "تقصد\nالخميس اللي فات؟"])['text']);
        $s = $f(['suggestion' => 'مين في المبيعات اتأخر أكتر من ٣ مرات الشهر ده؟'], ['ok' => false, 'reason' => 'not_a_report_question']);
        $this->assertSame('suggest', $s['type']);
        $this->assertSame('', $f(['suggestion' => 'x <b>y</b>'], ['ok' => false, 'reason' => 'no_lock'])['type'], 'not for every reason');
        $this->assertSame('', Q::followUp(null, $unclear, 'ar', 'q', false, $allowed)['type']);
    }

    public function testCallTwoInstructionAndRamadan(): void
    {
        $this->assertStringContainsString('Egyptian Arabic', A::INSTRUCTION);
        $this->assertStringContainsString('headline', A::INSTRUCTION);
        $this->assertStringNotContainsString('Ramadan', A::instruction(false));
        $this->assertStringContainsString('Ramadan', A::instruction(false, true));
        $this->assertSame(A::INSTRUCTION . A::INSTRUCTION_LISTS . A::INSTRUCTION_RAMADAN, A::instruction(true, true));
        $years = [1448 => ['first' => '2027-02-08', 'last' => '2027-03-08', 'on' => [['2027-02-08', null]]]];
        $work = [0, 1, 2, 3, 4];
        $this->assertSame(0, A::ramadanDays([], $work, '2027-02-01', '2027-02-28'));
        $this->assertSame(0, A::ramadanDays($years, $work, '2027-01-01', '2027-01-31'));
        $this->assertSame(15, A::ramadanDays($years, $work, '2027-02-01', '2027-02-28'), '8–28 February: 15 Sunday-to-Thursday days');
        $this->assertSame(21, A::ramadanDays($years, $work, '2027-02-01', '2027-03-31'), 'the whole of Ramadan');
        $off = [1448 => ['first' => '2027-02-08', 'last' => '2027-03-08', 'on' => [['2027-02-08', '2027-02-10']]]];
        $this->assertSame(3, A::ramadanDays($off, $work, '2027-02-01', '2027-02-28'), 'switched off after the 10th');
        // Review 3.31.191, 2: with the times passed, a day counts only while a Ramadan times version is in force.
        $this->assertSame(0, A::ramadanDays($years, $work, '2027-02-01', '2027-02-28', []), 'no Ramadan times entered: nothing counted differently');
        $times = [0 => [['from' => '2027-02-15', 'start' => '09:00', 'end' => '15:00']]];
        $this->assertSame(10, A::ramadanDays($years, $work, '2027-02-01', '2027-02-28', $times), 'from the 15th only: 15–28 February, 10 working days');
        $this->assertSame(0, A::ramadanDays($years, $work, '2027-02-01', '2027-02-28', [0 => [['from' => '2027-02-01', 'start' => '', 'end' => '']]]), 'times cleared');
    }

    public function testWeeklyHeadline(): void
    {
        $ch = function ($from, $to) { return ['from' => $from, 'to' => $to, 'diff' => abs($to - $from), 'direction' => $to > $from ? 'up' : ($to < $from ? 'down' : 'same')]; };
        $this->assertSame(['biggest_change' => null, 'notable' => false], W::headline(['attendance_rate' => $ch(95, 96), 'absent' => $ch(10, 11), 'late' => $ch(4, 5)]));
        $this->assertSame(['biggest_change' => 'attendance_rate', 'notable' => true], W::headline(['attendance_rate' => $ch(95, 92), 'absent' => $ch(10, 11)]));
        $this->assertSame(['biggest_change' => 'absent', 'notable' => true], W::headline(['attendance_rate' => $ch(95, 94), 'absent' => $ch(10, 16), 'late' => $ch(4, 6)]));
        $this->assertSame('late', W::headline(['attendance_rate' => $ch(95, 95), 'absent' => $ch(20, 22), 'late' => $ch(2, 6)])['biggest_change']);
        $this->assertStringContainsString('biggest_change', W::INSTRUCTION);
    }

    public function testPickDataShape(): void
    {
        $ctx = $this->ctx(['schedule' => true]);
        $d = Q::pickData($ctx, [0, 1, 2, 3, 4], [['ref' => 'd1', 'name' => 'Sales']], [], [], 'q');
        $this->assertSame(['today', 'weekday', 'working_days', 'periods', 'departments', 'teams', 'earlier', 'question'], array_keys($d));
        $this->assertSame('Thursday', $d['weekday']);
        $this->assertArrayHasKey('schedule_next_week', $d['periods']);
    }
}
