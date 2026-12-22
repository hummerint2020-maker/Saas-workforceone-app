<?php
/**
 * Run by the provisioning agent as the site user (phase 7.3):
 *   wp --path=<site> eval-file /opt/wfo-agent/tools/agent/invite.php <admin login>
 * Emails the company admin a link to set their password (WordPress's own "lost password" email), and prints one
 * line the agent reads: result=ok | user_not_found | not_company_admin | mail_failed. Changes nothing else.
 */

if (!defined('ABSPATH')) {
    exit(1);
}

$wfo_login = isset($args[0]) ? (string) $args[0] : ''; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- $args is WP-CLI's
$wfo_user = $wfo_login !== '' ? get_user_by('login', $wfo_login) : false;
if (!$wfo_user) {
    echo "result=user_not_found\n";
    return;
}
if (!in_array('wfo_company_admin', (array) $wfo_user->roles, true)) {
    echo "result=not_company_admin\n";
    return;
}
if (!function_exists('retrieve_password')) {
    echo "result=mail_failed\n"; // WordPress before 5.7 kept it in wp-login.php; company sites run a current WordPress
    return;
}
$wfo_sent = retrieve_password($wfo_user->user_login);
echo $wfo_sent === true ? "result=ok\n" : "result=mail_failed\n";
