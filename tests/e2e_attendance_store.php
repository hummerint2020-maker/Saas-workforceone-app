<?php
/**
 * The Attendance Stores on the real database (3.31.136; docs/tasks/attendance-store.md §6): real tables with their own prefix (so the
 * table-name rules show), dropped at the end, so nothing of the site is touched. Each method's result is compared with what the old
 * inline SQL gave. Run with wp eval-file (CI's MySQL; SQLite works too).
 */
use WorkforceOne\Attendance\Data\CorrectionListFilter;
use WorkforceOne\Attendance\Data\TimeReportFilter;
use WorkforceOne\Attendance\Data\WordPressCorrectionQuery;
use WorkforceOne\Attendance\Data\WordPressCorrectionStore;
use WorkforceOne\Attendance\Data\WordPressAttemptStore;
use WorkforceOne\Attendance\Data\WordPressAutoRuleQuery;
use WorkforceOne\Attendance\Data\WordPressAutoRuleStore;
use WorkforceOne\Attendance\Data\WordPressTimeReportQuery;
use WorkforceOne\Attendance\Data\WordPressBreakStore;
use WorkforceOne\Attendance\Data\WordPressEmployeeLock;
use WorkforceOne\Attendance\Data\WordPressTimeLogStore;

global $wpdb;
$check = static function ($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
    echo "PASS {$message}\n";
};
$prefix = 'att_contract_';
$other = 'att_contract_other_';
$tables = ['ews_time_logs', 'ews_break_sessions', 'ews_auto_attendance_rules', 'ews_signin_attempts', 'ews_employees', 'ews_attendance_corrections', 'ews_departments', 'ews_approval_requests', 'ews_approval_steps'];
foreach ([$prefix, $other] as $px) foreach ($tables as $t) $wpdb->query("DROP TABLE IF EXISTS {$px}{$t}");
register_shutdown_function(function () use ($wpdb, $prefix, $other, $tables) { foreach ([$prefix, $other] as $px) foreach ($tables as $t) $wpdb->query("DROP TABLE IF EXISTS {$px}{$t}"); });
foreach ([$prefix, $other] as $px) {
    $wpdb->query("CREATE TABLE {$px}ews_time_logs (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, employee_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL DEFAULT 0, work_date DATE NOT NULL, event_type VARCHAR(30) NOT NULL, event_at DATETIME NOT NULL, scheduled_status VARCHAR(40) NOT NULL DEFAULT '', ip_address VARCHAR(64) NULL, latitude DECIMAL(10,7) NULL, longitude DECIMAL(10,7) NULL, accuracy DECIMAL(10,2) NULL, location_status VARCHAR(30) NULL, distance_meters DECIMAL(12,2) NULL, created_at DATETIME NULL, source VARCHAR(20) NULL, location_timestamp BIGINT NULL, corrects_id BIGINT UNSIGNED NULL, photo_key VARCHAR(190) NULL, correction_id BIGINT UNSIGNED NULL, PRIMARY KEY (id), KEY employee_date (employee_id,work_date), KEY event_at (event_at))");
    $wpdb->query("CREATE TABLE {$px}ews_signin_attempts (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, employee_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL DEFAULT 0, work_date DATE NOT NULL, event_type VARCHAR(20) NOT NULL, result VARCHAR(20) NOT NULL, reason VARCHAR(40) NOT NULL DEFAULT '', detail VARCHAR(255) NULL, attempted_at DATETIME NOT NULL, phone_time DATETIME NULL, clock_skew INT NULL, time_sure TINYINT(1) NOT NULL DEFAULT 1, reported_at DATETIME NULL, latitude DECIMAL(10,7) NULL, longitude DECIMAL(10,7) NULL, accuracy FLOAT NULL, distance_meters FLOAT NULL, location_status VARCHAR(20) NULL, ip_address VARCHAR(64) NULL, device VARCHAR(190) NULL, source VARCHAR(20) NOT NULL DEFAULT 'app', photo_key VARCHAR(64) NULL, PRIMARY KEY (id))");
    $wpdb->query("CREATE TABLE {$px}ews_employees (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(190) NOT NULL DEFAULT '', domain_name VARCHAR(190) NOT NULL DEFAULT '', wp_user_id BIGINT UNSIGNED NULL, active TINYINT(1) NOT NULL DEFAULT 1, department_id BIGINT UNSIGNED NULL, PRIMARY KEY (id))");
    $wpdb->query("CREATE TABLE {$px}ews_attendance_corrections (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, employee_id BIGINT UNSIGNED NOT NULL, work_date DATE NOT NULL, type VARCHAR(10) NOT NULL, target VARCHAR(10) NULL, sign_in_at DATETIME NULL, sign_out_at DATETIME NULL, old_at DATETIME NULL, reason TEXT NULL, photo_key VARCHAR(64) NULL, photo_name VARCHAR(190) NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending', source VARCHAR(10) NOT NULL DEFAULT 'employee', needs_hr TINYINT(1) NOT NULL DEFAULT 0, above_limit TINYINT(1) NOT NULL DEFAULT 0, earlier TINYINT(1) NOT NULL DEFAULT 0, requested_by BIGINT UNSIGNED NOT NULL DEFAULT 0, requested_at DATETIME NOT NULL, manager_by BIGINT UNSIGNED NULL, manager_at DATETIME NULL, decided_by BIGINT UNSIGNED NULL, decided_at DATETIME NULL, decision_note TEXT NULL, applied_ids VARCHAR(64) NULL, payroll_note VARCHAR(190) NULL, PRIMARY KEY (id))");
    $wpdb->query("CREATE TABLE {$px}ews_departments (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(190) NOT NULL DEFAULT '', active TINYINT(1) NOT NULL DEFAULT 1, PRIMARY KEY (id))");
    $wpdb->query("CREATE TABLE {$px}ews_approval_requests (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, entity_type VARCHAR(40) NOT NULL DEFAULT '', entity_id BIGINT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (id))");
    $wpdb->query("CREATE TABLE {$px}ews_approval_steps (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, approval_request_id BIGINT UNSIGNED NOT NULL DEFAULT 0, step_order INT NOT NULL DEFAULT 1, status VARCHAR(20) NOT NULL DEFAULT 'PENDING', approver_wp_user_id BIGINT UNSIGNED NULL, PRIMARY KEY (id))");
    $wpdb->query("CREATE TABLE {$px}ews_auto_attendance_rules (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, employee_id BIGINT UNSIGNED NOT NULL, recurrence VARCHAR(20) NOT NULL DEFAULT 'one_time', run_date DATE NULL, weekdays VARCHAR(20) NOT NULL DEFAULT '', sign_in_time VARCHAR(5) NULL, sign_out_time VARCHAR(5) NULL, enabled TINYINT(1) NOT NULL DEFAULT 1, created_by BIGINT UNSIGNED NULL, created_at DATETIME NULL, updated_at DATETIME NULL, PRIMARY KEY (id))");
    $wpdb->query("CREATE TABLE {$px}ews_break_sessions (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, employee_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL DEFAULT 0, work_date DATE NOT NULL, start_at DATETIME NOT NULL, end_at DATETIME NULL, actual_minutes INT UNSIGNED NULL, status VARCHAR(20) NOT NULL DEFAULT 'Open', duration_notified TINYINT(1) NOT NULL DEFAULT 0, escalation_notified TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NULL, PRIMARY KEY (id))");
}
$db = clone $wpdb;
$db->prefix = $prefix;
$tl = $prefix . 'ews_time_logs';
$bs = $prefix . 'ews_break_sessions';
$add = static function ($eid, $day, $type, $at, array $more = []) use ($db, $tl) {
    $db->insert($tl, ['employee_id' => $eid, 'work_date' => $day, 'event_type' => $type, 'event_at' => $at] + $more);
    return (int) $db->insert_id;
};
$a = $add(7, '2026-10-29', 'sign_in', '2026-10-29 09:30:00', ['latitude' => 30.1, 'longitude' => 31.2, 'location_timestamp' => 100]);
$b = $add(7, '2026-10-29', 'sign_in', '2026-10-29 08:05:00', ['corrects_id' => $a, 'latitude' => 30.5, 'longitude' => 31.6, 'location_timestamp' => 200]);
$c = $add(7, '2026-10-29', 'sign_out', '2026-10-29 17:00:00');
$d = $add(7, '2026-10-28', 'late_sign_in', '2026-10-28 22:20:00');
$e = $add(8, '2026-10-29', 'sign_in', '2026-10-29 08:00:00');
$S = new WordPressTimeLogStore($db, $tl);

// ---- the live filter: the exact text the old tl_live() gave, and the rows it leaves
$live = " AND NOT EXISTS (SELECT 1 FROM {$tl} tl_cx WHERE tl_cx.corrects_id={$tl}.id)";
$old = $db->get_results($db->prepare("SELECT * FROM {$tl} WHERE employee_id=%d AND work_date=%s" . $live . ' ORDER BY event_at ASC', 7, '2026-10-29'));
$new = $S->liveDay(7, '2026-10-29');
$check($new == $old && count($new) === 2 && $new[0]->id == $b && $new[1]->id == $c, 'liveDay: the same rows as the old SQL, the corrected one hidden, oldest first');
$check($S->liveDay(99, '2026-10-29') === [] && $S->liveDay(7, '2026-01-01') === [], 'liveDay: an array, empty when none');
$check($S->typesOn(7, '2026-10-29') == (array) $db->get_col($db->prepare("SELECT event_type FROM {$tl} WHERE employee_id=%d AND work_date=%s" . $live, 7, '2026-10-29')) && $S->typesOn(7, '2026-10-28') === ['late_sign_in'], 'typesOn: the live event types');
$io = $S->liveInOut(7, '2026-10-29');
$check(count($io) === 2 && $io[0]->event_type === 'sign_in' && $io[1]->event_type === 'sign_out' && !property_exists($io[0], 'id'), 'liveInOut: event type and time only, oldest first');
// 3.31.151: the auto-attendance tick's one read: what liveDay gives for each employee and day, for the three kinds
$key = function ($rows) { $k = array_map(function ($r) { return (int) $r->employee_id . '|' . $r->work_date . '|' . $r->event_type; }, $rows); sort($k); return $k; };
$exp = [];
foreach ([7, 8, 99] as $emp) foreach (['2026-10-29', '2026-10-28'] as $day) foreach ($S->liveDay($emp, $day) as $r) if (in_array($r->event_type, ['sign_in', 'late_sign_in', 'sign_out'], true)) $exp[] = (object) ['employee_id' => $emp, 'work_date' => $day, 'event_type' => $r->event_type];
$check($key($S->liveInOutOn(['2026-10-29', '2026-10-28'], [7, 8, 99])) === $key($exp) && count($exp) === 4, 'liveInOutOn: the live Sign In / Late Sign In / Sign Out of each employee and day, the corrected one hidden');
$check($S->liveInOutOn([], [7]) === [] && $S->liveInOutOn(['2026-10-29'], []) === [] && $S->liveInOutOn(['2026-01-01'], [7]) === [], 'liveInOutOn: nothing asked, nothing found');

// ---- the last device location: newest event with coordinates, raw strings, null when none
$loc = $S->lastDeviceLocation(7);
$check($loc === $db->get_row("SELECT latitude,longitude,location_timestamp FROM {$tl} WHERE employee_id=7 AND latitude IS NOT NULL AND longitude IS NOT NULL ORDER BY event_at DESC LIMIT 1", ARRAY_A) && is_array($loc) && $loc['location_timestamp'] === '100', 'lastDeviceLocation: the old SQL\'s array (newest event_at wins, even a superseded row)');
$check($S->lastDeviceLocation(8) === null && $S->lastDeviceLocation(99) === null, 'lastDeviceLocation: null when there is none');

// ---- the time-log table is the name it was given, whatever the prefix says (the old code fixed it when the plugin object was built)
$fixed = new WordPressTimeLogStore($db, $other . 'ews_time_logs');
$check($fixed->liveDay(7, '2026-10-29') === [], 'time-log table: the given name is used, not the prefix');
$default = new WordPressTimeLogStore($db);
$check(count($default->liveDay(7, '2026-10-29')) === 2, 'time-log table: the prefix\'s when no name is given');

// ---- breaks follow the prefix
$db->insert($bs, ['employee_id' => 7, 'work_date' => '2026-10-29', 'start_at' => '2026-10-29 10:00:00', 'end_at' => '2026-10-29 10:15:00', 'actual_minutes' => 15, 'status' => 'Closed']);
$db->insert($bs, ['employee_id' => 7, 'work_date' => '2026-10-29', 'start_at' => '2026-10-29 12:00:00', 'status' => 'Open']);
$open2 = (int) $db->insert_id;
$db->insert($bs, ['employee_id' => 7, 'work_date' => '2026-10-29', 'start_at' => '2026-10-29 14:00:00', 'status' => 'Open']);
$open3 = (int) $db->insert_id;
$B = new WordPressBreakStore($db);
$rows = $B->sessionsOn(7, '2026-10-29');
$check($rows == (array) $db->get_results($db->prepare("SELECT * FROM {$bs} WHERE employee_id=%d AND work_date=%s ORDER BY id ASC", 7, '2026-10-29')) && count($rows) === 3, 'sessionsOn: the old SQL\'s rows, oldest id first');
$check($B->sessionsOn(8, '2026-10-29') === [], 'sessionsOn: an array, empty when none');
$o = $B->openOn(7, '2026-10-29');
$check(is_object($o) && (int) $o->id === $open3 && $o->status === 'Open', 'openOn: the newest open break');
$check($B->openOn(7, '2026-10-28') === null && $B->openOn(8, '2026-10-29') === null, 'openOn: null when none');
$moved = clone $wpdb;
$moved->prefix = $other;
$check((new WordPressBreakStore($moved))->sessionsOn(7, '2026-10-29') === [], 'break table: built from the prefix it is given (a switched site has its own)');

// ---- the writes (3.31.137): the ids, the failures, the first row, the delete, the photo
$id1 = $S->insert(['employee_id' => 9, 'user_id' => 3, 'work_date' => '2026-10-30', 'event_type' => 'sign_in', 'event_at' => '2026-10-30 08:00:00']);
$check($id1 > 0 && $S->lastInsertId() === $id1 && $S->lastError() === '', 'insert: the new id, the same one lastInsertId gives, no error');
$quiet = $db->suppress_errors(true);
$bad = $S->insert(['employee_id' => 9, 'no_such_column' => 1]);
$db->suppress_errors($quiet);
$check($bad === 0 && $S->lastError() !== '', 'insert: 0 on failure, with the database error');
$id2 = $S->insert(['employee_id' => 9, 'user_id' => 3, 'work_date' => '2026-10-30', 'event_type' => 'late_sign_in', 'event_at' => '2026-10-30 08:00:01']);
$check($S->firstEventId(9, '2026-10-30', ['sign_in', 'late_sign_in']) === $id1 && $S->firstEventId(9, '2026-10-30', ['sign_out']) === 0 && $S->firstEventId(8, '2026-10-30', ['sign_in']) === 0, 'firstEventId: the lowest id of the types, 0 when none');
$S->delete($id2);
$check($S->firstEventId(9, '2026-10-30', ['late_sign_in']) === 0 && $S->lastInsertId() === $id2, 'delete: the row is gone and insert_id is still the last insert');
$S->setPhoto($id1, 'photo-key');
$check($db->get_var("SELECT photo_key FROM {$tl} WHERE id={$id1}") === 'photo-key', 'setPhoto: the key is kept with the row');
$b1 = $B->insert(['employee_id' => 9, 'user_id' => 3, 'work_date' => '2026-10-30', 'start_at' => '2026-10-30 10:00:00', 'status' => 'Open', 'created_at' => '2026-10-30 10:00:00']);
$check($b1 > 0 && $B->firstOpenId(9, '2026-10-30') === $b1 && $B->firstOpenId(8, '2026-10-30') === 0, 'break insert and firstOpenId');
$quiet = $db->suppress_errors(true);
$badBreak = $B->insert(['employee_id' => 9, 'user_id' => 3, 'work_date' => '2026-10-30', 'start_at' => '2026-10-30 10:00:00', 'status' => 'Open', 'created_at' => '2026-10-30 10:00:00', 'no_such_column' => 'x']);
$db->suppress_errors($quiet);
$check($badBreak === 0, 'break insert: 0 on failure');
$check($B->close($b1, '2026-10-30 10:15:00', 15) === true && $B->close($b1, '2026-10-30 10:16:00', 16) === false, 'break close: true once, false when it was no longer open');
$row = $B->byId($b1);
$check($row->status === 'Completed' && $row->actual_minutes === '15' && $B->byId(99999) === null, 'break close: the end, the minutes and the status; byId null for none');
$b2 = $B->insert(['employee_id' => 9, 'user_id' => 3, 'work_date' => '2026-10-30', 'start_at' => '2026-10-30 12:00:00', 'status' => 'Open', 'created_at' => '2026-10-30 12:00:00']);
$B->markReminded($b2);
$B->markEscalated($b2);
$after = $B->byId($b2);
$check($after->duration_notified === '1' && $after->escalation_notified === '1' && $B->byId($b1)->duration_notified === '0', 'markReminded / markEscalated: the flags on that id only');
$B->delete($b2);
$check($B->byId($b2) === null, 'break delete');

// ---- the employee lock: the name carries the site, SQLite has no such lock
$lock = new WordPressEmployeeLock($db);
$sqlite = defined('DB_ENGINE') && DB_ENGINE === 'sqlite';
if ($sqlite) {
    $check($lock->lock(9) === false, 'lock: false on SQLite (the request goes on unlocked)');
} else {
    $check($lock->lock(9, 1) === true && $lock->lock(9, 1) === true, 'lock: held, and held again by the same connection');
    $lock->unlock(9);
    $lock->unlock(9);
    $name = 'wfo_att_' . substr(md5((defined('DB_NAME') ? DB_NAME : '') . '|' . $prefix), 0, 12) . '_9';
    $check($db->get_var($db->prepare('SELECT IS_FREE_LOCK(%s)', $name)) === '1', 'lock: released, under the name wfo_att_<site hash>_<employee id>');
}

// ---- L5c (3.31.138): the automatic events, the bulk Sign Out, the manual records and the rules
$seen = [];
$capture = static function ($q) use (&$seen) { $seen[] = trim(preg_replace('/\s+/', ' ', $q)); return $q; };
add_filter('query', $capture, 1);
$S->firstEventId(11, '2026-10-30', ['sign_out']);
$S->firstEventId(11, '2026-10-30', ['sign_in', 'late_sign_in']);
$S->anyOfKinds(11, '2026-10-30', ['sign_in', 'late_sign_in']);
$S->anyOfKinds(11, '2026-10-30', ['sign_out']);
remove_filter('query', $capture, 1);
$check($seen === [
    "SELECT MIN(id) FROM {$tl} WHERE employee_id=11 AND work_date='2026-10-30' AND event_type IN ('sign_out')",
    "SELECT MIN(id) FROM {$tl} WHERE employee_id=11 AND work_date='2026-10-30' AND event_type IN ('sign_in','late_sign_in')",
    "SELECT id FROM {$tl} WHERE employee_id=11 AND work_date='2026-10-30' AND event_type IN ('sign_in','late_sign_in') LIMIT 1",
    "SELECT id FROM {$tl} WHERE employee_id=11 AND work_date='2026-10-30' AND event_type IN ('sign_out') LIMIT 1",
], 'firstEventId / anyOfKinds: the prepared IN gives the same text as the old literal IN (sign_in,late_sign_in without a space)');
$auto = $S->insertAuto(['employee_id' => 11, 'user_id' => 0, 'work_date' => '2026-10-30', 'event_type' => 'sign_in', 'event_at' => '2026-10-30 09:00:00', 'scheduled_status' => 'Office', 'ip_address' => '', 'latitude' => null, 'longitude' => null, 'accuracy' => null, 'location_status' => 'auto', 'distance_meters' => null, 'created_at' => '2026-10-30 09:00:01', 'source' => 'auto']);
$autoRow = $db->get_row("SELECT * FROM {$tl} WHERE id={$auto}", ARRAY_A);
$check($auto > 0 && $autoRow['latitude'] === null && $autoRow['location_status'] === 'auto' && $autoRow['user_id'] === '0', 'insertAuto: the id, NULL coordinates stay NULL');
$check($S->anyOfKinds(11, '2026-10-30', ['sign_in', 'late_sign_in']) === true && $S->anyOfKinds(11, '2026-10-30', ['sign_out']) === false && $S->anyOfKinds(12, '2026-10-30', ['sign_in']) === false, 'anyOfKinds: any row of the kinds, corrected ones too');
$S->insert(['employee_id' => 12, 'user_id' => 0, 'work_date' => '2026-10-30', 'event_type' => 'sign_in', 'event_at' => '2026-10-30 08:00:00']);
$sin12 = $S->lastInsertId();
$S->insert(['employee_id' => 12, 'user_id' => 0, 'work_date' => '2026-10-30', 'event_type' => 'sign_in', 'event_at' => '2026-10-30 08:30:00', 'corrects_id' => $sin12]);
$sin12b = $S->lastInsertId();
$S->insert(['employee_id' => 13, 'user_id' => 0, 'work_date' => '2026-10-30', 'event_type' => 'sign_in', 'event_at' => '2026-10-30 08:00:00']);
$sin13 = $S->lastInsertId();
$S->insert(['employee_id' => 13, 'user_id' => 0, 'work_date' => '2026-10-30', 'event_type' => 'sign_out', 'event_at' => '2026-10-30 16:00:00']);
$open = $S->openSignInsOn('2026-10-30');
$byEmp = [];
foreach ($open as $o) $byEmp[(int) $o->employee_id] = (int) $o->sign_in_id;
$check($byEmp[11] === $auto && $byEmp[12] === $sin12b && !isset($byEmp[13]) && $byEmp[9] === $id1, 'openSignInsOn: the newest live Sign In of anyone without a Sign Out; a replaced row is not it');
$check($S->byId($sin13)->employee_id === '13' && $S->byId(999999) === null, 'byId: the whole row, null for none');
$check($S->signOutIdOn(13, '2026-10-30') > 0 && $S->signOutIdOn(11, '2026-10-30') === 0, 'signOutIdOn: the id, 0 for none');
$ie = $S->idEmployee($sin13);
$check($ie->employee_id === '13' && !property_exists($ie, 'event_type') && $S->idEmployee(999999) === null, 'idEmployee: id and employee only, null for none');
$others = $S->othersOn(12, '2026-10-30', $sin12b);
$check(count($others) === 0, 'othersOn: without the row itself, and the replaced row is hidden');
$others13 = $S->othersOn(13, '2026-10-30', $sin13);
$check(count($others13) === 1 && $others13[0]->event_type === 'sign_out' && !property_exists($others13[0], 'id'), 'othersOn: event type and time of the others');
$check($S->update($sin13, ['event_at' => '2026-10-30 08:15:00', 'scheduled_status' => 'WFH', 'latitude' => null]) === true && $db->get_var("SELECT event_at FROM {$tl} WHERE id={$sin13}") === '2026-10-30 08:15:00', 'update: the given columns, no formats');
$quiet = $db->suppress_errors(true);
$bad = $S->update($sin13, ['no_such_column' => 1]);
$db->suppress_errors($quiet);
$check($bad === false, 'update: false only on a database error');
$check($S->deleteDay(13, '2026-10-30') === 2 && $S->deleteDay(13, '2026-10-30') === 0, 'deleteDay: the number of rows, 0 the second time');
$bb1 = $B->insert(['employee_id' => 14, 'user_id' => 0, 'work_date' => '2026-10-30', 'start_at' => '2026-10-30 10:00:00', 'status' => 'Open', 'created_at' => '2026-10-30 10:00:00']);
$bb2 = $B->insert(['employee_id' => 14, 'user_id' => 0, 'work_date' => '2026-10-30', 'start_at' => '2026-10-30 12:00:00', 'status' => 'Open', 'created_at' => '2026-10-30 12:00:00']);
$check($B->idsOn(14, '2026-10-30') === [(string) $bb1, (string) $bb2] && $B->idsOn(15, '2026-10-30') === [] && $B->deleteDay(14, '2026-10-30') === 2 && $B->deleteDay(14, '2026-10-30') === 0, 'breaks: idsOn and deleteDay');

$rt = $prefix . 'ews_auto_attendance_rules';
$R = new WordPressAutoRuleStore($db);
$r1 = $R->insert(['employee_id' => 1, 'recurrence' => 'one_time', 'run_date' => '2026-10-30', 'weekdays' => '', 'sign_in_time' => '09:00', 'sign_out_time' => null, 'enabled' => 1, 'created_by' => 3, 'created_at' => '2026-10-30 08:00:00', 'updated_at' => '2026-10-30 08:00:00']);
$r2 = $R->insert(['employee_id' => 2, 'recurrence' => 'weekly', 'run_date' => null, 'weekdays' => '1,2', 'sign_in_time' => '09:00', 'sign_out_time' => '17:00', 'enabled' => 1, 'created_by' => 3, 'created_at' => '2026-10-30 08:00:00', 'updated_at' => '2026-10-30 08:00:00']);
$r3 = $R->insert(['employee_id' => 3, 'recurrence' => 'one_time', 'run_date' => '2026-10-20', 'weekdays' => '', 'sign_in_time' => '09:00', 'sign_out_time' => null, 'enabled' => 1, 'created_by' => 3, 'created_at' => '2026-10-30 08:00:00', 'updated_at' => '2026-10-30 08:00:00']);
$r4 = $R->insert(['employee_id' => 4, 'recurrence' => 'weekly', 'run_date' => null, 'weekdays' => '1', 'sign_in_time' => '09:00', 'sign_out_time' => null, 'enabled' => 0, 'created_by' => 3, 'created_at' => '2026-10-30 08:00:00', 'updated_at' => '2026-10-30 08:00:00']);
$due = array_map(function ($r) { return (int) $r->id; }, $R->dueRules('2026-10-30', '2026-10-29'));
$check($r1 > 0 && $due === [$r1, $r2], 'dueRules: enabled weekly rules and one-time rules of today or yesterday, lowest id first');
$R->disable($r1, '2026-10-30 09:05:00');
$check($R->enabledOf($r1)->enabled === '0' && $R->enabledOf(999999) === null, 'disable and enabledOf');
$R->setEnabled($r1, 1, '2026-10-30 09:06:00');
$check($R->enabledOf($r1)->enabled === '1' && $db->get_var("SELECT updated_at FROM {$rt} WHERE id={$r1}") === '2026-10-30 09:06:00', 'setEnabled: the flag and the time');
$check($R->update($r2, ['sign_out_time' => '18:00']) === true && $R->update(999999, ['sign_out_time' => '18:00']) === true, 'update: true even when no row changed (only an error is false)');
$quiet = $db->suppress_errors(true);
$badRule = $R->insert(['employee_id' => 1, 'no_such_column' => 1]);
$db->suppress_errors($quiet);
$check($badRule === 0 && $R->lastError() !== '', 'insert: 0 on failure with the database error');
$check($R->remove($r3) === 1 && $R->remove($r3) === 0, 'remove: 1 then 0');
$other_px = clone $wpdb;
$other_px->prefix = $other;
$check((new WordPressAutoRuleStore($other_px))->dueRules('2026-10-30', '2026-10-29') === [], 'rules table: built from the prefix it is given');
// ---- L5d (3.31.139): the sign-in attempts, the time-log reads of the evidence, the Sign In / Out report's read model and the rules page's list
$at = $prefix . 'ews_signin_attempts';
$em = $prefix . 'ews_employees';
$AT = new WordPressAttemptStore($db);
$seen = [];
add_filter('query', $capture, 1);
$AT->exists();
$AT->refusalsOn(7, '2026-10-30');
$AT->typeBetween(7, 'sign_in', '2026-10-30 08:00:00', '2026-10-30 09:00:00');
$AT->notReachedSince(7, '2026-10-30 00:00:00');
$AT->photoOf(5);
$AT->day(7, '2026-10-30');
$AT->photoKeysBefore('2026-09-01 00:00:00', '2026-10-01 00:00:00');
$AT->clearPhotosBefore('2026-10-01 00:00:00');
$AT->deleteBefore('2026-09-01 00:00:00');
$S->kindsBetween(7, ['sign_in', 'late_sign_in'], '2026-10-30 08:00:00', '2026-10-30 09:00:00');
$S->kindsBetween(7, ['sign_out'], '2026-10-30 08:00:00', '2026-10-30 09:00:00');
$S->photoOf(5);
$S->allOn(7, '2026-10-30');
$S->photoKeysBefore('2026-10-01 00:00:00');
$S->clearPhotosBefore('2026-10-01 00:00:00');
$S->find(5);
remove_filter('query', $capture, 1);
$check($seen === [
    "SHOW TABLES LIKE '{$at}'",
    "SELECT COUNT(*) FROM {$at} WHERE employee_id=7 AND work_date='2026-10-30' AND result IN ('refused','face_failed','not_reached')",
    "SELECT id FROM {$at} WHERE employee_id=7 AND event_type='sign_in' AND attempted_at BETWEEN '2026-10-30 08:00:00' AND '2026-10-30 09:00:00' LIMIT 1",
    "SELECT COUNT(*) FROM {$at} WHERE employee_id=7 AND result='not_reached' AND reported_at>='2026-10-30 00:00:00'",
    "SELECT employee_id,photo_key,attempted_at at FROM {$at} WHERE id=5",
    "SELECT * FROM {$at} WHERE employee_id=7 AND work_date='2026-10-30'",
    "SELECT photo_key FROM {$at} WHERE photo_key IS NOT NULL AND (attempted_at<'2026-09-01 00:00:00' OR attempted_at<'2026-10-01 00:00:00')",
    "UPDATE {$at} SET photo_key=NULL WHERE photo_key IS NOT NULL AND attempted_at<'2026-10-01 00:00:00'",
    "DELETE FROM {$at} WHERE attempted_at<'2026-09-01 00:00:00'",
    "SELECT id FROM {$tl} WHERE employee_id=7 AND event_type IN ('sign_in','late_sign_in') AND event_at BETWEEN '2026-10-30 08:00:00' AND '2026-10-30 09:00:00' LIMIT 1",
    "SELECT id FROM {$tl} WHERE employee_id=7 AND event_type IN ('sign_out') AND event_at BETWEEN '2026-10-30 08:00:00' AND '2026-10-30 09:00:00' LIMIT 1",
    "SELECT employee_id,photo_key,event_at at FROM {$tl} WHERE id=5",
    "SELECT * FROM {$tl} WHERE employee_id=7 AND work_date='2026-10-30'",
    "SELECT photo_key FROM {$tl} WHERE photo_key IS NOT NULL AND event_at<'2026-10-01 00:00:00'",
    "UPDATE {$tl} SET photo_key=NULL WHERE photo_key IS NOT NULL AND event_at<'2026-10-01 00:00:00'",
    "SELECT * FROM {$tl} WHERE id=5",
], 'attempts and the evidence reads of the time logs: the exact text of the old inline SQL');
$check($AT->exists() === true && (new WordPressAttemptStore((function () use ($wpdb) { $x = clone $wpdb; $x->prefix = 'att_contract_nope_'; return $x; })()))->exists() === false, 'attempts: exists() by the prefix it is given');
$quiet = $db->suppress_errors(true);
$AT->insert(['employee_id' => 7, 'no_such_column' => 1]);
$db->suppress_errors($quiet);
$a1 = $AT->insert(['employee_id' => 21, 'user_id' => 0, 'work_date' => '2026-11-02', 'event_type' => 'sign_in', 'result' => 'refused', 'reason' => 'too_early', 'attempted_at' => '2026-11-02 07:00:00', 'ip_address' => '10.0.0.1', 'device' => 'Pixel', 'source' => 'app']);
$a2 = $AT->insert(['employee_id' => 22, 'user_id' => 0, 'work_date' => '2026-11-02', 'event_type' => 'face', 'result' => 'face_failed', 'reason' => 'face_mismatch', 'attempted_at' => '2026-11-02 08:00:00', 'photo_key' => str_repeat('a', 32) . '.jpg', 'ip_address' => '', 'device' => '']);
$a3 = $AT->insert(['employee_id' => 22, 'user_id' => 0, 'work_date' => '2026-11-02', 'event_type' => 'face', 'result' => 'face_ok', 'reason' => 'face_ok', 'attempted_at' => '2026-11-02 08:05:00', 'ip_address' => '', 'device' => '']);
$a4 = $AT->insert(['employee_id' => 22, 'user_id' => 0, 'work_date' => '2026-11-01', 'event_type' => 'sign_out', 'result' => 'not_reached', 'reason' => 'no_network', 'attempted_at' => '2026-11-01 17:00:00', 'reported_at' => '2026-11-02 09:00:00', 'phone_time' => null, 'clock_skew' => 0, 'time_sure' => 0, 'latitude' => null, 'ip_address' => '', 'device' => '']);
$row = $db->get_row("SELECT * FROM {$at} WHERE id={$a1}", ARRAY_A);
$check($a1 > 0 && $row['latitude'] === null && $row['photo_key'] === null && $row['detail'] === null && $row['time_sure'] === '1', 'attempts insert: the id; what was not given stays NULL or its default');
$check($AT->refusalsOn(22, '2026-11-02') === 1 && $AT->refusalsOn(22, '2026-11-01') === 1 && $AT->refusalsOn(21, '2026-11-02') === 1 && $AT->refusalsOn(99, '2026-11-02') === 0, 'refusalsOn: refused, face failed and unsent count; a matched face check does not');
$check($AT->typeBetween(21, 'sign_in', '2026-11-02 06:50:00', '2026-11-02 07:10:00') === true && $AT->typeBetween(21, 'sign_out', '2026-11-02 06:50:00', '2026-11-02 07:10:00') === false && $AT->typeBetween(21, 'sign_in', '2026-11-02 07:01:00', '2026-11-02 07:10:00') === false, 'typeBetween');
$check($AT->notReachedSince(22, '2026-11-02 00:00:00') === 1 && $AT->notReachedSince(22, '2026-11-03 00:00:00') === 0, 'notReachedSince: by the time it was reported');
$check($AT->photoOf($a2)->photo_key === str_repeat('a', 32) . '.jpg' && $AT->photoOf($a2)->at === '2026-11-02 08:00:00' && (int) $AT->photoOf($a2)->employee_id === 22 && $AT->photoOf(999999) === null, 'photoOf: employee, key and time; null when none');
$check(count($AT->day(22, '2026-11-02')) === 2 && $AT->day(22, '2026-11-03') === [], 'day: every attempt of the day, an array');
$check($AT->photoKeysBefore('2026-11-01 00:00:00', '2026-11-03 00:00:00') === [str_repeat('a', 32) . '.jpg'] && $AT->photoKeysBefore('2026-11-01 00:00:00', '2026-11-01 00:00:00') === [], 'photoKeysBefore: the keys older than either time');
$AT->clearPhotosBefore('2026-11-03 00:00:00');
$check($AT->photoOf($a2)->photo_key === null, 'clearPhotosBefore: the key is cleared, the row stays');
$gone = $AT->insert(['employee_id' => 30, 'user_id' => 0, 'work_date' => '2026-10-01', 'event_type' => 'sign_in', 'result' => 'refused', 'reason' => 'too_late', 'attempted_at' => '2026-10-01 08:00:00', 'ip_address' => '', 'device' => '']);
$check($AT->photoOf($gone) !== null, 'attempts: an old row to delete');
$AT->deleteBefore('2026-10-15 00:00:00');
$check($AT->photoOf($gone) === null && $AT->photoOf($a2) !== null, 'deleteBefore: older rows go, newer stay');

// the time-log reads (the photo key an earlier check left is cleared first)
$db->query("UPDATE {$tl} SET photo_key=NULL");
$l1 = $add(21, '2026-11-02', 'sign_in', '2026-11-02 08:00:00', ['photo_key' => str_repeat('b', 32) . '.jpg', 'source' => 'app']);
$l2 = $add(22, '2026-11-02', 'sign_in', '2026-11-02 08:10:00');
$l3 = $add(22, '2026-11-02', 'sign_in', '2026-11-02 08:30:00', ['corrects_id' => $l2, 'correction_id' => 9, 'source' => 'correction']);
$check($S->kindsBetween(21, ['sign_in', 'late_sign_in'], '2026-11-02 07:50:00', '2026-11-02 08:10:00') === true && $S->kindsBetween(21, ['sign_out'], '2026-11-02 07:50:00', '2026-11-02 08:10:00') === false && $S->kindsBetween(22, ['sign_in'], '2026-11-02 08:05:00', '2026-11-02 08:15:00') === true, 'kindsBetween: any row of the kinds in the window, a corrected one too');
$check($S->photoOf($l1)->photo_key === str_repeat('b', 32) . '.jpg' && $S->photoOf($l1)->at === '2026-11-02 08:00:00' && $S->photoOf(999999) === null, 'photoOf (time logs)');
$check(count($S->allOn(22, '2026-11-02')) === 2 && $S->allOn(22, '2026-11-09') === [], 'allOn: every row of the day, corrected ones too');
$check($S->photoKeysBefore('2026-11-03 00:00:00') === [str_repeat('b', 32) . '.jpg'] && $S->photoKeysBefore('2026-11-02 00:00:00') === [], 'photoKeysBefore (time logs)');
$S->clearPhotosBefore('2026-11-03 00:00:00');
$check($S->photoOf($l1)->photo_key === null && $S->find($l1)->id == $l1 && $S->find(999999) === null, 'clearPhotosBefore (time logs) and find');

// the Sign In / Out report's read model
$db->insert($em, ['id' => 21, 'name' => 'Omar One', 'domain_name' => 'omar1', 'active' => 1, 'department_id' => 5]);
$db->insert($em, ['id' => 22, 'name' => 'Lina Two', 'domain_name' => 'lina2', 'active' => 1, 'department_id' => 6]);
$db->insert($em, ['id' => 23, 'name' => 'Old Three', 'domain_name' => 'old3', 'active' => 0, 'department_id' => 5]);
$Q = new WordPressTimeReportQuery($db, $tl, $em);
$seen = [];
add_filter('query', $capture, 1);
$Q->count(new TimeReportFilter('2026-10-29', '2026-10-30', '', 'both', true, null));
$Q->count(new TimeReportFilter('2026-10-29', '2026-10-30', '', 'recorded', false, 5));
$Q->pageKeys(new TimeReportFilter('2026-10-29', '2026-10-30', '', 'refused', true, 0), 100, 200);
$Q->refusedTotal(new TimeReportFilter('2026-10-29', '2026-10-30', '', 'both', true, null));
$Q->refusedBy(new TimeReportFilter('2026-10-29', '2026-10-30', '', 'both', true, 5));
$Q->employees(23, 5);
$Q->csv('2026-10-29', '2026-10-30', null);
$Q->csvDayCounts('2026-10-29', '2026-10-30', null);
$Q->csvDayCounts('2026-10-29', '2026-10-30', 5);
remove_filter('query', $capture, 1);
$lj = "FROM {$tl} l LEFT JOIN {$em} e ON e.id=l.employee_id";
$aj = "FROM {$at} a LEFT JOIN {$em} e ON e.id=a.employee_id";
$check($seen === [
    "SELECT COUNT(*) FROM (SELECT 'log' kind,l.id id,l.work_date d,l.event_at t {$lj} WHERE l.work_date BETWEEN '2026-10-29' AND '2026-10-30' UNION ALL SELECT 'attempt' kind,a.id id,a.work_date d,a.attempted_at t {$aj} WHERE a.work_date BETWEEN '2026-10-29' AND '2026-10-30' AND a.result<>'face_ok') x",
    "SELECT COUNT(*) FROM (SELECT 'log' kind,l.id id,l.work_date d,l.event_at t {$lj} WHERE l.work_date BETWEEN '2026-10-29' AND '2026-10-30' AND e.department_id=5) x",
    "SELECT kind,id FROM (SELECT 'attempt' kind,a.id id,a.work_date d,a.attempted_at t {$aj} WHERE a.work_date BETWEEN '2026-10-29' AND '2026-10-30' AND a.result<>'face_ok' AND 1=0) x ORDER BY d DESC,t DESC,id DESC LIMIT 100 OFFSET 200",
    "SELECT COUNT(*) FROM {$at} a LEFT JOIN {$em} e ON e.id=a.employee_id WHERE a.work_date BETWEEN '2026-10-29' AND '2026-10-30' AND a.result<>'face_ok' AND a.result IN ('refused','face_failed','not_reached')",
    "SELECT a.employee_id,e.name,COUNT(*) n FROM {$at} a LEFT JOIN {$em} e ON e.id=a.employee_id WHERE a.work_date BETWEEN '2026-10-29' AND '2026-10-30' AND a.result<>'face_ok' AND e.department_id=5 AND a.result IN ('refused','face_failed','not_reached') GROUP BY a.employee_id,e.name ORDER BY n DESC,e.name ASC LIMIT 6",
    "SELECT e.id,e.name,e.domain_name FROM {$em} e WHERE (e.active=1 OR e.id=23) AND e.department_id=5 ORDER BY e.name ASC",
    "SELECT l.*,e.name,e.domain_name,(SELECT MIN(c.correction_id) FROM {$tl} c WHERE c.corrects_id=l.id) replaced_by {$lj} WHERE l.work_date BETWEEN '2026-10-29' AND '2026-10-30' ORDER BY l.work_date ASC,e.name ASC,l.event_at ASC",
    "SELECT l.work_date d,COUNT(*) n FROM {$tl} l WHERE l.work_date BETWEEN '2026-10-29' AND '2026-10-30' GROUP BY l.work_date ORDER BY l.work_date ASC",
    "SELECT l.work_date d,COUNT(*) n {$lj} WHERE l.work_date BETWEEN '2026-10-29' AND '2026-10-30' AND e.department_id=5 GROUP BY l.work_date ORDER BY l.work_date ASC",
], 'report read model: the exact text of the old inline SQL (union, scope, paging, summary, picker, CSV)');
$day = '2026-11-02';
$F = function ($show, $search = '', $scope = null, $attempts = true) use ($day) { return new TimeReportFilter($day, $day, $search, $show, $attempts, $scope); };
$check($Q->count($F('both')) === 5 && $Q->count($F('recorded')) === 3 && $Q->count($F('refused')) === 2 && $Q->count($F('recorded', '', null, false)) === 3, 'report count: records, refusals (a matched face check is not one) and both');
$check($Q->count($F('both', 'lina')) === 3 && $Q->count($F('both', 'omar1')) === 2 && $Q->count($F('both', '', 5)) === 2 && $Q->count($F('both', '', 6)) === 3 && $Q->count($F('both', '', 0)) === 0 && $Q->count($F('both', 'no one')) === 0, 'report count: a search by name or domain, a department, nobody');
$keys = array_map(function ($k) { return $k->kind . $k->id; }, $Q->pageKeys($F('both'), 100, 0));
$check($keys === ['log' . $l3, 'log' . $l2, 'log' . $l1, 'attempt' . $a2, 'attempt' . $a1], 'report page: newest first (day, time, then the larger id: the record before the attempt at 08:00)');
$check(count($Q->pageKeys($F('both'), 2, 0)) === 2 && count($Q->pageKeys($F('both'), 2, 4)) === 1 && $Q->pageKeys($F('both'), 2, 10) === [], 'report page: the page size and the offset');
$rows = $Q->logRows([$l1, $l2]);
$ks = array_keys($rows);
sort($ks);
$check($ks === [$l1, $l2] && $rows[$l1]->name === 'Omar One' && (int) $rows[$l2]->replaced_by === 9 && $rows[$l1]->replaced_by === null, 'logRows: by id, with the employee and the correction that replaced it');
$ar = $Q->attemptRows([$a1, $a2]);
$check(isset($ar[$a1], $ar[$a2]) && $ar[$a2]->name === 'Lina Two' && $ar[$a1]->domain_name === 'omar1', 'attemptRows: by id, with the employee');
$by = $Q->refusedBy($F('both'));
$check(count($by) === 2 && $Q->refusedTotal($F('both')) === 2 && (int) $by[0]->n === 1, 'refusedBy / refusedTotal: refused, face failed and unsent in the period');
$ids = array_map(function ($e) { return (int) $e->id; }, $Q->employees(0, null));
$check(in_array(21, $ids, true) && in_array(22, $ids, true) && !in_array(23, $ids, true), 'employees: the active ones');
$check(array_map(function ($e) { return (int) $e->id; }, $Q->employees(23, 5)) === [23, 21] && array_map(function ($e) { return (int) $e->id; }, $Q->employees(0, 6)) === [22] && $Q->employees(0, 0) === [], 'employees: the one asked for too, by department, nobody');
$csv = $Q->csv($day, $day, 5);
$check(count($csv) === 1 && $csv[0]->name === 'Omar One' && count($Q->csv($day, $day, null)) === 3 && $Q->csv($day, $day, 0) === [], 'csv: the records of the period in scope with the employee');
$check($Q->csvDayCounts($day, $day, null) === [$day => 3] && $Q->csvDayCounts($day, $day, 5) === [$day => 1] && $Q->csvDayCounts($day, $day, 0) === [] && $Q->csvDayCounts('2001-01-01', '2001-01-02', null) === [], 'csvDayCounts: per day, as many as csv() returns, in scope; nobody; an empty period (3.31.149)');

// the rules page's list
$rq = new WordPressAutoRuleQuery($db, $em);
$ra = $R->insert(['employee_id' => 21, 'recurrence' => 'weekly', 'run_date' => null, 'weekdays' => '1', 'sign_in_time' => '09:00', 'sign_out_time' => null, 'enabled' => 0, 'created_by' => 3, 'created_at' => '2026-10-30 08:00:00']);
$rb = $R->insert(['employee_id' => 22, 'recurrence' => 'weekly', 'run_date' => null, 'weekdays' => '2', 'sign_in_time' => '09:00', 'sign_out_time' => null, 'enabled' => 1, 'created_by' => 3, 'created_at' => '2026-10-30 08:00:00']);
$rc = $R->insert(['employee_id' => 999, 'recurrence' => 'weekly', 'run_date' => null, 'weekdays' => '3', 'sign_in_time' => '09:00', 'sign_out_time' => null, 'enabled' => 1, 'created_by' => 3, 'created_at' => '2026-10-30 08:00:00']);
$list = $rq->listWithNames();
$mine = array_values(array_filter($list, function ($r) use ($ra, $rb, $rc) { return in_array((int) $r->id, [$ra, $rb, $rc], true); }));
$check(count($mine) === 2 && (int) $mine[0]->id === $rb && (int) $mine[1]->id === $ra && $mine[0]->name === 'Lina Two' && $mine[1]->domain_name === 'omar1', 'rules list: switched-on first, then newest; a rule of an employee that is gone is not listed');
$own = function (?int $d) use ($rq, $ra, $rb) { return array_map(function ($r) { return (int) $r->id; }, array_values(array_filter($rq->listWithNames($d), function ($r) use ($ra, $rb) { return in_array((int) $r->id, [$ra, $rb], true); }))); };
$check($own(5) === [$ra] && $own(6) === [$rb] && $rq->listWithNames(0) === [] && property_exists($mine[0], 'wp_user_id'), 'rules list: by department, nobody, and whose they are (3.31.232)');
$check($R->find($ra)->employee_id === '21' && $R->find(999999) === null, 'AutoRuleStore::find');
// ---- L5e1 (3.31.140): the correction requests, the correction pages' read model and the day reads of the time logs
$ct = $prefix . 'ews_attendance_corrections';
$dt = $prefix . 'ews_departments';
$CS = new WordPressCorrectionStore($db);
$CQ = new WordPressCorrectionQuery($db, $em);
$seen = [];
add_filter('query', $capture, 1);
$S->dayEvents(7, '2026-10-29');
$S->withSuperseded(7, '2026-10-29');
$S->lastLocated(7, '2026-10-29');
$S->firstWorkDate(7);
$CS->monthCount(7, '2026-10-01', '2026-10-31');
$CS->pendingForDay(7, '2026-10-29');
$CS->recentFor(7, '2026-10-20', '2026-10-29');
$CS->latestFor(7, 30);
$CS->myRequests(7, 20);
$CS->tableExists();
$CS->openForHub();
$CQ->get(5);
$CQ->toDecideByApprover(9);
$CQ->toDecideOpen();
$CQ->toDecideHr();
$CQ->departments();
$CQ->report('2026-10-01', '2026-10-31', 0);
$CQ->report('2026-10-01', '2026-10-31', 5);
$CQ->export('2026-10-01', '2026-10-31', 0);
remove_filter('query', $capture, 1);
$ar = $prefix . 'ews_approval_requests';
$as = $prefix . 'ews_approval_steps';
$check($seen === [
    "SELECT * FROM {$tl} WHERE employee_id=7 AND work_date='2026-10-29' AND event_type IN ('sign_in','late_sign_in','sign_out') AND NOT EXISTS (SELECT 1 FROM {$tl} tl_cx WHERE tl_cx.corrects_id={$tl}.id) ORDER BY event_at ASC,id ASC",
    "SELECT l.*,(SELECT COUNT(*) FROM {$tl} s WHERE s.corrects_id=l.id) superseded FROM {$tl} l WHERE l.employee_id=7 AND l.work_date='2026-10-29' ORDER BY l.event_at ASC,l.id ASC",
    "SELECT event_at,location_status,distance_meters FROM {$tl} WHERE employee_id=7 AND work_date='2026-10-29' AND latitude IS NOT NULL ORDER BY event_at DESC LIMIT 1",
    "SELECT MIN(work_date) FROM {$tl} WHERE employee_id=7",
    "SELECT COUNT(*) FROM {$ct} WHERE employee_id=7 AND source='employee' AND status IN ('pending','pending_hr','approved') AND work_date BETWEEN '2026-10-01' AND '2026-10-31'",
    "SELECT * FROM {$ct} WHERE employee_id=7 AND work_date='2026-10-29' AND status IN ('pending','pending_hr') ORDER BY id DESC LIMIT 1",
    "SELECT * FROM {$ct} WHERE employee_id=7 AND work_date BETWEEN '2026-10-20' AND '2026-10-29' ORDER BY id ASC",
    "SELECT * FROM {$ct} WHERE employee_id=7 ORDER BY requested_at DESC LIMIT 30",
    "SELECT * FROM {$ct} WHERE employee_id=7 AND source='employee' ORDER BY requested_at DESC,id DESC LIMIT 20",
    "SHOW TABLES LIKE '{$ct}'",
    "SELECT c.* FROM {$ct} c WHERE c.status IN ('pending','pending_hr') ORDER BY c.requested_at ASC",
    "SELECT c.*,e.name employee_name,e.wp_user_id employee_user_id,e.department_id FROM {$ct} c LEFT JOIN {$em} e ON e.id=c.employee_id WHERE c.id=5",
    "SELECT c.*,e.name employee_name,e.wp_user_id employee_user_id,e.department_id,ars.step_order FROM {$ct} c INNER JOIN {$em} e ON e.id=c.employee_id INNER JOIN {$ar} ar ON ar.entity_type='attendance_correction' AND ar.entity_id=c.id INNER JOIN {$as} ars ON ars.approval_request_id=ar.id AND ars.status='PENDING' WHERE c.status='pending' AND ars.approver_wp_user_id=9 ORDER BY c.requested_at ASC LIMIT 100",
    "SELECT c.*,e.name employee_name,e.wp_user_id employee_user_id,e.department_id FROM {$ct} c INNER JOIN {$em} e ON e.id=c.employee_id WHERE c.status='pending' ORDER BY c.requested_at ASC LIMIT 200",
    "SELECT c.*,e.name employee_name,e.wp_user_id employee_user_id,e.department_id FROM {$ct} c INNER JOIN {$em} e ON e.id=c.employee_id WHERE c.status='pending_hr' ORDER BY c.requested_at ASC LIMIT 200",
    "SELECT id,name FROM {$dt} WHERE active=1 ORDER BY name ASC",
    "SELECT c.employee_id,c.type,c.status,e.name,COALESCE(d.name,'') dept FROM {$ct} c LEFT JOIN {$em} e ON e.id=c.employee_id LEFT JOIN {$dt} d ON d.id=e.department_id WHERE c.work_date BETWEEN '2026-10-01' AND '2026-10-31'",
    "SELECT c.employee_id,c.type,c.status,e.name,COALESCE(d.name,'') dept FROM {$ct} c LEFT JOIN {$em} e ON e.id=c.employee_id LEFT JOIN {$dt} d ON d.id=e.department_id WHERE c.work_date BETWEEN '2026-10-01' AND '2026-10-31' AND e.department_id=5",
    "SELECT c.*,e.name employee_name,COALESCE(d.name,'') dept,u.display_name decided_name FROM {$ct} c LEFT JOIN {$em} e ON e.id=c.employee_id LEFT JOIN {$dt} d ON d.id=e.department_id LEFT JOIN {$db->users} u ON u.ID=c.decided_by WHERE c.work_date BETWEEN '2026-10-01' AND '2026-10-31' ORDER BY c.work_date ASC,e.name ASC",
], 'correction requests, the correction pages\' read model and the day reads: the exact text of the old inline SQL');

// the data: employees 21 (dept 5) and 22 (dept 6) from above; days of November 2026
$db->insert($dt, ['id' => 5, 'name' => 'Ops', 'active' => 1]);
$db->insert($dt, ['id' => 6, 'name' => 'Sales', 'active' => 1]);
$db->insert($dt, ['id' => 7, 'name' => 'Old', 'active' => 0]);
$cx = static function ($eid, $day, $type, $status, $at, array $more = []) use ($db, $ct) {
    $db->insert($ct, ['employee_id' => $eid, 'work_date' => $day, 'type' => $type, 'status' => $status, 'requested_at' => $at, 'requested_by' => 1] + $more);
    return (int) $db->insert_id;
};
$k1 = $cx(21, '2026-11-03', 'out', 'pending', '2026-11-03 18:00:00');
$k2 = $cx(21, '2026-11-04', 'in', 'approved', '2026-11-04 09:00:00', ['decided_by' => 1]);
$k3 = $cx(22, '2026-11-03', 'out', 'pending_hr', '2026-11-03 18:30:00');
$k4 = $cx(22, '2026-11-05', 'day', 'rejected', '2026-11-05 10:00:00', ['source' => 'hr']);
$k5 = $cx(21, '2026-11-06', 'out', 'cancelled', '2026-11-06 10:00:00');
$check($CS->monthCount(21, '2026-11-01', '2026-11-30') === 2 && $CS->monthCount(22, '2026-11-01', '2026-11-30') === 1 && $CS->monthCount(21, '2026-10-01', '2026-10-31') === 0, 'monthCount: employee requests that wait or were approved, in the month; HR\'s and cancelled ones do not count');
$check((int) $CS->pendingForDay(21, '2026-11-03')->id === $k1 && $CS->pendingForDay(21, '2026-11-04') === null && (int) $CS->pendingForDay(22, '2026-11-03')->id === $k3, 'pendingForDay: the request that still waits, pending or pending_hr, null when none');
$check(array_map(function ($r) { return (int) $r->id; }, $CS->recentFor(21, '2026-11-01', '2026-11-30')) === [$k1, $k2, $k5] && $CS->recentFor(21, '2026-12-01', '2026-12-31') === [], 'recentFor: by id, oldest first, an array');
$check(array_map(function ($r) { return (int) $r->id; }, $CS->latestFor(21, 30)) === [$k5, $k2, $k1] && count($CS->latestFor(21, 2)) === 2 && count($CS->latestFor(22, 30)) === 2, 'latestFor: newest request first, any source, the limit');
$check(array_map(function ($r) { return (int) $r->id; }, $CS->myRequests(21, 20)) === [$k5, $k2, $k1] && array_map(function ($r) { return (int) $r->id; }, $CS->myRequests(22, 20)) === [$k3] && count($CS->myRequests(21, 1)) === 1, 'myRequests: the employee\'s own requests only, newest first, the limit');
$check($CS->tableExists() === true && (new WordPressCorrectionStore((function () use ($wpdb) { $x = clone $wpdb; $x->prefix = 'att_contract_nope_'; return $x; })()))->tableExists() === false, 'tableExists: by the prefix it is given');
$check(array_map(function ($r) { return (int) $r->id; }, $CS->openForHub()) === [$k1, $k3], 'openForHub: pending and pending_hr, oldest first');
$g = $CQ->get($k1);
$check($g->employee_name === 'Omar One' && (int) $g->department_id === 5 && $g->status === 'pending' && $CQ->get(999999) === null, 'get: the request with the employee\'s name and department; null when none');
$check(array_map(function ($r) { return (int) $r->id; }, $CQ->toDecideOpen()) === [$k1] && array_map(function ($r) { return (int) $r->id; }, $CQ->toDecideHr()) === [$k3], 'toDecideOpen / toDecideHr: by status, with the employee');
$db->insert($ar, ['entity_type' => 'attendance_correction', 'entity_id' => $k1]);
$arq = (int) $db->insert_id;
$db->insert($as, ['approval_request_id' => $arq, 'step_order' => 1, 'status' => 'PENDING', 'approver_wp_user_id' => 77]);
$check(array_map(function ($r) { return (int) $r->id; }, $CQ->toDecideByApprover(77)) === [$k1] && (int) $CQ->toDecideByApprover(77)[0]->step_order === 1 && $CQ->toDecideByApprover(78) === [], 'toDecideByApprover: the requests whose open level names the user, with its step');
$check(array_map(function ($r) { return (int) $r->id; }, $CQ->departments()) === [5, 6], 'departments: the active ones by name');
$f = new CorrectionListFilter('2026-11-01', '2026-11-30', '', 0, '');
$counts = [];
foreach ($CQ->listCounts($f) as $r) $counts[$r->status] = (int) $r->n;
$check($counts === ['approved' => 1, 'cancelled' => 1, 'pending' => 1, 'pending_hr' => 1, 'rejected' => 1] || ($counts['pending'] === 1 && $counts['approved'] === 1 && $counts['pending_hr'] === 1 && $counts['rejected'] === 1 && $counts['cancelled'] === 1), 'listCounts: a number per status');
$check($CQ->listTotal($f) === 5, 'listTotal');
$fo = new CorrectionListFilter('2026-11-01', '2026-11-30', 'out', 5, '');
$check($CQ->listTotal($fo) === 2, 'listTotal: by kind and department');
$fs = new CorrectionListFilter('2026-11-01', '2026-11-30', '', 0, 'lina');
$check($CQ->listTotal($fs) === 2, 'listTotal: a search by name');
$fs2 = new CorrectionListFilter('2026-11-01', '2026-11-30', '', 0, '50%_');
$check($CQ->listTotal($fs2) === 0, 'listTotal: % and _ in a search are literal');
$fp = new CorrectionListFilter('2026-11-01', '2026-11-30', '', 0, '');
$fp->status = 'pending';
$check($CQ->listTotal($fp) === 1 && count($CQ->listRows($fp, 50, 0)) === 1, 'listTotal / listRows: a status');
$rowsAll = $CQ->listRows($f, 2, 0);
$rowsNext = $CQ->listRows($f, 2, 2);
$check(array_map(function ($r) { return (int) $r->id; }, $rowsAll) === [$k5, $k4] && count($rowsNext) === 2 && $rowsAll[0]->department_name === 'Ops' && $CQ->listRows($f, 2, 10) === [], 'listRows: newest request first, the page size and offset, the department name');
$rep = $CQ->report('2026-11-01', '2026-11-30', 0);
$check(count($rep) === 5 && count($CQ->report('2026-11-01', '2026-11-30', 6)) === 2 && $rep[0]->dept !== null, 'report: every request of the period, one department');
$exp = $CQ->export('2026-11-01', '2026-11-30', 5);
$check(count($exp) === 3 && $exp[0]->employee_name === 'Omar One' && $exp[0]->dept === 'Ops' && (string) $exp[0]->work_date === '2026-11-03', 'export: the period\'s requests with the employee and department, by day then name');
$firstOld = $add(21, '2026-09-01', 'sign_in', '2026-09-01 08:00:00');
$check($S->firstWorkDate(21) === '2026-09-01' && $S->firstWorkDate(99999) === '' && (new WordPressTimeLogStore($db, $other . 'ews_time_logs'))->firstWorkDate(21) === '2026-09-01', 'firstWorkDate: the earliest work date, read from the site\'s own table whatever table the store was given');
$e1 = $add(31, '2026-11-10', 'sign_in', '2026-11-10 09:00:00', ['latitude' => 30.1, 'longitude' => 31.2, 'location_status' => 'inside', 'distance_meters' => 12.5]);
$e2 = $add(31, '2026-11-10', 'sign_in', '2026-11-10 08:30:00', ['corrects_id' => $e1, 'source' => 'correction']);
$e3 = $add(31, '2026-11-10', 'sign_out', '2026-11-10 17:00:00');
$check(array_map(function ($r) { return (int) $r->id; }, $S->dayEvents(31, '2026-11-10')) === [$e2, $e3] && $S->dayEvents(31, '2026-11-11') === [], 'dayEvents: the live Sign In / Out rows, a replaced one skipped, oldest first');
$sup = $S->withSuperseded(31, '2026-11-10');
$check(count($sup) === 3 && (int) $sup[0]->id === $e2 && (int) $sup[1]->id === $e1 && (int) $sup[1]->superseded === 1 && (int) $sup[0]->superseded === 0, 'withSuperseded: every row of the day with the number of rows that replace it');
$ll = $S->lastLocated(31, '2026-11-10');
$check((int) $ll->distance_meters === 13 || (float) $ll->distance_meters === 12.5, 'lastLocated: the newest row with a position') ;
$check($S->lastLocated(31, '2026-11-11') === null, 'lastLocated: null when none');
// ---- L5e2 (3.31.143): a new request, its removal, the withdrawal and the reminder's read
$seen = [];
add_filter('query', $capture, 1);
$n1 = $CS->insert(['employee_id' => 41, 'work_date' => '2026-11-12', 'type' => 'out', 'target' => null, 'sign_in_at' => null, 'sign_out_at' => '2026-11-12 17:00:00', 'old_at' => null, 'reason' => 'forgot', 'photo_key' => null, 'photo_name' => null, 'status' => 'pending', 'source' => 'employee', 'needs_hr' => 0, 'above_limit' => 0, 'earlier' => 0, 'requested_by' => 9, 'requested_at' => '2026-11-12 18:00:00']);
$open = $CS->ownOpen($n1, 41);
$w = $CS->withdraw($n1, 41, 9, '2026-11-12 19:00:00');
$CS->delete($n1);
$CQ2 = new WordPressCorrectionQuery($db, $em, $tl);
$CQ2->remindCandidates('2026-11-12');
remove_filter('query', $capture, 1);
$check($seen === [
    "INSERT INTO `{$ct}` (`employee_id`, `work_date`, `type`, `target`, `sign_in_at`, `sign_out_at`, `old_at`, `reason`, `photo_key`, `photo_name`, `status`, `source`, `needs_hr`, `above_limit`, `earlier`, `requested_by`, `requested_at`) VALUES ('41', '2026-11-12', 'out', NULL, NULL, '2026-11-12 17:00:00', NULL, 'forgot', NULL, NULL, 'pending', 'employee', '0', '0', '0', '9', '2026-11-12 18:00:00')",
    "SELECT id FROM {$ct} WHERE id={$n1} AND employee_id=41 AND status IN ('pending','pending_hr')",
    "UPDATE {$ct} SET status='cancelled',decided_by=9,decided_at='2026-11-12 19:00:00' WHERE id={$n1} AND employee_id=41 AND status IN ('pending','pending_hr')",
    "DELETE FROM `{$ct}` WHERE `id` = {$n1}",
    "SELECT e.id,e.wp_user_id,MIN(l.event_at) signed_in FROM {$tl} l INNER JOIN {$em} e ON e.id=l.employee_id WHERE l.work_date='2026-11-12' AND l.event_type IN ('sign_in','late_sign_in') AND e.active=1 AND e.wp_user_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM {$tl} tl_cx WHERE tl_cx.corrects_id=l.id) AND NOT EXISTS (SELECT 1 FROM {$tl} o WHERE o.employee_id=l.employee_id AND o.work_date=l.work_date AND o.event_type='sign_out') GROUP BY e.id,e.wp_user_id",
], 'L5e2 requests and the reminder: the exact text of the old inline SQL (NULLs unformatted)');
$check($n1 > 0 && $open === true && $w === 1, 'insert / ownOpen / withdraw: the new id, the request is the employee\'s own and open, one row withdrawn');
$n2 = $CS->insert(['employee_id' => 41, 'work_date' => '2026-11-13', 'type' => 'out', 'status' => 'pending', 'requested_at' => '2026-11-13 18:00:00']);
$check($CS->ownOpen($n2, 42) === false && $CS->withdraw($n2, 42, 9, '2026-11-13 19:00:00') === 0, 'ownOpen / withdraw: another employee\'s request is not theirs, 0 rows');
$check($CS->withdraw($n2, 41, 9, '2026-11-13 19:00:00') === 1 && $CS->ownOpen($n2, 41) === false && $CS->withdraw($n2, 41, 9, '2026-11-13 19:00:00') === 0, 'withdraw: once, then 0 (no longer waiting)');
$quiet = $db->suppress_errors(true);
$check($CS->insert(['no_such_column' => 1]) === 0, 'insert: 0 on failure');
$bad = clone $db;
$bad->prefix = 'att_contract_nope_';
$check((new WordPressCorrectionStore($bad))->withdraw(1, 1, 1, '2026-11-13 19:00:00') === false, 'withdraw: false on a database error');
$db->suppress_errors($quiet);
$CS->delete($n2);
$check($db->get_var("SELECT COUNT(*) FROM {$ct} WHERE id IN ({$n1},{$n2})") === '0', 'delete: the rows are gone');
// the reminder's people: 51 open (its first Sign In replaced: the replacement counts), 52 signed out, 53 inactive, 54 no user, 55 user 0
foreach ([[51, 'Rem One', 501, 1], [52, 'Rem Two', 502, 1], [53, 'Rem Three', 503, 0], [54, 'Rem Four', null, 1], [55, 'Rem Five', 0, 1]] as [$id, $name, $uid, $act]) $db->insert($em, ['id' => $id, 'name' => $name, 'wp_user_id' => $uid, 'active' => $act]);
$r51 = $add(51, '2026-11-12', 'sign_in', '2026-11-12 07:00:00');
$add(51, '2026-11-12', 'sign_in', '2026-11-12 08:20:00', ['corrects_id' => $r51, 'source' => 'correction']);
$add(52, '2026-11-12', 'late_sign_in', '2026-11-12 09:10:00');
$add(52, '2026-11-12', 'sign_out', '2026-11-12 17:00:00');
$add(53, '2026-11-12', 'sign_in', '2026-11-12 08:00:00');
$add(54, '2026-11-12', 'sign_in', '2026-11-12 08:00:00');
$add(55, '2026-11-12', 'sign_in', '2026-11-12 08:00:00');
$rc = [];
foreach ($CQ2->remindCandidates('2026-11-12') as $r) $rc[(int) $r->id] = [(string) $r->wp_user_id, (string) $r->signed_in];
ksort($rc);
$check($rc === [51 => ['501', '2026-11-12 08:20:00'], 55 => ['0', '2026-11-12 08:00:00']], 'remindCandidates: open days of active employees with a user (0 included), the earliest live Sign In');
$check($CQ2->remindCandidates('2026-11-11') === [], 'remindCandidates: by day');
// the other table: 51 open; 55 signed out there (not in the first table); 52's 06:00 replaced there by 09:00 (live in the first table's terms)
$otl = $other . 'ews_time_logs';
$oadd = static function ($eid, $type, $at, array $more = []) use ($db, $otl) { $db->insert($otl, ['employee_id' => $eid, 'work_date' => '2026-11-12', 'event_type' => $type, 'event_at' => $at] + $more); return (int) $db->insert_id; };
$oadd(51, 'sign_in', '2026-11-12 07:30:00');
$oadd(55, 'sign_in', '2026-11-12 08:00:00');
$oadd(55, 'sign_out', '2026-11-12 16:00:00');
$o52 = $oadd(52, 'sign_in', '2026-11-12 06:00:00');
$oadd(52, 'sign_in', '2026-11-12 09:00:00', ['corrects_id' => $o52, 'source' => 'correction']);
$orc = [];
foreach ((new WordPressCorrectionQuery($db, $em, $otl))->remindCandidates('2026-11-12') as $r) $orc[(int) $r->id] = (string) $r->signed_in;
ksort($orc);
$check($orc === [51 => '2026-11-12 07:30:00', 52 => '2026-11-12 09:00:00'], 'remindCandidates: the time-log table it is given, in all three places (the events, the Sign Out, the replaced row)');
echo "attendance store contract OK\n";
