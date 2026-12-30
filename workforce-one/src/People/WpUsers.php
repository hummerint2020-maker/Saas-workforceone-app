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

    /** Takes the user's Workforce One roles away; their other roles stay. @return list<string> the names of those taken */
    public function dropRoles(int $userId): array;
}
