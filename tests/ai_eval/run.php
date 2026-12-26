<?php
/**
 * AI on reports: the evaluation set (docs/tasks/ai-prompts.md item 10). Sends call 1 exactly as production builds it
 * (ReportQueries::pickData / instruction / schema, Gemini::body or Groq::body) for each question in questions.json, checks the
 * answer the way production does (validate, answerLanguage, followUp) and grades it. Synthetic data only: no WordPress, no
 * database, no site.
 *
 *   php tests/ai_eval/run.php --dry                      no network: every request builds and every expected plan validates
 *   php tests/ai_eval/run.php --provider=gemini|groq [--model=…] [--only=eg-,nx-04] [--delay=4] [--save-baseline]
 *   A run is PASS or FAIL only with a baseline.json for that provider; without one it is "partial" (--save-baseline records this run's routes).
 *
 * The key is read from the environment only (AI_EVAL_GEMINI_KEY / AI_EVAL_GROQ_KEY), sent only in its header, never printed or
 * written. Results: tests/ai_eval/results/ (not committed) and, in GitHub Actions, the step summary.
 */
define('ABSPATH', __DIR__ . '/');
date_default_timezone_set('UTC');
require dirname(__DIR__, 2) . '/workforce-one/src/autoload.php';

use WorkforceOne\Ai\Gemini;
use WorkforceOne\Ai\Groq;
use WorkforceOne\Ai\PickRepair;
use WorkforceOne\Ai\ReportAnswer;
use WorkforceOne\Ai\ReportQueries as Q;

$opt = getopt('', ['dry', 'provider:', 'model:', 'only:', 'delay:']);
$dry = isset($opt['dry']);
$provider = (string) ($opt['provider'] ?? 'gemini');
if (!in_array($provider, ['gemini', 'groq'], true)) { fwrite(STDERR, "--provider is gemini or groq\n"); exit(2); }
$model = (string) ($opt['model'] ?? ($provider === 'groq' ? Groq::MODEL : Gemini::DEFAULT_MODEL));
$delay = max(0, (int) ($opt['delay'] ?? 4));
$set = json_decode((string) file_get_contents(__DIR__ . '/questions.json'), true);
$items = array_values(array_filter($set['items'], function ($i) use ($opt) { return !isset($opt['only']) || (bool) preg_match('/^(?:' . str_replace(',', '|', preg_quote((string) $opt['only'], '/')) . ')/', $i['id']); }));

/** The fixed synthetic context (today: Thursday 10 December 2026). */
function ctx(array $over = []): array
{
    return $over + ['today' => '2026-12-10', 'admin' => true, 'departments' => ['d1' => 1, 'd2' => 2], 'teams' => ['t1' => 'Field'],
        'ranges' => ['today' => ['2026-12-10', '2026-12-10'], 'yesterday' => ['2026-12-09', '2026-12-09'], 'this_week' => ['2026-12-06', '2026-12-10'],
            'last_week' => ['2026-11-29', '2026-12-03'], 'this_month' => ['2026-12-01', '2026-12-10'], 'last_month' => ['2026-11-01', '2026-11-30']]];
}

function request(array $item, string $provider, string $model): array
{
    $c = ctx((array) ($item['ctx'] ?? []));
    $data = Q::pickData($c, [0, 1, 2, 3, 4], [['ref' => 'd1', 'name' => 'Sales'], ['ref' => 'd2', 'name' => 'Operations']], [['ref' => 't1', 'name' => 'Field']],
        (array) ($item['earlier'] ?? []), (string) $item['q']);
    $body = $provider === 'groq' ? ['model' => $model] + Groq::body(Q::instruction($c), $data, Q::schema($c)) : Gemini::body(Q::instruction($c), $data, Q::schema($c), $model, 4096, true, true);   // as production
    return [$c, $data, $body];
}

/** @return array{status:int,body:string,ms:int} */
function post(string $provider, string $model, array $body): array
{
    $key = (string) getenv($provider === 'groq' ? 'AI_EVAL_GROQ_KEY' : 'AI_EVAL_GEMINI_KEY');
    if ($key === '') { fwrite(STDERR, "No key in the environment for $provider.\n"); exit(2); }
    $url = $provider === 'groq' ? Groq::URL : Gemini::url($model);
    $h = ['Content-Type: application/json', $provider === 'groq' ? 'Authorization: Bearer ' . $key : 'x-goog-api-key: ' . $key];
    $t = microtime(true);
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
    $out = (string) curl_exec($ch);
    $st = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $st, 'body' => $out, 'ms' => (int) round((microtime(true) - $t) * 1000)];
}

/** Grades one answer. @return array{route:bool,lang:bool,outcome:string,false_clarify:bool,why:string} */
function grade(array $item, array $c, array $data, ?array $pick): array
{
    $e = $item['expect'];
    // As production (3.31.211): small slips are put right, then the strict check.
    if ($pick !== null) $pick = PickRepair::fix($pick, $c, (string) $item['q'], array_column($data['departments'], 'name', 'ref'), array_column($data['teams'], 'name', 'ref'))['pick'];
    $plan = $pick === null ? ['ok' => false, 'reason' => 'unclear'] : Q::validate($pick, $c, (string) $item['q']);
    $lang = Q::answerLanguage($pick, (string) $item['q']);
    $fu = Q::followUp($pick, $plan, $lang, (string) $item['q'], false, ReportAnswer::allowed($data));
    $outcome = !empty($plan['ok']) ? 'query' : ($fu['type'] === 'clarify' ? 'clarify' : ($fu['type'] === 'suggest' ? 'suggest' : 'refuse'));
    $route = $outcome === $e['outcome'] || ($e['outcome'] === 'refuse' && $outcome === 'suggest');   // a refusal with a suggestion is fine
    $why = $route ? '' : "outcome $outcome";
    if ($route && $e['outcome'] === 'query') {
        foreach (['query', 'metric', 'op', 'value', 'group_by'] as $k) if (array_key_exists($k, $e) && ($plan[$k] ?? null) !== $e[$k]) { $route = false; $why = "$k " . json_encode($plan[$k] ?? null); break; }
        if ($route && isset($e['period'])) {
            [$s, $en] = $c['ranges'][$e['period']];
            if (($plan['start'] ?? '') !== $s || ($plan['end'] ?? '') !== min($en, $c['today'])) { $route = false; $why = 'period ' . ($plan['start'] ?? '') . '..' . ($plan['end'] ?? ''); }
        }
        if ($route && !empty($e['compare']) && empty($plan['compare'])) { $route = false; $why = 'no comparison'; }
        if ($route && isset($e['compare_dates']) && ($plan['compare'] ?? null) !== $e['compare_dates']) { $route = false; $why = 'compared with ' . json_encode($plan['compare'] ?? null); }
        if ($route && isset($e['dates']) && [$plan['start'], $plan['end']] !== $e['dates']) { $route = false; $why = 'dates ' . $plan['start'] . '..' . $plan['end']; }
        if ($route && isset($e['category']) && ($plan['category'] ?? '') !== $e['category']) { $route = false; $why = 'category ' . json_encode($plan['category'] ?? null); }
        if ($route && isset($e['sort']) && ($plan['sort'] ?? '') !== $e['sort']) { $route = false; $why = 'sort'; }
        if ($route && isset($e['department']) && (int) ($plan['department'] ?? 0) !== (int) $c['departments'][$e['department']]) { $route = false; $why = 'department'; }
    }
    return ['route' => $route, 'lang' => $lang === ($e['language'] ?? $lang), 'outcome' => $outcome, 'false_clarify' => $outcome === 'clarify' && $e['outcome'] !== 'clarify', 'why' => $why];
}

if ($dry) {
    $bad = 0;
    foreach ($items as $it) {
        [$c, $data, $body] = request($it, 'gemini', Gemini::DEFAULT_MODEL);
        request($it, 'groq', Groq::MODEL);
        if (!is_string(json_encode($body))) { echo "FAIL {$it['id']}: the request does not encode\n"; $bad++; }
        $e = $it['expect'];
        if ($e['outcome'] !== 'query') continue;
        $pick = array_intersect_key($e, array_flip(['query', 'metric', 'op', 'value', 'group_by', 'department', 'category', 'sort'])) + ['language' => $e['language']];
        if (!isset($pick['metric']) && $pick['query'] === 'attendance_people') $pick['metric'] = 'present';
        if (isset($e['dates'])) $pick = $e['query'] === 'schedule_day' ? $pick + ['date' => $e['dates'][0]] : $pick + ['period' => 'custom', 'start' => $e['dates'][0], 'end' => $e['dates'][1]];
        if (isset($e['value']) && !isset($e['op'])) $pick['op'] = 'eq';
        if (isset($e['period'])) $pick['period'] = $e['period'];
        if (!empty($e['compare']) || isset($e['compare_dates'])) $pick['compare'] = 'previous_period';
        $g = grade($it, $c, $data, $pick);
        if (!$g['route'] || !$g['lang']) { echo "FAIL {$it['id']}: the expected plan does not validate ({$g['why']})\n"; $bad++; }
    }
    echo ($bad ? "FAILED" : "OK") . ": " . count($items) . " questions, every request builds" . ($bad ? '' : ' and every expected plan validates') . "\n";
    exit($bad ? 1 : 0);
}

$rows = []; $ms = []; $down = [];
foreach ($items as $n => $it) {
    if ($n && $delay) sleep($delay);
    [$c, $data, $body] = request($it, $provider, $model);
    // A provider that is busy says nothing about understanding: asked again, and counted apart when it stays busy.
    for ($try = 0; $try < 5; $try++) {
        $r = post($provider, $model, $body);
        if (!in_array($r['status'], [0, 429, 500, 503], true)) break;
        sleep($r['status'] === 429 ? 30 : 8);
    }
    if ($r['status'] !== 200) { $down[] = $it['id']; printf("%-6s %-9s DOWN  HTTP %d\n", $it['id'], $it['style'], $r['status']); continue; }
    $ms[] = $r['ms'];
    $pick = $provider === 'groq' ? Groq::json($r['body']) : Gemini::json($r['body']);
    $g = grade($it, $c, $data, $pick);
    if (!$g['route']) $g['pick'] = $pick;
    $rows[$it['id']] = $g + ['style' => $it['style']];
    printf("%-6s %-9s %-5s %-5s %s\n", $it['id'], $it['style'], $g['route'] ? 'ok' : 'MISS', $g['lang'] ? 'ok' : 'LANG', $g['why'] . (!$g['route'] && getenv('AI_EVAL_VERBOSE') ? ' ' . json_encode($pick, JSON_UNESCAPED_UNICODE) : ''));
}
$route = count(array_filter($rows, function ($r) { return $r['route']; }));
$lang = count(array_filter($rows, function ($r) { return $r['lang']; }));
$fc = count(array_filter($rows, function ($r) { return $r['false_clarify']; }));
$worse = [];
$base = is_file(__DIR__ . '/baseline.json') ? json_decode((string) file_get_contents(__DIR__ . '/baseline.json'), true) : null;
if (is_array($base) && isset($base[$provider])) foreach ($rows as $id => $r) if (!$r['route'] && !empty($base[$provider][$id])) $worse[] = $id;
sort($ms);
$p = function ($q) use ($ms) { return $ms ? $ms[(int) floor((count($ms) - 1) * $q)] : 0; };
$total = count($rows);
$all = count($set['items']);
$hasBase = is_array($base) && isset($base[$provider]);
// No baseline for this provider: "worse than the baseline" cannot be judged, so the run is partial, never PASS (review 3.31.191, 4).
$pass = $total === $all && $hasBase ? ($route >= 0.9 * $all && $lang >= 0.96 * $all && $fc <= 2 && count($worse) <= 2) : null;
if ($total === $all && in_array('--save-baseline', $argv, true)) {
    $b = is_array($base) ? $base : [];
    $b[$provider] = array_map(function ($r) { return (bool) $r['route']; }, $rows);
    file_put_contents(__DIR__ . '/baseline.json', json_encode($b, JSON_PRETTY_PRINT) . "\n");
    echo "baseline.json saved for $provider\n";
}
$md = "### AI evaluation ($provider, $model)\n\n| | |\n|---|---|\n| Route | $route / $total |\n| Language | $lang / $total |\n| Provider busy, not counted | " . (implode(', ', $down) ?: 'none') . " |\n| False clarifying questions | $fc |\n| Worse than the baseline | " . (!$hasBase ? 'no baseline yet' : (count($worse) ? implode(', ', $worse) : 'none')) . " |\n| Latency p50 / p95 | {$p(0.5)} / {$p(0.95)} ms |\n| Result | " . ($pass === null ? ($hasBase ? 'partial run' : 'partial run (no baseline)') : ($pass ? 'PASS' : 'FAIL')) . " |\n";
@mkdir(__DIR__ . '/results');
file_put_contents(__DIR__ . '/results/' . $provider . '-' . gmdate('Ymd-His') . '.json', json_encode(['provider' => $provider, 'model' => $model, 'rows' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "\n" . $md;
if (getenv('GITHUB_STEP_SUMMARY')) file_put_contents((string) getenv('GITHUB_STEP_SUMMARY'), $md, FILE_APPEND);
exit($pass === false ? 1 : 0);
