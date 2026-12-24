<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Ai\ModelLadder as L;

/** One question to Gemini inside one time budget (3.31.215), with a clock that only the answers move: nothing starts too late, nothing is waited for past the end. */
final class AiModelLadderTest extends TestCase
{
    /** @var float */
    private $now = 1000.0;
    /** @var list<string> */
    private $log = [];

    /** @param array<string,list<array{0:int|string,1:float}>> $answers model => what it does each time: [status or 'silent', seconds] @param string|array{0:string,1:float} $list the other model, and how long the list takes */
    private function ladder(array $answers, $list = 'b'): L
    {
        [$other, $took] = is_array($list) ? $list : [$list, 0.5];
        return new L(function (string $m, int $wait) use (&$answers): array {
            [$st, $s] = $answers[$m] ? array_shift($answers[$m]) : ['silent', 0];
            $this->log[] = $m . ' ' . $wait;
            if ($st === 'silent' || $s > $wait) { $this->now += $wait; return [0, '', '', 'timed out']; }
            $this->now += $s;
            return [(int) $st, $st === 200 ? 'words' : '{"error":{}}', '', ''];
        }, function (array $not, bool $keep, int $wait) use ($other, $took): string {
            $this->log[] = 'list' . ($keep ? ' keep' : '') . ' ' . $wait;
            $this->now += min($took, $wait);
            return $took > $wait || in_array($other, $not, true) ? '' : $other;
        }, function (): float { return $this->now; }, function (int $s): void { $this->log[] = 'pause'; $this->now += $s; });
    }

    /** @return array{0:mixed,1:list<string>,2:float} status, what was asked, seconds */
    private function go(L $l, float $timeout = 25, float $budget = 60, string $model = 'a'): array
    {
        $t = $this->now;
        $this->log = [];
        $r = $l->run($model, $timeout, $t + $budget);
        $this->assertLessThanOrEqual($budget, $this->now - $t, 'never past the deadline: ' . implode(', ', $this->log));
        return [$r, $this->log, $this->now - $t];
    }

    public function testASilentModelThenAnother(): void
    {
        [$r, $log, $s] = $this->go($this->ladder(['a' => [], 'b' => [[200, 4]]]));
        $this->assertSame([200, 'b', true, ['a 25', 'list 15', 'b 25'], 29.5], [$r['status'], $r['model'], $r['other'], $log, $s]);
        $this->assertSame(['a timeout', 'b 200'], $r['tries']);
    }

    public function testBothSilentStops(): void
    {
        [$r, $log, $s] = $this->go($this->ladder(['a' => [], 'b' => []]));
        $this->assertSame(['reach', ['a 25', 'list 15', 'b 25'], 50.5, false], [$r['fail']['error'], $log, $s, $r['other']], 'no third try');
    }

    public function testTheListOfModelsLeavesNoTime(): void
    {
        // The list takes as long as it may: the other model gets what is left, never more.
        [$r, $log] = $this->go($this->ladder(['a' => [], 'b' => [[200, 4]]], ['b', 11.0]), 25, 42);
        $this->assertSame([200, ['a 25', 'list 12', 'b 6']], [$r['status'], $log]);
        // It took all of it: nothing more is asked.
        [$r, $log] = $this->go($this->ladder(['a' => []], ['b', 99.0]), 25, 42);
        $this->assertSame(['reach', ['a 25', 'list 12']], [$r['fail']['error'], $log]);
        // Too little is left even to look for one.
        [$r, $log, $s] = $this->go($this->ladder(['a' => []]), 25, 33);
        $this->assertSame(['reach', ['a 25'], 25.0], [$r['fail']['error'], $log, $s]);
        // 15 s or less left: no other try. The question asked again: one request, whatever it answers and however much time is left.
        foreach ([503, 429, 404, 'silent'] as $st) {
            [$r, $log] = $this->go($this->ladder(['a' => [[$st, 1], [200, 1]], 'b' => [[200, 1]]]), 25, 15);
            $this->assertSame([false, ['a 15']], [$r['fail'] === null, $log], (string) $st);
            $this->log = [];
            $r = $this->ladder(['a' => [[$st, 1], [200, 1]], 'b' => [[200, 1]]])->run('a', 25, $this->now + 60, true);
            $this->assertSame([false, ['a 25']], [$r['fail'] === null, $this->log], $st . ', once');
        }
    }

    public function testNoTimeAtAll(): void
    {
        [$r, $log, $s] = $this->go($this->ladder(['a' => [[200, 1]]]), 25, 4.9);
        $this->assertSame([0, 'reach', 'no time left', [], [], 0.0], [$r['status'], $r['fail']['error'], $r['err'], $r['tries'], $log, $s]);
        $this->assertSame([0, 5, 25, 7, 0], [L::room(25, 4.99), L::room(25, 5), L::room(25, 60), L::room(25, 7.9), L::room(25, -3)]);
    }

    public function testRefusals(): void
    {
        [$r, $log] = $this->go($this->ladder(['a' => [[429, 1]], 'b' => [[200, 3]]]));
        $this->assertSame([200, ['a 25', 'list keep 15', 'b 25'], false], [$r['status'], $log, $r['other']], '429: another, kept in the settings');
        [$r, $log] = $this->go($this->ladder(['a' => [[503, 1], [200, 3]]]));
        $this->assertSame([200, ['a 25', 'pause', 'a 25'], false], [$r['status'], $log, $r['other']], 'busy: once more after a pause');
        [$r, $log] = $this->go($this->ladder(['a' => [[503, 1], [503, 1]], 'b' => [[200, 3]]]));
        $this->assertSame([200, ['a 25', 'pause', 'a 25', 'list 15', 'b 25'], true], [$r['status'], $log, $r['other']]);
        [$r, $log] = $this->go($this->ladder(['a' => [[404, 1]], 'b' => [[200, 3]]]));
        $this->assertSame([200, ['a 25', 'list keep 15', 'b 25']], [$r['status'], $log]);
        [$r, $log] = $this->go($this->ladder(['a' => [[403, 1]]]));
        $this->assertSame(['key', ['a 25']], [$r['fail']['error'], $log], 'a refused key: nothing else is tried');
        [$r, $log] = $this->go($this->ladder(['a' => [[400, 1]]]));
        $this->assertSame(['unreadable', ['a 25']], [$r['fail']['error'], $log]);
    }

    public function testNoOtherModel(): void
    {
        [$r, $log] = $this->go($this->ladder(['a' => [['silent', 0], [200, 4]]], ''));
        $this->assertSame([200, 'a', false, ['a 25', 'list 15', 'a 25']], [$r['status'], $r['model'], $r['other'], $log], 'silent and alone: the same one once more');
        [$r, $log] = $this->go($this->ladder(['a' => [[503, 1], [503, 1]]], ''));
        $this->assertSame(['busy', ['a 25', 'pause', 'a 25', 'list 15']], [$r['fail']['error'], $log]);
        [$r, $log] = $this->go($this->ladder(['a' => [[429, 1]]], ''));
        $this->assertSame(['quota', ['a 25', 'list keep 15']], [$r['fail']['error'], $log]);
    }

    /** The two calls of one question share the budget: what the first one used is not there for the second. */
    public function testAWholeQuestion(): void
    {
        $l = $this->ladder(['a' => [], 'b' => [[200, 4], [200, 6]]]);
        $from = $this->now;
        $end = $from + 60;
        $one = $l->run('a', 25, $end);
        $this->assertTrue($one['other'], 'the plugin asks b first for the words');
        $two = $l->run($one['model'], 25, $end);
        $this->assertSame([200, ['b 200'], 35.5], [$two['status'], $two['tries'], $this->now - $from]);
        // Everything silent: over by the deadline, whatever is tried.
        $this->now = 1000.0;
        $l = $this->ladder(['a' => [], 'b' => []]);
        $l->run('a', 25, 1060.0);
        $l->run('a', 25, 1060.0);
        $this->assertLessThanOrEqual(1060.0, $this->now);
    }

    /** The weekly summary: 60 s for one call. */
    public function testTheWeeklySummary(): void
    {
        [$r, $log, $s] = $this->go($this->ladder(['a' => [[200, 48]]]), 60, 300);
        $this->assertSame([200, ['a 60'], 48.0], [$r['status'], $log, $s]);
        [$r, $log] = $this->go($this->ladder(['a' => [], 'b' => [[200, 20]]]), 60, 60);
        $this->assertSame(['reach', ['a 60']], [$r['fail']['error'], $log], 'the last summary starts with 60 s left');
    }
}
