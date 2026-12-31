<?php
namespace WorkforceOne\Leave\Data;

if (!defined('ABSPATH')) exit;

/** SQL adapter for LeaveAwayQuery (3.31.226): one read for any number of days and people. */
final class WordPressLeaveAwayQuery implements LeaveAwayQuery
{
    /** @var \wpdb */
    private $db;
    /** @var string */
    private $employees;

    public function __construct(\wpdb $db, string $employees)
    {
        $this->db = $db;
        $this->employees = $employees;
    }

    public function between(string $from, string $to, bool $names = false): ?array
    {
        $p = $this->db->prefix;
        $name = $names ? 'e.name' : "''";
        $cid = defined('DB_ENGINE') && DB_ENGINE === 'sqlite' ? "'sqlite'" : 'CONNECTION_ID()';
        // From a year before (a leave never lasts longer), so KEY dates(start_date,end_date) reads only the leaves around these days.
        $back = gmdate('Y-m-d', (int) strtotime($from . ' 00:00:00 UTC') - 366 * 86400);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the names above are fixed text
        $rows = $this->db->get_results($this->db->prepare("SELECT r.id,r.employee_id,COALESCE(e.department_id,0) department_id,r.leave_type_id,COALESCE(t.kind,'') kind,r.start_date,r.end_date,r.status,{$name} name,{$cid} cid
            FROM {$p}ews_leave_requests r JOIN %i e ON e.id=r.employee_id AND e.active=1 LEFT JOIN {$p}ews_leave_types t ON t.id=r.leave_type_id
            WHERE r.start_date BETWEEN %s AND %s AND r.end_date>=%s AND r.status IN ('Pending','Approved') ORDER BY r.id", $this->employees, $back, $to, $from));
        if ($this->db->last_error !== '' || !is_array($rows)) return null;
        $out = ['leaves' => [], 'connection' => ''];
        foreach ($rows as $r) {
            $out['connection'] = (string) $r->cid;
            $out['leaves'][] = ['id' => (int) $r->id, 'employee' => (int) $r->employee_id, 'department' => (int) $r->department_id, 'type' => (int) $r->leave_type_id, 'unplanned' => (string) $r->kind === 'unplanned',
                'start' => (string) $r->start_date, 'end' => (string) $r->end_date, 'waiting' => (string) $r->status === 'Pending', 'name' => (string) $r->name];
        }
        return $out;
    }

    public function types(): array
    {
        return array_values((array) $this->db->get_results("SELECT * FROM {$this->db->prefix}ews_leave_types ORDER BY id"));
    }

    public function heads(): ?array
    {
        $rows = $this->db->get_results($this->db->prepare('SELECT COALESCE(department_id,0) department_id,COUNT(*) people FROM %i WHERE active=1 GROUP BY COALESCE(department_id,0)', $this->employees));
        if ($this->db->last_error !== '' || !is_array($rows)) return null;
        $out = [0 => 0];
        foreach ($rows as $r) {
            $out[0] += (int) $r->people;
            if ((int) $r->department_id) $out[(int) $r->department_id] = (int) $r->people;
        }
        return $out;
    }
}
