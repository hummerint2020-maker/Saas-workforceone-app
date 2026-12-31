<?php
namespace WorkforceOne\Leave;

if (!defined('ABSPATH')) exit;

/**
 * "Away on these days" on the approver's card (3.31.226, docs/tasks/leave-limit.md §5): one limit, the one with the least room, with the people away and a
 * count for each day, this request in it. Pure. The counts always include everybody; the days and the names shown are capped.
 */
final class LimitBoard
{
    public const DAYS = 7;
    public const PEOPLE = 6;

    /**
     * @param array{employee:int,department:int,type:int,unplanned:bool,name:string} $me
     * @param array<string,array<string,mixed>> $judged LimitRules::judge() @param list<array<string,mixed>> $rules @param list<array<string,mixed>> $leaves with names
     * @return array<string,mixed>|null null: no limit and no closed day is about this leave
     */
    public static function build(array $me, array $judged, array $rules, array $leaves): ?array
    {
        $byId = [];
        foreach ($rules as $r) $byId[$r['id']] = $r;
        $room = [];
        $over = [];
        $closed = [];
        foreach ($judged as $day => $j) {
            if ($j['closed'] && !isset($closed[$j['closed']])) $closed[$j['closed']] = ['name' => $byId[$j['closed']]['name'], 'day' => (string) $day];
            foreach ($j['by'] as $id => $b) {
                $room[$id] = min($room[$id] ?? PHP_INT_MAX, $b['places'] - $b['count']);
                if ($b['count'] > $b['places']) $over[$id][] = ['day' => (string) $day, 'count' => $b['count'], 'places' => $b['places']];
            }
        }
        $board = ['closed' => array_values($closed), 'limit' => null, 'days' => [], 'total' => 0, 'rows' => [], 'more' => 0, 'over' => [], 'last' => '', 'others' => [], 'away' => 0];
        if (!$room) return $closed ? $board : null;
        // The least room; the same room: a department's limit before the company's, then the older one.
        $ids = array_keys($room);
        usort($ids, static function ($a, $b) use ($room, $byId) { return [$room[$a], $byId[$a]['department'] === 0, $a] <=> [$room[$b], $byId[$b]['department'] === 0, $b]; });
        $id = $ids[0];
        $rule = $byId[$id];
        $all = [];
        foreach ($judged as $day => $j) if (isset($j['by'][$id])) $all[(string) $day] = $j['by'][$id];
        $days = self::window($all);
        $first = reset($all);
        $board['limit'] = ['department' => $rule['department'], 'places' => $first['places'], 'stop' => LimitRules::stops($rule, $me['type'], $me['unplanned']),
            'everyone' => $rule['department'] !== 0 && !$rule['types']];   // it counts everybody of the department on leave, as "Others in the department away" does
        $others = [];
        foreach (LimitRules::away($rule, $leaves, array_keys($all), $me['employee']) as $who) $others += $who;
        $board['away'] = count($others);
        $board['total'] = count($all);
        foreach ($days as $d) $board['days'][$d] = ['count' => $all[$d]['count'], 'state' => $all[$d]['count'] > $all[$d]['places'] ? 'over' : ($all[$d]['count'] === $all[$d]['places'] ? 'last' : 'ok')];
        foreach ($all as $d => $b) if ($board['last'] === '' && $b['count'] === $b['places']) $board['last'] = (string) $d;
        $board['over'] = $over[$id] ?? [];
        foreach (array_slice($ids, 1) as $o) if (isset($over[$o])) $board['others'][] = ['department' => $byId[$o]['department']] + $over[$o][0];

        $names = [];
        foreach ($leaves as $l) $names[$l['employee']] = (string) ($l['name'] ?? '');
        $on = [];
        foreach (LimitRules::away($rule, $leaves, $days, $me['employee']) as $d => $who) foreach ($who as $e => $_) $on[$e][] = array_search($d, $days, true);
        uksort($on, static function ($a, $b) use ($on, $names) { return [-count($on[$a]), $on[$a][0], $names[$a], $a] <=> [-count($on[$b]), $on[$b][0], $names[$b], $b]; });
        $board['more'] = max(0, count($on) - self::PEOPLE);
        $rows = [];
        foreach (array_slice($on, 0, self::PEOPLE, true) as $e => $cols) $rows[] = ['name' => $names[$e], 'me' => false, 'bars' => self::bars($cols), 'from' => $cols[0]];
        // As on a wall chart: who starts first is first.
        usort($rows, static function ($a, $b) { return [$a['from'], $a['name']] <=> [$b['from'], $b['name']]; });
        $rows[] = ['name' => $me['name'], 'me' => true, 'bars' => self::bars(array_keys($days)), 'from' => 0];
        $board['rows'] = $rows;
        return $board;
    }

    /** At most DAYS days in a row around the fullest one. @param array<string,array{count:int,places:int}> $all @return list<string> */
    private static function window(array $all): array
    {
        $days = array_map('strval', array_keys($all));
        if (count($days) <= self::DAYS) return $days;
        $peak = 0;
        foreach ($days as $i => $d) if ($all[$d]['count'] > $all[$days[$peak]]['count']) $peak = $i;
        return array_slice($days, max(0, min($peak - intdiv(self::DAYS, 2), count($days) - self::DAYS)), self::DAYS);
    }

    /** Columns in a row become one bar. @param int[] $cols ascending @return list<array{0:int,1:int}> [first column, length] */
    private static function bars(array $cols): array
    {
        $out = [];
        foreach ($cols as $c) {
            $n = count($out) - 1;
            if ($n >= 0 && $out[$n][0] + $out[$n][1] === $c) $out[$n][1]++;
            else $out[] = [(int) $c, 1];
        }
        return $out;
    }
}
