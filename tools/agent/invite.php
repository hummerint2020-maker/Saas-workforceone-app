<?php
/**
 * Run by the provisioning agent as the site user (phase 7.3):
 *   wp --path=<site> eval-file /opt/wfo-agent/tools/agent/invite.php <admin login> <nonce>
 * Emails the company admin a link to set their password (WordPress's own "lost password" email), and prints one
 * line the agent reads: "result=<ok | user_not_found | not_company_admin | mail_failed> <nonce>", with the word the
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
$wfo_sent = retrieve_password($wfo_user->user_login);
$wfo_say($wfo_sent === true ? 'ok' : 'mail_failed');
