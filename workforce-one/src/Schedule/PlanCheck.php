<?php
namespace WorkforceOne\Schedule;

if (!defined('ABSPATH')) exit;

/**
 * The schedule planner's one checker (docs/tasks/schedule-planner.md §2.6): the draft's numbers and what it could not meet,
 * for the planner's draft, the administrator's own changes to it and Gemini's. Warnings are data; the template words them.
 *
 * Warning shapes:
 *  {kind:'day'|'dept_day'|'mgr_day'|'dept_mgr_day', constraint, dept, date, office, min, leave, capped, home_set}
 *  {kind:'person_over', eid, days, target, for?:{date, constraint}}
 *  {kind:'person_under', eid, days, target, free}
 *
 * Pure: no WordPress calls.
 */
final class PlanCheck
{
    /**
     * @param array<string,mixed> $in WeekPlanner input
     * @param array<int,array<string,string>> $cells the draft: eid => date => status
     * @param list<array{eid:int,date:string,constraint:string}> $overs
     * @return array{stats:array<string,int|null>,warnings:list<array<string,mixed>>}
     */
    public static function run(array $in, array $cells, array $overs = []): array
    {
        $in = WeekPlanner::normalise($in);
        $targets = WeekPlanner::targets($in);
        $plan = self::merged($in, $cells);
        $counts = self::officeDays($in, $plan);

        $stats = ['proposed' => 0, 'office' => 0, 'home' => 0, 'other' => 0, 'prefs_met' => null, 'prefs_total' => 0];
        $met = 0;
        foreach ($cells as $eid => $days) {
            if (!isset($in['people'][$eid])) continue;
            foreach ($days as $d => $st) {
                $stats['proposed']++;
                $k = WeekPlanner::kind($in, (string) $st);
                if ($k === 'office') $stats['office']++; elseif ($k === 'home') $stats['home']++; else $stats['other']++;
                $pref = $in['prefs'][$eid][(int) gmdate('w', strtotime($d . ' 12:00:00'))] ?? '';
                if ($pref === 'o' || $pref === 'h') {
                    $stats['prefs_total']++;
                    if (($pref === 'o' && $k === 'office') || ($pref === 'h' && $k === 'home')) $met++;
                }
            }
        }
        if ($stats['prefs_total'] > 0) $stats['prefs_met'] = (int) round(100 * $met / $stats['prefs_total']);

        $warnings = [];
        foreach ($in['open'] as $d) {
            foreach ($in['constraints'] as $c) {
                $w = self::short($in, $plan, $counts, $targets, $c, $d);
                if ($w) $warnings[] = $w;
            }
        }
        $for = [];
        foreach ($overs as $o) if (!isset($for[(int) $o['eid']])) $for[(int) $o['eid']] = ['date' => (string) $o['date'], 'constraint' => (string) $o['constraint']];
        foreach ($in['people'] as $eid => $p) {
            if (empty($cells[$eid])) continue;
            $t = $targets[$eid];
            $n = $counts[$eid] ?? 0;
            if ($n > $t) {
                $w = ['kind' => 'person_over', 'eid' => $eid, 'days' => $n, 'target' => $t];
                if (isset($for[$eid])) $w['for'] = $for[$eid];
                $warnings[] = $w;
            } elseif ($n < $t) {
                $free = 0;
                foreach ($in['open'] as $d) if (!isset($in['fixed'][$eid][$d]) && empty($in['blocked'][$eid][$d])) $free++;
                $warnings[] = ['kind' => 'person_under', 'eid' => $eid, 'days' => $n, 'target' => $t, 'free' => $free];
            }
        }
        return ['stats' => $stats, 'warnings' => $warnings];
    }

    /**
     * What one change did (Gemini's changes, §5.4): the rules on its date that it left short or shorter, and the person's office days
     * when they moved away from their number.
     * @param array<string,mixed> $in
     * @param array<int,array<string,string>> $before @param array<int,array<string,string>> $after
     * @return list<array<string,mixed>>
     */
    public static function delta(array $in, array $before, array $after, int $eid, string $date): array
    {
        $in = WeekPlanner::normalise($in);
        $targets = WeekPlanner::targets($in);
        $pb = self::merged($in, $before);
        $pa = self::merged($in, $after);
        $cb = self::officeDays($in, $pb);
        $ca = self::officeDays($in, $pa);
        $out = [];
        foreach ($in['constraints'] as $c) {
            if (!in_array($eid, array_map('intval', $c['members']), true)) continue;
            $min = (int) ($c['min'][$date] ?? 0);
            if ($min <= 0) continue;
            $nb = self::countOn($in, $pb, $c, $date);
            $na = self::countOn($in, $pa, $c, $date);
            if ($na < $min && $na < $nb) $out[] = ['kind' => self::dayKind($c), 'constraint' => (string) $c['id'], 'dept' => (int) $c['dept'], 'date' => $date, 'office' => $na, 'min' => $min];
        }
        $t = $targets[$eid] ?? 0;
        $b = $cb[$eid] ?? 0;
        $a = $ca[$eid] ?? 0;
        if (abs($a - $t) > abs($b - $t)) $out[] = ['kind' => $a > $t ? 'person_over' : 'person_under', 'eid' => $eid, 'days' => $a, 'target' => $t];
        return $out;
    }

    /** Saved rows with the draft on top: eid => date => status. @param array<string,mixed> $in @param array<int,array<string,string>> $cells @return array<int,array<string,string>> */
    private static function merged(array $in, array $cells): array
    {
        $plan = $in['fixed'];
        foreach ($cells as $eid => $days) foreach ($days as $d => $st) $plan[(int) $eid][(string) $d] = (string) $st;
        return $plan;
    }

    /** Office days in the week per person. @param array<string,mixed> $in @param array<int,array<string,string>> $plan @return array<int,int> */
    private static function officeDays(array $in, array $plan): array
    {
        $out = [];
        foreach ($in['people'] as $eid => $p) {
            $out[$eid] = 0;
            foreach ($in['week'] as $d) if (isset($plan[$eid][$d]) && WeekPlanner::kind($in, $plan[$eid][$d]) === 'office') $out[$eid]++;
        }
        return $out;
    }

    /** @param array<string,mixed> $in @param array<int,array<string,string>> $plan @param array<string,mixed> $c */
    private static function countOn(array $in, array $plan, array $c, string $d): int
    {
        $n = 0;
        foreach ($c['members'] as $eid) {
            $eid = (int) $eid;
            if (isset($in['people'][$eid], $plan[$eid][$d]) && WeekPlanner::kind($in, $plan[$eid][$d]) === 'office') $n++;
        }
        return $n;
    }

    /**
     * @param array<string,mixed> $in @param array<int,array<string,string>> $plan @param array<int,int> $counts @param array<int,int> $targets
     * @param array<string,mixed> $c
     * @return array<string,mixed>|null
     */
    private static function short(array $in, array $plan, array $counts, array $targets, array $c, string $d): ?array
    {
        $min = (int) ($c['min'][$d] ?? 0);
        if ($min <= 0) return null;
        $office = 0; $leave = 0; $capped = 0; $homeSet = 0;
        foreach ($c['members'] as $eid) {
            $eid = (int) $eid;
            if (!isset($in['people'][$eid])) continue;
            $st = $plan[$eid][$d] ?? null;
            $k = $st === null ? null : WeekPlanner::kind($in, $st);
            if ($k === 'office') { $office++; continue; }
            if (!empty($in['blocked'][$eid][$d]) || $k === 'away') { $leave++; continue; }
            if ($k === 'home') {
                if (isset($in['fixed'][$eid][$d])) $homeSet++;
                elseif (($counts[$eid] ?? 0) >= ($targets[$eid] ?? 0)) $capped++;
            }
        }
        if ($office >= $min) return null;
        return ['kind' => self::dayKind($c), 'constraint' => (string) $c['id'], 'dept' => (int) $c['dept'], 'date' => $d, 'office' => $office, 'min' => $min,
            'leave' => $leave, 'capped' => $capped, 'home_set' => $homeSet];
    }

    /** @param array<string,mixed> $c */
    private static function dayKind(array $c): string
    {
        switch ($c['kind']) {
            case 'mgr': return 'mgr_day';
            case 'dept_mgr': return 'dept_mgr_day';
            case 'dept': return 'dept_day';
            default: return 'day';
        }
    }
}
