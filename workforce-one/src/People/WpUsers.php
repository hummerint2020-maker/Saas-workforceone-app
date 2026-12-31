<?php
namespace WorkforceOne\People;

if (!defined('ABSPATH')) exit;

/** A port to WordPress accounts: is there a user with this id (get_userdata), and the Workforce One roles they hold (3.31.230). */
interface WpUsers
{
    public function exists(int $userId): bool;

    /** Whether the user is a WordPress administrator of the site: archiving does not end their access. */
    public function isAdmin(int $userId): bool;

    /** @return list<string> the names of the user's Workforce One roles */
    public function roles(int $userId): array;

    /**
     * Their employment ended: the account opens nothing of the plugin until it belongs to an active employee again. Written before the employee is archived: while
     * an active employee is linked it closes nothing. @return bool|null it was open until now; null: it could not be written
     */
    public function endAccess(int $userId): ?bool;

    /** The account is an active employee's: what their role allows opens again. @return bool it was closed until now */
    public function restoreAccess(int $userId): bool;
}
