<?php
/**
 * Run by the provisioning agent as the site user (phase 7.3):
 *   wp --path=<site> eval-file /opt/wfo-agent/tools/agent/invite.php <admin login> <nonce>
 * Emails the company admin a welcome with a link to set their password (WordPress's own password link, sent by
 * retrieve_password(), with the email's words changed for this run only), and prints one line the agent reads: "result=<ok | user_not_found | not_company_admin | mail_failed> <nonce>", with the word the
 * agent gave for this run. Changes nothing else.
 */

if (!defined('ABSPATH')) {
    exit(1);
}

$wfo_login = isset($args[0]) ? (string) $args[0] : ''; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- $args is WP-CLI's
$wfo_nonce = isset($args[1]) && preg_match('/^[a-f0-9]{16}$/D', (string) $args[1]) ? (string) $args[1] : ''; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$wfo_say = static function (string $code) use ($wfo_nonce): void {
    echo 'result=' . $code . ' ' . $wfo_nonce . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed word and a hex nonce, for the agent
};
$wfo_user = $wfo_login !== '' ? get_user_by('login', $wfo_login) : false;
if (!$wfo_user) {
    $wfo_say('user_not_found');
    return;
}
if (!in_array('wfo_company_admin', (array) $wfo_user->roles, true)) {
    $wfo_say('not_company_admin');
    return;
}
if (!function_exists('retrieve_password')) {
    $wfo_say('mail_failed'); // WordPress before 5.7 kept it in wp-login.php; company sites run a current WordPress
    return;
}
// The admin has never used this site, so the email is a welcome, not WordPress's "Someone has requested a password
// reset ... If this was a mistake, ignore this email", which a new customer could ignore. WordPress still makes the
// key and the link; only the subject and the words change, and only for this admin, in this run. These two filters
// exist in every WordPress that has retrieve_password() outside wp-login.php (5.7 and later).
$wfo_is_invited = static function ($user) use ($wfo_user): bool { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    return $user instanceof WP_User && (int) $user->ID === (int) $wfo_user->ID;
};
add_filter(
    'retrieve_password_title',
    static function ($title, $login, $user) use ($wfo_is_invited) {
        if (!$wfo_is_invited($user)) {
            return $title;
        }
        return sprintf('[%s] Your Workforce One site is ready', wp_specialchars_decode((string) get_option('blogname'), ENT_QUOTES));
    },
    10,
    3
);
add_filter(
    'retrieve_password_message',
    static function ($message, $key, $login, $user) use ($wfo_is_invited) {
        if (!$wfo_is_invited($user)) {
            return $message;
        }
        $link = network_site_url('wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode((string) $login), 'login');
        $hours = max(1, (int) round((int) apply_filters('password_reset_expiration', DAY_IN_SECONDS) / HOUR_IN_SECONDS));
        return "Hello,\r\n\r\n"
            . sprintf('Your company\'s Workforce One site is ready: %s', home_url('/')) . "\r\n\r\n"
            . sprintf('Your user name: %s', $login) . "\r\n\r\n"
            . "To choose your password, open this link:\r\n" . $link . "\r\n\r\n"
            . sprintf('The link works once, for %s. After that, use "Lost your password?" on the sign-in page, or ask us to send a new invitation.', $hours === 1 ? '1 hour' : $hours . ' hours') . "\r\n\r\n"
            . "Once you are signed in, open Workforce One in the dashboard to add your employees.\r\n";
    },
    10,
    4
);
$wfo_sent = retrieve_password($wfo_user->user_login);
$wfo_say($wfo_sent === true ? 'ok' : 'mail_failed');
