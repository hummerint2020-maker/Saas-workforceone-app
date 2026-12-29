<?php
namespace WorkforceOne\Leave\Data;

if (!defined('ABSPATH')) exit;

/** SQL adapter for LeaveLimitStore (3.31.226). The table is made when the feature is turned on, never by an upgrade. */
final class WordPressLeaveLimitStore implements LeaveLimitStore
{
    /** @var \wpdb */
    private $db;
    /** @var string */
    private $table;

    public function __construct(\wpdb $db)
    {
        $this->db = $db;
        $this->table = $db->prefix . 'ews_leave_limits';
    }

    private function sqlite(): bool
    {
        return defined('DB_ENGINE') && DB_ENGINE === 'sqlite';
    }

    public function exists(): bool
    {
        return (string) $this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $this->db->esc_like($this->table))) === $this->table;
    }

    public function ensureSchema(): bool
    {
        if ($this->exists()) return true;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->table} (
id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
kind VARCHAR(10) NOT NULL,
name VARCHAR(190) NOT NULL DEFAULT '',
department_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
amount SMALLINT UNSIGNED NOT NULL DEFAULT 0,
unit VARCHAR(10) NOT NULL DEFAULT 'people',
start_on DATE NULL,
end_on DATE NULL,
yearly TINYINT(1) NOT NULL DEFAULT 0,
leave_types VARCHAR(500) NOT NULL DEFAULT '',
action VARCHAR(10) NOT NULL DEFAULT 'stop',
rev INT UNSIGNED NOT NULL DEFAULT 1,
created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
created_at DATETIME NULL,
updated_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
updated_at DATETIME NULL,
PRIMARY KEY  (id)
) {$charset};");
        return $this->exists();
    }

    /** @return list<object>|null */
    private function read(string $tail): ?array
    {
        // A missing table is an answer here (the caller checks exists()), not a line in the site's error log for every request.
        $was = $this->db->suppress_errors(true);
        $rows = $this->db->get_results("SELECT * FROM {$this->table} ORDER BY id{$tail}");
        $failed = $this->db->last_error !== '' || !is_array($rows);
        $this->db->suppress_errors($was);
        return $failed ? null : array_values($rows);
    }

    public function rows(): ?array
    {
        return $this->read('');
    }

    public function lockRows(): ?array
    {
        return $this->read($this->sqlite() ? '' : ' FOR UPDATE');
    }

    public function connection(): string
    {
        return $this->sqlite() ? 'sqlite' : (string) $this->db->get_var('SELECT CONNECTION_ID()');
    }

    public function steady(): bool
    {
        $out = $this->connection();
        if ($out === '' || $this->db->query('START TRANSACTION') === false) return false;
        $in = $this->connection();
        $this->db->query('ROLLBACK');
        return $in === $out;
    }

    public function insert(array $row): int
    {
        return $this->db->insert($this->table, $row + ['rev' => 1]) === 1 ? (int) $this->db->insert_id : 0;
    }

    public function update(int $id, int $rev, array $row): ?bool
    {
        $n = $this->db->update($this->table, ['rev' => $rev + 1] + $row, ['id' => $id, 'rev' => $rev]);
        return $n === false ? null : $n === 1;
    }

    public function delete(int $id, int $rev): ?bool
    {
        $n = $this->db->delete($this->table, ['id' => $id, 'rev' => $rev], ['%d', '%d']);
        return $n === false ? null : $n === 1;
    }

    public function undoLeave(int $leaveId, int $employeeId): bool
    {
        return $this->db->delete($this->db->prefix . 'ews_leave_requests', ['id' => $leaveId, 'employee_id' => $employeeId, 'status' => 'Pending'], ['%d', '%d', '%s']) !== false;
    }

    public function reserveDays(int $leaveId, int $employeeId, int $balanceId, float $days, string $now): ?bool
    {
        $p = $this->db->prefix;
        $n = $this->db->query($this->db->prepare("UPDATE {$p}ews_leave_balances SET pending=pending+%f,updated_at=%s WHERE id=%d AND entitlement-used-pending>=%f
            AND EXISTS(SELECT 1 FROM {$p}ews_leave_requests lr WHERE lr.id=%d AND lr.employee_id=%d AND lr.status='Pending')", $days, $now, $balanceId, $days - 0.0001, $leaveId, $employeeId));
        return $n === false ? null : $n === 1;
    }

    public function leaveIsThere(int $leaveId, int $employeeId): ?bool
    {
        $n = $this->db->get_var($this->db->prepare("SELECT COUNT(*) FROM {$this->db->prefix}ews_leave_requests WHERE id=%d AND employee_id=%d AND status='Pending'", $leaveId, $employeeId));
        return $n === null ? null : (int) $n > 0;
    }
}
