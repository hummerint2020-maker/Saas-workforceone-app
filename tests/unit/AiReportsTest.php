<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Ai\Gemini;
use WorkforceOne\Ai\ReportAnswer;
use WorkforceOne\Ai\ReportQueries as Q;
use WorkforceOne\Ai\Usage;
use WorkforceOne\Ai\WeeklySummary;
use WorkforceOne\Schedule\GeminiContract;
use WorkforceOne\Settings\AiSettings;

/** AI on reports: the pure parts (3.31.172, docs/tasks/ai-reports.md). Today: Sunday 29 November 2026. */
final class AiReportsTest extends TestCase
{
    private function ctx(bool $admin = true): array
    {
        return ['today' => '2026-11-29', 'admin' => $admin, 'departments' => ['d1' => 7], 'teams' => ['t1' => 'Field'],
            'ranges' => ['today' => ['2026-11-29', '2026-11-29'], 'this_month' => ['2026-11-01', '2026-11-29'], 'last_month' => ['2026-10-01', '2026-10-31'],
                'this_week' => ['2026-11-29', '2026-12-03']]];
    }

    public function testSharedClientKeepsThePlannersBehaviour(): void
    {
        $this->assertSame(GeminiContract::url('gemini-2.5-flash'), Gemini::url('gemini-2.5-flash'));
        $this->assertSame(['thinkingBudget' => 0], Gemini::thinking('gemini-2.5-flash-lite'));
        $this->assertSame(['ok' => false, 'error' => 'quota', 'retry' => 7], Gemini::failure(429, '{}', '7'));
        $this->assertSame(['ok' => false, 'error' => 'key'], Gemini::failure(403, '{}'));
        $this->assertSame(['ok' => false, 'error' => 'model'], Gemini::failure(404, '{}'));
        $this->assertSame(['ok' => false, 'error' => 'busy'], Gemini::failure(503, '{}'));
        $this->assertSame(['ok' => false, 'error' => 'reach'], Gemini::failure(0, ''));
        $this->assertNull(Gemini::failure(200, '{}'));
        $this->assertSame(GeminiContract::parse(503, '{}'), Gemini::failure(503, '{}'));
        $body = json_encode(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{"answer":"hi"}']]]]]]);
        $this->assertSame(['answer' => 'hi'], Gemini::json((string) $body));
        $this->assertNull(Gemini::json((string) json_encode(['candidates' => [['finishReason' => 'MAX_TOKENS', 'content' => ['parts' => [['text' => '{}']]]]]])));
        // Tags, links and direction overrides are taken out; the text is cut at the limit.
        $this->assertSame('Hi there', Gemini::cleanText("<b>Hi</b> \u{202E}there https://x.example/a", 50));
        $this->assertSame(10, mb_strlen(Gemini::cleanText(str_repeat('a', 40), 10)));
        $b = Gemini::body('I', ['q' => 'x'], ['type' => 'OBJECT'], 'gemini-3-flash');
        $this->assertSame(['thinkingLevel' => 'low'], $b['generationConfig']['thinkingConfig']);
        // 3.31.201: Gemini 3 and later keep Google's own temperature; the thinking counts in the limit, so there is room for it.
        $this->assertArrayNotHasKey('temperature', $b['generationConfig']);
        $this->assertSame(4096, $b['generationConfig']['maxOutputTokens']);
        $this->assertSame(0, Gemini::body('I', ['q' => 'x'], ['type' => 'OBJECT'], 'gemini-2.5-flash')['generationConfig']['temperature']);
    }

    public function testThePickIsCheckedAndAnythingElseRefused(): void
    {
        $ok = Q::validate(['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'late', 'op' => 'gt', 'value' => 3, 'department' => 'd1', 'limit' => 50], $this->ctx());
        $this->assertTrue($ok['ok']);
        $this->assertSame(['2026-11-01', '2026-11-29', 7, 'late', 'gt', 3, 20], [$ok['start'], $ok['end'], $ok['department'], $ok['metric'], $ok['op'], $ok['value'], $ok['limit']]);
        $this->assertSame(['2026-11-29', '2026-11-29'], [Q::validate(['query' => 'attendance_totals', 'metric' => 'late', 'period' => 'this_week'], $this->ctx())['start'], Q::validate(['query' => 'attendance_totals', 'metric' => 'late', 'period' => 'this_week'], $this->ctx())['end']]);   // never after today
        $refused = [
            ['query' => 'run_sql'],
            ['query' => 'attendance_totals', 'metric' => 'late', 'sql' => 'x'],                                   // an unknown field
            ['query' => 'attendance_totals', 'metric' => 'late', 'department' => 'd9'],                           // a department not sent (another one)
            ['query' => 'attendance_totals', 'metric' => 'late', 'team' => 't9'],
            ['query' => 'attendance_totals', 'metric' => 'leave_days'],                       // a metric of another report
            ['query' => 'leave_people', 'metric' => 'salary'],
            ['query' => 'attendance_totals', 'metric' => 'late', 'period' => 'custom', 'start' => '2026-11-01', 'end' => '2026-12-05'],   // the future
            ['query' => 'attendance_totals', 'metric' => 'late', 'period' => 'custom', 'start' => '2026-11-20', 'end' => '2026-11-10'],   // reversed
            ['query' => 'attendance_totals', 'metric' => 'late', 'period' => 'custom', 'start' => '2026-01-01', 'end' => '2026-11-01'],   // too long
            ['query' => 'attendance_totals', 'metric' => 'late', 'period' => 'custom', 'start' => '2026-02-30', 'end' => '2026-03-01'],   // not a date
            ['query' => 'attendance_people', 'metric' => 'late', 'op' => 'gt'],                                   // a threshold without a value
            ['query' => 'attendance_people', 'metric' => 'late', 'op' => 'gt', 'value' => '3; DROP'],
            ['query' => 'attendance_people', 'metric' => 'late', 'op' => 'gt', 'value' => 99999],
        ];
        foreach ($refused as $p) $this->assertFalse(Q::validate($p, $this->ctx())['ok'], json_encode($p));
        $this->assertFalse(Q::validate(['query' => 'attendance_totals'], $this->ctx())['ok'], 'a missing measure is never read as the attendance rate (3.31.211)');
        $this->assertSame('too_long', Q::validate(['query' => 'attendance_totals', 'metric' => 'late', 'period' => 'custom', 'start' => '2026-01-01', 'end' => '2026-11-01'], $this->ctx())['reason']);
        $this->assertSame('out_of_scope', Q::validate(['query' => 'attendance_totals', 'department' => 'd9'], $this->ctx())['reason']);
        $this->assertSame('not_a_report_question', Q::validate(['query' => 'none', 'reason' => 'not_a_report_question'], $this->ctx())['reason']);
        // Only an administrator groups by department.
        $this->assertFalse(Q::validate(['query' => 'attendance_totals', 'metric' => 'absent', 'group_by' => 'department'], $this->ctx(false))['ok']);
        $this->assertTrue(Q::validate(['query' => 'attendance_totals', 'metric' => 'absent', 'group_by' => 'department'], $this->ctx(true))['ok']);
        $c = Q::validate(['query' => 'leave_totals', 'metric' => 'leave_days', 'period' => 'last_month', 'compare' => 'previous_month'], $this->ctx());
        $this->assertSame(['2026-09-01', '2026-09-30'], $c['compare']);
        $this->assertSame(['2026-10-01', '2026-10-29'], Q::validate(['query' => 'leave_totals', 'metric' => 'leave_days', 'period' => 'this_month', 'compare' => 'previous_month'], $this->ctx())['compare']);   // the same days a month back
        $this->assertSame(['2026-10-03', '2026-10-31'], Q::previousPeriod('2026-11-01', '2026-11-29'));
        $this->assertTrue(Q::passes(4, 'gt', 3));
        $this->assertFalse(Q::passes(3, 'gt', 3));
        $this->assertSame(Q::normaliseName('أحمد  سمير'), Q::normaliseName('احمد سمير'));
        $this->assertSame(Q::normaliseName('هبة'), Q::normaliseName('هبه'));
        $this->assertSame('ar', Q::language('مين اتأخر؟'));
        $this->assertSame('en', Q::language('Who was late?'));
    }

    public function testOnlyNumbersThatWereSentAreKept(): void
    {
        $sent = ['period' => ['start' => '2026-11-01', 'end' => '2026-11-29'], 'totals' => ['late' => 25, 'attendance_rate' => 91], 'change' => ['late' => ['diff' => 7]],
            'rows' => [['name' => 'Karim Nagi', 'late' => 6, 'late_minutes' => 142]], 'rows_total' => 4];
        $a = ReportAnswer::allowed($sent);
        $this->assertTrue(ReportAnswer::numbersOk('4 people were late from 1 to 29 November; Karim Nagi 6 times, 142 minutes. Attendance 91%, late up by 7.', $a));
        $this->assertTrue(ReportAnswer::numbersOk('٤ موظفين اتأخروا. كريم ناجي ٦ مرات و١٤٢ دقيقة، والحضور ٩١٪.', $a));
        $this->assertFalse(ReportAnswer::numbersOk('Karim was late 17 times.', $a));
        $this->assertFalse(ReportAnswer::numbersOk('الحضور ٨٧٪', $a));
        $ok = ReportAnswer::read(['answer' => '<script>x</script>Karim: 6 times.'], $sent);
        $this->assertSame(['text' => 'xKarim: 6 times.', 'status' => 'ok'], $ok);
        $this->assertSame('withheld', ReportAnswer::read(['answer' => 'Karim: 60 times.'], $sent)['status']);
        $this->assertSame('unreadable', ReportAnswer::read(null, $sent)['status']);
        $this->assertSame('unreadable', ReportAnswer::read(['answer' => 5], $sent)['status']);
        $this->assertSame(['1234', '12.5'], ReportAnswer::numbers('1,234 and 12.50'));
    }

    public function testLimitsResetEachDay(): void
    {
        [$ok, $s] = Usage::take(null, '2026-11-29', 2);
        $this->assertTrue($ok);
        [$ok, $s] = Usage::take($s, '2026-11-29', 2);
        $this->assertTrue($ok);
        [$ok] = Usage::take($s, '2026-11-29', 2);
        $this->assertFalse($ok);
        $this->assertSame(0, Usage::left($s, '2026-11-29', 2));
        $this->assertSame(2, Usage::left($s, '2026-11-30', 2));   // a new day
    }

    public function testWeeklySummary(): void
    {
        $this->assertFalse(WeeklySummary::due('2026-11-29 06:59', '2026-11-29', 7));
        $this->assertTrue(WeeklySummary::due('2026-11-29 07:00', '2026-11-29', 7));
        $this->assertTrue(WeeklySummary::due('2026-11-30 01:00', '2026-11-29', 7));
        $this->assertSame(['company', 'd1', 'd3'], WeeklySummary::todo([1 => 5, 2 => 2, 3 => 3], AiSettings::MIN_GROUP, []));   // a department of 2: none of its own
        $this->assertSame(['d3'], WeeklySummary::todo([1 => 5, 3 => 3], 3, ['company' => ['status' => 'ok'], 'd1' => ['status' => 'failed', 'tries' => 3]]));
        $this->assertSame(['from' => 94, 'to' => 91, 'diff' => 3, 'direction' => 'down'], WeeklySummary::change(['r' => 91], ['r' => 94])['r']);
        $kept = WeeklySummary::keep(['2026-11-08' => [], '2026-11-15' => ['company' => []], '2026-11-01' => []], '2026-11-22');
        $this->assertSame(['2026-11-22', '2026-11-15'], array_keys($kept));
    }

    public function testSettings(): void
    {
        $this->assertSame(AiSettings::DEFAULTS, AiSettings::config(null));
        $this->assertSame(['per_user_day' => 5, 'site_day' => 200, 'summary_hour' => 9, 'requests' => 0, 'schedule' => 0], AiSettings::config(['per_user_day' => '5', 'summary_hour' => 9, 'site_day' => 0]));
        $this->assertSame(['value' => [], 'error' => ''], AiSettings::fromPost(['ai_per_user_day' => '20', 'ai_site_day' => '200', 'ai_summary_hour' => '7']));
        $this->assertSame(['value' => ['per_user_day' => 10], 'error' => ''], AiSettings::fromPost(['ai_per_user_day' => '10', 'ai_site_day' => '200', 'ai_summary_hour' => '7']));
        $this->assertSame('ai_limits', AiSettings::fromPost(['ai_per_user_day' => '0', 'ai_site_day' => '200', 'ai_summary_hour' => '7'])['error']);
        $this->assertSame('ai_hour', AiSettings::fromPost(['ai_per_user_day' => '1', 'ai_site_day' => '200', 'ai_summary_hour' => '24'])['error']);
    }
}
