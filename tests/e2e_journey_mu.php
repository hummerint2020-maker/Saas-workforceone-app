<?php
/**
 * Test only (tests/e2e_journey.py): copied to the test site's mu-plugins and removed by the test; never part of the plugin.
 * The option ews_e2e_jr: fail = the queries whose SQL contains this text cannot be made (no such table); error = the same, refused with another error; lost = the connection is lost before the query with this
 * text (what was written is undone and the query runs on its own, as when wpdb connects again); cut = the same, once and for real: the server closes
 * the connection and wpdb connects again; then = [text, SQL]: right before the query with this text, once, another session writes that SQL (somebody else
 * acts between two steps of this request). Also for wp-cli, where the job runs.
 */
$ews_jr = get_option('ews_e2e_jr');
if (!is_array($ews_jr)) return;
if (!empty($ews_jr['fail'])) add_filter('query', function ($q) use ($ews_jr) { return strpos($q, $ews_jr['fail']) !== false ? "SELECT '" . preg_replace('/[^a-z_]/', '', $ews_jr['fail']) . "' FROM ews_e2e_no_such_table" : $q; });
if (!empty($ews_jr['error'])) add_filter('query', function ($q) use ($ews_jr) { return strpos($q, $ews_jr['error']) !== false ? 'SELECT no_such_column FROM (SELECT 1 a) t' : $q; });
if (!empty($ews_jr['lost'])) add_filter('query', function ($q) use ($ews_jr) {
    if (strpos($q, $ews_jr['lost']) !== false) mysqli_query($GLOBALS['wpdb']->dbh, 'ROLLBACK'); // phpcs:ignore
    return $q;
});
if (!empty($ews_jr['cut'])) add_filter('query', function ($q) use ($ews_jr) {
    static $done = false;
    if (!$done && strpos($q, $ews_jr['cut']) !== false) {
        $done = true;
        @mysqli_query($GLOBALS['wpdb']->dbh, 'KILL ' . mysqli_thread_id($GLOBALS['wpdb']->dbh)); // phpcs:ignore
    }
    return $q;
});
if (!empty($ews_jr['then'])) add_filter('query', function ($q) use ($ews_jr) {
    static $done = false;
    if (!$done && strpos($q, $ews_jr['then'][0]) !== false) {
        $done = true;
        $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $other->query($ews_jr['then'][1]); // phpcs:ignore
        update_option('ews_e2e_jr_then', $other->rows_affected, false);
    }
    return $q;
});
