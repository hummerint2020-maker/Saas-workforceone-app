<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Ai\Groq;
use WorkforceOne\Ai\ReportQueries as Q;

/** AI on reports with Groq, and the question rules (owner's 3.31.175.3 build). Today: Thursday 3 December 2026. */
final class AiGroqTest extends TestCase
{
    private function ctx(): array
    {
        return ['today' => '2026-12-03', 'admin' => true, 'departments' => ['d1' => 7], 'teams' => [],
            'ranges' => ['this_month' => ['2026-12-01', '2026-12-03'], 'last_month' => ['2026-11-01', '2026-11-30'], 'this_week' => ['2026-11-29', '2026-12-03']]];
    }

    public function testTheRequestBodyAndTheAnswer(): void
    {
        $b = Groq::body('I', ['q' => 'سؤال'], Q::schema());
        $this->assertSame(Groq::MODEL, $b['model']);
        $this->assertSame(['system', 'user'], array_column($b['messages'], 'role'));
        $this->assertSame('{"q":"سؤال"}', $b['messages'][1]['content']);
        $s = $b['response_format']['json_schema']['schema'];
        $this->assertSame('object', $s['type']);
        $this->assertSame('string', $s['properties']['query']['type']);
        $this->assertSame(Q::QUERIES, $s['properties']['query']['enum']);
        $this->assertFalse($s['additionalProperties']);
        $ok = json_encode(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => '{"query":"none"}']]]]);
        $this->assertSame(['query' => 'none'], Groq::json((string) $ok));
        $this->assertNull(Groq::json((string) json_encode(['choices' => [['finish_reason' => 'length', 'message' => ['content' => '{"query":"none"}']]]])));
        $this->assertNull(Groq::json((string) json_encode(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'not json']]]])));
        $this->assertNull(Groq::json('<html>'));
    }

    public function testANamedMonthSetsThePeriod(): void
    {
        $c = $this->ctx();
        $p = Q::validate(['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'attendance_rate'], $c, 'نسبة الحضور في أكتوبر؟');
        $this->assertSame(['2026-10-01', '2026-10-31'], [$p['start'], $p['end']]);
        $p = Q::validate(['query' => 'attendance_totals', 'period' => 'last_month', 'metric' => 'attendance_rate'], $c, 'Attendance in December');
        $this->assertSame(['2026-12-01', '2026-12-03'], [$p['start'], $p['end']]);   // the current month: up to today
        $p = Q::validate(['query' => 'attendance_totals', 'period' => 'custom', 'start' => '2026-10-05', 'end' => '2026-10-10', 'metric' => 'attendance_rate'], $c, 'الأسبوع الأول من أكتوبر');
        $this->assertSame(['2026-10-05', '2026-10-10'], [$p['start'], $p['end']]);   // a narrower range is kept
        $p = Q::validate(['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'attendance_rate'], $c, 'Attendance in March');
        $this->assertSame('2026-03-01', $p['start']);
    }

    public function testSimpleArabicQuestionsAndLists(): void
    {
        $c = $this->ctx();
        $p = Q::validate(['query' => 'attendance_totals', 'period' => 'this_month'], $c, 'مين غاب الشهر ده؟');
        $this->assertSame(['attendance_people', 'absent', 'gt', 0], [$p['query'], $p['metric'], $p['op'], $p['value']]);
        $p = Q::validate(['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'late'], $c, 'مين اتأخر أكتر من 3 مرات؟');
        $this->assertSame(['gt', 3], [$p['op'], $p['value']]);
        $p = Q::validate(['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'late'], $c, 'مين ما اتأخرش ولا مرة؟');
        $this->assertSame(['eq', 0], [$p['op'], $p['value']]);
        $this->assertSame(5, Q::validate(['query' => 'attendance_people', 'metric' => 'late', 'limit' => 20], $c, 'أول 5 موظفين اتأخروا')['display_limit']);
        $this->assertSame(PHP_INT_MAX, Q::validate(['query' => 'attendance_people', 'metric' => 'late'], $c, 'مين اتأخر؟')['display_limit']);
        // Without the question (as before 3.31.175.3) nothing is overridden.
        $p = Q::validate(['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'attendance_rate'], $c);
        $this->assertSame(['attendance_totals', '2026-12-01'], [$p['query'], $p['start']]);
        $this->assertArrayNotHasKey('display_limit', $p);
    }

    public function testTheRulesNeverOverrideACorrectPick(): void
    {
        $c = $this->ctx();
        // 1. The pick's own top-N is kept.
        $this->assertSame(5, Q::validate(['query' => 'attendance_people', 'metric' => 'absent', 'sort' => 'desc', 'limit' => 5], $c, 'Who are the five most absent employees?')['display_limit']);
        $this->assertSame(3, Q::validate(['query' => 'attendance_people', 'metric' => 'absent', 'limit' => 3], $c, 'أكثر 3 موظفين غيابا')['display_limit']);
        // 2. An ascending pick stays ascending.
        $this->assertSame('asc', Q::validate(['query' => 'attendance_people', 'metric' => 'late', 'sort' => 'asc', 'limit' => 5], $c, 'اعلى 5 موظفين التزاما بالمواعيد')['sort']);
        $this->assertSame('asc', Q::validate(['query' => 'attendance_people', 'metric' => 'late', 'sort' => 'asc'], $c, 'top 10 employees who were rarely late')['sort']);
        // 3. A threshold or a ranking the pick set is kept.
        $p = Q::validate(['query' => 'attendance_people', 'metric' => 'late', 'op' => 'lte', 'value' => 1], $c, 'Who was never late or late only once?');
        $this->assertSame(['lte', 1], [$p['op'], $p['value']]);
        $p = Q::validate(['query' => 'attendance_people', 'metric' => 'late'], $c, 'Rank employees by how many times they were late');
        $this->assertSame(['', null], [$p['op'], $p['value']]);
        // 4. A range ending in a month, and a person called June.
        $p = Q::validate(['query' => 'attendance_totals', 'period' => 'custom', 'start' => '2026-10-01', 'end' => '2026-11-30', 'metric' => 'attendance_rate'], $c, 'attendance in the two months ending in november');
        $this->assertSame(['2026-10-01', '2026-11-30'], [$p['start'], $p['end']]);
        $p = Q::validate(['query' => 'attendance_totals', 'period' => 'this_month', 'employee_name' => 'June', 'metric' => 'attendance_rate'], $c, 'Attendance for June');
        $this->assertSame('2026-12-01', $p['start']);
        // 8. Every working day stops at yesterday.
        $p = Q::validate(['query' => 'attendance_totals', 'period' => 'this_month'], $c, 'مين حضر في ميعاده كل ايام الشغل الشهر ده');
        $this->assertSame(['2026-12-01', '2026-12-02', true], [$p['start'], $p['end'], $p['all_expected_on_time'] ?? false]);
    }
}
