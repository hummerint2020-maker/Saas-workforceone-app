<?php
/**
 * Test only (tests/e2e_office_days.py): copied to the test site's mu-plugins and removed by the test; never part of the plugin.
 * The option ews_e2e_od: fail = the reads whose SQL contains this text cannot be made; max = the largest run; nonce = answer the current
 * session's nonce of this action.
 */
if (defined('WP_CLI') && WP_CLI) return;
$ews_od = get_option('ews_e2e_od');
if (!is_array($ews_od)) return;
if (!empty($ews_od['fail'])) add_filter('query', function ($q) use ($ews_od) { return strpos($q, $ews_od['fail']) !== false ? 'SELECT * FROM ews_e2e_no_such_table' : $q; });
if (!empty($ews_od['max'])) add_filter('ews_office_days_max', function () use ($ews_od) { return (int) $ews_od['max']; });
if (!empty($ews_od['nonce'])) add_action('template_redirect', function () use ($ews_od) { die('nonce:' . wp_create_nonce($ews_od['nonce'])); }, 0); // phpcs:ignore
