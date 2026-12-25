<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Achievements\{BadgeArt, Best, Builtin, Road, Season};

/** The road to the next badge, Beat Your Best and the drawn badges (3.31.218, docs/tasks/achievements-season.md). */
final class AchievementsProgressTest extends TestCase
{
    /** @param int[] $held the thresholds held */
    private function road(int $now, int $longest, int $best, array $held = [], bool $beaten = false, array $days = [5, 10, 20, 50]): array
    {
        return Road::make($now, $longest, array_map(function ($d) use ($held) { return ['days' => $d, 'held' => in_array($d, $held, true)]; }, $days), $best, $beaten);
    }

    public function testBetweenTheNextBadgeAndLastYearsBest(): void
    {
        $r = $this->road(18, 18, 23, [5, 10]);
        $this->assertSame([2, 2, ['next', 'below'], false], [$r['next'], $r['left'], $r['lines'], $r['passed']]);
        $this->assertSame([75.0, 95.8], [$r['fill'], $r['flag']], 'the road ends one day after the best');
        $this->assertSame([[0, 20.8, true], [1, 41.7, true], [2, 83.3, false]], array_map('array_values', $r['marks']));
    }

    public function testTheLinesOfEveryCase(): void
    {
        $this->assertSame(['zero', 'next', 'below'], $this->road(0, 0, 23)['lines']);
        $this->assertSame(['again', 'next', 'below'], $this->road(2, 12, 23, [5, 10])['lines'], 'a streak that ended');
        $this->assertSame(['zero', 'next'], $this->road(0, 3, 0)['lines'], 'nothing has started again yet');
        $this->assertSame(['again', 'next'], $this->road(1, 3, 0)['lines']);
        $this->assertSame(['next'], $this->road(7, 7, 0, [5])['lines'], 'someone new: no goal');
        $this->assertSame(['next', 'level'], $this->road(23, 23, 23, [5, 10, 20])['lines']);
        $r = $this->road(24, 24, 23, [5, 10, 20]);
        $this->assertSame([['next', 'above'], true, 48.0, 46.0], [$r['lines'], $r['passed'], $r['fill'], $r['flag']], 'the road goes on to the next badge');
        $this->assertSame(['again', 'next', 'beaten'], $this->road(3, 24, 23, [5, 10, 20])['lines']);
        $this->assertSame(['next', 'beaten'], $this->road(8, 8, 23, [5], true)['lines'], 'the badge is held though a correction shortened the streak since');
        $r = $this->road(60, 60, 0, [5, 10, 20, 50]);
        $this->assertSame([['all'], null, 0, 100.0, null], [$r['lines'], $r['next'], $r['left'], $r['fill'], $r['flag']]);
    }

    public function testABadgeHeldIsNotOfferedAgain(): void
    {
        $r = $this->road(2, 12, 0, [5, 10]);
        $this->assertSame([2, 18], [$r['next'], $r['left']]);
        $this->assertSame([true, true, false], array_column($r['marks'], 'on'));
    }

    public function testMarksNeverOverlapAndTheNextOneStays(): void
    {
        $r = $this->road(2, 2, 200);
        $this->assertSame([0, 3], array_column($r['marks'], 'step'), 'the next badge at 2.5%, and the one far enough');
        foreach ([[0, 0], [4, 5], [18, 23], [30, 240], [49, 6]] as [$n, $b]) {
            $r = $this->road($n, $n, $b);
            $at = array_column($r['marks'], 'at');
            for ($i = 1; $i < count($at); $i++) $this->assertGreaterThanOrEqual(11, $at[$i] - $at[$i - 1]);
            $this->assertLessThanOrEqual(100, max(array_merge([$r['fill'], (float) $r['flag']], $at)));
            $this->assertContains($r['next'], array_column($r['marks'], 'step'));
        }
    }

    public function testBeatYourBestAlone(): void
    {
        $r = $this->road(7, 7, 23, [], false, []);
        $this->assertSame([[], null, ['below'], 29.2], [$r['marks'], $r['next'], $r['lines'], $r['fill']]);
        $this->assertSame([100.0, ['above']], [$this->road(30, 30, 23, [], false, [])['fill'], $this->road(30, 30, 23, [], false, [])['lines']]);
        $this->assertSame(0.0, $this->road(0, 0, 0, [], false, [])['fill']);
    }

    public function testTheBestIsKeptAndWorkedOutAgainAfterJanuary(): void
    {
        $s = Best::stamp(2026, 7, 23, '2027-01-04');
        $this->assertSame('2026|7|23|2027-01-04', $s);
        $this->assertSame(23, Best::kept($s, 2026, 7, '2027-01-31'));
        $this->assertNull(Best::kept($s, 2026, 7, '2027-02-01'), 'days of December may have been corrected in January');
        $this->assertSame(23, Best::kept(Best::stamp(2026, 7, 23, '2027-02-01'), 2026, 7, '2027-12-31'));
        $this->assertSame(0, Best::kept(Best::stamp(2026, 7, 0, '2027-02-01'), 2026, 7, '2027-03-01'), 'none is remembered too');
        $this->assertNull(Best::kept($s, 2027, 7, '2027-01-05'));
        $this->assertNull(Best::kept($s, 2026, 8, '2027-01-05'), 'the account now belongs to another employee');
        foreach (['', '2026|7|23', 'x', '2026|7|-3|2027-01-04'] as $bad) $this->assertNull(Best::kept($bad, 2026, 7, '2027-01-05'));
    }

    public function testTheMostAStreakCanBe(): void
    {
        $this->assertSame(1, Best::possible('2027-01-03', [0, 1, 2, 3, 4]), 'Friday, Saturday, Sunday');
        $this->assertSame(31, Best::possible('2027-01-31', [0, 1, 2, 3, 4, 5, 6]));
        $this->assertSame(0, Best::possible('2027-01-31', []));
    }

    public function testTheBadgesOfASeason(): void
    {
        $a = function ($id, $p) { return (object) ['achievement_id' => $id, 'period' => $p]; };
        $rows = [$a(1, '2026'), $a(2, '2027'), $a(3, '2027-01')];
        $this->assertSame([2 => true, 3 => true], Season::held($rows, '2027-03-01', 2027));
        $this->assertSame([1 => true], Season::held($rows, '2026-12-01', 2027));
        $this->assertSame([1 => true, 2 => true, 3 => true], Season::held($rows, '2027-03-01', 0));
    }

    public function testEveryBuiltInBadgeHasAPictureAndOnlyThose(): void
    {
        $this->assertSame(array_keys(Builtin::ICONS), array_keys(Builtin::STORED));
        $this->assertEqualsCanonicalizing(array_keys(Builtin::ICONS), BadgeArt::slugs());
        foreach (Builtin::ICONS as $slug => $icon) {
            $svg = BadgeArt::of($slug, $icon);
            $this->assertStringContainsString('aria-hidden="true"', $svg);
            $this->assertStringNotContainsString(' id="', $svg);
            $this->assertNotFalse(simplexml_load_string($svg), $slug);
            $this->assertLessThan(2500, strlen($svg), $slug);
            $this->assertSame('', BadgeArt::of($slug, '🚀'), 'an emoji the administrator changed');
        }
        $this->assertSame('', BadgeArt::of('manual-1', '🏅'));
        $this->assertSame('', BadgeArt::of('', ''));
    }

    public function testTheIconsAreThoseTheSiteIsSeededWith(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/workforce-one/includes/trait-achievements.php');
        preg_match_all("/\\['([a-z]+-\\d+)','[^']+','[^']+','[a-z]+','[a-z_]+',\\d+,'([^']+)'/u", $src, $m);
        $this->assertSame(array_diff_key(Builtin::ICONS, ['new-best' => 1, 'month-full' => 1]), array_combine($m[1], $m[2]));
    }
}
