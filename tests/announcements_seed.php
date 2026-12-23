<?php
/** Test only: a small company, its announcements and who read them, for tests/announcements_browser.js. Prints {ann: {...ids}}. */
global $wpdb; $p = $wpdb->prefix;
$store = new \WorkforceOne\Announcements\Data\WordPressAnnouncementStore($wpdb); $store->ensureSchema();
foreach (['ews_announcements', 'ews_announcement_versions', 'ews_announcement_people', 'ews_announcement_reads', 'ews_announcement_files'] as $t) $wpdb->query("DELETE FROM {$p}$t");
$wpdb->query("DELETE FROM {$p}ews_employees WHERE email LIKE '%@anb.example.com'"); $wpdb->query("DELETE FROM {$p}ews_departments WHERE code LIKE 'anb%'");
update_option('ews_announcements_made', 2, true); update_option('ews_feature_announcements', 1, true);
$d = [];
foreach (['Sales', 'Design', 'Operations', 'Finance'] as $n) { $wpdb->insert($p . 'ews_departments', ['name' => $n . ' (An)', 'code' => 'anb' . strtolower($n)]); $d[] = (int) $wpdb->insert_id; }
$mk = function ($login, $name, $dept, $title = '') use ($wpdb, $p) { $u = username_exists($login) ?: wp_create_user($login, $login . 'pass', $login . '@anb.example.com'); $o = new WP_User($u); $o->set_role('subscriber');
    $wpdb->insert($p . 'ews_employees', ['name' => $name, 'domain_name' => $login, 'email' => $login . '@anb.example.com', 'wp_user_id' => $u, 'active' => 1, 'attendance_enabled' => 1, 'department_id' => $dept, 'job_title' => $title]); return [(int) $wpdb->insert_id, (int) $u]; };
$nour = $mk('anbnour', 'Nour Hany', $d[1], 'HR'); $laila = $mk('anblaila', 'Laila Samir', $d[1]);
$rest = [];
foreach (['Karim Adel', 'Dina Sami', 'Omar Fathy', 'Mostafa Ali', 'Hana Magdy', 'Salma Nabil', 'Youssef Ezz', 'Mona Adel', 'Tarek Zaki', 'Hany Lotfy'] as $i => $n) { $wpdb->insert($p . 'ews_employees', ['name' => $n, 'domain_name' => 'anb' . $i, 'email' => 'anb' . $i . '@anb.example.com', 'wp_user_id' => $i === 8 ? 0 : 980000 + $i, 'active' => 1, 'attendance_enabled' => 1, 'department_id' => $d[$i % 4]]); $rest[] = (int) $wpdb->insert_id; }
update_option('ews_announce_grants', [$nour[0] => 'all_manage'], true);
$now = strtotime(current_time('mysql') . ' UTC'); $at = function ($days, $h = 0) use ($now) { return gmdate('Y-m-d H:i:s', $now + $days * 86400 + $h * 3600); };
$img = imagecreatetruecolor(900, 420); imagefill($img, 0, 0, imagecolorallocate($img, 60, 50, 150)); imagefilledellipse($img, 700, 110, 90, 90, imagecolorallocate($img, 255, 214, 107)); imagefilledrectangle($img, 160, 200, 300, 420, imagecolorallocate($img, 20, 30, 90));
ob_start(); imagejpeg($img, null, 85); $jpg = ob_get_clean(); $dir = wp_upload_dir()['basedir'] . '/workforce-one-announcements'; wp_mkdir_p($dir); $key = str_repeat('b', 32) . '.jpg'; file_put_contents($dir . '/' . $key, $jpg); $pk = str_repeat('c', 32) . '.pdf'; file_put_contents($dir . '/' . $pk, "%PDF-1.4\n%%EOF\n");
$ids = [];
$add = function ($k, $x, $done = 0, $open = 0) use (&$ids, $wpdb, $p, $store, $nour, $laila, $rest, $d) {
    $a = $x + ['submit_token' => wp_generate_uuid4(), 'status' => 'sent', 'scope' => 'all', 'audience' => '{"mode":"everyone"}', 'author_user_id' => $nour[1], 'author_employee_id' => $nour[0], 'author_name' => 'Nour Hany', 'author_title' => 'HR', 'round_at' => $x['sent_at'] ?? null, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')];
    $wpdb->insert($p . 'ews_announcements', $a); $id = $ids[$k] = (int) $wpdb->insert_id;
    if (in_array($a['status'], ['sent', 'paused'], true)) foreach (array_merge([$laila[0]], $rest) as $i => $e) {
        $none = $i === 9; $wpdb->insert($p . 'ews_announcement_people', ['announcement_id' => $id, 'employee_id' => $e, 'user_id' => $none ? 0 : 1, 'department_id' => $i ? $d[($i - 1) % 4] : $d[1], 'state' => $none ? 'no_account' : 'in', 'added_at' => $a['sent_at'], 'notified_at' => $a['sent_at']]);
        if (!$none && $i && $i <= $done + $open) $wpdb->insert($p . 'ews_announcement_reads', ['announcement_id' => $id, 'employee_id' => $e, 'round' => 1, 'version' => 1, 'user_id' => 1, 'opened_at' => $a['sent_at'], 'confirmed_at' => $i <= $done ? $a['sent_at'] : null]);
    }
    return $id;
};
$add('ended', ['title' => 'Photos of the team day wanted', 'body' => 'Send them to HR.', 'sent_at' => $at(-30), 'show_until' => substr($at(-20), 0, 10)], 9);
$add('park', ['title' => 'Parking permits for next year', 'body' => 'Send your plate number to the front desk before the end of the month.', 'sent_at' => $at(-8)], 7);
$add('office', ['title' => 'The office is closed on Thursday', 'body' => "We are closed for Coptic Christmas. Sign In is not required that day.\n\nWe are back on Sunday.", 'sent_at' => $at(-2)], 8);
$f = $store->addFile(['announcement_id' => $ids['office'], 'file_key' => $key, 'kind' => 'jpeg', 'orig_name' => 'office.jpg', 'size' => strlen($jpg), 'uploaded_at' => current_time('mysql')]); $wpdb->update($p . 'ews_announcements', ['photo_id' => $f], ['id' => $ids['office']]);
$add('imp', ['title' => 'New work-from-home policy from 3 January', 'body' => "From Sunday 3 January every team can work two days a week from home.\n\nAgree your two days with your manager before Thursday. They go into your schedule, and you sign in as usual.\n\nOffice days stay Sunday and Wednesday for everyone, so we all meet.", 'sent_at' => $at(-1), 'important' => 1, 'confirm_by' => substr($at(3), 0, 10), 'show_until' => substr($at(60), 0, 10), 'new_too' => 1], 4, 2);
$f = $store->addFile(['announcement_id' => $ids['imp'], 'file_key' => $pk, 'kind' => 'pdf', 'orig_name' => 'wfh-policy-2027.pdf', 'size' => 327680, 'uploaded_at' => current_time('mysql')]); $wpdb->update($p . 'ews_announcements', ['pdf_id' => $f], ['id' => $ids['imp']]);
$add('plan', ['title' => 'Payroll closes early this month', 'body' => 'Send your corrections before Wednesday.', 'status' => 'planned', 'send_at' => $at(1)]);
$add('paused', ['title' => 'Meeting rooms are booked in the app now', 'body' => 'Room 2 is not in it yet.', 'status' => 'paused', 'sent_at' => $at(-3), 'withdrawn_at' => $at(0, -1), 'important' => 1, 'confirm_by' => substr($at(2), 0, 10)], 5, 1);
echo wp_json_encode($ids + ['d' => $d, 'laila' => $laila[0], 'nour' => $nour[0]]);
