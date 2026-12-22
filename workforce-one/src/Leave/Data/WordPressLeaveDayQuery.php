<?php
namespace WorkforceOne\Leave\Data;

if (!defined('ABSPATH')) exit;

/** SQL adapter for LeaveDayQuery: one read for all the employees (3.31.152). */
final class WordPressLeaveDayQuery implements LeaveDayQuery
{
    /** @var \wpdb */
    private $db;

    public function __construct(\wpdb $db)
    {
        $this->db = $db;
    }

    public function typesByDay(array $employeeIds, string $from, string $to): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $employeeIds))));
        if (!$ids || $from > $to) return [];
        $p = $this->db->prefix;
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        // From the requests (KEY employee_status), then their snapshot days in the range; the later request wins (overlaps are refused anyway).
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT r.employee_id,s.work_date,r.id,t.name FROM {$p}ews_leave_requests r
             JOIN {$p}ews_leave_schedule_snapshots s ON s.leave_request_id=r.id AND s.employee_id=r.employee_id AND s.work_date BETWEEN %s AND %s
             LEFT JOIN {$p}ews_leave_types t ON t.id=r.leave_type_id
             WHERE r.employee_id IN ($ph) AND r.status='Approved' AND r.start_date<=%s AND r.end_date>=%s ORDER BY r.id ASC",
            array_merge([$from, $to], $ids, [$to, $from])));
        $out = [];
        foreach ((array) $rows as $r) $out[(int) $r->employee_id][(string) $r->work_date] = trim((string) ($r->name ?? ''));
        return $out;
    }

    public function snapshotsOf(array $leaveIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $leaveIds))));
        $out = [];
        if (!$ids) return $out;
        $p = $this->db->prefix;
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', $chunk);
            foreach ((array) $this->db->get_results("SELECT leave_request_id,work_date,had_schedule,status FROM {$p}ews_leave_schedule_snapshots WHERE leave_request_id IN ({$in})") as $r) {
                $out[(int) $r->leave_request_id][(string) $r->work_date] = (int) $r->had_schedule ? (string) $r->status : '';
            }
        }
        return $out;
    }

    public function heldDays(array $employeeIds, string $from, string $to): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $employeeIds))));
        if (!$ids || $from > $to) return [];
        $p = $this->db->prefix;
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT s.employee_id,s.work_date,r.id FROM {$p}ews_leave_schedule_snapshots s
             JOIN {$p}ews_leave_requests r ON r.id=s.leave_request_id AND r.status='Approved'
             WHERE s.employee_id IN ($ph) AND s.work_date BETWEEN %s AND %s",
            array_merge($ids, [$from, $to])));
        $out = [];
        foreach ((array) $rows as $r) $out[(int) $r->employee_id][(string) $r->work_date] = (int) $r->id;
        return $out;
    }

    public function approvedUntil(array $employeeIds, string $day): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $employeeIds))));
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = $this->db->get_results($this->db->prepare("SELECT employee_id,MAX(end_date) until FROM {$this->db->prefix}ews_leave_requests WHERE employee_id IN (" . implode(',', $chunk) . ") AND status='Approved' AND start_date<=%s AND end_date>=%s GROUP BY employee_id", $day, $day));
            foreach ((array) $rows as $r) $out[(int) $r->employee_id] = (string) $r->until;
        }
        return $out;
    }
}
