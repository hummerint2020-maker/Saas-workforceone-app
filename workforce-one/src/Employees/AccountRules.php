<?php
namespace WorkforceOne\Employees;

if (!defined('ABSPATH')) exit;

/**
 * Employee accounts by invitation (3.31.200, docs/tasks/employee-accounts.md §2a). Pure: no WordPress calls.
 *
 * When an employee is added, the account can be: an email invitation (they set their own password), a password the admin
 * gives, an existing WordPress user (as before 3.31.200), or none yet. The invitation can be sent again from the list.
 */
final class AccountRules
{
    public const INVITE   = 'invite';
    public const PASSWORD = 'password';
    public const EXISTING = 'existing';
    public const NONE     = 'none';
    public const MODES    = [self::INVITE, self::PASSWORD, self::EXISTING, self::NONE];

    public const MIN_PASSWORD = 12;
    public const RESEND_GAP   = 60;   // seconds between two sends to one person
    public const DAILY_CAP    = 5;    // sends to one person a day
    public const LINK_SECONDS = 86400; // WordPress's own lifetime for a password link

    /** The mode asked for; anything else is the old behaviour (link an existing user, or none). */
    public static function mode(string $asked): string
    {
        return in_array($asked, self::MODES, true) ? $asked : self::EXISTING;
    }

    /** Does this mode make a new WordPress user (and so need create_users)? */
    public static function createsUser(string $mode): bool
    {
        return $mode === self::INVITE || $mode === self::PASSWORD;
    }

    /** A login name: lowercase letters, digits, dot, dash or underscore, 3 to 60, starting and ending with a letter or digit. */
    public static function loginOk(string $login): bool
    {
        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9._-]{1,58})[a-z0-9]$/D', $login);
    }

    /** A login name made from an email, for an invitation sent from the list: the part before @, cleaned. */
    public static function loginFromEmail(string $email): string
    {
        $local = strtolower((string) strstr($email, '@', true));
        $local = trim((string) preg_replace('/[^a-z0-9._-]+/', '', $local), '._-');
        if (strlen($local) < 3) $local = str_pad($local, 3, '0');
        return substr($local, 0, 50);
    }

    /**
     * Whether the account part of the Add form may go ahead, from what the site knows. Null when it may.
     *
     * @param array{mode:string,login:string,password:string,link_existing:bool} $in
     * @param array{email_user:int,email_user_employee:bool,email_user_operator:bool,login_taken:bool} $facts
     *        email_user: the WordPress user with this email (0: none); email_user_employee: that user is already linked to an
     *        employee; email_user_operator: that user is an Administrator (on a hosted site, the support account);
     *        login_taken: a user already has this login name
     */
    public static function check(array $in, array $facts): ?string
    {
        if (!self::createsUser($in['mode'])) return null;
        if ($facts['email_user'] > 0) {
            if ($facts['email_user_operator']) return 'email_operator';
            if ($facts['email_user_employee']) return 'email_user_taken';
            return $in['link_existing'] ? null : 'email_exists_unlinked';
        }
        if (!self::loginOk($in['login'])) return 'login_bad';
        if ($facts['login_taken']) return 'login_taken';
        if ($in['mode'] === self::PASSWORD && self::passwordWeak($in['password'])) return 'password_weak';
        return null;
    }

    public static function passwordWeak(string $password): bool
    {
        return function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') < self::MIN_PASSWORD : strlen($password) < self::MIN_PASSWORD;
    }

    /**
     * Whether one more invitation may be sent now. Null when it may, else accepted | too_soon | daily_cap.
     *
     * @param array<string,mixed>|null $invite the user's invitation record (user meta ews_invite)
     */
    public static function canResend(?array $invite, int $now, string $today): ?string
    {
        if (!$invite) return null;
        if (!empty($invite['accepted_at'])) return 'accepted';
        if (!empty($invite['sent_at']) && $now - (int) $invite['sent_at'] < self::RESEND_GAP) return 'too_soon';
        if (($invite['day'] ?? '') === $today && (int) ($invite['sends_today'] ?? 0) >= self::DAILY_CAP) return 'daily_cap';
        return null;
    }

    /**
     * The record after one more send.
     *
     * @param array<string,mixed>|null $invite
     * @return array<string,mixed>
     */
    public static function afterSend(?array $invite, int $now, string $today, int $by): array
    {
        $invite = (array) $invite;
        $count = ($invite['day'] ?? '') === $today ? (int) ($invite['sends_today'] ?? 0) : 0;
        return ['created_by_invite' => 1, 'sent_at' => $now, 'sent_by' => $by, 'day' => $today, 'sends_today' => $count + 1,
            'accepted_at' => (int) ($invite['accepted_at'] ?? 0), 'failed_at' => (int) ($invite['failed_at'] ?? 0)];
    }

    /**
     * The record after a send that failed: nothing is counted, and the failure is kept to show it.
     *
     * @param array<string,mixed>|null $invite
     * @return array<string,mixed>
     */
    public static function afterFailure(?array $invite, int $now): array
    {
        $invite = (array) $invite + ['created_by_invite' => 1, 'sent_at' => 0, 'sent_by' => 0, 'day' => '', 'sends_today' => 0, 'accepted_at' => 0];
        $invite['failed_at'] = $now;
        return $invite;
    }

    /**
     * What the Account column shows: none (no user), linked (a user not made by an invitation), sent, failed (the last email was not
     * handed over), expired, accepted.
     *
     * @param array<string,mixed>|null $invite
     */
    public static function status(int $userId, ?array $invite, bool $keyPending, int $now): string
    {
        if ($userId <= 0) return 'none';
        if (!$invite || empty($invite['created_by_invite'])) return 'linked';
        if (!empty($invite['accepted_at'])) return 'accepted';
        if ((int) ($invite['failed_at'] ?? 0) > (int) ($invite['sent_at'] ?? 0)) return 'failed';
        if (!$keyPending) return 'expired';
        return $now - (int) ($invite['sent_at'] ?? 0) >= self::LINK_SECONDS ? 'expired' : 'sent';
    }
}
