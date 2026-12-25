<?php
namespace WorkforceOne\Announcements;

if (!defined('ABSPATH')) exit;

/**
 * "Give announcements to one person" (Roles & Permissions): employee id => what they may do, whatever their role is.
 * all | team: whom they may write to; manage: change the times of, pause or cancel anyone's; or both (team_manage, all_manage).
 *
 * Pure: no WordPress calls.
 */
final class Grants
{
    public const LEVELS = ['all', 'team', 'manage', 'all_manage', 'team_manage'];

    /** @param mixed $saved @return array<int,string> */
    public static function clean($saved): array
    {
        $out = [];
        foreach (is_array($saved) ? $saved : [] as $id => $l) if ((int) $id > 0 && in_array($l, self::LEVELS, true)) $out[(int) $id] = $l;
        ksort($out);
        return $out;
    }

    /**
     * The form: a level or "remove" for each person listed, and one to add. A person not in the post keeps what they have.
     * @param array<int,string> $now @param mixed $posted id => one of LEVELS | remove @param int $add employee id to add (0: none) @param string $addLevel
     * @return array<int,string>
     */
    public static function fromPost(array $now, $posted, int $add, string $addLevel): array
    {
        $out = self::clean($now);
        foreach (is_array($posted) ? $posted : [] as $id => $l) {
            if (!isset($out[(int) $id])) continue;
            if ($l === 'remove') unset($out[(int) $id]);
            elseif (in_array($l, self::LEVELS, true)) $out[(int) $id] = $l;
        }
        if ($add > 0) $out[$add] = in_array($addLevel, self::LEVELS, true) ? $addLevel : 'team';
        ksort($out);
        return $out;
    }

    /** The higher of a role's ticks and a person's own grant. */
    public static function level(bool $roleAll, bool $roleTeam, string $grant): string
    {
        if ($roleAll || $grant === 'all' || $grant === 'all_manage') return 'all';
        return $roleTeam || $grant === 'team' || $grant === 'team_manage' ? 'team' : '';
    }

    /** Whether a person's own grant lets them change the times of, pause or cancel anyone's. */
    public static function manages(string $grant): bool
    {
        return in_array($grant, ['manage', 'all_manage', 'team_manage'], true);
    }
}
