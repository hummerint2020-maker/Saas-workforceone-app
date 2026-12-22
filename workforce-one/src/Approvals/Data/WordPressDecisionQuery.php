<?php
namespace WorkforceOne\Approvals\Data;

if (!defined('ABSPATH')) exit;

/**
 * SQL adapter of "Your last decisions" (3.31.203). levels() uses the steps' index acted_by(acted_by_wp_user_id,acted_at). direct() reads the
 * requests' own columns, which have no index: one read of each table, on the My approvals page only, and never more than $limit rows of each.
 * Automatic decisions never show as someone's own: a level decided by the system has no acted_by, and direct() leaves out a request with an
 * approval request of its own, and one whose reviewer is who sent it (an approval with no level, or a leave HR recorded).
 */
final class WordPressDecisionQuery implements DecisionQuery
{
    private const KINDS = [1 => 'leave', 2 => 'leave_cancellation', 3 => 'overtime_request', 4 => 'early_leave', 5 => 'attendance_correction', 6 => 'schedule_swap', 7 => 'schedule_change'];
    private const WORDS = [1 => 'approved', 2 => 'rejected', 3 => 'accepted', 4 => 'declined'];

    /** @var \wpdb */
    private $db;
    /** @var array<string,bool>|null */
    private $present;

    public function __construct(\wpdb $db)
    {
        $this->db = $db;
    }

    private function exists(string $table): bool
    {
        if ($this->present === null) {
            $this->present = [];
            foreach ((array) $this->db->get_col($this->db->prepare('SHOW TABLES LIKE %s', $this->db->esc_like($this->db->prefix . 'ews_') . '%')) as $t) $this->present[(string) $t] = true;
        }
        return isset($this->present[$this->db->prefix . $table]);
    }

    public function substituteUsers(int $managerEmployeeId): array
    {
        if ($managerEmployeeId <= 0 || !$this->exists('ews_approval_substitutes')) return [];
        $p = $this->db->prefix;
        return array_values(array_map('intval', (array) $this->db->get_col($this->db->prepare(
            "SELECT DISTINCT e.wp_user_id FROM {$p}ews_approval_substitutes s JOIN {$p}ews_employees e ON e.id=s.substitute_employee_id WHERE s.manager_employee_id=%d AND e.wp_user_id>0", $managerEmployeeId))));
    }

    public function levels(int $userId, int $employeeId, array $substitutes, string $since, int $limit): array
    {
        $p = $this->db->prefix;
        $sel = 'SELECT st.id AS sid,st.approval_request_id AS request,ar.entity_type AS type,ar.entity_id AS id,st.status,st.acted_at AS at,st.acted_by_wp_user_id AS who,st.approver_wp_user_id AS approver,st.for_employee_id AS fore,st.comment'
            . " FROM {$p}ews_approval_steps st JOIN {$p}ews_approval_requests ar ON ar.id=st.approval_request_id WHERE st.status IN ('APPROVED','REJECTED')";
        $tail = ($since !== '' ? $this->db->prepare(' AND st.acted_at>=%s', $since) : '') . $this->db->prepare(' ORDER BY st.acted_at DESC,st.id DESC LIMIT %d', $limit);
        $sql = ['(' . $sel . $this->db->prepare(' AND st.acted_by_wp_user_id=%d', $userId) . $tail . ')'];
        $subs = implode(',', array_diff(array_filter(array_map('intval', $substitutes)), [$userId]));
        if ($subs !== '' && $employeeId > 0) {
            // Theirs only when they acted as the level's approver: an administrator who is also a substitute may have decided over anyone.
            $sql[] = '(' . $sel . " AND st.acted_by_wp_user_id IN ({$subs}) AND st.approver_wp_user_id=st.acted_by_wp_user_id" . $this->db->prepare(' AND st.for_employee_id=%d', $employeeId) . $tail . ')';
        }
        $out = [];
        foreach ((array) $this->db->get_results(implode(' UNION ALL ', $sql)) as $r) {
            $out[] = ['type' => (string) $r->type, 'id' => (int) $r->id, 'decision' => $r->status === 'APPROVED' ? 'approved' : 'rejected', 'at' => (string) $r->at, 'by' => (int) $r->who,
                'for' => (int) $r->fore, 'approver' => (int) $r->approver, 'request' => (int) $r->request, 'note' => trim((string) $r->comment)];
        }
        return $out;
    }

    public function direct(int $userId, int $employeeId, array $closedNotes, string $since, int $limit): array
    {
        $p = $this->db->prefix;
        $u = (int) $userId;
        // No approval request decided it (a cancelled one, closed by a switched-off workflow, did not).
        $free = static function (string $entity) use ($p): string {
            return "NOT EXISTS (SELECT 1 FROM {$p}ews_approval_requests ar WHERE ar.entity_type='{$entity}' AND ar.entity_id=r.id AND ar.status<>'CANCELLED')";
        };
        $parts = [];
        $add = function (string $table, int $kind, string $word, string $at, string $where, string $note = '0') use (&$parts, $since, $limit) {
            if (!$this->exists($table)) return;
            $parts[] = "(SELECT {$kind} AS k,r.id AS id,{$word} AS w,{$at} AS at,{$note} AS n FROM {$this->db->prefix}{$table} r WHERE {$at} IS NOT NULL AND {$where}"
                . ($since !== '' ? $this->db->prepare(" AND {$at}>=%s", $since) : '') . $this->db->prepare(" ORDER BY {$at} DESC,r.id DESC LIMIT %d", $limit) . ')';
        };
        $word = "IF(r.status='Rejected',2,1)";
        // An approved leave cancelled later keeps who approved it; a withdrawn one was never reviewed.
        $add('ews_leave_requests', 1, $word, 'r.reviewed_at', "r.reviewed_by={$u} AND r.requested_by<>{$u} AND r.status IN ('Approved','Rejected','Cancelled') AND " . $free('leave'));
        $add('ews_overtime_requests', 3, $word, 'r.reviewed_at', "r.reviewed_by={$u} AND r.requested_by<>{$u} AND r.status IN ('Approved','Rejected') AND " . $free('overtime_request'));
        $add('ews_early_leave_requests', 4, $word, 'r.reviewed_at', "r.reviewed_by={$u} AND r.requested_by<>{$u} AND r.status IN ('Approved','Rejected')");
        // Cancellations: each round of a leave's changes (Leave return), else the leave's own columns.
        $rounds = $this->exists('ews_leave_changes');
        if ($rounds) {
            $parts[] = "(SELECT 2 AS k,r.leave_request_id AS id,IF(r.status='Rejected',2,1) AS w,r.decided_at AS at,0 AS n FROM {$p}ews_leave_changes r WHERE r.decided_at IS NOT NULL AND r.decided_by={$u} AND r.requested_by<>{$u} AND r.source<>'hr'"
                . " AND r.status IN ('Approved','Rejected','Ended') AND (r.approval_request_id IS NULL OR EXISTS (SELECT 1 FROM {$p}ews_approval_requests ar WHERE ar.id=r.approval_request_id AND ar.status='CANCELLED'))"
                . ($since !== '' ? $this->db->prepare(' AND r.decided_at>=%s', $since) : '') . $this->db->prepare(' ORDER BY r.decided_at DESC,r.id DESC LIMIT %d', $limit) . ')';
        }
        $add('ews_leave_requests', 2, '1', 'r.cancelled_at', "r.cancelled_by={$u} AND r.requested_by<>{$u} AND r.cancellation_status IN ('Approved','Ended')"
            . ($rounds ? " AND NOT EXISTS (SELECT 1 FROM {$p}ews_leave_changes c WHERE c.leave_request_id=r.id)" : '') . ' AND ' . $free('leave_cancellation'));
        // Corrections: the final decision (HR's own stage also after the levels), and the manager's before HR. Never what HR recorded or the system closed.
        $closed = '';
        foreach (array_unique(array_filter($closedNotes)) as $n) $closed .= $this->db->prepare(' AND COALESCE(r.decision_note,\'\')<>%s', $n);
        $closed .= " AND NOT EXISTS (SELECT 1 FROM {$p}ews_approval_requests ar JOIN {$p}ews_approval_steps st ON st.approval_request_id=ar.id WHERE ar.entity_type='attendance_correction' AND ar.entity_id=r.id AND st.skip_reason='closed')";
        $hr = "(r.needs_hr=1 AND EXISTS (SELECT 1 FROM {$p}ews_approval_requests ar WHERE ar.entity_type='attendance_correction' AND ar.entity_id=r.id AND ar.status='APPROVED'))";
        $add('ews_attendance_corrections', 5, "IF(r.status='rejected',2,1)", 'r.decided_at', "r.decided_by={$u} AND r.source<>'hr' AND r.status IN ('approved','rejected') AND (" . $free('attendance_correction') . " OR {$hr}){$closed}", '1');
        $add('ews_attendance_corrections', 5, '1', 'r.manager_at', "r.manager_by={$u} AND r.source<>'hr' AND r.needs_hr=1 AND " . $free('attendance_correction'));
        // Swaps: what the person answered a colleague (Accepted: it had no level after them), and one decided with no level.
        if ($employeeId > 0) {
            $add('ews_schedule_swaps', 6, "IF(r.status='Rejected' AND r.decided_by IS NULL AND " . $free('schedule_swap') . ',4,3)', 'r.responded_at',
                "r.target_employee_id=" . (int) $employeeId . " AND r.responded_by={$u} AND r.status IN ('Awaiting','Accepted','Approved','Rejected')");
        }
        $add('ews_schedule_swaps', 6, $word, 'r.decided_at', "r.decided_by={$u} AND r.status IN ('Approved','Rejected') AND " . $free('schedule_swap'));
        $add('ews_schedule_change_requests', 7, "IF(r.status='rejected',2,1)", 'r.decided_at', "r.decided_by={$u} AND r.requested_by<>{$u} AND r.source<>'hr' AND r.status IN ('approved','rejected') AND " . $free('schedule_change'), '1');
        if (!$parts) return [];
        $out = [];
        foreach ((array) $this->db->get_results(implode(' UNION ALL ', $parts)) as $r) {
            $out[] = ['type' => self::KINDS[(int) $r->k], 'id' => (int) $r->id, 'decision' => self::WORDS[(int) $r->w], 'at' => (string) $r->at, 'by' => $u, 'for' => 0, 'approver' => 0, 'request' => 0,
                'note' => '', 'own_note' => (int) $r->n === 1];
        }
        return $out;
    }

    public function rows(string $type, array $ids): array
    {
        $table = ['salary_advance' => 'ews_salary_advances', 'schedule_change' => 'ews_schedule_change_requests'][$type] ?? '';
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($table === '' || !$ids || !$this->exists($table)) return [];
        $out = [];
        foreach ((array) $this->db->get_results("SELECT r.* FROM {$this->db->prefix}{$table} r WHERE r.id IN (" . implode(',', $ids) . ')') as $r) $out[(int) $r->id] = $r;
        return $out;
    }
}
