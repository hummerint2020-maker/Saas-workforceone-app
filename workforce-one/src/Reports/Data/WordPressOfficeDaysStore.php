<?php
namespace WorkforceOne\Reports\Data;

if (!defined('ABSPATH')) exit;

/** SQL adapter for OfficeDaysStore (3.31.221). */
final class WordPressOfficeDaysStore implements OfficeDaysStore
{
    /** The largest statement of addPeople(), in bytes of JSON: well under any server's packet. */
    private const PART = 400000;

    /** @var \wpdb */
    private $db;
    /** @var string */
    private $r;
    /** @var string */
    private $p;

    public function __construct(\wpdb $db)
    {
        $this->db = $db;
        $this->r = $db->prefix . 'ews_office_day_results';
        $this->p = $db->prefix . 'ews_office_day_result_people';
    }

    public function ensureSchema(): bool
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->r} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
submit_token CHAR(36) NOT NULL,
name VARCHAR(190) NOT NULL,
scope VARCHAR(4) NOT NULL DEFAULT 'team',
team VARCHAR(190) NOT NULL DEFAULT '',
period_start DATE NOT NULL,
period_end DATE NOT NULL,
need TINYINT UNSIGNED NOT NULL,
make_up_weeks TINYINT UNSIGNED NOT NULL,
free_late TINYINT(1) NOT NULL DEFAULT 1,
counted_from DATE NOT NULL,
people_count INT UNSIGNED NOT NULL DEFAULT 0,
meta TEXT NOT NULL,
saved_by BIGINT UNSIGNED NOT NULL,
saved_by_name VARCHAR(190) NOT NULL DEFAULT '',
saved_at DATETIME NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY submit_token (submit_token),
KEY saved_by (saved_by)
) {$c};");
        dbDelta("CREATE TABLE {$this->p} (
result_id BIGINT UNSIGNED NOT NULL,
employee_id BIGINT UNSIGNED NOT NULL,
data MEDIUMTEXT NOT NULL,
PRIMARY KEY  (result_id,employee_id)
) {$c};");
        foreach ([$this->r, $this->p] as $t) if ((string) $this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $this->db->esc_like($t))) !== $t) return false;
        return true;
    }

    public function begin(): bool { return $this->db->query('START TRANSACTION') !== false; }

    public function commit(): bool { return $this->db->query('COMMIT') !== false; }

    public function rollback(): void { $this->db->query('ROLLBACK'); }

    public function insert(array $row): int
    {
        $prev = $this->db->suppress_errors(true);   // the same form sent twice: the unique token refuses the second
        $ok = $this->db->insert($this->r, $row);
        $this->db->suppress_errors($prev);
        return $ok ? (int) $this->db->insert_id : 0;
    }

    public function addPeople(int $id, array $people): bool
    {
        $vals = $args = [];
        $size = 0;
        foreach ($people as $employee => $json) {
            if ($vals && $size + strlen($json) > self::PART) {
                if (!$this->addPart($vals, $args)) return false;
                $vals = $args = [];
                $size = 0;
            }
            $vals[] = '(%d,%d,%s)';
            array_push($args, $id, (int) $employee, $json);
            $size += strlen($json);
        }
        return !$vals || $this->addPart($vals, $args);
    }

    /** @param list<string> $vals @param list<mixed> $args */
    private function addPart(array $vals, array $args): bool
    {
        return $this->db->query($this->db->prepare("INSERT INTO {$this->p} (result_id,employee_id,data) VALUES " . implode(',', $vals), $args)) === count($vals);
    }

    public function countPeople(int $id): ?int
    {
        return $this->number($this->db->prepare("SELECT COUNT(*) FROM {$this->p} WHERE result_id=%d", $id));
    }

    public function byToken(string $token): ?object
    {
        $r = $this->db->get_row($this->db->prepare("SELECT id,name,saved_by FROM {$this->r} WHERE submit_token=%s", $token));
        return is_object($r) ? $r : null;
    }

    public function get(int $id): ?object
    {
        $r = $id > 0 ? $this->db->get_row($this->db->prepare("SELECT * FROM {$this->r} WHERE id=%d", $id)) : null;
        return is_object($r) ? $r : null;
    }

    public function people(int $id, ?array $employeeIds): ?array
    {
        $out = [];
        foreach ($employeeIds === null ? [null] : array_chunk(array_map('intval', $employeeIds), 1000) as $ids) {
            $in = $ids === null ? '' : ' AND employee_id IN (' . implode(',', $ids) . ')';
            $rows = $this->rows($this->db->prepare("SELECT employee_id,data FROM {$this->p} WHERE result_id=%d", $id) . $in);
            if ($rows === null) return null;
            foreach ($rows as $r) $out[(int) $r->employee_id] = (string) $r->data;
        }
        return $out;
    }

    public function listFor(?int $userId, array $employeeIds, int $limit, int $offset): ?array
    {
        return $this->rows("SELECT r.id,r.name,r.scope,r.team,r.period_start,r.period_end,r.saved_by,r.saved_by_name,r.saved_at FROM {$this->r} r" . $this->whose($userId, $employeeIds)
            . $this->db->prepare(' ORDER BY r.id DESC LIMIT %d OFFSET %d', $limit, $offset));
    }

    public function countFor(?int $userId, array $employeeIds): ?int
    {
        return $this->number("SELECT COUNT(*) FROM {$this->r} r" . $this->whose($userId, $employeeIds));
    }

    /** @param list<int> $employeeIds */
    private function whose(?int $userId, array $employeeIds): string
    {
        if ($userId === null) return '';
        $in = implode(',', array_map('intval', $employeeIds));
        return $this->db->prepare(' WHERE (r.saved_by=%d', $userId) . ($in === '' ? ')' : " OR (r.scope='team' AND EXISTS (SELECT 1 FROM {$this->p} p WHERE p.result_id=r.id AND p.employee_id IN ({$in}))))");
    }

    public function countBy(int $userId): ?int
    {
        return $this->number($this->db->prepare("SELECT COUNT(*) FROM {$this->r} WHERE saved_by=%d", $userId));
    }

    public function delete(int $id): bool
    {
        // One statement for the result and its people, so it needs no transaction to be all or nothing: a connection lost between two of them
        // would undo the first and leave the second done (wpdb connects again by itself). Of two at the same time, one finds nothing.
        return (int) $this->db->query($this->db->prepare("DELETE r,p FROM {$this->r} r LEFT JOIN {$this->p} p ON p.result_id=r.id WHERE r.id=%d", $id)) > 0;
    }

    public function discard(int $id): void
    {
        foreach (["DELETE FROM {$this->r} WHERE id=%d", "DELETE FROM {$this->p} WHERE result_id=%d"] as $sql) $this->db->query($this->db->prepare($sql, $id));
    }

    /** @return object[]|null */
    private function rows(string $sql): ?array
    {
        $r = $this->db->get_results($sql);
        return $this->db->last_error === '' && is_array($r) ? $r : null;
    }

    private function number(string $sql): ?int
    {
        $n = $this->db->get_var($sql);
        return $this->db->last_error === '' && $n !== null ? (int) $n : null;
    }
}
