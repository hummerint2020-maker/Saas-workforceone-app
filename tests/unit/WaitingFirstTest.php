<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Requests\WaitingFirst as W;

/** My requests, waiting first (3.31.202, docs/tasks/requests-waiting-first.md). */
final class WaitingFirstTest extends TestCase
{
    private const T = '2026-12-22';

    private static function step(string $state, string $who = '', string $at = '', string $label = 'Direct manager'): array
    {
        return ['state' => $state, 'who' => $who, 'label' => $label, 'at' => $at];
    }

    private static function item(array $x = [], ?array $steps = null, bool $overdue = false): array
    {
        return $x + ['key' => 'leave-1', 'state' => 'waiting', 'when' => '2026-12-20 10:00:00', 'since' => '2026-12-20 10:00:00', 'path' => $steps === null ? null : ['overdue' => $overdue, 'steps' => $steps]];
    }

    public function testCutoffIsTheFirstOfTheMonthBefore(): void
    {
        foreach (['2026-12-22' => '2026-11-01', '2027-01-01' => '2026-12-01', '2026-03-31' => '2026-02-01', '2024-03-30' => '2024-02-01'] as $today => $from) $this->assertSame($from, W::cutoff($today));
    }

    public function testWaitDaysAreCalendarDays(): void
    {
        $this->assertSame(0, W::waitDays('2026-12-22 00:00:01', self::T));
        $this->assertSame(1, W::waitDays('2026-12-21 23:59:59', self::T));
        $this->assertSame(31, W::waitDays('2026-11-21', self::T));
        $this->assertSame(0, W::waitDays('2026-12-23 08:00:00', self::T));   // a clock ahead is not a minus
        foreach (['', '0000-00-00 00:00:00', 'not a date'] as $bad) $this->assertNull(W::waitDays($bad, self::T));
    }

    public function testProgressNamesWhoDecidesNow(): void
    {
        $g = W::progress(self::item([], [self::step('done', 'Mona', '2026-12-21 14:05:00'), self::step('skipped', 'Omar'), self::step('now', 'Nour', '2026-12-21 14:05:00', 'HR'), self::step('next', 'Sami')], true));
        $this->assertSame(['segments' => ['done', 'now', 'next'], 'n' => 2, 'm' => 3, 'who' => 'Nour', 'since' => '2026-12-21 14:05:00', 'late' => true], $g);
        // Nobody's name: the level's own. No time on the level: when it was asked.
        $g = W::progress(self::item([], [self::step('now', '', '', 'Karim Adel')]));
        $this->assertSame(['Karim Adel', '2026-12-20 10:00:00', 1, 1, false], [$g['who'], $g['since'], $g['n'], $g['m'], $g['late']]);
    }

    public function testProgressWithoutLevels(): void
    {
        $g = W::progress(self::item());
        $this->assertSame(['segments' => ['now'], 'n' => 0, 'm' => 0, 'who' => '', 'since' => '2026-12-20 10:00:00', 'late' => false], $g);
        $this->assertTrue(W::progress(self::item(['late' => true]))['late']);
        $this->assertSame('', W::progress(self::item(['since' => '']))['since']);   // a cancellation: the leave's date is not its own
        $this->assertSame(0, W::progress(self::item([], [self::step('done', 'Mona')]))['n']);   // decided, and still waiting: nobody is named
    }

    public function testCorrectionWithHr(): void
    {
        $g = W::progress(self::item(['hr_step' => 'HR'], [self::step('done', 'Mona', '2026-12-18 10:00:00')]));
        $this->assertSame([['done', 'now'], 2, 2, 'HR', '2026-12-18 10:00:00'], [$g['segments'], $g['n'], $g['m'], $g['who'], $g['since']]);
        $g = W::progress(self::item(['hr_step' => 'HR']));
        $this->assertSame(['HR', 0], [$g['who'], $g['m']]);
        $g = W::progress(self::item(['hr_step' => 'HR'], [self::step('now', 'Mona', '2026-12-21 10:00:00')]));   // a level still decides: not HR yet
        $this->assertSame(['Mona', 1], [$g['who'], $g['m']]);
    }

    public function testReadyForFourteenDays(): void
    {
        foreach (['2026-12-22 09:00:00' => true, '2026-12-09 23:00:00' => true, '2026-12-08 23:59:00' => false, '' => false, '0000-00-00 00:00:00' => false] as $at => $yes)
            $this->assertSame($yes, W::isReady(self::item(['state' => 'approved', 'ready_at' => $at]), self::T), (string) $at);
        $this->assertFalse(W::isReady(self::item(['state' => 'cancelled', 'ready_at' => '2026-12-22 09:00:00']), self::T));
    }

    public function testGroups(): void
    {
        $i = [
            self::item(['key' => 'new-waiting']), self::item(['key' => 'ready', 'state' => 'approved', 'ready_at' => '2026-12-20 09:00:00']),
            self::item(['key' => 'recent', 'state' => 'approved', 'when' => '2026-11-01 00:00:00']),
            self::item(['key' => 'decided-now', 'state' => 'rejected', 'when' => '2026-06-01 08:00:00'], [self::step('rejected', 'Mona', '2026-12-22 08:00:00')]),
            self::item(['key' => 'closed-now', 'state' => 'approved', 'when' => '2026-06-01 07:00:00', 'done_at' => '2026-11-30 08:00:00']),
            self::item(['key' => 'old', 'state' => 'approved', 'when' => '2026-10-31 23:59:59']), self::item(['key' => 'old-waiting', 'when' => '2025-01-01 08:00:00']),
            self::item(['key' => 'to-come', 'state' => 'approved', 'when' => '2026-01-01 08:00:00', 'keep' => '1']),
        ];
        $keys = static function (array $l): array { return array_column($l, 'key'); };
        $g = W::group($i, self::T);
        $this->assertSame(['new-waiting', 'old-waiting'], $keys($g['waiting']));
        $this->assertSame(['ready'], $keys($g['ready']));
        $this->assertSame(['recent', 'decided-now', 'closed-now', 'to-come'], $keys($g['history']));
        $this->assertTrue($g['older']);
        $all = W::group($i, self::T, true);
        $this->assertSame(['recent', 'decided-now', 'closed-now', 'old', 'to-come'], $keys($all['history']));
        $this->assertFalse($all['older']);
        $this->assertSame(['2026-11' => ['recent'], '2026-06' => ['decided-now', 'closed-now'], '2026-10' => ['old'], '2026-01' => ['to-come']], array_map($keys, W::months($all['history'])));
        $this->assertSame(['waiting' => [], 'ready' => [], 'history' => [], 'older' => false], W::group([], self::T));
    }
}
