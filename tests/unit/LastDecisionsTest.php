<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Approvals\LastDecisions as L;

/** My approvals, overdue first: "Your last decisions" (3.31.203, docs/tasks/approvals-overdue-first.md). */
final class LastDecisionsTest extends TestCase
{
    private static function row(string $at, array $x = []): array
    {
        return $x + ['type' => 'leave', 'id' => 1, 'decision' => 'approved', 'at' => $at, 'request' => 0];
    }

    private static function many(int $n, string $day = '2026-12-10'): array
    {
        $out = [];
        for ($i = 1; $i <= $n; $i++) $out[] = self::row($day . sprintf(' %02d:%02d:00', intdiv($i, 60), $i % 60), ['id' => $i]);
        return L::merge($out);
    }

    public function testNewestFirstAndOneRowForEachRequest(): void
    {
        $r = L::merge([self::row('2026-12-01 10:00:00', ['id' => 5]), self::row('2026-12-03 10:00:00', ['decision' => 'rejected']), self::row('2026-12-02 10:00:00')]);
        $this->assertSame([[1, 'rejected'], [5, 'approved']], array_map(static function ($x) { return [$x['id'], $x['decision']]; }, $r));
    }

    public function testTheSameNumberOfAnotherTypeIsAnotherRequest(): void
    {
        $this->assertCount(2, L::merge([self::row('2026-12-01'), self::row('2026-12-02', ['type' => 'overtime_request'])]));
    }

    public function testRoundsOfACancellationAreKept(): void
    {
        $c = ['type' => 'leave_cancellation'];
        $this->assertCount(3, L::merge([self::row('2026-12-01', $c + ['request' => 7]), self::row('2026-12-02', $c + ['request' => 9]), self::row('2026-12-03', $c)]));
        $this->assertCount(1, L::merge([self::row('2026-12-01', $c + ['request' => 7]), self::row('2026-12-02', $c + ['request' => 7])]));   // two levels of one round
    }

    public function testAnAnswerToAColleagueIsNotTheApproval(): void
    {
        $s = ['type' => 'schedule_swap'];
        $this->assertCount(2, L::merge([self::row('2026-12-01', $s + ['decision' => 'accepted']), self::row('2026-12-02', $s)]));
    }

    public function testTheFirstFiveWhateverTheirDate(): void
    {
        $p = L::page(self::many(5, '2025-01-01'), false, 1, '2026-11-01');
        $this->assertCount(5, $p['rows']);
        $this->assertFalse($p['older']);
        $this->assertTrue(L::page(self::many(6), false, 1, '2026-11-01')['older']);
        $this->assertFalse(L::page(self::many(9, '2025-01-01'), false, 1, '2026-11-01')['older']);   // more, but older than Show older goes
    }

    public function testPages(): void
    {
        $all = self::many(45);
        $got = [];
        foreach ([1 => true, 2 => true, 3 => false] as $n => $more) {
            $p = L::page($all, true, $n, '2026-11-01');
            $this->assertSame($more, $p['more']);
            $got = array_merge($got, array_column($p['rows'], 'id'));
        }
        $this->assertCount(45, array_unique($got));
        $this->assertSame([], L::page($all, true, 4, '2026-11-01')['rows']);
        $this->assertCount(20, L::page($all, true, 0, '2026-11-01')['rows']);
    }

    public function testWhatBecameOfIt(): void
    {
        $this->assertSame('rejected', L::after('approved', 'Rejected'));
        $this->assertSame('withdrawn', L::after('accepted', 'withdrawn'));
        $this->assertSame('cancelled', L::after('approved', 'Cancelled'));
        foreach (['Approved', 'Pending', 'Paid', ''] as $s) $this->assertSame('', L::after('approved', $s));
        $this->assertSame('withdrawn', L::after('approved', 'Cancelled', 'CANCELLED'));   // while the next level had it
        $this->assertSame('cancelled', L::after('approved', 'Cancelled', 'APPROVED'));    // approved, then cancelled
        $this->assertSame('cancelled', L::after('approved', 'rejected', 'CANCELLED'));    // closed by the system
        $this->assertSame('rejected', L::after('approved', '', 'REJECTED'));
        $this->assertSame('', L::after('approved', '', 'WAITING_FOR_LEVEL_2'));
        $this->assertSame('', L::after('rejected', 'Rejected'));
        $this->assertSame('', L::after('declined', 'Rejected'));
    }

    public function testWhoHasItNow(): void
    {
        $s = static function ($state, $who) { return ['state' => $state, 'who' => $who, 'label' => 'HR']; };
        $this->assertSame('Nour', L::now(['steps' => [$s('done', 'Mona'), $s('now', 'Nour')]]));
        $this->assertSame('HR', L::now(['steps' => [$s('now', '')]]));
        $this->assertSame('', L::now(['steps' => [$s('done', 'Mona')]]));
        $this->assertSame('', L::now(null));
    }
}
