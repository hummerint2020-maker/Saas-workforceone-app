<?php
namespace WorkforceOne\Announcements\Data;

if (!defined('ABSPATH')) exit;

/** SQL adapter for AnnouncementStore (3.31.205). */
final class WordPressAnnouncementStore implements AnnouncementStore
{
    /** @var \wpdb */
    private $db;
    /** @var string */
    private $a;
    /** @var string */
    private $v;
    /** @var string */
    private $p;
    /** @var string */
    private $r;
    /** @var string */
    private $f;
    /** @var bool|null */
    private $exists = null;

    public function __construct(\wpdb $db)
    {
        $this->db = $db;
        $this->a = $db->prefix . 'ews_announcements';
        $this->v = $db->prefix . 'ews_announcement_versions';
        $this->p = $db->prefix . 'ews_announcement_people';
        $this->r = $db->prefix . 'ews_announcement_reads';
        $this->f = $db->prefix . 'ews_announcement_files';
    }

    public function exists(): bool
    {
        if ($this->exists === null) {
            $n = 0;
            foreach ([$this->a, $this->v, $this->p, $this->r, $this->f] as $t) $n += (string) $this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $this->db->esc_like($t))) === $t ? 1 : 0;
            $this->exists = $n === 5;
        }
        return $this->exists;
    }

    public function ensureSchema(): bool
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->a} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
submit_token CHAR(36) NOT NULL,
status VARCHAR(12) NOT NULL DEFAULT 'draft',
stop_reason VARCHAR(16) NULL,
rev INT UNSIGNED NOT NULL DEFAULT 1,
scope VARCHAR(4) NOT NULL DEFAULT 'team',
audience TEXT NOT NULL,
title VARCHAR(190) NOT NULL DEFAULT '',
body TEXT NOT NULL,
photo_id BIGINT UNSIGNED NULL,
pdf_id BIGINT UNSIGNED NULL,
version INT UNSIGNED NOT NULL DEFAULT 1,
round INT UNSIGNED NOT NULL DEFAULT 1,
round_at DATETIME NULL,
auto_round INT UNSIGNED NOT NULL DEFAULT 0,
important TINYINT(1) NOT NULL DEFAULT 0,
confirm_by DATE NULL,
show_until DATE NULL,
new_too TINYINT(1) NOT NULL DEFAULT 0,
send_at DATETIME NULL,
author_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
author_employee_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
author_name VARCHAR(190) NOT NULL DEFAULT '',
author_title VARCHAR(190) NOT NULL DEFAULT '',
last_employee_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
sent_at DATETIME NULL,
reminded_at DATETIME NULL,
reminded_by BIGINT UNSIGNED NULL,
withdrawn_at DATETIME NULL,
withdrawn_by BIGINT UNSIGNED NULL,
created_at DATETIME NOT NULL,
updated_at DATETIME NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY submit_token (submit_token),
KEY status_send (status,send_at),
KEY status_until (status,show_until),
KEY author (author_employee_id,status)
) {$c};");
        dbDelta("CREATE TABLE {$this->v} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
announcement_id BIGINT UNSIGNED NOT NULL,
version INT UNSIGNED NOT NULL,
round INT UNSIGNED NOT NULL,
title VARCHAR(190) NOT NULL DEFAULT '',
body TEXT NOT NULL,
photo_id BIGINT UNSIGNED NULL,
pdf_id BIGINT UNSIGNED NULL,
edited_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
created_at DATETIME NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY one_version (announcement_id,version)
) {$c};");
        dbDelta("CREATE TABLE {$this->p} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
announcement_id BIGINT UNSIGNED NOT NULL,
employee_id BIGINT UNSIGNED NOT NULL,
user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
department_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
state VARCHAR(10) NOT NULL DEFAULT 'in',
added_why VARCHAR(6) NOT NULL DEFAULT 'send',
added_at DATETIME NOT NULL,
todo VARCHAR(8) NOT NULL DEFAULT '',
todo_at DATETIME NULL,
notified_at DATETIME NULL,
notified_round INT UNSIGNED NOT NULL DEFAULT 0,
reminded_at DATETIME NULL,
PRIMARY KEY  (id),
UNIQUE KEY person (announcement_id,employee_id),
KEY mine (employee_id,state,announcement_id),
KEY outbox (todo,todo_at,announcement_id)
) {$c};");
        dbDelta("CREATE TABLE {$this->r} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
announcement_id BIGINT UNSIGNED NOT NULL,
employee_id BIGINT UNSIGNED NOT NULL,
round INT UNSIGNED NOT NULL,
version INT UNSIGNED NOT NULL,
user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
opened_at DATETIME NOT NULL,
confirmed_at DATETIME NULL,
PRIMARY KEY  (id),
UNIQUE KEY one_read (announcement_id,employee_id,round),
KEY employee_id (employee_id)
) {$c};");
        dbDelta("CREATE TABLE {$this->f} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
announcement_id BIGINT UNSIGNED NOT NULL,
file_key VARCHAR(40) NOT NULL,
kind VARCHAR(8) NOT NULL,
orig_name VARCHAR(190) NOT NULL DEFAULT '',
size INT UNSIGNED NOT NULL DEFAULT 0,
uploaded_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
uploaded_at DATETIME NOT NULL,
PRIMARY KEY  (id),
KEY announcement_id (announcement_id)
) {$c};");
        $this->exists = null;
        return $this->exists();
    }

    public function begin(): bool { return $this->db->query('START TRANSACTION') !== false; }

    public function commit(): bool { return $this->db->query('COMMIT') !== false; }

    public function rollback(): void { $this->db->query('ROLLBACK'); }

    public function get(int $id): ?object
    {
        $r = $id > 0 ? $this->db->get_row($this->db->prepare("SELECT * FROM {$this->a} WHERE id=%d", $id)) : null;
        return is_object($r) ? $r : null;
    }

    public function byToken(string $token): ?object
    {
        $r = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->a} WHERE submit_token=%s", $token));
        return is_object($r) ? $r : null;
    }

    public function insert(array $row): int
    {
        $prev = $this->db->suppress_errors(true);   // the same form sent twice: the unique token refuses the second
        $ok = $this->db->insert($this->a, $this->storable($row));
        $this->db->suppress_errors($prev);
        return $ok ? (int) $this->db->insert_id : 0;
    }

    public function save(int $id, int $rev, array $fields, array $statuses): bool
    {
        $set = ['rev=rev+1'];
        $args = [];
        foreach ($this->storable($fields) as $k => $v) {
            $k = (string) preg_replace('/[^a-z_]/', '', (string) $k);
            if ($v === null) $set[] = "{$k}=NULL";
            else { $set[] = "{$k}=%s"; $args[] = $v; }
        }
        $in = implode(',', array_fill(0, count($statuses), '%s'));
        $n = $this->db->query($this->db->prepare("UPDATE {$this->a} SET " . implode(',', $set) . " WHERE id=%d AND rev=%d AND status IN ({$in})", array_merge($args, [$id, $rev], $statuses)));
        return $n === 1;
    }

    public function addVersion(array $row): bool
    {
        return (bool) $this->db->insert($this->v, $this->storable($row));
    }

    public function addPeople(int $id, array $rows, string $why, string $todo, string $now)
    {
        $n = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $vals = [];
            $args = [];
            foreach ($chunk as $x) {
                $in = $x['state'] === 'in';
                $vals[] = $in ? '(%d,%d,%d,%d,%s,%s,%s,%s,%s)' : '(%d,%d,%d,%d,%s,%s,%s,%s,NULL)';
                array_push($args, $id, $x['employee_id'], $x['user_id'], $x['department_id'], $x['state'], $why, $now, $in ? $todo : '');
                if ($in) $args[] = $now;
            }
            $r = $this->db->query($this->db->prepare("INSERT IGNORE INTO {$this->p} (announcement_id,employee_id,user_id,department_id,state,added_why,added_at,todo,todo_at) VALUES " . implode(',', $vals), $args));
            if ($r === false) return false;
            $n += (int) $r;
        }
        return $n;
    }

    public function queue(int $id, string $todo, array $employeeIds, string $at): int
    {
        $n = 0;
        // Someone still waiting for the announcement itself keeps that: it is not turned into a reminder.
        foreach (array_chunk(array_values(array_unique(array_map('intval', $employeeIds))), 500) as $c) {
            $n += (int) $this->db->query($this->db->prepare("UPDATE {$this->p} SET todo=%s,todo_at=%s WHERE announcement_id=%d AND state='in' AND todo IN ('','remind') AND employee_id IN (" . implode(',', $c) . ')', $todo, $at, $id));
        }
        return $n;
    }

    public function clearReminders(int $id): void
    {
        $this->db->query($this->db->prepare("UPDATE {$this->p} SET todo='',todo_at=NULL WHERE announcement_id=%d AND todo='remind'", $id));
    }

    public function clearOutbox(int $id): void
    {
        $this->db->query($this->db->prepare("UPDATE {$this->p} SET todo='',todo_at=NULL WHERE announcement_id=%d AND todo<>''", $id));
    }

    public function outbox(string $now, int $limit): array
    {
        // Those of a paused one wait in the table until it is shown again, and hold back nobody else's.
        return (array) $this->db->get_results($this->db->prepare("SELECT p.* FROM {$this->p} p LEFT JOIN {$this->a} a ON a.id=p.announcement_id WHERE p.todo IN ('new','again','remind') AND p.todo_at<=%s AND COALESCE(a.status,'')<>'paused' ORDER BY p.todo_at ASC,p.id ASC LIMIT %d", $now, $limit));
    }

    public function outboxLeft(string $now): bool
    {
        return (bool) $this->db->get_var($this->db->prepare("SELECT p.id FROM {$this->p} p LEFT JOIN {$this->a} a ON a.id=p.announcement_id WHERE p.todo IN ('new','again','remind') AND p.todo_at<=%s AND COALESCE(a.status,'')<>'paused' LIMIT 1", $now));
    }

    public function claim(int $personId, string $todo, string $now, int $round): ?bool
    {
        $set = $todo === 'remind' ? $this->db->prepare("reminded_at=%s", $now) : $this->db->prepare("notified_at=%s,notified_round=%d", $now, $round);
        $n = $this->db->query($this->db->prepare("UPDATE {$this->p} SET todo='',todo_at=NULL,{$set} WHERE id=%d AND todo=%s", $personId, $todo));
        return $n === false ? null : $n === 1;
    }

    public function defer(int $personId, string $at): void
    {
        $this->db->query($this->db->prepare("UPDATE {$this->p} SET todo_at=%s WHERE id=%d AND todo<>''", $at, $personId));
    }

    public function markAutoReminded(int $id, int $round): bool
    {
        return $this->db->query($this->db->prepare("UPDATE {$this->a} SET auto_round=%d WHERE id=%d AND round=%d AND auto_round<%d", $round, $id, $round, $round)) === 1;
    }

    public function markOpened(int $id, int $employeeId, int $userId, int $round, int $version, string $now): bool
    {
        return (bool) $this->db->query($this->db->prepare("INSERT IGNORE INTO {$this->r} (announcement_id,employee_id,round,version,user_id,opened_at) VALUES (%d,%d,%d,%d,%d,%s)", $id, $employeeId, $round, $version, $userId, $now));
    }

    public function confirm(int $id, int $employeeId, int $userId, int $round, int $version, string $now): bool
    {
        // The announcement is read in the same statement: a change of its text at the same moment makes this save nothing.
        $this->db->query($this->db->prepare(
            "INSERT INTO {$this->r} (announcement_id,employee_id,round,version,user_id,opened_at,confirmed_at)
             SELECT a.id,%d,a.round,a.version,%d,%s,%s FROM {$this->a} a WHERE a.id=%d AND a.status='sent' AND a.important=1 AND a.round=%d AND a.version=%d
             ON DUPLICATE KEY UPDATE {$this->r}.version=IF({$this->r}.confirmed_at IS NULL,VALUES(version),{$this->r}.version),{$this->r}.confirmed_at=COALESCE({$this->r}.confirmed_at,VALUES(confirmed_at))",
            $employeeId, $userId, $now, $now, $id, $round, $version));
        return (bool) $this->db->get_var($this->db->prepare(
            "SELECT r.id FROM {$this->r} r JOIN {$this->a} a ON a.id=r.announcement_id AND a.round=r.round AND a.status='sent' WHERE r.announcement_id=%d AND r.employee_id=%d AND r.round=%d AND r.confirmed_at IS NOT NULL", $id, $employeeId, $round));
    }

    public function claimRemind(int $id, string $before, string $now, int $by): bool
    {
        return $this->db->query($this->db->prepare("UPDATE {$this->a} SET reminded_at=%s,reminded_by=%d WHERE id=%d AND status='sent' AND (reminded_at IS NULL OR reminded_at<=%s)", $now, $by, $id, $before)) === 1;
    }

    public function link(int $id, array $users, string $now): int
    {
        $n = 0;
        foreach ($users as $e => $u) $n += (int) $this->db->query($this->db->prepare("UPDATE {$this->p} SET state='in',added_why='new',user_id=%d,todo='new',todo_at=%s,added_at=%s WHERE announcement_id=%d AND employee_id=%d AND state='no_account'", $u, $now, $now, $id, $e));
        return $n;
    }

    public function addFile(array $row): int
    {
        return $this->db->insert($this->f, $this->storable($row)) ? (int) $this->db->insert_id : 0;
    }

    public function file(int $id): ?object
    {
        return $this->files([$id])[$id] ?? null;
    }

    public function files(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $out = [];
        if ($ids) foreach ((array) $this->db->get_results("SELECT * FROM {$this->f} WHERE id IN (" . implode(',', $ids) . ')') as $r) $out[(int) $r->id] = $r;
        return $out;
    }

    public function fileUsed(int $fileId): bool
    {
        return (bool) $this->db->get_var($this->db->prepare("SELECT id FROM {$this->v} WHERE photo_id=%d OR pdf_id=%d LIMIT 1", $fileId, $fileId))
            || (bool) $this->db->get_var($this->db->prepare("SELECT id FROM {$this->a} WHERE photo_id=%d OR pdf_id=%d LIMIT 1", $fileId, $fileId));
    }

    public function deleteFile(int $id): void
    {
        $this->db->delete($this->f, ['id' => $id], ['%d']);
    }

    public function dueToSend(string $now): array
    {
        return (array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->a} WHERE status='planned' AND send_at<=%s ORDER BY send_at ASC,id ASC LIMIT 20", $now));
    }

    public function staleDrafts(string $before, int $limit): array
    {
        return (array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->a} WHERE status='draft' AND updated_at<%s ORDER BY id ASC LIMIT %d", $before, $limit));
    }

    public function deleteDraft(int $id): bool
    {
        return $this->db->query($this->db->prepare("DELETE FROM {$this->a} WHERE id=%d AND status IN ('draft','stopped')", $id)) === 1;
    }

    public function openToNew(string $today): array
    {
        return (array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->a} WHERE status='sent' AND new_too=1 AND show_until>=%s ORDER BY id ASC LIMIT 200", $today));
    }

    public function reminderCandidates(string $from, string $to, string $today): array
    {
        return (array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->a} WHERE status='sent' AND important=1 AND auto_round<round AND confirm_by BETWEEN %s AND %s AND (show_until IS NULL OR show_until>=%s) ORDER BY id ASC LIMIT 200", $from, $to, $today));
    }

    /** Text an older site's table cannot hold (emoji) is left out, instead of the whole row being refused. @param array<string,mixed> $row @return array<string,mixed> */
    private function storable(array $row): array
    {
        foreach (['title', 'body', 'author_name', 'author_title', 'orig_name'] as $k) {
            if (!isset($row[$k])) continue;
            $t = $this->db->strip_invalid_text_for_column($k === 'orig_name' ? $this->f : $this->a, $k, (string) $row[$k]);
            $row[$k] = is_wp_error($t) ? (string) $row[$k] : (string) $t;
        }
        return $row;
    }
}
