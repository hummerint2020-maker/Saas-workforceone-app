<?php
/**
 * The golden harness's database snapshot (tests/golden/run.py): every ews_* table and the plugin's options, saved to a
 * JSON file and put back exactly, so the old and the new code start from the same data. Works on MySQL and SQLite.
 * Usage: GOLDEN_MODE=save|restore GOLDEN_FILE=/path.json wp eval-file tests/golden/snapshot.php
 */
global $wpdb;
$mode = getenv('GOLDEN_MODE');
$file = getenv('GOLDEN_FILE');
$like = $wpdb->esc_like($wpdb->prefix . 'ews_') . '%';
$tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like));
$optWhere = "option_name LIKE 'ews\\_%' OR option_name LIKE '\\_transient\\_ews%' OR option_name LIKE '\\_transient\\_timeout\\_ews%' OR option_name='cron'";
// The accounts closed because their employee left (3.31.230): a mark beside the user's roles, which is in no ews_* table.
$marked = array_map('intval', get_users(['capability' => 'ews_access_ended', 'fields' => 'ID']));
if ($mode === 'save') {
    // The seeds made people who have left: marked now, so neither side has them to mark on its first request.
    (new EWS_Manager_V31_1())->access_marks_sync();
    $marked = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key=%s AND meta_value LIKE %s", $wpdb->get_blog_prefix() . 'capabilities', '%ews_access_ended%')));
    // A base from before the marks (the SaaS version's 3.32.8): both sides start with nobody marked, as when 3.31.230 itself was compared. Else the new side alone
    // asks one more question at each notification, and 58 traces would have to be excused instead of compared.
    if (!is_file(getenv('GOLDEN_BASE') . '/src/People/AccountAccess.php')) $marked = [];
    $out = ['marked' => $marked, 'tables' => [], 'options' => $wpdb->get_results("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE $optWhere ORDER BY option_name", ARRAY_A)];
    foreach ($tables as $t) $out['tables'][substr($t, strlen($wpdb->prefix))] = $wpdb->get_results("SELECT * FROM `$t`", ARRAY_A);
    file_put_contents($file, wp_json_encode($out));
    echo 'saved ' . count($out['tables']) . " tables\n";
} elseif ($mode === 'restore') {
    $in = json_decode(file_get_contents($file), true);
    foreach ($tables as $t) {
        $short = substr($t, strlen($wpdb->prefix));
        $wpdb->query("TRUNCATE TABLE `$t`");   // the ids start where the snapshot's end, on both sides
        foreach ((array) ($in['tables'][$short] ?? []) as $row) $wpdb->insert($t, $row);
    }
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE $optWhere");
    foreach ($in['options'] as $o) $wpdb->insert($wpdb->options, $o);
    // The snapshot is taken with the new code's schema (a superset of the old one). Mark the schema of the code now linked as done, so
    // neither side runs its schema upgrade (and the defaults it writes) on its first request when a release bumps ews_schema_target().
    $schema = (string) @file_get_contents(WP_PLUGIN_DIR . '/workforce-one/includes/trait-schema.php');
    if (preg_match("/function ews_schema_target\\(\\)\\{\\s*return '([^']+)';/", $schema, $m)) {
        $wpdb->update($wpdb->options, ['option_value' => $m[1]], ['option_name' => 'ews_schema_version']);
    }
    // Which version looked at the accounts is in this option too: the version now linked, or that side alone does it again and asks more at each notification.
    $main = (string) @file_get_contents(WP_PLUGIN_DIR . '/workforce-one/employee-schedule-manager.php');
    if (preg_match("/define\('EWS_VERSION', '([^']+)'\)/", $main, $m)) {
        $wpdb->update($wpdb->options, ['option_value' => $m[1] . ($in['marked'] ? ' +' : '')], ['option_name' => 'ews_access_marked']);
    }
    wp_cache_flush();
    foreach (array_diff($marked, $in['marked']) as $id) (new WP_User($id))->remove_cap('ews_access_ended');   // archived by the other side's actions
    foreach (array_diff($in['marked'], $marked) as $id) (new WP_User($id))->add_cap('ews_access_ended');
    wp_cache_flush();
    echo "restored\n";
}
