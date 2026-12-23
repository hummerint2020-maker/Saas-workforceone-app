<?php
/**
 * Phase 9.2 / 9.3 on staging: where one company site stands, in a few lines Ahmed can paste into the chat.
 *   sudo -u wfo-<slug> -H -- wp --path=<site> eval-file /opt/wfo-agent/tools/staging/site_status.php
 * Read only. Prints counts and states: no names, emails, keys or tokens.
 */

if (!defined('ABSPATH')) {
    exit(1);
}

global $wpdb;
$wfo_out = static function (string $label, string $text): void {
    echo str_pad($label, 18) . $text . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output
};
$wfo_out('site', 'Workforce One ' . (defined('EWS_VERSION') ? EWS_VERSION : '?') . ' at ' . gmdate('Y-m-d H:i') . ' UTC');

// The subscription mode the site applies right now, as the plugin works it out.
if (class_exists('\WorkforceOne\Licensing\EffectiveMode') && class_exists('\WorkforceOne\Licensing\Data\ConstantsConfig')) {
    $wfo_state = get_option('ews_license_state');
    $wfo_eff = \WorkforceOne\Licensing\EffectiveMode::decide(
        \WorkforceOne\Licensing\Config::fromValues(\WorkforceOne\Licensing\Data\ConstantsConfig::values()),
        is_array($wfo_state) ? $wfo_state : [],
        time()
    );
    $wfo_out('licence', sprintf('mode=%s applied=%s reason=%s enforced=%s next=%s', $wfo_eff->mode, $wfo_eff->applied(), $wfo_eff->reason, $wfo_eff->enforced ? 'yes' : 'no',
        $wfo_eff->nextMode !== null ? $wfo_eff->nextMode . '@' . gmdate('Y-m-d H:i', (int) $wfo_eff->nextAt) : '-'));
    $wfo_limit = $wfo_eff->limit('max_employees');
} else {
    $wfo_out('licence', 'licensing module not loaded');
    $wfo_limit = null;
}

$wfo_p = $wpdb->prefix;
$wfo_active = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wfo_p}ews_employees WHERE active = 1"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wfo_out('employees', 'active=' . $wfo_active . ' limit=' . ($wfo_limit === null ? 'none' : (string) $wfo_limit));
$wfo_roles = count_users();
$wfo_out('users', sprintf('company_admin=%d administrator=%d employee=%d', (int) ($wfo_roles['avail_roles']['wfo_company_admin'] ?? 0),
    (int) ($wfo_roles['avail_roles']['administrator'] ?? 0), (int) ($wfo_roles['avail_roles']['ews_employee'] ?? 0)));

// Today on the site's own clock.
$wfo_today = wp_date('Y-m-d');
$wfo_all = $wpdb->get_row("SELECT COUNT(*) AS c, MAX(id) AS last_id FROM {$wfo_p}ews_time_logs", ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wfo_out('attendance', sprintf('events today=%d total=%d last_id=%d',
    (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wfo_p}ews_time_logs WHERE work_date = %s", $wfo_today)), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    (int) ($wfo_all['c'] ?? 0), (int) ($wfo_all['last_id'] ?? 0)));
$wfo_alerts = $wpdb->get_results($wpdb->prepare(
    "SELECT n.user_id, COUNT(*) AS c FROM {$wfo_p}ews_notifications n WHERE n.title = %s AND n.created_at >= %s GROUP BY n.user_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    'Extended Break Alert',
    $wfo_today . ' 00:00:00' // created_at is the site's local time (current_time('mysql'))
), ARRAY_A);
$wfo_to = ['company_admin' => 0, 'administrator' => 0, 'other' => 0];
foreach ((array) $wfo_alerts as $wfo_row) {
    $wfo_user = get_userdata((int) $wfo_row['user_id']);
    $wfo_roles_of = $wfo_user ? (array) $wfo_user->roles : [];
    $wfo_key = in_array('wfo_company_admin', $wfo_roles_of, true) ? 'company_admin' : (in_array('administrator', $wfo_roles_of, true) ? 'administrator' : 'other');
    $wfo_to[$wfo_key] += (int) $wfo_row['c'];
}
$wfo_out('break alerts', sprintf('today to company_admin=%d administrator=%d others=%d', $wfo_to['company_admin'], $wfo_to['administrator'], $wfo_to['other']));
// Both hooks have events with different arguments (the 12-hour tick, 'soon', 'retry', 'at'; one alert per open
// break), which wp_next_scheduled() without arguments misses, so read the whole cron array.
$wfo_ticks = [];
$wfo_breaks = [];
foreach ((array) _get_cron_array() as $wfo_at => $wfo_hooks) {
    foreach ((array) ($wfo_hooks['ews_license_tick'] ?? []) as $wfo_event) {
        $wfo_ticks[] = (int) $wfo_at;
    }
    foreach ((array) ($wfo_hooks['ews_break_manager_escalation'] ?? []) as $wfo_event) {
        $wfo_breaks[] = (int) $wfo_at;
    }
}
$wfo_out('next licence', $wfo_ticks === [] ? 'not scheduled' : gmdate('Y-m-d H:i', min($wfo_ticks)) . ' UTC');
$wfo_out('break alerts due', $wfo_breaks === [] ? 'none' : count($wfo_breaks) . ', first ' . gmdate('Y-m-d H:i', min($wfo_breaks)) . ' UTC');
