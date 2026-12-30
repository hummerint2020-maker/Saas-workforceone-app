<?php
namespace WorkforceOne\People;

if (!defined('ABSPATH')) exit;

/**
 * What a closed account may still do in the plugin: nothing (3.31.230, docs/tasks/archived-access.md). Closed: every employee linked to the
 * WordPress user is archived or inactive. Pure: no WordPress calls.
 */
final class AccountAccess
{
    /** The mark of an ended employment, kept as a capability of the user: it is there whenever their roles are, and per company on a network. */
    public const ENDED = 'ews_access_ended';

    /**
     * Still answered for a closed account: a daily worker's own page (a mobile and a PIN, not this account), turning this phone's notifications off,
     * and presses a phone kept while the person still worked here (both handlers look for an active employee themselves and answer the phone).
     */
    private const OPEN = ['ews_dw_worker_login', 'ews_dw_worker_logout', 'ews_dw_self', 'ews_push_unsubscribe', 'ews_offline_press', 'ews_signin_offline'];

    /** Is this permission (or role) one of the plugin's? All of them start with ews_. */
    public static function isOurs(string $cap): bool
    {
        return strncmp($cap, 'ews_', 4) === 0;
    }

    /** @param array<string,bool> $caps what a user may do @return array<string,bool> the same, without the plugin's permissions */
    public static function without(array $caps): array
    {
        return array_filter($caps, static function ($cap) { return !self::isOurs((string) $cap); }, ARRAY_FILTER_USE_KEY);
    }

    /** Is this wp-admin page (page=) or posted action (admin-post, admin-ajax) one a closed account is refused? */
    public static function refuses(string $action, string $page): bool
    {
        if (strncmp($page, 'ews31', 5) === 0) return true;
        return strncmp($action, 'ews', 3) === 0 && !in_array($action, self::OPEN, true);
    }
}
