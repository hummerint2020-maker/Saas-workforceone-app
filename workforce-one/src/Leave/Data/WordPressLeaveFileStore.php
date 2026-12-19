<?php
namespace WorkforceOne\Leave\Data;

if (!defined('ABSPATH')) exit;

/** SQL adapter for the files attached to leave requests (3.31.174). */
final class WordPressLeaveFileStore implements LeaveFileStore
{
    /** @var \wpdb */
    private $db;
    /** @var string */
    private $table;
    /** @var string */
    private $requests;
    /** @var string */
    private $types;
    /** @var bool|null */
    private $exists = null;

    public function __construct(\wpdb $db)
    {
        $this->db = $db;
        $this->table = $db->prefix . 'ews_leave_files';
        $this->requests = $db->prefix . 'ews_leave_requests';
        $this->types = $db->prefix . 'ews_leave_types';
    }

    public function exists(): bool
    {
        if ($this->exists === null) $this->exists = (string) $this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $this->table)) === $this->table;
        return $this->exists;
    }

    public function ensureSchema(): bool
    {
        if ($this->exists()) return true;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->table} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
leave_request_id BIGINT UNSIGNED NOT NULL,
employee_id BIGINT UNSIGNED NOT NULL,
file_key VARCHAR(40) NOT NULL,
kind VARCHAR(8) NOT NULL,
orig_name VARCHAR(190) NOT NULL DEFAULT '',
size INT UNSIGNED NOT NULL DEFAULT 0,
uploaded_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
uploaded_at DATETIME NOT NULL,
deleted_at DATETIME NULL,
deleted_by BIGINT UNSIGNED NULL,
deleted_why VARCHAR(12) NULL,
PRIMARY KEY  (id),
KEY leave_live (leave_request_id,deleted_at),
KEY purge_due (deleted_at,leave_request_id)
) {$charset};");
        $this->exists = null;
        return $this->exists();
    }

    public function get(int $id): ?object
    {
        if (!$this->exists()) return null;
        $r = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->table} WHERE id=%d", $id));
        return $r ?: null;
    }

    public function forLeaves(array $leaveIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $leaveIds))));
        if (!$ids || !$this->exists()) return [];
        $out = [];
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        foreach ((array) $this->db->get_results($this->db->prepare("SELECT * FROM {$this->table} WHERE leave_request_id IN ($ph) ORDER BY id ASC", $ids)) as $r) {
            $out[(int) $r->leave_request_id][] = $r;
        }
        return $out;
    }

    public function countLive(int $leaveId): int
    {
        if (!$this->exists()) return 0;
        return (int) $this->db->get_var($this->db->prepare("SELECT COUNT(*) FROM {$this->table} WHERE leave_request_id=%d AND deleted_at IS NULL", $leaveId));
    }

    public function countsLive(array $leaveIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $leaveIds))));
        if (!$ids || !$this->exists()) return [];
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $out = [];
        foreach ((array) $this->db->get_results($this->db->prepare("SELECT leave_request_id id,COUNT(*) n FROM {$this->table} WHERE leave_request_id IN ($ph) AND deleted_at IS NULL GROUP BY leave_request_id", $ids)) as $r) {
            $out[(int) $r->id] = (int) $r->n;
        }
        return $out;
    }

    public function insert(array $row): int
    {
        if (!$this->exists()) return 0;
        $ok = $this->db->insert($this->table, [
            'leave_request_id' => (int) $row['leave_request_id'], 'employee_id' => (int) $row['employee_id'], 'file_key' => (string) $row['file_key'],
            'kind' => (string) $row['kind'], 'orig_name' => (string) $row['orig_name'], 'size' => (int) $row['size'],
            'uploaded_by' => (int) $row['uploaded_by'], 'uploaded_at' => (string) $row['uploaded_at'],
        ], ['%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s']);
        return $ok === false ? 0 : (int) $this->db->insert_id;
    }

    public function markDeleted(int $id, string $why, int $by, string $at): bool
    {
        if (!$this->exists()) return false;
        return $this->db->query($this->db->prepare("UPDATE {$this->table} SET deleted_at=%s,deleted_by=%d,deleted_why=%s WHERE id=%d AND deleted_at IS NULL", $at, $by, $why, $id)) === 1;
    }

    public function leavesWithFiles(int $employeeId, string $month, int $limit, int $offset): array
    {
        if (!$this->exists()) return ['rows' => [], 'total' => 0];
        $where = 'r.id IN (SELECT DISTINCT leave_request_id FROM ' . $this->table . ')';
        $args = [];
        if ($employeeId > 0) { $where .= ' AND r.employee_id=%d'; $args[] = $employeeId; }
        if (preg_match('/^\d{4}-\d{2}$/', $month)) {
            $first = $month . '-01';
            $last = gmdate('Y-m-t', (int) strtotime($first . ' 12:00'));
            $where .= ' AND r.start_date<=%s AND r.end_date>=%s';
            $args[] = $last; $args[] = $first;
        }
        $sql = "FROM {$this->requests} r LEFT JOIN {$this->types} lt ON lt.id=r.leave_type_id WHERE {$where}";
        $total = (int) $this->db->get_var($args ? $this->db->prepare("SELECT COUNT(*) {$sql}", $args) : "SELECT COUNT(*) {$sql}");
        $rows = (array) $this->db->get_results($this->db->prepare("SELECT r.id,r.employee_id,r.leave_type_id,r.start_date,r.end_date,r.requested_days,r.status,r.cancellation_status,r.requested_at,lt.name type_name {$sql} ORDER BY r.requested_at DESC,r.id DESC LIMIT %d OFFSET %d", array_merge($args, [$limit, $offset])));
        return ['rows' => $rows, 'total' => $total];
    }

    public function due(string $cutoff, int $limit): array
    {
        if (!$this->exists()) return [];
        return (array) $this->db->get_results($this->db->prepare(
            "SELECT f.* FROM {$this->table} f JOIN {$this->requests} r ON r.id=f.leave_request_id
             WHERE f.deleted_at IS NULL AND r.status<>'Pending' AND r.end_date<%s ORDER BY f.id ASC LIMIT %d", $cutoff, $limit));
    }
}
