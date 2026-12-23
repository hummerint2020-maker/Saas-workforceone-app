<?php
namespace WorkforceOne\Attendance;

if (!defined('ABSPATH')) exit;

/**
 * Who gets the "Extended Break Alert" (docs/tasks/employee-accounts.md §2b). Pure: no WordPress calls.
 *
 * Off (the default): the managers' roles and every Administrator, exactly as before 3.31.199.
 * On: the company admin (`wfo_company_admin`) too, and on a hosted site the Administrators are left out, because
 * there the only Administrator is the operator's support account, which must not receive the customer's staff names.
 */
final class BreakRecipients
{
    public const MANAGER_ROLES = ['ews_manager', 'ews_supervisor', 'ews_administrator'];
    public const COMPANY_ADMIN = 'wfo_company_admin';
    public const ADMINISTRATOR = 'administrator';

    /**
     * The roles whose users are asked for, in the order they are asked.
     *
     * @return string[]
     */
    public static function roles(bool $companyAdmin, bool $hosted): array
    {
        if (!$companyAdmin) {
            return array_merge(self::MANAGER_ROLES, [self::ADMINISTRATOR]);
        }
        $roles = array_merge(self::MANAGER_ROLES, [self::COMPANY_ADMIN]);
        if (!$hosted) {
            $roles[] = self::ADMINISTRATOR;
        }
        return $roles;
    }

    /**
     * The user ids to alert, from the ids of each role (a user with two roles is alerted once).
     *
     * @param array<string,int[]> $idsByRole role => user ids
     * @param int[]               $excluded  ids never alerted (on a hosted site: every Administrator, whatever
     *                                       other role they also hold)
     * @return int[]
     */
    public static function pick(array $idsByRole, bool $companyAdmin, bool $hosted, array $excluded = []): array
    {
        $ids = [];
        foreach (self::roles($companyAdmin, $hosted) as $role) {
            foreach ($idsByRole[$role] ?? [] as $id) {
                $ids[] = (int) $id;
            }
        }
        $skip = $companyAdmin && $hosted ? array_map('intval', $excluded) : [];
        return array_values(array_diff(array_unique(array_filter($ids)), $skip));
    }
}
