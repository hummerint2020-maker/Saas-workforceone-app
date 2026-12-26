<?php
namespace WorkforceOne\Support;

if (!defined('ABSPATH')) exit;

/**
 * A permission given to one person by name on Roles & Permissions, whatever their role is: employee id => level. The levels are each
 * feature's own (announcements 3.31.205, the office days report 3.31.220). Pure: no WordPress calls.
 */
final class PersonGrants
{
    /** @param mixed $saved @param string[] $levels @return array<int,string> */
    public static function clean($saved, array $levels): array
    {
        $out = [];
        foreach (is_array($saved) ? $saved : [] as $id => $l) if ((int) $id > 0 && in_array($l, $levels, true)) $out[(int) $id] = $l;
        ksort($out);
        return $out;
    }

    /**
     * The form: a level or "remove" for each person listed, and one to add. A person not in the post keeps what they have.
     * @param array<int,string> $now @param mixed $posted id => a level | remove @param int $add employee id to add (0: none)
     * @param string[] $levels @param string $default the level of the added person when the form's is not one
     * @return array<int,string>
     */
    public static function fromPost(array $now, $posted, int $add, string $addLevel, array $levels, string $default): array
    {
        $out = self::clean($now, $levels);
        foreach (is_array($posted) ? $posted : [] as $id => $l) {
            if (!isset($out[(int) $id])) continue;
            if ($l === 'remove') unset($out[(int) $id]);
            elseif (in_array($l, $levels, true)) $out[(int) $id] = $l;
        }
        if ($add > 0) $out[$add] = in_array($addLevel, $levels, true) ? $addLevel : $default;
        ksort($out);
        return $out;
    }
}
