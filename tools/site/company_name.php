<?php
/**
 * Run by tools/new_company.sh as the site user, with this file on standard input so the site user need not read it:
 *   wp --path=<site> eval-file - "<company name>" < tools/site/company_name.php
 * Puts the company's name into Workforce One's Appearance settings, so the app and its sign-in page show it from the
 * first day instead of the plugin's built-in brand name. The company admin can change it later in Settings ->
 * Appearance. Prints "company_name=set" or "company_name=skipped" and changes nothing else.
 */

if (!defined('ABSPATH')) {
    exit(1);
}

$wfo_name = isset($args[0]) ? trim(preg_replace('/[[:cntrl:]]+/u', ' ', (string) $args[0]) ?? '') : ''; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- $args is WP-CLI's
if ($wfo_name === '') {
    echo "company_name=skipped\n";
    return;
}
// The Appearance page keeps at most 60 characters (Appearance::config cuts longer names the same way when it reads them).
$wfo_name = function_exists('mb_substr') ? mb_substr($wfo_name, 0, 60, 'UTF-8') : substr($wfo_name, 0, 60); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$wfo_saved = get_option('ews_appearance', []); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$wfo_saved = is_array($wfo_saved) ? $wfo_saved : []; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$wfo_saved['company_name'] = $wfo_name;
update_option('ews_appearance', $wfo_saved, false); // not autoloaded, as the Appearance page saves it
echo "company_name=set\n";
