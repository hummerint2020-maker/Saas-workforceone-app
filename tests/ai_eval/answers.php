<?php
/**
 * AI on reports: the answers (call 2; docs/tasks/ai-answers.md). Runs the plugin's own code (air_run, air_explain_data, the checks)
 * over a made-up company of 23 people and shows what is sent, what the plugin writes by itself and, with a key, what the provider
 * writes. No WordPress, no database, no site, no real person.
 *
 *   php tests/ai_eval/answers.php --dry [--show]          no network: every case computes, its facts hold up and the request builds
 *   php tests/ai_eval/answers.php --provider=gemini|groq [--model=…] [--delay=4]
 *
 * The key is read from the environment only (AI_EVAL_GEMINI_KEY / AI_EVAL_GROQ_KEY), as run.php.
 */
define('ABSPATH', __DIR__ . '/');
date_default_timezone_set('UTC');
$plugin = dirname(__DIR__, 2) . '/workforce-one';
require $plugin . '/src/autoload.php';
require $plugin . '/includes/trait-ai-reports.php';
require $plugin . '/includes/trait-ai-reports-requests.php';
require $plugin . '/includes/trait-ai-reports-schedule.php';

use WorkforceOne\Ai\Gemini;
use WorkforceOne\Ai\Groq;
use WorkforceOne\Ai\ReportAnswer;
use WorkforceOne\Ai\ReportQueries as Q;

if (!function_exists('current_time')) { function current_time($f) { return $f === 'Y-m-d' ? '2026-12-10' : '2026-12-10 12:00:00'; } }

/** The plugin's AI traits over a made-up company: the same days every run. Today: Thursday 10 December 2026. */
final class AiEvalCompany
{
    use EWS_Ai_Reports_Trait;
    use EWS_Ai_Reports_Requests_Trait;
    use EWS_Ai_Reports_Schedule_Trait;

    private const DEPARTMENTS = [1 => 'المبيعات', 2 => 'العمليات', 3 => 'المخازن'];
    private const NAMES = ['كريم ناجي', 'سارة عادل', 'عمر حسن', 'منى فؤاد', 'ليلى سمير', 'يوسف كمال', 'هبة شريف', 'طارق منير', 'نور أشرف', 'سامي رشدي', 'دينا وليد', 'حسام فتحي',
        'رنا ماجد', 'علي زكي', 'مروة نبيل', 'باسم عاطف', 'ريهام جمال', 'فادي عزت', 'سلمى هاني', 'وائل صبري', 'إنجي رؤوف', 'شادي مراد', 'نهى بدر'];
    /** How often each person is late or absent, in 100 days. */
    private const LATE = [55, 48, 40, 12, 10, 8, 5, 0, 20, 5, 0, 4, 35, 0, 6, 0, 3, 0, 9, 0, 0, 2, 0];
    private const ABSENT = [10, 4, 0, 2, 0, 0, 3, 0, 25, 2, 0, 0, 12, 0, 0, 3, 0, 0, 0, 0, 2, 0, 0];

    /** @return array<string,mixed> */
    public function scope(): array
    {
        $emps = [];
        foreach (self::NAMES as $i => $n) $emps[] = (object) ['id' => $i + 1, 'name' => $n, 'department_id' => $i < 8 ? 1 : ($i < 16 ? 2 : 3), '_report_teams' => []];
        return ['emps' => $emps, 'departments' => self::DEPARTMENTS, 'teams' => [], 'dref' => ['d1' => 1, 'd2' => 2, 'd3' => 3], 'tref' => [], 'admin' => true];
    }

    /** @param array<string,mixed> $plan @return array{0:array<string,mixed>|string,1:array<string,mixed>} the result, and call 2's data */
    public function answer(array $plan, string $q, string $lang, string $earlier = ''): array
    {
        $res = $this->air_run($plan, $this->scope());
        return [$res, is_array($res) && !isset($res['_choose']) ? $this->air_explain_data($res, $q, $lang, $earlier) : []];
    }

    private function people_department_names() { return self::DEPARTMENTS; }

    private function report_days($emps, $s, $e)
    {
        $out = [];
        for ($t = (int) strtotime($s . ' 12:00'), $end = (int) strtotime($e . ' 12:00'); $t <= $end; $t += 86400) {
            $d = gmdate('Y-m-d', $t); $w = (int) gmdate('w', $t);
            if ($w > 4) continue;
            foreach ($emps as $x) {
                $i = (int) $x->id - 1;
                $r = crc32($d . '|' . $x->id) % 100;
                $before = $d < '2026-12-01' ? 0.5 : ($w === 4 ? 1.6 : 1.0);   // November was better; Thursdays are worse
                $bucket = $r < self::ABSENT[$i] * $before ? 'Absent' : ($r < (self::ABSENT[$i] + self::LATE[$i]) * $before ? 'Late' : 'Present');
                $out[] = ['employee_id' => (int) $x->id, 'employee' => (string) $x->name, 'date' => $d, 'expected' => true, 'bucket' => $bucket, 'result' => $bucket,
                    'late_minutes' => $bucket === 'Late' ? 8 + $r : 0, 'early_minutes' => 0, 'missing_sign_out' => $bucket !== 'Absent' && $r === 77, 'net_minutes' => 480, 'expected_minutes' => 480, 'sign_in' => ''];
            }
        }
        return $out;
    }

    private function report_leave_data($s, $e, $emps)
    {
        $o = [];
        foreach ($emps as $x) { $i = (int) $x->id; $o[$i] = ['employee' => (string) $x->name, 'leave_days' => $i % 6 === 0 ? 3 : 0, 'approved_requests' => $i % 6 === 0 ? 1 : 0, 'pending_requests' => $i % 9 === 0 ? 1 : 0, 'balances' => []]; }
        return [$o];
    }
}

$cases = [
    ['مين اتأخر أكتر من مرتين الشهر ده؟', ['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'late', 'op' => 'gt', 'value' => 2]],
    ['مين اتأخر الشهر ده؟', ['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'late', 'op' => 'gt', 'value' => 0]],
    ['نسبة الحضور الشهر ده كام؟', ['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'attendance_rate']],
    ['نسبة الحضور الشهر ده مقارنة بالشهر اللي فات', ['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'attendance_rate', 'compare' => 'previous_month']],
    ['قسم المبيعات غاب كام يوم الشهر ده؟', ['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'absent', 'department' => 'd1']],
    ['أنهي قسم تأخيره أكتر الشهر ده؟', ['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'late', 'group_by' => 'department']],
    ['الحضور ماشي إزاي يوم بيوم؟', ['query' => 'attendance_trend', 'period' => 'custom', 'start' => '2026-11-15', 'end' => '2026-12-10']],
    ['كريم ناجي عامل إيه الشهر ده؟', ['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'attendance_rate', 'employee_name' => 'كريم ناجي']],
    ['مين أحسن ٥ في الالتزام؟', ['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'punctuality_rate', 'limit' => 5]],
    ['مين غاب أكتر من ١٠ أيام؟', ['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'absent', 'op' => 'gt', 'value' => 10]],
    ['الإجازات الشهر ده كام يوم؟', ['query' => 'leave_totals', 'period' => 'this_month', 'metric' => 'leave_days']],
    ['Who was late more than twice this month?', ['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'late', 'op' => 'gt', 'value' => 2]],
    ['How is attendance this week?', ['query' => 'attendance_totals', 'period' => 'this_week', 'metric' => 'attendance_rate']],
    // 3.32.0: the rankings and measures of 3.31.211 and 3.31.212 (docs/tasks/ai-understanding.md) in the plugin's own sentences.
    ['مين أكتر واحد اتأخر الشهر ده؟', ['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'late', 'op' => 'gt', 'value' => 0, 'sort' => 'desc', 'limit' => 1]],
    ['مين أكتر واحد مش ملتزم الشهر ده؟', ['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'commitment_rate', 'sort' => 'asc', 'limit' => 3]],
    ['نسبة الالتزام الشهر ده كام؟', ['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'commitment_rate']],
    ['مين حضر أكتر من ٥ أيام الشهر ده؟', ['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'attended', 'op' => 'gt', 'value' => 5]],
    ['مين اشتغل أكتر من ٦٠ ساعة الشهر ده؟', ['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'worked_minutes', 'op' => 'gt', 'value' => 3600]],
    ['Who worked the most hours this month?', ['query' => 'attendance_people', 'period' => 'this_month', 'metric' => 'worked_minutes', 'sort' => 'desc', 'limit' => 3]],
    ['أنهي أقسام غيابها أكتر من يوم الشهر ده؟', ['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'absent', 'op' => 'gt', 'value' => 1, 'group_by' => 'department']],
    ['Which departments were late more than 30 times this month?', ['query' => 'attendance_totals', 'period' => 'this_month', 'metric' => 'late', 'op' => 'gt', 'value' => 30, 'group_by' => 'department']],
];

$opt = getopt('', ['dry', 'show', 'provider:', 'model:', 'delay:']);
$dry = isset($opt['dry']);
$provider = (string) ($opt['provider'] ?? 'gemini');
if (!in_array($provider, ['gemini', 'groq'], true)) { fwrite(STDERR, "--provider is gemini or groq\n"); exit(2); }
$model = (string) ($opt['model'] ?? ($provider === 'groq' ? Groq::MODEL : Gemini::DEFAULT_MODEL));
$key = (string) getenv($provider === 'groq' ? 'AI_EVAL_GROQ_KEY' : 'AI_EVAL_GEMINI_KEY');
if (!$dry && $key === '') { fwrite(STDERR, "No key in the environment for $provider.\n"); exit(2); }
$ctx = ['today' => '2026-12-10', 'admin' => true, 'departments' => ['d1' => 1, 'd2' => 2, 'd3' => 3], 'teams' => [],
    'ranges' => ['today' => ['2026-12-10', '2026-12-10'], 'this_week' => ['2026-12-06', '2026-12-10'], 'last_week' => ['2026-11-29', '2026-12-03'], 'this_month' => ['2026-12-01', '2026-12-10'], 'last_month' => ['2026-11-01', '2026-11-30']]];
// A notice is a failure: "$v،" in a string is another variable's name to PHP.
set_error_handler(function ($no, $msg, $file, $line) { throw new ErrorException($msg, 0, $no, $file, $line); });
$company = new AiEvalCompany();
$bad = 0;
foreach ($cases as $i => [$q, $pick]) {
    $lang = Q::language($q);
    $plan = Q::validate($pick, $ctx, $q);
    if (!$plan['ok']) { echo "FAIL $q: the plan does not validate\n"; $bad++; continue; }
    [$res, $sent] = $company->answer($plan, $q, $lang);
    $facts = (array) ($sent['facts'] ?? []);
    $instruction = ReportAnswer::instruction(false);
    $body = $provider === 'groq' ? ['model' => $model] + Groq::body($instruction, $sent, ReportAnswer::answerSchema()) : Gemini::body($instruction, $sent, ReportAnswer::answerSchema(), $model);
    // The plugin's own sentences pass the check the AI's words get.
    $own = ReportAnswer::readAnswer(['answer' => $facts[0] ?? '', 'points' => array_slice($facts, 1)], $sent);
    if (!$facts || $own['status'] !== 'ok' || count($own['points']) !== min(ReportAnswer::MAX_POINTS, count($facts) - 1) || !is_string(json_encode($body))) { echo "FAIL $q: " . json_encode([$facts, $own], JSON_UNESCAPED_UNICODE) . "\n"; $bad++; }
    if (isset($opt['show']) || !$dry) echo "\n## $q\n" . implode("\n", array_map(function ($f) { return '  plugin: ' . $f; }, $facts)) . "\n";
    if ($dry) continue;
    if ($i) sleep(max(0, (int) ($opt['delay'] ?? 4)));
    $ch = curl_init($provider === 'groq' ? Groq::URL : Gemini::url($model));
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', $provider === 'groq' ? 'Authorization: Bearer ' . $key : 'x-goog-api-key: ' . $key]]);
    $out = (string) curl_exec($ch);
    $st = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $r = ReportAnswer::readAnswer($st === 200 ? ($provider === 'groq' ? Groq::json($out) : Gemini::json($out)) : null, $sent);
    echo "  $provider ($st, $r[status]): $r[text]\n" . implode('', array_map(function ($p) { return "    - $p\n"; }, $r['points']));
    if ($r['status'] !== 'ok') $bad++;
}
echo ($bad ? "FAILED: $bad" : 'OK') . ' of ' . count($cases) . " answers\n";
exit($bad ? 1 : 0);
