<?php
namespace WorkforceOne\Schedule;

if (!defined('ABSPATH')) exit;

/**
 * The schedule planner (docs/tasks/schedule-planner.md, 3.31.170): fills the empty days of one week with Office or WFH.
 *
 * The rules, in this order:
 *  1. The office minimums (the company's, each department's with its own settings, the managers'): the tightest day first.
 *  2. Each person's office days in the week: their number (the company default or their own), reduced in proportion to the
 *     days they are away (leave, trips, holidays, a pending leave request; owner, decision 11). To reach a minimum a person
 *     may get at most `max_extra` (1) day more (decision 10); beyond that the day stays short and PlanCheck says so.
 *  3. Preferred days (a day the person marked outranks rotation), then fair rotation: the weekdays a person had least in the
 *     office over the last weeks come first. Then the office days are spread over the week.
 *  4. Every other empty day is WFH.
 * Only `open` days with no saved row and no pending leave are filled. Deterministic: the same input and seed give the same draft;
 * another seed changes the ties. "Plan again" also sets `variety` (owner, 2026-11-29): a seeded weight above fair rotation and the
 * spread over the week, below a preferred day (±10), so it gives a real alternative; the minimums, each person's office days, leave and
 * preferred days stay as they are.
 *
 * Input (built by includes/trait-schedule-planner.php):
 *  week     every working date of the week (Y-m-d), holidays and past days included
 *  open     the dates it may fill (after today, not holidays)
 *  holidays date => title
 *  office, home   the two type names it fills with
 *  office_statuses, home_statuses   which saved statuses count as in the office / at home (anything else is away)
 *  people   eid => {name, dept, manager:bool, target:int}
 *  fixed    eid => date => status (every saved row of the week)
 *  blocked  eid => date => true (a pending leave request: left empty, counted as away)
 *  prefs    eid => weekday (0 = Sunday) => 'o'|'h'
 *  history  eid => weekday => office days in the last weeks; history_weeks
 *  constraints  list of {id, kind:'company'|'dept'|'mgr'|'dept_mgr', dept:int, members:int[], min: date => int}
 *  options  {prefs:bool, rotation:bool, max_extra:int, variety:float (0 on the first plan, VARIETY on "Plan again")}
 *  seed     string
 *
 * Pure: no WordPress calls.
 */
final class WeekPlanner
{
    public const MAX_EXTRA = 1;
    /** "Plan again": up to this much is added to a day's score by the seed (a preferred day counts 10, so it still wins). */
    public const VARIETY = 1.5;

    /**
     * @param array<string,mixed> $in
     * @return array{cells:array<int,array<string,string>>,overs:list<array{eid:int,date:string,constraint:string}>}
     */
    public static function plan(array $in): array
    {
        $in = self::normalise($in);
        $people = $in['people'];
        $open = $in['open'];
        $office = $in['office'];
        $home = $in['home'];
        $targets = self::targets($in);

        // Who is in the office on each date now (saved rows), and which days each person may get.
        $isOffice = [];
        $free = [];
        $have = [];
        foreach ($people as $eid => $p) {
            $have[$eid] = 0;
            foreach ($in['week'] as $d) {
                $st = $in['fixed'][$eid][$d] ?? null;
                if ($st !== null && self::kind($in, $st) === 'office') { $isOffice[$eid][$d] = true; $have[$eid]++; }
            }
            $free[$eid] = [];
            foreach ($open as $d) {
                if (!isset($in['fixed'][$eid][$d]) && empty($in['blocked'][$eid][$d])) $free[$eid][$d] = true;
            }
        }
        $need = $cap = $used = [];
        foreach ($people as $eid => $p) {
            $need[$eid] = max(0, min($targets[$eid] - $have[$eid], count($free[$eid])));
            $cap[$eid] = min($need[$eid] + $in['options']['max_extra'], count($free[$eid]));
            $used[$eid] = 0;
        }
        $dayCount = [];
        foreach ($open as $d) {
            $dayCount[$d] = 0;
            foreach ($people as $eid => $p) if (!empty($isOffice[$eid][$d])) $dayCount[$d]++;
        }

        $cells = [];
        $overs = [];
        $place = function (int $eid, string $d) use (&$cells, &$isOffice, &$used, &$dayCount, $office) {
            $cells[$eid][$d] = $office;
            $isOffice[$eid][$d] = true;
            $used[$eid]++;
            $dayCount[$d]++;
        };
        $score = function (int $eid, string $d) use ($in, &$dayCount, $open, $people): float {
            $w = (int) gmdate('w', strtotime($d . ' 12:00:00'));
            $s = 0.0;
            $pref = $in['options']['prefs'] ? ($in['prefs'][$eid][$w] ?? '') : '';
            // ±10: above everything else together, "Plan again" included, so a preferred day always wins (review 3.31.171).
            if ($pref === 'o') $s += 10;
            elseif ($pref === 'h') $s -= 10;
            elseif ($in['options']['rotation'] && $in['history_weeks'] > 0) {
                $h = $in['history'][$eid] ?? [];
                $sum = 0;
                foreach ($open as $od) $sum += (int) ($h[(int) gmdate('w', strtotime($od . ' 12:00:00'))] ?? 0);
                $mean = $open ? $sum / count($open) : 0;
                $s += 2 * ($mean - (int) ($h[$w] ?? 0)) / max(1, $in['history_weeks']);
            }
            $avg = $open ? array_sum($dayCount) / count($open) : 0;
            $s += ($avg - $dayCount[$d]) / max(1, count($people));
            return $s + (crc32($in['seed'] . '|' . $eid . '|' . $d) / 4294967296) * (0.01 + $in['options']['variety']);
        };

        // 1. The minimums, the tightest (date, rule) first; a rule with fewer people before a bigger one.
        $rank = ['mgr' => 0, 'dept_mgr' => 1, 'dept' => 2, 'company' => 3];
        $pairs = [];
        foreach ($in['constraints'] as $ci => $c) {
            foreach ($open as $d) {
                $min = (int) ($c['min'][$d] ?? 0);
                if ($min <= 0) continue;
                $now = 0; $avail = 0;
                foreach ($c['members'] as $eid) {
                    if (!isset($people[$eid])) continue;
                    if (!empty($isOffice[$eid][$d])) $now++;
                    elseif (isset($free[$eid][$d])) $avail++;
                }
                $pairs[] = ['ci' => $ci, 'date' => $d, 'slack' => $avail - ($min - $now), 'rank' => $rank[$c['kind']] ?? 3];
            }
        }
        usort($pairs, function ($a, $b) {
            return [$a['slack'], $a['rank'], $a['date'], $a['ci']] <=> [$b['slack'], $b['rank'], $b['date'], $b['ci']];
        });
        foreach ($pairs as $pair) {
            $c = $in['constraints'][$pair['ci']];
            $d = $pair['date'];
            $min = (int) $c['min'][$d];
            while (true) {
                $now = 0;
                foreach ($c['members'] as $eid) if (isset($people[$eid]) && !empty($isOffice[$eid][$d])) $now++;
                if ($now >= $min) break;
                $pick = self::best($c['members'], $d, $people, $free, $isOffice, function ($eid) use (&$used, $need) { return $used[$eid] < $need[$eid]; }, $score);
                $over = false;
                if ($pick === null) {
                    $pick = self::best($c['members'], $d, $people, $free, $isOffice, function ($eid) use (&$used, $cap) { return $used[$eid] < $cap[$eid]; }, $score);
                    $over = true;
                }
                if ($pick === null) break;
                $place($pick, $d);
                if ($over) $overs[] = ['eid' => $pick, 'date' => $d, 'constraint' => (string) $c['id']];
            }
        }

        // 2. Each person's remaining office days: who has fewest free days first.
        $order = array_keys($people);
        usort($order, function ($a, $b) use ($free, $in) {
            return [count($free[$a]), crc32($in['seed'] . '|' . $a)] <=> [count($free[$b]), crc32($in['seed'] . '|' . $b)];
        });
        foreach ($order as $eid) {
            while ($used[$eid] < $need[$eid]) {
                $bestDay = null; $bestScore = 0.0;
                foreach ($free[$eid] as $d => $_) {
                    if (!empty($isOffice[$eid][$d])) continue;
                    $s = $score($eid, $d);
                    if ($bestDay === null || $s > $bestScore) { $bestDay = $d; $bestScore = $s; }
                }
                if ($bestDay === null) break;
                $place($eid, $bestDay);
            }
        }

        // 3. Everything else is WFH.
        foreach ($people as $eid => $p) {
            foreach ($free[$eid] as $d => $_) if (!isset($cells[$eid][$d])) $cells[$eid][$d] = $home;
            if (isset($cells[$eid])) ksort($cells[$eid]);
        }
        ksort($cells);
        return ['cells' => $cells, 'overs' => $overs];
    }

    /**
     * Each person's office days for this week: their number × the days they are not away ÷ the week's working days, rounded
     * (decision 11: 3 days, away 2 of 5 → 2). Away: a holiday, a saved row that is neither office nor home, a pending leave request.
     * @param array<string,mixed> $in normalised or not
     * @return array<int,int>
     */
    public static function targets(array $in): array
    {
        $in = self::normalise($in);
        $out = [];
        $week = $in['week'];
        $n = count($week);
        foreach ($in['people'] as $eid => $p) {
            $away = 0;
            foreach ($week as $d) {
                if (isset($in['holidays'][$d]) || !empty($in['blocked'][$eid][$d])) { $away++; continue; }
                $st = $in['fixed'][$eid][$d] ?? null;
                if ($st !== null && self::kind($in, $st) === 'away') $away++;
            }
            $t = max(0, (int) $p['target']);
            $out[$eid] = self::share($t, $n, $away);
        }
        return $out;
    }

    /** A number of office days a week, in a week of $n working days of which someone is away on some: 3 days, away 2 of 5 → 2. */
    public static function share(int $need, int $n, int $away): int
    {
        return $n > 0 ? (int) floor($need * ($n - $away) / $n + 0.5) : 0;
    }

    /** 'office' | 'home' | 'away' for a status. @param array<string,mixed> $in */
    public static function kind(array $in, string $status): string
    {
        if ($status === $in['office'] || in_array($status, $in['office_statuses'], true)) return 'office';
        if ($status === $in['home'] || in_array($status, $in['home_statuses'], true)) return 'home';
        return 'away';
    }

    /** @param array<string,mixed> $in @return array<string,mixed> */
    public static function normalise(array $in): array
    {
        if (!empty($in['_n'])) return $in;
        $in += ['week' => [], 'open' => [], 'holidays' => [], 'office' => 'Office', 'home' => 'WFH', 'office_statuses' => [], 'home_statuses' => [],
            'people' => [], 'fixed' => [], 'blocked' => [], 'prefs' => [], 'history' => [], 'history_weeks' => 0, 'constraints' => [], 'options' => [], 'seed' => ''];
        $in['options'] += ['prefs' => true, 'rotation' => true, 'max_extra' => self::MAX_EXTRA, 'variety' => 0.0];
        $in['options']['variety'] = min(3.5, max(0.0, (float) $in['options']['variety']));
        $in['options']['max_extra'] = max(0, (int) $in['options']['max_extra']);
        $in['week'] = array_values(array_map('strval', $in['week']));
        $in['open'] = array_values(array_filter(array_map('strval', $in['open']), function ($d) use ($in) { return !isset($in['holidays'][$d]); }));
        foreach ($in['people'] as $eid => $p) $in['people'][$eid] = (array) $p + ['name' => '', 'dept' => 0, 'manager' => false, 'target' => 0];
        ksort($in['people']);
        foreach ($in['constraints'] as $i => $c) $in['constraints'][$i] = (array) $c + ['id' => (string) $i, 'kind' => 'company', 'dept' => 0, 'members' => [], 'min' => []];
        $in['history_weeks'] = max(0, (int) $in['history_weeks']);
        $in['_n'] = true;
        return $in;
    }

    /**
     * The best member for $d among those $ok allows. @param int[] $members @param array<int,mixed> $people
     * @param array<int,array<string,bool>> $free @param array<int,array<string,bool>> $isOffice
     */
    private static function best(array $members, string $d, array $people, array $free, array $isOffice, callable $ok, callable $score): ?int
    {
        $pick = null; $bestScore = 0.0;
        foreach ($members as $eid) {
            $eid = (int) $eid;
            if (!isset($people[$eid]) || !isset($free[$eid][$d]) || !empty($isOffice[$eid][$d]) || !$ok($eid)) continue;
            $s = $score($eid, $d);
            if ($pick === null || $s > $bestScore) { $pick = $eid; $bestScore = $s; }
        }
        return $pick;
    }
}
