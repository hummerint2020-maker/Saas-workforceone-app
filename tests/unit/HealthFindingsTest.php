<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Health\Findings as F;
use WorkforceOne\Health\Alerts as A;
use WorkforceOne\Health\Settings as St;
use WorkforceOne\Health\Stats;

/** System health: "Look at this first" and the alerts. */
final class HealthFindingsTest extends TestCase
{
    private function s(array $o = []): array { return $o + St::settings(null); }

    /** A route with 100 runs, all in one bucket. */
    private function route(int $bucket, array $o = []): array
    {
        $h = Stats::empty(); $h[$bucket] = 100;
        return $o + ['n' => 100, 'failed' => 0, 'fatal' => 0, 'hist' => $h, 'ms_max' => 0, 'pq_sum' => 0, 'pq_n' => 0, 'mem_pct' => 0, 'max_repeat' => 0];
    }

    private function rules(array $in, array $s = null): array
    {
        return array_column(F::evaluate($in, $s ?? $this->s()), 'rule', 'key');
    }

    public function testSlowAtItsThreshold(): void
    {
        $this->assertSame([], $this->rules(['routes' => ['admin:ews31-x' => $this->route(8)]]), '2000 ms is not above 2000');
        $this->assertSame(['slow:admin:ews31-x' => 'slow'], $this->rules(['routes' => ['admin:ews31-x' => $this->route(9)]]), '3000 ms');
        $this->assertSame([], $this->rules(['routes' => ['post:ews_payroll_close' => $this->route(10)]]), 'a heavy operation has the larger limit');
        $this->assertSame([], $this->rules(['routes' => ['admin:ews31-x' => $this->route(9, ['n' => 19])]]), 'under min_runs');
    }

    public function testFailureAndFatal(): void
    {
        $this->assertSame([], $this->rules(['routes' => ['a' => $this->route(0, ['failed' => 1])]]), '1 in 100 is under 2%');
        $this->assertSame(['fail_rate:a' => 'fail_rate'], $this->rules(['routes' => ['a' => $this->route(0, ['failed' => 2])]]));
        $this->assertSame(['fatal:a' => 'fatal'], $this->rules(['routes' => ['a' => $this->route(0, ['fatal' => 1, 'n' => 3])]]), 'a fatal needs no min_runs');
    }

    public function testRegression(): void
    {
        $r = $this->route(0, ['recent_n' => 40, 'before_n' => 40, 'before_p50' => 600, 'recent_p50' => 1000, 'version' => '3.31.108']);
        $f = F::evaluate(['routes' => ['app:schedule' => $r]], $this->s());
        $this->assertSame('regression', $f[0]['rule']);
        $this->assertSame('3.31.108', $f[0]['args']['version']);
        $this->assertSame([], $this->rules(['routes' => ['x' => ['before_n' => 5] + $r]]), 'not enough earlier runs');
        $this->assertSame([], $this->rules(['routes' => ['x' => ['recent_p50' => 850] + $r]]), 'under +300 ms');
    }

    public function testQueriesMemoryAndOthers(): void
    {
        $this->assertSame(['repeat:a' => 'repeat'], $this->rules(['routes' => ['a' => $this->route(0, ['max_repeat' => 25])]]));
        $this->assertSame([], $this->rules(['routes' => ['a' => $this->route(0, ['max_repeat' => 24])]]));
        $this->assertSame(['many_queries:a' => 'many_queries'], $this->rules(['routes' => ['a' => $this->route(0, ['pq_sum' => 3000, 'pq_n' => 20])]]), '150 each');
        $this->assertSame([], $this->rules(['routes' => ['a' => $this->route(0, ['pq_sum' => 2900, 'pq_n' => 20])]]));
        $this->assertSame(['other_cost:other:front' => 'other_cost'], $this->rules(['routes' => ['other:front' => $this->route(0, ['pq_sum' => 500, 'pq_n' => 20])]]));
        $this->assertSame(['memory:a' => 'memory'], $this->rules(['routes' => ['a' => $this->route(0, ['mem_pct' => 86])]]), '86% of the limit the request ran under (110 MB of 128 MB)');
        $this->assertSame([], $this->rules(['routes' => ['a' => $this->route(0, ['mem_pct' => 79])]]));
        $this->assertSame(['slow_query:a:people_name' => 'slow_query'], $this->rules(['queries' => [['route' => 'a', 'caller' => 'people_name', 'ms_max' => 1000], ['route' => 'a', 'caller' => 'x', 'ms_max' => 999]]]));
    }

    public function testAnotherPluginsPageIsNotTheirs(): void
    {
        $bad = $this->route(0, ['failed' => 50, 'recent_n' => 40, 'before_n' => 40, 'before_p50' => 100, 'recent_p50' => 5000, 'mem_pct' => 95, 'hist' => array_replace(Stats::empty(), [0 => 0, 14 => 100])]);
        foreach (['other:front', 'rest:other', 'post:other', 'other:admin'] as $route) {
            $this->assertSame([], $this->rules(['routes' => [$route => $bad]]), $route . ': slow, failing, slower or heavy on memory is not the plugin\'s doing');
        }
        $this->assertSame(['fatal:other:front' => 'fatal'], $this->rules(['routes' => ['other:front' => ['fatal' => 1] + $bad]]), 'a fatal error from its own code still counts');
        $this->assertSame(['other_cost:rest:other' => 'other_cost'], $this->rules(['routes' => ['rest:other' => $this->route(0, ['pq_sum' => 600, 'pq_n' => 20])]]), 'the cost of its queries on another route');
        $this->assertSame(['slow:a' => 'slow'], $this->rules(['routes' => ['a' => $this->route(14)]]), '99 runs at 20 s are slow, and the same on its own route');
    }

    public function testCronAndErrors(): void
    {
        $in = ['cron' => ['ews_tasks_tick' => ['overdue_min' => 180], 'ews_x' => ['overdue_min' => 30], 'ews_y' => ['failed' => true]],
            'errors' => [['file' => 'includes/trait-leave.php', 'line' => 88, 'message' => 'Undefined array key', 'n' => 12]]];
        $this->assertSame(['cron_overdue:cron:ews_tasks_tick' => 'cron_overdue', 'cron_failed:cron:ews_y' => 'cron_failed', 'error:includes/trait-leave.php:88' => 'new_error'], $this->rules($in));
    }

    public function testRankingSeverityThenImpact(): void
    {
        $in = ['routes' => [
            'a' => $this->route(9),                                   // slow: 100 × 1000
            'b' => $this->route(10),                                  // slow: 100 × 3000
            'c' => $this->route(0, ['fatal' => 1]),                   // critical
        ], 'errors' => [['file' => 'f.php', 'line' => 1, 'message' => 'x']]];
        $this->assertSame(['fatal:c', 'slow:b', 'slow:a', 'error:f.php:1'], array_column(F::evaluate($in, $this->s()), 'key'));
    }

    public function testAlertsOpenRepeatAndClose(): void
    {
        $f = [['key' => 'slow:a', 'severity' => 'warning', 'rule' => 'slow', 'route' => 'a', 'args' => []], ['key' => 'n:b', 'severity' => 'note', 'rule' => 'new_error', 'route' => '', 'args' => []]];
        $t = 1000000;
        $u = A::update([], $f, $t);
        $this->assertSame(['slow:a', 'n:b'], $u['opened']);
        $this->assertSame(['slow:a'], A::due($u['open'], $t, 0), 'a note is never emailed');
        $o = A::markEmailed($u['open'], ['slow:a'], $t);
        $this->assertSame([], A::due($o, $t + 3600, 0), 'not again within 24 h');
        $this->assertSame(['slow:a'], A::due(A::update($o, $f, $t + 90000)['open'], $t + 90000, 0), 'again after 24 h while still open');
        $this->assertSame([], A::due($u['open'], $t, 5), 'the daily cap');
        $again = A::update($u['open'], [], $t + 3600);
        $this->assertArrayHasKey('slow:a', $again['open'], 'stays open for 24 h without a match');
        $this->assertSame([], A::update($u['open'], [], $t + 90000)['open'], 'closes after 24 h');
        $this->assertSame([], A::update($o, $f, $t + 10)['opened'], 'an open alert is not new');
    }

    public function testHidingAndCounts(): void
    {
        $t = 5000000;
        $open = A::update([], [['key' => 'k1', 'severity' => 'critical', 'rule' => 'r', 'route' => '', 'args' => []], ['key' => 'k2', 'severity' => 'warning', 'rule' => 'r', 'route' => '', 'args' => []]], $t)['open'];
        $hidden = A::hide([], ['k1'], $t);
        $v = A::visible($open, $hidden, $t + 10);
        $this->assertSame(['k2'], array_column($v, 'key'));
        $this->assertSame(['k1', 'k2'], array_column(A::visible($open, $hidden, $t + 8 * 86400), 'key'), 'the hide lasts a week');
        $this->assertSame(['critical' => 1, 'warning' => 1, 'note' => 0], A::counts(A::visible($open, [], $t)));
        $this->assertArrayNotHasKey('old', A::hide(['old' => $t - 1], [], $t), 'ended hides are dropped');
    }
    /** The slow finding says where the time of the slow loads went, only with enough of them measured (3.31.150). */
    public function testSlowCarriesTheSplit(): void
    {
        $f = F::evaluate(['routes' => ['admin:ews31-x' => $this->route(9)]], $this->s())[0];
        $this->assertSame('slow:admin:ews31-x', $f['key']);
        $this->assertSame('', $f['args']['cause'], 'no measured slow loads');
        $f2 = F::evaluate(['routes' => ['admin:ews31-x' => $this->route(9, ['slow_n' => 4, 'slow_ms_sum' => 12000, 'slow_db_us_sum' => 160000])]], $this->s())[0];
        $this->assertSame('', $f2['args']['cause'], '4 is under the minimum of 5');
        $f3 = F::evaluate(['routes' => ['admin:ews31-x' => $this->route(9, ['slow_n' => 5, 'slow_ms_sum' => 15000, 'slow_db_us_sum' => 200000])]], $this->s())[0];
        $this->assertSame(['outside', 40, 2960, 5], [$f3['args']['cause'], $f3['args']['db_ms'], $f3['args']['out_ms'], $f3['args']['split_n']]);
        $this->assertSame([$f['key'], $f['severity'], $f['impact']], [$f3['key'], $f3['severity'], $f3['impact']], 'key, severity and ranking unchanged');
    }

    /** 3.31.215: one caller's reads and writes arrive apart; its slowest is the figure, in either order. */
    public function testTheSlowestQueryOfACaller(): void
    {
        $q = [['route' => 'a', 'caller' => 'f', 'ms_max' => 9000], ['route' => 'a', 'caller' => 'f', 'ms_max' => 1100]];
        foreach ([$q, array_reverse($q)] as $x) {
            $f = \WorkforceOne\Health\Findings::evaluate(['queries' => $x], \WorkforceOne\Health\Settings::settings([]));
            $this->assertSame([1, 9000], [count($f), $f[0]['args']['ms']]);
        }
    }

    /** 3.31.215: failures are counted over every load, times only over those that can be compared. */
    public function testFailuresAndTimesHaveTheirOwnLoads(): void
    {
        $run = function (array $o): array { return $this->rules(['routes' => ['post:ews_announce_file' => $this->route(0, $o)]]); };
        $this->assertSame(['fail_rate:post:ews_announce_file' => 'fail_rate'], $run(['n' => 100, 'timed_n' => 60, 'failed' => 5]), '5 in 100, the failures all in loads without a comparable time');
        $this->assertSame([], $run(['n' => 1000, 'timed_n' => 60, 'failed' => 5]), 'over all of them it is under the limit');
        $slow = $this->route(14);
        $this->assertSame([], $this->rules(['routes' => ['post:ews_announce_file' => ['n' => 100, 'timed_n' => 5] + $slow]]), 'too few times to judge');
        $this->assertSame(['slow:post:ews_announce_file' => 'slow'], $this->rules(['routes' => ['post:ews_announce_file' => ['timed_n' => 100] + $slow]]));
        $f = F::evaluate(['routes' => ['post:ews_announce_file' => ['n' => 1000, 'timed_n' => 30] + $slow]], $this->s());
        $this->assertSame(30, $f[0]['args']['n'], 'it is a finding about the 30 loads with a time');
        $this->assertSame(30.0 * ($f[0]['args']['p95'] - $f[0]['args']['limit']), $f[0]['impact'], 'and it is ranked by them');
    }
}
