<?php
namespace WorkforceOne\Journey\Data;

if (!defined('ABSPATH')) exit;

/** SQL adapter for JourneyStore (3.31.222; the leaving: 3.31.224). */
final class WordPressJourneyStore implements JourneyStore
{
    /** @var \wpdb */
    private $db;
    /** @var string the lists */
    private $l;
    /** @var string the people on the road */
    private $r;
    /** @var string their steps */
    private $s;
    /** @var string the connection the transaction began on */
    private $conn = '';

    public function __construct(\wpdb $db)
    {
        $this->db = $db;
        $this->l = $db->prefix . 'ews_journey_list';
        $this->r = $db->prefix . 'ews_journeys';
        $this->s = $db->prefix . 'ews_journey_steps';
    }

    public function ensureSchema(): bool
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->l} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
kind VARCHAR(10) NOT NULL DEFAULT 'join',
department_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
title VARCHAR(190) NOT NULL,
owner VARCHAR(10) NOT NULL,
day_offset SMALLINT NOT NULL DEFAULT 0,
rev INT UNSIGNED NOT NULL DEFAULT 1,
PRIMARY KEY  (id),
KEY kind (kind,department_id)
) {$c};");
        dbDelta("CREATE TABLE {$this->r} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
submit_token CHAR(36) NOT NULL,
kind VARCHAR(10) NOT NULL DEFAULT 'join',
employee_id BIGINT UNSIGNED NULL,
open_key VARCHAR(40) NULL,
name VARCHAR(190) NOT NULL,
job_title VARCHAR(190) NOT NULL DEFAULT '',
department_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
manager_employee_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
anchor DATE NOT NULL,
floor_on DATE NOT NULL,
shared_at DATETIME NULL,
status VARCHAR(10) NOT NULL DEFAULT 'open',
outcome VARCHAR(20) NOT NULL DEFAULT '',
reason VARCHAR(300) NOT NULL DEFAULT '',
rev INT UNSIGNED NOT NULL DEFAULT 1,
created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
created_at DATETIME NOT NULL,
closed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
closed_at DATETIME NULL,
PRIMARY KEY  (id),
UNIQUE KEY submit_token (submit_token),
UNIQUE KEY open_key (open_key),
KEY status (status,closed_at)
) {$c};");
        dbDelta("CREATE TABLE {$this->s} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
journey_id BIGINT UNSIGNED NOT NULL,
title VARCHAR(190) NOT NULL,
owner VARCHAR(10) NOT NULL,
day_offset SMALLINT NOT NULL DEFAULT 0,
floor_on DATE NULL,
sys_key VARCHAR(20) NOT NULL DEFAULT '',
state VARCHAR(10) NOT NULL DEFAULT 'open',
done_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
done_name VARCHAR(190) NOT NULL DEFAULT '',
done_at DATETIME NULL,
note VARCHAR(300) NOT NULL DEFAULT '',
told_at DATETIME NULL,
told_to TEXT NULL,
asked_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
reminded_due DATE NULL,
reminded_stage TINYINT UNSIGNED NOT NULL DEFAULT 0,
nudged_on DATE NULL,
PRIMARY KEY  (id),
KEY journey (journey_id,state)
) {$c};");
        foreach ([$this->l, $this->r, $this->s] as $t) if ((string) $this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $this->db->esc_like($t))) !== $t) return false;
        // A column of the test builds before 3.31.222 that could not be changed: not ready, so that it is tried again.
        $c = $this->db->get_row("SHOW COLUMNS FROM {$this->s} LIKE 'told_to'");
        return is_object($c) && stripos((string) $c->Type, 'text') !== false;
    }

    public function begin(): bool
    {
        $this->conn = $this->connection();
        return $this->conn !== '' && $this->db->query('START TRANSACTION') !== false;
    }

    public function commit(): bool { return $this->db->query('COMMIT') !== false && $this->connection() === $this->conn; }

    /** Its number at the server: another one means that wpdb connected again, and what was written before that is gone. */
    private function connection(): string { return (string) $this->db->get_var('SELECT CONNECTION_ID()'); }

    public function rollback(): void { $this->db->query('ROLLBACK'); }

    /* ---------------------------------------------------------------- the lists */

    public function lists(string $kind): ?array
    {
        return $this->rows($this->db->prepare("SELECT id,department_id,title,owner,day_offset,rev FROM {$this->l} WHERE kind=%s ORDER BY department_id,day_offset,id", $kind));
    }

    public function listAdd(string $kind, array $rows): bool
    {
        $vals = $args = [];
        foreach ($rows as $r) {
            $vals[] = '(%s,%d,%s,%s,%d)';
            array_push($args, $kind, (int) $r['department_id'], $r['title'], $r['owner'], (int) $r['day_offset']);
        }
        return $vals && $this->wrote($this->db->prepare("INSERT INTO {$this->l} (kind,department_id,title,owner,day_offset) VALUES " . implode(',', $vals), $args));
    }

    public function listSave(int $id, int $rev, array $fields): bool
    {
        return (int) $this->db->update($this->l, array_intersect_key($fields, array_flip(['department_id', 'title', 'owner', 'day_offset'])) + ['rev' => $rev + 1], ['id' => $id, 'rev' => $rev]) > 0;
    }

    public function listDelete(int $id, int $rev): bool
    {
        return (int) $this->db->delete($this->l, ['id' => $id, 'rev' => $rev]) > 0;
    }

    /* ---------------------------------------------------------------- the people */

    public function create(array $row, array $steps): int
    {
        if (!$steps || !$this->begin()) return 0;
        $prev = $this->db->suppress_errors(true);   // the same form sent twice, or the employee is on the road: the unique keys refuse it
        $ok = $this->db->insert($this->r, $row);
        $this->db->suppress_errors($prev);
        $id = $ok ? (int) $this->db->insert_id : 0;
        if ($id) {
            $vals = $args = [];
            foreach ($steps as $s) {
                $vals[] = '(%d,%s,%s,%d,%s,%d)';
                array_push($args, $id, $s['title'], $s['owner'], (int) $s['day_offset'], $s['system'], (int) ($row['created_by'] ?? 0));
            }
            $ok = $this->db->query($this->db->prepare("INSERT INTO {$this->s} (journey_id,title,owner,day_offset,sys_key,asked_by) VALUES " . implode(',', $vals), $args)) === count($steps) && $this->commit();
        }
        // Read back: a connection lost on the way comes back by itself, without what was written before it.
        if ($id && $ok && $this->get($id) && (int) $this->db->get_var($this->db->prepare("SELECT COUNT(*) FROM {$this->s} WHERE journey_id=%d", $id)) === count($steps)) return $id;
        $this->rollback();
        if ($id) foreach (["DELETE FROM {$this->r} WHERE id=%d", "DELETE FROM {$this->s} WHERE journey_id=%d"] as $sql) $this->db->query($this->db->prepare($sql, $id));
        return 0;
    }

    public function byToken(string $token): ?object { return $this->row($this->db->prepare("SELECT * FROM {$this->r} WHERE submit_token=%s", $token)); }

    public function get(int $id): ?object { return $id > 0 ? $this->row($this->db->prepare("SELECT * FROM {$this->r} WHERE id=%d", $id)) : null; }

    public function openFor(string $kind, int $employeeId): ?object { return $this->row($this->db->prepare("SELECT * FROM {$this->r} WHERE open_key=%s", $kind . ':' . $employeeId)); }

    public function open(int $limit): ?array { return $this->rows($this->db->prepare("SELECT * FROM {$this->r} WHERE status='open' ORDER BY anchor,id LIMIT %d", $limit)); }

    public function whose(int $limit): ?array { return $this->rows($this->db->prepare("SELECT kind,employee_id,manager_employee_id,shared_at FROM {$this->r} WHERE status='open' LIMIT %d", $limit)); }

    public function early(): ?array { return $this->rows("SELECT employee_id,DATE(created_at) since,anchor first_day FROM {$this->r} WHERE kind='join' AND employee_id IS NOT NULL AND anchor>DATE(created_at)"); }

    public function closed(int $limit): ?array { return $this->rows($this->db->prepare("SELECT * FROM {$this->r} WHERE status IN ('done','cancelled') ORDER BY closed_at DESC,id DESC LIMIT %d", $limit)); }

    public function setDay(int $id, int $rev, string $anchor, string $today, int $by): bool
    {
        // One statement for the day and its steps: each matching row is written once, however many it is joined to.
        return $this->wrote($this->db->prepare("UPDATE {$this->r} r LEFT JOIN {$this->s} s ON s.journey_id=r.id AND s.state='open'
            SET r.anchor=%s,r.floor_on=%s,r.rev=r.rev+1,s.told_at=NULL,s.asked_by=%d WHERE r.id=%d AND r.rev=%d AND r.status='open'", $anchor, $today, $by, $id, $rev));
    }

    public function setDetails(int $id, int $rev, array $row, array $steps, string $today, int $by): ?bool
    {
        if (!$this->begin()) return null;
        $n = $this->db->query($this->db->prepare("UPDATE {$this->r} SET name=%s,job_title=%s,department_id=%d,manager_employee_id=%d,rev=rev+1 WHERE id=%d AND rev=%d AND employee_id IS NULL AND status='open'",
            $row['name'], $row['job_title'], $row['department_id'], $row['manager_employee_id'], $id, $rev));
        if ($n === 0) {
            $this->rollback();
            return false;
        }
        $ok = $n !== false;
        $new = [];
        foreach ($ok ? $steps : [] as $s) {
            $ok = $ok && $this->db->query($this->db->prepare("INSERT INTO {$this->s} (journey_id,title,owner,day_offset,floor_on,asked_by) VALUES (%d,%s,%s,%d,%s,%d)", $id, $s['title'], $s['owner'], $s['day_offset'], $today, $by)) === 1;
            if ($ok) $new[] = (int) $this->db->insert_id;
        }
        if ($ok && $this->commit()) return true;
        $this->rollback();
        // The connection was lost on the way: what followed it was kept without what was before. The steps only came with the change, so they go with it:
        // these very ones, by their numbers. One like them, added by hand a moment ago, stays.
        $now = $new ? $this->get($id) : null;
        if ($now && (int) $now->rev === $rev) $this->db->query($this->db->prepare("DELETE FROM {$this->s} WHERE journey_id=%d AND id IN (" . implode(',', array_fill(0, count($new), '%d')) . ')', array_merge([$id], $new)));
        return null;
    }

    public function link(int $id, int $employeeId, string $key, int $by, string $name, string $now): bool
    {
        $prev = $this->db->suppress_errors(true);   // this employee is on the road already: the unique key refuses it
        $ok = $this->wrote($this->db->prepare("UPDATE {$this->r} r LEFT JOIN {$this->s} s ON s.journey_id=r.id AND s.state='open' AND (s.sys_key='add_employee' OR s.owner='employee')
            SET r.employee_id=%d,r.open_key=%s,r.rev=r.rev+1,s.told_at=IF(s.owner='employee',NULL,s.told_at),s.asked_by=0,s.done_by=IF(s.sys_key='add_employee',%d,s.done_by),
                s.done_name=IF(s.sys_key='add_employee',%s,s.done_name),s.done_at=IF(s.sys_key='add_employee',%s,s.done_at),s.state=IF(s.sys_key='add_employee','done',s.state)
            WHERE r.id=%d AND r.employee_id IS NULL AND r.status='open'", $employeeId, $key, $by, $name, $now, $id));
        $this->db->suppress_errors($prev);
        return $ok;
    }

    public function unlink(int $id): bool
    {
        return $this->wrote($this->db->prepare("UPDATE {$this->r} r JOIN {$this->s} a ON a.journey_id=r.id AND a.sys_key='add_employee' LEFT JOIN {$this->s} s ON s.journey_id=r.id AND s.state='open' AND s.owner='employee'
            SET r.employee_id=NULL,r.open_key=NULL,r.rev=r.rev+1,a.state='open',a.done_by=0,a.done_name='',a.done_at=NULL,a.told_at=NULL,s.told_at=NULL WHERE r.id=%d AND r.employee_id IS NOT NULL AND r.status='open'", $id));
    }

    public function close(int $id, string $status, string $outcome, string $reason, int $by, string $now): bool
    {
        return $this->wrote($this->db->prepare("UPDATE {$this->r} SET status=%s,outcome=%s,reason=%s,open_key=NULL,closed_by=%d,closed_at=%s,rev=rev+1 WHERE id=%d AND status='open'", $status, $outcome, $reason, $by, $now, $id));
    }

    public function finish(int $id, string $now): bool
    {
        return $this->wrote($this->db->prepare("UPDATE {$this->r} SET status='done',open_key=NULL,closed_by=0,closed_at=%s,rev=rev+1
            WHERE id=%d AND status='open' AND employee_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM {$this->s} s WHERE s.journey_id=%d AND s.state='open')", $now, $id, $id));
    }

    public function reopen(int $id, string $today, int $by): bool
    {
        return $this->wrote($this->db->prepare("UPDATE {$this->r} r LEFT JOIN {$this->s} s ON s.journey_id=r.id AND s.state='open'
            SET r.status='open',r.outcome='',r.reason='',r.closed_by=0,r.closed_at=NULL,r.floor_on=%s,r.rev=r.rev+1,s.told_at=NULL,s.asked_by=%d WHERE r.id=%d AND r.status='cancelled' AND r.outcome='declined'", $today, $by, $id));
    }

    public function purgeDeclined(string $before): int
    {
        return (int) $this->db->query($this->db->prepare("DELETE r,s FROM {$this->r} r LEFT JOIN {$this->s} s ON s.journey_id=r.id WHERE r.status='cancelled' AND r.outcome IN ('declined','stayed','back') AND r.closed_at<%s", $before));
    }

    /* ---------------------------------------------------------------- the leaving */

    public function share(int $id, int $rev, array $owners, string $now, int $by): bool
    {
        // One statement: that they were told, and the steps that waited for it, which nobody but HR has heard of.
        $in = implode(',', array_fill(0, count($owners), '%s'));
        return $this->wrote($this->db->prepare("UPDATE {$this->r} r LEFT JOIN {$this->s} s ON s.journey_id=r.id AND s.state='open' AND s.owner IN ({$in})
            SET r.shared_at=%s,r.rev=r.rev+1,s.floor_on=GREATEST(COALESCE(s.floor_on,%s),%s),s.told_at=NULL,s.told_to=NULL,s.asked_by=%d
            WHERE r.id=%d AND r.rev=%d AND r.kind='leave' AND r.status='open' AND r.shared_at IS NULL", array_merge($owners, [$now, substr($now, 0, 10), substr($now, 0, 10), $by, $id, $rev])));
    }

    public function archived(int $id, int $by, string $name, string $now): bool
    {
        // Also to say who it was, when the job closed the step before them.
        return $this->wrote($this->db->prepare("UPDATE {$this->s} s JOIN {$this->r} r ON r.id=s.journey_id SET s.state='done',s.done_by=%d,s.done_name=%s,s.done_at=%s
            WHERE r.id=%d AND r.kind='leave' AND r.status='open' AND s.sys_key='archive' AND (s.state='open' OR (s.done_by=0 AND %d>0))", $by, $name, $now, $id, $by));
    }

    public function claim(int $id, int $rev): bool
    {
        return $this->wrote($this->db->prepare("UPDATE {$this->r} SET rev=rev+1 WHERE id=%d AND rev=%d AND kind='leave' AND status='open'", $id, $rev));
    }

    public function left(string $since, array $employeeIds): ?array
    {
        $ids = $this->ids($employeeIds);
        return $this->rows($this->db->prepare("SELECT id,employee_id FROM {$this->r} WHERE kind='leave' AND status='done' AND closed_at>=%s" . ($ids ? ' AND employee_id IN (' . implode(',', $ids) . ')' : '') . ' ORDER BY id DESC LIMIT 500', $since));
    }

    public function takeBack(int $id, ?int $rev, string $outcome, string $reason, int $by, string $now): bool
    {
        // One statement: the end of the leaving, and the mark that whoever finished a step of it is still to be told.
        return $this->wrote($this->db->prepare("UPDATE {$this->r} r LEFT JOIN {$this->s} s ON s.journey_id=r.id AND s.state='done' AND s.sys_key=''
            SET r.status='cancelled',r.outcome=%s,r.reason=%s,r.open_key=NULL,r.closed_by=%d,r.closed_at=%s,r.rev=r.rev+1,s.reminded_stage=%d
            WHERE r.id=%d AND r.kind='leave' AND r.status IN (" . ($outcome === 'back' ? "'open','done'" : "'open'") . ')' . ($rev === null ? '' : ' AND r.rev=%d'), ...array_merge([$outcome, $reason, $by, $now, self::TO_TELL, $id], $rev === null ? [] : [$rev])));
    }

    public function takenBack(): ?array
    {
        return $this->rows($this->db->prepare("SELECT s.id,s.state,s.told_to,s.told_at,s.done_by,s.reminded_due,r.closed_by,r.employee_id FROM {$this->s} s JOIN {$this->r} r ON r.id=s.journey_id
            WHERE r.kind='leave' AND r.status='cancelled' AND r.outcome IN ('stayed','back') AND ((s.state='open' AND s.told_to<>'') OR (s.state='done' AND s.reminded_stage=%d)) ORDER BY s.id LIMIT 500 FOR UPDATE", self::TO_TELL));
    }

    public function toReview(int $user, int $not): ?array
    {
        return $this->rows("SELECT r.* FROM {$this->r} r WHERE r.kind='leave' AND r.status='cancelled' AND r.outcome IN ('stayed','back') AND r.employee_id<>" . $not . "
            AND EXISTS (SELECT 1 FROM {$this->s} s WHERE s.journey_id=r.id AND s.state='done' AND s.sys_key=''" . ($user ? ' AND s.done_by=' . $user : '') . ') ORDER BY r.closed_at,r.id LIMIT 100');
    }

    public function reviewed(int $id, string $name): bool
    {
        return $this->wrote($this->db->prepare("UPDATE {$this->s} s JOIN {$this->r} r ON r.id=s.journey_id SET s.state='reviewed',s.note=%s,s.reminded_stage=0
            WHERE s.id=%d AND s.state='done' AND s.sys_key='' AND r.kind='leave' AND r.status='cancelled'", $name, $id));
    }

    public function about(array $employeeIds): ?array
    {
        $ids = $this->ids($employeeIds);
        return $ids ? $this->rows("SELECT id FROM {$this->r} WHERE kind='leave' AND shared_at IS NULL AND employee_id IN (" . implode(',', $ids) . ')') : [];
    }

    /* ---------------------------------------------------------------- the steps */

    public function steps(array $journeyIds): ?array
    {
        $out = [];
        foreach (array_chunk($this->ids($journeyIds), 500) as $ids) {
            $rows = $this->rows("SELECT * FROM {$this->s} WHERE journey_id IN (" . implode(',', $ids) . ') ORDER BY day_offset,id');
            if ($rows === null) return null;
            foreach ($rows as $x) $out[(int) $x->journey_id][] = $x;
        }
        return $out;
    }

    public function step(int $id): ?object { return $id > 0 ? $this->row($this->db->prepare("SELECT * FROM {$this->s} WHERE id=%d", $id)) : null; }

    public function closeStep(int $id, string $state, int $by, string $name, string $note, string $now): bool
    {
        return $this->wrote($this->db->prepare("UPDATE {$this->s} s JOIN {$this->r} r ON r.id=s.journey_id SET s.state=%s,s.done_by=%d,s.done_name=%s,s.note=%s,s.done_at=%s
            WHERE s.id=%d AND s.state='open' AND s.sys_key='' AND r.status='open'", $state, $by, $name, $note, $now, $id));
    }

    public function openStep(int $id, string $key, int $by): bool
    {
        $prev = $this->db->suppress_errors(true);   // the unique key: they are on the road again in the meantime
        $ok = $this->wrote($this->db->prepare("UPDATE {$this->s} s JOIN {$this->r} r ON r.id=s.journey_id SET s.state='open',s.done_by=0,s.done_name='',s.done_at=NULL,s.note='',s.told_at=NULL,s.asked_by=%d,
                r.open_key=IF(%s='',r.open_key,%s),r.closed_at=NULL,r.status='open'
            WHERE s.id=%d AND s.state<>'open' AND s.sys_key='' AND r.status IN ('open','done')", $by, $key, $key, $id));
        $this->db->suppress_errors($prev);
        return $ok;
    }

    public function addStep(int $journeyId, array $step): bool
    {
        return $this->wrote($this->db->prepare("INSERT INTO {$this->s} (journey_id,title,owner,day_offset,floor_on,asked_by) SELECT r.id,%s,%s,%d,%s,%d FROM {$this->r} r
            WHERE r.id=%d AND r.status='open' AND NOT EXISTS (SELECT 1 FROM {$this->s} x WHERE x.journey_id=r.id AND x.state='open' AND x.title=%s AND x.owner=%s AND x.day_offset=%d)",
            $step['title'], $step['owner'], $step['day_offset'], $step['floor_on'], $step['asked_by'], $journeyId, $step['title'], $step['owner'], $step['day_offset']));
    }

    /* ---------------------------------------------------------------- telling */

    public function lockOpen(array $ids): ?array
    {
        $rows = $this->rows("SELECT s.id,r.rev FROM {$this->s} s JOIN {$this->r} r ON r.id=s.journey_id WHERE s.id IN (" . (implode(',', $this->ids($ids)) ?: '0') . ") AND s.state='open' AND r.status='open' FOR UPDATE");
        if ($rows === null) return null;
        $out = [];
        foreach ($rows as $x) $out[(int) $x->id] = (int) $x->rev;
        return $out;
    }

    public function told(array $ids, string $to, ?string $at): bool
    {
        return $this->db->query($this->db->prepare("UPDATE {$this->s} SET told_to=%s,told_at=" . ($at === null ? 'NULL' : '%s'), ...($at === null ? [$to] : [$to, $at])) . $this->in($ids)) !== false;
    }

    public function reminded(array $ids, ?string $due, int $stage): bool
    {
        return $this->db->query($this->db->prepare("UPDATE {$this->s} SET reminded_stage=%d,reminded_due=" . ($due === null ? 'NULL' : '%s'), ...($due === null ? [$stage] : [$stage, $due])) . $this->in($ids)) !== false;
    }

    public function unnudge(int $id): bool { return $this->db->query($this->db->prepare("UPDATE {$this->s} SET nudged_on=NULL WHERE id=%d", $id)) !== false; }

    public function nudge(int $id, string $today): bool
    {
        return $this->wrote($this->db->prepare("UPDATE {$this->s} SET nudged_on=%s WHERE id=%d AND state='open' AND (nudged_on IS NULL OR nudged_on<%s)", $today, $id, $today));
    }

    /** @param list<int> $ids */
    private function in(array $ids): string { return ' WHERE id IN (' . (implode(',', $this->ids($ids)) ?: '0') . ')'; }

    /** @param list<int> $ids @return list<int> */
    private function ids(array $ids): array { return array_values(array_unique(array_filter(array_map('intval', $ids)))); }

    private function wrote(string $sql): bool { return (int) $this->db->query($sql) > 0; }

    private function row(string $sql): ?object
    {
        $r = $this->db->get_row($sql);
        return is_object($r) ? $r : null;
    }

    /** @return object[]|null */
    private function rows(string $sql): ?array
    {
        $r = $this->db->get_results($sql);
        return $this->db->last_error === '' && is_array($r) ? $r : null;
    }
}
