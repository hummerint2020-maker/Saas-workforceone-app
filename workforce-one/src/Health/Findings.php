<?php
namespace WorkforceOne\Health;

if (!defined('ABSPATH')) exit;

/**
 * System health → "Look at this first": the rules that turn what was measured into a ranked list.
 * Returns codes and numbers; the plugin words them (so they translate). Pure.
 *
 * Input:
 *  - routes: route => [n, timed_n (of those, the loads the times below are of; without it: all of them), failed, fatal, hist (20), ms_max, pq_sum, pq_n, mem_pct (highest share of the request's own memory limit), max_repeat, repeat_caller,
 *            recent_p50, recent_n, before_p50, before_n, version (the release the slowdown started with, or ''),
 *            slow_n, slow_ms_sum, slow_db_us_sum, slow_ext_us_sum (loads over the limit with query detail, 3.31.150)]
 *  - queries: list of [route, caller, ms_max]            (single slow queries)
 *  - errors: list of [file, line, message, n]            (PHP errors first seen in the last 24 hours)
 *  - cron: hook => [overdue_min (0 when not late), failed (bool)]
 * A page or route that is not the plugin's own gets no time, failure, regression or memory finding (that is the site's, or another
 * plugin's); only a fatal error from the plugin's code and the cost of its queries.
 */
final class Findings
{
    public const SEVERITIES = ['critical' => 0, 'warning' => 1, 'note' => 2];

    /**
     * @param array<string,mixed> $in
     * @param array<string,int|string> $s Settings::settings()
     * @return list<array{key:string,severity:string,rule:string,route:string,args:array<string,mixed>,impact:float}>
     */
    public static function evaluate(array $in, array $s): array
    {
        $out = [];
        $add = static function (string $key, string $sev, string $rule, string $route, array $args, float $impact = 0.0) use (&$out): void {
            $out[$key] = ['key' => $key, 'severity' => $sev, 'rule' => $rule, 'route' => $route, 'args' => $args, 'impact' => $impact];
        };
        foreach ((array) ($in['routes'] ?? []) as $route => $r) {
            $route = (string) $route;
            $n = (int) ($r['n'] ?? 0);
            $fatal = (int) ($r['fatal'] ?? 0);
            if ($fatal > 0) $add('fatal:' . $route, 'critical', 'fatal', $route, ['n' => $fatal], 1000000 + $fatal);
            $own = !Routes::foreign($route);
            if ($own && $n >= $s['min_runs']) {
                $failed = (int) ($r['failed'] ?? 0);
                if ($failed > 0 && $failed / $n * 100 >= $s['fail_pct']) $add('fail_rate:' . $route, 'critical', 'fail_rate', $route, ['failed' => $failed, 'n' => $n], 500000 + $failed);
            }
            // The times need enough loads of their own: some loads may have none that can be compared (3.31.215).
            $timed = (int) ($r['timed_n'] ?? $n);
            if ($own && $timed >= $s['min_runs']) {
                $limit = Routes::heavy($route) ? (int) $s['heavy_ms'] : (int) $s['slow_ms'];
                $p95 = Stats::percentile((array) ($r['hist'] ?? []), 0.95, (int) ($r['ms_max'] ?? 0));
                if ($p95 > $limit) {
                    // Where the slow loads' time went (3.31.150): only with enough measured slow loads; '' otherwise.
                    $split = Stats::split((int) ($r['slow_n'] ?? 0), (int) ($r['slow_ms_sum'] ?? 0), (int) ($r['slow_db_us_sum'] ?? 0), (int) ($r['slow_ext_us_sum'] ?? 0), Settings::SPLIT_MIN_SLOW, Settings::SPLIT_MOSTLY);
                    $add('slow:' . $route, 'warning', 'slow', $route, ['p95' => $p95, 'limit' => $limit, 'max' => (int) ($r['ms_max'] ?? 0), 'n' => $timed,
                        'cause' => $split ? $split['cause'] : '', 'db_ms' => $split ? $split['db_ms'] : 0, 'ext_ms' => $split ? $split['ext_ms'] : 0, 'out_ms' => $split ? $split['out_ms'] : 0, 'split_n' => $split ? $split['n'] : 0],
                        (float) $timed * ($p95 - $limit));
                }
            }
            if ($own && (int) ($r['recent_n'] ?? 0) >= $s['min_runs'] && (int) ($r['before_n'] ?? 0) >= $s['min_runs']
                && Stats::slower((float) $r['before_p50'], (float) $r['recent_p50'], (int) $s['regression_pct'], (int) $s['regression_ms'])) {
                $add('regression:' . $route, 'warning', 'regression', $route, ['before' => (int) $r['before_p50'], 'after' => (int) $r['recent_p50'], 'version' => (string) ($r['version'] ?? '')],
                    (float) $r['recent_n'] * ((float) $r['recent_p50'] - (float) $r['before_p50']));
            }
            if ((int) ($r['max_repeat'] ?? 0) >= $s['repeat']) $add('repeat:' . $route, 'warning', 'repeat', $route, ['times' => (int) $r['max_repeat'], 'caller' => (string) ($r['repeat_caller'] ?? '')], (float) $r['max_repeat']);
            $pq = (int) ($r['pq_n'] ?? 0);
            if ($pq > 0) {
                $avg = (int) round((float) $r['pq_sum'] / $pq);
                if (!$own) {
                    if ($avg >= 20) $add('other_cost:' . $route, 'note', 'other_cost', $route, ['avg' => $avg]);
                } elseif ($avg >= $s['queries']) {
                    $add('many_queries:' . $route, 'warning', 'many_queries', $route, ['avg' => $avg], (float) $avg);
                }
            }
            if ($own && (int) ($r['mem_pct'] ?? 0) >= $s['memory_pct']) {
                $add('memory:' . $route, 'warning', 'memory', $route, ['pct' => (int) $r['mem_pct']], (float) $r['mem_pct']);
            }
        }
        foreach ((array) ($in['queries'] ?? []) as $q) {
            // One caller may come more than once (its reads and its writes): its slowest counts (3.31.215).
            $k = 'slow_query:' . $q['route'] . ':' . $q['caller'];
            if ((int) ($q['ms_max'] ?? 0) >= $s['slow_query_ms'] && (int) $q['ms_max'] > (int) ($out[$k]['args']['ms'] ?? 0)) {
                $add($k, 'warning', 'slow_query', (string) $q['route'], ['ms' => (int) $q['ms_max'], 'caller' => (string) $q['caller']], (float) $q['ms_max']);
            }
        }
        foreach ((array) ($in['errors'] ?? []) as $e) {
            $add('error:' . $e['file'] . ':' . $e['line'], 'note', 'new_error', '', ['file' => (string) $e['file'], 'line' => (int) $e['line'], 'message' => (string) $e['message'], 'n' => (int) ($e['n'] ?? 1)]);
        }
        foreach ((array) ($in['cron'] ?? []) as $hook => $c) {
            $route = 'cron:' . $hook;
            if ((int) ($c['overdue_min'] ?? 0) > $s['cron_late_min']) $add('cron_overdue:' . $route, 'critical', 'cron_overdue', $route, ['minutes' => (int) $c['overdue_min']], 100000 + (int) $c['overdue_min']);
            if (!empty($c['failed'])) $add('cron_failed:' . $route, 'critical', 'cron_failed', $route, []);
        }
        $list = array_values($out);
        usort($list, static function (array $a, array $b): int {
            return [self::SEVERITIES[$a['severity']], -$a['impact'], $a['key']] <=> [self::SEVERITIES[$b['severity']], -$b['impact'], $b['key']];
        });
        return $list;
    }
}
