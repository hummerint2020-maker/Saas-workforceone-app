<?php
namespace WorkforceOne\Achievements;

if (!defined('ABSPATH')) exit;

/**
 * How far to the next badge (3.31.218, docs/mockups/achievements-progress): the running streak on a road, the attendance badges along it and,
 * with Beat Your Best, a flag at the longest streak of the year before. Places are per cent of the road; words are the template's. Pure.
 */
final class Road
{
    /** Two badges nearer than this overlap on a phone: the earlier one is left out. */
    private const GAP = 11.0;

    /**
     * @param int $now the running streak
     * @param int $longest this year's longest streak
     * @param array<int,array{days:int,held:bool}> $steps the badges, the shortest streak first; held = earned this season
     * @param int $best the year before's longest streak, 0 = no goal
     * @param bool $beaten the New best badge is held
     * @return array{fill:float,marks:array<int,array{step:int,at:float,on:bool}>,flag:?float,next:?int,left:int,passed:bool,lines:string[]}
     *         next = the step of the next badge; lines = zero | again | next | all | below | level | above | beaten
     */
    public static function make(int $now, int $longest, array $steps, int $best, bool $beaten = false): array
    {
        $longest = max($longest, $now);
        $next = null;
        foreach ($steps as $i => $s) {
            if ($s['held'] || $s['days'] <= $now) continue;
            $next = $i;
            break;
        }
        $beaten = $best > 0 && ($beaten || $longest > $best);
        $ends = [];
        if ($next !== null) $ends[] = $steps[$next]['days'];
        if ($best > 0 && !$beaten) $ends[] = $best + 1;
        if (!$ends) $ends = array_merge([$now, $best, 1], array_column($steps, 'days'));
        $end = max($ends);
        $at = function (int $days) use ($end): float { return round(min(100, $days / $end * 100), 1); };

        $kept = $next === null ? [] : [$next => $at($steps[$next]['days'])];
        foreach (array_reverse($steps, true) as $i => $s) {
            if ($s['days'] > $end || isset($kept[$i])) continue;
            foreach ($kept as $x) if (abs($x - $at($s['days'])) < self::GAP) continue 2;
            $kept[$i] = $at($s['days']);
        }
        ksort($kept);
        $marks = [];
        foreach ($kept as $i => $x) $marks[] = ['step' => $i, 'at' => $x, 'on' => $steps[$i]['held'] || $steps[$i]['days'] <= $now];

        $lines = [];
        if ($now < Best::MIN && $longest > $now) $lines[] = 'again';
        elseif ($now === 0) $lines[] = 'zero';
        if ($next !== null) $lines[] = 'next';
        elseif ($steps) $lines[] = 'all';
        if ($best > 0) $lines[] = $now > $best ? 'above' : ($beaten ? 'beaten' : ($now === $best ? 'level' : 'below'));
        return ['fill' => $at($now), 'marks' => $marks, 'flag' => $best > 0 && $best <= $end ? $at($best) : null, 'next' => $next,
            'left' => $next === null ? 0 : $steps[$next]['days'] - $now, 'passed' => $best > 0 && $now > $best, 'lines' => $lines];
    }
}
