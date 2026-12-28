<?php
namespace WorkforceOne\Settings;

if (!defined('ABSPATH')) exit;

/**
 * The EWS role → permission matrix edited on the Roles & Permissions page. Pure: no WordPress calls.
 *
 * A permission that is off is *removed* from the role. Storing it as an explicit "false" (as
 * before 3.31.10) took the permission away from users who also had it through another role,
 * because WordPress lets the later role's "false" override the earlier role's "true".
 * The matrix itself is kept in an option so upgrades do not turn removed permissions back on.
 */
final class RolePermissions
{
    public const MANAGE_ROLES = 'ews_manage_roles';
    /** How many refused permissions the address after a save names. */
    public const PACK = 20;

    /**
     * @param mixed $posted roles[slug][cap] checkboxes
     * @param string[] $roles
     * @param string[] $caps
     * @return array<string, array<string, bool>>
     */
    public static function fromPost($posted, array $roles, array $caps): array
    {
        $posted = is_array($posted) ? $posted : [];
        $out = [];
        foreach ($roles as $role) {
            foreach ($caps as $cap) $out[$role][$cap] = !empty($posted[$role][$cap]);
        }
        return $out;
    }

    /**
     * Desired state of one permission: the saved matrix wins; otherwise what the role already
     * holds (an explicit false from older versions counts as off); otherwise the role's default.
     * @param array<string, mixed>|null $saved   saved matrix row for this role
     * @param array<string, mixed>     $current the role's capabilities
     */
    public static function desired(?array $saved, array $current, string $cap, bool $default): bool
    {
        if ($saved !== null && array_key_exists($cap, $saved)) return (bool) $saved[$cap];
        if (array_key_exists($cap, $current)) return (bool) $current[$cap];
        return $default;
    }

    /**
     * A user who manages roles through EWS roles (not as a WordPress administrator) must not
     * remove that permission from every role they hold, or they lock themselves out.
     * @param array<string, array<string, bool>> $matrix
     * @param string[] $userRoles
     */
    public static function locksOut(array $matrix, array $userRoles, bool $isWpAdmin): bool
    {
        if ($isWpAdmin) return false;
        $held = array_values(array_intersect($userRoles, array_keys($matrix)));
        if (!$held) return false;
        foreach ($held as $role) if (!empty($matrix[$role][self::MANAGE_ROLES])) return false;
        return true;
    }

    /**
     * The site's roles with the matrix applied: on = true, off = removed (never stored as false). Only roles that exist.
     * @param array<string, mixed> $roles the site's roles, as WordPress stores them
     * @param array<string, array<string, bool>> $matrix
     * @return array<string, mixed>
     */
    public static function applied(array $roles, array $matrix): array
    {
        foreach ($matrix as $slug => $caps) {
            if (!isset($roles[$slug])) continue;
            $held = (array) ($roles[$slug]['capabilities'] ?? []);
            foreach ($caps as $cap => $on) {
                if ($on) $held[$cap] = true;
                else unset($held[$cap]);
            }
            $roles[$slug]['capabilities'] = $held;
        }
        return $roles;
    }

    /**
     * What the roles do not hold as the matrix says. A role that does not exist is left out: an administrator may have deleted it.
     * @param array<string, array<string, bool>> $matrix
     * @param array<string, mixed> $roles
     * @return array<string, list<string>> role => permissions
     */
    public static function differences(array $matrix, array $roles): array
    {
        $out = [];
        foreach ($matrix as $slug => $caps) {
            if (!isset($roles[$slug])) continue;
            $held = (array) ($roles[$slug]['capabilities'] ?? []);
            foreach ($caps as $cap => $on) if (!empty($held[$cap]) !== (bool) $on) $out[$slug][] = (string) $cap;
        }
        return $out;
    }

    /**
     * What a save did not change: as differences(), and for a role that does not exist the boxes the person changed.
     * @param array<string, array<string, bool>> $matrix
     * @param array<string, array<string, bool>> $before the matrix as the page showed it
     * @param array<string, mixed> $roles after the save
     * @return array<string, list<string>>
     */
    public static function refused(array $matrix, array $before, array $roles): array
    {
        $out = self::differences($matrix, $roles);
        foreach ($matrix as $slug => $caps) {
            if (isset($roles[$slug])) continue;
            foreach ($caps as $cap => $on) if (!empty($before[$slug][$cap]) !== (bool) $on) $out[$slug][] = (string) $cap;
        }
        return $out;
    }

    /**
     * What to remember: a permission that was refused stays as it was (what the role holds; for a missing role, what the page showed).
     * @param array<string, array<string, bool>> $matrix
     * @param array<string, list<string>> $refused from refused()
     * @return array<string, array<string, bool>>
     */
    public static function remembered(array $matrix, array $refused): array
    {
        foreach ($refused as $slug => $caps) foreach ($caps as $cap) $matrix[$slug][$cap] = !$matrix[$slug][$cap];
        return $matrix;
    }

    /**
     * Only the permissions on the page.
     * @param array<string, list<string>> $list
     * @param array<string, string> $permissions
     * @return array<string, list<string>>
     */
    public static function shown(array $list, array $permissions): array
    {
        return array_filter(array_map(function ($caps) use ($permissions) {
            return array_values(array_filter($caps, function ($cap) use ($permissions) { return isset($permissions[$cap]); }));
        }, $list));
    }

    /**
     * "role.permission,..." for the address after a save, and back: only roles and permissions that exist.
     * @param array<string, list<string>> $list
     */
    public static function pack(array $list, int $max = self::PACK): string
    {
        $out = [];
        foreach ($list as $slug => $caps) foreach ($caps as $cap) $out[] = $slug . '.' . $cap;
        return implode(',', array_slice($out, 0, $max));
    }

    /**
     * @param array<string, array{name:string}> $roles
     * @param array<string, string> $permissions
     * @return array<string, list<string>>
     */
    public static function unpack(string $packed, array $roles, array $permissions): array
    {
        $out = [];
        foreach (explode(',', $packed) as $part) {
            $p = explode('.', $part);
            if (count($p) === 2 && isset($roles[$p[0]], $permissions[$p[1]])) $out[$p[0]][] = $p[1];
        }
        return $out;
    }

    /**
     * "EWS Manager: Manage Tasks, View Reports; ..."
     * @param array<string, list<string>> $list
     * @param array<string, array{name:string}> $roles
     * @param array<string, string> $permissions
     */
    public static function describe(array $list, array $roles, array $permissions): string
    {
        $out = [];
        foreach ($list as $slug => $caps) {
            $labels = [];
            foreach ($caps as $cap) $labels[] = $permissions[$cap] ?? $cap;
            $out[] = ($roles[$slug]['name'] ?? $slug) . ': ' . implode(', ', $labels);
        }
        return implode('; ', $out);
    }
}
