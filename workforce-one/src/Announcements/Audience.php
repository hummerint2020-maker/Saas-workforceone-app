<?php
namespace WorkforceOne\Announcements;

if (!defined('ABSPATH')) exit;

/**
 * Who an announcement is for: everyone, or departments, branches and people together. A person in two of them is counted once.
 * For a writer whose permission is their own team, "everyone" is everyone under them ($within).
 *
 * Pure: no WordPress calls.
 */
final class Audience
{
    public const MAX_IDS = 2000;

    /**
     * From the form or from what is stored. @param mixed $raw
     * @return array{mode:string,departments:list<int>,branches:list<int>,people:list<int>}
     */
    public static function clean($raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $ids = static function ($v): array {
            $v = array_filter(array_map('intval', is_array($v) ? array_filter($v, 'is_scalar') : []), static function ($i) { return $i > 0; });
            $v = array_values(array_unique($v));
            sort($v);
            return array_slice($v, 0, self::MAX_IDS);
        };
        $choose = ($raw['mode'] ?? '') === 'choose';
        return ['mode' => $choose ? 'choose' : 'everyone', 'departments' => $choose ? $ids($raw['departments'] ?? []) : [],
            'branches' => $choose ? $ids($raw['branches'] ?? []) : [], 'people' => $choose ? $ids($raw['people'] ?? []) : []];
    }

    /** @param array<string,mixed> $aud clean() */
    public static function chosen(array $aud): bool
    {
        return $aud['mode'] === 'everyone' || $aud['departments'] || $aud['branches'] || $aud['people'];
    }

    /**
     * @param array<string,mixed> $aud clean()
     * @param array<int,array{user:int,dept:int,branch:int}> $people the active employees, by id
     * @param list<int>|null $within only these (the writer's own team); null: anyone
     * @param int $except the writer's own employee id (they do not get their own announcement)
     * @return array{in:list<int>,no_account:list<int>} no_account: chosen, but with no app account it can reach
     */
    public static function resolve(array $aud, array $people, ?array $within, int $except): array
    {
        $within = $within === null ? null : array_fill_keys(array_map('intval', $within), true);
        $d = array_fill_keys($aud['departments'], true);
        $b = array_fill_keys($aud['branches'], true);
        $p = array_fill_keys($aud['people'], true);
        $out = ['in' => [], 'no_account' => []];
        foreach ($people as $id => $x) {
            $id = (int) $id;
            if ($id === $except || ($within !== null && !isset($within[$id]))) continue;
            if ($aud['mode'] !== 'everyone' && !isset($p[$id]) && !($x['dept'] && isset($d[$x['dept']])) && !($x['branch'] && isset($b[$x['branch']]))) continue;
            $out[$x['user'] > 0 ? 'in' : 'no_account'][] = $id;
        }
        return $out;
    }

    /**
     * What it was sent to, in parts to be joined by the page. A reader never sees other people's names, only how many.
     * @param array<string,mixed> $aud clean() @param array<int,string> $departments @param array<int,string> $branches names by id
     * @return array{everyone:bool,names:list<string>,people:int}
     */
    public static function label(array $aud, array $departments, array $branches): array
    {
        $names = [];
        foreach ($aud['departments'] as $id) if (isset($departments[$id])) $names[] = $departments[$id];
        foreach ($aud['branches'] as $id) if (isset($branches[$id])) $names[] = $branches[$id];
        return ['everyone' => $aud['mode'] === 'everyone', 'names' => $names, 'people' => count($aud['people'])];
    }
}
